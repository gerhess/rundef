<?php
declare(strict_types=1);

namespace RunDef\Core;

use RuntimeException;

final class Container
{
    private $values = [];
    public function set(string $id, $value): void { $this->values[$id] = $value; }
    public function get(string $id) { if (!array_key_exists($id, $this->values)) throw new RuntimeException("Servicio no registrado: {$id}"); return $this->values[$id]; }
    public function has(string $id): bool { return array_key_exists($id, $this->values); }
}

