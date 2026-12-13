<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
use RunDef\Runtime\Experiments\PythonSandbox;
use RunDef\Runtime\Experiments\ExperimentFailure;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\RuntimeFactory;
require __DIR__.'/support/InferenceFixture.php';
require __DIR__.'/support/research_fixture.php';
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');if($db->fetchOne('SELECT DATABASE() AS name')['name']!==getenv('VALIDATION_DATABASE'))throw new RuntimeException('Usar runner aislado.');
$assert=static function(bool$v,string$m='Experiment assertion failed'):void{if(!$v)throw new RuntimeException($m);};$reject=static function(callable$f)use($assert):void{$failed=false;try{$f();}catch(RuntimeException$e){$failed=true;}$assert($failed,'Se esperaba rechazo.');};
$limits=['cpu_seconds'=>1,'wall_seconds'=>3,'memory_mb'=>128,'output_bytes'=>4096,'max_executions'=>1];$sandbox=new PythonSandbox();
$probe= <<<'CODE'
def run(data):
    import os, socket, subprocess, resource
    blocked=[]
    for operation in [lambda:open('/etc/passwd').read(),lambda:open(data['private']).read(),lambda:open(data['private'],'w'),lambda:socket.socket(),lambda:os.fork(),lambda:subprocess.run(['/bin/true']),lambda:os.kill(os.getppid(),0),lambda:resource.prlimit(os.getppid(),resource.RLIMIT_CPU)]:
        try: operation(); blocked.append(False)
        except (PermissionError, OSError): blocked.append(True)
    descriptors=[]
    for number in range(3,32):
        try: os.fstat(number); descriptors.append(number)
        except OSError: pass
    return {'blocked':blocked,'descriptors':descriptors,'environment':dict(os.environ)}
