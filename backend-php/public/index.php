<?php

declare(strict_types=1);

use App\Http\Request;
use App\Http\Router;
use App\Support\AuthFactory;
use App\Support\TaskFactory;

$config = require dirname(__DIR__) . '/bootstrap.php';

$router = new Router();
$registerRoutes = require dirname(__DIR__) . '/routes/api.php';
$registerRoutes($router, static fn () => AuthFactory::controller($config), static fn () => TaskFactory::controller($config));
$router->dispatch(Request::capture())->send();
