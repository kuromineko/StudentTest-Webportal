<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/spreadsheet.php';

$teacher  = require_teacher('../');
$pdo      = db();
$assigned = get_teacher_teaching_courses((string)$teacher['teacher_code']);

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$regId         = isset($_GET['reg_id']) ? (int)$_GET['reg_id'] : 0;
$activeSubject = resolve_teacher_teaching_course($esId, $regId, $teacher);

if (!$activeSubject) {
    set_flash('warning', 'ยังไม่มีรายวิชาที่ได้รับมอบหมายให้คุณ กรุณาติดต่อฝ่ายวิชาการ');
    redirect('index.php');
}

$esId        = (int)$activeSubject['id'];
$subjectCode = (string)$activeSubject['subject_code'];
$classLevel  = (string)$activeSubject['class_level'];
$roomFilter  = trim((string)($_GET['room'] ?? ($activeSubject['room'] ?? '')));
$attendDate  = trim((string)($_GET['date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attendDate)) {
    $attendDate = date('Y-m-d');
}
$schoolPeriods = standard_school_periods();
$maxPeriodNo   = max(1, count($schoolPeriods));
$periodNo      = max(1, min($maxPeriodNo, (int)($_GET['period'] ?? 1)));

// ห้องเรียนในระดับชั้นนี้
$roomStmt = $pdo->prepare("SELECT DISTINCT room FROM students WHERE (:lvl = '' OR level = :lvl2) AND room != '' ORDER BY CAST(room AS INTEGER), room");
$roomStmt->execute([':lvl' => $classLevel, ':lvl2' => $classLevel]);
$rooms = $roomStmt->fetchAll(PDO::FETCH_COLUMN);

// บันทึกการเช็คชื่อ (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('attendance.php?es_id=' . $esId . '&room=' . rawurlencode($roomFilter) . '&date=' . rawurlencode($attendDate) . '&period=' . $periodNo);
    }

    $statuses = $_POST['status'] ?? [];
    $notes    = $_POST['note'] ?? [];
    $now      = date('Y-m-d H:i:s');

    if (is_array($statuses) && !empty($statuses)) {
        $curTerm = current_academic_term();
        $attSem  = trim((string)($activeSubject['semester'] ?? '')) ?: $curTerm['semester'];
        $attYear = trim((string)($activeSubject['academic_year'] ?? '')) ?: $curTerm['academic_year'];
        $pdo->beginTransaction();
        try {
            $upsert = $pdo->prepare('
                INSERT INTO attendance_records (semester, academic_year, subject_code, class_level, room, attend_date, period_no, student_id, status, note, recorded_by, updated_at)
                VALUES (:sem, :yr, :sc, :lv, :rm, :dt, :pr, :sid, :st, :nt, :by, :t)
                ON CONFLICT(subject_code, attend_date, period_no, student_id) DO UPDATE SET
                    semester = CASE WHEN excluded.semester != \'\' THEN excluded.semester ELSE attendance_records.semester END,
                    academic_year = CASE WHEN excluded.academic_year != \'\' THEN excluded.academic_year ELSE attendance_records.academic_year END,
                    status = excluded.status,
                    note = excluded.note,
                    recorded_by = excluded.recorded_by,
                    updated_at = excluded.updated_at
            ');
            $saved = 0;
            foreach ($statuses as $sid => $stVal) {
                $sidStr = trim((string)$sid);
                $stStr  = in_array((string)$stVal, ['present', 'late', 'leave', 'absent', 'truant'], true) ? (string)$stVal : 'present';
                $ntStr  = trim((string)($notes[$sid] ?? ''));
                $upsert->execute([
                    ':sem' => $attSem,
                    ':yr'  => $attYear,
                    ':sc'  => $subjectCode,
                    ':lv'  => $classLevel,
                    ':rm'  => $roomFilter,
                    ':dt'  => $attendDate,
                    ':pr'  => $periodNo,
                    ':sid' => $sidStr,
                    ':st'  => $stStr,
                    ':nt'  => $ntStr,
                    ':by'  => (string)$teacher['teacher_code'],
                    ':t'   => $now,
                ]);
                $saved++;
            }
            $pdo->commit();
            set_flash('success', "บันทึกการเช็คชื่อวันที่ " . format_thai_date_only($attendDate) . " คาบที่ {$periodNo} จำนวน {$saved} คนเรียบร้อยแล้ว");
        } catch (Throwable $ex) {
            $pdo->rollBack();
            set_flash('error', 'เกิดข้อผิดพลาดในการบันทึกเช็คชื่อ: ' . $ex->getMessage());
        }
    }

    redirect('attendance.php?es_id=' . $esId . '&room=' . rawurlencode($roomFilter) . '&date=' . rawurlencode($attendDate) . '&period=' . $periodNo);
}

// โหลดรายชื่อนักเรียน
$sql = "SELECT student_id, student_name, level, room FROM students WHERE (:lvl = '' OR level = :lvl2)";
$params = [':lvl' => $classLevel, ':lvl2' => $classLevel];
if ($roomFilter !== '') {
    $sql .= ' AND room = :rm';
    $params[':rm'] = $roomFilter;
}
$sql .= ' ORDER BY CAST(room AS INTEGER), room, student_id ASC';
$stuStmt = $pdo->prepare($sql);
$stuStmt->execute($params);
$students = $stuStmt->fetchAll();

// โหลดสถานะเช็คชื่อของวันและคาบที่เลือก
$dayMap = [];
$dStmt = $pdo->prepare('SELECT student_id, status, note FROM attendance_records WHERE subject_code = :sc AND attend_date = :dt AND period_no = :pr');
$dStmt->execute([':sc' => $subjectCode, ':dt' => $attendDate, ':pr' => $periodNo]);
foreach ($dStmt->fetchAll() as $dr) {
    $dayMap[(string)$dr['student_id']] = $dr;
}

// โหลดสรุปเวลาเรียนสะสมทั้งหมดของรายวิชานี้
$sumMap = [];
$sumStmt = $pdo->prepare("
    SELECT student_id,
           COUNT(*) AS total_sessions,
           SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS c_present,
           SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) AS c_late,
           SUM(CASE WHEN status = 'leave' THEN 1 ELSE 0 END) AS c_leave,
           SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS c_absent,
           SUM(CASE WHEN status = 'truant' THEN 1 ELSE 0 END) AS c_truant
    FROM attendance_records
    WHERE subject_code = :sc
    GROUP BY student_id
");
$sumStmt->execute([':sc' => $subjectCode]);
foreach ($sumStmt->fetchAll() as $sr) {
    $sumMap[(string)$sr['student_id']] = $sr;
}

// วันที่เคยเช็คชื่อแล้วของวิชานี้
$histDatesStmt = $pdo->prepare('SELECT DISTINCT attend_date, period_no FROM attendance_records WHERE subject_code = :sc ORDER BY attend_date DESC, period_no DESC LIMIT 12');
$histDatesStmt->execute([':sc' => $subjectCode]);
$recentSessions = $histDatesStmt->fetchAll();

// ส่งออก Excel สรุปเวลาเรียน
if (isset($_GET['export']) && $_GET['export'] === 'xlsx') {
    $xlRows = [];
    $seq = 1;
    foreach ($students as $st) {
        $sid = (string)$st['student_id'];
        $sm  = $sumMap[$sid] ?? ['total_sessions' => 0, 'c_present' => 0, 'c_late' => 0, 'c_leave' => 0, 'c_absent' => 0, 'c_truant' => 0];
        $tot = (int)$sm['total_sessions'];
        $att = (int)$sm['c_present'] + (int)$sm['c_late'];
        $pct = $tot > 0 ? round(($att / $tot) * 100, 1) : 100.0;
        $xlRows[] = [
            (string)$seq++,
            $sid,
            (string)$st['student_name'],
            $st['level'] . ($st['room'] !== '' ? '/' . $st['room'] : ''),
            (string)$tot,
            (string)$sm['c_present'],
            (string)$sm['c_late'],
            (string)$sm['c_leave'],
            (string)$sm['c_absent'],
            (string)($sm['c_truant'] ?? 0),
            $tot > 0 ? ($pct . '%') : '-',
            ($tot > 0 && $pct < 80.0) ? 'เสี่ยง มส. (<80%)' : 'มีสิทธิ์สอบ',
        ];
    }
    $safeCode = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $subjectCode);
    StSpreadsheet::downloadXlsx('attendance_' . $safeCode . '_' . date('Ymd') . '.xlsx', [[
        'name'    => 'Attendance_' . $subjectCode,
        'headers' => ['ที่', 'รหัสนักเรียน', 'ชื่อ - นามสกุล', 'ชั้น/ห้อง', 'รวมคาบ', 'มา', 'สาย', 'ลา', 'ขาด', 'หนีเรียน', 'ร้อยละเข้าเรียน', 'สิทธิ์สอบ (≥80%)'],
        'rows'    => $xlRows,
        'widths'  => [7, 15, 30, 11, 10, 8, 8, 8, 8, 10, 15, 18],
    ]]);
}

