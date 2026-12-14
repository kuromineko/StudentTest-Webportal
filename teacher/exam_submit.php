<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$teacher = require_teacher('../');
$pdo     = db();
$now     = date('Y-m-d H:i:s');
$tCode   = (string)$teacher['teacher_code'];
$tName   = (string)$teacher['full_name'];
$curTerm = current_academic_term();

// ===================== จัดการ POST =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('exam_submit.php');
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create_teacher_quiz') {
            // โหมด 1: ครูสร้างข้อสอบย่อยรายวิชาเองโดยไม่อิงฝ่ายวิชาการ
            $courseKey  = trim((string)($_POST['course_pick'] ?? ''));
            $quizTitle  = trim((string)($_POST['quiz_title'] ?? ''));
            $sem        = trim((string)($_POST['semester'] ?? $curTerm['semester'])) ?: $curTerm['semester'];
            $yr         = trim((string)($_POST['academic_year'] ?? $curTerm['academic_year'])) ?: $curTerm['academic_year'];
            $totalQ     = max(1, min(100, (int)($_POST['total_questions'] ?? 10)));
            $duration   = max(5, min(300, (int)($_POST['exam_duration'] ?? 30)));
            $publishNow = !empty($_POST['publish_quiz']);
            $tNote      = trim((string)($_POST['teacher_note'] ?? ''));

            $sCode = '';
            $cLevel = '';
            $sName = '';
            if ($courseKey !== '' && strpos($courseKey, '||') !== false) {
                $parts  = explode('||', $courseKey, 3);
                $sCode  = trim((string)($parts[0] ?? ''));
                $cLevel = trim((string)($parts[1] ?? ''));
                $sName  = trim((string)($parts[2] ?? ''));
            }
            if ($sCode === '' || $cLevel === '') {
                set_flash('error', 'กรุณาเลือกรายวิชาและระดับชั้นที่ต้องการสร้างข้อสอบย่อย');
                redirect('exam_submit.php?mode=quiz');
            }
            if ($quizTitle === '') {
                $quizTitle = 'ทดสอบย่อย ' . $sCode . ' (' . date('d/m') . ')';
            }
            if ($sName === '') {
                $lk = $pdo->prepare('SELECT subject_name FROM subjects WHERE subject_code = :c LIMIT 1');
                $lk->execute([':c' => $sCode]);
                $sName = (string)($lk->fetchColumn() ?: $sCode);
            }

            $pid = create_teacher_quiz_project($quizTitle, $tCode, $sem, $yr, $publishNow);

            $ins = $pdo->prepare("
                INSERT INTO exam_subjects
                    (portal_project_id, subject_code, subject_name, class_level, teacher_code, teacher_name, total_questions,
                     submission_status, exam_duration, teacher_note, submitted_at, created_by_role)
                VALUES (:pid, :sc, :sn, :lv, :tc, :tn, :tq, 'approved', :dur, :note, :sat, 'teacher')
                ON CONFLICT(portal_project_id, subject_code, class_level) DO UPDATE SET
                    subject_name    = excluded.subject_name,
                    total_questions = excluded.total_questions,
                    exam_duration   = excluded.exam_duration,
                    teacher_note    = excluded.teacher_note
            ");
            $ins->execute([
                ':pid'  => $pid,
                ':sc'   => $sCode,
                ':sn'   => $sName,
                ':lv'   => $cLevel,
                ':tc'   => $tCode,
                ':tn'   => $tName,
                ':tq'   => $totalQ,
                ':dur'  => $duration,
                ':note' => $tNote,
                ':sat'  => $now,
            ]);

            $findId = $pdo->prepare('SELECT id FROM exam_subjects WHERE portal_project_id = :pid AND subject_code = :sc AND class_level = :lv LIMIT 1');
            $findId->execute([':pid' => $pid, ':sc' => $sCode, ':lv' => $cLevel]);
            $newEsId = (int)$findId->fetchColumn();

            $visTxt = $publishNow ? 'เปิดแสดงผลในหน้ารายวิชานักเรียนแล้ว' : 'ซ่อนผลไว้ก่อน (เปิดแสดงได้ภายหลัง)';
            set_flash('success', "สร้างข้อสอบย่อย \"{$quizTitle}\" วิชา {$sCode} {$sName} ({$cLevel}) จำนวน {$totalQ} ข้อเรียบร้อยแล้ว · {$visTxt} (แยกส่วนจากระบบสอบกลางฝ่ายวิชาการ)");
            redirect('exam_submit.php?mode=quiz&focus=' . $newEsId . '#myQuizzes');
        } elseif ($action === 'toggle_quiz_publish') {
            $esId   = (int)($_POST['es_id'] ?? 0);
            $backTo = (string)($_POST['return_to'] ?? '');
            $row    = resolve_teacher_exam_subject($esId, $teacher);
            if ($row && (string)($row['project_scope'] ?? 'central') === 'quiz') {
                $newPub = ((int)$row['is_published'] === 1) ? 0 : 1;
                $pdo->prepare("UPDATE exam_projects SET is_published = :pub WHERE id = :pid AND project_scope = 'quiz'")
                    ->execute([':pub' => $newPub, ':pid' => (int)$row['portal_project_id']]);
                set_flash('success', $newPub === 1
                    ? "เปิดแสดงผลคะแนนข้อสอบย่อย \"{$row['project_name']}\" ในหน้ารายวิชาของนักเรียนเรียบร้อยแล้ว"
                    : "ซ่อนผลคะแนนข้อสอบย่อย \"{$row['project_name']}\" จากหน้านักเรียนชั่วคราวแล้ว");
            }
            if ($backTo === 'exam_paper' && $esId > 0) {
                redirect('exam_paper.php?es_id=' . $esId);
            }
            redirect('exam_submit.php?mode=quiz#myQuizzes');
        } elseif ($action === 'delete_teacher_quiz') {
            $esId = (int)($_POST['es_id'] ?? 0);
            $row  = resolve_teacher_exam_subject($esId, $teacher);
            if ($row && (string)($row['project_scope'] ?? 'central') === 'quiz') {
                $pid = (int)$row['portal_project_id'];
                $pdo->prepare('DELETE FROM exam_subjects WHERE id = :id AND LOWER(teacher_code) = LOWER(:tc)')
                    ->execute([':id' => (int)$row['id'], ':tc' => $tCode]);
                // หากไม่มีรายวิชาอื่นในโครงการข้อสอบย่อยนี้แล้ว ลบโครงการและผลสอบของชุดย่อยนี้ออกด้วย
                $leftStmt = $pdo->prepare('SELECT COUNT(*) FROM exam_subjects WHERE portal_project_id = :pid');
                $leftStmt->execute([':pid' => $pid]);
                if ((int)$leftStmt->fetchColumn() === 0) {
                    $pdo->prepare("DELETE FROM exam_projects WHERE id = :pid AND project_scope = 'quiz'")->execute([':pid' => $pid]);
                }
                set_flash('success', "ลบชุดข้อสอบย่อย \"{$row['project_name']}\" ({$row['subject_code']}) เรียบร้อยแล้ว");
            }
            redirect('exam_submit.php?mode=quiz#myQuizzes');
        } elseif ($action === 'create_or_update_exam') {
            // โหมด 2: เปิดชุดสอบกลาง (กลางภาค/ปลายภาค) เพื่อส่งให้ฝ่ายวิชาการตรวจรับ
            $pid       = (int)($_POST['project_id'] ?? 0);
            $courseKey = trim((string)($_POST['course_pick'] ?? ''));
            $sCode     = trim((string)($_POST['subject_code'] ?? ''));
            $sName     = trim((string)($_POST['subject_name'] ?? ''));
            $cLevel    = trim((string)($_POST['class_level'] ?? ''));
            $totalQ    = max(1, min(100, (int)($_POST['total_questions'] ?? 20)));
            $duration  = max(10, min(300, (int)($_POST['exam_duration'] ?? 60)));
            $tNote     = trim((string)($_POST['teacher_note'] ?? ''));
            $submitNow = !empty($_POST['submit_now']);

            if ($courseKey !== '' && strpos($courseKey, '||') !== false) {
                $parts = explode('||', $courseKey, 3);
                if ($sCode === '')  $sCode  = trim((string)($parts[0] ?? ''));
                if ($cLevel === '') $cLevel = trim((string)($parts[1] ?? ''));
                if ($sName === '')  $sName  = trim((string)($parts[2] ?? ''));
            }

            if ($sCode === '' || $cLevel === '') {
                set_flash('error', 'กรุณาเลือกรายวิชาและระดับชั้นที่ต้องการออกข้อสอบให้ครบถ้วน');
                redirect('exam_submit.php?mode=central');
            }
            if ($pid <= 0) {
                set_flash('error', 'กรุณาเลือกรอบการสอบกลางของฝ่ายวิชาการ (หากต้องการออกข้อสอบย่อยเอง ให้ใช้แท็บ "สร้างข้อสอบย่อย")');
                redirect('exam_submit.php?mode=central');
            }

            $chkProj = $pdo->prepare("SELECT id, project_name FROM exam_projects WHERE id = :id AND COALESCE(project_scope, 'central') = 'central' LIMIT 1");
            $chkProj->execute([':id' => $pid]);
            if (!$chkProj->fetch()) {
                set_flash('error', 'ไม่พบรอบการสอบกลางของฝ่ายวิชาการที่เลือก');
                redirect('exam_submit.php?mode=central');
            }

            if ($sName === '') {
                $lk = $pdo->prepare('SELECT subject_name FROM subjects WHERE subject_code = :c LIMIT 1');
                $lk->execute([':c' => $sCode]);
                $sName = (string)($lk->fetchColumn() ?: $sCode);
            }

            $initStatus  = $submitNow ? 'submitted' : 'draft';
            $submittedAt = $submitNow ? $now : '';

            $chkExist = $pdo->prepare('
                SELECT id, teacher_code FROM exam_subjects
                WHERE portal_project_id = :pid AND subject_code = :sc AND class_level = :lv
                LIMIT 1
            ');
            $chkExist->execute([':pid' => $pid, ':sc' => $sCode, ':lv' => $cLevel]);
            $existRow = $chkExist->fetch();

            if ($existRow && (string)$existRow['teacher_code'] !== '' && strcasecmp((string)$existRow['teacher_code'], $tCode) !== 0) {
                set_flash('warning', "รายวิชา {$sCode} ({$cLevel}) ในรอบสอบนี้มีครูผู้สอนท่านอื่นรับผิดชอบอยู่แล้ว กรุณาตรวจสอบกับฝ่ายวิชาการ");
                redirect('exam_submit.php?mode=central');
            }

            if ($existRow) {
                $upd = $pdo->prepare("
                    UPDATE exam_subjects
                    SET subject_name      = :sn,
                        teacher_code      = :tc,
                        teacher_name      = :tn,
                        total_questions   = :tq,
                        exam_duration     = :dur,
                        teacher_note      = :note,
                        submission_status = :st,
                        submitted_at      = CASE WHEN :st2 = 'submitted' THEN :sat ELSE submitted_at END
                    WHERE id = :id
                ");
                $upd->execute([
                    ':sn'   => $sName,
                    ':tc'   => $tCode,
                    ':tn'   => $tName,
                    ':tq'   => $totalQ,
                    ':dur'  => $duration,
                    ':note' => $tNote,
                    ':st'   => $initStatus,
                    ':st2'  => $initStatus,
                    ':sat'  => $submittedAt,
                    ':id'   => (int)$existRow['id'],
                ]);
                $targetEsId = (int)$existRow['id'];
            } else {
                $ins = $pdo->prepare("
                    INSERT INTO exam_subjects
                        (portal_project_id, subject_code, subject_name, class_level, teacher_code, teacher_name, total_questions,
                         submission_status, exam_duration, teacher_note, submitted_at, created_by_role)
                    VALUES (:pid, :sc, :sn, :lv, :tc, :tn, :tq, :st, :dur, :note, :sat, 'teacher')
                ");
                $ins->execute([
                    ':pid'  => $pid,
                    ':sc'   => $sCode,
                    ':sn'   => $sName,
                    ':lv'   => $cLevel,
                    ':tc'   => $tCode,
                    ':tn'   => $tName,
                    ':tq'   => $totalQ,
                    ':st'   => $initStatus,
                    ':dur'  => $duration,
                    ':note' => $tNote,
                    ':sat'  => $submittedAt,
                ]);
                $targetEsId = (int)$pdo->lastInsertId();
            }

            set_flash('success', $initStatus === 'submitted'
                ? "ส่งข้อสอบวิชา {$sCode} {$sName} ({$cLevel}) จำนวน {$totalQ} ข้อ ให้ฝ่ายวิชาการตรวจรับเรียบร้อยแล้ว"
                : "เปิดชุดข้อสอบกลางวิชา {$sCode} {$sName} ({$cLevel}) จำนวน {$totalQ} ข้อเรียบร้อยแล้ว เมื่อพร้อมแล้วกดปุ่มส่งให้ฝ่ายวิชาการได้เลย");
            redirect('exam_submit.php?mode=central&focus=' . $targetEsId . '#centralExams');
        } elseif ($action === 'submit_to_admin') {
            $esId     = (int)($_POST['es_id'] ?? 0);
            $totalQ   = max(1, min(100, (int)($_POST['total_questions'] ?? 0)));
            $duration = max(10, min(300, (int)($_POST['exam_duration'] ?? 60)));
            $tNote    = trim((string)($_POST['teacher_note'] ?? ''));

            $row = resolve_teacher_exam_subject($esId, $teacher);
            if (!$row || (string)($row['project_scope'] ?? 'central') !== 'central') {
                set_flash('error', 'ไม่พบรายวิชาข้อสอบกลางที่ต้องการส่งให้ฝ่ายวิชาการ');
                redirect('exam_submit.php');
            }
            if ($totalQ <= 0) {
                $totalQ = max(1, (int)$row['total_questions'] ?: 20);
            }

            $pdo->prepare("
                UPDATE exam_subjects
                SET total_questions   = :tq,
                    exam_duration     = :dur,
                    teacher_note      = :note,
                    submission_status = 'submitted',
                    submitted_at      = :sat,
                    review_note       = ''
                WHERE id = :id AND LOWER(teacher_code) = LOWER(:tc)
            ")->execute([
                ':tq'   => $totalQ,
                ':dur'  => $duration,
                ':note' => $tNote,
                ':sat'  => $now,
                ':id'   => (int)$row['id'],
                ':tc'   => $tCode,
            ]);

            set_flash('success', "ส่งข้อสอบวิชา {$row['subject_code']} {$row['subject_name']} ({$row['class_level']}) จำนวน {$totalQ} ข้อ ให้ฝ่ายวิชาการตรวจรับเรียบร้อยแล้ว");
            if ((string)($_POST['return_to'] ?? '') === 'exam_paper') {
                redirect('exam_paper.php?es_id=' . (int)$row['id']);
            }
            redirect('exam_submit.php?mode=central#centralExams');
        } elseif ($action === 'update_exam_spec') {
            $esId     = (int)($_POST['es_id'] ?? 0);
            $totalQ   = max(1, min(100, (int)($_POST['total_questions'] ?? 20)));
            $duration = max(5, min(300, (int)($_POST['exam_duration'] ?? 60)));
            $tNote    = trim((string)($_POST['teacher_note'] ?? ''));

            $row = resolve_teacher_exam_subject($esId, $teacher);
            if ($row) {
                $pdo->prepare('
                    UPDATE exam_subjects
                    SET total_questions = :tq, exam_duration = :dur, teacher_note = :note
                    WHERE id = :id AND LOWER(teacher_code) = LOWER(:tc)
                ')->execute([
                    ':tq'   => $totalQ,
                    ':dur'  => $duration,
                    ':note' => $tNote,
                    ':id'   => (int)$row['id'],
                    ':tc'   => $tCode,
                ]);
                set_flash('success', "อัปเดตจำนวนข้อสอบ ({$totalQ} ข้อ · {$duration} นาที) เรียบร้อยแล้ว");
                $isQuiz = ((string)($row['project_scope'] ?? 'central') === 'quiz');
                redirect('exam_submit.php?mode=' . ($isQuiz ? 'quiz#myQuizzes' : 'central#centralExams'));
            }
            redirect('exam_submit.php');
        } elseif ($action === 'withdraw_submission') {
            $esId = (int)($_POST['es_id'] ?? 0);
            $row  = resolve_teacher_exam_subject($esId, $teacher);
            if ($row && (string)($row['submission_status'] ?? '') === 'submitted') {
                $pdo->prepare("UPDATE exam_subjects SET submission_status = 'draft' WHERE id = :id AND LOWER(teacher_code) = LOWER(:tc)")
                    ->execute([':id' => (int)$row['id'], ':tc' => $tCode]);
                set_flash('info', "ดึงข้อสอบวิชา {$row['subject_code']} กลับเป็นฉบับร่างเพื่อแก้ไขเรียบร้อยแล้ว");
            }
            redirect('exam_submit.php?mode=central#centralExams');
        } elseif ($action === 'delete_draft_exam') {
            $esId = (int)($_POST['es_id'] ?? 0);
            $row  = resolve_teacher_exam_subject($esId, $teacher);
            if ($row) {
                if ((int)$row['graded_count'] > 0) {
                    set_flash('error', 'ไม่สามารถลบรายวิชานี้ได้เนื่องจากมีการบันทึกผลคะแนนสอบแล้ว');
                } elseif ((string)($row['submission_status'] ?? 'draft') === 'approved' && (string)($row['created_by_role'] ?? '') === 'admin') {
                    set_flash('error', 'รายวิชานี้ได้รับการอนุมัติจากฝ่ายวิชาการแล้ว กรุณาแจ้งฝ่ายวิชาการหากต้องการยกเลิก');
                } else {
                    $pdo->prepare('DELETE FROM exam_subjects WHERE id = :id AND LOWER(teacher_code) = LOWER(:tc)')
                        ->execute([':id' => (int)$row['id'], ':tc' => $tCode]);
                    set_flash('success', "ลบชุดข้อสอบ {$row['subject_code']} ({$row['class_level']}) เรียบร้อยแล้ว");
                }
            }
            redirect('exam_submit.php?mode=central#centralExams');
        }
    } catch (Throwable $ex) {
        set_flash('error', 'เกิดข้อผิดพลาด: ' . $ex->getMessage());
    }

    redirect('exam_submit.php');
}

