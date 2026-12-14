<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/qrcode.php';

$s   = get_settings();
$pdo = db();

$isAdminLoggedIn   = is_admin_logged_in();
$isStudentLoggedIn = is_student_logged_in();

if (!$isStudentLoggedIn && !$isAdminLoggedIn) {
    redirect('student_login.php');
}

$docToken  = trim((string)($_GET['doc'] ?? ''));
$projectId = isset($_GET['project']) ? (int)$_GET['project'] : 0;

// ===================== 1. ออกเอกสารใหม่เมื่อเข้าผ่าน ?project=ID =====================
if ($docToken === '' && $projectId > 0) {
    if (!$isStudentLoggedIn) {
        set_flash('error', 'กรุณาเข้าสู่ระบบนักเรียนก่อนพิมพ์ใบรายงานผลสอบ');
        redirect('student_login.php');
    }
    if (($s['portal_allow_print'] ?? '1') !== '1') {
        set_flash('error', 'ฝ่ายวิชาการปิดการพิมพ์ใบรายงานผลสอบออนไลน์ชั่วคราว');
        redirect('student_dashboard.php?project=' . $projectId);
    }

    $student   = require_student();
    $studentId = (string)$student['student_id'];

    // ดึงข้อมูลโครงการสอบกลางที่ประกาศผลแล้ว (ไม่รวมข้อสอบย่อยของครูผู้สอน)
    $pStmt = $pdo->prepare("SELECT * FROM exam_projects WHERE id = :pid AND is_published = 1 AND COALESCE(project_scope, 'central') = 'central' LIMIT 1");
    $pStmt->execute([':pid' => $projectId]);
    $project = $pStmt->fetch();

    if (!$project) {
        set_flash('error', 'ไม่พบโครงการสอบนี้ หรือยังไม่ได้ประกาศผล');
        redirect('student_dashboard.php');
    }

    // ดึงคะแนนรายวิชาของนักเรียนในโครงการนี้
    $scoreStmt = $pdo->prepare("
        SELECT er.subject_code,
               er.score,
               er.student_level,
               er.student_room,
               er.total_questions AS result_total,
               COALESCE(es.subject_name, er.subject_code) AS subject_name,
               COALESCE(es.teacher_name, '-') AS teacher_name,
               COALESCE(NULLIF(es.total_questions, 0), NULLIF(er.total_questions, 0), 0) AS max_score,
               (
                   SELECT AVG(er2.score)
                   FROM exam_results er2
                   WHERE er2.portal_project_id = er.portal_project_id
                     AND er2.subject_code = er.subject_code
                     AND (er.student_level = '' OR er2.student_level = er.student_level)
               ) AS class_avg_score
        FROM exam_results er
        LEFT JOIN exam_subjects es
            ON es.portal_project_id = er.portal_project_id
           AND es.subject_code = er.subject_code
           AND (es.class_level = er.student_level OR es.class_level = '')
        WHERE er.portal_project_id = :pid AND er.student_id = :sid
        GROUP BY er.id
        ORDER BY er.subject_code ASC
    ");
    $scoreStmt->execute([':pid' => $projectId, ':sid' => $studentId]);
    $rows = $scoreStmt->fetchAll();

    if (empty($rows)) {
        set_flash('error', 'ไม่พบผลคะแนนสอบของคุณในโครงการนี้');
        redirect('student_dashboard.php');
    }

    // บังคับตรวจสอบว่าประเมินครูผู้สอนครบทุกวิชาแล้วหรือยัง (ป้องกันการข้ามระบบประเมินผ่าน URL พิมพ์ตรง)
    if (($s['require_teacher_eval'] ?? '1') === '1') {
        $evStmt = $pdo->prepare('SELECT subject_code FROM teacher_evaluations WHERE portal_project_id = :pid AND student_id = :sid');
        $evStmt->execute([':pid' => $projectId, ':sid' => $studentId]);
        $evaluatedSet = [];
        foreach ($evStmt->fetchAll() as $er) {
            $evaluatedSet[(string)$er['subject_code']] = true;
        }
        $missingCount = 0;
        foreach ($rows as $r) {
            if (!isset($evaluatedSet[(string)$r['subject_code']])) {
                $missingCount++;
            }
        }
        if ($missingCount > 0) {
            set_flash('warning', "กรุณาประเมินครูผู้สอนให้ครบทุกรายวิชาก่อนพิมพ์ใบรายงานผลสอบทางการ (คงเหลือ {$missingCount} รายวิชา)");
            redirect('student_dashboard.php?project=' . $projectId);
        }
    }

    // เตรียมข้อมูล Snapshot ณ เวลาที่พิมพ์เอกสาร
    $snapSubjects = [];
    $sumScore = 0.0;
    $sumMax   = 0;
    $stuLevel = (string)$student['level'];
    $stuRoom  = (string)$student['room'];

    foreach ($rows as $r) {
        $score = (float)$r['score'];
        $max   = (int)$r['max_score'];
        $pct   = $max > 0 ? round(($score / $max) * 100, 1) : 0.0;
        $cAvg  = $r['class_avg_score'] !== null ? round((float)$r['class_avg_score'], 2) : null;
        $cPct  = ($cAvg !== null && $max > 0) ? round(($cAvg / $max) * 100, 1) : null;
        $eval  = score_evaluation($pct);

        if ($r['student_level'] !== '') {
            $stuLevel = (string)$r['student_level'];
        }
        if ($r['student_room'] !== '') {
            $stuRoom = (string)$r['student_room'];
        }

        $sumScore += $score;
        $sumMax   += $max;

        $snapSubjects[] = [
            'subject_code'  => (string)$r['subject_code'],
            'subject_name'  => (string)$r['subject_name'],
            'teacher_name'  => (string)$r['teacher_name'],
            'score'         => $score,
            'max_score'     => $max,
            'percent'       => $pct,
            'class_avg'     => $cAvg,
            'class_avg_pct' => $cPct,
            'eval_label'    => $eval['label'],
        ];
    }

    $overallPct  = $sumMax > 0 ? round(($sumScore / $sumMax) * 100, 1) : 0.0;
    $overallEval = score_evaluation($overallPct);

    $snapshot = [
        'school_name'    => (string)$s['school_name'],
        'school_id'      => (string)$s['school_id'],
        'school_type'    => (string)$s['school_type'],
        'school_address' => (string)$s['school_address'],
        'school_phone'   => (string)$s['school_phone'],
        'report_title'   => (string)($s['report_title'] ?: 'ใบรายงานผลการสอบวัดผลสัมฤทธิ์ทางการเรียน'),
        'project_id'     => $projectId,
        'project_name'   => (string)$project['project_name'],
        'academic_year'  => (string)$project['academic_year'],
        'semester'       => (string)$project['semester'],
        'student_id'     => $studentId,
        'student_name'   => (string)$student['student_name'],
        'student_level'  => $stuLevel,
        'student_room'   => $stuRoom,
        'sum_score'      => $sumScore,
        'sum_max'        => $sumMax,
        'overall_pct'    => $overallPct,
        'overall_eval'   => $overallEval['label'],
        'show_class_avg' => ($s['portal_show_class_avg'] ?? '1') === '1',
        'subjects'       => $snapSubjects,
    ];

    $printedAt = date('Y-m-d H:i:s');
    $clientIp  = get_client_ip();
    $netInfo   = describe_client_network($clientIp, $s);

    $prefix = trim((string)($s['report_doc_prefix'] ?? 'วผ.'));
    if ($prefix === '') {
        $prefix = 'วผ.';
    }
    $randPart    = strtoupper(bin2hex(random_bytes(3)));
    $docCode     = $prefix . $project['academic_year'] . '/' . $project['semester'] . '-' . $studentId . '-' . $randPart;
    $verifyToken = strtoupper(bin2hex(random_bytes(12)));

    $snapshotJson = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($snapshotJson === false) {
        $snapshotJson = '{}';
    }
    $docHash = compute_document_hash($docCode, $printedAt, $snapshotJson);

    $insDoc = $pdo->prepare("
        INSERT INTO printed_documents
            (doc_code, verify_token, portal_project_id, student_id, student_name, student_level, student_room,
             snapshot_json, doc_hash, printed_ip, printed_network, printed_device, printed_host, printed_at)
        VALUES
            (:code, :tok, :pid, :sid, :sname, :lvl, :room, :snap, :hash, :ip, :net, :dev, :host, :t)
    ");
    $insDoc->execute([
        ':code'  => $docCode,
        ':tok'   => $verifyToken,
        ':pid'   => $projectId,
        ':sid'   => $studentId,
        ':sname' => (string)$student['student_name'],
        ':lvl'   => $stuLevel,
        ':room'  => $stuRoom,
        ':snap'  => $snapshotJson,
        ':hash'  => $docHash,
        ':ip'    => $netInfo['ip'],
        ':net'   => $netInfo['network_label'],
        ':dev'   => $netInfo['device'],
        ':host'  => $netInfo['host'],
        ':t'     => $printedAt,
    ]);

    // Redirect (PRG) เพื่อให้การ Refresh ไม่สร้างเอกสารซ้ำและล็อกเวลาพิมพ์ตรงกับ QR Code
    redirect('report_print.php?doc=' . rawurlencode($verifyToken));
}

// ===================== 2. แสดงฟอร์มทางการ A4 จากเอกสารที่ออกแล้ว (?doc=TOKEN) =====================
if ($docToken === '') {
    redirect('student_dashboard.php');
}

$docStmt = $pdo->prepare('SELECT * FROM printed_documents WHERE verify_token = :tok LIMIT 1');
$docStmt->execute([':tok' => $docToken]);
$doc = $docStmt->fetch();

if (!$doc) {
    set_flash('error', 'ไม่พบข้อมูลเอกสารที่ร้องขอ');
    redirect('student_dashboard.php');
}

// ตรวจสิทธิ์: ต้องเป็นเจ้าของเอกสาร หรือฝ่ายวิชาการ
if (!$isAdminLoggedIn) {
    $currentStu = require_student();
    if ((string)$currentStu['student_id'] !== (string)$doc['student_id']) {
        http_response_code(403);
        exit('คุณไม่มีสิทธิ์เข้าถึงเอกสารฉบับนี้');
    }
}

$snap = json_decode((string)$doc['snapshot_json'], true);
if (!is_array($snap)) {
    $snap = [];
}

$subjects      = is_array($snap['subjects'] ?? null) ? $snap['subjects'] : [];
$showClassAvg  = !empty($snap['show_class_avg']);
$reportTitle   = (string)($snap['report_title'] ?? ($s['report_title'] ?: 'ใบรายงานผลการสอบวัดผลสัมฤทธิ์ทางการเรียน'));
$schoolName    = (string)($snap['school_name'] ?? $s['school_name']);
$schoolId      = (string)($snap['school_id'] ?? $s['school_id']);
$schoolType    = (string)($snap['school_type'] ?? $s['school_type']);
$schoolAddress = (string)($snap['school_address'] ?? $s['school_address']);
$schoolPhone   = (string)($snap['school_phone'] ?? $s['school_phone']);

$verifyPath = clean_urls_enabled() ? '/verify?code=' : '/verify.php?code=';
$verifyUrl  = get_portal_base_url($s) . $verifyPath . rawurlencode((string)$doc['verify_token']);
$qrSvg     = StQrCode::renderSvg($verifyUrl, 66, '#111827', '#FFFFFF');
$shortHash = strtoupper(substr((string)$doc['doc_hash'], 0, 16));

$signerName    = trim((string)($s['report_signer_name'] ?? ''));
$signerTitle   = trim((string)($s['report_signer_title'] ?? 'หัวหน้ากลุ่มบริหารงานวิชาการ'));
$directorName  = trim((string)($s['report_director_name'] ?? ''));
$directorTitle = trim((string)($s['report_director_title'] ?? 'ผู้อำนวยการสถานศึกษา'));

$logoPath = trim((string)($s['school_logo'] ?? ''));
$hasLogo  = ($logoPath !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath)));
$primary  = sanitize_hex_color($s['theme_primary'] ?? '#1B3B6F', '#1B3B6F');
$accent   = sanitize_hex_color($s['theme_accent'] ?? '#C9A227', '#C9A227');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($reportTitle) ?> — <?= e($doc['doc_code']) ?></title>
    <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
    <link rel="icon" type="image/png" sizes="192x192" href="assets/img/app-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        <?php render_print_font_face(); ?>
        @page {
            size: A4 portrait;
            margin: 10mm 12mm;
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
            color: #fff;
            border-bottom: 3px solid <?= e($accent) ?>;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.22);
        }

        .toolbar-title {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 700;
            font-size: 15px;
        }

        .toolbar-code {
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.26);
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 12.5px;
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
            padding: 8px 14px;
            border-radius: 6px;
            font-family: inherit;
            font-size: 13.5px;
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
            color: #fff;
            border-color: rgba(255, 255, 255, 0.25);
        }

        .tbtn-ghost:hover { background: rgba(255, 255, 255, 0.2); }

        .sheet-stage {
            padding: 24px 14px 40px;
            overflow-x: auto;
        }

        /* กระดาษฟอร์มทางการขนาด A4 (210mm x 297mm) มาตรฐานฟอนต์ Sarabun */
        .a4-sheet {
            width: 210mm;
            min-height: 277mm;
            margin: 0 auto;
            background: #FFFFFF;
            padding: 12mm 14mm 11mm;
            box-shadow: 0 12px 34px rgba(15, 23, 42, 0.22);
            border: 1px solid #CBD5E1;
            display: flex;
            flex-direction: column;
            position: relative;
            font-family: 'THSarabunScaled', 'TH SarabunPSK', 'TH Sarabun New', 'Sarabun', Tahoma, sans-serif;
            font-size: 10.8pt;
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
            line-height: 1.25;
        }

        .doc-meta-right strong {
            color: #0F172A;
        }

        /* หัวกระดาษสถานศึกษาแบบทางการ */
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
            width: 58px;
            height: 58px;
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

        .official-doc-title {
            margin: 3px 0 1px;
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

        /* กรอบข้อมูลผู้เข้าสอบ */
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 11px;
            font-size: 10.2pt;
        }

        .info-table td {
            border: 1px solid #94A3B8;
            padding: 4px 9px;
            vertical-align: middle;
        }

        .info-table .lbl {
            background: #F1F5F9;
            color: #334155;
            font-weight: 700;
            width: 19%;
        }

        .info-table .val {
            width: 31%;
            color: #0F172A;
            font-weight: 700;
        }

        /* ตารางคะแนนสอบแบบทางการ (Fixed layout — ไม่มีทางล้นกระดาษ A4) */
        .score-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: 10pt;
            margin-bottom: 11px;
        }

        .score-table th,
        .score-table td {
            border: 1px solid #475569;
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
            border-top: 2px solid #334155;
        }

        .tc { text-align: center; }
        .tr { text-align: right; }

        .official-note {
            font-size: 9.5pt;
            color: #475569;
            margin: 0 0 12px;
            padding: 4px 10px;
            background: #F8FAFC;
            border-left: 3px solid <?= e($primary) ?>;
        }

        /* ส่วนลงนามทางการ */
        .signature-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-top: 8px;
            margin-bottom: 14px;
            page-break-inside: avoid;
        }

        .sig-box {
            text-align: center;
            font-size: 10.5pt;
            color: #1E293B;
            padding-top: 12px;
            line-height: 1.45;
        }

        .sig-line {
            margin-bottom: 2px;
            letter-spacing: 0.2px;
        }

        .sig-name {
            font-weight: 700;
            margin-bottom: 1px;
        }

        .sig-role {
            font-size: 10pt;
            color: #334155;
        }

        /* ส่วนรับรองเอกสารอิเล็กทรอนิกส์ขนาดกะทัดรัดชิดมุมล่างขวา (สไตล์ e-Certificate) */
        .verify-footer {
            margin-top: auto;
            padding-top: 7px;
            border-top: 1px solid #CBD5E1;
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 12px;
            page-break-inside: avoid;
        }

        .verify-info-col {
            flex: 1;
            min-width: 0;
            font-size: 8pt;
            line-height: 1.4;
            color: #475569;
        }

        .verify-heading {
            font-size: 8.5pt;
            font-weight: 700;
            color: <?= e($primary) ?>;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-bottom: 1px;
        }

        .verify-line {
            margin: 0;
            word-break: break-word;
        }

        .verify-line strong {
            color: #1E293B;
        }

        .verify-url-inline {
            font-family: Consolas, 'Courier New', monospace;
            font-size: 8.5pt;
            color: #334155;
            word-break: break-all;
        }

        .verify-qr-col {
            text-align: center;
            flex-shrink: 0;
            background: #FFFFFF;
            padding: 3px;
            border: 1px solid #CBD5E1;
            border-radius: 3px;
        }

        .verify-qr-col svg {
            display: block;
            margin: 0 auto;
        }

        .verify-qr-caption {
            font-size: 7.5pt;
            font-weight: 700;
            color: <?= e($primary) ?>;
            margin-top: 1px;
            line-height: 1.15;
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
        <span>ฟอร์มใบรายงานผลการสอบทางการ (A4)</span>
        <span class="toolbar-code">เลขที่ <?= e($doc['doc_code']) ?></span>
    </div>
    <div class="toolbar-actions">
        <button type="button" class="tbtn tbtn-gold" onclick="window.print()">
            <?= svg_icon('print', 16) ?> สั่งพิมพ์ / บันทึกเป็น PDF
        </button>
        <a href="<?= e($verifyUrl) ?>" target="_blank" class="tbtn tbtn-ghost">
            <?= svg_icon('verified', 15) ?> ตรวจสอบความถูกต้อง
        </a>
        <?php if ($isStudentLoggedIn && !empty($snap['project_id'])): ?>
            <a href="report_print.php?project=<?= (int)$snap['project_id'] ?>" class="tbtn tbtn-ghost">
                <?= svg_icon('clock', 15) ?> อัปเดตเวลาพิมพ์ใหม่
            </a>
            <a href="student_dashboard.php?project=<?= (int)$snap['project_id'] ?>" class="tbtn tbtn-ghost">
                <?= svg_icon('arrow_left', 15) ?> กลับหน้าผลสอบ
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="sheet-stage">
    <article class="a4-sheet">
        <!-- แถบข้อมูลกำกับเอกสารด้านบน -->
        <div class="doc-meta-top">
            <div>
                <strong>แบบรายงานผลสัมฤทธิ์ทางการสอบ (ระบบสารสนเทศวัดผล)</strong>
            </div>
            <div class="doc-meta-right">
                <div>เลขที่เอกสาร: <strong><?= e($doc['doc_code']) ?></strong></div>
                <div>พิมพ์เมื่อ: <strong><?= e(format_thai_datetime_full((string)$doc['printed_at'])) ?></strong></div>
            </div>
        </div>

        <!-- หัวกระดาษทางการของสถานศึกษา -->
        <header class="official-header">
            <?php if ($hasLogo): ?>
                <img src="<?= e($logoPath) ?>" alt="ตราประจำสถานศึกษา" class="official-logo">
            <?php else: ?>
                <div class="official-logo-fallback"><?= svg_icon('school', 28) ?></div>
            <?php endif; ?>
            <h1 class="official-school"><?= e($schoolName) ?></h1>
            <div class="official-doc-title"><?= e($reportTitle) ?></div>
            <div class="official-project-line">
                การสอบ<?= e((string)($snap['project_name'] ?? '')) ?>
                ภาคเรียนที่ <?= e((string)($snap['semester'] ?? '')) ?>
                ปีการศึกษา <?= e((string)($snap['academic_year'] ?? '')) ?>
            </div>
        </header>

        <!-- กรอบข้อมูลผู้เข้าสอบ -->
        <table class="info-table">
            <tr>
                <td class="lbl">ชื่อ - นามสกุล</td>
                <td class="val"><?= e((string)$doc['student_name']) ?></td>
                <td class="lbl">รหัสนักเรียน</td>
                <td class="val"><?= e((string)$doc['student_id']) ?></td>
            </tr>
            <tr>
                <td class="lbl">ระดับชั้น / ห้อง</td>
                <td class="val"><?= e((string)$doc['student_level']) ?><?= $doc['student_room'] !== '' ? ' ห้อง ' . e((string)$doc['student_room']) : '' ?></td>
                <td class="lbl">จำนวนวิชาที่สอบ</td>
                <td class="val"><?= count($subjects) ?> รายวิชา</td>
            </tr>
            <tr>
                <td class="lbl">คะแนนรวมทั้งหมด</td>
                <td class="val"><?= format_score_num((float)($snap['sum_score'] ?? 0)) ?> / <?= (int)($snap['sum_max'] ?? 0) ?> คะแนน</td>
                <td class="lbl">ผลประเมินภาพรวม</td>
                <td class="val">ร้อยละ <?= number_format((float)($snap['overall_pct'] ?? 0), 1) ?> (<?= e((string)($snap['overall_eval'] ?? '-')) ?>)</td>
            </tr>
        </table>

        <!-- ตารางแสดงผลคะแนนสอบรายวิชา -->
        <table class="score-table">
            <thead>
                <tr>
                    <th style="width:5%;">ที่</th>
                    <th style="width:11%;">รหัสวิชา</th>
                    <th style="width:<?= $showClassAvg ? '26%' : '31%' ?>;">ชื่อรายวิชา</th>
                    <th style="width:17%;">ครูผู้สอน</th>
                    <th style="width:8%;">เต็ม</th>
                    <th style="width:8%;">ที่ได้</th>
                    <th style="width:8%;">ร้อยละ</th>
                    <?php if ($showClassAvg): ?>
                        <th style="width:8%;">เฉลี่ยชั้น</th>
                    <?php endif; ?>
                    <th style="width:<?= $showClassAvg ? '9%' : '12%' ?>;">ผลประเมิน</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($subjects as $idx => $sub): ?>
                    <tr>
                        <td class="tc"><?= $idx + 1 ?></td>
                        <td class="tc"><strong><?= e((string)$sub['subject_code']) ?></strong></td>
                        <td><?= e((string)$sub['subject_name']) ?></td>
                        <td><?= e((string)$sub['teacher_name']) ?></td>
                        <td class="tc"><?= (int)$sub['max_score'] > 0 ? (int)$sub['max_score'] : '-' ?></td>
                        <td class="tc"><strong><?= format_score_num((float)$sub['score']) ?></strong></td>
                        <td class="tc"><?= number_format((float)$sub['percent'], 1) ?>%</td>
                        <?php if ($showClassAvg): ?>
                            <td class="tc"><?= $sub['class_avg'] !== null ? number_format((float)$sub['class_avg'], 1) : '-' ?></td>
                        <?php endif; ?>
                        <td class="tc"><strong><?= e((string)$sub['eval_label']) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="tr">รวมคะแนนและค่าเฉลี่ยทั้งหมด (<?= count($subjects) ?> รายวิชา)</td>
                    <td class="tc"><?= (int)($snap['sum_max'] ?? 0) ?></td>
                    <td class="tc"><?= format_score_num((float)($snap['sum_score'] ?? 0)) ?></td>
                    <td class="tc"><?= number_format((float)($snap['overall_pct'] ?? 0), 1) ?>%</td>
                    <?php if ($showClassAvg): ?>
                        <td class="tc">-</td>
                    <?php endif; ?>
                    <td class="tc"><?= e((string)($snap['overall_eval'] ?? '-')) ?></td>
                </tr>
            </tfoot>
        </table>

        <?php if (!empty($s['portal_footer_note'])): ?>
            <p class="official-note">
                <strong>หมายเหตุ:</strong> <?= e($s['portal_footer_note']) ?>
            </p>
        <?php endif; ?>

        <!-- ช่องลงนามรับรองแบบทางการ -->
        <div class="signature-grid">
            <div class="sig-box">
                <div class="sig-line">ลงชื่อ ............................................................</div>
                <div class="sig-name">( <?= $signerName !== '' ? e($signerName) : '........................................................' ?> )</div>
                <div class="sig-role"><?= e($signerTitle) ?></div>
                <div class="sig-role">วันที่ <?= e(format_thai_date_only((string)$doc['printed_at'])) ?></div>
            </div>
            <div class="sig-box">
                <?php if ($directorName !== ''): ?>
                    <div class="sig-line">ลงชื่อ ............................................................</div>
                    <div class="sig-name">( <?= e($directorName) ?> )</div>
                    <div class="sig-role"><?= e($directorTitle) ?></div>
                    <div class="sig-role">วันที่ ............ / .................... / ............</div>
                <?php else: ?>
                    <div class="sig-line">ลงชื่อ ............................................................</div>
                    <div class="sig-name">( ........................................................ )</div>
                    <div class="sig-role">ผู้ปกครองนักเรียน (รับทราบผลการสอบ)</div>
                    <div class="sig-role">วันที่ ............ / .................... / ............</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- แถบรับรองเอกสารอิเล็กทรอนิกส์ขนาดกะทัดรัดมุมล่างขวา (สไตล์ e-Certificate) -->
        <footer class="verify-footer">
            <div class="verify-info-col">
                <div class="verify-heading">
                    <?= svg_icon('verified', 11) ?>
                    <span>เอกสารอิเล็กทรอนิกส์รับรองความถูกต้อง (Verified Electronic Report)</span>
                </div>
                <p class="verify-line">
                    <strong>เลขที่:</strong> <?= e((string)$doc['doc_code']) ?>
                    &nbsp;|&nbsp; <strong>SHA-256:</strong> <span class="verify-url-inline"><?= e($shortHash) ?></span>
                    &nbsp;|&nbsp; <strong>พิมพ์เมื่อ:</strong> <?= e(format_thai_datetime_full((string)$doc['printed_at'])) ?>
                </p>
                <p class="verify-line">
                    <strong>เครือข่ายที่สั่งพิมพ์:</strong> <?= e((string)$doc['printed_network']) ?> (IP: <?= e((string)$doc['printed_ip']) ?>)
                    &nbsp;|&nbsp; <strong>ระบบ/อุปกรณ์:</strong> <?= e((string)$doc['printed_host']) ?> · <?= e((string)$doc['printed_device']) ?>
                </p>
                <p class="verify-line">
                    <strong>ตรวจสอบเอกสารออนไลน์:</strong> <span class="verify-url-inline"><?= e($verifyUrl) ?></span>
                </p>
            </div>

            <div class="verify-qr-col">
                <?= $qrSvg ?>
                <div class="verify-qr-caption">สแกนตรวจสอบ</div>
            </div>
        </footer>
    </article>
</div>

</body>
</html>

