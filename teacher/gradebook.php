<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/spreadsheet.php';

$teacher  = require_teacher('../');
$pdo      = db();
$assigned = get_teacher_teaching_courses((string)$teacher['teacher_code']);

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$regId         = isset($_GET['reg_id']) ? (int)$_GET['reg_id'] : 0;
$activeSubject = resolve_teacher_teaching_course($esId, $regId, $teacher);

if (!$activeSubject) {
    set_flash('warning', 'ยังไม่มีรายวิชาที่ได้รับมอบหมายให้คุณ กรุณาติดต่อฝ่ายวิชาการ');
    redirect('index.php');
}

$esId        = (int)$activeSubject['id'];
$subjectCode = (string)$activeSubject['subject_code'];
$subjectName = (string)$activeSubject['subject_name'];
$classLevel  = (string)$activeSubject['class_level'];
$semester    = (string)($activeSubject['semester'] ?: '1');
$acadYear    = (string)($activeSubject['academic_year'] ?: ((int)date('Y') + 543));
$roomFilter  = trim((string)($_GET['room'] ?? ($activeSubject['room'] ?? '')));
$initCredits = max(0.5, (float)($activeSubject['credits'] ?? 1.0));
$now         = date('Y-m-d H:i:s');

// โหลดหรือสร้างโครงสร้างคะแนน (grade_structures) ของรายวิชานี้
$stStmt = $pdo->prepare('SELECT * FROM grade_structures WHERE semester = :s AND academic_year = :y AND subject_code = :sc AND class_level = :lv LIMIT 1');
$stStmt->execute([':s' => $semester, ':y' => $acadYear, ':sc' => $subjectCode, ':lv' => $classLevel]);
$structure = $stStmt->fetch();

