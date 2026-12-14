<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/spreadsheet.php';

$teacher    = require_teacher('../');
$pdo        = db();
$tCode      = (string)$teacher['teacher_code'];
$homerooms  = get_teacher_homeroom_classes($tCode);

if (empty($homerooms)) {
    set_flash('info', 'ท่านยังไม่ได้รับการกำหนดให้เป็นครูที่ปรึกษาประจำห้อง กรุณาแจ้งฝ่ายวิชาการกำหนดที่เมนู "กำหนดครูที่ปรึกษาประจำห้อง"');
    redirect('index.php');
}

// เลือกห้องในที่ปรึกษาจาก ?hr_id=ID
$hrId = isset($_GET['hr_id']) ? (int)$_GET['hr_id'] : (int)$homerooms[0]['id'];
$activeHr = $homerooms[0];
foreach ($homerooms as $hr) {
    if ((int)$hr['id'] === $hrId) {
        $activeHr = $hr;
        break;
    }
}

$hrId       = (int)$activeHr['id'];
$classLevel = (string)$activeHr['class_level'];
$room       = (string)$activeHr['room'];
$semester   = trim((string)($_GET['semester'] ?? $activeHr['semester'])) ?: (string)$activeHr['semester'];
$acadYear   = trim((string)($_GET['year'] ?? $activeHr['academic_year'])) ?: (string)$activeHr['academic_year'];
$roomLabel  = $classLevel . ($room !== '' ? '/' . $room : '');
$baseUrl    = 'homeroom.php?hr_id=' . $hrId . '&semester=' . rawurlencode($semester) . '&year=' . rawurlencode($acadYear);
$now        = date('Y-m-d H:i:s');

// ===================== บันทึกผลประเมิน ปพ.6 ประจำห้อง (POST) =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect($baseUrl);
    }

    $action = (string)($_POST['action'] ?? '');
    if ($action === 'save_pp6_assessments') {
        $posted = $_POST['pp6'] ?? [];
        $validLevels = ['ดีเยี่ยม', 'ดี', 'ผ่าน', 'ไม่ผ่าน'];
        $validPass   = ['ผ่าน', 'ไม่ผ่าน'];

        $upStmt = $pdo->prepare('
            INSERT INTO student_pp6_assessments
                (semester, academic_year, student_id, class_level, room, reading_level, char_level, act_guidance, act_club, act_social, advisor_comment, recorded_by, updated_at)
            VALUES (:s, :y, :sid, :lv, :rm, :rd, :ch, :ag, :ac, :as, :cmt, :by, :dt)
            ON CONFLICT(semester, academic_year, student_id) DO UPDATE SET
                class_level     = excluded.class_level,
                room            = excluded.room,
                reading_level   = excluded.reading_level,
                char_level      = excluded.char_level,
                act_guidance    = excluded.act_guidance,
                act_club        = excluded.act_club,
                act_social      = excluded.act_social,
                advisor_comment = excluded.advisor_comment,
                recorded_by     = excluded.recorded_by,
                updated_at      = excluded.updated_at
        ');

        $savedCnt = 0;
        $pdo->beginTransaction();
        try {
            if (is_array($posted)) {
                foreach ($posted as $sid => $d) {
                    if (!is_array($d)) continue;
                    $sidClean = trim((string)$sid);
                    if ($sidClean === '') continue;

                    $rd  = trim((string)($d['reading'] ?? 'ดีเยี่ยม'));
                    $ch  = trim((string)($d['char'] ?? 'ดีเยี่ยม'));
                    $ag  = trim((string)($d['guidance'] ?? 'ผ่าน'));
                    $ac  = trim((string)($d['club'] ?? 'ผ่าน'));
                    $as  = trim((string)($d['social'] ?? 'ผ่าน'));
                    $cmt = trim((string)($d['comment'] ?? ''));

                    if (!in_array($rd, $validLevels, true)) $rd = 'ดีเยี่ยม';
                    if (!in_array($ch, $validLevels, true)) $ch = 'ดีเยี่ยม';
                    if (!in_array($ag, $validPass, true))   $ag = 'ผ่าน';
                    if (!in_array($ac, $validPass, true))   $ac = 'ผ่าน';
                    if (!in_array($as, $validPass, true))   $as = 'ผ่าน';

                    $upStmt->execute([
                        ':s'   => $semester,
                        ':y'   => $acadYear,
                        ':sid' => $sidClean,
                        ':lv'  => $classLevel,
                        ':rm'  => $room,
                        ':rd'  => $rd,
                        ':ch'  => $ch,
                        ':ag'  => $ag,
                        ':ac'  => $ac,
                        ':as'  => $as,
                        ':cmt' => $cmt,
                        ':by'  => $tCode,
                        ':dt'  => $now,
                    ]);
                    $savedCnt++;
                }
            }
            $pdo->commit();
            set_flash('success', "บันทึกผลการประเมิน ปพ.6 และความเห็นครูที่ปรึกษาชั้น {$roomLabel} เรียบร้อยแล้ว ({$savedCnt} คน) พร้อมพิมพ์ใบ ปพ.6 ทันที");
        } catch (Throwable $ex) {
            $pdo->rollBack();
            set_flash('error', 'บันทึกไม่สำเร็จ: ' . $ex->getMessage());
        }
        redirect($baseUrl);
    }
}

