-- ============================================================
-- IMPORTANT: The admin panel schema has been CONSOLIDATED.
-- ============================================================
--
-- There is now only ONE database schema file: schema.sql
-- (in the same folder). It already contains everything the
-- admin panel needs:
--
--   * notes.status  = ENUM('pending','approved','rejected','blocked')
--   * comments.status = ENUM('visible','hidden')
--   * reports.status  = ENUM('pending','resolved')
--
-- This separate migrate_admin_panel.sql file is no longer
-- needed. Do NOT run it as a migration.
--
-- Recommended setup:
--   1. Import schema.sql once:
--        mysql -u root -p < schema.sql
--   2. Existing databases created before the admin panel was
--      added can simply run the ALTER statements below (only
--      if those columns are missing). Otherwise skip them.
--
-- For fresh installs, just use schema.sql.
-- ============================================================

USE pr_notes;

-- Optional: only run these if you have an OLD pre-admin database
-- and the columns are missing. For new installs these are already
-- part of schema.sql, so running them is harmless/no-op only if
-- columns already exist.

ALTER TABLE notes
  MODIFY status ENUM('pending','approved','rejected','blocked') NOT NULL DEFAULT 'pending';

ALTER TABLE comments
  ADD COLUMN status ENUM('visible','hidden') NOT NULL DEFAULT 'visible' AFTER comment_text;

ALTER TABLE reports
  ADD COLUMN status ENUM('pending','resolved') NOT NULL DEFAULT 'pending' AFTER reason;

-- Promote an existing account to admin (run once, replace the username):
-- UPDATE users SET is_admin = 1 WHERE username = 'admin';
