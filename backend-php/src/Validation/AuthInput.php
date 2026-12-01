<?php

declare(strict_types=1);

namespace App\Validation;

use App\Http\HttpException;

final class AuthInput
{
    public static function validate(array $input, bool $registration): array
    {
        foreach (['role', 'role_id', 'user_id'] as $forbidden) {
            if (array_key_exists($forbidden, $input)) {
                throw new HttpException(403, 'FORBIDDEN', 'You do not have permission to change account access.');
            }
        }
        $allowed = $registration ? ['name', 'email', 'password', 'password_confirmation'] : ['email', 'password'];
        $errors = [];
        foreach (array_diff(array_keys($input), $allowed) as $field) {
            $errors[$field] = 'This detail is not supported. Please refresh the page and try again.';
        }
        $email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($password === '') {
            $errors['password'] = 'Enter your password.';
        } elseif ($registration && mb_strlen($password, 'UTF-8') < 12) {
            $errors['password'] = 'Use at least 12 characters.';
        } elseif (str_contains($password, "\0")) {
            $errors['password'] = 'Please choose a different password.';
        }
        if ($registration && (mb_strlen($name) < 1 || mb_strlen($name) > 100)) {
            $errors['name'] = $name === '' ? 'Enter your full name.' : 'Keep your name within 100 characters.';
        }
        if ($registration && $password !== ($input['password_confirmation'] ?? null)) {
            $errors['password_confirmation'] = 'Passwords do not match.';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'VALIDATION_ERROR', 'Please check the highlighted fields.', fields: $errors);
        }
        return ['name' => $name, 'email' => $email, 'password' => $password];
    }
}
