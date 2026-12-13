<?php
declare(strict_types=1);

namespace RunDef\Runtime;

trait AuthorizesRuntime
{
    private ?RuntimeAuthorization $authorization = null;

    public function setAuthorization(RuntimeAuthorization $authorization): void
    {
        $this->authorization = $authorization;
    }

    private function checkPermission(string $permission, ExecutionContext $context, string $resource): void
    {
        $this->authorization?->assert($permission,$context,$resource);
    }

    private function restoreQueuedContext(array $stored): ExecutionContext
    {
        return $this->authorization ? $this->authorization->restoreQueue($stored) : ExecutionContext::fromTrustedQueue($stored);
    }
}
