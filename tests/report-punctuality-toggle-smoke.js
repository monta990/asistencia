'use strict';

const release = require('./helpers/release');

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');

const version = read('src/Core/Version.php');
const index = read('index.php');
const splitter = read('src/Services/DepartmentSplitter.php');
const view = read('views/pages/report_settings.php');
const layout = read('views/layout.php');

release.assertReleaseMetadata();
assert.ok(index.includes("array_replace(['calculate_late_early' => true]"), 'legacy installs retain the documented enabled-by-default behavior');
assert.ok(index.includes("$reportSettings['calculate_late_early'] = ($reportSettings['calculate_late_early'] ?? true) === true;"), 'stored option must be normalized as a strict JSON boolean');
assert.ok(index.includes("'calculate_late_early' => ($reportSettings['calculate_late_early'] ?? false) === true,"), 'both report flows must pass the explicit boolean state');
assert.equal((index.match(/calculate_late_early' => \(\$reportSettings\['calculate_late_early'\] \?\? false\) === true/g) || []).length, 2, 'new reports and regenerations must use the same explicit state');
assert.ok(index.includes("'calculate_late_early' => isset($_POST['calculate_late_early']) && (string) $_POST['calculate_late_early'] === '1'"), 'unchecked setting must be persisted as boolean false');
assert.ok(view.includes("$calculateLateEarlyEnabled = ($reportSettings['calculate_late_early'] ?? true) === true;"), 'UI must display the persisted state strictly');
assert.ok(view.includes('name="calculate_late_early"'), 'configuration checkbox missing');
assert.ok(view.includes('Se conserva exactamente lo que ya venga en el XLSX original'), 'disabled behavior must explain source-value preservation');
assert.ok(splitter.includes("'calculate_late_early' => ($presentation['calculate_late_early'] ?? false) === true"), 'splitter must fail safe when caller omits the setting');
assert.ok(splitter.includes("'calculate_late_early' => $presentation['calculate_late_early']"), 'split() must forward the normalized option to every department presentation');
assert.ok(splitter.includes("$calculateLateEarly = ($presentation['calculate_late_early'] ?? false) === true;"), 'builder must use strict boolean false by default');
assert.ok(splitter.includes('if ($calculateLateEarly) {') && splitter.includes('if ($calculateLateEarly && isset($attendanceRows[$oldRow]))'), 'calculation and output writes must both be guarded');
assert.ok(splitter.includes('no se ejecuta el calculador ni se reescriben valores/estilos'), 'disabled mode must preserve source cells and styles');
assert.ok(layout.includes(release.assetCacheKey('app.css')), 'layout cache-busting must match the release');
console.log('report-punctuality-toggle-smoke: OK');
