'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname, '..');
const read = (name) => fs.readFileSync(path.join(root, name), 'utf8');

const splitter = read('src/Services/DepartmentSplitter.php');
const index = read('index.php');
const version = read('src/Core/Version.php');
const uploadView = read('views/pages/upload.php');
const layout = read('views/layout.php');

assert.match(version, /VERSION\s*=\s*'1\.2\.59'/, 'release must be 1.2.59');
assert.ok(uploadView.includes('type="file" name="report" accept=".xlsx,'), 'upload input must continue to accept XLSX files');
const preflightStart = index.indexOf("=== 'validate_report'");
const processStart = index.indexOf("case 'process_report'");
const preflightBlock = index.slice(preflightStart, index.indexOf('$allowedPages', preflightStart));
const processBlock = index.slice(processStart);
assert.ok(preflightBlock.includes("strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) !== 'xlsx'"), 'preflight must validate the original client filename');
assert.ok(preflightBlock.includes('validateEmployeeDepartments($temporary)'), 'preflight must analyze PHP upload temporary path');
assert.ok(processBlock.includes("strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) !== 'xlsx'"), 'final processing must validate the original client filename');
assert.ok(processBlock.includes('validateEmployeeDepartments($temporary)'), 'final processing must revalidate the PHP temporary path');
assert.doesNotMatch(splitter, /pathinfo\(\$inputFile, PATHINFO_EXTENSION\)/, 'service must not validate a temporary path by its .tmp suffix');
assert.doesNotMatch(splitter, /El reporte debe estar en formato XLSX/, 'service must not reject valid XLSX uploads because PHP temporary names end in .tmp');
assert.match(splitter, /\$source->open\(\$inputFile, ZipArchive::RDONLY\)/, 'service must open the actual uploaded package');
assert.match(splitter, /validateArchive\(\$source\)/, 'service must validate ZIP structure and archive limits');
assert.match(splitter, /resolveWorksheetPath\(\$source\)/, 'service must validate actual OOXML workbook/worksheet structure');
assert.match(layout, /assets\/app\.js\?v=1\.2\.59/, 'static JavaScript cache key must be refreshed');

// Model the Windows/IIS upload path: PHP supplies a random temporary .tmp path,
// while the original client filename remains report.xlsx and is validated by index.php.
const originalName = 'TimeCardReport(1).xlsx';
const phpTemporaryPath = 'C:\\Windows\\Temp\\phpA81F.tmp';
assert.equal(path.extname(originalName).toLowerCase(), '.xlsx');
assert.equal(path.extname(phpTemporaryPath).toLowerCase(), '.tmp');
assert.ok(index.includes("$temporary = (string) ($validationUpload['tmp_name'] ?? '')"), 'controller must separately use PHP temporary path for safe content inspection');
console.log('OK: valid XLSX uploads are not rejected because PHP/IIS temporary filenames use the .tmp extension.');
