<?php
declare(strict_types=1);
require_once __DIR__.'/support/tenant_fixture.php';
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\RuntimeFactory;
use RunDef\Runtime\ExecutionContext;
use RunDef\MCP\DiscoveryClient;
use RunDef\MCP\ServerMetadata;
use RunDef\Support\Uuid;
require __DIR__.'/support/McpFixture.php';
require __DIR__.'/support/HttpTestServer.php';
$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$apps=$c->get('applications');$fixture=new McpFixture();$app=$apps->create('mcp_'.bin2hex(random_bytes(5)),'MCP discovery');$other=$apps->create('mcp_other_'.bin2hex(random_bytes(5)),'Other');$repo=new DefinitionRepository($db,$app['id']);$server=null;$userId=$roleId=null;$permissionIds=[];
$assert=static function(bool $ok,string $message='Aserción MCP fallida'):void{if(!$ok)throw new RuntimeException($message);};
$reject=static function(callable $f)use($assert):void{$caught=false;try{$f();}catch(RuntimeException $error){$caught=true;}$assert($caught,'Se esperaba denegación MCP.');};
$config=$c->get('config');$endpoint=['url'=>$fixture->url,'allow_insecure_loopback'=>true];$config['mcp']['endpoints']['fixture']=$endpoint;$factory=new RuntimeFactory($db,$c->get('releases'),$config);$service=$factory->build($app['id'])['mcp_catalogs'];$system=ExecutionContext::system(['application_id'=>$app['id']]);$actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin'");$human=new ExecutionContext(['application_id'=>$app['id'],'environment'=>'testing','tenant'=>$app['tenant_id'],'user'=>$actor]);
$definition=['namespace'=>'external','code'=>'erp','name'=>'ERP MCP','type'=>'MCP_SERVER','payload'=>['endpoint_key'=>'fixture','secret_ref'=>'secret:mcp_test','timeout_seconds'=>5]];
try{
    $repo->save($definition);$factory->build($app['id'])['secrets']->put('mcp_test','mcp-fixture-only','MCP_BEARER');
    $validation=(new RunDef\Knowledge\Compiler($repo,$db))->validate($repo->require('external.erp'));$assert($validation['valid']);
    $catalog=$service->discover('external.erp',$human);$assert($catalog['status']==='DISCOVERED'&&$catalog['executable']===false);$assert(count($catalog['catalog']->tools)===2&&count($catalog['catalog']->resources)===1&&count($catalog['catalog']->resourceTemplates)===1&&count($catalog['catalog']->prompts)===1);
    $calls=$fixture->state()['calls'];$assert(array_column($calls,'method')===['initialize','notifications/initialized','tools/list','tools/list','resources/list','resources/templates/list','prompts/list']);$assert($calls[2]['session']&&$calls[2]['version']==='2025-11-25');$assert(!str_contains(json_encode($catalog),'mcp-fixture-only'));
    $same=$service->discover('external.erp',$human);$assert($same['catalog_digest']===$catalog['catalog_digest']);
    $reject(fn()=>$service->review($same['id'],'wrong',true,$human));$reject(fn()=>$service->review($same['id'],$same['catalog_digest'],true,$system));
    $approved=$service->review($same['id'],$same['catalog_digest'],true,$human);$assert($approved['status']==='APPROVED'&&$approved['executable']===false);$reject(fn()=>$service->review($same['id'],$same['catalog_digest'],true,$human));
    echo "[OK] Handshake, sesión, paginación y catálogo completo; revisión no habilita llamadas\n";
    $factory->build($app['id'])['secrets']->put('mcp_test','mcp-fixture-only','MCP_BEARER');$assert($service->detail($same['id'],$human)['status']==='STALE');$reject(fn()=>$service->review($catalog['id'],$catalog['catalog_digest'],true,$human));
    $same=$service->discover('external.erp',$human);$service->review($same['id'],$same['catalog_digest'],true,$human);
    echo "[OK] Rotación de credenciales invalida la revisión sin exponer hashes del secreto en claro\n";
    $fixture->mode('changed');$changed=$service->discover('external.erp',$human);$assert($changed['catalog_digest']!==$catalog['catalog_digest']);$assert($service->detail($same['id'],$human)['status']==='STALE');$reject(fn()=>$service->review($catalog['id'],$catalog['catalog_digest'],true,$human));
    $rejected=$service->review($changed['id'],$changed['catalog_digest'],false,$human);$assert($rejected['status']==='REJECTED');
    $fixture->mode('sse');$streamed=$service->discover('external.erp',$human);$assert($streamed['status']==='DISCOVERED'&&$streamed['catalog_digest']===$catalog['catalog_digest']);
    $fixture->mode('templates_absent');$noTemplates=$service->discover('external.erp',$human);$assert(count($noTemplates['catalog']->resources)===1&&$noTemplates['catalog']->resourceTemplates===[]);
    $modified=$definition;$modified['payload']['enabled']=false;$repo->save($modified);$assert($service->detail($streamed['id'],$human)['status']==='STALE');$reject(fn()=>$service->review($streamed['id'],$streamed['catalog_digest'],true,$human));$repo->save($definition);
    echo "[OK] Cambio de esquema/configuración invalida revisión; SSE y rechazo conservan evidencia\n";
    foreach(['wrong_version','bad_id','bad_json','redirect','server_request','oversize','duplicate','cursor_loop','echo_secret']as$mode){$fixture->mode($mode);$reject(fn()=>$service->discover('external.erp',$human));$latest=$service->listing($human)[0];$assert($latest['status']==='FAILED'&&$latest['catalog_digest']===null);}
    $fixture->mode('normal');$before=count($fixture->state()['calls']);
    $factory->build($app['id'])['secrets']->put('mcp_test','mcp-fixture-only','LLM_OPENAI');$reject(fn()=>$service->discover('external.erp',$human));$assert(count($fixture->state()['calls'])===$before);$factory->build($app['id'])['secrets']->put('mcp_test','mcp-fixture-only','MCP_BEARER');
    foreach([['endpoint_key'=>'fixture','api_key'=>'forbidden'],['endpoint_key'=>'fixture','url'=>$fixture->url],['endpoint_key'=>'fixture','command'=>'sh'],['endpoint_key'=>'fixture','secret_ref'=>'raw-token']]as$payload)$reject(fn()=>ServerMetadata::validate($payload));
    foreach([['url'=>$fixture->url],['url'=>'https://127.0.0.1/mcp'],['url'=>'https://169.254.169.254/mcp'],['url'=>'https://100.64.0.1/mcp'],['url'=>'https://224.0.0.1/mcp'],['url'=>'https://[ff02::1]/mcp'],['url'=>'https://example.test/mcp'],['url'=>'https://example.test/mcp','addresses'=>['127.0.0.1']]]as$unsafe)$reject(fn()=>(new DiscoveryClient($unsafe,null,1,static function():void{}))->discover());
    $assert(count($fixture->state()['calls'])===$before);
    echo "[OK] Respuestas inválidas, redirecciones, SSRF, comandos y credenciales de otro propósito se rechazan\n";
    $steps=0;$before=count($fixture->state()['calls']);$reject(fn()=>(new DiscoveryClient($endpoint,'mcp-fixture-only',5,static function()use(&$steps):void{if(++$steps===2)throw new RunDef\Core\Security\AuthorizationException('Revocado.');}))->discover());$assert(count($fixture->state()['calls'])===$before+1);
    $fixture->mode('slow');$started=microtime(true);$reject(fn()=>(new DiscoveryClient($endpoint,'mcp-fixture-only',1,static function():void{}))->discover());$assert(microtime(true)-$started<2.5);$fixture->mode('normal');
    echo "[OK] Autoridad comprobada por petición y deadline de discovery sin reintentos automáticos\n";

    $fake=new ExecutionContext(['application_id'=>$app['id'],'environment'=>'testing','tenant'=>$app['tenant_id'],'roles'=>['ADMIN'],'permissions'=>['mcp.catalog.review'],'user'=>['id'=>Uuid::v4()]]);$reject(fn()=>$service->listing($fake));$reject(fn()=>$service->discover('external.erp',$fake));$reject(fn()=>$factory->build($other['id'])['mcp_catalogs']->detail($catalog['id'],ExecutionContext::system()));
    $userId=Uuid::v4();$roleId=Uuid::v4();$username='mcp_reader_'.bin2hex(random_bytes(5));$password=bin2hex(random_bytes(16));
    $db->execute('INSERT INTO users(id,username,display_name,password_hash,active,created_at) VALUES(:id,:name,:label,:password,1,NOW())',['id'=>$userId,'name'=>$username,'label'=>'MCP scoped reader','password'=>password_hash($password,PASSWORD_DEFAULT)]);
    grantTestTenantMembership($db,$userId,$app['tenant_id']);
    $db->execute('INSERT INTO roles(id,code,name) VALUES(:id,:code,:name)',['id'=>$roleId,'code'=>'MCP_TEST_'.bin2hex(random_bytes(5)),'name'=>'MCP reader']);$db->execute('INSERT INTO user_roles(user_id,role_id) VALUES(:user,:role)',['user'=>$userId,'role'=>$roleId]);
    foreach(['mcp.catalog.read:'.$app['id'],'mcp.catalog.discover:'.$app['id'].':external.erp','definitions.write','definitions.publish']as$grant){$permission=$db->fetchOne('SELECT id FROM permissions WHERE code=:code',['code'=>$grant]);if(!$permission){$permission=['id'=>Uuid::v4()];$permissionIds[]=$permission['id'];$db->execute('INSERT INTO permissions(id,code,name) VALUES(:id,:code,:name)',['id'=>$permission['id'],'code'=>$grant,'name'=>$grant]);}$db->execute('INSERT INTO role_permissions(role_id,permission_id) VALUES(:role,:permission)',['role'=>$roleId,'permission'=>$permission['id']]);}
    $reader=new ExecutionContext(['application_id'=>$app['id'],'environment'=>'testing','tenant'=>$app['tenant_id'],'user'=>['id'=>$userId]]);
    $assert(count($service->listing($reader))>0);$reject(fn()=>$service->review($streamed['id'],$streamed['catalog_digest'],true,$reader));
    $authoring=new RunDef\Knowledge\AuthoringService($c->get('auth'),$repo,new RunDef\Knowledge\Compiler($repo,$db),$c->get('releases'),$app['id'],'testing',$db);
    $reject(fn()=>$authoring->publish('external.erp',$reader->get('user')));
    $reject(fn()=>$authoring->save($definition,$reader->get('user')));$reject(fn()=>$authoring->save(array_merge($definition,['type'=>'ENTITY','payload'=>['attributes'=>[['code'=>'name','name'=>'Name','data_type'=>'STRING']]]]),$reader->get('user')));$authoring->save($definition,$actor);
    $server=new HttpTestServer(false,['RUNDEF_MCP_ENDPOINTS'=>json_encode($config['mcp']['endpoints'],JSON_THROW_ON_ERROR)]);[$status]=$server->request('anon','GET','/api/mcp/catalogs');$assert($status===401);[$status,$login]=$server->request('admin','POST','/api/auth/login',['username'=>'admin','password'=>getenv('RUNDEF_ADMIN_PASSWORD')]);$assert($status===200);$csrf=$login['data']['csrf'];$server->request('admin','POST','/api/applications/active',['id'=>$app['id']],$csrf);
    [$status]=$server->request('admin','POST','/api/mcp/discover',['server'=>'external.erp']);$assert($status===419);[$status]=$server->request('admin','GET','/api/mcp/catalogs/'.$catalog['id']);$assert($status===200);$server->request('admin','POST','/api/applications/active',['id'=>$other['id']],$csrf);[$status]=$server->request('admin','GET','/api/mcp/catalogs/'.$catalog['id']);$assert($status===409);
    $server->request('admin','POST','/api/applications/active',['id'=>$app['id']],$csrf);[$status,$found]=$server->request('admin','POST','/api/mcp/discover',['server'=>'external.erp'],$csrf);$assert($status===200);$httpCatalog=$found['data'];[$status]=$server->request('admin','POST','/api/mcp/catalogs/'.$httpCatalog['id'].'/review',['digest'=>$httpCatalog['catalog_digest'],'approved'=>true],$csrf);$assert($status===200);
    $server->request('reader','POST','/api/auth/login',['username'=>'admin','password'=>getenv('RUNDEF_ADMIN_PASSWORD')]);[$unused,$session]=$server->request('reader','GET','/api/auth/me');$server->request('reader','POST','/api/applications/active',['id'=>$app['id']],$session['data']['csrf']);[$status,$session]=$server->request('reader','POST','/api/auth/login',['username'=>$username,'password'=>$password]);$assert($status===200);$readerCsrf=$session['data']['csrf'];$assert($session['data']['access']['mcp.catalog.read']);
    [$status]=$server->request('reader','GET','/api/mcp/catalogs');$assert($status===200);[$status]=$server->request('reader','POST','/api/mcp/catalogs/'.$httpCatalog['id'].'/review',['digest'=>$httpCatalog['catalog_digest'],'approved'=>false],$readerCsrf);$assert($status===403);
    [$status]=$server->request('reader','POST','/api/mcp/discover',['server'=>'external.erp'],$readerCsrf);$assert($status===200);
    $db->execute('DELETE FROM role_permissions WHERE role_id=:id',['id'=>$roleId]);$before=count($fixture->state()['calls']);[$status]=$server->request('reader','POST','/api/mcp/discover',['server'=>'external.erp'],$readerCsrf);$assert($status===403&&count($fixture->state()['calls'])===$before);
    echo "[OK] Sesión/CSRF, contexto confiable y ámbito por aplicación protegen las rutas MCP\n";
    $release=$c->get('releases')->prepare($app['id'],'testing','MCP registered',$actor);$c->get('releases')->activate($app['id'],'testing',$release['id'],$release['digest'],0,$actor);$repo->save($modified);
    $assert($service->servers($human)[0]['enabled']===true);$pinned=$service->discover('external.erp',$human);$assert($pinned['status']==='DISCOVERED');
    $disabled=$c->get('releases')->prepare($app['id'],'testing','MCP disabled',$actor);$c->get('releases')->activate($app['id'],'testing',$disabled['id'],$disabled['digest'],1,$actor);$assert($service->detail($pinned['id'],$human)['status']==='STALE');$before=count($fixture->state()['calls']);$reject(fn()=>$service->discover('external.erp',$human));$assert(count($fixture->state()['calls'])===$before);
    echo "[OK] Discovery usa el release activo; borradores no alteran el servidor publicado\n";
    $all=$fixture->state()['calls'];$assert(!array_filter($all,static fn($call)=>in_array($call['method'],['tools/call','resources/read','prompts/get'],true)));
}finally{if($server)$server->close();$fixture->close();$apps->delete($app['id']);$apps->delete($other['id']);if($roleId){$db->execute('DELETE FROM role_permissions WHERE role_id=:id',['id'=>$roleId]);$db->execute('DELETE FROM user_roles WHERE role_id=:id',['id'=>$roleId]);$db->execute('DELETE FROM roles WHERE id=:id',['id'=>$roleId]);}if($userId)$db->execute('DELETE FROM users WHERE id=:id',['id'=>$userId]);foreach($permissionIds as$id)$db->execute('DELETE FROM permissions WHERE id=:id',['id'=>$id]);}
echo "Resultado: MCP discovery OK\n";
