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

$esId          = (int)$activeSubject['id'];
$classLevel    = (string)$activeSubject['class_level'];
$rawTotalQ     = (int)$activeSubject['total_questions'];
$subjectTotalQ = $rawTotalQ > 0 ? min(100, $rawTotalQ) : 50;

// เลือกจำนวนข้อบนกระดาษคำตอบ (ตามข้อสอบจริง หรือแบบมาตรฐาน 20 / 50 / 80 / 100 ข้อ)
$sheetPreset = trim((string)($_GET['sheet_questions'] ?? 'auto'));
$allowedPresets = ['auto', '20', '50', '80', '100'];
if (!in_array($sheetPreset, $allowedPresets, true)) {
    $sheetPreset = 'auto';
}
$totalQ    = ($sheetPreset === 'auto') ? $subjectTotalQ : (int)$sheetPreset;
$totalCols = max(1, (int)ceil($totalQ / 25));

// ห้องเรียนในระดับชั้นนี้
$roomStmt = $pdo->prepare("SELECT DISTINCT room FROM students WHERE (:lvl = '' OR level = :lvl2) AND room != '' ORDER BY CAST(room AS INTEGER), room");
$roomStmt->execute([':lvl' => $classLevel, ':lvl2' => $classLevel]);
$rooms = $roomStmt->fetchAll(PDO::FETCH_COLUMN);

$stuCountStmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE (:lvl = '' OR level = :lvl2)");
$stuCountStmt->execute([':lvl' => $classLevel, ':lvl2' => $classLevel]);
$stuCount = (int)$stuCountStmt->fetchColumn();

// ค่าตั้งต้น (ตรงมาตรฐาน Desktop AnswerSheetGeneratorWindow)
$defaultTerm  = trim((string)$activeSubject['semester']) . '/' . trim((string)$activeSubject['academic_year']);
$termYear     = trim((string)($_GET['term_year'] ?? $defaultTerm));
if ($termYear === '' || $termYear === '/') {
    $termYear = '1/' . ((int)date('Y') + 543);
}
$examDateIso  = trim((string)($_GET['exam_date'] ?? date('Y-m-d')));
$examDateDisp = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $examDateIso, $dm)
    ? ($dm[3] . '/' . $dm[2] . '/' . (((int)$dm[1] < 2400) ? ((int)$dm[1] + 543) : (int)$dm[1]))
    : date('d/m/') . ((int)date('Y') + 543);
$timeLimit    = max(10, min(300, (int)($_GET['time_limit'] ?? 60)));
$spareCount   = max(0, min(50, (int)($_GET['spare_count'] ?? 5)));
$paperSize    = ((string)($_GET['paper'] ?? 'full_a4') === 'half_a4') ? 'half_a4' : 'full_a4';
$themeColor   = StOmrSheet::resolveThemeColor((string)($_GET['theme'] ?? '#203864'));
$roomFilter   = trim((string)($_GET['room'] ?? ''));
$previewMode  = (string)($_GET['preview_mode'] ?? 'student'); // student | blank
$prefillId    = !isset($_GET['prefill_id']) || (string)$_GET['prefill_id'] !== '0';

// โหลดตัวอย่างนักเรียนคนแรกของระดับชั้น (ถ้ามี) เพื่อแสดงในพรีวิวเหมือน Desktop
$sampleStmt = $pdo->prepare("SELECT student_id, student_name, level, room FROM students WHERE (:lvl = '' OR level = :lvl2) ORDER BY CAST(room AS INTEGER), room, student_id ASC LIMIT 1");
$sampleStmt->execute([':lvl' => $classLevel, ':lvl2' => $classLevel]);
$sampleStu = $sampleStmt->fetch();

$previewSvg = StOmrSheet::renderSvg([
    'school_name'       => (string)$s['school_name'],
    'subject_code'      => (string)$activeSubject['subject_code'],
    'subject_name'      => (string)$activeSubject['subject_name'],
    'teacher_name'      => (string)($activeSubject['teacher_name'] ?: $teacher['full_name']),
    'term_year'         => $termYear,
    'exam_date'         => $examDateDisp,
    'time_limit'        => (string)$timeLimit,
    'student_id'        => $sampleStu ? (string)$sampleStu['student_id'] : '66001',
    'student_name'      => $sampleStu ? (string)$sampleStu['student_name'] : 'นายสมชาย ตัวอย่าง',
    'class_room'        => $sampleStu
        ? ($sampleStu['level'] . ($sampleStu['room'] !== '' ? '/' . $sampleStu['room'] : ''))
        : ($classLevel !== '' ? $classLevel . '/1' : 'ม.1/1'),
    'seat_no'           => '1',
    'spare_index'       => 0,
    'is_blank_template' => ($previewMode === 'blank'),
    'prefill_id'        => $prefillId,
    'total_questions'   => $totalQ,
    'theme'             => $themeColor,
]);

