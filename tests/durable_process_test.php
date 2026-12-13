<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\Runtime\ExecutionContext;

$c=require dirname(__DIR__).'/bootstrap.php';
$db=$c->get('db'); $apps=$c->get('applications'); $releases=$c->get('releases');
$app=$apps->create('durable_'.bin2hex(random_bytes(4)),'Durable test');
$repo=new DefinitionRepository($db,$app['id']);
$runner=new ProcessRunner($db,$c->get('runtime_factory'),$app['id'],'testing');
$system=ExecutionContext::system();
$assert=static function(bool $v):void { if (!$v) throw new RuntimeException('Aserción fallida'); };
$reject=static function(callable $f)use($assert):void { $caught=false; try{$f();}catch(RuntimeException $e){$caught=true;} $assert($caught); };
try {
    $def=$repo->save(['namespace'=>'durable','code'=>'run','name'=>'Run','type'=>'PROCESS','payload'=>['steps'=>[
        ['type'=>'SET_VARIABLE','name'=>'answer','value'=>41],
        ['type'=>'WAIT','duration'=>3600],
        ['type'=>'LOOP','collection'=>[1,2],'item_variable'=>'item','steps'=>[['type'=>'SET_VARIABLE','name'=>'answer','value'=>['type'=>'ARITHMETIC','operator'=>'+','left'=>['type'=>'VARIABLE','name'=>'answer'],'right'=>1]]]],
        ['type'=>'WHILE','condition'=>['type'=>'COMPARISON','operator'=>'<','left'=>['type'=>'VARIABLE','name'=>'answer'],'right'=>45],'max_iterations'=>2,'steps'=>[['type'=>'SET_VARIABLE','name'=>'answer','value'=>['type'=>'ARITHMETIC','operator'=>'+','left'=>['type'=>'VARIABLE','name'=>'answer'],'right'=>1]]]],
        ['type'=>'CONDITION','condition'=>true,'then_steps'=>[['type'=>'RETURN','value'=>['type'=>'VARIABLE','name'=>'answer']]]]
    ]]]);
    $reject(fn()=>$runner->start('durable.run',[],$system));
    echo "[OK] Requiere release activo\n";
    $actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");
    $release=$releases->prepare($app['id'],'testing','First',$actor);
    $releases->activate($app['id'],'testing',$release['id'],$release['digest'],0,$actor);
    $reject(fn()=>$runner->start('durable.run',[],new ExecutionContext(['system'=>true])));
    echo "[OK] Contexto público no concede privilegios\n";
    $id=$runner->start('durable.run',[],$system);
    try {
        $db->transaction(function () use ($runner): void { $runner->tick(); throw new RuntimeException('Simulated interruption'); });
    } catch (RuntimeException $e) {}
    $assert($runner->inspect($id,$system)['revision']===0);
    echo "[OK] Interrupción revierte avance y checkpoint juntos\n";
    $runner->tick(); $runner->tick();
    $assert($runner->inspect($id,$system)['status']==='WAITING');
    $assert($runner->tick()===null);
    echo "[OK] Espera persistida sin bloquear worker\n";
    $def['payload']['steps']=[['type'=>'RETURN','value'=>999]]; $repo->save($def);
    $second=$releases->prepare($app['id'],'testing','Second',$actor);
    $releases->activate($app['id'],'testing',$second['id'],$second['digest'],1,$actor);
    $db->execute('UPDATE process_checkpoints SET available_epoch=0 WHERE instance_id=:id',['id'=>$id]);
    $runner=new ProcessRunner($db,$c->get('runtime_factory'),$app['id'],'testing');
    for($i=0;$i<30 && $runner->tick()!==null;$i++){}
    $done=$runner->inspect($id,$system);
    $assert($done['status']==='COMPLETED' && $done['result']==45 && $done['release_id']===$release['id']);
    echo "[OK] Reinicio, WHILE acotado, ciclos y ramas conservan release y variables\n";
    $expired=$runner->start('durable.run',[],$system);
    $db->execute('UPDATE process_checkpoints SET deadline_epoch=0 WHERE instance_id=:id',['id'=>$expired]);
    $runner->tick(); $assert($runner->inspect($expired,$system)['status']==='FAILED');
    echo "[OK] Deadline persistente\n";
    $def['payload']['steps']=[['type'=>'CREATE_ENTITY','entity'=>'missing']]; $repo->save($def);
    // Snapshot validation is independent of compiler: simulate forbidden connector via a valid existing definition.
    $def['payload']['steps']=[['type'=>'EXPRESSION','expression'=>['type'=>'FUNCTION_CALL','function'=>'durable.fn']]];
    $repo->save(['namespace'=>'durable','code'=>'fn','type'=>'FUNCTION','name'=>'Fn','payload'=>['expression'=>1]]); $repo->save($def);
    $third=$releases->prepare($app['id'],'testing','Third',$actor);
    $releases->activate($app['id'],'testing',$third['id'],$third['digest'],2,$actor);
    $reject(fn()=>$runner->start('durable.run',[],$system));
    echo "[OK] Rechaza llamadas indirectas fuera del subconjunto seguro\n";
} finally { $apps->delete($app['id']); }
echo "Resultado: durable OK\n";
