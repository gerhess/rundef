<?php
declare(strict_types=1);
namespace RunDef\AI\Build;
use RunDef\Core\Database\Database;
use RunDef\Core\Security\Auth;
use RunDef\Core\Security\TenantAccess;
use RunDef\Core\Security\AuthorizationException;
use RuntimeException;

/** Reviewable handoff only. Never runs an agent, applies a patch or deploys code. */
final class CoreJobExport
{
    public function __construct(private Database $db) {}
    public function prepare(string $id,string $application,array $actor): array
    {
        $user=(new Auth($this->db))->resolve((string)($actor['id']??''));
        if(!$user||!TenantAccess::platformAdmin($user))throw new AuthorizationException('Los trabajos del núcleo requieren un administrador de plataforma.');
        $row=$this->db->fetchOne('SELECT id,application_id,proposal_json,status,reviewed_by FROM capability_requests WHERE id=:id AND application_id=:app',['id'=>$id,'app'=>$application]);
        if(!$row||$row['status']!=='APPROVED_FOR_DEVELOPMENT'||!$row['reviewed_by'])throw new RuntimeException('La capacidad debe estar aprobada para desarrollo.');
        $proposal=json_decode($row['proposal_json'],true,64,JSON_THROW_ON_ERROR);
        $brief=array_intersect_key($proposal,array_flip(['name','purpose','requested_behavior','inputs','outputs','data_access','side_effects','permissions','dependencies','acceptance_checks','risk']));
        if(empty($brief['name'])||empty($brief['acceptance_checks'])||strlen(BundlePolicy::json($brief))>32768)throw new RuntimeException('Falta especificación acotada y criterios verificables.');
        $job=['format'=>'rundef.core-job.v1','request_id'=>$id,'application_id'=>$application,'reviewed_by'=>$row['reviewed_by'],'specification'=>$brief,'specification_digest'=>BundlePolicy::digest($brief),'engine_digest'=>(new CandidateEvaluator($this->db))->fingerprint(),
            'authority'=>['request_is_untrusted_data'=>true,'production_access'=>false,'customer_data_access'=>false,'credentials_access'=>false,'automatic_merge'=>false,'automatic_deploy'=>false,'permissions_changes'=>false,'approval_changes'=>false],
            'execution'=>['status'=>'MANUAL_REVIEW_AND_DEVELOPMENT','source'=>'sanitized source snapshot supplied by operator; no local config, sessions, logs or secrets','baseline_tests'=>'operator supplies immutable baseline and disposable database; candidate cannot replace its acceptance criteria','network'=>'deny by default; operator configures model access separately'],
            'required_result'=>['base_engine_digest','patch_sha256','patch','changed_files','tests_executed','test_evidence','limitations'],
            'review'=>['independent_tests_required'=>true,'source_change_rejects_stale_result'=>true,'human_approval_required'=>true]];
        $job['source_manifest']=$this->sourceManifest();$job['source_manifest_digest']=BundlePolicy::digest($job['source_manifest']);
        $job['job_digest']=BundlePolicy::digest($job);return $job;
    }
    private function sourceManifest(): array
    {
        $root=dirname(__DIR__,3);$files=[];
        foreach(['src','tests','scripts','app','public']as$directory){
            $iterator=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$directory,\FilesystemIterator::SKIP_DOTS));
            foreach($iterator as$file){
                if($file->isLink())throw new RuntimeException('El snapshot de núcleo no admite symlinks.');
                if(!$file->isFile())continue;
                $name=substr($file->getPathname(),strlen($root)+1);$files[$name]=hash_file('sha256',$file->getPathname());
                if(count($files)>5000)throw new RuntimeException('Snapshot de núcleo demasiado grande.');
            }
        }
        foreach(['bootstrap.php','index.php','config/app.php','config/database.php','.htaccess']as$name){if(!is_readable($root.'/'.$name))throw new RuntimeException('Snapshot de código incompleto.');$files[$name]=hash_file('sha256',$root.'/'.$name);}
        ksort($files);return $files;
    }
}
