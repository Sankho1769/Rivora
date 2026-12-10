# Rivora

[![Rivora CI](https://github.com/Sankho1769/Rivora/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Sankho1769/Rivora/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4)](https://www.php.net/)
[![Database](https://img.shields.io/badge/MySQL%20%2F%20MariaDB-supported-4479A1)](https://mariadb.org/)

**A botanical discussion forum for students and curious communities.** Rivora is a locally hosted college project built with PHP, MySQL/MariaDB, HTML, CSS and vanilla JavaScript. It keeps the existing golden botanical design and XAMPP routes while adding focused engineering safeguards and repeatable CI checks.

![Rivora homepage, historical local capture](docs/screenshots/homepage-historical.jpg)

> **Screenshot provenance:** The images in this README are genuine local Rivora and phpMyAdmin captures from 9 December 2026. They are historical, not screenshots of the currently running XAMPP instance. The local MariaDB instance is not presently reliable; see [known limitations](#known-limitations). The public gallery omits user-table rows and credential data.

## What Rivora does

Students can ask questions, share project ideas and exchange answers in a small community forum. Members can create and edit discussions, post nested replies, search and filter topics, vote, bookmark, report content and manage their profiles. Administrators can manage accounts, categories, discussions and reports.

## Screenshots

All screenshots below are historical desktop captures. The original XAMPP instance could not be kept available for a fresh capture during this finalisation, so no mobile or dark-mode screenshot is presented as current.

### Homepage

![Golden botanical Rivora homepage](docs/screenshots/homepage-historical.jpg)

### Discussion experience

| Feed and pagination | Search and category filters |
| --- | --- |
| ![Discussion feed](docs/screenshots/discussion-feed-historical.jpg) | ![Search and category filters](docs/screenshots/search-and-filters-historical.jpg) |

| Nested replies | Create discussion form |
| --- | --- |
| ![Discussion thread with nested replies](docs/screenshots/discussion-thread-nested-historical.jpg) | ![Create discussion form](docs/screenshots/create-discussion-historical.jpg) |

### Authentication and member profile

| Login | Registration |
| --- | --- |
| ![Blank login form](docs/screenshots/login-historical.jpg) | ![Blank registration form](docs/screenshots/registration.jpg) |

![Member profile](docs/screenshots/user-profile-historical.jpg)

### Notifications and administration

| Notifications | Admin dashboard |
| --- | --- |
| ![Notifications page](docs/screenshots/notifications-historical.jpg) | ![Administrator dashboard](docs/screenshots/admin-dashboard-historical.jpg) |

### Database verification

The screenshots show the `rivora_db` structure and selected synthetic demonstration records. The users-table screenshot is intentionally omitted because it contained an account name.

| Database structure | Discussion rows |
| --- | --- |
| ![phpMyAdmin database structure](docs/screenshots/phpmyadmin-schema.jpg) | ![Synthetic discussion rows in phpMyAdmin](docs/screenshots/database-discussions-historical.jpg) |

| Replies | Votes and bookmarks |
| --- | --- |
| ![Synthetic replies in phpMyAdmin](docs/screenshots/database-replies-historical.jpg) | ![Synthetic vote in phpMyAdmin](docs/screenshots/database-vote-historical.jpg) |

| Notifications | Reports |
| --- | --- |
| ![Synthetic notifications in phpMyAdmin](docs/screenshots/database-notifications-historical.jpg) | ![Synthetic report in phpMyAdmin](docs/screenshots/database-reports-historical.jpg) |

## Implemented features

- Session-based registration, login, logout and password recovery.
- Discussions, nested replies, ownership-checked edits, soft deletion, category selection, search and latest/trending/popular/unanswered filters with pagination.
- Desired-state upvotes, downvotes and bookmarks; notifications, reports and image attachments.
- Member profiles and administrator workflows for users, categories, discussion moderation and reports.
- Light and dark themes, responsive navigation, keyboard search shortcut, reduced-motion styling and semantic form controls.
- PDO prepared statements, CSRF checks, output escaping, role and ownership checks, guarded uploads, request IDs, structured logs and a database health endpoint.

## Technology and architecture

| Technology | Use |
| --- | --- |
| PHP 8.2+ | Server-rendered pages, web actions, validation and CLI migrations |
| MySQL or MariaDB | Persistent application data and relational constraints |
| Apache / XAMPP | Local web server and phpMyAdmin workflow |
| HTML, CSS, vanilla JavaScript | Accessible pages, the botanical theme and small interactions |
| PHPUnit, PHPStan, PHPCS, Playwright and axe-core | Unit, integration, static, style, browser and accessibility checks |

Rivora is an incremental modular monolith. Page routes remain the request handlers; `includes/` contains shared bootstrap and helpers, while `app/` holds focused database, security, authentication, logging and discussion-write modules. It is not a full MVC rewrite or a repository-heavy architecture.

```mermaid
flowchart LR
    Browser --> Routes[PHP page and API routes]
    Routes --> Bootstrap[Shared bootstrap and helpers]
    Bootstrap --> Modules[Focused PHP modules]
    Routes --> Views[PHP templates]
    Modules --> PDO[PDO prepared statements]
    PDO --> DB[(MySQL or MariaDB)]
    Modules --> Logs[Structured application logs]
```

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
    USERS ||--o{ NOTIFICATIONS : receives
    DISCUSSIONS ||--o{ ATTACHMENTS : includes
    USERS ||--o{ REPORTS : files
```

## Run locally

Start Apache and MySQL in XAMPP, configure a database named `rivora_db`, install dependencies, apply migrations and open **[http://localhost/Rivora/](http://localhost/Rivora/)**. Follow [Local setup](docs/LOCAL_SETUP.md) before connecting to any existing database. The setup guide distinguishes a fresh schema from migrations and keeps the web account separate from the migration account.

## Tests and CI

```powershell
composer install
npm ci
composer test
composer test:integration
composer analyse
composer cs
npm run test:e2e
```

Integration and browser tests require the isolated `rivora_test` database described in [Testing](docs/TESTING.md). GitHub Actions provisions MariaDB 10.11 for each run and executes migrations, integration tests, browser/accessibility journeys, the read workload and secret scanning. The application-source baseline `b558262b8b1f317272209c46f379cb90393edaa7` passed [run 19](https://github.com/Sankho1769/Rivora/actions/runs/48573102108). The portfolio documentation commit `6018e6ab34d1d6926453e749e7db5f5a5c81905b` also passed [run 20](https://github.com/Sankho1769/Rivora/actions/runs/48585647944). The badge above tracks the current `main` branch.

## Security and performance

Rivora uses prepared statements, escaped HTML output, CSRF validation for mutations, session rotation and expiration, password hashing, ownership checks, role checks, upload validation and a separate CRUD-only runtime database account. See [Security](docs/SECURITY.md) for implementation details and limits.

The read-only benchmark exercises health, discussion-feed and search routes at concurrency levels 10, 50, 100 and 250 (two rounds per level, 820 requests total). The previous successful Actions runs do not provide accessible raw measurements in this checkout, so no throughput or latency numbers are claimed. See [Performance](docs/PERFORMANCE.md).

## Known limitations

- The original XAMPP MariaDB 10.4.32 instance is currently unavailable. Its log records an InnoDB zero-byte read at offset 81,920 while executing `SELECT COUNT(*) FROM rivora_db.password_resets`; MariaDB reported the source file as unknown. A later normal startup also reported that `ibdata1` was not writable. No destructive recovery was attempted. The verified Rivora SQL backup remains preserved outside the web root.
- A clean isolated database can be used for tests; CI uses MariaDB 10.11. Local Docker is not installed in the current environment, and the original XAMPP service has not passed repeated restart and application checks.
- Password reset email delivery requires local SMTP configuration. A reset URL is exposed only when the local development flag is enabled.
- The application remains page-oriented PHP with a few small modules; it is not declared production-ready or independently penetration-tested.

## Documentation

- [Architecture](docs/ARCHITECTURE.md)
- [Database schema](docs/DATABASE_SCHEMA.md)
- [API routes](docs/API_DOCUMENTATION.md)
- [Security](docs/SECURITY.md)
- [Local setup](docs/LOCAL_SETUP.md)
- [Testing](docs/TESTING.md)
- [Performance](docs/PERFORMANCE.md)
- [User flows](docs/USER_FLOWS.md)
- [Recovery](docs/RECOVERY.md)
- [Engineering decisions](docs/DECISIONS.md)
- [Documentation and screenshot index](docs/README.md)

## Maintainer

[Sankho1769](https://github.com/Sankho1769)
