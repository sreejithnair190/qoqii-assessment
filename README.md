# Task Manager

A task manager built with core PHP, MySQL and React.

## Requirements

- PHP 8.3+ (8.x) with PDO, pdo_mysql, mbstring and Argon2id password hashing support
- Composer 2.x
- MySQL 8.0+
- Node.js 22.12+ and npm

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

In a second terminal, from the repository root:

```text
cd frontend
npm install
npm run dev
```

On Windows PowerShell, use `npm.cmd` in place of `npm` if script execution is disabled.

Open `http://localhost:5173`. The frontend proxies `/api` requests to the PHP server on port 8000. Set the backend's `APP_ORIGIN` to `http://localhost:5173`. To use a different backend address, copy `frontend/.env.example` to `frontend/.env` and update `API_PROXY_TARGET`.

Register a regular account in the UI, or sign in with an admin account created using the PHP command above.

Run `npm run build` from `frontend` to generate the production files in `frontend/dist`. Production hosting must serve the frontend with SPA fallback and route `/api` to the PHP backend under the same origin.

## Task completion

| Task | Status |
| --- | --- |
| 1. Full-stack task CRUD | Implemented in PHP and React with validation, status filtering, pagination, loading/error states and admin owner/count views. |
| 2. Authentication and authorization | Implemented with registration, login, logout, session expiry, CSRF protection, protected React routes and user/admin permissions. |
| 3. Database design and optimization | Implemented. Schema DDL is in `backend-php/database/migrations/`; three application queries, measured EXPLAIN plans and indexing justification are in [docs/queries.md](docs/queries.md). |

## Optional tasks

Docker, Node.js/PostgreSQL, cloud deployment and the AI feature have not been attempted or documented as solutions. Refresh tokens, password reset and admin audit logging have not been implemented.

## Time spent

Estimated total: 12 hours, including implementation, testing and documentation. This is an estimate; time was not tracked.
