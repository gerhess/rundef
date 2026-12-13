<?php
declare(strict_types=1);
namespace RunDef\AI\Runtime;
use RunDef\Core\Database\Database;
use RunDef\Integration\SecretVault;
use RunDef\Knowledge\DefinitionReader;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\RuntimeAuthorization;

final class InferenceRuntime
{
    private BudgetLedger $ledger;
    public function __construct(private Database $db,private DefinitionReader $reader,private SecretVault $vault,private RuntimeAuthorization $authorization,private array $config){$this->ledger=new BudgetLedger($db);}
    public function profile(string $reference,ExecutionContext $context):array
    {
        $definition=$this->reader->require($reference,'LLM_MODEL');$reference=$definition['namespace'].'.'.$definition['code'];
        $this->authorization->assert('runtime.llm.invoke',$context,$reference);$profile=$definition['payload'];(new InferenceMetadata())->validate('LLM_MODEL',$profile);if($profile['provider']==='codex_cli')$profile['tariff']=['version'=>'codex-plan-unpriced','currency'=>'USD','input_microusd_per_token'=>0,'output_microusd_per_token'=>0];return$profile;
    }
    private function requestAuthority(array $request,ExecutionContext $context): void
    {
        if(!isset($request['agent_reference']))return;
        $agent=$this->reader->require($request['agent_reference'],'AGENT');
        $this->authorization->assert('runtime.agent.execute',$context,$agent['qualified_code']);
        if($agent['payload']['model_profile']!==$request['profile'])throw new \RuntimeException('Perfil distinto del agente autorizado.');
        \RunDef\AI\Skills\SkillRuntime::instructions($agent['payload'],['runtime_definitions'=>$this->reader,'runtime_authorization'=>$this->authorization],$context);
    }
    public function generate(string $runId,string $effectId,string $token,array $request,ExecutionContext $context,int $deadline):array
    {
        $this->requestAuthority($request,$context);$profile=$this->profile($request['profile'],$context);$adapter=$this->adapter($profile['provider']);$schema=new JsonSchema();$schema->check($request['output_schema']);
        if(!is_array($request['messages'])||!array_is_list($request['messages'])||count($request['messages'])>30)throw new InferenceException('INVALID_INPUT','Conversación de inferencia inválida.');
        foreach($request['messages']as$message)if(!is_array($message)||!in_array($message['role']??'', ['user','assistant'],true)||!is_string($message['content']??null))throw new InferenceException('INVALID_INPUT','Mensaje de inferencia inválido.');
        if($profile['provider']==='codex_cli')return$this->generateCodex($runId,$effectId,$token,$request,$profile,$context,$deadline);
        $body=$adapter->body($profile,$request);try{$credential=$this->vault->providerCredential($profile['secret_ref'],$profile['provider']);}catch(\Throwable $error){throw new InferenceException('NOT_AUTHORIZED','La credencial LLM no está disponible para este proveedor.');}$headers=$adapter->headers($credential);
        $base=$this->endpoint($profile['provider']);$transport=new HttpTransport();$deadline=min($deadline,time()+80);$last=null;
        for($attempt=1;$attempt<=($profile['attempts']??1);$attempt++){
            $this->requestAuthority($request,$context);$this->profile($request['profile'],$context);$this->remaining($deadline);
            $call=$this->ledger->reserve($runId,$effectId,$token,$request['budget_id']??$runId,$request['profile'],$profile);$usage=null;$providerId=null;
            try{
                // Reserve before any network. Failed/unknown preflights retain the conservative reservation.
                try{$raw=$transport->post($base.$adapter->countPath(),$headers,$adapter->countBody($body),min(5,$this->remaining($deadline)));$count=json_decode($raw,true,64,JSON_THROW_ON_ERROR);}
                catch(\JsonException $error){throw new InferenceException('INVALID_MODEL_OUTPUT','Conteo de tokens inválido.');}
                if(!is_int($count['input_tokens']??null)||$count['input_tokens']<0||$count['input_tokens']>$profile['max_input_tokens'])throw new InferenceException('CONTEXT_LIMIT','La entrada no cumple el límite de tokens publicado.');
                $this->requestAuthority($request,$context);$this->profile($request['profile'],$context);$this->remaining($deadline);
                $raw=$transport->post($base.$adapter->generatePath(),$headers,$body,min($profile['timeout_seconds'],$this->remaining($deadline)));
                try{$native=($profile['stream']??false)?$adapter->fromStream($raw):json_decode($raw,true,128,JSON_THROW_ON_ERROR);}
                catch(\JsonException $error){throw new InferenceException('INVALID_MODEL_OUTPUT','El proveedor no devolvió JSON válido.');}
                if(!is_array($native))throw new InferenceException('INVALID_MODEL_OUTPUT','Respuesta de inferencia inválida.');
                $response=$adapter->normalize($native);$usage=$response['usage'];$providerId=is_string($response['provider_request_id'])?$response['provider_request_id']:null;
                if($usage!==null&&(!is_int($usage['input_tokens'])||!is_int($usage['output_tokens'])||$usage['input_tokens']<0||$usage['output_tokens']<0))$usage=null;
                if($usage!==null&&($usage['input_tokens']>$profile['max_input_tokens']||$usage['output_tokens']>$profile['max_output_tokens']))throw new InferenceException('USAGE_EXCEEDS_RESERVATION','El proveedor excedió los límites publicados.');
                if($response['finish_reason']!=='completed')throw new InferenceException($response['finish_reason']==='refusal'?'REFUSAL':'TRUNCATED_OUTPUT','El modelo rechazó la solicitud o no completó la salida.');
                try{$object=json_decode($response['text'],false,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new InferenceException('INVALID_MODEL_OUTPUT','La salida no es JSON válido.');}
                $schema->validate($object,$request['output_schema'],'$',true);$this->remaining($deadline);
                $this->ledger->settle($call,$usage,'SUCCEEDED',$providerId);
                return['status'=>'COMPLETED','output'=>json_decode($response['text'],true,64,JSON_THROW_ON_ERROR),'usage'=>$usage,'usage_estimated'=>$usage===null,'provider'=>$profile['provider'],'model'=>$profile['model'],'provider_request_id'=>$providerId,'call_id'=>$call,'streamed'=>$profile['stream']??false,'evidence_refs'=>[$call]];
            }catch(\Throwable $failure){
                $known=$failure instanceof InferenceException&&$failure->knownOutcome;$reason=$failure instanceof InferenceException?$failure->reason:'INVALID_MODEL_OUTPUT';
                $this->ledger->settle($call,$usage,$known?'FAILED':'UNKNOWN',$providerId,$reason);
                $last=$failure instanceof InferenceException?$failure:new InferenceException('INVALID_MODEL_OUTPUT','Respuesta del modelo inválida.');
                if(!$last->retryable||$attempt>=($profile['attempts']??1))throw$last;
                $this->remaining($deadline);usleep(random_int(50000,150000));
            }
        }
        throw$last??new InferenceException('PROVIDER_UNAVAILABLE','No se pudo completar la inferencia.');
    }
    private function generateCodex(string $runId,string $effectId,string $token,array $request,array $profile,ExecutionContext $context,int $deadline):array
    {
        if(!($this->config['codex']['allow_observed']??false))throw new InferenceException('UNSUPPORTED_BUDGET_POLICY','Codex observado está deshabilitado en el host.');
        if(($profile['stream']??false)===true)throw new InferenceException('UNSUPPORTED_CAPABILITY','El runtime Codex no expone streaming de respuestas parciales.');
        $this->remaining($deadline);$call=$this->ledger->reserve($runId,$effectId,$token,$request['budget_id']??$runId,$request['profile'],$profile);$usage=null;$providerId=null;
        try{
            $this->requestAuthority($request,$context);$this->profile($request['profile'],$context);
            $response=(new CodexModelAdapter())->generate($profile,$request,$this->config['codex'],$deadline);$usage=$response['usage'];$providerId=$response['provider_request_id'];
            try{$output=json_decode($response['text'],false,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new InferenceException('INVALID_MODEL_OUTPUT','Codex no devolvió JSON válido.');}
            (new JsonSchema())->validate($output,$request['output_schema'],'$',true);$this->remaining($deadline);
            if($usage!==null&&($usage['input_tokens']>$profile['max_input_tokens']||$usage['output_tokens']>$profile['max_output_tokens']))throw new InferenceException('OBSERVED_LIMIT_EXCEEDED','Codex excedió la asignación observada; no se ejecutarán nuevas acciones.');
            $this->ledger->settle($call,$usage,'SUCCEEDED',$providerId);
            return['status'=>'COMPLETED','output'=>json_decode($response['text'],true,64,JSON_THROW_ON_ERROR),'usage'=>$usage,'usage_estimated'=>$usage===null,'provider'=>'codex_cli','model'=>$profile['model'],'provider_request_id'=>$providerId,'call_id'=>$call,'streamed'=>false,'budget_enforcement'=>'OBSERVED','cost_status'=>'UNKNOWN_PLAN','evidence_refs'=>[$call]];
        }catch(\Throwable $failure){
            $reason=$failure instanceof InferenceException?$failure->reason:'INVALID_MODEL_OUTPUT';$known=$failure instanceof InferenceException&&$failure->knownOutcome;
            $this->ledger->settle($call,$usage,$known?'FAILED':'UNKNOWN',$providerId,$reason);
            throw $failure instanceof InferenceException?$failure:new InferenceException('INVALID_MODEL_OUTPUT','Respuesta de Codex inválida.');
        }
    }
    public function capabilities(string $provider):array{return$this->adapter($provider)->capabilities();}
    private function adapter(string $provider):ModelAdapter{return match($provider){'openai'=>new OpenAIAdapter(),'anthropic'=>new AnthropicAdapter(),'codex_cli'=>new CodexModelAdapter(),default=>throw new InferenceException('INVALID_INPUT','Proveedor no registrado.')};}
    private function endpoint(string $provider):string
    {
        $base=rtrim($this->config['endpoints'][$provider]??'','/');$parts=parse_url($base);
        if(!$parts||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])||!in_array($parts['scheme']??'', ['http','https'],true))throw new InferenceException('INVALID_INPUT','Endpoint de inferencia no aprobado en el host.');
        if($parts['scheme']!=='https'&&!in_array($parts['host']??'', ['127.0.0.1','localhost','::1'],true))throw new InferenceException('INVALID_INPUT','La inferencia remota requiere HTTPS.');return$base;
    }
    private function remaining(int $deadline):int{if(time()>=$deadline)throw new InferenceException('DEADLINE_EXCEEDED','El plazo de inferencia venció.');return$deadline-time();}
}
