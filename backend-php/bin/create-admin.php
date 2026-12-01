<?php

declare(strict_types=1);

use App\Database\Connection;
use App\Support\Console;
use App\Support\PasswordHasher;

$config = require dirname(__DIR__) . '/bootstrap.php';
$interactive = stream_isatty(STDIN);
$email = strtolower(trim($argv[1] ?? ($interactive ? Console::prompt('Email') : '')));
$name = trim($argv[2] ?? ($interactive ? Console::prompt('Name') : ''));
$password = getenv('ADMIN_PASSWORD');
putenv('ADMIN_PASSWORD');
unset($_ENV['ADMIN_PASSWORD'], $_SERVER['ADMIN_PASSWORD']);
if ($password === false && $interactive) {
    $password = Console::password();
    if (!hash_equals($password, Console::password('Confirm password (hidden)'))) {
        fwrite(STDERR, "Passwords do not match.\n");
        exit(1);
    }
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254
    || mb_strlen($name) < 1 || mb_strlen($name) > 100
    || $password === false || mb_strlen($password, 'UTF-8') < 12 || str_contains($password, "\0")) {
    fwrite(STDERR, "Run php bin/create-admin.php to enter email, name and password interactively.\n"
        . "For automation: php bin/create-admin.php <email> <name> with ADMIN_PASSWORD in the environment.\n"
        . "Use a valid email and name (1-100 characters), and a password with at least 12 characters.\n");
    exit(1);
}
$pdo = Connection::create($config['database']);
$statement = $pdo->prepare("INSERT INTO users (role_id, name, email, password_hash)
    VALUES ((SELECT id FROM roles WHERE name = 'admin'), :name, :email, :hash)");
try {
    $statement->execute([
        'name' => $name,
        'email' => $email,
        'hash' => PasswordHasher::hash($password),
    ]);
} catch (PDOException $error) {
    if (($error->errorInfo[1] ?? null) === 1062) {
        fwrite(STDERR, "Email already exists. Existing users are never promoted by this command.\n");
        exit(1);
    }
    throw $error;
} finally {
    unset($password);
}
echo "Admin created.\n";
