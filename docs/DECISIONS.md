# Engineering decisions

## D1 — Keep a modular monolith

**Context:** Rivora already runs as a small XAMPP PHP application with stable page URLs and a golden botanical frontend.

**Decision:** Preserve the route-oriented PHP app and extract only cross-cutting or concurrency-sensitive behavior into small `app/` modules.

**Alternatives considered:** Rebuild into a full MVC framework, split into services, or leave all duplicated write logic inline.

**Reasoning:** A modular monolith matches the college-project scale, avoids added runtime dependencies, and keeps setup approachable while providing focused seams for sessions, migrations, logging and idempotent writes.

**Trade-offs:** Request-specific validation and SQL still live in some page handlers. The architecture is less uniform than a complete controller/service/repository design, but smaller to understand and deploy locally.

## D2 — Retain XAMPP and existing URLs

**Context:** The intended users demonstrate the project locally through Apache, MySQL/MariaDB and phpMyAdmin.

**Decision:** Keep the original PHP/MySQL stack, page routes, branding and installation path. Use CI's disposable MariaDB service for independent automated checks.

**Alternatives considered:** Hosted production infrastructure, Docker-only setup, a frontend framework or a new deployment model.

**Reasoning:** None is required for a local college presentation; replacing the environment would add setup work and risk existing behavior.

**Trade-offs:** Local reliability still depends on the installed XAMPP data directory. CI is reproducible but does not repair a developer's MariaDB files.

## D3 — Use separate runtime and migration accounts

**Context:** Web requests need routine row operations; migrations need DDL and must run only from CLI.

**Decision:** Use a CRUD-only `rivora_app` account and a separate, database-scoped migration account. The migration runner accepts only the named Rivora databases and verifies checksums.

**Alternatives considered:** Reuse root credentials in PHP or grant the app global/DDL privileges.

**Reasoning:** The split limits accidental and unauthorized schema changes while keeping migrations reproducible.

**Trade-offs:** Setup requires two credentials and a local SQL privilege step. Migration permissions still cover the selected Rivora schema.

## D4 — Let database constraints guard retries

**Context:** Browser retries and concurrent requests can repeat vote, bookmark or discussion submissions.

**Decision:** Use unique keys, explicit desired-state upserts/deletes and a per-author hash of the one-use discussion submission token.

**Alternatives considered:** Toggle endpoints, in-memory deduplication, a queue or distributed lock.

**Reasoning:** The database is already the source of truth, so its constraints are reliable across PHP workers and process restarts.

**Trade-offs:** New uniqueness rules require additive migrations; the API must send an explicit desired state rather than a blind toggle.

## D5 — Keep session-based authentication

**Context:** Rivora is a same-origin server-rendered site with no separate mobile client.

**Decision:** Use PHP sessions, CSRF tokens, rotated session IDs, bounded idle/absolute expiry and an `auth_version` revocation check.

**Alternatives considered:** Stateless bearer tokens or an external identity provider.

**Reasoning:** Sessions fit the existing web stack and avoid token-management infrastructure.

**Trade-offs:** Cookies require careful local HTTPS configuration outside XAMPP; there is no external identity provider or multi-factor login.

## D6 — Preserve both schema snapshot and migrations

**Context:** New local installations benefit from a simple phpMyAdmin import, while existing installations need incremental updates.

**Decision:** Maintain `database/schema.sql` as the current empty-install snapshot and numbered additive migrations with checksums for controlled updates.

**Alternatives considered:** A single mutable SQL file or mandatory framework migration dependency.

**Reasoning:** It supports both the existing XAMPP workflow and repeatable CI migration tests without adding a framework.

**Trade-offs:** Documentation must make clear that the snapshot and migration series are alternative paths for a fresh database.

## D7 — Do not publish private row screenshots

**Context:** Historical phpMyAdmin captures exist, but some include account names or credential columns.

**Decision:** Publish only database structure and selected synthetic interaction records; omit users/credential tables and mark every capture historical.

**Alternatives considered:** Publish the full verification folder or replace evidence with a mockup.

**Reasoning:** This keeps the evidence genuine while avoiding exposure of account data and avoids implying the unavailable XAMPP database is currently live.

**Trade-offs:** The public gallery is incomplete: mobile/dark-mode and current database captures await a healthy local environment.
