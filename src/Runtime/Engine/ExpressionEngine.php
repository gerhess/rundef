<?php
declare(strict_types=1);

namespace RunDef\Runtime\Engine;

use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\Registry\HandlerRegistry;
use RuntimeException;

final class ExpressionEngine
{
    private $handlers;
    private $functions;
    private $rules;
    private $queries;
    private $steps = 0;

    public function __construct(?HandlerRegistry $handlers = null)
    {
        $this->handlers = $handlers ?: new HandlerRegistry();
        $this->registerDefaults();
    }

    public function setFunctionEngine(FunctionEngine $functions): void { $this->functions = $functions; }
    public function setRuleEngine(RuleEngine $rules): void { $this->rules = $rules; }
    public function setQueryEngine(QueryEngine $queries): void { $this->queries = $queries; }

    public function evaluate($node, ExecutionContext $context, int $depth = 0)
    {
        if (!is_array($node) || !isset($node['type'])) return $node;
        if ($depth > (int)$context->get('max_depth', 64)) throw new RuntimeException('Profundidad máxima de expresión excedida.');
        if (++$this->steps > (int)$context->get('max_steps', 10000)) throw new RuntimeException('Presupuesto de ejecución excedido.');
        $handler = $this->handlers->resolve((string)$node['type']);
        return $handler($node, $context, $depth);
    }

    public function consumedSteps(): int { return $this->steps; }

    public function catalog(): array { return $this->handlers->catalog(); }

    private function registerDefaults(): void
    {
        $this->handlers->register('CONSTANT', function($n){ return $n['value'] ?? null; });
        $this->handlers->register('VARIABLE', function($n,$c){ return $c->variable((string)($n['name'] ?? '')); });
        $this->handlers->register('REFERENCE', function($n,$c){
            $path=(string)($n['path']??'');
            if($path==='row')return$c->variable('row');if(strpos($path,'row.')===0)return$this->resolvePath($c->variable('row'),substr($path,4));
            return$this->resolvePath($c->all(),$path);
        });
        $this->handlers->register('LOGICAL', function($n,$c,$d){
            $op=strtoupper($n['operator'] ?? 'AND'); $children=$n['children'] ?? [];
            if($op==='NOT') return !((bool)$this->evaluate($children[0] ?? null,$c,$d+1));
            if($op==='AND'){foreach($children as $child)if(!$this->evaluate($child,$c,$d+1))return false;return true;}
            if($op==='OR'){foreach($children as $child)if($this->evaluate($child,$c,$d+1))return true;return false;}
            throw new RuntimeException("Operador lógico no soportado: {$op}");
        });
        $this->handlers->register('COMPARISON', function($n,$c,$d){
            $l=$this->evaluate($n['left'] ?? null,$c,$d+1);$r=$this->evaluate($n['right'] ?? null,$c,$d+1);$op=strtoupper($n['operator'] ?? '=');
            if($op==='=')return$l==$r;if($op==='!=')return$l!=$r;if($op==='>')return$l>$r;if($op==='>=')return$l>=$r;if($op==='<')return$l<$r;if($op==='<=')return$l<=$r;
            if($op==='IN')return is_array($r)&&in_array($l,$r,true);if($op==='NOT_IN'||$op==='NOT IN')return is_array($r)&&!in_array($l,$r,true);
            if($op==='BETWEEN')return is_array($r)&&count($r)>=2&&$l>=$r[0]&&$l<=$r[1];
            if($op==='IS_NULL')return$l===null;if($op==='IS_NOT_NULL')return$l!==null;
            if($op==='CONTAINS')return is_array($l)?in_array($r,$l,true):strpos((string)$l,(string)$r)!==false;
            if($op==='STARTS_WITH')return strpos((string)$l,(string)$r)===0;
            if($op==='ENDS_WITH')return$r===''||substr((string)$l,-strlen((string)$r))===(string)$r;
            throw new RuntimeException("Comparador no soportado: {$op}");
        });
        $this->handlers->register('ARITHMETIC', function($n,$c,$d){
            $l=(float)$this->evaluate($n['left'] ?? 0,$c,$d+1);$r=(float)$this->evaluate($n['right'] ?? 0,$c,$d+1);$op=$n['operator'] ?? '+';
            if($op==='+')return $l+$r;if($op==='-')return $l-$r;if($op==='*')return $l*$r;if($op==='/'){if(abs($r)<1e-12)throw new RuntimeException('División por cero.');return $l/$r;}if($op==='%')return fmod($l,$r);throw new RuntimeException("Operador aritmético no soportado: {$op}");
        });
        $this->handlers->register('CONDITIONAL', function($n,$c,$d){return $this->evaluate($this->evaluate($n['condition'] ?? null,$c,$d+1)?($n['then']??null):($n['else']??null),$c,$d+1);});
        $this->handlers->register('FUNCTION_CALL', function($n,$c,$d){if(!$this->functions)throw new RuntimeException('FunctionEngine no configurado.');$args=[];foreach(($n['arguments']??[]) as $k=>$v)$args[$k]=$this->evaluate($v,$c,$d+1);return $this->functions->execute((string)$n['function'],$args,$c);});
        $this->handlers->register('RULE_CALL', function($n,$c,$d){if(!$this->rules)throw new RuntimeException('RuleEngine no configurado.');$args=[];foreach(($n['arguments']??[]) as $k=>$v)$args[$k]=$this->evaluate($v,$c,$d+1);$result=$this->rules->execute((string)$n['rule'],$args,$c);return $result['result'];});
        $this->handlers->register('QUERY_CALL', function($n,$c,$d){if(!$this->queries)throw new RuntimeException('QueryEngine no configurado.');$args=[];foreach(($n['parameters']??$n['arguments']??[]) as $k=>$v)$args[$k]=$this->evaluate($v,$c,$d+1);return $this->queries->execute((string)$n['query'],$args,$c);});
        $this->handlers->register('COLLECTION_OPERATION', function($n,$c,$d){
            $items=$this->evaluate($n['collection']??[],$c,$d+1);if(!is_array($items))$items=[];$op=strtoupper($n['operator']??'COUNT');
            if($op==='COUNT')return count($items);if($op==='FIRST')return $items?reset($items):null;if($op==='LAST')return $items?end($items):null;if($op==='DISTINCT')return array_values(array_unique($items,SORT_REGULAR));
            $values=[];foreach($items as $item){$cc=$c->withVariable((string)($n['item_variable']??'item'),$item);if($op==='FILTER'){if($this->evaluate($n['expression'],$cc,$d+1))$values[]=$item;}else{$values[]=$this->evaluate($n['expression'],$cc,$d+1);}}
            if($op==='FILTER'||$op==='MAP')return $values;if($op==='SUM')return array_sum($values);if($op==='ANY')return in_array(true,array_map('boolval',$values),true);if($op==='ALL')return !in_array(false,array_map('boolval',$values),true);throw new RuntimeException("Operación de colección no soportada: {$op}");
        });
    }

    private function resolvePath($source,string $path){foreach(explode('.',$path) as $part){if($part==='')continue;if(is_array($source)&&array_key_exists($part,$source))$source=$source[$part];elseif(is_object($source)&&isset($source->$part))$source=$source->$part;else return null;}return $source;}
}
