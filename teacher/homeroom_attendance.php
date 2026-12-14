<?php
/**
 * เช็คชื่อเข้าแถวตอนเช้า / คาบโฮมรูม ประจำห้องที่ปรึกษา
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/spreadsheet.php';

$teacher   = require_teacher('../');
$pdo       = db();
$tCode     = (string)$teacher['teacher_code'];
$homerooms = get_teacher_homeroom_classes($tCode);

if (empty($homerooms)) {
    set_flash('info', 'ท่านยังไม่ได้รับการกำหนดให้เป็นครูที่ปรึกษาประจำห้อง กรุณาแจ้งฝ่ายวิชาการกำหนดก่อนใช้งาน');
    redirect('index.php');
}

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

$sessionTypes = homeroom_session_types();
$attendDate   = trim((string)($_GET['date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attendDate)) {
    $attendDate = date('Y-m-d');
}
$sessionType = trim((string)($_GET['session'] ?? 'morning'));
if (!isset($sessionTypes[$sessionType])) {
    $sessionType = 'morning';
}

$baseUrl = 'homeroom_attendance.php?hr_id=' . $hrId
    . '&semester=' . rawurlencode($semester)
    . '&year=' . rawurlencode($acadYear)
    . '&date=' . rawurlencode($attendDate)
    . '&session=' . rawurlencode($sessionType);

// โหลดรายชื่อนักเรียนในห้องที่ปรึกษา
$stuSql = 'SELECT student_id, student_name, level, room FROM students WHERE level = :lv';
$stuPar = [':lv' => $classLevel];
if ($room !== '') {
    $stuSql .= ' AND room = :rm';
    $stuPar[':rm'] = $room;
}
$stuSql .= ' ORDER BY CAST(room AS INTEGER), room, student_id ASC';
$stuStmt = $pdo->prepare($stuSql);
$stuStmt->execute($stuPar);
$students = $stuStmt->fetchAll();

// ===================== บันทึก / ลบ การเช็คชื่อ (POST) =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect($baseUrl);
    }

    $action = (string)($_POST['action'] ?? '');
    if ($action === 'save_homeroom_attendance') {
        $pDate    = trim((string)($_POST['attend_date'] ?? $attendDate));
        $pSession = trim((string)($_POST['session_type'] ?? $sessionType));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pDate)) $pDate = $attendDate;
        if (!isset($sessionTypes[$pSession])) $pSession = 'morning';

        $statuses   = $_POST['status'] ?? [];
        $notes      = $_POST['note'] ?? [];
        $validStats = ['present', 'late', 'sick', 'leave', 'absent', 'truant'];
        $now        = date('Y-m-d H:i:s');

        $up = $pdo->prepare('
            INSERT INTO homeroom_attendance
                (semester, academic_year, class_level, room, attend_date, session_type, student_id, status, note, recorded_by, updated_at)
            VALUES (:s, :y, :lv, :rm, :d, :st, :sid, :stat, :nt, :by, :dt)
            ON CONFLICT(class_level, room, attend_date, session_type, student_id) DO UPDATE SET
                semester      = excluded.semester,
                academic_year = excluded.academic_year,
                status        = excluded.status,
                note          = excluded.note,
                recorded_by   = excluded.recorded_by,
                updated_at    = excluded.updated_at
        ');

        $saved = 0;
        $pdo->beginTransaction();
        try {
            foreach ($students as $st) {
                $sid  = (string)$st['student_id'];
                $stat = strtolower(trim((string)($statuses[$sid] ?? 'present')));
                if (!in_array($stat, $validStats, true)) $stat = 'present';
                $nt   = trim((string)($notes[$sid] ?? ''));
                $up->execute([
                    ':s'    => $semester,
                    ':y'    => $acadYear,
                    ':lv'   => $classLevel,
                    ':rm'   => $room,
                    ':d'    => $pDate,
                    ':st'   => $pSession,
                    ':sid'  => $sid,
                    ':stat' => $stat,
                    ':nt'   => $nt,
                    ':by'   => $tCode,
                    ':dt'   => $now,
                ]);
                $saved++;
            }
            $pdo->commit();
            $sessLbl = $sessionTypes[$pSession];
            set_flash('success', "บันทึกเช็คชื่อ{$sessLbl} ชั้น {$roomLabel} วันที่ " . format_thai_date($pDate) . " เรียบร้อยแล้ว ({$saved} คน)");
        } catch (Throwable $ex) {
            $pdo->rollBack();
            set_flash('error', 'บันทึกไม่สำเร็จ: ' . $ex->getMessage());
        }

        redirect('homeroom_attendance.php?hr_id=' . $hrId . '&semester=' . rawurlencode($semester) . '&year=' . rawurlencode($acadYear) . '&date=' . rawurlencode($pDate) . '&session=' . rawurlencode($pSession));
    } elseif ($action === 'delete_session') {
        $dDate = trim((string)($_POST['del_date'] ?? ''));
        $dSess = trim((string)($_POST['del_session'] ?? ''));
        if ($dDate !== '' && isset($sessionTypes[$dSess])) {
            $del = $pdo->prepare('DELETE FROM homeroom_attendance WHERE class_level = :lv AND room = :rm AND attend_date = :d AND session_type = :st');
            $del->execute([':lv' => $classLevel, ':rm' => $room, ':d' => $dDate, ':st' => $dSess]);
            set_flash('success', 'ลบบันทึกเช็คชื่อวันที่ ' . format_thai_date($dDate) . ' (' . $sessionTypes[$dSess] . ') เรียบร้อยแล้ว');
        }
        redirect($baseUrl);
    }
}

// โหลดข้อมูลเช็คชื่อของวัน/รอบที่เลือก
$dayMap = [];
$dStmt = $pdo->prepare('
    SELECT student_id, status, note
    FROM homeroom_attendance
    WHERE class_level = :lv AND room = :rm AND attend_date = :d AND session_type = :st
');
$dStmt->execute([':lv' => $classLevel, ':rm' => $room, ':d' => $attendDate, ':st' => $sessionType]);
foreach ($dStmt->fetchAll() as $dr) {
    $dayMap[(string)$dr['student_id']] = $dr;
}
$hasSavedDay = !empty($dayMap);

// สรุปข้อมูลการดูแล (care tags, parent phone, cumulative homeroom attendance)
$stuIds  = array_map(fn($r) => (string)$r['student_id'], $students);
$careSum = get_homeroom_care_summary($stuIds, $semester, $acadYear);

// ประวัติรอบที่บันทึกแล้วในภาคเรียนนี้
$histStmt = $pdo->prepare("
    SELECT attend_date, session_type,
           COUNT(*) AS total_cnt,
           SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS c_present,
           SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) AS c_late,
           SUM(CASE WHEN status IN ('sick','leave') THEN 1 ELSE 0 END) AS c_leave,
           SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS c_absent,
           SUM(CASE WHEN status = 'truant' THEN 1 ELSE 0 END) AS c_truant
    FROM homeroom_attendance
    WHERE class_level = :lv AND room = :rm AND semester = :s AND academic_year = :y
    GROUP BY attend_date, session_type
    ORDER BY attend_date DESC, session_type ASC
    LIMIT 30
");
$histStmt->execute([':lv' => $classLevel, ':rm' => $room, ':s' => $semester, ':y' => $acadYear]);
$recentSessions = $histStmt->fetchAll();

// Export Excel สรุปเช็คชื่อโฮมรูมประจำภาคเรียน
if (isset($_GET['export']) && $_GET['export'] === 'xlsx') {
    $rows = [];
    foreach ($students as $i => $st) {
        $sid  = (string)$st['student_id'];
        $stat = $careSum['hr_att'][$sid] ?? null;
        $prof = $careSum['profiles'][$sid] ?? null;
        $rows[] = [
            (string)($i + 1),
            $sid,
            (string)$st['student_name'],
            $stat ? (string)$stat['total_days'] : '0',
            $stat ? (string)$stat['cnt_present'] : '0',
            $stat ? (string)$stat['cnt_late'] : '0',
            $stat ? (string)$stat['cnt_sick'] : '0',
            $stat ? (string)$stat['cnt_leave'] : '0',
            $stat ? (string)$stat['cnt_absent'] : '0',
            $stat ? (string)($stat['cnt_truant'] ?? 0) : '0',
            $stat ? (number_format((float)$stat['pct'], 1) . '%') : '-',
            $prof ? (string)($prof['parent_phone'] ?? '') : '',
        ];
    }
    $safeRoom = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $roomLabel);
    StSpreadsheet::downloadXlsx("homeroom_attendance_{$safeRoom}_{$semester}_{$acadYear}.xlsx", [[
        'name'    => 'สรุปเช็คชื่อโฮมรูม',
        'headers' => ['ที่', 'รหัสนักเรียน', 'ชื่อ - นามสกุล', 'รวมครั้ง', 'มา', 'สาย', 'ลาป่วย', 'ลากิจ', 'ขาด', 'หนีเรียน', 'ร้อยละเข้าเรียน', 'เบอร์ผู้ปกครอง'],
        'rows'    => $rows,
        'widths'  => [7, 15, 28, 10, 9, 9, 9, 9, 9, 10, 15, 18],
    ]]);
}

// สรุปสถิติวันนี้ (หากบันทึกแล้ว)
$todayPresent = 0; $todayLate = 0; $todayLeave = 0; $todayAbsent = 0; $todayTruant = 0;
foreach ($students as $st) {
    $sid = (string)$st['student_id'];
    $stt = (string)($dayMap[$sid]['status'] ?? 'present');
    if ($stt === 'present') $todayPresent++;
    elseif ($stt === 'late') $todayLate++;
    elseif ($stt === 'sick' || $stt === 'leave') $todayLeave++;
    elseif ($stt === 'absent') $todayAbsent++;
    elseif ($stt === 'truant') $todayTruant++;
}
$condCfg = conduct_config();

$printHref = 'homeroom_attendance_print.php?level=' . rawurlencode($classLevel)
    . '&room=' . rawurlencode($room)
    . '&semester=' . rawurlencode($semester)
    . '&year=' . rawurlencode($acadYear);

render_teacher_layout_start("เช็คชื่อโฮมรูม / เข้าแถว ชั้น {$roomLabel}", 'homeroom_attendance');
?>

<style>
.att-radio-group { display: inline-flex; gap: 4px; flex-wrap: wrap; justify-content: center; }
.att-pill {
    display: inline-flex; align-items: center; gap: 4px; cursor: pointer;
    padding: 4px 9px; border-radius: 999px; font-size: 12.5px; font-weight: 600;
    border: 1.5px solid #CBD5E1; background: #fff; color: #334155; user-select: none;
    transition: all .12s ease;
}
.att-pill input { margin: 0; accent-color: var(--primary); }
.att-pill:has(input:checked).st-present { background: #DCFCE7; border-color: #16A34A; color: #166534; }
.att-pill:has(input:checked).st-late    { background: #FEF3C7; border-color: #D97706; color: #92400E; }
.att-pill:has(input:checked).st-sick    { background: #E0F2FE; border-color: #0284C7; color: #075985; }
.att-pill:has(input:checked).st-leave   { background: #EDE9FE; border-color: #7C3AED; color: #5B21B6; }
.att-pill:has(input:checked).st-absent  { background: #FEE2E2; border-color: #DC2626; color: #991B1B; }
.att-pill:has(input:checked).st-truant  { background: #7F1D1D; border-color: #7F1D1D; color: #FFFFFF; }
</style>

<!-- แถบเลือกห้อง วันที่ รอบเช็คชื่อ และทางลัดพิมพ์/Excel -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-body" style="padding:14px 18px; display:flex; align-items:flex-end; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <form method="get" action="homeroom_attendance.php" style="display:flex; align-items:flex-end; gap:10px; flex-wrap:wrap;">
            <div>
                <label class="form-label" style="margin-bottom:4px;">ห้องในที่ปรึกษา</label>
                <select name="hr_id" class="form-control" style="min-width:190px;" onchange="this.form.submit()">
                    <?php foreach ($homerooms as $hr): ?>
                        <?php $lbl = $hr['class_level'] . ($hr['room'] !== '' ? '/' . $hr['room'] : ''); ?>
                        <option value="<?= (int)$hr['id'] ?>" <?= (int)$hr['id'] === $hrId ? 'selected' : '' ?>>
                            ชั้น <?= e($lbl) ?> (<?= e($hr['semester']) ?>/<?= e($hr['academic_year']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" style="margin-bottom:4px;">วันที่เช็คชื่อ</label>
                <input type="date" name="date" class="form-control" value="<?= e($attendDate) ?>" onchange="this.form.submit()">
            </div>
            <div>
                <label class="form-label" style="margin-bottom:4px;">รอบเช็คชื่อ</label>
                <select name="session" class="form-control" onchange="this.form.submit()">
                    <?php foreach ($sessionTypes as $sk => $sl): ?>
                        <option value="<?= e($sk) ?>" <?= $sessionType === $sk ? 'selected' : '' ?>><?= e($sl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <input type="hidden" name="semester" value="<?= e($semester) ?>">
            <input type="hidden" name="year" value="<?= e($acadYear) ?>">
        </form>

        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="homeroom.php?hr_id=<?= $hrId ?>" class="btn btn-secondary btn-sm">
                <?= svg_icon('arrow_left', 14) ?> กลับหน้าครูที่ปรึกษา
            </a>
            <a href="<?= e($baseUrl) ?>&export=xlsx" class="btn btn-warning btn-sm">
                <?= svg_icon('excel', 14) ?> ส่งออก Excel
            </a>
            <a href="<?= e($printHref) ?>" target="_blank" class="btn btn-primary btn-sm">
                <?= svg_icon('print', 14) ?> พิมพ์สรุปโฮมรูม A4
            </a>
        </div>
    </div>
</div>

<!-- การ์ดสรุปสถานะของรอบนี้ -->
<div class="stats-grid" style="margin-bottom:18px;">
    <div class="stat-card">
        <div class="stat-icon green"><?= svg_icon('check_circle', 24) ?></div>
        <div>
            <div class="stat-value" id="cntPresent"><?= number_format($todayPresent) ?></div>
            <div class="stat-label">มาเรียน / เข้าแถว (<?= e($sessionTypes[$sessionType]) ?>)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon gold"><?= svg_icon('clock', 24) ?></div>
        <div>
            <div class="stat-value" id="cntLate"><?= number_format($todayLate) ?></div>
            <div class="stat-label">มาสาย</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue"><?= svg_icon('document', 24) ?></div>
        <div>
            <div class="stat-value" id="cntLeave"><?= number_format($todayLeave) ?></div>
            <div class="stat-label">ลาป่วย / ลากิจ</div>
        </div>
    </div>
    <div class="stat-card" style="<?= ($todayAbsent + $todayTruant) > 0 ? 'border-color:#FCA5A5; background:#FEF2F2;' : '' ?>">
        <div class="stat-icon" style="<?= ($todayAbsent + $todayTruant) > 0 ? 'background:#FEE2E2; color:#B91C1C;' : '' ?>"><?= svg_icon('alert', 24) ?></div>
        <div>
            <div class="stat-value" id="cntAbsent" style="<?= ($todayAbsent + $todayTruant) > 0 ? 'color:#B91C1C;' : '' ?>"><?= number_format($todayAbsent) ?> / <?= number_format($todayTruant) ?></div>
            <div class="stat-label">ขาดเรียน / หนีเรียน</div>
        </div>
    </div>
</div>

<!-- แถบเกณฑ์คะแนนความประพฤติจากการเช็คชื่อ -->
<div style="margin-bottom:14px; padding:8px 14px; border-radius:8px; background:#F8FAFC; border:1px solid var(--border); font-size:12.5px; color:var(--text-muted); display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">
    <span>
        <strong>เกณฑ์คะแนนความประพฤติ (<?= e($condCfg['dept_name']) ?>):</strong>
        มา <strong><?= (int)$condCfg['att_points']['present'] ?></strong> ·
        สาย <strong><?= (int)$condCfg['att_points']['late'] ?></strong> ·
        ลาป่วย <strong><?= (int)$condCfg['att_points']['sick'] ?></strong> ·
        ลากิจ <strong><?= (int)$condCfg['att_points']['leave'] ?></strong> ·
        ขาด <strong style="color:#DC2626;"><?= (int)$condCfg['att_points']['absent'] ?></strong> ·
        หนีเรียน <strong style="color:#7F1D1D;"><?= (int)$condCfg['att_points']['truant'] ?></strong> คะแนน
    </span>
</div>

<!-- ตารางเช็คชื่อโฮมรูม -->
<div class="card" style="margin-bottom:22px;">
    <div class="card-header">
        <h2>
            <?= svg_icon('check_circle', 19) ?>
            เช็คชื่อ<?= e($sessionTypes[$sessionType]) ?> · ชั้น <?= e($roomLabel) ?> · วันที่ <?= e(format_thai_date_weekday($attendDate)) ?>
            <?php if ($hasSavedDay): ?>
                <span class="badge badge-published" style="margin-left:6px;">บันทึกแล้ว (แก้ไขได้)</span>
            <?php else: ?>
                <span class="badge badge-draft" style="margin-left:6px;">ยังไม่ได้บันทึก</span>
            <?php endif; ?>
        </h2>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <button type="button" class="btn btn-success btn-sm" onclick="markAllHomeroom('present')">
                <?= svg_icon('check', 14) ?> มาทุกคน (1 คลิก)
            </button>
            <a href="homeroom_roster_print.php?level=<?= rawurlencode($classLevel) ?>&room=<?= rawurlencode($room) ?>&mode=homeroom20" target="_blank" class="btn btn-secondary btn-sm">
                <?= svg_icon('print', 14) ?> พิมพ์ใบเช็คชื่อกระดาษ (20 ช่อง)
            </a>
        </div>
    </div>

    <form method="post" action="<?= e($baseUrl) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_homeroom_attendance">
        <input type="hidden" name="attend_date" value="<?= e($attendDate) ?>">
        <input type="hidden" name="session_type" value="<?= e($sessionType) ?>">

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width:46px;">ที่</th>
                        <th style="width:95px;">รหัส</th>
                        <th>ชื่อ - นามสกุล / มาร์คดูแล / เบอร์ผู้ปกครอง</th>
                        <th class="text-center" style="width:435px;">สถานะการเข้าแถว / โฮมรูม</th>
                        <th style="width:190px;">หมายเหตุ (เหตุผลลา/ขาด)</th>
                        <th class="text-center" style="width:130px;">สะสมเทอม <?= e($semester) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr><td colspan="6" class="text-center" style="padding:28px; color:var(--text-muted);">ยังไม่มีรายชื่อนักเรียนในห้อง <?= e($roomLabel) ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($students as $idx => $st): ?>
                            <?php
                            $sid   = (string)$st['student_id'];
                            $curSt = (string)($dayMap[$sid]['status'] ?? 'present');
                            $curNt = (string)($dayMap[$sid]['note'] ?? '');
                            $prof  = $careSum['profiles'][$sid] ?? null;
                            $tag   = strtolower((string)($prof['care_tag'] ?? 'normal'));
                            $tMeta = homeroom_care_tag_meta($tag);
                            $pPhone = trim((string)($prof['parent_phone'] ?? ''));
                            $pName  = trim((string)($prof['parent_name'] ?? ''));
                            $cSum   = $careSum['hr_att'][$sid] ?? null;
                            ?>
                            <tr>
                                <td class="text-center"><?= $idx + 1 ?></td>
                                <td><strong><?= e($sid) ?></strong></td>
                                <td>
                                    <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                        <a href="homeroom_student.php?hr_id=<?= $hrId ?>&student_id=<?= rawurlencode($sid) ?>" style="font-weight:700; color:var(--primary); text-decoration:none;">
                                            <?= e($st['student_name']) ?>
                                        </a>
                                        <?php if ($tag !== 'normal'): ?>
                                            <span class="badge <?= e($tMeta['badge']) ?>" style="font-size:11px;"><?= e($tMeta['short']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div style="font-size:11.5px; color:var(--text-muted); margin-top:2px;">
                                        <?php if ($pPhone !== ''): ?>
                                            ผู้ปกครอง<?= $pName !== '' ? ': ' . e($pName) : '' ?> · โทร <strong><?= e($pPhone) ?></strong>
                                        <?php elseif (trim((string)($prof['care_summary'] ?? '')) !== ''): ?>
                                            มาร์ค: <?= e((string)$prof['care_summary']) ?>
                                        <?php else: ?>
                                            <a href="homeroom_student.php?hr_id=<?= $hrId ?>&student_id=<?= rawurlencode($sid) ?>" style="color:var(--text-muted);">+ เพิ่มเบอร์ผู้ปกครอง / ประวัติ</a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <div class="att-radio-group">
                                        <label class="att-pill st-present">
                                            <input type="radio" name="status[<?= e($sid) ?>]" value="present" <?= $curSt === 'present' ? 'checked' : '' ?> onchange="recountHomeroom()"> มา
                                        </label>
                                        <label class="att-pill st-late">
                                            <input type="radio" name="status[<?= e($sid) ?>]" value="late" <?= $curSt === 'late' ? 'checked' : '' ?> onchange="recountHomeroom()"> สาย
                                        </label>
                                        <label class="att-pill st-sick">
                                            <input type="radio" name="status[<?= e($sid) ?>]" value="sick" <?= $curSt === 'sick' ? 'checked' : '' ?> onchange="recountHomeroom()"> ลาป่วย
                                        </label>
                                        <label class="att-pill st-leave">
                                            <input type="radio" name="status[<?= e($sid) ?>]" value="leave" <?= $curSt === 'leave' ? 'checked' : '' ?> onchange="recountHomeroom()"> ลากิจ
                                        </label>
                                        <label class="att-pill st-absent">
                                            <input type="radio" name="status[<?= e($sid) ?>]" value="absent" <?= $curSt === 'absent' ? 'checked' : '' ?> onchange="recountHomeroom()"> ขาด
                                        </label>
                                        <label class="att-pill st-truant">
                                            <input type="radio" name="status[<?= e($sid) ?>]" value="truant" <?= $curSt === 'truant' ? 'checked' : '' ?> onchange="recountHomeroom()"> หนีเรียน
                                        </label>
                                    </div>
                                </td>
                                <td>
                                    <input type="text" name="note[<?= e($sid) ?>]" class="form-control" style="padding:5px 8px; font-size:12.5px;" value="<?= e($curNt) ?>" placeholder="เช่น โทรแจ้งลา / ไปห้องพยาบาล">
                                </td>
                                <td class="text-center" style="font-size:12px;">
                                    <?php if ($cSum): ?>
                                        <div>
                                            <strong style="color:<?= $cSum['pct'] < 80 ? '#B91C1C' : '#166534' ?>;"><?= number_format((float)$cSum['pct'], 0) ?>%</strong>
                                            <span style="color:var(--text-muted);">(<?= (int)$cSum['total_days'] ?> ครั้ง)</span>
                                        </div>
                                        <div style="font-size:11px; color:var(--text-muted);">
                                            สาย <?= (int)$cSum['cnt_late'] ?> · ลา <?= (int)$cSum['cnt_sick'] + (int)$cSum['cnt_leave'] ?> ·
                                            <span style="<?= (int)$cSum['cnt_absent'] > 0 ? 'color:#B91C1C; font-weight:700;' : '' ?>">ขาด <?= (int)$cSum['cnt_absent'] ?></span>
                                            <?php if ((int)($cSum['cnt_truant'] ?? 0) > 0): ?>
                                                · <span style="color:#7F1D1D; font-weight:800;">หนี <?= (int)$cSum['cnt_truant'] ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span style="color:var(--text-muted);">ยังไม่เคยเช็ค</span>
                                    <?php endif; ?>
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
                    ข้อมูลการเช็คชื่อโฮมรูมจะแสดงสถิติสะสมในแฟ้มนักเรียนรายบุคคล และพิมพ์รายงานสรุปประจำภาคเรียนได้ทันที
                </span>
                <button type="submit" class="btn btn-success">
                    <?= svg_icon('save', 15) ?> บันทึกเช็คชื่อ<?= e($sessionTypes[$sessionType]) ?> (<?= count($students) ?> คน)
                </button>
            </div>
        <?php endif; ?>
    </form>
</div>

<!-- ประวัติการเช็คชื่อโฮมรูมที่ผ่านมา -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('history', 18) ?> ประวัติการเช็คชื่อโฮมรูมล่าสุด (ภาคเรียน <?= e($semester) ?>/<?= e($acadYear) ?> · <?= count($recentSessions) ?> ครั้ง)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>วันที่</th>
                    <th>รอบเช็คชื่อ</th>
                    <th class="text-center">มา</th>
                    <th class="text-center">สาย</th>
                    <th class="text-center">ลา</th>
                    <th class="text-center">ขาด</th>
                    <th class="text-center">หนีเรียน</th>
                    <th class="text-center" style="width:170px;">จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentSessions)): ?>
                    <tr><td colspan="8" class="text-center" style="padding:24px; color:var(--text-muted);">ยังไม่มีประวัติการเช็คชื่อโฮมรูมในภาคเรียนนี้</td></tr>
                <?php else: ?>
                    <?php foreach ($recentSessions as $rs): ?>
                        <?php
                        $rDate = (string)$rs['attend_date'];
                        $rSess = (string)$rs['session_type'];
                        $rLink = 'homeroom_attendance.php?hr_id=' . $hrId . '&semester=' . rawurlencode($semester) . '&year=' . rawurlencode($acadYear) . '&date=' . rawurlencode($rDate) . '&session=' . rawurlencode($rSess);
                        ?>
                        <tr>
                            <td><strong><?= e(format_thai_date_weekday($rDate)) ?></strong></td>
                            <td><span class="badge badge-fair"><?= e($sessionTypes[$rSess] ?? $rSess) ?></span></td>
                            <td class="text-center"><strong style="color:#166534;"><?= (int)$rs['c_present'] ?></strong></td>
                            <td class="text-center"><strong style="color:#B45309;"><?= (int)$rs['c_late'] ?></strong></td>
                            <td class="text-center"><?= (int)$rs['c_leave'] ?></td>
                            <td class="text-center"><strong style="<?= (int)$rs['c_absent'] > 0 ? 'color:#B91C1C;' : '' ?>"><?= (int)$rs['c_absent'] ?></strong></td>
                            <td class="text-center"><strong style="<?= (int)($rs['c_truant'] ?? 0) > 0 ? 'color:#7F1D1D;' : '' ?>"><?= (int)($rs['c_truant'] ?? 0) ?></strong></td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:5px;">
                                    <a href="<?= e($rLink) ?>" class="btn btn-secondary btn-sm"><?= svg_icon('edit', 12) ?> เปิดแก้ไข</a>
                                    <form method="post" action="<?= e($baseUrl) ?>" onsubmit="return confirm('ยืนยันลบบันทึกเช็คชื่อรอบนี้?');" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_session">
                                        <input type="hidden" name="del_date" value="<?= e($rDate) ?>">
                                        <input type="hidden" name="del_session" value="<?= e($rSess) ?>">
                                        <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 12) ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function markAllHomeroom(val) {
    document.querySelectorAll('input[type="radio"][value="' + val + '"]').forEach(function (r) {
        r.checked = true;
    });
    recountHomeroom();
}
function recountHomeroom() {
    var p = 0, l = 0, lv = 0, ab = 0, tr = 0;
    document.querySelectorAll('input[type="radio"]:checked').forEach(function (r) {
        if (r.value === 'present') p++;
        else if (r.value === 'late') l++;
        else if (r.value === 'sick' || r.value === 'leave') lv++;
        else if (r.value === 'absent') ab++;
        else if (r.value === 'truant') tr++;
    });
    var eP = document.getElementById('cntPresent'); if (eP) eP.textContent = p;
    var eL = document.getElementById('cntLate');    if (eL) eL.textContent = l;
    var eV = document.getElementById('cntLeave');   if (eV) eV.textContent = lv;
    var eA = document.getElementById('cntAbsent');  if (eA) eA.textContent = ab + ' / ' + tr;
}
</script>

<?php render_teacher_layout_end(); ?>

