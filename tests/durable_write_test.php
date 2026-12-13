<?php
declare(strict_types=1);
require_once __DIR__.'/support/tenant_fixture.php';

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\Runtime\ExecutionContext;

$c=require dirname(__DIR__).'/bootstrap.php';
$db=$c->get('db'); $apps=$c->get('applications'); $releases=$c->get('releases');
$app=$apps->create('writes_'.bin2hex(random_bytes(4)),'Durable writes');
$repo=new DefinitionRepository($db,$app['id']);
$runner=new ProcessRunner($db,$c->get('runtime_factory'),$app['id'],'testing');
$system=ExecutionContext::system();
$assert=static function(bool $v):void {if(!$v)throw new RuntimeException('Aserción fallida');};
$generation=0;
$activate=static function()use($db,$releases,$app,&$generation):void {
    $actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");
    $release=$releases->prepare($app['id'],'testing','Write regression',$actor);
    $releases->activate($app['id'],'testing',$release['id'],$release['digest'],$generation++,$actor);
};
$process=static function(array $steps)use($repo):void {$repo->save(['namespace'=>'writes','code'=>'run','type'=>'PROCESS','name'=>'Run','payload'=>['steps'=>$steps]]);};
$drain=static function()use($runner):void {for($i=0;$i<40 && $runner->tick()!==null;$i++){}};
try {
    $entity=$repo->save(['namespace'=>'writes','code'=>'item','type'=>'ENTITY','name'=>'Item','payload'=>['attributes'=>[['code'=>'name','name'=>'Name','data_type'=>'STRING','required'=>true]]]]);
    $count=static fn()=>(int)$db->fetchOne('SELECT COUNT(*) AS n FROM objects WHERE entity_id=:id',['id'=>$entity['id']])['n'];
    $process([
        ['type'=>'CREATE_ENTITY','entity'=>'writes.item','data'=>['name'=>'first'],'result_variable'=>'created'],
        ['type'=>'UPDATE_ENTITY','entity'=>'writes.item','id'=>['type'=>'REFERENCE','path'=>'variables.created.id'],'data'=>['name'=>'updated']],
        ['type'=>'DELETE_ENTITY','entity'=>'writes.item','id'=>['type'=>'REFERENCE','path'=>'variables.created.id']],
        ['type'=>'RETURN','value'=>true]
    ]); $activate();
    $id=$runner->start('writes.run',[],$system);
    $secondDb=new RunDef\Core\Database\Database(require dirname(__DIR__).'/config/database.php');
    $secondFactory=new RunDef\Runtime\RuntimeFactory($secondDb,new RunDef\Knowledge\ReleaseService($secondDb,new RunDef\Core\Security\Auth($secondDb)),$c->get('config'));
    $secondRunner=new ProcessRunner($secondDb,$secondFactory,$app['id'],'testing');
    $db->pdo()->beginTransaction();
    try {
        $db->fetchOne('SELECT instance_id FROM process_checkpoints WHERE instance_id=:id FOR UPDATE',['id'=>$id]);
        $assert($secondRunner->tick()===null);
    } finally { $db->pdo()->rollBack(); }
    echo "[OK] Otro worker omite la instancia bloqueada\n";
    try {$db->transaction(function()use($runner):void{$runner->tick();throw new RuntimeException('Crash before commit');});}catch(RuntimeException $e){}
    $assert($count()===0 && $runner->inspect($id,$system)['revision']===0);
    echo "[OK] Escritura y checkpoint revierten juntos antes del commit\n";
    $runner->tick(); $assert($count()===1);
    $drain();
    $assert($runner->inspect($id,$system)['status']==='COMPLETED' && $count()===1);
    $row=$db->fetchOne('SELECT status,object_version FROM objects WHERE entity_id=:id',['id'=>$entity['id']]);
    $assert($row['status']==='DELETED' && (int)$row['object_version']===3);
    echo "[OK] Recuperación sin duplicados y CRUD completo\n";

    $repo->save(['namespace'=>'writes','code'=>'fail','type'=>'RULE','name'=>'Fail','payload'=>['then'=>['type'=>'ARITHMETIC','operator'=>'/','left'=>1,'right'=>0]]]);
    $entity['payload']['behaviors']=[['code'=>'after_create_rule','event'=>'AFTER_CREATE','rule'=>'writes.fail']]; $repo->save($entity);
    $process([['type'=>'CREATE_ENTITY','entity'=>'writes.item','data'=>['name'=>'must rollback']]]); $activate();
    $id=$runner->start('writes.run',[],$system); $runner->tick();
    $assert($runner->inspect($id,$system)['status']==='FAILED' && $count()===1);
    echo "[OK] Fallo de regla AFTER_CREATE revierte objeto y valores\n";

    $entity['payload']['behaviors']=[]; $repo->save($entity);
    $process([['type'=>'CREATE_ENTITY','entity'=>'writes.item','data'=>['name'=>'missing permission']]]); $activate();
    $userId=RunDef\Support\Uuid::v4(); $roleId=RunDef\Support\Uuid::v4(); $permissionId=RunDef\Support\Uuid::v4();
    $db->execute('INSERT INTO users(id,username,display_name,password_hash,active,created_at) VALUES(:id,:username,\'Writer test\',\'disabled-password\',1,NOW())',['id'=>$userId,'username'=>'writer_'.bin2hex(random_bytes(4))]);
    grantTestTenantMembership($db,$userId,$app['tenant_id']);
    $db->execute('INSERT INTO roles(id,code,name) VALUES(:id,:code,\'Process only\')',['id'=>$roleId,'code'=>'WRITE_TEST_'.bin2hex(random_bytes(4))]);
    $permission=$db->fetchOne("SELECT id FROM permissions WHERE code='runtime.process.execute:writes.run'");
    if($permission)$permissionId=$permission['id'];
    else $db->execute("INSERT INTO permissions(id,code,name) VALUES(:id,'runtime.process.execute:writes.run','Run only')",['id'=>$permissionId]);
    $db->execute('INSERT INTO user_roles(user_id,role_id) VALUES(:user,:role)',['user'=>$userId,'role'=>$roleId]);
    $db->execute('INSERT INTO role_permissions(role_id,permission_id) VALUES(:role,:permission)',['role'=>$roleId,'permission'=>$permissionId]);
    $context=new ExecutionContext(['application_id'=>$app['id'],'tenant'=>$app['tenant_id']??'default','environment'=>'testing','user'=>['id'=>$userId]]);
    $id=$runner->start('writes.run',[],$context); $runner->tick();
    $assert($runner->inspect($id,$system)['status']==='FAILED' && $count()===1);
    echo "[OK] Permiso para proceso no concede permiso de escritura\n";

    $repo->save(['namespace'=>'writes','code'=>'hook','type'=>'PROCESS','name'=>'Hook','payload'=>['steps'=>[['type'=>'RETURN','value'=>1]]]]);
    $entity['payload']['behaviors']=[['code'=>'after_create_process','event'=>'AFTER_CREATE','process'=>'writes.hook']]; $repo->save($entity); $activate();
    $rejected=false;try{$runner->start('writes.run',[],$system);}catch(RuntimeException $e){$rejected=true;}
    $assert($rejected && $count()===1);
    echo "[OK] Hooks de proceso se rechazan antes de crear ejecución\n";
} finally { $apps->delete($app['id']); }
echo "Resultado: durable writes OK\n";
