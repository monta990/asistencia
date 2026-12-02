<?php
declare(strict_types=1);
require dirname(__DIR__) . '/vendor/autoload.php';
use ZkTimeNet\Services\PdfSecuritySettings;
function pdfSettingsAssert(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
$defaults = PdfSecuritySettings::defaults();
pdfSettingsAssert(($defaults['allow_copying'] ?? false) === true, 'copying must be enabled by default');
pdfSettingsAssert(($defaults['allow_accessibility'] ?? false) === true, 'accessibility must be enabled by default');
pdfSettingsAssert(($defaults['allow_modification'] ?? true) === false, 'editing must be disabled by default');
$normalized = PdfSecuritySettings::normalize(['allow_printing' => false, 'allow_high_resolution_printing' => true, 'allow_copying' => true]);
pdfSettingsAssert(($normalized['allow_high_resolution_printing'] ?? true) === false, 'high resolution printing must be disabled when printing is off');
$post = [
 'allow_printing'=>'1','allow_high_resolution_printing'=>'1','allow_copying'=>'1',
 'allow_modification'=>'0','allow_annotations'=>'0','allow_form_filling'=>'0',
 'allow_accessibility'=>'1','allow_document_assembly'=>'0'
];
$saved = PdfSecuritySettings::fromPost($post, $defaults);
pdfSettingsAssert(($saved['allow_copying'] ?? false) === true, 'posted copy permission must be retained');
pdfSettingsAssert(($saved['open_password_encrypted'] ?? 'x') === '', 'an empty password must remain unset');
$throws = false;
try { PdfSecuritySettings::fromPost($post + ['open_password'=>'a-password','open_password_confirm'=>'different'], $defaults); } catch (InvalidArgumentException) { $throws = true; }
pdfSettingsAssert($throws, 'password confirmation mismatch must be rejected');
echo "pdf-security-settings-smoke: OK\n";
