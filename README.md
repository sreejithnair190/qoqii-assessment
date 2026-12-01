# Task Manager

Core PHP + MySQL API with a React frontend planned for a later phase.

Phase 1 includes the API foundation, environment configuration, database schema, versioned migrations, role seed and admin creation CLI. Authentication, task endpoints and frontend screens are not implemented yet.

## Prerequisites

- PHP 8.3 or later in the 8.x series, with PDO, pdo_mysql and mbstring.
- Composer 2.x. Commit `composer.lock`; use `composer install` to reproduce dependencies.
- MySQL 8.0 or later. Local setup was verified with MySQL 8.0.40.
- Node is only needed when frontend implementation begins.

## Local setup

Run from `app/backend-php`:

```powershell
composer install
Copy-Item .env.example .env
```

Set `DB_USERNAME` and `DB_PASSWORD` in `.env` to your local credentials. Configure `DB_DATABASE` if needed. `.env` is ignored by Git; do not commit credentials. Generate an application secret for the authentication phase:

```powershell
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Paste the result into `APP_KEY`. Local HTTP uses `COOKIE_SECURE=false`; HTTPS deployments must use `true`.

Create the configured database and apply migrations:

```powershell
php bin/migrate.php --create-database
composer seed
composer serve
```

The explicit `--create-database` option requires database creation privileges. When the database is provisioned separately, run `composer migrate` instead. Running migrations or role seeds again is safe and preserves existing data.

Open `http://127.0.0.1:8000/api/health` to receive:

```json
{"data":{"status":"ok","service":"task-manager-api"}}
```

This endpoint checks the HTTP foundation and deliberately does not connect to the database. Unknown routes return JSON 404; an unsupported method on a known route returns 405 with `Allow`.

## Create an admin

After migrations and role seeding, from `backend-php` run:

```powershell
php bin/create-admin.php
```

The PHP file prompts for email, name, a hidden password of 12-72 bytes, and password confirmation. No separate PowerShell script is needed. On Windows, PHP uses the OS PowerShell console internally for hidden key input; on Unix it uses `stty` to disable echo. The PHP command can also be used in automation with `ADMIN_PASSWORD` injected through a secret environment variable:

```text
php bin/create-admin.php admin@example.com "Admin"
```

Passwords are hashed with bcrypt. Passwords must never be passed in command arguments or committed to a file. Duplicate emails fail; existing users are never silently promoted. No default admin account or password is seeded.

## Database and migration behavior

- `roles`: unique role name, seeded with `user` and `admin`.
- `users`: unique email, hashed password and restrictive role foreign key.
- `tasks`: owner foreign key, status/priority enums, optional due date, and owner/status/time indexes.
- `auth_sessions`: token digests, user foreign key and expiry index, ready for phase 2.
- `schema_migrations`: applied filenames, SHA-256 checksums and timestamps.

SQL migrations are ordered and contain one DDL statement per file. The runner uses a database advisory lock and rejects changed files that were already applied. MySQL DDL commits implicitly: if execution succeeds but recording the migration fails, inspect the schema before manually repairing migration metadata. Do not rerun setup by deleting tables or editing applied migrations. Add a new migration for schema changes.

Connections use UTC, strict SQL mode, native prepared statements and exception error mode. User deletion cascades to tasks and sessions; assigned roles cannot be deleted. No user-deletion HTTP endpoint exists in this phase.

## Verification

From `backend-php`:

```powershell
composer validate --strict
composer lint
composer test
composer test:database
```

The database checks require temporary database creation/deletion privileges. They create a randomly named `goqii_test_*` database and remove only that database in a `finally` block. They never use the configured application database for test fixtures. Checks cover fresh/repeated migrations, repeated seeds, email uniqueness, foreign keys, enum validation, default values, cascades and the admin CLI.

Verified locally with PHP 8.5.12, Composer 2.8.10 and MySQL 8.0.40: Composer validation, syntax checks, HTTP tests and isolated database tests passed. Live HTTP checks confirmed 200 health responses, JSON 404/405 responses, the `Allow` header, and that `.env` and SQL files are unreachable. The application database has four applied schema migrations and two roles; no admin account has been created in it.

HTTP tests cover routing, 404/405, JSON parsing, content types and empty 204 responses. Database tests also check migration checksum rejection and lock release after failure. No frontend build or auth/task workflow checks apply yet. The installed Composer 2.8.10 emits deprecation notices under PHP 8.5; these come from Composer internals and did not fail the checks.

Private diagnostic logs are stored in `backend-php/storage/logs/app.log`, outside the document root and ignored by Git. Clients receive generic unexpected-error messages. Logs record the exception class and source location without exception messages that may contain database credentials or SQL.

## Hosting notes

The PHP built-in server is for local development. Configure the production document root as `backend-php/public`, route API requests to `index.php`, and keep `.env`, `vendor`, SQL files and logs outside that root. Serve the future React build and `/api` under one origin; no permissive cross-origin configuration is enabled.

## Status

- Phase 1: complete and verified locally.
- Phases 2-5: planned in the workspace `plan.md`.
- Optional Docker, Node/PostgreSQL, cloud and AI work: not attempted.
- Time spent: not tracked; record actual total before submission.
