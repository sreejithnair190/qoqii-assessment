<?php

declare(strict_types=1);

namespace App\Validation;

use App\Http\HttpException;
use DateTimeImmutable;

final class TaskInput
{
    public const STATUSES = ['todo', 'in-progress', 'done'];

    public static function id(string $value): int
    {
        $id = preg_match('/\A[1-9][0-9]*\z/', $value) ? filter_var($value, FILTER_VALIDATE_INT) : false;
        if ($id === false) {
            throw new HttpException(422, 'VALIDATION_ERROR', 'Invalid task ID.', fields: ['id' => 'Use a positive integer.']);
        }
        return $id;
    }

    public static function validate(array $input, bool $creating): array
    {
        $errors = [];
        $data = [];
        foreach (array_diff(array_keys($input), ['title', 'description', 'status', 'priority', 'due_date', 'user_id']) as $field) {
            $errors[$field] = 'Unknown field.';
        }
        if ($input === [] && !$creating) {
            $errors['task'] = 'Provide at least one field to update.';
        }
        if ($creating || array_key_exists('title', $input)) {
            $title = is_string($input['title'] ?? null) ? trim($input['title']) : '';
            if (mb_strlen($title) < 1 || mb_strlen($title) > 255 || str_contains($title, "\0")) {
                $errors['title'] = 'Title must contain 1-255 characters without null characters.';
            }
            $data['title'] = $title;
        }
        if (array_key_exists('description', $input)) {
            $description = $input['description'];
            if ($description !== null && (!is_string($description) || mb_strlen($description) > 10000
                || str_contains($description, "\0"))) {
                $errors['description'] = 'Description must be text of at most 10,000 characters or null.';
            }
            $data['description'] = $description;
        }
        foreach (['status' => self::STATUSES, 'priority' => ['low', 'medium', 'high']] as $field => $allowed) {
            if (array_key_exists($field, $input)) {
                if (!in_array($input[$field], $allowed, true)) {
                    $errors[$field] = 'Use one of: ' . implode(', ', $allowed) . '.';
                }
                $data[$field] = $input[$field];
            }
        }
        if (array_key_exists('due_date', $input)) {
            $value = $input['due_date'];
            $date = is_string($value) && preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $value)
                ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            if ($value !== null && ($date === false || $date->format('Y-m-d') !== $value)) {
                $errors['due_date'] = 'Use a valid date in YYYY-MM-DD format or null.';
            }
            $data['due_date'] = $value;
        }
        if ($errors !== []) {
            throw new HttpException(422, 'VALIDATION_ERROR', 'Check the submitted fields.', fields: $errors);
        }
        return $creating ? $data + ['description' => null, 'status' => 'todo', 'priority' => 'medium', 'due_date' => null] : $data;
    }
}
