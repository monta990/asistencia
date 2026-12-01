<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ZkTimeNet\Services\DeliveryStatusResolver;

$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $checks++;
};

$file = [
    'id' => 17,
    'output_revision' => 1,
    'department_enabled' => 1,
    'needs_configuration' => 0,
    // El estado guardado al procesar el XLSX ya no debe imponerse a la configuración actual.
    'delivery_status' => 'no_recipients',
];

$result = DeliveryStatusResolver::resolve($file, [], ['responsable@example.com', 'adicional@example.com'], 'responsable@example.com');
$assert($result['effective_delivery_status'] === 'not_requested', 'un destinatario agregado después del procesamiento debe cambiar Sin correo a No enviado al abrir el histórico');
$assert($result['responsible_delivery_status'] === 'not_requested', 'el responsable configurado debe mostrarse disponible y aún no enviado');
$assert($result['current_delivery_readiness'] === 'ready', 'el catálogo actual debe determinar la disponibilidad general');

$result = DeliveryStatusResolver::resolve($file, [], [], '');
$assert($result['effective_delivery_status'] === 'no_recipients', 'sin direcciones actuales válidas debe mostrar Sin correo');
$assert($result['responsible_delivery_status'] === 'no_recipients', 'sin responsable válido debe mostrar Sin correo para ese canal');

$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 3, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'sent', 'created_at' => '2026-11-06T12:00:00+00:00', 'error_text' => ''],
], [], '');
$assert($result['effective_delivery_status'] === 'sent', 'un envío general SMTP confirmado debe conservar su resultado aunque se eliminen los correos actuales');
$assert($result['current_delivery_readiness'] === 'no_recipients', 'el estado real de entrega debe distinguirse de la configuración actual sin destinatarios');
$assert($result['general_delivery_attempted'] === true, 'el envío general confirmado debe quedar identificado como intento');

$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 4, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'responsible', 'status' => 'sent', 'created_at' => '2026-11-06T12:10:00+00:00', 'error_text' => ''],
], ['responsable@example.com', 'adicional@example.com'], 'responsable@example.com');
$assert($result['effective_delivery_status'] === 'not_requested', 'un envío exclusivo al responsable no debe marcar como enviado el correo general');
$assert($result['responsible_delivery_status'] === 'sent', 'el envío al responsable debe tener su propio estado');
$assert($result['general_delivery_attempted'] === false && $result['responsible_delivery_attempted'] === true, 'los contadores de intentos deben mantenerse separados por canal');

$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 5, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'sent', 'created_at' => '2026-11-06T12:00:00+00:00', 'error_text' => ''],
    ['id' => 6, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'skipped', 'created_at' => '2026-11-06T12:05:00+00:00', 'error_text' => 'Sin correo'],
], ['responsable@example.com'], 'responsable@example.com');
$assert($result['effective_delivery_status'] === 'sent', 'una acción omitida no debe borrar el último resultado SMTP real');

$newRevisionFile = array_replace($file, ['output_revision' => 2]);
$result = DeliveryStatusResolver::resolve($newRevisionFile, [
    ['id' => 7, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'sent', 'created_at' => '2026-11-06T12:00:00+00:00', 'error_text' => ''],
], ['responsable@example.com'], 'responsable@example.com');
$assert($result['effective_delivery_status'] === 'not_requested', 'un envío de una generación anterior no debe marcar la nueva salida como enviada');

$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 8, 'department_file_id' => 17, 'output_revision' => 1, 'status' => 'sent', 'created_at' => '2026-11-06T12:00:00+00:00', 'error_text' => ''],
], ['responsable@example.com'], 'responsable@example.com');
$assert($result['effective_delivery_status'] === 'sent', 'los eventos heredados sin canal se deben conservar como envío general');


$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 9, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'sent', 'recipients' => json_encode(['sent' => ['test@example.com'], 'failed' => []]), 'created_at' => '2026-11-06T13:00:00+00:00', 'error_text' => ''],
], ['test@example.com', 'new@example.com'], 'responsable@example.com');
$assert($result['effective_delivery_status'] === 'pending_recipients', 'adding an address after SMTP requires delivery to the new current recipient');
$assert($result['current_unsent_recipients'] === ['new@example.com'], 'new recipients are explicitly identified as not yet sent');

$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 10, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'failed', 'recipients' => json_encode(['sent' => ['test@example.com'], 'failed' => ['new@example.com' => 'SMTP error']]), 'created_at' => '2026-11-06T13:10:00+00:00', 'error_text' => 'new@example.com: SMTP error'],
], ['test@example.com', 'new@example.com'], 'responsable@example.com');
$assert($result['effective_delivery_status'] === 'failed' && $result['current_failed_recipients'] === ['new@example.com'], 'current failed recipients keep the department status failed');

$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 11, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'failed', 'recipients' => json_encode(['sent' => ['test@example.com', 'new@example.com'], 'failed' => ['removed@example.com' => 'SMTP error']]), 'created_at' => '2026-11-06T13:20:00+00:00', 'error_text' => 'removed@example.com: SMTP error'],
], ['test@example.com', 'new@example.com'], 'responsable@example.com');
$assert($result['effective_delivery_status'] === 'sent' && $result['effective_delivery_error'] === '', 'failures to addresses no longer configured do not incorrectly mark all current recipients as failed');

$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 12, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'responsible', 'status' => 'sent', 'recipients' => json_encode(['sent' => ['old-manager@example.com'], 'failed' => []]), 'created_at' => '2026-11-06T13:30:00+00:00', 'error_text' => ''],
], ['test@example.com'], 'new-manager@example.com');
$assert($result['responsible_delivery_status'] === 'pending_recipients' && $result['responsible_unsent_recipients'] === ['new-manager@example.com'], 'changing the responsible email requires sending to the new address');


