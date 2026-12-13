<?php
declare(strict_types=1);

namespace RunDef\Knowledge;

use RunDef\Core\Database\Database;
use RunDef\Support\Uuid;

final class Compiler
{
    public const ATTRIBUTE_TYPES=['STRING','INTEGER','DECIMAL','MONEY','BOOLEAN','DATE','DATETIME','ENUM','ENTITYREFERENCE','COLLECTION','JSON','OBJECT'];
    private $architecturePolicy;
    private $repo;
    private $db;
    private $knownTypes = ['ENTITY','FUNCTION','RULE','QUERY','PROCESS','EVENT','VIEW','METRIC','VISUALIZATION','DASHBOARD','APP_CONTEXT','CONNECTOR','TRANSFORMATION','CONTRACT','API_ENDPOINT','AUTH_PROFILE','ROLE','PERMISSION','THEME','SKIN','CAPABILITY','TEST','LLM_MODEL','AGENT','SKILL','EXPERIMENT','MCP_SERVER','MCP_TOOL'];

    public function __construct(DefinitionReader $repo, Database $db, string $architecturePolicy='COMPATIBILITY') { $this->repo=$repo; $this->db=$db; $this->architecturePolicy=strtoupper($architecturePolicy); }

    public function validate(array $definition): array
    {
        $errors=[]; $warnings=[];
        if (!in_array(strtoupper($definition['type'] ?? ''), $this->knownTypes, true)) $errors[]='Tipo de definición no soportado.';
        if (empty($definition['payload']) || !is_array($definition['payload'])) $errors[]='El payload debe ser un objeto no vacío.';
        if (($definition['type'] ?? '') === 'ENTITY') {$this->validateEntity($definition['payload']['attributes'] ?? [], $errors);$this->validateRelations($definition['payload']['relations'] ?? [],$errors);$this->validateBehaviors($definition['payload']['behaviors'] ?? [],$definition['payload']['attributes'] ?? [],$errors);}
        $type=strtoupper((string)($definition['type']??''));$payload=$definition['payload']??[];
        if($type==='EXPERIMENT') { try {\RunDef\Runtime\Experiments\ExperimentMetadata::validate($payload);} catch(\RuntimeException $error) {$errors[]=$error->getMessage();} }
        if($type==='SKILL') { try {\RunDef\AI\Skills\SkillDefinition::validate($payload);} catch(\RuntimeException $error) {$errors[]=$error->getMessage();} }
        if($type==='APP_CONTEXT') {
            try {ApplicationContextDefinition::validate($payload,$this->repo);} catch(\RuntimeException $error) {$errors[]=$error->getMessage();}
            foreach($this->repo->list('APP_CONTEXT')as$existing)if(($existing['namespace']??null)!==($definition['namespace']??null)||($existing['code']??null)!==($definition['code']??null)){$errors[]='La aplicación admite una sola definición APP_CONTEXT.';break;}
        }
        if($type==='TEST' && array_key_exists('improvement',$payload)) { try {\RunDef\AI\Improvement\ImprovementPolicy::validate($payload,$this->db);} catch(\RuntimeException $error) {$errors[]=$error->getMessage();} }
        if ($type==='MCP_TOOL') { try {\RunDef\MCP\ToolMetadata::validate($payload);} catch(\RuntimeException $error) {$errors[]=$error->getMessage();} }
        if ($type==='MCP_SERVER') { try {\RunDef\MCP\ServerMetadata::validate($payload);} catch(\RuntimeException $error) {$errors[]=$error->getMessage();} }
        if (in_array($type,['LLM_MODEL','AGENT'],true)) { try {(new \RunDef\AI\Runtime\InferenceMetadata())->validate($type,$payload);} catch(\Throwable $error) {$errors[]=$error->getMessage();} }
        if ($type === 'PROCESS' && isset($payload['ai_budget'])) { try {(new \RunDef\AI\Runtime\InferenceMetadata())->budget($payload['ai_budget']);} catch(\Throwable $error) {$errors[]=$error->getMessage();} }
        if ($type === 'VIEW') {$this->validateView($payload,$errors);$this->validateViewReferences($payload['components']??[],$errors);}
        if ($this->architecturePolicy==='STRICT'&&in_array($type,['RULE','FUNCTION','PROCESS'],true)&&empty($payload['responsibility'])) $errors[]="{$type}: la política estricta requiere declarar responsibility.";
        if ($type === 'API_ENDPOINT') $this->validateApiEndpoint($payload,$errors);
        if (in_array($type,['RULE','FUNCTION','PROCESS'],true)) $this->validateResponsibility($type,$payload,$errors,$warnings);
        if (!empty($payload['extends'])||!empty($definition['extends'])) $this->validateExtension(['type'=>$type,'payload'=>$payload,'extends'=>$definition['extends']??$payload['extends']??null],$errors,$warnings);
        if (!empty($payload['responsibility'])) $this->validateResponsibilityContract($type,$payload['responsibility'],$errors);
        if ($type === 'CONNECTOR') $this->validateConnector($payload,$errors);
        if ($type === 'AUTH_PROFILE') $this->validateAuthProfile($payload,$errors);
        if ($type === 'CONTRACT') $this->validateContract($payload,$errors);
        if ($type === 'TRANSFORMATION') $this->validateTransformation($payload,$errors);
        $references=[]; $this->collectReferences($payload, $references);
        if($type==='MCP_TOOL' && is_string($payload['server']??null))$references[]=$payload['server'];
        foreach (array_unique($references) as $ref) if (!$this->repo->find($ref)) $warnings[]="Referencia aún no resuelta: {$ref}";
        return ['valid'=>count($errors)===0,'errors'=>$errors,'warnings'=>$warnings,'references'=>array_values(array_unique($references))];
    }

