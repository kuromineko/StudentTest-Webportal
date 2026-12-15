<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/backup_helper.php';
require_admin('../');

$pdo = db();
$projectsTotal      = (int)$pdo->query("SELECT COUNT(*) FROM exam_projects WHERE COALESCE(project_scope, 'central') = 'central'")->fetchColumn();
$projectsPub        = (int)$pdo->query("SELECT COUNT(*) FROM exam_projects WHERE is_published = 1 AND COALESCE(project_scope, 'central') = 'central'")->fetchColumn();
$masterSubj         = (int)$pdo->query('SELECT COUNT(*) FROM subjects')->fetchColumn();
$teachersTotal      = (int)$pdo->query('SELECT COUNT(*) FROM teachers')->fetchColumn();
$studentsTotal      = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$resultsTotal       = (int)$pdo->query("SELECT COUNT(*) FROM exam_results er INNER JOIN exam_projects ep ON ep.id = er.portal_project_id WHERE COALESCE(ep.project_scope, 'central') = 'central'")->fetchColumn();
$gradeTotal         = (int)$pdo->query('SELECT COUNT(*) FROM grade_structures')->fetchColumn();
$gradePending       = (int)$pdo->query('SELECT COUNT(*) FROM grade_structures WHERE is_published = 0')->fetchColumn();
$examPendingReview  = (int)$pdo->query("SELECT COUNT(*) FROM exam_subjects es INNER JOIN exam_projects ep ON ep.id = es.portal_project_id WHERE es.submission_status = 'submitted' AND COALESCE(ep.project_scope, 'central') = 'central'")->fetchColumn();
$annActive          = (int)$pdo->query('SELECT COUNT(*) FROM announcements WHERE is_active = 1')->fetchColumn();
$homeroomTotal      = (int)$pdo->query('SELECT COUNT(*) FROM homeroom_advisors')->fetchColumn();
$saStaffTotal       = (int)$pdo->query('SELECT COUNT(*) FROM student_affairs_staff')->fetchColumn();

$recentLogs = $pdo->query('SELECT * FROM import_logs ORDER BY id DESC LIMIT 8')->fetchAll();

// ===================== Security & Database Health Check (v2.12.0) =====================
$sHealth         = get_settings();
$admMe           = current_admin();
$secWarnings     = [];
$secGood         = [];
$isHttpsNow      = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
$isLocalHostNow  = in_array(strtolower((string)($_SERVER['SERVER_NAME'] ?? '')), ['localhost', '127.0.0.1', '::1'], true);
if ($isHttpsNow) {
    $secGood[] = 'HTTPS + HSTS เปิดใช้งาน';
} elseif (!$isLocalHostNow) {
    $secWarnings[] = 'เว็บไซต์กำลังเปิดผ่าน HTTP — แนะนำเปิดใช้ HTTPS (หรือ Cloudflare Tunnel) เพื่อความปลอดภัยของข้อมูล PDPA และการเปิดกล้องสดตรวจ OMR';
}

// ตรวจสอบรหัสผ่านฝ่ายวิชาการเริ่มต้นที่คาดเดาง่าย
$admHashStmt = $pdo->prepare('SELECT password_hash FROM admins WHERE id = :id LIMIT 1');
$admHashStmt->execute([':id' => (int)($admMe['id'] ?? 0)]);
$admHashRow = (string)($admHashStmt->fetchColumn() ?: '');
$weakPasses = ['1234', '123456', 'admin', 'password', 'admin1234'];
$hasWeakAdmPass = false;
foreach ($weakPasses as $wp) {
    if ($admHashRow !== '' && verify_portal_password($wp, $admHashRow)) {
        $hasWeakAdmPass = true;
        break;
    }
}
if ($hasWeakAdmPass) {
    $secWarnings[] = 'บัญชีฝ่ายวิชาการปัจจุบันใช้รหัสผ่านเริ่มต้นที่คาดเดาง่าย — แนะนำเปลี่ยนรหัสผ่านที่เมนู "ตั้งค่า -> บัญชี & ความปลอดภัย"';
} else {
    $secGood[] = 'รหัสผ่านแอดมินปลอดภัย';
}

// ตรวจสอบ .htaccess ป้องกันโฟลเดอร์ data/
if (is_file(ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . '.htaccess')) {
    $secGood[] = 'ป้องกัน data/ (.htaccess)';
} else {
    $secWarnings[] = 'ไม่พบไฟล์ data/.htaccess ป้องกันการเข้าถึงฐานข้อมูลโดยตรง';
}

// ตรวจสอบอายุไฟล์สำรองข้อมูลล่าสุด
$allBackups = list_portal_backups();
if (empty($allBackups)) {
    $secWarnings[] = 'ยังไม่มีจุดสำรองข้อมูล (.ZIP) บนเซิร์ฟเวอร์ — แนะนำสร้างสำรองข้อมูลอย่างน้อยสัปดาห์ละ 1 ครั้ง';
} else {
    $latestBkMtime = (int)($allBackups[0]['mtime'] ?? 0);
    $daysSinceBk   = $latestBkMtime > 0 ? (int)floor((time() - $latestBkMtime) / 86400) : 999;
    if ($daysSinceBk > 14) {
        $secWarnings[] = "ไฟล์สำรองข้อมูลล่าสุดผ่านมาแล้ว {$daysSinceBk} วัน — แนะนำสำรองข้อมูลเพิ่มในเมนูสำรอง & กู้คืนข้อมูล";
    } else {
        $secGood[] = 'สำรองข้อมูลล่าสุดไม่เกิน 14 วัน';
    }
}

