<?php
require_once 'config.php';
require_login();

$page_title = 'My Profile';
$active = '';

// Fetch the logged-in user's details
$stmt = $conn->prepare("SELECT id, full_name, email, username, is_admin, created_at FROM users WHERE id = ?");
$stmt->bind_param('i', $_SESSION['user_id']);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Count the user's uploads by status
$countStmt = $conn->prepare("SELECT
                              SUM(status='approved') AS approved,
                              SUM(status='pending') AS pending,
                              SUM(status='rejected') AS rejected
                              FROM notes WHERE uploaded_by = ?");
$countStmt->bind_param('i', $_SESSION['user_id']);
$countStmt->execute();
$counts = $countStmt->get_result()->fetch_assoc();

include 'includes/header.php';
?>

<div class="page-head">
  <h1>My Profile</h1>
  <p>Your account information and activity.</p>
</div>

<div class="upload-grid" style="grid-template-columns:1fr 340px;">
  <div class="upload-card">
    <?php if ($user): ?>
      <div class="profile-avatar" style="width:64px;height:64px;border-radius:50%;background:var(--accent-blue);color:#fff;display:flex;align-items:center;justify-content:center;font-size:1.6rem;font-weight:700;margin-bottom:20px;">
        <?php echo e(strtoupper(substr($user['full_name'],0,1))); ?>
      </div>

      <div class="form-group">
        <label>Full Name</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          <input type="text" value="<?php echo e($user['full_name']); ?>" readonly>
        </div>
      </div>

      <div class="form-group">
        <label>Email</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/></svg>
          <input type="text" value="<?php echo e($user['email']); ?>" readonly>
        </div>
      </div>

      <div class="form-group">
        <label>Username</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          <input type="text" value="<?php echo e($user['username']); ?>" readonly>
        </div>
      </div>

      <div class="form-group">
        <label>Member since</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          <input type="text" value="<?php echo date('F j, Y', strtotime($user['created_at'])); ?>" readonly>
        </div>
      </div>

      <div class="form-group">
        <label>Role</label>
        <div class="input-wrap">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
          <input type="text" value="<?php echo $user['is_admin'] ? 'Administrator' : 'Student'; ?>" readonly>
        </div>
      </div>
    <?php else: ?>
      <p class="hint-text">Profile information could not be loaded.</p>
    <?php endif; ?>
  </div>

  <div>
    <div class="side-info-card">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>
        My Upload Stats
      </h3>
      <div style="display:flex;flex-direction:column;gap:14px;">
        <div style="display:flex;justify-content:space-between;padding:14px;background:var(--bg-dark);border:1px solid var(--border-soft);border-radius:8px;">
          <span style="color:var(--text-muted);">Approved</span>
          <span class="status-badge status-approved"><?php echo (int)($counts['approved'] ?? 0); ?></span>
        </div>
        <div style="display:flex;justify-content:space-between;padding:14px;background:var(--bg-dark);border:1px solid var(--border-soft);border-radius:8px;">
          <span style="color:var(--text-muted);">Pending review</span>
          <span class="status-badge status-pending"><?php echo (int)($counts['pending'] ?? 0); ?></span>
        </div>
        <div style="display:flex;justify-content:space-between;padding:14px;background:var(--bg-dark);border:1px solid var(--border-soft);border-radius:8px;">
          <span style="color:var(--text-muted);">Rejected</span>
          <span class="status-badge status-rejected"><?php echo (int)($counts['rejected'] ?? 0); ?></span>
        </div>
      </div>
    </div>

    <div class="side-info-card">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
        Quick Actions
      </h3>
      <a href="my-uploads.php" class="btn-download" style="margin-bottom:10px;">View My Uploads</a>
      <a href="upload.php" class="btn-outline" style="display:block;text-align:center;padding:12px;border-radius:9px;">Upload New Note</a>
    </div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>
