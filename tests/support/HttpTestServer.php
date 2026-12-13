<?php
declare(strict_types=1);

/** Loopback-only HTTP fixture using the disposable installation's configuration. */
final class HttpTestServer
{
    private string $directory;
    private string $address;
    private $process;
    private bool $closed = false;

    public function __construct(bool $browserAssets = false,array $environment = [])
    {
        $this->directory = sys_get_temp_dir().'/rundef-auth-http-'.bin2hex(random_bytes(8));
        mkdir($this->directory,0700);
        $socket = stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
        if (!$socket) throw new RuntimeException('No se pudo reservar un puerto local.');
        $this->address = stream_socket_get_name($socket,false);
        fclose($socket);
        $root = dirname(__DIR__,2);
        $this->process = proc_open([PHP_BINARY,'-d','session.save_path='.$this->directory,
            '-d','display_errors=0','-S',$this->address,'-t',$root,$browserAssets ? $root.'/tests/fixtures/browser_router.php' : $root.'/index.php'],
            [0=>['pipe','r'],1=>['file',$this->directory.'/server.log','a'],2=>['file',$this->directory.'/server.log','a']],
            $pipes,$root,array_merge(getenv(),['RUNDEF_BASE_URL'=>'/'],$environment));
        if (!is_resource($this->process)) throw new RuntimeException('No se pudo iniciar el servidor local.');
        fclose($pipes[0]);
        for ($attempt=0;$attempt<100;$attempt++) {
            $connection = @stream_socket_client('tcp://'.$this->address,$errno,$error,0.1);
            if ($connection) { fclose($connection); return; }
            usleep(20000);
        }
        throw new RuntimeException('El servidor local no inició.');
    }

    public function url(): string { return 'http://'.$this->address; }

    public function request(string $client,string $method,string $path,?array $body=null,?string $csrf=null,array $extraHeaders=[]): array
    {
        [$status,$raw]=$this->raw($client,$method,$path,$body,$csrf,$extraHeaders);
        try { return [$status,json_decode($raw,true,512,JSON_THROW_ON_ERROR)]; }
        catch (JsonException $error) { throw new RuntimeException($method.' '.$path.' devolvió HTTP '.$status.' sin JSON válido.'); }
    }

    public function raw(string $client,string $method,string $path,?array $body=null,?string $csrf=null,array $extraHeaders=[]): array
    {
        $responseHeaders=[];
        $headers = array_merge(['Accept: application/json'],$extraHeaders);
        if ($body !== null) $headers[] = 'Content-Type: application/json';
        if ($csrf !== null) $headers[] = 'X-CSRF-Token: '.$csrf;
        $curl = curl_init('http://'.$this->address.$path);
        curl_setopt_array($curl,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,
            CURLOPT_HTTPHEADER=>$headers,CURLOPT_COOKIEFILE=>$this->directory.'/'.$client.'.cookies',
            CURLOPT_COOKIEJAR=>$this->directory.'/'.$client.'.cookies',CURLOPT_HEADERFUNCTION=>static function($handle,string $line)use(&$responseHeaders):int{if(str_contains($line,':')){[$name,$value]=explode(':',$line,2);$responseHeaders[strtolower(trim($name))]=trim($value);}return strlen($line);}]);
        if ($body !== null) curl_setopt($curl,CURLOPT_POSTFIELDS,json_encode($body,JSON_THROW_ON_ERROR));
        $raw = curl_exec($curl);
        $status = (int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
        curl_close($curl);
        if ($raw === false) throw new RuntimeException('Falló la petición HTTP local.');
        return [$status,$raw,$responseHeaders];
    }

    public function close(): string
    {
        if ($this->closed) return '';
        $this->closed = true;
        if (is_resource($this->process)) { proc_terminate($this->process); proc_close($this->process); }
        $log = is_file($this->directory.'/server.log') ? file_get_contents($this->directory.'/server.log') : '';
        foreach (glob($this->directory.'/*') as $file) unlink($file);
        rmdir($this->directory);
        return $log;
    }

    public function __destruct() { $this->close(); }
}
