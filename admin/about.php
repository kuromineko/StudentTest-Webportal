<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/updater.php';

require_admin('../');
$admin     = current_admin();
$adminUser = (string)($admin['username'] ?? 'admin');

// ===================== จัดการคำสั่งตรวจสอบ / อัปเดตเวอร์ชัน (เฉพาะผู้ดูแลระบบฝ่ายวิชาการ) =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ) กรุณาลองใหม่อีกครั้ง');
        redirect('about.php');
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'check_update') {
        $chk = st_updater_check_remote();
        if (!$chk['ok']) {
            set_flash('error', (string)$chk['error']);
        } elseif (!empty($chk['has_update'])) {
            set_flash('success', "พบเวอร์ชันใหม่พร้อมอัปเดต: {$chk['latest_tag']} (ปัจจุบัน v{$chk['current_version']}) สามารถกดปุ่มอัปเดตอัตโนมัติด้านล่างได้ทันที");
        } else {
            set_flash('info', "ระบบของท่านเป็นเวอร์ชันล่าสุดแล้ว (v{$chk['current_version']} · GitHub ล่าสุด {$chk['latest_tag']})");
        }
        redirect('about.php#systemUpdater');
    } elseif ($action === 'install_github_update') {
        $targetRef = trim((string)($_POST['target_ref'] ?? 'main'));
        $res = st_updater_apply_from_github($targetRef, $adminUser);
        if (!$res['ok']) {
            set_flash('error', 'อัปเดตไม่สำเร็จ: ' . (string)$res['error']);
        } else {
            db_log_audit('system_update', 'v' . (string)$res['new_version'], "อัปเดตจาก GitHub ({$targetRef}): {$res['files_updated']} ไฟล์");
            $failNote = ((int)$res['files_failed'] > 0) ? " (ข้ามไฟล์ที่เขียนไม่ได้ {$res['files_failed']} ไฟล์)" : '';
            set_flash(
                'success',
                "อัปเดตระบบจาก v{$res['old_version']} เป็น v{$res['new_version']} สำเร็จเรียบร้อยแล้ว! อัปเดต {$res['files_updated']} ไฟล์{$failNote} · สำรองข้อมูลเดิมเก็บไว้ที่ {$res['backup_file']}"
            );
        }
        redirect('about.php#systemUpdater');
    } elseif ($action === 'install_zip_update') {
        if (!isset($_FILES['update_zip']) || ($_FILES['update_zip']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            set_flash('error', 'กรุณาเลือกไฟล์แพ็กเกจอัปเดต (.ZIP) ที่ดาวน์โหลดจาก GitHub ก่อนกดอัปเดต');
            redirect('about.php#systemUpdater');
        }
        $origName = (string)($_FILES['update_zip']['name'] ?? 'manual.zip');
        if (!preg_match('/\.zip$/i', $origName)) {
            set_flash('error', 'รองรับเฉพาะไฟล์แพ็กเกจ .ZIP จาก GitHub เท่านั้น');
            redirect('about.php#systemUpdater');
        }
        $tmpPath = (string)$_FILES['update_zip']['tmp_name'];
        $res = st_updater_apply_from_zip($tmpPath, 'ZIP:' . basename($origName), $adminUser, false);
        if (!$res['ok']) {
            set_flash('error', 'อัปเดตจากไฟล์ .ZIP ไม่สำเร็จ: ' . (string)$res['error']);
        } else {
            db_log_audit('system_update', 'v' . (string)$res['new_version'], 'อัปเดตจากไฟล์ ZIP (' . basename($origName) . "): {$res['files_updated']} ไฟล์");
            set_flash(
                'success',
                "อัปเดตระบบจากไฟล์ .ZIP เป็น v{$res['new_version']} เรียบร้อยแล้ว ({$res['files_updated']} ไฟล์ · สำรองข้อมูลเดิมไว้ที่ {$res['backup_file']})"
            );
        }
        redirect('about.php#systemUpdater');
    }
}

