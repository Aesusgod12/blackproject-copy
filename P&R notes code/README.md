# P&R Notes — Setup Guide

A student notes-sharing platform for TU BCA (Home, Notes, Uploads, About us) built with
PHP, MySQL, HTML, CSS and JavaScript, matching your provided design.

## 1. Requirements
- PHP 8.x with the `mysqli` extension
- MySQL / MariaDB
- A local server stack such as XAMPP, WAMP, MAMP, or Laragon

## 2. Install
1. Copy the whole `pr_notes` folder into your server's web root
   (e.g. `htdocs/pr_notes` for XAMPP).
2. Create the database by importing the **single consolidated** `schema.sql`:
   ```
   mysql -u root -p < schema.sql
   ```
   This creates the `pr_notes` database with the `users`, `subjects`,
   `notes`, `comments` and `reports` tables, plus the Semester 1 subjects
   shown in your screenshot (Computer Fundamental, Programming in C,
   Mathematics I, Digital Logic, Hardware Workshop, Professional
   Communication, Ethics) and Data Structure for Semester 2.
   > The schema already includes everything the admin panel needs
   > (`notes.status`, `comments.status`, `reports.status`). There is no
   > separate `migrate_admin_panel.sql` migration required for fresh
   > installs — the file is kept only as a note for very old databases.
3. Open `config.php` and adjust `$DB_HOST / $DB_USER / $DB_PASS` if your
   MySQL credentials differ from the XAMPP defaults (root / no password).
4. Make sure the `uploads/` folder is writable by PHP:
   ```
   chmod 775 uploads
   ```
5. Visit `http://localhost/pr_notes/` in your browser.

## 3. How the flow matches your design
- **Login required for all pages.** The site is fully login-gated: you
  must sign up and log in before you can browse any section (Home, Notes,
  Note detail, About, Uploads). Only `login.php`, `register.php` and the
  admin login remain accessible without logging in. If you try to visit a
  protected page while logged out, you are redirected to `login.php` and
  returned to the exact page after logging in.
- **Home** (`index.php`) — requires login.
- **Notes** (`notes.php`) — requires login. If not logged in, links to
  Notes redirect to `login.php`; from there a user can register
  (`register.php`) or log in (`login.php`). Notes are grouped by
  semester with a search box and semester dropdown, exactly like the
  screenshot.
- **Note detail** (`note.php?id=`) — requires login. PDF preview panel,
  note info sidebar, Download Note button, Report button, and a comments
  section people can post to.
- **Uploads** (`upload.php`) — logged-in users submit a PDF; it is
  saved with `status = 'pending'`. It will **not** appear on the Notes
  page until an admin approves it. The page also lists "My
  Submissions" with a status badge (Pending / Approved / Rejected).
- **Admin approval** (`admin/approve.php`) — only visible to accounts
  with `is_admin = 1`. Lets the admin approve or reject pending notes;
  once approved, the note is instantly published to the Notes page.
- **About us** (`about.php`) — requires login. Mission/vision/values,
  "How It Works" steps, and platform stats.

## 3b. Signup & Login validation
- **Full Name**: letters, spaces, hyphens and apostrophes only — numbers
  are **not** allowed.
- **Email**: must be a valid, real email address. The server checks the
  format with `FILTER_VALIDATE_EMAIL`, verifies the domain exists via
  DNS MX/A records, **and then performs a real SMTP mailbox check**
  (`smtp_verify_mailbox()` in `config.php`) — it connects to the
  domain's mail server and issues an `RCPT TO` command to confirm the
  actual mailbox exists. Nonexistent domains or rejected mailboxes are
  blocked. If a mail server blocks or ignores the check (inconclusive),
  the email is still accepted so legitimate signups aren't blocked.
  Emails are stored in lowercase.
- **Username**: 3-20 characters, letters/numbers/underscores only, must
  start with a letter.
- **Password**: at least 8 characters, and must contain at least one
  letter and one number.
- The Sign Up page also has client-side validation (in `js/main.js`)
  that shows inline field errors without changing the layout.

## 4. Forgot Password (email code restore)
1. On the **Log In** page click **"Forgot password?"**.
2. Enter your registered email address. The system looks up your account
   and stores a **6-digit reset code** (hashed) in the `password_resets`
   table that expires in **15 minutes**.
3. The code is sent to your email. If mail delivery isn't configured on
   your local machine (e.g. XAMPP/WAMP `mail()`), the page shows the code
   on screen in **demo mode** so you can still test the flow.
4. On **Reset Password**, enter the 6-digit code and a new password
   (same strength rules as signup: min 8 chars, letter + number).
5. The code is verified, marked single-use, and your password is updated.
   You can then log in with the new password.

### Configuring email sending
- `config.php` defines `MAIL_FROM` (the sender address). Change it to
  your real address.
- For delivery to Gmail/other providers you need SMTP (e.g. PHP Mailer
  with a Gmail App Password), or a mail service on your host. The current
  implementation uses PHP's built-in `mail()`.

## 4b. Account menu (after login)
When logged in, click your avatar (top-right) to open the account menu:
- **Profile** — shows your personal details (name, email, username, role,
  member since) and your upload stats (approved / pending / rejected).
- **My Uploads** — lists every note you've uploaded with its review
  status (Pending / Approved / Rejected / Blocked). Approved notes link
  to their detail page; pending notes show "Pending" until an admin
  approves them.
- **Upload Notes** — go to the upload page.
- **Admin Panel** — only appears for admin accounts.
- **Log Out** — ends your session and returns you to the login screen.

## 5. Creating your first admin account
1. Register a normal account on the site (e.g. username `admin`).
2. Promote it to admin in MySQL:
   ```sql
   UPDATE users SET is_admin = 1 WHERE username = 'admin';
   ```
3. Log back in — you'll now see "Admin Panel" in your account menu
   (top-right avatar), linking to `admin/approve.php`.

## 5. Notes on security
- Passwords are hashed with `password_hash()` / verified with
  `password_verify()`.
- All SQL queries use prepared statements (mysqli) to prevent SQL
  injection.
- Uploaded files are restricted to `.pdf`, renamed with a unique
  server-side name, and capped at 20MB.
- All page output is escaped with `htmlspecialchars()` via the `e()`
  helper to prevent XSS.

## 6. File structure
```
pr_notes/
├── admin/approve.php      Admin: approve/reject pending notes
├── css/style.css          All styling (matches your screenshots)
├── js/main.js             Password toggle, drag&drop upload, semester auto-fill
├── includes/header.php    Shared header/nav
├── includes/footer.php    Shared footer
├── uploads/                Uploaded PDF files (created automatically)
├── config.php              DB connection + session/auth helpers
├── schema.sql               Database schema + seed subjects
├── index.php                Home
├── register.php              Create Account
├── login.php                  Log In
├── forgot_password.php        Request a 6-digit reset code by email
├── reset_password.php         Enter the code and set a new password
├── logout.php
├── profile.php                User profile + upload stats
├── my-uploads.php             User's uploaded notes with status
├── notes.php                    All Notes (login required)
├── note.php                      Note detail: viewer, comments, report, download
├── download.php                    Serves the PDF as an attachment
├── upload.php                       Upload Notes + "My Submissions"
└── about.php                         About Us
```
