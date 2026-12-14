<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/omr_sheet.php';

if (!is_teacher_logged_in() && !is_admin_logged_in()) {
    require_teacher('../');
}
$teacher = current_teacher();
$pdo     = db();
$s       = get_settings();

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$activeSubject = resolve_exam_subject_for_teacher_or_admin($esId);
if (!$activeSubject) {
    exit('ไม่พบรายวิชาที่ต้องการพิมพ์กระดาษคำตอบ');
}

$paper           = ((string)($_GET['paper'] ?? 'full_a4') === 'half_a4') ? 'half_a4' : 'full_a4';
$themeColor      = StOmrSheet::resolveThemeColor((string)($_GET['theme'] ?? '#203864'));
$roomFilter      = trim((string)($_GET['room'] ?? ''));
$spareCount      = max(0, min(50, (int)($_GET['spare_count'] ?? ($_GET['blank'] ?? 5))));
$isBlankTemplate = !empty($_GET['blank_template']) || !empty($_GET['only_blank']);
$prefillId       = !isset($_GET['prefill_id']) || (string)$_GET['prefill_id'] !== '0';

$defaultTerm  = trim((string)$activeSubject['semester']) . '/' . trim((string)$activeSubject['academic_year']);
$termYear     = trim((string)($_GET['term_year'] ?? $defaultTerm));
if ($termYear === '' || $termYear === '/') {
    $termYear = '-';
}
$examDateIso  = trim((string)($_GET['exam_date'] ?? date('Y-m-d')));
$examDateDisp = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $examDateIso, $dm)
    ? ($dm[3] . '/' . $dm[2] . '/' . (((int)$dm[1] < 2400) ? ((int)$dm[1] + 543) : (int)$dm[1]))
    : date('d/m/') . ((int)date('Y') + 543);
$timeLimit    = max(10, min(300, (int)($_GET['time_limit'] ?? 60)));

$classLevel    = (string)$activeSubject['class_level'];
$rawTotalQ     = (int)$activeSubject['total_questions'];
$subjectTotalQ = $rawTotalQ > 0 ? min(100, $rawTotalQ) : 50;
$sheetPreset   = trim((string)($_GET['sheet_questions'] ?? 'auto'));
if ($sheetPreset === 'custom') {
    $customQ = (int)($_GET['custom_questions'] ?? $subjectTotalQ);
    $totalQ  = max(1, min(100, $customQ > 0 ? $customQ : $subjectTotalQ));
} elseif ($sheetPreset !== '' && $sheetPreset !== 'auto' && ctype_digit($sheetPreset)) {
    $totalQ = max(1, min(100, (int)$sheetPreset));
} else {
    $totalQ = $subjectTotalQ;
}
$teacherDisp = (string)($activeSubject['teacher_name'] ?: ($teacher['full_name'] ?? ''));

$sheetsData = [];

if ($isBlankTemplate) {
    $sheetsData[] = [
        'student_id'        => '',
        'student_name'      => '',
        'class_room'        => '',
        'seat_no'           => '',
        'spare_index'       => 0,
        'is_blank_template' => true,
        'prefill_id'        => false,
    ];
    // For Half-A4 blank template, put 2 identical templates side-by-side just like Desktop BtnGenerateBlank_Click
    if ($paper === 'half_a4') {
        $sheetsData[] = $sheetsData[0];
    }
} else {
    $sql = "SELECT student_id, student_name, level, room FROM students WHERE (:lvl = '' OR level = :lvl2)";
    $params = [':lvl' => $classLevel, ':lvl2' => $classLevel];
    if ($roomFilter !== '') {
        $sql .= " AND room = :rm";
        $params[':rm'] = $roomFilter;
    }
    $sql .= " ORDER BY CAST(room AS INTEGER), room, student_id ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $seatByRoom = [];
    foreach ($stmt->fetchAll() as $st) {
        $rmKey = (string)$st['room'];
        $seatByRoom[$rmKey] = ($seatByRoom[$rmKey] ?? 0) + 1;
        $sheetsData[] = [
            'student_id'        => (string)$st['student_id'],
            'student_name'      => (string)$st['student_name'],
            'class_room'        => $st['level'] . ($st['room'] !== '' ? '/' . $st['room'] : ''),
            'seat_no'           => (string)$seatByRoom[$rmKey],
            'spare_index'       => 0,
            'is_blank_template' => false,
            'prefill_id'        => $prefillId,
        ];
    }

    if (empty($sheetsData)) {
        $sheetsData[] = [
            'student_id'        => '',
            'student_name'      => '',
            'class_room'        => $classLevel,
            'seat_no'           => '',
            'spare_index'       => 0,
            'is_blank_template' => false,
            'prefill_id'        => false,
        ];
    }

    for ($sp = 1; $sp <= $spareCount; $sp++) {
        $sheetsData[] = [
            'student_id'        => '',
            'student_name'      => '',
            'class_room'        => $classLevel . ($roomFilter !== '' ? '/' . $roomFilter : ''),
            'seat_no'           => '',
            'spare_index'       => $sp,
            'is_blank_template' => false,
            'prefill_id'        => false,
        ];
    }
}

