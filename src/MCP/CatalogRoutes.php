<?php
declare(strict_types=1);
namespace RunDef\MCP;
use RunDef\Core\Http\Request;
use RunDef\Core\Http\Response;
use RunDef\Core\Http\Router;
use RunDef\Core\Security\AuthorizationException;

final class CatalogRoutes
{
    public static function register(Router $router,CatalogService $service,callable $guard,callable $context): void
    {
        $handle=static function(callable $action)use($guard){return static function(Request $r,array $p=[])use($guard,$action):Response{if($x=$guard($r))return$x;try{return Response::success($action($r,$p));}catch(AuthorizationException $e){return Response::error('forbidden',$e->getMessage(),403);}catch(\RuntimeException|\JsonException $e){return Response::error('mcp_conflict',$e->getMessage(),409);}};};
        $router->add('GET','/api/mcp/catalogs',$handle(static fn()=>['catalogs'=>$service->listing($context()),'servers'=>$service->servers($context())]));
        $router->add('GET','/api/mcp/catalogs/{id}',$handle(static fn(Request $r,array $p)=>$service->detail($p['id'],$context())));
        $router->add('POST','/api/mcp/discover',$handle(static function(Request $r)use($service,$context):array{if(!is_string($r->input('server')))throw new \RuntimeException('Falta referencia MCP_SERVER.');return $service->discover($r->input('server'),$context());}));
        $router->add('POST','/api/mcp/catalogs/{id}/review',$handle(static function(Request $r,array $p)use($service,$context):array{if(!is_string($r->input('digest')) || !is_bool($r->input('approved')))throw new \RuntimeException('Revisión MCP inválida.');return $service->review($p['id'],$r->input('digest'),$r->input('approved'),$context());}));
    }
}
