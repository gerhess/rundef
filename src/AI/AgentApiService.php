<?php
declare(strict_types=1);

namespace RunDef\AI;

use RunDef\Core\Database\Database;
use RunDef\Core\Http\Request;
use RunDef\Integration\IntegrationRepository;
use RunDef\Knowledge\ApplicationRepository;
use RunDef\Knowledge\Compiler;
use RunDef\Knowledge\DefinitionRepository;
use RuntimeException;

final class AgentApiService
{
    private $db;private $applications;private $processSteps;private $expressionNodes;private $capabilities;
    public function __construct(Database $db,ApplicationRepository $applications,array $processSteps,array $expressionNodes,array $capabilities)
    {$this->db=$db;$this->applications=$applications;$this->processSteps=$processSteps;$this->expressionNodes=$expressionNodes;$this->capabilities=$capabilities;}

    public function authenticate(Request $request,string $applicationCode,string $scope):array
    {
        $application=$this->applications->require($applicationCode);
        (new \RunDef\Core\Security\TenantAccess($this->db))->assertActive($application['id']);
        if(!preg_match('/^Basic\s+(.+)$/i',(string)$request->header('Authorization'),$match))throw new AgentApiException('Se requiere autenticación HTTP Basic.',401);
        $decoded=base64_decode($match[1],true);
        if(!is_string($decoded)||strpos($decoded,':')===false)throw new AgentApiException('Credenciales de agente inválidas.',401);
        [$identityCode,$secret]=explode(':',$decoded,2);
        $integration=new IntegrationRepository($this->db,$application['id']);
        try{$identity=$integration->verifyCredential($identityCode,$secret);}catch(\Throwable $error){$identity=null;}
        if(!$identity||strtoupper((string)($identity['auth_type']??''))!=='BASIC')throw new AgentApiException('Credenciales de agente inválidas.',401);
        if(!in_array($scope,$identity['scopes']??[],true))throw new AgentApiException('La identidad no tiene el scope requerido: '.$scope,403);
        try{$integration->enforceRateLimit('agent:'.$scope,$identityCode,strpos($scope,'write')!==false?30:120,60);}catch(\Throwable $error){throw new AgentApiException('Se excedió el límite de solicitudes de la identidad de agente.',429);}
        return ['application'=>$application,'identity'=>$identity];
    }

    public function catalog(array $application):array
    {
        $definitions=(new DefinitionRepository($this->db,$application['id']))->list();
        return [
            'application'=>['code'=>$application['code'],'name'=>$application['name']],
            'definition_types'=>['ENTITY','VIEW','RULE','FUNCTION','PROCESS','QUERY','EVENT','METRIC','VISUALIZATION','DASHBOARD','APP_CONTEXT','CONNECTOR','TRANSFORMATION','CONTRACT','API_ENDPOINT','AUTH_PROFILE','LLM_MODEL','AGENT','SKILL','EXPERIMENT'],
            'definitions'=>array_map(static function(array $item):array{return ['reference'=>$item['namespace'].'.'.$item['code'],'type'=>$item['type'],'name'=>$item['name'],'description'=>$item['description'],'status'=>$item['status'],'version'=>(int)$item['current_version'],'digest'=>self::digest($item)];},$definitions),
            'runtime'=>[
                'capabilities'=>$this->capabilities,
                'process_steps'=>$this->processSteps,
                'durable_process_steps'=>\RunDef\Runtime\Durable\ProcessPolicy::ACTIONS,
                'durable_mode'=>'Requires payload.execution_mode=DURABLE and an active application release; inference requires explicit ai_budget.',
                'expression_nodes'=>$this->expressionNodes,
                'view_components'=>AssistantService::viewComponentCatalog(),
                'view_component_contracts'=>AssistantService::viewComponentContracts(),
            ],
            'write_model'=>['operation'=>'POST /api/agent/v1/apps/{application}/proposals','operations'=>['CREATE_DEFINITION','UPDATE_DEFINITION'],'effect'=>'Creates a pending proposal only. It never publishes or executes a definition.','human_review_required'=>true],
        ];
    }

