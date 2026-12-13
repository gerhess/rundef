<?php
declare(strict_types=1);
namespace RunDef\Runtime\Experiments;
final class ExperimentFailure extends \RuntimeException
{
    public function __construct(public readonly string $reason){parent::__construct('Experimento detenido: '.$reason.'.');}
}
