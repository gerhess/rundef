<?php
declare(strict_types=1);
namespace RunDef\AI\Build;

use RunDef\Knowledge\DefinitionSnapshot;
use RunDef\Knowledge\DefinitionReader;
use RunDef\Knowledge\Compiler;
use RunDef\Knowledge\DefinitionContractValidator;
use RunDef\Core\Database\Database;
use RunDef\Runtime\RuntimeFactory;
use RunDef\Support\Uuid;
use RuntimeException;

/** Candidate changes are domain metadata only. Evaluation/control definitions are protected. */
final class BundlePolicy
{
    public const TYPES=['ENTITY','VIEW','FUNCTION','RULE','QUERY','PROCESS','EVENT'];
    public const VIEW_TYPES=['grid','kpi','chart','card','button','view-header','text','divider','container','select','row','column','tabs','tab','accordion','field','entity-suggest','entity-selector','image','menu','region','block'];
    public const STEPS=['START','END','RETURN','SET_VARIABLE','EXPRESSION','CONDITION','LOOP','WHILE','THROW','TRY','EXECUTE_PROCESS','CREATE_ENTITY','UPDATE_ENTITY','DELETE_ENTITY','FUNCTION','EVALUATE_RULE','QUERY'];
    public function __construct(private Database $db){}
    public static function json($value):string{return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR);}
    public static function digest($value):string{return hash('sha256',self::json($value));}
    public static function sourceDigest(DefinitionReader $reader):string
    {
        $items=$reader->list();foreach($items as&$item){unset($item['qualified_code'],$item['created_at'],$item['updated_at'],$item['application_id']);$item['status']='PUBLISHED';}unset($item);
        return(new DefinitionSnapshot('source',$items))->digest();
    }
    public function candidate(DefinitionSnapshot $base,array $patch):DefinitionSnapshot
    {
        if(!$patch||!array_is_list($patch)||count($patch)>24||strlen(self::json($patch))>524288)throw new RuntimeException('El bundle admite 1..24 definiciones y hasta 512 KiB.');
        $items=[];foreach($base->list()as$definition)$items[$definition['qualified_code']]=$definition;$seen=[];
        foreach($patch as$definition){
            if(!is_array($definition)||array_diff(array_keys($definition),['namespace','code','type','name','description','payload_json']))throw new RuntimeException('Propiedades no permitidas en candidato.');
            foreach(['namespace','code']as$key)if(!is_string($definition[$key]??null)||strlen($definition[$key])>120||!preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)*$/',$definition[$key]))throw new RuntimeException('Namespace/código inválido en candidato.');
            if(!is_string($definition['name']??null)||trim($definition['name'])===''||mb_strlen($definition['name'])>180||!in_array($definition['type']??'',self::TYPES,true))throw new RuntimeException('Tipo o nombre no permitido en candidato.');
            $ref=$definition['namespace'].'.'.$definition['code'];if(isset($seen[$ref]))throw new RuntimeException('Referencia repetida en bundle.');$seen[$ref]=true;
            $existing=$items[$ref]??null;
            if($existing&&(!in_array($existing['type'],self::TYPES,true)||$existing['type']!==$definition['type']))throw new RuntimeException('El candidato no puede reemplazar control, pruebas, agentes ni modelos.');
            if(!is_string($definition['payload_json']??null))throw new RuntimeException('payload_json debe ser texto JSON.');
            $payload=json_decode($definition['payload_json'],true,64,JSON_THROW_ON_ERROR);if(!is_array($payload)||array_is_list($payload))throw new RuntimeException('Payload de definición debe ser objeto.');
            if($definition['type']==='PROCESS'&&(($payload['execution_mode']??'SYNC')!=='SYNC'||isset($payload['ai_budget'])))throw new RuntimeException('El bundle no puede introducir procesos inteligentes o presupuestos.');
            if($existing&&$existing['type']==='PROCESS'&&(strtoupper($existing['payload']['execution_mode']??'SYNC')!=='SYNC'||isset($existing['payload']['ai_budget'])))throw new RuntimeException('No se puede modificar el proceso de control desde un bundle.');
            $new=['id'=>$existing['id']??Uuid::v4(),'application_id'=>$base->manifest()['application_id'],'namespace'=>$definition['namespace'],'code'=>$definition['code'],'type'=>$definition['type'],'name'=>$definition['name'],'description'=>$definition['description']??'',
                'current_version'=>$existing['current_version']??1,'status'=>'PUBLISHED','payload'=>$payload];
            if($existing&&$definition['type']==='ENTITY')$this->compatibleEntity($existing['payload'],$payload);
            $items[$ref]=$new;
        }
        $snapshot=new DefinitionSnapshot($base->manifest()['application_id'],array_values($items));$this->validate($snapshot);
        foreach(array_keys($seen)as$ref)$this->safe($snapshot->require($ref),$snapshot,[],0);
        return$snapshot;
    }
    public function validate(DefinitionSnapshot $snapshot):void
    {
        $compiler=new Compiler($snapshot,$this->db);$engines=RuntimeFactory::engines($this->db,$snapshot);$contracts=new DefinitionContractValidator($engines['processes']->catalog(),$engines['expressions']->catalog(),$snapshot);
        foreach($snapshot->list()as$definition){$contracts->validate($definition);$result=$compiler->validate($definition);if(!$result['valid'])throw new RuntimeException($definition['qualified_code'].': '.implode(' ',$result['errors']));foreach($result['warnings']as$warning)if(str_starts_with($warning,'Referencia aún no resuelta:'))throw new RuntimeException($warning);
            if($definition['type']==='QUERY')$snapshot->require((string)($definition['payload']['source']??''),'ENTITY');if($definition['type']==='EVENT')foreach($definition['payload']['handlers']??[]as$ref)$snapshot->require($ref,'PROCESS');}
    }
    public function safe(array $definition,DefinitionReader $reader,array $stack=[],int $depth=0):void
    {
        if($depth>12||isset($stack[$definition['id']]))throw new RuntimeException('Dependencia recursiva o demasiado profunda para evaluación aislada.');
        if(!in_array($definition['type'],self::TYPES,true))throw new RuntimeException('Definición de control no ejecutable en sandbox.');$stack[$definition['id']]=true;
        if($definition['type']==='PROCESS'){
            if(strtoupper($definition['payload']['execution_mode']??'SYNC')!=='SYNC')throw new RuntimeException('El candidato aislado no ejecuta procesos durables.');
            $this->steps($definition['payload']['steps']??[],$reader,$stack,$depth+1);
        }
        $nodes=0;$this->bound($definition['payload'],$nodes);
        if($definition['type']==='FUNCTION'&&!empty($definition['payload']['cacheable']))throw new RuntimeException('Las funciones cacheables requieren evaluación específica fuera de este sandbox.');
        if($definition['type']==='VIEW')$this->view($definition['payload']);
        if($definition['type']==='FUNCTION')$this->expression($definition['payload']['expression']??null);
        if($definition['type']==='RULE')foreach(['when','then','else']as$key)$this->expression($definition['payload'][$key]??null);
        if($definition['type']==='QUERY')$this->expression($definition['payload']['filter']??null);
        $walk=function($node)use(&$walk,$reader,$stack,$depth):void{
            if(!is_array($node))return;
            $references=['FUNCTION_CALL'=>['function','FUNCTION'],'RULE_CALL'=>['rule','RULE'],'QUERY_CALL'=>['query','QUERY']];$type=strtoupper((string)($node['type']??''));
            if(isset($references[$type])){[$key,$kind]=$references[$type];$this->safe($reader->require((string)($node[$key]??''),$kind),$reader,$stack,$depth+1);}
            if($type==='CONSTANT')return;foreach($node as$child)$walk($child);
        };$walk($definition['payload']);
        if($definition['type']==='ENTITY')foreach($definition['payload']['behaviors']??[]as$behavior){if(isset($behavior['enabled'])&&!$behavior['enabled'])continue;foreach(['process'=>'PROCESS','rule'=>'RULE']as$field=>$type)if(!empty($behavior[$field]))$this->safe($reader->require($behavior[$field],$type),$reader,$stack,$depth+1);}
        if($definition['type']==='QUERY')$this->safe($reader->require($definition['payload']['source'],'ENTITY'),$reader,$stack,$depth+1);
        if($definition['type']==='EVENT')foreach($definition['payload']['handlers']??[]as$handler)$this->safe($reader->require($handler,'PROCESS'),$reader,$stack,$depth+1);
    }
    public function steps(array $steps,DefinitionReader $reader,array $stack=[],int $depth=0):void
    {
        if($depth>20||count($steps)>100)throw new RuntimeException('Pasos demasiado complejos para sandbox.');
        foreach($steps as$step){if(!is_array($step)||!in_array(strtoupper($step['type']??''),self::STEPS,true))throw new RuntimeException('Acción externa o de control prohibida en sandbox.');
            if(strtoupper($step['type'])==='WHILE'&&(!is_int($step['max_iterations']??null)||$step['max_iterations']<1||$step['max_iterations']>1000||!is_array($step['steps']??null)||!array_key_exists('condition',$step)))throw new RuntimeException('WHILE requiere condición, pasos y max_iterations entre 1 y 1000.');
            foreach(['condition','expression','collection','value','id','message']as$key)if(isset($step[$key]))$this->expression($step[$key]);
            foreach(['arguments','parameters','inputs','data']as$key)foreach($step[$key]??[]as$value)$this->expression($value);
            foreach(['steps','then_steps','else_steps','catch_steps']as$key)if(isset($step[$key]))$this->steps($step[$key],$reader,$stack,$depth+1);
            foreach(['process'=>'PROCESS','entity'=>'ENTITY','function'=>'FUNCTION','rule'=>'RULE','query'=>'QUERY']as$key=>$type)if(isset($step[$key]))$this->safe($reader->require($step[$key],$type),$reader,$stack,$depth+1);
        }
    }
    public function bound($value,int &$nodes,int $depth=0):void
    {
        if(++$nodes>8000||$depth>32)throw new RuntimeException('Complejidad de datos excedida en sandbox.');
        if(is_string($value)&&strlen($value)>65536)throw new RuntimeException('Valor demasiado grande para sandbox.');
        if(is_array($value)){if(array_is_list($value)&&count($value)>200)throw new RuntimeException('Colección demasiado grande para sandbox.');foreach($value as$child)$this->bound($child,$nodes,$depth+1);}
    }
    public function expression($node):void
    {
        if(!is_array($node)||!isset($node['type']))return;
        if(!in_array($node['type'],['CONSTANT','VARIABLE','REFERENCE','LOGICAL','COMPARISON','ARITHMETIC','CONDITIONAL','FUNCTION_CALL','RULE_CALL','QUERY_CALL','COLLECTION_OPERATION'],true))throw new RuntimeException('Expresión no habilitada para sandbox.');
        if($node['type']==='COLLECTION_OPERATION'&&!in_array(strtoupper($node['operator']??'COUNT'),['COUNT','FIRST','LAST'],true))throw new RuntimeException('Operación de colección no habilitada para sandbox.');
        if($node['type']==='CONSTANT')return;
        foreach($node as$key=>$child){if($key==='type')continue;if(is_array($child)){if(isset($child['type']))$this->expression($child);else foreach($child as$item)$this->expression($item);}}
    }
    private function view(array $payload):void
    {
        $walk=function($node)use(&$walk):void{
            if(!is_array($node))return;
            if(isset($node['type'])&&is_string($node['type'])&&!in_array($node['type'],array_merge(self::VIEW_TYPES,['CONSTANT','VARIABLE','REFERENCE','LOGICAL','COMPARISON','ARITHMETIC','CONDITIONAL','FUNCTION_CALL','RULE_CALL','QUERY_CALL','COLLECTION_OPERATION','execute_process','process','execute_rule','rule','execute_function','function','query','navigate','navigation','message','refresh','set','set_value','set_variable']),true))throw new RuntimeException('Componente o acción visual fuera del subconjunto revisado.');
            foreach($node as$key=>$value){
                if(in_array($key,['html','script','javascript','on_load','auto_run'],true))throw new RuntimeException('Vista con contenido activo o ejecución automática no habilitada.');
                if($key==='src'&&is_string($value)&&!preg_match('#^(?:/?public/)?assets/[a-zA-Z0-9_./-]+\.(?:png|jpe?g|gif|webp|avif)$#i',$value))throw new RuntimeException('Las imágenes requieren un recurso estático local revisado.');
                if(is_string($value)&&preg_match('/url\s*\(/i',$value))throw new RuntimeException('Recursos CSS externos no habilitados.');
                if(in_array($key,['src','href','url'],true)&&is_string($value)&&(preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/',$value)||str_starts_with($value,'//')||str_contains($value,'..')))throw new RuntimeException('Recursos externos de vista requieren revisión específica.');
                if(is_array($value))$walk($value);
            }
        };$walk($payload);
    }
    private function compatibleEntity(array $before,array $after):void
    {
        $new=array_column($after['attributes']??[],null,'code');$old=array_column($before['attributes']??[],null,'code');
        foreach($old as$code=>$attribute){if(!isset($new[$code])||strtoupper($new[$code]['data_type'])!==strtoupper($attribute['data_type'])||(!empty($new[$code]['required'])&&empty($attribute['required']))||(!empty($new[$code]['length'])&&(!isset($attribute['length'])||$new[$code]['length']<$attribute['length'])))throw new RuntimeException('Cambio de entidad requiere migración de datos revisada.');}
        foreach($old as$code=>$attribute)if(strtoupper($attribute['data_type'])==='ENUM'&&array_diff($attribute['options']??[],$new[$code]['options']??[]))throw new RuntimeException('Eliminar opciones de un enum requiere revisión de datos.');
        foreach($new as$code=>$attribute)if(!isset($old[$code])&&!empty($attribute['required']))throw new RuntimeException('Nuevos atributos obligatorios requieren migración de datos.');
        if(($before['relations']??[])!==($after['relations']??[]))throw new RuntimeException('Cambios de relaciones existentes requieren revisión de datos.');
    }
}