    public function compile(array $definition, bool $publish = false): array
    {
        if ($publish && !($this->repo instanceof DefinitionRepository)) throw new \RuntimeException('No se puede modificar un snapshot.');
        $validation=$this->validate($definition);
        if (!$validation['valid']) return $validation + ['ir'=>null];
        $version=(int)$definition['current_version'];
        if ($publish) $version++;
        $ir=['definition_id'=>$definition['id'],'qualified_code'=>$definition['namespace'].'.'.$definition['code'],'type'=>$definition['type'],'version'=>$version,'compiled_at'=>date(DATE_ATOM),'body'=>$definition['payload']];
        if ($publish) {
            $now=date('Y-m-d H:i:s');
            $this->db->transaction(function() use($definition,$version,$ir,$validation,$now){
                $this->db->fetchOne('SELECT id FROM applications WHERE id=(SELECT application_id FROM definitions WHERE id=:id) FOR SHARE', ['id'=>$definition['id']]);
                $this->db->execute('INSERT INTO definition_versions(id,definition_id,version,status,source_json,runtime_ir_json,validation_json,created_at) VALUES(:id,:definition,:version,\'PUBLISHED\',:source,:ir,:validation,:now)',[
                    'id'=>Uuid::v4(),'definition'=>$definition['id'],'version'=>$version,'source'=>json_encode($definition['payload']),'ir'=>json_encode($ir),'validation'=>json_encode($validation),'now'=>$now]);
                $this->db->execute("UPDATE definitions SET current_version=:version,status='PUBLISHED',updated_at=:now WHERE id=:id",['version'=>$version,'now'=>$now,'id'=>$definition['id']]);
                $this->db->execute('DELETE FROM definition_dependencies WHERE definition_id=:id',['id'=>$definition['id']]);
                foreach($validation['references'] as $ref){$target=$this->repo->find($ref);if($target)$this->db->execute('INSERT IGNORE INTO definition_dependencies(definition_id,depends_on_id,dependency_type) VALUES(:source,:target,\'REFERENCE\')',['source'=>$definition['id'],'target'=>$target['id']]);}
            });
        }
        return $validation + ['ir'=>$ir];
    }

