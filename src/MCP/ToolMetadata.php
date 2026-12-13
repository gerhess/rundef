<?php
declare(strict_types=1);
namespace RunDef\MCP;
final class ToolMetadata
{
    public static function validate(array $p):void
    {
        if(strlen(ServerMetadata::json($p))>65536)throw new \RuntimeException('MCP_TOOL excede 64 KiB.');
        if(array_diff(array_keys($p),['server','catalog_id','catalog_digest','tool_name','input_schema','output_schema','artifacts']))throw new \RuntimeException('Propiedad MCP_TOOL no admitida.');
        if(array_key_exists('artifacts',$p)){if(!is_array($p['artifacts']))throw new \RuntimeException('Política de artefactos inválida.');\RunDef\Runtime\Artifacts\ArtifactPolicy::check($p['artifacts']);}
        foreach(['server','catalog_id','catalog_digest','tool_name']as$key)if(!is_string($p[$key]??null)||$p[$key]==='')throw new \RuntimeException('Falta '.$key.' de MCP_TOOL.');
        if(!preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/D',$p['server']))throw new \RuntimeException('server debe ser una referencia MCP_SERVER completa.');
        if(!preg_match('/^[1-9][0-9]{0,19}$/D',$p['catalog_id'])||!preg_match('/^[0-9a-f]{64}$/D',$p['catalog_digest'])||!preg_match('/^[A-Za-z0-9_.-]{1,128}$/D',$p['tool_name']))throw new \RuntimeException('Referencia de catálogo/herramienta inválida.');
        $s=new \RunDef\AI\Runtime\JsonSchema();$s->check($p['input_schema']??[]);if(($p['input_schema']['type']??'')!=='object')throw new \RuntimeException('La entrada MCP_TOOL debe ser objeto.');
        if(isset($p['output_schema']))$s->check($p['output_schema']);
    }
}
