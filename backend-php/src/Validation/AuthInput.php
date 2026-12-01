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
                throw new HttpException(403, 'FORBIDDEN', 'Role and ownership fields cannot be submitted.');
            }
        }
        $allowed = $registration ? ['name', 'email', 'password', 'password_confirmation'] : ['email', 'password'];
        $errors = [];
        foreach (array_diff(array_keys($input), $allowed) as $field) {
            $errors[$field] = 'Unknown field.';
        }
        $email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email of at most 254 bytes.';
        }
        if (strlen($password) < ($registration ? 12 : 1) || strlen($password) > 72 || str_contains($password, "\0")) {
            $errors['password'] = $registration ? 'Use 12-72 bytes without null characters.' : 'Enter a valid password.';
        }
        if ($registration && (mb_strlen($name) < 1 || mb_strlen($name) > 100)) {
            $errors['name'] = 'Name must contain 1-100 characters.';
        }
        if ($registration && $password !== ($input['password_confirmation'] ?? null)) {
            $errors['password_confirmation'] = 'Passwords must match.';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'VALIDATION_ERROR', 'Check the submitted fields.', fields: $errors);
        }
        return ['name' => $name, 'email' => $email, 'password' => $password];
    }
}
