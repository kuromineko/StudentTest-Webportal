<?php
/**
 * Protected Student Home Visit Image Proxy (PDPA-Compliant)
 * Only authenticated Homeroom Advisors (for that student's class) or School Admins may view photos.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$isAdmin   = is_admin_logged_in();
$isTeacher = is_teacher_logged_in();
if (!$isAdmin && !$isTeacher) {
    render_stealth_404();
}

$file = basename((string)($_GET['file'] ?? ''));
if (!preg_match('/^[a-zA-Z0-9_\-]+\.(jpg|jpeg|png|webp|gif)$/i', $file)) {
    http_response_code(400);
    exit('Invalid file');
}

// Verify teacher has homeroom access to the student owning this photo
if (!$isAdmin) {
    $teacher = current_teacher();
    $tCode   = $teacher ? (string)$teacher['teacher_code'] : '';
    $stmt    = db()->prepare('SELECT class_level, room, recorded_by FROM student_home_visits WHERE photo_file = :f LIMIT 1');
    $stmt->execute([':f' => $file]);
    $row = $stmt->fetch();
    if (!$row) {
        http_response_code(404);
        exit('Not found');
    }
    $isOwner = strcasecmp((string)$row['recorded_by'], $tCode) === 0;
    if (!$isOwner && !is_teacher_homeroom_for($tCode, (string)$row['class_level'], (string)$row['room'])) {
        http_response_code(403);
        exit('Forbidden');
    }
}

$fullPath = homeroom_visit_dir() . DIRECTORY_SEPARATOR . $file;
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

