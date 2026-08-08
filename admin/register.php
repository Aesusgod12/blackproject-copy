<?php
require_once '../config.php';
if (is_admin()) { header('Location: dashboard.php'); exit; }

// If an admin account already exists AND is verified, block registration
// (login box only from now on).
$adminExists = $conn->query("SELECT COUNT(*) c FROM users WHERE is_admin = 1 AND email_verified = 1")->fetch_assoc()['c'];
if ((int)$adminExists > 0) {
    header('Location: login.php');
    exit;
}

$errors = [];
$success = '';
$full_name = $email = $username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email     = strtolower(trim($_POST['email'] ?? ''));
    $username  = trim($_POST['username'] ?? '');
    $password  = $_POST['password'] ?? '';
    $confirm   = $_POST['confirm_password'] ?? '';
    $agree     = isset($_POST['agree']);

    if ($full_name === '' || $email === '' || $username === '' || $password === '') {
        $errors[] = 'Please fill in all required fields.';
    }

    // Full Name: must contain letters (letters/spaces/hyphens/apostrophes only).
    if ($full_name !== '' && !preg_match('/^[A-Za-z][A-Za-z\s\'\-]{1,149}$/', $full_name)) {
        $errors[] = 'Full name is invalid. It must contain only letters (no numbers or special characters).';
    }

    // Email: must be a valid, real email format.
    if ($email !== '' && !is_real_email($email)) {
        $errors[] = 'Email is not valid. Please enter a valid email address (e.g. name@example.com).';
    }

    // Username: 3-20 chars, letters/numbers/underscore only, must start with a letter.
    if ($username !== '' && !preg_match('/^[A-Za-z][A-Za-z0-9_]{2,19}$/', $username)) {
        $errors[] = 'Username must be 3-20 characters and may contain only letters, numbers and underscores (must start with a letter).';
    }

    // Password: must contain uppercase + lowercase + symbol + number, min 8 chars.
    if (!$isValidPw = is_valid_admin_password($password)) {
        $errors[] = 'Password must be at least 8 characters and contain a mix of uppercase, lowercase, symbol and number.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }
    if (!$agree) {
        $errors[] = 'You must agree to the Terms and Privacy Policy.';
    }

    if (!$errors) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email=? OR username=?");
        $stmt->bind_param('ss', $email, $username);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $errors[] = 'An account with that email or username already exists.';
        }
        $stmt->close();
    }

    if (!$errors) {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $conn->prepare("INSERT INTO users (full_name, email, username, password, is_admin, email_verified) VALUES (?,?,?,?,1,0)");
        $stmt->bind_param('ssss', $full_name, $email, $username, $hash);
        if ($stmt->execute()) {
            $userId = $stmt->insert_id;
            // Log the new admin in (partially) so verification can proceed.
            $user = $conn->query("SELECT id, full_name, username, is_admin FROM users WHERE id = $userId")->fetch_assoc();
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['username']  = $user['username'];
            $_SESSION['is_admin']  = true;

            // Step 2: create the admin login code.
            $code = generate_admin_code();
            $codeHash = password_hash($code, PASSWORD_BCRYPT);
            $stmt2 = $conn->prepare("UPDATE users SET admin_code_hash = ? WHERE id = ?");
            $stmt2->bind_param('si', $codeHash, $userId);
            $stmt2->execute();

            // Step 3: send email verification code (store hashed).
            $vcode = generate_numeric_code(6);
            store_verification_code($userId, $vcode, 900);
            if (function_exists('send_admin_verification_code')) {
                $mailed = send_admin_verification_code($email, $full_name);
            }

            // Store the generated admin code + verification code in session for display.
            $_SESSION['pending_admin_code'] = $code;
            $_SESSION['pending_vcode'] = $vcode;

            header('Location: verify_email.php');
            exit;
        } else {
            $errors[] = 'Something went wrong. Please try again.';
        }
        $stmt->close();
    }
}

$page_title = 'Admin Registration';
// Standalone admin auth page (no main site header).
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Registration | P&amp;R Notes</title>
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
    <small>Admin Panel — Create Admin Account</small>
  </div>

  <div class="admin-login-card">
    <div class="admin-login-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
    </div>
    <h1>Register Administrator</h1>
    <p>Create the first admin account to manage the platform.</p>

    <?php if ($success): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php if ($errors): ?>
      <div class="alert alert-error"><?php foreach ($errors as $err) echo e($err).'<br>'; ?></div>
    <?php endif; ?>

    <form method="POST" action="register.php" novalidate>
<div class="form-group">
        <label>Full Name</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          <input type="text" name="full_name" placeholder="Enter full name (letters only)" value="<?php echo e($full_name); ?>" required autofocus>
        </div>
        <div class="field-error" data-for="full_name"></div>
      </div>
      <div class="form-group">
        <label>Email Address</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/></svg>
          <input type="email" name="email" placeholder="Enter email address" value="<?php echo e($email); ?>" required>
        </div>
        <div class="field-error" data-for="email"></div>
      </div>
      <div class="form-group">
        <label>Username</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          <input type="text" name="username" placeholder="Choose a username" value="<?php echo e($username); ?>" required>
        </div>
        <div class="field-error" data-for="username"></div>
      </div>
      <div class="form-group">
        <label>Password</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          <input type="password" name="password" id="pw1" placeholder="Create a strong password" required>
          <button type="button" class="toggle-eye" onclick="togglePw('pw1',this)">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8b93a7" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
        <p class="hint-text">Min 8 chars: uppercase + lowercase + symbol + number.</p>
        <div class="field-error" data-for="password"></div>
      </div>
      <div class="form-group">
        <label>Confirm Password</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          <input type="password" name="confirm_password" id="pw2" placeholder="Confirm your password" required>
          <button type="button" class="toggle-eye" onclick="togglePw('pw2',this)">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8b93a7" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
        <div class="field-error" data-for="confirm_password"></div>
      </div>
      <div class="admin-login-options">
        <label><input type="checkbox" name="agree"> I agree to the Terms &amp; Privacy Policy</label>
      </div>
      <button type="submit" class="admin-btn-primary">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
        Register &amp; Continue
      </button>
    </form>

    <div class="admin-login-foot">
      <a href="login.php" style="color:#8b9bff;">Already have an admin account? Log in</a>
    </div>
  </div>
