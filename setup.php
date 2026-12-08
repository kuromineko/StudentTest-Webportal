<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/importer.php';

// หากติดตั้งและมีบัญชีฝ่ายวิชาการแล้ว ซ่อนหน้า setup เป็น 404 ทันที (ป้องกัน URL scanning)
if (portal_has_admin()) {
    render_stealth_404();
}

$checks = [
    ['label' => 'PHP เวอร์ชัน ' . PHP_VERSION . ' (แนะนำ 7.4 ขึ้นไป)', 'ok' => version_compare(PHP_VERSION, '7.4.0', '>=')],
    ['label' => 'PHP Extension: pdo_sqlite (สำหรับอ่าน .STDB)', 'ok' => extension_loaded('pdo_sqlite')],
    ['label' => 'โฟลเดอร์ data/ สามารถเขียนไฟล์ได้', 'ok' => is_writable(ST_ROOT . DIRECTORY_SEPARATOR . 'data')],
    ['label' => 'โฟลเดอร์ uploads/ สามารถเขียนไฟล์ได้', 'ok' => is_writable(ST_ROOT . DIRECTORY_SEPARATOR . 'uploads')],
];

$allReady = true;
foreach ($checks as $c) {
    if (!$c['ok']) {
        $allReady = false;
    }
}

$error = '';
$schoolName = '';
$adminUser  = 'admin';
$adminName  = 'ผู้ดูแลระบบ ฝ่ายวิชาการ';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ) กรุณาลองใหม่';
    } elseif (!$allReady) {
        $error = 'เซิร์ฟเวอร์ยังไม่พร้อมใช้งาน กรุณาตรวจสอบรายการด้านบนก่อน';
    } else {
        $schoolName = trim((string)($_POST['school_name'] ?? ''));
        $adminUser  = trim((string)($_POST['admin_user'] ?? ''));
        $adminName  = trim((string)($_POST['admin_name'] ?? 'ผู้ดูแลระบบ ฝ่ายวิชาการ'));
        $adminPass  = (string)($_POST['admin_pass'] ?? '');
        $adminPass2 = (string)($_POST['admin_pass2'] ?? '');

        if ($adminUser === '' || $adminPass === '') {
            $error = 'กรุณากำหนดชื่อผู้ใช้และรหัสผ่านฝ่ายวิชาการ';
        } elseif (strlen($adminPass) < 4) {
            $error = 'รหัสผ่านต้องมีความยาวอย่างน้อย 4 ตัวอักษร';
        } elseif ($adminPass !== $adminPass2) {
            $error = 'ยืนยันรหัสผ่านไม่ตรงกัน';
        } else {
            try {
                $pdo = db();
                $stmt = $pdo->prepare('INSERT INTO admins (username, password_hash, full_name, role, created_at) VALUES (:u, :p, :n, :r, :t)');
                $stmt->execute([
                    ':u' => $adminUser,
                    ':p' => hash_portal_password($adminPass),
                    ':n' => $adminName !== '' ? $adminName : 'ผู้ดูแลระบบ ฝ่ายวิชาการ',
                    ':r' => 'SchoolAdmin',
                    ':t' => date('Y-m-d H:i:s'),
                ]);

                if ($schoolName !== '') {
                    set_setting('school_name', $schoolName);
                }

                // หากอัปโหลดไฟล์ .STDB ตั้งต้นมาพร้อมกัน ให้นำเข้าทันที
                $importMsg = '';
                if (isset($_FILES['stdb_file']) && $_FILES['stdb_file']['error'] === UPLOAD_ERR_OK) {
                    $res = import_stdb_file(
                        (string)$_FILES['stdb_file']['tmp_name'],
                        (string)$_FILES['stdb_file']['name'],
                        $adminUser,
                        true,
                        true
                    );
                    if ($res['ok']) {
                        if (($res['package_type'] ?? '') === 'WEB_BASE_ONLY' || (int)$res['projects_count'] === 0) {
                            $importMsg = " และนำเข้าฐานข้อมูลตั้งต้นสำหรับเว็บแล้ว ({$res['students_count']} นักเรียน)";
                        } else {
                            $importMsg = " และนำเข้าข้อมูลเริ่มต้นแล้ว ({$res['projects_count']} โครงการ, {$res['students_count']} นักเรียน, {$res['results_count']} คะแนน)";
                        }
                    } else {
                        $importMsg = " (ข้ามการนำเข้าไฟล์: {$res['error']})";
                    }
                }

                login_admin($adminUser, $adminPass);
                set_flash('success', 'ติดตั้งระบบตรวจสอบผลสอบออนไลน์เรียบร้อยแล้ว' . $importMsg);
                redirect('admin/index.php');
            } catch (Throwable $ex) {
                $error = 'เกิดข้อผิดพลาดระหว่างตั้งค่าระบบ: ' . $ex->getMessage();
            }
        }
    }
}

