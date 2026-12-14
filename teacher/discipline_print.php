<?php
/**
 * ศูนย์พิมพ์เอกสารราชการและแบบฟอร์มฝ่ายกิจการนักเรียน / ฝ่ายปกครอง (ขนาด A4 มาตรฐานงานสารบรรณไทย)
 * รองรับเลือกหัวตรา: ตราครุฑ (garuda) / ตราโรงเรียน (school) / ไม่ใส่ตรา (none)
 * รองรับ 6 แบบฟอร์ม:
 *  - parent_summon   : แบบ กน.03 — หนังสือเชิญผู้ปกครองพบเพื่อปรึกษาหารือ (หนังสือราชการภายนอก)
 *  - investigation   : แบบ กน.01 — บันทึกการสอบสวนพฤติกรรมนักเรียน
 *  - probation       : แบบ กน.04 — หนังสือทำทัณฑ์บนนักเรียน
 *  - parent_meeting  : หนังสือแจ้งประชุมผู้ปกครอง พร้อมใบตอบรับด้านล่าง (พิมพ์ฉบับเดียว หรือพิมพ์ระบุชื่อทั้งห้อง)
 *  - room_report     : รายงานสรุปพฤติกรรม การมาเรียน และคะแนนความประพฤติรายห้อง เสนอฝ่ายกิจการนักเรียน/ปกครอง
 *  - student_conduct : ใบรายงานประวัติคะแนนความประพฤติรายบุคคล
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$isAdmin   = is_admin_logged_in();
$isTeacher = is_teacher_logged_in();
if (!$isAdmin && !$isTeacher) {
    require_teacher('../');
}

$teacher   = current_teacher();
$tCode     = $teacher ? (string)$teacher['teacher_code'] : '';
$tFullName = $teacher ? (string)$teacher['full_name'] : '';
$isSA      = $isAdmin || is_teacher_student_affairs($tCode);
$pdo       = db();
$s         = get_settings();
$defTerm   = current_academic_term();
$condCfg   = conduct_config();
$deptName  = $condCfg['dept_name'];
$headName  = $condCfg['head_name'];

$modeLabels = [
    'parent_summon'   => 'แบบ กน.03 : หนังสือเชิญผู้ปกครองพบเพื่อปรึกษาหารือ',
    'investigation'   => 'แบบ กน.01 : บันทึกการสอบสวนพฤติกรรมนักเรียน',
    'probation'       => 'แบบ กน.04 : หนังสือทำทัณฑ์บนนักเรียน',
    'parent_meeting'  => 'หนังสือแจ้งประชุมผู้ปกครอง (พร้อมใบตอบรับ)',
    'room_report'     => 'รายงานสรุปความประพฤติรายห้อง (ส่ง' . $deptName . ')',
    'student_conduct' => 'ใบรายงานประวัติคะแนนความประพฤติรายบุคคล',
];

$mode = trim((string)($_GET['mode'] ?? 'room_report'));
if (!isset($modeLabels[$mode])) {
    $mode = 'room_report';
}

// ตัวเลือกหัวตราเอกสาร: garuda (ตราครุฑ) | school (ตราโรงเรียน) | none (ไม่ใส่ตรา)
$defEmblem = (string)($s['letter_default_emblem'] ?? 'garuda');
if (!isset($_GET['emblem'])) {
    if ($mode === 'parent_summon') {
        $emblem = in_array($defEmblem, ['garuda', 'school', 'none'], true) ? $defEmblem : 'garuda';
    } elseif ($mode === 'investigation' || $mode === 'probation') {
        $emblem = 'none';
    } else {
        $emblem = 'school';
    }
} else {
    $emblem = strtolower(trim((string)$_GET['emblem']));
    if (!in_array($emblem, ['garuda', 'school', 'none'], true)) {
        $emblem = 'school';
    }
}

$semester  = trim((string)($_GET['semester'] ?? $defTerm['semester'])) ?: $defTerm['semester'];
$acadYear  = trim((string)($_GET['year'] ?? $defTerm['academic_year'])) ?: $defTerm['academic_year'];
$studentId = trim((string)($_GET['student_id'] ?? ''));
$level     = trim((string)($_GET['level'] ?? ''));
$room      = trim((string)($_GET['room'] ?? ''));

// ค่าตั้งต้นและพารามิเตอร์แก้ไขได้จากแถบ Toolbar ด้านบน
$defPrefix   = trim((string)($s['letter_doc_prefix'] ?? 'ศธ 04000/'));
$docDate     = trim((string)($_GET['doc_date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $docDate)) $docDate = date('Y-m-d');
$docNo       = trim((string)($_GET['doc_no'] ?? ($mode === 'parent_summon' ? ($defPrefix . 'พิเศษ') : ('กน.' . $acadYear . '/' . date('md')))));
$meetDate    = trim((string)($_GET['meet_date'] ?? ''));
$meetTime    = trim((string)($_GET['meet_time'] ?? '09.00 น.'));
$meetPlace   = trim((string)($_GET['meet_place'] ?? ('ห้อง' . $deptName . ' ' . (string)$s['school_name'])));
$reasonInput = trim((string)($_GET['reason'] ?? ''));
$probCount   = trim((string)($_GET['prob_count'] ?? '1'));
$meetTopic   = trim((string)($_GET['meet_topic'] ?? ('การประชุมผู้ปกครองประจำภาคเรียนที่ ' . $semester . ' ปีการศึกษา ' . $acadYear)));
$replyDue    = trim((string)($_GET['reply_due'] ?? ''));
$meetScope   = trim((string)($_GET['scope'] ?? ($studentId !== '' ? 'single' : ($level !== '' ? 'room' : 'single'))));
if (!in_array($meetScope, ['single', 'room'], true)) $meetScope = 'single';

// ค้นหานักเรียน / ห้องเรียน
$stuSingle = null;
if ($studentId !== '') {
    $stLk = $pdo->prepare('SELECT student_id, student_name, level, room FROM students WHERE student_id = :sid LIMIT 1');
    $stLk->execute([':sid' => $studentId]);
    $stuSingle = $stLk->fetch() ?: null;
    if (!$stuSingle) {
        exit('ไม่พบข้อมูลนักเรียนรหัสนี้ในระบบ');
    }
    $level = (string)$stuSingle['level'];
    $room  = (string)$stuSingle['room'];
} else {
    if ($level === '' && $isTeacher && $teacher) {
        $hrs = get_teacher_homeroom_classes($tCode);
        if (!empty($hrs)) {
            $level    = (string)$hrs[0]['class_level'];
            $room     = (string)$hrs[0]['room'];
            $semester = (string)$hrs[0]['semester'];
            $acadYear = (string)$hrs[0]['academic_year'];
        }
    }
}

// สำหรับ parent_meeting แบบฉบับกลาง อนุญาตให้พิมพ์ได้แม้ไม่ระบุชั้น/ห้อง (สำหรับฝ่ายกิจการนักเรียน/Admin)
if ($level === '' && !($mode === 'parent_meeting' && $isSA)) {
    exit('กรุณาระบุนักเรียนหรือระดับชั้น/ห้องเรียนที่ต้องการพิมพ์เอกสาร');
}

if (!$isSA && $level !== '' && !is_teacher_homeroom_for($tCode, $level, $room)) {
    http_response_code(403);
    exit("ไม่มีสิทธิ์พิมพ์เอกสารนี้ (อนุญาตเฉพาะครูที่ปรึกษาประจำห้อง {$deptName} และฝ่ายวิชาการ)");
}

// โหลดครูที่ปรึกษาประจำห้อง
$advisorList  = [];
$advisorNames = [];
if ($level !== '') {
    $advStmt = $pdo->prepare('
        SELECT teacher_code, teacher_name, advisor_role
        FROM homeroom_advisors
        WHERE semester = :s AND academic_year = :y AND class_level = :lv AND (room = :rm OR room = \'\')
        ORDER BY CASE WHEN advisor_role LIKE \'%หลัก%\' THEN 1 ELSE 2 END, id ASC
    ');
    $advStmt->execute([':s' => $semester, ':y' => $acadYear, ':lv' => $level, ':rm' => $room]);
    foreach ($advStmt->fetchAll() as $ad) {
        $nm = trim((string)$ad['teacher_name']);
        if ($nm !== '') {
            $advisorNames[] = $nm;
            $advisorList[]  = ['name' => $nm, 'role' => trim((string)($ad['advisor_role'] ?? '')) ?: 'ครูที่ปรึกษาประจำชั้น'];
        }
    }
}

// ข้อมูลโรงเรียนและไฟล์ตรา
$schoolName    = trim((string)($s['school_name'] ?? 'สถานศึกษา'));
$schoolAddr    = trim((string)($s['school_address'] ?? ''));
$schoolPhone   = trim((string)($s['school_phone'] ?? ''));
$logoPath      = trim((string)($s['school_logo'] ?? ''));
$hasSchoolLogo = ($logoPath !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath)));
$hasGaruda     = is_file(ST_ROOT . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'garuda.svg');
$directorName  = trim((string)($s['report_director_name'] ?? ''));
$directorTitle = trim((string)($s['report_director_title'] ?? ('ผู้อำนวยการ' . $schoolName)));
$printedNow    = format_thai_datetime(date('Y-m-d H:i:s'));
$roomLabel     = $level !== '' ? ($level . ($room !== '' ? '/' . $room : '')) : '';
$docDateParts  = format_thai_date_parts($docDate);

// เตรียมข้อมูลเฉพาะโหมด
$roomStudents  = [];
$conductMap    = [];
$careSum       = [];
$conductSingle = null;
$stuProf       = [];
$latestNeg     = null;
$latestNegPts  = 0;

if ($stuSingle) {
    $conductSingle = get_student_conduct_summary((string)$stuSingle['student_id'], $semester, $acadYear, false);
    $pStmt = $pdo->prepare('SELECT * FROM student_profiles WHERE student_id = :sid LIMIT 1');
    $pStmt->execute([':sid' => (string)$stuSingle['student_id']]);
    $stuProf = $pStmt->fetch() ?: [];
    foreach ($conductSingle['items'] as $ci) {
        if ($ci['points'] < 0) {
            $latestNeg    = $ci;
            $latestNegPts = abs((int)$ci['points']);
            break;
        }
    }
}

if ($mode === 'room_report' || ($mode === 'parent_meeting' && $meetScope === 'room' && $level !== '')) {
    $stuSql = 'SELECT student_id, student_name, level, room FROM students WHERE level = :lv';
    $stuPar = [':lv' => $level];
    if ($room !== '') {
        $stuSql .= ' AND room = :rm';
        $stuPar[':rm'] = $room;
    }
    $stuSql .= ' ORDER BY CAST(room AS INTEGER), room, student_id ASC';
    $stStmt = $pdo->prepare($stuSql);
    $stStmt->execute($stuPar);
    $roomStudents = $stStmt->fetchAll();
    $roomIds      = array_map(fn($r) => (string)$r['student_id'], $roomStudents);
    if ($mode === 'room_report') {
        $conductMap = get_students_conduct_batch($roomIds, $semester, $acadYear, true, false);
        $careSum    = get_homeroom_care_summary($roomIds, $semester, $acadYear);
    } elseif (!empty($roomIds)) {
        $ph = implode(',', array_fill(0, count($roomIds), '?'));
        $ps = $pdo->prepare("SELECT * FROM student_profiles WHERE student_id IN ({$ph})");
        $ps->execute($roomIds);
        foreach ($ps->fetchAll() as $pr) {
            $careSum['profiles'][(string)$pr['student_id']] = $pr;
        }
    }
}

// คำนวณหัวข้อเอกสาร
$docTitle = $modeLabels[$mode];
if ($stuSingle && in_array($mode, ['parent_summon', 'investigation', 'probation', 'student_conduct'], true)) {
    $docTitle .= ' — ' . $stuSingle['student_name'];
} elseif ($roomLabel !== '') {
    $docTitle .= ' ชั้น ' . $roomLabel;
}

// ฟังก์ชันเรนเดอร์หัวตรา (ตราครุฑ / ตราโรงเรียน / ไม่ใส่ตรา)
if (!function_exists('render_letter_emblem')) {
    function render_letter_emblem(string $emblem, bool $hasGaruda, bool $hasSchoolLogo, string $logoPath, string $sizeClass = 'emblem-md'): string
    {
        if ($emblem === 'garuda' && $hasGaruda) {
            return '<img src="../assets/img/garuda.svg" alt="ตราครุฑ" class="doc-emblem garuda ' . e($sizeClass) . '">';
        }
        if ($emblem === 'school' && $hasSchoolLogo) {
            return '<img src="../' . e($logoPath) . '" alt="ตราโรงเรียน" class="doc-emblem school ' . e($sizeClass) . '">';
        }
        return '';
    }
}

$autoReason = $reasonInput !== ''
    ? $reasonInput
    : ($latestNeg ? ($latestNeg['reason'] . ($latestNeg['detail'] !== '' ? ' (' . $latestNeg['detail'] . ')' : '')) : '');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($docTitle) ?> — <?= e($schoolName) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        <?php render_print_font_face(); ?>
        :root { --ink:#000000; --navy:#1B3B6F; --muted:#475569; --line:#334155; --soft:#F1F5F9; }
        * { box-sizing:border-box; }
        body {
            margin:0; background:#DCE3EC; color:var(--ink);
            font-family:'Sarabun',Tahoma,sans-serif;
            font-size:11.5pt; line-height:1.48;
        }
        .toolbar {
            position:sticky; top:0; z-index:20; background:#102A54; color:#fff;
            padding:10px 16px; border-bottom:3px solid #C9A227;
            display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;
            font-size:12.5px; font-family:'Sarabun',Tahoma,sans-serif;
        }
        .toolbar-form { display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
        .toolbar select, .toolbar input {
            padding:5px 8px; border-radius:6px; border:0; background:#fff; color:#0F172A;
            font-family:inherit; font-size:12.5px;
        }
        .toolbar-btn {
            padding:6px 13px; border-radius:6px; border:0; cursor:pointer;
            font-family:inherit; font-size:12.5px; font-weight:700; white-space:nowrap;
        }
        .btn-gold { background:#C9A227; color:#1A1200; }
        .btn-back { background:rgba(255,255,255,0.18); color:#fff; }
        .sheet-wrap { padding:18px 10px 44px; overflow-x:auto; }
        .a4-sheet {
            width:210mm; min-height:297mm; margin:0 auto 22px; background:#fff;
            padding:15mm 20mm 16mm 24mm;
            box-shadow:0 12px 32px rgba(15,23,42,0.22);
            position:relative;
            page-break-after:always; break-after:page;
            font-family:'THSarabunScaled','TH SarabunPSK','TH Sarabun New','Sarabun',Tahoma,sans-serif;
        }
        .a4-sheet:last-child { page-break-after:auto; break-after:auto; }
        .a4-sheet.report-pad { padding:12mm 14mm; }

        .form-code-box {
            position:absolute; top:12mm; right:18mm;
            border:1.2px solid #000; padding:3px 18px;
            font-size:11pt; font-weight:700; text-align:center;
        }
        .emblem-center { text-align:center; margin-bottom:2mm; }
        .doc-emblem.garuda.emblem-lg { height:30mm; width:auto; object-fit:contain; }
        .doc-emblem.school.emblem-lg { height:25mm; width:auto; object-fit:contain; }
        .doc-emblem.garuda.emblem-md { height:22mm; width:auto; object-fit:contain; }
        .doc-emblem.school.emblem-md { height:19mm; width:auto; object-fit:contain; }
        .doc-emblem.garuda.emblem-sm { height:16mm; width:auto; object-fit:contain; }
        .doc-emblem.school.emblem-sm { height:14mm; width:auto; object-fit:contain; }

        /* หนังสือราชการภายนอก (กน.03) & หนังสือเชิญประชุมผู้ปกครอง */
        .saraban-top {
            display:grid; grid-template-columns:1fr 34mm 1fr; align-items:end;
            margin-top:4mm; margin-bottom:4mm;
        }
        .saraban-top.no-emblem { grid-template-columns:1fr 1fr; }
        .saraban-left { font-size:11.5pt; padding-bottom:2px; }
        .saraban-right { font-size:11.5pt; padding-left:6mm; line-height:1.45; }
        .saraban-date { text-align:center; margin:4mm 0 6mm; font-size:11.5pt; }
        .saraban-meta-row { display:flex; gap:14px; margin-bottom:3mm; font-size:11.5pt; }
        .saraban-meta-lbl { width:16mm; flex-shrink:0; }
        .saraban-p { text-indent:24mm; text-align:justify; margin:0 0 3.5mm; font-size:11.5pt; line-height:1.6; }
        .saraban-closing { margin-left:78mm; text-align:center; margin-top:8mm; font-size:11.5pt; }
        .saraban-closing .sig-space { height:16mm; }
        .saraban-footer { margin-top:16mm; font-size:10.5pt; line-height:1.45; }

        /* แบบ กน.01 & กน.04 */
        .form-head-title { text-align:center; font-size:14pt; font-weight:700; margin:2mm 0 5mm; }
        .dot-line {
            border-bottom:1px dotted #000; display:inline-block;
            min-height:18px; vertical-align:bottom; padding:0 4px;
        }
        .write-lines { margin:4px 0 8px; }
        .write-line { border-bottom:1px dotted #000; height:26px; width:100%; }
        .chk-list { list-style:none; padding:0 0 0 8mm; margin:4px 0 10px; line-height:1.75; }
        .sig-two { display:grid; grid-template-columns:1fr 1fr; gap:10px 18px; margin-top:14px; text-align:center; font-size:11pt; }
        .sig-right { margin-left:50%; text-align:center; margin-top:14px; font-size:11pt; }
        .sig-line { margin-top:18px; }

        /* ใบตอบรับ (หนังสือแจ้งประชุมผู้ปกครอง) */
        .reply-sep { border-top:1px dashed #333; margin:12mm 0 6mm; }
        .reply-head { display:flex; justify-content:space-between; align-items:center; margin-bottom:5mm; }
        .circle-opt {
            display:inline-flex; align-items:center; gap:6px; margin-right:24mm; font-size:11.5pt;
        }
        .circle-box {
            display:inline-block; width:14px; height:14px; border:1.5px solid #000; border-radius:50%;
        }

        /* ตารางรายงาน (room_report / student_conduct) */
        .doc-top-meta { display:flex; justify-content:space-between; font-size:8.8pt; color:var(--muted); margin-bottom:2px; }
        .doc-header { text-align:center; border-bottom:2px solid var(--navy); padding-bottom:6px; margin-bottom:10px; }
        .doc-school { font-size:15pt; font-weight:700; color:var(--navy); }
        .doc-title { font-size:12.5pt; font-weight:700; margin-top:2px; }
        .doc-sub { font-size:10.2pt; color:var(--muted); }
        table.rep-tbl { width:100%; border-collapse:collapse; margin:8px 0; }
        table.rep-tbl th, table.rep-tbl td { border:1px solid var(--line); padding:4px 6px; font-size:9.6pt; vertical-align:top; }
        table.rep-tbl thead th { background:#E8EEF7; color:var(--navy); font-weight:700; text-align:center; }
        .tc { text-align:center; }
        .danger-txt { color:#B91C1C; font-weight:700; }
        .ok-txt { color:#166534; font-weight:700; }
        .sig-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-top:18px; text-align:center; font-size:9.6pt; }
        .sig-grid-multi { display:grid; gap:6px 14px; margin-top:14px; text-align:center; font-size:9.5pt; }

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

<!-- ==================== แถบควบคุมแบบฟอร์มและหัวตรา (ไม่แสดงตอนพิมพ์) ==================== -->
<div class="toolbar">
    <form method="get" action="discipline_print.php" class="toolbar-form">
        <input type="hidden" name="student_id" value="<?= e($studentId) ?>">
        <input type="hidden" name="level" value="<?= e($level) ?>">
        <input type="hidden" name="room" value="<?= e($room) ?>">
        <input type="hidden" name="semester" value="<?= e($semester) ?>">
        <input type="hidden" name="year" value="<?= e($acadYear) ?>">

        <select name="mode" onchange="this.form.submit()" title="เลือกแบบฟอร์มเอกสาร">
            <?php foreach ($modeLabels as $mk => $ml): ?>
                <?php
                // ซ่อนโหมดรายคนถ้าไม่ได้ส่ง student_id มา
                if ($studentId === '' && in_array($mk, ['parent_summon', 'investigation', 'probation', 'student_conduct'], true)) {
                    continue;
                }
                if ($level === '' && $mk === 'room_report') {
                    continue;
                }
                ?>
                <option value="<?= e($mk) ?>" <?= $mode === $mk ? 'selected' : '' ?>><?= e($ml) ?></option>
            <?php endforeach; ?>
        </select>

        <select name="emblem" onchange="this.form.submit()" title="เลือกตราหัวเอกสาร">
            <option value="garuda" <?= $emblem === 'garuda' ? 'selected' : '' ?>>หัวตรา: ตราครุฑ (หนังสือราชการ)</option>
            <option value="school" <?= $emblem === 'school' ? 'selected' : '' ?>>หัวตรา: ตราโรงเรียน</option>
            <option value="none" <?= $emblem === 'none' ? 'selected' : '' ?>>หัวตรา: ไม่ใส่ตรา</option>
        </select>

        <?php if (in_array($mode, ['parent_summon', 'probation'], true)): ?>
            <input type="text" name="doc_no" value="<?= e($docNo) ?>" placeholder="เลขที่หนังสือ" style="width:120px;">
        <?php endif; ?>

        <?php if (in_array($mode, ['parent_summon', 'investigation', 'probation', 'parent_meeting'], true)): ?>
            <input type="date" name="doc_date" value="<?= e($docDate) ?>" title="วันที่เอกสาร">
        <?php endif; ?>

        <?php if ($mode === 'parent_summon'): ?>
            <input type="text" name="reason" value="<?= e($reasonInput) ?>" placeholder="เรื่องพฤติกรรม (เว้นว่าง=ดึงล่าสุด)" style="width:185px;">
            <input type="date" name="meet_date" value="<?= e($meetDate) ?>" title="วันนัดพบ">
            <input type="text" name="meet_time" value="<?= e($meetTime) ?>" placeholder="เวลา" style="width:82px;">
            <input type="text" name="meet_place" value="<?= e($meetPlace) ?>" placeholder="สถานที่นัด" style="width:155px;">
        <?php elseif ($mode === 'probation'): ?>
            <input type="text" name="reason" value="<?= e($reasonInput) ?>" placeholder="รายละเอียดความผิด (เว้นว่าง=เส้นประ)" style="width:200px;">
            <input type="text" name="prob_count" value="<?= e($probCount) ?>" placeholder="ครั้งที่" style="width:55px;" title="ทัณฑ์บนครั้งที่">
        <?php elseif ($mode === 'investigation'): ?>
            <input type="text" name="reason" value="<?= e($reasonInput) ?>" placeholder="เหตุการณ์/คำให้การ (เว้นว่าง=เส้นประให้เด็กเขียน)" style="width:240px;">
        <?php elseif ($mode === 'parent_meeting'): ?>
            <input type="text" name="meet_topic" value="<?= e($meetTopic) ?>" placeholder="หัวข้อการประชุม" style="width:200px;">
            <input type="date" name="meet_date" value="<?= e($meetDate) ?>" title="วันประชุม">
            <input type="text" name="meet_time" value="<?= e($meetTime) ?>" placeholder="เวลาประชุม" style="width:105px;">
            <input type="text" name="meet_place" value="<?= e($meetPlace) ?>" placeholder="สถานที่ประชุม" style="width:155px;">
            <input type="date" name="reply_due" value="<?= e($replyDue) ?>" title="ส่งใบตอบรับคืนภายในวันที่">
            <?php if ($level !== '' && $studentId === ''): ?>
                <select name="scope" onchange="this.form.submit()">
                    <option value="single" <?= $meetScope === 'single' ? 'selected' : '' ?>>พิมพ์ 1 ฉบับกลาง</option>
                    <option value="room" <?= $meetScope === 'room' ? 'selected' : '' ?>>พิมพ์ระบุชื่อทั้งห้อง <?= e($roomLabel) ?></option>
                </select>
            <?php endif; ?>
        <?php endif; ?>

        <button type="submit" class="toolbar-btn btn-back">อัปเดตเอกสาร</button>
    </form>

    <div style="display:flex; gap:8px;">
        <button type="button" class="toolbar-btn btn-gold" onclick="window.print()">สั่งพิมพ์ / บันทึก PDF</button>
        <button type="button" class="toolbar-btn btn-back" onclick="window.close()">ปิดหน้าต่าง</button>
    </div>
</div>

<div class="sheet-wrap">

<?php if ($mode === 'parent_summon' && $stuSingle): ?>
    <!-- ==================== แบบ กน.03 : หนังสือเชิญผู้ปกครองพบเพื่อปรึกษาหารือ (หนังสือราชการภายนอก) ==================== -->
    <section class="a4-sheet">
        <div class="form-code-box">กน.03</div>

        <?php $emHtml = render_letter_emblem($emblem, $hasGaruda, $hasSchoolLogo, $logoPath, 'emblem-lg'); ?>
        <?php if ($emHtml !== ''): ?>
            <div class="saraban-top">
                <div class="saraban-left">ที่ <?= e($docNo) ?></div>
                <div class="emblem-center"><?= $emHtml ?></div>
                <div class="saraban-right">
                    <?= e($schoolName) ?><?= $schoolAddr !== '' ? '<br>' . nl2br(e($schoolAddr)) : '' ?>
                </div>
            </div>
        <?php else: ?>
            <div class="saraban-top no-emblem" style="margin-top:10mm;">
                <div class="saraban-left">ที่ <?= e($docNo) ?></div>
                <div class="saraban-right" style="text-align:right;">
                    <?= e($schoolName) ?><?= $schoolAddr !== '' ? '<br>' . nl2br(e($schoolAddr)) : '' ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="saraban-date"><?= e($docDateParts['official'] ?: '........................................') ?></div>

        <div class="saraban-meta-row">
            <div class="saraban-meta-lbl">เรื่อง</div>
            <div>ขอเชิญพบเพื่อปรึกษาหารือ</div>
        </div>
        <div class="saraban-meta-row" style="margin-bottom:6mm;">
            <div class="saraban-meta-lbl">เรียน</div>
            <div>ผู้ปกครองของ <strong><?= e($stuSingle['student_name']) ?></strong><?= !empty($stuProf['parent_name']) ? ' (' . e((string)$stuProf['parent_name']) . ')' : '' ?></div>
        </div>

        <p class="saraban-p">
            ด้วย <?= e($stuSingle['student_name']) ?> (รหัสประจำตัว <?= e($stuSingle['student_id']) ?>) นักเรียนชั้น <?= e($roomLabel) ?>
            ซึ่งเป็นนักเรียนในความปกครองของท่าน ได้ประพฤติตนไม่เหมาะสมในเรื่อง
            <?php if ($autoReason !== ''): ?>
                <strong><?= e($autoReason) ?></strong>
            <?php else: ?>
                <span class="dot-line" style="width:72mm;">&nbsp;</span>
            <?php endif; ?>
            <?php if ($conductSingle && $conductSingle['total_deduct'] > 0): ?>
                (ปัจจุบันคงเหลือคะแนนความประพฤติ <?= (int)$conductSingle['current_score'] ?> คะแนน จากคะแนนตั้งต้น <?= (int)$conductSingle['base_score'] ?> คะแนน<?= $conductSingle['truant_cnt'] > 0 ? ' · มีประวัติหนีเรียน ' . (int)$conductSingle['truant_cnt'] . ' ครั้ง' : '' ?>)
            <?php endif; ?>
        </p>

        <p class="saraban-p">
            ดังนั้น เพื่อปรึกษาหารือ และพิจารณาแนวทางในการปรับปรุงแก้ไขพฤติกรรมนักเรียนให้ดีขึ้น
            <?= e($deptName) ?> <?= e($schoolName) ?> จึงขอเรียนเชิญท่านไปพบ<?= e($deptName) ?>
            ใน<?= $meetDate !== '' ? e(format_thai_date_weekday($meetDate)) : 'วัน<span class="dot-line" style="width:50mm;">&nbsp;</span>' ?>
            เวลา <?= $meetTime !== '' ? e($meetTime) : '<span class="dot-line" style="width:24mm;">&nbsp;</span>' ?>
            ณ <?= e($meetPlace ?: ('ห้อง' . $deptName . ' ' . $schoolName)) ?>
        </p>

        <p class="saraban-p">จึงเรียนมาเพื่อโปรดทราบและขอบพระคุณมา ณ โอกาสนี้</p>

        <div class="saraban-closing">
            <div>ขอแสดงความนับถือ</div>
            <div class="sig-space"></div>
            <div>( <?= e($directorName !== '' ? $directorName : '..................................................') ?> )</div>
            <div><?= e($directorTitle) ?></div>
        </div>

        <div class="saraban-footer">
            <div><?= e($deptName) ?></div>
            <?php if (!empty($advisorNames)): ?>
                <div>ครูที่ปรึกษา: <?= e(implode(' / ', $advisorNames)) ?></div>
            <?php endif; ?>
            <div>โทรศัพท์ <?= e($schoolPhone !== '' ? $schoolPhone : '....................................') ?></div>
        </div>
    </section>

<?php elseif ($mode === 'investigation' && $stuSingle): ?>
    <!-- ==================== แบบ กน.01 : บันทึกการสอบสวนพฤติกรรมนักเรียน ==================== -->
    <section class="a4-sheet">
        <div class="form-code-box">กน.01</div>

        <?php $emHtml = render_letter_emblem($emblem, $hasGaruda, $hasSchoolLogo, $logoPath, 'emblem-sm'); ?>
        <?php if ($emHtml !== ''): ?>
            <div class="emblem-center"><?= $emHtml ?></div>
        <?php endif; ?>

        <div class="form-head-title">บันทึกการสอบสวนพฤติกรรมนักเรียน</div>

        <div style="text-align:right; margin-bottom:5mm;">
            วันที่ <span class="dot-line" style="min-width:14mm; text-align:center;"><?= e($docDateParts['day']) ?></span>
            เดือน <span class="dot-line" style="min-width:34mm; text-align:center;"><?= e($docDateParts['month']) ?></span>
            พ.ศ. <span class="dot-line" style="min-width:18mm; text-align:center;"><?= e($docDateParts['year']) ?></span>
        </div>

        <div style="text-indent:16mm; line-height:1.75; margin-bottom:3mm;">
            ข้าพเจ้า <strong><?= e($stuSingle['student_name']) ?></strong>
            รหัสนักเรียน <strong><?= e($stuSingle['student_id']) ?></strong>
            นักเรียนชั้น <strong><?= e($roomLabel) ?></strong>
            <?= e($schoolName) ?> ปีการศึกษา <strong><?= e($acadYear) ?></strong>
            ชื่อครูที่ปรึกษา <strong><?= e(!empty($advisorNames) ? implode(' / ', $advisorNames) : '........................................') ?></strong>
            ข้าพเจ้าขอให้การ/สารภาพ (อธิบายเหตุการณ์ การกระทำ วัน เวลา สถานที่ และผู้ที่เกี่ยวข้อง)
        </div>

        <?php if ($reasonInput !== ''): ?>
            <div style="border-bottom:1px dotted #000; padding:4px 6px; min-height:68px; line-height:1.7;">
                <?= nl2br(e($reasonInput)) ?>
            </div>
        <?php else: ?>
            <div class="write-lines">
                <div class="write-line"></div>
                <div class="write-line"></div>
                <div class="write-line"></div>
            </div>
        <?php endif; ?>

        <div style="text-indent:16mm; margin-top:4mm; line-height:1.6;">
            ข้าพเจ้าขอรับรองว่าข้อความที่ข้าพเจ้าให้การข้างต้นเป็นความจริงทุกประการ และขณะให้การนี้ข้าพเจ้ามีสติสัมปชัญญะครบทุกประการและไม่ได้ถูกบังคับ ขู่เข็ญ ใดๆ ทั้งสิ้น จึงลงลายมือชื่อไว้เป็นหลักฐาน
        </div>

        <div class="sig-right" style="margin-top:6mm;">
            <div>ลงชื่อ ............................................................ ผู้บันทึก/ให้การ</div>
            <div style="margin-top:2px;">( <?= e($stuSingle['student_name']) ?> )</div>
        </div>

        <div style="margin-top:6mm;">
            <div style="font-weight:700;">ความเห็นของคณะกรรมการ<?= e($deptName) ?></div>
            <div style="font-weight:700; padding-left:14mm; margin-top:2px;">สรุปผลการดำเนินการทางวินัย</div>
            <ul class="chk-list">
                <li>( &nbsp;&nbsp; ) ได้ว่ากล่าวตักเตือนแล้ว</li>
                <li>
                    ( <?= $latestNegPts > 0 ? '&#10003;' : '&nbsp;&nbsp;' ?> ) ตัดคะแนนความประพฤติ
                    <span class="dot-line" style="min-width:16mm; text-align:center;"><?= $latestNegPts > 0 ? $latestNegPts : '&nbsp;' ?></span> คะแนน
                    รวมคะแนนที่ถูกตัดทั้งหมด
                    <span class="dot-line" style="min-width:16mm; text-align:center;"><?= ($conductSingle && $conductSingle['total_deduct'] > 0) ? (int)$conductSingle['total_deduct'] : '&nbsp;' ?></span> คะแนน
                    (คงเหลือ <?= $conductSingle ? (int)$conductSingle['current_score'] : 100 ?> คะแนน)
                </li>
                <li>
                    ( &nbsp;&nbsp; ) ทำกิจกรรมเพื่อปรับเปลี่ยนพฤติกรรม โดยการ <span class="dot-line" style="width:65mm;">&nbsp;</span><br>
                    เป็นเวลา <span class="dot-line" style="width:45mm;">&nbsp;</span> ผู้ควบคุม <span class="dot-line" style="width:55mm;">&nbsp;</span>
                </li>
                <li>( &nbsp;&nbsp; ) เชิญผู้ปกครองพบ เพื่อหารือ</li>
                <li>( &nbsp;&nbsp; ) ทำทัณฑ์บน และ ทำหนังสือค้ำประกัน</li>
                <li>( &nbsp;&nbsp; ) พักการเรียนจำนวน <span class="dot-line" style="width:24mm;">&nbsp;</span> วัน</li>
                <li>( &nbsp;&nbsp; ) ย้ายสถานศึกษา/ให้ออก</li>
            </ul>
        </div>

        <div style="margin-top:4mm;">
            <div style="font-weight:700;">รายละเอียดเพิ่มเติม</div>
            <div class="write-lines">
                <div class="write-line"></div>
                <div class="write-line"></div>
                <div class="write-line"></div>
            </div>
        </div>

        <div class="sig-right" style="margin-top:8mm;">
            <div>ลงชื่อ ............................................................ ครูผู้สอบสวน</div>
            <div style="margin-top:2px;">( <?= e($tFullName !== '' ? $tFullName : '..................................................') ?> )</div>
        </div>

        <div style="margin-top:10mm; font-size:10.5pt;">
            <strong>หมายเหตุ</strong> กรณี ทำทัณฑ์บน พักการเรียน ย้ายสถานศึกษา/ให้ออก ต้องเสนอผู้อำนวยการพิจารณา
        </div>
    </section>

<?php elseif ($mode === 'probation' && $stuSingle): ?>
    <!-- ==================== แบบ กน.04 : หนังสือทำทัณฑ์บนนักเรียน ==================== -->
    <section class="a4-sheet">
        <div class="form-code-box">กน.04</div>

        <?php $emHtml = render_letter_emblem($emblem, $hasGaruda, $hasSchoolLogo, $logoPath, 'emblem-md'); ?>
        <?php if ($emHtml !== ''): ?>
            <div class="emblem-center"><?= $emHtml ?></div>
        <?php endif; ?>

        <div class="form-head-title">หนังสือทำทัณฑ์บนนักเรียน</div>

        <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:4mm;">
            <div>ที่ <?= e($docNo) ?></div>
            <div style="text-align:left; max-width:75mm; line-height:1.45;">
                <?= e($schoolName) ?><?= $schoolAddr !== '' ? '<br>' . nl2br(e($schoolAddr)) : '' ?>
            </div>
        </div>

        <div style="text-align:center; margin-bottom:5mm;">
            วันที่ <span class="dot-line" style="min-width:14mm; text-align:center;"><?= e($docDateParts['day']) ?></span>
            เดือน <span class="dot-line" style="min-width:34mm; text-align:center;"><?= e($docDateParts['month']) ?></span>
            พ.ศ. <span class="dot-line" style="min-width:18mm; text-align:center;"><?= e($docDateParts['year']) ?></span>
        </div>

        <p class="saraban-p" style="text-indent:16mm; margin-bottom:2mm;">
            ด้วยปรากฏว่า <strong><?= e($stuSingle['student_name']) ?></strong> (รหัสนักเรียน <?= e($stuSingle['student_id']) ?>)
            นักเรียนชั้น <strong><?= e($roomLabel) ?></strong> ปีการศึกษา <strong><?= e($acadYear) ?></strong>
            ซึ่งเป็นนักเรียนในความปกครองของท่าน ได้ประพฤติตนผิดต่อระเบียบข้อบังคับของโรงเรียน โดย
            <?php if ($autoReason !== ''): ?>
                <strong><?= e($autoReason) ?></strong>
            <?php else: ?>
                <span class="dot-line" style="width:65mm;">&nbsp;</span>
            <?php endif; ?>
        </p>
        <?php if ($autoReason === ''): ?>
            <div class="write-lines">
                <div class="write-line"></div>
                <div class="write-line"></div>
            </div>
        <?php endif; ?>

        <p class="saraban-p" style="text-indent:0; margin-top:4mm;">
            ทางโรงเรียนได้พิจารณาไต่สวนความผิดโดยรอบคอบแล้ว เห็นว่าการประพฤติตนของนักเรียนดังกล่าวเป็นการไม่เหมาะสมกับสภาพการเป็นนักเรียน
            อันอาจนำความเสื่อมเสียมาสู่ตนเองและหมู่คณะโดยส่วนรวม จึงเห็นเป็นการสมควรให้นักเรียนถูกทำทัณฑ์บนไว้เป็นครั้งที่
            <strong><?= e($probCount !== '' ? $probCount : '.....') ?></strong>
            และให้คำมั่นสัญญาต่อทางโรงเรียนเป็นลายลักษณ์อักษรในการที่จะร่วมมือกันระหว่างผู้ปกครอง นักเรียน และทางโรงเรียน
            เพื่อช่วยกันกวดขันอบรมให้นักเรียนได้ปรับปรุงแก้ไขพฤติกรรมและประพฤติตนในทางที่ดีต่อไป
            หากปรากฏว่านักเรียนดังกล่าวยังฝ่าฝืน ประพฤติตนผิดต่อระเบียบข้อบังคับของโรงเรียนอีก
            ข้าพเจ้า <strong><?= e(!empty($stuProf['parent_name']) ? (string)$stuProf['parent_name'] : '........................................................') ?></strong>
            ซึ่งเป็นผู้ปกครองของนักเรียนดังกล่าว ข้าพเจ้ายินยอมให้ทางโรงเรียนพิจารณาลงโทษในขั้นต่อไปโดยจะไม่เรียกร้องหรือคัดค้านใดๆ
        </p>

        <!-- ช่องลงนามครบตามแบบ กน.04 (นักเรียน, ผู้ปกครอง, ครูที่ปรึกษา 1-2 คน, หัวหน้าฝ่าย, ผู้อำนวยการ) -->
        <div class="sig-two" style="margin-top:10mm;">
            <div>
                <div class="sig-line">ลงชื่อ .................................................... นักเรียน</div>
                <div>( <?= e($stuSingle['student_name']) ?> )</div>
            </div>
            <div>
                <div class="sig-line">ลงชื่อ .................................................... ผู้ปกครอง</div>
                <div>( <?= e(!empty($stuProf['parent_name']) ? (string)$stuProf['parent_name'] : '............................................') ?> )</div>
            </div>
        </div>

        <div class="sig-two" style="margin-top:6mm;">
            <div>
                <div class="sig-line">ลงชื่อ .................................................... ครูที่ปรึกษา</div>
                <div>( <?= e(!empty($advisorList[0]) ? $advisorList[0]['name'] : '............................................') ?> )</div>
            </div>
            <div>
                <div class="sig-line">ลงชื่อ .................................................... ครูที่ปรึกษา</div>
                <div>( <?= e(!empty($advisorList[1]) ? $advisorList[1]['name'] : '............................................') ?> )</div>
            </div>
        </div>

        <div class="sig-right" style="margin-top:8mm;">
            <div class="sig-line">ลงชื่อ ....................................................</div>
            <div>( <?= e($headName !== '' ? $headName : '............................................') ?> )</div>
            <div>หัวหน้า<?= e($deptName) ?></div>
        </div>

        <div class="sig-right" style="margin-top:8mm;">
            <div class="sig-line">ลงชื่อ ....................................................</div>
            <div>( <?= e($directorName !== '' ? $directorName : '............................................') ?> )</div>
            <div><?= e($directorTitle) ?></div>
        </div>
    </section>

<?php elseif ($mode === 'parent_meeting'): ?>
    <!-- ==================== หนังสือแจ้งประชุมผู้ปกครอง พร้อมใบตอบรับด้านล่าง ==================== -->
    <?php
    $meetingTargets = [];
    if ($stuSingle) {
        $meetingTargets[] = [
            'idx'    => 1,
            'name'   => (string)$stuSingle['student_name'],
            'room'   => $roomLabel,
            'parent' => (string)($stuProf['parent_name'] ?? ''),
        ];
    } elseif ($meetScope === 'room' && !empty($roomStudents)) {
        foreach ($roomStudents as $i => $rs) {
            $pr = $careSum['profiles'][(string)$rs['student_id']] ?? [];
            $meetingTargets[] = [
                'idx'    => $i + 1,
                'name'   => (string)$rs['student_name'],
                'room'   => $rs['level'] . ($rs['room'] !== '' ? '/' . $rs['room'] : ''),
                'parent' => (string)($pr['parent_name'] ?? ''),
            ];
        }
    } else {
        $meetingTargets[] = [
            'idx'    => '',
            'name'   => '',
            'room'   => $roomLabel,
            'parent' => '',
        ];
    }
    $emHtml = render_letter_emblem($emblem, $hasGaruda, $hasSchoolLogo, $logoPath, 'emblem-lg');
    ?>
    <?php foreach ($meetingTargets as $mt): ?>
    <section class="a4-sheet">
        <div class="saraban-top <?= $emHtml === '' ? 'no-emblem' : '' ?>">
            <?php if ($emHtml !== ''): ?>
                <div class="saraban-left"></div>
                <div class="emblem-center"><?= $emHtml ?></div>
            <?php else: ?>
                <div class="saraban-left"></div>
            <?php endif; ?>
            <div class="saraban-right">
                <strong><?= e($schoolName) ?></strong>
                <?php if ($schoolPhone !== ''): ?><br>โทร. <?= e($schoolPhone) ?><?php endif; ?>
                <?php if ($schoolAddr !== ''): ?><br><span style="font-size:10pt;"><?= e($schoolAddr) ?></span><?php endif; ?>
            </div>
        </div>

        <div class="saraban-date"><?= e($docDateParts['official']) ?></div>

        <div class="saraban-meta-row">
            <div class="saraban-meta-lbl">เรื่อง</div>
            <div><strong><?= e($meetTopic) ?></strong></div>
        </div>
        <div class="saraban-meta-row" style="margin-bottom:6mm;">
            <div class="saraban-meta-lbl">เรียน</div>
            <div>
                <?= $mt['name'] !== '' ? ('ผู้ปกครองของ ' . e($mt['name']) . ' (ชั้น ' . e($mt['room']) . ')') : ('ผู้ปกครองนักเรียน' . ($roomLabel !== '' ? 'ชั้น ' . e($roomLabel) . ' ทุกท่าน' : 'ทุกท่าน')) ?>
            </div>
        </div>

        <p class="saraban-p">
            ด้วย <?= e($schoolName) ?> เล็งเห็นความสำคัญของการประสานความร่วมมือระหว่างสถานศึกษากับผู้ปกครอง
            ในการร่วมกันดูแลช่วยเหลือนักเรียน ติดตามผลการเรียน เวลาเรียน และส่งเสริมคุณลักษณะอันพึงประสงค์ของนักเรียนให้เกิดประสิทธิภาพสูงสุด
            ทางโรงเรียนจึงกำหนดจัด<?= e($meetTopic) ?> เพื่อพบปะครูที่ปรึกษาประจำชั้นและรับทราบแนวทางการดำเนินงานของโรงเรียน
        </p>

        <p class="saraban-p">
            ในการนี้ จึงขอเรียนเชิญท่านผู้ปกครองเข้าร่วมประชุมใน<?= $meetDate !== '' ? e(format_thai_date_weekday($meetDate)) : 'วัน<span class="dot-line" style="width:46mm;">&nbsp;</span>' ?>
            เวลา <?= $meetTime !== '' ? e($meetTime) : '<span class="dot-line" style="width:26mm;">&nbsp;</span>' ?>
            ณ <?= e($meetPlace ?: ('หอประชุม ' . $schoolName)) ?>
            ทั้งนี้ ขอความกรุณาท่านผู้ปกครองกรอกใบตอบรับด้านล่างส่งคืนครูที่ปรึกษาประจำชั้นเพื่อใช้ในการเตรียมความพร้อมต้อนรับต่อไป
        </p>

        <p class="saraban-p">จึงเรียนมาเพื่อโปรดทราบและขอขอบคุณในความร่วมมือมา ณ โอกาสนี้</p>

        <div class="saraban-closing" style="margin-top:4mm;">
            <div>ขอแสดงความนับถือ</div>
            <div class="sig-space" style="height:12mm;"></div>
            <div>( <?= e($directorName !== '' ? $directorName : '..................................................') ?> )</div>
            <div><?= e($directorTitle) ?></div>
        </div>

        <!-- ส่วนใบตอบรับ (ฉีกส่งคืนครูประจำชั้น) -->
        <div class="reply-sep"></div>

        <div class="reply-head">
            <div style="width:25%;"></div>
            <div style="font-weight:700; font-size:12.5pt; text-align:center;">ใบตอบรับ</div>
            <div style="width:25%; text-align:right;">
                เลขที่ <span class="dot-line" style="min-width:14mm; text-align:center;"><?= e((string)$mt['idx']) ?></span>
            </div>
        </div>

        <div style="text-indent:14mm; line-height:1.85; font-size:11.2pt;">
            ข้าพเจ้า (นาย/นาง/นางสาว)
            <span class="dot-line" style="min-width:58mm; text-align:center;"><?= e($mt['parent']) ?></span>
            ผู้ปกครองของ
            <span class="dot-line" style="min-width:54mm; text-align:center;"><?= e($mt['name']) ?></span>
            ชั้น <span class="dot-line" style="min-width:22mm; text-align:center;"><?= e($mt['room']) ?></span>
            ได้ทราบเรื่อง<?= e($meetTopic) ?> ตามหนังสือของโรงเรียน ลงวันที่ <?= e($docDateParts['official']) ?> แล้ว
        </div>

        <div style="margin:5mm 0 6mm 18mm;">
            <span class="circle-opt"><span class="circle-box"></span> สะดวกร่วมประชุม</span>
            <span class="circle-opt"><span class="circle-box"></span> ไม่สะดวกร่วมประชุม</span>
        </div>

        <div style="margin-left:68mm; text-align:center; line-height:1.8;">
            <div style="white-space:nowrap;">ลงชื่อ .................................................... ผู้ปกครอง</div>
            <div style="white-space:nowrap;">วันที่ ........................................................</div>
        </div>

        <div style="text-align:center; margin-top:6mm; font-weight:700; text-decoration:underline; font-size:10.8pt;">
            *กรุณาส่งใบตอบรับคืนครูประจำชั้นภายใน<?= $replyDue !== '' ? e(format_thai_date_weekday($replyDue)) : 'วันที่ ......................................................' ?>*
        </div>
    </section>
    <?php endforeach; ?>

<?php elseif ($mode === 'room_report'): ?>
    <!-- ==================== รายงานสรุปความประพฤติรายห้อง เสนอฝ่ายกิจการนักเรียน/ปกครอง ==================== -->
    <section class="a4-sheet report-pad">
        <div class="doc-top-meta">
            <span><?= e($deptName) ?> · <?= e($schoolName) ?></span>
            <span>พิมพ์เมื่อ: <?= e($printedNow) ?></span>
        </div>

        <header class="doc-header">
            <?php $emHtml = render_letter_emblem($emblem, $hasGaruda, $hasSchoolLogo, $logoPath, 'emblem-sm'); ?>
            <?php if ($emHtml !== ''): ?><?= $emHtml ?><br><?php endif; ?>
            <div class="doc-school"><?= e($schoolName) ?></div>
            <div class="doc-title">แบบรายงานสรุปพฤติกรรม การมาเรียน และคะแนนความประพฤตินักเรียน (เสนอ<?= e($deptName) ?>)</div>
            <div class="doc-sub">
                ระดับชั้น <?= e($roomLabel) ?> · ภาคเรียนที่ <?= e($semester) ?> ปีการศึกษา <?= e($acadYear) ?> ·
                ครูที่ปรึกษา: <?= e(!empty($advisorNames) ? implode(' / ', $advisorNames) : '-') ?>
            </div>
        </header>

        <div style="font-size:9.4pt; margin-bottom:6px; padding:5px 8px; background:var(--soft); border:1px solid #CBD5E1;">
            <strong>เกณฑ์คะแนนความประพฤติ:</strong> ตั้งต้น <?= (int)$condCfg['base_score'] ?> คะแนน ·
            เช็คชื่อ: มา <?= (int)$condCfg['att_points']['present'] ?> / สาย <?= (int)$condCfg['att_points']['late'] ?> / ลา <?= (int)$condCfg['att_points']['leave'] ?> / ขาด <?= (int)$condCfg['att_points']['absent'] ?> / หนีเรียน <?= (int)$condCfg['att_points']['truant'] ?> คะแนน ·
            ตักเตือน &lt;<?= (int)$condCfg['warn_threshold'] ?> · เชิญผู้ปกครอง &lt;<?= (int)$condCfg['summon_threshold'] ?> · ทัณฑ์บน &lt;<?= (int)$condCfg['probation_threshold'] ?>
        </div>

        <table class="rep-tbl">
            <thead>
                <tr>
                    <th style="width:28px;">ที่</th>
                    <th style="width:66px;">รหัส</th>
                    <th style="width:140px;">ชื่อ - นามสกุล</th>
                    <th style="width:74px;">สาย/ขาด/หนี</th>
                    <th style="width:42px;">เพิ่ม</th>
                    <th style="width:48px;">หักรวม</th>
                    <th style="width:52px;">คงเหลือ</th>
                    <th style="width:78px;">สถานะ</th>
                    <th>สรุปเหตุผลการตัดคะแนน / ข้อเสนอแนะถึง<?= e($deptName) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($roomStudents as $i => $st): ?>
                    <?php
                    $sid  = (string)$st['student_id'];
                    $c    = $conductMap[$sid];
                    $prof = $careSum['profiles'][$sid] ?? [];
                    $reasons = [];
                    foreach (array_slice($c['items'], 0, 3) as $it) {
                        $pStr = $it['points'] > 0 ? ('+' . $it['points']) : (string)$it['points'];
                        $reasons[] = $it['reason'] . ' (' . $pStr . ')';
                    }
                    if (empty($reasons) && !empty($prof['care_summary'])) {
                        $reasons[] = (string)$prof['care_summary'];
                    }
                    ?>
                    <tr>
                        <td class="tc"><?= $i + 1 ?></td>
                        <td class="tc"><?= e($sid) ?></td>
                        <td><?= e($st['student_name']) ?></td>
                        <td class="tc"><?= (int)$c['late_cnt'] ?> / <?= (int)$c['absent_cnt'] ?> / <span class="<?= $c['truant_cnt'] > 0 ? 'danger-txt' : '' ?>"><?= (int)$c['truant_cnt'] ?></span></td>
                        <td class="tc ok-txt"><?= $c['total_bonus'] > 0 ? ('+' . $c['total_bonus']) : '0' ?></td>
                        <td class="tc danger-txt"><?= $c['total_deduct'] > 0 ? ('-' . $c['total_deduct']) : '0' ?></td>
                        <td class="tc"><strong class="<?= $c['current_score'] < $condCfg['warn_threshold'] ? 'danger-txt' : '' ?>"><?= (int)$c['current_score'] ?></strong></td>
                        <td class="tc" style="font-size:9pt;"><?= e($c['level_meta']['short']) ?></td>
                        <td style="font-size:8.8pt;"><?= e(!empty($reasons) ? implode('; ', $reasons) : '-') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if (count($advisorList) >= 2): ?>
            <div class="sig-grid-multi" style="grid-template-columns:repeat(<?= min(3, count($advisorList)) ?>, 1fr);">
                <?php foreach ($advisorList as $advItem): ?>
                    <div>
                        <div class="sig-line">ลงชื่อ ....................................................</div>
                        <div>( <?= e($advItem['name']) ?> )</div>
                        <div><?= e($advItem['role']) ?> / ผู้รายงาน</div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="sig-grid-multi" style="grid-template-columns:repeat(2, 1fr); margin-top:6px;">
                <div>
                    <div class="sig-line">ลงชื่อ ....................................................</div>
                    <div>( <?= e($headName !== '' ? $headName : '............................................') ?> )</div>
                    <div>หัวหน้า<?= e($deptName) ?></div>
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
                    <div>ครูที่ปรึกษา / ผู้รายงาน</div>
                </div>
                <div>
                    <div class="sig-line">ลงชื่อ ....................................................</div>
                    <div>( <?= e($headName !== '' ? $headName : '............................................') ?> )</div>
                    <div>หัวหน้า<?= e($deptName) ?></div>
                </div>
                <div>
                    <div class="sig-line">ลงชื่อ ....................................................</div>
                    <div>( <?= e($directorName !== '' ? $directorName : '............................................') ?> )</div>
                    <div><?= e($directorTitle) ?></div>
                </div>
            </div>
        <?php endif; ?>
    </section>

<?php elseif ($mode === 'student_conduct' && $stuSingle): ?>
    <!-- ==================== ใบรายงานคะแนนความประพฤติรายบุคคล ==================== -->
    <section class="a4-sheet report-pad">
        <div class="doc-top-meta">
            <span><?= e($deptName) ?> · <?= e($schoolName) ?></span>
            <span>พิมพ์เมื่อ: <?= e($printedNow) ?></span>
        </div>

        <header class="doc-header">
            <?php $emHtml = render_letter_emblem($emblem, $hasGaruda, $hasSchoolLogo, $logoPath, 'emblem-sm'); ?>
            <?php if ($emHtml !== ''): ?><?= $emHtml ?><br><?php endif; ?>
            <div class="doc-school"><?= e($schoolName) ?></div>
            <div class="doc-title">ใบรายงานคะแนนความประพฤติและประวัติการเพิ่ม–หักคะแนนรายบุคคล</div>
            <div class="doc-sub"><?= e($deptName) ?> · ภาคเรียนที่ <?= e($semester) ?> ปีการศึกษา <?= e($acadYear) ?></div>
        </header>

        <table class="rep-tbl">
            <tr>
                <td style="width:18%; background:var(--soft); font-weight:700;">ชื่อ - นามสกุล</td>
                <td style="width:34%;"><strong><?= e($stuSingle['student_name']) ?></strong></td>
                <td style="width:18%; background:var(--soft); font-weight:700;">รหัสนักเรียน / ชั้น</td>
                <td><strong><?= e($stuSingle['student_id']) ?></strong> · ชั้น <?= e($roomLabel) ?></td>
            </tr>
            <tr>
                <td style="background:var(--soft); font-weight:700;">ตั้งต้น / เพิ่ม / หัก</td>
                <td>ตั้งต้น <?= (int)$conductSingle['base_score'] ?> · เพิ่ม <span class="ok-txt">+<?= (int)$conductSingle['total_bonus'] ?></span> · หัก <span class="danger-txt">-<?= (int)$conductSingle['total_deduct'] ?></span></td>
                <td style="background:var(--soft); font-weight:700;">คะแนนคงเหลือ</td>
                <td><strong style="font-size:13pt; color:<?= e($conductSingle['level_meta']['color']) ?>;"><?= (int)$conductSingle['current_score'] ?> คะแนน</strong> (<?= e($conductSingle['level_meta']['label']) ?>)</td>
            </tr>
        </table>

        <table class="rep-tbl">
            <thead>
                <tr>
                    <th style="width:32px;">ที่</th>
                    <th style="width:92px;">วันที่</th>
                    <th style="width:115px;">แหล่งที่มา</th>
                    <th>เหตุผล / รายการเพิ่ม–ตัดคะแนน</th>
                    <th style="width:65px;">คะแนน</th>
                    <th style="width:115px;">ผู้บันทึก</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($conductSingle['items'])): ?>
                    <tr><td colspan="6" class="tc" style="padding:18px; color:var(--muted);">ไม่มีประวัติการตัดคะแนนความประพฤติในภาคเรียนนี้ (คงเหลือ <?= (int)$conductSingle['current_score'] ?> คะแนน)</td></tr>
                <?php else: ?>
                    <?php foreach ($conductSingle['items'] as $idx => $it): ?>
                        <tr>
                            <td class="tc"><?= $idx + 1 ?></td>
                            <td class="tc"><?= e(format_thai_date((string)$it['date'])) ?></td>
                            <td class="tc"><?= e($it['category_label']) ?></td>
                            <td>
                                <strong><?= e($it['reason']) ?></strong>
                                <?= $it['detail'] !== '' ? '<div style="font-size:8.8pt; color:var(--muted);">' . e($it['detail']) . '</div>' : '' ?>
                            </td>
                            <td class="tc <?= $it['points'] > 0 ? 'ok-txt' : 'danger-txt' ?>">
                                <?= $it['points'] > 0 ? ('+' . (int)$it['points']) : (int)$it['points'] ?>
                            </td>
                            <td style="font-size:9pt;"><?= e($it['recorded_by']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="sig-grid">
            <div>
                <div class="sig-line">ลงชื่อ ....................................................</div>
                <div>( <?= e(!empty($advisorList) ? $advisorList[0]['name'] : '............................................') ?> )</div>
                <div>ครูที่ปรึกษาประจำชั้น</div>
            </div>
            <div>
                <div class="sig-line">ลงชื่อ ....................................................</div>
                <div>( <?= e($headName !== '' ? $headName : '............................................') ?> )</div>
                <div>หัวหน้า<?= e($deptName) ?></div>
            </div>
            <div>
                <div class="sig-line">ลงชื่อ ....................................................</div>
                <div>( <?= e(!empty($stuProf['parent_name']) ? (string)$stuProf['parent_name'] : '............................................') ?> )</div>
                <div>ผู้ปกครองรับทราบ</div>
            </div>
        </div>
    </section>
<?php endif; ?>

</div>

</body>
</html>
