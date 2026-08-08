# TODO

## Landing Page Task

- [x] Analyze current access control (read files)
- [x] Plan: make index.php a public landing page, keep other sections login-protected
- [x] Make index.php a public landing page (remove `require_login()`)
- [x] Test: browse home logged-out → landing page; click Notes/Uploads/About → login

## Admin Real-time Validation

- [x] Analyze admin login/register pages (standalone, no main.js)
- [x] Plan: add inline real-time client-side validation mirroring user portal
- [x] Add real-time validation to admin/register.php (full name, email, username, password, confirm)
- [x] Add real-time validation to admin/login.php (identity, password, admin code)
- [x] Run php -l on both files; copy to XAMPP htdocs and test
- [x] Fix: real-time errors now show as visible inline messages (were only on submit before)