    public function getDefinition(array $application,string $reference):array
    {
        $definition=(new DefinitionRepository($this->db,$application['id']))->require($reference);
        return ['definition'=>$definition,'digest'=>self::digest($definition)];
    }

    public function reviewQueue(?array $actor=null):array
    {
        $this->requireReviewer($actor);
        $items=array_values(array_filter((new AgentDefinitionProposalRepository($this->db))->list(100,false),static fn($item)=>$item['operation']!=='BUILD_BUNDLE'));
        $reviewer=(new \RunDef\Core\Security\Auth($this->db))->resolve((string)(($actor??(new \RunDef\Core\Security\Auth($this->db))->user())['id']??''));
        $items=array_values(array_filter($items,fn($item)=>(new \RunDef\Core\Security\TenantAccess($this->db))->canApplication($reviewer??[],$item['application_id'])));
        foreach($items as&$item){$app=$this->applications->require($item['application_id']);$repo=new DefinitionRepository($this->db,$app['id']);$item['current_definition']=$repo->find($item['target_reference']);$item['differences']=$item['status']==='PENDING'?$this->definitionDiff($item['current_definition']??[],$item['definition']??[]):($item['validation']['differences']??[]);}
        return $items;
    }

    public function propose(array $application,array $identity,array $input,bool $persist=true):array
    {
        $operation=strtoupper(trim((string)($input['operation']??'')));
        if(!in_array($operation,['CREATE_DEFINITION','UPDATE_DEFINITION'],true))throw new RuntimeException('La operación debe ser CREATE_DEFINITION o UPDATE_DEFINITION.');
        $incoming=$input['definition']??null;if(!is_array($incoming))throw new RuntimeException('Incluí la definición completa en definition.');
        foreach(['namespace','code','type','name','payload'] as $key)if(!array_key_exists($key,$incoming))throw new RuntimeException("La definición completa requiere {$key}.");
        $definition=['namespace'=>(string)$incoming['namespace'],'code'=>(string)$incoming['code'],'type'=>strtoupper((string)$incoming['type']),'name'=>(string)$incoming['name'],'description'=>(string)($incoming['description']??''),'payload'=>$incoming['payload'],'status'=>'DRAFT'];
        if(!preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)*$/',$definition['namespace'])||!preg_match('/^[a-z][a-z0-9_]*$/',$definition['code']))throw new RuntimeException('La identidad de la definición no tiene un formato válido.');
        if(!in_array($definition['type'],['ENTITY','VIEW','RULE','FUNCTION','PROCESS','QUERY','EVENT','METRIC','VISUALIZATION','DASHBOARD','APP_CONTEXT','CONNECTOR','TRANSFORMATION','CONTRACT','API_ENDPOINT','AUTH_PROFILE','LLM_MODEL','AGENT','SKILL','EXPERIMENT'],true))throw new RuntimeException('Tipo de definición no admitido por la API de agentes.');
        $target=$definition['namespace'].'.'.$definition['code'];$repo=new DefinitionRepository($this->db,$application['id']);$baseDigest=null;
        if($operation==='CREATE_DEFINITION'){
            if($repo->find($target))throw new RuntimeException("Ya existe {$target}; usá UPDATE_DEFINITION para proponer un cambio.");
        }else{
            $target=trim((string)($input['target']??''));if($target==='')throw new RuntimeException('UPDATE_DEFINITION requiere target con la referencia completa.');
            $current=$repo->require($target);$baseDigest=(string)($input['base_digest']??'');
            if($baseDigest===''||!hash_equals(self::digest($current),$baseDigest))throw new RuntimeException('La definición cambió o falta base_digest. Volvé a leerla y prepará una propuesta sobre su versión actual.');
            if($target!==$definition['namespace'].'.'.$definition['code'])throw new RuntimeException('La propuesta no puede cambiar la identidad de la definición existente.');
            if(strtoupper((string)$current['type'])!==$definition['type'])throw new RuntimeException('La actualización debe conservar el tipo de definición.');
            $definition['id']=$current['id'];$definition['current_version']=$current['current_version'];
        }
        $namespaces=array_unique(array_column($repo->list(),'namespace'));
        if($namespaces&&!in_array($definition['namespace'],$namespaces,true))throw new RuntimeException('El namespace debe existir en la aplicación.');
        $this->validateRuntimeContracts($definition,$repo);
        $validation=(new Compiler($repo,$this->db,'COMPATIBILITY'))->validate($definition);
        if(!$validation['valid'])throw new RuntimeException(implode(' ',$validation['errors']));
        $unresolved=array_values(array_filter($validation['warnings']??[],static function($warning){return strpos($warning,'Referencia aún no resuelta:')===0;}));
        if($unresolved)throw new RuntimeException('La propuesta contiene referencias inexistentes: '.implode(', ',$unresolved));
        $current=$operation==='UPDATE_DEFINITION'?$repo->require($target):[];
        $differences=$this->definitionDiff($current,$definition);
        $validation['differences']=$differences;
        if(!$persist)return ['status'=>'VALID','target'=>$target,'operation'=>$operation,'base_digest'=>$baseDigest,'validation'=>$validation,'differences'=>$differences,'message'=>'Definición validada. No se guardó ningún cambio.'];
        $proposal=(new AgentDefinitionProposalRepository($this->db))->create($application['id'],$application['code'],$operation,$target,$baseDigest,$definition,$validation,(string)$identity['code']);
        return ['id'=>$proposal['id'],'status'=>$proposal['status'],'target'=>$target,'operation'=>$operation,'base_digest'=>$baseDigest,'validation'=>$validation,'differences'=>$differences,'message'=>'Propuesta validada y pendiente de revisión humana.'];
    }

