<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$isAdmin   = is_admin_logged_in();
$isTeacher = is_teacher_logged_in();
if (!$isAdmin && !$isTeacher) {
    redirect('../teacher_login.php');
}

$pdo = db();
$s   = get_settings();

$structId   = isset($_GET['struct_id']) ? (int)$_GET['struct_id'] : 0;
$esId       = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$regId      = isset($_GET['reg_id']) ? (int)$_GET['reg_id'] : 0;
$roomFilter = trim((string)($_GET['room'] ?? ''));

$structure = null;
if ($structId > 0) {
    $st = $pdo->prepare('SELECT * FROM grade_structures WHERE id = :id LIMIT 1');
    $st->execute([':id' => $structId]);
    $structure = $st->fetch() ?: null;
} elseif (($esId !== 0 || $regId > 0) && $isTeacher) {
    $teacher = require_teacher('../');
    $activeSubject = resolve_teacher_teaching_course($esId, $regId, $teacher);
    if ($activeSubject) {
        if ($roomFilter === '' && !empty($activeSubject['room'])) {
            $roomFilter = (string)$activeSubject['room'];
        }
        $st = $pdo->prepare('SELECT * FROM grade_structures WHERE semester = :s AND academic_year = :y AND subject_code = :sc AND class_level = :lv LIMIT 1');
        $st->execute([
            ':s'  => (string)($activeSubject['semester'] ?: '1'),
            ':y'  => (string)($activeSubject['academic_year'] ?: ((int)date('Y') + 543)),
            ':sc' => (string)$activeSubject['subject_code'],
            ':lv' => (string)$activeSubject['class_level'],
        ]);
        $structure = $st->fetch() ?: null;
    }
}

if (!$structure) {
    exit('ไม่พบข้อมูลแบบบันทึกผลการเรียน (ปพ.5) กรุณาบันทึกโครงสร้างคะแนนและเกรดก่อนพิมพ์');
}

$structId    = (int)$structure['id'];
$subjectCode = (string)$structure['subject_code'];
$subjectName = (string)$structure['subject_name'];
$classLevel  = (string)$structure['class_level'];
$teacherName = trim((string)$structure['teacher_name']) ?: '-';

$sql = "SELECT student_id, student_name, level, room FROM students WHERE (:lvl = '' OR level = :lvl2)";
$params = [':lvl' => $classLevel, ':lvl2' => $classLevel];
if ($roomFilter !== '') { $sql .= ' AND room = :rm'; $params[':rm'] = $roomFilter; }
$sql .= ' ORDER BY CAST(room AS INTEGER), room, student_id ASC';
$stuStmt = $pdo->prepare($sql);
$stuStmt->execute($params);
$students = $stuStmt->fetchAll();

$recMap = [];
$rStmt = $pdo->prepare('SELECT * FROM grade_records WHERE structure_id = :id');
$rStmt->execute([':id' => $structId]);
foreach ($rStmt->fetchAll() as $rr) {
    $recMap[(string)$rr['student_id']] = $rr;
}

$attMap = [];
$aStmt = $pdo->prepare("SELECT student_id, COUNT(*) AS tot, SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) AS ok_cnt FROM attendance_records WHERE subject_code = :sc GROUP BY student_id");
$aStmt->execute([':sc' => $subjectCode]);
foreach ($aStmt->fetchAll() as $ar) {
    $attMap[(string)$ar['student_id']] = $ar;
}

