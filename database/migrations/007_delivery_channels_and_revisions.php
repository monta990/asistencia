<?php
declare(strict_types=1);

return static function (\PDO $pdo): void {
    // Cada regeneración crea una nueva revisión lógica del Excel sin borrar su auditoría anterior.
    $pdo->exec('ALTER TABLE report_department_files ADD COLUMN output_revision INTEGER NOT NULL DEFAULT 1 CHECK (output_revision >= 1)');

    // Separa el envío general del envío exclusivamente al responsable. Los eventos históricos
    // existentes quedan como "department" por compatibilidad; no es posible inferir con certeza
    // el canal de versiones anteriores porque ambas acciones compartían el mismo registro.
    $pdo->exec("ALTER TABLE mail_events ADD COLUMN delivery_channel TEXT NOT NULL DEFAULT 'department' CHECK (delivery_channel IN ('department', 'responsible'))");
    $pdo->exec('ALTER TABLE mail_events ADD COLUMN output_revision INTEGER NOT NULL DEFAULT 1 CHECK (output_revision >= 1)');

    $pdo->exec('CREATE INDEX idx_mail_events_file_channel_revision ON mail_events(department_file_id, delivery_channel, output_revision, id)');
};
