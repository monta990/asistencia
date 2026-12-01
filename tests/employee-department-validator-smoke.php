<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ZkTimeNet\Services\EmployeeDepartmentValidator;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Compatibilidad heredada: pares IS/Nombre, independientemente del orden, y rótulos sin departamento.
$rows = [
    ['label' => 'Departamento', 'value' => 'OPERACIONES', 'row' => 5],
    ['label' => 'Nombre', 'value' => 'Ana López', 'row' => 8],
    ['label' => 'IS', 'value' => '00125', 'row' => 9],
    ['label' => 'ID', 'value' => 'Turno', 'row' => 10],
    ['label' => 'Nombre', 'value' => 'Luis Pérez', 'row' => 18],
    ['label' => 'IS', 'value' => '00126', 'row' => 19],
    ['label' => 'ID', 'value' => 'Turno', 'row' => 20],
    ['label' => 'Departamento', 'value' => '', 'row' => 30],
    ['label' => 'Nombre', 'value' => 'María Torres', 'row' => 32],
    ['label' => 'IS', 'value' => '00991', 'row' => 33],
    ['label' => 'ID', 'value' => 'Turno', 'row' => 34],
    ['label' => 'Departamento', 'value' => 'SIN DEPARTAMENTO', 'row' => 40],
    ['label' => 'IS', 'value' => '00992', 'row' => 41],
    ['label' => 'Nombre', 'value' => 'Jorge Ruiz', 'row' => 42],
    ['label' => 'ID', 'value' => 'Turno', 'row' => 43],
];
$result = EmployeeDepartmentValidator::analyze($rows);
check($result['checked'] === 4, 'All four complete employee records must be inspected regardless of field order.');
check(count($result['unassigned']) === 2, 'Exactly the employees without a department must be returned.');


// Formato actual TimeCardReport: Nombre está en su fila; ID/Turno es el encabezado
// de la tabla y el número de empleado aparece en A en cada fila fechada.
$currentIdFormat = EmployeeDepartmentValidator::analyze([
    ['label' => 'Departamento', 'value' => 'ADMINISTRACION', 'row' => 80],
    ['label' => 'Nombre', 'value' => 'ROCIO GUADALUPE SALAZAR QUIJADA', 'row' => 82],
    ['label' => 'ID', 'value' => 'Turno', 'row' => 83],
    ['label' => '564', 'value' => '7:30 A 4:00(07:30-16:00)', 'row' => 84],
    ['label' => '564', 'value' => '7:30 A 4:00(07:30-16:00)', 'row' => 85],
    ['label' => 'Horas totales', 'value' => '', 'row' => 93],
    ['label' => 'Departamento', 'value' => '', 'row' => 95],
    ['label' => 'Nombre', 'value' => 'EMPLEADO SIN DEPARTAMENTO', 'row' => 97],
    ['label' => 'ID', 'value' => 'Turno', 'row' => 98],
    ['label' => '565', 'value' => 'Default(08:00-17:00)', 'row' => 99],
    ['label' => '565', 'value' => 'Default(08:00-17:00)', 'row' => 100],
    ['label' => 'Horas totales', 'value' => '', 'row' => 101],
]);
check($currentIdFormat['checked'] === 2, 'The current ID/Turno table format must count both employees using numeric IDs from the first column.');
check(count($currentIdFormat['unassigned']) === 1, 'Only the employee in the empty Department section must be flagged.');
check($currentIdFormat['unassigned'][0]['employee_number'] === '565', 'The numeric ID from the attendance table must be kept as the employee number.');
check($currentIdFormat['unassigned'][0]['name'] === 'EMPLEADO SIN DEPARTAMENTO', 'The name paired with the ID/Turno table must be kept.');

// Algunas exportaciones usan ID directamente como etiqueta y número en D.
$directId = EmployeeDepartmentValidator::analyze([
    ['label' => 'Nombre', 'value' => 'EMPLEADO ID DIRECTO', 'row' => 110],
    ['label' => 'ID', 'value' => '00666', 'row' => 111],
]);
check($directId['checked'] === 1 && $directId['unassigned'][0]['employee_number'] === '00666', 'An explicit ID/Nombre pair must be recognized without requiring an IS label.');
check($result['unassigned'][0]['employee_number'] === '00991' && $result['unassigned'][0]['name'] === 'María Torres', 'Legacy IS and Nombre values must still be preserved.');
check($result['unassigned'][0]['row'] === 32, 'The XLSX source row must be available for correction.');
check($result['unassigned'][1]['employee_number'] === '00992' && $result['unassigned'][1]['name'] === 'Jorge Ruiz', 'Legacy IS-first records and the explicit no-department label must be detected.');

// Los datos repetidos del mismo empleado no deben duplicar la advertencia.
$duplicates = EmployeeDepartmentValidator::analyze([
    ['label' => 'Nombre', 'value' => 'Ana López', 'row' => 2],
    ['label' => 'IS', 'value' => '125', 'row' => 3],
    ['label' => 'ID', 'value' => 'Turno', 'row' => 4],
    ['label' => 'Nombre', 'value' => 'Ana López', 'row' => 5],
    ['label' => 'IS', 'value' => '125', 'row' => 6],
]);
check($duplicates['checked'] === 2 && count($duplicates['unassigned']) === 1, 'Repeated employee rows must be deduplicated in the blocking list.');

// Un encabezado de empleado incompleto nunca se debe contar como registro válido.
$incomplete = EmployeeDepartmentValidator::analyze([
    ['label' => 'Nombre', 'value' => '', 'row' => 1],
    ['label' => 'IS', 'value' => '', 'row' => 2],
]);
check($incomplete['checked'] === 0 && $incomplete['unassigned'] === [], 'Empty field labels must not create phantom employees.');


$areaLabel = EmployeeDepartmentValidator::analyze([
    ['label' => 'Departamento', 'value' => 'SIN ÁREA', 'row' => 1],
    ['label' => 'Nombre', 'value' => 'Rosa Díaz', 'row' => 2],
    ['label' => 'IS', 'value' => '300', 'row' => 3],
    ['label' => 'ID', 'value' => 'Turno', 'row' => 4],
]);
check(count($areaLabel['unassigned']) === 1, 'Uppercase accented unassigned department labels must be recognized.');

echo "OK: employee-to-department validation covers legacy IS compatibility, ID/Turno rows, ID/Nombre pairs, unassigned sections, deduplication and incomplete data.\n";
