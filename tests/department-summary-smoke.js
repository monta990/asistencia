'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(root, 'views/pages/departments.php'), 'utf8');
const version = fs.readFileSync(path.join(root, 'src/Core/Version.php'), 'utf8');
const css = fs.readFileSync(path.join(root, 'assets/app.css'), 'utf8');

for (const label of ['sin responsables', 'con responsables', 'habilitados', 'deshabilitados', 'Total de departamentos:']) {
  assert.ok(view.includes(label), `catalog summary must show ${label}`);
}
assert.ok(view.includes('$departmentsWithoutResponsible++'), 'departments without a responsible must be counted');
assert.ok(view.includes('$departmentsWithResponsible = $departmentTotal - $departmentsWithoutResponsible'), 'departments with a responsible must complement the missing count');
assert.ok(view.includes('$departmentsEnabled++'), 'enabled departments must be counted');
assert.ok(view.includes('$departmentsDisabled = $departmentTotal - $departmentsEnabled'), 'disabled departments must complement the enabled count');
assert.ok(view.includes('department-summary') && view.includes('aria-label="Resumen de departamentos"'), 'summary must have a dedicated responsive container and accessible label');
assert.ok(!view.includes('class="count-bubble"'), 'catalog total must not be duplicated in a separate count bubble');
assert.match(css, /\.department-summary-item\{[^}]*font-size:14px/, 'summary labels must be readable at 14px');
assert.match(css, /\.department-summary-item strong,\.department-summary-total strong\{[^}]*font-size:16px/, 'summary counts must match the catalog heading scale');
assert.match(css, /\.department-summary-total\{[^}]*font-size:14px/, 'total label must use the same readable label size at 14px');
assert.ok(version.includes("VERSION = '1.2.59'"), 'application version must be bumped');
console.log('OK: resumen legible, cifras jerarquizadas y total sin duplicación.');
