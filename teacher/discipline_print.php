<?php
/**
 * ศูนย์พิมพ์เอกสารทางการฝ่ายกิจการนักเรียน / ฝ่ายปกครอง (ขนาด A4)
 * รองรับ 3 โหมด:
 *  - room_report     : รายงานสรุปพฤติกรรม การมาเรียน และคะแนนความประพฤติรายห้อง (ครูที่ปรึกษาพิมพ์ส่งฝ่ายกิจการนักเรียน/ปกครองได้!)
 *  - student_conduct : ใบรายงานประวัติคะแนนความประพฤติรายบุคคล (แสดงทุกเหตุผลที่เพิ่ม/หัก)
 *  - parent_summon   : หนังสือเชิญผู้ปกครองอย่างเป็นทางการ
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$isAdmin   = is_admin_logged_in();
$isTeacher = is_teacher_logged_in();
if (!$isAdmin && !$isTeacher) {
    require_teacher('../');
}

$teacher   = current_teacher();
$tCode     = $teacher ? (string)$teacher['teacher_code'] : '';
$isSA      = $isAdmin || is_teacher_student_affairs($tCode);
$pdo       = db();
$s         = get_settings();
$defTerm   = current_academic_term();
$condCfg   = conduct_config();
$deptName  = $condCfg['dept_name'];
$headName  = $condCfg['head_name'];

$mode      = trim((string)($_GET['mode'] ?? 'room_report'));
if (!in_array($mode, ['room_report', 'student_conduct', 'parent_summon'], true)) {
    $mode = 'room_report';
}
$semester  = trim((string)($_GET['semester'] ?? $defTerm['semester'])) ?: $defTerm['semester'];
$acadYear  = trim((string)($_GET['year'] ?? $defTerm['academic_year'])) ?: $defTerm['academic_year'];
$studentId = trim((string)($_GET['student_id'] ?? ''));
$level     = trim((string)($_GET['level'] ?? ''));
$room      = trim((string)($_GET['room'] ?? ''));

// พารามิเตอร์นัดหมายสำหรับหนังสือเชิญผู้ปกครอง
$meetDate  = trim((string)($_GET['meet_date'] ?? ''));
$meetTime  = trim((string)($_GET['meet_time'] ?? '09:00 น.'));
$meetPlace = trim((string)($_GET['meet_place'] ?? ('ห้อง' . $deptName)));
$docNo     = trim((string)($_GET['doc_no'] ?? ('กน.' . $acadYear . '/' . date('md'))));

if ($studentId !== '') {
    $stLk = $pdo->prepare('SELECT student_id, student_name, level, room FROM students WHERE student_id = :sid LIMIT 1');
    $stLk->execute([':sid' => $studentId]);
    $stuSingle = $stLk->fetch();
    if (!$stuSingle) {
        exit('ไม่พบข้อมูลนักเรียนรหัสนี้ในระบบ');
    }
    $level = (string)$stuSingle['level'];
    $room  = (string)$stuSingle['room'];
} else {
    $stuSingle = null;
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

if ($level === '') {
    exit('กรุณาระบุนักเรียนหรือระดับชั้น/ห้องเรียนที่ต้องการพิมพ์รายงาน');
}

// ตรวจสิทธิ์: Admin / ครูฝ่ายกิจการนักเรียนพิมพ์ได้ทุกห้อง, ครูที่ปรึกษาพิมพ์ได้เฉพาะห้องในที่ปรึกษา
if (!$isSA && !is_teacher_homeroom_for($tCode, $level, $room)) {
    http_response_code(403);
    exit("ไม่มีสิทธิ์พิมพ์เอกสารนี้ (อนุญาตเฉพาะครูที่ปรึกษาประจำห้อง {$deptName} และฝ่ายวิชาการ)");
}

// ดึงครูที่ปรึกษาประจำห้อง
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

$logoPath      = trim((string)($s['school_logo'] ?? ''));
$hasLogo       = ($logoPath !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath)));
$directorName  = trim((string)($s['report_director_name'] ?? ''));
$directorTitle = trim((string)($s['report_director_title'] ?? 'ผู้อำนวยการสถานศึกษา'));
$printedNow    = format_thai_datetime(date('Y-m-d H:i:s'));
$roomLabel     = $level . ($room !== '' ? '/' . $room : '');

if ($mode === 'room_report') {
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
    $conductMap   = get_students_conduct_batch($roomIds, $semester, $acadYear, true, false);
    $careSum      = get_homeroom_care_summary($roomIds, $semester, $acadYear);
    $docTitle     = "รายงานความประพฤติเสนอ{$deptName} ชั้น {$roomLabel}";
} else {
    if (!$stuSingle) {
        exit('กรุณาระบุรหัสนักเรียนสำหรับเอกสารรายบุคคล');
    }
    $conductSingle = get_student_conduct_summary((string)$stuSingle['student_id'], $semester, $acadYear, false);
    $pStmt = $pdo->prepare('SELECT * FROM student_profiles WHERE student_id = :sid LIMIT 1');
    $pStmt->execute([':sid' => (string)$stuSingle['student_id']]);
    $stuProf = $pStmt->fetch() ?: [];
    $docTitle = $mode === 'parent_summon'
        ? ("หนังสือเชิญผู้ปกครอง — " . $stuSingle['student_name'])
        : ("ใบรายงานคะแนนความประพฤติ — " . $stuSingle['student_name']);
}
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
        <?= render_print_font_face() ?>
        :root { --ink:#0F172A; --navy:#1B3B6F; --muted:#475569; --line:#334155; --soft:#F1F5F9; }
        * { box-sizing:border-box; }
        body { margin:0; background:#DCE3EC; color:var(--ink); font-family:'Sarabun','THSarabunScaled',Tahoma,sans-serif; font-size:11pt; line-height:1.4; }
        .toolbar {
            position:sticky; top:0; z-index:20; background:#102A54; color:#fff;
            padding:10px 18px; border-bottom:3px solid #C9A227;
            display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;
        }
        .toolbar input { padding:5px 8px; border-radius:6px; border:0; font-family:inherit; font-size:12.5px; }
        .toolbar-btn { padding:7px 14px; border-radius:6px; border:0; cursor:pointer; font-family:inherit; font-size:13px; font-weight:700; }
        .btn-gold { background:#C9A227; color:#1A1200; }
        .btn-back { background:rgba(255,255,255,0.16); color:#fff; }
        .sheet-wrap { padding:18px 10px 40px; overflow-x:auto; }
        .a4-sheet { width:210mm; min-height:297mm; margin:0 auto; background:#fff; padding:12mm 14mm; box-shadow:0 12px 32px rgba(15,23,42,0.22); }
        .doc-top-meta { display:flex; justify-content:space-between; font-size:8.8pt; color:var(--muted); margin-bottom:2px; }
        .doc-header { text-align:center; border-bottom:2px solid var(--navy); padding-bottom:6px; margin-bottom:10px; }
        .doc-logo { width:46px; height:46px; object-fit:contain; margin-bottom:2px; }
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
        .sig-line { margin-top:22px; }
        .letter-body { font-size:11.5pt; line-height:1.55; margin-top:8px; }
        .indent { text-indent: 14mm; margin: 6px 0; }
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
    <?php if ($mode === 'parent_summon'): ?>
        <form method="get" action="discipline_print.php" style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; font-size:12.5px;">
            <input type="hidden" name="mode" value="parent_summon">
            <input type="hidden" name="student_id" value="<?= e($studentId) ?>">
            <input type="hidden" name="semester" value="<?= e($semester) ?>">
            <input type="hidden" name="year" value="<?= e($acadYear) ?>">
            <span>เลขที่หนังสือ:</span>
            <input type="text" name="doc_no" value="<?= e($docNo) ?>" style="width:110px;">
            <span>วันนัด:</span>
            <input type="date" name="meet_date" value="<?= e($meetDate) ?>">
            <span>เวลา:</span>
            <input type="text" name="meet_time" value="<?= e($meetTime) ?>" style="width:85px;">
            <span>สถานที่:</span>
            <input type="text" name="meet_place" value="<?= e($meetPlace) ?>" style="width:155px;">
            <button type="submit" class="toolbar-btn btn-back">อัปเดตนัดหมาย</button>
        </form>
    <?php else: ?>
        <div><strong><?= e($docTitle) ?></strong> · ภาคเรียน <?= e($semester) ?>/<?= e($acadYear) ?></div>
    <?php endif; ?>
    <div style="display:flex; gap:8px;">
        <button type="button" class="toolbar-btn btn-gold" onclick="window.print()">สั่งพิมพ์ / บันทึก PDF</button>
        <button type="button" class="toolbar-btn btn-back" onclick="window.close()">ปิดหน้าต่าง</button>
    </div>
</div>

<div class="sheet-wrap">
    <section class="a4-sheet">
        <div class="doc-top-meta">
            <span><?= e($deptName) ?> · <?= e($s['school_name']) ?></span>
            <span>พิมพ์เมื่อ: <?= e($printedNow) ?></span>
        </div>

        <header class="doc-header">
            <?php if ($hasLogo): ?>
                <img src="../<?= e($logoPath) ?>" alt="ตราโรงเรียน" class="doc-logo"><br>
            <?php endif; ?>
            <div class="doc-school"><?= e($s['school_name']) ?></div>
            <?php if ($mode === 'room_report'): ?>
                <div class="doc-title">แบบรายงานสรุปพฤติกรรม การมาเรียน และคะแนนความประพฤตินักเรียน (เสนอ<?= e($deptName) ?>)</div>
                <div class="doc-sub">
                    ระดับชั้น <?= e($roomLabel) ?> · ภาคเรียนที่ <?= e($semester) ?> ปีการศึกษา <?= e($acadYear) ?> ·
                    ครูที่ปรึกษา: <?= e(!empty($advisorNames) ? implode(' / ', $advisorNames) : '-') ?>
                </div>
            <?php elseif ($mode === 'student_conduct'): ?>
                <div class="doc-title">ใบรายงานคะแนนความประพฤติและประวัติการเพิ่ม–หักคะแนนรายบุคคล</div>
                <div class="doc-sub"><?= e($deptName) ?> · ภาคเรียนที่ <?= e($semester) ?> ปีการศึกษา <?= e($acadYear) ?></div>
            <?php else: ?>
                <div class="doc-title">หนังสือเชิญผู้ปกครองนักเรียน (<?= e($deptName) ?>)</div>
                <div class="doc-sub">ที่ <?= e($docNo) ?> · วันที่ <?= e(format_thai_date(date('Y-m-d'))) ?></div>
            <?php endif; ?>
        </header>

        <?php if ($mode === 'room_report'): ?>
            <div style="font-size:9.6pt; margin-bottom:6px; padding:5px 8px; background:var(--soft); border:1px solid #CBD5E1;">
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
                        $sid = (string)$st['student_id'];
                        $c   = $conductMap[$sid];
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

            <!-- ช่องลงนาม: ครูที่ปรึกษา (1 หรือ 2+ คน) + หัวหน้าฝ่ายกิจการนักเรียน/ปกครอง + ผู้อำนวยการ -->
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

        <?php elseif ($mode === 'student_conduct'): ?>
            <table class="rep-tbl">
                <tr>
                    <td style="width:18%; background:var(--soft); font-weight:700;">ชื่อ - นามสกุล</td>
                    <td style="width:34%;"><strong><?= e($stuSingle['student_name']) ?></strong></td>
                    <td style="width:18%; background:var(--soft); font-weight:700;">รหัสนักเรียน / ชั้น</td>
                    <td><strong><?= e($stuSingle['student_id']) ?></strong> · ชั้น <?= e($roomLabel) ?></td>
                </tr>
                <tr>
                    <td style="background:var(--soft); font-weight:700;">คะแนนตั้งต้น / เพิ่ม / หัก</td>
                    <td>ตั้งต้น <?= (int)$conductSingle['base_score'] ?> · เพิ่ม <span class="ok-txt">+<?= (int)$conductSingle['total_bonus'] ?></span> · หัก <span class="danger-txt">-<?= (int)$conductSingle['total_deduct'] ?></span></td>
                    <td style="background:var(--soft); font-weight:700;">คะแนนคงเหลือ</td>
                    <td><strong style="font-size:13pt; color:<?= e($conductSingle['level_meta']['color']) ?>;"><?= (int)$conductSingle['current_score'] ?> คะแนน</strong> (<?= e($conductSingle['level_meta']['label']) ?>)</td>
                </tr>
            </table>

            <table class="rep-tbl">
                <thead>
                    <tr>
                        <th style="width:32px;">ที่</th>
                        <th style="width:88px;">วันที่</th>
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
                    <div>( <?= e($stuProf['parent_name'] ?? '............................................') ?> )</div>
                    <div>ผู้ปกครองรับทราบ</div>
                </div>
            </div>

        <?php else: ?>
            <!-- โหมด 3: หนังสือเชิญผู้ปกครองทางการ -->
            <div class="letter-body">
                <div><strong>เรื่อง</strong> &nbsp;&nbsp;ขอเชิญผู้ปกครองพบเพื่อร่วมปรึกษาหารือและดูแลช่วยเหลือนักเรียน</div>
                <div><strong>เรียน</strong> &nbsp;&nbsp;ผู้ปกครองของ <strong><?= e($stuSingle['student_name']) ?></strong> (รหัส <?= e($stuSingle['student_id']) ?> · นักเรียนชั้น <?= e($roomLabel) ?>)</div>

                <p class="indent">
                    ด้วยทาง<?= e($s['school_name']) ?> โดย<?= e($deptName) ?>ร่วมกับครูที่ปรึกษาประจำชั้น <?= e($roomLabel) ?>
                    ได้ติดตามดูแลความประพฤติและการมาเรียนของ <strong><?= e($stuSingle['student_name']) ?></strong>
                    ในภาคเรียนที่ <?= e($semester) ?> ปีการศึกษา <?= e($acadYear) ?> พบว่าปัจจุบันนักเรียนมีคะแนนความประพฤติคงเหลือ
                    <strong><?= (int)$conductSingle['current_score'] ?> คะแนน</strong> (จากคะแนนตั้งต้น <?= (int)$conductSingle['base_score'] ?> คะแนน · ถูกหักรวม <?= (int)$conductSingle['total_deduct'] ?> คะแนน<?= $conductSingle['truant_cnt'] > 0 ? ' · มีประวัติหนีเรียน ' . (int)$conductSingle['truant_cnt'] . ' ครั้ง' : '' ?>)
                    ดังรายละเอียดต่อไปนี้
                </p>

                <table class="rep-tbl">
                    <thead>
                        <tr>
                            <th style="width:32px;">ที่</th>
                            <th style="width:92px;">วันที่</th>
                            <th>เหตุผล / พฤติกรรมที่บันทึก</th>
                            <th style="width:68px;">คะแนน</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $negItems = array_values(array_filter($conductSingle['items'], fn($x) => $x['points'] < 0));
                        if (empty($negItems)):
                        ?>
                            <tr><td colspan="4" class="tc" style="padding:12px; color:var(--muted);">ขอเชิญผู้ปกครองร่วมหารือแนวทางการส่งเสริมและดูแลช่วยเหลือนักเรียน</td></tr>
                        <?php else: ?>
                            <?php foreach (array_slice($negItems, 0, 12) as $ni => $it): ?>
                                <tr>
                                    <td class="tc"><?= $ni + 1 ?></td>
                                    <td class="tc"><?= e(format_thai_date((string)$it['date'])) ?></td>
                                    <td><?= e($it['reason']) ?><?= $it['detail'] !== '' ? ' — ' . e($it['detail']) : '' ?></td>
                                    <td class="tc danger-txt"><?= (int)$it['points'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

                <p class="indent">
                    ในการนี้ ทางโรงเรียนจึงขอเรียนเชิญท่านผู้ปกครองมาพบครูที่ปรึกษาและ<?= e($deptName) ?>
                    ในวัน<strong><?= $meetDate !== '' ? e(format_thai_date_weekday($meetDate)) : '..........................................................' ?></strong>
                    เวลา <strong><?= e($meetTime ?: '........................') ?></strong>
                    ณ <strong><?= e($meetPlace ?: ('ห้อง' . $deptName)) ?></strong>
                    เพื่อร่วมกันหาแนวทางแก้ไขและส่งเสริมพฤติกรรมของนักเรียนให้ดียิ่งขึ้นต่อไป
                </p>

                <p class="indent">จึงเรียนมาเพื่อโปรดทราบและขอขอบคุณในความร่วมมือมา ณ โอกาสนี้</p>
            </div>

            <div class="sig-grid" style="margin-top:26px;">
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
                    <div>( <?= e($directorName !== '' ? $directorName : '............................................') ?> )</div>
                    <div><?= e($directorTitle) ?></div>
                </div>
            </div>
        <?php endif; ?>
    </section>
</div>

</body>
</html>
