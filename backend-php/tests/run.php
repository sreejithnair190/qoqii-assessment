<?php

declare(strict_types=1);

use App\Http\HttpException;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Http\Router;

require dirname(__DIR__) . '/bootstrap.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectHttp(callable $action, int $status): void
{
    try {
        $action();
    } catch (HttpException $error) {
        check($error->status === $status, 'Unexpected HTTP status');
        return;
    }
    throw new RuntimeException('Expected HTTP error ' . $status);
}

$router = new Router();
$register = require dirname(__DIR__) . '/routes/api.php';
$register($router);
check($router->dispatch(new Request('GET', '/api/health'))->body['data']['status'] === 'ok', 'Health route');
expectHttp(fn () => $router->dispatch(new Request('GET', '/missing')), 404);
expectHttp(fn () => $router->dispatch(new Request('POST', '/api/health')), 405);
try {
    $router->dispatch(new Request('DELETE', '/api/health'));
} catch (HttpException $error) {
    check($error->headers['Allow'] === 'GET', 'Allow header');
}
check((new Request('POST', '/', '{"title":"Task"}', 'application/json; charset=utf-8'))->json()['title'] === 'Task', 'JSON object');
expectHttp(fn () => (new Request('POST', '/', '{', 'application/json'))->json(), 400);
expectHttp(fn () => (new Request('POST', '/', '[]', 'application/json'))->json(), 400);
expectHttp(fn () => (new Request('POST', '/', 'null', 'application/json'))->json(), 400);
expectHttp(fn () => (new Request('POST', '/', '{}', 'text/plain'))->json(), 415);
$dynamic = new Router();
$dynamic->add('GET', '/items/{id}', static fn (Request $request, array $parameters): JsonResponse => new JsonResponse($parameters));
$dynamic->add('GET', '/items/special', static fn (): JsonResponse => new JsonResponse(['special' => true]));
check($dynamic->dispatch(new Request('GET', '/items/42'))->body['id'] === '42', 'Dynamic route parameters');
check($dynamic->dispatch(new Request('GET', '/items/special'))->body['special'] === true, 'Exact route takes precedence');
check($dynamic->dispatch(new Request('GET', '/items/{id}'))->body['id'] === '{id}', 'Literal placeholder path remains a parameter');
expectHttp(fn () => $dynamic->dispatch(new Request('POST', '/items/42')), 405);
expectHttp(fn () => $dynamic->dispatch(new Request('GET', '/items/42/extra')), 404);
ob_start();
(new JsonResponse(['ignored' => true], 204))->send();
check(ob_get_clean() === '', '204 must have an empty body');
echo "HTTP routing, JSON validation and response checks passed.\n";
