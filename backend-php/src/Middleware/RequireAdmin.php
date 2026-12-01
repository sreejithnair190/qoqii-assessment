<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Http\HttpException;

final class RequireAdmin
{
    public static function check(array $user): void
    {
        if (($user['role'] ?? '') !== 'admin') {
            throw new HttpException(403, 'FORBIDDEN', 'Administrator access is required.');
        }
    }
}
