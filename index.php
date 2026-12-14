<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_portal_installed('');

$s = get_settings();
$pdo = db();

// สถิติภาพรวมสำหรับแสดงบนหน้าแรก (นับเฉพาะโครงการสอบกลางของฝ่ายวิชาการที่ประกาศผลแล้ว)
$publishedProjectsCount = (int)$pdo->query("SELECT COUNT(*) FROM exam_projects WHERE is_published = 1 AND COALESCE(project_scope, 'central') = 'central'")->fetchColumn();
$subjectsCount          = (int)$pdo->query("SELECT COUNT(*) FROM exam_subjects es INNER JOIN exam_projects ep ON ep.id = es.portal_project_id WHERE ep.is_published = 1 AND COALESCE(ep.project_scope, 'central') = 'central'")->fetchColumn();
$studentsCount          = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$resultsCount           = (int)$pdo->query("SELECT COUNT(*) FROM exam_results er INNER JOIN exam_projects ep ON ep.id = er.portal_project_id WHERE ep.is_published = 1 AND COALESCE(ep.project_scope, 'central') = 'central'")->fetchColumn();

$latestProject = $pdo->query("SELECT project_name, semester, academic_year FROM exam_projects WHERE is_published = 1 AND COALESCE(project_scope, 'central') = 'central' ORDER BY academic_year DESC, semester DESC, id DESC LIMIT 1")->fetch();

$hasBanner = !empty($s['home_banner_image']) && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $s['home_banner_image']));
$heroStyle = $hasBanner ? ' style="background-image:url(\'' . e($s['home_banner_image']) . '\');"' : '';

render_head('หน้าแรก', '');
?>
<body>
<?php render_public_navbar('home'); ?>

<!-- Hero Section -->
<section class="hero <?= $hasBanner ? 'has-banner' : '' ?>"<?= $heroStyle ?>>
    <?php if ($hasBanner): ?>
        <div class="hero-overlay"></div>
    <?php endif; ?>
    <div class="hero-pattern"></div>

    <div class="container hero-inner">
        <div>
            <div class="hero-pill">
                <?= svg_icon('school', 16) ?>
                <span><?= e($s['home_badge']) ?></span>
            </div>
            <h1 class="hero-title"><?= e($s['home_title']) ?></h1>
            <p class="hero-subtitle"><?= e($s['home_subtitle']) ?></p>

            <div class="hero-actions">
                <?php if (is_student_logged_in()): ?>
                    <a href="student_dashboard.php" class="btn btn-accent btn-lg">
                        <?= svg_icon('chart', 18) ?> เปิดดูผลสอบของฉัน
                    </a>
                <?php else: ?>
                    <a href="student_login.php" class="btn btn-accent btn-lg">
                        <?= svg_icon('login', 18) ?> เข้าสู่ระบบตรวจสอบผลสอบ
                    </a>
                <?php endif; ?>
                <a href="teacher_login.php" class="btn btn-ghost-light btn-lg">
                    <?= svg_icon('book', 18) ?> สำหรับครูผู้สอน
                </a>
                <a href="admin_login.php" class="btn btn-ghost-light btn-lg">
                    <?= svg_icon('shield', 18) ?> สำหรับฝ่ายวิชาการ
                </a>
            </div>
        </div>

        <div class="hero-school-card">
            <?= render_school_logo($s, '', 'logo-lg') ?>
            <h3><?= e($s['school_name']) ?></h3>
            <?php if (!empty($s['school_id'])): ?>
                <p style="margin-top:4px; opacity:0.82;">รหัสสถานศึกษา สพฐ. <?= e($s['school_id']) ?></p>
            <?php endif; ?>
            <div class="hero-latest-term">
                <?php if ($latestProject): ?>
                    ประกาศผลล่าสุด: <?= e($latestProject['project_name']) ?> (<?= e($latestProject['semester']) ?>/<?= e($latestProject['academic_year']) ?>)
                <?php else: ?>
                    พร้อมเปิดให้บริการตรวจสอบผลการสอบออนไลน์
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Stats Strip -->
<?php if (($s['home_show_stats'] ?? '1') === '1'): ?>
<section class="stats-strip">
    <div class="container">
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><?= svg_icon('clipboard', 24) ?></div>
                <div>
                    <div class="stat-value"><?= number_format($publishedProjectsCount) ?></div>
                    <div class="stat-label">โครงการสอบที่ประกาศผล</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon blue"><?= svg_icon('book', 24) ?></div>
                <div>
                    <div class="stat-value"><?= number_format($subjectsCount) ?></div>
                    <div class="stat-label">รายวิชาที่จัดสอบ</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green"><?= svg_icon('users', 24) ?></div>
                <div>
                    <div class="stat-value"><?= number_format($studentsCount) ?></div>
                    <div class="stat-label">นักเรียนในระบบ</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon gold"><?= svg_icon('award', 24) ?></div>
                <div>
                    <div class="stat-value"><?= number_format($resultsCount) ?></div>
                    <div class="stat-label">รายการผลคะแนนทั้งหมด</div>
                </div>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<main class="section">
    <div class="container">
        <?php render_flash(); ?>

        <!-- Announcement Box -->
        <?php if (($s['home_announcement_enabled'] ?? '1') === '1' && trim((string)$s['home_announcement_body']) !== ''): ?>
        <div class="card announcement-card">
            <div class="card-header">
                <h2><?= svg_icon('bell', 19) ?> <?= e($s['home_announcement_title']) ?></h2>
            </div>
            <div class="card-body">
                <div class="announcement-body"><?= e($s['home_announcement_body']) ?></div>
            </div>
        </div>
        <?php endif; ?>

        <!-- 3-Step Guide -->
        <div style="margin-top:8px;">
            <h2 style="font-size:20px; color:var(--primary); display:flex; align-items:center; gap:9px;">
                <?= svg_icon('info', 20) ?> ขั้นตอนการตรวจสอบผลการสอบออนไลน์
            </h2>
            <div class="steps-grid">
                <div class="step-card">
                    <div class="step-num">1</div>
                    <h3>เข้าสู่ระบบด้วยรหัสนักเรียน</h3>
                    <p>คลิกปุ่ม "เข้าสู่ระบบตรวจสอบผลสอบ" และกรอกรหัสประจำตัวนักเรียนตามรูปแบบที่โรงเรียนกำหนด</p>
                </div>
                <div class="step-card">
                    <div class="step-num">2</div>
                    <h3>ตรวจสอบคะแนนและกราฟวิเคราะห์</h3>
                    <p>ดูผลคะแนนสอบครบทุกรายวิชา ค่าร้อยละ ระดับผลการประเมิน และเปรียบเทียบกับค่าเฉลี่ยระดับชั้น</p>
                </div>
                <div class="step-card">
                    <div class="step-num">3</div>
                    <h3>ดูผลย้อนหลังและพิมพ์ใบรายงาน</h3>
                    <p>สลับดูประวัติผลสอบย้อนหลังได้ทุกภาคเรียนและปีการศึกษา พร้อมสั่งพิมพ์หรือบันทึกเป็น PDF ได้ทันที</p>
                </div>
            </div>
        </div>
    </div>
</main>

<?php render_public_footer(); ?>

