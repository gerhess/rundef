<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\Durable\ProcessRunner;
require __DIR__.'/support/research_fixture.php';require __DIR__.'/support/research_browser.php';
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');if($db->fetchOne('SELECT DATABASE() AS name')['name']!==getenv('VALIDATION_DATABASE'))throw new RuntimeException('Replay requiere runner aislado.');
$path=getenv('RUNDEF_RESEARCH_REPLAY');if(!$path||!is_file($path)||filesize($path)>16384)throw new RuntimeException('Falta código guardado.');$code=file_get_contents($path);
$app=$c->get('applications')->create('research_replay_'.bin2hex(random_bytes(5)),'Investigación matemática — reproducción');$repo=new DefinitionRepository($db,$app['id']);$dir=dirname(__DIR__).'/live-evidence';mkdir($dir,0700);$write=static fn($name,$data)=>file_put_contents($dir.'/'.$name.'.json',json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));$actor=$db->fetchOne("SELECT id FROM users WHERE username='admin'");$runner=new ProcessRunner($db,$c->get('runtime_factory'),$app['id'],'testing');$context=ExecutionContext::system(['application_id'=>$app['id']]);$report=['passed'=>false,'model_calls'=>0,'worker_uid'=>function_exists('posix_geteuid')?posix_geteuid():null,'code_sha256'=>hash('sha256',$code),'source'=>'Saved code from the real generation; no new model call.'];
try{
 foreach(researchDefinitions()as$d)if(!in_array($d['code'],['coder','investigate'],true))$repo->save($d);
 $r=$c->get('releases')->prepare($app['id'],'testing','Replay guardado',$actor);$c->get('releases')->activate($app['id'],'testing',$r['id'],$r['digest'],0,$actor);
 $id=$runner->start('research.replay',['goal'=>'Reproducir la búsqueda de contraejemplo de n²+n+41 en [0,50].','code'=>$code],$context);for($i=0;$i<30&&$runner->tick()!==null;$i++){}$write('pending',$runner->inspect($id,$context));
 $report['browser']=researchBrowser($runner,$id,$app['id'],$dir);$done=$runner->inspect($id,$context);$write('run',$done);$report['result']=$done['result'];$report['run_id']=$id;$report['passed']=$done['status']==='COMPLETED'&&count($done['inference']['calls'])===0&&$report['browser']['passed'];
}catch(Throwable$e){$report['error']=$e->getMessage();if(isset($id))$write('run',$runner->inspect($id,$context));}
finally{$write('result',$report);}
echo 'Resultado: reproducción matemática '.($report['passed']?'OK':'INCOMPLETA').PHP_EOL;exit($report['passed']?0:1);
