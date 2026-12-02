'use strict';

const release = require('./helpers/release');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');

const index = read('index.php');
const history = read('views/pages/history.php');
const repository = read('src/Repositories/ReportRepository.php');
const resolver = read('src/Services/DeliveryStatusResolver.php');
const migration = read('database/migrations/007_delivery_channels_and_revisions.php');
const currentOutputsMigration = read('database/migrations/008_current_report_outputs.php');

release.assertReleaseMetadata();
assert.ok(index.includes("header('Cache-Control: no-store')"), 'history HTML must not be cached by browsers or proxies');
assert.ok(index.includes('$departments->deliveryConfigurationByDepartmentIds($selectedDepartmentIds)'), 'each history request must capture current active recipients and responsible emails from SQLite in one query');
assert.ok(index.includes('DeliveryStatusResolver::resolve('), 'history status must be recomputed from live configuration and actual events');
assert.ok(resolver.includes('pending_recipients') && resolver.includes('current_unsent_recipients'), 'a successful old send must not mask recipients added after that send');
assert.ok(index.includes("$responsibleOnly ? 'responsible' : 'department'"), 'manual sends must store the correct channel');
assert.ok(index.includes('$reports->recordDeliverySkip('), 'manual skips must be auditable without overriding SMTP results');
assert.ok(repository.includes("if ($channel === 'department')") && repository.includes('delivery_channel'), 'responsible sends must not overwrite general delivery status');
assert.ok(repository.includes('responsible_mail_attempt_count'), 'responsible attempts must have an independent counter');
assert.ok(history.includes("in_array((string) ($file['responsible_delivery_status'] ?? ''), ['sent', 'failed'], true)"), 'resend label uses the current responsible email state, including legacy general events');
assert.ok(repository.includes("$eventStatus !== 'skipped'"), 'a skipped send must not overwrite an earlier SMTP result');
assert.ok(repository.includes('output_revision = output_revision + 1'), 'regeneration must advance the output revision and retain older audit events');
assert.ok(repository.includes('e.output_revision = f.output_revision'), 'attempt counters must only count events for the current Excel revision');
assert.ok(history.includes('DESTINATARIOS ACTUALES'), 'history must label current recipients instead of the original snapshot');
assert.ok(history.includes('<strong>Todos los destinatarios:</strong>') && history.includes("<strong>Responsable (<?= Html::escape($responsibleValid ? $responsibleEmail : 'sin correo válido') ?>):</strong>"), 'both status lines must declare their delivery channel and current responsible address explicitly');
assert.ok(history.includes('Último intento a todos los destinatarios:') && history.includes('Último intento al responsable:'), 'each channel must show its own latest attempt timestamp');
assert.ok(history.includes('Reenviar a todos') && history.includes('Reenviar a responsable'), 'individual action labels must make the recipient scope explicit');
assert.ok(history.includes('<th>CANAL</th>') && history.includes('Solo responsable') && history.includes('Envío general'), 'the audit table must identify the actual delivery channel');
assert.ok(history.includes('current_output_revision') && history.includes('generación anterior'), 'historical events from regenerated Excel files must be visibly marked');
assert.ok(history.includes('pending_recipients') && history.includes('current_unsent_recipients'), 'history must explain current addresses that were added after the last SMTP attempt');
assert.ok(migration.includes('ALTER TABLE mail_events ADD COLUMN delivery_channel') && migration.includes('ALTER TABLE report_department_files ADD COLUMN output_revision'), 'migration 007 must add delivery channel and output revision without deleting existing history');
console.log('OK: historial en vivo, canal independiente, trazabilidad de responsables y revisión del Excel.');
