<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(getenv('RUNDEF_LIVE_RESEARCH')!=='1')throw new RuntimeException('Usar --live-research en el runner aislado.');
use RunDef\Knowledge\DefinitionRepository;
use RunDef\AI\Build\BundlePolicy;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\Durable\ProcessRunner;
require __DIR__.'/support/research_fixture.php';
require __DIR__.'/support/research_browser.php';
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$database=$db->fetchOne('SELECT DATABASE() AS name')['name'];
if(!preg_match('/^rundeftest[0-9a-f]{12}$/',$database)||$database!==getenv('VALIDATION_DATABASE'))throw new RuntimeException('La aceptación requiere base descartable.');
$directory=dirname(__DIR__).'/live-evidence';mkdir($directory,0700);$write=static fn(string$name,array$data)=>file_put_contents($directory.'/'.$name.'.json',json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
$app=$c->get('applications')->create('research_acceptance_'.bin2hex(random_bytes(5)),'Investigación matemática — piloto descartable','research-'.bin2hex(random_bytes(6)));$repo=new DefinitionRepository($db,$app['id']);$factory=$c->get('runtime_factory');$actor=$db->fetchOne("SELECT id FROM users WHERE username='admin'");$context=ExecutionContext::system(['application_id'=>$app['id'],'tenant'=>$app['tenant_id']]);$runner=new ProcessRunner($db,$factory,$app['id'],'testing');
$report=['passed'=>false,'publication'=>'DISPOSABLE_DATABASE_ONLY','core_changes'=>'NOT_REQUESTED','max_model_calls'=>1,'cost_policy'=>'OBSERVED','cost_status'=>'UNKNOWN_PLAN','hard_token_or_cost_ceiling'=>false,'approval_mode'=>'Browser simulates administrator review in disposable installation only.'];
try{
 $repo->save(['namespace'=>'research','code'=>'model','type'=>'LLM_MODEL','name'=>'Codex — investigación','payload'=>['provider'=>'codex_cli','model'=>'default','budget_policy'=>'OBSERVED','instructions'=>'Entregá la salida estructurada solicitada. El código Python va como texto puro, sin cercos Markdown. Sin herramientas nativas.','max_input_tokens'=>20000,'max_output_tokens'=>2048,'context_window'=>25000,'timeout_seconds'=>90,'attempts'=>1]]);
 foreach(researchDefinitions()as$d)$repo->save($d);
 $release=$c->get('releases')->prepare($app['id'],'testing','Piloto matemático descartable',$actor);$c->get('releases')->activate($app['id'],'testing',$release['id'],$release['digest'],0,$actor);$source=BundlePolicy::sourceDigest($repo);
 $goal='Investigar si n²+n+41 es primo para todos los enteros n entre 0 y 50. Escribí y ejecutá un algoritmo que busque un contraejemplo y devuelva n, valor y un divisor propio. La comprobación independiente decidirá si el resultado es válido.';
 $write('criteria',['goal'=>$goal,'hypothesis'=>'n²+n+41 primo para todos n=0..50','acceptance'=>['Una sola inferencia, código Python y entradas aprobados antes de ejecutar.','El worker no puede leer claves/datos del host, escribir archivos, usar red o crear procesos.','n entero en [0,50], valor=n*n+n+41, 1<factor<valor y valor%factor=0.','El verificador es una RULE publicada independiente del modelo.','Recibo, código y entradas con hashes; resultado visible y contexto durable.'],'limits'=>['model_calls'=>1,'model_timeout_seconds'=>90,'cpu_seconds'=>1,'wall_seconds'=>3,'memory_mb'=>128,'output_bytes'=>4096]]);
 $id=$runner->start('research.investigate',['goal'=>$goal],$context);$report['run_id']=$id;
 for($i=0;$i<80&&$runner->tick()!==null;$i++){}
 $pending=$runner->inspect($id,$context);$write('pending',$pending);
 if($pending['status']!=='APPROVAL'||!isset($pending['waiting']['request']['code']))throw new RuntimeException('No llegó a revisión de código.');
 file_put_contents($directory.'/candidate.py',$pending['waiting']['request']['code']);
 $report['browser']=researchBrowser($runner,$id,$app['id'],$directory);
 $done=$runner->inspect($id,$context);$write('run',$done);$report['status']=$done['status'];$report['inference']=$done['inference'];$report['result']=$done['result'];$report['source_unchanged']=BundlePolicy::sourceDigest($repo)===$source;
 $experiment=array_values(array_filter($done['effects'],static fn($effect)=>($effect['request']['kind']??'')==='experiment'));
 $report['experiment_count']=count($experiment);$report['code_sha256']=$experiment[0]['result']['code_sha256']??null;
 $report['passed']=$done['status']==='COMPLETED'&&count($done['inference']['calls'])===1&&count($experiment)===1&&$report['source_unchanged']&&$report['browser']['passed']&&($done['result']['verdict']??null)==='COUNTEREXAMPLE_VERIFIED';
}catch(Throwable$error){$report['error']=$error->getMessage();}
finally{$report['cleanup']='Runner removes the disposable database, restricted database user and working copy.';$write('result',$report);}
echo 'Resultado: investigación real '.($report['passed']?'OK':'INCOMPLETA').PHP_EOL;exit($report['passed']?0:1);
