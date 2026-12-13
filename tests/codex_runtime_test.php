<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\RuntimeFactory;
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$apps=$c->get('applications');$releases=$c->get('releases');$app=$apps->create('codex_runtime_'.bin2hex(random_bytes(4)),'Codex runtime contracts');$repo=new DefinitionRepository($db,$app['id']);$tmp=sys_get_temp_dir().'/rundef-fake-codex-'.bin2hex(random_bytes(8));mkdir($tmp,0700);mkdir($tmp.'/auth',0700);file_put_contents($tmp.'/auth/auth.json','{"fixture_auth":true}');file_put_contents($tmp.'/auth/config.toml','must-not-copy');file_put_contents($tmp.'/state.json',json_encode(['calls'=>[],'plan'=>[]]));
$fake=<<<'SCRIPT'
#!/usr/bin/php8.2
<?php
$statePath=__DIR__.'/state.json';
if(in_array('--version',$argv,true)){echo "codex-cli 0.171.0\n";exit;}
$state=json_decode(file_get_contents($statePath),true);$plan=array_shift($state['plan'])??['output'=>['ok'=>true]];
$schema=$argv[array_search('--output-schema',$argv,true)+1]??'';$answer=$argv[array_search('--output-last-message',$argv,true)+1]??'';$prompt=stream_get_contents(STDIN);
$state['calls'][]=['args'=>$argv,'cwd'=>getcwd(),'prompt'=>$prompt,'env_keys'=>array_keys(getenv()),'has_config'=>is_file(getenv('CODEX_HOME').'/config.toml'),'auth_mode'=>fileperms(getenv('CODEX_HOME').'/auth.json')&0777,'home'=>getenv('HOME'),'codex_home'=>getenv('CODEX_HOME'),'schema'=>json_decode(file_get_contents($schema),true)];
file_put_contents($statePath,json_encode($state,JSON_THROW_ON_ERROR));
if(!empty($plan['refresh_auth']))file_put_contents(getenv('CODEX_HOME').'/auth.json','{"fixture_auth":true,"refreshed":true}');
if(isset($plan['sleep_ms']))usleep($plan['sleep_ms']*1000);
$text=$plan['raw_text']??json_encode($plan['output']??['ok'=>true]);file_put_contents($answer,$text);
echo json_encode(['type'=>'thread.started','thread_id'=>'fixture-thread'])."\n";
echo json_encode(['type'=>'item.completed','item'=>['type'=>$plan['item_type']??'agent_message','text'=>$text]])."\n";
if(!($plan['no_usage']??false))echo json_encode(['type'=>'turn.completed','usage'=>['input_tokens'=>$plan['input_tokens']??20,'output_tokens'=>$plan['output_tokens']??10]])."\n";
SCRIPT;
file_put_contents($tmp.'/codex',$fake);chmod($tmp.'/codex',0700);
$config=$c->get('config');$config['ai_runtime']['codex']=['codex_bin'=>$tmp.'/codex','codex_home'=>$tmp.'/auth','required_version'=>'0.171.0','allow_observed'=>true];$factory=new RuntimeFactory($db,$releases,$config);$runner=new ProcessRunner($db,$factory,$app['id'],'testing');$system=ExecutionContext::system();$generation=0;
$assert=static function(bool $v,string $m='Aserción fallida'):void{if(!$v)throw new RuntimeException($m);};
$plan=static function(array $items)use($tmp):void{$state=json_decode(file_get_contents($tmp.'/state.json'),true);$state['plan']=$items;file_put_contents($tmp.'/state.json',json_encode($state));};
$publish=static function(string $mode='OBSERVED',array $changes=[])use($repo,$db,$releases,$app,&$generation):void{
    $repo->save(['namespace'=>'codex_rt','code'=>'model','type'=>'LLM_MODEL','name'=>'Codex','payload'=>array_replace(['provider'=>'codex_cli','model'=>'default','instructions'=>'Return valid JSON.','max_input_tokens'=>1000,'max_output_tokens'=>128,'context_window'=>2000,'timeout_seconds'=>5,'attempts'=>1,'budget_policy'=>'OBSERVED'],$changes)]);
    $repo->save(['namespace'=>'codex_rt','code'=>'run','type'=>'PROCESS','name'=>'Run','payload'=>['execution_mode'=>'DURABLE','ai_budget'=>['enforcement'=>$mode,'max_tokens'=>10000,'max_cost_microusd'=>0,'max_calls'=>2],'steps'=>[['type'=>'LLM_CALL','model_profile'=>'codex_rt.model','prompt'=>'Answer OK','output_schema'=>['type'=>'object','properties'=>['ok'=>['type'=>'boolean']],'required'=>['ok'],'additionalProperties'=>false],'result_variable'=>'reply'],['type'=>'RETURN','value'=>['type'=>'VARIABLE','name'=>'reply']]]]]);
    $actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");$r=$releases->prepare($app['id'],'testing','Codex',$actor);$releases->activate($app['id'],'testing',$r['id'],$r['digest'],$generation++,$actor);
};
$drain=static function()use($runner):void{for($i=0;$i<20&&$runner->tick()!==null;$i++){}};
try{
    $publish('STRICT');$id=$runner->start('codex_rt.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='FAILED');$state=json_decode(file_get_contents($tmp.'/state.json'),true);$assert(count($state['calls'])===0);
    echo "[OK] Presupuesto estricto rechaza Codex antes de iniciar el CLI\n";
    $publish();$plan([['output'=>['ok'=>true],'refresh_auth'=>true]]);$id=$runner->start('codex_rt.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='COMPLETED',$detail['error']['message']??'Codex did not complete');$assert($detail['result']['output']===['ok'=>true]&&$detail['result']['budget_enforcement']==='OBSERVED'&&$detail['result']['cost_status']==='UNKNOWN_PLAN');$assert((int)$detail['inference']['budgets'][0]['reserved_tokens']===30&&$detail['inference']['calls'][0]['cost_status']==='UNKNOWN_PLAN');
    $assert((json_decode(file_get_contents($tmp.'/auth/auth.json'),true)['refreshed']??false)===true);
    $state=json_decode(file_get_contents($tmp.'/state.json'),true);$call=$state['calls'][0];
    foreach(['RUNDEF_MASTER_KEY','RUNDEF_ADMIN_PASSWORD','OPENAI_API_KEY','RUNDEF_AI_API_KEY','MYSQL_PWD']as$key)$assert(!in_array($key,$call['env_keys'],true));
    $assert(!$call['has_config']&&$call['auth_mode']===0600&&in_array('--ignore-user-config',$call['args'],true)&&in_array('mcp_servers={}',$call['args'],true)&&in_array('web_search="disabled"',$call['args'],true)&&in_array('view_image',$call['args'],true));$assert(!is_dir($call['cwd'])&&!is_dir($call['codex_home']));
    echo "[OK] Codex observado normaliza salida/uso y elimina credenciales temporales sin heredar secretos\n";
    $publish();$plan([['output'=>['ok'=>true],'output_tokens'=>2000]]);$id=$runner->start('codex_rt.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='FAILED'&&(int)$detail['inference']['budgets'][0]['reserved_tokens']===2020);
    echo "[OK] Exceso observado se registra completo y detiene acciones posteriores\n";
    $publish();$plan([['output'=>['ok'=>true],'no_usage'=>true]]);$id=$runner->start('codex_rt.run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='COMPLETED'&&$detail['result']['usage_estimated']&&(int)$detail['inference']['budgets'][0]['reserved_tokens']===1128);
    echo "[OK] Uso ausente conserva reserva sin inventar costo monetario\n";
    $publish();$plan([['output'=>['ok'=>true],'item_type'=>'command_execution']]);$id=$runner->start('codex_rt.run',[],$system);$runner->tick();$detail=$runner->inspect($id,$system);$assert($detail['status']==='OUTCOME_UNKNOWN');$runner->command($id,'resolve',['expected_revision'=>$detail['revision'],'digest'=>$detail['effects'][0]['intent_digest'],'decision'=>'FAILED','evidence'=>'Fixture rejected forbidden CLI event.'],$system);
    echo "[OK] Evento de herramienta ajena impide aceptar la respuesta del CLI\n";
    $publish('OBSERVED',['timeout_seconds'=>1]);$plan([['output'=>['ok'=>true],'sleep_ms'=>3000]]);$id=$runner->start('codex_rt.run',[],$system);$runner->tick();$detail=$runner->inspect($id,$system);$assert($detail['status']==='OUTCOME_UNKNOWN');$state=json_decode(file_get_contents($tmp.'/state.json'),true);$last=end($state['calls']);$assert(!is_dir($last['cwd']));$runner->command($id,'resolve',['expected_revision'=>$detail['revision'],'digest'=>$detail['effects'][0]['intent_digest'],'decision'=>'FAILED','evidence'=>'CLI timeout: private process group terminated.'],$system);
    echo "[OK] Timeout termina el CLI y limpia su espacio privado\n";
    $publish();
    $repo->save(['namespace'=>'codex_rt','code'=>'calc','type'=>'FUNCTION','name'=>'Calc','payload'=>['expression'=>7]]);
    $object=static fn(array $props)=>['type'=>'object','properties'=>$props,'required'=>array_keys($props),'additionalProperties'=>false];
    $repo->save(['namespace'=>'codex_rt','code'=>'worker','type'=>'AGENT','name'=>'Codex agent','payload'=>['model_profile'=>'codex_rt.model','instructions'=>'Use the declared tool then answer.','input_schema'=>$object(['question'=>['type'=>'string']]),'output_schema'=>$object(['ok'=>['type'=>'boolean']]),'tools'=>[['name'=>'calc','kind'=>'function.execute','reference'=>'codex_rt.calc','input_schema'=>$object(['x'=>['type'=>'integer']]),'output_schema'=>['type'=>'number']]],'max_iterations'=>3,'budget'=>['max_tokens'=>10000,'max_cost_microusd'=>0,'max_calls'=>3]]]);
    $repo->save(['namespace'=>'codex_rt','code'=>'agent_run','type'=>'PROCESS','name'=>'Codex agent run','payload'=>['execution_mode'=>'DURABLE','ai_budget'=>['enforcement'=>'OBSERVED','max_tokens'=>10000,'max_cost_microusd'=>0,'max_calls'=>3],'steps'=>[['type'=>'AGENT_RUN','agent'=>'codex_rt.worker','inputs'=>['question'=>'Compute'],'result_variable'=>'result'],['type'=>'RETURN','value'=>['type'=>'VARIABLE','name'=>'result']]]]]);
    $actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");$release=$releases->prepare($app['id'],'testing','Codex agent',$actor);$releases->activate($app['id'],'testing',$release['id'],$release['digest'],$generation++,$actor);
    $plan([['output'=>['decision'=>['action'=>'tool','tool'=>'calc','arguments'=>['x'=>1]]]],['output'=>['decision'=>['action'=>'final','output'=>['ok'=>true]]]]]);
    $id=$runner->start('codex_rt.agent_run',[],$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='COMPLETED'&&$detail['result']['output']===['ok'=>true]);
    foreach($detail['inference']['budgets']as$budget)$assert($budget['enforcement']==='OBSERVED'&&(int)$budget['calls_used']===2);
    echo "[OK] Mismo agente y dispatcher funcionan con Codex y presupuesto observado heredado\n";

}finally{$apps->delete($app['id']);foreach(array_merge(glob($tmp.'/auth/*'),glob($tmp.'/auth/.rundef-*'))as$file)unlink($file);rmdir($tmp.'/auth');foreach(glob($tmp.'/*')as$file)unlink($file);rmdir($tmp);}
echo "Resultado: codex runtime OK\n";
