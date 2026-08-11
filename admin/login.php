<?php
require_once '../config.php';

if (is_admin()) { header('Location: dashboard.php'); exit; }

$errors = [];
$success = $_SESSION['flash_admin_success'] ?? '';
unset($_SESSION['flash_admin_success']);
$identity = '';

// Determine if any verified admin exists yet.
$adminCount = (int)$conn->query("SELECT COUNT(*) c FROM users WHERE is_admin = 1 AND email_verified = 1")->fetch_assoc()['c'];

// If NO verified admin exists yet, show the registration panel first.
$showRegister = ($adminCount === 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = $_POST['mode'] ?? 'credentials'; // 'credentials' or 'code'

    if ($mode === 'code') {
        // ---- Login with Admin Login Code ----
        $code = trim($_POST['admin_code'] ?? '');
        if ($code === '') {
            $errors[] = 'Please enter your admin login code.';
        } else {
            // Find the admin whose login code matches (supports multiple admins).
            $res = $conn->query("SELECT id, full_name, username, admin_code_hash FROM users WHERE is_admin = 1 AND email_verified = 1");
            $matched = null;
            while ($row = ($res ? $res->fetch_assoc() : null)) {
                if (!empty($row['admin_code_hash']) && password_verify($code, $row['admin_code_hash'])) {
                    $matched = $row;
                    break;
                }
            }
            if (!$matched) {
                $errors[] = 'Invalid admin login code.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id']   = $matched['id'];
                $_SESSION['full_name'] = $matched['full_name'];
                $_SESSION['username']  = $matched['username'];
                $_SESSION['is_admin']  = true;
                header('Location: dashboard.php');
                exit;
            }
        }
    } else {
        // ---- Login with Username/Email + Password ----
        $identity = trim($_POST['identity'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($identity === '' || $password === '') {
            $errors[] = 'Please enter your username/email and password.';
        } else {
            $stmt = $conn->prepare("SELECT id, full_name, username, password, is_admin, email_verified FROM users WHERE (email=? OR username=?)");
            $stmt->bind_param('ss', $identity, $identity);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                if (password_verify($password, $user['password']) && $user['is_admin']) {
                    if (!$user['email_verified']) {
                        // Not verified yet → send code and go to verification.
                        $vcode = generate_numeric_code(6);
                        store_verification_code($user['id'], $vcode, 900);
                        send_admin_verification_code($user['email'], $user['full_name']);
                        session_regenerate_id(true);
                        $_SESSION['user_id']   = $user['id'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['username']  = $user['username'];
                        $_SESSION['is_admin']  = true;
                        $_SESSION['pending_vcode'] = $vcode;
                        header('Location: verify_email.php');
                        exit;
                    }
                    session_regenerate_id(true);
                    $_SESSION['user_id']   = $user['id'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['username']  = $user['username'];
                    $_SESSION['is_admin']  = true;
                    header('Location: dashboard.php');
                    exit;
                }
            }
            $errors[] = 'Invalid credentials, or this account does not have admin access.';
            $stmt->close();
        }
    }
}

$page_title = 'Admin Login';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login | P&amp;R Notes</title>
<link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.css">
<link rel="stylesheet" href="<?php echo BASE_URL; ?>admin/css/admin.css">
</head>
<body>
<div class="admin-login-page">

  <div class="admin-login-brand">
    <div class="admin-login-brand-row">
      <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
        <polygon points="50,8 90,78 10,78" fill="none" stroke="#e0332f" stroke-width="6"/>
        <polygon points="50,92 10,22 90,22" fill="none" stroke="#e0332f" stroke-width="6"/>
        <circle cx="50" cy="50" r="20" fill="#ffffff"/>
        <text x="50" y="55" font-size="13" font-weight="700" text-anchor="middle" fill="#e0332f" font-family="Arial">P&amp;R</text>
      </svg>
      <span>P&amp;R Notes</span>
    </div>
    <small>Admin Panel</small>
  </div>

  <div class="admin-login-card">
    <div class="admin-login-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
    </div>
    <h1>Admin Login</h1>
    <p>Log in with your username/email + password, or your admin login code.</p>

    <?php if ($success): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php if ($errors): ?>
      <div class="alert alert-error"><?php foreach ($errors as $err) echo e($err).'<br>'; ?></div>
    <?php endif; ?>

    <?php if ($showRegister): ?>
      <div class="alert alert-info" style="background:rgba(109,91,255,.12);border:1px solid rgba(124,108,255,.3);color:#b7c0ff;border-radius:12px;padding:14px;margin-bottom:20px;font-size:.9rem;">
        No admin account exists yet. Please <a href="register.php" style="color:#8b9bff;font-weight:700;">register the first admin</a> to get started. Once registered, you'll create your admin login code and verify your email.
      </div>
    <?php endif; ?>

    <form method="POST" id="credentialsForm">
      <input type="hidden" name="mode" value="credentials">
      <div class="form-group">
        <label>Username or Email</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          <input type="text" name="identity" placeholder="Enter username or email" value="<?php echo e($identity); ?>" required autofocus>
        </div>
        <div class="field-error" data-for="identity"></div>
      </div>
      <div class="form-group">
        <label>Password</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          <input type="password" name="password" id="pw1" placeholder="Enter your password" required>
          <button type="button" class="toggle-eye" onclick="togglePw('pw1',this)">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8b93a7" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
        <div class="field-error" data-for="password"></div>
      </div>
      <div class="admin-login-options">
        <label><input type="checkbox"> Remember me</label>
        <a href="forgot_password.php">Forgot password?</a>
      </div>
      <button type="submit" class="admin-btn-primary">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
        Login
      </button>
    </form>

    <div class="admin-login-divider">OR</div>

    <form method="POST" id="codeForm" style="display:none;">
      <input type="hidden" name="mode" value="code">
      <div class="form-group">
        <label>Admin Login Code</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
<input type="text" name="admin_code" placeholder="Enter your admin code" required>
        </div>
        <p class="hint-text">Forgot your code? Log in with username/password, then change it in Settings.</p>
        <div class="field-error" data-for="admin_code"></div>
      </div>
      <button type="submit" class="admin-btn-primary">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        Login with Code
      </button>
    </form>

    <button type="button" class="admin-btn-outline" id="toggleModeBtn" onclick="toggleLoginMode()">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
      Login with Admin Code
    </button>
  </div>

  <div class="admin-login-foot">
    &copy; <?php echo date('Y'); ?> P&amp;R Notes. All rights reserved.
    <span>Made with &#9825; for TU BCA student.</span>
  </div>
</div>

<script>
function togglePw(inputId, btn) {
  const input = document.getElementById(inputId);
  if (!input) return;
  input.type = input.type === 'password' ? 'text' : 'password';
}
function toggleLoginMode() {
  const credForm = document.getElementById('credentialsForm');
  const codeForm = document.getElementById('codeForm');
  const btn = document.getElementById('toggleModeBtn');
  const usingCode = codeForm.style.display !== 'none';
  credForm.style.display = usingCode ? '' : 'none';
  codeForm.style.display = usingCode ? 'none' : '';
  btn.innerHTML = usingCode
    ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg> Login with Admin Code'
    : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg> Login with Username &amp; Password';
}

// ---- Real-time client-side validation (visible inline errors) ----
document.addEventListener('DOMContentLoaded', function () {
  // Show/hide the inline error message + red border for a field.
  function showError(input, msg) {
    if (!input) return;
    const errEl = document.querySelector('.field-error[data-for="' + input.name + '"]');
    if (msg) {
      input.classList.add('input-invalid');
      if (errEl) { errEl.textContent = msg; errEl.classList.add('visible'); }
    } else {
      input.classList.remove('input-invalid');
      if (errEl) { errEl.textContent = ''; errEl.classList.remove('visible'); }
    }
  }

  // Credentials form: username/email + password
  const credForm = document.getElementById('credentialsForm');
  if (credForm) {
    const identityInput = credForm.querySelector('input[name="identity"]');
    const pwInput = credForm.querySelector('input[name="password"]');

    // Identity: email format if it contains '@', otherwise username format.
    if (identityInput) {
      const identityCheck = function () {
        const v = identityInput.value.trim();
        if (v === '') { showError(identityInput, ''); return; }
        if (v.indexOf('@') !== -1) {
          if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) {
            showError(identityInput, 'Please enter a valid email address (e.g. name@example.com).');
          } else {
            showError(identityInput, '');
          }
        } else {
          if (!/^[A-Za-z][A-Za-z0-9_]{2,19}$/.test(v)) {
            showError(identityInput, 'Please enter a valid username (3-20 chars, letters/numbers/underscores, starting with a letter) or your email.');
          } else {
            showError(identityInput, '');
          }
        }
      };
      identityInput.addEventListener('input', identityCheck);
      identityInput.addEventListener('blur', identityCheck);
    }

    // Password: must not be empty.
    if (pwInput) {
      const pwCheck = function () {
        if (pwInput.value === '') {
          showError(pwInput, 'Please enter your password.');
        } else {
          showError(pwInput, '');
        }
      };
      pwInput.addEventListener('input', pwCheck);
      pwInput.addEventListener('blur', pwCheck);
    }

    // Block submission while any field is invalid, focus the first one.
    credForm.addEventListener('submit', function (e) {
      const firstInvalid = credForm.querySelector('.field-error.visible');
      if (firstInvalid) {
        e.preventDefault();
        e.stopPropagation();
        const input = credForm.querySelector('input[name="' + firstInvalid.getAttribute('data-for') + '"]');
        if (input) input.focus();
      }
    });
  }

  // Code form: admin login code
  const codeForm = document.getElementById('codeForm');
  if (codeForm) {
    const codeInput = codeForm.querySelector('input[name="admin_code"]');
    if (codeInput) {
      const codeCheck = function () {
        const v = codeInput.value.trim();
        if (v === '') { showError(codeInput, ''); return; }
        if (v.length < 6) {
          showError(codeInput, 'Admin login code must be at least 6 characters.');
        } else {
          showError(codeInput, '');
        }
      };
      codeInput.addEventListener('input', codeCheck);
      codeInput.addEventListener('blur', codeCheck);
    }
    codeForm.addEventListener('submit', function (e) {
      const firstInvalid = codeForm.querySelector('.field-error.visible');
      if (firstInvalid) {
        e.preventDefault();
        e.stopPropagation();
        const input = codeForm.querySelector('input[name="' + firstInvalid.getAttribute('data-for') + '"]');
        if (input) input.focus();
      }
    });
  }
});
</script>
</body>
</html>
