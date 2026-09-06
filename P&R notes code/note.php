<?php
require_once 'config.php';
// Viewing a note requires login.
require_login();

$id = (int)($_GET['id'] ?? 0);

// Admins can preview a note regardless of status (pending/rejected/blocked);
// everyone else can only view approved notes.
$statusClause = is_admin() ? '' : "AND n.status = 'approved'";
$stmt = $conn->prepare("SELECT n.*, s.name AS subject_name, u.full_name AS uploader_name
                         FROM notes n
                         JOIN subjects s ON s.id = n.subject_id
                         JOIN users u ON u.id = n.uploaded_by
                         WHERE n.id = ? $statusClause");
$stmt->bind_param('i', $id);
$stmt->execute();
$note = $stmt->get_result()->fetch_assoc();

if (!$note) {
    header('Location: notes.php');
    exit;
}

// Handle new comment submission (requires login)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['comment_text'])) {
    if (!is_logged_in()) {
        header('Location: login.php?redirect=' . urlencode('note.php?id=' . $id));
        exit;
    }
    $text = trim($_POST['comment_text']);
    if ($text !== '') {
        $cstmt = $conn->prepare("INSERT INTO comments (note_id, user_id, comment_text) VALUES (?,?,?)");
        $cstmt->bind_param('iis', $id, $_SESSION['user_id'], $text);
        $cstmt->execute();
    }
    header('Location: note.php?id=' . $id . '#comments');
    exit;
}

// Handle report submission (requires login)
$report_success = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['report_reason'])) {
    if (!is_logged_in()) {
        header('Location: login.php?redirect=' . urlencode('note.php?id=' . $id));
        exit;
    }
    $reason = trim($_POST['report_reason']);
    if ($reason !== '') {
        $rstmt = $conn->prepare("INSERT INTO reports (note_id, user_id, reason) VALUES (?,?,?)");
        $rstmt->bind_param('iis', $id, $_SESSION['user_id'], $reason);
        $rstmt->execute();
        $report_success = true;
    }
}

$cstmt = $conn->prepare("SELECT c.*, u.full_name FROM comments c JOIN users u ON u.id = c.user_id WHERE c.note_id = ? AND c.status = 'visible' ORDER BY c.created_at ASC");
$cstmt->bind_param('i', $id);
$cstmt->execute();
$comments = $cstmt->get_result();
$comment_count = $comments->num_rows;

$page_title = $note['subject_name'];
$active = 'notes';
include 'includes/header.php';
?>

<div class="note-detail-wrap">
  <a href="notes.php" class="back-link">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
    Back to All Notes
  </a>

  <div class="detail-grid">
    <div>
<div class="viewer-panel">
        <div class="viewer-toolbar">
          <button type="button" id="pdf-prev" class="toolbar-btn" title="Previous page">&#9664;</button>
          <span class="page-indicator"><span id="pdf-page-num">1</span> / <span id="pdf-total-pages">…</span></span>
          <button type="button" id="pdf-next" class="toolbar-btn" title="Next page">&#9654;</button>
          <div class="spacer"></div>
          <span class="zoom-indicator" id="pdf-zoom">100%</span>
        </div>
<div id="pdf-viewer" data-src="<?php echo UPLOAD_URL . $note['file_path']; ?>" class="pdf-canvas-wrap">
          <canvas id="pdf-canvas"></canvas>
          <div id="pdf-error" style="display:none;color:#fca5a5;padding:20px;text-align:center;">
            Unable to load this document. <a href="download.php?id=<?php echo $id; ?>" style="color:#5f85ff;">Download it instead</a>.
          </div>
        </div>
      </div>

      <div class="comments-panel" id="comments">
        <h2>Comments (<?php echo $comment_count; ?>)</h2>
        <?php if (is_logged_in()): ?>
        <form method="POST" action="note.php?id=<?php echo $id; ?>" class="comment-form">
          <input type="text" name="comment_text" placeholder="Write a comment..." required>
          <button type="submit">Post</button>
        </form>
        <?php else: ?>
        <p class="hint-text"><a href="login.php?redirect=<?php echo urlencode('note.php?id=' . $id); ?>" style="color:#5f85ff;">Log in</a> to post a comment.</p>
        <?php endif; ?>
        <?php while ($c = $comments->fetch_assoc()): ?>
          <div class="comment-item">
            <div class="comment-avatar"><?php echo e(strtoupper(substr($c['full_name'],0,1))); ?></div>
            <div class="comment-body">
              <div class="comment-head">
                <span class="comment-name"><?php echo e($c['full_name']); ?></span>
                <span class="comment-date"><?php echo date('M j, Y', strtotime($c['created_at'])); ?></span>
              </div>
              <div class="comment-text"><?php echo nl2br(e($c['comment_text'])); ?></div>
            </div>
          </div>
        <?php endwhile; ?>
      </div>
    </div>

    <div>
      <div class="sidebar-card">
        <h2><?php echo e($note['subject_name']); ?></h2>
        <div class="meta-row">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          <div><div class="meta-label">Semester</div><div class="meta-value"><?php echo ordinal((int)$note['semester']); ?> Semester</div></div>
        </div>
        <div class="meta-row">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
          <div><div class="meta-label">Subject</div><div class="meta-value"><?php echo e($note['subject_name']); ?></div></div>
        </div>
        <div class="meta-row">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          <div><div class="meta-label">Uploaded By</div><div class="meta-value"><?php echo e($note['uploader_name']); ?></div></div>
        </div>
        <div class="meta-row">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          <div><div class="meta-label">Upload Date</div><div class="meta-value"><?php echo date('F j, Y', strtotime($note['upload_date'])); ?></div></div>
        </div>
        <a href="download.php?id=<?php echo $id; ?>" class="btn-download">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
          Download Note
        </a>

        <?php if (is_logged_in()): ?>
        <form method="POST" action="note.php?id=<?php echo $id; ?>" onsubmit="return promptReport(this)">
          <input type="hidden" name="report_reason" id="report_reason_field">
          <?php if ($report_success): ?>
            <p class="hint-text" style="color:#4ade80;margin-top:10px;">Thanks, your report was submitted for review.</p>
          <?php else: ?>
            <button type="submit" class="btn-report">Report this note</button>
          <?php endif; ?>
        </form>
        <?php else: ?>
        <p class="hint-text" style="margin-top:10px;"><a href="login.php?redirect=<?php echo urlencode('note.php?id=' . $id); ?>" style="color:#5f85ff;">Log in</a> to report this note.</p>
        <?php endif; ?>
      </div>

      <div class="sidebar-card">
        <h2>About this note</h2>
        <p class="about-note-text"><?php echo nl2br(e($note['description'] ?: 'No description provided.')); ?></p>
      </div>
    </div>
  </div>
</div>

<script>
function promptReport(form){
  var reason = prompt("Why are you reporting this note?");
  if(!reason){ return false; }
  document.getElementById('report_reason_field').value = reason;
  return true;
}
</script>

<!-- Inline PDF viewer (PDF.js) — renders on canvas, no browser download toolbar -->
<script src="vendor/pdfjs/pdf.min.js"></script>
<script src="js/pdf-viewer.js"></script>

<?php
function ordinal($n) {
    $suffixes = ['th','st','nd','rd'];
    $mod100 = $n % 100;
    $suffix = ($mod100 >= 11 && $mod100 <= 13) ? 'th' : ($suffixes[$n % 10] ?? 'th');
    return $n . $suffix;
}
include 'includes/footer.php';
?>