// ===================== โหลดข้อมูลสำหรับแสดงผล =====================
$assigned        = get_teacher_assigned_subjects($tCode);
$regCourses      = get_teacher_registered_courses($tCode);
$centralProjects = $pdo->query("SELECT * FROM exam_projects WHERE COALESCE(project_scope, 'central') = 'central' ORDER BY academic_year DESC, semester DESC, id DESC")->fetchAll();

// แยกรายการข้อสอบย่อย (ของครูเอง) กับข้อสอบกลาง (ส่งฝ่ายวิชาการ) ชัดเจน
$myQuizzes    = [];
$centralExams = [];
$cntSubmitted = 0;
$cntApproved  = 0;
$cntRevision  = 0;
foreach ($assigned as $es) {
    if ((string)($es['project_scope'] ?? 'central') === 'quiz') {
        $myQuizzes[] = $es;
    } else {
        $centralExams[] = $es;
        $st = strtolower((string)($es['submission_status'] ?? 'draft'));
        if ($st === 'submitted') $cntSubmitted++;
        elseif ($st === 'approved') $cntApproved++;
        elseif ($st === 'revision') $cntRevision++;
    }
}

// รวมรายวิชาที่ครูสอน (ไม่ซ้ำ subject_code + class_level) สำหรับ dropdown
$myCourseOptions = [];
$seenCourseKey   = [];
foreach ($regCourses as $rc) {
    $k = strtolower((string)$rc['subject_code'] . '|' . (string)$rc['class_level']);
    if (!isset($seenCourseKey[$k])) {
        $seenCourseKey[$k] = count($myCourseOptions);
        $myCourseOptions[] = [
            'reg_id'       => (int)$rc['id'],
            'subject_code' => (string)$rc['subject_code'],
            'subject_name' => (string)$rc['subject_name'],
            'class_level'  => (string)$rc['class_level'],
            'group_name'   => (string)$rc['display_group_name'],
            'rooms'        => [(string)$rc['room']],
        ];
    } else {
        $idx = $seenCourseKey[$k];
        if ((string)$rc['room'] !== '' && !in_array((string)$rc['room'], $myCourseOptions[$idx]['rooms'], true)) {
            $myCourseOptions[$idx]['rooms'][] = (string)$rc['room'];
        }
    }
}

