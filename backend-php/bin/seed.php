<?php

declare(strict_types=1);

use App\Database\Connection;

$config = require dirname(__DIR__) . '/bootstrap.php';
$seed = require dirname(__DIR__) . '/database/seeds/roles.php';
$seed(Connection::create($config['database']));
echo "Roles seeded.\n";
