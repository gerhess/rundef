<?php
declare(strict_types=1);

namespace RunDef\Runtime\Registry;

use RuntimeException;

final class HandlerRegistry
{
    private $handlers = [];
    public function register(string $type, callable $handler): void { $this->handlers[strtoupper($type)] = $handler; }
    public function has(string $type): bool { return isset($this->handlers[strtoupper($type)]); }
    public function resolve(string $type): callable { $key = strtoupper($type); if (!$this->has($key)) throw new RuntimeException("Handler no registrado: {$type}"); return $this->handlers[$key]; }
    public function catalog(): array { return array_keys($this->handlers); }
}

