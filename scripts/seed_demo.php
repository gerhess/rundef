<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__);
$template = json_decode((string)file_get_contents($root . '/app/definitions/demo.json'), true);
if (!is_array($template)) throw new RuntimeException('El paquete declarativo de demo no es válido.');

$container = require $root . '/bootstrap.php';
$application = $container->get('applications')->find((string)$template['application']['code']);
if (!$application) throw new RuntimeException('Primero creá la aplicación desde la pantalla Aplicaciones.');

$db = $container->get('db');
$repository = new RunDef\Knowledge\DefinitionRepository($db, $application['id']);
$data = new RunDef\Runtime\Engine\DataEngine($db, $repository);
$context = RunDef\Runtime\ExecutionContext::system(['tenant' => 'default']);
$recordSet = $template['records'] ?? [];
$records = array_is_list($recordSet) ? $recordSet : ($recordSet['es'] ?? []);
$entities = array_values(array_unique(array_column($records, 'entity')));
foreach ($entities as $entity) {
    if ($data->list($entity, $context, 1, 0)) {
        echo "La aplicación ya tiene datos de ejemplo.\n";
        exit;
    }
}

$references = [];
$resolve = function ($value) use (&$resolve, &$references) {
    if (!is_array($value)) return $value;
    if (array_keys($value) === ['$ref']) {
        $key = (string)$value['$ref'];
        if (!isset($references[$key])) throw new RuntimeException("Referencia de ejemplo inexistente: {$key}");
        return $references[$key];
    }
    foreach ($value as $key => $item) $value[$key] = $resolve($item);
    return $value;
};

foreach ($records as $record) {
    $created = $data->create((string)$record['entity'], $resolve($record['values'] ?? []), $context);
    if (!empty($record['key'])) $references[(string)$record['key']] = $created['id'];
}
echo "Datos declarativos de ejemplo creados.\n";
