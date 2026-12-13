<?php
declare(strict_types=1);

namespace RunDef\Integration;

use RunDef\Core\Database\Database;
use RunDef\Support\Uuid;
use RuntimeException;

final class IntegrationRepository
{
    private $db;private $applicationId;
    public function __construct(Database$db,string$applicationId){$this->db=$db;$this->applicationId=$applicationId;}
    public function createIdentity(string$code,string$name,string$type,string$credential,array$configuration=[],array$scopes=[],?string$expiresAt=null):array
    {
        $id=Uuid::v4();$now=date('Y-m-d H:i:s');$hash=$credential===''?null:password_hash($credential,PASSWORD_DEFAULT);
        $this->db->execute('INSERT INTO integration_identities(id,application_id,code,name,auth_type,credential_hash,configuration_json,scopes_json,active,expires_at,created_at,updated_at) VALUES(:id,:app,:code,:name,:type,:hash,:configuration,:scopes,1,:expires,:created,:updated) ON DUPLICATE KEY UPDATE name=VALUES(name),auth_type=VALUES(auth_type),credential_hash=VALUES(credential_hash),configuration_json=VALUES(configuration_json),scopes_json=VALUES(scopes_json),active=1,expires_at=VALUES(expires_at),updated_at=VALUES(updated_at)',['id'=>$id,'app'=>$this->applicationId,'code'=>$code,'name'=>$name,'type'=>strtoupper($type),'hash'=>$hash,'configuration'=>json_encode($configuration),'scopes'=>json_encode($scopes),'expires'=>$expiresAt,'created'=>$now,'updated'=>$now]);return$this->identity($code);
    }
    public function identity(string$code):array
    {
        $row=$this->db->fetchOne('SELECT * FROM integration_identities WHERE application_id=:app AND code=:code',['app'=>$this->applicationId,'code'=>$code]);if(!$row)throw new RuntimeException("Identidad de integración inexistente: {$code}");$row['configuration']=json_decode($row['configuration_json']?:'{}',true);$row['scopes']=json_decode($row['scopes_json']?:'[]',true);return$row;
    }
    public function verifyCredential(string$code,string$credential):?array
    {
        $identity=$this->identity($code);if(!(bool)$identity['active']||($identity['expires_at']&&strtotime($identity['expires_at'])<time()))return null;if(!$identity['credential_hash']||!password_verify($credential,$identity['credential_hash']))return null;unset($identity['credential_hash']);return$identity;
    }
    public function findIdempotent(string$direction,string$endpoint,string$idempotencyKey):?array
    {
        if($idempotencyKey==='')return null;return$this->decode($this->db->fetchOne('SELECT * FROM integration_messages WHERE application_id=:app AND direction=:direction AND endpoint_code=:endpoint AND idempotency_key=:idempotency',['app'=>$this->applicationId,'direction'=>$direction,'endpoint'=>$endpoint,'idempotency'=>$idempotencyKey]));
    }
    public function createMessage(string$direction,array$data,string$status='PENDING'):array
    {
        $id=Uuid::v4();$now=date('Y-m-d H:i:s');$this->db->execute('INSERT INTO integration_messages(id,application_id,direction,endpoint_code,connector_code,correlation_id,idempotency_key,status,attempts,available_at,request_json,created_at,updated_at) VALUES(:id,:app,:direction,:endpoint,:connector,:correlation,:idempotency,:status,0,:available,:request,:created,:updated)',['id'=>$id,'app'=>$this->applicationId,'direction'=>$direction,'endpoint'=>$data['endpoint_code']??null,'connector'=>$data['connector_code']??null,'correlation'=>$data['correlation_id']??Uuid::v4(),'idempotency'=>$data['idempotency_key']??null,'status'=>$status,'available'=>$data['available_at']??$now,'request'=>json_encode($data['request']??[]),'created'=>$now,'updated'=>$now]);return$this->message($id);
    }
    public function message(string$id):array{$row=$this->db->fetchOne('SELECT * FROM integration_messages WHERE id=:id AND application_id=:app',['id'=>$id,'app'=>$this->applicationId]);if(!$row)throw new RuntimeException('Mensaje de integración inexistente.');return$this->decode($row);}
    public function reserve(int$limit=20):array
    {
        return$this->db->transaction(function()use($limit){$rows=$this->db->fetchAll("SELECT * FROM integration_messages WHERE application_id=:app AND status IN ('PENDING','RETRY') AND available_at<=NOW() ORDER BY available_at LIMIT ".max(1,min(100,$limit))." FOR UPDATE SKIP LOCKED",['app'=>$this->applicationId]);foreach($rows as&$row){$this->db->execute("UPDATE integration_messages SET status='PROCESSING',attempts=attempts+1,updated_at=NOW() WHERE id=:id",['id'=>$row['id']]);$row=$this->message($row['id']);}return$rows;});
    }
    public function complete(string$id,$response,?string$traceId=null):void{$this->db->execute("UPDATE integration_messages SET status='COMPLETED',response_json=:response,trace_id=:trace,updated_at=NOW() WHERE id=:id",['response'=>json_encode($response),'trace'=>$traceId,'id'=>$id]);}
    public function fail(string$id,\Throwable$error,int$maxAttempts=5,int$delaySeconds=60):void{$message=$this->message($id);$status=(int)$message['attempts']>=$maxAttempts?'DEAD':'RETRY';$available=date('Y-m-d H:i:s',time()+$delaySeconds);$this->db->execute('UPDATE integration_messages SET status=:status,error_json=:error,available_at=:available,updated_at=NOW() WHERE id=:id',['status'=>$status,'error'=>json_encode(['type'=>get_class($error),'message'=>$error->getMessage()]),'available'=>$available,'id'=>$id]);}
    public function attempt(string$messageId,string$status,array$request=[],$response=null,?\Throwable$error=null,int$durationMs=0):void{$message=$this->message($messageId);$this->db->execute('INSERT INTO integration_attempts(id,message_id,attempt_number,status,request_json,response_json,error_json,duration_ms,created_at) VALUES(:id,:message,:attempt,:status,:request,:response,:error,:duration,NOW())',['id'=>Uuid::v4(),'message'=>$messageId,'attempt'=>$message['attempts'],'status'=>$status,'request'=>json_encode($request),'response'=>json_encode($response),'error'=>$error?json_encode(['type'=>get_class($error),'message'=>$error->getMessage()]):null,'duration'=>$durationMs]);}
    public function identities():array{$rows=$this->db->fetchAll('SELECT code,name,auth_type,configuration_json,scopes_json,active,expires_at,created_at,updated_at FROM integration_identities WHERE application_id=:app ORDER BY code',['app'=>$this->applicationId]);foreach($rows as&$row){$row['configuration']=json_decode($row['configuration_json']?:'{}',true);$row['scopes']=json_decode($row['scopes_json']?:'[]',true);unset($row['configuration_json'],$row['scopes_json']);}return$rows;}
    public function messages(?string$status=null,int$limit=100):array{$sql='SELECT * FROM integration_messages WHERE application_id=:app';$params=['app'=>$this->applicationId];if($status){$sql.=' AND status=:status';$params['status']=strtoupper($status);}$sql.=' ORDER BY created_at DESC LIMIT '.max(1,min(500,$limit));$rows=$this->db->fetchAll($sql,$params);return array_map(fn($row)=>$this->decode($row),$rows);}
    public function attempts(string$messageId):array{$rows=$this->db->fetchAll('SELECT * FROM integration_attempts WHERE message_id=:message ORDER BY attempt_number,created_at',['message'=>$messageId]);foreach($rows as&$row)foreach(['request_json'=>'request','response_json'=>'response','error_json'=>'error']as$source=>$target)$row[$target]=json_decode($row[$source]?:'null',true);return$rows;}
    public function requeue(string$id):array{$message=$this->message($id);if(!in_array($message['status'],['DEAD','ERROR','RETRY'],true))throw new RuntimeException('Sólo se pueden reprocesar mensajes fallidos.');$this->db->execute("UPDATE integration_messages SET status='PENDING',attempts=0,error_json=NULL,available_at=NOW(),updated_at=NOW() WHERE id=:id",['id'=>$id]);return$this->message($id);}
    public function enforceRateLimit(string$endpoint,string$key,int$limit,int$windowSeconds):void
    {
        if($limit<1)return;$key=hash('sha256',$key);$this->db->transaction(function()use($endpoint,$key,$limit,$windowSeconds){$row=$this->db->fetchOne('SELECT * FROM integration_rate_limits WHERE application_id=:app AND endpoint_code=:endpoint AND bucket_key=:bucket FOR UPDATE',['app'=>$this->applicationId,'endpoint'=>$endpoint,'bucket'=>$key]);$now=time();if(!$row||strtotime($row['window_started_at'])<=$now-$windowSeconds){$this->db->execute('INSERT INTO integration_rate_limits(application_id,endpoint_code,bucket_key,window_started_at,request_count,updated_at) VALUES(:app,:endpoint,:bucket,NOW(),1,NOW()) ON DUPLICATE KEY UPDATE window_started_at=NOW(),request_count=1,updated_at=NOW()',['app'=>$this->applicationId,'endpoint'=>$endpoint,'bucket'=>$key]);return;}if((int)$row['request_count']>=$limit)throw new RuntimeException('Límite de solicitudes excedido.');$this->db->execute('UPDATE integration_rate_limits SET request_count=request_count+1,updated_at=NOW() WHERE application_id=:app AND endpoint_code=:endpoint AND bucket_key=:bucket',['app'=>$this->applicationId,'endpoint'=>$endpoint,'bucket'=>$key]);});
    }
    public function rejectReplay(string$token,int$ttlSeconds=300):void
    {
        $hash=hash('sha256',$token);$this->db->execute('DELETE FROM integration_replay_tokens WHERE application_id=:app AND expires_at<NOW()',['app'=>$this->applicationId]);try{$this->db->execute('INSERT INTO integration_replay_tokens(application_id,token_hash,expires_at,created_at) VALUES(:app,:token,:expires,NOW())',['app'=>$this->applicationId,'token'=>$hash,'expires'=>date('Y-m-d H:i:s',time()+max(1,$ttlSeconds))]);}catch(\Throwable$error){throw new RuntimeException('Solicitud repetida detectada.');}
    }
        private function decode(?array$row):?array{if(!$row)return null;foreach(['request_json'=>'request','response_json'=>'response','error_json'=>'error']as$source=>$target)$row[$target]=json_decode($row[$source]?:'null',true);return$row;}
}