$analytics = get_homeroom_analytics($classLevel, $room, $semester, $acadYear);
$students  = $analytics['students'];
$alerts    = $analytics['alerts'];
$stuIdsAll = array_map(fn($r) => (string)$r['student_id'], $students);
$careSum   = get_homeroom_care_summary($stuIdsAll, $semester, $acadYear);

// ส่งออก Excel ทำเนียบนักเรียน + ผู้ปกครอง + มาร์คดูแล + เยี่ยมบ้าน
if (isset($_GET['export']) && $_GET['export'] === 'directory_xlsx') {
    $xlRows = [];
    foreach ($students as $i => $st) {
        $sid  = (string)$st['student_id'];
        $prof = $careSum['profiles'][$sid] ?? [];
        $lg   = $careSum['logs'][$sid] ?? ['total_cnt' => 0, 'behavior_score' => 100];
        $vs   = $careSum['visits'][$sid] ?? ['year_cnt' => 0, 'last_visit_date' => ''];
        $tag  = homeroom_care_tag_meta((string)($prof['care_tag'] ?? 'normal'))['short'];
        $xlRows[] = [
            (string)($i + 1),
            $sid,
            (string)$st['student_name'],
            (string)($prof['nickname'] ?? ''),
            (string)($prof['phone'] ?? ''),
            (string)($prof['parent_name'] ?? ''),
            (string)($prof['parent_phone'] ?? ''),
            (string)($prof['address'] ?? ''),
            (string)($prof['health_allergies'] ?? ''),
            $tag,
            (string)($prof['care_summary'] ?? ''),
            (string)$lg['behavior_score'],
            $vs['year_cnt'] > 0 ? ('เยี่ยมแล้ว (' . $vs['last_visit_date'] . ')') : 'ยังไม่เยี่ยม',
            $st['gpa'] !== null ? number_format((float)$st['gpa'], 2) : '-',
        ];
    }
    $safeRoom = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $roomLabel);
    StSpreadsheet::downloadXlsx("homeroom_directory_{$safeRoom}_{$semester}_{$acadYear}.xlsx", [[
        'name'    => 'ทำเนียบห้องที่ปรึกษา',
        'headers' => ['ที่', 'รหัส', 'ชื่อ - นามสกุล', 'ชื่อเล่น', 'เบอร์นักเรียน', 'ผู้ปกครอง', 'เบอร์ผู้ปกครอง', 'ที่อยู่', 'สุขภาพ/แพ้', 'มาร์คกลุ่มดูแล', 'หมายเหตุมาร์ค', 'คะแนนประพฤติ', 'เยี่ยมบ้าน', 'GPA'],
        'rows'    => $xlRows,
        'widths'  => [6, 13, 24, 11, 15, 22, 16, 32, 18, 14, 22, 13, 18, 9],
    ]]);
}

// ส่งออก Excel รายงานกลุ่มเสี่ยง (0/ร/มส และเวลาเรียน <80%)
if (isset($_GET['export']) && $_GET['export'] === 'risk_xlsx') {
    $xlRows = [];
    $seq = 1;
    foreach ($alerts as $al) {
        $failTexts = [];
        foreach ($al['fail_list'] as $fl) {
            $failTexts[] = "{$fl['subject_code']} {$fl['subject_name']} ({$fl['grade_code']} · {$fl['total_score']} คะแนน · ครู{$fl['teacher_name']})";
        }
        $attTexts = [];
        foreach ($al['att_risks'] as $ar) {
            $attTexts[] = "{$ar['subject_code']} {$ar['subject_name']} (เข้าเรียน {$ar['pct']}% · ขาด {$ar['cnt_absent']} คาบ)";
        }
        $xlRows[] = [
            (string)$seq++,
            (string)$al['student_id'],
            (string)$al['student_name'],
            $al['level'] . ($al['room'] !== '' ? '/' . $al['room'] : ''),
            $al['gpa'] !== null ? number_format((float)$al['gpa'], 2) : '-',
            !empty($failTexts) ? implode('; ', $failTexts) : '-',
            !empty($attTexts) ? implode('; ', $attTexts) : '-',
        ];
    }
    $safeRoom = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $roomLabel);
    StSpreadsheet::downloadXlsx("homeroom_alerts_{$safeRoom}_{$semester}_{$acadYear}.xlsx", [[
        'name'    => 'แจ้งเตือน 0 ร มส และเวลาเรียน',
        'headers' => ['ที่', 'รหัสนักเรียน', 'ชื่อ - นามสกุล', 'ชั้น/ห้อง', 'GPA', 'รายวิชาที่ติด 0 / ร / มส.', 'รายวิชาที่เวลาเรียนไม่พอ (<80%)'],
        'rows'    => $xlRows,
        'widths'  => [7, 15, 28, 11, 10, 48, 44],
    ]]);
}

