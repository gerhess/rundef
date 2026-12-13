<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$container=require dirname(__DIR__).'/bootstrap.php';
$repo=$container->get('definitions');
$db=$container->get('db');
$ids=[];$ok=0;$fail=0;
$assert=function($condition,string$message='Aserción fallida'){if(!$condition)throw new RuntimeException($message);};
$test=function(string$name,callable$fn)use(&$ok,&$fail){try{$fn();echo"[OK] {$name}\n";$ok++;}catch(Throwable$e){echo"[FAIL] {$name}: {$e->getMessage()}\n";$fail++;}};
$service=new RunDef\AI\AssistantService([], $repo, $container->get('compiler'), $container->get('capabilities'), $container->get('expressions'), $container->get('processes'), $container->get('data'), $db, static function(){return RunDef\Runtime\ExecutionContext::system(['tenant'=>'assistant-update-test']);});

try {
    $entity=$repo->save(['namespace'=>'test','code'=>'turno_update_demo','type'=>'ENTITY','name'=>'Turno update demo','status'=>'DRAFT','payload'=>['attributes'=>[
        ['code'=>'chofer','name'=>'Chofer','data_type'=>'STRING'],['code'=>'chasis','name'=>'Chasis','data_type'=>'STRING'],['code'=>'acoplado','name'=>'Acoplado','data_type'=>'STRING'],
        ['code'=>'estado','name'=>'Estado','data_type'=>'ENUM','options'=>['GENERADO','EN_PROCESO','DEMORADO','CUMPLIDO'],'required'=>true]
    ]]]);$ids[]=$entity['id'];
    $queryPayload=['source'=>'test.turno_update_demo','filter'=>[
        'type'=>'COMPARISON','operator'=>'IN',
        'left'=>['type'=>'REFERENCE','path'=>'row.estado'],
        'right'=>['type'=>'CONSTANT','value'=>['GENERADO','EN_PROCESO']]
    ]];
    $query=$repo->save(['namespace'=>'test','code'=>'turnos_ocupando_demo','type'=>'QUERY','name'=>'Turnos ocupando demo','status'=>'DRAFT','payload'=>$queryPayload]);$ids[]=$query['id'];
    $process=$repo->save(['namespace'=>'test','code'=>'finalizar_turno_demo','type'=>'PROCESS','name'=>'Finalizar turno demo','status'=>'DRAFT','payload'=>['steps'=>[['type'=>'UPDATE_ENTITY','entity'=>'test.turno_update_demo','id'=>['type'=>'REFERENCE','path'=>'variables.turno_id'],'data'=>['estado'=>['type'=>'CONSTANT','value'=>'CUMPLIDO']]]]]]);$ids[]=$process['id'];
    $currentPayload=$entity['payload'];$proposedPayload=$currentPayload;$proposedPayload['attributes'][3]['options'][]='FINALIZADO';
    $proposal=['operation'=>'UPDATE_DEFINITION','target'=>'test.turno_update_demo','type'=>'ENTITY','name'=>$entity['name'],'description'=>'Estados de turnos','change_summary'=>'Agregar estado FINALIZADO.','payload'=>$proposedPayload];
    $preview=$service->previewDefinitionUpdate($proposal);
    $test('UPDATE_DEFINITION valida existencia y diff sin persistir',function()use($assert,$preview,$repo,$currentPayload){$assert($preview['operation']==='UPDATE_DEFINITION');$assert(!empty($preview['changes']),'Falta el diff.');$assert($repo->require('test.turno_update_demo','ENTITY')['payload']===$currentPayload,'La vista previa modificó la definición.');});
    $test('UPDATE_DEFINITION rechaza una referencia inexistente',function()use($service,$proposal,$assert){$bad=$proposal;$bad['target']='test.no_existe';try{$service->previewDefinitionUpdate($bad);throw new RuntimeException('Aceptó una referencia ausente.');}catch(RuntimeException$e){$assert(strpos($e->getMessage(),'No existe la definición')!==false);}});
    $test('UPDATE_DEFINITION valida atributos de procesos contra la entidad',function()use($service,$assert){$bad=['operation'=>'UPDATE_DEFINITION','target'=>'test.finalizar_turno_demo','type'=>'PROCESS','name'=>'Finalizar turno demo','payload'=>['steps'=>[['type'=>'UPDATE_ENTITY','entity'=>'test.turno_update_demo','id'=>['type'=>'REFERENCE','path'=>'variables.turno_id'],'data'=>['estado_inexistente'=>['type'=>'CONSTANT','value'=>'FINALIZADO']]]]]];try{$service->previewDefinitionUpdate($bad);throw new RuntimeException('Aceptó un atributo inexistente.');}catch(RuntimeException$e){$assert(strpos($e->getMessage(),'no existe en test.turno_update_demo')!==false,$e->getMessage());}});
    $test('UPDATE_DEFINITION valida campos de consultas contra la entidad origen',function()use($service,$assert){$bad=['operation'=>'UPDATE_DEFINITION','target'=>'test.turnos_ocupando_demo','type'=>'QUERY','name'=>'Turnos ocupando demo','payload'=>['source'=>'test.turno_update_demo','group_by'=>['patente_inexistente']]];try{$service->previewDefinitionUpdate($bad);throw new RuntimeException('Aceptó un campo de consulta inexistente.');}catch(RuntimeException$e){$assert(strpos($e->getMessage(),'no existe en test.turno_update_demo')!==false,$e->getMessage());}});
    $test('UPDATE_DEFINITION valida tipos y referencias de consultas y procesos',function()use($service,$assert){$bad=['operation'=>'UPDATE_DEFINITION','target'=>'test.finalizar_turno_demo','type'=>'PROCESS','name'=>'Finalizar turno demo','payload'=>['steps'=>[['type'=>'QUERY','query'=>'test.finalizar_turno_demo','parameters'=>[]]]]];try{$service->previewDefinitionUpdate($bad);throw new RuntimeException('Aceptó una referencia de tipo incorrecto.');}catch(RuntimeException$e){$assert(strpos($e->getMessage(),'debe ser de tipo QUERY')!==false,$e->getMessage());}});
    $test('UPDATE_DEFINITION soporta entidades, consultas y procesos existentes',function()use($service,$assert){
        $entity=['operation'=>'UPDATE_DEFINITION','target'=>'test.turno_update_demo','type'=>'ENTITY','name'=>'Turno update demo','payload'=>['attributes'=>[['code'=>'estado','name'=>'Estado','data_type'=>'ENUM','options'=>['GENERADO','EN_PROCESO','DEMORADO','FINALIZADO']]]]];
        $query=['operation'=>'UPDATE_DEFINITION','target'=>'test.turnos_ocupando_demo','type'=>'QUERY','name'=>'Turnos ocupando demo','payload'=>['source'=>'test.turno_update_demo','group_by'=>['estado']]];
        $process=['operation'=>'UPDATE_DEFINITION','target'=>'test.finalizar_turno_demo','type'=>'PROCESS','name'=>'Finalizar turno demo','payload'=>['steps'=>[['type'=>'UPDATE_ENTITY','entity'=>'test.turno_update_demo','id'=>['type'=>'REFERENCE','path'=>'variables.turno_id'],'data'=>['estado'=>['type'=>'CONSTANT','value'=>'FINALIZADO']]]]]];
        foreach([$entity,$query,$process]as$change){$view=$service->previewDefinitionUpdate($change);$assert($view['operation']==='UPDATE_DEFINITION'&&!empty($view['changes']));}
    });
    $test('Confirmación de actualización detecta propuestas obsoletas',function()use($service,$repo,$proposal,$assert){$preview=$service->previewDefinitionUpdate($proposal);$changed=$repo->require('test.turno_update_demo');$changed['description']='Cambio concurrente';$repo->save($changed);try{$service->saveDraft($preview);throw new RuntimeException('Sobrescribió una definición modificada después de la vista previa.');}catch(RuntimeException$e){$assert(strpos($e->getMessage(),'cambió desde que se preparó')!==false,$e->getMessage());}});
} finally {
    foreach($ids as$id)$db->execute('DELETE FROM definitions WHERE id=:id',['id'=>$id]);
}
echo"\nResultado: {$ok} OK, {$fail} fallidas\n";
exit($fail?1:0);
