<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
use RunDef\Core\Security\TenantAccess;
use RunDef\Runtime\ExecutionContext;
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Support\Uuid;
require __DIR__.'/support/HttpTestServer.php';
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$auth=$c->get('auth');$clients=new TenantAccess($db);$apps=$c->get('applications');$admin=$db->fetchOne("SELECT id FROM users WHERE username='admin'");$suffix=bin2hex(random_bytes(5));$ta='client_a_'.$suffix;$tb='client_b_'.$suffix;$appA=null;$appB=null;$server=null;$uid=null;$rid=null;$pids=[];$echoProcess=null;$echoLog=null;
$assert=static function(bool$v,string$m='Tenant assertion failed'):void{if(!$v)throw new RuntimeException($m);};$reject=static function(callable$f)use($assert):void{$caught=false;try{$f();}catch(RuntimeException$e){$caught=true;}$assert($caught);};
try{
 $clients->create($ta,'Cliente A',$admin);$clients->create($tb,'Cliente B',$admin);$appA=$apps->create('clienta_'.$suffix,'A',$ta);$appB=$apps->create('clientb_'.$suffix,'B',$tb);
 $uid=Uuid::v4();$rid=Uuid::v4();$username='member_'.$suffix;$password=bin2hex(random_bytes(16));
 $db->execute('INSERT INTO users(id,username,display_name,password_hash,active,created_at) VALUES(:id,:name,:label,:password,1,NOW())',['id'=>$uid,'name'=>$username,'label'=>'Client member','password'=>password_hash($password,PASSWORD_DEFAULT)]);$db->execute("INSERT INTO roles(id,code,name) VALUES(:id,:code,'Client role')",['id'=>$rid,'code'=>'TENANT_'.$suffix]);$db->execute('INSERT INTO user_roles(user_id,role_id) VALUES(:user,:role)',['user'=>$uid,'role'=>$rid]);
 foreach(['runtime.metadata.read','definitions.read','runtime.rule.execute','applications.manage','agent.proposals.review','capabilities.review','capabilities.request']as$code){$existing=$db->fetchOne('SELECT id FROM permissions WHERE code=:code',['code'=>$code]);$pid=$existing['id']??Uuid::v4();if(!$existing){$pids[]=$pid;$db->execute('INSERT INTO permissions(id,code,name) VALUES(:id,:code,:name)',['id'=>$pid,'code'=>$code,'name'=>$code]);}$db->execute('INSERT INTO role_permissions(role_id,permission_id) VALUES(:role,:permission)',['role'=>$rid,'permission'=>$pid]);}
 $user=['id'=>$uid];$legacyApp=$c->get('active_application');$assert(!$auth->canAccessApplication($legacyApp['id'],$user),'Nuevo cliente heredó acceso compatible');$assert(!$auth->can('runtime.rule.execute',$user,'same.rule',$appA['id']));
 $clients->membership($ta,$username,true,$admin);$assert($auth->can('runtime.rule.execute',$user,'same.rule',$appA['id'])&&!$auth->can('runtime.rule.execute',$user,'same.rule',$appB['id']));
 $db->execute('INSERT INTO tenant_legacy_access(tenant_id,user_id,captured_at) VALUES(:tenant,:user,NOW())',['tenant'=>$legacyApp['tenant_id'],'user'=>$uid]);
 $assert($auth->canAccessApplication($legacyApp['id'],$user));$clients->membership($legacyApp['tenant_id'],$username,false,$admin);$assert(!$auth->canAccessApplication($legacyApp['id'],$user),'Revocación debe prevalecer sobre acceso histórico');
 $memberApps=array_column($clients->listing($auth->resolve($uid)),'id');$assert(in_array($appA['id'],$memberApps,true)&&!in_array($appB['id'],$memberApps,true));
 $reject(fn()=>$clients->membership($tb,$username,true,['id'=>$uid,'username'=>'admin','roles'=>['ADMIN']]));$reject(fn()=>$clients->configure($ta,true,false,$admin));
 $rule=['namespace'=>'same','code'=>'rule','name'=>'Client-specific rule','type'=>'RULE','payload'=>['when'=>true,'then'=>'A','else'=>false]];
 (new DefinitionRepository($db,$appA['id']))->save($rule);$rule['payload']['then']='B';(new DefinitionRepository($db,$appB['id']))->save($rule);
 $contextA=new ExecutionContext(['application_id'=>$appA['id'],'tenant'=>$ta,'environment'=>'testing','user'=>$user]);$contextB=new ExecutionContext(['application_id'=>$appB['id'],'tenant'=>$tb,'environment'=>'testing','user'=>$user,'roles'=>['ADMIN']]);$graphA=$c->get('runtime_factory')->build($appA['id']);$graphB=$c->get('runtime_factory')->build($appB['id']);
 $assert($graphA['rules']->execute('same.rule',[],$contextA)['result']==='A');$reject(fn()=>$graphB['rules']->execute('same.rule',[],$contextB));
 $clients->membership($ta,$username,false,$admin);$reject(fn()=>$graphA['rules']->execute('same.rule',[],$contextA));$clients->membership($ta,$username,true,$admin);
 $clients->configure($ta,false,true,$admin);$reject(fn()=>$graphA['rules']->execute('same.rule',[],ExecutionContext::system()));$clients->configure($ta,true,true,$admin);
 echo "[OK] Membresía adicional a permisos; contexto falso y revocación bloqueados; suspensión detiene incluso ejecución de sistema\n";
 $requests=new \RunDef\AI\CapabilityRequestRepository($db);$reqA=$requests->create($appA['id'],$appA['code'],['name'=>'Request A'],$admin);$reqB=$requests->create($appB['id'],$appB['code'],['name'=>'Request B'],$admin);
 $visible=array_column($requests->list(100,$user),'id');$assert(in_array($reqA['id'],$visible,true)&&!in_array($reqB['id'],$visible,true));$reject(fn()=>$requests->create($appB['id'],$appB['code'],['name'=>'Attack'],$user));$reject(fn()=>$requests->review($reqB['id'],'REJECTED',$user));
 $api=new \RunDef\AI\AgentApiService($db,$apps,[],[],[]);$proposalInput=['operation'=>'CREATE_DEFINITION','definition'=>['namespace'=>'same','code'=>'candidate','type'=>'RULE','name'=>'Proposed rule','payload'=>['when'=>true,'then'=>true,'else'=>false]]];
 $propA=$api->propose($appA,['code'=>'tenant-fixture'],$proposalInput);$propB=$api->propose($appB,['code'=>'tenant-fixture'],$proposalInput);
 $visible=array_column($api->reviewQueue($user),'id');$assert(in_array($propA['id'],$visible,true)&&!in_array($propB['id'],$visible,true));$reject(fn()=>$api->review($propB['id'],'REJECT',$user));
 echo "[OK] Colas de capacidades/propuestas filtran por cliente y rechazan revisión cruzada\n";

 $cipherA=$graphA['secrets']->seal('token-a');$cipherB=$graphB['secrets']->seal('token-b');
 foreach([[$appA['id'],$cipherA],[$appB['id'],$cipherB]]as[$id,$cipher])$db->execute('INSERT INTO oauth_token_cache_scoped(application_id,profile_code,environment,token_ciphertext,expires_at,updated_at) VALUES(:app,:profile,:env,:cipher,DATE_ADD(NOW(),INTERVAL 1 HOUR),NOW())',['app'=>$id,'profile'=>'same.oauth','env'=>'testing','cipher'=>$cipher]);

 $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);$echoLog=tempnam(sys_get_temp_dir(),'tenant-echo-');
 $echoProcess=proc_open([PHP_BINARY,'-S',$address,__DIR__.'/http_fixture.php'],[0=>['pipe','r'],1=>['file',$echoLog,'a'],2=>['file',$echoLog,'a']],$pipes,__DIR__);if(!is_resource($echoProcess))throw new RuntimeException('Echo fixture failed');fclose($pipes[0]);
 for($i=0;$i<100;$i++){$socket=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($socket){fclose($socket);break;}usleep(20000);}
 foreach([[$appA,$graphA,'token-a'],[$appB,$graphB,'token-b']]as[$app,$graph,$expected]){
  $r=new DefinitionRepository($db,$app['id']);$r->save(['namespace'=>'same','code'=>'oauth','type'=>'AUTH_PROFILE','name'=>'Scoped OAuth','payload'=>['strategy'=>'OAUTH2_CLIENT_CREDENTIALS','token_url'=>'http://127.0.0.1:1/must-not-call','client_id'=>'unused','client_secret'=>'unused']]);
  $r->save(['namespace'=>'same','code'=>'echo','type'=>'CONNECTOR','name'=>'Echo','payload'=>['protocol'=>'REST','base_url'=>'http://'.$address,'authentication'=>'same.oauth','operations'=>[['code'=>'echo','path'=>'/oauth-echo','method'=>'POST','format'=>'JSON']]]]);
  $result=$graph['connectors']->invoke('same.echo','echo',[],ExecutionContext::system());$headers=array_change_key_case($result['data']['headers'],CASE_LOWER);$assert($headers['authorization']==='Bearer '.$expected,'OAuth cache crossed applications');
 }
 $readA=$db->fetchOne('SELECT token_ciphertext FROM oauth_token_cache_scoped WHERE application_id=:app AND profile_code=:profile AND environment=:env',['app'=>$appA['id'],'profile'=>'same.oauth','env'=>'testing']);$assert($graphA['secrets']->unseal($readA['token_ciphertext'])==='token-a');
 $old=$c->get('config')['integration']['master_key'];$next=bin2hex(random_bytes(32));$rotation=new RunDef\Integration\VaultKeyRotation($db);$rotated=$rotation->run($old,$next,true);$assert($rotated['verified']['oauth_token_cache_scoped']>=2);$rotation->run($next,$old,true);
 echo "[OK] Caché OAuth con clave por aplicación y rotación compatible; perfil homónimo conserva tokens distintos\n";
 $server=new HttpTestServer();[$status,$login]=$server->request('member','POST','/api/auth/login',['username'=>$username,'password'=>$password]);$assert($status===200);$csrf=$login['data']['csrf'];
 [$status,$listing]=$server->request('member','GET','/api/applications');$assert($status===200);$ids=array_column($listing['data']['applications'],'id');$assert(in_array($appA['id'],$ids,true)&&!in_array($appB['id'],$ids,true));
 $assert($server->request('member','POST','/api/applications/active',['id'=>$appA['id']],$csrf)[0]===200);
 $assert($server->request('member','POST','/api/applications/active',['id'=>$appB['id']],$csrf)[0]===403);
 $assert($server->request('member','GET','/api/tenants')[0]===403);
 $assert($server->request('member','PUT','/api/applications/'.$appB['id'],['name'=>'Attack','code'=>'attack'],$csrf)[0]===403);
 $assert($server->request('member','GET','/api/runtime/catalog')[0]===200);
 $clients->membership($ta,$username,false,$admin);[$status,$listing]=$server->request('member','GET','/api/applications');$assert($status===200&&!in_array($appA['id'],array_column($listing['data']['applications'],'id'),true));
 $assert($server->request('member','POST','/api/applications/active',['id'=>$appA['id']],$csrf)[0]===403);
 $assert((int)$db->fetchOne('SELECT COUNT(*) AS n FROM tenant_access_audit WHERE tenant_id=:tenant',['tenant'=>$ta])['n']>=6);
 echo "[OK] HTTP filtra aplicaciones, deniega selección/gestión cruzada y registra auditoría sin confiar en la UI\n";
}finally{if(is_resource($echoProcess)){proc_terminate($echoProcess);proc_close($echoProcess);}if($echoLog&&is_file($echoLog))unlink($echoLog);if($server)$server->close();if($appA)$apps->delete($appA['id']);if($appB)$apps->delete($appB['id']);if($rid){$db->execute('DELETE FROM role_permissions WHERE role_id=:id',['id'=>$rid]);$db->execute('DELETE FROM user_roles WHERE role_id=:id',['id'=>$rid]);$db->execute('DELETE FROM roles WHERE id=:id',['id'=>$rid]);}if($uid)$db->execute('DELETE FROM users WHERE id=:id',['id'=>$uid]);foreach($pids as$id)$db->execute('DELETE FROM permissions WHERE id=:id',['id'=>$id]);foreach([$ta,$tb]as$t){$db->execute('DELETE FROM tenant_access_audit WHERE tenant_id=:id',['id'=>$t]);$db->execute('DELETE FROM tenants WHERE id=:id',['id'=>$t]);}}
echo "Resultado: tenant isolation OK\n";