$allMasterSubjects = $pdo->query("
    SELECT s.subject_code, s.subject_name, s.class_level, COALESCE(sg.group_name, 'ไม่ระบุกลุ่มสาระ') AS group_name
    FROM subjects s
    LEFT JOIN subject_groups sg ON sg.id = s.group_id
    ORDER BY COALESCE(sg.sort_order, 99) ASC, s.class_level ASC, s.subject_code ASC
")->fetchAll();

$prefillRegId = isset($_GET['reg_id']) ? (int)$_GET['reg_id'] : 0;
$prefillVal   = '';
if ($prefillRegId > 0) {
    foreach ($regCourses as $rc) {
        if ((int)$rc['id'] === $prefillRegId) {
            $prefillVal = $rc['subject_code'] . '||' . $rc['class_level'] . '||' . $rc['subject_name'];
            break;
        }
    }
}

$activeMode = ((string)($_GET['mode'] ?? '') === 'central') ? 'central' : 'quiz';
$focusId    = isset($_GET['focus']) ? (int)$_GET['focus'] : 0;

render_teacher_layout_start('ออกข้อสอบย่อย & ส่งข้อสอบกลางให้ฝ่ายวิชาการ', 'exam_submit');
?>

<!-- สรุปภาพรวมแยกชัด: ข้อสอบย่อยของครูเอง vs ข้อสอบกลางฝ่ายวิชาการ -->
<div class="stats-grid" style="margin-bottom:20px;">
    <div class="stat-card" style="border-left:4px solid var(--success);">
        <div class="stat-icon green"><?= svg_icon('book', 22) ?></div>
        <div>
            <div class="stat-value"><?= number_format(count($myQuizzes)) ?></div>
            <div class="stat-label">ข้อสอบย่อยรายวิชา (ครูจัดเอง ไม่อิงวิชาการ)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon gold"><?= svg_icon('send', 22) ?></div>
        <div>
            <div class="stat-value"><?= number_format($cntSubmitted) ?></div>
            <div class="stat-label">สอบกลาง: ส่งแล้ว (รอฝ่ายวิชาการตรวจ)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue"><?= svg_icon('check_circle', 22) ?></div>
        <div>
            <div class="stat-value"><?= number_format($cntApproved) ?></div>
            <div class="stat-label">สอบกลาง: ฝ่ายวิชาการอนุมัติแล้ว</div>
        </div>
    </div>
    <div class="stat-card" style="<?= $cntRevision > 0 ? 'border-color:#FCA5A5; background:#FEF2F2;' : '' ?>">
        <div class="stat-icon" style="<?= $cntRevision > 0 ? 'background:#FEE2E2; color:#B91C1C;' : '' ?>"><?= svg_icon('alert', 22) ?></div>
        <div>
            <div class="stat-value" style="<?= $cntRevision > 0 ? 'color:#B91C1C;' : '' ?>"><?= number_format($cntRevision) ?></div>
            <div class="stat-label">สอบกลาง: ส่งกลับแก้ไข</div>
        </div>
    </div>
</div>

<!-- แท็บสลับสร้างชุดข้อสอบ: โหมดข้อสอบย่อย (ไม่อิงวิชาการ) vs โหมดสอบกลาง (ส่งวิชาการ) -->
<div class="card" style="margin-bottom:22px;">
    <div class="card-header" style="flex-wrap:wrap; gap:10px;">
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="exam_submit.php?mode=quiz<?= $prefillRegId > 0 ? '&reg_id=' . $prefillRegId : '' ?>" class="btn <?= $activeMode === 'quiz' ? 'btn-success' : 'btn-secondary' ?> btn-sm">
                <?= svg_icon('book', 14) ?> 1. สร้างข้อสอบย่อยรายวิชา (ไม่อิงฝ่ายวิชาการ)
            </a>
            <a href="exam_submit.php?mode=central<?= $prefillRegId > 0 ? '&reg_id=' . $prefillRegId : '' ?>" class="btn <?= $activeMode === 'central' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
                <?= svg_icon('send', 14) ?> 2. เปิดชุดสอบกลาง &amp; ส่งให้ฝ่ายวิชาการ
            </a>
        </div>
        <span class="badge <?= $activeMode === 'quiz' ? 'badge-published' : 'badge-fair' ?>">
            <?= $activeMode === 'quiz' ? 'แยกจากสอบกลาง · ครูเปิด/ปิดผลให้นักเรียนดูเองได้' : 'สำหรับสอบกลางภาค/ปลายภาคของโรงเรียน' ?>
        </span>
    </div>

    <div class="card-body">
        <?php if ($activeMode === 'quiz'): ?>
            <div class="alert alert-success" style="margin-bottom:16px;">
                <?= svg_icon('check_circle', 18) ?>
                <div>
                    <strong>โหมดข้อสอบย่อย / เก็บคะแนนรายวิชา (อิสระจากฝ่ายวิชาการ):</strong>
                    ครูสร้างได้ไม่จำกัดจำนวนชุดต่อวิชา พิมพ์ข้อสอบ/กระดาษ OMR ตรวจคะแนน และ <strong>ดึงคะแนนเข้าสมุด ปพ.5 ได้ทันที</strong>
                    ผลคะแนนจะแสดงแยกตามรายวิชาในหน้านักเรียน โดย <strong>ไม่นำไปรวมกับผลสอบกลางภาค/ปลายภาคของฝ่ายวิชาการ</strong>
                </div>
            </div>

            <form method="post" action="exam_submit.php?mode=quiz">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_teacher_quiz">

                <div class="form-grid-2" style="margin-bottom:14px;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">1. เลือกรายวิชาที่ท่านสอน *</label>
                        <select name="course_pick" class="form-control" required>
                            <option value="">-- เลือกรายวิชาที่จะทำข้อสอบย่อย --</option>
                            <?php if (!empty($myCourseOptions)): ?>
                                <optgroup label="รายวิชาที่ลงทะเบียนให้ท่านสอน (แนะนำ)">
                                    <?php foreach ($myCourseOptions as $mc):
                                        $val = $mc['subject_code'] . '||' . $mc['class_level'] . '||' . $mc['subject_name'];
                                        $roomsFiltered = array_filter($mc['rooms'], 'strlen');
                                        $rmTxt = !empty($roomsFiltered) ? (' · ห้อง ' . implode(',', $roomsFiltered)) : '';
                                    ?>
                                        <option value="<?= e($val) ?>" <?= $prefillVal === $val ? 'selected' : '' ?>>
                                            [<?= e($mc['group_name']) ?>] <?= e($mc['subject_code']) ?> <?= e($mc['subject_name']) ?> — <?= e($mc['class_level'] . $rmTxt) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                            <?php if (!empty($allMasterSubjects)): ?>
                                <optgroup label="รายวิชาทั้งหมดในคลังโรงเรียน">
                                    <?php foreach ($allMasterSubjects as $ms):
                                        $val = $ms['subject_code'] . '||' . $ms['class_level'] . '||' . $ms['subject_name'];
                                    ?>
                                        <option value="<?= e($val) ?>" <?= ($prefillVal === $val && empty($myCourseOptions)) ? 'selected' : '' ?>>
                                            [<?= e($ms['group_name']) ?>] <?= e($ms['subject_code']) ?> <?= e($ms['subject_name']) ?><?= $ms['class_level'] !== '' ? ' (' . e($ms['class_level']) . ')' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">2. ชื่อชุดข้อสอบย่อย *</label>
                        <input type="text" name="quiz_title" id="inputQuizTitle" class="form-control" required placeholder="เช่น ทดสอบย่อย บทที่ 1, สอบเก็บคะแนนครั้งที่ 1">
                        <div style="display:flex; gap:4px; flex-wrap:wrap; margin-top:6px;">
                            <?php foreach (['ทดสอบย่อย บทที่ 1', 'ทดสอบย่อย บทที่ 2', 'ทดสอบก่อนเรียน', 'ทดสอบหลังเรียน', 'สอบเก็บคะแนนครั้งที่ 1'] as $qt): ?>
                                <button type="button" class="btn btn-secondary btn-sm qt-preset-btn" data-t="<?= e($qt) ?>" style="padding:2px 8px; font-size:11.5px;"><?= e($qt) ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr 0.7fr 0.9fr 1.6fr; gap:12px; align-items:start; margin-bottom:14px;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">3. จำนวนข้อ (1–100) *</label>
                        <input type="number" name="total_questions" id="inputQuizQ" class="form-control" min="1" max="100" value="10" required>
                        <div style="display:flex; gap:4px; flex-wrap:wrap; margin-top:6px;">
                            <?php foreach ([5, 10, 15, 20, 25, 30, 50] as $pq): ?>
                                <button type="button" class="btn btn-secondary btn-sm q-preset-btn" data-target="inputQuizQ" data-q="<?= $pq ?>" style="padding:2px 7px; font-size:11.5px;"><?= $pq ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">4. เวลาสอบ (นาที)</label>
                        <input type="number" name="exam_duration" class="form-control" min="5" max="300" value="30" required>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">ภาคเรียน</label>
                        <select name="semester" class="form-control">
                            <option value="1" <?= $curTerm['semester'] === '1' ? 'selected' : '' ?>>1</option>
                            <option value="2" <?= $curTerm['semester'] === '2' ? 'selected' : '' ?>>2</option>
                            <option value="ฤดูร้อน" <?= $curTerm['semester'] === 'ฤดูร้อน' ? 'selected' : '' ?>>ฤดูร้อน</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">ปีการศึกษา</label>
                        <input type="text" name="academic_year" class="form-control" value="<?= e($curTerm['academic_year']) ?>" maxlength="4" required>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">หมายเหตุ (แสดงเฉพาะครู)</label>
                        <input type="text" name="teacher_note" class="form-control" placeholder="เช่น เก็บคะแนน 10 คะแนน หน่วยที่ 1">
                    </div>
                </div>

                <label class="checkbox-row" style="margin-bottom:14px;">
                    <input type="checkbox" name="publish_quiz" value="1" checked>
                    <span><strong>เปิดแสดงผลคะแนนข้อสอบย่อยในหน้ารายวิชาของนักเรียนทันที</strong> (สามารถกดสลับเปิด/ซ่อนภายหลังได้ตลอดเวลา)</span>
                </label>

                <button type="submit" class="btn btn-success">
                    <?= svg_icon('plus', 15) ?> สร้างชุดข้อสอบย่อยของฉัน (ไม่อิงฝ่ายวิชาการ)
                </button>
            </form>
        <?php else: ?>
            <div class="alert alert-info" style="margin-bottom:16px;">
                <?= svg_icon('info', 18) ?>
                <div>
                    <strong>โหมดข้อสอบกลางภาค / ปลายภาค (ส่งฝ่ายวิชาการ):</strong>
                    เลือกรอบการสอบที่ฝ่ายวิชาการเปิดไว้ กำหนดจำนวนข้อสอบเอง แล้วเตรียมโจทย์/เฉลย จากนั้นกด <strong>"ส่งข้อสอบให้ฝ่ายวิชาการ"</strong> เพื่อให้ฝ่ายวิชาการตรวจรับและจัดพิมพ์ข้อสอบกลาง
                </div>
            </div>

            <?php if (empty($centralProjects)): ?>
                <div class="alert alert-warning" style="margin-bottom:0;">
                    <?= svg_icon('alert', 18) ?>
                    <div>
                        ฝ่ายวิชาการยังไม่ได้เปิดรอบการสอบกลาง (เช่น สอบกลางภาค/ปลายภาค) ในระบบ — หากท่านต้องการออกข้อสอบเก็บคะแนนเองโดยไม่รอฝ่ายวิชาการ ให้กดสลับไปที่แท็บ
                        <a href="exam_submit.php?mode=quiz" style="color:var(--primary); font-weight:700; text-decoration:underline;">1. สร้างข้อสอบย่อยรายวิชา</a> ได้ทันทีครับ
                    </div>
                </div>
            <?php else: ?>
                <form method="post" action="exam_submit.php?mode=central">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_or_update_exam">

                    <div class="form-grid-2" style="margin-bottom:14px;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label">1. เลือกรายวิชาที่ท่านสอน *</label>
                            <select name="course_pick" class="form-control" required>
                                <option value="">-- เลือกรายวิชาที่ต้องการออกข้อสอบกลาง --</option>
                                <?php if (!empty($myCourseOptions)): ?>
                                    <optgroup label="รายวิชาที่ลงทะเบียนให้ท่านสอน (แนะนำ)">
                                        <?php foreach ($myCourseOptions as $mc):
                                            $val = $mc['subject_code'] . '||' . $mc['class_level'] . '||' . $mc['subject_name'];
                                            $roomsFiltered = array_filter($mc['rooms'], 'strlen');
                                            $rmTxt = !empty($roomsFiltered) ? (' · ห้อง ' . implode(',', $roomsFiltered)) : '';
                                        ?>
                                            <option value="<?= e($val) ?>" <?= $prefillVal === $val ? 'selected' : '' ?>>
                                                [<?= e($mc['group_name']) ?>] <?= e($mc['subject_code']) ?> <?= e($mc['subject_name']) ?> — <?= e($mc['class_level'] . $rmTxt) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                                <?php if (!empty($allMasterSubjects)): ?>
                                    <optgroup label="รายวิชาทั้งหมดในคลังโรงเรียน">
                                        <?php foreach ($allMasterSubjects as $ms):
                                            $val = $ms['subject_code'] . '||' . $ms['class_level'] . '||' . $ms['subject_name'];
                                        ?>
                                            <option value="<?= e($val) ?>" <?= ($prefillVal === $val && empty($myCourseOptions)) ? 'selected' : '' ?>>
                                                [<?= e($ms['group_name']) ?>] <?= e($ms['subject_code']) ?> <?= e($ms['subject_name']) ?><?= $ms['class_level'] !== '' ? ' (' . e($ms['class_level']) . ')' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                            </select>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label">2. เลือกรอบการสอบกลางของฝ่ายวิชาการ *</label>
                            <select name="project_id" class="form-control" required>
                                <?php foreach ($centralProjects as $pr): ?>
                                    <option value="<?= (int)$pr['id'] ?>">
                                        <?= e($pr['project_name']) ?> (ภาคเรียน <?= e($pr['semester']) ?>/<?= e($pr['academic_year']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr 2fr; gap:14px; align-items:start; margin-bottom:14px;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label">3. จำนวนข้อสอบที่จะออก (1–100 ข้อ) *</label>
                            <input type="number" name="total_questions" id="inputCentralQ" class="form-control" min="1" max="100" value="40" required>
                            <div style="display:flex; gap:4px; flex-wrap:wrap; margin-top:6px;">
                                <?php foreach ([10, 20, 25, 30, 40, 50, 80, 100] as $presetQ): ?>
                                    <button type="button" class="btn btn-secondary btn-sm q-preset-btn" data-target="inputCentralQ" data-q="<?= $presetQ ?>" style="padding:2px 8px; font-size:11.5px;"><?= $presetQ ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label">4. เวลาสอบ (นาที)</label>
                            <input type="number" name="exam_duration" class="form-control" min="10" max="300" value="60" required>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label">5. หมายเหตุถึงฝ่ายวิชาการ (ถ้ามี)</label>
                            <input type="text" name="teacher_note" class="form-control" placeholder="เช่น ปรนัย 40 ข้อ สุ่ม 2 ชุด ใช้กระดาษคำตอบ OMR">
                        </div>
                    </div>

                    <div style="display:flex; gap:10px; flex-wrap:wrap;">
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('plus', 15) ?> บันทึกเป็นฉบับร่าง &amp; เริ่มออกข้อสอบ
                        </button>
                        <button type="submit" name="submit_now" value="1" class="btn btn-success" onclick="return confirm('ยืนยันบันทึกและส่งรายการข้อสอบนี้ให้ฝ่ายวิชาการตรวจสอบทันที?');">
                            <?= svg_icon('send', 15) ?> บันทึกและส่งให้ฝ่ายวิชาการทันที
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- ตารางที่ 1: ข้อสอบย่อยรายวิชาของครูเอง (ไม่อิงฝ่ายวิชาการ) -->
<div class="card" id="myQuizzes" style="margin-bottom:22px; border-left:4px solid var(--success);">
    <div class="card-header">
        <h2><?= svg_icon('book', 19) ?> ข้อสอบย่อย / เก็บคะแนนรายวิชาของ <?= e($tName) ?> (<?= count($myQuizzes) ?> ชุด · ไม่อิงฝ่ายวิชาการ)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:190px;">ชื่อชุดข้อสอบย่อย</th>
                    <th>รายวิชา / ระดับชั้น</th>
                    <th class="text-center" style="width:135px;">จำนวนข้อ / เวลา</th>
                    <th class="text-center" style="width:125px;">คลัง / เฉลย / ตรวจ</th>
                    <th class="text-center" style="width:165px;">แสดงในหน้านักเรียน</th>
                    <th class="text-center">เครื่องมือจัดการ &amp; ตรวจ OMR</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($myQuizzes)): ?>
                    <tr>
                        <td colspan="6" class="text-center" style="padding:30px 18px; color:var(--text-muted);">
                            ยังไม่มีชุดข้อสอบย่อยของท่าน สามารถสร้างชุดข้อสอบย่อยในแท็บ <strong>"1. สร้างข้อสอบย่อยรายวิชา"</strong> ด้านบนได้ทันทีโดยไม่ต้องรอฝ่ายวิชาการ
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($myQuizzes as $es): ?>
                        <?php
                        $esId    = (int)$es['id'];
                        $isPub   = ((int)$es['is_published'] === 1);
                        $qCnt    = (int)$es['question_count'];
                        $kCnt    = (int)$es['key_sets_count'];
                        $gCnt    = (int)$es['graded_count'];
                        $totQ    = max(1, (int)$es['total_questions'] ?: 10);
                        $durMin  = max(5, (int)($es['exam_duration'] ?? 30));
                        $tNote   = trim((string)($es['teacher_note'] ?? ''));
                        $isFocus = ($focusId > 0 && $focusId === $esId);
                        ?>
                        <tr style="<?= $isFocus ? 'background:#F0FDF4;' : '' ?>">
                            <td>
                                <strong><?= e($es['project_name']) ?></strong>
                                <div style="font-size:12px; color:var(--text-muted);">ภาคเรียน <?= e($es['semester']) ?>/<?= e($es['academic_year']) ?></div>
                            </td>
                            <td>
                                <strong><?= e($es['subject_code']) ?></strong> — <?= e($es['subject_name']) ?>
                                <div style="font-size:12px; color:var(--text-muted);">ระดับชั้น <?= e($es['class_level']) ?></div>
                                <?php if ($tNote !== ''): ?>
                                    <div style="font-size:11.5px; color:var(--primary); margin-top:2px;"><?= e($tNote) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <form method="post" action="exam_submit.php" style="display:flex; flex-direction:column; gap:4px; align-items:center;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_exam_spec">
                                    <input type="hidden" name="es_id" value="<?= $esId ?>">
                                    <input type="hidden" name="teacher_note" value="<?= e($tNote) ?>">
                                    <div style="display:flex; gap:4px; align-items:center;">
                                        <input type="number" name="total_questions" value="<?= $totQ ?>" min="1" max="100" class="form-control" style="width:58px; padding:3px 6px; font-size:12px; text-align:center;">
                                        <span style="font-size:11.5px;">ข้อ</span>
                                    </div>
                                    <div style="display:flex; gap:4px; align-items:center;">
                                        <input type="number" name="exam_duration" value="<?= $durMin ?>" min="5" max="300" class="form-control" style="width:58px; padding:3px 6px; font-size:12px; text-align:center;">
                                        <span style="font-size:11px; color:var(--text-muted);">น.</span>
                                        <button type="submit" class="btn btn-secondary btn-sm" style="padding:2px 6px;" title="บันทึกจำนวนข้อและเวลา"><?= svg_icon('save', 12) ?></button>
                                    </div>
                                </form>
                            </td>
                            <td class="text-center">
                                <div style="font-size:12px;">คลัง: <strong><?= $qCnt ?></strong> ข้อ</div>
                                <div style="font-size:12px;">เฉลย: <strong style="color:<?= $kCnt > 0 ? 'var(--success)' : 'var(--text-muted)' ?>;"><?= $kCnt > 0 ? $kCnt . ' ชุด' : 'ยังไม่มี' ?></strong></div>
                                <div style="font-size:11.5px; color:var(--primary);">ตรวจแล้ว <?= $gCnt ?> คน</div>
                            </td>
                            <td class="text-center">
                                <div style="margin-bottom:5px;">
                                    <span class="badge <?= $isPub ? 'badge-published' : 'badge-draft' ?>">
                                        <?= $isPub ? 'แสดงในหน้านักเรียนแล้ว' : 'ซ่อนผลไว้ก่อน' ?>
                                    </span>
                                </div>
                                <form method="post" action="exam_submit.php" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_quiz_publish">
                                    <input type="hidden" name="es_id" value="<?= $esId ?>">
                                    <button type="submit" class="btn <?= $isPub ? 'btn-warning' : 'btn-success' ?> btn-sm" style="font-size:11.5px; padding:3px 8px;">
                                        <?= svg_icon($isPub ? 'eye_off' : 'eye', 12) ?> <?= $isPub ? 'ซ่อนผล' : 'เปิดให้เด็กดู' ?>
                                    </button>
                                </form>
                            </td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:4px; flex-wrap:wrap; justify-content:center;">
                                    <a href="questions.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm"><?= svg_icon('book', 13) ?> คลังข้อสอบ</a>
                                    <a href="exam_paper.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm"><?= svg_icon('shuffle', 13) ?> ชุดข้อสอบ/เฉลย</a>
                                    <a href="answer_sheet.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm"><?= svg_icon('omr', 13) ?> OMR</a>
                                    <a href="omr_grader.php?es_id=<?= $esId ?>" class="btn btn-success btn-sm"><?= svg_icon('camera', 13) ?> ตรวจ OMR</a>
                                    <a href="score_report.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm"><?= svg_icon('chart', 13) ?> รายงาน</a>
                                    <form method="post" action="exam_submit.php" style="display:inline;" onsubmit="return confirm('ยืนยันลบชุดข้อสอบย่อย \"<?= e($es['project_name']) ?>\" และผลสอบของชุดนี้?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_teacher_quiz">
                                        <input type="hidden" name="es_id" value="<?= $esId ?>">
                                        <button type="submit" class="btn btn-danger btn-sm" title="ลบชุดข้อสอบย่อย"><?= svg_icon('trash', 13) ?></button>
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

<!-- ตารางที่ 2: ข้อสอบกลางภาค / ปลายภาค (ส่งให้ฝ่ายวิชาการตรวจรับ) -->
<div class="card" id="centralExams">
    <div class="card-header">
        <h2><?= svg_icon('clipboard', 19) ?> ข้อสอบกลางภาค / ปลายภาคที่ส่งให้ฝ่ายวิชาการ (<?= count($centralExams) ?> รายการ)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:170px;">รอบการสอบกลาง</th>
                    <th>รายวิชา / ระดับชั้น</th>
                    <th class="text-center" style="width:135px;">จำนวนข้อ / เวลา</th>
                    <th class="text-center" style="width:125px;">ความพร้อม</th>
                    <th style="width:205px;">สถานะส่งฝ่ายวิชาการ</th>
                    <th class="text-center">จัดการ &amp; ส่งข้อสอบ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($centralExams)): ?>
                    <tr>
                        <td colspan="6" class="text-center" style="padding:30px 18px; color:var(--text-muted);">
                            ยังไม่มีรายการข้อสอบกลาง (กลางภาค/ปลายภาค) ที่ส่งให้ฝ่ายวิชาการ สามารถเปิดชุดสอบกลางได้ที่แท็บ <strong>"2. เปิดชุดสอบกลาง &amp; ส่งให้ฝ่ายวิชาการ"</strong> ด้านบน
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($centralExams as $es): ?>
                        <?php
                        $esId    = (int)$es['id'];
                        $stCode  = strtolower((string)($es['submission_status'] ?? 'draft'));
                        $stMeta  = exam_submission_status_meta($stCode);
                        $qCnt    = (int)$es['question_count'];
                        $kCnt    = (int)$es['key_sets_count'];
                        $gCnt    = (int)$es['graded_count'];
                        $totQ    = max(1, (int)$es['total_questions'] ?: 20);
                        $durMin  = max(10, (int)($es['exam_duration'] ?? 60));
                        $tNote   = trim((string)($es['teacher_note'] ?? ''));
                        $revNote = trim((string)($es['review_note'] ?? ''));
                        $subAt   = trim((string)($es['submitted_at'] ?? ''));
                        $isFocus = ($focusId > 0 && $focusId === $esId);
                        ?>
                        <tr style="<?= $isFocus ? 'background:#EFF6FF;' : ($stCode === 'revision' ? 'background:#FEF2F2;' : '') ?>">
                            <td>
                                <strong><?= e($es['project_name']) ?></strong>
                                <div style="font-size:12px; color:var(--text-muted);">ภาคเรียน <?= e($es['semester']) ?>/<?= e($es['academic_year']) ?></div>
                            </td>
                            <td>
                                <strong><?= e($es['subject_code']) ?></strong> — <?= e($es['subject_name']) ?>
                                <div style="font-size:12px; color:var(--text-muted);">ระดับชั้น <?= e($es['class_level']) ?></div>
                                <?php if ($tNote !== ''): ?>
                                    <div style="font-size:11.5px; color:var(--primary); margin-top:2px;">หมายเหตุครู: <?= e($tNote) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($stCode === 'draft' || $stCode === 'revision'): ?>
                                    <form method="post" action="exam_submit.php" style="display:flex; flex-direction:column; gap:4px; align-items:center;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_exam_spec">
                                        <input type="hidden" name="es_id" value="<?= $esId ?>">
                                        <input type="hidden" name="teacher_note" value="<?= e($tNote) ?>">
                                        <div style="display:flex; gap:4px; align-items:center;">
                                            <input type="number" name="total_questions" value="<?= $totQ ?>" min="1" max="100" class="form-control" style="width:58px; padding:3px 6px; font-size:12px; text-align:center;">
                                            <span style="font-size:11.5px;">ข้อ</span>
                                        </div>
                                        <div style="display:flex; gap:4px; align-items:center;">
                                            <input type="number" name="exam_duration" value="<?= $durMin ?>" min="10" max="300" class="form-control" style="width:58px; padding:3px 6px; font-size:12px; text-align:center;">
                                            <span style="font-size:11px; color:var(--text-muted);">น.</span>
                                            <button type="submit" class="btn btn-secondary btn-sm" style="padding:2px 6px;" title="บันทึกจำนวนข้อและเวลา"><?= svg_icon('save', 12) ?></button>
                                        </div>
                                    </form>
                                <?php else: ?>
                                    <strong><?= $totQ ?> ข้อ</strong>
                                    <div style="font-size:12px; color:var(--text-muted);"><?= $durMin ?> นาที</div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div style="font-size:12px;">คลัง: <strong><?= $qCnt ?></strong> ข้อ</div>
                                <div style="font-size:12px;">เฉลย: <strong style="color:<?= $kCnt > 0 ? 'var(--success)' : 'var(--text-muted)' ?>;"><?= $kCnt > 0 ? $kCnt . ' ชุด' : 'ยังไม่มี' ?></strong></div>
                                <?php if ($gCnt > 0): ?>
                                    <div style="font-size:11.5px; color:var(--primary);">ตรวจแล้ว <?= $gCnt ?> คน</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($stMeta['badge']) ?>"><?= e($stMeta['short']) ?></span>
                                <?php if ($subAt !== ''): ?>
                                    <div style="font-size:11px; color:var(--text-muted); margin-top:3px;">ส่งเมื่อ: <?= e(format_thai_datetime($subAt)) ?></div>
                                <?php endif; ?>
                                <?php if ($revNote !== ''): ?>
                                    <div style="margin-top:5px; padding:5px 8px; border-radius:6px; font-size:12px; background:<?= $stCode === 'revision' ? '#FEE2E2' : '#ECFDF5' ?>; color:<?= $stCode === 'revision' ? '#991B1B' : '#065F46' ?>;">
                                        <strong>ฝ่ายวิชาการ:</strong> <?= e($revNote) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div style="display:flex; flex-direction:column; gap:6px; align-items:center;">
                                    <div style="display:inline-flex; gap:4px; flex-wrap:wrap; justify-content:center;">
                                        <a href="questions.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm"><?= svg_icon('book', 13) ?> คลังข้อสอบ</a>
                                        <a href="exam_paper.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm"><?= svg_icon('shuffle', 13) ?> ชุดข้อสอบ/เฉลย</a>
                                        <a href="answer_sheet.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm"><?= svg_icon('omr', 13) ?> OMR</a>
                                        <a href="omr_grader.php?es_id=<?= $esId ?>" class="btn btn-primary btn-sm"><?= svg_icon('camera', 13) ?> ตรวจ OMR</a>
                                    </div>

                                    <div style="display:inline-flex; gap:5px; flex-wrap:wrap; justify-content:center;">
                                        <?php if ($stCode === 'draft' || $stCode === 'revision'): ?>
                                            <form method="post" action="exam_submit.php" style="display:inline;" onsubmit="return confirm('ยืนยันส่งข้อสอบวิชา <?= e($es['subject_code']) ?> (จำนวน <?= $totQ ?> ข้อ) ให้ฝ่ายวิชาการตรวจรับ?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="submit_to_admin">
                                                <input type="hidden" name="es_id" value="<?= $esId ?>">
                                                <input type="hidden" name="total_questions" value="<?= $totQ ?>">
                                                <input type="hidden" name="exam_duration" value="<?= $durMin ?>">
                                                <input type="hidden" name="teacher_note" value="<?= e($tNote) ?>">
                                                <button type="submit" class="btn btn-success btn-sm">
                                                    <?= svg_icon('send', 13) ?> <?= $stCode === 'revision' ? 'ส่งแก้ไขให้ฝ่ายวิชาการอีกครั้ง' : 'ส่งข้อสอบให้ฝ่ายวิชาการ' ?>
                                                </button>
                                            </form>
                                            <?php if ($gCnt === 0): ?>
                                                <form method="post" action="exam_submit.php" style="display:inline;" onsubmit="return confirm('ยืนยันลบชุดข้อสอบฉบับร่างนี้?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="delete_draft_exam">
                                                    <input type="hidden" name="es_id" value="<?= $esId ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm" title="ลบฉบับร่าง"><?= svg_icon('trash', 13) ?></button>
                                                </form>
                                            <?php endif; ?>
                                        <?php elseif ($stCode === 'submitted'): ?>
                                            <form method="post" action="exam_submit.php" style="display:inline;" onsubmit="return confirm('ดึงข้อสอบกลับเป็นฉบับร่างเพื่อแก้ไขก่อนฝ่ายวิชาการอนุมัติ?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="withdraw_submission">
                                                <input type="hidden" name="es_id" value="<?= $esId ?>">
                                                <button type="submit" class="btn btn-warning btn-sm">
                                                    <?= svg_icon('edit', 13) ?> ดึงกลับเพื่อแก้ไข
                                                </button>
                                            </form>
                                        <?php elseif ($stCode === 'approved'): ?>
                                            <a href="score_report.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm"><?= svg_icon('chart', 13) ?> รายงานผลสอบ</a>
                                        <?php endif; ?>
                                    </div>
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
document.querySelectorAll('.q-preset-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var id = this.getAttribute('data-target') || 'inputQuizQ';
        var inp = document.getElementById(id);
        if (inp) inp.value = this.getAttribute('data-q') || '20';
    });
});
document.querySelectorAll('.qt-preset-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var inp = document.getElementById('inputQuizTitle');
        if (inp) inp.value = this.getAttribute('data-t') || '';
    });
});
</script>

<?php render_teacher_layout_end(); ?>
