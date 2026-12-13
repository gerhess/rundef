<?php
declare(strict_types=1);

namespace RunDef\AI;

use RuntimeException;

final class AgentApiException extends RuntimeException
{
    private $httpStatus;
    public function __construct(string $message,int $httpStatus=401){parent::__construct($message);$this->httpStatus=$httpStatus;}
    public function httpStatus():int{return $this->httpStatus;}
}
