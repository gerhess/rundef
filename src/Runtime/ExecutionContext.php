<?php
declare(strict_types=1);

namespace RunDef\Runtime;

use RunDef\Support\Uuid;

final class ExecutionContext
{
    private $values;
    private bool $system = false;
    private bool $endpoint = false;
    private ?array $durableEffect = null;

    public function __construct(array $values = [])
    {
        $this->values = array_merge([
            'application' => '', 'tenant' => 'default', 'environment' => 'testing',
            'user' => null, 'roles' => [], 'permissions' => [], 'parameters' => [],
            'variables' => [], 'locale' => 'es_AR', 'trace_id' => Uuid::v4(),
            'max_depth' => 64, 'max_steps' => 10000,
        ], $values);
    }

    public function get(string $key, $default = null) { return $this->values[$key] ?? $default; }
    public function all(): array { return $this->values; }
    public function variable(string $name, $default = null) { return $this->values['variables'][$name] ?? $default; }
    public function withVariable(string $name, $value): self { $copy = clone $this; $copy->values['variables'][$name] = $value; return $copy; }
    public function withVariables(array $variables): self { $copy=clone $this; $copy->values['variables']=$variables; return $copy; }
    public function withLimits(int $steps, int $depth=64): self { $copy=clone $this; $copy->values['max_steps']=$steps; $copy->values['max_depth']=$depth; return $copy; }
    /** Host-only effect control; JSON/context values cannot enable this mode. */
    public function withDurableEffect(string $key, int $deadline): self { $copy=clone $this; $copy->durableEffect=['key'=>$key,'deadline'=>$deadline]; return $copy; }
    public function durableEffect(): ?array { return $this->durableEffect; }
    public function traceId(): string { return $this->values['trace_id']; }

    /** Only trusted host code creates system jobs; request arrays cannot set it. */
    public static function system(array $values=[]): self
    {
        $context = new self($values);
        $context->system = true;
        return $context;
    }

    public static function endpoint(array $values): self
    {
        $context = new self($values);
        $context->endpoint = true;
        return $context;
    }

    public function isSystem(): bool { return $this->system; }
    public function isEndpoint(): bool { return $this->endpoint; }

    public function toQueue(): array
    {
        return ['context_version'=>1,'authority'=>$this->system?'system':($this->endpoint?'endpoint':'user'),'values'=>$this->values];
    }

    /** Only deserialize server-owned integration messages, never request bodies. */
    public static function fromTrustedQueue(array $stored): self
    {
        if (!isset($stored['context_version'])) {
            if (!empty($stored['integration']['principal'])) return self::endpoint($stored);
            return empty($stored['user']) ? self::system($stored) : new self($stored);
        }
        if ($stored['context_version'] !== 1 || !is_array($stored['values'] ?? null)) {
            throw new \RuntimeException('Formato de contexto de cola inválido.');
        }
        if ($stored['authority'] === 'system') return self::system($stored['values']);
        if ($stored['authority'] === 'endpoint') return self::endpoint($stored['values']);
        if ($stored['authority'] === 'user') return new self($stored['values']);
        throw new \RuntimeException('Autoridad de cola inválida.');
    }
}

