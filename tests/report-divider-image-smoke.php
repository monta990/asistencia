<?php
declare(strict_types=1);

use ZkTimeNet\Services\DepartmentSplitter;

if (!class_exists(DOMDocument::class) || !class_exists(DOMXPath::class)) {
    fwrite(STDOUT, "SKIP: report-divider-image-smoke requiere la extensión DOM.\n");
    exit(0);
}

require_once dirname(__DIR__) . '/src/Services/DepartmentSplitter.php';

$reflection = new ReflectionClass(DepartmentSplitter::class);
$splitter = $reflection->newInstanceWithoutConstructor();
$cleanup = $reflection->getMethod('removeReportDividerImageFromDrawing');

$source = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing"
          xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"
          xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <!-- Variante del TimeCardReport original: oneCellAnchor con extensión fija. -->
  <xdr:oneCellAnchor>
    <xdr:from><xdr:col>0</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>2</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>
    <xdr:ext cx="7486650" cy="38100"/>
    <xdr:pic><xdr:nvPicPr><xdr:cNvPr id="1" name="Picture 1"/></xdr:nvPicPr><xdr:blipFill><a:blip r:embed="rId1"/></xdr:blipFill></xdr:pic>
    <xdr:clientData/>
  </xdr:oneCellAnchor>
  <!-- Variante comprobada en Semana45_MAZATLAN.xlsx: twoCellAnchor A3:O4. -->
  <xdr:twoCellAnchor editAs="oneCell">
    <xdr:from><xdr:col>0</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>2</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>
    <xdr:to><xdr:col>14</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>3</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>
    <xdr:pic><xdr:nvPicPr><xdr:cNvPr id="2" name="Picture 1"/></xdr:nvPicPr><xdr:blipFill><a:blip r:embed="rId2"/></xdr:blipFill></xdr:pic>
    <xdr:clientData/>
  </xdr:twoCellAnchor>
  <!-- Texto de semana y fechas en un objeto gráfico: debe conservarse. -->
  <xdr:oneCellAnchor>
    <xdr:from><xdr:col>0</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>2</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>
    <xdr:ext cx="7000000" cy="190000"/>
    <xdr:sp><xdr:nvSpPr><xdr:cNvPr id="3" name="Week text"/></xdr:nvSpPr>
      <xdr:txBody><a:bodyPr/><a:lstStyle/><a:p><a:r><a:t>Semana 45 · 02/11/2026 al 08/11/2026</a:t></a:r></a:p></xdr:txBody>
    </xdr:sp><xdr:clientData/>
  </xdr:oneCellAnchor>
  <!-- Logotipo y otras imágenes deben permanecer. -->
  <xdr:oneCellAnchor>
    <xdr:from><xdr:col>0</xdr:col><xdr:colOff>38100</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>38100</xdr:rowOff></xdr:from>
    <xdr:ext cx="1000000" cy="300000"/>
    <xdr:pic><xdr:nvPicPr><xdr:cNvPr id="4" name="Logotipo de la empresa"/></xdr:nvPicPr><xdr:blipFill><a:blip r:embed="rId3"/></xdr:blipFill></xdr:pic>
    <xdr:clientData/>
  </xdr:oneCellAnchor>
  <xdr:oneCellAnchor>
    <xdr:from><xdr:col>1</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>4</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>
    <xdr:ext cx="600000" cy="600000"/>
    <xdr:pic><xdr:nvPicPr><xdr:cNvPr id="5" name="Otra imagen"/></xdr:nvPicPr><xdr:blipFill><a:blip r:embed="rId4"/></xdr:blipFill></xdr:pic>
    <xdr:clientData/>
  </xdr:oneCellAnchor>
</xdr:wsDr>
XML;

$output = $cleanup->invoke($splitter, $source);
if (!is_string($output)) {
    throw new RuntimeException('La rutina no devolvió el XML del dibujo.');
}
$document = new DOMDocument('1.0', 'UTF-8');
if (!$document->loadXML($output, LIBXML_NONET)) {
    throw new RuntimeException('El dibujo de salida no contiene XML válido.');
}
$xpath = new DOMXPath($document);
$xpath->registerNamespace('xdr', 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing');
$xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');

if ($xpath->query('//xdr:cNvPr[@name="Picture 1"]')->length !== 0) {
    throw new RuntimeException('La imagen horizontal sigue presente en una de las variantes de anclaje.');
}
if ($xpath->query('//xdr:sp//a:t[text()="Semana 45 · 02/11/2026 al 08/11/2026"]')->length !== 1) {
    throw new RuntimeException('Se eliminó o alteró el objeto de texto de semana/fechas.');
}
if ($xpath->query('//xdr:cNvPr[@name="Logotipo de la empresa"]')->length !== 1
    || $xpath->query('//xdr:cNvPr[@name="Otra imagen"]')->length !== 1) {
    throw new RuntimeException('La rutina eliminó una imagen distinta de la franja.');
}
if ($xpath->query('/xdr:wsDr/xdr:oneCellAnchor')->length !== 3
    || $xpath->query('/xdr:wsDr/xdr:twoCellAnchor')->length !== 0) {
    throw new RuntimeException('La rutina modificó anclajes distintos de las dos franjas objetivo.');
}
if ($cleanup->invoke($splitter, $output) !== $output) {
    throw new RuntimeException('Un dibujo sin la imagen objetivo debe conservarse exactamente igual.');
}

fwrite(STDOUT, "OK: se eliminan las dos variantes conocidas de Picture 1; texto de semana/fechas, logotipo y otras imágenes permanecen.\n");
