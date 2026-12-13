<?php
declare(strict_types=1);
namespace RunDef\AI\Skills;
use RuntimeException;

/** Text-only subset of Agent Skills. No archives, YAML tags, scripts or file resolution. */
final class SkillMarkdown
{
    public static function parse(string $markdown): array
    {
        if(strlen($markdown)>32768||!mb_check_encoding($markdown,'UTF-8')||str_contains($markdown,"\0"))throw new RuntimeException('SKILL.md inválido o demasiado grande.');
        $markdown=str_replace("\r\n","\n",$markdown);
        if(!preg_match('/\A---\n(.*?)\n---\n(.*)\z/s',$markdown,$match))throw new RuntimeException('Falta frontmatter de SKILL.md.');
        $fields=[];
        foreach(explode("\n",$match[1])as$line){
            if(trim($line)==='')continue;
            if(!preg_match('/^([a-z][a-z-]*):[ ]*(.+)$/',$line,$pair)||isset($fields[$pair[1]])||!in_array($pair[1],['name','description','license','compatibility','metadata'],true))throw new RuntimeException('Frontmatter no soportado; usar campos escalares o metadata JSON inline.');
            $raw=trim($pair[2]);
            if($pair[1]==='metadata'){$value=json_decode($raw,true,16,JSON_THROW_ON_ERROR);if(!str_starts_with($raw,'{')||!is_array($value))throw new RuntimeException('Metadata inválida.');}
            elseif(str_starts_with($raw,'"')){$value=json_decode($raw,true,8,JSON_THROW_ON_ERROR);if(!is_string($value))throw new RuntimeException('Escalar inválido.');}
            elseif(preg_match('/^[a-zA-Z0-9][a-zA-Z0-9 .,_()\/\-]*$/D',$raw))$value=$raw;
            else throw new RuntimeException('Escalar YAML no soportado; utilizar texto JSON entre comillas dobles.');
            $fields[$pair[1]]=$value;
        }
        $payload=$fields+['instructions'=>trim($match[2])];
        if(isset($payload['metadata']['rundef-required-tools'])){
            $payload['required_tools']=json_decode($payload['metadata']['rundef-required-tools'],true,32,JSON_THROW_ON_ERROR);unset($payload['metadata']['rundef-required-tools']);
        }
        SkillDefinition::validate($payload);return $payload;
    }
    public static function export(array $payload): string
    {
        SkillDefinition::validate($payload);$fields=array_intersect_key($payload,array_flip(['name','description','license','compatibility','metadata']));
        if(!empty($payload['required_tools']))$fields['metadata']['rundef-required-tools']=json_encode($payload['required_tools'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if(empty($fields['metadata']))unset($fields['metadata']);
        $lines=[];foreach($fields as$key=>$value)$lines[]=$key.': '.json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $markdown="---\n".implode("\n",$lines)."\n---\n".$payload['instructions']."\n";
        if(strlen($markdown)>32768)throw new RuntimeException('La exportación supera el límite portable de 32 KiB.');
        return $markdown;
    }
}
