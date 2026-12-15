<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$admin = current_admin();
$s = get_settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('settings.php');
    }

    $section = (string)($_POST['section'] ?? 'site_settings');

    if ($section === 'change_password') {
        $currentPass = (string)($_POST['current_password'] ?? '');
        $newPass     = (string)($_POST['new_password'] ?? '');
        $confirmPass = (string)($_POST['confirm_password'] ?? '');
        $fullName    = trim((string)($_POST['full_name'] ?? 'ผู้ดูแลระบบ ฝ่ายวิชาการ'));

        $stmt = db()->prepare('SELECT password_hash FROM admins WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $admin['id']]);
        $row = $stmt->fetch();

        if (!$row || !verify_portal_password($currentPass, (string)$row['password_hash'])) {
            set_flash('error', 'รหัสผ่านปัจจุบันไม่ถูกต้อง');
            redirect('settings.php#tab-account');
        }

        if ($newPass !== '') {
            if (strlen($newPass) < 4) {
                set_flash('error', 'รหัสผ่านใหม่ต้องมีความยาวอย่างน้อย 4 ตัวอักษร');
                redirect('settings.php#tab-account');
            }
            if ($newPass !== $confirmPass) {
                set_flash('error', 'ยืนยันรหัสผ่านใหม่ไม่ตรงกัน');
                redirect('settings.php#tab-account');
            }
            $upd = db()->prepare('UPDATE admins SET full_name = :n, password_hash = :h WHERE id = :id');
            $upd->execute([':n' => $fullName, ':h' => hash_portal_password($newPass), ':id' => $admin['id']]);
        } else {
            $upd = db()->prepare('UPDATE admins SET full_name = :n WHERE id = :id');
            $upd->execute([':n' => $fullName, ':id' => $admin['id']]);
        }

        $_SESSION['st_admin_fullname'] = $fullName;
        db_log_audit('password_change', (string)($admin['username'] ?? 'admin'), $newPass !== '' ? 'เปลี่ยนรหัสผ่านและอัปเดตชื่อผู้ดูแลระบบ' : 'อัปเดตชื่อผู้ดูแลระบบ');
        set_flash('success', 'อัปเดตข้อมูลบัญชีและรหัสผ่านฝ่ายวิชาการเรียบร้อยแล้ว');
        redirect('settings.php#tab-account');
    }

    if ($section === 'security_settings') {
        $idleMin    = max(0, min(480, (int)($_POST['security_session_timeout_min'] ?? 60)));
        $trustProxy = !empty($_POST['security_trust_proxy']) ? '1' : '0';
        save_settings([
            'security_session_timeout_min' => (string)$idleMin,
            'security_trust_proxy'         => $trustProxy,
        ]);
        db_log_audit('settings_update', 'security_settings', "IdleTimeout={$idleMin}m, TrustProxy={$trustProxy}");
        set_flash('success', 'บันทึกการตั้งค่าความปลอดภัยของระบบเรียบร้อยแล้ว');
        redirect('settings.php#tab-account');
    }

    // บันทึกการตั้งค่าหน้าเว็บทั้งหมด (ทั่วไป/ธีม, หน้าแรก, หน้า Login, หน้าภายในนักเรียน)
    $allowedModes = ['citizen_full', 'citizen_last4', 'student_id_only'];
    $loginMode = (string)($_POST['student_login_mode'] ?? 'citizen_full');
    if (!in_array($loginMode, $allowedModes, true)) {
        $loginMode = 'citizen_full';
    }

    $updates = [
        // 1. ทั่วไป & ธีมสี
        'school_id'                 => trim((string)($_POST['school_id'] ?? '')),
        'school_name'               => trim((string)($_POST['school_name'] ?? '')),
        'school_type'               => trim((string)($_POST['school_type'] ?? '')),
        'school_address'            => trim((string)($_POST['school_address'] ?? '')),
        'school_phone'              => trim((string)($_POST['school_phone'] ?? '')),
        'theme_primary'             => sanitize_hex_color((string)($_POST['theme_primary'] ?? '#1B3B6F'), '#1B3B6F'),
        'theme_secondary'           => sanitize_hex_color((string)($_POST['theme_secondary'] ?? '#24569A'), '#24569A'),
        'theme_accent'              => sanitize_hex_color((string)($_POST['theme_accent'] ?? '#C9A227'), '#C9A227'),
        'student_login_mode'        => $loginMode,

        // 2. หน้าแรก
        'home_badge'                => trim((string)($_POST['home_badge'] ?? '')),
        'home_title'                => trim((string)($_POST['home_title'] ?? '')),
        'home_subtitle'             => trim((string)($_POST['home_subtitle'] ?? '')),
        'home_announcement_enabled' => !empty($_POST['home_announcement_enabled']) ? '1' : '0',
        'home_announcement_title'   => trim((string)($_POST['home_announcement_title'] ?? '')),
        'home_announcement_body'    => trim((string)($_POST['home_announcement_body'] ?? '')),
        'home_show_stats'           => !empty($_POST['home_show_stats']) ? '1' : '0',
        'footer_text'               => trim((string)($_POST['footer_text'] ?? '')),

        // 3. หน้า Login นักเรียน
        'login_title'               => trim((string)($_POST['login_title'] ?? '')),
        'login_subtitle'            => trim((string)($_POST['login_subtitle'] ?? '')),
        'login_help_text'           => trim((string)($_POST['login_help_text'] ?? '')),

        // 4. หน้าภายในของนักเรียน, ระบบประเมินผู้สอน & ฟอร์มพิมพ์ A4
        'portal_welcome_text'       => trim((string)($_POST['portal_welcome_text'] ?? '')),
        'portal_show_class_avg'     => !empty($_POST['portal_show_class_avg']) ? '1' : '0',
        'portal_show_chart'         => !empty($_POST['portal_show_chart']) ? '1' : '0',
        'portal_show_history'       => !empty($_POST['portal_show_history']) ? '1' : '0',
        'portal_allow_print'        => !empty($_POST['portal_allow_print']) ? '1' : '0',
        'portal_footer_note'        => trim((string)($_POST['portal_footer_note'] ?? '')),

        'require_teacher_eval'      => !empty($_POST['require_teacher_eval']) ? '1' : '0',
        'eval_q1'                   => trim((string)($_POST['eval_q1'] ?? '')),
        'eval_q2'                   => trim((string)($_POST['eval_q2'] ?? '')),
        'eval_q3'                   => trim((string)($_POST['eval_q3'] ?? '')),
        'eval_q4'                   => trim((string)($_POST['eval_q4'] ?? '')),
        'eval_q5'                   => trim((string)($_POST['eval_q5'] ?? '')),

        'report_title'              => trim((string)($_POST['report_title'] ?? '')),
        'report_doc_prefix'         => trim((string)($_POST['report_doc_prefix'] ?? '')),
        'report_signer_name'        => trim((string)($_POST['report_signer_name'] ?? '')),
        'report_signer_title'       => trim((string)($_POST['report_signer_title'] ?? '')),
        'report_director_name'      => trim((string)($_POST['report_director_name'] ?? '')),
        'report_director_title'     => trim((string)($_POST['report_director_title'] ?? '')),
        'portal_public_url'         => rtrim(trim((string)($_POST['portal_public_url'] ?? '')), '/'),
        'network_labels'            => trim((string)($_POST['network_labels'] ?? '')),
    ];

    // ลบรูปหากผู้ใช้ติ๊กลบ
    if (!empty($_POST['remove_school_logo'])) {
        $updates['school_logo'] = '';
    }
    if (!empty($_POST['remove_home_banner'])) {
        $updates['home_banner_image'] = '';
    }
    if (!empty($_POST['remove_login_banner'])) {
        $updates['login_banner_image'] = '';
    }

    // อัปโหลดรูปภาพใหม่ (โลโก้ / แบนเนอร์หน้าแรก / แบนเนอร์หน้า Login)
    $uploadErrors = [];
    $imageFields = [
        'school_logo_file'  => ['key' => 'school_logo', 'prefix' => 'logo'],
        'home_banner_file'  => ['key' => 'home_banner_image', 'prefix' => 'home_banner'],
        'login_banner_file' => ['key' => 'login_banner_image', 'prefix' => 'login_banner'],
    ];
    foreach ($imageFields as $inputName => $meta) {
        if (isset($_FILES[$inputName])) {
            $up = handle_image_upload($_FILES[$inputName], $meta['prefix']);
            if (!$up['ok']) {
                $uploadErrors[] = $up['error'];
            } elseif ($up['path'] !== null) {
                $updates[$meta['key']] = $up['path'];
            }
        }
    }

    save_settings($updates);
    db_log_audit('settings_update', 'site_settings', 'บันทึกการตั้งค่าหน้าเว็บไซต์ ธีมสี และแบบฟอร์มทางการ');

    if (!empty($uploadErrors)) {
        set_flash('warning', "บันทึกข้อความแล้ว แต่มีข้อผิดพลาดในการอัปโหลดรูปภาพ:\n" . implode("\n", $uploadErrors));
    } else {
        set_flash('success', 'บันทึกการตั้งค่าหน้าเว็บไซต์และธีมสีเรียบร้อยแล้ว');
    }

    redirect('settings.php');
}

