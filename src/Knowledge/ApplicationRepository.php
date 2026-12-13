<?php
declare(strict_types=1);

namespace RunDef\Knowledge;

use RunDef\Core\Database\Database;
use RunDef\Support\Uuid;
use RuntimeException;

final class ApplicationRepository
{
    private $db;
    public function __construct(Database$db){$this->db=$db;}
    public function list():array{return $this->db->fetchAll('SELECT id,code,name,tenant_id,created_at FROM applications ORDER BY name,code');}
    public function find(string$id):?array{return $this->db->fetchOne('SELECT id,code,name,tenant_id,created_at FROM applications WHERE id=:id OR code=:code LIMIT 1',['id'=>$id,'code'=>$id]);}
    public function require(string$id):array{$row=$this->find($id);if(!$row)throw new RuntimeException('Aplicación inexistente.');return$row;}
    public function create(string$code,string$name,string$tenant='default'):array{$code=trim($code);$name=trim($name);if(!preg_match('/^[a-z][a-z0-9_-]*$/',$code))throw new RuntimeException('El código de aplicación es inválido.');if($name==='')throw new RuntimeException('El nombre de aplicación es obligatorio.');if((new \RunDef\Core\Security\TenantAccess($this->db))->available())$this->db->execute('INSERT IGNORE INTO tenants(id,name,isolation_enabled,active,created_at) VALUES(:id,:name,0,1,NOW())',['id'=>$tenant,'name'=>$tenant]);$id=Uuid::v4();$this->db->execute('INSERT INTO applications(id,code,name,tenant_id,created_at) VALUES(:id,:code,:name,:tenant,NOW())',['id'=>$id,'code'=>$code,'name'=>$name,'tenant'=>$tenant]);return$this->require($id);}
    public function update(string$id,string$code,string$name):array{$current=$this->require($id);$code=trim($code);$name=trim($name);if(!preg_match('/^[a-z][a-z0-9_-]*$/',$code))throw new RuntimeException('El código debe comenzar con una letra minúscula y contener sólo letras, números, guion o guion bajo.');if($name==='')throw new RuntimeException('El nombre de aplicación es obligatorio.');$duplicate=$this->db->fetchOne('SELECT id FROM applications WHERE code=:code AND id<>:id LIMIT 1',['code'=>$code,'id'=>$current['id']]);if($duplicate)throw new RuntimeException('Ya existe una aplicación con ese código.');$this->db->execute('UPDATE applications SET code=:code,name=:name WHERE id=:id',['code'=>$code,'name'=>$name,'id'=>$current['id']]);return$this->require($current['id']);}
    public function delete(string$id):array
    {
        return$this->db->transaction(function()use($id){
            $application=$this->db->fetchOne('SELECT id,code,name,tenant_id,created_at FROM applications WHERE id=:id FOR UPDATE',['id'=>$id]);
            if(!$application)throw new RuntimeException('Aplicación inexistente.');
            $appId=$application['id'];
            if($this->db->fetchOne("SELECT migration FROM schema_migrations WHERE migration='007_process_checkpoints.sql'")){
                $pending=$this->db->fetchOne("SELECT p.id FROM process_instances p JOIN process_checkpoints c ON c.instance_id=p.id WHERE c.application_id=:app AND p.status IN ('RUNNING','CANCEL_REQUESTED','OUTCOME_UNKNOWN') LIMIT 1 FOR UPDATE",['app'=>$appId]);
                if($pending)throw new RuntimeException('Reconciliá los efectos externos pendientes antes de eliminar la aplicación.');
                // A release can outlive its mutable definition. Delete by the durable application scope too.
                $this->db->execute('DELETE p FROM process_instances p JOIN process_checkpoints c ON c.instance_id=p.id WHERE c.application_id=:app',['app'=>$appId]);
            }

            // These operational tables are related by definition_id but have no database FK.
            $this->db->execute('DELETE pi FROM process_instances pi INNER JOIN definitions d ON d.id=pi.definition_id WHERE d.application_id=:app',['app'=>$appId]);
            $this->deleteApplicationTraces($appId);

            // Remove entity records before definitions; values and relations cascade from objects.
            $this->db->execute('DELETE o FROM objects o INNER JOIN definitions d ON d.id=o.entity_id WHERE d.application_id=:app',['app'=>$appId]);
            // OAuth cache entries use a profile code instead of an application foreign key.
            $this->db->execute('DELETE cache FROM oauth_token_cache cache INNER JOIN definitions d ON cache.profile_code=CONCAT(d.namespace,\'.\',d.code) WHERE d.application_id=:app AND d.type=\'AUTH_PROFILE\'',['app'=>$appId]);
            $this->db->execute('DELETE FROM definitions WHERE application_id=:app',['app'=>$appId]);
            if($this->db->execute('DELETE FROM applications WHERE id=:app',['app'=>$appId])!==1)throw new RuntimeException('No se pudo eliminar la aplicación.');
            return$application;
        });
    }
    private function deleteApplicationTraces(string$appId):void
    {
        $pending=array_column($this->db->fetchAll('SELECT t.id FROM execution_traces t INNER JOIN definitions d ON d.id=t.definition_id WHERE d.application_id=:app',['app'=>$appId]),'id');
        $traceIds=[];
        while($pending){
            $batch=array_splice($pending,0,400);$holders=[];$params=[];
            foreach($batch as$index=>$traceId){$key='parent_'.$index;$holders[]=':'.$key;$params[$key]=$traceId;}
            foreach($this->db->fetchAll('SELECT id FROM execution_traces WHERE parent_id IN ('.implode(',',$holders).')',$params)as$row){$child=(string)$row['id'];if(!isset($traceIds[$child])){$traceIds[$child]=true;$pending[]=$child;}}
            foreach($batch as$traceId)$traceIds[(string)$traceId]=true;
        }
        foreach(array_chunk(array_keys($traceIds),400)as$batch){$holders=[];$params=[];foreach($batch as$index=>$traceId){$key='trace_'.$index;$holders[]=':'.$key;$params[$key]=$traceId;}$this->db->execute('DELETE FROM execution_traces WHERE id IN ('.implode(',',$holders).')',$params);}
    }
}
