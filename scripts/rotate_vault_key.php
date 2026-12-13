<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/src/Support/Autoloader.php';
\RunDef\Support\Autoloader::register(dirname(__DIR__));

$options = getopt('', ['old-key-file:', 'new-key-file:', 'apply', 'writers-stopped']);
if (!isset($options['old-key-file'], $options['new-key-file']) ||
    (isset($options['apply']) && !isset($options['writers-stopped']))) {
    fwrite(STDERR, "Uso: php8.2 scripts/rotate_vault_key.php --old-key-file=/ruta/privada --new-key-file=/ruta/privada [--apply --writers-stopped]\n");
    exit(2);
}
try {
    $old = \RunDef\Integration\PrivateKeyFile::read($options['old-key-file']);
    $new = \RunDef\Integration\PrivateKeyFile::read($options['new-key-file']);
    $db = new \RunDef\Core\Database\Database(require dirname(__DIR__).'/config/database.php');
    $result = (new \RunDef\Integration\VaultKeyRotation($db))->run($old, $new, isset($options['apply']));
    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, "Rotación no completada. Verifique archivos privados, claves, integridad y disponibilidad de la base; no se publica detalle sensible.\n");
    exit(1);
}
