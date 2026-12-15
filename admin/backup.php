<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/backup_helper.php';

require_admin('../');
$admin = current_admin();
$adminUser = (string)($admin['username'] ?? 'admin');
$pdo = db();

// ดาวน์โหลดไฟล์สำรองข้อมูลจาก data/backups/ (GET)
if (isset($_GET['download'])) {
    $dlFile = basename((string)$_GET['download']);
    if (!preg_match('/^[a-zA-Z0-9_\-\.]+\.(zip|sqlite)$/i', $dlFile)) {
        set_flash('error', 'ชื่อไฟล์สำรองข้อมูลไม่ถูกต้อง');
        redirect('backup.php');
    }
    $fullPath = portal_backup_dir() . DIRECTORY_SEPARATOR . $dlFile;
    if (!is_file($fullPath)) {
        set_flash('error', 'ไม่พบไฟล์สำรองข้อมูลที่ต้องการดาวน์โหลด');
        redirect('backup.php');
    }

    if (ob_get_level() > 0) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
    }
    db_log_audit('backup_download', $dlFile, 'ดาวน์โหลดไฟล์สำรองข้อมูลทั้งระบบ');
    $isZip = (bool)preg_match('/\.zip$/i', $dlFile);
    header('Content-Type: ' . ($isZip ? 'application/zip' : 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . $dlFile . '"');
    header('Content-Length: ' . (string)filesize($fullPath));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    readfile($fullPath);
    exit;
}