$envStatus     = st_updater_env_status();
$cachedCheck   = st_updater_get_cached_check();
$updateHistory = st_updater_get_history();
$curVersion    = st_updater_normalize_ver(ST_PORTAL_VERSION);

render_admin_layout_start('เกี่ยวกับระบบ ผู้พัฒนา และอัปเดตเวอร์ชัน (About & Update)', 'about');
?>

<!-- ส่วนหัวเชิดชูโครงการและผู้พัฒนา -->
<div class="card" style="margin-bottom:22px; overflow:hidden;">
    <div style="background:linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 65%, var(--secondary) 100%); color:#fff; padding:30px 28px; border-bottom:4px solid var(--accent);">
        <div style="display:flex; align-items:center; gap:20px; flex-wrap:wrap;">
            <img src="../assets/img/app-icon.png" alt="StudentTest Icon" style="width:82px; height:82px; border-radius:18px; box-shadow:0 10px 24px rgba(0,0,0,0.28); flex-shrink:0;">
            <div style="flex:1; min-width:240px;">
                <div style="display:inline-flex; align-items:center; gap:6px; background:rgba(255,255,255,0.14); border:1px solid rgba(255,255,255,0.26); padding:4px 12px; border-radius:999px; font-size:12px; color:#FFE79A; font-weight:600; margin-bottom:8px;">
                    <?= svg_icon('verified', 14) ?> Open Source Software · MIT License · Version <?= e($curVersion) ?> (All-in-One)
                </div>
                <h2 style="margin:0 0 6px; font-size:24px; color:#fff;">StudentTest &amp; StudentTest Web Portal</h2>
                <p style="margin:0; font-size:14.5px; color:rgba(255,255,255,0.88);">
                    ระบบบริหารจัดการงานวิชาการ วัดผลตัดเกรด ตรวจข้อสอบอัตโนมัติ (OMR) และเว็บไซต์ประกาศผลสอบออนไลน์มาตรฐานสถานศึกษา
                </p>
            </div>
        </div>
    </div>

    <div class="card-body" style="padding:26px 28px;">
        <h3 style="margin:0 0 12px; font-size:17px; color:var(--primary); display:flex; align-items:center; gap:8px;">
            <?= svg_icon('award', 20) ?> เจตนารมณ์ของผู้พัฒนา
        </h3>
        <div style="background:#FAFBFD; border:1px solid var(--border); border-left:4px solid var(--accent); border-radius:8px; padding:18px 20px; font-size:15px; line-height:1.8; color:var(--text);">
            <p style="margin:0 0 12px;">
                โครงการ <strong>StudentTest</strong> และ <strong>StudentTest Web Portal</strong> จัดทำขึ้นด้วยความมุ่งมั่นที่จะสนับสนุนงานวัดผลและประเมินผลทางการศึกษาของสถานศึกษาในประเทศไทย ให้สามารถเข้าถึงเครื่องมือจัดการข้อสอบ การตรวจกระดาษคำตอบอัตโนมัติ (OMR) และการประกาศผลสอบออนไลน์ที่มีมาตรฐาน ปลอดภัย และใช้งานได้จริง <strong>โดยไม่มีค่าใช้จ่ายใด ๆ ทั้งสิ้น</strong>
            </p>
            <p style="margin:0;">
                ผู้พัฒนาได้เผยแพร่ซอฟต์แวร์และซอร์สโค้ดทั้งหมดอย่างเปิดเผยในรูปแบบ <strong>Open Source</strong> ภายใต้สัญญาอนุญาต <strong>MIT License</strong> เพื่อให้สถานศึกษา ครูผู้สอน นักพัฒนา และผู้สนใจทุกท่านสามารถนำไปใช้งานได้อย่างเต็มรูปแบบ รวมถึงศึกษา ดัดแปลง ปรับปรุง และพัฒนาต่อยอดได้อย่างเสรี <strong>โดยไม่มีเงื่อนไขหรือข้อจำกัดใด ๆ</strong>
            </p>
        </div>

        <!-- หลักการสำคัญ 3 ประการ -->
        <div class="steps-grid" style="margin-top:22px;">
            <div class="step-card" style="padding:18px;">
                <div class="step-num" style="width:32px; height:32px; font-size:14px;">1</div>
                <h3>ใช้งานฟรีเต็มรูปแบบ</h3>
                <p>ไม่มีระบบล็อกฮาร์ดแวร์ (Hardlock) ไม่มีไฟล์ลิขสิทธิ์ และไม่จำกัดจำนวนสถานศึกษา ครู รายวิชา หรือนักเรียน</p>
            </div>
            <div class="step-card" style="padding:18px;">
                <div class="step-num" style="width:32px; height:32px; font-size:14px;">2</div>
                <h3>พัฒนาต่อยอดได้โดยไม่มีเงื่อนไข</h3>
                <p>เผยแพร่ภายใต้สัญญาอนุญาต MIT License อนุญาตให้ดัดแปลง ปรับแต่งให้เหมาะกับบริบทของโรงเรียน และต่อยอดได้อย่างอิสระ</p>
            </div>
            <div class="step-card" style="padding:18px;">
                <div class="step-num" style="width:32px; height:32px; font-size:14px;">3</div>
                <h3>มาตรฐานความปลอดภัย &amp; PDPA</h3>
                <p>แยกฐานข้อมูลหลักออกจากไฟล์สำหรับเว็บ เข้ารหัสข้อมูลส่วนบุคคลด้วย SHA-256 และมี QR Code ยืนยันความถูกต้องของเอกสาร</p>
            </div>
        </div>
    </div>
