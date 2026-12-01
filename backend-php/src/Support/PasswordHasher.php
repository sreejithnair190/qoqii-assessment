<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class PasswordHasher
{
    public static function hash(string $password): string
    {
        if (!in_array('argon2id', password_algos(), true)) {
            throw new RuntimeException('This PHP installation needs Argon2id password hashing support.');
        }
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    public static function verify(string $password, string $hash): bool
    {
        $valid = password_verify($password, $hash);
        // Legacy bcrypt accounts were limited to 72 bytes. Never authenticate
        // a different, longer password by silently discarding its suffix.
        if (password_get_info($hash)['algoName'] === 'bcrypt' && strlen($password) > 72) {
            return false;
        }
        return $valid;
    }
}
