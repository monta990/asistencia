<?php
declare(strict_types=1);

namespace ZkTimeNet\Services;

use ZkTimeNet\Core\SecretVault;

/** Centraliza los valores válidos de seguridad PDF y resuelve secretos al generar. */
final class PdfSecuritySettings
{
    public const SETTING_KEY = 'pdf_security';

    /** @return array<string,bool|string> */
    public static function defaults(): array
    {
        return [
            'allow_printing' => true,
            'allow_high_resolution_printing' => true,
            'allow_copying' => true,
            'allow_modification' => false,
            'allow_annotations' => false,
            'allow_form_filling' => false,
            'allow_accessibility' => true,
            'allow_document_assembly' => false,
            'open_password_encrypted' => '',
        ];
    }

    /** @return array<string,bool|string> */
    public static function normalize(mixed $value): array
    {
        $source = is_array($value) ? $value : [];
        $defaults = self::defaults();
        $normalized = [];
        foreach ($defaults as $key => $default) {
            if ($key === 'open_password_encrypted') {
                $normalized[$key] = is_string($source[$key] ?? null) ? (string) $source[$key] : '';
                continue;
            }
            $normalized[$key] = ($source[$key] ?? $default) === true;
        }
        if (!$normalized['allow_printing']) {
            $normalized['allow_high_resolution_printing'] = false;
        }
        return $normalized;
    }

    /** @return array<string,bool|string> */
    public static function resolveForGeneration(mixed $value): array
    {
        $normalized = self::normalize($value);
        $encryptedPassword = (string) $normalized['open_password_encrypted'];
        unset($normalized['open_password_encrypted']);
        $normalized['open_password'] = $encryptedPassword !== '' ? SecretVault::decrypt($encryptedPassword) : '';
        return $normalized;
    }

    /** @param array<string,mixed> $post @return array<string,bool|string> */
    public static function fromPost(array $post, mixed $existing): array
    {
        $current = self::normalize($existing);
        $result = [
            'allow_printing' => self::postedBoolean($post, 'allow_printing'),
            'allow_high_resolution_printing' => self::postedBoolean($post, 'allow_high_resolution_printing'),
            'allow_copying' => self::postedBoolean($post, 'allow_copying'),
            'allow_modification' => self::postedBoolean($post, 'allow_modification'),
            'allow_annotations' => self::postedBoolean($post, 'allow_annotations'),
            'allow_form_filling' => self::postedBoolean($post, 'allow_form_filling'),
            'allow_accessibility' => self::postedBoolean($post, 'allow_accessibility'),
            'allow_document_assembly' => self::postedBoolean($post, 'allow_document_assembly'),
            'open_password_encrypted' => (string) $current['open_password_encrypted'],
        ];
        if (!$result['allow_printing']) {
            $result['allow_high_resolution_printing'] = false;
        }

        $newPassword = (string) ($post['open_password'] ?? '');
        $confirmation = (string) ($post['open_password_confirm'] ?? '');
        $clearPassword = self::postedBoolean($post, 'clear_open_password');
        if ($clearPassword && ($newPassword !== '' || $confirmation !== '')) {
            throw new \InvalidArgumentException('No puedes quitar la contraseña y establecer una nueva en el mismo guardado.');
        }
        if ($clearPassword) {
            $result['open_password_encrypted'] = '';
        } elseif ($newPassword !== '') {
            if (strlen($newPassword) < 8 || strlen($newPassword) > 127) {
                throw new \InvalidArgumentException('La contraseña de apertura debe tener entre 8 y 127 bytes UTF-8.');
            }
            if (preg_match('/[\x00-\x1F\x7F]/', $newPassword) === 1) {
                throw new \InvalidArgumentException('La contraseña de apertura no puede contener caracteres de control.');
            }
            if (!hash_equals($newPassword, $confirmation)) {
                throw new \InvalidArgumentException('La confirmación de la contraseña de apertura no coincide.');
            }
            $result['open_password_encrypted'] = SecretVault::encrypt($newPassword);
        } elseif ($confirmation !== '') {
            throw new \InvalidArgumentException('Escribe la nueva contraseña antes de confirmarla.');
        }

        return $result;
    }

    private static function postedBoolean(array $post, string $key): bool
    {
        return isset($post[$key]) && (string) $post[$key] === '1';
    }
}
