<?php
declare(strict_types=1);
namespace RunDef\Runtime\Experiments;

final class PythonSandbox
{
    public function execute(string $code,array $input,array $limits,int $deadline): array
    {
        $wire=json_encode(['code'=>$code,'input'=>(object)$input,'memory_mb'=>$limits['memory_mb'],'cpu_seconds'=>$limits['cpu_seconds']],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if(strlen($wire)>65536)throw new ExperimentFailure('REQUEST_LIMIT');
        $end=min(microtime(true)+$limits['wall_seconds'],(float)$deadline);
        if($end<=microtime(true)+.1)throw new ExperimentFailure('DEADLINE_EXCEEDED');
        $path=dirname(__DIR__,3).'/scripts/experiment_worker.py';
        $process=proc_open(['/usr/bin/python3.12','-I','-S','-B',$path],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,'/',['LANG'=>'C.UTF-8'],['bypass_shell'=>true]);
        if(!is_resource($process))throw new ExperimentFailure('SANDBOX_UNAVAILABLE');
        foreach($pipes as$pipe)stream_set_blocking($pipe,false);
        $offset=0;$stdout='';$stderr='';$exit=null;$failure=null;$started=microtime(true);
        try{
            while(true){
                if(isset($pipes[0])){
                    $written=@fwrite($pipes[0],substr($wire,$offset,8192));if($written!==false)$offset+=$written;
                    if($written===false||$offset===strlen($wire)){fclose($pipes[0]);unset($pipes[0]);}
                }
                $stdout.=(string)stream_get_contents($pipes[1],8192);$stderr.=(string)stream_get_contents($pipes[2],8192);
                if(strlen($stdout)+strlen($stderr)>$limits['output_bytes']){$failure='OUTPUT_LIMIT';break;}
                $status=proc_get_status($process);
                if(!$status['running']){$exit=$status['exitcode'];$stdout.=(string)stream_get_contents($pipes[1]);$stderr.=(string)stream_get_contents($pipes[2]);break;}
                if(microtime(true)>=$end){$failure='WALL_LIMIT';break;}
                usleep(10000);
            }
        }finally{
            if($failure!==null)proc_terminate($process,9);
            foreach($pipes as$pipe)fclose($pipe);
            $closed=proc_close($process);if($exit===null)$exit=$closed;
        }
        if($failure!==null)throw new ExperimentFailure($failure);
        if(strlen($stdout)+strlen($stderr)>$limits['output_bytes'])throw new ExperimentFailure('OUTPUT_LIMIT');
        if($exit===78)throw new ExperimentFailure('SANDBOX_UNAVAILABLE');
        if($exit!==0)throw new ExperimentFailure('EXECUTION_FAILED');
        try{$data=json_decode($stdout,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new ExperimentFailure('INVALID_OUTPUT');}
        if(!is_array($data)||($data['status']??null)!=='COMPLETED'||!is_array($data['output']??null)||($data['sandbox']['landlock_abi']??0)<3||($data['sandbox']['seccomp']??false)!==true)throw new ExperimentFailure('INVALID_OUTPUT');
        return ['output'=>$data['output'],'sandbox'=>['landlock_abi'=>$data['sandbox']['landlock_abi'],'seccomp'=>true,'filesystem'=>'stdlib-read-only','network'=>false,'subprocesses'=>false,'inherited_fds'=>'stdio-only'],'elapsed_ms'=>(int)round((microtime(true)-$started)*1000)];
    }
}
