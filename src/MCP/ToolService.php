<?php
declare(strict_types=1);
namespace RunDef\MCP;
use RunDef\Core\Database\Database;
use RunDef\Knowledge\DefinitionReader;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\RuntimeAuthorization;

final class ToolService
{
    public function __construct(private Database $db,private DefinitionReader $reader,private RuntimeAuthorization $authorization,private CatalogService $catalogs,private string $app,private \RunDef\Runtime\Artifacts\ArtifactService $artifacts){}
    public function authorize(string $reference,ExecutionContext $context):array
    {
        $d=$this->reader->require($reference,'MCP_TOOL');$this->authorization->assert('runtime.mcp.invoke',$context,$d['namespace'].'.'.$d['code']);ToolMetadata::validate($d['payload']);return$d;
    }
    public function prepare(string $reference,array $arguments,ExecutionContext $context):array
    {
        $d=$this->authorize($reference,$context);$p=$d['payload'];$this->reader->require($p['server'],'MCP_SERVER');
        [$row,$catalog,$server]=$this->catalogs->reviewed($p['catalog_id'],$p['catalog_digest'],$p['server']);
        if(ServerMetadata::digest($this->reader->require($p['server'],'MCP_SERVER')['payload'])!==ServerMetadata::digest($server[1]))throw new \RuntimeException('La configuración fijada del servidor MCP dejó de estar activa.');
        $remote=null;foreach($catalog->tools as$t)if($t->name===$p['tool_name'])$remote=$t;
        if(!$remote||($remote->execution->taskSupport??'forbidden')==='required')throw new \RuntimeException('Herramienta MCP ausente o requiere tareas no soportadas.');
        $schema=new ToolSchema();$schema->check($remote->inputSchema);if(isset($remote->outputSchema))$schema->check($remote->outputSchema);
        (new \RunDef\AI\Runtime\JsonSchema())->validate($arguments,$p['input_schema']);$wire=ToolSchema::value($arguments,$p['input_schema']);$schema->validate($wire,$remote->inputSchema);
        $json=ServerMetadata::json($wire);if(strlen($json)>65536)throw new \RuntimeException('Argumentos MCP exceden 64 KiB.');
        return['kind'=>'mcp','tool_reference'=>$d['namespace'].'.'.$d['code'],'binding_digest'=>ServerMetadata::digest($p),'server'=>$p['server'],'server_digest'=>$row['server_digest'],'catalog_id'=>$p['catalog_id'],'catalog_digest'=>$p['catalog_digest'],'tool_name'=>$p['tool_name'],'arguments_json'=>$json,'native_output_schema_json'=>isset($remote->outputSchema)?ServerMetadata::json($remote->outputSchema):null,'output_schema'=>$p['output_schema']??null,'artifact_policy'=>$p['artifacts']??null,'max_attempts'=>1];
    }
    public function verify(array $request,ExecutionContext $context):array
    {
        $arguments=json_decode($request['arguments_json'],true,64,JSON_THROW_ON_ERROR);$current=$this->prepare($request['tool_reference'],$arguments,$context);
        foreach(['binding_digest','server_digest','catalog_digest','catalog_id','tool_name','arguments_json','native_output_schema_json','output_schema','artifact_policy']as$key)if(ServerMetadata::json($current[$key])!==ServerMetadata::json($request[$key]??null))throw new \RuntimeException('La llamada MCP cambió desde su aprobación.');
        return $this->catalogs->reviewed($current['catalog_id'],$current['catalog_digest'],$current['server'])[2];
    }
    public function send(array $request,ExecutionContext $context,string $run,string $effect,string $token,int $deadline,\Closure $guard):array
    {
        $sent=false;
        try{
            $stored=$this->db->fetchOne('SELECT e.*,c.application_id FROM process_run_effects e JOIN process_checkpoints c ON c.instance_id=e.instance_id WHERE e.id=:id AND e.instance_id=:run',['id'=>$effect,'run'=>$run]);
            if(!$stored||$stored['application_id']!==$this->app||$stored['status']!=='STARTED'||!hash_equals($stored['lease_token'],$token)||ServerMetadata::json(json_decode($stored['request_json'],true))!==ServerMetadata::json($request))throw new \RuntimeException('No hay un intento durable MCP vigente.');
            $approved=false;foreach($this->db->fetchAll("SELECT detail_json FROM process_run_history WHERE instance_id=:run AND kind='APPROVAL_DECIDED' ORDER BY id DESC LIMIT 100",['run'=>$run])as$row){$proof=json_decode($row['detail_json'],true);if(($proof['approved']??false)===true&&($proof['digest']??null)===($request['approval_digest']??null))$approved=true;}
            if(!$approved)throw new \RuntimeException('Falta aprobación exacta de la llamada MCP.');
            if(is_array($request['artifact_policy']??null))$this->artifacts->checkCapacity($request['artifact_policy'],$run);
            $server=$this->verify($request,$context);$credential=isset($server[1]['secret_ref'])?$server[4]['secrets']->mcpCredential($server[1]['secret_ref']):null;
            $before=function()use($request,$context,$guard):void{$guard();$this->verify($request,$context);};
            $client=new HttpClient($server[2],$credential,max(1,min($server[1]['timeout_seconds']??20,$deadline-time())),$before);
            try{$result=$client->callReviewed($request['catalog_digest'],$request['tool_name'],json_decode($request['arguments_json'],false,64,JSON_THROW_ON_ERROR),function()use(&$sent,$before):void{$before();$sent=true;});}
            catch(\Throwable $error){if(!$sent&&$error->getMessage()==='El catálogo remoto cambió; descubrir y revisar nuevamente.')$this->catalogs->invalidate($request['catalog_id']);throw$error;}
            $json=ServerMetadata::json($result);if($credential!==null&&str_contains($json,$credential))throw new \RuntimeException('El resultado refleja credenciales.');
            if($request['native_output_schema_json']!==null&&empty($result->isError)){if(!property_exists($result,'structuredContent'))throw new \RuntimeException('Falta structuredContent.');$schema=json_decode($request['native_output_schema_json']);(new ToolSchema())->validate($result->structuredContent,$schema);}
            $decoded=json_decode($json,true,64,JSON_THROW_ON_ERROR);
            if(array_diff(array_keys($decoded),['content','structuredContent','isError','_meta']))throw new \RuntimeException('Resultado MCP con campos no admitidos.');
            return self::result($this->artifacts->capture($decoded,$request,$run,$effect,$token,$credential),$request);
        }catch(\Throwable $error){if(!$sent)throw new NoEffectException('MCP rechazado antes de intentar tools/call; no se ejecutó la herramienta.');throw new \RuntimeException('Resultado MCP no verificable después de intentar tools/call; reconciliar sin reenviar.');}
    }
    public static function result($result,array $request):array
    {
        if(!is_array($result)||array_diff(array_keys($result),['content','structuredContent','isError','_meta'])||!is_array($result['content']??null)||!array_is_list($result['content'])||count($result['content'])>100||array_key_exists('isError',$result)&&!is_bool($result['isError']))throw new \RuntimeException('Resultado MCP inválido.');
        foreach($result['content']as$block){
            if(!is_array($block))throw new \RuntimeException('Bloque MCP inválido.');
            if(($block['type']??'')==='text'){if(!is_string($block['text']??null))throw new \RuntimeException('Texto MCP inválido.');}
            elseif(($block['type']??'')==='artifact'){
                if(!is_array($request['artifact_policy']??null)||array_diff(array_keys($block),['type','artifact_id','sha256','mimeType','size','source_type'])||!is_string($block['artifact_id']??null)||!is_string($block['sha256']??null)||!preg_match('/^[0-9a-f]{64}$/D',$block['sha256'])||!is_string($block['mimeType']??null)||!is_string($block['source_type']??null)||!is_int($block['size']??null)||$block['size']<1)throw new \RuntimeException('Manifest de artefacto MCP inválido.');
            }else throw new \RuntimeException('Contenido MCP no soportado.');
        }
        if(strlen(ServerMetadata::json($result))>131072)throw new \RuntimeException('Resultado MCP excede 128 KiB.');
        if($request['native_output_schema_json']!==null&&empty($result['isError'])){if(!array_key_exists('structuredContent',$result))throw new \RuntimeException('Falta structuredContent MCP.');$s=json_decode($request['native_output_schema_json']);(new ToolSchema())->check($s);(new ToolSchema())->validate(ToolSchema::value($result['structuredContent'],json_decode($request['native_output_schema_json'],true)), $s);}
        if($request['output_schema']!==null&&empty($result['isError']))(new \RunDef\AI\Runtime\JsonSchema())->validate($result['structuredContent']??null,$request['output_schema']);
        $normalized=['content'=>array_map(static fn($block)=>$block['type']==='text'?['type'=>'text','text'=>$block['text']]:$block,$result['content']),'structuredContent'=>$result['structuredContent']??null,'isError'=>$result['isError']??false];
        if(isset($request['agent_output_schema']))(new \RunDef\AI\Runtime\JsonSchema())->validate($normalized,$request['agent_output_schema']);return$normalized;
    }
}
