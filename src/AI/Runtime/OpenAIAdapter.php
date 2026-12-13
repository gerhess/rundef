<?php
declare(strict_types=1);
namespace RunDef\AI\Runtime;
final class OpenAIAdapter implements HttpModelAdapter
{
    public function capabilities():array{return['structured_output'=>true,'streaming'=>true,'tool_decisions'=>true,'native_tools'=>false];}
    public function body(array $profile,array $request):array
    {
        return['model'=>$profile['model'],'instructions'=>($profile['instructions']??'')."\n".($request['instructions']??''),'input'=>$request['messages'],'max_output_tokens'=>$profile['max_output_tokens'],'store'=>false,'stream'=>$profile['stream']??false,
            'text'=>['format'=>['type'=>'json_schema','name'=>'rundef_output','strict'=>true,'schema'=>(new JsonSchema())->wire($request['output_schema'])]]];
    }
    public function countBody(array $body):array{unset($body['stream'],$body['store'],$body['max_output_tokens']);return$body;}
    public function headers(string $credential):array{return['Authorization: Bearer '.$credential];}
    public function countPath():string{return'/responses/input_tokens';}
    public function generatePath():string{return'/responses';}
    public function normalize(array $response):array
    {
        $text='';$refusal=false;
        foreach($response['output']??[]as$item){if(($item['type']??'')!=='message')continue;foreach($item['content']??[]as$block){if(($block['type']??'')==='refusal')$refusal=true;if(($block['type']??'')==='output_text')$text.=$block['text']??'';}}
        $usage=$response['usage']??null;
        return['text'=>$text,'finish_reason'=>$refusal?'refusal':(($response['status']??'')==='completed'?'completed':'truncated'),'usage'=>$usage===null?null:['input_tokens'=>$usage['input_tokens']??null,'output_tokens'=>$usage['output_tokens']??null],'provider_request_id'=>$response['id']??null];
    }
    public function fromStream(string $stream):array
    {
        foreach(HttpTransport::events($stream)as$event)if(($event['type']??'')==='response.completed')return$event['response'];
        throw new InferenceException('INVALID_MODEL_OUTPUT','El stream no contiene una respuesta completa.');
    }
}
