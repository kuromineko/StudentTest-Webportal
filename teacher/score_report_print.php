<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$teacher = require_teacher('../');
$pdo     = db();
$s       = get_settings();

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$activeSubject = resolve_teacher_exam_subject($esId, $teacher);
if (!$activeSubject) {
    exit('ไม่พบรายวิชาที่ต้องการพิมพ์รายงานผลคะแนน');
}

$esId         = (int)$activeSubject['id'];
$projectId    = (int)$activeSubject['portal_project_id'];
$subjectCode  = (string)$activeSubject['subject_code'];
$subjectName  = (string)$activeSubject['subject_name'];
$classLevel   = (string)$activeSubject['class_level'];
$maxScore     = max(1, (int)$activeSubject['total_questions'] ?: 50);
$roomFilter   = trim((string)($_GET['room'] ?? ''));
$showDirector = (string)($_GET['director'] ?? '1') !== '0';
$showDist     = (string)($_GET['dist'] ?? '1') !== '0';

// ดึงรายชื่อนักเรียนและคะแนนสอบรายวิชานี้
$sql = "
    SELECT st.student_id, st.student_name, st.level, st.room, er.score, er.imported_at
    FROM students st
    LEFT JOIN exam_results er
        ON er.portal_project_id = :pid AND er.subject_code = :sc AND er.student_id = st.student_id
    WHERE (:lvl = '' OR st.level = :lvl2)
";
$params = [':pid' => $projectId, ':sc' => $subjectCode, ':lvl' => $classLevel, ':lvl2' => $classLevel];
if ($roomFilter !== '') {
    $sql .= ' AND st.room = :rm';
    $params[':rm'] = $roomFilter;
}
$sql .= ' ORDER BY CAST(st.room AS INTEGER), st.room, st.student_id ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// คำนวณสถิติวัดผลและระดับคุณภาพ
$totalStu   = count($rows);
$scoresList = [];
$passCount  = 0;
$tierCount  = [
    'excellent' => 0, // >= 80%
    'good'      => 0, // 70 - 79.9%
    'fair'      => 0, // 50 - 69.9%
    'improve'   => 0, // < 50%
];

foreach ($rows as $r) {
    if ($r['score'] !== null) {
        $sc  = (float)$r['score'];
        $pct = ($sc / $maxScore) * 100.0;
        $scoresList[] = $sc;
        if ($pct >= 50.0) {
            $passCount++;
        }
        if ($pct >= 80.0) {
            $tierCount['excellent']++;
        } elseif ($pct >= 70.0) {
            $tierCount['good']++;
        } elseif ($pct >= 50.0) {
            $tierCount['fair']++;
        } else {
            $tierCount['improve']++;
        }
    }
}

$testedCount = count($scoresList);
$absentCount = $totalStu - $testedCount;
$maxGot      = $testedCount > 0 ? max($scoresList) : 0.0;
$minGot      = $testedCount > 0 ? min($scoresList) : 0.0;
$avgScore    = $testedCount > 0 ? (array_sum($scoresList) / $testedCount) : 0.0;
$avgPct      = $testedCount > 0 ? round(($avgScore / $maxScore) * 100.0, 1) : 0.0;
$sdScore     = 0.0;
if ($testedCount > 1) {
    $sumSq = 0.0;
    foreach ($scoresList as $sc) {
        $sumSq += ($sc - $avgScore) * ($sc - $avgScore);
    }
    $sdScore = sqrt($sumSq / $testedCount);
}
$passPct = $testedCount > 0 ? round(($passCount / $testedCount) * 100.0, 1) : 0.0;

// ข้อมูลสถานศึกษาและผู้ลงนามจากตั้งค่าระบบ
$schoolName    = trim((string)($s['school_name'] ?? 'สถานศึกษา'));
$schoolId      = trim((string)($s['school_id'] ?? ''));
$schoolType    = trim((string)($s['school_type'] ?? ''));
$schoolAddress = trim((string)($s['school_address'] ?? ''));
$schoolPhone   = trim((string)($s['school_phone'] ?? ''));
$signerName    = trim((string)($s['report_signer_name'] ?? ''));
$signerTitle   = trim((string)($s['report_signer_title'] ?? 'หัวหน้ากลุ่มบริหารงานวิชาการ'));
$directorName  = trim((string)($s['report_director_name'] ?? ''));
$directorTitle = trim((string)($s['report_director_title'] ?? 'ผู้อำนวยการสถานศึกษา'));

