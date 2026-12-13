<?php
declare(strict_types=1);
namespace RunDef\Runtime\Durable;

use RunDef\Core\Database\Database;
use RunDef\Core\Security\AuthorizationException;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\RuntimeFactory;
use RunDef\Support\Uuid;
use RuntimeException;

/** Durable state owner. No database lock is held while calling an external service. */
final class ProcessRunner
{
    private const TERMINAL=['COMPLETED','FAILED','CANCELLED','REJECTED'];
    public function __construct(private Database $db,private RuntimeFactory $factory,private string $applicationId,private string $environment){}

    public function start(string $reference,array $inputs,ExecutionContext $context):string
    {
        $graph=$this->factory->build($this->applicationId);$release=$graph['runtime_release']['release_id'];
        if(!$release)throw new RuntimeException('La ejecución durable requiere un release activo.');
        $definition=$graph['runtime_definitions']->require($reference,'PROCESS');$reference=$definition['namespace'].'.'.$definition['code'];
        $graph['runtime_authorization']->assert('runtime.process.execute',$context,$reference);
        (new ProcessPolicy())->validate($reference,$graph['runtime_definitions']);
        $graph['experiments']->preflightProcess($reference,$context);
        foreach($inputs as$name=>$value)$context=$context->withVariable((string)$name,$value);
        $id=Uuid::v4();$state=['frames'=>[['kind'=>'process','reference'=>$reference,'steps'=>$definition['payload']['steps']??[],'index'=>0]],'used'=>0,'expression_used'=>0];
        $this->db->transaction(function()use($id,$definition,$reference,$context,$state,$release):void{
            $this->db->execute("INSERT INTO process_instances(id,definition_id,definition_version,status,variables_json,started_at,updated_at) VALUES(:id,:definition,:version,'QUEUED',:variables,NOW(),NOW())",[
                'id'=>$id,'definition'=>$definition['id'],'version'=>$definition['current_version'],'variables'=>$this->json($context->get('variables'))]);
            $this->db->execute('INSERT INTO process_checkpoints(instance_id,application_id,environment,release_id,process_reference,context_json,state_json,available_epoch,deadline_epoch) VALUES(:id,:app,:environment,:release,:reference,:context,:state,:available,:deadline)',[
                'id'=>$id,'app'=>$this->applicationId,'environment'=>$this->environment,'release'=>$release,'reference'=>$reference,'context'=>$this->json($context->toQueue()),'state'=>$this->json($state),'available'=>time(),'deadline'=>time()+3600]);
            if(isset($definition['payload']['ai_budget']))(new \RunDef\AI\Runtime\BudgetLedger($this->db))->create($id,$id,$definition['payload']['ai_budget']);
            $this->history($id,0,'START','QUEUED',['process'=>$reference,'release_id'=>$release]);
        });return$id;
    }

