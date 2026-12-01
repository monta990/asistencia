<?php
declare(strict_types=1);

namespace ZkTimeNet\Services;

use PDO;
use RuntimeException;

/** Compacta SQLite bajo mantenimiento exclusivo, sin alterar el contenido lógico. */
final class DatabaseOptimizer
{
    private const MINIMUM_TEMP_SPACE = 33554432; // 32 MiB
    private const EXTRA_TEMP_SPACE = 16777216; // 16 MiB

    /** @return array{size_bytes:int,main_size_bytes:int,wal_size_bytes:int,page_size:int,page_count:int,free_pages:int,reclaimable_bytes:int,disk_free_bytes:?int,required_free_bytes:int,can_vacuum:bool} */
    public static function metrics(PDO $pdo, string $databasePath): array
    {
        self::assertDatabasePath($pdo, $databasePath);

        $pageSize = max(1, (int) $pdo->query('PRAGMA page_size')->fetchColumn());
        $pageCount = max(0, (int) $pdo->query('PRAGMA page_count')->fetchColumn());
        $freePages = max(0, (int) $pdo->query('PRAGMA freelist_count')->fetchColumn());
        $mainSize = is_file($databasePath) ? max(0, (int) filesize($databasePath)) : 0;
        $walPath = $databasePath . '-wal';
        $walSize = is_file($walPath) ? max(0, (int) filesize($walPath)) : 0;
        $diskFree = @disk_free_space(dirname($databasePath));
        $diskFreeBytes = $diskFree === false ? null : max(0, (int) $diskFree);
        $requiredFree = self::requiredFreeSpace($mainSize);

        return [
            'size_bytes' => $mainSize + $walSize,
            'main_size_bytes' => $mainSize,
            'wal_size_bytes' => $walSize,
            'page_size' => $pageSize,
            'page_count' => $pageCount,
            'free_pages' => $freePages,
            'reclaimable_bytes' => min($mainSize, $freePages * $pageSize),
            'disk_free_bytes' => $diskFreeBytes,
            'required_free_bytes' => $requiredFree,
            'can_vacuum' => $diskFreeBytes !== null && $diskFreeBytes >= $requiredFree,
        ];
    }

    /**
     * Ejecuta la compactación. El llamador debe mantener un respaldo completo y
     * haber adquirido MaintenanceGate en modo exclusivo antes de invocarla.
     *
     * @return array{before_bytes:int,after_bytes:int,reclaimed_bytes:int,free_pages_before:int,free_pages_after:int,table_counts:int}
     */
    public static function optimize(PDO $pdo, string $databasePath): array
    {
        self::assertDatabasePath($pdo, $databasePath);
        if ($pdo->inTransaction()) {
            throw new RuntimeException('No se puede compactar SQLite mientras exista una transacción abierta.');
        }

        $before = self::metrics($pdo, $databasePath);
        if ($before['disk_free_bytes'] === null) {
            throw new RuntimeException('Windows/IIS no permitió consultar el espacio libre del volumen de SQLite. No se ejecutó la compactación.');
        }
        if (!$before['can_vacuum']) {
            throw new RuntimeException(
                'No hay espacio libre suficiente para compactar de forma conservadora. Se requieren aproximadamente '
                . self::formatBytes($before['required_free_bytes']) . ' libres en el volumen de SQLite; disponibles: '
                . self::formatBytes($before['disk_free_bytes']) . '. No se modificó la base de datos.'
            );
        }

        $integrityBefore = $pdo->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN);
        if ($integrityBefore !== ['ok']) {
            throw new RuntimeException('La comprobación de integridad previa detectó una inconsistencia. No se ejecutó VACUUM; conserva el respaldo y revisa la base de datos.');
        }

        $schemaBefore = (int) $pdo->query('SELECT version FROM schema_version WHERE id = 1')->fetchColumn();
        $tableCountsBefore = self::tableCounts($pdo);

        self::checkpointTruncate($pdo, 'antes de compactar');
        // VACUUM reconstruye la base de datos en un archivo temporal y sustituye
        // la original al completar; SQLite no permite ejecutarlo dentro de una transacción.
        $pdo->exec('VACUUM');
        $pdo->query('PRAGMA optimize')->closeCursor();

