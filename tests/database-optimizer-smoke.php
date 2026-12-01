<?php
declare(strict_types=1);

use ZkTimeNet\Services\DatabaseOptimizer;

require dirname(__DIR__) . '/vendor/autoload.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "SKIP database-optimizer-smoke: PDO_SQLite no está disponible.\n");
    exit(2);
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zktime-db-opt-' . bin2hex(random_bytes(6));
if (!mkdir($directory, 0700, true) && !is_dir($directory)) {
    throw new RuntimeException('No se pudo crear el directorio temporal de prueba.');
}
$databasePath = $directory . DIRECTORY_SEPARATOR . 'test.sqlite';

try {
    $pdo = new PDO('sqlite:' . $databasePath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('CREATE TABLE schema_version (id INTEGER PRIMARY KEY CHECK (id = 1), version INTEGER NOT NULL)');
    $pdo->exec('INSERT INTO schema_version (id, version) VALUES (1, 9)');
    $pdo->exec('CREATE TABLE employees (id INTEGER PRIMARY KEY, payload TEXT NOT NULL)');
    $insert = $pdo->prepare('INSERT INTO employees (payload) VALUES (:payload)');
    $payload = str_repeat('zktime-data-', 360);
    $pdo->beginTransaction();
    for ($i = 0; $i < 3000; $i++) {
        $insert->execute(['payload' => $payload . $i]);
    }
    $pdo->commit();
    $pdo->exec('DELETE FROM employees WHERE id % 4 <> 0');
    $pdo->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetch(PDO::FETCH_NUM);

    $before = DatabaseOptimizer::metrics($pdo, $databasePath);
    if ($before['free_pages'] < 1) {
        throw new RuntimeException('La base de prueba no generó páginas libres para recuperar.');
    }

    $result = DatabaseOptimizer::optimize($pdo, $databasePath);
    if ($result['free_pages_before'] < 1 || $result['free_pages_after'] !== 0) {
        throw new RuntimeException('VACUUM no liberó las páginas libres de la prueba.');
    }
    if ((int) $pdo->query('SELECT COUNT(*) FROM employees')->fetchColumn() !== 750) {
        throw new RuntimeException('La compactación cambió la cantidad de registros.');
    }
    if ((int) $pdo->query('SELECT version FROM schema_version WHERE id = 1')->fetchColumn() !== 9) {
        throw new RuntimeException('La compactación cambió la versión del esquema.');
    }
    if ((string) $pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
        throw new RuntimeException('La integridad SQLite no devolvió ok después de VACUUM.');
    }
    fwrite(STDOUT, "OK database-optimizer-smoke\n");
} finally {
    if (isset($pdo) && $pdo instanceof PDO) {
        $pdo = null;
    }
    foreach ([$databasePath, $databasePath . '-wal', $databasePath . '-shm'] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
    @rmdir($directory);
}
