<?php
declare(strict_types=1);

use ZkTimeNet\Core\Auth;
use ZkTimeNet\Core\Config;
use ZkTimeNet\Core\Csrf;
use ZkTimeNet\Core\Database;
use ZkTimeNet\Core\ErrorLogger;
use ZkTimeNet\Core\Html;
use ZkTimeNet\Core\MigrationManager;
use ZkTimeNet\Core\MaintenanceGate;
use ZkTimeNet\Core\SecretVault;
use ZkTimeNet\Core\Session;
use ZkTimeNet\Core\TimezoneSettings;
use ZkTimeNet\Core\Version;
use ZkTimeNet\Repositories\DepartmentRepository;
use ZkTimeNet\Repositories\ReportRepository;
use ZkTimeNet\Repositories\SettingsRepository;
use ZkTimeNet\Repositories\UserRepository;
use ZkTimeNet\Services\DepartmentSplitter;
use ZkTimeNet\Services\PdfReportGenerator;
use ZkTimeNet\Services\PdfSecuritySettings;
use ZkTimeNet\Services\ConfigurationBackup;
use ZkTimeNet\Services\DatabaseOptimizer;
use ZkTimeNet\Services\MailerService;
use ZkTimeNet\Services\SignatureImage;
use ZkTimeNet\Services\BrandLogo;
use ZkTimeNet\Services\BrandFavicon;
use ZkTimeNet\Services\TemplateRenderer;
use ZkTimeNet\Services\RunSourceResolver;
use ZkTimeNet\Services\BulkMailSummaryRenderer;
use ZkTimeNet\Services\DeliveryStatusResolver;
use ZkTimeNet\Services\RunArtifactDeletion;

if (!defined('ZKTIME_BOOTSTRAP_ALLOWED')) {
    define('ZKTIME_BOOTSTRAP_ALLOWED', true);
}
require __DIR__ . '/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if (\ZkTimeNet\Core\Session::isHttps()) {
    header('Strict-Transport-Security: max-age=15552000; includeSubDomains');
}
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; img-src 'self' data:; style-src 'self'; script-src 'self'");

try {
    $pdo = Database::connection();
} catch (Throwable $exception) {
    http_response_code(503);
    $publicError = ErrorLogger::publicMessage($exception, 'No fue posible abrir el almacenamiento del sistema. Contacta al administrador.', 'database-connection');
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><title>No se puede abrir el sistema</title><body><h1>Control de asistencia</h1><p>' . Html::escape($publicError) . '</p></body></html>';
    exit;
}

if ((string) ($_GET['action'] ?? '') === 'brand_logo') {
    $brandingSettings = (new SettingsRepository($pdo))->get('branding', []);
    $logoMetadata = is_array($brandingSettings) ? ($brandingSettings['logo_image'] ?? null) : null;
    $logoFile = BrandLogo::resolve($logoMetadata, (string) Config::get('storage_private'));
    if ($logoFile === null) {
        http_response_code(404);
        exit('No hay un logotipo configurado.');
    }
    header('Content-Type: ' . $logoFile['mime']);
    header('Content-Length: ' . (string) filesize($logoFile['path']));
    header('Cache-Control: public, max-age=300');
    header('X-Content-Type-Options: nosniff');
    readfile($logoFile['path']);
    exit;
}

if ((string) ($_GET['action'] ?? '') === 'brand_favicon') {
    $brandingSettings = (new SettingsRepository($pdo))->get('branding', []);
    $faviconMetadata = is_array($brandingSettings) ? ($brandingSettings['favicon_image'] ?? null) : null;
    $faviconFile = BrandFavicon::resolve($faviconMetadata, (string) Config::get('storage_private'));
    if ($faviconFile === null) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $faviconFile['mime']);
    header('Content-Length: ' . (string) filesize($faviconFile['path']));
    header('Cache-Control: public, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    readfile($faviconFile['path']);
    exit;
}

if (Auth::check() && !Auth::refresh($pdo)) {
    Auth::logout();
    Html::redirect('login.php');
}

