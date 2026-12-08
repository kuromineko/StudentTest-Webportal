<?php
/**
 * Teacher OMR Score Save JSON API
 * Saves scores graded by browser OMR scanner or manual table entry directly into exam_results.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');

if (!is_teacher_logged_in() && !is_admin_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Session หมดอายุ กรุณาเข้าสู่ระบบครูผู้สอนใหม่']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '{}', true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'ข้อมูล JSON ไม่ถูกต้อง']);
    exit;
}

// Verify CSRF from JSON body
$submittedCsrf = (string)($payload['_csrf'] ?? '');
$expectedCsrf  = (string)($_SESSION['_csrf_token'] ?? '');
if ($submittedCsrf === '' || $expectedCsrf === '' || !hash_equals($expectedCsrf, $submittedCsrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'CSRF Token ไม่ถูกต้อง กรุณารีเฟรชหน้าเว็บแล้วลองใหม่']);
    exit;
}

$esId      = (int)($payload['es_id'] ?? 0);
$studentId = trim((string)($payload['student_id'] ?? ''));
$score     = (float)($payload['score'] ?? 0);
$overwrite = !empty($payload['overwrite']);

if ($esId <= 0 || $studentId === '') {
    echo json_encode(['ok' => false, 'error' => 'กรุณาระบุรหัสนักเรียนและรายวิชาให้ครบถ้วน']);
    exit;
}

$pdo = db();
$esStmt = $pdo->prepare('SELECT * FROM exam_subjects WHERE id = :id LIMIT 1');
$esStmt->execute([':id' => $esId]);
$es = $esStmt->fetch();

if (!$es) {
    echo json_encode(['ok' => false, 'error' => 'ไม่พบรายวิชาสอบนี้ในระบบ']);
    exit;
}

// Authorize teacher owns this exam subject (unless admin)
if (!is_admin_logged_in()) {
    $teacher = current_teacher();
    if (!$teacher || strcasecmp((string)$es['teacher_code'], (string)$teacher['teacher_code']) !== 0) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'คุณไม่มีสิทธิ์บันทึกคะแนนในรายวิชานี้']);
        exit;
    }
}

$projectId   = (int)$es['portal_project_id'];
$subjectCode = (string)$es['subject_code'];
$maxQ        = max(1, (int)$es['total_questions']);

if ($score < 0 || $score > $maxQ) {
    echo json_encode(['ok' => false, 'error' => "คะแนนต้องอยู่ระหว่าง 0 ถึง {$maxQ} คะแนน"]);
    exit;
}

// Find student info (exact match or last-5-digit suffix match for 5-digit OMR grid)
$stuStmt = $pdo->prepare('SELECT student_id, student_name, level, room FROM students WHERE student_id = :id LIMIT 1');
$stuStmt->execute([':id' => $studentId]);
$stu = $stuStmt->fetch();

if (!$stu && preg_match('/^\d{5}$/', $studentId)) {
    $likeStmt = $pdo->prepare("SELECT student_id, student_name, level, room FROM students WHERE (:lvl = '' OR level = :lvl2) AND (student_id LIKE :suf OR CAST(student_id AS INTEGER) = :num) LIMIT 1");
    $likeStmt->execute([
        ':lvl'  => (string)$es['class_level'],
        ':lvl2' => (string)$es['class_level'],
        ':suf'  => '%' . $studentId,
        ':num'  => (int)$studentId,
    ]);
    $stu = $likeStmt->fetch();
}

$resolvedSid  = $stu ? (string)$stu['student_id'] : $studentId;
$resolvedName = $stu ? (string)$stu['student_name'] : 'รหัส ' . $resolvedSid . ' (ไม่พบในทะเบียน)';
$stuLevel     = $stu ? (string)$stu['level'] : (string)$es['class_level'];
$stuRoom      = $stu ? (string)$stu['room'] : '';

// Duplicate scan check
$existStmt = $pdo->prepare('SELECT score, imported_at FROM exam_results WHERE portal_project_id = :pid AND subject_code = :sc AND student_id = :sid LIMIT 1');
$existStmt->execute([':pid' => $projectId, ':sc' => $subjectCode, ':sid' => $resolvedSid]);
$existing = $existStmt->fetch();

if ($existing && !$overwrite) {
    echo json_encode([
        'ok'           => false,
        'duplicate'    => true,
        'student_id'   => $resolvedSid,
        'student_name' => $resolvedName,
        'old_score'    => (float)$existing['score'],
        'new_score'    => $score,
        'error'        => "ตรวจพบคะแนนเดิมของ {$resolvedName} ({$resolvedSid}) = " . format_score_num((float)$existing['score']) . " คะแนน — ต้องการบันทึกทับด้วย " . format_score_num($score) . " คะแนนหรือไม่?",
    ]);
    exit;
}

$now = date('Y-m-d H:i:s');
$upsert = $pdo->prepare('
    INSERT INTO exam_results (portal_project_id, subject_code, student_id, student_level, student_room, score, total_questions, imported_at)
    VALUES (:pid, :sc, :sid, :lvl, :room, :score, :tot, :t)
    ON CONFLICT(portal_project_id, subject_code, student_id) DO UPDATE SET
        student_level   = excluded.student_level,
        student_room    = excluded.student_room,
        score           = excluded.score,
        total_questions = excluded.total_questions,
        imported_at     = excluded.imported_at
');
$upsert->execute([
    ':pid'   => $projectId,
    ':sc'    => $subjectCode,
    ':sid'   => $resolvedSid,
    ':lvl'   => $stuLevel,
    ':room'  => $stuRoom,
    ':score' => $score,
    ':tot'   => $maxQ,
    ':t'     => $now,
]);

// Return live graded count
$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM exam_results WHERE portal_project_id = :pid AND subject_code = :sc AND (:lvl = '' OR student_level = :lvl2)");
$cntStmt->execute([':pid' => $projectId, ':sc' => $subjectCode, ':lvl' => (string)$es['class_level'], ':lvl2' => (string)$es['class_level']]);
$gradedCount = (int)$cntStmt->fetchColumn();

echo json_encode([
    'ok'           => true,
    'student_id'   => $resolvedSid,
    'student_name' => $resolvedName,
    'student_room' => $stuLevel . ($stuRoom !== '' ? '/' . $stuRoom : ''),
    'score'        => $score,
    'max_score'    => $maxQ,
    'graded_count' => $gradedCount,
    'saved_at'     => format_thai_datetime($now),
]);

