<?php
require_once '../config.php';
require_login();

if (is_admin() && empty($_SESSION['pending_vcode'])) {
    // Already a fully verified admin with no pending verification → go to dashboard.
    header('Location: dashboard.php');
    exit;
}

$errors = [];
$success = '';
$code = trim($_POST['code'] ?? '');
$resend = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend']);

$userId   = $_SESSION['user_id'];
$email    = '';
$fullName = '';

$stmt = $conn->prepare("SELECT email, full_name, email_verified FROM users WHERE id = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$u = $stmt->get_result()->fetch_assoc();
if ($u) { $email = $u['email']; $fullName = $u['full_name']; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$resend) {
    if ($code === '') {
        $errors[] = 'Please enter the 6-digit verification code.';
    } elseif (!verify_numeric_code($userId, $code)) {
        $errors[] = 'Invalid or expired verification code. Please try again.';
    } else {
        $stmt2 = $conn->prepare("UPDATE users SET email_verified = 1, verification_code_hash = NULL, verification_expires_at = NULL WHERE id = ?");
        $stmt2->bind_param('i', $userId);
        $stmt2->execute();
        unset($_SESSION['pending_vcode']);
        $success = 'Email verified successfully! Your admin account is now active.';
        // Redirect to show the admin login code and then dashboard.
        header('Location: setup_code.php');
        exit;
    }
}

// Resend code
if ($resend && $email) {
    $vcode = generate_numeric_code(6);
    store_verification_code($userId, $vcode, 900);
    send_admin_verification_code($email, $fullName);
    $_SESSION['pending_vcode'] = $vcode;
    $success = 'A new verification code has been sent to ' . e($email) . '.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Verify Email | P&amp;R Notes Admin</title>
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
    <small>Admin Panel — Email Verification</small>
  </div>

  <div class="admin-login-card">
    <div class="admin-login-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/></svg>
    </div>
    <h1>Verify Your Email</h1>
    <p>A 6-digit verification code was sent to<br><strong style="color:#8b9bff;"><?php echo e($email); ?></strong></p>

    <?php if ($success): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php if ($errors): ?>
      <div class="alert alert-error"><?php foreach ($errors as $err) echo e($err).'<br>'; ?></div>
    <?php endif; ?>

    <?php if (!empty($_SESSION['pending_vcode'])): ?>
      <div class="alert alert-success" style="word-break:break-all;">
        <strong>Demo mode:</strong> your verification code is <strong><?php echo e($_SESSION['pending_vcode']); ?></strong>
        (shown because mail() may not deliver on a local machine).
      </div>
    <?php endif; ?>

    <form method="POST" action="verify_email.php">
      <div class="form-group">
        <label>Verification Code</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          <input type="text" name="code" placeholder="Enter 6-digit code" maxlength="6" value="<?php echo e($code); ?>" required autofocus>
        </div>
      </div>
      <button type="submit" class="admin-btn-primary">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        Verify Email
      </button>
    </form>

    <form method="POST" action="verify_email.php" style="margin-top:14px;">
      <input type="hidden" name="resend" value="1">
      <button type="submit" class="admin-btn-outline">Resend Code</button>
    </form>
  </div>
</div>
</body>
</html>
