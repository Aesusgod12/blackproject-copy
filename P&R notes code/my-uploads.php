<?php
require_once 'config.php';
require_login();

$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $noteId = (int)($_POST['note_id'] ?? 0);
    $stmt = $conn->prepare('SELECT file_path FROM notes WHERE id = ? AND uploaded_by = ?');
    $stmt->bind_param('ii', $noteId, $_SESSION['user_id']);
    $stmt->execute();
    $note = $stmt->get_result()->fetch_assoc();
    if (!$note) {
        $error = 'You can only delete your own notes.';
    } else {
        $delete = $conn->prepare('DELETE FROM notes WHERE id = ? AND uploaded_by = ?');
        $delete->bind_param('ii', $noteId, $_SESSION['user_id']);
        if ($delete->execute()) {
            $filePath = UPLOAD_DIR . $note['file_path'];
            if (is_file($filePath)) @unlink($filePath);
            $message = 'Your note has been deleted.';
        } else {
            $error = 'Unable to delete the note. Please try again.';
        }
    }
}

$page_title = 'My Uploads';
$active = 'uploads';
include 'includes/header.php';
?>

<div class="page-head">
  <h1>My Uploads</h1>
  <p>Here are all the notes you have uploaded and their review status.</p>
</div>

<?php if ($message): ?><div class="alert alert-success" style="margin:0 40px 18px;"><?php echo e($message); ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" style="margin:0 40px 18px;"><?php echo e($error); ?></div><?php endif; ?>

<?php
$ustmt = $conn->prepare("SELECT n.id, n.title, n.status, n.description, n.rejection_feedback, n.upload_date, s.name subject_name, n.semester
                          FROM notes n
                          JOIN subjects s ON s.id = n.subject_id
                          WHERE n.uploaded_by = ?
                          ORDER BY n.upload_date DESC");
$ustmt->bind_param('i', $_SESSION['user_id']);
$ustmt->execute();
$myNotes = $ustmt->get_result();
?>

<div style="padding:0 40px 60px;">
  <?php if ($myNotes->num_rows === 0): ?>
    <div class="no-results">
      You haven't uploaded any notes yet.
      <br><br>
      <a href="upload.php" class="btn-outline">Upload your first note</a>
    </div>
  <?php else: ?>
    <table class="admin-table">
      <thead>
        <tr>
          <th>Title</th>
          <th>Subject</th>
          <th>Semester</th>
          <th>Uploaded</th>
          <th>Status / Feedback</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php while ($n = $myNotes->fetch_assoc()): ?>
          <tr>
            <td>
              <?php if ($n['status'] === 'approved'): ?>
                <a href="note.php?id=<?php echo (int)$n['id']; ?>" style="color:#5f85ff;"><?php echo e($n['title']); ?></a>
              <?php else: ?>
                <?php echo e($n['title']); ?>
              <?php endif; ?>
            </td>
            <td>
              <form method="POST" onsubmit="return confirm('Delete this note permanently? This cannot be undone.');">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="note_id" value="<?php echo (int)$n['id']; ?>">
                <button type="submit" class="btn-action btn-delete">Delete</button>
              </form>
            </td>
            <td class="muted"><?php echo e($n['subject_name']); ?></td>
            <td class="muted"><?php echo (int)$n['semester']; ?></td>
            <td class="muted"><?php echo date('M j, Y', strtotime($n['upload_date'])); ?></td>
            <td>
              <span class="status-badge status-<?php echo e($n['status']); ?>">
                <?php echo ucfirst(e($n['status'])); ?>
              </span>
              <?php if ($n['status'] === 'rejected' && $n['rejection_feedback']): ?>
                <div class="rejection-feedback"><strong>Admin feedback:</strong> <?php echo nl2br(e($n['rejection_feedback'])); ?></div>
              <?php endif; ?>
            </td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
