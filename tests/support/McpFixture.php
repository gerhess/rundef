<?php
declare(strict_types=1);
final class McpFixture
{
    public string $url;
    private string $directory;
    private $process;
    public function __construct()
    {
        $this->directory=sys_get_temp_dir().'/rundef-mcp-'.bin2hex(random_bytes(8));mkdir($this->directory,0700);
        file_put_contents($this->directory.'/state.json',json_encode(['mode'=>'normal','calls'=>[],'effects'=>[]]));
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if(!$socket)throw new RuntimeException('MCP fixture socket failed');$address=stream_socket_get_name($socket,false);fclose($socket);$this->url='http://'.$address.'/mcp';
        $root=dirname(__DIR__,2);$this->process=proc_open([PHP_BINARY,'-S',$address,$root.'/tests/fixtures/mcp_router.php'],[0=>['pipe','r'],1=>['file',$this->directory.'/server.log','a'],2=>['file',$this->directory.'/server.log','a']],$pipes,$root,array_merge(getenv(),['RUNDEF_MCP_FIXTURE'=>$this->directory.'/state.json']));if(!is_resource($this->process))throw new RuntimeException('MCP fixture process failed');fclose($pipes[0]);
        for($i=0;$i<100;$i++){$connection=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($connection){fclose($connection);return;}usleep(20000);}throw new RuntimeException('MCP fixture not ready');
    }
    public function mode(string $mode): void
    {
        $h=fopen($this->directory.'/state.json','r+');flock($h,LOCK_EX);$s=json_decode(stream_get_contents($h),true);$s['mode']=$mode;ftruncate($h,0);rewind($h);fwrite($h,json_encode($s));flock($h,LOCK_UN);fclose($h);
    }
    public function state(): array { $h=fopen($this->directory.'/state.json','r');flock($h,LOCK_SH);$s=json_decode(stream_get_contents($h),true);flock($h,LOCK_UN);fclose($h);return $s; }
    public function close(): void { if(is_resource($this->process)){proc_terminate($this->process);proc_close($this->process);$this->process=null;}foreach(glob($this->directory.'/*')as$f)unlink($f);if(is_dir($this->directory))rmdir($this->directory); }
    public function __destruct(){if(is_dir($this->directory))$this->close();}
}
