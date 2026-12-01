<?php

declare(strict_types=1);

use App\Database\Connection;
use App\Database\Migrator;
use App\Http\AuthCookies;

$config = require dirname(__DIR__) . '/bootstrap.php';
require __DIR__ . '/http-client.php';
$checks = 0;
$server = Connection::create($config['database'], false);
$name = 'goqii_tasks_test_' . bin2hex(random_bytes(8));
$server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$process = null;
$log = tempnam(sys_get_temp_dir(), 'goqii_tasks_');

try {
    $database = $config['database'];
    $database['name'] = $name;
    $pdo = Connection::create($database);
    (new Migrator($pdo, dirname(__DIR__) . '/database/migrations'))->run();
    $seed = require dirname(__DIR__) . '/database/seeds/roles.php';
    $seed($pdo);
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
    if ($socket === false) {
        throw new RuntimeException('Cannot allocate test port.');
    }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $base = 'http://' . $address;
    $environment = getenv();
    $environment['DB_DATABASE'] = $name;
    $environment['APP_ENV'] = 'test';
    $environment['APP_KEY'] = bin2hex(random_bytes(32));
    $environment['APP_ORIGIN'] = 'http://localhost:5173';
    $environment['COOKIE_SECURE'] = 'false';
    // Use the actual application entry point, without test-only routes.
    $process = proc_open([PHP_BINARY, '-S', $address, '-t', 'public', 'router.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes, dirname(__DIR__), $environment);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start test server.');
    }
    fclose($pipes[0]);
    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $probe = @stream_socket_client('tcp://' . $address, $code, $message, 0.1);
        if ($probe !== false) {
            fclose($probe);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    ensure($ready, 'Task test server starts');
    $anonymous = [];
    foreach ([['GET', '/api/tasks'], ['POST', '/api/tasks'], ['GET', '/api/tasks/1'],
        ['PATCH', '/api/tasks/1'], ['DELETE', '/api/tasks/1'], ['GET', '/api/admin/users'],
        ['GET', '/api/admin/task-counts']] as [$method, $path]) {
        ensure(request($anonymous, $method, $path, [])['status'] === 401, 'Authentication required: ' . $method . ' ' . $path);
    }
    $password = 'task-test-password';
    $a = $b = $admin = [];
    $users = [];
    foreach (['a', 'b', 'admin'] as $account) {
        $browser = [];
        request($browser, 'GET', '/api/auth/csrf');
        $registration = request($browser, 'POST', '/api/auth/register', ['name' => strtoupper($account),
            'email' => $account . '@example.test', 'password' => $password, 'password_confirmation' => $password]);
        ensure($registration['status'] === 201, 'Register test account ' . $account);
        $users[$account] = $registration['body']['data'];
        if ($account === 'admin') {
            $pdo->prepare("UPDATE users SET role_id = (SELECT id FROM roles WHERE name = 'admin') WHERE id = ?")
                ->execute([$users[$account]['id']]);
        }
        ensure(request($browser, 'POST', '/api/auth/login', ['email' => $account . '@example.test', 'password' => $password])['status'] === 200, 'Login ' . $account);
        $$account = $browser;
    }
    $empty = request($a, 'GET', '/api/tasks');
    ensure($empty['status'] === 200 && $empty['body']['data'] === [], 'Empty task list');
    ensure($empty['body']['meta'] === ['page' => 1, 'limit' => 20, 'total' => 0, 'total_pages' => 0], 'Empty pagination metadata');
    foreach (['/api/admin/users', '/api/admin/task-counts'] as $path) {
        ensure(request($a, 'GET', $path)['status'] === 403, 'Regular user denied admin endpoint');
    }
    $noCsrf = $a;
    unset($noCsrf['csrf']);
    ensure(request($noCsrf, 'POST', '/api/tasks', ['title' => 'Denied'])['status'] === 403, 'Task creation requires CSRF');
    $creation = request($a, 'POST', '/api/tasks', ['title' => ' First task ']);
    ensure($creation['status'] === 201, 'Create task');
    $task = $creation['body']['data'];
    $id = $task['id'];
    ensure($task['title'] === 'First task' && $task['user_id'] === $users['a']['id'], 'Trim title and assign authenticated owner');
    ensure($task['status'] === 'todo' && $task['priority'] === 'medium' && $task['due_date'] === null && $task['description'] === null, 'Task defaults');
    ensure(in_array('Location: /api/tasks/' . $id, $creation['headers'], true), 'Created task Location');
    ensure(request($a, 'GET', '/api/tasks/' . $id)['body']['data']['id'] === $id, 'Get own task');
    foreach (['GET', 'PATCH', 'DELETE'] as $method) {
        ensure(request($b, $method, '/api/tasks/' . $id, ['title' => 'Attack'])['status'] === 403, 'Cross-user task forbidden: ' . $method);
    }
    ensure(request($b, 'GET', '/api/tasks')['body']['meta']['total'] === 0, 'Other owner tasks never listed');
    ensure(request($b, 'GET', '/api/tasks?user_id=' . $users['a']['id'])['status'] === 422, 'Cannot override list scope through query');
    foreach (['GET', 'PATCH', 'DELETE'] as $method) {
        ensure(request($a, $method, '/api/tasks/999999', ['title' => 'Missing'])['status'] === 404, 'Missing task: ' . $method);
    }
    foreach (['abc', '0', '-1', '999999999999999999999999', '{id}'] as $invalidId) {
        ensure(request($a, 'GET', '/api/tasks/' . $invalidId)['status'] === 422, 'Validate task ID ' . $invalidId);
    }
    ensure(request($a, 'PUT', '/api/tasks/' . $id, [])['status'] === 405, 'Unsupported task method');
    ensure(request($a, 'GET', '/api/test/admin')['status'] === 404, 'Test probes absent from production routes');
    foreach ([['title' => ''], ['title' => '   '], ['title' => str_repeat('x', 256)], ['title' => ['bad']],
        ['title' => 'Task', 'status' => 'invalid'], ['title' => 'Task', 'priority' => 'urgent'],
        ['title' => 'Task', 'description' => str_repeat('x', 10001)], ['title' => 'Task', 'description' => 123],
        ['title' => 'Task', 'due_date' => '2026-02-30'], ['title' => 'Task', 'due_date' => '2026-2-01'],
        ['title' => 'Task', 'due_date' => '0000-01-01'], ['title' => 'Task', 'due_date' => []],
        ['title' => 'Task', 'created_at' => '2020-01-01'], ['title' => 'Task', 'id' => 77]] as $invalid) {
        $result = request($a, 'POST', '/api/tasks', $invalid);
        ensure($result['status'] === 422 && isset($result['body']['error']['fields']), 'Invalid task body returns field errors');
    }
    ensure(request($a, 'POST', '/api/tasks', '{')['status'] === 400, 'Malformed task JSON');
    ensure(request($a, 'POST', '/api/tasks', ['title' => 'Task', 'status' => 'invalid'])['body']['error']['fields']['status']
        === 'Choose To do, In progress, or Done.', 'Status validation uses visible option labels');
    ensure(request($a, 'POST', '/api/tasks', ['title' => 'Task', 'due_date' => '2026-02-30'])['body']['error']['fields']['due_date']
        === 'Choose a valid due date, or leave it empty.', 'Date validation avoids technical formats and null wording');
    ensure(!str_contains(request($a, 'POST', '/api/tasks', '{')['body']['error']['message'], 'JSON'),
        'Malformed requests return a plain-language recovery message');
    ensure(request($a, 'POST', '/api/tasks', '[]')['status'] === 400, 'Array body rejected');
    foreach ([$users['a']['id'], $users['b']['id']] as $owner) {
        ensure(request($a, 'POST', '/api/tasks', ['title' => 'Owner injection', 'user_id' => $owner])['status'] === 403, 'Regular user cannot submit owner on create');
        ensure(request($a, 'PATCH', '/api/tasks/' . $id, ['user_id' => $owner])['status'] === 403, 'Regular user cannot submit owner on update');
    }
    $patch = ['description' => 'Description', 'status' => 'in-progress', 'priority' => 'high', 'due_date' => '2028-02-29'];
    $updated = request($a, 'PATCH', '/api/tasks/' . $id, $patch);
    ensure($updated['status'] === 200 && $updated['body']['data']['due_date'] === '2028-02-29', 'Partial update with valid leap date');
    ensure($updated['body']['data']['title'] === 'First task', 'Patch preserves omitted fields');
    ensure(request($a, 'PATCH', '/api/tasks/' . $id, $patch)['status'] === 200, 'Unchanged update succeeds');
    ensure(request($a, 'PATCH', '/api/tasks/' . $id, '{}')['status'] === 422, 'Empty patch rejected');
    ensure(request($a, 'PATCH', '/api/tasks/' . $id, ['title' => 'Would change', 'status' => 'invalid'])['status'] === 422, 'Invalid patch rejected atomically');
    ensure(request($a, 'GET', '/api/tasks/' . $id)['body']['data']['title'] === 'First task', 'Invalid patch does not alter data');
    ensure(request($noCsrf, 'PATCH', '/api/tasks/' . $id, ['status' => 'done'])['status'] === 403, 'Update requires CSRF');
    ensure(request($noCsrf, 'DELETE', '/api/tasks/' . $id)['status'] === 403, 'Delete requires CSRF');
    $cleared = request($a, 'PATCH', '/api/tasks/' . $id, ['description' => null, 'due_date' => null]);
    ensure($cleared['status'] === 200 && $cleared['body']['data']['description'] === null && $cleared['body']['data']['due_date'] === null, 'Nullable fields can be cleared');
    $injectionTitle = "x'); DROP TABLE tasks; --";
    ensure(request($a, 'POST', '/api/tasks', ['title' => $injectionTitle])['body']['data']['title'] === $injectionTitle, 'SQL-shaped title stored safely');
    request($a, 'POST', '/api/tasks', ['title' => 'Done task', 'status' => 'done']);
    request($b, 'POST', '/api/tasks', ['title' => 'B task']);
    $pdo->exec("UPDATE tasks SET created_at = '2026-01-01 00:00:00'");
    $first = request($a, 'GET', '/api/tasks?page=1&limit=2')['body'];
    $second = request($a, 'GET', '/api/tasks?page=2&limit=2')['body'];
    ensure($first['meta'] === ['page' => 1, 'limit' => 2, 'total' => 3, 'total_pages' => 2], 'Pagination totals scoped to owner');
    ensure(count($first['data']) === 2 && count($second['data']) === 1, 'Task page sizes');
    ensure($first['data'][0]['id'] > $first['data'][1]['id'] && $first['data'][1]['id'] > $second['data'][0]['id'], 'Stable ID tie-break ordering');
    $filtered = request($a, 'GET', '/api/tasks?status=in-progress')['body'];
    ensure($filtered['meta']['total'] === 1 && $filtered['data'][0]['id'] === $id, 'Status filter and count agree');
    ensure(request($a, 'GET', '/api/tasks?page=99')['body']['data'] === [], 'Out-of-range page is empty');
    foreach (['page=0', 'page=-1', 'page=1.5', 'limit=101', 'limit=0', 'page[]=1', 'status[]=todo',
        'status=invalid', 'status=todo%27%20OR%201=1', 'sort=title', 'page=999999999999999999999'] as $query) {
        ensure(request($a, 'GET', '/api/tasks?' . $query)['status'] === 422, 'Invalid query rejected: ' . $query);
    }
    $all = request($admin, 'GET', '/api/tasks')['body'];
    ensure($all['meta']['total'] === 4 && isset($all['data'][0]['owner_name'], $all['data'][0]['owner_email']), 'Admin sees all owners with owner information');
    ensure(!isset($first['data'][0]['owner_email']), 'Regular list excludes admin owner metadata');
    ensure(request($admin, 'GET', '/api/tasks?status=todo')['body']['meta']['total'] === 2, 'Admin global status filter');
    foreach ([0, '1', null, 999999] as $invalidOwner) {
        ensure(request($admin, 'POST', '/api/tasks', ['title' => 'Invalid owner', 'user_id' => $invalidOwner])['status'] === 422, 'Admin owner must be valid existing integer');
    }
    $assigned = request($admin, 'POST', '/api/tasks', ['title' => 'Assigned to B', 'user_id' => $users['b']['id']]);
    ensure($assigned['status'] === 201 && $assigned['body']['data']['user_id'] === $users['b']['id'], 'Admin creates task for another user');
    ensure(request($admin, 'PATCH', '/api/tasks/' . $id, ['status' => 'done'])['status'] === 200, 'Admin updates another owner task');
    ensure(request($admin, 'PATCH', '/api/tasks/' . $id, ['user_id' => $users['b']['id']])['status'] === 200, 'Admin owner-only patch');
    ensure(request($a, 'GET', '/api/tasks/' . $id)['status'] === 403, 'Previous owner loses access after reassignment');
    ensure(request($b, 'GET', '/api/tasks/' . $id)['status'] === 200, 'New owner gains access');
    $picker = request($admin, 'GET', '/api/admin/users?limit=2')['body'];
    ensure(count($picker['data']) === 2 && $picker['meta']['total'] === 3, 'Owner picker pagination');
    ensure(array_keys($picker['data'][0]) === ['id', 'name'], 'Owner picker returns only safe fields');
    $counts = request($admin, 'GET', '/api/admin/task-counts')['body'];
    $byId = array_column($counts['data'], null, 'id');
    ensure($byId[$users['a']['id']]['total_tasks'] === 2, 'Counts reflect reassignment for old owner');
    ensure($byId[$users['b']['id']]['total_tasks'] === 3 && $byId[$users['b']['id']]['done_tasks'] === 1
        && $byId[$users['b']['id']]['todo_tasks'] === 2, 'Counts reflect statuses for new owner');
    ensure($byId[$users['admin']['id']]['total_tasks'] === 0 && $byId[$users['admin']['id']]['todo_tasks'] === 0, 'Zero-task users included with zero counts');
    ensure(request($admin, 'GET', '/api/admin/task-counts?page=2&limit=2')['body']['data'][0]['id'] === $users['admin']['id'], 'Counts paginate users before aggregation');
    ensure(request($admin, 'GET', '/api/admin/users?status=todo')['status'] === 422, 'Admin picker rejects unsupported query');
    ensure(request($admin, 'GET', '/api/admin/task-counts?limit=0')['status'] === 422, 'Admin count pagination validated');
    $deleted = request($admin, 'DELETE', '/api/tasks/' . $id);
    ensure($deleted['status'] === 204 && $deleted['raw'] === '', 'Admin deletes task with empty 204');
    ensure(request($b, 'GET', '/api/tasks/' . $id)['status'] === 404, 'Deleted task no longer exists');
    $own = $assigned['body']['data']['id'];
    ensure(request($b, 'DELETE', '/api/tasks/' . $own)['status'] === 204, 'Regular owner can delete');
    ensure(request($b, 'DELETE', '/api/tasks/' . $own)['status'] === 404, 'Repeated deletion returns 404');
    $pdo->prepare('UPDATE auth_sessions SET expires_at = UTC_TIMESTAMP(6) - INTERVAL 1 SECOND WHERE token_hash = ?')
        ->execute([hash('sha256', $a['cookies'][AuthCookies::SESSION], true)]);
    ensure(request($a, 'GET', '/api/tasks')['status'] === 401, 'Expired session cannot list tasks');
    ensure(request($a, 'POST', '/api/tasks', ['title' => 'Expired'])['status'] === 401, 'Expired session cannot create tasks');
    echo "Task API HTTP and MySQL checks passed ({$checks} assertions).\n";
} finally {
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    $pdo = null;
    $server->exec("DROP DATABASE `{$name}`");
    if (is_string($log) && is_file($log)) {
        unlink($log);
    }
}
