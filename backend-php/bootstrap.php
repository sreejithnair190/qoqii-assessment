<?php

declare(strict_types=1);

use App\Http\ErrorHandler;
use Dotenv\Dotenv;

require __DIR__ . '/vendor/autoload.php';

date_default_timezone_set('UTC');
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/storage/logs/app.log');
ErrorHandler::register();
Dotenv::createImmutable(__DIR__)->safeLoad();

return require __DIR__ . '/config/app.php';
