<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ZkTimeNet\Services\AttendancePunctualityCalculator;

$records = [
    ['row' => 84, 'date' => '2026-10-26', 'employee_id' => '564', 'shift' => '7:30 A 4:00(07:30-16:00)', 'entry' => '07:32'],
    ['row' => 85, 'date' => '2026-10-27', 'employee_id' => '564', 'shift' => '7:30 A 4:00(07:30-16:00)', 'entry' => '07:27'],
    ['row' => 86, 'date' => '2026-10-28', 'employee_id' => '564', 'shift' => '7:30 A 4:00(07:30-16:00)', 'entry' => '07:31'],
    ['row' => 87, 'date' => '2026-10-28', 'employee_id' => '564', 'shift' => '7:30 A 4:00(07:30-16:00)', 'entry' => '16:37'],
    ['row' => 89, 'date' => '2026-10-29', 'employee_id' => '564', 'shift' => '7:30 A 4:00(07:30-16:00)', 'entry' => '09:53'],
    ['row' => 88, 'date' => '2026-10-29', 'employee_id' => '564', 'shift' => '7:30 A 4:00(07:30-16:00)', 'entry' => '07:29'],
    ['row' => 90, 'date' => '2026-10-30', 'employee_id' => '564', 'shift' => '7:30 A 4:00(07:30-16:00)', 'entry' => '07:55'],
    ['row' => 91, 'date' => '2026-10-31', 'employee_id' => '564', 'shift' => '7:30 A 4:00(07:30-16:00)', 'entry' => null],
    ['row' => 92, 'date' => '2026-11-01', 'employee_id' => '564', 'shift' => '7:30 A 4:00(07:30-16:00)', 'entry' => '07:30'],
    ['row' => 93, 'date' => '2026-11-02', 'employee_id' => '32', 'shift' => 'Default(08:00-17:00)', 'entry' => '07:59'],
    ['row' => 94, 'date' => '2026-11-03', 'employee_id' => '32', 'shift' => '7:00 A 3:00(07:00-15:00)', 'entry' => 0.2916666667],
    ['row' => 95, 'date' => '2026-11-04', 'employee_id' => '32', 'shift' => 'Sin horario asignado', 'entry' => '08:00'],
    ['row' => 96, 'date' => '2026-10-26', 'employee_id' => '565', 'shift' => 'Default(08:00-17:00)', 'entry' => '08:02'],
    ['row' => 97, 'date' => '2026-11-05', 'employee_id' => '40', 'shift' => '8:00 A 5:00(08:00-17:00)', 'entry' => '08:01'],
    ['row' => 98, 'date' => '2026-11-05', 'employee_id' => '41', 'shift' => '7:00 A 4:00(07:00-16:00)', 'entry' => '06:59'],
    ['row' => 99, 'date' => '2026-11-05', 'employee_id' => '42', 'shift' => '7:00 A 3:00(07:00-15:00)', 'entry' => '07:00'],
    ['row' => 100, 'date' => '2026-11-05', 'employee_id' => '43', 'shift' => '7:00 A 3:30(07:00-15:30)', 'entry' => '07:01'],
    ['row' => 101, 'date' => '2026-11-05', 'employee_id' => '44', 'shift' => '7:00 A 5:00(07:00-17:00)', 'entry' => (1 + (6 * 60 + 59) / 1440)],
];

$result = AttendancePunctualityCalculator::calculate($records);
$expected = [
    84 => ['text' => '00:02', 'kind' => 'late', 'minutes' => 2],
    85 => ['text' => '00:03', 'kind' => 'early', 'minutes' => 3],
    86 => ['text' => '00:01', 'kind' => 'late', 'minutes' => 1],
    88 => ['text' => '00:01', 'kind' => 'early', 'minutes' => 1],
    90 => ['text' => '00:25', 'kind' => 'late', 'minutes' => 25],
    92 => ['text' => '00:00', 'kind' => 'ontime', 'minutes' => 0],
    93 => ['text' => '00:01', 'kind' => 'early', 'minutes' => 1],
    94 => ['text' => '00:00', 'kind' => 'ontime', 'minutes' => 0],
    96 => ['text' => '00:02', 'kind' => 'late', 'minutes' => 2],
    97 => ['text' => '00:01', 'kind' => 'late', 'minutes' => 1],
    98 => ['text' => '00:01', 'kind' => 'early', 'minutes' => 1],
    99 => ['text' => '00:00', 'kind' => 'ontime', 'minutes' => 0],
    100 => ['text' => '00:01', 'kind' => 'late', 'minutes' => 1],
    101 => ['text' => '00:01', 'kind' => 'early', 'minutes' => 1],
];

if (count($result) !== count($expected)) {
    fwrite(STDERR, 'Se esperaban ' . count($expected) . ' resultados y se obtuvieron ' . count($result) . PHP_EOL);
    exit(1);
}
foreach ($expected as $row => $values) {
    foreach ($values as $key => $expectedValue) {
        if (($result[$row][$key] ?? null) !== $expectedValue) {
            fwrite(STDERR, "Resultado inesperado para fila {$row}, {$key}." . PHP_EOL);
            exit(1);
        }
    }
}
if (isset($result[87]) || isset($result[89]) || isset($result[91]) || isset($result[95])) {
    fwrite(STDERR, 'Se calculó una segunda checada o un registro sin hora/horario válido.' . PHP_EOL);
    exit(1);
}

echo "attendance-punctuality-smoke: OK\n";
