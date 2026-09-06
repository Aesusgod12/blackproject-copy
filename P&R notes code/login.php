<?php
require_once 'config.php';
if (is_logged_in()) { header('Location: notes.php'); exit; }

$errors = [];
$success = $_SESSION['flash_success'] ?? '';
if (isset($_GET['blocked'])) {
    $errors[] = 'Your account has been blocked. Please contact an administrator.';
}
unset($_SESSION['flash_success']);
$identity = '';
$redirect = $_GET['redirect'] ?? 'notes.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identity = trim($_POST['identity'] ?? '');
    $password = $_POST['password'] ?? '';
    $redirect = !empty($_POST['redirect']) ? $_POST['redirect'] : ($_GET['redirect'] ?? 'notes.php');

    if ($identity === '' || $password === '') {
        $errors[] = 'Please enter your email/username and password.';
    } else {
        // Validate the identity format: if it looks like an email, require a
        // real email address; otherwise treat it as a username and validate format.
        if (strpos($identity, '@') !== false) {
            if (!is_real_email($identity)) {
                $errors[] = 'Please enter a valid email address.';
            }
        } elseif (!preg_match('/^[A-Za-z][A-Za-z0-9_]{2,19}$/', $identity)) {
            $errors[] = 'Please enter a valid username (letters, numbers, underscores only).';
        }

        if (!$errors) {
            $stmt = $conn->prepare("SELECT id, email, full_name, username, password, is_admin, is_verified, is_blocked FROM users WHERE email=? OR username=?");
            $stmt->bind_param('ss', $identity, $identity);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                if (password_verify($password, $user['password'])) {
                    if (!empty($user['is_blocked'])) {
                        $errors[] = 'Your account has been blocked. Please contact an administrator.';
                    }
                    // Block unverified users from logging in.
                    elseif (empty($user['is_verified'])) {
                        $errors[] = 'Please verify your email address before logging in. Check your inbox for the verification link.';
                    } else {
                        session_regenerate_id(true);
                        $_SESSION['user_id']   = $user['id'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['username']  = $user['username'];
                        $_SESSION['is_admin']  = (bool)$user['is_admin'];
                        header('Location: ' . $redirect);
                        exit;
                    }
                } else {
                    $errors[] = 'Invalid email/username or password.';
                }
            } else {
                $errors[] = 'Invalid email/username or password.';
            }
            $stmt->close();
        }
    }
}

$page_title = 'Log In';
include 'includes/header.php';
?>
<div class="auth-wrapper">
  <div class="auth-card">
    <h1>Welcome Back!</h1>
    <p>Login to continue your learning journey.</p>

    <?php if ($success): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php if ($errors): ?>
      <div class="alert alert-error"><?php foreach ($errors as $err) echo e($err).'<br>'; ?></div>
    <?php endif; ?>

    <form method="POST" action="login.php">
      <input type="hidden" name="redirect" value="<?php echo e($redirect); ?>">
      <div class="form-group">
        <label>Email or Username</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          <input type="text" name="identity" placeholder="Enter your email or username" value="<?php echo e($identity); ?>" required autofocus>
        </div>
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
      </div>
<a href="forgot_password.php" class="forgot-link">Forgot password?</a>
      <button type="submit" class="btn-primary">Log In</button>
    </form>
    <div class="or-divider">or</div>
    <div class="auth-foot">Don't have an account? <a href="register.php">Sign up</a></div>
  </div>
</div>

<script src="js/main.js"></script>
<?php include 'includes/footer.php'; ?>