    private function validateResponsibility(string $type,array $payload,array &$errors,array &$warnings):void
    {
        $responsibility=$payload['responsibility']??null;
        if ($responsibility===null) return;
        if (!is_array($responsibility)) {$errors[]="{$type}: responsibility debe ser un objeto.";return;}
        $kind=strtoupper((string)($responsibility['kind']??$responsibility['concern']??''));
        $allowed=['VALIDATE','CALCULATE','ORCHESTRATION','COMPOSITE_DECISION','PRESENT'];
        if ($kind!==''&&!in_array($kind,$allowed,true)) $errors[]="{$type}: tipo de responsabilidad no soportado {$kind}.";
        $concerns=$responsibility['concerns']??(isset($responsibility['concern'])?[$responsibility['concern']]:[]);
        if (!is_array($concerns)) $errors[]="{$type}: concerns debe ser una colección.";
        if ($type!=='PROCESS'&&$kind!=='COMPOSITE_DECISION'&&count(array_unique(array_filter($concerns)))>1) $errors[]="{$type}: una definición no orquestadora no puede mezclar responsabilidades.";
        if ($type==='RULE'&&in_array($kind,['ORCHESTRATION','PRESENT'],true)) $errors[]='RULE: una regla debe validar o decidir, no orquestar ni presentar.';
        if ($type==='FUNCTION'&&in_array($kind,['ORCHESTRATION','PRESENT','VALIDATE'],true)) $errors[]='FUNCTION: una función debe calcular y no orquestar, presentar o mutar datos.';
        if ($type==='PROCESS'&&$kind!==''&&$kind!=='ORCHESTRATION'&&$kind!=='COMPOSITE_DECISION') $warnings[]='PROCESS: se recomienda declarar kind=ORCHESTRATION o COMPOSITE_DECISION.';
    }

    private function validateResponsibilityContract(string $type,$responsibility,array &$errors):void
    {
        if (!is_array($responsibility)) return;
        if (isset($responsibility['domain'])&&!preg_match('/^[A-Z][A-Z0-9_.-]*$/',(string)$responsibility['domain'])) $errors[]="{$type}: domain debe usar un identificador de arquitectura en mayúsculas.";
        if (isset($responsibility['concern'])&&!preg_match('/^[A-Z][A-Z0-9_.-]*$/',(string)$responsibility['concern'])) $errors[]="{$type}: concern debe usar un identificador de arquitectura en mayúsculas.";
        if (isset($responsibility['concerns'])) foreach ((array)$responsibility['concerns'] as $concern) if (!preg_match('/^[A-Z][A-Z0-9_.-]*$/',(string)$concern)) $errors[]="{$type}: concern inválido {$concern}.";
    }

    private function validateExtension(array $definition,array &$errors,array &$warnings):void
    {
        $base=(string)$definition['extends'];$target=$this->repo->find($base);
        if (!$target) {$errors[]="Extensión: definición base inexistente {$base}.";return;}
        if (($target['type']??null)!==($definition['type']??null)) $errors[]='Extensión: la definición derivada y la base deben tener el mismo tipo.';
        $override=$definition['payload']['override']??[];
        if ($override!==[]&&!is_array($override)) $errors[]='Extensión: override debe ser un objeto.';
        $allowed=$target['payload']['override_allowed']??[];
        foreach (array_keys((array)$override) as $key) if ($allowed!==[]&&!in_array($key,$allowed,true)) $errors[]="Extensión: la propiedad {$key} no está habilitada por la definición base.";
        $warnings[]="Extensión resuelta sobre {$base}.";
    }

    private function collectReferences($node, array &$refs): void
    {
        if (!is_array($node)) return;
        if(($node['type']??null)==='EXPERIMENT_RUN' && is_string($node['experiment']??null))$refs[]=$node['experiment'];
        if(($node['type']??null)==='MCP_CALL' && is_string($node['tool']??null))$refs[]=$node['tool'];
        foreach($node as $key=>$value){
            if(in_array($key,['model_profile','agent','entity','target','function','rule','query','process','view','component','fragment','dialog','reference','metric','event','connector','authentication','request_contract','response_contract','input_transformation','output_transformation','visualization','visible_when','enabled_when','required_when','action','row_click','double_click','on_load','on_change','extends','eligibility_rule','submit_rule','work_item_query','row_process'],true) && is_string($value) && strpos($value,'.')!==false)$refs[]=$value;
            $this->collectReferences($value,$refs);
        }
    }

