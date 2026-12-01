<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Http\AuthCookies;
use App\Http\Request;
use App\Services\AuthService;

final class RequireAuthentication
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function user(Request $request): array
    {
        return $this->auth->authenticate($request->cookie(AuthCookies::SESSION));
    }
}
