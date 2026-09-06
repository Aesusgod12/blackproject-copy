<?php
require_once 'config.php';
require_login();

$errors = [];
$success = '';

// Users may permanently delete only their own notes. Notes cannot be edited.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $noteId = (int)($_POST['note_id'] ?? 0);
    if ($noteId > 0) {
        $stmt = $conn->prepare("SELECT file_path FROM notes WHERE id = ? AND uploaded_by = ?");
        $stmt->bind_param('ii', $noteId, $_SESSION['user_id']);
        $stmt->execute();
        $note = $stmt->get_result()->fetch_assoc();
        if ($note) {
            $delete = $conn->prepare("DELETE FROM notes WHERE id = ? AND uploaded_by = ?");
            $delete->bind_param('ii', $noteId, $_SESSION['user_id']);
            if ($delete->execute()) {
                $filePath = UPLOAD_DIR . $note['file_path'];
                if (is_file($filePath)) @unlink($filePath);
                $success = 'Your note has been deleted.';
            } else {
                $errors[] = 'Unable to delete the note. Please try again.';
            }
        } else {
            $errors[] = 'You can only delete your own notes.';
        }
    }
}

// Handle new upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    $title = trim($_POST['title'] ?? '');
    $subject_id = (int)($_POST['subject_id'] ?? 0);
    $semester = (int)($_POST['semester'] ?? 0);
    $description = trim($_POST['description'] ?? '');

    if ($title === '' || $subject_id === 0 || $semester === 0) {
        $errors[] = 'Please fill in the Note Title, Subject and Semester.';
    }
    if (!isset($_FILES['document']) || $_FILES['document']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Please choose a PDF file to upload.';
    } else {
        $file = $_FILES['document'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            $errors[] = 'Only PDF files are allowed.';
        }
        if ($file['size'] > 20 * 1024 * 1024) {
            $errors[] = 'File must be smaller than 20MB.';
        }
    }

    if (!$errors) {
        if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0775, true);
        $newName = uniqid('note_', true) . '.pdf';
        $destination = UPLOAD_DIR . $newName;

        if (move_uploaded_file($_FILES['document']['tmp_name'], $destination)) {
            $stmt = $conn->prepare("INSERT INTO notes (title, subject_id, semester, description, file_path, uploaded_by, status)
                                     VALUES (?,?,?,?,?,?,'pending')");
            $stmt->bind_param('siissi', $title, $subject_id, $semester, $description, $newName, $_SESSION['user_id']);
            if ($stmt->execute()) {
                $success = 'Your note has been submitted and is pending admin review. It will be published once approved.';
                $title = $description = '';
            } else {
                $errors[] = 'Database error while saving your note. Please try again.';
            }
        } else {
            $errors[] = 'Failed to move uploaded file. Please try again.';
        }
    }
}