    public function tick():?array
    {
        $nested=$this->db->pdo()->inTransaction();
        $next=$this->db->transaction(function()use($nested):?array{
            $this->lockApplication();
            $row=$this->db->fetchOne("SELECT c.*,p.status FROM process_checkpoints c JOIN process_instances p ON p.id=c.instance_id WHERE c.application_id=:app AND c.environment=:environment AND p.status IN ('QUEUED','WAITING','WAIT_EVENT','APPROVAL','RUNNING','CANCEL_REQUESTED') AND (c.available_epoch<=:now OR c.deadline_epoch<=:deadline) ORDER BY c.available_epoch,c.instance_id LIMIT 1 FOR UPDATE SKIP LOCKED",[
                'app'=>$this->applicationId,'environment'=>$this->environment,'now'=>time(),'deadline'=>time()]);
            if(!$row)return null;
            [$state,$context]=$this->restore($row);$machine=new ProcessMachine();$graph=null;
            if(in_array($row['status'],['RUNNING','CANCEL_REQUESTED'],true)&&isset($state['pending_effect'])){
                $effect=$this->effect($state['pending_effect']);
                $request=json_decode($effect['request_json'],true,512,JSON_THROW_ON_ERROR);
                if(($request['kind']??'')==='llm')$this->db->execute("UPDATE ai_inference_calls SET status='UNKNOWN',error_code='WORKER_INTERRUPTED',finished_at=NOW() WHERE effect_id=:id AND status='RESERVED'",['id'=>$effect['id']]);
                $this->db->execute("UPDATE process_run_effects SET status='UNKNOWN',updated_at=NOW() WHERE id=:id AND status='STARTED'",['id'=>$effect['id']]);
                return$this->save($row,$state,$context,'OUTCOME_UNKNOWN',time(),null,['message'=>'El lease del efecto venció; reconciliar antes de continuar.'],'EFFECT_UNKNOWN',['effect_id'=>$effect['id']]);
            }
            $prior=$state;$priorContext=$context;$response=['status'=>'QUEUED','available'=>time(),'result'=>null,'kind'=>'STEP','detail'=>[]];$error=null;
            $this->db->pdo()->exec('SAVEPOINT durable_action');
            try{
                $this->assertLimits($row,$state);
                $graph=$this->graph($row);$machine->assertAuthority($state,$context,$graph,$row['process_reference']);
                if(!empty($state['cancel_requested']))$response['status']='CANCELLED';
                elseif(isset($state['retry_effect'])){
                    $effect=$this->effect($state['retry_effect']);
                    if($nested)throw new ExecutionLimitException('Los efectos externos requieren un commit propio del worker.');
                    $request=json_decode($effect['request_json'],true,512,JSON_THROW_ON_ERROR);
                    $definition=$graph['runtime_definitions']->require($request['connector'],'CONNECTOR');
                    $graph['runtime_authorization']->assert('runtime.connector.invoke',$context,$definition['namespace'].'.'.$definition['code']);
                    $token=bin2hex(random_bytes(32));$lease=time()+45;
                    $this->db->execute("UPDATE process_run_effects SET status='STARTED',attempt=attempt+1,lease_token=:token,lease_until=:lease,updated_at=NOW() WHERE id=:id AND status='NO_EFFECT'",['id'=>$effect['id'],'token'=>$token,'lease'=>$lease]);
                    unset($state['retry_effect']);$state['pending_effect']=$effect['id'];
                    $saved=$this->save($row,$state,$context,'RUNNING',$lease,null,null,'EFFECT_RETRY',['effect_id'=>$effect['id'],'attempt'=>(int)$effect['attempt']+1]);
                    $saved['_dispatch']=['id'=>$effect['id'],'token'=>$token];return$saved;
                }elseif(isset($state['waiting'])){
                    $waiting=$state['waiting'];
                if(time()>=$waiting['deadline'])throw new ExecutionLimitException('La espera o aprobación venció.');
                    if($waiting['kind']!=='WAIT_EVENT')throw new RuntimeException('La aprobación requiere intervención autorizada.');
                    $signal=$this->db->fetchOne('SELECT * FROM process_run_signals WHERE instance_id=:id AND event_name=:name AND consumed_at IS NULL ORDER BY id LIMIT 1 FOR UPDATE',['id'=>$row['instance_id'],'name'=>$waiting['request']['event']]);
                    if(!$signal){$response['status']='WAIT_EVENT';$response['available']=$waiting['deadline'];}
                    else{
                        if(!empty($waiting['result_variable']))$context=$context->withVariable($waiting['result_variable'],json_decode($signal['payload_json'],true,512,JSON_THROW_ON_ERROR));
                        $this->db->execute('UPDATE process_run_signals SET consumed_at=NOW() WHERE id=:id',['id'=>$signal['id']]);unset($state['waiting']);
                        $response['kind']='SIGNAL_CONSUMED';$response['detail']=['event_key'=>$signal['event_key']];
                    }
                }else{
                    $context=$context->withLimits(max(1,100000-($state['expression_used']??0)));
                    $response=$machine->transition($state,$context,$graph,$row);
                    if(isset($response['effect'])){
                        if($nested)throw new ExecutionLimitException('Los efectos externos requieren un commit propio del worker.');
                        $id=Uuid::v4();$token=bin2hex(random_bytes(32));$request=$response['effect'];$leaseSeconds=45;if(($request['kind']??'')==='llm'){$profile=$graph['inference']->profile($request['profile'],$context);$leaseSeconds=$profile['provider']==='codex_cli'?max(90,$profile['timeout_seconds']+15):90;}$lease=time()+$leaseSeconds;
                        $digest=hash('sha256',$this->json([$row['release_id'],$request]));
                        $this->db->execute("INSERT INTO process_run_effects(id,instance_id,ordinal,status,intent_digest,request_json,lease_token,lease_until,created_at,updated_at) VALUES(:id,:run,:ordinal,'STARTED',:digest,:request,:token,:lease,NOW(),NOW())",[
                            'id'=>$id,'run'=>$row['instance_id'],'ordinal'=>$state['used'],'digest'=>$digest,'request'=>$this->json($request),'token'=>$token,'lease'=>$lease]);
                        $state['pending_effect']=$id;unset($state['retry']);$this->chargeExpressions($state,$machine,$graph);
                        $saved=$this->save($row,$state,$context,'RUNNING',$lease,null,null,'EFFECT_STARTED',['effect_id'=>$id,'intent_digest'=>$digest]);
                        $saved['_dispatch']=['id'=>$id,'token'=>$token];return$saved;
                    }
                    unset($state['retry']);
                    if($response['status']==='WAIT_EVENT'){
                        $signal=$this->db->fetchOne('SELECT id FROM process_run_signals WHERE instance_id=:id AND event_name=:name AND consumed_at IS NULL LIMIT 1',['id'=>$row['instance_id'],'name'=>$state['waiting']['request']['event']]);
                        if($signal)$response['available']=time();
                    }
                }
                $this->chargeExpressions($state,$machine,$graph);$this->assertLimits($row,$state,false);
                $this->json($state);$this->json($context->toQueue());$this->json($response['result']);
            }catch(\Throwable $failure){
                $this->db->pdo()->exec('ROLLBACK TO SAVEPOINT durable_action');
                $used=$state['used']??$prior['used'];$expressions=($prior['expression_used']??0)+$machine->consumedSteps()+($graph?$graph['expressions']->consumedSteps():0);
                $state=$prior;$state['used']=$used;$state['expression_used']=$expressions;$context=$priorContext;
                $error=$this->error($failure);$response=['status'=>'FAILED','available'=>time(),'result'=>null,'kind'=>'STEP_FAILED','detail'=>$error];
                if(!$failure instanceof AuthorizationException && !$failure instanceof ExecutionLimitException && !($failure instanceof \RunDef\AI\Runtime\InferenceException && in_array($failure->reason,['BUDGET_EXCEEDED','NOT_AUTHORIZED','DEADLINE_EXCEEDED','OBSERVED_LIMIT_EXCEEDED','USAGE_EXCEEDS_RESERVATION','UNSUPPORTED_BUDGET_POLICY','CONTEXT_LIMIT'],true)) && $used<10000 && $expressions<100000 && time()<(int)$row['deadline_epoch']){
                    $retry=$machine->retryFor($prior);$attempt=($prior['retry']['attempt']??0)+1;
                    if($attempt<($retry['attempts']??1)){
                        $state['retry']=['attempt'=>$attempt];$response['status']='QUEUED';$response['available']=time()+($retry['delay_seconds']??0);$response['kind']='RETRY_SCHEDULED';
                    }elseif($machine->catchFailure($state,$context,$error)){$response['status']='QUEUED';$response['kind']='CAUGHT';unset($state['retry']);}
                }
            }
            $this->db->pdo()->exec('RELEASE SAVEPOINT durable_action');
            return$this->save($row,$state,$context,$response['status'],$response['available'],$response['result'],$error,$response['kind'],$response['detail']);
        });
        if(isset($next['_dispatch']))return$this->dispatch($next['id'],$next['_dispatch']['id'],$next['_dispatch']['token']);
        return$next;
    }

