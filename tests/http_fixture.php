<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
header('Content-Type: application/json');
if($path==='/token'){echo json_encode(['access_token'=>'oauth-test-token','token_type'=>'Bearer','expires_in'=>300]);return;}
$headers=function_exists('getallheaders')?getallheaders():[];
$body=file_get_contents('php://input');
echo json_encode(['method'=>$_SERVER['REQUEST_METHOD'],'path'=>$path,'headers'=>$headers,'body'=>json_decode($body,true),'raw'=>$body],JSON_UNESCAPED_SLASHES);