    private function validateApiEndpoint(array$payload,array&$errors):void
    {
        $scopes=$payload['required_scopes']??[];
        if(!is_array($scopes)||!array_is_list($scopes))$errors[]='API Endpoint: required_scopes debe ser una lista.';
        else foreach($scopes as$scope)if(!is_string($scope)||trim($scope)==='')$errors[]='API Endpoint: scope requerido inválido.';
        $method=strtoupper((string)($payload['method']??'POST'));if(!in_array($method,['GET','POST','PUT','PATCH','DELETE'],true))$errors[]='API Endpoint: método HTTP inválido.';
        if(empty($payload['path'])||substr((string)$payload['path'],0,1)!=='/')$errors[]='API Endpoint: path debe comenzar con /.';
        $formats=array_map('strtoupper',$payload['formats']??[$payload['format']??'JSON']);foreach($formats as$format)if(!in_array($format,['JSON','XML','SOAP','FORM'],true))$errors[]="API Endpoint: formato no soportado {$format}.";
        if(empty($payload['dispatch'])&&empty($payload['operations']))$errors[]='API Endpoint: requiere dispatch u operaciones.';
        foreach(array_merge(isset($payload['dispatch'])?[$payload['dispatch']]:[],$payload['operations']??[])as$dispatch){$target=$dispatch['dispatch']??$dispatch;if(empty($target['reference'])&&empty($target['process'])&&empty($target['event']))$errors[]='API Endpoint: falta referencia de proceso o evento.';}
        $mode=strtoupper((string)($payload['mode']??'SYNC'));if(!in_array($mode,['SYNC','ASYNC'],true))$errors[]='API Endpoint: modo inválido.';
    }
    private function validateConnector(array$payload,array&$errors):void
    {
        $protocol=strtoupper((string)($payload['protocol']??$payload['kind']??''));if(!in_array($protocol,['REST','HTTP','SOAP','SFTP','SCP','FTP','FTPS'],true))$errors[]='Connector: protocolo no soportado.';
        if(in_array($protocol,['REST','HTTP','SOAP'],true)&&empty($payload['base_url']))$errors[]='Connector: falta base_url.';if(in_array($protocol,['SFTP','SCP','FTP','FTPS'],true)&&empty($payload['host']))$errors[]='Connector: falta host.';
        if(empty($payload['operations'])||!is_array($payload['operations']))$errors[]='Connector: requiere operaciones.';else foreach($payload['operations']as$index=>$operation){if(empty($operation['code'])&&empty($operation['name']))$errors[]="Connector: operación {$index} sin código.";if(in_array($protocol,['REST','HTTP'],true)&&empty($operation['path']))$errors[]="Connector: operación {$index} sin path.";}
    }
    private function validateAuthProfile(array$payload,array&$errors):void
    {
        $strategy=strtoupper((string)($payload['strategy']??''));$allowed=['NONE','API_KEY','BEARER','BASIC','HTTP_BASIC','DIGEST','HTTP_DIGEST','OAUTH2','OAUTH2_CLIENT_CREDENTIALS','JWT','HMAC','MTLS','WS_SECURITY','SSH_KEY','PLAIN'];if(!in_array($strategy,$allowed,true))$errors[]='Auth Profile: estrategia no soportada.';
        if($strategy==='API_KEY'&&empty($payload['secret'])&&empty($payload['identity']))$errors[]='Auth Profile API_KEY: falta secret o identity.';if(strpos($strategy,'OAUTH2')===0&&empty($payload['token_url'])&&empty($payload['identity']))$errors[]='Auth Profile OAuth2: falta token_url o identity.';if($strategy==='MTLS'&&(empty($payload['certificate'])||empty($payload['private_key'])))$errors[]='Auth Profile mTLS: faltan certificado o clave privada.';if($strategy==='SSH_KEY'&&empty($payload['private_key']))$errors[]='Auth Profile SSH: falta clave privada.';
    }
    private function validateContract(array$payload,array&$errors):void
    {
        $kind=strtoupper((string)($payload['kind']??'JSON_SCHEMA'));if(!in_array($kind,['JSON_SCHEMA','XSD','NONE'],true))$errors[]='Contract: tipo no soportado.';if($kind==='JSON_SCHEMA'&&empty($payload['schema'])&&empty($payload['type']))$errors[]='Contract JSON Schema: falta schema.';if($kind==='XSD'&&empty($payload['xsd']))$errors[]='Contract XSD: falta el esquema.';
    }
    private function validateTransformation(array$payload,array&$errors):void
    {
        $kind=strtoupper((string)($payload['kind']??'MAPPING'));if(!in_array($kind,['MAPPING','TEMPLATE','XSLT','IDENTITY'],true))$errors[]='Transformation: tipo no soportado.';if($kind==='MAPPING'&&!isset($payload['mappings']))$errors[]='Transformation: faltan mappings.';if($kind==='XSLT'&&empty($payload['stylesheet']))$errors[]='Transformation XSLT: falta stylesheet.';
    }

