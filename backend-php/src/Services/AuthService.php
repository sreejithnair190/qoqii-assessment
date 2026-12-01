<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\HttpException;
use App\Repositories\SessionRepository;
use App\Repositories\UserRepository;
use App\Validation\AuthInput;
use App\Support\PasswordHasher;
use PDOException;

final class AuthService
{
    // A valid Argon2id hash keeps password verification work for missing accounts.
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$NXRQQnhDQXF5bi5hR0ZzQg$lw4mcNuQ5GI43R/yZHosnnyTGQav5iLqS8rNs79YsjU';

    public function __construct(
        private readonly UserRepository $users,
        private readonly SessionRepository $sessions,
        private readonly int $lifetime,
    ) {
    }

    public function register(array $input): array
    {
        $data = AuthInput::validate($input, true);
        try {
            return $this->users->create($data['name'], $data['email'], PasswordHasher::hash($data['password']));
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) === 1062) {
                throw new HttpException(409, 'EMAIL_EXISTS', 'An account with this email already exists.');
            }
            throw $error;
        }
    }

    public function login(array $input, string $previousToken): array
    {
        $data = AuthInput::validate($input, false);
        $user = $this->users->findByEmail($data['email']);
        $valid = PasswordHasher::verify($data['password'], $user['password_hash'] ?? self::DUMMY_HASH);
        if ($user === null || !$valid) {
            throw new HttpException(401, 'INVALID_CREDENTIALS', 'Invalid email or password.');
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_ARGON2ID)) {
            $this->users->upgradePasswordHash((int) $user['id'], $user['password_hash'], PasswordHasher::hash($data['password']));
        }
        $token = bin2hex(random_bytes(32));
        $expires = time() + $this->lifetime;
        $this->sessions->rotate(self::digest($previousToken), self::digest($token), (int) $user['id'], $expires);
        unset($user['password_hash']);
        $user['id'] = (int) $user['id'];
        return ['user' => $user, 'token' => $token, 'expires' => $expires];
    }

    public function authenticate(string $token): array
    {
        $digest = self::digest($token);
        $user = $digest === null ? null : $this->sessions->findUser($digest);
        if ($user === null) {
            throw new HttpException(401, 'UNAUTHENTICATED', 'Please sign in to continue.');
        }
        return $user;
    }

    public function logout(string $token): void
    {
        $hash = self::digest($token);
        if ($hash !== null) {
            $this->sessions->delete($hash);
        }
    }

    private static function digest(string $token): ?string
    {
        return preg_match('/\A[a-f0-9]{64}\z/', $token) === 1 ? hash('sha256', $token, true) : null;
    }
}