// El último reenvío SMTP exitoso debe prevalecer al volver a abrir el histórico.
$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 13, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'failed', 'recipients' => json_encode(['sent' => [], 'failed' => ['test@example.com' => 'SMTP error']]), 'created_at' => '2026-11-06T13:40:00+00:00', 'error_text' => 'SMTP error'],
    ['id' => 14, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'sent', 'recipients' => json_encode(['sent' => ['test@example.com', 'new@example.com'], 'failed' => []]), 'created_at' => '2026-11-06T13:45:00+00:00', 'error_text' => ''],
], ['test@example.com', 'new@example.com'], 'responsable@example.com');
$assert($result['effective_delivery_status'] === 'sent', 'al recargar el histórico debe reflejar el último reenvío general exitoso');
$assert($result['effective_delivery_error'] === '', 'el último reenvío exitoso no debe mostrar el error del intento anterior');
$assert($result['effective_delivery_at'] === '2026-11-06T13:45:00+00:00', 'la fecha visible debe pertenecer al último intento del canal general');

$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 15, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'responsible', 'status' => 'sent', 'recipients' => json_encode(['sent' => ['responsable@example.com'], 'failed' => []]), 'created_at' => '2026-11-06T13:50:00+00:00', 'error_text' => ''],
], ['test@example.com', 'new@example.com', 'responsable@example.com'], 'responsable@example.com');
$assert($result['responsible_delivery_status'] === 'sent' && $result['effective_delivery_status'] === 'not_requested', 'al recargar un envío al responsable solo debe actualizar su canal, no el general');


// Compatibilidad histórica: el envío masivo previo guardaba al responsable dentro del
// evento department; su dirección exacta permite reconstruir su estado sin reenviar.
$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 16, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'sent', 'recipients' => json_encode(['sent' => ['test@example.com', 'responsable@example.com'], 'failed' => []]), 'created_at' => '2026-11-06T14:00:00+00:00', 'error_text' => ''],
], ['test@example.com', 'responsable@example.com'], 'responsable@example.com');
$assert($result['responsible_delivery_status'] === 'sent', 'el responsable incluido en un antiguo envío general debe mostrarse como enviado');
$assert($result['responsible_delivery_attempted'] === true, 'la evidencia del envío general debe contar como intento histórico al responsable');
$assert($result['responsible_delivery_at'] === '2026-11-06T14:00:00+00:00', 'la fecha del estado legado del responsable debe corresponder al envío general');

$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 22, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'failed', 'recipients' => json_encode(['sent' => ['responsable@example.com'], 'failed' => ['test@example.com' => 'SMTP error']]), 'created_at' => '2026-11-06T14:02:00+00:00', 'error_text' => 'test@example.com: SMTP error'],
], ['test@example.com', 'responsable@example.com'], 'responsable@example.com');
$assert($result['responsible_delivery_status'] === 'sent', 'un fallo de otro destinatario no debe marcar como fallido al responsable que sí recibió el correo');

$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 17, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'responsible', 'status' => 'sent', 'recipients' => json_encode(['sent' => ['responsable@example.com'], 'failed' => []]), 'created_at' => '2026-11-06T14:05:00+00:00', 'error_text' => ''],
    ['id' => 18, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'failed', 'recipients' => json_encode(['sent' => ['test@example.com'], 'failed' => ['responsable@example.com' => 'SMTP error']]), 'created_at' => '2026-11-06T14:10:00+00:00', 'error_text' => 'SMTP error'],
], ['test@example.com', 'responsable@example.com'], 'responsable@example.com');
$assert($result['responsible_delivery_status'] === 'failed', 'el evento general más reciente debe prevalecer cuando el responsable falló en el último lote');
$assert($result['responsible_failed_recipients'] === ['responsable@example.com'], 'el fallo del responsable debe conservar su dirección exacta');

$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 19, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'sent', 'recipients' => json_encode(['sent' => ['test@example.com', 'old-manager@example.com'], 'failed' => []]), 'created_at' => '2026-11-06T14:15:00+00:00', 'error_text' => ''],
], ['test@example.com', 'new-manager@example.com'], 'new-manager@example.com');
$assert($result['responsible_delivery_status'] === 'not_requested', 'no debe atribuirse a un responsable nuevo el envío a una dirección anterior');

$result = DeliveryStatusResolver::resolve($file, [
    ['id' => 20, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'department', 'status' => 'sent', 'recipients' => json_encode(['sent' => ['test@example.com', 'responsable@example.com'], 'failed' => []]), 'created_at' => '2026-11-06T14:20:00+00:00', 'error_text' => ''],
    ['id' => 21, 'department_file_id' => 17, 'output_revision' => 1, 'delivery_channel' => 'responsible', 'status' => 'failed', 'recipients' => json_encode(['sent' => [], 'failed' => ['responsable@example.com' => 'SMTP error']]), 'created_at' => '2026-11-06T14:25:00+00:00', 'error_text' => 'SMTP error'],
], ['test@example.com', 'responsable@example.com'], 'responsable@example.com');
$assert($result['responsible_delivery_status'] === 'failed', 'un reenvío exclusivo al responsable más reciente debe prevalecer sobre el lote anterior');

echo "OK: estados vivos, comparación por destinatario, canales separados, omisiones y revisiones de Excel. {$checks} comprobaciones.\n";
