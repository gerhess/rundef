<?php
declare(strict_types=1);
/** Explicit test provisioning; no production/test bypass is added to Auth. */
function grantTestTenantMembership(\RunDef\Core\Database\Database $db,string $user,string $tenant): void
{
    $db->execute('INSERT INTO tenant_memberships(tenant_id,user_id,active,updated_at) VALUES(:tenant,:user,1,NOW()) ON DUPLICATE KEY UPDATE active=1,updated_at=NOW()',['tenant'=>$tenant,'user'=>$user]);
}
