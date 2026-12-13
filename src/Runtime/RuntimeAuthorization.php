<?php
declare(strict_types=1);

namespace RunDef\Runtime;

use RunDef\Core\Security\Auth;
use RunDef\Core\Security\AuthorizationException;
use RunDef\Integration\IntegrationRepository;

/** Applied at execution boundaries, including nested calls and queued effects. */
final class RuntimeAuthorization
{
    public function __construct(private Auth $auth, private string $applicationId, private string $environment, private IntegrationRepository $identities, private string $tenant='default',private ?\RunDef\Core\Security\TenantAccess $clients=null) {}

    public function assert(string $permission, ExecutionContext $context, string $resource): void
    {
        $this->clients?->assertActive($this->applicationId);
        if ($context->isSystem()) return;
        if ($context->get('application_id') !== $this->applicationId || $context->get('environment') !== $this->environment || $context->get('tenant') !== $this->tenant) {
            throw new AuthorizationException('El contexto de ejecución no corresponde a esta aplicación y ambiente.');
        }
        // Published endpoints delegate their configured business workflow, never
        // authoring, permission administration, secret administration or releases.
        if ($context->isEndpoint()) {
            if (strpos($permission,'runtime.runs.') === 0) throw new AuthorizationException('Un endpoint no puede administrar ejecuciones ni aprobar efectos.');
            if (strpos($permission,'runtime.') !== 0) throw new AuthorizationException('Un endpoint no puede administrar la plataforma.');
            $principal = $context->get('integration',[])['principal'] ?? [];
            $scopes = $this->integrationScopes($principal);
            $requiredScopes = $context->get('integration',[])['required_scopes'] ?? [];
            if (!is_array($requiredScopes) || !array_is_list($requiredScopes)) throw new AuthorizationException('La lista de scopes del endpoint es inválida.');
            foreach ($requiredScopes as $required) {
                if (!is_string($required) || trim($required) === '') throw new AuthorizationException('El scope requerido es inválido.');
                if (!in_array($required,$scopes,true)) throw new AuthorizationException('La identidad no tiene el scope requerido por el endpoint.');
            }
            return;
        }
        $user = $context->get('user');
        if (!is_array($user) || !$this->auth->can($permission,$user,$resource,$this->applicationId)) {
            throw new AuthorizationException('La operación requiere el permiso '.$permission.' para '.$resource.'.');
        }
    }

    public function restoreQueue(array $stored): ExecutionContext
    {
        $defaults = ['application_id'=>$this->applicationId,'environment'=>$this->environment,'tenant'=>$this->tenant];
        if (isset($stored['context_version'])) $stored['values'] = array_merge($defaults,$stored['values'] ?? []);
        else $stored = array_merge($defaults,$stored);
        return ExecutionContext::fromTrustedQueue($stored);
    }

    private function integrationScopes(array $principal): array
    {
        if (($principal['auth_type'] ?? '') === 'COMPOSITE') {
            $scopes = [];
            foreach ($principal['identities'] ?? [] as $identity) $scopes = array_merge($scopes,$this->integrationScopes($identity));
            return array_values(array_unique($scopes));
        }
        if (($principal['auth_type'] ?? '') === 'NONE' && ($principal['code'] ?? '') === 'anonymous') return [];
        try { $identity = $this->identities->identity((string)($principal['code'] ?? '')); }
        catch (\RuntimeException $error) { throw new AuthorizationException('Identidad de integración no disponible.'); }
        if (!(bool)$identity['active'] || ($identity['expires_at'] && strtotime($identity['expires_at']) <= time())) {
            throw new AuthorizationException('Identidad de integración inactiva o vencida.');
        }
        return $identity['scopes'];
    }
}
