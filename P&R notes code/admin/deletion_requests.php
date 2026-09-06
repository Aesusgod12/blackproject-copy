<?php
require_once '../config.php';
require_admin();

// ---- Handle approval/rejection of deletion requests ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_id'], $_POST['do_action'])) {
    $request_id = (int)$_POST['request_id'];
    $do = $_POST['do_action'];
    
    if (in_array($do, ['approve', 'reject'])) {
        // Get the deletion request details
        $stmt = $conn->prepare("SELECT dr.note_id, dr.user_id, n.file_path 
                                FROM deletion_requests dr 
                                JOIN notes n ON n.id = dr.note_id 
                                WHERE dr.id = ?");
        $stmt->bind_param('i', $request_id);
        $stmt->execute();
        $request = $stmt->get_result()->fetch_assoc();
        
        if ($request) {
            if ($do === 'approve') {
                // Delete the note and file
                $filePath = UPLOAD_DIR . $request['file_path'];
                if (file_exists($filePath)) {
                    @unlink($filePath);
                }
                
                // Delete the note from database
                $deleteStmt = $conn->prepare("DELETE FROM notes WHERE id = ?");
                $deleteStmt->bind_param('i', $request['note_id']);
                $deleteStmt->execute();
                
                // Mark the deletion request as approved
                $updateStmt = $conn->prepare("UPDATE deletion_requests SET status = 'approved', admin_id = ? WHERE id = ?");
                $updateStmt->bind_param('ii', $_SESSION['user_id'], $request_id);
                $updateStmt->execute();
            } else {
                // Reject the deletion request
                $updateStmt = $conn->prepare("UPDATE deletion_requests SET status = 'rejected', admin_id = ? WHERE id = ?");
                $updateStmt->bind_param('ii', $_SESSION['user_id'], $request_id);
                $updateStmt->execute();
            }
        }
    }
    
    header('Location: deletion_requests.php?' . http_build_query($_GET));
    exit;
}

