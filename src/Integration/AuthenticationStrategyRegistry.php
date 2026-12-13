<?php
declare(strict_types=1);

namespace RunDef\Integration;

use RunDef\Core\Http\Request;
use RuntimeException;

final class AuthenticationStrategyRegistry
{
    private $identities;private $vault;
    public function __construct(IntegrationRepository$identities,SecretVault$vault){$this->identities=$identities;$this->vault=$vault;}
    public function authenticate(Request$request,array$profile):array
    {
        $strategy=strtoupper((string)($profile['strategy']??'NONE'));if($strategy==='NONE')return['code'=>'anonymous','auth_type'=>'NONE','scopes'=>[]];
        if($strategy==='API_KEY')return$this->credential($profile,(string)($request->header($profile['header']??'X-API-Key')??$request->query($profile['parameter']??'api_key','')));
        if(in_array($strategy,['BEARER','OAUTH2','OAUTH2_CLIENT_CREDENTIALS'],true)){if(!preg_match('/^Bearer\s+(.+)$/i',(string)$request->header('Authorization'),$match))throw new RuntimeException('Falta el Bearer token.');if($strategy==='OAUTH2'&&substr_count($match[1],'.')===2)return$this->jwt($match[1],$profile);return$this->credential($profile,$match[1]);}
        if($strategy==='HTTP_BASIC'||$strategy==='BASIC'){if(!preg_match('/^Basic\s+(.+)$/i',(string)$request->header('Authorization'),$match))throw new RuntimeException('Falta autenticación HTTP Basic.');$decoded=base64_decode($match[1],true);if(!is_string($decoded)||strpos($decoded,':')===false)throw new RuntimeException('Autenticación Basic inválida.');[$user,$password]=explode(':',$decoded,2);$profile['identity']=$profile['identity']??$user;return$this->credential($profile,$password);}
        if($strategy==='HTTP_DIGEST'||$strategy==='DIGEST')return$this->digest($request,$profile);
        if($strategy==='HMAC')return$this->hmac($request,$profile);
        if($strategy==='JWT')return$this->jwt((string)preg_replace('/^Bearer\s+/i','',(string)$request->header('Authorization')),$profile);
        if($strategy==='MTLS')return$this->mtls($request,$profile);
        if($strategy==='WS_SECURITY')return$this->wsSecurity($request,$profile);
        if($strategy==='PLAIN')return$this->plain($request,$profile);
        throw new RuntimeException("Estrategia de autenticación no soportada: {$strategy}");
    }
    public function authenticateChain(Request$request,array$configuration):array
    {
        $profiles=$configuration['profiles']??[$configuration];$mode=strtoupper((string)($configuration['mode']??'ALL'));$authenticated=[];$errors=[];foreach($profiles as$profile){try{$authenticated[]=$this->authenticate($request,$profile);if($mode==='ANY')return$authenticated[0];}catch(\Throwable$error){$errors[]=$error->getMessage();if($mode==='ALL')throw$error;}}if(!$authenticated)throw new RuntimeException('Autenticación rechazada: '.implode(' | ',$errors));return['code'=>implode('+',array_column($authenticated,'code')),'auth_type'=>'COMPOSITE','identities'=>$authenticated,'scopes'=>array_values(array_unique(array_merge(...array_map(fn($item)=>$item['scopes']??[],$authenticated))))];
    }
    private function credential(array$profile,string$credential):array
    {
        if($credential==='')throw new RuntimeException('Credencial ausente.');$identity=$this->identities->verifyCredential((string)($profile['identity']??''),$credential);if(!$identity)throw new RuntimeException('Credencial inválida.');return$identity;
    }
    private function hmac(Request$request,array$profile):array
    {
        $signature=(string)$request->header($profile['signature_header']??'X-Signature');$timestamp=(string)$request->header($profile['timestamp_header']??'X-Timestamp');$tolerance=(int)($profile['tolerance_seconds']??300);if($signature===''||$timestamp===''||abs(time()-(int)$timestamp)>$tolerance)throw new RuntimeException('Firma HMAC ausente o vencida.');$secret=$this->vault->get((string)$profile['secret']);$algorithm=$profile['algorithm']??'sha256';$nonce=(string)$request->header($profile['nonce_header']??'X-Nonce','');$payload=$timestamp.($nonce!==''?'.'.$nonce:'').'.'.$request->rawBody();$expected=hash_hmac($algorithm,$payload,$secret);$signature=preg_replace('/^sha256=/','',$signature);if(!hash_equals($expected,$signature))throw new RuntimeException('Firma HMAC inválida.');if($profile['prevent_replay']??true)$this->identities->rejectReplay($timestamp.'.'.$nonce.'.'.$signature,$tolerance);return$this->identityWithoutCredential($profile,'HMAC');
    }
    private function jwt(string$token,array$profile):array
    {
        $parts=explode('.',$token);if(count($parts)!==3)throw new RuntimeException('JWT inválido.');[$encodedHeader,$encodedPayload,$encodedSignature]=$parts;$header=json_decode($this->base64UrlDecode($encodedHeader),true);$payload=json_decode($this->base64UrlDecode($encodedPayload),true);if(!is_array($header)||!is_array($payload))throw new RuntimeException('JWT inválido.');$algorithm=$header['alg']??'';$signed=$encodedHeader.'.'.$encodedPayload;$signature=$this->base64UrlDecode($encodedSignature);$valid=false;
        if($algorithm==='HS256')$valid=hash_equals(hash_hmac('sha256',$signed,$this->vault->get((string)$profile['secret']),true),$signature);
        elseif($algorithm==='RS256')$valid=openssl_verify($signed,$signature,$this->vault->get((string)$profile['public_key']),OPENSSL_ALGO_SHA256)===1;
        if(!$valid)throw new RuntimeException('Firma JWT inválida.');$now=time();if(isset($payload['exp'])&&$now>=(int)$payload['exp'])throw new RuntimeException('JWT vencido.');if(isset($payload['nbf'])&&$now<(int)$payload['nbf'])throw new RuntimeException('JWT aún no vigente.');if(isset($profile['issuer'])&&($payload['iss']??null)!==$profile['issuer'])throw new RuntimeException('Emisor JWT inválido.');if(isset($profile['audience'])&&!in_array($profile['audience'],(array)($payload['aud']??[]),true))throw new RuntimeException('Audiencia JWT inválida.');$identity=$this->identityWithoutCredential($profile,'JWT');$identity['claims']=$payload;return$identity;
    }
    private function mtls(Request$request,array$profile):array
    {
        if(strtoupper((string)$request->server('SSL_CLIENT_VERIFY'))!=='SUCCESS')throw new RuntimeException('El certificado de cliente no fue verificado.');$subject=(string)$request->server('SSL_CLIENT_S_DN');$issuer=(string)$request->server('SSL_CLIENT_I_DN');if(isset($profile['subject_contains'])&&strpos($subject,$profile['subject_contains'])===false)throw new RuntimeException('Certificado de cliente no autorizado.');if(isset($profile['issuer_contains'])&&strpos($issuer,$profile['issuer_contains'])===false)throw new RuntimeException('Autoridad certificante no autorizada.');$identity=$this->identityWithoutCredential($profile,'MTLS');$identity['certificate']=['subject'=>$subject,'issuer'=>$issuer,'serial'=>$request->server('SSL_CLIENT_M_SERIAL')];return$identity;
    }
    private function plain(Request$request,array$profile):array
    {
        $https=strtolower((string)$request->server('HTTPS'));if(!in_array($https,['on','1'],true)&&empty($profile['allow_insecure']))throw new RuntimeException('Las credenciales planas requieren TLS.');$identity=(string)$request->header($profile['identity_header']??'X-Identity');$credential=(string)$request->header($profile['credential_header']??'X-Credential');$profile['identity']=$profile['identity']??$identity;return$this->credential($profile,$credential);
    }
    private function digest(Request$request,array$profile):array
    {
        $header=(string)$request->header('Authorization');if(stripos($header,'Digest ')!==0)throw new RuntimeException('Falta autenticación HTTP Digest.');preg_match_all('/(\w+)=(?:"([^"]*)"|([^,\s]+))/',substr($header,7),$matches,PREG_SET_ORDER);$values=[];foreach($matches as$match)$values[$match[1]]=$match[2]!==''?$match[2]:$match[3];$username=$values['username']??'';$secret=$this->vault->get((string)$profile['password_secret']);$realm=$profile['realm']??'RunDef';$ha1=md5($username.':'.$realm.':'.$secret);$ha2=md5($request->method().':'.($values['uri']??''));$expected=md5($ha1.':'.($values['nonce']??'').':'.($values['nc']??'').':'.($values['cnonce']??'').':'.($values['qop']??'auth').':'.$ha2);if(!hash_equals($expected,(string)($values['response']??'')))throw new RuntimeException('Autenticación Digest inválida.');$profile['identity']=$profile['identity']??$username;return$this->identityWithoutCredential($profile,'HTTP_DIGEST');
    }
    private function wsSecurity(Request$request,array$profile):array
    {
        $document=new\DOMDocument();$document->preserveWhiteSpace=false;if(!$document->loadXML($request->rawBody(),LIBXML_NONET))throw new RuntimeException('SOAP inválido.');$xpath=new\DOMXPath($document);$username=$xpath->evaluate('string(//*[local-name()="UsernameToken"]/*[local-name()="Username"])');
        if($username!==''){$password=$xpath->evaluate('string(//*[local-name()="UsernameToken"]/*[local-name()="Password"])');$type=$xpath->evaluate('string(//*[local-name()="UsernameToken"]/*[local-name()="Password"]/@Type)');$profile['identity']=$profile['identity']??$username;if(stripos($type,'PasswordDigest')!==false){$nonce=base64_decode($xpath->evaluate('string(//*[local-name()="UsernameToken"]/*[local-name()="Nonce"])'),true);$created=$xpath->evaluate('string(//*[local-name()="UsernameToken"]/*[local-name()="Created"])');$secret=$this->vault->get((string)$profile['password_secret']);$expected=base64_encode(sha1($nonce.$created.$secret,true));if(!hash_equals($expected,$password))throw new RuntimeException('PasswordDigest WS-Security inválido.');return$this->identityWithoutCredential($profile,'WS_SECURITY');}return$this->credential($profile,$password);}
        $binary=$xpath->evaluate('string(//*[local-name()="BinarySecurityToken"])');$signatureValue=$xpath->evaluate('string(//*[local-name()="SignatureValue"])');$signedInfo=$xpath->query('//*[local-name()="SignedInfo"]')->item(0);if($binary===''||$signatureValue===''||!$signedInfo)throw new RuntimeException('Token WS-Security no soportado.');$der=base64_decode(preg_replace('/\s/','',$binary),true);$certificate="-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($der),64,"\n")."-----END CERTIFICATE-----\n";$trusted=$this->vault->get((string)$profile['trusted_certificate']);if(!hash_equals((string)openssl_x509_fingerprint($trusted,'sha256'),(string)openssl_x509_fingerprint($certificate,'sha256')))throw new RuntimeException('Certificado WS-Security no confiable.');if(openssl_verify($signedInfo->C14N(true,false),base64_decode($signatureValue),$certificate,OPENSSL_ALGO_SHA256)!==1)throw new RuntimeException('Firma WS-Security inválida.');$identity=$this->identityWithoutCredential($profile,'WS_SECURITY_X509');$identity['certificate_fingerprint']=openssl_x509_fingerprint($certificate,'sha256');return$identity;
    }
    private function identityWithoutCredential(array$profile,string$type):array{$identity=$this->identities->identity((string)($profile['identity']??''));if(!(bool)$identity['active'])throw new RuntimeException('Identidad inactiva.');unset($identity['credential_hash']);$identity['auth_type']=$type;return$identity;}
    private function base64UrlDecode(string$value):string{return(string)base64_decode(strtr($value,'-_','+/').str_repeat('=',(4-strlen($value)%4)%4));}
}
