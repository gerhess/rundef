<?php
declare(strict_types=1);

namespace RunDef\Integration;

final class IntegrationWorker
{
    private $runtimeResolver;private $messages;private $gateway;private $connectors;
    public function __construct(IntegrationRepository$messages,IntegrationGateway$gateway,ConnectorEngine$connectors,?callable$runtimeResolver=null){$this->runtimeResolver=$runtimeResolver;$this->messages=$messages;$this->gateway=$gateway;$this->connectors=$connectors;}
    public function run(int$limit=20):array
    {
        $summary=['processed'=>0,'completed'=>0,'retried'=>0,'dead'=>0];foreach($this->messages->reserve($limit)as$message){$summary['processed']++;$start=microtime(true);try{$runtime=$this->runtimeResolver?($this->runtimeResolver)($message['request']['release_id']??null):['integration_gateway'=>$this->gateway,'connectors'=>$this->connectors];$result=$message['direction']==='INBOUND'?$runtime['integration_gateway']->processQueued($message):$runtime['connectors']->sendQueued($message);if($message['direction']==='OUTBOUND')$this->messages->complete($message['id'],$result);$this->messages->attempt($message['id'],'SUCCESS',$message['request'],$result,null,(int)((microtime(true)-$start)*1000));$summary['completed']++;}catch(\Throwable$error){$request=$message['request'];$retry=$request['operation']['retry']??[];$attempts=$error instanceof \RunDef\Core\Security\AuthorizationException?1:(int)($retry['attempts']??5);$delay=(int)($retry['delay_seconds']??60)*max(1,(int)$message['attempts']);$this->messages->attempt($message['id'],'ERROR',$request,null,$error,(int)((microtime(true)-$start)*1000));$this->messages->fail($message['id'],$error,$attempts,$delay);$updated=$this->messages->message($message['id']);$summary[$updated['status']==='DEAD'?'dead':'retried']++;}}return$summary;
    }
}
