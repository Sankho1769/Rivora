# Rivora

[![Rivora CI](https://github.com/Sankho1769/Rivora/actions/workflows/ci.yml/badge.svg?branch=feature/production-hardening)](https://github.com/Sankho1769/Rivora/actions/workflows/ci.yml)

Rivora is a PHP discussion forum built as a college project. It keeps the original golden botanical look and runs on Apache with MySQL or MariaDB. The project remains a small PHP application; the hardening work adds focused modules and tests without replacing its URLs or XAMPP workflow.

## Screenshots

These are real captures of the local Rivora interface and phpMyAdmin. They show the blank registration form and database table structure; no account credentials, hashes, or user rows are included.

![Rivora registration page](docs/screenshots/registration.jpg)

![Rivora database tables in phpMyAdmin](docs/screenshots/phpmyadmin-schema.jpg)

## Features

- Account registration, session login/logout, rate limited sign-in, password recovery tokens, and public profiles.
- Discussions, nested replies, edits, soft deletion, search suggestions, category filters, latest/trending/popular/unanswered views, and numbered pagination.
- Upvotes and downvotes, bookmarks, reports, notifications, daily visitor view counts, and attachments.
- Administrator pages for users, categories, discussions, reports, and audit history.
- PDO prepared statements, CSRF validation, output escaping, ownership and role checks, upload MIME and size validation, secure session cookies, and response security headers.
- Light and dark themes, mobile navigation, keyboard search shortcut (`Ctrl+K`), and reduced motion support.

## Technology and architecture

- PHP 8.2 or later, PDO, MySQL or MariaDB, Apache, and phpMyAdmin.
- HTML, CSS, and vanilla JavaScript. No runtime Composer or npm packages are required.
- PHPUnit, PHPStan, PHP_CodeSniffer, Playwright, axe-core, Composer audit, npm audit, and Gitleaks are used in development and CI.

Rivora is a modular monolith. Existing page routes remain at the project root and under `auth/`, `posts/`, `profile/`, and `admin/`. Shared bootstrap, validation, session, database, and presentation helpers live under `includes/`; focused PHP modules under `app/` handle database migrations, security policies, authentication, structured logging, and idempotent discussion writes. This incremental structure preserves the existing XAMPP paths while reducing repeated write logic.

```mermaid
flowchart LR
    Browser --> Routes[PHP page and API routes]
    Routes --> Bootstrap[Shared bootstrap and request helpers]
    Bootstrap --> Modules[Auth, Security, Discussions, Database, Support]
    Routes --> Views[Existing PHP templates]
    Modules --> PDO[PDO prepared statements]
    PDO --> DB[(MySQL or MariaDB)]
    Modules --> Logs[Structured application logs]
```

### Database relationships

```mermaid
erDiagram
    USERS ||--o{ DISCUSSIONS : authors
    CATEGORIES ||--o{ DISCUSSIONS : classifies
    DISCUSSIONS ||--o{ REPLIES : contains
    USERS ||--o{ REPLIES : writes
    REPLIES o|--o{ REPLIES : nests
    USERS ||--o{ DISCUSSION_VOTES : casts
    DISCUSSIONS ||--o{ DISCUSSION_VOTES : receives
    USERS ||--o{ BOOKMARKS : saves
    DISCUSSIONS ||--o{ BOOKMARKS : is_saved
    DISCUSSIONS ||--o{ ATTACHMENTS : has
    USERS ||--o{ NOTIFICATIONS : receives
    USERS ||--o{ REPORTS : files
    DISCUSSIONS o|--o{ REPORTS : concerns
    REPLIES o|--o{ REPORTS : concerns
```

Discussion votes, bookmarks, and submission keys have database uniqueness constraints. Vote and bookmark requests set an explicit desired state, so retrying the same request does not toggle it back. The discussion form carries a random one-use key; duplicate submissions by the same author resolve to the original discussion.

## Installation

### XAMPP

1. Place the repository at `C:\xampp\htdocs\Rivora` and start Apache in the XAMPP Control Panel.
2. Create an empty `rivora_db` database in phpMyAdmin. For a new install, use the versioned migrations below; do not import the local-only legacy SQL exports.
3. Create separate application and migration accounts. The application account needs runtime CRUD access; only the migration account should receive DDL privileges. Set `RIVORA_DB_HOST`, `RIVORA_DB_PORT`, `RIVORA_DB_NAME`, `RIVORA_DB_USER`, and `RIVORA_DB_PASSWORD` in the local PHP environment or ignored `config/local.php`.
4. Set `RIVORA_MIGRATION_DB_HOST`, `RIVORA_MIGRATION_DB_PORT`, `RIVORA_MIGRATION_DB_NAME`, `RIVORA_MIGRATION_DB_USER`, and `RIVORA_MIGRATION_DB_PASSWORD` for the migration account, then run:

   ```powershell
   & 'C:\xampp\php\php.exe' tools\migrate.php
   ```

5. Open `http://localhost/Rivora/` and register a member. Create the first administrator using the local-only CLI setup tool described below.

The migration runner accepts only `rivora_db` and `rivora_test`, takes a per-database advisory lock, records migration checksums, and refuses an existing schema unless explicitly allowed. Back up an existing database and verify restoration in an isolated instance before setting `RIVORA_MIGRATION_ALLOW_EXISTING_DB=1`. The included `database/schema.sql` is a phpMyAdmin bootstrap for a fresh empty database; choose it *instead of* running the migration series on that same database.

If Apache or MySQL uses a different port, include it in the local URL or set `RIVORA_DB_PORT`. Private local configuration and SQL exports are ignored by Git and protected from direct web access.

### Administrator setup

After configuring the database, run this from PowerShell:

```powershell
$env:APP_ENV = 'local'
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\Rivora\tools\create-admin.php'
Remove-Item Env:APP_ENV
```

The script runs only in PHP CLI, requires `APP_ENV=local`, and prompts for account details. It contains no built-in administrator password.

## Database and phpMyAdmin

Application writes are stored in MySQL/MariaDB. In phpMyAdmin, select `rivora_db` and inspect `users`, `categories`, `discussions`, `replies`, `discussion_votes`, `bookmarks`, `reports`, `notifications`, `attachments`, `discussion_views`, and `audit_logs`. Automated tests must use only the separate `rivora_test` database and synthetic data.

The GitHub Actions workflow creates an ephemeral MariaDB 10.11 service, a CRUD-only app account, and a separate migration account. It applies the migrations twice to verify idempotency, then runs database integration tests, browser journeys, accessibility checks, and the read workload. This CI service is independent of the XAMPP database. Docker is not installed in the current development environment, so a local Compose stack has not been added or claimed as tested.

## Development and tests

Install development dependencies:

```powershell
composer install
npm ci
```

Run unit checks:

```powershell
composer test
composer cs
composer analyse
node --check assets/js/app.js
```

`composer test:integration` and `npm run test:e2e` require a separately provisioned `rivora_test` database and test accounts. The CI workflow is the reproducible reference setup when the local MariaDB server is unavailable. Never point tests or seed tools at presentation data. `npm run benchmark` only accepts a loopback URL.

## Security controls

- PDO uses prepared statements with emulated prepares disabled.
- HTML output is escaped; discussion and reply bodies are plain text.
- POST mutations verify CSRF tokens; routes check the current user's role and resource ownership.
- Passwords use PHP's password hashing API. Session IDs rotate at authentication, session cookies use HttpOnly/SameSite and HTTPS-dependent Secure flags, and password-reset tokens are hashed, single-use, and time-limited.
- Image uploads are size- and MIME-checked, renamed with random names, and limited to JPG, PNG, and WebP.
- Runtime DB permissions are separate from DDL migration permissions. Local credentials, backups, uploads, and verification artifacts are excluded from Git.
- Health responses are minimal; structured logs use allowlisted context and request IDs.

These controls are verified by the tests listed in CI; this repository has not had an independent penetration test.

## CI and performance

[GitHub Actions run 17](https://github.com/Sankho1769/Rivora/actions/runs/48563080388) passed for commit `0144f704676907db73cb029e8d478b5dd6479a2e`, including quality checks, database migrations, integration tests, browser/accessibility checks, the read workload, and secret scanning.

The benchmark sends GET requests to `/health.php`, `/discussions.php?sort=latest`, and `/api/search.php?q=demo`. It uses two rounds at each requested concurrency level (10, 50, 100, and 250), for 820 total requests, with a 15-second per-request timeout. The CI environment is `ubuntu-latest`, PHP 8.2, Node 22, MariaDB 10.11, and PHP's built-in web server. The workload distributes requests across the three routes and records throughput, P50/P95/P99 latency, and errors.

The Actions UI requires authenticated GitHub access to open that run's job logs. Authorized log access is unavailable in this checkout, so exact throughput, latency percentiles, and measured error rate are not published here. The run's successful status is not a substitute for those numbers; no fixture or mock-server measurements are presented as Rivora results.

## Engineering decisions

- Keep the existing PHP route layout and XAMPP installation path, then extract only cross-cutting logic into small modules.
- Keep MySQL/MariaDB as the source of truth. Use database constraints and explicit desired-state writes for retry safety rather than adding a queue or distributed lock.
- Run schema changes through a separate CLI migration account; keep the web account limited to CRUD.
- Use GitHub Actions' disposable MariaDB service for independent test runs. The unavailable local Docker engine and XAMPP MariaDB remain separate environment issues.

## Known limitations and release status

- The local XAMPP MariaDB instance is currently unavailable. Its error log records an InnoDB zero-byte read at offset 81,920 during a query involving `rivora_db.password_resets`, but the engine reported the source file as unknown; the affected tablespace and root cause are not established. Earlier `ibdata1` writability errors are also present. No engine files were deleted or changed and no unrelated databases were modified.
- The host has approximately 61.5 GiB of free space, but Apache/MySQL were not running during the latest local check. A private backup was previously restored and checked in an isolated MariaDB 10.4.32 instance; this does not establish that the damaged XAMPP instance is healthy.
- Exact numeric benchmark output is unavailable as described above.
- Password reset email delivery requires local SMTP configuration. A reset link may be displayed only when the explicitly local development flag is enabled.
- The codebase retains page-oriented PHP routes and is not a full MVC rewrite. Posts are plain text; remember-me login is not enabled.

The project is not declared production-ready while the XAMPP storage issue and measured performance results remain unresolved.
