<?php
declare(strict_types=1);
namespace RunDef\Runtime\Artifacts;

final class ArtifactPolicy
{
    public const MIME=['image/png','image/jpeg','image/webp','audio/wav','audio/mpeg','application/pdf','application/json','text/plain','text/csv'];
    public static function check(array $p):void
    {
        if(array_diff(array_keys($p),['max_items','max_bytes','mime_types','allow_links']))throw new \RuntimeException('Propiedad de política de artefactos no admitida.');
        if(!is_int($p['max_items']??null)||$p['max_items']<1||$p['max_items']>4||!is_int($p['max_bytes']??null)||$p['max_bytes']<1||$p['max_bytes']>524288)throw new \RuntimeException('Artefactos requieren 1..4 elementos y hasta 512 KiB por resultado.');
        if(!is_array($p['mime_types']??null)||!array_is_list($p['mime_types'])||!$p['mime_types']||count($p['mime_types'])>count(self::MIME))throw new \RuntimeException('Lista MIME de artefactos inválida.');
        foreach($p['mime_types']as$mime)if(!is_string($mime)||!in_array($mime,self::MIME,true))throw new \RuntimeException('MIME de artefacto no permitido.');
        if(array_key_exists('allow_links',$p)&&!is_bool($p['allow_links']))throw new \RuntimeException('allow_links debe ser booleano.');
    }
}
