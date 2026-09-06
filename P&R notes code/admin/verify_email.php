<?php
require_once '../config.php';

$status = '';   // 'info' | 'success' | 'error'
$message = '';
$email = '';

// Case 1: A verification link was clicked (token in query string).
$token = trim($_GET['token'] ?? '');
if ($token !== '') {
    $tokenHash = hash('sha256', $token);
    $now = date('Y-m-d H:i:s');

    $stmt = $conn->prepare("SELECT id, email, expires_at, used FROM email_verifications WHERE token_hash=? AND used=0");
    $stmt->bind_param('s', $tokenHash);
    $stmt->execute();
    $rec = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$rec) {
        $status  = 'error';
        $message = 'This verification link is invalid or has already been used.';
    } elseif ($rec['expires_at'] < $now) {
        $status  = 'error';
        $message = 'This verification link has expired. Please register again to receive a fresh link.';
    } else {
        // Mark token used.
        $upd = $conn->prepare("UPDATE email_verifications SET used=1 WHERE id=?");
        $upd->bind_param('i', $rec['id']);
        $upd->execute();
        $upd->close();

        // Mark the admin account verified.
        $usr = $conn->prepare("UPDATE users SET email_verified=1, verification_code_hash=NULL, verification_expires_at=NULL WHERE email=? AND is_admin=1");
        $usr->bind_param('s', $rec['email']);
        $usr->execute();
        $usr->close();

        // Log the admin in (if same browser) so they can proceed to set a code.
        $sel = $conn->prepare("SELECT id, full_name, username, is_admin FROM users WHERE email=? AND is_admin=1");
        $sel->bind_param('s', $rec['email']);
        $sel->execute();
        $admin = $sel->get_result()->fetch_assoc();
        $sel->close();

        if ($admin) {
            $_SESSION['user_id']   = $admin['id'];
            $_SESSION['full_name'] = $admin['full_name'];
            $_SESSION['username']  = $admin['username'];
            $_SESSION['is_admin']  = true;
            $_SESSION['flash_admin_success'] = 'Your email has been verified. Please set your admin login code.';
        }

        // If the admin already has a code configured, go to dashboard; otherwise setup.
        if ($admin) {
            $codeStmt = $conn->prepare("SELECT admin_code_hash FROM users WHERE id = ?");
            $codeStmt->bind_param('i', $admin['id']);
            $codeStmt->execute();
            $hascode = $codeStmt->get_result()->fetch_assoc()['admin_code_hash'] ?? '';
            $codeStmt->close();
            if (!empty($hascode)) {
                header('Location: dashboard.php');
                exit;
            }
        }
        header('Location: setup_code.php');
        exit;
    }
} else {
    // Case 2: Just registered → show "check your inbox" screen.
    if (isset($_SESSION['user_id']) && !empty($_SESSION['pending_verify_msg'])) {
        $status  = 'info';
        $message = $_SESSION['pending_verify_msg'];
        $email   = $_SESSION['pending_verify_email'] ?? '';
        unset($_SESSION['pending_verify_msg'], $_SESSION['pending_verify_email']);
    } elseif (isset($_SESSION['user_id'])) {
        $status  = 'info';
        $message = 'A verification link has been sent to your email. Please check your inbox (and spam folder).';
    } else {
        $status  = 'error';
        $message = 'This page is only accessible as part of the admin registration process.';
    }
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
    <h1>Email Verification</h1>

    <?php if ($status === 'info'): ?>
      <div class="verify-inbox">
        <div class="verify-icon">
          <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="#1e40ff" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/></svg>
        </div>
        <p><?php echo e($message); ?></p>
        <?php if (!empty($email)): ?>
          <p class="hint-text">We sent it to <strong style="color:#8b9bff;"><?php echo e($email); ?></strong>.</p>
        <?php endif; ?>
        <p class="hint-text">The link expires in 24 hours. If you can't find it, check your spam/junk folder.</p>
        <p class="hint-text">
          Already verified? <a href="setup_code.php" style="color:#8b9bff;">Continue to set your admin code</a>
        </p>
      </div>
    <?php elseif ($status === 'success'): ?>
      <div class="alert alert-success"><?php echo e($message); ?></div>
      <a href="setup_code.php" class="admin-btn-primary" style="display:block;text-align:center;margin-top:20px;text-decoration:none;">Set My Admin Code</a>
    <?php elseif ($status === 'error'): ?>
      <div class="alert alert-error"><?php echo e($message); ?></div>
      <a href="register.php" class="admin-btn-primary" style="display:block;text-align:center;margin-top:20px;text-decoration:none;">Register Again</a>
    <?php endif; ?>

    <div class="admin-login-foot">
      <a href="login.php" style="color:#8b9bff;">Back to Admin Login</a>
    </div>
  </div>
</div>
</body>
</html>
