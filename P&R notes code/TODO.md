# Admin Portal Overhaul — Task Tracker

## Goal
Rework the admin authentication flow so that:
1. First-time admin registers, gets a verification **link** sent to their real email.
2. Clicking the link verifies the email and leads to setting up an admin login code.
3. After confirming the code, admin is taken to the login page.
4. Admin logs in (username/password OR login code) → dashboard.
5. Forgot password sends a real reset code (SMTP), expires in 1 minute, old codes invalidated, no demo codes.
6. Admin cannot access anything without logging in.
7. Login code can be changed from Settings (already exists).

## Steps
- [x] config.php: Add SMTP admin verification-link sender + SMTP admin reset-code sender
- [x] admin/register.php: Switch to link-based email verification (no demo code)
- [x] admin/verify_email.php: Support email-link verification, remove demo code display
- [x] admin/setup_code.php: Let admin set their own login code, then redirect to login page
- [x] admin/forgot_password.php: SMTP reset, 1-min expiry, invalidate old codes, no demo codes
- [x] admin/login.php: Confirm verification gate stays enforced
- [x] Verify both deployed + working copies updated and synced
- [x] Final test of full admin flow (SMTP confirmed working — reset code + verify link sent successfully)
- [x] Deleted all non-admin users (kept admin account) and cleaned up related records
- [x] Removed all temporary test/inspection/deletion scripts
- [x] Fixed invalid email verification link (`http:///blackproject/...`) by using absolute URLs via `absolute_base_url()`
- [x] Created `view_pdf.php` inline PDF streamer (Content-Disposition: inline) so PDFs render in the browser instead of downloading
- [x] Created `admin/view_note.php` admin-only in-panel note viewer (any status, with approve/reject/block + download)
- [x] Updated `admin/notes.php` + `admin/dashboard.php` View links to open the admin viewer
- [x] Updated user `note.php` iframe to use `view_pdf.php` (fixes blank page + forced download)
- [x] Integrated PDF.js inline canvas viewer (no browser download-toolbar) into `note.php` + `admin/view_note.php`
- [x] Added `vendor/pdfjs/pdf.min.js` + `pdf.worker.min.js` (downloaded locally) and `js/pdf-viewer.js`
- [x] Added `.pdf-canvas-wrap` + `.toolbar-btn` CSS with prev/next page controls
- [x] Configured real SMTP (smtp.gmail.com) so signup verification + forgot-password reset codes reach real inboxes