$isHalf = ($paper === 'half_a4');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>กระดาษคำตอบ_<?= e($activeSubject['subject_code']) ?></title>
    <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
    <style>
        @page {
            size: <?= $isHalf ? 'A4 landscape' : 'A4 portrait' ?>;
            margin: 0;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #DCE4EE;
            font-family: Tahoma, sans-serif;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar {
            position: sticky; top: 0; z-index: 99;
            background: #1B3B6F; color: #fff; border-bottom: 3px solid #C9A227;
            padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;
            font-size: 13.5px;
        }
        .tbtn {
            display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 6px;
            font-weight: 700; border: 1px solid rgba(255,255,255,0.28); cursor: pointer;
            text-decoration: none; color: #fff; background: rgba(255,255,255,0.12);
        }
        .tbtn-gold { background: #C9A227; color: #1A1200; border-color: #C9A227; }
        .stage { padding: 18px 12px 36px; display: flex; flex-direction: column; align-items: center; gap: 18px; }
        .page-full {
            width: 210mm; height: 297mm; background: #fff;
            box-shadow: 0 8px 24px rgba(0,0,0,0.2); page-break-after: always; overflow: hidden;
        }
        .page-half {
            width: 297mm; height: 210mm; background: #fff;
            display: grid; grid-template-columns: 1fr 1fr;
            box-shadow: 0 8px 24px rgba(0,0,0,0.2); page-break-after: always; overflow: hidden;
            position: relative;
        }
        .page-half::after {
            content: '';
            position: absolute;
            top: 5mm; bottom: 5mm; left: 50%;
            border-left: 1px dashed #B0BEC5;
            pointer-events: none;
        }
        .half-slot {
            width: 100%; height: 100%;
            padding: 4mm;
            display: flex; align-items: center; justify-content: center;
            overflow: hidden;
        }
        .half-slot svg, .page-full svg {
            width: 100%; height: 100%;
            object-fit: contain;
        }
        .page-full:last-child, .page-half:last-child { page-break-after: auto; }
        @media print {
            body { background: #fff !important; }
            .toolbar { display: none !important; }
            .stage { padding: 0; gap: 0; display: block; }
            .page-full { width: 210mm; height: 296.5mm; box-shadow: none; margin: 0; }
            .page-half { width: 297mm; height: 209.5mm; box-shadow: none; margin: 0; }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <div>
        <strong>กระดาษคำตอบ OMR มาตรฐาน StudentTest (<?= $isHalf ? 'ครึ่ง A4 แนวนอน 2 แผ่น/หน้า' : 'A4 เต็มแผ่น 1 แผ่น/หน้า' ?>)</strong>
        — <?= e($activeSubject['subject_code']) ?> <?= e($activeSubject['subject_name']) ?> · <?= count($sheetsData) ?> ใบ (<?= $totalQ ?> ข้อ)
    </div>
    <div style="display:flex; gap:8px;">
        <button type="button" class="tbtn tbtn-gold" onclick="window.print()">สั่งพิมพ์ / บันทึก PDF</button>
        <a href="answer_sheet.php?es_id=<?= (int)$activeSubject['id'] ?>" class="tbtn">กลับหน้าตั้งค่า</a>
    </div>
</div>

<div class="stage">
    <?php if ($isHalf): ?>
        <?php foreach (array_chunk($sheetsData, 2) as $pair): ?>
            <div class="page-half">
                <div class="half-slot">
                    <?= StOmrSheet::renderSvg([
                        'school_name'       => (string)$s['school_name'],
                        'subject_code'      => (string)$activeSubject['subject_code'],
                        'subject_name'      => (string)$activeSubject['subject_name'],
                        'teacher_name'      => $teacherDisp,
                        'term_year'         => $termYear,
                        'exam_date'         => $examDateDisp,
                        'time_limit'        => (string)$timeLimit,
                        'student_id'        => $pair[0]['student_id'],
                        'student_name'      => $pair[0]['student_name'],
                        'class_room'        => $pair[0]['class_room'],
                        'seat_no'           => $pair[0]['seat_no'],
                        'spare_index'       => $pair[0]['spare_index'],
                        'is_blank_template' => $pair[0]['is_blank_template'],
                        'prefill_id'        => $pair[0]['prefill_id'],
                        'total_questions'   => $totalQ,
                        'theme'             => $themeColor,
                    ]) ?>
                </div>
                <div class="half-slot">
                    <?php if (isset($pair[1])): ?>
                        <?= StOmrSheet::renderSvg([
                            'school_name'       => (string)$s['school_name'],
                            'subject_code'      => (string)$activeSubject['subject_code'],
                            'subject_name'      => (string)$activeSubject['subject_name'],
                            'teacher_name'      => $teacherDisp,
                            'term_year'         => $termYear,
                            'exam_date'         => $examDateDisp,
                            'time_limit'        => (string)$timeLimit,
                            'student_id'        => $pair[1]['student_id'],
                            'student_name'      => $pair[1]['student_name'],
                            'class_room'        => $pair[1]['class_room'],
                            'seat_no'           => $pair[1]['seat_no'],
                            'spare_index'       => $pair[1]['spare_index'],
                            'is_blank_template' => $pair[1]['is_blank_template'],
                            'prefill_id'        => $pair[1]['prefill_id'],
                            'total_questions'   => $totalQ,
                            'theme'             => $themeColor,
                        ]) ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <?php foreach ($sheetsData as $item): ?>
            <div class="page-full">
                <?= StOmrSheet::renderSvg([
                    'school_name'       => (string)$s['school_name'],
                    'subject_code'      => (string)$activeSubject['subject_code'],
                    'subject_name'      => (string)$activeSubject['subject_name'],
                    'teacher_name'      => $teacherDisp,
                    'term_year'         => $termYear,
                    'exam_date'         => $examDateDisp,
                    'time_limit'        => (string)$timeLimit,
                    'student_id'        => $item['student_id'],
                    'student_name'      => $item['student_name'],
                    'class_room'        => $item['class_room'],
                    'seat_no'           => $item['seat_no'],
                    'spare_index'       => $item['spare_index'],
                    'is_blank_template' => $item['is_blank_template'],
                    'prefill_id'        => $item['prefill_id'],
                    'total_questions'   => $totalQ,
                    'theme'             => $themeColor,
                ]) ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

</body>
</html>
