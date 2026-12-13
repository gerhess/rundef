<?php
declare(strict_types=1);
namespace RunDef\AI\Runtime;

/** Endpoints are host configuration, never model/agent metadata. No redirects or implicit retries. */
final class HttpTransport
{
    public function post(string $url,array $headers,array $body,int $timeout):string
    {
        $curl=curl_init($url);$buffer='';$overflow=false;
        curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json'], $headers),CURLOPT_POSTFIELDS=>json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>min(5,$timeout),CURLOPT_TIMEOUT=>max(1,$timeout),CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$buffer,&$overflow):int{if(strlen($buffer)+strlen($chunk)>1048576){$overflow=true;return 0;}$buffer.=$chunk;return strlen($chunk);}]);
        $ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);
        if($ok===false||$overflow)throw new InferenceException('PROVIDER_UNAVAILABLE',$overflow?'Respuesta del proveedor demasiado grande.':'No se pudo confirmar la respuesta del proveedor.',false);
        if($status<200||$status>=300)throw new InferenceException($status===429?'RATE_LIMITED':'PROVIDER_UNAVAILABLE','El proveedor respondió HTTP '.$status.'.',true,in_array($status,[429,500,502,503,504],true));
        return$buffer;
    }
    public static function events(string $stream):array
    {
        $events=[];
        foreach(preg_split('/\r?\n\r?\n/',$stream)as$frame){$lines=[];foreach(preg_split('/\r?\n/',$frame)as$line)if(str_starts_with($line,'data:'))$lines[]=ltrim(substr($line,5));if(!$lines)continue;$data=implode("\n",$lines);if($data==='[DONE]')continue;
            try{$events[]=json_decode($data,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new InferenceException('INVALID_MODEL_OUTPUT','Evento de streaming inválido.');}
        }
        return$events;
    }
}