CODE;
$canary=tempnam(sys_get_temp_dir(),'experiment-canary-');file_put_contents($canary,'private-canary');
try{$out=$sandbox->execute($probe,['private'=>$canary],$limits,time()+5);$assert(count($out['output']['blocked'])===8&&!in_array(false,$out['output']['blocked'],true)&&$out['output']['descriptors']===[]&&$out['output']['environment']===[]&&file_get_contents($canary)==='private-canary');}finally{unlink($canary);}
$reject(fn()=>$sandbox->execute('def run(data):\n    return {}'."\n",[],$limits,time()+5));
$reject(fn()=>$sandbox->execute("def run(data):\n    while True: pass",[],$limits,time()+5));
$reject(fn()=>$sandbox->execute("def run(data):\n    print('x'*1000000)\n    return {}",[],$limits,time()+5));
$reject(fn()=>$sandbox->execute("def run(data):\n    x=bytearray(256*1024*1024)\n    return {}",[],$limits,time()+5));
echo "[OK] Kernel bloquea archivos, red, procesos, señales, límites del padre y FDs heredados; CPU, memoria y salida acotadas\n";
$app=$c->get('applications')->create('research_'.bin2hex(random_bytes(5)),'Investigación matemática');$other=$c->get('applications')->create('research_other_'.bin2hex(random_bytes(5)),'Other');$repo=new DefinitionRepository($db,$app['id']);$fixture=new InferenceFixture();$config=$c->get('config');$config['experiments']['enabled']=true;$config['ai_runtime']['endpoints']['openai']=$fixture->url.'/openai';$factory=new RuntimeFactory($db,$c->get('releases'),$config);$runner=new ProcessRunner($db,$factory,$app['id'],'testing');$system=ExecutionContext::system(['application_id'=>$app['id']]);$admin=$db->fetchOne("SELECT id FROM users WHERE username='admin'");$human=new ExecutionContext(['application_id'=>$app['id'],'tenant'=>$app['tenant_id'],'environment'=>'testing','user'=>$admin]);
$drain=static function()use($runner){for($i=0;$i<80&&$runner->tick()!==null;$i++){}};
$start=static function(string$code)use($fixture,$runner,$system,$drain):array{$fixture->plan([['output'=>['decision'=>['action'=>'final','output'=>['code'=>$code]]]]]);$id=$runner->start('research.investigate',['goal'=>'Buscar un contraejemplo dentro del intervalo publicado.'],$system);$drain();return[$id,$runner->inspect($id,$system)];};
$approve=static function(string$id,array$d,bool$allowed=true)use($runner,$human){$runner->command($id,'approval',['expected_revision'=>$d['revision'],'digest'=>$d['waiting']['digest'],'approved'=>$allowed],$human);};
try{
 $factory->build($app['id'])['secrets']->put('model','fake-research-key','LLM_OPENAI');$repo->save(['namespace'=>'research','code'=>'model','type'=>'LLM_MODEL','name'=>'Fixture model','payload'=>['provider'=>'openai','model'=>'fixture','secret_ref'=>'secret:model','max_input_tokens'=>12000,'max_output_tokens'=>2048,'context_window'=>16000,'timeout_seconds'=>5,'attempts'=>1,'tariff'=>['version'=>'fixture','currency'=>'USD','input_microusd_per_token'=>1,'output_microusd_per_token'=>1]]]);
 foreach(researchDefinitions()as$definition)$repo->save($definition);
 $release=$c->get('releases')->prepare($app['id'],'testing','Research fixture',$admin);$c->get('releases')->activate($app['id'],'testing',$release['id'],$release['digest'],0,$admin);
 $disabled=$config;$disabled['experiments']['enabled']=false;$count=count($fixture->state()['calls']);$reject(fn()=>(new ProcessRunner($db,new RuntimeFactory($db,$c->get('releases'),$disabled),$app['id'],'testing'))->start('research.investigate',['goal'=>'Disabled'],$system));$assert(count($fixture->state()['calls'])===$count);
 [$id,$d]=$start(researchCode());$assert($d['status']==='APPROVAL',json_encode($d['error']));$assert($d['waiting']['request']['code_sha256']===hash('sha256',researchCode()));$assert(count($d['effects'])===1);
 $reject(fn()=>$runner->command($id,'approval',['expected_revision'=>$d['revision'],'digest'=>'tampered','approved'=>true],$human));$approve($id,$d);$drain();$done=$runner->inspect($id,$system);
 $assert($done['status']==='COMPLETED',json_encode($done['error']));$assert($done['result']['n']===40&&$done['result']['value']===1681&&$done['result']['factor']===41&&$done['result']['verdict']==='COUNTEREXAMPLE_VERIFIED');
 $effects=array_values(array_filter($done['effects'],static fn($e)=>($e['request']['kind']??'')==='experiment'));
 if(!$effects)$effects=array_values(array_filter($done['effects'],static fn($e)=>str_contains($e['request_json']??'','experiment')));
 $effect=$db->fetchOne("SELECT * FROM process_run_effects WHERE instance_id=:id AND JSON_UNQUOTE(JSON_EXTRACT(request_json,'$.kind'))='experiment'",['id'=>$id]);$request=json_decode($effect['request_json'],true);$receipt=json_decode($effect['result_json'],true);
 $graph=$factory->build($app['id']);$graph['experiments']->verifyReceipt($request,$receipt,$id,$effect['id']);$false=$receipt;$false['output']['factor']=43;$reject(fn()=>$graph['experiments']->verifyReceipt($request,$false,$id,$effect['id']));
 $reject(fn()=>$factory->build($other['id'])['experiments']->verifyReceipt($request,$receipt,$id,$effect['id']));
 foreach([['n'=>40,'value'=>1681,'factor'=>1],['n'=>40,'value'=>1681,'factor'=>43],['n'=>50,'value'=>1681,'factor'=>41]]as$certificate)$assert($graph['rules']->execute('research.verify_certificate',['certificate'=>$certificate],$system)['result']===false);
 echo "[OK] Objetivo → agente → código aprobado → experimento real → verificador independiente: n=40, 1681=41×41\n";
 $modelCount=count($fixture->state()['calls']);$replay=$runner->start('research.replay',['goal'=>'Reproducir sin nuevos modelos','code'=>researchCode()],$system);$drain();$pending=$runner->inspect($replay,$system);$assert($pending['status']==='APPROVAL');$approve($replay,$pending);$drain();$replayed=$runner->inspect($replay,$system);$assert($replayed['status']==='COMPLETED'&&count($fixture->state()['calls'])===$modelCount&&$replayed['result']['execution']['code_sha256']===$receipt['code_sha256']);

 $countRows=static fn()=>count($graph['data']->list('research.evidence',$system,100));$before=$countRows();
 [$bad,$bd]=$start("def run(data):\n    return {'n':40,'value':1681,'factor':43}");$approve($bad,$bd);$drain();$assert($runner->inspect($bad,$system)['status']==='FAILED'&&$countRows()===$before);
 [$unsafe,$ud]=$start("def run(data):\n    return {'n':int(open('/etc/passwd').read()),'value':1681,'factor':41}");$approve($unsafe,$ud);$drain();$assert($runner->inspect($unsafe,$system)['status']==='FAILED'&&$countRows()===$before);
 [$rejected,$rd]=$start(researchCode());$approve($rejected,$rd,false);$drain();$assert($runner->inspect($rejected,$system)['status']==='REJECTED');
 $missing=$receipt;$missing['effect_id']='missing';$reject(fn()=>$graph['experiments']->verifyReceipt($request,$missing,$id,'missing'));
 echo "[OK] Certificado falso, código inseguro, rechazo y recibos inventados no producen evidencia aceptada; perfil desactivado no consume LLM\n";
 if(getenv('RUNDEF_BROWSER_MODULE')){require __DIR__.'/support/research_browser.php';$dir=dirname(__DIR__).'/browser-evidence';mkdir($dir,0700);[$browserRun,$pending]=$start(researchCode());$assert($pending['status']==='APPROVAL');researchBrowser($runner,$browserRun,$app['id'],$dir);echo "[OK] Código aprobado en navegador y certificado visible en la aplicación\n";}

}finally{$fixture->close();$c->get('applications')->delete($app['id']);$c->get('applications')->delete($other['id']);}
echo "Resultado: experiments OK\n";
