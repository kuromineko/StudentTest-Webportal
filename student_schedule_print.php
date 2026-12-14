<?php
require_once __DIR__ . '/includes/bootstrap.php';

$student = require_student();
$s       = get_settings();
$pdo     = db();

$stuLevel = trim((string)$student['level']);
$stuRoom  = trim((string)$student['room']);

$stmt = $pdo->prepare("
    SELECT sc.*, ep.project_name, ep.semester, ep.academic_year
    FROM exam_schedules sc
    INNER JOIN exam_projects ep ON ep.id = sc.portal_project_id
    WHERE sc.class_level = '' OR sc.class_level = :lvl
    ORDER BY sc.exam_date ASC, sc.start_time ASC, sc.id ASC
");
$stmt->execute([':lvl' => $stuLevel]);
$rows = $stmt->fetchAll();

$byDate = [];
foreach ($rows as $r) {
    $byDate[(string)$r['exam_date']][] = $r;
}

$schoolName = trim((string)($s['school_name'] ?? 'สถานศึกษา'));
$schoolId   = trim((string)($s['school_id'] ?? ''));
$logoPath   = trim((string)($s['school_logo'] ?? ''));
$hasLogo    = ($logoPath !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath)));
$primary    = sanitize_hex_color($s['theme_primary'] ?? '#1B3B6F', '#1B3B6F');
$accent     = sanitize_hex_color($s['theme_accent'] ?? '#C9A227', '#C9A227');
$printedAt  = date('Y-m-d H:i:s');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ตารางสอบส่วนตัว — <?= e($student['student_name']) ?></title>
    <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        <?php render_print_font_face(); ?>
        @page { size: A4 portrait; margin: 12mm 14mm; }
        * { box-sizing: border-box; }
        body {
            margin: 0; background: #DCE3EC; color: #111827;
            font-family: 'Sarabun', Tahoma, sans-serif;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
        .print-toolbar {
            position: sticky; top: 0; z-index: 100;
            background: #0F2347; color: #fff; border-bottom: 3px solid <?= e($accent) ?>;
            padding: 11px 20px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;
        }
        .tbtn {
            display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 6px;
            font-family: inherit; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer;
            border: 1px solid rgba(255,255,255,0.25); background: rgba(255,255,255,0.12); color: #fff;
        }
        .tbtn-gold { background: <?= e($accent) ?>; color: #1A1200; border-color: <?= e($accent) ?>; }
        .stage { padding: 24px 14px 44px; overflow-x: auto; }
        .a4-sheet {
            width: 210mm; min-height: 277mm; margin: 0 auto; background: #fff; padding: 12mm 14mm;
            box-shadow: 0 12px 34px rgba(15,23,42,0.22); border: 1px solid #CBD5E1;
            display: flex; flex-direction: column;
            font-family: 'THSarabunScaled', 'TH SarabunPSK', 'TH Sarabun New', 'Sarabun', Tahoma, sans-serif;
            font-size: 10.8pt; line-height: 1.42;
        }
        .doc-meta-top { display: flex; justify-content: space-between; font-size: 8.8pt; color: #475569; margin-bottom: 4px; }
        .official-header {
            text-align: center; padding-bottom: 10px; margin-bottom: 12px;
            border-bottom: 2.5px solid <?= e($primary) ?>; position: relative;
        }
        .official-header::after {
            content: ''; position: absolute; left: 0; right: 0; bottom: -5px; height: 1.5px; background: <?= e($accent) ?>;
        }
        .official-logo { width: 62px; height: 62px; object-fit: contain; display: block; margin: 0 auto 4px; }
        .official-school { margin: 0; font-size: 15.5pt; font-weight: 700; color: <?= e($primary) ?>; line-height: 1.25; }
        .official-doc-title { margin: 3px 0 1px; font-size: 13pt; font-weight: 700; color: #0F172A; }
        .info-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; font-size: 10.2pt; }
        .info-table td { border: 1px solid #94A3B8; padding: 4px 9px; }
        .info-table .lbl { background: #F1F5F9; font-weight: 700; width: 18%; color: #334155; }
        .info-table .val { width: 32%; font-weight: 700; color: #0F172A; }
        .sched-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10pt; margin-bottom: 14px; }
        .sched-table thead { display: table-header-group; }
        .sched-table tr { page-break-inside: avoid; }
        .sched-table th, .sched-table td { border: 1px solid #334155; padding: 4px 7px; vertical-align: middle; word-wrap: break-word; }
        .sched-table thead th { background: #E8EEF7; color: #0F2347; text-align: center; font-weight: 700; }
        .date-group-row td { background: #F1F5F9; font-weight: 700; color: <?= e($primary) ?>; font-size: 10.5pt; }
        .tc { text-align: center; }
        .prep-box {
            border: 1px solid #94A3B8; background: #F8FAFC; border-radius: 6px; padding: 10px 14px;
            font-size: 9.8pt; color: #1E293B; margin-top: 6px;
        }
        .audit-foot { margin-top: auto; padding-top: 8px; border-top: 1px solid #CBD5E1; font-size: 8pt; color: #475569; display: flex; justify-content: space-between; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .stage { padding: 0; display: block; }
            .a4-sheet { width: 100%; min-height: 268mm; padding: 0; border: none; box-shadow: none; }
        }
    </style>
</head>
<body>
<div class="print-toolbar no-print">
    <div><strong>ตารางกำหนดการสอบประจำตัวนักเรียน (A4)</strong> — <?= e($student['student_name']) ?></div>
    <div style="display:flex; gap:8px;">
        <button type="button" class="tbtn tbtn-gold" onclick="window.print()"><?= svg_icon('print', 15) ?> สั่งพิมพ์ / บันทึก PDF</button>
        <a href="student_dashboard.php?view=schedule" class="tbtn">กลับหน้าปฏิทินและตารางสอบ</a>
    </div>
</div>

<div class="stage">
    <article class="a4-sheet">
        <div class="doc-meta-top">
            <div>กลุ่มบริหารงานวิชาการ</div>
            <div>พิมพ์เมื่อ: <strong><?= e(format_thai_datetime_full($printedAt)) ?></strong></div>
        </div>

        <header class="official-header">
            <?php if ($hasLogo): ?>
                <img src="<?= e($logoPath) ?>" alt="ตราโรงเรียน" class="official-logo">
            <?php endif; ?>
            <h1 class="official-school"><?= e($schoolName) ?></h1>
            <div class="official-doc-title">ตารางกำหนดการสอบประจำตัวนักเรียน</div>
        </header>

        <table class="info-table">
            <tr>
                <td class="lbl">ชื่อ - นามสกุล</td>
                <td class="val"><?= e($student['student_name']) ?></td>
                <td class="lbl">รหัสนักเรียน</td>
                <td class="val"><?= e($student['student_id']) ?></td>
            </tr>
            <tr>
                <td class="lbl">ระดับชั้น / ห้อง</td>
                <td class="val"><?= e($stuLevel) ?><?= $stuRoom !== '' ? ' ห้อง ' . e($stuRoom) : '' ?></td>
                <td class="lbl">จำนวนวิชาสอบ</td>
                <td class="val"><?= count($rows) ?> รายการ</td>
            </tr>
        </table>

        <table class="sched-table">
            <thead>
                <tr>
                    <th style="width:17%;">เวลาสอบ</th>
                    <th style="width:13%;">รหัสวิชา</th>
                    <th style="width:32%;">ชื่อรายวิชา / โครงการ</th>
                    <th style="width:18%;">ห้องสอบ</th>
                    <th style="width:20%;">หมายเหตุ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($byDate)): ?>
                    <tr><td colspan="5" class="tc" style="padding:20px; color:#64748B;">ยังไม่มีกำหนดการสอบสำหรับระดับชั้น <?= e($stuLevel) ?></td></tr>
                <?php else: ?>
                    <?php foreach ($byDate as $dateYmd => $dayItems): ?>
                        <tr class="date-group-row">
                            <td colspan="5"><?= e(format_thai_date_weekday($dateYmd)) ?></td>
                        </tr>
                        <?php foreach ($dayItems as $item): ?>
                            <tr>
                                <td class="tc"><strong><?= e($item['start_time']) ?> – <?= e($item['end_time']) ?> น.</strong></td>
                                <td class="tc"><strong><?= e($item['subject_code'] ?: '-') ?></strong></td>
                                <td>
                                    <strong><?= e($item['subject_name']) ?></strong>
                                    <div style="font-size:8.8pt; color:#475569;"><?= e($item['project_name']) ?> (<?= e($item['semester']) ?>/<?= e($item['academic_year']) ?>)</div>
                                </td>
                                <td class="tc"><?= e($item['exam_room'] ?: '-') ?></td>
                                <td><?= e($item['note'] ?: '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="prep-box">
            <strong>รายการเตรียมพร้อมก่อนเข้าห้องสอบ:</strong>
            &nbsp;[ &nbsp; ] ดินสอดำ 2B &nbsp;&nbsp;
            [ &nbsp; ] ยางลบสะอาด &nbsp;&nbsp;
            [ &nbsp; ] ปากกาน้ำเงิน &nbsp;&nbsp;
            [ &nbsp; ] บัตรประจำตัวนักเรียน &nbsp;&nbsp;
            [ &nbsp; ] มาถึงห้องสอบก่อนเวลาอย่างน้อย 15 นาที
        </div>

        <footer class="audit-foot">
            <span><?= e($schoolName) ?> · ระบบสารสนเทศวัดผลและประเมินผล</span>
            <span>พิมพ์เมื่อ <?= e(format_thai_datetime_full($printedAt)) ?></span>
        </footer>
    </article>
</div>
</body>
</html>

