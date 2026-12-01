<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\AuthCookies;
use App\Http\HttpException;
use App\Http\Request;
use RuntimeException;

final class CsrfService
{
    public function __construct(private readonly string $key, private readonly string $origin)
    {
        if (strlen($key) < 32) {
            throw new RuntimeException('APP_KEY must contain at least 32 random characters.');
        }
    }

    public function issue(string $sessionToken): array
    {
        $expires = time() + 3600;
        $payload = bin2hex(random_bytes(32)) . '.' . $expires;
        return ['token' => $payload . '.' . $this->signature($payload, $sessionToken), 'expires' => $expires];
    }

    public function verify(Request $request): void
    {
        $token = $request->header('x-csrf-token');
        $cookie = $request->cookie(AuthCookies::CSRF);
        $parts = explode('.', $token);
        $origin = $request->header('origin');
        if (($origin !== '' && $origin !== $this->origin)
            || strlen($token) > 160 || $cookie === '' || !hash_equals($cookie, $token)
            || count($parts) !== 3 || !preg_match('/\A[a-f0-9]{64}\z/', $parts[0])
            || !preg_match('/\A[0-9]{10}\z/', $parts[1]) || (int) $parts[1] <= time()
            || !hash_equals($this->signature($parts[0] . '.' . $parts[1],
                $request->cookie(AuthCookies::SESSION)), $parts[2])) {
            throw new HttpException(403, 'CSRF_FAILED', 'Refresh the CSRF token and try again.');
        }
    }

    private function signature(string $payload, string $sessionToken): string
    {
        return hash_hmac('sha256', 'csrf|' . hash('sha256', $sessionToken) . '|' . $payload, $this->key);
    }
}
