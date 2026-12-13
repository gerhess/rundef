<?php
declare(strict_types=1);

namespace RunDef\Runtime\Engine;

use RunDef\Knowledge\DefinitionReader;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\Registry\HandlerRegistry;
use RuntimeException;

final class ProcessEngine
{
    use \RunDef\Runtime\AuthorizesRuntime;
    private $repo;private $expressions;private $rules;private $queries;private $data;private $events;private $handlers;private $connectors;
    public function __construct(DefinitionReader$repo,ExpressionEngine$expressions,RuleEngine$rules,QueryEngine$queries,DataEngine$data,EventEngine$events){$this->repo=$repo;$this->expressions=$expressions;$this->rules=$rules;$this->queries=$queries;$this->data=$data;$this->events=$events;$this->handlers=new HandlerRegistry();$this->registerDefaults();}
    public function setConnectorEngine($connectors):void{$this->connectors=$connectors;}
    public function execute(string$code,array$inputs,ExecutionContext$context):array{
        $def=$this->repo->require($code,'PROCESS');if(strtoupper((string)($def['payload']['execution_mode']??''))==='DURABLE')throw new RuntimeException('Este proceso requiere el ejecutor durable.');$this->checkPermission('runtime.process.execute',$context,$def['namespace'].'.'.$def['code']);$ctx=$context;foreach($inputs as$k=>$v)$ctx=$ctx->withVariable((string)$k,$v);
        $history=[];$budget=(int)$context->get('max_steps',10000);$run=$this->runSteps($def['payload']['steps']??[],$ctx,$history,$budget);
        return['process'=>$def['namespace'].'.'.$def['code'],'result'=>$run['returned']?$run['result']:null,'variables'=>$run['context']->get('variables',[]),'history'=>$history];
    }
    public function catalog():array{return$this->handlers->catalog();}
    /** Shared leaf action semantics; structured control belongs to the caller interpreter. */
    public function performStep(array $step, ExecutionContext $context): array
    {
        $type=strtoupper($step['type']??'');
        if (in_array($type,['CONDITION','LOOP','WHILE','TRY','CATCH'],true)) throw new RuntimeException('La acción requiere un intérprete de control.');
        $handler=$this->handlers->resolve($type);
        return $handler($step,$context);
    }

