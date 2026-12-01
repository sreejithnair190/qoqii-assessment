<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class UserRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findByEmail(string $email): ?array
    {
        $query = $this->pdo->prepare('SELECT u.id, u.name, u.email, u.password_hash, r.name AS role
            FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ?');
        $query->execute([$email]);
        return $query->fetch() ?: null;
    }

    public function create(string $name, string $email, string $hash): array
    {
        $query = $this->pdo->prepare("INSERT INTO users (role_id, name, email, password_hash)
            VALUES ((SELECT id FROM roles WHERE name = 'user'), ?, ?, ?)");
        $query->execute([$name, $email, $hash]);
        return ['id' => (int) $this->pdo->lastInsertId(), 'name' => $name, 'email' => $email, 'role' => 'user'];
    }

    public function exists(int $id): bool
    {
        $query = $this->pdo->prepare('SELECT 1 FROM users WHERE id = ?');
        $query->execute([$id]);
        return $query->fetchColumn() !== false;
    }

    public function upgradePasswordHash(int $id, string $previousHash, string $newHash): void
    {
        $query = $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND BINARY password_hash = ?');
        $query->execute([$newHash, $id, $previousHash]);
    }
}
