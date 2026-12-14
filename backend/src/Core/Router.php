<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int, array{method: string, pattern: string, regex: string, handler: callable|array, middleware: array}> */
    private array $routes = [];
    private array $globalMiddleware = [];

    public function use(callable $middleware): void
    {
        $this->globalMiddleware[] = $middleware;
    }

    public function add(string $method, string $pattern, callable|array $handler, array $middleware = []): void
    {
        $normalized = '/' . trim($pattern, '/');
        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $normalized);
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalized,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function get(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    public function post(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    public function put(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('PUT', $pattern, $handler, $middleware);
    }

    public function patch(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('PATCH', $pattern, $handler, $middleware);
    }

    public function delete(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('DELETE', $pattern, $handler, $middleware);
    }

    public function dispatch(Request $request, Container $container): Response
    {
        $pipeline = $this->globalMiddleware;

        $core = function (Request $req) use ($container): Response {
            if ($req->method === 'OPTIONS') {
                return new Response(null, 204);
            }

            foreach ($this->routes as $route) {
                if ($route['method'] !== $req->method) {
                    continue;
                }
                if (preg_match($route['regex'], $req->path, $matches)) {
                    $params = array_filter($matches, static fn ($k) => !is_int($k), ARRAY_FILTER_USE_KEY);
                    $req->setParams($params);

                    $handler = $route['handler'];
                    $routeCore = static function (Request $r) use ($handler, $container): Response {
                        if (is_array($handler)) {
                            [$class, $method] = $handler;
                            $controller = $container->get($class);
                            return $controller->$method($r);
                        }
                        return $handler($r);
                    };

                    return $this->runMiddleware($route['middleware'], $req, $routeCore);
                }
            }

            return Response::error('NOT_FOUND', 'Istenen API uc noktasi bulunamadi.', 404);
        };

        return $this->runMiddleware($pipeline, $request, $core);
    }

    private function runMiddleware(array $middlewareList, Request $request, callable $destination): Response
    {
        $next = $destination;
        foreach (array_reverse($middlewareList) as $mw) {
            $next = static fn (Request $req): Response => $mw($req, $next);
        }
        return $next($request);
    }
}