$subjects = $conn->query("SELECT id, name, semester FROM subjects ORDER BY semester, name");
$mySubmissions = null;
$sstmt = $conn->prepare("SELECT n.id, n.title, n.status, n.rejection_feedback, n.upload_date, s.name subject_name
                          FROM notes n JOIN subjects s ON s.id = n.subject_id
                          WHERE n.uploaded_by = ? ORDER BY n.upload_date DESC LIMIT 10");
$sstmt->bind_param('i', $_SESSION['user_id']);
$sstmt->execute();
$mySubmissions = $sstmt->get_result();

$page_title = 'Upload Notes';
$active = 'uploads';
include 'includes/header.php';
?>

<div class="page-head">
  <h1>Upload Notes</h1>
  <p>Share your study materials with other students. All uploads will be reviewed by admin before publishing.</p>
</div>

<div class="upload-grid">
  <div class="upload-card">
    <?php if ($success): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php if ($errors): ?>
      <div class="alert alert-error"><?php foreach ($errors as $err) echo e($err).'<br>'; ?></div>
    <?php endif; ?>

      <!-- Upload Form -->
      <form method="POST" action="upload.php" enctype="multipart/form-data">
        <div class="form-group">
          <label>Note Title *</label>
          <input type="text" name="title" placeholder="Enter note title" value="<?php echo e($title ?? ''); ?>" required>
        </div>
        <div class="form-group">
          <label>Semester *</label>
        <select name="semester" id="semester" required>
          <option value="">Select semester</option>
          <?php for ($i = 1; $i <= 8; $i++): ?>
            <option value="<?php echo $i; ?>"><?php echo $i; ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div class="form-group">
        <label>Subject *</label>
        <select name="subject_id" id="subject_id" required>
          <option value="">Select semester first</option>
          <?php while ($s = $subjects->fetch_assoc()): ?>
            <option value="<?php echo $s['id']; ?>" data-semester="<?php echo $s['semester']; ?>"><?php echo e($s['name']); ?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="form-group">
        <label>Document File *</label>
        <div class="dropzone" id="dropzone" onclick="document.getElementById('document').click();">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
          <div id="dz-text">Drag &amp; drop your file here<br>or <a href="#">click to browse</a></div>
        </div>
        <input type="file" id="document" name="document" accept="application/pdf" style="display:none" required>
        <p class="file-hint">PDF only, max size 20MB</p>
        <div id="file-warning" style="display:none; margin-top:8px; padding:10px; background-color:#fee; border:1px solid #fcc; border-radius:4px; color:#c33; font-size:0.9rem;">
          ⚠️ Only PDF files are allowed. Please select a PDF file.
        </div>
        <div id="file-name" style="display:none; margin-top:8px; padding:10px; background-color:#efe; border:1px solid #cfc; border-radius:4px; color:#3c3; font-size:0.9rem;">
          ✓ <span id="selected-file-name"></span>
        </div>
      </div>
      <div class="form-group">
        <label>Description (Optional)</label>
        <textarea name="description" placeholder="Enter a short description about your notes..."><?php echo e($description ?? ''); ?></textarea>
      </div>
<div class="upload-submit-row">
        <button type="submit" class="btn-submit">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
          Submit for Review
        </button>
      </div>
    </form>
  </div>

  <div>
    <div class="side-info-card">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>
        Upload Guidelines
      </h3>
      <ul class="guideline-list">
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Upload only your original notes.</li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Notes must be related to TU BCA syllabus.</li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> File must be in PDF format.</li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Make sure the content is clear and readable.</li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Do not upload copyrighted or inappropriate content.</li>
      </ul>
    </div>

    <div class="side-info-card">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        What happens next?
      </h3>
      <div class="steps-list">
        <div class="step-item">
          <div class="step-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg></div>
          <div><h4>1. You upload your note</h4><p>We receive your submission.</p></div>
        </div>
        <div class="step-item">
          <div class="step-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg></div>
          <div><h4>2. Admin review</h4><p>Our team will review your note.</p></div>
        </div>
        <div class="step-item">
          <div class="step-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg></div>
          <div><h4>3. Get approved</h4><p>Once approved, it will be published for other students.</p></div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="help-banner">
  <div class="help-banner-left">
    <div class="help-shield">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
    </div>
    <div>
      <h3>Help others learn</h3>
      <p>Your notes can help many students understand difficult topics better.<br>Thank you for contributing to our learning community!</p>
    </div>
  </div>
</div>

<?php if ($mySubmissions && $mySubmissions->num_rows > 0): ?>
<div class="page-head" style="padding-top:0;">
  <h1 style="font-size:1.6rem;">My Submissions</h1>
</div>
<div style="padding:0 40px 60px;">
  <table class="admin-table">
    <thead><tr><th>Title</th><th>Subject</th><th>Uploaded</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
      <?php while ($m = $mySubmissions->fetch_assoc()): ?>
        <tr>
          <td><?php echo e($m['title']); ?></td>
          <td><?php echo e($m['subject_name']); ?></td>
          <td><?php echo date('M j, Y', strtotime($m['upload_date'])); ?></td>
          <td><span class="status-badge status-<?php echo e($m['status']); ?>"><?php echo ucfirst(e($m['status'])); ?></span><?php if ($m['status'] === 'rejected' && $m['rejection_feedback']): ?><div class="rejection-feedback"><strong>Admin feedback:</strong> <?php echo nl2br(e($m['rejection_feedback'])); ?></div><?php endif; ?></td>
          <td>
            <div class="action-buttons">
              <a href="javascript:void(0);" onclick="deleteNote(<?php echo (int)$m['id']; ?>)" class="btn-action btn-delete" title="Delete Note">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
              </a>
            </div>
          </td>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<script src="js/main.js"></script>
<script>
function deleteNote(noteId) {
  if (confirm('Delete this note permanently? This cannot be undone.')) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'upload.php';
    form.innerHTML = '<input type="hidden" name="action" value="delete"><input type="hidden" name="note_id" value="' + noteId + '">';
    document.body.appendChild(form);
    form.submit();
  }
}

(function () {
  const semesterSelect = document.getElementById('semester');
  if (!semesterSelect) return; // Exit if not on upload form
  
  const subjectSelect = document.getElementById('subject_id');
  const subjectOptions = Array.prototype.slice.call(subjectSelect.querySelectorAll('option[data-semester]'));
  const documentInput = document.getElementById('document');
  const fileWarning = document.getElementById('file-warning');
  const fileName = document.getElementById('file-name');
  const selectedFileName = document.getElementById('selected-file-name');

  // Real-time file validation
  documentInput.addEventListener('change', function () {
    if (this.files && this.files.length > 0) {
      const file = this.files[0];
      const fileExt = file.name.split('.').pop().toLowerCase();
      
      if (fileExt !== 'pdf') {
        fileWarning.style.display = 'block';
        fileName.style.display = 'none';
      } else {
        fileWarning.style.display = 'none';
        fileName.style.display = 'block';
        selectedFileName.textContent = file.name;
      }
    }
  });

  // Handle drag and drop
  const dropzone = document.getElementById('dropzone');
  if (dropzone) {
    dropzone.addEventListener('dragover', function (e) {
      e.preventDefault();
      this.style.opacity = '0.7';
    });
    dropzone.addEventListener('dragleave', function () {
      this.style.opacity = '1';
    });
    dropzone.addEventListener('drop', function (e) {
      e.preventDefault();
      this.style.opacity = '1';
      if (e.dataTransfer.files && e.dataTransfer.files.length > 0) {
        documentInput.files = e.dataTransfer.files;
        const changeEvent = new Event('change', { bubbles: true });
        documentInput.dispatchEvent(changeEvent);
      }
    });
  }

  function filterSubjects() {
    const sem = semesterSelect.value;
    subjectSelect.innerHTML = '<option value="">Select semester first</option>';
    if (sem === '') {
      return;
    }
    subjectOptions.forEach(function (opt) {
      if (opt.getAttribute('data-semester') === sem) {
        subjectSelect.appendChild(opt.cloneNode(true));
      }
    });
    if (subjectSelect.options.length === 1) {
      subjectSelect.innerHTML = '<option value="">No subjects available for this semester</option>';
    }
  }

  semesterSelect.addEventListener('change', filterSubjects);
})();
</script>
<?php include 'includes/footer.php'; ?>
