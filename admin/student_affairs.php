<?php
/**
 * กำหนดชื่อฝ่ายและแต่งตั้งครูฝ่ายกิจการนักเรียน / ฝ่ายปกครอง (เฉพาะฝ่ายวิชาการ/ผู้ดูแลระบบ)
 * ครูที่ได้รับมอบหมายจะเห็นเมนูฝ่ายกิจการนักเรียน/ปกครองขึ้นอัตโนมัติเมื่อเข้าสู่ระบบครู
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo      = db();
$s        = get_settings();
$deptName = student_affairs_dept_name();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('student_affairs.php');
    }

    $action = (string)($_POST['action'] ?? '');
    $now    = date('Y-m-d H:i:s');

    if ($action === 'save_dept_info') {
        $newDept = trim((string)($_POST['student_affairs_dept_name'] ?? ''));
        $newHead = trim((string)($_POST['student_affairs_head_name'] ?? ''));
        if ($newDept === '') {
            $newDept = 'ฝ่ายกิจการนักเรียน';
        }
        save_settings([
            'student_affairs_dept_name' => $newDept,
            'student_affairs_head_name' => $newHead,
        ]);
        set_flash('success', "บันทึกชื่อหน่วยงานเป็น \"{$newDept}\" เรียบร้อยแล้ว ชื่อนี้จะแสดงในเมนูครูที่รับผิดชอบ หน้านักเรียน และเอกสารรายงาน A4 ทุกฉบับ");
        redirect('student_affairs.php');
    } elseif ($action === 'add_staff') {
        $tCode = trim((string)($_POST['teacher_code'] ?? ''));
        $role  = trim((string)($_POST['role_title'] ?? 'ครูประจำฝ่าย')) ?: 'ครูประจำฝ่าย';
        if ($tCode === '') {
            set_flash('error', 'กรุณาเลือกครูผู้รับผิดชอบ');
            redirect('student_affairs.php');
        }
        $tStmt = $pdo->prepare('SELECT teacher_code, first_name, last_name FROM teachers WHERE teacher_code = :c LIMIT 1');
        $tStmt->execute([':c' => $tCode]);
        $tRow = $tStmt->fetch();
        if (!$tRow) {
            set_flash('error', 'ไม่พบข้อมูลครูรหัสนี้ในระบบ');
            redirect('student_affairs.php');
        }
        $tName = trim((string)$tRow['first_name'] . ' ' . (string)$tRow['last_name']);
        $up = $pdo->prepare('
            INSERT INTO student_affairs_staff (teacher_code, teacher_name, role_title, created_at)
            VALUES (:tc, :tn, :rl, :dt)
            ON CONFLICT(teacher_code) DO UPDATE SET
                teacher_name = excluded.teacher_name,
                role_title   = excluded.role_title
        ');
        $up->execute([':tc' => (string)$tRow['teacher_code'], ':tn' => $tName, ':rl' => $role, ':dt' => $now]);

        // หากตั้งเป็นหัวหน้าฝ่ายและยังไม่ได้กรอกชื่อหัวหน้าฝ่ายใน settings ให้เติมให้อัตโนมัติ
        if (strpos($role, 'หัวหน้า') !== false && trim((string)($s['student_affairs_head_name'] ?? '')) === '') {
            set_setting('student_affairs_head_name', $tName);
        }

        set_flash('success', "มอบหมาย {$tName} ({$role}) ประจำ{$deptName} เรียบร้อยแล้ว — เมนู{$deptName}จะแสดงอัตโนมัติในระบบครูของท่านนี้ทันที");
        redirect('student_affairs.php');
    } elseif ($action === 'remove_staff') {
        $staffId = (int)($_POST['staff_id'] ?? 0);
        if ($staffId > 0) {
            $pdo->prepare('DELETE FROM student_affairs_staff WHERE id = :id')->execute([':id' => $staffId]);
            set_flash('success', "ยกเลิกสิทธิ์ประจำ{$deptName}เรียบร้อยแล้ว");
        }
        redirect('student_affairs.php');
    }
}

$s        = get_settings(true);
$deptName = student_affairs_dept_name();
$headName = trim((string)($s['student_affairs_head_name'] ?? ''));
$condCfg  = conduct_config();

$staffList = $pdo->query("
    SELECT * FROM student_affairs_staff
    ORDER BY CASE WHEN role_title LIKE 'หัวหน้า%' THEN 1 WHEN role_title LIKE 'รอง%' THEN 2 ELSE 3 END, id ASC
")->fetchAll();

$teachers = $pdo->query('SELECT teacher_code, first_name, last_name FROM teachers WHERE is_active = 1 ORDER BY teacher_code ASC')->fetchAll();

$presets = [
    'ฝ่ายกิจการนักเรียน',
    'ฝ่ายปกครอง',
    'กลุ่มบริหารงานกิจการนักเรียน',
    'งานส่งเสริมความประพฤตินักเรียน',
];

render_admin_layout_start("กำหนด{$deptName} / ฝ่ายปกครอง", 'student_affairs');
?>

<div class="card" style="margin-bottom:20px;">
    <div class="card-header">
        <h2><?= svg_icon('settings', 19) ?> ตั้งชื่อหน่วยงาน (ใช้แสดงในเมนูครู รายงาน A4 และหน้านักเรียน)</h2>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="../teacher/student_affairs.php" class="btn btn-primary btn-sm" target="_blank">
                <?= svg_icon('shield', 14) ?> เปิดหน้า<?= e($deptName) ?>
            </a>
            <a href="../teacher/discipline_rules.php" class="btn btn-secondary btn-sm" target="_blank">
                <?= svg_icon('edit', 14) ?> ตั้งเกณฑ์หักคะแนนเช็คชื่อ &amp; กฎระเบียบ
            </a>
        </div>
    </div>
    <form method="post" action="student_affairs.php" class="card-body">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_dept_info">

        <div class="form-grid" style="grid-template-columns:1.2fr 1.2fr auto; gap:12px; align-items:end;">
            <div class="form-group" style="margin:0;">
                <label class="form-label">ชื่อฝ่ายที่โรงเรียนใช้ *</label>
                <input type="text" id="deptNameInput" name="student_affairs_dept_name" class="form-control" value="<?= e($deptName) ?>" required placeholder="เช่น ฝ่ายปกครอง หรือ ฝ่ายกิจการนักเรียน">
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">ชื่อ-สกุล หัวหน้าฝ่าย (สำหรับช่องลงนามรายงาน A4)</label>
                <input type="text" name="student_affairs_head_name" class="form-control" value="<?= e($headName) ?>" placeholder="เช่น นายสมศักดิ์ รักษาวินัย">
            </div>
            <div>
                <button type="submit" class="btn btn-success" style="height:42px;">
                    <?= svg_icon('save', 15) ?> บันทึกชื่อฝ่าย
                </button>
            </div>
        </div>

        <div style="margin-top:10px; display:flex; align-items:center; gap:6px; flex-wrap:wrap; font-size:12.5px;">
            <span style="color:var(--text-muted);">เลือกชื่อมาตรฐานด่วน:</span>
            <?php foreach ($presets as $pr): ?>
                <button type="button" class="btn btn-secondary btn-sm dept-preset-btn" data-name="<?= e($pr) ?>"><?= e($pr) ?></button>
            <?php endforeach; ?>
        </div>

        <div style="margin-top:12px; padding:10px 14px; border-radius:8px; background:#F8FAFC; border:1px solid var(--border); font-size:12.5px; color:var(--text-muted);">
            <strong>เกณฑ์หักคะแนนเช็คชื่อปัจจุบัน:</strong>
            คะแนนตั้งต้น <strong><?= (int)$condCfg['base_score'] ?></strong> ·
            มา <strong><?= (int)$condCfg['att_points']['present'] ?></strong> ·
            สาย <strong><?= (int)$condCfg['att_points']['late'] ?></strong> ·
            ลาป่วย <strong><?= (int)$condCfg['att_points']['sick'] ?></strong> ·
            ลากิจ <strong><?= (int)$condCfg['att_points']['leave'] ?></strong> ·
            ขาด <strong style="color:#DC2626;"><?= (int)$condCfg['att_points']['absent'] ?></strong> ·
            หนีเรียน <strong style="color:#7F1D1D;"><?= (int)$condCfg['att_points']['truant'] ?></strong> คะแนน
            (ครูที่รับหน้าที่<?= e($deptName) ?>สามารถปรับแก้เกณฑ์เหล่านี้และเพิ่มกฎระเบียบได้เองที่เมนูตั้งเกณฑ์คะแนน)
        </div>
    </form>
</div>

<div class="card" style="margin-bottom:20px;">
    <div class="card-header">
        <h2><?= svg_icon('plus', 18) ?> แต่งตั้งครูผู้รับผิดชอบประจำ<?= e($deptName) ?></h2>
    </div>
    <form method="post" action="student_affairs.php" class="card-body">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_staff">
        <div class="form-grid" style="grid-template-columns:2fr 1.2fr auto; gap:12px; align-items:end;">
            <div class="form-group" style="margin:0;">
                <label class="form-label">เลือกครูผู้สอน *</label>
                <select name="teacher_code" class="form-control" required>
                    <option value="">-- เลือกครูที่จะมอบหมายหน้าที่ --</option>
                    <?php foreach ($teachers as $t): ?>
                        <option value="<?= e($t['teacher_code']) ?>">[<?= e($t['teacher_code']) ?>] <?= e(trim($t['first_name'] . ' ' . $t['last_name'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">ตำแหน่งในฝ่าย</label>
                <select name="role_title" class="form-control">
                    <option value="หัวหน้าฝ่าย">หัวหน้าฝ่าย</option>
                    <option value="รองหัวหน้าฝ่าย">รองหัวหน้าฝ่าย</option>
                    <option value="ครูประจำฝ่าย" selected>ครูประจำฝ่าย</option>
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-primary" style="height:42px;">
                    <?= svg_icon('plus', 15) ?> มอบหมายหน้าที่
                </button>
            </div>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('shield', 19) ?> รายชื่อครูผู้ปฏิบัติหน้าที่<?= e($deptName) ?> (<?= count($staffList) ?> คน)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:110px;">รหัสครู</th>
                    <th>ชื่อ - นามสกุล</th>
                    <th style="width:180px;">ตำแหน่งในฝ่าย</th>
                    <th style="width:170px;">วันที่มอบหมาย</th>
                    <th class="text-center" style="width:100px;">จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($staffList)): ?>
                    <tr>
                        <td colspan="5" class="text-center" style="padding:28px; color:var(--text-muted);">
                            ยังไม่ได้แต่งตั้งครูประจำ<?= e($deptName) ?> — เมื่อแต่งตั้งแล้ว ครูท่านนั้นจะเห็นเมนู<?= e($deptName) ?>ขึ้นในแถบซ้ายของระบบครูโดยอัตโนมัติ
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($staffList as $st): ?>
                        <tr>
                            <td><span class="badge badge-published"><?= e($st['teacher_code']) ?></span></td>
                            <td><strong><?= e($st['teacher_name']) ?></strong></td>
                            <td><span class="badge badge-fair"><?= e($st['role_title']) ?></span></td>
                            <td style="font-size:12.5px; color:var(--text-muted);"><?= e(format_thai_datetime((string)$st['created_at'])) ?></td>
                            <td class="text-center">
                                <form method="post" action="student_affairs.php" onsubmit="return confirm('ยืนยันยกเลิกสิทธิ์ประจำฝ่ายของครูท่านนี้?');" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="remove_staff">
                                    <input type="hidden" name="staff_id" value="<?= (int)$st['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 13) ?> ยกเลิก</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.querySelectorAll('.dept-preset-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var inp = document.getElementById('deptNameInput');
        if (inp) inp.value = btn.getAttribute('data-name') || '';
    });
});
</script>

<?php render_admin_layout_end(); ?>

