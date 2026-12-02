'use strict';

const release = require('./helpers/release');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..');
const history = fs.readFileSync(path.join(root, 'views/pages/history.php'), 'utf8');
const index = fs.readFileSync(path.join(root, 'index.php'), 'utf8');
const repository = fs.readFileSync(path.join(root, 'src/Repositories/ReportRepository.php'), 'utf8');
const css = fs.readFileSync(path.join(root, 'assets/app.css'), 'utf8');
const layout = fs.readFileSync(path.join(root, 'views/layout.php'), 'utf8');
const version = fs.readFileSync(path.join(root, 'src/Core/Version.php'), 'utf8');

release.assertReleaseMetadata();
assert(history.includes('class="history-total-count"'), 'history count must have a labelled wrapper');
assert(history.includes('Total de reportes'), 'count label must explain what the number represents');
assert(history.includes('aria-label="Total de reportes: <?= (int) ($stats[\'runs\'] ?? 0) ?>"'), 'count must expose the global database total accessibly');
assert(history.includes('<span class="count-bubble"><?= (int) ($stats[\'runs\'] ?? 0) ?></span>'), 'the badge must use the unbounded global report count');
assert(css.includes('.history-total-count{') && css.includes('.history-total-count .count-bubble{'), 'label and count must be aligned as one summary');
assert(layout.includes(release.assetCacheKey('app.css')), 'stylesheet cache key must match release');
assert(index.includes('$recentRuns = $schemaCurrent >= Version::SCHEMA_TARGET ? $reports->all(200) : [];'), 'rendered recent rows remain capped separately');
assert(repository.includes("'runs' => (int) $this->pdo->query('SELECT COUNT(*) FROM report_runs')->fetchColumn()"), 'global total must count every report run in SQLite');
assert.equal((history.match(/class="count-bubble"/g) || []).length, 1, 'history list must keep one count bubble inside its labelled summary');
console.log('OK: history total count is labelled, accessible, responsive, and cache-versioned.');
