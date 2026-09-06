<?php
require_once '../config.php';
require_login();
require_admin();

// Only admins whose email is verified (or who are mid-registration) may set a code.
$userId = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT email_verified, admin_code_hash FROM users WHERE id = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$u = $stmt->get_result()->fetch_assoc();

if (!$u) {
    header('Location: login.php');
    exit;
}

// If the email is NOT verified, require verification first.
if (!(int)$u['email_verified']) {
    header('Location: verify_email.php');
    exit;
}

$errors = [];
$success = '';
$newCode = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_code'])) {
    $newCode = trim($_POST['new_admin_code'] ?? '');
    $confirm = trim($_POST['confirm_admin_code'] ?? '');

    if ($newCode === '' || strlen($newCode) < 6) {
        $errors[] = 'Admin code must be at least 6 characters.';
    } elseif ($newCode !== $confirm) {
        $errors[] = 'The admin codes do not match.';
    }

    if (!$errors) {
        $codeHash = password_hash($newCode, PASSWORD_BCRYPT);
        $upd = $conn->prepare("UPDATE users SET admin_code_hash = ? WHERE id = ?");
        $upd->bind_param('si', $codeHash, $userId);
        if ($upd->execute()) {
            // Clear any pending registration state and go to the login page.
            unset($_SESSION['pending_admin_code'], $_SESSION['pending_vcode'], $_SESSION['pending_verify_msg'], $_SESSION['pending_verify_email']);
            $_SESSION['flash_admin_success'] = 'Your admin login code has been set. Please log in to continue.';
            header('Location: login.php');
            exit;
        } else {
            $errors[] = 'Something went wrong. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Set Admin Code | P&amp;R Notes Admin</title>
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
    <small>Admin Panel — Set Your Login Code</small>
  </div>

  <div class="admin-login-card">
    <div class="admin-login-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
    </div>
    <h1>Create Your Admin Login Code</h1>
    <p>Your email is verified. Set a login code you'll use to sign in to the admin panel (alongside your username/password).</p>

    <?php if ($success): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php if ($errors): ?>
      <div class="alert alert-error"><?php foreach ($errors as $err) echo e($err).'<br>'; ?></div>
    <?php endif; ?>

    <form method="POST" action="setup_code.php" novalidate>
      <input type="hidden" name="set_code" value="1">
      <div class="form-group">
        <label>New Admin Login Code</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          <input type="text" name="new_admin_code" placeholder="Enter a code (min 6 chars)" value="<?php echo e($newCode); ?>" required autofocus>
        </div>
        <p class="hint-text">At least 6 characters. Use a mix of letters/numbers for best security.</p>
      </div>
      <div class="form-group">
        <label>Confirm Admin Login Code</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          <input type="text" name="confirm_admin_code" placeholder="Re-enter your code" required>
        </div>
      </div>
      <button type="submit" class="admin-btn-primary">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        Save &amp; Continue to Login
      </button>
    </form>

    <div class="admin-login-foot">
      <a href="login.php" style="color:#8b9bff;">Back to Admin Login</a>
    </div>
  </div>
</div>
</body>
</html>
