# Task Manager

A task manager built with core PHP, MySQL and React. Development is in progress.

## Requirements

- PHP 8.3+ (8.x) with PDO, pdo_mysql and mbstring
- Composer 2.x
- MySQL 8.0+

## Setup and run

From the repository root:

```text
cd backend-php
composer install
```

Copy `.env.example` to `.env` and set the database host, port, name, username and password.

Generate an application secret and paste it into `APP_KEY` in `.env`:

```text
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Set `APP_ORIGIN` to the browser application's origin. Use `COOKIE_SECURE=false` for local HTTP and `true` for HTTPS.

Create the database, apply migrations and seed the roles:

```text
php bin/migrate.php --create-database
php bin/seed.php
```

If the database already exists, use `php bin/migrate.php` without `--create-database`.

Create an admin account if needed:

```text
php bin/create-admin.php
```

Enter the email, name, password and confirmation when prompted.

Start the API:

```text
composer serve
```

The API runs at `http://127.0.0.1:8000`. Check it at `/api/health`.

The React frontend is not implemented yet.

## Task completion

| Task | Status |
| --- | --- |
| 1. Full-stack task CRUD | Backend implemented with validation, status filtering, pagination and admin owner/count views. React UI remains. |
| 2. Authentication and authorization | Backend implemented with registration, login, logout, session expiry, CSRF protection and permissions enforced on task/admin endpoints. React protected routes remain. |
| 3. Database design and optimization | Schema, relationships and indexes implemented. Application query examples and EXPLAIN evidence remain. |

## Optional tasks

Docker, Node.js/PostgreSQL, cloud deployment and the AI feature have not been attempted or documented as solutions. Refresh tokens, password reset and admin audit logging have not been implemented.

## Time spent

Not tracked.
