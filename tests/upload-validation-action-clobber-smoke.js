'use strict';

const release = require('./helpers/release');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname, '..');
const read = (name) => fs.readFileSync(path.join(root, name), 'utf8');

const js = read('assets/app.js');
const upload = read('views/pages/upload.php');
const layout = read('views/layout.php');

release.assertReleaseMetadata();
assert.match(upload, /<input[^>]+name="action"[^>]+value="process_report"/, 'upload form must retain its hidden action field');
assert.match(upload, /action="<\?= Html::escape\(\$uploadAction\) \?>\?page=upload"/, 'upload form must have an explicit front-controller URL');
assert.match(js, /const validationUrl = form\.getAttribute\('action'\) \|\| window\.location\.href;/, 'preflight must read the actual action attribute, not the clobbered DOM property');
assert.match(js, /fetch\(validationUrl,\s*\{/, 'preflight fetch must use the resolved string URL');
assert.doesNotMatch(js, /fetch\(form\.action\s*\|\|/, 'preflight must never use form.action while name="action" exists');
assert.ok(layout.includes(release.assetCacheKey('app.js')), 'layout must use the current JavaScript cache key');

// Model the browser collision shown in the user's DevTools capture:
// the named child control shadows the native form.action property.
const hiddenActionInput = { toString: () => '[object HTMLInputElement]' };
const simulatedForm = {
  action: hiddenActionInput,
  getAttribute(name) {
    return name === 'action' ? '/asistencia/index.php?page=upload' : null;
  },
};
assert.equal(String(simulatedForm.action), '[object HTMLInputElement]', 'fixture must reproduce the DOM-clobbered property');
const validationUrl = simulatedForm.getAttribute('action') || '/fallback';
assert.equal(validationUrl, '/asistencia/index.php?page=upload', 'getAttribute must return the server-rendered front-controller URL');
assert.equal(typeof validationUrl, 'string', 'fetch endpoint must be a string');

console.log('OK: XLSX preflight avoids the hidden-input action DOM collision and posts to the form action attribute.');