    private function dispatch(string $runId,string $effectId,string $token):array
    {
        // Intent committed before network. This guard also prevents a stale caller from sending twice.
        $row=$this->row($runId);$effect=$this->effect($effectId);[$state,$context]=$this->restore($row);
        $result=null;$failure=null;
        try{
            if($effect['status']!=='STARTED'||!hash_equals($effect['lease_token'],$token)||time()>=(int)$effect['lease_until'])throw new RuntimeException('Lease del efecto no vigente.');
            if(!empty($state['cancel_requested']))throw new AuthorizationException('Cancelado antes del envío.');
            $graph=$this->graph($row);$machine=new ProcessMachine();$machine->assertAuthority($state,$context,$graph,$row['process_reference']);
            $this->assertLimits($row,$state,false);
            $request=json_decode($effect['request_json'],true,512,JSON_THROW_ON_ERROR);
            if(($request['kind']??'')==='llm')$result=$graph['inference']->generate($runId,$effectId,$token,$request,$context,min((int)$row['deadline_epoch'],(int)$effect['lease_until']-2));
            elseif(($request['kind']??'')==='experiment')$result=$graph['experiments']->send($request,$context,$runId,$effectId,$token,min((int)$row['deadline_epoch'],(int)$effect['lease_until']-2));
            elseif(($request['kind']??'')==='mcp')$result=$graph['mcp_tools']->send($request,$context,$runId,$effectId,$token,min((int)$row['deadline_epoch'],(int)$effect['lease_until']-2),function()use($runId,$effectId,$token):void{
                $current=$this->row($runId);$effect=$this->effect($effectId);[$state,$context]=$this->restore($current);
                if($effect['status']!=='STARTED'||!hash_equals($effect['lease_token'],$token)||time()>=(int)$effect['lease_until']||($state['pending_effect']??null)!==$effectId||!empty($state['cancel_requested']))throw new AuthorizationException('Intento MCP cancelado o no vigente.');
                (new ProcessMachine())->assertAuthority($state,$context,$this->graph($current),$current['process_reference']);$this->assertLimits($current,$state,false);
            });
            else $result=$graph['connectors']->invoke($request['connector'],$request['operation'],$request['inputs'],
                $context->withDurableEffect($effectId,min((int)$row['deadline_epoch'],(int)$effect['lease_until']-2)),['mode'=>'SYNC']);
            $this->json($result);
        }catch(\Throwable $error){$failure=$error;}
        return$this->db->transaction(function()use($runId,$effectId,$token,$result,$failure):array{
            $row=$this->row($runId,true);$effect=$this->effect($effectId);[$state,$context]=$this->restore($row);
            if($effect['status']!=='STARTED'||!hash_equals($effect['lease_token'],$token))return$this->summary($row);
            $request=json_decode($effect['request_json'],true,512,JSON_THROW_ON_ERROR);
            if(($request['kind']??'')==='experiment' && ($failure instanceof \RunDef\Runtime\Experiments\ExperimentFailure || $failure instanceof AuthorizationException) && time()<(int)$effect['lease_until']){
                $this->db->execute("UPDATE process_run_effects SET status='FAILED',error_json=:error,updated_at=NOW() WHERE id=:id",['id'=>$effectId,'error'=>$this->json($this->error($failure))]);unset($state['pending_effect']);
                return$this->save($row,$state,$context,!empty($state['cancel_requested'])?'CANCELLED':'FAILED',time(),null,$this->error($failure),'EXPERIMENT_FAILED',['effect_id'=>$effectId]);
            }
            if(($request['kind']??'')==='mcp' && $failure instanceof \RunDef\MCP\NoEffectException && time()<(int)$effect['lease_until']){
                $this->db->execute("UPDATE process_run_effects SET status='FAILED',error_json=:error,updated_at=NOW() WHERE id=:id",['id'=>$effectId,'error'=>$this->json($this->error($failure))]);unset($state['pending_effect']);$status=!empty($state['cancel_requested'])?'CANCELLED':'FAILED';
                if($status==='FAILED'&&(new ProcessMachine())->catchFailure($state,$context,$this->error($failure)))$status='QUEUED';return$this->save($row,$state,$context,$status,time(),null,$this->error($failure),'MCP_PREFLIGHT_FAILED',['effect_id'=>$effectId]);
            }
            if(($request['kind']??'')==='llm' && $failure instanceof \RunDef\AI\Runtime\InferenceException && $failure->knownOutcome && time()<(int)$effect['lease_until']){
                $this->db->execute("UPDATE process_run_effects SET status='FAILED',error_json=:error,updated_at=NOW() WHERE id=:id",['id'=>$effectId,'error'=>$this->json($this->error($failure))]);
                unset($state['pending_effect']);$status=!empty($state['cancel_requested'])?'CANCELLED':'FAILED';
                if($status==='FAILED'&&!in_array($failure->reason,['BUDGET_EXCEEDED','NOT_AUTHORIZED','DEADLINE_EXCEEDED','OBSERVED_LIMIT_EXCEEDED','USAGE_EXCEEDS_RESERVATION','UNSUPPORTED_BUDGET_POLICY','CONTEXT_LIMIT'],true)&&time()<(int)$row['deadline_epoch']&&(new ProcessMachine())->catchFailure($state,$context,$this->error($failure)))$status='QUEUED';
                return$this->save($row,$state,$context,$status,time(),null,$this->error($failure),'INFERENCE_FAILED',['effect_id'=>$effectId,'reason'=>$failure->reason]);
            }
            $unknown=$failure!==null || time()>=(int)$effect['lease_until'];
            if($unknown){
                $error=$failure?$this->error($failure):['message'=>'Resultado recibido después del lease.'];
                $this->db->execute("UPDATE process_run_effects SET status='UNKNOWN',result_json=:result,error_json=:error,updated_at=NOW() WHERE id=:id",['id'=>$effectId,'result'=>$this->json($result),'error'=>$this->json($error)]);
                return$this->save($row,$state,$context,'OUTCOME_UNKNOWN',time(),null,$error,'EFFECT_UNKNOWN',['effect_id'=>$effectId]);
            }
            return$this->completeEffect($row,$state,$context,$effect,$result,'EFFECT_COMPLETED');
        });
    }

