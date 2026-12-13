<?php
declare(strict_types=1);
$file=getenv('RUNDEF_INFERENCE_FIXTURE');if(PHP_SAPI!=='cli-server'||!$file||!is_file($file)){http_response_code(404);exit;}
$body=json_decode(file_get_contents('php://input'),true)??[];$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);$isCount=str_ends_with($path,'input_tokens')||str_ends_with($path,'count_tokens');
$handle=fopen($file,'r+');flock($handle,LOCK_EX);$state=json_decode(stream_get_contents($handle),true);$state['calls'][]=['path'=>$path,'body'=>$body,'auth_hash'=>hash('sha256',$_SERVER['HTTP_AUTHORIZATION']??$_SERVER['HTTP_X_API_KEY']??'')];
$entry=$isCount?null:array_shift($state['plan']);$count=$state['input_tokens']??20;$sequence=count($state['calls']);ftruncate($handle,0);rewind($handle);fwrite($handle,json_encode($state,JSON_THROW_ON_ERROR));fflush($handle);flock($handle,LOCK_UN);fclose($handle);
header('Content-Type: application/json');
if($isCount){echo json_encode(['input_tokens'=>$count]);exit;}
if(!$entry){http_response_code(500);echo '{"error":"No fixture response queued"}';exit;}
if(isset($entry['sleep_ms']))usleep($entry['sleep_ms']*1000);
if(isset($entry['http_status'])){http_response_code($entry['http_status']);echo '{"error":"fixture failure"}';exit;}
$text=isset($entry['raw_text'])?$entry['raw_text']:json_encode($entry['output']??null,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$usage=['input_tokens'=>$entry['input_tokens']??20,'output_tokens'=>$entry['output_tokens']??10];$id='fixture-'.$sequence;
if(str_contains($path,'/openai/')){
    $response=['id'=>$id,'status'=>$entry['truncated']??false?'incomplete':'completed','output'=>[['type'=>'message','content'=>[($entry['refusal']??false)?['type'=>'refusal','refusal'=>'fixture refusal']:['type'=>'output_text','text'=>$text]]]],'usage'=>($entry['no_usage']??false)?null:$usage];
    if($body['stream']??false){header('Content-Type: text/event-stream');echo 'data: '.json_encode(['type'=>'response.output_text.delta','delta'=>substr($text,0,5)])."\n\n";echo 'data: '.json_encode(['type'=>'response.completed','response'=>$response])."\n\n";}else echo json_encode($response);
}else{
    $response=['id'=>$id,'stop_reason'=>($entry['refusal']??false)?'refusal':(($entry['truncated']??false)?'max_tokens':'end_turn'),'content'=>[['type'=>'text','text'=>$text]],'usage'=>($entry['no_usage']??false)?null:$usage];
    if($body['stream']??false){header('Content-Type: text/event-stream');foreach([
        ['type'=>'message_start','message'=>['id'=>$id,'usage'=>['input_tokens'=>$usage['input_tokens'],'output_tokens'=>0]]],
        ['type'=>'content_block_start','index'=>0,'content_block'=>['type'=>'text','text'=>'']],
        ['type'=>'content_block_delta','index'=>0,'delta'=>['type'=>'text_delta','text'=>$text]],
        ['type'=>'message_delta','delta'=>['stop_reason'=>$response['stop_reason']],'usage'=>['output_tokens'=>$usage['output_tokens']]],['type'=>'message_stop']
    ]as$event)echo 'data: '.json_encode($event)."\n\n";}else echo json_encode($response);
}
