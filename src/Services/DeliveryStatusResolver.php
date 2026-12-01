<?php
declare(strict_types=1);

namespace ZkTimeNet\Services;

/** Resuelve el estado visible contra la configuración vigente y la evidencia por destinatario del último SMTP. */
final class DeliveryStatusResolver
{
    /**
     * @param list<array<string,mixed>> $events Eventos del histórico.
     * @param list<string> $currentRecipients Destinatarios válidos consultados ahora desde SQLite.
     * @return array<string,mixed>
     */
    public static function resolve(array $file, array $events, array $currentRecipients, string $responsibleEmail): array
    {
        $fileId = (int) ($file['id'] ?? 0);
        $revision = max(1, (int) ($file['output_revision'] ?? 1));
        $latest = ['department' => null, 'responsible' => null];

        foreach ($events as $event) {
            if ((int) ($event['department_file_id'] ?? 0) !== $fileId
                || max(1, (int) ($event['output_revision'] ?? 1)) !== $revision) {
                continue;
            }
            $channel = (string) ($event['delivery_channel'] ?? 'department');
            if (!in_array($channel, ['department', 'responsible'], true)) {
                $channel = 'department';
            }
            $status = (string) ($event['status'] ?? '');
            // Los eventos omitidos documentan acciones, pero no son evidencia de intento SMTP.
            if (!in_array($status, ['sent', 'failed'], true)) {
                continue;
            }
            $current = $latest[$channel];
            if ($current === null || (int) ($event['id'] ?? 0) >= (int) ($current['id'] ?? 0)) {
                $latest[$channel] = $event;
            }
        }

        $enabled = (int) ($file['department_enabled'] ?? 0) === 1;
        $needsConfiguration = (int) ($file['needs_configuration'] ?? 0) === 1;
        $readiness = self::readiness($enabled, $needsConfiguration, $currentRecipients !== []);
        $responsibleEmail = strtolower(trim($responsibleEmail));
        $responsibleValid = filter_var($responsibleEmail, FILTER_VALIDATE_EMAIL) !== false;
        $responsibleReadiness = self::readiness($enabled, $needsConfiguration, $responsibleValid);

        $departmentEvent = $latest['department'];
        $responsibleEvent = $latest['responsible'];
        $departmentEvidence = self::evaluateEvent($departmentEvent, $currentRecipients, $enabled && !$needsConfiguration);
        $responsibleRecipients = $responsibleValid ? [$responsibleEmail] : [];

        // Compatibilidad: antes de registrar un evento independiente por canal, el envío
        // general ya incluía al responsable dentro de su lista real de destinatarios.
        // Si ese evento contiene evidencia SMTP para el responsable actual y es más nuevo
        // que su último evento exclusivo, se usa para reflejar correctamente el estado
        // histórico sin reenviar el correo ni inventar una entrega a otra dirección.
        $generalResponsibleEvidence = self::recipientEvidenceInEvent($departmentEvent, $responsibleEmail);
        if ($responsibleValid && $generalResponsibleEvidence !== null
            && ($responsibleEvent === null || (int) ($departmentEvent['id'] ?? 0) >= (int) ($responsibleEvent['id'] ?? 0))) {
            // Proyecta únicamente el resultado del responsable: el estado general del lote
            // puede ser failed por otro destinatario aunque este correo sí haya sido aceptado.
            $responsibleRecipientsEvidence = $generalResponsibleEvidence['status'] === 'sent'
                ? ['sent' => [$responsibleEmail], 'failed' => []]
                : ['sent' => [], 'failed' => [$responsibleEmail => $generalResponsibleEvidence['error']]];
            $responsibleEvent = array_replace($departmentEvent, [
                'status' => $generalResponsibleEvidence['status'],
                'error_text' => $generalResponsibleEvidence['error'],
                'recipients' => json_encode($responsibleRecipientsEvidence, JSON_UNESCAPED_UNICODE),
            ]);
        }
        $responsibleEvidence = self::evaluateEvent($responsibleEvent, $responsibleRecipients, $enabled && !$needsConfiguration);

        $departmentStatus = $departmentEvent !== null
            ? $departmentEvidence['status']
            : self::readinessStatus($readiness);
        $responsibleStatus = $responsibleEvent !== null
            ? $responsibleEvidence['status']
            : self::readinessStatus($responsibleReadiness);

        return [
            'effective_delivery_status' => $departmentStatus,
            'effective_delivery_error' => $departmentEvidence['error'],
            'effective_delivery_at' => $departmentEvent['created_at'] ?? null,
            'effective_delivery_event_id' => $departmentEvent !== null ? (int) ($departmentEvent['id'] ?? 0) : null,
            'current_delivery_readiness' => $readiness,
            'current_unsent_recipients' => $departmentEvidence['unsent'],
            'current_failed_recipients' => $departmentEvidence['failed'],
            'responsible_delivery_status' => $responsibleStatus,
            'responsible_delivery_error' => $responsibleEvidence['error'],
            'responsible_delivery_at' => $responsibleEvent['created_at'] ?? null,
            'responsible_delivery_event_id' => $responsibleEvent !== null ? (int) ($responsibleEvent['id'] ?? 0) : null,
            'current_responsible_readiness' => $responsibleReadiness,
            'responsible_unsent_recipients' => $responsibleEvidence['unsent'],
            'responsible_failed_recipients' => $responsibleEvidence['failed'],
            'general_delivery_attempted' => $departmentEvent !== null,
            'responsible_delivery_attempted' => $responsibleEvent !== null,
        ];
    }

