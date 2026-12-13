<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use RunDef\Knowledge\DefinitionRepository;
use RunDef\Knowledge\DefinitionSnapshot;

$container = require dirname(__DIR__).'/bootstrap.php';
$db = $container->get('db');
$apps = $container->get('applications');
$app = $apps->create('release_race_'.bin2hex(random_bytes(4)), 'Release concurrency regression');
$repo = new DefinitionRepository($db, $app['id']);
$repo->save(['namespace'=>'race','code'=>'value','type'=>'FUNCTION','name'=>'Value','payload'=>['expression'=>10]]);
$actor = $db->fetchOne("SELECT id,username FROM users WHERE username='admin'");
$release = $container->get('releases')->prepare($app['id'],'testing','Race candidate',$actor);
$workerFile = tempnam(sys_get_temp_dir(), 'rundef-release-worker-');
$logFile = tempnam(sys_get_temp_dir(), 'rundef-release-race-');
$workers = [];
$ok = $failed = 0;
$assert = static function (bool $condition, string $message = 'Aserción fallida'): void {
    if (!$condition) throw new RuntimeException($message);
};
$test = static function (string $name, callable $operation) use (&$ok, &$failed): void {
    try { $operation(); $ok++; echo "[OK] {$name}\n"; }
    catch (Throwable $error) { $failed++; echo "[FAIL] {$name}: {$error->getMessage()}\n"; }
};
$root = dirname(__DIR__);
file_put_contents($workerFile, '<?php $root='.var_export($root,true).';' . <<<'PHP'

$container = require $root.'/bootstrap.php';
$db = $container->get('db');
$db->execute('SET SESSION innodb_lock_wait_timeout=5');
echo "READY\n"; fflush(STDOUT);
if (trim((string)fgets(STDIN)) !== 'go') exit(3);
if ($argv[1] === 'activate') {
    try {
        $container->get('releases')->activate($argv[2], 'testing', $argv[3], $argv[4], 0, ['id'=>$argv[5]]);
        echo "ACTIVATED\n"; exit(0);
    } catch (RuntimeException $error) {
        echo "REJECTED\n"; exit(2);
    }
}
$repo = new RunDef\Knowledge\DefinitionRepository($db, $argv[2]);
$definition = $repo->require('race.value');
$definition['payload']['expression'] = 20;
$repo->save($definition);
echo "SAVED\n";
PHP);
$start = static function (string $mode) use ($workerFile,$logFile,$app,$release,$actor,&$workers,$assert): int {
    $process = proc_open([PHP_BINARY,$workerFile,$mode,$app['id'],$release['id'],$release['digest'],$actor['id']],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['file',$logFile,'a']],$pipes,dirname(__DIR__));
    $assert(is_resource($process),'No inició el worker concurrente.');
    $workers[] = ['process'=>$process,'pipes'=>$pipes];
    $index = count($workers)-1;
    stream_set_timeout($pipes[1],10);
    $assert(trim((string)fgets($pipes[1])) === 'READY','El worker no quedó listo.');
    return $index;
};
try {
    $test('Dos activaciones simultáneas con la misma revisión no se sobrescriben', static function () use ($start,&$workers,$assert,$container,$app,$db): void {
        $indices = [$start('activate'),$start('activate')];
        foreach ($indices as $index) { fwrite($workers[$index]['pipes'][0],"go\n"); fclose($workers[$index]['pipes'][0]); }
        $codes = [];
        foreach ($indices as $index) {
            stream_get_contents($workers[$index]['pipes'][1]);
            fclose($workers[$index]['pipes'][1]);
            $codes[] = proc_close($workers[$index]['process']);
            $workers[$index] = null;
        }
        sort($codes);
        $assert($codes === [0,2], 'Sólo una de las dos activaciones debe completar.');
        $assert($container->get('releases')->binding($app['id'],'testing')['generation'] === 1);
        $assert((int)$db->fetchOne('SELECT COUNT(*) AS total FROM application_release_events WHERE application_id=:app',['app'=>$app['id']])['total'] === 1);
    });
    $test('La captura bloquea edición concurrente hasta fijar el snapshot', static function () use ($db,$app,$repo,$start,&$workers,$assert): void {
        $index = null;
        $snapshot = $db->transaction(static function () use ($db,$app,$repo,$start,&$workers,$assert,&$index): DefinitionSnapshot {
            $db->fetchOne('SELECT id FROM applications WHERE id=:id FOR UPDATE',['id'=>$app['id']]);
            $index = $start('write');
            fwrite($workers[$index]['pipes'][0],"go\n");
            fclose($workers[$index]['pipes'][0]);
            $read = [$workers[$index]['pipes'][1]]; $write = $except = [];
            $assert(stream_select($read,$write,$except,0,150000) === 0, 'El escritor no respetó el bloqueo de captura.');
            return DefinitionSnapshot::capture($app['id'],$repo);
        });
        $output = stream_get_contents($workers[$index]['pipes'][1]);
        fclose($workers[$index]['pipes'][1]);
        $code = proc_close($workers[$index]['process']);
        $workers[$index] = null;
        $assert($code === 0 && trim($output) === 'SAVED');
        $assert($snapshot->require('race.value')['payload']['expression'] === 10);
        $assert($repo->require('race.value')['payload']['expression'] === 20);
    });
} finally {
    foreach ($workers as $worker) {
        if (!$worker) continue;
        proc_terminate($worker['process']);
        foreach ($worker['pipes'] as $pipe) if (is_resource($pipe)) fclose($pipe);
        proc_close($worker['process']);
    }
    $log = file_get_contents($logFile);
    if ($log !== '') { $failed++; echo "[FAIL] Diagnóstico de workers: {$log}\n"; }
    unlink($workerFile); unlink($logFile);
    $apps->delete($app['id']);
}
echo "Resultado: {$ok} OK, {$failed} fallidas\n";
exit($failed ? 1 : 0);
