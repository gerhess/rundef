<?php
declare(strict_types=1);

namespace RunDef\Integration;

use RunDef\Core\Database\Database;
use RunDef\Support\Uuid;
use RuntimeException;

final class SecretVault
{
    private $db;private $applicationId;private $environment;private $key;
    public function __construct(Database$db,string$applicationId,string$environment,string$masterKey)
    {
        $this->db=$db;$this->applicationId=$applicationId;$this->environment=$environment;
        if($masterKey==='')throw new RuntimeException('RUNDEF_MASTER_KEY es obligatoria para utilizar secretos.');
        $decoded=base64_decode($masterKey,true);$this->key=is_string($decoded)&&strlen($decoded)===SODIUM_CRYPTO_SECRETBOX_KEYBYTES?$decoded:hash('sha256',$masterKey,true);
    }
    public function put(string$code,string$value,string$type='GENERIC',array$metadata=[],?string$expiresAt=null):void
    {
        if($code===''||$value==='')throw new RuntimeException('El código y valor del secreto son obligatorios.');
        $cipher=$this->seal($value);$now=date('Y-m-d H:i:s');
        $this->db->execute('INSERT INTO integration_secrets(id,application_id,environment,code,secret_type,ciphertext,metadata_json,active,expires_at,created_at,updated_at) VALUES(:id,:app,:environment,:code,:type,:cipher,:metadata,1,:expires,:created,:updated) ON DUPLICATE KEY UPDATE secret_type=VALUES(secret_type),ciphertext=VALUES(ciphertext),metadata_json=VALUES(metadata_json),active=1,expires_at=VALUES(expires_at),updated_at=VALUES(updated_at)',['id'=>Uuid::v4(),'app'=>$this->applicationId,'environment'=>$this->environment,'code'=>$code,'type'=>strtoupper($type),'cipher'=>$cipher,'metadata'=>json_encode($metadata),'expires'=>$expiresAt,'created'=>$now,'updated'=>$now]);
    }
    public function remove(string$code):void
    {
        $this->db->execute('DELETE FROM integration_secrets WHERE application_id=:app AND environment=:environment AND code=:code',['app'=>$this->applicationId,'environment'=>$this->environment,'code'=>$code]);
    }
    public function get(string$reference):string
    {
        $code=strpos($reference,'secret:')===0?substr($reference,7):$reference;$row=$this->db->fetchOne('SELECT ciphertext,active,expires_at FROM integration_secrets WHERE application_id=:app AND environment=:environment AND code=:code',['app'=>$this->applicationId,'environment'=>$this->environment,'code'=>$code]);
        if(!$row||!(bool)$row['active'])throw new RuntimeException("Secreto no disponible: {$code}");if($row['expires_at']&&strtotime($row['expires_at'])<time())throw new RuntimeException("Secreto vencido: {$code}");
        return$this->unseal($row['ciphertext']);
    }
    /** Dedicated credential purpose prevents an agent from using an ERP secret as an LLM key. */
    public function providerCredential(string $reference,string $provider):string
    {
        $code=str_starts_with($reference,'secret:')?substr($reference,7):$reference;
        $row=$this->db->fetchOne('SELECT secret_type FROM integration_secrets WHERE application_id=:app AND environment=:environment AND code=:code',['app'=>$this->applicationId,'environment'=>$this->environment,'code'=>$code]);
        if(!$row||$row['secret_type']!=='LLM_'.strtoupper($provider))throw new \RunDef\AI\Runtime\InferenceException('NOT_AUTHORIZED','No hay una credencial LLM autorizada para este proveedor.');
        return$this->get($reference);
    }
    public function seal(string$value):string{$nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);return base64_encode($nonce.sodium_crypto_secretbox($value,$nonce,$this->key));}
    public function mcpCredential(string $reference): string
    {
        if (!preg_match('/^secret:[a-zA-Z0-9_.-]{1,120}$/',$reference)) throw new RuntimeException('Referencia de credencial MCP inválida.');
        $row=$this->db->fetchOne('SELECT secret_type FROM integration_secrets WHERE application_id=:app AND environment=:env AND code=:code',['app'=>$this->applicationId,'env'=>$this->environment,'code'=>substr($reference,7)]);
        if (!$row || $row['secret_type']!=='MCP_BEARER') throw new RuntimeException('Credencial no autorizada para MCP.');
        return $this->get($reference);
    }
    /** Revision of encrypted material, never a hash of the plaintext credential. */
    public function mcpCredentialRevision(string $reference): string
    {
        if (!preg_match('/^secret:[a-zA-Z0-9_.-]{1,120}$/',$reference)) throw new RuntimeException('Referencia de credencial MCP inválida.');
        $row=$this->db->fetchOne('SELECT secret_type,ciphertext,active,expires_at FROM integration_secrets WHERE application_id=:app AND environment=:env AND code=:code',['app'=>$this->applicationId,'env'=>$this->environment,'code'=>substr($reference,7)]);
        if (!$row || $row['secret_type']!=='MCP_BEARER' || !(bool)$row['active'] || ($row['expires_at'] && strtotime($row['expires_at'])<=time())) throw new RuntimeException('Credencial MCP no disponible.');
        return hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
    }
    public function unseal(string$ciphertext):string{$packed=base64_decode($ciphertext,true);if(!is_string($packed)||strlen($packed)<=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES)throw new RuntimeException('Valor cifrado corrupto.');$nonce=substr($packed,0,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);$plain=sodium_crypto_secretbox_open(substr($packed,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),$nonce,$this->key);if($plain===false)throw new RuntimeException('No se pudo descifrar el valor.');return$plain;}
    public function resolve($value){if(is_string($value)&&strpos($value,'secret:')===0)return$this->get($value);if(is_array($value)){foreach($value as$key=>$item)$value[$key]=$this->resolve($item);}return$value;}
    public function list():array
    {
        $rows=$this->db->fetchAll('SELECT code,secret_type,metadata_json,active,expires_at,created_at,updated_at FROM integration_secrets WHERE application_id=:app AND environment=:environment ORDER BY code',['app'=>$this->applicationId,'environment'=>$this->environment]);foreach($rows as&$row)$row['metadata']=json_decode($row['metadata_json']?:'{}',true);return$rows;
    }
}
