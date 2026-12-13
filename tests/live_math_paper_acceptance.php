<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('RUNDEF_LIVE_MATH_PAPER')!=='1')throw new RuntimeException('Use scripts/test_isolated.py --live-math-paper.');

use RunDef\Knowledge\DefinitionRepository;
use RunDef\Runtime\Durable\ProcessRunner;
use RunDef\Runtime\ExecutionContext;

$c=require dirname(__DIR__).'/bootstrap.php';$db=$c->get('db');$database=$db->fetchOne('SELECT DATABASE() AS name')['name'];
if(!preg_match('/^rundeftest[0-9a-f]{12}$/',$database)||$database!==getenv('VALIDATION_DATABASE'))throw new RuntimeException('Live paper acceptance requires the isolated disposable database.');
$evidence=dirname(__DIR__).'/live-evidence';if(!is_dir($evidence))mkdir($evidence,0700);
$app=$c->get('applications')->create('math_paper_'.bin2hex(random_bytes(6)),'2 + 2 = 4 — paper acceptance');
$repo=new DefinitionRepository($db,$app['id']);$actor=$db->fetchOne("SELECT id,username FROM users WHERE username='admin' AND active=1");
$context=ExecutionContext::system(['application_id'=>$app['id'],'tenant'=>$app['tenant_id']]);
$package=json_decode(file_get_contents(dirname(__DIR__).'/app/definitions/mathematical-proof-paper.json'),true,128,JSON_THROW_ON_ERROR);
foreach($package['definitions']as$definition)$repo->save($definition);
$release=$c->get('releases')->prepare($app['id'],'testing','Descartable — prueba real de paper',$actor);
$c->get('releases')->activate($app['id'],'testing',$release['id'],$release['digest'],0,$actor);
$runner=new ProcessRunner($db,$c->get('runtime_factory'),$app['id'],'testing');
$run=$runner->start('math.paper_2_plus_2',[],$context);
for($i=0;$i<180&&$runner->tick()!==null;$i++){}
$detail=$runner->inspect($run,$context);
if($detail['status']!=='COMPLETED')throw new RuntimeException('Codex paper process did not complete: '.json_encode($detail['error']));
$result=$detail['result'];if(($result['verified']??false)!==true||($result['proposition']??'')!=='2+2 = 4')throw new RuntimeException('RunDef did not verify the requested theorem.');
$paper=$c->get('runtime_factory')->build($app['id'])['math_papers'];$pdf=$paper->download($result['paper_id'],$context)->body();
if(!str_starts_with($pdf,'%PDF-1.4')||!hash_equals($result['pdf_sha256'],hash('sha256',$pdf)))throw new RuntimeException('Generated PDF failed integrity verification.');
file_put_contents($evidence.'/mathematical-proof-2-plus-2.pdf',$pdf);
$usage=$detail['inference']['calls']??[];if(count($usage)!==1)throw new RuntimeException('Acceptance must use exactly one model call.');
$summary=['passed'=>true,'application'=>$app['code'],'run_id'=>$run,'proposition'=>$result['proposition'],'verification'=>$result['verification'],'verified'=>true,'pdf_sha256'=>$result['pdf_sha256'],'proof_sha256'=>$result['proof_sha256'],'inference_calls'=>count($usage),'usage'=>$usage,'publication'=>'DISPOSABLE_TEST_ONLY'];
file_put_contents($evidence.'/mathematical-proof-2-plus-2.json',json_encode($summary,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
echo "[OK] One Codex inference produced a Peano derivation verified by RunDef.\n[OK] Downloaded PDF digest: ".$result['pdf_sha256']."\nResultado: live math paper OK\n";
