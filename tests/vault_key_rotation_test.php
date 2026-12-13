<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
use RunDef\Integration\SecretVault;
use RunDef\Integration\VaultKeyRotation;
use RunDef\Integration\PrivateKeyFile;
use RunDef\Core\Database\Database;

$c = require dirname(__DIR__).'/bootstrap.php';
$db = $c->get('db');
if ($db->fetchOne('SELECT DATABASE() AS name')['name'] !== getenv('VALIDATION_DATABASE')) throw new RuntimeException('Usar runner aislado.');
$assert = static function(bool $ok): void { if (!$ok) throw new RuntimeException('Falló verificación de rotación.'); };
$reject = static function(callable $operation) use ($assert): void {
    $failed = false;
    try { $operation(); } catch (RuntimeException $error) { $failed = true; }
    $assert($failed);
};
$app = $c->get('applications')->create('rotation_'.bin2hex(random_bytes(6)), 'Rotation test');
$key = $c->get('config')['integration']['master_key'];
$next = bin2hex(random_bytes(32));
$vault = new SecretVault($db, $app['id'], 'testing', $key);
$rotation = new VaultKeyRotation($db);
$path = tempnam(sys_get_temp_dir(), 'rundef-key-test-');
$profile='rotation_'.bin2hex(random_bytes(8));
$localPointer=dirname(__DIR__).'/config/vault.local.php';
if(is_file($localPointer))throw new RuntimeException('La copia aislada no debe incluir configuración privada.');
try {
    chmod($path,0600); file_put_contents($path,$next."\n");
    $assert(PrivateKeyFile::read($path)===$next);
    chmod($path,0644); clearstatcache(); $reject(fn()=>PrivateKeyFile::read($path));
    chmod($path,0600); clearstatcache(); symlink($path,$path.'.link'); $reject(fn()=>PrivateKeyFile::read($path.'.link'));
    putenv('RUNDEF_MASTER_KEY'); putenv('RUNDEF_MASTER_KEY_FILE='.$path);
    $cfg=require dirname(__DIR__).'/config/app.php'; $assert($cfg['integration']['master_key']===$next);
    putenv('RUNDEF_MASTER_KEY='.$key); $reject(static function(){require dirname(__DIR__).'/config/app.php';});
    putenv('RUNDEF_MASTER_KEY_FILE');
    file_put_contents($localPointer,'<?php return '.var_export($path,true).';');
    putenv('RUNDEF_MASTER_KEY');$cfg=require dirname(__DIR__).'/config/app.php';$assert($cfg['integration']['master_key']===$next);
    putenv('RUNDEF_MASTER_KEY='.$key);$cfg=require dirname(__DIR__).'/config/app.php';$assert($cfg['integration']['master_key']===$key);
    unlink($localPointer);
    $vault->put('first','private-value-one'); $vault->put('last','private-value-two','MCP_BEARER');
    $db->execute('INSERT INTO oauth_token_cache(profile_code,environment,token_ciphertext,expires_at,updated_at) VALUES(:profile,:env,:cipher,NOW(),NOW())',[
        'profile'=>$profile,'env'=>'testing','cipher'=>$vault->seal('private-oauth-token')]);
    $cached=static fn()=> $db->fetchOne('SELECT token_ciphertext,expires_at,updated_at FROM oauth_token_cache WHERE profile_code=:profile AND environment=:env',['profile'=>$profile,'env'=>'testing']);
    $cacheBefore=$cached();
    $rows = static fn()=> $db->fetchAll('SELECT id,ciphertext FROM integration_secrets ORDER BY id');
    $before=$rows();
    file_put_contents($path.'.old',$key);chmod($path.'.old',0600);
    $cli=static function(array $args): array {
        $process=proc_open(array_merge([PHP_BINARY,dirname(__DIR__).'/scripts/rotate_vault_key.php'],$args),[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        return [proc_close($process),$out.$err];
    };
    $args=['--old-key-file='.$path.'.old','--new-key-file='.$path];
    [$status,$out]=$cli($args);$assert($status===0&&json_decode($out,true)['applied']===false&&!str_contains($out,'private-value'));
    [$status]=$cli(array_merge($args,['--apply']));$assert($status===2&&$rows()===$before);
    $dry=$rotation->run($key,$next); $assert(!$dry['applied']&&$dry['verified']['integration_secrets']>=2&&$dry['verified']['oauth_token_cache']>=1&&$rows()===$before&&$cached()===$cacheBefore);
    $reject(fn()=>$rotation->run('wrong-key',$next)); $assert($rows()===$before);
    $reject(fn()=>$rotation->run($key,$key));
    $reject(fn()=>$rotation->run($key,'rundef-local-development-key'));
    $lock='rundef:key-rotation:'.substr(hash('sha256',getenv('VALIDATION_DATABASE')),0,40);
    $db->fetchOne('SELECT GET_LOCK(:name,0) AS ok',['name'=>$lock]);
    try { $other=new Database(require dirname(__DIR__).'/config/database.php'); $reject(fn()=>(new VaultKeyRotation($other))->run($key,$next)); }
    finally { $db->fetchOne('SELECT RELEASE_LOCK(:name)',['name'=>$lock]); }
    $rotation->run($key,$next,true);
    $newVault=new SecretVault($db,$app['id'],'testing',$next);
    $assert($newVault->get('first')==='private-value-one'&&$newVault->mcpCredential('secret:last')==='private-value-two');
    $assert($newVault->unseal($cached()['token_ciphertext'])==='private-oauth-token'&&$cached()['expires_at']===$cacheBefore['expires_at']);
    $reject(fn()=>$vault->get('first'));
    $rotation->run($next,$key,true); $assert($vault->get('first')==='private-value-one');
    $assert($vault->unseal($cached()['token_ciphertext'])==='private-oauth-token');
    $db->execute("UPDATE oauth_token_cache SET token_ciphertext='corrupt' WHERE profile_code=:profile AND environment=:env",['profile'=>$profile,'env'=>'testing']);
    $before=$rows();$reject(fn()=>$rotation->run($key,$next,true));$assert($before===$rows());
    $db->execute('UPDATE oauth_token_cache SET token_ciphertext=:cipher WHERE profile_code=:profile AND environment=:env',['cipher'=>$vault->seal('private-oauth-token'),'profile'=>$profile,'env'=>'testing']);
    // Force a late failure after at least one UPDATE; all changes must roll back.
    $db->execute("UPDATE integration_secrets SET id='00000000-0000-4000-8000-000000000001' WHERE application_id=:app AND code='first'",['app'=>$app['id']]);
    $db->execute("UPDATE integration_secrets SET id='ffffffff-ffff-4fff-8fff-ffffffffffff',ciphertext='corrupt' WHERE application_id=:app AND code='last'",['app'=>$app['id']]);
    $before=$rows(); $reject(fn()=>$rotation->run($key,$next,true)); $assert($rows()===$before&&$vault->get('first')==='private-value-one');
    echo "[OK] Archivo privado, configuración, dry-run, rotación inversa, exclusión y rollback tras recifrado parcial\n";
} finally {
    putenv('RUNDEF_MASTER_KEY='.$key); putenv('RUNDEF_MASTER_KEY_FILE');
    if(is_file($localPointer))unlink($localPointer);
    if(is_link($path.'.link'))unlink($path.'.link'); if(is_file($path.'.old'))unlink($path.'.old'); unlink($path);
    $db->execute('DELETE FROM oauth_token_cache WHERE profile_code=:profile AND environment=:env',['profile'=>$profile,'env'=>'testing']);
    $c->get('applications')->delete($app['id']);
}
echo "Resultado: vault rotation OK\n";
