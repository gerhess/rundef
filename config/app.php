<?php
$masterKey = getenv('RUNDEF_MASTER_KEY') ?: '';
$masterKeyFile = getenv('RUNDEF_MASTER_KEY_FILE') ?: '';
if ($masterKey !== '' && $masterKeyFile !== '') {
    throw new RuntimeException('Configurar una única fuente de clave: RUNDEF_MASTER_KEY o RUNDEF_MASTER_KEY_FILE.');
}
// Deployment-local pointer only; key material stays outside source and webroot.
if ($masterKey === '' && $masterKeyFile === '' && is_file(__DIR__.'/vault.local.php')) {
    $masterKeyFile = require __DIR__.'/vault.local.php';
    if (!is_string($masterKeyFile) || $masterKeyFile === '') {
        throw new RuntimeException('Configuración local de bóveda inválida.');
    }
}
if ($masterKeyFile !== '') {
    require_once dirname(__DIR__).'/src/Integration/PrivateKeyFile.php';
    $masterKey = \RunDef\Integration\PrivateKeyFile::read($masterKeyFile);
}
return [
    'name' => 'RunDef',
    'environment' => getenv('RUNDEF_ENV') ?: 'testing',
    'timezone' => getenv('RUNDEF_TIMEZONE') ?: 'America/Argentina/Buenos_Aires',
    'debug' => (getenv('RUNDEF_DEBUG') ?: '1') === '1',
    'base_path' => rtrim(dirname(__DIR__), '/'),
    // Infer the URL prefix from the front controller so a fresh clone works
    // both at the domain root and inside a subdirectory.
    'base_url' => rtrim((getenv('RUNDEF_BASE_URL') ?: (($prefix = dirname($_SERVER['SCRIPT_NAME'] ?? '')) === '.' || $prefix === '/' ? '' : $prefix)), '/'),
    'session_name' => 'RUNDEFSESSID',
    'integration' => [
        'master_key' => $masterKey ?: (((getenv('RUNDEF_ENV') ?: 'testing') === 'production') ? '' : 'rundef-local-development-key'),
    ],
    'limits' => [
        'max_depth' => 64,
        'max_steps' => 10000,
        'max_collection' => 5000,
    ],
    'experiments' => ['enabled' => getenv('RUNDEF_EXPERIMENTS_ENABLED') === '1'],
    'ai_runtime' => [
        'codex' => [
            'codex_bin' => getenv('RUNDEF_CODEX_BIN') ?: '/usr/local/bin/codex',
            'codex_home' => getenv('RUNDEF_CODEX_HOME') ?: '',
            'required_version' => '0.172.0',
            'allow_observed' => (getenv('RUNDEF_CODEX_ALLOW_OBSERVED') ?: '1') === '1',
        ],
        'endpoints' => [
            'openai' => getenv('RUNDEF_LLM_OPENAI_URL') ?: 'https://api.openai.com/v1',
            'anthropic' => getenv('RUNDEF_LLM_ANTHROPIC_URL') ?: 'https://api.anthropic.com/v1',
        ],
    ],
    // Trusted host configuration only: endpoint keys are referenced by metadata.
    // Each entry supplies url and pinned addresses for DNS hosts. Never put keys in URLs.
    'mcp' => [
        'endpoints' => getenv('RUNDEF_MCP_ENDPOINTS') ? json_decode(getenv('RUNDEF_MCP_ENDPOINTS'),true,32,JSON_THROW_ON_ERROR) : [],
    ],
    'ai' => [
        'provider' => getenv('RUNDEF_AI_PROVIDER') ?: 'api',
        'api_key' => getenv('RUNDEF_AI_API_KEY') ?: (getenv('OPENAI_API_KEY') ?: ''),
        'model' => getenv('RUNDEF_AI_MODEL') ?: 'gpt-6-luna',
        'codex_bin' => getenv('RUNDEF_CODEX_BIN') ?: '/usr/local/bin/codex',
        'codex_home' => getenv('RUNDEF_CODEX_HOME') ?: '',
        'codex_model' => getenv('RUNDEF_CODEX_MODEL') ?: '',
        'codex_timeout' => max(60, min(300, (int)(getenv('RUNDEF_CODEX_TIMEOUT') ?: 180))),
    ],
];

