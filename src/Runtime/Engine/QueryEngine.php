<?php
declare(strict_types=1);

namespace RunDef\Runtime\Engine;

use RunDef\Knowledge\DefinitionReader;
use RunDef\Runtime\ExecutionContext;

final class QueryEngine
{
    use \RunDef\Runtime\AuthorizesRuntime;
    private $repo;private $data;private $expressions;
    public function __construct(DefinitionReader$repo,DataEngine$data,ExpressionEngine$expressions){$this->repo=$repo;$this->data=$data;$this->expressions=$expressions;}
    public function execute(string$code,array$params,ExecutionContext$context):array{
        $def=$this->repo->require($code,'QUERY');$this->checkPermission('runtime.query.execute',$context,$def['namespace'].'.'.$def['code']);$p=$def['payload'];$ctx=$context;foreach($params as$k=>$v)$ctx=$ctx->withVariable((string)$k,$v);
        $limit=max(1,min(100,(int)($params['_limit']??$p['limit']??100)));$offset=max(0,(int)($params['_offset']??0));
        $simple=empty($p['filter'])&&empty($p['sort'])&&empty($p['group_by'])&&empty($p['measures']);
        $rows=$this->data->list((string)$p['source'],$ctx,$simple?$limit:(int)($p['fetch_limit']??500),$simple?$offset:0);
        if($simple)return$rows;
        if(!empty($p['filter']))$rows=array_values(array_filter($rows,function($row)use($p,$ctx){return(bool)$this->expressions->evaluate($p['filter'],$ctx->withVariable('row',$row));}));
        foreach(array_reverse($p['sort']??[])as$sort){usort($rows,function($a,$b)use($sort){$cmp=($a[$sort['field']]??null)<=>($b[$sort['field']]??null);return strtoupper($sort['direction']??'ASC')==='DESC'?-$cmp:$cmp;});}
        if(!empty($p['group_by'])||!empty($p['measures']))return$this->aggregate($rows,$p['group_by']??[], $p['measures']??[]);
        return array_slice($rows,$offset,$limit);
    }
    private function aggregate(array$rows,array$groups,array$measures):array{$buckets=[];foreach($rows as$row){$parts=[];foreach($groups as$g)$parts[]=(string)($row[$g]??'');$key=json_encode($parts);if(!isset($buckets[$key])){$buckets[$key]=['rows'=>[],'group'=>[]];foreach($groups as$i=>$g)$buckets[$key]['group'][$g]=$parts[$i];}$buckets[$key]['rows'][]=$row;}$out=[];foreach($buckets as$b){$item=$b['group'];foreach($measures as$m){$op=strtoupper($m['operator']??'COUNT');$field=$m['field']??null;$vals=$field?array_map(function($r)use($field){return(float)($r[$field]??0);},$b['rows']):[];$item[$m['as']??strtolower($op)]=($op==='COUNT'?count($b['rows']):($op==='SUM'?array_sum($vals):($op==='AVG'?(count($vals)?array_sum($vals)/count($vals):0):($op==='MIN'?($vals?min($vals):null):($op==='MAX'?($vals?max($vals):null):null)))));}$out[]=$item;}return$out;}
}

