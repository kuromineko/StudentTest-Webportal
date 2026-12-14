<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pdo = db();
$s   = get_settings();
$defTerm = current_academic_term();

$mode     = trim((string)($_GET['mode'] ?? 'class')); // class | teacher
$semester = trim((string)($_GET['semester'] ?? $defTerm['semester']));
$acadYear = trim((string)($_GET['year'] ?? $defTerm['academic_year']));
$level    = trim((string)($_GET['level'] ?? ''));
$room     = trim((string)($_GET['room'] ?? ''));
$tCode    = trim((string)($_GET['teacher_code'] ?? ''));

$isAdmin   = is_admin_logged_in();
$isTeacher = is_teacher_logged_in();
$isStudent = is_student_logged_in();

if (!$isAdmin && !$isTeacher && !$isStudent) {
    redirect('index.php');
}

$subTitle = '';
$grid     = [];

if ($mode === 'teacher') {
    if (!$isAdmin) {
        $tCur = require_teacher('');
        $tCode = (string)$tCur['teacher_code'];
    }
    $tStmt = $pdo->prepare("SELECT teacher_code, TRIM(first_name || ' ' || last_name) AS full_name FROM teachers WHERE teacher_code = :c LIMIT 1");
    $tStmt->execute([':c' => $tCode]);
    $tInfo = $tStmt->fetch();
    $subTitle = 'ตารางสอนครูผู้สอน : ' . ($tInfo ? (string)$tInfo['full_name'] : $tCode) . ' · ภาคเรียนที่ ' . $semester . '/' . $acadYear;

    $stmt = $pdo->prepare('SELECT * FROM class_timetables WHERE semester = :s AND academic_year = :y AND teacher_code = :tc ORDER BY day_of_week, period_no');
    $stmt->execute([':s' => $semester, ':y' => $acadYear, ':tc' => $tCode]);
    foreach ($stmt->fetchAll() as $r) {
        $grid[(int)$r['day_of_week']][(int)$r['period_no']] = $r;
    }
} else {
    if ($isStudent && !$isAdmin && !$isTeacher) {
        $st = require_student();
        $level = (string)$st['level'];
        $room  = (string)$st['room'];
    }
    $subTitle = 'ตารางเรียนระดับชั้น ' . $level . ($room !== '' ? ' ห้อง ' . $room : '') . ' · ภาคเรียนที่ ' . $semester . '/' . $acadYear;

    $stmt = $pdo->prepare("
        SELECT * FROM class_timetables
        WHERE semester = :s AND academic_year = :y AND class_level = :lv AND (room = :rm OR room = '')
        ORDER BY CASE WHEN room = :rm2 THEN 1 ELSE 0 END ASC, day_of_week, period_no
    ");
    $stmt->execute([':s' => $semester, ':y' => $acadYear, ':lv' => $level, ':rm' => $room, ':rm2' => $room]);
    foreach ($stmt->fetchAll() as $r) {
        $grid[(int)$r['day_of_week']][(int)$r['period_no']] = $r;
    }
}

$ttCfg         = school_timetable_config();
$periods       = $ttCfg['periods'];
$lunchAfter    = (int)$ttCfg['lunch_after'];
$lunchText     = $ttCfg['lunch_label'] . ' (' . $ttCfg['lunch_start'] . '–' . $ttCfg['lunch_end'] . ' น.)';
$schoolName    = trim((string)($s['school_name'] ?? 'สถานศึกษา'));
$signerName    = trim((string)($s['report_signer_name'] ?? ''));
$signerTitle   = trim((string)($s['report_signer_title'] ?? 'หัวหน้ากลุ่มบริหารงานวิชาการ'));
$directorName  = trim((string)($s['report_director_name'] ?? ''));
$directorTitle = trim((string)($s['report_director_title'] ?? 'ผู้อำนวยการสถานศึกษา'));
$logoPath      = trim((string)($s['school_logo'] ?? ''));
$hasLogo       = ($logoPath !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath)));
$primary       = sanitize_hex_color($s['theme_primary'] ?? '#1B3B6F', '#1B3B6F');
$accent        = sanitize_hex_color($s['theme_accent'] ?? '#C9A227', '#C9A227');
$printedAt     = date('Y-m-d H:i:s');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($subTitle) ?></title>
    <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        <?php render_print_font_face(); ?>
        @page { size: A4 landscape; margin: 10mm 12mm; }
        * { box-sizing: border-box; }
        body {
            margin: 0; background: #DCE3EC; color: #111827;
            font-family: 'Sarabun', Tahoma, sans-serif;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
        .print-toolbar {
            position: sticky; top: 0; z-index: 100;
            background: #0F2347; color: #fff; border-bottom: 3px solid <?= e($accent) ?>;
            padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;
        }
        .tbtn {
            display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 6px;
            font-family: inherit; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer;
            border: 1px solid rgba(255,255,255,0.25); background: rgba(255,255,255,0.12); color: #fff;
        }
        .tbtn-gold { background: <?= e($accent) ?>; color: #1A1200; border-color: <?= e($accent) ?>; }
        .stage { padding: 20px 14px 40px; overflow-x: auto; }
        .a4-land {
            width: 297mm; min-height: 198mm; margin: 0 auto; background: #fff; padding: 10mm 12mm;
            box-shadow: 0 12px 34px rgba(15,23,42,0.22); border: 1px solid #CBD5E1;
            display: flex; flex-direction: column;
            font-family: 'THSarabunScaled', 'TH SarabunPSK', 'TH Sarabun New', 'Sarabun', Tahoma, sans-serif;
            font-size: 10pt; line-height: 1.35;
        }
        .official-header {
            text-align: center; padding-bottom: 7px; margin-bottom: 10px;
            border-bottom: 2.5px solid <?= e($primary) ?>; position: relative;
        }
        .official-header::after {
            content: ''; position: absolute; left: 0; right: 0; bottom: -5px; height: 1.5px; background: <?= e($accent) ?>;
        }
        .official-logo { width: 52px; height: 52px; object-fit: contain; display: block; margin: 0 auto 2px; }
        .official-school { margin: 0; font-size: 14.5pt; font-weight: 700; color: <?= e($primary) ?>; line-height: 1.25; }
        .official-sub { font-size: 11.5pt; font-weight: 700; color: #0F172A; margin-top: 2px; }
        .tt-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9.5pt; margin-bottom: 12px; }
        .tt-table th, .tt-table td { border: 1px solid #334155; padding: 5px 4px; text-align: center; vertical-align: middle; word-wrap: break-word; }
        .tt-table thead th { background: #E8EEF7; color: #0F2347; font-weight: 700; }
        .tt-day { background: #F1F5F9; font-weight: 700; color: <?= e($primary) ?>; font-size: 10pt; }
        .tt-lunch { background: #FEFCE8; color: #854D0E; font-weight: 700; writing-mode: vertical-rl; font-size: 9.5pt; }
        .sig-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; margin-top: 10px; text-align: center; font-size: 9.8pt; line-height: 1.4; }
        .audit-foot { margin-top: auto; padding-top: 6px; border-top: 1px solid #CBD5E1; font-size: 7.8pt; color: #475569; display: flex; justify-content: space-between; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .stage { padding: 0; display: block; }
            .a4-land { width: 100%; min-height: 186mm; padding: 0; border: none; box-shadow: none; }
        }
    </style>
</head>
<body>
<div class="print-toolbar no-print">
    <div><strong><?= e($subTitle) ?></strong></div>
    <div style="display:flex; gap:8px;">
        <button type="button" class="tbtn tbtn-gold" onclick="window.print()"><?= svg_icon('print', 15) ?> สั่งพิมพ์ / บันทึก PDF (A4 แนวนอน)</button>
        <button type="button" class="tbtn" onclick="window.close()">ปิดหน้าต่าง</button>
    </div>
</div>

<div class="stage">
    <article class="a4-land">
        <header class="official-header">
            <?php if ($hasLogo): ?>
                <img src="<?= e($logoPath) ?>" alt="ตราโรงเรียน" class="official-logo">
            <?php endif; ?>
            <h1 class="official-school"><?= e($schoolName) ?></h1>
            <div class="official-sub"><?= e($subTitle) ?></div>
        </header>

        <table class="tt-table">
            <thead>
                <tr>
                    <th style="width:9%;">วัน / คาบ</th>
                    <?php foreach ($periods as $pNo => $pTime): ?>
                        <th>คาบ <?= $pNo ?><br><span style="font-size:8.2pt; font-weight:400;"><?= e($pTime[0]) ?>–<?= e($pTime[1]) ?></span></th>
                        <?php if ($lunchAfter > 0 && $pNo === $lunchAfter): ?>
                            <th style="width:4.5%; background:#FEF9C3; color:#854D0E;">พัก</th>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php for ($d = 1; $d <= 5; $d++): ?>
                    <tr style="height:24mm;">
                        <td class="tt-day">วัน<?= e(thai_weekday_short($d)) ?></td>
                        <?php foreach ($periods as $pNo => $pTime): ?>
                            <?php $cell = $grid[$d][$pNo] ?? null; ?>
                            <td>
                                <?php if ($cell): ?>
                                    <?php if ($cell['subject_code'] !== ''): ?>
                                        <div style="font-weight:700; color:<?= e($primary) ?>; font-size:9pt;"><?= e($cell['subject_code']) ?></div>
                                    <?php endif; ?>
                                    <div style="font-weight:700; font-size:9.5pt;"><?= e($cell['subject_name']) ?></div>
                                    <?php if ($mode === 'teacher'): ?>
                                        <div style="font-size:8.8pt; color:#334155;">ชั้น <?= e($cell['class_level']) ?>/<?= e($cell['room']) ?></div>
                                    <?php elseif ($cell['teacher_name'] !== ''): ?>
                                        <div style="font-size:8.5pt; color:#334155;"><?= e($cell['teacher_name']) ?></div>
                                    <?php endif; ?>
                                    <?php if ($cell['classroom'] !== ''): ?>
                                        <div style="font-size:8.2pt; color:#475569;"><?= e($cell['classroom']) ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <?php if ($lunchAfter > 0 && $pNo === $lunchAfter && $d === 1): ?>
                                <td rowspan="5" class="tt-lunch"><?= e($lunchText) ?></td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <div class="sig-grid">
            <div>
                <div>ลงชื่อ ............................................................</div>
                <div style="font-weight:700;">( <?= $signerName !== '' ? e($signerName) : '........................................................' ?> )</div>
                <div><?= e($signerTitle) ?></div>
            </div>
            <div>
                <div>ลงชื่อ ............................................................</div>
                <div style="font-weight:700;">( <?= $directorName !== '' ? e($directorName) : '........................................................' ?> )</div>
                <div><?= e($directorTitle) ?></div>
            </div>
        </div>

        <footer class="audit-foot">
            <span><?= e($schoolName) ?> · ระบบสารสนเทศบริหารงานวิชาการ</span>
            <span>พิมพ์เมื่อ <?= e(format_thai_datetime_full($printedAt)) ?></span>
        </footer>
    </article>
</div>
</body>
</html>