$page = (string) ($_GET['page'] ?? 'upload');
$action = (string) ($_GET['action'] ?? '');
if ($action === 'download') {
    if (!Auth::check()) {
        Html::redirect('login.php');
    }
    $id = (string) ($_GET['id'] ?? '');
    $statement = $pdo->prepare('SELECT archive_name, archive_path FROM report_runs WHERE id = :id');
    $statement->execute(['id' => $id]);
    $row = $statement->fetch();
    if (!is_array($row)) {
        http_response_code(404);
        exit('No se encontró el reporte.');
    }
    $storedArchivePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $row['archive_path']);
    $legacyPrefix = 'storage' . DIRECTORY_SEPARATOR . 'exports' . DIRECTORY_SEPARATOR;
    $candidatePaths = [];
    $allowedRoots = [realpath((string) Config::get('storage_exports'))];
    if (str_starts_with($storedArchivePath, $legacyPrefix)) {
        // Tras migrar storage/exports a ProgramData, las rutas 1.0.2 se resuelven
        // primero contra el nuevo directorio; se conserva fallback al directorio antiguo.
        $legacyRelative = substr($storedArchivePath, strlen($legacyPrefix));
        $candidatePaths[] = (string) Config::get('storage_exports') . DIRECTORY_SEPARATOR . $legacyRelative;
        $candidatePaths[] = __DIR__ . DIRECTORY_SEPARATOR . $storedArchivePath;
        $allowedRoots[] = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'exports');
    } else {
        $candidatePaths[] = (string) Config::get('storage_exports') . DIRECTORY_SEPARATOR . $storedArchivePath;
    }
    $path = false;
    $allowed = false;
    foreach ($candidatePaths as $candidate) {
        $resolved = realpath($candidate);
        foreach ($allowedRoots as $allowedRoot) {
            if ($resolved !== false && $allowedRoot !== false && str_starts_with($resolved, rtrim($allowedRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
                $path = $resolved;
                $allowed = true;
                break 2;
            }
        }
    }
    if ($path === false || !$allowed || !is_file($path)) {
        http_response_code(404);
        exit('El archivo no está disponible en el almacenamiento permanente.');
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . basename((string) $row['archive_name']) . '"');
    header('Content-Length: ' . (string) filesize($path));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}
if ($action === 'download_file') {
    if (!Auth::check()) {
        Html::redirect('login.php');
    }
    $fileId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    $statement = $pdo->prepare('SELECT file_name, file_path FROM report_department_files WHERE id = :id AND is_current = 1');
    $statement->execute(['id' => $fileId ?: 0]);
    $row = $statement->fetch();
    $exports = realpath((string) Config::get('storage_exports'));
    $path = is_array($row) ? realpath((string) Config::get('storage_exports') . DIRECTORY_SEPARATOR . (string) $row['file_path']) : false;
    if (!is_array($row) || $path === false || $exports === false || !str_starts_with($path, $exports . DIRECTORY_SEPARATOR) || !is_file($path)) {
        http_response_code(404);
        exit('El reporte de departamento no está disponible.');
    }
    $downloadExtension = strtolower(pathinfo((string) $row['file_name'], PATHINFO_EXTENSION));
    $downloadMime = match ($downloadExtension) {
        'pdf' => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        default => 'application/octet-stream',
    };
    header('Content-Type: ' . $downloadMime);
    header('Content-Disposition: attachment; filename="' . basename((string) $row['file_name']) . '"');
    header('Content-Length: ' . (string) filesize($path));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

if (!Auth::check()) {
    Html::redirect('login.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string) ($_POST['action'] ?? '') === 'download_config_backup') {
    if (!Auth::isAdmin()) {
        http_response_code(403);
        exit('Acceso denegado.');
    }
    $archivePath = null;
    try {
        Csrf::verify(isset($_POST['_token']) ? (string) $_POST['_token'] : null);
        @set_time_limit(0);
        // Libera el bloqueo de archivo de sesión antes de esperar por el bloqueo
        // exclusivo; evita interbloqueos con otras pestañas que comparten cookie.
        if (session_status() === PHP_SESSION_ACTIVE && !session_write_close()) {
            throw new RuntimeException('No se pudo cerrar temporalmente la sesión para preparar el respaldo.');
        }
        MaintenanceGate::switchToExclusive(60);
        $archivePath = ConfigurationBackup::createArchive($pdo, 'download');
        // El ZIP ya es una instantánea cerrada: no es necesario bloquear el sistema
        // durante todo el tiempo que tarde el navegador en descargarlo.
        MaintenanceGate::release();
        $downloadName = basename($archivePath);
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $downloadName . '"');
        header('Content-Length: ' . (string) filesize($archivePath));
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        readfile($archivePath);
    } catch (Throwable $exception) {
        http_response_code(503);
        $message = ErrorLogger::publicMessage($exception, 'No fue posible generar el respaldo de configuración.', 'configuration-backup');
        echo Html::escape($message);
    } finally {
        if (is_string($archivePath) && is_file($archivePath)) {
            @unlink($archivePath);
        }
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string) ($_POST['action'] ?? '') === 'optimize_database') {
    if (!Auth::isAdmin()) {
        http_response_code(403);
        exit('Acceso denegado.');
    }

    $archivePath = null;
    $schemaLock = null;
    $feedbackMessage = '';
    $feedbackType = 'error';
    $adminId = (int) (Auth::user()['id'] ?? 0);

    try {
        Csrf::verify(isset($_POST['_token']) ? (string) $_POST['_token'] : null);
        @set_time_limit(0);

        // La sesión se libera antes de esperar el bloqueo exclusivo, igual que en restore.
        if (session_status() === PHP_SESSION_ACTIVE && !session_write_close()) {
            throw new RuntimeException('No se pudo cerrar temporalmente la sesión para iniciar el mantenimiento.');
        }
        MaintenanceGate::switchToExclusive(60);
        Session::start();
        if (!Auth::refresh($pdo) || !Auth::isAdmin() || (int) (Auth::user()['id'] ?? 0) !== $adminId) {
            throw new RuntimeException('La sesión administrativa cambió mientras se esperaba el mantenimiento. Inicia sesión nuevamente.');
        }

        // Comparte el mismo lock que MigrationManager::migrate(), incluyendo ejecuciones CLI.
        $schemaLockPath = (string) Config::get('storage_private') . DIRECTORY_SEPARATOR . 'schema.lock';
        $schemaLock = @fopen($schemaLockPath, 'c');
        if ($schemaLock === false) {
            $schemaLock = null;
            throw new RuntimeException('No se pudo abrir el bloqueo de mantenimiento de SQLite.');
        }
        @chmod($schemaLockPath, 0600);
        if (!@flock($schemaLock, LOCK_EX | LOCK_NB)) {
            fclose($schemaLock);
            $schemaLock = null;
            throw new RuntimeException('Hay una migración u otra operación administrativa de SQLite en curso. No se modificó la base de datos; inténtalo nuevamente cuando termine.');
        }

        $maintenanceMigrator = new MigrationManager($pdo, __DIR__ . '/database/migrations');
        $maintenanceStatus = $maintenanceMigrator->status();
        if ($maintenanceStatus['future'] || $maintenanceStatus['drift'] !== [] || $maintenanceStatus['pending'] !== []
            || (int) $maintenanceStatus['current'] !== Version::SCHEMA_TARGET) {
            throw new RuntimeException('No se puede compactar mientras existan migraciones pendientes o inconsistencias de esquema. Resuelve primero el estado en Administración del sistema.');
        }

        $databasePath = (string) Config::get('database');
        $preflightMetrics = DatabaseOptimizer::metrics($pdo, $databasePath);
        if ($preflightMetrics['disk_free_bytes'] === null || !$preflightMetrics['can_vacuum']) {
            throw new RuntimeException('No hay espacio libre suficiente o no se pudo medir el volumen de SQLite. La compactación se canceló antes de generar el respaldo.');
        }

        // Conserva un respaldo completo y duradero antes de tocar la base activa.
        $archivePath = ConfigurationBackup::createArchive($pdo, 'pre-optimization');
        if (!is_file($archivePath) || filesize($archivePath) < 100) {
            throw new RuntimeException('No se pudo verificar el respaldo previo. La base activa no se compactó.');
        }

        $optimizationResult = DatabaseOptimizer::optimize($pdo, $databasePath);
        $formatBytes = static function (int $bytes): string {
            $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
            $value = (float) max(0, $bytes);
            $unit = 0;
            while ($value >= 1024 && $unit < count($units) - 1) {
                $value /= 1024;
                $unit++;
            }
            return number_format($value, $unit === 0 ? 0 : 1, '.', ',') . ' ' . $units[$unit];
        };
        $feedbackMessage = 'SQLite se optimizó correctamente. Tamaño anterior: ' . $formatBytes($optimizationResult['before_bytes'])
            . '; tamaño actual: ' . $formatBytes($optimizationResult['after_bytes'])
            . '; espacio recuperado: ' . $formatBytes($optimizationResult['reclaimed_bytes'])
            . '. Se comprobaron la integridad y los registros de ' . $optimizationResult['table_counts']
            . ' tablas. Respaldo completo conservado: ' . basename($archivePath) . '.';
        $feedbackType = 'success';
    } catch (Throwable $exception) {
        $feedbackMessage = ErrorLogger::publicMessage(
            $exception,
            'No fue posible optimizar SQLite. No vuelvas a intentarlo hasta revisar el mensaje y el log.',
            'database-optimization'
        );
        if (is_string($archivePath) && is_file($archivePath)) {
            $feedbackMessage .= ' El respaldo previo se conservó: ' . basename($archivePath) . '.';
        }
    } finally {
        if (is_resource($schemaLock)) {
            @flock($schemaLock, LOCK_UN);
            @fclose($schemaLock);
        }
        MaintenanceGate::release();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            try {
                Session::start();
            } catch (Throwable) {
                // Se conserva el resultado en log si IIS no permite reabrir la sesión.
            }
        }
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        Html::flash($feedbackType, $feedbackMessage);
        Html::redirect('index.php?page=updates');
    }
    http_response_code(503);
    echo Html::escape($feedbackMessage !== '' ? $feedbackMessage : 'No se pudo recuperar la sesión para mostrar el resultado del mantenimiento.');
    exit;
}

if ($action === 'signature_preview') {
    if (!Auth::isAdmin()) {
        http_response_code(403);
        exit('Acceso denegado.');
    }
    $smtpSettings = (new SettingsRepository($pdo))->get('smtp', []);
    $signatureMeta = is_array($smtpSettings) ? ($smtpSettings['signature_image'] ?? null) : null;
    $signatureFile = SignatureImage::resolve($signatureMeta, (string) Config::get('storage_private'));
    if ($signatureFile === null) {
        http_response_code(404);
        exit('No hay una imagen de firma configurada.');
    }
    header('Content-Type: ' . $signatureFile['mime']);
    header('Content-Length: ' . (string) filesize($signatureFile['path']));
    header('Cache-Control: private, max-age=300');
    header('X-Content-Type-Options: nosniff');
    readfile($signatureFile['path']);
    exit;
}

$migrator = new MigrationManager($pdo, __DIR__ . '/database/migrations');
$migrationStatus = $migrator->status();
if ($migrationStatus['future']) {
    http_response_code(503);
    exit('La base de datos pertenece a una versión más nueva del sistema. Actualiza el código o restaura una copia compatible.');
}
if ($migrationStatus['drift'] !== []) {
    http_response_code(503);
    exit('El historial de migraciones no coincide con el código instalado. No se inició la aplicación para evitar daños al esquema; restaura los archivos originales y revisa el respaldo de SQLite.');
}

if ($migrationStatus['current'] < $migrationStatus['target'] && !Auth::isAdmin()) {
    http_response_code(503);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Actualización pendiente</title><body><h1>Actualización pendiente</h1><p>El administrador debe ingresar al sistema y aplicar la actualización antes de que el personal pueda continuar. No se han modificado tus datos.</p><p><a href="login.php">Volver al acceso</a></p></body></html>';
    exit;
}
if ($migrationStatus['current'] < $migrationStatus['target'] && $page !== 'updates') {
    Html::redirect('index.php?page=updates');
}
if (!Auth::canAccessPage($page)) {
    Html::flash('error', 'Tu perfil no tiene permiso para abrir esa sección.');
    Html::redirect('index.php?page=dashboard');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string) ($_POST['action'] ?? '') === 'restore_config_backup') {
    @set_time_limit(0);
    $uploadedStage = null;
    $rollbackStage = null;
    $rollbackArchive = null;
    try {
        if (!Auth::isAdmin()) {
            throw new RuntimeException('Solo un administrador puede restaurar un respaldo.');
        }
        Csrf::verify(isset($_POST['_token']) ? (string) $_POST['_token'] : null);
        $currentAdminId = (int) (Auth::user()['id'] ?? 0);
        $passwordStatement = $pdo->prepare("SELECT password_hash FROM users WHERE id = :id AND role = 'admin' AND is_active = 1 LIMIT 1");
        $passwordStatement->execute(['id' => $currentAdminId]);
        $currentAdminHash = $passwordStatement->fetchColumn();
        $confirmationPassword = (string) ($_POST['confirm_password'] ?? '');
        if (!is_string($currentAdminHash) || $currentAdminHash === '' || !password_verify($confirmationPassword, $currentAdminHash)) {
            throw new RuntimeException('La contraseña del administrador no es correcta. No se modificó ningún archivo.');
        }

        $upload = $_FILES['backup_file'] ?? null;
        if (!is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
            throw new RuntimeException('Selecciona un archivo ZIP de respaldo válido.');
        }
        $uploadedStage = ConfigurationBackup::prepareRestore((string) $upload['tmp_name']);

        // Libera el bloqueo PHP de sesión antes de esperar el lock exclusivo: otras
        // pestañas pueden finalizar sus peticiones y liberar el lock compartido.
        if (session_status() === PHP_SESSION_ACTIVE && !session_write_close()) {
            throw new RuntimeException('No se pudo cerrar temporalmente la sesión para restaurar el respaldo.');
        }
        MaintenanceGate::switchToExclusive(60);
        Session::start();
        if (!Auth::refresh($pdo) || !Auth::isAdmin() || (int) (Auth::user()['id'] ?? 0) !== $currentAdminId) {
            throw new RuntimeException('La sesión administrativa cambió mientras se validaba el respaldo. Inicia sesión nuevamente e inténtalo otra vez.');
        }
        $passwordStatement->execute(['id' => $currentAdminId]);
        $currentAdminHash = $passwordStatement->fetchColumn();
        if (!is_string($currentAdminHash) || $currentAdminHash === '' || !password_verify($confirmationPassword, $currentAdminHash)) {
            throw new RuntimeException('La contraseña del administrador cambió o ya no es válida. No se modificó ningún archivo.');
        }

        $rollbackArchive = ConfigurationBackup::createArchive($pdo, 'pre-restore');
        $rollbackStage = ConfigurationBackup::prepareRestore($rollbackArchive);

        // Libera todas las referencias SQLite antes de sustituir el archivo en Windows/IIS.
        $migrator = null;
        unset($passwordStatement);
        $pdo = null;
        Database::disconnect();
        gc_collect_cycles();

        try {
            ConfigurationBackup::applyRestore($uploadedStage);
            $restoredPdo = Database::connection();
            $restoredMigrator = new MigrationManager($restoredPdo, __DIR__ . '/database/migrations');
            $restoredStatus = $restoredMigrator->status();
            if ($restoredStatus['future'] || $restoredStatus['drift'] !== []) {
                throw new RuntimeException('El respaldo restaurado presenta una versión futura o inconsistencias de migración.');
            }
            if ($restoredStatus['pending'] !== []) {
                $restoredMigrator->migrate();
            }
            if ($restoredMigrator->currentVersion() !== Version::SCHEMA_TARGET) {
                throw new RuntimeException('La base restaurada no alcanzó el esquema requerido por esta versión.');
            }
            // Los archivos de sesión se excluyen del ZIP, pero podrían seguir en el
            // servidor. Revoca todas las sesiones previas, incluidas las del respaldo.
            $restoredPdo->exec('UPDATE users SET session_version = session_version + 1');
            $restoredMigrator = null;
            $restoredPdo = null;
            Database::disconnect();
            gc_collect_cycles();
        } catch (Throwable $restoreFailure) {
            unset($restoredMigrator, $restoredPdo);
            Database::disconnect();
            gc_collect_cycles();
            try {
                ConfigurationBackup::applyRestore($rollbackStage);
                $rollbackPdo = Database::connection();
                $rollbackMigrator = new MigrationManager($rollbackPdo, __DIR__ . '/database/migrations');
                $rollbackStatus = $rollbackMigrator->status();
                if ($rollbackStatus['future'] || $rollbackStatus['drift'] !== []) {
                    throw new RuntimeException('El respaldo de seguridad previo no pudo validarse completamente.');
                }
                $rollbackMigrator = null;
                $rollbackPdo = null;
                Database::disconnect();
            } catch (Throwable $rollbackFailure) {
                ErrorLogger::capture($rollbackFailure, 'configuration-restore-rollback');
                http_response_code(503);
                echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Recuperación requerida</title><body><h1>La restauración y la recuperación automática requieren atención</h1><p>No continúes utilizando el sistema. Conserva el respaldo previo generado en la carpeta privada de backups y contacta al administrador del servidor.</p><p>Archivo de recuperación: ' . Html::escape((string) $rollbackArchive) . '</p></body></html>';
                exit;
            }
            throw new RuntimeException('No se aplicó el respaldo seleccionado. El sistema recuperó automáticamente los datos anteriores. Detalle: ' . $restoreFailure->getMessage(), 0, $restoreFailure);
        }

        ConfigurationBackup::cleanupStage($uploadedStage);
        $uploadedStage = null;
        ConfigurationBackup::cleanupStage($rollbackStage);
        $rollbackStage = null;
        Auth::logout();
        header('Location: login.php?restored=1', true, 303);
        exit;
    } catch (Throwable $exception) {
        if (is_string($uploadedStage)) {
            ConfigurationBackup::cleanupStage($uploadedStage);
        }
        if (is_string($rollbackStage)) {
            ConfigurationBackup::cleanupStage($rollbackStage);
        }
        $message = ErrorLogger::publicMessage($exception, 'No fue posible restaurar el respaldo. No continúes si no estás seguro de que los datos siguen íntegros.', 'configuration-restore');
        Html::flash('error', $message);
        Html::redirect('index.php?page=updates');
    }
}

$departments = new DepartmentRepository($pdo);
$settings = new SettingsRepository($pdo);
$brandingDefaults = (array) Config::get('branding_defaults', []);
$brandingSaved = $settings->get('branding', []);
$branding = array_replace($brandingDefaults, is_array($brandingSaved) ? $brandingSaved : []);
$reportSettingsSaved = $settings->get('reports', []);
$reportSettingsSaved = is_array($reportSettingsSaved) ? $reportSettingsSaved : [];
$reportSettings = array_replace(['calculate_late_early' => true], $reportSettingsSaved);
// Solo el booleano JSON true habilita el cálculo. Valores ausentes, falsos o
// heredados/corruptos como la cadena "false" nunca deben activarlo.
$reportSettings['calculate_late_early'] = ($reportSettings['calculate_late_early'] ?? true) === true;
$logoFilename = is_array($branding['logo_image'] ?? null) ? (string) ($branding['logo_image']['filename'] ?? '') : '';
$brandLogoAvailable = BrandLogo::resolve($branding['logo_image'] ?? null, (string) Config::get('storage_private')) !== null;
$brandLogoUrl = 'index.php?action=brand_logo&v=' . substr(hash('sha256', $logoFilename), 0, 12);
$faviconFilename = is_array($branding['favicon_image'] ?? null) ? (string) ($branding['favicon_image']['filename'] ?? '') : '';
$brandFavicon = BrandFavicon::resolve($branding['favicon_image'] ?? null, (string) Config::get('storage_private'));
$brandFaviconAvailable = $brandFavicon !== null;
$brandFaviconUrl = 'index.php?action=brand_favicon&v=' . substr(hash('sha256', $faviconFilename), 0, 12);
$reports = new ReportRepository($pdo);
$users = new UserRepository($pdo);
$mailer = new MailerService($settings);

