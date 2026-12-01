<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class AdminRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function users(array $pagination, bool $withCounts): array
    {
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        // Paginate users before joining tasks so the aggregate covers only this page.
        $page = 'SELECT id, name FROM users ORDER BY id LIMIT :limit OFFSET :offset';
        $sql = $withCounts ? "SELECT u.id, u.name, COUNT(t.id) AS total_tasks,
            SUM(CASE WHEN t.status = 'todo' THEN 1 ELSE 0 END) AS todo_tasks,
            SUM(CASE WHEN t.status = 'in-progress' THEN 1 ELSE 0 END) AS in_progress_tasks,
            SUM(CASE WHEN t.status = 'done' THEN 1 ELSE 0 END) AS done_tasks
            FROM ({$page}) u LEFT JOIN tasks t ON t.user_id = u.id
            GROUP BY u.id, u.name ORDER BY u.id" : $page;
        $query = $this->pdo->prepare($sql);
        $query->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $query->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $query->execute();
        $users = $query->fetchAll();
        foreach ($users as &$user) {
            foreach (['id', 'total_tasks', 'todo_tasks', 'in_progress_tasks', 'done_tasks'] as $field) {
                if (array_key_exists($field, $user)) {
                    $user[$field] = (int) $user[$field];
                }
            }
        }
        return ['users' => $users, 'total' => $total];
    }
}
