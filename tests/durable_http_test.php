<?php
declare(strict_types=1);
require_once __DIR__.'/support/tenant_fixture.php';

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\Support\Uuid;
require __DIR__.'/support/HttpTestServer.php';
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$apps=$c->get('applications');$app=$apps->create('runs_http_'.bin2hex(random_bytes(4)),'Runs HTTP');$repo=new DefinitionRepository($db,$app['id']);$server=new HttpTestServer();$other=$apps->create('runs_other_'.bin2hex(random_bytes(4)),'Other runs');
$assert=static function(bool $v,string $message='Aserción fallida'):void{if(!$v)throw new RuntimeException($message);};
try{
    $repo->save(['namespace'=>'http_runs','code'=>'run','type'=>'PROCESS','name'=>'Run','payload'=>['execution_mode'=>'DURABLE','steps'=>[['type'=>'WAIT_EVENT','event'=>'ready','result_variable'=>'reply'],['type'=>'RETURN','value'=>['type'=>'VARIABLE','name'=>'reply']]]]]);
    $actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");$release=$c->get('releases')->prepare($app['id'],'testing','HTTP runs',$actor);$c->get('releases')->activate($app['id'],'testing',$release['id'],$release['digest'],0,$actor);
    $assert($server->request('anon','GET','/api/runs')[0]===401);
    [$status,$login]=$server->request('admin','POST','/api/auth/login',['username'=>'admin','password'=>getenv('RUNDEF_ADMIN_PASSWORD')]);$assert($status===200);$csrf=$login['data']['csrf'];
    $assert($server->request('admin','POST','/api/applications/active',['id'=>$app['id']],$csrf)[0]===200);
    $assert($server->request('admin','POST','/api/runs',['process'=>'http_runs.run'])[0]===419);
    [$status,$start]=$server->request('admin','POST','/api/runs',['process'=>'http_runs.run','inputs'=>[]],$csrf);$assert($status===200);$id=$start['data']['id'];
    $runner=new ProcessRunner($db,$c->get('runtime_factory'),$app['id'],'testing');$runner->tick();
    [$status,$detail]=$server->request('admin','GET','/api/runs/'.$id);$assert($status===200&&$detail['data']['status']==='WAIT_EVENT');
    $assert(!isset($detail['data']['context_json'])&&!isset($detail['data']['lease_token']));
    [$status,$listing]=$server->request('admin','GET','/api/runs');$assert($status===200&&count($listing['data']['runs'])===1);
    $assert($server->request('admin','POST','/api/runs/'.$id.'/signal',['event'=>'ready','event_key'=>'http-event','payload'=>['value'=>7]],$csrf)[0]===200);
    for($i=0;$i<10&&$runner->tick()!==null;$i++){}
    $assert($server->request('admin','GET','/api/runs/'.$id)[1]['data']['result']===['value'=>7]);
    $assert(count($server->request('admin','GET','/api/runs/'.$id.'/history?before=999')[1]['data'])>=3);
    echo "[OK] API de runs requiere sesión, CSRF y entrega estado e historial sin autoridad privada\n";
    [$status,$start]=$server->request('admin','POST','/api/runtime/process/http_runs.run',[],$csrf);$assert($status===200&&isset($start['data']['run_id']));
    $cancelId=$start['data']['run_id'];$runner->tick();$d=$server->request('admin','GET','/api/runs/'.$cancelId)[1]['data'];
    $assert($server->request('admin','POST','/api/runs/'.$cancelId.'/cancel',['expected_revision'=>0],$csrf)[0]===409);
    $assert($server->request('admin','POST','/api/runs/'.$cancelId.'/cancel',['expected_revision'=>$d['revision']],$csrf)[0]===200);
    echo "[OK] Ruta existente encola procesos DURABLE y cancelación exige revisión actual\n";
    $uid=Uuid::v4();$name='runs_reader_'.bin2hex(random_bytes(4));$password=bin2hex(random_bytes(12));
    $db->execute("INSERT INTO users(id,username,display_name,password_hash,active,created_at) VALUES(:id,:name,'No grants',:password,1,NOW())",['id'=>$uid,'name'=>$name,'password'=>password_hash($password,PASSWORD_DEFAULT)]);
    grantTestTenantMembership($db,$uid,$app['tenant_id']);
    [$status,$login]=$server->request('operator','POST','/api/auth/login',['username'=>$name,'password'=>$password]);$assert($status===200);$operatorCsrf=$login['data']['csrf'];
    $server->request('operator','POST','/api/applications/active',['id'=>$app['id']],$operatorCsrf);
    $assert($server->request('operator','GET','/api/runs/'.$id)[0]===403);
    foreach(['signal','cancel','approval','resolve']as$command)$assert($server->request('operator','POST','/api/runs/'.$id.'/'.$command,['expected_revision'=>0,'approved'=>true,'system'=>true,'permissions'=>['ADMIN']],$operatorCsrf)[0]===403);
    $assert($server->request('operator','GET','/api/runs')[0]===403);
    echo "[OK] Operador sin grants no puede observar ni controlar ejecuciones\n";
    $server->request('admin','POST','/api/applications/active',['id'=>$other['id']],$csrf);
    $assert($server->request('admin','GET','/api/runs/'.$id)[0]===409);
    $assert(count($server->request('admin','GET','/api/runs')[1]['data']['runs'])===0);
    echo "[OK] IDs de otra aplicación no permiten atravesar el ámbito de ejecución\n";
}finally{$log=$server->close();$apps->delete($app['id']);$apps->delete($other['id']);}
if(preg_match('/(?:PHP (?:Warning|Notice|Deprecated|Fatal)|Uncaught)/',$log))throw new RuntimeException('Error PHP en fixture HTTP');
echo "Resultado: durable HTTP OK\n";
