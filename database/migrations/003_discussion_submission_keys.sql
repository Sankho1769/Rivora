-- Make retries of a discussion submission idempotent for its author.
ALTER TABLE discussions
    ADD COLUMN submission_key CHAR(64) NULL AFTER content,
    ADD UNIQUE KEY uq_discussions_user_submission (user_id, submission_key);