if (!$structure) {
    $insSt = $pdo->prepare('
        INSERT INTO grade_structures (semester, academic_year, subject_code, subject_name, class_level, teacher_code, teacher_name, credits, w_collect1, w_midterm, w_collect2, w_final, updated_at)
        VALUES (:s, :y, :sc, :sn, :lv, :tc, :tn, :cr, 20, 20, 30, 30, :t)
    ');
    $insSt->execute([
        ':s'  => $semester, ':y' => $acadYear, ':sc' => $subjectCode, ':sn' => $subjectName,
        ':lv' => $classLevel, ':tc' => (string)$teacher['teacher_code'], ':tn' => (string)$teacher['full_name'],
        ':cr' => $initCredits, ':t' => $now,
    ]);
    $stStmt->execute([':s' => $semester, ':y' => $acadYear, ':sc' => $subjectCode, ':lv' => $classLevel]);
    $structure = $stStmt->fetch();
}
$structId = (int)$structure['id'];

// ===================== จัดการ POST =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $backUrl = 'gradebook.php?es_id=' . $esId . ($roomFilter !== '' ? '&room=' . rawurlencode($roomFilter) : '');
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect($backUrl);
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_structure') {
        $credits = max(0.5, min(10.0, (float)($_POST['credits'] ?? 1.0)));
        $w1 = max(0, min(100, (float)($_POST['w_collect1'] ?? 20)));
        $w2 = max(0, min(100, (float)($_POST['w_midterm'] ?? 20)));
        $w3 = max(0, min(100, (float)($_POST['w_collect2'] ?? 30)));
        $w4 = max(0, min(100, (float)($_POST['w_final'] ?? 30)));
        $l1 = trim((string)($_POST['label_c1'] ?? 'เก็บก่อนกลางภาค')) ?: 'เก็บก่อนกลางภาค';
        $l2 = trim((string)($_POST['label_mid'] ?? 'สอบกลางภาค')) ?: 'สอบกลางภาค';
        $l3 = trim((string)($_POST['label_c2'] ?? 'เก็บหลังกลางภาค')) ?: 'เก็บหลังกลางภาค';
        $l4 = trim((string)($_POST['label_fin'] ?? 'สอบปลายภาค')) ?: 'สอบปลายภาค';

        $sumW = round($w1 + $w2 + $w3 + $w4, 2);
        if (abs($sumW - 100.0) > 0.01) {
            set_flash('error', "ผลรวมค่าน้ำหนักทั้ง 4 ช่องต้องเท่ากับ 100 คะแนน (ปัจจุบันรวม {$sumW} คะแนน)");
            redirect($backUrl);
        }

        $pdo->prepare('
            UPDATE grade_structures
            SET credits = :cr, w_collect1 = :w1, w_midterm = :w2, w_collect2 = :w3, w_final = :w4,
                label_c1 = :l1, label_mid = :l2, label_c2 = :l3, label_fin = :l4, updated_at = :t
            WHERE id = :id
        ')->execute([
            ':cr' => $credits, ':w1' => $w1, ':w2' => $w2, ':w3' => $w3, ':w4' => $w4,
            ':l1' => $l1, ':l2' => $l2, ':l3' => $l3, ':l4' => $l4, ':t' => $now, ':id' => $structId,
        ]);
        // คำนวณเฉลี่ยคะแนนเก็บรายชิ้นงานทุกช่วงให้ปรับสเกลตรงตามน้ำหนักโครงสร้างใหม่ทันที
        $reSync = sync_grade_items_to_records($structId);
        $syncNote = !empty($reSync['synced_slots']) ? ' และปรับสเกลคะแนนเก็บรายชิ้นงานให้ตรงโครงสร้างใหม่โดยอัตโนมัติแล้ว' : '';
        set_flash('success', "บันทึกโครงสร้างคะแนน ({$w1}:{$w2}:{$w3}:{$w4} = 100 คะแนน · {$credits} หน่วยกิต){$syncNote}");
        redirect($backUrl);
    } elseif ($action === 'pull_omr') {
        $srcProjId  = (int)($_POST['omr_project_id'] ?? 0);
        $targetSlot = (string)($_POST['target_slot'] ?? 's_midterm');
        if (!in_array($targetSlot, ['s_collect1', 's_midterm', 's_collect2', 's_final'], true)) {
            $targetSlot = 's_midterm';
        }
        $weightMap = [
            's_collect1' => (float)$structure['w_collect1'],
            's_midterm'  => (float)$structure['w_midterm'],
            's_collect2' => (float)$structure['w_collect2'],
            's_final'    => (float)$structure['w_final'],
        ];
        $slotMax = $weightMap[$targetSlot];

        if ($srcProjId <= 0 || $slotMax <= 0) {
            set_flash('error', 'กรุณาเลือกโครงการสอบและช่องคะแนนที่มีน้ำหนักมากกว่า 0');
            redirect($backUrl);
        }

        // หาคะแนนเต็มของวิชานี้ในโครงการสอบนั้น
        $mxStmt = $pdo->prepare('SELECT total_questions FROM exam_subjects WHERE portal_project_id = :pid AND subject_code = :sc LIMIT 1');
        $mxStmt->execute([':pid' => $srcProjId, ':sc' => $subjectCode]);
        $examFull = max(1, (int)($mxStmt->fetchColumn() ?: 0));

        $resStmt = $pdo->prepare('SELECT student_id, score, total_questions FROM exam_results WHERE portal_project_id = :pid AND subject_code = :sc');
        $resStmt->execute([':pid' => $srcProjId, ':sc' => $subjectCode]);
        $omrRows = $resStmt->fetchAll();

        if (empty($omrRows)) {
            set_flash('warning', 'ไม่พบผลคะแนนสอบ OMR ของวิชานี้ในโครงการสอบที่เลือก');
            redirect($backUrl);
        }

        $pdo->beginTransaction();
        try {
            $pulled = 0;
            $getRec = $pdo->prepare('SELECT * FROM grade_records WHERE structure_id = :sid AND student_id = :st LIMIT 1');
            $upsert = $pdo->prepare('
                INSERT INTO grade_records (structure_id, student_id, s_collect1, s_midterm, s_collect2, s_final, total_score, grade_code, special_status, note, updated_at)
                VALUES (:id, :st, :s1, :s2, :s3, :s4, :tot, :gr, :sp, :nt, :t)
                ON CONFLICT(structure_id, student_id) DO UPDATE SET
                    s_collect1 = excluded.s_collect1,
                    s_midterm = excluded.s_midterm,
                    s_collect2 = excluded.s_collect2,
                    s_final = excluded.s_final,
                    total_score = excluded.total_score,
                    grade_code = excluded.grade_code,
                    updated_at = excluded.updated_at
            ');

            foreach ($omrRows as $or) {
                $sid  = (string)$or['student_id'];
                $full = max(1, (int)($or['total_questions'] ?: $examFull));
                $scaled = round(min($slotMax, ((float)$or['score'] / $full) * $slotMax), 2);

                $getRec->execute([':sid' => $structId, ':st' => $sid]);
                $cur = $getRec->fetch();
                $vals = [
                    's_collect1' => $cur ? (float)$cur['s_collect1'] : 0.0,
                    's_midterm'  => $cur ? (float)$cur['s_midterm'] : 0.0,
                    's_collect2' => $cur ? (float)$cur['s_collect2'] : 0.0,
                    's_final'    => $cur ? (float)$cur['s_final'] : 0.0,
                ];
                $vals[$targetSlot] = $scaled;
                $tot = round($vals['s_collect1'] + $vals['s_midterm'] + $vals['s_collect2'] + $vals['s_final'], 2);
                $sp  = $cur ? (string)$cur['special_status'] : '';
                $gr  = compute_thai_grade($tot, $sp);

                $upsert->execute([
                    ':id'  => $structId, ':st' => $sid,
                    ':s1'  => $vals['s_collect1'], ':s2' => $vals['s_midterm'],
                    ':s3'  => $vals['s_collect2'], ':s4' => $vals['s_final'],
                    ':tot' => $tot, ':gr' => $gr, ':sp' => $sp,
                    ':nt'  => $cur ? (string)$cur['note'] : '', ':t' => $now,
                ]);
                $pulled++;
            }
            $pdo->commit();
            set_flash('success', "ดึงคะแนนสอบ OMR เข้าช่องคะแนนและคำนวณเกรดใหม่เรียบร้อยแล้วจำนวน {$pulled} คน (ปรับสัดส่วนเทียบเต็ม {$slotMax} คะแนนอัตโนมัติ)");
        } catch (Throwable $ex) {
            $pdo->rollBack();
            set_flash('error', 'ดึงคะแนน OMR ไม่สำเร็จ: ' . $ex->getMessage());
        }
        redirect($backUrl);
    } elseif ($action === 'save_grades') {
        $rowsPost = $_POST['g'] ?? [];
        if (is_array($rowsPost) && !empty($rowsPost)) {
            $w1 = (float)$structure['w_collect1'];
            $w2 = (float)$structure['w_midterm'];
            $w3 = (float)$structure['w_collect2'];
            $w4 = (float)$structure['w_final'];

            $pdo->beginTransaction();
            try {
                $upsert = $pdo->prepare('
                    INSERT INTO grade_records (structure_id, student_id, s_collect1, s_midterm, s_collect2, s_final, total_score, grade_code, special_status, note, updated_at)
                    VALUES (:id, :st, :s1, :s2, :s3, :s4, :tot, :gr, :sp, :nt, :t)
                    ON CONFLICT(structure_id, student_id) DO UPDATE SET
                        s_collect1 = excluded.s_collect1,
                        s_midterm = excluded.s_midterm,
                        s_collect2 = excluded.s_collect2,
                        s_final = excluded.s_final,
                        total_score = excluded.total_score,
                        grade_code = excluded.grade_code,
                        special_status = excluded.special_status,
                        note = excluded.note,
                        updated_at = excluded.updated_at
                ');
                $cnt = 0;
                foreach ($rowsPost as $sid => $d) {
                    $s1  = max(0.0, min($w1, (float)($d['c1'] ?? 0)));
                    $s2  = max(0.0, min($w2, (float)($d['mid'] ?? 0)));
                    $s3  = max(0.0, min($w3, (float)($d['c2'] ?? 0)));
                    $s4  = max(0.0, min($w4, (float)($d['fin'] ?? 0)));
                    $sp  = trim((string)($d['sp'] ?? ''));
                    if (!in_array($sp, ['', 'ร', 'มส.'], true)) $sp = '';
                    $nt  = trim((string)($d['note'] ?? ''));
                    $tot = round($s1 + $s2 + $s3 + $s4, 2);
                    $gr  = compute_thai_grade($tot, $sp);

                    $upsert->execute([
                        ':id'  => $structId, ':st' => trim((string)$sid),
                        ':s1'  => $s1, ':s2' => $s2, ':s3' => $s3, ':s4' => $s4,
                        ':tot' => $tot, ':gr' => $gr, ':sp' => $sp, ':nt' => $nt, ':t' => $now,
                    ]);
                    $cnt++;
                }
                $pdo->commit();
                set_flash('success', "บันทึกคะแนนและตัดเกรดอัตโนมัติเรียบร้อยแล้วจำนวน {$cnt} คน");
            } catch (Throwable $ex) {
                $pdo->rollBack();
                set_flash('error', 'บันทึกคะแนนไม่สำเร็จ: ' . $ex->getMessage());
            }
        }
        redirect($backUrl);
    }
}

// โหลดห้องเรียน + รายชื่อนักเรียน + คะแนนเกรด + เวลาเรียน
$roomStmt = $pdo->prepare("SELECT DISTINCT room FROM students WHERE (:lvl = '' OR level = :lvl2) AND room != '' ORDER BY CAST(room AS INTEGER), room");
$roomStmt->execute([':lvl' => $classLevel, ':lvl2' => $classLevel]);
$rooms = $roomStmt->fetchAll(PDO::FETCH_COLUMN);

$sql = "SELECT student_id, student_name, level, room FROM students WHERE (:lvl = '' OR level = :lvl2)";
$params = [':lvl' => $classLevel, ':lvl2' => $classLevel];
if ($roomFilter !== '') { $sql .= ' AND room = :rm'; $params[':rm'] = $roomFilter; }
$sql .= ' ORDER BY CAST(room AS INTEGER), room, student_id ASC';
$stuStmt = $pdo->prepare($sql);
$stuStmt->execute($params);
$students = $stuStmt->fetchAll();

$recMap = [];
$rStmt = $pdo->prepare('SELECT * FROM grade_records WHERE structure_id = :id');
$rStmt->execute([':id' => $structId]);
foreach ($rStmt->fetchAll() as $rr) {
    $recMap[(string)$rr['student_id']] = $rr;
}

$attMap = [];
$aStmt = $pdo->prepare("
    SELECT student_id, COUNT(*) AS tot, SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) AS ok_cnt
    FROM attendance_records WHERE subject_code = :sc GROUP BY student_id
");
$aStmt->execute([':sc' => $subjectCode]);
foreach ($aStmt->fetchAll() as $ar) {
    $attMap[(string)$ar['student_id']] = $ar;
}

// โครงการสอบของวิชานี้สำหรับปุ่มดึงคะแนน OMR
$omrProjectsStmt = $pdo->prepare("
    SELECT ep.id, ep.project_name, ep.semester, ep.academic_year,
           COALESCE(ep.project_scope, 'central') AS project_scope,
           es.total_questions,
           (SELECT COUNT(*) FROM exam_results er WHERE er.portal_project_id = ep.id AND er.subject_code = es.subject_code) AS res_cnt
    FROM exam_subjects es
    INNER JOIN exam_projects ep ON ep.id = es.portal_project_id
    WHERE es.subject_code = :sc
    ORDER BY ep.academic_year DESC, ep.semester DESC, ep.id DESC
");
$omrProjectsStmt->execute([':sc' => $subjectCode]);
$omrProjects = $omrProjectsStmt->fetchAll();

// สรุปจำนวนชิ้นงานเก็บคะแนนย่อยแยกตามช่วง (สำหรับลิงก์ไปกรอกคะแนนเก็บรายชิ้นงาน)
$slotItemCounts = ['collect1' => 0, 'midterm' => 0, 'collect2' => 0, 'final' => 0];
$siStmt = $pdo->prepare('SELECT slot_key, COUNT(*) AS cnt FROM grade_items WHERE structure_id = :sid GROUP BY slot_key');
$siStmt->execute([':sid' => $structId]);
foreach ($siStmt->fetchAll() as $sir) {
    $sk = (string)$sir['slot_key'];
    if (isset($slotItemCounts[$sk])) {
        $slotItemCounts[$sk] = (int)$sir['cnt'];
    }
}
$assignBaseUrl = 'assignments.php?' . ($esId < 0 ? ('reg_id=' . abs($esId)) : ('es_id=' . $esId)) . ($roomFilter !== '' ? '&room=' . rawurlencode($roomFilter) : '');

// สรุปจำนวนแต่ละเกรด
$gradeDist = ['4' => 0, '3.5' => 0, '3' => 0, '2.5' => 0, '2' => 0, '1.5' => 0, '1' => 0, '0' => 0, 'ร' => 0, 'มส.' => 0];
foreach ($students as $st) {
    $rec = $recMap[(string)$st['student_id']] ?? null;
    if ($rec) {
        $gc = (string)$rec['grade_code'];
        if (isset($gradeDist[$gc])) $gradeDist[$gc]++;
    }
}

// ส่งออก Excel ปพ.5
if (isset($_GET['export']) && $_GET['export'] === 'xlsx') {
    $xlRows = [];
    $seq = 1;
    foreach ($students as $st) {
        $sid = (string)$st['student_id'];
        $rec = $recMap[$sid] ?? null;
        $s1  = $rec ? (float)$rec['s_collect1'] : 0.0;
        $s2  = $rec ? (float)$rec['s_midterm'] : 0.0;
        $s3  = $rec ? (float)$rec['s_collect2'] : 0.0;
        $s4  = $rec ? (float)$rec['s_final'] : 0.0;
        $tot = $rec ? (float)$rec['total_score'] : 0.0;
        $gr  = $rec ? (string)$rec['grade_code'] : '-';
        $xlRows[] = [
            (string)$seq++,
            $sid,
            (string)$st['student_name'],
            $st['level'] . ($st['room'] !== '' ? '/' . $st['room'] : ''),
            format_score_num($s1),
            format_score_num($s2),
            format_score_num($s3),
            format_score_num($s4),
            format_score_num($tot),
            $gr,
            $rec ? (string)$rec['note'] : '',
        ];
    }
    $safeCode = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $subjectCode);
    StSpreadsheet::downloadXlsx('gradebook_pp5_' . $safeCode . '_' . date('Ymd') . '.xlsx', [[
        'name'    => 'PP5_' . $subjectCode,
        'headers' => [
            'ที่', 'รหัสนักเรียน', 'ชื่อ - นามสกุล', 'ชั้น/ห้อง',
            $structure['label_c1'] . ' (' . format_score_num((float)$structure['w_collect1']) . ')',
            $structure['label_mid'] . ' (' . format_score_num((float)$structure['w_midterm']) . ')',
            $structure['label_c2'] . ' (' . format_score_num((float)$structure['w_collect2']) . ')',
            $structure['label_fin'] . ' (' . format_score_num((float)$structure['w_final']) . ')',
            'รวม (100)', 'ผลการเรียน (เกรด)', 'หมายเหตุ',
        ],
        'rows'    => $xlRows,
        'widths'  => [7, 14, 30, 10, 14, 14, 14, 14, 12, 14, 18],
    ]]);
}

render_teacher_layout_start('เก็บคะแนน กรอกคะแนน & ตัดเกรดอัตโนมัติ (ปพ.5)', 'gradebook', $activeSubject);
?>

<!-- แถบเลือกรายวิชา ห้องเรียน และปุ่มพิมพ์ ปพ.5 / Export -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
        <form method="get" action="gradebook.php" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <select name="es_id" class="form-control" style="width:auto; min-width:250px;" onchange="this.form.submit()">
                <?php foreach ($assigned as $a): ?>
                    <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === $esId ? 'selected' : '' ?>>
                        <?= e($a['subject_code']) ?> <?= e($a['subject_name']) ?> (<?= e($a['class_level']) ?> — <?= e($a['semester']) ?>/<?= e($a['academic_year']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="room" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="">ทุกห้อง</option>
                <?php foreach ($rooms as $rm): ?>
                    <option value="<?= e($rm) ?>" <?= $roomFilter === $rm ? 'selected' : '' ?>>ห้อง <?= e($rm) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <span class="badge <?= (int)$structure['is_published'] === 1 ? 'badge-published' : 'badge-draft' ?>">
                <?= (int)$structure['is_published'] === 1 ? 'วิชาการอนุมัติประกาศเกรดแล้ว' : 'รอฝ่ายวิชาการอนุมัติประกาศเกรด' ?>
            </span>
            <a href="gradebook_print.php?es_id=<?= $esId ?>&room=<?= rawurlencode($roomFilter) ?>" target="_blank" class="btn btn-primary btn-sm">
                <?= svg_icon('print', 14) ?> พิมพ์ ปพ.5 ทางการ (A4)
            </a>
            <a href="gradebook.php?es_id=<?= $esId ?>&room=<?= rawurlencode($roomFilter) ?>&export=xlsx" class="btn btn-success btn-sm">
                <?= svg_icon('excel', 14) ?> ส่งออก Excel
            </a>
        </div>
    </div>
</div>

<!-- 2 กล่องบน: ตั้งค่าสัดส่วนคะแนน (รวม 100) + ดึงคะแนนสอบ OMR อัตโนมัติ -->
<div class="form-grid-2" style="margin-bottom:18px; align-items:start;">
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('settings', 17) ?> 1. โครงสร้างสัดส่วนคะแนน (ต้องรวมกัน = 100 คะแนน)</h2>
        </div>
        <div class="card-body">
            <form method="post" action="gradebook.php?es_id=<?= $esId ?>&room=<?= rawurlencode($roomFilter) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_structure">

                <div style="display:grid; grid-template-columns: repeat(4, 1fr); gap:8px; margin-bottom:10px;">
                    <div>
                        <input type="text" name="label_c1" class="form-control" style="font-size:12px; padding:5px 7px; margin-bottom:4px;" value="<?= e($structure['label_c1']) ?>">
                        <input type="number" name="w_collect1" class="form-control" step="0.5" min="0" max="100" value="<?= e(format_score_num((float)$structure['w_collect1'])) ?>">
                    </div>
                    <div>
                        <input type="text" name="label_mid" class="form-control" style="font-size:12px; padding:5px 7px; margin-bottom:4px;" value="<?= e($structure['label_mid']) ?>">
                        <input type="number" name="w_midterm" class="form-control" step="0.5" min="0" max="100" value="<?= e(format_score_num((float)$structure['w_midterm'])) ?>">
                    </div>
                    <div>
                        <input type="text" name="label_c2" class="form-control" style="font-size:12px; padding:5px 7px; margin-bottom:4px;" value="<?= e($structure['label_c2']) ?>">
                        <input type="number" name="w_collect2" class="form-control" step="0.5" min="0" max="100" value="<?= e(format_score_num((float)$structure['w_collect2'])) ?>">
                    </div>
                    <div>
                        <input type="text" name="label_fin" class="form-control" style="font-size:12px; padding:5px 7px; margin-bottom:4px;" value="<?= e($structure['label_fin']) ?>">
                        <input type="number" name="w_final" class="form-control" step="0.5" min="0" max="100" value="<?= e(format_score_num((float)$structure['w_final'])) ?>">
                    </div>
                </div>
                <div style="display:flex; gap:10px; align-items:center;">
                    <label class="form-label" style="margin:0; white-space:nowrap;">หน่วยกิต:</label>
                    <input type="number" name="credits" class="form-control" style="width:90px;" step="0.5" min="0.5" max="10" value="<?= e((string)$structure['credits']) ?>">
                    <button type="submit" class="btn btn-primary btn-sm" style="flex:1;"><?= svg_icon('save', 14) ?> บันทึกโครงสร้างคะแนน</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('download', 17) ?> 2. ดึงคะแนนสอบ OMR เข้าตารางตัดเกรด (1 คลิก)</h2>
        </div>
        <div class="card-body">
            <form method="post" action="gradebook.php?es_id=<?= $esId ?>&room=<?= rawurlencode($roomFilter) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="pull_omr">
                <div class="form-grid-2" style="margin-bottom:10px;">
                    <div class="form-group" style="margin:0;">
                        <label class="form-label">เลือกโครงการสอบที่ตรวจ OMR แล้ว</label>
                        <select name="omr_project_id" class="form-control">
                            <?php if (empty($omrProjects)): ?>
                                <option value="0">-- ไม่พบโครงการสอบของวิชานี้ --</option>
                            <?php else: ?>
                                <?php foreach ($omrProjects as $op): ?>
                                    <option value="<?= (int)$op['id'] ?>">
                                        [<?= ((string)($op['project_scope'] ?? 'central') === 'quiz') ? 'สอบย่อย' : 'สอบกลาง' ?>] <?= e($op['project_name']) ?> (<?= e($op['semester']) ?>/<?= e($op['academic_year']) ?> · <?= (int)$op['res_cnt'] ?> คน)
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label class="form-label">นำเข้าสู่ช่องคะแนน</label>
                        <select name="target_slot" class="form-control">
                            <option value="s_midterm"><?= e($structure['label_mid']) ?> (เต็ม <?= format_score_num((float)$structure['w_midterm']) ?>)</option>
                            <option value="s_final"><?= e($structure['label_fin']) ?> (เต็ม <?= format_score_num((float)$structure['w_final']) ?>)</option>
                            <option value="s_collect1"><?= e($structure['label_c1']) ?> (เต็ม <?= format_score_num((float)$structure['w_collect1']) ?>)</option>
                            <option value="s_collect2"><?= e($structure['label_c2']) ?> (เต็ม <?= format_score_num((float)$structure['w_collect2']) ?>)</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-accent btn-block btn-sm" <?= empty($omrProjects) ? 'disabled' : '' ?>>
                    <?= svg_icon('download', 15) ?> ดึงคะแนน OMR ปรับสัดส่วนและคำนวณเกรดอัตโนมัติ
                </button>
            </form>
        </div>
    </div>
</div>

<!-- แถบสรุปจำนวนนักเรียนแต่ละระดับเกรด 8 ระดับ สพฐ. -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-body" style="padding:10px 16px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; font-size:13px;">
        <strong style="color:var(--primary);"><?= svg_icon('grade', 16) ?> สรุปผลการเรียน (8 ระดับ สพฐ.):</strong>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <?php foreach ($gradeDist as $gKey => $gCnt): ?>
                <span class="badge <?= thai_grade_badge_class($gKey) ?>">เกรด <?= e($gKey) ?>: <?= $gCnt ?></span>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- ตารางกรอกคะแนนและตัดเกรดอัตโนมัติแบบเรียลไทม์ -->
<div class="card">
        <div class="card-header">
            <h2><?= svg_icon('grade', 18) ?> ตารางกรอกคะแนนเก็บ-สอบ และตัดเกรดอัตโนมัติ (<?= count($students) ?> คน)</h2>
            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <a href="<?= e($assignBaseUrl) ?>&slot=collect1" class="btn btn-warning btn-sm">
                    <?= svg_icon('edit', 14) ?> กรอกคะแนนเก็บรายชิ้นงาน (เฉลี่ยลงโครงสร้างอัตโนมัติ)
                </a>
            </div>
        </div>

    <form method="post" action="gradebook.php?es_id=<?= $esId ?>&room=<?= rawurlencode($roomFilter) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_grades">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width:44px;">ที่</th>
                        <th style="width:98px;">รหัส</th>
                        <th>ชื่อ - นามสกุล</th>
                        <th class="text-center" style="width:68px;">ห้อง</th>
                        <th class="text-center" style="width:98px;">
                            <?= e($structure['label_c1']) ?><br>
                            <span style="font-size:11px;">(<?= format_score_num((float)$structure['w_collect1']) ?>)</span>
                            <div><a href="<?= e($assignBaseUrl) ?>&slot=collect1" style="font-size:10.5px; color:var(--secondary); text-decoration:underline;"><?= $slotItemCounts['collect1'] > 0 ? $slotItemCounts['collect1'] . ' ชิ้นงาน' : '+ ชิ้นงาน' ?></a></div>
                        </th>
                        <th class="text-center" style="width:98px;">
                            <?= e($structure['label_mid']) ?><br>
                            <span style="font-size:11px;">(<?= format_score_num((float)$structure['w_midterm']) ?>)</span>
                            <div><a href="<?= e($assignBaseUrl) ?>&slot=midterm" style="font-size:10.5px; color:var(--secondary); text-decoration:underline;"><?= $slotItemCounts['midterm'] > 0 ? $slotItemCounts['midterm'] . ' ชิ้นงาน' : '+ ชิ้นงาน' ?></a></div>
                        </th>
                        <th class="text-center" style="width:98px;">
                            <?= e($structure['label_c2']) ?><br>
                            <span style="font-size:11px;">(<?= format_score_num((float)$structure['w_collect2']) ?>)</span>
                            <div><a href="<?= e($assignBaseUrl) ?>&slot=collect2" style="font-size:10.5px; color:var(--secondary); text-decoration:underline;"><?= $slotItemCounts['collect2'] > 0 ? $slotItemCounts['collect2'] . ' ชิ้นงาน' : '+ ชิ้นงาน' ?></a></div>
                        </th>
                        <th class="text-center" style="width:98px;">
                            <?= e($structure['label_fin']) ?><br>
                            <span style="font-size:11px;">(<?= format_score_num((float)$structure['w_final']) ?>)</span>
                            <div><a href="<?= e($assignBaseUrl) ?>&slot=final" style="font-size:10.5px; color:var(--secondary); text-decoration:underline;"><?= $slotItemCounts['final'] > 0 ? $slotItemCounts['final'] . ' ชิ้นงาน' : '+ ชิ้นงาน' ?></a></div>
                        </th>
                        <th class="text-center" style="width:76px;">รวม<br><span style="font-size:11px;">(100)</span></th>
                        <th class="text-center" style="width:74px;">เกรด</th>
                        <th class="text-center" style="width:86px;">สถานะพิเศษ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr><td colspan="11" class="text-center" style="padding:28px; color:var(--text-muted);">ยังไม่มีรายชื่อนักเรียนในระดับชั้นนี้</td></tr>
                    <?php else: ?>
                        <?php foreach ($students as $i => $st): ?>
                            <?php
                            $sid = (string)$st['student_id'];
                            $rec = $recMap[$sid] ?? null;
                            $s1  = $rec ? (float)$rec['s_collect1'] : 0.0;
                            $s2  = $rec ? (float)$rec['s_midterm'] : 0.0;
                            $s3  = $rec ? (float)$rec['s_collect2'] : 0.0;
                            $s4  = $rec ? (float)$rec['s_final'] : 0.0;
                            $tot = $rec ? (float)$rec['total_score'] : 0.0;
                            $sp  = $rec ? (string)$rec['special_status'] : '';
                            $gr  = $rec ? (string)$rec['grade_code'] : compute_thai_grade($tot, $sp);

                            $attRow = $attMap[$sid] ?? null;
                            $attPct = ($attRow && (int)$attRow['tot'] > 0) ? round(((int)$attRow['ok_cnt'] / (int)$attRow['tot']) * 100, 1) : null;
                            ?>
                            <tr class="gb-row">
                                <td class="text-center"><?= $i + 1 ?></td>
                                <td><strong><?= e($sid) ?></strong></td>
                                <td>
                                    <?= e($st['student_name']) ?>
                                    <?php if ($attPct !== null): ?>
                                        <span class="badge <?= $attPct < 80 ? 'badge-improve' : 'badge-draft' ?>" style="font-size:10.5px; margin-left:4px;">
                                            เวลา <?= $attPct ?>%<?= $attPct < 80 ? ' (เสี่ยง มส.)' : '' ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?= e($st['level']) ?><?= $st['room'] !== '' ? '/' . e($st['room']) : '' ?></td>
                                <td class="text-center">
                                    <input type="number" name="g[<?= e($sid) ?>][c1]" class="form-control gb-inp" style="padding:4px 6px; text-align:center;" step="any" min="0" max="<?= (float)$structure['w_collect1'] ?>" value="<?= e(format_score_num($s1)) ?>">
                                </td>
                                <td class="text-center">
                                    <input type="number" name="g[<?= e($sid) ?>][mid]" class="form-control gb-inp" style="padding:4px 6px; text-align:center;" step="any" min="0" max="<?= (float)$structure['w_midterm'] ?>" value="<?= e(format_score_num($s2)) ?>">
                                </td>
                                <td class="text-center">
                                    <input type="number" name="g[<?= e($sid) ?>][c2]" class="form-control gb-inp" style="padding:4px 6px; text-align:center;" step="any" min="0" max="<?= (float)$structure['w_collect2'] ?>" value="<?= e(format_score_num($s3)) ?>">
                                </td>
                                <td class="text-center">
                                    <input type="number" name="g[<?= e($sid) ?>][fin]" class="form-control gb-inp" style="padding:4px 6px; text-align:center;" step="any" min="0" max="<?= (float)$structure['w_final'] ?>" value="<?= e(format_score_num($s4)) ?>">
                                </td>
                                <td class="text-center"><strong class="gb-tot" style="font-size:15px; color:var(--primary);"><?= format_score_num($tot) ?></strong></td>
                                <td class="text-center"><span class="badge gb-grade <?= thai_grade_badge_class($gr) ?>" style="font-size:13.5px;"><?= e($gr) ?></span></td>
                                <td class="text-center">
                                    <select name="g[<?= e($sid) ?>][sp]" class="form-control gb-sp" style="padding:4px 6px; font-size:12.5px;">
                                        <option value="" <?= $sp === '' ? 'selected' : '' ?>>ปกติ</option>
                                        <option value="ร" <?= $sp === 'ร' ? 'selected' : '' ?>>ร</option>
                                        <option value="มส." <?= $sp === 'มส.' ? 'selected' : '' ?>>มส.</option>
                                    </select>
                                    <input type="hidden" name="g[<?= e($sid) ?>][note]" value="<?= e($rec ? (string)$rec['note'] : '') ?>">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if (!empty($students)): ?>
            <div class="card-body" style="border-top:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                <span style="font-size:13px; color:var(--text-muted);">เกณฑ์ตัดเกรด สพฐ.: 80+=4 · 75+=3.5 · 70+=3 · 65+=2.5 · 60+=2 · 55+=1.5 · 50+=1 · &lt;50=0</span>
                <button type="submit" class="btn btn-success btn-lg">
                    <?= svg_icon('save', 17) ?> บันทึกคะแนนและตัดเกรดทั้งหมด (<?= count($students) ?> คน)
                </button>
            </div>
        <?php endif; ?>
    </form>
</div>

<script>
(function () {
    function calcGrade(tot, sp) {
        if (sp === 'ร' || sp === 'มส.') return sp;
        if (tot >= 80) return '4';
        if (tot >= 75) return '3.5';
        if (tot >= 70) return '3';
        if (tot >= 65) return '2.5';
        if (tot >= 60) return '2';
        if (tot >= 55) return '1.5';
        if (tot >= 50) return '1';
        return '0';
    }
    function gradeBadgeClass(g) {
        if (g === '4' || g === '3.5') return 'badge-excellent';
        if (g === '3' || g === '2.5') return 'badge-good';
        if (g === '2' || g === '1.5') return 'badge-fair';
        if (g === '1') return 'badge-pass';
        return 'badge-improve';
    }
    document.querySelectorAll('.gb-row').forEach(function (row) {
        function recalc() {
            var sum = 0;
            row.querySelectorAll('.gb-inp').forEach(function (inp) {
                var v = parseFloat(inp.value);
                if (!isNaN(v) && v > 0) sum += v;
            });
            sum = Math.round(sum * 100) / 100;
            var sp = row.querySelector('.gb-sp').value;
            var gr = calcGrade(sum, sp);
            row.querySelector('.gb-tot').textContent = sum;
            var b = row.querySelector('.gb-grade');
            b.textContent = gr;
            b.className = 'badge gb-grade ' + gradeBadgeClass(gr);
        }
        row.querySelectorAll('.gb-inp, .gb-sp').forEach(function (el) {
            el.addEventListener('input', recalc);
            el.addEventListener('change', recalc);
        });
    });
})();
</script>

<?php render_teacher_layout_end(); ?>

