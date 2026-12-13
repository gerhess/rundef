<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use RunDef\AI\AgentApiService;
use RunDef\Core\Http\Request;
use RunDef\Integration\IntegrationRepository;
use RunDef\Knowledge\DefinitionRepository;

$container=require dirname(__DIR__).'/bootstrap.php';
$db=$container->get('db');$applications=$container->get('applications');
$assert=function(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);};
$application=$applications->create('agent_smoke_'.substr(bin2hex(random_bytes(5)),0,10),'Agent API smoke test');
try{
    $migration=$db->fetchOne('SELECT migration FROM schema_migrations WHERE migration=:name',['name'=>'005_agent_proposals.sql']);
    $assert((bool)$migration,'La migración 005 no está aplicada.');
    $steps=$container->get('processes')->catalog();$nodes=$container->get('expressions')->catalog();$caps=$container->get('capabilities')->catalog();
    $api=new AgentApiService($db,$applications,$steps,$nodes,$caps);
    $identity=(new IntegrationRepository($db,$application['id']))->createIdentity('agent_smoke','Prueba MCP','BASIC','temporary-secret',[],['agent.catalog.read','agent.definitions.read','agent.proposals.write']);
    $request=new Request('GET','/',[],[],['Authorization'=>'Basic '.base64_encode('agent_smoke:temporary-secret')]);
    $auth=$api->authenticate($request,$application['code'],'agent.catalog.read');
    $assert($auth['application']['id']===$application['id'],'La identidad no quedó acotada a la aplicación configurada.');
    $meta=['io.modelcontextprotocol/protocolVersion'=>'2026-07-28','io.modelcontextprotocol/clientCapabilities'=>[],'io.modelcontextprotocol/clientInfo'=>['name'=>'RunDef smoke','version'=>'1']];
    $messages=[['jsonrpc'=>'2.0','id'=>1,'method'=>'server/discover','params'=>['_meta'=>$meta]],['jsonrpc'=>'2.0','id'=>2,'method'=>'tools/call','params'=>['name'=>'rundef_catalog','arguments'=>[],'_meta'=>$meta]]];
    $pipes=[];$process=proc_open([PHP_BINARY,dirname(__DIR__).'/scripts/mcp-server.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__),array_merge(getenv(),['RUNDEF_MCP_APPLICATION'=>$application['code'],'RUNDEF_MCP_IDENTITY'=>'agent_smoke','RUNDEF_MCP_SECRET'=>'temporary-secret']));
    if(!is_resource($process))throw new RuntimeException('No se pudo iniciar el servidor MCP de prueba.');
    $wire=implode("\n",array_map(static function($message){return json_encode($message,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);},$messages))."\n";
    fwrite($pipes[0],$wire);fclose($pipes[0]);$mcpOutput=stream_get_contents($pipes[1]);$mcpError=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$mcpExit=proc_close($process);$mcpReplies=array_values(array_filter(array_map(static function($line){return json_decode($line,true);},explode("\n",trim($mcpOutput)))));
    $assert($mcpExit===0,'El servidor MCP terminó con error: '.$mcpError);$assert(($mcpReplies[0]['result']['supportedVersions'][0]??'')==='2026-07-28','MCP no completó server/discover.');$assert(($mcpReplies[1]['result']['structuredContent']['application']['code']??'')===$application['code'],'La herramienta MCP no leyó el catálogo con la identidad autorizada.');
    $definition=['namespace'=>'agentdemo','code'=>'cliente','type'=>'ENTITY','name'=>'Cliente de prueba','description'=>'Creada desde API','payload'=>['attributes'=>[['code'=>'nombre','name'=>'Nombre','data_type'=>'STRING','length'=>120]]]];
    $validated=$api->propose($application,$identity,['operation'=>'CREATE_DEFINITION','definition'=>$definition],false);
    $assert($validated['status']==='VALID','La validación previa falló.');
    $assert(!(new DefinitionRepository($db,$application['id']))->find('agentdemo.cliente'),'La validación previa guardó la definición.');
    $pending=$api->propose($application,$identity,['operation'=>'CREATE_DEFINITION','definition'=>$definition]);
    $assert($pending['status']==='PENDING','La propuesta no quedó pendiente.');
    $reviewer=$db->fetchOne("SELECT id,display_name,username FROM users WHERE username='admin'");
    $queue=$api->reviewQueue($reviewer);$queued=array_values(array_filter($queue,static function($item)use($pending){return$item['id']===$pending['id'];}));
    $assert(count($queued)===1&&!empty($queued[0]['differences']),'La propuesta no presenta diferencias legibles.');
    $reviewer=$db->fetchOne("SELECT id,display_name,username FROM users WHERE username='admin'");
    $assert((bool)$reviewer,'Se necesita una cuenta administradora para simular confirmación humana.');
    $approved=$api->review($pending['id'],'APPROVE',$reviewer);
    $assert($approved['status']==='APPROVED_DRAFT'&&!empty($approved['validation']['differences']),'La confirmación humana no creó el borrador o perdió el diff histórico.');
    $assert(!(new DefinitionRepository($db,$application['id']))->find('agentdemo.cliente'),'La aprobación aplicó la definición antes de abrirla en el diseñador.');
    $staged=$api->approvedDraft($pending['id'],$reviewer);$assert($staged['definition']['code']==='cliente','No se pudo recuperar el borrador aprobado.');
    (new DefinitionRepository($db,$application['id']))->save($staged['definition']);
    $read=$api->getDefinition($application,'agentdemo.cliente');
    $assert($read['definition']['status']==='DRAFT'&&strlen($read['digest'])===64,'No se pudo leer la definición y su digest.');
    $updated=$definition;$updated['name']='Cliente actualizado';$updated['description']='Cambio de prueba revisado';
    $change=$api->propose($application,$identity,['operation'=>'UPDATE_DEFINITION','target'=>'agentdemo.cliente','base_digest'=>$read['digest'],'definition'=>$updated],false);
    $assert($change['status']==='VALID'&&!empty($change['differences']),'La actualización no devolvió su diff.');
    $updatePending=$api->propose($application,$identity,['operation'=>'UPDATE_DEFINITION','target'=>'agentdemo.cliente','base_digest'=>$read['digest'],'definition'=>$updated]);
    $updateApproved=$api->review($updatePending['id'],'APPROVE',$reviewer);
    $assert($updateApproved['status']==='APPROVED_DRAFT','No se aprobó la actualización.');
    $assert($api->getDefinition($application,'agentdemo.cliente')['definition']['name']==='Cliente de prueba','La aprobación actualizó la definición antes de guardarla desde el diseñador.');
    $updateDraft=$api->approvedDraft($updatePending['id'],$reviewer);(new DefinitionRepository($db,$application['id']))->save($updateDraft['definition']);
    $assert($api->getDefinition($application,'agentdemo.cliente')['definition']['name']==='Cliente actualizado','La actualización aprobada no quedó disponible.');
    echo "[OK] migración, autenticación con scope, catálogo, validación sin guardar, propuesta de creación, diff, aprobación humana, lectura, actualización y aprobación\n";
}finally{$applications->delete($application['id']);}
