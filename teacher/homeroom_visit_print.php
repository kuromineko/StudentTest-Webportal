<?php
/**
 * แบบบันทึกข้อมูลนักเรียนรายบุคคลและการเยี่ยมบ้าน (ขนาด A4 มาตรฐาน สพฐ.)
 * รองรับพิมพ์รายครั้ง (?visit_id=...), รายบุคคล (?student_id=...), หรือทั้งห้อง (?level=...&room=...)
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

$visitId   = isset($_GET['visit_id']) ? (int)$_GET['visit_id'] : 0;
$studentId = trim((string)($_GET['student_id'] ?? ''));
$level     = trim((string)($_GET['level'] ?? ''));
$room      = trim((string)($_GET['room'] ?? ''));
$semester  = trim((string)($_GET['semester'] ?? $defTerm['semester'])) ?: $defTerm['semester'];
$acadYear  = trim((string)($_GET['year'] ?? $defTerm['academic_year'])) ?: $defTerm['academic_year'];

$specificVisit = null;
if ($visitId > 0) {
    $vs = $pdo->prepare('SELECT * FROM student_home_visits WHERE id = :id LIMIT 1');
    $vs->execute([':id' => $visitId]);
    $specificVisit = $vs->fetch() ?: null;
    if (!$specificVisit) {
        exit('ไม่พบข้อมูลการเยี่ยมบ้านที่ระบุ');
    }
    $studentId = (string)$specificVisit['student_id'];
    $semester  = (string)$specificVisit['semester'] ?: $semester;
    $acadYear  = (string)$specificVisit['academic_year'] ?: $acadYear;
}

if ($studentId !== '') {
    $stLk = $pdo->prepare('SELECT student_id, student_name, level, room FROM students WHERE student_id = :sid LIMIT 1');
    $stLk->execute([':sid' => $studentId]);
    $stMeta = $stLk->fetch();
    if (!$stMeta) {
        exit('ไม่พบข้อมูลนักเรียนรหัสนี้ในระบบ');
    }
    $level    = (string)$stMeta['level'];
    $room     = (string)$stMeta['room'];
    $students = [$stMeta];
} else {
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
        exit('กรุณาระบุนักเรียนหรือห้องเรียนที่ต้องการพิมพ์แบบบันทึกเยี่ยมบ้าน');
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
}

if (empty($students)) {
    exit('ไม่พบรายชื่อนักเรียนในเงื่อนไขที่เลือก');
}

if (!$isAdmin) {
    $tCode = $teacher ? (string)$teacher['teacher_code'] : '';
    if (!is_teacher_homeroom_for($tCode, $level, $room)) {
        http_response_code(403);
        exit('ไม่มีสิทธิ์พิมพ์เอกสารเยี่ยมบ้านของห้องเรียนนี้');
    }
}

$stuIds = array_map(fn($r) => (string)$r['student_id'], $students);
$ph     = implode(',', array_fill(0, count($stuIds), '?'));

$profiles = [];
$pStmt = $pdo->prepare("SELECT * FROM student_profiles WHERE student_id IN ({$ph})");
$pStmt->execute($stuIds);
foreach ($pStmt->fetchAll() as $pr) {
    $profiles[(string)$pr['student_id']] = $pr;
}

$latestVisits = [];
if ($specificVisit) {
    $latestVisits[$studentId] = $specificVisit;
} else {
    $vStmt = $pdo->prepare("SELECT * FROM student_home_visits WHERE student_id IN ({$ph}) ORDER BY visit_date DESC, id DESC");
    $vStmt->execute($stuIds);
    foreach ($vStmt->fetchAll() as $vr) {
        $sidKey = (string)$vr['student_id'];
        if (!isset($latestVisits[$sidKey])) {
            $latestVisits[$sidKey] = $vr;
        }
    }
}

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

$visitTypeLabels = [
    'onsite'      => 'เยี่ยมบ้านจริง',
    'online'      => 'เยี่ยมบ้านออนไลน์ / วิดีโอคอล',
    'parent_meet' => 'พบผู้ปกครองที่โรงเรียน',
];

$logoPath      = trim((string)($s['school_logo'] ?? ''));
$hasLogo       = ($logoPath !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath)));
$directorName  = trim((string)($s['report_director_name'] ?? ''));
$directorTitle = trim((string)($s['report_director_title'] ?? 'ผู้อำนวยการสถานศึกษา'));
$printedNow    = format_thai_datetime(date('Y-m-d H:i:s'));
$roomLabel     = $level . ($room !== '' ? '/' . $room : '');
$docTitle      = count($students) === 1
    ? ('แบบบันทึกประวัติและเยี่ยมบ้าน — ' . $students[0]['student_name'])
    : ('แบบบันทึกเยี่ยมบ้านทั้งห้อง ชั้น ' . $roomLabel . ' (' . count($students) . ' คน)');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($docTitle) ?> — <?= e($s['school_name']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        <?php render_print_font_face(); ?>
        :root { --ink:#0F172A; --navy:#1B3B6F; --muted:#475569; --line:#334155; --soft:#F1F5F9; }
        * { box-sizing: border-box; }
        body { margin:0; background:#DCE3EC; color:var(--ink); font-family:'Sarabun',Tahoma,sans-serif; font-size:10.8pt; line-height:1.45; }
        .toolbar {
            position:sticky; top:0; z-index:20; background:#102A54; color:#fff;
            padding:10px 20px; border-bottom:3px solid #C9A227;
            display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;
        }
        .toolbar-btn { padding:7px 14px; border-radius:6px; border:0; cursor:pointer; font-family:inherit; font-size:13px; font-weight:700; }
        .btn-gold { background:#C9A227; color:#1A1200; }
        .btn-back { background:rgba(255,255,255,0.16); color:#fff; }
        .sheet-wrap { padding:18px 10px 40px; overflow-x:auto; }
        .a4-sheet {
            width:210mm; min-height:297mm; margin:0 auto 22px; background:#fff;
            padding:11mm 13mm 12mm; box-shadow:0 12px 32px rgba(15,23,42,0.22);
            page-break-after:always; break-after:page;
            font-family:'THSarabunScaled','TH SarabunPSK','TH Sarabun New','Sarabun',Tahoma,sans-serif;
        }
        .a4-sheet:last-child { page-break-after:auto; break-after:auto; }
        .doc-top-meta { display:flex; justify-content:space-between; font-size:8.8pt; color:var(--muted); margin-bottom:2px; }
        .doc-header { text-align:center; border-bottom:2px solid var(--navy); padding-bottom:6px; margin-bottom:9px; }
        .doc-logo { width:44px; height:44px; object-fit:contain; margin-bottom:2px; }
        .doc-school { font-size:15pt; font-weight:700; color:var(--navy); line-height:1.2; }
        .doc-title { font-size:12.5pt; font-weight:700; margin-top:2px; }
        .doc-sub { font-size:10.2pt; color:var(--muted); }
        .sec-title { font-size:10.6pt; font-weight:700; color:var(--navy); margin:8px 0 4px; }
        table.form-tbl { width:100%; border-collapse:collapse; margin-bottom:6px; }
        table.form-tbl td { border:1px solid #94A3B8; padding:4px 7px; font-size:10pt; vertical-align:top; }
        table.form-tbl td.lbl { background:var(--soft); font-weight:700; color:var(--navy); width:21%; }
        .photo-box {
            border:1px solid #94A3B8; padding:8px; text-align:center; margin-top:6px;
            min-height:110px; display:flex; flex-direction:column; align-items:center; justify-content:center;
        }
        .photo-box img { max-width:100%; max-height:175px; object-fit:contain; border-radius:4px; }
        .sig-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-top:14px; text-align:center; font-size:9.6pt; }
        .sig-grid-multi { display:grid; gap:6px 14px; margin-top:12px; text-align:center; font-size:9.5pt; }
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
    <div><strong><?= e($docTitle) ?></strong> · ภาคเรียน <?= e($semester) ?>/<?= e($acadYear) ?></div>
    <div style="display:flex; gap:8px;">
        <button type="button" class="toolbar-btn btn-gold" onclick="window.print()">สั่งพิมพ์ / บันทึก PDF (<?= count($students) ?> หน้า A4)</button>
        <button type="button" class="toolbar-btn btn-back" onclick="window.close()">ปิดหน้าต่าง</button>
    </div>
</div>

<div class="sheet-wrap">
<?php
$emptyProf = [
    'nickname'          => '',
    'gender'            => '',
    'birth_date'        => '',
    'blood_type'        => '',
    'phone'             => '',
    'address'           => '',
    'parent_name'       => '',
    'parent_relation'   => '',
    'parent_phone'      => '',
    'parent_occupation' => '',
    'family_status'     => '',
    'household_income'  => '',
    'travel_method'     => '',
    'health_allergies'  => '',
    'special_talent'    => '',
    'care_tag'          => 'normal',
    'care_summary'      => '',
];
foreach ($students as $idx => $st): ?>
    <?php
    $sid   = (string)$st['student_id'];
    $prof  = array_merge($emptyProf, $profiles[$sid] ?? []);
    $hv    = $latestVisits[$sid] ?? null;
    $stRm  = $st['level'] . ($st['room'] !== '' ? '/' . $st['room'] : '');
    $tag   = strtolower((string)($prof['care_tag'] ?? 'normal'));
    $tMeta = homeroom_care_tag_meta($tag);
    ?>
    <section class="a4-sheet">
        <div class="doc-top-meta">
            <span>แบบบันทึกประวัตินักเรียนและการเยี่ยมบ้าน (ระบบดูแลช่วยเหลือนักเรียน)</span>
            <span>พิมพ์เมื่อ: <?= e($printedNow) ?></span>
        </div>
        <header class="doc-header">
            <?php if ($hasLogo): ?>
                <img src="../<?= e($logoPath) ?>" alt="ตราโรงเรียน" class="doc-logo"><br>
            <?php endif; ?>
            <div class="doc-school"><?= e($s['school_name']) ?></div>
            <div class="doc-title">แบบบันทึกข้อมูลนักเรียนรายบุคคลและการเยี่ยมบ้าน</div>
            <div class="doc-sub">ภาคเรียนที่ <?= e($semester) ?> ปีการศึกษา <?= e($acadYear) ?> · ชั้น <?= e($stRm) ?></div>
        </header>

        <div class="sec-title">ส่วนที่ 1 : ข้อมูลพื้นฐานนักเรียนและผู้ปกครอง</div>
        <table class="form-tbl">
            <tr>
                <td class="lbl">ชื่อ - นามสกุล</td>
                <td style="width:33%;"><strong><?= e($st['student_name']) ?></strong><?= !empty($prof['nickname']) ? ' (' . e($prof['nickname']) . ')' : '' ?></td>
                <td class="lbl">รหัสนักเรียน / ชั้น</td>
                <td><strong><?= e($sid) ?></strong> · ชั้น <?= e($stRm) ?></td>
            </tr>
            <tr>
                <td class="lbl">วันเกิด / หมู่เลือด</td>
                <td><?= !empty($prof['birth_date']) ? e(format_thai_date((string)$prof['birth_date'])) : '...........................' ?> · หมู่ <?= e($prof['blood_type'] ?: '.......') ?></td>
                <td class="lbl">เบอร์โทรนักเรียน</td>
                <td><?= e($prof['phone'] ?: '..................................') ?></td>
            </tr>
            <tr>
                <td class="lbl">ที่อยู่ปัจจุบัน</td>
                <td colspan="3"><?= e($prof['address'] ?: '........................................................................................................................................') ?></td>
            </tr>
            <tr>
                <td class="lbl">ชื่อผู้ปกครอง</td>
                <td><?= e($prof['parent_name'] ?: '..................................') ?> (<?= e($prof['parent_relation'] ?: 'ผู้ปกครอง') ?>)</td>
                <td class="lbl">เบอร์โทรผู้ปกครอง</td>
                <td><strong><?= e($prof['parent_phone'] ?: '..................................') ?></strong></td>
            </tr>
            <tr>
                <td class="lbl">อาชีพ / รายได้ครัวเรือน</td>
                <td><?= e($prof['parent_occupation'] ?: '..................') ?> / <?= e($prof['household_income'] ?: '..................') ?></td>
                <td class="lbl">การพักอาศัย / การเดินทาง</td>
                <td><?= e($prof['family_status'] ?: '..................') ?> · <?= e($prof['travel_method'] ?: '..................') ?></td>
            </tr>
            <tr>
                <td class="lbl">โรคประจำตัว / แพ้ยา</td>
                <td><?= e($prof['health_allergies'] ?: 'ไม่มี') ?></td>
                <td class="lbl">ความสามารถ / กลุ่มดูแล</td>
                <td><?= e($prof['special_talent'] ?: '-') ?> · <strong><?= e($tMeta['short']) ?></strong></td>
            </tr>
        </table>

        <div class="sec-title">ส่วนที่ 2 : บันทึกผลการเยี่ยมบ้านนักเรียน</div>
        <table class="form-tbl">
            <tr>
                <td class="lbl">วันที่เยี่ยมบ้าน</td>
                <td style="width:33%;"><?= $hv ? e(format_thai_date((string)$hv['visit_date'])) : 'วันที่ ........ เดือน ...................... พ.ศ. ..........' ?></td>
                <td class="lbl">รูปแบบการเยี่ยม</td>
                <td><?= $hv ? e($visitTypeLabels[(string)$hv['visit_type']] ?? (string)$hv['visit_type']) : '[  ] เยี่ยมบ้านจริง   [  ] ออนไลน์   [  ] พบที่โรงเรียน' ?></td>
            </tr>
            <tr>
                <td class="lbl">ผู้ปกครองที่พบ</td>
                <td><?= e($hv ? ($hv['met_person'] ?: '-') : '....................................................') ?></td>
                <td class="lbl">สภาพเศรษฐกิจครอบครัว</td>
                <td><?= e($hv ? ($hv['economic_status'] ?: '-') : '[  ] เพียงพอ   [  ] พอใช้   [  ] ขัดสน') ?></td>
            </tr>
            <tr>
                <td class="lbl">สภาพบ้าน / แวดล้อม</td>
                <td colspan="3"><?= e($hv ? ($hv['home_environment'] ?: '-') : '........................................................................................................................................') ?></td>
            </tr>
            <tr>
                <td class="lbl">ความสัมพันธ์ครอบครัว</td>
                <td colspan="3"><?= e($hv ? ($hv['family_relationship'] ?: '-') : '........................................................................................................................................') ?></td>
            </tr>
            <tr>
                <td class="lbl">พฤติกรรม / หน้าที่ที่บ้าน</td>
                <td colspan="3"><?= e($hv ? ($hv['student_duty'] ?: '-') : '........................................................................................................................................') ?></td>
            </tr>
            <tr>
                <td class="lbl">ผลคัดกรอง 4 กลุ่ม สพฐ.</td>
                <td><strong><?= e($hv ? ($hv['risk_screening'] ?: 'กลุ่มปกติ') : '[  ] ปกติ  [  ] เสี่ยง  [  ] มีปัญหา  [  ] พิเศษ') ?></strong></td>
                <td class="lbl">ความต้องการช่วยเหลือ</td>
                <td><?= e($hv ? ($hv['needs_help'] ?: 'ไม่มี') : '....................................................') ?></td>
            </tr>
            <tr>
                <td class="lbl">สรุปผลและข้อเสนอแนะ</td>
                <td colspan="3" style="min-height:46px;">
                    <?= $hv && trim((string)$hv['summary_note']) !== '' ? nl2br(e((string)$hv['summary_note'])) : '........................................................................................................................................<br>........................................................................................................................................' ?>
                </td>
            </tr>
        </table>

        <div class="sec-title">ส่วนที่ 3 : ภาพถ่ายประกอบการเยี่ยมบ้าน</div>
        <div class="photo-box">
            <?php if ($hv && !empty($hv['photo_file'])): ?>
                <img src="homeroom_media.php?file=<?= rawurlencode((string)$hv['photo_file']) ?>" alt="ภาพถ่ายการเยี่ยมบ้าน">
                <div style="font-size:9pt; color:var(--muted); margin-top:4px;">ภาพถ่ายการเยี่ยมบ้านนักเรียน วันที่ <?= e(format_thai_date((string)$hv['visit_date'])) ?></div>
            <?php else: ?>
                <div style="color:var(--muted); font-size:9.5pt;">(พื้นที่ติดภาพถ่ายการเยี่ยมบ้านนักเรียนกับผู้ปกครอง)</div>
            <?php endif; ?>
        </div>

        <!-- ช่องลงนาม (ผู้ปกครอง + ครูที่ปรึกษา 1 หรือ 2+ คน + ผู้อำนวยการ) -->
        <?php if (count($advisorList) >= 2): ?>
            <div class="sig-grid-multi" style="grid-template-columns:repeat(<?= min(3, count($advisorList)) ?>, 1fr);">
                <?php foreach ($advisorList as $advItem): ?>
                    <div>
                        <div class="sig-line">ลงชื่อ ....................................................</div>
                        <div>( <?= e($advItem['name']) ?> )</div>
                        <div><?= e($advItem['role']) ?> / ผู้เยี่ยมบ้าน</div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="sig-grid-multi" style="grid-template-columns:repeat(2, 1fr); margin-top:6px;">
                <div>
                    <div class="sig-line">ลงชื่อ ....................................................</div>
                    <div>( <?= e($prof['parent_name'] ?: '............................................') ?> )</div>
                    <div>ผู้ปกครองนักเรียน</div>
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
                    <div>( <?= e($prof['parent_name'] ?: '............................................') ?> )</div>
                    <div>ผู้ปกครองนักเรียน</div>
                </div>
                <div>
                    <div class="sig-line">ลงชื่อ ....................................................</div>
                    <div>( <?= e(!empty($advisorList) ? $advisorList[0]['name'] : '............................................') ?> )</div>
                    <div>ครูที่ปรึกษา / ผู้เยี่ยมบ้าน</div>
                </div>
                <div>
                    <div class="sig-line">ลงชื่อ ....................................................</div>
                    <div>( <?= e($directorName !== '' ? $directorName : '............................................') ?> )</div>
                    <div><?= e($directorTitle) ?></div>
                </div>
            </div>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
</div>

</body>
</html>

