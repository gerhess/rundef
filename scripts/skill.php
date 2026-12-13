<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
use RunDef\AI\Skills\SkillMarkdown;
$c=require dirname(__DIR__).'/bootstrap.php';$options=getopt('',['application:','user:','import:','namespace:','export:']);
if(empty($options['application'])||empty($options['user'])||isset($options['import'])===isset($options['export']))throw new RuntimeException('Uso: php8.2 scripts/skill.php --application=codigo --user=usuario [--import=/ruta/SKILL.md --namespace=ns | --export=ns.skill]');
$app=$c->get('applications')->require($options['application']);$db=$c->get('db');$auth=$c->get('auth');$user=$db->fetchOne('SELECT id FROM users WHERE username=:name',['name'=>$options['user']]);if(!$user||!$auth->resolve($user['id']))throw new RuntimeException('Usuario inexistente o inactivo.');
$repo=new RunDef\Knowledge\DefinitionRepository($db,$app['id']);
if(isset($options['import'])){
 if(empty($options['namespace'])||!is_file($options['import'])||filesize($options['import'])>32768)throw new RuntimeException('Archivo o namespace inválido.');
 $payload=SkillMarkdown::parse(file_get_contents($options['import']));
 $author=new RunDef\Knowledge\AuthoringService($auth,$repo,new RunDef\Knowledge\Compiler($repo,$db),$c->get('releases'),$app['id'],$c->get('config')['environment'],$db);
 $definition=$author->save(['namespace'=>$options['namespace'],'code'=>$payload['name'],'type'=>'SKILL','name'=>$payload['name'],'description'=>$payload['description'],'status'=>'DRAFT','payload'=>$payload],$user);
 echo json_encode(['reference'=>$definition['qualified_code'],'status'=>'DRAFT','publication'=>'NOT_REQUESTED'],JSON_THROW_ON_ERROR).PHP_EOL;
}else{
 if(!$auth->can('definitions.read',$user,$app['id'],$app['id']))throw new RunDef\Core\Security\AuthorizationException('Exportar requiere definitions.read.');
 echo SkillMarkdown::export($repo->require($options['export'],'SKILL')['payload']);
}
