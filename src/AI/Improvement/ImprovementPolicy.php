<?php
declare(strict_types=1);
namespace RunDef\AI\Improvement;

use RunDef\AI\Build\CandidateEvaluator;
use RunDef\Core\Database\Database;
use RuntimeException;

/** A published TEST remains the independent oracle; a builder cannot change it. */
final class ImprovementPolicy
{
    public static function validate(array $payload, Database $db): void
    {
        if (array_diff(array_keys($payload), ['suite','improvement'])) throw new RuntimeException('Propiedades de TEST de mejora no admitidas.');
        $policy=$payload['improvement']??null;
        if (!is_array($policy)||array_diff(array_keys($policy),['enabled','goal','model_profile','process','max_attempts'])||!is_bool($policy['enabled']??null)) throw new RuntimeException('Política de mejora inválida.');
        if (!is_string($policy['goal']??null)||trim($policy['goal'])===''||mb_strlen($policy['goal'])>10000) throw new RuntimeException('Objetivo de mejora inválido.');
        foreach (['model_profile','process'] as $field) {
            if (!is_string($policy[$field]??null)||strlen($policy[$field])>255||!preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/',$policy[$field])) throw new RuntimeException('Referencia de mejora inválida.');
        }
        if (!is_int($policy['max_attempts']??null)||$policy['max_attempts']<1||$policy['max_attempts']>3) throw new RuntimeException('Límite de mejora inválido.');
        if (!is_array($payload['suite']??null)) throw new RuntimeException('Falta suite independiente de mejora.');
        (new CandidateEvaluator($db))->suite($payload['suite']);
    }
}