$teacherName = trim((string)($activeSubject['teacher_name'] ?: $teacher['full_name']));
if ($teacherName === '') {
    $teacherName = (string)$teacher['full_name'];
}

$logoPath = trim((string)($s['school_logo'] ?? ''));
$hasLogo  = ($logoPath !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath)));
$primary  = sanitize_hex_color($s['theme_primary'] ?? '#1B3B6F', '#1B3B6F');
$accent   = sanitize_hex_color($s['theme_accent'] ?? '#C9A227', '#C9A227');

// เลขที่เอกสารอ้างอิง + วันเวลาพิมพ์ถึงวินาที + เครือข่าย/IP
$printedAt = date('Y-m-d H:i:s');
$clientIp  = get_client_ip();
$netInfo   = describe_client_network($clientIp, $s);
$prefix    = trim((string)($s['report_doc_prefix'] ?? 'วผ.'));
if ($prefix === '') {
    $prefix = 'วผ.';
}
$roomTag = $roomFilter !== '' ? ('-' . $roomFilter) : '';
$docCode = $prefix . 'รย.' . $activeSubject['academic_year'] . '/' . $activeSubject['semester'] . '-' . $subjectCode . $roomTag;
$refHash = strtoupper(substr(hash('sha256', $docCode . '|' . $printedAt . '|' . $testedCount . '|' . number_format($avgScore, 2)), 0, 16));

$classRoomLabel = $classLevel !== ''
    ? ($roomFilter !== '' ? ($classLevel . ' ห้อง ' . $roomFilter) : ($classLevel . ' (ทุกห้อง)'))
    : ($roomFilter !== '' ? ('ห้อง ' . $roomFilter) : 'ทุกระดับชั้น');

