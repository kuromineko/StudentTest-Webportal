<?php
/**
 * StudentTest Web Portal - Shared Layout & Dynamic Theme Renderer
 */

declare(strict_types=1);

function render_head(string $pageTitle, string $assetPrefix = ''): void
{
    $s = get_settings();
    $primary   = sanitize_hex_color($s['theme_primary'], '#1B3B6F');
    $secondary = sanitize_hex_color($s['theme_secondary'], '#24569A');
    $accent    = sanitize_hex_color($s['theme_accent'], '#C9A227');
    $primaryDark = adjust_hex_brightness($primary, -22);
    $primaryRgb  = hex_to_rgb($primary);
    $accentRgb   = hex_to_rgb($accent);
    $schoolName  = $s['school_name'] ?: 'StudentTest Portal';
    ?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e($schoolName) ?></title>
    <link rel="icon" type="image/x-icon" href="<?= e($assetPrefix) ?>assets/img/favicon.ico">
    <link rel="icon" type="image/png" sizes="192x192" href="<?= e($assetPrefix) ?>assets/img/app-icon.png">
    <link rel="apple-touch-icon" href="<?= e($assetPrefix) ?>assets/img/app-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@500;600;700&family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
    <?php $cssVer = (string)(@filemtime(ST_ROOT . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'style.css') ?: '1'); ?>
    <link rel="stylesheet" href="<?= e($assetPrefix) ?>assets/css/style.css?v=<?= e($cssVer) ?>">
    <style>
        :root {
            --primary: <?= e($primary) ?>;
            --primary-dark: <?= e($primaryDark) ?>;
            --primary-rgb: <?= e($primaryRgb) ?>;
            --secondary: <?= e($secondary) ?>;
            --accent: <?= e($accent) ?>;
            --accent-rgb: <?= e($accentRgb) ?>;
        }
    </style>
</head>
    <?php
}

/**
 * Shared @font-face fallback for A4 official printouts:
 * Scales local TH SarabunPSK / TH Sarabun New (145%) so offline Windows prints match Google Fonts Sarabun 1:1.
 */
