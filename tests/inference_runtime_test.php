<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\RuntimeFactory;
require __DIR__.'/support/InferenceFixture.php';
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$apps=$c->get('applications');$releases=$c->get('releases');$app=$apps->create('inference_'.bin2hex(random_bytes(4)),'Inference contracts');$repo=new DefinitionRepository($db,$app['id']);$fixture=new InferenceFixture();$config=$c->get('config');$config['ai_runtime']['endpoints']=['openai'=>$fixture->url.'/openai','anthropic'=>$fixture->url.'/anthropic'];$factory=new RuntimeFactory($db,$releases,$config);$runner=new ProcessRunner($db,$factory,$app['id'],'testing');$system=ExecutionContext::system();$generation=0;
$assert=static function(bool $v,string $message='Aserción fallida'):void{if(!$v)throw new RuntimeException($message);};
$schema=['type'=>'object','properties'=>['answer'=>['type'=>'integer']],'required'=>['answer'],'additionalProperties'=>false];
$budget=['max_tokens'=>10000,'max_cost_microusd'=>1000000,'max_calls'=>10];
$model=static function(string $provider,array $changes=[])use($repo,$factory,$app):array{
    $factory->build($app['id'])['secrets']->put('llm_'.$provider,'fake-fixture-key-'.$provider,'LLM_'.strtoupper($provider));
    return$repo->save(['namespace'=>'inference','code'=>$provider,'type'=>'LLM_MODEL','name'=>$provider,'payload'=>array_replace(['provider'=>$provider,'model'=>'fixture-model','secret_ref'=>'secret:llm_'.$provider,'instructions'=>'Return the requested structured JSON.','max_input_tokens'=>100,'max_output_tokens'=>64,'context_window'=>1000,'timeout_seconds'=>5,'attempts'=>1,'stream'=>false,'tariff'=>['version'=>'fixture-v1','currency'=>'USD','input_microusd_per_token'=>1,'output_microusd_per_token'=>2]],$changes)]);
};
$publish=static function(string $provider,array $limits,array $extra=[])use($repo,$db,$app,$releases,&$generation,$schema):void{
    $repo->save(['namespace'=>'inference','code'=>'run','type'=>'PROCESS','name'=>'Run','payload'=>['execution_mode'=>'DURABLE','ai_budget'=>$limits,'steps'=>array_merge([['type'=>'LLM_CALL','model_profile'=>'inference.'.$provider,'prompt'=>'Compute the answer.','output_schema'=>$schema,'result_variable'=>'reply']],$extra?:[['type'=>'RETURN','value'=>['type'=>'REFERENCE','path'=>'variables.reply.output']]])]]);
    $actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");$release=$releases->prepare($app['id'],'testing','Inference',$actor);$releases->activate($app['id'],'testing',$release['id'],$release['digest'],$generation++,$actor);
};
$drain=static function()use($runner):void{for($i=0;$i<30&&$runner->tick()!==null;$i++){}};
try{
    $authoring=new RunDef\Knowledge\AuthoringService($c->get('auth'),$repo,new RunDef\Knowledge\Compiler($repo,$db),$releases,$app['id'],'testing',$db);
    $admin=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");
    foreach([['provider'=>'openai','api_key'=>'fixture-secret-must-not-persist'],['provider'=>'openai','secret_ref'=>'fixture-secret-must-not-persist']]as$payload){
        $rejected=false;try{$authoring->save(['namespace'=>'inference','code'=>'unsafe_draft','type'=>'LLM_MODEL','name'=>'Unsafe draft','payload'=>$payload],$admin);}catch(RuntimeException $error){$rejected=true;}$assert($rejected&&$repo->find('inference.unsafe_draft')===null);
    }
    echo "[OK] Borradores rechazan claves y exigen referencias a bóveda\n";
    $model('openai');$model('anthropic');
    foreach(['openai','anthropic']as$provider)foreach([false,true]as$stream){
        $model($provider,['stream'=>$stream]);$publish($provider,$budget);$fixture->plan([['output'=>['answer'=>42]]]);$id=$runner->start('inference.run',[],$system);$drain();$detail=$runner->inspect($id,$system);
        $assert($detail['status']==='COMPLETED'&&$detail['result']===['answer'=>42],$provider.' inference failed: '.json_encode($detail['error']));$report=$detail['inference'];$assert(count($report['calls'])===1&&$report['calls'][0]['status']==='SUCCEEDED');$assert((int)$report['budgets'][0]['reserved_tokens']===30&&(int)$report['budgets'][0]['reserved_cost_microusd']===40);
        $assert(!str_contains(json_encode($detail),'fake-fixture-key'));
        echo '[OK] '.$provider.' '.($stream?'stream':'JSON').' normalizado, esquema validado y consumo reconciliado'.PHP_EOL;
    }
    $model('openai');$publish('openai',['max_tokens'=>20,'max_cost_microusd'=>1000000,'max_calls'=>10]);$fixture->plan([['output'=>['answer'=>42]]]);$before=count($fixture->state()['calls']);$id=$runner->start('inference.run',[],$system);$drain();$assert($runner->inspect($id,$system)['status']==='FAILED'&&count($fixture->state()['calls'])===$before);
    echo "[OK] Reserva insuficiente bloquea toda comunicación\n";

    $entity=$repo->save(['namespace'=>'inference','code'=>'item','type'=>'ENTITY','name'=>'Item','payload'=>['attributes'=>[['code'=>'name','name'=>'Name','data_type'=>'STRING']]]]);
    foreach([['raw_text'=>'{bad json'],['output'=>['answer'=>'wrong']],['output'=>['answer'=>1],'refusal'=>true],['output'=>['answer'=>1],'truncated'=>true]]as$reply){
        $publish('openai',$budget,[['type'=>'CREATE_ENTITY','entity'=>'inference.item','data'=>['name'=>'must not execute']]]);$fixture->plan([$reply]);$id=$runner->start('inference.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='FAILED');$assert((int)$db->fetchOne('SELECT COUNT(*) AS n FROM objects WHERE entity_id=:id',['id'=>$entity['id']])['n']===0);
    }
    echo "[OK] JSON inválido, esquema incorrecto, refusal y truncamiento no habilitan acciones\n";

    $publish('openai',$budget);$fixture->plan([['output'=>['answer'=>5],'no_usage'=>true]]);$id=$runner->start('inference.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='COMPLETED'&&(int)$detail['inference']['budgets'][0]['reserved_tokens']===164);$assert($detail['inference']['calls'][0]['usage_json']===null);
    echo "[OK] Uso no reportado conserva toda la reserva\n";

    $model('openai',['attempts'=>2]);$publish('openai',['max_tokens'=>1000,'max_cost_microusd'=>1000000,'max_calls'=>1]);$fixture->plan([['http_status'=>429],['output'=>['answer'=>7]]]);$id=$runner->start('inference.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='FAILED'&&count($detail['inference']['calls'])===1&&(int)$detail['inference']['budgets'][0]['calls_used']===1);
    echo "[OK] Un reintento tampoco puede exceder el número de llamadas\n";

    $model('openai',['attempts'=>2]);$publish('openai',$budget);$fixture->plan([['http_status'=>429],['output'=>['answer'=>7]]]);$id=$runner->start('inference.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='COMPLETED'&&count($detail['inference']['calls'])===2&&(int)$detail['inference']['budgets'][0]['reserved_tokens']===194);
    echo "[OK] Retry permitido contabiliza por separado el intento fallido\n";

    $factory->build($app['id'])['secrets']->put('llm_openai','fake-erp-secret','GENERIC');$modelDefinition=$repo->require('inference.openai');$modelDefinition['payload']['attempts']=1;$repo->save($modelDefinition);$publish('openai',$budget);$before=count($fixture->state()['calls']);$id=$runner->start('inference.run',[],$system);$drain();$assert($runner->inspect($id,$system)['status']==='FAILED'&&count($fixture->state()['calls'])===$before);
    echo "[OK] Secreto de otro propósito no puede utilizarse como credencial LLM\n";

    $model('openai');$publish('openai',['max_tokens'=>10000,'max_cost_microusd'=>1000000,'max_calls'=>1]);
    $id=$runner->start('inference.run',[],$system);
    $effectIds=[RunDef\Support\Uuid::v4(),RunDef\Support\Uuid::v4()];$token=str_repeat('a',64);
    foreach($effectIds as$ordinal=>$eid)$db->execute("INSERT INTO process_run_effects(id,instance_id,ordinal,status,intent_digest,request_json,lease_token,lease_until,created_at,updated_at) VALUES(:id,:run,:ordinal,'STARTED',:digest,'{}',:token,:lease,NOW(),NOW())",['id'=>$eid,'run'=>$id,'ordinal'=>900+$ordinal,'digest'=>str_repeat('b',64),'token'=>$token,'lease'=>time()+60]);
    $db2=new RunDef\Core\Database\Database(require dirname(__DIR__).'/config/database.php');$db2->pdo()->beginTransaction();
    try{
        $db2->fetchOne('SELECT calls_used FROM ai_execution_budgets WHERE id=:id',['id'=>$id]);
        $profile=$repo->require('inference.openai')['payload'];(new RunDef\AI\Runtime\BudgetLedger($db))->reserve($id,$effectIds[0],$token,$id,'inference.openai',$profile);
        $rejected=false;try{(new RunDef\AI\Runtime\BudgetLedger($db2))->reserve($id,$effectIds[1],$token,$id,'inference.openai',$profile);}catch(RunDef\AI\Runtime\InferenceException $error){$rejected=$error->reason==='BUDGET_EXCEEDED';}$assert($rejected);
    }finally{$db2->pdo()->rollBack();}
    $runner->command($id,'cancel',['expected_revision'=>0],$system);
    echo "[OK] Reserva usa balance actual incluso con snapshot previo en otra conexión\n";

    $model('openai',['timeout_seconds'=>1]);$publish('openai',$budget);$fixture->plan([['output'=>['answer'=>8],'sleep_ms'=>1500]]);$id=$runner->start('inference.run',[],$system);$runner->tick();$detail=$runner->inspect($id,$system);$assert($detail['status']==='OUTCOME_UNKNOWN'&&(int)$detail['inference']['budgets'][0]['reserved_tokens']===164);$assert($runner->tick()===null);
    $runner->command($id,'resolve',['expected_revision'=>$detail['revision'],'digest'=>$detail['effects'][0]['intent_digest'],'decision'=>'FAILED','evidence'=>'Fixture connection timed out; no tool was executed.'],$system);
    echo "[OK] Timeout mantiene consumo conservador y no repite consultas\n";
}finally{$fixture->close();$apps->delete($app['id']);}
echo "Resultado: inference runtime OK\n";
