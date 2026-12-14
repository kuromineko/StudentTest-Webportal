<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$teacher  = require_teacher('../');
$pdo      = db();
$assigned = get_teacher_assigned_subjects((string)$teacher['teacher_code']);

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$activeSubject = resolve_teacher_exam_subject($esId, $teacher);

if (!$activeSubject) {
    set_flash('info', 'กรุณาเปิดชุดข้อสอบและกำหนดจำนวนข้อสอบของรายวิชาที่ท่านสอนก่อนเริ่มสร้างชุดข้อสอบ');
    redirect('exam_submit.php');
}

$esId        = (int)$activeSubject['id'];
$projectId   = (int)$activeSubject['portal_project_id'];
$subjectCode = (string)$activeSubject['subject_code'];
$classLevel  = (string)$activeSubject['class_level'];
$now         = date('Y-m-d H:i:s');

// โหลดข้อสอบในคลังของวิชานี้
$qStmt = $pdo->prepare('SELECT * FROM questions WHERE subject_code = :sc ORDER BY question_no ASC, id ASC');
$qStmt->execute([':sc' => $subjectCode]);
$bankQuestions = $qStmt->fetchAll();
$bankCount     = count($bankQuestions);

// ===================== จัดการ POST =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('exam_paper.php?es_id=' . $esId);
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'generate_sets') {
        if ($bankCount === 0) {
            set_flash('error', 'ยังไม่มีข้อสอบในคลังวิชานี้ กรุณาเพิ่มข้อสอบในเมนู 2. คลังข้อสอบ หรือกรอกเฉลยด้วยตนเองด้านล่าง');
            redirect('exam_paper.php?es_id=' . $esId);
        }

        $numSets        = max(1, min(6, (int)($_POST['num_sets'] ?? 2)));
        $pickCount      = max(1, min(100, min($bankCount, (int)($_POST['question_count'] ?? min($bankCount, max(1, (int)$activeSubject['total_questions']))))));
        $shuffleQ       = !empty($_POST['shuffle_questions']);
        $shuffleChoices = !empty($_POST['shuffle_choices']);
        $examMinutes    = max(10, min(300, (int)($_POST['exam_minutes'] ?? 60)));
        $examType       = trim((string)($_POST['exam_type'] ?? 'กลางภาค'));
        if (!in_array($examType, ['ท้ายหน่วย', 'กลางภาค', 'ปลายภาค'], true)) {
            $examType = 'กลางภาค';
        }
        $instructions = trim((string)($_POST['instructions'] ?? 'ให้นักเรียนเลือกคำตอบที่ถูกต้องที่สุดเพียงข้อเดียว แล้วระบายลงในกระดาษคำตอบ'));

        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM answer_keys WHERE portal_project_id = :pid AND subject_code = :sc AND class_level = :lvl AND test_set > :maxs')
                ->execute([':pid' => $projectId, ':sc' => $subjectCode, ':lvl' => $classLevel, ':maxs' => $numSets]);

            $upsertKey = $pdo->prepare('
                INSERT INTO answer_keys (portal_project_id, subject_code, class_level, test_set, answers_csv, question_order_json, total_questions, created_by, updated_at)
                VALUES (:pid, :sc, :lvl, :set, :ans, :ord, :tot, :by, :t)
                ON CONFLICT(portal_project_id, subject_code, class_level, test_set) DO UPDATE SET
                    answers_csv         = excluded.answers_csv,
                    question_order_json = excluded.question_order_json,
                    total_questions     = excluded.total_questions,
                    created_by          = excluded.created_by,
                    updated_at          = excluded.updated_at
            ');

            for ($set = 1; $set <= $numSets; $set++) {
                $pool = $bankQuestions;
                if ($shuffleQ && ($set > 1 || !empty($_POST['shuffle_set1']))) {
                    shuffle($pool);
                }
                $chosen = array_slice($pool, 0, $pickCount);

                $ansList   = [];
                $orderMeta = [
                    'exam_type'    => $examType,
                    'minutes'      => $examMinutes,
                    'instructions' => $instructions,
                    'items'        => [],
                ];

                foreach ($chosen as $qRow) {
                    $choiceIdx = [1, 2, 3, 4];
                    if ($shuffleChoices && ($set > 1 || !empty($_POST['shuffle_set1']))) {
                        shuffle($choiceIdx);
                    }
                    $origCorrect   = (int)$qRow['correct_answer'];
                    $mappedCorrect = array_search($origCorrect, $choiceIdx, true);
                    $newAns        = ($mappedCorrect !== false) ? ($mappedCorrect + 1) : 1;

                    $ansList[] = $newAns;
                    $orderMeta['items'][] = [
                        'qid'     => (int)$qRow['id'],
                        'choices' => $choiceIdx,
                        'answer'  => $newAns,
                    ];
                }

                $upsertKey->execute([
                    ':pid' => $projectId,
                    ':sc'  => $subjectCode,
                    ':lvl' => $classLevel,
                    ':set' => $set,
                    ':ans' => implode(',', $ansList),
                    ':ord' => json_encode($orderMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':tot' => count($ansList),
                    ':by'  => (string)$teacher['teacher_code'],
                    ':t'   => $now,
                ]);
            }

            $pdo->prepare('UPDATE exam_subjects SET total_questions = :tot WHERE id = :id')
                ->execute([':tot' => $pickCount, ':id' => $esId]);

            $pdo->commit();
            set_flash('success', "สุ่มชุดข้อสอบและบันทึกเฉลยเรียบร้อยแล้วจำนวน {$numSets} ชุด (ชุดละ {$pickCount} ข้อ · ประเภท{$examType}) พร้อมพิมพ์และตรวจ OMR ทันที");
        } catch (Throwable $ex) {
            $pdo->rollBack();
            set_flash('error', 'เกิดข้อผิดพลาดระหว่างสร้างชุดข้อสอบ: ' . $ex->getMessage());
        }
    } elseif ($action === 'update_paper_meta') {
        // อัปเดตประเภทการสอบ / เวลาสอบ / คำชี้แจง โดยไม่สุ่มข้อสอบใหม่ (ตรง Desktop: อัปเดตพรีวิวไม่สุ่มใหม่)
        $examMinutes = max(10, min(300, (int)($_POST['exam_minutes'] ?? 60)));
        $examType    = trim((string)($_POST['exam_type'] ?? 'กลางภาค'));
        if (!in_array($examType, ['ท้ายหน่วย', 'กลางภาค', 'ปลายภาค'], true)) {
            $examType = 'กลางภาค';
        }
        $instructions = trim((string)($_POST['instructions'] ?? ''));

        $kAll = $pdo->prepare('SELECT id, question_order_json FROM answer_keys WHERE portal_project_id = :pid AND subject_code = :sc AND class_level = :lvl');
        $kAll->execute([':pid' => $projectId, ':sc' => $subjectCode, ':lvl' => $classLevel]);
        $rows = $kAll->fetchAll();

        if (empty($rows)) {
            set_flash('warning', 'ยังไม่มีชุดข้อสอบที่บันทึกไว้ กรุณากด "สุ่มชุดข้อสอบ & บันทึกเฉลย" ก่อน');
        } else {
            $upd = $pdo->prepare('UPDATE answer_keys SET question_order_json = :ord, updated_at = :t WHERE id = :id');
            foreach ($rows as $r) {
                $meta = json_decode((string)$r['question_order_json'], true);
                if (!is_array($meta)) {
                    $meta = ['items' => []];
                }
                $meta['exam_type']    = $examType;
                $meta['minutes']      = $examMinutes;
                $meta['instructions'] = $instructions;
                $upd->execute([
                    ':ord' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':t'   => $now,
                    ':id'  => (int)$r['id'],
                ]);
            }
            set_flash('success', 'อัปเดตหัวกระดาษ/คำชี้แจง/เวลาสอบของชุดข้อสอบเดิมเรียบร้อยแล้ว (ไม่ได้สุ่มข้อสอบใหม่)');
        }
    } elseif ($action === 'clear_all_sets') {
        $pdo->prepare('DELETE FROM answer_keys WHERE portal_project_id = :pid AND subject_code = :sc AND class_level = :lvl')
            ->execute([':pid' => $projectId, ':sc' => $subjectCode, ':lvl' => $classLevel]);
        set_flash('success', 'ล้างชุดข้อสอบและเฉลยทั้งหมดของวิชานี้เรียบร้อยแล้ว');
    } elseif ($action === 'save_manual_key') {
        $testSet = max(1, min(6, (int)($_POST['manual_test_set'] ?? 1)));
        $rawText = trim((string)($_POST['manual_answers'] ?? ''));

        $tokens = preg_split('/[\s,;|]+/u', $rawText, -1, PREG_SPLIT_NO_EMPTY);
        $parsed = [];
        if (count($tokens) === 1 && strlen($tokens[0]) > 1 && preg_match('/^[1-4กขคงa-dA-D]+$/u', $tokens[0])) {
            preg_match_all('/./u', $tokens[0], $m);
            $tokens = $m[0];
        }

        foreach ($tokens as $tok) {
            $t = function_exists('mb_strtolower') ? mb_strtolower(trim($tok), 'UTF-8') : strtolower(trim($tok));
            if ($t === '1' || $t === 'ก' || $t === 'a') $parsed[] = 1;
            elseif ($t === '2' || $t === 'ข' || $t === 'b') $parsed[] = 2;
            elseif ($t === '3' || $t === 'ค' || $t === 'c') $parsed[] = 3;
            elseif ($t === '4' || $t === 'ง' || $t === 'd') $parsed[] = 4;
        }

        if (empty($parsed)) {
            set_flash('error', 'ไม่พบข้อมูลเฉลยที่ถูกต้อง กรุณากรอกเลข 1–4 หรืออักษร ก–ง (เช่น 1,2,3,4 หรือ ก ข ค ง)');
            redirect('exam_paper.php?es_id=' . $esId);
        }
        if (count($parsed) > 100) {
            $parsed = array_slice($parsed, 0, 100);
        }

        $upsertKey = $pdo->prepare('
            INSERT INTO answer_keys (portal_project_id, subject_code, class_level, test_set, answers_csv, question_order_json, total_questions, created_by, updated_at)
            VALUES (:pid, :sc, :lvl, :set, :ans, :ord, :tot, :by, :t)
            ON CONFLICT(portal_project_id, subject_code, class_level, test_set) DO UPDATE SET
                answers_csv         = excluded.answers_csv,
                question_order_json = excluded.question_order_json,
                total_questions     = excluded.total_questions,
                created_by          = excluded.created_by,
                updated_at          = excluded.updated_at
        ');
        $upsertKey->execute([
            ':pid' => $projectId,
            ':sc'  => $subjectCode,
            ':lvl' => $classLevel,
            ':set' => $testSet,
            ':ans' => implode(',', $parsed),
            ':ord' => json_encode(['manual' => true, 'items' => []], JSON_UNESCAPED_UNICODE),
            ':tot' => count($parsed),
            ':by'  => (string)$teacher['teacher_code'],
            ':t'   => $now,
        ]);

        $pdo->prepare('UPDATE exam_subjects SET total_questions = :tot WHERE id = :id')
            ->execute([':tot' => count($parsed), ':id' => $esId]);

        set_flash('success', "บันทึกเฉลยชุดที่ {$testSet} จำนวน " . count($parsed) . ' ข้อเรียบร้อยแล้ว พร้อมใช้งานตรวจ OMR ทันที');
    } elseif ($action === 'delete_set') {
        $delSet = (int)($_POST['test_set'] ?? 0);
        if ($delSet > 0) {
            $pdo->prepare('DELETE FROM answer_keys WHERE portal_project_id = :pid AND subject_code = :sc AND class_level = :lvl AND test_set = :set')
                ->execute([':pid' => $projectId, ':sc' => $subjectCode, ':lvl' => $classLevel, ':set' => $delSet]);
            set_flash('success', "ลบชุดข้อสอบ/เฉลยชุดที่ {$delSet} แล้ว");
        }
    }

    redirect('exam_paper.php?es_id=' . $esId);
}

// โหลดชุดเฉลยที่บันทึกไว้แล้ว
$keyStmt = $pdo->prepare('
    SELECT * FROM answer_keys
    WHERE portal_project_id = :pid AND subject_code = :sc AND class_level = :lvl
    ORDER BY test_set ASC
');
$keyStmt->execute([':pid' => $projectId, ':sc' => $subjectCode, ':lvl' => $classLevel]);
$savedSets = $keyStmt->fetchAll();

// ค่าตั้งต้นจากชุดแรกที่บันทึกไว้ (ถ้ามี)
$savedMeta = [];
if (!empty($savedSets)) {
    $dec = json_decode((string)$savedSets[0]['question_order_json'], true);
    if (is_array($dec)) {
        $savedMeta = $dec;
    }
}
$curExamType    = (string)($savedMeta['exam_type'] ?? 'กลางภาค');
$curExamMinutes = (int)($savedMeta['minutes'] ?? 60);
$curInstr       = (string)($savedMeta['instructions'] ?? 'ให้นักเรียนเลือกคำตอบที่ถูกต้องที่สุดเพียงข้อเดียว แล้วระบายลงในกระดาษคำตอบ');
$curNumSets     = !empty($savedSets) ? min(6, max(1, count($savedSets))) : 2;

$choiceThai = [1 => 'ก', 2 => 'ข', 3 => 'ค', 4 => 'ง'];

render_teacher_layout_start('สร้างกระดาษคำถาม & สุ่มชุดข้อสอบ (มาตรฐาน Desktop)', 'exam_paper', $activeSubject);
?>

<!-- แถบเลือกรายวิชา -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <form method="get" action="exam_paper.php" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <label class="form-label" style="margin:0;">เลือกรายวิชา:</label>
            <select name="es_id" class="form-control" style="width:auto; min-width:280px;" onchange="this.form.submit()">
                <?php foreach ($assigned as $a): ?>
                    <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === $esId ? 'selected' : '' ?>>
                        <?= e($a['subject_code']) ?> <?= e($a['subject_name']) ?> (<?= e($a['class_level']) ?> — <?= e($a['project_name']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="exam_submit.php?focus=<?= $esId ?>" class="btn btn-secondary btn-sm">
                <?= svg_icon('send', 14) ?> จัดการ/ส่งข้อสอบวิชาการ
            </a>
            <a href="answer_sheet.php?es_id=<?= $esId ?>" class="btn btn-primary btn-sm">
                <?= svg_icon('omr', 14) ?> ไปขั้นถัดไป: สร้างกระดาษคำตอบ OMR
            </a>
        </div>
    </div>
</div>

<?php
$curScope     = (string)($activeSubject['project_scope'] ?? 'central');
$curIsQuiz    = ($curScope === 'quiz');
$curQuizPub   = ((int)($activeSubject['is_published'] ?? 0) === 1);
$curSubStatus = strtolower((string)($activeSubject['submission_status'] ?? 'draft'));
$curSubMeta   = exam_submission_status_meta($curSubStatus);
$curTotQ      = max(1, (int)$activeSubject['total_questions'] ?: ($bankCount > 0 ? min(100, $bankCount) : 20));
$curDur       = max(5, (int)($activeSubject['exam_duration'] ?? $curExamMinutes));
$curTNote     = trim((string)($activeSubject['teacher_note'] ?? ''));
$curRevNote   = trim((string)($activeSubject['review_note'] ?? ''));
?>
<?php if ($curIsQuiz): ?>
<div class="card" style="margin-bottom:20px; border-left:4px solid var(--success);">
    <div class="card-body" style="padding:14px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <div>
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <span class="badge badge-published">ข้อสอบย่อยรายวิชา (ครูจัดเอง · ไม่อิงฝ่ายวิชาการ)</span>
                <span class="badge <?= $curQuizPub ? 'badge-excellent' : 'badge-draft' ?>"><?= $curQuizPub ? 'แสดงผลในหน้านักเรียนแล้ว' : 'ซ่อนผลไว้ก่อน' ?></span>
                <span style="font-size:13px; color:var(--text-muted);">จำนวน <?= $curTotQ ?> ข้อ (<?= $curDur ?> นาที) · เฉลย <?= count($savedSets) ?> ชุด</span>
            </div>
        </div>
        <form method="post" action="exam_submit.php" style="margin:0;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="toggle_quiz_publish">
            <input type="hidden" name="es_id" value="<?= $esId ?>">
            <input type="hidden" name="return_to" value="exam_paper">
            <button type="submit" class="btn <?= $curQuizPub ? 'btn-warning' : 'btn-success' ?> btn-sm">
                <?= svg_icon($curQuizPub ? 'eye_off' : 'eye', 14) ?> <?= $curQuizPub ? 'ซ่อนผลจากหน้านักเรียน' : 'เปิดแสดงผลในหน้ารายวิชานักเรียน' ?>
            </button>
        </form>
    </div>
</div>
<?php else: ?>
<div class="card" style="margin-bottom:20px; border-left:4px solid <?= $curSubStatus === 'approved' ? 'var(--success)' : ($curSubStatus === 'revision' ? 'var(--danger)' : 'var(--accent)') ?>;">
    <div class="card-body" style="padding:14px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <div>
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <strong>สถานะส่งข้อสอบให้ฝ่ายวิชาการ:</strong>
                <span class="badge <?= e($curSubMeta['badge']) ?>"><?= e($curSubMeta['label']) ?></span>
                <span style="font-size:13px; color:var(--text-muted);">จำนวนข้อที่กำหนด: <strong><?= $curTotQ ?> ข้อ</strong> (<?= $curDur ?> นาที) · เฉลย <?= count($savedSets) ?> ชุด</span>
            </div>
            <?php if ($curRevNote !== ''): ?>
                <div style="font-size:13px; color:<?= $curSubStatus === 'revision' ? 'var(--danger)' : 'var(--success)' ?>; margin-top:4px;">
                    <strong>หมายเหตุจากฝ่ายวิชาการ:</strong> <?= e($curRevNote) ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($curSubStatus === 'draft' || $curSubStatus === 'revision'): ?>
            <form method="post" action="exam_submit.php" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;" onsubmit="return confirm('ยืนยันส่งข้อสอบวิชานี้ (จำนวน <?= $curTotQ ?> ข้อ) ให้ฝ่ายวิชาการตรวจรับ?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="submit_to_admin">
                <input type="hidden" name="es_id" value="<?= $esId ?>">
                <input type="hidden" name="exam_duration" value="<?= $curDur ?>">
                <input type="hidden" name="return_to" value="exam_paper">
                <input type="number" name="total_questions" value="<?= $curTotQ ?>" min="1" max="100" class="form-control" style="width:78px; padding:6px 8px; text-align:center;" title="จำนวนข้อสอบที่จะส่ง">
                <input type="text" name="teacher_note" value="<?= e($curTNote) ?>" class="form-control" style="width:220px; padding:6px 10px;" placeholder="หมายเหตุถึงฝ่ายวิชาการ (ถ้ามี)">
                <button type="submit" class="btn btn-success btn-sm">
                    <?= svg_icon('send', 14) ?> ส่งข้อสอบให้ฝ่ายวิชาการ
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="form-grid-2" style="margin-bottom:22px; align-items:start;">
    <!-- 1. ตั้งค่ากระดาษคำถามและสุ่มสร้างชุดข้อสอบ (ตรงมาตรฐาน Desktop QuestionPaperGeneratorWindow) -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('shuffle', 18) ?> ตั้งค่ากระดาษคำถาม &amp; สุ่มชุด 1–6 ชุด (คลัง <?= $bankCount ?> ข้อ)</h2>
        </div>
        <div class="card-body">
            <?php if ($bankCount === 0): ?>
                <div class="alert alert-warning" style="margin-bottom:14px;">
                    <?= svg_icon('info', 18) ?>
                    <div>ยังไม่มีข้อสอบในคลังวิชานี้ กรุณา <a href="questions.php?es_id=<?= $esId ?>" style="color:var(--primary); font-weight:700; text-decoration:underline;">เพิ่มข้อสอบในคลัง</a> หรือกรอกเฉลยด้วยตนเองทางด้านขวา</div>
                </div>
            <?php endif; ?>

            <form method="post" action="exam_paper.php?es_id=<?= $esId ?>" id="paperGenForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" id="paperActionInput" value="generate_sets">

                <div class="form-group">
                    <label class="form-label">คำชี้แจงหัวกระดาษ (แสดงใต้หัวข้อสอบหน้า 1)</label>
                    <textarea name="instructions" class="form-control" rows="2"><?= e($curInstr) ?></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">ประเภทการสอบ (แสดงบนหัวข้อสอบทุกหน้า)</label>
                    <div style="display:flex; gap:18px; padding:4px 0;">
                        <?php foreach (['ท้ายหน่วย', 'กลางภาค', 'ปลายภาค'] as $et): ?>
                            <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer; font-size:14px;">
                                <input type="radio" name="exam_type" value="<?= e($et) ?>" <?= $curExamType === $et ? 'checked' : '' ?>>
                                <span><?= e($et) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">เวลาสอบ (นาที)</label>
                        <input type="number" name="exam_minutes" class="form-control" value="<?= $curExamMinutes ?>" min="10" max="300">
                    </div>
                    <div class="form-group">
                        <label class="form-label">จำนวนชุดข้อสอบ (1–6 ชุด)</label>
                        <select name="num_sets" class="form-control">
                            <?php for ($i = 1; $i <= 6; $i++): ?>
                                <option value="<?= $i ?>" <?= $i === $curNumSets ? 'selected' : '' ?>><?= $i ?> ชุด (ชุดที่ 1<?= $i > 1 ? '–' . $i : '' ?>)</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">จำนวนข้อที่จะออกสอบ (สูงสุด 100 ข้อตามกระดาษ OMR)</label>
                    <input type="number" name="question_count" class="form-control" min="1" max="<?= min(100, max(1, $bankCount)) ?>"
                           value="<?= $bankCount > 0 ? min(100, min($bankCount, max(1, (int)$activeSubject['total_questions']))) : min(100, max(1, (int)$activeSubject['total_questions'])) ?>">
                </div>

                <div style="padding:10px 14px; background:var(--surface-soft); border:1px solid var(--border); border-radius:var(--radius-sm); margin-bottom:14px;">
                    <label class="checkbox-row">
                        <input type="checkbox" name="shuffle_questions" value="1" checked>
                        <span>สุ่มสลับลำดับข้อสอบในชุดที่ 2 เป็นต้นไป (มาตรฐาน Desktop: ชุดที่ 1 เรียงตามคลัง)</span>
                    </label>
                    <label class="checkbox-row">
                        <input type="checkbox" name="shuffle_choices" value="1">
                        <span>สุ่มสลับตัวเลือก ก–ง และคำนวณเฉลยใหม่อัตโนมัติ (ตัวเลือกเสริม)</span>
                    </label>
                    <label class="checkbox-row" style="margin-bottom:0;">
                        <input type="checkbox" name="shuffle_set1" value="1">
                        <span>สุ่มชุดที่ 1 ด้วย</span>
                    </label>
                </div>

                <div style="display:flex; flex-direction:column; gap:8px;">
                    <button type="submit" class="btn btn-success btn-block" <?= $bankCount === 0 ? 'disabled' : '' ?>
                            onclick="document.getElementById('paperActionInput').value='generate_sets';">
                        <?= svg_icon('shuffle', 16) ?> สุ่มชุดข้อสอบ &amp; บันทึกเฉลย
                    </button>
                    <?php if (!empty($savedSets)): ?>
                        <div style="display:flex; gap:8px;">
                            <button type="submit" class="btn btn-primary" style="flex:1;"
                                    onclick="document.getElementById('paperActionInput').value='update_paper_meta';">
                                <?= svg_icon('save', 15) ?> อัปเดตหัวกระดาษ (ไม่สุ่มใหม่)
                            </button>
                            <button type="submit" class="btn btn-danger"
                                    onclick="if(!confirm('ยืนยันล้างชุดข้อสอบและเฉลยทั้งหมดของวิชานี้?')) return false; document.getElementById('paperActionInput').value='clear_all_sets';">
                                <?= svg_icon('trash', 15) ?> ล้างชุดข้อสอบ
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- 2. กรอก/วางเฉลยด้วยตนเอง (สำหรับข้อสอบ Word / PDF ภายนอก) -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('key', 18) ?> กรอกเฉลยด้วยตนเอง (สำหรับข้อสอบ Word / PDF)</h2>
        </div>
        <div class="card-body">
            <p style="margin:0 0 12px; font-size:13.5px; color:var(--text-muted);">
                กรณีครูจัดพิมพ์ข้อสอบด้วย Microsoft Word เอง สามารถกรอกหรือวางเฉลยสำหรับแต่ละชุดได้ที่นี่เพื่อใช้ตรวจกระดาษคำตอบ OMR ได้ทันที (รองรับทั้ง <code>1,2,3,4</code> / <code>ก ข ค ง</code> / <code>A B C D</code> หรือพิมพ์ติดกัน เช่น <code>123412...</code>)
            </p>
            <form method="post" action="exam_paper.php?es_id=<?= $esId ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_manual_key">

                <div class="form-group">
                    <label class="form-label">เลือกชุดข้อสอบ (ตรงกับช่อง "ชุดที่" บนกระดาษ OMR)</label>
                    <select name="manual_test_set" class="form-control">
                        <?php for ($i = 1; $i <= 6; $i++): ?>
                            <option value="<?= $i ?>">ชุดที่ <?= $i ?></option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">ชุดเฉลยเรียงตั้งแต่ข้อที่ 1 เป็นต้นไป *</label>
                    <textarea name="manual_answers" class="form-control" rows="6" required placeholder="ตัวอย่าง:&#10;1, 3, 2, 4, 1, 2, 3, 4&#10;หรือ ก ข ค ง ก ข ค ง"></textarea>
                </div>

                <button type="submit" class="btn btn-primary btn-block">
                    <?= svg_icon('save', 16) ?> บันทึกเฉลยชุดนี้สำหรับตรวจ OMR
                </button>
            </form>
        </div>
    </div>
</div>

<!-- 3. ตารางชุดข้อสอบและเฉลยที่บันทึกไว้ -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('document', 18) ?> ชุดข้อสอบและเฉลยที่บันทึกไว้แล้ว (<?= count($savedSets) ?> ชุด)</h2>
        <?php if (!empty($savedSets)): ?>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a href="exam_paper_print.php?es_id=<?= $esId ?>&set=all&mode=key" target="_blank" class="btn btn-secondary btn-sm">
                    <?= svg_icon('print', 14) ?> พิมพ์ใบเฉลยรวมทุกชุด
                </a>
                <a href="exam_paper_print.php?es_id=<?= $esId ?>&set=all&cover=1" target="_blank" class="btn btn-success btn-sm">
                    <?= svg_icon('print', 14) ?> พิมพ์กระดาษคำถามทุกชุด (มาตรฐาน Desktop)
                </a>
            </div>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="text-center" style="width:90px;">ชุดที่</th>
                    <th class="text-center" style="width:100px;">จำนวนข้อ</th>
                    <th>ตัวอย่างเฉลย (ข้อ 1–20)</th>
                    <th class="text-center" style="width:120px;">แหล่งที่มา</th>
                    <th class="text-center" style="width:260px;">พิมพ์ / จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($savedSets)): ?>
                    <tr><td colspan="5" class="text-center" style="padding:28px; color:var(--text-muted);">ยังไม่มีชุดข้อสอบหรือเฉลยที่บันทึกไว้สำหรับวิชานี้</td></tr>
                <?php else: ?>
                    <?php foreach ($savedSets as $ks): ?>
                        <?php
                        $ansArr = array_filter(explode(',', (string)$ks['answers_csv']), 'strlen');
                        $preview = [];
                        foreach (array_slice($ansArr, 0, 20) as $i => $aVal) {
                            $preview[] = ($i + 1) . '.' . ($choiceThai[(int)$aVal] ?? $aVal) . '(' . (int)$aVal . ')';
                        }
                        $meta = json_decode((string)$ks['question_order_json'], true);
                        $hasPaperItems = is_array($meta) && !empty($meta['items']);
                        ?>
                        <tr>
                            <td class="text-center"><strong style="font-size:15px; color:var(--primary);">ชุดที่ <?= (int)$ks['test_set'] ?></strong></td>
                            <td class="text-center"><strong><?= (int)$ks['total_questions'] ?></strong> ข้อ</td>
                            <td style="font-size:12.5px; color:var(--text-muted);"><?= e(implode('  ', $preview)) ?><?= count($ansArr) > 20 ? ' ...' : '' ?></td>
                            <td class="text-center">
                                <span class="badge <?= $hasPaperItems ? 'badge-published' : 'badge-fair' ?>">
                                    <?= $hasPaperItems ? 'สุ่มจากคลัง' : 'เฉลยกรอกเอง' ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:center;">
                                    <?php if ($hasPaperItems): ?>
                                        <a href="exam_paper_print.php?es_id=<?= $esId ?>&set=<?= (int)$ks['test_set'] ?>&cover=1" target="_blank" class="btn btn-primary btn-sm">
                                            <?= svg_icon('print', 13) ?> พิมพ์ข้อสอบ
                                        </a>
                                    <?php endif; ?>
                                    <a href="exam_paper_print.php?es_id=<?= $esId ?>&set=<?= (int)$ks['test_set'] ?>&mode=key" target="_blank" class="btn btn-secondary btn-sm">
                                        <?= svg_icon('key', 13) ?> เฉลย
                                    </a>
                                    <form method="post" action="exam_paper.php?es_id=<?= $esId ?>" style="display:inline;" onsubmit="return confirm('ยืนยันลบชุดที่ <?= (int)$ks['test_set'] ?> ?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_set">
                                        <input type="hidden" name="test_set" value="<?= (int)$ks['test_set'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 13) ?></button>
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

<?php render_teacher_layout_end(); ?>
