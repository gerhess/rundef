<?php
declare(strict_types=1);
namespace RunDef\AI\Runtime;
final class InferenceException extends \RuntimeException
{
    public function __construct(public readonly string $reason,string $message,public readonly bool $knownOutcome=true,public readonly bool $retryable=false){parent::__construct($message);}
}
