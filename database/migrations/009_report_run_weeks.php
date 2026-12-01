<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Índice histórico de semanas contenidas en cada ejecución. Se permite que los
    // registros heredados duplicados permanezcan; las altas nuevas se serializan
    // mediante BEGIN IMMEDIATE en ReportRepository para bloquear cargas concurrentes.
    $pdo->exec("CREATE TABLE report_run_weeks (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        run_id TEXT NOT NULL REFERENCES report_runs(id) ON DELETE CASCADE,
        iso_year TEXT NOT NULL,
        week TEXT NOT NULL,
        UNIQUE(run_id, iso_year, week),
        CHECK (length(iso_year) = 4 AND iso_year GLOB '[0-9][0-9][0-9][0-9]'),
        CHECK (length(week) = 2 AND week GLOB '[0-9][0-9]' AND CAST(week AS INTEGER) BETWEEN 1 AND 53)
    )");
    $pdo->exec('CREATE INDEX idx_report_run_weeks_lookup ON report_run_weeks(iso_year, week, run_id)');
    $pdo->exec('CREATE INDEX idx_bulk_mail_batches_run_activity ON bulk_mail_batches(run_id, started_at, completed_at, summary_status)');

    $runs = $pdo->query('SELECT id, iso_year, week, start_date, end_date FROM report_runs ORDER BY created_at, id')->fetchAll(PDO::FETCH_ASSOC);
    $insert = $pdo->prepare('INSERT OR IGNORE INTO report_run_weeks (run_id, iso_year, week) VALUES (:run_id, :iso_year, :week)');
    foreach ($runs as $run) {
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($run['start_date'] ?? ''));
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($run['end_date'] ?? ''));
        $keys = [];
        if ($start !== false && $end !== false && $end >= $start && $start->diff($end)->days <= 370) {
            for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
                $key = $date->format('o-W');
                $keys[$key] = [$date->format('o'), $date->format('W')];
            }
        }
        // Respaldo para registros antiguos cuyo intervalo no se puede interpretar.
        if ($keys === []) {
            $year = (string) ($run['iso_year'] ?? '');
            foreach (preg_split('/\s*,\s*/', trim((string) ($run['week'] ?? ''))) ?: [] as $week) {
                if (preg_match('/^\d{4}$/', $year) === 1 && preg_match('/^\d{1,2}$/', $week) === 1) {
                    $number = (int) $week;
                    if ($number >= 1 && $number <= 53) {
                        $keys[$year . '-' . sprintf('%02d', $number)] = [$year, sprintf('%02d', $number)];
                    }
                }
            }
        }
        foreach ($keys as [$year, $week]) {
            $insert->execute(['run_id' => (string) $run['id'], 'iso_year' => $year, 'week' => $week]);
        }
    }
};
