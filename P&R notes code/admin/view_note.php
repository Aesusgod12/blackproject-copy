<?php
/**
 * admin/view_note.php — In-panel note viewer for admins.
 *
 * Lets the admin preview any note (pending / approved / rejected / blocked)
 * directly inside the admin panel — no redirect to the user page, and no
 * forced download. The PDF is rendered inline via view_pdf.php.
 */
require_once '../config.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: notes.php');
    exit;
}

$stmt = $conn->prepare("SELECT n.id, n.title, n.description, n.semester, n.status, n.file_path, n.upload_date,
                               s.name AS subject_name, u.full_name AS uploader_name
                        FROM notes n
                        JOIN subjects s ON s.id = n.subject_id
                        JOIN users u ON u.id = n.uploaded_by
                        WHERE n.id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$note = $stmt->get_result()->fetch_assoc();

if (!$note) {
    header('Location: notes.php');
    exit;
}

// Quick approve/reject from within the viewer.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_action'])) {
    $do = $_POST['do_action'];
    $map = ['approve' => 'approved', 'reject' => 'rejected', 'block' => 'blocked', 'unblock' => 'approved'];
    if (isset($map[$do])) {
        $feedback = trim($_POST['rejection_feedback'] ?? '');
        if ($do === 'reject' && $feedback === '') {
            $actionError = 'A rejection reason is required.';
        } elseif ($do === 'reject') {
            $upd = $conn->prepare("UPDATE notes SET status = ?, rejection_feedback = ? WHERE id = ?");
            $upd->bind_param('ssi', $map[$do], $feedback, $id);
            $upd->execute();
        } else {
            $upd = $conn->prepare("UPDATE notes SET status = ?, rejection_feedback = NULL WHERE id = ?");
            $upd->bind_param('si', $map[$do], $id);
            $upd->execute();
        }
        // Refresh the note data so the status shown is current.
        if (empty($actionError)) {
            header('Location: view_note.php?id=' . $id);
            exit;
        }
    }
}

function ordinal($n) {
    $suffixes = ['th','st','nd','rd'];
    $mod100 = $n % 100;
    $suffix = ($mod100 >= 11 && $mod100 <= 13) ? 'th' : ($suffixes[$n % 10] ?? 'th');
    return $n . $suffix;
}

$page_title = 'View Note';
$active = 'notes';
include 'includes/header.php';
?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:10px;">
  <a href="notes.php" class="admin-btn" style="display:inline-flex;align-items:center;gap:6px;">
    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
    Back to Notes Management
  </a>
  <span class="status-badge status-<?php echo e($note['status']); ?>"><?php echo ucfirst(e($note['status'])); ?></span>
</div>

<div class="admin-panel" style="padding:26px 28px;margin-bottom:22px;">
  <h1 style="font-size:1.5rem;margin:0 0 6px;"><?php echo e($note['title']); ?></h1>
  <p class="admin-sub" style="margin-bottom:18px;"><?php echo e($note['subject_name']); ?> &middot; <?php echo ordinal((int)$note['semester']); ?> Semester &middot; Uploaded by <?php echo e($note['uploader_name']); ?> &middot; <?php echo date('F j, Y', strtotime($note['upload_date'])); ?></p>

  <div class="admin-row-actions" style="gap:10px;">
    <a href="../download.php?id=<?php echo $id; ?>" class="admin-btn blue">Download PDF</a>
    <?php if ($note['status'] === 'pending'): ?>
      <form method="POST" style="display:inline;"><input type="hidden" name="do_action" value="approve"><button class="admin-btn green" type="submit">Approve</button></form>
      <details class="reject-box">
        <summary class="admin-btn red">Reject</summary>
        <form method="POST" class="reject-form">
          <input type="hidden" name="do_action" value="reject">
          <label for="rejection-feedback">Reason for rejection</label>
          <textarea id="rejection-feedback" name="rejection_feedback" required maxlength="2000" placeholder="Explain why this note was disapproved..."></textarea>
          <button class="admin-btn red" type="submit">Confirm rejection</button>
        </form>
      </details>
    <?php elseif ($note['status'] === 'approved'): ?>
      <form method="POST" style="display:inline;" onsubmit="return confirm('Block this note? It will no longer be visible to students.');"><input type="hidden" name="do_action" value="block"><button class="admin-btn red" type="submit">Block</button></form>
    <?php elseif ($note['status'] === 'blocked'): ?>
      <form method="POST" style="display:inline;"><input type="hidden" name="do_action" value="unblock"><button class="admin-btn green" type="submit">Unblock</button></form>
    <?php endif; ?>
  </div>

  <?php if (!empty($actionError)): ?><div class="alert alert-error" style="margin-top:14px;"><?php echo e($actionError); ?></div><?php endif; ?>

  <?php if (!empty($note['description'])): ?>
    <div style="margin-top:16px;padding:14px 16px;background:rgba(255,255,255,.04);border-radius:10px;color:#c7cee0;font-size:.92rem;">
      <?php echo nl2br(e($note['description'])); ?>
    </div>
  <?php endif; ?>
</div>

<div class="admin-panel" style="padding:0;overflow:hidden;">
  <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 22px;border-bottom:1px solid var(--border-soft);">
    <span style="font-weight:700;font-size:.92rem;color:var(--text-muted);">PDF Preview</span>
    <div style="display:flex;align-items:center;gap:12px;">
      <button type="button" id="pdf-prev" class="toolbar-btn" title="Previous page">&#9664;</button>
      <span class="page-indicator"><span id="pdf-page-num">1</span> / <span id="pdf-total-pages">…</span></span>
      <button type="button" id="pdf-next" class="toolbar-btn" title="Next page">&#9654;</button>
    </div>
    <a href="../view_pdf.php?id=<?php echo $id; ?>" target="_blank" class="admin-btn blue">Open PDF</a>
  </div>
<div id="pdf-viewer" data-src="<?php echo UPLOAD_URL . $note['file_path']; ?>" class="pdf-canvas-wrap" style="background:#fff;">
    <canvas id="pdf-canvas"></canvas>
    <div id="pdf-error" style="display:none;color:#f87171;padding:20px;text-align:center;">
      Unable to load this document. <a href="../download.php?id=<?php echo $id; ?>" style="color:#5f85ff;">Download it instead</a>.
    </div>
  </div>
</div>

<!-- Inline PDF viewer (PDF.js) — renders on canvas, no browser download toolbar -->
<script src="../vendor/pdfjs/pdf.min.js"></script>
<script src="../js/pdf-viewer.js"></script>

<?php include 'includes/footer.php'; ?>
