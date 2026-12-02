'use strict';

const release = require('./helpers/release');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const read = (name) => fs.readFileSync(path.join(root, name), 'utf8');
const assert = (condition, message) => { if (!condition) throw new Error(message); };

const version = read('src/Core/Version.php');
const migration = read('database/migrations/009_report_run_weeks.php');
const repository = read('src/Repositories/ReportRepository.php');
const splitter = read('src/Services/DepartmentSplitter.php');
const controller = read('index.php');
const history = read('views/pages/history.php');
const upload = read('views/pages/upload.php');
const js = read('assets/app.js');
const deletion = read('src/Services/RunArtifactDeletion.php');
const layout = read('views/layout.php');

release.assertReleaseMetadata();
assert(migration.includes('CREATE TABLE report_run_weeks') && migration.includes('REFERENCES report_runs(id) ON DELETE CASCADE'), 'week registry must cascade when the report run is deleted');
assert(migration.includes('CREATE INDEX idx_report_run_weeks_lookup') && migration.includes('idx_bulk_mail_batches_run_activity') && migration.includes('INSERT OR IGNORE INTO report_run_weeks'), 'migration must index and backfill every previous run week');
assert(splitter.includes("$label === 'departamento'") && splitter.includes("format('o-W')") && splitter.includes("'week_keys' => array_values($weekKeys)") && splitter.includes('supera el máximo permitido de 370 días'), 'XLSX preflight and split must extract normalized ISO year/week keys with bounded date ranges');
assert(controller.includes("=== 'validate_report'") && controller.includes("'has_duplicate_weeks' => $duplicateWeeks !== []"), 'preflight must check duplicate weeks after employee assignment validation');
const processBlock = controller.slice(controller.indexOf("case 'process_report':"));
assert(processBlock.indexOf('validateEmployeeDepartments($temporary)') < processBlock.indexOf('assertWeeksAvailable('), 'employee validation must precede duplicate-week validation');
assert(processBlock.indexOf('assertWeeksAvailable(') < processBlock.indexOf('move_uploaded_file('), 'duplicate weeks must be rejected before moving or processing the XLSX');
assert(repository.includes('BEGIN IMMEDIATE') && repository.includes('findExistingWeeks($weekKeys)'), 'new runs must recheck duplicate weeks in a serialized write transaction');
assert(repository.includes('INSERT INTO report_run_weeks') && repository.includes('DELETE FROM report_run_weeks WHERE run_id'), 'run creation and regeneration must maintain week claims');
assert(repository.includes('function deleteRun') && repository.includes('DELETE FROM report_runs WHERE id = :id') && repository.includes("started_at >= :active_after AND (completed_at IS NULL OR summary_status = 'processing'"), 'permanent deletion must be atomic and must reject active bulk email runs and summary delivery');
assert(controller.includes("'delete_run'") && controller.includes('case \'delete_run\'') && controller.includes('Auth::isAdmin()'), 'delete route must be restricted to administrators');
assert(controller.includes('RunArtifactDeletion::stage') && controller.includes('RunArtifactDeletion::restore') && controller.includes('RunArtifactDeletion::purge'), 'filesystem artifacts must be staged, restored on DB failure, and purged after commit');
assert(controller.includes("DIRECTORY_SEPARATOR . 'uploads'") && controller.includes("$runId . '.xlsx'"), 'deletion must include the legacy private upload root as well as current storage');
assert(controller.includes("'run-locks'") && controller.includes('LOCK_EX | LOCK_NB') && controller.includes('$withRunLock') && controller.includes('resend_department_file'), 'run deletion, regeneration and individual sends must share an external lock');
assert(deletion.includes('is_link($original)') && deletion.includes('dirname($resolved) !== $root'), 'artifact deletion must reject symlinks and paths outside storage roots');
assert(history.includes('Auth::isAdmin()') && history.includes('name="action" value="delete_run"') && history.includes('name="_token"') && history.includes('Eliminar permanentemente'), 'history list must expose a confirmed CSRF-protected delete action only to admins');
assert(upload.includes('duplicate-week-modal') && upload.includes('data-duplicate-week-rows'), 'upload page must show a duplicate-week blocking modal');
assert(js.includes('result.has_duplicate_weeks') && js.includes('openDuplicateWeekModal(result.duplicate_weeks || [])'), 'client preflight must block duplicate weeks before final POST');
assert(layout.includes(release.assetCacheKey('app.js')) && layout.includes(release.assetCacheKey('app.css')), 'assets must use the release cache key');
assert(controller.includes('$reports->all(200)'), 'history list must expose older run records for administrative deletion');
assert(read('login.php').includes(release.assetCacheKey('theme.js')) && read('install.php').includes(release.assetCacheKey('app.css')), 'login and installer assets must use the release cache key');

console.log('OK: permanent admin run deletion, file/audit cleanup, ISO-week migration/backfill, preflight and atomic duplicate prevention.');