// ---- Filters ----
$tab = $_GET['tab'] ?? 'pending';
$tab = in_array($tab, ['pending', 'approved', 'rejected', 'all']) ? $tab : 'pending';
$search = trim($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 8;

$where = [];
$params = [];
$types = '';

if ($tab !== 'all') {
    $where[] = 'dr.status = ?';
    $params[] = $tab;
    $types .= 's';
}
if ($search !== '') {
    $where[] = '(n.title LIKE ? OR u.full_name LIKE ? OR ur.full_name LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
    $types .= 'sss';
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$baseFrom = "FROM deletion_requests dr 
             JOIN notes n ON n.id = dr.note_id 
             JOIN subjects s ON s.id = n.subject_id 
             JOIN users u ON u.id = dr.user_id 
             LEFT JOIN users ur ON ur.id = dr.admin_id 
             $whereSql";

// total count for pagination
$countStmt = $conn->prepare("SELECT COUNT(*) c $baseFrom");
if ($types) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['c'];
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT dr.id, dr.note_id, dr.user_id, dr.status, dr.created_at, 
               n.title, n.semester, u.full_name user_name, ur.full_name admin_name,
               s.name subject_name
        $baseFrom 
        ORDER BY dr.created_at DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$allTypes = $types . 'ii';
$allParams = array_merge($params, [$perPage, $offset]);
$stmt->bind_param($allTypes, ...$allParams);
$stmt->execute();
$requests = $stmt->get_result();

// tab counts
function countDeleteRequests($conn, $status = null) {
    if ($status) {
        $s = $conn->prepare("SELECT COUNT(*) c FROM deletion_requests WHERE status = ?");
        $s->bind_param('s', $status);
        $s->execute();
        return $s->get_result()->fetch_assoc()['c'];
    }
    return $conn->query("SELECT COUNT(*) c FROM deletion_requests")->fetch_assoc()['c'];
}
$countAll = countDeleteRequests($conn);
$countPending = countDeleteRequests($conn, 'pending');
$countApproved = countDeleteRequests($conn, 'approved');
$countRejected = countDeleteRequests($conn, 'rejected');

$page_title = 'Note Deletion Requests';
$admin_section = 'deletion_requests';
include 'includes/header.php';
?>

<div class="admin-wrap">
  <h1 style="margin-bottom:28px;">Note Deletion Requests</h1>
  
  <!-- Tabs -->
  <div class="admin-tabs">
    <a href="?tab=pending" class="<?php echo $tab === 'pending' ? 'active' : ''; ?>">
      🕐 Pending <span style="margin-left:6px;font-size:.8rem;opacity:.7;">(<?php echo $countPending; ?>)</span>
    </a>
    <a href="?tab=approved" class="<?php echo $tab === 'approved' ? 'active' : ''; ?>">
      ✓ Approved <span style="margin-left:6px;font-size:.8rem;opacity:.7;">(<?php echo $countApproved; ?>)</span>
    </a>
    <a href="?tab=rejected" class="<?php echo $tab === 'rejected' ? 'active' : ''; ?>">
      ✕ Rejected <span style="margin-left:6px;font-size:.8rem;opacity:.7;">(<?php echo $countRejected; ?>)</span>
    </a>
    <a href="?tab=all" class="<?php echo $tab === 'all' ? 'active' : ''; ?>">
      📋 All <span style="margin-left:6px;font-size:.8rem;opacity:.7;">(<?php echo $countAll; ?>)</span>
    </a>
  </div>

  <!-- Search -->
  <form method="GET" action="deletion_requests.php" style="margin-bottom:20px;display:flex;gap:12px;">
    <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
    <input type="text" name="search" placeholder="Search by note title or user..." value="<?php echo e($search); ?>" 
           style="flex:1;padding:12px 16px;border:1px solid var(--border-soft-2);border-radius:12px;background:linear-gradient(135deg, rgba(30,27,240,0.08), rgba(34,211,238,0.05));color:#fff;">
    <button type="submit" class="btn-outline" style="padding:12px 24px;">Search</button>
  </form>

  <!-- Table -->
  <?php if ($requests->num_rows > 0): ?>
    <table class="admin-table">
      <thead>
        <tr>
          <th>Note Title</th>
          <th>Subject</th>
          <th>Requested By</th>
          <th>Requested</th>
          <th>Status</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php while ($r = $requests->fetch_assoc()): ?>
          <tr>
            <td><strong><?php echo e($r['title']); ?></strong></td>
            <td><?php echo e($r['subject_name']); ?> (Sem <?php echo $r['semester']; ?>)</td>
            <td><?php echo e($r['user_name']); ?></td>
            <td><?php echo date('M j, Y g:i A', strtotime($r['created_at'])); ?></td>
            <td>
              <?php if ($r['status'] === 'pending'): ?>
                <span class="status-badge" style="background:rgba(234,179,8,.18);color:#fbbf24;border:1px solid rgba(234,179,8,.4);">Pending</span>
              <?php elseif ($r['status'] === 'approved'): ?>
                <span class="status-badge" style="background:rgba(22,163,74,.18);color:#4ade80;border:1px solid rgba(22,163,74,.4);">✓ Approved</span>
              <?php else: ?>
                <span class="status-badge" style="background:rgba(220,38,38,.18);color:#f87171;border:1px solid rgba(220,38,38,.4);">✕ Rejected</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($r['status'] === 'pending'): ?>
                <form method="POST" style="display:inline;">
                  <input type="hidden" name="request_id" value="<?php echo (int)$r['id']; ?>">
                  <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
                  <button type="submit" name="do_action" value="approve" class="btn-approve" style="margin-right:6px;">Approve</button>
                  <button type="submit" name="do_action" value="reject" class="btn-reject">Reject</button>
                </form>
              <?php else: ?>
                <span style="color:var(--text-muted);font-size:.85rem;">
                  <?php if ($r['admin_name']): ?>
                    By <?php echo e($r['admin_name']); ?>
                  <?php endif; ?>
                </span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
      <div style="margin-top:24px;text-align:center;">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
          <a href="?tab=<?php echo e($tab); ?>&page=<?php echo $i; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>" 
             class="btn-outline" style="margin:0 4px;padding:8px 14px;font-size:.9rem;<?php echo $page === $i ? 'background:var(--grad);border-color:transparent;color:#fff;' : ''; ?>">
            <?php echo $i; ?>
          </a>
        <?php endfor; ?>
      </div>
    <?php endif; ?>
  <?php else: ?>
    <div class="no-results" style="padding:60px 40px;text-align:center;">
      <p style="color:var(--text-muted);font-size:1.1rem;">No deletion requests found.</p>
    </div>
  <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
