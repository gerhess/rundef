<?php
declare(strict_types=1);

namespace RunDef\AI;

use RunDef\Core\Database\Database;
use RunDef\Support\Uuid;
use RuntimeException;

final class CapabilityRequestRepository
{
    private $db;

    public function __construct(Database $db) { $this->db=$db; }

    public function create(string $applicationId,string $applicationCode,array $proposal,array $user): array
    {
        $this->requirePermission('capabilities.request',$user);
        $resolved=(new \RunDef\Core\Security\Auth($this->db))->resolve((string)($user['id']??''));
        if(!(new \RunDef\Core\Security\TenantAccess($this->db))->canApplication($resolved??[],$applicationId))throw new \RunDef\Core\Security\AuthorizationException('Solicitud fuera del cliente autorizado.');
        $id=Uuid::v4();$now=date('Y-m-d H:i:s');
        $this->db->execute('INSERT INTO capability_requests(id,application_id,application_code,name,proposal_json,status,requested_by,requested_by_name,created_at) VALUES(:id,:application,:code,:name,:proposal,\'PENDING\',:user,:user_name,:created)',[
            'id'=>$id,'application'=>$applicationId,'code'=>$applicationCode,'name'=>$proposal['name'],
            'proposal'=>json_encode($proposal,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),
            'user'=>$user['id']??null,'user_name'=>(string)($user['display_name']??$user['username']??'Usuario'),'created'=>$now,
        ]);
        return $this->find($id);
    }

    public function list(int $limit=100,?array $actor=null): array
    {
        $this->requirePermission('capabilities.review',$actor);
        $rows=$this->db->fetchAll('SELECT * FROM capability_requests ORDER BY CASE status WHEN \'PENDING\' THEN 0 ELSE 1 END, created_at DESC LIMIT '.max(1,min(300,$limit)));
        $user=(new \RunDef\Core\Security\Auth($this->db))->resolve((string)(($actor??(new \RunDef\Core\Security\Auth($this->db))->user())['id']??''));
        $rows=array_values(array_filter($rows,fn($row)=>(new \RunDef\Core\Security\TenantAccess($this->db))->canApplication($user??[],$row['application_id'])));
        return array_map([$this,'decode'],$rows);
    }

    public function review(string $id,string $decision,array $user,string $note=''): array
    {
        $this->requirePermission('capabilities.review',$user);
        $decision=strtoupper($decision);
        if(!in_array($decision,['APPROVED_FOR_DEVELOPMENT','REJECTED'],true))throw new RuntimeException('La decisión de revisión no es válida.');
        return $this->db->transaction(function()use($id,$decision,$user,$note){
            $row=$this->db->fetchOne('SELECT id,status,application_id FROM capability_requests WHERE id=:id FOR UPDATE',['id'=>$id]);
            $this->requirePermission('capabilities.review',$user);
            if(!$row)throw new RuntimeException('No se encontró la solicitud de capacidad.');
            $resolved=(new \RunDef\Core\Security\Auth($this->db))->resolve((string)($user['id']??''));
            if(!(new \RunDef\Core\Security\TenantAccess($this->db))->canApplication($resolved??[],$row['application_id']))throw new \RunDef\Core\Security\AuthorizationException('Solicitud fuera del cliente autorizado.');
            if($row['status']!=='PENDING')throw new RuntimeException('Esta solicitud ya fue revisada.');
            $this->db->execute('UPDATE capability_requests SET status=:status,reviewed_by=:user,reviewed_by_name=:user_name,review_note=:note,reviewed_at=:reviewed WHERE id=:id',[
                'status'=>$decision,'user'=>$user['id']??null,'user_name'=>(string)($user['display_name']??$user['username']??'Administrador'),
                'note'=>mb_substr(trim($note),0,1000),'reviewed'=>date('Y-m-d H:i:s'),'id'=>$id,
            ]);
            return $this->find($id);
        });
    }

    private function requirePermission(string $permission,?array $actor):void
    {
        if (!(new \RunDef\Core\Security\Auth($this->db))->can($permission,$actor)) {
            throw new \RunDef\Core\Security\AuthorizationException('La operación requiere '.$permission.'.');
        }
    }

    private function find(string $id): array
    {
        $row=$this->db->fetchOne('SELECT * FROM capability_requests WHERE id=:id',['id'=>$id]);
        if(!$row)throw new RuntimeException('No se encontró la solicitud de capacidad.');
        return $this->decode($row);
    }

    private function decode(array $row): array
    {
        $proposal=json_decode((string)$row['proposal_json'],true);
        $row['proposal']=is_array($proposal)?$proposal:[];
        unset($row['proposal_json']);
        return $row;
    }
}
