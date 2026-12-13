<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__);
$localConfig = $root . '/config/local.php';
function installEnv(string $name, string $default = ''): string
{
    $value = getenv('RUNDEF_' . $name);
    return $value !== false && $value !== '' ? $value : $default;
}

$nonInteractive = in_array('--no-interaction', $argv, true) || installEnv('NON_INTERACTIVE') === '1';

function installPrompt(string $label, string $default = ''): string
{
    $suffix = $default !== '' ? " [{$default}]" : '';
    $value = readline("{$label}{$suffix}: ");
    $value = trim($value);
    return $value !== '' ? $value : $default;
}

function installPassword(string $label = 'Contraseña de base de datos'): string
{
    if (function_exists('shell_exec')) shell_exec('stty -echo');
    $value = readline($label . ': ');
    if (function_exists('shell_exec')) shell_exec('stty echo');
    echo PHP_EOL;
    return trim($value);
}

if (!is_file($localConfig)) {
    $defaults = [
        'host' => installEnv('DB_HOST', 'localhost'),
        'port' => (int)installEnv('DB_PORT', '3306'),
        'database' => installEnv('DB_NAME', 'rundef'),
        'username' => installEnv('DB_USER', 'rundef'),
        'password' => installEnv('DB_PASSWORD'),
    ];
    if ($nonInteractive) {
        $dbConfig = $defaults;
    } else {
        echo "Configuración inicial de RunDef\n";
        echo "Los datos se guardarán en config/local.php (excluido del repositorio).\n\n";
        $dbConfig = [
            'host' => installPrompt('Host MySQL', $defaults['host']),
            'port' => (int)installPrompt('Puerto MySQL', (string)$defaults['port']),
            'database' => installPrompt('Base de datos', $defaults['database']),
            'username' => installPrompt('Usuario MySQL', $defaults['username']),
            'password' => $defaults['password'] !== '' ? $defaults['password'] : installPassword(),
        ];
    }
    $config = "<?php\nreturn " . var_export($dbConfig, true) . ";\n";
    if (file_put_contents($localConfig, $config, LOCK_EX) === false) throw new RuntimeException('No se pudo crear config/local.php.');
    chmod($localConfig, 0600);
    echo "Configuración guardada en config/local.php.\n";
}

require_once $root . '/src/Support/Autoloader.php';
RunDef\Support\Autoloader::register($root);
$config = require $root . '/config/database.php';
$serverConfig = $config;
$database = $serverConfig['database'];
$serverConfig['database'] = 'information_schema';
$server = new RunDef\Core\Database\Database($serverConfig);
$quoted = '`' . str_replace('`', '``', $database) . '`';
try {
    $server->pdo()->exec("CREATE DATABASE IF NOT EXISTS {$quoted} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (PDOException $e) {
    // A database-level user may not have the global CREATE privilege. It can
    // still install into a database that an administrator created beforehand.
}
$db = new RunDef\Core\Database\Database($config);

$initial = file_get_contents($root . '/database/migrations/001_initial.sql');
foreach (array_filter(array_map('trim', preg_split('/;\s*(?:\r?\n|$)/', $initial))) as $sql) $db->pdo()->exec($sql);
$db->execute("INSERT IGNORE INTO schema_migrations(migration,applied_at) VALUES('001_initial.sql',NOW())");
$migrationFiles = glob($root . '/database/migrations/*.sql'); sort($migrationFiles);
foreach ($migrationFiles as $migrationFile) {
    $migrationName = basename($migrationFile);
    if ($migrationName === '001_initial.sql' || $db->fetchOne('SELECT migration FROM schema_migrations WHERE migration=:migration', ['migration' => $migrationName])) continue;
    $migration = file_get_contents($migrationFile);
    foreach (array_filter(array_map('trim', preg_split('/;\s*(?:\r?\n|$)/', $migration))) as $sql) $db->pdo()->exec($sql);
    $db->execute('INSERT INTO schema_migrations(migration,applied_at) VALUES(:migration,NOW())', ['migration' => $migrationName]);
}

$workspace = ['id' => '11111111-1111-4111-8111-111111111111', 'code' => 'workspace', 'name' => 'RunDef Studio'];
$db->execute('INSERT INTO applications(id,code,name,tenant_id,created_at) VALUES(:id,:code,:name,\'default\',:now) ON DUPLICATE KEY UPDATE id=VALUES(id)', ['id' => $workspace['id'], 'code' => $workspace['code'], 'name' => $workspace['name'], 'now' => date('Y-m-d H:i:s')]);
$admin = $db->fetchOne("SELECT id FROM users WHERE username='admin'");
if (!$admin) {
    $adminPassword = installEnv('ADMIN_PASSWORD');
    if ($adminPassword === '' && $nonInteractive) {
        throw new RuntimeException('Definí RUNDEF_ADMIN_PASSWORD para crear el usuario admin en una instalación no interactiva.');
    }
    if ($adminPassword === '') $adminPassword = installPassword('Contraseña inicial del usuario admin');
    if (strlen($adminPassword) < 12) throw new RuntimeException('La contraseña inicial del usuario admin debe tener al menos 12 caracteres.');
    $db->execute('INSERT INTO users(id,username,display_name,password_hash,active,created_at) VALUES(:id,\'admin\',\'Administrador\',:password,1,:now)', ['id' => RunDef\Support\Uuid::v4(), 'password' => password_hash($adminPassword, PASSWORD_DEFAULT), 'now' => date('Y-m-d H:i:s')]);
}
echo "RunDef instalado en {$database}.\n";
