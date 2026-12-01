<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use Throwable;

final class SessionRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function rotate(?string $previousHash, string $hash, int $userId, int $expires): void
    {
        $this->pdo->beginTransaction();
        try {
            if ($previousHash !== null) {
                $this->delete($previousHash);
            }
            $query = $this->pdo->prepare('INSERT INTO auth_sessions (token_hash, user_id, expires_at) VALUES (?, ?, ?)');
            $query->execute([$hash, $userId, gmdate('Y-m-d H:i:s', $expires)]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
    }

    public function findUser(string $hash): ?array
    {
        $query = $this->pdo->prepare('SELECT u.id, u.name, u.email, r.name AS role
            FROM auth_sessions s JOIN users u ON u.id = s.user_id JOIN roles r ON r.id = u.role_id
            WHERE s.token_hash = ? AND s.expires_at > UTC_TIMESTAMP(6)');
        $query->execute([$hash]);
        $user = $query->fetch();
        if ($user === false) {
            return null;
        }
        $user['id'] = (int) $user['id'];
        return $user;
    }

    public function delete(string $hash): void
    {
        $query = $this->pdo->prepare('DELETE FROM auth_sessions WHERE token_hash = ?');
        $query->execute([$hash]);
    }

    public function purgeExpired(): int
    {
        return $this->pdo->exec('DELETE FROM auth_sessions WHERE expires_at <= UTC_TIMESTAMP(6)');
    }
}
