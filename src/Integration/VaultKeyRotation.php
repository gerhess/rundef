<?php
declare(strict_types=1);

namespace RunDef\Integration;

use RunDef\Core\Database\Database;
use RuntimeException;

/** Host-only maintenance operation. All writers must be stopped by the operator. */
final class VaultKeyRotation
{
    public function __construct(private Database $db) {}

    public function run(string $oldKey, string $newKey, bool $apply = false): array
    {
        if ($oldKey === '' || strlen($newKey) < 32 || $newKey === 'rundef-local-development-key') {
            throw new RuntimeException('Claves de rotación inválidas.');
        }
        $old = new SecretVault($this->db, '', '', $oldKey);
        $new = new SecretVault($this->db, '', '', $newKey);
        // Compare effective keys, including equivalent base64 and literal forms.
        try { $same = $new->unseal($old->seal('rotation-probe')) === 'rotation-probe'; }
        catch (RuntimeException $ignored) { $same = false; }
        if ($same) throw new RuntimeException('La nueva clave debe ser diferente.');
        if ($this->db->pdo()->inTransaction()) throw new RuntimeException('Se requiere una transacción independiente.');
        $database = $this->db->fetchOne('SELECT DATABASE() AS name')['name'];
        $lock = 'rundef:key-rotation:'.substr(hash('sha256', $database), 0, 40);
        if ((int)$this->db->fetchOne('SELECT GET_LOCK(:name,0) AS ok', ['name'=>$lock])['ok'] !== 1) {
            throw new RuntimeException('Otra rotación está en curso.');
        }
        try {
            $this->db->pdo()->beginTransaction();
            $counts = [];
            $tables=['integration_secrets','execution_artifacts','oauth_token_cache'];
            if((new \RunDef\Core\Security\TenantAccess($this->db))->available())$tables[]='oauth_token_cache_scoped';
            foreach ($tables as $table) {
                $counts[$table] = 0;
                $oauth = str_starts_with($table,'oauth_token_cache');
                $scoped = $table === 'oauth_token_cache_scoped';
                $identityColumns = $oauth ? ($scoped?'application_id,':'').'profile_code,environment' : 'id';
                $cipherColumn = $oauth ? 'token_ciphertext' : 'ciphertext';
                // Whole-table range locks also protect empty ranges in InnoDB's
                // default REPEATABLE READ. Operational quiescence is still required.
                $rows = $this->db->fetchAll('SELECT '.$identityColumns.' FROM '.$table.' ORDER BY '.$identityColumns.' FOR UPDATE');
                foreach ($rows as $identity) {
                    // Keep only one encrypted payload in memory at a time.
                    $columns = $table === 'execution_artifacts' ? 'ciphertext,byte_size,sha256' : $cipherColumn;
                    $where = $oauth ? ($scoped?'application_id=:application_id AND ':'').'profile_code=:profile_code AND environment=:environment' : 'id=:id';
                    $row = $this->db->fetchOne('SELECT '.$columns.' FROM '.$table.' WHERE '.$where.' FOR UPDATE', $identity);
                    $plain = $old->unseal($row[$cipherColumn]);
                    if ($table === 'execution_artifacts' &&
                        ((int)$row['byte_size'] !== strlen($plain) || !hash_equals($row['sha256'], hash('sha256', $plain)))) {
                        throw new RuntimeException('Integridad de artefacto inválida.');
                    }
                    $cipher = $new->seal($plain);
                    if (!hash_equals($plain, $new->unseal($cipher))) throw new RuntimeException('Falló la verificación de recifrado.');
                    if ($apply) $this->db->execute('UPDATE '.$table.' SET '.$cipherColumn.'=:cipher WHERE '.$where, ['cipher'=>$cipher]+$identity);
                    $counts[$table]++;
                }
            }
            if ($apply) $this->db->pdo()->commit();
            else $this->db->pdo()->rollBack();
            return ['applied'=>$apply, 'verified'=>$counts];
        } catch (\Throwable $error) {
            if ($this->db->pdo()->inTransaction()) $this->db->pdo()->rollBack();
            // Never expose row contents or driver exceptions in maintenance output.
            throw new RuntimeException('Rotación abortada; los cambios de esta operación fueron revertidos.');
        } finally {
            $this->db->fetchOne('SELECT RELEASE_LOCK(:name)', ['name'=>$lock]);
        }
    }
}
