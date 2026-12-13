<?php
declare(strict_types=1);

namespace RunDef\Integration;

use DOMDocument;
use RunDef\Knowledge\DefinitionReader;
use RuntimeException;
use XSLTProcessor;

final class TransformationEngine
{
    private $definitions;
    public function __construct(DefinitionReader$definitions){$this->definitions=$definitions;}
    public function execute($definition,$input,array$context=[])
    {
        if(!$definition)return$input;if(is_string($definition))$definition=$this->definitions->require($definition,'TRANSFORMATION')['payload'];$kind=strtoupper((string)($definition['kind']??'MAPPING'));
        if($kind==='IDENTITY')return$input;if($kind==='XSLT')return$this->xslt((string)$input,(string)($definition['stylesheet']??''));if($kind==='TEMPLATE')return$this->template($definition['template']??[],$input,$context);
        if($kind!=='MAPPING')throw new RuntimeException("Transformación no soportada: {$kind}");$source=['input'=>$input,'context'=>$context];$output=[];foreach($definition['mappings']??[]as$mapping){$value=$this->read($source,(string)($mapping['source']??''));if(($value===null||$value==='')&&array_key_exists('default',$mapping))$value=$mapping['default'];if(isset($mapping['cast']))$value=$this->cast($value,$mapping['cast']);$this->write($output,(string)$mapping['target'],$value);}return$output;
    }
    private function template($node,$input,array$context){if(is_array($node)){if(array_key_exists('$source',$node))return$this->read(['input'=>$input,'context'=>$context],(string)$node['$source']);$result=[];foreach($node as$key=>$value)$result[$key]=$this->template($value,$input,$context);return$result;}if(is_string($node))return preg_replace_callback('/\{\{\s*([^}]+)\s*\}\}/',fn($match)=>(string)$this->read(['input'=>$input,'context'=>$context],trim($match[1])),$node);return$node;}
    private function xslt(string$xml,string$stylesheet):string{$document=new DOMDocument();$style=new DOMDocument();libxml_use_internal_errors(true);if(!$document->loadXML($xml,LIBXML_NONET)||!$style->loadXML($stylesheet,LIBXML_NONET))throw new RuntimeException('XML o XSLT inválido.');$processor=new XSLTProcessor();$processor->importStylesheet($style);$result=$processor->transformToXML($document);if($result===false)throw new RuntimeException('Falló la transformación XSLT.');return$result;}
    private function read($source,string$path){$path=preg_replace('/^\$\.?/','',$path);if($path==='')return$source;foreach(explode('.',$path)as$part){if(is_array($source)&&array_key_exists($part,$source))$source=$source[$part];else return null;}return$source;}
    private function write(array&$target,string$path,$value):void{$parts=array_values(array_filter(explode('.',$path),'strlen'));if(!$parts)throw new RuntimeException('El target del mapping está vacío.');$cursor=&$target;while(count($parts)>1){$key=array_shift($parts);if(!isset($cursor[$key])||!is_array($cursor[$key]))$cursor[$key]=[];$cursor=&$cursor[$key];}$cursor[array_shift($parts)]=$value;}
    private function cast($value,string$type){switch(strtoupper($type)){case'STRING':return(string)$value;case'INTEGER':return(int)$value;case'DECIMAL':case'NUMBER':return(float)$value;case'BOOLEAN':return filter_var($value,FILTER_VALIDATE_BOOLEAN);case'ARRAY':return(array)$value;default:return$value;}}
}
