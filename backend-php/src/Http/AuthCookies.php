<?php

declare(strict_types=1);

namespace App\Http;

final class AuthCookies
{
    public const SESSION = 'goqii_session';
    public const CSRF = 'goqii_csrf';

    public function __construct(private readonly bool $secure)
    {
    }

    public function make(string $name, string $value, int $expires): string
    {
        return $name . '=' . rawurlencode($value)
            . '; Path=/api; Expires=' . gmdate('D, d M Y H:i:s', $expires) . ' GMT'
            . '; Max-Age=' . max(0, $expires - time())
            . '; HttpOnly; SameSite=Lax' . ($this->secure ? '; Secure' : '');
    }

    public function clear(string $name): string
    {
        return $this->make($name, '', 1);
    }
}
