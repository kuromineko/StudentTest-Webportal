<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/omr_sheet.php';

$teacher  = require_teacher('../');
$pdo      = db();
$s        = get_settings();
$assigned = get_teacher_assigned_subjects((string)$teacher['teacher_code']);

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$activeSubject = resolve_teacher_exam_subject($esId, $teacher);

if (!$activeSubject) {
    set_flash('warning', 'ยังไม่มีรายวิชาที่ได้รับมอบหมายให้คุณ กรุณาติดต่อฝ่ายวิชาการ');
    redirect('index.php');
}

$esId       = (int)$activeSubject['id'];
$classLevel = (string)$activeSubject['class_level'];
$totalQ     = max(1, min(100, (int)$activeSubject['total_questions'] ?: 40));
$autoLayout = ($totalQ > 60) ? 100 : 60;

// ห้องเรียนในระดับชั้นนี้
$roomStmt = $pdo->prepare("SELECT DISTINCT room FROM students WHERE (:lvl = '' OR level = :lvl2) AND room != '' ORDER BY CAST(room AS INTEGER), room");
$roomStmt->execute([':lvl' => $classLevel, ':lvl2' => $classLevel]);
$rooms = $roomStmt->fetchAll(PDO::FETCH_COLUMN);

$stuCountStmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE (:lvl = '' OR level = :lvl2)");
$stuCountStmt->execute([':lvl' => $classLevel, ':lvl2' => $classLevel]);
$stuCount = (int)$stuCountStmt->fetchColumn();

$previewTheme  = (string)($_GET['theme'] ?? 'navy');
$previewLayout = isset($_GET['layout']) ? ((int)$_GET['layout'] === 100 ? 100 : 60) : $autoLayout;

$previewSvg = StOmrSheet::renderSvg([
    'school_name'     => (string)$s['school_name'],
    'project_line'    => $activeSubject['project_name'] . ' (' . $activeSubject['semester'] . '/' . $activeSubject['academic_year'] . ')',
    'subject_code'    => (string)$activeSubject['subject_code'],
    'subject_name'    => (string)$activeSubject['subject_name'],
    'student_id'      => '66001',
    'student_name'    => 'ตัวอย่าง ชื่อ-นามสกุลนักเรียน',
    'class_room'      => $classLevel . '/1',
    'seat_no'         => '1',
    'prefill_id'      => true,
    'layout_mode'     => $previewLayout,
    'total_questions' => $totalQ,
    'theme'           => $previewTheme,
]);

render_teacher_layout_start('สร้างกระดาษคำตอบ OMR (Vector SVG)', 'answer_sheet', $activeSubject);
?>