    private function completeEffect(array $row,array $state,ExecutionContext $context,array $effect,$result,string $kind,array $detail=[]):array
    {
        $priorState=$state;$priorContext=$context;
        $request=json_decode($effect['request_json'],true,512,JSON_THROW_ON_ERROR);
        if(($request['kind']??'')==='experiment')$this->graph($row)['experiments']->verifyReceipt($request,$result,$row['instance_id'],$effect['id']);
        if(($request['kind']??'')==='mcp'){
            $result=\RunDef\MCP\ToolService::result($result,$request);
            $this->graph($row)['artifacts']->verifyResult($result,$request,$row['instance_id'],$effect['id']);
            if(isset($request['agent_mcp_frame'])){
                $index=$request['agent_mcp_frame'];if(($state['frames'][$index]['kind']??'')!=='agent')throw new RuntimeException('Continuación MCP de agente inválida.');
                $state['frames'][$index]['messages'][]=['role'=>'assistant','content'=>$this->json($state['frames'][$index]['decision'])];
                $state['frames'][$index]['messages'][]=['role'=>'user','content'=>$this->json(['tool_result'=>['tool'=>$request['tool_reference'],'output'=>$result,'trust'=>'untrusted_data']])];
                $state['frames'][$index]['phase']='infer';unset($state['frames'][$index]['decision']);$state['frames'][$index]['evidence_refs'][]=$effect['id'];
            }
        }
        if(($request['kind']??'')==='llm'){
            if(!is_array($result)||($result['status']??'')!=='COMPLETED'||!array_key_exists('output',$result))throw new \RunDef\AI\Runtime\InferenceException('INVALID_MODEL_OUTPUT','Resultado de inferencia inválido.');
            (new \RunDef\AI\Runtime\JsonSchema())->validate($result['output'],$request['output_schema']);
            $result['evidence_refs']=array_column($this->db->fetchAll('SELECT id FROM ai_inference_calls WHERE effect_id=:id ORDER BY created_at,id',['id'=>$effect['id']]),'id');
            if(isset($request['build_frame'])){
                $index=$request['build_frame'];if(($state['frames'][$index]['kind']??'')!=='build')throw new RuntimeException('Continuación de construcción inválida.');
                $state['frames'][$index]['model_output']=$result['output'];$state['frames'][$index]['phase']=$request['build_resume'];
                $state['frames'][$index]['evidence_refs']=array_merge($state['frames'][$index]['evidence_refs'],$result['evidence_refs']);
            }
            if(isset($request['agent_frame'])){
                $index=$request['agent_frame'];
                if(($state['frames'][$index]['kind']??'')!=='agent')throw new RuntimeException('Continuación de agente inválida.');
                $state['frames'][$index]['phase']='decision';$state['frames'][$index]['decision']=$result['output'];
                $state['frames'][$index]['evidence_refs']=array_merge($state['frames'][$index]['evidence_refs'],$result['evidence_refs']??[]);
            }
        }
        if(!empty($request['result_variable']))$context=$context->withVariable($request['result_variable'],$result);
        // If the context is too large, retain the result as UNKNOWN for explicit reconciliation.
        try{$this->json($context->toQueue());$this->json($state);}catch(\Throwable $failure){
            $this->db->execute("UPDATE process_run_effects SET status='UNKNOWN',result_json=:result,updated_at=NOW() WHERE id=:id",['id'=>$effect['id'],'result'=>$this->json($result)]);
            return$this->save($row,$priorState,$priorContext,'OUTCOME_UNKNOWN',time(),null,$this->error($failure),'EFFECT_UNKNOWN',['effect_id'=>$effect['id']]);
        }
        $this->db->execute("UPDATE process_run_effects SET status='COMPLETED',result_json=:result,updated_at=NOW() WHERE id=:id",['id'=>$effect['id'],'result'=>$this->json($result)]);
        unset($state['pending_effect']);
        $status=!empty($state['cancel_requested'])?'CANCELLED':(time()>=(int)$row['deadline_epoch']?'FAILED':'QUEUED');
        return$this->save($row,$state,$context,$status,time(),null,null,$kind,array_merge(['effect_id'=>$effect['id']],$detail));
    }