</div>

<!-- ระบบตรวจสอบและอัปเดตเวอร์ชันอัตโนมัติ (เฉพาะผู้ดูแลระบบฝ่ายวิชาการ) -->
<div class="card" id="systemUpdater" style="margin-bottom:22px; border-left:4px solid <?= !empty($cachedCheck['has_update']) ? 'var(--success)' : 'var(--primary)' ?>;">
    <div class="card-header">
        <h2><?= svg_icon('refresh', 19) ?> ตรวจสอบและอัปเดตเวอร์ชันระบบ (System Update · เฉพาะฝ่ายวิชาการ)</h2>
        <span class="badge badge-published" style="font-size:12.5px;">รุ่นปัจจุบัน v<?= e($curVersion) ?></span>
    </div>
    <div class="card-body">
        <!-- แถบความพร้อมเซิร์ฟเวอร์และความปลอดภัย -->
        <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px;">
            <span class="badge <?= $envStatus['has_zip'] ? 'badge-published' : 'badge-improve' ?>">
                ตัวแตกไฟล์ ZIP: <?= !empty($envStatus['has_zip_ext']) ? 'พร้อมใช้งาน (ZipArchive)' : (!empty($envStatus['has_pure_zip']) ? 'พร้อมใช้งาน (zlib ในตัว)' : 'ไม่พบ') ?>
            </span>
            <span class="badge <?= $envStatus['has_network'] ? 'badge-published' : 'badge-draft' ?>">
                เชื่อมต่อ GitHub: <?= $envStatus['has_curl'] ? 'พร้อม (cURL)' : ($envStatus['has_url_fopen'] ? 'พร้อม (HTTPS)' : 'ไม่รองรับออนไลน์ — ใช้ไฟล์ ZIP ได้') ?>
            </span>
            <span class="badge <?= $envStatus['root_writable'] ? 'badge-published' : 'badge-improve' ?>">
                สิทธิ์เขียนไฟล์ระบบ: <?= $envStatus['root_writable'] ? 'พร้อมอัปเดต' : 'อ่านอย่างเดียว (ต้องตั้งสิทธิ์ chmod)' ?>
            </span>
            <span class="badge badge-fair">
                <?= svg_icon('shield', 12) ?> สำรองฐานข้อมูลอัตโนมัติก่อนอัปเดตทุกครั้ง · ไม่ทับ data/ และ uploads/
            </span>
        </div>

        <!-- กล่องแสดงสถานะเวอร์ชันและปุ่มอัปเดต -->
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px; background:var(--surface-soft); border:1px solid var(--border); border-radius:10px; padding:18px 20px; margin-bottom:16px;">
            <div style="flex:1; min-width:260px;">
                <div style="font-size:15.5px; font-weight:700; color:var(--primary); margin-bottom:4px;">
                    StudentTest Web Portal v<?= e($curVersion) ?>
                    <?php if ($cachedCheck): ?>
                        <?php if (!empty($cachedCheck['has_update'])): ?>
                            <span class="badge badge-published" style="margin-left:6px;">พบเวอร์ชันใหม่ <?= e($cachedCheck['latest_tag']) ?></span>
                        <?php else: ?>
                            <span class="badge badge-fair" style="margin-left:6px;">เป็นเวอร์ชันล่าสุดแล้ว</span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <?php if ($cachedCheck): ?>
                    <div style="font-size:13px; color:var(--text-muted); line-height:1.6;">
                        รุ่นล่าสุดบน GitHub: <strong><?= e($cachedCheck['latest_tag']) ?></strong>
                        <?php if (!empty($cachedCheck['published_at'])): ?>
                            (เผยแพร่เมื่อ <?= e(format_thai_datetime((string)$cachedCheck['published_at'])) ?>)
                        <?php endif; ?>
                        · ตรวจล่าสุดเมื่อ <?= e(format_thai_datetime((string)$cachedCheck['checked_at'])) ?>
                    </div>
                    <?php if (!empty($cachedCheck['release_notes'])): ?>
                        <div style="margin-top:8px; padding:8px 12px; background:#fff; border:1px solid var(--border); border-radius:6px; font-size:12.5px; color:var(--text); white-space:pre-line; max-height:110px; overflow-y:auto;">
                            <?= e(truncate_text((string)$cachedCheck['release_notes'], 450, '...')) ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div style="font-size:13px; color:var(--text-muted);">
                        กดปุ่ม <strong>"ตรวจสอบเวอร์ชันล่าสุด"</strong> เพื่อตรวจเช็กอัปเดตจาก GitHub อย่างเป็นทางการ (<?= e(ST_GITHUB_REPO) ?>)
                    </div>
                <?php endif; ?>
            </div>

            <div style="display:flex; flex-direction:column; gap:8px; align-items:stretch; min-width:230px;">
                <form method="post" action="about.php#systemUpdater" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="check_update">
                    <button type="submit" class="btn btn-primary btn-block" <?= !$envStatus['has_network'] ? 'disabled' : '' ?>>
                        <?= svg_icon('refresh', 15) ?> ตรวจสอบเวอร์ชันล่าสุดจาก GitHub
                    </button>
                </form>

                <?php if ($cachedCheck && !empty($cachedCheck['has_update']) && $envStatus['can_online']): ?>
                    <form method="post" action="about.php#systemUpdater" style="margin:0;" onsubmit="return confirm('ยืนยันอัปเดตระบบเป็น <?= e($cachedCheck['latest_tag']) ?> อัตโนมัติ?\n\nระบบจะสำรองข้อมูล (portal.sqlite และ uploads/) อัตโนมัติก่อนเริ่มอัปเดต และฐานข้อมูลจะอัปเกรดโครงสร้างให้อัตโนมัติ');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="install_github_update">
                        <input type="hidden" name="target_ref" value="<?= e((string)$cachedCheck['latest_tag']) ?>">
                        <button type="submit" class="btn btn-success btn-block">
                            <?= svg_icon('download', 15) ?> อัปเดตเป็น <?= e($cachedCheck['latest_tag']) ?> ทันที (1 คลิก)
                        </button>
                    </form>
                <?php elseif ($envStatus['can_online']): ?>
                    <form method="post" action="about.php#systemUpdater" style="margin:0;" onsubmit="return confirm('ยืนยันซิงก์ไฟล์โปรแกรมเวอร์ชันล่าสุดจาก GitHub (branch main)?\n\nระบบจะสำรองข้อมูลเดิมอัตโนมัติและจะไม่ทับฐานข้อมูล (data/) หรือโลโก้ (uploads/)');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="install_github_update">
                        <input type="hidden" name="target_ref" value="main">
                        <button type="submit" class="btn btn-secondary btn-sm btn-block">
                            <?= svg_icon('download', 14) ?> ซิงก์ไฟล์ล่าสุดจาก GitHub (main)
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- ทางเลือกอัปเดตแบบออฟไลน์ด้วยไฟล์ .ZIP (กรณีโฮสต์บล็อกการออกเน็ตภายนอก) -->
        <details style="border:1px solid var(--border); border-radius:8px; padding:10px 14px; background:#FAFBFD; margin-bottom:<?= !empty($updateHistory) ? '16px' : '0' ?>;">
            <summary style="cursor:pointer; font-weight:600; font-size:13px; color:var(--primary);">
                อัปเดตแบบออฟไลน์ (อัปโหลดไฟล์ .ZIP จาก GitHub กรณีโฮสติ้งไม่เปิดให้ออกอินเทอร์เน็ตภายนอก)
            </summary>
            <div style="margin-top:12px;">
                <p style="margin:0 0 10px; font-size:12.5px; color:var(--text-muted);">
                    ดาวน์โหลดไฟล์ <strong>Source code (.zip)</strong> จาก
                    <a href="https://github.com/<?= e(ST_GITHUB_REPO) ?>/archive/refs/heads/main.zip" target="_blank" rel="noopener noreferrer" style="color:var(--secondary); text-decoration:underline;">GitHub ล่าสุด</a>
                    แล้วนำมาอัปโหลดที่นี่ ระบบจะสำรองข้อมูลอัตโนมัติและอัปเดตเฉพาะไฟล์โปรแกรมโดยไม่ทับฐานข้อมูลและโลโก้โรงเรียน
                </p>
                <form method="post" action="about.php#systemUpdater" enctype="multipart/form-data" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;" onsubmit="return confirm('ยืนยันอัปเดตระบบจากไฟล์ .ZIP ที่เลือก? ระบบจะสำรองข้อมูลเดิมเก็บไว้ใน data/backups/ อัตโนมัติ');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="install_zip_update">
                    <input type="file" name="update_zip" accept=".zip" class="form-control" style="max-width:360px;" required <?= !$envStatus['can_offline'] ? 'disabled' : '' ?>>
                    <button type="submit" class="btn btn-primary btn-sm" <?= !$envStatus['can_offline'] ? 'disabled' : '' ?>>
                        <?= svg_icon('upload', 14) ?> อัปโหลดและอัปเดตระบบ (.ZIP)
                    </button>
                </form>
            </div>
        </details>

        <!-- ประวัติการอัปเดตเวอร์ชัน -->
        <?php if (!empty($updateHistory)): ?>
            <div style="margin-top:4px;">
                <div style="font-weight:700; font-size:13.5px; color:var(--primary); margin-bottom:8px; display:flex; align-items:center; gap:6px;">
                    <?= svg_icon('history', 16) ?> ประวัติการอัปเดตระบบล่าสุด
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>วัน-เวลาที่อัปเดต</th>
                                <th class="text-center">เวอร์ชัน</th>
                                <th class="text-center">จำนวนไฟล์</th>
                                <th>ไฟล์สำรองก่อนอัปเดต</th>
                                <th>ผู้ดำเนินการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($updateHistory as $uh): ?>
                                <tr>
                                    <td><?= e(format_thai_datetime((string)($uh['updated_at'] ?? ''))) ?></td>
                                    <td class="text-center">
                                        <span class="badge badge-draft">v<?= e((string)($uh['from_version'] ?? '-')) ?></span>
                                        &rarr;
                                        <span class="badge badge-published">v<?= e((string)($uh['to_version'] ?? '-')) ?></span>
                                    </td>
                                    <td class="text-center"><strong><?= number_format((int)($uh['files_updated'] ?? 0)) ?></strong> ไฟล์</td>
                                    <td>
                                        <?php if (!empty($uh['backup_file'])): ?>
                                            <a href="backup.php" style="color:var(--secondary); text-decoration:underline; font-size:12.5px;">
                                                <?= e((string)$uh['backup_file']) ?>
                                            </a>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e((string)($uh['updated_by'] ?? 'admin')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ข้อมูลผู้พัฒนาและแหล่งซอร์สโค้ด -->
<div class="form-grid-2" style="margin-bottom:22px;">
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('user', 18) ?> ข้อมูลผู้พัฒนา (Developer Credit)</h2>
        </div>
        <div class="card-body">
            <div class="audit-item" style="margin-bottom:12px;">
                <div class="audit-label"><?= svg_icon('award', 14) ?> ผู้พัฒนาหลัก (Lead Developer)</div>
                <div class="audit-val" style="font-size:17px; color:var(--primary);">kuromineko_dev</div>
            </div>
            <div class="audit-item" style="margin-bottom:12px;">
                <div class="audit-label"><?= svg_icon('shield', 14) ?> สัญญาอนุญาต (License)</div>
                <div class="audit-val">MIT License — Copyright &copy; 2026 kuromineko_dev</div>
            </div>
            <div class="audit-item" style="margin-bottom:0;">
                <div class="audit-label"><?= svg_icon('globe', 14) ?> โปรไฟล์ GitHub อย่างเป็นทางการ</div>
                <div class="audit-val">
                    <a href="https://github.com/kuromineko" target="_blank" rel="noopener noreferrer" style="color:var(--secondary); text-decoration:underline;">
                        https://github.com/kuromineko
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('database', 18) ?> ซอร์สโค้ดและระบบในโครงการ</h2>
        </div>
        <div class="card-body">
            <div class="audit-item" style="margin-bottom:12px;">
                <div class="audit-label"><?= svg_icon('clipboard', 14) ?> โปรแกรมเดสก์ท็อป (Windows WPF / OMR)</div>
                <div class="audit-val" style="font-size:13.5px;">
                    <a href="https://github.com/kuromineko/student-test" target="_blank" rel="noopener noreferrer" style="color:var(--secondary); text-decoration:underline;">
                        https://github.com/kuromineko/student-test
                    </a>
                </div>
            </div>
            <div class="audit-item" style="margin-bottom:12px;">
                <div class="audit-label"><?= svg_icon('globe', 14) ?> ระบบเว็บประกาศผลสอบ (PHP Web Portal)</div>
                <div class="audit-val" style="font-size:13.5px;">
                    <a href="https://github.com/<?= e(ST_GITHUB_REPO) ?>" target="_blank" rel="noopener noreferrer" style="color:var(--secondary); text-decoration:underline;">
                        https://github.com/<?= e(ST_GITHUB_REPO) ?>
                    </a>
                </div>
            </div>
            <div class="audit-item" style="margin-bottom:0;">
                <div class="audit-label"><?= svg_icon('info', 14) ?> สภาพแวดล้อมเซิร์ฟเวอร์ปัจจุบัน</div>
                <div class="audit-val" style="font-size:13px;">
                    PHP <?= e(PHP_VERSION) ?> · PDO SQLite <?= extension_loaded('pdo_sqlite') ? 'พร้อมใช้งาน' : 'ไม่พบ' ?> · ZipArchive <?= class_exists('ZipArchive') ? 'พร้อมใช้งาน' : 'ไม่พบ' ?> · StudentTest Web Portal v<?= e($curVersion) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php render_admin_layout_end(); ?>
