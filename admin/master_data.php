<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/spreadsheet.php';
require_admin('../');

$pdo = db();
$now = date('Y-m-d H:i:s');
$classLevels = standard_class_levels();

// ===================== 1. ดาวน์โหลดเทมเพลต / ส่งออกข้อมูล Excel (.xlsx) =====================
if (isset($_GET['template'])) {
    $tpl = (string)$_GET['template'];
    if ($tpl === 'subjects') {
        StSpreadsheet::downloadXlsx('template_subjects.xlsx', [[
            'name'    => 'รายวิชา',
            'headers' => ['รหัสวิชา', 'ชื่อรายวิชา', 'ระดับชั้น', 'กลุ่มสาระการเรียนรู้', 'ประเภทวิชา', 'หน่วยกิต'],
            'rows'    => [
                ['ท21101', 'ภาษาไทยพื้นฐาน 1', 'ม.1', 'ภาษาไทย', 'พื้นฐาน', '1.5'],
                ['ค21101', 'คณิตศาสตร์พื้นฐาน 1', 'ม.1', 'คณิตศาสตร์', 'พื้นฐาน', '1.5'],
                ['ส16102', 'ประวัติศาสตร์', 'ป.6', 'สังคมศึกษา ศาสนา และวัฒนธรรม', 'พื้นฐาน', '1.0'],
            ],
            'widths'  => [15, 32, 12, 28, 12, 10],
        ]]);
    } elseif ($tpl === 'teachers') {
        StSpreadsheet::downloadXlsx('template_teachers.xlsx', [[
            'name'    => 'ครูผู้สอน',
            'headers' => ['รหัสครู', 'ชื่อ', 'นามสกุล', 'รหัสผ่าน'],
            'rows'    => [
                ['T001', 'สมชาย', 'ใจดี', '1234'],
                ['T002', 'สมหญิง', 'รักเรียน', '1234'],
            ],
            'widths'  => [14, 24, 24, 18],
        ]]);
    } elseif ($tpl === 'students') {
        StSpreadsheet::downloadXlsx('template_students.xlsx', [[
            'name'    => 'นักเรียน',
            'headers' => ['เลขบัตรประชาชน 13 หลัก', 'รหัสนักเรียน', 'ชื่อ-นามสกุล', 'ระดับชั้น', 'ห้อง'],
            'rows'    => [
                ['1100501234567', '66001', 'เด็กชายตัวอย่าง เรียนดี', 'ม.1', '1'],
                ['1100501234568', '66002', 'เด็กหญิงสดใส ใจงาม', 'ม.1', '1'],
            ],
            'widths'  => [24, 16, 32, 12, 10],
        ]]);
    }
}

if (isset($_GET['export'])) {
    $exp = (string)$_GET['export'];
    if ($exp === 'subjects') {
        $rows = [];
        $sqlExp = "
            SELECT s.subject_code, s.subject_name, s.class_level,
                   COALESCE(sg.group_name, '') AS group_name, s.subject_type, s.credits
            FROM subjects s
            LEFT JOIN subject_groups sg ON sg.id = s.group_id
            ORDER BY COALESCE(sg.sort_order, 99), s.class_level, s.subject_code
        ";
        foreach ($pdo->query($sqlExp)->fetchAll() as $r) {
            $rows[] = [$r['subject_code'], $r['subject_name'], $r['class_level'], $r['group_name'], $r['subject_type'], (string)$r['credits']];
        }
        StSpreadsheet::downloadXlsx('subjects_' . date('Ymd') . '.xlsx', [[
            'name'    => 'รายวิชา',
            'headers' => ['รหัสวิชา', 'ชื่อรายวิชา', 'ระดับชั้น', 'กลุ่มสาระการเรียนรู้', 'ประเภทวิชา', 'หน่วยกิต'],
            'rows'    => $rows,
            'widths'  => [15, 34, 12, 28, 12, 10],
        ]]);
    } elseif ($exp === 'teachers') {
        $rows = [];
        foreach ($pdo->query('SELECT teacher_code, first_name, last_name, is_active FROM teachers ORDER BY teacher_code')->fetchAll() as $r) {
            $rows[] = [$r['teacher_code'], $r['first_name'], $r['last_name'], (int)$r['is_active'] === 1 ? 'ใช้งานได้' : 'ระงับ'];
        }
        StSpreadsheet::downloadXlsx('teachers_' . date('Ymd') . '.xlsx', [[
            'name'    => 'ครูผู้สอน',
            'headers' => ['รหัสครู', 'ชื่อ', 'นามสกุล', 'สถานะ'],
            'rows'    => $rows,
            'widths'  => [14, 24, 24, 14],
        ]]);
    } elseif ($exp === 'students') {
        $rows = [];
        foreach ($pdo->query('SELECT student_id, student_name, level, room, citizen_hash FROM students ORDER BY level, room, student_id')->fetchAll() as $r) {
            $rows[] = [$r['student_id'], $r['student_name'], $r['level'], $r['room'], $r['citizen_hash'] !== '' ? 'บันทึก Hash แล้ว (PDPA)' : 'ยังไม่ระบุ'];
        }
        StSpreadsheet::downloadXlsx('students_' . date('Ymd') . '.xlsx', [[
            'name'    => 'นักเรียน',
            'headers' => ['รหัสนักเรียน', 'ชื่อ-นามสกุล', 'ระดับชั้น', 'ห้อง', 'สถานะบัตร ปชช.'],
            'rows'    => $rows,
            'widths'  => [16, 34, 12, 10, 24],
        ]]);
    }
}

$activeTab = (string)($_GET['tab'] ?? 'groups');
if (!in_array($activeTab, ['groups', 'subjects', 'teachers', 'students'], true)) {
    $activeTab = 'groups';
}

