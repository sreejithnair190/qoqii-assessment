<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\HttpException;
use App\Repositories\SessionRepository;
use App\Repositories\UserRepository;
use App\Validation\AuthInput;
use PDOException;

final class AuthService
{
    // Valid bcrypt hash used to verify missing accounts without skipping password work.
    private const DUMMY_HASH = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';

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
            return $this->users->create($data['name'], $data['email'], password_hash($data['password'], PASSWORD_BCRYPT));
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
        $valid = password_verify($data['password'], $user['password_hash'] ?? self::DUMMY_HASH);
        if ($user === null || !$valid) {
            throw new HttpException(401, 'INVALID_CREDENTIALS', 'Invalid email or password.');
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
            throw new HttpException(401, 'UNAUTHENTICATED', 'Login is required.');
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
