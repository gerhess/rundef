<?php
declare(strict_types=1);
namespace RunDef\Core\Security;
use RunDef\Core\Database\Database;
use RunDef\Support\Uuid;
use RuntimeException;

/** Membership is an additional boundary, never a substitute for resource grants. */
final class TenantAccess
{
    public function __construct(private Database $db) {}
    public function available(): bool
    {
        return $this->db->fetchOne("SELECT migration FROM schema_migrations WHERE migration='014_tenant_isolation.sql'")!==null;
    }
    public static function platformAdmin(array $user): bool
    {
        return ($user['username']??'')==='admin'||(bool)array_intersect(array_map('strtoupper',$user['roles']??[]),['ADMIN','ADMINISTRATOR','SYSTEM_ADMIN']);
    }
    public function canApplication(array $user,string $application): bool
    {
        if(!$this->available())return true;
        if(self::platformAdmin($user))return true;
        $lock=$this->db->pdo()->inTransaction()?' FOR SHARE':'';
        $row=$this->db->fetchOne('SELECT t.id,t.active,t.isolation_enabled FROM applications a JOIN tenants t ON t.id=a.tenant_id WHERE a.id=:id'.$lock,['id'=>$application]);
        if(!$row||!(bool)$row['active'])return false;
        $identity=['tenant'=>$row['id'],'user'=>$user['id']??''];
        $membership=$this->db->fetchOne('SELECT active FROM tenant_memberships WHERE tenant_id=:tenant AND user_id=:user'.$lock,$identity);
        if($membership!==null)return (bool)$membership['active'];
        if((bool)$row['isolation_enabled'])return false;
        // Compatibility preserves historical accounts, never every future customer.
        if(!$this->db->fetchOne("SELECT migration FROM schema_migrations WHERE migration='015_legacy_access_snapshot.sql'"))return true;
        return $this->db->fetchOne('SELECT user_id FROM tenant_legacy_access WHERE tenant_id=:tenant AND user_id=:user'.$lock,$identity)!==null;
    }
    public function assertActive(string $application): void
    {
        if(!$this->available())return;
        $row=$this->db->fetchOne('SELECT t.active FROM applications a JOIN tenants t ON t.id=a.tenant_id WHERE a.id=:id'.($this->db->pdo()->inTransaction()?' FOR SHARE':''),['id'=>$application]);
        if(!$row||!(bool)$row['active'])throw new AuthorizationException('Cliente no disponible.');
    }
    public function listing(array $user): array
    {
        $rows=$this->db->fetchAll('SELECT id,code,name,tenant_id,created_at FROM applications ORDER BY name,code');
        return array_values(array_filter($rows,fn($row)=>$this->canApplication($user,$row['id'])));
    }
    private function admin(array $actor): array
    {
        $user=(new Auth($this->db))->resolve((string)($actor['id']??''));
        if(!$user||!self::platformAdmin($user))throw new AuthorizationException('Sólo un administrador de plataforma puede administrar clientes y membresías.');
        if(!$this->available())throw new RuntimeException('Falta migración de clientes.');
        return $user;
    }
    public function tenants(array $actor): array
    {
        $this->admin($actor);return $this->db->fetchAll('SELECT id,name,isolation_enabled,active,created_at FROM tenants ORDER BY name,id');
    }
    public function create(string $id,string $name,array $actor): array
    {
        $user=$this->admin($actor);
        if(!preg_match('/^[a-z][a-z0-9_-]{0,99}$/',$id)||trim($name)===''||mb_strlen($name)>180)throw new RuntimeException('Cliente inválido.');
        return $this->db->transaction(function()use($id,$name,$user):array{
            $this->db->execute('INSERT INTO tenants(id,name,isolation_enabled,active,created_at) VALUES(:id,:name,1,1,NOW())',['id'=>$id,'name'=>$name]);$this->audit($id,$user['id'],null,'CREATE');return ['id'=>$id,'name'=>$name,'isolation_enabled'=>true,'active'=>true];
        });
    }
    public function membership(string $tenant,string $username,bool $active,array $actor): array
    {
        $user=$this->admin($actor);
        return $this->db->transaction(function()use($tenant,$username,$active,$user):array{
            if(!$this->db->fetchOne('SELECT id FROM tenants WHERE id=:id FOR UPDATE',['id'=>$tenant]))throw new RuntimeException('Cliente inexistente.');
            $subject=$this->db->fetchOne('SELECT id FROM users WHERE username=:name AND active=1',['name'=>$username]);if(!$subject)throw new RuntimeException('Usuario inexistente o inactivo.');
            $this->db->execute('INSERT INTO tenant_memberships(tenant_id,user_id,active,updated_by,updated_at) VALUES(:tenant,:subject,:active,:actor,NOW()) ON DUPLICATE KEY UPDATE active=VALUES(active),updated_by=VALUES(updated_by),updated_at=NOW()',['tenant'=>$tenant,'subject'=>$subject['id'],'active'=>(int)$active,'actor'=>$user['id']]);
            $this->audit($tenant,$user['id'],$subject['id'],$active?'GRANT_MEMBERSHIP':'REVOKE_MEMBERSHIP');
            return ['tenant_id'=>$tenant,'user_id'=>$subject['id'],'active'=>$active];
        });
    }
    public function configure(string $tenant,bool $active,bool $isolation,array $actor): array
    {
        $user=$this->admin($actor);
        return $this->db->transaction(function()use($tenant,$active,$isolation,$user):array{
            $row=$this->db->fetchOne('SELECT isolation_enabled FROM tenants WHERE id=:id FOR UPDATE',['id'=>$tenant]);if(!$row)throw new RuntimeException('Cliente inexistente.');
            if((bool)$row['isolation_enabled']&&!$isolation)throw new RuntimeException('No se puede desactivar el aislamiento de un cliente.');
            $this->db->execute('UPDATE tenants SET active=:active,isolation_enabled=:isolation WHERE id=:id',['id'=>$tenant,'active'=>(int)$active,'isolation'=>(int)$isolation]);$this->audit($tenant,$user['id'],null,$active?'CONFIGURE':'SUSPEND');
            return ['id'=>$tenant,'active'=>$active,'isolation_enabled'=>$isolation];
        });
    }
    private function audit(string $tenant,string $actor,?string $subject,string $action): void
    {
        $this->db->execute('INSERT INTO tenant_access_audit(id,tenant_id,actor_id,subject_id,action,created_at) VALUES(:id,:tenant,:actor,:subject,:action,NOW())',['id'=>Uuid::v4(),'tenant'=>$tenant,'actor'=>$actor,'subject'=>$subject,'action'=>$action]);
    }
}
