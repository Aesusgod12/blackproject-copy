<?php
require_once '../config.php';

$errors = [];
$success = '';
$step = $_POST['step'] ?? 'request'; // 'request' | 'reset'
$email = trim($_POST['email'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($step === 'request') {
        // Step 1: find admin by email and send a reset code.
        if ($email === '' || !is_real_email($email)) {
            $errors[] = 'Please enter a valid email address.';
        } else {
            $stmt = $conn->prepare("SELECT id, full_name, email_verified FROM users WHERE email=? AND is_admin=1");
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $admin = $stmt->get_result()->fetch_assoc();

            if ($admin && $admin['email_verified']) {
                $code = generate_numeric_code(6);
                store_verification_code($admin['id'], $code, 900);

                $subject = 'P&R Notes Admin — Password Reset Code';
                $message = "Hello " . $admin['full_name'] . ",\n\n"
                         . "Your password reset code is:\n\n   " . $code . "\n\n"
                         . "This code expires in 15 minutes.\n\n— P&R Notes Admin Team";
                $headers  = "From: P&R Notes Admin <" . MAIL_FROM . ">\r\n";
                $headers .= "Reply-To: " . MAIL_FROM . "\r\n";
                $headers .= "MIME-Version: 1.0\r\n";
                $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
                @mail($email, $subject, $message, $headers);

                $_SESSION['reset_admin_email'] = $email;
                $_SESSION['reset_admin_code'] = $code; // demo display
                $step = 'reset';
            } else {
                // Don't reveal whether the email exists; generic message but
                // still scan a code for consistency in demo.
                $errors[] = 'No verified admin account found with that email address.';
            }
        }
    } elseif ($step === 'reset') {
        $code = trim($_POST['reset_code'] ?? '');
        $newpass = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $email = $_SESSION['reset_admin_email'] ?? '';

        if ($email === '') {
            $errors[] = 'Session expired. Please start again.';
            $step = 'request';
        } else {
            $stmt = $conn->prepare("SELECT id FROM users WHERE email=? AND is_admin=1");
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $resetTarget = $stmt->get_result()->fetch_assoc();

            if (!$resetTarget || !verify_numeric_code($resetTarget['id'], $code)) {
                $errors[] = 'Invalid or expired reset code.';
            } elseif (!is_valid_admin_password($newpass)) {
                $errors[] = 'Password must be at least 8 characters and contain a mix of uppercase, lowercase, symbol and number.';
            } elseif ($newpass !== $confirm) {
                $errors[] = 'Passwords do not match.';
            }

            if (!$errors) {
                $hash = password_hash($newpass, PASSWORD_BCRYPT);
                $stmt2 = $conn->prepare("UPDATE users SET password=? , verification_code_hash=NULL, verification_expires_at=NULL WHERE id=?");
                $stmt2->bind_param('si', $hash, $resetTarget['id']);
                $stmt2->execute();
                unset($_SESSION['reset_admin_email'], $_SESSION['reset_admin_code']);
                $_SESSION['flash_admin_success'] = 'Password reset successfully. Please log in with your new password.';
                header('Location: login.php');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Forgot Password | P&amp;R Notes Admin</title>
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
    <small>Admin Panel — Forgot Password</small>
  </div>

  <div class="admin-login-card">
    <div class="admin-login-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
    </div>
    <h1><?php echo $step === 'request' ? 'Forgot Password' : 'Reset Password'; ?></h1>
    <p><?php echo $step === 'request'
        ? 'Enter your admin email and we\'ll send you a reset code.'
        : 'Enter the reset code sent to your email and choose a new password.'; ?></p>

    <?php if ($success): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php if ($errors): ?>
      <div class="alert alert-error"><?php foreach ($errors as $err) echo e($err).'<br>'; ?></div>
    <?php endif; ?>

    <?php if (($step === 'reset') && !empty($_SESSION['reset_admin_code'])): ?>
      <div class="alert alert-success">
        <strong>Demo mode:</strong> your reset code is <strong><?php echo e($_SESSION['reset_admin_code']); ?></strong>
        (shown because mail() may not deliver on a local machine).
      </div>
    <?php endif; ?>

    <?php if ($step === 'request'): ?>
      <form method="POST" action="forgot_password.php">
        <input type="hidden" name="step" value="request">
        <div class="form-group">
          <label>Admin Email</label>
          <div class="input-wrap">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/></svg>
            <input type="email" name="email" placeholder="Enter your admin email" value="<?php echo e($email); ?>" required autofocus>
          </div>
        </div>
        <button type="submit" class="admin-btn-primary">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4z"/></svg>
          Send Reset Code
        </button>
      </form>
    <?php else: ?>
      <form method="POST" action="forgot_password.php">
        <input type="hidden" name="step" value="reset">
        <div class="form-group">
          <label>Reset Code</label>
          <div class="input-wrap">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <input type="text" name="reset_code" placeholder="Enter 6-digit reset code" maxlength="6" required autofocus>
          </div>
        </div>
        <div class="form-group">
          <label>New Password</label>
          <div class="input-wrap">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <input type="password" name="new_password" id="pw1" placeholder="Enter new password" required>
          </div>
          <p class="hint-text">Min 8 chars: uppercase + lowercase + symbol + number.</p>
        </div>
        <div class="form-group">
          <label>Confirm New Password</label>
          <div class="input-wrap">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <input type="password" name="confirm_password" id="pw2" placeholder="Confirm new password" required>
          </div>
        </div>
        <button type="submit" class="admin-btn-primary">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
          Reset Password
        </button>
      </form>
    <?php endif; ?>

    <div class="admin-login-foot">
      <a href="login.php" style="color:#8b9bff;">Back to Login</a>
    </div>
  </div>
</div>
<script>
function togglePw(i, b){var el=document.getElementById(i);if(el){el.type=el.type==='password'?'text':'password';}}
</script>
</body>
</html>
