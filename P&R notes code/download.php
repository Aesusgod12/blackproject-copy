<?php
require_once 'config.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT title, file_path FROM notes WHERE id = ? AND status = 'approved'");
$stmt->bind_param('i', $id);
$stmt->execute();
$note = $stmt->get_result()->fetch_assoc();

if (!$note) {
    http_response_code(404);
    die('Note not found.');
}

$filePath = UPLOAD_DIR . $note['file_path'];
if (!file_exists($filePath)) {
    http_response_code(404);
    die('File not found on server.');
}

$downloadName = preg_replace('/[^A-Za-z0-9 _\-]/', '', $note['title']) . '.pdf';

header('Content-Description: File Transfer');
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: must-revalidate');
readfile($filePath);
exit;
