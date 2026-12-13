<?php
declare(strict_types=1);

namespace RunDef\Core\Http;

final class Response
{
    private $body;
    private $status;
    private $headers;

    public function __construct(string $body = '', int $status = 200, array $headers = [])
    {
        $this->body = $body;
        $this->status = $status;
        $this->headers = $headers;
    }

    public static function json(array $payload, int $status = 200): self
    {
        return new self((string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public static function success($data = null, array $effects = [], ?string $traceId = null): self
    {
        return self::json(['success' => true, 'data' => $data, 'effects' => $effects, 'error' => null, 'traceId' => $traceId]);
    }

    public static function error(string $code, string $message, int $status = 400, array $details = [], ?string $traceId = null): self
    {
        return self::json(['success' => false, 'data' => null, 'effects' => [], 'error' => ['code' => $code, 'message' => $message, 'details' => $details], 'traceId' => $traceId], $status);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) header($name . ': ' . $value);
        echo $this->body;
    }
    public function body():string{return$this->body;}
    public function status():int{return$this->status;}
    public function headers():array{return$this->headers;}
}

