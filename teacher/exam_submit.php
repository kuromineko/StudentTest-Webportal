<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$teacher = require_teacher('../');
$pdo     = db();
$now     = date('Y-m-d H:i:s');
$tCode   = (string)$teacher['teacher_code'];
$tName   = (string)$teacher['full_name'];

// ===================== จัดการ POST =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('exam_submit.php');
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create_or_update_exam') {
            $projectRaw = trim((string)($_POST['project_id'] ?? ''));
            $courseKey  = trim((string)($_POST['course_pick'] ?? ''));
            $sCode      = trim((string)($_POST['subject_code'] ?? ''));
            $sName      = trim((string)($_POST['subject_name'] ?? ''));
            $cLevel     = trim((string)($_POST['class_level'] ?? ''));
            $totalQ     = max(1, min(100, (int)($_POST['total_questions'] ?? 20)));
            $duration   = max(10, min(300, (int)($_POST['exam_duration'] ?? 60)));
            $tNote      = trim((string)($_POST['teacher_note'] ?? ''));
            $submitNow  = !empty($_POST['submit_now']);

            // รองรับการเลือกจาก course_pick ("CODE||LEVEL||NAME")
            if ($courseKey !== '' && strpos($courseKey, '||') !== false) {
                $parts = explode('||', $courseKey, 3);
                if ($sCode === '')  $sCode  = trim((string)($parts[0] ?? ''));
                if ($cLevel === '') $cLevel = trim((string)($parts[1] ?? ''));
                if ($sName === '')  $sName  = trim((string)($parts[2] ?? ''));
            }

            if ($sCode === '' || $cLevel === '') {
                set_flash('error', 'กรุณาเลือกรายวิชาและระดับชั้นที่ต้องการออกข้อสอบให้ครบถ้วน');
                redirect('exam_submit.php');
            }

            if ($sName === '') {
                $lk = $pdo->prepare('SELECT subject_name FROM subjects WHERE subject_code = :c LIMIT 1');
                $lk->execute([':c' => $sCode]);
                $foundName = $lk->fetchColumn();
                $sName = $foundName ? (string)$foundName : $sCode;
            }

            // กำหนดโครงการสอบ (หรือสร้างรอบสอบย่อยอัตโนมัติ)
            if ($projectRaw === '__QUIZ__' || $projectRaw === '' || $projectRaw === '0') {
                $pid = ensure_classroom_quiz_project();
                // สอบย่อยส่วนตัวไม่ต้องรอฝ่ายวิชาการอนุมัติ
                $initStatus  = 'approved';
                $submittedAt = $now;
            } else {
                $pid = (int)$projectRaw;
                $chkProj = $pdo->prepare('SELECT id, project_name FROM exam_projects WHERE id = :id LIMIT 1');
                $chkProj->execute([':id' => $pid]);
                $projRow = $chkProj->fetch();
                if (!$projRow) {
                    set_flash('error', 'ไม่พบรอบการสอบ/โครงการสอบที่เลือก');
                    redirect('exam_submit.php');
                }
                $initStatus  = $submitNow ? 'submitted' : 'draft';
                $submittedAt = $submitNow ? $now : '';
            }

            // ตรวจสอบว่ามีรายการเดิมอยู่แล้วหรือไม่ (กรณีส่งให้คนอื่นไว้แล้ว ป้องกันเขียนทับของครูอื่นโดยไม่ได้ตั้งใจ)
            $chkExist = $pdo->prepare('
                SELECT id, teacher_code, submission_status FROM exam_subjects
                WHERE portal_project_id = :pid AND subject_code = :sc AND class_level = :lv
                LIMIT 1
            ');
            $chkExist->execute([':pid' => $pid, ':sc' => $sCode, ':lv' => $cLevel]);
            $existRow = $chkExist->fetch();

            if ($existRow && (string)$existRow['teacher_code'] !== '' && strcasecmp((string)$existRow['teacher_code'], $tCode) !== 0) {
                set_flash('warning', "รายวิชา {$sCode} ({$cLevel}) ในรอบสอบนี้มีครูผู้สอนท่านอื่นรับผิดชอบอยู่แล้ว กรุณาตรวจสอบกับฝ่ายวิชาการ");
                redirect('exam_submit.php');
            }

            if ($existRow) {
                $upd = $pdo->prepare('
                    UPDATE exam_subjects
                    SET subject_name      = :sn,
                        teacher_code      = :tc,
                        teacher_name      = :tn,
                        total_questions   = :tq,
                        exam_duration     = :dur,
                        teacher_note      = :note,
                        submission_status = :st,
                        submitted_at      = CASE WHEN :st2 = \'submitted\' THEN :sat ELSE submitted_at END
                    WHERE id = :id
                ');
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
                $ins = $pdo->prepare('
                    INSERT INTO exam_subjects
                        (portal_project_id, subject_code, subject_name, class_level, teacher_code, teacher_name, total_questions,
                         submission_status, exam_duration, teacher_note, submitted_at, created_by_role)
                    VALUES (:pid, :sc, :sn, :lv, :tc, :tn, :tq, :st, :dur, :note, :sat, \'teacher\')
                ');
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

            if ($initStatus === 'submitted') {
                set_flash('success', "ส่งข้อสอบวิชา {$sCode} {$sName} ({$cLevel}) จำนวน {$totalQ} ข้อ ให้ฝ่ายวิชาการตรวจสอบเรียบร้อยแล้ว");
            } elseif ($projectRaw === '__QUIZ__') {
                set_flash('success', "เปิดชุดสอบย่อยวิชา {$sCode} {$sName} ({$cLevel}) จำนวน {$totalQ} ข้อเรียบร้อยแล้ว สามารถเพิ่มข้อสอบและพิมพ์/ตรวจ OMR ได้ทันที");
            } else {
                set_flash('success', "เปิดชุดข้อสอบวิชา {$sCode} {$sName} ({$cLevel}) จำนวน {$totalQ} ข้อเรียบร้อยแล้ว เมื่อเตรียมข้อสอบ/เฉลยครบแล้วสามารถกดปุ่ม \"ส่งข้อสอบให้ฝ่ายวิชาการ\" ได้ทันที");
            }
            redirect('exam_submit.php?focus=' . $targetEsId);
        } elseif ($action === 'submit_to_admin') {
            $esId     = (int)($_POST['es_id'] ?? 0);
            $totalQ   = max(1, min(100, (int)($_POST['total_questions'] ?? 0)));
            $duration = max(10, min(300, (int)($_POST['exam_duration'] ?? 60)));
            $tNote    = trim((string)($_POST['teacher_note'] ?? ''));

            $row = resolve_teacher_exam_subject($esId, $teacher);
            if (!$row) {
                set_flash('error', 'ไม่พบรายวิชาข้อสอบที่ต้องการส่ง');
                redirect('exam_submit.php');
            }
            if ($totalQ <= 0) {
                $totalQ = max(1, (int)$row['total_questions'] ?: 20);
            }

            $upd = $pdo->prepare("
                UPDATE exam_subjects
                SET total_questions   = :tq,
                    exam_duration     = :dur,
                    teacher_note      = :note,
                    submission_status = 'submitted',
                    submitted_at      = :sat,
                    review_note       = ''
                WHERE id = :id AND LOWER(teacher_code) = LOWER(:tc)
            ");
            $upd->execute([
                ':tq'   => $totalQ,
                ':dur'  => $duration,
                ':note' => $tNote,
                ':sat'  => $now,
                ':id'   => (int)$row['id'],
                ':tc'   => $tCode,
            ]);

            set_flash('success', "ส่งข้อสอบวิชา {$row['subject_code']} {$row['subject_name']} ({$row['class_level']}) จำนวน {$totalQ} ข้อ ให้ฝ่ายวิชาการตรวจรับเรียบร้อยแล้ว");
            $backTo = (string)($_POST['return_to'] ?? '');
            if ($backTo === 'exam_paper') {
                redirect('exam_paper.php?es_id=' . (int)$row['id']);
            }
            redirect('exam_submit.php');
        } elseif ($action === 'update_exam_spec') {
            $esId     = (int)($_POST['es_id'] ?? 0);
            $totalQ   = max(1, min(100, (int)($_POST['total_questions'] ?? 20)));
            $duration = max(10, min(300, (int)($_POST['exam_duration'] ?? 60)));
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
            redirect('exam_submit.php');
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
            redirect('exam_submit.php');
        }
    } catch (Throwable $ex) {
        set_flash('error', 'เกิดข้อผิดพลาด: ' . $ex->getMessage());
    }

    redirect('exam_submit.php');
}

// ===================== โหลดข้อมูลสำหรับแสดงผล =====================
$assigned   = get_teacher_assigned_subjects($tCode);
$regCourses = get_teacher_registered_courses($tCode);
$projects   = $pdo->query('SELECT * FROM exam_projects ORDER BY academic_year DESC, semester DESC, id DESC')->fetchAll();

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

// คลังรายวิชาทั้งหมดของโรงเรียน (กรณีครูยังไม่มีทะเบียนห้องหรือต้องการเลือกวิชาอื่น)
$allMasterSubjects = $pdo->query("
    SELECT s.subject_code, s.subject_name, s.class_level, COALESCE(sg.group_name, 'ไม่ระบุกลุ่มสาระ') AS group_name
    FROM subjects s
    LEFT JOIN subject_groups sg ON sg.id = s.group_id
    ORDER BY COALESCE(sg.sort_order, 99) ASC, s.class_level ASC, s.subject_code ASC
")->fetchAll();

// Pre-select จาก ?reg_id=ID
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

// สรุปนับสถานะ
$cntDraft     = 0;
$cntSubmitted = 0;
$cntApproved  = 0;
$cntRevision  = 0;
foreach ($assigned as $es) {
    $st = strtolower((string)($es['submission_status'] ?? 'draft'));
    if ($st === 'submitted') $cntSubmitted++;
    elseif ($st === 'approved') $cntApproved++;
    elseif ($st === 'revision') $cntRevision++;
    else $cntDraft++;
}

$focusId = isset($_GET['focus']) ? (int)$_GET['focus'] : 0;

render_teacher_layout_start('เปิดชุดสอบ & ส่งข้อสอบให้ฝ่ายวิชาการ', 'exam_submit');
?>

<!-- คำอธิบายขั้นตอนการทำงานรูปแบบใหม่ (ครูเป็นผู้เริ่มออกข้อสอบและส่งให้ฝ่ายวิชาการเอง) -->
<div class="alert alert-info" style="margin-bottom:18px;">
    <?= svg_icon('info', 18) ?>
    <div>
        <strong>ขั้นตอนออกข้อสอบแบบใหม่ (ไม่ต้องรอฝ่ายวิชาการมอบหมายวิชา):</strong>
        1) เลือกรายวิชาที่ท่านสอน + เลือกรอบการสอบ (เช่น สอบกลางภาค/ปลายภาค หรือ สอบย่อยเก็บคะแนน) และ <strong>กำหนดจำนวนข้อสอบเอง (1–100 ข้อ)</strong>
        &rarr; 2) เพิ่มโจทย์ใน <strong>คลังข้อสอบ</strong> และสร้าง <strong>ชุดข้อสอบ/เฉลย</strong>
        &rarr; 3) กดปุ่ม <strong>"ส่งข้อสอบให้ฝ่ายวิชาการ"</strong> เพื่อให้ฝ่ายวิชาการตรวจรับและจัดพิมพ์ข้อสอบได้ทันที
    </div>
</div>

<!-- สรุปสถานะข้อสอบของครู -->
<div class="stats-grid" style="margin-bottom:20px;">
    <div class="stat-card">
        <div class="stat-icon"><?= svg_icon('book', 22) ?></div>
        <div>
            <div class="stat-value"><?= number_format($cntDraft) ?></div>
            <div class="stat-label">ฉบับร่าง (กำลังออกข้อสอบ)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon gold"><?= svg_icon('send', 22) ?></div>
        <div>
            <div class="stat-value"><?= number_format($cntSubmitted) ?></div>
            <div class="stat-label">ส่งให้ฝ่ายวิชาการแล้ว (รอตรวจรับ)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><?= svg_icon('check_circle', 22) ?></div>
        <div>
            <div class="stat-value"><?= number_format($cntApproved) ?></div>
            <div class="stat-label">อนุมัติแล้ว / พร้อมจัดสอบ</div>
        </div>
    </div>
    <div class="stat-card" style="<?= $cntRevision > 0 ? 'border-color:#FCA5A5; background:#FEF2F2;' : '' ?>">
        <div class="stat-icon" style="<?= $cntRevision > 0 ? 'background:#FEE2E2; color:#B91C1C;' : '' ?>"><?= svg_icon('alert', 22) ?></div>
        <div>
            <div class="stat-value" style="<?= $cntRevision > 0 ? 'color:#B91C1C;' : '' ?>"><?= number_format($cntRevision) ?></div>
            <div class="stat-label">ฝ่ายวิชาการส่งกลับแก้ไข</div>
        </div>
    </div>
</div>

<!-- ฟอร์มเปิดชุดข้อสอบใหม่โดยครูผู้สอน -->
<div class="card" style="margin-bottom:22px;">
    <div class="card-header">
        <h2><?= svg_icon('plus', 19) ?> เปิดชุดข้อสอบใหม่ / กำหนดจำนวนข้อสอบเอง</h2>
        <span class="badge badge-published">ครูผู้สอนเป็นผู้กำหนดจำนวนข้อและส่งให้ฝ่ายวิชาการ</span>
    </div>
    <div class="card-body">
        <form method="post" action="exam_submit.php" id="createTeacherExamForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_or_update_exam">

            <div class="form-grid-2" style="margin-bottom:14px;">
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">1. เลือกรายวิชาที่ท่านสอน *</label>
                    <select name="course_pick" id="coursePickSelect" class="form-control" required>
                        <option value="">-- เลือกรายวิชาที่ต้องการออกข้อสอบ --</option>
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
                    <?php if (empty($myCourseOptions) && empty($allMasterSubjects)): ?>
                        <div class="form-hint" style="color:var(--danger);">ยังไม่มีรายวิชาในระบบ กรุณาแจ้งฝ่ายวิชาการเพิ่มรายวิชาและลงทะเบียนเรียนรายห้องก่อนครับ</div>
                    <?php endif; ?>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">2. เลือกรอบการสอบ / โครงการสอบ *</label>
                    <select name="project_id" class="form-control" required>
                        <?php foreach ($projects as $pr): ?>
                            <option value="<?= (int)$pr['id'] ?>">
                                <?= e($pr['project_name']) ?> (ภาคเรียน <?= e($pr['semester']) ?>/<?= e($pr['academic_year']) ?>)
                            </option>
                        <?php endforeach; ?>
                        <option value="__QUIZ__" <?= empty($projects) ? 'selected' : '' ?>>
                            สอบย่อย / เก็บคะแนนระหว่างเรียน (ครูจัดสอบเอง ไม่ต้องส่งฝ่ายวิชาการ)
                        </option>
                    </select>
                    <div class="form-hint">เลือก "สอบกลางภาค/ปลายภาค" เพื่อส่งข้อสอบให้ฝ่ายวิชาการ หรือเลือก "สอบย่อย" เพื่อออกข้อสอบเก็บคะแนนเองได้ทันที</div>
                </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr 2fr; gap:14px; align-items:start; margin-bottom:14px;">
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">3. จำนวนข้อสอบที่จะออก (1–100 ข้อ) *</label>
                    <input type="number" name="total_questions" id="inputTotalQ" class="form-control" min="1" max="100" value="20" required>
                    <div style="display:flex; gap:4px; flex-wrap:wrap; margin-top:6px;">
                        <?php foreach ([10, 20, 25, 30, 40, 50, 80, 100] as $presetQ): ?>
                            <button type="button" class="btn btn-secondary btn-sm q-preset-btn" data-q="<?= $presetQ ?>" style="padding:2px 8px; font-size:11.5px;"><?= $presetQ ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">4. เวลาสอบ (นาที)</label>
                    <input type="number" name="exam_duration" class="form-control" min="10" max="300" value="60" required>
                    <div class="form-hint">เช่น 40, 50, 60 หรือ 90 นาที</div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">5. หมายเหตุถึงฝ่ายวิชาการ (ถ้ามี)</label>
                    <input type="text" name="teacher_note" class="form-control" placeholder="เช่น ปรนัย 40 ข้อ สุ่ม 2 ชุด ใช้กระดาษคำตอบ OMR แบบ 50 ข้อ">
                </div>
            </div>

            <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('plus', 15) ?> บันทึกเป็นฉบับร่าง &amp; เริ่มออกข้อสอบ
                </button>
                <button type="submit" name="submit_now" value="1" class="btn btn-success" onclick="return confirm('ยืนยันบันทึกและส่งรายการข้อสอบนี้ให้ฝ่ายวิชาการตรวจสอบทันที?');">
                    <?= svg_icon('send', 15) ?> บันทึกและส่งให้ฝ่ายวิชาการทันที
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ตารางรายการข้อสอบทั้งหมดของครูและสถานะการส่ง -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('clipboard', 19) ?> รายการข้อสอบทั้งหมดของ <?= e($tName) ?> (<?= count($assigned) ?> รายการ)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:170px;">รอบการสอบ</th>
                    <th>รายวิชา / ระดับชั้น</th>
                    <th class="text-center" style="width:140px;">จำนวนข้อ / เวลา</th>
                    <th class="text-center" style="width:130px;">ความพร้อม</th>
                    <th style="width:210px;">สถานะส่งฝ่ายวิชาการ</th>
                    <th class="text-center">จัดการ &amp; ส่งข้อสอบ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assigned)): ?>
                    <tr>
                        <td colspan="6" class="text-center" style="padding:36px 20px; color:var(--text-muted);">
                            ยังไม่มีรายการข้อสอบของท่าน กรุณาเลือกรายวิชาและจำนวนข้อสอบในฟอร์มด้านบนเพื่อเริ่มสร้างชุดข้อสอบได้เลยครับ
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($assigned as $es): ?>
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
                        <tr style="<?= $isFocus ? 'background:#F0FDF4;' : ($stCode === 'revision' ? 'background:#FEF2F2;' : '') ?>">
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
                                            <input type="number" name="total_questions" value="<?= $totQ ?>" min="1" max="100" class="form-control" style="width:62px; padding:3px 6px; font-size:12.5px; text-align:center;" title="จำนวนข้อสอบ">
                                            <span style="font-size:11.5px;">ข้อ</span>
                                        </div>
                                        <div style="display:flex; gap:4px; align-items:center;">
                                            <input type="number" name="exam_duration" value="<?= $durMin ?>" min="10" max="300" class="form-control" style="width:62px; padding:3px 6px; font-size:12px; text-align:center;" title="เวลาสอบ (นาที)">
                                            <span style="font-size:11px; color:var(--text-muted);">นาที</span>
                                            <button type="submit" class="btn btn-secondary btn-sm" style="padding:2px 6px; font-size:11px;" title="บันทึกจำนวนข้อและเวลา"><?= svg_icon('save', 12) ?></button>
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
        var inp = document.getElementById('inputTotalQ');
        if (inp) inp.value = this.getAttribute('data-q') || '20';
    });
});
</script>

<?php render_teacher_layout_end(); ?>

