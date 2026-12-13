<?php
declare(strict_types=1);

use RunDef\Core\Container;
use RunDef\Core\Database\Database;
use RunDef\Core\Security\Auth;
use RunDef\Knowledge\Compiler;
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Knowledge\ApplicationRepository;
use RunDef\Runtime\Registry\CapabilityRegistry;
use RunDef\Support\Autoloader;

if (PHP_SAPI !== 'cli' && is_file(__DIR__.'/storage/.vault-maintenance')) {
    http_response_code(503);
    header('Retry-After: 60');
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Service temporarily unavailable.';
    exit;
}
require_once __DIR__.'/src/Support/Autoloader.php';
Autoloader::register(__DIR__);
$app=require __DIR__.'/config/app.php';
if (!date_default_timezone_set($app['timezone'])) {
    throw new RuntimeException('RUNDEF_TIMEZONE no es una zona horaria válida.');
}
$dbConfig=require __DIR__.'/config/database.php';
if(session_status()===PHP_SESSION_NONE){session_name($app['session_name']);session_set_cookie_params(0,$app['base_url']?:'/','',!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off',true);session_start();}
$container = new Container();
$db = new Database($dbConfig);
$auth = new Auth($db);
$applications = new ApplicationRepository($db);
$defaultApplicationId = '11111111-1111-4111-8111-111111111111';
$selectedApplicationId = (string)($_SESSION['rundef_application_id'] ?? $defaultApplicationId);
$loggedUser=$auth->user();
if($loggedUser){$accessible=(new \RunDef\Core\Security\TenantAccess($db))->listing($loggedUser);if(!in_array($selectedApplicationId,array_column($accessible,'id'),true)){$selectedApplicationId=$accessible[0]['id']??'';if($selectedApplicationId!=='')$_SESSION['rundef_application_id']=$selectedApplicationId;else unset($_SESSION['rundef_application_id']);}}
if (!$loggedUser && !$applications->find($selectedApplicationId)) {
    $fallback = $applications->find($defaultApplicationId) ?? ($applications->list()[0] ?? null);
    $selectedApplicationId = $fallback['id'] ?? '';
    if ($selectedApplicationId !== '') $_SESSION['rundef_application_id'] = $selectedApplicationId;
    else unset($_SESSION['rundef_application_id']);
}
$appId = $selectedApplicationId;
$activeApplication = $appId !== '' ? $applications->require($appId) : null;
$repo = new DefinitionRepository($db, $appId);
$releases = new RunDef\Knowledge\ReleaseService($db, $auth);
$factory = new RunDef\Runtime\RuntimeFactory($db, $releases, $app);
$services = $factory->build($appId);
$services += [
    'config'=>$app, 'db'=>$db, 'auth'=>$auth, 'applications'=>$applications,
    'active_application'=>$activeApplication, 'definitions'=>$repo,
    'compiler'=>new Compiler($repo, $db, 'COMPATIBILITY'),
    'capabilities'=>new CapabilityRegistry(), 'releases'=>$releases, 'runtime_factory'=>$factory,
];
$services['authoring'] = new RunDef\Knowledge\AuthoringService($auth,$repo,$services['compiler'],$releases,$appId,$app['environment'],$db);
$services['process_runner'] = new RunDef\Runtime\Durable\ProcessRunner($db,$factory,$appId,$app['environment']);
foreach ($services as $id=>$service) $container->set($id, $service);
return $container;
