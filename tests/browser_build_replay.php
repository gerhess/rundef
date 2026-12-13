<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!getenv('RUNDEF_BROWSER_REPLAY')) throw new RuntimeException('Usar el runner aislado con --browser-replay.');

use RunDef\Knowledge\DefinitionRepository;
use RunDef\Knowledge\DefinitionSnapshot;
use RunDef\AI\Build\BundlePolicy;
use RunDef\AI\Build\CandidateEvaluator;

require __DIR__.'/support/HttpTestServer.php';
$c = require dirname(__DIR__).'/bootstrap.php';
$db = $c->get('db');
$database = $db->fetchOne('SELECT DATABASE() AS name')['name'];
if (!preg_match('/^rundeftest[0-9a-f]{12}$/', $database) || $database !== getenv('VALIDATION_DATABASE')) throw new RuntimeException('Replay requiere base descartable.');
$directory = dirname(__DIR__).'/live-evidence';
mkdir($directory,0700);
$archive = json_decode(file_get_contents(getenv('RUNDEF_BROWSER_REPLAY')),true,512,JSON_THROW_ON_ERROR);
$last = $archive['attempts'][count($archive['attempts'])-1];
$snapshot = DefinitionSnapshot::restore($last['candidate'],$last['candidate_digest']);
$report = ['passed'=>false,'mode'=>'BROWSER_REPLAY_NO_INFERENCE','candidate_digest'=>$snapshot->digest(),'original_evidence_digest'=>$last['evidence_digest']];
$server = null;
try {
    $report['evaluation'] = (new CandidateEvaluator($db))->evaluate($snapshot,$archive['plan']['suite']);
    if (!$report['evaluation']['passed']) throw new RuntimeException('El candidato guardado no supera la suite original.');
    $preview = $c->get('applications')->create('replay_'.bin2hex(random_bytes(6)),'Vista previa descartable','replay-'.bin2hex(random_bytes(6)));
    $repo = new DefinitionRepository($db,$preview['id']);
    foreach ($snapshot->list() as $definition) {
        if (!in_array($definition['type'],BundlePolicy::TYPES,true)) continue;
        unset($definition['id']);$definition['application_id']=$preview['id'];$repo->save($definition);
    }
    $server = new HttpTestServer(true);
    $process = proc_open(['node',__DIR__.'/support/browser_build_acceptance.mjs'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__),array_merge(getenv(),[
        'RUNDEF_ACCEPTANCE_URL'=>$server->url(),'RUNDEF_PREVIEW_APP'=>$preview['id'],'RUNDEF_SOURCE_APP'=>'','RUNDEF_ACCEPTANCE_ARTIFACTS'=>$directory,
    ]));
    if (!is_resource($process)) throw new RuntimeException('No pudo iniciar Chromium.');
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
    file_put_contents($directory.'/browser.log',$output.$errors);
    $report['browser'] = json_decode(file_get_contents($directory.'/browser.json'),true,512,JSON_THROW_ON_ERROR);
    $report['inference_calls'] = (int)$db->fetchOne('SELECT COUNT(*) AS n FROM ai_inference_calls')['n'];
    $report['releases'] = (int)$db->fetchOne('SELECT COUNT(*) AS n FROM application_releases')['n'];
    $report['passed'] = $code===0 && $report['browser']['passed'] && $report['inference_calls']===0 && $report['releases']===0;
} catch (Throwable $error) {
    $report['error']=$error->getMessage();
} finally {
    if ($server) file_put_contents($directory.'/http.log',$server->close());
    file_put_contents($directory.'/result.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
}
echo 'Resultado: replay navegador '.($report['passed']?'OK':'INCOMPLETO').PHP_EOL;
exit($report['passed']?0:1);
