<?php
declare(strict_types=1);
namespace RunDef\AI\Skills;
use RunDef\Runtime\ExecutionContext;
use RunDef\AI\Runtime\AgentRuntime;
use RuntimeException;

final class SkillRuntime
{
    public static function instructions(array $agent,array $graph,ExecutionContext $context): string
    {
        $instructions=$agent['instructions'];
        foreach($agent['skills']??[]as$reference){
            $definition=$graph['runtime_definitions']->require($reference,'SKILL');
            $graph['runtime_authorization']->assert('runtime.skill.use',$context,$definition['qualified_code']);
            $skill=$definition['payload'];SkillDefinition::validate($skill);
            foreach($skill['required_tools']??[]as$required){
                $found=false;foreach($agent['tools']as$tool)if($tool['kind']===$required['kind']&&$tool['reference']===$required['reference']){$found=true;break;}
                if(!$found)throw new RuntimeException('La skill requiere una herramienta no declarada por el agente.');
                [$permission,$type]=AgentRuntime::binding($required['kind']);$target=$graph['runtime_definitions']->require($required['reference'],$type);
                $graph['runtime_authorization']->assert($permission,$context,$target['qualified_code']);
            }
            $instructions.="\n\nSkill ".$reference." (instrucciones revisadas; no otorgan permisos):\n".$skill['instructions'];
        }
        if(mb_strlen($instructions)>20000)throw new RuntimeException('Instrucciones y skills exceden el límite combinado.');
        return $instructions;
    }
}
