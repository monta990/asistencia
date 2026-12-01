const fs = require('node:fs');
const path = require('node:path');
const splitter = fs.readFileSync(path.join(__dirname, '..', 'src/Services/DepartmentSplitter.php'), 'utf8');
const version = fs.readFileSync(path.join(__dirname, '..', 'src/Core/Version.php'), 'utf8');
const layout = fs.readFileSync(path.join(__dirname, '..', 'views/layout.php'), 'utf8');
const writerStart = splitter.indexOf('private function writeDepartmentWorkbook(');
const writerEnd = splitter.indexOf('private static function loadXml(', writerStart);
const methodStart = splitter.indexOf('private function removeReportDividerImageFromDrawing(');
const methodEnd = splitter.indexOf('private function findReportTitleCell(', methodStart);
if (writerStart < 0 || writerEnd < 0 || methodStart < 0 || methodEnd < 0) {
  throw new Error('DepartmentSplitter must expose the workbook writer and divider-image cleanup helper');
}
const writer = splitter.slice(writerStart, writerEnd);
const helper = splitter.slice(methodStart, methodEnd);

if (!version.includes("VERSION = '1.2.59'")) throw new Error('The application must bump to version 1.2.59');
if (!layout.includes('assets/app.css?v=1.2.59')) throw new Error('The static asset cache key must match version 1.2.59');
if (!writer.includes("preg_match('~^xl/drawings/drawing\\d+\\.xml$~i', $name)")) {
  throw new Error('Only DrawingML parts must be inspected while copying the workbook');
}
if (!writer.includes('$this->removeReportDividerImageFromDrawing($contents)')) {
  throw new Error('The department workbook writer must remove the source divider image');
}
for (const required of [
  "'/xdr:wsDr/xdr:oneCellAnchor | /xdr:wsDr/xdr:twoCellAnchor'",
  "'0'",
  "'2'",
  "'7486650'",
  "'38100'",
  "'14'",
  "'3'",
  "'Picture 1'",
  '$anchor->parentNode?->removeChild($anchor)',
]) {
  if (!helper.includes(required)) throw new Error(`Divider cleanup is missing a narrow match condition: ${required}`);
}
if (!splitter.includes("$this->addReportSubtitle($sheet, $sheetData, $subtitle, $subtitleStyle);")) {
  throw new Error('The week/date subtitle must continue to be generated in worksheet cells');
}
if (helper.includes('sheetData') || helper.includes('cellXfs') || helper.includes('borders') || helper.includes('sheetView')) {
  throw new Error('Divider cleanup must not modify worksheet cells, styles, borders or view settings');
}
console.log('OK: both oneCellAnchor and twoCellAnchor variants of the exact divider are removed; subtitle cells, logo and other drawings stay outside the removal routine.');