function render_print_font_face(?string $prefix = null): void
{
    if ($prefix === null) {
        $bt = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1);
        $callerFile = !empty($bt[0]['file']) ? (string)$bt[0]['file'] : (string)($_SERVER['SCRIPT_FILENAME'] ?? '');
        $callerDir  = $callerFile !== '' ? realpath(dirname($callerFile)) : false;
        $rootDir    = realpath(ST_ROOT);
        $prefix     = ($callerDir !== false && $rootDir !== false && $callerDir !== $rootDir) ? '../' : '';
    }
    $f = $prefix . 'assets/fonts/';
    echo "@font-face {\n"
        . "    font-family: 'THSarabunScaled';\n"
        . "    src: local('TH SarabunPSK'), local('TH Sarabun New'),\n"
        . "         url('{$f}thsarabunnew-webfont.woff') format('woff'),\n"
        . "         url('{$f}thsarabunnew-webfont.ttf') format('truetype');\n"
        . "    font-weight: 400;\n"
        . "    font-style: normal;\n"
        . "    font-display: swap;\n"
        . "    size-adjust: 145%;\n"
        . "}\n"
        . "@font-face {\n"
        . "    font-family: 'THSarabunScaled';\n"
        . "    src: local('TH SarabunPSK Bold'), local('TH Sarabun New Bold'),\n"
        . "         url('{$f}thsarabunnew_bold-webfont.woff') format('woff'),\n"
        . "         url('{$f}thsarabunnew_bold-webfont.ttf') format('truetype');\n"
        . "    font-weight: 600;\n"
        . "    font-style: normal;\n"
        . "    font-display: swap;\n"
        . "    size-adjust: 145%;\n"
        . "}\n"
        . "@font-face {\n"
        . "    font-family: 'THSarabunScaled';\n"
        . "    src: local('TH SarabunPSK Bold'), local('TH Sarabun New Bold'),\n"
        . "         url('{$f}thsarabunnew_bold-webfont.woff') format('woff'),\n"
        . "         url('{$f}thsarabunnew_bold-webfont.ttf') format('truetype');\n"
        . "    font-weight: 700;\n"
        . "    font-style: normal;\n"
        . "    font-display: swap;\n"
        . "    size-adjust: 145%;\n"
        . "}\n"
        . "@font-face {\n"
        . "    font-family: 'THSarabunScaled';\n"
        . "    src: local('TH SarabunPSK Italic'), local('TH Sarabun New Italic'),\n"
        . "         url('{$f}thsarabunnew_italic-webfont.woff') format('woff'),\n"
        . "         url('{$f}thsarabunnew_italic-webfont.ttf') format('truetype');\n"
        . "    font-weight: 400;\n"
        . "    font-style: italic;\n"
        . "    font-display: swap;\n"
        . "    size-adjust: 145%;\n"
        . "}\n"
        . "@font-face {\n"
        . "    font-family: 'THSarabunScaled';\n"
        . "    src: local('TH SarabunPSK Bold Italic'), local('TH Sarabun New Bold Italic'),\n"
        . "         url('{$f}thsarabunnew_bolditalic-webfont.woff') format('woff'),\n"
        . "         url('{$f}thsarabunnew_bolditalic-webfont.ttf') format('truetype');\n"
        . "    font-weight: 700;\n"
        . "    font-style: italic;\n"
        . "    font-display: swap;\n"
        . "    size-adjust: 145%;\n"
        . "}\n"
        . "@font-face {\n"
        . "    font-family: 'TH SarabunPSK';\n"
        . "    src: local('TH SarabunPSK'), local('TH Sarabun New'),\n"
        . "         url('{$f}thsarabunnew-webfont.woff') format('woff'),\n"
        . "         url('{$f}thsarabunnew-webfont.ttf') format('truetype');\n"
        . "    font-weight: 400;\n"
        . "    font-style: normal;\n"
        . "    font-display: swap;\n"
        . "}\n"
        . "@font-face {\n"
        . "    font-family: 'TH SarabunPSK';\n"
        . "    src: local('TH SarabunPSK Bold'), local('TH Sarabun New Bold'),\n"
        . "         url('{$f}thsarabunnew_bold-webfont.woff') format('woff'),\n"
        . "         url('{$f}thsarabunnew_bold-webfont.ttf') format('truetype');\n"
        . "    font-weight: 700;\n"
        . "    font-style: normal;\n"
        . "    font-display: swap;\n"
        . "}\n";
}

function render_school_logo(array $s, string $assetPrefix = '', string $sizeClass = 'logo-md'): string
{
    $logo = trim((string)($s['school_logo'] ?? ''));
    if ($logo !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logo))) {
        return '<div class="school-emblem ' . e($sizeClass) . '"><img src="' . e($assetPrefix . $logo) . '" alt="' . e($s['school_name']) . '"></div>';
    }
    return '<div class="school-emblem school-emblem-fallback ' . e($sizeClass) . '">' . svg_icon('school', 26) . '</div>';
}

function render_flash(): void
{
    $flash = get_flash();
    if (!$flash) {
        return;
    }
    $type = $flash['type'] ?? 'info';
    $icon = $type === 'success' ? 'check_circle' : ($type === 'error' || $type === 'danger' ? 'alert' : 'info');
    echo '<div class="alert alert-' . e($type) . '">' . svg_icon($icon, 18) . '<div>' . nl2br(e($flash['message'])) . '</div></div>';
}

