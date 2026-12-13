<?php
declare(strict_types=1);
namespace RunDef\AI\Improvement;
use RunDef\Core\Http\Request;
use RunDef\Core\Http\Response;
use RunDef\Core\Http\Router;
use RunDef\Core\Security\AuthorizationException;

final class ImprovementRoutes
{
    public static function register(Router $router,ImprovementService $service,callable $guard,callable $context): void
    {
        $handle=static function(callable $action)use($guard){return static function(Request $r,array $p=[])use($guard,$action):Response{
            if($x=$guard($r))return$x;
            try{return Response::success($action($r,$p));}
            catch(AuthorizationException $e){return Response::error('forbidden',$e->getMessage(),403);}
            catch(\RuntimeException|\JsonException $e){return Response::error('improvement_conflict',$e->getMessage(),409);}
        };};
        $router->add('GET','/api/improvements',$handle(static fn()=>['observations'=>$service->listing($context()),'policies'=>$service->policies($context()),'signals'=>$service->signals($context())]));
        $router->add('POST','/api/improvements/scan',$handle(static function(Request $r)use($service,$context):array{if(!is_string($r->input('test')))throw new \RuntimeException('Falta TEST de mejora.');return $service->scan($r->input('test'),$context());}));
        $router->add('GET','/api/improvements/{id}',$handle(static fn(Request $r,array $p)=>$service->detail($p['id'],$context())));
        foreach(['propose','dismiss']as$command)$router->add('POST','/api/improvements/{id}/'.$command,$handle(static function(Request $r,array $p)use($service,$context,$command):array{if(!is_string($r->input('evidence_digest')))throw new \RuntimeException('Falta digest de evidencia.');return $service->$command($p['id'],$r->input('evidence_digest'),$context());}));
    }
}
