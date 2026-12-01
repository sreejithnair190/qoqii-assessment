<?php

declare(strict_types=1);

use App\Http\JsonResponse;
use App\Http\Router;
use App\Http\Request;

return static function (Router $router, ?callable $authFactory = null): void {
    $router->add('GET', '/api/health', static fn (): JsonResponse => new JsonResponse([
        'data' => ['status' => 'ok', 'service' => 'task-manager-api'],
    ]));
    foreach ([
        ['GET', '/api/auth/csrf', 'csrf'],
        ['POST', '/api/auth/register', 'register'],
        ['POST', '/api/auth/login', 'login'],
        ['GET', '/api/auth/me', 'me'],
        ['POST', '/api/auth/logout', 'logout'],
    ] as [$method, $path, $action]) {
        $router->add($method, $path, static function (Request $request) use ($authFactory, $action): JsonResponse {
            if ($authFactory === null) {
                throw new LogicException('Authentication dependencies were not configured.');
            }
            return $authFactory()->$action($request);
        });
    }
};
