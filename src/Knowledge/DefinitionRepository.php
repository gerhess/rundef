<?php
declare(strict_types=1);

namespace RunDef\Knowledge;

use RunDef\Core\Database\Database;
use RunDef\Support\Uuid;
use RuntimeException;

final class DefinitionRepository implements DefinitionReader
{
    private $db;
    private $applicationId;

    public function __construct(Database $db, string $applicationId) { $this->db = $db; $this->applicationId = $applicationId; }

    public function list(?string $type = null): array
    {
        $sql = 'SELECT id,namespace,code,type,name,description,current_version,status,payload_json,updated_at FROM definitions WHERE application_id=:app';
        $params = ['app' => $this->applicationId];
        if ($type) { $sql .= ' AND type=:type'; $params['type'] = strtoupper($type); }
        $sql .= ' ORDER BY type,namespace,code';
        return array_map([$this, 'decode'], $this->db->fetchAll($sql, $params));
    }

    public function find(string $identifier, ?string $type = null): ?array
    {
        $qualified = strpos($identifier, '.') !== false;
        $where = $qualified ? "CONCAT(namespace,'.',code)=:identifier" : '(id=:identifier_id OR code=:identifier_code)';
        $sql = "SELECT * FROM definitions WHERE application_id=:app AND {$where}";
        $params = $qualified
            ? ['app' => $this->applicationId, 'identifier' => $identifier]
            : ['app' => $this->applicationId, 'identifier_id' => $identifier, 'identifier_code' => $identifier];
        if ($type) { $sql .= ' AND type=:type'; $params['type'] = strtoupper($type); }
        $sql .= ' LIMIT 1';
        $row = $this->db->fetchOne($sql, $params);
        return $row ? $this->decode($row) : null;
    }

    public function require(string $identifier, ?string $type = null): array
    {
        $definition = $this->find($identifier, $type);
        if (!$definition) throw new RuntimeException("Definición no encontrada: {$identifier}");
        return $definition;
    }

    public function save(array $definition): array
    {
        return $this->db->transaction(function () use ($definition): array {
        // Release capture takes the exclusive parent lock; authoring shares it.
        $this->db->fetchOne('SELECT id FROM applications WHERE id=:id FOR SHARE', ['id'=>$this->applicationId]);
        foreach (['namespace','code','type','name','payload'] as $required) if (!array_key_exists($required, $definition)) throw new RuntimeException("Falta {$required} en la definición.");
        $this->validatePath((string)$definition['namespace'], 'namespace');
        $this->validatePath((string)$definition['code'], 'code');
        $existing = $this->find($definition['namespace'] . '.' . $definition['code']);
        $id = $existing['id'] ?? ($definition['id'] ?? Uuid::v4());
        $now = date('Y-m-d H:i:s');
        $payload = json_encode($definition['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($existing) {
            $this->db->execute('UPDATE definitions SET type=:type,name=:name,description=:description,status=:status,payload_json=:payload,updated_at=:now WHERE id=:id', [
                'type'=>strtoupper($definition['type']),'name'=>$definition['name'],'description'=>$definition['description'] ?? null,
                'status'=>$definition['status'] ?? 'DRAFT','payload'=>$payload,'now'=>$now,'id'=>$id,
            ]);
        } else {
            $this->db->execute('INSERT INTO definitions(id,application_id,namespace,code,type,name,description,current_version,status,payload_json,created_at,updated_at) VALUES(:id,:app,:namespace,:code,:type,:name,:description,1,:status,:payload,:created_at,:updated_at)', [
                'id'=>$id,'app'=>$this->applicationId,'namespace'=>$definition['namespace'],'code'=>$definition['code'],
                'type'=>strtoupper($definition['type']),'name'=>$definition['name'],'description'=>$definition['description'] ?? null,
                'status'=>$definition['status'] ?? 'DRAFT','payload'=>$payload,'created_at'=>$now,'updated_at'=>$now,
            ]);
        }
        return $this->require($id);
        });
    }

    public function dependencies(string $id): array
    {
        $target = $this->require($id);
        $qualified = $target['namespace'].'.'.$target['code'];
        $rows = [];
        foreach ($this->list() as $definition) {
            $references = [];
            $this->collectReferences($definition['payload'] ?? [], $references);
            foreach (array_unique($references) as $reference) {
                $referenced = $this->find($reference);
                if (!$referenced) continue;
                if ($definition['id'] === $id) {
                    $rows[$referenced['id'].'|REFERENCE'] = [
                        'id'=>$referenced['id'],'namespace'=>$referenced['namespace'],'code'=>$referenced['code'],
                        'type'=>$referenced['type'],'name'=>$referenced['name'],'dependency_type'=>'REFERENCE',
                    ];
                }
                if ($reference === $qualified) {
                    $rows[$definition['id'].'|USED_BY'] = [
                        'id'=>$definition['id'],'namespace'=>$definition['namespace'],'code'=>$definition['code'],
                        'type'=>$definition['type'],'name'=>$definition['name'],'dependency_type'=>'USED_BY:REFERENCE',
                    ];
                }
            }
        }
        return array_values($rows);
    }

    public function versions(string $id): array
    {
        $rows = $this->db->fetchAll('SELECT id,version,status,validation_json,created_at FROM definition_versions WHERE definition_id=:id ORDER BY version DESC', ['id'=>$id]);
        foreach ($rows as &$row) {
            $row['version'] = (int)$row['version'];
            $row['validation'] = json_decode($row['validation_json'] ?? '{}', true) ?: [];
            unset($row['validation_json']);
        }
        return $rows;
    }

    public function traces(string $id): array
    {
        $rows = $this->db->fetchAll('SELECT id,execution_type,status,duration_ms,started_at,finished_at,error_json FROM execution_traces WHERE definition_id=:id ORDER BY started_at DESC LIMIT 50', ['id'=>$id]);
        foreach ($rows as &$row) {
            $row['duration_ms'] = (int)$row['duration_ms'];
            $row['error'] = json_decode($row['error_json'] ?? 'null', true);
            unset($row['error_json']);
        }
        return $rows;
    }

    private function validatePath(string $value, string $label): void
    {
        if (!preg_match("/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)*$/", $value)) {
            throw new RuntimeException("El {$label} debe ser una ruta jerárquica válida (ejemplo: app.view.listado).");
        }
    }



    private function collectReferences($node, array &$references): void
    {
        if (!is_array($node)) return;
        foreach ($node as $key => $value) {
            if (in_array($key, ['entity','target','function','rule','query','process','event','metric','view','component','fragment','dialog','reference','connector','authentication','request_contract','response_contract','input_transformation','output_transformation','visualization','visible_when','enabled_when','required_when','action','row_click','double_click','on_load','on_change','eligibility_rule','submit_rule','work_item_query','row_process'], true)
                && is_string($value) && strpos($value, '.') !== false) {
                $references[] = $value;
            }
            $this->collectReferences($value, $references);
        }
    }

    private function decode(array $row): array
    {
        $row['payload'] = json_decode($row['payload_json'] ?? '{}', true) ?: [];
        unset($row['payload_json']);
        $qualified = $row['namespace'].'.'.$row['code'];
        $segments = array_values(array_filter(explode('.', $qualified), 'strlen'));
        $row['qualified_code'] = $qualified;
        $row['domain_path'] = $segments;
        $row['domain'] = $segments[0] ?? null;
        $row['domain_type'] = $segments[1] ?? strtolower((string)($row['type'] ?? ''));
        $row['domain_leaf'] = $segments[count($segments)-1] ?? null;
        return $row;
    }
}
