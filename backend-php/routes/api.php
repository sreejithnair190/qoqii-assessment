<?php

declare(strict_types=1);

use App\Http\JsonResponse;
use App\Http\Router;

return static function (Router $router): void {
    $router->add('GET', '/api/health', static fn (): JsonResponse => new JsonResponse([
        'data' => ['status' => 'ok', 'service' => 'task-manager-api'],
    ]));
};
