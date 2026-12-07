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
