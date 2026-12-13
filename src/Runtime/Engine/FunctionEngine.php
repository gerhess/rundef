<?php
declare(strict_types=1);

namespace RunDef\Runtime\Engine;

use RunDef\Knowledge\DefinitionReader;
use RunDef\Runtime\ExecutionContext;
use RuntimeException;

final class FunctionEngine
{
    use \RunDef\Runtime\AuthorizesRuntime;
    private $repo; private $expressions; private $cache=[]; private $stack=[];
    public function __construct(DefinitionReader $repo,ExpressionEngine $expressions){$this->repo=$repo;$this->expressions=$expressions;}
    public function execute(string $code,array $arguments,ExecutionContext $context){
        $definition=$this->repo->require($code,'FUNCTION');$this->checkPermission('runtime.function.execute',$context,$definition['namespace'].'.'.$definition['code']);$key=$definition['id'].':'.md5(json_encode($arguments));
        if(!empty($definition['payload']['cacheable'])&&array_key_exists($key,$this->cache))return $this->cache[$key];
        if(in_array($definition['id'],$this->stack,true))throw new RuntimeException("Recursión detectada en {$code}");
        $this->stack[]=$definition['id'];$ctx=$context;foreach($arguments as $name=>$value)$ctx=$ctx->withVariable((string)$name,$value);
        try{$result=$this->expressions->evaluate($definition['payload']['expression']??null,$ctx);if(!empty($definition['payload']['cacheable']))$this->cache[$key]=$result;return $result;}finally{array_pop($this->stack);}
    }
}

