<?php
declare(strict_types=1);
namespace RunDef\MCP;

/** Bounded MCP HTTP session; no public generic RPC entry point. */
final class HttpClient
{
    public const VERSION='2025-11-25';
    private int $id=0;
    private ?string $session=null;
    private bool $initialized=false;
    private float $deadline;
    public function __construct(private array $endpoint,private ?string $credential, int $timeout,private \Closure $beforeRequest)
    {
        $this->deadline=microtime(true)+$timeout;
    }
    public function discover(): object
    {
        $init=$this->request('initialize',(object)['protocolVersion'=>self::VERSION,'capabilities'=>(object)[],'clientInfo'=>(object)['name'=>'RunDef','version'=>'0.1']]);
        if (($init->protocolVersion??null)!==self::VERSION || !is_object($init->capabilities??null) || !is_object($init->serverInfo??null) || !is_string($init->serverInfo->name??null) || !is_string($init->serverInfo->version??null)) throw new \RuntimeException('Inicialización MCP incompatible.');
        $this->initialized=true;
        $this->request('notifications/initialized',(object)[],true);
        $catalog=(object)['protocolVersion'=>self::VERSION,'serverInfo'=>$init->serverInfo,'capabilities'=>$init->capabilities,'tools'=>[],'resources'=>[],'resourceTemplates'=>[],'prompts'=>[]];
        foreach (['tools'=>['tools/list','tools','name'],'resources'=>['resources/list','resources','uri'],'resourceTemplates'=>['resources/templates/list','resources','uriTemplate'],'prompts'=>['prompts/list','prompts','name']] as $kind=>[$method,$capability,$identity]) {
            if (!property_exists($init->capabilities,$capability)) continue;
            if (!is_object($init->capabilities->$capability)) throw new \RuntimeException('Capacidad MCP inválida.');
            $cursor=null;$cursors=[];$items=[];
            for ($page=0;$page<4;$page++) {
                $result=$this->request($method,$cursor===null?(object)[]:(object)['cursor'=>$cursor]);
                if (!is_array($result->$kind??null) || !array_is_list($result->$kind)) throw new \RuntimeException('Lista MCP inválida.');
                foreach ($result->$kind as $item) {
                    if (!is_object($item) || !is_string($item->$identity??null) || $item->$identity==='' || strlen($item->$identity)>2000 || isset($items[$item->$identity])) throw new \RuntimeException('Identificador MCP inválido o duplicado.');
                    if ($kind==='tools' && (!is_object($item->inputSchema??null) || ($item->inputSchema->type??null)!=='object')) throw new \RuntimeException('Esquema de herramienta MCP inválido.');
                    $items[$item->$identity]=$item;
                    if (count($items)>100) throw new \RuntimeException('Catálogo MCP excede el límite de elementos.');
                }
                $cursor=$result->nextCursor??null;
                if ($cursor===null) break;
                if (!is_string($cursor) || $cursor==='' || strlen($cursor)>2000 || isset($cursors[$cursor]) || $page===3) throw new \RuntimeException('Paginación MCP inválida o excesiva.');
                $cursors[$cursor]=true;
            }
            ksort($items);$catalog->$kind=array_values($items);
        }
        if (strlen(ServerMetadata::json($catalog))>524288) throw new \RuntimeException('Catálogo MCP demasiado grande.');
        return $catalog;
    }
    public function callReviewed(string $digest,string $tool,object $arguments,\Closure $beforeSend): object
    {
        if (ServerMetadata::digest($this->discover())!==$digest) throw new \RuntimeException('El catálogo remoto cambió; descubrir y revisar nuevamente.');
        $beforeSend();
        return $this->request('tools/call',(object)['name'=>$tool,'arguments'=>$arguments]);
    }
    private function request(string $method,object $params,bool $notification=false): object
    {
        ($this->beforeRequest)();
        $remaining=(int)ceil(($this->deadline-microtime(true))*1000);
        if ($remaining<=0) throw new \RuntimeException('Plazo total MCP vencido.');
        $url=$this->endpoint['url']??'';$parts=is_string($url)?parse_url($url):false;
        if (!$parts || empty($parts['host']) || isset($parts['user'],$parts['pass']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || isset($parts['query'])) throw new \RuntimeException('Endpoint MCP inválido.');
        $host=trim($parts['host'],'[]');$port=$parts['port']??443;
        $fixture=($this->endpoint['allow_insecure_loopback']??false)===true && $host==='127.0.0.1' && ($parts['scheme']??'')==='http';
        if (!$fixture && ($parts['scheme']??'')!=='https') throw new \RuntimeException('MCP requiere HTTPS.');
        if ($fixture) $port=$parts['port']??80;
        $addresses=[];
        if (filter_var($host,FILTER_VALIDATE_IP)) $addresses[]=$host;
        else $addresses=$this->endpoint['addresses']??[]; // Host-pinned addresses: no rebinding or unbounded DNS lookup.
        if (!is_array($addresses) || !array_is_list($addresses) || count($addresses)>8) throw new \RuntimeException('Direcciones MCP inválidas.');
        if (!$addresses) throw new \RuntimeException('No se pudo resolver el endpoint MCP.');
        foreach ($addresses as $address) {
            if (!is_string($address) || !filter_var($address,FILTER_VALIDATE_IP)) throw new \RuntimeException('IP MCP inválida.');
            if (!$fixture && ($this->endpoint['allow_private']??false)!==true && !$this->publicAddress($address)) throw new \RuntimeException('Dirección privada o reservada MCP no autorizada por el host.');
        }
        $body=['jsonrpc'=>'2.0','method'=>$method,'params'=>$params];if (!$notification) $body['id']=++$this->id;
        $headers=['Content-Type: application/json','Accept: application/json, text/event-stream'];
        if ($this->initialized) $headers[]='MCP-Protocol-Version: '.self::VERSION;
        if ($this->session!==null) $headers[]='Mcp-Session-Id: '.$this->session;
        if ($this->credential!==null) {
            if (strlen($this->credential)>8192 || !preg_match('#^[A-Za-z0-9._~+/\-]+=*$#D',$this->credential)) throw new \RuntimeException('Credencial MCP inválida.');
            $headers[]='Authorization: Bearer '.$this->credential;
        }
        $buffer='';$responseHeaders=[];$headerBytes=0;
        $curl=curl_init($url);
        $address=$addresses[0];if (str_contains($address,':')) $address='['.$address.']';
        curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>$headers,CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,CURLOPT_RESOLVE=>filter_var($host,FILTER_VALIDATE_IP)?[]:[$host.':'.$port.':'.$address],CURLOPT_CONNECTTIMEOUT_MS=>min(3000,$remaining),CURLOPT_TIMEOUT_MS=>$remaining,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$buffer):int{if(strlen($buffer)+strlen($chunk)>1048576)return 0;$buffer.=$chunk;return strlen($chunk);},
            CURLOPT_HEADERFUNCTION=>static function($handle,string $line)use(&$responseHeaders,&$headerBytes):int{if(($headerBytes+=strlen($line))>16384)return 0;if(str_contains($line,':')){[$name,$value]=explode(':',$line,2);$responseHeaders[strtolower(trim($name))]=trim($value);}return strlen($line);}]);
        $ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);
        if ($ok===false) throw new \RuntimeException('Respuesta MCP no confirmada dentro de los límites.');
        if ($status<200 || $status>=300) throw new \RuntimeException('Servidor MCP respondió HTTP '.$status.'.');
        if ($notification) { if ($status!==202 || $buffer!=='') throw new \RuntimeException('Acuse MCP inválido.');return (object)[]; }
        if ($status!==200) throw new \RuntimeException('Respuesta MCP requiere HTTP 200.');
        if ($method==='initialize' && isset($responseHeaders['mcp-session-id'])) {
            $session=$responseHeaders['mcp-session-id'];if (!preg_match('/^[\x21-\x7e]{1,256}$/D',$session)) throw new \RuntimeException('Sesión MCP inválida.');$this->session=$session;
        }
        $type=strtolower(trim(explode(';',$responseHeaders['content-type']??'')[0]));
        try {
            if ($type==='application/json') $messages=[json_decode($buffer,false,64,JSON_THROW_ON_ERROR)];
            elseif ($type==='text/event-stream') {
                $messages=[];foreach(preg_split('/\r?\n\r?\n/',$buffer) as $frame){$data=[];foreach(preg_split('/\r?\n/',$frame)as$line)if(str_starts_with($line,'data:'))$data[]=ltrim(substr($line,5));if($data)$messages[]=json_decode(implode("\n",$data),false,64,JSON_THROW_ON_ERROR);}
            } else throw new \RuntimeException('Content-Type MCP no soportado.');
        } catch (\JsonException $error) { throw new \RuntimeException('JSON MCP inválido.'); }
        $response=null;
        foreach($messages as$message) {
            if (!is_object($message) || ($message->jsonrpc??null)!=='2.0') throw new \RuntimeException('Mensaje MCP inválido.');
            if (isset($message->method)) { if (!is_string($message->method) || property_exists($message,'id')) throw new \RuntimeException('Solicitud de servidor no soportada por este cliente de discovery.');continue; }
            if (($message->id??null)!==$body['id'] || $response!==null) throw new \RuntimeException('ID de respuesta MCP no coincide.');
            $response=$message;
        }
        if ($response && property_exists($response,'error') && !property_exists($response,'result') && is_object($response->error) && ($response->error->code??null)===-32601 && in_array($method,['resources/list','resources/templates/list'],true)) return (object)[$method==='resources/list'?'resources':'resourceTemplates'=>[]];
        if (!$response || property_exists($response,'error') || !is_object($response->result??null)) throw new \RuntimeException('RPC MCP rechazado o sin resultado.');
        return $response->result;
    }
    private function publicAddress(string $address): bool
    {
        $bytes=inet_pton($address);if($bytes===false)return false;
        if(strlen($bytes)===4 && ord($bytes[0])>=224)return false;
        if(strlen($bytes)===16 && ord($bytes[0])===255)return false;
        if (defined('FILTER_FLAG_GLOBAL_RANGE')) return filter_var($address,FILTER_VALIDATE_IP,constant('FILTER_FLAG_GLOBAL_RANGE'))!==false && !str_starts_with(strtolower($address),'::ffff:');
        // Older PHP hosts fail closed for this new network capability.
        throw new \RuntimeException('El cliente MCP requiere PHP 8.2 o superior para validar destinos.');
    }
}
