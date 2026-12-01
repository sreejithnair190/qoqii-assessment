<?php

declare(strict_types=1);

// Test-server entry point only. Production routing never includes these probes.
use App\Database\Connection;
use App\Http\HttpException;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Http\Router;
use App\Middleware\RequireAdmin;
use App\Middleware\RequireAuthentication;
use App\Policies\TaskPolicy;
use App\Repositories\SessionRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Support\AuthFactory;

$config = require dirname(__DIR__) . '/bootstrap.php';
if (getenv('APP_ENV') !== 'test' || !preg_match('/\Agoqii_auth_test_[a-f0-9]{16}\z/', $config['database']['name'])) {
    http_response_code(404);
    exit;
}
$pdo = Connection::create($config['database']);
$authentication = new RequireAuthentication(new AuthService(
    new UserRepository($pdo), new SessionRepository($pdo), $config['session_lifetime'],
));
$router = new Router();
$register = require dirname(__DIR__) . '/routes/api.php';
$register($router, static fn () => AuthFactory::controller($config));
$router->add('GET', '/api/test/admin', static function (Request $request) use ($authentication): JsonResponse {
    $user = $authentication->user($request);
    RequireAdmin::check($user);
    return new JsonResponse(['data' => $user]);
});
$router->add('GET', '/api/test/task', static function (Request $request) use ($authentication, $pdo): JsonResponse {
    $user = $authentication->user($request);
    $query = $pdo->prepare('SELECT id, user_id, title FROM tasks WHERE id = ?');
    $query->execute([$request->query['id'] ?? 0]);
    $task = $query->fetch();
    if ($task === false) {
        throw new HttpException(404, 'NOT_FOUND', 'Task not found.');
    }
    TaskPolicy::manage($user, $task);
    return new JsonResponse(['data' => $task]);
});
$router->dispatch(Request::capture())->send();
