<?php
declare(strict_types=1);
require_once __DIR__.'/support/tenant_fixture.php';

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\RuntimeFactory;
require __DIR__.'/support/InferenceFixture.php';
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$apps=$c->get('applications');$releases=$c->get('releases');$app=$apps->create('agent_runtime_'.bin2hex(random_bytes(4)),'Agent runtime');$repo=new DefinitionRepository($db,$app['id']);$fixture=new InferenceFixture();$config=$c->get('config');$config['ai_runtime']['endpoints']['openai']=$fixture->url.'/openai';$factory=new RuntimeFactory($db,$releases,$config);$runner=new ProcessRunner($db,$factory,$app['id'],'testing');$system=ExecutionContext::system();$generation=0;
$assert=static function(bool $v,string $m='Aserción fallida'):void{if(!$v)throw new RuntimeException($m);};
$object=static fn(array $properties)=>['type'=>'object','properties'=>$properties,'required'=>array_keys($properties),'additionalProperties'=>false];
$budget=['max_tokens'=>20000,'max_cost_microusd'=>1000000,'max_calls'=>10];$outputSchema=$object(['answer'=>['type'=>'number']]);
$publish=static function(array $tools,array $overrides=[],?array $rootBudget=null)use($repo,$db,$app,$releases,&$generation,$object,$outputSchema,$budget):void{
    $repo->save(['namespace'=>'agents','code'=>'worker','type'=>'AGENT','name'=>'Worker','payload'=>array_replace(['model_profile'=>'agents.model','instructions'=>'Answer using only authorized tools.','input_schema'=>$object(['question'=>['type'=>'string']]),'output_schema'=>$outputSchema,'tools'=>$tools,'max_iterations'=>4,'budget'=>$budget],$overrides)]);
    $repo->save(['namespace'=>'agents','code'=>'run','type'=>'PROCESS','name'=>'Run','payload'=>['execution_mode'=>'DURABLE','ai_budget'=>$rootBudget??$budget,'steps'=>[['type'=>'AGENT_RUN','agent'=>'agents.worker','inputs'=>['question'=>'Find the answer'],'result_variable'=>'agent'],['type'=>'RETURN','value'=>['type'=>'VARIABLE','name'=>'agent']]]]]);
    $actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");$r=$releases->prepare($app['id'],'testing','Agent',$actor);$releases->activate($app['id'],'testing',$r['id'],$r['digest'],$generation++,$actor);
};
$drain=static function()use($runner):void{for($i=0;$i<40&&$runner->tick()!==null;$i++){}};
try{
    $factory->build($app['id'])['secrets']->put('agent_model','fake-agent-key','LLM_OPENAI');
    $repo->save(['namespace'=>'agents','code'=>'model','type'=>'LLM_MODEL','name'=>'Model','payload'=>['provider'=>'openai','model'=>'fixture','secret_ref'=>'secret:agent_model','instructions'=>'Use the requested JSON schema.','max_input_tokens'=>1000,'max_output_tokens'=>128,'context_window'=>2000,'timeout_seconds'=>5,'attempts'=>1,'tariff'=>['version'=>'fixture','currency'=>'USD','input_microusd_per_token'=>1,'output_microusd_per_token'=>1]]]);
    $repo->save(['namespace'=>'agents','code'=>'increment','type'=>'FUNCTION','name'=>'Increment','payload'=>['expression'=>['type'=>'ARITHMETIC','operator'=>'+','left'=>['type'=>'VARIABLE','name'=>'x'],'right'=>1]]]);
    $calc=['name'=>'increment','description'=>'Increment a number','kind'=>'function.execute','reference'=>'agents.increment','input_schema'=>$object(['x'=>['type'=>'integer']]),'output_schema'=>['type'=>'number']];
    $publish([$calc]);$fixture->plan([['output'=>['decision'=>['action'=>'tool','tool'=>'increment','arguments'=>['x'=>41]]]],['output'=>['decision'=>['action'=>'final','output'=>['answer'=>42]]]]]);
    $id=$runner->start('agents.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='COMPLETED',$detail['error']['message']??'Agent not completed');$assert($detail['result']['output']['answer']==42&&$detail['result']['validation']==='SCHEMA_ONLY'&&count($detail['result']['evidence_refs'])===2);
    $assert(count($detail['inference']['budgets'])===2);foreach($detail['inference']['budgets']as$b)$assert((int)$b['calls_used']===2);
    echo "[OK] Agente individual ejecuta herramienta y salida contractual con presupuesto compartido\n";

    $publish([$calc],[],['max_tokens'=>20000,'max_cost_microusd'=>1000000,'max_calls'=>1]);$fixture->plan([['output'=>['decision'=>['action'=>'tool','tool'=>'increment','arguments'=>['x'=>1]]]],['output'=>['decision'=>['action'=>'final','output'=>['answer'=>2]]]]]);
    $id=$runner->start('agents.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='FAILED'&&count($detail['inference']['calls'])===1);
    echo "[OK] Agente no renueva ni supera el presupuesto del padre\n";

    foreach([['action'=>'tool','tool'=>'publish','arguments'=>[]],['action'=>'tool','tool'=>'increment','arguments'=>['x'=>1,'permissions'=>['ADMIN']]]]as$decision){
        $publish([$calc]);$fixture->plan([['output'=>['decision'=>$decision]]]);$id=$runner->start('agents.run',[],$system);$drain();$assert($runner->inspect($id,$system)['status']==='FAILED');
    }
    echo "[OK] Herramientas no registradas y argumentos de escalamiento se rechazan antes de ejecutar\n";

    $entity=$repo->save(['namespace'=>'agents','code'=>'item','type'=>'ENTITY','name'=>'Item','payload'=>['attributes'=>[['code'=>'name','name'=>'Name','data_type'=>'STRING','required'=>true]]]]);
    $write=['name'=>'create_item','description'=>'Create approved item','kind'=>'data.create','reference'=>'agents.item','approval_required'=>true,'input_schema'=>$object(['data'=>$object(['name'=>['type'=>'string']])]),'output_schema'=>$object(['id'=>['type'=>'string'],'_version'=>['type'=>'integer'],'_status'=>['type'=>'string'],'name'=>['type'=>'string']])];
    $publish([$write]);$fixture->plan([['output'=>['decision'=>['action'=>'tool','tool'=>'create_item','arguments'=>['data'=>['name'=>'approved record']]]]],['output'=>['decision'=>['action'=>'final','output'=>['answer'=>1]]]]]);
    $id=$runner->start('agents.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='APPROVAL');$assert((int)$db->fetchOne('SELECT COUNT(*) AS n FROM objects WHERE entity_id=:id',['id'=>$entity['id']])['n']===0);
    $runner->command($id,'approval',['expected_revision'=>$detail['revision'],'digest'=>$detail['waiting']['digest'],'approved'=>true],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='COMPLETED');$assert((int)$db->fetchOne('SELECT COUNT(*) AS n FROM objects WHERE entity_id=:id',['id'=>$entity['id']])['n']===1);
    echo "[OK] Escritura propuesta por modelo sólo ocurre después de aprobar argumentos exactos\n";

    $publish([$calc],['max_iterations'=>1]);$fixture->plan([['output'=>['decision'=>['action'=>'tool','tool'=>'increment','arguments'=>['x'=>2]]]]]);$id=$runner->start('agents.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='FAILED'&&count($detail['inference']['calls'])===1);
    echo "[OK] Agotamiento de iteraciones detiene nuevas consultas\n";

    $uid=RunDef\Support\Uuid::v4();$rid=RunDef\Support\Uuid::v4();
    $db->execute("INSERT INTO users(id,username,display_name,password_hash,active,created_at) VALUES(:id,:name,'Agent initiator','disabled',1,NOW())",['id'=>$uid,'name'=>'agent_user_'.bin2hex(random_bytes(5))]);
    grantTestTenantMembership($db,$uid,$app['tenant_id']);
    $db->execute("INSERT INTO roles(id,code,name) VALUES(:id,:code,'Agent runtime role')",['id'=>$rid,'code'=>'AGENT_ROLE_'.bin2hex(random_bytes(5))]);
    $db->execute('INSERT INTO user_roles(user_id,role_id) VALUES(:user,:role)',['user'=>$uid,'role'=>$rid]);
    $grant=static function(string $code)use($db,$rid):void{$p=$db->fetchOne('SELECT id FROM permissions WHERE code=:code',['code'=>$code]);$pid=$p['id']??RunDef\Support\Uuid::v4();if(!$p)$db->execute('INSERT INTO permissions(id,code,name) VALUES(:id,:code,:name)',['id'=>$pid,'code'=>$code,'name'=>$code]);$db->execute('INSERT IGNORE INTO role_permissions(role_id,permission_id) VALUES(:role,:permission)',['role'=>$rid,'permission'=>$pid]);};
    $grant('runtime.process.execute:agents.run');
    $human=new ExecutionContext(['application_id'=>$app['id'],'environment'=>'testing','tenant'=>$app['tenant_id']??'default','user'=>['id'=>$uid],'system'=>true,'permissions'=>['ADMIN']]);
    $publish([$calc]);$before=count($fixture->state()['calls']);$id=$runner->start('agents.run',[],$human);$drain();$assert($runner->inspect($id,$system)['status']==='FAILED'&&count($fixture->state()['calls'])===$before);
    $grant('runtime.agent.execute:agents.worker');$id=$runner->start('agents.run',[],$human);$drain();$assert($runner->inspect($id,$system)['status']==='FAILED'&&count($fixture->state()['calls'])===$before);
    echo "[OK] Ejecutar proceso no concede agente ni modelo; contexto público no eleva permisos\n";
    $grant('runtime.llm.invoke:agents.model');$grant('runtime.data.create:agents.item');$publish([$write]);
    $fixture->plan([['output'=>['decision'=>['action'=>'tool','tool'=>'create_item','arguments'=>['data'=>['name'=>'revoked write']]]]]]);
    $id=$runner->start('agents.run',[],$human);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='APPROVAL');
    $db->execute("DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=:role AND p.code='runtime.data.create:agents.item'",['role'=>$rid]);
    $runner->command($id,'approval',['expected_revision'=>$detail['revision'],'digest'=>$detail['waiting']['digest'],'approved'=>true],$system);$drain();
    $assert($runner->inspect($id,$system)['status']==='FAILED');$assert((int)$db->fetchOne('SELECT COUNT(*) AS n FROM objects WHERE entity_id=:id',['id'=>$entity['id']])['n']===1);
    echo "[OK] Aprobación no restaura permisos de escritura revocados\n";

    $bad=$repo->require('agents.worker');$bad['payload']['tools']=[array_merge($write,['approval_required'=>false])];$validation=$c->get('compiler')->validate($bad);$assert(!$validation['valid']);
    echo "[OK] Definición de agente no puede habilitar escrituras sin aprobación\n";
}finally{$fixture->close();$apps->delete($app['id']);}
echo "Resultado: agent runtime OK\n";