$roomParams    = 'level=' . rawurlencode($classLevel)
    . '&room=' . rawurlencode($room)
    . '&semester=' . rawurlencode($semester)
    . '&year=' . rawurlencode($acadYear);
$pp6RoomHref   = 'pp6_print.php?' . $roomParams;
$rosterHref    = 'homeroom_roster_print.php?' . $roomParams;
$visitRoomHref = 'homeroom_visit_print.php?' . $roomParams;
$discRoomHref  = 'discipline_print.php?mode=room_report&' . $roomParams;
$meetRoomHref  = 'discipline_print.php?mode=parent_meeting&scope=room&' . $roomParams;
$saDeptName    = student_affairs_dept_name();
$hrAttHref     = 'homeroom_attendance.php?hr_id=' . $hrId . '&semester=' . rawurlencode($semester) . '&year=' . rawurlencode($acadYear);

render_teacher_layout_start("ระบบครูที่ปรึกษา ชั้น {$roomLabel} — แจ้งเตือน 0/ร/มส & ดูแลช่วยเหลือนักเรียน", 'homeroom');
?>

<!-- แถบเลือกห้องในที่ปรึกษา + ปุ่มเครื่องมือครูที่ปรึกษาครบชุด -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <form method="get" action="homeroom.php" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <label class="form-label" style="margin:0;">ห้องในที่ปรึกษา:</label>
            <select name="hr_id" class="form-control" style="width:auto; min-width:210px;" onchange="this.form.submit()">
                <?php foreach ($homerooms as $hr): ?>
                    <?php $lbl = $hr['class_level'] . ($hr['room'] !== '' ? '/' . $hr['room'] : ''); ?>
                    <option value="<?= (int)$hr['id'] ?>" <?= (int)$hr['id'] === $hrId ? 'selected' : '' ?>>
                        ชั้น <?= e($lbl) ?> (ภาคเรียน <?= e($hr['semester']) ?>/<?= e($hr['academic_year']) ?> · <?= (int)$hr['student_count'] ?> คน)
                    </option>
                <?php endforeach; ?>
            </select>
            <span class="badge badge-fair"><?= e($activeHr['advisor_role']) ?></span>
            <?php if (count($analytics['advisors']) >= 2): ?>
                <span style="font-size:12.5px; color:var(--text-muted);">
                    ครูที่ปรึกษาประจำห้อง (<?= count($analytics['advisors']) ?> คน):
                    <strong><?= e(implode(' / ', array_map(fn($a) => (string)$a['teacher_name'], $analytics['advisors']))) ?></strong>
                </span>
            <?php endif; ?>
        </form>

        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="<?= e($hrAttHref) ?>" class="btn btn-success btn-sm">
                <?= svg_icon('check_circle', 14) ?> เช็คชื่อโฮมรูม
            </a>
            <a href="<?= e($rosterHref) ?>" target="_blank" class="btn btn-secondary btn-sm">
                <?= svg_icon('list', 14) ?> พิมพ์รายชื่อ / ประชุมผู้ปกครอง
            </a>
            <a href="<?= e($visitRoomHref) ?>" target="_blank" class="btn btn-secondary btn-sm">
                <?= svg_icon('home', 14) ?> แบบเยี่ยมบ้านทั้งห้อง
            </a>
            <a href="<?= e($discRoomHref) ?>" target="_blank" class="btn btn-secondary btn-sm">
                <?= svg_icon('shield', 14) ?> พิมพ์รายงานส่ง<?= e($saDeptName) ?>
            </a>
            <a href="<?= e($meetRoomHref) ?>" target="_blank" class="btn btn-secondary btn-sm">
                <?= svg_icon('document', 14) ?> หนังสือประชุมผู้ปกครอง (+ใบตอบรับ)
            </a>
            <a href="<?= e($baseUrl) ?>&export=directory_xlsx" class="btn btn-secondary btn-sm">
                <?= svg_icon('excel', 14) ?> ทำเนียบห้อง (Excel)
            </a>
            <?php if (!empty($alerts)): ?>
                <a href="<?= e($baseUrl) ?>&export=risk_xlsx" class="btn btn-warning btn-sm">
                    <?= svg_icon('excel', 14) ?> กลุ่มเสี่ยง (Excel)
                </a>
            <?php endif; ?>
            <a href="<?= e($pp6RoomHref) ?>" target="_blank" class="btn btn-primary btn-sm">
                <?= svg_icon('print', 14) ?> พิมพ์ ปพ.6 ทั้งห้อง
            </a>
        </div>
    </div>
