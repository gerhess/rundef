<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Host operator only. These settings apply to this process, not FPM or other apps.
$options=getopt('',['application:','user:','generate','replay:','resume:','goal:']);
if(empty($options['application'])||empty($options['user'])||count(array_intersect(array_keys($options),['generate','replay','resume']))!==1)throw new RuntimeException('Uso: php8.2 scripts/research_run.php --application=codigo --user=administrador [--generate --goal=texto | --replay=/ruta/codigo.py --goal=texto | --resume=UUID]');
putenv('RUNDEF_EXPERIMENTS_ENABLED=1');if(!getenv('RUNDEF_CODEX_HOME'))putenv('RUNDEF_CODEX_HOME=/var/lib/rundef/codex');
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');if($c->get('config')['environment']!=='testing'||$db->fetchOne('SELECT DATABASE() AS name')['name']!=='rundef_testing')throw new RuntimeException('Este piloto se ejecuta sólo en rundef_testing.');$actor=$db->fetchOne('SELECT id FROM users WHERE username=:name',['name'=>$options['user']]);$user=$actor?$c->get('auth')->resolve($actor['id']):null;
if(!$user||!RunDef\Core\Security\TenantAccess::platformAdmin($user))throw new RunDef\Core\Security\AuthorizationException('Requiere administrador de plataforma.');
$app=$c->get('applications')->require($options['application']);$runner=new RunDef\Runtime\Durable\ProcessRunner($db,$c->get('runtime_factory'),$app['id'],$c->get('config')['environment']);
// A trusted server initiator is separate from the human who must review the code.
$context=RunDef\Runtime\ExecutionContext::system(['application_id'=>$app['id'],'tenant'=>$app['tenant_id'],'initiated_by'=>$user['id']]);
if(isset($options['resume']))$id=$options['resume'];
else{
 $goal=$options['goal']??'';if(trim($goal)===''||mb_strlen($goal)>2000)throw new RuntimeException('Indicar objetivo de hasta 2000 caracteres.');$inputs=['goal'=>$goal];$process='research.investigate';
 if(isset($options['replay'])){$path=$options['replay'];if(!str_ends_with($path,'.py')||!is_file($path)||filesize($path)>16384)throw new RuntimeException('Archivo Python inválido.');$inputs['code']=file_get_contents($path);$process='research.replay';}
 $id=$runner->start($process,$inputs,$context);
}
$detail=$runner->inspect($id,$context);
for($i=0;$i<120&&!in_array($detail['status'],['APPROVAL','COMPLETED','FAILED','REJECTED','CANCELLED','OUTCOME_UNKNOWN'],true);$i++){$worked=$runner->tick();$detail=$runner->inspect($id,$context);if($worked===null)break;}
echo json_encode(['application'=>$app['code'],'run_id'=>$id,'status'=>$detail['status'],'code_sha256'=>$detail['waiting']['request']['code_sha256']??$detail['result']['execution']['code_sha256']??null,'result'=>$detail['result'],'error'=>$detail['error'],'model_calls'=>count($detail['inference']['calls']??[]),'next'=>$detail['status']==='APPROVAL'?'Revisar código en Ejecuciones; después usar --resume.':'Consultar ejecución y evidencia.'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
