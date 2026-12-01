<?php

declare(strict_types=1);

namespace App\Support;

use App\Controllers\AuthController;
use App\Database\Connection;
use App\Http\AuthCookies;
use App\Middleware\RequireAuthentication;
use App\Repositories\SessionRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\CsrfService;

final class AuthFactory
{
    public static function controller(array $config): AuthController
    {
        if ($config['environment'] === 'production' && !$config['cookie_secure']) {
            throw new \RuntimeException('Production authentication requires secure cookies and HTTPS.');
        }
        $csrf = new CsrfService($config['key'], $config['origin'], $config['environment'] === 'local');
        $pdo = Connection::create($config['database']);
        $auth = new AuthService(new UserRepository($pdo), new SessionRepository($pdo), $config['session_lifetime']);
        return new AuthController(
            $auth,
            $csrf,
            new AuthCookies($config['cookie_secure']),
            new RequireAuthentication($auth),
        );
    }
}
