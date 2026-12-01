<?php
declare(strict_types=1);

namespace ZkTimeNet\Services;

/**
 * Valida y almacena el favicon fuera del DocumentRoot.
 * Solo acepta PNG e ICO raster; SVG y otros formatos activos quedan excluidos.
 */
final class BrandFavicon
{
    private const MAX_BYTES = 524_288;
    private const MAX_DIMENSION = 512;
    private const MAX_ICO_ENTRIES = 32;

    /** @return array{filename:string,mime:string,original_name:string,width:int,height:int} */
    public static function store(array $upload, string $privateDirectory): array
    {
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new \RuntimeException(match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El favicon supera el tamaño máximo de 512 KB.',
                UPLOAD_ERR_PARTIAL => 'La carga del favicon quedó incompleta.',
                UPLOAD_ERR_NO_FILE => 'Selecciona una imagen para el favicon.',
                UPLOAD_ERR_NO_TMP_DIR => 'PHP no tiene disponible su carpeta temporal de carga.',
                UPLOAD_ERR_CANT_WRITE => 'IIS no pudo guardar temporalmente el favicon.',
                default => 'No se pudo recibir el favicon.',
            });
        }

        $temporary = (string) ($upload['tmp_name'] ?? '');
        $size = $temporary !== '' && is_file($temporary) ? (int) filesize($temporary) : 0;
        if ($temporary === '' || !is_uploaded_file($temporary) || $size < 1 || $size > self::MAX_BYTES) {
            throw new \RuntimeException('El favicon no es válido o supera el máximo de 512 KB.');
        }

        $extension = strtolower(pathinfo((string) ($upload['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($extension, ['png', 'ico'], true)) {
            throw new \RuntimeException('Formato de favicon no permitido. Utiliza PNG o ICO; no se admite SVG.');
        }
        $image = self::inspect($temporary, $extension);
        if ($image === null) {
            throw new \RuntimeException('El archivo no contiene un favicon PNG o ICO válido.');
        }
        if (!is_dir($privateDirectory) || !is_writable($privateDirectory)) {
            throw new \RuntimeException('No se puede guardar el favicon en el directorio privado de datos.');
        }

        $filename = 'brand-favicon-' . bin2hex(random_bytes(12)) . '.' . $extension;
        $destination = rtrim($privateDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($temporary, $destination)) {
            throw new \RuntimeException('No se pudo guardar el favicon en el directorio privado.');
        }
        @chmod($destination, 0600);

        $originalName = basename((string) ($upload['name'] ?? 'favicon.' . $extension));
        $originalName = preg_replace('/[^\pL\pN._ -]/u', '_', $originalName) ?: 'favicon.' . $extension;

        return [
            'filename' => $filename,
            'mime' => $image['mime'],
            'original_name' => $originalName,
            'width' => $image['width'],
            'height' => $image['height'],
        ];
    }

    /** @return array{path:string,mime:string,filename:string,width:int,height:int}|null */
    public static function resolve(mixed $metadata, string $privateDirectory): ?array
    {
        if (!is_array($metadata)) {
            return null;
        }
        $filename = (string) ($metadata['filename'] ?? '');
        $mime = strtolower((string) ($metadata['mime'] ?? ''));
        if (preg_match('/^brand-favicon-[a-f0-9]{24}\.(png|ico)$/', $filename) !== 1
            || pathinfo($filename, PATHINFO_EXTENSION) !== (str_ends_with($filename, '.png') ? 'png' : 'ico')
            || !in_array($mime, ['image/png', 'image/x-icon'], true)
            || (($mime === 'image/png') !== str_ends_with($filename, '.png'))) {
            return null;
        }

        $root = realpath($privateDirectory);
        $path = realpath(rtrim($privateDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename);
        if ($root === false || $path === false || dirname($path) !== $root || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $size = (int) filesize($path);
        if ($size < 1 || $size > self::MAX_BYTES) {
            return null;
        }
        $image = self::inspect($path, pathinfo($filename, PATHINFO_EXTENSION));
        if ($image === null || $image['mime'] !== $mime) {
            return null;
        }

        return [
            'path' => $path,
            'mime' => $mime,
            'filename' => (string) ($metadata['original_name'] ?? 'favicon.' . pathinfo($filename, PATHINFO_EXTENSION)),
            'width' => $image['width'],
            'height' => $image['height'],
        ];
    }

    public static function delete(mixed $metadata, string $privateDirectory): void
    {
        $resolved = self::resolve($metadata, $privateDirectory);
        if ($resolved !== null) {
            @unlink($resolved['path']);
        }
    }

    /** @return array{mime:string,width:int,height:int}|null */
    private static function inspect(string $path, string $extension): ?array
    {
        if ($extension === 'png') {
            $image = @getimagesize($path);
            if (!is_array($image) || strtolower((string) ($image['mime'] ?? '')) !== 'image/png') {
                return null;
            }
            $width = (int) $image[0];
            $height = (int) $image[1];
            if (!self::validDimensions($width, $height)) {
                return null;
            }
            return ['mime' => 'image/png', 'width' => $width, 'height' => $height];
        }

        if ($extension !== 'ico') {
            return null;
        }
        $bytes = @file_get_contents($path);
        if (!is_string($bytes)) {
            return null;
        }
        $length = strlen($bytes);
        if ($length < 22 || $length > self::MAX_BYTES) {
            return null;
        }
        $header = unpack('vreserved/vtype/vcount', substr($bytes, 0, 6));
        if (!is_array($header) || $header['reserved'] !== 0 || $header['type'] !== 1
            || $header['count'] < 1 || $header['count'] > self::MAX_ICO_ENTRIES) {
            return null;
        }
        $directoryEnd = 6 + (16 * $header['count']);
        if ($directoryEnd > $length) {
            return null;
        }

        $best = null;
        for ($index = 0; $index < $header['count']; $index++) {
            $entryOffset = 6 + (16 * $index);
            $entry = unpack('Cwidth/Cheight/Ccolors/Creserved/vplanes/vbitcount/Vbytes/Voffset', substr($bytes, $entryOffset, 16));
            if (!is_array($entry) || $entry['reserved'] !== 0) {
                continue;
            }
            $width = $entry['width'] === 0 ? 256 : (int) $entry['width'];
            $height = $entry['height'] === 0 ? 256 : (int) $entry['height'];
            $payloadSize = (int) $entry['bytes'];
            $payloadOffset = (int) $entry['offset'];
            if (!self::validDimensions($width, $height) || $payloadSize < 8 || $payloadOffset < $directoryEnd
                || $payloadOffset + $payloadSize > $length) {
                continue;
            }
            $payload = substr($bytes, $payloadOffset, $payloadSize);
            $validPayload = false;
            if (str_starts_with($payload, "\x89PNG\r\n\x1a\n")) {
                $embedded = @getimagesizefromstring($payload);
                $validPayload = is_array($embedded)
                    && strtolower((string) ($embedded['mime'] ?? '')) === 'image/png'
                    && (int) $embedded[0] === $width
                    && (int) $embedded[1] === $height;
            } elseif (strlen($payload) >= 16) {
                $dib = unpack('VheaderSize/VdibWidth/VdibHeight/vplanes/vbitcount', substr($payload, 0, 16));
                if (is_array($dib) && $dib['headerSize'] >= 40 && $dib['headerSize'] <= $payloadSize
                    && $dib['dibWidth'] === $width && $dib['dibHeight'] > 0
                    && (int) floor($dib['dibHeight'] / 2) === $height
                    && $dib['planes'] === 1 && in_array($dib['bitcount'], [1, 2, 4, 8, 16, 24, 32], true)) {
                    $validPayload = true;
                }
            }
            if ($validPayload && ($best === null || ($width * $height) > ($best['width'] * $best['height']))) {
                $best = ['mime' => 'image/x-icon', 'width' => $width, 'height' => $height];
            }
        }
        return $best;
    }

    private static function validDimensions(int $width, int $height): bool
    {
        return $width >= 16 && $height >= 16 && $width <= self::MAX_DIMENSION && $height <= self::MAX_DIMENSION && $width === $height;
    }
}
