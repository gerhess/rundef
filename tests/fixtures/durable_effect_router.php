<?php
declare(strict_types=1);
$file=getenv('RUNDEF_EFFECT_FIXTURE');
if(PHP_SAPI!=='cli-server'||!$file||!is_file($file)){http_response_code(404);exit;}
$input=json_decode(file_get_contents('php://input'),true)??[];$key=$_SERVER['HTTP_IDEMPOTENCY_KEY']??'missing';$mode=$input['mode']??'normal';
$handle=fopen($file,'r+');flock($handle,LOCK_EX);$state=json_decode(stream_get_contents($handle),true)??['calls'=>[],'effects'=>[]];
$state['calls'][]=['key'=>$key,'mode'=>$mode];$number=count(array_filter($state['calls'],static fn($call)=>$call['key']===$key));
$noEffect=$mode==='fail_once'&&$number===1;
if(!$noEffect&&!isset($state['effects'][$key]))$state['effects'][$key]=['value'=>'applied','key'=>$key];
$result=$state['effects'][$key]??['value'=>'no effect'];
ftruncate($handle,0);rewind($handle);fwrite($handle,json_encode($state,JSON_THROW_ON_ERROR));fflush($handle);flock($handle,LOCK_UN);fclose($handle);
if($mode==='slow')usleep(2000000);
header('Content-Type: application/json');if($noEffect||$mode==='uncertain')http_response_code(503);
echo json_encode($result,JSON_THROW_ON_ERROR);
