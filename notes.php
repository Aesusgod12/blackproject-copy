<?php
require_once 'config.php';
// Browsing notes requires login.
require_login();

$search = trim($_GET['search'] ?? '');
$semester = isset($_GET['semester']) && $_GET['semester'] !== '' ? (int)$_GET['semester'] : 1;

$sql = "SELECT n.id, n.title, n.semester, s.name AS subject_name
        FROM notes n JOIN subjects s ON s.id = n.subject_id
        WHERE n.status = 'approved' AND n.semester = ?";
$params = [$semester];
$types = 'i';

if ($search !== '') {
    $sql .= " AND (n.title LIKE ? OR s.name LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $types .= 'ss';
}
$sql .= " ORDER BY n.upload_date DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$notes = $stmt->get_result();

$page_title = 'Notes';
$active = 'notes';
include 'includes/header.php';
?>

<div class="page-head">
  <h1>All Notes</h1>
  <p>Browse and access study notes shared by students.</p>
</div>

<form class="filters-row" method="GET" action="notes.php">
  <div class="search-box">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
    <input type="text" name="search" placeholder="Search notes by subject..." value="<?php echo e($search); ?>">
  </div>
  <select class="semester-select" name="semester" onchange="this.form.submit()">
    <?php for ($i = 1; $i <= 8; $i++): ?>
      <option value="<?php echo $i; ?>" <?php echo $semester === $i ? 'selected' : ''; ?>>Semester <?php echo $i; ?></option>
    <?php endfor; ?>
  </select>
  <noscript><button type="submit" class="btn-outline">Filter</button></noscript>
</form>

<?php if ($notes->num_rows === 0): ?>
  <div class="no-results">No notes found for this semester yet. Be the first to <a href="upload.php" style="color:#5f85ff;">upload one</a>!</div>
<?php else: ?>
  <div class="notes-grid">
    <?php while ($n = $notes->fetch_assoc()): ?>
      <a class="note-card" href="note.php?id=<?php echo (int)$n['id']; ?>">
        <h3><?php echo e($n['subject_name']); ?></h3>
        <span class="sem-tag">Semester: <?php echo ordinal((int)$n['semester']); ?></span>
      </a>
    <?php endwhile; ?>
  </div>
<?php endif; ?>

<?php
function ordinal($n) {
    $suffixes = ['th','st','nd','rd'];
    $mod100 = $n % 100;
    $suffix = ($mod100 >= 11 && $mod100 <= 13) ? 'th' : ($suffixes[$n % 10] ?? 'th');
    return $n . $suffix;
}
include 'includes/footer.php';
?>
