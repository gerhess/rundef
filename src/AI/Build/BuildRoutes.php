<?php
declare(strict_types=1);
namespace RunDef\AI\Build;
use RunDef\Core\Http\Request;
use RunDef\Core\Http\Response;
use RunDef\Core\Http\Router;
use RunDef\Core\Security\AuthorizationException;
final class BuildRoutes
{
    public static function register(Router $router,BuildService $service,callable $guard,callable $context):void
    {
        $handle=static function(callable $action)use($guard){return static function(Request $r,array $p=[])use($guard,$action):Response{if($x=$guard($r))return$x;try{return Response::success($action($r,$p));}catch(AuthorizationException $e){return Response::error('forbidden',$e->getMessage(),403);}catch(\RuntimeException|\JsonException $e){return Response::error('build_conflict',$e->getMessage(),409);}};};
        $router->add('GET','/api/builds',$handle(static fn()=>['builds'=>$service->listing($context())]));
        $router->add('POST','/api/builds',$handle(static function(Request $r)use($service,$context):array{
            foreach(['goal','model_profile','process']as$key)if(!is_string($r->input($key)))throw new \RuntimeException('Falta '.$key.'.');$suite=$r->input('suite');if($suite!==null&&!is_array($suite))throw new \RuntimeException('Suite inválida.');$key=$r->input('request_key');if($key!==null&&!is_string($key))throw new \RuntimeException('request_key inválido.');$attempts=$r->input('max_attempts',2);if(!is_int($attempts))throw new \RuntimeException('Límite de intentos inválido.');
            return$service->start($r->input('goal'),$r->input('model_profile'),$r->input('process'),$suite,$attempts,$context(),is_string($r->input('request_key'))?$r->input('request_key'):null);
        }));
        $router->add('GET','/api/builds/{id}',$handle(static fn(Request $r,array $p)=>$service->detail($p['id'],$context())));
        $router->add('POST','/api/builds/{id}/plan',$handle(static function(Request $r,array $p)use($service,$context):array{$input=[];foreach(['expected_revision','digest','approved','plan_digest']as$key)$input[$key]=$r->input($key);return$service->reviewPlan($p['id'],$input,$context());}));
        $router->add('POST','/api/builds/{id}/reject',$handle(static function(Request $r,array $p)use($service,$context):array{$input=[];foreach(['candidate_digest','evidence_digest','plan_digest','note']as$key)$input[$key]=$r->input($key);return$service->reject($p['id'],$input,$context());}));
        $router->add('POST','/api/builds/{id}/publish',$handle(static function(Request $r,array $p)use($service,$context):array{$input=[];foreach(['candidate_digest','evidence_digest','plan_digest','expected_generation']as$key)$input[$key]=$r->input($key);return$service->publish($p['id'],$input,$context());}));
    }
}
