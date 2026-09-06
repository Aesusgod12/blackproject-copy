<?php
require_once '../config.php';
require_admin();

$admin_id = $_SESSION['user_id'];
$errors = [];
$success = '';

// ---- Edit profile ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['form']) && $_POST['form'] === 'profile') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');

    if ($full_name === '' || $email === '') {
        $errors[] = 'Full name and email are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    } else {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt->bind_param('si', $email, $admin_id);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $errors[] = 'That email is already used by another account.';
        }
    }

    if (!$errors) {
        $stmt = $conn->prepare("UPDATE users SET full_name = ?, email = ? WHERE id = ?");
        $stmt->bind_param('ssi', $full_name, $email, $admin_id);
        $stmt->execute();
        $_SESSION['full_name'] = $full_name;
        $success = 'Profile updated successfully.';
    }
}

// ---- Change password ----
$pwErrors = [];
$pwSuccess = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['form']) && $_POST['form'] === 'password') {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
    $stmt->bind_param('i', $admin_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row || !password_verify($current, $row['password'])) {
        $pwErrors[] = 'Current password is incorrect.';
    } elseif (strlen($new) < 8) {
        $pwErrors[] = 'New password must be at least 8 characters long.';
    } elseif ($new !== $confirm) {
        $pwErrors[] = 'New passwords do not match.';
    }

    if (!$pwErrors) {
        $hash = password_hash($new, PASSWORD_BCRYPT);
        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->bind_param('si', $hash, $admin_id);
        $stmt->execute();
        $pwSuccess = 'Password updated successfully.';
    }
}

// ---- Change admin login code (requires re-entering password for security) ----
$codeErrors = [];
$codeSuccess = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['form']) && $_POST['form'] === 'admin_code') {
    $verifyPass = $_POST['verify_password'] ?? '';
    $newCode = trim($_POST['new_admin_code'] ?? '');

    $stmt = $conn->prepare("SELECT password, admin_code_hash FROM users WHERE id = ?");
    $stmt->bind_param('i', $admin_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row || !password_verify($verifyPass, $row['password'])) {
        $codeErrors[] = 'Your password is incorrect. Please verify your identity.';
    } elseif (strlen($newCode) < 6) {
        $codeErrors[] = 'Admin code must be at least 6 characters long.';
    }

    if (!$codeErrors) {
        $codeHash = password_hash($newCode, PASSWORD_BCRYPT);
        $stmt = $conn->prepare("UPDATE users SET admin_code_hash = ? WHERE id = ?");
        $stmt->bind_param('si', $codeHash, $admin_id);
        $stmt->execute();
        $codeSuccess = 'Your admin login code has been updated. Use the new code to log in next time.';
    }
}

$stmt = $conn->prepare("SELECT full_name, username, email, is_admin, created_at, admin_code_hash FROM users WHERE id = ?");
$stmt->bind_param('i', $admin_id);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();

$page_title = 'Admin Profile';
$active = 'profile';
include 'includes/header.php';
?>

<h1>Admin Profile</h1>
<p class="admin-sub">Manage your profile and account settings.</p>

<div class="admin-profile-grid">

  <div class="admin-profile-card">
    <h2>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
      Profile Information
    </h2>

    <?php if ($success): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php if ($errors): ?><div class="alert alert-error"><?php foreach ($errors as $err) echo e($err).'<br>'; ?></div><?php endif; ?>

    <div id="viewMode">
      <div class="admin-info-row"><span>Full Name</span><span><?php echo e($admin['full_name']); ?></span></div>
      <div class="admin-info-row"><span>Username</span><span><?php echo e($admin['username']); ?></span></div>
      <div class="admin-info-row"><span>Email</span><span><?php echo e($admin['email']); ?></span></div>
      <div class="admin-info-row"><span>Role</span><span>Administrator</span></div>
      <div class="admin-info-row"><span>Joined</span><span><?php echo date('F j, Y', strtotime($admin['created_at'])); ?></span></div>
      <button type="button" class="admin-btn-primary" style="margin-top:20px;" onclick="document.getElementById('viewMode').style.display='none';document.getElementById('editMode').style.display='block';">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.12 2.12 0 0 1 3 3L12 15l-4 1 1-4z"/></svg>
        Edit Profile
      </button>
    </div>

    <form method="POST" id="editMode" style="display:none;">
      <input type="hidden" name="form" value="profile">
      <div class="form-group">
        <label>Full Name</label>
        <input type="text" name="full_name" value="<?php echo e($admin['full_name']); ?>" required>
      </div>
      <div class="form-group">
        <label>Email</label>
        <input type="email" name="email" value="<?php echo e($admin['email']); ?>" required>
      </div>
      <button type="submit" class="admin-btn-primary">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        Save Changes
      </button>
    </form>
  </div>

  <div class="admin-profile-card">
    <h2>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      Change Password
    </h2>

    <?php if ($pwSuccess): ?><div class="alert alert-success"><?php echo e($pwSuccess); ?></div><?php endif; ?>
    <?php if ($pwErrors): ?><div class="alert alert-error"><?php foreach ($pwErrors as $err) echo e($err).'<br>'; ?></div><?php endif; ?>

    <form method="POST">
      <input type="hidden" name="form" value="password">
      <div class="form-group">
        <label>Current Password</label>
        <input type="password" name="current_password" placeholder="Enter current password" required>
      </div>
      <div class="form-group">
        <label>New Password</label>
        <input type="password" name="new_password" placeholder="Enter new password" required>
      </div>
      <div class="form-group">
        <label>Confirm New Password</label>
        <input type="password" name="confirm_password" placeholder="Confirm new password" required>
      </div>
<button type="submit" class="admin-btn-primary">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        Update Password
      </button>
    </form>
  </div>

  <div class="admin-profile-card">
    <h2>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
      Settings — Admin Login Code
    </h2>

    <?php if ($codeSuccess): ?><div class="alert alert-success"><?php echo e($codeSuccess); ?></div><?php endif; ?>
    <?php if ($codeErrors): ?><div class="alert alert-error"><?php foreach ($codeErrors as $err) echo e($err).'<br>'; ?></div><?php endif; ?>

    <p style="color:var(--text-muted);font-size:.88rem;margin-bottom:18px;">
      Change the admin login code you use to sign in to the admin panel. Verify your identity with your password, then set a new code.
    </p>

    <form method="POST">
      <input type="hidden" name="form" value="admin_code">
      <div class="form-group">
        <label>Verify with Password</label>
        <input type="password" name="verify_password" placeholder="Enter your current password" required>
      </div>
      <div class="form-group">
        <label>New Admin Login Code</label>
        <input type="text" name="new_admin_code" placeholder="Enter a new admin code (min 6 chars)" required>
      </div>
      <button type="submit" class="admin-btn-primary">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        Update Admin Code
      </button>
    </form>
  </div>

</div>

<?php include 'includes/footer.php'; ?>
