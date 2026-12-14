<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/spreadsheet.php';

$teacher  = require_teacher('../');
$pdo      = db();
$tCode    = (string)$teacher['teacher_code'];
$assigned = get_teacher_teaching_courses($tCode);

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$regId         = isset($_GET['reg_id']) ? (int)$_GET['reg_id'] : 0;
$activeSubject = resolve_teacher_teaching_course($esId, $regId, $teacher);

if (!$activeSubject) {
    set_flash('warning', 'ยังไม่มีรายวิชาที่รับผิดชอบสอน กรุณาแจ้งฝ่ายวิชาการลงทะเบียนรายวิชาประจำห้องก่อน หรือเปิดชุดข้อสอบในเมนูออกข้อสอบ');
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

$allowedSlots = ['collect1', 'midterm', 'collect2', 'final'];
$activeSlot   = trim((string)($_GET['slot'] ?? 'collect1'));
if (!in_array($activeSlot, $allowedSlots, true)) {
    $activeSlot = 'collect1';
}

// โหลดหรือสร้าง grade_structures ของรายวิชานี้โดยอัตโนมัติ (ใช้โครงสร้างน้ำหนักเดียวกันกับ ปพ.5)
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
        ':lv' => $classLevel, ':tc' => $tCode, ':tn' => (string)$teacher['full_name'],
        ':cr' => $initCredits, ':t' => $now,
    ]);
    $stStmt->execute([':s' => $semester, ':y' => $acadYear, ':sc' => $subjectCode, ':lv' => $classLevel]);
    $structure = $stStmt->fetch();
}
$structId = (int)$structure['id'];

$slotMeta = [
    'collect1' => ['label' => (string)$structure['label_c1'],  'weight' => (float)$structure['w_collect1'], 'rec_col' => 's_collect1'],
    'midterm'  => ['label' => (string)$structure['label_mid'], 'weight' => (float)$structure['w_midterm'],  'rec_col' => 's_midterm'],
    'collect2' => ['label' => (string)$structure['label_c2'],  'weight' => (float)$structure['w_collect2'], 'rec_col' => 's_collect2'],
    'final'    => ['label' => (string)$structure['label_fin'], 'weight' => (float)$structure['w_final'],    'rec_col' => 's_final'],
];

$baseQuery = ($esId < 0 ? ('reg_id=' . abs($esId)) : ('es_id=' . $esId))
    . '&slot=' . rawurlencode($activeSlot)
    . ($roomFilter !== '' ? '&room=' . rawurlencode($roomFilter) : '');

