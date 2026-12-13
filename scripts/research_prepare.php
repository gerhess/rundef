<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
use RunDef\Core\Security\TenantAccess;
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Knowledge\AuthoringService;
use RunDef\Knowledge\Compiler;
$c=require dirname(__DIR__).'/bootstrap.php';$options=getopt('',['user:','application:','tenant:']);
if(empty($options['user']))throw new RuntimeException('Uso: php8.2 scripts/research_prepare.php --user=administrador [--application=math_research_pilot --tenant=research_pilot]');
$db=$c->get('db');$actor=$db->fetchOne('SELECT id FROM users WHERE username=:name',['name'=>$options['user']]);$user=$actor?$c->get('auth')->resolve($actor['id']):null;
if(!$user||!TenantAccess::platformAdmin($user))throw new RunDef\Core\Security\AuthorizationException('Requiere administrador de plataforma.');
if($c->get('config')['environment']!=='testing'||$db->fetchOne('SELECT DATABASE() AS name')['name']!=='rundef_testing')throw new RuntimeException('Este preparador está limitado a rundef_testing.');
$code=$options['application']??'math_research_pilot';$tenant=$options['tenant']??'research_pilot';
if($c->get('applications')->find($code))throw new RuntimeException('La aplicación ya existe; no se sobrescriben borradores ni versiones.');
$result=$db->transaction(function()use($db,$c,$user,$code,$tenant):array{
 $clients=new TenantAccess($db);$existing=$db->fetchOne('SELECT isolation_enabled,active FROM tenants WHERE id=:id',['id'=>$tenant]);if(!$existing)$clients->create($tenant,'Investigación — piloto privado',$user);elseif(!(bool)$existing['isolation_enabled']||!(bool)$existing['active'])throw new RuntimeException('El piloto requiere un cliente activo y aislado.');
 $app=$c->get('applications')->create($code,'Investigación matemática — piloto',$tenant);$repo=new DefinitionRepository($db,$app['id']);$author=new AuthoringService($c->get('auth'),$repo,new Compiler($repo,$db),$c->get('releases'),$app['id'],'testing',$db);
 $author->save(['namespace'=>'research','code'=>'model','type'=>'LLM_MODEL','name'=>'Codex — hipótesis acotada','status'=>'DRAFT','payload'=>['provider'=>'codex_cli','model'=>'default','budget_policy'=>'OBSERVED','instructions'=>'Entregá código Python puro como texto en el formato estructurado solicitado. Sin herramientas nativas.','max_input_tokens'=>20000,'max_output_tokens'=>2048,'context_window'=>25000,'timeout_seconds'=>90,'attempts'=>1]],$user);
 $package=json_decode(file_get_contents(dirname(__DIR__).'/app/definitions/mathematical-research.json'),true,512,JSON_THROW_ON_ERROR);foreach($package['definitions']as$d){$d['status']='DRAFT';$author->save($d,$user);}
 $release=$c->get('releases')->prepare($app['id'],'testing','Piloto matemático: experimento y certificado independiente',$user);
 return ['application'=>$app['code'],'application_id'=>$app['id'],'tenant'=>$tenant,'definitions'=>count($repo->list()),'release_id'=>$release['id'],'release_digest'=>$release['digest'],'activation'=>'PENDING_HUMAN_REVIEW','model_calls'=>0];
});
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
