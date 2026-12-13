<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use RunDef\Core\Http\Request;
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\ExecutionContext;

$container = require dirname(__DIR__).'/bootstrap.php';
$db = $container->get('db');
$apps = $container->get('applications');
$releases = $container->get('releases');
$factory = $container->get('runtime_factory');
$actor = $db->fetchOne("SELECT id,username FROM users WHERE username='admin'");
$app = $apps->create('release_'.bin2hex(random_bytes(5)), 'Release regression');
$other = $apps->create('legacy_'.bin2hex(random_bytes(5)), 'Legacy regression');
$repo = new DefinitionRepository($db, $app['id']);
$ok = $failed = 0;
$assert = static function (bool $condition, string $message = 'Aserción fallida'): void {
    if (!$condition) throw new RuntimeException($message);
};
$test = static function (string $name, callable $operation) use (&$ok, &$failed): void {
    try { $operation(); $ok++; echo "[OK] {$name}\n"; }
    catch (Throwable $error) { $failed++; echo "[FAIL] {$name}: {$error->getMessage()}\n"; }
};
$rejects = static function (callable $operation) use ($assert): void {
    $caught = false;
    try { $operation(); } catch (RuntimeException $error) { $caught = true; }
    $assert($caught, 'Se esperaba un rechazo.');
};
$execute = static fn(array $runtime) => $runtime['processes']->execute('release.run', [], ExecutionContext::system())['result'];
try {
    $function = $repo->save(['namespace'=>'release','code'=>'value','type'=>'FUNCTION','name'=>'Value',
        'payload'=>['expression'=>10]]);
    $repo->save(['namespace'=>'release','code'=>'run','type'=>'PROCESS','name'=>'Run',
        'payload'=>['steps'=>[['type'=>'RETURN','value'=>['type'=>'FUNCTION_CALL','function'=>'release.value']]]]]);
    $repo->save(['namespace'=>'release','code'=>'endpoint','type'=>'API_ENDPOINT','name'=>'Endpoint',
        'payload'=>['path'=>'/release-test','method'=>'POST','formats'=>['JSON'],'mode'=>'ASYNC',
            'authentication'=>['strategy'=>'NONE'],'dispatch'=>['type'=>'PROCESS','reference'=>'release.run']]]);
    $repo->save(['namespace'=>'release','code'=>'connector','type'=>'CONNECTOR','name'=>'Connector',
        'payload'=>['protocol'=>'REST','base_url'=>'https://example.test','operations'=>[['code'=>'send','path'=>'/send','mode'=>'ASYNC']]]]);
    $repo->save(['namespace'=>'release','code'=>'screen','type'=>'VIEW','name'=>'Screen',
        'payload'=>['components'=>[['id'=>'title','type'=>'text','text'=>'First']]]]);

    $test('Aplicaciones sin activación conservan el repositorio editable', static function () use ($factory,$app,$execute,$assert): void {
        $runtime = $factory->build($app['id']);
        $assert($runtime['runtime_release']['mode'] === 'COMPATIBILITY');
        $assert($execute($runtime) === 10);
    });
    $first = $releases->prepare($app['id'], 'testing', 'Primera', $actor);
    $test('Preparar no publica ni modifica los borradores', static function () use ($releases,$app,$repo,$first,$assert): void {
        $assert($releases->binding($app['id'],'testing')['generation'] === 0);
        $assert($repo->require('release.value')['status'] === 'DRAFT');
        $assert($first['snapshot']['definitions'][0]['status'] === 'PUBLISHED');
    });
    $test('Una sesión o permiso de asistente no concede autoridad de release', static function () use ($releases,$app,$first,$rejects): void {
        $unprivileged = ['id'=>'00000000-0000-4000-8000-000000000000','username'=>'designer','permissions'=>['assistant.manage']];
        $rejects(static fn() => $releases->prepare($app['id'],'testing','No permitido',$unprivileged));
        $rejects(static fn() => $releases->activate($app['id'],'testing',$first['id'],$first['digest'],0,$unprivileged));
    });
    $test('Rechaza digest incorrecto o release de otra aplicación o ambiente', static function () use ($releases,$app,$other,$first,$actor,$rejects): void {
        $rejects(static fn() => $releases->activate($app['id'],'testing',$first['id'],str_repeat('0',64),0,$actor));
        $rejects(static fn() => $releases->activate($other['id'],'testing',$first['id'],$first['digest'],0,$actor));
        $rejects(static fn() => $releases->activate($app['id'],'production',$first['id'],$first['digest'],0,$actor));
    });
    $releases->activate($app['id'],'testing',$first['id'],$first['digest'],0,$actor);
    $pinned = $factory->build($app['id']);
    $test('Un registro de migración perdido no habilita borradores de una app activada', static function () use ($db,$factory,$app,$rejects): void {
        try {
            $db->execute('DELETE FROM schema_migrations WHERE migration=:name',['name'=>'006_application_releases.sql']);
            $rejects(static fn() => $factory->build($app['id']));
        } finally {
            $db->execute('INSERT INTO schema_migrations(migration,applied_at) VALUES(:name,NOW())',['name'=>'006_application_releases.sql']);
        }
    });
    $function['payload']['expression'] = 20;
    $repo->save($function);
    $screen = $repo->require('release.screen');
    $screen['payload']['components'][0]['text'] = 'Second';
    $repo->save($screen);
    $test('Cambiar borradores no afecta motores ni vistas activas', static function () use ($factory,$app,$pinned,$execute,$assert): void {
        $runtime = $factory->build($app['id']);
        $assert($execute($pinned) === 10 && $execute($runtime) === 10);
        $assert($runtime['runtime_definitions']->require('release.screen')['payload']['components'][0]['text'] === 'First');
    });
    $test('La activación no afecta otra aplicación ni otro ambiente', static function () use ($releases,$factory,$other,$app,$assert): void {
        $assert($factory->build($other['id'])['runtime_release']['mode'] === 'COMPATIBILITY');
        $assert($releases->binding($app['id'],'production')['mode'] === 'COMPATIBILITY');
    });
    $request = new Request('POST','/api/external/release-test',[],[],['Content-Type'=>'application/json'],'{}');
    $response = $pinned['integration_gateway']->handle($request);
    $accepted = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
    $assert($response->status() === 202, $response->body());
    $second = $releases->prepare($app['id'],'testing','Segunda',$actor);
    $releases->activate($app['id'],'testing',$second['id'],$second['digest'],1,$actor);
    $test('Nuevas ejecuciones usan el nuevo release y las anteriores conservan el suyo', static function () use ($factory,$app,$execute,$pinned,$assert): void {
        $assert($execute($factory->build($app['id'])) === 20);
        $assert($execute($pinned) === 10);
    });
    $test('Worker ejecuta un mensaje encolado con el release de recepción', static function () use ($factory,$app,$accepted,$first,$assert): void {
        $runtime = $factory->build($app['id']);
        $process = proc_open([PHP_BINARY,dirname(__DIR__).'/scripts/integration_worker.php','--once','--application='.$app['code']],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__));
        $assert(is_resource($process));
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $assert(proc_close($process) === 0 && $error === '', 'Falló el worker CLI: '.$error);
        $summary = json_decode(trim($output), true, 512, JSON_THROW_ON_ERROR);
        $message = $runtime['integrations']->message($accepted['message_id']);
        $assert($summary['completed'] === 1);
        $assert($message['request']['release_id'] === $first['id']);
        $assert($message['response']['data']['result'] === 10);
    });
    $test('Conectores encolados fijan el release desde el motor', static function () use ($pinned,$first,$assert): void {
        $accepted = $pinned['connectors']->invoke('release.connector','send',[],ExecutionContext::system(['release_id'=>'forged']));
        $message = $pinned['integrations']->message($accepted['message_id']);
        $assert($message['request']['release_id'] === $first['id']);
        $pinned['integrations']->complete($message['id'], ['fixture'=>'not sent']);
    });
    $test('Revisión obsoleta no sobrescribe la activación concurrente', static function () use ($releases,$app,$first,$actor,$rejects,$assert): void {
        $rejects(static fn() => $releases->activate($app['id'],'testing',$first['id'],$first['digest'],1,$actor));
        $assert($releases->binding($app['id'],'testing')['generation'] === 2);
    });
    $test('Rollback explícito restaura definiciones sin modificar borradores', static function () use ($releases,$app,$first,$actor,$factory,$execute,$repo,$assert): void {
        $releases->activate($app['id'],'testing',$first['id'],$first['digest'],2,$actor);
        $assert($execute($factory->build($app['id'])) === 10);
        $assert($repo->require('release.value')['payload']['expression'] === 20);
    });
    $test('Un release corrupto falla sin recurrir al borrador mutable', static function () use ($db,$releases,$factory,$app,$second,$actor,$rejects): void {
        $saved = $db->fetchOne('SELECT snapshot_json FROM application_releases WHERE id=:id',['id'=>$second['id']]);
        try {
            $db->execute('UPDATE application_releases SET snapshot_json=:snapshot WHERE id=:id', ['snapshot'=>'{}','id'=>$second['id']]);
            $rejects(static fn() => $factory->build($app['id'],$second['id'],false));
            $rejects(static fn() => $releases->activate($app['id'],'testing',$second['id'],$second['digest'],3,$actor));
        } finally {
            $db->execute('UPDATE application_releases SET snapshot_json=:snapshot WHERE id=:id',['snapshot'=>$saved['snapshot_json'],'id'=>$second['id']]);
        }
    });
    $test('Rechaza referencias o pasos no disponibles antes de preparar', static function () use ($repo,$releases,$app,$actor,$rejects): void {
        $invalid = $repo->save(['namespace'=>'release','code'=>'invalid','type'=>'PROCESS','name'=>'Invalid',
            'payload'=>['steps'=>[['type'=>'NON_EXISTENT']]]]);
        $rejects(static fn() => $releases->prepare($app['id'],'testing','Invalid',$actor));
        $invalid['payload'] = ['steps'=>[['type'=>'EXECUTE_PROCESS','process'=>'release.missing']]];
        $repo->save($invalid);
        $rejects(static fn() => $releases->prepare($app['id'],'testing','Missing dependency',$actor));
        $invalid['payload'] = ['steps'=>[['type'=>'RETURN','value'=>1]]];
        $repo->save($invalid);
    });
    $test('Activaciones quedan auditadas en orden por aplicación y ambiente', static function () use ($db,$app,$first,$second,$actor,$assert): void {
        $events = $db->fetchAll('SELECT * FROM application_release_events WHERE application_id=:app ORDER BY generation',['app'=>$app['id']]);
        $assert(count($events) === 3);
        $assert($events[1]['release_id'] === $second['id'] && $events[2]['release_id'] === $first['id']);
        $assert($events[2]['previous_release_id'] === $second['id'] && $events[2]['actor_id'] === $actor['id']);
    });
    $test('Eliminar una aplicación elimina releases y bindings propios', static function () use ($apps,$app,$db,$assert): void {
        $apps->delete($app['id']);
        foreach (['application_releases','application_release_bindings','application_release_events'] as $table) {
            $assert((int)$db->fetchOne('SELECT COUNT(*) AS total FROM '.$table.' WHERE application_id=:app',['app'=>$app['id']])['total'] === 0);
        }
    });
} finally {
    if ($apps->find($app['id'])) $apps->delete($app['id']);
    $apps->delete($other['id']);
}
echo "Resultado: {$ok} OK, {$failed} fallidas\n";
exit($failed ? 1 : 0);