render_admin_layout_start('ตั้งค่าหน้าเว็บไซต์ & ธีมสีโรงเรียน', 'settings');
?>

<div class="tabs-nav">
    <button type="button" class="tab-btn active" data-tab-target="tab-general"><?= svg_icon('palette', 16) ?> 1. ข้อมูลโรงเรียน &amp; ธีมสี</button>
    <button type="button" class="tab-btn" data-tab-target="tab-home"><?= svg_icon('home', 16) ?> 2. ตั้งค่าหน้าแรก</button>
    <button type="button" class="tab-btn" data-tab-target="tab-login"><?= svg_icon('login', 16) ?> 3. ตั้งค่าหน้า Login นักเรียน</button>
    <button type="button" class="tab-btn" data-tab-target="tab-portal"><?= svg_icon('chart', 16) ?> 4. ผลสอบ ประเมินผู้สอน &amp; ฟอร์มพิมพ์ A4</button>
    <button type="button" class="tab-btn" data-tab-target="tab-account"><?= svg_icon('shield', 16) ?> 5. บัญชี &amp; ความปลอดภัย</button>
</div>

<form method="post" action="settings.php" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="section" value="site_settings">

    <!-- ==================== แท็บ 1: ทั่วไป & ธีมสี ==================== -->
    <div id="tab-general" class="tab-panel active">
        <div class="card" style="margin-bottom:20px;">
            <div class="card-header"><h2><?= svg_icon('school', 19) ?> ข้อมูลพื้นฐานสถานศึกษาและโลโก้</h2></div>
            <div class="card-body">
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ชื่อสถานศึกษา</label>
                        <input type="text" name="school_name" class="form-control" value="<?= e($s['school_name']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">รหัสสถานศึกษา สพฐ. (10 หลัก)</label>
                        <input type="text" name="school_id" class="form-control" maxlength="10" value="<?= e($s['school_id']) ?>">
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">สังกัด / ประเภทสถานศึกษา</label>
                        <input type="text" name="school_type" class="form-control" value="<?= e($s['school_type']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">เบอร์โทรศัพท์ติดต่อ</label>
                        <input type="text" name="school_phone" class="form-control" value="<?= e($s['school_phone']) ?>" placeholder="เช่น 02-123-4567">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">ที่อยู่สถานศึกษา</label>
                    <input type="text" name="school_address" class="form-control" value="<?= e($s['school_address']) ?>">
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">อัปโหลดโลโก้โรงเรียน (PNG / JPG)</label>
                        <input type="file" name="school_logo_file" class="form-control" accept="image/*">
                        <?php if (!empty($s['school_logo'])): ?>
                            <div style="margin-top:10px; display:flex; align-items:center; gap:12px;">
                                <?= render_school_logo($s, '../', 'logo-md') ?>
                                <label class="checkbox-row" style="margin:0;">
                                    <input type="checkbox" name="remove_school_logo" value="1">
                                    <span>ลบโลโก้ปัจจุบัน</span>
                                </label>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label">รูปแบบการเข้าสู่ระบบของนักเรียน</label>
                        <select name="student_login_mode" class="form-control">
                            <option value="citizen_full" <?= $s['student_login_mode'] === 'citizen_full' ? 'selected' : '' ?>>รหัสนักเรียน + เลขบัตรประจำตัวประชาชน 13 หลัก (แนะนำ)</option>
                            <option value="citizen_last4" <?= $s['student_login_mode'] === 'citizen_last4' ? 'selected' : '' ?>>รหัสนักเรียน + เลขท้ายบัตรประชาชน 4 หลัก</option>
                            <option value="student_id_only" <?= $s['student_login_mode'] === 'student_id_only' ? 'selected' : '' ?>>กรอกรหัสนักเรียนอย่างเดียว (ไม่ต้องใช้บัตร ปชช.)</option>
                        </select>
                        <div class="form-hint">เลือกให้เหมาะกับระดับชั้นของนักเรียนในโรงเรียน</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:20px;">
            <div class="card-header"><h2><?= svg_icon('palette', 19) ?> ชุดสีธีมประจำโรงเรียน</h2></div>
            <div class="card-body">
                <div style="font-size:13px; color:var(--text-muted); margin-bottom:8px;">เลือกชุดสีสำเร็จรูป (คลิกเพื่อดูตัวอย่างทันที):</div>
                <div class="preset-list">
                    <button type="button" class="preset-btn" data-theme-preset data-primary="#1B3B6F" data-secondary="#24569A" data-accent="#C9A227">
                        <span class="preset-dots"><i style="background:#1B3B6F"></i><i style="background:#24569A"></i><i style="background:#C9A227"></i></span>
                        น้ำเงิน-ทอง (มาตรฐาน สพฐ.)
                    </button>
                    <button type="button" class="preset-btn" data-theme-preset data-primary="#14532D" data-secondary="#1E7E4A" data-accent="#D4A017">
                        <span class="preset-dots"><i style="background:#14532D"></i><i style="background:#1E7E4A"></i><i style="background:#D4A017"></i></span>
                        เขียว-เหลือง (มัธยมศึกษา)
                    </button>
                    <button type="button" class="preset-btn" data-theme-preset data-primary="#7F1D1D" data-secondary="#B91C1C" data-accent="#EAB308">
                        <span class="preset-dots"><i style="background:#7F1D1D"></i><i style="background:#B91C1C"></i><i style="background:#EAB308"></i></span>
                        เลือดหมู-ทอง
                    </button>
                    <button type="button" class="preset-btn" data-theme-preset data-primary="#3B1D60" data-secondary="#6D28D9" data-accent="#F59E0B">
                        <span class="preset-dots"><i style="background:#3B1D60"></i><i style="background:#6D28D9"></i><i style="background:#F59E0B"></i></span>
                        ม่วง-ทอง
                    </button>
                    <button type="button" class="preset-btn" data-theme-preset data-primary="#0F4C5C" data-secondary="#0E7490" data-accent="#F59E0B">
                        <span class="preset-dots"><i style="background:#0F4C5C"></i><i style="background:#0E7490"></i><i style="background:#F59E0B"></i></span>
                        ฟ้าอมเขียว-ส้มทอง
                    </button>
                </div>

                <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:16px;">
                    <div class="form-group">
                        <label class="form-label" for="theme_primary">สีหลัก (Primary)</label>
                        <input type="color" id="theme_primary" name="theme_primary" class="form-control" style="height:44px; padding:4px;" value="<?= e($s['theme_primary']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="theme_secondary">สีรอง (Secondary)</label>
                        <input type="color" id="theme_secondary" name="theme_secondary" class="form-control" style="height:44px; padding:4px;" value="<?= e($s['theme_secondary']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="theme_accent">สีเน้น / แถบทอง (Accent)</label>
                        <input type="color" id="theme_accent" name="theme_accent" class="form-control" style="height:44px; padding:4px;" value="<?= e($s['theme_accent']) ?>">
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ==================== แท็บ 2: ตั้งค่าหน้าแรก ==================== -->
    <div id="tab-home" class="tab-panel">
        <div class="card" style="margin-bottom:20px;">
            <div class="card-header"><h2><?= svg_icon('home', 19) ?> ปรับแต่งหน้าแรกเว็บไซต์ (index.php)</h2></div>
            <div class="card-body">
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ป้ายกำกับด้านบน (Badge)</label>
                        <input type="text" name="home_badge" class="form-control" value="<?= e($s['home_badge']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">หัวข้อหลักหน้าแรก (Hero Title)</label>
                        <input type="text" name="home_title" class="form-control" value="<?= e($s['home_title']) ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">คำโปรยอธิบายใต้หัวข้อ (Subtitle)</label>
                    <textarea name="home_subtitle" class="form-control" rows="2"><?= e($s['home_subtitle']) ?></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">ภาพพื้นหลังแบนเนอร์หน้าแรก (เช่น ภาพอาคารโรงเรียน — ไม่บังคับ)</label>
                    <input type="file" name="home_banner_file" class="form-control" accept="image/*">
                    <?php if (!empty($s['home_banner_image'])): ?>
                        <div style="margin-top:10px; display:flex; align-items:center; gap:12px;">
                            <img src="../<?= e($s['home_banner_image']) ?>" alt="Home Banner" style="height:64px; border-radius:6px; border:1px solid var(--border);">
                            <label class="checkbox-row" style="margin:0;">
                                <input type="checkbox" name="remove_home_banner" value="1">
                                <span>ลบภาพพื้นหลัง (กลับไปใช้สีไล่เฉดธีมโรงเรียน)</span>
                            </label>
                        </div>
                    <?php endif; ?>
                </div>

                <hr style="border:none; border-top:1px solid var(--border); margin:20px 0;">

                <label class="checkbox-row">
                    <input type="checkbox" name="home_show_stats" value="1" <?= $s['home_show_stats'] === '1' ? 'checked' : '' ?>>
                    <span>แสดงการ์ดสถิติภาพรวม 4 ช่องบนหน้าแรก (จำนวนโครงการสอบ, วิชา, นักเรียน, คะแนน)</span>
                </label>

                <label class="checkbox-row" style="margin-bottom:14px;">
                    <input type="checkbox" name="home_announcement_enabled" value="1" <?= $s['home_announcement_enabled'] === '1' ? 'checked' : '' ?>>
                    <span>เปิดแสดงกล่องประกาศสำคัญจากฝ่ายวิชาการบนหน้าแรก</span>
                </label>

                <div class="form-group">
                    <label class="form-label">หัวข้อประกาศ</label>
                    <input type="text" name="home_announcement_title" class="form-control" value="<?= e($s['home_announcement_title']) ?>">
                </div>

                <div class="form-group">
                    <label class="form-label">เนื้อหาประกาศ</label>
                    <textarea name="home_announcement_body" class="form-control" rows="4"><?= e($s['home_announcement_body']) ?></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">ข้อความส่วนท้ายเว็บไซต์ (Footer)</label>
                    <input type="text" name="footer_text" class="form-control" value="<?= e($s['footer_text']) ?>">
                </div>
            </div>
        </div>
    </div>

    <!-- ==================== แท็บ 3: ตั้งค่าหน้า Login นักเรียน ==================== -->
    <div id="tab-login" class="tab-panel">
        <div class="card" style="margin-bottom:20px;">
            <div class="card-header"><h2><?= svg_icon('login', 19) ?> ปรับแต่งหน้า Login นักเรียน (student_login.php)</h2></div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label">หัวข้อหน้าเข้าสู่ระบบ</label>
                    <input type="text" name="login_title" class="form-control" value="<?= e($s['login_title']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">คำอธิบายด้านซ้ายของหน้า Login</label>
                    <textarea name="login_subtitle" class="form-control" rows="2"><?= e($s['login_subtitle']) ?></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">ข้อความช่วยเหลือกรณีเข้าสู่ระบบไม่ได้</label>
                    <textarea name="login_help_text" class="form-control" rows="2"><?= e($s['login_help_text']) ?></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">ภาพพื้นหลังฝั่งซ้ายของหน้า Login (ไม่บังคับ)</label>
                    <input type="file" name="login_banner_file" class="form-control" accept="image/*">
                    <?php if (!empty($s['login_banner_image'])): ?>
                        <div style="margin-top:10px; display:flex; align-items:center; gap:12px;">
                            <img src="../<?= e($s['login_banner_image']) ?>" alt="Login Banner" style="height:64px; border-radius:6px; border:1px solid var(--border);">
                            <label class="checkbox-row" style="margin:0;">
                                <input type="checkbox" name="remove_login_banner" value="1">
                                <span>ลบภาพพื้นหลังหน้า Login</span>
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- ==================== แท็บ 4: ตั้งค่าหน้าผลสอบนักเรียน ==================== -->
    <div id="tab-portal" class="tab-panel">
        <div class="card" style="margin-bottom:20px;">
            <div class="card-header"><h2><?= svg_icon('chart', 19) ?> ปรับแต่งหน้าภายในของนักเรียน (student_dashboard.php)</h2></div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label">ข้อความต้อนรับด้านบนหน้าผลสอบนักเรียน</label>
                    <input type="text" name="portal_welcome_text" class="form-control" value="<?= e($s['portal_welcome_text']) ?>">
                </div>

                <div style="padding:16px; background:var(--surface-soft); border:1px solid var(--border); border-radius:var(--radius-sm); margin-bottom:16px;">
                    <label class="checkbox-row">
                        <input type="checkbox" name="portal_show_class_avg" value="1" <?= $s['portal_show_class_avg'] === '1' ? 'checked' : '' ?>>
                        <span><strong>แสดงค่าเฉลี่ยระดับชั้น</strong> เปรียบเทียบกับคะแนนของนักเรียน</span>
                    </label>
                    <label class="checkbox-row">
                        <input type="checkbox" name="portal_show_chart" value="1" <?= $s['portal_show_chart'] === '1' ? 'checked' : '' ?>>
                        <span><strong>แสดงกราฟวิเคราะห์คะแนนรายวิชา</strong> และกราฟแนวโน้มย้อนหลัง</span>
                    </label>
                    <label class="checkbox-row">
                        <input type="checkbox" name="portal_show_history" value="1" <?= $s['portal_show_history'] === '1' ? 'checked' : '' ?>>
                        <span><strong>เปิดให้ดูประวัติผลสอบย้อนหลัง</strong> ข้ามภาคเรียนและปีการศึกษา</span>
                    </label>
                    <label class="checkbox-row" style="margin-bottom:0;">
                        <input type="checkbox" name="portal_allow_print" value="1" <?= $s['portal_allow_print'] === '1' ? 'checked' : '' ?>>
                        <span><strong>อนุญาตให้นักเรียนพิมพ์ใบรายงานผลสอบ (A4 / PDF)</strong></span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="form-label">ข้อความหมายเหตุท้ายตารางผลสอบ / ใบพิมพ์รายงาน</label>
                    <textarea name="portal_footer_note" class="form-control" rows="2"><?= e($s['portal_footer_note']) ?></textarea>
                </div>
            </div>
        </div>

        <!-- ระบบประเมินผู้สอนก่อนดูคะแนน -->
        <div class="card" style="margin-bottom:20px;">
            <div class="card-header"><h2><?= svg_icon('star', 19) ?> ระบบประเมินครูผู้สอนก่อนดูคะแนนรายวิชา</h2></div>
            <div class="card-body">
                <div style="padding:14px 16px; background:#FFFDF5; border:1px solid #E9CE7C; border-radius:var(--radius-sm); margin-bottom:16px;">
                    <label class="checkbox-row" style="margin-bottom:0;">
                        <input type="checkbox" name="require_teacher_eval" value="1" <?= ($s['require_teacher_eval'] ?? '1') === '1' ? 'checked' : '' ?>>
                        <span><strong>เปิดใช้งานระบบบังคับประเมินครูผู้สอนก่อนดูคะแนนแต่ละวิชา</strong> (นักเรียนต้องประเมินรายวิชาก่อนปลดล็อกคะแนน และต้องประเมินครบทุกวิชาจึงจะพิมพ์ใบรายงานผลสอบทางการได้)</span>
                    </label>
                </div>

                <?php $eqList = get_eval_questions($s); ?>
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <div class="form-group">
                        <label class="form-label">หัวข้อประเมินข้อที่ <?= $i ?></label>
                        <input type="text" name="eval_q<?= $i ?>" class="form-control" value="<?= e($eqList[$i]) ?>">
                    </div>
                <?php endfor; ?>
            </div>
        </div>

        <!-- ตั้งค่าแบบฟอร์มรายงานทางการ A4, URL สแกนตรวจสอบ และชื่อเครือข่าย -->
        <div class="card" style="margin-bottom:20px;">
            <div class="card-header"><h2><?= svg_icon('verified', 19) ?> แบบฟอร์มรายงานผลการสอบทางการ (A4) &amp; การตรวจสอบเอกสาร</h2></div>
            <div class="card-body">
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ชื่อหัวเรื่องแบบฟอร์มทางการ</label>
                        <input type="text" name="report_title" class="form-control" value="<?= e($s['report_title']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">อักษรนำหน้าเลขที่เอกสาร (Prefix)</label>
                        <input type="text" name="report_doc_prefix" class="form-control" value="<?= e($s['report_doc_prefix']) ?>" placeholder="เช่น วผ.">
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ชื่อผู้ลงนามฝ่ายวิชาการ (เว้นว่างให้เป็นเส้นประ)</label>
                        <input type="text" name="report_signer_name" class="form-control" value="<?= e($s['report_signer_name']) ?>" placeholder="เช่น นายวิชาการ ดีเยี่ยม">
                    </div>
                    <div class="form-group">
                        <label class="form-label">ตำแหน่งผู้ลงนามฝ่ายวิชาการ</label>
                        <input type="text" name="report_signer_title" class="form-control" value="<?= e($s['report_signer_title']) ?>">
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ชื่อผู้อำนวยการสถานศึกษา (เว้นว่างจะแสดงเป็นช่องผู้ปกครองรับทราบ)</label>
                        <input type="text" name="report_director_name" class="form-control" value="<?= e($s['report_director_name']) ?>" placeholder="เว้นว่างหากต้องการให้ผู้ปกครองลงนามรับทราบ">
                    </div>
                    <div class="form-group">
                        <label class="form-label">ตำแหน่งผู้อำนวยการสถานศึกษา</label>
                        <input type="text" name="report_director_title" class="form-control" value="<?= e($s['report_director_title']) ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">URL หลักของเว็บสำหรับสร้าง QR Code ตรวจสอบเอกสาร (ไม่บังคับ)</label>
                    <input type="url" name="portal_public_url" class="form-control" value="<?= e($s['portal_public_url']) ?>" placeholder="เช่น https://exam.yourschool.ac.th (เว้นว่างเพื่อให้ระบบตรวจจับอัตโนมัติ)">
                    <div class="form-hint">หากโรงเรียนใช้งานผ่านโดเมนจริง แนะนำให้ระบุไว้เพื่อให้ QR Code บนกระดาษชี้ไปยัง URL สาธารณะที่ถูกต้องเสมอ</div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">กำหนดชื่อเครือข่ายตามช่วง IP ที่พิมพ์บนใบรายงาน (ไม่บังคับ — บรรทัดละ 1 รายการ)</label>
                    <textarea name="network_labels" class="form-control" rows="3" placeholder="192.168.1.=เครือข่ายห้องวิชาการ อาคาร 1&#10;10.10.=Wi-Fi ภายในโรงเรียน&#10;203.150.10.=อินเทอร์เน็ตหลักสถานศึกษา"><?= e($s['network_labels']) ?></textarea>
                    <div class="form-hint">รูปแบบ: <code>ช่วงต้นของ IP=ชื่อเครือข่าย</code> หากไม่กำหนด ระบบจะจำแนกประเภทเครือข่าย (Localhost / LAN ภายใน / Public Internet) พร้อมเลข IP ให้อัตโนมัติ</div>
                </div>
            </div>
        </div>
    </div>

    <div id="siteSettingsSubmitWrap" style="margin-bottom:26px;">
        <button type="submit" class="btn btn-primary btn-lg">
            <?= svg_icon('save', 18) ?> บันทึกการตั้งค่าหน้าเว็บทั้งหมด
        </button>
    </div>