    /**
     * Devuelve evidencia solo si la dirección exacta figura entre los aceptados o fallidos
     * de un evento. Los eventos antiguos sin lista por destinatario no permiten inferirla.
     * @return array{status:string,error:string}|null
     */
    private static function recipientEvidenceInEvent(?array $event, string $email): ?array
    {
        if ($event === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        $result = json_decode((string) ($event['recipients'] ?? ''), true);
        if (!is_array($result)) {
            return null;
        }
        $target = strtolower(trim($email));
        $sent = self::normalizeEmails(is_array($result['sent'] ?? null) ? $result['sent'] : []);
        if (in_array($target, $sent, true)) {
            return ['status' => 'sent', 'error' => ''];
        }
        $failed = is_array($result['failed'] ?? null) ? $result['failed'] : [];
        foreach ($failed as $failedEmail => $reason) {
            if (strtolower(trim((string) $failedEmail)) === $target) {
                return ['status' => 'failed', 'error' => is_scalar($reason) ? (string) $reason : (string) ($event['error_text'] ?? '')];
            }
        }
        return null;
    }

    /**
     * Comprueba la lista que se encuentra configurada hoy contra la evidencia SMTP más reciente.
     * Un envío anterior no se considera completo si hoy se agregaron direcciones que no recibieron
     * ese archivo. Los destinatarios que ya no están configurados no invalidan una entrega real.
     *
     * @param list<string> $currentRecipients
     * @return array{status:string,error:string,unsent:list<string>,failed:list<string>}
     */
    private static function evaluateEvent(?array $event, array $currentRecipients, bool $configurationAllowsDelivery): array
    {
        if ($event === null) {
            return ['status' => 'not_requested', 'error' => '', 'unsent' => [], 'failed' => []];
        }

        $storedStatus = (string) ($event['status'] ?? 'failed');
        // Si el catálogo está deshabilitado o pendiente de revisión, conserva el resultado
        // SMTP histórico; la condición actual se presenta por separado en readiness.
        if (!$configurationAllowsDelivery || $currentRecipients === []) {
            return ['status' => $storedStatus, 'error' => (string) ($event['error_text'] ?? ''), 'unsent' => [], 'failed' => []];
        }

        $result = json_decode((string) ($event['recipients'] ?? ''), true);
        if (!is_array($result)) {
            return ['status' => $storedStatus, 'error' => (string) ($event['error_text'] ?? ''), 'unsent' => [], 'failed' => []];
        }

        $sent = self::normalizeEmails(is_array($result['sent'] ?? null) ? $result['sent'] : []);
        $failedMap = is_array($result['failed'] ?? null) ? $result['failed'] : [];
        $failed = self::normalizeEmails(array_map('strval', array_keys($failedMap)));
        // Compatibilidad con eventos históricos cuya carga no incluía listas por destinatario.
        if ($sent === [] && $failed === []) {
            return ['status' => $storedStatus, 'error' => (string) ($event['error_text'] ?? ''), 'unsent' => [], 'failed' => []];
        }

        $current = self::normalizeEmails($currentRecipients);
        $sentLookup = array_fill_keys($sent, true);
        $failedLookup = array_fill_keys($failed, true);
        $unsent = [];
        $failedCurrent = [];
        foreach ($current as $email) {
            if (isset($failedLookup[$email])) {
                $failedCurrent[] = $email;
            } elseif (!isset($sentLookup[$email])) {
                $unsent[] = $email;
            }
        }

        if ($failedCurrent !== []) {
            return [
                'status' => 'failed',
                'error' => (string) ($event['error_text'] ?? ''),
                'unsent' => $unsent,
                'failed' => $failedCurrent,
            ];
        }
        if ($unsent !== []) {
            return ['status' => 'pending_recipients', 'error' => '', 'unsent' => $unsent, 'failed' => []];
        }
        return ['status' => 'sent', 'error' => '', 'unsent' => [], 'failed' => []];
    }

    /** @param list<string> $emails @return list<string> */
    private static function normalizeEmails(array $emails): array
    {
        $unique = [];
        foreach ($emails as $email) {
            $email = strtolower(trim((string) $email));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $unique[$email] = $email;
            }
        }
        return array_values($unique);
    }

    private static function readiness(bool $enabled, bool $needsConfiguration, bool $hasRecipients): string
    {
        if ($needsConfiguration) {
            return 'pending_configuration';
        }
        if (!$enabled) {
            return 'disabled';
        }
        return $hasRecipients ? 'ready' : 'no_recipients';
    }

    private static function readinessStatus(string $readiness): string
    {
        return match ($readiness) {
            'pending_configuration' => 'pending_configuration',
            'disabled' => 'disabled',
            'no_recipients' => 'no_recipients',
            default => 'not_requested',
        };
    }
}
