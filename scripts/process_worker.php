<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$c=require dirname(__DIR__).'/bootstrap.php';$code=null;$limit=50;$watch=false;$poll=2;
foreach(array_slice($argv,1)as$argument){
    if(str_starts_with($argument,'--application='))$code=substr($argument,14);
    elseif(str_starts_with($argument,'--limit='))$limit=max(1,min(1000,(int)substr($argument,8)));
    elseif($argument==='--watch')$watch=true;
    elseif(str_starts_with($argument,'--poll='))$poll=max(1,min(30,(int)substr($argument,7)));
    else throw new RuntimeException('Uso: php8.2 scripts/process_worker.php --application=codigo [--limit=50] [--watch] [--poll=2]');
}
if(!$code)throw new RuntimeException('Debe indicar explícitamente la aplicación.');
$app=$c->get('applications')->require($code);
$runner=new RunDef\Runtime\Durable\ProcessRunner($c->get('db'),$c->get('runtime_factory'),$app['id'],$c->get('config')['environment']);
$worker='worker-'.getmypid().'-'.bin2hex(random_bytes(4));$stop=false;
if(function_exists('pcntl_async_signals')){pcntl_async_signals(true);pcntl_signal(SIGTERM,static function()use(&$stop):void{$stop=true;});pcntl_signal(SIGINT,static function()use(&$stop):void{$stop=true;});}
do{
    $processed=0;$runner->heartbeat($worker,0);
    for($i=0;$i<$limit&&!$stop;$i++){
        $result=$runner->tick();if($result===null)break;
        $processed++;$runner->heartbeat($worker,1);echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
    }
    if(!$watch||$stop)break;
    if($processed===0)sleep($poll);
}while(!$stop);