    public function inspect(string $id,ExecutionContext $context):array
    {
        $row=$this->row($id);$this->authorize($row,$context,'runtime.runs.read');[$state]=$this->restore($row);
        $effects=$this->db->fetchAll('SELECT id,ordinal,status,attempt,intent_digest,request_json,result_json,error_json,lease_until FROM process_run_effects WHERE instance_id=:id ORDER BY ordinal',['id'=>$id]);
        foreach($effects as&$effect){foreach(['request','result','error']as$key){$effect[$key]=json_decode($effect[$key.'_json']??'null',true);unset($effect[$key.'_json']);}}unset($effect);
        $history=$this->db->fetchAll('SELECT revision,kind,status,detail_json,created_at FROM process_run_history WHERE instance_id=:id ORDER BY revision DESC LIMIT 200',['id'=>$id]);
        foreach($history as&$entry){$entry['detail']=json_decode($entry['detail_json'],true);unset($entry['detail_json']);}unset($entry);
        return array_merge($this->summary($row),['process'=>$row['process_reference'],'release_id'=>$row['release_id'],'result'=>json_decode($row['result_json']??'null',true),'error'=>json_decode($row['error_json']??'null',true),'available_epoch'=>(int)$row['available_epoch'],'deadline_epoch'=>(int)$row['deadline_epoch'],'waiting'=>$state['waiting']??null,'effects'=>$effects,'history'=>$history,'cancel_requested'=>!empty($state['cancel_requested']),'inference'=>$this->db->fetchOne("SELECT migration FROM schema_migrations WHERE migration='009_inference_budget.sql'")?(new \RunDef\AI\Runtime\BudgetLedger($this->db))->report($id):null]);
    }
    public function listing(ExecutionContext $context):array
    {
        // List requires a global grant. Detail/actions additionally support resource-scoped grants.
        $graph=$this->factory->build($this->applicationId);$graph['runtime_authorization']->assert('runtime.runs.read',$context,'*');
        return$this->db->fetchAll('SELECT c.instance_id AS id,c.process_reference AS process,c.release_id,c.revision,c.available_epoch,c.deadline_epoch,p.status,p.started_at,p.updated_at FROM process_checkpoints c JOIN process_instances p ON p.id=c.instance_id WHERE c.application_id=:app AND c.environment=:environment ORDER BY p.started_at DESC,c.instance_id LIMIT 100',['app'=>$this->applicationId,'environment'=>$this->environment]);
    }
    public function historyPage(string $id,int $before,ExecutionContext $context):array
    {
        $row=$this->row($id);$this->authorize($row,$context,'runtime.runs.read');
        $rows=$this->db->fetchAll('SELECT revision,kind,status,detail_json,created_at FROM process_run_history WHERE instance_id=:id AND revision<:before ORDER BY revision DESC LIMIT 200',['id'=>$id,'before'=>max(0,$before)]);
        foreach($rows as&$entry){$entry['detail']=json_decode($entry['detail_json'],true);unset($entry['detail_json']);}return$rows;
    }