function render_public_navbar(string $active = 'home'): void
{
    $s = get_settings();
    $studentLoggedIn = is_student_logged_in();
    $teacherLoggedIn = is_teacher_logged_in();
    $adminLoggedIn   = is_admin_logged_in();
    ?>
<header class="site-header no-print">
    <div class="container header-inner">
        <a href="index.php" class="brand">
            <?= render_school_logo($s, '', 'logo-sm') ?>
            <div class="brand-text">
                <span class="brand-name"><?= e($s['school_name']) ?></span>
                <span class="brand-sub"><?= e($s['home_badge']) ?></span>
            </div>
        </a>

        <button type="button" class="nav-toggle" aria-label="เมนู" onclick="document.getElementById('mainNav').classList.toggle('open')">
            <span></span><span></span><span></span>
        </button>

        <nav id="mainNav" class="main-nav">
            <a href="index.php" class="nav-link <?= $active === 'home' ? 'active' : '' ?>">
                <?= svg_icon('home', 16) ?> หน้าแรก
            </a>
            <a href="verify.php" class="nav-link <?= $active === 'verify' ? 'active' : '' ?>">
                <?= svg_icon('verified', 16) ?> ตรวจสอบเอกสาร
            </a>
            <?php if ($studentLoggedIn): ?>
                <a href="student_dashboard.php" class="nav-link <?= $active === 'dashboard' ? 'active' : '' ?>">
                    <?= svg_icon('chart', 16) ?> ผลสอบของฉัน
                </a>
                <a href="student_logout.php" class="btn btn-outline-sm">
                    <?= svg_icon('logout', 15) ?> ออกจากระบบ
                </a>
            <?php else: ?>
                <a href="student_login.php" class="btn btn-primary btn-sm <?= $active === 'student_login' ? 'active' : '' ?>">
                    <?= svg_icon('login', 15) ?> ตรวจสอบผลสอบ (นักเรียน)
                </a>
            <?php endif; ?>

            <?php if ($teacherLoggedIn): ?>
                <a href="teacher/index.php" class="nav-link <?= $active === 'teacher' ? 'active' : '' ?>">
                    <?= svg_icon('book', 15) ?> ระบบครูผู้สอน
                </a>
            <?php else: ?>
                <a href="teacher_login.php" class="nav-link <?= $active === 'teacher_login' ? 'active' : '' ?>">
                    <?= svg_icon('user', 15) ?> ครูผู้สอน
                </a>
            <?php endif; ?>

            <?php if ($adminLoggedIn): ?>
                <a href="admin/index.php" class="nav-link nav-link-admin">
                    <?= svg_icon('shield', 15) ?> หลังบ้านวิชาการ
                </a>
            <?php else: ?>
                <a href="admin_login.php" class="nav-link nav-link-admin <?= $active === 'admin_login' ? 'active' : '' ?>">
                    <?= svg_icon('shield', 15) ?> ฝ่ายวิชาการ
                </a>
            <?php endif; ?>
        </nav>
    </div>
</header>
    <?php
}

function render_public_footer(): void
{
    $s = get_settings();
    ?>
<footer class="site-footer no-print">
    <div class="container footer-grid">
        <div class="footer-brand">
            <div class="footer-brand-head">
                <?= render_school_logo($s, '', 'logo-sm') ?>
                <div>
                    <strong><?= e($s['school_name']) ?></strong>
                    <?php if (!empty($s['school_id'])): ?>
                        <div class="footer-meta">รหัสสถานศึกษา สพฐ. <?= e($s['school_id']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!empty($s['school_address'])): ?>
                <p class="footer-line"><?= svg_icon('map_pin', 15) ?> <span><?= e($s['school_address']) ?></span></p>
            <?php endif; ?>
            <?php if (!empty($s['school_phone'])): ?>
                <p class="footer-line"><?= svg_icon('phone', 15) ?> <span><?= e($s['school_phone']) ?></span></p>
            <?php endif; ?>
        </div>

        <div class="footer-links">
            <h4>เมนูลัด</h4>
            <a href="index.php"><?= svg_icon('home', 14) ?> หน้าแรก</a>
            <a href="guide.php"><?= svg_icon('book', 14) ?> คู่มือการใช้งาน (วิชาการ / ครู / นักเรียน)</a>
            <a href="student_login.php"><?= svg_icon('user', 14) ?> ตรวจสอบผลสอบนักเรียน</a>
            <a href="teacher_login.php"><?= svg_icon('book', 14) ?> ระบบครูผู้สอน (ออกข้อสอบ / ตรวจ OMR)</a>
            <a href="verify.php"><?= svg_icon('verified', 14) ?> ตรวจสอบความถูกต้องของเอกสาร</a>
            <a href="admin_login.php"><?= svg_icon('shield', 14) ?> ระบบจัดการฝ่ายวิชาการ</a>
            <a href="about.php"><?= svg_icon('info', 14) ?> เกี่ยวกับระบบ &amp; ผู้พัฒนา</a>
        </div>
    </div>
    <div class="footer-bottom">
        <div class="container footer-bottom-inner">
            <span><?= e($s['footer_text']) ?></span>
            <span>&copy; <?= date('Y') ?> <?= e($s['school_name']) ?></span>
        </div>
    </div>
</footer>
<?php $jsVer = (string)(@filemtime(ST_ROOT . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'app.js') ?: '1'); ?>
<script src="assets/js/app.js?v=<?= e($jsVer) ?>"></script>
</body>
</html>
    <?php
}

