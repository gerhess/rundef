<?php
declare(strict_types=1);

namespace RunDef\Core\Security;

use RunDef\Core\Database\Database;

final class Auth
{
    private const ADMIN_ROLES = ['ADMIN','ADMINISTRATOR','SYSTEM_ADMIN'];
    private const DESIGNER_ROLES = ['DESIGNER','APP_DESIGNER'];
    private const DESIGNER_PERMISSIONS = ['definitions.read','definitions.write','definitions.validate','runtime.metadata.read','assistant.use','capabilities.request'];
    private const ALIASES = [
        'definitions.read'=>['definitions.write','definitions.validate','definitions.publish','rundef.manage_definitions','definitions.create'],
        'definitions.write'=>['rundef.manage_definitions','definitions.create'],
        'definitions.validate'=>['definitions.write','rundef.manage_definitions','definitions.create'],
        'integrations.read'=>['integrations.manage','integrations.operate'],
        'assistant.use'=>['assistant.manage'],
        'runtime.data.read'=>['business_data.read','assistant.read_business_data'],
        'runtime.data.create'=>['runtime.data.write'],
        'runtime.data.update'=>['runtime.data.write'],
        'runtime.data.delete'=>['runtime.data.write'],
    ];

    public function __construct(private Database $db) {}

    /** Resolve live account state and grants; never trust roles from session/input. */
    public function resolve(string $id): ?array
    {
        // A locking read observes current grants even after a REPEATABLE READ
        // snapshot was opened by another operation in this transaction.
        $lock = $this->db->pdo()->inTransaction() ? ' FOR SHARE' : '';
        $user = $this->db->fetchOne('SELECT id,username,display_name FROM users WHERE id=:id AND active=1'.$lock,['id'=>$id]);
        if (!$user) return null;
        $user['roles'] = array_column($this->db->fetchAll('SELECT r.code FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:id ORDER BY r.code'.$lock,['id'=>$id]),'code');
        $user['permissions'] = array_column($this->db->fetchAll('SELECT DISTINCT p.code FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=:id ORDER BY p.code'.$lock,['id'=>$id]),'code');
        return $user;
    }

    public function user(): ?array
    {
        $id = $_SESSION['rundef_user']['id'] ?? null;
        if (!is_string($id)) return null;
        $user = $this->resolve($id);
        if (!$user) unset($_SESSION['rundef_user']);
        return $user;
    }

    public function can(string $permission, ?array $user=null, ?string $resource=null, ?string $application=null): bool
    {
        $user = $user === null ? $this->user() : $this->resolve((string)($user['id'] ?? ''));
        if (!$user) return false;
        if ($application !== null && !(new TenantAccess($this->db))->canApplication($user,$application)) return false;
        $roles = array_map('strtoupper',$user['roles']);
        if ($user['username'] === 'admin' || array_intersect(self::ADMIN_ROLES,$roles)) return true;
        if (in_array($permission,self::DESIGNER_PERMISSIONS,true) && array_intersect(self::DESIGNER_ROLES,$roles)) return true;
        foreach (array_merge([$permission],self::ALIASES[$permission] ?? []) as $code) {
            $grants = [$code];
            if ($resource !== null) {
                $grants[] = $code.':'.$resource;
                if ($application !== null) $grants[] = $code.':'.$application.':'.$resource;
            }
            if (array_intersect($grants,$user['permissions'])) return true;
        }
        return false;
    }

    public function canAccessApplication(string $application,?array $actor=null): bool
    {
        $user=$actor===null?$this->user():$this->resolve((string)($actor['id']??''));
        return $user!==null&&(new TenantAccess($this->db))->canApplication($user,$application);
    }

    public function canManageAssistant(?array $user=null): bool { return $this->can('assistant.manage',$user); }
    public function canDesignWithAssistant(?array $user=null): bool { return $this->can('definitions.write',$user); }
    public function canManageReleases(?array $user=null): bool { return $this->can('applications.releases.manage',$user); }
    public function canQueryBusinessData(?array $user=null): bool { return $this->hasAnyResourceGrant('runtime.data.read',$user); }

    /** Discover availability, never authorize a particular resource with this method. */
    public function hasAnyResourceGrant(string $permission,?array $user=null): bool
    {
        if ($this->can($permission,$user)) return true;
        $user = $user === null ? $this->user() : $this->resolve((string)($user['id'] ?? ''));
        if (!$user) return false;
        foreach (array_merge([$permission],self::ALIASES[$permission] ?? []) as $code) {
            foreach ($user['permissions'] as $grant) if (strpos($grant,$code.':') === 0) return true;
        }
        return false;
    }

    public function capabilities(): array
    {
        $user = $this->user();
        $result = [];
        foreach (['applications.manage','definitions.read','definitions.write','definitions.validate','definitions.publish',
            'runtime.metadata.read','integrations.read','integrations.manage','integrations.operate',
            'applications.releases.manage','assistant.use','assistant.manage','runtime.runs.read','runtime.runs.signal','runtime.runs.cancel','runtime.runs.approve','runtime.runs.resolve','runtime.runs.operate','runtime.llm.invoke','runtime.agent.execute','runtime.build.execute','applications.builds.create','applications.builds.read','applications.builds.review','applications.builds.publish','mcp.servers.manage','mcp.catalog.read','mcp.catalog.discover','mcp.catalog.review','runtime.mcp.invoke','mcp.tools.approve','mcp.tools.reconcile','runtime.artifacts.read','applications.improvements.read','applications.improvements.observe','applications.improvements.propose','runtime.skill.use','runtime.experiment.execute','experiments.approve'] as $permission) {
            $result[$permission] = $user !== null && $this->can($permission,$user);
        }
        $result['runtime.process.execute']=$user!==null && $this->hasAnyResourceGrant('runtime.process.execute',$user);
        foreach (['mcp.servers.manage','mcp.catalog.read','mcp.catalog.discover','mcp.catalog.review','runtime.mcp.invoke','mcp.tools.approve','mcp.tools.reconcile','runtime.artifacts.read','applications.improvements.read','applications.improvements.observe','applications.improvements.propose','runtime.skill.use','runtime.experiment.execute','experiments.approve'] as $permission) $result[$permission]=$user!==null && $this->hasAnyResourceGrant($permission,$user);
        $result['tenants.manage']=$user!==null&&TenantAccess::platformAdmin($user);
        return $result;
    }

    public function attempt(string $username,string $password): bool
    {
        $row = $this->db->fetchOne('SELECT id,password_hash FROM users WHERE username=:username AND active=1',['username'=>$username]);
        if (!$row || !password_verify($password,$row['password_hash'])) return false;
        session_regenerate_id(true);
        $_SESSION['rundef_user'] = ['id'=>$row['id']];
        return true;
    }

    public function logout(): void { unset($_SESSION['rundef_user']); session_regenerate_id(true); }
}
