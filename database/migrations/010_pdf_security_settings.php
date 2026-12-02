<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Política inicial: permitir impresión y copia (incluida accesibilidad),
    // restringiendo edición, anotaciones, formularios y ensamblado de páginas.
    $defaults = [
        'allow_printing' => true,
        'allow_high_resolution_printing' => true,
        'allow_copying' => true,
        'allow_modification' => false,
        'allow_annotations' => false,
        'allow_form_filling' => false,
        'allow_accessibility' => true,
        'allow_document_assembly' => false,
        'open_password_encrypted' => '',
    ];
    $statement = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value, updated_at) VALUES (:key, :value, :updated_at) ON CONFLICT(setting_key) DO NOTHING'
    );
    $statement->execute([
        'key' => 'pdf_security',
        'value' => json_encode($defaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        'updated_at' => date(DATE_ATOM),
    ]);
};
