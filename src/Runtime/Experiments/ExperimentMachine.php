<?php
declare(strict_types=1);
namespace RunDef\Runtime\Experiments;
use RunDef\AI\Build\BundlePolicy;
use RunDef\Runtime\ExecutionContext;
final class ExperimentMachine
{
    public function __construct(private \RunDef\Core\Database\Database $db){}
    public function enter(string $reference,string $code,array $input,?string $variable,array &$state,ExecutionContext $context,array $graph,array $run): void
    {
        $request=$graph['experiments']->prepare($reference,$code,$input,$context);
        $count=$this->db->fetchOne("SELECT COUNT(*) AS n FROM process_run_effects WHERE instance_id=:id AND JSON_UNQUOTE(JSON_EXTRACT(request_json,'$.kind'))='experiment'",['id'=>$run['instance_id']]);
        if((int)$count['n']>=$request['limits']['max_executions']||(int)$count['n']>=4)throw new ExperimentFailure('EXECUTION_LIMIT');
        $request['result_variable']=$variable;$state['frames'][]=['kind'=>'experiment','phase'=>'review','request'=>$request,'steps'=>[],'index'=>0];
    }
    public function transition(array &$state,ExecutionContext &$context,array $graph,array $run): array
    {
        $frame=&$state['frames'][count($state['frames'])-1];$request=$frame['request'];$graph['experiments']->verify($request,$context);
        if($frame['phase']==='review'){
            $waiting=['kind'=>'APPROVAL','request'=>['experiment'=>$request['experiment_reference'],'code'=>$request['code'],'code_sha256'=>$request['code_sha256'],'input'=>$request['input'],'input_sha256'=>$request['input_sha256'],'limits'=>$request['limits'],'definition_digest'=>$request['definition_digest']],
                'result_variable'=>null,'deadline'=>min((int)$run['deadline_epoch'],time()+600),'ordinal'=>$state['used'],'allow_self_approval'=>false,'required_permission'=>'experiments.approve','permission_resource'=>$request['experiment_reference']];
            $waiting['digest']=BundlePolicy::digest([$run['instance_id'],$run['release_id'],$waiting]);$state['waiting']=$waiting;$frame['request']['approval_digest']=$waiting['digest'];$frame['phase']='dispatch';
            return ['status'=>'APPROVAL','available'=>$waiting['deadline'],'result'=>null,'kind'=>'EXPERIMENT_APPROVAL','detail'=>['experiment'=>$request['experiment_reference'],'code_sha256'=>$request['code_sha256']]];
        }
        array_pop($state['frames']);return ['status'=>'RUNNING','available'=>time(),'result'=>null,'kind'=>'EXPERIMENT_DISPATCH','detail'=>['experiment'=>$request['experiment_reference']],'effect'=>$request];
    }
}
