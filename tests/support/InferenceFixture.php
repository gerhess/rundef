<?php
declare(strict_types=1);
final class InferenceFixture
{
    public string $url;
    private string $directory;
    private $process;
    public function __construct()
    {
        $this->directory=sys_get_temp_dir().'/rundef-inference-'.bin2hex(random_bytes(8));mkdir($this->directory,0700);file_put_contents($this->directory.'/state.json',json_encode(['calls'=>[],'plan'=>[],'input_tokens'=>20]));
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if(!$socket)throw new RuntimeException('Inference fixture socket failed');$address=stream_socket_get_name($socket,false);fclose($socket);$this->url='http://'.$address;
        $root=dirname(__DIR__,2);$this->process=proc_open([PHP_BINARY,'-S',$address,$root.'/tests/fixtures/inference_router.php'],[0=>['pipe','r'],1=>['file',$this->directory.'/server.log','a'],2=>['file',$this->directory.'/server.log','a']],$pipes,$root,array_merge(getenv(),['RUNDEF_INFERENCE_FIXTURE'=>$this->directory.'/state.json']));if(!is_resource($this->process))throw new RuntimeException('Inference fixture process failed');fclose($pipes[0]);
        for($i=0;$i<100;$i++){$connection=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($connection){fclose($connection);return;}usleep(20000);}throw new RuntimeException('Inference fixture not ready');
    }
    public function plan(array $plan,int $inputTokens=20):void
    {
        $handle=fopen($this->directory.'/state.json','r+');flock($handle,LOCK_EX);$state=json_decode(stream_get_contents($handle),true);$state['plan']=$plan;$state['input_tokens']=$inputTokens;ftruncate($handle,0);rewind($handle);fwrite($handle,json_encode($state,JSON_THROW_ON_ERROR));flock($handle,LOCK_UN);fclose($handle);
    }
    public function state():array{$handle=fopen($this->directory.'/state.json','r');flock($handle,LOCK_SH);$state=json_decode(stream_get_contents($handle),true,512,JSON_THROW_ON_ERROR);flock($handle,LOCK_UN);fclose($handle);return$state;}
    public function close():void{if(is_resource($this->process)){proc_terminate($this->process);proc_close($this->process);$this->process=null;}foreach(glob($this->directory.'/*')as$file)unlink($file);if(is_dir($this->directory))rmdir($this->directory);}
    public function __destruct(){if(is_dir($this->directory))$this->close();}
}
