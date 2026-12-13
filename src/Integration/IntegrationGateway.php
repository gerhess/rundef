<?php
declare(strict_types=1);

namespace RunDef\Integration;

use RunDef\Core\Http\Request;
use RunDef\Core\Http\Response;
use RunDef\Knowledge\DefinitionReader;
use RunDef\Runtime\Audit\AuditLogger;
use RunDef\Runtime\Engine\EventEngine;
use RunDef\Runtime\Engine\ProcessEngine;
use RunDef\Runtime\ExecutionContext;
use RunDef\Support\Uuid;
use RuntimeException;

final class IntegrationGateway
{
    use \RunDef\Runtime\AuthorizesRuntime;
    private $tenant;private $applicationId;private $releaseId;private $definitions;private $auth;private $codecs;private $contracts;private $transformations;private $messages;private $processes;private $events;private $audit;private $environment;
    public function __construct(DefinitionReader$definitions,AuthenticationStrategyRegistry$auth,ContentCodecRegistry$codecs,ContractValidator$contracts,TransformationEngine$transformations,IntegrationRepository$messages,ProcessEngine$processes,EventEngine$events,AuditLogger$audit,string$environment,?string$releaseId=null,string$applicationId='',string$tenant='default'){$this->tenant=$tenant;$this->applicationId=$applicationId;$this->releaseId=$releaseId;$this->definitions=$definitions;$this->auth=$auth;$this->codecs=$codecs;$this->contracts=$contracts;$this->transformations=$transformations;$this->messages=$messages;$this->processes=$processes;$this->events=$events;$this->audit=$audit;$this->environment=$environment;}
    public function handle(Request$request):Response
    {
        $message=null;$endpoint=null;$format='JSON';try{$endpoint=$this->resolveEndpoint($request);$configuration=$endpoint['payload'];$qualified=$endpoint['namespace'].'.'.$endpoint['code'];if(isset($configuration['rate_limit'])){$policy=$configuration['rate_limit'];$this->messages->enforceRateLimit($qualified,(string)$request->server('REMOTE_ADDR','unknown'),(int)($policy['requests']??0),(int)($policy['window_seconds']??60));}$format=$this->codecs->formatFor($request->header('Content-Type'));if(!in_array($format,array_map('strtoupper',$configuration['formats']??[$configuration['format']??$format]),true))throw new RuntimeException("Formato {$format} no permitido.");$decoded=$this->codecs->decode($format,$request->rawBody());$principal=$this->authenticate($request,$configuration['authentication']??['strategy'=>'NONE']);$operation=$this->operation($configuration,$decoded,$request);$this->authorizeDispatch($endpoint,$operation,$principal);$contract=$this->contract($operation['request_contract']??$configuration['request_contract']??null);if($contract)$this->contracts->validate($decoded,$contract,$request->rawBody());$input=$this->transformations->execute($operation['input_transformation']??$configuration['input_transformation']??null,$format==='SOAP'?($decoded['payload']??[]):$decoded,['request'=>['query'=>$request->query(),'headers'=>$request->server(),'operation'=>$decoded['operation']??null],'principal'=>$principal]);$idempotency=(string)$request->header($configuration['idempotency_header']??'Idempotency-Key','');$qualified=$endpoint['namespace'].'.'.$endpoint['code'];$existing=$this->messages->findIdempotent('INBOUND',$qualified,$idempotency);if($existing&&$existing['status']==='COMPLETED')return$this->response($existing['response'],$operation,$configuration,$format,(int)($existing['response']['http_status']??200));$correlation=(string)$request->header('X-Correlation-ID',Uuid::v4());$message=$this->messages->createMessage('INBOUND',['endpoint_code'=>$qualified,'correlation_id'=>$correlation,'idempotency_key'=>$idempotency?:null,'request'=>['release_id'=>$this->releaseId,'input'=>$input,'principal'=>$principal,'operation'=>$operation,'format'=>$format,'raw'=>$request->rawBody()]],strtoupper((string)($operation['mode']??$configuration['mode']??'SYNC'))==='ASYNC'?'PENDING':'PROCESSING');
            if(strtoupper((string)($operation['mode']??$configuration['mode']??'SYNC'))==='ASYNC')return$this->response(['accepted'=>true,'message_id'=>$message['id'],'correlation_id'=>$correlation,'http_status'=>202],$operation,$configuration,$format,202);
            $result=$this->execute($endpoint,$operation,$input,$principal,$correlation);$output=$this->transformations->execute($operation['output_transformation']??$configuration['output_transformation']??null,$result,['principal'=>$principal,'correlation_id'=>$correlation]);$responseContract=$this->contract($operation['response_contract']??$configuration['response_contract']??null);if($responseContract)$this->contracts->validate($output,$responseContract);$stored=['data'=>$output,'correlation_id'=>$correlation,'http_status'=>(int)($operation['success_status']??200)];$this->messages->complete($message['id'],$stored,$result['_trace_id']??null);return$this->response($stored,$operation,$configuration,$format,$stored['http_status']);
        }catch(\Throwable$error){if($message)$this->messages->fail($message['id'],$error,1);return$this->errorResponse($error,$endpoint['payload']??[],$format);}
    }
    public function processQueued(array$message):array
    {
        $request=$message['request'];$endpoint=$this->definitions->require($message['endpoint_code'],'API_ENDPOINT');$result=$this->execute($endpoint,$request['operation'],$request['input'],$request['principal'],$message['correlation_id']);$configuration=$endpoint['payload'];$output=$this->transformations->execute($request['operation']['output_transformation']??$configuration['output_transformation']??null,$result,['correlation_id'=>$message['correlation_id']]);$stored=['data'=>$output,'correlation_id'=>$message['correlation_id'],'http_status'=>(int)($request['operation']['success_status']??200)];$this->messages->complete($message['id'],$stored,$result['_trace_id']??null);return$stored;
    }
    private function execute(array$endpoint,array$operation,array$input,array$principal,string$correlation):array
    {
        $dispatch=$operation['dispatch']??$endpoint['payload']['dispatch']??null;if(!$dispatch)throw new RuntimeException('El endpoint no tiene un destino configurado.');$context=$this->executionContext($endpoint,$principal,$correlation);$type=strtoupper((string)($dispatch['type']??'PROCESS'));$reference=(string)($dispatch['reference']??$dispatch['process']??$dispatch['event']??'');$definition=$this->definitions->require($reference,$type==='EVENT'?'EVENT':'PROCESS');$run=$this->audit->run('INTEGRATION_'.$type,$definition,$input,function()use($type,$reference,$input,$context){return$type==='EVENT'?['event'=>$reference,'results'=>$this->events->emit($reference,$input,$context)]:$this->processes->execute($reference,$input,$context);});$result=is_array($run['result'])?$run['result']:['result'=>$run['result']];$result['_trace_id']=$run['trace_id'];return$result;
    }
    private function executionContext(array $endpoint,array $principal,string $correlation):ExecutionContext
    {
        return ExecutionContext::endpoint(['tenant'=>$this->tenant,'application_id'=>$this->applicationId,'release_id'=>$this->releaseId,'environment'=>$this->environment,'integration'=>['principal'=>$principal,'required_scopes'=>$endpoint['payload']['required_scopes']??[],'correlation_id'=>$correlation,'endpoint'=>$endpoint['namespace'].'.'.$endpoint['code']],'trace_id'=>$correlation]);
    }
    private function authorizeDispatch(array $endpoint,array $operation,array $principal):void
    {
        $dispatch=$operation['dispatch']??$endpoint['payload']['dispatch']??[];
        $event=strtoupper((string)($dispatch['type']??'PROCESS'))==='EVENT';
        $reference=(string)($dispatch['reference']??$dispatch['process']??$dispatch['event']??'');
        $this->checkPermission($event?'runtime.event.emit':'runtime.process.execute',$this->executionContext($endpoint,$principal,\RunDef\Support\Uuid::v4()),$reference);
    }
    private function resolveEndpoint(Request$request):array
    {
        $relative='/'.ltrim(substr($request->path(),strlen('/api/external')),'/');$identifier=trim($relative,'/');if($identifier!==''&&strpos($identifier,'/')===false){$direct=$this->definitions->find(rawurldecode($identifier),'API_ENDPOINT');if($direct&&$this->matches($direct,$request))return$direct;}foreach($this->definitions->list('API_ENDPOINT')as$endpoint)if($this->matches($endpoint,$request,$relative))return$endpoint;throw new RuntimeException('Endpoint externo no encontrado.');
    }
    private function matches(array$endpoint,Request$request,?string$relative=null):bool{$configuration=$endpoint['payload'];if(($endpoint['status']??'DRAFT')!=='PUBLISHED'&&!($configuration['allow_draft']??false))return false;if(strtoupper((string)($configuration['method']??'POST'))!==$request->method())return false;if($relative!==null&&'/'.trim((string)($configuration['path']??''),'/')!==$relative)return false;return true;}
    private function operation(array$configuration,array$decoded,Request$request):array{if(strtoupper($this->codecs->formatFor($request->header('Content-Type')))!=='SOAP')return$configuration;$name=$decoded['operation']??'';foreach($configuration['operations']??[]as$operation)if(($operation['name']??$operation['code']??'')===$name)return$operation;throw new RuntimeException("Operación SOAP no publicada: {$name}");}
    private function authenticate(Request$request,$configuration):array{if(is_string($configuration))$configuration=$this->definitions->require($configuration,'AUTH_PROFILE')['payload'];if(isset($configuration['profiles']))foreach($configuration['profiles']as&$profile)if(is_string($profile))$profile=$this->definitions->require($profile,'AUTH_PROFILE')['payload'];return$this->auth->authenticateChain($request,$configuration);}
    private function contract($reference):?array{if(!$reference)return null;if(is_array($reference))return$reference;return$this->definitions->require((string)$reference,'CONTRACT')['payload'];}
    private function response(array$stored,array$operation,array$configuration,string$requestFormat,int$status):Response{$format=strtoupper((string)($operation['response_format']??$configuration['response_format']??$requestFormat));$encoded=$this->codecs->encode($format,$stored['data']??$stored,['root'=>$operation['response_root']??'response','namespace'=>$operation['namespace']??null,'operation'=>($operation['name']??'Operation').'Response','soap_version'=>$configuration['soap_version']??'1.1']);return new Response($encoded['body'],$status,['Content-Type'=>$encoded['content_type'],'X-Correlation-ID'=>(string)($stored['correlation_id']??'')]);}
    private function errorResponse(\Throwable$error,array$configuration,string$format):Response{$status=$error instanceof \RunDef\Core\Security\AuthorizationException?403:($error instanceof RuntimeException?400:500);$payload=['success'=>false,'error'=>['code'=>'integration_error','message'=>$error->getMessage()]];if(strtoupper($format)==='SOAP'){$payload=['Fault'=>['faultcode'=>'soap:Server','faultstring'=>$error->getMessage()]];}$encoded=$this->codecs->encode($format,$payload,['root'=>'error','operation'=>'Fault','soap_version'=>$configuration['soap_version']??'1.1']);return new Response($encoded['body'],$status,['Content-Type'=>$encoded['content_type']]);}
}
