<?php
require_once 'config.php';
if (is_logged_in()) { header('Location: notes.php'); exit; }

$errors = [];
$success = '';
$email = $_SESSION['reset_email'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['code'] ?? '');
    $password    = $_POST['password'] ?? '';
    $confirm     = $_POST['confirm_password'] ?? '';

    if ($email === '') {
        $errors[] = 'Session expired. Please request a new reset code.';
    } else {
        if ($code === '' || strlen($code) !== 6 || !ctype_digit($code)) {
            $errors[] = 'Please enter the 6-digit code you received.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must contain at least one letter and one number.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }
    }

    if (!$errors) {
        // Find the latest unused, unexpired code for this email.
        $stmt = $conn->prepare("SELECT id, code_hash, expires_at FROM password_resets
                                WHERE email = ? AND used = 0 ORDER BY id DESC LIMIT 1");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        $valid = false;
        if ($row) {
            if (strtotime($row['expires_at']) < time()) {
                $errors[] = 'This code has expired. Please request a new one.';
            } elseif (!password_verify($code, $row['code_hash'])) {
                $errors[] = 'Invalid code. Please check and try again.';
            } else {
                $valid = true;
            }
        } else {
            $errors[] = 'No valid reset request found. Please request a new code.';
        }

        if ($valid) {
            // Mark the code as used.
            $upd = $conn->prepare("UPDATE password_resets SET used = 1 WHERE id = ?");
            $upd->bind_param('i', $row['id']);
            $upd->execute();

            // Update the user's password.
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $pstmt = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
            $pstmt->bind_param('ss', $hash, $email);
            if ($pstmt->execute()) {
                // Clean up session reset data.
                unset($_SESSION['reset_email'], $_SESSION['reset_code']);
                $_SESSION['flash_success'] = 'Your password has been reset successfully! Please log in.';
                header('Location: login.php');
                exit;
            } else {
                $errors[] = 'Something went wrong. Please try again.';
            }
        }
    }
}

$page_title = 'Reset Password';
include 'includes/header.php';
?>
<div class="auth-wrapper">
  <div class="auth-card">
    <h1>Reset Password</h1>
    <p>Enter the 6-digit code sent to your email, then choose a new password.</p>

    <?php if ($errors): ?>
      <div class="alert alert-error"><?php foreach ($errors as $err) echo e($err).'<br>'; ?></div>
    <?php endif; ?>

    <?php if (!$success): ?>
    <form method="POST" action="reset_password.php">
      <div class="form-group">
        <label>Reset Code</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
          <input type="text" name="code" placeholder="Enter 6-digit code" value="<?php echo e($_POST['code'] ?? ''); ?>" required autofocus>
        </div>
      </div>
      <div class="form-group">
        <label>New Password</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          <input type="password" name="password" id="pw1" placeholder="Enter new password" required>
          <button type="button" class="toggle-eye" onclick="togglePw('pw1',this)">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8b93a7" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
        <p class="hint-text">At least 8 characters, with at least one letter and one number.</p>
      </div>
      <div class="form-group">
        <label>Confirm New Password</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          <input type="password" name="confirm_password" id="pw2" placeholder="Confirm new password" required>
          <button type="button" class="toggle-eye" onclick="togglePw('pw2',this)">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8b93a7" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
      </div>
      <button type="submit" class="btn-primary">Reset Password</button>
    </form>
    <?php endif; ?>

    <div class="or-divider">or</div>
    <div class="auth-foot"><a href="forgot_password.php">Request a new code</a> &nbsp;|&nbsp; <a href="login.php">Back to Log in</a></div>
  </div>
</div>

<script src="js/main.js"></script>
<?php include 'includes/footer.php'; ?>
