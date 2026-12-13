<?php
declare(strict_types=1);

// Trusted host CLI. Never expose through HTTP or turn request data into system authority.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$c=require dirname(__DIR__).'/bootstrap.php';
$options=getopt('',['application:','user:','process:','inputs:','inspect:','run:','command:','input:','list','workers']);
if (empty($options['application']) || empty($options['user'])) throw new RuntimeException('Uso: php8.2 scripts/process_run.php --application=codigo --user=usuario [--process=ns.codigo --inputs=JSON | --inspect=UUID]');
$app=$c->get('applications')->require($options['application']);
$user=$c->get('db')->fetchOne('SELECT id FROM users WHERE username=:username',['username'=>$options['user']]);
if (!$user || !$c->get('auth')->resolve($user['id'])) throw new RuntimeException('Usuario inexistente o inactivo.');
$context=new RunDef\Runtime\ExecutionContext(['application_id'=>$app['id'],'tenant'=>$app['tenant_id']??'default','environment'=>$c->get('config')['environment'],'user'=>$user]);
$runner=new RunDef\Runtime\Durable\ProcessRunner($c->get('db'),$c->get('runtime_factory'),$app['id'],$c->get('config')['environment']);
if (isset($options['command'])) {
    if(empty($options['run']))throw new RuntimeException('Debe indicar --run=UUID.');
    $input=json_decode($options['input']??'{}',true,512,JSON_THROW_ON_ERROR);
    if(!is_array($input))throw new RuntimeException('Input debe ser un objeto JSON.');
    $result=$runner->command($options['run'],$options['command'],$input,$context);
}
elseif(isset($options['list']))$result=$runner->listing($context);
elseif(isset($options['workers']))$result=$runner->workers($context);
elseif (isset($options['inspect'])) $result=$runner->inspect($options['inspect'],$context);
else {
    if (empty($options['process'])) throw new RuntimeException('Debe indicar el proceso.');
    $inputs=json_decode($options['inputs']??'{}',true,512,JSON_THROW_ON_ERROR);
    if (!is_array($inputs)) throw new RuntimeException('Inputs debe ser un objeto JSON.');
    $result=['id'=>$runner->start($options['process'],$inputs,$context),'status'=>'QUEUED'];
}
echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
