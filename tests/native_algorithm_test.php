<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}

use RunDef\AI\AssistantService;
use RunDef\AI\Build\BundlePolicy;
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Knowledge\DefinitionSnapshot;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\RuntimeFactory;

$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$apps=$c->get('applications');$app=$apps->create('native_algorithm_'.bin2hex(random_bytes(4)),'Native algorithm test');
$repo=new DefinitionRepository($db,$app['id']);$assert=static function(bool $value,string $message='Assertion failed'):void{if(!$value)throw new RuntimeException($message);};$reject=static function(callable $call)use($assert):void{$failed=false;try{$call();}catch(RuntimeException $error){$failed=true;}$assert($failed,'Expected bounded algorithm rejection.');};
$constant=static fn($value)=>['type'=>'CONSTANT','value'=>$value];$variable=static fn(string $name)=>['type'=>'VARIABLE','name'=>$name];$arithmetic=static fn(string $op,$left,$right)=>['type'=>'ARITHMETIC','operator'=>$op,'left'=>$left,'right'=>$right];
$process=['namespace'=>'math','code'=>'sqrt_newton','type'=>'PROCESS','name'=>'Square root by Newton iteration','description'=>'Native RunDef process, no generated source code.','payload'=>['steps'=>[
    ['type'=>'SET_VARIABLE','name'=>'estimate','value'=>['type'=>'CONDITIONAL','condition'=>['type'=>'COMPARISON','operator'=>'>','left'=>$variable('number'),'right'=>$constant(1)],'then'=>$variable('number'),'else'=>$constant(1)]],
    ['type'=>'SET_VARIABLE','name'=>'iteration','value'=>$constant(0)],
    ['type'=>'WHILE','condition'=>['type'=>'COMPARISON','operator'=>'<','left'=>$variable('iteration'),'right'=>$constant(20)],'max_iterations'=>20,'steps'=>[
        ['type'=>'SET_VARIABLE','name'=>'estimate','value'=>$arithmetic('/', $arithmetic('+',$variable('estimate'),$arithmetic('/',$variable('number'),$variable('estimate'))),$constant(2))],
        ['type'=>'SET_VARIABLE','name'=>'iteration','value'=>$arithmetic('+',$variable('iteration'),$constant(1))],
    ]],
    ['type'=>'RETURN','value'=>$variable('estimate')],
]]];
$processPatch=$process;$processPatch['payload_json']=json_encode($processPatch['payload'],JSON_THROW_ON_ERROR);unset($processPatch['payload']);
$contract=AssistantService::processStepContracts();$assert(isset($contract['WHILE']['required']['max_iterations']),'The AI authoring contract does not expose bounded WHILE.');
$snapshot=(new BundlePolicy($db))->candidate(new DefinitionSnapshot($app['id'],[]),[$processPatch]);
$repo->save($snapshot->require('math.sqrt_newton'));
$square=$arithmetic('*',$variable('root'),$variable('root'));
$repo->save(['namespace'=>'math','code'=>'sqrt_check','type'=>'RULE','name'=>'Independent square root tolerance','payload'=>['when'=>['type'=>'LOGICAL','operator'=>'AND','children'=>[
    ['type'=>'COMPARISON','operator'=>'>=','left'=>$square,'right'=>$arithmetic('-',$variable('number'),$constant(0.000001))],
    ['type'=>'COMPARISON','operator'=>'<=','left'=>$square,'right'=>$arithmetic('+',$variable('number'),$constant(0.000001))],
]],'then'=>$constant(true),'else'=>$constant(false)]]);
$engine=RuntimeFactory::engines($db,$repo);$context=ExecutionContext::system(['application_id'=>$app['id'],'tenant'=>$app['tenant_id']]);$answer=$engine['processes']->execute('math.sqrt_newton',['number'=>2],$context);
$root=$answer['result'];$checked=$engine['rules']->execute('math.sqrt_check',['root'=>$root,'number'=>2],$context);
$assert($checked['result']===true,'Native Newton iteration failed independent verification: '.json_encode([$root,$checked]));
$false=$engine['rules']->execute('math.sqrt_check',['root'=>1,'number'=>2],$context);$assert($false['result']===false,'Independent rule accepted an incorrect root.');
echo "[OK] AI metadata contract and candidate validator accept a native bounded WHILE process\n";
echo "[OK] RunDef synchronous interpreter computes sqrt(2)={$root}; independent RULE verifies tolerance and rejects a wrong answer\n";

$limitProcess=$process;$limitProcess['code']='non_terminating';$limitProcess['payload']['steps']=[['type'=>'WHILE','condition'=>$constant(true),'max_iterations'=>2,'steps'=>[]],['type'=>'RETURN','value'=>$constant(true)]];$repo->save($limitProcess);
$reject(fn()=>$engine['processes']->execute('math.non_terminating',[],$context));
$invalid=$processPatch;$invalid['code']='unbounded';$bad=json_decode($invalid['payload_json'],true,64,JSON_THROW_ON_ERROR);$bad['steps'][2]['max_iterations']=1001;$invalid['payload_json']=json_encode($bad,JSON_THROW_ON_ERROR);
$reject(fn()=>(new BundlePolicy($db))->candidate(new DefinitionSnapshot($app['id'],[]),[$invalid]));
echo "[OK] Infinite and over-limit metadata is rejected\n";
try{$apps->delete($app['id']);}catch(Throwable $error){throw$error;}
echo "Resultado: native algorithm OK\n";
