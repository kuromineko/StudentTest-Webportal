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
        WHERE er.portal_project_id = :pid AND er.student_id = :sid AND er.subject_code = :code AND ep.is_published = 1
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

// ดึงโครงการสอบที่ประกาศผลแล้วทั้งหมดที่นักเรียนคนนี้มีผลสอบ (เรียงจากล่าสุด -> ย้อนหลัง)
$projStmt = $pdo->prepare("
    SELECT DISTINCT ep.id, ep.project_name, ep.academic_year, ep.semester, ep.imported_at
    FROM exam_projects ep
    INNER JOIN exam_results er ON er.portal_project_id = ep.id
    WHERE er.student_id = :sid AND ep.is_published = 1
    ORDER BY ep.academic_year DESC, ep.semester DESC, ep.id DESC
");
$projStmt->execute([':sid' => $studentId]);
$studentProjects = $projStmt->fetchAll();

// ดึงรายการวิชาที่นักเรียนคนนี้ประเมินแล้วทั้งหมด (แยกตาม project_id -> subject_code)
$allEvaluatedByProj = [];
$evStmt = $pdo->prepare('SELECT portal_project_id, subject_code, avg_score, created_at FROM teacher_evaluations WHERE student_id = :sid');
$evStmt->execute([':sid' => $studentId]);
foreach ($evStmt->fetchAll() as $evRow) {
    $allEvaluatedByProj[(int)$evRow['portal_project_id']][(string)$evRow['subject_code']] = $evRow;
}

// โหมดแสดงผล: ระบุ project_id หรือ 'history' (ดูภาพรวมย้อนหลังทุกภาคเรียน)
$viewMode = isset($_GET['view']) && $_GET['view'] === 'history' ? 'history' : 'project';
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
        WHERE er.student_id = :sid AND ep.is_published = 1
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

render_head('ผลสอบของฉัน', '');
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
                    <span><?= svg_icon('history', 15) ?> โครงการสอบในประวัติ: <strong><?= count($studentProjects) ?> ครั้ง</strong></span>
                </div>
            </div>
        </div>

        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <?php if ($allowPrint && $selectedProject !== null && $viewMode === 'project'): ?>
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
            <a href="student_logout.php" class="btn btn-ghost-light btn-sm">
                <?= svg_icon('logout', 16) ?> ออกจากระบบ
            </a>
        </div>
    </div>
</section>

<main class="section">
    <div class="container">
        <?php render_flash(); ?>

        <?php if (!empty($s['portal_welcome_text'])): ?>
            <p class="no-print" style="margin:0 0 10px; color:var(--text-muted); font-size:14.5px;">
                <?= e($s['portal_welcome_text']) ?>
            </p>
        <?php endif; ?>

        <?php if (empty($studentProjects)): ?>
            <div class="card">
                <div class="card-body" style="text-align:center; padding:54px 20px;">
                    <div style="color:var(--text-muted); margin-bottom:12px;"><?= svg_icon('clipboard', 48) ?></div>
                    <h2 style="color:var(--primary); margin-bottom:8px;">ยังไม่มีผลสอบที่ประกาศสำหรับรหัสนักเรียนนี้</h2>
                    <p style="color:var(--text-muted); margin:0;">กรุณารอฝ่ายวิชาการนำเข้าและประกาศผลคะแนนสอบ แล้วกลับมาตรวจสอบอีกครั้ง</p>
                </div>
            </div>
        <?php else: ?>

            <!-- แถบเลือกโครงการสอบ / ดูผลย้อนหลัง -->
            <?php if ($showHistory): ?>
                <div class="term-switcher no-print">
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
                </div>
            <?php endif; ?>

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
