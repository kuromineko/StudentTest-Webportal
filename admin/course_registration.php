<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo     = db();
$now     = date('Y-m-d H:i:s');
$defTerm = current_academic_term();

$semester = trim((string)($_GET['semester'] ?? $defTerm['semester']));
$acadYear = trim((string)($_GET['year'] ?? $defTerm['academic_year']));
$level    = trim((string)($_GET['level'] ?? ''));
$room     = trim((string)($_GET['room'] ?? '__auto__'));
$showAll  = !empty($_GET['show_all']);

$stuLevels = $pdo->query("SELECT DISTINCT level FROM students WHERE level != '' ORDER BY level ASC")->fetchAll(PDO::FETCH_COLUMN);
$allLevels = array_values(array_unique(array_merge($stuLevels, standard_class_levels())));
if ($level === '' && !empty($allLevels)) {
    $level = (string)$allLevels[0];
}

$roomStmt = $pdo->prepare("SELECT DISTINCT room FROM students WHERE level = :lv AND room != '' ORDER BY CAST(room AS INTEGER), room");
$roomStmt->execute([':lv' => $level]);
$rooms = $roomStmt->fetchAll(PDO::FETCH_COLUMN);
if ($room === '__auto__') {
    $room = !empty($rooms) ? (string)$rooms[0] : '1';
}

$baseParams = 'semester=' . rawurlencode($semester)
    . '&year=' . rawurlencode($acadYear)
    . '&level=' . rawurlencode($level)
    . '&room=' . rawurlencode($room)
    . ($showAll ? '&show_all=1' : '');

