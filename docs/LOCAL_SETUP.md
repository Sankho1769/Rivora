# Local setup

This guide is for a new local installation. Do not import or migrate over an existing database until its owner has made and verified an external backup. The original XAMPP MariaDB in the current workstation is unavailable; see [recovery notes](RECOVERY.md).

## Requirements

- Windows with XAMPP (Apache, MySQL/MariaDB, PHP 8.2 or later and phpMyAdmin)
- PHP extensions: `fileinfo`, `mbstring`, `pdo` and `pdo_mysql`
- Composer 2 and Node.js 22/npm for development checks; neither is required to serve the PHP pages after checkout
- Git

## Get the project and dependencies

```powershell
git clone https://github.com/Sankho1769/Rivora.git C:\xampp\htdocs\Rivora
Set-Location C:\xampp\htdocs\Rivora
composer install
npm ci
```

Confirm the XAMPP PHP CLI and required modules:

```powershell
& 'C:\xampp\php\php.exe' -v
& 'C:\xampp\php\php.exe' -m | Select-String 'fileinfo|mbstring|PDO|pdo_mysql'
```

## Create an empty database and least-privilege accounts

Start MySQL in the XAMPP Control Panel. In phpMyAdmin, create `rivora_db` with `utf8mb4_unicode_ci`, or execute the following in a privileged local SQL session after replacing both placeholders with unique local passwords:

```sql
CREATE DATABASE rivora_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'rivora_app'@'127.0.0.1' IDENTIFIED BY 'replace-with-a-local-secret';
GRANT SELECT, INSERT, UPDATE, DELETE ON rivora_db.* TO 'rivora_app'@'127.0.0.1';
CREATE USER 'rivora_migrator'@'127.0.0.1' IDENTIFIED BY 'replace-with-a-different-local-secret';
GRANT ALL PRIVILEGES ON rivora_db.* TO 'rivora_migrator'@'127.0.0.1';
```

The web app uses only `rivora_app`. The CLI migration command uses `rivora_migrator`. Do not grant the application account DDL or global privileges.

Create `config/local.php` (ignored by Git) with the application account settings:

```php
<?php
return [
    'host' => '127.0.0.1',
    'port' => 3306,
    'name' => 'rivora_db',
    'user' => 'rivora_app',
    'password' => 'your-local-app-secret',
];
```

Use your own value for the placeholder. Never commit this file or put credentials in screenshots.

## Choose one schema installation path

### Versioned migrations (recommended for an empty database)

In a PowerShell window, set the migration-account values and run the CLI-only migration runner:

```powershell
$env:RIVORA_MIGRATION_DB_HOST = '127.0.0.1'
$env:RIVORA_MIGRATION_DB_PORT = '3306'
$env:RIVORA_MIGRATION_DB_NAME = 'rivora_db'
$env:RIVORA_MIGRATION_DB_USER = 'rivora_migrator'
$env:RIVORA_MIGRATION_DB_PASSWORD = 'your-local-migration-secret'
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\Rivora\tools\migrate.php'
Remove-Item Env:RIVORA_MIGRATION_DB_HOST,Env:RIVORA_MIGRATION_DB_PORT,Env:RIVORA_MIGRATION_DB_NAME,Env:RIVORA_MIGRATION_DB_USER,Env:RIVORA_MIGRATION_DB_PASSWORD
```

The runner applies versions `001` through `003`, records checksums and is safe to rerun after a completed migration. It refuses an untracked pre-existing schema by default. The `RIVORA_MIGRATION_ALLOW_EXISTING_DB=1` escape hatch is for an inspected, backed-up schema only; it does not make arbitrary schema/data changes safe.

### Schema snapshot

For a fresh empty database, import `database/schema.sql` in phpMyAdmin. This file already represents the current application schema. Do not then apply the numbered migration files to that same database; the snapshot and migration history are alternative installation paths.

## Create an administrator and member accounts

Create the first administrator from a local CLI, not by changing a database row manually:

```powershell
$env:APP_ENV = 'local'
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\Rivora\tools\create-admin.php'
Remove-Item Env:APP_ENV
```

The command prompts for the administrator identity and password and has no built-in credential. Register member accounts at the website. Optional test fixture scripts are explicitly limited to the isolated `rivora_test` database and must not be pointed at presentation data.

## Run Rivora and phpMyAdmin

Start Apache and MySQL from XAMPP. Open:

- App: [http://localhost/Rivora/](http://localhost/Rivora/)
- phpMyAdmin: [http://localhost/phpmyadmin/](http://localhost/phpmyadmin/)

In phpMyAdmin select `rivora_db` and check that categories and the 14 application tables exist. After applying migrations, `schema_migrations` is also present. Do not expose the `users.password_hash`, reset-token or remember-token columns in a public screenshot.

## Troubleshooting

- **Setup/503 page:** check that the selected database server is running and that `config/local.php` has the correct host, port, database name and `rivora_app` credential.
- **Migration refuses existing tables:** stop and inspect the schema; make and verify a backup first. Do not drop/reimport it to bypass the guard.
- **Upload rejected:** confirm PHP's upload limits and use a JPEG, PNG or WebP under the documented size limit.
- **Reset email not delivered:** configure local SMTP; for an isolated local demo only, use the gated development link option.
- **MariaDB `ibdata1`/zero-byte read errors:** stop repeated attempts, preserve engine files and use the safe steps in [Recovery](RECOVERY.md). Do not delete Aria or InnoDB files.
