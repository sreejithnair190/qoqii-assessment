<?php

declare(strict_types=1);

namespace App\Http;

final class Router
{
    private array $routes = [];

    public function add(string $method, string $path, callable $handler): void
    {
        $this->routes[$path][strtoupper($method)] = $handler;
    }

    public function dispatch(Request $request): JsonResponse
    {
        $methods = str_contains($request->path, '{') ? null : ($this->routes[$request->path] ?? null);
        $parameters = [];
        if ($methods === null) {
            foreach ($this->routes as $path => $handlers) {
                if (!str_contains($path, '{')) {
                    continue;
                }
                $segments = array_map(static function (string $segment): string {
                    if (preg_match('/\A\{([a-z_]+)\}\z/', $segment, $match)) {
                        return '(?P<' . $match[1] . '>[^/]+)';
                    }
                    return preg_quote($segment, '~');
                }, explode('/', $path));
                if (preg_match('~\A' . implode('/', $segments) . '\z~', $request->path, $matches)) {
                    $methods = $handlers;
                    $parameters = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                    break;
                }
            }
        }
        if ($methods === null) {
            throw new HttpException(404, 'NOT_FOUND', 'This page or item could not be found.');
        }
        $handler = $methods[$request->method] ?? null;
        if ($handler === null) {
            throw new HttpException(405, 'METHOD_NOT_ALLOWED', 'This action is not available. Please refresh the page and try again.', [
                'Allow' => implode(', ', array_keys($methods)),
            ]);
        }
        return $handler($request, $parameters);
    }
}
