<?php
declare(strict_types=1);

namespace RunDef\Integration;

use RunDef\Knowledge\DefinitionReader;
use RuntimeException;

final class IntegrationSpecification
{
    private $definitions;
    public function __construct(DefinitionReader$definitions){$this->definitions=$definitions;}

    public function openApi(string$baseUrl=''):array
    {
        $paths=[];foreach($this->definitions->list('API_ENDPOINT')as$definition){if(($definition['status']??'')!=='PUBLISHED')continue;$p=$definition['payload'];$path='/api/external/'.ltrim((string)($p['path']??$definition['code']),'/');$method=strtolower((string)($p['method']??'post'));$formats=array_map('strtoupper',$p['formats']??['JSON']);$content=[];foreach($formats as$format)$content[$this->mime($format)]=['schema'=>$this->schema($p['request_contract']??null)];$paths[$path][$method]=['operationId'=>$definition['namespace'].'.'.$definition['code'],'summary'=>$definition['name'],'description'=>$definition['description']??'','requestBody'=>['required'=>true,'content'=>$content],'responses'=>['200'=>['description'=>'Ejecución completada'],'202'=>['description'=>'Aceptado para procesamiento asincrónico'],'400'=>['description'=>'Solicitud inválida'],'401'=>['description'=>'No autenticado'],'429'=>['description'=>'Límite excedido']]];}
        return['openapi'=>'3.0.3','info'=>['title'=>'RunDef External API','version'=>'1.0.0'],'servers'=>[['url'=>rtrim($baseUrl,'/')]],'paths'=>$paths];
    }

    public function wsdl(string$reference,string$baseUrl=''):string
    {
        $definition=$this->definitions->require($reference,'API_ENDPOINT');$p=$definition['payload'];if(!in_array('SOAP',array_map('strtoupper',$p['formats']??[]),true))throw new RuntimeException('El endpoint no publica SOAP.');$service=$definition['code'];$urn='urn:rundef:'.$definition['namespace'].':'.$service;$operations=$p['operations']??[['name'=>$service]];$messages=$port='';foreach($operations as$operation){$name=$operation['name']??$operation['code']??'Operation';$messages.='<message name="'.$name.'Request"><part name="parameters" element="tns:'.$name.'"/></message><message name="'.$name.'Response"><part name="parameters" element="tns:'.$name.'Response"/></message>';$port.='<operation name="'.$name.'"><input message="tns:'.$name.'Request"/><output message="tns:'.$name.'Response"/></operation>';}$location=rtrim($baseUrl,'/').'/api/external/'.ltrim((string)($p['path']??$service),'/');return'<?xml version="1.0" encoding="UTF-8"?><definitions xmlns="http://schemas.xmlsoap.org/wsdl/" xmlns:soap="http://schemas.xmlsoap.org/wsdl/soap/" xmlns:tns="'.$urn.'" targetNamespace="'.$urn.'">'.$messages.'<portType name="'.$service.'PortType">'.$port.'</portType><binding name="'.$service.'Binding" type="tns:'.$service.'PortType"><soap:binding transport="http://schemas.xmlsoap.org/soap/http" style="document"/></binding><service name="'.$service.'Service"><port name="'.$service.'Port" binding="tns:'.$service.'Binding"><soap:address location="'.$location.'"/></port></service></definitions>';
    }

    private function schema($reference):array{if(!$reference)return['type'=>'object'];$contract=is_array($reference)?$reference:$this->definitions->require((string)$reference,'CONTRACT')['payload'];return is_array($contract['schema']??null)?$contract['schema']:['type'=>'object'];}
    private function mime(string$format):string{return['XML'=>'application/xml','SOAP'=>'application/soap+xml','FORM'=>'application/x-www-form-urlencoded'][$format]??'application/json';}
}
