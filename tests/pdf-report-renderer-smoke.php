<?php
declare(strict_types=1);
require dirname(__DIR__) . '/vendor/autoload.php';
use ZkTimeNet\Services\PdfReportGenerator;
function pdfRendererAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$generator = new PdfReportGenerator();
$method = new ReflectionMethod($generator, 'renderPdf');
$method->setAccessible(true);
$rows = [
 ['number'=>1,'cells'=>['A'=>'Reporte de asistencia']],
 ['number'=>3,'cells'=>['A'=>'Semana 49']],
 ['number'=>5,'cells'=>['A'=>'Departamento','D'=>'OPERACIONES']],
 ['number'=>6,'cells'=>['A'=>'Desde','D'=>'01/12/2026','G'=>'Hasta','J'=>'07/12/2026']],
 ['number'=>7,'cells'=>['A'=>'Nombre','D'=>'JESÚS HUMBERTO NUÑEZ GARCÍA','G'=>'Número de Tarjeta','J'=>'1024']],
 ['number'=>8,'cells'=>['A'=>'ID','C'=>'Fecha','D'=>'Turno','E'=>'Entrada','F'=>'Salida','J'=>'Trabajado','L'=>'Tarde / Temprano']],
];
for ($day=1; $day<=7; $day++) {
 $rows[]=['number'=>8+$day,'cells'=>['A'=>'1024','C'=>sprintf('%02d/12/2026',$day),'D'=>'Matutino','E'=>'08:00','F'=>'17:00','J'=>'09:00','L'=>'00:00']];
}
$rows[]=['number'=>16,'cells'=>['A'=>'Horas totales','E'=>'63.00','G'=>'Tiempo total','J'=>'63:00']];
$rows[]=['number'=>18,'cells'=>['A'=>'Instrucciones:','D'=>'Tiempo tarde en rojo','I'=>'Tiempo antes en verde']];
$rows[]=['number'=>19,'cells'=>['A'=>'Realizado por:','D'=>'Admin','I'=>'Generado:','L'=>'01/12/2026']];
$pdf=$method->invoke($generator,$rows,['department_name'=>'OPERACIONES','created_by'=>'Admin','pdf_security'=>['allow_printing'=>true,'allow_copying'=>true,'allow_accessibility'=>true]]);
pdfRendererAssert(str_starts_with($pdf,"%PDF-1.7\n"),'renderer must return a PDF document');
pdfRendererAssert(str_contains($pdf,'/Filter /Standard /V 5 /Length 256 /R 5'),'renderer must use AES-256');
pdfRendererAssert(str_contains($pdf,'/P -1321'),'default permissions must allow print/copy/accessibility while restricting edits');
pdfRendererAssert(str_contains($pdf,'/Info ') && str_contains($pdf,'/Encrypt '),'document must contain metadata and encryption');
pdfRendererAssert(!str_contains($pdf,'JESÚS HUMBERTO'),'page content must be encrypted');
echo "pdf-report-renderer-smoke: OK\n";
