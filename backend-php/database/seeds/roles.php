<?php

declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare('INSERT INTO roles (name) VALUES (?) ON DUPLICATE KEY UPDATE name = roles.name');
        foreach (['user', 'admin'] as $role) {
            $statement->execute([$role]);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
};
