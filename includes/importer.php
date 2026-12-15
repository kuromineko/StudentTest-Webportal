<?php
/**
 * StudentTest Web Portal - Strict Web-Safe .STDB Importer
 * Accepts ONLY dedicated Web-Export .STDB packages generated from
 * StudentTest Desktop -> Menu 5 ("5. ส่งออกฐานข้อมูลสำหรับเว็บ"):
 *   - WEB_BASE_ONLY   : School info + logo + student roster (hashed CitizenId, 0 exam projects)
 *   - WEB_RESULT_ONLY : Per-exam project or all-projects combined web DB
 * Explicitly REJECTS master school .STDB or teacher .STDB files to prevent
 * accidental exposure of admin accounts, teacher accounts, exam questions, or answer keys.
 */

declare(strict_types=1);

function stdb_table_exists(PDO $src, string $table): bool
{
    $stmt = $src->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND LOWER(name) = LOWER(:t) LIMIT 1");
    $stmt->execute([':t' => $table]);
    return (bool)$stmt->fetchColumn();
}

function stdb_get_columns(PDO $src, string $table): array
{
    $cols = [];
    $stmt = $src->query('PRAGMA table_info(' . $table . ')');
    if ($stmt) {
        foreach ($stmt->fetchAll() as $row) {
            $cols[strtolower((string)$row['name'])] = (string)$row['name'];
        }
    }
    return $cols;
}

/**
 * Import a Web-Export .STDB package into portal.sqlite
 */
