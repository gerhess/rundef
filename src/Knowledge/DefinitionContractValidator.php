<?php
declare(strict_types=1);

namespace RunDef\Knowledge;

use RunDef\Runtime\Registry\ViewComponentCatalog;
use RuntimeException;

/** Contracts shared by external proposals and application release preparation. */
final class DefinitionContractValidator
{
    public function __construct(private array $processSteps, private array $expressionNodes, private ?DefinitionReader $definitions = null) {}

    public function validate(array $definition):void
    {
        if ($this->definitions !== null) $this->validateCalls($definition['payload']);
        $type=strtoupper((string)$definition['type']);$payload=$definition['payload'];
        if($type==='MCP_TOOL' && $this->definitions!==null)$this->definitions->require($payload['server'],'MCP_SERVER');
        if($type==='TEST' && isset($payload['improvement']) && $this->definitions!==null){$this->definitions->require($payload['improvement']['model_profile'],'LLM_MODEL');$this->definitions->require($payload['improvement']['process'],'PROCESS');}
        if($type==='VIEW'){
            $available=ViewComponentCatalog::types();$walk=function(array $items)use(&$walk,$available):void{foreach($items as$item){if(!is_array($item))throw new RuntimeException('Cada componente de vista debe ser un objeto.');$component=(string)($item['type']??'');if(!in_array($component,$available,true))throw new RuntimeException("Componente visual no registrado: {$component}.");foreach(['children','actions']as$key)if(isset($item[$key])&&is_array($item[$key]))$walk($item[$key]);}};
            $walk($payload['components']??[]);
            if($this->definitions!==null){$validateReferences=function(array$items)use(&$validateReferences):void{foreach($items as$item){if(!is_array($item))continue;$type=(string)($item['type']??'');$refs=match($type){'operation-form'=>['entity'=>'ENTITY','work_item_query'=>'QUERY','process'=>'PROCESS'],'query-action-list'=>['query'=>'QUERY','row_process'=>'PROCESS'],default=>[]};foreach($refs as$key=>$expected)$this->definitions->require((string)($item[$key]??''),$expected);foreach(['eligibility_rule'=>'RULE','submit_rule'=>'RULE']as$key=>$expected)if(!empty($item[$key]))$this->definitions->require((string)$item[$key],$expected);if(isset($item['children'])&&is_array($item['children']))$validateReferences($item['children']);}};$validateReferences($payload['components']??[]);}
        }
        if($type==='APP_CONTEXT')ApplicationContextDefinition::validate($payload,$this->definitions);
        if($type==='AGENT'&&$this->definitions!==null){foreach($payload['skills']??[]as$skill)$this->definitions->require($skill,'SKILL');$this->definitions->require($payload['model_profile'],'LLM_MODEL');$targets=['data.list'=>'ENTITY','data.create'=>'ENTITY','data.update'=>'ENTITY','data.delete'=>'ENTITY','function.execute'=>'FUNCTION','rule.execute'=>'RULE','query.execute'=>'QUERY','mcp.call'=>'MCP_TOOL'];foreach($payload['tools']as$tool)$this->definitions->require($tool['reference'],$targets[$tool['kind']]??null);}
        if($type==='PROCESS'){
            $available=array_map('strtoupper',$this->processSteps);if(strtoupper((string)($payload['execution_mode']??''))==='DURABLE')$available=array_merge($available,['WAIT_EVENT','APPROVAL','LLM_CALL','AGENT_RUN','APPLICATION_BUILD','MCP_CALL','EXPERIMENT_RUN','MATH_PAPER']);$walk=function(array $steps)use(&$walk,$available):void{foreach($steps as$step){if(!is_array($step))throw new RuntimeException('Cada paso de proceso debe ser un objeto.');$stepType=strtoupper((string)($step['type']??''));if(!in_array($stepType,$available,true))throw new RuntimeException("Paso de proceso no registrado: {$stepType}.");if($stepType==='WHILE'&&(!is_int($step['max_iterations']??null)||$step['max_iterations']<1||$step['max_iterations']>1000||!is_array($step['steps']??null)||!array_key_exists('condition',$step)))throw new RuntimeException('WHILE requiere condición, pasos y max_iterations entre 1 y 1000.');if($stepType==='MATH_PAPER'&&(!is_array($step['expected_proposition']??null)||!is_string($step['expected_proposition']['left']??null)||!is_string($step['expected_proposition']['right']??null)||!array_key_exists('proof',$step)))throw new RuntimeException('MATH_PAPER requiere una proposición esperada y una demostración.');foreach(['steps','then_steps','else_steps','catch_steps']as$key)if(isset($step[$key])&&is_array($step[$key]))$walk($step[$key]);}};
            $walk($payload['steps']??[]);
        }
        if(in_array($type,['RULE','FUNCTION'],true)){
            $available=array_map('strtoupper',$this->expressionNodes);$walk=function($node)use(&$walk,$available):void{if(!is_array($node))return;if(isset($node['type'])&&!in_array(strtoupper((string)$node['type']),$available,true))throw new RuntimeException('Nodo de expresión no registrado: '.(string)$node['type'].'.');foreach($node as$child)if(is_array($child))$walk($child);};$walk($payload);
        }
    }

    private function validateCalls($node): void
    {
        if (!is_array($node)) return;
        $references = [
            'EXPERIMENT_RUN'=>['experiment','EXPERIMENT'], 'MCP_CALL'=>['tool','MCP_TOOL'], 'LLM_CALL'=>['model_profile','LLM_MODEL'], 'AGENT_RUN'=>['agent','AGENT'],
            'EXECUTE_PROCESS'=>['process','PROCESS'], 'EVALUATE_RULE'=>['rule','RULE'],
            'FUNCTION'=>['function','FUNCTION'], 'QUERY'=>['query','QUERY'],
            'CREATE_ENTITY'=>['entity','ENTITY'], 'UPDATE_ENTITY'=>['entity','ENTITY'],
            'DELETE_ENTITY'=>['entity','ENTITY'], 'EMIT_EVENT'=>['event','EVENT'],
            'INVOKE_CONNECTOR'=>['connector','CONNECTOR'],
            'FUNCTION_CALL'=>['function','FUNCTION'], 'RULE_CALL'=>['rule','RULE'],
            'QUERY_CALL'=>['query','QUERY'],
        ];
        $type = is_string($node['type']??null)?strtoupper($node['type']):'';
        if (isset($references[$type])) {
            [$field, $expected] = $references[$type];
            $this->definitions->require((string)($node[$field] ?? ''), $expected);
        }
        if ($type === 'CONSTANT') return;
        foreach ($node as $child) $this->validateCalls($child);
    }
}
