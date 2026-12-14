<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$teacher = require_teacher('../');
$pdo     = db();
$s       = get_settings();

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$regId         = isset($_GET['reg_id']) ? (int)$_GET['reg_id'] : 0;
$activeSubject = resolve_teacher_teaching_course($esId, $regId, $teacher);
if (!$activeSubject) {
    exit('ไม่พบรายวิชาที่ต้องการพิมพ์สรุปเวลาเรียน');
}

$subjectCode = (string)$activeSubject['subject_code'];
$subjectName = (string)$activeSubject['subject_name'];
$classLevel  = (string)$activeSubject['class_level'];
$roomFilter  = trim((string)($_GET['room'] ?? ($activeSubject['room'] ?? '')));

$sql = "SELECT student_id, student_name, level, room FROM students WHERE (:lvl = '' OR level = :lvl2)";
$params = [':lvl' => $classLevel, ':lvl2' => $classLevel];
if ($roomFilter !== '') {
    $sql .= ' AND room = :rm';
    $params[':rm'] = $roomFilter;
}
$sql .= ' ORDER BY CAST(room AS INTEGER), room, student_id ASC';
$stuStmt = $pdo->prepare($sql);
$stuStmt->execute($params);
$students = $stuStmt->fetchAll();

$sumMap = [];
$sumStmt = $pdo->prepare("
    SELECT student_id,
           COUNT(*) AS total_sessions,
           SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS c_present,
           SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) AS c_late,
           SUM(CASE WHEN status = 'leave' THEN 1 ELSE 0 END) AS c_leave,
           SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS c_absent,
           SUM(CASE WHEN status = 'truant' THEN 1 ELSE 0 END) AS c_truant
    FROM attendance_records
    WHERE subject_code = :sc
    GROUP BY student_id
");
$sumStmt->execute([':sc' => $subjectCode]);
foreach ($sumStmt->fetchAll() as $sr) {
    $sumMap[(string)$sr['student_id']] = $sr;
}

