<?php
declare(strict_types=1);
namespace RunDef\MCP;
/** Discovery facade deliberately exposes no tool invocation. */
final class DiscoveryClient
{
    public const VERSION=HttpClient::VERSION;
    private HttpClient $client;
    public function __construct(array $endpoint,?string $credential,int $timeout,\Closure $beforeRequest){$this->client=new HttpClient($endpoint,$credential,$timeout,$beforeRequest);}
    public function discover(): object { return $this->client->discover(); }
}