    private function registerDefaults():void{
        $this->handlers->register('START',function($s,$c){return['result'=>'START'];});
        $this->handlers->register('END',function($s,$c){return['return'=>$s['value']??$c->get('variables',[])];});
        $this->handlers->register('CONDITION',function($s,$c){return['result'=>$this->expressions->evaluate($s['condition']??false,$c)];});
        $this->handlers->register('LOOP',function($s,$c){return['result'=>'LOOP'];});
        $this->handlers->register('WHILE',function($s,$c){return['result'=>'WHILE'];});
        $this->handlers->register('TRY',function($s,$c){return['result'=>'TRY'];});
        $this->handlers->register('CATCH',function($s,$c){return['result'=>'CATCH'];});
        $this->handlers->register('WAIT',function($s,$c){return['result'=>['wait'=>$s['duration']??0,'unit'=>$s['unit']??'seconds']];});
        $this->handlers->register('EXPRESSION',function($s,$c){$value=$this->expressions->evaluate($s['expression']??null,$c);$ctx=!empty($s['result_variable'])?$c->withVariable($s['result_variable'],$value):$c;return['context'=>$ctx,'result'=>$value];});
        $this->handlers->register('FUNCTION',function($s,$c){$node=['type'=>'FUNCTION_CALL','function'=>$s['function']??'','arguments'=>$s['arguments']??[]];$value=$this->expressions->evaluate($node,$c);$ctx=!empty($s['result_variable'])?$c->withVariable($s['result_variable'],$value):$c;return['context'=>$ctx,'result'=>$value];});
        $this->handlers->register('EXECUTE_PROCESS',function($s,$c){$inputs=$this->evaluateMap($s['inputs']??$s['arguments']??[],$c);$result=$this->execute((string)($s['process']??''),$inputs,$c);$value=$result['result'];$ctx=!empty($s['result_variable'])?$c->withVariable($s['result_variable'],$value):$c;return['context'=>$ctx,'result'=>$value];});
        $this->handlers->register('SET_VARIABLE',function($s,$c){$value=$this->expressions->evaluate($s['value']??null,$c);return['context'=>$c->withVariable((string)$s['name'],$value),'result'=>$value];});
        $this->handlers->register('EVALUATE_RULE',function($s,$c){$args=$this->evaluateMap($s['arguments']??[],$c);$result=$this->rules->execute($s['rule'],$args,$c);$ctx=!empty($s['result_variable'])?$c->withVariable($s['result_variable'],$result['result']):$c;return['context'=>$ctx,'result'=>$result];});
        $this->handlers->register('QUERY',function($s,$c){$result=$this->queries->execute($s['query'],$this->evaluateMap($s['parameters']??[],$c),$c);$ctx=!empty($s['result_variable'])?$c->withVariable($s['result_variable'],$result):$c;return['context'=>$ctx,'result'=>$result];});
        $this->handlers->register('CREATE_ENTITY',function($s,$c){$result=$this->data->create($s['entity'],$this->evaluateMap($s['data']??[],$c),$c);$ctx=!empty($s['result_variable'])?$c->withVariable($s['result_variable'],$result):$c;return['context'=>$ctx,'result'=>$result];});
        $this->handlers->register('UPDATE_ENTITY',function($s,$c){$id=(string)$this->expressions->evaluate($s['id'],$c);$result=$this->data->update($s['entity'],$id,$this->evaluateMap($s['data']??[],$c),$c);return['result'=>$result];});
        $this->handlers->register('DELETE_ENTITY',function($s,$c){$id=(string)$this->expressions->evaluate($s['id'],$c);$this->data->delete($s['entity'],$id,$c);return['result'=>true];});
        $this->handlers->register('EMIT_EVENT',function($s,$c){return['result'=>$this->events->emit($s['event'],$this->evaluateMap($s['payload']??[],$c),$c)];});
        $this->handlers->register('INVOKE_CONNECTOR',function($s,$c){if(!$this->connectors)throw new RuntimeException('El motor de conectores no está configurado.');$result=$this->connectors->invoke((string)$s['connector'],$s['operation']??'default',$this->evaluateMap($s['inputs']??$s['data']??[],$c),$c,$s['options']??[]);$ctx=!empty($s['result_variable'])?$c->withVariable($s['result_variable'],$result):$c;return['context'=>$ctx,'result'=>$result];});
        $this->handlers->register('RETURN',function($s,$c){return['return'=>$this->expressions->evaluate($s['value']??null,$c)];});
        $this->handlers->register('THROW',function($s,$c){throw new RuntimeException((string)$this->expressions->evaluate($s['message']??'Error de proceso',$c));});
    }
    private function runSteps(array$steps,ExecutionContext$context,array&$history,int&$budget):array{
        $ctx=$context;
        foreach($steps as$index=>$step){
            if(--$budget<0)throw new RuntimeException('Presupuesto de pasos del proceso excedido.');
            $type=strtoupper($step['type']??'');$started=microtime(true);
            if($type==='CONDITION'){
                $condition=(bool)$this->expressions->evaluate($step['condition']??false,$ctx);
                $history[]=['step'=>$step['code']??$index,'type'=>$type,'result'=>$condition,'branch'=>$condition?'TRUE':'FALSE','duration_ms'=>(int)((microtime(true)-$started)*1000)];
                $branch=$this->runSteps($condition?($step['then_steps']??[]):($step['else_steps']??[]),$ctx,$history,$budget);$ctx=$branch['context'];
                if($branch['returned'])return$branch;continue;
            }
            if($type==='LOOP'){
                $items=$this->expressions->evaluate($step['collection']??[],$ctx);if(!is_array($items))$items=[];
                foreach($items as$item){$loopContext=$ctx->withVariable((string)($step['item_variable']??'item'),$item);$branch=$this->runSteps($step['steps']??[],$loopContext,$history,$budget);$ctx=$branch['context'];if($branch['returned'])return$branch;}
                $history[]=['step'=>$step['code']??$index,'type'=>$type,'result'=>count($items),'duration_ms'=>(int)((microtime(true)-$started)*1000)];continue;
            }
            if($type==='WHILE'){
                $maximum=$step['max_iterations']??null;
                if(!is_int($maximum)||$maximum<1||$maximum>1000||!is_array($step['steps']??null)||!array_key_exists('condition',$step))throw new RuntimeException('WHILE requiere condición, pasos y max_iterations entre 1 y 1000.');
                $iterations=0;
                while((bool)$this->expressions->evaluate($step['condition'],$ctx)){
                    if($iterations >= $maximum)throw new RuntimeException('WHILE excedió max_iterations.');
                    $iterations++;$branch=$this->runSteps($step['steps'],$ctx,$history,$budget);$ctx=$branch['context'];
                    if($branch['returned'])return$branch;
                }
                $history[]=['step'=>$step['code']??$index,'type'=>$type,'result'=>$iterations,'duration_ms'=>(int)((microtime(true)-$started)*1000)];continue;
            }
            if($type==='TRY'){
                try{$branch=$this->runSteps($step['steps']??[],$ctx,$history,$budget);}catch(\Throwable$error){if($error instanceof \RunDef\Core\Security\AuthorizationException)throw$error;$catchContext=$ctx->withVariable((string)($step['error_variable']??'error'),['message'=>$error->getMessage(),'type'=>get_class($error)]);$branch=$this->runSteps($step['catch_steps']??[],$catchContext,$history,$budget);}
                $ctx=$branch['context'];if($branch['returned'])return$branch;continue;
            }
            $out=$this->performStep($step,$ctx);if(is_array($out)&&isset($out['context']))$ctx=$out['context'];
            $result=$out['result']??($out['return']??null);$history[]=['step'=>$step['code']??$index,'type'=>$type,'result'=>$result,'duration_ms'=>(int)((microtime(true)-$started)*1000)];
            if(is_array($out)&&array_key_exists('return',$out))return['context'=>$ctx,'returned'=>true,'result'=>$out['return']];
        }
        return['context'=>$ctx,'returned'=>false,'result'=>null];
    }
    private function evaluateMap(array$map,ExecutionContext$c):array{$out=[];foreach($map as$k=>$v)$out[$k]=$this->expressions->evaluate($v,$c);return$out;}
}
