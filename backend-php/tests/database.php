<?php

declare(strict_types=1);

use App\Database\Connection;
use App\Database\Migrator;

$config = require dirname(__DIR__) . '/bootstrap.php';
$server = Connection::create($config['database'], false);
// Only this newly generated database is ever removed. Never reuse DB_DATABASE.
$testName = 'goqii_test_' . bin2hex(random_bytes(8));
$server->exec("CREATE DATABASE `{$testName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

function verify(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function rejects(PDO $pdo, string $sql, array $parameters, int $mysqlCode): void
{
    try {
        $pdo->prepare($sql)->execute($parameters);
    } catch (PDOException $error) {
        verify(($error->errorInfo[1] ?? null) === $mysqlCode, 'Unexpected database error');
        return;
    }
    throw new RuntimeException('Expected constraint rejection');
}

try {
    $testConfig = $config['database'];
    $testConfig['name'] = $testName;
    $pdo = Connection::create($testConfig);
    $migrator = new Migrator($pdo, dirname(__DIR__) . '/database/migrations');
    verify(count($migrator->run()) === 4, 'All four migrations must apply');
    verify($migrator->run() === [], 'Migrations must be repeatable');
    $firstVersion = '001_create_roles.sql';
    $checksum = $pdo->query("SELECT checksum FROM schema_migrations ORDER BY version LIMIT 1")->fetchColumn();
    $pdo->prepare('UPDATE schema_migrations SET checksum = ? WHERE version = ?')
        ->execute([str_repeat('0', 64), $firstVersion]);
    $rejectedChange = false;
    try {
        $migrator->run();
    } catch (RuntimeException $error) {
        $rejectedChange = str_contains($error->getMessage(), 'Applied migration was modified');
    }
    verify($rejectedChange, 'Changed applied migrations must be rejected');
    $pdo->prepare('UPDATE schema_migrations SET checksum = ? WHERE version = ?')
        ->execute([$checksum, $firstVersion]);
    verify($migrator->run() === [], 'Migration lock must be released after failure');
    $seed = require dirname(__DIR__) . '/database/seeds/roles.php';
    $seed($pdo);
    $seed($pdo);
    verify((int) $pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn() === 2, 'Role seed must be repeatable');
    $role = (int) $pdo->query("SELECT id FROM roles WHERE name = 'user'")->fetchColumn();
    $hash = password_hash('test-password-only', PASSWORD_BCRYPT);
    verify(password_verify('test-password-only', $hash), 'Password hashing');
    $insertUser = 'INSERT INTO users (role_id, name, email, password_hash) VALUES (?, ?, ?, ?)';
    $pdo->prepare($insertUser)->execute([$role, 'Test User', 'user@example.test', $hash]);
    $userId = (int) $pdo->lastInsertId();
    rejects($pdo, $insertUser, [$role, 'Duplicate', 'USER@example.test', $hash], 1062);
    rejects($pdo, $insertUser, [255, 'Invalid Role', 'invalid@example.test', $hash], 1452);
    $pdo->prepare('INSERT INTO tasks (user_id, title) VALUES (?, ?)')->execute([$userId, 'Test task']);
    $task = $pdo->query('SELECT * FROM tasks')->fetch();
    verify($task['status'] === 'todo' && $task['priority'] === 'medium', 'Task defaults');
    verify($task['due_date'] === null, 'Optional due date');
    rejects($pdo, 'INSERT INTO tasks (user_id, title) VALUES (?, ?)', [999999, 'Invalid owner'], 1452);
    rejects($pdo, 'INSERT INTO tasks (user_id, title, status) VALUES (?, ?, ?)', [$userId, 'Invalid status', 'invalid'], 1265);
    rejects($pdo, 'DELETE FROM roles WHERE id = ?', [$role], 1451);
    $pdo->prepare('INSERT INTO auth_sessions (token_hash, user_id, expires_at) VALUES (?, ?, ?)')
        ->execute([hash('sha256', random_bytes(32), true), $userId, '2030-01-01 00:00:00']);
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
    verify((int) $pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn() === 0, 'Task cascade');
    verify((int) $pdo->query('SELECT COUNT(*) FROM auth_sessions')->fetchColumn() === 0, 'Session cascade');

    // Exercise the real admin CLI without putting the password in command arguments.
    $environment = getenv();
    $environment['DB_DATABASE'] = $testName;
    $environment['ADMIN_PASSWORD'] = bin2hex(random_bytes(128));
    $process = proc_open(
        [PHP_BINARY, dirname(__DIR__) . '/bin/create-admin.php', 'admin@example.test', 'Test Admin'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__),
        $environment,
    );
    verify(is_resource($process), 'Admin CLI must start');
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    verify(proc_close($process) === 0 && trim($output) === 'Admin created.' && $errors === '', 'Admin CLI must succeed');
    $admin = $pdo->query("SELECT u.password_hash, r.name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = 'admin@example.test'")->fetch();
    verify($admin['name'] === 'admin' && password_verify($environment['ADMIN_PASSWORD'], $admin['password_hash']), 'Admin role and hashed password');
    verify(password_get_info($admin['password_hash'])['algoName'] === 'argon2id', 'Admin CLI supports long passwords without truncation');
    unset($environment['ADMIN_PASSWORD']);
    echo "Fresh migrations, repeatability, constraints, defaults, cascades and admin CLI checks passed.\n";
} finally {
    $pdo = null;
    $server->exec("DROP DATABASE `{$testName}`");
}
