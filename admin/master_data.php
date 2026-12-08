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
            'headers' => ['รหัสวิชา', 'ชื่อรายวิชา', 'ระดับชั้น'],
            'rows'    => [
                ['ท21101', 'ภาษาไทยพื้นฐาน 1', 'ม.1'],
                ['ค21101', 'คณิตศาสตร์พื้นฐาน 1', 'ม.1'],
            ],
            'widths'  => [16, 36, 14],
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
        foreach ($pdo->query('SELECT subject_code, subject_name, class_level FROM subjects ORDER BY class_level, subject_code')->fetchAll() as $r) {
            $rows[] = [$r['subject_code'], $r['subject_name'], $r['class_level']];
        }
        StSpreadsheet::downloadXlsx('subjects_' . date('Ymd') . '.xlsx', [[
            'name'    => 'รายวิชา',
            'headers' => ['รหัสวิชา', 'ชื่อรายวิชา', 'ระดับชั้น'],
            'rows'    => $rows,
            'widths'  => [16, 38, 14],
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

$activeTab = (string)($_GET['tab'] ?? 'subjects');
if (!in_array($activeTab, ['subjects', 'teachers', 'students'], true)) {
    $activeTab = 'subjects';
}

// ===================== 2. จัดการคำขอ POST (เพิ่ม/แก้ไข/ลบ/นำเข้า Excel) =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postTab = (string)($_POST['tab'] ?? 'subjects');
    if (!in_array($postTab, ['subjects', 'teachers', 'students'], true)) {
        $postTab = 'subjects';
    }

    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ) กรุณาลองใหม่');
        redirect('master_data.php?tab=' . $postTab);
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        // ---------- รายวิชา ----------
        if ($action === 'save_subject') {
            $code  = trim((string)($_POST['subject_code'] ?? ''));
            $name  = trim((string)($_POST['subject_name'] ?? ''));
            $level = trim((string)($_POST['class_level'] ?? ''));
            $origCode = trim((string)($_POST['orig_subject_code'] ?? ''));

            if ($code === '' || $name === '') {
                set_flash('error', 'กรุณากรอกรหัสวิชาและชื่อรายวิชาให้ครบถ้วน');
                redirect('master_data.php?tab=subjects');
            }

            if ($origCode !== '' && $origCode !== $code) {
                $pdo->prepare('DELETE FROM subjects WHERE subject_code = :oc')->execute([':oc' => $origCode]);
            }

            $stmt = $pdo->prepare('
                INSERT INTO subjects (subject_code, subject_name, class_level, created_at)
                VALUES (:c, :n, :l, :t)
                ON CONFLICT(subject_code) DO UPDATE SET
                    subject_name = excluded.subject_name,
                    class_level  = excluded.class_level
            ');
            $stmt->execute([':c' => $code, ':n' => $name, ':l' => $level, ':t' => $now]);
            set_flash('success', "บันทึกรายวิชา {$code} ({$name}) เรียบร้อยแล้ว");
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

            $rows = $parsed['rows'];
            $count = 0;
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('
                INSERT INTO subjects (subject_code, subject_name, class_level, created_at)
                VALUES (:c, :n, :l, :t)
                ON CONFLICT(subject_code) DO UPDATE SET
                    subject_name = excluded.subject_name,
                    class_level  = CASE WHEN excluded.class_level != \'\' THEN excluded.class_level ELSE subjects.class_level END
            ');
            foreach ($rows as $idx => $r) {
                $c = trim((string)($r[0] ?? ''));
                $n = trim((string)($r[1] ?? ''));
                $l = trim((string)($r[2] ?? ''));
                if ($idx === 0 && (stripos($c, 'รหัส') !== false || stripos($c, 'code') !== false || stripos($c, 'subject') !== false)) {
                    continue;
                }
                if ($c === '' || $n === '') {
                    continue;
                }
                $stmt->execute([':c' => $c, ':n' => $n, ':l' => $l, ':t' => $now]);
                $count++;
            }
            $pdo->commit();
            set_flash('success', "นำเข้าข้อมูลรายวิชาสำเร็จ {$count} รายวิชา");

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
$subjCount = (int)$pdo->query('SELECT COUNT(*) FROM subjects')->fetchColumn();
$tchrCount = (int)$pdo->query('SELECT COUNT(*) FROM teachers')->fetchColumn();
$stuCount  = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();

$q = trim((string)($_GET['q'] ?? ''));
$filterLevel = trim((string)($_GET['level'] ?? ''));
$filterRoom  = trim((string)($_GET['room'] ?? ''));

// รายการแก้ไข (Edit mode)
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
    $sql = 'SELECT * FROM subjects WHERE 1=1';
    $p = [];
    if ($filterLevel !== '') {
        $sql .= ' AND class_level = :lvl';
        $p[':lvl'] = $filterLevel;
    }
    if ($q !== '') {
        $sql .= ' AND (subject_code LIKE :q OR subject_name LIKE :q)';
        $p[':q'] = '%' . $q . '%';
    }
    $sql .= ' ORDER BY class_level ASC, subject_code ASC';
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

render_admin_layout_start('จัดการข้อมูลพื้นฐาน (วิชา / ครู / นักเรียน)', 'master_data');
?>

<!-- แถบเลือกหมวดข้อมูล 3 แท็บ -->
<div class="tabs-nav">
    <a href="master_data.php?tab=subjects" class="tab-btn <?= $activeTab === 'subjects' ? 'active' : '' ?>">
        <?= svg_icon('book', 16) ?> 1. รายวิชา (<?= number_format($subjCount) ?>)
    </a>
    <a href="master_data.php?tab=teachers" class="tab-btn <?= $activeTab === 'teachers' ? 'active' : '' ?>">
        <?= svg_icon('user', 16) ?> 2. ครูผู้สอน (<?= number_format($tchrCount) ?>)
    </a>
    <a href="master_data.php?tab=students" class="tab-btn <?= $activeTab === 'students' ? 'active' : '' ?>">
        <?= svg_icon('users', 16) ?> 3. นักเรียน (<?= number_format($stuCount) ?>)
    </a>
</div>

<datalist id="stdClassLevels">
    <?php foreach ($classLevels as $lvlOpt): ?>
        <option value="<?= e($lvlOpt) ?>"></option>
    <?php endforeach; ?>
</datalist>

<?php if ($activeTab === 'subjects'): ?>
    <!-- ==================== แท็บ 1: จัดการรายวิชา ==================== -->
    <div class="form-grid-2" style="margin-bottom:20px; align-items:start;">
        <div class="card">
            <div class="card-header">
                <h2><?= svg_icon($editSubject ? 'edit' : 'plus', 18) ?> <?= $editSubject ? 'แก้ไขรายวิชา: ' . e($editSubject['subject_code']) : 'เพิ่มรายวิชาใหม่' ?></h2>
                <?php if ($editSubject): ?>
                    <a href="master_data.php?tab=subjects" class="btn btn-secondary btn-sm">ยกเลิกแก้ไข</a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form method="post" action="master_data.php?tab=subjects">
                    <?= csrf_field() ?>
                    <input type="hidden" name="tab" value="subjects">
                    <input type="hidden" name="action" value="save_subject">
                    <input type="hidden" name="orig_subject_code" value="<?= e($editSubject['subject_code'] ?? '') ?>">

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">รหัสวิชา *</label>
                            <input type="text" name="subject_code" class="form-control" required placeholder="เช่น ท21101" value="<?= e($editSubject['subject_code'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">ระดับชั้น</label>
                            <input type="text" name="class_level" list="stdClassLevels" class="form-control" placeholder="เช่น ม.1" value="<?= e($editSubject['class_level'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">ชื่อรายวิชา *</label>
                        <input type="text" name="subject_name" class="form-control" required placeholder="เช่น ภาษาไทยพื้นฐาน 1" value="<?= e($editSubject['subject_name'] ?? '') ?>">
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
                    คอลัมน์ในไฟล์ Excel: <strong>รหัสวิชา | ชื่อรายวิชา | ระดับชั้น</strong> (ใช้ไฟล์เทมเพลตเดียวกับโปรแกรม StudentTest Desktop ได้ทันที)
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
            <h2><?= svg_icon('book', 18) ?> รายการวิชาทั้งหมดในโรงเรียน (<?= count($subjects) ?> วิชา)</h2>
            <form method="get" action="master_data.php" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <input type="hidden" name="tab" value="subjects">
                <input type="text" name="level" list="stdClassLevels" class="form-control" style="width:110px; padding:7px 10px;" value="<?= e($filterLevel) ?>" placeholder="ระดับชั้น">
                <input type="text" name="q" class="form-control" style="width:210px; padding:7px 10px;" value="<?= e($q) ?>" placeholder="ค้นหารหัสหรือชื่อวิชา...">
                <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('search', 14) ?> ค้นหา</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:130px;">รหัสวิชา</th>
                        <th>ชื่อรายวิชา</th>
                        <th class="text-center" style="width:120px;">ระดับชั้น</th>
                        <th class="text-center" style="width:170px;">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($subjects)): ?>
                        <tr><td colspan="4" class="text-center" style="padding:28px; color:var(--text-muted);">ยังไม่มีรายวิชา กรุณาเพิ่มด้านบนหรือนำเข้าจาก Excel</td></tr>
                    <?php else: ?>
                        <?php foreach ($subjects as $sub): ?>
                            <tr>
                                <td><strong><?= e($sub['subject_code']) ?></strong></td>
                                <td><?= e($sub['subject_name']) ?></td>
                                <td class="text-center"><?= e($sub['class_level'] ?: '-') ?></td>
                                <td class="text-center">
                                    <div style="display:inline-flex; gap:6px;">
                                        <a href="master_data.php?tab=subjects&edit=<?= rawurlencode((string)$sub['subject_code']) ?>" class="btn btn-secondary btn-sm">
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

