<?php

declare(strict_types=1);

use App\Http\Request;
use App\Http\Router;

require dirname(__DIR__) . '/bootstrap.php';

$router = new Router();
$registerRoutes = require dirname(__DIR__) . '/routes/api.php';
$registerRoutes($router);
$router->dispatch(Request::capture())->send();
