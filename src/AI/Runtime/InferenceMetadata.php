<?php
declare(strict_types=1);
namespace RunDef\AI\Runtime;

final class InferenceMetadata
{
    public function validate(string $type,array $payload):void
    {
        $schema=new JsonSchema();
        if($type==='LLM_MODEL'){
            $this->keys($payload,['provider','model','secret_ref','instructions','max_input_tokens','max_output_tokens','context_window','timeout_seconds','attempts','stream','tariff','budget_policy']);
            if(!in_array($payload['provider']??'', ['openai','anthropic','codex_cli'],true))throw new \RuntimeException('Proveedor LLM no registrado.');
            if(!is_string($payload['model']??null)||!preg_match('/^[a-zA-Z0-9_.:-]{1,180}$/',$payload['model']))throw new \RuntimeException('Modelo inválido.');
            $codex=$payload['provider']==='codex_cli';
            if($codex&&(isset($payload['secret_ref'])||isset($payload['tariff'])))throw new \RuntimeException('Codex usa la sesión del host y no una clave ni tarifa API.');
            if(!$codex&&(!is_string($payload['secret_ref']??null)||!preg_match('/^secret:[a-zA-Z0-9_.-]{1,120}$/',$payload['secret_ref'])))throw new \RuntimeException('Referencia de credencial inválida.');
            if(!is_string($payload['instructions']??'')||mb_strlen($payload['instructions']??'')>20000)throw new \RuntimeException('Instrucciones inválidas.');
            foreach(['max_input_tokens'=>[1,100000],'max_output_tokens'=>[16,8192],'context_window'=>[17,200000],'timeout_seconds'=>[1,$codex?120:25],'attempts'=>[1,3]]as$key=>$range)$this->integer($payload[$key]??($key==='attempts'?1:null),$range[0],$range[1],$key);
            if($payload['max_input_tokens']+$payload['max_output_tokens']>$payload['context_window'])throw new \RuntimeException('Las reservas de entrada/salida exceden el contexto.');
            if(isset($payload['stream'])&&!is_bool($payload['stream']))throw new \RuntimeException('stream debe ser booleano.');
            if($codex&&($payload['stream']??false))throw new \RuntimeException('Codex no expone streaming parcial en este runtime.');
            if($codex){if(($payload['budget_policy']??'STRICT')!=='OBSERVED'||($payload['attempts']??1)!==1)throw new \RuntimeException('Codex requiere budget_policy=OBSERVED y un único intento.');return;}
            if(isset($payload['budget_policy'])&&$payload['budget_policy']!=='STRICT')throw new \RuntimeException('Las APIs usan política STRICT.');
            $tariff=$payload['tariff']??[];$this->keys($tariff,['version','currency','input_microusd_per_token','output_microusd_per_token']);
            if(!is_string($tariff['version']??null)||$tariff['version']===''||strlen($tariff['version'])>120||($tariff['currency']??'')!=='USD')throw new \RuntimeException('Tarifa versionada USD obligatoria.');
            foreach(['input_microusd_per_token','output_microusd_per_token']as$key)$this->integer($tariff[$key]??null,0,100000,$key);
        }
        if($type==='AGENT'){
            $this->keys($payload,['model_profile','instructions','input_schema','output_schema','tools','max_iterations','budget','skills']);
            if(!is_string($payload['model_profile']??null)||$payload['model_profile']==='')throw new \RuntimeException('Falta perfil de modelo del agente.');
            if(!is_string($payload['instructions']??null)||mb_strlen($payload['instructions'])>20000)throw new \RuntimeException('Instrucciones de agente inválidas.');
            $schema->check($payload['input_schema']??[]);$schema->check($payload['output_schema']??[]);
            $this->integer($payload['max_iterations']??null,1,10,'max_iterations');$this->budget($payload['budget']??[]);
            if(!is_array($payload['tools']??null)||!array_is_list($payload['tools'])||count($payload['tools'])>12)throw new \RuntimeException('Lista de herramientas inválida.');
            $skills=$payload['skills']??[];if(!is_array($skills)||!array_is_list($skills)||count($skills)>4)throw new \RuntimeException('Lista de skills inválida.');$seen=[];foreach($skills as$skill){if(!is_string($skill)||strlen($skill)>255||!preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/',$skill)||isset($seen[$skill]))throw new \RuntimeException('Referencia de skill inválida o repetida.');$seen[$skill]=true;}
            $names=[];
            foreach($payload['tools']as$tool){
                $this->keys($tool,['name','description','kind','reference','input_schema','output_schema','approval_required']);
                if(!is_string($tool['name']??null)||!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/',$tool['name'])||isset($names[$tool['name']]))throw new \RuntimeException('Nombre de herramienta inválido o repetido.');$names[$tool['name']]=true;
                if(!in_array($tool['kind']??'', ['definition.read','data.list','data.create','data.update','data.delete','function.execute','rule.execute','query.execute','mcp.call'],true))throw new \RuntimeException('Herramienta interna no habilitada.');
                if(!is_string($tool['reference']??null)||$tool['reference']==='')throw new \RuntimeException('Falta referencia de herramienta.');
                if(isset($tool['approval_required'])&&!is_bool($tool['approval_required']))throw new \RuntimeException('approval_required inválido.');
                if($tool['kind']==='mcp.call'&&($tool['approval_required']??false)!==true)throw new \RuntimeException('Las herramientas MCP requieren aprobación.');
                if(str_starts_with($tool['kind'],'data.')&&$tool['kind']!=='data.list'&&($tool['approval_required']??false)!==true)throw new \RuntimeException('Las escrituras de agentes requieren aprobación.');
                if(!is_string($tool['description']??'')||mb_strlen($tool['description']??'')>2000)throw new \RuntimeException('Descripción de herramienta inválida.');
                $schema->check($tool['input_schema']??[]);$schema->check($tool['output_schema']??[]);
            }
        }
    }
    public function protectDraft(string $type,array $payload):void
    {
        if($type==='LLM_MODEL'){
            $this->keys($payload,['provider','model','secret_ref','instructions','max_input_tokens','max_output_tokens','context_window','timeout_seconds','attempts','stream','tariff','budget_policy']);
            if(isset($payload['secret_ref'])&&$payload['secret_ref']!==''&&(!is_string($payload['secret_ref'])||!preg_match('/^secret:[a-zA-Z0-9_.-]{1,120}$/',$payload['secret_ref'])))throw new \RuntimeException('Guardá la credencial en la bóveda y usá secret:codigo; no pegues claves en metadatos.');
        }
        if($type==='AGENT')$this->keys($payload,['model_profile','instructions','input_schema','output_schema','tools','max_iterations','budget','skills']);
    }
    public function budget(array $budget):void
    {
        $this->keys($budget,['max_tokens','max_cost_microusd','max_calls','enforcement']);
        if(!in_array($budget['enforcement']??'STRICT',['STRICT','OBSERVED'],true))throw new \RuntimeException('Política de presupuesto inválida.');
        $this->integer($budget['max_tokens']??null,1,1000000,'max_tokens');$this->integer($budget['max_cost_microusd']??null,0,10000000,'max_cost_microusd');$this->integer($budget['max_calls']??null,1,30,'max_calls');
    }
    private function keys(array $payload,array $allowed):void{foreach(array_keys($payload)as$key)if(!in_array($key,$allowed,true))throw new \RuntimeException('Propiedad IA no permitida: '.$key);}
    private function integer($value,int $min,int $max,string $name):void{if(!is_int($value)||$value<$min||$value>$max)throw new \RuntimeException($name.' debe estar entre '.$min.' y '.$max.'.');}
}
