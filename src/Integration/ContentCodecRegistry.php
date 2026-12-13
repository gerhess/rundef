<?php
declare(strict_types=1);

namespace RunDef\Integration;

use DOMDocument;
use DOMElement;
use RuntimeException;
use SimpleXMLElement;

final class ContentCodecRegistry
{
    public function formatFor(?string$contentType):string
    {
        $type=strtolower(trim(explode(';',(string)$contentType)[0]));if(strpos($type,'soap')!==false)return'SOAP';if(strpos($type,'xml')!==false)return'XML';if($type==='application/x-www-form-urlencoded')return'FORM';return'JSON';
    }
    public function decode(string$format,string$raw):array
    {
        $format=strtoupper($format);if($format==='JSON'){if(trim($raw)==='')return[];$data=json_decode($raw,true);if(!is_array($data))throw new RuntimeException('JSON de integración inválido.');return$data;}
        if($format==='FORM'){parse_str($raw,$data);return$data;}
        if($format==='XML')return$this->decodeXml($raw);
        if($format==='SOAP')return$this->decodeSoap($raw);
        throw new RuntimeException("Formato no soportado: {$format}");
    }
    public function encode(string$format,$data,array$options=[]):array
    {
        $format=strtoupper($format);if($format==='JSON')return['body'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'content_type'=>'application/json'];
        if($format==='FORM')return['body'=>http_build_query((array)$data),'content_type'=>'application/x-www-form-urlencoded'];
        if($format==='XML')return['body'=>$this->encodeXml((array)$data,$options['root']??'response',$options['namespace']??null),'content_type'=>'application/xml'];
        if($format==='SOAP'){ $version=(string)($options['soap_version']??'1.1');return['body'=>$this->encodeSoap((array)$data,$options),'content_type'=>$version==='1.2'?'application/soap+xml':'text/xml'];}
        throw new RuntimeException("Formato no soportado: {$format}");
    }
    private function decodeXml(string$raw):array
    {
        libxml_use_internal_errors(true);$xml=simplexml_load_string($raw,SimpleXMLElement::class,LIBXML_NOCDATA|LIBXML_NOBLANKS);if($xml===false)throw new RuntimeException('XML de integración inválido.');return[$xml->getName()=>$this->xmlNode($xml)];
    }
    private function decodeSoap(string$raw):array
    {
        $document=new DOMDocument();libxml_use_internal_errors(true);if(!$document->loadXML($raw,LIBXML_NONET|LIBXML_NOBLANKS))throw new RuntimeException('Envelope SOAP inválido.');$bodies=$document->getElementsByTagNameNS('*','Body');if($bodies->length!==1)throw new RuntimeException('El mensaje SOAP no contiene un Body válido.');$operation=null;foreach($bodies->item(0)->childNodes as$node)if($node instanceof DOMElement){$operation=$node;break;}if(!$operation)throw new RuntimeException('El Body SOAP no contiene una operación.');$simple=simplexml_import_dom($operation);return['operation'=>$operation->localName,'namespace'=>$operation->namespaceURI,'payload'=>$this->xmlNode($simple),'soap_headers'=>$this->soapHeaders($document)];
    }
    private function soapHeaders(DOMDocument$document):array{$result=[];$headers=$document->getElementsByTagNameNS('*','Header');if(!$headers->length)return$result;foreach($headers->item(0)->childNodes as$node)if($node instanceof DOMElement)$result[$node->localName]=$node->textContent;return$result;}
    private function xmlNode(SimpleXMLElement$node)
    {
        $children=$node->children();$attributes=[];foreach($node->attributes()as$key=>$value)$attributes['@'.$key]=(string)$value;if(!$children->count())return$attributes?$attributes+['#text'=>(string)$node]:(string)$node;$result=$attributes;foreach($children as$key=>$child){$value=$this->xmlNode($child);if(array_key_exists($key,$result)){$result[$key]=$this->isList($result[$key]??[])?$result[$key]:[$result[$key]];$result[$key][]=$value;}else$result[$key]=$value;}return$result;
    }
    private function encodeXml(array$data,string$root,?string$namespace=null):string
    {
        $document=new DOMDocument('1.0','UTF-8');$document->formatOutput=true;$element=$namespace?$document->createElementNS($namespace,$root):$document->createElement($root);$document->appendChild($element);$this->appendXml($document,$element,$data);return(string)$document->saveXML();
    }
    private function appendXml(DOMDocument$document,DOMElement$parent,$value):void
    {
        foreach((array)$value as$key=>$item){if(strpos((string)$key,'@')===0){$parent->setAttribute(substr((string)$key,1),(string)$item);continue;}if($key==='#text'){$parent->appendChild($document->createTextNode((string)$item));continue;}if(is_int($key))$key='item';if(is_array($item)&&$this->isList($item)){foreach($item as$entry){$child=$document->createElement((string)$key);$parent->appendChild($child);$this->appendXml($document,$child,$entry);}}else{$child=$document->createElement((string)$key);$parent->appendChild($child);if(is_array($item))$this->appendXml($document,$child,$item);elseif($item!==null)$child->appendChild($document->createTextNode(is_bool($item)?($item?'true':'false'):(string)$item));}}
    }
    private function encodeSoap(array$data,array$options):string
    {
        $version=(string)($options['soap_version']??'1.1');$envelopeNs=$version==='1.2'?'http://www.w3.org/2003/05/soap-envelope':'http://schemas.xmlsoap.org/soap/envelope/';$document=new DOMDocument('1.0','UTF-8');$document->formatOutput=true;$envelope=$document->createElementNS($envelopeNs,'soap:Envelope');$body=$document->createElementNS($envelopeNs,'soap:Body');$operation=$document->createElementNS($options['namespace']??null,$options['operation']??'Response');$this->appendXml($document,$operation,$data);$body->appendChild($operation);$envelope->appendChild($body);$document->appendChild($envelope);return(string)$document->saveXML();
    }
    private function isList(array$value):bool{return$value===[]||array_keys($value)===range(0,count($value)-1);}
}
