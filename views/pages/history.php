<?php
use ZkTimeNet\Core\Auth;
use ZkTimeNet\Core\Csrf;
use ZkTimeNet\Core\Html;
use ZkTimeNet\Repositories\ReportRepository;
?>
<div class="page-heading-row"><div><div class="eyebrow">TRAZABILIDAD</div><h2>Historial de ejecuciones</h2><p class="muted">Consulta archivos generados, periodo procesado y resultado del envío a cada departamento.</p></div><a class="btn btn-primary" href="index.php?page=upload"><?= Html::icon('add') ?> Nuevo reporte</a></div>
<?php if ($selectedRun): ?>
  <?php
    $bulkFiles = [];
    foreach ($selectedFiles as $bulkFile) {
        $bulkRecipients = is_array($bulkFile['configured_recipients'] ?? null) ? $bulkFile['configured_recipients'] : [];
        if ($bulkRecipients !== [] && (int) ($bulkFile['department_enabled'] ?? 0) === 1 && (int) ($bulkFile['needs_configuration'] ?? 0) === 0) {
            $bulkFiles[] = ['id' => (int) $bulkFile['id'], 'department' => (string) $bulkFile['department_name']];
        }
    }
    $bulkFilesJson = json_encode($bulkFiles, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
  ?>
  <?php $sourceFilename = (string) $selectedRun['original_filename']; $sourceBaseName = pathinfo($sourceFilename, PATHINFO_FILENAME); ?>
  <section class="panel run-detail-panel"><div class="panel-header run-header-main"><div class="run-source-meta"><div class="eyebrow">GENERADO DEL ARCHIVO</div><div class="run-filename-line"><h3><?= Html::escape($sourceFilename) ?></h3><button type="button" class="filename-edit-button" data-filename-edit-toggle title="Cambiar nombre del archivo" aria-label="Cambiar nombre del archivo"><?= Html::icon('edit') ?></button></div>
    <form method="post" class="run-filename-edit" data-filename-edit-form hidden>
      <input type="hidden" name="_token" value="<?= Html::escape(Csrf::token()) ?>"><input type="hidden" name="action" value="rename_run_original_filename"><input type="hidden" name="run_id" value="<?= Html::escape($selectedRun['id']) ?>">
      <label class="visually-hidden" for="run-filename-base">Nombre del archivo</label><input id="run-filename-base" type="text" name="filename_base" required maxlength="120" value="<?= Html::escape($sourceBaseName) ?>"><span class="filename-extension">.xlsx</span>
      <button type="submit" class="btn btn-primary btn-small"><?= Html::icon('save') ?> Guardar</button><button type="button" class="btn btn-outline btn-small" data-filename-edit-cancel><?= Html::icon('cancel') ?> Cancelar</button>
    </form>
    <p class="run-created-by">Realizado por: <strong><?= Html::escape($selectedRun['created_by_name'] ?? 'Usuario anterior') ?></strong></p>
    <p class="muted">Código <?= Html::escape(implode(', ', ReportRepository::weekCodesFromRange((string) $selectedRun['start_date'], (string) $selectedRun['end_date']))) ?> · ISO <?= Html::escape(implode(', ', ReportRepository::weekPeriodLabelsFromRange((string) $selectedRun['start_date'], (string) $selectedRun['end_date']))) ?> · <?= Html::escape(date('d/m/Y', strtotime((string) $selectedRun['start_date']))) ?> al <?= Html::escape(date('d/m/Y', strtotime((string) $selectedRun['end_date']))) ?></p></div><div class="run-header-actions"><?php if (Auth::isAdmin()): ?><?php if ($selectedRunSourceAvailable): ?><form method="post" action="index.php?page=history&amp;run=<?= Html::escape($selectedRun['id']) ?>" data-confirm="Se volverá a procesar el XLSX original y se reemplazarán el ZIP y los reportes actuales. Los intentos de correo anteriores se conservarán en la auditoría, pero los archivos nuevos quedarán pendientes de envío. ¿Deseas continuar?" data-confirm-title="Regenerar reporte" data-confirm-accept="Regenerar reporte" data-operation data-operation-title="Regenerando reporte" data-operation-message="Estamos leyendo el XLSX original y reconstruyendo los reportes de cada departamento y el ZIP general." data-operation-detail="Se conservará la auditoría de correos. No cierres ni actualices esta ventana hasta que termine el proceso."><input type="hidden" name="_token" value="<?= Html::escape(Csrf::token()) ?>"><input type="hidden" name="action" value="regenerate_run_reports"><input type="hidden" name="run_id" value="<?= Html::escape($selectedRun['id']) ?>"><button class="btn btn-outline" type="submit"><?= Html::icon('refresh') ?> Regenerar reporte</button></form><?php else: ?><button class="btn btn-outline" type="button" disabled title="Esta ejecución anterior no conserva el XLSX original. Vuelve a cargar el archivo fuente como una nueva ejecución para poder regenerarlo después."><?= Html::icon('refresh') ?> Regenerar reporte</button><?php endif; ?><?php endif; ?><?php if ($bulkFiles !== []): ?><button type="button" class="btn btn-bulk-send" data-bulk-send data-run-id="<?= Html::escape($selectedRun['id']) ?>" data-token="<?= Html::escape(Csrf::token()) ?>" data-files="<?= Html::escape($bulkFilesJson) ?>"><?= Html::icon('mail') ?> Enviar correo a todos (<?= count($bulkFiles) ?>)</button><?php else: ?><span class="muted small">No hay departamentos habilitados con correo configurado.</span><?php endif; ?><a class="btn btn-primary" href="index.php?action=download&id=<?= Html::escape($selectedRun['id']) ?>"><?= Html::icon('zip') ?> Descargar ZIP</a></div></div>
    <div class="run-summary"><div><small>Archivos generados</small><strong><?= (int) $selectedRun['departments_count'] ?></strong></div><div><small>Enviados</small><strong class="text-success"><?= (int) $selectedRun['email_sent_count'] ?></strong></div><div><small>Fallidos</small><strong class="<?= (int) $selectedRun['email_failed_count'] ? 'text-danger' : '' ?>"><?= (int) $selectedRun['email_failed_count'] ?></strong></div><div><small>Generado</small><strong><?= Html::escape(date('d/m/Y H:i', strtotime((string) $selectedRun['created_at']))) ?></strong></div></div>
    <div class="table-wrap"><table>
      <thead><tr><th>DEPARTAMENTO</th><th>DESTINATARIOS ACTUALES</th><th>ESTADO POR CANAL</th><th>ACCIONES</th></tr></thead>
      <tbody>
      <?php foreach ($selectedFiles as $file):
          $rcpts = is_array($file['configured_recipients'] ?? null) ? $file['configured_recipients'] : [];
          $fileExtension = strtolower(pathinfo((string) ($file['file_name'] ?? ''), PATHINFO_EXTENSION));
          $isPdfOutput = $fileExtension === 'pdf';
          $reportTypeLabel = $isPdfOutput ? 'PDF' : 'Excel';
          $reportIcon = $isPdfOutput ? 'file' : 'excel';
          $attempts = (int) ($file['mail_attempt_count'] ?? 0);
          // El estado considera también los eventos generales heredados y el email exacto vigente.
          // Un cambio de responsable deja el canal pendiente, por lo que la acción debe decir Enviar.
          $responsibleWasAttempted = in_array((string) ($file['responsible_delivery_status'] ?? ''), ['sent', 'failed'], true);
          $departmentEnabled = (int) ($file['department_enabled'] ?? 0) === 1;
          $needsConfiguration = (int) ($file['needs_configuration'] ?? 0) === 1;
          $responsibleEmail = trim((string) ($file['responsible_email'] ?? ''));
          $responsibleValid = filter_var($responsibleEmail, FILTER_VALIDATE_EMAIL) !== false;
          $generalStatus = (string) ($file['effective_delivery_status'] ?? 'not_requested');
          $responsibleStatus = (string) ($file['responsible_delivery_status'] ?? 'no_recipients');
          $readiness = (string) ($file['current_delivery_readiness'] ?? 'no_recipients');
          $generalStatusLabel = match ($generalStatus) {
              'sent' => 'Enviado',
              'failed' => 'Fallido',
              'pending_recipients' => 'Pendiente · hay destinatarios nuevos sin enviar',
              'no_recipients' => 'Sin correos válidos configurados',
              'disabled' => 'Departamento deshabilitado · envío omitido',
              'pending_configuration' => 'Pendiente de configuración',
              'not_requested' => 'No enviado',
              default => 'Pendiente de revisión',
          };
          $generalStatusClass = match ($generalStatus) {
              'sent' => 'status-success',
              'failed' => 'status-danger',
              'no_recipients', 'pending_configuration', 'pending_recipients' => 'status-warning',
              default => 'status-muted',
          };
          $responsibleStatusLabel = match ($responsibleStatus) {
              'sent' => 'Enviado',
              'failed' => 'Fallido',
              'pending_recipients' => 'Pendiente · el correo actual aún no recibió el reporte',
              'no_recipients' => 'Sin correo válido configurado',
              'disabled' => 'Departamento deshabilitado · envío omitido',
              'pending_configuration' => 'Pendiente de configuración',
              default => 'No enviado',
          };
          $responsibleStatusClass = match ($responsibleStatus) {
              'sent' => 'status-success',
              'failed' => 'status-danger',
              'no_recipients', 'pending_configuration', 'pending_recipients' => 'status-warning',
              default => 'status-muted',
          };
          $readinessLabel = match ($readiness) {
              'ready' => 'Listo para enviar',
              'no_recipients' => 'Sin correo configurado actualmente',
              'disabled' => 'Departamento deshabilitado actualmente',
              'pending_configuration' => 'Departamento pendiente de configuración',
              default => '',
          };
      ?>
        <tr>
          <td><strong><?= Html::escape($file['department_name']) ?></strong><small class="table-sub"><?= Html::escape($file['file_name']) ?></small></td>
          <td><?= $rcpts === [] ? '<span class="muted">Sin correo</span>' : Html::escape(implode(', ', $rcpts)) ?></td>
          <td>
            <div class="delivery-channel-status"><strong>Todos los destinatarios:</strong> <span class="status-pill <?= $generalStatusClass ?>"><?= Html::escape($generalStatusLabel) ?></span></div>
            <?php if (!empty($file['effective_delivery_at'])): ?><small class="table-sub">Último intento a todos los destinatarios: <?= Html::escape(date('d/m/Y H:i', strtotime((string) $file['effective_delivery_at']))) ?></small><?php endif; ?>
            <?php if (!empty($file['current_unsent_recipients'])): ?><small class="table-sub status-text-danger">Pendientes de recibir el reporte: <?= Html::escape(implode(', ', $file['current_unsent_recipients'])) ?></small><?php endif; ?>
            <?php if (!empty($file['current_failed_recipients'])): ?><small class="table-sub status-text-danger">Destinatarios con error en el último intento: <?= Html::escape(implode(', ', $file['current_failed_recipients'])) ?></small><?php endif; ?>
            <?php if (!empty($file['effective_delivery_error']) && $generalStatus === 'failed'): ?><small class="table-sub status-text-danger">Error del último envío general: <?= Html::escape($file['effective_delivery_error']) ?></small><?php endif; ?>
            <?php if (!empty($file['general_delivery_attempted']) && $readiness !== 'ready'): ?><small class="table-sub">Configuración actual de todos los destinatarios: <?= Html::escape($readinessLabel) ?></small><?php endif; ?>
            <div class="delivery-channel-status delivery-channel-status-secondary"><strong>Responsable (<?= Html::escape($responsibleValid ? $responsibleEmail : 'sin correo válido') ?>):</strong> <span class="status-pill <?= $responsibleStatusClass ?>"><?= Html::escape($responsibleStatusLabel) ?></span></div>
            <?php if (!empty($file['responsible_delivery_at'])): ?><small class="table-sub">Último intento al responsable: <?= Html::escape(date('d/m/Y H:i', strtotime((string) $file['responsible_delivery_at']))) ?></small><?php endif; ?>
            <?php if (!empty($file['responsible_unsent_recipients'])): ?><small class="table-sub status-text-danger">Pendiente para el correo actual del responsable: <?= Html::escape(implode(', ', $file['responsible_unsent_recipients'])) ?></small><?php endif; ?>
            <?php if (!empty($file['responsible_failed_recipients'])): ?><small class="table-sub status-text-danger">Error al enviar al responsable: <?= Html::escape(implode(', ', $file['responsible_failed_recipients'])) ?></small><?php endif; ?>
            <?php if (!empty($file['responsible_delivery_error']) && $responsibleStatus === 'failed'): ?><small class="table-sub status-text-danger">Error del último envío al responsable: <?= Html::escape($file['responsible_delivery_error']) ?></small><?php endif; ?>
            <?php if (!empty($file['responsible_delivery_attempted']) && ($file['current_responsible_readiness'] ?? '') !== 'ready'): ?><small class="table-sub">Configuración actual del responsable: <?= Html::escape(match ((string) ($file['current_responsible_readiness'] ?? '')) { 'no_recipients' => 'Sin correo válido', 'disabled' => 'Departamento deshabilitado', 'pending_configuration' => 'Pendiente de configuración', default => 'No disponible' }) ?></small><?php endif; ?>
          </td>
          <td class="actions-cell"><div class="table-actions">
            <?php if (Auth::isAdmin() && $responsibleValid && $departmentEnabled && !$needsConfiguration): ?>
              <form method="post" action="index.php?page=history&amp;run=<?= Html::escape($selectedRun['id']) ?>" class="inline-mail-action" data-confirm="Se enviará únicamente el <?= Html::escape($reportTypeLabel) ?> de este departamento al correo configurado como responsable. Los demás destinatarios no recibirán este mensaje. ¿Deseas continuar?" data-confirm-title="Enviar a responsable" data-confirm-accept="Enviar reporte" data-operation data-operation-title="Enviando reporte al responsable" data-operation-message="Estamos enviando el <?= Html::escape($reportTypeLabel) ?> únicamente al correo del responsable del departamento y registrando el resultado." data-operation-detail="No cierres ni actualices esta ventana mientras se completa el envío.">
                <input type="hidden" name="_token" value="<?= Html::escape(Csrf::token()) ?>">
                <input type="hidden" name="action" value="resend_department_responsible">
                <input type="hidden" name="file_id" value="<?= (int) $file['id'] ?>">
                <button class="btn btn-responsible-send btn-small" type="submit"><?= Html::icon('user') ?> <?= $responsibleWasAttempted ? 'Reenviar a responsable' : 'Enviar a responsable' ?></button>
              </form>
            <?php endif; ?>
            <a class="btn btn-outline btn-small" href="index.php?action=download_file&amp;id=<?= (int) $file['id'] ?>"><?= Html::icon($reportIcon) ?> <?= Html::escape($reportTypeLabel) ?></a>
            <?php if ($needsConfiguration): ?>
              <a class="btn btn-outline btn-small" href="index.php?page=departments&amp;edit=<?= (int) $file['department_id'] ?>"><?= Html::icon('configure') ?> Configurar</a>
            <?php elseif (!$departmentEnabled): ?>
              <span class="muted small no-mail-label">Deshabilitado</span>
            <?php elseif ($rcpts === []): ?>
              <span class="muted small no-mail-label">Sin correo</span>
            <?php else: ?>
              <form method="post" action="index.php?page=history&amp;run=<?= Html::escape($selectedRun['id']) ?>" class="inline-mail-action" data-operation data-operation-title="Enviando reporte por correo" data-operation-message="Estamos enviando el <?= Html::escape($reportTypeLabel) ?> a todos los destinatarios actuales del departamento y registrando el resultado por dirección." data-operation-detail="No cierres ni actualices esta ventana mientras se completa el envío.">
                <input type="hidden" name="_token" value="<?= Html::escape(Csrf::token()) ?>">
                <input type="hidden" name="action" value="resend_department_file">
                <input type="hidden" name="file_id" value="<?= (int) $file['id'] ?>">
                <button class="btn <?= $attempts > 0 ? 'btn-outline' : 'btn-primary' ?> btn-small" type="submit"><?= Html::icon($attempts > 0 ? 'resend' : 'mail') ?> <?= $attempts > 0 ? 'Reenviar a todos' : 'Enviar a todos' ?></button>
              </form>
            <?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if ($selectedEvents !== []): ?>
      <div class="mail-events-section"><div class="panel-header"><div><div class="eyebrow">AUDITORÍA DE ENTREGA</div><h3>Resultado por destinatario</h3></div></div>
        <div class="table-wrap"><table><thead><tr><th>DEPARTAMENTO</th><th>CANAL</th><th>ENVIADOS</th><th>FALLIDOS</th><th>RESULTADO</th></tr></thead><tbody>
        <?php foreach ($selectedEvents as $event):
            $outcome = json_decode((string) $event['recipients'], true);
            $outcome = is_array($outcome) ? $outcome : [];
            $sentEmails = is_array($outcome['sent'] ?? null) ? $outcome['sent'] : [];
            $failedEmails = is_array($outcome['failed'] ?? null) ? $outcome['failed'] : [];
            $eventChannel = (string) ($event['delivery_channel'] ?? 'department');
            $eventRevision = max(1, (int) ($event['output_revision'] ?? 1));
            $currentRevision = max(1, (int) ($event['current_output_revision'] ?? 1));
            $eventChannelLabel = $eventChannel === 'responsible' ? 'Solo responsable' : 'Envío general';
        ?>
          <tr>
            <td><strong><?= Html::escape($event['department_name'] ?? 'Departamento') ?></strong><small class="table-sub"><?= Html::escape(date('d/m/Y H:i', strtotime((string) $event['created_at']))) ?><?php if ((int) ($event['file_is_current'] ?? 0) !== 1): ?> · Departamento fuera de la generación vigente<?php elseif ($eventRevision !== $currentRevision): ?> · Reporte de generación anterior #<?= $eventRevision ?><?php endif; ?></small></td>
            <td><?= Html::escape($eventChannelLabel) ?></td>
            <td><?= $sentEmails === [] ? '—' : Html::escape(implode(', ', $sentEmails)) ?></td>
            <td><?php if ($failedEmails === []): ?>—<?php else: ?><?php foreach ($failedEmails as $email => $error): ?><div class="status-text-danger"><?= Html::escape((string) $email) ?><small class="table-sub"><?= Html::escape((string) $error) ?></small></div><?php endforeach; ?><?php endif; ?></td>
            <td><span class="status-pill <?= $event['status'] === 'sent' ? 'status-success' : ($event['status'] === 'skipped' ? 'status-muted' : 'status-danger') ?>"><?= $event['status'] === 'sent' ? 'Todos enviados' : ($event['status'] === 'skipped' ? 'Omitido' : 'Con fallos') ?></span><?php if (!empty($event['error_text'])): ?><small class="table-sub"><?= Html::escape($event['error_text']) ?></small><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
      </div>
    <?php endif; ?>
    <div class="detail-foot"><a class="text-link" href="index.php?page=history"><?= Html::icon('back') ?> Volver al historial</a><span class="muted small">La auditoría de correo se conserva entre regeneraciones. Las descargas y reenvíos utilizan únicamente los archivos de la generación vigente.</span></div>
  </section>
<?php endif; ?>
<?php if ($selectedRun && $bulkFiles !== []): ?>
<div class="bulk-modal-backdrop" id="bulk-mail-modal" hidden aria-hidden="true">
  <section class="bulk-modal" role="dialog" aria-modal="true" aria-labelledby="bulk-mail-title">
    <div class="bulk-modal-header"><div class="eyebrow">DISTRIBUCIÓN MANUAL</div><div class="bulk-modal-title-row"><h3 id="bulk-mail-title">Enviar reporte a todos los departamentos</h3><button type="button" class="bulk-modal-x" data-bulk-close aria-label="Cerrar" disabled><?= Html::icon('close') ?></button></div><p class="muted">Cada departamento recibirá su propio reporte. El ZIP general no se adjuntará.</p></div>
    <div class="bulk-progress-head"><strong data-bulk-progress-text>0 de <?= count($bulkFiles) ?> departamentos procesados</strong><span data-bulk-progress-count>0%</span></div>
    <div class="bulk-progress-track"><div class="bulk-progress-bar" data-bulk-progress-bar></div></div>
    <div class="bulk-summary" data-bulk-summary>Listo para iniciar. Solo se enviarán departamentos habilitados con correos configurados; los nuevos y deshabilitados quedan excluidos.</div>
    <p class="bulk-report-note">Al terminar, se enviará un comprobante al correo de tu cuenta, si está configurado en <strong>Mi cuenta</strong>.</p>
    <div class="bulk-results-list" data-bulk-results aria-live="polite"></div>
    <div class="bulk-modal-footer"><button type="button" class="btn btn-outline" data-bulk-close><?= Html::icon('close') ?> Cerrar</button><button type="button" class="btn btn-primary" data-bulk-start><?= Html::icon('send') ?> Iniciar envío</button><button type="button" class="btn btn-primary" data-bulk-refresh hidden><?= Html::icon('refresh') ?> Actualizar historial</button></div>
  </section>
</div>
<?php endif; ?>

<?php if (!$selectedRun): ?>
<section class="panel history-panel"><div class="panel-header"><div><div class="eyebrow">EJECUCIONES RECIENTES</div><h3>Todos los reportes</h3></div><div class="history-total-count" role="status" aria-label="Total de reportes: <?= (int) ($stats['runs'] ?? 0) ?>"><span>Total de reportes</span><span class="count-bubble"><?= (int) ($stats['runs'] ?? 0) ?></span></div></div>
<?php if ($recentRuns === []): ?><div class="empty-state"><div class="empty-icon">◷</div><strong>No hay ejecuciones registradas</strong><p>Los reportes procesados aparecerán en este historial.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>ARCHIVO DE ORIGEN</th><th>SEMANA / PERIODO</th><th>ARCHIVOS</th><th>ENVÍO</th><th>FECHA</th><th></th></tr></thead><tbody><?php foreach ($recentRuns as $run): ?><tr><td><strong><?= Html::escape($run['original_filename']) ?></strong><small class="table-sub"><?= Html::escape($run['archive_name']) ?></small></td><td><strong><?= Html::escape(implode(', ', ReportRepository::weekCodesFromRange((string) $run['start_date'], (string) $run['end_date']))) ?></strong><small class="table-sub">ISO <?= Html::escape(implode(', ', ReportRepository::weekPeriodLabelsFromRange((string) $run['start_date'], (string) $run['end_date']))) ?> · <?= Html::escape(date('d/m/Y', strtotime((string) $run['start_date']))) ?> – <?= Html::escape(date('d/m/Y', strtotime((string) $run['end_date']))) ?></small></td><td><?= (int) $run['departments_count'] ?></td><td><span class="delivery-count"><?= (int) $run['email_sent_count'] ?> enviados</span><?php if ((int) $run['email_failed_count'] > 0): ?><small class="status-text-danger"><?= (int) $run['email_failed_count'] ?> fallidos</small><?php endif; ?></td><td><?= Html::escape(date('d/m/Y H:i', strtotime((string) $run['created_at']))) ?></td><td class="actions-cell"><div class="table-actions"><a class="btn btn-outline btn-small" href="index.php?page=history&run=<?= Html::escape($run['id']) ?>"><?= Html::icon('detail') ?> Detalle</a><a class="btn btn-primary btn-small" href="index.php?action=download&id=<?= Html::escape($run['id']) ?>" aria-label="Descargar ZIP"><?= Html::icon('zip') ?> Descargar ZIP</a><?php if (Auth::isAdmin()): ?><form method="post" action="index.php?page=history" data-confirm="Se eliminará permanentemente esta semana y TODO lo relacionado: ZIP, XLSX por departamento, XLSX original, auditoría de correos y lotes de envío. Esta operación no se puede deshacer. ¿Deseas continuar?" data-confirm-title="Eliminar semana permanentemente" data-confirm-accept="Eliminar permanentemente" data-confirm-variant="danger"><input type="hidden" name="_token" value="<?= Html::escape(Csrf::token()) ?>"><input type="hidden" name="action" value="delete_run"><input type="hidden" name="run_id" value="<?= Html::escape($run['id']) ?>"><button type="submit" class="btn btn-danger-quiet btn-small"><?= Html::icon('delete') ?> Eliminar</button></form><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php endif; ?>
