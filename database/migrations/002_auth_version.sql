-- Incremented after password changes to invalidate sessions issued with an older value.
ALTER TABLE users
    ADD COLUMN auth_version BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER password_hash;
