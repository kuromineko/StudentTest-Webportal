<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo     = db();
$s       = get_settings();
$defTerm = current_academic_term();

$semester = trim((string)($_GET['semester'] ?? $defTerm['semester']));
$acadYear = trim((string)($_GET['year'] ?? $defTerm['academic_year']));
$level    = trim((string)($_GET['level'] ?? ''));
$room     = trim((string)($_GET['room'] ?? ''));

$stmt = $pdo->prepare("
    SELECT cr.*, COALESCE(NULLIF(cr.group_name, ''), sg.group_name, 'ยังไม่ระบุกลุ่มสาระ') AS disp_group,
           COALESCE(sg.sort_order, 99) AS g_sort
    FROM course_registrations cr
    LEFT JOIN subject_groups sg ON sg.id = cr.group_id
    WHERE cr.semester = :s AND cr.academic_year = :y
      AND (:lv = '' OR cr.class_level = :lv2)
      AND (:rm = '' OR cr.room = :rm2)
    ORDER BY cr.class_level ASC, CAST(cr.room AS INTEGER), cr.room ASC, g_sort ASC, cr.subject_type ASC, cr.subject_code ASC
");
$stmt->execute([':s' => $semester, ':y' => $acadYear, ':lv' => $level, ':lv2' => $level, ':rm' => $room, ':rm2' => $room]);
$rows = $stmt->fetchAll();

$totalCredits = 0.0;
foreach ($rows as $r) {
    $totalCredits += (float)$r['credits'];
}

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
$scopeLabel    = ($level !== '' ? ('ชั้น ' . $level . ($room !== '' ? '/' . $room : ' (ทุกห้อง)')) : 'ทุกระดับชั้น');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>แผนการลงทะเบียนรายวิชา — <?= e($scopeLabel) ?></title>
    <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        <?php render_print_font_face(); ?>
        @page { size: A4 portrait; margin: 12mm 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #DCE3EC; color: #111827; font-family: 'Sarabun', Tahoma, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .print-toolbar { position: sticky; top: 0; z-index: 100; background: #0F2347; color: #fff; border-bottom: 3px solid <?= e($accent) ?>; padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
        .tbtn { display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 6px; font-family: inherit; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer; border: 1px solid rgba(255,255,255,0.28); background: rgba(255,255,255,0.12); color: #fff; }
        .tbtn-gold { background: <?= e($accent) ?>; color: #1A1200; border-color: <?= e($accent) ?>; }
        .stage { padding: 22px 14px 44px; overflow-x: auto; }
        .a4-sheet { width: 210mm; min-height: 277mm; margin: 0 auto; background: #fff; padding: 12mm 14mm; box-shadow: 0 12px 34px rgba(15,23,42,0.22); border: 1px solid #CBD5E1; display: flex; flex-direction: column; font-family: 'THSarabunScaled', 'TH SarabunPSK', 'TH Sarabun New', 'Sarabun', Tahoma, sans-serif; font-size: 10.5pt; line-height: 1.4; }
        .doc-meta-top { display: flex; justify-content: space-between; font-size: 8.8pt; color: #475569; margin-bottom: 4px; }
        .official-header { text-align: center; padding-bottom: 9px; margin-bottom: 12px; border-bottom: 2.5px solid <?= e($primary) ?>; position: relative; }
        .official-header::after { content: ''; position: absolute; left: 0; right: 0; bottom: -5px; height: 1.5px; background: <?= e($accent) ?>; }
        .official-logo { width: 60px; height: 60px; object-fit: contain; display: block; margin: 0 auto 4px; }
        .official-school { margin: 0; font-size: 15.5pt; font-weight: 700; color: <?= e($primary) ?>; line-height: 1.25; }
        .official-doc-title { margin: 3px 0 1px; font-size: 12.5pt; font-weight: 700; color: #0F172A; }
        .official-sub { font-size: 10.8pt; font-weight: 700; color: #1E293B; }
        .reg-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9.8pt; margin-bottom: 14px; }
        .reg-table thead { display: table-header-group; }
        .reg-table tr { page-break-inside: avoid; }
        .reg-table th, .reg-table td { border: 1px solid #334155; padding: 4px 6px; vertical-align: middle; word-wrap: break-word; }
        .reg-table thead th { background: #E8EEF7; color: #0F2347; text-align: center; font-weight: 700; }
        .reg-table tbody tr:nth-child(even) td { background: #FAFBFD; }
        .reg-table tfoot td { background: #EEF2F7; font-weight: 700; border-top: 2px solid #1E293B; }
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
    <div><strong>แผนการลงทะเบียนรายวิชา (A4)</strong> — <?= e($scopeLabel) ?> (<?= e($semester) ?>/<?= e($acadYear) ?>)</div>
    <div style="display:flex; gap:8px;">
        <button type="button" class="tbtn tbtn-gold" onclick="window.print()"><?= svg_icon('print', 15) ?> สั่งพิมพ์ / บันทึก PDF</button>
        <a href="course_registration.php?semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>&level=<?= rawurlencode($level) ?>&room=<?= rawurlencode($room) ?>" class="tbtn">กลับหน้าลงทะเบียนเรียน</a>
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
                <img src="../<?= e($logoPath) ?>" alt="ตราโรงเรียน" class="official-logo">
            <?php endif; ?>
            <h1 class="official-school"><?= e($schoolName) ?></h1>
            <div class="official-doc-title">แผนการลงทะเบียนรายวิชาประจำภาคเรียน (แยกตามกลุ่มสาระการเรียนรู้)</div>
            <div class="official-sub"><?= e($scopeLabel) ?> · ภาคเรียนที่ <?= e($semester) ?> ปีการศึกษา <?= e($acadYear) ?></div>
        </header>

        <table class="reg-table">
            <thead>
                <tr>
                    <th style="width:6%;">ที่</th>
                    <th style="width:22%;">กลุ่มสาระการเรียนรู้</th>
                    <th style="width:12%;">รหัสวิชา</th>
                    <th style="width:26%;">ชื่อรายวิชา</th>
                    <th style="width:9%;">ประเภท</th>
                    <th style="width:8%;">นก.</th>
                    <th style="width:17%;">ครูผู้สอน / ห้องเรียน</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="7" class="tc" style="padding:20px;">ยังไม่มีรายวิชาที่ลงทะเบียนเรียน</td></tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($rows as $r): ?>
                        <tr>
                            <td class="tc"><?= $no++ ?></td>
                            <td><?= e($r['disp_group']) ?></td>
                            <td class="tc"><strong><?= e($r['subject_code']) ?></strong></td>
                            <td><?= e($r['subject_name']) ?></td>
                            <td class="tc"><?= e($r['subject_type'] ?: 'พื้นฐาน') ?></td>
                            <td class="tc"><strong><?= e(format_score_num((float)$r['credits'])) ?></strong></td>
                            <td>
                                <?= e($r['teacher_name'] ?: '-') ?>
                                <?php if ((string)$r['classroom'] !== ''): ?>
                                    <div style="font-size:8.5pt; color:#475569;"><?= e($r['classroom']) ?></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" style="text-align:right;">รวมรายวิชาที่ลงทะเบียนทั้งหมด <?= count($rows) ?> รายวิชา</td>
                    <td class="tc"><?= e(format_score_num($totalCredits)) ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>

        <div class="sig-grid">
            <div>
                <div>ลงชื่อ.......................................................................</div>
                <div style="font-weight:700;">(<?= e($signerName !== '' ? $signerName : '..........................................................') ?>)</div>
                <div><?= e($signerTitle) ?></div>
            </div>
            <div>
                <div>ลงชื่อ.......................................................................</div>
                <div style="font-weight:700;">(<?= e($directorName !== '' ? $directorName : '..........................................................') ?>)</div>
                <div><?= e($directorTitle) ?></div>
            </div>
        </div>

        <div class="audit-foot">
            <div><?= e($schoolName) ?> · ระบบทะเบียนวัดผลออนไลน์</div>
            <div>แผนการลงทะเบียนเรียน <?= e($scopeLabel) ?> (<?= e($semester) ?>/<?= e($acadYear) ?>)</div>
        </div>
    </article>
</div>
</body>
</html>

