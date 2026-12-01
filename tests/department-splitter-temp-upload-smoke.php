<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ZkTimeNet\Repositories\DepartmentRepository;
use ZkTimeNet\Services\DepartmentSplitter;

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zktime-xlsx-tmp-' . bin2hex(random_bytes(6));
if (!mkdir($directory, 0700, true)) {
    throw new RuntimeException('No se pudo crear el directorio de prueba.');
}
$temporaryXlsx = $directory . DIRECTORY_SEPARATOR . 'phpA81F.tmp';

try {
    // In all environments, first prove that the service no longer rejects the .tmp suffix.
    file_put_contents($temporaryXlsx, 'temporary upload fixture');
    $repository = (new ReflectionClass(DepartmentRepository::class))->newInstanceWithoutConstructor();
    $splitter = new DepartmentSplitter($repository);

    if (!class_exists(ZipArchive::class) || !class_exists(DOMDocument::class)) {
        try {
            $splitter->validateEmployeeDepartments($temporaryXlsx);
            throw new RuntimeException('Se esperaba una indicación de extensiones ausentes.');
        } catch (RuntimeException $exception) {
            if (!str_contains($exception->getMessage(), 'extensiones zip y dom')) {
                throw new RuntimeException('La ruta temporal .tmp no superó la validación inicial: ' . $exception->getMessage(), 0, $exception);
            }
        }
        fwrite(STDOUT, "SKIP: la ruta .tmp superó la comprobación de extensión; faltan ZipArchive y DOM para validar el OOXML real.\n");
        exit(2);
    }

    // With ZipArchive/DOM enabled, create a genuine minimal OOXML workbook named .tmp.
    $zip = new ZipArchive();
    $opened = $zip->open($temporaryXlsx, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    if ($opened !== true) {
        throw new RuntimeException('No se pudo crear el fixture XLSX temporal.');
    }
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData/></worksheet>');
    if (!$zip->close()) {
        throw new RuntimeException('No se pudo cerrar el fixture XLSX.');
    }

    $result = $splitter->validateEmployeeDepartments($temporaryXlsx);
    if (($result['checked'] ?? -1) !== 0 || ($result['week_keys'] ?? null) !== []) {
        throw new RuntimeException('El XLSX mínimo de prueba devolvió un resultado inesperado.');
    }
    if (strtolower(pathinfo($temporaryXlsx, PATHINFO_EXTENSION)) !== 'tmp') {
        throw new RuntimeException('El fixture ya no representa una ruta temporal PHP .tmp.');
    }
    fwrite(STDOUT, "OK: DepartmentSplitter abre un paquete OOXML válido aunque PHP lo haya nombrado .tmp.\n");
} finally {
    if (is_file($temporaryXlsx)) {
        @unlink($temporaryXlsx);
    }
    @rmdir($directory);
}
