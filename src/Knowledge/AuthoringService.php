<?php
declare(strict_types=1);

namespace RunDef\Knowledge;

use RunDef\Core\Security\Auth;
use RunDef\Core\Security\AuthorizationException;
use RunDef\Core\Database\Database;

/** Human authoring boundary; raw repositories remain host-internal storage. */
final class AuthoringService
{
    public function __construct(private Auth $auth, private DefinitionRepository $definitions,
        private Compiler $compiler, private ReleaseService $releases,
        private string $applicationId, private string $environment, private Database $db) {}

    public function save(array $definition,array $actor): array
    {
        return $this->db->transaction(function () use ($definition,$actor): array {
            $this->db->fetchOne('SELECT id FROM applications WHERE id=:id FOR SHARE',['id'=>$this->applicationId]);
            $this->require('definitions.write',$actor);
            $existing=$this->definitions->find(($definition['namespace']??'').'.'.($definition['code']??''));
            if ((in_array(strtoupper((string)($definition['type']??'')),['MCP_SERVER','MCP_TOOL'],true) || in_array($existing['type']??'',['MCP_SERVER','MCP_TOOL'],true)) && !$this->auth->can('mcp.servers.manage',$actor,$this->applicationId,$this->applicationId)) throw new AuthorizationException('La operación requiere mcp.servers.manage para esta aplicación.');
            if (strtoupper((string)($definition['type']??''))==='MCP_TOOL') \RunDef\MCP\ToolMetadata::validate($definition['payload']??[]);
            if (strtoupper((string)($definition['type']??''))==='MCP_SERVER') \RunDef\MCP\ServerMetadata::validate($definition['payload']??[]);
            if (!$this->auth->can('definitions.publish',$actor)) {
                if ($this->releases->binding($this->applicationId,$this->environment)['mode'] !== 'RELEASE') {
                    throw new AuthorizationException('Esta aplicación ejecuta sus borradores. Un administrador debe activar primero un release para editar sin publicar.');
                }
                $definition['status'] = 'DRAFT';
            }
            (new \RunDef\AI\Runtime\InferenceMetadata())->protectDraft(strtoupper((string)($definition['type']??'')),$definition['payload']??[]);
            return $this->definitions->save($definition);
        });
    }

    public function validate(string $identifier,array $actor): array
    {
        $this->require('definitions.validate',$actor);
        return $this->compiler->validate($this->definitions->require($identifier));
    }

    public function publish(string $identifier,array $actor): array
    {
        return $this->db->transaction(function () use ($identifier,$actor): array {
            $this->db->fetchOne('SELECT id FROM applications WHERE id=:id FOR SHARE',['id'=>$this->applicationId]);
            $this->require('definitions.publish',$actor);
            $definition=$this->definitions->require($identifier);
            if(in_array($definition['type'],['MCP_SERVER','MCP_TOOL'],true) && !$this->auth->can('mcp.servers.manage',$actor,$this->applicationId,$this->applicationId)) throw new AuthorizationException('Publicar MCP_SERVER requiere mcp.servers.manage para esta aplicación.');
            return $this->compiler->compile($definition,true);
        });
    }

    private function require(string $permission,array $actor): void
    {
        if (!$this->auth->can($permission,$actor)) throw new AuthorizationException('La operación requiere '.$permission.'.');
    }
}
