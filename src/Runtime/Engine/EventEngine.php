<?php
declare(strict_types=1);

namespace RunDef\Runtime\Engine;

use RunDef\Knowledge\DefinitionReader;
use RunDef\Runtime\ExecutionContext;
use RuntimeException;

final class EventEngine
{
    use \RunDef\Runtime\AuthorizesRuntime;
    private $listeners=[];
    private $repo;
    private $processes;
    private $stack=[];
    public function __construct(?DefinitionReader $repo=null){$this->repo=$repo;}
    public function setProcessEngine(ProcessEngine $processes):void{$this->processes=$processes;}
    public function subscribe(string$event,callable$listener):void{$this->listeners[$event][]=$listener;}
    public function emit(string$event,array$payload,ExecutionContext$context):array{
        $definition=$this->repo?$this->repo->find($event,'EVENT'):null;$reference=$definition?($definition['namespace'].'.'.$definition['code']):$event;$this->checkPermission('runtime.event.emit',$context,$reference);
        if(in_array($event,$this->stack,true))throw new RuntimeException("Recursión de eventos detectada en {$event}");
        $this->stack[]=$event;$results=[];
        try{
            foreach($this->listeners[$event]??[]as$listener)$results[]=$listener($payload,$context);
            if($this->repo&&$this->processes){$definition=$this->repo->find($event,'EVENT');foreach($definition['payload']['handlers']??[]as$process)$results[]=$this->processes->execute((string)$process,$payload,$context);}
            return$results;
        }finally{array_pop($this->stack);}
    }
}