// ===================== 2. จัดการคำขอ POST (เพิ่ม/แก้ไข/ลบ/นำเข้า Excel) =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postTab = (string)($_POST['tab'] ?? 'groups');
    if (!in_array($postTab, ['groups', 'subjects', 'teachers', 'students'], true)) {
        $postTab = 'groups';
    }

    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ) กรุณาลองใหม่');
        redirect('master_data.php?tab=' . $postTab);
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        // ---------- กลุ่มสาระการเรียนรู้ ----------
        if ($action === 'save_group') {
            $gId    = (int)($_POST['group_id'] ?? 0);
            $gCode  = trim((string)($_POST['group_code'] ?? ''));
            $gName  = trim((string)($_POST['group_name'] ?? ''));
            $gOrder = (int)($_POST['sort_order'] ?? 0);

            if ($gName === '') {
                set_flash('error', 'กรุณากรอกชื่อกลุ่มสาระการเรียนรู้');
                redirect('master_data.php?tab=groups');
            }
            if ($gCode === '') {
                $nextNum = (int)$pdo->query('SELECT COUNT(*) FROM subject_groups')->fetchColumn() + 1;
                $gCode = sprintf('%02d', $nextNum);
            }
            if ($gOrder <= 0) {
                $gOrder = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM subject_groups')->fetchColumn() + 1;
            }

            if ($gId > 0) {
                $pdo->prepare('UPDATE subject_groups SET group_code = :c, group_name = :n, sort_order = :o WHERE id = :id')
                    ->execute([':c' => $gCode, ':n' => $gName, ':o' => $gOrder, ':id' => $gId]);
                $pdo->prepare('UPDATE course_registrations SET group_name = :n WHERE group_id = :id')
                    ->execute([':n' => $gName, ':id' => $gId]);
                set_flash('success', "แก้ไขกลุ่มสาระการเรียนรู้ \"{$gName}\" เรียบร้อยแล้ว");
            } else {
                $pdo->prepare('INSERT INTO subject_groups (group_code, group_name, sort_order, created_at) VALUES (:c, :n, :o, :t) ON CONFLICT(group_code) DO UPDATE SET group_name = excluded.group_name, sort_order = excluded.sort_order')
                    ->execute([':c' => $gCode, ':n' => $gName, ':o' => $gOrder, ':t' => $now]);
                set_flash('success', "เพิ่มกลุ่มสาระการเรียนรู้ \"{$gName}\" เรียบร้อยแล้ว");
            }
        } elseif ($action === 'delete_group') {
            $gId = (int)($_POST['group_id'] ?? 0);
            if ($gId > 0) {
                $pdo->prepare('UPDATE subjects SET group_id = 0 WHERE group_id = :id')->execute([':id' => $gId]);
                $pdo->prepare('DELETE FROM subject_groups WHERE id = :id')->execute([':id' => $gId]);
                set_flash('success', 'ลบกลุ่มสาระการเรียนรู้เรียบร้อยแล้ว (รายวิชาเดิมถูกปลดสังกัดกลุ่มสาระ)');
            }
        // ---------- รายวิชา ----------
        } elseif ($action === 'save_subject') {
            $code     = trim((string)($_POST['subject_code'] ?? ''));
            $name     = trim((string)($_POST['subject_name'] ?? ''));
            $level    = trim((string)($_POST['class_level'] ?? ''));
            $groupId  = (int)($_POST['group_id'] ?? 0);
            $sType    = trim((string)($_POST['subject_type'] ?? 'พื้นฐาน'));
            if (!in_array($sType, ['พื้นฐาน', 'เพิ่มเติม', 'กิจกรรม'], true)) {
                $sType = 'พื้นฐาน';
            }
            $credits  = max(0.0, min(10.0, (float)($_POST['credits'] ?? 1.0)));
            $origCode = trim((string)($_POST['orig_subject_code'] ?? ''));

            if ($code === '' || $name === '') {
                set_flash('error', 'กรุณากรอกรหัสวิชาและชื่อรายวิชาให้ครบถ้วน');
                redirect('master_data.php?tab=subjects' . ($groupId > 0 ? '&group_id=' . $groupId : ''));
            }

            if ($origCode !== '' && $origCode !== $code) {
                $pdo->prepare('DELETE FROM subjects WHERE subject_code = :oc')->execute([':oc' => $origCode]);
            }

            $stmt = $pdo->prepare('
                INSERT INTO subjects (subject_code, subject_name, class_level, group_id, subject_type, credits, created_at)
                VALUES (:c, :n, :l, :gid, :st, :cr, :t)
                ON CONFLICT(subject_code) DO UPDATE SET
                    subject_name = excluded.subject_name,
                    class_level  = excluded.class_level,
                    group_id     = excluded.group_id,
                    subject_type = excluded.subject_type,
                    credits      = excluded.credits
            ');
            $stmt->execute([
                ':c'   => $code,
                ':n'   => $name,
                ':l'   => $level,
                ':gid' => $groupId,
                ':st'  => $sType,
                ':cr'  => $credits,
                ':t'   => $now,
            ]);
            set_flash('success', "บันทึกรายวิชา {$code} ({$name}) เรียบร้อยแล้ว");
            redirect('master_data.php?tab=subjects' . ($groupId > 0 ? '&group_id=' . $groupId : ''));
        } elseif ($action === 'delete_subject') {
            $code = trim((string)($_POST['subject_code'] ?? ''));
            if ($code !== '') {
                $pdo->prepare('DELETE FROM subjects WHERE subject_code = :c')->execute([':c' => $code]);
                set_flash('success', "ลบรายวิชา {$code} เรียบร้อยแล้ว");
            }
        } elseif ($action === 'import_subjects') {
            if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
                set_flash('error', 'กรุณาเลือกไฟล์ Excel (.xlsx) หรือ CSV ก่อนนำเข้า');
                redirect('master_data.php?tab=subjects');
            }
            $parsed = StSpreadsheet::readFile((string)$_FILES['excel_file']['tmp_name'], (string)$_FILES['excel_file']['name']);
            if (!$parsed['ok']) {
                set_flash('error', $parsed['error']);
                redirect('master_data.php?tab=subjects');
            }

            $allGroups = get_all_subject_groups();
            $codeToGid = [];
            $nameToGid = [];
            foreach ($allGroups as $gr) {
                $codeToGid[(string)$gr['group_code']] = (int)$gr['id'];
                $nameToGid[mb_strtolower(trim((string)$gr['group_name']), 'UTF-8')] = (int)$gr['id'];
            }

            $rows = $parsed['rows'];
            $count = 0;
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('
                INSERT INTO subjects (subject_code, subject_name, class_level, group_id, subject_type, credits, created_at)
                VALUES (:c, :n, :l, :gid, :st, :cr, :t)
                ON CONFLICT(subject_code) DO UPDATE SET
                    subject_name = excluded.subject_name,
                    class_level  = CASE WHEN excluded.class_level != \'\' THEN excluded.class_level ELSE subjects.class_level END,
                    group_id     = CASE WHEN excluded.group_id > 0 THEN excluded.group_id ELSE subjects.group_id END,
                    subject_type = excluded.subject_type,
                    credits      = excluded.credits
            ');
            foreach ($rows as $idx => $r) {
                $c     = trim((string)($r[0] ?? ''));
                $n     = trim((string)($r[1] ?? ''));
                $l     = trim((string)($r[2] ?? ''));
                $gText = trim((string)($r[3] ?? ''));
                $sType = trim((string)($r[4] ?? 'พื้นฐาน'));
                $crRaw = trim((string)($r[5] ?? ''));
                if ($idx === 0 && (stripos($c, 'รหัส') !== false || stripos($c, 'code') !== false || stripos($c, 'subject') !== false)) {
                    continue;
                }
                if ($c === '' || $n === '') {
                    continue;
                }
                $gid = 0;
                if ($gText !== '') {
                    $gLow = mb_strtolower($gText, 'UTF-8');
                    if (isset($nameToGid[$gLow])) {
                        $gid = $nameToGid[$gLow];
                    } elseif (isset($codeToGid[$gText])) {
                        $gid = $codeToGid[$gText];
                    } else {
                        foreach ($nameToGid as $gn => $idVal) {
                            if (strpos($gn, $gLow) !== false || strpos($gLow, $gn) !== false) {
                                $gid = $idVal;
                                break;
                            }
                        }
                    }
                }
                if ($gid === 0) {
                    $gid = guess_subject_group_id_by_code($c, $codeToGid);
                }
                if (!in_array($sType, ['พื้นฐาน', 'เพิ่มเติม', 'กิจกรรม'], true)) {
                    $sType = 'พื้นฐาน';
                }
                $cr = ($crRaw !== '' && is_numeric($crRaw)) ? max(0.0, min(10.0, (float)$crRaw)) : 1.0;

                $stmt->execute([':c' => $c, ':n' => $n, ':l' => $l, ':gid' => $gid, ':st' => $sType, ':cr' => $cr, ':t' => $now]);
                $count++;
            }
            $pdo->commit();
            set_flash('success', "นำเข้าข้อมูลรายวิชาสำเร็จ {$count} รายวิชา (จัดหมวดหมู่กลุ่มสาระให้อัตโนมัติแล้ว)");

        // ---------- ครูผู้สอน ----------
        } elseif ($action === 'save_teacher') {
            $tCode = trim((string)($_POST['teacher_code'] ?? ''));
            $fName = trim((string)($_POST['first_name'] ?? ''));
            $lName = trim((string)($_POST['last_name'] ?? ''));
            $pass  = (string)($_POST['password'] ?? '');
            $isAct = !empty($_POST['is_active']) ? 1 : 0;
            $isEdit = ((string)($_POST['is_edit'] ?? '0') === '1');

            if ($tCode === '' || $fName === '') {
                set_flash('error', 'กรุณากรอกรหัสประจำตัวครูและชื่อครูให้ครบถ้วน');
                redirect('master_data.php?tab=teachers');
            }
            if (!$isEdit && $pass === '') {
                set_flash('error', 'กรุณากำหนดรหัสผ่านเริ่มต้นสำหรับครูผู้สอน');
                redirect('master_data.php?tab=teachers');
            }

            if ($isEdit) {
                if ($pass !== '') {
                    $stmt = $pdo->prepare('UPDATE teachers SET first_name = :f, last_name = :l, password_hash = :p, is_active = :a WHERE teacher_code = :c');
                    $stmt->execute([':f' => $fName, ':l' => $lName, ':p' => hash_portal_password($pass), ':a' => $isAct, ':c' => $tCode]);
                } else {
                    $stmt = $pdo->prepare('UPDATE teachers SET first_name = :f, last_name = :l, is_active = :a WHERE teacher_code = :c');
                    $stmt->execute([':f' => $fName, ':l' => $lName, ':a' => $isAct, ':c' => $tCode]);
                }
                set_flash('success', "อัปเดตข้อมูลครู {$tCode} ({$fName} {$lName}) เรียบร้อยแล้ว");
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO teachers (teacher_code, first_name, last_name, password_hash, is_active, created_at)
                    VALUES (:c, :f, :l, :p, :a, :t)
                    ON CONFLICT(teacher_code) DO UPDATE SET
                        first_name    = excluded.first_name,
                        last_name     = excluded.last_name,
                        password_hash = excluded.password_hash,
                        is_active     = excluded.is_active
                ');
                $stmt->execute([
                    ':c' => $tCode,
                    ':f' => $fName,
                    ':l' => $lName,
                    ':p' => hash_portal_password($pass),
                    ':a' => $isAct,
                    ':t' => $now,
                ]);
                set_flash('success', "เพิ่มบัญชีครูผู้สอน {$tCode} ({$fName} {$lName}) เรียบร้อยแล้ว");
            }
        } elseif ($action === 'toggle_teacher') {
            $tCode = trim((string)($_POST['teacher_code'] ?? ''));
            if ($tCode !== '') {
                $pdo->prepare('UPDATE teachers SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE teacher_code = :c')->execute([':c' => $tCode]);
                set_flash('success', "อัปเดตสถานะการใช้งานของครู {$tCode} แล้ว");
            }
        } elseif ($action === 'delete_teacher') {
            $tCode = trim((string)($_POST['teacher_code'] ?? ''));
            if ($tCode !== '') {
                $pdo->prepare('DELETE FROM teachers WHERE teacher_code = :c')->execute([':c' => $tCode]);
                set_flash('success', "ลบข้อมูลครู {$tCode} เรียบร้อยแล้ว");
            }
        } elseif ($action === 'import_teachers') {
            if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
                set_flash('error', 'กรุณาเลือกไฟล์ Excel (.xlsx) หรือ CSV ก่อนนำเข้า');
                redirect('master_data.php?tab=teachers');
            }
            $parsed = StSpreadsheet::readFile((string)$_FILES['excel_file']['tmp_name'], (string)$_FILES['excel_file']['name']);
            if (!$parsed['ok']) {
                set_flash('error', $parsed['error']);
                redirect('master_data.php?tab=teachers');
            }

            $rows = $parsed['rows'];
            $count = 0;
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('
                INSERT INTO teachers (teacher_code, first_name, last_name, password_hash, is_active, created_at)
                VALUES (:c, :f, :l, :p, 1, :t)
                ON CONFLICT(teacher_code) DO UPDATE SET
                    first_name    = excluded.first_name,
                    last_name     = excluded.last_name,
                    password_hash = CASE WHEN :has_pw = 1 THEN excluded.password_hash ELSE teachers.password_hash END
            ');
            foreach ($rows as $idx => $r) {
                $c  = trim((string)($r[0] ?? ''));
                $f  = trim((string)($r[1] ?? ''));
                $l  = trim((string)($r[2] ?? ''));
                $pw = trim((string)($r[3] ?? ''));
                if ($idx === 0 && (stripos($c, 'รหัส') !== false || stripos($c, 'code') !== false || stripos($c, 'teacher') !== false)) {
                    continue;
                }
                if ($c === '' || $f === '') {
                    continue;
                }
                $hasPw = $pw !== '' ? 1 : 0;
                $hash  = hash_portal_password($pw !== '' ? $pw : '1234');
                $stmt->execute([
                    ':c'      => $c,
                    ':f'      => $f,
                    ':l'      => $l,
                    ':p'      => $hash,
                    ':t'      => $now,
                    ':has_pw' => $hasPw,
                ]);
                $count++;
            }
            $pdo->commit();
            set_flash('success', "นำเข้าบัญชีครูผู้สอนสำเร็จ {$count} ท่าน (เข้ารหัสรหัสผ่านปลอดภัยแล้ว)");

        // ---------- นักเรียน (PDPA SHA-256 Hash) ----------
        } elseif ($action === 'save_student') {
            $sid   = trim((string)($_POST['student_id'] ?? ''));
            $cid   = preg_replace('/\D+/', '', trim((string)($_POST['citizen_id'] ?? '')));
            $sName = trim((string)($_POST['student_name'] ?? ''));
            $level = trim((string)($_POST['level'] ?? ''));
            $room  = trim((string)($_POST['room'] ?? ''));

            if ($sid === '' || $sName === '') {
                set_flash('error', 'กรุณากรอกรหัสนักเรียนและชื่อ-นามสกุลให้ครบถ้วน');
                redirect('master_data.php?tab=students');
            }
            if ($cid !== '' && strlen($cid) !== 13) {
                set_flash('error', 'เลขประจำตัวประชาชนต้องมี 13 หลัก (หรือเว้นว่างหากยังไม่ต้องการเปลี่ยน)');
                redirect('master_data.php?tab=students');
            }

            $hFull  = $cid !== '' ? hash_student_citizen_full($sid, $cid) : '';
            $hLast4 = $cid !== '' ? hash_student_citizen_last4($sid, $cid) : '';

            $stmt = $pdo->prepare('
                INSERT INTO students (student_id, citizen_hash, citizen_last4_hash, student_name, level, room, updated_at)
                VALUES (:id, :hf, :hl4, :name, :lvl, :room, :t)
                ON CONFLICT(student_id) DO UPDATE SET
                    citizen_hash       = CASE WHEN excluded.citizen_hash != \'\' THEN excluded.citizen_hash ELSE students.citizen_hash END,
                    citizen_last4_hash = CASE WHEN excluded.citizen_last4_hash != \'\' THEN excluded.citizen_last4_hash ELSE students.citizen_last4_hash END,
                    student_name       = excluded.student_name,
                    level              = excluded.level,
                    room               = excluded.room,
                    updated_at         = excluded.updated_at
            ');
            $stmt->execute([
                ':id'   => $sid,
                ':hf'   => $hFull,
                ':hl4'  => $hLast4,
                ':name' => $sName,
                ':lvl'  => $level,
                ':room' => $room,
                ':t'    => $now,
            ]);
            set_flash('success', "บันทึกข้อมูลนักเรียน {$sid} ({$sName}) เรียบร้อยแล้ว");
        } elseif ($action === 'delete_student') {
            $sid = trim((string)($_POST['student_id'] ?? ''));
            if ($sid !== '') {
                $pdo->prepare('DELETE FROM students WHERE student_id = :id')->execute([':id' => $sid]);
                set_flash('success', "ลบข้อมูลนักเรียนรหัส {$sid} เรียบร้อยแล้ว");
            }
        } elseif ($action === 'import_students') {
            if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
                set_flash('error', 'กรุณาเลือกไฟล์ Excel (.xlsx) หรือ CSV ก่อนนำเข้า');
                redirect('master_data.php?tab=students');
            }
            $parsed = StSpreadsheet::readFile((string)$_FILES['excel_file']['tmp_name'], (string)$_FILES['excel_file']['name']);
            if (!$parsed['ok']) {
                set_flash('error', $parsed['error']);
                redirect('master_data.php?tab=students');
            }

            $rows = $parsed['rows'];
            $count = 0;
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('
                INSERT INTO students (student_id, citizen_hash, citizen_last4_hash, student_name, level, room, updated_at)
                VALUES (:id, :hf, :hl4, :name, :lvl, :room, :t)
                ON CONFLICT(student_id) DO UPDATE SET
                    citizen_hash       = CASE WHEN excluded.citizen_hash != \'\' THEN excluded.citizen_hash ELSE students.citizen_hash END,
                    citizen_last4_hash = CASE WHEN excluded.citizen_last4_hash != \'\' THEN excluded.citizen_last4_hash ELSE students.citizen_last4_hash END,
                    student_name       = excluded.student_name,
                    level              = CASE WHEN excluded.level != \'\' THEN excluded.level ELSE students.level END,
                    room               = CASE WHEN excluded.room != \'\' THEN excluded.room ELSE students.room END,
                    updated_at         = excluded.updated_at
            ');
            foreach ($rows as $idx => $r) {
                $col0 = trim((string)($r[0] ?? ''));
                $col1 = trim((string)($r[1] ?? ''));
                $col2 = trim((string)($r[2] ?? ''));
                $col3 = trim((string)($r[3] ?? ''));
                $col4 = trim((string)($r[4] ?? ''));

                if ($idx === 0 && (stripos($col0, 'บัตร') !== false || stripos($col0, 'citizen') !== false || stripos($col0, 'รหัส') !== false || stripos($col1, 'รหัส') !== false)) {
                    continue;
                }

                // รองรับรูปแบบมาตรฐาน 5 คอลัมน์: [เลขบัตร ปชช., รหัสนักเรียน, ชื่อ-สกุล, ระดับชั้น, ห้อง]
                $cid   = preg_replace('/\D+/', '', $col0);
                $sid   = $col1;
                $sName = $col2;
                $lvl   = $col3;
                $room  = $col4;

                if ($sid === '' || $sName === '') {
                    continue;
                }
                $hFull  = strlen($cid) === 13 ? hash_student_citizen_full($sid, $cid) : '';
                $hLast4 = strlen($cid) >= 4 ? hash_student_citizen_last4($sid, $cid) : '';

                $stmt->execute([
                    ':id'   => $sid,
                    ':hf'   => $hFull,
                    ':hl4'  => $hLast4,
                    ':name' => $sName,
                    ':lvl'  => $lvl,
                    ':room' => $room,
                    ':t'    => $now,
                ]);
                $count++;
            }
            $pdo->commit();
            set_flash('success', "นำเข้าข้อมูลนักเรียนสำเร็จ {$count} คน (แปลงเลขบัตร ปชช. เป็น SHA-256 ตามมาตรฐาน PDPA แล้ว)");
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', 'เกิดข้อผิดพลาดในการบันทึกข้อมูล: ' . $ex->getMessage());
    }

    redirect('master_data.php?tab=' . $postTab);
}

// ===================== 3. โหลดข้อมูลสำหรับแสดงผลแต่ละแท็บ =====================
$allGroups   = get_all_subject_groups();
$grpCount    = count($allGroups);
$subjCount   = (int)$pdo->query('SELECT COUNT(*) FROM subjects')->fetchColumn();
$tchrCount   = (int)$pdo->query('SELECT COUNT(*) FROM teachers')->fetchColumn();
$stuCount    = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();

$q             = trim((string)($_GET['q'] ?? ''));
$filterLevel   = trim((string)($_GET['level'] ?? ''));
$filterRoom    = trim((string)($_GET['room'] ?? ''));
$filterGroupId = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;

// รายการแก้ไข (Edit mode)
$editGroup = null;
if ($activeTab === 'groups' && !empty($_GET['edit'])) {
    $eg = $pdo->prepare('SELECT * FROM subject_groups WHERE id = :id LIMIT 1');
    $eg->execute([':id' => (int)$_GET['edit']]);
    $editGroup = $eg->fetch() ?: null;
}

$editSubject = null;
if ($activeTab === 'subjects' && !empty($_GET['edit'])) {
    $es = $pdo->prepare('SELECT * FROM subjects WHERE subject_code = :c LIMIT 1');
    $es->execute([':c' => trim((string)$_GET['edit'])]);
    $editSubject = $es->fetch() ?: null;
}

$editTeacher = null;
if ($activeTab === 'teachers' && !empty($_GET['edit'])) {
    $et = $pdo->prepare('SELECT teacher_code, first_name, last_name, is_active FROM teachers WHERE teacher_code = :c LIMIT 1');
    $et->execute([':c' => trim((string)$_GET['edit'])]);
    $editTeacher = $et->fetch() ?: null;
}

$editStudent = null;
if ($activeTab === 'students' && !empty($_GET['edit'])) {
    $est = $pdo->prepare('SELECT student_id, citizen_hash, student_name, level, room FROM students WHERE student_id = :id LIMIT 1');
    $est->execute([':id' => trim((string)$_GET['edit'])]);
    $editStudent = $est->fetch() ?: null;
}

// Query รายการตามแท็บที่เลือก
$subjects = [];
$teachers = [];
$students = [];
$distinctLevels = [];
$distinctRooms  = [];
$stuTotalFiltered = 0;
$stuPage = max(1, (int)($_GET['page'] ?? 1));
$stuPerPage = 50;

if ($activeTab === 'subjects') {
    $sql = '
        SELECT s.*, COALESCE(sg.group_name, \'ยังไม่ระบุกลุ่มสาระ\') AS group_name, COALESCE(sg.sort_order, 99) AS group_sort
        FROM subjects s
        LEFT JOIN subject_groups sg ON sg.id = s.group_id
        WHERE 1=1
    ';
    $p = [];
    if ($filterGroupId > 0) {
        $sql .= ' AND s.group_id = :gid';
        $p[':gid'] = $filterGroupId;
    }
    if ($filterLevel !== '') {
        $sql .= ' AND s.class_level = :lvl';
        $p[':lvl'] = $filterLevel;
    }
    if ($q !== '') {
        $sql .= ' AND (s.subject_code LIKE :q OR s.subject_name LIKE :q)';
        $p[':q'] = '%' . $q . '%';
    }
    $sql .= ' ORDER BY group_sort ASC, s.class_level ASC, s.subject_code ASC';
    $st = $pdo->prepare($sql);
    $st->execute($p);
    $subjects = $st->fetchAll();
} elseif ($activeTab === 'teachers') {
    $sql = 'SELECT teacher_code, first_name, last_name, is_active, created_at FROM teachers WHERE 1=1';
    $p = [];
    if ($q !== '') {
        $sql .= ' AND (teacher_code LIKE :q OR first_name LIKE :q OR last_name LIKE :q)';
        $p[':q'] = '%' . $q . '%';
    }
    $sql .= ' ORDER BY teacher_code ASC';
    $st = $pdo->prepare($sql);
    $st->execute($p);
    $teachers = $st->fetchAll();
} elseif ($activeTab === 'students') {
    $distinctLevels = $pdo->query("SELECT DISTINCT level FROM students WHERE level != '' ORDER BY level")->fetchAll(PDO::FETCH_COLUMN);
    $distinctRooms  = $pdo->query("SELECT DISTINCT room FROM students WHERE room != '' ORDER BY CAST(room AS INTEGER), room")->fetchAll(PDO::FETCH_COLUMN);

    $where = 'WHERE 1=1';
    $p = [];
    if ($filterLevel !== '') {
        $where .= ' AND level = :lvl';
        $p[':lvl'] = $filterLevel;
    }
    if ($filterRoom !== '') {
        $where .= ' AND room = :room';
        $p[':room'] = $filterRoom;
    }
    if ($q !== '') {
        $where .= ' AND (student_id LIKE :q OR student_name LIKE :q)';
        $p[':q'] = '%' . $q . '%';
    }

    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM students {$where}");
    $cntStmt->execute($p);
    $stuTotalFiltered = (int)$cntStmt->fetchColumn();

    $offset = ($stuPage - 1) * $stuPerPage;
    $st = $pdo->prepare("SELECT student_id, citizen_hash, student_name, level, room, updated_at FROM students {$where} ORDER BY level, CAST(room AS INTEGER), room, student_id LIMIT {$stuPerPage} OFFSET {$offset}");
    $st->execute($p);
    $students = $st->fetchAll();
}

render_admin_layout_start('จัดการข้อมูลพื้นฐาน (กลุ่มสาระ / วิชา / ครู / นักเรียน)', 'master_data');
?>

<!-- แถบเลือกหมวดข้อมูล 4 แท็บ -->
<div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
    <div class="tabs-nav" style="margin-bottom:0;">
        <a href="master_data.php?tab=groups" class="tab-btn <?= $activeTab === 'groups' ? 'active' : '' ?>">
            <?= svg_icon('list', 16) ?> 1. กลุ่มสาระฯ (<?= number_format($grpCount) ?>)
        </a>
        <a href="master_data.php?tab=subjects" class="tab-btn <?= $activeTab === 'subjects' ? 'active' : '' ?>">
            <?= svg_icon('book', 16) ?> 2. รายวิชา (<?= number_format($subjCount) ?>)
        </a>
        <a href="master_data.php?tab=teachers" class="tab-btn <?= $activeTab === 'teachers' ? 'active' : '' ?>">
            <?= svg_icon('user', 16) ?> 3. ครูผู้สอน (<?= number_format($tchrCount) ?>)
        </a>
        <a href="master_data.php?tab=students" class="tab-btn <?= $activeTab === 'students' ? 'active' : '' ?>">
            <?= svg_icon('users', 16) ?> 4. นักเรียน (<?= number_format($stuCount) ?>)
        </a>
    </div>
    <a href="course_registration.php" class="btn btn-success btn-sm">
        <?= svg_icon('clipboard', 15) ?> ขั้นถัดไป: ลงทะเบียนเรียนรายห้อง
    </a>
</div>

<datalist id="stdClassLevels">
    <?php foreach ($classLevels as $lvlOpt): ?>
        <option value="<?= e($lvlOpt) ?>"></option>
    <?php endforeach; ?>
</datalist>

<?php if ($activeTab === 'groups'): ?>
    <!-- ==================== แท็บ 1: จัดการกลุ่มสาระการเรียนรู้ ==================== -->
    <div class="form-grid-2" style="margin-bottom:20px; align-items:start; grid-template-columns: minmax(300px, 390px) 1fr;">
        <div class="card">
            <div class="card-header">
                <h2><?= svg_icon($editGroup ? 'edit' : 'plus', 18) ?> <?= $editGroup ? 'แก้ไขกลุ่มสาระการเรียนรู้' : 'เพิ่มกลุ่มสาระการเรียนรู้ใหม่' ?></h2>
                <?php if ($editGroup): ?>
                    <a href="master_data.php?tab=groups" class="btn btn-secondary btn-sm">ยกเลิกแก้ไข</a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <p style="margin:0 0 12px; font-size:13.5px; color:var(--text-muted);">
                    สร้างหรือปรับแก้กลุ่มสาระการเรียนรู้ก่อน จากนั้นกดปุ่ม <strong>จัดการรายวิชา</strong> เพื่อเพิ่มรายวิชาในแต่ละกลุ่มสาระ และนำไปลงทะเบียนเรียนให้แต่ละห้องเรียน
                </p>
                <form method="post" action="master_data.php?tab=groups">
                    <?= csrf_field() ?>
                    <input type="hidden" name="tab" value="groups">
                    <input type="hidden" name="action" value="save_group">
                    <input type="hidden" name="group_id" value="<?= (int)($editGroup['id'] ?? 0) ?>">

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">รหัสกลุ่มสาระ</label>
                            <input type="text" name="group_code" class="form-control" placeholder="เช่น 01, 10" value="<?= e($editGroup['group_code'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">ลำดับแสดงผล</label>
                            <input type="number" name="sort_order" class="form-control" min="1" max="99" value="<?= e((string)($editGroup['sort_order'] ?? ($grpCount + 1))) ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">ชื่อกลุ่มสาระการเรียนรู้ *</label>
                        <input type="text" name="group_name" class="form-control" required placeholder="เช่น ภาษาไทย, คณิตศาสตร์, คอมพิวเตอร์เพิ่มเติม" value="<?= e($editGroup['group_name'] ?? '') ?>">
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">
                        <?= svg_icon('save', 16) ?> <?= $editGroup ? 'บันทึกการแก้ไขกลุ่มสาระ' : 'เพิ่มกลุ่มสาระการเรียนรู้' ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2><?= svg_icon('list', 18) ?> กลุ่มสาระการเรียนรู้ทั้งหมด (<?= $grpCount ?> กลุ่มสาระ)</h2>
                <a href="master_data.php?tab=subjects" class="btn btn-primary btn-sm"><?= svg_icon('plus', 14) ?> เพิ่มรายวิชา</a>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="text-center" style="width:76px;">รหัส</th>
                            <th>ชื่อกลุ่มสาระการเรียนรู้</th>
                            <th class="text-center" style="width:120px;">จำนวนวิชา</th>
                            <th class="text-center" style="width:230px;">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($allGroups)): ?>
                            <tr><td colspan="4" class="text-center" style="padding:26px; color:var(--text-muted);">ยังไม่มีกลุ่มสาระการเรียนรู้</td></tr>
                        <?php else: ?>
                            <?php foreach ($allGroups as $gr): ?>
                                <tr>
                                    <td class="text-center"><strong><?= e($gr['group_code']) ?></strong></td>
                                    <td><strong><?= e($gr['group_name']) ?></strong></td>
                                    <td class="text-center">
                                        <span class="badge <?= (int)$gr['subject_count'] > 0 ? 'badge-published' : 'badge-draft' ?>">
                                            <?= (int)$gr['subject_count'] ?> วิชา
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:center;">
                                            <a href="master_data.php?tab=subjects&group_id=<?= (int)$gr['id'] ?>" class="btn btn-primary btn-sm">
                                                <?= svg_icon('book', 13) ?> รายวิชา
                                            </a>
                                            <a href="master_data.php?tab=groups&edit=<?= (int)$gr['id'] ?>" class="btn btn-secondary btn-sm">
                                                <?= svg_icon('edit', 13) ?>
                                            </a>
                                            <form method="post" action="master_data.php?tab=groups" style="display:inline;" onsubmit="return confirm('ยืนยันลบกลุ่มสาระ <?= e($gr['group_name']) ?> ?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="tab" value="groups">
                                                <input type="hidden" name="action" value="delete_group">
                                                <input type="hidden" name="group_id" value="<?= (int)$gr['id'] ?>">
                                                <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 13) ?></button>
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
    </div>

