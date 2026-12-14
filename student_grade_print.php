<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pdo = db();
$s   = get_settings();

$isAdmin   = is_admin_logged_in();
$isStudent = is_student_logged_in();

if (!$isAdmin && !$isStudent) {
    redirect('student_login.php');
}

if ($isAdmin && !empty($_GET['student_id'])) {
    $reqSid = trim((string)$_GET['student_id']);
    $stStmt = $pdo->prepare('SELECT * FROM students WHERE student_id = :sid LIMIT 1');
    $stStmt->execute([':sid' => $reqSid]);
    $student = $stStmt->fetch();
    if (!$student) {
        http_response_code(404);
        exit('ไม่พบข้อมูลนักเรียน');
    }
} else {
    $student = require_student();
}

$studentId = (string)$student['student_id'];
$semester  = trim((string)($_GET['semester'] ?? ''));
$acadYear  = trim((string)($_GET['year'] ?? ''));

// ค้นหาภาคเรียนที่มีเกรดประกาศแล้วของนักเรียนคนนี้
$termStmt = $pdo->prepare('
    SELECT DISTINCT gs.semester, gs.academic_year
    FROM grade_records gr
    INNER JOIN grade_structures gs ON gs.id = gr.structure_id
    WHERE gr.student_id = :sid AND gs.is_published = 1
    ORDER BY gs.academic_year DESC, gs.semester DESC
');
$termStmt->execute([':sid' => $studentId]);
$terms = $termStmt->fetchAll();

if (($semester === '' || $acadYear === '') && !empty($terms)) {
    $semester = (string)$terms[0]['semester'];
    $acadYear = (string)$terms[0]['academic_year'];
} elseif ($semester === '' || $acadYear === '') {
    $def = current_academic_term();
    $semester = $def['semester'];
    $acadYear = $def['academic_year'];
}

// ดึงเกรดที่อนุมัติประกาศแล้วในภาคเรียนที่เลือก
$gradeStmt = $pdo->prepare('
    SELECT gs.subject_code, gs.subject_name, gs.credits, gs.teacher_name,
           gs.w_collect1, gs.w_midterm, gs.w_collect2, gs.w_final,
           gr.s_collect1, gr.s_midterm, gr.s_collect2, gr.s_final,
           gr.total_score, gr.grade_code, gr.special_status, gr.note
    FROM grade_records gr
    INNER JOIN grade_structures gs ON gs.id = gr.structure_id
    WHERE gr.student_id = :sid AND gs.is_published = 1
      AND gs.semester = :sem AND gs.academic_year = :yr
    ORDER BY gs.subject_code ASC
');
$gradeStmt->execute([':sid' => $studentId, ':sem' => $semester, ':yr' => $acadYear]);
$grades = $gradeStmt->fetchAll();

// คำนวณ GPA และหน่วยกิตรวม
$totalCredits    = 0.0;
$gpaCredits      = 0.0;
$weightedGrade   = 0.0;
$hasSpecialGrade = false;

foreach ($grades as $g) {
    $cr = max(0.0, (float)$g['credits']);
    $totalCredits += $cr;
    $gc = trim((string)$g['grade_code']);
    if (is_numeric($gc)) {
        $gpaCredits    += $cr;
        $weightedGrade += ((float)$gc * $cr);
    } else {
        $hasSpecialGrade = true;
    }
}
$gpa = $gpaCredits > 0 ? round($weightedGrade / $gpaCredits, 2) : null;

// สรุปสถิติเวลาเรียนรายวิชาของนักเรียน
$attStmt = $pdo->prepare('
    SELECT ar.subject_code,
           COALESCE(sb.subject_name, ar.subject_code) AS subject_name,
           COUNT(*) AS total_periods,
           SUM(CASE WHEN ar.status = \'present\' THEN 1 ELSE 0 END) AS cnt_present,
           SUM(CASE WHEN ar.status = \'late\' THEN 1 ELSE 0 END) AS cnt_late,
           SUM(CASE WHEN ar.status = \'leave\' THEN 1 ELSE 0 END) AS cnt_leave,
           SUM(CASE WHEN ar.status = \'absent\' THEN 1 ELSE 0 END) AS cnt_absent
    FROM attendance_records ar
    LEFT JOIN subjects sb ON sb.subject_code = ar.subject_code
    WHERE ar.student_id = :sid
    GROUP BY ar.subject_code
    ORDER BY ar.subject_code ASC
');
$attStmt->execute([':sid' => $studentId]);
$attSummary = $attStmt->fetchAll();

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
$docTitle      = 'ใบรายงานผลการเรียนและสถิติเวลาเรียนประจำภาคเรียน';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($docTitle) ?> — <?= e($student['student_name']) ?></title>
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
            padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;
        }
        .tbtn {
            display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 6px;
            font-family: inherit; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer;
            border: 1px solid rgba(255,255,255,0.25); background: rgba(255,255,255,0.12); color: #fff;
        }
        .tbtn-gold { background: <?= e($accent) ?>; color: #1A1200; border-color: <?= e($accent) ?>; }
        .stage { padding: 20px 14px 40px; overflow-x: auto; }
        .a4-sheet {
            width: 210mm; min-height: 280mm; margin: 0 auto; background: #fff; padding: 13mm 15mm;
            box-shadow: 0 12px 34px rgba(15,23,42,0.22); border: 1px solid #CBD5E1;
            display: flex; flex-direction: column;
            font-family: 'THSarabunScaled', 'TH SarabunPSK', 'TH Sarabun New', 'Sarabun', Tahoma, sans-serif;
            font-size: 10.5pt; line-height: 1.4;
        }
        .meta-top {
            display: flex; justify-content: flex-end; font-size: 8.8pt; color: #475569; margin-bottom: 4px;
        }
        .official-header {
            text-align: center; padding-bottom: 8px; margin-bottom: 12px;
            border-bottom: 2.5px solid <?= e($primary) ?>; position: relative;
        }
        .official-header::after {
            content: ''; position: absolute; left: 0; right: 0; bottom: -5px; height: 1.5px; background: <?= e($accent) ?>;
        }
        .official-logo { width: 58px; height: 58px; object-fit: contain; display: block; margin: 0 auto 4px; }
        .official-school { margin: 0; font-size: 15pt; font-weight: 700; color: <?= e($primary) ?>; line-height: 1.25; }
        .official-title { font-size: 12.5pt; font-weight: 700; color: #0F172A; margin-top: 4px; }
        .official-term { font-size: 10.5pt; font-weight: 600; color: #334155; }
        .info-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; font-size: 10pt; }
        .info-table td { border: 1px solid #94A3B8; padding: 4px 9px; }
        .info-table .lbl { background: #F1F5F9; font-weight: 700; color: #1E293B; width: 18%; }
        .sec-head { font-size: 11pt; font-weight: 700; color: <?= e($primary) ?>; margin: 10px 0 5px; }
        .doc-table { width: 100%; border-collapse: collapse; font-size: 9.8pt; margin-bottom: 12px; }
        .doc-table th, .doc-table td { border: 1px solid #334155; padding: 4px 6px; vertical-align: middle; }
        .doc-table thead th { background: #E8EEF7; color: #0F2347; font-weight: 700; text-align: center; }
        .doc-table tfoot td { background: #F8FAFC; font-weight: 700; }
        .tc { text-align: center; }
        .warn-txt { color: #B91C1C; font-weight: 700; }
        .ok-txt { color: #15803D; font-weight: 700; }
        .note-box {
            border: 1px solid #CBD5E1; background: #F8FAFC; padding: 7px 10px;
            font-size: 9.2pt; color: #334155; border-radius: 4px; margin-bottom: 14px;
        }
        .sig-grid {
            display: grid; grid-template-columns: 1fr 1fr; gap: 30px;
            margin-top: auto; padding-top: 20px; text-align: center; font-size: 10pt; line-height: 1.45;
        }
        .sig-line { margin-top: 26px; }
        @media print {
            body { background: #fff; }
            .print-toolbar { display: none !important; }
            .stage { padding: 0; display: block; }
            .a4-sheet { width: auto; min-height: auto; padding: 0; border: none; box-shadow: none; }
        }
    </style>
</head>
<body>

<div class="print-toolbar">
    <strong><?= e($docTitle) ?> — <?= e($student['student_name']) ?> (<?= e($semester) ?>/<?= e($acadYear) ?>)</strong>
    <div style="display:flex; gap:8px;">
        <button type="button" class="tbtn tbtn-gold" onclick="window.print()">สั่งพิมพ์ / บันทึก PDF</button>
        <a href="<?= $isStudent ? 'student_dashboard.php?view=grades' : 'admin/grade_approval.php' ?>" class="tbtn">กลับหน้าหลัก</a>
    </div>
</div>

<div class="stage">
    <div class="a4-sheet">
        <div class="meta-top">
            <span>พิมพ์เมื่อ: <?= e(format_thai_datetime($printedAt)) ?></span>
        </div>

        <header class="official-header">
            <?php if ($hasLogo): ?>
                <img src="<?= e($logoPath) ?>" alt="ตราประจำสถานศึกษา" class="official-logo">
            <?php endif; ?>
            <h1 class="official-school"><?= e($schoolName) ?></h1>
            <div class="official-title"><?= e($docTitle) ?></div>
            <div class="official-term">ภาคเรียนที่ <?= e($semester) ?> ปีการศึกษา <?= e($acadYear) ?></div>
        </header>

        <table class="info-table">
            <tr>
                <td class="lbl">ชื่อ - นามสกุล</td>
                <td><strong><?= e($student['student_name']) ?></strong></td>
                <td class="lbl">รหัสนักเรียน</td>
                <td><strong><?= e($student['student_id']) ?></strong></td>
            </tr>
            <tr>
                <td class="lbl">ระดับชั้น / ห้อง</td>
                <td><?= e($student['level']) ?><?= $student['room'] !== '' ? ' ห้อง ' . e($student['room']) : '' ?></td>
                <td class="lbl">เกรดเฉลี่ย (GPA)</td>
                <td>
                    <strong><?= $gpa !== null ? number_format($gpa, 2) : '-' ?></strong>
                    (หน่วยกิตรวม <?= rtrim(rtrim(number_format($totalCredits, 1), '0'), '.') ?>)
                </td>
            </tr>
        </table>

        <div class="sec-head">1. ผลการเรียนรายวิชาที่ฝ่ายวิชาการอนุมัติประกาศผล</div>
        <table class="doc-table">
            <thead>
                <tr>
                    <th style="width:9%;">ที่</th>
                    <th style="width:14%;">รหัสวิชา</th>
                    <th>ชื่อรายวิชา</th>
                    <th style="width:10%;">หน่วยกิต</th>
                    <th style="width:11%;">คะแนนเก็บ</th>
                    <th style="width:10%;">กลางภาค</th>
                    <th style="width:10%;">ปลายภาค</th>
                    <th style="width:10%;">รวม (100)</th>
                    <th style="width:10%;">เกรด</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($grades)): ?>
                    <tr><td colspan="9" class="tc" style="padding:18px; color:#64748B;">ยังไม่มีรายวิชาที่อนุมัติประกาศเกรดในภาคเรียนที่ <?= e($semester) ?>/<?= e($acadYear) ?></td></tr>
                <?php else: ?>
                    <?php foreach ($grades as $idx => $g): ?>
                        <?php $collectSum = (float)$g['s_collect1'] + (float)$g['s_collect2']; ?>
                        <tr>
                            <td class="tc"><?= $idx + 1 ?></td>
                            <td class="tc"><strong><?= e($g['subject_code']) ?></strong></td>
                            <td>
                                <?= e($g['subject_name']) ?>
                                <?php if (!empty($g['teacher_name'])): ?>
                                    <div style="font-size:8.8pt; color:#475569;">ผู้สอน: <?= e($g['teacher_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="tc"><?= rtrim(rtrim(number_format((float)$g['credits'], 1), '0'), '.') ?></td>
                            <td class="tc"><?= format_score_num($collectSum) ?></td>
                            <td class="tc"><?= format_score_num((float)$g['s_midterm']) ?></td>
                            <td class="tc"><?= format_score_num((float)$g['s_final']) ?></td>
                            <td class="tc"><strong><?= format_score_num((float)$g['total_score']) ?></strong></td>
                            <td class="tc"><strong class="<?= in_array($g['grade_code'], ['0', 'ร', 'มส.'], true) ? 'warn-txt' : '' ?>"><?= e($g['grade_code']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($grades)): ?>
            <tfoot>
                <tr>
                    <td colspan="3" style="text-align:right;">สรุปผลการเรียนประจำภาคเรียนที่ <?= e($semester) ?>/<?= e($acadYear) ?></td>
                    <td class="tc"><?= rtrim(rtrim(number_format($totalCredits, 1), '0'), '.') ?></td>
                    <td colspan="4" style="text-align:right;">เกรดเฉลี่ยประจำภาคเรียน (GPA) :</td>
                    <td class="tc"><?= $gpa !== null ? number_format($gpa, 2) : '-' ?></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>

        <?php if (!empty($attSummary)): ?>
            <div class="sec-head">2. สรุปสถิติเวลาเรียนและสิทธิ์เข้าสอบ (เกณฑ์ไม่น้อยกว่าร้อยละ 80)</div>
            <table class="doc-table">
                <thead>
                    <tr>
                        <th style="width:14%;">รหัสวิชา</th>
                        <th>ชื่อรายวิชา</th>
                        <th style="width:11%;">รวมคาบ</th>
                        <th style="width:9%;">มา</th>
                        <th style="width:9%;">สาย</th>
                        <th style="width:9%;">ลา</th>
                        <th style="width:9%;">ขาด</th>
                        <th style="width:12%;">ร้อยละ (%)</th>
                        <th style="width:15%;">สิทธิ์เข้าสอบ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attSummary as $at): ?>
                        <?php
                        $tot = (int)$at['total_periods'];
                        $pr  = (int)$at['cnt_present'];
                        $lt  = (int)$at['cnt_late'];
                        $lv  = (int)$at['cnt_leave'];
                        $ab  = (int)$at['cnt_absent'];
                        $pct = $tot > 0 ? round((($pr + $lt) / $tot) * 100, 1) : 100.0;
                        $isRisk = ($tot > 0 && $pct < 80.0);
                        ?>
                        <tr>
                            <td class="tc"><strong><?= e($at['subject_code']) ?></strong></td>
                            <td><?= e($at['subject_name']) ?></td>
                            <td class="tc"><?= $tot ?></td>
                            <td class="tc"><?= $pr ?></td>
                            <td class="tc"><?= $lt ?></td>
                            <td class="tc"><?= $lv ?></td>
                            <td class="tc"><?= $ab ?></td>
                            <td class="tc"><strong><?= number_format($pct, 1) ?>%</strong></td>
                            <td class="tc"><span class="<?= $isRisk ? 'warn-txt' : 'ok-txt' ?>"><?= $isRisk ? 'เสี่ยง มส. (<80%)' : 'มีสิทธิ์สอบ' ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="note-box">
            <strong>หมายเหตุเกณฑ์การตัดสินผลการเรียน:</strong>
            4 (80–100), 3.5 (75–79), 3 (70–74), 2.5 (65–69), 2 (60–64), 1.5 (55–59), 1 (50–54), 0 (0–49)
            <?php if ($hasSpecialGrade): ?>
                · รายวิชาที่ได้ผลการเรียน <strong>ร</strong> หรือ <strong>มส.</strong> จะยังไม่นำหน่วยกิตมารวมคำนวณ GPA จนกว่าจะดำเนินการแก้ไขเรียบร้อยแล้ว
            <?php endif; ?>
        </div>

        <div class="sig-grid">
            <div>
                <div class="sig-line">ลงชื่อ ....................................................................</div>
                <div>( <?= $signerName !== '' ? e($signerName) : '....................................................................' ?> )</div>
                <div><?= e($signerTitle) ?></div>
            </div>
            <div>
                <div class="sig-line">ลงชื่อ ....................................................................</div>
                <div>( <?= $directorName !== '' ? e($directorName) : '....................................................................' ?> )</div>
                <div><?= e($directorTitle) ?></div>
            </div>
        </div>
    </div>
</div>

</body>
</html>

