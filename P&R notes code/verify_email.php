<?php
require_once 'config.php';
if (is_logged_in()) { header('Location: notes.php'); exit; }

$status = '';   // 'info' | 'success' | 'error'
$message = '';
$email = '';

// Case 0: A six-digit code was submitted from the inbox screen.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verification_code'])) {
  $email = strtolower(trim($_POST['email'] ?? $_SESSION['pending_verify_email'] ?? ''));
  $code = trim($_POST['verification_code'] ?? '');
  $stmt = $conn->prepare("SELECT id FROM users WHERE email=? AND is_verified=0");
  $stmt->bind_param('s', $email);
  $stmt->execute();
  $user = $stmt->get_result()->fetch_assoc();
  $stmt->close();

  if ($user && preg_match('/^\d{6}$/', $code) && verify_numeric_code($user['id'], $code)) {
    $upd = $conn->prepare("UPDATE users SET is_verified=1, verification_code_hash=NULL, verification_expires_at=NULL WHERE id=?");
    $upd->bind_param('i', $user['id']);
    $upd->execute();
    $upd->close();
    $status = 'success';
    $message = 'Your email has been verified successfully. You can now log in to your account.';
    unset($_SESSION['pending_verify_msg'], $_SESSION['pending_verify_email'], $_SESSION['pending_verify_link']);
  } else {
    $status = 'error';
    $message = 'That verification code is invalid or expired. Please check the email and try again.';
  }
}

// Case 1: A verification link was clicked (token in query string).
$token = trim($_GET['token'] ?? '');
if ($status === '') {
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

        // Mark the user's account as verified.
        $usr = $conn->prepare("UPDATE users SET is_verified=1 WHERE email=?");
        $usr->bind_param('s', $rec['email']);
        $usr->execute();
        $usr->close();

        $status  = 'success';
        $message = 'Your email has been verified successfully. You can now log in to your account.';
        $email   = $rec['email'];
    }
} else {
    // Case 2: Just registered → show "check your inbox" screen.
    if (!empty($_SESSION['pending_verify_msg'])) {
        $status  = 'info';
        $message = $_SESSION['pending_verify_msg'];
        $email   = $_SESSION['pending_verify_email'] ?? '';
        unset($_SESSION['pending_verify_msg'], $_SESSION['pending_verify_email']);

        // Dev/demo fallback: show the on-screen link if mail() can't deliver.
        if (!empty($_SESSION['pending_verify_link'])) {
            $_SESSION['verify_dev_link'] = $_SESSION['pending_verify_link'];
            unset($_SESSION['pending_verify_link']);
        }
    } else {
        $status  = 'error';
        $message = 'This page is only accessible as part of the registration process.';
    }
}
}

$page_title = 'Verify Email';
include 'includes/header.php';
?>
<div class="auth-wrapper">
  <div class="auth-card">
    <h1>Email Verification</h1>

    <?php if ($status === 'info'): ?>
      <div class="alert alert-success"><?php echo e($message); ?></div>
      <?php if (!empty($email)): ?>
        <p class="hint-text" style="text-align:center;">We sent the verification link to <strong><?php echo e($email); ?></strong>.</p>
      <?php endif; ?>
      <form method="POST" action="verify_email.php" style="margin-top:20px;">
        <input type="hidden" name="email" value="<?php echo e($email); ?>">
        <div class="form-group">
          <label for="verification_code">Verification Code</label>
          <input type="text" id="verification_code" name="verification_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="Enter the 6-digit code" required autofocus>
        </div>
        <button type="submit" class="btn-primary">Verify Email</button>
      </form>
      <p class="hint-text" style="text-align:center;">The link expires in 24 hours. If you can't find it, check your spam/junk folder.</p>
      <?php if (!empty($_SESSION['verify_dev_link'])): ?>
        <div class="alert alert-info" style="background:rgba(109,91,255,.12);border:1px solid rgba(124,108,255,.3);color:#b7c0ff;border-radius:12px;padding:14px;margin-top:14px;font-size:.9rem;">
          <strong>Demo mode:</strong> Email delivery is not available on this machine. Use this development link to verify your email:
          <br><br>
          <a href="<?php echo e($_SESSION['verify_dev_link']); ?>" style="color:#8b9bff;font-weight:700;word-break:break-all;"><?php echo e($_SESSION['verify_dev_link']); ?></a>
        </div>
        <div style="text-align:center;margin-top:16px;">
          <a href="<?php echo e($_SESSION['verify_dev_link']); ?>" class="btn-primary" style="text-decoration:none;text-align:center;">Verify My Email</a>
        </div>
        <?php unset($_SESSION['verify_dev_link']); ?>
      <?php endif; ?>
      <div style="text-align:center;margin-top:16px;">
        <a href="login.php" class="btn-outline" style="text-decoration:none;text-align:center;">Back to Log in</a>
      </div>
    <?php elseif ($status === 'success'): ?>
      <div class="alert alert-success"><?php echo e($message); ?></div>
      <div style="text-align:center;margin-top:16px;">
        <a href="login.php" class="btn-primary" style="text-decoration:none;text-align:center;">Proceed to Log in</a>
      </div>
    <?php elseif ($status === 'error'): ?>
      <div class="alert alert-error"><?php echo e($message); ?></div>
      <div style="text-align:center;margin-top:16px;">
        <a href="register.php" class="btn-primary" style="text-decoration:none;text-align:center;">Register Again</a>
      </div>
    <?php endif; ?>

    <div class="or-divider">or</div>
    <div class="auth-foot"><a href="login.php">Back to Log in</a></div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>