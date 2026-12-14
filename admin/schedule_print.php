<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo = db();
$s   = get_settings();

$projectId   = isset($_GET['project']) ? (int)$_GET['project'] : 0;
$levelFilter = trim((string)($_GET['level'] ?? ''));

$pStmt = $pdo->prepare('SELECT * FROM exam_projects WHERE id = :id LIMIT 1');
$pStmt->execute([':id' => $projectId]);
$project = $pStmt->fetch();
if (!$project) {
    exit('ไม่พบโครงการสอบที่ต้องการพิมพ์ตารางสอบ');
}

$sql = 'SELECT * FROM exam_schedules WHERE portal_project_id = :pid';
$params = [':pid' => $projectId];
if ($levelFilter !== '') {
    $sql .= " AND (class_level = :lvl OR class_level = '')";
    $params[':lvl'] = $levelFilter;
}
$sql .= ' ORDER BY exam_date ASC, start_time ASC, class_level ASC, id ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$byDate = [];
foreach ($rows as $r) {
    $byDate[(string)$r['exam_date']][] = $r;
}

$schoolName    = trim((string)($s['school_name'] ?? 'สถานศึกษา'));
$schoolId      = trim((string)($s['school_id'] ?? ''));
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
    <title>ตารางสอบ — <?= e($project['project_name']) ?></title>
    <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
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
        .doc-meta-top {
            display: flex; justify-content: space-between; font-size: 8.8pt; color: #475569; margin-bottom: 4px;
        }
        .official-header {
            text-align: center; padding-bottom: 10px; margin-bottom: 14px;
            border-bottom: 2.5px solid <?= e($primary) ?>; position: relative;
        }
        .official-header::after {
            content: ''; position: absolute; left: 0; right: 0; bottom: -5px; height: 1.5px; background: <?= e($accent) ?>;
        }
        .official-logo { width: 64px; height: 64px; object-fit: contain; display: block; margin: 0 auto 4px; }
        .official-school { margin: 0; font-size: 15.5pt; font-weight: 700; color: <?= e($primary) ?>; line-height: 1.25; }
        .official-doc-title { margin: 3px 0 1px; font-size: 13pt; font-weight: 700; color: #0F172A; }
        .official-sub { font-size: 11pt; font-weight: 700; color: #1E293B; }
        .sched-table {
            width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10pt; margin-bottom: 14px;
        }
        .sched-table thead { display: table-header-group; }
        .sched-table tr { page-break-inside: avoid; }
        .sched-table th, .sched-table td { border: 1px solid #334155; padding: 4px 7px; vertical-align: middle; word-wrap: break-word; }
        .sched-table thead th { background: #E8EEF7; color: #0F2347; text-align: center; font-weight: 700; font-size: 9.8pt; }
        .date-group-row td { background: #F1F5F9; font-weight: 700; color: <?= e($primary) ?>; font-size: 10.5pt; }
        .tc { text-align: center; }
        .sig-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 28px; margin-top: 22px; page-break-inside: avoid; text-align: center; font-size: 10.2pt; line-height: 1.45; }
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
    <div><strong>ประกาศตารางสอบทางการ (A4)</strong> — <?= e($project['project_name']) ?><?= $levelFilter !== '' ? ' (' . e($levelFilter) . ')' : '' ?></div>
    <div style="display:flex; gap:8px;">
        <button type="button" class="tbtn tbtn-gold" onclick="window.print()"><?= svg_icon('print', 15) ?> สั่งพิมพ์ / บันทึก PDF</button>
        <a href="exam_schedule.php?project=<?= $projectId ?>&level=<?= rawurlencode($levelFilter) ?>" class="tbtn">กลับหน้าจัดตารางสอบ</a>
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
            <div class="official-doc-title">ประกาศตารางกำหนดการสอบวัดผลสัมฤทธิ์ทางการเรียน</div>
            <div class="official-sub">
                <?= e($project['project_name']) ?> ภาคเรียนที่ <?= e($project['semester']) ?> ปีการศึกษา <?= e($project['academic_year']) ?>
                <?= $levelFilter !== '' ? (' · ระดับชั้น ' . e($levelFilter)) : ' · ทุกระดับชั้น' ?>
            </div>
        </header>

        <table class="sched-table">
            <thead>
                <tr>
                    <th style="width:16%;">เวลาสอบ</th>
                    <th style="width:10%;">ระดับชั้น</th>
                    <th style="width:12%;">รหัสวิชา</th>
                    <th style="width:28%;">ชื่อรายวิชา</th>
                    <th style="width:16%;">ห้องสอบ</th>
                    <th style="width:18%;">กรรมการคุมสอบ / หมายเหตุ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($byDate)): ?>
                    <tr><td colspan="6" class="tc" style="padding:20px; color:#64748B;">ยังไม่มีรายการตารางสอบในโครงการนี้</td></tr>
                <?php else: ?>
                    <?php foreach ($byDate as $dateYmd => $dayItems): ?>
                        <tr class="date-group-row">
                            <td colspan="6"><?= e(format_thai_date_weekday($dateYmd)) ?></td>
                        </tr>
                        <?php foreach ($dayItems as $item): ?>
                            <tr>
                                <td class="tc"><strong><?= e($item['start_time']) ?> – <?= e($item['end_time']) ?> น.</strong></td>
                                <td class="tc"><?= $item['class_level'] !== '' ? e($item['class_level']) : 'ทุกชั้น' ?></td>
                                <td class="tc"><strong><?= e($item['subject_code'] ?: '-') ?></strong></td>
                                <td><?= e($item['subject_name']) ?></td>
                                <td class="tc"><?= e($item['exam_room'] ?: '-') ?></td>
                                <td>
                                    <?= e($item['proctor_name'] ?: '-') ?>
                                    <?php if ($item['note'] !== ''): ?>
                                        <div style="font-size:8.8pt; color:#475569;">(<?= e($item['note']) ?>)</div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div style="font-size:9.8pt; color:#334155; padding:6px 10px; background:#F8FAFC; border-left:3px solid <?= e($primary) ?>; margin-bottom:10px;">
            <strong>ข้อปฏิบัติสำหรับผู้เข้าสอบ:</strong> ให้นักเรียนมาถึงห้องสอบก่อนเวลาอย่างน้อย 15 นาที เตรียมดินสอดำ 2B ยางลบ และปากกาให้พร้อม ตรวจสอบเลขที่นั่งสอบและรหัสชุดข้อสอบให้ถูกต้องก่อนเริ่มทำแบบทดสอบ
        </div>

        <div class="sig-grid">
            <div>
                <div>ลงชื่อ ............................................................</div>
                <div style="font-weight:700;">( <?= $signerName !== '' ? e($signerName) : '........................................................' ?> )</div>
                <div><?= e($signerTitle) ?></div>
                <div>วันที่ <?= e(format_thai_date_only($printedAt)) ?></div>
            </div>
            <div>
                <div>ลงชื่อ ............................................................</div>
                <div style="font-weight:700;">( <?= $directorName !== '' ? e($directorName) : '........................................................' ?> )</div>
                <div><?= e($directorTitle) ?></div>
                <div>วันที่ <?= e(format_thai_date_only($printedAt)) ?></div>
            </div>
        </div>

        <footer class="audit-foot">
            <span><?= e($schoolName) ?> · ระบบสารสนเทศบริหารจัดการการสอบ</span>
            <span>พิมพ์เมื่อ <?= e(format_thai_datetime_full($printedAt)) ?></span>
        </footer>
    </article>
</div>
</body>
</html>

