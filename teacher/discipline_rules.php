<?php
/**
 * ตั้งค่าเกณฑ์คะแนนความประพฤติ เกณฑ์หักคะแนนจากการเช็คชื่อ (มา/สาย/ลาป่วย/ลากิจ/ขาด/หนีเรียน)
 * และคลังกฎระเบียบการตัด-เพิ่มคะแนนความประพฤติ (สำหรับครูฝ่ายกิจการนักเรียน / ฝ่ายปกครอง และฝ่ายวิชาการ)
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$actor    = require_student_affairs('../');
$pdo      = db();
$condCfg  = conduct_config();
$sAll     = get_settings();
$deptName = $condCfg['dept_name'];
$defEmbl  = (string)($sAll['letter_default_emblem'] ?? 'garuda');
$defPref  = (string)($sAll['letter_doc_prefix'] ?? 'ศธ 04000/');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('discipline_rules.php');
    }

    $action = (string)($_POST['action'] ?? '');
    $now    = date('Y-m-d H:i:s');

    if ($action === 'save_conduct_config') {
        $newDept = trim((string)($_POST['student_affairs_dept_name'] ?? '')) ?: 'ฝ่ายกิจการนักเรียน';
        $newHead = trim((string)($_POST['student_affairs_head_name'] ?? ''));
        $newEmbl = strtolower(trim((string)($_POST['letter_default_emblem'] ?? 'garuda')));
        if (!in_array($newEmbl, ['garuda', 'school', 'none'], true)) $newEmbl = 'garuda';
        $newPref = trim((string)($_POST['letter_doc_prefix'] ?? 'ศธ 04000/')) ?: 'ศธ 04000/';
        $base    = max(10, min(1000, (int)($_POST['conduct_base_score'] ?? 100)));
        $warn    = max(0, min($base, (int)($_POST['conduct_warn_threshold'] ?? 80)));
        $summon  = max(0, min($warn, (int)($_POST['conduct_summon_threshold'] ?? 70)));
        $prob    = max(0, min($summon, (int)($_POST['conduct_probation_threshold'] ?? 60)));
        $cntSubj = !empty($_POST['conduct_count_subject_att']) ? '1' : '0';

        $dPresent = max(-50, min(50, (int)($_POST['conduct_deduct_present'] ?? 0)));
        $dLate    = max(-50, min(50, (int)($_POST['conduct_deduct_late'] ?? -1)));
        $dSick    = max(-50, min(50, (int)($_POST['conduct_deduct_sick'] ?? 0)));
        $dLeave   = max(-50, min(50, (int)($_POST['conduct_deduct_leave'] ?? 0)));
        $dAbsent  = max(-50, min(50, (int)($_POST['conduct_deduct_absent'] ?? -2)));
        $dTruant  = max(-50, min(50, (int)($_POST['conduct_deduct_truant'] ?? -5)));

        save_settings([
            'student_affairs_dept_name'   => $newDept,
            'student_affairs_head_name'   => $newHead,
            'letter_default_emblem'       => $newEmbl,
            'letter_doc_prefix'           => $newPref,
            'conduct_base_score'          => (string)$base,
            'conduct_warn_threshold'      => (string)$warn,
            'conduct_summon_threshold'    => (string)$summon,
            'conduct_probation_threshold' => (string)$prob,
            'conduct_count_subject_att'   => $cntSubj,
            'conduct_deduct_present'      => (string)$dPresent,
            'conduct_deduct_late'         => (string)$dLate,
            'conduct_deduct_sick'         => (string)$dSick,
            'conduct_deduct_leave'        => (string)$dLeave,
            'conduct_deduct_absent'       => (string)$dAbsent,
            'conduct_deduct_truant'       => (string)$dTruant,
        ]);

        set_flash('success', 'บันทึกเกณฑ์คะแนนความประพฤติและเกณฑ์หักคะแนนจากการเช็คชื่อเรียบร้อยแล้ว (มีผลคำนวณทันทีทั้งระบบ)');
        redirect('discipline_rules.php');
    } elseif ($action === 'add_rule') {
        $code  = trim((string)($_POST['rule_code'] ?? ''));
        $rType = strtolower(trim((string)($_POST['rule_type'] ?? 'deduct')));
        if (!in_array($rType, ['deduct', 'bonus'], true)) $rType = 'deduct';
        $cat   = trim((string)($_POST['category'] ?? 'วินัย/ความประพฤติ')) ?: 'วินัย/ความประพฤติ';
        $title = trim((string)($_POST['title'] ?? ''));
        $pts   = (int)($_POST['points'] ?? 5);
        $pts   = $rType === 'deduct' ? -abs($pts) : abs($pts);

        if ($title === '' || $pts === 0) {
            set_flash('error', 'กรุณาระบุชื่อกฎระเบียบและจำนวนคะแนนที่ไม่เป็น 0');
            redirect('discipline_rules.php');
        }
        $maxOrd = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM discipline_rules')->fetchColumn();
        $pdo->prepare('INSERT INTO discipline_rules (rule_code, rule_type, category, title, points, sort_order, is_active, created_at) VALUES (:c, :rt, :cat, :ttl, :pts, :ord, 1, :dt)')
            ->execute([':c' => $code, ':rt' => $rType, ':cat' => $cat, ':ttl' => $title, ':pts' => $pts, ':ord' => $maxOrd + 1, ':dt' => $now]);

        set_flash('success', "เพิ่มกฎระเบียบ \"{$title}\" ({$pts} คะแนน) เรียบร้อยแล้ว");
        redirect('discipline_rules.php');
    } elseif ($action === 'delete_rule') {
        $rid = (int)($_POST['rule_id'] ?? 0);
        if ($rid > 0) {
            $pdo->prepare('DELETE FROM discipline_rules WHERE id = :id')->execute([':id' => $rid]);
            set_flash('success', 'ลบกฎระเบียบเรียบร้อยแล้ว');
        }
        redirect('discipline_rules.php');
    }
}

$condCfg  = conduct_config();
$sAll     = get_settings();
$deptName = $condCfg['dept_name'];
$defEmbl  = (string)($sAll['letter_default_emblem'] ?? 'garuda');
$defPref  = (string)($sAll['letter_doc_prefix'] ?? 'ศธ 04000/');
$rules    = $pdo->query('SELECT * FROM discipline_rules ORDER BY rule_type ASC, sort_order ASC, id ASC')->fetchAll();

$useTeacherShell = is_teacher_logged_in();
if ($useTeacherShell) {
    render_teacher_layout_start("ตั้งเกณฑ์คะแนนความประพฤติ & เกณฑ์เช็คชื่อ ({$deptName})", 'discipline_rules');
} else {
    render_head("ตั้งเกณฑ์คะแนนความประพฤติ ({$deptName})", '../');
    echo '<body class="admin-body"><div style="max-width:1180px; margin:0 auto; padding:20px;">';
    echo '<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:10px;">';
    echo '<h1 style="margin:0; font-size:21px; color:var(--primary);">' . svg_icon('settings', 22) . ' ตั้งเกณฑ์คะแนนความประพฤติ &amp; กฎระเบียบ (' . e($deptName) . ')</h1>';
    echo '<div style="display:flex; gap:8px;"><a href="student_affairs.php" class="btn btn-secondary btn-sm">' . svg_icon('shield', 14) . ' หน้า' . e($deptName) . '</a><a href="../admin/student_affairs.php" class="btn btn-primary btn-sm">' . svg_icon('arrow_left', 14) . ' กลับหน้าฝ่ายวิชาการ</a></div>';
    echo '</div>';
    render_flash_messages();
}
?>

<!-- ส่วนที่ 1 & 2: ตั้งค่าชื่อฝ่าย เกณฑ์ระดับคะแนน และเกณฑ์หักคะแนนจากการเช็คชื่อ -->
<div class="card" style="margin-bottom:22px;">
    <div class="card-header">
        <h2><?= svg_icon('settings', 19) ?> เกณฑ์คะแนนความประพฤติและเกณฑ์หักคะแนนจากการเช็คชื่อ</h2>
        <a href="student_affairs.php" class="btn btn-secondary btn-sm"><?= svg_icon('arrow_left', 13) ?> กลับหน้า<?= e($deptName) ?></a>
    </div>
    <form method="post" action="discipline_rules.php" class="card-body">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_conduct_config">

        <h3 style="font-size:15px; color:var(--primary); margin:0 0 10px;">1. ข้อมูลหน่วยงานและเกณฑ์ระดับการตักเตือน</h3>
        <div class="form-grid" style="grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:12px; margin-bottom:18px;">
            <div class="form-group" style="margin:0;">
                <label class="form-label">ชื่อฝ่ายที่ใช้ในโรงเรียน</label>
                <input type="text" name="student_affairs_dept_name" class="form-control" value="<?= e($condCfg['dept_name']) ?>" required placeholder="เช่น ฝ่ายปกครอง / ฝ่ายกิจการนักเรียน">
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">ชื่อหัวหน้าฝ่าย (ลงนาม A4)</label>
                <input type="text" name="student_affairs_head_name" class="form-control" value="<?= e($condCfg['head_name']) ?>" placeholder="ชื่อ-สกุล หัวหน้าฝ่าย">
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">หัวตราตั้งต้นหนังสือเชิญ (กน.03)</label>
                <select name="letter_default_emblem" class="form-control">
                    <option value="garuda" <?= $defEmbl === 'garuda' ? 'selected' : '' ?>>ตราครุฑ (หนังสือราชการ)</option>
                    <option value="school" <?= $defEmbl === 'school' ? 'selected' : '' ?>>ตราโรงเรียน</option>
                    <option value="none" <?= $defEmbl === 'none' ? 'selected' : '' ?>>ไม่ใส่ตรา</option>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">รหัสเลขที่หนังสือราชการตั้งต้น</label>
                <input type="text" name="letter_doc_prefix" class="form-control" value="<?= e($defPref) ?>" placeholder="เช่น ศธ 04267.31/">
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">คะแนนตั้งต้นทุกคน</label>
                <input type="number" name="conduct_base_score" class="form-control" value="<?= (int)$condCfg['base_score'] ?>" min="10" max="1000" required>
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">เกณฑ์ตักเตือน (ต่ำกว่า)</label>
                <input type="number" name="conduct_warn_threshold" class="form-control" value="<?= (int)$condCfg['warn_threshold'] ?>" min="0" max="1000">
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">เกณฑ์เชิญผู้ปกครอง (ต่ำกว่า)</label>
                <input type="number" name="conduct_summon_threshold" class="form-control" value="<?= (int)$condCfg['summon_threshold'] ?>" min="0" max="1000">
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">เกณฑ์ทัณฑ์บน (ต่ำกว่า)</label>
                <input type="number" name="conduct_probation_threshold" class="form-control" value="<?= (int)$condCfg['probation_threshold'] ?>" min="0" max="1000">
            </div>
        </div>

        <h3 style="font-size:15px; color:var(--primary); margin:0 0 8px;">2. เกณฑ์หัก / เพิ่มคะแนนอัตโนมัติจากการเช็คชื่อแต่ละสถานะ (ใส่ค่าลบเพื่อหัก เช่น -2, -5 หรือ 0 หากไม่หัก)</h3>
        <div class="form-grid" style="grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:12px; margin-bottom:14px;">
            <div class="form-group" style="margin:0; padding:10px; border-radius:8px; background:#F0FDF4; border:1px solid #BBF7D0;">
                <label class="form-label" style="color:#166534;">มาเรียน (present)</label>
                <input type="number" name="conduct_deduct_present" class="form-control" value="<?= (int)$condCfg['att_points']['present'] ?>" min="-50" max="50">
            </div>
            <div class="form-group" style="margin:0; padding:10px; border-radius:8px; background:#FFFBEB; border:1px solid #FDE68A;">
                <label class="form-label" style="color:#92400E;">มาสาย (late)</label>
                <input type="number" name="conduct_deduct_late" class="form-control" value="<?= (int)$condCfg['att_points']['late'] ?>" min="-50" max="50">
            </div>
            <div class="form-group" style="margin:0; padding:10px; border-radius:8px; background:#F0F9FF; border:1px solid #BAE6FD;">
                <label class="form-label" style="color:#075985;">ลาป่วย (sick)</label>
                <input type="number" name="conduct_deduct_sick" class="form-control" value="<?= (int)$condCfg['att_points']['sick'] ?>" min="-50" max="50">
            </div>
            <div class="form-group" style="margin:0; padding:10px; border-radius:8px; background:#F5F3FF; border:1px solid #DDD6FE;">
                <label class="form-label" style="color:#5B21B6;">ลากิจ / ลา (leave)</label>
                <input type="number" name="conduct_deduct_leave" class="form-control" value="<?= (int)$condCfg['att_points']['leave'] ?>" min="-50" max="50">
            </div>
            <div class="form-group" style="margin:0; padding:10px; border-radius:8px; background:#FEF2F2; border:1px solid #FECACA;">
                <label class="form-label" style="color:#B91C1C;">ขาดเรียน (absent)</label>
                <input type="number" name="conduct_deduct_absent" class="form-control" value="<?= (int)$condCfg['att_points']['absent'] ?>" min="-50" max="50">
            </div>
            <div class="form-group" style="margin:0; padding:10px; border-radius:8px; background:#FEF2F2; border:2px solid #991B1B;">
                <label class="form-label" style="color:#7F1D1D;">หนีเรียน (truant)</label>
                <input type="number" name="conduct_deduct_truant" class="form-control" value="<?= (int)$condCfg['att_points']['truant'] ?>" min="-50" max="50">
            </div>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
            <label style="display:inline-flex; align-items:center; gap:8px; cursor:pointer; font-size:13.5px; font-weight:600;">
                <input type="checkbox" name="conduct_count_subject_att" value="1" <?= $condCfg['count_subject_att'] ? 'checked' : '' ?>>
                นับหักคะแนนจากการเช็คชื่อรายวิชา (คาบสอน) ร่วมกับการเช็คชื่อโฮมรูมด้วย
            </label>
            <button type="submit" class="btn btn-success">
                <?= svg_icon('save', 15) ?> บันทึกเกณฑ์ทั้งหมด
            </button>
        </div>
    </form>
</div>

<!-- ส่วนที่ 3: คลังกฎระเบียบการตัดคะแนน & เพิ่มคะแนนความดี -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-header">
        <h2><?= svg_icon('plus', 18) ?> เพิ่มรายการกฎระเบียบการตัดคะแนน / เพิ่มคะแนนความดี</h2>
    </div>
    <form method="post" action="discipline_rules.php" class="card-body">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_rule">
        <div class="form-grid" style="grid-template-columns:0.7fr 1fr 1.1fr 2fr 0.8fr auto; gap:10px; align-items:end;">
            <div class="form-group" style="margin:0;">
                <label class="form-label">รหัสข้อ</label>
                <input type="text" name="rule_code" class="form-control" placeholder="เช่น D07">
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">ประเภท</label>
                <select name="rule_type" class="form-control">
                    <option value="deduct">ตัดคะแนน (-)</option>
                    <option value="bonus">เพิ่มความดี (+)</option>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">หมวดหมู่</label>
                <input type="text" name="category" class="form-control" value="วินัย/ความประพฤติ" placeholder="เช่น เครื่องแต่งกาย">
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">รายละเอียดระเบียบ / ความดี *</label>
                <input type="text" name="title" class="form-control" required placeholder="เช่น ไม่สวมรองเท้าตามระเบียบ / ช่วยทำความสะอาด">
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">จำนวนคะแนน *</label>
                <input type="number" name="points" class="form-control" value="5" min="1" max="100" required>
            </div>
            <div>
                <button type="submit" class="btn btn-primary" style="height:42px; white-space:nowrap;">
                    <?= svg_icon('plus', 14) ?> เพิ่มรายการ
                </button>
            </div>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('list', 18) ?> คลังกฎระเบียบคะแนนความประพฤติของโรงเรียน (<?= count($rules) ?> รายการ)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:78px;">รหัส</th>
                    <th style="width:120px;">ประเภท</th>
                    <th style="width:165px;">หมวดหมู่</th>
                    <th>รายละเอียดกฎระเบียบ / รายการความดี</th>
                    <th class="text-center" style="width:105px;">คะแนน</th>
                    <th class="text-center" style="width:85px;">ลบ</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rules as $rl): ?>
                    <?php $isBonus = ((string)$rl['rule_type'] === 'bonus'); ?>
                    <tr>
                        <td><strong><?= e($rl['rule_code'] ?: '-') ?></strong></td>
                        <td>
                            <span class="badge <?= $isBonus ? 'badge-published' : 'badge-improve' ?>">
                                <?= $isBonus ? 'เพิ่มความดี (+)' : 'ตัดคะแนน (-)' ?>
                            </span>
                        </td>
                        <td style="font-size:13px; color:var(--text-muted);"><?= e($rl['category']) ?></td>
                        <td><strong><?= e($rl['title']) ?></strong></td>
                        <td class="text-center">
                            <strong style="font-size:15px; color:<?= $isBonus ? '#166534' : '#B91C1C' ?>;">
                                <?= (int)$rl['points'] > 0 ? ('+' . (int)$rl['points']) : (int)$rl['points'] ?>
                            </strong>
                        </td>
                        <td class="text-center">
                            <form method="post" action="discipline_rules.php" onsubmit="return confirm('ยืนยันลบกฎระเบียบข้อนี้?');" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_rule">
                                <input type="hidden" name="rule_id" value="<?= (int)$rl['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 12) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
if ($useTeacherShell) {
    render_teacher_layout_end();
} else {
    echo '</div></body></html>';
}
?>

