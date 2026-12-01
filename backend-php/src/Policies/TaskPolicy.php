<?php

declare(strict_types=1);

namespace App\Policies;

use App\Http\HttpException;

final class TaskPolicy
{
    public static function manage(array $user, array $task): void
    {
        if ($user['role'] !== 'admin' && (int) $task['user_id'] !== (int) $user['id']) {
            throw new HttpException(403, 'FORBIDDEN', 'You cannot manage another user\'s task.');
        }
    }

    public static function owner(array $user, array $input, ?int $currentOwner = null): int
    {
        if ($user['role'] !== 'admin') {
            if (array_key_exists('user_id', $input)) {
                throw new HttpException(403, 'FORBIDDEN', 'Only an administrator can change the task owner.');
            }
            return (int) $user['id'];
        }
        if (!array_key_exists('user_id', $input)) {
            return $currentOwner ?? (int) $user['id'];
        }
        if (!is_int($input['user_id']) || $input['user_id'] < 1) {
            throw new HttpException(422, 'VALIDATION_ERROR', 'Please choose a task owner from the list.',
                fields: ['user_id' => 'Choose a task owner from the list.']);
        }
        // TaskService verifies that the chosen user exists.
        return $input['user_id'];
    }
}
