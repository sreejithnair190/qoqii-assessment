<?php

declare(strict_types=1);

use App\Support\Environment;

return [
    'environment' => Environment::get('APP_ENV', 'local'),
    'origin' => Environment::get('APP_ORIGIN', 'http://localhost:5173'),
    'key' => Environment::get('APP_KEY', ''),
    'session_lifetime' => Environment::integer('SESSION_LIFETIME_SECONDS', 28800, 1, 604800),
    'cookie_secure' => Environment::get('COOKIE_SECURE', 'false') === 'true',
    'database' => [
        'host' => Environment::get('DB_HOST', '127.0.0.1'),
        'port' => Environment::integer('DB_PORT', 3306, 1, 65535),
        'name' => Environment::get('DB_DATABASE', 'goqii_tasks'),
        'username' => Environment::get('DB_USERNAME', ''),
        'password' => Environment::get('DB_PASSWORD', ''),
    ],
];
