<?php
/**
 * แบบรายงานสรุปการเช็คชื่อเข้าแถว / โฮมรูมประจำห้องที่ปรึกษา (A4)
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$isAdmin   = is_admin_logged_in();
$isTeacher = is_teacher_logged_in();
if (!$isAdmin && !$isTeacher) {
    require_teacher('../');
}

$teacher  = current_teacher();
$pdo      = db();
$s        = get_settings();
$defTerm  = current_academic_term();
$semester = trim((string)($_GET['semester'] ?? $defTerm['semester'])) ?: $defTerm['semester'];
$acadYear = trim((string)($_GET['year'] ?? $defTerm['academic_year'])) ?: $defTerm['academic_year'];
$level    = trim((string)($_GET['level'] ?? ''));
$room     = trim((string)($_GET['room'] ?? ''));

if ($level === '' && $isTeacher && $teacher) {
    $hrs = get_teacher_homeroom_classes((string)$teacher['teacher_code']);
    if (!empty($hrs)) {
        $level    = (string)$hrs[0]['class_level'];
        $room     = (string)$hrs[0]['room'];
        $semester = (string)$hrs[0]['semester'];
        $acadYear = (string)$hrs[0]['academic_year'];
    }
}
if ($level === '') {
    exit('กรุณาระบุระดับชั้นและห้องเรียน');
}
if (!$isAdmin) {
    $tCode = $teacher ? (string)$teacher['teacher_code'] : '';
    if (!is_teacher_homeroom_for($tCode, $level, $room)) {
        http_response_code(403);
        exit('ไม่มีสิทธิ์เข้าถึงรายงานของห้องเรียนนี้');
    }
}

$stuSql = 'SELECT student_id, student_name, level, room FROM students WHERE level = :lv';
$stuPar = [':lv' => $level];
if ($room !== '') {
    $stuSql .= ' AND room = :rm';
    $stuPar[':rm'] = $room;
}
$stuSql .= ' ORDER BY CAST(room AS INTEGER), room, student_id ASC';
$stStmt = $pdo->prepare($stuSql);
$stStmt->execute($stuPar);
$students = $stStmt->fetchAll();

$advStmt = $pdo->prepare('
    SELECT teacher_code, teacher_name, advisor_role
    FROM homeroom_advisors
    WHERE semester = :s AND academic_year = :y AND class_level = :lv AND (room = :rm OR room = \'\')
    ORDER BY CASE WHEN advisor_role LIKE \'%หลัก%\' THEN 1 ELSE 2 END, id ASC
');
$advStmt->execute([':s' => $semester, ':y' => $acadYear, ':lv' => $level, ':rm' => $room]);
$advisors = $advStmt->fetchAll();

$advisorList = [];
$advisorNames = [];
foreach ($advisors as $ad) {
    $nm = trim((string)$ad['teacher_name']);
    if ($nm !== '') {
        $advisorNames[] = $nm;
        $advisorList[]  = ['name' => $nm, 'role' => trim((string)($ad['advisor_role'] ?? '')) ?: 'ครูที่ปรึกษาประจำชั้น'];
    }
}

$stuIds  = array_map(fn($r) => (string)$r['student_id'], $students);
$careSum = get_homeroom_care_summary($stuIds, $semester, $acadYear);

$sessCntStmt = $pdo->prepare("
    SELECT COUNT(DISTINCT attend_date || '|' || session_type)
    FROM homeroom_attendance
    WHERE class_level = :lv AND room = :rm AND semester = :s AND academic_year = :y
");
$sessCntStmt->execute([':lv' => $level, ':rm' => $room, ':s' => $semester, ':y' => $acadYear]);
$totalSessions = (int)$sessCntStmt->fetchColumn();

$logoPath      = trim((string)($s['school_logo'] ?? ''));
$hasLogo       = ($logoPath !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath)));
$signerName    = trim((string)($s['report_signer_name'] ?? ''));
$signerTitle   = trim((string)($s['report_signer_title'] ?? 'หัวหน้ากลุ่มบริหารงานวิชาการ'));
$directorName  = trim((string)($s['report_director_name'] ?? ''));
$directorTitle = trim((string)($s['report_director_title'] ?? 'ผู้อำนวยการสถานศึกษา'));
$roomLabel     = $level . ($room !== '' ? '/' . $room : '');
$printedNow    = format_thai_datetime(date('Y-m-d H:i:s'));
$multiAdvisor  = count($advisorList) >= 2;
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รายงานสรุปเช็คชื่อโฮมรูม ชั้น <?= e($roomLabel) ?> — <?= e($s['school_name']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        <?php render_print_font_face(); ?>
        :root { --ink:#0F172A; --navy:#1B3B6F; --muted:#475569; --line:#334155; }
        * { box-sizing: border-box; }
        body { margin:0; background:#DCE3EC; color:var(--ink); font-family:'Sarabun',Tahoma,sans-serif; font-size:11pt; line-height:1.35; }
        .toolbar {
            position:sticky; top:0; z-index:20; background:#102A54; color:#fff;
            padding:10px 20px; border-bottom:3px solid #C9A227;
            display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;
        }
        .toolbar-btn { padding:7px 14px; border-radius:6px; border:0; cursor:pointer; font-family:inherit; font-size:13px; font-weight:700; }
        .btn-gold { background:#C9A227; color:#1A1200; }
        .btn-back { background:rgba(255,255,255,0.16); color:#fff; }
        .sheet-wrap { padding:18px 10px 40px; overflow-x:auto; }
        .a4-sheet { width:210mm; min-height:297mm; margin:0 auto; background:#fff; padding:12mm 14mm; box-shadow:0 12px 32px rgba(15,23,42,0.22); font-family:'THSarabunScaled','TH SarabunPSK','TH Sarabun New','Sarabun',Tahoma,sans-serif; }
        .doc-top-meta { display:flex; justify-content:space-between; font-size:9pt; color:var(--muted); margin-bottom:2px; }
        .doc-header { text-align:center; border-bottom:2px solid var(--navy); padding-bottom:6px; margin-bottom:10px; }
        .doc-logo { width:46px; height:46px; object-fit:contain; margin-bottom:2px; }
        .doc-school { font-size:15pt; font-weight:700; color:var(--navy); }
        .doc-title { font-size:12.5pt; font-weight:700; margin-top:2px; }
        .doc-sub { font-size:10.5pt; color:var(--muted); }
        table.rep-tbl { width:100%; border-collapse:collapse; margin-top:6px; }
        table.rep-tbl th, table.rep-tbl td { border:1px solid var(--line); padding:3.5px 6px; font-size:9.8pt; }
        table.rep-tbl thead th { background:#E8EEF7; color:var(--navy); font-weight:700; text-align:center; }
        .tc { text-align:center; }
        .risk-cell { color:#B91C1C; font-weight:700; background:#FEF2F2; }
        .sig-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-top:18px; text-align:center; font-size:9.8pt; }
        .sig-grid-multi { display:grid; gap:6px 14px; margin-top:14px; text-align:center; font-size:9.6pt; }
        .sig-line { margin-top:20px; }
        @page { size: A4 portrait; margin: 0; }
        @media print {
            body { background:#fff; }
            .toolbar { display:none !important; }
            .sheet-wrap { padding:0; overflow:visible; }
            .a4-sheet { margin:0; box-shadow:none; width:210mm; min-height:297mm; }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <div><strong>รายงานสรุปเช็คชื่อโฮมรูม ชั้น <?= e($roomLabel) ?></strong> · ภาคเรียน <?= e($semester) ?>/<?= e($acadYear) ?></div>
    <div style="display:flex; gap:8px;">
        <button type="button" class="toolbar-btn btn-gold" onclick="window.print()">สั่งพิมพ์ / บันทึก PDF</button>
        <button type="button" class="toolbar-btn btn-back" onclick="window.close()">ปิดหน้าต่าง</button>
    </div>
</div>

<div class="sheet-wrap">
    <section class="a4-sheet">
        <div class="doc-top-meta">
            <span>แบบรายงานสรุปการเช็คชื่อเข้าแถว / โฮมรูม</span>
            <span>พิมพ์เมื่อ: <?= e($printedNow) ?></span>
        </div>
        <header class="doc-header">
            <?php if ($hasLogo): ?>
                <img src="../<?= e($logoPath) ?>" alt="ตราโรงเรียน" class="doc-logo"><br>
            <?php endif; ?>
            <div class="doc-school"><?= e($s['school_name']) ?></div>
            <div class="doc-title">รายงานสรุปการเข้าแถวและกิจกรรมโฮมรูม ชั้น <?= e($roomLabel) ?></div>
            <div class="doc-sub">
                ภาคเรียนที่ <?= e($semester) ?> ปีการศึกษา <?= e($acadYear) ?> ·
                ครูที่ปรึกษา: <?= e(!empty($advisorNames) ? implode(' / ', $advisorNames) : '-') ?> ·
                จำนวนครั้งที่บันทึก <?= number_format($totalSessions) ?> ครั้ง
            </div>
        </header>

        <table class="rep-tbl">
            <thead>
                <tr>
                    <th style="width:32px;">ที่</th>
                    <th style="width:74px;">รหัสนักเรียน</th>
                    <th>ชื่อ - นามสกุล</th>
                    <th style="width:46px;">รวม</th>
                    <th style="width:44px;">มา</th>
                    <th style="width:44px;">สาย</th>
                    <th style="width:42px;">ลาป่วย</th>
                    <th style="width:42px;">ลากิจ</th>
                    <th style="width:40px;">ขาด</th>
                    <th style="width:40px;">หนี</th>
                    <th style="width:58px;">ร้อยละ</th>
                    <th style="width:85px;">หมายเหตุ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($students)): ?>
                    <tr><td colspan="12" class="tc" style="padding:18px; color:var(--muted);">ไม่มีรายชื่อนักเรียน</td></tr>
                <?php else: ?>
                    <?php foreach ($students as $i => $st): ?>
                        <?php
                        $sid  = (string)$st['student_id'];
                        $stat = $careSum['hr_att'][$sid] ?? null;
                        $prof = $careSum['profiles'][$sid] ?? null;
                        $pct  = $stat ? (float)$stat['pct'] : null;
                        $tag  = strtolower((string)($prof['care_tag'] ?? 'normal'));
                        $note = $tag !== 'normal' ? homeroom_care_tag_meta($tag)['short'] : '';
                        ?>
                        <tr>
                            <td class="tc"><?= $i + 1 ?></td>
                            <td class="tc"><?= e($sid) ?></td>
                            <td><?= e($st['student_name']) ?></td>
                            <td class="tc"><?= $stat ? (int)$stat['total_days'] : 0 ?></td>
                            <td class="tc"><?= $stat ? (int)$stat['cnt_present'] : 0 ?></td>
                            <td class="tc"><?= $stat ? (int)$stat['cnt_late'] : 0 ?></td>
                            <td class="tc"><?= $stat ? (int)$stat['cnt_sick'] : 0 ?></td>
                            <td class="tc"><?= $stat ? (int)$stat['cnt_leave'] : 0 ?></td>
                            <td class="tc <?= ($stat && (int)$stat['cnt_absent'] > 0) ? 'risk-cell' : '' ?>"><?= $stat ? (int)$stat['cnt_absent'] : 0 ?></td>
                            <td class="tc <?= ($stat && (int)($stat['cnt_truant'] ?? 0) > 0) ? 'risk-cell' : '' ?>"><?= $stat ? (int)($stat['cnt_truant'] ?? 0) : 0 ?></td>
                            <td class="tc <?= ($pct !== null && $pct < 80) ? 'risk-cell' : '' ?>"><?= $pct !== null ? number_format($pct, 1) . '%' : '-' ?></td>
                            <td class="tc" style="font-size:9pt;"><?= e($note) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ($multiAdvisor): ?>
            <div class="sig-grid-multi" style="grid-template-columns:repeat(<?= min(3, count($advisorList)) ?>, 1fr);">
                <?php foreach ($advisorList as $advItem): ?>
                    <div>
                        <div class="sig-line">ลงชื่อ ....................................................</div>
                        <div>( <?= e($advItem['name']) ?> )</div>
                        <div><?= e($advItem['role']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="sig-grid-multi" style="grid-template-columns:repeat(2, 1fr); margin-top:6px;">
                <div>
                    <div class="sig-line">ลงชื่อ ....................................................</div>
                    <div>( <?= e($signerName !== '' ? $signerName : '............................................') ?> )</div>
                    <div><?= e($signerTitle) ?></div>
                </div>
                <div>
                    <div class="sig-line">ลงชื่อ ....................................................</div>
                    <div>( <?= e($directorName !== '' ? $directorName : '............................................') ?> )</div>
                    <div><?= e($directorTitle) ?></div>
                </div>
            </div>
        <?php else: ?>
            <div class="sig-grid">
                <div>
                    <div class="sig-line">ลงชื่อ ....................................................</div>
                    <div>( <?= e(!empty($advisorList) ? $advisorList[0]['name'] : '............................................') ?> )</div>
                    <div><?= e(!empty($advisorList) ? $advisorList[0]['role'] : 'ครูที่ปรึกษาประจำชั้น') ?></div>
                </div>
                <div>
                    <div class="sig-line">ลงชื่อ ....................................................</div>
                    <div>( <?= e($signerName !== '' ? $signerName : '............................................') ?> )</div>
                    <div><?= e($signerTitle) ?></div>
                </div>
                <div>
                    <div class="sig-line">ลงชื่อ ....................................................</div>
                    <div>( <?= e($directorName !== '' ? $directorName : '............................................') ?> )</div>
                    <div><?= e($directorTitle) ?></div>
                </div>
            </div>
        <?php endif; ?>
    </section>
</div>

</body>
</html>

