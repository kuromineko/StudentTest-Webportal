<?php
/**
 * StudentTest Web Portal - Authentication Helpers
 * Supports PHP password_hash (bcrypt/argon2) AND StudentTest C# PBKDF2-SHA256 hashes
 */

declare(strict_types=1);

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

function require_admin(string $prefix = '../'): void
{
    require_portal_installed($prefix);
    if (!is_admin_logged_in()) {
        set_flash('warning', 'กรุณาเข้าสู่ระบบฝ่ายวิชาการก่อนดำเนินการ');
        redirect($prefix . 'admin_login.php');
    }
}

function login_admin(string $username, string $password): bool
{
    $stmt = db()->prepare('SELECT id, username, password_hash, full_name FROM admins WHERE username = :u LIMIT 1');
    $stmt->execute([':u' => trim($username)]);
    $row = $stmt->fetch();

    if (!$row || !verify_portal_password($password, (string)$row['password_hash'])) {
        return false;
    }

    // Upgrade non-bcrypt hashes automatically
    if (!str_starts_with_compat((string)$row['password_hash'], '$2y$') && !str_starts_with_compat((string)$row['password_hash'], '$argon2')) {
        $upd = db()->prepare('UPDATE admins SET password_hash = :h WHERE id = :id');
        $upd->execute([':h' => hash_portal_password($password), ':id' => (int)$row['id']]);
    }

    session_regenerate_id(true);
    $_SESSION['st_admin_id']       = (int)$row['id'];
    $_SESSION['st_admin_username'] = (string)$row['username'];
    $_SESSION['st_admin_fullname'] = (string)$row['full_name'];
    return true;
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

    $stmt = db()->prepare('SELECT student_id, citizen_hash, citizen_last4_hash, student_name, level, room FROM students WHERE student_id = :id LIMIT 1');
    $stmt->execute([':id' => $studentId]);
    $student = $stmt->fetch();

    if (!$student) {
        return ['ok' => false, 'error' => 'ไม่พบรหัสนักเรียนนี้ในระบบ กรุณาตรวจสอบอีกครั้ง'];
    }

    if ($mode === 'citizen_full') {
        if (strlen($secretDigits) !== 13) {
            return ['ok' => false, 'error' => 'กรุณากรอกเลขประจำตัวประชาชนให้ครบ 13 หลัก'];
        }
        $expectedHash = (string)$student['citizen_hash'];
        $actualHash   = hash_student_citizen_full($studentId, $secretDigits);
        if ($expectedHash === '' || !hash_equals($expectedHash, $actualHash)) {
            return ['ok' => false, 'error' => 'เลขประจำตัวประชาชนไม่ตรงกับข้อมูลในระบบ'];
        }
    } elseif ($mode === 'citizen_last4') {
        if (strlen($secretDigits) !== 4) {
            return ['ok' => false, 'error' => 'กรุณากรอกเลขท้ายบัตรประจำตัวประชาชน 4 หลัก'];
        }
        $expectedHash = (string)$student['citizen_last4_hash'];
        $actualHash   = hash_student_citizen_last4($studentId, $secretDigits);
        if ($expectedHash === '' || !hash_equals($expectedHash, $actualHash)) {
            return ['ok' => false, 'error' => 'เลขท้ายบัตรประชาชน 4 หลักไม่ถูกต้อง'];
        }
    }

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
    $teacher = current_teacher();
    if (!$teacher) {
        unset($_SESSION['st_teacher_code'], $_SESSION['st_teacher_name']);
        set_flash('warning', 'กรุณาเข้าสู่ระบบครูผู้สอนก่อนดำเนินการ');
        redirect($prefix . 'teacher_login.php');
    }
    return $teacher;
}

function login_teacher(string $teacherCode, string $password): array
{
    $code = trim($teacherCode);
    if ($code === '' || $password === '') {
        return ['ok' => false, 'error' => 'กรุณากรอกรหัสประจำตัวครูและรหัสผ่านให้ครบถ้วน'];
    }

    $stmt = db()->prepare('SELECT teacher_code, first_name, last_name, password_hash, is_active FROM teachers WHERE LOWER(teacher_code) = LOWER(:c) LIMIT 1');
    $stmt->execute([':c' => $code]);
    $row = $stmt->fetch();

    if (!$row || !verify_portal_password($password, (string)$row['password_hash'])) {
        return ['ok' => false, 'error' => 'รหัสประจำตัวครูหรือรหัสผ่านไม่ถูกต้อง'];
    }
    if ((int)$row['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'บัญชีครูผู้สอนนี้ถูกระงับการใช้งานชั่วคราว กรุณาติดต่อฝ่ายวิชาการ'];
    }

    // Upgrade non-bcrypt hashes automatically
    if (!str_starts_with_compat((string)$row['password_hash'], '$2y$') && !str_starts_with_compat((string)$row['password_hash'], '$argon2')) {
        $upd = db()->prepare('UPDATE teachers SET password_hash = :h WHERE teacher_code = :c');
        $upd->execute([':h' => hash_portal_password($password), ':c' => (string)$row['teacher_code']]);
    }

    $fullName = trim((string)$row['first_name'] . ' ' . (string)$row['last_name']);
    session_regenerate_id(true);
    $_SESSION['st_teacher_code'] = (string)$row['teacher_code'];
    $_SESSION['st_teacher_name'] = $fullName;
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