/** Envía un reporte histórico a los destinatarios actuales y registra cada intento. */
$deliverDepartmentFile = static function (int $fileId, string $expectedRunId = '', string $batchId = '', bool $responsibleOnly = false) use ($reports, $departments, $mailer, $branding): array {
    if ($responsibleOnly && !Auth::isAdmin()) {
        throw new RuntimeException('Solo un administrador puede enviar el reporte directamente al responsable.');
    }
    if ($fileId < 1) {
        throw new InvalidArgumentException('El archivo de departamento seleccionado no es válido.');
    }
    $deliveryFile = $reports->findDepartmentFileForDelivery($fileId);
    if (!is_array($deliveryFile)) {
        throw new RuntimeException('No se encontró el archivo histórico de ese departamento.');
    }
    if ($expectedRunId !== '' && !hash_equals((string) $deliveryFile['run_id'], $expectedRunId)) {
        throw new RuntimeException('El archivo seleccionado no pertenece a la ejecución abierta. Recarga el historial.');
    }
    $departmentId = (int) ($deliveryFile['department_id'] ?? 0);
    if ($departmentId < 1) {
        throw new RuntimeException('El departamento ya no está vinculado al catálogo.');
    }
    if ((int) ($deliveryFile['department_enabled'] ?? 0) !== 1 || (int) ($deliveryFile['needs_configuration'] ?? 0) === 1) {
        $message = (int) ($deliveryFile['needs_configuration'] ?? 0) === 1
            ? 'Pendiente de configuración; el reporte se conserva, pero no se distribuye.'
            : 'Departamento deshabilitado; el reporte se conserva, pero no se distribuye.';
        if ($batchId !== '') {
            $reports->recordBulkSkip($fileId, (string) $deliveryFile['run_id'], $batchId, 'disabled', $message);
        } else {
            $reports->recordDeliverySkip($fileId, $responsibleOnly ? 'responsible' : 'department', $message);
        }
        return [
            'status' => 'disabled',
            'department' => (string) $deliveryFile['department_name'],
            'sent' => 0,
            'failed' => 0,
            'skipped' => true,
            'message' => $message,
        ];
    }
    $responsibleEmail = $departments->responsibleEmail($departmentId);
    $recipients = $responsibleOnly
        ? ($responsibleEmail !== '' ? [$responsibleEmail] : [])
        : $departments->deliveryRecipients($departmentId);
    if ($recipients === []) {
        $message = $responsibleOnly
            ? 'El departamento no tiene un correo de responsable configurado.'
            : 'Sin correo configurado.';
        if ($batchId !== '') {
            $reports->recordBulkSkip($fileId, (string) $deliveryFile['run_id'], $batchId, 'no_recipients', $message);
        } else {
            $reports->recordDeliverySkip($fileId, $responsibleOnly ? 'responsible' : 'department', $message);
        }
        return [
            'status' => 'no_recipients',
            'department' => (string) $deliveryFile['department_name'],
            'sent' => 0,
            'failed' => 0,
            'skipped' => true,
            'message' => $message,
        ];
    }

    $exportsRoot = realpath((string) Config::get('storage_exports'));
    $relativeFile = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $deliveryFile['file_path']);
    $attachment = $exportsRoot !== false ? realpath($exportsRoot . DIRECTORY_SEPARATOR . $relativeFile) : false;
    $pathIsSafe = $attachment !== false && $exportsRoot !== false
        && str_starts_with($attachment, rtrim($exportsRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
        && is_file($attachment) && is_readable($attachment);

    $delivery = ['sent' => [], 'failed' => []];
    if (!$mailer->isConfigured()) {
        $error = 'Configura los parámetros SMTP antes de enviar correos.';
        $delivery['failed'] = array_fill_keys($recipients, $error);
    } elseif (!$pathIsSafe) {
        $error = 'El reporte histórico no está disponible en el almacenamiento permanente.';
        $delivery['failed'] = array_fill_keys($recipients, $error);
    } else {
        $context = [
            'departamento' => (string) $deliveryFile['department_name'],
            'etiqueta_departamento' => (string) $deliveryFile['report_label'],
            'semana' => (string) $deliveryFile['week'],
            'anio' => (string) $deliveryFile['iso_year'],
            'fecha_inicio' => date('d/m/Y', strtotime((string) $deliveryFile['start_date'])),
            'fecha_fin' => date('d/m/Y', strtotime((string) $deliveryFile['end_date'])),
            'archivo' => (string) $deliveryFile['file_name'],
            'reporte' => (string) $deliveryFile['original_filename'],
            'empresa' => (string) $branding['company_name'],
            'aplicacion' => (string) $branding['application_name'],
            'plataforma' => (string) $branding['platform_label'],
            'lema' => (string) $branding['brand_tagline'],
            'fecha_proceso' => date('d/m/Y H:i'),
            'usuario' => (string) (Auth::user()['name'] ?? Auth::user()['username'] ?? 'Administrador'),
            'total_departamentos' => (string) count($reports->departmentFiles((string) $deliveryFile['run_id'])),
        ];
        try {
            $delivery = $mailer->sendDepartment(
                $recipients,
                (string) $attachment,
                $context,
                $responsibleEmail
            );
        } catch (Throwable $mailException) {
            $reference = ErrorLogger::capture($mailException, 'individual-mail-send');
            $safeFailure = 'No se pudo preparar el envío de correo. Contacta al administrador.'
                . ($reference !== 'unavailable' ? ' Referencia: ' . $reference . '.' : '');
            $delivery['failed'] = array_fill_keys($recipients, $safeFailure);
        }
    }

    $errorText = '';
    if ($delivery['failed'] !== []) {
        $errorText = implode(' | ', array_map(
            static fn (string $email, string $message): string => $email . ': ' . $message,
            array_keys($delivery['failed']),
            array_values($delivery['failed'])
        ));
    }
    $status = $delivery['failed'] === [] ? 'sent' : 'failed';
    $responsibleRecipientResults = null;
    if (!$responsibleOnly && $responsibleEmail !== '' && filter_var($responsibleEmail, FILTER_VALIDATE_EMAIL) !== false) {
        $responsibleKey = strtolower(trim($responsibleEmail));
        $responsibleSent = [];
        foreach (is_array($delivery['sent'] ?? null) ? $delivery['sent'] : [] as $sentEmail) {
            if (strtolower(trim((string) $sentEmail)) === $responsibleKey) {
                $responsibleSent[] = $responsibleKey;
                break;
            }
        }
        $responsibleFailed = [];
        foreach (is_array($delivery['failed'] ?? null) ? $delivery['failed'] : [] as $failedEmail => $failureReason) {
            if (strtolower(trim((string) $failedEmail)) === $responsibleKey) {
                $responsibleFailed[$responsibleKey] = is_scalar($failureReason) ? (string) $failureReason : 'Error SMTP.';
                break;
            }
        }
        if ($responsibleSent === [] && $responsibleFailed === []) {
            // La rutina de correo trabaja con la lista unificada; no debería faltar
            // el responsable, pero un resultado incompleto nunca se reporta como enviado.
            $responsibleFailed[$responsibleKey] = 'No se recibió confirmación SMTP para el responsable.';
        }
        $responsibleRecipientResults = ['sent' => $responsibleSent, 'failed' => $responsibleFailed];
    }
    $reports->updateDelivery(
        $fileId,
        $status,
        substr($errorText, 0, 1000),
        $delivery,
        $batchId !== '' ? $batchId : null,
        $responsibleOnly ? 'responsible' : 'department',
        $responsibleRecipientResults
    );

    return [
        'status' => $status,
        'department' => (string) $deliveryFile['department_name'],
        'sent' => count($delivery['sent']),
        'failed' => count($delivery['failed']),
        'sent_recipients' => array_values($delivery['sent']),
        'failed_recipients' => $delivery['failed'],
        'skipped' => false,
        'message' => $status === 'sent' ? 'Todos los correos se enviaron correctamente.' : 'El envío terminó con uno o más fallos.',
    ];
};

/** Ejecuta una operación mientras mantiene el bloqueo exclusivo de una ejecución. */
$withRunLock = static function (string $runId, callable $operation) use ($reports): mixed {
    if (preg_match('/^[a-f0-9]{32}$/', $runId) !== 1 || $reports->findRun($runId) === null) {
        throw new RuntimeException('No se pudo validar la ejecución para realizar esta operación.');
    }
    $lockDirectory = rtrim((string) Config::get('storage_private'), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'run-locks';
    if (!is_dir($lockDirectory) && !mkdir($lockDirectory, 0700, true) && !is_dir($lockDirectory)) {
        throw new RuntimeException('No se pudo preparar el bloqueo de la ejecución.');
    }
    $lock = @fopen($lockDirectory . DIRECTORY_SEPARATOR . $runId . '.lock', 'c+b');
    if (!is_resource($lock) || !flock($lock, LOCK_EX | LOCK_NB)) {
        if (is_resource($lock)) {
            fclose($lock);
        }
        throw new RuntimeException('Esta ejecución está siendo utilizada por otro proceso. Espera a que termine e inténtalo de nuevo.');
    }
    try {
        // Revalida después de adquirir el lock para evitar operar sobre una ejecución borrada.
        if ($reports->findRun($runId) === null) {
            throw new RuntimeException('La ejecución ya no existe. Actualiza el historial.');
        }
        return $operation();
    } finally {
        @flock($lock, LOCK_UN);
        fclose($lock);
    }
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string) ($_POST['action'] ?? '') === 'validate_report') {
    // Aísla la respuesta JSON de cualquier salida accidental de bibliotecas o avisos.
    ob_start();
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    try {
        Csrf::verify(isset($_POST['_token']) ? (string) $_POST['_token'] : null);
        if (!Auth::check()) {
            throw new RuntimeException('Tu sesión terminó. Inicia sesión nuevamente para validar el reporte.');
        }
        set_time_limit(300);
        if (!isset($_FILES['report']) || !is_array($_FILES['report'])) {
            throw new RuntimeException('Selecciona el reporte Excel de ZKTimeNet.');
        }
        $validationUpload = $_FILES['report'];
        $uploadError = (int) ($validationUpload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadError !== UPLOAD_ERR_OK) {
            $messages = [
                UPLOAD_ERR_INI_SIZE => 'El reporte excede upload_max_filesize.',
                UPLOAD_ERR_FORM_SIZE => 'El reporte excede el tamaño permitido.',
                UPLOAD_ERR_PARTIAL => 'La carga quedó incompleta.',
                UPLOAD_ERR_NO_FILE => 'Selecciona un archivo XLSX.',
                UPLOAD_ERR_NO_TMP_DIR => 'Falta el directorio temporal de PHP.',
                UPLOAD_ERR_CANT_WRITE => 'No se pudo escribir el archivo cargado.',
                UPLOAD_ERR_EXTENSION => 'Una extensión de PHP bloqueó la carga.',
            ];
            throw new RuntimeException($messages[$uploadError] ?? 'No se pudo recibir el archivo.');
        }
        $originalName = basename((string) ($validationUpload['name'] ?? 'reporte.xlsx'));
        $temporary = (string) ($validationUpload['tmp_name'] ?? '');
        $maxBytes = (int) Config::get('max_upload_bytes', 26214400);
        if (strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) !== 'xlsx'
            || $temporary === ''
            || !is_uploaded_file($temporary)) {
            throw new RuntimeException('La carga debe ser un archivo XLSX recibido por el formulario.');
        }
        if ((int) ($validationUpload['size'] ?? 0) < 1 || (int) ($validationUpload['size'] ?? 0) > $maxBytes) {
            throw new RuntimeException('El archivo está vacío o supera el límite de ' . number_format($maxBytes / 1024 / 1024, 0) . ' MB.');
        }

        $validation = (new DepartmentSplitter($departments))->validateEmployeeDepartments($temporary);
        if ((int) $validation['checked'] < 1) {
            throw new RuntimeException('No se pudieron identificar empleados mediante los campos ID y Nombre. Verifica que seleccionaste el XLSX original exportado por ZKTimeNet. El reporte no se procesó.');
        }
        if (!is_array($validation['week_keys'] ?? null) || $validation['week_keys'] === []) {
            throw new RuntimeException('No se pudieron identificar las fechas y semanas ISO de las secciones Departamento. Verifica el XLSX. No se procesó el reporte.');
        }
        $unassigned = $validation['unassigned'];
        $duplicateWeeks = $unassigned === []
            ? $reports->findExistingWeeks(is_array($validation['week_keys'] ?? null) ? $validation['week_keys'] : [])
            : [];
        if (ob_get_level() > 0) {
            ob_clean();
        }
        echo json_encode([
            'ok' => true,
            'checked' => (int) $validation['checked'],
            'has_unassigned' => $unassigned !== [],
            'total_unassigned' => count($unassigned),
            'employees' => array_slice($unassigned, 0, 5000),
            'truncated' => count($unassigned) > 5000,
            'has_duplicate_weeks' => $duplicateWeeks !== [],
            'duplicate_weeks' => $duplicateWeeks,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    } catch (Throwable $exception) {
        http_response_code($exception instanceof InvalidArgumentException ? 422 : 400);
        $publicError = ErrorLogger::publicMessage($exception, 'No fue posible validar los empleados del XLSX.', 'employee-department-preflight');
        if (ob_get_level() > 0) {
            ob_clean();
        }
        echo json_encode(['ok' => false, 'error' => substr($publicError, 0, 500)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

$allowedPages = ['dashboard', 'upload', 'departments', 'mail', 'branding', 'report_settings', 'system_settings', 'history', 'updates', 'users', 'account'];
if (!in_array($page, $allowedPages, true)) {
    $page = 'dashboard';
}
if (in_array($page, ['report_settings', 'system_settings', 'updates'], true) && !Auth::isAdmin()) {
    Html::flash('error', 'Solo un administrador puede modificar la configuración del sistema.');
    Html::redirect('index.php?page=dashboard');
}
// Ruta histórica: Configuración general ahora forma parte de Administración del sistema.
// Se conserva para marcadores y formularios abiertos antes de actualizar.
if ($page === 'system_settings') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        Html::redirect('index.php?page=updates');
    }
    $page = 'updates';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && in_array((string) ($_POST['action'] ?? ''), ['bulk_send_start', 'bulk_send_one', 'bulk_send_summary'], true)) {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    $jsonAction = (string) ($_POST['action'] ?? '');
    $expectedRunId = trim((string) ($_GET['run'] ?? ''));
    $authenticatedUserId = (int) (Auth::user()['id'] ?? 0);
    $batchId = strtolower(trim((string) ($_POST['batch_id'] ?? '')));
    $summaryClaimed = false;
    try {
        Csrf::verify(isset($_POST['_token']) ? (string) $_POST['_token'] : null);
        if ($authenticatedUserId < 1) {
            throw new RuntimeException('No se pudo identificar la cuenta que inició el envío masivo.');
        }
        if ($expectedRunId === '') {
            throw new InvalidArgumentException('No se indicó la ejecución del historial.');
        }
        set_time_limit(300);

        if ($jsonAction === 'bulk_send_start') {
            $newBatchId = $reports->createBulkMailBatch($expectedRunId, $authenticatedUserId);
            echo json_encode(['ok' => true, 'batch_id' => $newBatchId], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            exit;
        }

        if (!preg_match('/^[a-f0-9]{32}$/', $batchId)) {
            throw new InvalidArgumentException('El identificador del envío masivo no es válido.');
        }
        $batch = $reports->findBulkMailBatch($batchId, $authenticatedUserId, $expectedRunId);
        if (!is_array($batch)) {
            throw new RuntimeException('El envío masivo no existe o no pertenece a tu cuenta.');
        }

        if ($jsonAction === 'bulk_send_one') {
            if ((string) $batch['summary_status'] !== 'pending') {
                throw new RuntimeException('El lote de envío masivo ya fue cerrado.');
            }
            $fileId = filter_var($_POST['file_id'] ?? null, FILTER_VALIDATE_INT);
            try {
                $result = $deliverDepartmentFile((int) ($fileId ?: 0), $expectedRunId, $batchId);
                echo json_encode(['ok' => true, 'result' => $result], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            } catch (Throwable $deliveryException) {
                $publicError = ErrorLogger::publicMessage($deliveryException, 'No fue posible completar el envío. Inténtalo nuevamente o contacta al administrador.', 'bulk-mail-endpoint');
                try {
                    if ((int) ($fileId ?: 0) > 0) {
                        $reports->recordBulkFailure((int) $fileId, $expectedRunId, $batchId, $publicError);
                    }
                } catch (Throwable) {
                    // Conserva el error original si SQLite tampoco puede registrar la incidencia.
                }
                throw new RuntimeException($publicError, 0, $deliveryException);
            }
            exit;
        }

        // bulk_send_summary: cierra el lote y envía un único comprobante a la cuenta que lo inició.
        if (!$reports->claimBulkMailSummary($batchId, $authenticatedUserId, $expectedRunId)) {
            $currentBatch = $reports->findBulkMailBatch($batchId, $authenticatedUserId, $expectedRunId) ?? [];
            $currentAccount = $users->find($authenticatedUserId) ?? [];
            echo json_encode([
                'ok' => true,
                'sent' => (string) ($currentBatch['summary_status'] ?? '') === 'sent',
                'status' => (string) ($currentBatch['summary_status'] ?? 'processing'),
                'email' => (string) ($currentAccount['email'] ?? ''),
                'message' => (string) ($currentBatch['summary_error'] ?? ''),
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            exit;
        }

        $summaryClaimed = true;
        $clientIssues = json_decode((string) ($_POST['client_issues'] ?? '[]'), true);
        if (!is_array($clientIssues)) {
            $clientIssues = [];
        }
        foreach (array_slice($clientIssues, 0, 250) as $issue) {
            if (!is_array($issue)) {
                continue;
            }
            $issueFileId = filter_var($issue['file_id'] ?? null, FILTER_VALIDATE_INT);
            if ($issueFileId === false || (int) $issueFileId < 1) {
                continue;
            }
            $reason = trim((string) ($issue['reason'] ?? 'No se recibió confirmación del navegador.'));
            $file = $reports->findDepartmentFileForDelivery((int) $issueFileId);
            if (is_array($file) && hash_equals($expectedRunId, (string) $file['run_id'])) {
                $reports->recordBulkClientIssue((int) $issueFileId, $expectedRunId, $batchId, $reason);
            }
        }

        $account = $users->find($authenticatedUserId);
        $accountEmail = is_array($account) ? strtolower(trim((string) ($account['email'] ?? ''))) : '';
        if ($accountEmail === '' || filter_var($accountEmail, FILTER_VALIDATE_EMAIL) === false) {
            $reports->updateBulkMailSummaryStatus($batchId, 'no_email');
            echo json_encode(['ok' => true, 'sent' => false, 'status' => 'no_email'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            exit;
        }

        $run = $reports->findRun($expectedRunId);
        if (!is_array($run)) {
            throw new RuntimeException('No se encontró la ejecución asociada al envío masivo.');
        }
        $events = $reports->bulkMailEvents($batchId);
        $brandingForSummary = $settings->get('branding', []);
        $brandingForSummary = is_array($brandingForSummary) ? $brandingForSummary : [];
        $summary = BulkMailSummaryRenderer::render(
            $run,
            $account ?? [],
            $events,
            (string) ($brandingForSummary['company_name'] ?? 'CY ALIMENTOS'),
            (string) ($brandingForSummary['application_name'] ?? 'Control de asistencia')
        );
        try {
            $mailer->sendBulkSummary($accountEmail, $summary['subject'], $summary['html'], $summary['text']);
            $reports->updateBulkMailSummaryStatus($batchId, 'sent');
            echo json_encode(['ok' => true, 'sent' => true, 'status' => 'sent', 'email' => $accountEmail, 'stats' => $summary['stats']], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        } catch (Throwable $mailException) {
            $publicError = ErrorLogger::publicMessage($mailException, 'No se pudo enviar el comprobante de resultados. Revisa la configuración SMTP.', 'bulk-mail-summary');
            $reports->updateBulkMailSummaryStatus($batchId, 'failed', $publicError);
            echo json_encode(['ok' => true, 'sent' => false, 'status' => 'failed', 'error' => substr($publicError, 0, 500)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        }
    } catch (Throwable $exception) {
        if ($summaryClaimed && preg_match('/^[a-f0-9]{32}$/', $batchId)) {
            try {
                $reports->updateBulkMailSummaryStatus($batchId, 'failed', 'No se pudo generar el comprobante.');
            } catch (Throwable) {
                // Mantiene la respuesta original si también falla el registro del estado.
            }
        }
        http_response_code($exception instanceof \InvalidArgumentException ? 422 : 500);
        $publicError = ErrorLogger::publicMessage($exception, 'No fue posible completar la operación de envío masivo.', 'bulk-mail-endpoint');
        echo json_encode(['ok' => false, 'error' => substr($publicError, 0, 500)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        Csrf::verify(isset($_POST['_token']) ? (string) $_POST['_token'] : null);
        $postAction = (string) ($_POST['action'] ?? '');
        $administratorActions = ['save_branding', 'save_mail', 'save_report_settings', 'save_system_settings', 'save_pdf_security_settings', 'smtp_test', 'run_migrations', 'save_user', 'set_user_active', 'save_login_policy', 'unlock_user', 'regenerate_run_reports', 'resend_department_responsible', 'delete_run'];
        if (in_array($postAction, $administratorActions, true) && !Auth::isAdmin()) {
            throw new RuntimeException('Tu perfil no tiene permiso para realizar esta operación.');
        }
        switch ($postAction) {
            case 'save_user':
                $userId = isset($_POST['id']) && $_POST['id'] !== '' ? (int) $_POST['id'] : null;
                $users->save(
                    $userId,
                    (string) ($_POST['person_name'] ?? ''),
                    (string) ($_POST['username'] ?? ''),
                    (string) ($_POST['email'] ?? ''),
                    (string) ($_POST['password'] ?? ''),
                    (string) ($_POST['role'] ?? 'nominista')
                );
                Html::flash('success', $userId === null ? 'Usuario creado correctamente.' : 'Datos del usuario actualizados.');
                Html::redirect('index.php?page=users');

            case 'save_login_policy':
                $maximumAttempts = filter_var($_POST['max_login_attempts'] ?? null, FILTER_VALIDATE_INT);
                $lockoutMinutes = filter_var($_POST['lockout_minutes'] ?? null, FILTER_VALIDATE_INT);
                $storedSecurity = $settings->get('security', []);
                $storedSecurity = is_array($storedSecurity) ? $storedSecurity : [];
                $fallbackSessionMinutes = max(0, (int) ($storedSecurity['session_idle_timeout_minutes'] ?? intdiv((int) Config::get('session_idle_timeout', 1800), 60)));
                $sessionTimeoutMinutes = filter_var($_POST['session_idle_timeout_minutes'] ?? $fallbackSessionMinutes, FILTER_VALIDATE_INT);
                if ($maximumAttempts === false || $maximumAttempts < 3 || $maximumAttempts > 20) {
                    throw new RuntimeException('Los intentos permitidos deben estar entre 3 y 20.');
                }
                if ($lockoutMinutes === false || $lockoutMinutes < 1 || $lockoutMinutes > 1440) {
                    throw new RuntimeException('Los minutos de bloqueo deben estar entre 1 y 1440.');
                }
                if ($sessionTimeoutMinutes === false || $sessionTimeoutMinutes < 0 || $sessionTimeoutMinutes > 10080) {
                    throw new RuntimeException('La duración de sesión debe estar entre 0 y 10080 minutos.');
                }
                $settings->set('security', [
                    'max_login_attempts' => $maximumAttempts,
                    'lockout_minutes' => $lockoutMinutes,
                    'session_idle_timeout_minutes' => $sessionTimeoutMinutes,
                ]);
                Html::flash('success', $sessionTimeoutMinutes === 0
                    ? 'La política de acceso se actualizó. Las sesiones no vencerán por inactividad mientras el navegador permanezca abierto.'
                    : 'La política de acceso se actualizó correctamente. Las sesiones vencerán tras ' . $sessionTimeoutMinutes . ' minutos de inactividad.');
                Html::redirect('index.php?page=users');

            case 'unlock_user':
                $users->unlock((int) ($_POST['id'] ?? 0));
                Html::flash('success', 'La cuenta se desbloqueó. Se invalidaron las sesiones anteriores de ese usuario.');
                Html::redirect('index.php?page=users');

            case 'set_user_active':
                $userId = (int) ($_POST['id'] ?? 0);
                if ($userId === (int) (Auth::user()['id'] ?? 0)) {
                    throw new RuntimeException('No puedes desactivar la cuenta con la que tienes abierta esta sesión.');
                }
                $active = (string) ($_POST['active'] ?? '0') === '1';
                $users->setActive($userId, $active, (int) (Auth::user()['id'] ?? 0));
                Html::flash('success', $active ? 'Usuario activado.' : 'Usuario desactivado.');
                Html::redirect('index.php?page=users');

            case 'save_own_email':
                $currentUserId = (int) (Auth::user()['id'] ?? 0);
                $users->saveOwnEmail($currentUserId, (string) ($_POST['email'] ?? ''));
                Html::flash('success', trim((string) ($_POST['email'] ?? '')) === ''
                    ? 'Se eliminó el correo de tu cuenta. Ya no recibirás comprobantes de envíos masivos.'
                    : 'El correo de tu cuenta se actualizó correctamente.');
                Html::redirect('index.php?page=account');

            case 'change_own_password':
                $currentUserId = (int) (Auth::user()['id'] ?? 0);
                $newSessionVersion = $users->changeOwnPassword(
                    $currentUserId,
                    (string) ($_POST['current_password'] ?? ''),
                    (string) ($_POST['new_password'] ?? ''),
                    (string) ($_POST['confirm_password'] ?? '')
                );
                session_regenerate_id(true);
                Auth::updateCurrentSessionVersion($newSessionVersion);
                Html::flash('success', 'Tu contraseña se actualizó correctamente.');
                Html::redirect('index.php?page=account');

            case 'delete_run':
                if (!Auth::isAdmin()) {
                    throw new RuntimeException('Solo un administrador puede eliminar ejecuciones del historial.');
                }
                $runId = strtolower(trim((string) ($_POST['run_id'] ?? '')));
                if (preg_match('/^[a-f0-9]{32}$/', $runId) !== 1) {
                    throw new InvalidArgumentException('La ejecución seleccionada no tiene un identificador válido.');
                }
                $runToDelete = $reports->findRun($runId);
                if ($runToDelete === null) {
                    throw new RuntimeException('La ejecución ya no existe o fue eliminada anteriormente.');
                }
                $runLockDirectory = rtrim((string) Config::get('storage_private'), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'run-locks';
                if (!is_dir($runLockDirectory) && !mkdir($runLockDirectory, 0700, true) && !is_dir($runLockDirectory)) {
                    throw new RuntimeException('No se pudo preparar el bloqueo de la ejecución.');
                }
                $runLockPath = $runLockDirectory . DIRECTORY_SEPARATOR . $runId . '.lock';
                $runLock = @fopen($runLockPath, 'c+b');
                if (!is_resource($runLock) || !flock($runLock, LOCK_EX | LOCK_NB)) {
                    if (is_resource($runLock)) {
                        fclose($runLock);
                    }
                    throw new RuntimeException('Esta ejecución se está regenerando. Espera a que termine antes de eliminarla.');
                }
                $stagedArtifacts = [];
                try {
                    $stagedArtifacts = RunArtifactDeletion::stage($runId, [
                        ['root' => (string) Config::get('storage_exports'), 'name' => $runId, 'type' => 'directory'],
                        ['root' => __DIR__ . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'exports', 'name' => $runId, 'type' => 'directory'],
                        ['root' => (string) Config::get('storage_uploads'), 'name' => $runId . '.xlsx', 'type' => 'file'],
                        ['root' => __DIR__ . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads', 'name' => $runId . '.xlsx', 'type' => 'file'],
                    ]);
                    $deletedRun = $reports->deleteRun($runId);
                    if ($deletedRun === null) {
                        throw new RuntimeException('La ejecución ya no existe o fue eliminada por otra solicitud.');
                    }
                    $purged = RunArtifactDeletion::purge($stagedArtifacts);
                    if (!$purged) {
                        ErrorLogger::capture(new RuntimeException('Quedaron archivos temporales por purgar después de una eliminación de ejecución.'), 'report-run-purge');
                        Html::flash('warning', 'La ejecución y sus registros de base de datos se eliminaron. Algunos archivos quedaron pendientes de limpieza en almacenamiento privado; contacta al administrador.');
                    } else {
                        Html::flash('success', 'La semana ' . (string) $deletedRun['week'] . ' de ' . (string) $deletedRun['iso_year'] . ' se eliminó permanentemente, incluidos sus PDF, ZIP, XLSX original, historial de correos y lotes de envío. Ya puedes volver a procesarla.');
                    }
                } catch (Throwable $deleteException) {
                    RunArtifactDeletion::restore($stagedArtifacts);
                    throw $deleteException;
                } finally {
                    @flock($runLock, LOCK_UN);
                    fclose($runLock);
                }
                Html::redirect('index.php?page=history');

            case 'rename_run_original_filename':
                $runId = trim((string) ($_POST['run_id'] ?? ''));
                $newFilename = $reports->renameRunOriginalFilename($runId, (string) ($_POST['filename_base'] ?? ''));
                Html::flash('success', 'Nombre del archivo actualizado: ' . $newFilename . '.');
                Html::redirect('index.php?page=history&run=' . rawurlencode($runId));

            case 'save_department':
                $id = isset($_POST['id']) && $_POST['id'] !== '' ? (int) $_POST['id'] : null;
                $emails = preg_split('/[\r\n,;]+/', (string) ($_POST['recipients'] ?? '')) ?: [];
                $departments->save(
                    $id,
                    (string) ($_POST['report_label'] ?? ''),
                    (string) ($_POST['display_name'] ?? ''),
                    (string) ($_POST['responsible_email'] ?? ''),
                    isset($_POST['enabled']),
                    (int) ($_POST['position'] ?? 0),
                    $emails
                );
                Html::flash('success', 'Departamento y destinatarios guardados.');
                Html::redirect('index.php?page=departments');

            case 'delete_department':
                $departments->delete((int) ($_POST['id'] ?? 0));
                Html::flash('success', 'Departamento eliminado del catálogo. Los reportes históricos se conservan.');
                Html::redirect('index.php?page=departments');

            case 'save_branding':
                $fields = [
                    'company_name' => ['Nombre de la empresa', 100],
                    'brand_mark' => ['Texto del logotipo', 8],
                    'brand_tagline' => ['Lema o descripción', 120],
                    'platform_label' => ['Etiqueta de plataforma', 80],
                    'module_label' => ['Nombre del módulo', 80],
                    'application_name' => ['Nombre de la aplicación', 100],
                    'footer_text' => ['Texto del pie de página', 160],
                ];
                $newBranding = [];
                foreach ($fields as $key => [$label, $maxLength]) {
                    $value = trim((string) ($_POST[$key] ?? ''));
                    $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?? '';
                    if ($value === '' || strlen($value) > $maxLength) {
                        throw new InvalidArgumentException($label . ' es obligatorio y admite hasta ' . $maxLength . ' caracteres.');
                    }
                    $newBranding[$key] = $value;
                }

                $previousBranding = $branding;
                $oldLogo = $previousBranding['logo_image'] ?? null;
                $oldFavicon = $previousBranding['favicon_image'] ?? null;
                $newLogo = null;
                $newFavicon = null;
                $logoMetadata = $oldLogo;
                $faviconMetadata = $oldFavicon;

                try {
                    $logoUpload = $_FILES['brand_logo'] ?? null;
                    if (is_array($logoUpload) && (int) ($logoUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        $newLogo = BrandLogo::store($logoUpload, (string) Config::get('storage_private'));
                        $logoMetadata = $newLogo;
                    } elseif (isset($_POST['remove_brand_logo'])) {
                        $logoMetadata = null;
                    }

                    $faviconUpload = $_FILES['brand_favicon'] ?? null;
                    if (is_array($faviconUpload) && (int) ($faviconUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        $newFavicon = BrandFavicon::store($faviconUpload, (string) Config::get('storage_private'));
                        $faviconMetadata = $newFavicon;
                    } elseif (isset($_POST['remove_brand_favicon'])) {
                        $faviconMetadata = null;
                    }

                    $newBranding['logo_image'] = $logoMetadata;
                    $newBranding['favicon_image'] = $faviconMetadata;

                    $pdo->beginTransaction();
                    $settings->set('branding', $newBranding);
                    $savedSmtp = $settings->get('smtp', []);
                    if (is_array($savedSmtp) && trim((string) ($savedSmtp['from_name'] ?? '')) !== ''
                        && strcasecmp(trim((string) $savedSmtp['from_name']), (string) ($previousBranding['company_name'] ?? '')) === 0) {
                        $savedSmtp['from_name'] = $newBranding['company_name'];
                        $settings->set('smtp', $savedSmtp);
                    }
                    // Si el pie sigue siendo el valor de fábrica, convertirlo a una variable dinámica.
                    // Los pies personalizados por el usuario se conservan sin modificaciones.
                    $savedTemplate = $settings->template();
                    $legacyDefaultFooter = "Saludos,\n{{empresa}}\nControl de asistencia";
                    if (trim((string) ($savedTemplate['footer_template'] ?? '')) === $legacyDefaultFooter) {
                        $settings->saveTemplate(
                            (string) $savedTemplate['subject_template'],
                            (string) $savedTemplate['body_template'],
                            "Saludos,\n{{empresa}}\n{{aplicacion}}"
                        );
                    }
                    $pdo->commit();
                } catch (Throwable $saveException) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    if ($newLogo !== null) {
                        BrandLogo::delete($newLogo, (string) Config::get('storage_private'));
                    }
                    if ($newFavicon !== null) {
                        BrandFavicon::delete($newFavicon, (string) Config::get('storage_private'));
                    }
                    throw $saveException;
                }

                if ($oldLogo !== $logoMetadata) {
                    BrandLogo::delete($oldLogo, (string) Config::get('storage_private'));
                }
                if ($oldFavicon !== $faviconMetadata) {
                    BrandFavicon::delete($oldFavicon, (string) Config::get('storage_private'));
                }
                $branding = array_replace($brandingDefaults, $newBranding);
                Html::flash('success', 'Identidad visual guardada. Se aplicará en el panel y el acceso.');
                Html::redirect('index.php?page=branding');

            case 'save_system_settings':
                $submittedTimezone = $_POST['timezone'] ?? TimezoneSettings::PHP_DEFAULT;
                if (!is_string($submittedTimezone) || !TimezoneSettings::isValidSelection(trim($submittedTimezone))) {
                    throw new InvalidArgumentException('Selecciona una zona horaria disponible en PHP.');
                }
                $timezoneSelection = TimezoneSettings::normalize($submittedTimezone);
                $systemSettings = $settings->get('system', []);
                $systemSettings = is_array($systemSettings) ? $systemSettings : [];
                $systemSettings['timezone'] = $timezoneSelection;
                $settings->set('system', $systemSettings);
                if ($timezoneSelection !== TimezoneSettings::PHP_DEFAULT) {
                    TimezoneSettings::apply($timezoneSelection);
                }
                Html::flash('success', $timezoneSelection === TimezoneSettings::PHP_DEFAULT
                    ? 'La zona horaria se configuró para utilizar el valor activo de PHP (php.ini).'
                    : 'La zona horaria de la aplicación se actualizó a ' . $timezoneSelection . '.');
                Html::redirect('index.php?page=updates');

            case 'save_pdf_security_settings':
                $currentPdfSecurity = $settings->get(PdfSecuritySettings::SETTING_KEY, PdfSecuritySettings::defaults());
                $newPdfSecurity = PdfSecuritySettings::fromPost($_POST, $currentPdfSecurity);
                $settings->set(PdfSecuritySettings::SETTING_KEY, $newPdfSecurity);
                Html::flash('success', 'Las restricciones y permisos PDF se guardaron. Se aplicarán a los próximos reportes y a los que regeneres desde el historial.');
                Html::redirect('index.php?page=updates');

            case 'save_report_settings':
                $reportSettings = [
                    'calculate_late_early' => isset($_POST['calculate_late_early']) && (string) $_POST['calculate_late_early'] === '1',
                ];
                $settings->set('reports', $reportSettings);
                Html::flash('success', $reportSettings['calculate_late_early']
                    ? 'La configuración de puntualidad se guardó. Los próximos reportes y sus regeneraciones calcularán Tarde / Temprano automáticamente.'
                    : 'La configuración de puntualidad se guardó. Los próximos reportes conservarán la columna Tarde / Temprano original de ZKTimeNet.');
                Html::redirect('index.php?page=report_settings');

            case 'save_mail':
                $smtp = $settings->get('smtp', []);
                if (!is_array($smtp)) {
                    $smtp = [];
                }
                $host = trim((string) ($_POST['host'] ?? ''));
                $fromEmail = trim((string) ($_POST['from_email'] ?? ''));
                $username = trim((string) ($_POST['username'] ?? ''));
                $port = (int) ($_POST['port'] ?? 587);
                $encryption = (string) ($_POST['encryption'] ?? 'tls');
                if ($host === '' || strlen($host) > 255 || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL) || $port < 1 || $port > 65535 || !in_array($encryption, ['none', 'tls', 'ssl'], true)) {
                    throw new InvalidArgumentException('Revisa el host, puerto, cifrado y correo remitente SMTP.');
                }
                $password = (string) ($_POST['password'] ?? '');
                if (strlen($password) > 4096) {
                    throw new InvalidArgumentException('La contraseña SMTP supera el tamaño permitido.');
                }
                $replyToRaw = trim((string) ($_POST['reply_to'] ?? ''));
                $replyToItems = preg_split('/[,;\\s]+/', $replyToRaw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $replyTo = [];
                foreach ($replyToItems as $replyAddress) {
                    $replyAddress = strtolower(trim($replyAddress));
                    if (strlen($replyAddress) > 254 || !filter_var($replyAddress, FILTER_VALIDATE_EMAIL)) {
                        throw new InvalidArgumentException('Responder a contiene una dirección no válida: ' . substr($replyAddress, 0, 100));
                    }
                    $replyTo[$replyAddress] = $replyAddress;
                    if (count($replyTo) > 50) {
                        throw new InvalidArgumentException('Responder a admite un máximo de 50 direcciones.');
                    }
                }
                $replyTo = array_values($replyTo);
                $subjectTemplate = trim((string) ($_POST['subject_template'] ?? ''));
                $bodyTemplate = (string) ($_POST['body_template'] ?? '');
                $footerTemplate = (string) ($_POST['footer_template'] ?? '');
                if ($subjectTemplate === '' || strlen($subjectTemplate) > 250 || strlen($bodyTemplate) > 20000 || strlen($footerTemplate) > 10000) {
                    throw new InvalidArgumentException('Revisa las plantillas: asunto máximo 250 caracteres, cuerpo 20,000 y pie 10,000.');
                }
                $encrypted = (string) ($smtp['password_encrypted'] ?? '');
                if (isset($_POST['clear_password'])) {
                    $encrypted = '';
                } elseif ($password !== '') {
                    $encrypted = SecretVault::encrypt($password);
                }
                $oldSignature = $smtp['signature_image'] ?? null;
                $newSignature = null;
                $signatureMetadata = $oldSignature;
                $signatureUpload = $_FILES['signature_image'] ?? null;
                if (is_array($signatureUpload) && (int) ($signatureUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $newSignature = SignatureImage::store($signatureUpload, (string) Config::get('storage_private'));
                    $signatureMetadata = $newSignature;
                } elseif (isset($_POST['remove_signature_image'])) {
                    $signatureMetadata = null;
                }
                try {
                    $pdo->beginTransaction();
                    $settings->set('smtp', [
                        'host' => $host,
                        'port' => $port,
                        'encryption' => $encryption,
                        'username' => $username,
                        'password_encrypted' => $encrypted,
                        'from_email' => $fromEmail,
                        'from_name' => trim((string) ($_POST['from_name'] ?? $branding['company_name'])),
                        'reply_to' => $replyTo,
                        'department_recipients_reply_to' => isset($_POST['department_recipients_reply_to']),
                        'signature_image' => $signatureMetadata,
                        'timeout' => max(5, min(60, (int) ($_POST['timeout'] ?? 20))),
                    ]);
                    $settings->saveTemplate($subjectTemplate, $bodyTemplate, $footerTemplate);
                    $pdo->commit();
                } catch (Throwable $saveException) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    if ($newSignature !== null) {
                        SignatureImage::delete($newSignature, (string) Config::get('storage_private'));
                    }
                    throw $saveException;
                }
                if ($oldSignature !== $signatureMetadata) {
                    SignatureImage::delete($oldSignature, (string) Config::get('storage_private'));
                }
                Html::flash('success', 'Configuración SMTP, firma y plantillas guardadas.');
                Html::redirect('index.php?page=mail');

            case 'smtp_test':
                $recipient = trim((string) ($_POST['test_recipient'] ?? ''));
                $mailer->test($recipient);
                Html::flash('success', 'Correo de prueba enviado a ' . $recipient . '.');
                Html::redirect('index.php?page=mail');

            case 'resend_department_file':
                $fileId = filter_var($_POST['file_id'] ?? null, FILTER_VALIDATE_INT);
                $candidateFile = $reports->findDepartmentFileForDelivery((int) ($fileId ?: 0));
                if (!is_array($candidateFile)) {
                    throw new RuntimeException('No se encontró el archivo histórico de ese departamento.');
                }
                $delivery = $withRunLock((string) $candidateFile['run_id'], fn (): array => $deliverDepartmentFile((int) ($fileId ?: 0), (string) ($_GET['run'] ?? '')));
                if (($delivery['status'] ?? '') === 'disabled') {
                    Html::flash('warning', $delivery['message'] . ' No se envió ningún correo.');
                } elseif (($delivery['status'] ?? '') === 'no_recipients') {
                    Html::flash('error', 'Este departamento no tiene correos configurados.');
                } elseif (($delivery['status'] ?? '') === 'sent') {
                    Html::flash('success', 'Correo enviado correctamente a ' . (int) $delivery['sent'] . ' destinatario(s) de ' . $delivery['department'] . '.');
                } else {
                    Html::flash('error', 'Envío finalizado con incidencias: ' . (int) $delivery['sent'] . ' enviado(s), ' . (int) $delivery['failed'] . ' fallido(s). Revisa la auditoría de entrega.');
                }
                $deliveryFile = $reports->findDepartmentFileForDelivery((int) ($fileId ?: 0));
                Html::redirect('index.php?page=history&run=' . rawurlencode((string) ($deliveryFile['run_id'] ?? '')));

            case 'resend_department_responsible':
                // La acción está restringida en la lista de acciones administrativas y se valida nuevamente al enviar.
                if (!Auth::isAdmin()) {
                    throw new RuntimeException('Solo un administrador puede enviar el reporte directamente al responsable.');
                }
                $fileId = filter_var($_POST['file_id'] ?? null, FILTER_VALIDATE_INT);
                $candidateFile = $reports->findDepartmentFileForDelivery((int) ($fileId ?: 0));
                if (!is_array($candidateFile)) {
                    throw new RuntimeException('No se encontró el archivo histórico de ese departamento.');
                }
                $delivery = $withRunLock((string) $candidateFile['run_id'], fn (): array => $deliverDepartmentFile((int) ($fileId ?: 0), (string) ($_GET['run'] ?? ''), '', true));
                if (($delivery['status'] ?? '') === 'disabled') {
                    Html::flash('warning', $delivery['message'] . ' No se envió ningún correo.');
                } elseif (($delivery['status'] ?? '') === 'no_recipients') {
                    Html::flash('error', 'Este departamento no tiene un correo de responsable configurado.');
                } elseif (($delivery['status'] ?? '') === 'sent') {
                    Html::flash('success', 'Correo enviado correctamente al responsable de ' . $delivery['department'] . '.');
                } else {
                    Html::flash('error', 'El envío al responsable terminó con incidencias. Revisa la auditoría de entrega.');
                }
                $deliveryFile = $reports->findDepartmentFileForDelivery((int) ($fileId ?: 0));
                Html::redirect('index.php?page=history&run=' . rawurlencode((string) ($deliveryFile['run_id'] ?? '')));

            case 'regenerate_run_reports':
                set_time_limit(600);
                $runId = strtolower(trim((string) ($_POST['run_id'] ?? '')));
                if (preg_match('/^[a-f0-9]{32}$/', $runId) !== 1) {
                    throw new InvalidArgumentException('La ejecución seleccionada no tiene un identificador válido.');
                }
                $run = $reports->findRun($runId);
                if ($run === null) {
                    throw new RuntimeException('No se encontró la ejecución que deseas regenerar.');
                }
                $sourceResolution = RunSourceResolver::resolve(
                    $runId,
                    (string) Config::get('storage_exports'),
                    (string) Config::get('storage_uploads')
                );
                if ($sourceResolution === null) {
                    throw new RuntimeException('No se encontró el XLSX original de esta ejecución. Se buscó la copia privada del reporte y la carga histórica asociada a su identificador.');
                }
                $runDirectory = $sourceResolution['run_directory'];
                $sourcePath = $sourceResolution['path'];

                // Bloqueo compartido con la eliminación: se aloja fuera del directorio del reporte
                // para que IIS/Windows pueda renombrar y purgar el directorio de forma segura.
                $runLockDirectory = rtrim((string) Config::get('storage_private'), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'run-locks';
                if (!is_dir($runLockDirectory) && !mkdir($runLockDirectory, 0700, true) && !is_dir($runLockDirectory)) {
                    throw new RuntimeException('No se pudo preparar el bloqueo de la ejecución.');
                }
                $regenerationLockPath = $runLockDirectory . DIRECTORY_SEPARATOR . $runId . '.lock';
                $regenerationLock = @fopen($regenerationLockPath, 'c+b');
                if (!is_resource($regenerationLock) || !flock($regenerationLock, LOCK_EX | LOCK_NB)) {
                    if (is_resource($regenerationLock)) {
                        fclose($regenerationLock);
                    }
                    throw new RuntimeException('Esta ejecución ya se está regenerando. Espera a que termine y actualiza el historial.');
                }

                $generationDirectory = '';
                $generationPersisted = false;
                try {
                    // Promueve la fuente histórica uploads/{runId}.xlsx a la carpeta de
                    // ejecución para que futuras regeneraciones y respaldos usen la ruta canónica.
                    if (($sourceResolution['storage'] ?? '') === 'uploads') {
                        $canonicalSource = $runDirectory . DIRECTORY_SEPARATOR . 'source.xlsx';
                        if (file_exists($canonicalSource) || is_link($canonicalSource)) {
                            throw new RuntimeException('La carpeta de la ejecución ya contiene una ruta source.xlsx inesperada.');
                        }
                        $sourceCopyTemporary = $runDirectory . DIRECTORY_SEPARATOR . '.source-copy-' . bin2hex(random_bytes(8)) . '.tmp';
                        try {
                            if (!copy($sourcePath, $sourceCopyTemporary)) {
                                throw new RuntimeException('No se pudo conservar el XLSX histórico dentro de la ejecución.');
                            }
                            $originalHash = hash_file('sha256', $sourcePath);
                            $copyHash = hash_file('sha256', $sourceCopyTemporary);
                            if (!is_string($originalHash) || !is_string($copyHash) || !hash_equals($originalHash, $copyHash)) {
                                throw new RuntimeException('La copia del XLSX histórico no superó la verificación SHA-256.');
                            }
                            if (!rename($sourceCopyTemporary, $canonicalSource)) {
                                throw new RuntimeException('No se pudo publicar la copia privada del XLSX histórico.');
                            }
                            @chmod($canonicalSource, 0600);
                            $resolvedCanonicalSource = realpath($canonicalSource);
                            if ($resolvedCanonicalSource === false
                                || dirname($resolvedCanonicalSource) !== $runDirectory
                                || !is_file($resolvedCanonicalSource)
                                || !is_readable($resolvedCanonicalSource)) {
                                throw new RuntimeException('La copia privada del XLSX histórico no quedó disponible.');
                            }
                            $sourcePath = $resolvedCanonicalSource;
                        } finally {
                            if (is_file($sourceCopyTemporary)) {
                                @unlink($sourceCopyTemporary);
                            }
                        }
                    }

                    $generationName = 'regen-' . date('Ymd-His') . '-' . bin2hex(random_bytes(5));
                    $generationDirectory = $runDirectory . DIRECTORY_SEPARATOR . $generationName;
                    if (!mkdir($generationDirectory, 0700, true) && !is_dir($generationDirectory)) {
                        throw new RuntimeException('No se pudo preparar el área temporal de regeneración.');
                    }
                    $logoForReport = BrandLogo::resolve($branding['logo_image'] ?? null, (string) Config::get('storage_private'));
                    $createdAt = strtotime((string) ($run['created_at'] ?? ''));
                    $storedPresentation = [];
                    $presentationMetadataPath = realpath($runDirectory . DIRECTORY_SEPARATOR . 'presentation.json');
                    if ($presentationMetadataPath !== false
                        && dirname($presentationMetadataPath) === $runDirectory
                        && is_file($presentationMetadataPath)
                        && is_readable($presentationMetadataPath)
                        && (int) filesize($presentationMetadataPath) <= 16384) {
                        $presentationMetadataJson = file_get_contents($presentationMetadataPath);
                        $decodedPresentation = is_string($presentationMetadataJson) ? json_decode($presentationMetadataJson, true) : null;
                        $storedPresentation = is_array($decodedPresentation) ? $decodedPresentation : [];
                    }
                    $storedAuthor = trim((string) ($storedPresentation['created_by'] ?? $run['created_by_name'] ?? 'Usuario no disponible'));
                    $storedAuthor = preg_replace('/[\x00-\x1F\x7F]/u', '', $storedAuthor) ?? '';
                    $storedDate = trim((string) ($storedPresentation['generated_on'] ?? ''));
                    if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $storedDate) !== 1) {
                        $storedDate = $createdAt !== false ? date('d/m/Y', $createdAt) : date('d/m/Y');
                    }
                    $presentation = [
                        'created_by' => $storedAuthor !== '' ? substr($storedAuthor, 0, 120) : 'Usuario no disponible',
                        'generated_on' => $storedDate,
                        'calculate_late_early' => ($reportSettings['calculate_late_early'] ?? false) === true,
                        'logo' => $logoForReport === null ? null : [
                            'path' => $logoForReport['path'],
                            'mime' => $logoForReport['mime'],
                            'filename' => $logoForReport['filename'],
                        ],
                    ];
                    $splitter = new DepartmentSplitter($departments);
                    $result = $splitter->split($sourcePath, $generationDirectory, $presentation);
                    $result = (new PdfReportGenerator())->convertSplitResult(
                        $result,
                        $generationDirectory,
                        array_merge($presentation, [
                            'company_name' => (string) ($branding['company_name'] ?? ''),
                            'application_name' => (string) ($branding['application_name'] ?? 'Control de asistencia'),
                            'source_filename' => (string) ($run['original_filename'] ?? ''),
                            'pdf_security' => PdfSecuritySettings::resolveForGeneration($settings->get(PdfSecuritySettings::SETTING_KEY, PdfSecuritySettings::defaults())),
                        ])
                    );
                    $replacementFiles = [];
                    foreach ($result['files'] as $file) {
                        $recipients = $departments->deliveryRecipients((int) $file['department_id']);
                        $isEnabledForDelivery = !empty($file['department_enabled']) && empty($file['needs_configuration']);
                        $deliveryStatus = !$isEnabledForDelivery
                            ? 'disabled'
                            : ($recipients === [] ? 'no_recipients' : 'not_requested');
                        $relativeInGeneration = substr($file['absolute_path'], strlen($generationDirectory . DIRECTORY_SEPARATOR));
                        if ($relativeInGeneration === '' || str_starts_with($relativeInGeneration, '..')) {
                            throw new RuntimeException('La regeneración produjo una ruta de archivo inesperada.');
                        }
                        $relativeInGeneration = str_replace(DIRECTORY_SEPARATOR, '/', $relativeInGeneration);
                        $replacementFiles[] = [
                            'department_id' => $file['department_id'],
                            'report_label' => $file['report_label'],
                            'department_name' => $file['department_name'],
                            'file_name' => $file['file_name'],
                            'relative_path' => $runId . '/' . $generationName . '/' . $relativeInGeneration,
                            'recipients' => $recipients,
                            'delivery_status' => $deliveryStatus,
                        ];
                    }
                    $relativeArchivePath = $runId . '/' . $generationName . '/' . $result['zip_name'];
                    $oldOutputPaths = $reports->replaceRunOutputs($runId, [
                        'archive_name' => $result['zip_name'],
                        'archive_path' => $relativeArchivePath,
                        'week' => implode(', ', $result['weeks']),
                        'year' => $result['iso_year'],
                        'week_keys' => $result['week_keys'] ?? [],
                        'start_date' => $result['start_date'],
                        'end_date' => $result['end_date'],
                    ], $replacementFiles);
                    $generationPersisted = true;

                    $removePreviousOutput = static function (string $relativePath) use ($exportsRoot, $runDirectory): void {
                        $relativePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, trim($relativePath));
                        if ($relativePath === '' || str_contains($relativePath, '..')) {
                            return;
                        }
                        $candidate = $exportsRoot . DIRECTORY_SEPARATOR . $relativePath;
                        $resolved = realpath($candidate);
                        if ($resolved === false || !str_starts_with($resolved, rtrim($runDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) || !is_file($resolved)) {
                            return;
                        }
                        @unlink($resolved);
                        $directory = dirname($resolved);
                        while ($directory !== $runDirectory
                            && str_starts_with($directory, rtrim($runDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
                            && is_dir($directory)) {
                            $entries = scandir($directory);
                            if (!is_array($entries) || count($entries) > 2) {
                                break;
                            }
                            @rmdir($directory);
                            $directory = dirname($directory);
                        }
                    };
                    $pathsToRemove = array_merge(
                        [$oldOutputPaths['archive_path'] ?? ''],
                        $oldOutputPaths['department_paths'] ?? []
                    );
                    foreach (array_unique($pathsToRemove) as $oldPath) {
                        $removePreviousOutput((string) $oldPath);
                    }

                    $regenerationMessage = 'Reporte regenerado correctamente: ' . count($replacementFiles) . ' PDF y el ZIP general con PDF fueron reemplazados. Se conservó la auditoría de correos anteriores; los archivos nuevos están disponibles para descargar y reenviar.';
                    if ($logoForReport !== null && (int) ($result['logo_embedded_count'] ?? 0) < count($replacementFiles)) {
                        $regenerationMessage .= ' El logotipo no se pudo incorporar al PDF en este servidor; instala o habilita GD para convertir imágenes PNG, GIF o WebP, o carga un logotipo JPG.';
                    }
                    Html::flash('success', $regenerationMessage);
                    Html::redirect('index.php?page=history&run=' . rawurlencode($runId));
                } catch (Throwable $regenerationException) {
                    if (!$generationPersisted && $generationDirectory !== '') {
                        DepartmentSplitter::removeDirectory($generationDirectory);
                    }
                    throw $regenerationException;
                } finally {
                    @flock($regenerationLock, LOCK_UN);
                    fclose($regenerationLock);
                }

            case 'process_report':
                set_time_limit(300);
                if (!isset($_FILES['report']) || !is_array($_FILES['report'])) {
                    throw new RuntimeException('Selecciona el reporte Excel de ZKTimeNet.');
                }
                $upload = $_FILES['report'];
                $uploadError = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
                if ($uploadError !== UPLOAD_ERR_OK) {
                    $messages = [UPLOAD_ERR_INI_SIZE => 'El reporte excede upload_max_filesize.', UPLOAD_ERR_FORM_SIZE => 'El reporte excede el tamaño permitido.', UPLOAD_ERR_PARTIAL => 'La carga quedó incompleta.', UPLOAD_ERR_NO_FILE => 'Selecciona un archivo XLSX.', UPLOAD_ERR_NO_TMP_DIR => 'Falta el directorio temporal de PHP.', UPLOAD_ERR_CANT_WRITE => 'No se pudo escribir el archivo cargado.', UPLOAD_ERR_EXTENSION => 'Una extensión de PHP bloqueó la carga.'];
                    throw new RuntimeException($messages[$uploadError] ?? 'No se pudo recibir el archivo.');
                }
                $originalName = basename((string) ($upload['name'] ?? 'reporte.xlsx'));
                $temporary = (string) ($upload['tmp_name'] ?? '');
                $maxBytes = (int) Config::get('max_upload_bytes', 26214400);
                if (strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) !== 'xlsx' || $temporary === '' || !is_uploaded_file($temporary)) {
                    throw new RuntimeException('La carga debe ser un archivo XLSX recibido por el formulario.');
                }
                if ((int) ($upload['size'] ?? 0) < 1 || (int) ($upload['size'] ?? 0) > $maxBytes) {
                    throw new RuntimeException('El archivo está vacío o supera el límite de ' . number_format($maxBytes / 1024 / 1024, 0) . ' MB.');
                }
                // Defensa en profundidad: aunque se omita JavaScript o se invoque el POST
                // directamente, ningún XLSX se procesa si contiene empleados sin área.
                $assignmentValidation = (new DepartmentSplitter($departments))->validateEmployeeDepartments($temporary);
                if ((int) $assignmentValidation['checked'] < 1) {
                    throw new RuntimeException('No se pudieron identificar empleados mediante los campos ID y Nombre. Verifica el formato del XLSX. No se procesó el reporte.');
                }
                if ($assignmentValidation['unassigned'] !== []) {
                    $firstIssues = array_slice($assignmentValidation['unassigned'], 0, 5);
                    $examples = implode('; ', array_map(
                        static fn (array $employee): string => (string) $employee['employee_number'] . ' - ' . (string) $employee['name'],
                        $firstIssues
                    ));
                    throw new RuntimeException('No se procesó el reporte: se encontraron ' . count($assignmentValidation['unassigned']) . ' empleado(s) sin departamento. Corrige su asignación en ZKTimeNet y vuelve a exportar. Ejemplos: ' . $examples . '.');
                }
                // Esta comprobación ocurre después de validar empleados y antes de mover el XLSX
                // o generar archivos. createRun vuelve a comprobar dentro de BEGIN IMMEDIATE.
                if (!is_array($assignmentValidation['week_keys'] ?? null) || $assignmentValidation['week_keys'] === []) {
                    throw new RuntimeException('No se pudieron identificar las semanas ISO del XLSX. No se procesó el reporte.');
                }
                $reports->assertWeeksAvailable($assignmentValidation['week_keys']);
                $runId = bin2hex(random_bytes(16));
                $runDirectory = rtrim((string) Config::get('storage_exports'), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $runId;
                if (!mkdir($runDirectory, 0700, true) && !is_dir($runDirectory)) {
                    throw new RuntimeException('No se pudo crear el directorio de la ejecución.');
                }
                $uploadedPath = rtrim((string) Config::get('storage_uploads'), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $runId . '.xlsx';
                if (!move_uploaded_file($temporary, $uploadedPath)) {
                    DepartmentSplitter::removeDirectory($runDirectory);
                    throw new RuntimeException('No se pudo mover el reporte al almacenamiento temporal privado.');
                }
                $sourcePath = $runDirectory . DIRECTORY_SEPARATOR . 'source.xlsx';
                if (!copy($uploadedPath, $sourcePath)) {
                    @unlink($uploadedPath);
                    DepartmentSplitter::removeDirectory($runDirectory);
                    throw new RuntimeException('No se pudo conservar una copia privada del XLSX original para regeneraciones futuras.');
                }
                @chmod($sourcePath, 0600);
                $runPersisted = false;
                try {
                    $currentUser = Auth::user() ?? [];
                    $logoForReport = BrandLogo::resolve($branding['logo_image'] ?? null, (string) Config::get('storage_private'));
                    $presentation = [
                        'created_by' => trim((string) ($currentUser['name'] ?? $currentUser['username'] ?? '')),
                        'generated_on' => date('d/m/Y'),
                        'calculate_late_early' => ($reportSettings['calculate_late_early'] ?? false) === true,
                        'logo' => $logoForReport === null ? null : [
                            'path' => $logoForReport['path'],
                            'mime' => $logoForReport['mime'],
                            'filename' => $logoForReport['filename'],
                        ],
                    ];
                    $presentationMetadata = json_encode([
                        'created_by' => $presentation['created_by'],
                        'generated_on' => $presentation['generated_on'],
                    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    $presentationMetadataPath = $runDirectory . DIRECTORY_SEPARATOR . 'presentation.json';
                    $metadataBytes = file_put_contents($presentationMetadataPath, $presentationMetadata, LOCK_EX);
                    if ($metadataBytes !== strlen($presentationMetadata)) {
                        throw new RuntimeException('No se pudo guardar la autoría original del reporte para futuras regeneraciones.');
                    }
                    @chmod($presentationMetadataPath, 0600);
                    $splitter = new DepartmentSplitter($departments);
                    $result = $splitter->split($sourcePath, $runDirectory, $presentation);
                    $result = (new PdfReportGenerator())->convertSplitResult(
                        $result,
                        $runDirectory,
                        array_merge($presentation, [
                            'company_name' => (string) ($branding['company_name'] ?? ''),
                            'application_name' => (string) ($branding['application_name'] ?? 'Control de asistencia'),
                            'source_filename' => $originalName,
                            'pdf_security' => PdfSecuritySettings::resolveForGeneration($settings->get(PdfSecuritySettings::SETTING_KEY, PdfSecuritySettings::defaults())),
                        ])
                    );
                    $sendEmails = false; // Los correos se envían manualmente desde el historial.
                    $fileRows = [];
                    foreach ($result['files'] as $file) {
                        $recipients = $departments->deliveryRecipients((int) $file['department_id']);
                        $isEnabledForDelivery = !empty($file['department_enabled']) && empty($file['needs_configuration']);
                        $initialDeliveryStatus = !$isEnabledForDelivery
                            ? 'disabled'
                            : ($recipients === [] ? 'no_recipients' : ($sendEmails ? 'pending' : 'not_requested'));
                        $fileRows[] = [
                            'department_id' => $file['department_id'],
                            'report_label' => $file['report_label'],
                            'department_name' => $file['department_name'],
                            'file_name' => $file['file_name'],
                            'relative_path' => $runId . '/' . str_replace($runDirectory . DIRECTORY_SEPARATOR, '', $file['absolute_path']),
                            'recipients' => $recipients,
                            'delivery_status' => $initialDeliveryStatus,
                            'absolute_path' => $file['absolute_path'],
                            'week' => $file['week'],
                            'iso_year' => $file['iso_year'],
                            'start_date' => $file['start_date'],
                            'end_date' => $file['end_date'],
                        ];
                    }
                    $archiveRelative = $runId . DIRECTORY_SEPARATOR . $result['zip_name'];
                    $reports->createRun([
                        'id' => $runId,
                        'original_filename' => $originalName,
                        'archive_name' => $result['zip_name'],
                        'archive_path' => $archiveRelative,
                        'week' => implode(', ', $result['weeks']),
                        'year' => $result['iso_year'],
                        'week_keys' => $result['week_keys'] ?? [],
                        'start_date' => $result['start_date'],
                        'end_date' => $result['end_date'],
                        'status' => 'completed',
                        'created_by' => (int) (Auth::user()['id'] ?? 0) ?: null,
                    ], $fileRows);
                    $runPersisted = true;

                    if ($sendEmails) {
                        $savedFiles = $reports->departmentFiles($runId);
                        foreach ($savedFiles as $index => $saved) {
                            $file = $fileRows[$index];
                            if ($file['recipients'] === [] || empty($file['department_enabled']) || !empty($file['needs_configuration'])) {
                                continue;
                            }
                            $context = [
                                'departamento' => $file['department_name'],
                                'etiqueta_departamento' => $file['report_label'],
                                'semana' => $file['week'],
                                'anio' => $file['iso_year'],
                                'fecha_inicio' => date('d/m/Y', strtotime($file['start_date'])),
                                'fecha_fin' => date('d/m/Y', strtotime($file['end_date'])),
                                'archivo' => $file['file_name'],
                                'reporte' => $originalName,
                                'empresa' => (string) $branding['company_name'],
                                'aplicacion' => (string) $branding['application_name'],
                                'plataforma' => (string) $branding['platform_label'],
                                'lema' => (string) $branding['brand_tagline'],
                                'fecha_proceso' => date('d/m/Y H:i'),
                                'usuario' => (string) (Auth::user()['name'] ?? Auth::user()['username']),
                                'total_departamentos' => (string) count($fileRows),
                            ];
                            try {
                                $delivery = $mailer->sendDepartment($file['recipients'], $file['absolute_path'], $context, $departments->responsibleEmail((int) $file['department_id']));
                                $errorText = '';
                                if ($delivery['failed'] !== []) {
                                    $errorText = implode(' | ', array_map(
                                        static fn (string $email, string $error): string => $email . ': ' . $error,
                                        array_keys($delivery['failed']),
                                        array_values($delivery['failed'])
                                    ));
                                }
                                $deliveryStatus = $delivery['failed'] === [] ? 'sent' : 'failed';
                                $reports->updateDelivery((int) $saved['id'], $deliveryStatus, substr($errorText, 0, 1000), $delivery);
                            } catch (Throwable $mailException) {
                                $reference = ErrorLogger::capture($mailException, 'report-mail-send');
                                $safeFailure = 'No se pudo completar el envío de este departamento. Contacta al administrador.'
                                    . ($reference !== 'unavailable' ? ' Referencia: ' . $reference . '.' : '');
                                $failedResults = ['sent' => [], 'failed' => array_fill_keys($file['recipients'], $safeFailure)];
                                $reports->updateDelivery((int) $saved['id'], 'failed', $safeFailure, $failedResults);
                            }
                        }
                    }
                    $reports->updateRunCounters($runId);
                    $newDepartmentNames = array_values(array_unique(array_map(
                        static fn (array $file): string => (string) $file['report_label'],
                        array_filter($result['files'], static fn (array $file): bool => !empty($file['newly_discovered']))
                    )));
                    $flashMessage = 'Reporte procesado: ' . count($fileRows) . ' PDF generados, uno por departamento. ' . ($sendEmails ? 'Se ejecutó el envío por departamento.' : 'Puedes enviar los PDF por correo desde el historial cuando lo necesites.') . ' El XLSX original se conserva de forma privada para futuras regeneraciones.';
                    if ($newDepartmentNames !== []) {
                        $flashMessage .= ' Se detectaron y agregaron al catálogo como pendientes de configuración: ' . implode(', ', $newDepartmentNames) . '. No se enviarán hasta que los habilites y configures.';
                    }
                    if ($logoForReport !== null && (int) ($result['logo_embedded_count'] ?? 0) < count($fileRows)) {
                        $flashMessage .= ' El logotipo no se pudo incorporar al PDF en este servidor; instala o habilita GD para convertir imágenes PNG, GIF o WebP, o carga un logotipo JPG.';
                    }
                    Html::flash('success', $flashMessage);
                    Html::redirect('index.php?page=history&run=' . rawurlencode($runId));
                } catch (Throwable $processingException) {
                    if (!$runPersisted) {
                        DepartmentSplitter::removeDirectory($runDirectory);
                    }
                    throw $processingException;
                } finally {
                    if (is_file($uploadedPath)) {
                        @unlink($uploadedPath);
                    }
                }

            case 'run_migrations':
                $result = $migrator->migrate();
                Auth::upgradeLegacySession($pdo);
                Html::flash('success', 'Esquema actualizado. Migraciones aplicadas: ' . (count($result['applied']) ? implode(', ', $result['applied']) : 'ninguna') . '. El acceso ahora utiliza usuario y contraseña.');
                Html::redirect('index.php?page=dashboard');

            default:
                throw new RuntimeException('La acción solicitada no está disponible.');
        }
    } catch (Throwable $exception) {
        $publicError = ErrorLogger::publicMessage($exception, 'No fue posible completar la operación. Inténtalo nuevamente o contacta al administrador.', 'post-action-' . $page);
        Html::flash('error', $publicError);
        $returnUrl = 'index.php?page=' . rawurlencode($page);
        if ($page === 'history' && isset($_GET['run'])) {
            $returnUrl .= '&run=' . rawurlencode((string) $_GET['run']);
        }
        Html::redirect($returnUrl);
    }
}

$flash = Html::takeFlash();
$systemTimezoneSelection = TimezoneSettings::PHP_DEFAULT;
$phpTimezoneName = (string) Config::get('php_timezone', 'UTC');
$activeTimezoneName = date_default_timezone_get();
$availableTimezones = [];
$timezoneDatabaseVersion = '';
$pdfSecuritySettings = PdfSecuritySettings::normalize($settings->get(PdfSecuritySettings::SETTING_KEY, PdfSecuritySettings::defaults()));
$pdfOpenPasswordConfigured = (string) $pdfSecuritySettings['open_password_encrypted'] !== '';
if ($page === 'updates') {
    $systemSettingsSaved = $settings->get('system', []);
    $systemSettingsSaved = is_array($systemSettingsSaved) ? $systemSettingsSaved : [];
    $systemTimezoneSelection = TimezoneSettings::normalize($systemSettingsSaved['timezone'] ?? TimezoneSettings::PHP_DEFAULT);
    $availableTimezones = TimezoneSettings::identifiers();
    $timezoneDatabaseVersion = timezone_version_get();
}

$pageTitle = match ($page) {
    'upload' => 'Procesar reporte',
    'departments' => 'Departamentos y destinatarios',
    'mail' => 'Correo y plantillas',
    'branding' => 'Identidad visual',
    'report_settings' => 'Configuración de reportes',
    'history' => 'Historial de ejecuciones',
    'updates' => 'Administración del sistema',
    'users' => 'Gestión de usuarios',
    'account' => 'Mi cuenta',
    default => 'Resumen',
};
$user = Auth::user() ?? [];
$schemaCurrent = (int) $migrationStatus['current'];
$databaseOptimizationMetrics = null;
$databaseOptimizationMetricsError = '';
$databaseOptimizationAllowed = false;
if ($page === 'updates' && Auth::isAdmin()) {
    $databaseOptimizationAllowed = !$migrationStatus['future']
        && $migrationStatus['drift'] === []
        && $migrationStatus['pending'] === []
        && (int) $migrationStatus['current'] === Version::SCHEMA_TARGET;
    try {
        $databaseOptimizationMetrics = DatabaseOptimizer::metrics($pdo, (string) Config::get('database'));
    } catch (Throwable $metricsException) {
        $databaseOptimizationMetricsError = ErrorLogger::publicMessage(
            $metricsException,
            'No fue posible consultar las métricas de SQLite.',
            'database-optimization-metrics'
        );
    }
}
$accountUser = $schemaCurrent >= Version::LOCKOUT_SCHEMA && (int) ($user['id'] ?? 0) > 0
    ? ($users->find((int) $user['id']) ?? $user)
    : $user;
$stats = $schemaCurrent >= Version::SCHEMA_TARGET ? $reports->stats() : ['runs' => 0, 'departments' => 0, 'sent' => 0, 'pending_recipients' => 0, 'pending_configuration' => 0];
$recentRuns = $schemaCurrent >= Version::SCHEMA_TARGET ? $reports->all(200) : [];
$departmentRows = $schemaCurrent >= 2 ? $departments->all(true) : [];
if ($page === 'departments') {
    $recipientsByDepartment = $departments->recipientsByDepartmentIds(array_map(
        static fn (array $row): int => (int) $row['id'],
        $departmentRows
    ));
    foreach ($departmentRows as &$departmentRow) {
        $departmentRow['recipient_emails_json'] = json_encode(
            $recipientsByDepartment[(int) $departmentRow['id']] ?? [],
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
        ) ?: '[]';
    }
    unset($departmentRow);
}
$smtp = $settings->get('smtp', []);
$smtp = is_array($smtp) ? $smtp : [];
$signaturePreview = SignatureImage::resolve($smtp['signature_image'] ?? null, (string) Config::get('storage_private'));
$template = $settings->template();
$editingDepartment = $schemaCurrent >= 2 && isset($_GET['edit']) ? $departments->find((int) $_GET['edit']) : null;
$userRows = $schemaCurrent >= Version::SCHEMA_TARGET && Auth::isAdmin() ? $users->all() : [];
$securitySettings = $settings->get('security', []);
$securitySettings = is_array($securitySettings) ? $securitySettings : [];
$loginPolicy = [
    'max_login_attempts' => max(3, min(20, (int) ($securitySettings['max_login_attempts'] ?? 5))),
    'lockout_minutes' => max(1, min(1440, (int) ($securitySettings['lockout_minutes'] ?? 10))),
    'session_idle_timeout_minutes' => max(0, min(10080, (int) ($securitySettings['session_idle_timeout_minutes'] ?? max(0, intdiv((int) Config::get('session_idle_timeout', 1800), 60))))),
];
$editingUser = $schemaCurrent >= Version::SCHEMA_TARGET && Auth::isAdmin() && isset($_GET['edit_user']) ? $users->find((int) $_GET['edit_user']) : null;
$selectedRun = $schemaCurrent >= Version::SCHEMA_TARGET && isset($_GET['run']) ? $reports->findRun((string) $_GET['run']) : null;
$selectedRunSourceAvailable = false;
if ($selectedRun !== null && Auth::isAdmin()) {
    $selectedRunSourceAvailable = RunSourceResolver::resolve(
        (string) $selectedRun['id'],
        (string) Config::get('storage_exports'),
        (string) Config::get('storage_uploads')
    ) !== null;
}
$selectedFiles = $selectedRun ? $reports->departmentFiles((string) $selectedRun['id']) : [];
$selectedEvents = $selectedRun ? $reports->mailEvents((string) $selectedRun['id']) : [];
if ($selectedRun !== null) {
    // Una sola consulta sin caché captura el catálogo vigente al abrir el detalle. No se usa
    // recipient_snapshot del XLSX porque solo representa la configuración al procesarlo.
    $selectedDepartmentIds = array_map(static fn (array $file): int => (int) ($file['department_id'] ?? 0), $selectedFiles);
    $liveDeliveryConfiguration = $departments->deliveryConfigurationByDepartmentIds($selectedDepartmentIds);
    foreach ($selectedFiles as &$selectedFile) {
        $departmentId = (int) ($selectedFile['department_id'] ?? 0);
        $liveConfiguration = $liveDeliveryConfiguration[$departmentId] ?? ['responsible_email' => '', 'recipients' => []];
        $selectedFile['configured_recipients'] = $liveConfiguration['recipients'];
        $selectedFile['responsible_email'] = $liveConfiguration['responsible_email'];
        $selectedFile = array_merge(
            $selectedFile,
            DeliveryStatusResolver::resolve(
                $selectedFile,
                $selectedEvents,
                $selectedFile['configured_recipients'],
                (string) $selectedFile['responsible_email']
            )
        );
    }
    unset($selectedFile);
    // Los totales del panel de esta ejecución reflejan cobertura de los correos actuales,
    // no el contador persistido cuando se procesó o se envió una generación anterior.
    $selectedRun['email_sent_count'] = count(array_filter($selectedFiles, static fn (array $file): bool => ($file['effective_delivery_status'] ?? '') === 'sent'));
    $selectedRun['email_failed_count'] = count(array_filter($selectedFiles, static fn (array $file): bool => ($file['effective_delivery_status'] ?? '') === 'failed'));
}

require __DIR__ . '/views/layout.php';
