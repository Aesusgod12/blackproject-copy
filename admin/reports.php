<?php
require_once '../config.php';
require_admin();

// ---- Handle actions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['report_id'], $_POST['do_action'])) {
    $report_id = (int)$_POST['report_id'];
    $do = $_POST['do_action'];

    if ($do === 'resolve') {
        $stmt = $conn->prepare("UPDATE reports SET status = 'resolved' WHERE id = ?");
        $stmt->bind_param('i', $report_id);
        $stmt->execute();
    } elseif ($do === 'delete_note') {
        // Remove the reported note entirely, and resolve all reports tied to it
        $stmt = $conn->prepare("SELECT note_id FROM reports WHERE id = ?");
        $stmt->bind_param('i', $report_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ($row) {
            $note_id = (int)$row['note_id'];
            $fstmt = $conn->prepare("SELECT file_path FROM notes WHERE id = ?");
            $fstmt->bind_param('i', $note_id);
            $fstmt->execute();
            $fr = $fstmt->get_result()->fetch_assoc();
            if ($fr) {
                $filePath = UPLOAD_DIR . $fr['file_path'];
                if (file_exists($filePath)) @unlink($filePath);
            }
            $dstmt = $conn->prepare("DELETE FROM notes WHERE id = ?");
            $dstmt->bind_param('i', $note_id);
            $dstmt->execute(); // cascades to delete the reports rows too
        }
    }
    header('Location: reports.php?' . http_build_query($_GET));
    exit;
}

// ---- Filters ----
$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 5;

$where = [];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = '(n.title LIKE ? OR ru.full_name LIKE ? OR r.reason LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
    $types .= 'sss';
}
if ($statusFilter !== '' && in_array($statusFilter, ['pending', 'resolved'])) {
    $where[] = 'r.status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$baseFrom = "FROM reports r
             JOIN users ru ON ru.id = r.user_id
             JOIN notes n ON n.id = r.note_id
             $whereSql";

$countStmt = $conn->prepare("SELECT COUNT(*) c $baseFrom");
if ($types) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['c'];
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT r.id, r.reason, r.status, r.created_at, ru.full_name reporter_name, n.id note_id, n.title note_title
        $baseFrom ORDER BY r.created_at DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$allTypes = $types . 'ii';
$allParams = array_merge($params, [$perPage, $offset]);
$stmt->bind_param($allTypes, ...$allParams);
$stmt->execute();
$reports = $stmt->get_result();

function qs($overrides) { return http_build_query(array_merge($_GET, $overrides)); }

$page_title = 'Reports';
$active = 'reports';
include 'includes/header.php';
?>

<h1>Reports</h1>
<p class="admin-sub">View and manage notes reported by students.</p>

<div class="admin-toolbar">
  <form method="GET" class="admin-search">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
    <input type="text" name="search" placeholder="Search reports..." value="<?php echo e($search); ?>">
    <?php if ($statusFilter !== ''): ?><input type="hidden" name="status" value="<?php echo e($statusFilter); ?>"><?php endif; ?>
  </form>
  <div class="admin-filters">
    <select class="admin-select" onchange="location.href='?'+updateParam('status', this.value)">
      <option value="">All Status</option>
      <option value="pending" <?php echo $statusFilter==='pending'?'selected':''; ?>>Pending</option>
      <option value="resolved" <?php echo $statusFilter==='resolved'?'selected':''; ?>>Resolved</option>
    </select>
  </div>
</div>

<div class="admin-table-wrap">
  <table class="admin-table">
    <thead>
      <tr><th>Report ID</th><th>Reported By</th><th>Note Title</th><th>Reason</th><th>Date</th><th>Status</th><th>Actions</th></tr>
    </thead>
    <tbody>
      <?php if ($reports->num_rows === 0): ?>
        <tr><td colspan="7" class="admin-empty">No reports found.</td></tr>
      <?php endif; ?>
      <?php while ($r = $reports->fetch_assoc()): ?>
        <tr>
          <td class="muted">#RPT<?php echo str_pad($r['id'], 3, '0', STR_PAD_LEFT); ?></td>
          <td><?php echo e($r['reporter_name']); ?></td>
          <td class="muted"><?php echo e($r['note_title']); ?></td>
          <td class="muted"><?php echo e($r['reason']); ?></td>
          <td class="muted"><?php echo date('M j, Y g:i A', strtotime($r['created_at'])); ?></td>
          <td><span class="status-badge status-<?php echo e($r['status']); ?>"><?php echo ucfirst(e($r['status'])); ?></span></td>
          <td>
            <div class="admin-row-actions">
              <a href="../note.php?id=<?php echo $r['note_id']; ?>" class="admin-btn blue" target="_blank">View</a>
              <form method="POST" style="display:inline;" onsubmit="return confirm('Delete the reported note permanently?');"><input type="hidden" name="report_id" value="<?php echo $r['id']; ?>"><input type="hidden" name="do_action" value="delete_note"><button class="admin-btn red" type="submit">Delete Note</button></form>
              <?php if ($r['status'] === 'pending'): ?>
                <form method="POST" style="display:inline;"><input type="hidden" name="report_id" value="<?php echo $r['id']; ?>"><input type="hidden" name="do_action" value="resolve"><button class="admin-btn" type="submit">Ignore</button></form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>

  <div class="admin-pagination">
    <span class="pg-info">Showing <?php echo $totalRows === 0 ? 0 : ($offset+1); ?> to <?php echo min($offset+$perPage, $totalRows); ?> of <?php echo $totalRows; ?> reports</span>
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
