-- P&R Notes — Consolidated Database Schema
-- ============================================================
-- This is the SINGLE source of truth for the pr_notes database.
-- It includes everything the main site AND the admin panel need
-- (notes.status, comments.status, reports.status), so there is
-- no longer any need for a separate migrate_admin_panel.sql.
--
-- Import: mysql -u root -p < schema.sql

CREATE DATABASE IF NOT EXISTS pr_notes CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pr_notes;

-- ---------------------------------------------------------------
-- Users
-- ---------------------------------------------------------------
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    username VARCHAR(60) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    admin_code_hash VARCHAR(255) NULL,
    is_admin TINYINT(1) NOT NULL DEFAULT 0,
    email_verified TINYINT(1) NOT NULL DEFAULT 0,
    verification_code_hash VARCHAR(255) NULL,
    verification_expires_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- Subjects (used to populate the "Subject" dropdown on Upload page
-- and to group notes on the Notes page)
-- ---------------------------------------------------------------
CREATE TABLE subjects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    semester TINYINT NOT NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- Notes
-- ---------------------------------------------------------------
CREATE TABLE notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    subject_id INT NOT NULL,
    semester TINYINT NOT NULL,
    description TEXT,
    file_path VARCHAR(255) NOT NULL,
    uploaded_by INT NOT NULL,
    status ENUM('pending','approved','rejected','blocked') NOT NULL DEFAULT 'pending',
    upload_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- Comments
-- ---------------------------------------------------------------
CREATE TABLE comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    note_id INT NOT NULL,
    user_id INT NOT NULL,
    comment_text TEXT NOT NULL,
    status ENUM('visible','hidden') NOT NULL DEFAULT 'visible',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- Reports (report a note - flagged for admin review)
-- ---------------------------------------------------------------
CREATE TABLE reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    note_id INT NOT NULL,
    user_id INT NOT NULL,
    reason VARCHAR(255) NOT NULL,
    status ENUM('pending','resolved') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- Password Reset Requests (forgot password — email code restore)
-- ---------------------------------------------------------------
CREATE TABLE password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email (email)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- Seed data: Semester 1 subjects (matches the screenshot)
-- ---------------------------------------------------------------
INSERT INTO subjects (name, semester) VALUES
('Computer Fundamental', 1),
('Programming in C', 1),
('Mathematics I', 1),
('Digital Logic', 1),
('Hardware Workshop', 1),
('Professional Communication', 1),
('Ethics', 1),
('Data Structure', 2);

-- ---------------------------------------------------------------
-- Creating your first admin account
-- ---------------------------------------------------------------
-- 1. Go to register.php on the site and create a normal account
--    (e.g. username "admin").
-- 2. Then run the query below to promote that account to admin,
--    so it can access admin/approve.php and approve/reject notes:
--
--    UPDATE users SET is_admin = 1 WHERE username = 'admin';
