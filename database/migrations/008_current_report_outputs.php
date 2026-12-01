<?php
declare(strict_types=1);

return static function (\PDO $pdo): void {
    // Conserva filas de departamentos que desaparezcan en una regeneración para no
    // perder mail_events ni referencias a versiones anteriores del Excel.
    $pdo->exec("ALTER TABLE report_department_files ADD COLUMN is_current INTEGER NOT NULL DEFAULT 1 CHECK (is_current IN (0, 1))");
    $pdo->exec('CREATE INDEX idx_report_department_files_current ON report_department_files(run_id, is_current, id)');
};
