<?php
declare(strict_types=1);

use RunDef\AI\AgentApiService;
use RunDef\MCP\AgentMcpServer;

if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/src/Support/Autoloader.php';
RunDef\Support\Autoloader::register(dirname(__DIR__));

$application=trim((string)getenv('RUNDEF_MCP_APPLICATION'));
$identity=trim((string)getenv('RUNDEF_MCP_IDENTITY'));
$secret=(string)getenv('RUNDEF_MCP_SECRET');
if($application===''||$identity===''||$secret===''){fwrite(STDERR,"Definí RUNDEF_MCP_APPLICATION, RUNDEF_MCP_IDENTITY y RUNDEF_MCP_SECRET.\n");exit(2);}

try{
    $container=require dirname(__DIR__).'/bootstrap.php';
    $api=new AgentApiService($container->get('db'),$container->get('applications'),$container->get('processes')->catalog(),$container->get('expressions')->catalog(),$container->get('capabilities')->catalog());
    (new AgentMcpServer($api,$application,$identity,$secret))->run();
}catch(Throwable $error){fwrite(STDERR,'RunDef MCP: '.$error->getMessage()."\n");exit(1);}