$schoolName  = trim((string)($s['school_name'] ?? 'สถานศึกษา'));
$teacherName = trim((string)($activeSubject['teacher_name'] ?: $teacher['full_name']));
$signerName  = trim((string)($s['report_signer_name'] ?? ''));
$signerTitle = trim((string)($s['report_signer_title'] ?? 'หัวหน้ากลุ่มบริหารงานวิชาการ'));
$logoPath    = trim((string)($s['school_logo'] ?? ''));
$hasLogo     = ($logoPath !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath)));
$primary     = sanitize_hex_color($s['theme_primary'] ?? '#1B3B6F', '#1B3B6F');
$accent      = sanitize_hex_color($s['theme_accent'] ?? '#C9A227', '#C9A227');
$printedAt   = date('Y-m-d H:i:s');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รายงานสรุปเวลาเรียน — <?= e($subjectCode) ?></title>
    <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        <?php render_print_font_face(); ?>
        @page { size: A4 portrait; margin: 12mm 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #DCE3EC; color: #111827; font-family: 'Sarabun', Tahoma, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .print-toolbar { position: sticky; top: 0; z-index: 100; background: #103A2A; color: #fff; border-bottom: 3px solid <?= e($accent) ?>; padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
        .tbtn { display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 6px; font-family: inherit; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer; border: 1px solid rgba(255,255,255,0.28); background: rgba(255,255,255,0.12); color: #fff; }
        .tbtn-gold { background: <?= e($accent) ?>; color: #1A1200; border-color: <?= e($accent) ?>; }
        .stage { padding: 22px 14px 44px; overflow-x: auto; }
        .a4-sheet { width: 210mm; min-height: 277mm; margin: 0 auto; background: #fff; padding: 12mm 14mm; box-shadow: 0 12px 34px rgba(15,23,42,0.22); border: 1px solid #CBD5E1; display: flex; flex-direction: column; font-family: 'THSarabunScaled', 'TH SarabunPSK', 'TH Sarabun New', 'Sarabun', Tahoma, sans-serif; font-size: 10.5pt; line-height: 1.4; }
        .doc-meta-top { display: flex; justify-content: space-between; font-size: 8.8pt; color: #475569; margin-bottom: 4px; }
        .official-header { text-align: center; padding-bottom: 9px; margin-bottom: 12px; border-bottom: 2.5px solid <?= e($primary) ?>; position: relative; }
        .official-header::after { content: ''; position: absolute; left: 0; right: 0; bottom: -5px; height: 1.5px; background: <?= e($accent) ?>; }
        .official-logo { width: 60px; height: 60px; object-fit: contain; display: block; margin: 0 auto 4px; }
        .official-school { margin: 0; font-size: 15pt; font-weight: 700; color: <?= e($primary) ?>; line-height: 1.25; }
        .official-doc-title { margin: 3px 0 1px; font-size: 12.5pt; font-weight: 700; color: #0F172A; }
        .official-sub { font-size: 10.8pt; font-weight: 700; color: #1E293B; }
        .att-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9.8pt; margin-bottom: 14px; }
        .att-table thead { display: table-header-group; }
        .att-table tr { page-break-inside: avoid; }
        .att-table th, .att-table td { border: 1px solid #334155; padding: 4px 5px; vertical-align: middle; word-wrap: break-word; }
        .att-table thead th { background: #E8EEF7; color: #0F2347; text-align: center; font-weight: 700; }
        .att-table tbody tr:nth-child(even) td { background: #FAFBFD; }
        .tc { text-align: center; }
        .sig-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 28px; margin-top: 18px; page-break-inside: avoid; text-align: center; font-size: 10pt; line-height: 1.45; }
        .audit-foot { margin-top: auto; padding-top: 7px; border-top: 1px solid #CBD5E1; font-size: 8pt; color: #475569; display: flex; justify-content: space-between; }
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
    <div><strong>รายงานสรุปเวลาเรียนรายวิชา (A4)</strong> — <?= e($subjectCode) ?> <?= e($subjectName) ?></div>
    <div style="display:flex; gap:8px;">
        <button type="button" class="tbtn tbtn-gold" onclick="window.print()"><?= svg_icon('print', 15) ?> สั่งพิมพ์ / บันทึก PDF</button>
        <a href="attendance.php?es_id=<?= (int)$activeSubject['id'] ?>&room=<?= rawurlencode($roomFilter) ?>" class="tbtn">กลับหน้าเช็คชื่อ</a>
    </div>
</div>

<div class="stage">
    <article class="a4-sheet">
        <div class="doc-meta-top">
            <div>งานทะเบียนและวัดผลเวลาเรียน</div>
            <div>พิมพ์เมื่อ: <strong><?= e(format_thai_datetime_full($printedAt)) ?></strong></div>
        </div>

        <header class="official-header">
            <?php if ($hasLogo): ?>
                <img src="../<?= e($logoPath) ?>" alt="ตราโรงเรียน" class="official-logo">
            <?php endif; ?>
            <h1 class="official-school"><?= e($schoolName) ?></h1>
            <div class="official-doc-title">แบบรายงานสรุปเวลาเรียนและการเข้าชั้นเรียนรายวิชา</div>
            <div class="official-sub">
                รายวิชา <?= e($subjectCode) ?> <?= e($subjectName) ?>
                · ระดับชั้น <?= e($classLevel) ?><?= $roomFilter !== '' ? (' ห้อง ' . e($roomFilter)) : ' (ทุกห้อง)' ?>
                · ภาคเรียนที่ <?= e((string)$activeSubject['semester']) ?>/<?= e((string)$activeSubject['academic_year']) ?>
            </div>
        </header>

        <table class="att-table">
            <thead>
                <tr>
                    <th style="width:5%;">ที่</th>
                    <th style="width:12%;">รหัสนักเรียน</th>
                    <th style="width:27%;">ชื่อ - นามสกุล</th>
                    <th style="width:9%;">ชั้น/ห้อง</th>
                    <th style="width:6%;">รวม</th>
                    <th style="width:6%;">มา</th>
                    <th style="width:6%;">สาย</th>
                    <th style="width:6%;">ลา</th>
                    <th style="width:6%;">ขาด</th>
                    <th style="width:6%;">หนี</th>
                    <th style="width:11%;">เวลาเรียน (%)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $i => $st): ?>
                    <?php
                    $sid = (string)$st['student_id'];
                    $sm  = $sumMap[$sid] ?? ['total_sessions' => 0, 'c_present' => 0, 'c_late' => 0, 'c_leave' => 0, 'c_absent' => 0, 'c_truant' => 0];
                    $tot = (int)$sm['total_sessions'];
                    $att = (int)$sm['c_present'] + (int)$sm['c_late'];
                    $pct = $tot > 0 ? round(($att / $tot) * 100, 1) : null;
                    ?>
                    <tr>
                        <td class="tc"><?= $i + 1 ?></td>
                        <td class="tc"><strong><?= e($sid) ?></strong></td>
                        <td><?= e($st['student_name']) ?></td>
                        <td class="tc"><?= e($st['level']) ?><?= $st['room'] !== '' ? '/' . e($st['room']) : '' ?></td>
                        <td class="tc"><?= $tot ?></td>
                        <td class="tc"><?= (int)$sm['c_present'] ?></td>
                        <td class="tc"><?= (int)$sm['c_late'] ?></td>
                        <td class="tc"><?= (int)$sm['c_leave'] ?></td>
                        <td class="tc"><?= (int)$sm['c_absent'] ?></td>
                        <td class="tc" style="<?= (int)($sm['c_truant'] ?? 0) > 0 ? 'color:#B91C1C; font-weight:700;' : '' ?>"><?= (int)($sm['c_truant'] ?? 0) ?></td>
                        <td class="tc">
                            <?php if ($pct !== null): ?>
                                <strong><?= number_format($pct, 1) ?>%</strong><?= $pct < 80.0 ? ' (มส.)' : '' ?>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="sig-grid">
            <div>
                <div>ลงชื่อ ............................................................</div>
                <div style="font-weight:700;">( <?= e($teacherName) ?> )</div>
                <div>ครูผู้สอน / ผู้บันทึกเวลาเรียน</div>
                <div>วันที่ <?= e(format_thai_date_only($printedAt)) ?></div>
            </div>
            <div>
                <div>ลงชื่อ ............................................................</div>
                <div style="font-weight:700;">( <?= $signerName !== '' ? e($signerName) : '........................................................' ?> )</div>
                <div><?= e($signerTitle) ?></div>
                <div>วันที่ <?= e(format_thai_date_only($printedAt)) ?></div>
            </div>
        </div>

        <footer class="audit-foot">
            <span><?= e($schoolName) ?> · <?= e($subjectCode) ?> <?= e($subjectName) ?></span>
            <span>เกณฑ์สิทธิ์สอบ: เวลาเรียนไม่น้อยกว่าร้อยละ 80</span>
        </footer>
    </article>
</div>
</body>
</html>

