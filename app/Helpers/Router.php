<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * Roteador HTTP simples e compatível com Apache/PHP compartilhado.
 */
final class Router
{
    /** @var array<int, array{method: string, pattern: string, regex: string, params: array<int, string>, handler: array{0: class-string, 1: string}, middlewares: array<int, string>}> */
    private array $routes = [];

    public function get(string $pattern, array $handler, array $middlewares = []): void
    {
        $this->add('GET', $pattern, $handler, $middlewares);
    }

    public function post(string $pattern, array $handler, array $middlewares = []): void
    {
        $this->add('POST', $pattern, $handler, $middlewares);
    }

    private function add(string $method, string $pattern, array $handler, array $middlewares): void
    {
        $params = [];
        $regex = preg_replace_callback('/\{([a-zA-Z0-9_]+)\}/', static function (array $m) use (&$params): string {
            $params[] = $m[1];
            return '([a-zA-Z0-9_\-]+)';
        }, $pattern);

        $this->routes[] = [
            'method'      => strtoupper($method),
            'pattern'     => $pattern,
            'regex'       => '#^' . $regex . '$#',
            'params'      => $params,
            'handler'     => $handler,
            'middlewares' => $middlewares,
        ];
    }

    public function dispatch(string $method, string $uriPath): void
    {
        $method = strtoupper($method);
        $uriPath = '/' . trim($uriPath, '/');
        if ($uriPath !== '/') {
            $uriPath = rtrim($uriPath, '/');
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (preg_match($route['regex'], $uriPath, $matches) === 1) {
                array_shift($matches);
                $args = [];
                foreach ($route['params'] as $i => $paramName) {
                    $args[$paramName] = $matches[$i] ?? null;
                }

                foreach ($route['middlewares'] as $mw) {
                    $this->runMiddleware($mw);
                }

                // Toda gravação autenticada exige perfil com escrita (exceto sair e simular)
                if ($method === 'POST' && in_array('auth', $route['middlewares'], true)
                    && $route['pattern'] !== '/logout' && !str_ends_with($route['pattern'], 'simulate') && $route['pattern'] !== '/api/clients/search') {
                    \App\Middleware\AuthMiddleware::requireWriter();
                }

                [$controllerClass, $action] = $route['handler'];
                $controller = new $controllerClass();
                $controller->$action(...array_values($args));
                return;
            }
        }

        http_response_code(404);
        $viewPath = dirname(__DIR__) . '/Views/errors/404.php';
        if (is_file($viewPath)) {
            require $viewPath;
        } else {
            echo '404 - Página não encontrada';
        }
    }

    private function runMiddleware(string $middleware): void
    {
        if ($middleware === 'auth') {
            \App\Middleware\AuthMiddleware::requireAuth();
        } elseif ($middleware === 'guest') {
            \App\Middleware\AuthMiddleware::requireGuest();
        } elseif ($middleware === 'csrf') {
            \App\Middleware\CsrfMiddleware::verify();
        } elseif (str_starts_with($middleware, 'role:')) {
            $roles = explode(',', substr($middleware, 5));
            \App\Middleware\AuthMiddleware::requireRole($roles);
        }
    }
}
