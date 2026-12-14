<?php
require_once __DIR__ . '/includes/bootstrap.php';

$student = require_student();
$s   = get_settings();
$pdo = db();

$studentId   = (string)$student['student_id'];
$requireEval = ($s['require_teacher_eval'] ?? '1') === '1';
$evalQuestions = get_eval_questions($s);

// ===================== รับคำขอส่งแบบประเมินครูผู้สอน (POST) =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'submit_evaluation') {
    $postProjId = (int)($_POST['project_id'] ?? 0);
    $postSubj   = trim((string)($_POST['subject_code'] ?? ''));

    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ) กรุณาลองใหม่');
        redirect('student_dashboard.php' . ($postProjId > 0 ? '?project=' . $postProjId : ''));
    }

    // ตรวจสอบว่านักเรียนมีผลสอบในโครงการที่ประกาศผลและรายวิชานี้จริง
    $checkStmt = $pdo->prepare("
        SELECT er.subject_code,
               COALESCE(es.subject_name, er.subject_code) AS subject_name,
               COALESCE(es.teacher_name, '-') AS teacher_name
        FROM exam_results er
        INNER JOIN exam_projects ep ON ep.id = er.portal_project_id
        LEFT JOIN exam_subjects es
            ON es.portal_project_id = er.portal_project_id
           AND es.subject_code = er.subject_code
           AND (es.class_level = er.student_level OR es.class_level = '')
        WHERE er.portal_project_id = :pid AND er.student_id = :sid AND er.subject_code = :code AND ep.is_published = 1 AND COALESCE(ep.project_scope, 'central') = 'central'
        LIMIT 1
    ");
    $checkStmt->execute([':pid' => $postProjId, ':sid' => $studentId, ':code' => $postSubj]);
    $subjRow = $checkStmt->fetch();

    if (!$subjRow) {
        set_flash('error', 'ไม่พบรายวิชาที่ต้องการประเมินในโครงการสอบนี้');
        redirect('student_dashboard.php' . ($postProjId > 0 ? '?project=' . $postProjId : ''));
    }

    $q = [];
    $valid = true;
    for ($i = 1; $i <= 5; $i++) {
        $val = (int)($_POST['q' . $i] ?? 0);
        if ($val < 1 || $val > 5) {
            $valid = false;
            break;
        }
        $q[$i] = $val;
    }

    if (!$valid) {
        set_flash('error', 'กรุณาให้คะแนนประเมินครบทั้ง 5 หัวข้อ (ระดับ 1–5)');
        redirect('student_dashboard.php?project=' . $postProjId);
    }

    $avgScore = round(($q[1] + $q[2] + $q[3] + $q[4] + $q[5]) / 5.0, 2);
    $comment  = trim((string)($_POST['comment'] ?? ''));
    if (strlen($comment) > 1000) {
        $comment = substr($comment, 0, 1000);
    }

    $insEval = $pdo->prepare("
        INSERT INTO teacher_evaluations
            (portal_project_id, subject_code, subject_name, teacher_name, student_id, q1, q2, q3, q4, q5, avg_score, comment, submitted_ip, created_at)
        VALUES
            (:pid, :code, :sname, :tname, :sid, :q1, :q2, :q3, :q4, :q5, :avg, :cmt, :ip, :t)
        ON CONFLICT(portal_project_id, subject_code, student_id) DO UPDATE SET
            subject_name = excluded.subject_name,
            teacher_name = excluded.teacher_name,
            q1 = excluded.q1,
            q2 = excluded.q2,
            q3 = excluded.q3,
            q4 = excluded.q4,
            q5 = excluded.q5,
            avg_score = excluded.avg_score,
            comment = excluded.comment,
            submitted_ip = excluded.submitted_ip,
            created_at = excluded.created_at
    ");
    $insEval->execute([
        ':pid'   => $postProjId,
        ':code'  => $postSubj,
        ':sname' => (string)$subjRow['subject_name'],
        ':tname' => (string)$subjRow['teacher_name'],
        ':sid'   => $studentId,
        ':q1'    => $q[1],
        ':q2'    => $q[2],
        ':q3'    => $q[3],
        ':q4'    => $q[4],
        ':q5'    => $q[5],
        ':avg'   => $avgScore,
        ':cmt'   => $comment,
        ':ip'    => get_client_ip(),
        ':t'     => date('Y-m-d H:i:s'),
    ]);

    set_flash('success', "บันทึกแบบประเมินครูผู้สอนรายวิชา {$postSubj} ({$subjRow['subject_name']}) เรียบร้อยแล้ว ปลดล็อกคะแนนสอบวิชานี้ให้คุณแล้ว");
    redirect('student_dashboard.php?project=' . $postProjId);
}

// ดึงโครงการสอบกลางของฝ่ายวิชาการที่ประกาศผลแล้วทั้งหมดที่นักเรียนคนนี้มีผลสอบ (แยกขาดจากข้อสอบย่อยรายวิชาของครู)
$projStmt = $pdo->prepare("
    SELECT DISTINCT ep.id, ep.project_name, ep.academic_year, ep.semester, ep.imported_at
    FROM exam_projects ep
    INNER JOIN exam_results er ON er.portal_project_id = ep.id
    WHERE er.student_id = :sid AND ep.is_published = 1 AND COALESCE(ep.project_scope, 'central') = 'central'
    ORDER BY ep.academic_year DESC, ep.semester DESC, ep.id DESC
");
$projStmt->execute([':sid' => $studentId]);
$studentProjects = $projStmt->fetchAll();

// ดึงผลสอบย่อย / ทดสอบเก็บคะแนนรายวิชาที่ครูประจำวิชาเปิดแสดงผล (แยกตามรายวิชา ไม่อิงระบบสอบกลางของฝ่ายวิชาการ)
$quizStmt = $pdo->prepare("
    SELECT er.portal_project_id,
           ep.project_name AS quiz_title,
           ep.semester,
           ep.academic_year,
           er.subject_code,
           COALESCE(es.subject_name, sb.subject_name, er.subject_code) AS subject_name,
           COALESCE(sg.group_name, 'ไม่ระบุกลุ่มสาระ') AS group_name,
           COALESCE(es.teacher_name, '-') AS teacher_name,
           er.score,
           COALESCE(NULLIF(es.total_questions, 0), NULLIF(er.total_questions, 0), 0) AS max_score,
           er.imported_at
    FROM exam_results er
    INNER JOIN exam_projects ep ON ep.id = er.portal_project_id
    LEFT JOIN exam_subjects es
        ON es.portal_project_id = er.portal_project_id
       AND es.subject_code = er.subject_code
       AND (es.class_level = er.student_level OR es.class_level = '')
    LEFT JOIN subjects sb ON sb.subject_code = er.subject_code
    LEFT JOIN subject_groups sg ON sg.id = sb.group_id
    WHERE er.student_id = :sid
      AND ep.is_published = 1
      AND COALESCE(ep.project_scope, 'central') = 'quiz'
    GROUP BY er.id
    ORDER BY er.subject_code ASC, ep.academic_year DESC, ep.semester DESC, er.imported_at DESC, ep.id DESC
");
$quizStmt->execute([':sid' => $studentId]);
$studentQuizRows       = $quizStmt->fetchAll();
$studentQuizTotalCount = count($studentQuizRows);
$studentQuizBySubject  = [];
foreach ($studentQuizRows as $qr) {
    $scKey = (string)$qr['subject_code'];
    if (!isset($studentQuizBySubject[$scKey])) {
        $studentQuizBySubject[$scKey] = [
            'subject_code' => $scKey,
            'subject_name' => (string)$qr['subject_name'],
            'group_name'   => (string)$qr['group_name'],
            'teacher_name' => (string)$qr['teacher_name'],
            'items'        => [],
        ];
    }
    $scVal = (float)$qr['score'];
    $mxVal = (int)$qr['max_score'];
    $pct   = $mxVal > 0 ? round(($scVal / $mxVal) * 100, 1) : 0.0;
    $qr['percent'] = $pct;
    $qr['eval']    = score_evaluation($pct);
    $studentQuizBySubject[$scKey]['items'][] = $qr;
}

// ดึงรายการวิชาที่นักเรียนคนนี้ประเมินแล้วทั้งหมด (แยกตาม project_id -> subject_code)
$allEvaluatedByProj = [];
$evStmt = $pdo->prepare('SELECT portal_project_id, subject_code, avg_score, created_at FROM teacher_evaluations WHERE student_id = :sid');
$evStmt->execute([':sid' => $studentId]);
foreach ($evStmt->fetchAll() as $evRow) {
    $allEvaluatedByProj[(int)$evRow['portal_project_id']][(string)$evRow['subject_code']] = $evRow;
}

// โหมดแสดงผล 5 หมวดหลัก:
// 1. news (ข่าวประกาศ) | 2. timetable (ตารางเรียน จ.-ศ.) | 3. schedule (ปฏิทินและตารางสอบ)
// 4. grades (เวลาเรียนและเกรด ปพ.5) | 5. project / history (ผลคะแนนสอบและประวัติย้อนหลัง)
$reqView     = trim((string)($_GET['view'] ?? ''));
$studentLvl  = (string)$student['level'];
$studentRoom = (string)$student['room'];
$defTerm     = current_academic_term();

// ---------- หมวด 1: ข่าวประกาศจากฝ่ายวิชาการและครูผู้สอน ----------
$annStmt = $pdo->prepare("
    SELECT * FROM announcements
    WHERE is_active = 1
      AND target_audience IN ('all', 'students')
      AND (target_level = '' OR target_level = :lvl)
      AND (target_room = '' OR target_room = :rm)
    ORDER BY is_pinned DESC, id DESC
");
$annStmt->execute([':lvl' => $studentLvl, ':rm' => $studentRoom]);
$studentAnnouncements = $annStmt->fetchAll();
$pinnedAnnouncements  = array_values(array_filter($studentAnnouncements, function ($a) {
    return (int)$a['is_pinned'] === 1;
}));
$annSrcFilter = trim((string)($_GET['src'] ?? 'all'));
if (!in_array($annSrcFilter, ['all', 'admin', 'teacher'], true)) {
    $annSrcFilter = 'all';
}

// ---------- หมวด 2: ตารางเรียนประจำสัปดาห์ (จ.-ศ.) ----------
$ttTermsStmt = $pdo->prepare("
    SELECT DISTINCT semester, academic_year FROM class_timetables
    WHERE class_level = :lvl AND (room = :rm OR room = '')
    ORDER BY academic_year DESC, semester DESC
");
$ttTermsStmt->execute([':lvl' => $studentLvl, ':rm' => $studentRoom]);
$ttTerms = $ttTermsStmt->fetchAll();

$ttSem  = trim((string)($_GET['tt_sem'] ?? ''));
$ttYear = trim((string)($_GET['tt_year'] ?? ''));
if (($ttSem === '' || $ttYear === '') && !empty($ttTerms)) {
    $ttSem  = (string)$ttTerms[0]['semester'];
    $ttYear = (string)$ttTerms[0]['academic_year'];
} elseif ($ttSem === '' || $ttYear === '') {
    $ttSem  = $defTerm['semester'];
    $ttYear = $defTerm['academic_year'];
}

$ttGrid  = [];
$ttCount = 0;
$ttSlotStmt = $pdo->prepare("
    SELECT * FROM class_timetables
    WHERE semester = :s AND academic_year = :y AND class_level = :lvl AND (room = :rm OR room = '')
    ORDER BY CASE WHEN room = :rm2 THEN 1 ELSE 0 END ASC, day_of_week ASC, period_no ASC
");
$ttSlotStmt->execute([':s' => $ttSem, ':y' => $ttYear, ':lvl' => $studentLvl, ':rm' => $studentRoom, ':rm2' => $studentRoom]);
foreach ($ttSlotStmt->fetchAll() as $slot) {
    $d = (int)$slot['day_of_week'];
    $p = (int)$slot['period_no'];
    if (!isset($ttGrid[$d][$p])) {
        $ttCount++;
    }
    $ttGrid[$d][$p] = $slot;
}
$schoolTtCfg   = school_timetable_config();
$schoolPeriods = $schoolTtCfg['periods'];
$ttLunchAfter  = (int)$schoolTtCfg['lunch_after'];
$ttLunchText   = $schoolTtCfg['lunch_label'] . ' (' . $schoolTtCfg['lunch_start'] . '–' . $schoolTtCfg['lunch_end'] . ' น.)';

// ---------- หมวด 3: ปฏิทินและตารางสอบ ----------
$stuSchedStmt = $pdo->prepare("
    SELECT sc.*, ep.project_name, ep.semester, ep.academic_year
    FROM exam_schedules sc
    INNER JOIN exam_projects ep ON ep.id = sc.portal_project_id
    WHERE sc.class_level = '' OR sc.class_level = :lvl
    ORDER BY sc.exam_date ASC, sc.start_time ASC, sc.id ASC
");
$stuSchedStmt->execute([':lvl' => $studentLvl]);
$studentSchedules = $stuSchedStmt->fetchAll();

$todayYmd = date('Y-m-d');
$schedulesByDate = [];
$upcomingSchedules = [];
foreach ($studentSchedules as $sc) {
    $d = (string)$sc['exam_date'];
    $schedulesByDate[$d][] = $sc;
    if ($d >= $todayYmd) {
        $upcomingSchedules[] = $sc;
    }
}
$nextExam = !empty($upcomingSchedules) ? $upcomingSchedules[0] : null;
$nextExamDays = null;
if ($nextExam !== null) {
    $nextExamDays = (int)floor((strtotime((string)$nextExam['exam_date']) - strtotime($todayYmd)) / 86400);
}

// เดือนที่กำลังเปิดดูในปฏิทิน (YYYY-MM)
$calYm = trim((string)($_GET['ym'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}$/', $calYm)) {
    if ($nextExam !== null) {
        $calYm = substr((string)$nextExam['exam_date'], 0, 7);
    } elseif (!empty($studentSchedules)) {
        $calYm = substr((string)$studentSchedules[count($studentSchedules) - 1]['exam_date'], 0, 7);
    } else {
        $calYm = date('Y-m');
    }
}

// ---------- หมวด 4: สถิติเวลาเรียน และเกรด ปพ.5 ที่อนุมัติแล้ว ----------
$gradeTermsStmt = $pdo->prepare("
    SELECT DISTINCT gs.semester, gs.academic_year
    FROM grade_records gr
    INNER JOIN grade_structures gs ON gs.id = gr.structure_id
    WHERE gr.student_id = :sid AND gs.is_published = 1
    ORDER BY gs.academic_year DESC, gs.semester DESC
");
$gradeTermsStmt->execute([':sid' => $studentId]);
$gradeTerms = $gradeTermsStmt->fetchAll();

$gSem  = trim((string)($_GET['g_sem'] ?? ''));
$gYear = trim((string)($_GET['g_year'] ?? ''));
if (($gSem === '' || $gYear === '') && !empty($gradeTerms)) {
    $gSem  = (string)$gradeTerms[0]['semester'];
    $gYear = (string)$gradeTerms[0]['academic_year'];
} elseif ($gSem === '' || $gYear === '') {
    $gSem  = $defTerm['semester'];
    $gYear = $defTerm['academic_year'];
}

$approvedGradesStmt = $pdo->prepare("
    SELECT gs.subject_code, gs.subject_name, gs.credits, gs.teacher_name,
           gs.w_collect1, gs.w_midterm, gs.w_collect2, gs.w_final,
           gs.label_c1, gs.label_mid, gs.label_c2, gs.label_fin,
           gr.s_collect1, gr.s_midterm, gr.s_collect2, gr.s_final,
           gr.total_score, gr.grade_code, gr.special_status, gr.note
    FROM grade_records gr
    INNER JOIN grade_structures gs ON gs.id = gr.structure_id
    WHERE gr.student_id = :sid AND gs.is_published = 1
      AND gs.semester = :sem AND gs.academic_year = :yr
    ORDER BY gs.subject_code ASC
");
$approvedGradesStmt->execute([':sid' => $studentId, ':sem' => $gSem, ':yr' => $gYear]);
$approvedGrades = $approvedGradesStmt->fetchAll();

// รายวิชาที่ลงทะเบียนเรียนของห้องเรียนนี้ในภาคเรียนที่เลือก (แยกตามกลุ่มสาระการเรียนรู้)
$stuRegStmt = $pdo->prepare("
    SELECT cr.*, COALESCE(NULLIF(cr.group_name, ''), sg.group_name, 'ไม่ระบุกลุ่มสาระ') AS disp_group,
           COALESCE(sg.sort_order, 99) AS g_sort
    FROM course_registrations cr
    LEFT JOIN subject_groups sg ON sg.id = cr.group_id
    WHERE cr.semester = :sem AND cr.academic_year = :yr AND cr.class_level = :lvl
      AND (cr.room = '' OR cr.room = :rm)
    ORDER BY g_sort ASC, cr.subject_type ASC, cr.subject_code ASC
");
$stuRegStmt->execute([':sem' => $gSem, ':yr' => $gYear, ':lvl' => $studentLvl, ':rm' => $studentRoom]);
$studentRegisteredCourses = $stuRegStmt->fetchAll();
$stuRegTotalCredits = 0.0;
foreach ($studentRegisteredCourses as $src) {
    $stuRegTotalCredits += (float)$src['credits'];
}

// ดึงรายละเอียดคะแนนเก็บรายชิ้นงานของนักเรียน (เฉพาะรายการที่ครูเปิด show_to_student = 1) พร้อมคำนวณเฉลี่ยตามโครงสร้าง
$stuFormativeBySubj = [];
$stuFormativeTotal  = 0;
$stuMissingItems    = 0;
$fiStmt = $pdo->prepare("
    SELECT gi.id AS item_id, gi.structure_id, gi.slot_key, gi.title, gi.max_score,
           gs.subject_code, gs.subject_name, gs.teacher_name, gs.semester, gs.academic_year,
           gs.w_collect1, gs.w_midterm, gs.w_collect2, gs.w_final,
           gs.label_c1, gs.label_mid, gs.label_c2, gs.label_fin,
           gis.raw_score, gis.updated_at AS scored_at
    FROM grade_items gi
    INNER JOIN grade_structures gs ON gs.id = gi.structure_id
    LEFT JOIN grade_item_scores gis ON gis.item_id = gi.id AND gis.student_id = :sid
    WHERE gi.show_to_student = 1
      AND gs.semester = :sem
      AND gs.academic_year = :yr
      AND (gs.class_level = '' OR gs.class_level = :lvl)
    ORDER BY gs.subject_code ASC,
             CASE gi.slot_key WHEN 'collect1' THEN 1 WHEN 'midterm' THEN 2 WHEN 'collect2' THEN 3 ELSE 4 END ASC,
             gi.sort_order ASC, gi.id ASC
");
$fiStmt->execute([':sid' => $studentId, ':sem' => $gSem, ':yr' => $gYear, ':lvl' => $studentLvl]);
foreach ($fiStmt->fetchAll() as $fr) {
    $scKey = (string)$fr['subject_code'];
    $sk    = (string)$fr['slot_key'];
    if (!isset($stuFormativeBySubj[$scKey])) {
        $stuFormativeBySubj[$scKey] = [
            'subject_code' => $scKey,
            'subject_name' => (string)$fr['subject_name'],
            'teacher_name' => (string)$fr['teacher_name'],
            'slots'        => [],
        ];
    }
    if (!isset($stuFormativeBySubj[$scKey]['slots'][$sk])) {
        $lblMap = [
            'collect1' => [(string)$fr['label_c1'],  (float)$fr['w_collect1']],
            'midterm'  => [(string)$fr['label_mid'], (float)$fr['w_midterm']],
            'collect2' => [(string)$fr['label_c2'],  (float)$fr['w_collect2']],
            'final'    => [(string)$fr['label_fin'], (float)$fr['w_final']],
        ];
        $stuFormativeBySubj[$scKey]['slots'][$sk] = [
            'label'   => $lblMap[$sk][0] ?? $sk,
            'weight'  => $lblMap[$sk][1] ?? 0.0,
            'raw_sum' => 0.0,
            'raw_max' => 0.0,
            'items'   => [],
        ];
    }
    $hasScore = ($fr['raw_score'] !== null && $fr['raw_score'] !== '');
    $rawVal   = $hasScore ? max(0.0, min((float)$fr['max_score'], (float)$fr['raw_score'])) : 0.0;
    if (!$hasScore) {
        $stuMissingItems++;
    }
    $stuFormativeTotal++;
    $stuFormativeBySubj[$scKey]['slots'][$sk]['raw_sum'] += $rawVal;
    $stuFormativeBySubj[$scKey]['slots'][$sk]['raw_max'] += (float)$fr['max_score'];
    $stuFormativeBySubj[$scKey]['slots'][$sk]['items'][] = [
        'title'     => (string)$fr['title'],
        'max_score' => (float)$fr['max_score'],
        'has_score' => $hasScore,
        'raw_score' => $rawVal,
    ];
}

$stuTotalCredits = 0.0;
$stuGpaCredits   = 0.0;
$stuWeightedSum  = 0.0;
foreach ($approvedGrades as $ag) {
    $cr = max(0.0, (float)$ag['credits']);
    $stuTotalCredits += $cr;
    $gc = trim((string)$ag['grade_code']);
    if (is_numeric($gc)) {
        $stuGpaCredits  += $cr;
        $stuWeightedSum += ((float)$gc * $cr);
    }
}
$stuGpa = $stuGpaCredits > 0 ? round($stuWeightedSum / $stuGpaCredits, 2) : null;

$attSumStmt = $pdo->prepare("
    SELECT ar.subject_code,
           COALESCE(sb.subject_name, ar.subject_code) AS subject_name,
           COUNT(*) AS total_periods,
           SUM(CASE WHEN ar.status = 'present' THEN 1 ELSE 0 END) AS cnt_present,
           SUM(CASE WHEN ar.status = 'late' THEN 1 ELSE 0 END) AS cnt_late,
           SUM(CASE WHEN ar.status = 'leave' THEN 1 ELSE 0 END) AS cnt_leave,
           SUM(CASE WHEN ar.status = 'absent' THEN 1 ELSE 0 END) AS cnt_absent,
           SUM(CASE WHEN ar.status = 'truant' THEN 1 ELSE 0 END) AS cnt_truant
    FROM attendance_records ar
    LEFT JOIN subjects sb ON sb.subject_code = ar.subject_code
    WHERE ar.student_id = :sid
    GROUP BY ar.subject_code
    ORDER BY ar.subject_code ASC
");
$attSumStmt->execute([':sid' => $studentId]);
$attSummary = $attSumStmt->fetchAll();

$attTotalAll = 0;
$attAttendAll = 0;
$attRiskCount = 0;
foreach ($attSummary as &$asRow) {
    $tot = (int)$asRow['total_periods'];
    $att = (int)$asRow['cnt_present'] + (int)$asRow['cnt_late'];
    $pct = $tot > 0 ? round(($att / $tot) * 100, 1) : 100.0;
    $asRow['pct']     = $pct;
    $asRow['is_risk'] = ($tot > 0 && $pct < 80.0);
    if ($asRow['is_risk']) {
        $attRiskCount++;
    }
    $attTotalAll  += $tot;
    $attAttendAll += $att;
}
unset($asRow);
$overallAttPct = $attTotalAll > 0 ? round(($attAttendAll / $attTotalAll) * 100, 1) : null;

$recentAttStmt = $pdo->prepare("
    SELECT ar.*, COALESCE(sb.subject_name, ar.subject_code) AS subject_name
    FROM attendance_records ar
    LEFT JOIN subjects sb ON sb.subject_code = ar.subject_code
    WHERE ar.student_id = :sid
    ORDER BY ar.attend_date DESC, ar.period_no DESC, ar.id DESC
    LIMIT 15
");
$recentAttStmt->execute([':sid' => $studentId]);
$recentAttLogs = $recentAttStmt->fetchAll();

// ---------- หมวด 6: คะแนนความประพฤติ (รวมพฤติกรรม + หักคะแนนเช็คชื่อตามเกณฑ์ฝ่ายกิจการนักเรียน/ปกครอง) ----------
$stuConductCfg = conduct_config();
$stuConduct    = get_student_conduct_summary($studentId, $gSem, $gYear, true);

// กำหนดโหมดเริ่มต้นอย่างเหมาะสม
if (isset($_GET['project'])) {
    $viewMode = 'project';
} elseif (in_array($reqView, ['news', 'timetable', 'schedule', 'grades', 'conduct', 'project', 'history'], true)) {
    $viewMode = $reqView;
} elseif (!empty($studentProjects)) {
    $viewMode = 'project';
} elseif (!empty($studentAnnouncements)) {
    $viewMode = 'news';
} elseif ($ttCount > 0) {
    $viewMode = 'timetable';
} elseif (!empty($studentSchedules)) {
    $viewMode = 'schedule';
} elseif (!empty($approvedGrades) || !empty($attSummary) || $studentQuizTotalCount > 0 || $stuFormativeTotal > 0 || !empty($studentRegisteredCourses)) {
    $viewMode = 'grades';
} else {
    $viewMode = 'news';
}
$selectedProjectId = isset($_GET['project']) ? (int)$_GET['project'] : 0;
if ($selectedProjectId === 0 && !empty($studentProjects)) {
    $selectedProjectId = (int)$studentProjects[0]['id'];
}

$selectedProject = null;
foreach ($studentProjects as $p) {
    if ((int)$p['id'] === $selectedProjectId) {
        $selectedProject = $p;
        break;
    }
}
if ($selectedProject === null && !empty($studentProjects)) {
    $selectedProject = $studentProjects[0];
    $selectedProjectId = (int)$selectedProject['id'];
}

// ดึงคะแนนรายวิชาของโครงการที่เลือก + ค่าเฉลี่ยระดับชั้น
$subjectScores = [];
$unlockedScores = [];
$pendingEvalSubjects = [];

if ($selectedProject !== null) {
    $scoreStmt = $pdo->prepare("
        SELECT er.subject_code,
               er.score,
               er.student_level,
               er.student_room,
               er.total_questions AS result_total,
               COALESCE(es.subject_name, er.subject_code) AS subject_name,
               COALESCE(es.teacher_name, '-') AS teacher_name,
               COALESCE(NULLIF(es.total_questions, 0), NULLIF(er.total_questions, 0), 0) AS max_score,
               (
                   SELECT AVG(er2.score)
                   FROM exam_results er2
                   WHERE er2.portal_project_id = er.portal_project_id
                     AND er2.subject_code = er.subject_code
                     AND (er.student_level = '' OR er2.student_level = er.student_level)
               ) AS class_avg_score
        FROM exam_results er
        LEFT JOIN exam_subjects es
            ON es.portal_project_id = er.portal_project_id
           AND es.subject_code = er.subject_code
           AND (es.class_level = er.student_level OR es.class_level = '')
        WHERE er.portal_project_id = :pid AND er.student_id = :sid
        GROUP BY er.id
        ORDER BY er.subject_code ASC
    ");
    $scoreStmt->execute([':pid' => $selectedProjectId, ':sid' => $studentId]);
    $projEvalMap = $allEvaluatedByProj[$selectedProjectId] ?? [];

    foreach ($scoreStmt->fetchAll() as $row) {
        $score = (float)$row['score'];
        $max   = (int)$row['max_score'];
        $pct   = $max > 0 ? round(($score / $max) * 100, 1) : 0.0;
        $classAvg = $row['class_avg_score'] !== null ? (float)$row['class_avg_score'] : null;
        $classAvgPct = ($classAvg !== null && $max > 0) ? round(($classAvg / $max) * 100, 1) : null;

        $isEvaluated = isset($projEvalMap[(string)$row['subject_code']]);
        $isUnlocked  = !$requireEval || $isEvaluated;

        $row['score_num']     = $score;
        $row['max_num']       = $max;
        $row['percent']       = $pct;
        $row['class_avg']     = $classAvg;
        $row['class_avg_pct'] = $classAvgPct;
        $row['eval']          = score_evaluation($pct);
        $row['is_evaluated']  = $isEvaluated;
        $row['is_unlocked']   = $isUnlocked;

        $subjectScores[] = $row;
        if ($isUnlocked) {
            $unlockedScores[] = $row;
        } else {
            $pendingEvalSubjects[] = $row;
        }
    }
}

$totalSubjCount   = count($subjectScores);
$unlockedCount    = count($unlockedScores);
$pendingEvalCount = count($pendingEvalSubjects);
$allEvaluated     = ($totalSubjCount > 0 && $pendingEvalCount === 0);

// สรุป KPI เฉพาะวิชาที่ปลดล็อกแล้ว (ป้องกันการหลุดข้อมูลคะแนนก่อนประเมิน)
$sumScore = 0.0;
$sumMax   = 0;
$sumClassAvgPct = 0.0;
$countClassAvg  = 0;
$bestSubject = null;

foreach ($unlockedScores as $sc) {
    $sumScore += $sc['score_num'];
    $sumMax   += $sc['max_num'];
    if ($sc['class_avg_pct'] !== null) {
        $sumClassAvgPct += $sc['class_avg_pct'];
        $countClassAvg++;
    }
    if ($bestSubject === null || $sc['percent'] > $bestSubject['percent']) {
        $bestSubject = $sc;
    }
}
$overallPct = $sumMax > 0 ? round(($sumScore / $sumMax) * 100, 1) : 0.0;
$overallEval = score_evaluation($overallPct);
$overallClassAvgPct = $countClassAvg > 0 ? round($sumClassAvgPct / $countClassAvg, 1) : null;
$diffVsClass = ($unlockedCount > 0 && $overallClassAvgPct !== null) ? round($overallPct - $overallClassAvgPct, 1) : null;

// ดึงประวัติย้อนหลังทุกโครงการสอบ (ตรวจสิทธิ์การประเมินรายโครงการเพื่อไม่ให้ข้ามขั้นตอนประเมิน)
$historyRows = [];
$unlockedHistoryRows = [];
if (!empty($studentProjects)) {
    $histStmt = $pdo->prepare("
        SELECT ep.id AS project_id,
               ep.project_name,
               ep.academic_year,
               ep.semester,
               COUNT(er.id) AS subject_count,
               SUM(er.score) AS total_score,
               SUM(COALESCE(NULLIF(es.total_questions, 0), NULLIF(er.total_questions, 0), 0)) AS total_max,
               MAX(er.student_level) AS hist_level,
               MAX(er.student_room) AS hist_room
        FROM exam_projects ep
        INNER JOIN exam_results er ON er.portal_project_id = ep.id
        LEFT JOIN exam_subjects es
            ON es.portal_project_id = er.portal_project_id
           AND es.subject_code = er.subject_code
           AND (es.class_level = er.student_level OR es.class_level = '')
        WHERE er.student_id = :sid AND ep.is_published = 1 AND COALESCE(ep.project_scope, 'central') = 'central'
        GROUP BY ep.id
        ORDER BY ep.academic_year ASC, ep.semester ASC, ep.id ASC
    ");
    $histStmt->execute([':sid' => $studentId]);
    foreach ($histStmt->fetchAll() as $hr) {
        $pid    = (int)$hr['project_id'];
        $sCnt   = (int)$hr['subject_count'];
        $evCnt  = isset($allEvaluatedByProj[$pid]) ? count($allEvaluatedByProj[$pid]) : 0;
        $projUnlocked = !$requireEval || ($evCnt >= $sCnt);

        $tScore = (float)$hr['total_score'];
        $tMax   = (int)$hr['total_max'];
        $hr['percent']      = $tMax > 0 ? round(($tScore / $tMax) * 100, 1) : 0.0;
        $hr['eval']         = score_evaluation($hr['percent']);
        $hr['is_unlocked']  = $projUnlocked;
        $hr['pending_eval'] = max(0, $sCnt - $evCnt);

        $historyRows[] = $hr;
        if ($projUnlocked) {
            $unlockedHistoryRows[] = $hr;
        }
    }
}

$showClassAvg = ($s['portal_show_class_avg'] ?? '1') === '1';
$showChart    = ($s['portal_show_chart'] ?? '1') === '1';
$showHistory  = ($s['portal_show_history'] ?? '1') === '1';
$allowPrint   = ($s['portal_allow_print'] ?? '1') === '1';

render_head('ศูนย์บริการนักเรียน', '');
?>
<body>
<?php render_public_navbar('dashboard'); ?>

<!-- Student Profile Banner -->
<section class="student-banner no-print">
    <div class="container student-banner-inner">
        <div class="student-profile">
            <div class="student-avatar"><?= svg_icon('school', 28) ?></div>
            <div>
                <h1><?= e($student['student_name']) ?></h1>
                <div class="student-meta">
                    <span><?= svg_icon('id_card', 15) ?> รหัสนักเรียน: <strong><?= e($student['student_id']) ?></strong></span>
                    <span><?= svg_icon('book', 15) ?> ระดับชั้น: <strong><?= e($student['level']) ?><?= $student['room'] !== '' ? '/' . e($student['room']) : '' ?></strong></span>
                    <?php if ($stuGpa !== null): ?>
                        <span><?= svg_icon('grade', 15) ?> GPA ล่าสุด (<?= e($gSem) ?>/<?= e($gYear) ?>): <strong><?= number_format($stuGpa, 2) ?></strong></span>
                    <?php else: ?>
                        <span><?= svg_icon('history', 15) ?> โครงการสอบในประวัติ: <strong><?= count($studentProjects) ?> ครั้ง</strong></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <?php if ($viewMode === 'timetable'): ?>
                <a href="timetable_print.php?mode=class&semester=<?= rawurlencode($ttSem) ?>&year=<?= rawurlencode($ttYear) ?>" target="_blank" class="btn btn-accent btn-sm">
                    <?= svg_icon('print', 16) ?> พิมพ์ตารางเรียน (A4)
                </a>
            <?php elseif ($viewMode === 'schedule'): ?>
                <a href="student_schedule_print.php" target="_blank" class="btn btn-accent btn-sm">
                    <?= svg_icon('print', 16) ?> พิมพ์ตารางสอบ (A4)
                </a>
            <?php elseif ($viewMode === 'grades'): ?>
                <a href="student_grade_print.php?semester=<?= rawurlencode($gSem) ?>&year=<?= rawurlencode($gYear) ?>" target="_blank" class="btn btn-accent btn-sm">
                    <?= svg_icon('print', 16) ?> พิมพ์ใบเกรด/เวลาเรียน (A4)
                </a>
            <?php elseif ($allowPrint && $selectedProject !== null && $viewMode === 'project'): ?>
                <?php if ($allEvaluated): ?>
                    <a href="report_print.php?project=<?= $selectedProjectId ?>" target="_blank" class="btn btn-accent btn-sm">
                        <?= svg_icon('print', 16) ?> พิมพ์ใบรายงานผลสอบทางการ (A4)
                    </a>
                <?php else: ?>
                    <button type="button" class="btn btn-accent btn-sm" style="opacity:0.75;"
                            onclick="document.getElementById('evalNoticeBox')?.scrollIntoView({behavior:'smooth'});"
                            title="กรุณาประเมินครูผู้สอนครบทุกวิชาก่อนพิมพ์ใบรายงานผลสอบทางการ">
                        <?= svg_icon('lock', 15) ?> ประเมินครบเพื่อพิมพ์รายงาน (เหลือ <?= $pendingEvalCount ?> วิชา)
                    </button>
                <?php endif; ?>
            <?php endif; ?>
            <a href="guide.php?role=student" target="_blank" class="btn btn-ghost-light btn-sm">
                <?= svg_icon('book', 15) ?> คู่มือใช้งาน
            </a>
            <a href="student_logout.php" class="btn btn-ghost-light btn-sm">
                <?= svg_icon('logout', 16) ?> ออกจากระบบ
            </a>
        </div>
    </div>
</section>

<style>
.stu-cat-grid {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 18px;
}
.stu-cat-card {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 12px 14px;
    border-radius: 10px;
    background: #FFFFFF;
    border: 1.5px solid var(--border);
    color: var(--text);
    text-decoration: none;
    transition: all 0.16s ease;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
}
.stu-cat-card:hover {
    border-color: var(--primary);
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
}
.stu-cat-card.active {
    background: var(--primary);
    border-color: var(--primary);
    color: #FFFFFF;
    box-shadow: 0 6px 16px rgba(27, 59, 111, 0.22);
}
.stu-cat-icon {
    width: 38px; height: 38px; border-radius: 9px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center;
    background: var(--surface-soft); color: var(--primary);
}
.stu-cat-card.active .stu-cat-icon {
    background: rgba(255, 255, 255, 0.18);
    color: var(--accent);
}
.stu-cat-title { font-weight: 700; font-size: 14px; line-height: 1.25; }
.stu-cat-sub { font-size: 11.5px; color: var(--text-muted); margin-top: 2px; }
.stu-cat-card.active .stu-cat-sub { color: rgba(255, 255, 255, 0.82); }
.stu-news-item {
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 16px 18px;
    background: #FFFFFF;
    margin-bottom: 12px;
}
.stu-news-item.pinned {
    border-left: 4px solid var(--accent);
    background: #FFFDF7;
}
.stu-tt-wrap { overflow-x: auto; }
.stu-tt-table { width: 100%; border-collapse: collapse; min-width: 820px; font-size: 13px; }
.stu-tt-table th, .stu-tt-table td { border: 1px solid var(--border); padding: 8px 6px; text-align: center; vertical-align: middle; }
.stu-tt-table thead th { background: var(--surface-soft); color: var(--primary); font-weight: 700; }
.stu-tt-day { background: #F1F5F9; font-weight: 700; color: var(--primary); width: 90px; }
.stu-tt-today td { background: #FFFBEB; }
.stu-tt-today .stu-tt-day { background: var(--accent); color: #1A1200; }
.stu-tt-lunch { background: #FEFCE8; color: #854D0E; font-weight: 700; writing-mode: vertical-rl; width: 34px; }
@media (max-width: 980px) {
    .stu-cat-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 540px) {
    .stu-cat-grid { grid-template-columns: 1fr; }
}
</style>

<main class="section">
    <div class="container">
        <?php render_flash(); ?>

        <?php if (!empty($s['portal_welcome_text'])): ?>
            <p class="no-print" style="margin:0 0 10px; color:var(--text-muted); font-size:14.5px;">
                <?= e($s['portal_welcome_text']) ?>
            </p>
        <?php endif; ?>

        <?php if (!empty($pinnedAnnouncements) && $viewMode !== 'news'): ?>
            <?php $topPin = $pinnedAnnouncements[0]; ?>
            <div class="alert alert-warning no-print" style="align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <?= svg_icon('megaphone', 20) ?>
                    <div>
                        <span class="badge badge-pass" style="margin-right:6px;">ประกาศปักหมุด</span>
                        <strong><?= e($topPin['title']) ?></strong>
                        <span style="font-size:12.5px; color:var(--text-muted);">
                            — โดย <?= $topPin['author_role'] === 'teacher' ? 'ครู' : 'ฝ่ายวิชาการ' ?> (<?= e($topPin['author_name']) ?>)
                        </span>
                    </div>
                </div>
                <a href="student_dashboard.php?view=news" class="btn btn-secondary btn-sm">
                    <?= svg_icon('megaphone', 14) ?> อ่านประกาศทั้งหมด (<?= count($studentAnnouncements) ?>)
                </a>
            </div>
        <?php endif; ?>

        <?php if ($nextExam !== null && $viewMode !== 'schedule'): ?>
            <div class="alert alert-info no-print" style="align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <?= svg_icon('calendar', 20) ?>
                    <div>
                        <strong>กำหนดการสอบที่ใกล้จะมาถึง:</strong>
                        <?= e($nextExam['subject_code'] !== '' ? ($nextExam['subject_code'] . ' ') : '') ?><?= e($nextExam['subject_name']) ?>
                        — <?= e(format_thai_date_weekday($nextExam['exam_date'])) ?> เวลา <?= e($nextExam['start_time']) ?>–<?= e($nextExam['end_time']) ?> น.
                        <?php if ($nextExamDays === 0): ?>
                            <span class="badge badge-improve" style="margin-left:6px;">สอบวันนี้!</span>
                        <?php elseif ($nextExamDays === 1): ?>
                            <span class="badge badge-pass" style="margin-left:6px;">พรุ่งนี้</span>
                        <?php else: ?>
                            <span class="badge badge-fair" style="margin-left:6px;">อีก <?= $nextExamDays ?> วัน</span>
                        <?php endif; ?>
                    </div>
                </div>
                <a href="student_dashboard.php?view=schedule" class="btn btn-primary btn-sm">
                    <?= svg_icon('calendar', 14) ?> ดูปฏิทินและตารางสอบ
                </a>
            </div>
        <?php endif; ?>

        <!-- ===================== แถบหมวดหมู่หลัก 5 หมวดของนักเรียน ===================== -->
        <?php $isScoreCategory = ($viewMode === 'project' || $viewMode === 'history'); ?>
        <nav class="stu-cat-grid no-print" aria-label="หมวดหมู่บริการนักเรียน">
            <a href="student_dashboard.php?view=news" class="stu-cat-card <?= $viewMode === 'news' ? 'active' : '' ?>">
                <div class="stu-cat-icon"><?= svg_icon('megaphone', 20) ?></div>
                <div>
                    <div class="stu-cat-title">1. ข่าวประกาศ</div>
                    <div class="stu-cat-sub"><?= count($studentAnnouncements) ?> ประกาศจากวิชาการ/ครู</div>
                </div>
            </a>

            <a href="student_dashboard.php?view=timetable" class="stu-cat-card <?= $viewMode === 'timetable' ? 'active' : '' ?>">
                <div class="stu-cat-icon"><?= svg_icon('timetable', 20) ?></div>
                <div>
                    <div class="stu-cat-title">2. ตารางเรียน จ.–ศ.</div>
                    <div class="stu-cat-sub"><?= $ttCount > 0 ? $ttCount . ' คาบ/สัปดาห์ · ' . e($ttSem) . '/' . e($ttYear) : 'ชั้น ' . e($studentLvl) . ($studentRoom !== '' ? '/' . e($studentRoom) : '') ?></div>
                </div>
            </a>

            <a href="student_dashboard.php?view=schedule" class="stu-cat-card <?= $viewMode === 'schedule' ? 'active' : '' ?>">
                <div class="stu-cat-icon"><?= svg_icon('calendar', 20) ?></div>
                <div>
                    <div class="stu-cat-title">3. ปฏิทิน &amp; ตารางสอบ</div>
                    <div class="stu-cat-sub"><?= !empty($studentSchedules) ? count($studentSchedules) . ' วิชาในกำหนดการ' : 'ปฏิทินรายเดือน' ?></div>
                </div>
            </a>

            <a href="student_dashboard.php?view=grades" class="stu-cat-card <?= $viewMode === 'grades' ? 'active' : '' ?>">
                <div class="stu-cat-icon"><?= svg_icon('grade', 20) ?></div>
                <div>
                    <div class="stu-cat-title">4. รายวิชา สอบย่อย &amp; เกรด</div>
                    <div class="stu-cat-sub">
                        <?php if ($stuGpa !== null): ?>
                            GPA <?= number_format($stuGpa, 2) ?><?= $studentQuizTotalCount > 0 ? ' · สอบย่อย ' . $studentQuizTotalCount : '' ?>
                        <?php elseif ($studentQuizTotalCount > 0): ?>
                            ผลสอบย่อย <?= $studentQuizTotalCount ?> ครั้ง · เวลาเรียน
                        <?php elseif ($overallAttPct !== null): ?>
                            เข้าเรียน <?= number_format($overallAttPct, 1) ?>%
                        <?php else: ?>
                            รายวิชา สอบย่อย เวลาเรียนและเกรด
                        <?php endif; ?>
                    </div>
                </div>
            </a>

            <a href="student_dashboard.php?view=project" class="stu-cat-card <?= $isScoreCategory ? 'active' : '' ?>">
                <div class="stu-cat-icon"><?= svg_icon('clipboard', 20) ?></div>
                <div>
                    <div class="stu-cat-title">5. ผลสอบกลาง &amp; ประวัติ</div>
                    <div class="stu-cat-sub"><?= count($studentProjects) ?> โครงการสอบกลางที่ประกาศ</div>
                </div>
            </a>

            <a href="student_dashboard.php?view=conduct" class="stu-cat-card <?= $viewMode === 'conduct' ? 'active' : '' ?>">
                <div class="stu-cat-icon"><?= svg_icon('shield', 20) ?></div>
                <div>
                    <div class="stu-cat-title">6. คะแนนความประพฤติ</div>
                    <div class="stu-cat-sub">
                        <?= (int)$stuConduct['current_score'] ?> คะแนน ·
                        <?= $stuConduct['total_deduct'] > 0 ? ('ถูกหัก ' . (int)$stuConduct['total_deduct']) : e($stuConduct['level_meta']['short']) ?>
                    </div>
                </div>
            </a>
        </nav>

        <?php if ($isScoreCategory && !empty($studentProjects)): ?>
            <!-- เมนูหมวดย่อย: เลือกโครงการสอบ / ภาพรวมประวัติย้อนหลัง -->
            <div class="term-switcher no-print" style="margin-top:-6px;">
                <?php if ($showHistory): ?>
                    <?php foreach ($studentProjects as $p): ?>
                        <?php $isActive = ($viewMode === 'project' && (int)$p['id'] === $selectedProjectId); ?>
                        <a href="student_dashboard.php?project=<?= (int)$p['id'] ?>" class="term-pill <?= $isActive ? 'active' : '' ?>">
                            <?= svg_icon('clipboard', 15) ?>
                            <span><?= e($p['project_name']) ?> (<?= e($p['semester']) ?>/<?= e($p['academic_year']) ?>)</span>
                        </a>
                    <?php endforeach; ?>

                    <?php if (count($studentProjects) > 1): ?>
                        <a href="student_dashboard.php?view=history" class="term-pill <?= $viewMode === 'history' ? 'active' : '' ?>">
                            <?= svg_icon('history', 15) ?>
                            <span>ภาพรวมประวัติย้อนหลังทั้งหมด (<?= count($studentProjects) ?> ครั้ง)</span>
                        </a>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="student_dashboard.php?project=<?= $selectedProjectId ?>" class="term-pill <?= $viewMode === 'project' ? 'active' : '' ?>">
                        <?= svg_icon('clipboard', 15) ?>
                        <span>ผลสอบล่าสุด</span>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($viewMode === 'news'): ?>
            <!-- ===================== หมวด 1: ข่าวประกาศจากฝ่ายวิชาการและครูผู้สอน ===================== -->
            <?php
            $filteredNews = array_values(array_filter($studentAnnouncements, function ($a) use ($annSrcFilter) {
                if ($annSrcFilter === 'admin') return (string)$a['author_role'] === 'admin';
                if ($annSrcFilter === 'teacher') return (string)$a['author_role'] === 'teacher';
                return true;
            }));
            $adminNewsCnt   = count(array_filter($studentAnnouncements, function ($a) { return (string)$a['author_role'] === 'admin'; }));
            $teacherNewsCnt = count(array_filter($studentAnnouncements, function ($a) { return (string)$a['author_role'] === 'teacher'; }));
            ?>
            <div class="card">
                <div class="card-header" style="flex-wrap:wrap; gap:10px;">
                    <h2><?= svg_icon('megaphone', 19) ?> ข่าวประกาศและแจ้งเตือนสำหรับชั้น <?= e($studentLvl) ?><?= $studentRoom !== '' ? '/' . e($studentRoom) : '' ?></h2>
                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                        <a href="student_dashboard.php?view=news&src=all" class="btn <?= $annSrcFilter === 'all' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">ทั้งหมด (<?= count($studentAnnouncements) ?>)</a>
                        <a href="student_dashboard.php?view=news&src=admin" class="btn <?= $annSrcFilter === 'admin' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">ฝ่ายวิชาการ (<?= $adminNewsCnt ?>)</a>
                        <a href="student_dashboard.php?view=news&src=teacher" class="btn <?= $annSrcFilter === 'teacher' ? 'btn-primary' : 'btn-secondary' ?> btn-sm">ครูผู้สอน (<?= $teacherNewsCnt ?>)</a>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (empty($filteredNews)): ?>
                        <div style="text-align:center; padding:42px 16px; color:var(--text-muted);">
                            <div style="margin-bottom:10px;"><?= svg_icon('megaphone', 42) ?></div>
                            <div>ยังไม่มีข่าวประกาศในหมวดนี้สำหรับชั้น <strong><?= e($studentLvl) ?><?= $studentRoom !== '' ? '/' . e($studentRoom) : '' ?></strong></div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($filteredNews as $an): ?>
                            <?php $isPin = (int)$an['is_pinned'] === 1; ?>
                            <article class="stu-news-item <?= $isPin ? 'pinned' : '' ?>">
                                <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
                                    <div style="display:flex; align-items:center; gap:7px; flex-wrap:wrap;">
                                        <?php if ($isPin): ?>
                                            <span class="badge badge-pass">ปักหมุด</span>
                                        <?php endif; ?>
                                        <span class="badge <?= $an['author_role'] === 'teacher' ? 'badge-fair' : 'badge-published' ?>">
                                            <?= $an['author_role'] === 'teacher' ? 'ประกาศจากครูผู้สอน' : 'ประกาศจากฝ่ายวิชาการ' ?>
                                        </span>
                                        <?php if ($an['target_level'] !== ''): ?>
                                            <span class="badge badge-draft">เฉพาะ <?= e($an['target_level']) ?><?= $an['target_room'] !== '' ? '/' . e($an['target_room']) : '' ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-draft">ทุกระดับชั้น</span>
                                        <?php endif; ?>
                                    </div>
                                    <span style="font-size:12.5px; color:var(--text-muted);"><?= e(format_thai_datetime($an['created_at'])) ?></span>
                                </div>
                                <h3 style="margin:0 0 8px; font-size:16.5px; color:var(--primary);"><?= e($an['title']) ?></h3>
                                <div style="font-size:14.5px; line-height:1.65; color:var(--text); white-space:pre-line;"><?= e($an['content']) ?></div>
                                <div style="margin-top:10px; padding-top:8px; border-top:1px dashed var(--border); font-size:12.5px; color:var(--text-muted);">
                                    ผู้ประกาศ: <strong><?= e($an['author_name'] ?: ($an['author_role'] === 'teacher' ? 'ครูผู้สอน' : 'ฝ่ายวิชาการ')) ?></strong>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($viewMode === 'timetable'): ?>
            <!-- ===================== หมวด 2: ตารางเรียนประจำสัปดาห์ (จ.-ศ.) ===================== -->
            <?php $todayDow = (int)date('N'); ?>
            <div class="card">
                <div class="card-header" style="flex-wrap:wrap; gap:10px;">
                    <h2>
                        <?= svg_icon('timetable', 19) ?>
                        ตารางเรียนประจำสัปดาห์ ชั้น <?= e($studentLvl) ?><?= $studentRoom !== '' ? ' ห้อง ' . e($studentRoom) : '' ?>
                        (ภาคเรียนที่ <?= e($ttSem) ?>/<?= e($ttYear) ?>)
                    </h2>
                    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                        <?php if (count($ttTerms) > 1): ?>
                            <form method="get" action="student_dashboard.php" style="display:inline-flex; gap:6px; align-items:center;">
                                <input type="hidden" name="view" value="timetable">
                                <select onchange="var p=this.value.split('|'); location.href='<?= e(portal_url('student_dashboard.php')) ?>?view=timetable&tt_sem='+encodeURIComponent(p[0])+'&tt_year='+encodeURIComponent(p[1]);" class="form-control" style="padding:5px 10px; font-size:13px; width:auto;">
                                    <?php foreach ($ttTerms as $tm): ?>
                                        <?php $val = $tm['semester'] . '|' . $tm['academic_year']; ?>
                                        <option value="<?= e($val) ?>" <?= ($tm['semester'] === $ttSem && $tm['academic_year'] === $ttYear) ? 'selected' : '' ?>>
                                            ภาคเรียนที่ <?= e($tm['semester']) ?>/<?= e($tm['academic_year']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        <?php endif; ?>
                        <a href="timetable_print.php?mode=class&semester=<?= rawurlencode($ttSem) ?>&year=<?= rawurlencode($ttYear) ?>" target="_blank" class="btn btn-primary btn-sm">
                            <?= svg_icon('print', 14) ?> พิมพ์ตารางเรียน (A4 แนวนอน)
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <?php if ($ttCount === 0): ?>
                        <div style="text-align:center; padding:42px 16px; color:var(--text-muted);">
                            <div style="margin-bottom:10px;"><?= svg_icon('timetable', 42) ?></div>
                            <div>ฝ่ายวิชาการยังไม่ได้จัดตารางเรียนสำหรับชั้น <strong><?= e($studentLvl) ?><?= $studentRoom !== '' ? '/' . e($studentRoom) : '' ?></strong> ในภาคเรียนที่ <?= e($ttSem) ?>/<?= e($ttYear) ?></div>
                        </div>
                    <?php else: ?>
                        <div class="stu-tt-wrap">
                            <table class="stu-tt-table">
                                <thead>
                                    <tr>
                                        <th>วัน / คาบ</th>
                                        <?php foreach ($schoolPeriods as $p => $pt): ?>
                                            <th>
                                                <div>คาบที่ <?= $p ?></div>
                                                <div style="font-size:11px; font-weight:500; color:var(--text-muted);"><?= e($pt[0]) ?>–<?= e($pt[1]) ?></div>
                                            </th>
                                            <?php if ($ttLunchAfter > 0 && $p === $ttLunchAfter): ?>
                                                <th style="background:#FEFCE8; color:#854D0E; width:34px;">พัก</th>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php for ($dow = 1; $dow <= 5; $dow++): ?>
                                        <tr class="<?= $dow === $todayDow ? 'stu-tt-today' : '' ?>">
                                            <td class="stu-tt-day">
                                                <?= e(thai_weekday_short($dow)) ?>
                                                <?php if ($dow === $todayDow): ?>
                                                    <div style="font-size:10.5px; font-weight:700;">(วันนี้)</div>
                                                <?php endif; ?>
                                            </td>
                                            <?php foreach ($schoolPeriods as $p => $pt): ?>
                                                <?php $sl = $ttGrid[$dow][$p] ?? null; ?>
                                                <td>
                                                    <?php if ($sl): ?>
                                                        <div style="font-weight:700; color:var(--primary);"><?= e($sl['subject_code'] ?: $sl['subject_name']) ?></div>
                                                        <?php if ($sl['subject_code'] !== ''): ?>
                                                            <div style="font-size:12px; color:var(--text);"><?= e($sl['subject_name']) ?></div>
                                                        <?php endif; ?>
                                                        <?php if ($sl['teacher_name'] !== ''): ?>
                                                            <div style="font-size:11px; color:var(--text-muted);"><?= e($sl['teacher_name']) ?></div>
                                                        <?php endif; ?>
                                                        <?php if ($sl['classroom'] !== ''): ?>
                                                            <div style="font-size:11px; color:var(--accent-dark, #854D0E); font-weight:600;">ห้อง <?= e($sl['classroom']) ?></div>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span style="color:#CBD5E1;">—</span>
                                                    <?php endif; ?>
                                                </td>
                                                <?php if ($ttLunchAfter > 0 && $p === $ttLunchAfter && $dow === 1): ?>
                                                    <td rowspan="5" class="stu-tt-lunch"><?= e($ttLunchText) ?></td>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endfor; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($viewMode === 'grades'): ?>
            <!-- ===================== หมวด 4: เวลาเรียนและผลการเรียน (เกรด ปพ.5) ===================== -->
            <div class="stats-grid" style="margin-bottom:20px;">
                <div class="stat-card">
                    <div class="stat-icon"><?= svg_icon('grade', 24) ?></div>
                    <div>
                        <div class="stat-value"><?= $stuGpa !== null ? number_format($stuGpa, 2) : '-' ?></div>
                        <div class="stat-label">เกรดเฉลี่ย (GPA) เทอม <?= e($gSem) ?>/<?= e($gYear) ?></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon blue"><?= svg_icon('book', 24) ?></div>
                    <div>
                        <div class="stat-value"><?= count($approvedGrades) ?> วิชา</div>
                        <div class="stat-label">หน่วยกิตรวม <?= rtrim(rtrim(number_format($stuTotalCredits, 1), '0'), '.') ?> หน่วยกิต</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon green"><?= svg_icon('check_circle', 24) ?></div>
                    <div>
                        <div class="stat-value"><?= $overallAttPct !== null ? number_format($overallAttPct, 1) . '%' : '-' ?></div>
                        <div class="stat-label">ร้อยละการเข้าเรียนรวม (<?= $attTotalAll ?> คาบ)</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon gold"><?= svg_icon('shield', 24) ?></div>
                    <div>
                        <div class="stat-value" style="<?= $attRiskCount > 0 ? 'color:#B91C1C;' : '' ?>">
                            <?= $attRiskCount > 0 ? $attRiskCount . ' วิชา' : 'ปกติ' ?>
                        </div>
                        <div class="stat-label"><?= $attRiskCount > 0 ? 'รายวิชาเสี่ยง มส. (<80%)' : 'สิทธิ์เข้าสอบทุกวิชาปกติ' ?></div>
                    </div>
                </div>
            </div>

            <!-- ตารางผลการเรียน/เกรดประจำภาคเรียน (เฉพาะวิชาที่ฝ่ายวิชาการอนุมัติประกาศ) -->
            <div class="card" style="margin-bottom:20px;">
                <div class="card-header" style="flex-wrap:wrap; gap:10px;">
                    <h2><?= svg_icon('grade', 19) ?> ผลการเรียนและระดับเกรดประจำภาคเรียนที่ <?= e($gSem) ?>/<?= e($gYear) ?></h2>
                    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                        <?php if (count($gradeTerms) > 1): ?>
                            <select onchange="var p=this.value.split('|'); location.href='<?= e(portal_url('student_dashboard.php')) ?>?view=grades&g_sem='+encodeURIComponent(p[0])+'&g_year='+encodeURIComponent(p[1]);" class="form-control" style="padding:5px 10px; font-size:13px; width:auto;">
                                <?php foreach ($gradeTerms as $gt): ?>
                                    <?php $val = $gt['semester'] . '|' . $gt['academic_year']; ?>
                                    <option value="<?= e($val) ?>" <?= ($gt['semester'] === $gSem && $gt['academic_year'] === $gYear) ? 'selected' : '' ?>>
                                        ภาคเรียนที่ <?= e($gt['semester']) ?>/<?= e($gt['academic_year']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <a href="student_grade_print.php?semester=<?= rawurlencode($gSem) ?>&year=<?= rawurlencode($gYear) ?>" target="_blank" class="btn btn-primary btn-sm">
                            <?= svg_icon('print', 14) ?> พิมพ์ใบเกรดและเวลาเรียน (A4)
                        </a>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th style="width:100px;">รหัสวิชา</th>
                                <th>ชื่อรายวิชา / ครูผู้สอน</th>
                                <th class="text-center" style="width:75px;">หน่วยกิต</th>
                                <th class="text-center">คะแนนเก็บ</th>
                                <th class="text-center">กลางภาค</th>
                                <th class="text-center">ปลายภาค</th>
                                <th class="text-center">รวม (100)</th>
                                <th class="text-center" style="width:90px;">เกรด</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($approvedGrades)): ?>
                                <tr>
                                    <td colspan="8" class="text-center" style="padding:36px 16px; color:var(--text-muted);">
                                        ยังไม่มีรายวิชาที่ฝ่ายวิชาการอนุมัติประกาศเกรดในภาคเรียนที่ <?= e($gSem) ?>/<?= e($gYear) ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($approvedGrades as $ag): ?>
                                    <?php
                                    $cSum = (float)$ag['s_collect1'] + (float)$ag['s_collect2'];
                                    $cMax = (float)$ag['w_collect1'] + (float)$ag['w_collect2'];
                                    $gCls = thai_grade_badge_class((string)$ag['grade_code']);
                                    ?>
                                    <tr>
                                        <td><strong><?= e($ag['subject_code']) ?></strong></td>
                                        <td>
                                            <strong><?= e($ag['subject_name']) ?></strong>
                                            <?php if (!empty($ag['teacher_name'])): ?>
                                                <div style="font-size:12px; color:var(--text-muted);">ครูผู้สอน: <?= e($ag['teacher_name']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center"><?= rtrim(rtrim(number_format((float)$ag['credits'], 1), '0'), '.') ?></td>
                                        <td class="text-center"><?= format_score_num($cSum) ?> <span style="font-size:11.5px; color:var(--text-muted);">/<?= format_score_num($cMax) ?></span></td>
                                        <td class="text-center"><?= format_score_num((float)$ag['s_midterm']) ?> <span style="font-size:11.5px; color:var(--text-muted);">/<?= format_score_num((float)$ag['w_midterm']) ?></span></td>
                                        <td class="text-center"><?= format_score_num((float)$ag['s_final']) ?> <span style="font-size:11.5px; color:var(--text-muted);">/<?= format_score_num((float)$ag['w_final']) ?></span></td>
                                        <td class="text-center"><strong style="font-size:15px; color:var(--primary);"><?= format_score_num((float)$ag['total_score']) ?></strong></td>
                                        <td class="text-center"><span class="badge <?= e($gCls) ?>" style="font-size:13.5px; min-width:44px;"><?= e($ag['grade_code']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if (!empty($studentRegisteredCourses)): ?>
            <!-- รายวิชาที่ลงทะเบียนเรียนประจำภาคเรียน (แยกตามกลุ่มสาระการเรียนรู้) -->
            <div class="card" style="margin-bottom:20px;">
                <div class="card-header">
                    <h2><?= svg_icon('book', 19) ?> รายวิชาที่ลงทะเบียนเรียน ชั้น <?= e($studentLvl) ?><?= $studentRoom !== '' ? '/' . e($studentRoom) : '' ?> — ภาคเรียนที่ <?= e($gSem) ?>/<?= e($gYear) ?> (<?= count($studentRegisteredCourses) ?> วิชา · <?= e(format_score_num($stuRegTotalCredits)) ?> หน่วยกิต)</h2>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th style="width:190px;">กลุ่มสาระการเรียนรู้</th>
                                <th style="width:105px;">รหัสวิชา</th>
                                <th>ชื่อรายวิชา</th>
                                <th class="text-center" style="width:95px;">ประเภท</th>
                                <th class="text-center" style="width:75px;">หน่วยกิต</th>
                                <th>ครูผู้สอน / ห้องเรียน</th>
                                <th class="text-center" style="width:120px;">ผลสอบย่อย</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($studentRegisteredCourses as $src): ?>
                                <?php $qSubCnt = isset($studentQuizBySubject[(string)$src['subject_code']]) ? count($studentQuizBySubject[(string)$src['subject_code']]['items']) : 0; ?>
                                <tr>
                                    <td><span class="badge badge-fair" style="white-space:normal; text-align:left;"><?= e($src['disp_group']) ?></span></td>
                                    <td><strong><?= e($src['subject_code']) ?></strong></td>
                                    <td><strong><?= e($src['subject_name']) ?></strong></td>
                                    <td class="text-center" style="font-size:13px;"><?= e($src['subject_type'] ?: 'พื้นฐาน') ?></td>
                                    <td class="text-center"><strong><?= e(format_score_num((float)$src['credits'])) ?></strong></td>
                                    <td style="font-size:13px;">
                                        <?= e($src['teacher_name'] ?: '-') ?>
                                        <?php if ((string)$src['classroom'] !== ''): ?>
                                            <div style="font-size:12px; color:var(--text-muted);"><?= e($src['classroom']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($qSubCnt > 0): ?>
                                            <a href="#quiz-subj-<?= e(preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string)$src['subject_code'])) ?>" class="badge badge-published" style="text-decoration:none;">
                                                สอบย่อย <?= $qSubCnt ?> ครั้ง
                                            </a>
                                        <?php else: ?>
                                            <span style="font-size:12px; color:var(--text-muted);">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <!-- ผลสอบย่อย / ทดสอบเก็บคะแนนรายวิชา (จากครูประจำวิชา · แยกขาดจากผลสอบกลางของฝ่ายวิชาการ) -->
            <div class="card" id="subjectQuizSection" style="margin-bottom:20px; border-left:4px solid var(--success);">
                <div class="card-header" style="flex-wrap:wrap; gap:8px;">
                    <h2><?= svg_icon('clipboard', 19) ?> ผลสอบย่อย / ทดสอบเก็บคะแนนรายวิชา (<?= number_format($studentQuizTotalCount) ?> รายการ)</h2>
                    <span class="badge badge-published">ผลสอบรายวิชาจากครูผู้สอน · ไม่รวมกับผลสอบกลางของฝ่ายวิชาการ</span>
                </div>
                <div class="card-body">
                    <?php if (empty($studentQuizBySubject)): ?>
                        <div class="text-center" style="padding:20px 10px; color:var(--text-muted); font-size:13.5px;">
                            ยังไม่มีผลคะแนนสอบย่อยที่ครูประจำวิชาเปิดแสดงผลในขณะนี้
                        </div>
                    <?php else: ?>
                        <?php foreach ($studentQuizBySubject as $qCode => $qGrp): ?>
                            <div id="quiz-subj-<?= e(preg_replace('/[^a-zA-Z0-9_\-]/', '_', $qCode)) ?>" style="border:1px solid var(--border); border-radius:8px; overflow:hidden; margin-bottom:14px;">
                                <div style="background:var(--surface-soft); padding:10px 14px; border-bottom:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                                    <div>
                                        <span class="badge badge-fair" style="margin-right:6px;"><?= e($qGrp['group_name']) ?></span>
                                        <strong style="color:var(--primary);"><?= e($qGrp['subject_code']) ?> — <?= e($qGrp['subject_name']) ?></strong>
                                    </div>
                                    <span style="font-size:12.5px; color:var(--text-muted);">
                                        ครูผู้สอน: <?= e($qGrp['teacher_name']) ?> · <?= count($qGrp['items']) ?> ชุดสอบย่อย
                                    </span>
                                </div>
                                <div class="table-responsive">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th>ชื่อชุดข้อสอบย่อย</th>
                                                <th class="text-center" style="width:95px;">ภาคเรียน</th>
                                                <th class="text-center" style="width:120px;">คะแนนที่ได้</th>
                                                <th style="width:170px;">ร้อยละ</th>
                                                <th class="text-center" style="width:110px;">ผลประเมิน</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($qGrp['items'] as $qi): ?>
                                                <tr>
                                                    <td>
                                                        <strong><?= e($qi['quiz_title']) ?></strong>
                                                        <?php if (!empty($qi['imported_at'])): ?>
                                                            <div style="font-size:11.5px; color:var(--text-muted);">บันทึกเมื่อ <?= e(format_thai_datetime((string)$qi['imported_at'])) ?></div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-center"><?= e($qi['semester']) ?>/<?= e($qi['academic_year']) ?></td>
                                                    <td class="text-center">
                                                        <strong style="font-size:15px; color:var(--primary);"><?= format_score_num((float)$qi['score']) ?></strong>
                                                        <span style="font-size:12px; color:var(--text-muted);">/ <?= (int)$qi['max_score'] > 0 ? (int)$qi['max_score'] : '-' ?></span>
                                                    </td>
                                                    <td>
                                                        <div style="display:flex; align-items:center; gap:8px;">
                                                            <div class="progress-track">
                                                                <div class="progress-fill <?= e($qi['eval']['bar']) ?>" style="width:<?= min(100, (float)$qi['percent']) ?>%;"></div>
                                                            </div>
                                                            <strong><?= number_format((float)$qi['percent'], 1) ?>%</strong>
                                                        </div>
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="badge <?= e($qi['eval']['class']) ?>"><?= e($qi['eval']['label']) ?></span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!empty($stuFormativeBySubj)): ?>
            <!-- รายละเอียดคะแนนเก็บรายชิ้นงาน (ก่อน-หลังกลางภาค) พร้อมคะแนนเฉลี่ยปรับสเกลตามโครงสร้าง ปพ.5 -->
            <div class="card" id="subjectFormativeSection" style="margin-bottom:20px; border-left:4px solid var(--accent);">
                <div class="card-header" style="flex-wrap:wrap; gap:8px;">
                    <h2><?= svg_icon('edit', 19) ?> ติดตามคะแนนเก็บรายชิ้นงาน ภาคเรียนที่ <?= e($gSem) ?>/<?= e($gYear) ?> (<?= number_format($stuFormativeTotal) ?> ชิ้นงาน)</h2>
                    <?php if ($stuMissingItems > 0): ?>
                        <span class="badge badge-improve">ยังไม่ส่ง / รอตรวจ <?= number_format($stuMissingItems) ?> ชิ้นงาน</span>
                    <?php else: ?>
                        <span class="badge badge-published">ส่งงานครบทุกชิ้นแล้ว</span>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php foreach ($stuFormativeBySubj as $fSubj): ?>
                        <div style="border:1px solid var(--border); border-radius:8px; overflow:hidden; margin-bottom:14px;">
                            <div style="background:var(--surface-soft); padding:10px 14px; border-bottom:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                                <strong style="color:var(--primary);"><?= e($fSubj['subject_code']) ?> — <?= e($fSubj['subject_name']) ?></strong>
                                <span style="font-size:12.5px; color:var(--text-muted);">ครูผู้สอน: <?= e($fSubj['teacher_name'] ?: '-') ?></span>
                            </div>
                            <div style="padding:12px 14px;">
                                <?php foreach ($fSubj['slots'] as $fSlot): ?>
                                    <?php
                                    $rSum = (float)$fSlot['raw_sum'];
                                    $rMax = (float)$fSlot['raw_max'];
                                    $wMax = (float)$fSlot['weight'];
                                    $scAvg = ($rMax > 0 && $wMax > 0) ? round(min($wMax, ($rSum / $rMax) * $wMax), 2) : 0.0;
                                    ?>
                                    <div style="margin-bottom:10px;">
                                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px; margin-bottom:6px;">
                                            <strong style="font-size:13.5px; color:var(--primary);"><?= e($fSlot['label']) ?></strong>
                                            <span style="font-size:12.5px;">
                                                รวมดิบ <strong><?= format_score_num($rSum) ?>/<?= format_score_num($rMax) ?></strong>
                                                &rarr; เฉลี่ยตามโครงสร้าง <strong style="color:var(--primary);"><?= format_score_num($scAvg) ?> / <?= format_score_num($wMax) ?> คะแนน</strong>
                                            </span>
                                        </div>
                                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                                            <?php foreach ($fSlot['items'] as $fi): ?>
                                                <div style="border:1px solid <?= $fi['has_score'] ? 'var(--border)' : '#FCA5A5' ?>; background:<?= $fi['has_score'] ? '#FFFFFF' : '#FEF2F2' ?>; border-radius:6px; padding:6px 10px; font-size:12.5px;">
                                                    <div style="font-weight:600; color:var(--text);"><?= e($fi['title']) ?></div>
                                                    <?php if ($fi['has_score']): ?>
                                                        <div style="color:var(--primary); font-weight:700;"><?= format_score_num($fi['raw_score']) ?> / <?= format_score_num($fi['max_score']) ?></div>
                                                    <?php else: ?>
                                                        <div style="color:#B91C1C; font-weight:700;">ยังไม่ส่ง (เต็ม <?= format_score_num($fi['max_score']) ?>)</div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- สรุปสถิติเวลาเรียนรายวิชา (เช็คชื่อ) -->
            <div class="card" style="margin-bottom:20px;">
                <div class="card-header">
                    <h2><?= svg_icon('list', 19) ?> สรุปสถิติเวลาเรียนและสิทธิ์เข้าสอบรายวิชา (เกณฑ์ไม่น้อยกว่าร้อยละ 80)</h2>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th style="width:105px;">รหัสวิชา</th>
                                <th>ชื่อรายวิชา</th>
                                <th class="text-center">รวมคาบ</th>
                                <th class="text-center">มา</th>
                                <th class="text-center">สาย</th>
                                <th class="text-center">ลา</th>
                                <th class="text-center">ขาด</th>
                                <th class="text-center">หนีเรียน</th>
                                <th style="width:170px;">ร้อยละเวลาเรียน</th>
                                <th class="text-center">สิทธิ์เข้าสอบ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($attSummary)): ?>
                                <tr>
                                    <td colspan="10" class="text-center" style="padding:32px 16px; color:var(--text-muted);">
                                        ยังไม่มีบันทึกการเช็คชื่อเข้าเรียนในระบบ
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($attSummary as $at): ?>
                                    <tr>
                                        <td><strong><?= e($at['subject_code']) ?></strong></td>
                                        <td><?= e($at['subject_name']) ?></td>
                                        <td class="text-center"><strong><?= (int)$at['total_periods'] ?></strong></td>
                                        <td class="text-center" style="color:#15803D; font-weight:600;"><?= (int)$at['cnt_present'] ?></td>
                                        <td class="text-center" style="color:#B45309; font-weight:600;"><?= (int)$at['cnt_late'] ?></td>
                                        <td class="text-center" style="color:#1D4ED8; font-weight:600;"><?= (int)$at['cnt_leave'] ?></td>
                                        <td class="text-center" style="color:#B91C1C; font-weight:700;"><?= (int)$at['cnt_absent'] ?></td>
                                        <td class="text-center" style="color:#7F1D1D; font-weight:800;"><?= (int)($at['cnt_truant'] ?? 0) ?></td>
                                        <td>
                                            <div style="display:flex; align-items:center; gap:8px;">
                                                <div class="progress-track">
                                                    <div class="progress-fill <?= $at['is_risk'] ? 'bar-improve' : 'bar-excellent' ?>" style="width:<?= min(100, $at['pct']) ?>%;"></div>
                                                </div>
                                                <strong><?= number_format($at['pct'], 1) ?>%</strong>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($at['is_risk']): ?>
                                                <span class="badge badge-improve">เสี่ยง มส. (&lt;80%)</span>
                                            <?php else: ?>
                                                <span class="badge badge-excellent">มีสิทธิ์สอบ</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if (!empty($recentAttLogs)): ?>
                <div class="card">
                    <div class="card-header">
                        <h2><?= svg_icon('history', 19) ?> ประวัติการเช็คชื่อล่าสุด (15 รายการ)</h2>
                    </div>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th style="width:190px;">วันที่</th>
                                    <th class="text-center" style="width:75px;">คาบ</th>
                                    <th>รายวิชา</th>
                                    <th class="text-center" style="width:110px;">สถานะ</th>
                                    <th>หมายเหตุ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $stMap = [
                                    'present' => ['มาเรียน', 'badge-excellent'],
                                    'late'    => ['มาสาย', 'badge-pass'],
                                    'leave'   => ['ลา', 'badge-fair'],
                                    'absent'  => ['ขาดเรียน', 'badge-improve'],
                                    'truant'  => ['หนีเรียน', 'badge-improve'],
                                ];
                                ?>
                                <?php foreach ($recentAttLogs as $lg): ?>
                                    <?php $stInfo = $stMap[(string)$lg['status']] ?? ['ไม่ระบุ', 'badge-draft']; ?>
                                    <tr>
                                        <td><?= e(format_thai_date_weekday($lg['attend_date'])) ?></td>
                                        <td class="text-center">คาบ <?= (int)$lg['period_no'] ?></td>
                                        <td><strong><?= e($lg['subject_code']) ?></strong> <?= e($lg['subject_name']) ?></td>
                                        <td class="text-center"><span class="badge <?= e($stInfo[1]) ?>"><?= e($stInfo[0]) ?></span></td>
                                        <td style="font-size:13px; color:var(--text-muted);"><?= e($lg['note'] ?: '-') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

        <?php elseif ($viewMode === 'conduct'): ?>
            <!-- ===================== หมวด 6 : คะแนนความประพฤติและเหตุผลการตัด-เพิ่มคะแนน ===================== -->
            <?php $cLm = $stuConduct['level_meta']; ?>
            <div class="stats-grid" style="margin-bottom:18px;">
                <div class="stat-card" style="<?= $stuConduct['current_score'] < $stuConductCfg['warn_threshold'] ? 'border-color:#FCA5A5; background:#FEF2F2;' : '' ?>">
                    <div class="stat-icon" style="background:<?= $stuConduct['current_score'] < $stuConductCfg['warn_threshold'] ? '#FEE2E2; color:#B91C1C;' : '#DCFCE7; color:#166534;' ?>">
                        <?= svg_icon('shield', 24) ?>
                    </div>
                    <div>
                        <div class="stat-value" style="color:<?= e($cLm['color']) ?>;"><?= (int)$stuConduct['current_score'] ?></div>
                        <div class="stat-label">คะแนนความประพฤติคงเหลือ (ตั้งต้น <?= (int)$stuConduct['base_score'] ?>)</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon green"><?= svg_icon('award', 24) ?></div>
                    <div>
                        <div class="stat-value" style="color:#166534;">+<?= (int)$stuConduct['total_bonus'] ?></div>
                        <div class="stat-label">คะแนนความดี / จิตอาสาที่ได้รับ</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="<?= $stuConduct['total_deduct'] > 0 ? 'background:#FEE2E2; color:#B91C1C;' : '' ?>">
                        <?= svg_icon('alert', 24) ?>
                    </div>
                    <div>
                        <div class="stat-value" style="<?= $stuConduct['total_deduct'] > 0 ? 'color:#B91C1C;' : '' ?>">-<?= (int)$stuConduct['total_deduct'] ?></div>
                        <div class="stat-label">ถูกตัดคะแนนรวม (พฤติกรรม -<?= (int)$stuConduct['log_deduct_points'] ?> · เช็คชื่อ -<?= (int)$stuConduct['att_deduct_points'] ?>)</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon gold"><?= svg_icon('check_circle', 24) ?></div>
                    <div>
                        <div class="stat-value" style="font-size:20px; color:<?= e($cLm['color']) ?>;"><?= e($cLm['short']) ?></div>
                        <div class="stat-label"><?= e($cLm['label']) ?></div>
                    </div>
                </div>
            </div>

            <div class="card" style="margin-bottom:18px; background:#F8FAFC;">
                <div class="card-body" style="padding:12px 18px; font-size:13px; color:var(--text-muted); display:flex; justify-content:space-between; flex-wrap:wrap; gap:10px;">
                    <div>
                        <strong style="color:var(--primary);">เกณฑ์คะแนนความประพฤติ (<?= e($stuConductCfg['dept_name']) ?> · ภาคเรียน <?= e($gSem) ?>/<?= e($gYear) ?>):</strong>
                        มา <strong><?= (int)$stuConductCfg['att_points']['present'] ?></strong> ·
                        สาย <strong><?= (int)$stuConductCfg['att_points']['late'] ?></strong> ·
                        ลาป่วย <strong><?= (int)$stuConductCfg['att_points']['sick'] ?></strong> ·
                        ลากิจ <strong><?= (int)$stuConductCfg['att_points']['leave'] ?></strong> ·
                        ขาด <strong style="color:#DC2626;"><?= (int)$stuConductCfg['att_points']['absent'] ?></strong> ·
                        หนีเรียน <strong style="color:#7F1D1D;"><?= (int)$stuConductCfg['att_points']['truant'] ?></strong> คะแนน
                    </div>
                    <div>
                        ตักเตือน &lt;<?= (int)$stuConductCfg['warn_threshold'] ?> · เชิญผู้ปกครอง &lt;<?= (int)$stuConductCfg['summon_threshold'] ?> · ทัณฑ์บน &lt;<?= (int)$stuConductCfg['probation_threshold'] ?>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2><?= svg_icon('history', 19) ?> รายการประวัติการตัดคะแนนและเพิ่มคะแนนความประพฤติ (<?= count($stuConduct['items']) ?> รายการ)</h2>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th style="width:140px;">วันที่</th>
                                <th style="width:155px;">ประเภท / แหล่งที่มา</th>
                                <th>เหตุผล / รายละเอียด</th>
                                <th class="text-center" style="width:110px;">คะแนนที่เพิ่ม/หัก</th>
                                <th style="width:170px;">ผู้บันทึก</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($stuConduct['items'])): ?>
                                <tr>
                                    <td colspan="5" class="text-center" style="padding:32px 16px; color:#166534; font-weight:600;">
                                        <?= svg_icon('check_circle', 18) ?> ยอดเยี่ยม! ไม่มีประวัติการถูกตัดคะแนนความประพฤติในภาคเรียนนี้ (คงเหลือเต็ม <?= (int)$stuConduct['current_score'] ?> คะแนน)
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($stuConduct['items'] as $ci): ?>
                                    <tr>
                                        <td><strong><?= e(format_thai_date((string)$ci['date'])) ?></strong></td>
                                        <td><span class="badge <?= e($ci['badge']) ?>"><?= e($ci['category_label']) ?></span></td>
                                        <td>
                                            <strong><?= e($ci['reason']) ?></strong>
                                            <?php if (trim((string)$ci['detail']) !== ''): ?>
                                                <div style="font-size:12.5px; color:var(--text-muted); margin-top:2px;"><?= e((string)$ci['detail']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge <?= $ci['points'] > 0 ? 'badge-published' : 'badge-improve' ?>" style="font-size:13px;">
                                                <?= $ci['points'] > 0 ? ('+' . (int)$ci['points']) : (int)$ci['points'] ?> คะแนน
                                            </span>
                                        </td>
                                        <td style="font-size:13px; color:var(--text-muted);"><?= e($ci['recorded_by']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($viewMode === 'schedule'): ?>
            <?php
            $calYear  = (int)substr($calYm, 0, 4);
            $calMonth = (int)substr($calYm, 5, 2);
            $firstTs  = mktime(0, 0, 0, $calMonth, 1, $calYear);
            $daysInM  = (int)date('t', $firstTs);
            $startDow = (int)date('w', $firstTs); // 0=Sun .. 6=Sat
            $prevYm   = date('Y-m', strtotime('-1 month', $firstTs));
            $nextYm   = date('Y-m', strtotime('+1 month', $firstTs));
            $thaiYear = $calYear + 543;
            ?>
            <style>
            .cal-grid {
                display: grid;
                grid-template-columns: repeat(7, 1fr);
                border-top: 1px solid var(--border);
                border-left: 1px solid var(--border);
            }
            .cal-dow {
                background: #F1F5F9;
                padding: 8px 4px;
                text-align: center;
                font-weight: 700;
                font-size: 13px;
                color: var(--primary);
                border-right: 1px solid var(--border);
                border-bottom: 1px solid var(--border);
            }
            .cal-dow.sun { color: #B91C1C; background: #FEF2F2; }
            .cal-dow.sat { color: #1D4ED8; background: #EFF6FF; }
            .cal-cell {
                min-height: 92px;
                padding: 6px;
                background: #FFFFFF;
                border-right: 1px solid var(--border);
                border-bottom: 1px solid var(--border);
                display: flex;
                flex-direction: column;
                gap: 4px;
            }
            .cal-cell.empty { background: #F8FAFC; }
            .cal-cell.today { background: #FFFBEB; box-shadow: inset 0 0 0 2px var(--accent); }
            .cal-cell.has-exam { background: #F0F7FF; }
            .cal-day-num {
                display: inline-flex; align-items: center; justify-content: center;
                width: 24px; height: 24px; border-radius: 50%;
                font-size: 13px; font-weight: 700; color: var(--text);
            }
            .cal-cell.today .cal-day-num { background: var(--accent); color: #1A1200; }
            .cal-cell.has-exam .cal-day-num { background: var(--primary); color: #FFFFFF; }
            .cal-event-chip {
                display: block;
                padding: 3px 6px;
                border-radius: 4px;
                background: var(--primary);
                color: #FFFFFF;
                font-size: 11.5px;
                line-height: 1.3;
                text-decoration: none;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }
            .cal-event-chip:hover { opacity: 0.9; color: #FFE79A; }
            @media (max-width: 760px) {
                .cal-cell { min-height: 64px; padding: 4px; }
                .cal-event-chip { font-size: 10px; padding: 2px 4px; }
            }
            </style>

            <!-- ปฏิทินการสอบรายเดือนภาษาไทย พ.ศ. -->
            <div class="card" style="margin-bottom:22px;">
                <div class="card-header" style="flex-wrap:wrap; gap:10px;">
                    <h2><?= svg_icon('calendar', 19) ?> ปฏิทินการสอบประจำเดือน <?= e(thai_month_name($calMonth)) ?> พ.ศ. <?= $thaiYear ?></h2>
                    <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                        <a href="student_dashboard.php?view=schedule&ym=<?= e($prevYm) ?>" class="btn btn-secondary btn-sm">&laquo; เดือนก่อน</a>
                        <a href="student_dashboard.php?view=schedule&ym=<?= e(date('Y-m')) ?>" class="btn btn-secondary btn-sm">เดือนนี้</a>
                        <a href="student_dashboard.php?view=schedule&ym=<?= e($nextYm) ?>" class="btn btn-secondary btn-sm">เดือนถัดไป &raquo;</a>
                        <a href="student_schedule_print.php" target="_blank" class="btn btn-primary btn-sm">
                            <?= svg_icon('print', 14) ?> พิมพ์ตารางสอบส่วนตัว (A4)
                        </a>
                    </div>
                </div>
                <div class="card-body" style="padding:0;">
                    <div class="cal-grid">
                        <div class="cal-dow sun">อา.</div>
                        <div class="cal-dow">จ.</div>
                        <div class="cal-dow">อ.</div>
                        <div class="cal-dow">พ.</div>
                        <div class="cal-dow">พฤ.</div>
                        <div class="cal-dow">ศ.</div>
                        <div class="cal-dow sat">ส.</div>

                        <?php for ($pad = 0; $pad < $startDow; $pad++): ?>
                            <div class="cal-cell empty"></div>
                        <?php endfor; ?>

                        <?php for ($day = 1; $day <= $daysInM; $day++): ?>
                            <?php
                            $ymd      = sprintf('%04d-%02d-%02d', $calYear, $calMonth, $day);
                            $dayExams = $schedulesByDate[$ymd] ?? [];
                            $isToday  = ($ymd === $todayYmd);
                            $cls      = 'cal-cell' . ($isToday ? ' today' : '') . (!empty($dayExams) ? ' has-exam' : '');
                            ?>
                            <div class="<?= $cls ?>">
                                <div style="display:flex; justify-content:space-between; align-items:center;">
                                    <span class="cal-day-num"><?= $day ?></span>
                                    <?php if (!empty($dayExams)): ?>
                                        <span style="font-size:10.5px; font-weight:700; color:var(--primary);"><?= count($dayExams) ?> วิชา</span>
                                    <?php endif; ?>
                                </div>
                                <?php foreach ($dayExams as $ex): ?>
                                    <a href="#sched-<?= e($ymd) ?>" class="cal-event-chip" title="<?= e($ex['start_time'] . '-' . $ex['end_time'] . ' ' . $ex['subject_name']) ?>">
                                        <?= e($ex['start_time']) ?> <?= e($ex['subject_name']) ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endfor; ?>

                        <?php
                        $rem = (7 - (($startDow + $daysInM) % 7)) % 7;
                        for ($padEnd = 0; $padEnd < $rem; $padEnd++):
                        ?>
                            <div class="cal-cell empty"></div>
                        <?php endfor; ?>
                    </div>
                </div>
            </div>

            <!-- ตารางกำหนดการสอบทั้งหมดของนักเรียน -->
            <div class="card">
                <div class="card-header">
                    <h2><?= svg_icon('list', 19) ?> ตารางกำหนดการสอบทั้งหมด (ชั้น <?= e($student['level']) ?><?= $student['room'] !== '' ? '/' . e($student['room']) : '' ?>)</h2>
                    <a href="student_schedule_print.php" target="_blank" class="btn btn-secondary btn-sm">
                        <?= svg_icon('print', 14) ?> พิมพ์ตารางสอบ A4
                    </a>
                </div>
                <div class="card-body" style="padding:16px 18px;">
                    <?php if (empty($schedulesByDate)): ?>
                        <div style="text-align:center; padding:38px 16px; color:var(--text-muted);">
                            <div style="margin-bottom:10px;"><?= svg_icon('calendar', 42) ?></div>
                            <div>ฝ่ายวิชาการยังไม่ได้ประกาศตารางสอบสำหรับระดับชั้น <strong><?= e($student['level']) ?></strong></div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($schedulesByDate as $ymd => $dayList): ?>
                            <?php
                            $diffDays = (int)floor((strtotime($ymd) - strtotime($todayYmd)) / 86400);
                            if ($diffDays === 0) { $dBadge = '<span class="badge badge-improve">สอบวันนี้!</span>'; }
                            elseif ($diffDays === 1) { $dBadge = '<span class="badge badge-pass">พรุ่งนี้</span>'; }
                            elseif ($diffDays > 1) { $dBadge = '<span class="badge badge-fair">อีก ' . $diffDays . ' วัน</span>'; }
                            else { $dBadge = '<span class="badge badge-draft">ผ่านไปแล้ว</span>'; }
                            ?>
                            <div id="sched-<?= e($ymd) ?>" style="margin-bottom:18px;">
                                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; background:var(--surface-soft); border:1px solid var(--border); border-bottom:none; padding:9px 14px; border-radius:8px 8px 0 0;">
                                    <strong style="color:var(--primary); font-size:15px;"><?= svg_icon('calendar', 15) ?> <?= e(format_thai_date_weekday($ymd)) ?></strong>
                                    <?= $dBadge ?>
                                </div>
                                <div class="table-responsive" style="border:1px solid var(--border); border-radius:0 0 8px 8px;">
                                    <table class="data-table" style="margin:0;">
                                        <thead>
                                            <tr>
                                                <th style="width:130px;">เวลาสอบ</th>
                                                <th style="width:110px;">รหัสวิชา</th>
                                                <th>ชื่อรายวิชา</th>
                                                <th style="width:160px;">ห้องสอบ</th>
                                                <th style="width:180px;">หมายเหตุ</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($dayList as $it): ?>
                                                <tr>
                                                    <td><strong><?= e($it['start_time']) ?> – <?= e($it['end_time']) ?> น.</strong></td>
                                                    <td><strong><?= e($it['subject_code'] ?: '-') ?></strong></td>
                                                    <td>
                                                        <strong><?= e($it['subject_name']) ?></strong>
                                                        <div style="font-size:12px; color:var(--text-muted);"><?= e($it['project_name']) ?> (<?= e($it['semester']) ?>/<?= e($it['academic_year']) ?>)</div>
                                                    </td>
                                                    <td><?= e($it['exam_room'] ?: '-') ?></td>
                                                    <td style="font-size:13px; color:var(--text-muted);"><?= e($it['note'] ?: '-') ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif (empty($studentProjects)): ?>
            <div class="card">
                <div class="card-body" style="text-align:center; padding:54px 20px;">
                    <div style="color:var(--text-muted); margin-bottom:12px;"><?= svg_icon('clipboard', 48) ?></div>
                    <h2 style="color:var(--primary); margin-bottom:8px;">ยังไม่มีผลสอบที่ประกาศสำหรับรหัสนักเรียนนี้</h2>
                    <p style="color:var(--text-muted); margin:0;">กรุณารอฝ่ายวิชาการประกาศผลคะแนนสอบ แล้วกลับมาตรวจสอบอีกครั้ง (สามารถเลือกดู <strong>ข่าวประกาศ / ตารางเรียน / ปฏิทินสอบ / เวลาเรียนและเกรด</strong> จากหมวดหมู่ด้านบนได้ทันที)</p>
                </div>
            </div>
        <?php else: ?>

            <?php if ($viewMode === 'history'): ?>
                <!-- ===================== โหมดดูประวัติย้อนหลังทุกภาคเรียน ===================== -->
                <?php if ($showChart && count($unlockedHistoryRows) >= 2): ?>
                    <div class="card" style="margin-bottom:22px;">
                        <div class="card-header">
                            <h2><?= svg_icon('trend', 19) ?> กราฟแนวโน้มผลคะแนนสอบย้อนหลัง (ร้อยละ)</h2>
                        </div>
                        <div class="card-body">
                            <div class="chart-wrap">
                                <?php
                                $countH = count($unlockedHistoryRows);
                                $svgW   = max(640, $countH * 150);
                                $svgH   = 250;
                                $padL   = 50;
                                $padR   = 30;
                                $padT   = 26;
                                $padB   = 56;
                                $plotW  = $svgW - $padL - $padR;
                                $plotH  = $svgH - $padT - $padB;
                                $points = [];
                                foreach ($unlockedHistoryRows as $idx => $hr) {
                                    $x = $countH === 1 ? ($padL + $plotW / 2) : ($padL + ($plotW * $idx / ($countH - 1)));
                                    $y = $padT + $plotH - ($plotH * min(100, max(0, $hr['percent'])) / 100);
                                    $points[] = ['x' => round($x, 1), 'y' => round($y, 1), 'row' => $hr];
                                }
                                $polyline = implode(' ', array_map(function ($pt) {
                                    return $pt['x'] . ',' . $pt['y'];
                                }, $points));
                                ?>
                                <svg width="<?= $svgW ?>" height="<?= $svgH ?>" viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" style="max-width:100%; height:auto;">
                                    <?php for ($g = 0; $g <= 100; $g += 25): ?>
                                        <?php $gy = round($padT + $plotH - ($plotH * $g / 100), 1); ?>
                                        <line x1="<?= $padL ?>" y1="<?= $gy ?>" x2="<?= $svgW - $padR ?>" y2="<?= $gy ?>" stroke="#E2E8F0" stroke-dasharray="4 4"/>
                                        <text x="<?= $padL - 8 ?>" y="<?= $gy + 4 ?>" text-anchor="end" font-size="11" fill="#64748B"><?= $g ?>%</text>
                                    <?php endfor; ?>

                                    <polyline fill="none" stroke="var(--primary)" stroke-width="3" points="<?= e($polyline) ?>"/>

                                    <?php foreach ($points as $pt): ?>
                                        <circle cx="<?= $pt['x'] ?>" cy="<?= $pt['y'] ?>" r="6" fill="var(--accent)" stroke="var(--primary)" stroke-width="2.5"/>
                                        <text x="<?= $pt['x'] ?>" y="<?= $pt['y'] - 11 ?>" text-anchor="middle" font-size="12" font-weight="700" fill="var(--primary)"><?= number_format($pt['row']['percent'], 1) ?>%</text>
                                        <text x="<?= $pt['x'] ?>" y="<?= $svgH - 28 ?>" text-anchor="middle" font-size="11.5" font-weight="600" fill="#1E293B"><?= e($pt['row']['project_name']) ?></text>
                                        <text x="<?= $pt['x'] ?>" y="<?= $svgH - 12 ?>" text-anchor="middle" font-size="11" fill="#64748B">เทอม <?= e($pt['row']['semester']) ?>/<?= e($pt['row']['academic_year']) ?></text>
                                    <?php endforeach; ?>
                                </svg>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-header">
                        <h2><?= svg_icon('history', 19) ?> ตารางสรุปประวัติผลการสอบย้อนหลังทั้งหมด</h2>
                    </div>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ปีการศึกษา / ภาคเรียน</th>
                                    <th>ชื่อโครงการสอบ</th>
                                    <th class="text-center">ระดับชั้นที่สอบ</th>
                                    <th class="text-center">จำนวนวิชา</th>
                                    <th class="text-center">คะแนนรวม</th>
                                    <th style="width:180px;">ร้อยละเฉลี่ย</th>
                                    <th class="text-center">ระดับผลสอบ</th>
                                    <th class="text-center no-print">จัดการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_reverse($historyRows) as $hr): ?>
                                    <tr>
                                        <td><strong><?= e($hr['semester']) ?>/<?= e($hr['academic_year']) ?></strong></td>
                                        <td><?= e($hr['project_name']) ?></td>
                                        <td class="text-center"><?= e($hr['hist_level']) ?><?= $hr['hist_room'] !== '' ? '/' . e($hr['hist_room']) : '' ?></td>
                                        <td class="text-center"><?= (int)$hr['subject_count'] ?> วิชา</td>
                                        <?php if ($hr['is_unlocked']): ?>
                                            <td class="text-center"><strong><?= format_score_num((float)$hr['total_score']) ?></strong> / <?= (int)$hr['total_max'] ?></td>
                                            <td>
                                                <div style="display:flex; align-items:center; gap:8px;">
                                                    <div class="progress-track"><div class="progress-fill <?= e($hr['eval']['bar']) ?>" style="width:<?= min(100, $hr['percent']) ?>%;"></div></div>
                                                    <strong><?= number_format($hr['percent'], 1) ?>%</strong>
                                                </div>
                                            </td>
                                            <td class="text-center"><span class="badge <?= e($hr['eval']['class']) ?>"><?= e($hr['eval']['label']) ?></span></td>
                                            <td class="text-center no-print">
                                                <div style="display:inline-flex; gap:6px;">
                                                    <a href="student_dashboard.php?project=<?= (int)$hr['project_id'] ?>" class="btn btn-secondary btn-sm">
                                                        <?= svg_icon('eye', 14) ?> ดูรายวิชา
                                                    </a>
                                                    <?php if ($allowPrint): ?>
                                                        <a href="report_print.php?project=<?= (int)$hr['project_id'] ?>" target="_blank" class="btn btn-primary btn-sm">
                                                            <?= svg_icon('print', 14) ?> พิมพ์ A4
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        <?php else: ?>
                                            <td colspan="3" class="text-center" style="color:var(--text-muted);">
                                                <span class="badge badge-pass" style="gap:5px;"><?= svg_icon('lock', 13) ?> รอประเมินครูผู้สอนอีก <?= (int)$hr['pending_eval'] ?> วิชาเพื่อปลดล็อกคะแนน</span>
                                            </td>
                                            <td class="text-center no-print">
                                                <a href="student_dashboard.php?project=<?= (int)$hr['project_id'] ?>" class="btn btn-primary btn-sm">
                                                    <?= svg_icon('star', 14) ?> ประเมินผู้สอน
                                                </a>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <?php else: ?>
                <!-- ===================== โหมดแสดงผลคะแนนรายวิชาของโครงการที่เลือก ===================== -->

                <?php if ($requireEval && $pendingEvalCount > 0): ?>
                    <?php $nextSubj = $pendingEvalSubjects[0]; ?>
                    <div id="evalNoticeBox" class="eval-banner no-print">
                        <div class="eval-banner-left">
                            <div class="eval-banner-icon"><?= svg_icon('star', 24) ?></div>
                            <div>
                                <h3>กรุณาประเมินครูผู้สอนก่อนดูผลคะแนนสอบรายวิชา</h3>
                                <p>
                                    ประเมินแล้ว <strong><?= $unlockedCount ?> / <?= $totalSubjCount ?> รายวิชา</strong>
                                    (เหลืออีก <?= $pendingEvalCount ?> รายวิชา) — เมื่อประเมินครบทุกวิชาแล้วจะปลดล็อกคะแนนครบถ้วนและสามารถพิมพ์ใบรายงานผลสอบทางการ A4 พร้อม QR Code ตรวจสอบเอกสารได้ทันที
                                </p>
                                <div class="eval-progress-bar">
                                    <div class="eval-progress-fill" style="width:<?= $totalSubjCount > 0 ? round(($unlockedCount / $totalSubjCount) * 100) : 0 ?>%;"></div>
                                </div>
                            </div>
                        </div>
                        <button type="button" class="btn btn-primary"
                                data-open-eval
                                data-project-id="<?= $selectedProjectId ?>"
                                data-subject-code="<?= e($nextSubj['subject_code']) ?>"
                                data-subject-name="<?= e($nextSubj['subject_name']) ?>"
                                data-teacher-name="<?= e($nextSubj['teacher_name']) ?>">
                            <?= svg_icon('star', 16) ?> ประเมินวิชาถัดไป (<?= e($nextSubj['subject_code']) ?>)
                        </button>
                    </div>
                <?php endif; ?>

                <div class="stats-grid" style="margin-bottom:22px;">
                    <div class="stat-card">
                        <div class="stat-icon"><?= svg_icon('award', 24) ?></div>
                        <div>
                            <?php if ($unlockedCount > 0): ?>
                                <div class="stat-value"><?= number_format($overallPct, 1) ?>%</div>
                                <div class="stat-label">
                                    เฉลี่ยรวม · <span class="badge <?= e($overallEval['class']) ?>"><?= e($overallEval['label']) ?></span>
                                </div>
                            <?php else: ?>
                                <div class="stat-value" style="font-size:19px; color:var(--text-muted);">รอประเมิน</div>
                                <div class="stat-label">ประเมินผู้สอนเพื่อปลดล็อกผลคะแนน</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon blue"><?= svg_icon('book', 24) ?></div>
                        <div>
                            <?php if ($unlockedCount > 0): ?>
                                <div class="stat-value"><?= format_score_num($sumScore) ?> / <?= $sumMax ?></div>
                                <div class="stat-label">คะแนนรวม (ปลดล็อก <?= $unlockedCount ?>/<?= $totalSubjCount ?> วิชา)</div>
                            <?php else: ?>
                                <div class="stat-value">0 / <?= $totalSubjCount ?></div>
                                <div class="stat-label">รายวิชาที่ปลดล็อกแล้ว</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon green"><?= svg_icon('trend', 24) ?></div>
                        <div>
                            <?php if ($bestSubject !== null): ?>
                                <div class="stat-value"><?= number_format($bestSubject['percent'], 1) ?>%</div>
                                <div class="stat-label">สูงสุด: <?= e($bestSubject['subject_name']) ?></div>
                            <?php else: ?>
                                <div class="stat-value">-</div>
                                <div class="stat-label">รายวิชาที่ได้คะแนนสูงสุด</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($showClassAvg): ?>
                        <div class="stat-card">
                            <div class="stat-icon gold"><?= svg_icon('chart', 24) ?></div>
                            <div>
                                <?php if ($unlockedCount > 0 && $overallClassAvgPct !== null): ?>
                                    <div class="stat-value"><?= number_format($overallClassAvgPct, 1) ?>%</div>
                                    <div class="stat-label">
                                        ค่าเฉลี่ยระดับชั้น
                                        <?php if ($diffVsClass !== null): ?>
                                            (<?= $diffVsClass >= 0 ? '+' . number_format($diffVsClass, 1) : number_format($diffVsClass, 1) ?>%)
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="stat-value">-</div>
                                    <div class="stat-label">ค่าเฉลี่ยระดับชั้น</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- กราฟ SVG เปรียบเทียบคะแนนนักเรียนกับค่าเฉลี่ยระดับชั้น (แสดงเฉพาะวิชาที่ปลดล็อกแล้ว) -->
                <?php if ($showChart && !empty($unlockedScores)): ?>
                    <div class="card no-print" style="margin-bottom:22px;">
                        <div class="card-header">
                            <h2><?= svg_icon('chart', 19) ?> กราฟวิเคราะห์คะแนนรายวิชา (ร้อยละ)</h2>
                            <span style="font-size:13px; color:var(--text-muted);"><?= e($selectedProject['project_name']) ?> (<?= e($selectedProject['semester']) ?>/<?= e($selectedProject['academic_year']) ?>)</span>
                        </div>
                        <div class="card-body">
                            <div class="chart-legend">
                                <span class="legend-item"><span class="legend-swatch" style="background:var(--primary);"></span> คะแนนของนักเรียน (%)</span>
                                <?php if ($showClassAvg): ?>
                                    <span class="legend-item"><span class="legend-swatch" style="background:var(--accent);"></span> ค่าเฉลี่ยระดับชั้น (%)</span>
                                <?php endif; ?>
                            </div>
                            <div class="chart-wrap">
                                <?php
                                $nSub  = count($unlockedScores);
                                $svgW  = max(640, $nSub * 115);
                                $svgH  = 255;
                                $padL  = 46;
                                $padR  = 20;
                                $padT  = 24;
                                $padB  = 54;
                                $plotW = $svgW - $padL - $padR;
                                $plotH = $svgH - $padT - $padB;
                                $slotW = $plotW / max(1, $nSub);
                                $barW  = $showClassAvg ? min(26, $slotW * 0.28) : min(36, $slotW * 0.45);
                                ?>
                                <svg width="<?= $svgW ?>" height="<?= $svgH ?>" viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" style="max-width:100%; height:auto;">
                                    <?php for ($g = 0; $g <= 100; $g += 25): ?>
                                        <?php $gy = round($padT + $plotH - ($plotH * $g / 100), 1); ?>
                                        <line x1="<?= $padL ?>" y1="<?= $gy ?>" x2="<?= $svgW - $padR ?>" y2="<?= $gy ?>" stroke="#E2E8F0" stroke-dasharray="4 4"/>
                                        <text x="<?= $padL - 8 ?>" y="<?= $gy + 4 ?>" text-anchor="end" font-size="11" fill="#64748B"><?= $g ?>%</text>
                                    <?php endfor; ?>

                                    <?php foreach ($unlockedScores as $i => $sc): ?>
                                        <?php
                                        $cx   = $padL + ($slotW * $i) + ($slotW / 2);
                                        $sH   = round($plotH * min(100, max(0, $sc['percent'])) / 100, 1);
                                        $sY   = round($padT + $plotH - $sH, 1);
                                        $sX   = $showClassAvg ? round($cx - $barW - 3, 1) : round($cx - $barW / 2, 1);
                                        $cPct = $sc['class_avg_pct'] ?? 0;
                                        $cH   = round($plotH * min(100, max(0, $cPct)) / 100, 1);
                                        $cY   = round($padT + $plotH - $cH, 1);
                                        $cX   = round($cx + 3, 1);
                                        ?>
                                        <rect x="<?= $sX ?>" y="<?= $sY ?>" width="<?= round($barW, 1) ?>" height="<?= $sH ?>" rx="4" fill="var(--primary)"/>
                                        <text x="<?= round($sX + $barW / 2, 1) ?>" y="<?= $sY - 6 ?>" text-anchor="middle" font-size="11" font-weight="700" fill="var(--primary)"><?= number_format($sc['percent'], 0) ?>%</text>

                                        <?php if ($showClassAvg): ?>
                                            <rect x="<?= $cX ?>" y="<?= $cY ?>" width="<?= round($barW, 1) ?>" height="<?= $cH ?>" rx="4" fill="var(--accent)"/>
                                            <text x="<?= round($cX + $barW / 2, 1) ?>" y="<?= $cY - 6 ?>" text-anchor="middle" font-size="10.5" fill="#8A6100"><?= number_format($cPct, 0) ?>%</text>
                                        <?php endif; ?>

                                        <text x="<?= round($cx, 1) ?>" y="<?= $svgH - 28 ?>" text-anchor="middle" font-size="11.5" font-weight="700" fill="#1E293B"><?= e($sc['subject_code']) ?></text>
                                        <text x="<?= round($cx, 1) ?>" y="<?= $svgH - 12 ?>" text-anchor="middle" font-size="10.5" fill="#64748B"><?= e(truncate_text((string)$sc['subject_name'], 16, '...')) ?></text>
                                    <?php endforeach; ?>
                                </svg>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- ตารางผลคะแนนรายวิชา -->
                <div class="card">
                    <div class="card-header">
                        <h2>
                            <?= svg_icon('clipboard', 19) ?>
                            ผลคะแนนสอบ: <?= e($selectedProject['project_name']) ?> (ภาคเรียนที่ <?= e($selectedProject['semester']) ?>/<?= e($selectedProject['academic_year']) ?>)
                        </h2>
                        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                            <span style="font-size:12.5px; color:var(--text-muted);">อัปเดตเมื่อ <?= e(format_thai_datetime($selectedProject['imported_at'])) ?></span>
                            <?php if ($allowPrint && $allEvaluated): ?>
                                <a href="report_print.php?project=<?= $selectedProjectId ?>" target="_blank" class="btn btn-primary btn-sm no-print">
                                    <?= svg_icon('print', 14) ?> พิมพ์ฟอร์มทางการ A4
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th style="width:105px;">รหัสวิชา</th>
                                    <th>ชื่อรายวิชา</th>
                                    <th>ครูผู้สอน</th>
                                    <th class="text-center">คะแนนที่ได้</th>
                                    <th style="width:175px;">ร้อยละ (%)</th>
                                    <?php if ($showClassAvg): ?>
                                        <th class="text-center">เฉลี่ยระดับชั้น</th>
                                    <?php endif; ?>
                                    <th class="text-center">ระดับผลการสอบ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($subjectScores as $sc): ?>
                                    <tr>
                                        <td><strong><?= e($sc['subject_code']) ?></strong></td>
                                        <td>
                                            <?= e($sc['subject_name']) ?>
                                            <?php if ($requireEval && $sc['is_evaluated']): ?>
                                                <div style="font-size:11.5px; color:var(--success); display:inline-flex; align-items:center; gap:4px; margin-left:6px;">
                                                    <?= svg_icon('check_circle', 13) ?> ประเมินผู้สอนแล้ว
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td style="color:var(--text-muted);"><?= e($sc['teacher_name']) ?></td>

                                        <?php if ($sc['is_unlocked']): ?>
                                            <td class="text-center">
                                                <strong style="font-size:15.5px; color:var(--primary);"><?= format_score_num($sc['score_num']) ?></strong>
                                                <span style="color:var(--text-muted);">/ <?= $sc['max_num'] > 0 ? $sc['max_num'] : '-' ?></span>
                                            </td>
                                            <td>
                                                <div style="display:flex; align-items:center; gap:9px;">
                                                    <div class="progress-track">
                                                        <div class="progress-fill <?= e($sc['eval']['bar']) ?>" style="width:<?= min(100, $sc['percent']) ?>%;"></div>
                                                    </div>
                                                    <strong style="min-width:46px;"><?= number_format($sc['percent'], 1) ?>%</strong>
                                                </div>
                                            </td>
                                            <?php if ($showClassAvg): ?>
                                                <td class="text-center" style="color:var(--text-muted);">
                                                    <?= $sc['class_avg'] !== null ? number_format($sc['class_avg'], 2) . ($sc['class_avg_pct'] !== null ? ' (' . number_format($sc['class_avg_pct'], 1) . '%)' : '') : '-' ?>
                                                </td>
                                            <?php endif; ?>
                                            <td class="text-center">
                                                <span class="badge <?= e($sc['eval']['class']) ?>"><?= e($sc['eval']['label']) ?></span>
                                            </td>
                                        <?php else: ?>
                                            <td colspan="<?= $showClassAvg ? 4 : 3 ?>" class="text-center">
                                                <div style="display:inline-flex; align-items:center; gap:12px; flex-wrap:wrap; justify-content:center; padding:4px 0;">
                                                    <span style="font-size:13px; color:var(--text-muted); display:inline-flex; align-items:center; gap:5px;">
                                                        <?= svg_icon('lock', 15) ?> ซ่อนคะแนนไว้ชั่วคราว
                                                    </span>
                                                    <button type="button" class="btn btn-primary btn-sm"
                                                            data-open-eval
                                                            data-project-id="<?= $selectedProjectId ?>"
                                                            data-subject-code="<?= e($sc['subject_code']) ?>"
                                                            data-subject-name="<?= e($sc['subject_name']) ?>"
                                                            data-teacher-name="<?= e($sc['teacher_name']) ?>">
                                                        <?= svg_icon('star', 14) ?> ประเมินผู้สอนเพื่อดูคะแนน
                                                    </button>
                                                </div>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (!empty($s['portal_footer_note'])): ?>
                        <div class="card-body" style="padding:14px 20px; background:var(--surface-soft); border-top:1px solid var(--border); font-size:13px; color:var(--text-muted);">
                            <strong>หมายเหตุ:</strong> <?= e($s['portal_footer_note']) ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        <?php endif; ?>
    </div>
</main>

<!-- ===================== Modal แบบประเมินครูผู้สอนก่อนดูคะแนน ===================== -->
<?php if ($requireEval && $selectedProject !== null): ?>
<div id="evalModal" class="modal-backdrop" aria-hidden="true">
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="evalModalTitle">
        <div class="modal-header">
            <div>
                <h2 id="evalModalTitle"><?= svg_icon('star', 20) ?> ประเมินการจัดการเรียนการสอน</h2>
                <div id="evalModalSub" class="modal-sub"></div>
            </div>
            <button type="button" class="modal-close" data-close-eval aria-label="ปิด">&times;</button>
        </div>

        <form method="post" action="student_dashboard.php?project=<?= $selectedProjectId ?>" id="evalForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="submit_evaluation">
            <input type="hidden" name="project_id" id="evalProjectId" value="<?= $selectedProjectId ?>">
            <input type="hidden" name="subject_code" id="evalSubjectCode" value="">

            <div class="modal-body">
                <div class="alert alert-info" style="margin-bottom:16px; font-size:13px;">
                    <?= svg_icon('shield', 16) ?>
                    <div>โปรดให้คะแนนตามความเป็นจริง (5 = ดีมาก, 4 = ดี, 3 = ปานกลาง, 2 = พอใช้, 1 = ควรปรับปรุง) ผลการประเมินจะแสดงในภาพรวมเพื่อพัฒนาการสอนและไม่กระทบต่อคะแนนสอบของนักเรียน</div>
                </div>

                <?php foreach ($evalQuestions as $idx => $qText): ?>
                    <div class="eval-q-row">
                        <div class="eval-q-text"><strong><?= $idx ?>.</strong> <?= e($qText) ?></div>
                        <div class="rating-scale">
                            <?php
                            $ratingLabels = [5 => 'ดีมาก', 4 => 'ดี', 3 => 'ปานกลาง', 2 => 'พอใช้', 1 => 'ปรับปรุง'];
                            foreach ($ratingLabels as $scoreVal => $lbl):
                            ?>
                                <label class="rating-pill">
                                    <input type="radio" name="q<?= $idx ?>" value="<?= $scoreVal ?>" required>
                                    <span><strong><?= $scoreVal ?></strong><small><?= e($lbl) ?></small></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="form-group" style="margin-top:14px; margin-bottom:0;">
                    <label class="form-label" for="evalComment">ข้อเสนอแนะเพิ่มเติมเพื่อพัฒนาการเรียนการสอน (ไม่บังคับ)</label>
                    <textarea id="evalComment" name="comment" class="form-control" rows="2" maxlength="1000" placeholder="เช่น อยากให้มีตัวอย่างโจทย์เพิ่มเติม หรืออธิบายเข้าใจง่ายมาก"></textarea>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-close-eval>ยกเลิก</button>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check', 16) ?> ส่งผลประเมินและปลดล็อกคะแนน
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php render_public_footer(); ?>
