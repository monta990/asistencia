'use strict';
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const version = read('src/Core/Version.php');
const index = read('index.php');
const service = read('src/Services/DatabaseOptimizer.php');
const view = read('views/pages/updates.php');
const css = read('assets/app.css');
const html = read('src/Core/Html.php');

if (!version.includes("VERSION = '1.2.59'") || !version.includes('SCHEMA_TARGET = 9')) {
  throw new Error('Database optimization release must be 1.2.59 without a schema change');
}
const handlerStart = index.indexOf("($_POST['action'] ?? '') === 'optimize_database'");
const handlerEnd = index.indexOf("if ($action === 'signature_preview')", handlerStart);
if (handlerStart < 0 || handlerEnd < 0) throw new Error('Dedicated database optimization handler is missing');
const handler = index.slice(handlerStart, handlerEnd);
for (const required of [
  'Auth::isAdmin()', 'Csrf::verify', 'MaintenanceGate::switchToExclusive(60)',
  "'schema.lock'", 'LOCK_EX | LOCK_NB', 'ConfigurationBackup::createArchive($pdo, \'pre-optimization\')',
  'DatabaseOptimizer::optimize($pdo, $databasePath)', 'MaintenanceGate::release()',
]) {
  if (!handler.includes(required)) throw new Error(`Missing safety guard in optimization handler: ${required}`);
}
if (handler.indexOf('ConfigurationBackup::createArchive') > handler.indexOf('DatabaseOptimizer::optimize')) {
  throw new Error('Full backup must be created before VACUUM');
}
for (const required of [
  'PRAGMA integrity_check', 'PRAGMA wal_checkpoint(TRUNCATE)', "$pdo->exec('VACUUM')",
  'PRAGMA integrity_check', 'tableCounts($pdo)', 'disk_free_space', 'requiredFreeSpace',
]) {
  if (!service.includes(required)) throw new Error(`Missing SQLite safeguard: ${required}`);
}
for (const required of [
  'name="action" value="optimize_database"', 'Crear respaldo y optimizar SQLite',
  'data-confirm-title="Optimizar y compactar SQLite"', 'Espacio recuperable estimado',
  '$optimizationCanRun', 'No elimina ejecuciones',
]) {
  if (!view.includes(required)) throw new Error(`Missing SQLite maintenance UI: ${required}`);
}
if (!html.includes("'database' =>")) throw new Error('Database maintenance icon is missing from Html::icon');
if (!css.includes('.database-optimization-panel') || !css.includes('.database-optimization-form .btn:disabled')) {
  throw new Error('Database maintenance responsive/disabled styles are missing');
}
console.log('OK database-optimizer-ui-smoke');