// ===================== จัดการ POST =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $backUrl = 'assignments.php?' . $baseQuery;
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect($backUrl);
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'add_item') {
            $title    = trim((string)($_POST['item_title'] ?? ''));
            $maxScore = (float)($_POST['max_score'] ?? 10);
            $showStu  = !empty($_POST['show_to_student']) ? 1 : 0;

            if ($title === '' || $maxScore <= 0) {
                set_flash('error', 'กรุณากรอกชื่อชิ้นงาน/ช่องเก็บคะแนน และคะแนนเต็มดิบที่มากกว่า 0');
                redirect($backUrl);
            }

            $ordStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM grade_items WHERE structure_id = :sid AND slot_key = :sk');
            $ordStmt->execute([':sid' => $structId, ':sk' => $activeSlot]);
            $nextOrd = (int)$ordStmt->fetchColumn();

            $pdo->prepare('
                INSERT INTO grade_items (structure_id, slot_key, title, max_score, source_project_id, show_to_student, sort_order, created_at)
                VALUES (:sid, :sk, :t, :mx, 0, :show, :ord, :dt)
            ')->execute([
                ':sid'  => $structId,
                ':sk'   => $activeSlot,
                ':t'    => $title,
                ':mx'   => $maxScore,
                ':show' => $showStu,
                ':ord'  => $nextOrd,
                ':dt'   => $now,
            ]);

            sync_grade_items_to_records($structId, $activeSlot);
            set_flash('success', "เพิ่มช่องคะแนน \"{$title}\" (เต็มดิบ " . format_score_num($maxScore) . " คะแนน) ในช่วง{$slotMeta[$activeSlot]['label']} เรียบร้อยแล้ว");
            redirect($backUrl);
        } elseif ($action === 'update_item') {
            $itemId   = (int)($_POST['item_id'] ?? 0);
            $title    = trim((string)($_POST['item_title'] ?? ''));
            $maxScore = (float)($_POST['max_score'] ?? 10);
            $showStu  = !empty($_POST['show_to_student']) ? 1 : 0;

            if ($itemId > 0 && $title !== '' && $maxScore > 0) {
                $pdo->prepare('UPDATE grade_items SET title = :t, max_score = :mx, show_to_student = :show WHERE id = :id AND structure_id = :sid')
                    ->execute([':t' => $title, ':mx' => $maxScore, ':show' => $showStu, ':id' => $itemId, ':sid' => $structId]);
                sync_grade_items_to_records($structId, $activeSlot);
                set_flash('success', "อัปเดตช่องคะแนน \"{$title}\" และคำนวณเฉลี่ยลงโครงสร้าง ปพ.5 ใหม่เรียบร้อยแล้ว");
            }
            redirect($backUrl);
        } elseif ($action === 'delete_item') {
            $itemId = (int)($_POST['item_id'] ?? 0);
            if ($itemId > 0) {
                $pdo->prepare('DELETE FROM grade_items WHERE id = :id AND structure_id = :sid')
                    ->execute([':id' => $itemId, ':sid' => $structId]);
                sync_grade_items_to_records($structId, $activeSlot);
                set_flash('success', 'ลบช่องเก็บคะแนนและปรับคะแนนเฉลี่ยใหม่เรียบร้อยแล้ว');
            }
            redirect($backUrl);
        } elseif ($action === 'pull_omr_as_item') {
            $srcProjId = (int)($_POST['omr_project_id'] ?? 0);
            if ($srcProjId <= 0) {
                set_flash('error', 'กรุณาเลือกชุดข้อสอบย่อย/สอบกลางที่ต้องการดึงคะแนน OMR');
                redirect($backUrl);
            }

            $pStmt = $pdo->prepare('
                SELECT ep.id, ep.project_name, es.total_questions
                FROM exam_projects ep
                INNER JOIN exam_subjects es ON es.portal_project_id = ep.id AND es.subject_code = :sc
                WHERE ep.id = :pid
                LIMIT 1
            ');
            $pStmt->execute([':pid' => $srcProjId, ':sc' => $subjectCode]);
            $srcProj = $pStmt->fetch();
            if (!$srcProj) {
                set_flash('error', 'ไม่พบชุดข้อสอบที่เลือกสำหรับรายวิชานี้');
                redirect($backUrl);
            }

            $rawMax = max(1.0, (float)($srcProj['total_questions'] ?: 10));
            $itemTitle = (string)$srcProj['project_name'];

            // ตรวจว่าเคยสร้างช่องจากชุดสอบนี้ในช่วงนี้ไว้แล้วหรือยัง
            $chkStmt = $pdo->prepare('SELECT id FROM grade_items WHERE structure_id = :sid AND slot_key = :sk AND source_project_id = :pid LIMIT 1');
            $chkStmt->execute([':sid' => $structId, ':sk' => $activeSlot, ':pid' => $srcProjId]);
            $itemId = (int)$chkStmt->fetchColumn();

            if ($itemId <= 0) {
                $ordStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM grade_items WHERE structure_id = :sid AND slot_key = :sk');
                $ordStmt->execute([':sid' => $structId, ':sk' => $activeSlot]);
                $nextOrd = (int)$ordStmt->fetchColumn();

                $pdo->prepare('
                    INSERT INTO grade_items (structure_id, slot_key, title, max_score, source_project_id, show_to_student, sort_order, created_at)
                    VALUES (:sid, :sk, :t, :mx, :pid, 1, :ord, :dt)
                ')->execute([
                    ':sid' => $structId, ':sk' => $activeSlot, ':t' => $itemTitle,
                    ':mx' => $rawMax, ':pid' => $srcProjId, ':ord' => $nextOrd, ':dt' => $now,
                ]);
                $itemId = (int)$pdo->lastInsertId();
            } else {
                $pdo->prepare('UPDATE grade_items SET title = :t, max_score = :mx WHERE id = :id')
                    ->execute([':t' => $itemTitle, ':mx' => $rawMax, ':id' => $itemId]);
            }

            $resStmt = $pdo->prepare('SELECT student_id, score FROM exam_results WHERE portal_project_id = :pid AND subject_code = :sc');
            $resStmt->execute([':pid' => $srcProjId, ':sc' => $subjectCode]);
            $resRows = $resStmt->fetchAll();

            $upSc = $pdo->prepare('
                INSERT INTO grade_item_scores (item_id, student_id, raw_score, note, updated_at)
                VALUES (:iid, :stu, :sc, \'\', :t)
                ON CONFLICT(item_id, student_id) DO UPDATE SET raw_score = excluded.raw_score, updated_at = excluded.updated_at
            ');
            $pdo->beginTransaction();
            foreach ($resRows as $rr) {
                $upSc->execute([
                    ':iid' => $itemId,
                    ':stu' => (string)$rr['student_id'],
                    ':sc'  => max(0.0, min($rawMax, (float)$rr['score'])),
                    ':t'   => $now,
                ]);
            }
            $pdo->commit();

            sync_grade_items_to_records($structId, $activeSlot);
            set_flash('success', "ดึงคะแนนจาก \"{$itemTitle}\" (" . count($resRows) . " คน · เต็มดิบ " . format_score_num($rawMax) . ") เข้าช่องเก็บคะแนนและคำนวณเฉลี่ยตามโครงสร้าง ปพ.5 เรียบร้อยแล้ว");
            redirect($backUrl);
        } elseif ($action === 'save_item_scores') {
            $posted = $_POST['sc'] ?? [];
            $iStmt = $pdo->prepare('SELECT id, max_score FROM grade_items WHERE structure_id = :sid AND slot_key = :sk');
            $iStmt->execute([':sid' => $structId, ':sk' => $activeSlot]);
            $itemMaxMap = [];
            foreach ($iStmt->fetchAll() as $ir) {
                $itemMaxMap[(int)$ir['id']] = (float)$ir['max_score'];
            }

            if (empty($itemMaxMap)) {
                set_flash('warning', 'กรุณาเพิ่มช่องเก็บคะแนนอย่างน้อย 1 ชิ้นงานก่อนบันทึกคะแนน');
                redirect($backUrl);
            }

            $upSc = $pdo->prepare('
                INSERT INTO grade_item_scores (item_id, student_id, raw_score, note, updated_at)
                VALUES (:iid, :stu, :sc, \'\', :t)
                ON CONFLICT(item_id, student_id) DO UPDATE SET raw_score = excluded.raw_score, updated_at = excluded.updated_at
            ');
            $delSc = $pdo->prepare('DELETE FROM grade_item_scores WHERE item_id = :iid AND student_id = :stu');

            $pdo->beginTransaction();
            if (is_array($posted)) {
                foreach ($posted as $stuId => $itemsArr) {
                    if (!is_array($itemsArr)) continue;
                    $sidClean = trim((string)$stuId);
                    if ($sidClean === '') continue;
                    foreach ($itemsArr as $iidRaw => $valRaw) {
                        $iid = (int)$iidRaw;
                        if (!isset($itemMaxMap[$iid])) continue;
                        $valStr = trim((string)$valRaw);
                        if ($valStr === '') {
                            $delSc->execute([':iid' => $iid, ':stu' => $sidClean]);
                        } else {
                            $num = max(0.0, min($itemMaxMap[$iid], (float)$valStr));
                            $upSc->execute([':iid' => $iid, ':stu' => $sidClean, ':sc' => $num, ':t' => $now]);
                        }
                    }
                }
            }
            $pdo->commit();

            $syncRes = sync_grade_items_to_records($structId, $activeSlot);
            set_flash(
                'success',
                "บันทึกคะแนนเก็บรายชิ้นงานช่วง{$slotMeta[$activeSlot]['label']} และคำนวณเฉลี่ยปรับสเกลลงโครงสร้าง ปพ.5 (เต็ม " . format_score_num($slotMeta[$activeSlot]['weight']) . " คะแนน) สำเร็จแล้ว {$syncRes['students_updated']} คน"
            );
            redirect($backUrl);
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', 'เกิดข้อผิดพลาด: ' . $ex->getMessage());
        redirect($backUrl);
    }
}

// ===================== โหลดข้อมูลสำหรับแสดงผล =====================
// สรุปจำนวนชิ้นงานและคะแนนเต็มดิบของทั้ง 4 ช่วง
$slotStats = [];
foreach ($allowedSlots as $sk) {
    $slotStats[$sk] = ['count' => 0, 'raw_max' => 0.0];
}
$allItemsStmt = $pdo->prepare('SELECT * FROM grade_items WHERE structure_id = :sid ORDER BY slot_key ASC, sort_order ASC, id ASC');
$allItemsStmt->execute([':sid' => $structId]);
$slotItems = [];
foreach ($allItemsStmt->fetchAll() as $it) {
    $sk = (string)$it['slot_key'];
    if (isset($slotStats[$sk])) {
        $slotStats[$sk]['count']++;
        $slotStats[$sk]['raw_max'] += (float)$it['max_score'];
    }
    if ($sk === $activeSlot) {
        $slotItems[] = $it;
    }
}

$curRawMax = (float)$slotStats[$activeSlot]['raw_max'];
$curWeight = (float)$slotMeta[$activeSlot]['weight'];

// ห้องเรียนและรายชื่อนักเรียน
$roomStmt = $pdo->prepare("SELECT DISTINCT room FROM students WHERE (:lvl = '' OR level = :lvl2) AND room != '' ORDER BY CAST(room AS INTEGER), room");
$roomStmt->execute([':lvl' => $classLevel, ':lvl2' => $classLevel]);
$rooms = $roomStmt->fetchAll(PDO::FETCH_COLUMN);

$stuSql = "SELECT student_id, student_name, level, room FROM students WHERE (:lvl = '' OR level = :lvl2)";
$stuParams = [':lvl' => $classLevel, ':lvl2' => $classLevel];
if ($roomFilter !== '') {
    $stuSql .= ' AND room = :rm';
    $stuParams[':rm'] = $roomFilter;
}
$stuSql .= ' ORDER BY CAST(room AS INTEGER), room, student_id ASC';
$stuStmt = $pdo->prepare($stuSql);
$stuStmt->execute($stuParams);
$students = $stuStmt->fetchAll();

// คะแนนดิบของแต่ละชิ้นงานในช่วงที่เลือก
$itemScoreMap = []; // $itemScoreMap[$sid][$itemId] = float
if (!empty($slotItems)) {
    $ids = array_map(fn($r) => (int)$r['id'], $slotItems);
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $scStmt = $pdo->prepare("SELECT item_id, student_id, raw_score FROM grade_item_scores WHERE item_id IN ({$ph})");
    $scStmt->execute($ids);
    foreach ($scStmt->fetchAll() as $sr) {
        if ($sr['raw_score'] !== null && $sr['raw_score'] !== '') {
            $itemScoreMap[(string)$sr['student_id']][(int)$sr['item_id']] = (float)$sr['raw_score'];
        }
    }
}

// คะแนน ปพ.5 ปัจจุบันเพื่อแสดงผลรวม 4 ช่วงและเกรดสด
$gradeRecMap = [];
$grStmt = $pdo->prepare('SELECT * FROM grade_records WHERE structure_id = :sid');
$grStmt->execute([':sid' => $structId]);
foreach ($grStmt->fetchAll() as $gr) {
    $gradeRecMap[(string)$gr['student_id']] = $gr;
}

// รายการชุดสอบย่อย / สอบกลาง สำหรับดึงคะแนน OMR เข้าเป็นช่องเก็บคะแนน
$omrStmt = $pdo->prepare("
    SELECT ep.id, ep.project_name, ep.semester, ep.academic_year,
           COALESCE(ep.project_scope, 'central') AS project_scope,
           es.total_questions,
           (SELECT COUNT(*) FROM exam_results er WHERE er.portal_project_id = ep.id AND er.subject_code = es.subject_code) AS res_cnt
    FROM exam_subjects es
    INNER JOIN exam_projects ep ON ep.id = es.portal_project_id
    WHERE es.subject_code = :sc
    ORDER BY ep.academic_year DESC, ep.semester DESC, ep.id DESC
");
$omrStmt->execute([':sc' => $subjectCode]);
$omrExams = $omrStmt->fetchAll();

// ส่งออก Excel คะแนนเก็บรายชิ้นงาน (.xlsx)
if (isset($_GET['export']) && $_GET['export'] === 'xlsx') {
    $headers = ['ที่', 'รหัสนักเรียน', 'ชื่อ - นามสกุล', 'ชั้น/ห้อง'];
    $widths  = [7, 15, 28, 10];
    foreach ($slotItems as $it) {
        $headers[] = $it['title'] . ' (' . format_score_num((float)$it['max_score']) . ')';
        $widths[]  = 16;
    }
    $headers[] = 'รวมดิบ (' . format_score_num($curRawMax) . ')';
    $headers[] = 'เฉลี่ยโครงสร้าง (' . format_score_num($curWeight) . ')';
    $widths[]  = 15;
    $widths[]  = 18;

    $xlRows = [];
    foreach ($students as $idx => $st) {
        $sid = (string)$st['student_id'];
        $row = [(string)($idx + 1), $sid, (string)$st['student_name'], $st['level'] . ($st['room'] !== '' ? '/' . $st['room'] : '')];
        $sumRaw = 0.0;
        foreach ($slotItems as $it) {
            $iid = (int)$it['id'];
            if (isset($itemScoreMap[$sid][$iid])) {
                $v = $itemScoreMap[$sid][$iid];
                $sumRaw += $v;
                $row[] = format_score_num($v);
            } else {
                $row[] = '';
            }
        }
        $scaled = ($curRawMax > 0 && $curWeight > 0) ? round(min($curWeight, ($sumRaw / $curRawMax) * $curWeight), 2) : 0.0;
        $row[] = format_score_num($sumRaw);
        $row[] = format_score_num($scaled);
        $xlRows[] = $row;
    }
    $safeCode = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $subjectCode);
    StSpreadsheet::downloadXlsx("scorebook_{$safeCode}_{$activeSlot}_" . date('Ymd') . '.xlsx', [[
        'name'    => $slotMeta[$activeSlot]['label'],
        'headers' => $headers,
        'rows'    => $xlRows,
        'widths'  => $widths,
    ]]);
}

render_teacher_layout_start('เก็บคะแนนรายชิ้นงาน & เฉลี่ยตามโครงสร้าง ปพ.5', 'assignments', $activeSubject);
?>

<!-- แถบเลือกรายวิชาและห้องเรียน -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <form method="get" action="assignments.php" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <input type="hidden" name="slot" value="<?= e($activeSlot) ?>">
            <label class="form-label" style="margin:0;">รายวิชา:</label>
            <select name="es_id" class="form-control" style="width:auto; min-width:260px;" onchange="this.form.submit()">
                <?php foreach ($assigned as $a): ?>
                    <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === $esId ? 'selected' : '' ?>>
                        <?= e($a['subject_code']) ?> <?= e($a['subject_name']) ?> (<?= e($a['class_level']) ?> — <?= e($a['semester']) ?>/<?= e($a['academic_year']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="room" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="">ทุกห้อง (<?= e($classLevel) ?>)</option>
                <?php foreach ($rooms as $rm): ?>
                    <option value="<?= e($rm) ?>" <?= $roomFilter === (string)$rm ? 'selected' : '' ?>>ห้อง <?= e($classLevel . '/' . $rm) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="assignments.php?<?= e($baseQuery) ?>&export=xlsx" class="btn btn-secondary btn-sm">
                <?= svg_icon('excel', 14) ?> ส่งออก Excel
            </a>
            <a href="gradebook.php?<?= $esId < 0 ? ('reg_id=' . abs($esId)) : ('es_id=' . $esId) ?><?= $roomFilter !== '' ? '&room=' . rawurlencode($roomFilter) : '' ?>" class="btn btn-primary btn-sm">
                <?= svg_icon('grade', 14) ?> ไปสมุดเกรดรวม ปพ.5
            </a>
        </div>
    </div>
</div>

<!-- แถบเลือก 4 ช่วงคะแนนตามโครงสร้าง ปพ.5 -->
<div class="stats-grid" style="margin-bottom:18px;">
    <?php foreach ($allowedSlots as $sk): ?>
        <?php
        $sm      = $slotMeta[$sk];
        $st      = $slotStats[$sk];
        $isAct   = ($sk === $activeSlot);
        $tabLink = 'assignments.php?' . ($esId < 0 ? ('reg_id=' . abs($esId)) : ('es_id=' . $esId)) . '&slot=' . $sk . ($roomFilter !== '' ? '&room=' . rawurlencode($roomFilter) : '');
        ?>
        <a href="<?= e($tabLink) ?>" class="stat-card" style="text-decoration:none; color:inherit; <?= $isAct ? 'border:2px solid var(--primary); background:#F0F6FF;' : 'opacity:0.88;' ?>">
            <div class="stat-icon <?= $isAct ? 'blue' : '' ?>"><?= svg_icon($sk === 'midterm' || $sk === 'final' ? 'clipboard' : 'edit', 21) ?></div>
            <div>
                <div style="font-weight:700; font-size:14px; color:var(--primary);"><?= e($sm['label']) ?></div>
                <div style="font-size:12.5px; color:var(--text);">โครงสร้าง: <strong><?= format_score_num($sm['weight']) ?> คะแนน</strong></div>
                <div style="font-size:11.5px; color:var(--text-muted);">
                    <?= $st['count'] > 0 ? ($st['count'] . ' ชิ้นงาน · เต็มดิบรวม ' . format_score_num($st['raw_max'])) : 'ยังไม่มีช่องคะแนนย่อย' ?>
                </div>
            </div>
        </a>
    <?php endforeach; ?>
</div>

<!-- สูตรคำนวณเฉลี่ยตามโครงสร้าง -->
<div class="alert alert-info" style="margin-bottom:18px; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
    <div style="display:flex; align-items:center; gap:10px;">
        <?= svg_icon('info', 18) ?>
        <div>
            <strong>ช่วงคะแนนที่เลือก: <?= e($slotMeta[$activeSlot]['label']) ?></strong>
            (น้ำหนักตามโครงสร้าง ปพ.5 = <strong><?= format_score_num($curWeight) ?> คะแนน</strong> · ปัจจุบันมี <strong><?= count($slotItems) ?> ชิ้นงาน</strong> คะแนนเต็มดิบรวม <strong><?= format_score_num($curRawMax) ?> คะแนน</strong>)<br>
            <span style="font-size:13px;">
                ระบบเฉลี่ยปรับสเกลอัตโนมัติ:
                <strong>(คะแนนดิบรวมทุกชิ้น ÷ <?= $curRawMax > 0 ? format_score_num($curRawMax) : 'เต็มดิบรวม' ?>) × <?= format_score_num($curWeight) ?> = คะแนนสุทธิเข้าช่อง<?= e($slotMeta[$activeSlot]['label']) ?> (เต็ม <?= format_score_num($curWeight) ?>)</strong>
                — จะตั้งกี่ชิ้นงานหรือเต็มดิบกี่คะแนนก็เฉลี่ยตรงโครงสร้าง 100%
            </span>
        </div>
    </div>
    <a href="gradebook.php?<?= $esId < 0 ? ('reg_id=' . abs($esId)) : ('es_id=' . $esId) ?>" class="btn btn-secondary btn-sm">ปรับน้ำหนักโครงสร้าง</a>
</div>

<!-- 2 กล่องสร้างช่องเก็บคะแนน: สร้างชิ้นงานเอง + ดึงจากข้อสอบย่อย/OMR -->
<div class="form-grid-2" style="margin-bottom:18px; align-items:start;">
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('plus', 17) ?> เพิ่มชิ้นงาน / ช่องเก็บคะแนน (<?= e($slotMeta[$activeSlot]['label']) ?>)</h2>
        </div>
        <div class="card-body">
            <form method="post" action="assignments.php?<?= e($baseQuery) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_item">
                <div style="display:grid; grid-template-columns:2fr 1fr auto; gap:10px; align-items:end; margin-bottom:8px;">
                    <div class="form-group" style="margin:0;">
                        <label class="form-label">ชื่อชิ้นงาน / งานที่เก็บคะแนน *</label>
                        <input type="text" name="item_title" id="newItemTitle" class="form-control" required placeholder="เช่น ใบงานที่ 1, การบ้านบทที่ 2, สมุดจด">
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label class="form-label">คะแนนเต็มดิบ *</label>
                        <input type="number" name="max_score" id="newItemMax" class="form-control" step="0.5" min="0.5" max="1000" value="10" required>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-success" style="height:42px; white-space:nowrap;">
                            <?= svg_icon('plus', 14) ?> เพิ่มช่อง
                        </button>
                    </div>
                </div>
                <div style="display:flex; gap:5px; flex-wrap:wrap; margin-bottom:8px;">
                    <?php foreach (['ใบงานที่ 1', 'การบ้านที่ 1', 'แบบฝึกหัด', 'งานกลุ่ม/โครงงาน', 'จิตพิสัย/สมุดจด', 'สอบปฏิบัติ'] as $prTitle): ?>
                        <button type="button" class="btn btn-secondary btn-sm item-preset-btn" data-title="<?= e($prTitle) ?>" style="padding:2px 8px; font-size:11.5px;"><?= e($prTitle) ?></button>
                    <?php endforeach; ?>
                </div>
                <label class="checkbox-row" style="margin:0;">
                    <input type="checkbox" name="show_to_student" value="1" checked>
                    <span style="font-size:12.5px;">แสดงรายละเอียดคะแนนชิ้นงานนี้ในหน้านักเรียน (นักเรียนตรวจดูได้ว่าส่งงานครบหรือขาดส่งชิ้นใด)</span>
                </label>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('download', 17) ?> ดึงคะแนนจากข้อสอบย่อย / OMR มาเป็นช่องเก็บคะแนน</h2>
        </div>
        <div class="card-body">
            <form method="post" action="assignments.php?<?= e($baseQuery) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="pull_omr_as_item">
                <div class="form-group" style="margin-bottom:10px;">
                    <label class="form-label">เลือกชุดข้อสอบย่อยหรือสอบกลางที่ตรวจ OMR แล้ว</label>
                    <select name="omr_project_id" class="form-control">
                        <?php if (empty($omrExams)): ?>
                            <option value="0">-- ยังไม่มีชุดข้อสอบของวิชา <?= e($subjectCode) ?> --</option>
                        <?php else: ?>
                            <?php foreach ($omrExams as $oe): ?>
                                <option value="<?= (int)$oe['id'] ?>">
                                    [<?= ((string)$oe['project_scope'] === 'quiz') ? 'สอบย่อย' : 'สอบกลาง' ?>] <?= e($oe['project_name']) ?> (เต็ม <?= (int)$oe['total_questions'] ?> · ตรวจแล้ว <?= (int)$oe['res_cnt'] ?> คน)
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-sm" <?= empty($omrExams) ? 'disabled' : '' ?>>
                    <?= svg_icon('download', 14) ?> ดึงคะแนน OMR เพิ่มเป็นช่องเก็บคะแนนในช่วงนี้ (1 คลิก)
                </button>
                <div class="form-hint" style="margin-top:6px;">
                    คะแนนดิบจาก OMR จะถูกนำมารวมเฉลี่ยกับชิ้นงานอื่น ๆ แล้วปรับสเกลให้ตรงโครงสร้าง <?= format_score_num($curWeight) ?> คะแนนอัตโนมัติ
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ตารางกรอกคะแนนรายชิ้นงาน + คำนวณเฉลี่ยสด -->
<div class="card">
    <div class="card-header" style="flex-wrap:wrap; gap:10px;">
        <h2>
            <?= svg_icon('edit', 18) ?>
            สมุดคะแนนเก็บรายชิ้นงาน: <?= e($slotMeta[$activeSlot]['label']) ?> (<?= count($students) ?> คน · <?= count($slotItems) ?> ชิ้นงาน)
        </h2>
        <?php if (!empty($slotItems)): ?>
            <span style="font-size:12.5px; color:var(--text-muted);">
                ช่องว่าง = ยังไม่ส่ง (นับเป็น 0) · พิมพ์ตัวเลขแล้วระบบเฉลี่ยเป็นคะแนนเต็ม <?= format_score_num($curWeight) ?> ให้ทันที
            </span>
        <?php endif; ?>
    </div>

    <?php if (empty($slotItems)): ?>
        <div class="card-body text-center" style="padding:40px 20px; color:var(--text-muted);">
            ยังไม่มีชิ้นงานหรือช่องเก็บคะแนนในช่วง <strong><?= e($slotMeta[$activeSlot]['label']) ?></strong><br>
            เพิ่มชื่อชิ้นงานพร้อมคะแนนเต็มดิบ หรือดึงจากชุดข้อสอบย่อย OMR ด้านบนได้เลยครับ
        </div>
    <?php else: ?>
        <!-- จัดการแก้ไข / ลบ ช่องคะแนนย่อย (พับเก็บได้) -->
        <details style="padding:10px 18px; background:var(--surface-soft); border-bottom:1px solid var(--border);">
            <summary style="cursor:pointer; font-weight:600; font-size:12.5px; color:var(--primary);">
                แก้ไขชื่อ / คะแนนเต็มดิบ / ลบช่องเก็บคะแนน (<?= count($slotItems) ?> ชิ้น)
            </summary>
            <div style="margin-top:10px; display:flex; flex-direction:column; gap:8px;">
                <?php foreach ($slotItems as $it): ?>
                    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; background:#fff; padding:8px 10px; border:1px solid var(--border); border-radius:6px;">
                        <form method="post" action="assignments.php?<?= e($baseQuery) ?>" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; flex:1;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_item">
                            <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                            <input type="text" name="item_title" value="<?= e($it['title']) ?>" class="form-control" style="flex:1; min-width:160px; padding:5px 8px; font-size:13px;" required>
                            <label style="font-size:12px;">เต็มดิบ:</label>
                            <input type="number" name="max_score" value="<?= e(format_score_num((float)$it['max_score'])) ?>" step="0.5" min="0.5" max="1000" class="form-control" style="width:78px; padding:5px 6px; text-align:center;" required>
                            <label style="display:inline-flex; align-items:center; gap:4px; font-size:12px;">
                                <input type="checkbox" name="show_to_student" value="1" <?= (int)$it['show_to_student'] === 1 ? 'checked' : '' ?>> แสดงให้นักเรียน
                            </label>
                            <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('save', 12) ?> บันทึก</button>
                        </form>
                        <form method="post" action="assignments.php?<?= e($baseQuery) ?>" style="margin:0;" onsubmit="return confirm('ยืนยันลบช่องคะแนน \"<?= e($it['title']) ?>\" และคะแนนทั้งหมดในช่องนี้?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_item">
                            <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 12) ?> ลบ</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>

        <form method="post" action="assignments.php?<?= e($baseQuery) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_item_scores">
            <div class="table-responsive">
                <table class="data-table" id="itemScoreTable" data-raw-max="<?= e((string)$curRawMax) ?>" data-weight="<?= e((string)$curWeight) ?>">
                    <thead>
                        <tr>
                            <th class="text-center" style="width:42px;">ที่</th>
                            <th style="width:92px;">รหัส</th>
                            <th style="min-width:170px;">ชื่อ - นามสกุล</th>
                            <th class="text-center" style="width:60px;">ห้อง</th>
                            <?php foreach ($slotItems as $it): ?>
                                <th class="text-center" style="min-width:96px;">
                                    <div style="font-size:12.5px; line-height:1.25;"><?= e($it['title']) ?></div>
                                    <div style="font-size:11px; color:var(--text-muted); font-weight:600; margin-top:2px;">
                                        เต็ม <?= format_score_num((float)$it['max_score']) ?>
                                        <button type="button" class="btn-fill-col" data-col="<?= (int)$it['id'] ?>" data-max="<?= e(format_score_num((float)$it['max_score'])) ?>"
                                                style="margin-left:3px; border:1px solid var(--border); background:#fff; border-radius:4px; font-size:10px; padding:0 4px; cursor:pointer; color:var(--primary);"
                                                title="เติมคะแนนเต็มให้ทุกคนในช่องนี้">เต็ม</button>
                                    </div>
                                </th>
                            <?php endforeach; ?>
                            <th class="text-center" style="width:92px; background:#F8FAFC;">รวมดิบ<br><span style="font-size:11px;">(<?= format_score_num($curRawMax) ?>)</span></th>
                            <th class="text-center" style="width:105px; background:#EFF6FF; color:var(--primary);">เฉลี่ยโครงสร้าง<br><span style="font-size:11px;">(เต็ม <?= format_score_num($curWeight) ?>)</span></th>
                            <th class="text-center" style="width:88px;">รวม/เกรด<br><span style="font-size:11px;">(ปพ.5)</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($students)): ?>
                            <tr><td colspan="<?= 7 + count($slotItems) ?>" class="text-center" style="padding:28px; color:var(--text-muted);">ยังไม่มีรายชื่อนักเรียนในระดับชั้นนี้</td></tr>
                        <?php else: ?>
                            <?php foreach ($students as $i => $st): ?>
                                <?php
                                $sid    = (string)$st['student_id'];
                                $rec    = $gradeRecMap[$sid] ?? null;
                                $otherSum = 0.0;
                                foreach ($slotMeta as $sk2 => $sm2) {
                                    if ($sk2 !== $activeSlot) {
                                        $otherSum += $rec ? (float)$rec[$sm2['rec_col']] : 0.0;
                                    }
                                }
                                $spStat = $rec ? (string)$rec['special_status'] : '';

                                $rawSum = 0.0;
                                foreach ($slotItems as $it) {
                                    $iid = (int)$it['id'];
                                    if (isset($itemScoreMap[$sid][$iid])) {
                                        $rawSum += $itemScoreMap[$sid][$iid];
                                    }
                                }
                                $scaled = ($curRawMax > 0 && $curWeight > 0)
                                    ? round(min($curWeight, ($rawSum / $curRawMax) * $curWeight), 2)
                                    : 0.0;
                                $totAll = round($otherSum + $scaled, 2);
                                $grCode = compute_thai_grade($totAll, $spStat);
                                ?>
                                <tr class="as-row" data-other="<?= e((string)$otherSum) ?>" data-sp="<?= e($spStat) ?>">
                                    <td class="text-center"><?= $i + 1 ?></td>
                                    <td><strong><?= e($sid) ?></strong></td>
                                    <td><?= e($st['student_name']) ?></td>
                                    <td class="text-center"><?= e($st['level']) ?><?= $st['room'] !== '' ? '/' . e($st['room']) : '' ?></td>
                                    <?php foreach ($slotItems as $it): ?>
                                        <?php
                                        $iid = (int)$it['id'];
                                        $hasVal = isset($itemScoreMap[$sid][$iid]);
                                        $valTxt = $hasVal ? format_score_num($itemScoreMap[$sid][$iid]) : '';
                                        ?>
                                        <td class="text-center">
                                            <input type="number"
                                                   name="sc[<?= e($sid) ?>][<?= $iid ?>]"
                                                   data-col="<?= $iid ?>"
                                                   class="form-control as-inp"
                                                   style="padding:4px 6px; text-align:center; width:76px; margin:0 auto; <?= !$hasVal ? 'background:#FFFDF0;' : '' ?>"
                                                   step="any" min="0" max="<?= e((string)(float)$it['max_score']) ?>"
                                                   placeholder="-"
                                                   value="<?= e($valTxt) ?>">
                                        </td>
                                    <?php endforeach; ?>
                                    <td class="text-center" style="background:#F8FAFC;">
                                        <strong class="as-raw"><?= format_score_num($rawSum) ?></strong>
                                        <span style="font-size:11px; color:var(--text-muted);">/<?= format_score_num($curRawMax) ?></span>
                                    </td>
                                    <td class="text-center" style="background:#EFF6FF;">
                                        <strong class="as-scaled" style="font-size:15px; color:var(--primary);"><?= format_score_num($scaled) ?></strong>
                                        <span style="font-size:11px; color:var(--text-muted);">/<?= format_score_num($curWeight) ?></span>
                                    </td>
                                    <td class="text-center">
                                        <span class="as-tot" style="font-size:12px; color:var(--text-muted);"><?= format_score_num($totAll) ?></span>
                                        <span class="badge as-grade <?= thai_grade_badge_class($grCode) ?>" style="margin-left:3px;"><?= e($grCode) ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!empty($students)): ?>
                <div class="card-body" style="border-top:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                    <span style="font-size:13px; color:var(--text-muted);">
                        เมื่อกดบันทึก ระบบจะคำนวณ <strong>(รวมดิบ ÷ <?= format_score_num($curRawMax) ?>) × <?= format_score_num($curWeight) ?></strong> แล้วอัปเดตลงช่อง <strong><?= e($slotMeta[$activeSlot]['label']) ?></strong> ในสมุดเกรด ปพ.5 อัตโนมัติ
                    </span>
                    <button type="submit" class="btn btn-success btn-lg">
                        <?= svg_icon('save', 17) ?> บันทึกคะแนนเก็บ &amp; ซิงก์เข้า ปพ.5 อัตโนมัติ (<?= count($students) ?> คน)
                    </button>
                </div>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</div>

<script>
(function () {
    document.querySelectorAll('.item-preset-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var inp = document.getElementById('newItemTitle');
            if (inp) { inp.value = this.getAttribute('data-title') || ''; inp.focus(); }
        });
    });

    var tbl = document.getElementById('itemScoreTable');
    if (!tbl) return;
    var rawMax = parseFloat(tbl.getAttribute('data-raw-max') || '0');
    var weight = parseFloat(tbl.getAttribute('data-weight') || '0');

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
    function gradeCls(g) {
        if (g === '4' || g === '3.5') return 'badge-excellent';
        if (g === '3' || g === '2.5') return 'badge-good';
        if (g === '2' || g === '1.5') return 'badge-fair';
        if (g === '1') return 'badge-pass';
        return 'badge-improve';
    }
    function fmt(n) {
        return String(Math.round(n * 100) / 100);
    }

    function recalcRow(row) {
        var raw = 0;
        row.querySelectorAll('.as-inp').forEach(function (inp) {
            var v = parseFloat(inp.value);
            if (inp.value.trim() === '') {
                inp.style.background = '#FFFDF0';
            } else {
                inp.style.background = '#FFFFFF';
                if (!isNaN(v) && v > 0) {
                    var mx = parseFloat(inp.getAttribute('max') || '9999');
                    raw += Math.min(mx, v);
                }
            }
        });
        raw = Math.round(raw * 100) / 100;
        var scaled = (rawMax > 0 && weight > 0) ? Math.round(Math.min(weight, (raw / rawMax) * weight) * 100) / 100 : 0;
        var other = parseFloat(row.getAttribute('data-other') || '0');
        var tot = Math.round((other + scaled) * 100) / 100;
        var sp = row.getAttribute('data-sp') || '';
        var gr = calcGrade(tot, sp);

        row.querySelector('.as-raw').textContent = fmt(raw);
        row.querySelector('.as-scaled').textContent = fmt(scaled);
        row.querySelector('.as-tot').textContent = fmt(tot);
        var b = row.querySelector('.as-grade');
        b.textContent = gr;
        b.className = 'badge as-grade ' + gradeCls(gr);
    }

    tbl.querySelectorAll('.as-row').forEach(function (row) {
        row.querySelectorAll('.as-inp').forEach(function (inp) {
            inp.addEventListener('input', function () { recalcRow(row); });
        });
    });

    tbl.querySelectorAll('.btn-fill-col').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var col = this.getAttribute('data-col');
            var mx  = this.getAttribute('data-max');
            if (!confirm('เติมคะแนนเต็ม (' + mx + ') ให้ทุกคนในช่องนี้?')) return;
            tbl.querySelectorAll('.as-inp[data-col="' + col + '"]').forEach(function (inp) {
                inp.value = mx;
                var tr = inp.closest('.as-row');
                if (tr) recalcRow(tr);
            });
        });
    });
})();
</script>

<?php render_teacher_layout_end(); ?>