// ===================== จัดการ POST =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pSem   = trim((string)($_POST['semester'] ?? $semester));
    $pYear  = trim((string)($_POST['academic_year'] ?? $acadYear));
    $pLevel = trim((string)($_POST['class_level'] ?? $level));
    $pRoom  = trim((string)($_POST['room'] ?? $room));
    $pAll   = !empty($_POST['show_all']);
    $back   = 'course_registration.php?semester=' . rawurlencode($pSem)
        . '&year=' . rawurlencode($pYear)
        . '&level=' . rawurlencode($pLevel)
        . '&room=' . rawurlencode($pRoom)
        . ($pAll ? '&show_all=1' : '');

    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect($back);
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        // โหลดแผนที่ครูและกลุ่มสาระ
        $teacherMap = [];
        foreach ($pdo->query("SELECT teacher_code, TRIM(first_name || ' ' || last_name) AS full_name FROM teachers")->fetchAll() as $tr) {
            $teacherMap[(string)$tr['teacher_code']] = (string)$tr['full_name'];
        }
        $groupMap = [];
        foreach (get_all_subject_groups() as $gr) {
            $groupMap[(int)$gr['id']] = (string)$gr['group_name'];
        }

        if ($action === 'batch_register') {
            $picked = $_POST['pick'] ?? [];
            $tCodes = $_POST['row_teacher'] ?? [];
            $crVals = $_POST['row_credits'] ?? [];
            $cRooms = $_POST['row_classroom'] ?? [];
            $applyRooms = ($pRoom === '__all_rooms__');

            if (!is_array($picked) || empty($picked)) {
                set_flash('warning', 'กรุณาติ๊กเลือกอย่างน้อย 1 รายวิชาก่อนกดลงทะเบียน');
                redirect($back);
            }

            // ห้องเป้าหมาย (ถ้าเลือกทุกห้องแบบกระจายแต่ละห้อง หรือห้องเดียว)
            $targetRooms = [$pRoom];
            if ($applyRooms) {
                $rS = $pdo->prepare("SELECT DISTINCT room FROM students WHERE level = :lv AND room != '' ORDER BY CAST(room AS INTEGER), room");
                $rS->execute([':lv' => $pLevel]);
                $foundRooms = $rS->fetchAll(PDO::FETCH_COLUMN);
                $targetRooms = !empty($foundRooms) ? $foundRooms : [''];
            }

            $subLookup = [];
            foreach ($pdo->query('SELECT * FROM subjects')->fetchAll() as $sr) {
                $subLookup[(string)$sr['subject_code']] = $sr;
            }

            $upsert = $pdo->prepare('
                INSERT INTO course_registrations
                    (semester, academic_year, class_level, room, subject_code, subject_name, group_id, group_name, subject_type, credits, teacher_code, teacher_name, classroom, created_at)
                VALUES (:s, :y, :lv, :rm, :sc, :sn, :gid, :gn, :st, :cr, :tc, :tn, :cl, :t)
                ON CONFLICT(semester, academic_year, class_level, room, subject_code) DO UPDATE SET
                    subject_name = excluded.subject_name,
                    group_id     = excluded.group_id,
                    group_name   = excluded.group_name,
                    subject_type = excluded.subject_type,
                    credits      = excluded.credits,
                    teacher_code = CASE WHEN excluded.teacher_code != \'\' THEN excluded.teacher_code ELSE course_registrations.teacher_code END,
                    teacher_name = CASE WHEN excluded.teacher_name != \'\' THEN excluded.teacher_name ELSE course_registrations.teacher_name END,
                    classroom    = CASE WHEN excluded.classroom != \'\' THEN excluded.classroom ELSE course_registrations.classroom END
            ');

            $pdo->beginTransaction();
            $cnt = 0;
            foreach ($picked as $scRaw) {
                $sc = trim((string)$scRaw);
                if (!isset($subLookup[$sc])) {
                    continue;
                }
                $sub   = $subLookup[$sc];
                $gid   = (int)($sub['group_id'] ?? 0);
                $gName = $groupMap[$gid] ?? 'ยังไม่ระบุกลุ่มสาระ';
                $sType = (string)($sub['subject_type'] ?? 'พื้นฐาน');
                $tc    = trim((string)($tCodes[$sc] ?? ''));
                $tn    = $tc !== '' ? ($teacherMap[$tc] ?? '') : '';
                $cr    = isset($crVals[$sc]) && is_numeric($crVals[$sc])
                    ? max(0.0, min(10.0, (float)$crVals[$sc]))
                    : (float)($sub['credits'] ?? 1.0);
                $clRoom = trim((string)($cRooms[$sc] ?? ''));

                foreach ($targetRooms as $trm) {
                    $upsert->execute([
                        ':s'   => $pSem,
                        ':y'   => $pYear,
                        ':lv'  => $pLevel,
                        ':rm'  => (string)$trm,
                        ':sc'  => $sc,
                        ':sn'  => (string)$sub['subject_name'],
                        ':gid' => $gid,
                        ':gn'  => $gName,
                        ':st'  => $sType,
                        ':cr'  => $cr,
                        ':tc'  => $tc,
                        ':tn'  => $tn,
                        ':cl'  => $clRoom,
                        ':t'   => $now,
                    ]);
                    $cnt++;
                }
            }
            $pdo->commit();
            $roomLabel = $pRoom !== '' ? ($pLevel . '/' . $pRoom) : ($pLevel . ' (ทุกห้อง)');
            set_flash('success', "ลงทะเบียนรายวิชาให้ชั้น {$roomLabel} ภาคเรียน {$pSem}/{$pYear} สำเร็จ {$cnt} รายการ");
        } elseif ($action === 'update_reg') {
            $regId  = (int)($_POST['reg_id'] ?? 0);
            $tc     = trim((string)($_POST['teacher_code'] ?? ''));
            $tn     = $tc !== '' ? ($teacherMap[$tc] ?? '') : '';
            $cr     = max(0.0, min(10.0, (float)($_POST['credits'] ?? 1.0)));
            $clRoom = trim((string)($_POST['classroom'] ?? ''));

            if ($regId > 0) {
                $pdo->prepare('UPDATE course_registrations SET teacher_code = :tc, teacher_name = :tn, credits = :cr, classroom = :cl WHERE id = :id')
                    ->execute([':tc' => $tc, ':tn' => $tn, ':cr' => $cr, ':cl' => $clRoom, ':id' => $regId]);
                set_flash('success', 'อัปเดตข้อมูลครูผู้สอนและห้องเรียนของรายวิชาที่ลงทะเบียนเรียบร้อยแล้ว');
            }
        } elseif ($action === 'delete_reg') {
            $regId = (int)($_POST['reg_id'] ?? 0);
            if ($regId > 0) {
                $pdo->prepare('DELETE FROM course_registrations WHERE id = :id')->execute([':id' => $regId]);
                set_flash('success', 'ถอนรายวิชาออกจากการลงทะเบียนของห้องนี้เรียบร้อยแล้ว');
            }
        } elseif ($action === 'copy_from_room') {
            $srcKey = trim((string)($_POST['source_key'] ?? ''));
            $parts  = explode('|', $srcKey);
            if (count($parts) !== 4) {
                set_flash('error', 'กรุณาเลือกห้องเรียนต้นทางที่ต้องการคัดลอก');
                redirect($back);
            }
            [$srcSem, $srcYear, $srcLvl, $srcRoom] = $parts;
            $srcStmt = $pdo->prepare('SELECT * FROM course_registrations WHERE semester = :s AND academic_year = :y AND class_level = :lv AND room = :rm');
            $srcStmt->execute([':s' => $srcSem, ':y' => $srcYear, ':lv' => $srcLvl, ':rm' => $srcRoom]);
            $srcRows = $srcStmt->fetchAll();

            if (empty($srcRows)) {
                set_flash('warning', 'ไม่พบรายวิชาในห้องต้นทางที่เลือก');
                redirect($back);
            }

            $upsert = $pdo->prepare('
                INSERT INTO course_registrations
                    (semester, academic_year, class_level, room, subject_code, subject_name, group_id, group_name, subject_type, credits, teacher_code, teacher_name, classroom, created_at)
                VALUES (:s, :y, :lv, :rm, :sc, :sn, :gid, :gn, :st, :cr, :tc, :tn, :cl, :t)
                ON CONFLICT(semester, academic_year, class_level, room, subject_code) DO UPDATE SET
                    subject_name = excluded.subject_name,
                    group_id     = excluded.group_id,
                    group_name   = excluded.group_name,
                    subject_type = excluded.subject_type,
                    credits      = excluded.credits,
                    teacher_code = excluded.teacher_code,
                    teacher_name = excluded.teacher_name,
                    classroom    = excluded.classroom
            ');
            $pdo->beginTransaction();
            foreach ($srcRows as $sr) {
                $upsert->execute([
                    ':s'   => $pSem,
                    ':y'   => $pYear,
                    ':lv'  => $pLevel,
                    ':rm'  => $pRoom,
                    ':sc'  => (string)$sr['subject_code'],
                    ':sn'  => (string)$sr['subject_name'],
                    ':gid' => (int)$sr['group_id'],
                    ':gn'  => (string)$sr['group_name'],
                    ':st'  => (string)$sr['subject_type'],
                    ':cr'  => (float)$sr['credits'],
                    ':tc'  => (string)$sr['teacher_code'],
                    ':tn'  => (string)$sr['teacher_name'],
                    ':cl'  => (string)$sr['classroom'],
                    ':t'   => $now,
                ]);
            }
            $pdo->commit();
            set_flash('success', 'คัดลอกแผนการลงทะเบียนจำนวน ' . count($srcRows) . ' รายวิชาจาก ' . $srcLvl . ($srcRoom !== '' ? '/' . $srcRoom : '') . " ({$srcSem}/{$srcYear}) เรียบร้อยแล้ว");
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', 'เกิดข้อผิดพลาด: ' . $ex->getMessage());
    }

    redirect($back);
}

// ===================== โหลดข้อมูลสำหรับแสดงผล =====================
$allGroups   = get_all_subject_groups();
$allTeachers = $pdo->query("SELECT teacher_code, TRIM(first_name || ' ' || last_name) AS full_name FROM teachers WHERE is_active = 1 ORDER BY teacher_code ASC")->fetchAll();

// รายวิชาที่ลงทะเบียนแล้วในห้องเป้าหมาย
$regStmt = $pdo->prepare("
    SELECT cr.*, COALESCE(NULLIF(cr.group_name, ''), sg.group_name, 'ยังไม่ระบุกลุ่มสาระ') AS disp_group,
           COALESCE(sg.sort_order, 99) AS g_sort
    FROM course_registrations cr
    LEFT JOIN subject_groups sg ON sg.id = cr.group_id
    WHERE cr.semester = :s AND cr.academic_year = :y AND cr.class_level = :lv AND cr.room = :rm
    ORDER BY g_sort ASC, cr.subject_type ASC, cr.subject_code ASC
");
$regStmt->execute([':s' => $semester, ':y' => $acadYear, ':lv' => $level, ':rm' => $room]);
$registered = $regStmt->fetchAll();

$regMap       = [];
$regByGroup   = [];
$totalCredits = 0.0;
foreach ($registered as $r) {
    $regMap[(string)$r['subject_code']] = $r;
    $gLabel = (string)$r['disp_group'];
    $regByGroup[$gLabel][] = $r;
    $totalCredits += (float)$r['credits'];
}

// นับจำนวนนักเรียนในห้องนี้
$stuCntStmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE level = :lv AND (:rm = '' OR room = :rm2)");
$stuCntStmt->execute([':lv' => $level, ':rm' => $room, ':rm2' => $room]);
$roomStuCount = (int)$stuCntStmt->fetchColumn();

// คลังรายวิชาแยกตามกลุ่มสาระสำหรับเลือกติ๊กลงทะเบียน
$subSql = "
    SELECT s.*, COALESCE(sg.group_name, 'ยังไม่ระบุกลุ่มสาระ') AS group_name,
           COALESCE(sg.group_code, '99') AS group_code,
           COALESCE(sg.sort_order, 99) AS g_sort
    FROM subjects s
    LEFT JOIN subject_groups sg ON sg.id = s.group_id
";
$subParams = [];
if (!$showAll && $level !== '') {
    $subSql .= " WHERE (s.class_level = '' OR s.class_level = :lv)";
    $subParams[':lv'] = $level;
}
$subSql .= ' ORDER BY g_sort ASC, s.subject_code ASC';
$subStmt = $pdo->prepare($subSql);
$subStmt->execute($subParams);
$catalogByGroup = [];
foreach ($subStmt->fetchAll() as $sub) {
    $gKey = (int)($sub['group_id'] ?? 0);
    if (!isset($catalogByGroup[$gKey])) {
        $catalogByGroup[$gKey] = [
            'id'    => $gKey,
            'code'  => (string)$sub['group_code'],
            'name'  => (string)$sub['group_name'],
            'items' => [],
        ];
    }
    $catalogByGroup[$gKey]['items'][] = $sub;
}

// ห้องเรียนอื่นๆ ที่เคยลงทะเบียนไว้ (สำหรับปุ่มคัดลอก 1 คลิก)
$copySources = $pdo->query("
    SELECT semester, academic_year, class_level, room, COUNT(*) AS cnt
    FROM course_registrations
    GROUP BY semester, academic_year, class_level, room
    ORDER BY academic_year DESC, semester DESC, class_level ASC, CAST(room AS INTEGER), room ASC
")->fetchAll();

$roomDisplay = $level . ($room !== '' ? '/' . $room : ' (ทุกห้อง)');

render_admin_layout_start('ลงทะเบียนรายวิชาประจำห้องเรียน (แยกตามกลุ่มสาระ)', 'course_registration');
?>

<!-- แถบเลือกภาคเรียน / ระดับชั้น / ห้องเรียน -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-body" style="padding:14px 18px;">
        <form method="get" action="course_registration.php" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <label class="form-label" style="margin:0;">ภาคเรียน:</label>
            <input type="text" name="semester" class="form-control" style="width:68px; text-align:center;" value="<?= e($semester) ?>">
            <label class="form-label" style="margin:0;">ปีการศึกษา:</label>
            <input type="text" name="year" class="form-control" style="width:86px; text-align:center;" value="<?= e($acadYear) ?>">
            <label class="form-label" style="margin:0;">ระดับชั้น:</label>
            <select name="level" class="form-control" style="width:auto;" onchange="this.form.room.value='__auto__'; this.form.submit()">
                <?php foreach ($allLevels as $lv): ?>
                    <option value="<?= e($lv) ?>" <?= $lv === $level ? 'selected' : '' ?>><?= e($lv) ?></option>
                <?php endforeach; ?>
            </select>
            <label class="form-label" style="margin:0;">ห้อง:</label>
            <select name="room" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="" <?= $room === '' ? 'selected' : '' ?>>ทุกห้องในชั้น <?= e($level) ?></option>
                <?php foreach ($rooms as $rm): ?>
                    <option value="<?= e($rm) ?>" <?= (string)$rm === $room ? 'selected' : '' ?>>ห้อง <?= e($rm) ?></option>
                <?php endforeach; ?>
                <?php if ($room !== '' && !in_array($room, $rooms, true)): ?>
                    <option value="<?= e($room) ?>" selected>ห้อง <?= e($room) ?></option>
                <?php endif; ?>
            </select>
            <?php if ($showAll): ?><input type="hidden" name="show_all" value="1"><?php endif; ?>
            <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('search', 14) ?> แสดงข้อมูล</button>

            <div style="margin-left:auto; display:flex; gap:8px; flex-wrap:wrap;">
                <a href="registration_print.php?semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>&level=<?= rawurlencode($level) ?>&room=<?= rawurlencode($room) ?>" target="_blank" class="btn btn-secondary btn-sm">
                    <?= svg_icon('print', 14) ?> พิมพ์แผนลงทะเบียน (A4)
                </a>
                <a href="class_timetable.php?semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>&level=<?= rawurlencode($level) ?>&room=<?= rawurlencode($room !== '' ? $room : '1') ?>" class="btn btn-success btn-sm">
                    <?= svg_icon('timetable', 14) ?> ไปจัดตารางสอนห้องนี้
                </a>
            </div>
        </form>
    </div>
</div>

<!-- สรุปภาพรวมของห้องนี้ + คัดลอกจากห้องอื่น -->
<div class="stats-grid" style="margin-bottom:18px;">
    <div class="stat-card">
        <div class="stat-icon blue"><?= svg_icon('school', 22) ?></div>
        <div>
            <div class="stat-value"><?= e($roomDisplay) ?></div>
            <div class="stat-label">ห้องเรียนที่กำลังจัดการ (เทอม <?= e($semester) ?>/<?= e($acadYear) ?>)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><?= svg_icon('book', 22) ?></div>
        <div>
            <div class="stat-value"><?= count($registered) ?> วิชา</div>
            <div class="stat-label">ลงทะเบียนเรียนแล้ว (<?= count($regByGroup) ?> กลุ่มสาระ)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon gold"><?= svg_icon('award', 22) ?></div>
        <div>
            <div class="stat-value"><?= e(format_score_num($totalCredits)) ?></div>
            <div class="stat-label">หน่วยกิตรวมประจำภาคเรียน</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><?= svg_icon('users', 22) ?></div>
        <div>
            <div class="stat-value"><?= number_format($roomStuCount) ?> คน</div>
            <div class="stat-label">นักเรียนในชั้น/ห้องนี้</div>
        </div>
    </div>
</div>

<!-- 1. รายวิชาที่ลงทะเบียนเรียนแล้วของห้องนี้ (แยกตามกลุ่มสาระ) -->
<div class="card" style="margin-bottom:22px;">
    <div class="card-header">
        <h2><?= svg_icon('check_circle', 18) ?> รายวิชาที่ลงทะเบียนเรียนแล้ว — ชั้น <?= e($roomDisplay) ?> (<?= count($registered) ?> วิชา · <?= e(format_score_num($totalCredits)) ?> หน่วยกิต)</h2>
        <?php if (!empty($copySources)): ?>
            <form method="post" action="course_registration.php?<?= e($baseParams) ?>" style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;" onsubmit="return confirm('ยืนยันคัดลอกแผนการลงทะเบียนจากห้องต้นทางมายัง <?= e($roomDisplay) ?> ?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="copy_from_room">
                <input type="hidden" name="semester" value="<?= e($semester) ?>">
                <input type="hidden" name="academic_year" value="<?= e($acadYear) ?>">
                <input type="hidden" name="class_level" value="<?= e($level) ?>">
                <input type="hidden" name="room" value="<?= e($room) ?>">
                <?php if ($showAll): ?><input type="hidden" name="show_all" value="1"><?php endif; ?>
                <select name="source_key" class="form-control" style="width:auto; padding:6px 10px; font-size:13px;" required>
                    <option value="">-- คัดลอกชุดวิชาจากห้องอื่น --</option>
                    <?php foreach ($copySources as $cs): ?>
                        <?php
                        $k = $cs['semester'] . '|' . $cs['academic_year'] . '|' . $cs['class_level'] . '|' . $cs['room'];
                        if ($cs['semester'] === $semester && $cs['academic_year'] === $acadYear && $cs['class_level'] === $level && (string)$cs['room'] === $room) {
                            continue;
                        }
                        $lbl = $cs['class_level'] . ($cs['room'] !== '' ? '/' . $cs['room'] : ' (ทุกห้อง)') . " · เทอม {$cs['semester']}/{$cs['academic_year']} ({$cs['cnt']} วิชา)";
                        ?>
                        <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-secondary btn-sm">คัดลอก</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:185px;">กลุ่มสาระการเรียนรู้</th>
                    <th style="width:105px;">รหัสวิชา</th>
                    <th>ชื่อรายวิชา</th>
                    <th style="width:210px;">ครูผู้สอนประจำห้อง</th>
                    <th class="text-center" style="width:85px;">หน่วยกิต</th>
                    <th style="width:135px;">ห้องเรียน / อาคาร</th>
                    <th class="text-center" style="width:140px;">จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($registered)): ?>
                    <tr>
                        <td colspan="7" class="text-center" style="padding:28px; color:var(--text-muted);">
                            ยังไม่มีรายวิชาที่ลงทะเบียนเรียนสำหรับ <strong><?= e($roomDisplay) ?></strong> — เลือกติ๊กรายวิชาแยกตามกลุ่มสาระในกล่องด้านล่างแล้วกดลงทะเบียนได้ทันที
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($registered as $r): ?>
                        <tr>
                            <td><span class="badge badge-fair" style="white-space:normal; text-align:left;"><?= e($r['disp_group']) ?></span></td>
                            <td><strong><?= e($r['subject_code']) ?></strong></td>
                            <td>
                                <strong><?= e($r['subject_name']) ?></strong>
                                <div style="font-size:12px; color:var(--text-muted);"><?= e($r['subject_type'] ?: 'พื้นฐาน') ?></div>
                            </td>
                            <td colspan="4" style="padding:6px 8px;">
                                <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                                    <form method="post" action="course_registration.php?<?= e($baseParams) ?>" style="display:flex; gap:6px; align-items:center; flex:1; flex-wrap:wrap;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_reg">
                                        <input type="hidden" name="reg_id" value="<?= (int)$r['id'] ?>">
                                        <input type="hidden" name="semester" value="<?= e($semester) ?>">
                                        <input type="hidden" name="academic_year" value="<?= e($acadYear) ?>">
                                        <input type="hidden" name="class_level" value="<?= e($level) ?>">
                                        <input type="hidden" name="room" value="<?= e($room) ?>">
                                        <?php if ($showAll): ?><input type="hidden" name="show_all" value="1"><?php endif; ?>

                                        <select name="teacher_code" class="form-control" style="flex:2; min-width:160px; padding:5px 8px; font-size:13px;">
                                            <option value="">-- ยังไม่ระบุครูผู้สอน --</option>
                                            <?php foreach ($allTeachers as $tc): ?>
                                                <option value="<?= e($tc['teacher_code']) ?>" <?= (string)$r['teacher_code'] === (string)$tc['teacher_code'] ? 'selected' : '' ?>>
                                                    <?= e($tc['full_name']) ?> (<?= e($tc['teacher_code']) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="number" name="credits" class="form-control" min="0" max="10" step="0.5" value="<?= e((string)$r['credits']) ?>" style="width:72px; padding:5px 6px; text-align:center; font-size:13px;">
                                        <input type="text" name="classroom" class="form-control" value="<?= e($r['classroom']) ?>" placeholder="ห้องเรียน" style="flex:1; min-width:105px; padding:5px 8px; font-size:13px;">
                                        <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('save', 13) ?> บันทึก</button>
                                    </form>
                                    <form method="post" action="course_registration.php?<?= e($baseParams) ?>" style="display:inline;" onsubmit="return confirm('ถอนรายวิชา <?= e($r['subject_code']) ?> ออกจากห้อง <?= e($roomDisplay) ?> ?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_reg">
                                        <input type="hidden" name="reg_id" value="<?= (int)$r['id'] ?>">
                                        <input type="hidden" name="semester" value="<?= e($semester) ?>">
                                        <input type="hidden" name="academic_year" value="<?= e($acadYear) ?>">
                                        <input type="hidden" name="class_level" value="<?= e($level) ?>">
                                        <input type="hidden" name="room" value="<?= e($room) ?>">
                                        <?php if ($showAll): ?><input type="hidden" name="show_all" value="1"><?php endif; ?>
                                        <button type="submit" class="btn btn-danger btn-sm" title="ถอนรายวิชา"><?= svg_icon('trash', 13) ?></button>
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

<!-- 2. เลือกรายวิชาจากคลังแยกตามกลุ่มสาระเพื่อลงทะเบียนให้ห้องนี้ -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('plus', 18) ?> เลือกรายวิชาแยกตามกลุ่มสาระเพื่อลงทะเบียนให้ชั้น <?= e($roomDisplay) ?></h2>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <?php if ($showAll): ?>
                <a href="course_registration.php?semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>&level=<?= rawurlencode($level) ?>&room=<?= rawurlencode($room) ?>" class="btn btn-secondary btn-sm">แสดงเฉพาะวิชาชั้น <?= e($level) ?></a>
            <?php else: ?>
                <a href="course_registration.php?semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>&level=<?= rawurlencode($level) ?>&room=<?= rawurlencode($room) ?>&show_all=1" class="btn btn-secondary btn-sm">แสดงทุกรายวิชาในคลัง</a>
            <?php endif; ?>
            <a href="master_data.php?tab=groups" class="btn btn-secondary btn-sm"><?= svg_icon('list', 14) ?> จัดการกลุ่มสาระ/เพิ่มวิชา</a>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($catalogByGroup)): ?>
            <div class="alert alert-warning">
                <?= svg_icon('info', 18) ?>
                <div>
                    ไม่พบรายวิชาสำหรับระดับชั้น <strong><?= e($level) ?></strong> ในคลัง —
                    <a href="master_data.php?tab=subjects" style="color:var(--primary); font-weight:700; text-decoration:underline;">เพิ่มรายวิชาแยกตามกลุ่มสาระที่นี่</a>
                    หรือกดปุ่ม <strong>แสดงทุกรายวิชาในคลัง</strong> ด้านบน
                </div>
            </div>
        <?php else: ?>
            <form method="post" action="course_registration.php?<?= e($baseParams) ?>" id="batchRegForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="batch_register">
                <input type="hidden" name="semester" value="<?= e($semester) ?>">
                <input type="hidden" name="academic_year" value="<?= e($acadYear) ?>">
                <input type="hidden" name="class_level" value="<?= e($level) ?>">
                <input type="hidden" name="room" value="<?= e($room) ?>">
                <?php if ($showAll): ?><input type="hidden" name="show_all" value="1"><?php endif; ?>

                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px; padding:10px 14px; background:var(--surface-soft); border:1px solid var(--border); border-radius:8px;">
                    <div style="font-size:13.5px; color:var(--text-muted);">
                        ติ๊กเลือกรายวิชาที่ห้อง <strong><?= e($roomDisplay) ?></strong> เรียนในภาคเรียนนี้ พร้อมเลือกครูผู้สอนประจำห้องและห้องเรียน แล้วกดปุ่มยืนยันด้านล่าง
                    </div>
                    <div style="display:flex; gap:8px;">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="toggleAllReg(true)">ติ๊กทั้งหมด</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="toggleAllReg(false)">ล้างการติ๊ก</button>
                        <button type="submit" class="btn btn-success btn-sm"><?= svg_icon('save', 14) ?> บันทึกลงทะเบียนที่เลือก</button>
                    </div>
                </div>

                <?php foreach ($catalogByGroup as $grp): ?>
                    <div style="border:1px solid var(--border); border-radius:8px; margin-bottom:14px; overflow:hidden;">
                        <div style="background:#EFF6FF; padding:9px 14px; border-bottom:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; gap:8px;">
                            <strong style="color:var(--primary); font-size:14.5px;">
                                กลุ่มสาระการเรียนรู้ <?= e($grp['name']) ?> (<?= count($grp['items']) ?> วิชา)
                            </strong>
                            <button type="button" class="btn btn-secondary btn-sm" style="padding:3px 9px; font-size:12px;" onclick="toggleGroupReg(<?= (int)$grp['id'] ?>)">
                                เลือกทั้งกลุ่มนี้
                            </button>
                        </div>
                        <div class="table-responsive">
                            <table class="data-table" style="margin:0;">
                                <thead>
                                    <tr>
                                        <th class="text-center" style="width:46px;">เลือก</th>
                                        <th style="width:110px;">รหัสวิชา</th>
                                        <th>ชื่อรายวิชา</th>
                                        <th style="width:225px;">ครูผู้สอนประจำห้อง</th>
                                        <th class="text-center" style="width:88px;">หน่วยกิต</th>
                                        <th style="width:140px;">ห้องเรียน/อาคาร</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($grp['items'] as $sub): ?>
                                        <?php
                                        $sc = (string)$sub['subject_code'];
                                        $ex = $regMap[$sc] ?? null;
                                        $defTchr = $ex ? (string)$ex['teacher_code'] : '';
                                        $defCr   = $ex ? (string)$ex['credits'] : (string)($sub['credits'] ?? '1.0');
                                        $defClr  = $ex ? (string)$ex['classroom'] : ($room !== '' ? ('ห้อง ' . $level . '/' . $room) : '');
                                        ?>
                                        <tr style="<?= $ex ? 'background:#F0FDF4;' : '' ?>">
                                            <td class="text-center">
                                                <input type="checkbox" name="pick[]" value="<?= e($sc) ?>"
                                                       class="reg-chk" data-group="<?= (int)$grp['id'] ?>"
                                                       style="width:17px; height:17px; cursor:pointer;" <?= $ex ? '' : '' ?>>
                                            </td>
                                            <td>
                                                <strong><?= e($sc) ?></strong>
                                                <?php if ($ex): ?>
                                                    <div><span class="badge badge-published" style="font-size:11px; padding:1px 6px;">ลงทะเบียนแล้ว</span></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <strong><?= e($sub['subject_name']) ?></strong>
                                                <div style="font-size:12px; color:var(--text-muted);">
                                                    <?= e($sub['subject_type'] ?: 'พื้นฐาน') ?> · ชั้น <?= e($sub['class_level'] ?: 'ทุกระดับ') ?>
                                                </div>
                                            </td>
                                            <td>
                                                <select name="row_teacher[<?= e($sc) ?>]" class="form-control" style="padding:5px 8px; font-size:13px;" onchange="autoTickRow(this)">
                                                    <option value="">-- เลือกครูผู้สอน --</option>
                                                    <?php foreach ($allTeachers as $tc): ?>
                                                        <option value="<?= e($tc['teacher_code']) ?>" <?= $defTchr === (string)$tc['teacher_code'] ? 'selected' : '' ?>>
                                                            <?= e($tc['full_name']) ?> (<?= e($tc['teacher_code']) ?>)
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td class="text-center">
                                                <input type="number" name="row_credits[<?= e($sc) ?>]" class="form-control" min="0" max="10" step="0.5" value="<?= e($defCr) ?>" style="width:72px; padding:5px 6px; text-align:center; font-size:13px;">
                                            </td>
                                            <td>
                                                <input type="text" name="row_classroom[<?= e($sc) ?>]" class="form-control" value="<?= e($defClr) ?>" placeholder="เช่น ห้อง 201" style="padding:5px 8px; font-size:13px;">
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:16px;">
                    <button type="submit" class="btn btn-success btn-lg">
                        <?= svg_icon('save', 17) ?> บันทึกลงทะเบียนรายวิชาที่เลือกให้ชั้น <?= e($roomDisplay) ?>
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<script>
function toggleAllReg(state) {
    document.querySelectorAll('.reg-chk').forEach(function (c) { c.checked = !!state; });
}
function toggleGroupReg(gid) {
    var boxes = Array.from(document.querySelectorAll('.reg-chk[data-group="' + gid + '"]'));
    var allChecked = boxes.length > 0 && boxes.every(function (c) { return c.checked; });
    boxes.forEach(function (c) { c.checked = !allChecked; });
}
function autoTickRow(sel) {
    if (!sel.value) return;
    var tr = sel.closest('tr');
    if (tr) {
        var chk = tr.querySelector('.reg-chk');
        if (chk) chk.checked = true;
    }
}
</script>

<?php render_admin_layout_end(); ?>

