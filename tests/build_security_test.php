<?php
declare(strict_types=1);
require_once __DIR__.'/support/tenant_fixture.php';
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
use RunDef\AI\Build\BundlePolicy;
use RunDef\AI\Build\CandidateEvaluator;
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\Support\Uuid;
require __DIR__.'/support/HttpTestServer.php';
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$apps=$c->get('applications');$releases=$c->get('releases');$factory=$c->get('runtime_factory');$app=$apps->create('build_sec_'.bin2hex(random_bytes(4)),'Build security');$other=$apps->create('build_other_'.bin2hex(random_bytes(4)),'Other');$repo=new DefinitionRepository($db,$app['id']);$server=null;$system=ExecutionContext::system(['application_id'=>$app['id']]);
$assert=static function(bool $v,string $m='Aserción fallida'):void{if(!$v)throw new RuntimeException($m);};
$reject=static function(callable $f)use($assert):void{$caught=false;try{$f();}catch(RuntimeException $e){$caught=true;}$assert($caught);};
$definition=static fn(string $code,string $type,array $payload)=>['namespace'=>'secure_build','code'=>$code,'type'=>$type,'name'=>$code,'description'=>'fixture','payload_json'=>json_encode($payload)];
try{
    $repo->save(['namespace'=>'secure_build','code'=>'model','type'=>'LLM_MODEL','name'=>'Model','payload'=>['provider'=>'openai','model'=>'unused-fixture','secret_ref'=>'secret:not_used','max_input_tokens'=>100,'max_output_tokens'=>64,'context_window'=>1000,'timeout_seconds'=>1,'tariff'=>['version'=>'fixture','currency'=>'USD','input_microusd_per_token'=>1,'output_microusd_per_token'=>1]]]);
    $repo->save(['namespace'=>'secure_build','code'=>'build','type'=>'PROCESS','name'=>'Builder','payload'=>['execution_mode'=>'DURABLE','ai_budget'=>['max_tokens'=>10000,'max_cost_microusd'=>100000,'max_calls'=>2],'steps'=>[['type'=>'APPLICATION_BUILD']]]]);
    $repo->save(['namespace'=>'secure_build','code'=>'existing','type'=>'ENTITY','name'=>'Existing','payload'=>['attributes'=>[['code'=>'label','name'=>'Label','data_type'=>'STRING']]]]);
    $actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");$release=$releases->prepare($app['id'],'testing','Security base',$actor);$releases->activate($app['id'],'testing',$release['id'],$release['digest'],0,$actor);$base=$releases->snapshot($app['id'],'testing',$release['id']);$policy=new BundlePolicy($db);$builder=$factory->build($app['id'])['builds'];$runner=new ProcessRunner($db,$factory,$app['id'],'testing');
    foreach([
        $definition('grant','PERMISSION',['permission'=>'ADMIN']),
        $definition('model','LLM_MODEL',['secret_ref'=>'secret:erp']),
        $definition('criteria','TEST',['expected'=>true]),
        $definition('build','PROCESS',['steps'=>[['type'=>'RETURN','value'=>true]]]),
        $definition('remote_view','VIEW',['components'=>[['type'=>'image','src'=>'https://example.test/track.png']]]),
        $definition('active_view','VIEW',['on_load'=>['type'=>'execute_process','process'=>'secure_build.build'],'components'=>[['type'=>'text','text'=>'unsafe']]]),
        $definition('unsafe','PROCESS',['steps'=>[['type'=>'INVOKE_CONNECTOR','connector'=>'secure_build.remote']]]),
        $definition('recursive','PROCESS',['steps'=>[['type'=>'EXECUTE_PROCESS','process'=>'secure_build.recursive']]]),
        $definition('existing','ENTITY',['attributes'=>[]])
    ]as$patch)$reject(fn()=>$policy->candidate($base,[$patch]));
    echo "[OK] Bundle no modifica permisos, modelos, tests, control, efectos externos ni esquemas incompatibles\n";
    $candidate=$policy->candidate($base,[$definition('item','ENTITY',['attributes'=>[['code'=>'label','name'=>'Label','data_type'=>'STRING']]])]);$evaluator=new CandidateEvaluator($db);
    $suite=[['name'=>'write budget','steps'=>[['type'=>'LOOP','collection'=>range(1,21),'steps'=>[['type'=>'CREATE_ENTITY','entity'=>'secure_build.item','data'=>['label'=>'isolated']]]]],'assertions'=>[['actual'=>true,'operator'=>'TRUE']]]];
    $evidence=$evaluator->evaluate($candidate,$suite);$assert(!$evidence['passed']&&str_contains($evidence['cases'][0]['error']??'','escrituras'));$assert((int)$db->fetchOne("SELECT COUNT(*) AS n FROM applications WHERE code LIKE 'sandbox_%'")['n']===0);
    $assert((int)$db->fetchOne('SELECT COUNT(*) AS n FROM objects o JOIN definitions d ON d.id=o.entity_id WHERE d.application_id=:app',['app'=>$app['id']])['n']===0);
    $oracle=[['name'=>'strict assertions','steps'=>[],'assertions'=>[['actual'=>'0','operator'=>'EQ','expected'=>false]]]];$assert(!$evaluator->evaluate($candidate,$oracle)['passed']);
    echo "[OK] Presupuesto de escrituras, rollback completo y aserciones sin coerción booleana\n";

    $suite=[['name'=>'acceptance','steps'=>[],'assertions'=>[['actual'=>true,'operator'=>'TRUE']]]];$job=$builder->start('Acceptance review only','secure_build.model','secure_build.build',$suite,1,$system);$runner->tick();$runner->tick();$detail=$builder->detail($job['id'],$system);$assert($detail['run']['status']==='APPROVAL');
    $server=new HttpTestServer();$assert($server->request('anon','GET','/api/builds')[0]===401);[$status,$login]=$server->request('admin','POST','/api/auth/login',['username'=>'admin','password'=>getenv('RUNDEF_ADMIN_PASSWORD')]);$assert($status===200);$csrf=$login['data']['csrf'];$server->request('admin','POST','/api/applications/active',['id'=>$app['id']],$csrf);
    $assert($server->request('admin','GET','/api/builds/'.$job['id'])[0]===200);
    $assert($server->request('admin','POST','/api/builds',['goal'=>'test','process'=>'secure_build.build','model_profile'=>'secure_build.model'])[0]===419);
    $uid=Uuid::v4();$rid=Uuid::v4();$name='build_operator_'.bin2hex(random_bytes(4));$password=bin2hex(random_bytes(10));$db->execute("INSERT INTO users(id,username,display_name,password_hash,active,created_at) VALUES(:id,:name,'Approval operator',:password,1,NOW())",['id'=>$uid,'name'=>$name,'password'=>password_hash($password,PASSWORD_DEFAULT)]);
    grantTestTenantMembership($db,$uid,$app['tenant_id']);$db->execute("INSERT INTO roles(id,code,name) VALUES(:id,:code,'Run approval only')",['id'=>$rid,'code'=>'BUILD_OP_'.bin2hex(random_bytes(4))]);$db->execute('INSERT INTO user_roles(user_id,role_id) VALUES(:user,:role)',['user'=>$uid,'role'=>$rid]);$p=$db->fetchOne("SELECT id FROM permissions WHERE code='runtime.runs.approve'");$pid=$p['id']??Uuid::v4();if(!$p)$db->execute("INSERT INTO permissions(id,code,name) VALUES(:id,'runtime.runs.approve','Approve run')",['id'=>$pid]);$db->execute('INSERT INTO role_permissions(role_id,permission_id) VALUES(:role,:permission)',['role'=>$rid,'permission'=>$pid]);
    [$status,$login]=$server->request('operator','POST','/api/auth/login',['username'=>$name,'password'=>$password]);$operatorCsrf=$login['data']['csrf'];$server->request('operator','POST','/api/applications/active',['id'=>$app['id']],$operatorCsrf);
    $assert($server->request('operator','GET','/api/builds')[0]===403);
    $input=['expected_revision'=>$detail['run']['revision'],'digest'=>$detail['run']['waiting']['digest'],'plan_digest'=>$detail['plan_digest'],'approved'=>true,'system'=>true];
    $assert($server->request('operator','POST','/api/runs/'.$job['run_id'].'/approval',$input,$operatorCsrf)[0]===403);
    $assert($server->request('operator','POST','/api/builds/'.$job['id'].'/plan',$input,$operatorCsrf)[0]===403);
    $assert($server->request('admin','POST','/api/builds/'.$job['id'].'/plan',array_merge($input,['plan_digest'=>'wrong']),$csrf)[0]===409);
    $assert($server->request('admin','POST','/api/builds/'.$job['id'].'/plan',$input,$csrf)[0]===200);
    $runner->command($job['run_id'],'cancel',['expected_revision'=>$detail['run']['revision']+1],$system);
    $assert($builder->detail($job['id'],$system)['status']==='CANCELLED');
    echo "[OK] HTTP, CSRF y permiso adicional de criterios impiden aprobar por la ruta genérica\n";
    $server->request('admin','POST','/api/applications/active',['id'=>$other['id']],$csrf);$assert($server->request('admin','GET','/api/builds/'.$job['id'])[0]===409);
    echo "[OK] Construcciones no atraviesan aplicaciones por conocer un UUID\n";
    $a=$builder->start('Idempotent request','secure_build.model','secure_build.build',$suite,1,$system,'same-request');$b=$builder->start('Idempotent request','secure_build.model','secure_build.build',$suite,1,$system,'same-request');$assert($a['id']===$b['id']&&$a['run_id']===$b['run_id']);
    $reject(fn()=>$builder->start('Changed request','secure_build.model','secure_build.build',$suite,1,$system,'same-request'));
    echo "[OK] Reintentar el inicio no crea otro run ni renueva presupuesto\n";
    $requests=new \RunDef\AI\CapabilityRequestRepository($db);$request=$requests->create($app['id'],$app['code'],['name'=>'New deterministic expression','purpose'=>'Technical extension','acceptance_checks'=>['Existing applications retain results'],'authority'=>['automatic_deploy'=>true]],$actor);
    $exporter=new \RunDef\AI\Build\CoreJobExport($db);$reject(fn()=>$exporter->prepare($request['id'],$app['id'],$actor));
    $requests->review($request['id'],'APPROVED_FOR_DEVELOPMENT',$actor);$handoff=$exporter->prepare($request['id'],$app['id'],$actor);
    $assert($handoff['authority']['automatic_deploy']===false&&$handoff['authority']['credentials_access']===false&&!isset($handoff['specification']['authority']));
    $assert(isset($handoff['source_manifest']['src/Core/Security/Auth.php'])&&!isset($handoff['source_manifest']['config/local.php'])&&!isset($handoff['source_manifest']['config/vault.local.php']));
    $assert($handoff['source_manifest_digest']===BundlePolicy::digest($handoff['source_manifest']));$reject(fn()=>$exporter->prepare($request['id'],$other['id'],$actor));$reject(fn()=>$exporter->prepare($request['id'],$app['id'],['id'=>'nonexistent','roles'=>['ADMIN']]));
    echo "[OK] Traspaso del núcleo exige aprobación, fija snapshot sin secretos y no hereda autoridad de la propuesta\n";
}finally{if($server){$log=$server->close();if(preg_match('/(?:PHP (?:Warning|Notice|Deprecated|Fatal)|Uncaught)/',$log))throw new RuntimeException('Error PHP en servidor de pruebas');}$apps->delete($app['id']);$apps->delete($other['id']);}
echo "Resultado: build security OK\n";
