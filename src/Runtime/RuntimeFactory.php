<?php
declare(strict_types=1);

namespace RunDef\Runtime;

use RunDef\Core\Database\Database;
use RunDef\Integration\AuthenticationStrategyRegistry;
use RunDef\Integration\ConnectorEngine;
use RunDef\Integration\ContentCodecRegistry;
use RunDef\Integration\ContractValidator;
use RunDef\Integration\IntegrationGateway;
use RunDef\Integration\IntegrationRepository;
use RunDef\Integration\IntegrationSpecification;
use RunDef\Integration\IntegrationWorker;
use RunDef\Integration\SecretVault;
use RunDef\Integration\TransformationEngine;
use RunDef\Knowledge\DefinitionRepository;
use RunDef\Knowledge\ReleaseService;
use RunDef\Runtime\Audit\AuditLogger;
use RunDef\Runtime\Engine\DataEngine;
use RunDef\Runtime\Engine\EntityLifecycleEngine;
use RunDef\Runtime\Engine\EventEngine;
use RunDef\Runtime\Engine\ExpressionEngine;
use RunDef\Runtime\Engine\FunctionEngine;
use RunDef\Runtime\Engine\ProcessEngine;
use RunDef\Runtime\Engine\QueryEngine;
use RunDef\Runtime\Engine\RuleEngine;

/** Build one consistent graph for a request, or the release pinned to a message. */
final class RuntimeFactory
{
    public function __construct(private Database $db, private ReleaseService $releases, private array $config) {}

    public function build(string $applicationId, ?string $releaseId = null, bool $useActive = true): array
    {
        $environment = $this->config['environment'];
        $application = $this->db->fetchOne('SELECT tenant_id FROM applications WHERE id=:id',['id'=>$applicationId]);
        $tenant = $application['tenant_id'] ?? 'default';
        $binding = $useActive ? $this->releases->binding($applicationId, $environment)
            : ['mode'=>$releaseId === null ? 'COMPATIBILITY' : 'RELEASE', 'release_id'=>$releaseId, 'generation'=>null];
        $releaseId = $binding['release_id'];
        $reader = $releaseId === null ? new DefinitionRepository($this->db, $applicationId)
            : $this->releases->snapshot($applicationId, $environment, $releaseId);
        $authorization = new RuntimeAuthorization(new \RunDef\Core\Security\Auth($this->db), $applicationId, $environment, new IntegrationRepository($this->db,$applicationId), $tenant,new \RunDef\Core\Security\TenantAccess($this->db));
        $engines = self::engines($this->db, $reader, $authorization);
        ['expressions'=>$expressions, 'functions'=>$functions, 'rules'=>$rules, 'data'=>$data,
         'queries'=>$queries, 'events'=>$events, 'processes'=>$processes, 'lifecycle'=>$lifecycle] = $engines;
        $audit = new AuditLogger($this->db);
        $vault = new SecretVault($this->db, $applicationId, $environment, $this->config['integration']['master_key']);
        $messages = new IntegrationRepository($this->db, $applicationId);
        $codecs = new ContentCodecRegistry();
        $contracts = new ContractValidator();
        $transformations = new TransformationEngine($reader);
        $authentication = new AuthenticationStrategyRegistry($messages, $vault);
        $connectors = new ConnectorEngine($reader, $vault, $codecs, $transformations, $messages, $this->db, $environment, $releaseId, $applicationId);
        $connectors->setAuthorization($authorization);
        $processes->setConnectorEngine($connectors);
        $gateway = new IntegrationGateway($reader, $authentication, $codecs, $contracts, $transformations,
            $messages, $processes, $events, $audit, $environment, $releaseId, $applicationId, $tenant);
        $gateway->setAuthorization($authorization);
        $worker = new IntegrationWorker($messages, $gateway, $connectors,
            fn(?string $pinnedRelease): array => $this->build($applicationId, $pinnedRelease, false));
        $catalogs=new \RunDef\MCP\CatalogService($this->db,$this,$applicationId,$environment,$this->config['mcp']??[]);
        $artifactKey=($this->config['integration']['master_key']??'');$artifacts=new \RunDef\Runtime\Artifacts\ArtifactService($this->db,$vault,$authorization,$applicationId,$environment,$artifactKey!==''&&$artifactKey!=='rundef-local-development-key');
        $mathPapers=new \RunDef\Runtime\Mathematics\MathPaperService($this->db,$vault,$authorization,$applicationId,$environment,$artifactKey!==''&&$artifactKey!=='rundef-local-development-key');
        return [
            'runtime_definitions'=>$reader, 'runtime_release'=>$binding, 'runtime_authorization'=>$authorization,
            'expressions'=>$expressions, 'functions'=>$functions, 'rules'=>$rules, 'data'=>$data,
            'queries'=>$queries, 'events'=>$events, 'processes'=>$processes, 'lifecycle'=>$lifecycle,
            'audit'=>$audit, 'secrets'=>$vault, 'integrations'=>$messages, 'codecs'=>$codecs,
            'contract_validator'=>$contracts, 'transformations'=>$transformations,
            'integration_auth'=>$authentication, 'connectors'=>$connectors,
            'integration_gateway'=>$gateway, 'integration_worker'=>$worker,
            'builds'=>new \RunDef\AI\Build\BuildService($this->db,$this->releases,$this,$applicationId,$environment),
            'build_machine'=>new \RunDef\AI\Build\BuildMachine($this->db),
            'improvements'=>new \RunDef\AI\Improvement\ImprovementService($this->db,$this->releases,$this,$applicationId,$environment),
            'artifacts'=>$artifacts,'math_papers'=>$mathPapers,'mcp_catalogs'=>$catalogs,'mcp_tools'=>new \RunDef\MCP\ToolService($this->db,$reader,$authorization,$catalogs,$applicationId,$artifacts),'mcp_machine'=>new \RunDef\MCP\ToolMachine($this->db),
            'experiments'=>new \RunDef\Runtime\Experiments\ExperimentService($this->db,$reader,$authorization,$applicationId,$environment,(bool)($this->config['experiments']['enabled']??false)),
            'experiment_machine'=>new \RunDef\Runtime\Experiments\ExperimentMachine($this->db),
            'agents'=>new \RunDef\AI\Runtime\AgentRuntime($this->db),
            'inference'=>new \RunDef\AI\Runtime\InferenceRuntime($this->db,$reader,$vault,$authorization,$this->config['ai_runtime']??[]),
            'integration_specification'=>new IntegrationSpecification($reader),
        ];
    }

    public static function engines(Database $db, \RunDef\Knowledge\DefinitionReader $reader, ?RuntimeAuthorization $authorization=null): array
    {
        $expressions = new ExpressionEngine();
        $functions = new FunctionEngine($reader, $expressions);
        $rules = new RuleEngine($reader, $expressions);
        $data = new DataEngine($db, $reader);
        $queries = new QueryEngine($reader, $data, $expressions);
        $events = new EventEngine($reader);
        $expressions->setFunctionEngine($functions);
        $expressions->setRuleEngine($rules);
        $expressions->setQueryEngine($queries);
        $processes = new ProcessEngine($reader, $expressions, $rules, $queries, $data, $events);
        $events->setProcessEngine($processes);
        $lifecycle = new EntityLifecycleEngine($reader, $expressions, $rules, $processes);
        $data->setLifecycleEngine($lifecycle);
        $engines = compact('expressions', 'functions', 'rules', 'data', 'queries', 'events', 'processes', 'lifecycle');
        if ($authorization) foreach (['functions','rules','data','queries','events','processes'] as $name) $engines[$name]->setAuthorization($authorization);
        return $engines;
    }

}