    public function command(string $id,string $command,array $input,ExecutionContext $actor):array
    {
        return$this->db->transaction(function()use($id,$command,$input,$actor):array{
            $this->lockApplication();
            $row=$this->row($id,true);[$state,$context]=$this->restore($row);
            $permissions=['signal'=>'runtime.runs.signal','cancel'=>'runtime.runs.cancel','approval'=>'runtime.runs.approve','resolve'=>'runtime.runs.resolve'];
            if(!isset($permissions[$command]))throw new RuntimeException('Comando desconocido.');
            $this->authorize($row,$actor,$permissions[$command]);
            $actorId=$actor->get('user')['id']??($actor->isSystem()?'system':null);
            if($command==='signal')return$this->signal($row,$state,$context,$input,$actorId);
            if(!is_int($input['expected_revision']??null)||$input['expected_revision']!==(int)$row['revision'])throw new RuntimeException('La ejecución cambió; actualizá la revisión.');
            if($command==='cancel'){
                if(in_array($row['status'],self::TERMINAL,true))return$this->summary($row);
                if(!empty($state['cancel_requested']))return$this->summary($row);
                $state['cancel_requested']=true;
                $status=isset($state['pending_effect'])?($row['status']==='OUTCOME_UNKNOWN'?'OUTCOME_UNKNOWN':'CANCEL_REQUESTED'):'CANCELLED';
                return$this->save($row,$state,$context,$status,(int)$row['available_epoch'],null,null,'CANCEL_REQUESTED',['actor'=>$actorId]);
            }
            if($command==='approval'){
                $waiting=$state['waiting']??[];
                if(!is_string($input['digest']??null))throw new RuntimeException('Digest inválido.');
                if($row['status']!=='APPROVAL'||($waiting['kind']??'')!=='APPROVAL'||!hash_equals($waiting['digest'],(string)($input['digest']??'')))throw new RuntimeException('La aprobación no corresponde al contenido pendiente.');
                if(isset($waiting['required_permission']))$this->graph($row)['runtime_authorization']->assert($waiting['required_permission'],$actor,$waiting['permission_resource']??$row['process_reference']);
                if(time()>=$waiting['deadline']||time()>=(int)$row['deadline_epoch'])throw new RuntimeException('La aprobación venció.');
                (new ProcessMachine())->assertAuthority($state,$context,$this->graph($row),$row['process_reference']);
                if(!$actor->isSystem()&&!$waiting['allow_self_approval']&&$actorId===($context->get('user')['id']??null))throw new AuthorizationException('La aprobación requiere otra persona.');
                if(!is_bool($input['approved']??null))throw new RuntimeException('Indicá approved como booleano.');
                if(!empty($waiting['result_variable']))$context=$context->withVariable($waiting['result_variable'],['approved'=>$input['approved'],'actor'=>$actorId,'digest'=>$waiting['digest']]);
                unset($state['waiting']);
                return$this->save($row,$state,$context,$input['approved']?'QUEUED':'REJECTED',time(),null,null,'APPROVAL_DECIDED',['actor'=>$actorId,'approved'=>$input['approved'],'digest'=>$waiting['digest']]);
            }
            if(isset($state['pending_effect'])){$pending=json_decode($this->effect($state['pending_effect'])['request_json'],true);if(($pending['kind']??'')==='mcp')$this->graph($row)['runtime_authorization']->assert('mcp.tools.reconcile',$actor,$pending['tool_reference']);}
            return$this->resolve($row,$state,$context,$input,$actorId);
        });
    }

    private function signal(array $row,array $state,ExecutionContext $context,array $input,?string $actorId):array
    {
        $key=$input['event_key']??'';$name=$input['event']??'';
        if(!is_string($key)||!preg_match('/^[a-zA-Z0-9_.:-]{1,120}$/',$key)||!is_string($name)||!preg_match('/^[a-zA-Z0-9_.:-]{1,120}$/',$name))throw new RuntimeException('Identificador o nombre de señal inválido.');
        $payload=$this->json($input['payload']??null);$digest=hash('sha256',$this->json([$name,$input['payload']??null]));
        $existing=$this->db->fetchOne('SELECT content_digest FROM process_run_signals WHERE instance_id=:id AND event_key=:key',['id'=>$row['instance_id'],'key'=>$key]);
        if($existing){if(!hash_equals($existing['content_digest'],$digest))throw new RuntimeException('El identificador de señal ya tiene otro contenido.');return$this->summary($row);}
        if(in_array($row['status'],array_merge(self::TERMINAL,['OUTCOME_UNKNOWN']),true)||time()>=(int)$row['deadline_epoch'])throw new RuntimeException('La ejecución no acepta nuevas señales.');
        (new ProcessMachine())->assertAuthority($state,$context,$this->graph($row),$row['process_reference']);
        $count=$this->db->fetchOne('SELECT COUNT(*) AS n FROM process_run_signals WHERE instance_id=:id',['id'=>$row['instance_id']]);
        if((int)$count['n']>=1000)throw new RuntimeException('Límite de señales excedido.');
        $this->db->execute('INSERT INTO process_run_signals(instance_id,event_key,event_name,content_digest,payload_json,created_at) VALUES(:id,:key,:name,:digest,:payload,NOW())',['id'=>$row['instance_id'],'key'=>$key,'name'=>$name,'digest'=>$digest,'payload'=>$payload]);
        $wake=($state['waiting']['kind']??'')==='WAIT_EVENT'&&($state['waiting']['request']['event']??'')===$name;
        return$this->save($row,$state,$context,$row['status'],$wake?time():(int)$row['available_epoch'],json_decode($row['result_json']??'null',true),null,'SIGNAL_RECEIVED',['actor'=>$actorId,'event_key'=>$key,'event'=>$name]);
    }

