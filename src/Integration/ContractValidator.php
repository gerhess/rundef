<?php
declare(strict_types=1);

namespace RunDef\Integration;

use DOMDocument;
use RuntimeException;

final class ContractValidator
{
    public function validate($value,array$contract,string$raw=''):void
    {
        $kind=strtoupper((string)($contract['kind']??'JSON_SCHEMA'));if($kind==='XSD'){$this->validateXsd($raw,$contract);return;}if($kind==='NONE')return;$errors=[];$this->validateNode($value,$contract['schema']??$contract,'$',$errors);if($errors)throw new RuntimeException('Contrato inválido: '.implode(' ',$errors));
    }
    private function validateNode($value,array$schema,string$path,array&$errors):void
    {
        $type=strtolower((string)($schema['type']??''));$valid=['object'=>is_array($value)&&!$this->isList($value),'array'=>is_array($value),'string'=>is_string($value),'number'=>is_int($value)||is_float($value),'integer'=>is_int($value),'boolean'=>is_bool($value),'null'=>$value===null];if($type!==''&&isset($valid[$type])&&!$valid[$type]){$errors[]="{$path} debe ser {$type}.";return;}
        if(is_array($value)&&!$this->isList($value)){foreach($schema['required']??[]as$key)if(!array_key_exists($key,$value))$errors[]="{$path}.{$key} es obligatorio.";foreach($schema['properties']??[]as$key=>$child)if(array_key_exists($key,$value))$this->validateNode($value[$key],$child,"{$path}.{$key}",$errors);if(($schema['additionalProperties']??true)===false)foreach(array_diff(array_keys($value),array_keys($schema['properties']??[]))as$key)$errors[]="{$path}.{$key} no está permitido.";}
        if(is_array($value)&&$this->isList($value)&&isset($schema['items']))foreach($value as$index=>$item)$this->validateNode($item,$schema['items'],"{$path}[{$index}]",$errors);
        if(isset($schema['enum'])&&!in_array($value,$schema['enum'],true))$errors[]="{$path} no pertenece al conjunto permitido.";
    }
    private function validateXsd(string$raw,array$contract):void
    {
        if($raw==='')throw new RuntimeException('No hay XML para validar.');$xsd=$contract['xsd']??'';if($xsd==='')throw new RuntimeException('El contrato XSD no contiene un esquema.');$document=new DOMDocument();libxml_use_internal_errors(true);if(!$document->loadXML($raw,LIBXML_NONET))throw new RuntimeException('XML inválido.');$ok=strpos(ltrim($xsd),'<')===0?$document->schemaValidateSource($xsd):$document->schemaValidate($xsd);if(!$ok){$messages=array_map(fn($error)=>trim($error->message),libxml_get_errors());throw new RuntimeException('Contrato XSD inválido: '.implode(' ',$messages));}
    }
    private function isList(array$value):bool{return$value===[]||array_keys($value)===range(0,count($value)-1);}
}
