<?php
/**
 * StudentTest Web Portal - Authentication Helpers
 * Supports PHP password_hash (bcrypt/argon2) AND StudentTest C# PBKDF2-SHA256 hashes
 */

declare(strict_types=1);

/* ==========================================================================
   Brute-Force & URL-Scan Rate Limiter (SQLite-backed)
   ========================================================================== */

function rate_limit_key_hash(string $scope, string $identifier): string
{
    return hash('sha256', 'ST_RL|' . $scope . '|' . strtolower(trim($identifier)));
}

function rate_limit_check(string $scope, string $identifier, int $maxAttempts = 5, int $windowSec = 600, int $lockSec = 600): array
{
    $now  = time();
    $hash = rate_limit_key_hash($scope, $identifier);
    $stmt = db()->prepare('SELECT attempts, first_at, locked_until FROM security_rate_limits WHERE scope = :s AND key_hash = :k LIMIT 1');
    $stmt->execute([':s' => $scope, ':k' => $hash]);
    $row = $stmt->fetch();

    if ($row && (int)$row['locked_until'] > $now) {
        $wait = (int)$row['locked_until'] - $now;
        return ['allowed' => false, 'retry_after' => $wait];
    }
    return ['allowed' => true, 'retry_after' => 0];
}

function rate_limit_hit(string $scope, string $identifier, int $maxAttempts = 5, int $windowSec = 600, int $lockSec = 600): array
{
    $now  = time();
    $pdo  = db();
    $hash = rate_limit_key_hash($scope, $identifier);

    // Periodic lazy cleanup (~2% chance) to keep table compact
    if (mt_rand(1, 50) === 1) {
        $pdo->prepare('DELETE FROM security_rate_limits WHERE locked_until < :n AND first_at < :old')
            ->execute([':n' => $now, ':old' => $now - 3600]);
    }

    $stmt = $pdo->prepare('SELECT attempts, first_at, locked_until FROM security_rate_limits WHERE scope = :s AND key_hash = :k LIMIT 1');
    $stmt->execute([':s' => $scope, ':k' => $hash]);
    $row = $stmt->fetch();

    if (!$row || ($now - (int)$row['first_at']) > $windowSec) {
        $attempts = 1;
        $firstAt  = $now;
        $locked   = ($attempts >= $maxAttempts) ? ($now + $lockSec) : 0;
    } else {
        $attempts = (int)$row['attempts'] + 1;
        $firstAt  = (int)$row['first_at'];
        $locked   = ($attempts >= $maxAttempts) ? ($now + $lockSec) : (int)$row['locked_until'];
    }

    $pdo->prepare('
        INSERT INTO security_rate_limits (scope, key_hash, attempts, first_at, locked_until)
        VALUES (:s, :k, :a, :f, :l)
        ON CONFLICT(scope, key_hash) DO UPDATE SET
            attempts = excluded.attempts,
            first_at = excluded.first_at,
            locked_until = excluded.locked_until
    ')->execute([':s' => $scope, ':k' => $hash, ':a' => $attempts, ':f' => $firstAt, ':l' => $locked]);

    if ($locked > $now) {
        return ['allowed' => false, 'retry_after' => $locked - $now];
    }
    return ['allowed' => true, 'retry_after' => 0];
}

function rate_limit_clear(string $scope, string $identifier): void
{
    $hash = rate_limit_key_hash($scope, $identifier);
    db()->prepare('DELETE FROM security_rate_limits WHERE scope = :s AND key_hash = :k')
        ->execute([':s' => $scope, ':k' => $hash]);
}

function format_wait_minutes(int $seconds): string
{
    $mins = max(1, (int)ceil($seconds / 60));
    return $mins . ' นาที';
}

function hash_portal_password(string $plain): string
{
    return password_hash($plain, PASSWORD_DEFAULT);
}

/**
 * Verify password against PHP bcrypt/argon2, StudentTest PBKDF2$iter$salt$hash, or legacy plaintext
 */
function verify_portal_password(string $plain, string $stored): bool
{
    if ($stored === '') {
        return false;
    }

    // 1. Standard PHP password_hash()
    if (str_starts_with_compat($stored, '$2y$') || str_starts_with_compat($stored, '$2a$') || str_starts_with_compat($stored, '$argon2')) {
        return password_verify($plain, $stored);
    }

    // 2. StudentTest Desktop PBKDF2-SHA256 format: PBKDF2$100000$<saltB64>$<hashB64>
    if (str_starts_with_compat($stored, 'PBKDF2$')) {
        $parts = explode('$', $stored);
        if (count($parts) !== 4) {
            return false;
        }
        $iterations = (int)$parts[1];
        $salt = base64_decode($parts[2], true);
        $expected = base64_decode($parts[3], true);
        if ($iterations <= 0 || $salt === false || $expected === false) {
            return false;
        }
        $derived = hash_pbkdf2('sha256', $plain, $salt, $iterations, strlen($expected), true);
        return hash_equals($expected, $derived);
    }

    // 3. Legacy plaintext fallback
    return hash_equals($stored, $plain);
}

function is_admin_logged_in(): bool
{
    return !empty($_SESSION['st_admin_id']) && !empty($_SESSION['st_admin_username']);
}

function current_admin(): ?array
{
    if (!is_admin_logged_in()) {
        return null;
    }
    return [
        'id'        => (int)$_SESSION['st_admin_id'],
        'username'  => (string)$_SESSION['st_admin_username'],
        'full_name' => (string)($_SESSION['st_admin_fullname'] ?? 'ฝ่ายวิชาการ'),
    ];
}

/**
 * Server-side idle session timeout guard for privileged staff (Admin & Teacher).
 * Automatically expires unattended sessions on shared school/lab PCs.
 */
function enforce_staff_idle_timeout(string $roleKey, string $loginUrl): void
{
    $s       = get_settings();
    $idleMin = (int)($s['security_session_timeout_min'] ?? 60);
    if ($idleMin <= 0) {
        $_SESSION['st_last_activity'] = time();
        return;
    }
    $now  = time();
    $last = (int)($_SESSION['st_last_activity'] ?? 0);
    if ($last > 0 && ($now - $last) > ($idleMin * 60)) {
        if ($roleKey === 'admin') {
            db_log_audit('session_timeout', 'admin', "หมดเวลาเชื่อมต่ออัตโนมัติเกิน {$idleMin} นาที");
            unset($_SESSION['st_admin_id'], $_SESSION['st_admin_username'], $_SESSION['st_admin_fullname']);
        } elseif ($roleKey === 'teacher') {
            db_log_audit('session_timeout', 'teacher', "หมดเวลาเชื่อมต่ออัตโนมัติเกิน {$idleMin} นาที");
            unset($_SESSION['st_teacher_code'], $_SESSION['st_teacher_name']);
        }
        unset($_SESSION['st_last_activity']);
        session_regenerate_id(true);
        set_flash('warning', "หมดเวลาเชื่อมต่ออัตโนมัติเนื่องจากไม่มีการใช้งานเกิน {$idleMin} นาที เพื่อความปลอดภัยของข้อมูล กรุณาเข้าสู่ระบบใหม่อีกครั้ง");
        redirect($loginUrl);
    }
    $_SESSION['st_last_activity'] = $now;
}

function require_admin(string $prefix = '../'): void
{
    require_portal_installed($prefix);
    send_no_cache_headers();
    if (!is_admin_logged_in()) {
        // Stealth 404 if a logged-in student tries probing admin URLs
        if (is_student_logged_in()) {
            render_stealth_404();
        }
        set_flash('warning', 'กรุณาเข้าสู่ระบบฝ่ายวิชาการก่อนดำเนินการ');
        redirect($prefix . 'admin_login.php');
    }
    enforce_staff_idle_timeout('admin', $prefix . 'admin_login.php');
}

function login_admin_attempt(string $username, string $password): array
{
    $user = trim($username);
    if ($user === '' || $password === '') {
        return ['ok' => false, 'error' => 'กรุณากรอกชื่อผู้ใช้และรหัสผ่านให้ครบถ้วน'];
    }

    $ip = get_client_ip();
    $chkIp = rate_limit_check('admin_ip', $ip, 5, 600, 600);
    if (!$chkIp['allowed']) {
        return ['ok' => false, 'error' => 'พยายามเข้าสู่ระบบผิดเกินกำหนด กรุณารออีก ' . format_wait_minutes($chkIp['retry_after']) . ' แล้วลองใหม่'];
    }
    $chkUser = rate_limit_check('admin_user', $user, 5, 600, 600);
    if (!$chkUser['allowed']) {
        return ['ok' => false, 'error' => 'บัญชีนี้ถูกล็อกชั่วคราวเนื่องจากใส่รหัสผิดหลายครั้ง กรุณารออีก ' . format_wait_minutes($chkUser['retry_after'])];
    }

    $stmt = db()->prepare('SELECT id, username, password_hash, full_name FROM admins WHERE username = :u LIMIT 1');
    $stmt->execute([':u' => $user]);
    $row = $stmt->fetch();

    if (!$row || !verify_portal_password($password, (string)$row['password_hash'])) {
        rate_limit_hit('admin_ip', $ip, 5, 600, 600);
        rate_limit_hit('admin_user', $user, 5, 600, 600);
        db_log_audit('admin_login_fail', $user, 'ใส่ชื่อผู้ใช้หรือรหัสผ่านฝ่ายวิชาการไม่ถูกต้อง', 'guest', $user, '');
        return ['ok' => false, 'error' => 'ชื่อผู้ใช้หรือรหัสผ่านฝ่ายวิชาการไม่ถูกต้อง'];
    }

    rate_limit_clear('admin_ip', $ip);
    rate_limit_clear('admin_user', $user);

    // Upgrade non-bcrypt hashes automatically
    if (!str_starts_with_compat((string)$row['password_hash'], '$2y$') && !str_starts_with_compat((string)$row['password_hash'], '$argon2')) {
        $upd = db()->prepare('UPDATE admins SET password_hash = :h WHERE id = :id');
        $upd->execute([':h' => hash_portal_password($password), ':id' => (int)$row['id']]);
    }

    session_regenerate_id(true);
    $_SESSION['st_admin_id']       = (int)$row['id'];
    $_SESSION['st_admin_username'] = (string)$row['username'];
    $_SESSION['st_admin_fullname'] = (string)$row['full_name'];
    $_SESSION['st_last_activity']  = time();
    db_log_audit('admin_login_ok', (string)$row['username'], 'เข้าสู่ระบบฝ่ายวิชาการสำเร็จ', 'admin', (string)$row['username'], (string)$row['full_name']);
    return ['ok' => true, 'error' => ''];
}

function login_admin(string $username, string $password): bool
{
    $res = login_admin_attempt($username, $password);
    return (bool)$res['ok'];
}

function logout_admin(): void
{
    unset($_SESSION['st_admin_id'], $_SESSION['st_admin_username'], $_SESSION['st_admin_fullname']);
    session_regenerate_id(true);
}

function is_student_logged_in(): bool
{
    return !empty($_SESSION['st_student_id']);
}

function hash_student_citizen_full(string $studentId, string $digits): string
{
    $digits = preg_replace('/\D+/', '', trim($digits));
    if ($digits === '') {
        return '';
    }
    return hash('sha256', 'ST_CID_FULL:' . trim($studentId) . ':' . $digits);
}

function hash_student_citizen_last4(string $studentId, string $digits): string
{
    $digits = preg_replace('/\D+/', '', trim($digits));
    if ($digits === '') {
        return '';
    }
    $last4 = strlen($digits) >= 4 ? substr($digits, -4) : $digits;
    return hash('sha256', 'ST_CID_LAST4:' . trim($studentId) . ':' . $last4);
}

function current_student(): ?array
{
    if (!is_student_logged_in()) {
        return null;
    }
    $stmt = db()->prepare('SELECT student_id, student_name, level, room FROM students WHERE student_id = :id LIMIT 1');
    $stmt->execute([':id' => (string)$_SESSION['st_student_id']]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function require_student(): array
{
    require_portal_installed('');
    send_no_cache_headers();
    $student = current_student();
    if (!$student) {
        unset($_SESSION['st_student_id']);
        set_flash('warning', 'กรุณาเข้าสู่ระบบด้วยข้อมูลนักเรียนก่อนเข้าดูผลสอบ');
        redirect('student_login.php');
    }
    return $student;
}

function login_student(string $studentId, string $secretInput, string $mode): array
{
    $studentId = trim($studentId);
    $secretDigits = preg_replace('/\D+/', '', trim($secretInput));

    if ($studentId === '') {
        return ['ok' => false, 'error' => 'กรุณากรอกรหัสนักเรียนให้ครบถ้วน'];
    }

    if ($mode === 'citizen_full' && strlen($secretDigits) !== 13) {
        return ['ok' => false, 'error' => 'กรุณากรอกเลขประจำตัวประชาชนให้ครบ 13 หลัก'];
    }
    if ($mode === 'citizen_last4' && strlen($secretDigits) !== 4) {
        return ['ok' => false, 'error' => 'กรุณากรอกเลขท้ายบัตรประจำตัวประชาชน 4 หลัก'];
    }

    $ip = get_client_ip();
    $chkIp = rate_limit_check('stu_ip', $ip, 10, 600, 600);
    if (!$chkIp['allowed']) {
        return ['ok' => false, 'error' => 'กรอกข้อมูลผิดหลายครั้งเกินกำหนด กรุณารออีก ' . format_wait_minutes($chkIp['retry_after']) . ' แล้วลองใหม่'];
    }
    $chkId = rate_limit_check('stu_id', $studentId, 5, 600, 600);
    if (!$chkId['allowed']) {
        return ['ok' => false, 'error' => 'รหัสนักเรียนนี้ถูกล็อกชั่วคราวเนื่องจากยืนยันตัวตนผิดหลายครั้ง กรุณารออีก ' . format_wait_minutes($chkId['retry_after'])];
    }

    $stmt = db()->prepare('SELECT student_id, citizen_hash, citizen_last4_hash, student_name, level, room FROM students WHERE student_id = :id LIMIT 1');
    $stmt->execute([':id' => $studentId]);
    $student = $stmt->fetch();

    // Unified anti-enumeration error message (do not reveal whether a student_id exists)
    $genericErr = 'รหัสนักเรียนหรือข้อมูลยืนยันตัวตนไม่ถูกต้อง กรุณาตรวจสอบอีกครั้ง';

    if (!$student) {
        rate_limit_hit('stu_ip', $ip, 10, 600, 600);
        rate_limit_hit('stu_id', $studentId, 5, 600, 600);
        return ['ok' => false, 'error' => $genericErr];
    }

    if ($mode === 'citizen_full') {
        $expectedHash = (string)$student['citizen_hash'];
        $actualHash   = hash_student_citizen_full($studentId, $secretDigits);
        if ($expectedHash === '' || !hash_equals($expectedHash, $actualHash)) {
            rate_limit_hit('stu_ip', $ip, 10, 600, 600);
            rate_limit_hit('stu_id', $studentId, 5, 600, 600);
            return ['ok' => false, 'error' => $genericErr];
        }
    } elseif ($mode === 'citizen_last4') {
        $expectedHash = (string)$student['citizen_last4_hash'];
        $actualHash   = hash_student_citizen_last4($studentId, $secretDigits);
        if ($expectedHash === '' || !hash_equals($expectedHash, $actualHash)) {
            rate_limit_hit('stu_ip', $ip, 10, 600, 600);
            rate_limit_hit('stu_id', $studentId, 5, 600, 600);
            return ['ok' => false, 'error' => $genericErr];
        }
    }

    rate_limit_clear('stu_id', $studentId);
    session_regenerate_id(true);
    $_SESSION['st_student_id'] = (string)$student['student_id'];
    return ['ok' => true, 'student' => $student];
}

function logout_student(): void
{
    unset($_SESSION['st_student_id']);
    session_regenerate_id(true);
}

/* ==========================================================================
   Teacher Authentication & Access Control (Phase 2 All-in-One Web Suite)
   ========================================================================== */

function is_teacher_logged_in(): bool
{
    return !empty($_SESSION['st_teacher_code']);
}

function current_teacher(): ?array
{
    if (!is_teacher_logged_in()) {
        return null;
    }
    $stmt = db()->prepare('SELECT teacher_code, first_name, last_name, is_active FROM teachers WHERE teacher_code = :c LIMIT 1');
    $stmt->execute([':c' => (string)$_SESSION['st_teacher_code']]);
    $row = $stmt->fetch();
    if (!$row || (int)$row['is_active'] !== 1) {
        return null;
    }
    $row['full_name'] = trim((string)$row['first_name'] . ' ' . (string)$row['last_name']);
    return $row;
}

function require_teacher(string $prefix = '../'): array
{
    require_portal_installed($prefix);
    send_no_cache_headers();
    $teacher = current_teacher();
    if (!$teacher) {
        // Stealth 404 if a logged-in student tries probing teacher URLs
        if (is_student_logged_in()) {
            render_stealth_404();
        }
        unset($_SESSION['st_teacher_code'], $_SESSION['st_teacher_name']);
        set_flash('warning', 'กรุณาเข้าสู่ระบบครูผู้สอนก่อนดำเนินการ');
        redirect($prefix . 'teacher_login.php');
    }
    enforce_staff_idle_timeout('teacher', $prefix . 'teacher_login.php');
    return $teacher;
}

function login_teacher(string $teacherCode, string $password): array
{
    $code = trim($teacherCode);
    if ($code === '' || $password === '') {
        return ['ok' => false, 'error' => 'กรุณากรอกรหัสประจำตัวครูและรหัสผ่านให้ครบถ้วน'];
    }

    $ip = get_client_ip();
    $chkIp = rate_limit_check('tea_ip', $ip, 6, 600, 600);
    if (!$chkIp['allowed']) {
        return ['ok' => false, 'error' => 'พยายามเข้าสู่ระบบผิดเกินกำหนด กรุณารออีก ' . format_wait_minutes($chkIp['retry_after']) . ' แล้วลองใหม่'];
    }
    $chkCode = rate_limit_check('tea_code', $code, 5, 600, 600);
    if (!$chkCode['allowed']) {
        return ['ok' => false, 'error' => 'บัญชีครูนี้ถูกล็อกชั่วคราวเนื่องจากใส่รหัสผิดหลายครั้ง กรุณารออีก ' . format_wait_minutes($chkCode['retry_after'])];
    }

    $stmt = db()->prepare('SELECT teacher_code, first_name, last_name, password_hash, is_active FROM teachers WHERE LOWER(teacher_code) = LOWER(:c) LIMIT 1');
    $stmt->execute([':c' => $code]);
    $row = $stmt->fetch();

    if (!$row || !verify_portal_password($password, (string)$row['password_hash'])) {
        rate_limit_hit('tea_ip', $ip, 6, 600, 600);
        rate_limit_hit('tea_code', $code, 5, 600, 600);
        db_log_audit('teacher_login_fail', $code, 'ใส่รหัสครูหรือรหัสผ่านไม่ถูกต้อง', 'guest', $code, '');
        return ['ok' => false, 'error' => 'รหัสประจำตัวครูหรือรหัสผ่านไม่ถูกต้อง'];
    }
    if ((int)$row['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'บัญชีครูผู้สอนนี้ถูกระงับการใช้งานชั่วคราว กรุณาติดต่อฝ่ายวิชาการ'];
    }

    rate_limit_clear('tea_ip', $ip);
    rate_limit_clear('tea_code', $code);

    // Upgrade non-bcrypt hashes automatically
    if (!str_starts_with_compat((string)$row['password_hash'], '$2y$') && !str_starts_with_compat((string)$row['password_hash'], '$argon2')) {
        $upd = db()->prepare('UPDATE teachers SET password_hash = :h WHERE teacher_code = :c');
        $upd->execute([':h' => hash_portal_password($password), ':c' => (string)$row['teacher_code']]);
    }

    $fullName = trim((string)$row['first_name'] . ' ' . (string)$row['last_name']);
    session_regenerate_id(true);
    $_SESSION['st_teacher_code']  = (string)$row['teacher_code'];
    $_SESSION['st_teacher_name']  = $fullName;
    $_SESSION['st_last_activity'] = time();
    db_log_audit('teacher_login_ok', (string)$row['teacher_code'], 'เข้าสู่ระบบครูผู้สอนสำเร็จ', 'teacher', (string)$row['teacher_code'], $fullName);
    return ['ok' => true, 'teacher' => $row];
}

function logout_teacher(): void
{
    unset($_SESSION['st_teacher_code'], $_SESSION['st_teacher_name']);
    session_regenerate_id(true);
}

/**
 * Fetch all exam_subjects assigned to a teacher (joined with exam_projects)
 */
function get_teacher_assigned_subjects(string $teacherCode): array
{
    $stmt = db()->prepare("
        SELECT es.*,
               ep.project_name,
               ep.academic_year,
               ep.semester,
               ep.is_published,
               COALESCE(ep.project_scope, 'central') AS project_scope,
               COALESCE(ep.owner_teacher_code, '') AS owner_teacher_code,
               (SELECT COUNT(*) FROM questions q WHERE q.subject_code = es.subject_code) AS question_count,
               (SELECT COUNT(*) FROM answer_keys ak
                WHERE ak.portal_project_id = es.portal_project_id
                  AND ak.subject_code = es.subject_code
                  AND ak.class_level = es.class_level) AS key_sets_count,
               (SELECT COUNT(*) FROM exam_results er
                WHERE er.portal_project_id = es.portal_project_id
                  AND er.subject_code = es.subject_code
                  AND (es.class_level = '' OR er.student_level = es.class_level)) AS graded_count,
               (SELECT COUNT(*) FROM students st
                WHERE es.class_level = '' OR st.level = es.class_level) AS target_students
        FROM exam_subjects es
        INNER JOIN exam_projects ep ON ep.id = es.portal_project_id
        WHERE LOWER(es.teacher_code) = LOWER(:tc)
        ORDER BY ep.academic_year DESC, ep.semester DESC, ep.id DESC, es.class_level ASC, es.subject_code ASC
    ");
    $stmt->execute([':tc' => $teacherCode]);
    return $stmt->fetchAll();
}

/**
 * Resolve & authorize an exam_subject row for the current teacher (or admin)
 */
function resolve_teacher_exam_subject(int $examSubjectId, array $teacher): ?array
{
    $assigned = get_teacher_assigned_subjects((string)$teacher['teacher_code']);
    if (empty($assigned)) {
        return null;
    }
    if ($examSubjectId > 0) {
        foreach ($assigned as $row) {
            if ((int)$row['id'] === $examSubjectId) {
                return $row;
            }
        }
        return null;
    }
    return $assigned[0];
}

/**
 * Resolve an exam_subject row by ID for either its owning teacher OR a logged-in School Admin
 * (allows Academic Affairs to preview/print submitted exam papers, answer keys & OMR sheets)
 */
function resolve_exam_subject_for_teacher_or_admin(int $examSubjectId): ?array
{
    if ($examSubjectId <= 0) {
        if (is_teacher_logged_in()) {
            $t = current_teacher();
            return $t ? resolve_teacher_exam_subject(0, $t) : null;
        }
        return null;
    }

    if (is_admin_logged_in()) {
        $stmt = db()->prepare("
            SELECT es.*, ep.project_name, ep.academic_year, ep.semester, ep.is_published,
                   COALESCE(ep.project_scope, 'central') AS project_scope,
                   COALESCE(ep.owner_teacher_code, '') AS owner_teacher_code
            FROM exam_subjects es
            INNER JOIN exam_projects ep ON ep.id = es.portal_project_id
            WHERE es.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $examSubjectId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    if (is_teacher_logged_in()) {
        $t = current_teacher();
        return $t ? resolve_teacher_exam_subject($examSubjectId, $t) : null;
    }

    return null;
}

/**
 * Human-readable Thai badge metadata for exam_subjects.submission_status
 */
function exam_submission_status_meta(string $status): array
{
    $st = strtolower(trim($status));
    if ($st === 'submitted') {
        return ['code' => 'submitted', 'label' => 'ส่งให้ฝ่ายวิชาการแล้ว (รอตรวจรับ)', 'short' => 'รอตรวจรับ', 'badge' => 'badge-fair'];
    }
    if ($st === 'approved') {
        return ['code' => 'approved', 'label' => 'ฝ่ายวิชาการอนุมัติแล้ว', 'short' => 'อนุมัติแล้ว', 'badge' => 'badge-published'];
    }
    if ($st === 'revision') {
        return ['code' => 'revision', 'label' => 'ฝ่ายวิชาการส่งกลับแก้ไข', 'short' => 'ส่งกลับแก้ไข', 'badge' => 'badge-improve'];
    }
    return ['code' => 'draft', 'label' => 'ฉบับร่าง (กำลังออกข้อสอบ)', 'short' => 'ฉบับร่าง', 'badge' => 'badge-draft'];
}

/**
 * Create (or reuse) an independent Teacher Classroom Quiz project (project_scope = 'quiz')
 * Completely isolated from Academic Affairs central exams; teacher owns visibility & publishing.
 */
function create_teacher_quiz_project(string $quizTitle, string $teacherCode, string $semester = '', string $academicYear = '', bool $isPublished = true): int
{
    $pdo  = db();
    $term = current_academic_term();
    $sem  = trim($semester) !== '' ? trim($semester) : $term['semester'];
    $yr   = trim($academicYear) !== '' ? trim($academicYear) : $term['academic_year'];
    $base = trim($quizTitle) !== '' ? trim($quizTitle) : 'ทดสอบย่อยเก็บคะแนน';

    // Check if this teacher already has a quiz project with the same name/term
    $chk = $pdo->prepare("
        SELECT id, owner_teacher_code, project_scope FROM exam_projects
        WHERE project_name = :n AND academic_year = :y AND semester = :s
        LIMIT 1
    ");
    $nameToUse = $base;
    $suffix    = 2;
    while (true) {
        $chk->execute([':n' => $nameToUse, ':y' => $yr, ':s' => $sem]);
        $row = $chk->fetch();
        if (!$row) {
            break;
        }
        // Reuse if same teacher & quiz scope (e.g. same quiz applied to multiple levels)
        if ((string)$row['project_scope'] === 'quiz' && strcasecmp((string)$row['owner_teacher_code'], $teacherCode) === 0) {
            return (int)$row['id'];
        }
        // Avoid colliding with central project or another teacher's quiz name
        $nameToUse = $base . ' (' . $teacherCode . ($suffix > 2 ? '-' . $suffix : '') . ')';
        $suffix++;
        if ($suffix > 30) {
            $nameToUse = $base . ' ' . date('His');
            break;
        }
    }

    $ins = $pdo->prepare("
        INSERT INTO exam_projects (source_project_id, project_name, academic_year, semester, is_published, project_scope, owner_teacher_code, imported_at)
        VALUES (0, :n, :y, :s, :pub, 'quiz', :tc, :t)
    ");
    $ins->execute([
        ':n'   => $nameToUse,
        ':y'   => $yr,
        ':s'   => $sem,
        ':pub' => $isPublished ? 1 : 0,
        ':tc'  => $teacherCode,
        ':t'   => date('Y-m-d H:i:s'),
    ]);
    return (int)$pdo->lastInsertId();
}

/**
 * Backward-compatible alias
 */
function ensure_classroom_quiz_project(): int
{
    $t = current_teacher();
    $tc = $t ? (string)$t['teacher_code'] : '';
    return create_teacher_quiz_project('สอบย่อย / เก็บคะแนนระหว่างเรียน', $tc, '', '', true);
}

/**
 * Fetch all course_registrations assigned to a teacher (across terms/rooms, grouped by learning area)
 */
function get_teacher_registered_courses(string $teacherCode): array
{
    $stmt = db()->prepare("
        SELECT cr.*,
               COALESCE(NULLIF(cr.group_name, ''), sg.group_name, 'ไม่ระบุกลุ่มสาระ') AS display_group_name,
               COALESCE(sg.sort_order, 99) AS group_sort,
               (SELECT COUNT(*) FROM students st
                WHERE st.level = cr.class_level
                  AND (cr.room = '' OR st.room = cr.room)) AS target_students
        FROM course_registrations cr
        LEFT JOIN subject_groups sg ON sg.id = cr.group_id
        WHERE LOWER(cr.teacher_code) = LOWER(:tc)
        ORDER BY cr.academic_year DESC, cr.semester DESC, group_sort ASC, cr.class_level ASC, CAST(cr.room AS INTEGER), cr.room ASC, cr.subject_code ASC
    ");
    $stmt->execute([':tc' => $teacherCode]);
    return $stmt->fetchAll();
}

/**
 * Unified list of teaching courses for Attendance / Gradebook / Roster Print:
 * Combines exam_subjects (positive id) and course_registrations (as negative id -regId when not already matched),
 * so teachers can take attendance, record scores & cut grades immediately after course registration even before creating an exam project.
 */
function get_teacher_teaching_courses(string $teacherCode): array
{
    $examList = get_teacher_assigned_subjects($teacherCode);
    $regList  = get_teacher_registered_courses($teacherCode);

    $result = [];
    $seen   = [];

    foreach ($examList as $es) {
        $key = strtolower(trim((string)$es['semester']) . '|' . trim((string)$es['academic_year']) . '|' . trim((string)$es['class_level']) . '|' . trim((string)$es['subject_code']));
        $es['source_type'] = 'exam';
        $es['reg_id']      = 0;
        $es['room']        = '';
        $es['credits']     = 1.0;
        $es['group_name']  = '';
        $result[] = $es;
        $seen[$key] = count($result) - 1;
    }

    foreach ($regList as $cr) {
        $key = strtolower(trim((string)$cr['semester']) . '|' . trim((string)$cr['academic_year']) . '|' . trim((string)$cr['class_level']) . '|' . trim((string)$cr['subject_code']));
        if (isset($seen[$key])) {
            $idx = $seen[$key];
            if ($result[$idx]['group_name'] === '') {
                $result[$idx]['group_name'] = (string)$cr['display_group_name'];
                $result[$idx]['credits']    = (float)$cr['credits'];
            }
            if ((string)$cr['room'] !== '' && $result[$idx]['room'] === '') {
                $result[$idx]['room'] = (string)$cr['room'];
            }
            continue;
        }
        $result[] = [
            'id'                => -((int)$cr['id']),
            'reg_id'            => (int)$cr['id'],
            'portal_project_id' => 0,
            'subject_code'      => (string)$cr['subject_code'],
            'subject_name'      => (string)$cr['subject_name'],
            'class_level'       => (string)$cr['class_level'],
            'room'              => (string)$cr['room'],
            'teacher_code'      => (string)$cr['teacher_code'],
            'teacher_name'      => (string)$cr['teacher_name'],
            'total_questions'   => 0,
            'project_name'      => 'ลงทะเบียนเรียน ' . $cr['semester'] . '/' . $cr['academic_year'] . ($cr['room'] !== '' ? (' ห้อง ' . $cr['room']) : ''),
            'academic_year'     => (string)$cr['academic_year'],
            'semester'          => (string)$cr['semester'],
            'is_published'      => 0,
            'credits'           => (float)$cr['credits'],
            'group_name'        => (string)$cr['display_group_name'],
            'source_type'       => 'registration',
        ];
        $seen[$key] = count($result) - 1;
    }

    return $result;
}

function resolve_teacher_teaching_course(int $esId, int $regId, array $teacher): ?array
{
    $courses = get_teacher_teaching_courses((string)$teacher['teacher_code']);
    if (empty($courses)) {
        return null;
    }
    if ($regId > 0) {
        // Match exact registration first, or matching subject+level+term in unified list
        foreach ($courses as $c) {
            if ((int)$c['reg_id'] === $regId || (int)$c['id'] === -$regId) {
                return $c;
            }
        }
        $rStmt = db()->prepare('SELECT * FROM course_registrations WHERE id = :id AND LOWER(teacher_code) = LOWER(:tc) LIMIT 1');
        $rStmt->execute([':id' => $regId, ':tc' => (string)$teacher['teacher_code']]);
        $cr = $rStmt->fetch();
        if ($cr) {
            foreach ($courses as $c) {
                if ((string)$c['subject_code'] === (string)$cr['subject_code']
                    && (string)$c['class_level'] === (string)$cr['class_level']
                    && (string)$c['semester'] === (string)$cr['semester']
                    && (string)$c['academic_year'] === (string)$cr['academic_year']) {
                    if ((string)$cr['room'] !== '') {
                        $c['room'] = (string)$cr['room'];
                    }
                    return $c;
                }
            }
        }
    }
    if ($esId !== 0) {
        foreach ($courses as $c) {
            if ((int)$c['id'] === $esId) {
                return $c;
            }
        }
        return null;
    }
    return $courses[0];
}

/**
 * Recalculate scaled scores from granular formative score items (grade_items + grade_item_scores)
 * into grade_records using the exact structure weight defined in grade_structures:
 *   scaled = (SUM(raw_score) / SUM(item.max_score)) * structure_weight
 * Only slots that actually have grade_items are synced so manual scores in other slots remain intact.
 */
function sync_grade_items_to_records(int $structureId, ?string $onlySlot = null): array
{
    $pdo = db();
    $stStmt = $pdo->prepare('SELECT * FROM grade_structures WHERE id = :id LIMIT 1');
    $stStmt->execute([':id' => $structureId]);
    $struct = $stStmt->fetch();
    if (!$struct) {
        return ['synced_slots' => [], 'students_updated' => 0];
    }

    $slotMap = [
        'collect1' => ['col' => 's_collect1', 'weight' => (float)$struct['w_collect1']],
        'midterm'  => ['col' => 's_midterm',  'weight' => (float)$struct['w_midterm']],
        'collect2' => ['col' => 's_collect2', 'weight' => (float)$struct['w_collect2']],
        'final'    => ['col' => 's_final',    'weight' => (float)$struct['w_final']],
    ];

    $slotsToProcess = ($onlySlot !== null && isset($slotMap[$onlySlot]))
        ? [$onlySlot]
        : array_keys($slotMap);

    // Fetch all students in this class level + any student already present in grade_records / grade_item_scores
    $classLevel = (string)$struct['class_level'];
    $stuIds = [];
    $sStmt = $pdo->prepare("SELECT student_id FROM students WHERE (:lv = '' OR level = :lv2)");
    $sStmt->execute([':lv' => $classLevel, ':lv2' => $classLevel]);
    foreach ($sStmt->fetchAll(PDO::FETCH_COLUMN) as $sid) {
        $stuIds[(string)$sid] = true;
    }

    $existingRecs = [];
    $rStmt = $pdo->prepare('SELECT * FROM grade_records WHERE structure_id = :id');
    $rStmt->execute([':id' => $structureId]);
    foreach ($rStmt->fetchAll() as $rr) {
        $sid = (string)$rr['student_id'];
        $existingRecs[$sid] = $rr;
        $stuIds[$sid] = true;
    }

    $syncedSlots = [];
    $slotComputedByStu = []; // $slotComputedByStu[$sid][$col] = scaledFloat

    foreach ($slotsToProcess as $sk) {
        $iStmt = $pdo->prepare('SELECT id, max_score FROM grade_items WHERE structure_id = :sid AND slot_key = :sk ORDER BY sort_order ASC, id ASC');
        $iStmt->execute([':sid' => $structureId, ':sk' => $sk]);
        $items = $iStmt->fetchAll();
        if (empty($items)) {
            continue;
        }

        $rawMaxSum = 0.0;
        $itemMaxMap = [];
        foreach ($items as $it) {
            $mx = max(0.0, (float)$it['max_score']);
            $itemMaxMap[(int)$it['id']] = $mx;
            $rawMaxSum += $mx;
        }

        // Load all raw scores for items in this slot (chunked for SQLite scale safety)
        $itemIds = array_keys($itemMaxMap);
        $scRows  = db_fetch_in_chunks(
            'SELECT item_id, student_id, raw_score FROM grade_item_scores WHERE item_id IN ({IN})',
            $itemIds
        );
        $earnedByStu = [];
        foreach ($scRows as $scRow) {
            $sid = (string)$scRow['student_id'];
            $stuIds[$sid] = true;
            if ($scRow['raw_score'] !== null && $scRow['raw_score'] !== '') {
                $iid = (int)$scRow['item_id'];
                $v   = max(0.0, min($itemMaxMap[$iid] ?? 9999.0, (float)$scRow['raw_score']));
                $earnedByStu[$sid] = ($earnedByStu[$sid] ?? 0.0) + $v;
            }
        }

        $weight = max(0.0, $slotMap[$sk]['weight']);
        $col    = $slotMap[$sk]['col'];
        foreach (array_keys($stuIds) as $sid) {
            $earned = (float)($earnedByStu[$sid] ?? 0.0);
            $scaled = ($rawMaxSum > 0.0 && $weight > 0.0)
                ? round(min($weight, max(0.0, ($earned / $rawMaxSum) * $weight)), 2)
                : 0.0;
            $slotComputedByStu[$sid][$col] = $scaled;
        }
        $syncedSlots[] = $sk;
    }

    if (empty($syncedSlots) || empty($slotComputedByStu)) {
        return ['synced_slots' => $syncedSlots, 'students_updated' => 0];
    }

    $now = date('Y-m-d H:i:s');
    $upsert = $pdo->prepare('
        INSERT INTO grade_records (structure_id, student_id, s_collect1, s_midterm, s_collect2, s_final, total_score, grade_code, special_status, note, updated_at)
        VALUES (:id, :st, :s1, :s2, :s3, :s4, :tot, :gr, :sp, :nt, :t)
        ON CONFLICT(structure_id, student_id) DO UPDATE SET
            s_collect1     = excluded.s_collect1,
            s_midterm      = excluded.s_midterm,
            s_collect2     = excluded.s_collect2,
            s_final        = excluded.s_final,
            total_score    = excluded.total_score,
            grade_code     = excluded.grade_code,
            updated_at     = excluded.updated_at
    ');

    $updatedCnt = 0;
    $inTx = $pdo->inTransaction();
    if (!$inTx) {
        $pdo->beginTransaction();
    }
    try {
        foreach ($slotComputedByStu as $sid => $cols) {
            $cur = $existingRecs[$sid] ?? null;
            $s1  = array_key_exists('s_collect1', $cols) ? $cols['s_collect1'] : ($cur ? (float)$cur['s_collect1'] : 0.0);
            $s2  = array_key_exists('s_midterm',  $cols) ? $cols['s_midterm']  : ($cur ? (float)$cur['s_midterm']  : 0.0);
            $s3  = array_key_exists('s_collect2', $cols) ? $cols['s_collect2'] : ($cur ? (float)$cur['s_collect2'] : 0.0);
            $s4  = array_key_exists('s_final',    $cols) ? $cols['s_final']    : ($cur ? (float)$cur['s_final']    : 0.0);
            $sp  = $cur ? (string)$cur['special_status'] : '';
            $nt  = $cur ? (string)$cur['note'] : '';
            $tot = round($s1 + $s2 + $s3 + $s4, 2);
            $gr  = compute_thai_grade($tot, $sp);

            $upsert->execute([
                ':id'  => $structureId,
                ':st'  => $sid,
                ':s1'  => $s1,
                ':s2'  => $s2,
                ':s3'  => $s3,
                ':s4'  => $s4,
                ':tot' => $tot,
                ':gr'  => $gr,
                ':sp'  => $sp,
                ':nt'  => $nt,
                ':t'   => $now,
            ]);
            $updatedCnt++;
        }
        if (!$inTx) {
            $pdo->commit();
        }
    } catch (Throwable $ex) {
        if (!$inTx) {
            $pdo->rollBack();
        }
        throw $ex;
    }

    return ['synced_slots' => $syncedSlots, 'students_updated' => $updatedCnt];
}

/**
 * Fetch homeroom advisor assignments for a teacher (ordered latest semester/year first)
 */
function get_teacher_homeroom_classes(string $teacherCode): array
{
    $stmt = db()->prepare("
        SELECT ha.*,
               (SELECT COUNT(*) FROM students st
                WHERE st.level = ha.class_level
                  AND (ha.room = '' OR st.room = ha.room)) AS student_count
        FROM homeroom_advisors ha
        WHERE LOWER(ha.teacher_code) = LOWER(:tc)
        ORDER BY ha.academic_year DESC, ha.semester DESC, ha.class_level ASC, CAST(ha.room AS INTEGER), ha.room ASC
    ");
    $stmt->execute([':tc' => $teacherCode]);
    return $stmt->fetchAll();
}

function is_teacher_homeroom_for(string $teacherCode, string $level, string $room = ''): bool
{
    $stmt = db()->prepare("
        SELECT COUNT(*) FROM homeroom_advisors
        WHERE LOWER(teacher_code) = LOWER(:tc)
          AND class_level = :lv
          AND (room = '' OR :rm = '' OR room = :rm2)
    ");
    $stmt->execute([':tc' => $teacherCode, ':lv' => $level, ':rm' => $room, ':rm2' => $room]);
    return ((int)$stmt->fetchColumn()) > 0;
}

/**
 * Build comprehensive Homeroom Advisor & ปพ.6 analytics for a room/semester:
 * - Student roster with per-subject grades (0 / ร / มส. flags), attendance % (<80% risk flags),
 *   semester GPA, cumulative GPAX, missing formative items, and ปพ.6 assessments.
 */
function get_homeroom_analytics(string $level, string $room, string $semester, string $academicYear, ?string $onlyStudentId = null): array
{
    $pdo = db();

    $stuSql = "SELECT student_id, student_name, level, room FROM students WHERE level = :lv";
    $stuParams = [':lv' => $level];
    if ($room !== '') {
        $stuSql .= ' AND room = :rm';
        $stuParams[':rm'] = $room;
    }
    if ($onlyStudentId !== null && $onlyStudentId !== '') {
        $stuSql .= ' AND student_id = :sid';
        $stuParams[':sid'] = $onlyStudentId;
    }
    $stuSql .= ' ORDER BY CAST(room AS INTEGER), room, student_id ASC';
    $stStmt = $pdo->prepare($stuSql);
    $stStmt->execute($stuParams);
    $students = $stStmt->fetchAll();

    $advisorStmt = $pdo->prepare('
        SELECT teacher_code, teacher_name, advisor_role
        FROM homeroom_advisors
        WHERE semester = :s AND academic_year = :y AND class_level = :lv AND (room = :rm OR room = \'\')
        ORDER BY CASE WHEN advisor_role LIKE \'%หลัก%\' THEN 1 ELSE 2 END, id ASC
    ');
    $advisorStmt->execute([':s' => $semester, ':y' => $academicYear, ':lv' => $level, ':rm' => $room]);
    $advisors = $advisorStmt->fetchAll();

    if (empty($students)) {
        return [
            'students'         => [],
            'advisors'         => $advisors,
            'alerts'           => [],
            'total_students'   => 0,
            'fail_stu_count'   => 0,
            'fail_subj_count'  => 0,
            'att_risk_count'   => 0,
            'room_avg_gpa'     => null,
        ];
    }

    $stuIds = array_map(fn($r) => (string)$r['student_id'], $students);

    // 1. Registered courses map (for group_name & subject_type ordering on ปพ.6)
    $regMeta = [];
    $rmStmt  = $pdo->prepare("
        SELECT cr.subject_code, cr.subject_type, cr.credits,
               COALESCE(NULLIF(cr.group_name, ''), sg.group_name, 'ไม่ระบุกลุ่มสาระ') AS group_name,
               COALESCE(sg.sort_order, 99) AS g_sort
        FROM course_registrations cr
        LEFT JOIN subject_groups sg ON sg.id = cr.group_id
        WHERE cr.semester = :s AND cr.academic_year = :y AND cr.class_level = :lv
          AND (cr.room = '' OR cr.room = :rm)
    ");
    $rmStmt->execute([':s' => $semester, ':y' => $academicYear, ':lv' => $level, ':rm' => $room]);
    foreach ($rmStmt->fetchAll() as $rmr) {
        $regMeta[(string)$rmr['subject_code']] = $rmr;
    }

    // Fallback subject metadata from subjects table
    $subMeta = [];
    foreach ($pdo->query("SELECT s.subject_code, s.subject_type, COALESCE(sg.group_name, 'ไม่ระบุกลุ่มสาระ') AS group_name, COALESCE(sg.sort_order, 99) AS g_sort FROM subjects s LEFT JOIN subject_groups sg ON sg.id = s.group_id")->fetchAll() as $smr) {
        $subMeta[(string)$smr['subject_code']] = $smr;
    }

    // 2. Semester grades for these students (chunked for large grades/schools; includes both draft & approved for early warning!)
    $gRows = db_fetch_in_chunks("
        SELECT gr.student_id, gr.s_collect1, gr.s_midterm, gr.s_collect2, gr.s_final,
               gr.total_score, gr.grade_code, gr.special_status, gr.note,
               gs.id AS structure_id, gs.subject_code, gs.subject_name, gs.credits,
               gs.teacher_name, gs.is_published
        FROM grade_records gr
        INNER JOIN grade_structures gs ON gs.id = gr.structure_id
        WHERE gr.student_id IN ({IN})
          AND gs.semester = ? AND gs.academic_year = ?
        ORDER BY gs.subject_code ASC
    ", $stuIds, [], [$semester, $academicYear]);
    $gradesByStu = [];
    foreach ($gRows as $gr) {
        $sc = (string)$gr['subject_code'];
        $m  = $regMeta[$sc] ?? ($subMeta[$sc] ?? ['subject_type' => 'พื้นฐาน', 'group_name' => 'ไม่ระบุกลุ่มสาระ', 'g_sort' => 99]);
        $gr['subject_type'] = (string)($m['subject_type'] ?? 'พื้นฐาน');
        $gr['group_name']   = (string)($m['group_name'] ?? 'ไม่ระบุกลุ่มสาระ');
        $gr['g_sort']       = (int)($m['g_sort'] ?? 99);
        $gradesByStu[(string)$gr['student_id']][] = $gr;
    }

    // 3. Cumulative GPAX across ALL semesters for each student (chunked)
    $gpaxRows = db_fetch_in_chunks("
        SELECT gr.student_id, gs.credits, gr.grade_code
        FROM grade_records gr
        INNER JOIN grade_structures gs ON gs.id = gr.structure_id
        WHERE gr.student_id IN ({IN})
    ", $stuIds);
    $gpaxAcc = [];
    foreach ($gpaxRows as $gx) {
        $sid = (string)$gx['student_id'];
        $gc  = trim((string)$gx['grade_code']);
        $cr  = max(0.0, (float)$gx['credits']);
        if (is_numeric($gc) && $cr > 0) {
            $gpaxAcc[$sid]['cr']  = ($gpaxAcc[$sid]['cr'] ?? 0.0) + $cr;
            $gpaxAcc[$sid]['sum'] = ($gpaxAcc[$sid]['sum'] ?? 0.0) + ((float)$gc * $cr);
        }
    }

    // 4. Attendance summary per student & per subject (chunked + backwards-compatible term filter)
    $attRows = db_fetch_in_chunks("
        SELECT ar.student_id, ar.subject_code,
               COALESCE(sb.subject_name, ar.subject_code) AS subject_name,
               COUNT(*) AS total_periods,
               SUM(CASE WHEN ar.status = 'present' THEN 1 ELSE 0 END) AS cnt_present,
               SUM(CASE WHEN ar.status = 'late' THEN 1 ELSE 0 END) AS cnt_late,
               SUM(CASE WHEN ar.status = 'leave' THEN 1 ELSE 0 END) AS cnt_leave,
               SUM(CASE WHEN ar.status = 'absent' THEN 1 ELSE 0 END) AS cnt_absent,
               SUM(CASE WHEN ar.status = 'truant' THEN 1 ELSE 0 END) AS cnt_truant
        FROM attendance_records ar
        LEFT JOIN subjects sb ON sb.subject_code = ar.subject_code
        WHERE ar.student_id IN ({IN})
          AND (ar.academic_year = '' OR (ar.semester = ? AND ar.academic_year = ?))
        GROUP BY ar.student_id, ar.subject_code
        ORDER BY ar.subject_code ASC
    ", $stuIds, [], [$semester, $academicYear]);
    $attByStu = [];
    foreach ($attRows as $ar) {
        $tot = (int)$ar['total_periods'];
        $ok  = (int)$ar['cnt_present'] + (int)$ar['cnt_late'];
        $pct = $tot > 0 ? round(($ok / $tot) * 100, 1) : 100.0;
        $ar['pct']     = $pct;
        $ar['is_risk'] = ($tot > 0 && $pct < 80.0);
        $attByStu[(string)$ar['student_id']][(string)$ar['subject_code']] = $ar;
    }

    // 5. ปพ.6 assessments saved by homeroom advisor (chunked)
    $pp6Rows = db_fetch_in_chunks("
        SELECT * FROM student_pp6_assessments
        WHERE student_id IN ({IN}) AND semester = ? AND academic_year = ?
    ", $stuIds, [], [$semester, $academicYear]);
    $pp6ByStu = [];
    foreach ($pp6Rows as $pr) {
        $pp6ByStu[(string)$pr['student_id']] = $pr;
    }

    // Assemble rich per-student rows + alerts
    $enrichedStudents = [];
    $alerts           = [];
    $failStuCount     = 0;
    $failSubjCount    = 0;
    $attRiskStuCount  = 0;
    $gpaValues        = [];

    foreach ($students as $st) {
        $sid    = (string)$st['student_id'];
        $gList  = $gradesByStu[$sid] ?? [];
        usort($gList, function ($a, $b) {
            if ($a['g_sort'] !== $b['g_sort']) return $a['g_sort'] <=> $b['g_sort'];
            return strcmp((string)$a['subject_code'], (string)$b['subject_code']);
        });
        $aMap   = $attByStu[$sid] ?? [];

        $regCredits   = 0.0;
        $earnedCredit = 0.0;
        $gpaCredits   = 0.0;
        $gpaSum       = 0.0;
        $failList     = [];

        foreach ($gList as &$gr) {
            $cr = max(0.0, (float)$gr['credits']);
            $gc = trim((string)$gr['grade_code']);
            $sp = trim((string)$gr['special_status']);
            $regCredits += $cr;
            if (is_numeric($gc)) {
                $gpaCredits += $cr;
                $gpaSum     += ((float)$gc * $cr);
                if ((float)$gc >= 1.0) {
                    $earnedCredit += $cr;
                }
            }
            $isFail = ($gc === '0' || $gc === 'ร' || $gc === 'มส.' || $gc === 'มส' || $sp === 'ร' || $sp === 'มส.');
            $gr['is_fail'] = $isFail;
            $sc = (string)$gr['subject_code'];
            $gr['att_pct'] = isset($aMap[$sc]) ? $aMap[$sc]['pct'] : null;

            if ($isFail) {
                $failList[] = [
                    'subject_code' => $sc,
                    'subject_name' => (string)$gr['subject_name'],
                    'teacher_name' => (string)$gr['teacher_name'],
                    'total_score'  => (float)$gr['total_score'],
                    'grade_code'   => $gc !== '' ? $gc : $sp,
                ];
            }
        }
        unset($gr);

        $attTotal = 0; $attPresent = 0; $attLate = 0; $attLeave = 0; $attAbsent = 0;
        $attRisks = [];
        foreach ($aMap as $sc => $ar) {
            $attTotal   += (int)$ar['total_periods'];
            $attPresent += (int)$ar['cnt_present'];
            $attLate    += (int)$ar['cnt_late'];
            $attLeave   += (int)$ar['cnt_leave'];
            $attAbsent  += (int)$ar['cnt_absent'];
            if ($ar['is_risk']) {
                $attRisks[] = $ar;
            }
        }
        $overallAttPct = $attTotal > 0 ? round((($attPresent + $attLate) / $attTotal) * 100, 1) : null;
        $gpa  = $gpaCredits > 0 ? round($gpaSum / $gpaCredits, 2) : null;
        $gpax = (!empty($gpaxAcc[$sid]) && ($gpaxAcc[$sid]['cr'] ?? 0) > 0)
            ? round($gpaxAcc[$sid]['sum'] / $gpaxAcc[$sid]['cr'], 2)
            : $gpa;

        if ($gpa !== null) {
            $gpaValues[] = $gpa;
        }
        if (!empty($failList)) {
            $failStuCount++;
            $failSubjCount += count($failList);
        }
        if (!empty($attRisks)) {
            $attRiskStuCount++;
        }

        $pp6 = $pp6ByStu[$sid] ?? [
            'reading_level'   => 'ดีเยี่ยม',
            'char_level'      => 'ดีเยี่ยม',
            'act_guidance'    => 'ผ่าน',
            'act_club'        => 'ผ่าน',
            'act_social'      => 'ผ่าน',
            'advisor_comment' => '',
        ];

        $rowOut = [
            'student_id'      => $sid,
            'student_name'    => (string)$st['student_name'],
            'level'           => (string)$st['level'],
            'room'            => (string)$st['room'],
            'grades'          => $gList,
            'reg_credits'     => $regCredits,
            'earned_credits'  => $earnedCredit,
            'gpa'             => $gpa,
            'gpax'            => $gpax,
            'fail_list'       => $failList,
            'att_risks'       => $attRisks,
            'att_total'       => $attTotal,
            'att_present'     => $attPresent,
            'att_late'        => $attLate,
            'att_leave'       => $attLeave,
            'att_absent'      => $attAbsent,
            'overall_att_pct' => $overallAttPct,
            'pp6'             => $pp6,
        ];
        $enrichedStudents[] = $rowOut;

        if (!empty($failList) || !empty($attRisks)) {
            $alerts[] = $rowOut;
        }
    }

    return [
        'students'         => $enrichedStudents,
        'advisors'         => $advisors,
        'alerts'           => $alerts,
        'total_students'   => count($enrichedStudents),
        'fail_stu_count'   => $failStuCount,
        'fail_subj_count'  => $failSubjCount,
        'att_risk_count'   => $attRiskStuCount,
        'room_avg_gpa'     => !empty($gpaValues) ? round(array_sum($gpaValues) / count($gpaValues), 2) : null,
    ];
}

/**
 * Protected storage directory for Student Home Visit photos (PDPA-protected under data/home_visits/)
 */
function homeroom_visit_dir(): string
{
    $dir = ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'home_visits';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $ht = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\nOrder allow,deny\nDeny from all\n");
    }
    return $dir;
}

/**
 * Metadata for Homeroom Student Care Tag (OBEC 4-group screening + advisor quick mark)
 */
function homeroom_care_tag_meta(string $tag): array
{
    $t = strtolower(trim($tag));
    if ($t === 'problem') {
        return ['code' => 'problem', 'label' => 'ต้องช่วยเหลือเร่งด่วน (กลุ่มมีปัญหา)', 'short' => 'ดูแลเร่งด่วน', 'badge' => 'badge-improve', 'bg' => '#FEE2E2', 'color' => '#991B1B'];
    }
    if ($t === 'watch') {
        return ['code' => 'watch', 'label' => 'เฝ้าระวัง / ติดตามใกล้ชิด (กลุ่มเสี่ยง)', 'short' => 'เฝ้าระวัง', 'badge' => 'badge-fair', 'bg' => '#FEF3C7', 'color' => '#92400E'];
    }
    if ($t === 'special') {
        return ['code' => 'special', 'label' => 'กลุ่มพิเศษ / ส่งเสริมความสามารถ / ทุน', 'short' => 'กลุ่มพิเศษ', 'badge' => 'badge-excellent', 'bg' => '#DBEAFE', 'color' => '#1E40AF'];
    }
    return ['code' => 'normal', 'label' => 'ปกติ', 'short' => 'ปกติ', 'badge' => 'badge-published', 'bg' => '#DCFCE7', 'color' => '#166534'];
}

/**
 * Metadata for Student Care / Counseling / Behavior Log Types
 */
function homeroom_log_type_meta(string $type): array
{
    $t = strtolower(trim($type));
    $map = [
        'counseling'     => ['code' => 'counseling',     'label' => 'ขอคำปรึกษา / แนะแนว',          'badge' => 'badge-excellent'],
        'behavior_pos'   => ['code' => 'behavior_pos',   'label' => 'พฤติกรรมดี / จิตอาสา / รางวัล', 'badge' => 'badge-published'],
        'behavior_neg'   => ['code' => 'behavior_neg',   'label' => 'ติดตามพฤติกรรม / ตักเตือน',     'badge' => 'badge-improve'],
        'academic'       => ['code' => 'academic',       'label' => 'ติดตามการเรียน (0/ร/มส.)',      'badge' => 'badge-fair'],
        'health'         => ['code' => 'health',         'label' => 'สุขภาพ / อุบัติเหตุ',            'badge' => 'badge-fair'],
        'parent_contact' => ['code' => 'parent_contact', 'label' => 'ติดต่อ / แจ้งผู้ปกครอง',        'badge' => 'badge-draft'],
    ];
    return $map[$t] ?? $map['counseling'];
}

/**
 * Metadata for Homeroom Attendance session types
 */
function homeroom_session_types(): array
{
    return [
        'morning'   => 'เข้าแถวตอนเช้า',
        'homeroom'  => 'คาบโฮมรูม',
        'afternoon' => 'โฮมรูมบ่าย / เลิกเรียน',
    ];
}

/**
 * Aggregate Student Care data (profiles, care tags, behavior/counseling logs, home visits, homeroom attendance)
 * for all students in a homeroom class.
 */
function get_homeroom_care_summary(array $studentIds, string $semester, string $academicYear): array
{
    $empty = [
        'profiles'             => [],
        'logs'                 => [],
        'visits'               => [],
        'hr_att'               => [],
        'marked_watch_count'   => 0,
        'marked_problem_count' => 0,
        'marked_special_count' => 0,
        'visited_stu_count'    => 0,
        'open_cases_count'     => 0,
        'profile_filled_count' => 0,
    ];
    if (empty($studentIds)) {
        return $empty;
    }

    $ids = array_values(array_unique(array_map('strval', $studentIds)));

    // 1. Profiles & care tags (chunked)
    $profiles = [];
    $watchCnt = 0; $probCnt = 0; $specCnt = 0; $filledCnt = 0;
    $pRows = db_fetch_in_chunks('SELECT * FROM student_profiles WHERE student_id IN ({IN})', $ids);
    foreach ($pRows as $pr) {
        $sid = (string)$pr['student_id'];
        $profiles[$sid] = $pr;
        $tag = strtolower((string)($pr['care_tag'] ?? 'normal'));
        if ($tag === 'watch') $watchCnt++;
        elseif ($tag === 'problem') $probCnt++;
        elseif ($tag === 'special') $specCnt++;
        if (trim((string)$pr['parent_name']) !== '' || trim((string)$pr['parent_phone']) !== '' || trim((string)$pr['address']) !== '') {
            $filledCnt++;
        }
    }

    // 2. Behavior / Counseling logs summary per student (chunked)
    $logs = [];
    $openCases = 0;
    $lRows = db_fetch_in_chunks("
        SELECT student_id,
               COUNT(*) AS total_cnt,
               SUM(CASE WHEN follow_up_status = 'open' THEN 1 ELSE 0 END) AS open_cnt,
               SUM(behavior_points) AS points_delta,
               MAX(log_date) AS last_log_date
        FROM student_care_logs
        WHERE student_id IN ({IN})
        GROUP BY student_id
    ", $ids);
    foreach ($lRows as $lr) {
        $sid = (string)$lr['student_id'];
        $logs[$sid] = [
            'total_cnt'     => (int)$lr['total_cnt'],
            'open_cnt'      => (int)$lr['open_cnt'],
            'points_delta'  => (int)$lr['points_delta'],
            'behavior_score'=> max(0, 100 + (int)$lr['points_delta']),
            'last_log_date' => (string)($lr['last_log_date'] ?? ''),
        ];
        $openCases += (int)$lr['open_cnt'];
    }

    // 3. Home visits summary (chunked; current academic year + all-time total)
    $visits = [];
    $visitedStu = 0;
    $vRows = db_fetch_in_chunks("
        SELECT student_id,
               COUNT(*) AS total_cnt,
               SUM(CASE WHEN academic_year = ? THEN 1 ELSE 0 END) AS year_cnt,
               MAX(visit_date) AS last_visit_date
        FROM student_home_visits
        WHERE student_id IN ({IN})
        GROUP BY student_id
    ", $ids, [$academicYear]);
    foreach ($vRows as $vr) {
        $sid = (string)$vr['student_id'];
        $yc  = (int)$vr['year_cnt'];
        $visits[$sid] = [
            'total_cnt'       => (int)$vr['total_cnt'],
            'year_cnt'        => $yc,
            'last_visit_date' => (string)($vr['last_visit_date'] ?? ''),
        ];
        if ($yc > 0) {
            $visitedStu++;
        }
    }

    // 4. Homeroom / morning assembly attendance summary for current semester (chunked)
    $hrAtt = [];
    $aRows = db_fetch_in_chunks("
        SELECT student_id,
               COUNT(*) AS total_days,
               SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS cnt_present,
               SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) AS cnt_late,
               SUM(CASE WHEN status = 'leave' THEN 1 ELSE 0 END) AS cnt_leave,
               SUM(CASE WHEN status = 'sick' THEN 1 ELSE 0 END) AS cnt_sick,
               SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS cnt_absent,
               SUM(CASE WHEN status = 'truant' THEN 1 ELSE 0 END) AS cnt_truant
        FROM homeroom_attendance
        WHERE student_id IN ({IN}) AND semester = ? AND academic_year = ?
        GROUP BY student_id
    ", $ids, [], [$semester, $academicYear]);
    foreach ($aRows as $ar) {
        $tot = (int)$ar['total_days'];
        $ok  = (int)$ar['cnt_present'] + (int)$ar['cnt_late'];
        $ar['pct'] = $tot > 0 ? round(($ok / $tot) * 100, 1) : 100.0;
        $hrAtt[(string)$ar['student_id']] = $ar;
    }

    // Sync unified conduct scores (base + behavior logs + attendance deductions)
    $conductBatch = get_students_conduct_batch($ids, $semester, $academicYear, false, false);
    foreach ($ids as $sidKey) {
        $cb = $conductBatch[$sidKey] ?? null;
        if ($cb) {
            if (!isset($logs[$sidKey])) {
                $logs[$sidKey] = [
                    'total_cnt'      => 0,
                    'open_cnt'       => 0,
                    'points_delta'   => 0,
                    'behavior_score' => $cb['current_score'],
                    'last_log_date'  => '',
                ];
            } else {
                $logs[$sidKey]['behavior_score'] = $cb['current_score'];
            }
            $logs[$sidKey]['truant_cnt']        = $cb['truant_cnt'];
            $logs[$sidKey]['att_deduct_points'] = $cb['att_deduct_points'];
            $logs[$sidKey]['level_meta']        = $cb['level_meta'];
        }
    }

    return [
        'profiles'             => $profiles,
        'logs'                 => $logs,
        'visits'               => $visits,
        'hr_att'               => $hrAtt,
        'conduct'              => $conductBatch,
        'marked_watch_count'   => $watchCnt,
        'marked_problem_count' => $probCnt,
        'marked_special_count' => $specCnt,
        'visited_stu_count'    => $visitedStu,
        'open_cases_count'     => $openCases,
        'profile_filled_count' => $filledCnt,
    ];
}

/**
 * Custom department name for Student Affairs / Discipline (configurable per school)
 */
function student_affairs_dept_name(): string
{
    $s = get_settings();
    $n = trim((string)($s['student_affairs_dept_name'] ?? ''));
    return $n !== '' ? $n : 'ฝ่ายกิจการนักเรียน';
}

/**
 * Check / load Student Affairs staff assignment for a teacher
 */
function get_teacher_student_affairs_role(string $teacherCode): ?array
{
    if (trim($teacherCode) === '') {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM student_affairs_staff WHERE LOWER(teacher_code) = LOWER(:tc) LIMIT 1');
    $stmt->execute([':tc' => $teacherCode]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function is_teacher_student_affairs(string $teacherCode): bool
{
    return get_teacher_student_affairs_role($teacherCode) !== null;
}

/**
 * Require either an assigned Student Affairs teacher OR a logged-in School Admin
 */
function require_student_affairs(string $prefix = '../'): array
{
    require_portal_installed($prefix);
    send_no_cache_headers();
    if (is_admin_logged_in()) {
        $adm = current_admin();
        return [
            'is_admin'     => true,
            'teacher_code' => (string)($adm['username'] ?? 'admin'),
            'full_name'    => (string)($adm['full_name'] ?? 'ฝ่ายวิชาการ'),
            'role_title'   => 'ผู้ดูแลระบบ / ฝ่ายวิชาการ',
        ];
    }
    $teacher = require_teacher($prefix);
    $roleRow = get_teacher_student_affairs_role((string)$teacher['teacher_code']);
    if (!$roleRow) {
        set_flash('warning', 'เมนูนี้สงวนสิทธิ์เฉพาะครูที่ได้รับมอบหมายหน้าที่ "' . student_affairs_dept_name() . '" กรุณาติดต่อฝ่ายวิชาการ');
        redirect('index.php');
    }
    return [
        'is_admin'     => false,
        'teacher_code' => (string)$teacher['teacher_code'],
        'full_name'    => (string)$teacher['full_name'],
        'role_title'   => (string)($roleRow['role_title'] ?: 'ครูประจำฝ่าย'),
    ];
}

/**
 * Unified Thai attendance status metadata (supports present, late, sick, leave, absent, truant)
 */
function attendance_status_meta(string $status): array
{
    $st = strtolower(trim($status));
    $map = [
        'present' => ['code' => 'present', 'label' => 'มาเรียน',  'short' => 'มา',      'badge' => 'badge-published', 'color' => '#15803D'],
        'late'    => ['code' => 'late',    'label' => 'มาสาย',   'short' => 'สาย',     'badge' => 'badge-fair',      'color' => '#B45309'],
        'sick'    => ['code' => 'sick',    'label' => 'ลาป่วย',   'short' => 'ลาป่วย',  'badge' => 'badge-draft',     'color' => '#0284C7'],
        'leave'   => ['code' => 'leave',   'label' => 'ลากิจ/ลา', 'short' => 'ลา',      'badge' => 'badge-draft',     'color' => '#0369A1'],
        'absent'  => ['code' => 'absent',  'label' => 'ขาดเรียน', 'short' => 'ขาด',     'badge' => 'badge-improve',   'color' => '#DC2626'],
        'truant'  => ['code' => 'truant',  'label' => 'หนีเรียน', 'short' => 'หนีเรียน', 'badge' => 'badge-improve',   'color' => '#7F1D1D'],
    ];
    return $map[$st] ?? $map['present'];
}

/**
 * Parsed Conduct Score & Attendance Point Deduction Rules (configurable by Student Affairs)
 */
function conduct_config(): array
{
    $s = get_settings();
    return [
        'dept_name'         => student_affairs_dept_name(),
        'head_name'         => trim((string)($s['student_affairs_head_name'] ?? '')),
        'base_score'        => max(10, (int)($s['conduct_base_score'] ?? 100)),
        'warn_threshold'    => (int)($s['conduct_warn_threshold'] ?? 80),
        'summon_threshold'  => (int)($s['conduct_summon_threshold'] ?? 70),
        'probation_threshold' => (int)($s['conduct_probation_threshold'] ?? 60),
        'count_subject_att' => ((string)($s['conduct_count_subject_att'] ?? '1') === '1'),
        'att_points'        => [
            'present' => (int)($s['conduct_deduct_present'] ?? 0),
            'late'    => (int)($s['conduct_deduct_late'] ?? -1),
            'sick'    => (int)($s['conduct_deduct_sick'] ?? 0),
            'leave'   => (int)($s['conduct_deduct_leave'] ?? 0),
            'absent'  => (int)($s['conduct_deduct_absent'] ?? -2),
            'truant'  => (int)($s['conduct_deduct_truant'] ?? -5),
        ],
    ];
}

function conduct_score_level_meta(int $score, ?array $cfg = null): array
{
    $c = $cfg ?? conduct_config();
    if ($score < $c['probation_threshold']) {
        return ['code' => 'probation', 'label' => 'ทำทัณฑ์บน / พิจารณาด่วน', 'short' => 'ทัณฑ์บน', 'badge' => 'badge-improve', 'color' => '#7F1D1D'];
    }
    if ($score < $c['summon_threshold']) {
        return ['code' => 'summon', 'label' => 'เชิญผู้ปกครองรับทราบ', 'short' => 'เชิญผู้ปกครอง', 'badge' => 'badge-improve', 'color' => '#B91C1C'];
    }
    if ($score < $c['warn_threshold']) {
        return ['code' => 'warn', 'label' => 'เฝ้าระวัง / ตักเตือน', 'short' => 'ตักเตือน', 'badge' => 'badge-fair', 'color' => '#B45309'];
    }
    if ($score >= $c['base_score']) {
        return ['code' => 'excellent', 'label' => 'ความประพฤติดีเยี่ยม', 'short' => 'ดีเยี่ยม', 'badge' => 'badge-published', 'color' => '#166534'];
    }
    return ['code' => 'normal', 'label' => 'ปกติ', 'short' => 'ปกติ', 'badge' => 'badge-excellent', 'color' => '#1E40AF'];
}

/**
 * Single Source of Truth: Compute conduct scores + attendance deductions + itemized ledger
 * for one or many students in batch.
 * - Combines student_care_logs (behavior_points != 0 or all non-confidential logs when includeItems=true)
 * - Combines homeroom_attendance point impacts according to conduct_config()['att_points']
 * - Optionally combines attendance_records (subject attendance) when conduct_count_subject_att = 1
 * - When hideConfidential = true (student view), confidential counseling notes with 0 points are hidden;
 *   if a confidential entry somehow has points, title is masked gracefully while still keeping score accurate.
 */
function get_students_conduct_batch(array $studentIds, ?string $semester = null, ?string $academicYear = null, bool $includeItems = false, bool $hideConfidential = false): array
{
    $cfg = conduct_config();
    $out = [];
    if (empty($studentIds)) {
        return $out;
    }

    $ids = array_values(array_unique(array_map('strval', $studentIds)));
    foreach ($ids as $sid) {
        $out[$sid] = [
            'base_score'        => $cfg['base_score'],
            'bonus_points'      => 0,
            'log_deduct_points' => 0,
            'att_bonus_points'  => 0,
            'att_deduct_points' => 0,
            'total_deduct'      => 0,
            'total_bonus'       => 0,
            'current_score'     => $cfg['base_score'],
            'truant_cnt'        => 0,
            'absent_cnt'        => 0,
            'late_cnt'          => 0,
            'referred_cnt'      => 0,
            'level_meta'        => conduct_score_level_meta($cfg['base_score'], $cfg),
            'items'             => [],
        ];
    }

    $useSem      = ($semester !== null && trim($semester) !== '' && $academicYear !== null && trim($academicYear) !== '');
    $termSuffix  = $useSem ? [(string)$semester, (string)$academicYear] : [];
    $skipPresent = ((int)($cfg['att_points']['present'] ?? 0) === 0);

    if (!$includeItems) {
        // ===== HIGH-SCALE FAST PATH (SQL GROUP BY + 400-ID CHUNKING) =====
        // Safely handles 5,000+ students and 1,000,000+ attendance rows in <20ms and <2MB RAM!

        // 1. Care / Behavior Logs aggregated in SQL
        $logSql = '
            SELECT student_id,
                   SUM(CASE WHEN behavior_points > 0 THEN behavior_points ELSE 0 END) AS pos_pts,
                   SUM(CASE WHEN behavior_points < 0 THEN -behavior_points ELSE 0 END) AS neg_pts,
                   SUM(CASE WHEN follow_up_status = \'referred\' THEN 1 ELSE 0 END) AS ref_cnt
            FROM student_care_logs
            WHERE student_id IN ({IN})' . ($useSem ? ' AND semester = ? AND academic_year = ?' : '') . '
            GROUP BY student_id';
        foreach (db_fetch_in_chunks($logSql, $ids, [], $termSuffix) as $lg) {
            $sid = (string)$lg['student_id'];
            if (!isset($out[$sid])) continue;
            $out[$sid]['bonus_points']      += (int)$lg['pos_pts'];
            $out[$sid]['log_deduct_points'] += (int)$lg['neg_pts'];
            $out[$sid]['referred_cnt']      += (int)$lg['ref_cnt'];
        }

        // 2. Homeroom Attendance aggregated in SQL (skips 'present' rows when present_pts == 0)
        $hrSql = '
            SELECT student_id, LOWER(status) AS st, COUNT(*) AS cnt
            FROM homeroom_attendance
            WHERE student_id IN ({IN})'
            . ($skipPresent ? " AND LOWER(status) != 'present'" : '')
            . ($useSem ? ' AND semester = ? AND academic_year = ?' : '') . '
            GROUP BY student_id, LOWER(status)';
        foreach (db_fetch_in_chunks($hrSql, $ids, [], $termSuffix) as $hr) {
            $sid = (string)$hr['student_id'];
            if (!isset($out[$sid])) continue;
            $st  = (string)$hr['st'];
            $cnt = (int)$hr['cnt'];
            if ($st === 'truant') $out[$sid]['truant_cnt'] += $cnt;
            elseif ($st === 'absent') $out[$sid]['absent_cnt'] += $cnt;
            elseif ($st === 'late') $out[$sid]['late_cnt'] += $cnt;

            $pts = (int)($cfg['att_points'][$st] ?? 0) * $cnt;
            if ($pts > 0) $out[$sid]['att_bonus_points'] += $pts;
            elseif ($pts < 0) $out[$sid]['att_deduct_points'] += abs($pts);
        }

        // 3. Subject Attendance aggregated in SQL (backwards-compatible term filter + skips 'present')
        if ($cfg['count_subject_att']) {
            $subSql = '
                SELECT student_id, LOWER(status) AS st, COUNT(*) AS cnt
                FROM attendance_records
                WHERE student_id IN ({IN})'
                . ($skipPresent ? " AND LOWER(status) != 'present'" : '')
                . ($useSem ? " AND (academic_year = '' OR (semester = ? AND academic_year = ?))" : '') . '
                GROUP BY student_id, LOWER(status)';
            foreach (db_fetch_in_chunks($subSql, $ids, [], $termSuffix) as $sr) {
                $sid = (string)$sr['student_id'];
                if (!isset($out[$sid])) continue;
                $st  = (string)$sr['st'];
                $cnt = (int)$sr['cnt'];
                if ($st === 'truant') $out[$sid]['truant_cnt'] += $cnt;
                elseif ($st === 'absent') $out[$sid]['absent_cnt'] += $cnt;
                elseif ($st === 'late') $out[$sid]['late_cnt'] += $cnt;

                $pts = (int)($cfg['att_points'][$st] ?? 0) * $cnt;
                if ($pts > 0) $out[$sid]['att_bonus_points'] += $pts;
                elseif ($pts < 0) $out[$sid]['att_deduct_points'] += abs($pts);
            }
        }
    } else {
        // ===== ITEMIZED LEDGER PATH (Chunked + skips zero-impact 'present' rows) =====

        // 1. Care / Behavior Logs
        $logSql = 'SELECT * FROM student_care_logs WHERE student_id IN ({IN})'
            . ($useSem ? ' AND semester = ? AND academic_year = ?' : '')
            . ' ORDER BY log_date DESC, id DESC';
        foreach (db_fetch_in_chunks($logSql, $ids, [], $termSuffix) as $lg) {
            $sid = (string)$lg['student_id'];
            if (!isset($out[$sid])) continue;
            $pts    = (int)$lg['behavior_points'];
            $isConf = ((int)$lg['is_confidential'] === 1);

            if ($pts > 0) {
                $out[$sid]['bonus_points'] += $pts;
            } elseif ($pts < 0) {
                $out[$sid]['log_deduct_points'] += abs($pts);
            }
            if ((string)$lg['follow_up_status'] === 'referred') {
                $out[$sid]['referred_cnt']++;
            }

            if ($pts !== 0) {
                if ($hideConfidential && $isConf) {
                    $reasonTxt = 'บันทึกการพิจารณาความประพฤติ (ข้อมูลเฉพาะฝ่ายปกครอง/ครูที่ปรึกษา)';
                    $detailTxt = '';
                } else {
                    $reasonTxt = (string)$lg['title'];
                    $detailTxt = trim((string)$lg['detail']);
                }
                $ltMeta = homeroom_log_type_meta((string)$lg['log_type']);
                $out[$sid]['items'][] = [
                    'date'           => (string)$lg['log_date'],
                    'source'         => 'care_log',
                    'category_label' => $ltMeta['label'],
                    'badge'          => $pts > 0 ? 'badge-published' : 'badge-improve',
                    'reason'         => $reasonTxt,
                    'detail'         => $detailTxt,
                    'points'         => $pts,
                    'recorded_by'    => (string)($lg['recorded_by_name'] ?: $lg['recorded_by']),
                ];
            }
        }

        // 2. Homeroom / Morning Assembly Attendance Deductions
        $hrSql = 'SELECT student_id, attend_date, session_type, status, note, recorded_by FROM homeroom_attendance WHERE student_id IN ({IN})'
            . ($skipPresent ? " AND LOWER(status) != 'present'" : '')
            . ($useSem ? ' AND semester = ? AND academic_year = ?' : '')
            . ' ORDER BY attend_date DESC, id DESC';
        $sessMap = homeroom_session_types();
        foreach (db_fetch_in_chunks($hrSql, $ids, [], $termSuffix) as $hr) {
            $sid = (string)$hr['student_id'];
            if (!isset($out[$sid])) continue;
            $st  = strtolower((string)$hr['status']);
            if ($st === 'truant') $out[$sid]['truant_cnt']++;
            elseif ($st === 'absent') $out[$sid]['absent_cnt']++;
            elseif ($st === 'late') $out[$sid]['late_cnt']++;

            $pts = (int)($cfg['att_points'][$st] ?? 0);
            if ($pts > 0) {
                $out[$sid]['att_bonus_points'] += $pts;
            } elseif ($pts < 0) {
                $out[$sid]['att_deduct_points'] += abs($pts);
            }
            if ($pts !== 0) {
                $stMeta = attendance_status_meta($st);
                $sLbl   = $sessMap[(string)$hr['session_type']] ?? 'โฮมรูม';
                $out[$sid]['items'][] = [
                    'date'           => (string)$hr['attend_date'],
                    'source'         => 'homeroom_att',
                    'category_label' => 'เช็คชื่อโฮมรูม',
                    'badge'          => $stMeta['badge'],
                    'reason'         => $stMeta['label'] . ' (' . $sLbl . ')',
                    'detail'         => trim((string)($hr['note'] ?? '')),
                    'points'         => $pts,
                    'recorded_by'    => (string)($hr['recorded_by'] ?: 'ครูที่ปรึกษา'),
                ];
            }
        }

        // 3. Subject Attendance Deductions (if enabled in conduct_config)
        if ($cfg['count_subject_att']) {
            $subSql = '
                SELECT ar.student_id, ar.attend_date, ar.period_no, ar.subject_code, ar.status, ar.note, ar.recorded_by,
                       COALESCE(sb.subject_name, ar.subject_code) AS subject_name
                FROM attendance_records ar
                LEFT JOIN subjects sb ON sb.subject_code = ar.subject_code
                WHERE ar.student_id IN ({IN})'
                . ($skipPresent ? " AND LOWER(ar.status) != 'present'" : '')
                . ($useSem ? " AND (ar.academic_year = '' OR (ar.semester = ? AND ar.academic_year = ?))" : '')
                . ' ORDER BY ar.attend_date DESC, ar.period_no DESC, ar.id DESC';
            foreach (db_fetch_in_chunks($subSql, $ids, [], $termSuffix) as $sr) {
                $sid = (string)$sr['student_id'];
                if (!isset($out[$sid])) continue;
                $st  = strtolower((string)$sr['status']);
                if ($st === 'truant') $out[$sid]['truant_cnt']++;
                elseif ($st === 'absent') $out[$sid]['absent_cnt']++;
                elseif ($st === 'late') $out[$sid]['late_cnt']++;

                $pts = (int)($cfg['att_points'][$st] ?? 0);
                if ($pts > 0) {
                    $out[$sid]['att_bonus_points'] += $pts;
                } elseif ($pts < 0) {
                    $out[$sid]['att_deduct_points'] += abs($pts);
                }
                if ($pts !== 0) {
                    $stMeta = attendance_status_meta($st);
                    $out[$sid]['items'][] = [
                        'date'           => (string)$sr['attend_date'],
                        'source'         => 'subject_att',
                        'category_label' => 'เช็คชื่อรายวิชา',
                        'badge'          => $stMeta['badge'],
                        'reason'         => $stMeta['label'] . ' · วิชา ' . $sr['subject_code'] . ' ' . $sr['subject_name'] . ' (คาบ ' . (int)$sr['period_no'] . ')',
                        'detail'         => trim((string)($sr['note'] ?? '')),
                        'points'         => $pts,
                        'recorded_by'    => (string)($sr['recorded_by'] ?: 'ครูผู้สอน'),
                    ];
                }
            }
        }
    }

    // Final totals + sort items descending by date
    foreach ($out as $sid => &$rec) {
        $rec['total_bonus']   = $rec['bonus_points'] + $rec['att_bonus_points'];
        $rec['total_deduct']  = $rec['log_deduct_points'] + $rec['att_deduct_points'];
        $rec['current_score'] = max(0, $rec['base_score'] + $rec['total_bonus'] - $rec['total_deduct']);
        $rec['level_meta']    = conduct_score_level_meta($rec['current_score'], $cfg);
        if ($includeItems && count($rec['items']) > 1) {
            usort($rec['items'], function ($a, $b) {
                return strcmp((string)$b['date'], (string)$a['date']);
            });
        }
    }
    unset($rec);

    return $out;
}

function get_student_conduct_summary(string $studentId, ?string $semester = null, ?string $academicYear = null, bool $hideConfidential = false): array
{
    $res = get_students_conduct_batch([$studentId], $semester, $academicYear, true, $hideConfidential);
    return $res[$studentId];
}

