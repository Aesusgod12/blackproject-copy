<?php
require_once 'config.php';
// This is a public landing page — everyone can view it without logging in.
$page_title = 'Home';
$active = 'home';
include 'includes/header.php';
?>

<section class="hero">
  <span class="badge-pill">BCA — Tribhuvan University</span>
  <h1>Share Notes. Learn Together.</h1>
  <p>Find high-quality notes from students and upload your own to help others learn.</p>
  <div class="hero-buttons">
    <a href="notes.php" class="btn-outline">Browse Notes</a>
    <a href="upload.php" class="btn-outline">Upload Notes</a>
  </div>
</section>

<section class="stats-bar">
  <div class="stats-row">
    <?php
$noteCount = (int)($conn->query("SELECT COUNT(*) c FROM notes WHERE status='approved'")->fetch_assoc()['c'] ?? 0);
    $userCount = (int)($conn->query("SELECT COUNT(*) c FROM users")->fetch_assoc()['c'] ?? 0);
    ?>
    <div class="stat-item">
      <div class="stat-num"><?php echo $noteCount; ?></div>
      <div class="stat-label">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>
        Notes available
      </div>
    </div>
    <div class="stat-item">
      <div class="stat-num">4.5/5</div>
      <div class="stat-label">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15 9 22 9 17 14 19 21 12 17 5 21 7 14 2 9 9 9"/></svg>
        Average rating
      </div>
    </div>
    <div class="stat-item">
<div class="stat-num"><?php echo $userCount; ?>+</div>
      <div class="stat-label">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        Active students
      </div>
    </div>
  </div>
</section>

<section class="feature-badges">
  <div class="badges-row">
    <div class="feature-badge">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      Free to download
    </div>
    <div class="feature-badge">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
      TU syllabus aligned
    </div>
  </div>
  <div class="badges-row">
    <div class="feature-badge">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      Student contributed
    </div>
  </div>
</section>

<?php include 'includes/footer.php'; ?>
