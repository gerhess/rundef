<?php
declare(strict_types=1);
namespace RunDef\Runtime\Durable;

use RunDef\Core\Http\Request;
use RunDef\Core\Http\Response;
use RunDef\Core\Http\Router;
use RunDef\Core\Security\AuthorizationException;

/** All routes use the normal session/CSRF guard; resource authorization lives in the service. */
final class RunRoutes
{
    public static function register(Router $router,ProcessRunner $runner,callable $guard,callable $context):void
    {
        $handle=static function(callable $operation)use($guard){return static function(Request $r,array $p=[])use($operation,$guard):Response{
            if($response=$guard($r))return$response;
            try{return Response::success($operation($r,$p));}
            catch(AuthorizationException $error){return Response::error('forbidden',$error->getMessage(),403);}
            catch(\RuntimeException|\JsonException $error){return Response::error('run_conflict',$error->getMessage(),409);}
        };};
        $router->add('GET','/api/runs',$handle(static fn()=>['runs'=>$runner->listing($context()),'workers'=>$runner->workers($context())]));
        $router->add('POST','/api/runs',$handle(static function(Request $r)use($runner,$context):array{
            $inputs=$r->input('inputs',[]);if(!is_array($inputs))throw new \RuntimeException('Inputs debe ser un objeto.');
            $process=$r->input('process','');if(!is_string($process))throw new \RuntimeException('Proceso inválido.');
            return['id'=>$runner->start($process,$inputs,$context()),'status'=>'QUEUED'];
        }));
        $router->add('GET','/api/runs/{id}',$handle(static fn(Request $r,array $p)=>$runner->inspect($p['id'],$context())));
        $router->add('GET','/api/runs/{id}/history',$handle(static fn(Request $r,array $p)=>$runner->historyPage($p['id'],(int)$r->query('before',PHP_INT_MAX),$context())));
        foreach(['signal','cancel','approval','resolve'] as $command)$router->add('POST','/api/runs/{id}/'.$command,$handle(static function(Request $r,array $p)use($runner,$context,$command):array{
            $input=[];foreach(['event_key','event','payload','expected_revision','digest','approved','decision','result','evidence']as$key)$input[$key]=$r->input($key);
            return$runner->command($p['id'],$command,$input,$context());
        }));
    }
}
