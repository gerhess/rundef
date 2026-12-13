<?php
declare(strict_types=1);

namespace RunDef\Runtime\Registry;

use RunDef\Support\Uuid;

final class CapabilityRegistry
{
    private $capabilities=[];
    public function __construct(){
        $this->register('NOW',function(){return date(DATE_ATOM);},['deterministic'=>false,'sideEffects'=>false]);
        $this->register('UUID',function(){return Uuid::v4();},['deterministic'=>false,'sideEffects'=>false]);
        $this->register('ROUND',function($value,$precision=2){return round((float)$value,(int)$precision);},['deterministic'=>true,'sideEffects'=>false]);
        $this->register('CONCAT',function(...$values){return implode('',array_map('strval',$values));},['deterministic'=>true,'sideEffects'=>false]);
        $this->register('LENGTH',function($value){return is_array($value)?count($value):mb_strlen((string)$value);},['deterministic'=>true,'sideEffects'=>false]);
    }
    public function register(string$code,callable$handler,array$contract=[]):void{$this->capabilities[$code]=['code'=>$code,'handler'=>$handler,'contract'=>array_merge(['sync'=>true,'async'=>false,'deterministic'=>false,'sideEffects'=>false],$contract)];}
    public function catalog():array{return array_map(function($x){unset($x['handler']);return$x;},array_values($this->capabilities));}
    public function call(string$code,array$args=[]){if(!isset($this->capabilities[$code]))throw new\RuntimeException("Capability no registrada: {$code}");return($this->capabilities[$code]['handler'])(...$args);}
}

