<?php
declare(strict_types=1);
namespace RunDef\Runtime\Artifacts;

use RunDef\Core\Database\Database;
use RunDef\Core\Http\Response;
use RunDef\Integration\SecretVault;
use RunDef\MCP\ServerMetadata;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\RuntimeAuthorization;
use RunDef\Support\Uuid;

/** Encrypted, bounded execution evidence. Remote URIs are never fetched. */
final class ArtifactService
{
    public function __construct(private Database $db,private SecretVault $vault,private RuntimeAuthorization $authorization,private string $app,private string $environment,private bool $configuredKey){}
    private function reference(array $row):array
    {
        return ['type'=>'artifact','artifact_id'=>$row['id'],'sha256'=>$row['sha256'],'mimeType'=>$row['mime_type'],'size'=>(int)$row['byte_size'],'source_type'=>$row['source_type']];
    }
    public function checkCapacity(array $policy,string $run):void
    {
        if(!$this->configuredKey)throw new \RuntimeException('Artefactos requieren RUNDEF_MASTER_KEY configurada; no se usa la clave pública de desarrollo.');
        ArtifactPolicy::check($policy);
        $used=$this->db->fetchOne('SELECT COALESCE(SUM(byte_size),0) AS bytes,COUNT(*) AS n FROM execution_artifacts WHERE application_id=:app AND environment=:env',['app'=>$this->app,'env'=>$this->environment]);$runUsed=$this->db->fetchOne('SELECT COALESCE(SUM(byte_size),0) AS bytes FROM execution_artifacts WHERE instance_id=:run',['run'=>$run]);
        if((int)$used['n']+$policy['max_items']>10000||(int)$used['bytes']+$policy['max_bytes']>52428800||(int)$runUsed['bytes']+$policy['max_bytes']>5242880)throw new \RuntimeException('No hay capacidad para el máximo de artefactos aprobado.');
    }
    private function base64(string $data,int $limit):string
    {
        if(strlen($data)>4*(int)ceil($limit/3)+4)throw new \RuntimeException('Artefacto base64 demasiado grande.');
        $bytes=base64_decode($data,true);if($bytes===false||$bytes===''||strlen($bytes)>$limit||base64_encode($bytes)!==$data)throw new \RuntimeException('Base64 de artefacto inválido o fuera de límites.');return$bytes;
    }
    private function uri($uri):string
    {
        if(!is_string($uri)||strlen($uri)>4096||preg_match('/[\x00-\x20\x7f]/',$uri)||!preg_match('/^([a-z][a-z0-9+.-]*):/i',$uri,$m)||in_array(strtolower($m[1]),['javascript','data','vbscript'],true))throw new \RuntimeException('Identificador remoto de artefacto inválido.');
        return$uri;
    }
    private function decode(array $block,array $policy):array
    {
        $kind=$block['type']??'';$limit=$policy['max_bytes'];
        if(in_array($kind,['image','audio'],true)){
            if(!is_string($block['data']??null)||!is_string($block['mimeType']??null))throw new \RuntimeException('Bloque multimedia inválido.');
            $mime=$block['mimeType'];$bytes=$this->base64($block['data'],$limit);
            if($kind==='image'&&!str_starts_with($mime,'image/')||$kind==='audio'&&!str_starts_with($mime,'audio/'))throw new \RuntimeException('Tipo multimedia no coincide con MIME.');
        }elseif($kind==='resource'){
            $r=$block['resource']??null;if(!is_array($r))throw new \RuntimeException('Recurso embebido inválido.');$this->uri($r['uri']??null);
            if(array_key_exists('text',$r)===array_key_exists('blob',$r))throw new \RuntimeException('Recurso requiere text o blob, no ambos.');
            $mime=$r['mimeType']??'text/plain';
            if(array_key_exists('text',$r)){if(!is_string($r['text'])||!in_array($mime,['text/plain','text/csv','application/json'],true))throw new \RuntimeException('Recurso de texto inválido.');$bytes=$r['text'];}
            else{if(!is_string($r['blob']))throw new \RuntimeException('Blob inválido.');$bytes=$this->base64($r['blob'],$limit);}
        }elseif($kind==='resource_link'){
            if(!($policy['allow_links']??false))throw new \RuntimeException('Enlaces no permitidos por este binding.');
            $uri=$this->uri($block['uri']??null);$name=$block['name']??'';if(!is_string($name)||$name===''||mb_strlen($name)>200)throw new \RuntimeException('Nombre de enlace inválido.');
            $mime='application/json';$bytes=ServerMetadata::json(['uri'=>$uri,'name'=>$name,'mimeType'=>is_string($block['mimeType']??null)?$block['mimeType']:null,'trust'=>'untrusted_remote_link','downloaded'=>false]);
        }else throw new \RuntimeException('Tipo de contenido MCP no soportado.');
        if(!is_string($mime)||!in_array($mime,$policy['mime_types'],true)||!in_array($mime,ArtifactPolicy::MIME,true)||$bytes===''||strlen($bytes)>$limit)throw new \RuntimeException('MIME o tamaño de artefacto no autorizado.');
        $detected=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if(str_starts_with($mime,'image/')){
            $image=@getimagesizefromstring($bytes);if(!$image||($image['mime']??null)!==$mime||$detected!==$mime||$image[0]>4096||$image[1]>4096||$image[0]*$image[1]>16777216)throw new \RuntimeException('Imagen inválida, discordante o demasiado grande.');
        }elseif($mime==='audio/wav'){
            if(strlen($bytes)<44||substr($bytes,0,4)!=='RIFF'||substr($bytes,8,4)!=='WAVE'||!in_array($detected,['audio/x-wav','audio/wav'],true))throw new \RuntimeException('Audio WAV inválido.');
        }elseif($mime==='audio/mpeg'){if($detected!=='audio/mpeg')throw new \RuntimeException('Audio MPEG inválido.');}
        elseif($mime==='application/pdf'){if(!str_starts_with($bytes,'%PDF-')||$detected!=='application/pdf')throw new \RuntimeException('PDF inválido.');}
        else{
            if(!mb_check_encoding($bytes,'UTF-8')||str_contains($bytes,"\0"))throw new \RuntimeException('Artefacto de texto inválido.');
            if($mime==='application/json')json_decode($bytes,false,64,JSON_THROW_ON_ERROR);
        }
        return['bytes'=>$bytes,'mime'=>$mime,'kind'=>$kind,'sha256'=>hash('sha256',$bytes),'size'=>strlen($bytes)];
    }
    /** Worker-only: capture belongs to the exact committed, leased intent. */
    public function capture(array $result,array $request,string $run,string $effect,string $token,?string $credential=null):array
    {
        if(!is_array($result['content']??null)||!array_is_list($result['content'])||count($result['content'])>100)throw new \RuntimeException('Contenido MCP inválido.');
        $pending=[];$total=0;$policy=$request['artifact_policy']??null;
        foreach($result['content']as$index=>$block){
            if(!is_array($block))throw new \RuntimeException('Bloque MCP inválido.');
            if(($block['type']??'')==='text')continue;
            if(!is_array($policy))throw new \RuntimeException('El binding no autoriza artefactos.');ArtifactPolicy::check($policy);
            if(count($pending)>=$policy['max_items'])throw new \RuntimeException('Demasiados artefactos en resultado.');
            $pending[$index]=$this->decode($block,$policy);if($credential!==null&&str_contains($pending[$index]['bytes'],$credential))throw new \RuntimeException('Artefacto refleja material de autenticación.');$total+=$pending[$index]['size'];if($total>$policy['max_bytes'])throw new \RuntimeException('Artefactos exceden el presupuesto de bytes.');
        }
        if(!$pending)return$result;
        if(!$this->configuredKey)throw new \RuntimeException('La captura requiere una clave privada configurada.');
        return$this->db->transaction(function()use($pending,$result,$request,$run,$effect,$token):array{
            $this->db->fetchOne('SELECT id FROM applications WHERE id=:id FOR UPDATE',['id'=>$this->app]);
            $row=$this->db->fetchOne('SELECT e.*,c.application_id,c.environment,c.state_json,p.status AS run_status FROM process_run_effects e JOIN process_checkpoints c ON c.instance_id=e.instance_id JOIN process_instances p ON p.id=e.instance_id WHERE e.id=:id AND e.instance_id=:run FOR UPDATE',['id'=>$effect,'run'=>$run]);
            if(!$row||$row['application_id']!==$this->app||$row['environment']!==$this->environment||$row['status']!=='STARTED'||!in_array($row['run_status'],['RUNNING','CANCEL_REQUESTED'],true)||(json_decode($row['state_json'],true)['pending_effect']??null)!==$effect||!hash_equals($row['lease_token'],$token)||time()>=(int)$row['lease_until']||ServerMetadata::json(json_decode($row['request_json'],true))!==ServerMetadata::json($request))throw new \RuntimeException('Captura sin lease/intención durable vigentes.');
            foreach($pending as$index=>$asset){
                $old=$this->db->fetchOne('SELECT * FROM execution_artifacts WHERE effect_id=:effect AND block_index=:block',['effect'=>$effect,'block'=>$index]);
                if($old){if($old['sha256']!==$asset['sha256']||$old['mime_type']!==$asset['mime']||$old['source_type']!==$asset['kind'])throw new \RuntimeException('El artefacto del intento ya tiene otro contenido.');$result['content'][$index]=$this->reference($old);continue;}
                $used=$this->db->fetchOne('SELECT COALESCE(SUM(byte_size),0) AS bytes,COUNT(*) AS n FROM execution_artifacts WHERE application_id=:app AND environment=:env',['app'=>$this->app,'env'=>$this->environment]);$runUsed=$this->db->fetchOne('SELECT COALESCE(SUM(byte_size),0) AS bytes FROM execution_artifacts WHERE instance_id=:run',['run'=>$run]);
                if((int)$used['n']>=10000||(int)$used['bytes']+$asset['size']>52428800||(int)$runUsed['bytes']+$asset['size']>5242880)throw new \RuntimeException('Cuota de artefactos agotada.');
                $id=Uuid::v4();$this->db->execute('INSERT INTO execution_artifacts(id,application_id,environment,instance_id,effect_id,block_index,tool_reference,binding_digest,catalog_digest,source_type,mime_type,byte_size,sha256,ciphertext,created_at) VALUES(:id,:app,:env,:run,:effect,:block,:tool,:binding,:catalog,:kind,:mime,:size,:sha,:cipher,NOW())',[
                    'id'=>$id,'app'=>$this->app,'env'=>$this->environment,'run'=>$run,'effect'=>$effect,'block'=>$index,'tool'=>$request['tool_reference'],'binding'=>$request['binding_digest'],'catalog'=>$request['catalog_digest'],'kind'=>$asset['kind'],'mime'=>$asset['mime'],'size'=>$asset['size'],'sha'=>$asset['sha256'],'cipher'=>$this->vault->seal($asset['bytes'])]);
                $result['content'][$index]=['type'=>'artifact','artifact_id'=>$id,'sha256'=>$asset['sha256'],'mimeType'=>$asset['mime'],'size'=>$asset['size'],'source_type'=>$asset['kind']];
            }
            return$result;
        });
    }
    public function verifyResult(array $result,array $request,string $run,string $effect):void
    {
        $count=0;$bytes=0;$policy=$request['artifact_policy']??null;
        foreach($result['content']??[]as$index=>$block)if(($block['type']??'')==='artifact'){
            if(!is_array($policy))throw new \RuntimeException('Artefacto no autorizado por la intención.');ArtifactPolicy::check($policy);
            $row=$this->owned($block['artifact_id']??'');if($row['instance_id']!==$run||$row['effect_id']!==$effect||(int)$row['block_index']!==$index||$row['binding_digest']!==$request['binding_digest']||$row['catalog_digest']!==$request['catalog_digest']||ServerMetadata::json($this->reference($row))!==ServerMetadata::json($block))throw new \RuntimeException('Referencia de artefacto no corresponde al intento.');
            $count++;$bytes+=(int)$row['byte_size'];if(!in_array($row['mime_type'],$policy['mime_types'],true)||$count>$policy['max_items']||$bytes>$policy['max_bytes'])throw new \RuntimeException('Artefacto excede la política congelada.');
        }
    }
    private function owned(string $id):array
    {
        if(!preg_match('/^[0-9a-f-]{36}$/D',$id))throw new \RuntimeException('ID de artefacto inválido.');
        $row=$this->db->fetchOne('SELECT a.id,a.application_id,a.environment,a.instance_id,a.effect_id,a.block_index,a.tool_reference,a.binding_digest,a.catalog_digest,a.source_type,a.mime_type,a.byte_size,a.sha256,a.created_at,c.process_reference FROM execution_artifacts a JOIN process_checkpoints c ON c.instance_id=a.instance_id WHERE a.id=:id AND a.application_id=:app AND a.environment=:env',['id'=>$id,'app'=>$this->app,'env'=>$this->environment]);if(!$row)throw new \RuntimeException('Artefacto inexistente.');return$row;
    }
    private function readable(string $id,ExecutionContext $context):array
    {
        $row=$this->owned($id);$this->authorization->assert('runtime.artifacts.read',$context,$row['tool_reference']);$this->authorization->assert('runtime.runs.read',$context,$row['process_reference']);return$row;
    }
    public function detail(string $id,ExecutionContext $context):array
    {
        $row=$this->readable($id,$context);unset($row['ciphertext']);$row['byte_size']=(int)$row['byte_size'];return$row;
    }
    public function listing(string $run,ExecutionContext $context):array
    {
        $source=$this->db->fetchOne('SELECT process_reference FROM process_checkpoints WHERE instance_id=:run AND application_id=:app AND environment=:env',['run'=>$run,'app'=>$this->app,'env'=>$this->environment]);if(!$source)throw new \RuntimeException('Ejecución de artefactos inexistente.');$this->authorization->assert('runtime.runs.read',$context,$source['process_reference']);
        $rows=$this->db->fetchAll('SELECT a.id FROM execution_artifacts a JOIN process_run_effects e ON e.id=a.effect_id WHERE a.application_id=:app AND a.environment=:env AND a.instance_id=:run ORDER BY e.ordinal,a.block_index LIMIT 100',['app'=>$this->app,'env'=>$this->environment,'run'=>$run]);
        $out=[];foreach($rows as$row){try{$out[]=$this->detail($row['id'],$context);}catch(\RunDef\Core\Security\AuthorizationException $e){}}return$out;
    }
    public function download(string $id,ExecutionContext $context):Response
    {
        $row=$this->readable($id,$context);if(!$this->configuredKey)throw new \RuntimeException('Descargar requiere la clave privada de artefactos configurada.');$payload=$this->db->fetchOne('SELECT ciphertext FROM execution_artifacts WHERE id=:id AND application_id=:app AND environment=:env',['id'=>$id,'app'=>$this->app,'env'=>$this->environment]);if(!$payload)throw new \RuntimeException('Artefacto ya no disponible.');$bytes=$this->vault->unseal($payload['ciphertext']);if(strlen($bytes)!==(int)$row['byte_size']||!hash_equals($row['sha256'],hash('sha256',$bytes)))throw new \RuntimeException('Artefacto perdió integridad.');
        $extensions=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','audio/wav'=>'wav','audio/mpeg'=>'mp3','application/pdf'=>'pdf','application/json'=>'json','text/plain'=>'txt','text/csv'=>'csv'];
        if(!isset($extensions[$row['mime_type']]))throw new \RuntimeException('MIME de artefacto no soportado.');
        return new Response($bytes,200,['Content-Type'=>$row['mime_type'],'Content-Length'=>(string)strlen($bytes),'Content-Disposition'=>'attachment; filename="artifact_'.$row['id'].'.'.$extensions[$row['mime_type']].'"','Cache-Control'=>'no-store, private','X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>"sandbox; default-src 'none'; frame-ancestors 'none'",'X-Frame-Options'=>'DENY','Referrer-Policy'=>'no-referrer']);
    }
}
