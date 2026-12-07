<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_portal_installed('');

if (is_admin_logged_in()) {
    redirect('admin/index.php');
}

$s = get_settings();
$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ) กรุณาลองใหม่';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        if ($username === '' || $password === '') {
            $error = 'กรุณากรอกชื่อผู้ใช้และรหัสผ่านให้ครบถ้วน';
        } elseif (login_admin($username, $password)) {
            redirect('admin/index.php');
        } else {
            $error = 'ชื่อผู้ใช้หรือรหัสผ่านฝ่ายวิชาการไม่ถูกต้อง';
        }
    }
}

render_head('เข้าสู่ระบบฝ่ายวิชาการ', '');
?>
<body>
<?php render_public_navbar('admin_login'); ?>

<main class="auth-page">
    <div class="auth-split" style="max-width:860px;">
        <div class="auth-visual">
            <div class="auth-visual-content">
                <?= render_school_logo($s, '', 'logo-md') ?>
                <h2>ระบบจัดการฝ่ายวิชาการ</h2>
                <p><?= e($s['school_name']) ?></p>
            </div>
            <ul class="auth-features">
                <li><?= svg_icon('upload', 17) ?> <span>นำเข้าไฟล์ .STDB จากโปรแกรม StudentTest</span></li>
                <li><?= svg_icon('clipboard', 17) ?> <span>ควบคุมการเปิด/ปิดประกาศผลสอบแต่ละโครงการ</span></li>
                <li><?= svg_icon('palette', 17) ?> <span>ปรับแต่งหน้าแรก หน้า Login และหน้าผลสอบนักเรียน</span></li>
            </ul>
        </div>

        <div class="auth-form-pane">
            <h1>เข้าสู่ระบบฝ่ายวิชาการ</h1>
            <p class="auth-form-sub">เฉพาะเจ้าหน้าที่กลุ่มบริหารงานวิชาการ / ทะเบียนวัดผล</p>

            <?php render_flash(); ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= svg_icon('alert', 18) ?><div><?= e($error) ?></div></div>
            <?php endif; ?>

            <form method="post" action="admin_login.php">
                <?= csrf_field() ?>

                <div class="form-group">
                    <label class="form-label" for="username">ชื่อผู้ใช้งาน (Username)</label>
                    <div class="input-wrap">
                        <span class="input-icon"><?= svg_icon('user', 18) ?></span>
                        <input type="text" id="username" name="username" class="form-control" value="<?= e($username) ?>" required autofocus>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">รหัสผ่าน (Password)</label>
                    <div class="input-wrap">
                        <span class="input-icon"><?= svg_icon('lock', 18) ?></span>
                        <input type="password" id="password" name="password" class="form-control has-toggle" required>
                        <button type="button" class="password-toggle" data-toggle-password="password" aria-label="แสดงหรือซ่อนรหัสผ่าน">
                            <?= svg_icon('eye', 18) ?>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top:8px;">
                    <?= svg_icon('shield', 18) ?> เข้าสู่ระบบจัดการ
                </button>
            </form>

            <div style="margin-top:16px; text-align:center;">
                <a href="index.php" style="font-size:13.5px; display:inline-flex; align-items:center; gap:6px;">
                    <?= svg_icon('arrow_left', 15) ?> กลับไปหน้าแรกเว็บไซต์
                </a>
            </div>
        </div>
    </div>
</main>

<?php render_public_footer(); ?>

