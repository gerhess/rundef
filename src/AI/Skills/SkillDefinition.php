<?php
declare(strict_types=1);
namespace RunDef\AI\Skills;
use RuntimeException;

final class SkillDefinition
{
    public static function validate(array $payload): void
    {
        if(array_diff(array_keys($payload),['name','description','instructions','license','compatibility','required_tools','metadata']))throw new RuntimeException('Propiedad de skill no admitida.');
        $name=$payload['name']??null;
        if(!is_string($name)||strlen($name)>64||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/',$name))throw new RuntimeException('Nombre portable de skill inválido.');
        foreach(['description'=>1024,'instructions'=>12000]as$key=>$max)if(!is_string($payload[$key]??null)||trim($payload[$key])===''||mb_strlen($payload[$key])>$max)throw new RuntimeException('Contenido de skill inválido: '.$key);
        foreach(['license'=>1024,'compatibility'=>500]as$key=>$max)if(isset($payload[$key])&&(!is_string($payload[$key])||mb_strlen($payload[$key])>$max))throw new RuntimeException('Metadato de skill inválido.');
        $metadata=$payload['metadata']??[];if(!is_array($metadata)||count($metadata)>16)throw new RuntimeException('Metadata de skill inválida.');
        if(isset($metadata['rundef-required-tools']))throw new RuntimeException('Metadata reservada; usar required_tools.');
        foreach($metadata as$key=>$value)if(!is_string($key)||strlen($key)>120||!is_string($value)||mb_strlen($value)>2000)throw new RuntimeException('Metadata de skill debe contener textos acotados.');
        $tools=$payload['required_tools']??[];
        if(!is_array($tools)||!array_is_list($tools)||count($tools)>12)throw new RuntimeException('Dependencias de skill inválidas.');
        foreach($tools as$tool){
            if(!is_array($tool)||array_diff(array_keys($tool),['kind','reference'])||!is_string($tool['kind']??null)||!is_string($tool['reference']??null)||strlen($tool['reference'])>255||!preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/',$tool['reference']))throw new RuntimeException('Herramienta requerida inválida.');
            \RunDef\AI\Runtime\AgentRuntime::binding($tool['kind']);
        }
    }
}
