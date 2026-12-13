<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\RuntimeFactory;
require __DIR__.'/support/InferenceFixture.php';
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$apps=$c->get('applications');$releases=$c->get('releases');$app=$apps->create('math_paper_'.bin2hex(random_bytes(4)),'Mathematical paper');$repo=new DefinitionRepository($db,$app['id']);$fixture=new InferenceFixture();$config=$c->get('config');$config['ai_runtime']['endpoints']['openai']=$fixture->url.'/openai';$factory=new RuntimeFactory($db,$releases,$config);$system=ExecutionContext::system(['application_id'=>$app['id'],'tenant'=>$app['tenant_id']]);$assert=static function(bool$v,string$m='Assertion failed'):void{if(!$v)throw new RuntimeException($m);};
$proof=['title'=>'Por qué 2 + 2 = 4','proposition'=>['left'=>'2 + 2','right'=>'4'],'steps'=>[
 ['from'=>'2+2','to'=>'S(2+1)','rule'=>'ADD_SUCCESSOR','path'=>[],'explanation'=>'Como 2 es el sucesor de 1, se aplica la definición recursiva de la suma.'],
 ['from'=>'S(2+1)','to'=>'S(S(2+0))','rule'=>'ADD_SUCCESSOR','path'=>[0],'explanation'=>'Se vuelve a aplicar la definición recursiva al segundo sumando.'],
 ['from'=>'S(S(2+0))','to'=>'S(S(2))','rule'=>'ADD_ZERO','path'=>[0,0],'explanation'=>'La suma de un natural y cero es el mismo natural.'],
 ['from'=>'S(S(2))','to'=>'4','rule'=>'NORMALIZE_NUMERAL','path'=>[],'explanation'=>'Dos sucesores aplicados al numeral dos forman el numeral cuatro.'],
]];
$engine=new RunDef\Runtime\Mathematics\PeanoProofVerifier();$verified=$engine->verify($proof,['left'=>'2+2','right'=>'4']);$assert($verified['verified']&&count($verified['steps'])===4&&$verified['steps'][0]['path']===[]&&$verified['steps'][2]['path']===[0,0]);
$wrong=$proof;$wrong['steps'][1]['path']=[1];$failed=false;try{$engine->verify($wrong,['left'=>'2+2','right'=>'4']);}catch(RuntimeException$e){$failed=true;}$assert($failed,'Verifier accepted an invalid rewrite path.');
$wrong=$proof;$wrong['proposition']['right']='5';$failed=false;try{$engine->verify($wrong,['left'=>'2+2','right'=>'4']);}catch(RuntimeException$e){$failed=true;}$assert($failed,'Verifier accepted a different theorem.');

try{
    $factory->build($app['id'])['secrets']->put('proof_key','fixture-proof-secret','LLM_OPENAI');$package=json_decode(file_get_contents(dirname(__DIR__).'/app/definitions/mathematical-proof-paper.json'),true,128,JSON_THROW_ON_ERROR);
    foreach($package['definitions']as$definition){if($definition['type']==='LLM_MODEL')$definition['payload']=array_replace($definition['payload'],['provider'=>'openai','model'=>'fixture-model','secret_ref'=>'secret:proof_key','stream'=>false,'timeout_seconds'=>20,'budget_policy'=>'STRICT','tariff'=>['version'=>'fixture','currency'=>'USD','input_microusd_per_token'=>0,'output_microusd_per_token'=>0]]);$repo->save($definition);}
    $actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");$release=$releases->prepare($app['id'],'testing','2+2 Peano paper',$actor);$releases->activate($app['id'],'testing',$release['id'],$release['digest'],0,$actor);
    $runner=new ProcessRunner($db,$factory,$app['id'],'testing');$fixture->plan([['output'=>$proof]]);$before=(int)$db->fetchOne('SELECT COUNT(*) AS n FROM ai_inference_calls')['n'];$run=$runner->start('math.paper_2_plus_2',[],$system);
    for($i=0;$i<50&&$runner->tick()!==null;$i++){}$detail=$runner->inspect($run,$system);$assert($detail['status']==='COMPLETED','Paper process failed: '.json_encode($detail['error']));$paper=$detail['result'];$assert($paper['verified']===true&&$paper['verification']==='PEANO_ADDITION_RULES');
    $service=$factory->build($app['id'])['math_papers'];$metadata=$service->detail($paper['paper_id'],$system);$response=$service->download($paper['paper_id'],$system);$pdf=$response->body();
    $assert($response->status()===200&&$response->headers()['Content-Type']==='application/pdf'&&str_starts_with($pdf,'%PDF-1.4')&&str_contains($pdf,'ADD_SUCCESSOR')&&str_contains($pdf,'Teorema 1.')&&str_contains($pdf,'Ruta del subtermino'), 'Rendered paper is missing its formal statement, verified rewrite path or rule.');
    $assert(hash('sha256',$pdf)===$metadata['sha256']&&$metadata['proof_digest']===$paper['proof_sha256']);
    $after=(int)$db->fetchOne('SELECT COUNT(*) AS n FROM ai_inference_calls')['n'];$assert($after===$before+1&&count($detail['inference']['calls'])===1,'Verification or rendering made an additional model call.');
    $denied=new ExecutionContext(['application_id'=>$app['id'],'tenant'=>$app['tenant_id'],'environment'=>'testing','user'=>['id'=>RunDef\Support\Uuid::v4()]]);$failed=false;try{$service->download($paper['paper_id'],$denied);}catch(RunDef\Core\Security\AuthorizationException$e){$failed=true;}$assert($failed,'Unprivileged paper download was allowed.');
    echo "[OK] Codex-shaped Peano derivation is checked rule-by-rule before a PDF is stored\n";
    echo "[OK] Encrypted paper download preserves the verified formulas, hash and run authorization; only one inference was made\n";
}finally{$fixture->close();$apps->delete($app['id']);}
echo "Resultado: math paper OK\n";
