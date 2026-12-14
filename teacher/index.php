<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$teacher    = require_teacher('../');
$pdo        = db();
$assigned   = get_teacher_assigned_subjects((string)$teacher['teacher_code']);
$regCourses = get_teacher_registered_courses((string)$teacher['teacher_code']);

// โหลดตารางสอบที่เกี่ยวข้องกับรายวิชาที่สอนหรือที่ได้รับมอบหมายให้คุมสอบ
$teacherSchedules = [];
$tCodes = [];
foreach ($assigned as $a) {
    $tCodes[(string)$a['subject_code']] = true;
}
$scAllStmt = $pdo->query('
    SELECT sc.*, ep.project_name, ep.semester, ep.academic_year
    FROM exam_schedules sc
    INNER JOIN exam_projects ep ON ep.id = sc.portal_project_id
    ORDER BY sc.exam_date ASC, sc.start_time ASC
');
$tFullLower = function_exists('mb_strtolower') ? mb_strtolower((string)$teacher['full_name'], 'UTF-8') : strtolower((string)$teacher['full_name']);
foreach ($scAllStmt->fetchAll() as $scRow) {
    $pNameLower = function_exists('mb_strtolower') ? mb_strtolower((string)$scRow['proctor_name'], 'UTF-8') : strtolower((string)$scRow['proctor_name']);
    $isMySubj   = isset($tCodes[(string)$scRow['subject_code']]);
    $isProctor  = ($tFullLower !== '' && $pNameLower !== '' && strpos($pNameLower, $tFullLower) !== false);
    if ($isMySubj || $isProctor) {
        $scRow['_role_tag'] = ($isMySubj && $isProctor) ? 'วิชาที่สอน · คุมสอบ' : ($isMySubj ? 'วิชาที่สอน' : 'กรรมการคุมสอบ');
        $teacherSchedules[] = $scRow;
    }
}

$totalSubj    = count($assigned);
$totalQuiz    = 0;
$totalCentral = 0;
$totalGraded  = 0;
foreach ($assigned as $a) {
    if ((string)($a['project_scope'] ?? 'central') === 'quiz') {
        $totalQuiz++;
    } else {
        $totalCentral++;
    }
    $totalGraded += (int)$a['graded_count'];
}

// สถิติงานสอนครบวงจร (คะแนนเก็บรายชิ้นงาน, เวลาเรียน, สมุดเกรด ปพ.5)
$tCodeNow = (string)$teacher['teacher_code'];
$myItemCntStmt = $pdo->prepare('
    SELECT COUNT(*)
    FROM grade_items gi
    INNER JOIN grade_structures gs ON gs.id = gi.structure_id
    WHERE LOWER(gs.teacher_code) = LOWER(:tc)
');
$myItemCntStmt->execute([':tc' => $tCodeNow]);
$myGradeItemsTotal = (int)$myItemCntStmt->fetchColumn();

$myItemBySubj = [];
$myItemMapStmt = $pdo->prepare('
    SELECT gs.subject_code, gs.class_level, COUNT(gi.id) AS cnt
    FROM grade_items gi
    INNER JOIN grade_structures gs ON gs.id = gi.structure_id
    WHERE LOWER(gs.teacher_code) = LOWER(:tc)
    GROUP BY gs.subject_code, gs.class_level
');
$myItemMapStmt->execute([':tc' => $tCodeNow]);
foreach ($myItemMapStmt->fetchAll() as $ir) {
    $myItemBySubj[strtolower((string)$ir['subject_code'] . '|' . (string)$ir['class_level'])] = (int)$ir['cnt'];
}

$myAttSessionsStmt = $pdo->prepare("
    SELECT COUNT(DISTINCT subject_code || '|' || attend_date || '|' || period_no)
    FROM attendance_records
    WHERE LOWER(recorded_by) = LOWER(:tc)
");
$myAttSessionsStmt->execute([':tc' => $tCodeNow]);
$myAttSessions = (int)$myAttSessionsStmt->fetchColumn();

$myGradeStructStmt = $pdo->prepare('
    SELECT COUNT(*) AS tot, SUM(CASE WHEN is_published = 1 THEN 1 ELSE 0 END) AS pub
    FROM grade_structures
    WHERE LOWER(teacher_code) = LOWER(:tc)
');
$myGradeStructStmt->execute([':tc' => $tCodeNow]);
$myGradeStructRow  = $myGradeStructStmt->fetch() ?: ['tot' => 0, 'pub' => 0];
$myGradeStructTot  = (int)($myGradeStructRow['tot'] ?? 0);
$myGradeStructPub  = (int)($myGradeStructRow['pub'] ?? 0);

// ประกาศจากฝ่ายวิชาการถึงครูผู้สอน
$adminNotices = $pdo->query("
    SELECT * FROM announcements
    WHERE is_active = 1 AND target_audience IN ('all', 'teachers')
    ORDER BY is_pinned DESC, id DESC
    LIMIT 3
")->fetchAll();

// นับคาบสอนของครูในภาคเรียนปัจจุบัน
$curTerm = current_academic_term();
$ttCntStmt = $pdo->prepare('SELECT COUNT(*) FROM class_timetables WHERE semester = :s AND academic_year = :y AND teacher_code = :tc');
$ttCntStmt->execute([':s' => $curTerm['semester'], ':y' => $curTerm['academic_year'], ':tc' => (string)$teacher['teacher_code']]);
$myWeeklyPeriods = (int)$ttCntStmt->fetchColumn();

// งานครูที่ปรึกษาประจำชั้น (แสดงแจ้งเตือน 0/ร/มส. และเวลาเรียน <80% ทันทีเมื่อเข้าสู่ระบบ)
$myHomerooms   = get_teacher_homeroom_classes($tCodeNow);
$homeroomCards = [];
$hrHasAnyAlert = false;
if (!empty($myHomerooms)) {
    $hrTermSem  = $curTerm['semester'];
    $hrTermYr   = $curTerm['academic_year'];
    $hasCurTerm = false;
    foreach ($myHomerooms as $hrRow) {
        if ((string)$hrRow['semester'] === $hrTermSem && (string)$hrRow['academic_year'] === $hrTermYr) {
            $hasCurTerm = true;
            break;
        }
    }
    if (!$hasCurTerm) {
        $hrTermSem = (string)$myHomerooms[0]['semester'];
        $hrTermYr  = (string)$myHomerooms[0]['academic_year'];
    }
    foreach ($myHomerooms as $hrRow) {
        if ((string)$hrRow['semester'] === $hrTermSem && (string)$hrRow['academic_year'] === $hrTermYr) {
            $an = get_homeroom_analytics((string)$hrRow['class_level'], (string)$hrRow['room'], $hrTermSem, $hrTermYr);
            if ($an['fail_stu_count'] > 0 || $an['att_risk_count'] > 0) {
                $hrHasAnyAlert = true;
            }
            $homeroomCards[] = [
                'meta'      => $hrRow,
                'analytics' => $an,
            ];
        }
    }
}

// สิทธิ์ฝ่ายกิจการนักเรียน / ฝ่ายปกครอง (แสดงแถบทางลัดและเคสส่งต่อทันทีเมื่อเข้าสู่ระบบ)
$mySaRole = get_teacher_student_affairs_role($tCodeNow);
$saDeptName = student_affairs_dept_name();
$saReferredCnt = 0;
if ($mySaRole !== null) {
    $saReferredCnt = (int)$pdo->query("SELECT COUNT(*) FROM student_care_logs WHERE follow_up_status = 'referred'")->fetchColumn();
}

render_teacher_layout_start('ภาพรวมงานสอนและรายวิชาที่รับผิดชอบ', 'dashboard');
?>

<div class="stats-grid" style="margin-bottom:22px;">
    <div class="stat-card">
        <div class="stat-icon green"><?= svg_icon('book', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format(count($regCourses)) ?></div>
            <div class="stat-label">ห้องเรียนที่รับผิดชอบสอน<?= $myWeeklyPeriods > 0 ? ' · ' . $myWeeklyPeriods . ' คาบ/สัปดาห์' : '' ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue"><?= svg_icon('edit', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($myGradeItemsTotal) ?></div>
            <div class="stat-label">ช่องเก็บคะแนนรายชิ้นงาน · เช็คชื่อ <?= number_format($myAttSessions) ?> คาบ</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon gold"><?= svg_icon('grade', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($myGradeStructTot) ?></div>
            <div class="stat-label">สมุดเกรด ปพ.5 (อนุมัติแล้ว <?= number_format($myGradeStructPub) ?> วิชา)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><?= svg_icon('clipboard', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($totalQuiz) ?> / <?= number_format($totalCentral) ?></div>
            <div class="stat-label">ข้อสอบย่อย / สอบกลาง · ตรวจ OMR <?= number_format($totalGraded) ?> คน</div>
        </div>
    </div>
</div>

<?php if (!empty($homeroomCards)): ?>
<div class="card" style="margin-bottom:20px; border-left:4px solid <?= $hrHasAnyAlert ? 'var(--danger)' : 'var(--success)' ?>;">
    <div class="card-header">
        <h2>
            <?= svg_icon($hrHasAnyAlert ? 'alert' : 'users', 19) ?>
            แผงแจ้งเตือนครูที่ปรึกษาประจำชั้น (ภาคเรียน <?= e($homeroomCards[0]['meta']['semester']) ?>/<?= e($homeroomCards[0]['meta']['academic_year']) ?>)
        </h2>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <?php
            $firstHr = $homeroomCards[0]['meta'];
            $firstHrIdQ = 'hr_id=' . (int)$firstHr['id']
                . '&semester=' . rawurlencode((string)$firstHr['semester'])
                . '&year=' . rawurlencode((string)$firstHr['academic_year']);
            $firstPp6Q = 'level=' . rawurlencode((string)$firstHr['class_level'])
                . '&room=' . rawurlencode((string)$firstHr['room'])
                . '&semester=' . rawurlencode((string)$firstHr['semester'])
                . '&year=' . rawurlencode((string)$firstHr['academic_year']);
            ?>
            <a href="homeroom.php?<?= e($firstHrIdQ) ?>" class="btn btn-primary btn-sm">
                <?= svg_icon('users', 14) ?> เปิดระบบครูที่ปรึกษา
            </a>
            <a href="homeroom_attendance.php?<?= e($firstHrIdQ) ?>" class="btn btn-secondary btn-sm">
                <?= svg_icon('check_circle', 14) ?> เช็คชื่อโฮมรูม
            </a>
            <a href="homeroom_roster_print.php?<?= e($firstPp6Q) ?>" target="_blank" class="btn btn-secondary btn-sm">
                <?= svg_icon('list', 14) ?> พิมพ์รายชื่อห้อง
            </a>
            <a href="pp6_print.php?<?= e($firstPp6Q) ?>" target="_blank" class="btn btn-success btn-sm">
                <?= svg_icon('print', 14) ?> พิมพ์ ปพ.6 ทั้งห้อง
            </a>
        </div>
    </div>
    <div class="card-body" style="padding:14px 18px;">
        <?php foreach ($homeroomCards as $idxHr => $hc): ?>
            <?php
            $m  = $hc['meta'];
            $an = $hc['analytics'];
            $roomLabel = (string)$m['class_level'] . ((string)$m['room'] !== '' ? '/' . (string)$m['room'] : ' (ทุกห้อง)');
            $hrLinkQ = 'hr_id=' . (int)$m['id']
                . '&semester=' . rawurlencode((string)$m['semester'])
                . '&year=' . rawurlencode((string)$m['academic_year']);
            $hrQ = 'level=' . rawurlencode((string)$m['class_level'])
                . '&room=' . rawurlencode((string)$m['room'])
                . '&semester=' . rawurlencode((string)$m['semester'])
                . '&year=' . rawurlencode((string)$m['academic_year']);
            ?>
            <div style="<?= $idxHr > 0 ? 'margin-top:14px; padding-top:14px; border-top:1px dashed var(--border);' : '' ?>">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                        <strong style="font-size:15px; color:var(--primary);">ห้องที่ปรึกษา <?= e($roomLabel) ?></strong>
                        <span class="badge badge-draft"><?= e((string)$m['advisor_role']) ?></span>
                        <span class="badge badge-fair">นักเรียน <?= number_format((int)$an['total_students']) ?> คน</span>
                        <?php if ($an['fail_stu_count'] > 0): ?>
                            <span class="badge badge-improve">ติด 0 / ร / มส. : <?= number_format((int)$an['fail_stu_count']) ?> คน (<?= number_format((int)$an['fail_subj_count']) ?> วิชา)</span>
                        <?php else: ?>
                            <span class="badge badge-published">ปลอด 0 / ร / มส.</span>
                        <?php endif; ?>
                        <?php if ($an['att_risk_count'] > 0): ?>
                            <span class="badge badge-improve">เวลาเรียน &lt;80% : <?= number_format((int)$an['att_risk_count']) ?> คน</span>
                        <?php else: ?>
                            <span class="badge badge-published">เวลาเรียนปกติทุกคน</span>
                        <?php endif; ?>
                        <?php if ($an['room_avg_gpa'] !== null): ?>
                            <span class="badge badge-excellent">GPA เฉลี่ยห้อง <?= number_format((float)$an['room_avg_gpa'], 2) ?></span>
                        <?php endif; ?>
                    </div>
                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                        <a href="homeroom.php?<?= e($hrLinkQ) ?>" class="btn btn-secondary btn-sm"><?= svg_icon('document', 13) ?> ตรวจรายละเอียด / ประเมิน ปพ.6</a>
                        <a href="pp6_print.php?<?= e($hrQ) ?>" target="_blank" class="btn btn-secondary btn-sm"><?= svg_icon('print', 13) ?> พิมพ์ ปพ.6</a>
                    </div>
                </div>

                <?php if (!empty($an['alerts'])): ?>
                    <div class="table-responsive" style="margin-top:6px;">
                        <table class="data-table" style="font-size:13px;">
                            <thead>
                                <tr>
                                    <th style="width:105px;">รหัสนักเรียน</th>
                                    <th style="width:190px;">ชื่อ - นามสกุล</th>
                                    <th>รายการติด 0 / ร / มส.</th>
                                    <th>วิชาที่เวลาเรียนไม่พอ (&lt;80%)</th>
                                    <th class="text-center" style="width:120px;">พิมพ์รายคน</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($an['alerts'], 0, 5) as $al): ?>
                                    <tr>
                                        <td><strong><?= e($al['student_id']) ?></strong></td>
                                        <td><?= e($al['student_name']) ?></td>
                                        <td>
                                            <?php if (empty($al['fail_list'])): ?>
                                                <span style="color:var(--text-muted);">-</span>
                                            <?php else: ?>
                                                <?php foreach ($al['fail_list'] as $fl): ?>
                                                    <span class="badge badge-improve" style="margin:1px 3px 1px 0;">
                                                        <?= e($fl['subject_code']) ?> (<?= e($fl['grade_code']) ?>)
                                                    </span>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (empty($al['att_risks'])): ?>
                                                <span style="color:var(--text-muted);">-</span>
                                            <?php else: ?>
                                                <?php foreach ($al['att_risks'] as $ar): ?>
                                                    <span class="badge badge-fair" style="margin:1px 3px 1px 0; color:#92400e;">
                                                        <?= e($ar['subject_code']) ?> (<?= number_format((float)$ar['pct'], 1) ?>%)
                                                    </span>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <a href="pp6_print.php?<?= e($hrQ . '&student_id=' . rawurlencode((string)$al['student_id'])) ?>" target="_blank" class="btn btn-secondary btn-sm">
                                                <?= svg_icon('print', 12) ?> ปพ.6
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if (count($an['alerts']) > 5): ?>
                        <div style="margin-top:8px; font-size:12.5px; color:var(--text-muted);">
                            แสดง 5 จาก <?= number_format(count($an['alerts'])) ?> คนที่ต้องติดตาม —
                            <a href="homeroom.php?<?= e($hrLinkQ) ?>" style="font-weight:600; color:var(--primary);">ดูทั้งหมดและส่งออก Excel ในหน้าครูที่ปรึกษา</a>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div style="font-size:13.5px; color:var(--success); font-weight:600;">
                        <?= svg_icon('check_circle', 15) ?> นักเรียนในห้อง <?= e($roomLabel) ?> ไม่มีรายการติด 0 / ร / มส. หรือเวลาเรียนต่ำกว่าเกณฑ์ 80% ในขณะนี้
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($mySaRole !== null): ?>
<div class="card" style="margin-bottom:20px; border-left:4px solid var(--primary);">
    <div class="card-header">
        <h2>
            <?= svg_icon('shield', 19) ?>
            งาน<?= e($saDeptName) ?> (<?= e($mySaRole['role_title'] ?: 'ครูประจำฝ่าย') ?>)
            <?php if ($saReferredCnt > 0): ?>
                <span class="badge badge-improve" style="margin-left:6px;">เคสส่งต่อรอดำเนินการ <?= number_format($saReferredCnt) ?> เคส</span>
            <?php endif; ?>
        </h2>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="student_affairs.php" class="btn btn-primary btn-sm"><?= svg_icon('shield', 14) ?> เปิดศูนย์<?= e($saDeptName) ?></a>
            <a href="discipline_rules.php" class="btn btn-secondary btn-sm"><?= svg_icon('settings', 14) ?> เกณฑ์หักคะแนนเช็คชื่อ &amp; กฎระเบียบ</a>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($adminNotices)): ?>
<div class="card" style="margin-bottom:20px; border-left:4px solid var(--accent);">
    <div class="card-header">
        <h2><?= svg_icon('megaphone', 18) ?> ประกาศจากฝ่ายวิชาการถึงครูผู้สอน</h2>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <?php if ($myWeeklyPeriods > 0): ?>
                <a href="timetable.php" class="btn btn-secondary btn-sm"><?= svg_icon('timetable', 14) ?> ตารางสอนฉัน (<?= $myWeeklyPeriods ?> คาบ)</a>
            <?php endif; ?>
            <a href="announcements.php" class="btn btn-primary btn-sm"><?= svg_icon('megaphone', 14) ?> ดูทั้งหมด / โพสต์ถึงนักเรียน</a>
        </div>
    </div>
    <div class="card-body" style="padding:12px 18px;">
        <?php foreach ($adminNotices as $nt): ?>
            <div style="padding:8px 0; border-bottom:1px dashed var(--border);">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
                    <div>
                        <?php if ((int)$nt['is_pinned'] === 1): ?><span class="badge badge-pass" style="margin-right:5px;">ปักหมุด</span><?php endif; ?>
                        <strong style="color:var(--primary);"><?= e($nt['title']) ?></strong>
                    </div>
                    <span style="font-size:12px; color:var(--text-muted);"><?= e(format_thai_datetime($nt['created_at'])) ?></span>
                </div>
                <div style="font-size:13.5px; color:var(--text-muted); margin-top:3px;"><?= e(truncate_text((string)$nt['content'], 160, '...')) ?></div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($regCourses)): ?>
<div class="card" style="margin-bottom:20px;">
    <div class="card-header">
        <h2><?= svg_icon('book', 19) ?> รายวิชาและห้องเรียนที่ได้รับมอบหมายสอน (จากทะเบียนลงทะเบียนเรียน · <?= count($regCourses) ?> รายการ)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:180px;">กลุ่มสาระการเรียนรู้</th>
                    <th>รายวิชา / ภาคเรียน</th>
                    <th class="text-center" style="width:120px;">ชั้น / ห้องเรียน</th>
                    <th class="text-center" style="width:90px;">หน่วยกิต</th>
                    <th class="text-center">เครื่องมือการสอน (เช็คชื่อ / คะแนนเก็บ / ปพ.5 / ข้อสอบ)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($regCourses as $rc): ?>
                    <?php
                    $rcId  = (int)$rc['id'];
                    $rcRmQ = (string)$rc['room'] !== '' ? '&room=' . rawurlencode((string)$rc['room']) : '';
                    $rcItemCnt = $myItemBySubj[strtolower((string)$rc['subject_code'] . '|' . (string)$rc['class_level'])] ?? 0;
                    ?>
                    <tr>
                        <td><span class="badge badge-fair" style="white-space:normal; text-align:left;"><?= e($rc['display_group_name']) ?></span></td>
                        <td>
                            <strong><?= e($rc['subject_code']) ?></strong> — <?= e($rc['subject_name']) ?>
                            <div style="font-size:12px; color:var(--text-muted);">
                                ภาคเรียน <?= e($rc['semester']) ?>/<?= e($rc['academic_year']) ?> · <?= e($rc['subject_type'] ?: 'พื้นฐาน') ?>
                                <?= (string)$rc['classroom'] !== '' ? ' · ' . e($rc['classroom']) : '' ?>
                                <?= $rcItemCnt > 0 ? ' · <strong style="color:var(--primary);">คะแนนเก็บ ' . $rcItemCnt . ' ชิ้น</strong>' : '' ?>
                            </div>
                        </td>
                        <td class="text-center">
                            <strong><?= e($rc['class_level']) ?><?= (string)$rc['room'] !== '' ? '/' . e($rc['room']) : ' (ทุกห้อง)' ?></strong>
                            <div style="font-size:11.5px; color:var(--text-muted);"><?= (int)$rc['target_students'] ?> คน</div>
                        </td>
                        <td class="text-center"><strong><?= e(format_score_num((float)$rc['credits'])) ?></strong></td>
                        <td class="text-center">
                            <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:center;">
                                <a href="attendance.php?reg_id=<?= $rcId . $rcRmQ ?>" class="btn btn-secondary btn-sm">
                                    <?= svg_icon('check_circle', 13) ?> เช็คชื่อ
                                </a>
                                <a href="assignments.php?reg_id=<?= $rcId . $rcRmQ ?>" class="btn btn-warning btn-sm" title="เก็บคะแนนรายชิ้นงาน ก่อน-หลังกลางภาค และเฉลี่ยปรับสเกลลง ปพ.5 อัตโนมัติ">
                                    <?= svg_icon('edit', 13) ?> คะแนนเก็บ<?= $rcItemCnt > 0 ? ' (' . $rcItemCnt . ')' : '' ?>
                                </a>
                                <a href="gradebook.php?reg_id=<?= $rcId . $rcRmQ ?>" class="btn btn-primary btn-sm">
                                    <?= svg_icon('grade', 13) ?> สมุดเกรด ปพ.5
                                </a>
                                <a href="roster_print.php?reg_id=<?= $rcId . $rcRmQ ?>" target="_blank" class="btn btn-secondary btn-sm">
                                    <?= svg_icon('list', 13) ?> พิมพ์รายชื่อ
                                </a>
                                <a href="exam_submit.php?reg_id=<?= $rcId ?>" class="btn btn-success btn-sm" title="ออกข้อสอบย่อย หรือส่งข้อสอบกลางให้ฝ่ายวิชาการ">
                                    <?= svg_icon('send', 13) ?> ออกข้อสอบ
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('clipboard', 19) ?> ชุดข้อสอบของ <?= e($teacher['full_name']) ?> (<?= e($teacher['teacher_code']) ?>)</h2>
        <a href="exam_submit.php" class="btn btn-success btn-sm">
            <?= svg_icon('send', 14) ?> + เปิดชุดข้อสอบใหม่ / ส่งให้ฝ่ายวิชาการ
        </a>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>รอบการสอบ</th>
                    <th>รายวิชา / ระดับชั้น</th>
                    <th class="text-center">สถานะส่งวิชาการ</th>
                    <th class="text-center">คลัง / เฉลย</th>
                    <th class="text-center">ตรวจแล้ว</th>
                    <th class="text-center">ขั้นตอนการทำงาน</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assigned)): ?>
                    <tr>
                        <td colspan="6" class="text-center" style="padding:36px 20px; color:var(--text-muted);">
                            <div style="margin-bottom:12px;">
                                ยังไม่มีชุดข้อสอบในระบบของท่าน — ครูผู้สอนสามารถ <strong>เปิดชุดข้อสอบ กำหนดจำนวนข้อสอบเอง และกดส่งให้ฝ่ายวิชาการได้ทันที</strong> โดยไม่ต้องรอฝ่ายวิชาการมอบหมาย
                            </div>
                            <a href="exam_submit.php" class="btn btn-success">
                                <?= svg_icon('send', 15) ?> เปิดชุดข้อสอบ &amp; ส่งให้ฝ่ายวิชาการ
                            </a>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($assigned as $es): ?>
                        <?php
                        $esId    = (int)$es['id'];
                        $qCnt    = (int)$es['question_count'];
                        $kCnt    = (int)$es['key_sets_count'];
                        $gCnt    = (int)$es['graded_count'];
                        $tStu    = (int)$es['target_students'];
                        $isQuiz  = ((string)($es['project_scope'] ?? 'central') === 'quiz');
                        $isPub   = ((int)$es['is_published'] === 1);
                        $stCode  = strtolower((string)($es['submission_status'] ?? 'draft'));
                        $stMeta  = exam_submission_status_meta($stCode);
                        $revNote = trim((string)($es['review_note'] ?? ''));
                        ?>
                        <tr>
                            <td>
                                <strong><?= e($es['project_name']) ?></strong>
                                <div style="font-size:12px; color:var(--text-muted);">
                                    ภาคเรียน <?= e($es['semester']) ?>/<?= e($es['academic_year']) ?>
                                    · <?= $isQuiz ? '<strong style="color:var(--success);">ข้อสอบย่อย (ไม่อิงวิชาการ)</strong>' : 'สอบกลาง (วิชาการ)' ?>
                                </div>
                            </td>
                            <td>
                                <strong><?= e($es['subject_code']) ?></strong> — <?= e($es['subject_name']) ?>
                                <div style="font-size:12px; color:var(--text-muted);">ระดับชั้น <?= e($es['class_level']) ?> · <?= (int)$es['total_questions'] ?> ข้อ (<?= max(5, (int)($es['exam_duration'] ?? 60)) ?> นาที)</div>
                            </td>
                            <td class="text-center">
                                <?php if ($isQuiz): ?>
                                    <span class="badge <?= $isPub ? 'badge-published' : 'badge-draft' ?>"><?= $isPub ? 'แสดงในหน้านักเรียน' : 'ซ่อนผลไว้ก่อน' ?></span>
                                <?php else: ?>
                                    <span class="badge <?= e($stMeta['badge']) ?>"><?= e($stMeta['short']) ?></span>
                                    <?php if ($revNote !== ''): ?>
                                        <div style="font-size:11px; color:<?= $stCode === 'revision' ? 'var(--danger)' : 'var(--success)' ?>; margin-top:3px;"><?= e(truncate_text($revNote, 48, '...')) ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= $qCnt > 0 ? 'badge-fair' : 'badge-draft' ?>"><?= $qCnt ?> ข้อ</span>
                                <span class="badge <?= $kCnt > 0 ? 'badge-published' : 'badge-draft' ?>" style="margin-left:2px;"><?= $kCnt > 0 ? $kCnt . ' ชุด' : 'ยังไม่สร้าง' ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= $gCnt > 0 ? 'badge-excellent' : 'badge-draft' ?>">
                                    <?= $gCnt ?><?= $tStu > 0 ? ' / ' . $tStu : '' ?> คน
                                </span>
                            </td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:5px; flex-wrap:wrap; justify-content:center;">
                                    <a href="questions.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm" title="จัดการคลังข้อสอบ">
                                        <?= svg_icon('book', 13) ?> คลังข้อสอบ
                                    </a>
                                    <a href="exam_paper.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm" title="สร้างชุดข้อสอบและเฉลย">
                                        <?= svg_icon('shuffle', 13) ?> ชุดข้อสอบ
                                    </a>
                                    <a href="answer_sheet.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm" title="พิมพ์กระดาษคำตอบ OMR">
                                        <?= svg_icon('omr', 13) ?> กระดาษ OMR
                                    </a>
                                    <a href="omr_grader.php?es_id=<?= $esId ?>" class="btn btn-success btn-sm" title="ตรวจข้อสอบ OMR อัตโนมัติ">
                                        <?= svg_icon('camera', 13) ?> ตรวจ OMR
                                    </a>
                                    <a href="score_report.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm" title="รายงานผลคะแนนรายวิชา">
                                        <?= svg_icon('chart', 13) ?> รายงานสอบ
                                    </a>
                                    <?php if (!$isQuiz && ($stCode === 'draft' || $stCode === 'revision')): ?>
                                        <a href="exam_submit.php?mode=central&focus=<?= $esId ?>#centralExams" class="btn btn-primary btn-sm" title="ส่งข้อสอบให้ฝ่ายวิชาการตรวจรับ">
                                            <?= svg_icon('send', 13) ?> ส่งวิชาการ
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($teacherSchedules)): ?>
<div class="card" style="margin-top:20px;">
    <div class="card-header">
        <h2><?= svg_icon('calendar', 18) ?> ตารางสอบและการคุมสอบของคุณ (<?= count($teacherSchedules) ?> รายการ)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:210px;">วัน / เดือน / ปี</th>
                    <th style="width:120px;">เวลา</th>
                    <th>รายวิชา / โครงการ</th>
                    <th class="text-center" style="width:85px;">ระดับชั้น</th>
                    <th style="width:140px;">ห้องสอบ</th>
                    <th class="text-center" style="width:140px;">บทบาท</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($teacherSchedules as $ts): ?>
                    <tr>
                        <td><strong><?= e(format_thai_date_weekday($ts['exam_date'])) ?></strong></td>
                        <td><strong><?= e($ts['start_time']) ?> – <?= e($ts['end_time']) ?> น.</strong></td>
                        <td>
                            <strong><?= e($ts['subject_code'] !== '' ? ($ts['subject_code'] . ' ') : '') ?><?= e($ts['subject_name']) ?></strong>
                            <div style="font-size:12px; color:var(--text-muted);"><?= e($ts['project_name']) ?> (<?= e($ts['semester']) ?>/<?= e($ts['academic_year']) ?>)</div>
                        </td>
                        <td class="text-center"><span class="badge badge-fair"><?= $ts['class_level'] !== '' ? e($ts['class_level']) : 'ทุกชั้น' ?></span></td>
                        <td><?= e($ts['exam_room'] ?: '-') ?></td>
                        <td class="text-center"><span class="badge badge-published"><?= e($ts['_role_tag']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php render_teacher_layout_end(); ?>

