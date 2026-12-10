# Architecture

## System overview

Rivora is a server-rendered PHP modular monolith. Apache serves the existing route tree from `htdocs/Rivora`; PHP renders page templates and handles form posts; PDO connects to MySQL or MariaDB. The browser layer is HTML, CSS and vanilla JavaScript. No runtime Composer or npm package is required.

```mermaid
flowchart TB
    B[Browser]
    A[Apache]
    R[PHP route handlers]
    I[includes bootstrap and shared helpers]
    M[Focused app modules]
    V[PHP templates]
    P[PDO]
    D[(MySQL or MariaDB)]
    L[Structured application logs]
    B --> A --> R
    R --> I
    R --> V --> B
    I --> M
    I --> P --> D
    M --> P
    I --> L
    M --> L
```

## Application areas

| Area | Responsibility |
| --- | --- |
| Root routes (`index.php`, `discussions.php`, `thread.php`, `members.php`, `about.php`, `guidelines.php`) | Public pages, list filtering, thread rendering and navigation |
| `auth/` | Registration, login/logout and password recovery |
| `posts/` | Discussion and reply create, edit and soft-delete forms |
| `profile/` | Member profiles, profile editing, authored discussions/replies, bookmarks and notifications |
| `admin/` | User status, category management, discussion moderation and reports |
| `api/` | Search suggestions and POST actions for votes, bookmarks, reports and notification reads |
| `includes/bootstrap.php` | PHP runtime settings, request ID, session policy, security headers, database bootstrap and common functions |
| `includes/functions.php` | PDO access, escaping, validation helpers, role gates, CSRF, query helpers, notifications and audit rows |
| `app/Database` | SQL statement splitting and checksum-verified migration runner |
| `app/Security` | Session-expiry and redirect policies |
| `app/Auth` | Password-reset mail delivery and auth-version policy |
| `app/Discussions` | Idempotent discussion, vote and bookmark writes |
| `app/Support` | Allowlisted structured logging |

Page handlers still contain much of the request-specific validation and SQL. The repository is therefore a modular monolith with a procedural route layer, not a full MVC implementation with repositories and controllers.

## Request lifecycle

1. Apache routes a request to a PHP page.
2. The page includes `includes/bootstrap.php`, which disables display of PHP errors, creates a request ID, starts a hardened session and emits security headers.
3. The route obtains the shared PDO connection through `db()` when needed.
4. A mutation checks the request method, CSRF token, input constraints, authentication, role and resource ownership as applicable.
5. The handler uses prepared SQL and renders a template or redirects. User-visible errors are escaped; server errors and slow requests use structured logs.

The health route is intentionally independent of the normal page bootstrap so it can return a small JSON status even when the database connection fails.

## Authentication flow

Registration validates the submitted fields, stores a `password_hash()` result, then regenerates the PHP session ID before setting the authenticated user. Login verifies the password, account status and rate-limit state before regenerating the session. `auth_version` is checked against the session to revoke sessions after a password change. Sessions have idle and absolute lifetime checks; cookie flags are `HttpOnly`, `SameSite=Lax`, strict mode is enabled, and `Secure` is enabled when the request is HTTPS.

## Discussion creation flow

`posts/create.php` validates title, category and content, validates an optional attachment, and submits a random one-use token. `DiscussionWrites::create()` hashes that token and relies on the unique `(user_id, submission_key)` constraint to return the first discussion on retries. Vote and bookmark actions use explicit desired state with unique constraints so retries do not toggle the state twice.

## Error handling and logging

- `errors/403.php`, `errors/404.php` and `errors/500.php` provide application error pages.
- A database connection problem yields a short setup response rather than exposing a stack trace or credentials.
- `health.php` returns `200`/`503` JSON with a request ID and logs connection failures with sanitized structured context.
- The shared shutdown handler records requests taking at least one second and failed responses.

## Design trade-offs

- Existing route URLs and XAMPP usage remain intact, so the project can be demonstrated without a routing framework.
- Shared helpers reduce repeated auth, session and query boilerplate, while page-specific SQL stays near its form handler.
- Database uniqueness constraints are the final guard against duplicate writes; no queue or distributed lock is needed for this single-instance local application.
- CI uses a disposable MariaDB service to keep database tests independent of a developer's XAMPP data directory.
