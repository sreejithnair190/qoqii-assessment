<?php

declare(strict_types=1);

use App\Database\Connection;
use App\Repositories\SessionRepository;

$config = require dirname(__DIR__) . '/bootstrap.php';
$sessions = new SessionRepository(Connection::create($config['database']));
echo 'Expired sessions removed: ', $sessions->purgeExpired(), PHP_EOL;