    private function resolve(array $row,array $state,ExecutionContext $context,array $input,?string $actorId):array
    {
        if($row['status']!=='OUTCOME_UNKNOWN'||empty($state['pending_effect']))throw new RuntimeException('No hay un efecto incierto pendiente.');
        $effect=$this->effect($state['pending_effect']);
        if(!is_string($input['digest']??null))throw new RuntimeException('Digest inválido.');
        if(!hash_equals($effect['intent_digest'],$input['digest']))throw new RuntimeException('El digest no corresponde al intento revisado.');
        if(!is_string($input['evidence']??null))throw new RuntimeException('Evidencia inválida.');
        $evidence=trim($input['evidence']);if($evidence===''||mb_strlen($evidence)>4000)throw new RuntimeException('Incluí evidencia de reconciliación de hasta 4000 caracteres.');
        $detail=['actor'=>$actorId,'evidence'=>$evidence,'digest'=>$effect['intent_digest']];
        $decision=$input['decision']??'';
        if($decision==='COMPLETED'){
            $this->json($input['result']??null);
            $result=$input['result']??null;
            $request=json_decode($effect['request_json'],true,512,JSON_THROW_ON_ERROR);
            if(($request['kind']??'')==='llm'){
                if(!is_array($result)||!array_key_exists('output',$result))throw new RuntimeException('Incluí output estructurado para reconciliar inferencia.');
                $result=['status'=>'COMPLETED','output'=>$result['output'],'usage'=>null,'usage_estimated'=>true,'cost_status'=>'UNKNOWN_RECONCILED','reconciled'=>true];
            }
            return$this->completeEffect($row,$state,$context,$effect,$result,'EFFECT_RECONCILED',$detail);
        }
        if(!in_array($decision,['FAILED','RETRY_NO_EFFECT'],true))throw new RuntimeException('Decisión de reconciliación inválida.');
        $request=json_decode($effect['request_json'],true,512,JSON_THROW_ON_ERROR);
        if($decision==='RETRY_NO_EFFECT'){
            if(in_array($request['kind']??'',['llm','mcp','experiment'],true))throw new RuntimeException('La inferencia/MCP incierta no se reenvía por reconciliación.');
            if(!empty($state['cancel_requested'])||time()>=(int)$row['deadline_epoch']||(int)$effect['attempt']>=($request['max_attempts']??1))throw new RuntimeException('Reintento cancelado, vencido o sin presupuesto.');
            (new ProcessMachine())->assertAuthority($state,$context,$this->graph($row),$row['process_reference']);
            $this->db->execute("UPDATE process_run_effects SET status='NO_EFFECT',updated_at=NOW() WHERE id=:id",['id'=>$effect['id']]);
            unset($state['pending_effect']);$state['retry_effect']=$effect['id'];
            return$this->save($row,$state,$context,'QUEUED',time(),null,null,'EFFECT_RETRY_AUTHORIZED',$detail);
        }
        $this->db->execute("UPDATE process_run_effects SET status='FAILED',updated_at=NOW() WHERE id=:id",['id'=>$effect['id']]);
        unset($state['pending_effect']);$error=['message'=>'Efecto reconciliado como fallido.'];
        $status=!empty($state['cancel_requested'])?'CANCELLED':'FAILED';
        if($status==='FAILED'&&time()<(int)$row['deadline_epoch']&&(new ProcessMachine())->catchFailure($state,$context,$error))$status='QUEUED';
        return$this->save($row,$state,$context,$status,time(),null,$error,'EFFECT_RECONCILED_FAILED',$detail);
    }

