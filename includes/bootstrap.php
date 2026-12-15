<?php
/**
 * StudentTest Web Portal - Core Bootstrap
 * Compatible with PHP 7.4 - 8.4 (Zero external dependencies)
 */

declare(strict_types=1);

if (!defined('ST_ROOT')) {
    define('ST_ROOT', dirname(__DIR__));
}
if (!defined('ST_PORTAL_VERSION')) {
    define('ST_PORTAL_VERSION', '2.12.0');
}
if (!defined('ST_GITHUB_REPO')) {
    define('ST_GITHUB_REPO', 'kuromineko/StudentTest-Webportal');
}

date_default_timezone_set('Asia/Bangkok');

// Detect HTTPS once (supports direct TLS and reverse proxies)
$stIsHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

// Send baseline HTTP security headers (defense-in-depth for Apache, Nginx, IIS & PHP-FPM)
if (!headers_sent()) {
    @header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), payment=(), camera=(self)');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' data: https://fonts.gstatic.com; script-src 'self' 'unsafe-inline'; connect-src 'self'; media-src 'self' blob:; frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
    if ($stIsHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// Harden session cookies before starting session
if (session_status() === PHP_SESSION_NONE) {
    session_name('STPORTALSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $stIsHttps,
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
 * Check if server rewrite engine enabled extensionless Clean URLs (no .php in browser URL)
 */
function clean_urls_enabled(): bool
{
    $flag = $_SERVER['ST_CLEAN_URLS']
        ?? $_SERVER['REDIRECT_ST_CLEAN_URLS']
        ?? getenv('ST_CLEAN_URLS')
        ?: '';
    return ((string)$flag === '1');
}

/**
 * Convert an internal relative/local PHP URL to an extensionless Clean URL when enabled
 */
function portal_url(string $url): string
{
    if (!clean_urls_enabled() || $url === '') {
        return $url;
    }
    // Leave external URLs (different host), mailto, tel, javascript, data, and hash-only anchors untouched
    if (preg_match('/^(?:mailto:|tel:|javascript:|data:|#)/i', $url)) {
        return $url;
    }
    if (preg_match('/^https?:\/\//i', $url)) {
        $reqHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        $urlHost = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
        if ($reqHost === '' || $urlHost !== $reqHost) {
            return $url;
        }
    }

    $hashPos = strpos($url, '#');
    $frag    = '';
    if ($hashPos !== false) {
        $frag = substr($url, $hashPos);
        $url  = substr($url, 0, $hashPos);
    }

    $qPos  = strpos($url, '?');
    $query = '';
    if ($qPos !== false) {
        $query = substr($url, $qPos);
        $url   = substr($url, 0, $qPos);
    }

    if (preg_match('/(^|\/)index\.php$/i', $url)) {
        $url = (string)preg_replace('/(^|\/)index\.php$/i', '$1', $url);
        if ($url === '') {
            $url = './';
        }
    } elseif (preg_match('/\.php$/i', $url)) {
        $url = (string)preg_replace('/\.php$/i', '', $url);
    }

    return $url . $query . $frag;
}

/**
 * Output-buffer filter: strips .php from HTML href/action/src local links automatically when Clean URLs are active
 */
function st_clean_urls_output_buffer(string $buffer): string
{
    // Never touch non-HTML responses (JSON, images, CSV, XLSX binary downloads)
    foreach (headers_list() as $h) {
        if (stripos($h, 'Content-Type:') === 0 && stripos($h, 'text/html') === false) {
            return $buffer;
        }
    }

    return (string)preg_replace_callback(
        '/\b(href|action|src)=("|\')([^"\']*?\.php(?:[?#][^"\']*)?)\2/i',
        function (array $m): string {
            return $m[1] . '=' . $m[2] . portal_url($m[3]) . $m[2];
        },
        $buffer
    );
}

if (clean_urls_enabled() && PHP_SAPI !== 'cli') {
    ob_start('st_clean_urls_output_buffer');
}

/**
 * Prevent browser/proxy caching on authenticated pages (protects shared school lab computers)
 */
function send_no_cache_headers(): void
{
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}

/**
 * Render clean stealth 404 Not Found page (does not leak whether a protected path exists)
 */
function render_stealth_404(): void
{
    http_response_code(404);
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
    }
    $homeHref = './';
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (preg_match('#/(admin|teacher)/[^/]+$#', $script)) {
        $homeHref = '../';
    }
    ?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - ไม่พบหน้าที่ต้องการ</title>
    <style>
        body { margin:0; font-family:'Sarabun', Tahoma, sans-serif; background:#F1F5F9; color:#1E293B; display:flex; align-items:center; justify-content:center; min-height:100vh; padding:20px; }
        .err-card { max-width:440px; width:100%; background:#FFFFFF; border:1px solid #CBD5E1; border-radius:12px; padding:34px 28px; text-align:center; box-shadow:0 10px 28px rgba(15,23,42,0.08); }
        .err-code { font-size:52px; font-weight:700; color:#1B3B6F; line-height:1; margin-bottom:10px; }
        .err-title { font-size:19px; font-weight:700; margin:0 0 8px; color:#0F172A; }
        .err-desc { font-size:14px; color:#64748B; margin:0 0 22px; line-height:1.65; }
        .err-btn { display:inline-block; padding:10px 22px; border-radius:8px; background:#1B3B6F; color:#FFFFFF; text-decoration:none; font-size:14px; font-weight:700; }
        .err-btn:hover { background:#142C54; }
    </style>
</head>
<body>
    <div class="err-card">
        <div class="err-code">404</div>
        <h1 class="err-title">ไม่พบหน้าที่คุณต้องการ</h1>
        <p class="err-desc">ลิงก์ที่ระบุอาจไม่ถูกต้อง เอกสารอาจถูกย้าย หรือคุณไม่มีสิทธิ์เข้าถึงหน้านี้</p>
        <a href="<?= e($homeHref) ?>" class="err-btn">กลับสู่หน้าหลัก</a>
    </div>
</body>
</html>
    <?php
    exit;
}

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
    header('Location: ' . portal_url($path));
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
 * Alias for format_thai_date_only() so both names work seamlessly across all modules
 */
function format_thai_date(?string $dt): string
{
    return format_thai_date_only($dt);
}

/**
 * Format official Thai government letter date (without "พ.ศ.", e.g. "15 ธันวาคม 2569") and parts
 */
function format_thai_date_parts(?string $dt): array
{
    if (empty($dt)) {
        return ['day' => '', 'month' => '', 'year' => '', 'official' => ''];
    }
    $ts = strtotime($dt);
    if ($ts === false) {
        return ['day' => '', 'month' => '', 'year' => '', 'official' => (string)$dt];
    }
    $d = (string)(int)date('j', $ts);
    $m = thai_month_name((int)date('n', $ts));
    $y = (string)((int)date('Y', $ts) + 543);
    return [
        'day'      => $d,
        'month'    => $m,
        'year'     => $y,
        'official' => "{$d} {$m} {$y}",
    ];
}

/**
 * Thai full month name (1..12)
 */
function thai_month_name(int $month): string
{
    static $monthsFull = [
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
        5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
        9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
    ];
    return $monthsFull[$month] ?? '';
}

/**
 * Format YYYY-MM-DD with Thai weekday (e.g. "วันจันทร์ที่ 15 ธันวาคม พ.ศ. 2569")
 */
function format_thai_date_weekday(?string $ymd): string
{
    if (empty($ymd)) {
        return '-';
    }
    $ts = strtotime($ymd);
    if ($ts === false) {
        return $ymd;
    }
    static $days = [
        0 => 'อาทิตย์', 1 => 'จันทร์', 2 => 'อังคาร', 3 => 'พุธ',
        4 => 'พฤหัสบดี', 5 => 'ศุกร์', 6 => 'เสาร์',
    ];
    $w = $days[(int)date('w', $ts)] ?? '';
    $d = (int)date('j', $ts);
    $m = thai_month_name((int)date('n', $ts));
    $y = (int)date('Y', $ts) + 543;
    return "วัน{$w}ที่ {$d} {$m} พ.ศ. {$y}";
}

/**
 * Thai OBEC 8-level grade calculation (4, 3.5, 3, 2.5, 2, 1.5, 1, 0, ร, มส.)
 */
function compute_thai_grade(float $totalScore, string $specialStatus = ''): string
{
    $sp = trim($specialStatus);
    if ($sp === 'ร' || $sp === 'มส.' || $sp === 'มส') {
        return ($sp === 'มส') ? 'มส.' : $sp;
    }
    $sc = round($totalScore, 2);
    if ($sc >= 80.0) return '4';
    if ($sc >= 75.0) return '3.5';
    if ($sc >= 70.0) return '3';
    if ($sc >= 65.0) return '2.5';
    if ($sc >= 60.0) return '2';
    if ($sc >= 55.0) return '1.5';
    if ($sc >= 50.0) return '1';
    return '0';
}

function thai_grade_badge_class(string $grade): string
{
    if ($grade === '4' || $grade === '3.5') return 'badge-excellent';
    if ($grade === '3' || $grade === '2.5') return 'badge-good';
    if ($grade === '2' || $grade === '1.5') return 'badge-fair';
    if ($grade === '1') return 'badge-pass';
    return 'badge-improve';
}

function default_timetable_config(): array
{
    return [
        'periods' => [
            1 => ['09:00', '09:50'],
            2 => ['09:50', '10:40'],
            3 => ['10:40', '11:30'],
            4 => ['12:30', '13:20'],
            5 => ['13:20', '14:10'],
            6 => ['14:10', '15:00'],
            7 => ['15:00', '15:50'],
            8 => ['15:50', '16:40'],
        ],
        'lunch_after' => 3,
        'lunch_start' => '11:30',
        'lunch_end'   => '12:30',
        'lunch_label' => 'พักกลางวัน',
    ];
}

function school_timetable_config(): array
{
    $def = default_timetable_config();
    $s   = get_settings();
    $raw = trim((string)($s['timetable_config'] ?? ''));
    if ($raw === '') {
        return $def;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || empty($decoded['periods']) || !is_array($decoded['periods'])) {
        return $def;
    }

    $periods = [];
    $idx = 1;
    foreach ($decoded['periods'] as $pVal) {
        if (!is_array($pVal) || count($pVal) < 2) {
            continue;
        }
        $st = trim((string)$pVal[0]);
        $et = trim((string)$pVal[1]);
        if (!preg_match('/^\d{2}:\d{2}$/', $st)) $st = '09:00';
        if (!preg_match('/^\d{2}:\d{2}$/', $et)) $et = '09:50';
        $periods[$idx++] = [$st, $et];
        if ($idx > 12) break;
    }
    if (empty($periods)) {
        return $def;
    }

    $maxP       = count($periods);
    $lunchAfter = isset($decoded['lunch_after']) ? (int)$decoded['lunch_after'] : $def['lunch_after'];
    if ($lunchAfter < 0 || $lunchAfter >= $maxP) {
        $lunchAfter = 0;
    }
    $lunchStart = trim((string)($decoded['lunch_start'] ?? $def['lunch_start']));
    $lunchEnd   = trim((string)($decoded['lunch_end'] ?? $def['lunch_end']));
    if (!preg_match('/^\d{2}:\d{2}$/', $lunchStart)) $lunchStart = $def['lunch_start'];
    if (!preg_match('/^\d{2}:\d{2}$/', $lunchEnd)) $lunchEnd = $def['lunch_end'];
    $lunchLabel = trim((string)($decoded['lunch_label'] ?? $def['lunch_label']));
    if ($lunchLabel === '') $lunchLabel = 'พักกลางวัน';

    return [
        'periods'     => $periods,
        'lunch_after' => $lunchAfter,
        'lunch_start' => $lunchStart,
        'lunch_end'   => $lunchEnd,
        'lunch_label' => $lunchLabel,
    ];
}

function standard_school_periods(): array
{
    return school_timetable_config()['periods'];
}

function thai_weekday_short(int $dow): string
{
    static $map = [1 => 'จันทร์', 2 => 'อังคาร', 3 => 'พุธ', 4 => 'พฤหัสบดี', 5 => 'ศุกร์', 6 => 'เสาร์', 7 => 'อาทิตย์'];
    return $map[$dow] ?? '';
}

function current_academic_term(): array
{
    $pdo = db();
    $row = $pdo->query('SELECT semester, academic_year FROM exam_projects ORDER BY academic_year DESC, semester DESC, id DESC LIMIT 1')->fetch();
    if ($row && !empty($row['academic_year'])) {
        return ['semester' => (string)$row['semester'], 'academic_year' => (string)$row['academic_year']];
    }
    return ['semester' => '1', 'academic_year' => (string)((int)date('Y') + 543)];
}

/**
 * Detect client IP address safely with anti-spoofing protection.
 * By default trusts ONLY REMOTE_ADDR so attackers cannot forge X-Forwarded-For / CF-Connecting-IP
 * headers to bypass login rate limits. Forwarded headers are honored ONLY when Admin enables
 * "security_trust_proxy = 1" (e.g. behind Cloudflare or an internal Nginx reverse proxy).
 */
function get_client_ip(): string
{
    $trustProxy = false;
    try {
        if (function_exists('portal_db_path') && is_file(portal_db_path())) {
            $s = get_settings();
            $trustProxy = ((string)($s['security_trust_proxy'] ?? '0') === '1');
        }
    } catch (Throwable $ex) {
        $trustProxy = false;
    }

    $candidates = [];
    if ($trustProxy) {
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
    // If called inside /admin/ or /teacher/, strip trailing subfolder
    if (substr($dir, -6) === '/admin') {
        $dir = substr($dir, 0, -6);
    } elseif (substr($dir, -8) === '/teacher') {
        $dir = substr($dir, 0, -8);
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
