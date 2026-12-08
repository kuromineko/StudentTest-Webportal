<?php
/**
 * Stealth 404 Handler + Automated URL Scanner Rate Limiter
 */
require_once __DIR__ . '/includes/bootstrap.php';

$reqUri  = (string)($_SERVER['REQUEST_URI'] ?? '');
$reqPath = (string)(parse_url($reqUri, PHP_URL_PATH) ?: '');

// Lightweight 404 for missing static assets (do not count normal missing favicon/images as URL scan)
if (preg_match('/\.(ico|png|jpe?g|gif|webp|svg|css|js|map|woff2?|ttf)$/i', $reqPath)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('404 Not Found');
}

// Track rapid 404 probing per IP (auto-throttle automated URL scanners: >35 hits / 2 min -> 10 min block)
$ip = get_client_ip();
$isThrottled = false;
try {
    $chk = rate_limit_check('scan_404', $ip, 35, 120, 600);
    if (!$chk['allowed']) {
        $isThrottled = true;
    } else {
        $hit = rate_limit_hit('scan_404', $ip, 35, 120, 600);
        if (!$hit['allowed']) {
            $isThrottled = true;
        }
    }
} catch (Throwable $ex) {
    // Ignore DB errors in fallback 404
}

if ($isThrottled) {
    http_response_code(429);
    header('Retry-After: 600');
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>429 Too Many Requests</title>
    <style>
        body { margin:0; font-family:Tahoma, sans-serif; background:#F1F5F9; color:#1E293B; display:flex; align-items:center; justify-content:center; min-height:100vh; padding:20px; }
        .box { max-width:460px; background:#fff; border:1px solid #CBD5E1; border-radius:12px; padding:32px; text-align:center; box-shadow:0 8px 24px rgba(15,23,42,0.08); }
        h1 { margin:0 0 10px; font-size:22px; color:#B91C1C; }
        p { margin:0; font-size:14.5px; color:#475569; line-height:1.65; }
    </style>
</head>
<body>
    <div class="box">
        <h1>ระงับการเข้าถึงชั่วคราว (429)</h1>
        <p>ตรวจพบการส่งคำขอที่ผิดปกติจำนวนมากจากเครือข่ายของคุณ ระบบได้ระงับการเข้าถึงชั่วคราวเป็นเวลา 10 นาที เพื่อความปลอดภัยของสถานศึกษา</p>
    </div>
</body>
</html>
    <?php
    exit;
}

render_stealth_404();

