<?php
declare(strict_types=1);
namespace RunDef\MCP;

use RunDef\Core\Database\Database;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\RuntimeFactory;

/** Review of remote metadata grants no invocation capability. */
final class CatalogService
{
    public function __construct(private Database $db,private RuntimeFactory $factory,private string $app,private string $environment,private array $config) {}
    private function authorize(string $permission,ExecutionContext $context,string $resource): void
    {
        $this->factory->build($this->app)['runtime_authorization']->assert($permission,$context,$resource);
    }
    private function server(string $reference): array
    {
        $graph=$this->factory->build($this->app);$definition=$graph['runtime_definitions']->require($reference,'MCP_SERVER');
        $payload=$definition['payload'];ServerMetadata::validate($payload);
        if (!($payload['enabled']??true)) throw new \RuntimeException('Servidor MCP deshabilitado.');
        $endpoint=$this->config['endpoints'][$payload['endpoint_key']]??null;
        if (!is_array($endpoint)) throw new \RuntimeException('Endpoint MCP no autorizado/configurado por el host.');
        $credentialRevision=isset($payload['secret_ref'])?$graph['secrets']->mcpCredentialRevision($payload['secret_ref']):null;
        return [$definition['namespace'].'.'.$definition['code'],$payload,$endpoint,ServerMetadata::digest([$payload,$endpoint,$credentialRevision]),$graph];
    }
    public function discover(string $reference,ExecutionContext $context): array
    {
        $this->authorize('mcp.catalog.read',$context,$this->app);
        $this->authorize('mcp.catalog.discover',$context,$reference);
        if ($this->db->pdo()->inTransaction()) throw new \RuntimeException('Discovery MCP requiere una operación independiente, sin transacción abierta.');
        [$reference,$payload,$endpoint,$serverDigest,$graph]=$this->server($reference);
        $this->authorize('mcp.catalog.discover',$context,$reference);
        $this->db->execute("INSERT INTO mcp_catalogs(application_id,environment,server_reference,server_digest,status,created_by,created_at) VALUES(:app,:env,:server,:digest,'DISCOVERING',:actor,NOW())",['app'=>$this->app,'env'=>$this->environment,'server'=>$reference,'digest'=>$serverDigest,'actor'=>$context->get('user')['id']??null]);
        $id=$this->db->pdo()->lastInsertId();
        try {
            $credential=isset($payload['secret_ref'])?$graph['secrets']->mcpCredential($payload['secret_ref']):null;
            $client=new DiscoveryClient($endpoint,$credential,$payload['timeout_seconds']??20,function()use($context,$reference,$serverDigest,$credential,$payload):void{
                $this->authorize('mcp.catalog.discover',$context,$reference);
                $current=$this->server($reference);if($current[3]!==$serverDigest)throw new \RuntimeException('La configuración MCP cambió.');
                if($credential!==null&&!hash_equals($credential,$current[4]['secrets']->mcpCredential($payload['secret_ref'])))throw new \RuntimeException('La credencial MCP cambió.');
            });
            $catalog=$client->discover();$json=ServerMetadata::json($catalog);
            if($credential!==null && str_contains($json,$credential))throw new \RuntimeException('El servidor devolvió material de autenticación en el catálogo.');
            $digest=hash('sha256',$json);
            $this->db->transaction(function()use($id,$context,$reference,$serverDigest,$json,$digest):void{
                $this->db->fetchOne('SELECT id FROM applications WHERE id=:id FOR UPDATE',['id'=>$this->app]);$this->authorize('mcp.catalog.discover',$context,$reference);
                if ($this->server($reference)[3]!==$serverDigest) throw new \RuntimeException('La configuración MCP cambió durante discovery.');
                $newer=$this->db->fetchOne("SELECT catalog_digest,server_digest FROM mcp_catalogs WHERE application_id=:app AND environment=:env AND server_reference=:server AND id>:id AND status NOT IN ('FAILED','DISCOVERING') ORDER BY id DESC LIMIT 1",['app'=>$this->app,'env'=>$this->environment,'server'=>$reference,'id'=>$id]);
                $obsolete=$newer && ($newer['catalog_digest']!==$digest || $newer['server_digest']!==$serverDigest);
                if (!$obsolete) $this->db->execute("UPDATE mcp_catalogs SET status='STALE' WHERE application_id=:app AND environment=:env AND server_reference=:server AND id<:id AND status IN ('APPROVED','DISCOVERED') AND (server_digest<>:server_digest OR catalog_digest<>:digest)",['app'=>$this->app,'env'=>$this->environment,'server'=>$reference,'id'=>$id,'server_digest'=>$serverDigest,'digest'=>$digest]);
                $this->db->execute('UPDATE mcp_catalogs SET status=:status,catalog_digest=:digest,catalog_json=:catalog,completed_at=NOW() WHERE id=:id',['id'=>$id,'status'=>$obsolete?'STALE':'DISCOVERED','digest'=>$digest,'catalog'=>$json]);
            });
        } catch (\Throwable $error) {
            // Never persist remote response bodies, authentication headers or vault values.
            $this->db->execute("UPDATE mcp_catalogs SET status='FAILED',error_message='Discovery no completado; revisar disponibilidad, permisos y compatibilidad.',completed_at=NOW() WHERE id=:id",['id'=>$id]);
            if ($error instanceof \RunDef\Core\Security\AuthorizationException) throw $error;
            throw new \RuntimeException('No se completó discovery MCP. Registro '.$id.'; sin habilitar herramientas.');
        }
        return $this->detail($id,$context);
    }
    public function listing(ExecutionContext $context): array
    {
        $this->authorize('mcp.catalog.read',$context,$this->app);
        $rows=$this->db->fetchAll('SELECT id,server_reference,server_digest,catalog_digest,status,error_message,created_by,reviewed_by,created_at,completed_at,reviewed_at FROM mcp_catalogs WHERE application_id=:app AND environment=:env ORDER BY id DESC LIMIT 100',['app'=>$this->app,'env'=>$this->environment]);
        foreach($rows as&$row){$row['id']=(string)$row['id'];$row=$this->effective($row);}unset($row);return $rows;
    }
    public function servers(ExecutionContext $context): array
    {
        $this->authorize('mcp.catalog.read',$context,$this->app);
        return array_map(static fn(array $d)=>['reference'=>$d['namespace'].'.'.$d['code'],'name'=>$d['name'],'enabled'=>$d['payload']['enabled']??true],$this->factory->build($this->app)['runtime_definitions']->list('MCP_SERVER'));
    }
    private function row(string $id): array
    {
        if (!preg_match('/^[1-9][0-9]{0,19}$/D',$id)) throw new \RuntimeException('Identificador de catálogo inválido.');
        $row=$this->db->fetchOne('SELECT * FROM mcp_catalogs WHERE id=:id AND application_id=:app AND environment=:env',['id'=>$id,'app'=>$this->app,'env'=>$this->environment]);
        if (!$row) throw new \RuntimeException('Catálogo MCP inexistente.');$row['id']=(string)$row['id'];return $row;
    }
    private function effective(array $row): array
    {
        if (in_array($row['status'],['APPROVED','DISCOVERED'],true)) {
            try { $current=$this->server($row['server_reference'])[3]; } catch (\RuntimeException $e) { $current=null; }
            if ($current!==$row['server_digest']) {$row['stored_status']=$row['status'];$row['status']='STALE';}
        }
        return $row;
    }
    public function detail(string $id,ExecutionContext $context): array
    {
        $this->authorize('mcp.catalog.read',$context,$this->app);$row=$this->effective($this->row($id));
        if ($row['catalog_json']!==null && !hash_equals($row['catalog_digest'],hash('sha256',$row['catalog_json']))) throw new \RuntimeException('El catálogo perdió integridad.');
        $row['catalog']=$row['catalog_json']===null?null:json_decode($row['catalog_json'],false,64,JSON_THROW_ON_ERROR);unset($row['catalog_json']);
        $row['executable']=false;return $row;
    }
    public function review(string $id,string $digest,bool $approved,ExecutionContext $context): array
    {
        $this->authorize('mcp.catalog.read',$context,$this->app);
        $this->authorize('mcp.catalog.review',$context,$this->app);$actor=$context->get('user');if (!is_array($actor)) throw new \RuntimeException('Revisar catálogos exige identidad humana.');
        $this->db->transaction(function()use($id,$digest,$approved,$context,$actor):void{
            $this->db->fetchOne('SELECT id FROM applications WHERE id=:id FOR UPDATE',['id'=>$this->app]);$this->authorize('mcp.catalog.review',$context,$this->app);$row=$this->row($id);
            if ($row['status']!=='DISCOVERED' || !hash_equals($row['catalog_digest']??'',$digest) || !hash_equals($digest,hash('sha256',$row['catalog_json']??''))) throw new \RuntimeException('Catálogo cambiado o ya revisado.');
            if ($this->server($row['server_reference'])[3]!==$row['server_digest']) throw new \RuntimeException('La configuración MCP cambió; descubrir y revisar nuevamente.');
            $latest=$this->db->fetchOne("SELECT id,catalog_digest,server_digest FROM mcp_catalogs WHERE application_id=:app AND environment=:env AND server_reference=:server AND status IN ('DISCOVERED','APPROVED','REJECTED') ORDER BY id DESC LIMIT 1",['app'=>$this->app,'env'=>$this->environment,'server'=>$row['server_reference']]);
            if (!$latest || $latest['catalog_digest']!==$digest || $latest['server_digest']!==$row['server_digest']) throw new \RuntimeException('Existe un catálogo más reciente.');
            $this->db->execute('UPDATE mcp_catalogs SET status=:status,reviewed_by=:actor,reviewed_at=NOW() WHERE id=:id',['id'=>$id,'status'=>$approved?'APPROVED':'REJECTED','actor'=>$actor['id']]);
        });return $this->detail($id,$context);
    }
    /** Host-internal execution boundary; runtime permission is checked by ToolService. */
    public function reviewed(string $id,string $digest,string $server):array
    {
        $row=$this->effective($this->row($id));
        if($row['status']!=='APPROVED'||$row['server_reference']!==$server||!hash_equals($row['catalog_digest']??'',$digest)||!hash_equals($digest,hash('sha256',$row['catalog_json']??'')))throw new \RuntimeException('El catálogo MCP no está revisado o cambió.');
        return[$row,json_decode($row['catalog_json'],false,64,JSON_THROW_ON_ERROR),$this->server($server)];
    }
    public function invalidate(string $id):void
    {
        $this->row($id);$this->db->execute("UPDATE mcp_catalogs SET status='STALE' WHERE id=:id AND application_id=:app AND status='APPROVED'",['id'=>$id,'app'=>$this->app]);
    }
}
