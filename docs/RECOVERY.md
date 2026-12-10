# Database backup and recovery

This guide favors preserving the original data. Do not reset XAMPP, delete `ibdata1`, redo logs, Aria logs, database directories or dumps. Do not run destructive repair commands or change unrelated databases.

## Backup before a migration or recovery attempt

1. In phpMyAdmin export only `rivora_db` as SQL, or use `mysqldump` against the database while MariaDB is healthy.
2. Save the file outside `htdocs`, for example `C:\xampp\backups\Rivora\rivora_db-before-change.sql`.
3. Calculate a SHA-256 hash and record the file size. Keep the original backup unchanged.
4. Verify the dump by restoring it to a new isolated instance/database and checking its tables and representative row counts. Do not restore over the source.

Example PowerShell hash:

```powershell
Get-FileHash 'C:\xampp\backups\Rivora\rivora_db-before-change.sql' -Algorithm SHA256
```

Example command-line export (replace the account and paths; `-p` prompts for a password):

```powershell
New-Item -ItemType Directory -Force 'C:\xampp\backups\Rivora' | Out-Null
& 'C:\xampp\mysql\bin\mysqldump.exe' --host=127.0.0.1 --port=3306 --user=root -p --single-transaction --no-create-db --result-file='C:\xampp\backups\Rivora\rivora_db-before-change.sql' rivora_db
```

Check the command exit code and verify the resulting dump; do not treat a file's existence as a valid backup.

## Restore verification

Restore into a separate instance or a newly created `rivora_restore_check` database with a privileged local account. Keep the original `rivora_db` untouched. Select only the dump's application tables and verify schema versions, table counts and representative synthetic records. Run `mysqlcheck --check` on the restored copy if available. Do not run `DROP DATABASE`, overwrite a destination, or import the legacy export into an existing presentation database.

## Safe migration recovery

The migration runner takes a per-database lock and records checksums. If it stops partway through:

1. Save the exact error output and preserve a fresh backup.
2. Inspect `schema_migrations` and the affected table/column in phpMyAdmin or with read-only SQL.
3. Check whether a DDL statement committed before the failure; MariaDB DDL is not generally rolled back as a transaction.
4. Do not edit a migration that has already been recorded. Resolve the specific partial state, then use a new additive migration if a schema correction is needed.
5. Rerun only after the target database and migration state are confirmed.

## Known local MariaDB failure

The XAMPP MariaDB 10.4.32 log records a crash at **9 December 2026 17:09:05** while executing:

```sql
SELECT COUNT(*) FROM `rivora_db`.`password_resets`
```

It failed to read 16,384 bytes at offset 81,920 (zero bytes returned), reported Windows OS error 203 and MariaDB error 403, then logged `File (unknown)` and a server exception. The engine did not identify the source tablespace/file, so the affected physical file cannot be confirmed from that log. Earlier logs report `ibdata1` not writable. Aria recovery later completed successfully; the current issue is the InnoDB read/write failure, not an unresolved Aria recovery log.

The C: volume had about 64.7 GB free during this review, so low disk space was not indicated. A regular foreground start from the restricted session was denied write access to `aria_log_control`, `ibdata1` and the XAMPP error log; a normal startup log showed Aria recovery and InnoDB initialization but the service did not remain verifiably available across checks. The XAMPP data directory ACL/service identity could not be conclusively established from this session. No ACL was changed and no engine files were removed.

The known crash happened on a query naming `rivora_db.password_resets`, but that does not prove the damaged file belongs to Rivora. The physical file was reported as unknown; no conclusion that another database or Rivora caused the crash is justified. The separate verified SQL backup remains outside the web root.

## When startup or reads fail

- Stop repeated service starts and application requests once a crash recurs; preserve the exact error log and minidump.
- Check free space, file attributes, directory/file ACLs, service account, port conflicts and XAMPP configuration without changing them.
- Keep `ibdata1`, redo logs and Aria files intact. Do not move files between database directories.
- Use the existing verified SQL backup to create a fresh isolated test database; leave the original datadir and unrelated databases untouched.
- Escalate to a MariaDB recovery specialist before any forced recovery or file-level repair. No destructive repair is authorized by these instructions.