<?php elseif ($activeTab === 'subjects'): ?>
    <!-- ==================== แท็บ 2: จัดการรายวิชา (แยกตามกลุ่มสาระ) ==================== -->
    <?php $formGroupId = $editSubject ? (int)($editSubject['group_id'] ?? 0) : $filterGroupId; ?>
    <div class="form-grid-2" style="margin-bottom:20px; align-items:start;">
        <div class="card">
            <div class="card-header">
                <h2><?= svg_icon($editSubject ? 'edit' : 'plus', 18) ?> <?= $editSubject ? 'แก้ไขรายวิชา: ' . e($editSubject['subject_code']) : 'เพิ่มรายวิชาใหม่ (แยกตามกลุ่มสาระ)' ?></h2>
                <?php if ($editSubject): ?>
                    <a href="master_data.php?tab=subjects<?= $filterGroupId > 0 ? '&group_id=' . $filterGroupId : '' ?>" class="btn btn-secondary btn-sm">ยกเลิกแก้ไข</a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form method="post" action="master_data.php?tab=subjects">
                    <?= csrf_field() ?>
                    <input type="hidden" name="tab" value="subjects">
                    <input type="hidden" name="action" value="save_subject">
                    <input type="hidden" name="orig_subject_code" value="<?= e($editSubject['subject_code'] ?? '') ?>">

                    <div class="form-group">
                        <label class="form-label">กลุ่มสาระการเรียนรู้ *</label>
                        <select name="group_id" class="form-control" required>
                            <option value="0">-- เลือกกลุ่มสาระการเรียนรู้ --</option>
                            <?php foreach ($allGroups as $gr): ?>
                                <option value="<?= (int)$gr['id'] ?>" <?= $formGroupId === (int)$gr['id'] ? 'selected' : '' ?>>
                                    <?= e($gr['group_code']) ?> · <?= e($gr['group_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">รหัสวิชา *</label>
                            <input type="text" name="subject_code" class="form-control" required placeholder="เช่น ท16101, ค21101" value="<?= e($editSubject['subject_code'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">ระดับชั้น</label>
                            <input type="text" name="class_level" list="stdClassLevels" class="form-control" placeholder="เช่น ป.6, ม.1" value="<?= e($editSubject['class_level'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">ชื่อรายวิชา *</label>
                        <input type="text" name="subject_name" class="form-control" required placeholder="เช่น ภาษาไทยพื้นฐาน 1" value="<?= e($editSubject['subject_name'] ?? '') ?>">
                    </div>
                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">ประเภทวิชา</label>
                            <?php $curType = (string)($editSubject['subject_type'] ?? 'พื้นฐาน'); ?>
                            <select name="subject_type" class="form-control">
                                <option value="พื้นฐาน" <?= $curType === 'พื้นฐาน' ? 'selected' : '' ?>>รายวิชาพื้นฐาน</option>
                                <option value="เพิ่มเติม" <?= $curType === 'เพิ่มเติม' ? 'selected' : '' ?>>รายวิชาเพิ่มเติม</option>
                                <option value="กิจกรรม" <?= $curType === 'กิจกรรม' ? 'selected' : '' ?>>กิจกรรมพัฒนาผู้เรียน</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">หน่วยกิต / น้ำหนัก</label>
                            <input type="number" name="credits" class="form-control" min="0" max="10" step="0.5" value="<?= e((string)($editSubject['credits'] ?? '1.0')) ?>">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('save', 16) ?> <?= $editSubject ? 'บันทึกการแก้ไขรายวิชา' : 'เพิ่มรายวิชา' ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2><?= svg_icon('excel', 18) ?> นำเข้า / ส่งออกรายวิชาด้วย Excel (.xlsx / .csv)</h2>
            </div>
            <div class="card-body">
                <p style="margin:0 0 12px; font-size:13.5px; color:var(--text-muted);">
                    คอลัมน์ในไฟล์ Excel: <strong>รหัสวิชา | ชื่อรายวิชา | ระดับชั้น | กลุ่มสาระการเรียนรู้ | ประเภทวิชา | หน่วยกิต</strong> (รองรับไฟล์ 3 คอลัมน์เดิมด้วย โดยระบบจัดกลุ่มสาระจากอักษรนำหน้ารหัสวิชาให้อัตโนมัติ)
                </p>
                <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px;">
                    <a href="master_data.php?template=subjects" class="btn btn-secondary btn-sm">
                        <?= svg_icon('download', 14) ?> ดาวน์โหลดเทมเพลต Excel
                    </a>
                    <a href="master_data.php?export=subjects" class="btn btn-secondary btn-sm">
                        <?= svg_icon('excel', 14) ?> ส่งออกรายวิชาทั้งหมด
                    </a>
                </div>
                <form method="post" action="master_data.php?tab=subjects" enctype="multipart/form-data" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="tab" value="subjects">
                    <input type="hidden" name="action" value="import_subjects">
                    <input type="file" name="excel_file" class="form-control" accept=".xlsx,.csv" required style="flex:1; min-width:180px;">
                    <button type="submit" class="btn btn-success btn-sm">
                        <?= svg_icon('upload', 15) ?> นำเข้า Excel
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('book', 18) ?> รายการวิชาทั้งหมดแยกตามกลุ่มสาระ (<?= count($subjects) ?> วิชา)</h2>
            <form method="get" action="master_data.php" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <input type="hidden" name="tab" value="subjects">
                <select name="group_id" class="form-control" style="width:auto; min-width:180px; padding:7px 10px;" onchange="this.form.submit()">
                    <option value="0">ทุกกลุ่มสาระการเรียนรู้</option>
                    <?php foreach ($allGroups as $gr): ?>
                        <option value="<?= (int)$gr['id'] ?>" <?= $filterGroupId === (int)$gr['id'] ? 'selected' : '' ?>>
                            <?= e($gr['group_code']) ?> · <?= e($gr['group_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="level" list="stdClassLevels" class="form-control" style="width:95px; padding:7px 10px;" value="<?= e($filterLevel) ?>" placeholder="ระดับชั้น">
                <input type="text" name="q" class="form-control" style="width:180px; padding:7px 10px;" value="<?= e($q) ?>" placeholder="ค้นหารหัส/ชื่อวิชา...">
                <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('search', 14) ?> ค้นหา</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:200px;">กลุ่มสาระการเรียนรู้</th>
                        <th style="width:110px;">รหัสวิชา</th>
                        <th>ชื่อรายวิชา</th>
                        <th class="text-center" style="width:130px;">ประเภท / หน่วยกิต</th>
                        <th class="text-center" style="width:95px;">ระดับชั้น</th>
                        <th class="text-center" style="width:155px;">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($subjects)): ?>
                        <tr><td colspan="6" class="text-center" style="padding:28px; color:var(--text-muted);">ยังไม่มีรายวิชา กรุณาเลือกกลุ่มสาระและเพิ่มรายวิชาด้านบน หรือนำเข้าจาก Excel</td></tr>
                    <?php else: ?>
                        <?php foreach ($subjects as $sub): ?>
                            <tr>
                                <td><span class="badge badge-fair" style="white-space:normal; text-align:left;"><?= e($sub['group_name']) ?></span></td>
                                <td><strong><?= e($sub['subject_code']) ?></strong></td>
                                <td><?= e($sub['subject_name']) ?></td>
                                <td class="text-center" style="font-size:13px;"><?= e($sub['subject_type'] ?: 'พื้นฐาน') ?> · <strong><?= e(format_score_num((float)($sub['credits'] ?? 1.0))) ?></strong> นก.</td>
                                <td class="text-center"><?= e($sub['class_level'] ?: '-') ?></td>
                                <td class="text-center">
                                    <div style="display:inline-flex; gap:6px;">
                                        <a href="master_data.php?tab=subjects&edit=<?= rawurlencode((string)$sub['subject_code']) ?><?= $filterGroupId > 0 ? '&group_id=' . $filterGroupId : '' ?>" class="btn btn-secondary btn-sm">
                                            <?= svg_icon('edit', 14) ?> แก้ไข
                                        </a>
                                        <form method="post" action="master_data.php?tab=subjects" style="display:inline;" onsubmit="return confirm('ยืนยันลบรายวิชา <?= e($sub['subject_code']) ?> ?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="tab" value="subjects">
                                            <input type="hidden" name="action" value="delete_subject">
                                            <input type="hidden" name="subject_code" value="<?= e($sub['subject_code']) ?>">
                                            <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 14) ?></button>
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

<?php elseif ($activeTab === 'teachers'): ?>
    <!-- ==================== แท็บ 2: จัดการครูผู้สอน ==================== -->
    <div class="form-grid-2" style="margin-bottom:20px; align-items:start;">
        <div class="card">
            <div class="card-header">
                <h2><?= svg_icon($editTeacher ? 'edit' : 'plus', 18) ?> <?= $editTeacher ? 'แก้ไขข้อมูลครู: ' . e($editTeacher['teacher_code']) : 'เพิ่มบัญชีครูผู้สอน' ?></h2>
                <?php if ($editTeacher): ?>
                    <a href="master_data.php?tab=teachers" class="btn btn-secondary btn-sm">ยกเลิกแก้ไข</a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form method="post" action="master_data.php?tab=teachers">
                    <?= csrf_field() ?>
                    <input type="hidden" name="tab" value="teachers">
                    <input type="hidden" name="action" value="save_teacher">
                    <input type="hidden" name="is_edit" value="<?= $editTeacher ? '1' : '0' ?>">

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">รหัสประจำตัวครู (Username) *</label>
                            <input type="text" name="teacher_code" class="form-control" required placeholder="เช่น T001"
                                   value="<?= e($editTeacher['teacher_code'] ?? '') ?>" <?= $editTeacher ? 'readonly style="background:#F1F5F9;"' : '' ?>>
                        </div>
                        <div class="form-group">
                            <label class="form-label"><?= $editTeacher ? 'รีเซ็ตรหัสผ่านใหม่ (เว้นว่างหากไม่เปลี่ยน)' : 'รหัสผ่านเข้าสู่ระบบครู *' ?></label>
                            <input type="password" name="password" class="form-control" <?= $editTeacher ? '' : 'required' ?> placeholder="<?= $editTeacher ? 'เว้นว่างคงรหัสเดิม' : 'กำหนดรหัสผ่าน' ?>">
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">ชื่อ (พร้อมคำนำหน้าได้) *</label>
                            <input type="text" name="first_name" class="form-control" required placeholder="เช่น ครูสมชาย" value="<?= e($editTeacher['first_name'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">นามสกุล</label>
                            <input type="text" name="last_name" class="form-control" placeholder="เช่น ใจดี" value="<?= e($editTeacher['last_name'] ?? '') ?>">
                        </div>
                    </div>

                    <label class="checkbox-row" style="margin-bottom:14px;">
                        <input type="checkbox" name="is_active" value="1" <?= (!$editTeacher || (int)$editTeacher['is_active'] === 1) ? 'checked' : '' ?>>
                        <span>เปิดอนุญาตให้ครูท่านนี้เข้าสู่ระบบบนเว็บได้</span>
                    </label>

                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('save', 16) ?> <?= $editTeacher ? 'บันทึกการแก้ไขข้อมูลครู' : 'เพิ่มบัญชีครูผู้สอน' ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2><?= svg_icon('excel', 18) ?> นำเข้า / ส่งออกรายชื่อครูด้วย Excel</h2>
            </div>
            <div class="card-body">
                <p style="margin:0 0 12px; font-size:13.5px; color:var(--text-muted);">
                    คอลัมน์ในไฟล์ Excel: <strong>รหัสครู | ชื่อ | นามสกุล | รหัสผ่าน</strong> (หากเว้นรหัสผ่านตอนเพิ่มใหม่จะตั้งเป็น <code>1234</code> และเข้ารหัสทันที)
                </p>
                <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px;">
                    <a href="master_data.php?template=teachers" class="btn btn-secondary btn-sm">
                        <?= svg_icon('download', 14) ?> ดาวน์โหลดเทมเพลต Excel
                    </a>
                    <a href="master_data.php?export=teachers" class="btn btn-secondary btn-sm">
                        <?= svg_icon('excel', 14) ?> ส่งออกรายชื่อครู
                    </a>
                </div>
                <form method="post" action="master_data.php?tab=teachers" enctype="multipart/form-data" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="tab" value="teachers">
                    <input type="hidden" name="action" value="import_teachers">
                    <input type="file" name="excel_file" class="form-control" accept=".xlsx,.csv" required style="flex:1; min-width:180px;">
                    <button type="submit" class="btn btn-success btn-sm">
                        <?= svg_icon('upload', 15) ?> นำเข้า Excel
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('user', 18) ?> รายชื่อครูผู้สอนทั้งหมด (<?= count($teachers) ?> ท่าน)</h2>
            <form method="get" action="master_data.php" style="display:flex; gap:8px; align-items:center;">
                <input type="hidden" name="tab" value="teachers">
                <input type="text" name="q" class="form-control" style="width:220px; padding:7px 10px;" value="<?= e($q) ?>" placeholder="ค้นหารหัสครู หรือชื่อ...">
                <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('search', 14) ?> ค้นหา</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:130px;">รหัสครู</th>
                        <th>ชื่อ - นามสกุล</th>
                        <th class="text-center" style="width:130px;">สถานะบัญชี</th>
                        <th class="text-center" style="width:230px;">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($teachers)): ?>
                        <tr><td colspan="4" class="text-center" style="padding:28px; color:var(--text-muted);">ยังไม่มีรายชื่อครูผู้สอน กรุณาเพิ่มด้านบนหรือนำเข้าจาก Excel</td></tr>
                    <?php else: ?>
                        <?php foreach ($teachers as $t): ?>
                            <?php $act = ((int)$t['is_active'] === 1); ?>
                            <tr>
                                <td><strong><?= e($t['teacher_code']) ?></strong></td>
                                <td><?= e(trim($t['first_name'] . ' ' . $t['last_name'])) ?></td>
                                <td class="text-center">
                                    <span class="badge <?= $act ? 'badge-published' : 'badge-draft' ?>">
                                        <?= $act ? 'ใช้งานได้' : 'ระงับชั่วคราว' ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:center;">
                                        <a href="master_data.php?tab=teachers&edit=<?= rawurlencode((string)$t['teacher_code']) ?>" class="btn btn-secondary btn-sm">
                                            <?= svg_icon('edit', 14) ?> แก้ไข
                                        </a>
                                        <form method="post" action="master_data.php?tab=teachers" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="tab" value="teachers">
                                            <input type="hidden" name="action" value="toggle_teacher">
                                            <input type="hidden" name="teacher_code" value="<?= e($t['teacher_code']) ?>">
                                            <button type="submit" class="btn <?= $act ? 'btn-warning' : 'btn-success' ?> btn-sm">
                                                <?= $act ? 'ระงับ' : 'เปิดใช้' ?>
                                            </button>
                                        </form>
                                        <form method="post" action="master_data.php?tab=teachers" style="display:inline;" onsubmit="return confirm('ยืนยันลบครูรหัส <?= e($t['teacher_code']) ?> ?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="tab" value="teachers">
                                            <input type="hidden" name="action" value="delete_teacher">
                                            <input type="hidden" name="teacher_code" value="<?= e($t['teacher_code']) ?>">
                                            <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 14) ?></button>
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

