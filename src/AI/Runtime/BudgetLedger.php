<?php
declare(strict_types=1);
namespace RunDef\AI\Runtime;
use RunDef\Core\Database\Database;
use RunDef\Support\Uuid;

/** Reservations count against every ancestor; crashes never release a possibly charged call. */
final class BudgetLedger
{
    public function __construct(private Database $db){}
    public function create(string $id,string $run,array $limits,?string $parent=null):void
    {
        (new InferenceMetadata())->budget($limits);
        $enforcement=$limits['enforcement']??'STRICT';
        if($parent){$row=$this->db->fetchOne('SELECT * FROM ai_execution_budgets WHERE id=:id AND instance_id=:run FOR UPDATE',['id'=>$parent,'run'=>$run]);if(!$row)throw new InferenceException('BUDGET_EXCEEDED','Falta presupuesto padre.');$enforcement=$row['enforcement']==='STRICT'?'STRICT':($limits['enforcement']??'OBSERVED');}
        $this->db->execute('INSERT INTO ai_execution_budgets(id,instance_id,parent_id,enforcement,max_tokens,max_cost_microusd,max_calls,created_at) VALUES(:id,:run,:parent,:enforcement,:tokens,:cost,:calls,NOW())',[
            'id'=>$id,'run'=>$run,'parent'=>$parent,'enforcement'=>$enforcement,'tokens'=>$limits['max_tokens'],'cost'=>$limits['max_cost_microusd'],'calls'=>$limits['max_calls']]);
    }
    public function reserve(string $run,string $effectId,string $token,string $budgetId,string $reference,array $profile):string
    {
        return$this->db->transaction(function()use($run,$effectId,$token,$budgetId,$reference,$profile):string{
            $effect=$this->db->fetchOne('SELECT status,lease_token,lease_until FROM process_run_effects WHERE id=:id AND instance_id=:run FOR UPDATE',['id'=>$effectId,'run'=>$run]);
            if(!$effect||$effect['status']!=='STARTED'||!hash_equals($effect['lease_token'],$token)||time()>=(int)$effect['lease_until'])throw new InferenceException('DEADLINE_EXCEEDED','El intento ya no tiene lease vigente.');
            $budget=$this->db->fetchOne('SELECT * FROM ai_execution_budgets WHERE id=:id AND instance_id=:run',['id'=>$budgetId,'run'=>$run]);if(!$budget)throw new InferenceException('BUDGET_EXCEEDED','El proceso requiere ai_budget explícito.');
            $ids=empty($budget['parent_id'])?[$budgetId]:[$budget['parent_id'],$budgetId];
            $tokens=$profile['max_input_tokens']+$profile['max_output_tokens'];$tariff=$profile['tariff'];$cost=$profile['max_input_tokens']*$tariff['input_microusd_per_token']+$profile['max_output_tokens']*$tariff['output_microusd_per_token'];
            foreach($ids as$id){
                $row=$this->db->fetchOne('SELECT * FROM ai_execution_budgets WHERE id=:id AND instance_id=:run FOR UPDATE',['id'=>$id,'run'=>$run]);
                if(($profile['provider']??'')==='codex_cli'&&($row['enforcement']??'STRICT')!=='OBSERVED')throw new InferenceException('UNSUPPORTED_BUDGET_POLICY','Codex no puede utilizarse con presupuesto estricto.');
                if(!$row||(int)$row['reserved_tokens']+$tokens>(int)$row['max_tokens']||(int)$row['reserved_cost_microusd']+$cost>(int)$row['max_cost_microusd']||(int)$row['calls_used']>=(int)$row['max_calls'])throw new InferenceException('BUDGET_EXCEEDED','La reserva excede tokens, costo o llamadas disponibles.');
                $this->db->execute('UPDATE ai_execution_budgets SET reserved_tokens=reserved_tokens+:tokens,reserved_cost_microusd=reserved_cost_microusd+:cost,calls_used=calls_used+1 WHERE id=:id',['id'=>$id,'tokens'=>$tokens,'cost'=>$cost]);
            }
            $id=Uuid::v4();$this->db->execute("INSERT INTO ai_inference_calls(id,instance_id,effect_id,budget_id,provider,model_reference,model_name,status,reserved_tokens,reserved_cost_microusd,charged_tokens,charged_cost_microusd,tariff_json,cost_status,created_at) VALUES(:id,:run,:effect,:budget,:provider,:reference,:model,'RESERVED',:tokens,:cost,:charged_tokens,:charged_cost,:tariff,:cost_status,NOW())",[
                'id'=>$id,'run'=>$run,'effect'=>$effectId,'budget'=>$budgetId,'provider'=>$profile['provider'],'reference'=>$reference,'model'=>$profile['model'],'tokens'=>$tokens,'cost'=>$cost,'charged_tokens'=>$tokens,'charged_cost'=>$cost,'tariff'=>json_encode($tariff,JSON_THROW_ON_ERROR),'cost_status'=>$profile['provider']==='codex_cli'?'UNKNOWN_PLAN':'TARIFF_ESTIMATE']);
            return$id;
        });
    }
    public function settle(string $id,?array $usage,string $status,?string $providerId=null,?string $error=null):void
    {
        $this->db->transaction(function()use($id,$usage,$status,$providerId,$error):void{
            $call=$this->db->fetchOne('SELECT * FROM ai_inference_calls WHERE id=:id FOR UPDATE',['id'=>$id]);if(!$call||$call['status']!=='RESERVED')return;
            $tokens=(int)$call['reserved_tokens'];$cost=(int)$call['reserved_cost_microusd'];
            if($usage!==null){
                $tariff=json_decode($call['tariff_json'],true,512,JSON_THROW_ON_ERROR);$actual=$usage['input_tokens']+$usage['output_tokens'];$actualCost=$usage['input_tokens']*$tariff['input_microusd_per_token']+$usage['output_tokens']*$tariff['output_microusd_per_token'];
                if($call['provider']==='codex_cli'||($actual<=$tokens&&$actualCost<=$cost)){$tokens=$actual;$cost=$actualCost;}else{$status='POLICY_BREACH';$error='USAGE_EXCEEDS_RESERVATION';}
            }
            $budget=$this->db->fetchOne('SELECT parent_id FROM ai_execution_budgets WHERE id=:id',['id'=>$call['budget_id']]);
            $ids=empty($budget['parent_id'])?[$call['budget_id']]:[$budget['parent_id'],$call['budget_id']];
            foreach($ids as$budgetId)$this->db->execute('UPDATE ai_execution_budgets SET reserved_tokens=reserved_tokens-:tokens,reserved_cost_microusd=reserved_cost_microusd-:cost WHERE id=:id',['id'=>$budgetId,'tokens'=>(int)$call['reserved_tokens']-$tokens,'cost'=>(int)$call['reserved_cost_microusd']-$cost]);
            $this->db->execute('UPDATE ai_inference_calls SET status=:status,charged_tokens=:tokens,charged_cost_microusd=:cost,usage_json=:usage,provider_request_id=:provider,error_code=:error,finished_at=NOW() WHERE id=:id',[
                'id'=>$id,'status'=>$status,'tokens'=>$tokens,'cost'=>$cost,'usage'=>$usage===null?null:json_encode($usage,JSON_THROW_ON_ERROR),'provider'=>$providerId===null?null:substr($providerId,0,255),'error'=>$error]);
        });
    }
    public function report(string $run):array
    {
        $budgets=$this->db->fetchAll('SELECT id,parent_id,enforcement,max_tokens,max_cost_microusd,max_calls,reserved_tokens,reserved_cost_microusd,calls_used FROM ai_execution_budgets WHERE instance_id=:id ORDER BY parent_id,id',['id'=>$run]);
        $calls=$this->db->fetchAll('SELECT id,effect_id,provider,model_reference,model_name,status,reserved_tokens,reserved_cost_microusd,charged_tokens,charged_cost_microusd,cost_status,usage_json,provider_request_id,error_code,created_at,finished_at FROM ai_inference_calls WHERE instance_id=:id ORDER BY created_at,id',['id'=>$run]);
        $unpriced=0;foreach($calls as&$call)if($call['cost_status']==='UNKNOWN_PLAN'){$call['reserved_cost_microusd']=null;$call['charged_cost_microusd']=null;$unpriced++;}unset($call);
        return['budgets'=>$budgets,'calls'=>$calls,'unpriced_calls'=>$unpriced,'cost_complete'=>$unpriced===0];
    }
}