// จัดการคำสั่ง POST (สร้างสำรอง / ดาวน์โหลดทันที / กู้คืน / ลบ)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ) กรุณาลองใหม่');
        redirect('backup.php');
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_snapshot' || $action === 'create_and_download') {
        $label = trim((string)($_POST['backup_label'] ?? 'manual'));
        if ($label === '') $label = 'manual';
        $res = create_portal_backup_zip($label, $adminUser);
        if (!$res['ok']) {
            set_flash('error', (string)$res['error']);
            redirect('backup.php');
        }

        if ($action === 'create_and_download') {
            db_log_audit('backup_snapshot', (string)$res['filename'], 'สร้างและดาวน์โหลดไฟล์สำรองข้อมูล (' . format_bytes_human((int)$res['size']) . ')');
            redirect('backup.php?download=' . rawurlencode((string)$res['filename']));
        }
        db_log_audit('backup_snapshot', (string)$res['filename'], 'สร้างจุดสำรองข้อมูลบนเซิร์ฟเวอร์ (' . format_bytes_human((int)$res['size']) . ')');
        set_flash('success', 'สร้างจุดสำรองข้อมูล ' . $res['filename'] . ' (' . format_bytes_human((int)$res['size']) . ') เรียบร้อยแล้ว');
        redirect('backup.php');
    } elseif ($action === 'restore_server') {
        $targetFile = basename((string)($_POST['filename'] ?? ''));
        if (!preg_match('/^[a-zA-Z0-9_\-\.]+\.(zip|sqlite)$/i', $targetFile)) {
            set_flash('error', 'ชื่อไฟล์สำรองข้อมูลไม่ถูกต้อง');
            redirect('backup.php');
        }
        $fullPath = portal_backup_dir() . DIRECTORY_SEPARATOR . $targetFile;
        $res = restore_portal_backup($fullPath, $adminUser);
        if (!$res['ok']) {
            set_flash('error', (string)$res['error']);
        } else {
            db_log_audit('backup_restore', $targetFile, 'กู้คืนข้อมูลจากจุดสำรองบนเซิร์ฟเวอร์ (สำรองเดิมที่ ' . (string)$res['safety_backup'] . ')');
            set_flash('success', "กู้คืนข้อมูลจาก {$targetFile} เรียบร้อยแล้ว (ระบบได้สำรองข้อมูลเดิมเก็บไว้ที่ {$res['safety_backup']} อัตโนมัติ)");
        }
        redirect('backup.php');
    } elseif ($action === 'restore_upload') {
        if (!isset($_FILES['backup_file']) || ($_FILES['backup_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            set_flash('error', 'กรุณาเลือกไฟล์สำรองข้อมูล (.zip หรือ .sqlite) ที่ต้องการกู้คืน');
            redirect('backup.php');
        }
        $tmpPath = (string)$_FILES['backup_file']['tmp_name'];
        $res = restore_portal_backup($tmpPath, $adminUser);
        if (!$res['ok']) {
            set_flash('error', (string)$res['error']);
        } else {
            db_log_audit('backup_restore', basename((string)($_FILES['backup_file']['name'] ?? 'upload')), 'อัปโหลดและกู้คืนข้อมูล (สำรองเดิมที่ ' . (string)$res['safety_backup'] . ')');
            set_flash('success', "อัปโหลดและกู้คืนข้อมูลเรียบร้อยแล้ว (สำรองข้อมูลก่อนกู้คืนเก็บไว้ที่ {$res['safety_backup']} และกู้คืนไฟล์สื่อ/รูปภาพ {$res['restored_files']} ไฟล์)");
        }
        redirect('backup.php');
    } elseif ($action === 'delete_snapshot') {
        $targetFile = basename((string)($_POST['filename'] ?? ''));
        if (preg_match('/^[a-zA-Z0-9_\-\.]+\.(zip|sqlite)$/i', $targetFile)) {
            $fullPath = portal_backup_dir() . DIRECTORY_SEPARATOR . $targetFile;
            if (is_file($fullPath)) {
                @unlink($fullPath);
                set_flash('success', "ลบจุดสำรองข้อมูล {$targetFile} เรียบร้อยแล้ว");
            }
        }
        redirect('backup.php');
    }
}

$backups = list_portal_backups();
$dbSize  = (int)@filesize(portal_db_path());
$cntStu  = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$cntProj = (int)$pdo->query('SELECT COUNT(*) FROM exam_projects')->fetchColumn();
$cntRes  = (int)$pdo->query('SELECT COUNT(*) FROM exam_results')->fetchColumn();
$cntGrd  = (int)$pdo->query('SELECT COUNT(*) FROM grade_records')->fetchColumn();

render_admin_layout_start('สำรองและกู้คืนข้อมูลระบบ (Backup & Restore)', 'backup');
?>

<div class="stats-grid" style="margin-bottom:20px;">
    <div class="stat-card">
        <div class="stat-icon"><?= svg_icon('database', 24) ?></div>
        <div>
            <div class="stat-value"><?= e(format_bytes_human($dbSize)) ?></div>
            <div class="stat-label">ขนาดฐานข้อมูลหลัก (portal.sqlite)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue"><?= svg_icon('shield', 24) ?></div>
        <div>
            <div class="stat-value"><?= count($backups) ?> จุด</div>
            <div class="stat-label">จุดสำรองข้อมูลบนเซิร์ฟเวอร์</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><?= svg_icon('users', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($cntStu) ?></div>
            <div class="stat-label">นักเรียนในระบบ · <?= number_format($cntProj) ?> โครงการสอบ</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon gold"><?= svg_icon('grade', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($cntRes) ?> / <?= number_format($cntGrd) ?></div>
            <div class="stat-label">ผลสอบ / รายการเกรด ปพ.5</div>
        </div>
    </div>
</div>

<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap:18px; margin-bottom:22px;">
    <!-- 1. สร้างสำรองข้อมูลและดาวน์โหลด -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('download', 18) ?> 1. สำรองข้อมูลระบบทั้งหมด (Full Backup)</h2>
        </div>
        <div class="card-body">
            <p style="margin:0 0 14px; font-size:13.5px; color:var(--text-muted); line-height:1.65;">
                ระบบจะทำ <strong>SQLite WAL Checkpoint</strong> ก่อนแพ็กไฟล์ฐานข้อมูล <code>portal.sqlite</code>, โลโก้/แบนเนอร์ (<code>uploads/</code>) และภาพประกอบข้อสอบ (<code>data/exam_media/</code>) รวมเป็นไฟล์ <strong>.ZIP</strong> เดียวอย่างสมบูรณ์ ควรดาวน์โหลดเก็บลงเครื่องคอมพิวเตอร์หรือ Google Drive เป็นประจำทุกสัปดาห์หรือก่อนปิดภาคเรียน
            </p>
            <form method="post" action="backup.php">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label class="form-label">ป้ายกำกับชุดสำรอง (ภาษาอังกฤษ/ตัวเลข)</label>
                    <input type="text" name="backup_label" class="form-control" value="manual" placeholder="เช่น term1_2569 หรือ before_exam">
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <button type="submit" name="action" value="create_and_download" class="btn btn-primary">
                        <?= svg_icon('download', 15) ?> สำรองและดาวน์โหลดลงเครื่องทันที (.ZIP)
                    </button>
                    <button type="submit" name="action" value="create_snapshot" class="btn btn-secondary">
                        <?= svg_icon('save', 15) ?> สร้าง Snapshot เก็บบนเซิร์ฟเวอร์
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- 2. กู้คืนข้อมูลจากไฟล์อัปโหลด -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('upload', 18) ?> 2. กู้คืนข้อมูลจากไฟล์สำรอง (Restore)</h2>
        </div>
        <div class="card-body">
            <div class="alert alert-warning" style="margin-bottom:14px; font-size:13px;">
                <?= svg_icon('alert', 16) ?>
                <div>ก่อนเขียนทับข้อมูลปัจจุบัน ระบบจะ<strong>สร้างจุดสำรองความปลอดภัย (pre_restore)</strong> ให้อัตโนมัติทุกครั้ง เพื่อให้สามารถย้อนกลับได้หากกู้คืนผิดไฟล์</div>
            </div>
            <form method="post" action="backup.php" enctype="multipart/form-data" onsubmit="return confirm('ยืนยันการกู้คืนฐานข้อมูลจากไฟล์ที่เลือก? (ระบบจะสำรองข้อมูลเดิมเก็บไว้ให้อัตโนมัติก่อนกู้คืน)');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="restore_upload">
                <div class="form-group">
                    <label class="form-label">เลือกไฟล์สำรองข้อมูล (.zip หรือ .sqlite)</label>
                    <input type="file" name="backup_file" class="form-control" accept=".zip,.sqlite" required>
                </div>
                <button type="submit" class="btn btn-warning">
                    <?= svg_icon('upload', 15) ?> อัปโหลดและกู้คืนข้อมูลทันที
                </button>
            </form>
        </div>
    </div>
</div>

<!-- 3. ประวัติจุดสำรองข้อมูลบนเซิร์ฟเวอร์ -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('history', 18) ?> จุดสำรองข้อมูลที่เก็บบนเซิร์ฟเวอร์ (data/backups — ปิดกั้นการเข้าถึงจากภายนอก 100%)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ชื่อไฟล์สำรองข้อมูล</th>
                    <th class="text-center" style="width:130px;">ประเภท</th>
                    <th class="text-center" style="width:110px;">ขนาดไฟล์</th>
                    <th style="width:190px;">วัน-เวลาที่สำรอง</th>
                    <th class="text-center" style="width:280px;">จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($backups)): ?>
                    <tr>
                        <td colspan="5" class="text-center" style="padding:34px 16px; color:var(--text-muted);">
                            ยังไม่มีจุดสำรองข้อมูลบนเซิร์ฟเวอร์ กดปุ่ม <strong>สร้าง Snapshot</strong> ด้านบนเพื่อเริ่มสำรองข้อมูลครั้งแรก
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($backups as $bk): ?>
                        <?php
                        $fn = (string)$bk['filename'];
                        if (strpos($fn, 'pre_promotion') !== false) {
                            $typeLabel = 'ก่อนเลื่อนชั้นปี';
                            $typeCls   = 'badge-fair';
                        } elseif (strpos($fn, 'pre_restore') !== false) {
                            $typeLabel = 'ก่อนกู้คืนข้อมูล';
                            $typeCls   = 'badge-pass';
                        } else {
                            $typeLabel = 'สำรองปกติ';
                            $typeCls   = 'badge-published';
                        }
                        ?>
                        <tr>
                            <td><strong><?= e($fn) ?></strong></td>
                            <td class="text-center"><span class="badge <?= e($typeCls) ?>"><?= e($typeLabel) ?></span></td>
                            <td class="text-center"><?= e(format_bytes_human((int)$bk['size'])) ?></td>
                            <td><?= e(format_thai_datetime((string)$bk['created_at'])) ?></td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:center;">
                                    <a href="backup.php?download=<?= rawurlencode($fn) ?>" class="btn btn-primary btn-sm">
                                        <?= svg_icon('download', 13) ?> ดาวน์โหลด
                                    </a>
                                    <form method="post" action="backup.php" style="display:inline;" onsubmit="return confirm('ยืนยันกู้คืนข้อมูลกลับไปยังจุดสำรอง <?= e($fn) ?> ?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="restore_server">
                                        <input type="hidden" name="filename" value="<?= e($fn) ?>">
                                        <button type="submit" class="btn btn-secondary btn-sm">กู้คืนจุดนี้</button>
                                    </form>
                                    <form method="post" action="backup.php" style="display:inline;" onsubmit="return confirm('ลบไฟล์สำรอง <?= e($fn) ?> ออกจากเซิร์ฟเวอร์?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_snapshot">
                                        <input type="hidden" name="filename" value="<?= e($fn) ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">ลบ</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_admin_layout_end(); ?>