</form>

<!-- ==================== แท็บ 5: เปลี่ยนรหัสผ่านฝ่ายวิชาการ ==================== -->
<div id="tab-account" class="tab-panel">
    <div class="card">
        <div class="card-header"><h2><?= svg_icon('shield', 19) ?> เปลี่ยนรหัสผ่านและชื่อผู้ดูแลระบบฝ่ายวิชาการ</h2></div>
        <div class="card-body">
            <form method="post" action="settings.php" style="max-width:520px;">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="change_password">

                <div class="form-group">
                    <label class="form-label">ชื่อ-ตำแหน่งผู้ดูแลระบบ</label>
                    <input type="text" name="full_name" class="form-control" value="<?= e($admin['full_name'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label">รหัสผ่านปัจจุบัน *</label>
                    <input type="password" name="current_password" class="form-control" required>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">รหัสผ่านใหม่ (เว้นว่างหากไม่เปลี่ยน)</label>
                        <input type="password" name="new_password" class="form-control" minlength="4">
                    </div>
                    <div class="form-group">
                        <label class="form-label">ยืนยันรหัสผ่านใหม่</label>
                        <input type="password" name="confirm_password" class="form-control" minlength="4">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('save', 16) ?> บันทึกข้อมูลบัญชี
                </button>
            </form>
        </div>
    </div>

    <div class="card" style="margin-top:20px;">
        <div class="card-header"><h2><?= svg_icon('shield', 19) ?> ตั้งค่าความปลอดภัยขั้นสูง (Security Hardening)</h2></div>
        <div class="card-body">
            <form method="post" action="settings.php" style="max-width:640px;">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="security_settings">

                <div class="form-group">
                    <label class="form-label">เวลาหมดอายุเซสชันอัตโนมัติเมื่อไม่ได้ใช้งาน (นาที) — สำหรับฝ่ายวิชาการและครู</label>
                    <input type="number" name="security_session_timeout_min" class="form-control" min="0" max="480" value="<?= (int)($s['security_session_timeout_min'] ?? 60) ?>">
                    <div class="form-hint">ค่าแนะนำ: <strong>60 นาที</strong> เพื่อป้องกันกรณีครูล็อกอินค้างไว้บนคอมพิวเตอร์ห้องพักครูหรือห้องคอม (ใส่ <code>0</code> หากต้องการปิด)</div>
                </div>

                <div class="form-group">
                    <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer;">
                        <input type="checkbox" name="security_trust_proxy" value="1" <?= ((string)($s['security_trust_proxy'] ?? '0') === '1') ? 'checked' : '' ?> style="margin-top:4px;">
                        <span>
                            <strong>เปิดโหมดอยู่หลัง Reverse Proxy / Cloudflare (Trust Forwarded IP Headers)</strong><br>
                            <span style="font-size:12.5px; color:var(--text-muted);">
                                ค่าเริ่มต้นคือ <strong>ปิด</strong> เพื่อป้องกันผู้ไม่หวังดีปลอม Header <code>X-Forwarded-For</code> หลบระบบจำกัดการสุ่มรหัสผ่าน — ให้ติ๊กเปิดเฉพาะเมื่อเซิร์ฟเวอร์ของโรงเรียนใช้งานผ่าน Cloudflare Tunnel, Cloudflare Proxy หรือ Nginx Reverse Proxy เท่านั้น
                            </span>
                        </span>
                    </label>
                </div>

                <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('save', 16) ?> บันทึกการตั้งค่าความปลอดภัย
                    </button>
                    <a href="evaluations.php#securityAuditLog" class="btn btn-secondary">
                        <?= svg_icon('history', 15) ?> เปิดดูบันทึกความปลอดภัย (Audit Log)
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<?php render_admin_layout_end(); ?>
