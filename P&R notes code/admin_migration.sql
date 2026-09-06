-- Admin Panel Authentication Migration
-- ============================================================
-- Adds columns to the users table to support the new admin
-- authentication flow:
--   1. Admin login code (hashed)
--   2. Email verification tracking
--   3. Email verification code + expiry
--
-- Run this ONCE on an existing database:
--   mysql -u root -p pr_notes < admin_migration.sql
-- Or run the whole thing in phpMyAdmin's SQL tab.

USE pr_notes;

-- Admin's personal login CODE (hashed with password_hash).
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS admin_code_hash VARCHAR(255) NULL AFTER password;

-- Whether the admin's email has been verified.
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS email_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER is_admin;

-- Hashed 6-digit email verification code + expiry.
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS verification_code_hash VARCHAR(255) NULL AFTER email_verified;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS verification_expires_at DATETIME NULL AFTER verification_code_hash;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS is_blocked TINYINT(1) NOT NULL DEFAULT 0 AFTER is_admin;

ALTER TABLE notes
  ADD COLUMN IF NOT EXISTS rejection_feedback TEXT NULL AFTER status;
