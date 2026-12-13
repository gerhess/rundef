<?php
declare(strict_types=1);

namespace RunDef\Support;

final class Autoloader
{
    public static function register(string $root): void
    {
        spl_autoload_register(static function (string $class) use ($root): void {
            $prefix = 'RunDef\\';
            if (strpos($class, $prefix) !== 0) return;
            $relative = substr($class, strlen($prefix));
            $file = $root . '/src/' . str_replace('\\', '/', $relative) . '.php';
            if (is_file($file)) require_once $file;
        });
    }
}

