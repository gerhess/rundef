<?php
declare(strict_types=1);
namespace RunDef\Runtime\Durable;

use RunDef\Core\Security\AuthorizationException;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\Engine\ExpressionEngine;
use RuntimeException;

/** Persistable control stack; performs exactly one bounded transition. */
final class ProcessMachine
{
    private ExpressionEngine $expressions;
    public function __construct(){ $this->expressions=new ExpressionEngine(); }
    public function consumedSteps():int { return $this->expressions->consumedSteps(); }
    private function evaluate($node,ExecutionContext $context){ return $this->expressions->evaluate($node,$context); }
    private function map(array $values,ExecutionContext $context):array
    {
        $out=[];foreach($values as$key=>$value)$out[$key]=$this->evaluate($value,$context);return$out;
    }
    public function transition(array &$state,ExecutionContext &$context,array $graph,array $run):array
    {
        $response=['status'=>'QUEUED','available'=>time(),'result'=>null,'kind'=>'STEP','detail'=>[]];
        $last=count($state['frames'])-1;
        if($last<0){$response['status']='COMPLETED';return$response;}
        $frame=&$state['frames'][$last];
        if(($frame['kind']??'')==='experiment')return$graph['experiment_machine']->transition($state,$context,$graph,$run);
        if(($frame['kind']??'')==='mcp')return$graph['mcp_machine']->transition($state,$context,$graph,$run);
        if(($frame['kind']??'')==='build')return$graph['build_machine']->transition($state,$context,$graph,$run);
        if(($frame['kind']??'')==='agent')return$graph['agents']->transition($state,$context,$graph,$run);
        if(($frame['kind']??'')==='while'&&$frame['index']>=count($frame['steps'])){
            if(!$this->evaluate($frame['condition'],$context))array_pop($state['frames']);
            elseif($frame['iterations']>=$frame['max_iterations'])throw new RuntimeException('WHILE excedió max_iterations.');
            else{$frame['index']=0;$frame['iterations']++;}
            return$response;
        }
        if(isset($frame['items'])){
            if($frame['index']>=count($frame['items']))array_pop($state['frames']);
            else{$context=$context->withVariable($frame['item_variable'],$frame['items'][$frame['index']++]);$state['frames'][]=['steps'=>$frame['steps'],'index'=>0];}
            return$response;
        }
        if($frame['index']>=count($frame['steps'])){
            if(($frame['kind']??'')==='process')$this->finishProcess($state,$context,null,$response);
            else array_pop($state['frames']);
            return$response;
        }
        $step=$frame['steps'][$frame['index']++];$type=strtoupper($step['type']);
        $response['detail']=['type'=>$type,'code'=>$step['code']??null,'process'=>$this->currentProcess($state,$run['process_reference'])];
        $response['retry']=$step['retry']??['attempts'=>1];
        if(in_array($type,['CREATE_ENTITY','UPDATE_ENTITY','DELETE_ENTITY','FUNCTION','EVALUATE_RULE','QUERY'],true)){
            (new ProcessPolicy())->steps([$step],$graph['runtime_definitions']);
            $out=$graph['processes']->performStep($step,$context);$context=$out['context']??$context;
        }elseif($type==='CONDITION')$state['frames'][]=['steps'=>$this->evaluate($step['condition']??false,$context)?($step['then_steps']??[]):($step['else_steps']??[]),'index'=>0];
        elseif($type==='LOOP'){
            $items=$this->evaluate($step['collection']??[],$context);
            $state['frames'][]=['steps'=>$step['steps']??[],'index'=>0,'items'=>is_array($items)?array_values($items):[],'item_variable'=>(string)($step['item_variable']??'item')];
        }elseif($type==='WHILE'){
            $maximum=$step['max_iterations']??null;
            if(!is_int($maximum)||$maximum<1||$maximum>1000)throw new RuntimeException('WHILE requiere max_iterations entre 1 y 1000.');
            if((bool)$this->evaluate($step['condition']??false,$context))$state['frames'][]=['kind'=>'while','steps'=>$step['steps']??[],'index'=>0,'condition'=>$step['condition'],'iterations'=>1,'max_iterations'=>$maximum];
        }elseif($type==='TRY')$state['frames'][]=['kind'=>'try','steps'=>$step['steps']??[],'index'=>0,'catch_steps'=>$step['catch_steps']??[],'entry_variables'=>$context->get('variables',[]),'error_variable'=>$step['error_variable']??'error'];
        elseif($type==='EXECUTE_PROCESS'){
            $definition=$graph['runtime_definitions']->require((string)$step['process'],'PROCESS');
            $reference=$definition['namespace'].'.'.$definition['code'];
            $graph['runtime_authorization']->assert('runtime.process.execute',$context,$reference);
            $variables=$context->get('variables',[]);
            $inputs=$this->map($step['inputs']??$step['arguments']??[],$context);
            foreach($inputs as$key=>$value)$context=$context->withVariable((string)$key,$value);
            $state['frames'][]=['kind'=>'process','reference'=>$reference,'steps'=>$definition['payload']['steps']??[],'index'=>0,'caller_variables'=>$variables,'result_variable'=>$step['result_variable']??null];
        }elseif($type==='WAIT'){
            $duration=$step['duration']??0;
            if(($step['unit']??'seconds')!=='seconds'||!is_numeric($duration)||(float)$duration<0||(float)$duration>3600)throw new RuntimeException('WAIT durable admite entre 0 y 3600 segundos.');
            $response['available']=time()+(int)ceil((float)$duration);$response['status']='WAITING';
        }elseif($type==='WAIT_EVENT'||$type==='APPROVAL'){
            $request=$type==='APPROVAL'?$this->map($step['payload']??[],$context):['event'=>$step['event']];
            $waiting=['kind'=>$type,'request'=>$request,'result_variable'=>$step['result_variable']??null,'deadline'=>min((int)$run['deadline_epoch'],time()+($step['timeout_seconds']??3600)),
                'ordinal'=>$state['used'],'allow_self_approval'=>(bool)($step['allow_self_approval']??false)];
            $waiting['digest']=hash('sha256',json_encode([$run['instance_id'],$run['release_id'],$waiting],JSON_THROW_ON_ERROR));
            $state['waiting']=$waiting;$response['status']=$type==='APPROVAL'?'APPROVAL':'WAIT_EVENT';$response['available']=$waiting['deadline'];
        }elseif($type==='EXPERIMENT_RUN'){
            $code=$this->evaluate($step['code']??null,$context);if(!is_string($code))throw new RuntimeException('El código de experimento debe ser texto.');
            $graph['experiment_machine']->enter($step['experiment'],$code,$this->map($step['inputs']??[],$context),$step['result_variable']??null,$state,$context,$graph,$run);
        }elseif($type==='MATH_PAPER'){
            $proof=$this->evaluate($step['proof']??null,$context);if(!is_array($proof))throw new RuntimeException('La demostración debe ser un objeto estructurado.');
            $paper=$graph['math_papers']->create($proof,$step['expected_proposition']??[],$run,$context);if(!empty($step['result_variable']))$context=$context->withVariable($step['result_variable'],$paper);
        }elseif($type==='MCP_CALL'){
            $graph['mcp_machine']->enter($step['tool'],$this->map($step['arguments']??[],$context),$step['result_variable']??null,$state,$context,$graph,$run);
        }elseif($type==='APPLICATION_BUILD'){
            $buildId=$this->evaluate($step['build_id']??['type'=>'VARIABLE','name'=>'build_id'],$context);if(!is_string($buildId))throw new RuntimeException('build_id debe ser un identificador de construcción.');
            $graph['build_machine']->enter($buildId,$step['result_variable']??null,$state,$context,$graph,$run);
        }elseif($type==='AGENT_RUN'){
            $graph['agents']->enter($step,$this->map($step['inputs']??[],$context),$state,$context,$graph,$run);
        }elseif($type==='LLM_CALL'){
            $graph['inference']->profile($step['model_profile'],$context);$prompt=$this->evaluate($step['prompt']??'', $context);
            $response['effect']=['kind'=>'llm','profile'=>$step['model_profile'],'messages'=>[['role'=>'user','content'=>is_string($prompt)?$prompt:json_encode($prompt,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]],'output_schema'=>$step['output_schema'],'instructions'=>'','budget_id'=>$run['instance_id'],'result_variable'=>$step['result_variable']??null,'max_attempts'=>1];$response['status']='RUNNING';
        }elseif($type==='INVOKE_CONNECTOR'){
            (new ProcessPolicy())->steps([$step],$graph['runtime_definitions']);
            $definition=$graph['runtime_definitions']->require((string)$step['connector'],'CONNECTOR');
            $graph['runtime_authorization']->assert('runtime.connector.invoke',$context,$definition['namespace'].'.'.$definition['code']);
            $response['effect']=['connector'=>$definition['namespace'].'.'.$definition['code'],'operation'=>$step['operation']??'default',
                'inputs'=>$this->map($step['inputs']??$step['data']??[],$context),'result_variable'=>$step['result_variable']??null,'max_attempts'=>$step['retry']['attempts']??1];
            $response['status']='RUNNING';
        }elseif($type==='RETURN'||$type==='END')$this->finishProcess($state,$context,$type==='END'?($step['value']??$context->get('variables')):$this->evaluate($step['value']??null,$context),$response);
        elseif($type==='THROW')throw new RuntimeException((string)$this->evaluate($step['message']??'Error de proceso',$context));
        elseif($type==='SET_VARIABLE')$context=$context->withVariable((string)$step['name'],$this->evaluate($step['value']??null,$context));
        elseif($type==='EXPRESSION'){
            $value=$this->evaluate($step['expression']??null,$context);
            if(!empty($step['result_variable']))$context=$context->withVariable($step['result_variable'],$value);
        }
        unset($frame);return$response;
    }
    private function finishProcess(array &$state,ExecutionContext &$context,$result,array &$response):void
    {
        while($state['frames']){
            $frame=array_pop($state['frames']);
            if(($frame['kind']??'')!=='process')continue;
            if(array_key_exists('caller_variables',$frame)){
                $context=$context->withVariables($frame['caller_variables']);
                if(!empty($frame['result_variable']))$context=$context->withVariable($frame['result_variable'],$result);
            }else{$response['status']='COMPLETED';$response['result']=$result;}
            return;
        }
        $response['status']='COMPLETED';$response['result']=$result;
    }
    public function catchFailure(array &$state,ExecutionContext &$context,array $error):bool
    {
        for($i=count($state['frames'])-1;$i>=0;$i--){
            $frame=$state['frames'][$i];
            if(($frame['kind']??'')!=='try')continue;
            $state['frames']=array_slice($state['frames'],0,$i);
            $context=$context->withVariables($frame['entry_variables'])->withVariable($frame['error_variable'],$error);
            $state['frames'][]=['steps'=>$frame['catch_steps'],'index'=>0];return true;
        }
        return false;
    }
    public function assertAuthority(array $state,ExecutionContext $context,array $graph,string $root):void
    {
        $graph['runtime_authorization']->assert('runtime.process.execute',$context,$root);
        foreach($state['frames'] as$frame)if(!empty($frame['reference'])){
            $agent=($frame['kind']??'')==='agent';
            $graph['runtime_authorization']->assert($agent?'runtime.agent.execute':'runtime.process.execute',$context,$frame['reference']);
            if($agent)\RunDef\AI\Skills\SkillRuntime::instructions($graph['runtime_definitions']->require($frame['reference'],'AGENT')['payload'],$graph,$context);
        }
    }
    private function currentProcess(array $state,string $root):string
    {
        foreach(array_reverse($state['frames'])as$frame)if(isset($frame['reference']))return$frame['reference'];return$root;
    }
    public function retryFor(array $state):array
    {
        $frame=end($state['frames']);if(!$frame||isset($frame['items']))return['attempts'=>1];
        return$frame['steps'][$frame['index']]['retry']??['attempts'=>1];
    }
}
