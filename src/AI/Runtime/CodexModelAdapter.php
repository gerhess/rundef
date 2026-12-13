<?php
declare(strict_types=1);
namespace RunDef\AI\Runtime;
use RunDef\AI\CodexCliProvider;
final class CodexModelAdapter implements ModelAdapter
{
    public function capabilities():array{return['structured_output'=>true,'streaming'=>false,'tool_decisions'=>true,'native_tools'=>false,'hard_token_limit'=>false,'hard_cost_limit'=>false,'usage'=>'observed'];}
    public function generate(array $profile,array $request,array $config,int $deadline):array
    {
        if(!($config['allow_observed']??false))throw new InferenceException('UNSUPPORTED_BUDGET_POLICY','Codex observado está deshabilitado en el host.');
        try{return(new CodexCliProvider($config))->completeObserved(($profile['instructions']??'')."\n".($request['instructions']??''),$request['messages'],(new JsonSchema())->wire($request['output_schema']),$profile['model'],max(1,min($profile['timeout_seconds'],$deadline-time())),$config['required_version']);}
        catch(\Throwable $error){throw new InferenceException('CODEX_UNCONFIRMED','Codex CLI no confirmó una respuesta estructurada dentro de sus límites.',false);}
    }
}
