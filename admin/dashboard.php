<?php
require_once '../config.php';
require_admin();

$totalNotes    = $conn->query("SELECT COUNT(*) c FROM notes")->fetch_assoc()['c'];
$pendingNotes  = $conn->query("SELECT COUNT(*) c FROM notes WHERE status='pending'")->fetch_assoc()['c'];
$totalComments = $conn->query("SELECT COUNT(*) c FROM comments")->fetch_assoc()['c'];
$totalReports  = $conn->query("SELECT COUNT(*) c FROM reports")->fetch_assoc()['c'];
$deletionRequests = $conn->query("SELECT COUNT(*) c FROM deletion_requests WHERE status='pending'")->fetch_assoc()['c'];

$recentNotes = $conn->query(
    "SELECT n.id, n.title, n.status, n.upload_date, s.name subject_name, u.full_name uploader
     FROM notes n
     JOIN subjects s ON s.id = n.subject_id
     JOIN users u ON u.id = n.uploaded_by
     ORDER BY n.upload_date DESC LIMIT 5"
);

$recentComments = $conn->query(
    "SELECT c.id, c.comment_text, c.status, c.created_at, u.full_name, n.title note_title
     FROM comments c
     JOIN users u ON u.id = c.user_id
     JOIN notes n ON n.id = c.note_id
     ORDER BY c.created_at DESC LIMIT 5"
);

$page_title = 'Dashboard';
$active = 'dashboard';
include 'includes/header.php';
?>

<h1>Dashboard</h1>
<p class="admin-sub">Welcome back, Admin! Here's an overview of your platform.</p>

<div class="admin-stats-row">
  <div class="admin-stat-card">
    <div class="admin-stat-top">
      <div class="admin-stat-icon blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg></div>
      <div>
        <div class="admin-stat-label">Total Notes</div>
        <div class="admin-stat-num"><?php echo (int)$totalNotes; ?></div>
      </div>
    </div>
    <a href="notes.php" class="admin-stat-link">View all notes &rarr;</a>
  </div>

  <div class="admin-stat-card">
    <div class="admin-stat-top">
      <div class="admin-stat-icon orange"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
      <div>
        <div class="admin-stat-label">Pending Notes</div>
        <div class="admin-stat-num"><?php echo (int)$pendingNotes; ?></div>
      </div>
    </div>
    <a href="notes.php?tab=pending" class="admin-stat-link">Review pending notes &rarr;</a>
  </div>

  <div class="admin-stat-card">
    <div class="admin-stat-top">
      <div class="admin-stat-icon green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg></div>
      <div>
        <div class="admin-stat-label">Comments</div>
        <div class="admin-stat-num"><?php echo (int)$totalComments; ?></div>
      </div>
    </div>
    <a href="comments.php" class="admin-stat-link">Manage comments &rarr;</a>
  </div>

  <div class="admin-stat-card">
    <div class="admin-stat-top">
      <div class="admin-stat-icon red"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg></div>
      <div>
        <div class="admin-stat-label">Reports</div>
        <div class="admin-stat-num"><?php echo (int)$totalReports; ?></div>
      </div>
    </div>
    <a href="reports.php" class="admin-stat-link">View reports &rarr;</a>
  </div>

  <div class="admin-stat-card">
    <div class="admin-stat-top">
      <div class="admin-stat-icon red"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg></div>
      <div>
        <div class="admin-stat-label">Deletion Requests</div>
        <div class="admin-stat-num"><?php echo (int)$deletionRequests; ?></div>
      </div>
    </div>
    <a href="deletion_requests.php" class="admin-stat-link">Review requests &rarr;</a>
  </div>
</div>

<div class="admin-panel">
  <div class="admin-panel-head">
    <h2>Recent Notes</h2>
    <a href="notes.php">View All</a>
  </div>
  <div class="admin-table-wrap" style="border:none;border-radius:0;">
    <table class="admin-table">
      <thead><tr><th>Title</th><th>Subject</th><th>Uploaded By</th><th>Date</th><th>Status</th></tr></thead>
      <tbody>
        <?php if ($recentNotes->num_rows === 0): ?>
          <tr><td colspan="5" class="admin-empty">No notes yet.</td></tr>
        <?php endif; ?>
        <?php while ($n = $recentNotes->fetch_assoc()): ?>
          <tr>
<td><a href="view_note.php?id=<?php echo $n['id']; ?>" style="color:#5f85ff;"><?php echo e($n['title']); ?></a></td>
            <td class="muted"><?php echo e($n['subject_name']); ?></td>
            <td class="muted"><?php echo e($n['uploader']); ?></td>
            <td class="muted"><?php echo date('M j, Y', strtotime($n['upload_date'])); ?></td>
            <td><span class="status-badge status-<?php echo e($n['status']); ?>"><?php echo ucfirst(e($n['status'])); ?></span></td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="admin-panel">
  <div class="admin-panel-head">
    <h2>Recent Comments</h2>
    <a href="comments.php">View All</a>
  </div>
  <div class="admin-table-wrap" style="border:none;border-radius:0;">
    <table class="admin-table">
      <thead><tr><th>Student Name</th><th>Note Title</th><th>Comment</th><th>Date</th><th>Status</th></tr></thead>
      <tbody>
        <?php if ($recentComments->num_rows === 0): ?>
          <tr><td colspan="5" class="admin-empty">No comments yet.</td></tr>
        <?php endif; ?>
        <?php while ($c = $recentComments->fetch_assoc()): ?>
          <tr>
            <td><?php echo e($c['full_name']); ?></td>
            <td class="muted"><?php echo e($c['note_title']); ?></td>
            <td class="comment-cell muted"><?php echo e($c['comment_text']); ?></td>
            <td class="muted"><?php echo date('M j, Y g:i A', strtotime($c['created_at'])); ?></td>
            <td><span class="status-badge status-<?php echo e($c['status']); ?>"><?php echo ucfirst(e($c['status'])); ?></span></td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include 'includes/footer.php'; ?>
