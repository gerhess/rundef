<?php
declare(strict_types=1);

namespace RunDef\Core\Http;

final class Request
{
    private $method;
    private $path;
    private $query;
    private $body;
    private $headers;
    private $rawBody;
    private $server;

    public function __construct(string $method, string $path, array $query = [], array $body = [], array $headers = [], string $rawBody = '', array $server = [])
    {
        $this->method = strtoupper($method);
        $this->path = '/' . trim($path, '/');
        $this->query = $query;
        $this->body = $body;
        $this->headers = $headers;
        $this->rawBody = $rawBody;
        $this->server = $server;
    }

    public static function capture(string $baseUrl): self
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $basePath = parse_url($baseUrl, PHP_URL_PATH) ?: '';
        if ($basePath !== '' && strpos($uri, $basePath) === 0) $uri = substr($uri, strlen($basePath));
        $raw = file_get_contents('php://input') ?: '';
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $body = $_POST;
        if (stripos($contentType, 'application/json') !== false && $raw !== '') {
            $decoded = json_decode($raw, true);
            $body = is_array($decoded) ? $decoded : [];
        }
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        return new self($_SERVER['REQUEST_METHOD'] ?? 'GET', $uri ?: '/', $_GET, $body, $headers, $raw, $_SERVER);
    }

    public function method(): string { return $this->method; }
    public function path(): string { return $this->path; }
    public function query(string $key = null, $default = null) { return $key === null ? $this->query : ($this->query[$key] ?? $default); }
    public function input(string $key = null, $default = null) { return $key === null ? $this->body : ($this->body[$key] ?? $default); }
    public function header(string $key, $default = null) { foreach ($this->headers as $name => $value) if (strcasecmp($name, $key) === 0) return $value; return $default; }
    public function rawBody(): string { return $this->rawBody; }
    public function server(string $key = null, $default = null) { return $key === null ? $this->server : ($this->server[$key] ?? $default); }
}

