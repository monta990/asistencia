<?php
declare(strict_types=1);

namespace ZkTimeNet\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use ZipArchive;

/**
 * Convierte los XLSX departamentales generados por DepartmentSplitter en PDF.
 *
 * El conversor consume únicamente los libros temporales creados por el splitter,
 * de modo que no cambia la lógica de lectura, validación ni cálculo de asistencia.
 * El PDF se construye con un escritor pequeño integrado; no requiere Composer,
 * Office, LibreOffice ni servicios externos.
 */
final class PdfReportGenerator
{
    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const NS_PACKAGE_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';
    // Carta vertical, como la plantilla XLSX departamental original.
    private const PAGE_WIDTH = 612.0;
    private const PAGE_HEIGHT = 792.0;
    private const LEFT_MARGIN = 12.0;
    private const RIGHT_MARGIN = 12.0;
    private const CONTENT_WIDTH = self::PAGE_WIDTH - self::LEFT_MARGIN - self::RIGHT_MARGIN;
    private const MAX_ARCHIVE_ENTRIES = 1000;
    private const MAX_EXPANDED_BYTES = 200_000_000;

    private const HELVETICA_WIDTHS = [
        0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0,
        0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0,
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584, 350,
        556, 350, 222, 556, 333, 1000, 556, 556, 333, 1000, 667, 333, 1000, 350, 611, 350,
        350, 222, 222, 333, 333, 350, 556, 1000, 333, 1000, 500, 333, 944, 350, 500, 667,
        278, 333, 556, 556, 556, 556, 260, 556, 333, 737, 370, 556, 584, 333, 737, 333,
        400, 584, 333, 333, 333, 556, 537, 278, 333, 333, 365, 556, 834, 834, 834, 611,
        667, 667, 667, 667, 667, 667, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278,
        722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611,
        556, 556, 556, 556, 556, 556, 889, 500, 556, 556, 556, 556, 278, 278, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 584, 611, 556, 556, 556, 556, 500, 556, 500
    ];

    private const HELVETICA_BOLD_WIDTHS = [
        0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0,
        0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0,
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
        611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584, 350,
        556, 350, 278, 556, 500, 1000, 556, 556, 333, 1000, 667, 333, 1000, 350, 611, 350,
        350, 278, 278, 500, 500, 350, 556, 1000, 333, 1000, 556, 333, 944, 350, 500, 667,
        278, 333, 556, 556, 556, 556, 280, 556, 333, 737, 370, 556, 584, 333, 737, 333,
        400, 584, 333, 333, 333, 611, 556, 278, 333, 333, 365, 556, 834, 834, 834, 611,
        722, 722, 722, 722, 722, 722, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278,
        722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611,
        556, 556, 556, 556, 556, 556, 889, 556, 556, 556, 556, 556, 278, 278, 278, 278,
        611, 611, 611, 611, 611, 611, 611, 584, 611, 611, 611, 611, 611, 556, 611, 556
    ];


