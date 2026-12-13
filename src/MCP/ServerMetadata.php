<?php
declare(strict_types=1);
namespace RunDef\MCP;

final class ServerMetadata
{
    public static function validate(array $payload): void
    {
        if (array_diff(array_keys($payload),['endpoint_key','secret_ref','timeout_seconds','enabled'])) throw new \RuntimeException('MCP_SERVER admite referencias de configuración, no URLs, claves ni comandos.');
        if (!is_string($payload['endpoint_key']??null) || !preg_match('/^[a-zA-Z0-9_-]{1,100}$/',$payload['endpoint_key'])) throw new \RuntimeException('Falta endpoint_key MCP válido.');
        if (isset($payload['secret_ref']) && (!is_string($payload['secret_ref']) || !preg_match('/^secret:[a-zA-Z0-9_.-]{1,120}$/',$payload['secret_ref']))) throw new \RuntimeException('MCP requiere secret:codigo; la credencial se guarda en la bóveda.');
        if (isset($payload['enabled']) && !is_bool($payload['enabled'])) throw new \RuntimeException('enabled debe ser booleano.');
        if (!is_int($payload['timeout_seconds']??20) || ($payload['timeout_seconds']??20)<1 || ($payload['timeout_seconds']??20)>20) throw new \RuntimeException('Timeout MCP debe ser de 1 a 20 segundos.');
    }
    public static function json($value): string { return json_encode(self::ordered($value),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR); }
    public static function digest($value): string { return hash('sha256',self::json($value)); }
    private static function ordered($value)
    {
        if (is_object($value)) { $items=get_object_vars($value);ksort($items);return (object)array_map([self::class,'ordered'],$items); }
        if (is_array($value)) { if (!array_is_list($value)) ksort($value);return array_map([self::class,'ordered'],$value); }
        return $value;
    }
}
