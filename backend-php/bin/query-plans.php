<?php

declare(strict_types=1);

use App\Database\Connection;
use App\Database\Migrator;

$config = require dirname(__DIR__) . '/bootstrap.php';
$server = Connection::create($config['database'], false);
$name = 'goqii_explain_test_' . bin2hex(random_bytes(8));
$server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

try {
    $database = $config['database'];
    $database['name'] = $name;
    $pdo = Connection::create($database);
    (new Migrator($pdo, dirname(__DIR__) . '/database/migrations'))->run();
    $seed = require dirname(__DIR__) . '/database/seeds/roles.php';
    $seed($pdo);
    $pdo->beginTransaction();
    $insert = $pdo->prepare("INSERT INTO users (role_id, name, email, password_hash)
        VALUES ((SELECT id FROM roles WHERE name = 'user'), ?, ?, ?)");
    $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
    for ($i = 1; $i <= 121; $i++) {
        $insert->execute(['Fixture user ' . $i, "fixture{$i}@example.test", $hash]);
    }
    $insert = $pdo->prepare('INSERT INTO tasks (user_id, title, description, status, priority, due_date, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?)');
    for ($i = 0; $i < 12000; $i++) {
        $insert->execute([$i % 120 + 1, 'Fixture task ' . ($i + 1), 'Representative task description.',
            ['todo', 'in-progress', 'done'][intdiv($i, 120) % 3], ['low', 'medium', 'high'][$i % 3],
            '2026-12-15', gmdate('Y-m-d H:i:s', 1767225600 + $i * 60)]);
    }
    $pdo->commit();
    $pdo->query('ANALYZE TABLE users, tasks')->fetchAll();
    $queries = [
        'User tasks by status' => [
            'TaskRepository::list; GET /api/tasks?status=todo&page=1&limit=20 for user 42.',
            "SELECT t.* FROM tasks t WHERE t.user_id = 42 AND t.status = 'todo'
ORDER BY t.created_at DESC, t.id DESC LIMIT 20 OFFSET 0",
            'The owner/status prefix narrows the lookup; the remaining columns support reverse ordered traversal. The unfiltered owner list uses idx_tasks_user_created. Selecting t.* still requires fetching task rows.',
        ],
        'Admin tasks with owner information' => [
            'TaskRepository::list; GET /api/tasks?page=1&limit=20 for an admin.',
            'SELECT t.*, u.name AS owner_name, u.email AS owner_email
FROM tasks t JOIN users u ON u.id = t.user_id
ORDER BY t.created_at DESC, t.id DESC LIMIT 20 OFFSET 0',
            'idx_tasks_created supports global ordering, while users.PRIMARY supports owner lookup. The status-filtered admin variant uses idx_tasks_status_created. The optimizer can choose a different join/order strategy for other data distributions.',
        ],
        'Task counts per user' => [
            'AdminRepository::users with counts; GET /api/admin/task-counts?page=1&limit=20.',
            "SELECT u.id, u.name, COUNT(t.id) AS total_tasks,
SUM(CASE WHEN t.status = 'todo' THEN 1 ELSE 0 END) AS todo_tasks,
SUM(CASE WHEN t.status = 'in-progress' THEN 1 ELSE 0 END) AS in_progress_tasks,
SUM(CASE WHEN t.status = 'done' THEN 1 ELSE 0 END) AS done_tasks
FROM (SELECT id, name FROM users ORDER BY id LIMIT 20 OFFSET 0) u
LEFT JOIN tasks t ON t.user_id = u.id
GROUP BY u.id, u.name ORDER BY u.id",
            'Paginating users before aggregation limits task lookups to 20 owners. The owner/status index covers the task columns used in counting (secondary indexes also contain the primary key). LEFT JOIN preserves users with zero tasks. Materialization, temporary aggregation and sorting of this small user page are expected; they do not mean all users are aggregated first.',
        ],
    ];
    $version = $pdo->query('SELECT VERSION()')->fetchColumn();
    $captured = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i T');
    $output = "# Application queries and measured MySQL plans\n\n"
        . "Captured on {$captured} (Asia/Kolkata), MySQL {$version}, PHP " . PHP_VERSION . ".\n\n"
        . "Fixture: 121 users; 12,000 tasks across 120 owners (100 each), with three statuses and increasing creation timestamps. One user has no tasks. Data and plans are produced in a disposable database; the application database is not modified. These are local synthetic measurements, not production benchmarks.\n\n"
        . "Reproduce from `backend-php`: `php bin/query-plans.php`. This needs temporary database creation/deletion privileges and MySQL 8.0.18+ for EXPLAIN ANALYZE. It rewrites this document with freshly measured plans. Literal values below stand in for the API's bound parameters; application SQL uses native prepared statements. Schema DDL is in `backend-php/database/migrations/001_create_roles.sql` through `004_create_auth_sessions.sql`.\n\n";
    foreach ($queries as $heading => [$source, $sql, $reason]) {
        $plan = $pdo->query('EXPLAIN ' . $sql)->fetchAll();
        $actual = $pdo->query('EXPLAIN ANALYZE ' . $sql)->fetchColumn();
        $output .= "## {$heading}\n\n{$source}\n\n```sql\n{$sql};\n```\n\n"
            . "{$reason}\n\nActual EXPLAIN output:\n\n```json\n"
            . json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n```\n\n"
            . "Actual EXPLAIN ANALYZE output (times are milliseconds):\n\n```text\n{$actual}\n```\n\n";
    }
    // Controlled comparison in the disposable database only. Keep the other
    // owner index in place so the foreign key remains supported.
    $pdo->exec('ALTER TABLE tasks DROP INDEX idx_tasks_user_status_created');
    $pdo->query('ANALYZE TABLE tasks')->fetchAll();
    $baselineSql = $queries['User tasks by status'][1];
    $baseline = $pdo->query('EXPLAIN ANALYZE ' . $baselineSql)->fetchColumn();
    $output .= "## Index comparison and limits\n\n"
        . "For a controlled baseline, the owner/status index was removed only from the disposable database after the measurements above. The same user/status query then produced:\n\n```text\n{$baseline}\n```\n\n"
        . "Compare the actual rows read and filter steps with the indexed plan above. This demonstrates the work avoided by the composite predicate index; small timing differences on warm local data should not be treated as reliable speedup claims. No application index changes were necessary after inspecting these plans.\n\n"
        . "Offset pagination still scans skipped matches as offsets grow. Cursor pagination on (created_at, id) would be a later scaling change. Separate total counts use the same owner/status predicates without the owner join; their cost grows with matching rows. Indexes increase write/storage cost, so no speculative priority/due-date indexes were added. MySQL may scan small tables or choose different indexes as statistics and distributions change.\n";
    $destination = dirname(__DIR__, 2) . '/docs/queries.md';
    if (!is_dir(dirname($destination))) {
        mkdir(dirname($destination), 0775, true);
    }
    if (file_put_contents($destination, $output) === false) {
        throw new RuntimeException('Could not write query-plan evidence.');
    }
    echo "Measured three application queries and an index baseline; wrote docs/queries.md.\n";
} finally {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo = null;
    $server->exec("DROP DATABASE `{$name}`");
}
