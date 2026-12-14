<?php
/**
 * พิมพ์รายชื่อนักเรียนห้องที่ปรึกษาอเนกประสงค์ (ขนาด A4 — 5 รูปแบบ)
 * - homeroom20  : ใบเช็คชื่อเข้าแถว / โฮมรูม (20 ช่อง)
 * - parent_meet : ใบลงทะเบียนประชุมผู้ปกครองประจำชั้น
 * - receipt     : ใบลงชื่อรับเอกสาร / หนังสือ / ทุนการศึกษา
 * - directory   : ทำเนียบข้อมูลนักเรียนและเบอร์ติดต่อผู้ปกครอง
 * - score10     : ใบกรอกคะแนน / บันทึกกิจกรรมโฮมรูม (10 ช่อง)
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

$modes = [
    'homeroom20'  => 'ใบเช็คชื่อเข้าแถว / โฮมรูม (20 ช่อง)',
    'parent_meet' => 'ใบลงทะเบียนประชุมผู้ปกครองประจำชั้น',
    'receipt'     => 'ใบลงชื่อรับเอกสาร / หนังสือ / ทุนการศึกษา',
    'directory'   => 'ทำเนียบข้อมูลนักเรียนและเบอร์ติดต่อผู้ปกครอง',
    'score10'     => 'แบบบันทึกคะแนน / กิจกรรมโฮมรูม (10 ช่อง)',
];
$mode = trim((string)($_GET['mode'] ?? 'homeroom20'));
if (!isset($modes[$mode])) {
    $mode = 'homeroom20';
}
$customTitle = trim((string)($_GET['custom_title'] ?? ''));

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
    exit('กรุณาระบุระดับชั้นและห้องเรียนที่ต้องการพิมพ์รายชื่อ');
}
if (!$isAdmin) {
    $tCode = $teacher ? (string)$teacher['teacher_code'] : '';
    if (!is_teacher_homeroom_for($tCode, $level, $room)) {
        http_response_code(403);
        exit('ไม่มีสิทธิ์พิมพ์รายชื่อของห้องเรียนนี้');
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

$stuIds   = array_map(fn($r) => (string)$r['student_id'], $students);
$profiles = [];
if (!empty($stuIds)) {
    $ph = implode(',', array_fill(0, count($stuIds), '?'));
    $pStmt = $pdo->prepare("SELECT * FROM student_profiles WHERE student_id IN ({$ph})");
    $pStmt->execute($stuIds);
    foreach ($pStmt->fetchAll() as $pr) {
        $profiles[(string)$pr['student_id']] = $pr;
    }
}

$logoPath     = trim((string)($s['school_logo'] ?? ''));
$hasLogo      = ($logoPath !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath)));
$roomLabel    = $level . ($room !== '' ? '/' . $room : '');
$headingText  = $customTitle !== '' ? $customTitle : $modes[$mode];
$printedNow   = format_thai_datetime(date('Y-m-d H:i:s'));
$isLandscape  = ($mode === 'homeroom20' || $mode === 'directory');
$multiAdvisor = count($advisorList) >= 2;
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($headingText) ?> ชั้น <?= e($roomLabel) ?> — <?= e($s['school_name']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        <?php render_print_font_face(); ?>
        :root { --ink:#0F172A; --navy:#1B3B6F; --muted:#475569; --line:#334155; }
        * { box-sizing: border-box; }
        body { margin:0; background:#DCE3EC; color:var(--ink); font-family:'Sarabun',Tahoma,sans-serif; font-size:10.5pt; line-height:1.3; }
        .toolbar {
            position:sticky; top:0; z-index:20; background:#102A54; color:#fff;
            padding:10px 18px; border-bottom:3px solid #C9A227;
            display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;
        }
        .toolbar select, .toolbar input {
            padding:5px 9px; border-radius:6px; border:1px solid rgba(255,255,255,0.25);
            background:#fff; color:#0F172A; font-family:inherit; font-size:13px;
        }
        .toolbar-btn { padding:6px 14px; border-radius:6px; border:0; cursor:pointer; font-family:inherit; font-size:13px; font-weight:700; }
        .btn-gold { background:#C9A227; color:#1A1200; }
        .btn-back { background:rgba(255,255,255,0.16); color:#fff; }
        .sheet-wrap { padding:18px 10px 40px; overflow-x:auto; }
        .a4-sheet {
            width: <?= $isLandscape ? '297mm' : '210mm' ?>;
            min-height: <?= $isLandscape ? '210mm' : '297mm' ?>;
            margin:0 auto; background:#fff; padding:10mm 12mm;
            box-shadow:0 12px 32px rgba(15,23,42,0.22);
            font-family:'THSarabunScaled','TH SarabunPSK','TH Sarabun New','Sarabun',Tahoma,sans-serif;
        }
        .doc-top-meta { display:flex; justify-content:space-between; font-size:8.8pt; color:var(--muted); margin-bottom:2px; }
        .doc-header { text-align:center; border-bottom:2px solid var(--navy); padding-bottom:5px; margin-bottom:8px; }
        .doc-logo { width:40px; height:40px; object-fit:contain; margin-bottom:2px; }
        .doc-school { font-size:14.5pt; font-weight:700; color:var(--navy); }
        .doc-title { font-size:12pt; font-weight:700; margin-top:1px; }
        .doc-sub { font-size:10pt; color:var(--muted); }
        table.rost-tbl { width:100%; border-collapse:collapse; margin-top:4px; }
        table.rost-tbl th, table.rost-tbl td { border:1px solid var(--line); padding:3px 5px; font-size:9.5pt; }
        table.rost-tbl thead th { background:#E8EEF7; color:var(--navy); font-weight:700; text-align:center; }
        .tc { text-align:center; }
        .cell-box { width:22px; text-align:center; }
        .sig-row {
            display:grid; gap:12px; margin-top:16px; text-align:center; font-size:9.6pt;
        }
        .sig-line { margin-top:18px; }
        @page { size: A4 <?= $isLandscape ? 'landscape' : 'portrait' ?>; margin: 0; }
        @media print {
            body { background:#fff; }
            .toolbar { display:none !important; }
            .sheet-wrap { padding:0; overflow:visible; }
            .a4-sheet { margin:0; box-shadow:none; width:<?= $isLandscape ? '297mm' : '210mm' ?>; min-height:<?= $isLandscape ? '210mm' : '297mm' ?>; }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <form method="get" action="homeroom_roster_print.php" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
        <input type="hidden" name="level" value="<?= e($level) ?>">
        <input type="hidden" name="room" value="<?= e($room) ?>">
        <input type="hidden" name="semester" value="<?= e($semester) ?>">
        <input type="hidden" name="year" value="<?= e($acadYear) ?>">
        <strong style="font-size:13.5px;">ชั้น <?= e($roomLabel) ?></strong>
        <select name="mode" onchange="this.form.submit()">
            <?php foreach ($modes as $mk => $ml): ?>
                <option value="<?= e($mk) ?>" <?= $mode === $mk ? 'selected' : '' ?>><?= e($ml) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="custom_title" value="<?= e($customTitle) ?>" placeholder="เปลี่ยนหัวข้อเอกสารเอง (ไม่บังคับ)" style="min-width:230px;">
        <button type="submit" class="toolbar-btn btn-back">อัปเดตหัวข้อ</button>
    </form>
    <div style="display:flex; gap:8px;">
        <button type="button" class="toolbar-btn btn-gold" onclick="window.print()">สั่งพิมพ์ / บันทึก PDF</button>
        <button type="button" class="toolbar-btn btn-back" onclick="window.close()">ปิดหน้าต่าง</button>
    </div>
</div>

<div class="sheet-wrap">
    <section class="a4-sheet">
        <div class="doc-top-meta">
            <span>บัญชีรายชื่อนักเรียนประจำชั้นเรียน (<?= e($roomLabel) ?>)</span>
            <span>พิมพ์เมื่อ: <?= e($printedNow) ?></span>
        </div>
        <header class="doc-header">
            <?php if ($hasLogo): ?>
                <img src="../<?= e($logoPath) ?>" alt="ตราโรงเรียน" class="doc-logo"><br>
            <?php endif; ?>
            <div class="doc-school"><?= e($s['school_name']) ?></div>
            <div class="doc-title"><?= e($headingText) ?> — ชั้น <?= e($roomLabel) ?></div>
            <div class="doc-sub">
                ภาคเรียนที่ <?= e($semester) ?> ปีการศึกษา <?= e($acadYear) ?> ·
                ครูที่ปรึกษา: <?= e(!empty($advisorNames) ? implode(' / ', $advisorNames) : '........................................') ?> ·
                จำนวนนักเรียน <?= count($students) ?> คน
            </div>
        </header>

        <table class="rost-tbl">
            <thead>
                <?php if ($mode === 'homeroom20'): ?>
                    <tr>
                        <th style="width:28px;">ที่</th>
                        <th style="width:68px;">รหัส</th>
                        <th style="width:170px;">ชื่อ - นามสกุล</th>
                        <?php for ($c = 1; $c <= 20; $c++): ?>
                            <th class="cell-box"><?= $c ?></th>
                        <?php endfor; ?>
                        <th style="width:40px;">รวม</th>
                    </tr>
                <?php elseif ($mode === 'parent_meet'): ?>
                    <tr>
                        <th style="width:30px;">ที่</th>
                        <th style="width:72px;">รหัสนักเรียน</th>
                        <th style="width:175px;">ชื่อ - นามสกุลนักเรียน</th>
                        <th style="width:155px;">ชื่อ - นามสกุลผู้ปกครอง</th>
                        <th style="width:92px;">เบอร์โทรศัพท์</th>
                        <th>ลายมือชื่อผู้ปกครอง</th>
                    </tr>
                <?php elseif ($mode === 'receipt'): ?>
                    <tr>
                        <th style="width:30px;">ที่</th>
                        <th style="width:74px;">รหัสนักเรียน</th>
                        <th style="width:190px;">ชื่อ - นามสกุลนักเรียน</th>
                        <th style="width:90px;">จำนวน / รายการ</th>
                        <th style="width:140px;">ลายมือชื่อผู้รับ</th>
                        <th>หมายเหตุ / วันที่</th>
                    </tr>
                <?php elseif ($mode === 'directory'): ?>
                    <tr>
                        <th style="width:28px;">ที่</th>
                        <th style="width:68px;">รหัส</th>
                        <th style="width:160px;">ชื่อ - นามสกุล (ชื่อเล่น)</th>
                        <th style="width:92px;">เบอร์นักเรียน</th>
                        <th style="width:150px;">ผู้ปกครอง / ความสัมพันธ์</th>
                        <th style="width:96px;">เบอร์ผู้ปกครอง</th>
                        <th>ที่อยู่ปัจจุบัน</th>
                        <th style="width:130px;">สุขภาพ / มาร์คดูแล</th>
                    </tr>
                <?php else: ?>
                    <tr>
                        <th style="width:30px;">ที่</th>
                        <th style="width:70px;">รหัส</th>
                        <th style="width:185px;">ชื่อ - นามสกุล</th>
                        <?php for ($c = 1; $c <= 10; $c++): ?>
                            <th style="width:32px;"><?= $c ?></th>
                        <?php endfor; ?>
                        <th style="width:48px;">รวม</th>
                    </tr>
                <?php endif; ?>
            </thead>
            <tbody>
                <?php if (empty($students)): ?>
                    <tr><td colspan="24" class="tc" style="padding:20px; color:var(--muted);">ยังไม่มีรายชื่อนักเรียนในห้องนี้</td></tr>
                <?php else: ?>
                    <?php foreach ($students as $i => $st): ?>
                        <?php
                        $sid  = (string)$st['student_id'];
                        $prof = $profiles[$sid] ?? [];
                        ?>
                        <?php if ($mode === 'homeroom20'): ?>
                            <tr>
                                <td class="tc"><?= $i + 1 ?></td>
                                <td class="tc"><?= e($sid) ?></td>
                                <td><?= e($st['student_name']) ?></td>
                                <?php for ($c = 1; $c <= 20; $c++): ?><td>&nbsp;</td><?php endfor; ?>
                                <td>&nbsp;</td>
                            </tr>
                        <?php elseif ($mode === 'parent_meet'): ?>
                            <tr style="height:26px;">
                                <td class="tc"><?= $i + 1 ?></td>
                                <td class="tc"><?= e($sid) ?></td>
                                <td><?= e($st['student_name']) ?></td>
                                <td><?= e((string)($prof['parent_name'] ?? '')) ?></td>
                                <td class="tc"><?= e((string)($prof['parent_phone'] ?? '')) ?></td>
                                <td>&nbsp;</td>
                            </tr>
                        <?php elseif ($mode === 'receipt'): ?>
                            <tr style="height:26px;">
                                <td class="tc"><?= $i + 1 ?></td>
                                <td class="tc"><?= e($sid) ?></td>
                                <td><?= e($st['student_name']) ?></td>
                                <td>&nbsp;</td>
                                <td>&nbsp;</td>
                                <td>&nbsp;</td>
                            </tr>
                        <?php elseif ($mode === 'directory'): ?>
                            <?php
                            $nick  = trim((string)($prof['nickname'] ?? ''));
                            $pName = trim((string)($prof['parent_name'] ?? ''));
                            $pRel  = trim((string)($prof['parent_relation'] ?? ''));
                            $hlth  = trim((string)($prof['health_allergies'] ?? ''));
                            $csum  = trim((string)($prof['care_summary'] ?? ''));
                            $tag   = strtolower((string)($prof['care_tag'] ?? 'normal'));
                            $notes = [];
                            if ($tag !== 'normal') $notes[] = homeroom_care_tag_meta($tag)['short'];
                            if ($csum !== '') $notes[] = $csum;
                            if ($hlth !== '') $notes[] = 'สุขภาพ: ' . $hlth;
                            ?>
                            <tr>
                                <td class="tc"><?= $i + 1 ?></td>
                                <td class="tc"><?= e($sid) ?></td>
                                <td><?= e($st['student_name']) ?><?= $nick !== '' ? ' (' . e($nick) . ')' : '' ?></td>
                                <td class="tc"><?= e((string)($prof['phone'] ?? '-')) ?></td>
                                <td><?= e($pName !== '' ? ($pName . ($pRel !== '' ? " ({$pRel})" : '')) : '-') ?></td>
                                <td class="tc"><strong><?= e((string)($prof['parent_phone'] ?? '-')) ?></strong></td>
                                <td style="font-size:8.8pt;"><?= e((string)($prof['address'] ?? '-')) ?></td>
                                <td style="font-size:8.8pt;"><?= e(!empty($notes) ? implode(' · ', $notes) : '-') ?></td>
                            </tr>
                        <?php else: ?>
                            <tr>
                                <td class="tc"><?= $i + 1 ?></td>
                                <td class="tc"><?= e($sid) ?></td>
                                <td><?= e($st['student_name']) ?></td>
                                <?php for ($c = 1; $c <= 10; $c++): ?><td>&nbsp;</td><?php endfor; ?>
                                <td>&nbsp;</td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if (!empty($advisorList)): ?>
            <div class="sig-row" style="grid-template-columns:repeat(<?= min(3, count($advisorList)) ?>, 1fr);">
                <?php foreach ($advisorList as $advItem): ?>
                    <div>
                        <div class="sig-line">ลงชื่อ ....................................................</div>
                        <div>( <?= e($advItem['name']) ?> )</div>
                        <div><?= e($advItem['role']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="sig-row" style="grid-template-columns:1fr;">
                <div>
                    <div class="sig-line">ลงชื่อ ....................................................</div>
                    <div>( .................................................... )</div>
                    <div>ครูที่ปรึกษาประจำชั้น</div>
                </div>
            </div>
        <?php endif; ?>
    </section>
</div>

</body>
</html>

