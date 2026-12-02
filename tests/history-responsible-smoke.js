'use strict';

const release = require('./helpers/release');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');

const history = read('views/pages/history.php');
const index = read('index.php');
const version = read('src/Core/Version.php');

const responsibleButton = history.indexOf('Enviar a responsable');
const reportDownloadButton = history.indexOf('Html::icon($reportIcon)');
assert.ok(responsibleButton >= 0 && reportDownloadButton > responsibleButton, 'responsible send action must appear before the report download action');
assert.match(history, /Auth::isAdmin\(\) && \$responsibleValid && \$departmentEnabled && !\$needsConfiguration/, 'button must only render for an administrator with a valid configured responsible on an enabled department');
assert.ok(history.includes('name="action" value="resend_department_responsible"'), 'responsible-only action must post its dedicated action name');
assert.ok(history.includes('data-confirm-title="Enviar a responsable"'), 'responsible-only action must explain the recipient scope before sending');

assert.ok(index.includes("'resend_department_responsible'"), 'responsible-only action must be included in administrator-only action guard');
assert.ok(index.includes("case 'resend_department_responsible':"), 'server must handle responsible-only action');
assert.match(index, /case 'resend_department_responsible':[\s\S]{0,260}Auth::isAdmin\(\)/, 'server handler must independently require administrator role');
assert.ok(index.includes("bool $responsibleOnly = false"), 'delivery function must support responsible-only mode');
const deliverySelection = index.slice(index.indexOf('$recipients = $responsibleOnly'), index.indexOf('if ($recipients === [])'));
assert.ok(deliverySelection.includes('? ($responsibleEmail !== \'\' ? [$responsibleEmail] : [])'), 'responsible-only mode must not include the remaining configured recipients');
assert.ok(index.includes("$selectedFile['responsible_email'] = $departmentId > 0 ? $departments->responsibleEmail($departmentId) : ''") || index.includes("'responsible_email'"), 'history view must receive responsible email separately from the whole recipient list');
assert.ok(/\$reports->updateDelivery\(\s*\$fileId,/.test(index) && index.includes("$responsibleOnly ? 'responsible' : 'department'"), 'delivery must record the appropriate channel without mixing status counters');
release.assertReleaseMetadata();
console.log('OK: botón de responsable antes de Excel, alcance de destinatario único, autorización administrativa y auditoría.');
