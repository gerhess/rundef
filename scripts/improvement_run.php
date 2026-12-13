<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Host-only entry point, suitable for an explicitly configured schedule. No system bypass.
$c=require dirname(__DIR__).'/bootstrap.php';
$options=getopt('',['application:','user:','test:','propose']);
if(empty($options['application'])||empty($options['user'])||empty($options['test']))throw new RuntimeException('Uso: php8.2 scripts/improvement_run.php --application=codigo --user=usuario --test=ns.test [--propose]');
$app=$c->get('applications')->require($options['application']);
$user=$c->get('db')->fetchOne('SELECT id FROM users WHERE username=:name',['name'=>$options['user']]);
if(!$user||!$c->get('auth')->resolve($user['id']))throw new RuntimeException('Usuario inexistente o inactivo.');
$context=new RunDef\Runtime\ExecutionContext(['application_id'=>$app['id'],'tenant'=>$app['tenant_id'],'environment'=>$c->get('config')['environment'],'user'=>$user]);
$service=$c->get('runtime_factory')->build($app['id'])['improvements'];
$row=$service->scan($options['test'],$context);
if(isset($options['propose'])&&$row['status']==='OPEN')$row=$service->propose($row['id'],$row['evidence_digest'],$context);
// No fixture contents or raw runtime errors in scheduler output.
echo json_encode(array_intersect_key($row,array_flip(['id','status','policy_reference','build_id','evidence_digest'])),JSON_THROW_ON_ERROR).PHP_EOL;