</div>

<script>
function togglePw(inputId, btn) {
  const input = document.getElementById(inputId);
  if (!input) return;
  input.type = input.type === 'password' ? 'text' : 'password';
}

// ---- Real-time client-side validation (visible inline errors) ----
document.addEventListener('DOMContentLoaded', function () {
  const form = document.querySelector('form[action="register.php"]');
  if (!form) return;

  const nameInput = form.querySelector('input[name="full_name"]');
  const emailInput = form.querySelector('input[name="email"]');
  const usernameInput = form.querySelector('input[name="username"]');
  const pwInput = form.querySelector('input[name="password"]');
  const confirmInput = form.querySelector('input[name="confirm_password"]');

  // Show/hide the inline error message + red border for a field.
  function showError(input, msg) {
    if (!input) return;
    const errEl = form.querySelector('.field-error[data-for="' + input.name + '"]');
    if (msg) {
      input.classList.add('input-invalid');
      if (errEl) { errEl.textContent = msg; errEl.classList.add('visible'); }
    } else {
      input.classList.remove('input-invalid');
      if (errEl) { errEl.textContent = ''; errEl.classList.remove('visible'); }
    }
  }

  // Full Name: letters/spaces/hyphens/apostrophes only — NO numbers.
  if (nameInput) {
    const nameCheck = function () {
      const v = nameInput.value.trim();
      if (v === '') { showError(nameInput, ''); return; }
      if (!/^[A-Za-z][A-Za-z\s'\-]{1,149}$/.test(v)) {
        showError(nameInput, 'Full name must contain only letters (no numbers or special characters).');
      } else {
        showError(nameInput, '');
      }
    };
    nameInput.addEventListener('input', nameCheck);
    nameInput.addEventListener('blur', nameCheck);
  }

  // Email: valid format check.
  if (emailInput) {
    const emailCheck = function () {
      const v = emailInput.value.trim();
      if (v === '') { showError(emailInput, ''); return; }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) {
        showError(emailInput, 'Please enter a valid email address (e.g. name@example.com).');
      } else {
        showError(emailInput, '');
      }
    };
    emailInput.addEventListener('input', emailCheck);
    emailInput.addEventListener('blur', emailCheck);
  }

  // Username: 3-20 chars, letters/numbers/underscores, starting with a letter.
  if (usernameInput) {
    const userCheck = function () {
      const v = usernameInput.value.trim();
      if (v === '') { showError(usernameInput, ''); return; }
      if (!/^[A-Za-z][A-Za-z0-9_]{2,19}$/.test(v)) {
        showError(usernameInput, 'Username must be 3-20 characters, letters/numbers/underscores only, starting with a letter.');
      } else {
        showError(usernameInput, '');
      }
    };
    usernameInput.addEventListener('input', userCheck);
    usernameInput.addEventListener('blur', userCheck);
  }

  // Password + Confirm Password.
  if (pwInput) {
    const pwCheck = function () {
      const v = pwInput.value;
      if (v === '') { showError(pwInput, ''); }
      else if (v.length < 8) {
        showError(pwInput, 'Password must be at least 8 characters long.');
      } else if (!/[A-Z]/.test(v) || !/[a-z]/.test(v) || !/[0-9]/.test(v) || !/[^A-Za-z0-9]/.test(v)) {
        showError(pwInput, 'Password must contain uppercase, lowercase, a number and a symbol.');
      } else {
        showError(pwInput, '');
      }
      matchCheck();
    };
    const matchCheck = function () {
      if (!confirmInput) return;
      if (confirmInput.value !== '' && confirmInput.value !== pwInput.value) {
        showError(confirmInput, 'Passwords do not match.');
      } else {
        showError(confirmInput, '');
      }
    };
    pwInput.addEventListener('input', pwCheck);
    pwInput.addEventListener('blur', pwCheck);
  }
  if (confirmInput) {
    const confirmCheck = function () {
      if (confirmInput.value !== pwInput.value) {
        showError(confirmInput, 'Passwords do not match.');
      } else {
        showError(confirmInput, '');
      }
    };
    confirmInput.addEventListener('input', confirmCheck);
    confirmInput.addEventListener('blur', confirmCheck);
  }

  // Block submission if any field is invalid, focus the first one.
  form.addEventListener('submit', function (e) {
    const firstInvalid = form.querySelector('.field-error.visible');
    if (firstInvalid) {
      e.preventDefault();
      e.stopPropagation();
      const input = form.querySelector('input[name="' + firstInvalid.getAttribute('data-for') + '"]');
      if (input) input.focus();
    }
  });
});
</script>
</body>
</html>
