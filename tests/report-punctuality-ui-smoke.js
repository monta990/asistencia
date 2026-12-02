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
assert.ok(index.includes("'report_settings'"), 'report settings page must be routable');
assert.ok(index.includes("'save_report_settings'"), 'save action must be administrator-protected');
assert.ok(index.includes("array_replace(['calculate_late_early' => true]"), 'existing installations must enable the feature by default');
assert.ok(index.includes("'calculate_late_early' => ($reportSettings['calculate_late_early'] ?? false) === true,"), 'both report flows must receive the setting as an explicit boolean');
assert.equal(index.split("'calculate_late_early' => ($reportSettings['calculate_late_early'] ?? false) === true,").length - 1, 2, 'new reports and regenerations must use the same strict boolean setting');
assert.ok(view.includes('name="calculate_late_early"'), 'configuration checkbox missing');
assert.ok(view.includes('name="action" value="save_report_settings"'), 'configuration form action missing');
assert.ok(layout.includes("$nav['report_settings']"), 'admin navigation entry missing');
assert.ok(layout.includes(release.assetCacheKey('app.css')), 'layout cache-busting must match the release');
assert.ok(splitter.includes('AttendancePunctualityCalculator::calculate'), 'splitter must call the punctuality calculator');
assert.ok(splitter.includes("'L' . $newRow"), 'computed values must be written to the output column L');
assert.ok(splitter.includes("'late' => $lateAttendanceStyle") && splitter.includes("'early' => $earlyAttendanceStyle"), 'late and early values must use distinct color styles');
assert.ok(splitter.includes("is_array($attendanceUpdate) ? (string) ($attendanceUpdate['text'] ?? '') : ''"), 'old values must be cleared for non-first check-ins');
assert.ok(splitter.includes("'calculate_late_early' => $presentation['calculate_late_early']"), 'split() must forward the normalized option to every department presentation');
console.log('report-punctuality-ui-smoke: OK');