$dist = ['4' => 0, '3.5' => 0, '3' => 0, '2.5' => 0, '2' => 0, '1.5' => 0, '1' => 0, '0' => 0, 'ร' => 0, 'มส.' => 0];
$totals = [];
$goodUp = 0;
foreach ($students as $st) {
    $rec = $recMap[(string)$st['student_id']] ?? null;
    if ($rec) {
        $gc = (string)$rec['grade_code'];
        if (isset($dist[$gc])) $dist[$gc]++;
        $totals[] = (float)$rec['total_score'];
        if ($gc === '4' || $gc === '3.5' || $gc === '3') $goodUp++;
    }
}
$nGraded = count($totals);
$avgTot  = $nGraded > 0 ? (array_sum($totals) / $nGraded) : 0.0;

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
    <title>แบบบันทึกผลการเรียน (ปพ.5) — <?= e($subjectCode) ?></title>
    <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        <?php render_print_font_face(); ?>
        @page { size: A4 portrait; margin: 11mm 13mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #DCE3EC; color: #111827; font-family: 'Sarabun', Tahoma, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .print-toolbar { position: sticky; top: 0; z-index: 100; background: #0F2347; color: #fff; border-bottom: 3px solid <?= e($accent) ?>; padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
        .tbtn { display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 6px; font-family: inherit; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer; border: 1px solid rgba(255,255,255,0.28); background: rgba(255,255,255,0.12); color: #fff; }
        .tbtn-gold { background: <?= e($accent) ?>; color: #1A1200; border-color: <?= e($accent) ?>; }
        .stage { padding: 22px 14px 44px; overflow-x: auto; }
        .a4-sheet { width: 210mm; min-height: 277mm; margin: 0 auto; background: #fff; padding: 11mm 13mm; box-shadow: 0 12px 34px rgba(15,23,42,0.22); border: 1px solid #CBD5E1; display: flex; flex-direction: column; font-family: 'THSarabunScaled', 'TH SarabunPSK', 'TH Sarabun New', 'Sarabun', Tahoma, sans-serif; font-size: 10pt; line-height: 1.4; }
        .doc-meta-top { display: flex; justify-content: space-between; font-size: 8.5pt; color: #475569; margin-bottom: 4px; }
        .official-header { text-align: center; padding-bottom: 8px; margin-bottom: 10px; border-bottom: 2.5px solid <?= e($primary) ?>; position: relative; }
        .official-header::after { content: ''; position: absolute; left: 0; right: 0; bottom: -5px; height: 1.5px; background: <?= e($accent) ?>; }
        .official-logo { width: 58px; height: 58px; object-fit: contain; display: block; margin: 0 auto 3px; }
        .official-school { margin: 0; font-size: 15pt; font-weight: 700; color: <?= e($primary) ?>; line-height: 1.25; }
        .official-doc-title { margin: 2px 0 1px; font-size: 12.5pt; font-weight: 700; color: #0F172A; }
        .official-sub { font-size: 10.5pt; font-weight: 700; color: #1E293B; }
        .info-table, .pp5-table, .dist-table { width: 100%; border-collapse: collapse; margin-bottom: 9px; }
        .info-table { font-size: 9.8pt; }
        .info-table td { border: 1px solid #94A3B8; padding: 3.5px 7px; }
        .info-table .lbl { background: #F1F5F9; font-weight: 700; width: 18%; color: #334155; }
        .info-table .val { width: 32%; font-weight: 700; color: #0F172A; }
        .dist-table { table-layout: fixed; font-size: 9.2pt; text-align: center; }
        .dist-table th, .dist-table td { border: 1px solid #64748B; padding: 3px 4px; }
        .dist-table th { background: #F1F5F9; font-weight: 700; }
        .pp5-table { table-layout: fixed; font-size: 9.5pt; }
        .pp5-table thead { display: table-header-group; }
        .pp5-table tr { page-break-inside: avoid; }
        .pp5-table th, .pp5-table td { border: 1px solid #334155; padding: 3.5px 4px; vertical-align: middle; word-wrap: break-word; }
        .pp5-table thead th { background: #E8EEF7; color: #0F2347; text-align: center; font-weight: 700; line-height: 1.22; }
        .pp5-table tbody tr:nth-child(even) td { background: #FAFBFD; }
        .tc { text-align: center; }
        .sig-block { margin-top: 12px; page-break-inside: avoid; }
        .sig-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; text-align: center; font-size: 9.8pt; line-height: 1.45; }
        .sig-dir { text-align: center; font-size: 9.8pt; line-height: 1.45; margin-top: 12px; padding-top: 8px; border-top: 1px dashed #CBD5E1; width: 62%; margin-left: auto; margin-right: auto; }
        .audit-foot { margin-top: auto; padding-top: 7px; border-top: 1px solid #CBD5E1; font-size: 7.8pt; color: #475569; display: flex; justify-content: space-between; }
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
    <div><strong>แบบบันทึกผลการเรียนประจำรายวิชา (ปพ.5)</strong> — <?= e($subjectCode) ?> <?= e($subjectName) ?></div>
    <div style="display:flex; gap:8px;">
        <button type="button" class="tbtn tbtn-gold" onclick="window.print()"><?= svg_icon('print', 15) ?> สั่งพิมพ์ / บันทึก PDF (A4)</button>
        <button type="button" class="tbtn" onclick="window.close()">ปิดหน้าต่าง</button>
    </div>
</div>

<div class="stage">
    <article class="a4-sheet">
        <div class="doc-meta-top">
            <div>แบบบันทึกผลการเรียนประจำรายวิชา (ปพ.5)</div>
            <div>พิมพ์เมื่อ: <strong><?= e(format_thai_datetime_full($printedAt)) ?></strong></div>
        </div>

        <header class="official-header">
            <?php if ($hasLogo): ?>
                <img src="../<?= e($logoPath) ?>" alt="ตราโรงเรียน" class="official-logo">
            <?php endif; ?>
            <h1 class="official-school"><?= e($schoolName) ?></h1>
            <div class="official-doc-title">แบบบันทึกผลการเรียนประจำรายวิชา (ปพ.5)</div>
            <div class="official-sub">ภาคเรียนที่ <?= e((string)$structure['semester']) ?> ปีการศึกษา <?= e((string)$structure['academic_year']) ?></div>
        </header>

        <table class="info-table">
            <tr>
                <td class="lbl">รหัสวิชา / ชื่อวิชา</td>
                <td class="val"><?= e($subjectCode) ?> <?= e($subjectName) ?></td>
                <td class="lbl">ระดับชั้น / ห้อง</td>
                <td class="val"><?= e($classLevel) ?><?= $roomFilter !== '' ? (' ห้อง ' . e($roomFilter)) : ' (ทุกห้อง)' ?></td>
            </tr>
            <tr>
                <td class="lbl">ครูผู้สอน</td>
                <td class="val"><?= e($teacherName) ?></td>
                <td class="lbl">หน่วยกิต / อัตราส่วน</td>
                <td class="val"><?= e((string)$structure['credits']) ?> หน่วยกิต (<?= format_score_num((float)$structure['w_collect1']) ?>:<?= format_score_num((float)$structure['w_midterm']) ?>:<?= format_score_num((float)$structure['w_collect2']) ?>:<?= format_score_num((float)$structure['w_final']) ?>)</td>
            </tr>
        </table>

        <!-- สรุปจำนวนนักเรียนแต่ละระดับผลการเรียน -->
        <table class="dist-table">
            <thead>
                <tr>
                    <th>4</th><th>3.5</th><th>3</th><th>2.5</th><th>2</th><th>1.5</th><th>1</th><th>0</th><th>ร</th><th>มส.</th><th>เฉลี่ย</th><th>ได้ 3 ขึ้นไป</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><?= $dist['4'] ?></td><td><?= $dist['3.5'] ?></td><td><?= $dist['3'] ?></td><td><?= $dist['2.5'] ?></td>
                    <td><?= $dist['2'] ?></td><td><?= $dist['1.5'] ?></td><td><?= $dist['1'] ?></td><td><?= $dist['0'] ?></td>
                    <td><?= $dist['ร'] ?></td><td><?= $dist['มส.'] ?></td>
                    <td><strong><?= $nGraded > 0 ? number_format($avgTot, 2) : '-' ?></strong></td>
                    <td><strong><?= $nGraded > 0 ? number_format(($goodUp / $nGraded) * 100, 1) . '%' : '-' ?></strong></td>
                </tr>
            </tbody>
        </table>

        <!-- ตารางคะแนนและเกรดรายบุคคล -->
        <table class="pp5-table">
            <thead>
                <tr>
                    <th style="width:5%;">ที่</th>
                    <th style="width:11%;">รหัส</th>
                    <th style="width:27%;">ชื่อ - นามสกุล</th>
                    <th style="width:7%;">ห้อง</th>
                    <th style="width:8%;">เวลา<br>(%)</th>
                    <th style="width:8%;"><?= e($structure['label_c1']) ?><br>(<?= format_score_num((float)$structure['w_collect1']) ?>)</th>
                    <th style="width:8%;"><?= e($structure['label_mid']) ?><br>(<?= format_score_num((float)$structure['w_midterm']) ?>)</th>
                    <th style="width:8%;"><?= e($structure['label_c2']) ?><br>(<?= format_score_num((float)$structure['w_collect2']) ?>)</th>
                    <th style="width:8%;"><?= e($structure['label_fin']) ?><br>(<?= format_score_num((float)$structure['w_final']) ?>)</th>
                    <th style="width:5%;">รวม</th>
                    <th style="width:5%;">เกรด</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $i => $st): ?>
                    <?php
                    $sid = (string)$st['student_id'];
                    $rec = $recMap[$sid] ?? null;
                    $att = $attMap[$sid] ?? null;
                    $attPct = ($att && (int)$att['tot'] > 0) ? number_format(((int)$att['ok_cnt'] / (int)$att['tot']) * 100, 0) . '%' : '-';
                    ?>
                    <tr>
                        <td class="tc"><?= $i + 1 ?></td>
                        <td class="tc"><strong><?= e($sid) ?></strong></td>
                        <td><?= e($st['student_name']) ?></td>
                        <td class="tc"><?= e($st['room'] ?: '-') ?></td>
                        <td class="tc"><?= e($attPct) ?></td>
                        <td class="tc"><?= $rec ? format_score_num((float)$rec['s_collect1']) : '-' ?></td>
                        <td class="tc"><?= $rec ? format_score_num((float)$rec['s_midterm']) : '-' ?></td>
                        <td class="tc"><?= $rec ? format_score_num((float)$rec['s_collect2']) : '-' ?></td>
                        <td class="tc"><?= $rec ? format_score_num((float)$rec['s_final']) : '-' ?></td>
                        <td class="tc"><strong><?= $rec ? format_score_num((float)$rec['total_score']) : '-' ?></strong></td>
                        <td class="tc"><strong><?= $rec ? e((string)$rec['grade_code']) : '-' ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <section class="sig-block">
            <div class="sig-grid">
                <div>
                    <div>ลงชื่อ ............................................................</div>
                    <div style="font-weight:700;">( <?= e($teacherName) ?> )</div>
                    <div>ครูผู้สอน / ผู้วัดผลประเมินผล</div>
                </div>
                <div>
                    <div>ลงชื่อ ............................................................</div>
                    <div style="font-weight:700;">( <?= $signerName !== '' ? e($signerName) : '........................................................' ?> )</div>
                    <div><?= e($signerTitle) ?></div>
                </div>
            </div>
            <div class="sig-dir">
                <div style="font-weight:700; margin-bottom:6px;">อนุมัติผลการเรียน</div>
                <div>ลงชื่อ ............................................................</div>
                <div style="font-weight:700;">( <?= $directorName !== '' ? e($directorName) : '........................................................' ?> )</div>
                <div><?= e($directorTitle) ?></div>
            </div>
        </section>

        <footer class="audit-foot">
            <span><?= e($schoolName) ?> · แบบบันทึกผลการเรียน (ปพ.5)</span>
            <span>พิมพ์เมื่อ <?= e(format_thai_datetime_full($printedAt)) ?></span>
        </footer>
    </article>
</div>
</body>
</html>

