<?php
declare(strict_types=1);

namespace RunDef\Knowledge;

use RunDef\Core\Database\Database;
use RunDef\Core\Security\Auth;
use RunDef\Support\Uuid;
use RuntimeException;

/** Release management is intentionally not exposed to the agent API or MCP. */
final class ReleaseService
{
    public function __construct(private Database $db, private Auth $auth) {}

    public function available(): bool
    {
        return $this->db->fetchOne('SELECT migration FROM schema_migrations WHERE migration=:migration',
            ['migration'=>'006_application_releases.sql']) !== null;
    }

    public function binding(string $application, string $environment): array
    {
        if (!$this->available()) {
            $table = $this->db->fetchOne("SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='application_release_bindings'");
            if ($table && $this->db->fetchOne('SELECT release_id FROM application_release_bindings WHERE application_id=:app AND environment=:environment', ['app'=>$application,'environment'=>$environment])) {
                throw new RuntimeException('Hay un release activo pero falta el registro de su migración.');
            }
            return ['mode'=>'COMPATIBILITY', 'release_id'=>null, 'generation'=>0];
        }
        $row = $this->db->fetchOne('SELECT release_id,generation FROM application_release_bindings WHERE application_id=:app AND environment=:environment',
            ['app'=>$application, 'environment'=>$environment]);
        return $row ? ['mode'=>'RELEASE', 'release_id'=>$row['release_id'], 'generation'=>(int)$row['generation']]
            : ['mode'=>'COMPATIBILITY', 'release_id'=>null, 'generation'=>0];
    }

    /** Resolve a whole release, never fall back from a missing/damaged pinned release. */
    public function snapshot(string $application, string $environment, string $releaseId): DefinitionSnapshot
    {
        $row = $this->read($application, $environment, $releaseId);
        $snapshot = DefinitionSnapshot::restore(json_decode($row['snapshot_json'], true, 512, JSON_THROW_ON_ERROR), $row['digest']);
        if ($snapshot->manifest()['application_id'] !== $application) throw new RuntimeException('Aplicación de release inválida.');
        return $snapshot;
    }

    public function listing(string $application, string $environment, array $actor): array
    {
        $this->authorize($actor);
        if (!$this->available()) return [];
        return $this->db->fetchAll('SELECT id,label,digest,created_by,created_at FROM application_releases WHERE application_id=:app AND environment=:environment ORDER BY created_at DESC,id',
            ['app'=>$application, 'environment'=>$environment]);
    }

