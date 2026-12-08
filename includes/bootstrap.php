<?php
/**
 * StudentTest Web Portal - Core Bootstrap
 * Compatible with PHP 7.4 - 8.4 (Zero external dependencies)
 */

declare(strict_types=1);

if (!defined('ST_ROOT')) {
    define('ST_ROOT', dirname(__DIR__));
}

date_default_timezone_set('Asia/Bangkok');

// Harden session cookies before starting session
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    session_name('STPORTALSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/layout.php';

/**
 * HTML-escape helper (XSS protection)
 */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Check if string starts with prefix (PHP 7.4 compatible)
 */
function str_starts_with_compat(string $haystack, string $needle): bool
{
    if ($needle === '') {
        return true;
    }
    return strncmp($haystack, $needle, strlen($needle)) === 0;
}

/**
 * Sanitize hex color code (#RRGGBB)
 */
function sanitize_hex_color(string $color, string $fallback = '#1B3B6F'): string
{
    $color = trim($color);
    if (preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
        return strtoupper($color);
    }
    return $fallback;
}

/**
 * Convert #RRGGBB to "R, G, B" string for CSS rgba()
 */
function hex_to_rgb(string $hex): string
{
    $hex = ltrim(sanitize_hex_color($hex), '#');
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
    return "{$r}, {$g}, {$b}";
}

/**
 * Darken or lighten hex color by percentage (-100 to 100)
 */
function adjust_hex_brightness(string $hex, int $percent): string
{
    $hex = ltrim(sanitize_hex_color($hex), '#');
    $r = max(0, min(255, (int)round(hexdec(substr($hex, 0, 2)) * (100 + $percent) / 100)));
    $g = max(0, min(255, (int)round(hexdec(substr($hex, 2, 2)) * (100 + $percent) / 100)));
    $b = max(0, min(255, (int)round(hexdec(substr($hex, 4, 2)) * (100 + $percent) / 100)));
    return sprintf('#%02X%02X%02X', $r, $g, $b);
}

/**
 * CSRF Token Helpers
 */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $submitted = isset($_POST['_csrf']) ? (string)$_POST['_csrf'] : '';
    $expected  = isset($_SESSION['_csrf_token']) ? (string)$_SESSION['_csrf_token'] : '';
    return $submitted !== '' && $expected !== '' && hash_equals($expected, $submitted);
}

/**
 * Flash Message Helpers
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['_flash'])) {
        return null;
    }
    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return $flash;
}

/**
 * Redirect helper
 */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/**
 * Format SQLite datetime string to readable Thai format
 */
function format_thai_datetime(?string $dt): string
{
    if (empty($dt)) {
        return '-';
    }
    $ts = strtotime($dt);
    if ($ts === false) {
        return $dt;
    }
    $months = [
        1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
        5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
        9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
    ];
    $d = (int)date('j', $ts);
    $m = $months[(int)date('n', $ts)];
    $y = (int)date('Y', $ts) + 543;
    $t = date('H:i', $ts);
    return "{$d} {$m} {$y} เวลา {$t} น.";
}

/**
 * Format SQLite datetime string to formal Thai date & time with seconds (for official reports)
 */
function format_thai_datetime_full(?string $dt): string
{
    if (empty($dt)) {
        return '-';
    }
    $ts = strtotime($dt);
    if ($ts === false) {
        return $dt;
    }
    $monthsFull = [
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
        5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
        9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
    ];
    $d = (int)date('j', $ts);
    $m = $monthsFull[(int)date('n', $ts)];
    $y = (int)date('Y', $ts) + 543;
    $t = date('H:i:s', $ts);
    return "{$d} {$m} พ.ศ. {$y} เวลา {$t} น.";
}

/**
 * Format SQLite datetime string to formal Thai date only (e.g. "7 ธันวาคม พ.ศ. 2569")
 */
function format_thai_date_only(?string $dt): string
{
    if (empty($dt)) {
        return '-';
    }
    $ts = strtotime($dt);
    if ($ts === false) {
        return $dt;
    }
    $monthsFull = [
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
        5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
        9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
    ];
    $d = (int)date('j', $ts);
    $m = $monthsFull[(int)date('n', $ts)];
    $y = (int)date('Y', $ts) + 543;
    return "{$d} {$m} พ.ศ. {$y}";
}

/**
 * Detect client IP address safely (supports Cloudflare, reverse proxies, and direct LAN/Localhost)
 */
