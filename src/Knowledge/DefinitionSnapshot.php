<?php
declare(strict_types=1);

namespace RunDef\Knowledge;

use RuntimeException;

/** Immutable, serializable definition set. This is not an approval or a release. */
final class DefinitionSnapshot implements DefinitionReader
{
    private array $manifest;
    private string $digest;

    public function __construct(string $applicationId, array $definitions)
    {
        if ($applicationId === '') throw new RuntimeException('El snapshot requiere una aplicación.');
        $items = [];
        $ids = [];
        foreach ($definitions as $definition) {
            foreach (['id', 'namespace', 'code', 'type', 'name', 'current_version', 'payload'] as $key) {
                if (!array_key_exists($key, $definition)) throw new RuntimeException("El snapshot requiere {$key}.");
            }
            if (isset($definition['application_id']) && $definition['application_id'] !== $applicationId) {
                throw new RuntimeException('El snapshot no puede mezclar aplicaciones.');
            }
            foreach (['id', 'namespace', 'code', 'type', 'name'] as $key) {
                if (!is_string($definition[$key]) || $definition[$key] === '') {
                    throw new RuntimeException("Campo inválido en snapshot: {$key}.");
                }
            }
            if (!is_array($definition['payload']) || (int)$definition['current_version'] < 1) {
                throw new RuntimeException('Payload o versión inválidos en snapshot.');
            }
            $reference = $definition['namespace'].'.'.$definition['code'];
            if (isset($items[$reference]) || isset($ids[$definition['id']])) {
                throw new RuntimeException('Definición duplicada en snapshot.');
            }
            $ids[$definition['id']] = true;
            $items[$reference] = [
                'id' => $definition['id'], 'application_id' => $applicationId,
                'namespace' => $definition['namespace'], 'code' => $definition['code'],
                'type' => strtoupper($definition['type']), 'name' => $definition['name'],
                'description' => $definition['description'] ?? null,
                'current_version' => (int)$definition['current_version'],
                'status' => $definition['status'] ?? 'DRAFT', 'payload' => $definition['payload'],
            ];
        }
        ksort($items, SORT_STRING);
        // Round-trip the JSON data to detach any PHP references held by callers.
        $this->manifest = json_decode(self::encode(self::jsonData([
            'format_version' => 1, 'application_id' => $applicationId,
            'definitions' => array_values($items),
        ])), true, 512, JSON_THROW_ON_ERROR);
        $this->digest = hash('sha256', self::encode($this->manifest));
    }

    public static function capture(string $applicationId, DefinitionReader $reader): self
    {
        return new self($applicationId, $reader->list());
    }

    public static function restore(array $manifest, string $expectedDigest): self
    {
        if (($manifest['format_version'] ?? null) !== 1 || !is_array($manifest['definitions'] ?? null)) {
            throw new RuntimeException('Formato de snapshot no soportado.');
        }
        $snapshot = new self((string)($manifest['application_id'] ?? ''), $manifest['definitions']);
        if (!hash_equals($expectedDigest, $snapshot->digest())) {
            throw new RuntimeException('El contenido del snapshot no coincide con su digest.');
        }
        return $snapshot;
    }

    public function digest(): string { return $this->digest; }
    public function manifest(): array { return $this->manifest; }

    public function list(?string $type = null): array
    {
        $items = array_filter($this->manifest['definitions'], static function (array $item) use ($type): bool {
            return $type === null || $item['type'] === strtoupper($type);
        });
        usort($items, static fn(array $a, array $b): int =>
            [$a['type'], $a['namespace'], $a['code']] <=> [$b['type'], $b['namespace'], $b['code']]);
        return array_map([self::class, 'decorate'], $items);
    }

    public function find(string $identifier, ?string $type = null): ?array
    {
        $matches = array_values(array_filter($this->list($type), static function (array $item) use ($identifier): bool {
            return $item['qualified_code'] === $identifier || $item['id'] === $identifier || $item['code'] === $identifier;
        }));
        if (count($matches) > 1) throw new RuntimeException("Referencia ambigua en snapshot: {$identifier}");
        return $matches[0] ?? null;
    }

    public function require(string $identifier, ?string $type = null): array
    {
        $definition = $this->find($identifier, $type);
        if (!$definition) throw new RuntimeException("Definición no encontrada en snapshot: {$identifier}");
        return $definition;
    }

    private static function decorate(array $item): array
    {
        $item['qualified_code'] = $item['namespace'].'.'.$item['code'];
        $item['domain_path'] = explode('.', $item['qualified_code']);
        $item['domain'] = $item['domain_path'][0];
        $item['domain_type'] = $item['domain_path'][1] ?? strtolower($item['type']);
        $item['domain_leaf'] = $item['domain_path'][count($item['domain_path']) - 1];
        return $item;
    }

    private static function encode(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES |
            JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    private static function jsonData($value)
    {
        if (is_array($value)) {
            // Preserve payload iteration order: legacy LOOP can iterate keyed maps.
            foreach ($value as &$child) $child = self::jsonData($child);
            unset($child);
        } elseif (!is_scalar($value) && $value !== null) {
            throw new RuntimeException('Un snapshot sólo admite datos JSON, sin objetos ejecutables.');
        }
        return $value;
    }
}
