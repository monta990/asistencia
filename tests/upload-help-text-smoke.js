'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(root, 'views/pages/upload.php'), 'utf8');

for (const phrase of [
  'formato XLSX',
  'PDF por departamento',
  'ZIP con todos',
  'descargar los PDF por departamento',
  'enviarlos a los responsables de departamento',
]) {
  assert.ok(view.includes(phrase), 'upload guidance must explain the XLSX input and PDF distribution: ' + phrase);
}
assert.ok(view.includes('accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"'), 'XLSX must remain the accepted source format');
console.log('upload-help-text-smoke: OK');
