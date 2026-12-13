<?php
declare(strict_types=1);

namespace RunDef\Runtime\Engine;

use RunDef\Knowledge\DefinitionReader;
use RunDef\Runtime\ExecutionContext;
use RuntimeException;

final class EntityLifecycleEngine
{
    private $repo;
    private $expressions;
    private $rules;
    private $processes;
    private $stack = [];

    public function __construct(DefinitionReader $repo, ExpressionEngine $expressions, RuleEngine $rules, ProcessEngine $processes)
    {
        $this->repo = $repo;
        $this->expressions = $expressions;
        $this->rules = $rules;
        $this->processes = $processes;
    }

    public function run(string $event, array $definition, ?array $previous, ?array $current, array $changed, ExecutionContext $context): array
    {
        $event = strtoupper($event);
        $identity = $definition['id'].'|'.$event.'|'.($current['id'] ?? $previous['id'] ?? 'new');
        if (in_array($identity, $this->stack, true)) throw new RuntimeException("Recursión de ciclo de vida detectada en {$event} para {$definition['namespace']}.{$definition['code']}");
        $this->stack[] = $identity;
        $results = [];
        try {
            $payload = ['current'=>$current,'previous'=>$previous,'changed'=>$changed,'operation'=>$event,'entity'=>$definition['namespace'].'.'.$definition['code']];
            $hookContext = $context;
            foreach ($payload as $key=>$value) $hookContext = $hookContext->withVariable($key, $value);
            foreach ($definition['payload']['behaviors'] ?? [] as $behavior) {
                if (empty($behavior['enabled']) && array_key_exists('enabled', $behavior)) continue;
                $configuredEvent = strtoupper((string)($behavior['event'] ?? ''));
                if ($configuredEvent !== $event && !($event === 'AFTER_UPDATE' && $configuredEvent === 'ON_CHANGE')) continue;
                if ($configuredEvent === 'ON_CHANGE') {
                    $attribute = (string)($behavior['attribute'] ?? '');
                    if ($attribute === '' || !in_array($attribute, $changed, true)) continue;
                }
                if (!empty($behavior['when']) && !$this->expressions->evaluate($behavior['when'], $hookContext)) continue;
                $arguments = $this->arguments($behavior['arguments'] ?? [], $payload, $hookContext);
                if (!empty($behavior['rule'])) {
                    $result = $this->rules->execute((string)$behavior['rule'], $arguments, $hookContext);
                    $results[] = $result;
                    $accepted = is_bool($result['result']) ? $result['result'] : (bool)$result['condition'];
                    if (strpos($event, 'BEFORE_') === 0 && !empty($behavior['reject_on_false']) && !$accepted) {
                        throw new RuntimeException((string)($behavior['message'] ?? 'La operación fue rechazada por una regla de negocio.'));
                    }
                } elseif (!empty($behavior['process'])) {
                    $results[] = $this->processes->execute((string)$behavior['process'], $arguments, $hookContext);
                }
            }
            return $results;
        } finally {
            array_pop($this->stack);
        }
    }

    private function arguments(array $configured, array $defaults, ExecutionContext $context): array
    {
        if (!$configured) return $defaults;
        $arguments = [];
        foreach ($configured as $name=>$expression) $arguments[$name] = $this->expressions->evaluate($expression, $context);
        return $arguments;
    }
}
