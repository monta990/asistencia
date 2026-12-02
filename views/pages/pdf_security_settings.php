<?php
use ZkTimeNet\Core\Csrf;
use ZkTimeNet\Core\Html;

$pdfPermissionOptions = [
    'allow_printing' => ['Imprimir documentos', 'Permite imprimir el PDF en impresoras compatibles.'],
    'allow_high_resolution_printing' => ['Impresión de alta calidad', 'Permite imprimir con la resolución y calidad máximas. Requiere permitir la impresión.'],
    'allow_copying' => ['Copiar texto e imágenes', 'Permite seleccionar, copiar y reutilizar el contenido del reporte. Está habilitado por defecto.'],
    'allow_modification' => ['Modificar el contenido', 'Permite editar el contenido principal del PDF con herramientas compatibles.'],
    'allow_annotations' => ['Agregar comentarios y anotaciones', 'Permite agregar o modificar comentarios, resaltados y anotaciones.'],
    'allow_form_filling' => ['Rellenar formularios y firmar campos', 'Permite completar campos de formulario y firmar campos de firma existentes.'],
    'allow_accessibility' => ['Extracción para accesibilidad', 'Permite extraer texto para lectores de pantalla y tecnologías de apoyo. Se recomienda mantenerlo habilitado.'],
    'allow_document_assembly' => ['Organizar páginas', 'Permite insertar, eliminar, rotar o reorganizar páginas del documento.'],
];
?>
<div class="pdf-security-layout" aria-label="Configuración de seguridad de documentos PDF">
  <section class="panel pdf-security-panel" aria-labelledby="pdf-security-title">
    <div class="panel-header"><div><div class="eyebrow">SEGURIDAD DE DOCUMENTOS</div><h3 id="pdf-security-title">Permisos y restricciones de PDF</h3></div><span class="status-pill status-info">Política global</span></div>
    <p class="muted pdf-security-intro">Configura lo que los lectores de PDF pueden hacer con los reportes de asistencia. Los cambios se aplican a los próximos reportes y a los que se regeneren desde Historial; no alteran automáticamente los PDF ya creados.</p>
    <form method="post" class="pdf-security-form">
      <input type="hidden" name="_token" value="<?= Html::escape(Csrf::token()) ?>"><input type="hidden" name="action" value="save_pdf_security_settings">
      <fieldset class="pdf-security-fieldset"><legend>Permisos del documento</legend><div class="pdf-security-options">
        <?php foreach ($pdfPermissionOptions as $key => [$label, $description]): ?>
          <label class="pdf-security-option" for="pdf-permission-<?= Html::escape($key) ?>">
            <input id="pdf-permission-<?= Html::escape($key) ?>" type="checkbox" name="<?= Html::escape($key) ?>" value="1" <?= !empty($pdfSecuritySettings[$key]) ? 'checked' : '' ?> <?= $key === 'allow_high_resolution_printing' && empty($pdfSecuritySettings['allow_printing']) ? 'disabled' : '' ?>>
            <span><strong><?= Html::escape($label) ?></strong><small><?= Html::escape($description) ?></small></span>
          </label>
        <?php endforeach; ?>
      </div></fieldset>
      <fieldset class="pdf-security-fieldset pdf-open-password-fieldset"><legend>Contraseña para abrir los PDF (opcional)</legend>
        <p class="muted pdf-security-password-help">Sin contraseña de apertura, los usuarios podrán abrir el documento y se aplicarán únicamente los permisos anteriores. Si configuras una contraseña, será necesaria para visualizar cada nuevo PDF.</p>
        <div class="pdf-security-password-grid">
          <label>Nueva contraseña de apertura<input type="password" name="open_password" autocomplete="new-password" maxlength="127" placeholder="Dejar vacío para conservar la actual"><small>Entre 8 y 127 bytes UTF-8. No se muestra ni se puede recuperar desde el panel.</small></label>
          <label>Confirmar contraseña<input type="password" name="open_password_confirm" autocomplete="new-password" maxlength="127" placeholder="Repite la nueva contraseña"></label>
        </div>
        <div class="pdf-security-password-status"><span class="status-pill <?= $pdfOpenPasswordConfigured ? 'status-warning' : 'status-success' ?>"><?= $pdfOpenPasswordConfigured ? 'Hay una contraseña configurada' : 'Los PDF se abren sin contraseña' ?></span>
          <?php if ($pdfOpenPasswordConfigured): ?><label class="pdf-security-clear-password"><input type="checkbox" name="clear_open_password" value="1"> Quitar la contraseña de apertura</label><?php endif; ?>
        </div>
      </fieldset>
      <div class="form-footer pdf-security-footer"><span class="muted small">Solo administradores pueden cambiar esta política.</span><button type="submit" class="btn btn-primary"><?= Html::icon('save') ?> Guardar permisos PDF</button></div>
    </form>
  </section>
  <aside class="panel pdf-security-overview" aria-labelledby="pdf-security-overview-title">
    <div class="panel-header"><div><div class="eyebrow">CONFIGURACIÓN ACTUAL</div><h3 id="pdf-security-overview-title">Resumen de permisos</h3></div><span class="status-pill status-success">Guardada</span></div>
    <p class="muted pdf-security-overview-intro">Esta es la política que se aplicará a los próximos PDF y a las regeneraciones solicitadas desde Historial.</p>
    <div class="pdf-security-summary-list">
      <?php foreach ($pdfPermissionOptions as $key => [$label, $description]): ?><?php $permissionAllowed = !empty($pdfSecuritySettings[$key]); ?>
        <div class="pdf-security-summary-item"><span><?= Html::escape($label) ?></span><strong class="pdf-security-summary-state <?= $permissionAllowed ? 'is-allowed' : 'is-restricted' ?>"><?= $permissionAllowed ? 'Permitido' : 'Restringido' ?></strong></div>
      <?php endforeach; ?>
    </div>
    <div class="pdf-security-open-state"><span class="pdf-security-open-icon" aria-hidden="true">▣</span><div><strong>Contraseña de apertura</strong><span><?= $pdfOpenPasswordConfigured ? 'Activada: se solicitará para abrir los nuevos PDF.' : 'Desactivada: los PDF se abren sin contraseña.' ?></span></div></div>
    <div class="info-note pdf-security-note"><strong>Consideraciones de seguridad</strong><p>La copia de contenido y la extracción accesible pueden habilitarse de forma independiente. Las restricciones las aplican los lectores PDF compatibles; no sustituyen los controles de acceso ni una firma digital.</p><p>La contraseña de apertura se almacena cifrada con la llave privada de esta instalación. Los PDF ya creados no cambian hasta que se regeneran.</p></div>
  </aside>
</div>
