<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$container=require dirname(__DIR__).'/bootstrap.php';
$db=$container->get('db');
$applications=$container->get('applications');
$app=$applications->create('delete_test_'.bin2hex(random_bytes(4)),'Aplicación de eliminación');
$definitionId=$objectId=$relatedObjectId=$rootTraceId=$childTraceId=$unrelatedTraceId=$instanceId=null;
$check=function(bool$condition,string$message):void{if(!$condition)throw new RuntimeException($message);};
$count=function(string$sql,array$params=[] )use($db):int{return(int)$db->fetchOne($sql,$params)['total'];};
try{
    $repo=new RunDef\Knowledge\DefinitionRepository($db,$app['id']);
    $definition=$repo->save(['namespace'=>'test','code'=>'delete_record','type'=>'ENTITY','name'=>'Registro descartable','status'=>'DRAFT','payload'=>['attributes'=>[['code'=>'label','name'=>'Etiqueta','data_type'=>'STRING']]]]);
    $definitionId=$definition['id'];
    $profile=$repo->save(['namespace'=>'test','code'=>'delete_oauth','type'=>'AUTH_PROFILE','name'=>'Perfil OAuth descartable','status'=>'DRAFT','payload'=>['strategy'=>'NONE']]);
    $db->execute('INSERT INTO oauth_token_cache(profile_code,environment,token_ciphertext,expires_at,updated_at) VALUES(:profile,:environment,:token,DATE_ADD(NOW(),INTERVAL 1 HOUR),NOW())',['profile'=>'test.delete_oauth','environment'=>$container->get('config')['environment'],'token'=>'encrypted-test-token']);
    $db->execute('INSERT INTO definition_versions(id,definition_id,version,status,source_json,created_at) VALUES(:id,:definition,1,\'DRAFT\',:source,NOW())',['id'=>RunDef\Support\Uuid::v4(),'definition'=>$definitionId,'source'=>json_encode($definition)]);
    $db->execute('INSERT INTO definition_dependencies(definition_id,depends_on_id,dependency_type) VALUES(:source,:target,\'TEST\')',['source'=>$definitionId,'target'=>$definitionId]);
    $data=new RunDef\Runtime\Engine\DataEngine($db,$repo);
    $object=$data->create('test.delete_record',['label'=>'dato privado'],RunDef\Runtime\ExecutionContext::system(['tenant'=>'delete_test']));
    $objectId=$object['id'];
    $relatedObject=$data->create('test.delete_record',['label'=>'destino relacionado'],RunDef\Runtime\ExecutionContext::system(['tenant'=>'delete_test']));
    $relatedObjectId=$relatedObject['id'];
    $db->execute('INSERT INTO object_relations(source_object_id,relation_code,target_object_id,position) VALUES(:source,\'related\',:target,0)',['source'=>$objectId,'target'=>$relatedObjectId]);
    $rootTraceId=RunDef\Support\Uuid::v4();$childTraceId=RunDef\Support\Uuid::v4();$unrelatedTraceId=RunDef\Support\Uuid::v4();
    $insertTrace=function(string$id,?string$parent,?string$definitionId)use($db):void{$db->execute('INSERT INTO execution_traces(id,parent_id,definition_id,definition_version,execution_type,status,duration_ms,started_at) VALUES(:id,:parent,:definition,1,\'TEST\',\'SUCCESS\',0,NOW())',['id'=>$id,'parent'=>$parent,'definition'=>$definitionId]);};
    $insertTrace($rootTraceId,null,$definitionId);$insertTrace($childTraceId,$rootTraceId,null);$insertTrace($unrelatedTraceId,null,null);
    $instanceId=RunDef\Support\Uuid::v4();$db->execute('INSERT INTO process_instances(id,definition_id,definition_version,status,variables_json,started_at,updated_at) VALUES(:id,:definition,1,\'RUNNING\',\'{}\',NOW(),NOW())',['id'=>$instanceId,'definition'=>$definitionId]);
    $integrations=new RunDef\Integration\IntegrationRepository($db,$app['id']);
    $integrations->createIdentity('delete_test_identity','Identidad temporal','API_KEY','delete-test-key');
    $message=$integrations->createMessage('INBOUND',['endpoint_code'=>'test.delete','idempotency_key'=>'delete-test']);
    $integrations->attempt($message['id'],'ERROR');
    $config=$container->get('config');
    $vault=new RunDef\Integration\SecretVault($db,$app['id'],$config['environment'],$config['integration']['master_key']);
    $vault->put('delete_test_secret','temporary-secret','TOKEN');
    $integrations->enforceRateLimit('test.delete','127.0.0.1',5,60);
    $integrations->rejectReplay('delete-test-replay');

    $applications->delete($app['id']);
    $check($applications->find($app['id'])===null,'La aplicación sigue presente.');
    foreach(['definitions','objects','object_values','object_relations','definition_versions','definition_dependencies','process_instances','execution_traces','integration_identities','integration_messages','integration_attempts','integration_secrets','integration_rate_limits','integration_replay_tokens','oauth_token_cache']as$table){
        if($table==='definitions')$remaining=$count('SELECT COUNT(*) AS total FROM definitions WHERE application_id=:app',['app'=>$app['id']]);
        elseif($table==='objects')$remaining=$count('SELECT COUNT(*) AS total FROM objects WHERE id IN (:first,:second)',['first'=>$objectId,'second'=>$relatedObjectId]);
        elseif($table==='object_values')$remaining=$count('SELECT COUNT(*) AS total FROM object_values WHERE object_id IN (:first,:second)',['first'=>$objectId,'second'=>$relatedObjectId]);
        elseif($table==='object_relations')$remaining=$count('SELECT COUNT(*) AS total FROM object_relations WHERE source_object_id=:source OR target_object_id=:target',['source'=>$objectId,'target'=>$relatedObjectId]);
        elseif($table==='definition_versions')$remaining=$count('SELECT COUNT(*) AS total FROM definition_versions WHERE definition_id=:id',['id'=>$definitionId]);
        elseif($table==='definition_dependencies')$remaining=$count('SELECT COUNT(*) AS total FROM definition_dependencies WHERE definition_id=:source OR depends_on_id=:target',['source'=>$definitionId,'target'=>$definitionId]);
        elseif($table==='process_instances')$remaining=$count('SELECT COUNT(*) AS total FROM process_instances WHERE id=:id',['id'=>$instanceId]);
        elseif($table==='execution_traces')$remaining=$count('SELECT COUNT(*) AS total FROM execution_traces WHERE id IN (:root,:child)',['root'=>$rootTraceId,'child'=>$childTraceId]);
        elseif($table==='integration_identities')$remaining=$count('SELECT COUNT(*) AS total FROM integration_identities WHERE application_id=:app',['app'=>$app['id']]);
        elseif($table==='integration_messages')$remaining=$count('SELECT COUNT(*) AS total FROM integration_messages WHERE application_id=:app',['app'=>$app['id']]);
        elseif($table==='integration_attempts')$remaining=$count('SELECT COUNT(*) AS total FROM integration_attempts WHERE message_id=:id',['id'=>$message['id']]);
        elseif($table==='integration_secrets')$remaining=$count('SELECT COUNT(*) AS total FROM integration_secrets WHERE application_id=:app',['app'=>$app['id']]);
        elseif($table==='integration_rate_limits')$remaining=$count('SELECT COUNT(*) AS total FROM integration_rate_limits WHERE application_id=:app',['app'=>$app['id']]);
        elseif($table==='integration_replay_tokens')$remaining=$count('SELECT COUNT(*) AS total FROM integration_replay_tokens WHERE application_id=:app',['app'=>$app['id']]);
        else $remaining=$count('SELECT COUNT(*) AS total FROM oauth_token_cache WHERE profile_code=:profile',['profile'=>'test.delete_oauth']);
        $check($remaining===0,"Quedaron registros en {$table}.");
    }
    $check($count('SELECT COUNT(*) AS total FROM execution_traces WHERE id=:id',['id'=>$unrelatedTraceId])===1,'Se eliminó una traza ajena a la aplicación.');
    echo "[OK] Eliminación transaccional limpia definiciones, versiones, dependencias, registros, procesos, trazas e integraciones sin tocar datos ajenos.\n";
}finally{
    if($applications->find($app['id'])){
        $db->execute('DELETE FROM oauth_token_cache WHERE profile_code=:profile',['profile'=>'test.delete_oauth']);
        if($objectId)$db->execute('DELETE FROM objects WHERE id=:id',['id'=>$objectId]);
        if($relatedObjectId)$db->execute('DELETE FROM objects WHERE id=:id',['id'=>$relatedObjectId]);
        if($definitionId){$db->execute('DELETE FROM process_instances WHERE definition_id=:id',['id'=>$definitionId]);$db->execute('DELETE FROM execution_traces WHERE definition_id=:id',['id'=>$definitionId]);$db->execute('DELETE FROM definitions WHERE id=:id',['id'=>$definitionId]);}
        $db->execute('DELETE FROM applications WHERE id=:id',['id'=>$app['id']]);
    }
    if($unrelatedTraceId)$db->execute('DELETE FROM execution_traces WHERE id=:id',['id'=>$unrelatedTraceId]);
}
