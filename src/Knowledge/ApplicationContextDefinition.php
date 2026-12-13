<?php
declare(strict_types=1);

namespace RunDef\Knowledge;

use RuntimeException;

/** Validates application-owned session context and assistant guidance metadata. */
final class ApplicationContextDefinition
{
    public static function validate(array $payload, ?DefinitionReader $definitions = null): void
    {
        if (array_diff(array_keys($payload), ['session_contexts', 'assistant_skills'])) throw new RuntimeException('APP_CONTEXT contiene propiedades no admitidas.');
        $contexts=$payload['session_contexts']??[];$skills=$payload['assistant_skills']??[];
        if(!is_array($contexts)||!array_is_list($contexts)||count($contexts)>4)throw new RuntimeException('session_contexts debe ser una lista de hasta cuatro selectores.');
        if(!is_array($skills)||!array_is_list($skills)||count($skills)>4)throw new RuntimeException('assistant_skills debe ser una lista de hasta cuatro referencias.');
        $keys=[];
        foreach($contexts as$item){
            $allowed=['key','entity','label','title','description','option_label','option_detail','active_filter','show_in_header'];
            if(!is_array($item)||array_diff(array_keys($item),$allowed))throw new RuntimeException('Configuración de selector de contexto inválida.');
            foreach(['key','entity','label','title','option_label']as$field)if(!is_string($item[$field]??null)||trim($item[$field])==='')throw new RuntimeException("El selector requiere {$field}.");
            if(!preg_match('/^[a-z][a-z0-9_]{0,63}$/',$item['key'])||isset($keys[$item['key']]))throw new RuntimeException('La clave del contexto debe ser única y válida.');$keys[$item['key']]=true;
            if(!preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/',$item['entity']))throw new RuntimeException('Referencia de entidad inválida en selector de contexto.');
            foreach(['label'=>80,'title'=>120,'description'=>300,'option_label'=>120,'option_detail'=>120]as$field=>$max)if(isset($item[$field])&&(!is_string($item[$field])||mb_strlen($item[$field])>$max))throw new RuntimeException('El texto o nombre de campo del selector excede el límite.');
            if(array_key_exists('show_in_header',$item)&&!is_bool($item['show_in_header']))throw new RuntimeException('show_in_header debe ser booleano.');
            $filter=$item['active_filter']??null;
            if($filter!==null&&(!is_array($filter)||array_diff(array_keys($filter),['field','equals'])||!is_string($filter['field']??null)||!preg_match('/^[a-z][a-z0-9_]{0,119}$/',$filter['field'])||!array_key_exists('equals',$filter)||(!is_string($filter['equals'])&&!is_int($filter['equals'])&&!is_float($filter['equals'])&&!is_bool($filter['equals'])&&$filter['equals']!==null)))throw new RuntimeException('active_filter debe comparar un atributo declarado con un valor escalar.');
            foreach(['option_label','option_detail']as$field)if(isset($item[$field])&&!preg_match('/^[a-z][a-z0-9_]{0,119}$/',$item[$field]))throw new RuntimeException("{$field} debe ser un identificador de atributo.");
            if($definitions!==null){$entity=$definitions->require($item['entity'],'ENTITY');$attributes=array_column($entity['payload']['attributes']??[],'code');foreach(array_filter([$item['option_label'],$item['option_detail']??null,$filter['field']??null])as$field)if(!in_array($field,$attributes,true))throw new RuntimeException("El campo {$field} no existe en {$item['entity']}.");}
        }
        $seen=[];
        foreach($skills as$reference){
            if(!is_string($reference)||!preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/',$reference)||isset($seen[$reference]))throw new RuntimeException('Referencia de skill inválida o repetida.');$seen[$reference]=true;
            if($definitions!==null)$definitions->require($reference,'SKILL');
        }
    }
}