function render_admin_layout_start(string $pageTitle, string $activeMenu): void
{
    $s = get_settings();
    $admin = current_admin();
    render_head($pageTitle . ' (ฝ่ายวิชาการ)', '../');
    ?>
<body class="admin-body">
<div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar">
        <div class="admin-sidebar-head">
            <?= render_school_logo($s, '../', 'logo-sm') ?>
            <div class="admin-sidebar-brand">
                <strong>ฝ่ายวิชาการ</strong>
                <span><?= e($s['school_name']) ?></span>
            </div>
        </div>

        <nav class="admin-nav">
            <a href="index.php" class="admin-nav-item <?= $activeMenu === 'dashboard' ? 'active' : '' ?>" style="margin-bottom:8px;">
                <?= svg_icon('dashboard', 18) ?> <span>ภาพรวมระบบวิชาการ</span>
            </a>

            <?php
            $adminGroups = [
                [
                    'title' => 'หมวด 1 : ข้อมูลพื้นฐาน & ลงทะเบียนเรียน',
                    'icon'  => 'users',
                    'keys'  => ['master_data', 'course_registration', 'homeroom', 'student_affairs', 'announcements'],
                    'items' => [
                        ['key' => 'master_data',         'href' => 'master_data.php',         'icon' => 'users',     'label' => 'กลุ่มสาระ / วิชา / ครู / นร.'],
                        ['key' => 'course_registration', 'href' => 'course_registration.php', 'icon' => 'clipboard', 'label' => 'ลงทะเบียนเรียนรายห้อง'],
                        ['key' => 'homeroom',            'href' => 'homeroom.php',            'icon' => 'award',     'label' => 'กำหนดครูที่ปรึกษาประจำห้อง'],
                        ['key' => 'student_affairs',     'href' => 'student_affairs.php',     'icon' => 'shield',    'label' => 'กำหนด' . student_affairs_dept_name()],
                        ['key' => 'announcements',       'href' => 'announcements.php',       'icon' => 'megaphone', 'label' => 'ประกาศข่าวสาร & แจ้งเตือน'],
                    ],
                ],
                [
                    'title' => 'หมวด 2 : ตารางสอน & ตารางสอบ',
                    'icon'  => 'calendar',
                    'keys'  => ['class_timetable', 'exam_schedule'],
                    'items' => [
                        ['key' => 'class_timetable', 'href' => 'class_timetable.php', 'icon' => 'timetable', 'label' => 'จัดตารางเรียน / ตารางสอน'],
                        ['key' => 'exam_schedule',   'href' => 'exam_schedule.php',   'icon' => 'calendar',  'label' => 'จัดตารางสอบ & ห้องสอบ'],
                    ],
                ],
                [
                    'title' => 'หมวด 3 : งานจัดสอบ & ระบบ OMR',
                    'icon'  => 'clipboard',
                    'keys'  => ['projects', 'import'],
                    'items' => [
                        ['key' => 'projects', 'href' => 'projects.php', 'icon' => 'clipboard', 'label' => 'โครงการสอบ & รับข้อสอบจากครู'],
                        ['key' => 'import',   'href' => 'import.php',   'icon' => 'upload',    'label' => 'นำเข้า .STDB (Desktop)'],
                    ],
                ],
                [
                    'title' => 'หมวด 4 : วัดผล ตัดเกรด & รายงาน',
                    'icon'  => 'grade',
                    'keys'  => ['grade_approval', 'reports', 'evaluations'],
                    'items' => [
                        ['key' => 'grade_approval', 'href' => 'grade_approval.php', 'icon' => 'grade', 'label' => 'ตรวจสรุปเกรด & อนุมัติ (ปพ.5)'],
                        ['key' => 'reports',        'href' => 'reports.php',        'icon' => 'print', 'label' => 'ศูนย์พิมพ์รายงาน & ทะเบียน A4'],
                        ['key' => 'evaluations',    'href' => 'evaluations.php',    'icon' => 'star',  'label' => 'ผลประเมินผู้สอน & ประวัติพิมพ์'],
                    ],
                ],
                [
                    'title' => 'หมวด 5 : เลื่อนชั้น สำรองข้อมูล & ตั้งค่า',
                    'icon'  => 'settings',
                    'keys'  => ['promote', 'backup', 'settings', 'about'],
                    'items' => [
                        ['key' => 'promote',  'href' => 'promote.php',             'icon' => 'trend',    'label' => 'เลื่อนชั้นปีการศึกษา / จบชั้น'],
                        ['key' => 'backup',   'href' => 'backup.php',              'icon' => 'database', 'label' => 'สำรอง & กู้คืนข้อมูล (Backup)'],
                        ['key' => 'settings', 'href' => 'settings.php',            'icon' => 'settings', 'label' => 'ตั้งค่าหน้าเว็บ ธีมสี & ผู้ลงนาม'],
                        ['key' => 'about',    'href' => 'about.php',               'icon' => 'info',     'label' => 'เกี่ยวกับระบบ & อัปเดตเวอร์ชัน'],
                        ['key' => 'guide',    'href' => '../guide.php?role=admin', 'icon' => 'book',     'label' => 'คู่มือฝ่ายวิชาการ', 'blank' => true],
                        ['key' => 'home',     'href' => '../index.php',            'icon' => 'external', 'label' => 'เปิดดูหน้าเว็บไซต์จริง', 'blank' => true],
                    ],
                ],
            ];
            foreach ($adminGroups as $grp):
                $hasAct = in_array($activeMenu, $grp['keys'], true);
                $isOpen = $hasAct || $activeMenu === 'dashboard';
            ?>
                <details class="nav-cat-group <?= $hasAct ? 'has-active' : '' ?>" <?= $isOpen ? 'open' : '' ?>>
                    <summary class="nav-cat-head">
                        <span class="nav-cat-title"><?= svg_icon($grp['icon'], 15) ?> <?= e($grp['title']) ?></span>
                        <span class="nav-cat-chev"><?= svg_icon('chevron_down', 15) ?></span>
                    </summary>
                    <div class="nav-cat-body">
                        <?php foreach ($grp['items'] as $it): ?>
                            <a href="<?= e($it['href']) ?>" <?= !empty($it['blank']) ? 'target="_blank"' : '' ?> class="admin-nav-item <?= $activeMenu === $it['key'] ? 'active' : '' ?>">
                                <?= svg_icon($it['icon'], 16) ?> <span><?= e($it['label']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </nav>

        <div class="admin-sidebar-foot">
            <div class="admin-user-chip">
                <?= svg_icon('user', 16) ?>
                <div>
                    <strong><?= e($admin['full_name'] ?? 'ฝ่ายวิชาการ') ?></strong>
                    <span>@<?= e($admin['username'] ?? '') ?></span>
                </div>
            </div>
            <a href="logout.php" class="btn btn-danger btn-block btn-sm">
                <?= svg_icon('logout', 15) ?> ออกจากระบบ
            </a>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <div class="admin-topbar-left">
                <button type="button" class="admin-menu-btn" onclick="document.getElementById('adminSidebar').classList.toggle('open')">
                    <span></span><span></span><span></span>
                </button>
                <h1 class="admin-page-title"><?= e($pageTitle) ?></h1>
            </div>
            <div class="admin-topbar-right">
                <a href="import.php" class="btn btn-primary btn-sm">
                    <?= svg_icon('upload', 15) ?> นำเข้า .STDB
                </a>
            </div>
        </header>

        <main class="admin-content">
            <?php render_flash(); ?>
    <?php
}

function render_admin_layout_end(): void
{
    ?>
        </main>
    </div>
</div>
<?php $jsVer = (string)(@filemtime(ST_ROOT . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'app.js') ?: '1'); ?>
<script src="../assets/js/app.js?v=<?= e($jsVer) ?>"></script>
</body>
</html>
    <?php
}

function render_teacher_layout_start(string $pageTitle, string $activeMenu, ?array $activeSubject = null): void
{
    $s = get_settings();
    $teacher = current_teacher();
    $activeId = $activeSubject ? (int)($activeSubject['id'] ?? 0) : 0;
    $teachParam = '';
    if ($activeSubject) {
        if ($activeId < 0) {
            $teachParam = '?reg_id=' . abs($activeId);
        } elseif ($activeId > 0) {
            $teachParam = '?es_id=' . $activeId;
        }
    }
    $esParam = ($activeSubject && $activeId > 0) ? ('?es_id=' . $activeId) : '';
    render_head($pageTitle . ' (ครูผู้สอน)', '../');
    ?>
<body class="admin-body">
<div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar" style="background:linear-gradient(180deg, #103A2A 0%, #154E38 100%);">
        <div class="admin-sidebar-head">
            <?= render_school_logo($s, '../', 'logo-sm') ?>
            <div class="admin-sidebar-brand">
                <strong>ระบบครูผู้สอน</strong>
                <span><?= e($s['school_name']) ?></span>
            </div>
        </div>

        <nav class="admin-nav">
            <a href="index.php" class="admin-nav-item <?= $activeMenu === 'dashboard' ? 'active' : '' ?>" style="margin-bottom:8px;">
                <?= svg_icon('dashboard', 18) ?> <span>หน้าหลัก &amp; ตารางสอน/คุมสอบ</span>
            </a>

            <?php
            $myHomerooms = !empty($teacher['teacher_code']) ? get_teacher_homeroom_classes((string)$teacher['teacher_code']) : [];
            $mySaRole    = !empty($teacher['teacher_code']) ? get_teacher_student_affairs_role((string)$teacher['teacher_code']) : null;
            $saDeptTitle = student_affairs_dept_name();
            $teacherGroups = [];
            if (!empty($myHomerooms)) {
                $firstHr = $myHomerooms[0];
                $hrRoomLabel = (string)$firstHr['class_level'] . ((string)$firstHr['room'] !== '' ? '/' . (string)$firstHr['room'] : '');
                $hrRoomParams = 'level=' . rawurlencode((string)$firstHr['class_level'])
                    . '&room=' . rawurlencode((string)$firstHr['room'])
                    . '&semester=' . rawurlencode((string)$firstHr['semester'])
                    . '&year=' . rawurlencode((string)$firstHr['academic_year']);
                $hrPrintHref  = 'pp6_print.php?' . $hrRoomParams;
                $hrRosterHref = 'homeroom_roster_print.php?' . $hrRoomParams;
                $hrDiscHref   = 'discipline_print.php?mode=room_report&' . $hrRoomParams;
                $teacherGroups[] = [
                    'title' => 'ครูที่ปรึกษา (' . $hrRoomLabel . ')',
                    'icon'  => 'award',
                    'keys'  => ['homeroom', 'homeroom_attendance', 'homeroom_student'],
                    'items' => [
                        ['key' => 'homeroom',            'href' => 'homeroom.php',            'icon' => 'users',        'label' => 'ห้องในที่ปรึกษา & แจ้งเตือน 0 ร มส'],
                        ['key' => 'homeroom_attendance', 'href' => 'homeroom_attendance.php', 'icon' => 'check_circle', 'label' => 'เช็คชื่อโฮมรูม / เข้าแถว'],
                        ['key' => 'homeroom_student',    'href' => 'homeroom_student.php',    'icon' => 'user',         'label' => 'แฟ้มประวัติ พฤติกรรม & เยี่ยมบ้าน'],
                        ['key' => 'homeroom_roster',     'href' => $hrRosterHref,             'icon' => 'list',         'label' => 'พิมพ์รายชื่อ & ประชุมผู้ปกครอง', 'blank' => true],
                        ['key' => 'homeroom_disc',       'href' => $hrDiscHref,               'icon' => 'shield',       'label' => 'พิมพ์รายงานส่ง' . $saDeptTitle, 'blank' => true],
                        ['key' => 'pp6_print',           'href' => $hrPrintHref,              'icon' => 'print',        'label' => 'พิมพ์ใบรายงาน ปพ.6 ทั้งห้อง', 'blank' => true],
                    ],
                ];
            }
            if ($mySaRole !== null) {
                $teacherGroups[] = [
                    'title' => $saDeptTitle,
                    'icon'  => 'shield',
                    'keys'  => ['student_affairs', 'discipline_rules'],
                    'items' => [
                        ['key' => 'student_affairs',  'href' => 'student_affairs.php',  'icon' => 'shield',   'label' => 'ภาพรวมความประพฤติ & รับเคสส่งต่อ'],
                        ['key' => 'discipline_rules', 'href' => 'discipline_rules.php', 'icon' => 'settings', 'label' => 'เกณฑ์หักคะแนนเช็คชื่อ & กฎระเบียบ'],
                    ],
                ];
            }
            $teacherGroups = array_merge($teacherGroups, [
                [
                    'title' => 'หมวด 1 : การสอน เวลาเรียน & ประกาศ',
                    'icon'  => 'timetable',
                    'keys'  => ['timetable', 'attendance', 'announcements'],
                    'items' => [
                        ['key' => 'timetable',     'href' => 'timetable.php',                'icon' => 'timetable',    'label' => 'ตารางสอนของฉัน (จ.–ศ.)'],
                        ['key' => 'attendance',    'href' => 'attendance.php' . $teachParam, 'icon' => 'check_circle', 'label' => 'เช็คชื่อ & บันทึกเวลาเรียน'],
                        ['key' => 'announcements', 'href' => 'announcements.php',            'icon' => 'megaphone',    'label' => 'ประกาศข่าวสารถึงนักเรียน'],
                    ],
                ],
                [
                    'title' => 'หมวด 2 : เก็บคะแนน & ตัดเกรด (ปพ.5)',
                    'icon'  => 'grade',
                    'keys'  => ['assignments', 'gradebook'],
                    'items' => [
                        ['key' => 'assignments',     'href' => 'assignments.php' . $teachParam,     'icon' => 'edit',  'label' => 'เก็บคะแนนรายชิ้นงาน (เฉลี่ยอัตโนมัติ)'],
                        ['key' => 'gradebook',       'href' => 'gradebook.php' . $teachParam,       'icon' => 'grade', 'label' => 'โครงสร้างคะแนน & ตัดเกรด (ปพ.5)'],
                        ['key' => 'gradebook_print', 'href' => 'gradebook_print.php' . $teachParam, 'icon' => 'print', 'label' => 'พิมพ์แบบบันทึกผลการเรียน (ปพ.5)', 'blank' => true],
                    ],
                ],
                [
                    'title' => 'หมวด 3 : ออกข้อสอบ ส่งวิชาการ & OMR',
                    'icon'  => 'omr',
                    'keys'  => ['exam_submit', 'questions', 'exam_paper', 'answer_sheet', 'omr_grader'],
                    'items' => [
                        ['key' => 'exam_submit',  'href' => 'exam_submit.php',             'icon' => 'send',    'label' => 'ออกข้อสอบย่อย & ส่งข้อสอบวิชาการ'],
                        ['key' => 'questions',    'href' => 'questions.php' . $esParam,    'icon' => 'book',    'label' => 'คลังข้อสอบ'],
                        ['key' => 'exam_paper',   'href' => 'exam_paper.php' . $esParam,   'icon' => 'shuffle', 'label' => 'สร้างชุดข้อสอบ & เฉลย'],
                        ['key' => 'answer_sheet', 'href' => 'answer_sheet.php' . $esParam, 'icon' => 'omr',     'label' => 'สร้างกระดาษคำตอบ OMR'],
                        ['key' => 'omr_grader',   'href' => 'omr_grader.php' . $esParam,   'icon' => 'camera',  'label' => 'ตรวจข้อสอบ OMR อัตโนมัติ'],
                    ],
                ],
                [
                    'title' => 'หมวด 4 : รายงาน พิมพ์เอกสาร & คู่มือ',
                    'icon'  => 'document',
                    'keys'  => ['score_report'],
                    'items' => [
                        ['key' => 'score_report', 'href' => 'score_report.php' . $esParam,    'icon' => 'chart',    'label' => 'รายงานผลคะแนนสอบรายวิชา'],
                        ['key' => 'roster_print', 'href' => 'roster_print.php' . $teachParam, 'icon' => 'list',     'label' => 'พิมพ์รายชื่อ / เช็คชื่อ / กรอกคะแนน', 'blank' => true],
                        ['key' => 'guide',        'href' => '../guide.php?role=teacher',   'icon' => 'book',     'label' => 'คู่มือครูผู้สอน', 'blank' => true],
                        ['key' => 'home',         'href' => '../index.php',                'icon' => 'external', 'label' => 'เปิดหน้าเว็บไซต์โรงเรียน', 'blank' => true],
                    ],
                ],
            ]);
            foreach ($teacherGroups as $grp):
                $hasAct = in_array($activeMenu, $grp['keys'], true);
                $isOpen = $hasAct || $activeMenu === 'dashboard';
            ?>
                <details class="nav-cat-group <?= $hasAct ? 'has-active' : '' ?>" <?= $isOpen ? 'open' : '' ?>>
                    <summary class="nav-cat-head">
                        <span class="nav-cat-title"><?= svg_icon($grp['icon'], 15) ?> <?= e($grp['title']) ?></span>
                        <span class="nav-cat-chev"><?= svg_icon('chevron_down', 15) ?></span>
                    </summary>
                    <div class="nav-cat-body">
                        <?php foreach ($grp['items'] as $it): ?>
                            <a href="<?= e($it['href']) ?>" <?= !empty($it['blank']) ? 'target="_blank"' : '' ?> class="admin-nav-item <?= $activeMenu === $it['key'] ? 'active' : '' ?>">
                                <?= svg_icon($it['icon'], 16) ?> <span><?= e($it['label']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </nav>

        <div class="admin-sidebar-foot">
            <div class="admin-user-chip">
                <?= svg_icon('user', 16) ?>
                <div>
                    <strong><?= e($teacher['full_name'] ?? 'ครูผู้สอน') ?></strong>
                    <span>รหัสครู: <?= e($teacher['teacher_code'] ?? '') ?></span>
                </div>
            </div>
            <a href="logout.php" class="btn btn-danger btn-block btn-sm">
                <?= svg_icon('logout', 15) ?> ออกจากระบบครู
            </a>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <div class="admin-topbar-left">
                <button type="button" class="admin-menu-btn" onclick="document.getElementById('adminSidebar').classList.toggle('open')">
                    <span></span><span></span><span></span>
                </button>
                <h1 class="admin-page-title"><?= e($pageTitle) ?></h1>
            </div>
            <div class="admin-topbar-right">
                <?php if ($activeSubject): ?>
                    <span class="badge badge-excellent" style="font-size:12.5px; padding:6px 12px;">
                        <?= e($activeSubject['subject_code']) ?> <?= e($activeSubject['subject_name']) ?> (<?= e($activeSubject['class_level']) ?>)
                    </span>
                <?php endif; ?>
            </div>
        </header>

        <main class="admin-content">
            <?php render_flash(); ?>
    <?php
}

function render_teacher_layout_end(): void
{
    render_admin_layout_end();
}

