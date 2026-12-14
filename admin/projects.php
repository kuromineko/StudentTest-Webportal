<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/spreadsheet.php';
require_admin('../');

$pdo = db();
$now = date('Y-m-d H:i:s');
$classLevels = standard_class_levels();

// ===================== 0. ส่งออกสรุปผลคะแนนทั้งโครงการเป็น Excel (.xlsx) แยกชีทรายวิชา =====================
if (isset($_GET['export_excel']) && (int)$_GET['export_excel'] > 0) {
    $expPid = (int)$_GET['export_excel'];
    $pStmt = $pdo->prepare('SELECT * FROM exam_projects WHERE id = :id LIMIT 1');
    $pStmt->execute([':id' => $expPid]);
    $expProj = $pStmt->fetch();
    if ($expProj) {
        $subStmt = $pdo->prepare('SELECT * FROM exam_subjects WHERE portal_project_id = :pid ORDER BY class_level ASC, subject_code ASC');
        $subStmt->execute([':pid' => $expPid]);
        $expSubs = $subStmt->fetchAll();

        $resStmt = $pdo->prepare("
            SELECT er.student_id,
                   COALESCE(st.student_name, er.student_id) AS student_name,
                   COALESCE(NULLIF(er.student_level, ''), st.level, '') AS student_level,
                   COALESCE(NULLIF(er.student_room, ''), st.room, '') AS student_room,
                   er.subject_code,
                   er.score,
                   er.total_questions
            FROM exam_results er
            LEFT JOIN students st ON st.student_id = er.student_id
            WHERE er.portal_project_id = :pid
            ORDER BY student_level, CAST(student_room AS INTEGER), student_room, er.student_id
        ");
        $resStmt->execute([':pid' => $expPid]);
        $allRes = $resStmt->fetchAll();

        // สร้างแผนที่คะแนนตามนักเรียนและรายวิชา
        $stuMeta  = [];
        $stuScore = [];
        $subMap   = [];
        foreach ($expSubs as $es) {
            $subMap[(string)$es['subject_code']] = $es;
        }
        foreach ($allRes as $r) {
            $sid  = (string)$r['student_id'];
            $code = (string)$r['subject_code'];
            if (!isset($stuMeta[$sid])) {
                $stuMeta[$sid] = [
                    'name'  => (string)$r['student_name'],
                    'level' => (string)$r['student_level'],
                    'room'  => (string)$r['student_room'],
                ];
            }
            $stuScore[$sid][$code] = (float)$r['score'];
            if (!isset($subMap[$code])) {
                $subMap[$code] = [
                    'subject_code'    => $code,
                    'subject_name'    => $code,
                    'class_level'     => (string)$r['student_level'],
                    'total_questions' => (int)$r['total_questions'],
                ];
            }
        }

        // ชีตที่ 1: ภาพรวมทุกวิชา
        $subCodes = array_keys($subMap);
        $ovHeaders = ['รหัสนักเรียน', 'ชื่อ - นามสกุล', 'ชั้น/ห้อง'];
        $ovWidths  = [16, 30, 12];
        foreach ($subCodes as $sc) {
            $maxQ = (int)($subMap[$sc]['total_questions'] ?? 0);
            $ovHeaders[] = $sc . ($maxQ > 0 ? " ({$maxQ})" : '');
            $ovWidths[]  = 14;
        }
        $ovHeaders = array_merge($ovHeaders, ['คะแนนรวม', 'คะแนนเต็ม', 'ร้อยละ', 'ผลประเมิน']);
        $ovWidths  = array_merge($ovWidths, [12, 12, 12, 14]);

        $ovRows = [];
        foreach ($stuMeta as $sid => $sm) {
            $row = [$sid, $sm['name'], $sm['level'] . ($sm['room'] !== '' ? '/' . $sm['room'] : '')];
            $sumS = 0.0;
            $sumM = 0;
            foreach ($subCodes as $sc) {
                if (isset($stuScore[$sid][$sc])) {
                    $val = $stuScore[$sid][$sc];
                    $row[] = format_score_num($val);
                    $sumS += $val;
                    $sumM += max(0, (int)($subMap[$sc]['total_questions'] ?? 0));
                } else {
                    $row[] = '-';
                }
            }
            $pct = $sumM > 0 ? round(($sumS / $sumM) * 100, 1) : 0.0;
            $row[] = format_score_num($sumS);
            $row[] = (string)$sumM;
            $row[] = number_format($pct, 1) . '%';
            $row[] = score_evaluation($pct)['label'];
            $ovRows[] = $row;
        }

        $sheets = [[
            'name'    => 'สรุปภาพรวมทุกวิชา',
            'headers' => $ovHeaders,
            'rows'    => $ovRows,
            'widths'  => $ovWidths,
        ]];

        // ชีตที่ 2..N: แยกรายวิชา
        foreach ($subMap as $code => $es) {
            $maxQ = max(1, (int)($es['total_questions'] ?? 0) ?: 1);
            $sRows = [];
            $seq = 1;
            foreach ($stuMeta as $sid => $sm) {
                if (!isset($stuScore[$sid][$code])) continue;
                $sc = $stuScore[$sid][$code];
                $pct = round(($sc / $maxQ) * 100, 1);
                $sRows[] = [
                    (string)$seq++,
                    $sid,
                    $sm['name'],
                    $sm['level'] . ($sm['room'] !== '' ? '/' . $sm['room'] : ''),
                    format_score_num($sc),
                    (string)$maxQ,
                    number_format($pct, 1) . '%',
                    score_evaluation($pct)['label'],
                ];
            }
            $sheets[] = [
                'name'    => $code . '_' . ($es['class_level'] ?? ''),
                'headers' => ['ที่', 'รหัสนักเรียน', 'ชื่อ - นามสกุล', 'ชั้น/ห้อง', 'คะแนนที่ได้', 'เต็ม', 'ร้อยละ', 'ผลประเมิน'],
                'rows'    => $sRows,
                'widths'  => [8, 16, 30, 12, 13, 10, 12, 14],
            ];
        }

        $safeProj = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string)$expProj['academic_year'] . '_' . (string)$expProj['semester']);
        StSpreadsheet::downloadXlsx('exam_summary_' . $safeProj . '_' . date('Ymd') . '.xlsx', $sheets);
    }
}

