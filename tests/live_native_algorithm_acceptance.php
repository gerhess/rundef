<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('RUNDEF_LIVE_NATIVE_ALGORITHM')!=='1')throw new RuntimeException('Use scripts/test_isolated.py --live-native-algorithm.');

use RunDef\AI\Build\BundlePolicy;
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\Runtime\ExecutionContext;

$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$database=$db->fetchOne('SELECT DATABASE() AS name')['name'];
if(!preg_match('/^rundeftest[0-9a-f]{12}$/',$database)||$database!==getenv('VALIDATION_DATABASE'))throw new RuntimeException('Live acceptance requires the isolated disposable database.');
$directory=dirname(__DIR__).'/live-evidence';if(!is_dir($directory))mkdir($directory,0700);
$write=static function(string$name,array$value)use($directory):void{file_put_contents($directory.'/'.$name.'.json',json_encode($value,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));};
$app=$c->get('applications')->create('native_sqrt_'.bin2hex(random_bytes(6)),'Raíz cuadrada — aceptación aislada','native-sqrt-'.bin2hex(random_bytes(6)));
$repo=new DefinitionRepository($db,$app['id']);$actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin' AND active=1");
$system=ExecutionContext::system(['application_id'=>$app['id'],'tenant'=>$app['tenant_id']]);$human=new ExecutionContext(['application_id'=>$app['id'],'tenant'=>$app['tenant_id'],'environment'=>'testing','user'=>$actor]);
$repo->save(['namespace'=>'platform','code'=>'model','name'=>'Codex native metadata acceptance','type'=>'LLM_MODEL','payload'=>['provider'=>'codex_cli','model'=>'default','budget_policy'=>'OBSERVED','instructions'=>'Producí exclusivamente definiciones declarativas RunDef como JSON. No generes código fuente ni uses herramientas.','max_input_tokens'=>50000,'max_output_tokens'=>5000,'context_window'=>100000,'timeout_seconds'=>120,'attempts'=>1]]);
$repo->save(['namespace'=>'platform','code'=>'build','name'=>'Constructor declarativo','type'=>'PROCESS','payload'=>['execution_mode'=>'DURABLE','ai_budget'=>['enforcement'=>'OBSERVED','max_tokens'=>120000,'max_cost_microusd'=>0,'max_calls'=>3],'steps'=>[['type'=>'APPLICATION_BUILD','result_variable'=>'build'],['type'=>'RETURN','value'=>['type'=>'VARIABLE','name'=>'build']]]]]);
$releases=$c->get('releases');$release=$releases->prepare($app['id'],'testing','Native algorithm base',$actor);$releases->activate($app['id'],'testing',$release['id'],$release['digest'],0,$actor);
$factory=$c->get('runtime_factory');$runner=new ProcessRunner($db,$factory,$app['id'],'testing');$builder=$factory->build($app['id'])['builds'];
$root=['type'=>'VARIABLE','name'=>'root'];$square=['type'=>'ARITHMETIC','operator'=>'*','left'=>$root,'right'=>$root];
$suite=[['name'=>'RunDef procesa raiz de dos con precisión 1e-6','steps'=>[['type'=>'EXECUTE_PROCESS','process'=>'math.sqrt_approx','inputs'=>['number'=>2],'result_variable'=>'root']],
    'assertions'=>[['actual'=>['type'=>'LOGICAL','operator'=>'AND','children'=>[
        ['type'=>'COMPARISON','operator'=>'>=','left'=>$square,'right'=>1.999999],
        ['type'=>'COMPARISON','operator'=>'<=','left'=>$square,'right'=>2.000001],
    ]],'operator'=>'TRUE']]]];
