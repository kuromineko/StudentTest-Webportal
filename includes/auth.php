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

