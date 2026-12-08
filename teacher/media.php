<?php
/**
 * Protected Exam Question Image Proxy
 * Only authenticated Teachers or School Admins may view exam question images.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (!is_teacher_logged_in() && !is_admin_logged_in()) {
    http_response_code(403);
    exit('Forbidden');
}

$file = basename((string)($_GET['file'] ?? ''));
if (!preg_match('/^[a-zA-Z0-9_\-]+\.(jpg|jpeg|png|webp|gif)$/i', $file)) {
    http_response_code(400);
    exit('Invalid file');
}

$fullPath = ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'exam_media' . DIRECTORY_SEPARATOR . $file;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('Not found');
}

$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$mimeMap = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp',
    'gif'  => 'image/gif',
];

header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . (string)filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($fullPath);
exit;

