<?php
use ZkTimeNet\Core\Csrf;
use ZkTimeNet\Core\Html;

$calculateLateEarlyEnabled = ($reportSettings['calculate_late_early'] ?? true) === true;
?>
<div class="page-heading-row">
  <div>
    <div class="eyebrow">CONFIGURACIÓN · PROCESAMIENTO</div>
    <h2>Configuración de reportes</h2>
    <p class="muted">Define cómo se calcula la puntualidad de entrada en los Excel por departamento.</p>
  </div>
  <span class="status-pill <?= $calculateLateEarlyEnabled ? 'status-success' : 'status-info' ?>">
    <?= $calculateLateEarlyEnabled ? 'Cálculo automático activo' : 'Cálculo automático desactivado' ?>
  </span>
</div>

<div class="content-grid">
  <section class="panel update-panel">
    <form method="post" class="stack-form">
      <input type="hidden" name="_token" value="<?= Html::escape(Csrf::token()) ?>">
      <input type="hidden" name="action" value="save_report_settings">

      <div class="panel-header">
        <div>
          <div class="eyebrow">PUNTUALIDAD</div>
          <h3>Tarde / Temprano</h3>
        </div>
        <span class="status-pill <?= $calculateLateEarlyEnabled ? 'status-success' : 'status-muted' ?>">
          <?= $calculateLateEarlyEnabled ? 'Activado' : 'Desactivado' ?>
        </span>
      </div>

      <label class="check-inline">
        <input type="checkbox" name="calculate_late_early" value="1" <?= $calculateLateEarlyEnabled ? 'checked' : '' ?>>
        Calcular automáticamente Tarde / Temprano
      </label>
      <p class="muted small">Compara la primera checada de Entrada de cada empleado por día contra la hora inicial del turno, tomada del intervalo entre paréntesis en la columna Turno.</p>

      <div class="info-note">
        <strong>Cómo se mostrará en el Excel</strong>
        <p><span class="text-danger"><strong>Rojo:</strong> minutos que llegó después de la hora programada.</span></p>
        <p><span class="text-success"><strong>Verde:</strong> minutos que llegó antes de la hora programada.</span></p>
        <p>Si llega exactamente a la hora indicada, se mostrará <strong>00:00</strong>. Las checadas posteriores del mismo día quedarán vacías en esta columna. Los días sin una primera entrada válida también quedarán vacíos.</p>
      </div>

      <div class="form-footer">
        <span class="muted">Se aplica a los nuevos reportes y a los que regeneres desde Historial.</span>
        <button type="submit" class="btn btn-primary"><?= Html::icon('save') ?> Guardar configuración</button>
      </div>
    </form>
  </section>

  <aside class="panel">
    <div class="eyebrow">COMPORTAMIENTO</div>
    <h3><?= $calculateLateEarlyEnabled ? 'El cálculo está habilitado' : 'El cálculo está deshabilitado' ?></h3>
    <?php if ($calculateLateEarlyEnabled): ?>
      <p class="muted">Al procesar o regenerar un reporte, el sistema reemplaza el resultado de origen de la columna <strong>Tarde / Temprano</strong> con el tiempo de diferencia calculado. Solo se marca una fila por fecha y empleado.</p>
    <?php else: ?>
      <p class="muted">Al desactivar esta opción, el sistema no ejecuta el cálculo personalizado ni modifica la celda, valor o color de la columna <strong>Tarde / Temprano</strong>. Se conserva exactamente lo que ya venga en el XLSX original de ZKTimeNet.</p>
    <?php endif; ?>
    <div class="info-note">
      <strong>Importante sobre reportes anteriores</strong>
      <p>Los archivos que ya están guardados en Historial no cambian automáticamente. Para aplicar la configuración a una ejecución anterior, utiliza <strong>Regenerar reporte</strong>.</p>
    </div>
  </aside>
</div>
