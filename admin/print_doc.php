<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo = db();
$s   = get_settings();

$type      = trim((string)($_GET['type'] ?? 'project_summary'));
$projectId = isset($_GET['project']) ? (int)$_GET['project'] : 0;
$esId      = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$level     = trim((string)($_GET['level'] ?? ''));
$room      = trim((string)($_GET['room'] ?? ''));
$mode      = trim((string)($_GET['mode'] ?? 'roster'));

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
$admin         = current_admin();

// โหลดโครงการสอบ (ถ้ามี)
$project = null;
if ($projectId > 0) {
    $ps = $pdo->prepare('SELECT * FROM exam_projects WHERE id = :id LIMIT 1');
    $ps->execute([':id' => $projectId]);
    $project = $ps->fetch() ?: null;
}

$isLandscape = ($type === 'student_roster' && ($mode === 'score_10' || $mode === 'check_15'));
$pageTitle   = 'เอกสารรายงานทางการ (A4)';

if ($type === 'project_summary') $pageTitle = 'รายงานสรุปผลการสอบภาพรวมโครงการ';
elseif ($type === 'subject_scores') $pageTitle = 'แบบรายงานสรุปผลคะแนนรายวิชา';
elseif ($type === 'student_roster') $pageTitle = 'บัญชีรายชื่อนักเรียน / ใบเช็คชื่อ';
elseif ($type === 'teacher_roster') $pageTitle = 'บัญชีรายชื่อครูผู้สอน / ใบรับ-ส่งข้อสอบ';
elseif ($type === 'room_door_sign') $pageTitle = 'ป้ายติดหน้าห้องสอบ';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e($schoolName) ?></title>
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
            text-align: center; padding-bottom: 9px; margin-bottom: 12px;
            border-bottom: 2.5px solid <?= e($primary) ?>; position: relative;
        }
        .official-header::after {
            content: ''; position: absolute; left: 0; right: 0; bottom: -5px; height: 1.5px; background: <?= e($accent) ?>;
        }
        .official-logo { width: 62px; height: 62px; object-fit: contain; display: block; margin: 0 auto 4px; }
        .official-school { margin: 0; font-size: 15.5pt; font-weight: 700; color: <?= e($primary) ?>; line-height: 1.25; }
        .official-doc-title { margin: 3px 0 1px; font-size: 12.5pt; font-weight: 700; color: #0F172A; }
        .official-sub { font-size: 10.8pt; font-weight: 700; color: #1E293B; }
        .info-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10pt; }
        .info-table td { border: 1px solid #94A3B8; padding: 4px 8px; }
        .info-table .lbl { background: #F1F5F9; font-weight: 700; width: 20%; color: #334155; }
        .info-table .val { width: 30%; font-weight: 700; color: #0F172A; }
        .doc-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9.8pt; margin-bottom: 12px; }
        .doc-table thead { display: table-header-group; }
        .doc-table tr { page-break-inside: avoid; }
        .doc-table th, .doc-table td { border: 1px solid #334155; padding: 4px 5px; vertical-align: middle; word-wrap: break-word; }
        .doc-table thead th { background: #E8EEF7; color: #0F2347; text-align: center; font-weight: 700; line-height: 1.25; }
        .doc-table tbody tr:nth-child(even) td { background: #FAFBFD; }
        .doc-table tfoot td { background: #EEF2F7; font-weight: 700; border-top: 2px solid #1E293B; }
        .tc { text-align: center; }
        .tr { text-align: right; }
        .sig-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 28px; margin-top: 18px; page-break-inside: avoid; text-align: center; font-size: 10pt; line-height: 1.45; }
        .audit-foot { margin-top: auto; padding-top: 7px; border-top: 1px solid #CBD5E1; font-size: 8pt; color: #475569; display: flex; justify-content: space-between; }
        .door-banner {
            border: 3px solid <?= e($primary) ?>; border-radius: 10px; padding: 16px 20px; text-align: center;
            margin: 10px 0 16px; background: #F8FAFC;
        }
        .door-room-big { font-size: 28pt; font-weight: 700; color: <?= e($primary) ?>; line-height: 1.15; margin: 4px 0; }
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
    <div><strong><?= e($pageTitle) ?></strong> — <?= e($schoolName) ?></div>
    <div style="display:flex; gap:8px;">
        <button type="button" class="tbtn tbtn-gold" onclick="window.print()"><?= svg_icon('print', 15) ?> สั่งพิมพ์ / บันทึก PDF (A4)</button>
        <a href="reports.php<?= $projectId > 0 ? '?project=' . $projectId : '' ?>" class="tbtn">กลับศูนย์พิมพ์รายงาน</a>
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

            <?php if ($type === 'project_summary' && $project): ?>
                <div class="official-doc-title">รายงานสรุปผลการสอบวัดผลสัมฤทธิ์ทางการเรียนภาพรวมโครงการ</div>
                <div class="official-sub"><?= e($project['project_name']) ?> ภาคเรียนที่ <?= e($project['semester']) ?> ปีการศึกษา <?= e($project['academic_year']) ?></div>
            <?php elseif ($type === 'subject_scores'): ?>
                <div class="official-doc-title">แบบรายงานสรุปผลคะแนนการสอบวัดผลสัมฤทธิ์ทางการเรียนรายวิชา</div>
            <?php elseif ($type === 'student_roster'): ?>
                <?php
                $rosterTitles = [
                    'exam_sign' => 'ใบลงลายมือชื่อผู้เข้าสอบ',
                    'roster'    => 'บัญชีรายชื่อนักเรียน',
                    'score_5'   => 'แบบบันทึกคะแนนเก็บ / คะแนนสอบ (5 ช่อง)',
                    'score_10'  => 'แบบบันทึกคะแนนเก็บ / คะแนนสอบ (10 ช่อง)',
                    'check_15'  => 'แบบบันทึกเวลาเรียน / เช็คชื่อนักเรียน (15 ช่อง)',
                ];
                ?>
                <div class="official-doc-title"><?= e($rosterTitles[$mode] ?? 'บัญชีรายชื่อนักเรียน') ?></div>
                <div class="official-sub">
                    ระดับชั้น <?= $level !== '' ? e($level) : 'ทุกระดับชั้น' ?><?= $room !== '' ? (' ห้อง ' . e($room)) : ' (ทุกห้อง)' ?>
                    <?= $project ? (' · ' . e($project['project_name']) . ' (' . e($project['semester']) . '/' . e($project['academic_year']) . ')') : '' ?>
                </div>
            <?php elseif ($type === 'teacher_roster'): ?>
                <div class="official-doc-title"><?= $mode === 'handover' ? 'ใบลงนามรับ-ส่งต้นฉบับข้อสอบและกระดาษคำตอบ OMR' : 'บัญชีรายชื่อครูผู้สอนและภาระงานจัดสอบ' ?></div>
                <?php if ($project): ?>
                    <div class="official-sub"><?= e($project['project_name']) ?> ภาคเรียนที่ <?= e($project['semester']) ?> ปีการศึกษา <?= e($project['academic_year']) ?></div>
                <?php endif; ?>
            <?php elseif ($type === 'room_door_sign' && $project): ?>
                <div class="official-doc-title">ประกาศห้องสอบและรายชื่อผู้มีสิทธิ์สอบ</div>
                <div class="official-sub"><?= e($project['project_name']) ?> ภาคเรียนที่ <?= e($project['semester']) ?> ปีการศึกษา <?= e($project['academic_year']) ?></div>
            <?php endif; ?>
        </header>

        <?php
        // =========================================================================
        // 1. PROJECT SUMMARY REPORT (ภาพรวมโครงการสอบ)
        // =========================================================================
        if ($type === 'project_summary' && $project):
            $esStmt = $pdo->prepare('SELECT * FROM exam_subjects WHERE portal_project_id = :pid ORDER BY class_level ASC, subject_code ASC');
            $esStmt->execute([':pid' => $projectId]);
            $subjects = $esStmt->fetchAll();

            $sumRows = [];
            $totTestedAll = 0;
            $totPassAll   = 0;
            foreach ($subjects as $sub) {
                $sc = (string)$sub['subject_code'];
                $lv = (string)$sub['class_level'];
                $mx = max(1, (int)$sub['total_questions'] ?: 50);

                $cntAllStmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE (:lv = '' OR level = :lv2)");
                $cntAllStmt->execute([':lv' => $lv, ':lv2' => $lv]);
                $stuTotal = (int)$cntAllStmt->fetchColumn();

                $resStmt = $pdo->prepare('SELECT score FROM exam_results WHERE portal_project_id = :pid AND subject_code = :sc');
                $resStmt->execute([':pid' => $projectId, ':sc' => $sc]);
                $scores = array_map('floatval', $resStmt->fetchAll(PDO::FETCH_COLUMN));
                $n = count($scores);
                $avg = $n > 0 ? array_sum($scores) / $n : 0.0;
                $sd  = 0.0;
                $pass = 0;
                if ($n > 0) {
                    $sq = 0.0;
                    foreach ($scores as $v) {
                        $sq += ($v - $avg) * ($v - $avg);
                        if (($v / $mx) * 100 >= 50.0) $pass++;
                    }
                    $sd = $n > 1 ? sqrt($sq / $n) : 0.0;
                }
                $totTestedAll += $n;
                $totPassAll   += $pass;
                $sumRows[] = [
                    'code' => $sc, 'name' => (string)$sub['subject_name'], 'level' => $lv,
                    'teacher' => (string)($sub['teacher_name'] ?: '-'), 'max' => $mx,
                    'total' => $stuTotal, 'tested' => $n, 'absent' => max(0, $stuTotal - $n),
                    'high' => $n > 0 ? max($scores) : null, 'low' => $n > 0 ? min($scores) : null,
                    'avg' => $n > 0 ? $avg : null, 'sd' => $n > 0 ? $sd : null,
                    'pass_pct' => $n > 0 ? round(($pass / $n) * 100, 1) : null,
                ];
            }
        ?>
            <table class="doc-table">
                <thead>
                    <tr>
                        <th style="width:5%;">ที่</th>
                        <th style="width:10%;">รหัสวิชา</th>
                        <th style="width:22%;">ชื่อรายวิชา</th>
                        <th style="width:7%;">ชั้น</th>
                        <th style="width:15%;">ครูผู้สอน</th>
                        <th style="width:7%;">เต็ม</th>
                        <th style="width:9%;">เข้าสอบ</th>
                        <th style="width:8%;">สูงสุด/ต่ำ</th>
                        <th style="width:9%;">เฉลี่ย (S.D.)</th>
                        <th style="width:8%;">ผ่าน ≥50%</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sumRows)): ?>
                        <tr><td colspan="10" class="tc" style="padding:18px; color:#64748B;">ยังไม่มีรายวิชาในโครงการสอบนี้</td></tr>
                    <?php else: ?>
                        <?php foreach ($sumRows as $i => $sr): ?>
                            <tr>
                                <td class="tc"><?= $i + 1 ?></td>
                                <td class="tc"><strong><?= e($sr['code']) ?></strong></td>
                                <td><?= e($sr['name']) ?></td>
                                <td class="tc"><?= e($sr['level']) ?></td>
                                <td><?= e($sr['teacher']) ?></td>
                                <td class="tc"><?= $sr['max'] ?></td>
                                <td class="tc"><?= $sr['tested'] ?>/<?= $sr['total'] ?></td>
                                <td class="tc"><?= $sr['high'] !== null ? (format_score_num($sr['high']) . '/' . format_score_num($sr['low'])) : '-' ?></td>
                                <td class="tc"><?= $sr['avg'] !== null ? (number_format($sr['avg'], 2) . ' (' . number_format($sr['sd'], 2) . ')') : '-' ?></td>
                                <td class="tc"><strong><?= $sr['pass_pct'] !== null ? number_format($sr['pass_pct'], 1) . '%' : '-' ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="6" class="tr">รวมทั้งหมด <?= count($sumRows) ?> รายวิชา</td>
                        <td class="tc"><?= $totTestedAll ?> คน</td>
                        <td colspan="2" class="tr">อัตราผ่านเกณฑ์รวมทุกวิชา</td>
                        <td class="tc"><?= $totTestedAll > 0 ? number_format(($totPassAll / $totTestedAll) * 100, 1) . '%' : '-' ?></td>
                    </tr>
                </tfoot>
            </table>

        <?php
        // =========================================================================
        // 2. SUBJECT SCORES REPORT (ฝ่ายวิชาการพิมพ์รายงานผลคะแนนรายวิชา)
        // =========================================================================
        elseif ($type === 'subject_scores' && $esId > 0):
            $sStmt = $pdo->prepare('
                SELECT es.*, ep.project_name, ep.semester, ep.academic_year
                FROM exam_subjects es
                INNER JOIN exam_projects ep ON ep.id = es.portal_project_id
                WHERE es.id = :id LIMIT 1
            ');
            $sStmt->execute([':id' => $esId]);
            $sub = $sStmt->fetch();
            if (!$sub) {
                echo '<p class="tc">ไม่พบรายวิชาที่เลือก</p>';
            } else {
                $pid = (int)$sub['portal_project_id'];
                $sc  = (string)$sub['subject_code'];
                $lv  = (string)$sub['class_level'];
                $mx  = max(1, (int)$sub['total_questions'] ?: 50);

                $qSql = "SELECT st.student_id, st.student_name, st.level, st.room, er.score
                         FROM students st
                         LEFT JOIN exam_results er ON er.portal_project_id = :pid AND er.subject_code = :sc AND er.student_id = st.student_id
                         WHERE (:lv = '' OR st.level = :lv2)";
                $qp = [':pid' => $pid, ':sc' => $sc, ':lv' => $lv, ':lv2' => $lv];
                if ($room !== '') { $qSql .= ' AND st.room = :rm'; $qp[':rm'] = $room; }
                $qSql .= ' ORDER BY CAST(st.room AS INTEGER), st.room, st.student_id ASC';
                $rStmt = $pdo->prepare($qSql);
                $rStmt->execute($qp);
                $stuRows = $rStmt->fetchAll();

                $scores = []; $pass = 0;
                foreach ($stuRows as $r) {
                    if ($r['score'] !== null) {
                        $v = (float)$r['score'];
                        $scores[] = $v;
                        if (($v / $mx) * 100 >= 50.0) $pass++;
                    }
                }
                $tested = count($scores);
                $avg = $tested > 0 ? array_sum($scores) / $tested : 0.0;
                $sd = 0.0;
                if ($tested > 1) {
                    $sq = 0.0;
                    foreach ($scores as $v) $sq += ($v - $avg) * ($v - $avg);
                    $sd = sqrt($sq / $tested);
                }
        ?>
            <table class="info-table">
                <tr>
                    <td class="lbl">โครงการสอบ</td>
                    <td class="val"><?= e($sub['project_name']) ?> (<?= e($sub['semester']) ?>/<?= e($sub['academic_year']) ?>)</td>
                    <td class="lbl">ระดับชั้น / ห้อง</td>
                    <td class="val"><?= e($lv) ?><?= $room !== '' ? ' ห้อง ' . e($room) : ' (ทุกห้อง)' ?></td>
                </tr>
                <tr>
                    <td class="lbl">รายวิชา</td>
                    <td class="val"><?= e($sc) ?> <?= e($sub['subject_name']) ?></td>
                    <td class="lbl">ครูผู้สอน / คะแนนเต็ม</td>
                    <td class="val"><?= e($sub['teacher_name'] ?: '-') ?> · เต็ม <?= $mx ?> คะแนน</td>
                </tr>
                <tr>
                    <td class="lbl">เข้าสอบ / ขาดสอบ</td>
                    <td class="val"><?= $tested ?> / <?= count($stuRows) - $tested ?> คน (รวม <?= count($stuRows) ?> คน)</td>
                    <td class="lbl">เฉลี่ย / S.D. / ผ่านเกณฑ์</td>
                    <td class="val"><?= $tested > 0 ? (number_format($avg, 2) . ' / ' . number_format($sd, 2) . ' / ' . number_format(($pass / $tested) * 100, 1) . '%') : '-' ?></td>
                </tr>
            </table>

            <table class="doc-table">
                <thead>
                    <tr>
                        <th style="width:6%;">ที่</th>
                        <th style="width:14%;">รหัสนักเรียน</th>
                        <th style="width:34%;">ชื่อ - นามสกุล</th>
                        <th style="width:10%;">ชั้น/ห้อง</th>
                        <th style="width:11%;">คะแนน (<?= $mx ?>)</th>
                        <th style="width:10%;">ร้อยละ</th>
                        <th style="width:15%;">ผลการประเมิน</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($stuRows as $i => $r): ?>
                        <?php
                        $has = $r['score'] !== null;
                        $v   = $has ? (float)$r['score'] : 0.0;
                        $pct = $has ? round(($v / $mx) * 100, 1) : 0.0;
                        ?>
                        <tr>
                            <td class="tc"><?= $i + 1 ?></td>
                            <td class="tc"><strong><?= e($r['student_id']) ?></strong></td>
                            <td><?= e($r['student_name']) ?></td>
                            <td class="tc"><?= e($r['level']) ?><?= $r['room'] !== '' ? '/' . e($r['room']) : '' ?></td>
                            <td class="tc"><?= $has ? '<strong>' . format_score_num($v) . '</strong>' : '-' ?></td>
                            <td class="tc"><?= $has ? number_format($pct, 1) . '%' : '-' ?></td>
                            <td class="tc"><?= $has ? '<strong>' . e(score_evaluation($pct)['label']) . '</strong>' : 'ขาดสอบ' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php
            }

        // =========================================================================
        // 3. STUDENT ROSTER / EXAM SIGN-IN / BLANK SCORE / CHECKLIST
        // =========================================================================
        elseif ($type === 'student_roster'):
            $qSql = "SELECT student_id, student_name, level, room FROM students WHERE 1=1";
            $qp = [];
            if ($level !== '') { $qSql .= ' AND level = :lv'; $qp[':lv'] = $level; }
            if ($room !== '')  { $qSql .= ' AND room = :rm';  $qp[':rm'] = $room; }
            $qSql .= ' ORDER BY level ASC, CAST(room AS INTEGER), room, student_id ASC';
            $rStmt = $pdo->prepare($qSql);
            $rStmt->execute($qp);
            $students = $rStmt->fetchAll();
            $blankCols = ($mode === 'score_10') ? 10 : (($mode === 'score_5') ? 5 : (($mode === 'check_15') ? 15 : 0));
        ?>
            <?php if ($mode === 'exam_sign'): ?>
                <table class="info-table">
                    <tr>
                        <td class="lbl">รายวิชาที่สอบ</td><td class="val">........................................................</td>
                        <td class="lbl">วันที่ / เวลาสอบ</td><td class="val">........................................................</td>
                    </tr>
                    <tr>
                        <td class="lbl">ห้องสอบ</td><td class="val">........................................................</td>
                        <td class="lbl">จำนวนผู้มีสิทธิ์สอบ</td><td class="val"><?= count($students) ?> คน (เข้าสอบ ...... ขาดสอบ ......)</td>
                    </tr>
                </table>
            <?php endif; ?>

            <table class="doc-table">
                <thead>
                    <tr>
                        <th style="width:<?= $blankCols >= 10 ? '4%' : '6%' ?>;">ที่</th>
                        <th style="width:<?= $blankCols >= 10 ? '9%' : '13%' ?>;">รหัส</th>
                        <th style="width:<?= $blankCols >= 10 ? '24%' : ($blankCols === 5 ? '30%' : '35%') ?>;">ชื่อ - นามสกุล</th>
                        <?php if ($blankCols === 0): ?>
                            <th style="width:10%;">ชั้น/ห้อง</th>
                        <?php endif; ?>
                        <?php if ($mode === 'exam_sign'): ?>
                            <th style="width:10%;">ชุดข้อสอบ</th>
                            <th style="width:16%;">ลายมือชื่อผู้เข้าสอบ</th>
                            <th style="width:10%;">หมายเหตุ</th>
                        <?php elseif ($blankCols > 0): ?>
                            <?php for ($c = 1; $c <= $blankCols; $c++): ?>
                                <th><?= $c ?></th>
                            <?php endfor; ?>
                            <th style="width:<?= $blankCols >= 10 ? '6%' : '9%' ?>;">รวม</th>
                        <?php else: ?>
                            <th style="width:36%;">หมายเหตุ</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr><td colspan="<?= $blankCols > 0 ? ($blankCols + 4) : ($mode === 'exam_sign' ? 7 : 5) ?>" class="tc" style="padding:18px; color:#64748B;">ไม่พบรายชื่อนักเรียนตามเงื่อนไขที่เลือก</td></tr>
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

        <?php
        // =========================================================================
        // 4. TEACHER ROSTER & EXAM HANDOVER SHEET
        // =========================================================================
        elseif ($type === 'teacher_roster'):
            $teachers = $pdo->query("SELECT teacher_code, first_name, last_name, is_active FROM teachers ORDER BY teacher_code ASC")->fetchAll();
            $assignMap = [];
            if ($projectId > 0) {
                $aStmt = $pdo->prepare('SELECT teacher_code, teacher_name, subject_code, subject_name, class_level, total_questions FROM exam_subjects WHERE portal_project_id = :pid ORDER BY class_level, subject_code');
                $aStmt->execute([':pid' => $projectId]);
                foreach ($aStmt->fetchAll() as $ar) {
                    $tc = (string)$ar['teacher_code'];
                    $assignMap[$tc][] = $ar['subject_code'] . ' ' . $ar['subject_name'] . ' (' . $ar['class_level'] . ')';
                }
            }
        ?>
            <table class="doc-table">
                <thead>
                    <tr>
                        <th style="width:6%;">ที่</th>
                        <th style="width:12%;">รหัสครู</th>
                        <th style="width:24%;">ชื่อ - นามสกุล</th>
                        <th style="width:<?= $mode === 'handover' ? '30%' : '44%' ?>;">รายวิชาที่รับผิดชอบในโครงการ</th>
                        <?php if ($mode === 'handover'): ?>
                            <th style="width:14%;">ลงชื่อรับซอง</th>
                            <th style="width:14%;">ลงชื่อส่งคืน</th>
                        <?php else: ?>
                            <th style="width:14%;">สถานะ / หมายเหตุ</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($teachers)): ?>
                        <tr><td colspan="<?= $mode === 'handover' ? 6 : 5 ?>" class="tc" style="padding:18px; color:#64748B;">ยังไม่มีข้อมูลครูผู้สอนในระบบ</td></tr>
                    <?php else: ?>
                        <?php foreach ($teachers as $i => $t): ?>
                            <?php
                            $tc = (string)$t['teacher_code'];
                            $full = trim((string)$t['first_name'] . ' ' . (string)$t['last_name']);
                            $list = $assignMap[$tc] ?? [];
                            ?>
                            <tr>
                                <td class="tc"><?= $i + 1 ?></td>
                                <td class="tc"><strong><?= e($tc) ?></strong></td>
                                <td><?= e($full) ?></td>
                                <td><?= !empty($list) ? e(implode(', ', $list)) : '<span style="color:#94A3B8;">-</span>' ?></td>
                                <?php if ($mode === 'handover'): ?>
                                    <td></td><td></td>
                                <?php else: ?>
                                    <td class="tc"><?= (int)$t['is_active'] === 1 ? 'ใช้งานปกติ' : 'ระงับสิทธิ์' ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

        <?php
        // =========================================================================
        // 5. EXAM ROOM DOOR SIGN (ป้ายติดหน้าห้องสอบ A4)
        // =========================================================================
        elseif ($type === 'room_door_sign' && $project):
            $roomLabel = trim((string)($_GET['exam_room_label'] ?? 'ห้องสอบที่ 1'));
            if ($roomLabel === '') $roomLabel = 'ห้องสอบที่ 1';

            $qSql = "SELECT student_id, student_name, level, room FROM students WHERE 1=1";
            $qp = [];
            if ($level !== '') { $qSql .= ' AND level = :lv'; $qp[':lv'] = $level; }
            if ($room !== '')  { $qSql .= ' AND room = :rm';  $qp[':rm'] = $room; }
            $qSql .= ' ORDER BY student_id ASC';
            $rStmt = $pdo->prepare($qSql);
            $rStmt->execute($qp);
            $roomStudents = $rStmt->fetchAll();

            $firstId = !empty($roomStudents) ? (string)$roomStudents[0]['student_id'] : '-';
            $lastId  = !empty($roomStudents) ? (string)$roomStudents[count($roomStudents) - 1]['student_id'] : '-';

            $scStmt = $pdo->prepare("SELECT * FROM exam_schedules WHERE portal_project_id = :pid AND (:lv = '' OR class_level = :lv2 OR class_level = '') ORDER BY exam_date ASC, start_time ASC");
            $scStmt->execute([':pid' => $projectId, ':lv' => $level, ':lv2' => $level]);
            $doorSched = $scStmt->fetchAll();
        ?>
            <div class="door-banner">
                <div style="font-size:12.5pt; font-weight:700; color:#475569;">สถานที่สอบประจำห้อง</div>
                <div class="door-room-big"><?= e($roomLabel) ?></div>
                <div style="font-size:14.5pt; font-weight:700; color:#0F172A; margin-top:4px;">
                    ระดับชั้น <?= $level !== '' ? e($level) : 'ทุกระดับชั้น' ?><?= $room !== '' ? (' ห้อง ' . e($room)) : '' ?>
                </div>
                <div style="font-size:12pt; margin-top:6px; color:#334155;">
                    จำนวนผู้มีสิทธิ์สอบ <strong><?= count($roomStudents) ?> คน</strong>
                    · รหัสนักเรียนตั้งแต่ <strong><?= e($firstId) ?></strong> ถึง <strong><?= e($lastId) ?></strong>
                </div>
            </div>

            <?php if (!empty($doorSched)): ?>
                <h3 style="margin:6px 0 8px; font-size:11.5pt; color:<?= e($primary) ?>;">กำหนดการสอบประจำห้องสอบนี้</h3>
                <table class="doc-table">
                    <thead>
                        <tr>
                            <th style="width:26%;">วัน / เดือน / ปี</th>
                            <th style="width:18%;">เวลาสอบ</th>
                            <th style="width:36%;">รายวิชา</th>
                            <th style="width:20%;">หมายเหตุ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($doorSched as $ds): ?>
                            <tr>
                                <td class="tc"><?= e(format_thai_date_only($ds['exam_date'])) ?></td>
                                <td class="tc"><strong><?= e($ds['start_time']) ?> – <?= e($ds['end_time']) ?> น.</strong></td>
                                <td><strong><?= e($ds['subject_code'] !== '' ? ($ds['subject_code'] . ' ') : '') ?><?= e($ds['subject_name']) ?></strong></td>
                                <td class="tc"><?= e($ds['note'] ?: '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <div style="border:1.5px dashed <?= e($primary) ?>; border-radius:8px; padding:12px 16px; margin-top:10px; font-size:10.5pt; background:#FFFDF5;">
                <strong style="color:<?= e($primary) ?>;">ระเบียบการเข้าห้องสอบ:</strong>
                1) ห้ามนำโทรศัพท์มือถือ นาฬิกาอัจฉริยะ หรือเอกสารใดๆ เข้าห้องสอบ &nbsp;
                2) เตรียมดินสอดำ 2B ยางลบ และปากกาให้พร้อม &nbsp;
                3) เข้าห้องสอบก่อนเวลาเริ่มสอบอย่างน้อย 15 นาที
            </div>
        <?php endif; ?>

        <?php if ($type !== 'room_door_sign'): ?>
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
        <?php endif; ?>

        <footer class="audit-foot">
            <span><?= e($schoolName) ?> · พิมพ์โดย <?= e($admin['full_name'] ?? 'ฝ่ายวิชาการ') ?></span>
            <span>พิมพ์เมื่อ <?= e(format_thai_datetime_full($printedAt)) ?></span>
        </footer>
    </article>
</div>
</body>
</html>