    public function listProposals():array{return $this->reviewQueue();}

    public function approvedDraft(string $proposalId,?array $actor=null):array
    {
        $this->requireReviewer($actor);
        $proposal=(new AgentDefinitionProposalRepository($this->db))->find($proposalId);
        if($proposal['operation']==='BUILD_BUNDLE')throw new RuntimeException('El bundle requiere revisión y publicación desde Construcciones.');
        if($proposal['status']!=='APPROVED_DRAFT')throw new RuntimeException('La propuesta todavía no está aprobada para continuar en el diseñador.');
        $application=$this->applications->require($proposal['application_id']);$repo=new DefinitionRepository($this->db,$application['id']);$current=$repo->find($proposal['target_reference']);
        if($proposal['operation']==='UPDATE_DEFINITION'){
            if(!$current||!hash_equals((string)$proposal['base_digest'],self::digest($current)))throw new RuntimeException('La definición cambió después de aprobarse la propuesta. Prepará y revisá una nueva propuesta.');
        }elseif($current){throw new RuntimeException('La definición fue creada después de aprobarse esta propuesta. No se puede abrir el borrador obsoleto.');}
        return ['proposal_id'=>$proposal['id'],'application_code'=>$proposal['application_code'],'target'=>$proposal['target_reference'],'operation'=>$proposal['operation'],'definition'=>$proposal['definition'],'current_definition'=>$current,'differences'=>$proposal['validation']['differences']??[]];
    }

