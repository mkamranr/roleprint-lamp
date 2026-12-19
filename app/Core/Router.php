<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Small router: routes are [METHOD, pattern, [Controller::class, 'method'], middleware[]].
 * Patterns use {name} for numeric/slug segments.
 */
final class Router
{
    private array $routes = [];
    private array $groupMiddleware = [];

    public function get(string $path, array $action, array $mw = []): void { $this->add('GET', $path, $action, $mw); }
    public function post(string $path, array $action, array $mw = []): void { $this->add('POST', $path, $action, $mw); }
    public function put(string $path, array $action, array $mw = []): void { $this->add('PUT', $path, $action, $mw); }
    public function delete(string $path, array $action, array $mw = []): void { $this->add('DELETE', $path, $action, $mw); }

    public function group(array $middleware, callable $routes): void
    {
        $previous = $this->groupMiddleware;
        $this->groupMiddleware = array_merge($previous, $middleware);
        $routes($this);
        $this->groupMiddleware = $previous;
    }

    private function add(string $method, string $path, array $action, array $mw): void
    {
        $regex = '#^' . preg_replace('#\{([a-z_]+)\}#', '(?P<$1>[A-Za-z0-9_-]+)', '/' . trim($path, '/')) . '$#';
        $this->routes[] = [$method, $regex, $action, array_merge($this->groupMiddleware, $mw)];
    }

    /** @return array{0: array, 1: array, 2: array}|null [action, params, middleware] */
    public function match(string $method, string $path): ?array
    {
        $allowed = false;
        foreach ($this->routes as [$m, $regex, $action, $mw]) {
            if (preg_match($regex, $path, $matches)) {
                if ($m !== $method && !($method === 'HEAD' && $m === 'GET')) {
                    $allowed = true;
                    continue;
                }
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                return [$action, $params, $mw];
            }
        }
        if ($allowed) {
            throw new HttpException(405, 'Method not allowed.');
        }
        return null;
    }
}
