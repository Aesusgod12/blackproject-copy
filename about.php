<?php
require_once 'config.php';
require_login();
$page_title = 'About Us';
$active = 'about';
include 'includes/header.php';
?>

<section class="about-hero">
  <div>
    <span class="badge-pill">About P&amp;R Notes</span>
    <h1>Empowering Students.<br>Sharing Knowledge.</h1>
    <p>P&amp;R Notes is a student-driven platform created for TU BCA students to share, discover, and learn together. Our mission is to make quality study materials accessible to everyone.</p>
  </div>
  <div class="about-illustration">
    <svg width="220" height="200" viewBox="0 0 220 200" fill="none">
      <rect x="30" y="120" width="150" height="24" rx="4" fill="#1e40ff"/>
      <rect x="30" y="96" width="150" height="24" rx="4" fill="#3355ff"/>
      <rect x="30" y="72" width="150" height="24" rx="4" fill="#5f7bff"/>
      <rect x="70" y="30" width="70" height="16" fill="#0b0e1a"/>
      <polygon points="70,30 105,10 140,30" fill="#0b0e1a"/>
      <line x1="105" y1="10" x2="105" y2="46" stroke="#1e40ff" stroke-width="2"/>
      <circle cx="150" cy="45" r="4" fill="#1e40ff"/>
    </svg>
  </div>
</section>

<h2 class="section-title">Our Mission, Vision &amp; Values</h2>
<div class="mvv-grid">
  <div class="mvv-card">
    <div class="mvv-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg></div>
    <h3>Our Mission</h3>
    <p>To provide a free and accessible platform where TU BCA students can share high-quality notes and help each other succeed academically.</p>
  </div>
  <div class="mvv-card">
    <div class="mvv-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></div>
    <h3>Our Vision</h3>
    <p>To become the most trusted and widely used notes sharing platform for BCA students in Tribhuvan University.</p>
  </div>
  <div class="mvv-card">
    <div class="mvv-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 3h12l4 6-10 13L2 9z"/></svg></div>
    <h3>Our Values</h3>
    <ul>
      <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Collaboration</li>
      <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Quality</li>
      <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Integrity</li>
      <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Accessibility</li>
      <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Student First</li>
    </ul>
  </div>
</div>

<h2 class="section-title">How It Works</h2>
<div class="howit-row">
  <div class="howit-item">
    <div class="howit-num">1</div>
    <div><h4>Upload Notes</h4><p>Upload your notes and submit them for review.</p></div>
  </div>
  <div class="howit-dash"></div>
  <div class="howit-item">
    <div class="howit-num">2</div>
    <div><h4>Admin Review</h4><p>Our admin team reviews your notes for quality and relevance.</p></div>
  </div>
  <div class="howit-dash"></div>
  <div class="howit-item">
    <div class="howit-num">3</div>
    <div><h4>Get Approved</h4><p>Once approved, your notes will be published for other students to access.</p></div>
  </div>
</div>

<div class="about-stats">
  <?php
$noteCount = (int)($conn->query("SELECT COUNT(*) c FROM notes WHERE status='approved'")->fetch_assoc()['c'] ?? 0);
  $userCount = (int)($conn->query("SELECT COUNT(*) c FROM users")->fetch_assoc()['c'] ?? 0);
  ?>
  <div class="stat-item">
    <div class="stat-num"><?php echo $noteCount; ?>+</div>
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
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
      Active students
    </div>
  </div>
  <div class="stat-item">
    <div class="stat-num">100%</div>
    <div class="stat-label">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10 12 5 2 10l10 5 10-5z"/><path d="M6 12v5c0 1.5 2.5 3 6 3s6-1.5 6-3v-5"/></svg>
      TU BCA focused
    </div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>
