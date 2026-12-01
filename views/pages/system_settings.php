<?php
use ZkTimeNet\Core\Csrf;
use ZkTimeNet\Core\Html;
use ZkTimeNet\Core\TimezoneSettings;

$timezoneGroups = [];
foreach ($availableTimezones as $timezoneIdentifier) {
    $parts = explode('/', $timezoneIdentifier, 2);
    $groupName = count($parts) === 2 ? str_replace('_', ' ', $parts[0]) : 'Otros';
    $timezoneGroups[$groupName][] = $timezoneIdentifier;
}
ksort($timezoneGroups, SORT_NATURAL | SORT_FLAG_CASE);
$timezoneModeLabel = $systemTimezoneSelection === TimezoneSettings::PHP_DEFAULT ? 'Usando PHP' : 'Zona personalizada';
?>
<section class="system-preferences-section" aria-labelledby="system-preferences-title">
  <div class="system-section-heading">
    <div>
      <div class="eyebrow">PREFERENCIAS GENERALES</div>
      <h3 id="system-preferences-title">Fecha y hora</h3>
      <p class="muted">Define la zona horaria que utilizarán los registros, el historial y las operaciones de la aplicación.</p>
    </div>
    <span class="status-pill status-info">Preferencia global</span>
  </div>

  <div class="system-timezone-grid">
    <section class="panel timezone-form-panel">
      <div class="panel-header">
        <div><div class="eyebrow">CONFIGURACIÓN</div><h3>Zona horaria de la aplicación</h3></div>
      </div>
      <form method="post" class="stack-form timezone-settings-form">
        <input type="hidden" name="_token" value="<?= Html::escape(Csrf::token()) ?>">
        <input type="hidden" name="action" value="save_system_settings">
        <label for="system-timezone">Selecciona una zona horaria</label>
        <select id="system-timezone" name="timezone" required>
          <option value="<?= Html::escape(TimezoneSettings::PHP_DEFAULT) ?>" <?= $systemTimezoneSelection === TimezoneSettings::PHP_DEFAULT ? 'selected' : '' ?>>Usar la zona horaria de PHP (php.ini) · <?= Html::escape($phpTimezoneName) ?></option>
          <?php foreach ($timezoneGroups as $groupName => $identifiers): ?>
            <optgroup label="<?= Html::escape($groupName) ?>">
              <?php foreach ($identifiers as $timezoneIdentifier): ?>
                <option value="<?= Html::escape($timezoneIdentifier) ?>" <?= $systemTimezoneSelection === $timezoneIdentifier ? 'selected' : '' ?>><?= Html::escape($timezoneIdentifier) ?></option>
              <?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select>
        <p class="muted small">Las opciones se obtienen directamente de PHP mediante <code>DateTimeZone::listIdentifiers()</code>. No se mantiene un catálogo estático.</p>
        <div class="form-footer">
          <span class="muted small">El cambio se aplica en las siguientes solicitudes.</span>
          <button type="submit" class="btn btn-primary"><?= Html::icon('save') ?> Guardar configuración</button>
        </div>
      </form>
    </section>

    <aside class="panel timezone-info-panel">
      <div class="panel-header">
        <div><div class="eyebrow">ESTADO EFECTIVO</div><h3>Información de zona horaria</h3></div>
        <span class="status-pill status-info"><?= Html::escape($timezoneModeLabel) ?></span>
      </div>
      <dl class="timezone-status-grid">
        <div><dt>Zona configurada en PHP</dt><dd><?= Html::escape($phpTimezoneName) ?></dd></div>
        <div><dt>Zona aplicada por ZKTimeNet</dt><dd><?= Html::escape($activeTimezoneName) ?></dd></div>
        <div><dt>Base de zonas horarias</dt><dd><?= Html::escape((string) $timezoneDatabaseVersion) ?></dd></div>
        <div><dt>Zonas disponibles en PHP</dt><dd><?= number_format(count($availableTimezones)) ?></dd></div>
      </dl>
      <div class="info-note timezone-help">
        <strong>Cómo funciona</strong>
        <p>Al seleccionar <strong>Usar la zona horaria de PHP</strong>, la aplicación respeta <code>date.timezone</code> del PHP que ejecuta IIS/FastCGI.</p>
        <p>Al elegir otra zona, la preferencia se guarda en SQLite y se aplica en cada solicitud; no modifica <code>php.ini</code>.</p>
        <p>La zona horaria afecta los registros de tiempo, historial, procesamiento, correos y respaldos. No cambia las horas originales del XLSX.</p>
      </div>
    </aside>
  </div>
</section>
