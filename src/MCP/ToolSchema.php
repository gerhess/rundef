<?php
declare(strict_types=1);
namespace RunDef\MCP;

/** Bounded JSON Schema subset for remote contracts. Unsupported keywords fail closed. */
final class ToolSchema
{
    public function check($schema,int $depth=0):void
    {
        if($depth>16 || !is_object($schema))throw new \RuntimeException('Esquema MCP inválido o demasiado profundo.');
        $keys=array_keys(get_object_vars($schema));
        if(array_diff($keys,['type','properties','required','additionalProperties','items','enum','description','title','$schema','minimum','maximum','minLength','maxLength','minItems','maxItems']))throw new \RuntimeException('Restricción JSON Schema MCP no soportada.');
        foreach(['title','description','$schema']as$key)if(property_exists($schema,$key)&&!is_string($schema->$key))throw new \RuntimeException('Anotación de esquema MCP inválida.');
        if(isset($schema->{'$schema'}) && $schema->{'$schema'}!=='https://json-schema.org/draft/2020-12/schema')throw new \RuntimeException('Dialect JSON Schema MCP no soportado.');
        $type=$schema->type??null;if(!in_array($type,['object','array','string','integer','number','boolean','null'],true))throw new \RuntimeException('Tipo de esquema MCP no soportado.');
        if($type==='object'){
            if(property_exists($schema,'properties')&&!is_object($schema->properties))throw new \RuntimeException('properties MCP debe ser objeto.');
            if(property_exists($schema,'additionalProperties')&&!is_bool($schema->additionalProperties))throw new \RuntimeException('additionalProperties MCP debe ser booleano.');
            $required=property_exists($schema,'required')?$schema->required:[];if(!is_array($required)||!array_is_list($required)||array_filter($required,static fn($x)=>!is_string($x)))throw new \RuntimeException('required MCP inválido.');
            foreach((array)($schema->properties??(object)[])as$child)$this->check($child,$depth+1);
        }elseif(property_exists($schema,'properties')||property_exists($schema,'required')||property_exists($schema,'additionalProperties'))throw new \RuntimeException('Restricción de objeto aplicada a otro tipo.');
        if($type==='array')$this->check($schema->items??null,$depth+1);
        elseif(property_exists($schema,'items'))throw new \RuntimeException('items fuera de array.');
        foreach(['minLength','maxLength','minItems','maxItems','minimum','maximum']as$key)if(property_exists($schema,$key)){
            if(!is_int($schema->$key)&&!is_float($schema->$key))throw new \RuntimeException('Límite MCP inválido.');
            if(in_array($key,['minLength','maxLength'],true)&&$type!=='string'||in_array($key,['minItems','maxItems'],true)&&$type!=='array'||in_array($key,['minimum','maximum'],true)&&!in_array($type,['number','integer'],true))throw new \RuntimeException('Límite MCP incompatible con tipo.');
            if(!in_array($key,['minimum','maximum'],true)&&(!is_int($schema->$key)||$schema->$key<0))throw new \RuntimeException('Longitud MCP inválida.');
        }
        if(property_exists($schema,'enum')&&(!is_array($schema->enum)||!array_is_list($schema->enum)||!$schema->enum))throw new \RuntimeException('enum MCP inválido.');
    }
    public function validate($value,object $schema,int $depth=0):void
    {
        if($depth>24)throw new \RuntimeException('Datos MCP demasiado profundos.');
        $valid=match($schema->type){'object'=>is_object($value),'array'=>is_array($value)&&array_is_list($value),'string'=>is_string($value),'integer'=>is_int($value),'number'=>is_int($value)||is_float($value),'boolean'=>is_bool($value),'null'=>$value===null};
        if(!$valid)throw new \RuntimeException('Dato MCP no cumple el tipo esperado.');
        if($schema->type==='object'){
            foreach($schema->required??[]as$key)if(!property_exists($value,$key))throw new \RuntimeException('Falta un campo MCP requerido.');
            foreach(get_object_vars($value)as$key=>$child){if(property_exists($schema->properties??(object)[],$key))$this->validate($child,$schema->properties->$key,$depth+1);elseif(($schema->additionalProperties??true)===false)throw new \RuntimeException('Campo MCP adicional no permitido.');}
        }
        if($schema->type==='array'){
            if(count($value)<($schema->minItems??0)||count($value)>($schema->maxItems??1000))throw new \RuntimeException('Colección MCP fuera de límites.');
            foreach($value as$child)$this->validate($child,$schema->items,$depth+1);
        }
        if($schema->type==='string'&&(mb_strlen($value)<($schema->minLength??0)||mb_strlen($value)>($schema->maxLength??65536)))throw new \RuntimeException('Texto MCP fuera de límites.');
        if(in_array($schema->type,['number','integer'],true)&&($value<($schema->minimum??-INF)||$value>($schema->maximum??INF)))throw new \RuntimeException('Número MCP fuera de límites.');
        if(isset($schema->enum)&&!array_filter($schema->enum,static fn($x)=>ServerMetadata::json($x)===ServerMetadata::json($value)))throw new \RuntimeException('Valor MCP no pertenece a enum.');
    }
    public static function value($value,array $schema)
    {
        if(($schema['type']??null)==='object'){if(!is_object($value)&&(!is_array($value)||($value!==[]&&array_is_list($value))))return$value;$out=new \stdClass();foreach((array)$value as$key=>$child)$out->$key=isset($schema['properties'][$key])?self::value($child,$schema['properties'][$key]):$child;return$out;}
        if(($schema['type']??null)==='array'&&is_array($value))return array_map(static fn($child)=>self::value($child,$schema['items']),$value);
        return$value;
    }
}
