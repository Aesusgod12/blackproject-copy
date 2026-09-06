<?php
require_once '../config.php';
require_admin();

$errors = [];
$success = '';

// ---- Handle admin upload note ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_action']) && $_POST['admin_action'] === 'upload_note') {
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
                                     VALUES (?,?,?,?,?,?,'approved')");
            $stmt->bind_param('siissi', $title, $subject_id, $semester, $description, $newName, $_SESSION['user_id']);
            if ($stmt->execute()) {
                $success = 'Note uploaded successfully and published immediately.';
                $title = $description = '';
            } else {
                $errors[] = 'Database error while saving the note. Please try again.';
            }
        } else {
            $errors[] = 'Failed to move uploaded file. Please try again.';
        }
    }
}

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
            $feedback = trim($_POST['rejection_feedback'] ?? '');
            if ($do === 'reject' && $feedback === '') {
                $errors[] = 'A rejection reason is required.';
            } elseif ($do === 'reject') {
                $stmt = $conn->prepare("UPDATE notes SET status = ?, rejection_feedback = ? WHERE id = ?");
                $stmt->bind_param('ssi', $newStatus, $feedback, $note_id);
                $stmt->execute();
            } else {
                $stmt = $conn->prepare("UPDATE notes SET status = ?, rejection_feedback = NULL WHERE id = ?");
                $stmt->bind_param('si', $newStatus, $note_id);
                $stmt->execute();
            }
        }
    }
    if (!$errors) {
        header('Location: notes.php?' . http_build_query($_GET));
        exit;
    }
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

<?php 
$subjects = $conn->query("SELECT id, name, semester FROM subjects ORDER BY semester, name");
?>

<!-- Admin Upload Section -->
<div class="admin-upload-section" style="margin-bottom:32px;">
  <div class="admin-upload-card">
    <h2 style="font-size:1.3rem;margin-bottom:20px;color:#fff;">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:8px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
      Add New Note
    </h2>
    
    <?php if ($success): ?><div class="alert alert-success" style="margin-bottom:16px;"><?php echo e($success); ?></div><?php endif; ?>
    <?php if ($errors): ?><div class="alert alert-error" style="margin-bottom:16px;"><?php foreach ($errors as $err) echo e($err).'<br>'; ?></div><?php endif; ?>
    
    <form method="POST" action="notes.php" enctype="multipart/form-data">
      <input type="hidden" name="admin_action" value="upload_note">
      
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px;">
        <div>
          <label style="display:block;font-weight:600;margin-bottom:8px;font-size:.95rem;color:var(--text-muted-2);">Note Title *</label>
          <input type="text" name="title" placeholder="Enter note title" required
                 style="width:100%;background:linear-gradient(135deg, rgba(30,27,240,0.08), rgba(34,211,238,0.05));border:1.5px solid var(--border-soft-2);border-radius:12px;padding:12px 14px;color:#fff;font-size:.95rem;">
        </div>
        
        <div>
          <label style="display:block;font-weight:600;margin-bottom:8px;font-size:.95rem;color:var(--text-muted-2);">Semester *</label>
          <select name="semester" id="admin-semester" required
                  style="width:100%;background:linear-gradient(135deg, rgba(30,27,240,0.08), rgba(34,211,238,0.05));border:1.5px solid var(--border-soft-2);border-radius:12px;padding:12px 14px;color:#fff;font-size:.95rem;cursor:pointer;appearance:none;">
            <option value="">Select semester</option>
            <?php for ($i = 1; $i <= 8; $i++): ?>
              <option value="<?php echo $i; ?>">Semester <?php echo $i; ?></option>
            <?php endfor; ?>
          </select>
        </div>
      </div>
      
      <div style="margin-bottom:16px;">
        <label style="display:block;font-weight:600;margin-bottom:8px;font-size:.95rem;color:var(--text-muted-2);">Subject *</label>
        <select name="subject_id" id="admin-subject" required
                style="width:100%;background:linear-gradient(135deg, rgba(30,27,240,0.08), rgba(34,211,238,0.05));border:1.5px solid var(--border-soft-2);border-radius:12px;padding:12px 14px;color:#fff;font-size:.95rem;cursor:pointer;appearance:none;">
          <option value="">Select semester first</option>
          <?php while ($s = $subjects->fetch_assoc()): ?>
            <option value="<?php echo $s['id']; ?>" data-semester="<?php echo $s['semester']; ?>"><?php echo e($s['name']); ?></option>
          <?php endwhile; ?>
        </select>
      </div>
      
      <div style="margin-bottom:16px;">
        <label style="display:block;font-weight:600;margin-bottom:8px;font-size:.95rem;color:var(--text-muted-2);">PDF File *</label>
        <div style="border:2px dashed var(--border-soft-2);border-radius:12px;padding:32px 16px;text-align:center;cursor:pointer;background:rgba(7,7,17,.3);transition:all .25s;" id="admin-dropzone" onclick="document.getElementById('admin-document').click();">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:32px;height:32px;margin:0 auto 12px;color:var(--cyan);"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
          <div style="color:var(--text-muted);">Drag & drop your file here<br>or <a href="#" style="color:var(--cyan);font-weight:700;">click to browse</a></div>
        </div>
        <input type="file" id="admin-document" name="document" accept="application/pdf" style="display:none;" required>
        <p style="font-size:.9rem;color:var(--text-muted);margin-top:8px;">PDF only, max size 20MB</p>
        <div id="admin-file-warning" style="display:none;margin-top:8px;padding:10px;background-color:#fee;border:1px solid #fcc;border-radius:4px;color:#c33;font-size:0.9rem;">
          ⚠️ Only PDF files are allowed. Please select a PDF file.
        </div>
        <div id="admin-file-name" style="display:none;margin-top:8px;padding:10px;background-color:#efe;border:1px solid #cfc;border-radius:4px;color:#3c3;font-size:0.9rem;">
          ✓ <span id="admin-selected-file-name"></span>
        </div>
      </div>
      
      <div style="margin-bottom:16px;">
        <label style="display:block;font-weight:600;margin-bottom:8px;font-size:.95rem;color:var(--text-muted-2);">Description (Optional)</label>
        <textarea name="description" placeholder="Enter a short description about this note..."
                  style="width:100%;background:linear-gradient(135deg, rgba(30,27,240,0.08), rgba(34,211,238,0.05));border:1.5px solid var(--border-soft-2);border-radius:12px;padding:12px 14px;color:#fff;font-size:.95rem;min-height:100px;resize:vertical;"></textarea>
      </div>
      
      <button type="submit" class="btn-submit" style="width:100%;padding:12px 24px;font-weight:600;">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:8px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
        Upload & Publish Now
      </button>
    </form>
  </div>