<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <form method="get" action="answer_sheet.php" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <label class="form-label" style="margin:0;">เลือกรายวิชา:</label>
            <select name="es_id" class="form-control" style="width:auto; min-width:280px;" onchange="this.form.submit()">
                <?php foreach ($assigned as $a): ?>
                    <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === $esId ? 'selected' : '' ?>>
                        <?= e($a['subject_code']) ?> <?= e($a['subject_name']) ?> (<?= e($a['class_level']) ?> — <?= e($a['project_name']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <a href="omr_grader.php?es_id=<?= $esId ?>" class="btn btn-success btn-sm">
            <?= svg_icon('camera', 14) ?> ไปขั้นถัดไป: ตรวจข้อสอบ OMR อัตโนมัติ
        </a>
    </div>
</div>

<div class="form-grid-2" style="align-items:start;">
    <!-- ฝั่งซ้าย: ตั้งค่ารูปแบบการพิมพ์กระดาษ OMR -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('omr', 18) ?> ตั้งค่าการพิมพ์กระดาษคำตอบ OMR</h2>
        </div>
        <div class="card-body">
            <form method="get" action="answer_sheet_print.php" target="_blank">
                <input type="hidden" name="es_id" value="<?= $esId ?>">

                <div class="form-group">
                    <label class="form-label">ขนาดกระดาษพิมพ์</label>
                    <select name="paper" class="form-control">
                        <option value="half_a4">ครึ่ง A4 แนวนอน — 2 แผ่นต่อหน้า (ประหยัดกระดาษ 50% · แนะนำ)</option>
                        <option value="full_a4">A4 เต็มแผ่นแนวตั้ง — 1 แผ่นต่อหน้า (วงฝนใหญ่พิเศษ)</option>
                    </select>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">แบบฟอร์มจำนวนข้อ</label>
                        <select name="layout" class="form-control">
                            <option value="60" <?= $previewLayout === 60 ? 'selected' : '' ?>>แบบ 60 ข้อ (3 คอลัมน์ · วงใหญ่)</option>
                            <option value="100" <?= $previewLayout === 100 ? 'selected' : '' ?>>แบบ 100 ข้อ (4 คอลัมน์)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">สีธีมกระดาษคำตอบ</label>
                        <select name="theme" class="form-control">
                            <option value="navy">น้ำเงินกรมท่า (มาตรฐาน สพฐ.)</option>
                            <option value="green">เขียว-มรกต</option>
                            <option value="crimson">แดง-เลือดหมู</option>
                            <option value="bw">ขาว-ดำ (ประหยัดหมึก/ถ่ายเอกสาร)</option>
                        </select>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">เลือกห้องที่ต้องการพิมพ์ (ชั้น <?= e($classLevel) ?> · <?= $stuCount ?> คน)</label>
                        <select name="room" class="form-control">
                            <option value="">ทุกห้องในระดับชั้น <?= e($classLevel) ?></option>
                            <?php foreach ($rooms as $rm): ?>
                                <option value="<?= e($rm) ?>">เฉพาะห้อง <?= e($rm) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">กระดาษสำรองเปล่า (เพิ่มต่อท้าย)</label>
                        <input type="number" name="blank" class="form-control" value="2" min="0" max="50">
                    </div>
                </div>

                <div style="padding:12px 14px; background:var(--surface-soft); border:1px solid var(--border); border-radius:var(--radius-sm); margin-bottom:16px;">
                    <label class="checkbox-row">
                        <input type="checkbox" name="prefill_id" value="1" checked>
                        <span><strong>ฝนรหัสนักเรียนล่วงหน้าอัตโนมัติ</strong> (ลดปัญหานักเรียนฝนรหัสผิด 100%)</span>
                    </label>
                    <label class="checkbox-row" style="margin-bottom:0;">
                        <input type="checkbox" name="only_blank" value="1">
                        <span>พิมพ์เฉพาะกระดาษเปล่า (ไม่พิมพ์ชื่อนักเรียน — ใช้จำนวนตามช่องกระดาษสำรอง)</span>
                    </label>
                </div>

                <button type="submit" class="btn btn-primary btn-lg btn-block">
                    <?= svg_icon('print', 18) ?> สร้างและเปิดหน้าพิมพ์กระดาษคำตอบ OMR
                </button>
            </form>
        </div>
    </div>

    <!-- ฝั่งขวา: ตัวอย่างกระดาษคำตอบ Vector SVG -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('eye', 18) ?> ตัวอย่างกระดาษคำตอบ OMR (Vector SVG)</h2>
            <div style="display:flex; gap:6px;">
                <a href="answer_sheet.php?es_id=<?= $esId ?>&layout=60&theme=<?= e($previewTheme) ?>" class="btn btn-secondary btn-sm">60 ข้อ</a>
                <a href="answer_sheet.php?es_id=<?= $esId ?>&layout=100&theme=<?= e($previewTheme) ?>" class="btn btn-secondary btn-sm">100 ข้อ</a>
            </div>
        </div>
        <div class="card-body" style="background:#E2E8F0; padding:18px; display:flex; justify-content:center;">
            <div style="width:100%; max-width:420px; background:#fff; box-shadow:0 8px 24px rgba(0,0,0,0.16); border-radius:4px; overflow:hidden;">
                <?= $previewSvg ?>
            </div>
        </div>
    </div>
</div>

<?php render_teacher_layout_end(); ?>

