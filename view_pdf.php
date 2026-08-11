<?php
/**
 * view_pdf.php — Inline PDF streamer.
 *
 * Safely streams a PDF to the browser with Content-Disposition: inline so the
 * PDF renders inside an <iframe> (or the browser's PDF viewer) instead of being
 * downloaded. Access control:
 *   - Anyone logged in can view APPROVED notes.
 *   - Admins can view ANY note (pending / approved / rejected / blocked).
 *
 * Usage: view_pdf.php?id=NOTED_ID
 */
require_once 'config.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    die('Invalid note id.');
}

// Admin can preview any status; regular users can only view approved notes.
$statusClause = is_admin() ? '' : "AND status = 'approved'";
$stmt = $conn->prepare("SELECT title, file_path, status FROM notes WHERE id = ? $statusClause");
$stmt->bind_param('i', $id);
$stmt->execute();
$note = $stmt->get_result()->fetch_assoc();

if (!$note) {
    http_response_code(404);
    die('Note not found or not accessible.');
}

$filePath = UPLOAD_DIR . $note['file_path'];
if (!file_exists($filePath)) {
    http_response_code(404);
    die('File not found on server.');
}

// Stream the PDF inline so the browser renders it (not downloads it).
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $note['title'] . '.pdf"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');
header('Accept-Ranges: bytes');
readfile($filePath);
exit;
