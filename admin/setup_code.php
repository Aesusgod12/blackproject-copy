<?php
require_once '../config.php';
require_login();
require_admin();

// This page is viewed right after email verification to show the admin's
// generated admin login code. Only accessible while the code hash hasn't
// been changed manually and the email is verified.
$userId = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT email_verified, admin_code_hash FROM users WHERE id = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$u = $stmt->get_result()->fetch_assoc();

if (!$u || !$u['email_verified']) {
    header('Location: verify_email.php');
    exit;
}

$code = $_SESSION['pending_admin_code'] ?? '';

if ($code === '' && !empty($u['admin_code_hash'])) {
    // Code already set; skip to dashboard.
    header('Location: dashboard.php');
    exit;
}

$copied = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_code'])) {
    unset($_SESSION['pending_admin_code'], $_SESSION['pending_vcode']);
    header('Location: dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Your Admin Code | P&amp;R Notes Admin</title>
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
    <small>Admin Panel — Your Admin Login Code</small>
  </div>

  <div class="admin-login-card">
    <div class="admin-login-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
    </div>
    <h1>Your Admin Login Code</h1>
    <p>Save this code — you can use it to log in to the admin panel alongside your username/password.</p>

    <div style="text-align:center;margin:24px 0;padding:22px;background:rgba(7,7,17,.6);border:1px dashed var(--accent-blue);border-radius:14px;">
      <div style="font-size:1.5rem;font-weight:900;letter-spacing:.05em;
        background:var(--grad-vio);-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;word-break:break-all;">
        <?php echo e($code); ?>
      </div>
    </div>

    <button type="button" class="admin-btn-outline" id="copyBtn" onclick="copyCode()">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
      Copy Code
    </button>

    <form method="POST" action="setup_code.php" style="margin-top:14px;">
      <input type="hidden" name="confirm_code" value="1">
      <button type="submit" class="admin-btn-primary">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        I've Saved My Code — Continue
      </button>
    </form>
  </div>
</div>

<script>
function copyCode() {
  const code = <?php echo json_encode($code); ?>;
  if (navigator.clipboard) {
    navigator.clipboard.writeText(code).then(() => {
      const btn = document.getElementById('copyBtn');
      btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Copied!';
    });
  }
}
</script>
</body>
</html>
