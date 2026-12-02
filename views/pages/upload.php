<?php
use ZkTimeNet\Core\Config;
use ZkTimeNet\Core\Csrf;
use ZkTimeNet\Core\Html;
$maxMb = (int) Config::get('max_upload_bytes', 26214400) / 1024 / 1024;
// Post directly to the PHP front controller. When the app is opened through
// its IIS default-document URL (for example /zktime/), an implicit form
// action can resolve to the directory URL and return HTTP 404 on POST.
$uploadAction = (string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php');
if ($uploadAction === '' || str_contains($uploadAction, "\0")) {
    $uploadAction = 'index.php';
}
?>
<div class="page-heading-row"><div><div class="eyebrow">NUEVA EJECUCIÓN</div><h2>Procesar reporte de asistencia</h2><p class="muted">Selecciona el Excel de asistencia. El sistema generará un PDF por departamento y un ZIP con todos los PDF. Antes de procesarlo, comprobará que cada empleado tenga un departamento asignado.</p></div><div class="upload-heading-actions"><a href="index.php?page=history" class="btn btn-outline"><?= Html::icon('history') ?> Ver historial</a></div></div>
<?php
$activeDepartments = array_values(array_filter($departmentRows, static fn (array $department): bool => (int) ($department['enabled'] ?? 0) === 1 && (int) ($department['needs_configuration'] ?? 0) === 0));
$missingResponsibleCount = count(array_filter($activeDepartments, static fn (array $department): bool => trim((string) ($department['responsible_email'] ?? '')) === ''));
$missingDeliveryCount = count(array_filter($activeDepartments, static fn (array $department): bool => (int) ($department['recipient_count'] ?? 0) === 0));
$pendingConfigurationCount = count(array_filter($departmentRows, static fn (array $department): bool => (int) ($department['needs_configuration'] ?? 0) === 1));
$disabledDepartmentCount = count(array_filter($departmentRows, static fn (array $department): bool => (int) ($department['enabled'] ?? 0) === 0 && (int) ($department['needs_configuration'] ?? 0) === 0));
?>
<?php if ($missingResponsibleCount > 0 || $missingDeliveryCount > 0 || $pendingConfigurationCount > 0 || $disabledDepartmentCount > 0): ?>
  <div class="alert alert-warning department-readiness-alert" role="status">
    <strong>Revisión de departamentos.</strong>
    <?php if ($pendingConfigurationCount > 0): ?>Hay <?= $pendingConfigurationCount ?> departamento(s) nuevo(s) detectado(s) pendiente(s) de configuración. Sus PDF se generarán y quedarán en el ZIP, pero no se enviarán hasta que los revises y habilites.<?php endif; ?>
    <?php if ($missingResponsibleCount > 0): ?> <?= $pendingConfigurationCount > 0 ? 'Además, ' : 'Prioridad: ' ?>asigna correo al responsable de <?= $missingResponsibleCount ?> departamento(s) habilitado(s). El responsable siempre recibirá el PDF de su área.<?php endif; ?>
    <?php if ($missingDeliveryCount > 0): ?> <?= $missingDeliveryCount ?> departamento(s) habilitado(s) no tienen correo efectivo configurado y no recibirán su PDF.<?php endif; ?>
    <?php if ($disabledDepartmentCount > 0): ?> <?= $disabledDepartmentCount ?> departamento(s) están deshabilitados para correo; su información seguirá procesándose y sus PDF se conservarán, pero no se enviarán.<?php endif; ?>
    <a href="index.php?page=departments"><?= Html::icon('configure') ?> Revisar departamentos</a>.
  </div>
<?php endif; ?>
<div class="content-grid upload-grid">
  <section class="panel upload-panel">
    <div class="step-heading"><span class="step-number">01</span><div><h3>Archivo de origen</h3><p>Reporte exportado desde ZKTimeNet en formato XLSX.</p></div></div>
    <form method="post" action="<?= Html::escape($uploadAction) ?>?page=upload" enctype="multipart/form-data" class="upload-form" data-operation data-operation-title="Procesando reporte de asistencia" data-operation-message="Estamos leyendo el XLSX, separando los departamentos y generando los PDF individuales y el ZIP." data-operation-detail="Esta operación puede tardar unos momentos. No cierres ni actualices esta ventana.">
      <input type="hidden" name="_token" value="<?= Html::escape(Csrf::token()) ?>"><input type="hidden" name="action" value="process_report">
      <label class="dropzone" for="report-file"><span class="upload-cloud"><?= Html::icon('upload') ?></span><strong>Selecciona tu archivo de asistencia</strong><span class="muted">Archivo Excel (.xlsx) · máximo <?= number_format($maxMb, 0) ?> MB</span><span class="file-selected" data-file-name>Ningún archivo seleccionado</span></label>
      <input class="visually-hidden" id="report-file" type="file" name="report" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
      <div class="upload-actions"><button type="submit" class="btn btn-primary btn-large" data-submit-loading><?= Html::icon('process') ?> Procesar reporte</button></div>
    </form>
  </section>
  <aside class="panel side-info-panel">
    <div class="eyebrow">INSTRUCCIONES</div><h3>¿Qué tienes que hacer?</h3>
    <ol class="process-list"><li><span>1</span><div><strong>Selecciona el archivo</strong><small>Busca el Excel que descargaste del sistema de asistencia.</small></div></li><li><span>2</span><div><strong>Valida y procesa el reporte</strong><small>Primero se comprobará que todos los empleados tengan departamento; si falta alguno, se mostrará una lista y se bloqueará el proceso.</small></div></li><li><span>3</span><div><strong>Descarga tus archivos</strong><small>Al terminar, abre el historial para descargar los PDF por departamento, un ZIP con todos o enviarlos a los responsables de departamento, uno por uno o de manera masiva.</small></div></li></ol>
    <div class="info-note"><strong>¿Necesitas enviar los reportes?</strong><p>Abre el historial y selecciona el envío por correo. Solo se enviarán los departamentos que tengan direcciones configuradas.</p></div>
  </aside>
</div>

<div class="bulk-modal-backdrop employee-validation-backdrop" id="employee-department-modal" hidden aria-hidden="true">
  <section class="bulk-modal employee-validation-modal" role="dialog" aria-modal="true" aria-labelledby="employee-department-modal-title" aria-describedby="employee-department-modal-description" tabindex="-1">
    <header class="bulk-modal-header">
      <div class="eyebrow">VALIDACIÓN DEL REPORTE</div>
      <div class="bulk-modal-title-row"><h3 id="employee-department-modal-title">No se puede procesar el reporte</h3><button type="button" class="bulk-modal-x" data-employee-validation-close aria-label="Cerrar ventana"><?= Html::icon('close') ?></button></div>
      <p id="employee-department-modal-description" data-employee-validation-summary>Se encontraron empleados sin departamento asignado.</p>
    </header>
    <div class="employee-validation-error" data-employee-validation-error hidden role="alert"></div>
    <div class="employee-validation-table-wrap" data-employee-validation-table-wrap>
      <table class="employee-validation-table">
        <thead><tr><th>#</th><th>ID · Número de empleado</th><th>Nombre del empleado</th><th>Fila XLSX</th></tr></thead>
        <tbody data-employee-validation-rows></tbody>
      </table>
    </div>
    <p class="employee-validation-truncated" data-employee-validation-truncated hidden></p>
    <div class="employee-validation-guidance" data-employee-validation-guidance>Corrige la asignación del departamento en ZKTimeNet, vuelve a exportar el archivo XLSX y selecciónalo nuevamente. No se generó ningún reporte ni se creó una ejecución en el historial.</div>
    <footer class="bulk-modal-footer"><button type="button" class="btn btn-primary" data-employee-validation-close><?= Html::icon('check') ?> Entendido, corregiré el archivo</button></footer>
  </section>
</div>

<div class="bulk-modal-backdrop duplicate-week-backdrop" id="duplicate-week-modal" hidden aria-hidden="true">
  <section class="bulk-modal duplicate-week-modal" role="dialog" aria-modal="true" aria-labelledby="duplicate-week-modal-title" aria-describedby="duplicate-week-modal-description" tabindex="-1">
    <header class="bulk-modal-header">
      <div class="eyebrow">VALIDACIÓN DEL PERIODO</div>
      <div class="bulk-modal-title-row"><h3 id="duplicate-week-modal-title">La semana ya existe en el historial</h3><button type="button" class="bulk-modal-x" data-duplicate-week-close aria-label="Cerrar ventana"><?= Html::icon('close') ?></button></div>
      <p id="duplicate-week-modal-description" data-duplicate-week-summary>El archivo contiene una o más semanas que ya fueron procesadas.</p>
    </header>
    <div class="employee-validation-table-wrap">
      <table class="employee-validation-table">
        <thead><tr><th>CÓDIGO YYWW</th><th>PERIODO ISO COMPLETO</th><th>REPORTE REGISTRADO</th><th>FECHA DE PROCESO</th></tr></thead>
        <tbody data-duplicate-week-rows></tbody>
      </table>
    </div>
    <div class="employee-validation-guidance">No se generó ningún PDF ni ZIP y no se creó una nueva ejecución. Si necesitas volver a procesar esa semana, solicita a un administrador que elimine primero la ejecución existente desde el Historial. Después podrás seleccionar nuevamente el XLSX.</div>
    <footer class="bulk-modal-footer"><button type="button" class="btn btn-primary" data-duplicate-week-close><?= Html::icon('check') ?> Entendido</button></footer>
  </section>
</div>
