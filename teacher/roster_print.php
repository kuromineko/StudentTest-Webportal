<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$teacher  = require_teacher('../');
$pdo      = db();
$s        = get_settings();
$assigned = get_teacher_teaching_courses((string)$teacher['teacher_code']);

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$regId         = isset($_GET['reg_id']) ? (int)$_GET['reg_id'] : 0;
$activeSubject = resolve_teacher_teaching_course($esId, $regId, $teacher);

if (!$activeSubject) {
    exit('ยังไม่มีรายวิชาที่ได้รับมอบหมายสำหรับพิมพ์รายชื่อนักเรียน');
}

$esId        = (int)$activeSubject['id'];
$subjectCode = (string)$activeSubject['subject_code'];
$subjectName = (string)$activeSubject['subject_name'];
$classLevel  = (string)$activeSubject['class_level'];
$roomFilter  = trim((string)($_GET['room'] ?? ($activeSubject['room'] ?? '')));
$mode        = trim((string)($_GET['mode'] ?? 'score_5')); // exam_sign | score_5 | score_10 | check_15 | roster
if (!in_array($mode, ['exam_sign', 'score_5', 'score_10', 'check_15', 'roster'], true)) {
    $mode = 'score_5';
}
$customTitle = trim((string)($_GET['title'] ?? ''));

// ห้องเรียนในระดับชั้นนี้
$roomStmt = $pdo->prepare("SELECT DISTINCT room FROM students WHERE (:lvl = '' OR level = :lvl2) AND room != '' ORDER BY CAST(room AS INTEGER), room");
$roomStmt->execute([':lvl' => $classLevel, ':lvl2' => $classLevel]);
$rooms = $roomStmt->fetchAll(PDO::FETCH_COLUMN);

// รายชื่อนักเรียน
$sql = "SELECT student_id, student_name, level, room FROM students WHERE (:lvl = '' OR level = :lvl2)";
$params = [':lvl' => $classLevel, ':lvl2' => $classLevel];
if ($roomFilter !== '') {
    $sql .= ' AND room = :rm';
    $params[':rm'] = $roomFilter;
}
$sql .= ' ORDER BY CAST(room AS INTEGER), room, student_id ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll();

$schoolName  = trim((string)($s['school_name'] ?? 'สถานศึกษา'));
$schoolId    = trim((string)($s['school_id'] ?? ''));
$teacherName = trim((string)($activeSubject['teacher_name'] ?: $teacher['full_name']));
$logoPath    = trim((string)($s['school_logo'] ?? ''));
$hasLogo     = ($logoPath !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath)));
$primary     = sanitize_hex_color($s['theme_primary'] ?? '#1B3B6F', '#1B3B6F');
$accent      = sanitize_hex_color($s['theme_accent'] ?? '#C9A227', '#C9A227');
$printedAt   = date('Y-m-d H:i:s');