    public function review(string $proposalId,string $decision,array $user,string $note=''):array
    {
        $this->requireReviewer($user);
        $decision=strtoupper($decision);if(!in_array($decision,['APPROVE','REJECT'],true))throw new RuntimeException('La decisión debe ser APPROVE o REJECT.');
        $proposals=new AgentDefinitionProposalRepository($this->db);
        return $this->db->transaction(function()use($proposalId,$decision,$user,$note,$proposals){
            $proposal=$proposals->lock($proposalId);if(!(new \RunDef\Core\Security\TenantAccess($this->db))->canApplication((new \RunDef\Core\Security\Auth($this->db))->resolve($user['id'])??[],$proposal['application_id']))throw new \RunDef\Core\Security\AuthorizationException('Propuesta fuera del cliente autorizado.');if($proposal['operation']==='BUILD_BUNDLE')throw new RuntimeException('Revisá este bundle desde Construcciones con sus evidencias y digest.');$this->requireReviewer($user);if($proposal['status']!=='PENDING')throw new RuntimeException('La propuesta ya fue revisada.');
            if($decision==='REJECT'){$proposals->markReviewed($proposalId,'REJECTED',$user,$note);return $proposals->find($proposalId);}
            $app=$this->applications->require($proposal['application_id']);$repo=new DefinitionRepository($this->db,$app['id']);$definition=$proposal['definition'];
            if($proposal['operation']==='UPDATE_DEFINITION'){
                $current=$repo->require($proposal['target_reference']);
                $this->db->fetchOne('SELECT id FROM definitions WHERE id=:id FOR UPDATE',['id'=>$current['id']]);
                $current=$repo->require($proposal['target_reference']);
                if(!hash_equals((string)$proposal['base_digest'],self::digest($current)))throw new RuntimeException('La definición cambió desde la propuesta. Rechazá esta versión y solicitá una nueva propuesta.');
            }else{
                $lock=$this->db->fetchOne('SELECT id FROM definitions WHERE application_id=:app AND namespace=:namespace AND code=:code FOR UPDATE',['app'=>$app['id'],'namespace'=>$definition['namespace'],'code'=>$definition['code']]);
                if($lock)throw new RuntimeException('La definición ya fue creada por otra persona.');
            }
            $this->validateRuntimeContracts($definition,$repo);$validation=(new Compiler($repo,$this->db,'COMPATIBILITY'))->validate($definition);
            if(!$validation['valid'])throw new RuntimeException('La propuesta ya no supera la validación: '.implode(' ',$validation['errors']));
            $unresolved=array_values(array_filter($validation['warnings']??[],static function($warning){return strpos($warning,'Referencia aún no resuelta:')===0;}));
            if($unresolved)throw new RuntimeException('Faltan definiciones referenciadas: '.implode(', ',$unresolved));
            $proposals->markReviewed($proposalId,'APPROVED_DRAFT',$user,$note);
            return $proposals->find($proposalId);
        });
    }

    private function requireReviewer(?array $actor):void
    {
        if (!(new \RunDef\Core\Security\Auth($this->db))->can('agent.proposals.review',$actor)) {
            throw new \RunDef\Core\Security\AuthorizationException('La revisión requiere agent.proposals.review.');
        }
    }

    private function validateRuntimeContracts(array $definition,?\RunDef\Knowledge\DefinitionReader $definitions=null):void
    {
        (new \RunDef\Knowledge\DefinitionContractValidator($this->processSteps, $this->expressionNodes,$definitions))->validate($definition);
    }

    public static function digest(array $definition):string
    {
        $stable=['namespace'=>$definition['namespace']??'','code'=>$definition['code']??'','type'=>strtoupper((string)($definition['type']??'')),'name'=>$definition['name']??'','description'=>$definition['description']??'','current_version'=>(int)($definition['current_version']??1),'status'=>$definition['status']??'','payload'=>$definition['payload']??[]];
        return hash('sha256',json_encode($stable,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    }

    private function definitionDiff(array $current,array $proposed):array
    {
        $before=['name'=>$current['name']??null,'description'=>$current['description']??'','payload'=>$current['payload']??[]];
        $after=['name'=>$proposed['name']??null,'description'=>$proposed['description']??'','payload'=>$proposed['payload']??[]];
        $changes=[];$walk=function($old,$new,string $path)use(&$walk,&$changes){
            if(is_array($old)&&is_array($new)){$keys=array_unique(array_merge(array_keys($old),array_keys($new)));foreach($keys as$key){$hasOld=array_key_exists($key,$old);$hasNew=array_key_exists($key,$new);$next=$path===''?(string)$key:$path.'.'.$key;if(!$hasOld||!$hasNew){$changes[]=['path'=>$next,'before'=>$hasOld?$old[$key]:null,'after'=>$hasNew?$new[$key]:null];continue;}$walk($old[$key],$new[$key],$next);}return;}
            if($old!==$new)$changes[]=['path'=>$path,'before'=>$old,'after'=>$new];
        };$walk($before,$after,'');return array_slice($changes,0,250);
    }
}
