<?php
declare(strict_types=1);

namespace ZkTimeNet\Services;

/**
 * Analiza pares Nombre/ID y filas de asistencia con encabezado ID/Turno del XLSX.
 * Conserva compatibilidad con el rótulo IS de formatos heredados y verifica que cada
 * empleado aparezca dentro de una sección de departamento.
 *
 * Recibe filas ya decodificadas por DepartmentSplitter: label es el texto de A,
 * value el valor asociado en D y row el número físico de fila en la hoja.
 */
final class EmployeeDepartmentValidator
{
    /**
     * @param list<array{label:string,value:string,row:int}> $rows
     * @return array{checked:int,unassigned:list<array{employee_number:string,name:string,row:int}>}
     */
    public static function analyze(array $rows): array
    {
        $currentDepartment = null;
        $pending = ['employee_number' => '', 'name' => '', 'row' => 0];
        $checked = 0;
        $unassigned = [];
        $seen = [];

        $flush = static function () use (&$pending, &$currentDepartment, &$checked, &$unassigned, &$seen): void {
            $number = trim((string) $pending['employee_number']);
            $name = trim((string) $pending['name']);
            if ($number !== '' && $name !== '') {
                $checked++;
                if ($currentDepartment === null) {
                    $key = self::normalize($number . "\0" . $name);
                    if (!isset($seen[$key])) {
                        $seen[$key] = true;
                        $unassigned[] = [
                            'employee_number' => $number,
                            'name' => $name,
                            'row' => max(1, (int) $pending['row']),
                        ];
                    }
                }
            }
            $pending = ['employee_number' => '', 'name' => '', 'row' => 0];
        };

        foreach ($rows as $row) {
            $label = self::normalize((string) ($row['label'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));
            $rowNumber = max(1, (int) ($row['row'] ?? 1));

            if ($label === 'departamento') {
                $flush();
                $department = self::normalize($value);
                $currentDepartment = $department !== '' && !in_array($department, [
                    'sin departamento', 'sin departamento asignado', 'sin asignar', 'no asignado', 'no asignada', 'no tiene departamento', 'sin area', 'sin área', 'ninguno', 'ninguna', 'n/a', 'na', '-',
                ], true) ? $value : null;
                continue;
            }

            if ($label === 'nombre') {
                // Si ya había un nombre, la fila inicia un nuevo empleado. Si solo
                // había ID o el identificador heredado IS, se admite este orden alternativo de campos.
                if ($pending['name'] !== '') {
                    $flush();
                }
                $pending['name'] = $value;
                if ($pending['row'] === 0) {
                    $pending['row'] = $rowNumber;
                }
                continue;
            }

            if ($label === 'id') {
                // En el formato de pares, ID contiene directamente el número de empleado.
                // En TimeCardReport, la misma etiqueta es el encabezado ID / Turno y el
                // número aparece en la primera columna de las filas fechadas.
                if (self::normalize($value) === 'turno') {
                    if ($pending['employee_number'] !== '') {
                        $flush();
                    }
                } elseif ($value !== '') {
                    if ($pending['employee_number'] !== '') {
                        $flush();
                    }
                    $pending['employee_number'] = $value;
                    if ($pending['row'] === 0) {
                        $pending['row'] = $rowNumber;
                    }
                }
                continue;
            }

            // Compatibilidad de lectura para archivos heredados que etiquetaban
            // explícitamente el número de empleado como IS.
            if ($label === 'is') {
                if ($pending['employee_number'] !== '') {
                    $flush();
                }
                $pending['employee_number'] = $value;
                if ($pending['row'] === 0) {
                    $pending['row'] = $rowNumber;
                }
                continue;
            }

            // Compatibilidad con TimeCardReport: el identificador está en la columna A
            // de las filas fechadas; DepartmentSplitter solo pasa estas filas cuando
            // ya detectó el encabezado ID / Turno y una fecha válida en la columna C.
            if ($pending['name'] !== ''
                && $pending['employee_number'] === ''
                && preg_match('/^\d+$/D', $label) === 1) {
                $pending['employee_number'] = $label;
                if ($pending['row'] === 0) {
                    $pending['row'] = $rowNumber;
                }
                continue;
            }
            if ($label === 'horas totales' || str_starts_with($label, 'fecha / hora:') || $label === 'generado') {
                $flush();
            }
        }
        $flush();

        return ['checked' => $checked, 'unassigned' => $unassigned];
    }

    private static function normalize(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        $value = strtr($value, ['Á' => 'á', 'É' => 'é', 'Í' => 'í', 'Ó' => 'ó', 'Ú' => 'ú', 'Ü' => 'ü', 'Ñ' => 'ñ']);
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }
}