$modeTitles = [
    'score_5'   => 'แบบบันทึกคะแนนเก็บ / คะแนนสอบรายวิชา (5 ช่อง)',
    'score_10'  => 'แบบบันทึกคะแนนเก็บ / คะแนนสอบรายวิชา (10 ช่อง)',
    'check_15'  => 'แบบบันทึกเวลาเรียน / เช็คชื่อนักเรียน (15 ช่อง)',
    'exam_sign' => 'ใบลงลายมือชื่อผู้เข้าสอบประจำรายวิชา',
    'roster'    => 'บัญชีรายชื่อนักเรียนประจำรายวิชา',
];
$docTitle    = $customTitle !== '' ? $customTitle : $modeTitles[$mode];
$isLandscape = ($mode === 'score_10' || $mode === 'check_15');
$blankCols   = ($mode === 'score_10') ? 10 : (($mode === 'score_5') ? 5 : (($mode === 'check_15') ? 15 : 0));
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($docTitle) ?> — <?= e($subjectCode) ?></title>
    <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        <?php render_print_font_face(); ?>
        @page { size: A4 <?= $isLandscape ? 'landscape' : 'portrait' ?>; margin: 11mm 13mm; }
        * { box-sizing: border-box; }
        body {
            margin: 0; background: #DCE3EC; color: #111827;
            font-family: 'Sarabun', Tahoma, sans-serif;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
        .print-toolbar {
            position: sticky; top: 0; z-index: 100;
            background: #103A2A; color: #fff; border-bottom: 3px solid <?= e($accent) ?>;
            padding: 10px 18px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;
        }
        .toolbar-form { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .toolbar-select {
            padding: 6px 10px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.3);
            background: rgba(255,255,255,0.95); color: #111827; font-family: inherit; font-size: 13px; font-weight: 600;
        }
        .tbtn {
            display: inline-flex; align-items: center; gap: 6px; padding: 7px 13px; border-radius: 6px;
            font-family: inherit; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer;
            border: 1px solid rgba(255,255,255,0.28); background: rgba(255,255,255,0.12); color: #fff;
        }
        .tbtn-gold { background: <?= e($accent) ?>; color: #1A1200; border-color: <?= e($accent) ?>; }
        .stage { padding: 22px 14px 44px; overflow-x: auto; }
        .a4-sheet {
            width: <?= $isLandscape ? '297mm' : '210mm' ?>;
            min-height: <?= $isLandscape ? '200mm' : '277mm' ?>;
            margin: 0 auto;
            background: #fff; padding: 11mm 13mm;
            box-shadow: 0 12px 34px rgba(15,23,42,0.22); border: 1px solid #CBD5E1;
            display: flex; flex-direction: column;
            font-family: 'THSarabunScaled', 'TH SarabunPSK', 'TH Sarabun New', 'Sarabun', Tahoma, sans-serif;
            font-size: 10.5pt; line-height: 1.4;
        }
        .doc-meta-top { display: flex; justify-content: space-between; font-size: 8.8pt; color: #475569; margin-bottom: 4px; }
        .official-header {
            text-align: center; padding-bottom: 8px; margin-bottom: 10px;
            border-bottom: 2.5px solid <?= e($primary) ?>; position: relative;
        }
        .official-header::after {
            content: ''; position: absolute; left: 0; right: 0; bottom: -5px; height: 1.5px; background: <?= e($accent) ?>;
        }
        .official-logo { width: 58px; height: 58px; object-fit: contain; display: block; margin: 0 auto 3px; }
        .official-school { margin: 0; font-size: 15pt; font-weight: 700; color: <?= e($primary) ?>; line-height: 1.25; }
        .official-doc-title { margin: 2px 0 1px; font-size: 12.5pt; font-weight: 700; color: #0F172A; }
        .official-sub { font-size: 10.5pt; font-weight: 700; color: #1E293B; }
        .info-table { width: 100%; border-collapse: collapse; margin-bottom: 9px; font-size: 9.8pt; }
        .info-table td { border: 1px solid #94A3B8; padding: 3.5px 8px; }
        .info-table .lbl { background: #F1F5F9; font-weight: 700; width: 17%; color: #334155; }
        .info-table .val { width: 33%; font-weight: 700; color: #0F172A; }
        .roster-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9.8pt; margin-bottom: 12px; }
        .roster-table thead { display: table-header-group; }
        .roster-table tr { page-break-inside: avoid; }
        .roster-table th, .roster-table td { border: 1px solid #334155; padding: 4px 5px; vertical-align: middle; word-wrap: break-word; }
        .roster-table thead th { background: #E8EEF7; color: #0F2347; text-align: center; font-weight: 700; line-height: 1.22; }
        .roster-table tbody tr:nth-child(even) td { background: #FAFBFD; }
        .tc { text-align: center; }
        .sig-row { display: flex; justify-content: flex-end; margin-top: 16px; page-break-inside: avoid; }
        .sig-box { width: 46%; text-align: center; font-size: 10pt; line-height: 1.45; }
        .audit-foot { margin-top: auto; padding-top: 7px; border-top: 1px solid #CBD5E1; font-size: 8pt; color: #475569; display: flex; justify-content: space-between; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .stage { padding: 0; display: block; }
            .a4-sheet { width: 100%; min-height: <?= $isLandscape ? '186mm' : '268mm' ?>; padding: 0; border: none; box-shadow: none; }
        }
    </style>
</head>
<body>

<div class="print-toolbar no-print">
    <form method="get" action="roster_print.php" class="toolbar-form">
        <select name="es_id" class="toolbar-select" onchange="this.form.submit()">
            <?php foreach ($assigned as $a): ?>
                <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === $esId ? 'selected' : '' ?>>
                    <?= e($a['subject_code']) ?> <?= e($a['subject_name']) ?> (<?= e($a['class_level']) ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <select name="room" class="toolbar-select" onchange="this.form.submit()">
            <option value="">ทุกห้อง (<?= count($students) ?> คน)</option>
            <?php foreach ($rooms as $rm): ?>
                <option value="<?= e($rm) ?>" <?= $roomFilter === $rm ? 'selected' : '' ?>>ห้อง <?= e($rm) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="mode" class="toolbar-select" onchange="this.form.submit()">
            <option value="score_5" <?= $mode === 'score_5' ? 'selected' : '' ?>>ใบกรอกคะแนน 5 ช่อง (แนวตั้ง)</option>
            <option value="score_10" <?= $mode === 'score_10' ? 'selected' : '' ?>>ใบกรอกคะแนน 10 ช่อง (แนวนอน)</option>
            <option value="check_15" <?= $mode === 'check_15' ? 'selected' : '' ?>>ใบเช็คชื่อ 15 ช่อง (แนวนอน)</option>
            <option value="exam_sign" <?= $mode === 'exam_sign' ? 'selected' : '' ?>>ใบเซ็นชื่อเข้าห้องสอบ (แนวตั้ง)</option>
            <option value="roster" <?= $mode === 'roster' ? 'selected' : '' ?>>รายชื่อมาตรฐาน + ช่องหมายเหตุ (แนวตั้ง)</option>
        </select>
        <input type="text" name="title" class="toolbar-select" style="width:200px; font-weight:400;" placeholder="ปรับชื่อหัวเอกสาร (ถ้าต้องการ)" value="<?= e($customTitle) ?>">
        <button type="submit" class="tbtn">อัปเดต</button>
    </form>

    <div style="display:flex; gap:8px;">
        <button type="button" class="tbtn tbtn-gold" onclick="window.print()"><?= svg_icon('print', 15) ?> สั่งพิมพ์ / บันทึก PDF</button>
        <a href="score_report.php?es_id=<?= $esId ?>" class="tbtn">กลับหน้ารายงาน</a>
    </div>
</div>

<div class="stage">
    <article class="a4-sheet">
        <div class="doc-meta-top">
            <div>งานวัดผลและประเมินผล</div>
            <div>พิมพ์เมื่อ: <strong><?= e(format_thai_datetime_full($printedAt)) ?></strong></div>
        </div>

        <header class="official-header">
            <?php if ($hasLogo): ?>
                <img src="../<?= e($logoPath) ?>" alt="ตราโรงเรียน" class="official-logo">
            <?php endif; ?>
            <h1 class="official-school"><?= e($schoolName) ?></h1>
            <div class="official-doc-title"><?= e($docTitle) ?></div>
            <div class="official-sub">
                รายวิชา <?= e($subjectCode) ?> <?= e($subjectName) ?>
                · ระดับชั้น <?= e($classLevel) ?><?= $roomFilter !== '' ? (' ห้อง ' . e($roomFilter)) : ' (ทุกห้อง)' ?>
                · ภาคเรียนที่ <?= e((string)$activeSubject['semester']) ?>/<?= e((string)$activeSubject['academic_year']) ?>
            </div>
        </header>

        <table class="info-table">
            <tr>
                <td class="lbl">ครูผู้สอน</td>
                <td class="val"><?= e($teacherName) ?></td>
                <td class="lbl">จำนวนนักเรียน</td>
                <td class="val"><?= count($students) ?> คน</td>
            </tr>
            <?php if ($mode === 'exam_sign'): ?>
                <tr>
                    <td class="lbl">วันที่ / เวลาสอบ</td>
                    <td class="val">........................................................</td>
                    <td class="lbl">ห้องสอบ / สรุป</td>
                    <td class="val">ห้อง .................. (มา ........ ขาด ........)</td>
                </tr>
            <?php endif; ?>
        </table>

        <table class="roster-table">
            <thead>
                <tr>
                    <th style="width:<?= $blankCols >= 10 ? '4%' : '6%' ?>;">ที่</th>
                    <th style="width:<?= $blankCols >= 10 ? '9%' : '13%' ?>;">รหัสนักเรียน</th>
                    <th style="width:<?= $blankCols >= 10 ? '23%' : ($blankCols === 5 ? '29%' : '34%') ?>;">ชื่อ - นามสกุล</th>
                    <?php if ($blankCols === 0): ?>
                        <th style="width:10%;">ชั้น/ห้อง</th>
                    <?php endif; ?>

                    <?php if ($mode === 'exam_sign'): ?>
                        <th style="width:10%;">ชุดข้อสอบ</th>
                        <th style="width:17%;">ลายมือชื่อผู้เข้าสอบ</th>
                        <th style="width:10%;">หมายเหตุ</th>
                    <?php elseif ($blankCols > 0): ?>
                        <?php for ($c = 1; $c <= $blankCols; $c++): ?>
                            <th><?= $c ?></th>
                        <?php endfor; ?>
                        <th style="width:<?= $blankCols >= 10 ? '6%' : '9%' ?>;">รวม</th>
                    <?php else: ?>
                        <th style="width:37%;">หมายเหตุ / บันทึกเพิ่มเติม</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($students)): ?>
                    <tr><td colspan="<?= $blankCols > 0 ? ($blankCols + 4) : ($mode === 'exam_sign' ? 7 : 5) ?>" class="tc" style="padding:18px; color:#64748B;">ยังไม่มีรายชื่อนักเรียนในระดับชั้นนี้</td></tr>
                <?php else: ?>
                    <?php foreach ($students as $i => $st): ?>
                        <tr>
                            <td class="tc"><?= $i + 1 ?></td>
                            <td class="tc"><strong><?= e($st['student_id']) ?></strong></td>
                            <td><?= e($st['student_name']) ?></td>
                            <?php if ($blankCols === 0): ?>
                                <td class="tc"><?= e($st['level']) ?><?= $st['room'] !== '' ? '/' . e($st['room']) : '' ?></td>
                            <?php endif; ?>
                            <?php if ($mode === 'exam_sign'): ?>
                                <td></td><td></td><td></td>
                            <?php elseif ($blankCols > 0): ?>
                                <?php for ($c = 1; $c <= $blankCols; $c++): ?><td></td><?php endfor; ?>
                                <td></td>
                            <?php else: ?>
                                <td></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="sig-row">
            <div class="sig-box">
                <div>ลงชื่อ ............................................................</div>
                <div style="font-weight:700;">( <?= e($teacherName) ?> )</div>
                <div>ครูผู้สอน / ผู้บันทึกข้อมูล</div>
                <div>วันที่ ........../....................../............</div>
            </div>
        </div>

        <footer class="audit-foot">
            <span><?= e($schoolName) ?> · <?= e($subjectCode) ?> <?= e($subjectName) ?></span>
            <span>พิมพ์เมื่อ <?= e(format_thai_datetime_full($printedAt)) ?></span>
        </footer>
    </article>
</div>

</body>
</html>

