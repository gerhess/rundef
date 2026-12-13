<?php
declare(strict_types=1);

namespace RunDef\MCP;

use RunDef\AI\AgentApiException;
use RunDef\AI\AgentApiService;
use RunDef\Core\Http\Request;
use Throwable;

final class AgentMcpServer
{
    private $api;private $application;private $identity;private $secret;private $protocol='2025-11-25';private $legacyInitialized=false;
    public function __construct(AgentApiService $api,string $application,string $identity,string $secret)
    {$this->api=$api;$this->application=$application;$this->identity=$identity;$this->secret=$secret;}

    public function run():void
    {
        while(($line=fgets(STDIN))!==false){if(strlen($line)>2*1024*1024){$this->write($this->error(null,-32700,'El mensaje excede el límite permitido.'));continue;}
            $message=json_decode($line,true);if(!is_array($message)||($message['jsonrpc']??'')!=='2.0'){$this->write($this->error(null,-32700,'JSON-RPC inválido.'));continue;}
            $method=(string)($message['method']??'');$id=$message['id']??null;$meta=(array)($message['params']['_meta']??[]);$modernVersion=(string)($meta['io.modelcontextprotocol/protocolVersion']??'');$modern=false;
            if($method==='notifications/initialized'||$method==='notifications/cancelled')continue;
            if(!array_key_exists('id',$message))continue;
            try{
                $modern=$modernVersion!=='';
                if($modern){if($modernVersion!=='2026-07-28'){$this->write($this->error($id,-32022,'Versión de protocolo no soportada.',['supported'=>['2026-07-28'],'requested'=>$modernVersion]));continue;}if(!isset($meta['io.modelcontextprotocol/clientCapabilities'])||!is_array($meta['io.modelcontextprotocol/clientCapabilities'])){$this->write($this->error($id,-32602,'Falta clientCapabilities en _meta.'));continue;}}
                elseif($method!=='initialize'&&!$this->legacyInitialized){$this->write($this->error($id,-32002,'Primero inicializá la conexión MCP.'));continue;}
                $result=$modern&&$method==='server/discover'?$this->discover():$this->dispatch($method,(array)($message['params']??[]));
                if($modern){$result['resultType']=$result['resultType']??'complete';$result['_meta']['io.modelcontextprotocol/serverInfo']=['name'=>'rundef-agent','title'=>'RunDef Agent API','version'=>'1.0.0'];}
                $this->write(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
            }
            catch(AgentApiException $error){$result=['content'=>[['type'=>'text','text'=>$error->getMessage()]],'isError'=>true];if($modern){$result['resultType']='complete';$result['_meta']=['io.modelcontextprotocol/serverInfo'=>['name'=>'rundef-agent','title'=>'RunDef Agent API','version'=>'1.0.0']];}$this->write(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);}
            catch(Throwable $error){$response=$this->error($id,$method==='tools/call'?-32602:-32603,$error->getMessage());if($modern)$response['_meta']=['io.modelcontextprotocol/serverInfo'=>['name'=>'rundef-agent','title'=>'RunDef Agent API','version'=>'1.0.0']];$this->write($response);}
        }
    }

    private function dispatch(string $method,array $params):array
    {
        if($method==='initialize'){$requested=(string)($params['protocolVersion']??'2025-11-25');$this->protocol=in_array($requested,['2025-11-25','2025-06-18','2024-11-05'],true)?$requested:'2025-11-25';$this->legacyInitialized=true;return['protocolVersion'=>$this->protocol,'capabilities'=>['tools'=>new \stdClass(),'resources'=>new \stdClass()],'serverInfo'=>['name'=>'rundef-agent','title'=>'RunDef Agent API','version'=>'1.0.0'],'instructions'=>'Consulta definiciones y runtime de una aplicación RunDef. Las propuestas se validan y quedan pendientes de aprobación humana. No ejecuta procesos ni modifica registros operativos.'];}
        if($method==='ping')return new \stdClass();
        if($method==='tools/list')return['tools'=>$this->tools()];
        if($method==='tools/call')return$this->callTool((string)($params['name']??''),(array)($params['arguments']??[]));
        if($method==='resources/list')return['resources'=>$this->resources()];
        if($method==='resources/read')return$this->readResource((string)($params['uri']??''));
        throw new \RuntimeException('Método MCP no admitido: '.$method);
    }

    private function tools():array
    {
        $object=['type'=>'object','additionalProperties'=>false];
        return[
            ['name'=>'rundef_catalog','title'=>'Consultar catálogo de RunDef','description'=>'Lista las definiciones, capacidades de runtime y contratos de la aplicación configurada.','inputSchema'=>$object],
            ['name'=>'rundef_get_definition','title'=>'Leer definición de RunDef','description'=>'Lee una definición ENTITY, VIEW, RULE, FUNCTION, PROCESS u otra definición existente.','inputSchema'=>['type'=>'object','properties'=>['reference'=>['type'=>'string','description'=>'Referencia namespace.codigo']],'required'=>['reference'],'additionalProperties'=>false]],
            ['name'=>'rundef_validate_definition','title'=>'Validar propuesta de definición','description'=>'Valida una definición completa y devuelve cambios; no guarda la propuesta.','inputSchema'=>$this->proposalSchema()],
            ['name'=>'rundef_propose_definition','title'=>'Enviar propuesta a RunDef','description'=>'Valida y deja una propuesta pendiente de confirmación administrativa. Nunca la aplica ni publica.','inputSchema'=>$this->proposalSchema()],
        ];
    }

    private function discover():array
    {return['supportedVersions'=>['2026-07-28'],'capabilities'=>['tools'=>new \stdClass(),'resources'=>new \stdClass()],'instructions'=>'Consulta definiciones y runtime de una aplicación RunDef. Las propuestas se validan y quedan pendientes de aprobación humana. No ejecuta procesos ni modifica registros operativos.','ttlMs'=>0,'cacheScope'=>'private','_meta'=>['io.modelcontextprotocol/serverInfo'=>['name'=>'rundef-agent','title'=>'RunDef Agent API','version'=>'1.0.0']]];}

    private function proposalSchema():array
    {
        return['type'=>'object','properties'=>['operation'=>['type'=>'string','enum'=>['CREATE_DEFINITION','UPDATE_DEFINITION']],'target'=>['type'=>'string'],'base_digest'=>['type'=>'string'],'definition'=>['type'=>'object','properties'=>['namespace'=>['type'=>'string'],'code'=>['type'=>'string'],'type'=>['type'=>'string'],'name'=>['type'=>'string'],'description'=>['type'=>'string'],'payload'=>['type'=>'object']],'required'=>['namespace','code','type','name','payload'],'additionalProperties'=>true]],'required'=>['operation','definition'],'additionalProperties'=>false];
    }

    private function callTool(string $name,array $arguments):array
    {
        if($name==='rundef_catalog'){$auth=$this->authenticate('agent.catalog.read');$result=$this->api->catalog($auth['application']);}
        elseif($name==='rundef_get_definition'){$auth=$this->authenticate('agent.definitions.read');$result=$this->api->getDefinition($auth['application'],(string)($arguments['reference']??''));}
        elseif($name==='rundef_validate_definition'||$name==='rundef_propose_definition'){$auth=$this->authenticate('agent.proposals.write');$result=$this->api->propose($auth['application'],$auth['identity'],$arguments,$name==='rundef_propose_definition');}
        else throw new \RuntimeException('Herramienta MCP no reconocida: '.$name);
        return['content'=>[['type'=>'text','text'=>json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]],'structuredContent'=>$result,'isError'=>false];
    }

    private function resources():array
    {
        $resources=[['uri'=>'rundef://'.$this->application.'/catalog','name'=>'Catálogo de RunDef','description'=>'Definiciones y capacidades de runtime.','mimeType'=>'application/json']];
        try{$auth=$this->authenticate('agent.definitions.read');foreach($this->api->catalog($auth['application'])['definitions']as$item)$resources[]=['uri'=>'rundef://'.$this->application.'/definitions/'.rawurlencode($item['reference']),'name'=>$item['reference'],'description'=>$item['name'].' · '.$item['type'],'mimeType'=>'application/json'];}catch(AgentApiException $error){if($error->getCode()===401)throw$error;}
        return$resources;
    }

    private function readResource(string $uri):array
    {
        $parts=parse_url($uri);if(($parts['scheme']??'')!=='rundef'||($parts['host']??'')!==$this->application)throw new \RuntimeException('Recurso RunDef inválido o de otra aplicación.');$path=trim((string)($parts['path']??''),'/');
        if($path==='catalog'){$auth=$this->authenticate('agent.catalog.read');$value=$this->api->catalog($auth['application']);}
        elseif(strpos($path,'definitions/')===0){$auth=$this->authenticate('agent.definitions.read');$value=$this->api->getDefinition($auth['application'],rawurldecode(substr($path,12)));}
        else throw new \RuntimeException('Recurso RunDef inexistente.');
        return['contents'=>[['uri'=>$uri,'mimeType'=>'application/json','text'=>json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]]];
    }

    private function authenticate(string $scope):array
    {$header='Basic '.base64_encode($this->identity.':'.$this->secret);return$this->api->authenticate(new Request('GET','/',[],[],['Authorization'=>$header]),$this->application,$scope);}

    private function error($id,int $code,string $message,?array $data=null):array{$error=['code'=>$code,'message'=>$message];if($data!==null)$error['data']=$data;return['jsonrpc'=>'2.0','id'=>$id,'error'=>$error];}
    private function write(array $message):void{fwrite(STDOUT,json_encode($message,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");fflush(STDOUT);}
}
