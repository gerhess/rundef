<?php
$local = __DIR__ . '/local.php';
$overrides = is_file($local) ? require $local : [];
$env = static function (string $name, string $default = ''): string {
    $value = getenv('RUNDEF_' . $name);
    return $value !== false && $value !== '' ? $value : $default;
};
return array_merge([
    'host' => $env('DB_HOST', 'localhost'),
    'port' => (int)$env('DB_PORT', '3306'),
    'database' => $env('DB_NAME', 'rundef_testing'),
    'username' => $env('DB_USER', 'rundef'),
    'password' => $env('DB_PASSWORD'),
    'charset' => 'utf8mb4',
], is_array($overrides) ? $overrides : []);

