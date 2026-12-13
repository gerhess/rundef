<?php
declare(strict_types=1);

namespace RunDef\Integration;

use RuntimeException;

final class PrivateKeyFile
{
    public static function read(string $path): string
    {
        // Deployment-owned files only; never load an HTTP URL or follow a symlink.
        if ($path === '' || $path[0] !== '/' || realpath($path) !== $path || is_link($path) || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Archivo privado de clave no disponible.');
        }
        $stat = stat($path);
        // Allow owner and read-only group (e.g. root:www-data 0640), no others.
        if (!$stat || ($stat['mode'] & 0027) !== 0 || $stat['size'] < 1 || $stat['size'] > 4096) {
            throw new RuntimeException('Permisos o tamaño del archivo de clave inválidos.');
        }
        $value = trim((string)file_get_contents($path));
        if ($value === '') throw new RuntimeException('El archivo de clave está vacío.');
        return $value;
    }
}
