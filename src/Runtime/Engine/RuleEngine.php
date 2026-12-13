<?php
declare(strict_types=1);

namespace RunDef\Runtime\Engine;

use RunDef\Knowledge\DefinitionReader;
use RunDef\Runtime\ExecutionContext;
use RuntimeException;

final class RuleEngine
{
    use \RunDef\Runtime\AuthorizesRuntime;
    private $repo;private $expressions;private $stack=[];
    public function __construct(DefinitionReader $repo,ExpressionEngine $expressions){$this->repo=$repo;$this->expressions=$expressions;}
    public function execute(string $code,array $arguments,ExecutionContext $context):array{
        $definition=$this->repo->require($code,'RULE');$this->checkPermission('runtime.rule.execute',$context,$definition['namespace'].'.'.$definition['code']);
        if(in_array($definition['id'],$this->stack,true))throw new RuntimeException("Recursión de reglas detectada en {$code}");
        $this->stack[]=$definition['id'];$ctx=$context;foreach($arguments as $k=>$v)$ctx=$ctx->withVariable((string)$k,$v);
        try{
            $condition=(bool)$this->expressions->evaluate($definition['payload']['when']??['type'=>'CONSTANT','value'=>true],$ctx);
            $branch=$condition?($definition['payload']['then']??['type'=>'CONSTANT','value'=>true]):($definition['payload']['else']??['type'=>'CONSTANT','value'=>false]);
            $result=$this->expressions->evaluate($branch,$ctx);
            return ['rule'=>$definition['namespace'].'.'.$definition['code'],'result'=>$result,'condition'=>$condition,'explanation'=>['node'=>$definition['payload']['when']??null,'value'=>$condition]];
        }finally{array_pop($this->stack);}
    }
}
