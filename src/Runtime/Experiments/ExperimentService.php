<?php
declare(strict_types=1);
namespace RunDef\Runtime\Experiments;
use RunDef\Core\Database\Database;
use RunDef\Knowledge\DefinitionReader;
use RunDef\Runtime\RuntimeAuthorization;
use RunDef\Runtime\ExecutionContext;
use RunDef\AI\Runtime\JsonSchema;
use RunDef\AI\Build\BundlePolicy;
use RuntimeException;

final class ExperimentService
{
    public function __construct(private Database $db,private DefinitionReader $reader,private RuntimeAuthorization $authorization,private string $app,private string $environment,private bool $enabled){}
    public function preflightProcess(string $reference,ExecutionContext $context): void
    {
        $seen=[];$found=false;
        $walk=function(string $process)use(&$walk,&$seen,&$found,$context):void{
            $definition=$this->reader->require($process,'PROCESS');if(isset($seen[$definition['id']]))return;$seen[$definition['id']]=true;
            $steps=function(array $items)use(&$steps,&$walk,&$found,$context):void{foreach($items as$step){
                if(strtoupper($step['type']??'')==='EXPERIMENT_RUN'){
                    if(!$this->enabled)throw new ExperimentFailure('DISABLED');
                    $experiment=$this->reader->require($step['experiment'],'EXPERIMENT');ExperimentMetadata::validate($experiment['payload']);
                    $this->authorization->assert('runtime.experiment.execute',$context,$experiment['qualified_code']);$found=true;
                }
                if(strtoupper($step['type']??'')==='EXECUTE_PROCESS')$walk($step['process']);
                foreach(['steps','then_steps','else_steps','catch_steps']as$key)if(isset($step[$key]))$steps($step[$key]);
            }};$steps($definition['payload']['steps']??[]);
        };$walk($reference);
        if($found)(new PythonSandbox())->execute('def run(data): return {"ready": True}',[],['cpu_seconds'=>1,'wall_seconds'=>2,'memory_mb'=>128,'output_bytes'=>4096],time()+3);
    }
    public function prepare(string $reference,string $code,array $input,ExecutionContext $context): array
    {
        if(!$this->enabled)throw new ExperimentFailure('DISABLED');
        $definition=$this->reader->require($reference,'EXPERIMENT');$reference=$definition['qualified_code'];
        $this->authorization->assert('runtime.experiment.execute',$context,$reference);$payload=$definition['payload'];ExperimentMetadata::validate($payload);
        if(trim($code)===''||strlen($code)>16384||!mb_check_encoding($code,'UTF-8')||str_contains($code,"\0")||strlen(BundlePolicy::json($input))>16384)throw new ExperimentFailure('REQUEST_LIMIT');
        (new JsonSchema())->validate($input,$payload['input_schema']);
        return ['kind'=>'experiment','experiment_reference'=>$reference,'definition_digest'=>BundlePolicy::digest($payload),'code'=>$code,'code_sha256'=>hash('sha256',$code),'input'=>$input,'input_sha256'=>BundlePolicy::digest($input),'limits'=>$payload['limits'],'output_schema'=>$payload['output_schema']];
    }
    public function verify(array $request,ExecutionContext $context): void
    {
        $prepared=$this->prepare($request['experiment_reference'],$request['code'],$request['input'],$context);
        foreach($prepared as$key=>$value)if(!array_key_exists($key,$request)||BundlePolicy::digest($value)!==BundlePolicy::digest($request[$key]))throw new ExperimentFailure('REQUEST_CHANGED');
    }
    public function send(array $request,ExecutionContext $context,string $run,string $effect,string $token,int $deadline): array
    {
        $this->verify($request,$context);
        $row=$this->db->fetchOne('SELECT e.status,e.lease_token,e.lease_until,c.application_id,c.environment,c.state_json,p.status AS run_status FROM process_run_effects e JOIN process_checkpoints c ON c.instance_id=e.instance_id JOIN process_instances p ON p.id=e.instance_id WHERE e.id=:id AND e.instance_id=:run',['id'=>$effect,'run'=>$run]);
        $this->fence($row,$effect,$token);
        $result=(new PythonSandbox())->execute($request['code'],$request['input'],$request['limits'],$deadline);
        try{(new JsonSchema())->validate($result['output'],$request['output_schema']);}catch(\RuntimeException $failure){throw new ExperimentFailure('INVALID_OUTPUT');}
        $receipt=['status'=>'COMPLETED','run_id'=>$run,'effect_id'=>$effect,'experiment_reference'=>$request['experiment_reference'],'code_sha256'=>$request['code_sha256'],'input_sha256'=>$request['input_sha256'],'output_sha256'=>BundlePolicy::digest($result['output'])]+$result;
        $this->db->transaction(function()use($receipt,$effect,$run,$token):void{
            $row=$this->db->fetchOne('SELECT e.status,e.lease_token,e.lease_until,c.application_id,c.environment,c.state_json,p.status AS run_status FROM process_run_effects e JOIN process_checkpoints c ON c.instance_id=e.instance_id JOIN process_instances p ON p.id=e.instance_id WHERE e.id=:id AND e.instance_id=:run FOR UPDATE',['id'=>$effect,'run'=>$run]);$this->fence($row,$effect,$token);
            $this->db->execute('UPDATE process_run_effects SET result_json=:result,updated_at=NOW() WHERE id=:id',['result'=>BundlePolicy::json($receipt),'id'=>$effect]);
        });
        return $receipt;
    }
    private function fence(?array $row,string $effect,string $token): void
    {
        if(!$row||$row['application_id']!==$this->app||$row['environment']!==$this->environment||$row['status']!=='STARTED'||!hash_equals($row['lease_token'],$token)||time()>=(int)$row['lease_until']||!in_array($row['run_status'],['RUNNING','CANCEL_REQUESTED'],true)||(json_decode($row['state_json'],true)['pending_effect']??null)!==$effect)throw new ExperimentFailure('LEASE_NOT_CURRENT');
    }
    public function verifyReceipt(array $request,$result,string $run,string $effect): void
    {
        $row=$this->db->fetchOne('SELECT e.result_json FROM process_run_effects e JOIN process_checkpoints c ON c.instance_id=e.instance_id WHERE e.id=:effect AND e.instance_id=:run AND c.application_id=:app AND c.environment=:env',['effect'=>$effect,'run'=>$run,'app'=>$this->app,'env'=>$this->environment]);
        if(!$row||!$row['result_json']||!is_array($result)||BundlePolicy::digest(json_decode($row['result_json'],true,32,JSON_THROW_ON_ERROR))!==BundlePolicy::digest($result)||($result['run_id']??null)!==$run||($result['effect_id']??null)!==$effect||($result['code_sha256']??null)!==$request['code_sha256']||($result['input_sha256']??null)!==$request['input_sha256'])throw new RuntimeException('Recibo de experimento inexistente o alterado.');
        (new JsonSchema())->validate($result['output'],$request['output_schema']);
    }
}
