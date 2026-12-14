<?php
/**
 * แบบรายงานผลการพัฒนาคุณภาพผู้เรียนรายบุคคล (ปพ.6) ขนาด A4
 * รองรับพิมพ์รายบุคคล (?student_id=...) หรือพิมพ์ทั้งห้อง (?level=...&room=...) 1 คนต่อ 1 หน้า A4
 * เข้าใช้งานได้โดย ครูที่ปรึกษาประจำห้อง หรือ ผู้ดูแลระบบฝ่ายวิชาการ
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$isAdmin   = is_admin_logged_in();
$isTeacher = is_teacher_logged_in();
if (!$isAdmin && !$isTeacher) {
    require_teacher('../');
}

$teacher   = current_teacher();
$pdo       = db();
$s         = get_settings();
$defTerm   = current_academic_term();

$semester  = trim((string)($_GET['semester'] ?? $defTerm['semester'])) ?: $defTerm['semester'];
$acadYear  = trim((string)($_GET['year'] ?? $defTerm['academic_year'])) ?: $defTerm['academic_year'];
$studentId = trim((string)($_GET['student_id'] ?? ''));
$level     = trim((string)($_GET['level'] ?? ''));
$room      = trim((string)($_GET['room'] ?? ''));

// หากพิมพ์รายบุคคล ให้ดึงระดับชั้น/ห้องของนักเรียนคนนั้นก่อนตรวจสิทธิ์
if ($studentId !== '') {
    $stLookup = $pdo->prepare('SELECT level, room FROM students WHERE student_id = :sid LIMIT 1');
    $stLookup->execute([':sid' => $studentId]);
    $stMeta = $stLookup->fetch();
    if (!$stMeta) {
        exit('ไม่พบข้อมูลนักเรียนรหัสนี้ในระบบ');
    }
    $level = (string)$stMeta['level'];
    $room  = (string)$stMeta['room'];
}

if ($level === '') {
    if ($isTeacher && $teacher) {
        $hrs = get_teacher_homeroom_classes((string)$teacher['teacher_code']);
        if (!empty($hrs)) {
            $level    = (string)$hrs[0]['class_level'];
            $room     = (string)$hrs[0]['room'];
            $semester = (string)$hrs[0]['semester'];
            $acadYear = (string)$hrs[0]['academic_year'];
        }
    }
}

if ($level === '') {
    exit('กรุณาระบุระดับชั้นและห้องเรียนที่ต้องการพิมพ์ ปพ.6');
}

// ตรวจสอบสิทธิ์ (Admin พิมพ์ได้ทุกห้อง, ครูพิมพ์ได้เฉพาะห้องที่เป็นครูที่ปรึกษา)
if (!$isAdmin) {
    $tCode = $teacher ? (string)$teacher['teacher_code'] : '';
    if (!is_teacher_homeroom_for($tCode, $level, $room)) {
        http_response_code(403);
        exit('ไม่มีสิทธิ์พิมพ์ ปพ.6 ของห้องเรียนนี้ (อนุญาตเฉพาะครูที่ปรึกษาประจำห้องและฝ่ายวิชาการ)');
    }
}

$analytics = get_homeroom_analytics($level, $room, $semester, $acadYear, $studentId !== '' ? $studentId : null);
$students  = $analytics['students'];
$advisors  = $analytics['advisors'];

if (empty($students)) {
    exit('ไม่พบรายชื่อนักเรียนในเงื่อนไขที่เลือก');
}

$advisorList  = [];
$advisorNames = [];
foreach ($advisors as $ad) {
    $nm = trim((string)$ad['teacher_name']);
    if ($nm !== '') {
        $advisorNames[] = $nm;
        $advisorList[]  = [
            'name' => $nm,
            'role' => trim((string)($ad['advisor_role'] ?? '')) ?: 'ครูที่ปรึกษาประจำชั้น',
        ];
    }
}
$advisorDisp  = !empty($advisorNames) ? implode(' / ', $advisorNames) : '..................................................';
$primaryAdv   = !empty($advisorNames) ? $advisorNames[0] : '';
$multiAdvisor = count($advisorList) >= 2;

$logoPath     = trim((string)($s['school_logo'] ?? ''));
$hasLogo      = ($logoPath !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath)));
$signerName   = trim((string)($s['report_signer_name'] ?? ''));
$signerTitle  = trim((string)($s['report_signer_title'] ?? 'หัวหน้ากลุ่มบริหารงานวิชาการ'));
$directorName = trim((string)($s['report_director_name'] ?? ''));
$directorTitle = trim((string)($s['report_director_title'] ?? 'ผู้อำนวยการสถานศึกษา'));
$printedNow   = format_thai_datetime(date('Y-m-d H:i:s'));
$roomLabel    = $level . ($room !== '' ? '/' . $room : '');
$docTitle     = count($students) === 1
    ? ('ปพ.6 — ' . $students[0]['student_name'] . ' (' . $students[0]['student_id'] . ')')
    : ('ปพ.6 ทั้งห้อง ชั้น ' . $roomLabel . ' (' . count($students) . ' คน)');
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
        :root {
            --ink: #0F172A;
            --navy: #1B3B6F;
            --gold: #B68A1E;
            --muted: #475569;
            --line: #334155;
            --soft: #F1F5F9;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #DCE3EC;
            color: var(--ink);
            font-family: 'Sarabun', Tahoma, sans-serif;
            font-size: 11pt;
            line-height: 1.35;
        }
        .toolbar {
            position: sticky; top: 0; z-index: 20;
            background: #102A54; color: #fff;
            padding: 10px 20px; border-bottom: 3px solid #C9A227;
            display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
            font-family: 'Sarabun', Tahoma, sans-serif; font-size: 13.5px;
        }
        .toolbar-btn {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 7px 14px; border-radius: 6px; border: 0; cursor: pointer;
            font-family: inherit; font-size: 13px; font-weight: 700; text-decoration: none;
        }
        .btn-gold { background: #C9A227; color: #1A1200; }
        .btn-back { background: rgba(255,255,255,0.16); color: #fff; }
        .sheet-wrap {
            padding: 18px 10px 40px;
            overflow-x: auto;
        }
        .a4-sheet {
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto 22px;
            background: #fff;
            padding: 11mm 13mm 12mm;
            box-shadow: 0 12px 32px rgba(15,23,42,0.22);
            page-break-after: always;
            break-after: page;
            font-family: 'THSarabunScaled', 'TH SarabunPSK', 'TH Sarabun New', 'Sarabun', Tahoma, sans-serif;
        }
        .a4-sheet:last-child { page-break-after: auto; break-after: auto; }
        .doc-top-meta {
            display: flex; justify-content: space-between; font-size: 9pt; color: var(--muted);
            margin-bottom: 2px;
        }
        .doc-header {
            text-align: center;
            border-bottom: 2px solid var(--navy);
            padding-bottom: 6px;
            margin-bottom: 8px;
        }
        .doc-logo { width: 46px; height: 46px; object-fit: contain; margin-bottom: 2px; }
        .doc-school { font-size: 15pt; font-weight: 700; color: var(--navy); line-height: 1.2; }
        .doc-title { font-size: 12.5pt; font-weight: 700; margin-top: 2px; }
        .doc-sub { font-size: 10.5pt; color: var(--muted); }

        table.info-tbl, table.grade-tbl, table.eval-tbl {
            width: 100%; border-collapse: collapse; margin-bottom: 7px;
        }
        table.info-tbl td {
            border: 1px solid #94A3B8; padding: 3px 7px; font-size: 10.2pt;
        }
        table.info-tbl td.lbl { background: var(--soft); font-weight: 700; color: var(--navy); width: 17%; }

        table.grade-tbl th, table.grade-tbl td {
            border: 1px solid var(--line); padding: 3px 5px; font-size: 9.8pt; vertical-align: middle;
        }
        table.grade-tbl thead th {
            background: #E8EEF7; color: var(--navy); font-weight: 700; text-align: center;
        }
        .tc { text-align: center; }
        .tr { text-align: right; }
        .fail-cell { color: #B91C1C; font-weight: 700; background: #FEF2F2; }

        .sec-title {
            font-size: 10.5pt; font-weight: 700; color: var(--navy);
            margin: 6px 0 4px;
        }
        table.eval-tbl th, table.eval-tbl td {
            border: 1px solid var(--line); padding: 3.5px 6px; font-size: 9.8pt;
        }
        table.eval-tbl th { background: #E8EEF7; color: var(--navy); font-weight: 700; }

        .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 7px; }
        .comment-box {
            border: 1px solid var(--line); padding: 6px 8px; min-height: 46px; font-size: 9.8pt;
        }
        .comment-box .box-head { font-weight: 700; color: var(--navy); margin-bottom: 3px; font-size: 10pt; }

        .sig-grid {
            display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px;
            margin-top: 12px; text-align: center; font-size: 9.8pt;
        }
        .sig-grid-multi {
            display: grid; gap: 6px 14px;
            margin-top: 10px; text-align: center; font-size: 9.6pt;
        }
        .sig-line { margin-top: 20px; }
        .sig-grid-multi .sig-line { margin-top: 16px; }
        .parent-box {
            margin-top: 8px; border: 1px solid var(--line); padding: 6px 10px; font-size: 9.8pt;
        }
        @page { size: A4 portrait; margin: 0; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none !important; }
            .sheet-wrap { padding: 0; overflow: visible; }
            .a4-sheet { margin: 0; box-shadow: none; width: 210mm; min-height: 297mm; }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <div>
        <strong><?= e($docTitle) ?></strong> · ภาคเรียนที่ <?= e($semester) ?>/<?= e($acadYear) ?>
    </div>
    <div style="display:flex; gap:8px;">
        <button type="button" class="toolbar-btn btn-gold" onclick="window.print()">สั่งพิมพ์ / บันทึก PDF (<?= count($students) ?> หน้า A4)</button>
        <button type="button" class="toolbar-btn btn-back" onclick="window.close()">ปิดหน้าต่าง</button>
    </div>
</div>

<div class="sheet-wrap">
<?php foreach ($students as $idx => $st): ?>
    <?php
    $pp6     = $st['pp6'];
    $gList   = $st['grades'];
    $stRoom  = $st['level'] . ($st['room'] !== '' ? '/' . $st['room'] : '');
    ?>
    <section class="a4-sheet">
        <div class="doc-top-meta">
            <span>แบบรายงานผลการพัฒนาคุณภาพผู้เรียนรายบุคคล (ปพ.6)</span>
            <span>พิมพ์เมื่อ: <?= e($printedNow) ?></span>
        </div>

        <header class="doc-header">
            <?php if ($hasLogo): ?>
                <img src="../<?= e($logoPath) ?>" alt="ตราโรงเรียน" class="doc-logo"><br>
            <?php endif; ?>
            <div class="doc-school"><?= e($s['school_name']) ?></div>
            <div class="doc-title">แบบรายงานผลการพัฒนาคุณภาพผู้เรียนรายบุคคล (ปพ.6)</div>
            <div class="doc-sub">ภาคเรียนที่ <?= e($semester) ?> ปีการศึกษา <?= e($acadYear) ?></div>
        </header>

        <!-- ส่วนที่ 1: ข้อมูลนักเรียน -->
        <table class="info-tbl">
            <tr>
                <td class="lbl">ชื่อ - นามสกุล</td>
                <td style="width:35%;"><strong><?= e($st['student_name']) ?></strong></td>
                <td class="lbl">รหัสนักเรียน</td>
                <td><strong><?= e($st['student_id']) ?></strong></td>
            </tr>
            <tr>
                <td class="lbl">ระดับชั้น / ห้อง</td>
                <td>ชั้น <strong><?= e($stRoom) ?></strong> (เลขที่ <?= $idx + 1 ?>)</td>
                <td class="lbl">ครูที่ปรึกษา</td>
                <td><?= e($advisorDisp) ?></td>
            </tr>
        </table>

        <!-- ส่วนที่ 2: ผลการเรียนรายวิชา -->
        <div class="sec-title">1. ผลการเรียนรายวิชาประจำภาคเรียนที่ <?= e($semester) ?>/<?= e($acadYear) ?></div>
        <table class="grade-tbl">
            <thead>
                <tr>
                    <th style="width:30px;">ที่</th>
                    <th style="width:68px;">รหัสวิชา</th>
                    <th>ชื่อรายวิชา</th>
                    <th style="width:62px;">ประเภท</th>
                    <th style="width:46px;">หน่วยกิต</th>
                    <th style="width:52px;">คะแนนรวม</th>
                    <th style="width:56px;">ผลการเรียน</th>
                    <th style="width:58px;">เวลาเรียน</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($gList)): ?>
                    <tr><td colspan="8" class="tc" style="padding:14px; color:var(--muted);">ยังไม่มีข้อมูลผลการเรียนรายวิชาในภาคเรียนนี้</td></tr>
                <?php else: ?>
                    <?php foreach ($gList as $gi => $gr): ?>
                        <tr>
                            <td class="tc"><?= $gi + 1 ?></td>
                            <td class="tc"><strong><?= e($gr['subject_code']) ?></strong></td>
                            <td><?= e($gr['subject_name']) ?></td>
                            <td class="tc"><?= e($gr['subject_type'] ?: 'พื้นฐาน') ?></td>
                            <td class="tc"><?= rtrim(rtrim(number_format((float)$gr['credits'], 1), '0'), '.') ?></td>
                            <td class="tc"><?= format_score_num((float)$gr['total_score']) ?></td>
                            <td class="tc <?= $gr['is_fail'] ? 'fail-cell' : '' ?>"><strong><?= e($gr['grade_code']) ?></strong></td>
                            <td class="tc <?= ($gr['att_pct'] !== null && $gr['att_pct'] < 80) ? 'fail-cell' : '' ?>">
                                <?= $gr['att_pct'] !== null ? number_format((float)$gr['att_pct'], 0) . '%' : '-' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr style="background:#F8FAFC; font-weight:700;">
                    <td colspan="4" class="tr">สรุปผลการเรียนประจำภาคเรียนที่ <?= e($semester) ?>/<?= e($acadYear) ?></td>
                    <td class="tc"><?= format_score_num((float)$st['reg_credits']) ?></td>
                    <td colspan="3" class="tc">
                        ได้ <?= format_score_num((float)$st['earned_credits']) ?> นก. ·
                        GPA = <span style="color:var(--navy);"><?= $st['gpa'] !== null ? number_format((float)$st['gpa'], 2) : '-' ?></span> ·
                        GPAX = <span style="color:var(--navy);"><?= $st['gpax'] !== null ? number_format((float)$st['gpax'], 2) : '-' ?></span>
                    </td>
                </tr>
            </tfoot>
        </table>

        <!-- ส่วนที่ 3 & 4: เวลาเรียน + ผลการประเมินตามหลักสูตร สพฐ. -->
        <div class="two-col">
            <div>
                <div class="sec-title">2. ผลการประเมินตามหลักสูตรแกนกลางฯ</div>
                <table class="eval-tbl">
                    <thead>
                        <tr><th>รายการประเมิน</th><th style="width:78px;" class="tc">ผลการประเมิน</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>การอ่าน คิดวิเคราะห์ และเขียน</td><td class="tc"><strong><?= e((string)$pp6['reading_level']) ?></strong></td></tr>
                        <tr><td>คุณลักษณะอันพึงประสงค์ (8 ประการ)</td><td class="tc"><strong><?= e((string)$pp6['char_level']) ?></strong></td></tr>
                        <tr><td>กิจกรรมแนะแนว</td><td class="tc"><strong><?= e((string)$pp6['act_guidance']) ?></strong></td></tr>
                        <tr><td>กิจกรรมนักเรียน (ชุมนุม / ลูกเสือฯ)</td><td class="tc"><strong><?= e((string)$pp6['act_club']) ?></strong></td></tr>
                        <tr><td>กิจกรรมเพื่อสังคมและสาธารณประโยชน์</td><td class="tc"><strong><?= e((string)$pp6['act_social']) ?></strong></td></tr>
                    </tbody>
                </table>
            </div>

            <div>
                <div class="sec-title">3. สรุปเวลาเรียนและการติดตามผล</div>
                <table class="eval-tbl">
                    <thead>
                        <tr><th>รายการเวลาเรียน</th><th style="width:78px;" class="tc">จำนวน</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>จำนวนคาบที่บันทึกทั้งหมด</td><td class="tc"><strong><?= number_format((int)$st['att_total']) ?></strong> คาบ</td></tr>
                        <tr><td>มาเรียน / มาสาย</td><td class="tc"><?= (int)$st['att_present'] ?> / <?= (int)$st['att_late'] ?> คาบ</td></tr>
                        <tr><td>ลา / ขาดเรียน</td><td class="tc"><?= (int)$st['att_leave'] ?> / <strong style="<?= $st['att_absent'] > 0 ? 'color:#B91C1C;' : '' ?>"><?= (int)$st['att_absent'] ?></strong> คาบ</td></tr>
                        <tr><td>ร้อยละเวลาเรียนรวม</td><td class="tc"><strong><?= $st['overall_att_pct'] !== null ? number_format((float)$st['overall_att_pct'], 1) . '%' : '-' ?></strong></td></tr>
                        <tr>
                            <td>สถานะรายวิชา 0 / ร / มส.</td>
                            <td class="tc <?= !empty($st['fail_list']) ? 'fail-cell' : '' ?>">
                                <strong><?= !empty($st['fail_list']) ? ('ติด ' . count($st['fail_list']) . ' วิชา') : 'ผ่านทุกรายวิชา' ?></strong>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ส่วนที่ 5: ความเห็นครูที่ปรึกษา -->
        <div class="comment-box">
            <div class="box-head">4. ความคิดเห็นและข้อเสนอแนะของครูที่ปรึกษา</div>
            <div>
                <?php if (trim((string)$pp6['advisor_comment']) !== ''): ?>
                    <?= nl2br(e((string)$pp6['advisor_comment'])) ?>
                <?php elseif (!empty($st['fail_list'])): ?>
                    ขอให้ผู้ปกครองช่วยติดตามให้นักเรียนติดต่อครูประจำวิชาเพื่อดำเนินการแก้ผลการเรียน (0/ร/มส.) จำนวน <?= count($st['fail_list']) ?> รายวิชา ให้แล้วเสร็จตามกำหนดของสถานศึกษา
                <?php else: ?>
                    นักเรียนมีความตั้งใจเรียนและปฏิบัติตนตามระเบียบของสถานศึกษาได้ดี ขอให้รักษามาตรฐานและพัฒนาตนเองอย่างต่อเนื่อง
                <?php endif; ?>
            </div>
        </div>

        <!-- ช่องลงนามทางการ (รองรับครูที่ปรึกษา 1 คน หรือ 2+ คนอัตโนมัติ) -->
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
                    <div>( <?= e($primaryAdv !== '' ? $primaryAdv : '............................................') ?> )</div>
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

        <!-- ส่วนรับทราบของผู้ปกครอง -->
        <div class="parent-box">
            <div style="font-weight:700; color:var(--navy); margin-bottom:4px;">5. การรับทราบและความคิดเห็นของผู้ปกครอง</div>
            <div style="margin-bottom:6px;">ความคิดเห็นผู้ปกครอง: ...................................................................................................................................................................</div>
            <div style="display:flex; justify-content:space-between; align-items:flex-end; margin-top:10px; gap:12px;">
                <span>[ &nbsp; ] รับทราบผลการเรียนเรียบร้อยแล้ว</span>
                <span>ลงชื่อ .......................................................... ผู้ปกครอง &nbsp;&nbsp; วันที่ ......../......../..........</span>
            </div>
        </div>
    </section>
<?php endforeach; ?>
</div>

</body>
</html>

