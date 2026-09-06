<?php
require_once 'config.php';
if (is_logged_in()) { header('Location: notes.php'); exit; }

$errors = [];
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

    // Full Name: letters, spaces, hyphens and apostrophes only — NO numbers.
    if ($full_name !== '' && !preg_match('/^[A-Za-z][A-Za-z\s\'\-]{1,149}$/', $full_name)) {
        $errors[] = 'Full name is invalid. It must contain only letters (no numbers or special characters).';
    }

    // Email: must be a real, valid email address (format + real domain).
    if ($email !== '' && !is_real_email($email)) {
        $errors[] = 'Please enter a valid, real email address (e.g. name@example.com).';
    }

    // Username: 3-20 chars, letters/numbers/underscore only, must start with a letter.
    if ($username !== '' && !preg_match('/^[A-Za-z][A-Za-z0-9_]{2,19}$/', $username)) {
        $errors[] = 'Username must be 3-20 characters and may contain only letters, numbers and underscores (must start with a letter).';
    }

    // Password: at least 8 chars, includes at least one letter and one number.
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must contain at least one letter and one number.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }
    if (!$agree) {
        $errors[] = 'You must agree to the Terms of Service and Privacy Policy.';
    }

    if (!$errors) {
        $stmt = $conn->prepare("SELECT id, email, username, is_verified FROM users WHERE email=? OR username=?");
        $stmt->bind_param('ss', $email, $username);
        $stmt->execute();
        $existing = $stmt->get_result();
        if ($existing->num_rows > 0) {
            // If an existing account with this email/username is NOT verified,
            // it is only a pending registration — delete it and let the user
            // re-register (a fresh verification link will be sent).
            $existingRow = $existing->fetch_assoc();
            if ((int)$existingRow['is_verified'] === 0) {
                $delStmt = $conn->prepare("DELETE FROM users WHERE id = ?");
                $delStmt->bind_param('i', $existingRow['id']);
                $delStmt->execute();
                $delStmt->close();
                // Invalidate any old verification tokens for this email.
                $oldTokens = $conn->prepare("UPDATE email_verifications SET used = 1 WHERE email = ? AND used = 0");
                $oldTokens->bind_param('s', $email);
                $oldTokens->execute();
                $oldTokens->close();
            } else {
                $errors[] = 'An account with that email or username already exists.';
            }
        }
        $stmt->close();
    }

    if (!$errors) {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $conn->prepare("INSERT INTO users (full_name, email, username, password, is_verified) VALUES (?,?,?,?,0)");
        $stmt->bind_param('ssss', $full_name, $email, $username, $hash);
        if ($stmt->execute()) {
            // Send a verification email with a link.
            $userId = $stmt->insert_id;
            [$sent, $message, $devLink] = send_verification_email($email, $full_name, $userId);

            // Store the email in session so the verify page knows which account.
            $_SESSION['pending_verify_email'] = $email;
            $_SESSION['pending_verify_msg']   = $message;
            if ($devLink) {
                $_SESSION['pending_verify_link'] = $devLink;
            }

            header('Location: verify_email.php');
            exit;
        } else {
            $errors[] = 'Something went wrong. Please try again.';
        }
        $stmt->close();
    }
}

$page_title = 'Create Account';
include 'includes/header.php';
?>
<div class="auth-wrapper">
  <div class="auth-card">
    <h1>Create Account</h1>
    <p>Sign up to start your learning journey.</p>

    <?php if ($errors): ?>
      <div class="alert alert-error">
        <?php foreach ($errors as $err) echo e($err).'<br>'; ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="register.php" novalidate>
      <div class="form-group">
        <label>Full Name</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          <input type="text" name="full_name" placeholder="Enter your full name" value="<?php echo e($full_name); ?>" required>
        </div>
      </div>
      <div class="form-group">
        <label>Email</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/></svg>
          <input type="email" name="email" placeholder="Enter your email" value="<?php echo e($email); ?>" required>
        </div>
      </div>
      <div class="form-group">
        <label>Username</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          <input type="text" name="username" placeholder="Choose a username" value="<?php echo e($username); ?>" required>
        </div>
      </div>
      <div class="form-group">
        <label>Password</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          <input type="password" name="password" id="pw1" placeholder="Create a password" required>
          <button type="button" class="toggle-eye" onclick="togglePw('pw1',this)">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8b93a7" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
        <p class="hint-text">Password must be at least 8 characters long.</p>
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
      </div>
      <div class="checkbox-row">
        <input type="checkbox" name="agree" id="agree">
        <label for="agree">I agree to the <a href="#">Terms of Service</a> and <a href="#">Privacy Policy</a></label>
      </div>
      <button type="submit" class="btn-primary">Sign Up</button>
    </form>
    <div class="or-divider">or</div>
    <div class="auth-foot">Already have an account? <a href="login.php">Log in</a></div>
  </div>
</div>

<script src="js/main.js"></script>
<?php include 'includes/footer.php'; ?>