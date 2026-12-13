<?php
declare(strict_types=1);

namespace RunDef\Core\Security;

use RunDef\Core\Http\Request;

/** Administrative entry points; runtime effects are checked inside their engines. */
final class RequestAuthorization
{
    public function __construct(private Auth $auth,private ?string $application=null) {}

    public function check(Request $request): void
    {
        if ($this->application !== null && $this->auth->user() && !str_starts_with($request->path(),'/api/auth/') && !str_starts_with($request->path(),'/api/applications') && !str_starts_with($request->path(),'/api/tenants') && !$this->auth->canAccessApplication($this->application)) throw new AuthorizationException('Aplicación fuera del cliente autorizado.');
        $permission = $this->permission($request->method(),$request->path());
        if ($permission !== null && $this->auth->user() && !$this->auth->can($permission)) {
            throw new AuthorizationException('La operación requiere el permiso '.$permission.'.');
        }
    }

    public function permission(string $method,string $path): ?string
    {
        if ($path === '/api/applications' && $method !== 'GET') return 'applications.manage';
        if (preg_match('#^/api/applications/[^/]+$#',$path) && $path !== '/api/applications/active') return 'applications.manage';
        if (strpos($path,'/api/releases') === 0) return 'applications.releases.manage';
        if (strpos($path,'/api/designer/publish/') === 0) return 'definitions.publish';
        if (strpos($path,'/api/designer/validate/') === 0) return 'definitions.validate';
        if (strpos($path,'/api/designer/') === 0) return $method === 'GET' ? 'definitions.read' : 'definitions.write';
        if (preg_match('#^/api/runtime/(dependencies|versions)/#',$path)) return 'definitions.read';
        if (strpos($path,'/api/runtime/traces/') === 0) return 'audit.read';
        if (preg_match('#^/api/runtime/(catalog$|definition/|view/)#',$path)) return 'runtime.metadata.read';
        if (strpos($path,'/api/integrations/secrets') === 0 || strpos($path,'/api/integrations/identities') === 0) return 'integrations.manage';
        if (strpos($path,'/api/integrations/worker') === 0 || preg_match('#^/api/integrations/messages/[^/]+/requeue$#',$path)) return 'integrations.operate';
        if (strpos($path,'/api/integrations/') === 0) return $method==='GET'?'integrations.read':'integrations.manage';
        if (strpos($path,'/api/agent/v1/review/') === 0) return 'agent.proposals.review';
        if (strpos($path,'/api/assistant/capability-requests') === 0) {
            return $method === 'POST' && $path === '/api/assistant/capability-requests' ? 'capabilities.request' : 'capabilities.review';
        }
        if ($path === '/api/assistant/draft') return 'definitions.write';
        if ($path === '/api/assistant/config' || $path === '/api/assistant/provider') return 'assistant.manage';
        if (in_array($path,['/api/assistant/status','/api/assistant/chat','/api/assistant/speech'],true)) return 'assistant.use';
        if ($path === '/api/assistant/apply-record-plan') return null;
        if (strpos($path,'/api/assistant/') === 0) return $method==='GET'?'assistant.use':'assistant.manage';
        return null;
    }
}
