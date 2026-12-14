<?php
/**
 * แฟ้มดูแลช่วยเหลือนักเรียนรายบุคคล (สำหรับครูที่ปรึกษา)
 * 1. แก้ไขประวัตินักเรียน (รองรับการกรอกเพิ่มเติม/แก้ไขภายหลังกรณีวิชาการนำเข้าจาก Excel) + มาร์คกลุ่มดูแลรายคน
 * 2. บันทึกพฤติกรรม / การขอคำปรึกษา / การติดตามดูแล + แต้มความประพฤติ (ฐาน 100 คะแนน)
 * 3. บันทึกการเยี่ยมบ้านนักเรียน (+ แนบภาพถ่ายเยี่ยมบ้านในพื้นที่ปิดกั้น PDPA)
 * 4. สรุปผลการเรียน (0/ร/มส.) และเวลาเรียนรายวิชา/โฮมรูม
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$teacher   = require_teacher('../');
$pdo       = db();
$tCode     = (string)$teacher['teacher_code'];
$tName     = (string)$teacher['full_name'];
$homerooms = get_teacher_homeroom_classes($tCode);

if (empty($homerooms)) {
    set_flash('info', 'ท่านยังไม่ได้รับการกำหนดให้เป็นครูที่ปรึกษาประจำห้อง กรุณาแจ้งฝ่ายวิชาการกำหนดก่อนใช้งาน');
    redirect('index.php');
}

// เลือกห้องที่ปรึกษา (จาก hr_id หรือจาก student_id ที่ส่งมา)
$reqStuId = trim((string)($_GET['student_id'] ?? ''));
$hrId     = isset($_GET['hr_id']) ? (int)$_GET['hr_id'] : 0;
$activeHr = $homerooms[0];

if ($hrId > 0) {
    foreach ($homerooms as $hr) {
        if ((int)$hr['id'] === $hrId) {
            $activeHr = $hr;
            break;
        }
    }
} elseif ($reqStuId !== '') {
    $stLk = $pdo->prepare('SELECT level, room FROM students WHERE student_id = :sid LIMIT 1');
    $stLk->execute([':sid' => $reqStuId]);
    $stRow = $stLk->fetch();
    if ($stRow) {
        foreach ($homerooms as $hr) {
            if ((string)$hr['class_level'] === (string)$stRow['level']
                && ((string)$hr['room'] === '' || (string)$hr['room'] === (string)$stRow['room'])) {
                $activeHr = $hr;
                break;
            }
        }
    }
}

$hrId       = (int)$activeHr['id'];
$classLevel = (string)$activeHr['class_level'];
$room       = (string)$activeHr['room'];
$semester   = trim((string)($_GET['semester'] ?? $activeHr['semester'])) ?: (string)$activeHr['semester'];
$acadYear   = trim((string)($_GET['year'] ?? $activeHr['academic_year'])) ?: (string)$activeHr['academic_year'];
$roomLabel  = $classLevel . ($room !== '' ? '/' . $room : '');

// โหลดรายชื่อนักเรียนทั้งหมดในห้อง
$stuSql = 'SELECT student_id, student_name, level, room FROM students WHERE level = :lv';
$stuPar = [':lv' => $classLevel];
if ($room !== '') {
    $stuSql .= ' AND room = :rm';
    $stuPar[':rm'] = $room;
}
$stuSql .= ' ORDER BY CAST(room AS INTEGER), room, student_id ASC';
$stStmt = $pdo->prepare($stuSql);
$stStmt->execute($stuPar);
$roomStudents = $stStmt->fetchAll();

if (empty($roomStudents)) {
    set_flash('warning', "ยังไม่มีรายชื่อนักเรียนในชั้น {$roomLabel}");
    redirect('homeroom.php?hr_id=' . $hrId);
}

$activeIdx = 0;
foreach ($roomStudents as $i => $rs) {
    if ((string)$rs['student_id'] === $reqStuId) {
        $activeIdx = $i;
        break;
    }
}
$stu      = $roomStudents[$activeIdx];
$sid      = (string)$stu['student_id'];
$prevStu  = $activeIdx > 0 ? $roomStudents[$activeIdx - 1] : null;
$nextStu  = $activeIdx < count($roomStudents) - 1 ? $roomStudents[$activeIdx + 1] : null;

$validTabs = ['profile', 'care', 'visit', 'academic'];
$activeTab = trim((string)($_GET['tab'] ?? 'profile'));
if (!in_array($activeTab, $validTabs, true)) {
    $activeTab = 'profile';
}

$baseUrl = 'homeroom_student.php?hr_id=' . $hrId
    . '&student_id=' . rawurlencode($sid)
    . '&semester=' . rawurlencode($semester)
    . '&year=' . rawurlencode($acadYear);

// ===================== จัดการ POST Actions =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect($baseUrl . '&tab=' . $activeTab);
    }

    $action = (string)($_POST['action'] ?? '');
    $now    = date('Y-m-d H:i:s');

    if ($action === 'save_profile') {
        $newName      = trim((string)($_POST['student_name'] ?? ''));
        $nickname     = trim((string)($_POST['nickname'] ?? ''));
        $gender       = trim((string)($_POST['gender'] ?? ''));
        $birthDate    = trim((string)($_POST['birth_date'] ?? ''));
        $bloodType    = trim((string)($_POST['blood_type'] ?? ''));
        $phone        = trim((string)($_POST['phone'] ?? ''));
        $address      = trim((string)($_POST['address'] ?? ''));
        $parentName   = trim((string)($_POST['parent_name'] ?? ''));
        $parentRel    = trim((string)($_POST['parent_relation'] ?? 'ผู้ปกครอง'));
        $parentPhone  = trim((string)($_POST['parent_phone'] ?? ''));
        $parentOcc    = trim((string)($_POST['parent_occupation'] ?? ''));
        $familyStatus = trim((string)($_POST['family_status'] ?? ''));
        $income       = trim((string)($_POST['household_income'] ?? ''));
        $travel       = trim((string)($_POST['travel_method'] ?? ''));
        $health       = trim((string)($_POST['health_allergies'] ?? ''));
        $talent       = trim((string)($_POST['special_talent'] ?? ''));
        $careTag      = strtolower(trim((string)($_POST['care_tag'] ?? 'normal')));
        $careSummary  = trim((string)($_POST['care_summary'] ?? ''));

        if (!in_array($careTag, ['normal', 'watch', 'problem', 'special'], true)) {
            $careTag = 'normal';
        }
        if ($birthDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate)) {
            $birthDate = '';
        }

        $pdo->beginTransaction();
        try {
            if ($newName !== '' && $newName !== (string)$stu['student_name']) {
                $pdo->prepare('UPDATE students SET student_name = :nm, updated_at = :dt WHERE student_id = :sid')
                    ->execute([':nm' => $newName, ':dt' => $now, ':sid' => $sid]);
            }

            $up = $pdo->prepare('
                INSERT INTO student_profiles
                    (student_id, nickname, gender, birth_date, blood_type, phone, address,
                     parent_name, parent_relation, parent_phone, parent_occupation,
                     family_status, household_income, travel_method, health_allergies,
                     special_talent, care_tag, care_summary, updated_by, updated_at)
                VALUES
                    (:sid, :nick, :gen, :dob, :bld, :ph, :addr,
                     :pn, :pr, :pph, :pocc,
                     :fstat, :inc, :trv, :hlth,
                     :tal, :tag, :csum, :by, :dt)
                ON CONFLICT(student_id) DO UPDATE SET
                    nickname          = excluded.nickname,
                    gender            = excluded.gender,
                    birth_date        = excluded.birth_date,
                    blood_type        = excluded.blood_type,
                    phone             = excluded.phone,
                    address           = excluded.address,
                    parent_name       = excluded.parent_name,
                    parent_relation   = excluded.parent_relation,
                    parent_phone      = excluded.parent_phone,
                    parent_occupation = excluded.parent_occupation,
                    family_status     = excluded.family_status,
                    household_income  = excluded.household_income,
                    travel_method     = excluded.travel_method,
                    health_allergies  = excluded.health_allergies,
                    special_talent    = excluded.special_talent,
                    care_tag          = excluded.care_tag,
                    care_summary      = excluded.care_summary,
                    updated_by        = excluded.updated_by,
                    updated_at        = excluded.updated_at
            ');
            $up->execute([
                ':sid'   => $sid,
                ':nick'  => $nickname,
                ':gen'   => $gender,
                ':dob'   => $birthDate,
                ':bld'   => $bloodType,
                ':ph'    => $phone,
                ':addr'  => $address,
                ':pn'    => $parentName,
                ':pr'    => $parentRel,
                ':pph'   => $parentPhone,
                ':pocc'  => $parentOcc,
                ':fstat' => $familyStatus,
                ':inc'   => $income,
                ':trv'   => $travel,
                ':hlth'  => $health,
                ':tal'   => $talent,
                ':tag'   => $careTag,
                ':csum'  => $careSummary,
                ':by'    => $tCode,
                ':dt'    => $now,
            ]);
            $pdo->commit();
            set_flash('success', 'บันทึกประวัตินักเรียนและมาร์คกลุ่มดูแลเรียบร้อยแล้ว');
        } catch (Throwable $ex) {
            $pdo->rollBack();
            set_flash('error', 'บันทึกประวัติไม่สำเร็จ: ' . $ex->getMessage());
        }
        redirect($baseUrl . '&tab=profile');
    } elseif ($action === 'add_care_log') {
        $logDate = trim((string)($_POST['log_date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $logDate)) $logDate = date('Y-m-d');
        $logType = strtolower(trim((string)($_POST['log_type'] ?? 'counseling')));
        $validLogTypes = ['counseling', 'behavior_pos', 'behavior_neg', 'academic', 'health', 'parent_contact'];
        if (!in_array($logType, $validLogTypes, true)) $logType = 'counseling';

        $severity = strtolower(trim((string)($_POST['severity'] ?? 'info')));
        if (!in_array($severity, ['info', 'watch', 'urgent'], true)) $severity = 'info';

        $points = (int)($_POST['behavior_points'] ?? 0);
        if ($points > 100) $points = 100;
        if ($points < -100) $points = -100;

        $title      = trim((string)($_POST['title'] ?? ''));
        $detail     = trim((string)($_POST['detail'] ?? ''));
        $actionNote = trim((string)($_POST['action_taken'] ?? ''));
        $followUp   = strtolower(trim((string)($_POST['follow_up_status'] ?? 'open')));
        if (!in_array($followUp, ['open', 'resolved', 'referred'], true)) $followUp = 'open';
        $isConf     = !empty($_POST['is_confidential']) ? 1 : 0;

        if ($title === '') {
            set_flash('error', 'กรุณาระบุหัวข้อบันทึกพฤติกรรม / การให้คำปรึกษา');
            redirect($baseUrl . '&tab=care');
        }

        $ins = $pdo->prepare('
            INSERT INTO student_care_logs
                (semester, academic_year, student_id, class_level, room, log_date, log_type,
                 severity, behavior_points, title, detail, action_taken, follow_up_status,
                 is_confidential, recorded_by, recorded_by_name, created_at)
            VALUES (:s, :y, :sid, :lv, :rm, :ld, :lt, :sev, :pts, :ttl, :dtl, :act, :fst, :cnf, :by, :byn, :dt)
        ');
        $ins->execute([
            ':s'   => $semester,
            ':y'   => $acadYear,
            ':sid' => $sid,
            ':lv'  => $classLevel,
            ':rm'  => $room,
            ':ld'  => $logDate,
            ':lt'  => $logType,
            ':sev' => $severity,
            ':pts' => $points,
            ':ttl' => $title,
            ':dtl' => $detail,
            ':act' => $actionNote,
            ':fst' => $followUp,
            ':cnf' => $isConf,
            ':by'  => $tCode,
            ':byn' => $tName,
            ':dt'  => $now,
        ]);

        // หากเลือกระดับเฝ้าระวัง/เร่งด่วน และติ๊กซิงก์มาร์คดูแล -> อัปเดต care_tag อัตโนมัติ
        if (!empty($_POST['sync_care_tag']) && ($severity === 'watch' || $severity === 'urgent')) {
            $newTag = $severity === 'urgent' ? 'problem' : 'watch';
            $pdo->prepare('
                INSERT INTO student_profiles (student_id, care_tag, care_summary, updated_by, updated_at)
                VALUES (:sid, :tag, :csum, :by, :dt)
                ON CONFLICT(student_id) DO UPDATE SET
                    care_tag     = excluded.care_tag,
                    care_summary = CASE WHEN excluded.care_summary <> \'\' THEN excluded.care_summary ELSE student_profiles.care_summary END,
                    updated_by   = excluded.updated_by,
                    updated_at   = excluded.updated_at
            ')->execute([':sid' => $sid, ':tag' => $newTag, ':csum' => $title, ':by' => $tCode, ':dt' => $now]);
        }

        set_flash('success', 'บันทึกข้อมูลพฤติกรรม / การให้คำปรึกษาเรียบร้อยแล้ว');
        redirect($baseUrl . '&tab=care');
    } elseif ($action === 'update_care_status') {
        $logId = (int)($_POST['log_id'] ?? 0);
        $newSt = strtolower(trim((string)($_POST['new_status'] ?? 'resolved')));
        if ($logId > 0 && in_array($newSt, ['open', 'resolved', 'referred'], true)) {
            $pdo->prepare('UPDATE student_care_logs SET follow_up_status = :st WHERE id = :id AND student_id = :sid')
                ->execute([':st' => $newSt, ':id' => $logId, ':sid' => $sid]);
            set_flash('success', 'อัปเดตสถานะการติดตามเรียบร้อยแล้ว');
        }
        redirect($baseUrl . '&tab=care');
    } elseif ($action === 'delete_care_log') {
        $logId = (int)($_POST['log_id'] ?? 0);
        if ($logId > 0) {
            $pdo->prepare('DELETE FROM student_care_logs WHERE id = :id AND student_id = :sid')
                ->execute([':id' => $logId, ':sid' => $sid]);
            set_flash('success', 'ลบบันทึกเรียบร้อยแล้ว');
        }
        redirect($baseUrl . '&tab=care');
    } elseif ($action === 'add_home_visit') {
        $vDate = trim((string)($_POST['visit_date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $vDate)) $vDate = date('Y-m-d');
        $vType = strtolower(trim((string)($_POST['visit_type'] ?? 'onsite')));
        if (!in_array($vType, ['onsite', 'online', 'parent_meet'], true)) $vType = 'onsite';

        $metPerson  = trim((string)($_POST['met_person'] ?? ''));
        $homeEnv    = trim((string)($_POST['home_environment'] ?? ''));
        $famRel     = trim((string)($_POST['family_relationship'] ?? ''));
        $stuDuty    = trim((string)($_POST['student_duty'] ?? ''));
        $econStatus = trim((string)($_POST['economic_status'] ?? 'พอใช้'));
        $riskScr    = trim((string)($_POST['risk_screening'] ?? 'กลุ่มปกติ'));
        $needsHelp  = trim((string)($_POST['needs_help'] ?? ''));
        $sumNote    = trim((string)($_POST['summary_note'] ?? ''));

        // อัปโหลดภาพถ่ายการเยี่ยมบ้าน (ปลอดภัย: ตรวจ MIME + getimagesize + ตั้งชื่อใหม่สุ่มใน data/home_visits/)
        $photoFile = '';
        if (isset($_FILES['visit_photo']) && ($_FILES['visit_photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $tmp  = (string)$_FILES['visit_photo']['tmp_name'];
            $size = (int)($_FILES['visit_photo']['size'] ?? 0);
            if ($size > 5 * 1024 * 1024) {
                set_flash('error', 'ไฟล์รูปถ่ายเยี่ยมบ้านมีขนาดใหญ่เกิน 5 MB');
                redirect($baseUrl . '&tab=visit');
            }
            $info = @getimagesize($tmp);
            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
                'image/gif'  => 'gif',
            ];
            if (!$info || empty($allowedMimes[$info['mime'] ?? ''])) {
                set_flash('error', 'อนุญาตเฉพาะไฟล์ภาพ JPG, PNG, WebP หรือ GIF เท่านั้น');
                redirect($baseUrl . '&tab=visit');
            }
            $ext = $allowedMimes[$info['mime']];
            $safeSid = preg_replace('/[^a-zA-Z0-9]/', '', $sid) ?: 'stu';
            $photoFile = 'visit_' . $safeSid . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $dest = homeroom_visit_dir() . DIRECTORY_SEPARATOR . $photoFile;
            if (!@move_uploaded_file($tmp, $dest)) {
                $photoFile = '';
                set_flash('warning', 'บันทึกรายละเอียดเยี่ยมบ้านได้ แต่ไม่สามารถบันทึกไฟล์ภาพถ่ายได้ (ตรวจสิทธิ์โฟลเดอร์ data/home_visits)');
            }
        }

        $ins = $pdo->prepare('
            INSERT INTO student_home_visits
                (semester, academic_year, student_id, class_level, room, visit_date, visit_type,
                 met_person, home_environment, family_relationship, student_duty, economic_status,
                 risk_screening, needs_help, summary_note, photo_file, visitor_name, recorded_by, created_at)
            VALUES (:s, :y, :sid, :lv, :rm, :vd, :vt, :mp, :he, :fr, :sd, :ec, :rk, :nh, :sn, :pf, :vn, :by, :dt)
        ');
        $ins->execute([
            ':s'   => $semester,
            ':y'   => $acadYear,
            ':sid' => $sid,
            ':lv'  => $classLevel,
            ':rm'  => $room,
            ':vd'  => $vDate,
            ':vt'  => $vType,
            ':mp'  => $metPerson,
            ':he'  => $homeEnv,
            ':fr'  => $famRel,
            ':sd'  => $stuDuty,
            ':ec'  => $econStatus,
            ':rk'  => $riskScr,
            ':nh'  => $needsHelp,
            ':sn'  => $sumNote,
            ':pf'  => $photoFile,
            ':vn'  => $tName,
            ':by'  => $tCode,
            ':dt'  => $now,
        ]);

        // ซิงก์ผลการคัดกรอง 4 กลุ่มเข้ามาร์คดูแล (Care Tag) อัตโนมัติถ้าเลือกไว้
        if (!empty($_POST['sync_screening_tag'])) {
            $tagMap = [
                'กลุ่มปกติ'   => 'normal',
                'กลุ่มเสี่ยง'  => 'watch',
                'กลุ่มมีปัญหา' => 'problem',
                'กลุ่มพิเศษ'  => 'special',
            ];
            $mappedTag = $tagMap[$riskScr] ?? 'normal';
            $pdo->prepare('
                INSERT INTO student_profiles (student_id, care_tag, care_summary, updated_by, updated_at)
                VALUES (:sid, :tag, :csum, :by, :dt)
                ON CONFLICT(student_id) DO UPDATE SET
                    care_tag     = excluded.care_tag,
                    care_summary = CASE WHEN excluded.care_summary <> \'\' THEN excluded.care_summary ELSE student_profiles.care_summary END,
                    updated_by   = excluded.updated_by,
                    updated_at   = excluded.updated_at
            ')->execute([':sid' => $sid, ':tag' => $mappedTag, ':csum' => $needsHelp, ':by' => $tCode, ':dt' => $now]);
        }

        set_flash('success', 'บันทึกการเยี่ยมบ้านนักเรียนเรียบร้อยแล้ว พร้อมพิมพ์แบบฟอร์ม A4 ทันที');
        redirect($baseUrl . '&tab=visit');
    } elseif ($action === 'delete_home_visit') {
        $vId = (int)($_POST['visit_id'] ?? 0);
        if ($vId > 0) {
            $oldStmt = $pdo->prepare('SELECT photo_file FROM student_home_visits WHERE id = :id AND student_id = :sid LIMIT 1');
            $oldStmt->execute([':id' => $vId, ':sid' => $sid]);
            $oldRow = $oldStmt->fetch();
            if ($oldRow) {
                if (!empty($oldRow['photo_file'])) {
                    $fp = homeroom_visit_dir() . DIRECTORY_SEPARATOR . basename((string)$oldRow['photo_file']);
                    if (is_file($fp)) @unlink($fp);
                }
                $pdo->prepare('DELETE FROM student_home_visits WHERE id = :id AND student_id = :sid')
                    ->execute([':id' => $vId, ':sid' => $sid]);
                set_flash('success', 'ลบบันทึกการเยี่ยมบ้านเรียบร้อยแล้ว');
            }
        }
        redirect($baseUrl . '&tab=visit');
    }
}

// ===================== โหลดข้อมูลครบทุกด้านของนักเรียนคนนี้ =====================
$profStmt = $pdo->prepare('SELECT * FROM student_profiles WHERE student_id = :sid LIMIT 1');
$profStmt->execute([':sid' => $sid]);
$prof = $profStmt->fetch() ?: [
    'nickname' => '', 'gender' => '', 'birth_date' => '', 'blood_type' => '',
    'phone' => '', 'address' => '', 'parent_name' => '', 'parent_relation' => 'ผู้ปกครอง',
    'parent_phone' => '', 'parent_occupation' => '', 'family_status' => '',
    'household_income' => '', 'travel_method' => '', 'health_allergies' => '',
    'special_talent' => '', 'care_tag' => 'normal', 'care_summary' => '',
];

$logsStmt = $pdo->prepare('SELECT * FROM student_care_logs WHERE student_id = :sid ORDER BY log_date DESC, id DESC');
$logsStmt->execute([':sid' => $sid]);
$careLogs = $logsStmt->fetchAll();

$visitsStmt = $pdo->prepare('SELECT * FROM student_home_visits WHERE student_id = :sid ORDER BY visit_date DESC, id DESC');
$visitsStmt->execute([':sid' => $sid]);
$homeVisits = $visitsStmt->fetchAll();

$careSum = get_homeroom_care_summary([$sid], $semester, $acadYear);
$stuLogSum = $careSum['logs'][$sid] ?? ['total_cnt' => 0, 'open_cnt' => 0, 'points_delta' => 0, 'behavior_score' => 100];
$stuHrAtt  = $careSum['hr_att'][$sid] ?? null;

$anSingle  = get_homeroom_analytics($classLevel, $room, $semester, $acadYear, $sid);
$stuAcad   = $anSingle['students'][0] ?? null;

$tagMeta   = homeroom_care_tag_meta((string)($prof['care_tag'] ?? 'normal'));
$visitTypeLabels = [
    'onsite'      => 'เยี่ยมบ้านจริง',
    'online'      => 'เยี่ยมบ้านออนไลน์ / วิดีโอคอล',
    'parent_meet' => 'พบผู้ปกครองที่โรงเรียน',
];
$followUpLabels = [
    'open'     => ['label' => 'กำลังติดตาม',        'badge' => 'badge-fair'],
    'resolved' => ['label' => 'ดำเนินการแล้ว',      'badge' => 'badge-published'],
    'referred' => ['label' => 'ส่งต่อแนะแนว/ปกครอง', 'badge' => 'badge-improve'],
];

$pp6Href   = 'pp6_print.php?student_id=' . rawurlencode($sid) . '&semester=' . rawurlencode($semester) . '&year=' . rawurlencode($acadYear);
$visitPrt  = 'homeroom_visit_print.php?student_id=' . rawurlencode($sid) . '&semester=' . rawurlencode($semester) . '&year=' . rawurlencode($acadYear);
$discBaseQ = 'student_id=' . rawurlencode($sid) . '&semester=' . rawurlencode($semester) . '&year=' . rawurlencode($acadYear);
$discPrt   = 'discipline_print.php?mode=student_conduct&' . $discBaseQ;

render_teacher_layout_start("แฟ้มดูแลนักเรียนรายบุคคล — {$stu['student_name']} ({$roomLabel})", 'homeroom_student');
?>

<!-- แถบเลือกนักเรียน + ปุ่มก่อนหน้า/ถัดไป -->
<div class="card" style="margin-bottom:16px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
        <form method="get" action="homeroom_student.php" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <input type="hidden" name="hr_id" value="<?= $hrId ?>">
            <input type="hidden" name="semester" value="<?= e($semester) ?>">
            <input type="hidden" name="year" value="<?= e($acadYear) ?>">
            <input type="hidden" name="tab" value="<?= e($activeTab) ?>">
            <label class="form-label" style="margin:0;">นักเรียนชั้น <?= e($roomLabel) ?>:</label>
            <select name="student_id" class="form-control" style="width:auto; min-width:250px;" onchange="this.form.submit()">
                <?php foreach ($roomStudents as $i => $rs): ?>
                    <option value="<?= e($rs['student_id']) ?>" <?= (string)$rs['student_id'] === $sid ? 'selected' : '' ?>>
                        เลขที่ <?= $i + 1 ?> · <?= e($rs['student_id']) ?> — <?= e($rs['student_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($prevStu): ?>
                <a href="homeroom_student.php?hr_id=<?= $hrId ?>&student_id=<?= rawurlencode((string)$prevStu['student_id']) ?>&semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>&tab=<?= e($activeTab) ?>" class="btn btn-secondary btn-sm" title="นักเรียนคนก่อนหน้า"><?= svg_icon('arrow_left', 13) ?> ก่อนหน้า</a>
            <?php endif; ?>
            <?php if ($nextStu): ?>
                <a href="homeroom_student.php?hr_id=<?= $hrId ?>&student_id=<?= rawurlencode((string)$nextStu['student_id']) ?>&semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>&tab=<?= e($activeTab) ?>" class="btn btn-secondary btn-sm" title="นักเรียนคนถัดไป">ถัดไป <?= svg_icon('arrow_right', 13) ?></a>
            <?php endif; ?>
        </form>

        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="homeroom.php?hr_id=<?= $hrId ?>" class="btn btn-secondary btn-sm"><?= svg_icon('arrow_left', 13) ?> กลับหน้าห้อง</a>
            <a href="<?= e($discPrt) ?>" target="_blank" class="btn btn-secondary btn-sm"><?= svg_icon('shield', 13) ?> ประวัติความประพฤติ</a>
            <a href="discipline_print.php?mode=investigation&<?= e($discBaseQ) ?>" target="_blank" class="btn btn-secondary btn-sm">กน.01 สอบสวน</a>
            <a href="discipline_print.php?mode=parent_summon&<?= e($discBaseQ) ?>" target="_blank" class="btn btn-warning btn-sm">กน.03 เชิญผู้ปกครอง</a>
            <a href="discipline_print.php?mode=probation&<?= e($discBaseQ) ?>" target="_blank" class="btn btn-danger btn-sm">กน.04 ทัณฑ์บน</a>
            <a href="<?= e($visitPrt) ?>" target="_blank" class="btn btn-secondary btn-sm"><?= svg_icon('print', 13) ?> เยี่ยมบ้าน A4</a>
            <a href="<?= e($pp6Href) ?>" target="_blank" class="btn btn-primary btn-sm"><?= svg_icon('print', 13) ?> พิมพ์ ปพ.6</a>
        </div>
    </div>
</div>

<!-- การ์ดหัวแฟ้มนักเรียน (สถานะมาร์ค / คะแนนความประพฤติ / 0 ร มส / เยี่ยมบ้าน) -->
<div class="card" style="margin-bottom:16px; border-left:5px solid <?= e($tagMeta['color']) ?>;">
    <div class="card-body" style="padding:14px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px;">
        <div>
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <h2 style="margin:0; font-size:19px; color:var(--primary);">
                    <?= e($stu['student_name']) ?>
                    <?= trim((string)$prof['nickname']) !== '' ? ' (' . e($prof['nickname']) . ')' : '' ?>
                </h2>
                <span class="badge badge-draft">รหัส <?= e($sid) ?> · ชั้น <?= e($roomLabel) ?> เลขที่ <?= $activeIdx + 1 ?></span>
                <span class="badge <?= e($tagMeta['badge']) ?>" style="font-size:12.5px;">มาร์ค: <?= e($tagMeta['short']) ?></span>
                <?php if (trim((string)$prof['care_summary']) !== ''): ?>
                    <span class="badge badge-fair"><?= e($prof['care_summary']) ?></span>
                <?php endif; ?>
            </div>
            <div style="font-size:13px; color:var(--text-muted); margin-top:5px;">
                ผู้ปกครอง: <strong><?= e($prof['parent_name'] ?: 'ยังไม่ได้กรอก') ?></strong>
                <?= trim((string)$prof['parent_phone']) !== '' ? ' · โทร <strong>' . e($prof['parent_phone']) . '</strong>' : '' ?>
                <?php if (trim((string)$prof['health_allergies']) !== ''): ?>
                    · <strong style="color:#B91C1C;">สุขภาพ/แพ้: <?= e($prof['health_allergies']) ?></strong>
                <?php endif; ?>
            </div>
        </div>

        <div style="display:flex; gap:10px; flex-wrap:wrap; text-align:center;">
            <div style="padding:6px 12px; border-radius:8px; background:#F8FAFC; border:1px solid var(--border); min-width:86px;">
                <div style="font-size:18px; font-weight:800; color:<?= $stuLogSum['behavior_score'] < 80 ? '#B91C1C' : '#166534' ?>;"><?= (int)$stuLogSum['behavior_score'] ?></div>
                <div style="font-size:11px; color:var(--text-muted);">คะแนนความประพฤติ</div>
            </div>
            <div style="padding:6px 12px; border-radius:8px; background:#F8FAFC; border:1px solid var(--border); min-width:86px;">
                <div style="font-size:18px; font-weight:800; color:<?= $stuLogSum['open_cnt'] > 0 ? '#B45309' : 'var(--primary)' ?>;"><?= count($careLogs) ?></div>
                <div style="font-size:11px; color:var(--text-muted);">บันทึก/ปรึกษา<?= $stuLogSum['open_cnt'] > 0 ? ' (ติดตาม ' . $stuLogSum['open_cnt'] . ')' : '' ?></div>
            </div>
            <div style="padding:6px 12px; border-radius:8px; background:#F8FAFC; border:1px solid var(--border); min-width:86px;">
                <div style="font-size:18px; font-weight:800; color:<?= count($homeVisits) > 0 ? '#166534' : '#64748B' ?>;"><?= count($homeVisits) ?></div>
                <div style="font-size:11px; color:var(--text-muted);">เยี่ยมบ้านแล้ว</div>
            </div>
            <div style="padding:6px 12px; border-radius:8px; background:#F8FAFC; border:1px solid var(--border); min-width:86px;">
                <div style="font-size:18px; font-weight:800; color:<?= ($stuAcad && !empty($stuAcad['fail_list'])) ? '#B91C1C' : 'var(--primary)' ?>;">
                    <?= ($stuAcad && $stuAcad['gpa'] !== null) ? number_format((float)$stuAcad['gpa'], 2) : '-' ?>
                </div>
                <div style="font-size:11px; color:var(--text-muted);">GPA<?= ($stuAcad && !empty($stuAcad['fail_list'])) ? ' (ติด ' . count($stuAcad['fail_list']) . ')' : '' ?></div>
            </div>
        </div>
    </div>
</div>

<!-- แถบแท็บ 4 หมวด -->
<div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px;">
    <a href="<?= e($baseUrl) ?>&tab=profile" class="btn <?= $activeTab === 'profile' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
        <?= svg_icon('user', 14) ?> 1. ประวัตินักเรียน &amp; มาร์คดูแล
    </a>
    <a href="<?= e($baseUrl) ?>&tab=care" class="btn <?= $activeTab === 'care' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
        <?= svg_icon('edit', 14) ?> 2. พฤติกรรม &amp; ขอคำปรึกษา (<?= count($careLogs) ?>)
    </a>
    <a href="<?= e($baseUrl) ?>&tab=visit" class="btn <?= $activeTab === 'visit' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
        <?= svg_icon('home', 14) ?> 3. บันทึกการเยี่ยมบ้าน (<?= count($homeVisits) ?>)
    </a>
    <a href="<?= e($baseUrl) ?>&tab=academic" class="btn <?= $activeTab === 'academic' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
        <?= svg_icon('grade', 14) ?> 4. ผลการเรียน &amp; เวลาเรียน
    </a>
</div>

<?php if ($activeTab === 'profile'): ?>
<!-- ==================== แท็บ 1: ประวัตินักเรียน & มาร์คกลุ่มดูแล ==================== -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('user', 19) ?> ประวัตินักเรียนรายบุคคลและมาร์คติดตามดูแล (แก้ไขภายหลังจากนำเข้า Excel ได้)</h2>
    </div>
    <form method="post" action="<?= e($baseUrl) ?>&tab=profile" class="card-body">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_profile">

        <!-- ส่วนมาร์คกลุ่มดูแลรายคน -->
        <div style="background:#F8FAFC; border:1.5px solid #CBD5E1; border-radius:10px; padding:14px 16px; margin-bottom:18px;">
            <div style="font-weight:700; color:var(--primary); margin-bottom:10px;">
                <?= svg_icon('shield', 16) ?> มาร์คสถานะกลุ่มติดตามดูแลนักเรียน (แสดงป้ายเตือนในหน้าครูที่ปรึกษาและหน้าเช็คชื่อโฮมรูม)
            </div>
            <div class="form-grid" style="grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:12px;">
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">กลุ่มคัดกรอง / มาร์คสถานะ</label>
                    <select name="care_tag" class="form-control">
                        <option value="normal" <?= ($prof['care_tag'] ?? 'normal') === 'normal' ? 'selected' : '' ?>>ปกติ (ไม่ติดมาร์ค)</option>
                        <option value="watch" <?= ($prof['care_tag'] ?? '') === 'watch' ? 'selected' : '' ?>>เฝ้าระวัง / ติดตามใกล้ชิด (กลุ่มเสี่ยง)</option>
                        <option value="problem" <?= ($prof['care_tag'] ?? '') === 'problem' ? 'selected' : '' ?>>ต้องช่วยเหลือเร่งด่วน (กลุ่มมีปัญหา)</option>
                        <option value="special" <?= ($prof['care_tag'] ?? '') === 'special' ? 'selected' : '' ?>>กลุ่มพิเศษ / ช้างเผือก / ส่งเสริมทุน</option>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">ป้ายข้อความมาร์คสั้นๆ (แสดงติดชื่อนักเรียน)</label>
                    <input type="text" name="care_summary" class="form-control" value="<?= e((string)$prof['care_summary']) ?>" placeholder="เช่น เสี่ยงออกกลางคัน / มาสายบ่อย / ขอทุนการศึกษา / แพ้ถั่ว">
                </div>
            </div>
        </div>

        <h3 style="font-size:15px; color:var(--primary); margin:0 0 10px;">ข้อมูลพื้นฐานนักเรียน</h3>
        <div class="form-grid" style="grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:12px; margin-bottom:16px;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">ชื่อ - นามสกุล (แก้คำสะกดจาก Excel ได้)</label>
                <input type="text" name="student_name" class="form-control" value="<?= e((string)$stu['student_name']) ?>" required>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">ชื่อเล่น</label>
                <input type="text" name="nickname" class="form-control" value="<?= e((string)$prof['nickname']) ?>" placeholder="เช่น น้องต้น">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">เพศ</label>
                <select name="gender" class="form-control">
                    <option value="">-- ไม่ระบุ --</option>
                    <?php foreach (['ชาย', 'หญิง'] as $gOpt): ?>
                        <option value="<?= e($gOpt) ?>" <?= ($prof['gender'] ?? '') === $gOpt ? 'selected' : '' ?>><?= e($gOpt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">วัน/เดือน/ปีเกิด</label>
                <input type="date" name="birth_date" class="form-control" value="<?= e((string)$prof['birth_date']) ?>">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">หมู่เลือด</label>
                <select name="blood_type" class="form-control">
                    <option value="">-- ไม่ทราบ --</option>
                    <?php foreach (['A', 'B', 'AB', 'O'] as $bOpt): ?>
                        <option value="<?= e($bOpt) ?>" <?= ($prof['blood_type'] ?? '') === $bOpt ? 'selected' : '' ?>>หมู่ <?= e($bOpt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">เบอร์โทรศัพท์นักเรียน</label>
                <input type="text" name="phone" class="form-control" value="<?= e((string)$prof['phone']) ?>" placeholder="08x-xxx-xxxx">
            </div>
        </div>

        <div class="form-group" style="margin-bottom:16px;">
            <label class="form-label">ที่อยู่ปัจจุบัน (สำหรับทำเนียบห้องและแผนที่เยี่ยมบ้าน)</label>
            <textarea name="address" class="form-control" rows="2" placeholder="บ้านเลขที่ หมู่ ตำบล อำเภอ จังหวัด รหัสไปรษณีย์"><?= e((string)$prof['address']) ?></textarea>
        </div>

        <h3 style="font-size:15px; color:var(--primary); margin:0 0 10px;">ข้อมูลผู้ปกครอง สภาพครอบครัว และการเดินทาง</h3>
        <div class="form-grid" style="grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:12px; margin-bottom:16px;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">ชื่อ - นามสกุลผู้ปกครอง</label>
                <input type="text" name="parent_name" class="form-control" value="<?= e((string)$prof['parent_name']) ?>" placeholder="ชื่อผู้ปกครองที่ติดต่อได้">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">ความสัมพันธ์</label>
                <select name="parent_relation" class="form-control">
                    <?php foreach (['บิดา', 'มารดา', 'ปู่/ย่า/ตา/ยาย', 'ลุง/ป้า/น้า/อา', 'พี่', 'ผู้ปกครอง'] as $relOpt): ?>
                        <option value="<?= e($relOpt) ?>" <?= ($prof['parent_relation'] ?? 'ผู้ปกครอง') === $relOpt ? 'selected' : '' ?>><?= e($relOpt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">เบอร์โทรผู้ปกครอง (สำคัญ)</label>
                <input type="text" name="parent_phone" class="form-control" value="<?= e((string)$prof['parent_phone']) ?>" placeholder="08x-xxx-xxxx">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">อาชีพผู้ปกครอง</label>
                <input type="text" name="parent_occupation" class="form-control" value="<?= e((string)$prof['parent_occupation']) ?>" placeholder="เช่น เกษตรกร / ค้าขาย / รับจ้าง">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">การพักอาศัย / สถานภาพครอบครัว</label>
                <select name="family_status" class="form-control">
                    <option value="">-- เลือก --</option>
                    <?php foreach (['อยู่กับบิดามารดา', 'อยู่กับบิดา', 'อยู่กับมารดา', 'อยู่กับปู่ย่าตายาย/ญาติ', 'อยู่หอพัก/บ้านเช่า', 'อื่นๆ'] as $fsOpt): ?>
                        <option value="<?= e($fsOpt) ?>" <?= ($prof['family_status'] ?? '') === $fsOpt ? 'selected' : '' ?>><?= e($fsOpt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">รายได้ครัวเรือนโดยประมาณ</label>
                <input type="text" name="household_income" class="form-control" value="<?= e((string)$prof['household_income']) ?>" placeholder="เช่น 9,000 บาท/เดือน">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">วิธีเดินทางมาโรงเรียน</label>
                <select name="travel_method" class="form-control">
                    <option value="">-- เลือก --</option>
                    <?php foreach (['เดินเท้า', 'จักรยาน', 'รถจักรยานยนต์', 'ผู้ปกครองรับ-ส่ง', 'รถโรงเรียน / รถรับจ้าง', 'รถโดยสารประจำทาง'] as $trOpt): ?>
                        <option value="<?= e($trOpt) ?>" <?= ($prof['travel_method'] ?? '') === $trOpt ? 'selected' : '' ?>><?= e($trOpt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <h3 style="font-size:15px; color:var(--primary); margin:0 0 10px;">ข้อมูลสุขภาพ ความสามารถพิเศษ และข้อควรระวัง</h3>
        <div class="form-grid" style="grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:12px; margin-bottom:18px;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">โรคประจำตัว / การแพ้ยา / แพ้อาหาร</label>
                <input type="text" name="health_allergies" class="form-control" value="<?= e((string)$prof['health_allergies']) ?>" placeholder="เช่น หอบหืด / แพ้ยาพารา / ไม่มี">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">ความสามารถพิเศษ / ทุนการศึกษาที่ได้รับ</label>
                <input type="text" name="special_talent" class="form-control" value="<?= e((string)$prof['special_talent']) ?>" placeholder="เช่น กีฬาฟุตบอล / ดนตรีไทย / ทุนเสมอภาค">
            </div>
        </div>

        <div style="display:flex; justify-content:flex-end; gap:8px;">
            <button type="submit" class="btn btn-success">
                <?= svg_icon('save', 15) ?> บันทึกประวัตินักเรียน &amp; มาร์คดูแล
            </button>
        </div>
    </form>
</div>

<?php elseif ($activeTab === 'care'): ?>
<!-- ==================== แท็บ 2: บันทึกพฤติกรรม & การขอคำปรึกษา ==================== -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-header">
        <h2><?= svg_icon('plus', 18) ?> เพิ่มบันทึกพฤติกรรม / การขอคำปรึกษา / การติดตามดูแลรายบุคคล</h2>
    </div>
    <form method="post" action="<?= e($baseUrl) ?>&tab=care" class="card-body">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_care_log">

        <div class="form-grid" style="grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:12px; margin-bottom:12px;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">วันที่บันทึก</label>
                <input type="date" name="log_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">ประเภทบันทึก</label>
                <select name="log_type" class="form-control">
                    <option value="counseling">ขอคำปรึกษา / แนะแนว</option>
                    <option value="behavior_pos">พฤติกรรมดี / จิตอาสา / รางวัล</option>
                    <option value="behavior_neg">ติดตามพฤติกรรม / ตักเตือน</option>
                    <option value="academic">ติดตามการเรียน (0 / ร / มส.)</option>
                    <option value="health">สุขภาพ / อุบัติเหตุ</option>
                    <option value="parent_contact">โทรติดต่อ / พบผู้ปกครอง</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">ระดับความสำคัญ</label>
                <select name="severity" class="form-control">
                    <option value="info">ทั่วไป (บันทึกปกติ)</option>
                    <option value="watch">เฝ้าระวัง / ต้องติดตามต่อ</option>
                    <option value="urgent">เร่งด่วน (ควรช่วยเหลือทันที)</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">แต้มความประพฤติ (+ เพิ่ม / - หัก / 0)</label>
                <input type="number" name="behavior_points" class="form-control" value="0" min="-100" max="100" step="1">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">สถานะการติดตาม</label>
                <select name="follow_up_status" class="form-control">
                    <option value="open">กำลังติดตาม</option>
                    <option value="resolved">ดำเนินการเสร็จสิ้นแล้ว</option>
                    <option value="referred">ส่งต่อแนะแนว / ฝ่ายปกครอง</option>
                </select>
            </div>
        </div>

        <div class="form-group" style="margin-bottom:12px;">
            <label class="form-label">หัวข้อเรื่อง *</label>
            <input type="text" name="title" class="form-control" placeholder="เช่น นักเรียนมาปรึกษาปัญหาการเรียน / ช่วยเหลืองานโรงเรียน / ขาดเรียนติดต่อกัน 3 วัน" required>
        </div>

        <div class="form-grid" style="grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:12px; margin-bottom:12px;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">รายละเอียดเหตุการณ์ / ประเด็นที่นักเรียนขอคำปรึกษา</label>
                <textarea name="detail" class="form-control" rows="3" placeholder="บันทึกข้อเท็จจริงหรือเรื่องที่พูดคุยกับนักเรียน..."></textarea>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">แนวทางการช่วยเหลือ / ข้อตกลงร่วมกัน / การส่งต่อ</label>
                <textarea name="action_taken" class="form-control" rows="3" placeholder="เช่น ให้คำแนะนำวางแผนส่งงาน, นัดพูดคุยซ้ำสัปดาห์หน้า, แจ้งผู้ปกครองรับทราบ..."></textarea>
            </div>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <div style="display:flex; gap:16px; flex-wrap:wrap; font-size:13px;">
                <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer;">
                    <input type="checkbox" name="sync_care_tag" value="1">
                    อัปเดตป้ายมาร์คดูแลของนักเรียนอัตโนมัติ (เมื่อเลือกระดับเฝ้าระวัง/เร่งด่วน)
                </label>
                <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer;">
                    <input type="checkbox" name="is_confidential" value="1">
                    ทำเครื่องหมาย "บันทึกความลับ" (เฉพาะครูที่ปรึกษา/วิชาการ)
                </label>
            </div>
            <button type="submit" class="btn btn-success">
                <?= svg_icon('save', 15) ?> บันทึกลงไทม์ไลน์นักเรียน
            </button>
        </div>
    </form>
</div>

<!-- ไทม์ไลน์บันทึกพฤติกรรม & การให้คำปรึกษา -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('history', 18) ?> ไทม์ไลน์พฤติกรรมและการให้คำปรึกษา (<?= count($careLogs) ?> รายการ · คะแนนความประพฤติ <?= (int)$stuLogSum['behavior_score'] ?><?= (int)($stuLogSum['att_deduct_points'] ?? 0) > 0 ? ' · หักจากเช็คชื่อ -' . (int)$stuLogSum['att_deduct_points'] : '' ?>)</h2>
    </div>
    <div class="card-body" style="padding:14px 18px;">
        <?php if (empty($careLogs)): ?>
            <div class="text-center" style="padding:26px; color:var(--text-muted);">
                ยังไม่มีบันทึกพฤติกรรมหรือการขอคำปรึกษาของนักเรียนคนนี้
            </div>
        <?php else: ?>
            <?php foreach ($careLogs as $lg): ?>
                <?php
                $ltMeta = homeroom_log_type_meta((string)$lg['log_type']);
                $fuMeta = $followUpLabels[(string)$lg['follow_up_status']] ?? $followUpLabels['open'];
                $pts    = (int)$lg['behavior_points'];
                $borderCol = ((string)$lg['severity'] === 'urgent') ? '#DC2626' : (((string)$lg['severity'] === 'watch') ? '#D97706' : '#CBD5E1');
                ?>
                <div style="border:1px solid var(--border); border-left:4px solid <?= $borderCol ?>; border-radius:8px; padding:12px 14px; margin-bottom:10px; background:#fff;">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px; flex-wrap:wrap;">
                        <div>
                            <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                <span class="badge <?= e($ltMeta['badge']) ?>"><?= e($ltMeta['label']) ?></span>
                                <span class="badge <?= e($fuMeta['badge']) ?>"><?= e($fuMeta['label']) ?></span>
                                <?php if ($pts !== 0): ?>
                                    <span class="badge <?= $pts > 0 ? 'badge-published' : 'badge-improve' ?>">
                                        <?= $pts > 0 ? '+' . $pts : $pts ?> คะแนน
                                    </span>
                                <?php endif; ?>
                                <?php if ((int)$lg['is_confidential'] === 1): ?>
                                    <span class="badge badge-draft"><?= svg_icon('lock', 11) ?> ความลับ</span>
                                <?php endif; ?>
                                <strong style="color:var(--primary); font-size:14.5px;"><?= e($lg['title']) ?></strong>
                            </div>
                            <div style="font-size:12px; color:var(--text-muted); margin-top:3px;">
                                วันที่ <?= e(format_thai_date((string)$lg['log_date'])) ?> · บันทึกโดย <?= e($lg['recorded_by_name'] ?: $lg['recorded_by']) ?> (ภาคเรียน <?= e($lg['semester']) ?>/<?= e($lg['academic_year']) ?>)
                            </div>
                        </div>

                        <div style="display:flex; gap:5px; flex-wrap:wrap;">
                            <?php if ((string)$lg['follow_up_status'] !== 'resolved'): ?>
                                <form method="post" action="<?= e($baseUrl) ?>&tab=care" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_care_status">
                                    <input type="hidden" name="log_id" value="<?= (int)$lg['id'] ?>">
                                    <input type="hidden" name="new_status" value="resolved">
                                    <button type="submit" class="btn btn-success btn-sm"><?= svg_icon('check', 12) ?> ปิดเคสแล้ว</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="<?= e($baseUrl) ?>&tab=care" onsubmit="return confirm('ยืนยันลบบันทึกรายการนี้?');" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_care_log">
                                <input type="hidden" name="log_id" value="<?= (int)$lg['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 12) ?></button>
                            </form>
                        </div>
                    </div>

                    <?php if (trim((string)$lg['detail']) !== ''): ?>
                        <div style="margin-top:8px; font-size:13.5px; color:var(--ink);">
                            <?= nl2br(e((string)$lg['detail'])) ?>
                        </div>
                    <?php endif; ?>
                    <?php if (trim((string)$lg['action_taken']) !== ''): ?>
                        <div style="margin-top:6px; padding:7px 10px; background:#F8FAFC; border-radius:6px; font-size:13px;">
                            <strong style="color:var(--primary);">แนวทางช่วยเหลือ/ติดตาม:</strong> <?= nl2br(e((string)$lg['action_taken'])) ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php elseif ($activeTab === 'visit'): ?>
<!-- ==================== แท็บ 3: บันทึกการเยี่ยมบ้านนักเรียน ==================== -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-header">
        <h2><?= svg_icon('home', 19) ?> บันทึกการเยี่ยมบ้านนักเรียน (ตามระบบดูแลช่วยเหลือนักเรียน สพฐ.)</h2>
    </div>
    <form method="post" action="<?= e($baseUrl) ?>&tab=visit" enctype="multipart/form-data" class="card-body">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_home_visit">

        <div class="form-grid" style="grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:12px; margin-bottom:12px;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">วันที่เยี่ยมบ้าน</label>
                <input type="date" name="visit_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">รูปแบบการเยี่ยมบ้าน</label>
                <select name="visit_type" class="form-control">
                    <?php foreach ($visitTypeLabels as $vk => $vl): ?>
                        <option value="<?= e($vk) ?>"><?= e($vl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">ผู้ปกครองที่พบ</label>
                <input type="text" name="met_person" class="form-control" value="<?= e((string)$prof['parent_name']) ?>" placeholder="ชื่อ-นามสกุลผู้ปกครองที่พบ">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">สภาพเศรษฐกิจครอบครัว</label>
                <select name="economic_status" class="form-control">
                    <option value="เพียงพอ">เพียงพอ / มั่นคง</option>
                    <option value="พอใช้" selected>พอใช้ / ปานกลาง</option>
                    <option value="ขัดสน/ควรได้รับทุน">ขัดสน / ควรได้รับการช่วยเหลือทุน</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">ผลการคัดกรอง 4 กลุ่ม สพฐ.</label>
                <select name="risk_screening" class="form-control">
                    <option value="กลุ่มปกติ">กลุ่มปกติ</option>
                    <option value="กลุ่มเสี่ยง">กลุ่มเสี่ยง (เฝ้าระวัง)</option>
                    <option value="กลุ่มมีปัญหา">กลุ่มมีปัญหา (ช่วยเหลือเร่งด่วน)</option>
                    <option value="กลุ่มพิเศษ">กลุ่มพิเศษ (ส่งเสริมความสามารถ/ทุน)</option>
                </select>
            </div>
        </div>

        <div class="form-grid" style="grid-template-columns:repeat(auto-fit, minmax(250px, 1fr)); gap:12px; margin-bottom:12px;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">ลักษณะบ้านและสภาพแวดล้อม</label>
                <input type="text" name="home_environment" class="form-control" placeholder="เช่น บ้านปูนชั้นเดียว สะอาด ปลอดภัย มีมุมอ่านหนังสือ">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">ความสัมพันธ์ภายในครอบครัว</label>
                <input type="text" name="family_relationship" class="form-control" placeholder="เช่น อบอุ่น ดูแลเอาใจใส่ดี / ผู้ปกครองทำงานต่างจังหวัด">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">พฤติกรรมและหน้าที่ความรับผิดชอบที่บ้าน</label>
                <input type="text" name="student_duty" class="form-control" placeholder="เช่น ช่วยงานบ้านทุกวัน / กลับบ้านตรงเวลา / เล่นเกมดึก">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">ความต้องการขอรับความช่วยเหลือ</label>
                <input type="text" name="needs_help" class="form-control" placeholder="เช่น ทุนการศึกษา / ค่าเครื่องแบบ / ติวเสริมวิชาหลัก / ไม่มี">
            </div>
        </div>

        <div class="form-grid" style="grid-template-columns:2fr 1fr; gap:12px; margin-bottom:12px;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">สรุปผลการเยี่ยมบ้าน / ข้อเสนอแนะเพิ่มเติม</label>
                <textarea name="summary_note" class="form-control" rows="2" placeholder="บันทึกสรุปจากการพบผู้ปกครองและแนวทางร่วมมือระหว่างบ้านกับโรงเรียน..."></textarea>
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label"><?= svg_icon('camera', 14) ?> ภาพถ่ายการเยี่ยมบ้าน (ไม่บังคับ · สูงสุด 5 MB)</label>
                <input type="file" name="visit_photo" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif">
                <div style="font-size:11.5px; color:var(--text-muted); margin-top:3px;">เก็บในพื้นที่ปิดกั้น PDPA เปิดดูได้เฉพาะครูที่ปรึกษา/วิชาการ</div>
            </div>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer; font-size:13px;">
                <input type="checkbox" name="sync_screening_tag" value="1" checked>
                ซิงก์ผลการคัดกรอง 4 กลุ่ม เข้าสู่ป้ายมาร์คดูแล (Care Tag) ของนักเรียนอัตโนมัติ
            </label>
            <button type="submit" class="btn btn-success">
                <?= svg_icon('save', 15) ?> บันทึกการเยี่ยมบ้าน
            </button>
        </div>
    </form>
</div>

<!-- ประวัติการเยี่ยมบ้านที่ผ่านมา -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('history', 18) ?> ประวัติการเยี่ยมบ้านของ <?= e($stu['student_name']) ?> (<?= count($homeVisits) ?> ครั้ง)</h2>
    </div>
    <div class="card-body" style="padding:14px 18px;">
        <?php if (empty($homeVisits)): ?>
            <div class="text-center" style="padding:26px; color:var(--text-muted);">
                ยังไม่มีบันทึกการเยี่ยมบ้านสำหรับนักเรียนคนนี้
            </div>
        <?php else: ?>
            <?php foreach ($homeVisits as $hv): ?>
                <?php
                $vPrintOne = 'homeroom_visit_print.php?visit_id=' . (int)$hv['id'];
                ?>
                <div style="border:1px solid var(--border); border-radius:10px; padding:14px; margin-bottom:12px; display:grid; grid-template-columns:<?= !empty($hv['photo_file']) ? '1fr 200px' : '1fr' ?>; gap:14px; background:#fff;">
                    <div>
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
                            <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                <strong style="color:var(--primary); font-size:15px;">เยี่ยมบ้านวันที่ <?= e(format_thai_date((string)$hv['visit_date'])) ?></strong>
                                <span class="badge badge-fair"><?= e($visitTypeLabels[(string)$hv['visit_type']] ?? (string)$hv['visit_type']) ?></span>
                                <span class="badge <?= (string)$hv['risk_screening'] === 'กลุ่มมีปัญหา' ? 'badge-improve' : ((string)$hv['risk_screening'] === 'กลุ่มเสี่ยง' ? 'badge-fair' : 'badge-published') ?>">
                                    <?= e((string)$hv['risk_screening']) ?>
                                </span>
                                <span class="badge badge-draft">ภาคเรียน <?= e($hv['semester']) ?>/<?= e($hv['academic_year']) ?></span>
                            </div>
                            <div style="display:flex; gap:6px;">
                                <a href="<?= e($vPrintOne) ?>" target="_blank" class="btn btn-primary btn-sm"><?= svg_icon('print', 12) ?> พิมพ์ใบเยี่ยมบ้าน A4</a>
                                <form method="post" action="<?= e($baseUrl) ?>&tab=visit" onsubmit="return confirm('ยืนยันลบบันทึกการเยี่ยมบ้านครั้งนี้?');" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_home_visit">
                                    <input type="hidden" name="visit_id" value="<?= (int)$hv['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 12) ?></button>
                                </form>
                            </div>
                        </div>

                        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:6px 14px; font-size:13px;">
                            <div><strong>ผู้ปกครองที่พบ:</strong> <?= e($hv['met_person'] ?: '-') ?></div>
                            <div><strong>เศรษฐกิจครอบครัว:</strong> <?= e($hv['economic_status'] ?: '-') ?></div>
                            <div><strong>สภาพบ้าน:</strong> <?= e($hv['home_environment'] ?: '-') ?></div>
                            <div><strong>ความสัมพันธ์ครอบครัว:</strong> <?= e($hv['family_relationship'] ?: '-') ?></div>
                            <div><strong>หน้าที่ที่บ้าน:</strong> <?= e($hv['student_duty'] ?: '-') ?></div>
                            <div><strong>ความต้องการช่วยเหลือ:</strong> <?= e($hv['needs_help'] ?: '-') ?></div>
                        </div>
                        <?php if (trim((string)$hv['summary_note']) !== ''): ?>
                            <div style="margin-top:8px; padding:8px 10px; background:#F8FAFC; border-radius:6px; font-size:13px;">
                                <strong>สรุปผล:</strong> <?= nl2br(e((string)$hv['summary_note'])) ?>
                            </div>
                        <?php endif; ?>
                        <div style="font-size:11.5px; color:var(--text-muted); margin-top:6px;">
                            ผู้เยี่ยมบ้าน: <?= e($hv['visitor_name'] ?: $hv['recorded_by']) ?>
                        </div>
                    </div>

                    <?php if (!empty($hv['photo_file'])): ?>
                        <div style="text-align:center;">
                            <a href="homeroom_media.php?file=<?= rawurlencode((string)$hv['photo_file']) ?>" target="_blank">
                                <img src="homeroom_media.php?file=<?= rawurlencode((string)$hv['photo_file']) ?>" alt="ภาพถ่ายเยี่ยมบ้าน" style="width:100%; max-height:160px; object-fit:cover; border-radius:8px; border:1px solid var(--border);">
                            </a>
                            <div style="font-size:11px; color:var(--text-muted); margin-top:3px;">คลิกเพื่อดูภาพขนาดเต็ม</div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php else: ?>
<!-- ==================== แท็บ 4: สรุปผลการเรียน & เวลาเรียน ==================== -->
<div class="card" style="margin-bottom:16px;">
    <div class="card-header">
        <h2><?= svg_icon('grade', 19) ?> สรุปผลการเรียนภาคเรียน <?= e($semester) ?>/<?= e($acadYear) ?> &amp; การเช็คชื่อโฮมรูม</h2>
        <a href="<?= e($pp6Href) ?>" target="_blank" class="btn btn-primary btn-sm"><?= svg_icon('print', 14) ?> พิมพ์ ปพ.6 รายบุคคล</a>
    </div>
    <div class="card-body" style="padding:14px 18px;">
        <div style="display:flex; gap:14px; flex-wrap:wrap; margin-bottom:14px; font-size:13.5px;">
            <span><strong>GPA ภาคเรียนนี้:</strong> <?= ($stuAcad && $stuAcad['gpa'] !== null) ? number_format((float)$stuAcad['gpa'], 2) : '-' ?></span>
            <span><strong>GPAX สะสม:</strong> <?= ($stuAcad && $stuAcad['gpax'] !== null) ? number_format((float)$stuAcad['gpax'], 2) : '-' ?></span>
            <span><strong>เวลาเรียนโฮมรูม:</strong>
                <?php if ($stuHrAtt): ?>
                    <?= number_format((float)$stuHrAtt['pct'], 1) ?>% (มา <?= (int)$stuHrAtt['cnt_present'] ?> · สาย <?= (int)$stuHrAtt['cnt_late'] ?> · ลา <?= (int)$stuHrAtt['cnt_sick'] + (int)$stuHrAtt['cnt_leave'] ?> · ขาด <?= (int)$stuHrAtt['cnt_absent'] ?>)
                <?php else: ?>
                    ยังไม่มีข้อมูลเช็คชื่อโฮมรูม
                <?php endif; ?>
            </span>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>รหัสวิชา</th>
                        <th>ชื่อรายวิชา</th>
                        <th>ครูผู้สอน</th>
                        <th class="text-center">หน่วยกิต</th>
                        <th class="text-center">คะแนนรวม</th>
                        <th class="text-center">เกรด</th>
                        <th class="text-center">เวลาเรียน</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$stuAcad || empty($stuAcad['grades'])): ?>
                        <tr><td colspan="7" class="text-center" style="padding:22px; color:var(--text-muted);">ยังไม่มีข้อมูลผลการเรียนรายวิชาในภาคเรียนนี้</td></tr>
                    <?php else: ?>
                        <?php foreach ($stuAcad['grades'] as $gr): ?>
                            <tr>
                                <td><strong><?= e($gr['subject_code']) ?></strong></td>
                                <td><?= e($gr['subject_name']) ?></td>
                                <td><?= e($gr['teacher_name'] ?: '-') ?></td>
                                <td class="text-center"><?= e(format_score_num((float)$gr['credits'])) ?></td>
                                <td class="text-center"><?= e(format_score_num((float)$gr['total_score'])) ?></td>
                                <td class="text-center">
                                    <span class="badge <?= $gr['is_fail'] ? 'badge-improve' : 'badge-published' ?>"><?= e($gr['grade_code']) ?></span>
                                </td>
                                <td class="text-center">
                                    <?php if ($gr['att_pct'] !== null): ?>
                                        <span class="badge <?= $gr['att_pct'] < 80 ? 'badge-improve' : 'badge-draft' ?>"><?= number_format((float)$gr['att_pct'], 0) ?>%</span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?php render_teacher_layout_end(); ?>