    /**
     * Sustituye los XLSX temporales del resultado por PDF y reconstruye el ZIP.
     *
     * @param array<string,mixed> $splitResult Resultado de DepartmentSplitter::split().
     * @param array<string,mixed> $presentation Datos de presentación y marca.
     * @return array<string,mixed> Resultado compatible con el controlador, con rutas PDF.
     */
    public function convertSplitResult(array $splitResult, string $outputDirectory, array $presentation = []): array
    {
        if (!class_exists(ZipArchive::class) || !class_exists(DOMDocument::class)) {
            throw new \RuntimeException('PHP necesita las extensiones zip y dom para generar los PDF desde XLSX.');
        }
        if (!is_dir($outputDirectory) || !is_writable($outputDirectory)) {
            throw new \RuntimeException('El directorio de la ejecución no está disponible para generar PDF.');
        }
        $files = $splitResult['files'] ?? null;
        $workspace = (string) ($splitResult['workspace'] ?? '');
        $sourceZip = (string) ($splitResult['zip_path'] ?? '');
        if (!is_array($files) || $files === [] || $workspace === '' || !is_dir($workspace) || $sourceZip === '' || !is_file($sourceZip)) {
            throw new \RuntimeException('El resultado intermedio XLSX está incompleto y no se puede convertir a PDF.');
        }

        $resolvedWorkspace = realpath($workspace);
        $resolvedOutput = realpath($outputDirectory);
        if ($resolvedWorkspace === false || $resolvedOutput === false || dirname($resolvedWorkspace) !== $resolvedOutput) {
            throw new \RuntimeException('El área temporal XLSX no pertenece al directorio de la ejecución.');
        }

        $pdfDirectory = $outputDirectory . DIRECTORY_SEPARATOR . 'pdf-' . bin2hex(random_bytes(6));
        if (!mkdir($pdfDirectory, 0700, true) && !is_dir($pdfDirectory)) {
            throw new \RuntimeException('No se pudo crear el directorio privado de los PDF.');
        }
        $archiveBase = preg_replace('/\.zip$/i', '', basename((string) ($splitResult['zip_name'] ?? 'Departamentos.zip'))) ?: 'Departamentos';
        $pdfArchiveName = $archiveBase . '_PDF.zip';
        $pdfArchivePath = $outputDirectory . DIRECTORY_SEPARATOR . $pdfArchiveName;
        $temporaryArchivePath = $outputDirectory . DIRECTORY_SEPARATOR . '.' . bin2hex(random_bytes(8)) . '.pdf.zip.tmp';
        $archive = new ZipArchive();
        $opened = $archive->open($temporaryArchivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($opened !== true) {
            DepartmentSplitter::removeDirectory($pdfDirectory);
            throw new \RuntimeException('No se pudo crear el ZIP de reportes PDF.');
        }

        $pdfFiles = [];
        $usedNames = [];
        try {
            foreach ($files as $file) {
                if (!is_array($file)) {
                    throw new \RuntimeException('El splitter devolvió un elemento de reporte inválido.');
                }
                $xlsxPath = realpath((string) ($file['absolute_path'] ?? ''));
                if ($xlsxPath === false || !str_starts_with($xlsxPath, rtrim($resolvedWorkspace, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
                    || !is_file($xlsxPath) || strtolower(pathinfo($xlsxPath, PATHINFO_EXTENSION)) !== 'xlsx') {
                    throw new \RuntimeException('No se encontró uno de los XLSX temporales del departamento.');
                }

                $rows = $this->readWorkbookRows($xlsxPath);
                $pdfName = preg_replace('/\.xlsx$/i', '.pdf', basename((string) ($file['file_name'] ?? 'reporte.xlsx'))) ?: 'reporte.pdf';
                $pdfName = $this->uniquePdfName($pdfName, $usedNames);
                $pdfPath = $pdfDirectory . DIRECTORY_SEPARATOR . $pdfName;
                $documentMetadata = [
                    'company_name' => (string) ($presentation['company_name'] ?? ''),
                    'application_name' => (string) ($presentation['application_name'] ?? 'Control de asistencia'),
                    'source_filename' => (string) ($presentation['source_filename'] ?? ''),
                    'department_name' => (string) ($file['department_name'] ?? ''),
                    'report_label' => (string) ($file['report_label'] ?? ''),
                    'week' => (string) ($file['week'] ?? ''),
                    'iso_year' => (string) ($file['iso_year'] ?? ''),
                    'start_date' => (string) ($file['start_date'] ?? ''),
                    'end_date' => (string) ($file['end_date'] ?? ''),
                    'created_by' => (string) ($presentation['created_by'] ?? ''),
                    'generated_on' => (string) ($presentation['generated_on'] ?? date('d/m/Y')),
                    'logo' => is_array($presentation['logo'] ?? null) ? $presentation['logo'] : null,
                    'pdf_security' => is_array($presentation['pdf_security'] ?? null) ? $presentation['pdf_security'] : PdfSecuritySettings::defaults(),
                ];
                $pdfBytes = $this->renderPdf($rows, $documentMetadata);
                $written = file_put_contents($pdfPath, $pdfBytes, LOCK_EX);
                if (!is_int($written) || $written !== strlen($pdfBytes) || $written < 100) {
                    throw new \RuntimeException('No se pudo escribir el PDF del departamento ' . (string) ($file['department_name'] ?? '') . '.');
                }
                @chmod($pdfPath, 0600);
                if (!$archive->addFile($pdfPath, $pdfName)) {
                    throw new \RuntimeException('No se pudo agregar ' . $pdfName . ' al ZIP de reportes PDF.');
                }
                $pdfFile = $file;
                $pdfFile['file_name'] = $pdfName;
                $pdfFile['absolute_path'] = $pdfPath;
                unset($pdfFile['relative_path']);
                $pdfFiles[] = $pdfFile;
            }

            if (!$archive->close()) {
                throw new \RuntimeException('No se pudo cerrar correctamente el ZIP de reportes PDF.');
            }
            if (!is_file($temporaryArchivePath) || (int) filesize($temporaryArchivePath) < 100) {
                throw new \RuntimeException('El ZIP de reportes PDF quedó vacío o incompleto.');
            }
            if (is_file($pdfArchivePath) && !@unlink($pdfArchivePath)) {
                throw new \RuntimeException('No se pudo reemplazar el ZIP de salida anterior.');
            }
            if (!rename($temporaryArchivePath, $pdfArchivePath)) {
                throw new \RuntimeException('No se pudo finalizar el ZIP de reportes PDF.');
            }

            // Los XLSX y su ZIP solo fueron necesarios como formato intermedio.
            @unlink($sourceZip);
            DepartmentSplitter::removeDirectory($workspace);

            $splitResult['zip_path'] = $pdfArchivePath;
            $splitResult['zip_name'] = $pdfArchiveName;
            $splitResult['files'] = $pdfFiles;
            $splitResult['workspace'] = '';
            $splitResult['pdf_directory'] = $pdfDirectory;
            $splitResult['logo_embedded_count'] = $this->logoIsUsable($presentation['logo'] ?? null) ? count($pdfFiles) : 0;
            return $splitResult;
        } catch (\Throwable $exception) {
            @$archive->close();
            if (is_file($temporaryArchivePath)) {
                @unlink($temporaryArchivePath);
            }
            DepartmentSplitter::removeDirectory($pdfDirectory);
            throw $exception;
        }
    }

    /** @return list<array{number:int,cells:array<string,string>,colors?:array<string,array{0:float,1:float,2:float}>}> */
    private function readWorkbookRows(string $xlsxPath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($xlsxPath, ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('No se pudo abrir el XLSX departamental para convertirlo a PDF.');
        }
        try {
            if ($zip->numFiles < 3 || $zip->numFiles > self::MAX_ARCHIVE_ENTRIES) {
                throw new \RuntimeException('El XLSX departamental contiene una estructura inesperada.');
            }
            $expanded = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)) {
                    throw new \RuntimeException('No se pudo inspeccionar un componente del XLSX departamental.');
                }
                $name = (string) ($stat['name'] ?? '');
                if (str_contains($name, '../') || str_starts_with($name, '/') || str_contains($name, "\\")) {
                    throw new \RuntimeException('El XLSX departamental contiene una ruta interna no permitida.');
                }
                $expanded += (int) ($stat['size'] ?? 0);
                if ($expanded > self::MAX_EXPANDED_BYTES) {
                    throw new \RuntimeException('El contenido expandido del XLSX departamental supera el límite permitido.');
                }
            }

            $workbookXml = $zip->getFromName('xl/workbook.xml');
            $relationsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
            if (!is_string($workbookXml) || !is_string($relationsXml)) {
                throw new \RuntimeException('El XLSX departamental no contiene las relaciones del libro.');
            }
            $workbook = self::loadXml($workbookXml, 'No se pudo leer la definición del libro XLSX.');
            $relations = self::loadXml($relationsXml, 'No se pudieron leer las relaciones del libro XLSX.');
            $xpath = new DOMXPath($workbook);
            $xpath->registerNamespace('m', self::NS_MAIN);
            $sheet = $xpath->query('/m:workbook/m:sheets/m:sheet[1]')->item(0);
            if (!$sheet instanceof DOMElement) {
                throw new \RuntimeException('El XLSX departamental no contiene una hoja de cálculo.');
            }
            $relationshipId = $sheet->getAttributeNS(self::NS_REL, 'id');
            $relationXPath = new DOMXPath($relations);
            $relationXPath->registerNamespace('p', self::NS_PACKAGE_REL);
            $sheetPath = null;
            $sharedPath = null;
            foreach ($relationXPath->query('/p:Relationships/p:Relationship') ?: [] as $relation) {
                if (!$relation instanceof DOMElement) {
                    continue;
                }
                $type = $relation->getAttribute('Type');
                $target = $relation->getAttribute('Target');
                if ($relation->getAttribute('Id') === $relationshipId && str_contains($type, '/worksheet')) {
                    $sheetPath = self::normalizeZipPath($target, 'xl');
                }
                if (str_contains($type, '/sharedStrings')) {
                    $sharedPath = self::normalizeZipPath($target, 'xl');
                }
            }
            if (!is_string($sheetPath)) {
                throw new \RuntimeException('No se pudo resolver la hoja del XLSX departamental.');
            }
            $sheetXml = $zip->getFromName($sheetPath);
            if (!is_string($sheetXml) || $sheetXml === '') {
                throw new \RuntimeException('No se pudo leer la hoja del XLSX departamental.');
            }
            $sharedItems = [];
            $styleMetadata = $this->readWorkbookStyleMetadata($zip);
            $styleColors = $styleMetadata['colors'];
            $styleFormats = $styleMetadata['formats'];
            if (is_string($sharedPath)) {
                $sharedXml = $zip->getFromName($sharedPath);
                if (is_string($sharedXml) && $sharedXml !== '') {
                    $sharedDocument = self::loadXml($sharedXml, 'No se pudo leer el catálogo de textos del XLSX.');
                    $sharedXPath = new DOMXPath($sharedDocument);
                    $sharedXPath->registerNamespace('m', self::NS_MAIN);
                    foreach ($sharedXPath->query('/m:sst/m:si') ?: [] as $item) {
                        if ($item instanceof DOMElement) {
                            $sharedItems[] = self::elementText($item);
                        }
                    }
                }
            }

            $sheetDocument = self::loadXml($sheetXml, 'La hoja del XLSX departamental no contiene XML válido.');
            $sheetXPath = new DOMXPath($sheetDocument);
            $sheetXPath->registerNamespace('m', self::NS_MAIN);
            $rows = [];
            foreach ($sheetXPath->query('/m:worksheet/m:sheetData/m:row') ?: [] as $rowNode) {
                if (!$rowNode instanceof DOMElement) {
                    continue;
                }
                $rowNumber = filter_var($rowNode->getAttribute('r'), FILTER_VALIDATE_INT);
                if (!is_int($rowNumber) || $rowNumber < 1 || isset($rows[$rowNumber])) {
                    throw new \RuntimeException('La hoja del XLSX contiene una numeración de filas inválida.');
                }
                $cells = [];
                $cellColors = [];
                foreach ($rowNode->childNodes as $cell) {
                    if (!$cell instanceof DOMElement || $cell->localName !== 'c') {
                        continue;
                    }
                    if (preg_match('/^([A-Z]{1,3})\$?\d+$/i', $cell->getAttribute('r'), $match) !== 1) {
                        continue;
                    }
                    $column = strtoupper($match[1]);
                    $type = $cell->getAttribute('t');
                    if ($type === 'inlineStr') {
                        $inline = $cell->getElementsByTagNameNS(self::NS_MAIN, 'is')->item(0);
                        $value = $inline instanceof DOMNode ? self::elementText($inline) : '';
                    } else {
                        $valueNode = $cell->getElementsByTagNameNS(self::NS_MAIN, 'v')->item(0);
                        $value = $valueNode instanceof DOMNode ? trim($valueNode->textContent) : '';
                        if ($type === 's') {
                            $index = filter_var($value, FILTER_VALIDATE_INT);
                            $value = is_int($index) ? (string) ($sharedItems[$index] ?? '') : '';
                        }
                    }
                    $styleIndex = filter_var($cell->getAttribute('s'), FILTER_VALIDATE_INT);
                    if ($type !== 's' && $type !== 'inlineStr' && is_numeric($value) && is_int($styleIndex)) {
                        $value = self::formatExcelNumber($value, $styleFormats[$styleIndex] ?? '');
                    }
                    $value = self::cleanText($value);
                    if ($value !== '') {
                        $cells[$column] = $value;
                        if (is_int($styleIndex) && isset($styleColors[$styleIndex])) {
                            $cellColors[$column] = $styleColors[$styleIndex];
                        }
                    }
                }
                if ($cells !== []) {
                    $rows[$rowNumber] = ['number' => $rowNumber, 'cells' => $cells, 'colors' => $cellColors];
                }
            }
            ksort($rows, SORT_NUMERIC);
            $insideAttendanceTable = false;
            foreach ($rows as &$parsedRow) {
                $label = self::normalize((string) ($parsedRow['cells']['A'] ?? ''));
                if (in_array($label, ['departamento', 'nombre', 'horas totales'], true)) {
                    $insideAttendanceTable = false;
                }
                if ($label === 'id' && self::normalize((string) ($parsedRow['cells']['D'] ?? '')) === 'turno') {
                    $insideAttendanceTable = true;
                    continue;
                }
                // En TimeCardReport, la fecha de asistencia está en C. Algunas
                // plantillas la guardan como serial con formato General; en ese
                // caso el splitter ya la reconoce y aquí la presentamos como fecha.
                if ($insideAttendanceTable && isset($parsedRow['cells']['C']) && is_numeric($parsedRow['cells']['C'])) {
                    $parsedRow['cells']['C'] = self::formatExcelNumber($parsedRow['cells']['C'], 'date');
                }
            }
            unset($parsedRow);
            if ($rows === []) {
                throw new \RuntimeException('El XLSX departamental no contiene filas para generar el PDF.');
            }
            return array_values($rows);
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array{
     *   colors:array<int,array{0:float,1:float,2:float}>,
     *   formats:array<int,string>
     * }
     */
    private function readWorkbookStyleMetadata(ZipArchive $zip): array
    {
        $stylesXml = $zip->getFromName('xl/styles.xml');
        if (!is_string($stylesXml) || $stylesXml === '') {
            return ['colors' => [], 'formats' => []];
        }
        $styles = self::loadXml($stylesXml, 'No se pudieron leer los estilos del XLSX departamental.');
        $xpath = new DOMXPath($styles);
        $xpath->registerNamespace('m', self::NS_MAIN);

        $fontColors = [];
        foreach ($xpath->query('/m:styleSheet/m:fonts/m:font') ?: [] as $fontIndex => $font) {
            if (!$font instanceof DOMElement) {
                continue;
            }
            $color = $font->getElementsByTagNameNS(self::NS_MAIN, 'color')->item(0);
            if (!$color instanceof DOMElement) {
                continue;
            }
            $rgb = strtoupper(trim($color->getAttribute('rgb')));
            if (preg_match('/^(?:[0-9A-F]{2})?([0-9A-F]{6})$/', $rgb, $match) !== 1) {
                continue;
            }
            $hex = $match[1];
            $fontColors[(int) $fontIndex] = [
                hexdec(substr($hex, 0, 2)) / 255,
                hexdec(substr($hex, 2, 2)) / 255,
                hexdec(substr($hex, 4, 2)) / 255,
            ];
        }

        $customFormats = [];
        foreach ($xpath->query('/m:styleSheet/m:numFmts/m:numFmt') ?: [] as $format) {
            if (!$format instanceof DOMElement) {
                continue;
            }
            $formatId = filter_var($format->getAttribute('numFmtId'), FILTER_VALIDATE_INT);
            if (is_int($formatId)) {
                $customFormats[$formatId] = $format->getAttribute('formatCode');
            }
        }
        $builtInFormats = [
            14 => 'dd/mm/yyyy', 15 => 'd-mmm-yy', 16 => 'd-mmm', 17 => 'mmm-yy',
            18 => 'h:mm AM/PM', 19 => 'h:mm:ss AM/PM', 20 => 'h:mm', 21 => 'h:mm:ss',
            22 => 'dd/mm/yyyy h:mm', 45 => 'mm:ss', 46 => '[h]:mm:ss', 47 => 'mm:ss.0',
        ];

        $styleColors = [];
        $styleFormats = [];
        foreach ($xpath->query('/m:styleSheet/m:cellXfs/m:xf') ?: [] as $styleIndex => $style) {
            if (!$style instanceof DOMElement) {
                continue;
            }
            $fontId = filter_var($style->getAttribute('fontId'), FILTER_VALIDATE_INT);
            if (is_int($fontId) && isset($fontColors[$fontId])) {
                $styleColors[(int) $styleIndex] = $fontColors[$fontId];
            }
            $formatId = filter_var($style->getAttribute('numFmtId'), FILTER_VALIDATE_INT);
            if (is_int($formatId)) {
                $styleFormats[(int) $styleIndex] = $customFormats[$formatId] ?? $builtInFormats[$formatId] ?? '';
            }
        }
        return ['colors' => $styleColors, 'formats' => $styleFormats];
    }

    private static function formatExcelNumber(string $value, string $formatCode): string
    {
        $number = (float) $value;
        $format = strtolower(trim($formatCode));
        if ($format === '') {
            return $value;
        }
        if ($format === 'date') {
            $days = (int) floor($number);
            return (new \DateTimeImmutable('1899-12-30'))->modify('+' . $days . ' days')->format('d/m/Y');
        }

        $duration = preg_match('/\[(h+|m+|s+)\]/i', $format) === 1;
        $formatForTokens = preg_replace('/"[^"]*"|\\./', '', $format) ?? $format;
        $formatForTokens = preg_replace('/\[(?!h+\]|m+\]|s+\])[a-z0-9_-]+\]/i', '', $formatForTokens) ?? $formatForTokens;
        $hasDate = preg_match('/[dy]/i', $formatForTokens) === 1;
        $hasHours = preg_match('/h/i', $formatForTokens) === 1;
        $hasSeconds = preg_match('/s/i', $formatForTokens) === 1;
        $hasTime = $hasHours || $hasSeconds || ($duration && str_contains($formatForTokens, ':'));
        if (!$hasDate && !$hasTime) {
            return $value;
        }

        if ($hasDate) {
            $wholeDays = (int) floor($number);
            $date = (new \DateTimeImmutable('1899-12-30'))->modify('+' . $wholeDays . ' days');
            if ($hasTime) {
                $seconds = (int) round(($number - $wholeDays) * 86400);
                $time = gmdate($hasSeconds ? 'H:i:s' : 'H:i', $seconds);
                return $date->format('d/m/Y') . ' ' . $time;
            }
            return $date->format('d/m/Y');
        }

        $seconds = (int) round($number * 86400);
        if ($duration) {
            $hours = intdiv(max(0, $seconds), 3600);
            $minutes = intdiv(max(0, $seconds) % 3600, 60);
            return sprintf('%02d:%02d%s', $hours, $minutes, $hasSeconds ? ':' . sprintf('%02d', max(0, $seconds) % 60) : '');
        }
        return gmdate($hasSeconds ? 'H:i:s' : 'H:i', $seconds % 86400);
    }

    /** @param list<array{number:int,cells:array<string,string>,colors?:array<string,array{0:float,1:float,2:float}>}> $rows */
    private function renderPdf(array $rows, array $metadata): string
    {
        // La salida replica la composición del XLSX: orientación vertical, título,
        // metadatos por departamento, bloques por empleado y cuadrícula sin una
        // cabecera corporativa alternativa. No transforma los datos ni depende
        // de Office/LibreOffice; solo cambia su representación PDF.
        $byNumber = [];
        foreach ($rows as $row) {
            $byNumber[(int) ($row['number'] ?? 0)] = $row;
        }
        ksort($byNumber, SORT_NUMERIC);

        $title = trim((string) ($byNumber[1]['cells']['A'] ?? 'Reporte de asistencia'));
        $periodLabel = trim((string) ($byNumber[3]['cells']['A'] ?? ''));
        $departmentCells = $byNumber[5]['cells'] ?? [];
        $dateCells = $byNumber[6]['cells'] ?? [];
        $department = trim((string) ($departmentCells['D'] ?? $metadata['department_name'] ?? ''));
        $startDate = trim((string) ($dateCells['D'] ?? ''));
        $endDate = trim((string) ($dateCells['J'] ?? ''));
        if ($periodLabel === '') {
            $periodLabel = 'Semana ' . trim((string) ($metadata['week'] ?? ''))
                . ' · ' . self::formatDate((string) ($metadata['start_date'] ?? ''))
                . ' al ' . self::formatDate((string) ($metadata['end_date'] ?? ''));
        }

        // Los anchos son proporcionales a las columnas originales del XLSX,
        // respetando las combinaciones A:B, G:H, J:K y M:N.
        $columnUnits = [11.0, 11.0, 28.38, 10.86, 11.0, 10.72, 10.71, 10.29, 11.57, 11.42];
        $unitTotal = array_sum($columnUnits);
        $widths = array_map(static fn (float $unit): float => self::CONTENT_WIDTH * ($unit / $unitTotal), $columnUnits);
        $tableFields = ['A', 'C', 'D', 'E', 'F', 'G', 'I', 'J', 'L', 'M'];
        $logo = $this->prepareLogo($metadata['logo'] ?? null);

        $employeeGroups = [];
        $currentGroup = null;
        $footerRows = [];
        $footerStarted = false;
        foreach ($byNumber as $rowNumber => $row) {
            $cells = is_array($row['cells'] ?? null) ? $row['cells'] : [];
            $label = self::normalize((string) ($cells['A'] ?? ''));

            // Los departamentos extensos pueden tener decenas de empleados y
            // superar ampliamente la fila 91. El pie se identifica por sus
            // etiquetas reales, nunca por una posición fija en la hoja.
            if (in_array($label, ['instrucciones:', 'realizado por:'], true)) {
                $footerStarted = true;
            }
            if ($footerStarted) {
                $footerRows[] = $row;
                continue;
            }
            if ($rowNumber < 7) {
                continue;
            }
            if ($label === 'nombre') {
                if (is_array($currentGroup) && $currentGroup !== []) {
                    $employeeGroups[] = $currentGroup;
                }
                $currentGroup = [];
            }
            if (is_array($currentGroup)) {
                $currentGroup[] = $row;
            }
        }
        if (is_array($currentGroup) && $currentGroup !== []) {
            $employeeGroups[] = $currentGroup;
        }

        $pageCommands = [];
        $commands = '';
        $cursorY = 0.0;
        $pageNumber = 0;
        $pageBottom = 752.0;

        $startPage = function (bool $firstPage) use (
            &$pageCommands,
            &$commands,
            &$cursorY,
            &$pageNumber,
            $title,
            $periodLabel,
            $department,
            $startDate,
            $endDate,
            $logo
        ): void {
            if ($pageNumber > 0) {
                $pageCommands[] = $commands;
            }
            $pageNumber++;
            $commands = '';
            if ($firstPage) {
                if ($logo !== null) {
                    $scale = min(78.0 / (float) $logo['width'], 40.0 / (float) $logo['height']);
                    $logoWidth = (float) $logo['width'] * $scale;
                    $logoHeight = (float) $logo['height'] * $scale;
                    $commands .= self::imageCommand(15.0, 16.0, $logoWidth, $logoHeight);
                }
                $commands .= self::centeredText(0.0, 23.0, self::PAGE_WIDTH, $title, 20.0, true, [0.0, 0.0, 0.0]);
                if ($periodLabel !== '') {
                    $commands .= self::centeredText(0.0, 61.0, self::PAGE_WIDTH, $periodLabel, 9.75, false, [0.0, 0.0, 0.0]);
                }
                $cursorY = 88.0;
                $commands .= self::drawMergedLine(15.0, $cursorY, self::CONTENT_WIDTH, 18.0, [
                    ['text' => 'Departamento', 'width' => 0.22, 'bold' => true, 'align' => 'left'],
                    ['text' => $department, 'width' => 0.78, 'bold' => false, 'align' => 'center'],
                ]);
                $cursorY += 18.0;
                $commands .= self::drawMergedLine(15.0, $cursorY, self::CONTENT_WIDTH, 18.0, [
                    ['text' => 'Desde', 'width' => 0.22, 'bold' => true, 'align' => 'left'],
                    ['text' => $startDate, 'width' => 0.28, 'bold' => false, 'align' => 'center'],
                    ['text' => 'Hasta', 'width' => 0.22, 'bold' => true, 'align' => 'center'],
                    ['text' => $endDate, 'width' => 0.28, 'bold' => false, 'align' => 'center'],
                ]);
                $cursorY += 28.0;
            } else {
                $commands .= self::centeredText(0.0, 18.0, self::PAGE_WIDTH, $title, 12.0, true, [0.0, 0.0, 0.0]);
                if ($periodLabel !== '') {
                    $commands .= self::centeredText(0.0, 37.0, self::PAGE_WIDTH, $periodLabel, 8.5, false, [0.0, 0.0, 0.0]);
                }
                $commands .= self::centeredText(15.0, 55.0, self::CONTENT_WIDTH, $department, 8.5, true, [0.0, 0.0, 0.0]);
                $cursorY = 72.0;
            }
        };

        $groupHeight = static function (array $group): float {
            $height = 0.0;
            foreach ($group as $row) {
                $cells = is_array($row['cells'] ?? null) ? $row['cells'] : [];
                $label = self::normalize((string) ($cells['A'] ?? ''));
                if ($label === 'nombre') {
                    $height += 18.0;
                } elseif ($label === 'id' && self::normalize((string) ($cells['D'] ?? '')) === 'turno') {
                    $height += 26.0;
                } elseif ($label === 'horas totales') {
                    $height += 18.0;
                } else {
                    $height += 25.5;
                }
            }
            return $height + 9.0;
        };

        $drawGroup = function (array $group) use (&$commands, &$cursorY, $widths, $tableFields): void {
            foreach ($group as $row) {
                $cells = is_array($row['cells'] ?? null) ? $row['cells'] : [];
                $colors = is_array($row['colors'] ?? null) ? $row['colors'] : [];
                $label = self::normalize((string) ($cells['A'] ?? ''));
                if ($label === 'nombre') {
                    $commands .= self::drawEmployeeMeta($cells, $cursorY, $widths);
                    $cursorY += 18.0;
                    continue;
                }
                if ($label === 'id' && self::normalize((string) ($cells['D'] ?? '')) === 'turno') {
                    $commands .= self::drawExcelStyleTableRow($cells, $tableFields, $widths, $cursorY, 26.0, true, $colors);
                    $cursorY += 26.0;
                    continue;
                }
                if ($label === 'horas totales') {
                    $commands .= self::drawExcelStyleSummary($cells, $cursorY, $widths);
                    $cursorY += 18.0;
                    continue;
                }
                $commands .= self::drawExcelStyleTableRow($cells, $tableFields, $widths, $cursorY, 25.5, false, $colors);
                $cursorY += 25.5;
            }
            $cursorY += 9.0;
        };

        $startPage(true);
        foreach ($employeeGroups as $group) {
            $height = $groupHeight($group);
            if ($cursorY + $height > $pageBottom && $cursorY > 100.0) {
                $startPage(false);
            }
            $drawGroup($group);
        }

        // Las instrucciones, los colores de tardanza y los datos de proceso se
        // conservan como en las últimas filas de la hoja original.
        if ($footerRows !== []) {
            $footerHeight = count($footerRows) * 16.0 + 8.0;
            if ($cursorY + $footerHeight > $pageBottom) {
                $startPage(false);
            }
            foreach ($footerRows as $row) {
                $cells = is_array($row['cells'] ?? null) ? $row['cells'] : [];
                $colors = is_array($row['colors'] ?? null) ? $row['colors'] : [];
                $commands .= self::drawExcelStyleFooterRow($cells, $colors, $cursorY);
                $cursorY += 16.0;
            }
        }

        $pageCommands[] = $commands;
        return $this->assemblePdf($pageCommands, $logo, $metadata);
    }

    /** @param list<float> $widths */
    private static function drawEmployeeMeta(array $cells, float $top, array $widths): string
    {
        $groups = [
            ['width' => $widths[0] + $widths[1], 'text' => (string) ($cells['A'] ?? ''), 'bold' => true, 'align' => 'left'],
            ['width' => $widths[2] + $widths[3] + $widths[4], 'text' => (string) ($cells['D'] ?? ''), 'bold' => false, 'align' => 'center'],
            ['width' => $widths[5] + $widths[6], 'text' => (string) ($cells['G'] ?? ''), 'bold' => true, 'align' => 'center'],
            ['width' => $widths[7] + $widths[8] + $widths[9], 'text' => (string) ($cells['J'] ?? ''), 'bold' => false, 'align' => 'center'],
        ];
        $x = self::LEFT_MARGIN + 3.0;
        $commands = '';
        foreach ($groups as $groupIndex => $group) {
            $commands .= self::rect($x, $top, $group['width'], 18.0, [1.0, 1.0, 1.0], [0.0, 0.0, 0.0]);
            if ($groupIndex === 1) {
                $commands .= self::drawEmployeeName($x, $top, $group['width'], 18.0, (string) $group['text']);
            } else {
                $commands .= self::drawCellText($x, $top, $group['width'], 18.0, $group['text'], 9.2, $group['bold'], [0.0, 0.0, 0.0], $group['align'], 1);
            }
            $x += $group['width'];
        }
        return $commands;
    }

    /**
     * @param list<string> $fields
     * @param list<float> $widths
     * @param array<string,array{0:float,1:float,2:float}> $colors
     */
    private static function drawExcelStyleTableRow(array $cells, array $fields, array $widths, float $top, float $height, bool $header, array $colors = []): string
    {
        $x = self::LEFT_MARGIN + 3.0;
        $commands = '';
        foreach ($fields as $index => $field) {
            $width = (float) ($widths[$index] ?? 0.0);
            $commands .= self::rect($x, $top, $width, $height, [1.0, 1.0, 1.0], [0.0, 0.0, 0.0]);
            $value = trim((string) ($cells[$field] ?? ''));
            $color = $header ? [0.0, 0.0, 0.0] : ($colors[$field] ?? [0.0, 0.0, 0.0]);
            $fontSize = $header ? 8.25 : 9.0;
            $align = (!$header && $field === 'A') ? 'left' : 'center';
            $commands .= self::drawCellText($x, $top, $width, $height, $value, $fontSize, $header, $color, $align, $header ? 2 : 1);
            $x += $width;
        }
        return $commands;
    }

    /** @param list<float> $widths */
    private static function drawExcelStyleSummary(array $cells, float $top, array $widths): string
    {
        $groups = [
            ['width' => $widths[0] + $widths[1] + $widths[2], 'text' => (string) ($cells['A'] ?? ''), 'bold' => true, 'align' => 'left'],
            ['width' => $widths[3] + $widths[4], 'text' => (string) ($cells['E'] ?? ''), 'bold' => false, 'align' => 'left'],
            ['width' => $widths[5] + $widths[6], 'text' => (string) ($cells['G'] ?? ''), 'bold' => true, 'align' => 'left'],
            ['width' => $widths[7] + $widths[8] + $widths[9], 'text' => (string) ($cells['J'] ?? ''), 'bold' => false, 'align' => 'left'],
        ];
        $x = self::LEFT_MARGIN + 3.0;
        $commands = '';
        foreach ($groups as $group) {
            $commands .= self::rect($x, $top, $group['width'], 18.0, [1.0, 1.0, 1.0], [0.0, 0.0, 0.0]);
            $commands .= self::drawCellText($x, $top, $group['width'], 18.0, $group['text'], 9.0, $group['bold'], [0.0, 0.0, 0.0], $group['align'], 1);
            $x += $group['width'];
        }
        return $commands;
    }

    private static function drawExcelStyleFooterRow(array $cells, array $colors, float $top): string
    {
        $commands = '';
        if (isset($cells['A'])) {
            $commands .= self::text(self::LEFT_MARGIN + 2.0, $top + 3.0, (string) $cells['A'], 8.0, true, [0.0, 0.0, 0.0]);
        }
        foreach (['D', 'I', 'L'] as $column) {
            if (!isset($cells[$column])) {
                continue;
            }
            $color = $colors[$column] ?? [0.0, 0.0, 0.0];
            $commands .= self::text(self::LEFT_MARGIN + 120.0 + (array_search($column, ['D', 'I', 'L'], true) * 112.0), $top + 3.0, (string) $cells[$column], 8.0, false, $color);
        }
        return $commands;
    }

    private static function drawEmployeeName(float $x, float $top, float $width, float $height, string $name): string
    {
        $availableWidth = max(1.0, $width - 8.0);
        $fontSize = 9.2;
        $measuredWidth = self::estimatedTextWidth($name, $fontSize, false);
        if ($measuredWidth <= $availableWidth) {
            return self::drawCellText($x, $top, $width, $height, $name, $fontSize, false, [0.0, 0.0, 0.0], 'center', 1);
        }

        // Primero se reduce solo lo necesario para conservar el nombre en una
        // línea. Solo los nombres excepcionalmente extensos usan dos líneas.
        $fitSize = $fontSize * ($availableWidth / $measuredWidth) * 0.985;
        if ($fitSize >= 7.0) {
            return self::drawCellText($x, $top, $width, $height, $name, $fitSize, false, [0.0, 0.0, 0.0], 'center', 1);
        }
        for ($candidateSize = 8.0; $candidateSize >= 6.4; $candidateSize -= 0.2) {
            $lines = self::wrapTextToWidth($name, $availableWidth, $candidateSize, false, 100);
            if (count($lines) <= 2) {
                return self::drawCellText($x, $top, $width, $height, $name, $candidateSize, false, [0.0, 0.0, 0.0], 'center', 2);
            }
        }

        // Último recurso para nombres extraordinarios: tres líneas compactas.
        return self::drawCellText($x, $top, $width, $height, $name, 5.8, false, [0.0, 0.0, 0.0], 'center', 3);
    }

    /** @param array{0:float,1:float,2:float} $color */
    private static function drawCellText(float $x, float $top, float $width, float $height, string $value, float $fontSize, bool $bold, array $color, string $align, int $maximumLines): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        if ($value === '') {
            return '';
        }
        $availableWidth = max(1.0, $width - 6.0);
        if ($maximumLines === 1) {
            $measuredWidth = self::estimatedTextWidth($value, $fontSize, $bold);
            if ($measuredWidth > $availableWidth) {
                // Los valores de una sola línea (por ejemplo, fechas) se reducen
                // solo lo necesario para caber completos en su celda. Esto evita
                // que el ajuste tipográfico introduzca puntos suspensivos nuevos.
                $scaledSize = $fontSize * ($availableWidth / $measuredWidth) * 0.985;
                $fontSize = max(min($fontSize, 6.2), min($fontSize, $scaledSize));
            }
        }
        $lines = self::wrapTextToWidth($value, $availableWidth, $fontSize, $bold, $maximumLines);
        $lineHeight = $fontSize + 0.5;
        $blockHeight = count($lines) * $lineHeight;
        $baseTop = $top + max(1.0, ($height - $blockHeight) / 2.0);
        $commands = '';
        foreach ($lines as $index => $line) {
            $lineWidth = self::estimatedTextWidth($line, $fontSize, $bold);
            $textX = match ($align) {
                'right' => $x + $width - $lineWidth - 3.0,
                'center' => $x + max(3.0, ($width - $lineWidth) / 2.0),
                default => $x + 3.0,
            };
            $commands .= self::text($textX, $baseTop + ($index * $lineHeight), $line, $fontSize, $bold, $color);
        }
        return $commands;
    }

    private static function centeredText(float $x, float $top, float $width, string $value, float $fontSize, bool $bold, array $color): string
    {
        $textWidth = self::estimatedTextWidth($value, $fontSize, $bold);
        return self::text($x + max(0.0, ($width - $textWidth) / 2.0), $top, $value, $fontSize, $bold, $color);
    }

    private static function estimatedTextWidth(string $value, float $fontSize, bool $bold = false): float
    {
        $encoded = self::windows1252Bytes($value);
        $widths = $bold ? self::HELVETICA_BOLD_WIDTHS : self::HELVETICA_WIDTHS;
        $units = 0;
        $length = strlen($encoded);
        for ($index = 0; $index < $length; $index++) {
            $units += (int) ($widths[ord($encoded[$index])] ?? 556);
        }
        return ($units / 1000.0) * $fontSize;
    }

    /**
     * Ajusta el texto por el ancho real de Helvetica/Helvetica-Bold (WinAnsi),
     * en lugar de estimar por cantidad de caracteres. El máximo de líneas se
     * aplica después de intentar conservar cada palabra completa.
     *
     * @return list<string>
     */
    private static function wrapTextToWidth(string $value, float $maximumWidth, float $fontSize, bool $bold, int $maximumLines): array
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        if ($value === '') {
            return [''];
        }
        $words = preg_split('/\s+/u', $value, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($words) || $words === []) {
            $words = [$value];
        }

        $lines = [];
        $line = '';
        foreach ($words as $word) {
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            if (self::estimatedTextWidth($candidate, $fontSize, $bold) <= $maximumWidth) {
                $line = $candidate;
                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
                $line = '';
            }
            if (self::estimatedTextWidth($word, $fontSize, $bold) <= $maximumWidth) {
                $line = $word;
                continue;
            }
            $parts = self::splitWordToWidth($word, $maximumWidth, $fontSize, $bold);
            foreach ($parts as $partIndex => $part) {
                if ($partIndex < count($parts) - 1) {
                    $lines[] = $part;
                } else {
                    $line = $part;
                }
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        if ($lines === []) {
            return [''];
        }
        if (count($lines) > $maximumLines) {
            $lines = array_slice($lines, 0, $maximumLines);
            $lastIndex = array_key_last($lines);
            $last = (string) $lines[$lastIndex];
            $ellipsis = '…';
            while ($last !== '' && self::estimatedTextWidth($last . $ellipsis, $fontSize, $bold) > $maximumWidth) {
                $characters = self::utf8Characters($last);
                array_pop($characters);
                $last = implode('', $characters);
            }
            $lines[$lastIndex] = rtrim($last) . $ellipsis;
        }
        return array_values($lines);
    }

    /** @return list<string> */
    private static function splitWordToWidth(string $word, float $maximumWidth, float $fontSize, bool $bold): array
    {
        $characters = self::utf8Characters($word);
        $parts = [];
        $part = '';
        foreach ($characters as $character) {
            $candidate = $part . $character;
            if ($part !== '' && self::estimatedTextWidth($candidate, $fontSize, $bold) > $maximumWidth) {
                $parts[] = $part;
                $part = $character;
            } else {
                $part = $candidate;
            }
        }
        if ($part !== '') {
            $parts[] = $part;
        }
        return $parts === [] ? [$word] : $parts;
    }

    /** @return list<string> */
    private static function utf8Characters(string $value): array
    {
        $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
        return is_array($characters) ? $characters : str_split($value);
    }

    private static function utf8CodePoint(string $character): int
    {
        $bytes = array_values(unpack('C*', $character) ?: []);
        $length = count($bytes);
        if ($length === 1) {
            return $bytes[0];
        }
        if ($length === 2) {
            return (($bytes[0] & 0x1F) << 6) | ($bytes[1] & 0x3F);
        }
        if ($length === 3) {
            return (($bytes[0] & 0x0F) << 12) | (($bytes[1] & 0x3F) << 6) | ($bytes[2] & 0x3F);
        }
        if ($length === 4) {
            return (($bytes[0] & 0x07) << 18) | (($bytes[1] & 0x3F) << 12) | (($bytes[2] & 0x3F) << 6) | ($bytes[3] & 0x3F);
        }
        return 0x3F;
    }

    /**
     * Codifica UTF-8 a Windows-1252 sin depender de iconv/mbstring. Conserva
     * vocales acentuadas, ñ, ü y los signos habituales del español.
     */
    private static function windows1252Bytes(string $value): string
    {
        $special = [
            0x20AC => 0x80, 0x201A => 0x82, 0x0192 => 0x83, 0x201E => 0x84,
            0x2026 => 0x85, 0x2020 => 0x86, 0x2021 => 0x87, 0x02C6 => 0x88,
            0x2030 => 0x89, 0x0160 => 0x8A, 0x2039 => 0x8B, 0x0152 => 0x8C,
            0x017D => 0x8E, 0x2018 => 0x91, 0x2019 => 0x92, 0x201C => 0x93,
            0x201D => 0x94, 0x2022 => 0x95, 0x2013 => 0x96, 0x2014 => 0x97,
            0x02DC => 0x98, 0x2122 => 0x99, 0x0161 => 0x9A, 0x203A => 0x9B,
            0x0153 => 0x9C, 0x017E => 0x9E, 0x0178 => 0x9F,
        ];
        $output = '';
        foreach (self::utf8Characters($value) as $character) {
            $codePoint = self::utf8CodePoint($character);
            if ($codePoint <= 0x7F || ($codePoint >= 0xA0 && $codePoint <= 0xFF)) {
                $output .= chr($codePoint);
            } elseif (isset($special[$codePoint])) {
                $output .= chr($special[$codePoint]);
            } else {
                $output .= '?';
            }
        }
        return $output;
    }

    /**
     * @param list<array{text:string,width:float,bold:bool,align:string}> $segments
     */
    private static function drawMergedLine(float $x, float $top, float $totalWidth, float $height, array $segments): string
    {
        $commands = '';
        $cursor = $x;
        foreach ($segments as $segment) {
            $width = $totalWidth * (float) $segment['width'];
            $commands .= self::rect($cursor, $top, $width, $height, [1.0, 1.0, 1.0], [0.0, 0.0, 0.0]);
            $commands .= self::drawCellText($cursor, $top, $width, $height, (string) $segment['text'], 9.2, (bool) $segment['bold'], [0.0, 0.0, 0.0], (string) $segment['align'], 1);
            $cursor += $width;
        }
        return $commands;
    }

    /** @param list<string> $pages */
    private function assemblePdf(array $pages, ?array $logo, array $metadata = []): string
    {
        // AES-256 con el manejador estándar de seguridad PDF revision 5.
        // La contraseña de apertura es opcional; la contraseña de propietario
        // aleatoria y no persistida protege los permisos definidos por el administrador.
        $securityOptions = is_array($metadata['pdf_security'] ?? null) ? $metadata['pdf_security'] : PdfSecuritySettings::defaults();
        $security = $this->createPdfSecurity($securityOptions);
        $fileKey = $security['file_key'];
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R /Extensions << /ADBE << /BaseVersion /1.7 /ExtensionLevel 3 >> >> >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $nextObject = 5;
        $logoObject = null;
        if ($logo !== null) {
            $logoObject = $nextObject++;
            $rawImage = (string) $logo['bytes'];
            $encryptedImage = $this->encryptPdfStream($rawImage, $fileKey);
            $logoDictionary = '<< /Type /XObject /Subtype /Image /Width ' . (int) $logo['width']
                . ' /Height ' . (int) $logo['height'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($encryptedImage) . " >>\nstream\n";
            $objects[$logoObject] = $logoDictionary . $encryptedImage . "\nendstream";
        }

        $pageObjectIds = [];
        $totalPages = count($pages);
        foreach ($pages as $pageIndex => $pageContent) {
            $pageNumberLabel = 'Página ' . ($pageIndex + 1) . ' de ' . $totalPages;
            $pageContent .= self::centeredText(self::LEFT_MARGIN, 772.0, self::CONTENT_WIDTH, $pageNumberLabel, 8.0, false, [0.30, 0.30, 0.30]);
            $contentId = $nextObject++;
            $pageId = $nextObject++;
            $pageObjectIds[] = $pageId;
            $encryptedContent = $this->encryptPdfStream($pageContent, $fileKey);
            $objects[$contentId] = '<< /Length ' . strlen($encryptedContent) . " >>\nstream\n" . $encryptedContent . "\nendstream";
            $resources = '/Font << /F1 3 0 R /F2 4 0 R >>';
            if ($logoObject !== null) {
                $resources .= ' /XObject << /Im1 ' . $logoObject . ' 0 R >>';
            }
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::PAGE_WIDTH . ' ' . self::PAGE_HEIGHT
                . '] /Resources << ' . $resources . ' >> /Contents ' . $contentId . ' 0 R >>';
        }
        $kids = implode(' ', array_map(static fn (int $id): string => $id . ' 0 R', $pageObjectIds));
        $objects[2] = '<< /Type /Pages /Kids [' . $kids . '] /Count ' . count($pageObjectIds) . ' >>';

        $infoObject = $nextObject++;
        $objects[$infoObject] = $this->buildPdfInfoDictionary($metadata, $fileKey);
        $encryptionObject = $nextObject++;
        // El diccionario de cifrado nunca se cifra. Sus cadenas O/U/OE/UE/Perms
        // son valores binarios hexadecimales definidos por el estándar PDF.
        $objects[$encryptionObject] = $security['dictionary'];

        ksort($objects, SORT_NUMERIC);
        $pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        $maximum = (int) max(array_keys($objects));
        for ($id = 1; $id <= $maximum; $id++) {
            if (!isset($objects[$id])) {
                throw new \RuntimeException('No se pudo construir la estructura interna del PDF.');
            }
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $objects[$id] . "\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . ($maximum + 1) . "\n0000000000 65535 f \n";
        for ($id = 1; $id <= $maximum; $id++) {
            $pdf .= sprintf('%010d 00000 n ', $offsets[$id]) . "\n";
        }
        $fileId = bin2hex($security['file_id']);
        $pdf .= 'trailer << /Size ' . ($maximum + 1) . ' /Root 1 0 R /Info ' . $infoObject . ' 0 R /Encrypt '
            . $encryptionObject . ' 0 R /ID [<' . $fileId . '><' . $fileId . ">] >>\nstartxref\n" . $xrefOffset . "\n%%EOF\n";
        return $pdf;
    }

    /**
     * Crea la estructura de cifrado PDF Standard Security Handler R5/AES-256.
     * La contraseña de apertura es opcional y la recibe descifrada solo en memoria.
     * La contraseña de propietario es aleatoria por archivo y nunca se almacena.
     *
     * @return array{file_key:string,file_id:string,dictionary:string}
     */
    private function createPdfSecurity(array $options = []): array
    {
        if (!function_exists('openssl_encrypt')) {
            throw new \RuntimeException('La extensión OpenSSL es necesaria para proteger los reportes PDF.');
        }

        $fileKey = random_bytes(32);
        $fileId = random_bytes(16);
        $defaults = PdfSecuritySettings::defaults();
        $settings = array_replace($defaults, $options);
        $userPassword = (string) ($settings['open_password'] ?? '');
        if (strlen($userPassword) > 127 || preg_match('/[\x00-\x1F\x7F]/', $userPassword) === 1) {
            throw new \RuntimeException('La contraseña de apertura PDF contiene caracteres no compatibles o supera 127 bytes.');
        }
        $ownerPassword = bin2hex(random_bytes(32));
        $userValidationSalt = random_bytes(8);
        $userKeySalt = random_bytes(8);
        $ownerValidationSalt = random_bytes(8);
        $ownerKeySalt = random_bytes(8);

        $userHash = hash('sha256', $userPassword . $userValidationSalt, true);
        $userEntry = $userHash . $userValidationSalt . $userKeySalt;
        $userEncryptionKey = hash('sha256', $userPassword . $userKeySalt, true);
        $userEncryptedKey = $this->encryptPdfKey($fileKey, $userEncryptionKey);

        $ownerHash = hash('sha256', $ownerPassword . $ownerValidationSalt . $userEntry, true);
        $ownerEntry = $ownerHash . $ownerValidationSalt . $ownerKeySalt;
        $ownerEncryptionKey = hash('sha256', $ownerPassword . $ownerKeySalt . $userEntry, true);
        $ownerEncryptedKey = $this->encryptPdfKey($fileKey, $ownerEncryptionKey);

        // PDF Standard Security Handler R5: conserva en 1 los bits reservados
        // y habilita permisos de forma explícita según la política del administrador.
        // Bits: 3 impresión, 4 modificación, 5 copia, 6 anotaciones,
        // 9 formularios, 10 accesibilidad, 11 ensamblado, 12 alta resolución.
        $permissions = 0xFFFFF0C3;
        $permissionMap = [
            'allow_printing' => 0x00000004,
            'allow_modification' => 0x00000008,
            'allow_copying' => 0x00000010,
            'allow_annotations' => 0x00000020,
            'allow_form_filling' => 0x00000100,
            'allow_accessibility' => 0x00000200,
            'allow_document_assembly' => 0x00000400,
            'allow_high_resolution_printing' => 0x00000800,
        ];
        foreach ($permissionMap as $setting => $bit) {
            if (($settings[$setting] ?? $defaults[$setting]) === true) {
                $permissions |= $bit;
            }
        }
        if (!$settings['allow_printing']) {
            $permissions &= ~0x00000800;
        }
        if ($permissions >= 0x80000000) {
            $permissions -= 0x100000000;
        }
        $permissionBytes = pack('V', $permissions & 0xFFFFFFFF) . "\xFF\xFF\xFF\xFF" . 'T' . 'adb' . random_bytes(4);
        $encryptedPermissions = openssl_encrypt(
            $permissionBytes,
            'aes-256-ecb',
            $fileKey,
            OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING
        );
        if (!is_string($encryptedPermissions) || strlen($encryptedPermissions) !== 16) {
            throw new \RuntimeException('No se pudieron proteger los permisos del PDF.');
        }

        $dictionary = '<< /Filter /Standard /V 5 /Length 256 /R 5'
            . ' /O <' . bin2hex($ownerEntry) . '>'
            . ' /U <' . bin2hex($userEntry) . '>'
            . ' /OE <' . bin2hex($ownerEncryptedKey) . '>'
            . ' /UE <' . bin2hex($userEncryptedKey) . '>'
            . ' /P ' . $permissions
            . ' /Perms <' . bin2hex($encryptedPermissions) . '>'
            . ' /EncryptMetadata true'
            . ' /CF << /StdCF << /Type /CryptFilter /CFM /AESV3 /AuthEvent /DocOpen /Length 32 >> >>'
            . ' /StmF /StdCF /StrF /StdCF >>';

        return ['file_key' => $fileKey, 'file_id' => $fileId, 'dictionary' => $dictionary];
    }

    /** AES-256-CBC sin padding para las claves UE/OE del estándar PDF R5. */
    private function encryptPdfKey(string $fileKey, string $encryptionKey): string
    {
        $encrypted = openssl_encrypt(
            $fileKey,
            'aes-256-cbc',
            $encryptionKey,
            OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
            str_repeat("\0", 16)
        );
        if (!is_string($encrypted) || strlen($encrypted) !== 32) {
            throw new \RuntimeException('No se pudo cifrar la clave maestra del PDF.');
        }
        return $encrypted;
    }

    /** AES-256-CBC con IV aleatorio y padding PKCS#7, usado para streams/cadenas. */
    private function encryptPdfStream(string $bytes, string $fileKey): string
    {
        $iv = random_bytes(16);
        $encrypted = openssl_encrypt($bytes, 'aes-256-cbc', $fileKey, OPENSSL_RAW_DATA, $iv);
        if (!is_string($encrypted) || $encrypted === '') {
            throw new \RuntimeException('No se pudo cifrar el contenido del PDF.');
        }
        return $iv . $encrypted;
    }

    /**
     * Construye los metadatos PDF estándar. Se cifran como cadenas PDF para que
     * Autor/Creador/Productor no queden expuestos en claro dentro del archivo.
     */
    private function buildPdfInfoDictionary(array $metadata, string $fileKey): string
    {
        $department = trim((string) ($metadata['department_name'] ?? ''));
        $reportLabel = trim((string) ($metadata['report_label'] ?? ''));
        $author = trim((string) ($metadata['created_by'] ?? ''));
        if ($author === '') {
            $author = 'Usuario no disponible';
        }
        $applicationName = trim((string) ($metadata['application_name'] ?? 'ZKTimeNet'));
        if ($applicationName === '') {
            $applicationName = 'ZKTimeNet';
        }
        $version = class_exists(\ZkTimeNet\Core\Version::class) ? \ZkTimeNet\Core\Version::VERSION : '1.2.66';
        $title = 'Reporte de asistencia' . ($department !== '' ? ' - ' . $department : '');
        if ($reportLabel !== '') {
            $title .= ' (' . $reportLabel . ')';
        }
        $subject = 'Reporte de asistencia';
        if ($department !== '') {
            $subject .= ' del departamento ' . $department;
        }
        $period = trim((string) ($metadata['week'] ?? ''));
        if ($period !== '') {
            $subject .= ', semana ' . $period;
        }

        $values = [
            'Title' => $title,
            'Author' => $author,
            'Subject' => $subject,
            'Creator' => 'ZKTimeNet Personal Framework ' . $version,
            'Producer' => 'ZKTimeNet PDF Engine ' . $version,
            'Application' => $applicationName,
            'CreationDate' => $this->pdfDate(),
            'ModDate' => $this->pdfDate(),
            'Company' => trim((string) ($metadata['company_name'] ?? '')),
            'Source' => trim((string) ($metadata['source_filename'] ?? '')),
        ];
        $entries = [];
        foreach ($values as $key => $value) {
            $entries[] = '/' . $key . ' <' . bin2hex($this->encryptPdfStream($this->pdfUnicodeBytes((string) $value), $fileKey)) . '>';
        }
        $entries[] = '/Trapped /False';
        return '<< ' . implode(' ', $entries) . ' >>';
    }

    private function pdfUnicodeBytes(string $value): string
    {
        $output = "\xFE\xFF";
        foreach (self::utf8Characters($value) as $character) {
            $codePoint = self::utf8CodePoint($character);
            if ($codePoint <= 0xFFFF) {
                $output .= pack('n', $codePoint);
                continue;
            }
            $codePoint -= 0x10000;
            $high = 0xD800 | (($codePoint >> 10) & 0x3FF);
            $low = 0xDC00 | ($codePoint & 0x3FF);
            $output .= pack('n2', $high, $low);
        }
        return $output;
    }

    private function pdfDate(): string
    {
        $offset = date('O');
        $sign = str_starts_with($offset, '-') ? '-' : '+';
        $hours = substr($offset, 1, 2);
        $minutes = substr($offset, 3, 2);
        return 'D:' . date('YmdHis') . $sign . $hours . "'" . $minutes . "'";
    }

    /** @return array{bytes:string,width:int,height:int}|null */
    private function prepareLogo(mixed $logo): ?array
    {
        if (!is_array($logo)) {
            return null;
        }
        $path = (string) ($logo['path'] ?? '');
        if ($path === '' || !is_file($path) || !is_readable($path) || (int) filesize($path) > 2_097_152) {
            return null;
        }
        $imageInfo = @getimagesize($path);
        if (!is_array($imageInfo) || (int) $imageInfo[0] < 1 || (int) $imageInfo[1] < 1 || (int) $imageInfo[0] * (int) $imageInfo[1] > 2_500_000) {
            return null;
        }
        $mime = strtolower((string) ($imageInfo['mime'] ?? ''));
        $bytes = false;
        if ($mime === 'image/jpeg') {
            $bytes = file_get_contents($path);
        } elseif (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
            $sourceBytes = file_get_contents($path);
            $image = is_string($sourceBytes) ? @imagecreatefromstring($sourceBytes) : false;
            if ($image !== false) {
                $width = (int) imagesx($image);
                $height = (int) imagesy($image);
                $canvas = imagecreatetruecolor($width, $height);
                if ($canvas !== false) {
                    $white = imagecolorallocate($canvas, 255, 255, 255);
                    imagefill($canvas, 0, 0, $white);
                    imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);
                    ob_start();
                    imagejpeg($canvas, null, 88);
                    $encoded = ob_get_clean();
                    if (is_string($encoded) && $encoded !== '') {
                        $bytes = $encoded;
                    }
                    imagedestroy($canvas);
                }
                imagedestroy($image);
            }
        }
        if (!is_string($bytes) || $bytes === '') {
            return null;
        }
        return ['bytes' => $bytes, 'width' => (int) $imageInfo[0], 'height' => (int) $imageInfo[1]];
    }

    private function logoIsUsable(mixed $logo): bool
    {
        return $this->prepareLogo($logo) !== null;
    }

    private static function imageCommand(float $x, float $top, float $width, float $height): string
    {
        $bottom = self::PAGE_HEIGHT - $top - $height;
        return "q\n" . $width . " 0 0 " . $height . ' ' . $x . ' ' . $bottom . " cm\n/Im1 Do\nQ\n";
    }

    /** @param array{0:float,1:float,2:float} $color */
    private static function rect(float $x, float $top, float $width, float $height, array $fill, ?array $stroke = null): string
    {
        $bottom = self::PAGE_HEIGHT - $top - $height;
        if ($stroke !== null) {
            return sprintf("q\n%.3F %.3F %.3F rg\n%.3F %.3F %.3F RG\n%.2F w\n%.3F %.3F %.3F %.3F re\nB\nQ\n", $fill[0], $fill[1], $fill[2], $stroke[0], $stroke[1], $stroke[2], 0.35, $x, $bottom, $width, $height);
        }
        return sprintf("%.3F %.3F %.3F rg\n%.3F %.3F %.3F %.3F re\nf\n", $fill[0], $fill[1], $fill[2], $x, $bottom, $width, $height);
    }

    /** @param array{0:float,1:float,2:float} $color */
    private static function line(float $x1, float $top1, float $x2, float $top2, array $color, float $width): string
    {
        return sprintf("%.3F %.3F %.3F RG\n%.2F w\n%.3F %.3F m\n%.3F %.3F l\nS\n", $color[0], $color[1], $color[2], $width, $x1, self::PAGE_HEIGHT - $top1, $x2, self::PAGE_HEIGHT - $top2);
    }

    /** @param array{0:float,1:float,2:float} $color */
    private static function text(float $x, float $top, string $value, float $size, bool $bold, array $color): string
    {
        $font = $bold ? 'F2' : 'F1';
        $y = self::PAGE_HEIGHT - $top - $size;
        $encoded = self::pdfString($value);
        return sprintf("BT /%s %.2F Tf %.3F %.3F %.3F rg 1 0 0 1 %.3F %.3F Tm (%s) Tj ET\n", $font, $size, $color[0], $color[1], $color[2], $x, $y, $encoded);
    }

    private static function pdfString(string $value): string
    {
        $value = self::windows1252Bytes($value);
        $value = str_replace(["\\", '(', ')', "\r", "\n"], ["\\\\", '\\(', '\\)', ' ', ' '], $value);
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', ' ', $value) ?? '';
    }

    private static function cleanText(string $value): string
    {
        $value = str_replace(["\0", "\r"], ['', ' '], $value);
        return trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value);
    }

    private static function normalize(string $value): string
    {
        $value = function_exists('mb_strtolower') ? mb_strtolower(trim($value), 'UTF-8') : strtolower(trim($value));
        $value = strtr($value, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }

    private static function formatDate(string $date): string
    {
        $timestamp = strtotime($date);
        return $timestamp === false ? $date : date('d/m/Y', $timestamp);
    }

    private static function elementText(DOMNode $element): string
    {
        $text = '';
        if ($element instanceof DOMElement && $element->localName === 't') {
            return $element->textContent;
        }
        if ($element instanceof DOMElement) {
            foreach ($element->getElementsByTagNameNS(self::NS_MAIN, 't') as $node) {
                $text .= $node->textContent;
            }
        }
        return $text;
    }

    private static function loadXml(string $xml, string $errorMessage): DOMDocument
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            if (!$document->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT)) {
                throw new \RuntimeException($errorMessage);
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        return $document;
    }

    private static function normalizeZipPath(string $target, string $base): string
    {
        $path = str_starts_with($target, '/') ? ltrim($target, '/') : $base . '/' . $target;
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if ($parts === []) {
                    throw new \RuntimeException('Relación XLSX fuera del paquete.');
                }
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }
        return implode('/', $parts);
    }

    private static function columnNumber(string $letters): int
    {
        $number = 0;
        foreach (str_split(strtoupper($letters)) as $letter) {
            $number = ($number * 26) + ord($letter) - 64;
        }
        return $number;
    }

    private function uniquePdfName(string $name, array &$used): string
    {
        $base = preg_replace('/\.pdf$/i', '', $name) ?: 'reporte';
        $candidate = $base . '.pdf';
        $suffix = 2;
        while (isset($used[strtolower($candidate)])) {
            $candidate = $base . '_' . $suffix . '.pdf';
            $suffix++;
        }
        $used[strtolower($candidate)] = true;
        return $candidate;
    }
}
