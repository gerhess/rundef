<?php
declare(strict_types=1);
namespace RunDef\AI\Build;
use RunDef\Core\Database\Database;
use RunDef\Knowledge\DefinitionSnapshot;
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\RuntimeFactory;
use RunDef\Runtime\RuntimeAuthorization;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\Durable\ProcessMachine;
use RunDef\Core\Security\Auth;
use RunDef\Integration\IntegrationRepository;
use RunDef\Support\Uuid;
use RuntimeException;

/** Metadata-only transaction sandbox. It has fresh entity IDs/tenant and no network adapters. */
final class CandidateEvaluator
{
    public function __construct(private Database $db){}
    public function suite(array $suite):void
    {
        if(!$suite||!array_is_list($suite)||count($suite)>16||strlen(BundlePolicy::json($suite))>131072)throw new RuntimeException('La suite requiere 1..16 casos y hasta 128 KiB.');
        $nodes=0;(new BundlePolicy($this->db))->bound($suite,$nodes);
        $names=[];foreach($suite as$case){
            if(!is_array($case)||array_diff(array_keys($case),['name','steps','assertions','expect_error','view_checks'])||!is_string($case['name']??null)||$case['name']===''||strlen($case['name'])>120||isset($names[$case['name']]))throw new RuntimeException('Caso de aceptación inválido o repetido.');$names[$case['name']]=true;
            if(!is_array($case['steps']??[])||!array_is_list($case['steps']??[])||count($case['steps']??[])>50)throw new RuntimeException('Pasos de fixture inválidos.');
            $walk=function(array $steps,int $depth=0)use(&$walk):void{if($depth>16)throw new RuntimeException('Fixture demasiado profundo.');foreach($steps as$step){if(!is_array($step)||!in_array($step['type']??'',BundlePolicy::STEPS,true))throw new RuntimeException('Fixture con acción externa o no habilitada.');foreach(['steps','then_steps','else_steps','catch_steps']as$key)if(isset($step[$key]))$walk($step[$key],$depth+1);}};$walk($case['steps']??[]);
            if(!is_array($case['assertions']??[])||!array_is_list($case['assertions']??[])||count($case['assertions']??[])>30)throw new RuntimeException('Aserciones inválidas.');
            foreach($case['assertions']??[]as$assertion)if(!is_array($assertion)||array_diff(array_keys($assertion),['actual','operator','expected'])||!array_key_exists('actual',$assertion)||!in_array($assertion['operator']??'', ['EQ','NE','TRUE','FALSE'],true))throw new RuntimeException('Contrato de aserción inválido.');
            if(isset($case['expect_error'])&&(!is_string($case['expect_error'])||$case['expect_error']===''||strlen($case['expect_error'])>200))throw new RuntimeException('Error esperado inválido.');
            if(!is_array($case['view_checks']??[])||!array_is_list($case['view_checks']??[]))throw new RuntimeException('Verificaciones de vista inválidas.');
            foreach($case['view_checks']??[]as$view)if(!is_array($view)||array_diff(array_keys($view),['reference','component_types'])||!is_string($view['reference']??null)||!is_array($view['component_types']??null)||!$view['component_types'])throw new RuntimeException('Contrato de vista inválido.');
            if(empty($case['assertions'])&&empty($case['expect_error'])&&empty($case['view_checks']))throw new RuntimeException('El caso no verifica ninguna condición.');
        }
    }
    public function evaluate(DefinitionSnapshot $candidate,array $suite):array
    {
        $this->suite($suite);$policy=new BundlePolicy($this->db);$policy->validate($candidate);$results=[];
        foreach($suite as$case){
            try{$policy->steps($case['steps']??[],$candidate);$results[]=$this->one($candidate,$case);}
            catch(\Throwable $error){$results[]=['name'=>$case['name'],'passed'=>false,'error'=>mb_substr($error->getMessage(),0,2000),'assertions'=>[]];}finally{gc_collect_cycles();}
        }
        return['passed'=>!array_filter($results,static fn($result)=>!$result['passed']),'suite_digest'=>BundlePolicy::digest($suite),'candidate_digest'=>$candidate->digest(),'cases'=>$results,
            'isolation'=>'UNCOMMITTED_APPLICATION_NEW_IDS_PRIVATE_TENANT_ROLLBACK','ui_verification'=>'STRUCTURAL_ONLY','engine_digest'=>$this->fingerprint()];
    }
    private function one(DefinitionSnapshot $candidate,array $case):array
    {
        return$this->db->transaction(function()use($candidate,$case):array{
            $this->db->pdo()->exec('SAVEPOINT candidate_workspace');
            try{
                $workspace=Uuid::v4();$tenant='sandbox-'.Uuid::v4();$this->db->execute("INSERT INTO applications(id,code,name,tenant_id,created_at) VALUES(:id,:code,'Candidate sandbox',:tenant,NOW())",['id'=>$workspace,'code'=>'sandbox_'.bin2hex(random_bytes(12)),'tenant'=>$tenant]);
                $repo=new DefinitionRepository($this->db,$workspace);
                foreach($candidate->list()as$definition){$definition['id']=Uuid::v4();$definition['application_id']=$workspace;$repo->save($definition);}
                $authorization=new RuntimeAuthorization(new Auth($this->db),$workspace,'sandbox',new IntegrationRepository($this->db,$workspace),$tenant);
                $graph=RuntimeFactory::engines($this->db,$repo,$authorization);$graph['data']->limitWrites(20);$graph['runtime_definitions']=$repo;$graph['runtime_authorization']=$authorization;
                $context=ExecutionContext::system(['application_id'=>$workspace,'tenant'=>$tenant,'environment'=>'sandbox','max_steps'=>2000,'max_depth'=>24]);
                $state=['frames'=>[['kind'=>'process','steps'=>$case['steps']??[],'index'=>0]],'used'=>0];$machine=new ProcessMachine();$error=null;$result=null;$limit=time()+3;
                while($state['frames']){
                    if(++$state['used']>1000||count($state['frames'])>16||time()>=$limit)throw new RuntimeException('Límite de evaluación aislada excedido.');
                    try{$out=$machine->transition($state,$context,$graph,['instance_id'=>$workspace,'process_reference'=>'sandbox.case','release_id'=>'sandbox','deadline_epoch'=>$limit]);if(strlen(BundlePolicy::json($context->toQueue()))>1048576||strlen(BundlePolicy::json($state))>2097152)throw new RuntimeException('Estado aislado demasiado grande.');if($out['status']==='COMPLETED'){$result=$out['result'];break;}}
                    catch(\Throwable $failure){if(!$machine->catchFailure($state,$context,['message'=>$failure->getMessage(),'type'=>get_class($failure)])){$error=mb_substr($failure->getMessage(),0,2000);break;}}
                }
                $context=$context->withVariable('result',$result);$assertions=[];$passed=true;
                if(isset($case['expect_error'])){$passed=$error!==null&&str_contains($error,$case['expect_error']);$assertions[]=['kind'=>'expected_error','passed'=>$passed,'expected'=>$case['expect_error'],'actual'=>$error];}
                elseif($error!==null){$passed=false;$assertions[]=['kind'=>'unexpected_error','passed'=>false,'actual'=>$error];}
                foreach($case['assertions']??[]as$assertion){$actual=$graph['expressions']->evaluate($assertion['actual'],$context);$expected=$assertion['expected']??null;if(strlen(BundlePolicy::json($actual))>4096)throw new RuntimeException('Resultado de aserción demasiado grande.');$ok=match($assertion['operator']){'EQ'=>$this->equal($actual,$expected),'NE'=>!$this->equal($actual,$expected),'TRUE'=>$actual===true,'FALSE'=>$actual===false};$assertions[]=['kind'=>'expression','passed'=>$ok,'expected'=>$expected,'actual'=>$actual];$passed=$passed&&$ok;}
                foreach($case['view_checks']??[]as$check){$view=$repo->require($check['reference'],'VIEW');$types=[];$walk=function($node)use(&$walk,&$types):void{if(!is_array($node))return;if(isset($node['type'])&&is_string($node['type']))$types[]=$node['type'];foreach($node as$child)$walk($child);};$walk($view['payload']['components']??[]);$missing=array_values(array_diff($check['component_types'],$types));$ok=!$missing;$assertions[]=['kind'=>'view_structure','reference'=>$check['reference'],'passed'=>$ok,'missing'=>$missing];$passed=$passed&&$ok;}
                return['name'=>$case['name'],'passed'=>$passed,'error'=>$error,'assertions'=>$assertions,'transitions'=>$state['used'],'expression_steps'=>$machine->consumedSteps()+$graph['expressions']->consumedSteps()];
            }finally{$this->db->pdo()->exec('ROLLBACK TO SAVEPOINT candidate_workspace');$this->db->pdo()->exec('RELEASE SAVEPOINT candidate_workspace');}
        });
    }
    private function equal($actual,$expected):bool
    {
        if((is_int($actual)||is_float($actual))&&(is_int($expected)||is_float($expected)))return abs($actual-$expected)<=1e-9;
        if(is_array($actual)&&is_array($expected)){if(count($actual)!==count($expected))return false;foreach($actual as$key=>$value)if(!array_key_exists($key,$expected)||!$this->equal($value,$expected[$key]))return false;return true;}
        return $actual===$expected;
    }
    public function fingerprint():string
    {
        $root=dirname(__DIR__,2);$files=[];
        foreach(['Runtime','Knowledge','Integration','AI/Build']as$directory){$iterator=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$directory,\FilesystemIterator::SKIP_DOTS));foreach($iterator as$file)if($file->isFile()&&$file->getExtension()==='php')$files[$file->getPathname()]=hash_file('sha256',$file->getPathname());}ksort($files);return BundlePolicy::digest(array_values($files));
    }
}
