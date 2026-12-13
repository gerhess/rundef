<?php
declare(strict_types=1);
namespace RunDef\AI\Runtime;
final class AnthropicAdapter implements HttpModelAdapter
{
    public function capabilities():array{return['structured_output'=>true,'streaming'=>true,'tool_decisions'=>true,'native_tools'=>false];}
    public function body(array $profile,array $request):array
    {
        return['model'=>$profile['model'],'system'=>($profile['instructions']??'')."\n".($request['instructions']??''),'messages'=>$request['messages'],'max_tokens'=>$profile['max_output_tokens'],'stream'=>$profile['stream']??false,
            'output_config'=>['format'=>['type'=>'json_schema','schema'=>(new JsonSchema())->wire($request['output_schema'])]]];
    }
    public function countBody(array $body):array{unset($body['stream'],$body['max_tokens']);return$body;}
    public function headers(string $credential):array{return['x-api-key: '.$credential,'anthropic-version: 2023-06-01'];}
    public function countPath():string{return'/messages/count_tokens';}
    public function generatePath():string{return'/messages';}
    public function normalize(array $response):array
    {
        $text='';foreach($response['content']??[]as$block)if(($block['type']??'')==='text')$text.=$block['text']??'';
        $usage=$response['usage']??null;$input=null;
        if(is_array($usage)&&is_int($usage['input_tokens']??null))$input=$usage['input_tokens']+($usage['cache_read_input_tokens']??0)+($usage['cache_creation_input_tokens']??0);
        return['text'=>$text,'finish_reason'=>($response['stop_reason']??'')==='refusal'?'refusal':(($response['stop_reason']??'')==='end_turn'?'completed':'truncated'),'usage'=>$usage===null?null:['input_tokens'=>$input,'output_tokens'=>$usage['output_tokens']??null],'provider_request_id'=>$response['id']??null];
    }
    public function fromStream(string $stream):array
    {
        $response=null;$stopped=false;$blocks=[];
        foreach(HttpTransport::events($stream)as$event){
            if(($event['type']??'')==='message_start')$response=$event['message'];
            if(($event['type']??'')==='content_block_start')$blocks[$event['index']]=$event['content_block'];
            if(($event['type']??'')==='content_block_delta'&&($event['delta']['type']??'')==='text_delta')$blocks[$event['index']]['text']=($blocks[$event['index']]['text']??'').$event['delta']['text'];
            if(($event['type']??'')==='message_delta'&&$response!==null){$response=array_merge($response,$event['delta']??[]);$response['usage']=array_merge($response['usage']??[],$event['usage']??[]);}
            if(($event['type']??'')==='message_stop')$stopped=true;
        }
        if(!$response||!$stopped)throw new InferenceException('INVALID_MODEL_OUTPUT','El stream no contiene una respuesta completa.');
        ksort($blocks);$response['content']=array_values($blocks);return$response;
    }
}
