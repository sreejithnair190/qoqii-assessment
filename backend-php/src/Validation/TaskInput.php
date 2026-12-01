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
            throw new HttpException(422, 'VALIDATION_ERROR', 'Please select a task from the task list.',
                fields: ['id' => 'Select a task from the task list.']);
        }
        return $id;
    }

    public static function validate(array $input, bool $creating): array
    {
        $errors = [];
        $data = [];
        foreach (array_diff(array_keys($input), ['title', 'description', 'status', 'priority', 'due_date', 'user_id']) as $field) {
            $errors[$field] = 'This detail is not supported. Please refresh the page and try again.';
        }
        if ($input === [] && !$creating) {
            $errors['task'] = 'Make a change before saving this task.';
        }
        if ($creating || array_key_exists('title', $input)) {
            $title = is_string($input['title'] ?? null) ? trim($input['title']) : '';
            if ($title === '') {
                $errors['title'] = 'Enter a title for your task.';
            } elseif (mb_strlen($title) > 255) {
                $errors['title'] = 'Keep the title within 255 characters.';
            } elseif (str_contains($title, "\0")) {
                $errors['title'] = 'Remove unsupported characters from the title.';
            }
            $data['title'] = $title;
        }
        if (array_key_exists('description', $input)) {
            $description = $input['description'];
            if ($description !== null && !is_string($description)) {
                $errors['description'] = 'Enter a description, or leave it empty.';
            } elseif (is_string($description) && mb_strlen($description) > 10000) {
                $errors['description'] = 'Keep the description within 10,000 characters.';
            } elseif (is_string($description) && str_contains($description, "\0")) {
                $errors['description'] = 'Remove unsupported characters from the description.';
            }
            $data['description'] = $description;
        }
        foreach (['status' => self::STATUSES, 'priority' => ['low', 'medium', 'high']] as $field => $allowed) {
            if (array_key_exists($field, $input)) {
                if (!in_array($input[$field], $allowed, true)) {
                    $errors[$field] = $field === 'status' ? 'Choose To do, In progress, or Done.' : 'Choose Low, Medium, or High.';
                }
                $data[$field] = $input[$field];
            }
        }
        if (array_key_exists('due_date', $input)) {
            $value = $input['due_date'];
            $date = is_string($value) && preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $value)
                ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            if ($value !== null && ($date === false || $date->format('Y-m-d') !== $value)) {
                $errors['due_date'] = 'Choose a valid due date, or leave it empty.';
            }
            $data['due_date'] = $value;
        }
        if ($errors !== []) {
            throw new HttpException(422, 'VALIDATION_ERROR', 'Please check the highlighted fields.', fields: $errors);
        }
        return $creating ? $data + ['description' => null, 'status' => 'todo', 'priority' => 'medium', 'due_date' => null] : $data;
    }
}
