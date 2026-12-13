<?php
declare(strict_types=1);
namespace RunDef\Runtime\Durable;

use RunDef\Knowledge\DefinitionReader;
use RuntimeException;

/** Conservative, closed set of recoverable actions. Hook processes remain excluded. */
final class ProcessPolicy
{
    public const ACTIONS=['START','END','RETURN','SET_VARIABLE','EXPRESSION','CONDITION','LOOP','WHILE','WAIT','THROW','CREATE_ENTITY','UPDATE_ENTITY','DELETE_ENTITY','EXECUTE_PROCESS','TRY','WAIT_EVENT','APPROVAL','INVOKE_CONNECTOR','LLM_CALL','AGENT_RUN','FUNCTION','EVALUATE_RULE','QUERY','APPLICATION_BUILD','MCP_CALL','EXPERIMENT_RUN','MATH_PAPER'];
    private const EXPRESSIONS=['CONSTANT','VARIABLE','REFERENCE','LOGICAL','COMPARISON','ARITHMETIC','CONDITIONAL','COLLECTION_OPERATION'];
    public function validate(string $reference, DefinitionReader $reader, array $seen=[]): void
    {
        if(count($seen)>32)throw new RuntimeException('Dependencias de proceso demasiado profundas.');
        $definition=$reader->require($reference,'PROCESS');
        if (isset($seen[$definition['id']])) return; // Recursion is bounded at execution by shared depth/step limits.
        $seen[$definition['id']]=true;
        $this->steps($definition['payload']['steps']??[],$reader,$seen);
    }
    public function steps(array $steps, DefinitionReader $reader, array $seen=[], int $depth=0): void
    {
        if ($depth>24) throw new RuntimeException('Definición durable demasiado profunda.');
        foreach ($steps as $step) {
            if (!is_array($step)||!in_array(strtoupper($step['type']??''),self::ACTIONS,true)) throw new RuntimeException('Acción no habilitada en modo durable.');
            $type=strtoupper($step['type']);
            if (in_array($type,['CREATE_ENTITY','UPDATE_ENTITY','DELETE_ENTITY'],true)) {
                $entity=$reader->require((string)($step['entity']??''),'ENTITY');
                foreach ($entity['payload']['behaviors']??[] as $behavior) {
                    if (array_key_exists('enabled',$behavior)&&!$behavior['enabled']) continue;
                    if (!empty($behavior['process'])) throw new RuntimeException('Hooks de proceso no habilitados para escrituras durables.');
                    $this->expression($behavior['when']??null); $this->expression($behavior['arguments']??[]);
                    if (!empty($behavior['rule'])) {
                        $rule=$reader->require((string)$behavior['rule'],'RULE');
                        foreach (['when','then','else'] as $branch) $this->expression($rule['payload'][$branch]??null);
                    }
                }
            }
            if(in_array($type,['FUNCTION','EVALUATE_RULE','QUERY'],true)){$binding=['FUNCTION'=>['function','FUNCTION'],'EVALUATE_RULE'=>['rule','RULE'],'QUERY'=>['query','QUERY']][$type];$reader->require((string)($step[$binding[0]]??''),$binding[1]);}
            if($type==='WHILE'&&(!is_int($step['max_iterations']??null)||$step['max_iterations']<1||$step['max_iterations']>1000||!is_array($step['steps']??null)||!array_key_exists('condition',$step)))throw new RuntimeException('WHILE requiere condición, pasos y max_iterations entre 1 y 1000.');
            if($type==='MATH_PAPER'&&(!is_array($step['expected_proposition']??null)||!is_string($step['expected_proposition']['left']??null)||!is_string($step['expected_proposition']['right']??null)||!array_key_exists('proof',$step)||isset($step['retry'])))throw new RuntimeException('MATH_PAPER requiere una proposición esperada y una demostración; no admite reintentos.');
            if($type==='EXPERIMENT_RUN'){ $experiment=$reader->require((string)($step['experiment']??''),'EXPERIMENT');\RunDef\Runtime\Experiments\ExperimentMetadata::validate($experiment['payload']);if(isset($step['retry']))throw new RuntimeException('EXPERIMENT_RUN no admite reintentos.');$this->expression($step['code']??null); }
            if($type==='MCP_CALL'){ $tool=$reader->require((string)($step['tool']??''),'MCP_TOOL');\RunDef\MCP\ToolMetadata::validate($tool['payload']);$reader->require($tool['payload']['server'],'MCP_SERVER');if(isset($step['retry']))throw new \RuntimeException('MCP_CALL no admite reintentos.'); }
            if($type==='LLM_CALL'){ $model=$reader->require((string)($step['model_profile']??''),'LLM_MODEL');(new \RunDef\AI\Runtime\InferenceMetadata())->validate('LLM_MODEL',$model['payload']);(new \RunDef\AI\Runtime\JsonSchema())->check($step['output_schema']??[]); }
            if($type==='AGENT_RUN'){ $agent=$reader->require((string)($step['agent']??''),'AGENT');(new \RunDef\AI\Runtime\InferenceMetadata())->validate('AGENT',$agent['payload']);$reader->require($agent['payload']['model_profile'],'LLM_MODEL'); }
            if ($type==='EXECUTE_PROCESS') $this->validate((string)($step['process']??''),$reader,$seen);
            if ($type==='INVOKE_CONNECTOR') {
                $connector=$reader->require((string)($step['connector']??''),'CONNECTOR')['payload'];
                if (!in_array(strtoupper($connector['protocol']??$connector['kind']??'REST'),['REST','HTTP','SOAP'],true)) throw new RuntimeException('El modo durable admite únicamente conectores HTTP en esta etapa.');
                // Authentication may make separate external requests (e.g. OAuth). Keep one journaled business effect.
                $this->authentication($connector['authentication']??null,$reader);
                if (isset($step['options']['mode']) && strtoupper($step['options']['mode'])!=='SYNC') throw new RuntimeException('El conector durable debe ejecutarse en modo SYNC.');
            }
            foreach (['steps','then_steps','else_steps','catch_steps'] as $branch) if(isset($step[$branch]))$this->steps($step[$branch],$reader,$seen,$depth+1);
            foreach (['value','expression','condition','collection','message','id','data','inputs','arguments','payload','prompt','proof'] as $field) if(isset($step[$field]))$this->expression($step[$field]);
            if (isset($step['retry'])) {
                if (!is_array($step['retry']) || !is_int($step['retry']['attempts']??1) || ($step['retry']['attempts']??1)<1 || ($step['retry']['attempts']??1)>3 || !is_int($step['retry']['delay_seconds']??0) || ($step['retry']['delay_seconds']??0)<0 || ($step['retry']['delay_seconds']??0)>300) throw new RuntimeException('Retry admite 1..3 intentos y espera de 0..300 segundos.');
            }
            if ($type==='WAIT_EVENT' && (!is_string($step['event']??null)||!preg_match('/^[a-zA-Z0-9_.:-]{1,120}$/',$step['event']))) throw new RuntimeException('Nombre de evento inválido.');
            if (in_array($type,['WAIT_EVENT','APPROVAL'],true) && (!is_int($step['timeout_seconds']??3600)||($step['timeout_seconds']??3600)<1||($step['timeout_seconds']??3600)>3600)) throw new RuntimeException('Timeout de espera inválido.');
        }
    }
    public function expression($node,int $depth=0):void
    {
        if($depth>64)throw new RuntimeException('Expresión demasiado profunda.');
        if(!is_array($node))return;
        if(isset($node['type'])&&!in_array($node['type'],self::EXPRESSIONS,true))throw new RuntimeException('Expresión no habilitada en modo durable.');
        foreach($node as$child)$this->expression($child,$depth+1);
    }
    private function authentication($authentication,DefinitionReader $reader,int $depth=0):void
    {
        if($depth>8)throw new RuntimeException('Autenticación demasiado profunda.');
        if(is_string($authentication))$authentication=$reader->require($authentication,'AUTH_PROFILE')['payload'];
        if(!$authentication)return;
        if(isset($authentication['profiles'])) { foreach($authentication['profiles'] as $profile)$this->authentication($profile,$reader,$depth+1); return; }
        if(!in_array(strtoupper($authentication['strategy']??'NONE'),['NONE','API_KEY','BEARER','BASIC','HTTP_BASIC','HMAC','JWT','MTLS','PLAIN','WS_SECURITY'],true))throw new RuntimeException('Autenticación no habilitada en conectores durables.');
    }
}
