<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/omr_sheet.php';

$teacher = require_teacher('../');
$pdo     = db();
$s       = get_settings();

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$activeSubject = resolve_teacher_exam_subject($esId, $teacher);
if (!$activeSubject) {
    exit('ไม่พบรายวิชาที่ต้องการพิมพ์กระดาษคำตอบ');
}

$paper      = (string)($_GET['paper'] ?? 'half_a4'); // half_a4 | full_a4
$layoutMode = ((int)($_GET['layout'] ?? 60) === 100) ? 100 : 60;
$theme      = (string)($_GET['theme'] ?? 'navy');
$roomFilter = trim((string)($_GET['room'] ?? ''));
$blankCount = max(0, min(50, (int)($_GET['blank'] ?? 2)));
$prefillId  = !empty($_GET['prefill_id']);
$onlyBlank  = !empty($_GET['only_blank']);

$classLevel = (string)$activeSubject['class_level'];
$totalQ     = max(1, min($layoutMode, (int)$activeSubject['total_questions'] ?: 40));

$sheetsData = [];
if (!$onlyBlank) {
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
            'student_id'   => (string)$st['student_id'],
            'student_name' => (string)$st['student_name'],
            'class_room'   => $st['level'] . ($st['room'] !== '' ? '/' . $st['room'] : ''),
            'seat_no'      => (string)$seatByRoom[$rmKey],
            'prefill_id'   => $prefillId,
        ];
    }
}

for ($b = 0; $b < $blankCount; $b++) {
    $sheetsData[] = [
        'student_id'   => '',
        'student_name' => '',
        'class_room'   => $classLevel . ($roomFilter !== '' ? '/' . $roomFilter : ''),
        'seat_no'      => '',
        'prefill_id'   => false,
    ];
}

if (empty($sheetsData)) {
    $sheetsData[] = [
        'student_id'   => '',
        'student_name' => '',
        'class_room'   => $classLevel,
        'seat_no'      => '',
        'prefill_id'   => false,
    ];
}

$isHalf = ($paper === 'half_a4');
$projectLine = $activeSubject['project_name'] . ' (' . $activeSubject['semester'] . '/' . $activeSubject['academic_year'] . ')';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>พิมพ์กระดาษคำตอบ OMR — <?= e($activeSubject['subject_code']) ?></title>
    <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
    <style>
        @page {
            size: <?= $isHalf ? 'A4 landscape' : 'A4 portrait' ?>;
            margin: <?= $isHalf ? '6mm 6mm' : '8mm 8mm' ?>;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #CBD5E1;
            font-family: Tahoma, sans-serif;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar {
            position: sticky; top: 0; z-index: 99;
            background: #103A2A; color: #fff; border-bottom: 3px solid #C9A227;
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
            width: 194mm; height: 280mm; background: #fff; padding: 2mm;
            box-shadow: 0 8px 24px rgba(0,0,0,0.2); page-break-after: always;
        }
        .page-half {
            width: 285mm; height: 198mm; background: #fff;
            display: grid; grid-template-columns: 1fr 1fr; gap: 4mm; padding: 2mm;
            box-shadow: 0 8px 24px rgba(0,0,0,0.2); page-break-after: always;
        }
        .half-slot {
            height: 100%; overflow: hidden;
            border-right: 1px dashed #94A3B8; padding-right: 2mm;
        }
        .half-slot:last-child { border-right: none; padding-right: 0; padding-left: 2mm; }
        .page-full:last-child, .page-half:last-child { page-break-after: auto; }
        @media print {
            body { background: #fff !important; }
            .toolbar { display: none !important; }
            .stage { padding: 0; gap: 0; display: block; }
            .page-full { width: 100%; height: 279mm; padding: 0; box-shadow: none; }
            .page-half { width: 100%; height: 196mm; padding: 0; box-shadow: none; }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <div>
        <strong>กระดาษคำตอบ OMR (<?= $isHalf ? 'ครึ่ง A4 แนวนอน 2 แผ่น/หน้า' : 'A4 เต็มแผ่น 1 แผ่น/หน้า' ?>)</strong>
        — <?= e($activeSubject['subject_code']) ?> · ทั้งหมด <?= count($sheetsData) ?> ใบ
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
                <?php foreach ($pair as $item): ?>
                    <div class="half-slot">
                        <?= StOmrSheet::renderSvg([
                            'school_name'     => (string)$s['school_name'],
                            'project_line'    => $projectLine,
                            'subject_code'    => (string)$activeSubject['subject_code'],
                            'subject_name'    => (string)$activeSubject['subject_name'],
                            'student_id'      => $item['student_id'],
                            'student_name'    => $item['student_name'],
                            'class_room'      => $item['class_room'],
                            'seat_no'         => $item['seat_no'],
                            'prefill_id'      => $item['prefill_id'],
                            'layout_mode'     => $layoutMode,
                            'total_questions' => $totalQ,
                            'theme'           => $theme,
                        ]) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <?php foreach ($sheetsData as $item): ?>
            <div class="page-full">
                <?= StOmrSheet::renderSvg([
                    'school_name'     => (string)$s['school_name'],
                    'project_line'    => $projectLine,
                    'subject_code'    => (string)$activeSubject['subject_code'],
                    'subject_name'    => (string)$activeSubject['subject_name'],
                    'student_id'      => $item['student_id'],
                    'student_name'    => $item['student_name'],
                    'class_room'      => $item['class_room'],
                    'seat_no'         => $item['seat_no'],
                    'prefill_id'      => $item['prefill_id'],
                    'layout_mode'     => $layoutMode,
                    'total_questions' => $totalQ,
                    'theme'           => $theme,
                ]) ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

</body>
</html>

