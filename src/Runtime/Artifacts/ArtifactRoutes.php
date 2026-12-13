<?php
declare(strict_types=1);
namespace RunDef\Runtime\Artifacts;
use RunDef\Core\Http\Request;
use RunDef\Core\Http\Response;
use RunDef\Core\Http\Router;
use RunDef\Core\Security\AuthorizationException;
final class ArtifactRoutes
{
    public static function register(Router $router,ArtifactService $service,callable $guard,callable $context):void
    {
        $handle=static function(callable $action)use($guard){return static function(Request $r,array $p=[])use($guard,$action):Response{if($x=$guard($r))return$x;try{$result=$action($r,$p);return$result instanceof Response?$result:Response::success($result);}catch(AuthorizationException $e){return Response::error('forbidden',$e->getMessage(),403);}catch(\RuntimeException|\JsonException $e){return Response::error('artifact_conflict',$e->getMessage(),409);}};};
        $router->add('GET','/api/artifacts',$handle(static function(Request $r)use($service,$context):array{$run=$r->query('run');if(!is_string($run))throw new \RuntimeException('Falta run.');return['artifacts'=>$service->listing($run,$context())];}));
        $router->add('GET','/api/artifacts/{id}',$handle(static fn(Request $r,array $p)=>$service->detail($p['id'],$context())));
        $router->add('GET','/api/artifacts/{id}/download',$handle(static fn(Request $r,array $p)=>$service->download($p['id'],$context())));
    }
}