    private function validateView(array$payload,array&$errors):void
    {
        if(empty($payload['components'])||!is_array($payload['components'])){$errors[]='Una vista requiere componentes.';return;}
        $ids=[];$allowedEvents=['on_mount','on_unmount','on_click','on_change','on_input','on_blur','on_focus','on_submit','on_success','on_error','on_cancel','on_close','on_row_click','on_row_double_click','on_selection_change'];
        $allowedActions=['set','set_value','set_variable','message','refresh','navigate','navigation','emit','emit_event','execute_process','process','execute_rule','rule','execute_function','function','query','open_dialog','mount_component','mount_fragment','unmount_component','unmount_fragment','if'];
        $walk=function(array$components,string$path='components')use(&$walk,&$ids,$allowedEvents,$allowedActions,&$errors){
            foreach($components as$index=>$component){$at=$path.'.'.$index;if(!is_array($component)){$errors[]="{$at}: el componente debe ser un objeto.";continue;}
                $id=(string)($component['id']??'');if($id===''||!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/',$id))$errors[]="{$at}: ID de componente inválido.";elseif(in_array($id,$ids,true))$errors[]="ID de componente repetido: {$id}.";else$ids[]=$id;
                if(empty($component['type']))$errors[]="{$at}: falta el tipo de componente.";
                if(($component['type']??'')==='block'&&empty($component['component'])&&empty($component['view']))$errors[]="{$at}: el bloque requiere una vista reutilizable.";
                foreach(($component['events']??[])as$event=>$configuration){if(!in_array($event,$allowedEvents,true))$errors[]="{$at}: evento no soportado {$event}.";$actions=is_array($configuration)&&array_key_exists('actions',$configuration)?$configuration['actions']:$configuration;if(!is_array($actions)){$errors[]="{$at}.events.{$event}: debe contener acciones.";continue;}foreach($actions as$actionIndex=>$action){$type=strtolower((string)($action['type']??''));if(!in_array($type,$allowedActions,true))$errors[]="{$at}.events.{$event}.{$actionIndex}: acción no soportada.";}}
                if(isset($component['children'])){if(!is_array($component['children']))$errors[]="{$at}.children debe ser una colección.";else$walk($component['children'],$at.'.children');}
            }
        };
        $walk($payload['components']);
    }

    private function validateViewReferences(array$components,array&$errors):void
    {
        $walk=function(array$items)use(&$walk,&$errors):void{
            foreach($items as$component){if(!is_array($component))continue;$type=(string)($component['type']??'');$references=match($type){
                'operation-form'=>['entity'=>'ENTITY','work_item_query'=>'QUERY','process'=>'PROCESS'],
                'query-action-list'=>['query'=>'QUERY','row_process'=>'PROCESS'],
                default=>[],
            };
            foreach($references as$key=>$expected){if(!isset($component[$key])||$component[$key]===''){$errors[]="Componente {$type}: falta la referencia {$key}.";continue;}try{$target=$this->repo->require((string)$component[$key]);if(strtoupper((string)$target['type'])!==$expected)$errors[]="Componente {$type}: {$key} debe referenciar {$expected}.";}catch(\RuntimeException){$errors[]="Componente {$type}: definición {$component[$key]} no encontrada.";}}
            foreach(['eligibility_rule'=>'RULE','submit_rule'=>'RULE']as$key=>$expected)if(!empty($component[$key])){try{$target=$this->repo->require((string)$component[$key]);if(strtoupper((string)$target['type'])!==$expected)$errors[]="Componente {$type}: {$key} debe referenciar {$expected}.";}catch(\RuntimeException){$errors[]="Componente {$type}: definición {$component[$key]} no encontrada.";}}if(isset($component['children'])&&is_array($component['children']))$walk($component['children']);}
        };
        $walk($components);
    }

    private function validateEntity(array $attributes, array &$errors): void
    {
        if (!$attributes) { $errors[]='Una entidad requiere atributos.'; return; }
        $known=self::ATTRIBUTE_TYPES;
        $codes=[];
        foreach($attributes as $index=>$attribute){
            $position=$index+1;$code=(string)($attribute['code']??'');$name=(string)($attribute['name']??'');$type=strtoupper((string)($attribute['data_type']??''));
            if(!preg_match('/^[a-z][a-z0-9_]*$/',$code))$errors[]="Campo {$position}: el código debe comenzar con una letra minúscula y contener solo letras, números o guion bajo.";
            if(in_array($code,$codes,true))$errors[]="Código de campo repetido: {$code}.";
            $codes[]=$code;
            if($name==='')$errors[]="Campo {$position}: falta la etiqueta.";
            if(!in_array($type,$known,true))$errors[]="Campo {$code}: tipo de dato no soportado.";
            if(isset($attribute['length'])&&((int)$attribute['length']<1||(int)$attribute['length']>65535))$errors[]="Campo {$code}: la longitud debe estar entre 1 y 65535.";
            if($type==='ENUM'&&empty($attribute['options']))$errors[]="Campo {$code}: un Enum requiere opciones.";
            if($type==='ENTITYREFERENCE'&&empty($attribute['entity']))$errors[]="Campo {$code}: falta la entidad relacionada.";
        }
    }
    private function validateRelations(array $relations,array&$errors):void
    {
        $codes=[];foreach($relations as$index=>$relation){$position=$index+1;$code=(string)($relation['code']??'');$type=(string)($relation['type']??'');
            if(!preg_match('/^[a-z][a-z0-9_]*$/',$code))$errors[]="Relación {$position}: código inválido.";
            if(in_array($code,$codes,true))$errors[]="Código de relación repetido: {$code}.";$codes[]=$code;
            if(!in_array($type,['1:1','1:N','N:1','N:N'],true))$errors[]="Relación {$code}: cardinalidad inválida.";
            if(empty($relation['target']))$errors[]="Relación {$code}: falta la entidad destino.";
        }
    }
    private function validateBehaviors(array$behaviors,array$attributes,array&$errors):void
    {
        $events=['BEFORE_CREATE','AFTER_CREATE','BEFORE_UPDATE','AFTER_UPDATE','BEFORE_DELETE','AFTER_DELETE','ON_CHANGE'];$codes=[];$attributeCodes=array_column($attributes,'code');
        foreach($behaviors as$index=>$behavior){$position=$index+1;$code=(string)($behavior['code']??'');$event=strtoupper((string)($behavior['event']??''));
            if(!preg_match('/^[a-z][a-z0-9_]*$/',$code))$errors[]="Comportamiento {$position}: código inválido.";
            if(in_array($code,$codes,true))$errors[]="Código de comportamiento repetido: {$code}.";$codes[]=$code;
            if(!in_array($event,$events,true))$errors[]="Comportamiento {$code}: evento no soportado.";
            if(empty($behavior['rule'])&&empty($behavior['process']))$errors[]="Comportamiento {$code}: debe seleccionar una regla o proceso.";
            if(!empty($behavior['rule'])&&!empty($behavior['process']))$errors[]="Comportamiento {$code}: no puede ejecutar regla y proceso simultáneamente.";
            if($event==='ON_CHANGE'&&!in_array($behavior['attribute']??'', $attributeCodes,true))$errors[]="Comportamiento {$code}: atributo observado inválido.";
            if(!empty($behavior['reject_on_false'])&&(strpos($event,'BEFORE_')!==0||empty($behavior['rule'])))$errors[]="Comportamiento {$code}: sólo una regla BEFORE_* puede bloquear la operación.";
        }
    }
}
