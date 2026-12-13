<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}

use RunDef\Core\Security\TenantAccess;
use RunDef\Knowledge\AuthoringService;
use RunDef\Knowledge\Compiler;
use RunDef\Knowledge\DefinitionRepository;

$c=require dirname(__DIR__).'/bootstrap.php';$options=getopt('',['user:']);
if(empty($options['user']))throw new RuntimeException('Uso: php8.2 scripts/native_algorithm_prepare.php --user=administrador');
$db=$c->get('db');if($c->get('config')['environment']!=='testing'||$db->fetchOne('SELECT DATABASE() AS name')['name']!=='rundef_testing')throw new RuntimeException('Este preparador está limitado a rundef_testing.');
$row=$db->fetchOne('SELECT id FROM users WHERE username=:name',['name'=>$options['user']]);$actor=$row?$c->get('auth')->resolve($row['id']):null;
if(!$actor||!TenantAccess::platformAdmin($actor))throw new RunDef\Core\Security\AuthorizationException('Requiere administrador de plataforma.');
$code='native_math_pilot';$tenant='native_math_pilot';if($c->get('applications')->find($code))throw new RuntimeException('La aplicación ya existe; no se sobrescriben borradores ni releases.');
$artifact=json_decode(file_get_contents(dirname(__DIR__).'/docs/evidence/native-algorithm-codex-acceptance.json'),true,128,JSON_THROW_ON_ERROR);
if(empty($artifact['evaluation']['passed'])||empty($artifact['generated_process']['payload']['steps']))throw new RuntimeException('La evidencia nativa no pasó evaluación.');
$result=$db->transaction(function()use($db,$c,$actor,$code,$tenant,$artifact):array{
    $tenants=new TenantAccess($db);$existing=$db->fetchOne('SELECT isolation_enabled,active FROM tenants WHERE id=:id',['id'=>$tenant]);
    if(!$existing)$tenants->create($tenant,'Algoritmos nativos — piloto privado',$actor);elseif(!(bool)$existing['isolation_enabled']||!(bool)$existing['active'])throw new RuntimeException('El piloto requiere un cliente activo y aislado.');
    $app=$c->get('applications')->create($code,'Algoritmos nativos — piloto',$tenant);$repo=new DefinitionRepository($db,$app['id']);$author=new AuthoringService($c->get('auth'),$repo,new Compiler($repo,$db),$c->get('releases'),$app['id'],'testing',$db);
    $process=$artifact['generated_process'];$author->save(['namespace'=>'math','code'=>'sqrt_approx','type'=>'PROCESS','name'=>'Raíz cuadrada aproximada','description'=>'Metadatos nativos generados y verificados por RunDef; requiere number >= 0.','status'=>'DRAFT','payload'=>$process['payload']],$actor);
    $constant=static fn($value)=>['type'=>'CONSTANT','value'=>$value];$variable=static fn($name)=>['type'=>'VARIABLE','name'=>$name];$arithmetic=static fn($operator,$left,$right)=>['type'=>'ARITHMETIC','operator'=>$operator,'left'=>$left,'right'=>$right];
    $square=$arithmetic('*',$variable('root'),$variable('root'));
    $author->save(['namespace'=>'math','code'=>'sqrt_check','type'=>'RULE','name'=>'Verificar raíz cuadrada','status'=>'DRAFT','payload'=>['when'=>['type'=>'LOGICAL','operator'=>'AND','children'=>[
        ['type'=>'COMPARISON','operator'=>'>=','left'=>$square,'right'=>$arithmetic('-',$variable('number'),$constant(0.000001))],
        ['type'=>'COMPARISON','operator'=>'<=','left'=>$square,'right'=>$arithmetic('+',$variable('number'),$constant(0.000001))],
    ]],'then'=>$constant(true),'else'=>$constant(false)]],$actor);
    $release=$c->get('releases')->prepare($app['id'],'testing','Algoritmo nativo: raíz cuadrada y verificación independiente',$actor);
    return ['application'=>$code,'tenant'=>$tenant,'definitions'=>count($repo->list()),'release_id'=>$release['id'],'release_digest'=>$release['digest'],'activation'=>'PENDING_HUMAN_REVIEW','source_candidate_sha256'=>hash('sha256',json_encode($process['payload'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),'model_calls_during_preparation'=>0];
});
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
