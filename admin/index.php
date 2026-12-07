<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo = db();
$projectsTotal = (int)$pdo->query('SELECT COUNT(*) FROM exam_projects')->fetchColumn();
$projectsPub   = (int)$pdo->query('SELECT COUNT(*) FROM exam_projects WHERE is_published = 1')->fetchColumn();
$subjectsTotal = (int)$pdo->query('SELECT COUNT(*) FROM exam_subjects')->fetchColumn();
$studentsTotal = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$resultsTotal  = (int)$pdo->query('SELECT COUNT(*) FROM exam_results')->fetchColumn();

$recentLogs = $pdo->query('SELECT * FROM import_logs ORDER BY id DESC LIMIT 8')->fetchAll();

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
            <div class="stat-value"><?= number_format($subjectsTotal) ?></div>
            <div class="stat-label">รายวิชาทั้งหมด</div>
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

<!-- ทางลัดขั้นตอนการทำงานแบบ BookMark 2551 -->
<div class="steps-grid" style="margin:0 0 22px;">
    <div class="step-card">
        <div class="step-num">1</div>
        <h3>นำเข้าฐานข้อมูลสำหรับเว็บ (.STDB)</h3>
        <p style="margin-bottom:14px;">อัปโหลดไฟล์จากเมนู 5 ของโปรแกรม StudentTest ได้ทั้ง DB ตั้งต้นของโรงเรียน และ DB ผลสอบทีละการสอบ โดยเก็บประวัติทุกภาคเรียนไว้ครบถ้วน</p>
        <a href="import.php" class="btn btn-primary btn-sm"><?= svg_icon('upload', 15) ?> ไปหน้านำเข้า .STDB</a>
    </div>
    <div class="step-card">
        <div class="step-num">2</div>
        <h3>ตรวจสอบและประกาศผลสอบ</h3>
        <p style="margin-bottom:14px;">เลือกเปิดหรือปิดการประกาศผลของแต่ละโครงการสอบ และค้นหาตรวจสอบคะแนนรายบุคคลได้ทันที</p>
        <a href="projects.php" class="btn btn-secondary btn-sm"><?= svg_icon('clipboard', 15) ?> จัดการโครงการสอบ</a>
    </div>
    <div class="step-card">
        <div class="step-num">3</div>
        <h3>ปรับแต่งหน้าเว็บและธีมสีโรงเรียน</h3>
        <p style="margin-bottom:14px;">ตั้งค่าชื่อโรงเรียน โลโก้ ธีมสี ข้อความหน้าแรก หน้า Login นักเรียน และตัวเลือกการแสดงผลหน้าภายในนักเรียน</p>
        <a href="settings.php" class="btn btn-secondary btn-sm"><?= svg_icon('palette', 15) ?> ตั้งค่าหน้าเว็บ</a>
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

