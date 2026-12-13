<?php
declare(strict_types=1);
namespace RunDef\Runtime\Mathematics;
use RunDef\Core\Http\Request;
use RunDef\Core\Http\Response;
use RunDef\Core\Http\Router;
use RunDef\Core\Security\AuthorizationException;
final class MathPaperRoutes
{
    public static function register(Router$router,MathPaperService$service,callable$guard,callable$context):void
    {
        $handle=static function(callable$action)use($guard){return static function(Request$r,array$p=[])use($guard,$action):Response{if($x=$guard($r))return$x;try{$result=$action($r,$p);return$result instanceof Response?$result:Response::success($result);}catch(AuthorizationException$e){return Response::error('forbidden',$e->getMessage(),403);}catch(\RuntimeException$e){return Response::error('math_paper_unavailable',$e->getMessage(),404);}};};
        $router->add('GET','/api/math-papers/{id}',$handle(static fn(Request$r,array$p)=>$service->detail($p['id'],$context())));
        $router->add('GET','/api/math-papers/{id}/download',$handle(static fn(Request$r,array$p)=>$service->download($p['id'],$context())));
    }
}