render_head('ติดตั้งระบบครั้งแรก', '');
?>
<body>
<main class="auth-page">
    <div class="auth-split" style="max-width:980px;">
        <div class="auth-visual">
            <div class="auth-visual-content">
                <div class="school-emblem school-emblem-fallback logo-md"><?= svg_icon('school', 30) ?></div>
                <h2>ติดตั้งระบบ StudentTest Web Portal</h2>
                <p>ระบบประกาศผลสอบออนไลน์และดูประวัติคะแนนย้อนหลัง สำหรับสถานศึกษาที่ใช้งานร่วมกับโปรแกรม StudentTest</p>

                <div style="margin-top:26px; background:rgba(255,255,255,0.1); border-radius:8px; padding:16px; border:1px solid rgba(255,255,255,0.2);">
                    <div style="font-weight:700; font-size:13.5px; margin-bottom:10px;">ความพร้อมของเซิร์ฟเวอร์ Hosting</div>
                    <?php foreach ($checks as $c): ?>
                        <div style="display:flex; align-items:center; gap:8px; font-size:13px; margin-bottom:6px; color:<?= $c['ok'] ? '#BBF7D0' : '#FECACA' ?>;">
                            <?= svg_icon($c['ok'] ? 'check_circle' : 'alert', 16) ?>
                            <span><?= e($c['label']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div style="position:relative; z-index:2; font-size:12.5px; color:rgba(255,255,255,0.72); margin-top:24px;">
                ไม่ต้องตั้งค่า MySQL — ใช้ฐานข้อมูล SQLite ในตัวและนำเข้าไฟล์ .STDB ได้ทันที
            </div>
        </div>

        <div class="auth-form-pane">
            <h1>ตั้งค่าเริ่มต้นสำหรับโรงเรียน</h1>
            <p class="auth-form-sub">กำหนดบัญชีผู้ดูแลระบบฝ่ายวิชาการ (ทำเพียงครั้งเดียวหลังอัปโหลดขึ้น Hosting)</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= svg_icon('alert', 18) ?><div><?= e($error) ?></div></div>
            <?php endif; ?>

            <form method="post" action="setup.php" enctype="multipart/form-data">
                <?= csrf_field() ?>

                <div class="form-group">
                    <label class="form-label" for="school_name">ชื่อสถานศึกษา (เว้นว่างได้หากจะดึงจากไฟล์ .STDB)</label>
                    <input type="text" id="school_name" name="school_name" class="form-control" value="<?= e($schoolName) ?>" placeholder="เช่น โรงเรียนตัวอย่างวิทยาคม">
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="admin_user">Username ฝ่ายวิชาการ *</label>
                        <input type="text" id="admin_user" name="admin_user" class="form-control" value="<?= e($adminUser) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="admin_name">ชื่อผู้ดูแลระบบ</label>
                        <input type="text" id="admin_name" name="admin_name" class="form-control" value="<?= e($adminName) ?>">
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="admin_pass">รหัสผ่านฝ่ายวิชาการ *</label>
                        <input type="password" id="admin_pass" name="admin_pass" class="form-control" required minlength="4">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="admin_pass2">ยืนยันรหัสผ่าน *</label>
                        <input type="password" id="admin_pass2" name="admin_pass2" class="form-control" required minlength="4">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="stdb_file">นำเข้าไฟล์ฐานข้อมูลสำหรับเว็บตั้งต้น (.STDB) (ไม่บังคับ)</label>
                    <input type="file" id="stdb_file" name="stdb_file" class="form-control" accept=".STDB,.stdb">
                    <div class="form-hint">รองรับทั้ง DB ตั้งต้น (ข้อมูลโรงเรียน+นักเรียน) และ DB การสอบ ที่ส่งออกจากโปรแกรม StudentTest เมนู 5 "ส่งออกฐานข้อมูลสำหรับเว็บ" เท่านั้น (ห้ามใช้ไฟล์ฐานข้อมูลหลักของโรงเรียน)</div>
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg" <?= !$allReady ? 'disabled' : '' ?>>
                    <?= svg_icon('check', 18) ?> เริ่มต้นใช้งานระบบ
                </button>
            </form>
        </div>
    </div>
</main>
<script src="assets/js/app.js"></script>
</body>
</html>

