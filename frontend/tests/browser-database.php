<?php

declare(strict_types=1);

use App\Database\Connection;
use App\Database\Migrator;

$root = dirname(__DIR__, 2) . '/backend-php';
$config = require $root . '/bootstrap.php';
$name = $argv[2] ?? '';
if (!preg_match('/\Agoqii_browser_test_[a-f0-9]{16}\z/', $name)) {
    throw new RuntimeException('Browser tests require a generated test database name.');
}
$pdo = Connection::create($config['database'], false);
if (($argv[1] ?? '') === 'drop') {
    $pdo->exec("DROP DATABASE IF EXISTS `{$name}`");
    echo "Browser test database removed.\n";
    exit;
}
if (($argv[1] ?? '') !== 'create') {
    throw new RuntimeException('Use create or drop.');
}
$pdo->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
    $database = $config['database'];
    $database['name'] = $name;
    $pdo = Connection::create($database);
    (new Migrator($pdo, $root . '/database/migrations'))->run();
    $seed = require $root . '/database/seeds/roles.php';
    $seed($pdo);
    $userQuery = $pdo->prepare('INSERT INTO users (role_id, name, email, password_hash)
        VALUES ((SELECT id FROM roles WHERE name = ?), ?, ?, ?)');
    foreach ([['admin', 'Workspace Admin', 'admin'], ['user', 'Alex Morgan', 'member'], ['user', 'Jamie Lee', 'other']] as [$role, $label, $email]) {
        $userQuery->execute([$role, $label, $email . '@example.test', password_hash('Browser-test-password1', PASSWORD_BCRYPT)]);
        if ($email === 'member') {
            $member = (int) $pdo->lastInsertId();
        }
    }
    $taskQuery = $pdo->prepare('INSERT INTO tasks (user_id, title, description, status, priority, due_date) VALUES (?, ?, ?, ?, ?, ?)');
    for ($i = 1; $i <= 12; $i++) {
        $taskQuery->execute([$member, 'Review task ' . $i, 'Details for the next step.',
            ['todo', 'in-progress', 'done'][$i % 3], ['low', 'medium', 'high'][$i % 3], '2026-12-10']);
    }
    echo "Browser test database ready.\n";
} catch (Throwable $error) {
    $pdo->exec("DROP DATABASE `{$name}`");
    throw $error;
}
