<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Home | P&R Notes</title>
++++++
<link rel="stylesheet" href="css/style.css?v=<?php echo filemtime(__DIR__ . '/css/style.css'); ?>">
</head>
<body>
<div class="blob blob-1"></div>
<div class="blob blob-2"></div>
<div class="blob blob-3"></div>

<header class="site-header">
  <div class="header-inner">
    <a href="index.php" class="brand">
      <span class="brand-logo">
        <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
          <polygon points="50,8 90,78 10,78" fill="none" stroke="#e0332f" stroke-width="6"/>
          <polygon points="50,92 10,22 90,22" fill="none" stroke="#e0332f" stroke-width="6"/>
          <circle cx="50" cy="50" r="20" fill="#ffffff"/>
          <text x="50" y="55" font-size="13" font-weight="700" text-anchor="middle" fill="#e0332f" font-family="Arial">P&amp;R</text>
        </svg>
      </span>
      P&amp;R Notes
    </a>
    <nav class="main-nav">
      <a href="index.php" class="active">Home</a>
      <a href="notes.php">Notes</a>
      <a href="upload.php">Uploads</a>
      <a href="about.php">About us</a>
    </nav>
    <div class="header-right">
      <a href="login.php" class="btn-login">Log In</a>
    </div>
  </div>
</header>

<section class="hero">
  <span class="badge-pill">BCA — Tribhuvan University</span>
  <h1>Share Notes. Learn Together.</h1>
  <p>Find high-quality notes from students and upload your own to help others learn.</p>
  <div class="hero-buttons">
    <a href="notes.php" class="btn-outline">Browse Notes</a>
    <a href="upload.php" class="btn-outline">Upload Notes</a>
  </div>
</section>

<section class="project-overview">
  <div class="section-heading">
    <span class="badge-pill">About our platform</span>
    <h2>Notes Sharing Platform for BCA Students</h2>
  </div>

  <div class="overview-content">
    <p>
      The Notes Sharing Platform is a web-based application designed to provide BCA students with easy access to study materials and academic notes.
      Students are required to register and log in before they can explore the platform and access available resources.
    </p>
    <p>
      This project helps solve the problem of scattered study materials and paid note-sharing websites by offering free,
      organized, and student-friendly access to useful academic content. The platform allows students to upload notes,
      review them, and share helpful feedback with the community.
    </p>
  </div>

  <div class="feature-grid">
    <article class="feature-card">
      <div class="feature-icon">✓</div>
      <h3>User Registration & Login</h3>
      <p>Only registered users can access notes, upload files, and participate in the learning community.</p>
    </article>
    <article class="feature-card">
      <div class="feature-icon">⬆</div>
      <h3>Upload Study Notes</h3>
      <p>Students can upload PDF notes for subjects and semesters, making learning resources easier to share.</p>
    </article>
    <article class="feature-card">
      <div class="feature-icon">🛡</div>
      <h3>Admin Review System</h3>
      <p>Uploaded notes are reviewed by the administrator before approval, ensuring the content is reliable and authentic.</p>
    </article>
    <article class="feature-card">
      <div class="feature-icon">💬</div>
      <h3>Comments & Feedback</h3>
      <p>Users can share opinions, discuss notes, and provide feedback to improve the quality of study materials.</p>
    </article>
    <article class="feature-card">
      <div class="feature-icon">📚</div>
      <h3>Browse by Subject & Semester</h3>
      <p>Resources are organized by class level and academic subject so students can quickly find what they need.</p>
    </article>
    <article class="feature-card">
      <div class="feature-icon">🔓</div>
      <h3>Free & Organized Access</h3>
      <p>The system gives students a clean, centralized place for free academic resources instead of unreliable sources.</p>
    </article>
  </div>
</section>

<section class="stats-bar">
  <div class="stats-row">
    <div class="stat-item">
      <div class="stat-num">50+</div>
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
      <div class="stat-num">500+</div>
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

<footer class="site-footer">
  <div class="footer-grid">
    <div class="footer-col">
      <h3>P&amp;R Notes</h3>
      <p>A student-driven notes platform for BCA students at Tribhuvan University, Nepal.</p>
      <div class="social-icons">
        <a href="#" aria-label="Facebook"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg></a>
        <a href="#" aria-label="Instagram"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1"/></svg></a>
        <a href="#" aria-label="Google"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M21 12a9 9 0 1 1-2.6-6.3"/><path d="M21 12h-9"/></svg></a>
      </div>
    </div>
    <div class="footer-divider"></div>
    <div class="footer-col">
      <h3>Contact</h3>
      <ul class="contact-list">
        <li><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M21 10c0 7-9 12-9 12S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg> Balkumari, Lalitpur, Nepal</li>
        <li><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><circle cx="12" cy="12" r="10"/></svg> timalsinaprasun2@gmail.com</li>
        <li><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.7a2 2 0 0 1-.4 2.1L8 9.9a16 16 0 0 0 6 6l1.4-1.4a2 2 0 0 1 2.1-.4c.9.3 1.8.5 2.7.6a2 2 0 0 1 1.8 2z"/></svg> +977-98XXXXXXXX</li>
      </ul>
    </div>
  </div>
  <div class="footer-note">
    Join our growing community of learners by exploring notes, sharing your own resources, and helping make education more accessible for every TU BCA student.
  </div>
  <div class="footer-bottom">
    <span>&copy; 2025 P&amp;R Notes. All rights reserved.</span>
    <span>Made with &#9825; for TU BCA student.</span>
  </div>
</footer>
</body>
</html>
