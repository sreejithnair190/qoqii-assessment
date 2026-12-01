<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class TaskRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function list(array $pagination, ?int $owner): array
    {
        $conditions = [];
        $parameters = [];
        if ($owner !== null) {
            $conditions[] = 't.user_id = :owner';
            $parameters['owner'] = $owner;
        }
        if ($pagination['status'] !== null) {
            $conditions[] = 't.status = :status';
            $parameters['status'] = $pagination['status'];
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM tasks t' . $where);
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $select = $owner === null ? 't.*, u.name AS owner_name, u.email AS owner_email' : 't.*';
        $join = $owner === null ? ' JOIN users u ON u.id = t.user_id' : '';
        $query = $this->pdo->prepare('SELECT ' . $select . ' FROM tasks t' . $join . $where
            . ' ORDER BY t.created_at DESC, t.id DESC LIMIT :limit OFFSET :offset');
        foreach ($parameters as $name => $value) {
            $query->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $query->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $query->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $query->execute();
        return ['tasks' => array_map(self::normalize(...), $query->fetchAll()), 'total' => $total];
    }

    public function find(int $id, ?int $owner, bool $lock = false): ?array
    {
        $sql = 'SELECT * FROM tasks WHERE id = ?' . ($owner !== null ? ' AND user_id = ?' : '')
            . ($lock ? ' FOR UPDATE' : '');
        $query = $this->pdo->prepare($sql);
        $query->execute($owner === null ? [$id] : [$id, $owner]);
        $task = $query->fetch();
        return $task === false ? null : self::normalize($task);
    }

    public function exists(int $id): bool
    {
        $query = $this->pdo->prepare('SELECT 1 FROM tasks WHERE id = ?');
        $query->execute([$id]);
        return $query->fetchColumn() !== false;
    }

    public function create(array $data): int
    {
        $query = $this->pdo->prepare('INSERT INTO tasks (user_id, title, description, status, priority, due_date)
            VALUES (:user_id, :title, :description, :status, :priority, :due_date)');
        $query->execute($data);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, ?int $owner, array $data): void
    {
        // Keys come exclusively from TaskInput and the server's ownership policy.
        $assignments = implode(', ', array_map(static fn ($column) => $column . ' = :' . $column, array_keys($data)));
        $query = $this->pdo->prepare('UPDATE tasks SET ' . $assignments . ' WHERE id = :task_id'
            . ($owner !== null ? ' AND user_id = :scoped_owner' : ''));
        $parameters = $data + ['task_id' => $id];
        if ($owner !== null) {
            $parameters['scoped_owner'] = $owner;
        }
        $query->execute($parameters);
    }

    public function delete(int $id, ?int $owner): void
    {
        $query = $this->pdo->prepare('DELETE FROM tasks WHERE id = ?' . ($owner !== null ? ' AND user_id = ?' : ''));
        $query->execute($owner === null ? [$id] : [$id, $owner]);
    }

    private static function normalize(array $task): array
    {
        $task['id'] = (int) $task['id'];
        $task['user_id'] = (int) $task['user_id'];
        return $task;
    }
}