$idleMinCfg = (int)($sHealth['security_session_timeout_min'] ?? 60);
$secGood[]  = $idleMinCfg > 0 ? "ล็อกเซสชันอัตโนมัติ {$idleMinCfg} นาที" : 'ปิดการล็อกเซสชันอัตโนมัติ';
$dbSizeNow  = (int)@filesize(portal_db_path());
$walMode    = strtoupper((string)$pdo->query('PRAGMA journal_mode')->fetchColumn());
$schemaVer  = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
$auditCnt   = (int)$pdo->query('SELECT COUNT(*) FROM security_audit_logs')->fetchColumn();

render_admin_layout_start('ภาพรวมระบบ (Dashboard)', 'dashboard');
?>

<div class="stats-grid" style="margin-bottom:22px;">
    <div class="stat-card">
        <div class="stat-icon"><?= svg_icon('clipboard', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($projectsTotal) ?></div>
            <div class="stat-label">โครงการสอบ (ประกาศผลแล้ว <?= number_format($projectsPub) ?>)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue"><?= svg_icon('book', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($masterSubj) ?> / <?= number_format($teachersTotal) ?></div>
            <div class="stat-label">รายวิชาในคลัง / ครูผู้สอน</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><?= svg_icon('users', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($studentsTotal) ?></div>
            <div class="stat-label">นักเรียนในระบบ</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon gold"><?= svg_icon('award', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($resultsTotal) ?></div>
            <div class="stat-label">รายการผลคะแนนที่นำเข้า</div>
        </div>
    </div>
</div>

<!-- แถบตรวจสุขภาพฐานข้อมูลและความปลอดภัยระบบ (Security & SQLite Health Check) -->
<div class="card" style="margin-bottom:22px; border-left:4px solid <?= empty($secWarnings) ? '#15803D' : '#D97706' ?>;">
    <div class="card-body" style="padding:14px 20px;">
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <strong style="color:var(--primary); font-size:14.5px; display:inline-flex; align-items:center; gap:6px;">
                    <?= svg_icon('shield', 16) ?> สถานะความปลอดภัย &amp; ฐานข้อมูล SQLite
                </strong>
                <span class="badge <?= empty($secWarnings) ? 'badge-published' : 'badge-fair' ?>">
                    <?= empty($secWarnings) ? 'ผ่านเกณฑ์ความปลอดภัยครบถ้วน' : ('พบข้อแนะนำ ' . count($secWarnings) . ' รายการ') ?>
                </span>
                <span style="font-size:12.5px; color:var(--text-muted);">
                    SQLite <?= e($walMode) ?> (Schema v<?= $schemaVer ?> · <?= e(format_bytes_human($dbSizeNow)) ?>) · บันทึก Audit <?= number_format($auditCnt) ?> รายการ
                </span>
            </div>
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                <a href="evaluations.php#securityAuditLog" class="btn btn-secondary btn-sm"><?= svg_icon('history', 13) ?> บันทึกความปลอดภัย (Audit Log)</a>
                <a href="settings.php#tab-account" class="btn btn-secondary btn-sm"><?= svg_icon('settings', 13) ?> ตั้งค่าความปลอดภัย</a>
                <a href="backup.php" class="btn btn-secondary btn-sm"><?= svg_icon('database', 13) ?> สำรองข้อมูล</a>
            </div>
        </div>
        <?php if (!empty($secWarnings)): ?>
            <ul style="margin:10px 0 0; padding-left:20px; font-size:13px; color:#92400E; line-height:1.65;">
                <?php foreach ($secWarnings as $w): ?>
                    <li><?= e($w) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <div style="margin-top:8px; display:flex; gap:6px; flex-wrap:wrap;">
                <?php foreach ($secGood as $g): ?>
                    <span class="badge badge-draft" style="font-weight:500;"><?= e($g) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ทางลัดหมวดงานหลักของฝ่ายวิชาการ -->
<div class="steps-grid" style="margin:0 0 22px; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr));">
    <div class="step-card">
        <div class="step-num">1</div>
        <h3>ข้อมูลพื้นฐาน &amp; ลงทะเบียนเรียน</h3>
        <p style="margin-bottom:14px;">สร้างกลุ่มสาระการเรียนรู้ เพิ่มรายวิชา ครู นักเรียน และลงทะเบียนรายวิชาประจำห้องเรียน (ใช้งานอยู่ <?= number_format($annActive) ?> ประกาศ)</p>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="master_data.php" class="btn btn-primary btn-sm"><?= svg_icon('users', 14) ?> กลุ่มสาระ/วิชา/ครู/นร.</a>
            <a href="course_registration.php" class="btn btn-success btn-sm"><?= svg_icon('clipboard', 14) ?> ลงทะเบียนเรียน</a>
            <a href="homeroom.php" class="btn btn-secondary btn-sm"><?= svg_icon('users', 14) ?> ครูที่ปรึกษา<?= $homeroomTotal > 0 ? ' (' . $homeroomTotal . ')' : '' ?></a>
            <a href="student_affairs.php" class="btn btn-secondary btn-sm"><?= svg_icon('shield', 14) ?> <?= e(student_affairs_dept_name()) ?><?= $saStaffTotal > 0 ? ' (' . $saStaffTotal . ')' : '' ?></a>
            <a href="announcements.php" class="btn btn-secondary btn-sm"><?= svg_icon('megaphone', 14) ?> ประกาศข่าว</a>
        </div>
    </div>
    <div class="step-card">
        <div class="step-num">2</div>
        <h3>ตารางสอน &amp; ตารางสอบ</h3>
        <p style="margin-bottom:14px;">จัดตารางเรียน จ.–ศ. 8 คาบ (เตือนครูสอนชนคาบอัตโนมัติ) และจัดตารางสอบประจำภาคเรียนพร้อมพิมพ์ A4</p>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="class_timetable.php" class="btn btn-secondary btn-sm"><?= svg_icon('timetable', 14) ?> ตารางสอน</a>
            <a href="exam_schedule.php" class="btn btn-secondary btn-sm"><?= svg_icon('calendar', 14) ?> ตารางสอบ</a>
        </div>
    </div>
    <div class="step-card">
        <div class="step-num">3</div>
        <h3>งานจัดสอบ &amp; รับข้อสอบจากครู</h3>
        <p style="margin-bottom:14px;">เปิดรอบการสอบ ตรวจรับ/อนุมัติข้อสอบที่ครูส่งเข้ามา (รอตรวจรับ <?= number_format($examPendingReview) ?> วิชา) พิมพ์ต้นฉบับข้อสอบและควบคุมการประกาศผล</p>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="projects.php" class="btn <?= $examPendingReview > 0 ? 'btn-success' : 'btn-secondary' ?> btn-sm"><?= svg_icon('clipboard', 14) ?> รับข้อสอบจากครู<?= $examPendingReview > 0 ? ' (' . $examPendingReview . ')' : '' ?></a>
            <a href="import.php" class="btn btn-secondary btn-sm"><?= svg_icon('upload', 14) ?> นำเข้า .STDB</a>
        </div>
    </div>
    <div class="step-card">
        <div class="step-num">4</div>
        <h3>ตัดเกรด ปพ.5 / ปพ.6 &amp; รายงาน</h3>
        <p style="margin-bottom:14px;">ตรวจสอบ/อนุมัติเกรด ปพ.5 (รอตรวจสอบ <?= number_format($gradePending) ?> จาก <?= number_format($gradeTotal) ?> วิชา) และพิมพ์ใบ ปพ.6 / เอกสาร A4</p>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="grade_approval.php" class="btn btn-primary btn-sm"><?= svg_icon('grade', 14) ?> อนุมัติเกรด</a>
            <a href="reports.php" class="btn btn-secondary btn-sm"><?= svg_icon('print', 14) ?> พิมพ์ ปพ.6 / รายงาน A4</a>
        </div>
    </div>
</div>

<!-- ประวัติการนำเข้าข้อมูลล่าสุด -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('history', 19) ?> ประวัติการนำเข้าไฟล์ .STDB ล่าสุด</h2>
        <a href="import.php" class="btn btn-primary btn-sm"><?= svg_icon('upload', 14) ?> นำเข้าไฟล์ใหม่</a>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>วัน-เวลาที่นำเข้า</th>
                    <th>ชื่อไฟล์</th>
                    <th>ผู้นำเข้า</th>
                    <th class="text-center">โครงการ</th>
                    <th class="text-center">รายวิชา</th>
                    <th class="text-center">นักเรียน</th>
                    <th class="text-center">ผลคะแนน</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentLogs)): ?>
                    <tr>
                        <td colspan="7" class="text-center" style="padding:30px; color:var(--text-muted);">
                            ยังไม่มีประวัติการนำเข้าไฟล์ .STDB กดปุ่ม "นำเข้าไฟล์ใหม่" เพื่อเริ่มต้น
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentLogs as $log): ?>
                        <tr>
                            <td><?= e(format_thai_datetime($log['imported_at'])) ?></td>
                            <td><strong><?= e($log['file_name']) ?></strong></td>
                            <td><?= e($log['imported_by']) ?></td>
                            <td class="text-center"><?= number_format((int)$log['projects_count']) ?></td>
                            <td class="text-center"><?= number_format((int)$log['subjects_count']) ?></td>
                            <td class="text-center"><?= number_format((int)$log['students_count']) ?></td>
                            <td class="text-center"><strong><?= number_format((int)$log['results_count']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_admin_layout_end(); ?>