$goal='Definí únicamente metadatos RunDef para un PROCESS math.sqrt_approx que recibe number y aproxima su raíz cuadrada usando operaciones aritméticas, condiciones y un ciclo WHILE nativo con max_iterations entre 1 y 50. No uses Python, código fuente, MCP ni herramientas. El proceso debe devolver un número. La entrada de aceptación será 2.';
$outcome=['passed'=>false,'provider'=>'Codex CLI','usage_policy'=>'OBSERVED; monetary cost is not guaranteed','publication'=>'NOT_REQUESTED','application'=>$app['code'],'suite_digest'=>BundlePolicy::digest($suite)];
try{
    $baseDigest=BundlePolicy::sourceDigest($repo);$job=$builder->start($goal,'platform.model','platform.build',$suite,1,$system);
    $drain=static function()use($runner):void{for($i=0;$i<180&&$runner->tick()!==null;$i++){};};$drain();$detail=$builder->detail($job['id'],$system);
    if($detail['status']!=='PLAN_REVIEW')throw new RuntimeException('The generated plan did not reach human review.');
    if(BundlePolicy::digest($detail['plan']['suite']??[])!==BundlePolicy::digest($suite))throw new RuntimeException('The model changed the fixed acceptance suite.');
    if(!empty($detail['plan']['questions'])||!empty($detail['plan']['missing_capabilities']))throw new RuntimeException('The plan has unanswered questions or missing engine capabilities.');
    $builder->reviewPlan($job['id'],['expected_revision'=>$detail['run']['revision'],'digest'=>$detail['run']['waiting']['digest'],'plan_digest'=>$detail['plan_digest'],'approved'=>true],$human);$drain();
    $detail=$builder->detail($job['id'],$system);$outcome['build_status']=$detail['status'];$outcome['plan_digest']=$detail['plan_digest'];$outcome['base_unchanged']=$releases->binding($app['id'],'testing')['release_id']===$release['id']&&BundlePolicy::sourceDigest($repo)===$baseDigest;
    $outcome['inference']=$runner->inspect($job['run_id'],$system)['inference'];
    if($detail['status']!=='CANDIDATE_REVIEW'||count($detail['attempts'])!==1)throw new RuntimeException('Codex did not produce one reviewable candidate; see private build evidence.');
    $attempt=$detail['attempts'][0];$definitions=$attempt['candidate']['definitions']??[];$process=null;
    foreach($definitions as$definition)if(($definition['type']??'')==='PROCESS'&&($definition['namespace']??'').'.'.($definition['code']??'')==='math.sqrt_approx')$process=$definition;
    if(!$process)throw new RuntimeException('Candidate lacks the requested native RunDef process.');
    $containsWhile=false;$scan=static function($node)use(&$scan,&$containsWhile):void{if(!is_array($node))return;if(strtoupper((string)($node['type']??''))==='WHILE')$containsWhile=true;foreach($node as$value)if(is_array($value))$scan($value);};$scan($process['payload']['steps']??[]);
    if(!$containsWhile)throw new RuntimeException('Candidate did not use the native WHILE capability.');
    $outcome['native_while_metadata']=true;$outcome['candidate_digest']=$attempt['candidate_digest'];$outcome['evidence_digest']=$attempt['evidence_digest'];$outcome['candidate_evidence']=$attempt['evidence'];$outcome['candidate_passed']=$attempt['evidence']['passed']??false;
    $outcome['definitions']=$definitions;$outcome['base_unchanged']=$outcome['base_unchanged']&&$releases->binding($app['id'],'testing')['release_id']===$release['id']&&BundlePolicy::sourceDigest($repo)===$baseDigest;
    $outcome['passed']=$outcome['candidate_passed']&&$outcome['base_unchanged'];$write('native-algorithm-candidate',$outcome);
}catch(Throwable$error){$outcome['error']=$error->getMessage();$write('native-algorithm-candidate',$outcome);}
$outcome['cleanup']='Disposable database and user are removed by isolated runner.';
echo json_encode($outcome,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
echo 'Resultado: aceptación algoritmo nativo '.($outcome['passed']?'OK':'INCOMPLETA').PHP_EOL;
exit($outcome['passed']?0:1);
