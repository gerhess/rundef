<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\ExecutionContext;
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');
if($db->fetchOne('SELECT DATABASE() AS name')['name']!==getenv('VALIDATION_DATABASE'))throw new RuntimeException('Benchmark requiere runner aislado.');
$app=$c->get('applications')->create('benchmark_'.bin2hex(random_bytes(6)),'Synthetic benchmark');$repo=new DefinitionRepository($db,$app['id']);$samples=[];$directory=dirname(__DIR__).'/benchmark-evidence';
$measure=static function(string$name,callable$work)use(&$samples){$start=hrtime(true);$result=$work();$samples[$name][]=(hrtime(true)-$start)/1000000;return$result;};
try{
 $repo->save(['namespace'=>'bench','code'=>'item','type'=>'ENTITY','name'=>'Benchmark item','payload'=>['attributes'=>[['code'=>'name','name'=>'Name','data_type'=>'STRING','required'=>true],['code'=>'counter','name'=>'Counter','data_type'=>'INTEGER']]]]);
 $repo->save(['namespace'=>'bench','code'=>'double','type'=>'FUNCTION','name'=>'Double','payload'=>['expression'=>['type'=>'ARITHMETIC','operator'=>'*','left'=>['type'=>'VARIABLE','name'=>'n'],'right'=>2]]]);
 $actor=$db->fetchOne("SELECT id FROM users WHERE username='admin'");$context=new ExecutionContext(['application_id'=>$app['id'],'environment'=>'testing','tenant'=>$app['tenant_id'],'user'=>$actor]);$graph=$c->get('runtime_factory')->build($app['id']);
 for($i=0;$i<50;$i++){$out=$measure('authorized_function',fn()=>$graph['functions']->execute('bench.double',['n'=>$i],$context));if($out!==(float)($i*2))throw new RuntimeException('Benchmark functional oracle failed');}
 for($i=0;$i<25;$i++)$measure('authorized_entity_create',fn()=>$graph['data']->create('bench.item',['name'=>'Synthetic '.$i,'counter'=>$i],$context));
 for($i=0;$i<10;$i++){$rows=$measure('authorized_entity_list_25',fn()=>$graph['data']->list('bench.item',$context,25));if(count($rows)!==25)throw new RuntimeException('Benchmark lost records');}
 $metrics=[];foreach($samples as$name=>$times){sort($times,SORT_NUMERIC);$n=count($times);$metrics[$name]=['samples'=>$n,'mean_ms'=>round(array_sum($times)/$n,3),'p50_ms'=>round($times[(int)ceil($n*.5)-1],3),'p95_ms'=>round($times[(int)ceil($n*.95)-1],3),'max_ms'=>round(max($times),3)];}
 if(!is_dir($directory))mkdir($directory,0700);file_put_contents($directory.'/result.json',json_encode(['kind'=>'synthetic_single_process_baseline','php'=>PHP_VERSION,'mysql'=>$db->fetchOne('SELECT VERSION() AS version')['version'],'engine_digest'=>(new RunDef\AI\Build\CandidateEvaluator($db))->fingerprint(),'model_calls'=>0,'concurrent_clients'=>1,'metrics'=>$metrics,'limitations'=>['No production load, network or model inference.','No SLA or throughput guarantee.','Shared-host load and isolated database size affect these results.']],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
 echo "[OK] Baseline sintético de funciones, escrituras y consultas autorizadas conservado con p50/p95\n";
}finally{$c->get('applications')->delete($app['id']);}
echo "Resultado: runtime benchmark OK\n";
