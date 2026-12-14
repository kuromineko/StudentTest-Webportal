<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo = db();
$now = date('Y-m-d H:i:s');
$defTerm = current_academic_term();

$semester = trim((string)($_GET['semester'] ?? $defTerm['semester']));
$acadYear = trim((string)($_GET['year'] ?? $defTerm['academic_year']));
$level    = trim((string)($_GET['level'] ?? ''));
$room     = trim((string)($_GET['room'] ?? ''));

$levels = $pdo->query("SELECT DISTINCT level FROM students WHERE level != '' ORDER BY level ASC")->fetchAll(PDO::FETCH_COLUMN);
if (empty($levels)) $levels = standard_class_levels();
if ($level === '' && !empty($levels)) $level = (string)$levels[0];

$roomStmt = $pdo->prepare("SELECT DISTINCT room FROM students WHERE level = :lv AND room != '' ORDER BY CAST(room AS INTEGER), room");
$roomStmt->execute([':lv' => $level]);
$rooms = $roomStmt->fetchAll(PDO::FETCH_COLUMN);
if ($room === '' && !empty($rooms)) $room = (string)$rooms[0];
if ($room === '') $room = '1';

$ttCfg      = school_timetable_config();
$periods    = $ttCfg['periods'];
$maxPeriod  = count($periods);
$lunchAfter = (int)$ttCfg['lunch_after'];
$lunchText  = $ttCfg['lunch_label'] . ' (' . $ttCfg['lunch_start'] . '–' . $ttCfg['lunch_end'] . ')';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('class_timetable.php?semester=' . rawurlencode($semester) . '&year=' . rawurlencode($acadYear) . '&level=' . rawurlencode($level) . '&room=' . rawurlencode($room));
    }

    $action  = (string)($_POST['action'] ?? '');
    $pSem    = trim((string)($_POST['semester'] ?? $semester));
    $pYear   = trim((string)($_POST['academic_year'] ?? $acadYear));
    $pLevel  = trim((string)($_POST['class_level'] ?? $level));
    $pRoom   = trim((string)($_POST['room'] ?? $room));
    $backUrl = 'class_timetable.php?semester=' . rawurlencode($pSem) . '&year=' . rawurlencode($pYear) . '&level=' . rawurlencode($pLevel) . '&room=' . rawurlencode($pRoom);

    if ($action === 'save_period_config') {
        $pCount     = max(4, min(12, (int)($_POST['period_count'] ?? 8)));
        $pStarts    = $_POST['p_start'] ?? [];
        $pEnds      = $_POST['p_end'] ?? [];
        $newPeriods = [];
        for ($i = 1; $i <= $pCount; $i++) {
            $st = trim((string)($pStarts[$i] ?? ''));
            $et = trim((string)($pEnds[$i] ?? ''));
            if (!preg_match('/^\d{2}:\d{2}$/', $st)) $st = sprintf('%02d:00', min(23, 8 + $i));
            if (!preg_match('/^\d{2}:\d{2}$/', $et)) $et = sprintf('%02d:50', min(23, 8 + $i));
            $newPeriods[$i] = [$st, $et];
        }
        $newLunchAfter = max(0, min($pCount - 1, (int)($_POST['lunch_after'] ?? 3)));
        $newLunchStart = trim((string)($_POST['lunch_start'] ?? '11:30'));
        $newLunchEnd   = trim((string)($_POST['lunch_end'] ?? '12:30'));
        $newLunchLabel = trim((string)($_POST['lunch_label'] ?? 'พักกลางวัน'));
        if (!preg_match('/^\d{2}:\d{2}$/', $newLunchStart)) $newLunchStart = '11:30';
        if (!preg_match('/^\d{2}:\d{2}$/', $newLunchEnd)) $newLunchEnd = '12:30';
        if ($newLunchLabel === '') $newLunchLabel = 'พักกลางวัน';

        $cfgData = [
            'periods'     => $newPeriods,
            'lunch_after' => $newLunchAfter,
            'lunch_start' => $newLunchStart,
            'lunch_end'   => $newLunchEnd,
            'lunch_label' => $newLunchLabel,
        ];
        set_setting('timetable_config', (string)json_encode($cfgData, JSON_UNESCAPED_UNICODE));

        set_flash('success', 'บันทึกโครงสร้างเวลาเรียน (' . $pCount . ' คาบ · เริ่ม ' . $newPeriods[1][0] . ' น.) เรียบร้อยแล้ว มีผลกับหน้าวิชาการ ครู นักเรียน และใบพิมพ์ A4 ทันที');
        redirect($backUrl);
    } elseif ($action === 'save_slot') {
        $dow       = max(1, min(5, (int)($_POST['day_of_week'] ?? 1)));
        $periodNo  = max(1, min($maxPeriod, (int)($_POST['period_no'] ?? 1)));
        $startTime = trim((string)($_POST['start_time'] ?? ($periods[$periodNo][0] ?? '09:00')));
        $endTime   = trim((string)($_POST['end_time'] ?? ($periods[$periodNo][1] ?? '09:50')));
        $subjCode  = trim((string)($_POST['subject_code'] ?? ''));
        $subjName  = trim((string)($_POST['subject_name'] ?? ''));
        $tCode     = trim((string)($_POST['teacher_code'] ?? ''));
        $tName     = trim((string)($_POST['teacher_name'] ?? ''));
        $classroom = trim((string)($_POST['classroom'] ?? ''));

        if ($subjName === '') {
            set_flash('error', 'กรุณาระบุชื่อรายวิชาหรือกิจกรรมในคาบเรียน');
            redirect($backUrl);
        }

        // เติมชื่อครูจากรหัสครูอัตโนมัติถ้าเลือกจาก dropdown
        if ($tCode !== '' && $tName === '') {
            $tRow = $pdo->prepare("SELECT TRIM(first_name || ' ' || last_name) FROM teachers WHERE teacher_code = :c LIMIT 1");
            $tRow->execute([':c' => $tCode]);
            $tName = (string)($tRow->fetchColumn() ?: '');
        }

        // ตรวจสอบคาบชนของครูผู้สอน (สอนห้องอื่นในวันและคาบเดียวกันหรือไม่)
        $clashWarn = '';
        if ($tCode !== '') {
            $clStmt = $pdo->prepare('
                SELECT class_level, room, subject_name FROM class_timetables
                WHERE semester = :s AND academic_year = :y AND day_of_week = :d AND period_no = :p
                  AND teacher_code = :tc AND NOT (class_level = :lv AND room = :rm)
                LIMIT 1
            ');
            $clStmt->execute([
                ':s' => $pSem, ':y' => $pYear, ':d' => $dow, ':p' => $periodNo,
                ':tc' => $tCode, ':lv' => $pLevel, ':rm' => $pRoom,
            ]);
            $cl = $clStmt->fetch();
            if ($cl) {
                $clashWarn = " (คำเตือน: ครู {$tName} มีคาบสอนชนกับชั้น {$cl['class_level']}/{$cl['room']} วิชา {$cl['subject_name']})";
            }
        }

        $stmt = $pdo->prepare('
            INSERT INTO class_timetables
                (semester, academic_year, day_of_week, period_no, start_time, end_time, class_level, room, subject_code, subject_name, teacher_code, teacher_name, classroom, created_at)
            VALUES (:s, :y, :d, :p, :st, :et, :lv, :rm, :sc, :sn, :tc, :tn, :cr, :t)
            ON CONFLICT(semester, academic_year, day_of_week, period_no, class_level, room) DO UPDATE SET
                start_time = excluded.start_time,
                end_time = excluded.end_time,
                subject_code = excluded.subject_code,
                subject_name = excluded.subject_name,
                teacher_code = excluded.teacher_code,
                teacher_name = excluded.teacher_name,
                classroom = excluded.classroom,
                created_at = excluded.created_at
        ');
        $stmt->execute([
            ':s' => $pSem, ':y' => $pYear, ':d' => $dow, ':p' => $periodNo,
            ':st' => $startTime, ':et' => $endTime, ':lv' => $pLevel, ':rm' => $pRoom,
            ':sc' => $subjCode, ':sn' => $subjName, ':tc' => $tCode, ':tn' => $tName, ':cr' => $classroom, ':t' => $now,
        ]);

        set_flash($clashWarn !== '' ? 'warning' : 'success', 'บันทึกตารางเรียนคาบที่ ' . $periodNo . ' วัน' . thai_weekday_short($dow) . ' เรียบร้อยแล้ว' . $clashWarn);
        redirect($backUrl);
    } elseif ($action === 'delete_slot') {
        $delId = (int)($_POST['slot_id'] ?? 0);
        if ($delId > 0) {
            $pdo->prepare('DELETE FROM class_timetables WHERE id = :id')->execute([':id' => $delId]);
            set_flash('success', 'ลบคาบเรียนออกจากตารางเรียบร้อยแล้ว');
        }
        redirect($backUrl);
    }
}

// โหลดตารางเรียนของห้องที่เลือก
$ttStmt = $pdo->prepare('
    SELECT * FROM class_timetables
    WHERE semester = :s AND academic_year = :y AND class_level = :lv AND room = :rm
    ORDER BY day_of_week ASC, period_no ASC
');
$ttStmt->execute([':s' => $semester, ':y' => $acadYear, ':lv' => $level, ':rm' => $room]);
$grid = [];
foreach ($ttStmt->fetchAll() as $row) {
    $grid[(int)$row['day_of_week']][(int)$row['period_no']] = $row;
}

$regRoomStmt = $pdo->prepare("
    SELECT cr.*, COALESCE(NULLIF(cr.group_name, ''), sg.group_name, 'ไม่ระบุกลุ่มสาระ') AS disp_group,
           COALESCE(sg.sort_order, 99) AS g_sort
    FROM course_registrations cr
    LEFT JOIN subject_groups sg ON sg.id = cr.group_id
    WHERE cr.semester = :s AND cr.academic_year = :y AND cr.class_level = :lv
      AND (cr.room = :rm OR cr.room = '')
    ORDER BY g_sort ASC, cr.subject_code ASC
");
$regRoomStmt->execute([':s' => $semester, ':y' => $acadYear, ':lv' => $level, ':rm' => $room]);
$roomRegistered = $regRoomStmt->fetchAll();

$subjectsAll = $pdo->query("
    SELECT s.subject_code, s.subject_name, s.class_level, COALESCE(sg.group_name, '') AS group_name
    FROM subjects s
    LEFT JOIN subject_groups sg ON sg.id = s.group_id
    ORDER BY COALESCE(sg.sort_order, 99), s.subject_code ASC
")->fetchAll();
$teachersAll = $pdo->query("SELECT teacher_code, TRIM(first_name || ' ' || last_name) AS full_name FROM teachers WHERE is_active = 1 ORDER BY teacher_code ASC")->fetchAll();

render_admin_layout_start('จัดตารางเรียน / ตารางสอน (จ.–ศ.)', 'class_timetable');
?>

<!-- แถบเลือกภาคเรียน ระดับชั้น ห้องเรียน และปุ่มพิมพ์ -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
        <form method="get" action="class_timetable.php" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <label class="form-label" style="margin:0;">ภาคเรียน:</label>
            <input type="text" name="semester" class="form-control" style="width:58px; text-align:center;" value="<?= e($semester) ?>">
            <label class="form-label" style="margin:0;">ปีการศึกษา:</label>
            <input type="text" name="year" class="form-control" style="width:76px; text-align:center;" value="<?= e($acadYear) ?>">
            <select name="level" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <?php foreach ($levels as $lv): ?>
                    <option value="<?= e($lv) ?>" <?= $level === $lv ? 'selected' : '' ?>><?= e($lv) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="room" class="form-control" style="width:78px;" value="<?= e($room) ?>" placeholder="ห้อง">
            <button type="submit" class="btn btn-secondary btn-sm">แสดงตาราง</button>
        </form>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="course_registration.php?semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>&level=<?= rawurlencode($level) ?>&room=<?= rawurlencode($room) ?>" class="btn btn-secondary btn-sm">
                <?= svg_icon('clipboard', 14) ?> ลงทะเบียนวิชาห้องนี้ (<?= count($roomRegistered) ?>)
            </a>
            <button type="button" class="btn btn-secondary btn-sm" onclick="togglePeriodConfig()">
                <?= svg_icon('settings', 14) ?> ตั้งเวลาคาบเรียน (<?= $maxPeriod ?> คาบ · เริ่ม <?= e($periods[1][0]) ?> น.)
            </button>
            <a href="../timetable_print.php?mode=class&semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>&level=<?= rawurlencode($level) ?>&room=<?= rawurlencode($room) ?>" target="_blank" class="btn btn-primary btn-sm">
                <?= svg_icon('print', 14) ?> พิมพ์ตารางเรียนห้องนี้ (A4 แนวนอน)
            </a>
        </div>
    </div>
</div>

<!-- กล่องตั้งค่าเวลาเรียนแต่ละคาบและพักกลางวัน (มีผลทั้งโรงเรียน) -->
<div id="periodConfigCard" class="card" style="margin-bottom:18px; display:none; border-left:4px solid var(--accent);">
    <div class="card-header">
        <h2><?= svg_icon('settings', 18) ?> ตั้งค่าเวลาเรียนแต่ละคาบและเวลาพักกลางวัน (มีผลกับตารางสอน/ตารางเรียนทั้งโรงเรียน)</h2>
        <button type="button" class="btn btn-secondary btn-sm" onclick="togglePeriodConfig()">ซ่อนหน้าต่าง</button>
    </div>
    <div class="card-body">
        <!-- แถบตั้งค่าด่วนและตัวคำนวณเวลาอัตโนมัติ -->
        <div style="background:var(--surface-soft); border:1px solid var(--border); border-radius:8px; padding:12px 14px; margin-bottom:14px;">
            <div style="font-size:13px; font-weight:700; color:var(--primary); margin-bottom:8px;">ตั้งค่าด่วน (คลิกเพื่อเติมเวลาอัตโนมัติ แล้วแก้ไขรายคาบเพิ่มเติมได้):</div>
            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:12px;">
                <button type="button" class="btn btn-secondary btn-sm" onclick="applyPreset('09:00', 50, 8, 3, 60)">เริ่ม 09:00 · คาบละ 50 นาที · พักหลังคาบ 3 (11:30–12:30)</button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="applyPreset('09:00', 60, 7, 3, 60)">เริ่ม 09:00 · คาบละ 60 นาที · พักหลังคาบ 3 (12:00–13:00)</button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="applyPreset('08:30', 50, 8, 4, 60)">เริ่ม 08:30 · คาบละ 50 นาที · พักหลังคาบ 4 (11:50–12:50)</button>
            </div>
            <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; border-top:1px dashed var(--border); padding-top:10px;">
                <div>
                    <label class="form-label" style="font-size:12px; margin-bottom:3px;">เริ่มคาบ 1</label>
                    <input type="time" id="genStart" class="form-control" style="width:115px; padding:5px 8px;" value="<?= e($periods[1][0]) ?>">
                </div>
                <div>
                    <label class="form-label" style="font-size:12px; margin-bottom:3px;">คาบละ (นาที)</label>
                    <input type="number" id="genDur" class="form-control" style="width:90px; padding:5px 8px;" min="20" max="120" value="50">
                </div>
                <div>
                    <label class="form-label" style="font-size:12px; margin-bottom:3px;">พักกลางวัน (นาที)</label>
                    <input type="number" id="genLunchDur" class="form-control" style="width:105px; padding:5px 8px;" min="20" max="120" value="60">
                </div>
                <button type="button" class="btn btn-primary btn-sm" onclick="autoGeneratePeriods()">คำนวณเวลาทุกคาบอัตโนมัติ</button>
            </div>
        </div>

        <form method="post" action="class_timetable.php?semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>&level=<?= rawurlencode($level) ?>&room=<?= rawurlencode($room) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_period_config">
            <input type="hidden" name="semester" value="<?= e($semester) ?>">
            <input type="hidden" name="academic_year" value="<?= e($acadYear) ?>">
            <input type="hidden" name="class_level" value="<?= e($level) ?>">
            <input type="hidden" name="room" value="<?= e($room) ?>">

            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap:10px; margin-bottom:14px;">
                <div class="form-group" style="margin:0;">
                    <label class="form-label">จำนวนคาบเรียนต่อวัน</label>
                    <select name="period_count" id="cfgPeriodCount" class="form-control" onchange="syncPeriodRows()">
                        <?php for ($pc = 4; $pc <= 12; $pc++): ?>
                            <option value="<?= $pc ?>" <?= $maxPeriod === $pc ? 'selected' : '' ?>><?= $pc ?> คาบ / วัน</option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">ตำแหน่งคอลัมน์พักกลางวัน</label>
                    <select name="lunch_after" id="cfgLunchAfter" class="form-control">
                        <option value="0" <?= $lunchAfter === 0 ? 'selected' : '' ?>>ไม่มีคอลัมน์พักกลางวัน</option>
                        <?php for ($la = 1; $la <= 11; $la++): ?>
                            <option value="<?= $la ?>" <?= $lunchAfter === $la ? 'selected' : '' ?>>พักหลังคาบที่ <?= $la ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">เวลาเริ่มพัก</label>
                    <input type="time" name="lunch_start" id="cfgLunchStart" class="form-control" value="<?= e($ttCfg['lunch_start']) ?>">
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">เวลาสิ้นสุดพัก</label>
                    <input type="time" name="lunch_end" id="cfgLunchEnd" class="form-control" value="<?= e($ttCfg['lunch_end']) ?>">
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">ข้อความคอลัมน์พัก</label>
                    <input type="text" name="lunch_label" class="form-control" value="<?= e($ttCfg['lunch_label']) ?>" placeholder="พักกลางวัน">
                </div>
            </div>

            <div id="periodInputsGrid" style="display:grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap:10px; margin-bottom:16px;">
                <?php for ($pi = 1; $pi <= 12; $pi++): ?>
                    <?php
                    $ps = $periods[$pi][0] ?? sprintf('%02d:00', min(22, 8 + $pi));
                    $pe = $periods[$pi][1] ?? sprintf('%02d:50', min(22, 8 + $pi));
                    ?>
                    <div class="period-cfg-item" data-pno="<?= $pi ?>" style="border:1px solid var(--border); border-radius:8px; padding:10px; background:#fff; <?= $pi > $maxPeriod ? 'display:none;' : '' ?>">
                        <div style="font-weight:700; font-size:13px; color:var(--primary); margin-bottom:6px;">คาบที่ <?= $pi ?></div>
                        <div style="display:flex; align-items:center; gap:6px;">
                            <input type="time" name="p_start[<?= $pi ?>]" id="cfgPStart<?= $pi ?>" class="form-control" style="padding:5px 6px; font-size:13px;" value="<?= e($ps) ?>">
                            <span>–</span>
                            <input type="time" name="p_end[<?= $pi ?>]" id="cfgPEnd<?= $pi ?>" class="form-control" style="padding:5px 6px; font-size:13px;" value="<?= e($pe) ?>">
                        </div>
                    </div>
                <?php endfor; ?>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:8px;">
                <button type="button" class="btn btn-secondary" onclick="togglePeriodConfig()">ยกเลิก</button>
                <button type="submit" class="btn btn-success"><?= svg_icon('save', 15) ?> บันทึกเวลาคาบเรียนทั้งโรงเรียน</button>
            </div>
        </form>
    </div>
</div>

<!-- ฟอร์มจัดคาบเรียน -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-header">
        <h2><?= svg_icon('plus', 18) ?> เพิ่ม / แก้ไขคาบเรียน ชั้น <?= e($level) ?>/<?= e($room) ?> (ภาคเรียนที่ <?= e($semester) ?>/<?= e($acadYear) ?>)</h2>
        <span style="font-size:12.5px; color:var(--text-muted);">คลิกที่ช่องตารางด้านล่างเพื่อเลือกวันและคาบได้ทันที</span>
    </div>
    <div class="card-body">
        <form method="post" action="class_timetable.php?semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>&level=<?= rawurlencode($level) ?>&room=<?= rawurlencode($room) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_slot">
            <input type="hidden" name="semester" value="<?= e($semester) ?>">
            <input type="hidden" name="academic_year" value="<?= e($acadYear) ?>">
            <input type="hidden" name="class_level" value="<?= e($level) ?>">
            <input type="hidden" name="room" value="<?= e($room) ?>">

            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap:10px; margin-bottom:10px;">
                <div class="form-group" style="margin:0;">
                    <label class="form-label">วันเรียน</label>
                    <select name="day_of_week" id="ttDow" class="form-control">
                        <?php for ($d = 1; $d <= 5; $d++): ?>
                            <option value="<?= $d ?>">วัน<?= e(thai_weekday_short($d)) ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">คาบที่</label>
                    <select name="period_no" id="ttPeriod" class="form-control">
                        <?php foreach ($periods as $pNo => $pTime): ?>
                            <option value="<?= $pNo ?>" data-start="<?= e($pTime[0]) ?>" data-end="<?= e($pTime[1]) ?>">คาบ <?= $pNo ?> (<?= e($pTime[0]) ?>–<?= e($pTime[1]) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">เลือกรายวิชาจากทะเบียน</label>
                    <select id="ttSubjPick" class="form-control">
                        <option value="">-- เลือกวิชาหรือพิมพ์เอง --</option>
                        <?php if (!empty($roomRegistered)): ?>
                            <optgroup label="รายวิชาที่ลงทะเบียนเรียนของชั้น <?= e($level) ?>/<?= e($room) ?> (เติมครูและห้องอัตโนมัติ)">
                                <?php foreach ($roomRegistered as $rr): ?>
                                    <option value="<?= e($rr['subject_code']) ?>"
                                            data-name="<?= e($rr['subject_name']) ?>"
                                            data-tcode="<?= e($rr['teacher_code']) ?>"
                                            data-tname="<?= e($rr['teacher_name']) ?>"
                                            data-classroom="<?= e($rr['classroom']) ?>">
                                        [<?= e($rr['disp_group']) ?>] <?= e($rr['subject_code']) ?> <?= e($rr['subject_name']) ?><?= $rr['teacher_name'] !== '' ? ' · ' . e($rr['teacher_name']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <optgroup label="รายวิชาทั้งหมดในคลัง">
                            <?php foreach ($subjectsAll as $sb): ?>
                                <option value="<?= e($sb['subject_code']) ?>" data-name="<?= e($sb['subject_name']) ?>">
                                    <?= e($sb['subject_code']) ?> <?= e($sb['subject_name']) ?><?= $sb['group_name'] !== '' ? ' (' . e($sb['group_name']) . ')' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">รหัสวิชา</label>
                    <input type="text" name="subject_code" id="ttSubjCode" class="form-control" placeholder="เช่น ท21101">
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">ชื่อรายวิชา / กิจกรรม *</label>
                    <input type="text" name="subject_name" id="ttSubjName" class="form-control" required placeholder="เช่น ภาษาไทย / แนะแนว">
                </div>
            </div>

            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap:10px; align-items:end;">
                <div class="form-group" style="margin:0;">
                    <label class="form-label">ครูผู้สอน</label>
                    <select name="teacher_code" id="ttTeacher" class="form-control">
                        <option value="">-- ไม่ระบุครู --</option>
                        <?php foreach ($teachersAll as $t): ?>
                            <option value="<?= e($t['teacher_code']) ?>" data-name="<?= e($t['full_name']) ?>">
                                <?= e($t['teacher_code']) ?> — <?= e($t['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="teacher_name" id="ttTeacherName" value="">
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">ห้องเรียน / อาคาร</label>
                    <input type="text" name="classroom" id="ttClassroom" class="form-control" placeholder="เช่น ห้อง 302 / Lab คอม">
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">เวลาเริ่ม</label>
                    <input type="time" name="start_time" id="ttStart" class="form-control" value="<?= e($periods[1][0]) ?>">
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">เวลาสิ้นสุด</label>
                    <input type="time" name="end_time" id="ttEnd" class="form-control" value="<?= e($periods[1][1]) ?>">
                </div>
                <div>
                    <button type="submit" class="btn btn-success btn-block"><?= svg_icon('save', 15) ?> บันทึกคาบเรียน</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ตารางเรียน จันทร์ - ศุกร์ (8 คาบ) -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('timetable', 18) ?> ตารางเรียนชั้น <?= e($level) ?>/<?= e($room) ?> — ภาคเรียนที่ <?= e($semester) ?>/<?= e($acadYear) ?></h2>
    </div>
    <div class="table-responsive">
        <table class="data-table" style="table-layout:fixed; min-width:960px;">
            <thead>
                <tr>
                    <th class="text-center" style="width:92px;">วัน / คาบ</th>
                    <?php foreach ($periods as $pNo => $pTime): ?>
                        <th class="text-center">
                            คาบ <?= $pNo ?><br>
                            <span style="font-size:11px; font-weight:400;"><?= e($pTime[0]) ?>–<?= e($pTime[1]) ?></span>
                        </th>
                        <?php if ($lunchAfter > 0 && $pNo === $lunchAfter): ?>
                            <th class="text-center" style="width:46px; background:#FEF9C3; color:#854D0E;">พัก</th>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php for ($d = 1; $d <= 5; $d++): ?>
                    <tr>
                        <td class="text-center" style="background:#F1F5F9; font-weight:700; color:var(--primary);">วัน<?= e(thai_weekday_short($d)) ?></td>
                        <?php foreach ($periods as $pNo => $pTime): ?>
                            <?php $cell = $grid[$d][$pNo] ?? null; ?>
                            <td style="padding:6px; vertical-align:top; cursor:pointer; background:<?= $cell ? '#F0F7FF' : '#fff' ?>;"
                                onclick="fillTimetableSlot(<?= $d ?>, <?= $pNo ?>, <?= e(json_encode($cell ?: null, JSON_UNESCAPED_UNICODE)) ?>)">
                                <?php if ($cell): ?>
                                    <div style="font-size:11.5px; font-weight:700; color:var(--primary);"><?= e($cell['subject_code']) ?></div>
                                    <div style="font-size:12.5px; font-weight:700; line-height:1.25;"><?= e($cell['subject_name']) ?></div>
                                    <?php if ($cell['teacher_name'] !== ''): ?>
                                        <div style="font-size:11px; color:var(--text-muted); margin-top:2px;"><?= e($cell['teacher_name']) ?></div>
                                    <?php endif; ?>
                                    <?php if ($cell['classroom'] !== ''): ?>
                                        <div style="font-size:11px; color:var(--secondary);"><?= e($cell['classroom']) ?></div>
                                    <?php endif; ?>
                                    <form method="post" action="class_timetable.php?semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>&level=<?= rawurlencode($level) ?>&room=<?= rawurlencode($room) ?>" style="margin-top:4px;" onclick="event.stopPropagation();" onsubmit="return confirm('ลบคาบนี้?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_slot">
                                        <input type="hidden" name="slot_id" value="<?= (int)$cell['id'] ?>">
                                        <button type="submit" style="border:none; background:none; color:#DC2626; font-size:11px; cursor:pointer; padding:0;">[ลบ]</button>
                                    </form>
                                <?php else: ?>
                                    <div style="text-align:center; color:#CBD5E1; font-size:11.5px; padding:12px 0;">+ เพิ่ม</div>
                                <?php endif; ?>
                            </td>
                            <?php if ($lunchAfter > 0 && $pNo === $lunchAfter && $d === 1): ?>
                                <td rowspan="5" class="text-center" style="background:#FEFCE8; color:#854D0E; font-weight:700; writing-mode:vertical-rl; font-size:12.5px;"><?= e($lunchText) ?></td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function () {
    var selSubj = document.getElementById('ttSubjPick');
    var selPer  = document.getElementById('ttPeriod');
    var selTea  = document.getElementById('ttTeacher');

    if (selSubj) {
        selSubj.addEventListener('change', function () {
            var opt = this.options[this.selectedIndex];
            if (!opt || !opt.value) return;
            document.getElementById('ttSubjCode').value = opt.value;
            document.getElementById('ttSubjName').value = opt.getAttribute('data-name') || '';
            var tCode = opt.getAttribute('data-tcode') || '';
            var tName = opt.getAttribute('data-tname') || '';
            var cRoom = opt.getAttribute('data-classroom') || '';
            if (tCode && selTea) {
                selTea.value = tCode;
                document.getElementById('ttTeacherName').value = tName;
            }
            if (cRoom) {
                document.getElementById('ttClassroom').value = cRoom;
            }
        });
    }
    if (selPer) {
        selPer.addEventListener('change', function () {
            var opt = this.options[this.selectedIndex];
            if (!opt) return;
            document.getElementById('ttStart').value = opt.getAttribute('data-start') || '08:30';
            document.getElementById('ttEnd').value   = opt.getAttribute('data-end') || '09:20';
        });
    }
    if (selTea) {
        selTea.addEventListener('change', function () {
            var opt = this.options[this.selectedIndex];
            document.getElementById('ttTeacherName').value = opt ? (opt.getAttribute('data-name') || '') : '';
        });
    }

    window.fillTimetableSlot = function (dow, periodNo, cell) {
        document.getElementById('ttDow').value = String(dow);
        document.getElementById('ttPeriod').value = String(periodNo);
        var opt = selPer.options[selPer.selectedIndex];
        document.getElementById('ttStart').value = (cell && cell.start_time) ? cell.start_time : (opt ? opt.getAttribute('data-start') : '09:00');
        document.getElementById('ttEnd').value   = (cell && cell.end_time) ? cell.end_time : (opt ? opt.getAttribute('data-end') : '09:50');
        document.getElementById('ttSubjCode').value  = cell ? (cell.subject_code || '') : '';
        document.getElementById('ttSubjName').value  = cell ? (cell.subject_name || '') : '';
        document.getElementById('ttTeacher').value   = cell ? (cell.teacher_code || '') : '';
        document.getElementById('ttTeacherName').value = cell ? (cell.teacher_name || '') : '';
        document.getElementById('ttClassroom').value = cell ? (cell.classroom || '') : '';
        document.getElementById('ttSubjName').focus();
    };

    function toMin(hhmm) {
        var parts = String(hhmm || '09:00').split(':');
        return (parseInt(parts[0], 10) || 0) * 60 + (parseInt(parts[1], 10) || 0);
    }
    function fromMin(total) {
        total = ((total % 1440) + 1440) % 1440;
        var h = Math.floor(total / 60);
        var m = total % 60;
        return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
    }

    window.togglePeriodConfig = function () {
        var box = document.getElementById('periodConfigCard');
        if (!box) return;
        box.style.display = (box.style.display === 'none' || box.style.display === '') ? 'block' : 'none';
    };

    window.syncPeriodRows = function () {
        var cnt = parseInt(document.getElementById('cfgPeriodCount').value, 10) || 8;
        document.querySelectorAll('#periodInputsGrid .period-cfg-item').forEach(function (el) {
            var pno = parseInt(el.getAttribute('data-pno'), 10);
            el.style.display = (pno <= cnt) ? '' : 'none';
        });
    };

    window.autoGeneratePeriods = function () {
        var cnt      = parseInt(document.getElementById('cfgPeriodCount').value, 10) || 8;
        var lunchAft = parseInt(document.getElementById('cfgLunchAfter').value, 10) || 0;
        var cur      = toMin(document.getElementById('genStart').value || '09:00');
        var dur      = Math.max(20, Math.min(120, parseInt(document.getElementById('genDur').value, 10) || 50));
        var lDur     = Math.max(20, Math.min(120, parseInt(document.getElementById('genLunchDur').value, 10) || 60));

        for (var i = 1; i <= cnt; i++) {
            var st = cur;
            var et = cur + dur;
            var elS = document.getElementById('cfgPStart' + i);
            var elE = document.getElementById('cfgPEnd' + i);
            if (elS) elS.value = fromMin(st);
            if (elE) elE.value = fromMin(et);
            cur = et;
            if (lunchAft > 0 && i === lunchAft) {
                document.getElementById('cfgLunchStart').value = fromMin(cur);
                cur += lDur;
                document.getElementById('cfgLunchEnd').value = fromMin(cur);
            }
        }
        syncPeriodRows();
    };

    window.applyPreset = function (startHHMM, durMin, count, lunchAfter, lunchMin) {
        document.getElementById('genStart').value       = startHHMM;
        document.getElementById('genDur').value         = String(durMin);
        document.getElementById('genLunchDur').value    = String(lunchMin);
        document.getElementById('cfgPeriodCount').value = String(count);
        document.getElementById('cfgLunchAfter').value  = String(lunchAfter);
        autoGeneratePeriods();
    };
})();
</script>

<?php render_admin_layout_end(); ?>

