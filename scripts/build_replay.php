<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$c=require dirname(__DIR__).'/bootstrap.php';$options=getopt('',['application:','user:','build:','attempt:']);
if(empty($options['application'])||empty($options['user'])||empty($options['build']))throw new RuntimeException('Uso: php8.2 scripts/build_replay.php --application=codigo --user=usuario --build=UUID [--attempt=1]');
$app=$c->get('applications')->require($options['application']);$user=$c->get('db')->fetchOne('SELECT id FROM users WHERE username=:name AND active=1',['name'=>$options['user']]);if(!$user)throw new RuntimeException('Usuario inexistente o inactivo.');
$context=new RunDef\Runtime\ExecutionContext(['application_id'=>$app['id'],'tenant'=>$app['tenant_id'],'environment'=>$c->get('config')['environment'],'user'=>$user]);$service=$c->get('runtime_factory')->build($app['id'])['builds'];$build=$service->detail($options['build'],$context);$attempt=isset($options['attempt'])?(int)$options['attempt']:count($build['attempts']);$entry=null;foreach($build['attempts']as$item)if((int)$item['attempt']===$attempt)$entry=$item;
if(!$entry||!$entry['candidate'])throw new RuntimeException('Intento sin candidato reproducible.');
$snapshot=RunDef\Knowledge\DefinitionSnapshot::restore($entry['candidate'],$entry['candidate_digest']);$result=(new RunDef\AI\Build\CandidateEvaluator($c->get('db')))->evaluate($snapshot,$build['plan']['suite']);
echo json_encode(['build_id'=>$build['id'],'attempt'=>$attempt,'replay'=>$result,'original_evidence_digest'=>$entry['evidence_digest'],'same_engine'=>($entry['evidence']['engine_digest']??null)===$result['engine_digest']],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
exit($result['passed']?0:1);
