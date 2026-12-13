<?php
declare(strict_types=1);
namespace RunDef\Runtime\Experiments;
use RunDef\AI\Runtime\JsonSchema;
use RuntimeException;
final class ExperimentMetadata
{
    public static function validate(array $payload): void
    {
        if(array_diff(array_keys($payload),['language','input_schema','output_schema','limits'])||($payload['language']??'')!=='python3')throw new RuntimeException('Experimento admite sólo python3 y contratos declarados.');
        $schema=new JsonSchema();$schema->check($payload['input_schema']??[]);$schema->check($payload['output_schema']??[]);
        if(($payload['input_schema']['type']??null)!=='object'||($payload['output_schema']['type']??null)!=='object')throw new RuntimeException('Experimento requiere objetos JSON de entrada y salida.');
        $limits=$payload['limits']??null;
        if(!is_array($limits)||array_diff(array_keys($limits),['cpu_seconds','wall_seconds','memory_mb','output_bytes','max_executions']))throw new RuntimeException('Límites de experimento inválidos.');
        foreach(['cpu_seconds'=>[1,2],'wall_seconds'=>[2,5],'memory_mb'=>[64,256],'output_bytes'=>[256,16384],'max_executions'=>[1,4]]as$key=>[$min,$max])if(!is_int($limits[$key]??null)||$limits[$key]<$min||$limits[$key]>$max)throw new RuntimeException('Límite no admitido: '.$key);
        if($limits['wall_seconds']<=$limits['cpu_seconds'])throw new RuntimeException('El plazo debe superar el límite de CPU.');
    }
}
