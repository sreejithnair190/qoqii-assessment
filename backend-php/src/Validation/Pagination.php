<?php

declare(strict_types=1);

namespace App\Validation;

use App\Http\HttpException;

final class Pagination
{
    public static function fromQuery(array $query, bool $allowStatus = false): array
    {
        $allowed = $allowStatus ? ['page', 'limit', 'status'] : ['page', 'limit'];
        $errors = [];
        foreach (array_diff(array_keys($query), $allowed) as $field) {
            $errors[$field] = 'This filter is not available. Please reset the filters and try again.';
        }
        $values = [];
        foreach (['page' => [1, 1000000], 'limit' => [20, 100]] as $field => [$default, $max]) {
            $raw = $query[$field] ?? (string) $default;
            $value = is_string($raw) && preg_match('/\A[1-9][0-9]*\z/', $raw)
                ? filter_var($raw, FILTER_VALIDATE_INT) : false;
            if ($value === false || $value > $max) {
                $errors[$field] = $field === 'page' ? 'Choose a page between 1 and 1,000,000.' : 'Show between 1 and 100 items per page.';
            } else {
                $values[$field] = $value;
            }
        }
        $status = $query['status'] ?? null;
        if ($allowStatus && $status !== null && !in_array($status, TaskInput::STATUSES, true)) {
            $errors['status'] = 'Choose To do, In progress, or Done.';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'VALIDATION_ERROR', 'Please reset the list filters and try again.', fields: $errors);
        }
        return $values + ['offset' => ($values['page'] - 1) * $values['limit'], 'status' => $status];
    }

    public static function meta(array $pagination, int $total): array
    {
        return ['page' => $pagination['page'], 'limit' => $pagination['limit'],
            'total' => $total, 'total_pages' => (int) ceil($total / $pagination['limit'])];
    }
}
