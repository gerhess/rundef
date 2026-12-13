<?php
declare(strict_types=1);
require_once __DIR__.'/support/tenant_fixture.php';

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use RunDef\Core\Security\AuthorizationException;
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\ExecutionContext;
use RunDef\Support\Uuid;

require __DIR__.'/support/HttpTestServer.php';
$container = require dirname(__DIR__).'/bootstrap.php';
$db = $container->get('db'); $apps = $container->get('applications');
$app = $apps->create('auth_'.bin2hex(random_bytes(5)),'Authorization regression');
$legacy = $apps->create('auth_legacy_'.bin2hex(random_bytes(4)),'Legacy authorization regression');
$repo = new DefinitionRepository($db,$app['id']);
$factory = $container->get('runtime_factory'); $auth = $container->get('auth');
$actor = $db->fetchOne("SELECT id,username FROM users WHERE username='admin'");
$users = $roles = $createdPermissions = [];
$password = bin2hex(random_bytes(18));
$server = null; $ok = $failed = 0;
$assert = static function (bool $condition,string $message='Aserción fallida'): void {
    if (!$condition) throw new RuntimeException($message);
};
$test = static function (string $name,callable $operation) use (&$ok,&$failed): void {
    try { $operation(); $ok++; echo "[OK] {$name}\n"; }
    catch (Throwable $error) { $failed++; echo "[FAIL] {$name}: {$error->getMessage()}\n"; }
};
$deny = static function (callable $operation) use ($assert): void {
    $denied = false;
    try { $operation(); } catch (AuthorizationException $error) { $denied = true; }
    $assert($denied,'La operación no fue denegada por autorización.');
};
$setGrants = static function (string $name,array $permissions) use ($db,&$users,&$createdPermissions): void {
    $role = $users[$name]['role'];
    $db->execute('DELETE FROM role_permissions WHERE role_id=:role',['role'=>$role]);
    foreach ($permissions as $code) {
        $permission = $db->fetchOne('SELECT id FROM permissions WHERE code=:code',['code'=>$code]);
        if (!$permission) {
            $permission = ['id'=>Uuid::v4()]; $createdPermissions[] = $permission['id'];
            $db->execute('INSERT INTO permissions(id,code,name) VALUES(:id,:code,:name)',['id'=>$permission['id'],'code'=>$code,'name'=>$code]);
        }
        $db->execute('INSERT INTO role_permissions(role_id,permission_id) VALUES(:role,:permission)',['role'=>$role,'permission'=>$permission['id']]);
    }
};
try {
    foreach (['operator','designer'] as $name) {
        $id = Uuid::v4(); $username = 'auth_'.$name.'_'.bin2hex(random_bytes(4)); $role = Uuid::v4();
        $db->execute('INSERT INTO users(id,username,display_name,password_hash,active,created_at) VALUES(:id,:username,:name,:password,1,NOW())',
            ['id'=>$id,'username'=>$username,'name'=>$name,'password'=>password_hash($password,PASSWORD_DEFAULT)]);
    grantTestTenantMembership($db,$id,$app['tenant_id']);
        $db->execute('INSERT INTO roles(id,code,name) VALUES(:id,:code,:name)', ['id'=>$role,'code'=>'AUTH_TEST_'.bin2hex(random_bytes(5)),'name'=>$name]);
        $db->execute('INSERT INTO user_roles(user_id,role_id) VALUES(:user,:role)',['user'=>$id,'role'=>$role]);
        $roles[] = $role; $users[$name] = ['id'=>$id,'username'=>$username,'role'=>$role];
    }
    $designerRole = $db->fetchOne("SELECT id FROM roles WHERE code='DESIGNER'");
    if (!$designerRole) {
        $designerRole = ['id'=>Uuid::v4()]; $roles[] = $designerRole['id'];
        $db->execute("INSERT INTO roles(id,code,name) VALUES(:id,'DESIGNER','Designer')",['id'=>$designerRole['id']]);
    }
    $db->execute('INSERT INTO user_roles(user_id,role_id) VALUES(:user,:role)',['user'=>$users['designer']['id'],'role'=>$designerRole['id']]);
    foreach (['item','secret'] as $code) $repo->save(['namespace'=>'secure','code'=>$code,'type'=>'ENTITY','name'=>$code,
        'payload'=>['attributes'=>[['code'=>'label','name'=>'Label','data_type'=>'STRING','required'=>true]]]]);
    $value = $repo->save(['namespace'=>'secure','code'=>'value','type'=>'FUNCTION','name'=>'Value','payload'=>['cacheable'=>true,'expression'=>42]]);
    $repo->save(['namespace'=>'secure','code'=>'allow','type'=>'RULE','name'=>'Allow','payload'=>['when'=>true,'then'=>true,'else'=>false]]);
    $repo->save(['namespace'=>'secure','code'=>'items','type'=>'QUERY','name'=>'Items','payload'=>['source'=>'secure.item']]);
    $repo->save(['namespace'=>'secure','code'=>'noop','type'=>'PROCESS','name'=>'Noop','payload'=>['steps'=>[['type'=>'RETURN','value'=>'done']]]]);
    $repo->save(['namespace'=>'secure','code'=>'parent','type'=>'PROCESS','name'=>'Parent','payload'=>['steps'=>[['type'=>'EXECUTE_PROCESS','process'=>'secure.noop']]]]);
    $repo->save(['namespace'=>'secure','code'=>'create','type'=>'PROCESS','name'=>'Create','payload'=>['steps'=>[
        ['type'=>'CREATE_ENTITY','entity'=>'secure.item','data'=>['label'=>'from process'],'result_variable'=>'record'],
        ['type'=>'RETURN','value'=>['type'=>'VARIABLE','name'=>'record']]]]]);
    $repo->save(['namespace'=>'secure','code'=>'hidden_write','type'=>'PROCESS','name'=>'Hidden write','payload'=>['steps'=>[
        ['type'=>'SET_VARIABLE','name'=>'permissions','value'=>['runtime.data.write']],
        ['type'=>'TRY','steps'=>[['type'=>'CREATE_ENTITY','entity'=>'secure.secret','data'=>['label'=>'forbidden']]],
            'catch_steps'=>[['type'=>'RETURN','value'=>'caught']]]]]]);
    $repo->save(['namespace'=>'secure','code'=>'connector','type'=>'CONNECTOR','name'=>'Connector','payload'=>[
        'protocol'=>'REST','base_url'=>'https://example.test','operations'=>[['code'=>'send','path'=>'/send','mode'=>'ASYNC']]]]);
    $repo->save(['namespace'=>'secure','code'=>'outbound','type'=>'PROCESS','name'=>'Outbound','payload'=>['steps'=>[
        ['type'=>'INVOKE_CONNECTOR','connector'=>'secure.connector','operation'=>'send','inputs'=>[]]]]]);
    $repo->save(['namespace'=>'secure','code'=>'endpoint','type'=>'API_ENDPOINT','name'=>'Scoped endpoint','payload'=>[
        'path'=>'/secure-scope','method'=>'POST','mode'=>'ASYNC','formats'=>['JSON'],'required_scopes'=>['orders.write'],
        'authentication'=>['strategy'=>'BASIC','identity'=>'auth_test_client'],
        'dispatch'=>['type'=>'PROCESS','reference'=>'secure.create']]]);
    $runtime = $factory->build($app['id']);
    $runtime['integrations']->createIdentity('auth_test_client','Fixture','BASIC','fixture-secret',[],[]);
    $record = $runtime['data']->create('secure.item',['label'=>'first'],ExecutionContext::system());
    $runtime['data']->create('secure.secret',['label'=>'private'],ExecutionContext::system());
    $legacyRepo = new DefinitionRepository($db,$legacy['id']);
    $legacyValue = $legacyRepo->save(['namespace'=>'secure','code'=>'value','type'=>'FUNCTION','name'=>'Legacy value','payload'=>['expression'=>5]]);
    $legacyRepo->save(['namespace'=>'secure','code'=>'item','type'=>'ENTITY','name'=>'Other item','payload'=>['attributes'=>[['code'=>'label','name'=>'Label','data_type'=>'STRING']]]]);
    $server = new HttpTestServer();
    $tokens = [];
    foreach (['admin'=>['username'=>'admin','password'=>getenv('RUNDEF_ADMIN_PASSWORD')],
        'operator'=>['username'=>$users['operator']['username'],'password'=>$password],
        'designer'=>['username'=>$users['designer']['username'],'password'=>$password]] as $name=>$credentials) {
        [$status,$response] = $server->request($name,'POST','/api/auth/login',$credentials);
        $assert($status===200,'Falló el login de '.$name); $tokens[$name] = $response['data']['csrf'];
        $assert($server->request($name,'POST','/api/applications/active',['id'=>$app['id']],$tokens[$name])[0]===200);
    }
    $request = static fn(string $method,string $path,?array $body=null) => $server->request('operator',$method,$path,$body,$tokens['operator']);
    $context = static fn(array $extra=[]) => new ExecutionContext(array_merge([
        'application_id'=>$app['id'],'environment'=>'testing','tenant'=>'default','user'=>['id'=>$users['operator']['id']]],$extra));

    $test('Sesión válida sin grants no puede administrar ni aprobar', static function () use ($request,$app,$value,$assert): void {
        $cases = [
            ['POST','/api/applications',['code'=>'must_not_exist','name'=>'Denied']],
            ['DELETE','/api/applications/'.$app['id'],['confirm_code'=>$app['code']]],
            ['POST','/api/designer/definition',$value],['POST','/api/designer/publish/'.$value['id'],[]],
            ['GET','/api/designer/catalog',null],['GET','/api/runtime/catalog',null],
            ['GET','/api/integrations/secrets',null],['POST','/api/integrations/secrets',['code'=>'denied','value'=>'never stored']],
            ['GET','/api/integrations/identities',null],['POST','/api/integrations/identities',[]],
            ['GET','/api/integrations/messages',null],['POST','/api/integrations/worker',[]],
            ['POST','/api/integrations/messages/missing/requeue',[]],['GET','/api/integrations/openapi',null],
            ['POST','/api/releases',['label'=>'Denied']],['GET','/api/agent/v1/review/proposals',null],
            ['GET','/api/assistant/capability-requests',null],['POST','/api/assistant/provider',['provider'=>'api']],
            ['POST','/api/assistant/chat',['messages'=>[]]],
        ];
        foreach ($cases as [$method,$path,$body]) $assert($request($method,$path,$body)[0]===403,$method.' '.$path.' no fue denegado.');
    });
    $test('Sin grants no hay lectura, escritura o ejecución por rutas alternativas', static function () use ($request,$record,$assert): void {
        foreach ([['GET','/api/runtime/data/secure.item',null],['GET','/api/runtime/data/secure.item/'.$record['id'],null],
            ['POST','/api/runtime/data/secure.item',['label'=>'denied']],['PUT','/api/runtime/data/secure.item/'.$record['id'],['label'=>'denied']],
            ['DELETE','/api/runtime/data/secure.item/'.$record['id'],null],['POST','/api/runtime/function/secure.value',[]],
            ['POST','/api/runtime/rule/secure.allow',[]],['POST','/api/runtime/query/secure.items',[]],
            ['POST','/api/runtime/process/secure.noop',['user'=>['username'=>'admin'],'permissions'=>['runtime.data.write'],'system'=>true]],
            ['POST','/api/assistant/apply-record-plan',['proposal'=>['operation'=>'ENTITY_RECORD_PLAN','entity'=>'secure.item','actions'=>[['action'=>'create','ref'=>'x','data'=>['label'=>'denied']]]]]]] as [$method,$path,$body]) {
            $assert($request($method,$path,$body)[0]===403,$path.' no fue denegado.');
        }
    });
    $test('Roles e indicadores de sistema recibidos como datos no conceden autoridad', static function () use ($context,$runtime,$deny,$auth,$users,$assert): void {
        $fake = $context(['system'=>true,'endpoint'=>true,'roles'=>['ADMIN'],'permissions'=>['runtime.data.write'],
            'user'=>['id'=>$users['operator']['id'],'username'=>'admin','roles'=>['ADMIN']]]);
        $deny(static fn() => $runtime['data']->create('secure.item',['label'=>'denied'],$fake));
        $assert(!$auth->can('definitions.publish',$fake->get('user')));
    });
    $test('La autoridad de endpoint no administra plataforma ni acepta scopes mal formados', static function () use ($runtime,$app,$deny): void {
        $context = ExecutionContext::endpoint(['application_id'=>$app['id'],'environment'=>'testing','tenant'=>'default',
            'integration'=>['principal'=>['auth_type'=>'NONE','code'=>'anonymous']]]);
        $deny(static fn() => $runtime['runtime_authorization']->assert('definitions.publish',$context,'secure.value'));
        $invalid = ExecutionContext::endpoint(['application_id'=>$app['id'],'environment'=>'testing','tenant'=>'default',
            'integration'=>['principal'=>['auth_type'=>'NONE','code'=>'anonymous'],'required_scopes'=>'orders.write']]);
        $deny(static fn() => $runtime['processes']->execute('secure.noop',[],$invalid));
    });
    $test('Diseñador sin publicar no puede editar el runtime compatible', static function () use ($server,$tokens,$legacy,$app,$legacyValue,$assert,$legacyRepo): void {
        $server->request('designer','POST','/api/applications/active',['id'=>$legacy['id']],$tokens['designer']);
        $legacyValue['payload']['expression'] = 99;
        $assert($server->request('designer','POST','/api/designer/definition',$legacyValue,$tokens['designer'])[0]===403);
        $assert($legacyRepo->require('secure.value')['payload']['expression']===5);
        $server->request('designer','POST','/api/applications/active',['id'=>$app['id']],$tokens['designer']);
    });
    $release = $container->get('releases')->prepare($app['id'],'testing','Authorization fixture',$actor);
    $container->get('releases')->activate($app['id'],'testing',$release['id'],$release['digest'],0,$actor);
    $runtime = $factory->build($app['id']);
    $test('Diseñador edita y valida borradores con release, sin publicarlos', static function () use ($server,$tokens,$value,$repo,$assert): void {
        $value['payload']['expression'] = 43; $value['status'] = 'PUBLISHED';
        $assert($server->request('designer','POST','/api/designer/definition',$value,$tokens['designer'])[0]===200);
        $assert($repo->require('secure.value')['status']==='DRAFT');
        $assert($server->request('designer','POST','/api/designer/validate/'.$value['id'],[],$tokens['designer'])[0]===200);
        $assert($server->request('designer','POST','/api/designer/publish/'.$value['id'],[],$tokens['designer'])[0]===403);
        $assert($server->request('designer','GET','/api/integrations/secrets')[0]===403);
        $assert($server->request('designer','GET','/api/runtime/data/secure.item')[0]===403);
    });
    $test('Publicación requiere grant adicional y su revocación es inmediata', static function () use ($setGrants,$server,$tokens,$value,$assert): void {
        $setGrants('designer',['definitions.publish']);
        $assert($server->request('designer','POST','/api/designer/publish/'.$value['id'],[],$tokens['designer'])[0]===200);
        $setGrants('designer',[]);
        $assert($server->request('designer','POST','/api/designer/publish/'.$value['id'],[],$tokens['designer'])[0]===403);
    });
    $test('Lectura por recurso no habilita otras entidades ni escritura', static function () use ($setGrants,$request,$assert): void {
        $setGrants('operator',['runtime.data.read:secure.item']);
        $assert($request('GET','/api/runtime/data/secure.item')[0]===200);
        $assert($request('GET','/api/runtime/data/secure.secret')[0]===403);
        $assert($request('POST','/api/runtime/data/secure.item',['label'=>'denied'])[0]===403);
    });
    $test('Una consulta requiere también acceso a su fuente', static function () use ($setGrants,$request,$assert): void {
        $setGrants('operator',['runtime.query.execute:secure.items']);
        $assert($request('POST','/api/runtime/query/secure.items',[])[0]===403);
        $setGrants('operator',['runtime.query.execute:secure.items','runtime.data.read:secure.item']);
        $assert($request('POST','/api/runtime/query/secure.items',[])[0]===200);
    });
    $test('Actualizar no devuelve datos existentes sin permiso de lectura', static function () use ($setGrants,$request,$record,$assert): void {
        $setGrants('operator',['runtime.data.update:secure.item']);
        $assert($request('PUT','/api/runtime/data/secure.item/'.$record['id'],['label'=>'updated'])[0]===403);
        $setGrants('operator',['runtime.data.update:secure.item','runtime.data.read:secure.item']);
        $assert($request('PUT','/api/runtime/data/secure.item/'.$record['id'],['label'=>'updated'])[0]===200);
    });
    $test('Ejecutar un proceso no concede escritura de datos', static function () use ($setGrants,$request,$assert): void {
        $setGrants('operator',['runtime.process.execute:secure.create']);
        $assert($request('POST','/api/runtime/process/secure.create',[])[0]===403);
        $setGrants('operator',['runtime.process.execute:secure.create','runtime.data.create:secure.item']);
        $assert($request('POST','/api/runtime/process/secure.create',[])[0]===200);
        $assert($request('GET','/api/runtime/data/secure.item')[0]===403);
    });
    $test('Un permiso de escritura no sustituye la protección CSRF', static function () use ($setGrants,$server,$runtime,$assert): void {
        $setGrants('operator',['runtime.data.create:secure.item']);
        $before = count($runtime['data']->list('secure.item',ExecutionContext::system()));
        $assert($server->request('operator','POST','/api/runtime/data/secure.item',['label'=>'without CSRF'])[0]===419);
        $assert(count($runtime['data']->list('secure.item',ExecutionContext::system()))===$before);
    });
    $test('Subprocesos no heredan permiso de ejecutar por nombre del padre', static function () use ($setGrants,$request,$assert): void {
        $setGrants('operator',['runtime.process.execute:secure.parent']);
        $assert($request('POST','/api/runtime/process/secure.parent',[])[0]===403);
        $setGrants('operator',['runtime.process.execute:secure.parent','runtime.process.execute:secure.noop']);
        $assert($request('POST','/api/runtime/process/secure.parent',[])[0]===200);
    });
    $test('TRY y SET_VARIABLE no ocultan ni amplían una denegación', static function () use ($setGrants,$request,$runtime,$assert): void {
        $setGrants('operator',['runtime.process.execute:secure.hidden_write']);
        $assert($request('POST','/api/runtime/process/secure.hidden_write',[])[0]===403);
        $assert(count($runtime['data']->list('secure.secret',ExecutionContext::system()))===1);
    });
    $test('La caché de funciones no conserva permisos revocados', static function () use ($setGrants,$runtime,$context,$deny,$assert): void {
        $setGrants('operator',['runtime.function.execute:secure.value']);
        $assert($runtime['functions']->execute('secure.value',[],$context())===42);
        $setGrants('operator',[]);
        $deny(static fn() => $runtime['functions']->execute('secure.value',[],$context()));
    });
    $test('Una transacción abierta no conserva una lectura vieja de permisos', static function () use ($setGrants,$db,$auth,$users,$assert): void {
        $setGrants('operator',['runtime.data.read:secure.item']);
        $other = new RunDef\Core\Database\Database(require dirname(__DIR__).'/config/database.php');
        $db->transaction(static function () use ($db,$other,$auth,$users,$assert): void {
            $db->fetchOne('SELECT COUNT(*) AS count FROM permissions');
            $other->execute('DELETE FROM role_permissions WHERE role_id=:role',['role'=>$users['operator']['role']]);
            $assert(!$auth->can('runtime.data.read',$users['operator'],'secure.item'));
        });
    });
    $test('Grant con UUID de aplicación no se aplica a otra aplicación', static function () use ($setGrants,$runtime,$context,$app,$legacy,$factory,$deny,$assert): void {
        $setGrants('operator',['runtime.data.read:'.$app['id'].':secure.item']);
        $assert(count($runtime['data']->list('secure.item',$context()))>=1);
        $otherRuntime = $factory->build($legacy['id']);
        $deny(static fn() => $otherRuntime['data']->list('secure.item',$context(['application_id'=>$legacy['id']])));
        $deny(static fn() => $otherRuntime['data']->list('secure.item',$context()));
    });
    $test('No se puede encolar un conector sin su permiso', static function () use ($setGrants,$request,$assert): void {
        $setGrants('operator',['runtime.process.execute:secure.outbound']);
        $assert($request('POST','/api/runtime/process/secure.outbound',[])[0]===403);
    });
    $test('Un conector pendiente revalida permisos antes del efecto externo', static function () use ($setGrants,$request,$factory,$app,$assert): void {
        $setGrants('operator',['runtime.process.execute:secure.outbound','runtime.connector.invoke:secure.connector']);
        $assert($request('POST','/api/runtime/process/secure.outbound',[])[0]===200);
        $setGrants('operator',[]);
        $runtime = $factory->build($app['id']);
        $summary = $runtime['integration_worker']->run();
        $assert($summary['dead']===1 && $summary['completed']===0);
        $message = $runtime['integrations']->messages('DEAD')[0];
        $assert($message['error']['type']===AuthorizationException::class);
    });
    $test('Administrar el asistente no concede datos, diseño o revisión', static function () use ($setGrants,$request,$auth,$users,$assert): void {
        $setGrants('operator',['assistant.manage']);
        $assert($auth->canManageAssistant($users['operator']));
        $assert(!$auth->canDesignWithAssistant($users['operator']) && !$auth->canQueryBusinessData($users['operator']));
        $assert($request('GET','/api/agent/v1/review/proposals')[0]===403);
        $assert($request('GET','/api/runtime/data/secure.item')[0]===403);
    });
    $test('Administrar integraciones no permite emitir credenciales de agente', static function () use ($setGrants,$request,$assert): void {
        $setGrants('operator',['integrations.manage']);
        $assert($request('GET','/api/integrations/secrets')[0]===200);
        $assert($request('POST','/api/integrations/identities',['code'=>'denied_agent','name'=>'Denied','auth_type'=>'BASIC','credential'=>'denied','scopes'=>['agent.proposals.write']])[0]===403);
    });
    $test('Endpoint rechaza scopes ausentes antes de encolar y revalida identidad en el worker', static function () use ($server,$db,$app,$factory,$assert): void {
        $header = ['Authorization: Basic '.base64_encode('auth_test_client:fixture-secret')];
        $assert($server->request('operator','POST','/api/external/secure-scope',[],null,$header)[0]===403);
        $db->execute('UPDATE integration_identities SET scopes_json=:scopes WHERE application_id=:app AND code=:code',
            ['scopes'=>json_encode(['orders.write']),'app'=>$app['id'],'code'=>'auth_test_client']);
        $runtime = $factory->build($app['id']);
        [$status,$response] = $server->request('operator','POST','/api/external/secure-scope',[],null,$header);
        $assert($status===202,json_encode($response));
        $accepted = $response;
        $legacyQueued = $runtime['connectors']->invoke('secure.connector','send',[],ExecutionContext::endpoint([
            'application_id'=>$app['id'],'environment'=>'testing','tenant'=>'default',
            'integration'=>['principal'=>['code'=>'auth_test_client','auth_type'=>'BASIC'],'required_scopes'=>['orders.write']]]));
        $stored = $runtime['integrations']->message($legacyQueued['message_id'])['request'];
        $stored['context'] = $stored['context']['values'];
        $db->execute('UPDATE integration_messages SET request_json=:request WHERE id=:id',
            ['request'=>json_encode($stored,JSON_THROW_ON_ERROR),'id'=>$legacyQueued['message_id']]);
        $before = count($runtime['data']->list('secure.item',ExecutionContext::system()));
        $db->execute('UPDATE integration_identities SET active=0 WHERE application_id=:app AND code=:code',['app'=>$app['id'],'code'=>'auth_test_client']);
        $summary = $runtime['integration_worker']->run();
        $assert($summary['dead']===2 && $summary['completed']===0);
        $assert($runtime['integrations']->message($accepted['message_id'])['error']['type']===AuthorizationException::class);
        $assert($runtime['integrations']->message($legacyQueued['message_id'])['error']['type']===AuthorizationException::class);
        $assert(count($runtime['data']->list('secure.item',ExecutionContext::system()))===$before);
    });
    $test('Revisión directa en servicio rechaza actores falsificados', static function () use ($container,$users,$deny): void {
        $api = new RunDef\AI\AgentApiService($container->get('db'),$container->get('applications'),[],[],[]);
        $fake = ['id'=>$users['operator']['id'],'username'=>'admin','roles'=>['ADMIN']];
        $deny(static fn() => $api->review('missing','APPROVE',$fake));
        $deny(static fn() => $api->reviewQueue($fake));
    });
    $test('Una cuenta deshabilitada deja de autenticar la sesión existente', static function () use ($db,$users,$request,$assert): void {
        $db->execute('UPDATE users SET active=0 WHERE id=:id',['id'=>$users['operator']['id']]);
        $assert($request('GET','/api/applications')[0]===401);
        $db->execute('UPDATE users SET active=1 WHERE id=:id',['id'=>$users['operator']['id']]);
        $assert($request('GET','/api/applications')[0]===401);
    });
} finally {
    if ($server) {
        $log = $server->close();
        if (preg_match('/PHP (?:Warning|Deprecated|Fatal error)/',$log)) { $failed++; echo "[FAIL] Servidor HTTP: {$log}\n"; }
    }
    foreach ($users as $user) {
        $db->execute('DELETE FROM user_roles WHERE user_id=:id',['id'=>$user['id']]);
        $db->execute('DELETE FROM users WHERE id=:id',['id'=>$user['id']]);
    }
    foreach ($roles as $id) {
        $db->execute('DELETE FROM role_permissions WHERE role_id=:id',['id'=>$id]);
        $db->execute('DELETE FROM roles WHERE id=:id',['id'=>$id]);
    }
    foreach (array_unique($createdPermissions) as $id) $db->execute('DELETE FROM permissions WHERE id=:id',['id'=>$id]);
    $apps->delete($app['id']); $apps->delete($legacy['id']);
}
echo "Resultado: {$ok} OK, {$failed} fallidas\n";
exit($failed?1:0);
