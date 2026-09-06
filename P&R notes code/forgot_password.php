<?php
require_once 'config.php';
if (is_logged_in()) { header('Location: notes.php'); exit; }

$errors = [];
$success = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));

    if ($email === '') {
        $errors[] = 'Please enter your email address.';
    } elseif (!is_real_email($email)) {
        $errors[] = 'Please enter a valid, real email address.';
    }

    if (!$errors) {
        // Check the email is registered.
        $stmt = $conn->prepare("SELECT id, full_name FROM users WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if (!$user) {
            // Don't reveal whether the email exists; show a generic message.
            $success = 'If that email is registered, a password reset code has been sent to it.';
        } else {
            // Invalidate any previous unused codes for this email.
            $del = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
            $del->bind_param('s', $email);
            $del->execute();

            // Generate a code and store a hash of it.
            // send_reset_code() returns [sent, message, code].
            [$codeSent, $codeMessage, $code] = send_reset_code($email, $user['full_name']);
            $codeHash = password_hash($code, PASSWORD_BCRYPT);
            $expires = date('Y-m-d H:i:s', time() + RESET_CODE_TTL);

            $ins = $conn->prepare("INSERT INTO password_resets (email, code_hash, expires_at) VALUES (?,?,?)");
            $ins->bind_param('sss', $email, $codeHash, $expires);
            $ins->execute();

            // Save the email in the session so the reset page knows which account.
            $_SESSION['reset_email'] = $email;
            $_SESSION['reset_code']  = $code; // demo/dev only (to show on screen)

            $success = $codeMessage;
        }
    }
}

$page_title = 'Forgot Password';
include 'includes/header.php';
?>
<div class="auth-wrapper">
  <div class="auth-card">
    <h1>Forgot Password?</h1>
    <p>Enter your registered email and we'll send you a code to restore your password.</p>

    <?php if ($success): ?>
      <div class="alert alert-success"><?php echo e($success); ?></div>
      <?php if (isset($_SESSION['reset_code'])): ?>
        <div class="alert alert-success" style="margin-top:10px;">
          <strong>Demo mode:</strong> your reset code is <strong><?php echo e($_SESSION['reset_code']); ?></strong>
          (in production this is sent only to your email).
        </div>
      <?php endif; ?>
      <div style="text-align:center;margin-top:16px;">
        <a href="reset_password.php" class="btn-primary" style="text-decoration:none;text-align:center;">I have my code — Reset password</a>
      </div>
    <?php endif; ?>

    <?php if ($errors): ?>
      <div class="alert alert-error"><?php foreach ($errors as $err) echo e($err).'<br>'; ?></div>
    <?php endif; ?>

    <?php if (!$success): ?>
    <form method="POST" action="forgot_password.php">
      <div class="form-group">
        <label>Email</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/></svg>
          <input type="email" name="email" placeholder="Enter your registered email" value="<?php echo e($email); ?>" required autofocus>
        </div>
      </div>
      <button type="submit" class="btn-primary">Send Reset Code</button>
    </form>
    <?php endif; ?>

    <div class="or-divider">or</div>
    <div class="auth-foot"><a href="login.php">Back to Log in</a></div>
  </div>
</div>

<script src="js/main.js"></script>
<?php include 'includes/footer.php'; ?>