function get_client_ip(): string
{
    $candidates = [];
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $candidates[] = trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']);
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        foreach (explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']) as $part) {
            $candidates[] = trim($part);
        }
    }
    if (!empty($_SERVER['HTTP_X_REAL_IP'])) {
        $candidates[] = trim((string)$_SERVER['HTTP_X_REAL_IP']);
    }
    if (!empty($_SERVER['REMOTE_ADDR'])) {
        $candidates[] = trim((string)$_SERVER['REMOTE_ADDR']);
    }

    foreach ($candidates as $ip) {
        if ($ip === '::1') {
            return '127.0.0.1';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return '0.0.0.0';
}

/**
 * Summarize browser and OS from User-Agent without leaking verbose fingerprint
 */
function summarize_user_agent(string $ua): string
{
    $browser = 'Web Browser';
    if (stripos($ua, 'Edg/') !== false) {
        $browser = 'Microsoft Edge';
    } elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false) {
        $browser = 'Opera';
    } elseif (stripos($ua, 'Chrome/') !== false) {
        $browser = 'Google Chrome';
    } elseif (stripos($ua, 'Firefox/') !== false) {
        $browser = 'Mozilla Firefox';
    } elseif (stripos($ua, 'Safari/') !== false) {
        $browser = 'Safari';
    }

    $os = 'Unknown OS';
    if (stripos($ua, 'Windows') !== false) {
        $os = 'Windows';
    } elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) {
        $os = 'iOS';
    } elseif (stripos($ua, 'Android') !== false) {
        $os = 'Android';
    } elseif (stripos($ua, 'Mac OS X') !== false || stripos($ua, 'Macintosh') !== false) {
        $os = 'macOS';
    } elseif (stripos($ua, 'Linux') !== false) {
        $os = 'Linux';
    }

    return $browser . ' (' . $os . ')';
}

/**
 * Identify network name / type from IP + optional admin-configured network_labels map
 */
function describe_client_network(string $ip, array $settings): array
{
    $label = '';

    // 1. Check custom school network prefix map (format per line: prefix=Network Name)
    $rawMap = trim((string)($settings['network_labels'] ?? ''));
    if ($rawMap !== '') {
        foreach (preg_split('/\r\n|\r|\n/', $rawMap) as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '=') === false) {
                continue;
            }
            list($prefix, $name) = explode('=', $line, 2);
            $prefix = trim($prefix);
            $name   = trim($name);
            if ($prefix !== '' && $name !== '' && str_starts_with_compat($ip, $prefix)) {
                $label = $name;
                break;
            }
        }
    }

    // 2. Fallback automatic network classification
    if ($label === '') {
        if ($ip === '127.0.0.1' || $ip === '::1' || str_starts_with_compat($ip, '127.')) {
            $label = 'เครือข่ายภายในเครื่อง (Localhost)';
        } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $isPrivate = !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
            if ($isPrivate) {
                $label = 'เครือข่ายภายในสถานศึกษา / องค์กร (LAN Private Network)';
            } else {
                $label = 'เครือข่ายอินเทอร์เน็ตภายนอก (Public Internet)';
            }
        } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $isPrivate6 = !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
            $label = $isPrivate6 ? 'เครือข่ายภายใน (IPv6 Private)' : 'เครือข่ายอินเทอร์เน็ตภายนอก (IPv6 Public)';
        } else {
            $label = 'ไม่ระบุเครือข่าย';
        }
    }

    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');

    return [
        'ip'            => $ip,
        'network_label' => $label,
        'device'        => summarize_user_agent($ua),
        'host'          => $host,
    ];
}

/**
 * Build absolute base URL for verification links & QR codes
 */
