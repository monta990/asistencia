<?php
declare(strict_types=1);

namespace ZkTimeNet\Services;

/**
 * Temporarily moves every artifact owned by a run out of its public storage name.
 * If the DB transaction fails, the caller can restore the staged paths; after a
 * successful DB deletion, purge() permanently removes them.
 */
final class RunArtifactDeletion
{
    /**
     * @param list<array{root:string,name:string,type:'directory'|'file'}> $locations
     * @return list<array{original:string,staged:string,type:'directory'|'file'}>
     */
    public static function stage(string $runId, array $locations): array
    {
        if (preg_match('/^[a-f0-9]{32}$/', $runId) !== 1) {
            throw new \InvalidArgumentException('El identificador de la ejecución no es válido.');
        }
        $staged = [];
        $seen = [];
        try {
            foreach ($locations as $location) {
                $root = realpath((string) ($location['root'] ?? ''));
                $name = (string) ($location['name'] ?? '');
                $type = (string) ($location['type'] ?? '');
                if ($root === false || !is_dir($root) || !in_array($type, ['directory', 'file'], true)) {
                    continue;
                }
                if ($name !== $runId && $name !== $runId . '.xlsx') {
                    throw new \RuntimeException('Se rechazó una ruta de almacenamiento que no pertenece a la ejecución.');
                }
                $original = $root . DIRECTORY_SEPARATOR . $name;
                if (isset($seen[$original]) || (!file_exists($original) && !is_link($original))) {
                    continue;
                }
                $seen[$original] = true;
                if (is_link($original)) {
                    throw new \RuntimeException('Se encontró un enlace simbólico en los archivos de la ejecución. No se eliminará por seguridad.');
                }
                $resolved = realpath($original);
                if ($resolved === false || dirname($resolved) !== $root
                    || ($type === 'directory' && !is_dir($resolved))
                    || ($type === 'file' && !is_file($resolved))) {
                    throw new \RuntimeException('No se pudo validar una ruta de almacenamiento de la ejecución.');
                }
                $suffix = bin2hex(random_bytes(6));
                $stagedPath = $root . DIRECTORY_SEPARATOR . '.zktimenet-deleting-' . $runId . '-' . $suffix;
                if (!rename($resolved, $stagedPath)) {
                    throw new \RuntimeException('No se pudo preparar el almacenamiento para eliminar la semana.');
                }
                $staged[] = ['original' => $resolved, 'staged' => $stagedPath, 'type' => $type];
            }
            return $staged;
        } catch (\Throwable $exception) {
            self::restore($staged);
            throw $exception;
        }
    }

    /** @param list<array{original:string,staged:string,type:'directory'|'file'}> $staged */
    public static function restore(array $staged): void
    {
        foreach (array_reverse($staged) as $item) {
            if ((file_exists($item['staged']) || is_link($item['staged'])) && !file_exists($item['original'])) {
                @rename($item['staged'], $item['original']);
            }
        }
    }

    /** @param list<array{original:string,staged:string,type:'directory'|'file'}> $staged */
    public static function purge(array $staged): bool
    {
        $success = true;
        foreach ($staged as $item) {
            if (!self::removeNode($item['staged'])) {
                $success = false;
            }
        }
        return $success;
    }

    private static function removeNode(string $path): bool
    {
        if (is_link($path) || is_file($path)) {
            return @unlink($path);
        }
        if (!is_dir($path)) {
            return true;
        }
        $success = true;
        try {
            foreach (new \FilesystemIterator($path, \FilesystemIterator::SKIP_DOTS) as $item) {
                if (!self::removeNode($item->getPathname())) {
                    $success = false;
                }
            }
        } catch (\Throwable) {
            return false;
        }
        return @rmdir($path) && $success;
    }
}
