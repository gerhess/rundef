<?php
declare(strict_types=1);
require_once __DIR__.'/support/tenant_fixture.php';

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\Runtime\ExecutionContext;
use RunDef\Support\Uuid;

$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$apps=$c->get('applications');$releases=$c->get('releases');
$app=$apps->create('controls_'.bin2hex(random_bytes(4)),'Durable controls');$repo=new DefinitionRepository($db,$app['id']);
$runner=new ProcessRunner($db,$c->get('runtime_factory'),$app['id'],'testing');$system=ExecutionContext::system();$generation=0;
$assert=static function(bool $v,string $message='Aserción fallida'):void{if(!$v)throw new RuntimeException($message);};
$reject=static function(callable $f)use($assert):void{$caught=false;try{$f();}catch(RuntimeException $e){$caught=true;}$assert($caught,'Se esperaba rechazo.');};
$publish=static function(array $steps)use($repo,$db,$releases,$app,&$generation):void{
    $repo->save(['namespace'=>'controls','code'=>'run','type'=>'PROCESS','name'=>'Run','payload'=>['execution_mode'=>'DURABLE','steps'=>$steps]]);
    $actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");$r=$releases->prepare($app['id'],'testing','Controls',$actor);$releases->activate($app['id'],'testing',$r['id'],$r['digest'],$generation++,$actor);
};
$drain=static function()use($runner):void{for($i=0;$i<60&&$runner->tick()!==null;$i++){}};
$user=static function(array $permissions)use($db,$app):array{
    $uid=Uuid::v4();$rid=Uuid::v4();$name='durable_'.bin2hex(random_bytes(5));
    $db->execute("INSERT INTO users(id,username,display_name,password_hash,active,created_at) VALUES(:id,:name,'Durable user','disabled',1,NOW())",['id'=>$uid,'name'=>$name]);
    grantTestTenantMembership($db,$uid,$app['tenant_id']);
    $db->execute("INSERT INTO roles(id,code,name) VALUES(:id,:code,'Durable role')",['id'=>$rid,'code'=>'DURABLE_'.bin2hex(random_bytes(6))]);
    $db->execute('INSERT INTO user_roles(user_id,role_id) VALUES(:user,:role)',['user'=>$uid,'role'=>$rid]);
    foreach($permissions as$code){$p=$db->fetchOne('SELECT id FROM permissions WHERE code=:code',['code'=>$code]);$pid=$p['id']??Uuid::v4();if(!$p)$db->execute('INSERT INTO permissions(id,code,name) VALUES(:id,:code,:name)',['id'=>$pid,'code'=>$code,'name'=>$code]);$db->execute('INSERT INTO role_permissions(role_id,permission_id) VALUES(:role,:permission)',['role'=>$rid,'permission'=>$pid]);}
    return['id'=>$uid,'role'=>$rid,'context'=>new ExecutionContext(['application_id'=>$app['id'],'tenant'=>$app['tenant_id']??'default','environment'=>'testing','user'=>['id'=>$uid]])];
};
try{
    $repo->save(['namespace'=>'controls','code'=>'child','type'=>'PROCESS','name'=>'Child','payload'=>['execution_mode'=>'DURABLE','steps'=>[['type'=>'SET_VARIABLE','name'=>'child_local','value'=>99],['type'=>'RETURN','value'=>['type'=>'VARIABLE','name'=>'input']]]]]);
    $publish([['type'=>'SET_VARIABLE','name'=>'root','value'=>10],['type'=>'EXECUTE_PROCESS','process'=>'controls.child','inputs'=>['input'=>42],'result_variable'=>'answer'],['type'=>'RETURN','value'=>['type'=>'VARIABLE','name'=>'answer']]]);
    $id=$runner->start('controls.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='COMPLETED'&&$detail['result']===42);
    $stored=$db->fetchOne('SELECT variables_json FROM process_instances WHERE id=:id',['id'=>$id]);$vars=json_decode($stored['variables_json'],true);$assert($vars['root']===10&&!isset($vars['child_local'])&&!isset($vars['input']));
    $reject(fn()=>$c->get('runtime_factory')->build($app['id'])['processes']->execute('controls.run',[],$system));
    echo "[OK] Subproceso durable aislado en variables y bloqueo de ejecución síncrona\n";

    $publish([['type'=>'TRY','steps'=>[['type'=>'THROW','message'=>'expected','retry'=>['attempts'=>3,'delay_seconds'=>0]]],'catch_steps'=>[['type'=>'RETURN','value'=>['type'=>'REFERENCE','path'=>'variables.error.message']]]]]);
    $id=$runner->start('controls.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='COMPLETED'&&$detail['result']==='expected');
    $assert(count(array_filter($detail['history'],static fn($h)=>$h['kind']==='RETRY_SCHEDULED'))===2);
    echo "[OK] Reintentos limitados y TRY/CATCH persistente\n";

    $id=$runner->start('controls.run',[],$system);$row=$db->fetchOne('SELECT state_json FROM process_checkpoints WHERE instance_id=:id',['id'=>$id]);$state=json_decode($row['state_json'],true);$state['used']=10000;
    $db->execute('UPDATE process_checkpoints SET state_json=:state WHERE instance_id=:id',['id'=>$id,'state'=>json_encode($state)]);$runner->tick();$assert($runner->inspect($id,$system)['status']==='FAILED');
    echo "[OK] Límites globales no se eluden mediante TRY\n";

    $publish([['type'=>'WAIT_EVENT','event'=>'ready','result_variable'=>'first'],['type'=>'WAIT_EVENT','event'=>'ready','result_variable'=>'second'],['type'=>'RETURN','value'=>['type'=>'VARIABLE','name'=>'second']]]);
    $id=$runner->start('controls.run',[],$system);$event=['event'=>'ready','event_key'=>'event-1','payload'=>['value'=>1]];
    $runner->command($id,'signal',$event,$system);$runner->tick();$runner->tick();$runner->tick();
    $detail=$runner->inspect($id,$system);$assert($detail['status']==='WAIT_EVENT');$revision=$detail['revision'];
    $duplicate=$runner->command($id,'signal',$event,$system);$assert($duplicate['revision']===$revision&&$runner->tick()===null);
    $reject(fn()=>$runner->command($id,'signal',array_merge($event,['payload'=>2]),$system));
    $runner->command($id,'signal',['event'=>'ready','event_key'=>'event-2','payload'=>['value'=>2]],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['result']===['value'=>2]);
    echo "[OK] Señales anticipadas, consumo único y rechazo de contenido duplicado distinto\n";

    $publish([['type'=>'APPROVAL','payload'=>['operation'=>'review me'],'result_variable'=>'approval'],['type'=>'RETURN','value'=>['type'=>'VARIABLE','name'=>'approval']]]);
    $initiator=$user(['runtime.process.execute:controls.run','runtime.runs.approve:controls.run']);$approver=$user(['runtime.runs.approve:controls.run']);
    $id=$runner->start('controls.run',[],$initiator['context']);$runner->tick();$detail=$runner->inspect($id,$system);
    $decision=['expected_revision'=>$detail['revision'],'digest'=>$detail['waiting']['digest'],'approved'=>true];
    $reject(fn()=>$runner->command($id,'approval',array_merge($decision,['digest'=>'wrong']),$approver['context']));
    $reject(fn()=>$runner->command($id,'approval',array_merge($decision,['expected_revision'=>0]),$approver['context']));
    $reject(fn()=>$runner->command($id,'approval',$decision,$initiator['context']));
    $endpoint=ExecutionContext::endpoint(['application_id'=>$app['id'],'tenant'=>$app['tenant_id']??'default','environment'=>'testing','integration'=>['principal'=>['auth_type'=>'NONE','code'=>'anonymous']]]);
    $reject(fn()=>$runner->command($id,'approval',$decision,$endpoint));
    $runner->command($id,'approval',$decision,$approver['context']);$reject(fn()=>$runner->command($id,'approval',$decision,$approver['context']));$drain();
    $assert($runner->inspect($id,$system)['result']['approved']===true);
    echo "[OK] Aprobación exacta, permiso explícito y protección contra decisión repetida\n";

    $id=$runner->start('controls.run',[],$initiator['context']);$runner->tick();$detail=$runner->inspect($id,$system);$decision=['expected_revision'=>$detail['revision'],'digest'=>$detail['waiting']['digest'],'approved'=>true];
    $db->execute('DELETE FROM role_permissions WHERE role_id=:id',['id'=>$approver['role']]);
    $reject(fn()=>$runner->command($id,'approval',$decision,$approver['context']));
    $row=$db->fetchOne('SELECT state_json FROM process_checkpoints WHERE instance_id=:id',['id'=>$id]);$state=json_decode($row['state_json'],true);$state['waiting']['deadline']=0;
    $db->execute('UPDATE process_checkpoints SET state_json=:state,available_epoch=0 WHERE instance_id=:id',['id'=>$id,'state'=>json_encode($state)]);
    $reject(fn()=>$runner->command($id,'approval',$decision,$system));$runner->tick();$assert($runner->inspect($id,$system)['status']==='FAILED');
    echo "[OK] Revocación de aprobador y vencimiento persistente\n";

    $id=$runner->start('controls.run',[],$initiator['context']);$runner->tick();$detail=$runner->inspect($id,$system);
    $runner->command($id,'cancel',['expected_revision'=>$detail['revision']],$system);$assert($runner->inspect($id,$system)['status']==='CANCELLED');$assert($runner->tick()===null);
    echo "[OK] Cancelación durable de una espera\n";

    $publish([['type'=>'WAIT','duration'=>3600],['type'=>'RETURN','value'=>true]]);
    $id=$runner->start('controls.run',[],$initiator['context']);$runner->tick();$db->execute('DELETE FROM role_permissions WHERE role_id=:role',['role'=>$initiator['role']]);$db->execute('UPDATE process_checkpoints SET available_epoch=0 WHERE instance_id=:id',['id'=>$id]);$runner->tick();$assert($runner->inspect($id,$system)['status']==='FAILED');
    $history=$runner->historyPage($id,PHP_INT_MAX,$system);$assert(count($history)>=3);
    $runner->heartbeat('test-worker',1);$assert(count($runner->workers($system))===1);
    echo "[OK] Reanudación revalida permisos e historial y heartbeat consultables\n";
}finally{$apps->delete($app['id']);}
echo "Resultado: durable controls OK\n";
