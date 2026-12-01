<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\AuthCookies;
use App\Http\HttpException;
use App\Http\Request;
use RuntimeException;

final class CsrfService
{
    public function __construct(
        private readonly string $key,
        private readonly string $origin,
        private readonly bool $allowLoopbackAliases = false,
    ) {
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
        if (($origin !== '' && !$this->originAllowed($origin))
            || strlen($token) > 160 || $cookie === '' || !hash_equals($cookie, $token)
            || count($parts) !== 3 || !preg_match('/\A[a-f0-9]{64}\z/', $parts[0])
            || !preg_match('/\A[0-9]{10}\z/', $parts[1]) || (int) $parts[1] <= time()
            || !hash_equals($this->signature($parts[0] . '.' . $parts[1],
                $request->cookie(AuthCookies::SESSION)), $parts[2])) {
            throw new HttpException(403, 'CSRF_FAILED', 'Your request could not be verified. Please try again.');
        }
    }

    private function originAllowed(string $origin): bool
    {
        if ($origin === $this->origin) {
            return true;
        }
        if (!$this->allowLoopbackAliases) {
            return false;
        }
        $actual = parse_url($origin);
        $expected = parse_url($this->origin);
        if (!is_array($actual) || !is_array($expected)) {
            return false;
        }
        // Only local development may substitute loopback hostnames. Do not
        // trust the request's Host header or allow a different scheme/port.
        $loopback = ['localhost', '127.0.0.1', '[::1]'];
        foreach ([$actual, $expected] as $parts) {
            if (!in_array($parts['host'] ?? '', $loopback, true)
                || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
                || array_intersect(['user', 'pass', 'path', 'query', 'fragment'], array_keys($parts)) !== []) {
                return false;
            }
        }
        return $actual['scheme'] === $expected['scheme']
            && ($actual['port'] ?? ($actual['scheme'] === 'https' ? 443 : 80))
                === ($expected['port'] ?? ($expected['scheme'] === 'https' ? 443 : 80));
    }

    private function signature(string $payload, string $sessionToken): string
    {
        return hash_hmac('sha256', 'csrf|' . hash('sha256', $sessionToken) . '|' . $payload, $this->key);
    }
}