</div>

<!-- การ์ดสรุป 4 ด้านประจำห้อง -->
<div class="stats-grid" style="margin-bottom:20px;">
    <div class="stat-card">
        <div class="stat-icon blue"><?= svg_icon('users', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format((int)$analytics['total_students']) ?></div>
            <div class="stat-label">นักเรียนในที่ปรึกษา (ชั้น <?= e($roomLabel) ?>)</div>
        </div>
    </div>
    <div class="stat-card" style="<?= $analytics['fail_stu_count'] > 0 ? 'border-color:#FCA5A5; background:#FEF2F2;' : '' ?>">
        <div class="stat-icon" style="<?= $analytics['fail_stu_count'] > 0 ? 'background:#FEE2E2; color:#B91C1C;' : '' ?>"><?= svg_icon('alert', 24) ?></div>
        <div>
            <div class="stat-value" style="<?= $analytics['fail_stu_count'] > 0 ? 'color:#B91C1C;' : '' ?>">
                <?= number_format((int)$analytics['fail_stu_count']) ?> คน
            </div>
            <div class="stat-label">ติด 0 / ร / มส. (รวม <?= number_format((int)$analytics['fail_subj_count']) ?> รายวิชา)</div>
        </div>
    </div>
    <div class="stat-card" style="<?= $analytics['att_risk_count'] > 0 ? 'border-color:#FCD34D; background:#FFFBEB;' : '' ?>">
        <div class="stat-icon gold"><?= svg_icon('clock', 24) ?></div>
        <div>
            <div class="stat-value" style="<?= $analytics['att_risk_count'] > 0 ? 'color:#B45309;' : '' ?>">
                <?= number_format((int)$analytics['att_risk_count']) ?> คน
            </div>
            <div class="stat-label">เวลาเรียนไม่พอ (&lt;80% เสี่ยง มส.)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><?= svg_icon('award', 24) ?></div>
        <div>
            <div class="stat-value"><?= $analytics['room_avg_gpa'] !== null ? number_format((float)$analytics['room_avg_gpa'], 2) : '-' ?></div>
            <div class="stat-label">GPA เฉลี่ยประจำห้อง (<?= e($semester) ?>/<?= e($acadYear) ?>)</div>
        </div>
    </div>
</div>

<!-- แถบสรุปงานดูแลช่วยเหลือนักเรียน (มาร์คดูแล / เคสติดตาม / เยี่ยมบ้าน / ประวัติผู้ปกครอง) -->
<div class="card" style="margin-bottom:20px; background:#F8FAFC;">
    <div class="card-body" style="padding:11px 16px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; font-size:13px;">
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <strong style="color:var(--primary);"><?= svg_icon('shield', 15) ?> สถานะดูแลช่วยเหลือนักเรียน:</strong>
            <span class="badge <?= ($careSum['marked_problem_count'] + $careSum['marked_watch_count']) > 0 ? 'badge-improve' : 'badge-published' ?>">
                มาร์คเฝ้าระวัง/เร่งด่วน: <?= number_format($careSum['marked_watch_count'] + $careSum['marked_problem_count']) ?> คน
            </span>
            <span class="badge <?= $careSum['open_cases_count'] > 0 ? 'badge-fair' : 'badge-draft' ?>">
                เคสพฤติกรรม/ปรึกษาที่กำลังติดตาม: <?= number_format($careSum['open_cases_count']) ?> เคส
            </span>
            <span class="badge badge-excellent">
                เยี่ยมบ้านปี <?= e($acadYear) ?>: <?= number_format($careSum['visited_stu_count']) ?> / <?= number_format(count($students)) ?> คน
            </span>
            <span class="badge badge-draft">
                กรอกประวัติ/ผู้ปกครองแล้ว: <?= number_format($careSum['profile_filled_count']) ?> / <?= number_format(count($students)) ?> คน
            </span>
        </div>
        <?php if (!empty($students)): ?>
            <a href="homeroom_student.php?hr_id=<?= $hrId ?>&student_id=<?= rawurlencode((string)$students[0]['student_id']) ?>&semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>" class="btn btn-secondary btn-sm">
                <?= svg_icon('user', 13) ?> เปิดแฟ้มประวัตินักเรียน / บันทึกเยี่ยมบ้าน
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- กล่องแจ้งเตือนด่วน: นักเรียนกลุ่มเสี่ยง 0 / ร / มส. และเวลาเรียนไม่พอ -->
<?php if (!empty($alerts)): ?>
<div class="card" style="margin-bottom:22px; border-left:4px solid var(--danger);">
    <div class="card-header" style="background:#FEF2F2;">
        <h2 style="color:#991B1B;"><?= svg_icon('alert', 19) ?> แจ้งเตือนด่วนสำหรับครูที่ปรึกษา: นักเรียนติด 0 / ร / มส. หรือเวลาเรียนไม่พอ (<?= count($alerts) ?> คน)</h2>
        <a href="<?= e($baseUrl) ?>&export=risk_xlsx" class="btn btn-danger btn-sm"><?= svg_icon('excel', 13) ?> ดาวน์โหลดรายงานติดตาม</a>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:95px;">รหัส</th>
                    <th style="width:190px;">ชื่อ - นามสกุล</th>
                    <th>รายวิชาที่ติด 0 / ร / มส. (พร้อมชื่อครูผู้สอน)</th>
                    <th>เวลาเรียนไม่พอ (&lt;80% เสี่ยง มส.)</th>
                    <th class="text-center" style="width:110px;">พิมพ์รายคน</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($alerts as $al): ?>
                    <tr>
                        <td><strong><?= e($al['student_id']) ?></strong></td>
                        <td>
                            <strong><?= e($al['student_name']) ?></strong>
                            <div style="font-size:11.5px; color:var(--text-muted);">GPA: <?= $al['gpa'] !== null ? number_format((float)$al['gpa'], 2) : '-' ?></div>
                        </td>
                        <td>
                            <?php if (empty($al['fail_list'])): ?>
                                <span style="color:var(--text-muted); font-size:12.5px;">-</span>
                            <?php else: ?>
                                <?php foreach ($al['fail_list'] as $fl): ?>
                                    <div style="margin-bottom:4px; font-size:12.5px;">
                                        <span class="badge badge-improve" style="margin-right:4px;"><?= e($fl['grade_code']) ?></span>
                                        <strong><?= e($fl['subject_code']) ?></strong> <?= e($fl['subject_name']) ?>
                                        <span style="color:var(--text-muted);">(ได้ <?= format_score_num((float)$fl['total_score']) ?> · ครู<?= e($fl['teacher_name'] ?: '-') ?>)</span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (empty($al['att_risks'])): ?>
                                <span style="color:var(--text-muted); font-size:12.5px;">ปกติ</span>
                            <?php else: ?>
                                <?php foreach ($al['att_risks'] as $ar): ?>
                                    <div style="margin-bottom:4px; font-size:12.5px;">
                                        <span class="badge badge-pass" style="margin-right:4px;"><?= number_format((float)$ar['pct'], 1) ?>%</span>
                                        <strong><?= e($ar['subject_code']) ?></strong> <?= e($ar['subject_name']) ?>
                                        <span style="color:#B91C1C;">(ขาด <?= (int)$ar['cnt_absent'] ?> / <?= (int)$ar['total_periods'] ?> คาบ)</span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <a href="pp6_print.php?student_id=<?= rawurlencode((string)$al['student_id']) ?>&semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>" target="_blank" class="btn btn-secondary btn-sm">
                                <?= svg_icon('print', 13) ?> ปพ.6
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php else: ?>
<div class="alert alert-success" style="margin-bottom:20px;">
    <?= svg_icon('check_circle', 18) ?>
    <div><strong>ยอดเยี่ยม!</strong> ขณะนี้ยังไม่พบนักเรียนในชั้น <?= e($roomLabel) ?> ที่ติด 0 / ร / มส. หรือมีเวลาเรียนต่ำกว่าเกณฑ์ร้อยละ 80</div>
</div>
<?php endif; ?>

<!-- ตารางนักเรียนในที่ปรึกษา + ประเมินองค์ประกอบ ปพ.6 + ดู/พิมพ์ผลรายบุคคล -->
<div class="card">
    <div class="card-header" style="flex-wrap:wrap; gap:10px;">
        <h2><?= svg_icon('grade', 19) ?> ทำเนียบนักเรียน มาร์คดูแล ประเมิน ปพ.6 และพิมพ์ผลรายบุคคล ชั้น <?= e($roomLabel) ?> (<?= count($students) ?> คน)</h2>
        <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
            <button type="button" class="btn btn-primary btn-sm hr-filter-btn" data-filter="all">ทั้งหมด</button>
            <button type="button" class="btn btn-secondary btn-sm hr-filter-btn" data-filter="fail">ติด 0/ร/มส.</button>
            <button type="button" class="btn btn-secondary btn-sm hr-filter-btn" data-filter="marked">ติดมาร์คดูแล</button>
            <button type="button" class="btn btn-secondary btn-sm hr-filter-btn" data-filter="unvisited">ยังไม่เยี่ยมบ้าน</button>
            <button type="button" id="btnFillDefaultPp6" class="btn btn-secondary btn-sm">
                <?= svg_icon('check_circle', 13) ?> ตั้งค่าเริ่มต้น ปพ.6 ทุกคน
            </button>
        </div>
    </div>

    <form method="post" action="<?= e($baseUrl) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_pp6_assessments">

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width:40px;">ที่</th>
                        <th style="width:88px;">รหัส</th>
                        <th style="min-width:230px;">ชื่อ - นามสกุล · มาร์คดูแล · เยี่ยมบ้าน</th>
                        <th class="text-center" style="width:86px;">GPA / เวลา</th>
                        <th class="text-center" style="width:105px;">อ่านคิดวิเคราะห์</th>
                        <th class="text-center" style="width:105px;">คุณลักษณะฯ</th>
                        <th class="text-center" style="width:195px;">กิจกรรม (แนะแนว/ชุมนุม/สังคม)</th>
                        <th style="min-width:155px;">ความเห็นครูที่ปรึกษา</th>
                        <th class="text-center" style="width:142px;">แฟ้มดูแล / ปพ.6</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr><td colspan="9" class="text-center" style="padding:32px; color:var(--text-muted);">ยังไม่มีรายชื่อนักเรียนในห้องนี้</td></tr>
                    <?php else: ?>
                        <?php foreach ($students as $idx => $st): ?>
                            <?php
                            $sid     = (string)$st['student_id'];
                            $pp6     = $st['pp6'];
                            $hasFail = !empty($st['fail_list']);
                            $hasAtt  = !empty($st['att_risks']);
                            $prof    = $careSum['profiles'][$sid] ?? [];
                            $tag     = strtolower((string)($prof['care_tag'] ?? 'normal'));
                            $tMeta   = homeroom_care_tag_meta($tag);
                            $cSum    = trim((string)($prof['care_summary'] ?? ''));
                            $lgInfo  = $careSum['logs'][$sid] ?? ['total_cnt' => 0, 'open_cnt' => 0, 'behavior_score' => 100];
                            $vsInfo  = $careSum['visits'][$sid] ?? ['year_cnt' => 0, 'total_cnt' => 0];
                            $isVisited = ($vsInfo['year_cnt'] > 0);
                            $isMarked  = ($tag !== 'normal' || $cSum !== '' || $lgInfo['open_cnt'] > 0);
                            $stuDossierHref = 'homeroom_student.php?hr_id=' . $hrId
                                . '&student_id=' . rawurlencode($sid)
                                . '&semester=' . rawurlencode($semester)
                                . '&year=' . rawurlencode($acadYear);
                            ?>
                            <tr class="hr-stu-row"
                                data-fail="<?= ($hasFail || $hasAtt) ? '1' : '0' ?>"
                                data-marked="<?= $isMarked ? '1' : '0' ?>"
                                data-visited="<?= $isVisited ? '1' : '0' ?>"
                                style="<?= $hasFail ? 'background:#FFF5F5;' : ($tag === 'problem' ? 'background:#FFF5F5;' : ($hasAtt || $tag === 'watch' ? 'background:#FFFDF0;' : '')) ?>">
                                <td class="text-center"><?= $idx + 1 ?></td>
                                <td><strong><?= e($sid) ?></strong></td>
                                <td>
                                    <div style="display:flex; align-items:center; gap:5px; flex-wrap:wrap;">
                                        <a href="<?= e($stuDossierHref) ?>" style="font-weight:700; color:var(--primary); text-decoration:none;">
                                            <?= e($st['student_name']) ?>
                                        </a>
                                        <?php if ($tag !== 'normal'): ?>
                                            <span class="badge <?= e($tMeta['badge']) ?>" style="font-size:10.5px;"><?= e($tMeta['short']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div style="display:flex; gap:4px; flex-wrap:wrap; margin-top:3px;">
                                        <?php if ($hasFail): ?>
                                            <span class="badge badge-improve" style="font-size:10.5px;">ติด 0/ร/มส <?= count($st['fail_list']) ?> วิชา</span>
                                        <?php endif; ?>
                                        <?php if ($hasAtt): ?>
                                            <span class="badge badge-pass" style="font-size:10.5px;">เวลา &lt;80% (<?= count($st['att_risks']) ?>)</span>
                                        <?php endif; ?>
                                        <?php if ($cSum !== ''): ?>
                                            <span class="badge badge-fair" style="font-size:10.5px;"><?= e($cSum) ?></span>
                                        <?php endif; ?>
                                        <?php if ($lgInfo['open_cnt'] > 0): ?>
                                            <span class="badge badge-fair" style="font-size:10.5px;">ติดตาม <?= (int)$lgInfo['open_cnt'] ?> เคส</span>
                                        <?php elseif ($lgInfo['total_cnt'] > 0 || (int)$lgInfo['behavior_score'] !== 100): ?>
                                            <span class="badge <?= (int)$lgInfo['behavior_score'] < 80 ? 'badge-improve' : 'badge-draft' ?>" style="font-size:10.5px;">ประพฤติ <?= (int)$lgInfo['behavior_score'] ?></span>
                                        <?php endif; ?>
                                        <?php if ((int)($lgInfo['truant_cnt'] ?? 0) > 0): ?>
                                            <span class="badge badge-improve" style="font-size:10.5px;">หนีเรียน <?= (int)$lgInfo['truant_cnt'] ?></span>
                                        <?php endif; ?>
                                        <span class="badge <?= $isVisited ? 'badge-published' : 'badge-draft' ?>" style="font-size:10.5px;">
                                            <?= $isVisited ? 'เยี่ยมบ้านแล้ว' : 'ยังไม่เยี่ยมบ้าน' ?>
                                        </span>
                                    </div>
                                    <?php if (!empty($prof['parent_phone'])): ?>
                                        <div style="font-size:11px; color:var(--text-muted); margin-top:2px;">
                                            ผู้ปกครอง: <?= e((string)($prof['parent_name'] ?: '-')) ?> · โทร <?= e((string)$prof['parent_phone']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($st['grades'])): ?>
                                        <details style="margin-top:4px;">
                                            <summary style="cursor:pointer; font-size:11.5px; color:var(--secondary); font-weight:600;">ดูผลรายวิชาทั้งหมด (<?= count($st['grades']) ?>)</summary>
                                            <div style="margin-top:5px; padding:6px 8px; background:#fff; border:1px solid var(--border); border-radius:6px; font-size:11.5px;">
                                                <?php foreach ($st['grades'] as $gr): ?>
                                                    <div style="display:flex; justify-content:space-between; gap:8px; padding:2px 0; border-bottom:1px dashed var(--border);">
                                                        <span><strong><?= e($gr['subject_code']) ?></strong> <?= e($gr['subject_name']) ?></span>
                                                        <span>
                                                            <?= format_score_num((float)$gr['total_score']) ?>
                                                            <strong style="margin-left:4px; color:<?= $gr['is_fail'] ? '#B91C1C' : 'var(--primary)' ?>;">(<?= e($gr['grade_code']) ?>)</strong>
                                                        </span>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </details>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <strong style="font-size:14.5px; color:var(--primary);"><?= $st['gpa'] !== null ? number_format((float)$st['gpa'], 2) : '-' ?></strong>
                                    <div style="font-size:11px; color:<?= ($st['overall_att_pct'] !== null && $st['overall_att_pct'] < 80) ? '#B91C1C' : 'var(--text-muted)' ?>;">
                                        <?= $st['overall_att_pct'] !== null ? ('เวลา ' . number_format((float)$st['overall_att_pct'], 0) . '%') : 'ยังไม่เช็ค' ?>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <select name="pp6[<?= e($sid) ?>][reading]" class="form-control pp6-lvl" style="padding:4px 6px; font-size:12px;">
                                        <?php foreach (['ดีเยี่ยม', 'ดี', 'ผ่าน', 'ไม่ผ่าน'] as $opt): ?>
                                            <option value="<?= e($opt) ?>" <?= (string)$pp6['reading_level'] === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td class="text-center">
                                    <select name="pp6[<?= e($sid) ?>][char]" class="form-control pp6-lvl" style="padding:4px 6px; font-size:12px;">
                                        <?php foreach (['ดีเยี่ยม', 'ดี', 'ผ่าน', 'ไม่ผ่าน'] as $opt): ?>
                                            <option value="<?= e($opt) ?>" <?= (string)$pp6['char_level'] === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:4px;">
                                        <select name="pp6[<?= e($sid) ?>][guidance]" class="form-control pp6-pass" style="padding:3px 4px; font-size:11.5px;" title="กิจกรรมแนะแนว">
                                            <option value="ผ่าน" <?= (string)$pp6['act_guidance'] === 'ผ่าน' ? 'selected' : '' ?>>ผ่าน</option>
                                            <option value="ไม่ผ่าน" <?= (string)$pp6['act_guidance'] === 'ไม่ผ่าน' ? 'selected' : '' ?>>ไม่ผ่าน</option>
                                        </select>
                                        <select name="pp6[<?= e($sid) ?>][club]" class="form-control pp6-pass" style="padding:3px 4px; font-size:11.5px;" title="ชุมนุม / ลูกเสือ-เนตรนารี">
                                            <option value="ผ่าน" <?= (string)$pp6['act_club'] === 'ผ่าน' ? 'selected' : '' ?>>ผ่าน</option>
                                            <option value="ไม่ผ่าน" <?= (string)$pp6['act_club'] === 'ไม่ผ่าน' ? 'selected' : '' ?>>ไม่ผ่าน</option>
                                        </select>
                                        <select name="pp6[<?= e($sid) ?>][social]" class="form-control pp6-pass" style="padding:3px 4px; font-size:11.5px;" title="กิจกรรมเพื่อสังคมและสาธารณประโยชน์">
                                            <option value="ผ่าน" <?= (string)$pp6['act_social'] === 'ผ่าน' ? 'selected' : '' ?>>ผ่าน</option>
                                            <option value="ไม่ผ่าน" <?= (string)$pp6['act_social'] === 'ไม่ผ่าน' ? 'selected' : '' ?>>ไม่ผ่าน</option>
                                        </select>
                                    </div>
                                </td>
                                <td>
                                    <input type="text" name="pp6[<?= e($sid) ?>][comment]" class="form-control" style="padding:4px 8px; font-size:12px;" value="<?= e((string)$pp6['advisor_comment']) ?>" placeholder="ความเห็นครูที่ปรึกษา...">
                                </td>
                                <td class="text-center">
                                    <div style="display:inline-flex; flex-direction:column; gap:4px; width:100%;">
                                        <a href="<?= e($stuDossierHref) ?>" class="btn btn-secondary btn-sm" title="แก้ไขประวัติ มาร์คดูแล บันทึกพฤติกรรม/ขอคำปรึกษา และเยี่ยมบ้าน">
                                            <?= svg_icon('user', 12) ?> ประวัติ/มาร์ค/เยี่ยม
                                        </a>
                                        <a href="pp6_print.php?student_id=<?= rawurlencode($sid) ?>&semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>" target="_blank" class="btn btn-primary btn-sm">
                                            <?= svg_icon('print', 12) ?> พิมพ์ ปพ.6
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if (!empty($students)): ?>
            <div class="card-body" style="border-top:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                <span style="font-size:12.5px; color:var(--text-muted);">
                    ข้อมูลผลการประเมินและความเห็นครูที่ปรึกษาจะแสดงในใบ <strong>ปพ.6 (A4)</strong> ทันทีหลังบันทึก
                </span>
                <button type="submit" class="btn btn-success btn-lg">
                    <?= svg_icon('save', 17) ?> บันทึกผลประเมิน ปพ.6 ทั้งห้อง (<?= count($students) ?> คน)
                </button>
            </div>
        <?php endif; ?>
    </form>
</div>

<script>
document.getElementById('btnFillDefaultPp6')?.addEventListener('click', function () {
    if (!confirm('ตั้งค่า "ดีเยี่ยม" (อ่านคิดวิเคราะห์/คุณลักษณะ) และ "ผ่าน" (กิจกรรมพัฒนาผู้เรียน) ให้ทุกคนในห้องนี้?')) return;
    document.querySelectorAll('.pp6-lvl').forEach(function (el) { el.value = 'ดีเยี่ยม'; });
    document.querySelectorAll('.pp6-pass').forEach(function (el) { el.value = 'ผ่าน'; });
});
document.querySelectorAll('.hr-filter-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var f = btn.getAttribute('data-filter') || 'all';
        document.querySelectorAll('.hr-filter-btn').forEach(function (b) {
            b.className = 'btn ' + (b === btn ? 'btn-primary' : 'btn-secondary') + ' btn-sm hr-filter-btn';
        });
        document.querySelectorAll('.hr-stu-row').forEach(function (tr) {
            var show = true;
            if (f === 'fail') show = tr.getAttribute('data-fail') === '1';
            else if (f === 'marked') show = tr.getAttribute('data-marked') === '1';
            else if (f === 'unvisited') show = tr.getAttribute('data-visited') === '0';
            tr.style.display = show ? '' : 'none';
        });
    });
});
</script>

<?php render_teacher_layout_end(); ?>

