<?php
// includes/header.php
// Expects config.php already loaded. Optional $page_title, $active variable to highlight nav link.
$active = $active ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo isset($page_title) ? e($page_title).' | P&R Notes' : 'P&R Notes'; ?></title>
<link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.css?v=<?php echo filemtime(dirname(__DIR__) . '/css/style.css'); ?>">
</head>
<body>
  <!-- Decorative animated gradient blobs (visual only, no logic) -->
  <div class="blob blob-1" aria-hidden="true"></div>
  <div class="blob blob-2" aria-hidden="true"></div>
  <div class="blob blob-3" aria-hidden="true"></div>
<header class="site-header">
  <div class="header-inner">
    <a href="<?php echo BASE_URL; ?>index.php" class="brand">
      <span class="brand-logo">
        <img src="<?php echo BASE_URL; ?>uploads/image.png" alt="P&R Notes logo" onerror="this.style.display='none'; this.nextElementSibling.style.display='inline-block';">
        <span class="brand-fallback" style="display:none;">
          <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
            <polygon points="50,8 90,78 10,78" fill="none" stroke="#e0332f" stroke-width="6"/>
            <polygon points="50,92 10,22 90,22" fill="none" stroke="#e0332f" stroke-width="6"/>
            <circle cx="50" cy="50" r="20" fill="#ffffff"/>
            <text x="50" y="55" font-size="13" font-weight="700" text-anchor="middle" fill="#e0332f" font-family="Arial">P&amp;R</text>
          </svg>
        </span>
      </span>
      P&amp;R Notes
    </a>
    <nav class="main-nav">
      <a href="<?php echo BASE_URL; ?>index.php" class="<?php echo $active==='home'?'active':''; ?>">Home</a>
      <a href="<?php echo BASE_URL; ?>notes.php" class="<?php echo $active==='notes'?'active':''; ?>">Notes</a>
      <a href="<?php echo BASE_URL; ?>upload.php" class="<?php echo $active==='uploads'?'active':''; ?>">Uploads</a>
      <a href="<?php echo BASE_URL; ?>about.php" class="<?php echo $active==='about'?'active':''; ?>">About us</a>
</nav>
    <div class="header-right">
      <?php if (is_logged_in()): ?>
        <div class="avatar-menu">
          <div class="avatar-circle"><?php echo e(strtoupper(substr($_SESSION['full_name'],0,1))); ?></div>
<div class="avatar-dropdown">
            <a href="<?php echo BASE_URL; ?>profile.php">Profile</a>
            <a href="<?php echo BASE_URL; ?>my-uploads.php">My Uploads</a>
            <?php if (is_admin()): ?><a href="<?php echo BASE_URL; ?>admin/dashboard.php">Admin Panel</a><?php endif; ?>
            <a href="<?php echo BASE_URL; ?>upload.php">Upload Notes</a>
            <a href="<?php echo BASE_URL; ?>logout.php">Log Out</a>
          </div>
        </div>
      <?php else: ?>
        <a href="<?php echo BASE_URL; ?>login.php" class="btn-login">Log In</a>
      <?php endif; ?>
    </div>
  </div>
</header>
