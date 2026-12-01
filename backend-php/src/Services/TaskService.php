<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\HttpException;
use App\Policies\TaskPolicy;
use App\Repositories\TaskRepository;
use App\Repositories\UserRepository;
use App\Validation\Pagination;
use App\Validation\TaskInput;
use PDO;
use PDOException;
use Throwable;

final class TaskService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly TaskRepository $tasks,
        private readonly UserRepository $users,
    ) {
    }

    public function list(array $user, array $query): array
    {
        $pagination = Pagination::fromQuery($query, true);
        $result = $this->tasks->list($pagination, $this->scope($user));
        return ['data' => $result['tasks'], 'meta' => Pagination::meta($pagination, $result['total'])];
    }

    public function show(array $user, int $id): array
    {
        return $this->permitted($user, $id);
    }

    public function create(array $user, array $input): array
    {
        $owner = TaskPolicy::owner($user, $input);
        $data = TaskInput::validate($input, true);
        $this->validateOwner($owner);
        return $this->transaction(function () use ($data, $owner): array {
            $id = $this->tasks->create($data + ['user_id' => $owner]);
            return $this->tasks->find($id, null);
        });
    }

    public function update(array $user, int $id, array $input): array
    {
        return $this->transaction(function () use ($user, $id, $input): array {
            $current = $this->permitted($user, $id, true);
            $owner = TaskPolicy::owner($user, $input, $current['user_id']);
            $data = TaskInput::validate($input, false);
            if (array_key_exists('user_id', $input)) {
                $this->validateOwner($owner);
                $data['user_id'] = $owner;
            }
            $this->tasks->update($id, $this->scope($user), $data);
            // Ownership may have changed; only the verified admin can make that change.
            return $this->tasks->find($id, null);
        });
    }

    public function delete(array $user, int $id): void
    {
        $this->transaction(function () use ($user, $id): void {
            $this->permitted($user, $id, true);
            $this->tasks->delete($id, $this->scope($user));
        });
    }

    private function permitted(array $user, int $id, bool $lock = false): array
    {
        $task = $this->tasks->find($id, $this->scope($user), $lock);
        if ($task === null) {
            if ($this->tasks->exists($id)) {
                throw new HttpException(403, 'FORBIDDEN', 'You cannot manage another user\'s task.');
            }
            throw new HttpException(404, 'NOT_FOUND', 'This task could not be found. It may have been deleted.');
        }
        TaskPolicy::manage($user, $task);
        return $task;
    }

    private function validateOwner(int $owner): void
    {
        if (!$this->users->exists($owner)) {
            throw new HttpException(422, 'VALIDATION_ERROR', 'Please choose a task owner from the list.',
                fields: ['user_id' => 'This owner is no longer available. Choose another person.']);
        }
    }

    private function scope(array $user): ?int
    {
        return $user['role'] === 'admin' ? null : (int) $user['id'];
    }

    private function transaction(callable $operation): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $operation();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            if ($error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1452) {
                throw new HttpException(422, 'VALIDATION_ERROR', 'Please choose a task owner from the list.',
                    fields: ['user_id' => 'This owner is no longer available. Choose another person.']);
            }
            throw $error;
        }
    }
}