render_teacher_layout_start('เช็คชื่อและบันทึกเวลาเรียน', 'attendance', $activeSubject);
?>

<!-- แถบเลือกวิชา ห้อง วันที่ คาบ และปุ่มพิมพ์ -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
        <form method="get" action="attendance.php" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <select name="es_id" class="form-control" style="width:auto; min-width:230px;" onchange="this.form.submit()">
                <?php foreach ($assigned as $a): ?>
                    <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === $esId ? 'selected' : '' ?>>
                        <?= e($a['subject_code']) ?> <?= e($a['subject_name']) ?> (<?= e($a['class_level']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="room" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="">ทุกห้อง</option>
                <?php foreach ($rooms as $rm): ?>
                    <option value="<?= e($rm) ?>" <?= $roomFilter === $rm ? 'selected' : '' ?>>ห้อง <?= e($rm) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="date" class="form-control" style="width:auto;" value="<?= e($attendDate) ?>" onchange="this.form.submit()">
            <select name="period" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <?php foreach ($schoolPeriods as $p => $pt): ?>
                    <option value="<?= $p ?>" <?= $periodNo === $p ? 'selected' : '' ?>>คาบที่ <?= $p ?> (<?= e($pt[0]) ?>–<?= e($pt[1]) ?>)</option>
                <?php endforeach; ?>
            </select>
        </form>

        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="attendance_print.php?es_id=<?= $esId ?>&room=<?= rawurlencode($roomFilter) ?>" target="_blank" class="btn btn-primary btn-sm">
                <?= svg_icon('print', 14) ?> พิมพ์สรุปเวลาเรียน (A4)
            </a>
            <a href="attendance.php?es_id=<?= $esId ?>&room=<?= rawurlencode($roomFilter) ?>&export=xlsx" class="btn btn-success btn-sm">
                <?= svg_icon('excel', 14) ?> ส่งออก Excel
            </a>
        </div>
    </div>
</div>

<!-- ตารางเช็คชื่อรายวัน/รายคาบ -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-header">
        <h2><?= svg_icon('check_circle', 18) ?> เช็คชื่อ: <?= e(format_thai_date_weekday($attendDate)) ?> · คาบที่ <?= $periodNo ?></h2>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <button type="button" class="btn btn-secondary btn-sm" onclick="markAllStatus('present')">ตั้งเป็น "มาเรียน" ทั้งหมด</button>
            <span class="badge <?= !empty($dayMap) ? 'badge-published' : 'badge-draft' ?>">
                <?= !empty($dayMap) ? 'บันทึกคาบนี้แล้ว (' . count($dayMap) . ' คน)' : 'ยังไม่ได้บันทึกคาบนี้' ?>
            </span>
        </div>
    </div>

    <form method="post" action="attendance.php?es_id=<?= $esId ?>&room=<?= rawurlencode($roomFilter) ?>&date=<?= rawurlencode($attendDate) ?>&period=<?= $periodNo ?>">
        <?= csrf_field() ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width:48px;">ที่</th>
                        <th style="width:105px;">รหัส</th>
                        <th>ชื่อ - นามสกุล</th>
                        <th class="text-center" style="width:75px;">ห้อง</th>
                        <th class="text-center" style="width:360px;">สถานะการเข้าเรียน (คาบที่ <?= $periodNo ?>)</th>
                        <th class="text-center" style="width:185px;">สะสม (มา/สาย/ลา/ขาด/หนี)</th>
                        <th style="width:155px;">หมายเหตุ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr><td colspan="7" class="text-center" style="padding:28px; color:var(--text-muted);">ไม่พบรายชื่อนักเรียนในระดับชั้นนี้</td></tr>
                    <?php else: ?>
                        <?php foreach ($students as $i => $st): ?>
                            <?php
                            $sid    = (string)$st['student_id'];
                            $curSt  = (string)($dayMap[$sid]['status'] ?? 'present');
                            $curNt  = (string)($dayMap[$sid]['note'] ?? '');
                            $sm     = $sumMap[$sid] ?? ['total_sessions' => 0, 'c_present' => 0, 'c_late' => 0, 'c_leave' => 0, 'c_absent' => 0, 'c_truant' => 0];
                            $totS   = (int)$sm['total_sessions'];
                            $pctS   = $totS > 0 ? round((((int)$sm['c_present'] + (int)$sm['c_late']) / $totS) * 100, 1) : 100.0;
                            $riskMs = ($totS > 0 && $pctS < 80.0);
                            ?>
                            <tr>
                                <td class="text-center"><?= $i + 1 ?></td>
                                <td><strong><?= e($sid) ?></strong></td>
                                <td>
                                    <?= e($st['student_name']) ?>
                                    <?php if ($riskMs): ?>
                                        <span class="badge badge-improve" style="font-size:11px; margin-left:4px;">เสี่ยง มส. (<?= $pctS ?>%)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?= e($st['level']) ?><?= $st['room'] !== '' ? '/' . e($st['room']) : '' ?></td>
                                <td class="text-center">
                                    <div style="display:inline-flex; gap:10px; flex-wrap:wrap; justify-content:center; font-size:13px;">
                                        <label style="cursor:pointer; color:#15803D; font-weight:700;">
                                            <input type="radio" class="att-radio" name="status[<?= e($sid) ?>]" value="present" <?= $curSt === 'present' ? 'checked' : '' ?>> มา
                                        </label>
                                        <label style="cursor:pointer; color:#B45309; font-weight:700;">
                                            <input type="radio" class="att-radio" name="status[<?= e($sid) ?>]" value="late" <?= $curSt === 'late' ? 'checked' : '' ?>> สาย
                                        </label>
                                        <label style="cursor:pointer; color:#0369A1; font-weight:700;">
                                            <input type="radio" class="att-radio" name="status[<?= e($sid) ?>]" value="leave" <?= $curSt === 'leave' ? 'checked' : '' ?>> ลา
                                        </label>
                                        <label style="cursor:pointer; color:#DC2626; font-weight:700;">
                                            <input type="radio" class="att-radio" name="status[<?= e($sid) ?>]" value="absent" <?= $curSt === 'absent' ? 'checked' : '' ?>> ขาด
                                        </label>
                                        <label style="cursor:pointer; color:#7F1D1D; font-weight:700; background:#FEF2F2; padding:1px 6px; border-radius:999px; border:1px solid #FCA5A5;">
                                            <input type="radio" class="att-radio" name="status[<?= e($sid) ?>]" value="truant" <?= $curSt === 'truant' ? 'checked' : '' ?>> หนีเรียน
                                        </label>
                                    </div>
                                </td>
                                <td class="text-center" style="font-size:12.5px;">
                                    <?php if ($totS > 0): ?>
                                        <span style="color:#15803D;"><?= (int)$sm['c_present'] ?></span> /
                                        <span style="color:#B45309;"><?= (int)$sm['c_late'] ?></span> /
                                        <span style="color:#0369A1;"><?= (int)$sm['c_leave'] ?></span> /
                                        <span style="color:#DC2626; font-weight:700;"><?= (int)$sm['c_absent'] ?></span> /
                                        <span style="color:#7F1D1D; font-weight:800;"><?= (int)($sm['c_truant'] ?? 0) ?></span>
                                        <strong style="margin-left:4px;">(<?= $pctS ?>%)</strong>
                                    <?php else: ?>
                                        <span style="color:var(--text-muted);">ยังไม่เช็ค</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <input type="text" name="note[<?= e($sid) ?>]" class="form-control" style="padding:4px 8px; font-size:12.5px;" value="<?= e($curNt) ?>" placeholder="เช่น ลาป่วย">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if (!empty($students)): ?>
            <div class="card-body" style="border-top:1px solid var(--border); display:flex; justify-content:flex-end;">
                <button type="submit" class="btn btn-success btn-lg">
                    <?= svg_icon('save', 17) ?> บันทึกการเช็คชื่อคาบนี้ (<?= count($students) ?> คน)
                </button>
            </div>
        <?php endif; ?>
    </form>
</div>

<?php if (!empty($recentSessions)): ?>
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('history', 17) ?> ประวัติวันที่เคยเช็คชื่อล่าสุดของวิชานี้ (คลิกเพื่อดู/แก้ไข)</h2>
    </div>
    <div class="card-body" style="padding:12px 18px; display:flex; gap:8px; flex-wrap:wrap;">
        <?php foreach ($recentSessions as $rs): ?>
            <?php $isCur = ((string)$rs['attend_date'] === $attendDate && (int)$rs['period_no'] === $periodNo); ?>
            <a href="attendance.php?es_id=<?= $esId ?>&room=<?= rawurlencode($roomFilter) ?>&date=<?= rawurlencode((string)$rs['attend_date']) ?>&period=<?= (int)$rs['period_no'] ?>"
               class="btn <?= $isCur ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
                <?= e(format_thai_date_only($rs['attend_date'])) ?> (คาบ <?= (int)$rs['period_no'] ?>)
            </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<script>
function markAllStatus(val) {
    document.querySelectorAll('.att-radio[value="' + val + '"]').forEach(function (r) { r.checked = true; });
}
</script>

<?php render_teacher_layout_end(); ?>

