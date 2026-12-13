<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use RunDef\Knowledge\DefinitionReader;
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Knowledge\DefinitionSnapshot;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\Engine\DataEngine;
use RunDef\Runtime\Engine\EventEngine;
use RunDef\Runtime\Engine\ExpressionEngine;
use RunDef\Runtime\Engine\FunctionEngine;
use RunDef\Runtime\Engine\ProcessEngine;
use RunDef\Runtime\Engine\QueryEngine;
use RunDef\Runtime\Engine\RuleEngine;

$container = require dirname(__DIR__).'/bootstrap.php';
$applications = $container->get('applications');
$application = $applications->create('snapshot_'.bin2hex(random_bytes(5)), 'Snapshot regression');
$repo = new DefinitionRepository($container->get('db'), $application['id']);
$ok = $failed = 0;
$assert = static function (bool $value, string $message = 'Aserción fallida'): void {
    if (!$value) throw new RuntimeException($message);
};
$test = static function (string $name, callable $operation) use (&$ok, &$failed): void {
    try { $operation(); $ok++; echo "[OK] {$name}\n"; }
    catch (Throwable $error) { $failed++; echo "[FAIL] {$name}: {$error->getMessage()}\n"; }
};
$rejects = static function (callable $operation) use ($assert): void {
    $rejected = false;
    try { $operation(); } catch (RuntimeException $error) { $rejected = true; }
    $assert($rejected, 'Se esperaba un rechazo.');
};
$processes = static function (DefinitionReader $reader) use ($container): ProcessEngine {
    $expressions = new ExpressionEngine();
    $functions = new FunctionEngine($reader, $expressions);
    $rules = new RuleEngine($reader, $expressions);
    $data = new DataEngine($container->get('db'), $reader);
    $queries = new QueryEngine($reader, $data, $expressions);
    $events = new EventEngine($reader);
    $expressions->setFunctionEngine($functions);
    $expressions->setRuleEngine($rules);
    $expressions->setQueryEngine($queries);
    $engine = new ProcessEngine($reader, $expressions, $rules, $queries, $data, $events);
    $events->setProcessEngine($engine);
    return $engine;
};
try {
    $value = $repo->save(['namespace'=>'snapshot', 'code'=>'value', 'type'=>'FUNCTION', 'name'=>'Value',
        'payload'=>['expression'=>['type'=>'CONSTANT', 'value'=>10]]]);
    $decision = $repo->save(['namespace'=>'snapshot', 'code'=>'decision', 'type'=>'RULE', 'name'=>'Decision',
        'payload'=>['when'=>true, 'then'=>['type'=>'FUNCTION_CALL', 'function'=>'snapshot.value'], 'else'=>99]]);
    $process = $repo->save(['namespace'=>'snapshot', 'code'=>'run', 'type'=>'PROCESS', 'name'=>'Run',
        'payload'=>['steps'=>[['type'=>'RETURN', 'value'=>['type'=>'RULE_CALL', 'rule'=>'snapshot.decision']]]]]);
    $snapshot = DefinitionSnapshot::capture($application['id'], $repo);
    $context = ExecutionContext::system();

    $test('Snapshot ejecuta proceso y dependencias por referencia e ID', static function () use ($snapshot, $processes, $process, $context, $assert): void {
        $assert($processes($snapshot)->execute($process['id'], [], $context)['result'] === 10);
        $assert(count($snapshot->list('function')) === 1);
    });
    $value['payload']['expression']['value'] = 20;
    $repo->save($value);
    $decision['payload']['when'] = false;
    $repo->save($decision);
    $test('Editar borradores no cambia dependencias capturadas', static function () use ($snapshot, $repo, $processes, $context, $assert): void {
        $assert($processes($snapshot)->execute('snapshot.run', [], $context)['result'] === 10);
        $assert($processes($repo)->execute('snapshot.run', [], $context)['result'] === 99);
    });
    $test('Una referencia ausente no consulta el repositorio mutable', static function () use ($repo, $snapshot, $rejects, $application): void {
        $repo->save(['namespace'=>'snapshot', 'code'=>'later', 'type'=>'FUNCTION', 'name'=>'Later',
            'payload'=>['expression'=>30]]);
        $rejects(static fn() => $snapshot->require('snapshot.later'));
        $rejects(static fn() => $snapshot->require('snapshot.value', 'RULE'));
        $foreign = $snapshot->list();
        $foreign[0]['application_id'] = 'another-application';
        $rejects(static fn() => new DefinitionSnapshot($application['id'], $foreign));
    });
    $test('Serialización conserva el digest y la ejecución', static function () use ($snapshot, $assert, $processes, $context): void {
        $manifest = json_decode(json_encode($snapshot->manifest(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $restored = DefinitionSnapshot::restore($manifest, $snapshot->digest());
        $assert($restored->digest() === $snapshot->digest());
        $assert($processes($restored)->execute('snapshot.run', [], $context)['result'] === 10);
    });
    $test('Cambiar el contenido invalida el digest esperado', static function () use ($snapshot, $rejects): void {
        $manifest = $snapshot->manifest();
        $manifest['definitions'][0]['name'] = 'Tampered';
        $rejects(static fn() => DefinitionSnapshot::restore($manifest, $snapshot->digest()));
    });
    $test('Modificar arrays devueltos no altera el snapshot', static function () use ($snapshot, $assert): void {
        $definition = $snapshot->require('snapshot.value');
        $definition['payload']['expression']['value'] = 300;
        $assert($snapshot->require('snapshot.value')['payload']['expression']['value'] === 10);
    });
    $test('Digest estable ante orden de definiciones y campos', static function () use ($snapshot, $application, $assert): void {
        $definitions = array_reverse($snapshot->list());
        foreach ($definitions as &$definition) $definition = array_reverse($definition, true);
        unset($definition);
        $reordered = new DefinitionSnapshot($application['id'], $definitions);
        $assert($reordered->digest() === $snapshot->digest());
    });
    $test('Referencias PHP externas no permiten mutar el snapshot', static function () use ($snapshot, $application, $assert): void {
        $definitions = $snapshot->list();
        $external = 10;
        foreach ($definitions as &$definition) {
            if ($definition['type'] === 'FUNCTION') $definition['payload']['expression']['value'] =& $external;
        }
        unset($definition);
        $detached = new DefinitionSnapshot($application['id'], $definitions);
        $external = 900;
        $assert($detached->require('snapshot.value')['payload']['expression']['value'] === 10);
    });
    $test('Conserva el orden de colecciones con claves y lo incluye en el digest', static function () use ($snapshot, $application, $assert): void {
        $definition = $snapshot->require('snapshot.value');
        $definition['payload']['expression']['value'] = ['z'=>1, 'a'=>2];
        $original = new DefinitionSnapshot($application['id'], [$definition]);
        $assert(array_keys($original->require('snapshot.value')['payload']['expression']['value']) === ['z', 'a']);
        $definition['payload']['expression']['value'] = ['a'=>2, 'z'=>1];
        $reordered = new DefinitionSnapshot($application['id'], [$definition]);
        $assert($original->digest() !== $reordered->digest());
    });
    $test('Rechaza duplicados y códigos cortos ambiguos', static function () use ($snapshot, $application, $rejects): void {
        $definitions = $snapshot->list();
        $rejects(static fn() => new DefinitionSnapshot($application['id'], [$definitions[0], $definitions[0]]));
        $other = $snapshot->require('snapshot.value');
        $other['id'] = 'another-id';
        $other['namespace'] = 'other';
        $definitions[] = $other;
        $ambiguous = new DefinitionSnapshot($application['id'], $definitions);
        $rejects(static fn() => $ambiguous->require('value'));
    });
} finally {
    $applications->delete($application['id']);
}
echo "Resultado: {$ok} OK, {$failed} fallidas\n";
exit($failed ? 1 : 0);