    public function heartbeat(string $workerId,int $processed):void
    {
        if(!preg_match('/^[a-zA-Z0-9_.:-]{1,120}$/',$workerId))throw new RuntimeException('Worker ID inválido.');
        $this->db->execute('INSERT INTO process_worker_heartbeats(application_id,environment,worker_id,heartbeat_epoch,processed) VALUES(:app,:environment,:worker,:now,:processed) ON DUPLICATE KEY UPDATE heartbeat_epoch=VALUES(heartbeat_epoch),processed=processed+VALUES(processed)',[
            'app'=>$this->applicationId,'environment'=>$this->environment,'worker'=>$workerId,'now'=>time(),'processed'=>$processed]);
    }
    public function workers(ExecutionContext $context):array
    {
        $this->factory->build($this->applicationId)['runtime_authorization']->assert('runtime.runs.read',$context,'*');
        return$this->db->fetchAll('SELECT worker_id,heartbeat_epoch,processed FROM process_worker_heartbeats WHERE application_id=:app AND environment=:environment ORDER BY heartbeat_epoch DESC LIMIT 100',['app'=>$this->applicationId,'environment'=>$this->environment]);
    }
    private function chargeExpressions(array &$state,ProcessMachine $machine,array $graph):void
    {
        $state['expression_used']=($state['expression_used']??0)+$machine->consumedSteps()+$graph['expressions']->consumedSteps();
        if($state['expression_used']>100000)throw new ExecutionLimitException('Presupuesto global de expresiones excedido.');
    }
    private function assertLimits(array $row,array &$state,bool $increment=true):void
    {
        if(time()>=(int)$row['deadline_epoch'])throw new ExecutionLimitException('Plazo máximo de ejecución excedido.');
        if($increment)++$state['used'];
        if($state['used']>10000||($state['expression_used']??0)>100000)throw new ExecutionLimitException('Presupuesto global de ejecución excedido.');
        if(count($state['frames'])>32)throw new ExecutionLimitException('Profundidad máxima de proceso excedida.');
    }
    private function restore(array $row):array
    {
        $state=json_decode($row['state_json'],true,512,JSON_THROW_ON_ERROR);
        if(!empty($state['frames'])&&!isset($state['frames'][0]['kind'])){$state['frames'][0]['kind']='process';$state['frames'][0]['reference']=$row['process_reference'];}
        return[$state,ExecutionContext::fromTrustedQueue(json_decode($row['context_json'],true,512,JSON_THROW_ON_ERROR))];
    }
    private function lockApplication():void
    {
        if(!$this->db->fetchOne('SELECT id FROM applications WHERE id=:id FOR SHARE',['id'=>$this->applicationId]))throw new RuntimeException('Aplicación inexistente.');
    }
    private function graph(array $row):array{return$this->factory->build($this->applicationId,$row['release_id'],false);}
    private function authorize(array $row,ExecutionContext $actor,string $permission):void{$this->graph($row)['runtime_authorization']->assert($permission,$actor,$row['process_reference']);}
    private function row(string $id,bool $lock=false):array
    {
        $row=$this->db->fetchOne('SELECT c.*,p.status FROM process_checkpoints c JOIN process_instances p ON p.id=c.instance_id WHERE c.instance_id=:id AND c.application_id=:app AND c.environment=:environment'.($lock?' FOR UPDATE':''),['id'=>$id,'app'=>$this->applicationId,'environment'=>$this->environment]);
        if(!$row)throw new RuntimeException('Ejecución inexistente.');return$row;
    }
    private function effect(string $id):array
    {
        $row=$this->db->fetchOne('SELECT * FROM process_run_effects WHERE id=:id',['id'=>$id]);if(!$row)throw new RuntimeException('Intento inexistente.');return$row;
    }
    private function save(array $row,array $state,ExecutionContext $context,string $status,int $available,$result,$error,string $kind,array $detail):array
    {
        $this->db->execute('UPDATE process_checkpoints SET context_json=:context,state_json=:state,result_json=:result,error_json=:error,revision=revision+1,available_epoch=:available WHERE instance_id=:id',[
            'id'=>$row['instance_id'],'context'=>$this->json($context->toQueue()),'state'=>$this->json($state),'result'=>$this->json($result),'error'=>$this->json($error),'available'=>$available]);
        $this->db->execute('UPDATE process_instances SET status=:status,variables_json=:variables,current_step=:step,updated_at=NOW(),finished_at=:finished WHERE id=:id',[
            'id'=>$row['instance_id'],'status'=>$status,'variables'=>$this->json($context->get('variables')),'step'=>(string)$state['used'],'finished'=>in_array($status,self::TERMINAL,true)?date('Y-m-d H:i:s'):null]);
        $revision=(int)$row['revision']+1;$this->history($row['instance_id'],$revision,$kind,$status,$detail);
        return['id'=>$row['instance_id'],'status'=>$status,'revision'=>$revision];
    }
    private function history(string $id,int $revision,string $kind,string $status,array $detail):void
    {
        $this->db->execute('INSERT INTO process_run_history(instance_id,revision,kind,status,detail_json,created_at) VALUES(:id,:revision,:kind,:status,:detail,NOW())',[
            'id'=>$id,'revision'=>$revision,'kind'=>$kind,'status'=>$status,'detail'=>$this->json($detail)]);
    }
    private function summary(array $row):array{return['id'=>$row['instance_id'],'status'=>$row['status'],'revision'=>(int)$row['revision']];}
    private function error(\Throwable $failure):array{return['message'=>mb_substr($failure->getMessage(),0,2000),'type'=>get_class($failure)];}
    private function json($value):string
    {
        $json=json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);if(strlen($json)>1048576)throw new ExecutionLimitException('Documento de ejecución excede 1 MiB.');return$json;
    }
}