</div>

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
              <a href="view_note.php?id=<?php echo $n['id']; ?>" class="admin-btn blue">View</a>
              <?php if ($n['status'] === 'pending'): ?>
                <form method="POST" style="display:inline;"><input type="hidden" name="note_id" value="<?php echo $n['id']; ?>"><input type="hidden" name="do_action" value="approve"><button class="admin-btn green" type="submit">Approve</button></form>
                <details class="reject-box">
                  <summary class="admin-btn red">Reject</summary>
                  <form method="POST" class="reject-form">
                    <input type="hidden" name="note_id" value="<?php echo $n['id']; ?>">
                    <input type="hidden" name="do_action" value="reject">
                    <label for="feedback-<?php echo $n['id']; ?>">Reason for rejection</label>
                    <textarea id="feedback-<?php echo $n['id']; ?>" name="rejection_feedback" required maxlength="2000" placeholder="Explain why this note was disapproved..."></textarea>
                    <button class="admin-btn red" type="submit">Confirm rejection</button>
                  </form>
                </details>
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

// Admin upload form functionality
(function () {
  const semesterSelect = document.getElementById('admin-semester');
  const subjectSelect = document.getElementById('admin-subject');
  const documentInput = document.getElementById('admin-document');
  const dropzone = document.getElementById('admin-dropzone');
  const fileWarning = document.getElementById('admin-file-warning');
  const fileName = document.getElementById('admin-file-name');
  const selectedFileName = document.getElementById('admin-selected-file-name');

  if (!semesterSelect) return; // Exit if admin upload form not on page

  const subjectOptions = Array.prototype.slice.call(subjectSelect.querySelectorAll('option[data-semester]'));

  // Filter subjects by semester
  function filterSubjects() {
    const sem = semesterSelect.value;
    subjectSelect.innerHTML = '<option value="">Select semester first</option>';
    if (sem === '') return;
    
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
})();
</script>

<?php include 'includes/footer.php'; ?>