function get_portal_base_url(array $settings): string
{
    $custom = trim((string)($settings['portal_public_url'] ?? ''));
    if ($custom !== '') {
        return rtrim($custom, '/');
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host   = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');

    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = rtrim(dirname($scriptName), '/');
    // If called inside /admin/, strip trailing /admin
    if (substr($dir, -6) === '/admin') {
        $dir = substr($dir, 0, -6);
    }
    if ($dir === '.' || $dir === '\\') {
        $dir = '';
    }

    return $scheme . '://' . $host . $dir;
}

/**
 * Compute tamper-proof SHA-256 checksum for an issued official report document
 */
function compute_document_hash(string $docCode, string $printedAt, string $snapshotJson): string
{
    return hash('sha256', 'ST_DOC_V1|' . $docCode . '|' . $printedAt . '|' . $snapshotJson);
}

/**
 * Format numeric score cleanly (remove trailing .00)
 */
function format_score_num(float $val): string
{
    return rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
}

/**
 * Return configured 5 evaluation criteria questions
 */
function get_eval_questions(array $settings): array
{
    $defaults = default_portal_settings();
    $list = [];
    for ($i = 1; $i <= 5; $i++) {
        $key = 'eval_q' . $i;
        $text = trim((string)($settings[$key] ?? ''));
        if ($text === '') {
            $text = $defaults[$key];
        }
        $list[$i] = $text;
    }
    return $list;
}

/**
 * Human-readable quality level for teacher evaluation average (1.00 - 5.00)
 */
function teacher_eval_level(float $avg): array
{
    if ($avg >= 4.50) {
        return ['label' => 'ดีมาก', 'class' => 'badge-excellent'];
    }
    if ($avg >= 3.50) {
        return ['label' => 'ดี', 'class' => 'badge-good'];
    }
    if ($avg >= 2.50) {
        return ['label' => 'ปานกลาง', 'class' => 'badge-fair'];
    }
    if ($avg >= 1.50) {
        return ['label' => 'พอใช้', 'class' => 'badge-pass'];
    }
    return ['label' => 'ควรปรับปรุง', 'class' => 'badge-improve'];
}

/**
 * Standard Thai school class levels list
 */
function standard_class_levels(): array
{
    return [
        'ป.1', 'ป.2', 'ป.3', 'ป.4', 'ป.5', 'ป.6',
        'ม.1', 'ม.2', 'ม.3', 'ม.4', 'ม.5', 'ม.6',
        'ปวช.1', 'ปวช.2', 'ปวช.3', 'ปวส.1', 'ปวส.2',
    ];
}

/**
 * Calculate performance badge from percentage score
 */
function score_evaluation(float $percent): array
{
    if ($percent >= 80.0) {
        return ['label' => 'ดีเยี่ยม', 'class' => 'badge-excellent', 'bar' => 'bar-excellent'];
    }
    if ($percent >= 70.0) {
        return ['label' => 'ดีมาก', 'class' => 'badge-good', 'bar' => 'bar-good'];
    }
    if ($percent >= 60.0) {
        return ['label' => 'ดี', 'class' => 'badge-fair', 'bar' => 'bar-fair'];
    }
    if ($percent >= 50.0) {
        return ['label' => 'ผ่านเกณฑ์', 'class' => 'badge-pass', 'bar' => 'bar-pass'];
    }
    return ['label' => 'ควรพัฒนา', 'class' => 'badge-improve', 'bar' => 'bar-improve'];
}

/**
 * Safe image upload handler (logo, hero banner, login banner)
 */
function handle_image_upload(array $file, string $prefix, int $maxBytes = 4194304): array
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'อัปโหลดไฟล์รูปภาพไม่สำเร็จ (Error Code: ' . (int)$file['error'] . ')'];
    }
    if ($file['size'] > $maxBytes) {
        return ['ok' => false, 'error' => 'ขนาดไฟล์รูปภาพต้องไม่เกิน ' . round($maxBytes / 1048576) . ' MB'];
    }

    $info = @getimagesize($file['tmp_name']);
    if ($info === false) {
        return ['ok' => false, 'error' => 'ไฟล์ที่อัปโหลดไม่ใช่รูปภาพที่ถูกต้อง'];
    }

    $mimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    $mime = $info['mime'] ?? '';
    if (!isset($mimeToExt[$mime])) {
        return ['ok' => false, 'error' => 'รองรับเฉพาะไฟล์รูปภาพ JPG, PNG, WEBP หรือ GIF เท่านั้น'];
    }

    $uploadsDir = ST_ROOT . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($uploadsDir)) {
        @mkdir($uploadsDir, 0755, true);
    }

    $ext = $mimeToExt[$mime];
    $filename = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destPath = $uploadsDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['ok' => false, 'error' => 'ไม่สามารถบันทึกไฟล์ลงโฟลเดอร์ uploads/ ได้ (ตรวจสอบสิทธิ์การเขียนไฟล์)'];
    }

    return ['ok' => true, 'path' => 'uploads/' . $filename];
}

/**
 * Safe UTF-8 string truncation (works with or without mbstring extension)
 */
function truncate_text(string $text, int $maxChars = 16, string $suffix = '...'): string
{
    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($text, 0, $maxChars, $suffix, 'UTF-8');
    }
    if (strlen($text) <= $maxChars) {
        return $text;
    }
    return substr($text, 0, $maxChars) . $suffix;
}

/**
 * Redirect to setup wizard if portal has no admin user yet
 */
function require_portal_installed(string $prefix = ''): void
{
    if (!portal_has_admin()) {
        redirect($prefix . 'setup.php');
    }
}
