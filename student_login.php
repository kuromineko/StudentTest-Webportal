<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_portal_installed('');

if (is_student_logged_in()) {
    redirect('student_dashboard.php');
}

$s = get_settings();
$mode = (string)($s['student_login_mode'] ?? 'citizen_full');
$error = '';
$inputStudentId = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ) กรุณารีเฟรชหน้าแล้วลองใหม่';
    } else {
        $inputStudentId = trim((string)($_POST['student_id'] ?? ''));
        $secretInput    = trim((string)($_POST['secret_code'] ?? ''));
        $res = login_student($inputStudentId, $secretInput, $mode);
        if ($res['ok']) {
            redirect('student_dashboard.php');
        } else {
            $error = $res['error'];
        }
    }
}

$hasBanner = !empty($s['login_banner_image']) && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $s['login_banner_image']));
$visualStyle = $hasBanner ? ' style="background-image:url(\'' . e($s['login_banner_image']) . '\');"' : '';

render_head('เข้าสู่ระบบนักเรียน', '');
?>
<body>
<?php render_public_navbar('student_login'); ?>

<main class="auth-page">
    <div class="auth-split">
        <!-- ฝั่งซ้าย: แบนเนอร์โรงเรียน -->
        <div class="auth-visual"<?= $visualStyle ?>>
            <?php if ($hasBanner): ?>
                <div class="auth-visual-overlay"></div>
            <?php endif; ?>
            <div class="auth-visual-content">
                <?= render_school_logo($s, '', 'logo-md') ?>
                <h2><?= e($s['school_name']) ?></h2>
                <p><?= e($s['login_subtitle']) ?></p>
            </div>

            <ul class="auth-features">
                <li><?= svg_icon('check_circle', 17) ?> <span>ตรวจสอบคะแนนสอบรายวิชาได้ทันที</span></li>
                <li><?= svg_icon('history', 17) ?> <span>ดูประวัติผลสอบย้อนหลังครบทุกภาคเรียน</span></li>
                <li><?= svg_icon('chart', 17) ?> <span>วิเคราะห์กราฟคะแนนเปรียบเทียบระดับชั้น</span></li>
                <li><?= svg_icon('print', 17) ?> <span>พิมพ์ใบรายงานผลสอบออนไลน์ขนาด A4</span></li>
            </ul>
        </div>

        <!-- ฝั่งขวา: ฟอร์มเข้าสู่ระบบ -->
        <div class="auth-form-pane">
            <h1><?= e($s['login_title']) ?></h1>
            <p class="auth-form-sub">กรุณาระบุข้อมูลประจำตัวนักเรียนเพื่อเข้าใช้งาน</p>

            <?php render_flash(); ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error">
                    <?= svg_icon('alert', 18) ?>
                    <div><?= e($error) ?></div>
                </div>
            <?php endif; ?>

            <form method="post" action="student_login.php" autocomplete="off">
                <?= csrf_field() ?>

                <div class="form-group">
                    <label class="form-label" for="student_id">รหัสประจำตัวนักเรียน</label>
                    <div class="input-wrap">
                        <span class="input-icon"><?= svg_icon('id_card', 18) ?></span>
                        <input type="text" id="student_id" name="student_id" class="form-control"
                               value="<?= e($inputStudentId) ?>" placeholder="เช่น 66001" required autofocus>
                    </div>
                </div>

                <?php if ($mode === 'citizen_full'): ?>
                    <div class="form-group">
                        <label class="form-label" for="secret_code">เลขประจำตัวประชาชน (13 หลัก)</label>
                        <div class="input-wrap">
                            <span class="input-icon"><?= svg_icon('lock', 18) ?></span>
                            <input type="password" id="secret_code" name="secret_code" class="form-control has-toggle"
                                   maxlength="13" inputmode="numeric" placeholder="กรอกเลขบัตรประชาชน 13 หลัก" required>
                            <button type="button" class="password-toggle" data-toggle-password="secret_code" aria-label="แสดงหรือซ่อนรหัส">
                                <?= svg_icon('eye', 18) ?>
                            </button>
                        </div>
                        <div class="form-hint">ใช้เลขประจำตัวประชาชน 13 หลักโดยไม่ต้องใส่ขีด (-)</div>
                    </div>
                <?php elseif ($mode === 'citizen_last4'): ?>
                    <div class="form-group">
                        <label class="form-label" for="secret_code">เลขท้ายบัตรประชาชน 4 หลัก</label>
                        <div class="input-wrap">
                            <span class="input-icon"><?= svg_icon('lock', 18) ?></span>
                            <input type="password" id="secret_code" name="secret_code" class="form-control has-toggle"
                                   maxlength="4" inputmode="numeric" placeholder="เช่น 9012" required>
                            <button type="button" class="password-toggle" data-toggle-password="secret_code" aria-label="แสดงหรือซ่อนรหัส">
                                <?= svg_icon('eye', 18) ?>
                            </button>
                        </div>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="secret_code" value="">
                <?php endif; ?>

                <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top:8px;">
                    <?= svg_icon('login', 18) ?> เข้าสู่ระบบตรวจสอบผลสอบ
                </button>
            </form>

            <?php if (trim((string)$s['login_help_text']) !== ''): ?>
                <div class="auth-help">
                    <?= svg_icon('info', 17) ?>
                    <div><?= e($s['login_help_text']) ?></div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php render_public_footer(); ?>

