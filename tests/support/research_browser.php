<?php
declare(strict_types=1);
function researchBrowser($runner,string $run,string $app,string $directory): array
{
    require_once __DIR__.'/HttpTestServer.php';$server=new HttpTestServer(true,['RUNDEF_EXPERIMENTS_ENABLED'=>'1']);
    $process=proc_open(['node',__DIR__.'/browser_research_acceptance.mjs'],[0=>['pipe','r'],1=>['file',$directory.'/browser.log','a'],2=>['file',$directory.'/browser.log','a']],$pipes,dirname(__DIR__,2),array_merge(getenv(),['RUNDEF_RESEARCH_URL'=>$server->url(),'RUNDEF_RESEARCH_APP'=>$app,'RUNDEF_RESEARCH_RUN'=>$run,'RUNDEF_RESEARCH_EVIDENCE'=>$directory]));
    if(!is_resource($process))throw new RuntimeException('Browser unavailable');fclose($pipes[0]);$exit=null;$deadline=time()+120;
    try{while(true){$status=proc_get_status($process);if(!$status['running']){$exit=$status['exitcode'];break;}$runner->tick();if(time()>=$deadline){proc_terminate($process,9);throw new RuntimeException('Browser deadline');}usleep(20000);}}
    finally{$closed=proc_close($process);if($exit===null)$exit=$closed;file_put_contents($directory.'/http.log',$server->close());}
    $result=json_decode(file_get_contents($directory.'/browser.json'),true,32,JSON_THROW_ON_ERROR);if($exit!==0||!$result['passed'])throw new RuntimeException('Browser acceptance failed');return $result;
}
