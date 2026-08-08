<?php
require_once 'config.php';
require_login();

$page_title = 'My Uploads';
$active = 'uploads';
include 'includes/header.php';
?>

<div class="page-head">
  <h1>My Uploads</h1>
  <p>Here are all the notes you have uploaded and their review status.</p>
</div>

<?php
$ustmt = $conn->prepare("SELECT n.id, n.title, n.status, n.description, n.upload_date, s.name subject_name, n.semester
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
          <th>Status</th>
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
            <td class="muted"><?php echo e($n['subject_name']); ?></td>
            <td class="muted"><?php echo (int)$n['semester']; ?></td>
            <td class="muted"><?php echo date('M j, Y', strtotime($n['upload_date'])); ?></td>
            <td>
              <span class="status-badge status-<?php echo e($n['status']); ?>">
                <?php echo ucfirst(e($n['status'])); ?>
              </span>
            </td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
