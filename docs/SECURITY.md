# Security controls and limits

Rivora is a local college project. These notes describe controls found in the code; they are not a penetration-test report or a production security certification.

## Authentication and sessions

- Passwords are stored with PHP `password_hash(..., PASSWORD_DEFAULT)`, checked with `password_verify()`, and rehashed when PHP reports that the current algorithm settings need an upgrade.
- The login route counts failed attempts over 15 minutes by both IP address and normalized identifier. Eight failures on either key trigger a temporary block.
- Login and registration regenerate the session ID. Session cookies use `HttpOnly` and `SameSite=Lax`; `Secure` is enabled on HTTPS. Strict session mode and cookie-only sessions are enabled.
- Sessions expire after 30 minutes idle by default and after 8 hours absolute by default. Environment bounds are enforced by the bootstrap.
- Password reset tokens are random, stored only as SHA-256 hashes, expire after 30 minutes and are marked single-use. Redeeming a token locks its row, changes the password, increments `auth_version` and removes remember tokens in one transaction.
- A suspended account or stale `auth_version` invalidates its active session on the next authenticated request.

## Authorization and ownership

`require_user()` and `require_admin()` are shared role gates. Mutation routes check resource ownership or admin role before changing discussions/replies; notification updates include the authenticated user's ID in the SQL predicate. Admin pages require an admin session. This authorization remains distributed across the existing route handlers rather than expressed through one policy registry.

## SQL injection and output encoding

Database access uses PDO with emulated prepares disabled. User-controlled SQL values are bound as parameters. Route-specific sort/filter choices are allowlisted. `e()` uses `htmlspecialchars()` with quote and invalid-byte handling; discussion and reply bodies are treated as plain text and escaped before rendering.

## CSRF and browser headers

POST mutations call `verify_csrf()`, which compares the submitted token with the session token using `hash_equals()`. The token is available as a hidden form field and for the `X-CSRF-Token` header. The bootstrap also sets content-type sniffing, frame, referrer, permissions and content-security policies.

## Uploads and paths

- Discussion attachments are limited to 5 MB; avatars are limited to 2 MB.
- PHP Fileinfo MIME detection accepts JPEG, PNG and WebP. Stored names use random hexadecimal bytes and a fixed extension derived from the detected MIME, not the client's filename.
- Upload directories deny PHP and other executable extensions and disable directory indexes. Database paths are generated inside the expected upload directories.
- The checks are application-level MIME/size checks; there is no antivirus scanning or image re-encoding pipeline.

## Database permissions and configuration

The application connection is configured through environment variables or ignored `config/local.php`. Use a database-specific runtime user with only `SELECT`, `INSERT`, `UPDATE` and `DELETE` on Rivora's database. `tools/migrate.php` uses a separate CLI migration account with DDL permission; it explicitly refuses to use `rivora_app`. Credentials, private local configuration, SQL exports, live uploads and logs are excluded by `.gitignore`, and root `.htaccess` denies direct access to configuration and database directories.

## Duplicate writes and data integrity

Unique constraints enforce one vote and one bookmark per user/discussion. Explicit desired-state requests make retries idempotent. Discussion submissions use an author-scoped unique hash key. These protections are database-backed and covered by isolated concurrency tests in CI.

## Remaining limits

- No independent penetration test has been performed.
- Login throttling is database-backed and does not use a distributed rate limiter; proxy deployments would need careful client-IP handling.
- Local HTTP does not set the `Secure` cookie flag; HTTPS does.
- Password reset delivery needs configured local SMTP. Local display of a reset link is gated by a development-only flag.
- No claim is made about production readiness while the local MariaDB storage failure remains unresolved.
