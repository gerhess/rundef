<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\RuntimeFactory;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\AI\Build\BundlePolicy;
require __DIR__.'/support/InferenceFixture.php';
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$apps=$c->get('applications');$releases=$c->get('releases');$app=$apps->create('build_'.bin2hex(random_bytes(4)),'Application build');$repo=new DefinitionRepository($db,$app['id']);$fixture=new InferenceFixture();$config=$c->get('config');$config['ai_runtime']['endpoints']['openai']=$fixture->url.'/openai';$factory=new RuntimeFactory($db,$releases,$config);$runner=new ProcessRunner($db,$factory,$app['id'],'testing');$system=ExecutionContext::system(['application_id'=>$app['id']]);$builder=$factory->build($app['id'])['builds'];
$assert=static function(bool $v,string $m='Aserción fallida'):void{if(!$v)throw new RuntimeException($m);};
$reject=static function(callable $f)use($assert):void{$caught=false;try{$f();}catch(RuntimeException $e){$caught=true;}$assert($caught,'Se esperaba rechazo.');};
$ref=static fn(string $path)=>['type'=>'REFERENCE','path'=>'variables.'.$path];$variable=static fn(string $name)=>['type'=>'VARIABLE','name'=>$name];
$patch=static function(bool $correct)use($ref,$variable):array{
    $defs=[
        ['namespace'=>'purchases','code'=>'supplier','type'=>'ENTITY','name'=>'Proveedor','payload'=>['attributes'=>[['code'=>'name','name'=>'Nombre','data_type'=>'STRING','required'=>true]]]],
        ['namespace'=>'purchases','code'=>'order','type'=>'ENTITY','name'=>'Orden','payload'=>['attributes'=>[['code'=>'amount','name'=>'Importe','data_type'=>'MONEY','required'=>true],['code'=>'approved','name'=>'Aprobado','data_type'=>'BOOLEAN']],'behaviors'=>[['code'=>'approval_rule','event'=>'BEFORE_CREATE','rule'=>'purchases.approval','reject_on_false'=>true,'message'=>'Requiere aprobación']]]],
        ['namespace'=>'purchases','code'=>'approval','type'=>'RULE','name'=>'Aprobación de compras','payload'=>['when'=>['type'=>'COMPARISON','operator'=>'>','left'=>$ref('current.amount'),'right'=>100],'then'=>$correct?$ref('current.approved'):true,'else'=>true]],
        ['namespace'=>'purchases','code'=>'orders','type'=>'QUERY','name'=>'Órdenes','payload'=>['source'=>'purchases.order']],
        ['namespace'=>'purchases','code'=>'request','type'=>'PROCESS','name'=>'Registrar compra','payload'=>['steps'=>[['type'=>'CREATE_ENTITY','entity'=>'purchases.order','data'=>['amount'=>$variable('amount'),'approved'=>$variable('approved')],'result_variable'=>'order'],['type'=>'RETURN','value'=>$ref('order.id')]]]],
        ['namespace'=>'purchases','code'=>'screen','type'=>'VIEW','name'=>'Compras','payload'=>['components'=>[['id'=>'heading','type'=>'text','text'=>'Compras'],['id'=>'amount','type'=>'field','name'=>'amount','label'=>'Importe'],['id'=>'list','type'=>'grid','entity'=>'purchases.order']]]]
    ];
    return array_map(static function($d){$d['description']='Generated candidate';$d['payload_json']=json_encode($d['payload'],JSON_THROW_ON_ERROR);unset($d['payload']);return$d;},$defs);
};
$suite=[
    ['name'=>'Compra normal','steps'=>[['type'=>'CREATE_ENTITY','entity'=>'purchases.supplier','data'=>['name'=>'Proveedor demo']],['type'=>'EXECUTE_PROCESS','process'=>'purchases.request','inputs'=>['amount'=>50,'approved'=>false]],['type'=>'QUERY','query'=>'purchases.orders','result_variable'=>'rows']],
        'assertions'=>[['actual'=>['type'=>'COLLECTION_OPERATION','operator'=>'COUNT','collection'=>$variable('rows')],'operator'=>'EQ','expected'=>1],['actual'=>$ref('rows.0.amount'),'operator'=>'EQ','expected'=>50]],'view_checks'=>[['reference'=>'purchases.screen','component_types'=>['field','grid']]]],
    ['name'=>'Compra rechazada sin aprobación','steps'=>[['type'=>'EXECUTE_PROCESS','process'=>'purchases.request','inputs'=>['amount'=>500,'approved'=>false]]],'expect_error'=>'Requiere aprobación','assertions'=>[['actual'=>['type'=>'COLLECTION_OPERATION','operator'=>'COUNT','collection'=>['type'=>'QUERY_CALL','query'=>'purchases.orders','parameters'=>[]]],'operator'=>'EQ','expected'=>0]]],
    ['name'=>'Importe requerido','steps'=>[['type'=>'EXECUTE_PROCESS','process'=>'purchases.request','inputs'=>['amount'=>null,'approved'=>false]]],'expect_error'=>'Importe es obligatorio.']
];
$drain=static function()use($runner):void{for($i=0;$i<80&&$runner->tick()!==null;$i++){}};
$actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");$human=new ExecutionContext(['application_id'=>$app['id'],'tenant'=>$app['tenant_id'],'environment'=>'testing','user'=>$actor]);
try{
    $factory->build($app['id'])['secrets']->put('build_key','fake-build-key','LLM_OPENAI');
    $repo->save(['namespace'=>'platform','code'=>'model','type'=>'LLM_MODEL','name'=>'Builder model','payload'=>['provider'=>'openai','model'=>'fixture','secret_ref'=>'secret:build_key','instructions'=>'Return declarative metadata.','max_input_tokens'=>5000,'max_output_tokens'=>4096,'context_window'=>10000,'timeout_seconds'=>5,'attempts'=>1,'tariff'=>['version'=>'fixture','currency'=>'USD','input_microusd_per_token'=>1,'output_microusd_per_token'=>1]]]);
    $repo->save(['namespace'=>'platform','code'=>'build','type'=>'PROCESS','name'=>'Build application','payload'=>['execution_mode'=>'DURABLE','ai_budget'=>['max_tokens'=>100000,'max_cost_microusd'=>1000000,'max_calls'=>5],'steps'=>[['type'=>'APPLICATION_BUILD','result_variable'=>'build'],['type'=>'RETURN','value'=>$variable('build')]]]]);
    $repo->save(['namespace'=>'platform','code'=>'private','type'=>'ENTITY','name'=>'Existing entity','payload'=>['attributes'=>[['code'=>'label','name'=>'Label','data_type'=>'STRING']]]]);
    $release=$releases->prepare($app['id'],'testing','Builder base',$actor);$releases->activate($app['id'],'testing',$release['id'],$release['digest'],0,$actor);
    $original=$factory->build($app['id'])['data']->create('platform.private',['label'=>'untouched'],ExecutionContext::system(['tenant'=>$app['tenant_id']]));
    $fixture->plan([
        ['output'=>['requirements'=>'Compras con proveedor, orden, umbral de aprobación y validación de importe.','suite_json'=>json_encode($suite),'questions'=>[],'missing_capabilities'=>[]]],
        ['output'=>['definitions'=>$patch(false),'notes'=>'First candidate has an injected business-rule defect.','missing_capabilities'=>[]]],
        ['output'=>['definitions'=>$patch(true),'notes'=>'Corrected approval rule from deterministic test evidence.','missing_capabilities'=>[]]]
    ]);
    $job=$builder->start('Construir compras con proveedores, órdenes y aprobación para importes mayores a 100.','platform.model','platform.build',null,2,$system);$drain();$detail=$builder->detail($job['id'],$system);
    $assert($detail['status']==='PLAN_REVIEW'&&$detail['run']['status']==='APPROVAL');$assert(!$repo->find('purchases.order'));
    $builder->reviewPlan($job['id'],['expected_revision'=>$detail['run']['revision'],'digest'=>$detail['run']['waiting']['digest'],'plan_digest'=>$detail['plan_digest'],'approved'=>true],$system);$drain();
    $detail=$builder->detail($job['id'],$system);$assert($detail['status']==='CANDIDATE_REVIEW',json_encode($detail['attempts']));$assert($detail['run']['status']==='COMPLETED'&&count($detail['attempts'])===2);
    $assert(!$detail['attempts'][0]['evidence']['passed']&&$detail['attempts'][1]['evidence']['passed']);$assert(!$detail['attempts'][1]['evidence']['baseline']['passed']);
    echo "[OK] Objetivo → criterios aprobados → defecto detectado → corrección con suite independiente\n";
    $assert(!$repo->find('purchases.order')&&$releases->binding($app['id'],'testing')['release_id']===$release['id']);
    $assert($factory->build($app['id'])['data']->get('platform.private',$original['id'],ExecutionContext::system(['tenant'=>$app['tenant_id']]))['label']==='untouched');
    $assert((int)$db->fetchOne("SELECT COUNT(*) AS n FROM applications WHERE code LIKE 'sandbox_%'")['n']===0);
    echo "[OK] Evaluación no modifica release, definiciones o datos activos ni deja workspaces\n";
    $last=$detail['attempts'][1];$approval=['candidate_digest'=>$last['candidate_digest'],'evidence_digest'=>$last['evidence_digest'],'plan_digest'=>$detail['plan_digest'],'expected_generation'=>1];
    $reject(fn()=>$builder->publish($job['id'],array_merge($approval,['candidate_digest'=>'wrong']),$human));
    $reject(fn()=>$builder->publish($job['id'],array_merge($approval,['expected_generation'=>999]),$human));
    $api=new RunDef\AI\AgentApiService($db,$apps,[],[],[]);$assert(!array_filter($api->reviewQueue($actor),static fn($p)=>$p['operation']==='BUILD_BUNDLE'));$reject(fn()=>$api->review($detail['proposal_id'],'APPROVE',$actor));
    $saved=$repo->require('platform.private');$changed=$saved;$changed['name']='Concurrent draft';$repo->save($changed);$reject(fn()=>$builder->publish($job['id'],$approval,$human));$repo->save($saved);
    echo "[OK] Digest, generación, borradores concurrentes y ruta de revisión antigua no permiten publicar otro manifest\n";
    $fixture->plan([['output'=>['definitions'=>$patch(false),'notes'=>'Still incorrect.','missing_capabilities'=>[]]]]);
    $incomplete=$builder->start('Intento acotado sin aprobar cambios defectuosos.','platform.model','platform.build',$suite,1,$system);$drain();$d=$builder->detail($incomplete['id'],$system);$builder->reviewPlan($incomplete['id'],['expected_revision'=>$d['run']['revision'],'digest'=>$d['run']['waiting']['digest'],'plan_digest'=>$d['plan_digest'],'approved'=>true],$system);$drain();$d=$builder->detail($incomplete['id'],$system);$assert($d['status']==='INCOMPLETE'&&$d['proposal_id']===null&&count($d['attempts'])===1);
    echo "[OK] Límite de correcciones entrega resultado incompleto con evidencia, sin publicar\n";
    $fixture->plan([['output'=>['definitions'=>[],'notes'=>'Needs a host capability.','missing_capabilities'=>['New engine capability']]]]);
    $gap=$builder->start('Report a missing capability without repeated inference.','platform.model','platform.build',$suite,3,$system);$drain();$d=$builder->detail($gap['id'],$system);$builder->reviewPlan($gap['id'],['expected_revision'=>$d['run']['revision'],'digest'=>$d['run']['waiting']['digest'],'plan_digest'=>$d['plan_digest'],'approved'=>true],$system);$drain();$d=$builder->detail($gap['id'],$system);$assert($d['status']==='INCOMPLETE'&&count($d['attempts'])===1&&$d['proposal_id']===null);$assert((int)$db->fetchOne('SELECT COUNT(*) AS n FROM ai_inference_calls WHERE instance_id=:id',['id'=>$gap['run_id']])['n']===1);
    echo "[OK] Capacidades faltantes detienen el ciclo sin consumir reintentos idénticos\n";
    $published=$builder->publish($job['id'],$approval,$human);$assert($published['digest']===$last['candidate_digest']);$assert($releases->snapshot($app['id'],'testing',$published['release_id'])->digest()===$last['candidate_digest']);$assert($repo->find('purchases.order')!==null);
    $reject(fn()=>$builder->publish($job['id'],$approval,$human));
    echo "[OK] Publicación humana activa exactamente el candidato probado una sola vez\n";
    $active=$factory->build($app['id']);$executed=$active['processes']->execute('purchases.request',['amount'=>50,'approved'=>false],$human);$assert($active['data']->get('purchases.order',$executed['result'],$human)['amount']==50);$reject(fn()=>$active['processes']->execute('purchases.request',['amount'=>500,'approved'=>false],$human));
    $unprivileged=new ExecutionContext(['application_id'=>$app['id'],'tenant'=>$app['tenant_id'],'environment'=>'testing','user'=>['id'=>RunDef\Support\Uuid::v4()],'permissions'=>['ADMIN']]);$reject(fn()=>$active['processes']->execute('purchases.request',['amount'=>50,'approved'=>false],$unprivileged));
    echo "[OK] Aplicación publicada ejecuta compras y conserva reglas y permisos del runtime\n";

    $sqrtProcess=['namespace'=>'math','code'=>'sqrt_newton','type'=>'PROCESS','name'=>'Raíz cuadrada por Newton','payload'=>['steps'=>[
        ['type'=>'SET_VARIABLE','name'=>'estimate','value'=>['type'=>'CONDITIONAL','condition'=>['type'=>'COMPARISON','operator'=>'>','left'=>$variable('number'),'right'=>1],'then'=>$variable('number'),'else'=>1]],
        ['type'=>'SET_VARIABLE','name'=>'iteration','value'=>0],
        ['type'=>'WHILE','condition'=>['type'=>'COMPARISON','operator'=>'<','left'=>$variable('iteration'),'right'=>20],'max_iterations'=>20,'steps'=>[
            ['type'=>'SET_VARIABLE','name'=>'estimate','value'=>['type'=>'ARITHMETIC','operator'=>'/','left'=>['type'=>'ARITHMETIC','operator'=>'+','left'=>$variable('estimate'),'right'=>['type'=>'ARITHMETIC','operator'=>'/','left'=>$variable('number'),'right'=>$variable('estimate')]],'right'=>2]],
            ['type'=>'SET_VARIABLE','name'=>'iteration','value'=>['type'=>'ARITHMETIC','operator'=>'+','left'=>$variable('iteration'),'right'=>1]],
        ]],['type'=>'RETURN','value'=>$variable('estimate')],
    ]]];
    $sqrtDefinition=$sqrtProcess;$sqrtDefinition['description']='Generated native process metadata';$sqrtDefinition['payload_json']=json_encode($sqrtDefinition['payload'],JSON_THROW_ON_ERROR);unset($sqrtDefinition['payload']);
    $sqrtSquared=['type'=>'ARITHMETIC','operator'=>'*','left'=>$variable('root'),'right'=>$variable('root')];
    $sqrtSuite=[['name'=>'Native root is independently accurate','steps'=>[['type'=>'EXECUTE_PROCESS','process'=>'math.sqrt_newton','inputs'=>['number'=>2],'result_variable'=>'root']],
        'assertions'=>[['actual'=>['type'=>'LOGICAL','operator'=>'AND','children'=>[['type'=>'COMPARISON','operator'=>'>=','left'=>$sqrtSquared,'right'=>1.999999],['type'=>'COMPARISON','operator'=>'<=','left'=>$sqrtSquared,'right'=>2.000001]]],'operator'=>'TRUE']]]];
    $fixture->plan([['output'=>['definitions'=>[$sqrtDefinition],'notes'=>'Native, bounded RunDef process; no generated source code.','missing_capabilities'=>[]]]]);
    $nativeCallsBefore=count($fixture->state()['calls']);
    $nativeBuild=$builder->start('Create a native RunDef process that approximates square roots using bounded iteration.','platform.model','platform.build',$sqrtSuite,1,$system);$drain();$nativeDetail=$builder->detail($nativeBuild['id'],$system);
    $builder->reviewPlan($nativeBuild['id'],['expected_revision'=>$nativeDetail['run']['revision'],'digest'=>$nativeDetail['run']['waiting']['digest'],'plan_digest'=>$nativeDetail['plan_digest'],'approved'=>true],$system);$drain();$nativeDetail=$builder->detail($nativeBuild['id'],$system);
    $assert($nativeDetail['status']==='CANDIDATE_REVIEW'&&count($nativeDetail['attempts'])===1&&$nativeDetail['attempts'][0]['evidence']['passed'],json_encode($nativeDetail));
    // One call structures the plan and one emits native metadata; successful execution adds none.
    $assert(count($fixture->state()['calls'])===$nativeCallsBefore+2,'Unexpected extra inference during native algorithm evaluation.');
    $assert(!$repo->find('math.sqrt_newton'),'Generated native algorithm leaked into active metadata before approval.');
    echo "[OK] AI builder proposes WHILE metadata; isolated RunDef evaluator executes and verifies it before review\n";

    $fixture->plan([]);$noop=$builder->start('No duplicate application','platform.model','platform.build',$suite,1,$system);$drain();$d=$builder->detail($noop['id'],$system);$builder->reviewPlan($noop['id'],['expected_revision'=>$d['run']['revision'],'digest'=>$d['run']['waiting']['digest'],'plan_digest'=>$d['plan_digest'],'approved'=>true],$system);$drain();$d=$builder->detail($noop['id'],$system);$assert($d['status']==='NO_CHANGES'&&(int)$db->fetchOne('SELECT COUNT(*) AS n FROM ai_inference_calls WHERE instance_id=:id',['id'=>$noop['run_id']])['n']===0);
    echo "[OK] Base conforme evita llamadas de construcción y versiones duplicadas\n";
    $extraSuite=[['name'=>'New local capability','steps'=>[['type'=>'FUNCTION','function'=>'purchases.limit','result_variable'=>'value']],'assertions'=>[['actual'=>$variable('value'),'operator'=>'EQ','expected'=>1]]]];
    $fixture->plan([['output'=>['definitions'=>[['namespace'=>'purchases','code'=>'limit','type'=>'FUNCTION','name'=>'Limit','description'=>'Candidate only','payload_json'=>'{"expression":1}']],'notes'=>'Reviewable local function.','missing_capabilities'=>[]]]]);
    $rejected=$builder->start('A separately reviewable function','platform.model','platform.build',$extraSuite,1,$system);$drain();$d=$builder->detail($rejected['id'],$system);$builder->reviewPlan($rejected['id'],['expected_revision'=>$d['run']['revision'],'digest'=>$d['run']['waiting']['digest'],'plan_digest'=>$d['plan_digest'],'approved'=>true],$system);$drain();$d=$builder->detail($rejected['id'],$system);$lastRejected=$d['attempts'][0];$assert($d['status']==='CANDIDATE_REVIEW');
    $builder->reject($rejected['id'],['candidate_digest'=>$lastRejected['candidate_digest'],'evidence_digest'=>$lastRejected['evidence_digest'],'plan_digest'=>$d['plan_digest'],'note'=>'Not accepted for publication.'],$human);$assert(!$repo->find('purchases.limit')&&$builder->detail($rejected['id'],$system)['status']==='REJECTED');
    $callsBefore=count($fixture->state()['calls']);$command=[PHP_BINARY,dirname(__DIR__).'/scripts/build_replay.php','--application='.$app['code'],'--user=admin','--build='.$rejected['id']];$process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__));fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);$replayed=json_decode($output,true);$assert($code===0&&$errors===''&&$replayed['replay']['passed']&&$replayed['same_engine']);$assert(count($fixture->state()['calls'])===$callsBefore);
    echo "[OK] Rechazo conserva la aplicación y replay CLI reproduce pruebas sin consultar un modelo\n";




}finally{$fixture->close();$apps->delete($app['id']);}
echo "Resultado: application build OK\n";
