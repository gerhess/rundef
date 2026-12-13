<?php
declare(strict_types=1);

namespace RunDef\Core\Http;

final class Router
{
    private $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        $keys = [];
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', static function ($m) use (&$keys) {
            $keys[] = $m[1];
            return '([^/]+)';
        }, '/' . trim($pattern, '/'));
        $this->routes[] = [strtoupper($method), '#^' . $regex . '$#', $keys, $handler];
    }

    public function dispatch(Request $request): Response
    {
        foreach ($this->routes as $route) {
            if ($route[0] !== $request->method()) continue;
            if (!preg_match($route[1], $request->path(), $matches)) continue;
            array_shift($matches);
            $params = [];
            foreach ($route[2] as $i => $key) $params[$key] = rawurldecode($matches[$i]);
            return $route[3]($request, $params);
        }
        return Response::error('route_not_found', 'La ruta solicitada no existe.', 404);
    }
}