// ===================== 1. จัดการคำขอ POST =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('projects.php');
    }

    $action = (string)($_POST['action'] ?? '');
    $pid    = (int)($_POST['project_id'] ?? 0);

    try {
        if ($action === 'create_project') {
            $pName = trim((string)($_POST['project_name'] ?? ''));
            $pYear = trim((string)($_POST['academic_year'] ?? ''));
            $pSem  = trim((string)($_POST['semester'] ?? ''));
            $isPub = !empty($_POST['is_published']) ? 1 : 0;

            if ($pName === '' || $pYear === '' || $pSem === '') {
                set_flash('error', 'กรุณากรอกชื่อโครงการสอบ ภาคเรียน และปีการศึกษาให้ครบถ้วน');
                redirect('projects.php');
            }

            $stmt = $pdo->prepare("
                INSERT INTO exam_projects (source_project_id, project_name, academic_year, semester, is_published, project_scope, imported_at)
                VALUES (0, :name, :year, :sem, :pub, 'central', :t)
                ON CONFLICT(project_name, academic_year, semester) DO UPDATE SET
                    is_published  = excluded.is_published,
                    project_scope = 'central',
                    imported_at   = excluded.imported_at
            ");
            $stmt->execute([':name' => $pName, ':year' => $pYear, ':sem' => $pSem, ':pub' => $isPub, ':t' => $now]);

            $find = $pdo->prepare('SELECT id FROM exam_projects WHERE project_name = :name AND academic_year = :year AND semester = :sem LIMIT 1');
            $find->execute([':name' => $pName, ':year' => $pYear, ':sem' => $pSem]);
            $newPid = (int)$find->fetchColumn();

            set_flash('success', "สร้างโครงการสอบ \"{$pName} ({$pSem}/{$pYear})\" เรียบร้อยแล้ว ครูผู้สอนสามารถเลือกโครงการนี้เพื่อกำหนดจำนวนข้อสอบและกดส่งข้อสอบเข้ามาได้ทันที");
            redirect('projects.php?manage=' . $newPid . '#subjectManager');
        } elseif ($action === 'approve_exam_subject' && $pid > 0) {
            $esId    = (int)($_POST['exam_subject_id'] ?? 0);
            $revNote = trim((string)($_POST['review_note'] ?? ''));
            if ($esId > 0) {
                $pdo->prepare("
                    UPDATE exam_subjects
                    SET submission_status = 'approved',
                        reviewed_at       = :t,
                        review_note       = :note
                    WHERE id = :id AND portal_project_id = :pid
                ")->execute([':t' => $now, ':note' => $revNote, ':id' => $esId, ':pid' => $pid]);
                set_flash('success', 'อนุมัติรับข้อสอบเรียบร้อยแล้ว พร้อมจัดพิมพ์ข้อสอบและกระดาษคำตอบ OMR');
            }
            redirect('projects.php?manage=' . $pid . '#subjectManager');
        } elseif ($action === 'approve_all_submitted' && $pid > 0) {
            $stmt = $pdo->prepare("
                UPDATE exam_subjects
                SET submission_status = 'approved',
                    reviewed_at       = :t
                WHERE portal_project_id = :pid AND submission_status = 'submitted'
            ");
            $stmt->execute([':t' => $now, ':pid' => $pid]);
            $cnt = $stmt->rowCount();
            set_flash('success', "อนุมัติรับข้อสอบที่ครูส่งเข้ามาทั้งหมดเรียบร้อยแล้ว ({$cnt} รายวิชา)");
            redirect('projects.php?manage=' . $pid . '#subjectManager');
        } elseif ($action === 'request_revision' && $pid > 0) {
            $esId    = (int)($_POST['exam_subject_id'] ?? 0);
            $revNote = trim((string)($_POST['review_note'] ?? ''));
            if ($revNote === '') {
                $revNote = 'กรุณาตรวจสอบและแก้ไขข้อสอบแล้วส่งกลับมาใหม่อีกครั้ง';
            }
            if ($esId > 0) {
                $pdo->prepare("
                    UPDATE exam_subjects
                    SET submission_status = 'revision',
                        reviewed_at       = :t,
                        review_note       = :note
                    WHERE id = :id AND portal_project_id = :pid
                ")->execute([':t' => $now, ':note' => $revNote, ':id' => $esId, ':pid' => $pid]);
                set_flash('warning', 'ส่งข้อสอบกลับให้ครูผู้สอนแก้ไขพร้อมหมายเหตุเรียบร้อยแล้ว');
            }
            redirect('projects.php?manage=' . $pid . '#subjectManager');
        } elseif ($action === 'save_exam_subject' && $pid > 0) {
            $sCode  = trim((string)($_POST['subject_code'] ?? ''));
            $sName  = trim((string)($_POST['subject_name'] ?? ''));
            $cLevel = trim((string)($_POST['class_level'] ?? ''));
            $tCode  = trim((string)($_POST['teacher_code'] ?? ''));
            $tName  = trim((string)($_POST['teacher_name_custom'] ?? ''));
            $totalQ = max(1, (int)($_POST['total_questions'] ?? 40));

            if ($sCode === '' || $cLevel === '') {
                set_flash('error', 'กรุณาระบุรหัสวิชาและระดับชั้นที่จัดสอบให้ครบถ้วน');
                redirect('projects.php?manage=' . $pid . '#subjectManager');
            }

            // ดึงชื่อวิชาจากคลังรายวิชาหากไม่ได้พิมพ์เอง
            if ($sName === '') {
                $lookupS = $pdo->prepare('SELECT subject_name FROM subjects WHERE subject_code = :c LIMIT 1');
                $lookupS->execute([':c' => $sCode]);
                $foundName = $lookupS->fetchColumn();
                $sName = $foundName ? (string)$foundName : $sCode;
            }

            // ดึงชื่อครูจากตาราง teachers หากเลือกจากรหัสครู
            if ($tCode !== '') {
                $lookupT = $pdo->prepare('SELECT first_name, last_name FROM teachers WHERE teacher_code = :c LIMIT 1');
                $lookupT->execute([':c' => $tCode]);
                $tRow = $lookupT->fetch();
                if ($tRow) {
                    $tName = trim((string)$tRow['first_name'] . ' ' . (string)$tRow['last_name']);
                }
            }

            $stmt = $pdo->prepare('
                INSERT INTO exam_subjects (portal_project_id, subject_code, subject_name, class_level, teacher_code, teacher_name, total_questions, submission_status, created_by_role)
                VALUES (:pid, :code, :name, :lvl, :tcode, :tname, :total, \'approved\', \'admin\')
                ON CONFLICT(portal_project_id, subject_code, class_level) DO UPDATE SET
                    subject_name    = excluded.subject_name,
                    teacher_code    = excluded.teacher_code,
                    teacher_name    = excluded.teacher_name,
                    total_questions = excluded.total_questions
            ');
            $stmt->execute([
                ':pid'   => $pid,
                ':code'  => $sCode,
                ':name'  => $sName,
                ':lvl'   => $cLevel,
                ':tcode' => $tCode,
                ':tname' => $tName,
                ':total' => $totalQ,
            ]);

            // เพิ่มลงคลังรายวิชา subjects อัตโนมัติหากยังไม่มี
            $pdo->prepare('INSERT OR IGNORE INTO subjects (subject_code, subject_name, class_level, created_at) VALUES (:c, :n, :l, :t)')
                ->execute([':c' => $sCode, ':n' => $sName, ':l' => $cLevel, ':t' => $now]);

            set_flash('success', "บันทึกรายวิชาสอบ {$sCode} ({$cLevel}) และมอบหมายให้ {$tName} เรียบร้อยแล้ว");
            redirect('projects.php?manage=' . $pid . '#subjectManager');
        } elseif ($action === 'import_from_registrations' && $pid > 0) {
            $pRowStmt = $pdo->prepare('SELECT semester, academic_year FROM exam_projects WHERE id = :id LIMIT 1');
            $pRowStmt->execute([':id' => $pid]);
            $pRow = $pRowStmt->fetch();
            if ($pRow) {
                $rStmt = $pdo->prepare('
                    SELECT class_level, subject_code, MAX(subject_name) AS subject_name,
                           MAX(teacher_code) AS teacher_code, MAX(teacher_name) AS teacher_name
                    FROM course_registrations
                    WHERE semester = :s AND academic_year = :y
                    GROUP BY class_level, subject_code
                    ORDER BY class_level ASC, subject_code ASC
                ');
                $rStmt->execute([':s' => (string)$pRow['semester'], ':y' => (string)$pRow['academic_year']]);
                $regSubs = $rStmt->fetchAll();

                if (empty($regSubs)) {
                    set_flash('warning', "ยังไม่มีรายวิชาที่ลงทะเบียนเรียนในภาคเรียน {$pRow['semester']}/{$pRow['academic_year']} กรุณาไปที่เมนู ลงทะเบียนเรียนรายห้อง ก่อน");
                } else {
                    $insEs = $pdo->prepare('
                        INSERT INTO exam_subjects (portal_project_id, subject_code, subject_name, class_level, teacher_code, teacher_name, total_questions)
                        VALUES (:pid, :code, :name, :lvl, :tcode, :tname, 20)
                        ON CONFLICT(portal_project_id, subject_code, class_level) DO UPDATE SET
                            subject_name = excluded.subject_name,
                            teacher_code = CASE WHEN excluded.teacher_code != \'\' THEN excluded.teacher_code ELSE exam_subjects.teacher_code END,
                            teacher_name = CASE WHEN excluded.teacher_name != \'\' THEN excluded.teacher_name ELSE exam_subjects.teacher_name END
                    ');
                    $pdo->beginTransaction();
                    foreach ($regSubs as $rs) {
                        $insEs->execute([
                            ':pid'   => $pid,
                            ':code'  => (string)$rs['subject_code'],
                            ':name'  => (string)$rs['subject_name'],
                            ':lvl'   => (string)$rs['class_level'],
                            ':tcode' => (string)$rs['teacher_code'],
                            ':tname' => (string)$rs['teacher_name'],
                        ]);
                    }
                    $pdo->commit();
                    set_flash('success', 'ดึงรายวิชาและครูผู้สอนจากทะเบียนลงทะเบียนเรียนเข้าโครงการสอบสำเร็จ ' . count($regSubs) . ' รายวิชา');
                }
            }
            redirect('projects.php?manage=' . $pid . '#subjectManager');
        } elseif ($action === 'delete_exam_subject' && $pid > 0) {
            $esId = (int)($_POST['exam_subject_id'] ?? 0);
            if ($esId > 0) {
                $pdo->prepare('DELETE FROM exam_subjects WHERE id = :id AND portal_project_id = :pid')->execute([':id' => $esId, ':pid' => $pid]);
                set_flash('success', 'ลบรายวิชาออกจากโครงการสอบเรียบร้อยแล้ว');
            }
            redirect('projects.php?manage=' . $pid . '#subjectManager');
        } elseif ($action === 'toggle_publish' && $pid > 0) {
            $stmt = $pdo->prepare('UPDATE exam_projects SET is_published = CASE WHEN is_published = 1 THEN 0 ELSE 1 END WHERE id = :id');
            $stmt->execute([':id' => $pid]);
            set_flash('success', 'อัปเดตสถานะการประกาศผลสอบเรียบร้อยแล้ว');
        } elseif ($action === 'delete_project' && $pid > 0) {
            $stmt = $pdo->prepare('DELETE FROM exam_projects WHERE id = :id');
            $stmt->execute([':id' => $pid]);
            set_flash('success', 'ลบโครงการสอบและผลคะแนนของโครงการดังกล่าวเรียบร้อยแล้ว');
        }
    } catch (Throwable $ex) {
        set_flash('error', 'เกิดข้อผิดพลาด: ' . $ex->getMessage());
    }

    redirect('projects.php');
}

// ===================== 2. โหลดรายการโครงการสอบกลางของฝ่ายวิชาการทั้งหมด (แยกขาดจากข้อสอบย่อยของครู) =====================
$projects = $pdo->query("
    SELECT ep.*,
           (SELECT COUNT(*) FROM exam_subjects es WHERE es.portal_project_id = ep.id) AS subj_count,
           (SELECT COUNT(*) FROM exam_subjects es WHERE es.portal_project_id = ep.id AND es.submission_status = 'submitted') AS pending_review_count,
           (SELECT COUNT(*) FROM exam_subjects es WHERE es.portal_project_id = ep.id AND es.submission_status = 'approved') AS approved_count,
           (SELECT COUNT(*) FROM exam_results er WHERE er.portal_project_id = ep.id) AS res_count,
           (SELECT COUNT(DISTINCT er.student_id) FROM exam_results er WHERE er.portal_project_id = ep.id) AS stu_count
    FROM exam_projects ep
    WHERE COALESCE(ep.project_scope, 'central') = 'central'
    ORDER BY ep.academic_year DESC, ep.semester DESC, ep.id DESC
")->fetchAll();

// โหลดคลังรายวิชาและครูผู้สอนสำหรับฟอร์มกรณีพิเศษ
$masterSubjects = $pdo->query('SELECT subject_code, subject_name, class_level FROM subjects ORDER BY class_level, subject_code')->fetchAll();
$masterTeachers = $pdo->query('SELECT teacher_code, first_name, last_name, is_active FROM teachers ORDER BY teacher_code')->fetchAll();

// โหมดตรวจรับข้อสอบ & จัดการรายวิชา (?manage=ID)
$manageProjectId  = isset($_GET['manage']) ? (int)$_GET['manage'] : 0;
$manageProject    = null;
$manageSubjects   = [];
$missingRegSubs   = [];
$reviewCounts     = ['submitted' => 0, 'approved' => 0, 'revision' => 0, 'draft' => 0];
if ($manageProjectId > 0) {
    foreach ($projects as $p) {
        if ((int)$p['id'] === $manageProjectId) {
            $manageProject = $p;
            break;
        }
    }
    if ($manageProject) {
        $msStmt = $pdo->prepare("
            SELECT es.*,
                   (SELECT COUNT(*) FROM questions q WHERE q.subject_code = es.subject_code) AS bank_questions,
                   (SELECT COUNT(*) FROM answer_keys ak
                    WHERE ak.portal_project_id = es.portal_project_id
                      AND ak.subject_code = es.subject_code
                      AND ak.class_level = es.class_level) AS key_sets_count,
                   (
                       SELECT COUNT(*) FROM exam_results er
                       WHERE er.portal_project_id = es.portal_project_id
                         AND er.subject_code = es.subject_code
                         AND (es.class_level = '' OR er.student_level = es.class_level)
                   ) AS graded_count,
                   (
                       SELECT COUNT(*) FROM students st
                       WHERE es.class_level = '' OR st.level = es.class_level
                   ) AS target_students
            FROM exam_subjects es
            WHERE es.portal_project_id = :pid
            ORDER BY CASE es.submission_status
                        WHEN 'submitted' THEN 1
                        WHEN 'revision'  THEN 2
                        WHEN 'approved'  THEN 3
                        ELSE 4
                     END ASC,
                     es.submitted_at DESC,
                     es.class_level ASC,
                     es.subject_code ASC
        ");
        $msStmt->execute([':pid' => $manageProjectId]);
        $manageSubjects = $msStmt->fetchAll();

        $existingEsKeys = [];
        foreach ($manageSubjects as $ms) {
            $st = strtolower((string)($ms['submission_status'] ?? 'draft'));
            if (isset($reviewCounts[$st])) {
                $reviewCounts[$st]++;
            } else {
                $reviewCounts['draft']++;
            }
            $existingEsKeys[strtolower((string)$ms['class_level'] . '|' . (string)$ms['subject_code'])] = true;
        }

        // เทียบกับทะเบียนลงทะเบียนเรียนของภาคเรียนเดียวกัน เพื่อดูว่าครูท่านใดยังไม่ส่งข้อสอบ
        $regMissStmt = $pdo->prepare("
            SELECT cr.class_level, cr.subject_code, MAX(cr.subject_name) AS subject_name,
                   MAX(COALESCE(NULLIF(cr.group_name,''), sg.group_name, 'ไม่ระบุกลุ่มสาระ')) AS group_name,
                   MAX(cr.teacher_code) AS teacher_code, MAX(cr.teacher_name) AS teacher_name,
                   GROUP_CONCAT(DISTINCT cr.room) AS rooms_csv
            FROM course_registrations cr
            LEFT JOIN subject_groups sg ON sg.id = cr.group_id
            WHERE cr.semester = :s AND cr.academic_year = :y
            GROUP BY cr.class_level, cr.subject_code
            ORDER BY cr.class_level ASC, cr.subject_code ASC
        ");
        $regMissStmt->execute([
            ':s' => (string)$manageProject['semester'],
            ':y' => (string)$manageProject['academic_year'],
        ]);
        foreach ($regMissStmt->fetchAll() as $rm) {
            $mk = strtolower((string)$rm['class_level'] . '|' . (string)$rm['subject_code']);
            if (!isset($existingEsKeys[$mk])) {
                $missingRegSubs[] = $rm;
            }
        }
    }
}

// โหมดตรวจสอบคะแนนรายบุคคล (?inspect=ID)
$inspectProjectId = isset($_GET['inspect']) ? (int)$_GET['inspect'] : 0;
$searchQuery      = trim((string)($_GET['q'] ?? ''));
$inspectProject   = null;
$inspectScores    = [];

if ($inspectProjectId > 0) {
    foreach ($projects as $p) {
        if ((int)$p['id'] === $inspectProjectId) {
            $inspectProject = $p;
            break;
        }
    }
    if ($inspectProject) {
        $sql = "
            SELECT er.student_id,
                   COALESCE(s.student_name, '-') AS student_name,
                   er.student_level,
                   er.student_room,
                   er.subject_code,
                   COALESCE(es.subject_name, er.subject_code) AS subject_name,
                   er.score,
                   COALESCE(NULLIF(es.total_questions, 0), NULLIF(er.total_questions, 0), 0) AS max_score
            FROM exam_results er
            LEFT JOIN students s ON s.student_id = er.student_id
            LEFT JOIN exam_subjects es
                ON es.portal_project_id = er.portal_project_id
               AND es.subject_code = er.subject_code
               AND (es.class_level = er.student_level OR es.class_level = '')
            WHERE er.portal_project_id = :pid
        ";
        $params = [':pid' => $inspectProjectId];
        if ($searchQuery !== '') {
            $sql .= " AND (er.student_id LIKE :q OR s.student_name LIKE :q OR er.subject_code LIKE :q OR es.subject_name LIKE :q OR er.student_level LIKE :q)";
            $params[':q'] = '%' . $searchQuery . '%';
        }
        $sql .= " GROUP BY er.id ORDER BY er.student_level, er.student_room, er.student_id, er.subject_code LIMIT 200";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $inspectScores = $stmt->fetchAll();
    }
}

$defaultThaiYear = (string)((int)date('Y') + 543);

render_admin_layout_start('โครงการสอบ & กล่องรับข้อสอบจากครูผู้สอน', 'projects');
?>

<!-- ส่วนที่ 1: สร้างโครงการสอบใหม่บนเว็บโดยตรง -->
<div class="card" style="margin-bottom:22px;">
    <div class="card-header">
        <h2><?= svg_icon('plus', 19) ?> สร้างโครงการสอบใหม่</h2>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="master_data.php" class="btn btn-secondary btn-sm"><?= svg_icon('users', 14) ?> จัดการวิชา/ครู/นร.</a>
            <a href="import.php" class="btn btn-secondary btn-sm"><?= svg_icon('upload', 14) ?> นำเข้า .STDB (Desktop)</a>
        </div>
    </div>
    <div class="card-body">
        <form method="post" action="projects.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_project">

            <div style="display:grid; grid-template-columns:2fr 1fr 1fr auto; gap:12px; align-items:end;">
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">ชื่อโครงการสอบ *</label>
                    <input type="text" name="project_name" class="form-control" required placeholder="เช่น สอบกลางภาค, สอบปลายภาค, สอบ Pre-Test">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">ภาคเรียน *</label>
                    <select name="semester" class="form-control" required>
                        <option value="1">ภาคเรียนที่ 1</option>
                        <option value="2">ภาคเรียนที่ 2</option>
                        <option value="ฤดูร้อน">ภาคฤดูร้อน</option>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">ปีการศึกษา (พ.ศ.) *</label>
                    <input type="text" name="academic_year" class="form-control" required value="<?= e($defaultThaiYear) ?>" maxlength="4">
                </div>
                <div>
                    <button type="submit" class="btn btn-primary" style="height:42px; white-space:nowrap;">
                        <?= svg_icon('plus', 16) ?> สร้างโครงการสอบ
                    </button>
                </div>
            </div>
            <label class="checkbox-row" style="margin-top:10px; margin-bottom:0;">
                <input type="checkbox" name="is_published" value="1">
                <span>เปิดประกาศผลสอบให้นักเรียนดูทันที (แนะนำให้เว้นไว้เป็น "ฉบับร่าง" ก่อน แล้วค่อยกดประกาศผลหลังครูตรวจคะแนนครบ)</span>
            </label>
        </form>
    </div>
</div>

<!-- ส่วนที่ 2: ตารางโครงการสอบทั้งหมด -->
<div class="card" style="margin-bottom:22px;">
    <div class="card-header">
        <h2><?= svg_icon('clipboard', 19) ?> รายการโครงการสอบทั้งหมด (<?= count($projects) ?> โครงการ)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ภาคเรียน / ปีการศึกษา</th>
                    <th>ชื่อโครงการสอบ</th>
                    <th class="text-center">ข้อสอบที่ครูส่ง / อนุมัติ</th>
                    <th class="text-center">นักเรียนที่สอบ</th>
                    <th class="text-center">ผลคะแนน</th>
                    <th class="text-center">สถานะประกาศผล</th>
                    <th class="text-center">จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($projects)): ?>
                    <tr>
                        <td colspan="7" class="text-center" style="padding:32px; color:var(--text-muted);">
                            ยังไม่มีโครงการสอบในระบบ กดสร้างโครงการสอบด้านบนหรือนำเข้าไฟล์ .STDB ได้ทันที
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($projects as $p): ?>
                        <?php
                        $isPub      = ((int)$p['is_published'] === 1);
                        $pendRev    = (int)($p['pending_review_count'] ?? 0);
                        $appRev     = (int)($p['approved_count'] ?? 0);
                        ?>
                        <tr>
                            <td><strong><?= e($p['semester']) ?>/<?= e($p['academic_year']) ?></strong></td>
                            <td>
                                <strong><?= e($p['project_name']) ?></strong>
                                <div style="font-size:12px; color:var(--text-muted);">อัปเดต: <?= e(format_thai_datetime($p['imported_at'])) ?></div>
                            </td>
                            <td class="text-center">
                                <strong><?= number_format((int)$p['subj_count']) ?></strong> วิชา
                                <?php if ($pendRev > 0): ?>
                                    <div><span class="badge badge-fair" style="margin-top:3px;">รอตรวจรับ <?= $pendRev ?></span></div>
                                <?php elseif ($appRev > 0): ?>
                                    <div style="font-size:11.5px; color:var(--success);">อนุมัติแล้ว <?= $appRev ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center"><?= number_format((int)$p['stu_count']) ?> คน</td>
                            <td class="text-center"><strong><?= number_format((int)$p['res_count']) ?></strong></td>
                            <td class="text-center">
                                <span class="badge <?= $isPub ? 'badge-published' : 'badge-draft' ?>">
                                    <?= $isPub ? 'ประกาศผลแล้ว' : 'ซ่อน (ฉบับร่าง)' ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:center;">
                                    <a href="projects.php?manage=<?= (int)$p['id'] ?>#subjectManager" class="btn <?= $pendRev > 0 ? 'btn-success' : 'btn-primary' ?> btn-sm">
                                        <?= svg_icon('clipboard', 14) ?> ตรวจรับข้อสอบ<?= $pendRev > 0 ? ' (' . $pendRev . ')' : '' ?>
                                    </a>
                                    <a href="projects.php?inspect=<?= (int)$p['id'] ?>#scoreInspector" class="btn btn-secondary btn-sm">
                                        <?= svg_icon('eye', 14) ?> ดูคะแนน
                                    </a>
                                    <?php if ((int)$p['res_count'] > 0): ?>
                                        <a href="projects.php?export_excel=<?= (int)$p['id'] ?>" class="btn btn-secondary btn-sm" title="ส่งออกสรุปคะแนน Excel แยกชีทรายวิชา">
                                            <?= svg_icon('excel', 14) ?> Excel
                                        </a>
                                    <?php endif; ?>

                                    <form method="post" action="projects.php" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_publish">
                                        <input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>">
                                        <button type="submit" class="btn <?= $isPub ? 'btn-warning' : 'btn-success' ?> btn-sm">
                                            <?= svg_icon($isPub ? 'eye_off' : 'check', 14) ?> <?= $isPub ? 'ซ่อนผล' : 'ประกาศผล' ?>
                                        </button>
                                    </form>

                                    <form method="post" action="projects.php" style="display:inline;" onsubmit="return confirm('ยืนยันลบโครงการสอบและคะแนนทั้งหมดของโครงการนี้?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_project">
                                        <input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">
                                            <?= svg_icon('trash', 14) ?>
                                        </button>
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

<!-- ส่วนที่ 3: กล่องตรวจรับข้อสอบที่ครูส่งเข้ามาในโครงการที่เลือก -->
<?php if ($manageProject): ?>
<div class="card" id="subjectManager" style="margin-bottom:22px;">
    <div class="card-header">
        <h2>
            <?= svg_icon('clipboard', 19) ?>
            กล่องตรวจรับข้อสอบจากครู: <?= e($manageProject['project_name']) ?> (<?= e($manageProject['semester']) ?>/<?= e($manageProject['academic_year']) ?>)
        </h2>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <?php if ($reviewCounts['submitted'] > 0): ?>
                <form method="post" action="projects.php?manage=<?= (int)$manageProject['id'] ?>#subjectManager" style="display:inline;" onsubmit="return confirm('ยืนยันอนุมัติรับข้อสอบที่ครูส่งเข้ามาทั้งหมด <?= $reviewCounts['submitted'] ?> รายวิชา?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="approve_all_submitted">
                    <input type="hidden" name="project_id" value="<?= (int)$manageProject['id'] ?>">
                    <button type="submit" class="btn btn-success btn-sm">
                        <?= svg_icon('check_circle', 14) ?> อนุมัติทั้งหมดที่รอตรวจ (<?= $reviewCounts['submitted'] ?> วิชา)
                    </button>
                </form>
            <?php endif; ?>
            <a href="projects.php" class="btn btn-secondary btn-sm">ปิดหน้าต่างนี้</a>
        </div>
    </div>

    <!-- แถบสรุปสถานะการส่งข้อสอบของโครงการ -->
    <div style="padding:12px 18px; background:var(--surface-soft); border-bottom:1px solid var(--border); display:flex; gap:10px; flex-wrap:wrap; align-items:center; justify-content:space-between;">
        <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <span class="badge badge-fair" style="padding:6px 10px;">รอตรวจรับ: <strong><?= $reviewCounts['submitted'] ?></strong> วิชา</span>
            <span class="badge badge-published" style="padding:6px 10px;">อนุมัติแล้ว: <strong><?= $reviewCounts['approved'] ?></strong> วิชา</span>
            <span class="badge badge-improve" style="padding:6px 10px;">ส่งกลับแก้ไข: <strong><?= $reviewCounts['revision'] ?></strong> วิชา</span>
            <span class="badge badge-draft" style="padding:6px 10px;">ครูยังร่างอยู่: <strong><?= $reviewCounts['draft'] ?></strong> วิชา</span>
            <span class="badge badge-draft" style="padding:6px 10px;">ยังไม่ส่ง (เทียบลงทะเบียนเรียน): <strong><?= count($missingRegSubs) ?></strong> วิชา</span>
        </div>
        <div style="font-size:12.5px; color:var(--text-muted);">
            ครูผู้สอนจะเป็นผู้กำหนดจำนวนข้อสอบเองและกดส่งเข้ามาจากหน้า <strong>ระบบครู &rarr; เปิดชุดสอบ &amp; ส่งข้อสอบให้วิชาการ</strong>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:185px;">รายวิชา / ระดับชั้น</th>
                    <th style="width:160px;">ครูผู้สอน</th>
                    <th class="text-center" style="width:115px;">จำนวนข้อ / เวลา</th>
                    <th class="text-center" style="width:165px;">ต้นฉบับข้อสอบ &amp; OMR</th>
                    <th style="width:190px;">สถานะส่งข้อสอบ</th>
                    <th class="text-center" style="width:115px;">ผลสอบ</th>
                    <th class="text-center" style="width:185px;">ตรวจรับ / จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($manageSubjects)): ?>
                    <tr>
                        <td colspan="7" class="text-center" style="padding:32px; color:var(--text-muted);">
                            ยังไม่มีครูผู้สอนส่งข้อสอบเข้ามาในโครงการนี้<br>
                            แจ้งให้ครูเข้าสู่ระบบที่ <strong>ระบบครูผู้สอน &rarr; เปิดชุดสอบ &amp; ส่งข้อสอบให้วิชาการ</strong> เพื่อกำหนดจำนวนข้อและกดส่งเข้ามาได้เลย
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($manageSubjects as $es): ?>
                        <?php
                        $esId      = (int)$es['id'];
                        $graded    = (int)$es['graded_count'];
                        $target    = (int)$es['target_students'];
                        $bankQ     = (int)($es['bank_questions'] ?? 0);
                        $keySets   = (int)($es['key_sets_count'] ?? 0);
                        $totQ      = (int)$es['total_questions'];
                        $durMin    = max(10, (int)($es['exam_duration'] ?? 60));
                        $stCode    = strtolower((string)($es['submission_status'] ?? 'approved'));
                        $stMeta    = exam_submission_status_meta($stCode);
                        $tNote     = trim((string)($es['teacher_note'] ?? ''));
                        $revNote   = trim((string)($es['review_note'] ?? ''));
                        $subAt     = trim((string)($es['submitted_at'] ?? ''));
                        $hasScores = $graded > 0;
                        ?>
                        <tr style="<?= $stCode === 'submitted' ? 'background:#FFFBEB;' : ($stCode === 'revision' ? 'background:#FEF2F2;' : '') ?>">
                            <td>
                                <strong><?= e($es['subject_code']) ?></strong> — <?= e($es['subject_name']) ?>
                                <div style="font-size:12px; color:var(--text-muted);">ระดับชั้น <strong><?= e($es['class_level']) ?></strong></div>
                            </td>
                            <td>
                                <?php if (!empty($es['teacher_code'])): ?>
                                    <span class="badge badge-fair" style="margin-right:4px;"><?= e($es['teacher_code']) ?></span>
                                <?php endif; ?>
                                <?= e($es['teacher_name'] ?: '-') ?>
                            </td>
                            <td class="text-center">
                                <strong><?= $totQ ?> ข้อ</strong>
                                <div style="font-size:11.5px; color:var(--text-muted);"><?= $durMin ?> นาที</div>
                            </td>
                            <td class="text-center">
                                <div style="font-size:11.5px; color:var(--text-muted); margin-bottom:4px;">คลัง <?= $bankQ ?> ข้อ · เฉลย <?= $keySets ?> ชุด</div>
                                <div style="display:inline-flex; gap:4px; flex-wrap:wrap; justify-content:center;">
                                    <?php if ($keySets > 0): ?>
                                        <a href="../teacher/exam_paper_print.php?es_id=<?= $esId ?>&set=all&mode=paper&cover=1" target="_blank" class="btn btn-secondary btn-sm" style="padding:3px 7px; font-size:11.5px;" title="ดู/พิมพ์ต้นฉบับข้อสอบ A4">
                                            <?= svg_icon('print', 12) ?> ข้อสอบ
                                        </a>
                                        <a href="../teacher/exam_paper_print.php?es_id=<?= $esId ?>&set=all&mode=key" target="_blank" class="btn btn-secondary btn-sm" style="padding:3px 7px; font-size:11.5px;" title="ดู/พิมพ์ใบเฉลย">
                                            <?= svg_icon('key', 12) ?> เฉลย
                                        </a>
                                    <?php endif; ?>
                                    <a href="../teacher/answer_sheet_print.php?es_id=<?= $esId ?>" target="_blank" class="btn btn-secondary btn-sm" style="padding:3px 7px; font-size:11.5px;" title="พิมพ์กระดาษคำตอบ OMR">
                                        <?= svg_icon('omr', 12) ?> OMR
                                    </a>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($stMeta['badge']) ?>"><?= e($stMeta['short']) ?></span>
                                <?php if ($subAt !== ''): ?>
                                    <div style="font-size:11px; color:var(--text-muted); margin-top:2px;">ส่งเมื่อ: <?= e(format_thai_datetime($subAt)) ?></div>
                                <?php endif; ?>
                                <?php if ($tNote !== ''): ?>
                                    <div style="font-size:11.5px; color:var(--primary); margin-top:2px;">ครู: <?= e($tNote) ?></div>
                                <?php endif; ?>
                                <?php if ($revNote !== ''): ?>
                                    <div style="font-size:11.5px; color:<?= $stCode === 'revision' ? 'var(--danger)' : 'var(--success)' ?>; margin-top:2px;">วิชาการ: <?= e($revNote) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($hasScores): ?>
                                    <span class="badge badge-published"><?= $graded ?><?= $target > 0 ? '/' . $target : '' ?> คน</span>
                                <?php else: ?>
                                    <span class="badge badge-draft">0<?= $target > 0 ? '/' . $target : '' ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:5px; flex-wrap:wrap; justify-content:center;">
                                    <?php if ($stCode !== 'approved'): ?>
                                        <form method="post" action="projects.php?manage=<?= (int)$manageProject['id'] ?>#subjectManager" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="approve_exam_subject">
                                            <input type="hidden" name="project_id" value="<?= (int)$manageProject['id'] ?>">
                                            <input type="hidden" name="exam_subject_id" value="<?= $esId ?>">
                                            <button type="submit" class="btn btn-success btn-sm" title="อนุมัติรับข้อสอบ">
                                                <?= svg_icon('check', 13) ?> อนุมัติ
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" action="projects.php?manage=<?= (int)$manageProject['id'] ?>#subjectManager" style="display:inline;" class="rev-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="request_revision">
                                        <input type="hidden" name="project_id" value="<?= (int)$manageProject['id'] ?>">
                                        <input type="hidden" name="exam_subject_id" value="<?= $esId ?>">
                                        <input type="hidden" name="review_note" value="">
                                        <button type="button" class="btn btn-warning btn-sm btn-ask-revision" data-subj="<?= e($es['subject_code'] . ' ' . $es['subject_name']) ?>" title="ส่งกลับให้ครูแก้ไข">
                                            <?= svg_icon('edit', 13) ?> แก้ไข
                                        </button>
                                    </form>
                                    <form method="post" action="projects.php?manage=<?= (int)$manageProject['id'] ?>#subjectManager" style="display:inline;" onsubmit="return confirm('ยืนยันลบรายวิชา <?= e($es['subject_code']) ?> ออกจากโครงการนี้?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_exam_subject">
                                        <input type="hidden" name="project_id" value="<?= (int)$manageProject['id'] ?>">
                                        <input type="hidden" name="exam_subject_id" value="<?= $esId ?>">
                                        <button type="submit" class="btn btn-danger btn-sm" title="ลบออกจากโครงการ"><?= svg_icon('trash', 13) ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if (!empty($missingRegSubs)): ?>
    <details style="border-top:1px solid var(--border); padding:12px 18px; background:#FFFDF5;">
        <summary style="cursor:pointer; font-weight:700; color:var(--primary); font-size:13.5px;">
            ติดตามรายวิชาที่ลงทะเบียนเรียน (<?= e($manageProject['semester']) ?>/<?= e($manageProject['academic_year']) ?>) แต่ครูยังไม่ส่งข้อสอบ (<?= count($missingRegSubs) ?> วิชา)
        </summary>
        <div class="table-responsive" style="margin-top:10px;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>กลุ่มสาระการเรียนรู้</th>
                        <th style="width:100px;">รหัสวิชา</th>
                        <th>ชื่อรายวิชา</th>
                        <th class="text-center" style="width:110px;">ชั้น / ห้อง</th>
                        <th>ครูผู้สอนประจำวิชา</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($missingRegSubs as $mr): ?>
                        <tr>
                            <td><span class="badge badge-draft"><?= e($mr['group_name']) ?></span></td>
                            <td><strong><?= e($mr['subject_code']) ?></strong></td>
                            <td><?= e($mr['subject_name']) ?></td>
                            <td class="text-center"><strong><?= e($mr['class_level']) ?></strong><?= trim((string)$mr['rooms_csv']) !== '' ? ' (ห้อง ' . e($mr['rooms_csv']) . ')' : '' ?></td>
                            <td>
                                <?php if (!empty($mr['teacher_code'])): ?><span class="badge badge-fair" style="margin-right:4px;"><?= e($mr['teacher_code']) ?></span><?php endif; ?>
                                <?= e($mr['teacher_name'] ?: 'ยังไม่ระบุครู') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </details>
    <?php endif; ?>

    <!-- ฟอร์มกรณีพิเศษสำหรับฝ่ายวิชาการเพิ่มรายวิชาเอง (พับเก็บไว้เพื่อลดความซ้ำซ้อน) -->
    <details style="border-top:1px solid var(--border); padding:12px 18px; background:var(--surface-soft);">
        <summary style="cursor:pointer; font-weight:600; color:var(--text-muted); font-size:13px;">
            ตัวเลือกเสริม (กรณีพิเศษ): ฝ่ายวิชาการเพิ่มรายวิชาเอง หรือดึงจากทะเบียนลงทะเบียนเรียน
        </summary>
        <div style="margin-top:14px;">
            <div style="margin-bottom:12px;">
                <form method="post" action="projects.php?manage=<?= (int)$manageProject['id'] ?>#subjectManager" style="display:inline;" onsubmit="return confirm('ดึงรายวิชาและครูผู้สอนทั้งหมดจากทะเบียนลงทะเบียนเรียน (<?= e($manageProject['semester']) ?>/<?= e($manageProject['academic_year']) ?>) เข้าโครงการสอบนี้?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="import_from_registrations">
                    <input type="hidden" name="project_id" value="<?= (int)$manageProject['id'] ?>">
                    <button type="submit" class="btn btn-secondary btn-sm">
                        <?= svg_icon('download', 14) ?> ดึงรายวิชาทั้งหมดจากทะเบียนลงทะเบียนเรียน (<?= e($manageProject['semester']) ?>/<?= e($manageProject['academic_year']) ?>)
                    </button>
                </form>
            </div>
            <form method="post" action="projects.php?manage=<?= (int)$manageProject['id'] ?>#subjectManager" id="assignSubjectForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_exam_subject">
                <input type="hidden" name="project_id" value="<?= (int)$manageProject['id'] ?>">

                <div class="form-grid-2" style="margin-bottom:12px;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">เลือกจากคลังรายวิชา (ช่วยกรอกอัตโนมัติ)</label>
                        <select id="presetSubjectSelect" class="form-control">
                            <option value="">-- เลือกรายวิชาจากคลัง หรือพิมพ์กำหนดเองด้านล่าง --</option>
                            <?php foreach ($masterSubjects as $ms): ?>
                                <option value="<?= e($ms['subject_code']) ?>"
                                        data-name="<?= e($ms['subject_name']) ?>"
                                        data-level="<?= e($ms['class_level']) ?>">
                                    <?= e($ms['subject_code']) ?> — <?= e($ms['subject_name']) ?><?= $ms['class_level'] !== '' ? ' (' . e($ms['class_level']) . ')' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">ระบุครูผู้สอน</label>
                        <select name="teacher_code" id="assignTeacherSelect" class="form-control">
                            <option value="">-- เลือกครูผู้สอน --</option>
                            <?php foreach ($masterTeachers as $mt): ?>
                                <option value="<?= e($mt['teacher_code']) ?>">
                                    [<?= e($mt['teacher_code']) ?>] <?= e(trim($mt['first_name'] . ' ' . $mt['last_name'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div style="display:grid; grid-template-columns:1fr 2fr 1fr 1fr auto; gap:10px; align-items:end;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">รหัสวิชา *</label>
                        <input type="text" name="subject_code" id="assignSubjCode" class="form-control" required placeholder="เช่น ท21101">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">ชื่อรายวิชา *</label>
                        <input type="text" name="subject_name" id="assignSubjName" class="form-control" required placeholder="เช่น ภาษาไทยพื้นฐาน 1">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">ระดับชั้น *</label>
                        <input type="text" name="class_level" id="assignSubjLevel" list="projClassLevels" class="form-control" required placeholder="เช่น ม.1">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">จำนวนข้อ/เต็ม *</label>
                        <input type="number" name="total_questions" class="form-control" value="40" min="1" max="200" required>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-primary" style="height:42px; white-space:nowrap;">
                            <?= svg_icon('plus', 15) ?> เพิ่มรายวิชา
                        </button>
                    </div>
                </div>
            </form>
            <datalist id="projClassLevels">
                <?php foreach ($classLevels as $cl): ?>
                    <option value="<?= e($cl) ?>"></option>
                <?php endforeach; ?>
            </datalist>
        </div>
    </details>
</div>
<script>
document.getElementById('presetSubjectSelect')?.addEventListener('change', function () {
    var opt = this.options[this.selectedIndex];
    if (!opt || !opt.value) return;
    document.getElementById('assignSubjCode').value  = opt.value;
    document.getElementById('assignSubjName').value  = opt.getAttribute('data-name') || '';
    document.getElementById('assignSubjLevel').value = opt.getAttribute('data-level') || '';
});
document.querySelectorAll('.btn-ask-revision').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var subj = this.getAttribute('data-subj') || '';
        var reason = window.prompt('ระบุหมายเหตุสำหรับส่งข้อสอบวิชา ' + subj + ' กลับให้ครูแก้ไข:', 'กรุณาตรวจสอบจำนวนข้อ/เฉลยแล้วส่งกลับใหม่อีกครั้ง');
        if (reason === null) return;
        var form = this.closest('form');
        if (!form) return;
        var inp = form.querySelector('input[name="review_note"]');
        if (inp) inp.value = reason.trim();
        form.submit();
    });
});
</script>
<?php endif; ?>

<!-- ส่วนที่ 4: ตรวจสอบคะแนนรายบุคคลในโครงการที่เลือก -->
<?php if ($inspectProject): ?>
<div class="card" id="scoreInspector">
    <div class="card-header">
        <h2><?= svg_icon('search', 19) ?> ตรวจสอบคะแนน: <?= e($inspectProject['project_name']) ?> (<?= e($inspectProject['semester']) ?>/<?= e($inspectProject['academic_year']) ?>)</h2>
        <form method="get" action="projects.php#scoreInspector" style="display:flex; gap:8px; align-items:center;">
            <input type="hidden" name="inspect" value="<?= (int)$inspectProject['id'] ?>">
            <input type="text" name="q" class="form-control" style="width:240px; padding:7px 12px;" value="<?= e($searchQuery) ?>" placeholder="ค้นหารหัส ชื่อ วิชา หรือชั้น...">
            <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('search', 14) ?> ค้นหา</button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>รหัสนักเรียน</th>
                    <th>ชื่อ-นามสกุล</th>
                    <th class="text-center">ระดับชั้น</th>
                    <th>รายวิชา</th>
                    <th class="text-center">คะแนนที่ได้</th>
                    <th class="text-center">ร้อยละ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($inspectScores)): ?>
                    <tr><td colspan="6" class="text-center" style="padding:24px; color:var(--text-muted);">ไม่พบข้อมูลคะแนนตามเงื่อนไขที่ค้นหา</td></tr>
                <?php else: ?>
                    <?php foreach ($inspectScores as $r): ?>
                        <?php
                        $max = (int)$r['max_score'];
                        $sc  = (float)$r['score'];
                        $pct = $max > 0 ? round(($sc / $max) * 100, 1) : 0;
                        $ev  = score_evaluation($pct);
                        ?>
                        <tr>
                            <td><strong><?= e($r['student_id']) ?></strong></td>
                            <td><?= e($r['student_name']) ?></td>
                            <td class="text-center"><?= e($r['student_level']) ?><?= $r['student_room'] !== '' ? '/' . e($r['student_room']) : '' ?></td>
                            <td><strong><?= e($r['subject_code']) ?></strong> — <?= e($r['subject_name']) ?></td>
                            <td class="text-center"><strong><?= format_score_num($sc) ?></strong> / <?= $max > 0 ? $max : '-' ?></td>
                            <td class="text-center"><span class="badge <?= e($ev['class']) ?>"><?= number_format($pct, 1) ?>%</span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php render_admin_layout_end(); ?>
