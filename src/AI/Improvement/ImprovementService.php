<?php
declare(strict_types=1);
namespace RunDef\AI\Improvement;

use RunDef\AI\Build\BundlePolicy;
use RunDef\AI\Build\CandidateEvaluator;
use RunDef\Core\Database\Database;
use RunDef\Core\Security\AuthorizationException;
use RunDef\Knowledge\ReleaseService;
use RunDef\Runtime\RuntimeFactory;
use RunDef\Runtime\ExecutionContext;
use RunDef\Support\Uuid;
use RuntimeException;

/** Observe deterministically; reuse the bounded builder and its human gates. */
final class ImprovementService
{
    public function __construct(private Database $db,private ReleaseService $releases,private RuntimeFactory $factory,private string $app,private string $environment) {}

    private function authorize(string $permission,ExecutionContext $context): void
    {
        $this->factory->build($this->app)['runtime_authorization']->assert($permission,$context,$this->app);
    }
    private function policy(array $graph,string $reference): array
    {
        if (!$graph['runtime_release']['release_id']) throw new RuntimeException('La mejora requiere un release activo.');
        $test=$graph['runtime_definitions']->require($reference,'TEST');
        ImprovementPolicy::validate($test['payload'],$this->db);
        if (!$test['payload']['improvement']['enabled']) throw new RuntimeException('La política de mejora está desactivada.');
        return $test;
    }
    public function scan(string $reference,ExecutionContext $context): array
    {
        $this->authorize('applications.improvements.observe',$context);$this->authorize('applications.improvements.read',$context);$this->authorize('definitions.read',$context);
        return $this->db->transaction(function()use($reference,$context):array{
            $this->db->fetchOne('SELECT id FROM applications WHERE id=:id FOR UPDATE',['id'=>$this->app]);
            $this->authorize('applications.improvements.observe',$context);
            $graph=$this->factory->build($this->app);$test=$this->policy($graph,$reference);$binding=$graph['runtime_release'];$evaluator=new CandidateEvaluator($this->db);
            $digest=BundlePolicy::digest($test['payload']);$engine=$evaluator->fingerprint();
            $key=BundlePolicy::digest([$this->app,$this->environment,$binding['release_id'],$binding['generation'],$test['qualified_code'],$digest,$engine]);
            $existing=$this->db->fetchOne('SELECT id FROM application_improvements WHERE observation_key=:key',['key'=>$key]);
            if ($existing) return $this->detail($existing['id'],$context);
            $evidence=$evaluator->evaluate($graph['runtime_definitions'],$test['payload']['suite']);
            if (strlen(BundlePolicy::json($evidence))>65536) throw new RuntimeException('La evidencia excede el límite del monitor.');
            $id=Uuid::v4();$this->db->execute('INSERT INTO application_improvements(id,application_id,environment,release_id,base_generation,policy_reference,policy_digest,observation_key,status,evidence_json,evidence_digest,engine_digest,created_by,created_at,updated_at) VALUES(:id,:app,:env,:release,:generation,:reference,:policy,:key,:status,:evidence,:digest,:engine,:actor,NOW(),NOW())',[
                'id'=>$id,'app'=>$this->app,'env'=>$this->environment,'release'=>$binding['release_id'],'generation'=>$binding['generation'],'reference'=>$test['qualified_code'],'policy'=>$digest,'key'=>$key,'status'=>$evidence['passed']?'HEALTHY':'OPEN','evidence'=>BundlePolicy::json($evidence),'digest'=>BundlePolicy::digest($evidence),'engine'=>$engine,'actor'=>$context->get('user')['id']??null]);
            return $this->detail($id,$context);
        });
    }
    public function propose(string $id,string $digest,ExecutionContext $context): array
    {
        $this->authorize('applications.improvements.propose',$context);$this->authorize('applications.improvements.read',$context);$this->authorize('applications.builds.read',$context);
        return $this->db->transaction(function()use($id,$digest,$context):array{
            $this->db->fetchOne('SELECT id FROM applications WHERE id=:id FOR UPDATE',['id'=>$this->app]);
            $this->authorize('applications.improvements.propose',$context);$row=$this->get($id,true);
            if (!hash_equals($row['evidence_digest'],$digest)||!hash_equals($digest,BundlePolicy::digest(json_decode($row['evidence_json'],true,512,JSON_THROW_ON_ERROR)))) throw new RuntimeException('La evidencia cambió.');
            if ($row['build_id']) return $this->detail($id,$context);
            if ($row['status']!=='OPEN') throw new RuntimeException('Sólo se proponen mejoras para comprobaciones fallidas abiertas.');
            $graph=$this->factory->build($this->app);$binding=$graph['runtime_release'];$test=$this->policy($graph,$row['policy_reference']);
            if ($binding['release_id']!==$row['release_id']||$binding['generation']!==(int)$row['base_generation']||BundlePolicy::digest($test['payload'])!==$row['policy_digest']||(new CandidateEvaluator($this->db))->fingerprint()!==$row['engine_digest']) throw new RuntimeException('Cambió la base, política o motor; repetí la observación.');
            $policy=$test['payload']['improvement'];
            $job=$graph['builds']->start($policy['goal'],$policy['model_profile'],$policy['process'],$test['payload']['suite'],$policy['max_attempts'],$context,'improvement:'.$id);
            $this->db->execute("UPDATE application_improvements SET build_id=:build,status='BUILD_LINKED',updated_at=NOW() WHERE id=:id",['build'=>$job['id'],'id'=>$id]);
            return $this->detail($id,$context);
        });
    }
    public function dismiss(string $id,string $digest,ExecutionContext $context): array
    {
        $this->authorize('applications.improvements.propose',$context);$this->authorize('applications.improvements.read',$context);
        if (!is_array($context->get('user'))) throw new AuthorizationException('Descartar requiere una identidad humana.');
        return $this->db->transaction(function()use($id,$digest,$context):array{
            $row=$this->get($id,true);$this->authorize('applications.improvements.propose',$context);
            if ($row['status']!=='OPEN'||!hash_equals($row['evidence_digest'],$digest)) throw new RuntimeException('La observación cambió o ya fue atendida.');
            $this->db->execute("UPDATE application_improvements SET status='DISMISSED',dismissed_by=:actor,updated_at=NOW() WHERE id=:id",['actor'=>$context->get('user')['id'],'id'=>$id]);
            return $this->detail($id,$context);
        });
    }
    public function listing(ExecutionContext $context): array
    {
        $this->authorize('applications.improvements.read',$context);
        return $this->db->fetchAll('SELECT o.id,o.policy_reference,o.status,o.release_id,o.evidence_digest,o.build_id,o.created_at FROM application_improvements o WHERE o.application_id=:app AND o.environment=:env ORDER BY o.created_at DESC,o.id LIMIT 100',['app'=>$this->app,'env'=>$this->environment]);
    }
    public function detail(string $id,ExecutionContext $context): array
    {
        $this->authorize('applications.improvements.read',$context);$this->authorize('definitions.read',$context);$row=$this->get($id);
        $row['evidence']=json_decode($row['evidence_json'],true,512,JSON_THROW_ON_ERROR);unset($row['evidence_json']);
        // The build has its own grants and review/publication interfaces.
        return $row;
    }
    public function policies(ExecutionContext $context): array
    {
        $this->authorize('applications.improvements.read',$context);$this->authorize('definitions.read',$context);
        $graph=$this->factory->build($this->app);if (!$graph['runtime_release']['release_id']) return [];
        return array_values(array_map(static fn($d)=>['reference'=>$d['qualified_code'],'name'=>$d['name'],'enabled'=>$d['payload']['improvement']['enabled']??false],array_filter($graph['runtime_definitions']->list('TEST'),static fn($d)=>isset($d['payload']['improvement']))));
    }
    /** Sanitized runtime signals; inputs, errors, outputs and secrets are never copied. */
    public function signals(ExecutionContext $context): array
    {
        $this->authorize('applications.improvements.read',$context);$auth=$this->factory->build($this->app)['runtime_authorization'];$out=[];
        $rows=$this->db->fetchAll("SELECT p.id,p.status,c.process_reference,c.release_id,p.updated_at FROM process_instances p JOIN process_checkpoints c ON c.instance_id=p.id WHERE c.application_id=:app AND c.environment=:env AND p.status IN ('FAILED','OUTCOME_UNKNOWN') ORDER BY p.updated_at DESC,p.id LIMIT 50",['app'=>$this->app,'env'=>$this->environment]);
        foreach ($rows as $row) {try {$auth->assert('runtime.runs.read',$context,$row['process_reference']);$out[]=$row;}catch(AuthorizationException $ignored){}}
        return $out;
    }
    private function get(string $id,bool $lock=false): array
    {
        $row=$this->db->fetchOne('SELECT * FROM application_improvements WHERE id=:id AND application_id=:app AND environment=:env'.($lock?' FOR UPDATE':''),['id'=>$id,'app'=>$this->app,'env'=>$this->environment]);
        if (!$row) throw new RuntimeException('Observación inexistente.');return $row;
    }
}
