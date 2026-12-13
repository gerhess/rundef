<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$c=require dirname(__DIR__).'/bootstrap.php';$options=getopt('',['application:','request:','user:']);
if(empty($options['application'])||empty($options['request'])||empty($options['user']))throw new RuntimeException('Uso: php8.2 scripts/core_job.php --application=codigo --request=UUID --user=administrador');
$app=$c->get('applications')->require($options['application']);$actor=$c->get('db')->fetchOne('SELECT id FROM users WHERE username=:name',['name'=>$options['user']]);
$job=(new RunDef\AI\Build\CoreJobExport($c->get('db')))->prepare($options['request'],$app['id'],$actor??[]);
echo json_encode($job,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
