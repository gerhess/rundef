<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (getenv('RUNDEF_LIVE_BUILD') !== '1') throw new RuntimeException('Aceptación real optativa; usar scripts/test_isolated.py --live-build.');

use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\AI\Build\BundlePolicy;

require __DIR__.'/support/HttpTestServer.php';
$c = require dirname(__DIR__).'/bootstrap.php';
$db = $c->get('db');
$database = $db->fetchOne('SELECT DATABASE() AS name')['name'];
if (!preg_match('/^rundeftest[0-9a-f]{12}$/', $database) || $database !== getenv('VALIDATION_DATABASE')) {
    throw new RuntimeException('La aceptación real requiere la base descartable del runner.');
}
$directory = dirname(__DIR__).'/live-evidence';
mkdir($directory, 0700);
$write = static function (string $name, array $value) use ($directory): void {
    file_put_contents($directory.'/'.$name.'.json', json_encode($value, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
};
$ref = static fn(string $path): array => ['type'=>'REFERENCE','path'=>'variables.'.$path];
$variable = static fn(string $name): array => ['type'=>'VARIABLE','name'=>$name];
$fixture = static function (array $inputs) use ($ref): array {
    return [
        ['type'=>'CREATE_ENTITY','entity'=>'purchases.supplier','data'=>['name'=>'Proveedor de aceptación'],'result_variable'=>'supplier'],
        ['type'=>'EXECUTE_PROCESS','process'=>'purchases.request','inputs'=>['supplier_id'=>$ref('supplier.id')] + $inputs],
    ];
};
$count = ['type'=>'COLLECTION_OPERATION','operator'=>'COUNT','collection'=>$variable('rows')];
$suite = [];
foreach ([['Compra normal',50,false],['Umbral inclusivo',100,false],['Compra mayor aprobada',500,true]] as [$name,$amount,$approved]) {
    $suite[] = ['name'=>$name,'steps'=>array_merge($fixture(['amount'=>$amount,'approved'=>$approved]), [['type'=>'QUERY','query'=>'purchases.orders','result_variable'=>'rows']]),
        'assertions'=>[['actual'=>$count,'operator'=>'EQ','expected'=>1],['actual'=>$ref('rows.0.amount'),'operator'=>'EQ','expected'=>$amount],['actual'=>$ref('rows.0.supplier_id'),'operator'=>'EQ','expected'=>$ref('supplier.id')]],
        'view_checks'=>[['reference'=>'purchases.screen','component_types'=>['grid']]]];
    // Expected values are literal oracles; compare the relationship through a
    // boolean expression rather than treating an expression as an expected value.
    $last = count($suite)-1;
    $suite[$last]['assertions'][2] = ['actual'=>['type'=>'COMPARISON','operator'=>'=','left'=>$ref('rows.0.supplier_id'),'right'=>$ref('supplier.id')],'operator'=>'TRUE'];
}
foreach ([['Compra mayor rechazada', ['amount'=>500,'approved'=>false], 'Requiere aprobación'],['Importe cero', ['amount'=>0,'approved'=>false], 'Importe inválido'],['Importe negativo', ['amount'=>-1,'approved'=>false], 'Importe inválido'],['Importe obligatorio', ['approved'=>false], 'obligatorio']] as [$name,$inputs,$error]) {
    $suite[] = ['name'=>$name,'steps'=>$fixture($inputs),'expect_error'=>$error,
        'assertions'=>[['actual'=>['type'=>'COLLECTION_OPERATION','operator'=>'COUNT','collection'=>['type'=>'QUERY_CALL','query'=>'purchases.orders','parameters'=>[]]],'operator'=>'EQ','expected'=>0]]];
}
$goal = 'Aplicación descartable de compras: registrar proveedores con nombre obligatorio y compras con proveedor (supplier_id), importe obligatorio estrictamente positivo y approved booleano. Importes mayores a 100 requieren approved=true; 100 no lo requiere. Rechazar sin guardar con mensajes "Importe inválido" o "Requiere aprobación". Contratos de aceptación: ENTITY purchases.supplier (name), ENTITY purchases.order (supplier_id,amount,approved), PROCESS purchases.request con inputs supplier_id,amount,approved, QUERY purchases.orders y VIEW purchases.screen con grillas de ambas entidades, para usar sus formularios Nuevo. Las reglas deben cubrir tanto el proceso como el formulario CRUD. No generar datos ni código. Incluir al menos una RULE reutilizada por la entidad.';
$write('criteria', ['goal'=>$goal,'suite'=>$suite,'suite_digest'=>BundlePolicy::digest($suite),'approval'=>'Criterios funcionales aceptados por el usuario; suite determinística preparada antes de inferir.']);
$app = $c->get('applications')->create('acceptance_'.bin2hex(random_bytes(6)), 'Compras — aceptación descartable', 'acceptance-'.bin2hex(random_bytes(6)));
$repo = new DefinitionRepository($db, $app['id']);
$factory = $c->get('runtime_factory');
$releases = $c->get('releases');
$actor = $db->fetchOne("SELECT id,username FROM users WHERE username='admin' AND active=1");
$human = new ExecutionContext(['application_id'=>$app['id'],'tenant'=>$app['tenant_id'],'environment'=>'testing','user'=>$actor]);
$system = ExecutionContext::system(['application_id'=>$app['id'],'tenant'=>$app['tenant_id']]);
$runner = new ProcessRunner($db, $factory, $app['id'], 'testing');
$server = null;
$outcome = ['passed'=>false,'publication'=>'NOT_REQUESTED','cost_status'=>'UNKNOWN_PLAN','hard_token_or_cost_ceiling'=>false];
try {
    $repo->save(['namespace'=>'platform','code'=>'model','name'=>'Codex aceptación real','type'=>'LLM_MODEL','payload'=>[
        'provider'=>'codex_cli','model'=>'default','budget_policy'=>'OBSERVED','instructions'=>'Usá exclusivamente los contratos declarativos suministrados. Sin herramientas. JSON conciso.',
        'max_input_tokens'=>60000,'max_output_tokens'=>8192,'context_window'=>100000,'timeout_seconds'=>120,'attempts'=>1]]);
    $repo->save(['namespace'=>'platform','code'=>'build','name'=>'Constructor','type'=>'PROCESS','payload'=>[
        'execution_mode'=>'DURABLE','ai_budget'=>['enforcement'=>'OBSERVED','max_tokens'=>300000,'max_cost_microusd'=>0,'max_calls'=>3],
        'steps'=>[['type'=>'APPLICATION_BUILD','result_variable'=>'build'],['type'=>'RETURN','value'=>$variable('build')]]]]);
    $improvement=getenv('RUNDEF_LIVE_IMPROVEMENT')==='1';
    if($improvement){
        $initial=[
            ['code'=>'supplier','type'=>'ENTITY','name'=>'Proveedor','payload'=>['attributes'=>[['code'=>'name','name'=>'Nombre','data_type'=>'STRING','required'=>true]]]],
            ['code'=>'amount','type'=>'RULE','name'=>'Importe válido (defectuosa)','payload'=>['when'=>true,'then'=>true,'else'=>false]],
            ['code'=>'approval','type'=>'RULE','name'=>'Aprobación (defectuosa)','payload'=>['when'=>true,'then'=>true,'else'=>false]],
            ['code'=>'order','type'=>'ENTITY','name'=>'Compra','payload'=>['attributes'=>[['code'=>'supplier_id','name'=>'Proveedor','data_type'=>'ENTITYREFERENCE','entity'=>'purchases.supplier','required'=>true],['code'=>'amount','name'=>'Importe','data_type'=>'MONEY','required'=>true],['code'=>'approved','name'=>'Aprobado','data_type'=>'BOOLEAN']],'behaviors'=>[['code'=>'amount','event'=>'BEFORE_CREATE','rule'=>'purchases.amount','reject_on_false'=>true,'message'=>'Importe inválido'],['code'=>'approval','event'=>'BEFORE_CREATE','rule'=>'purchases.approval','reject_on_false'=>true,'message'=>'Requiere aprobación']]]],
            ['code'=>'request','type'=>'PROCESS','name'=>'Registrar compra','payload'=>['steps'=>[['type'=>'CREATE_ENTITY','entity'=>'purchases.order','data'=>['supplier_id'=>$variable('supplier_id'),'amount'=>$variable('amount'),'approved'=>$variable('approved')],'result_variable'=>'order'],['type'=>'RETURN','value'=>$variable('order')]]]],
            ['code'=>'orders','type'=>'QUERY','name'=>'Compras','payload'=>['source'=>'purchases.order']],
            ['code'=>'screen','type'=>'VIEW','name'=>'Compras','payload'=>['components'=>[['id'=>'suppliers','type'=>'grid','entity'=>'purchases.supplier'],['id'=>'orders','type'=>'grid','entity'=>'purchases.order']]]],
            ['code'=>'watch','type'=>'TEST','name'=>'Regresión de compras','payload'=>['suite'=>$suite,'improvement'=>['enabled'=>true,'goal'=>$goal,'model_profile'=>'platform.model','process'=>'platform.build','max_attempts'=>3]]]
        ];
        foreach($initial as$definition)$repo->save(['namespace'=>'purchases']+$definition);
    }
    $release = $releases->prepare($app['id'],'testing','Base descartable', $actor);
    $releases->activate($app['id'],'testing',$release['id'],$release['digest'],0,$actor);
    $builder = $factory->build($app['id'])['builds'];
    $baseSourceDigest=BundlePolicy::sourceDigest($repo);
    if($improvement){
        $monitor=$factory->build($app['id'])['improvements'];$observation=$monitor->scan('purchases.watch',$human);$write('observation',$observation);
        if($observation['status']!=='OPEN'||$observation['evidence']['passed'])throw new RuntimeException('El monitor no detectó el defecto sembrado.');
        $linked=$monitor->propose($observation['id'],$observation['evidence_digest'],$system);
        $job=['id'=>$linked['build_id']];$job['run_id']=$builder->get($job['id'])['instance_id'];$outcome['mode']='IMPROVEMENT';$outcome['observation_id']=$observation['id'];
    }else{$job=$builder->start($goal,'platform.model','platform.build',$suite,3,$system);}

    $drain = static function () use ($runner): void { for ($i=0; $i<120 && $runner->tick() !== null; $i++) {} };
    $drain();
    $detail = $builder->detail($job['id'],$system);
    if ($detail['status'] !== 'PLAN_REVIEW') throw new RuntimeException('No llegó a revisión de criterios.');
    $builder->reviewPlan($job['id'], ['expected_revision'=>$detail['run']['revision'],'digest'=>$detail['run']['waiting']['digest'],'plan_digest'=>$detail['plan_digest'],'approved'=>true], $human);
    $drain();
    $detail = $builder->detail($job['id'],$system);
    $write('build',$detail);
    $runReport = $runner->inspect($job['run_id'],$system);
    $write('run',$runReport);
    $outcome['inference'] = $runReport['inference'];
    $outcome['status'] = $detail['status'];
    $outcome['attempts'] = count($detail['attempts']);
    $outcome['base_unchanged'] = $releases->binding($app['id'],'testing')['release_id'] === $release['id'] && BundlePolicy::sourceDigest($repo) === $baseSourceDigest;
    if ($detail['status'] !== 'CANDIDATE_REVIEW') throw new RuntimeException('El modelo no produjo un candidato conforme; revisar evidencia.');
    $last = $detail['attempts'][count($detail['attempts'])-1];
    $outcome['candidate_digest'] = $last['candidate_digest'];
    $outcome['evidence_digest'] = $last['evidence_digest'];
    // Preview is an additional disposable application, never the active source
    // application and never a publication/approval of the generated candidate.
    $preview = $c->get('applications')->create('preview_'.bin2hex(random_bytes(6)), 'Vista previa descartable', 'preview-'.bin2hex(random_bytes(6)));
    $previewRepo = new DefinitionRepository($db,$preview['id']);
    foreach ($last['candidate']['definitions'] as $definition) {
        if (!in_array($definition['type'],BundlePolicy::TYPES,true)) continue;
        unset($definition['id']);
        $definition['application_id'] = $preview['id'];
        $previewRepo->save($definition);
    }
    $server = new HttpTestServer(true);
    $url = $server->url();
    $pipes = [];
    $process = proc_open(['node',__DIR__.'/support/browser_build_acceptance.mjs'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__),array_merge(getenv(),[
        'RUNDEF_ACCEPTANCE_URL'=>$url,'RUNDEF_PREVIEW_APP'=>$preview['id'],'RUNDEF_SOURCE_APP'=>$app['id'],'RUNDEF_ACCEPTANCE_ARTIFACTS'=>$directory,
    ]));
    if (!is_resource($process)) throw new RuntimeException('No pudo iniciar Chromium.');
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
    file_put_contents($directory.'/browser.log',$output.$errors);
    if ($code !== 0) throw new RuntimeException('Falló la aceptación en navegador; revisar browser.log.');
    $outcome['browser'] = json_decode(file_get_contents($directory.'/browser.json'),true,512,JSON_THROW_ON_ERROR);
    $outcome['passed'] = $last['evidence']['passed'] && $outcome['base_unchanged'] && $outcome['browser']['passed'];
} catch (Throwable $error) {
    $outcome['error'] = $error->getMessage();
} finally {
    if ($server) file_put_contents($directory.'/http.log',$server->close());
    $outcome['cleanup'] = 'Runner drops the complete disposable database and restricted user.';
    $write('result',$outcome);
}
echo json_encode($outcome, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
echo 'Resultado: aceptación real '.($outcome['passed']?'OK':'INCOMPLETA').PHP_EOL;
exit($outcome['passed'] ? 0 : 1);
