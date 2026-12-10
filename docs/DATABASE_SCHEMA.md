# Database schema

The application schema is defined by [`database/migrations/`](../database/migrations/) and the fresh-install snapshot [`database/schema.sql`](../database/schema.sql). All application tables use InnoDB and `utf8mb4_unicode_ci`.

## Entity relationships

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
    USERS o|--o{ NOTIFICATIONS : acts
    DISCUSSIONS ||--o{ ATTACHMENTS : includes
    USERS ||--o{ ATTACHMENTS : uploads
    USERS ||--o{ REPORTS : files
    DISCUSSIONS o|--o{ REPORTS : is_target
    REPLIES o|--o{ REPORTS : is_target
    USERS o|--o{ REPORTS : reviews
    DISCUSSIONS ||--o{ DISCUSSION_VIEWS : counts
    USERS o|--o{ PASSWORD_RESETS : resets
    USERS o|--o{ REMEMBER_TOKENS : remembers
    USERS o|--o{ AUDIT_LOGS : acts
```

## Tables

| Table | Main columns and purpose | Constraints and indexes |
| --- | --- | --- |
| `users` | Identity, `password_hash`, avatar, bio, role, status, timestamps, `auth_version` | Unique username/email; indexes on status/name and creation time |
| `categories` | Name, slug, description, icon and visibility status | Unique name and slug |
| `discussions` | Author/category IDs, title, slug, body, counts, pinned/locked/status flags, soft-delete timestamp, submission key | Unique slug; unique author/submission key; FKs to users/categories; public/category/author/pin indexes |
| `replies` | Discussion/author IDs, optional parent reply, body, timestamps and soft-delete timestamp | FKs to discussion, user and parent; discussion/user/parent indexes |
| `discussion_votes` | User, discussion, vote type and timestamps | Vote check is `-1` or `1`; unique user/discussion pair; discussion/type index |
| `bookmarks` | User, discussion and creation time | Unique user/discussion pair; user/time index |
| `notifications` | Recipient, optional actor/discussion, type, message, read flag and time | FKs preserve references with cascade or `SET NULL`; inbox index |
| `reports` | Reporter, optional discussion/reply, reason, description, status and reviewer | FKs; status/time and target indexes |
| `attachments` | Discussion/user, generated file name/path, MIME type, size and time | FKs; discussion index |
| `password_resets` | User, SHA-256 token hash, expiry, use time and creation time | Unique token hash; expiry/use index |
| `login_attempts` | Normalized identifier, IP, time and success flag | Identifier/time/success and IP/time/success indexes |
| `remember_tokens` | User, selector, token hash, expiry and creation time | Unique selector; expiry index |
| `audit_logs` | Optional actor, action, entity type/ID, JSON detail and time | Actor FK; entity/time and actor/time indexes |
| `discussion_views` | Discussion, daily visitor hash and view date | Unique discussion/visitor/day; date/discussion index |
| `schema_migrations` | Version, filename, SHA-256 checksum and applied time | Created by the migration runner; primary key on version |

`schema_migrations` is created by `tools/migrate.php`; it is not part of the 14 application tables created by the baseline schema snapshot.

## Foreign-key behavior and deletion

- Deleting a discussion cascades to its replies, votes, bookmarks, attachments and view rows where specified by the FK.
- Reply rows use `deleted_at` for application deletion. A deleted parent reply is retained; a physical parent removal sets child `parent_reply_id` to `NULL`.
- Discussion deletion in the UI sets `deleted_at` and changes its status; it does not immediately remove the discussion row.
- User deletion is generally restricted where authored content or reports must retain an owner. Notification actors, report reviewers and audit actors may become `NULL`.
- Report targets use `SET NULL`, preserving the report if the target is removed.

## Migrations and safety

| Version | Change |
| --- | --- |
| `001_initial_schema.sql` | Creates the 14 application tables and inserts the built-in categories idempotently |
| `002_auth_version.sql` | Adds the session-revocation version to users |
| `003_discussion_submission_keys.sql` | Adds the discussion submission key and unique author/key index |

The CLI-only runner accepts only `rivora_db` or `rivora_test`, verifies the selected database, obtains a per-database advisory lock, refuses an existing schema without recorded migration history unless explicitly allowed, and stores file checksums. It applies statements in order. MariaDB DDL can auto-commit, so a failed migration may require inspection before rerunning; do not edit an already-applied migration. Runtime web credentials should have only `SELECT`, `INSERT`, `UPDATE` and `DELETE`; a separate migration account has DDL permission for this one database.

`database/schema.sql` is the complete schema snapshot for an empty database. Use it instead of the migration series on that database. To bring a verified existing database forward, first make and verify a backup, then use the migration runner and its documented existing-schema guard.

## Transactions and idempotency

Password-reset creation and redemption use transactions; redemption locks the token row with `FOR UPDATE`, updates the password, marks the token used and removes remember tokens together. Discussion creation is idempotent per author and one-use token. Vote and bookmark writes are single-statement desired-state upserts/deletes protected by unique keys. Ordinary PHP page writes are not all wrapped in multi-table transactions, so changes spanning multiple rows should be reviewed as application behavior rather than assumed atomic.

## Verify with phpMyAdmin

Open phpMyAdmin, select `rivora_db`, then inspect the relevant tables: `users`, `discussions`, `replies`, `discussion_votes`, `bookmarks`, `notifications`, `reports`, `attachments` and `audit_logs`. For safe public screenshots, query only synthetic columns; never display `users.password_hash`, reset-token data, live email addresses or private account rows. Historical examples are linked from the [screenshot index](README.md#historical-screenshots).
