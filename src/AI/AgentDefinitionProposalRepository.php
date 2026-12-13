<?php
declare(strict_types=1);

namespace RunDef\AI;

use RunDef\Core\Database\Database;
use RunDef\Support\Uuid;
use RuntimeException;

final class AgentDefinitionProposalRepository
{
    private $db;
    public function __construct(Database $db){$this->db=$db;}

    public function create(string $applicationId,string $applicationCode,string $operation,string $target,?string $baseDigest,array $definition,array $validation,string $identity):array
    {
        $id=Uuid::v4();$this->db->execute('INSERT INTO agent_definition_proposals(id,application_id,application_code,operation,target_reference,base_digest,definition_json,validation_json,status,agent_identity,created_at) VALUES(:id,:app,:code,:operation,:target,:digest,:definition,:validation,\'PENDING\',:identity,NOW())',[
            'id'=>$id,'app'=>$applicationId,'code'=>$applicationCode,'operation'=>$operation,'target'=>$target,'digest'=>$baseDigest,
            'definition'=>json_encode($definition,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),
            'validation'=>json_encode($validation,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),'identity'=>$identity,
        ]);
        return $this->find($id);
    }

    public function list(int $limit=100,bool $includeBundles=true):array
    {
        $rows=$this->db->fetchAll('SELECT p.*,a.name AS application_name FROM agent_definition_proposals p JOIN applications a ON a.id=p.application_id '.($includeBundles?'':"WHERE p.operation<>'BUILD_BUNDLE' ").'ORDER BY CASE p.status WHEN \'PENDING\' THEN 0 ELSE 1 END,p.created_at DESC LIMIT '.max(1,min(300,$limit)));
        return array_map([$this,'decode'],$rows);
    }

    public function find(string $id):array
    {
        $row=$this->db->fetchOne('SELECT p.*,a.name AS application_name FROM agent_definition_proposals p JOIN applications a ON a.id=p.application_id WHERE p.id=:id',['id'=>$id]);
        if(!$row)throw new RuntimeException('No se encontró la propuesta del agente.');
        return $this->decode($row);
    }

    public function lock(string $id):array
    {
        $row=$this->db->fetchOne('SELECT * FROM agent_definition_proposals WHERE id=:id FOR UPDATE',['id'=>$id]);
        if(!$row)throw new RuntimeException('No se encontró la propuesta del agente.');
        return $this->decode($row);
    }

    public function markReviewed(string $id,string $status,array $user,string $note='',?string $definitionId=null):void
    {
        $this->db->execute('UPDATE agent_definition_proposals SET status=:status,reviewed_by=:user,reviewed_by_name=:name,review_note=:note,applied_definition_id=:definition,reviewed_at=NOW() WHERE id=:id',[
            'status'=>$status,'user'=>$user['id']??null,'name'=>(string)($user['display_name']??$user['username']??'Administrador'),
            'note'=>mb_substr(trim($note),0,1000),'definition'=>$definitionId,'id'=>$id,
        ]);
    }

    private function decode(array $row):array
    {
        $row['definition']=json_decode((string)$row['definition_json'],true)?:[];
        $row['validation']=json_decode((string)$row['validation_json'],true)?:[];
        unset($row['definition_json'],$row['validation_json']);
        return $row;
    }
}
