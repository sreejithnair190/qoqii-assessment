<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

final class Connection
{
    public static function create(array $config, bool $selectDatabase = true): PDO
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $config['name'])) {
            throw new RuntimeException('Database name must contain only letters, numbers and underscores.');
        }
        if ($config['username'] === '') {
            throw new RuntimeException('Set DB_USERNAME and DB_PASSWORD in backend-php/.env.');
        }
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $config['host'], $config['port']);
        if ($selectDatabase) {
            $dsn .= ';dbname=' . $config['name'];
        }
        $pdo = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION,ONLY_FULL_GROUP_BY,NO_ZERO_DATE,NO_ZERO_IN_DATE'");
        return $pdo;
    }
}
