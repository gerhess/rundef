<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\Runtime\ExecutionContext;
require __DIR__.'/support/ExternalEffectFixture.php';
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$apps=$c->get('applications');$releases=$c->get('releases');
$app=$apps->create('effects_'.bin2hex(random_bytes(4)),'Durable effects');$repo=new DefinitionRepository($db,$app['id']);$runner=new ProcessRunner($db,$c->get('runtime_factory'),$app['id'],'testing');$system=ExecutionContext::system();$fixture=new ExternalEffectFixture();$generation=0;$worker=null;$log=tempnam(sys_get_temp_dir(),'rundef-worker-');
$assert=static function(bool $v,string $message='Aserción fallida'):void{if(!$v)throw new RuntimeException($message);};
$reject=static function(callable $f)use($assert):void{$caught=false;try{$f();}catch(RuntimeException $e){$caught=true;}$assert($caught);};
$publish=static function(string $mode,int $attempts=1)use($repo,$db,$app,$releases,&$generation):void{
    $repo->save(['namespace'=>'effects','code'=>'run','type'=>'PROCESS','name'=>'Run','payload'=>['execution_mode'=>'DURABLE','steps'=>[
        ['type'=>'INVOKE_CONNECTOR','connector'=>'effects.remote','inputs'=>['mode'=>$mode],'retry'=>['attempts'=>$attempts],'result_variable'=>'reply'],
        ['type'=>'RETURN','value'=>['type'=>'VARIABLE','name'=>'reply']]]]]);
    $actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");$release=$releases->prepare($app['id'],'testing','Effects',$actor);$releases->activate($app['id'],'testing',$release['id'],$release['digest'],$generation++,$actor);
};
$drain=static function()use($runner):void{for($i=0;$i<20&&$runner->tick()!==null;$i++){}};
$decision=static function(array $detail,string $decision):array{return['expected_revision'=>$detail['revision'],'digest'=>$detail['effects'][0]['intent_digest'],'decision'=>$decision,'result'=>['data'=>['value'=>'verified']],'evidence'=>'Independent fixture counter verified.'];};
try{
    $repo->save(['namespace'=>'effects','code'=>'remote','type'=>'CONNECTOR','name'=>'Remote','payload'=>['protocol'=>'REST','base_url'=>$fixture->url,'retry'=>['attempts'=>3],'operations'=>[['code'=>'default','path'=>'/apply','method'=>'POST','mode'=>'SYNC']]]]);
    $publish('normal');$id=$runner->start('effects.run',[],$system);$drain();$detail=$runner->inspect($id,$system);
    $assert($detail['status']==='COMPLETED'&&$detail['effects'][0]['status']==='COMPLETED');$assert(count($fixture->state()['calls'])===1);
    echo "[OK] Intento persistido y resultado externo confirmado\n";

    $publish('uncertain');$id=$runner->start('effects.run',[],$system);$runner->tick();$detail=$runner->inspect($id,$system);$before=count($fixture->state()['calls']);
    $assert($detail['status']==='OUTCOME_UNKNOWN'&&$before===2);$assert($runner->tick()===null&&count($fixture->state()['calls'])===$before);
    $reject(fn()=>$runner->command($id,'resolve',array_merge($decision($detail,'COMPLETED'),['digest'=>'wrong']),$system));
    $reject(fn()=>$runner->command($id,'resolve',array_merge($decision($detail,'COMPLETED'),['evidence'=>'']),$system));
    $reject(fn()=>$runner->command($id,'resolve',$decision($detail,'RETRY_NO_EFFECT'),$system));
    $runner->command($id,'resolve',$decision($detail,'COMPLETED'),$system);$drain();$assert($runner->inspect($id,$system)['status']==='COMPLETED'&&count($fixture->state()['calls'])===$before);
    echo "[OK] HTTP incierto no usa retries ocultos ni repite efecto; reconciliación exige digest y evidencia\n";

    $publish('fail_once',2);$id=$runner->start('effects.run',[],$system);$runner->tick();$detail=$runner->inspect($id,$system);$assert($detail['status']==='OUTCOME_UNKNOWN');
    $runner->command($id,'resolve',$decision($detail,'RETRY_NO_EFFECT'),$system);$drain();$detail=$runner->inspect($id,$system);$assert($detail['status']==='COMPLETED'&&(int)$detail['effects'][0]['attempt']===2);
    $calls=$fixture->state()['calls'];$assert($calls[count($calls)-1]['key']===$calls[count($calls)-2]['key']);
    echo "[OK] Reintento explícito sin efecto previo conserva clave de idempotencia y presupuesto\n";

    $publish('slow');$id=$runner->start('effects.run',[],$system);$before=count($fixture->state()['calls']);
    $worker=proc_open([PHP_BINARY,dirname(__DIR__).'/scripts/process_worker.php','--application='.$app['code'],'--limit=1'],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__));fclose($pipes[0]);
    for($i=0;$i<200&&count($fixture->state()['calls'])===$before;$i++)usleep(10000);
    $assert(count($fixture->state()['calls'])===$before+1,'Worker no envió al fixture.');
    // The instance row is unlocked during the network call: cancellation can be recorded immediately.
    $reject(fn()=>$apps->delete($app['id']));
    $detail=$runner->inspect($id,$system);$runner->command($id,'cancel',['expected_revision'=>$detail['revision']],$system);
    $assert($runner->inspect($id,$system)['status']==='CANCEL_REQUESTED');
    proc_terminate($worker,9);proc_close($worker);$worker=null;
    $db->execute('UPDATE process_run_effects SET lease_until=0 WHERE instance_id=:id',['id'=>$id]);$db->execute('UPDATE process_checkpoints SET available_epoch=0 WHERE instance_id=:id',['id'=>$id]);
    $runner->tick();$detail=$runner->inspect($id,$system);$assert($detail['status']==='OUTCOME_UNKNOWN'&&$detail['cancel_requested']);
    $runner->command($id,'resolve',$decision($detail,'COMPLETED'),$system);$assert($runner->inspect($id,$system)['status']==='CANCELLED');
    $assert(count($fixture->state()['calls'])===$before+1);
    echo "[OK] Worker muerto tras envío: lease expira sin reenvío y cancelación conserva evidencia\n";
    $workers=$runner->workers($system);$assert(count($workers)>0);
    echo "[OK] Worker CLI publica heartbeat verificable\n";
}finally{if(is_resource($worker)){proc_terminate($worker,9);proc_close($worker);}$fixture->close();unlink($log);$apps->delete($app['id']);}
echo "Resultado: durable effects OK\n";