$themes = StOmrSheet::themeOptions();

render_teacher_layout_start('สร้างกระดาษคำตอบ OMR (มาตรฐานเดียวกับ Desktop)', 'answer_sheet', $activeSubject);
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
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <span class="badge badge-fair" style="padding:6px 10px;">
                จำนวน <?= $totalQ ?> ข้อ (<?= $totalCols ?> คอลัมน์ · ตรวจร่วมกับ Desktop ได้ 100%)
            </span>
            <a href="omr_grader.php?es_id=<?= $esId ?>" class="btn btn-success btn-sm">
                <?= svg_icon('camera', 14) ?> ไปขั้นถัดไป: ตรวจข้อสอบ OMR อัตโนมัติ
            </a>
        </div>
    </div>
</div>

<div class="form-grid-2" style="align-items:start; grid-template-columns: minmax(320px, 420px) 1fr;">
    <!-- ฝั่งซ้าย: ตั้งค่ากระดาษคำตอบ OMR (รูปแบบมาตรฐานเดียวกับ Desktop) -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('omr', 18) ?> ตั้งค่ากระดาษคำตอบ OMR</h2>
        </div>
        <div class="card-body">
            <div style="margin-bottom:14px; padding:10px 12px; background:var(--surface-soft); border-radius:6px; border:1px solid var(--border);">
                <div style="font-size:12px; color:var(--text-muted); font-weight:700;">รายวิชาที่สอบ:</div>
                <div style="font-size:14.5px; font-weight:700; color:var(--primary); margin-top:2px;">
                    <?= e($activeSubject['subject_code']) ?> - <?= e($activeSubject['subject_name']) ?> (ข้อสอบจริง <?= $subjectTotalQ ?> ข้อ)
                </div>
            </div>

            <form id="omrSettingsForm" method="get" action="answer_sheet_print.php" target="_blank">
                <input type="hidden" name="es_id" value="<?= $esId ?>">
                <input type="hidden" name="blank_template" id="inputBlankTemplate" value="0">
                <input type="hidden" name="preview_mode" value="<?= e($previewMode) ?>">

                <div class="form-group">
                    <label class="form-label">รูปแบบจำนวนข้อบนกระดาษคำตอบ</label>
                    <select name="sheet_questions" id="sheetQuestionsSelect" class="form-control">
                        <option value="auto" <?= $sheetPreset === 'auto' ? 'selected' : '' ?>>ตามจำนวนข้อสอบจริงของวิชา (<?= $subjectTotalQ ?> ข้อ · <?= max(1, (int)ceil($subjectTotalQ / 25)) ?> คอลัมน์)</option>
                        <option value="20" <?= $sheetPreset === '20' ? 'selected' : '' ?>>แบบ 20 ข้อ (1 คอลัมน์ · เหมาะกับเก็บคะแนน/ฝึกฝน)</option>
                        <option value="50" <?= $sheetPreset === '50' ? 'selected' : '' ?>>แบบ 50 ข้อ (2 คอลัมน์ · มาตรฐานกลางภาค/ปลายภาค)</option>
                        <option value="80" <?= $sheetPreset === '80' ? 'selected' : '' ?>>แบบ 80 ข้อ (4 คอลัมน์)</option>
                        <option value="100" <?= $sheetPreset === '100' ? 'selected' : '' ?>>แบบ 100 ข้อ (4 คอลัมน์เต็มแผ่น · มาตรฐานสอบใหญ่)</option>
                    </select>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ภาคเรียน / ปีการศึกษา</label>
                        <input type="text" name="term_year" class="form-control" value="<?= e($termYear) ?>" placeholder="1/2569">
                    </div>
                    <div class="form-group">
                        <label class="form-label">วันที่สอบ</label>
                        <input type="date" name="exam_date" class="form-control" value="<?= e($examDateIso) ?>">
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">เวลาที่ใช้สอบ (นาที)</label>
                        <input type="number" name="time_limit" class="form-control" value="<?= $timeLimit ?>" min="10" max="300">
                    </div>
                    <div class="form-group">
                        <label class="form-label">จำนวนกระดาษสำรอง (แผ่น)</label>
                        <input type="number" name="spare_count" class="form-control" value="<?= $spareCount ?>" min="0" max="50">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">ขนาดกระดาษคำตอบ</label>
                    <div style="display:flex; gap:18px; padding:6px 0;">
                        <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer; font-size:14px;">
                            <input type="radio" name="paper" value="full_a4" <?= $paperSize === 'full_a4' ? 'checked' : '' ?>>
                            <span>A4 เต็มแผ่น (1 แผ่น/หน้า)</span>
                        </label>
                        <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer; font-size:14px;">
                            <input type="radio" name="paper" value="half_a4" <?= $paperSize === 'half_a4' ? 'checked' : '' ?>>
                            <span>ครึ่ง A4 (2 แผ่น/หน้า ประหยัด)</span>
                        </label>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">โทนสีกระดาษคำตอบ (7 สีมาตรฐาน Desktop)</label>
                    <select name="theme" id="themeSelect" class="form-control">
                        <?php foreach ($themes as $hex => $label): ?>
                            <option value="<?= e($hex) ?>" <?= strtoupper($themeColor) === strtoupper($hex) ? 'selected' : '' ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">เลือกห้องที่ต้องการพิมพ์ (ชั้น <?= e($classLevel) ?> · <?= $stuCount ?> คน)</label>
                    <select name="room" class="form-control">
                        <option value="" <?= $roomFilter === '' ? 'selected' : '' ?>>ทุกห้องในระดับชั้น <?= e($classLevel) ?></option>
                        <?php foreach ($rooms as $rm): ?>
                            <option value="<?= e($rm) ?>" <?= $roomFilter === $rm ? 'selected' : '' ?>>เฉพาะห้อง <?= e($rm) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="padding:10px 12px; background:var(--surface-soft); border:1px solid var(--border); border-radius:var(--radius-sm); margin-bottom:14px;">
                    <label class="checkbox-row" style="margin-bottom:0;">
                        <input type="hidden" name="prefill_id" value="0">
                        <input type="checkbox" name="prefill_id" value="1" <?= $prefillId ? 'checked' : '' ?>>
                        <span><strong>ฝนรหัสนักเรียนล่วงหน้าอัตโนมัติ</strong> (มาตรฐาน Desktop)</span>
                    </label>
                </div>

                <div style="display:flex; flex-direction:column; gap:8px;">
                    <button type="button" id="btnUpdatePreview" class="btn btn-accent btn-block">
                        <?= svg_icon('eye', 16) ?> อัปเดตพรีวิว
                    </button>
                    <button type="button" id="btnPrintBlankTemplate" class="btn btn-secondary btn-block">
                        <?= svg_icon('document', 16) ?> สร้างและพิมพ์ Template เปล่า
                    </button>
                    <button type="button" id="btnPrintFull" class="btn btn-success btn-lg btn-block">
                        <?= svg_icon('print', 18) ?> พิมพ์ / บันทึกเป็น PDF (ทั้งห้อง + สำรอง)
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ฝั่งขวา: พรีวิวกระดาษคำตอบ OMR มาตรฐาน Desktop 794x1123 -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('eye', 18) ?> พรีวิวกระดาษคำตอบ OMR (ขนาดมาตรฐาน 794×1123 เหมือน Desktop)</h2>
            <div style="display:flex; gap:6px;">
                <a href="answer_sheet.php?es_id=<?= $esId ?>&theme=<?= urlencode($themeColor) ?>&sheet_questions=<?= urlencode($sheetPreset) ?>&preview_mode=student" class="btn <?= $previewMode !== 'blank' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">ตัวอย่างนักเรียน</a>
                <a href="answer_sheet.php?es_id=<?= $esId ?>&theme=<?= urlencode($themeColor) ?>&sheet_questions=<?= urlencode($sheetPreset) ?>&preview_mode=blank" class="btn <?= $previewMode === 'blank' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">Template เปล่า</a>
            </div>
        </div>
        <div class="card-body" style="background:#DCE4EE; padding:18px; display:flex; justify-content:center;">
            <div style="width:100%; max-width:560px; background:#fff; box-shadow:0 8px 26px rgba(0,0,0,0.18); border-radius:2px; overflow:hidden;">
                <?= $previewSvg ?>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var form = document.getElementById('omrSettingsForm');
    var blankInput = document.getElementById('inputBlankTemplate');

    var urlSelf  = '<?= e(portal_url('answer_sheet.php')) ?>';
    var urlPrint = '<?= e(portal_url('answer_sheet_print.php')) ?>';

    document.getElementById('btnUpdatePreview').addEventListener('click', function () {
        blankInput.value = '0';
        form.action = urlSelf;
        form.target = '_self';
        form.submit();
    });

    document.getElementById('themeSelect').addEventListener('change', function () {
        blankInput.value = '0';
        form.action = urlSelf;
        form.target = '_self';
        form.submit();
    });

    document.getElementById('sheetQuestionsSelect').addEventListener('change', function () {
        blankInput.value = '0';
        form.action = urlSelf;
        form.target = '_self';
        form.submit();
    });

    document.getElementById('btnPrintBlankTemplate').addEventListener('click', function () {
        blankInput.value = '1';
        form.action = urlPrint;
        form.target = '_blank';
        form.submit();
    });

    document.getElementById('btnPrintFull').addEventListener('click', function () {
        blankInput.value = '0';
        form.action = urlPrint;
        form.target = '_blank';
        form.submit();
    });
})();
</script>

<?php render_teacher_layout_end(); ?>
