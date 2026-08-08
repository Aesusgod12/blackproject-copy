<?php
require_once '../config.php';
require_admin();

// ---- Handle actions (approve / reject / block / unblock / delete) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['note_id'], $_POST['do_action'])) {
    $note_id = (int)$_POST['note_id'];
    $do = $_POST['do_action'];

    if ($do === 'delete') {
        $stmt = $conn->prepare("SELECT file_path FROM notes WHERE id = ?");
        $stmt->bind_param('i', $note_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ($row) {
            $filePath = UPLOAD_DIR . $row['file_path'];
            if (file_exists($filePath)) @unlink($filePath);
        }
        $stmt = $conn->prepare("DELETE FROM notes WHERE id = ?");
        $stmt->bind_param('i', $note_id);
        $stmt->execute();
    } else {
        $map = ['approve' => 'approved', 'reject' => 'rejected', 'block' => 'blocked', 'unblock' => 'approved'];
        if (isset($map[$do])) {
            $newStatus = $map[$do];
            $stmt = $conn->prepare("UPDATE notes SET status = ? WHERE id = ?");
            $stmt->bind_param('si', $newStatus, $note_id);
            $stmt->execute();
        }
    }
    header('Location: notes.php?' . http_build_query($_GET));
    exit;
}

// ---- Filters ----
$tab = $_GET['tab'] ?? 'all';
$tab = in_array($tab, ['all', 'pending', 'approved', 'rejected', 'blocked']) ? $tab : 'all';
$search = trim($_GET['search'] ?? '');
$semester = trim($_GET['semester'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 8;

$where = [];
$params = [];
$types = '';

if ($tab !== 'all') {
    $where[] = 'n.status = ?';
    $params[] = $tab;
    $types .= 's';
}
if ($semester !== '') {
    $where[] = 'n.semester = ?';
    $params[] = (int)$semester;
    $types .= 'i';
}
if ($search !== '') {
    $where[] = '(n.title LIKE ? OR s.name LIKE ? OR u.full_name LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
    $types .= 'sss';
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$baseFrom = "FROM notes n JOIN subjects s ON s.id = n.subject_id JOIN users u ON u.id = n.uploaded_by $whereSql";

// total count for pagination
$countStmt = $conn->prepare("SELECT COUNT(*) c $baseFrom");
if ($types) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['c'];
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT n.id, n.title, n.semester, n.status, n.upload_date, s.name subject_name, u.full_name uploader
        $baseFrom ORDER BY n.upload_date DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$allTypes = $types . 'ii';
$allParams = array_merge($params, [$perPage, $offset]);
$stmt->bind_param($allTypes, ...$allParams);
$stmt->execute();
$notes = $stmt->get_result();

// tab counts
function countByStatus($conn, $status = null) {
    if ($status) {
        $s = $conn->prepare("SELECT COUNT(*) c FROM notes WHERE status = ?");
        $s->bind_param('s', $status);
        $s->execute();
        return $s->get_result()->fetch_assoc()['c'];
    }
    return $conn->query("SELECT COUNT(*) c FROM notes")->fetch_assoc()['c'];
}
$countAll = countByStatus($conn);
$countPending = countByStatus($conn, 'pending');
$countApproved = countByStatus($conn, 'approved');
$countRejected = countByStatus($conn, 'rejected');

function ordinal($n) {
    $suffixes = ['th','st','nd','rd'];
    $mod100 = $n % 100;
    $suffix = ($mod100 >= 11 && $mod100 <= 13) ? 'th' : ($suffixes[$n % 10] ?? 'th');
    return $n . $suffix;
}
function qs($overrides) {
    return http_build_query(array_merge($_GET, $overrides));
}

$page_title = 'Notes Management';
$active = 'notes';
include 'includes/header.php';
?>

<h1>Notes Management</h1>
<p class="admin-sub">Manage all notes from students.</p>

<div class="admin-toolbar">
  <form method="GET" class="admin-search">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
    <input type="text" name="search" placeholder="Search notes..." value="<?php echo e($search); ?>">
    <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
    <?php if ($semester !== ''): ?><input type="hidden" name="semester" value="<?php echo e($semester); ?>"><?php endif; ?>
  </form>
  <div class="admin-filters">
    <select class="admin-select" onchange="location.href='?'+updateParam('semester', this.value)">
      <option value="">All Semesters</option>
      <?php for ($i = 1; $i <= 8; $i++): ?>
        <option value="<?php echo $i; ?>" <?php echo $semester == $i ? 'selected' : ''; ?>>Semester <?php echo $i; ?></option>
      <?php endfor; ?>
    </select>
  </div>
</div>

<div class="admin-tabs">
  <a href="?<?php echo qs(['tab'=>'all','page'=>1]); ?>" class="<?php echo $tab==='all'?'active':''; ?>">All Notes (<?php echo $countAll; ?>)</a>
  <a href="?<?php echo qs(['tab'=>'pending','page'=>1]); ?>" class="tab-pending <?php echo $tab==='pending'?'active':''; ?>">Pending (<?php echo $countPending; ?>)</a>
  <a href="?<?php echo qs(['tab'=>'approved','page'=>1]); ?>" class="tab-approved <?php echo $tab==='approved'?'active':''; ?>">Approved (<?php echo $countApproved; ?>)</a>
  <a href="?<?php echo qs(['tab'=>'rejected','page'=>1]); ?>" class="tab-rejected <?php echo $tab==='rejected'?'active':''; ?>">Rejected (<?php echo $countRejected; ?>)</a>
</div>

<div class="admin-table-wrap">
  <table class="admin-table">
    <thead>
      <tr><th>Title</th><th>Subject</th><th>Semester</th><th>Uploaded By</th><th>Upload Date</th><th>Status</th><th>Actions</th></tr>
    </thead>
    <tbody>
      <?php if ($notes->num_rows === 0): ?>
        <tr><td colspan="7" class="admin-empty">No notes found.</td></tr>
      <?php endif; ?>
      <?php while ($n = $notes->fetch_assoc()): ?>
        <tr>
          <td><?php echo e($n['title']); ?></td>
          <td class="muted"><?php echo e($n['subject_name']); ?></td>
          <td class="muted"><?php echo ordinal((int)$n['semester']); ?></td>
          <td class="muted"><?php echo e($n['uploader']); ?></td>
          <td class="muted"><?php echo date('M j, Y', strtotime($n['upload_date'])); ?></td>
          <td><span class="status-badge status-<?php echo e($n['status']); ?>"><?php echo ucfirst(e($n['status'])); ?></span></td>
          <td>
            <div class="admin-row-actions">
              <a href="../note.php?id=<?php echo $n['id']; ?>" class="admin-btn blue" target="_blank">View</a>
              <?php if ($n['status'] === 'pending'): ?>
                <form method="POST" style="display:inline;"><input type="hidden" name="note_id" value="<?php echo $n['id']; ?>"><input type="hidden" name="do_action" value="approve"><button class="admin-btn green" type="submit">Approve</button></form>
                <form method="POST" style="display:inline;"><input type="hidden" name="note_id" value="<?php echo $n['id']; ?>"><input type="hidden" name="do_action" value="reject"><button class="admin-btn red" type="submit">Reject</button></form>
              <?php elseif ($n['status'] === 'approved'): ?>
                <form method="POST" style="display:inline;" onsubmit="return confirm('Block this note? It will no longer be visible to students.');"><input type="hidden" name="note_id" value="<?php echo $n['id']; ?>"><input type="hidden" name="do_action" value="block"><button class="admin-btn red" type="submit">Block</button></form>
              <?php elseif ($n['status'] === 'blocked'): ?>
                <form method="POST" style="display:inline;"><input type="hidden" name="note_id" value="<?php echo $n['id']; ?>"><input type="hidden" name="do_action" value="unblock"><button class="admin-btn green" type="submit">Unblock</button></form>
                <form method="POST" style="display:inline;" onsubmit="return confirm('Permanently delete this note?');"><input type="hidden" name="note_id" value="<?php echo $n['id']; ?>"><input type="hidden" name="do_action" value="delete"><button class="admin-btn red" type="submit">Delete</button></form>
              <?php else: ?>
                <form method="POST" style="display:inline;" onsubmit="return confirm('Permanently delete this note?');"><input type="hidden" name="note_id" value="<?php echo $n['id']; ?>"><input type="hidden" name="do_action" value="delete"><button class="admin-btn red" type="submit">Delete</button></form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>

  <div class="admin-pagination">
    <span class="pg-info">Showing <?php echo $totalRows === 0 ? 0 : ($offset+1); ?> to <?php echo min($offset+$perPage, $totalRows); ?> of <?php echo $totalRows; ?> notes</span>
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