function import_stdb_file(
    string $tmpFilePath,
    string $originalFileName,
    string $importedBy,
    bool $syncSchoolInfo = true,
    bool $publishImmediately = true
): array {
    // 1. Validate SQLite 3 magic header
    $fh = @fopen($tmpFilePath, 'rb');
    if (!$fh) {
        return ['ok' => false, 'error' => 'ไม่สามารถเปิดอ่านไฟล์ที่อัปโหลดได้'];
    }
    $magic = fread($fh, 16);
    fclose($fh);

    if ($magic !== "SQLite format 3\0") {
        return ['ok' => false, 'error' => 'ไฟล์นี้ไม่ใช่ไฟล์ฐานข้อมูล .STDB (SQLite 3) ที่ถูกต้อง'];
    }

    try {
        $src = new PDO('sqlite:' . $tmpFilePath, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'ไม่สามารถอ่านฐานข้อมูล .STDB ได้: ' . $ex->getMessage()];
    }

    // 2. STRICT SECURITY GATE: Reject master school DB / teacher DB immediately!
    $forbiddenTables = ['Users', 'Teachers', 'Questions', 'AnswerKeys'];
    $foundForbidden = [];
    foreach ($forbiddenTables as $ft) {
        if (stdb_table_exists($src, $ft)) {
            $foundForbidden[] = $ft;
        }
    }

    $allowedPackageTypes = ['WEB_RESULT_ONLY', 'WEB_BASE_ONLY'];
    $packageType = '';
    $isValidWebPackage = false;
    if (stdb_table_exists($src, 'WebExportMeta')) {
        $metaRow = $src->query('SELECT PackageType FROM WebExportMeta LIMIT 1')->fetch();
        if ($metaRow) {
            $packageType = trim((string)($metaRow['PackageType'] ?? ''));
            if (in_array($packageType, $allowedPackageTypes, true)) {
                $isValidWebPackage = true;
            }
        }
    }

    if (!$isValidWebPackage || !empty($foundForbidden)) {
        return [
            'ok'    => false,
            'error' => 'ปฏิเสธการนำเข้าเพื่อความปลอดภัย: ไฟล์นี้ไม่ใช่ไฟล์ .STDB สำหรับอัปโหลดขึ้นเว็บ '
                     . '(ห้ามอัปโหลดไฟล์ฐานข้อมูลหลักของโรงเรียนหรือไฟล์ของครูขึ้นเว็บโดยตรง เพราะมีข้อสอบ เฉลย หรือบัญชีผู้ใช้งาน) '
                     . 'กรุณาส่งออกจากโปรแกรม StudentTest เมนู "5. ส่งออกฐานข้อมูลสำหรับเว็บ" เท่านั้น',
        ];
    }

    $dst = db();
    $now = date('Y-m-d H:i:s');

    $projectsCount = 0;
    $subjectsCount = 0;
    $studentsCount = 0;
    $resultsCount  = 0;
    $schoolSynced  = false;

    $dst->beginTransaction();
    try {
        // 3. Sync MasterSchoolInfo + Logo BLOB
        if ($syncSchoolInfo && stdb_table_exists($src, 'MasterSchoolInfo')) {
            $schoolRow = $src->query('SELECT * FROM MasterSchoolInfo LIMIT 1')->fetch();
            if ($schoolRow) {
                $updates = [];
                if (!empty($schoolRow['SchoolId'])) {
                    $updates['school_id'] = trim((string)$schoolRow['SchoolId']);
                }
                if (!empty($schoolRow['SchoolName'])) {
                    $updates['school_name'] = trim((string)$schoolRow['SchoolName']);
                }
                if (!empty($schoolRow['Address'])) {
                    $updates['school_address'] = trim((string)$schoolRow['Address']);
                }

                if (!empty($schoolRow['SchoolLogo']) && is_string($schoolRow['SchoolLogo'])) {
                    $blob = $schoolRow['SchoolLogo'];
                    $imgInfo = @getimagesizefromstring($blob);
                    if ($imgInfo !== false) {
                        $mimeToExt = [
                            'image/png'  => 'png',
                            'image/jpeg' => 'jpg',
                            'image/webp' => 'webp',
                            'image/gif'  => 'gif',
                        ];
                        $mime = $imgInfo['mime'] ?? '';
                        if (isset($mimeToExt[$mime])) {
                            $uploadsDir = ST_ROOT . DIRECTORY_SEPARATOR . 'uploads';
                            if (!is_dir($uploadsDir)) {
                                @mkdir($uploadsDir, 0755, true);
                            }
                            $logoFile = 'school_logo_' . date('YmdHis') . '.' . $mimeToExt[$mime];
                            if (@file_put_contents($uploadsDir . DIRECTORY_SEPARATOR . $logoFile, $blob) !== false) {
                                $updates['school_logo'] = 'uploads/' . $logoFile;
                            }
                        }
                    }
                }

                if (!empty($updates)) {
                    $setStmt = $dst->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v) ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value');
                    foreach ($updates as $k => $v) {
                        $setStmt->execute([':k' => $k, ':v' => $v]);
                    }
                    $schoolSynced = true;
                }
            }
        }

        // 4. Import Students (PDPA-safe: store SHA-256 hashes only, never plaintext CitizenId)
        $studentMap = [];
        if (stdb_table_exists($src, 'Students')) {
            $stuCols = stdb_get_columns($src, 'Students');
            $hasHashFull  = isset($stuCols['citizenhash']);
            $hasHashLast4 = isset($stuCols['citizenlast4hash']);

            $upsertStu = $dst->prepare('
                INSERT INTO students (student_id, citizen_hash, citizen_last4_hash, student_name, level, room, updated_at)
                VALUES (:id, :hf, :hl4, :name, :level, :room, :t)
                ON CONFLICT(student_id) DO UPDATE SET
                    citizen_hash = CASE WHEN excluded.citizen_hash != \'\' THEN excluded.citizen_hash ELSE students.citizen_hash END,
                    citizen_last4_hash = CASE WHEN excluded.citizen_last4_hash != \'\' THEN excluded.citizen_last4_hash ELSE students.citizen_last4_hash END,
                    student_name = excluded.student_name,
                    level = CASE WHEN excluded.level != \'\' THEN excluded.level ELSE students.level END,
                    room = CASE WHEN excluded.room != \'\' THEN excluded.room ELSE students.room END,
                    updated_at = excluded.updated_at
            ');

            foreach ($src->query('SELECT * FROM Students')->fetchAll() as $s) {
                $sid = trim((string)($s['StudentId'] ?? ''));
                if ($sid === '') {
                    continue;
                }
                $hFull  = $hasHashFull ? trim((string)($s['CitizenHash'] ?? '')) : '';
                $hLast4 = $hasHashLast4 ? trim((string)($s['CitizenLast4Hash'] ?? '')) : '';
                $name   = trim((string)($s['StudentName'] ?? ''));
                if ($name === '') {
                    $name = 'นักเรียน ' . $sid;
                }
                $level = trim((string)($s['Level'] ?? ''));
                $room  = trim((string)($s['Room'] ?? ''));

                $upsertStu->execute([
                    ':id'    => $sid,
                    ':hf'    => $hFull,
                    ':hl4'   => $hLast4,
                    ':name'  => $name,
                    ':level' => $level,
                    ':room'  => $room,
                    ':t'     => $now,
                ]);
                $studentMap[$sid] = ['level' => $level, 'room' => $room];
                $studentsCount++;
            }
        }

        // 5. Import ExamProjects (preserves all previous terms for historical lookup)
        $projectIdMap = [];
        $defaultPortalProjectId = 0;

        if (stdb_table_exists($src, 'ExamProjects')) {
            $projects = $src->query('SELECT ProjectId, ProjectName, AcademicYear, Semester FROM ExamProjects ORDER BY ProjectId ASC')->fetchAll();
            $upsertProj = $dst->prepare('
                INSERT INTO exam_projects (source_project_id, project_name, academic_year, semester, is_published, imported_at)
                VALUES (:src_id, :name, :year, :sem, :pub, :t)
                ON CONFLICT(project_name, academic_year, semester) DO UPDATE SET
                    source_project_id = excluded.source_project_id,
                    imported_at = excluded.imported_at
            ');
            $findProj = $dst->prepare('SELECT id FROM exam_projects WHERE project_name = :name AND academic_year = :year AND semester = :sem LIMIT 1');

            foreach ($projects as $p) {
                $srcPid = (int)$p['ProjectId'];
                $pName  = trim((string)$p['ProjectName']);
                $pYear  = trim((string)$p['AcademicYear']);
                $pSem   = trim((string)$p['Semester']);

                $upsertProj->execute([
                    ':src_id' => $srcPid,
                    ':name'   => $pName,
                    ':year'   => $pYear,
                    ':sem'    => $pSem,
                    ':pub'    => $publishImmediately ? 1 : 0,
                    ':t'      => $now,
                ]);

                $findProj->execute([':name' => $pName, ':year' => $pYear, ':sem' => $pSem]);
                $portalPid = (int)$findProj->fetchColumn();
                $projectIdMap[$srcPid] = $portalPid;
                $defaultPortalProjectId = $portalPid;
                $projectsCount++;
            }
        }

        if ($packageType === 'WEB_RESULT_ONLY' && $defaultPortalProjectId === 0 && $studentsCount === 0 && !$schoolSynced) {
            throw new RuntimeException('ไม่พบข้อมูลโรงเรียน รายชื่อนักเรียน หรือโครงการสอบในไฟล์ Web-Export .STDB');
        }

        // 6. Import ExamSubjects (only when package contains exam projects)
        $subjectMeta = [];
        if ($defaultPortalProjectId > 0 && stdb_table_exists($src, 'ExamSubjects')) {
            $upsertSubj = $dst->prepare('
                INSERT INTO exam_subjects (portal_project_id, subject_code, subject_name, class_level, teacher_name, total_questions)
                VALUES (:pid, :code, :name, :lvl, :teacher, :total)
                ON CONFLICT(portal_project_id, subject_code, class_level) DO UPDATE SET
                    subject_name = excluded.subject_name,
                    teacher_name = excluded.teacher_name,
                    total_questions = excluded.total_questions
            ');

            foreach ($src->query('SELECT * FROM ExamSubjects')->fetchAll() as $sub) {
                $srcPid = (int)($sub['ProjectId'] ?? 0);
                $portalPid = $projectIdMap[$srcPid] ?? $defaultPortalProjectId;
                $code   = trim((string)($sub['SubjectCode'] ?? ''));
                $name   = trim((string)($sub['SubjectName'] ?? $code));
                $lvl    = trim((string)($sub['ClassLevel'] ?? ''));
                $tName  = trim((string)($sub['TeacherName'] ?? ''));
                $totalQ = (int)($sub['TotalQuestions'] ?? 0);

                if ($code === '') {
                    continue;
                }

                $upsertSubj->execute([
                    ':pid'     => $portalPid,
                    ':code'    => $code,
                    ':name'    => $name,
                    ':lvl'     => $lvl,
                    ':teacher' => $tName,
                    ':total'   => $totalQ,
                ]);
                $subjectMeta[$portalPid . '|' . $code . '|' . $lvl] = $totalQ;
                $subjectMeta[$portalPid . '|' . $code] = $totalQ;
                $subjectsCount++;
            }
        }

        // 7. Import ExamResults (with historical level/room snapshot; only when package contains exam projects)
        if ($defaultPortalProjectId > 0 && stdb_table_exists($src, 'ExamResults')) {
            $upsertRes = $dst->prepare('
                INSERT INTO exam_results (portal_project_id, subject_code, student_id, student_level, student_room, score, total_questions, imported_at)
                VALUES (:pid, :code, :sid, :lvl, :room, :score, :total, :t)
                ON CONFLICT(portal_project_id, subject_code, student_id) DO UPDATE SET
                    student_level = CASE WHEN excluded.student_level != \'\' THEN excluded.student_level ELSE exam_results.student_level END,
                    student_room = CASE WHEN excluded.student_room != \'\' THEN excluded.student_room ELSE exam_results.student_room END,
                    score = excluded.score,
                    total_questions = CASE WHEN excluded.total_questions > 0 THEN excluded.total_questions ELSE exam_results.total_questions END,
                    imported_at = excluded.imported_at
            ');

            $lookupStu = $dst->prepare('SELECT level, room FROM students WHERE student_id = :id LIMIT 1');

            foreach ($src->query('SELECT * FROM ExamResults')->fetchAll() as $r) {
                $srcPid = (int)($r['ProjectId'] ?? 0);
                $portalPid = ($srcPid > 0 && isset($projectIdMap[$srcPid])) ? $projectIdMap[$srcPid] : $defaultPortalProjectId;
                $code  = trim((string)($r['SubjectCode'] ?? ''));
                $sid   = trim((string)($r['StudentId'] ?? ''));
                $score = (float)($r['Score'] ?? 0);

                if ($code === '' || $sid === '') {
                    continue;
                }

                $stuLevel = '';
                $stuRoom  = '';
                if (isset($studentMap[$sid])) {
                    $stuLevel = $studentMap[$sid]['level'];
                    $stuRoom  = $studentMap[$sid]['room'];
                } else {
                    $lookupStu->execute([':id' => $sid]);
                    $found = $lookupStu->fetch();
                    if ($found) {
                        $stuLevel = (string)$found['level'];
                        $stuRoom  = (string)$found['room'];
                    }
                }

                $totalQ = $subjectMeta[$portalPid . '|' . $code . '|' . $stuLevel]
                    ?? ($subjectMeta[$portalPid . '|' . $code] ?? 0);

                $upsertRes->execute([
                    ':pid'   => $portalPid,
                    ':code'  => $code,
                    ':sid'   => $sid,
                    ':lvl'   => $stuLevel,
                    ':room'  => $stuRoom,
                    ':score' => $score,
                    ':total' => $totalQ,
                    ':t'     => $now,
                ]);
                $resultsCount++;
            }
        }

        // 7.5 Optional sync of extended academic tables from Desktop v2.0+ Web-Export (.STDB FormatVersion 2)
        if (stdb_table_exists($src, 'PortalSettings')) {
            $keyMap = [
                'TimetableConfig' => 'timetable_config',
                'SignerName'      => 'report_signer_name',
                'SignerTitle'     => 'report_signer_title',
                'DirectorName'    => 'report_director_name',
                'DirectorTitle'   => 'report_director_title',
            ];
            $upSet = $dst->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v) ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value');
            foreach ($src->query('SELECT SettingKey, SettingValue FROM PortalSettings')->fetchAll() as $ps) {
                $sk = (string)($ps['SettingKey'] ?? '');
                $sv = trim((string)($ps['SettingValue'] ?? ''));
                if (isset($keyMap[$sk]) && $sv !== '') {
                    $upSet->execute([':k' => $keyMap[$sk], ':v' => $sv]);
                }
            }
        }

        if (stdb_table_exists($src, 'SubjectGroups')) {
            $upGrp = $dst->prepare('
                INSERT INTO subject_groups (group_code, group_name, sort_order, created_at)
                VALUES (:c, :n, :o, :t)
                ON CONFLICT(group_code) DO UPDATE SET group_name = excluded.group_name, sort_order = excluded.sort_order
            ');
            foreach ($src->query('SELECT * FROM SubjectGroups')->fetchAll() as $gr) {
                $gc = trim((string)($gr['GroupCode'] ?? ''));
                $gn = trim((string)($gr['GroupName'] ?? ''));
                if ($gc === '' || $gn === '') continue;
                $upGrp->execute([
                    ':c' => $gc,
                    ':n' => $gn,
                    ':o' => (int)($gr['SortOrder'] ?? 0),
                    ':t' => (string)($gr['CreatedAt'] ?? $now),
                ]);
            }
        }

        if (stdb_table_exists($src, 'CourseRegistrations')) {
            $grpCodeToId = [];
            foreach ($dst->query('SELECT id, group_code, group_name FROM subject_groups')->fetchAll() as $g) {
                $grpCodeToId[mb_strtolower(trim((string)$g['group_name']), 'UTF-8')] = (int)$g['id'];
            }
            $upCr = $dst->prepare('
                INSERT INTO course_registrations
                    (semester, academic_year, class_level, room, subject_code, subject_name, group_id, group_name, subject_type, credits, teacher_code, teacher_name, classroom, created_at)
                VALUES (:s, :y, :lv, :rm, :sc, :sn, :gid, :gn, :st, :cr, \'\', :tn, :cl, :dt)
                ON CONFLICT(semester, academic_year, class_level, room, subject_code) DO UPDATE SET
                    subject_name = excluded.subject_name,
                    group_id     = excluded.group_id,
                    group_name   = excluded.group_name,
                    subject_type = excluded.subject_type,
                    credits      = excluded.credits,
                    teacher_name = excluded.teacher_name,
                    classroom    = excluded.classroom
            ');
            foreach ($src->query('SELECT * FROM CourseRegistrations')->fetchAll() as $cr) {
                $gn  = trim((string)($cr['GroupName'] ?? ''));
                $gid = $gn !== '' ? ($grpCodeToId[mb_strtolower($gn, 'UTF-8')] ?? 0) : 0;
                $upCr->execute([
                    ':s'   => (string)($cr['Semester'] ?? '1'),
                    ':y'   => (string)($cr['AcademicYear'] ?? ''),
                    ':lv'  => (string)($cr['ClassLevel'] ?? ''),
                    ':rm'  => (string)($cr['Room'] ?? ''),
                    ':sc'  => (string)($cr['SubjectCode'] ?? ''),
                    ':sn'  => (string)($cr['SubjectName'] ?? ''),
                    ':gid' => $gid,
                    ':gn'  => $gn,
                    ':st'  => (string)($cr['SubjectType'] ?? 'พื้นฐาน'),
                    ':cr'  => (float)($cr['Credits'] ?? 1.0),
                    ':tn'  => (string)($cr['TeacherName'] ?? ''),
                    ':cl'  => (string)($cr['Classroom'] ?? ''),
                    ':dt'  => (string)($cr['CreatedAt'] ?? $now),
                ]);
            }
        }

        if (stdb_table_exists($src, 'Announcements')) {
            $chkAnn = $dst->prepare('SELECT id FROM announcements WHERE title = :t AND created_at = :dt LIMIT 1');
            $insAnn = $dst->prepare('
                INSERT INTO announcements (title, content, author_role, author_code, author_name, target_audience, target_level, target_room, is_pinned, is_active, created_at)
                VALUES (:t, :c, :ar, \'\', :an, :ta, :tl, :tr, :ip, :ia, :dt)
            ');
            foreach ($src->query('SELECT * FROM Announcements WHERE IsActive = 1')->fetchAll() as $a) {
                $aTitle = trim((string)($a['Title'] ?? ''));
                $aDate  = trim((string)($a['CreatedAt'] ?? $now));
                if ($aTitle === '') continue;
                $chkAnn->execute([':t' => $aTitle, ':dt' => $aDate]);
                if ($chkAnn->fetch()) continue;
                $insAnn->execute([
                    ':t'  => $aTitle,
                    ':c'  => (string)($a['Content'] ?? ''),
                    ':ar' => (string)($a['AuthorRole'] ?? 'admin'),
                    ':an' => (string)($a['AuthorName'] ?? 'ฝ่ายวิชาการ'),
                    ':ta' => (string)($a['TargetAudience'] ?? 'all'),
                    ':tl' => (string)($a['TargetLevel'] ?? ''),
                    ':tr' => (string)($a['TargetRoom'] ?? ''),
                    ':ip' => (int)($a['IsPinned'] ?? 0),
                    ':ia' => (int)($a['IsActive'] ?? 1),
                    ':dt' => $aDate,
                ]);
            }
        }

        if (stdb_table_exists($src, 'ClassTimetables')) {
            $upTt = $dst->prepare('
                INSERT INTO class_timetables (semester, academic_year, day_of_week, period_no, start_time, end_time, class_level, room, subject_code, subject_name, teacher_code, teacher_name, classroom, created_at)
                VALUES (:s, :y, :d, :p, :st, :et, :lv, :rm, :sc, :sn, \'\', :tn, :cr, :dt)
                ON CONFLICT(semester, academic_year, day_of_week, period_no, class_level, room) DO UPDATE SET
                    start_time = excluded.start_time, end_time = excluded.end_time,
                    subject_code = excluded.subject_code, subject_name = excluded.subject_name,
                    teacher_name = excluded.teacher_name, classroom = excluded.classroom
            ');
            foreach ($src->query('SELECT * FROM ClassTimetables')->fetchAll() as $tt) {
                $upTt->execute([
                    ':s'  => (string)($tt['Semester'] ?? '1'),
                    ':y'  => (string)($tt['AcademicYear'] ?? ''),
                    ':d'  => (int)($tt['DayOfWeek'] ?? 1),
                    ':p'  => (int)($tt['PeriodNo'] ?? 1),
                    ':st' => (string)($tt['StartTime'] ?? ''),
                    ':et' => (string)($tt['EndTime'] ?? ''),
                    ':lv' => (string)($tt['ClassLevel'] ?? ''),
                    ':rm' => (string)($tt['Room'] ?? ''),
                    ':sc' => (string)($tt['SubjectCode'] ?? ''),
                    ':sn' => (string)($tt['SubjectName'] ?? ''),
                    ':tn' => (string)($tt['TeacherName'] ?? ''),
                    ':cr' => (string)($tt['Classroom'] ?? ''),
                    ':dt' => (string)($tt['CreatedAt'] ?? $now),
                ]);
            }
        }

        if (stdb_table_exists($src, 'ExamSchedules') && $defaultPortalProjectId > 0) {
            $chkSc = $dst->prepare('SELECT id FROM exam_schedules WHERE portal_project_id = :pid AND exam_date = :ed AND start_time = :st AND class_level = :lv AND subject_name = :sn LIMIT 1');
            $insSc = $dst->prepare('
                INSERT INTO exam_schedules (portal_project_id, exam_date, start_time, end_time, class_level, subject_code, subject_name, exam_room, proctor_name, note, created_at)
                VALUES (:pid, :ed, :st, :et, :lv, :sc, :sn, :rm, :pr, :nt, :dt)
            ');
            foreach ($src->query('SELECT * FROM ExamSchedules')->fetchAll() as $sc) {
                $srcPid = (int)($sc['ProjectId'] ?? 0);
                $pid    = $projectIdMap[$srcPid] ?? $defaultPortalProjectId;
                $ed     = trim((string)($sc['ExamDate'] ?? ''));
                $sn     = trim((string)($sc['SubjectName'] ?? ''));
                if ($ed === '' || $sn === '') continue;
                $chkSc->execute([':pid' => $pid, ':ed' => $ed, ':st' => (string)($sc['StartTime'] ?? ''), ':lv' => (string)($sc['ClassLevel'] ?? ''), ':sn' => $sn]);
                if ($chkSc->fetch()) continue;
                $insSc->execute([
                    ':pid' => $pid,
                    ':ed'  => $ed,
                    ':st'  => (string)($sc['StartTime'] ?? '09:00'),
                    ':et'  => (string)($sc['EndTime'] ?? '10:00'),
                    ':lv'  => (string)($sc['ClassLevel'] ?? ''),
                    ':sc'  => (string)($sc['SubjectCode'] ?? ''),
                    ':sn'  => $sn,
                    ':rm'  => (string)($sc['ExamRoom'] ?? ''),
                    ':pr'  => (string)($sc['ProctorName'] ?? ''),
                    ':nt'  => (string)($sc['Note'] ?? ''),
                    ':dt'  => (string)($sc['CreatedAt'] ?? $now),
                ]);
            }
        }

        if (stdb_table_exists($src, 'AttendanceRecords')) {
            $defImpTerm = current_academic_term();
            $upAtt = $dst->prepare('
                INSERT INTO attendance_records (semester, academic_year, subject_code, class_level, room, attend_date, period_no, student_id, status, note, recorded_by, updated_at)
                VALUES (:sem, :yr, :sc, :lv, :rm, :dt, :p, :sid, :st, :nt, \'desktop\', :up)
                ON CONFLICT(subject_code, attend_date, period_no, student_id) DO UPDATE SET
                    status = excluded.status, note = excluded.note, updated_at = excluded.updated_at
            ');
            foreach ($src->query('SELECT * FROM AttendanceRecords')->fetchAll() as $ar) {
                $upAtt->execute([
                    ':sem' => (string)($ar['Semester'] ?? $defImpTerm['semester']),
                    ':yr'  => (string)($ar['AcademicYear'] ?? $defImpTerm['academic_year']),
                    ':sc'  => (string)($ar['SubjectCode'] ?? ''),
                    ':lv'  => (string)($ar['ClassLevel'] ?? ''),
                    ':rm'  => (string)($ar['Room'] ?? ''),
                    ':dt'  => (string)($ar['AttendDate'] ?? ''),
                    ':p'   => (int)($ar['PeriodNo'] ?? 1),
                    ':sid' => (string)($ar['StudentId'] ?? ''),
                    ':st'  => (string)($ar['Status'] ?? 'present'),
                    ':nt'  => (string)($ar['Note'] ?? ''),
                    ':up'  => (string)($ar['UpdatedAt'] ?? $now),
                ]);
            }
        }

        if (stdb_table_exists($src, 'GradeStructures')) {
            $gsMap = [];
            $upGs = $dst->prepare('
                INSERT INTO grade_structures (semester, academic_year, subject_code, subject_name, class_level, teacher_code, teacher_name, credits, w_collect1, w_midterm, w_collect2, w_final, label_c1, label_mid, label_c2, label_fin, is_published, updated_at)
                VALUES (:s, :y, :sc, :sn, :lv, \'\', :tn, :cr, :w1, :wm, :w2, :wf, :l1, :lm, :l2, :lf, :pub, :up)
                ON CONFLICT(semester, academic_year, subject_code, class_level) DO UPDATE SET
                    subject_name = excluded.subject_name, teacher_name = excluded.teacher_name,
                    credits = excluded.credits, w_collect1 = excluded.w_collect1, w_midterm = excluded.w_midterm,
                    w_collect2 = excluded.w_collect2, w_final = excluded.w_final,
                    is_published = excluded.is_published, updated_at = excluded.updated_at
            ');
            $findGs = $dst->prepare('SELECT id FROM grade_structures WHERE semester = :s AND academic_year = :y AND subject_code = :sc AND class_level = :lv LIMIT 1');
            foreach ($src->query('SELECT * FROM GradeStructures')->fetchAll() as $gs) {
                $sSem = (string)($gs['Semester'] ?? '1');
                $sYr  = (string)($gs['AcademicYear'] ?? '');
                $sSc  = (string)($gs['SubjectCode'] ?? '');
                $sLv  = (string)($gs['ClassLevel'] ?? '');
                $upGs->execute([
                    ':s'   => $sSem, ':y' => $sYr, ':sc' => $sSc, ':sn' => (string)($gs['SubjectName'] ?? ''),
                    ':lv'  => $sLv, ':tn' => (string)($gs['TeacherName'] ?? ''), ':cr' => (float)($gs['Credits'] ?? 1.0),
                    ':w1'  => (float)($gs['WCollect1'] ?? 20), ':wm' => (float)($gs['WMidterm'] ?? 20),
                    ':w2'  => (float)($gs['WCollect2'] ?? 30), ':wf' => (float)($gs['WFinal'] ?? 30),
                    ':l1'  => (string)($gs['LabelC1'] ?? 'เก็บก่อนกลางภาค'), ':lm' => (string)($gs['LabelMid'] ?? 'สอบกลางภาค'),
                    ':l2'  => (string)($gs['LabelC2'] ?? 'เก็บหลังกลางภาค'), ':lf' => (string)($gs['LabelFin'] ?? 'สอบปลายภาค'),
                    ':pub' => (int)($gs['IsPublished'] ?? 1), ':up' => (string)($gs['UpdatedAt'] ?? $now),
                ]);
                $findGs->execute([':s' => $sSem, ':y' => $sYr, ':sc' => $sSc, ':lv' => $sLv]);
                $gsMap[(int)$gs['Id']] = (int)$findGs->fetchColumn();
            }

            if (!empty($gsMap) && stdb_table_exists($src, 'GradeRecords')) {
                $upGr = $dst->prepare('
                    INSERT INTO grade_records (structure_id, student_id, s_collect1, s_midterm, s_collect2, s_final, total_score, grade_code, special_status, note, updated_at)
                    VALUES (:stid, :sid, :c1, :m, :c2, :f, :tot, :g, :sp, :nt, :up)
                    ON CONFLICT(structure_id, student_id) DO UPDATE SET
                        s_collect1 = excluded.s_collect1, s_midterm = excluded.s_midterm,
                        s_collect2 = excluded.s_collect2, s_final = excluded.s_final,
                        total_score = excluded.total_score, grade_code = excluded.grade_code,
                        special_status = excluded.special_status, note = excluded.note, updated_at = excluded.updated_at
                ');
                foreach ($src->query('SELECT * FROM GradeRecords')->fetchAll() as $gr) {
                    $srcSid = (int)($gr['StructureId'] ?? 0);
                    if (!isset($gsMap[$srcSid])) continue;
                    $upGr->execute([
                        ':stid' => $gsMap[$srcSid],
                        ':sid'  => (string)($gr['StudentId'] ?? ''),
                        ':c1'   => (float)($gr['SCollect1'] ?? 0),
                        ':m'    => (float)($gr['SMidterm'] ?? 0),
                        ':c2'   => (float)($gr['SCollect2'] ?? 0),
                        ':f'    => (float)($gr['SFinal'] ?? 0),
                        ':tot'  => (float)($gr['TotalScore'] ?? 0),
                        ':g'    => (string)($gr['GradeCode'] ?? '0'),
                        ':sp'   => (string)($gr['SpecialStatus'] ?? ''),
                        ':nt'   => (string)($gr['Note'] ?? ''),
                        ':up'   => (string)($gr['UpdatedAt'] ?? $now),
                    ]);
                }
            }
        }

        // 8. Record import log
        $logStmt = $dst->prepare('
            INSERT INTO import_logs (file_name, imported_by, projects_count, subjects_count, students_count, results_count, imported_at)
            VALUES (:fn, :by, :pc, :sc, :stc, :rc, :t)
        ');
        $logStmt->execute([
            ':fn'  => $originalFileName,
            ':by'  => $importedBy,
            ':pc'  => $projectsCount,
            ':sc'  => $subjectsCount,
            ':stc' => $studentsCount,
            ':rc'  => $resultsCount,
            ':t'   => $now,
        ]);

        $dst->commit();
        get_settings(true);

        return [
            'ok'             => true,
            'package_type'   => $packageType,
            'projects_count' => $projectsCount,
            'subjects_count' => $subjectsCount,
            'students_count' => $studentsCount,
            'results_count'  => $resultsCount,
            'school_synced'  => $schoolSynced,
        ];
    } catch (Throwable $ex) {
        $dst->rollBack();
        return ['ok' => false, 'error' => 'เกิดข้อผิดพลาดระหว่างนำเข้าข้อมูล: ' . $ex->getMessage()];
    }
}
