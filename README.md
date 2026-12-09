# Rivora

Rivora is a responsive college discussion forum built with PHP 8, MySQL, PDO, vanilla JavaScript, and Apache. It uses the supplied botanical hero art, Rivora wordmark, icons, avatars, and illustrations in `Rivora-assets/`.

## Features

- Session based registration, sign in, sign out, rate limited login attempts, and password recovery tokens.
- Database backed discussions, nested replies, search suggestions, filters, and 10 item server side pagination.
- Votes, bookmarks, reports, daily visitor view counting, and reply notifications.
- Public member profiles and profile image uploads.
- Administrator pages for users, categories, discussion moderation, reports, and audit history.
- CSRF checks, PDO prepared statements, output escaping, ownership checks, role checks, upload MIME and size limits, secure session cookies, and response security headers.
- Light and dark themes, mobile navigation, keyboard search shortcut (`Ctrl+K`), and reduced motion support.

Trending discussions use positive votes from the last 14 days, plus twice the count of replies from the last 14 days, plus 0.05 times all recorded views. The result is combined with total votes as a tie breaker. Trending categories count recent published discussions and recent replies.

## XAMPP setup

1. Copy the `Rivora` folder into `C:\xampp\htdocs\Rivora` (or use your preferred folder name under `htdocs`).
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin/`, create a fresh `rivora_db` database, select it, and import `database/schema.sql`. This bootstrap uses `CREATE TABLE IF NOT EXISTS`; it does not drop tables or import user records. It is for a fresh database, not a substitute for future versioned upgrades.
4. Create a dedicated application account in phpMyAdmin with only the runtime permissions Rivora needs. For example, run this as a MySQL administrator after replacing the placeholder with a strong local password:

   ```sql
   CREATE USER 'rivora_app'@'127.0.0.1' IDENTIFIED BY 'replace-with-a-strong-local-password';
   GRANT SELECT, INSERT, UPDATE, DELETE ON rivora_db.* TO 'rivora_app'@'127.0.0.1';
   ```

5. Copy `config.example.php` to `config/local.php` and set the local account password there. That local file is ignored by git and blocked from direct web access. Environment variables `RIVORA_DB_HOST`, `RIVORA_DB_PORT`, `RIVORA_DB_NAME`, `RIVORA_DB_USER`, and `RIVORA_DB_PASSWORD` override it. Rivora defaults to the restricted `rivora_app` account and an empty password, not MySQL `root`.
6. Open `http://localhost/Rivora/` and register a member account.

The legacy `database/rivora.sql` and `database/seed.sql` files are local-only and are excluded from the public repository. The legacy schema file contains destructive table drops; do not import it over an existing database. The sanitized schema bootstrap is included as `database/schema.sql`.

## Versioned migrations

New environments can use the initial SQL migration in `database/migrations/`. Run the CLI tool only with a separate DDL-capable migration account; `rivora_app` is deliberately rejected. The runner accepts only `rivora_db` and the isolated `rivora_test`, takes a per-database advisory lock, records checksums, and refuses an existing database without `RIVORA_MIGRATION_ALLOW_EXISTING_DB=1`. For an existing presentation database, first make and verify an external backup and validate restoration in an isolated database. Never use the legacy destructive SQL file as a migration.

Set `RIVORA_MIGRATION_DB_HOST`, `RIVORA_MIGRATION_DB_PORT`, `RIVORA_MIGRATION_DB_NAME`, `RIVORA_MIGRATION_DB_USER`, and `RIVORA_MIGRATION_DB_PASSWORD`, then run `C:\xampp\php\php.exe tools\migrate.php` from the project directory. Keep the migration password in the local environment, not in this repository or the application account configuration.

If Apache or MySQL uses a different port, set `RIVORA_DB_PORT` for MySQL and include Apache's port in the browser URL, such as `http://localhost:8080/Rivora/`. If you rename the project folder, update the three `ErrorDocument` paths in `.htaccess` to match it.

## phpMyAdmin verification

After registering or using the forum, select `rivora_db` in phpMyAdmin. Inspect `users`, `discussions`, `replies`, `discussion_votes`, `bookmarks`, `reports`, `notifications`, `attachments`, `login_attempts`, `discussion_views`, and `audit_logs`. Form actions write to MySQL; the browser only stores the optional theme preference.

## Demonstration data

Presentation accounts, discussions, replies, uploads, SQL backups, and verification screenshots are local data and are not included in the public repository. Register accounts and create demonstration content through the website in the intended environment.

Create the first administrator from a local terminal after configuring the database. From PowerShell:

```powershell
$env:APP_ENV = 'local'
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\Rivora\tools\create-admin.php'
Remove-Item Env:APP_ENV
```

The setup script only runs under PHP CLI, checks that `APP_ENV=local`, and prompts for the account details. It does not contain a built in administrator password.

## Password recovery

For email delivery, configure PHP's native `mail()` transport and set `RIVORA_MAIL_FROM` to a valid sender address. `RIVORA_MAIL_FROM_NAME` optionally changes the display name (default: `Rivora`). On XAMPP for Windows, configure the SMTP relay in the active `php.ini`; on hosts with a local mail service, configure that service to deliver mail. Delivery is limited to three reset requests per active account in 15 minutes. The public response stays generic and never contains a reset token. Successful resets invalidate existing sessions and remember-me tokens through the additive `002_auth_version` migration.

For local development when mail delivery is unavailable, set `APP_ENV=local` and `RIVORA_SHOW_RESET_LINK=1` in the Apache/PHP environment to display the generated URL. Keep this flag off outside local development. Reset tokens are stored only as SHA-256 hashes, expire after 30 minutes, and can be used once.

## Development checks

Install development tools with `composer install` and browser test tools with `npm ci`. Run `composer test` for unit tests, `composer cs` for PSR-12 checks in maintained modules, `composer analyse` for PHPStan checks, and `npm run test:e2e` for Chromium journeys and automated accessibility checks. Database integration and browser tests require an isolated database named exactly `rivora_test`; CI creates a CRUD-only app account, a separate migration account, and synthetic users/discussions in that database only. The CI seed helpers require explicit flags and reject any database except `rivora_test`. Composer and npm dependencies are development-only; the application has no runtime package dependencies. Never point automated tests at the presentation database.

## Known limitations

- Password reset links require an explicitly enabled local development display; email delivery is not configured.
- Remember me is not enabled; session sign in is used.
- Posts are plain text, and user supplied links are shown as text rather than rendered HTML.
- Uploaded avatars and discussion images accept JPG, PNG, and WebP only.
- The `.htaccess` error page paths assume the project folder is named `Rivora`.