$baseQuery = 'es_id=' . $esId . '&room=' . rawurlencode($roomFilter);
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>แบบรายงานผลคะแนนรายวิชา — <?= e($subjectCode) ?> <?= e($subjectName) ?></title>
    <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
    <link rel="icon" type="image/png" sizes="192x192" href="../assets/img/app-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        <?php render_print_font_face(); ?>
        @page {
            size: A4 portrait;
            margin: 12mm 14mm 12mm 14mm;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 0;
            background: #DCE3EC;
            color: #111827;
            font-family: 'Sarabun', Tahoma, sans-serif;
            font-size: 14px;
            line-height: 1.45;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* แถบเครื่องมือด้านบน (ซ่อนอัตโนมัติตอนพิมพ์) */
        .print-toolbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: #0F2347;
            color: #FFFFFF;
            border-bottom: 3px solid <?= e($accent) ?>;
            padding: 11px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.22);
        }

        .toolbar-title {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 700;
            font-size: 14.5px;
        }

        .toolbar-code {
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.26);
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            color: #FFE79A;
        }

        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .tbtn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 13px;
            border-radius: 6px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
        }

        .tbtn-gold {
            background: <?= e($accent) ?>;
            color: #1A1200;
        }
        .tbtn-gold:hover { filter: brightness(1.06); }

        .tbtn-ghost {
            background: rgba(255, 255, 255, 0.12);
            color: #FFFFFF;
            border-color: rgba(255, 255, 255, 0.25);
        }
        .tbtn-ghost:hover { background: rgba(255, 255, 255, 0.22); }

        .sheet-stage {
            padding: 24px 14px 44px;
            overflow-x: auto;
        }

        /* เอกสารราชการขนาด A4 มาตรฐานฟอนต์ Sarabun (ขนาดเทียบเท่า TH SarabunPSK 16pt บนทุกอุปกรณ์) */
        .a4-sheet {
            width: 210mm;
            min-height: 277mm;
            margin: 0 auto;
            background: #FFFFFF;
            padding: 12mm 14mm 12mm;
            box-shadow: 0 12px 34px rgba(15, 23, 42, 0.22);
            border: 1px solid #CBD5E1;
            display: flex;
            flex-direction: column;
            font-family: 'THSarabunScaled', 'TH SarabunPSK', 'TH Sarabun New', 'Sarabun', Tahoma, sans-serif;
            font-size: 10.5pt;
            line-height: 1.42;
        }

        .doc-meta-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            font-size: 8.8pt;
            color: #475569;
            margin-bottom: 4px;
            gap: 10px;
        }

        .doc-meta-right {
            text-align: right;
            line-height: 1.24;
        }

        .doc-meta-right strong {
            color: #0F172A;
        }

        /* หัวกระดาษสถานศึกษาแบบทางการ (เส้นคั่น 2 ชั้นสีโรงเรียน + สีทอง) */
        .official-header {
            text-align: center;
            padding-bottom: 10px;
            margin-bottom: 12px;
            border-bottom: 2.5px solid <?= e($primary) ?>;
            position: relative;
        }

        .official-header::after {
            content: '';
            display: block;
            position: absolute;
            left: 0;
            right: 0;
            bottom: -5px;
            height: 1.5px;
            background: <?= e($accent) ?>;
        }

        .official-logo {
            width: 64px;
            height: 64px;
            object-fit: contain;
            display: block;
            margin: 0 auto 4px;
        }

        .official-logo-fallback {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            border: 2px solid <?= e($primary) ?>;
            color: <?= e($primary) ?>;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 4px;
        }

        .official-school {
            margin: 0;
            font-size: 15.5pt;
            font-weight: 700;
            color: <?= e($primary) ?>;
            line-height: 1.25;
        }

        .official-subschool {
            font-size: 9.2pt;
            color: #475569;
            line-height: 1.3;
            margin-top: 1px;
        }

        .official-doc-title {
            margin: 4px 0 1px;
            font-size: 13pt;
            font-weight: 700;
            color: #0F172A;
            line-height: 1.3;
        }

        .official-project-line {
            font-size: 11pt;
            font-weight: 700;
            color: #1E293B;
            line-height: 1.3;
        }

        /* กรอบข้อมูลรายวิชาและสถิติหลัก */
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 10pt;
        }

        .info-table td {
            border: 1px solid #94A3B8;
            padding: 4px 8px;
            vertical-align: middle;
        }

        .info-table .lbl {
            background: #F1F5F9;
            color: #334155;
            font-weight: 700;
            width: 22%;
        }

        .info-table .val {
            width: 28%;
            color: #0F172A;
            font-weight: 700;
        }

        /* ตารางสรุปจำนวนนักเรียนแยกตามระดับคุณภาพ */
        .dist-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 11px;
            font-size: 9.5pt;
        }

        .dist-table th,
        .dist-table td {
            border: 1px solid #94A3B8;
            padding: 4px 6px;
            text-align: center;
        }

        .dist-table th {
            background: #F1F5F9;
            color: #1E293B;
            font-weight: 700;
            font-size: 9pt;
        }

        /* ตารางรายชื่อและผลคะแนนแบบทางการ */
        .score-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: 10pt;
            margin-bottom: 12px;
        }

        .score-table thead {
            display: table-header-group;
        }

        .score-table tfoot {
            display: table-row-group;
        }

        .score-table tr {
            page-break-inside: avoid;
        }

        .score-table th,
        .score-table td {
            border: 1px solid #334155;
            padding: 4px 6px;
            word-wrap: break-word;
            overflow-wrap: break-word;
            vertical-align: middle;
        }

        .score-table thead th {
            background: #E8EEF7;
            color: #0F2347;
            font-weight: 700;
            text-align: center;
            font-size: 9.8pt;
            line-height: 1.25;
        }

        .score-table tbody tr:nth-child(even) td {
            background: #FAFBFD;
        }

        .score-table tfoot td {
            background: #EEF2F7;
            font-weight: 700;
            color: #0F172A;
            border-top: 2px solid #1E293B;
        }

        .tc { text-align: center; }
        .tr { text-align: right; }
        .muted-cell { color: #64748B; }

        /* ส่วนลงนามรับรองแบบทางการ (ไม่โดนตัดครึ่งข้ามหน้า) */
        .signature-block {
            margin-top: 12px;
            margin-bottom: 14px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .signature-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
        }

        .sig-box {
            text-align: center;
            font-size: 10.5pt;
            color: #1E293B;
            padding-top: 14px;
            line-height: 1.45;
        }

        .sig-director-wrap {
            margin-top: 14px;
            display: flex;
            justify-content: center;
        }

        .sig-director-box {
            width: 64%;
            text-align: center;
            font-size: 10.5pt;
            color: #1E293B;
            padding-top: 10px;
            line-height: 1.45;
            border-top: 1px dashed #CBD5E1;
        }

        .sig-name {
            font-weight: 700;
        }

        .sig-role {
            font-size: 10pt;
            color: #334155;
        }

        /* ท้ายกระดาษบันทึกการออกเอกสารอิเล็กทรอนิกส์ */
        .audit-footer {
            margin-top: auto;
            padding-top: 7px;
            border-top: 1px solid #CBD5E1;
            font-size: 8pt;
            line-height: 1.4;
            color: #475569;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 12px;
            page-break-inside: avoid;
        }

        .audit-footer strong {
            color: #1E293B;
        }

        .audit-ref {
            font-family: Consolas, 'Courier New', monospace;
            font-size: 9pt;
            color: #334155;
            white-space: nowrap;
        }

        @media print {
            body { background: #FFFFFF !important; }
            .no-print { display: none !important; }
            .sheet-stage { padding: 0 !important; display: block; }
            .a4-sheet {
                width: 100% !important;
                min-height: 268mm;
                padding: 0 !important;
                border: none !important;
                box-shadow: none !important;
                margin: 0 !important;
            }
        }
    </style>
</head>
<body>

<div class="print-toolbar no-print">
    <div class="toolbar-title">
        <?= svg_icon('print', 18) ?>
        <span>แบบรายงานผลคะแนนการสอบรายวิชาทางการ (A4)</span>
        <span class="toolbar-code"><?= e($docCode) ?></span>
    </div>
    <div class="toolbar-actions">
        <button type="button" class="tbtn tbtn-gold" onclick="window.print()">
            <?= svg_icon('print', 15) ?> สั่งพิมพ์ / บันทึกเป็น PDF (A4)
        </button>
        <a href="score_report_print.php?<?= $baseQuery ?>&director=<?= $showDirector ? '0' : '1' ?>&dist=<?= $showDist ? '1' : '0' ?>" class="tbtn tbtn-ghost">
            <?= $showDirector ? 'ซ่อนช่องผู้อำนวยการ' : 'แสดงช่องผู้อำนวยการ' ?>
        </a>
        <a href="score_report_print.php?<?= $baseQuery ?>&director=<?= $showDirector ? '1' : '0' ?>&dist=<?= $showDist ? '0' : '1' ?>" class="tbtn tbtn-ghost">
            <?= $showDist ? 'ซ่อนตารางระดับคุณภาพ' : 'แสดงตารางระดับคุณภาพ' ?>
        </a>
        <a href="score_report.php?<?= $baseQuery ?>&export=xlsx" class="tbtn tbtn-ghost">
            <?= svg_icon('excel', 14) ?> ส่งออก Excel
        </a>
        <a href="score_report.php?<?= $baseQuery ?>" class="tbtn tbtn-ghost">
            <?= svg_icon('arrow_left', 14) ?> กลับหน้ารายงาน
        </a>
    </div>
</div>

<div class="sheet-stage">
    <article class="a4-sheet">
        <!-- แถบข้อมูลกำกับเอกสารด้านบน -->
        <div class="doc-meta-top">
            <div>
                <strong>แบบรายงานสรุปผลสัมฤทธิ์ทางการสอบรายวิชา</strong>
            </div>
            <div class="doc-meta-right">
                <div>เลขที่เอกสาร: <strong><?= e($docCode) ?></strong></div>
                <div>พิมพ์เมื่อ: <strong><?= e(format_thai_datetime_full($printedAt)) ?></strong></div>
            </div>
        </div>

        <!-- หัวกระดาษทางการของสถานศึกษา -->
        <header class="official-header">
            <?php if ($hasLogo): ?>
                <img src="../<?= e($logoPath) ?>" alt="ตราประจำสถานศึกษา" class="official-logo">
            <?php else: ?>
                <div class="official-logo-fallback"><?= svg_icon('school', 28) ?></div>
            <?php endif; ?>
            <h1 class="official-school"><?= e($schoolName) ?></h1>
            <div class="official-doc-title">แบบรายงานสรุปผลคะแนนการสอบวัดผลสัมฤทธิ์ทางการเรียนรายวิชา</div>
            <div class="official-project-line">
                <?= e((string)$activeSubject['project_name']) ?>
                ภาคเรียนที่ <?= e((string)$activeSubject['semester']) ?>
                ปีการศึกษา <?= e((string)$activeSubject['academic_year']) ?>
            </div>
        </header>

        <!-- ตารางข้อมูลรายวิชาและค่าสถิติการสอบ -->
        <table class="info-table">
            <tr>
                <td class="lbl">รหัสวิชา / ชื่อรายวิชา</td>
                <td class="val"><?= e($subjectCode) ?> <?= e($subjectName) ?></td>
                <td class="lbl">ระดับชั้น / ห้องเรียน</td>
                <td class="val"><?= e($classRoomLabel) ?></td>
            </tr>
            <tr>
                <td class="lbl">ครูผู้สอน / ผู้ประเมิน</td>
                <td class="val"><?= e($teacherName) ?></td>
                <td class="lbl">คะแนนเต็ม</td>
                <td class="val"><?= $maxScore ?> คะแนน</td>
            </tr>
            <tr>
                <td class="lbl">จำนวนนักเรียน</td>
                <td class="val">ทั้งหมด <?= $totalStu ?> คน (เข้าสอบ <?= $testedCount ?> · ขาดสอบ <?= $absentCount ?>)</td>
                <td class="lbl">คะแนนสูงสุด / ต่ำสุด</td>
                <td class="val"><?= $testedCount > 0 ? (format_score_num($maxGot) . ' / ' . format_score_num($minGot) . ' คะแนน') : '-' ?></td>
            </tr>
            <tr>
                <td class="lbl">ค่าเฉลี่ย / ส่วนเบี่ยงเบนฯ</td>
                <td class="val">
                    <?php if ($testedCount > 0): ?>
                        เฉลี่ย <?= number_format($avgScore, 2) ?> (<?= number_format($avgPct, 1) ?>%) · S.D. = <?= $testedCount > 1 ? number_format($sdScore, 2) : '0.00' ?>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </td>
                <td class="lbl">ผ่านเกณฑ์ (ร้อยละ 50 ขึ้นไป)</td>
                <td class="val"><?= $testedCount > 0 ? ($passCount . ' คน (ร้อยละ ' . number_format($passPct, 1) . ')') : '-' ?></td>
            </tr>
        </table>

        <?php if ($showDist): ?>
            <!-- ตารางสรุปจำนวนนักเรียนแยกตามระดับคุณภาพ -->
            <table class="dist-table">
                <thead>
                    <tr>
                        <th>ดีเยี่ยม (80% ขึ้นไป)</th>
                        <th>ดี (70–79.9%)</th>
                        <th>พอใช้ / ผ่าน (50–69.9%)</th>
                        <th>ควรปรับปรุง (&lt;50%)</th>
                        <th>ขาดสอบ / ยังไม่สอบ</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong><?= $tierCount['excellent'] ?> คน</strong> <?= $testedCount > 0 ? '(' . number_format(($tierCount['excellent'] / $testedCount) * 100, 1) . '%)' : '' ?></td>
                        <td><strong><?= $tierCount['good'] ?> คน</strong> <?= $testedCount > 0 ? '(' . number_format(($tierCount['good'] / $testedCount) * 100, 1) . '%)' : '' ?></td>
                        <td><strong><?= $tierCount['fair'] ?> คน</strong> <?= $testedCount > 0 ? '(' . number_format(($tierCount['fair'] / $testedCount) * 100, 1) . '%)' : '' ?></td>
                        <td><strong><?= $tierCount['improve'] ?> คน</strong> <?= $testedCount > 0 ? '(' . number_format(($tierCount['improve'] / $testedCount) * 100, 1) . '%)' : '' ?></td>
                        <td><strong><?= $absentCount ?> คน</strong> <?= $totalStu > 0 ? '(' . number_format(($absentCount / $totalStu) * 100, 1) . '%)' : '' ?></td>
                    </tr>
                </tbody>
            </table>
        <?php endif; ?>

        <!-- ตารางรายชื่อและผลคะแนนสอบรายบุคคล -->
        <table class="score-table">
            <thead>
                <tr>
                    <th style="width:6%;">ที่</th>
                    <th style="width:14%;">รหัสนักเรียน</th>
                    <th style="width:32%;">ชื่อ - นามสกุล</th>
                    <th style="width:10%;">ชั้น/ห้อง</th>
                    <th style="width:11%;">คะแนนที่ได้<br>(เต็ม <?= $maxScore ?>)</th>
                    <th style="width:10%;">ร้อยละ</th>
                    <th style="width:17%;">ผลการประเมิน / หมายเหตุ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="7" class="tc muted-cell" style="padding:18px;">ไม่พบรายชื่อนักเรียนในเงื่อนไขที่เลือก</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $idx => $r): ?>
                        <?php
                        $hasSc = ($r['score'] !== null);
                        $sc    = $hasSc ? (float)$r['score'] : 0.0;
                        $pct   = $hasSc ? round(($sc / $maxScore) * 100, 1) : 0.0;
                        $evLbl = $hasSc ? score_evaluation($pct)['label'] : 'ขาดสอบ / ยังไม่เข้าสอบ';
                        ?>
                        <tr>
                            <td class="tc"><?= $idx + 1 ?></td>
                            <td class="tc"><strong><?= e((string)$r['student_id']) ?></strong></td>
                            <td><?= e((string)$r['student_name']) ?></td>
                            <td class="tc"><?= e((string)$r['level']) ?><?= $r['room'] !== '' ? '/' . e((string)$r['room']) : '' ?></td>
                            <td class="tc">
                                <?php if ($hasSc): ?>
                                    <strong><?= format_score_num($sc) ?></strong>
                                <?php else: ?>
                                    <span class="muted-cell">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="tc"><?= $hasSc ? number_format($pct, 1) . '%' : '-' ?></td>
                            <td class="tc <?= $hasSc ? '' : 'muted-cell' ?>">
                                <?= $hasSc ? ('<strong>' . e($evLbl) . '</strong>') : e($evLbl) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="tr">สรุปภาพรวม (เข้าสอบ <?= $testedCount ?> จาก <?= $totalStu ?> คน · ขาดสอบ <?= $absentCount ?> คน)</td>
                    <td class="tc"><?= $testedCount > 0 ? number_format($avgScore, 2) : '-' ?></td>
                    <td class="tc"><?= $testedCount > 0 ? number_format($avgPct, 1) . '%' : '-' ?></td>
                    <td class="tc">ผ่านเกณฑ์ <?= $testedCount > 0 ? number_format($passPct, 1) . '%' : '-' ?></td>
                </tr>
            </tfoot>
        </table>

        <!-- ส่วนลงนามรับรองแบบทางการ (ครูผู้สอน · หัวหน้ากลุ่มบริหารงานวิชาการ · ผู้อำนวยการสถานศึกษา) -->
        <section class="signature-block">
            <div class="signature-grid">
                <div class="sig-box">
                    <div>ลงชื่อ ............................................................</div>
                    <div class="sig-name">( <?= e($teacherName) ?> )</div>
                    <div class="sig-role">ครูผู้สอน / ผู้รายงานผล</div>
                    <div class="sig-role">วันที่ <?= e(format_thai_date_only($printedAt)) ?></div>
                </div>
                <div class="sig-box">
                    <div>ลงชื่อ ............................................................</div>
                    <div class="sig-name">( <?= $signerName !== '' ? e($signerName) : '........................................................' ?> )</div>
                    <div class="sig-role"><?= e($signerTitle) ?></div>
                    <div class="sig-role">วันที่ <?= e(format_thai_date_only($printedAt)) ?></div>
                </div>
            </div>

            <?php if ($showDirector): ?>
                <div class="sig-director-wrap">
                    <div class="sig-director-box">
                        <div style="font-weight:700; margin-bottom:10px;">ทราบ / อนุมัติผลการประเมิน</div>
                        <div>ลงชื่อ ............................................................</div>
                        <div class="sig-name">( <?= $directorName !== '' ? e($directorName) : '........................................................' ?> )</div>
                        <div class="sig-role"><?= e($directorTitle) ?></div>
                        <div class="sig-role">วันที่ ........../....................../............</div>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <!-- ท้ายกระดาษข้อมูลการออกเอกสารอิเล็กทรอนิกส์ -->
        <footer class="audit-footer">
            <div>
                <div><strong>เอกสารรายงานผลสอบจากระบบสารสนเทศวัดผล <?= e($schoolName) ?></strong></div>
                <div>
                    ผู้พิมพ์: <strong><?= e((string)$teacher['full_name']) ?></strong> (รหัส <?= e((string)$teacher['teacher_code']) ?>)
                    · พิมพ์เมื่อ: <?= e(format_thai_datetime_full($printedAt)) ?>
                    · เครือข่าย: <?= e($netInfo['network_label']) ?> (IP: <?= e($netInfo['ip']) ?>)
                </div>
            </div>
            <div class="audit-ref">REF: <?= e($refHash) ?></div>
        </footer>
    </article>
</div>

</body>
</html>

