<?php
declare(strict_types=1);
namespace RunDef\Core\Security;
use RunDef\Core\Http\Request;
use RunDef\Core\Http\Response;
use RunDef\Core\Http\Router;

final class TenantRoutes
{
    public static function register(Router $router,TenantAccess $service,Auth $auth,callable $guard): void
    {
        $handle=static function(callable $action)use($guard){return static function(Request $r,array $p=[])use($guard,$action):Response{if($x=$guard($r))return$x;try{return Response::success($action($r,$p));}catch(AuthorizationException $e){return Response::error('forbidden',$e->getMessage(),403);}catch(\RuntimeException $e){return Response::error('tenant_conflict',$e->getMessage(),409);}};};
        $router->add('GET','/api/tenants',$handle(static fn()=>['tenants'=>$service->tenants($auth->user())]));
        $router->add('POST','/api/tenants',$handle(static function(Request $r)use($service,$auth):array{if(!is_string($r->input('id'))||!is_string($r->input('name')))throw new \RuntimeException('Identificador y nombre requeridos.');return $service->create($r->input('id'),$r->input('name'),$auth->user());}));
        $router->add('POST','/api/tenants/{id}/membership',$handle(static function(Request $r,array $p)use($service,$auth):array{if(!is_string($r->input('username'))||!is_bool($r->input('active')))throw new \RuntimeException('Usuario y estado requeridos.');return $service->membership($p['id'],$r->input('username'),$r->input('active'),$auth->user());}));
        $router->add('POST','/api/tenants/{id}/configure',$handle(static function(Request $r,array $p)use($service,$auth):array{if(!is_bool($r->input('active'))||!is_bool($r->input('isolation_enabled')))throw new \RuntimeException('Estados booleanos requeridos.');return $service->configure($p['id'],$r->input('active'),$r->input('isolation_enabled'),$auth->user());}));
    }
}