<?php else: ?>
    <!-- ==================== แท็บ 3: จัดการนักเรียน (PDPA-Safe SHA-256) ==================== -->
    <div class="form-grid-2" style="margin-bottom:20px; align-items:start;">
        <div class="card">
            <div class="card-header">
                <h2><?= svg_icon($editStudent ? 'edit' : 'plus', 18) ?> <?= $editStudent ? 'แก้ไขข้อมูลนักเรียน: ' . e($editStudent['student_id']) : 'เพิ่มข้อมูลนักเรียน' ?></h2>
                <?php if ($editStudent): ?>
                    <a href="master_data.php?tab=students" class="btn btn-secondary btn-sm">ยกเลิกแก้ไข</a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form method="post" action="master_data.php?tab=students">
                    <?= csrf_field() ?>
                    <input type="hidden" name="tab" value="students">
                    <input type="hidden" name="action" value="save_student">

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">รหัสนักเรียน *</label>
                            <input type="text" name="student_id" class="form-control" required placeholder="เช่น 66001"
                                   value="<?= e($editStudent['student_id'] ?? '') ?>" <?= $editStudent ? 'readonly style="background:#F1F5F9;"' : '' ?>>
                        </div>
                        <div class="form-group">
                            <label class="form-label">เลขบัตร ปชช. 13 หลัก (แปลงเป็น SHA-256 ทันที)</label>
                            <input type="text" name="citizen_id" class="form-control" maxlength="17"
                                   placeholder="<?= ($editStudent && !empty($editStudent['citizen_hash'])) ? 'บันทึก Hash แล้ว (กรอกใหม่เฉพาะเมื่อเปลี่ยน)' : 'เช่น 1100501234567' ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">ชื่อ - นามสกุลนักเรียน *</label>
                        <input type="text" name="student_name" class="form-control" required placeholder="เช่น นายสมชาย ตัวอย่าง" value="<?= e($editStudent['student_name'] ?? '') ?>">
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">ระดับชั้น *</label>
                            <input type="text" name="level" list="stdClassLevels" class="form-control" required placeholder="เช่น ม.4" value="<?= e($editStudent['level'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">ห้อง</label>
                            <input type="text" name="room" class="form-control" placeholder="เช่น 1" value="<?= e($editStudent['room'] ?? '') ?>">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('save', 16) ?> <?= $editStudent ? 'บันทึกการแก้ไขนักเรียน' : 'เพิ่มนักเรียน' ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2><?= svg_icon('excel', 18) ?> นำเข้า / ส่งออกรายชื่อนักเรียนด้วย Excel</h2>
            </div>
            <div class="card-body">
                <p style="margin:0 0 10px; font-size:13.5px; color:var(--text-muted);">
                    คอลัมน์ในไฟล์ Excel: <strong>เลขบัตร ปชช. 13 หลัก | รหัสนักเรียน | ชื่อ-นามสกุล | ระดับชั้น | ห้อง</strong>
                </p>
                <div class="alert alert-info" style="padding:10px 12px; font-size:12.5px; margin-bottom:12px;">
                    <?= svg_icon('shield', 16) ?>
                    <div>ระบบจะแปลงเลขบัตร ปชช. เป็นรหัสแฮช <strong>SHA-256</strong> ทันทีขณะนำเข้าและไม่เก็บเลขบัตรตัวจริงลงฐานข้อมูล ตามมาตรฐาน PDPA</div>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px;">
                    <a href="master_data.php?template=students" class="btn btn-secondary btn-sm">
                        <?= svg_icon('download', 14) ?> ดาวน์โหลดเทมเพลต Excel
                    </a>
                    <a href="master_data.php?export=students" class="btn btn-secondary btn-sm">
                        <?= svg_icon('excel', 14) ?> ส่งออกรายชื่อนักเรียน
                    </a>
                </div>
                <form method="post" action="master_data.php?tab=students" enctype="multipart/form-data" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="tab" value="students">
                    <input type="hidden" name="action" value="import_students">
                    <input type="file" name="excel_file" class="form-control" accept=".xlsx,.csv" required style="flex:1; min-width:180px;">
                    <button type="submit" class="btn btn-success btn-sm">
                        <?= svg_icon('upload', 15) ?> นำเข้า Excel
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('users', 18) ?> รายชื่อนักเรียน (พบ <?= number_format($stuTotalFiltered) ?> คน)</h2>
            <form method="get" action="master_data.php" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <input type="hidden" name="tab" value="students">
                <select name="level" class="form-control" style="width:auto; padding:7px 10px;">
                    <option value="">ทุกระดับชั้น</option>
                    <?php foreach ($distinctLevels as $dl): ?>
                        <option value="<?= e($dl) ?>" <?= $filterLevel === $dl ? 'selected' : '' ?>><?= e($dl) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="room" class="form-control" style="width:auto; padding:7px 10px;">
                    <option value="">ทุกห้อง</option>
                    <?php foreach ($distinctRooms as $dr): ?>
                        <option value="<?= e($dr) ?>" <?= $filterRoom === $dr ? 'selected' : '' ?>>ห้อง <?= e($dr) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="q" class="form-control" style="width:190px; padding:7px 10px;" value="<?= e($q) ?>" placeholder="รหัส หรือ ชื่อนักเรียน...">
                <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('search', 14) ?> ค้นหา</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:120px;">รหัสนักเรียน</th>
                        <th>ชื่อ - นามสกุล</th>
                        <th class="text-center" style="width:110px;">ระดับชั้น/ห้อง</th>
                        <th class="text-center" style="width:165px;">สถานะบัตร ปชช. (PDPA)</th>
                        <th class="text-center" style="width:165px;">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr><td colspan="5" class="text-center" style="padding:28px; color:var(--text-muted);">ไม่พบรายชื่อนักเรียนตามเงื่อนไขที่เลือก</td></tr>
                    <?php else: ?>
                        <?php foreach ($students as $stRow): ?>
                            <?php $hasHash = !empty($stRow['citizen_hash']); ?>
                            <tr>
                                <td><strong><?= e($stRow['student_id']) ?></strong></td>
                                <td><?= e($stRow['student_name']) ?></td>
                                <td class="text-center"><?= e($stRow['level']) ?><?= $stRow['room'] !== '' ? '/' . e($stRow['room']) : '' ?></td>
                                <td class="text-center">
                                    <span class="badge <?= $hasHash ? 'badge-published' : 'badge-draft' ?>">
                                        <?= $hasHash ? 'เข้ารหัส SHA-256 แล้ว' : 'ยังไม่ระบุบัตร ปชช.' ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div style="display:inline-flex; gap:6px;">
                                        <a href="master_data.php?tab=students&edit=<?= rawurlencode((string)$stRow['student_id']) ?>" class="btn btn-secondary btn-sm">
                                            <?= svg_icon('edit', 14) ?> แก้ไข
                                        </a>
                                        <form method="post" action="master_data.php?tab=students" style="display:inline;" onsubmit="return confirm('ยืนยันลบนักเรียนรหัส <?= e($stRow['student_id']) ?> ?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="tab" value="students">
                                            <input type="hidden" name="action" value="delete_student">
                                            <input type="hidden" name="student_id" value="<?= e($stRow['student_id']) ?>">
                                            <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 14) ?></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php
        $totalPages = (int)ceil($stuTotalFiltered / $stuPerPage);
        if ($totalPages > 1):
        ?>
            <div class="card-body" style="padding:12px 20px; background:var(--surface-soft); border-top:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                <span style="font-size:13px; color:var(--text-muted);">หน้า <?= $stuPage ?> จาก <?= $totalPages ?> (แสดงหน้าละ <?= $stuPerPage ?> คน)</span>
                <div style="display:flex; gap:6px;">
                    <?php
                    $baseQ = 'master_data.php?tab=students&level=' . rawurlencode($filterLevel) . '&room=' . rawurlencode($filterRoom) . '&q=' . rawurlencode($q);
                    if ($stuPage > 1):
                    ?>
                        <a href="<?= $baseQ ?>&page=<?= $stuPage - 1 ?>" class="btn btn-secondary btn-sm">ก่อนหน้า</a>
                    <?php endif; ?>
                    <?php if ($stuPage < $totalPages): ?>
                        <a href="<?= $baseQ ?>&page=<?= $stuPage + 1 ?>" class="btn btn-secondary btn-sm">ถัดไป</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php render_admin_layout_end(); ?>

