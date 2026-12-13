<?php
declare(strict_types=1);
require_once __DIR__.'/support/tenant_fixture.php';

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use RunDef\Knowledge\DefinitionRepository;
use RunDef\Support\Uuid;

$container = require dirname(__DIR__).'/bootstrap.php';
$db = $container->get('db');
$apps = $container->get('applications');
$app = $apps->create('http_release_'.bin2hex(random_bytes(4)), 'Release HTTP regression');
$repo = new DefinitionRepository($db, $app['id']);
$function = $repo->save(['namespace'=>'http','code'=>'value','type'=>'FUNCTION','name'=>'HTTP Value', 'payload'=>['expression'=>10]]);
$operatorId = Uuid::v4();
$operatorName = 'release_operator_'.bin2hex(random_bytes(4));
$operatorPassword = bin2hex(random_bytes(16));
$db->execute('INSERT INTO users(id,username,display_name,password_hash,active,created_at) VALUES(:id,:name,\'Release operator\',:password,1,NOW())',
    ['id'=>$operatorId,'name'=>$operatorName,'password'=>password_hash($operatorPassword, PASSWORD_DEFAULT)]);
    grantTestTenantMembership($db,$operatorId,$app['tenant_id']);
$temporary = sys_get_temp_dir().'/rundef-release-http-'.bin2hex(random_bytes(8));
mkdir($temporary, 0700);
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (!$socket) throw new RuntimeException('No se pudo reservar un puerto de pruebas.');
$address = stream_socket_get_name($socket, false);
fclose($socket);
$root = dirname(__DIR__);
$process = null;
$roleId = $permissionId = null;
$createdPermission = false;
$ok = $failed = 0;
$assert = static function (bool $condition, string $message = 'Aserción fallida'): void {
    if (!$condition) throw new RuntimeException($message);
};
$test = static function (string $name, callable $operation) use (&$ok, &$failed): void {
    try { $operation(); $ok++; echo "[OK] {$name}\n"; }
    catch (Throwable $error) { $failed++; echo "[FAIL] {$name}: {$error->getMessage()}\n"; }
};
$request = static function (string $client, string $method, string $path, ?array $body = null, ?string $csrf = null) use ($address, $temporary): array {
    $curl = curl_init('http://'.$address.$path);
    $headers = ['Accept: application/json'];
    if ($csrf !== null) $headers[] = 'X-CSRF-Token: '.$csrf;
    if ($body !== null) $headers[] = 'Content-Type: application/json';
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_CUSTOMREQUEST=>$method,
        CURLOPT_TIMEOUT=>10, CURLOPT_COOKIEJAR=>$temporary.'/'.$client.'.cookies',
        CURLOPT_COOKIEFILE=>$temporary.'/'.$client.'.cookies', CURLOPT_HTTPHEADER=>$headers]);
    if ($body !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
    $raw = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if ($raw === false) throw new RuntimeException('No se pudo consultar el servidor HTTP aislado.');
    try { $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
    catch (JsonException $error) {
        throw new RuntimeException("{$method} {$path} respondió HTTP {$status} sin JSON: ".substr($raw, 0, 500));
    }
    return [$status, $decoded];
};
try {
    $process = proc_open([PHP_BINARY,'-d','session.save_path='.$temporary,'-d','display_errors=0','-S',$address,'-t',$root,$root.'/index.php'],
        [0=>['pipe','r'],1=>['file',$temporary.'/server.log','a'],2=>['file',$temporary.'/server.log','a']],$pipes,$root,
        array_merge(getenv(), ['RUNDEF_BASE_URL'=>'/']));
    if (!is_resource($process)) throw new RuntimeException('No se pudo iniciar el servidor aislado.');
    fclose($pipes[0]);
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $connection = @stream_socket_client('tcp://'.$address, $errno, $error, 0.1);
        if ($connection) { fclose($connection); $ready = true; break; }
        usleep(20000);
    }
    $assert($ready, 'El servidor HTTP no inició.');
    $test('Releases exige autenticación HTTP', static function () use ($request, $assert): void {
        $assert($request('anonymous','GET','/api/releases')[0] === 401);
    });
    [$status, $login] = $request('admin','POST','/api/auth/login', ['username'=>'admin','password'=>getenv('RUNDEF_ADMIN_PASSWORD')]);
    $assert($status === 200, 'Falló el login administrativo aislado.');
    $csrf = $login['data']['csrf'];
    $assert($request('admin','POST','/api/applications/active',['id'=>$app['id']],$csrf)[0] === 200);
    [$status, $prepared] = $request('admin','POST','/api/releases',['label'=>'Versión HTTP'],$csrf);
    $assert($status === 200, json_encode($prepared));
    $release = $prepared['data'];
    $function['payload']['expression'] = 20;
    $test('Guardar un borrador por HTTP no activa el release preparado', static function () use ($request,$function,$csrf,$assert): void {
        $assert($request('admin','POST','/api/designer/definition',$function,$csrf)[0] === 200);
        $assert($request('admin','GET','/api/releases')[1]['data']['binding']['generation'] === 0);
    });
    $test('Activación rechaza ausencia de CSRF y digest distinto', static function () use ($request,$release,$csrf,$assert): void {
        $path = '/api/releases/'.$release['id'].'/activate';
        $assert($request('admin','POST',$path,['digest'=>$release['digest'],'expected_generation'=>0])[0] === 419);
        $assert($request('admin','POST',$path,['digest'=>str_repeat('0',64),'expected_generation'=>0],$csrf)[0] === 409);
    });
    $test('Activar por HTTP separa lecturas de runtime y diseñador', static function () use ($request,$release,$csrf,$assert): void {
        $assert($request('admin','POST','/api/releases/'.$release['id'].'/activate',
            ['digest'=>$release['digest'],'expected_generation'=>0],$csrf)[0] === 200);
        $assert($request('admin','GET','/api/runtime/definition/http.value')[1]['data']['payload']['expression'] === 10);
        $assert($request('admin','GET','/api/designer/definition/http.value')[1]['data']['payload']['expression'] === 20);
        $assert($request('admin','POST','/api/runtime/function/http.value',[],$csrf)[1]['data'] === 10);
        $assert($request('admin','GET','/api/runtime/catalog')[1]['data']['definitions'][0]['payload']['expression'] === 10);
        $assert($request('admin','GET','/api/designer/catalog')[1]['data']['definitions'][0]['payload']['expression'] === 20);
    });
    $test('Publicar una definición individual no cambia un release activo', static function () use ($request,$function,$csrf,$assert): void {
        $assert($request('admin','POST','/api/designer/publish/'.$function['id'],[],$csrf)[0] === 200);
        $assert($request('admin','POST','/api/runtime/function/http.value',[],$csrf)[1]['data'] === 10);
    });
    [$status, $login] = $request('operator','POST','/api/auth/login',['username'=>$operatorName,'password'=>$operatorPassword]);
    $assert($status === 200);
    $operatorCsrf = $login['data']['csrf'];
    $assert($request('operator','POST','/api/applications/active',['id'=>$app['id']],$operatorCsrf)[0] === 200);
    $test('Una sesión válida no permite publicar sin permiso', static function () use ($request,$release,$operatorCsrf,$assert): void {
        $assert($request('operator','GET','/api/releases')[0] === 403);
        $assert($request('operator','POST','/api/releases/'.$release['id'].'/activate',
            ['digest'=>$release['digest'],'expected_generation'=>1,'roles'=>['ADMIN']],$operatorCsrf)[0] === 403);
    });
    $roleId = Uuid::v4();
    $db->execute('INSERT INTO roles(id,code,name) VALUES(:id,:code,\'Release operator test\')', ['id'=>$roleId,'code'=>'RELEASE_TEST_'.bin2hex(random_bytes(4))]);
    $permission = $db->fetchOne("SELECT id FROM permissions WHERE code='applications.releases.manage'");
    $permissionId = $permission['id'] ?? Uuid::v4();
    if (!$permission) {
        $createdPermission = true;
        $db->execute('INSERT INTO permissions(id,code,name) VALUES(:id,\'applications.releases.manage\',\'Manage releases\')',['id'=>$permissionId]);
    }
    $db->execute('INSERT INTO role_permissions(role_id,permission_id) VALUES(:role,:permission)',['role'=>$roleId,'permission'=>$permissionId]);
    $db->execute('INSERT INTO user_roles(user_id,role_id) VALUES(:user,:role)',['user'=>$operatorId,'role'=>$roleId]);
    $test('Permiso explícito habilita revisión sin requerir rol administrador', static function () use ($request,$assert): void {
        $assert($request('operator','GET','/api/releases')[0] === 200);
    });
    $test('Deshabilitar cuenta o revocar permiso invalida la sesión para publicar', static function () use ($request,$db,$operatorId,$roleId,$operatorName,$operatorPassword,$assert): void {
        $db->execute('UPDATE users SET active=0 WHERE id=:id',['id'=>$operatorId]);
        $assert($request('operator','GET','/api/releases')[0] === 401);
        $db->execute('UPDATE users SET active=1 WHERE id=:id',['id'=>$operatorId]);
        $assert($request('operator','POST','/api/auth/login',['username'=>$operatorName,'password'=>$operatorPassword])[0] === 200);
        $db->execute('DELETE FROM user_roles WHERE user_id=:user AND role_id=:role',['user'=>$operatorId,'role'=>$roleId]);
        $assert($request('operator','GET','/api/releases')[0] === 403);
    });
} finally {
    if (is_resource($process)) { proc_terminate($process); proc_close($process); }
    $log = is_file($temporary.'/server.log') ? file_get_contents($temporary.'/server.log') : '';
    if (preg_match('/PHP (?:Warning|Deprecated|Fatal error)/', $log)) {
        $failed++;
        echo "[FAIL] Diagnóstico del servidor HTTP aislado: {$log}\n";
    }
    foreach (glob($temporary.'/*') as $file) unlink($file);
    rmdir($temporary);
    $db->execute('DELETE FROM user_roles WHERE user_id=:id',['id'=>$operatorId]);
    if ($roleId) {
        $db->execute('DELETE FROM role_permissions WHERE role_id=:id',['id'=>$roleId]);
        $db->execute('DELETE FROM roles WHERE id=:id',['id'=>$roleId]);
    }
    if ($createdPermission) $db->execute('DELETE FROM permissions WHERE id=:id',['id'=>$permissionId]);
    $db->execute('DELETE FROM users WHERE id=:id',['id'=>$operatorId]);
    $apps->delete($app['id']);
}
echo "Resultado: {$ok} OK, {$failed} fallidas\n";
exit($failed ? 1 : 0);
