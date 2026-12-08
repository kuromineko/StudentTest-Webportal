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
            <div class="admin-nav-label">เมนูปฏิบัติงานตามขั้นตอน</div>
            <a href="index.php" class="admin-nav-item <?= $activeMenu === 'dashboard' ? 'active' : '' ?>">
                <?= svg_icon('dashboard', 18) ?> <span>1. ภาพรวมระบบ</span>
            </a>
            <a href="master_data.php" class="admin-nav-item <?= $activeMenu === 'master_data' ? 'active' : '' ?>">
                <?= svg_icon('users', 18) ?> <span>2. ข้อมูลพื้นฐาน (วิชา/ครู/นร.)</span>
            </a>
            <a href="projects.php" class="admin-nav-item <?= $activeMenu === 'projects' ? 'active' : '' ?>">
                <?= svg_icon('clipboard', 18) ?> <span>3. โครงการสอบ &amp; มอบหมายวิชา</span>
            </a>
            <a href="import.php" class="admin-nav-item <?= $activeMenu === 'import' ? 'active' : '' ?>">
                <?= svg_icon('upload', 18) ?> <span>4. นำเข้า .STDB (Desktop)</span>
            </a>
            <a href="evaluations.php" class="admin-nav-item <?= $activeMenu === 'evaluations' ? 'active' : '' ?>">
                <?= svg_icon('star', 18) ?> <span>5. ผลประเมิน &amp; ประวัติพิมพ์</span>
            </a>
            <a href="settings.php" class="admin-nav-item <?= $activeMenu === 'settings' ? 'active' : '' ?>">
                <?= svg_icon('settings', 18) ?> <span>6. ตั้งค่าหน้าเว็บ &amp; ฟอร์มพิมพ์</span>
            </a>
            <a href="about.php" class="admin-nav-item <?= $activeMenu === 'about' ? 'active' : '' ?>">
                <?= svg_icon('info', 18) ?> <span>7. เกี่ยวกับระบบ &amp; ผู้พัฒนา</span>
            </a>

            <div class="admin-nav-label" style="margin-top:18px;">หน้าเว็บไซต์</div>
            <a href="../index.php" target="_blank" class="admin-nav-item">
                <?= svg_icon('external', 18) ?> <span>เปิดดูหน้าเว็บไซต์จริง</span>
            </a>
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
    $esParam = $activeSubject ? '?es_id=' . (int)$activeSubject['id'] : '';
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
            <div class="admin-nav-label">ขั้นตอนปฏิบัติงานครูผู้สอน</div>
            <a href="index.php" class="admin-nav-item <?= $activeMenu === 'dashboard' ? 'active' : '' ?>">
                <?= svg_icon('dashboard', 18) ?> <span>1. รายวิชาที่รับผิดชอบ</span>
            </a>
            <a href="questions.php<?= e($esParam) ?>" class="admin-nav-item <?= $activeMenu === 'questions' ? 'active' : '' ?>">
                <?= svg_icon('book', 18) ?> <span>2. คลังข้อสอบ</span>
            </a>
            <a href="exam_paper.php<?= e($esParam) ?>" class="admin-nav-item <?= $activeMenu === 'exam_paper' ? 'active' : '' ?>">
                <?= svg_icon('shuffle', 18) ?> <span>3. สร้างชุดข้อสอบ &amp; เฉลย</span>
            </a>
            <a href="answer_sheet.php<?= e($esParam) ?>" class="admin-nav-item <?= $activeMenu === 'answer_sheet' ? 'active' : '' ?>">
                <?= svg_icon('omr', 18) ?> <span>4. สร้างกระดาษคำตอบ OMR</span>
            </a>
            <a href="omr_grader.php<?= e($esParam) ?>" class="admin-nav-item <?= $activeMenu === 'omr_grader' ? 'active' : '' ?>">
                <?= svg_icon('camera', 18) ?> <span>5. ตรวจข้อสอบ OMR</span>
            </a>
            <a href="score_report.php<?= e($esParam) ?>" class="admin-nav-item <?= $activeMenu === 'score_report' ? 'active' : '' ?>">
                <?= svg_icon('chart', 18) ?> <span>6. รายงานผลคะแนน</span>
            </a>

            <div class="admin-nav-label" style="margin-top:18px;">หน้าเว็บไซต์</div>
            <a href="../index.php" target="_blank" class="admin-nav-item">
                <?= svg_icon('external', 18) ?> <span>เปิดหน้าเว็บไซต์โรงเรียน</span>
            </a>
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

