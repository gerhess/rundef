<?php
declare(strict_types=1);
namespace RunDef\AI\Build;
use RunDef\Core\Database\Database;
use RunDef\Knowledge\ReleaseService;
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Knowledge\DefinitionSnapshot;
use RunDef\Runtime\RuntimeFactory;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\AI\AgentDefinitionProposalRepository;
use RunDef\Support\Uuid;
use RuntimeException;

final class BuildService
{
    public function __construct(private Database $db,private ReleaseService $releases,private RuntimeFactory $factory,private string $appId,private string $environment){}
    public function start(string $goal,string $profile,string $process,?array $suite,int $attempts,ExecutionContext $context,?string $requestKey=null):array
    {
        $this->authorize('applications.builds.create',$context);$this->authorize('definitions.read',$context);
        if(trim($goal)===''||mb_strlen($goal)>10000||$attempts<1||$attempts>3)throw new RuntimeException('Objetivo o límite de intentos inválidos.');
        if($suite!==null)(new CandidateEvaluator($this->db))->suite($suite);
        if($requestKey!==null&&!preg_match('/^[a-zA-Z0-9_.:-]{1,120}$/',$requestKey))throw new RuntimeException('request_key inválido.');
        $requestDigest=BundlePolicy::digest([$goal,$profile,$process,$suite,$attempts]);
        return$this->db->transaction(function()use($goal,$profile,$process,$suite,$attempts,$context,$requestKey,$requestDigest):array{
            $this->db->fetchOne('SELECT id FROM applications WHERE id=:id FOR UPDATE',['id'=>$this->appId]);$this->authorize('applications.builds.create',$context);
            if($requestKey!==null){$existing=$this->db->fetchOne('SELECT id,instance_id,status,request_digest FROM application_builds WHERE application_id=:app AND environment=:env AND created_by<=>:creator AND request_key=:key FOR UPDATE',['app'=>$this->appId,'env'=>$this->environment,'creator'=>$context->get('user')['id']??null,'key'=>$requestKey]);if($existing){if(!hash_equals($existing['request_digest'],$requestDigest))throw new RuntimeException('request_key ya corresponde a otro objetivo o parámetros.');return['id'=>$existing['id'],'run_id'=>$existing['instance_id'],'status'=>$existing['status']];}}
            $graph=$this->factory->build($this->appId);$binding=$graph['runtime_release'];if(!$binding['release_id'])throw new RuntimeException('Construir requiere un release base activo.');
            $definition=$graph['runtime_definitions']->require($process,'PROCESS');$reference=$definition['namespace'].'.'.$definition['code'];
            $graph['runtime_authorization']->assert('runtime.build.execute',$context,$reference);$graph['inference']->profile($profile,$context);
            if(strtoupper($definition['payload']['execution_mode']??'')!=='DURABLE'||!isset($definition['payload']['ai_budget']))throw new RuntimeException('El proceso constructor debe ser DURABLE y declarar ai_budget.');
            $steps=$definition['payload']['steps']??[];
            if(!array_is_list($steps)||count($steps)<1||count($steps)>2||($steps[0]['type']??'')!=='APPLICATION_BUILD'||(isset($steps[1])&&($steps[1]['type']??'')!=='RETURN'))throw new RuntimeException('El proceso constructor requiere APPLICATION_BUILD y un RETURN opcional, sin efectos adicionales.');
            $selector=$steps[0]['build_id']??['type'=>'VARIABLE','name'=>'build_id'];
            if($selector!==['type'=>'VARIABLE','name'=>'build_id'])throw new RuntimeException('El proceso constructor debe usar el build_id asignado por el servidor.');
            $base=$graph['runtime_definitions'];$source=BundlePolicy::sourceDigest(new DefinitionRepository($this->db,$this->appId));
            if($source!==BundlePolicy::sourceDigest($base))throw new RuntimeException('Hay borradores diferentes del release base. Revisalos antes de construir.');
            $id=Uuid::v4();$plan=$suite===null?null:['requirements'=>$goal,'suite'=>$suite,'questions'=>[],'missing_capabilities'=>[]];
            $this->db->execute("INSERT INTO application_builds(id,application_id,environment,base_release_id,base_generation,source_digest,goal,request_key,request_digest,model_profile,max_attempts,status,plan_json,plan_digest,created_by,created_at,updated_at) VALUES(:id,:app,:environment,:release,:generation,:source,:goal,:request_key,:request_digest,:profile,:attempts,'PLANNING',:plan,:digest,:actor,NOW(),NOW())",[
                'id'=>$id,'app'=>$this->appId,'environment'=>$this->environment,'release'=>$binding['release_id'],'generation'=>$binding['generation'],'source'=>$source,'goal'=>$goal,'request_key'=>$requestKey,'request_digest'=>$requestDigest,'profile'=>$profile,'attempts'=>$attempts,'plan'=>$plan===null?null:BundlePolicy::json($plan),'digest'=>$plan===null?null:BundlePolicy::digest($plan),'actor'=>$context->get('user')['id']??null]);
            $run=(new ProcessRunner($this->db,$this->factory,$this->appId,$this->environment))->start($reference,['build_id'=>$id],$context);
            $this->db->execute('UPDATE application_builds SET instance_id=:run WHERE id=:id',['id'=>$id,'run'=>$run]);return['id'=>$id,'run_id'=>$run,'status'=>'PLANNING'];
        });
    }
    public function listing(ExecutionContext $context):array
    {
        $this->authorize('applications.builds.read',$context);
        return$this->db->fetchAll("SELECT b.id,b.instance_id,b.goal,CASE WHEN p.status IN ('FAILED','CANCELLED','REJECTED','OUTCOME_UNKNOWN') AND b.status<>'PUBLISHED' THEN p.status ELSE b.status END AS status,b.max_attempts,b.created_at,b.proposal_id,b.published_release_id,p.status AS run_status FROM application_builds b LEFT JOIN process_instances p ON p.id=b.instance_id WHERE b.application_id=:app AND b.environment=:env ORDER BY b.created_at DESC,b.id LIMIT 100",['app'=>$this->appId,'env'=>$this->environment]);
    }
    public function detail(string $id,ExecutionContext $context):array
    {
        $this->authorize('applications.builds.read',$context);$row=$this->get($id);$row['plan']=json_decode($row['plan_json']??'null',true);unset($row['plan_json']);
        $attempts=$this->db->fetchAll('SELECT * FROM application_build_attempts WHERE build_id=:id ORDER BY attempt',['id'=>$id]);foreach($attempts as&$attempt){$attempt['candidate']=json_decode($attempt['candidate_json']??'null',true);$attempt['evidence']=json_decode($attempt['evidence_json'],true);unset($attempt['candidate_json'],$attempt['evidence_json']);}unset($attempt);$row['attempts']=$attempts;
        $row['proposal']=null;if($row['proposal_id']){$proposal=(new AgentDefinitionProposalRepository($this->db))->find($row['proposal_id']);if($proposal['application_id']!==$this->appId)throw new RuntimeException('Propuesta fuera del ámbito de la construcción.');$row['proposal']=['status'=>$proposal['status'],'changes'=>$proposal['validation']['differences']??[]];}
        $run=$this->db->fetchOne('SELECT c.revision,c.state_json,c.error_json,p.status FROM process_checkpoints c JOIN process_instances p ON p.id=c.instance_id WHERE c.instance_id=:id',['id'=>$row['instance_id']]);
        $row['run']=$run?['status'=>$run['status'],'revision'=>(int)$run['revision'],'waiting'=>json_decode($run['state_json'],true)['waiting']??null,'error'=>json_decode($run['error_json']??'null',true)]:null;if($run&&in_array($run['status'],['FAILED','CANCELLED','REJECTED','OUTCOME_UNKNOWN'],true)&&$row['status']!=='PUBLISHED'){$row['construction_status']=$row['status'];$row['status']=$run['status'];}return$row;
    }
    public function reviewPlan(string $id,array $input,ExecutionContext $context):array
    {
        $this->authorize('applications.builds.review',$context);$row=$this->get($id);
        if($row['status']!=='PLAN_REVIEW')throw new RuntimeException('No hay criterios pendientes de revisión.');
        if(!is_string($input['plan_digest']??null)||!hash_equals($row['plan_digest'],$input['plan_digest']))throw new RuntimeException('Los criterios revisados no coinciden.');
        return(new ProcessRunner($this->db,$this->factory,$this->appId,$this->environment))->command($row['instance_id'],'approval',$input,$context);
    }
    public function publish(string $id,array $input,ExecutionContext $context):array
    {
        $this->authorize('applications.builds.publish',$context);$actor=$context->get('user');if(!is_array($actor))throw new RuntimeException('Publicar requiere una identidad humana real.');
        return$this->db->transaction(function()use($id,$input,$context,$actor):array{
            $this->db->fetchOne('SELECT id FROM applications WHERE id=:id FOR UPDATE',['id'=>$this->appId]);$this->authorize('applications.builds.publish',$context);
            $this->authorize('definitions.publish',$context);$row=$this->get($id,true);
            $run=$this->db->fetchOne('SELECT status FROM process_instances WHERE id=:id FOR UPDATE',['id'=>$row['instance_id']]);
            if($row['status']!=='CANDIDATE_REVIEW'||!$row['proposal_id']||($run['status']??'')!=='COMPLETED')throw new RuntimeException('La construcción no tiene un candidato final publicable.');
            $proposals=new AgentDefinitionProposalRepository($this->db);$proposal=$proposals->lock($row['proposal_id']);if($proposal['status']!=='PENDING'||$proposal['operation']!=='BUILD_BUNDLE')throw new RuntimeException('El bundle ya fue revisado.');
            $attempt=$this->db->fetchOne('SELECT * FROM application_build_attempts WHERE build_id=:id ORDER BY attempt DESC LIMIT 1 FOR UPDATE',['id'=>$id]);
            foreach(['candidate_digest','evidence_digest','plan_digest']as$key){$expected=$key==='plan_digest'?$row[$key]:$attempt[$key];if(!is_string($input[$key]??null)||!hash_equals($expected,$input[$key]))throw new RuntimeException('Manifest, pruebas o criterios cambiaron.');}
            $plan=json_decode($row['plan_json'],true,512,JSON_THROW_ON_ERROR);if(!hash_equals($row['plan_digest'],BundlePolicy::digest($plan)))throw new RuntimeException('Los criterios perdieron integridad.');
            $evidence=json_decode($attempt['evidence_json'],true,512,JSON_THROW_ON_ERROR);if(!hash_equals($attempt['evidence_digest'],BundlePolicy::digest($evidence))||empty($evidence['passed']))throw new RuntimeException('La evidencia no es válida.');
            $snapshot=DefinitionSnapshot::restore(json_decode($attempt['candidate_json'],true,512,JSON_THROW_ON_ERROR),$attempt['candidate_digest']);
            if(($evidence['candidate_digest']??null)!==$snapshot->digest()||($evidence['suite_digest']??null)!==BundlePolicy::digest($plan['suite'])||($evidence['engine_digest']??null)!==(new CandidateEvaluator($this->db))->fingerprint())throw new RuntimeException('La evidencia no corresponde al candidato, suite o versión del motor.');
            $binding=$this->releases->binding($this->appId,$this->environment);
            if(!is_int($input['expected_generation']??null)||$input['expected_generation']!==$binding['generation']||$binding['generation']!==(int)$row['base_generation']||$binding['release_id']!==$row['base_release_id'])throw new RuntimeException('El release base cambió.');
            $repo=new DefinitionRepository($this->db,$this->appId);if(BundlePolicy::sourceDigest($repo)!==$row['source_digest'])throw new RuntimeException('Los borradores cambiaron durante la construcción.');
            $manifest=$proposal['definition']['payload']??[];if(($manifest['candidate_digest']??null)!==$snapshot->digest()||($manifest['evidence_digest']??null)!==$attempt['evidence_digest']||($manifest['plan_digest']??null)!==$row['plan_digest'])throw new RuntimeException('La propuesta no corresponde a las evidencias.');
            foreach($snapshot->list()as$definition)$repo->save($definition);
            $release=$this->releases->prepareSnapshot($this->appId,$this->environment,'Construcción '.substr($id,0,8),$snapshot,$actor);
            $this->releases->activate($this->appId,$this->environment,$release['id'],$snapshot->digest(),$binding['generation'],$actor);
            $proposals->markReviewed($proposal['id'],'APPROVED_RELEASE',$actor,'Manifest y evidencia exactos aprobados.');$this->update($id,'PUBLISHED',['published_release_id'=>$release['id']]);
            return['id'=>$id,'status'=>'PUBLISHED','release_id'=>$release['id'],'digest'=>$snapshot->digest()];
        });
    }
    public function reject(string $id,array $input,ExecutionContext $context):array
    {
        $this->authorize('applications.builds.review',$context);$actor=$context->get('user');if(!is_array($actor))throw new RuntimeException('Rechazar requiere una identidad humana real.');
        return$this->db->transaction(function()use($id,$input,$context,$actor):array{
            $this->db->fetchOne('SELECT id FROM applications WHERE id=:id FOR SHARE',['id'=>$this->appId]);$this->authorize('applications.builds.review',$context);$row=$this->get($id,true);
            if($row['status']!=='CANDIDATE_REVIEW'||!$row['proposal_id'])throw new RuntimeException('No hay bundle pendiente.');
            $attempt=$this->db->fetchOne('SELECT candidate_digest,evidence_digest FROM application_build_attempts WHERE build_id=:id ORDER BY attempt DESC LIMIT 1',['id'=>$id]);
            foreach(['candidate_digest','evidence_digest','plan_digest']as$key)if(!is_string($input[$key]??null)||!hash_equals($key==='plan_digest'?$row[$key]:$attempt[$key],$input[$key]))throw new RuntimeException('El contenido revisado cambió.');
            $proposals=new AgentDefinitionProposalRepository($this->db);$proposal=$proposals->lock($row['proposal_id']);if($proposal['status']!=='PENDING')throw new RuntimeException('La propuesta ya fue revisada.');
            $note=$input['note']??'';if(!is_string($note)||mb_strlen($note)>1000)throw new RuntimeException('Nota inválida.');$proposals->markReviewed($proposal['id'],'REJECTED',$actor,$note);$this->update($id,'REJECTED');return['id'=>$id,'status'=>'REJECTED'];
        });
    }
    /** Host-only helpers; callers cannot edit arbitrary state through routes. */
    public function get(string $id,bool $lock=false):array
    {
        $row=$this->db->fetchOne('SELECT * FROM application_builds WHERE id=:id AND application_id=:app AND environment=:env'.($lock?' FOR UPDATE':''),['id'=>$id,'app'=>$this->appId,'env'=>$this->environment]);if(!$row)throw new RuntimeException('Construcción inexistente.');return$row;
    }
    public function update(string $id,string $status,array $fields=[]):void
    {
        $sets=['status=:status','updated_at=NOW()'];$params=['id'=>$id,'app'=>$this->appId,'status'=>$status];foreach($fields as$key=>$value){if(!in_array($key,['plan_json','plan_digest','proposal_id','published_release_id'],true))throw new RuntimeException('Campo interno de construcción inválido.');$sets[]=$key.'=:'.$key;$params[$key]=$value;}
        $this->db->execute('UPDATE application_builds SET '.implode(',',$sets).' WHERE id=:id AND application_id=:app',$params);
    }
    private function authorize(string $permission,ExecutionContext $context):void{$this->factory->build($this->appId)['runtime_authorization']->assert($permission,$context,$this->appId);}
}
