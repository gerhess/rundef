<?php
declare(strict_types=1);

use RunDef\Core\Database\Database;
use RunDef\Support\Autoloader;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/src/Support/Autoloader.php';
Autoloader::register(dirname(__DIR__));
$dryRun = in_array('--dry-run', $argv, true);
$only = null;
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--dry-run') continue;
    if (strpos($argument, '--only=') === 0 && $only === null) {
        $only = substr($argument, 7);
        continue;
    }
    fwrite(STDERR, "Uso: php8.2 scripts/migrate.php [--dry-run] [--only=006_application_releases.sql]\n");
    exit(2);
}
$db = null;
$locked = false;
$exitCode = 0;
try {
    $app = require dirname(__DIR__).'/config/app.php';
    if (!date_default_timezone_set($app['timezone'])) throw new RuntimeException('Zona horaria inválida.');
    $config = require dirname(__DIR__).'/config/database.php';
    $db = new Database($config);
    $database = $db->fetchOne('SELECT DATABASE() AS name')['name'];
    echo 'Base: '.$database.'; ambiente: '.$app['environment']."\n";
    $files = glob(dirname(__DIR__).'/database/migrations/*.sql');
    sort($files, SORT_STRING);
    if ($only !== null && !in_array($only, array_map('basename', $files), true)) {
        throw new RuntimeException('Migración solicitada inexistente.');
    }
    $lock = 'rundef:migrate:'.substr(hash('sha256', $database), 0, 40);
    if (!$dryRun) {
        $row = $db->fetchOne('SELECT GET_LOCK(:name,10) AS acquired', ['name'=>$lock]);
        if ((int)$row['acquired'] !== 1) throw new RuntimeException('Ya hay otra migración en curso.');
        $locked = true;
    }
    $applied = array_column($db->fetchAll('SELECT migration FROM schema_migrations'), 'migration');
    $count = 0;
    foreach ($files as $file) {
        $name = basename($file);
        if (in_array($name, $applied, true)) continue;
        if ($only !== null && $name !== $only) {
            if (strcmp($name, $only) < 0) throw new RuntimeException('Falta aplicar primero '.$name.'.');
            continue;
        }
        echo ($dryRun ? 'Pendiente: ' : 'Aplicando: ').$name."\n";
        $count++;
        if ($dryRun) continue;
        // Same statement format as the existing installer; DDL commits in MySQL.
        $statements = preg_split('/;\s*(?:\r?\n|$)/', file_get_contents($file));
        foreach (array_filter(array_map('trim', $statements)) as $sql) $db->pdo()->exec($sql);
        $db->execute('INSERT INTO schema_migrations(migration,applied_at) VALUES(:migration,NOW())', ['migration'=>$name]);
    }
    if ($count === 0) echo "No hay migraciones pendientes para este alcance.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Migración interrumpida: '.$error->getMessage()."\n");
    $exitCode = 1;
} finally {
    if ($locked) $db->fetchOne('SELECT RELEASE_LOCK(:name)', ['name'=>$lock]);
}
exit($exitCode);