    public function detail(string $application, string $environment, string $releaseId, array $actor): array
    {
        $this->authorize($actor);
        $row = $this->read($application, $environment, $releaseId);
        $row['snapshot'] = $this->snapshot($application, $environment, $releaseId)->manifest();
        $row['validation'] = json_decode($row['validation_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($row['snapshot_json'], $row['validation_json']);
        return $row;
    }

    public function prepare(string $application, string $environment, string $label, array $actor): array
    {
        $this->authorize($actor);
        $this->requireMigration();
        $label = trim($label);
        if ($label === '' || mb_strlen($label) > 180) throw new RuntimeException('El release requiere un nombre de hasta 180 caracteres.');
        if ($environment === '' || strlen($environment) > 60) throw new RuntimeException('Ambiente inválido.');
        return $this->db->transaction(function () use ($application, $environment, $label, $actor): array {
            $this->lockApplication($application);
            $this->authorize($actor);
            $repo = new DefinitionRepository($this->db, $application);
            $definitions = $repo->list();
            if (!$definitions) throw new RuntimeException('La aplicación no tiene definiciones para publicar.');
            // A release is the explicit publication boundary, including current drafts.
            // Do not mutate the authoring records or claim individual version increments.
            foreach ($definitions as &$definition) $definition['status'] = 'PUBLISHED';
            unset($definition);
            $snapshot = new DefinitionSnapshot($application, $definitions);
            $validation = $this->validateSnapshot($snapshot);
            $id = Uuid::v4();
            $this->db->execute('INSERT INTO application_releases(id,application_id,environment,label,digest,snapshot_json,validation_json,created_by,created_at) VALUES(:id,:app,:environment,:label,:digest,:snapshot,:validation,:actor,NOW())',
                ['id'=>$id,'app'=>$application,'environment'=>$environment,'label'=>$label,'digest'=>$snapshot->digest(),
                 'snapshot'=>json_encode($snapshot->manifest(), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR),
                 'validation'=>json_encode($validation, JSON_THROW_ON_ERROR),'actor'=>$actor['id']]);
            return $this->detail($application, $environment, $id, $actor);
        });
    }

    /** Trusted review services may publish an exact tested snapshot, without recapturing mutable drafts. */
    public function prepareSnapshot(string $application,string $environment,string $label,DefinitionSnapshot $snapshot,array $actor):array
    {
        $this->authorize($actor);$this->requireMigration();
        if($snapshot->manifest()['application_id']!==$application||$label===''||mb_strlen($label)>180||$environment===''||strlen($environment)>60)throw new RuntimeException('Manifest o etiqueta de release inválidos.');
        return$this->db->transaction(function()use($application,$environment,$label,$snapshot,$actor):array{
            $this->lockApplication($application);$this->authorize($actor);$validation=$this->validateSnapshot($snapshot);$id=Uuid::v4();
            $this->db->execute('INSERT INTO application_releases(id,application_id,environment,label,digest,snapshot_json,validation_json,created_by,created_at) VALUES(:id,:app,:environment,:label,:digest,:snapshot,:validation,:actor,NOW())',[
                'id'=>$id,'app'=>$application,'environment'=>$environment,'label'=>$label,'digest'=>$snapshot->digest(),'snapshot'=>json_encode($snapshot->manifest(),JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR),'validation'=>json_encode($validation,JSON_THROW_ON_ERROR),'actor'=>$actor['id']]);
            return$this->detail($application,$environment,$id,$actor);
        });
    }
    private function validateSnapshot(DefinitionSnapshot $snapshot):array
    {
        $compiler = new Compiler($snapshot, $this->db);
        $engines = \RunDef\Runtime\RuntimeFactory::engines($this->db, $snapshot);
        $contracts = new DefinitionContractValidator($engines['processes']->catalog(), $engines['expressions']->catalog(), $snapshot);
        $validation = [];
        foreach ($snapshot->list() as $definition) {
            $contracts->validate($definition);
            $result = $compiler->validate($definition);
            foreach ($result['warnings'] as $warning) {
                if (strpos($warning, 'Referencia aún no resuelta:') === 0) $result['errors'][] = $warning;
            }
            // QUERY.source and EVENT.handlers are not covered by the legacy collector.
            if ($definition['type'] === 'QUERY') $snapshot->require((string)($definition['payload']['source'] ?? ''), 'ENTITY');
            if ($definition['type'] === 'EVENT') {
                foreach ($definition['payload']['handlers'] ?? [] as $handler) $snapshot->require((string)$handler, 'PROCESS');
            }
            if (!$result['valid'] || $result['errors']) {
                throw new RuntimeException($definition['qualified_code'].': '.implode(' ', $result['errors']));
            }
            $validation[$definition['qualified_code']] = $result;
        }
        return $validation;
    }

    /** Activation is explicit human approval of this digest and pointer generation. */
    public function activate(string $application, string $environment, string $releaseId, string $digest, int $expectedGeneration, array $actor): array
    {
        $this->authorize($actor);
        $this->requireMigration();
        return $this->db->transaction(function () use ($application, $environment, $releaseId, $digest, $expectedGeneration, $actor): array {
            $this->lockApplication($application);
            $this->authorize($actor);
            $current = $this->binding($application, $environment);
            if ($expectedGeneration !== $current['generation']) throw new RuntimeException('La versión activa cambió; actualizá la revisión antes de activar.');
            $snapshot = $this->snapshot($application, $environment, $releaseId);
            if (!hash_equals($snapshot->digest(), $digest)) throw new RuntimeException('El digest no coincide con el release revisado.');
            $generation = $current['generation'] + 1;
            $this->db->execute('INSERT INTO application_release_bindings(application_id,environment,release_id,generation,activated_by,activated_at) VALUES(:app,:environment,:release,:generation,:actor,NOW()) ON DUPLICATE KEY UPDATE release_id=VALUES(release_id),generation=VALUES(generation),activated_by=VALUES(activated_by),activated_at=NOW()',
                ['app'=>$application,'environment'=>$environment,'release'=>$releaseId,'generation'=>$generation,'actor'=>$actor['id']]);
            $this->db->execute('INSERT INTO application_release_events(id,application_id,environment,release_id,previous_release_id,generation,actor_id,created_at) VALUES(:id,:app,:environment,:release,:previous,:generation,:actor,NOW())',
                ['id'=>Uuid::v4(),'app'=>$application,'environment'=>$environment,'release'=>$releaseId,
                 'previous'=>$current['release_id'],'generation'=>$generation,'actor'=>$actor['id']]);
            return $this->binding($application, $environment);
        });
    }

    private function read(string $application, string $environment, string $id): array
    {
        $this->requireMigration();
        $row = $this->db->fetchOne('SELECT * FROM application_releases WHERE application_id=:app AND environment=:environment AND id=:id',
            ['app'=>$application,'environment'=>$environment,'id'=>$id]);
        if (!$row) throw new RuntimeException('Release inexistente en esta aplicación y ambiente.');
        return $row;
    }

    private function authorize(array $actor): void
    {
        if (empty($actor['id']) || !$this->auth->canManageReleases($actor)) throw new \RunDef\Core\Security\AuthorizationException('No tenés permiso para administrar releases.');
    }

    private function lockApplication(string $application): void
    {
        if (!$this->db->fetchOne('SELECT id FROM applications WHERE id=:id FOR UPDATE', ['id'=>$application])) {
            throw new RuntimeException('Aplicación inexistente.');
        }
    }

    private function requireMigration(): void
    {
        if (!$this->available()) throw new RuntimeException('Se requiere la migración 006_application_releases.sql.');
    }
}
