<?php
declare(strict_types=1);
namespace RunDef\MCP;
use RunDef\Runtime\ExecutionContext;
final class ToolMachine
{
    public function __construct(private \RunDef\Core\Database\Database $db){}
    public function enter(string $reference,array $arguments,?string $resultVariable,array &$state,ExecutionContext $context,array $graph,array $run,?int $agentFrame=null):void
    {
        $count=$this->db->fetchOne("SELECT COUNT(*) AS n FROM process_run_effects WHERE instance_id=:id AND JSON_UNQUOTE(JSON_EXTRACT(request_json,'$.kind'))='mcp'",['id'=>$run['instance_id']]);if((int)$count['n']>=20)throw new \RuntimeException('Límite de 20 llamadas MCP por ejecución agotado.');
        $request=$graph['mcp_tools']->prepare($reference,$arguments,$context);$request['result_variable']=$resultVariable;
        if($agentFrame!==null){$request['agent_mcp_frame']=$agentFrame;$agent=$graph['runtime_definitions']->require($state['frames'][$agentFrame]['reference'],'AGENT');foreach($agent['payload']['tools']as$tool)if($tool['name']===$state['frames'][$agentFrame]['decision']['decision']['tool'])$request['agent_output_schema']=$tool['output_schema'];}
        $state['frames'][]=['kind'=>'mcp','phase'=>'review','request'=>$request,'steps'=>[],'index'=>0];
    }
    public function transition(array &$state,ExecutionContext &$context,array $graph,array $run):array
    {
        $frame=&$state['frames'][count($state['frames'])-1];$request=$frame['request'];$graph['mcp_tools']->verify($request,$context);
        if($frame['phase']==='review'){
            $waiting=['kind'=>'APPROVAL','request'=>['tool'=>$request['tool_reference'],'server'=>$request['server'],'tool_name'=>$request['tool_name'],'catalog_digest'=>$request['catalog_digest'],'server_digest'=>$request['server_digest'],'binding_digest'=>$request['binding_digest'],'arguments_json'=>$request['arguments_json'],'artifact_policy'=>$request['artifact_policy']??null],
                'result_variable'=>null,'deadline'=>min((int)$run['deadline_epoch'],time()+600),'ordinal'=>$state['used'],'allow_self_approval'=>false,'required_permission'=>'mcp.tools.approve','permission_resource'=>$request['tool_reference']];
            $waiting['digest']=ServerMetadata::digest([$run['instance_id'],$run['release_id'],$waiting]);$state['waiting']=$waiting;$frame['request']['approval_digest']=$waiting['digest'];$frame['phase']='dispatch';
            return['status'=>'APPROVAL','available'=>$waiting['deadline'],'result'=>null,'kind'=>'MCP_APPROVAL','detail'=>['tool'=>$request['tool_reference']]];
        }
        array_pop($state['frames']);return['status'=>'RUNNING','available'=>time(),'result'=>null,'kind'=>'MCP_DISPATCH','detail'=>['tool'=>$request['tool_reference']],'effect'=>$request];
    }
}
