<?php
declare(strict_types=1);

namespace ZkTimeNet\Services;

/**
 * Calcula la diferencia entre la primera entrada de cada fecha y el inicio
 * programado que aparece dentro de paréntesis en la columna Turno.
 *
 * @phpstan-type AttendanceRecord array{row:int,date:string,employee_id?:string,shift:string,entry:string|int|float|null}
 * @phpstan-type AttendanceResult array{row:int,text:string,minutes:int,kind:'late'|'early'|'ontime'}
 */
final class AttendancePunctualityCalculator
{
    /**
     * @param list<AttendanceRecord> $records
     * @return array<int,AttendanceResult> Resultados indexados por número de fila de origen.
     */
    public static function calculate(array $records): array
    {
        $firstByDate = [];
        foreach ($records as $record) {
            $row = (int) ($record['row'] ?? 0);
            $date = trim((string) ($record['date'] ?? ''));
            $employeeId = trim((string) ($record['employee_id'] ?? ''));
            $entryMinutes = self::parseClockMinutes($record['entry'] ?? null);
            $scheduledMinutes = self::parseShiftStartMinutes((string) ($record['shift'] ?? ''));
            if ($row < 1 || $date === '' || $entryMinutes === null || $scheduledMinutes === null) {
                continue;
            }

            $dateKey = $employeeId . "\0" . $date;
            $current = $firstByDate[$dateKey] ?? null;
            if ($current === null
                || $entryMinutes < $current['entry_minutes']
                || ($entryMinutes === $current['entry_minutes'] && $row < $current['row'])) {
                $firstByDate[$dateKey] = [
                    'row' => $row,
                    'entry_minutes' => $entryMinutes,
                    'scheduled_minutes' => $scheduledMinutes,
                ];
            }
        }

        $results = [];
        foreach ($firstByDate as $first) {
            $difference = $first['entry_minutes'] - $first['scheduled_minutes'];
            $kind = $difference > 0 ? 'late' : ($difference < 0 ? 'early' : 'ontime');
            $absoluteMinutes = abs($difference);
            $results[$first['row']] = [
                'row' => $first['row'],
                'text' => sprintf('%02d:%02d', intdiv($absoluteMinutes, 60), $absoluteMinutes % 60),
                'minutes' => $absoluteMinutes,
                'kind' => $kind,
            ];
        }

        return $results;
    }

    private static function parseShiftStartMinutes(string $shift): ?int
    {
        if (preg_match('/\(\s*(\d{1,2}:\d{2})\s*[-–—]\s*\d{1,2}:\d{2}\s*\)/u', $shift, $match) !== 1) {
            return null;
        }
        return self::parseClockMinutes($match[1]);
    }

    private static function parseClockMinutes(mixed $value): ?int
    {
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)))) {
            $serial = (float) $value;
            if (!is_finite($serial) || $serial < 0.0) {
                return null;
            }
            // Excel puede almacenar una hora como fracción del día o como parte
            // decimal de un serial de fecha/hora completo.
            $fraction = $serial - floor($serial);
            return ((int) round($fraction * 1440)) % 1440;
        }

        $text = trim((string) ($value ?? ''));
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $text, $match) !== 1) {
            return null;
        }
        $hours = (int) $match[1];
        $minutes = (int) $match[2];
        if ($hours > 23 || $minutes > 59) {
            return null;
        }
        return ($hours * 60) + $minutes;
    }
}
