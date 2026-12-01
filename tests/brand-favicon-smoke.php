<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ZkTimeNet\Services\BrandFavicon;

function brandFaviconCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zktime_brand_favicon_' . bin2hex(random_bytes(6));
if (!mkdir($directory, 0700, true)) {
    throw new RuntimeException('No se pudo crear el directorio privado de prueba.');
}
try {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAYAAAAf8/9hAAAAGUlEQVR4nGOQzDv1nxLMMGrAqAGjBgwXAwBDb1AfOPzNNAAAAABJRU5ErkJggg==', true);
    brandFaviconCheck(is_string($png) && strlen($png) > 0, 'No se pudo preparar el PNG de prueba.');

    $pngName = 'brand-favicon-' . str_repeat('a', 24) . '.png';
    file_put_contents($directory . DIRECTORY_SEPARATOR . $pngName, $png);
    $pngMetadata = ['filename' => $pngName, 'mime' => 'image/png', 'original_name' => 'favicon.png'];
    $pngResolved = BrandFavicon::resolve($pngMetadata, $directory);
    brandFaviconCheck(is_array($pngResolved) && $pngResolved['mime'] === 'image/png' && $pngResolved['width'] === 16 && $pngResolved['height'] === 16, 'Debe resolver un favicon PNG cuadrado dentro del directorio privado.');

    // ICO mínimo de prueba con una imagen PNG embebida de 16 × 16.
    $icoName = 'brand-favicon-' . str_repeat('b', 24) . '.ico';
    $icoHeader = pack('vvv', 0, 1, 1);
    $icoEntry = pack('CCCCvvVV', 16, 16, 0, 0, 1, 32, strlen($png), 22);
    file_put_contents($directory . DIRECTORY_SEPARATOR . $icoName, $icoHeader . $icoEntry . $png);
    $icoMetadata = ['filename' => $icoName, 'mime' => 'image/x-icon', 'original_name' => 'favicon.ico'];
    $icoResolved = BrandFavicon::resolve($icoMetadata, $directory);
    brandFaviconCheck(is_array($icoResolved) && $icoResolved['mime'] === 'image/x-icon' && $icoResolved['width'] === 16, 'Debe resolver un ICO estructuralmente válido con payload PNG.');

    brandFaviconCheck(BrandFavicon::resolve(['filename' => '../outside.png', 'mime' => 'image/png'], $directory) === null, 'No debe aceptar traversal.');
    brandFaviconCheck(BrandFavicon::resolve(['filename' => $pngName, 'mime' => 'image/svg+xml'], $directory) === null, 'No debe admitir SVG ni MIME no permitido.');
    brandFaviconCheck(BrandFavicon::resolve(['filename' => $pngName, 'mime' => 'image/x-icon'], $directory) === null, 'La extensión y el MIME deben coincidir.');
    brandFaviconCheck(BrandFavicon::resolve(['filename' => 'brand-favicon-' . str_repeat('c', 24) . '.png', 'mime' => 'image/png'], $directory) === null, 'No debe resolver archivos inexistentes.');

    $invalidName = 'brand-favicon-' . str_repeat('d', 24) . '.ico';
    file_put_contents($directory . DIRECTORY_SEPARATOR . $invalidName, 'not-an-icon');
    brandFaviconCheck(BrandFavicon::resolve(['filename' => $invalidName, 'mime' => 'image/x-icon'], $directory) === null, 'Debe rechazar ICO corruptos.');

    BrandFavicon::delete($pngMetadata, $directory);
    brandFaviconCheck(!is_file($directory . DIRECTORY_SEPARATOR . $pngName), 'Debe eliminar un favicon gestionado.');
} finally {
    foreach (glob($directory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($directory);
}

echo "OK: validación PNG/ICO, almacenamiento privado, MIME, traversal, integridad y eliminación de favicon.\n";
