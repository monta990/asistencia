<?php
declare(strict_types=1);
require dirname(__DIR__) . '/vendor/autoload.php';
use ZkTimeNet\Repositories\ReportRepository;
$cases = [
    ['2026', '44', '2644'],
    ['2026', '53', '2653'],
    ['2026', '01', '2601'],
    ['2000', '01', '0001'],
    ['2126', '44', '2644'],
];
foreach ($cases as [$year, $week, $expected]) {
    if (ReportRepository::weekCode($year, $week) !== $expected) {
        throw new RuntimeException('Código incorrecto para ' . $year . ' semana ' . $week);
    }
}
$boundary = ReportRepository::weekCodesFromRange('2025-12-29', '2026-01-04');
if ($boundary !== ['2601']) {
    throw new RuntimeException('El cambio de año debe usar el año ISO: se esperaba 2601.');
}
$crossCentury = ReportRepository::weekCodesFromRange('2026-12-28', '2027-01-10');
if ($crossCentury !== ['2653', '2701']) {
    throw new RuntimeException('El rango debe conservar los dos códigos de semanas ISO que cruza.');
}
try {
    ReportRepository::weekCode('2025', '53');
    throw new RuntimeException('Se aceptó la semana 53 en un año ISO que no la tiene.');
} catch (InvalidArgumentException) {
    // expected
}
try {
    ReportRepository::weekCode('2026', '00');
    throw new RuntimeException('Se aceptó una semana cero.');
} catch (InvalidArgumentException) {
    // expected
}
echo "OK: YYWW formatting, ISO boundaries, zero padding and invalid-week rejection.\n";
