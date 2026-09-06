<?php
require_once '../config.php';
require_admin();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_id'], $_POST['do_action'])) {
    $userId = (int)$_POST['user_id'];
    $action = $_POST['do_action'];
    if ($userId === (int)$_SESSION['user_id']) {
        $error = 'You cannot block your own administrator account.';
    } elseif (!in_array($action, ['block', 'unblock'], true)) {
        $error = 'Invalid user action.';
    } else {
        // Administrators are intentionally excluded from user moderation.
        $blocked = $action === 'block' ? 1 : 0;
        $stmt = $conn->prepare('UPDATE users SET is_blocked = ? WHERE id = ? AND is_admin = 0');
        $stmt->bind_param('ii', $blocked, $userId);
        $stmt->execute();
        if ($stmt->affected_rows === 1) {
            $message = $blocked ? 'User has been blocked.' : 'User has been unblocked.';
        } else {
            $error = 'User was not found or cannot be managed.';
        }
    }
}

$selectedId = (int)($_GET['id'] ?? 0);
$selectedUser = null;
$userUploads = null;
if ($selectedId > 0) {
    $stmt = $conn->prepare('SELECT id, full_name, email, username, is_blocked, created_at FROM users WHERE id = ? AND is_admin = 0');
    $stmt->bind_param('i', $selectedId);
    $stmt->execute();
    $selectedUser = $stmt->get_result()->fetch_assoc();
    if ($selectedUser) {
        $stmt = $conn->prepare('SELECT n.id, n.title, n.status, n.upload_date, s.name AS subject_name, n.semester FROM notes n JOIN subjects s ON s.id = n.subject_id WHERE n.uploaded_by = ? ORDER BY n.upload_date DESC');
        $stmt->bind_param('i', $selectedId);
        $stmt->execute();
        $userUploads = $stmt->get_result();
    }
}

$search = trim($_GET['search'] ?? '');
if ($search !== '') {
    $like = '%' . $search . '%';
    $stmt = $conn->prepare('SELECT u.id, u.full_name, u.email, u.username, u.is_blocked, u.created_at, COUNT(n.id) AS upload_count FROM users u LEFT JOIN notes n ON n.uploaded_by = u.id WHERE u.is_admin = 0 AND (u.full_name LIKE ? OR u.email LIKE ? OR u.username LIKE ?) GROUP BY u.id ORDER BY u.created_at DESC');
    $stmt->bind_param('sss', $like, $like, $like);
    $stmt->execute();
    $users = $stmt->get_result();
} else {
    $users = $conn->query('SELECT u.id, u.full_name, u.email, u.username, u.is_blocked, u.created_at, COUNT(n.id) AS upload_count FROM users u LEFT JOIN notes n ON n.uploaded_by = u.id WHERE u.is_admin = 0 GROUP BY u.id ORDER BY u.created_at DESC');
}

$page_title = 'Manage Users';
$active = 'users';
include 'includes/header.php';
?>

<h1>Manage Users</h1>
<p class="admin-sub">Review user information and uploads, then block or restore access when needed.</p>

<?php if ($message): ?><div class="alert alert-success"><?php echo e($message); ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?php echo e($error); ?></div><?php endif; ?>

<form method="GET" class="admin-search" style="max-width:520px;margin:20px 0;">
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
  <input name="search" value="<?php echo e($search); ?>" placeholder="Search name, email, or username">
</form>

<div class="admin-table-wrap">
  <table class="admin-table">
    <thead><tr><th>User</th><th>Email</th><th>Username</th><th>Joined</th><th>Uploads</th><th>Access</th><th>Actions</th></tr></thead>
    <tbody>
    <?php if ($users->num_rows === 0): ?><tr><td colspan="7" class="admin-empty">No users found.</td></tr><?php endif; ?>
    <?php while ($user = $users->fetch_assoc()): ?>
      <tr>
        <td><?php echo e($user['full_name']); ?></td>
        <td class="muted"><?php echo e($user['email']); ?></td>
        <td class="muted">@<?php echo e($user['username']); ?></td>
        <td class="muted"><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
        <td><?php echo (int)$user['upload_count']; ?></td>
        <td><span class="status-badge <?php echo $user['is_blocked'] ? 'status-rejected' : 'status-approved'; ?>"><?php echo $user['is_blocked'] ? 'Blocked' : 'Active'; ?></span></td>
        <td><div class="admin-row-actions">
          <a class="admin-btn blue" href="users.php?id=<?php echo (int)$user['id']; ?><?php echo $search !== '' ? '&amp;search=' . urlencode($search) : ''; ?>">View uploads</a>
          <form method="POST" style="display:inline" onsubmit="return confirm('<?php echo $user['is_blocked'] ? 'Restore access for this user?' : 'Block this user immediately?'; ?>');">
            <input type="hidden" name="user_id" value="<?php echo (int)$user['id']; ?>">
            <button class="admin-btn <?php echo $user['is_blocked'] ? 'green' : 'red'; ?>" name="do_action" value="<?php echo $user['is_blocked'] ? 'unblock' : 'block'; ?>" type="submit"><?php echo $user['is_blocked'] ? 'Unblock' : 'Block'; ?></button>
          </form>
        </div></td>
      </tr>
    <?php endwhile; ?>
    </tbody>
  </table>
</div>

<?php if ($selectedUser): ?>
<div class="admin-panel" style="margin-top:28px;padding:24px;">
  <h2 style="margin-top:0;">Uploads by <?php echo e($selectedUser['full_name']); ?></h2>
  <p class="admin-sub"><?php echo e($selectedUser['email']); ?> &middot; @<?php echo e($selectedUser['username']); ?></p>
  <table class="admin-table">
    <thead><tr><th>Title</th><th>Subject</th><th>Semester</th><th>Uploaded</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php if ($userUploads->num_rows === 0): ?><tr><td colspan="6" class="admin-empty">This user has not uploaded any notes.</td></tr><?php endif; ?>
    <?php while ($note = $userUploads->fetch_assoc()): ?>
      <tr><td><?php echo e($note['title']); ?></td><td class="muted"><?php echo e($note['subject_name']); ?></td><td><?php echo (int)$note['semester']; ?></td><td class="muted"><?php echo date('M j, Y', strtotime($note['upload_date'])); ?></td><td><span class="status-badge status-<?php echo e($note['status']); ?>"><?php echo ucfirst(e($note['status'])); ?></span></td><td><a class="admin-btn blue" href="view_note.php?id=<?php echo (int)$note['id']; ?>">View</a></td></tr>
    <?php endwhile; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
