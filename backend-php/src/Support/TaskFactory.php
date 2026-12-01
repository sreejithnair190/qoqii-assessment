<?php

declare(strict_types=1);

namespace App\Support;

use App\Controllers\TaskController;
use App\Database\Connection;
use App\Middleware\RequireAuthentication;
use App\Repositories\AdminRepository;
use App\Repositories\SessionRepository;
use App\Repositories\TaskRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\CsrfService;
use App\Services\TaskService;
use RuntimeException;

final class TaskFactory
{
    public static function controller(array $config): TaskController
    {
        if ($config['environment'] === 'production' && !$config['cookie_secure']) {
            throw new RuntimeException('Production authentication requires secure cookies and HTTPS.');
        }
        $csrf = new CsrfService($config['key'], $config['origin'], $config['environment'] === 'local');
        $pdo = Connection::create($config['database']);
        $users = new UserRepository($pdo);
        $authentication = new RequireAuthentication(new AuthService($users, new SessionRepository($pdo), $config['session_lifetime']));
        return new TaskController(new TaskService($pdo, new TaskRepository($pdo), $users),
            new AdminRepository($pdo), $authentication, $csrf);
    }
}
