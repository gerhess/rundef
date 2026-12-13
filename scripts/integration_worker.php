<?php
declare(strict_types=1);

if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$container=require dirname(__DIR__).'/bootstrap.php';
$once=in_array('--once',$argv,true);$limit=20;foreach($argv as$argument)if(strpos($argument,'--limit=')===0)$limit=max(1,min(100,(int)substr($argument,8)));
$worker=$container->get('integration_worker');
foreach($argv as$argument)if(strpos($argument,'--application=')===0){$application=$container->get('applications')->require(substr($argument,14));$worker=$container->get('runtime_factory')->build($application['id'])['integration_worker'];}
do{$summary=$worker->run($limit);echo json_encode($summary,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL;if($once)break;if($summary['processed']===0)sleep(2);}while(true);
