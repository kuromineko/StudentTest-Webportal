<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_portal_installed();

if (is_teacher_logged_in()) {
    redirect('teacher/index.php');
}

$s = get_settings();
$error = '';
$selectedCode = '';

// โหลดรายชื่อครูที่เปิดใช้งานเพื่อเลือกได้สะดวก (เหมือนหน้า Login โปรแกรม Desktop)
$activeTeachers = db()->query('SELECT teacher_code, first_name, last_name FROM teachers WHERE is_active = 1 ORDER BY teacher_code ASC')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ) กรุณาลองใหม่';
    } else {
        $selectedCode = trim((string)($_POST['teacher_code'] ?? ''));
        $password     = (string)($_POST['password'] ?? '');
        $res = login_teacher($selectedCode, $password);
        if ($res['ok']) {
            set_flash('success', 'เข้าสู่ระบบครูผู้สอนเรียบร้อยแล้ว ยินดีต้อนรับ ' . ($_SESSION['st_teacher_name'] ?? ''));
            redirect('teacher/index.php');
        }
        $error = $res['error'];
    }
}

render_head('เข้าสู่ระบบครูผู้สอน', '');
?>
<body>
<?php render_public_navbar('teacher_login'); ?>

<main class="auth-page">
    <div class="auth-split">
        <div class="auth-visual" style="background:linear-gradient(145deg, #0E3526, #165B40, #1E7E4A);">
            <div class="auth-visual-content">
                <?= render_school_logo($s, '', 'logo-md') ?>
                <h2>ระบบครูผู้สอน / ประจำวิชา</h2>
                <p>จัดการคลังข้อสอบ สร้างชุดข้อสอบสุ่ม พิมพ์กระดาษคำตอบ OMR และตรวจข้อสอบอัตโนมัติผ่านกล้องมือถือหรือไฟล์ภาพได้จากทุกอุปกรณ์</p>

                <div style="margin-top:26px; background:rgba(255,255,255,0.12); border:1px solid rgba(255,255,255,0.22); border-radius:8px; padding:14px 16px; font-size:13px; line-height:1.7;">
                    <div style="font-weight:700; color:#FFE79A; margin-bottom:4px;">ครบทุกขั้นตอนในระบบเดียว</div>
                    <div>1. บันทึกคลังข้อสอบพร้อมรูปภาพ หรือนำเข้า Excel</div>
                    <div>2. สุ่มชุดข้อสอบ 1–6 ชุด พิมพ์ A4 2 คอลัมน์ + บันทึกเฉลย</div>
                    <div>3. สร้างกระดาษคำตอบ OMR ฝนรหัสล่วงหน้า &amp; ตรวจ OMR อัตโนมัติ</div>
                </div>
            </div>
            <div style="position:relative; z-index:2; font-size:12.5px; color:rgba(255,255,255,0.78); margin-top:24px;">
                <?= e($s['school_name']) ?> · StudentTest Web Portal
            </div>
        </div>

        <div class="auth-form-pane">
            <h1>เข้าสู่ระบบครูผู้สอน</h1>
            <p class="auth-form-sub">เลือกรายชื่อหรือกรอกรหัสประจำตัวครู แล้วกรอกรหัสผ่านที่ได้รับจากฝ่ายวิชาการ</p>

            <?php render_flash(); ?>
            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= svg_icon('alert', 18) ?><div><?= e($error) ?></div></div>
            <?php endif; ?>

            <?php if (empty($activeTeachers)): ?>
                <div class="alert alert-warning">
                    <?= svg_icon('info', 18) ?>
                    <div>ยังไม่มีบัญชีครูผู้สอนในระบบ กรุณาแจ้งฝ่ายวิชาการเพิ่มรายชื่อครูที่เมนู <strong>2. ข้อมูลพื้นฐาน (วิชา/ครู/นร.)</strong></div>
                </div>
            <?php endif; ?>

            <form method="post" action="teacher_login.php">
                <?= csrf_field() ?>

                <?php if (!empty($activeTeachers)): ?>
                    <div class="form-group">
                        <label class="form-label" for="teacherSelect">เลือกชื่อครูผู้สอน (ช่วยกรอกรหัสอัตโนมัติ)</label>
                        <select id="teacherSelect" class="form-control">
                            <option value="">-- เลือกรายชื่อครู หรือพิมพ์รหัสครูด้านล่าง --</option>
                            <?php foreach ($activeTeachers as $t): ?>
                                <?php $full = trim($t['first_name'] . ' ' . $t['last_name']); ?>
                                <option value="<?= e($t['teacher_code']) ?>" <?= strcasecmp($selectedCode, (string)$t['teacher_code']) === 0 ? 'selected' : '' ?>>
                                    [<?= e($t['teacher_code']) ?>] <?= e($full) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label class="form-label" for="teacher_code">รหัสประจำตัวครู (Teacher Code) *</label>
                    <input type="text" id="teacher_code" name="teacher_code" class="form-control" value="<?= e($selectedCode) ?>" placeholder="เช่น T001" required autocomplete="username">
                </div>

                <div class="form-group">
                    <label class="form-label" for="teacher_pass">รหัสผ่าน *</label>
                    <div class="input-with-btn">
                        <input type="password" id="teacher_pass" name="password" class="form-control" required autocomplete="current-password">
                        <button type="button" class="input-eye-btn" data-toggle-password="teacher_pass" aria-label="แสดงรหัสผ่าน">
                            <?= svg_icon('eye', 18) ?>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-success btn-block btn-lg">
                    <?= svg_icon('login', 18) ?> เข้าสู่ระบบครูผู้สอน
                </button>
            </form>

            <div style="margin-top:18px; text-align:center; font-size:13px; color:var(--text-muted);">
                <a href="index.php" style="color:var(--primary); font-weight:600;">กลับหน้าแรกเว็บไซต์</a>
            </div>
        </div>
    </div>
</main>

<script>
document.getElementById('teacherSelect')?.addEventListener('change', function () {
    if (this.value) {
        document.getElementById('teacher_code').value = this.value;
        document.getElementById('teacher_pass')?.focus();
    }
});
</script>
<?php render_public_footer(); ?>

