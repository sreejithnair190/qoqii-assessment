<?php

declare(strict_types=1);

use App\Database\Connection;
use App\Database\Migrator;

$config = require dirname(__DIR__) . '/bootstrap.php';
// --create-database is explicit: normal migrations need no CREATE DATABASE privilege.
$create = in_array('--create-database', $argv, true);
$pdo = Connection::create($config['database'], !$create);
if ($create) {
    $name = $config['database']['name']; // Validated by Connection before interpolation.
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$name}`");
}
$completed = (new Migrator($pdo, dirname(__DIR__) . '/database/migrations'))->run();
foreach ($completed as $version) {
    echo "Applied {$version}\n";
}
echo $completed === [] ? "Database is up to date.\n" : "Migrations complete.\n";
