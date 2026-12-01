<?php

declare(strict_types=1);

use App\Database\Connection;
use App\Database\Migrator;
use App\Http\AuthCookies;
use App\Http\HttpException;
use App\Policies\TaskPolicy;
use App\Repositories\SessionRepository;

$config = require dirname(__DIR__) . '/bootstrap.php';
$server = Connection::create($config['database'], false);
$name = 'goqii_auth_test_' . bin2hex(random_bytes(8));
$server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$process = null;
$log = tempnam(sys_get_temp_dir(), 'goqii_auth_');
$checks = 0;

require __DIR__ . '/http-client.php';

try {
    $database = $config['database'];
    $database['name'] = $name;
    $pdo = Connection::create($database);
    (new Migrator($pdo, dirname(__DIR__) . '/database/migrations'))->run();
    $seed = require dirname(__DIR__) . '/database/seeds/roles.php';
    $seed($pdo);
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
    if ($socket === false) {
        throw new RuntimeException('Cannot allocate a test port.');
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
    $process = proc_open(
        [PHP_BINARY, '-S', $address, '-t', 'public', 'tests/auth-router.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes, dirname(__DIR__), $environment,
    );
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
    ensure($ready, 'Test server must start');
    $a = $b = $admin = [];
    ensure(request($a, 'GET', '/api/auth/me')['status'] === 401, 'Anonymous current-user request');
    ensure(request($a, 'GET', '/api/test/admin')['status'] === 401, 'Anonymous admin request');
    ensure(request($a, 'POST', '/api/auth/register', [])['status'] === 403, 'Registration requires CSRF');
    ensure(request($a, 'POST', '/api/auth/login', [])['status'] === 403, 'Login requires CSRF');
    $bootstrap = request($a, 'GET', '/api/auth/csrf');
    ensure($bootstrap['status'] === 200, 'CSRF bootstrap');
    $payload = ['name' => ' User A ', 'email' => ' A@example.test ', 'password' => 'test-password-123',
        'password_confirmation' => 'test-password-123'];
    $invalid = request($a, 'POST', '/api/auth/register', $payload + ['role_id' => 2]);
    ensure($invalid['status'] === 403, 'Public registration cannot assign roles');
    ensure(request($a, 'POST', '/api/auth/register', $payload + ['user_id' => 1])['status'] === 403, 'Registration rejects ownership');
    ensure(request($a, 'POST', '/api/auth/register', $payload + ['extra' => 'value'])['status'] === 422, 'Unknown registration fields');
    $bad = $payload;
    $bad['password_confirmation'] = 'mismatch';
    ensure(isset(request($a, 'POST', '/api/auth/register', $bad)['body']['error']['fields']['password_confirmation']), 'Field validation errors');
    $bad['password'] = ['invalid'];
    ensure(request($a, 'POST', '/api/auth/register', $bad)['status'] === 422, 'Non-string passwords');
    ensure(request($a, 'POST', '/api/auth/register', '{')['status'] === 400, 'Malformed JSON');
    $wrongOrigin = request($a, 'POST', '/api/auth/register', $payload, ['Origin' => 'https://attacker.test']);
    ensure($wrongOrigin['status'] === 403, 'Cross-origin registration rejected');
    $forged = $a;
    $forged['csrf'] = str_repeat('0', 64) . '.' . (time() + 3600) . '.' . str_repeat('0', 64);
    $forged['cookies'][AuthCookies::CSRF] = $forged['csrf'];
    ensure(request($forged, 'POST', '/api/auth/register', $payload)['status'] === 403, 'Matching forged cookie and header rejected');
    $registered = request($a, 'POST', '/api/auth/register', $payload, ['Origin' => 'http://localhost:5173']);
    ensure($registered['status'] === 201 && $registered['body']['data']['role'] === 'user', 'Registration creates regular user');
    $userA = $registered['body']['data'];
    ensure($userA['name'] === 'User A' && $userA['email'] === 'a@example.test', 'Registration normalizes name/email');
    ensure(!isset($userA['password_hash']) && !isset($a['cookies'][AuthCookies::SESSION]), 'Registration exposes no password or session');
    $stored = $pdo->query('SELECT password_hash FROM users')->fetchColumn();
    ensure(password_verify($payload['password'], $stored) && $stored !== $payload['password'], 'Password securely hashed');
    ensure(request($a, 'POST', '/api/auth/register', $payload)['status'] === 409, 'Duplicate email conflict');
    $login = ['email' => 'a@example.test', 'password' => 'wrong-password'];
    $wrong = request($a, 'POST', '/api/auth/login', $login);
    $missing = request($a, 'POST', '/api/auth/login', ['email' => 'missing@example.test', 'password' => 'wrong-password']);
    ensure($wrong['status'] === 401 && $wrong['body'] === $missing['body'], 'Generic credentials error');
    $login['password'] = $payload['password'];
    $oldCsrf = $a['csrf'];
    $loggedIn = request($a, 'POST', '/api/auth/login', $login);
    ensure($loggedIn['status'] === 200 && $loggedIn['body']['data']['user']['id'] === $userA['id'], 'Successful login');
    ensure($oldCsrf !== $a['csrf'], 'Login rotates CSRF token');
    ensure(!str_contains($loggedIn['raw'], 'password_hash') && !str_contains($loggedIn['raw'], $a['cookies'][AuthCookies::SESSION]), 'Session token stays in cookie');
    $cookieHeaders = array_values(array_filter($loggedIn['headers'], static fn ($h) => str_starts_with(strtolower($h), 'set-cookie:')));
    ensure(count($cookieHeaders) === 2, 'Both cookies sent separately');
    foreach ($cookieHeaders as $header) {
        ensure(str_contains($header, 'HttpOnly') && str_contains($header, 'SameSite=Lax') && str_contains($header, 'Path=/api'), 'Cookie safety attributes');
    }
    $hashes = $pdo->query('SELECT token_hash FROM auth_sessions')->fetchAll(PDO::FETCH_COLUMN);
    ensure(count($hashes) === 1 && hash_equals($hashes[0], hash('sha256', $a['cookies'][AuthCookies::SESSION], true)), 'Only session digest stored');
    ensure(request($a, 'GET', '/api/auth/me')['body']['data']['id'] === $userA['id'], 'Current-user lookup');
    ensure(request($a, 'GET', '/api/test/admin')['status'] === 403, 'Regular user cannot access admin handler');
    $stale = $a;
    $stale['csrf'] = $oldCsrf;
    $stale['cookies'][AuthCookies::CSRF] = $oldCsrf;
    ensure(request($stale, 'POST', '/api/auth/logout', [])['status'] === 403, 'Pre-login CSRF cannot authorize logged-in request');
    $beforeRotation = $a;
    ensure(request($a, 'POST', '/api/auth/login', $login)['status'] === 200, 'Second login');
    ensure($beforeRotation['cookies'][AuthCookies::SESSION] !== $a['cookies'][AuthCookies::SESSION], 'Login rotates session token');
    ensure(request($beforeRotation, 'GET', '/api/auth/me')['status'] === 401, 'Previous session revoked');

    request($b, 'GET', '/api/auth/csrf');
    $other = $payload;
    $other['email'] = 'b@example.test';
    $userB = request($b, 'POST', '/api/auth/register', $other)['body']['data'];
    ensure(request($b, 'POST', '/api/auth/login', ['email' => $other['email'], 'password' => $other['password']])['status'] === 200, 'Second user login');
    $crossSession = $b;
    $crossSession['csrf'] = $a['csrf'];
    $crossSession['cookies'][AuthCookies::CSRF] = $a['csrf'];
    ensure(request($crossSession, 'POST', '/api/auth/logout', [])['status'] === 403, 'CSRF token bound to another session rejected');
    $expiredCsrf = $b;
    $expiredPayload = bin2hex(random_bytes(32)) . '.' . (time() - 1);
    $expiredCsrf['csrf'] = $expiredPayload . '.' . hash_hmac('sha256',
        'csrf|' . hash('sha256', $b['cookies'][AuthCookies::SESSION]) . '|' . $expiredPayload, $environment['APP_KEY']);
    $expiredCsrf['cookies'][AuthCookies::CSRF] = $expiredCsrf['csrf'];
    ensure(request($expiredCsrf, 'POST', '/api/auth/logout', [])['status'] === 403, 'Expired correctly signed CSRF token rejected');
    $pdo->prepare('INSERT INTO tasks (user_id, title) VALUES (?, ?)')->execute([$userA['id'], 'Private task']);
    $taskId = $pdo->lastInsertId();
    ensure(request($a, 'GET', '/api/test/task?id=' . $taskId)['status'] === 200, 'Owner can access task');
    ensure(request($b, 'GET', '/api/test/task?id=' . $taskId)['status'] === 403, 'Other user cannot access task');
    ensure(request($b, 'GET', '/api/test/task?id=999999')['status'] === 404, 'Missing task distinguished from forbidden task');
    $role = $pdo->query("SELECT id FROM roles WHERE name = 'admin'")->fetchColumn();
    $pdo->prepare('INSERT INTO users (role_id, name, email, password_hash) VALUES (?, ?, ?, ?)')
        ->execute([$role, 'Admin', 'admin@example.test', password_hash($payload['password'], PASSWORD_BCRYPT)]);
    request($admin, 'GET', '/api/auth/csrf');
    ensure(request($admin, 'POST', '/api/auth/login', ['email' => 'admin@example.test', 'password' => $payload['password']])['status'] === 200, 'Admin login');
    ensure(request($admin, 'GET', '/api/test/admin')['status'] === 200, 'Admin handler allowed');
    ensure(request($admin, 'GET', '/api/test/task?id=' . $taskId)['status'] === 200, 'Admin can access another owner task');
    ensure(TaskPolicy::owner($userA, []) === $userA['id'], 'Regular owner derived from session');
    try {
        TaskPolicy::owner($userA, ['user_id' => $userB['id']]);
        ensure(false, 'Regular user cannot change task owner');
    } catch (HttpException $error) {
        ensure($error->status === 403, 'Owner change forbidden');
    }
    ensure(TaskPolicy::owner(['id' => 100, 'role' => 'admin'], ['user_id' => $userB['id']]) === $userB['id'], 'Admin owner assignment');
    $copy = $a;
    unset($copy['csrf']);
    ensure(request($copy, 'POST', '/api/auth/logout', [])['status'] === 403, 'Logout requires CSRF');
    $beforeLogout = $a;
    $logout = request($a, 'POST', '/api/auth/logout', []);
    ensure($logout['status'] === 204 && $logout['raw'] === '', 'Logout empty response');
    ensure(!isset($a['cookies'][AuthCookies::SESSION]) && !isset($a['cookies'][AuthCookies::CSRF]), 'Logout clears both cookies');
    ensure(request($a, 'GET', '/api/auth/me')['status'] === 401, 'Logged-out browser denied');
    ensure(request($beforeLogout, 'GET', '/api/auth/me')['status'] === 401, 'Captured token cannot be replayed after logout');
    $oldSession = $beforeRotation;
    ensure(request($oldSession, 'GET', '/api/auth/me')['status'] === 401, 'Revoked token remains invalid');
    $pdo->prepare('UPDATE auth_sessions SET expires_at = UTC_TIMESTAMP(6) - INTERVAL 1 SECOND WHERE token_hash = ?')
        ->execute([hash('sha256', $b['cookies'][AuthCookies::SESSION], true)]);
    ensure(request($b, 'GET', '/api/auth/me')['status'] === 401, 'Expired sessions denied before cleanup');
    $repository = new SessionRepository($pdo);
    ensure($repository->purgeExpired() === 1, 'Expired session cleanup');
    ensure(request($admin, 'GET', '/api/auth/me')['status'] === 200, 'Cleanup retains valid sessions');
    $regularRole = $pdo->query("SELECT id FROM roles WHERE name = 'user'")->fetchColumn();
    $pdo->prepare('UPDATE users SET role_id = ? WHERE email = ?')->execute([$regularRole, 'admin@example.test']);
    ensure(request($admin, 'GET', '/api/test/admin')['status'] === 403, 'Role changes take effect on existing sessions');
    $invalidCookie = ['cookies' => [AuthCookies::SESSION => 'bad-token']];
    ensure(request($invalidCookie, 'GET', '/api/auth/me')['status'] === 401, 'Malformed token denied');
    request($b, 'GET', '/api/auth/csrf');
    ensure(request($b, 'POST', '/api/auth/login', ['email' => $other['email'], 'password' => $other['password']])['status'] === 200, 'Expired browser can bootstrap and log in again');

    $passwordBrowser = [];
    request($passwordBrowser, 'GET', '/api/auth/csrf');
    foreach (['short', str_repeat('a', 11), str_repeat('🙂', 3)] as $shortPassword) {
        $invalidPassword = $payload;
        $invalidPassword['email'] = 'short@example.test';
        $invalidPassword['password'] = $invalidPassword['password_confirmation'] = $shortPassword;
        $result = request($passwordBrowser, 'POST', '/api/auth/register', $invalidPassword);
        ensure($result['status'] === 422 && $result['body']['error']['fields']['password'] === 'Use at least 12 characters.',
            'Registration counts characters and explains its minimum');
    }
    foreach (['exact' => str_repeat('x', 12), 'unicode' => str_repeat('🙂', 12),
        'long' => str_repeat('prefix', 12) . str_repeat('long-password-', 40)] as $label => $testPassword) {
        $registration = $payload;
        $registration['email'] = $label . '@example.test';
        $registration['password'] = $registration['password_confirmation'] = $testPassword;
        $result = request($passwordBrowser, 'POST', '/api/auth/register', $registration);
        ensure($result['status'] === 201, 'Register ' . $label . ' password without maximum restriction');
        $query = $pdo->prepare('SELECT password_hash FROM users WHERE email = ?');
        $query->execute([$registration['email']]);
        $testHash = $query->fetchColumn();
        ensure(password_get_info($testHash)['algoName'] === 'argon2id' && password_verify($testPassword, $testHash),
            'Store full ' . $label . ' password using Argon2id');
        $credentials = ['email' => $registration['email'], 'password' => $testPassword];
        ensure(request($passwordBrowser, 'POST', '/api/auth/login', $credentials)['status'] === 200,
            'Login with full ' . $label . ' password');
        $credentials['password'] .= 'different-suffix';
        ensure(request($passwordBrowser, 'POST', '/api/auth/login', $credentials)['status'] === 401,
            'Verify entire password, including characters after the old maximum');
    }
    // Existing short bcrypt passwords remain usable; registration policy must
    // not lock out earlier accounts. Successful login upgrades their hashes.
    $legacyHash = password_hash('a', PASSWORD_BCRYPT);
    $pdo->prepare('INSERT INTO users (role_id, name, email, password_hash) VALUES (?, ?, ?, ?)')
        ->execute([$regularRole, 'Legacy user', 'legacy@example.test', $legacyHash]);
    $legacyBrowser = [];
    request($legacyBrowser, 'GET', '/api/auth/csrf');
    ensure(request($legacyBrowser, 'POST', '/api/auth/login', ['email' => 'legacy@example.test', 'password' => 'a'])['status'] === 200,
        'Existing short bcrypt passwords still log in');
    $upgraded = $pdo->query("SELECT password_hash FROM users WHERE email = 'legacy@example.test'")->fetchColumn();
    ensure(password_get_info($upgraded)['algoName'] === 'argon2id' && password_verify('a', $upgraded),
        'Legacy hashes upgrade without changing the password');
    $legacyPrefix = str_repeat('b', 72);
    $pdo->prepare('INSERT INTO users (role_id, name, email, password_hash) VALUES (?, ?, ?, ?)')
        ->execute([$regularRole, 'Legacy boundary', 'legacy-boundary@example.test', password_hash($legacyPrefix, PASSWORD_BCRYPT)]);
    ensure(request($legacyBrowser, 'POST', '/api/auth/login', ['email' => 'legacy-boundary@example.test', 'password' => $legacyPrefix . 'wrong'])['status'] === 401,
        'Legacy bcrypt cannot authenticate a different password with the same prefix');
    echo "Authentication HTTP and MySQL checks passed ({$checks} assertions).\n";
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
