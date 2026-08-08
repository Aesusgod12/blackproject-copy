<?php
require_once '../config.php';
require_admin();

// ---- Handle actions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['comment_id'], $_POST['do_action'])) {
    $comment_id = (int)$_POST['comment_id'];
    $do = $_POST['do_action'];

    if ($do === 'delete') {
        $stmt = $conn->prepare("DELETE FROM comments WHERE id = ?");
        $stmt->bind_param('i', $comment_id);
        $stmt->execute();
    } elseif (in_array($do, ['hide', 'unhide'])) {
        $newStatus = $do === 'hide' ? 'hidden' : 'visible';
        $stmt = $conn->prepare("UPDATE comments SET status = ? WHERE id = ?");
        $stmt->bind_param('si', $newStatus, $comment_id);
        $stmt->execute();
    }
    header('Location: comments.php?' . http_build_query($_GET));
    exit;
}

// ---- Filters ----
$search = trim($_GET['search'] ?? '');
$noteFilter = trim($_GET['note_id'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

$where = [];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = '(c.comment_text LIKE ? OR u.full_name LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like; $params[] = $like;
    $types .= 'ss';
}
if ($noteFilter !== '') {
    $where[] = 'c.note_id = ?';
    $params[] = (int)$noteFilter;
    $types .= 'i';
}
if ($statusFilter !== '' && in_array($statusFilter, ['visible', 'hidden'])) {
    $where[] = 'c.status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$baseFrom = "FROM comments c JOIN users u ON u.id = c.user_id JOIN notes n ON n.id = c.note_id $whereSql";

$countStmt = $conn->prepare("SELECT COUNT(*) c $baseFrom");
if ($types) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['c'];
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT c.id, c.comment_text, c.status, c.created_at, u.full_name, n.id note_id, n.title note_title
        $baseFrom ORDER BY c.created_at DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$allTypes = $types . 'ii';
$allParams = array_merge($params, [$perPage, $offset]);
$stmt->bind_param($allTypes, ...$allParams);
$stmt->execute();
$comments = $stmt->get_result();

$noteOptions = $conn->query("SELECT id, title FROM notes ORDER BY title ASC");

function qs($overrides) { return http_build_query(array_merge($_GET, $overrides)); }

$page_title = 'Manage Comments';
$active = 'comments';
include 'includes/header.php';
?>

<h1>Manage Comments</h1>
<p class="admin-sub">View and manage all comments posted by students.</p>

<div class="admin-toolbar">
  <form method="GET" class="admin-search">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
    <input type="text" name="search" placeholder="Search comments..." value="<?php echo e($search); ?>">
    <?php if ($noteFilter !== ''): ?><input type="hidden" name="note_id" value="<?php echo e($noteFilter); ?>"><?php endif; ?>
    <?php if ($statusFilter !== ''): ?><input type="hidden" name="status" value="<?php echo e($statusFilter); ?>"><?php endif; ?>
  </form>
  <div class="admin-filters">
    <select class="admin-select" name="note_id" onchange="location.href='?'+updateParam('note_id', this.value)">
      <option value="">All Notes</option>
      <?php while ($no = $noteOptions->fetch_assoc()): ?>
        <option value="<?php echo $no['id']; ?>" <?php echo $noteFilter == $no['id'] ? 'selected' : ''; ?>><?php echo e($no['title']); ?></option>
      <?php endwhile; ?>
    </select>
    <select class="admin-select" onchange="location.href='?'+updateParam('status', this.value)">
      <option value="">All Status</option>
      <option value="visible" <?php echo $statusFilter==='visible'?'selected':''; ?>>Visible</option>
      <option value="hidden" <?php echo $statusFilter==='hidden'?'selected':''; ?>>Hidden</option>
    </select>
  </div>
</div>

<div class="admin-table-wrap">
  <table class="admin-table">
    <thead>
      <tr><th>Comment ID</th><th>Student Name</th><th>Note Title</th><th>Comment</th><th>Date</th><th>Status</th><th>Actions</th></tr>
    </thead>
    <tbody>
      <?php if ($comments->num_rows === 0): ?>
        <tr><td colspan="7" class="admin-empty">No comments found.</td></tr>
      <?php endif; ?>
      <?php while ($c = $comments->fetch_assoc()): ?>
        <tr>
          <td class="muted">#CMT<?php echo str_pad($c['id'], 3, '0', STR_PAD_LEFT); ?></td>
          <td><?php echo e($c['full_name']); ?></td>
          <td class="muted"><?php echo e($c['note_title']); ?></td>
          <td class="comment-cell" title="<?php echo e($c['comment_text']); ?>"><?php echo e($c['comment_text']); ?></td>
          <td class="muted"><?php echo date('M j, Y g:i A', strtotime($c['created_at'])); ?></td>
          <td><span class="status-badge status-<?php echo e($c['status']); ?>"><?php echo ucfirst(e($c['status'])); ?></span></td>
          <td>
            <div class="admin-row-actions">
              <?php if ($c['status'] === 'visible'): ?>
                <form method="POST" style="display:inline;"><input type="hidden" name="comment_id" value="<?php echo $c['id']; ?>"><input type="hidden" name="do_action" value="hide"><button class="admin-btn" type="submit">Hide</button></form>
              <?php else: ?>
                <form method="POST" style="display:inline;"><input type="hidden" name="comment_id" value="<?php echo $c['id']; ?>"><input type="hidden" name="do_action" value="unhide"><button class="admin-btn green" type="submit">Unhide</button></form>
              <?php endif; ?>
              <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this comment permanently?');"><input type="hidden" name="comment_id" value="<?php echo $c['id']; ?>"><input type="hidden" name="do_action" value="delete"><button class="admin-btn red" type="submit">Delete</button></form>
            </div>
          </td>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>

  <div class="admin-pagination">
    <span class="pg-info">Showing <?php echo $totalRows === 0 ? 0 : ($offset+1); ?> to <?php echo min($offset+$perPage, $totalRows); ?> of <?php echo $totalRows; ?> comments</span>
    <div class="pg-links">
      <a class="<?php echo $page<=1?'disabled':''; ?>" href="?<?php echo qs(['page'=>$page-1]); ?>">&lsaquo;</a>
      <?php for ($p = 1; $p <= $totalPages; $p++): ?>
        <?php if ($p === 1 || $p === $totalPages || abs($p - $page) <= 1): ?>
          <a class="<?php echo $p===$page?'current':''; ?>" href="?<?php echo qs(['page'=>$p]); ?>"><?php echo $p; ?></a>
        <?php elseif (abs($p - $page) === 2): ?>
          <span>&hellip;</span>
        <?php endif; ?>
      <?php endfor; ?>
      <a class="<?php echo $page>=$totalPages?'disabled':''; ?>" href="?<?php echo qs(['page'=>$page+1]); ?>">&rsaquo;</a>
    </div>
  </div>
</div>

<script>
function updateParam(key, value) {
  const params = new URLSearchParams(window.location.search);
  if (value === '') { params.delete(key); } else { params.set(key, value); }
  params.set('page', 1);
  return params.toString();
}
</script>

<?php include 'includes/footer.php'; ?>
