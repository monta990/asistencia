'use strict';

const release = require('./helpers/release');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const controller = read('index.php');
const admin = read('views/pages/pdf_security_settings.php');
const updates = read('views/pages/updates.php');
const generator = read('src/Services/PdfReportGenerator.php');
const migration = read('database/migrations/010_pdf_security_settings.php');
const settings = read('src/Services/PdfSecuritySettings.php');
const css = read('assets/app.css');
release.assertReleaseMetadata();
assert.ok(updates.includes("require __DIR__ . '/pdf_security_settings.php'"));
assert.ok(admin.includes('Copiar texto e imágenes'));
for (const name of ['allow_printing','allow_high_resolution_printing','allow_copying','allow_modification','allow_annotations','allow_form_filling','allow_accessibility','allow_document_assembly']) {
  assert.ok(admin.includes("'" + name + "' =>"));
  assert.ok(generator.includes("'" + name + "'"));
}
assert.ok(settings.includes("'allow_copying' => true") && settings.includes("'allow_accessibility' => true"));
assert.ok(settings.includes('SecretVault::encrypt($newPassword)') && settings.includes('SecretVault::decrypt($encryptedPassword)'));
assert.ok(controller.includes("'save_pdf_security_settings'"));
assert.ok(controller.includes('PdfSecuritySettings::resolveForGeneration($settings->get(PdfSecuritySettings::SETTING_KEY'));
assert.ok(migration.includes("'pdf_security'") && migration.includes("'allow_copying' => true"));
assert.ok(css.includes('.pdf-security-layout{display:grid') && css.includes('@media(max-width:760px)'));
assert.ok(css.includes(':root[data-theme="dark"] .pdf-security-option strong{color:#F3F7FC}'));
console.log('pdf-security-ui-smoke: OK');
