<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/importer.php';
require_admin('../');

$admin = current_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('import.php');
    }

    if (!isset($_FILES['stdb_file']) || $_FILES['stdb_file']['error'] !== UPLOAD_ERR_OK) {
        set_flash('error', 'กรุณาเลือกไฟล์ฐานข้อมูล .STDB ก่อนกดนำเข้า');
        redirect('import.php');
    }

    $origName = (string)$_FILES['stdb_file']['name'];
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if ($ext !== 'stdb') {
        set_flash('error', 'รองรับเฉพาะไฟล์นามสกุล .STDB ที่ได้จากโปรแกรม StudentTest เท่านั้น');
        redirect('import.php');
    }

    $syncSchool = !empty($_POST['sync_school']);
    $publishNow = !empty($_POST['publish_now']);

    $res = import_stdb_file(
        (string)$_FILES['stdb_file']['tmp_name'],
        $origName,
        $admin['username'] ?? 'admin',
        $syncSchool,
        $publishNow
    );

    if ($res['ok']) {
        if (($res['package_type'] ?? '') === 'WEB_BASE_ONLY' || ((int)$res['projects_count'] === 0 && (int)$res['results_count'] === 0)) {
            $msg = "นำเข้าฐานข้อมูลตั้งต้นสำหรับเว็บ '{$origName}' สำเร็จแล้ว!\n"
                 . "- อัปเดตรายชื่อนักเรียนสำหรับเข้าสู่ระบบ: {$res['students_count']} คน";
            if ($res['school_synced']) {
                $msg .= "\n- อัปเดตชื่อสถานศึกษาและโลโก้จากไฟล์ .STDB แล้ว";
            }
            $msg .= "\n- ขั้นตอนถัดไป: สามารถอัปโหลดไฟล์ .STDB ของแต่ละโครงการสอบจากเมนู 5 เพิ่มเติมได้ทุกเมื่อ";
        } else {
            $msg = "นำเข้าไฟล์ผลสอบสำหรับเว็บ '{$origName}' สำเร็จแล้ว!\n"
                 . "- โครงการสอบ: {$res['projects_count']} โครงการ | รายวิชา: {$res['subjects_count']} วิชา\n"
                 . "- นักเรียน: {$res['students_count']} คน | ผลคะแนนที่บันทึก: {$res['results_count']} รายการ";
            if ($res['school_synced']) {
                $msg .= "\n- อัปเดตชื่อสถานศึกษาและโลโก้จากไฟล์ .STDB แล้ว";
            }
        }
        set_flash('success', $msg);
    } else {
        set_flash('error', $res['error']);
    }

    redirect('import.php');
}

$logs = db()->query('SELECT * FROM import_logs ORDER BY id DESC LIMIT 20')->fetchAll();

render_admin_layout_start('นำเข้าไฟล์ฐานข้อมูล (.STDB)', 'import');
?>

<div class="card" style="margin-bottom:22px;">
    <div class="card-header">
        <h2><?= svg_icon('upload', 19) ?> อัปโหลดไฟล์ .STDB จากโปรแกรม StudentTest</h2>
    </div>
    <div class="card-body">
        <div class="alert alert-info" style="margin-bottom:18px;">
            <?= svg_icon('shield', 18) ?>
            <div>
                <strong>เพื่อความปลอดภัย ระบบรับเฉพาะไฟล์ .STDB สำหรับเว็บจากเมนู 5 เท่านั้น</strong><br>
                ส่งออกจากโปรแกรม StudentTest เมนู <strong>"5. ส่งออกฐานข้อมูลสำหรับเว็บ"</strong> โดยรองรับทั้ง <strong>1) DB ตั้งต้นของโรงเรียน</strong> (ข้อมูลโรงเรียน โลโก้ และรายชื่อนักเรียน) <strong>2) DB แยกรายการสอบ</strong> (อัปโหลดทีละการสอบ) และ <strong>3) DB รวมทุกการสอบ</strong> (ระบบจะปฏิเสธไฟล์ฐานข้อมูลหลักของโรงเรียนและไฟล์ของครูโดยอัตโนมัติ และเก็บประวัติคะแนนย้อนหลังทุกภาคเรียนไว้ครบถ้วน)
            </div>
        </div>

        <form method="post" action="import.php" enctype="multipart/form-data">
            <?= csrf_field() ?>

            <div class="dropzone" id="stdbDropzone">
                <div class="dropzone-icon"><?= svg_icon('database', 28) ?></div>
                <h3 style="font-size:17px; color:var(--primary); margin-bottom:6px;">คลิกเพื่อเลือกไฟล์ .STDB หรือลากไฟล์มาวางที่นี่</h3>
                <p style="margin:0; color:var(--text-muted); font-size:13.5px;">รองรับไฟล์ Web-Export (*.STDB) ทั้งแบบ DB ตั้งต้น, แยกรายการสอบ และรวมทุกการสอบ</p>
                <div id="stdbFileName" class="dropzone-filename"></div>
                <input type="file" id="stdbFileInput" name="stdb_file" accept=".STDB,.stdb" style="display:none;" required>
            </div>

            <div style="margin-top:18px; padding:16px; background:var(--surface-soft); border:1px solid var(--border); border-radius:var(--radius-sm);">
                <label class="checkbox-row">
                    <input type="checkbox" name="sync_school" value="1" checked>
                    <span><strong>อัปเดตชื่อสถานศึกษา, รหัส สพฐ., ที่อยู่ และโลโก้โรงเรียน</strong> จากไฟล์ .STDB นี้ด้วย</span>
                </label>
                <label class="checkbox-row" style="margin-bottom:0;">
                    <input type="checkbox" name="publish_now" value="1" checked>
                    <span><strong>ประกาศผลสอบให้นักเรียนดูออนไลน์ได้ทันที</strong> (หากไม่ติ๊ก จะเก็บเป็นฉบับร่างไว้ให้ฝ่ายวิชาการตรวจก่อน)</span>
                </label>
            </div>

            <div style="margin-top:18px; display:flex; gap:10px;">
                <button type="submit" class="btn btn-primary btn-lg">
                    <?= svg_icon('upload', 18) ?> เริ่มนำเข้าข้อมูล .STDB
                </button>
                <a href="projects.php" class="btn btn-secondary btn-lg">
                    <?= svg_icon('clipboard', 17) ?> ดูรายการโครงการสอบทั้งหมด
                </a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('history', 19) ?> ประวัติการนำเข้าไฟล์ทั้งหมด</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>วัน-เวลา</th>
                    <th>ชื่อไฟล์</th>
                    <th>ผู้นำเข้า</th>
                    <th class="text-center">โครงการ</th>
                    <th class="text-center">รายวิชา</th>
                    <th class="text-center">นักเรียน</th>
                    <th class="text-center">ผลคะแนน</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="7" class="text-center" style="padding:28px; color:var(--text-muted);">ยังไม่มีประวัติการนำเข้าข้อมูล</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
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

