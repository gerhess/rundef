<?php
declare(strict_types=1);
namespace RunDef\AI\Runtime;

/** Closed JSON Schema subset. Unknown constraints are rejected, never silently ignored. */
final class JsonSchema
{
    public function check(array $schema,int $depth=0):void
    {
        if($depth>24)throw new \RuntimeException('Esquema demasiado profundo.');
        foreach(array_keys($schema)as$key)if(!in_array($key,['type','properties','required','additionalProperties','items','enum','anyOf','description','minimum','maximum','minLength','maxLength','minItems','maxItems'],true))throw new \RuntimeException('Restricción JSON Schema no soportada: '.$key);
        if(isset($schema['anyOf'])){if(array_diff(array_keys($schema),['anyOf','description']))throw new \RuntimeException('anyOf no admite restricciones adicionales en este subconjunto.');if(!is_array($schema['anyOf'])||!array_is_list($schema['anyOf'])||!$schema['anyOf'])throw new \RuntimeException('anyOf inválido.');foreach($schema['anyOf']as$child)$this->check($child,$depth+1);return;}
        $type=$schema['type']??null;if(!in_array($type,['object','array','string','integer','number','boolean','null'],true))throw new \RuntimeException('Tipo de esquema no soportado.');
        if($type==='object'){
            if(!is_array($schema['properties']??null)||($schema['additionalProperties']??null)!==false)throw new \RuntimeException('Los objetos requieren properties y additionalProperties=false.');
            $required=$schema['required']??[];
            if(!is_array($required)||!array_is_list($required)||array_filter($required,static fn($key)=>!is_string($key))||array_diff($required,array_keys($schema['properties']))||array_diff(array_keys($schema['properties']),$required))throw new \RuntimeException('required inválido.');
            foreach($schema['properties']as$child)$this->check($child,$depth+1);
        }
        foreach(['minLength','maxLength']as$key)if(isset($schema[$key])&&$type!=='string')throw new \RuntimeException('Restricción de longitud aplicada a tipo incorrecto.');
        foreach(['minItems','maxItems']as$key)if(isset($schema[$key])&&$type!=='array')throw new \RuntimeException('Restricción de colección aplicada a tipo incorrecto.');
        foreach(['minimum','maximum']as$key)if(isset($schema[$key])&&!in_array($type,['number','integer'],true))throw new \RuntimeException('Restricción numérica aplicada a tipo incorrecto.');
        if($type==='array'){if(!is_array($schema['items']??null))throw new \RuntimeException('Falta items.');$this->check($schema['items'],$depth+1);}
        foreach(['minimum','maximum','minLength','maxLength','minItems','maxItems']as$key)if(isset($schema[$key])&&(!is_int($schema[$key])&&!is_float($schema[$key])||$schema[$key]<0&&$key!=='minimum'&&$key!=='maximum'))throw new \RuntimeException('Límite de esquema inválido.');
        if(isset($schema['enum'])&&(!is_array($schema['enum'])||!array_is_list($schema['enum'])||!$schema['enum']))throw new \RuntimeException('enum inválido.');
    }
    public function validate($value,array $schema,string $path='$',bool $strictObjects=false):void
    {
        if(isset($schema['anyOf'])){foreach($schema['anyOf']as$child){try{$this->validate($value,$child,$path,$strictObjects);return;}catch(InferenceException $error){}}throw new InferenceException('INVALID_MODEL_OUTPUT',$path.' no cumple ninguna alternativa del esquema.');}
        $type=$schema['type'];
        $valid=match($type){'object'=>is_object($value)||(is_array($value)&&((!$strictObjects&&$value===[])||!array_is_list($value))),'array'=>is_array($value)&&array_is_list($value),'string'=>is_string($value),'integer'=>is_int($value),'number'=>is_int($value)||is_float($value),'boolean'=>is_bool($value),'null'=>$value===null,default=>false};
        if(!$valid)throw new InferenceException('INVALID_MODEL_OUTPUT',$path.' debe ser '.$type.'.');
        if($type==='object'){
            $values=(array)$value;
            foreach($schema['required']??[]as$key)if(!array_key_exists($key,$values))throw new InferenceException('INVALID_MODEL_OUTPUT',$path.'.'.$key.' es obligatorio.');
            foreach($values as$key=>$child){if(!array_key_exists($key,$schema['properties']))throw new InferenceException('INVALID_MODEL_OUTPUT',$path.'.'.$key.' no está permitido.');$this->validate($child,$schema['properties'][$key],$path.'.'.$key,$strictObjects);}
        }
        if($type==='array'){
            if(count($value)<($schema['minItems']??0)||count($value)>($schema['maxItems']??10000))throw new InferenceException('INVALID_MODEL_OUTPUT',$path.' tiene tamaño inválido.');
            foreach($value as$i=>$child)$this->validate($child,$schema['items'],$path.'['.$i.']',$strictObjects);
        }
        if($type==='string'&&(mb_strlen($value)<($schema['minLength']??0)||mb_strlen($value)>($schema['maxLength']??1048576)))throw new InferenceException('INVALID_MODEL_OUTPUT',$path.' tiene longitud inválida.');
        if(in_array($type,['number','integer'],true)&&($value<($schema['minimum']??-INF)||$value>($schema['maximum']??INF)))throw new InferenceException('INVALID_MODEL_OUTPUT',$path.' está fuera de rango.');
        if(isset($schema['enum'])&&!in_array($value,$schema['enum'],true))throw new InferenceException('INVALID_MODEL_OUTPUT',$path.' no pertenece al conjunto permitido.');
    }
    /** Preserve JSON object/array distinction for provider requests after PHP associative decoding. */
    public function wire(array $schema):array
    {
        if(isset($schema['properties'])){$properties=[];foreach($schema['properties']as$key=>$child)$properties[$key]=$this->wire($child);$schema['properties']=(object)$properties;}
        if(isset($schema['items']))$schema['items']=$this->wire($schema['items']);
        if(isset($schema['anyOf']))$schema['anyOf']=array_map(fn($child)=>$this->wire($child),$schema['anyOf']);return$schema;
    }
}