        $integrity = $pdo->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN);
        if ($integrity !== ['ok']) {
            throw new RuntimeException('La comprobación de integridad posterior a VACUUM no devolvió OK. El respaldo previo se conserva; no continúes operando hasta revisar el almacenamiento.');
        }

        $schemaAfter = (int) $pdo->query('SELECT version FROM schema_version WHERE id = 1')->fetchColumn();
        if ($schemaAfter !== $schemaBefore) {
            throw new RuntimeException('La versión del esquema cambió inesperadamente durante la compactación. El respaldo previo se conserva.');
        }

        $tableCountsAfter = self::tableCounts($pdo);
        if ($tableCountsAfter !== $tableCountsBefore) {
            throw new RuntimeException('La cantidad de registros de una o más tablas cambió durante la compactación. El respaldo previo se conserva; requiere revisión.');
        }

        self::checkpointTruncate($pdo, 'después de compactar');
        $after = self::metrics($pdo, $databasePath);

        return [
            'before_bytes' => $before['size_bytes'],
            'after_bytes' => $after['size_bytes'],
            'reclaimed_bytes' => max(0, $before['size_bytes'] - $after['size_bytes']),
            'free_pages_before' => $before['free_pages'],
            'free_pages_after' => $after['free_pages'],
            'table_counts' => count($tableCountsAfter),
        ];
    }

    private static function assertDatabasePath(PDO $pdo, string $databasePath): void
    {
        $expected = realpath($databasePath);
        if ($expected === false || !is_file($expected) || !is_writable($expected) || !is_writable(dirname($expected))) {
            throw new RuntimeException('El archivo SQLite o su directorio no existe o no tiene permisos de escritura para IIS.');
        }

        $mainPath = null;
        foreach ($pdo->query('PRAGMA database_list')->fetchAll(PDO::FETCH_ASSOC) as $database) {
            if ((string) ($database['name'] ?? '') === 'main') {
                $mainPath = (string) ($database['file'] ?? '');
                break;
            }
        }
        $connected = $mainPath !== '' ? realpath($mainPath) : false;
        if ($connected === false || !hash_equals(strtolower($expected), strtolower($connected))) {
            throw new RuntimeException('La conexión SQLite activa no coincide con la ruta configurada. Se canceló la compactación.');
        }
    }

    private static function checkpointTruncate(PDO $pdo, string $stage): void
    {
        $result = $pdo->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetch(PDO::FETCH_NUM);
        if (!is_array($result) || count($result) < 3) {
            throw new RuntimeException('SQLite no devolvió el estado del checkpoint WAL ' . $stage . '.');
        }
        $busy = (int) $result[0];
        $logFrames = (int) $result[1];
        $checkpointedFrames = (int) $result[2];
        if ($busy !== 0 || ($logFrames >= 0 && $checkpointedFrames < $logFrames)) {
            throw new RuntimeException('SQLite sigue ocupado y no pudo completar el checkpoint WAL ' . $stage . '. No se ejecutó/terminó la compactación.');
        }
    }

    /** @return array<string,int> */
    private static function tableCounts(PDO $pdo): array
    {
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
        $counts = [];
        foreach ($tables as $tableName) {
            $name = (string) $tableName;
            $quotedName = '"' . str_replace('"', '""', $name) . '"';
            $counts[$name] = (int) $pdo->query('SELECT COUNT(*) FROM ' . $quotedName)->fetchColumn();
        }
        return $counts;
    }

    private static function requiredFreeSpace(int $databaseSize): int
    {
        if ($databaseSize > intdiv(PHP_INT_MAX - self::EXTRA_TEMP_SPACE, 2)) {
            return PHP_INT_MAX;
        }
        return max(self::MINIMUM_TEMP_SPACE, ($databaseSize * 2) + self::EXTRA_TEMP_SPACE);
    }

    private static function formatBytes(int $bytes): string
    {
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
        $value = (float) max(0, $bytes);
        $unit = 0;
        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }
        return number_format($value, $unit === 0 ? 0 : 1, '.', ',') . ' ' . $units[$unit];
    }
}
