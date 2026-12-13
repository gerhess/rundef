<?php
declare(strict_types=1);

namespace RunDef\Runtime\Audit;

use RunDef\Core\Database\Database;
use RunDef\Support\Uuid;

final class AuditLogger
{
    private $db;
    public function __construct(Database$db){$this->db=$db;}
    public function run(string$type,?array$definition,array$inputs,callable$operation):array{$id=Uuid::v4();$start=microtime(true);$now=date('Y-m-d H:i:s');$this->db->execute("INSERT INTO execution_traces(id,definition_id,definition_version,execution_type,status,inputs_json,duration_ms,started_at) VALUES(:id,:definition,:version,:type,'RUNNING',:inputs,0,:started)",['id'=>$id,'definition'=>$definition['id']??null,'version'=>$definition['current_version']??null,'type'=>$type,'inputs'=>json_encode($inputs,JSON_UNESCAPED_UNICODE),'started'=>$now]);try{$result=$operation($id);$this->finish($id,'SUCCESS',$result,null,$start);return['trace_id'=>$id,'result'=>$result];}catch(\Throwable$e){$this->finish($id,'ERROR',null,['type'=>get_class($e),'message'=>$e->getMessage()],$start);throw$e;}}
    private function finish(string$id,string$status,$output,$error,float$start):void{$this->db->execute('UPDATE execution_traces SET status=:status,outputs_json=:outputs,error_json=:error,duration_ms=:duration,finished_at=:finished WHERE id=:id',['status'=>$status,'outputs'=>$output===null?null:json_encode($output,JSON_UNESCAPED_UNICODE),'error'=>$error===null?null:json_encode($error,JSON_UNESCAPED_UNICODE),'duration'=>(int)((microtime(true)-$start)*1000),'finished'=>date('Y-m-d H:i:s'),'id'=>$id]);}
}

