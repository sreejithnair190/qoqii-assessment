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
        $methods = $this->routes[$request->path] ?? null;
        if ($methods === null) {
            throw new HttpException(404, 'NOT_FOUND', 'Resource not found.');
        }
        $handler = $methods[$request->method] ?? null;
        if ($handler === null) {
            throw new HttpException(405, 'METHOD_NOT_ALLOWED', 'Method not allowed.', [
                'Allow' => implode(', ', array_keys($methods)),
            ]);
        }
        return $handler($request);
    }
}
