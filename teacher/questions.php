<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/spreadsheet.php';

$teacher  = require_teacher('../');
$pdo      = db();
$assigned = get_teacher_assigned_subjects((string)$teacher['teacher_code']);

// ดาวน์โหลดเทมเพลตข้อสอบ Excel
if (isset($_GET['template']) && $_GET['template'] === 'questions') {
    StSpreadsheet::downloadXlsx('template_questions.xlsx', [[
        'name'    => 'คลังข้อสอบ',
        'headers' => ['ข้อที่', 'โจทย์คำถาม', 'ตัวเลือก ก', 'ตัวเลือก ข', 'ตัวเลือก ค', 'ตัวเลือก ง', 'เฉลย (1-4 หรือ ก-ง)'],
        'rows'    => [
            ['1', 'ข้อใดต่อไปนี้เป็นคำราชาศัพท์ที่ถูกต้อง', 'ทรงพระบรรทม', 'ทรงบรรทม', 'บรรทม', 'ทรงเสวยพระกระยาหาร', '3'],
            ['2', 'ผลลัพธ์ของ 12 x 12 เท่ากับข้อใด', '124', '134', '144', '154', 'ค'],
        ],
        'widths'  => [10, 44, 22, 22, 22, 22, 22],
    ]]);
}

$esId = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$activeSubject = resolve_teacher_exam_subject($esId, $teacher);

if (!$activeSubject) {
    set_flash('info', 'กรุณาเปิดชุดข้อสอบและกำหนดจำนวนข้อสอบของรายวิชาที่ท่านสอนก่อนเริ่มเพิ่มข้อสอบในคลัง');
    redirect('exam_submit.php');
}

$esId        = (int)$activeSubject['id'];
$subjectCode = (string)$activeSubject['subject_code'];
$now         = date('Y-m-d H:i:s');

// ส่งออกคลังข้อสอบเป็น Excel
if (isset($_GET['export']) && $_GET['export'] === 'questions') {
    $qExp = $pdo->prepare('SELECT question_no, question_text, choice1, choice2, choice3, choice4, correct_answer FROM questions WHERE subject_code = :c ORDER BY question_no ASC, id ASC');
    $qExp->execute([':c' => $subjectCode]);
    $rows = [];
    foreach ($qExp->fetchAll() as $r) {
        $rows[] = [$r['question_no'], $r['question_text'], $r['choice1'], $r['choice2'], $r['choice3'], $r['choice4'], $r['correct_answer']];
    }
    StSpreadsheet::downloadXlsx('questions_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $subjectCode) . '.xlsx', [[
        'name'    => 'คลังข้อสอบ',
        'headers' => ['ข้อที่', 'โจทย์คำถาม', 'ตัวเลือก ก', 'ตัวเลือก ข', 'ตัวเลือก ค', 'ตัวเลือก ง', 'เฉลย (1-4)'],
        'rows'    => $rows,
        'widths'  => [10, 44, 22, 22, 22, 22, 14],
    ]]);
}

function parse_choice_answer(string $raw): int
{
    $t = trim($raw);
    $v = function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t);
    if ($v === '1' || $v === 'ก' || $v === 'a') return 1;
    if ($v === '2' || $v === 'ข' || $v === 'b') return 2;
    if ($v === '3' || $v === 'ค' || $v === 'c') return 3;
    if ($v === '4' || $v === 'ง' || $v === 'd') return 4;
    return 0;
}

function save_protected_question_image(array $file): array
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'file' => null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'อัปโหลดรูปภาพประกอบไม่สำเร็จ'];
    }
    if ($file['size'] > 4194304) {
        return ['ok' => false, 'error' => 'รูปภาพประกอบต้องมีขนาดไม่เกิน 4 MB'];
    }
    $info = @getimagesize($file['tmp_name']);
    if ($info === false) {
        return ['ok' => false, 'error' => 'ไฟล์ที่เลือกไม่ใช่รูปภาพที่ถูกต้อง'];
    }
    $mimeMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = $info['mime'] ?? '';
    if (!isset($mimeMap[$mime])) {
        return ['ok' => false, 'error' => 'รองรับเฉพาะ JPG, PNG, WEBP หรือ GIF'];
    }

    $dir = ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'exam_media';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $filename = 'qimg_' . date('YmdHis') . '_' . bin2hex(random_bytes(5)) . '.' . $mimeMap[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . DIRECTORY_SEPARATOR . $filename)) {
        return ['ok' => false, 'error' => 'ไม่สามารถบันทึกรูปภาพลง data/exam_media/ ได้'];
    }
    return ['ok' => true, 'file' => $filename];
}

// ===================== จัดการ POST (เพิ่ม / แก้ไข / ลบ / นำเข้า Excel) =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('questions.php?es_id=' . $esId);
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_question') {
        $qId    = (int)($_POST['question_id'] ?? 0);
        $qNo    = max(1, (int)($_POST['question_no'] ?? 1));
        $qText  = trim((string)($_POST['question_text'] ?? ''));
        $c1     = trim((string)($_POST['choice1'] ?? ''));
        $c2     = trim((string)($_POST['choice2'] ?? ''));
        $c3     = trim((string)($_POST['choice3'] ?? ''));
        $c4     = trim((string)($_POST['choice4'] ?? ''));
        $ans    = (int)($_POST['correct_answer'] ?? 1);
        $rmImg  = !empty($_POST['remove_image']);

        if ($qText === '' || $c1 === '' || $c2 === '' || $c3 === '' || $c4 === '' || $ans < 1 || $ans > 4) {
            set_flash('error', 'กรุณากรอกโจทย์ ตัวเลือก ก–ง และเลือกข้อที่ถูกต้องให้ครบถ้วน');
            redirect('questions.php?es_id=' . $esId . ($qId > 0 ? '&edit=' . $qId : ''));
        }

        $imgFile = '';
        if ($qId > 0) {
            $oldStmt = $pdo->prepare('SELECT image_file FROM questions WHERE id = :id AND subject_code = :c LIMIT 1');
            $oldStmt->execute([':id' => $qId, ':c' => $subjectCode]);
            $imgFile = (string)($oldStmt->fetchColumn() ?: '');
            if ($rmImg && $imgFile !== '') {
                @unlink(ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'exam_media' . DIRECTORY_SEPARATOR . basename($imgFile));
                $imgFile = '';
            }
        }

        if (isset($_FILES['question_image']) && $_FILES['question_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $up = save_protected_question_image($_FILES['question_image']);
            if (!$up['ok']) {
                set_flash('error', $up['error']);
                redirect('questions.php?es_id=' . $esId . ($qId > 0 ? '&edit=' . $qId : ''));
            }
            if ($up['file'] !== null) {
                if ($imgFile !== '') {
                    @unlink(ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'exam_media' . DIRECTORY_SEPARATOR . basename($imgFile));
                }
                $imgFile = $up['file'];
            }
        }

        if ($qId > 0) {
            $upd = $pdo->prepare('
                UPDATE questions
                SET question_no = :no, question_text = :qt, choice1 = :c1, choice2 = :c2, choice3 = :c3, choice4 = :c4,
                    correct_answer = :ans, image_file = :img, updated_at = :t
                WHERE id = :id AND subject_code = :sc
            ');
            $upd->execute([
                ':no' => $qNo, ':qt' => $qText, ':c1' => $c1, ':c2' => $c2, ':c3' => $c3, ':c4' => $c4,
                ':ans' => $ans, ':img' => $imgFile, ':t' => $now, ':id' => $qId, ':sc' => $subjectCode,
            ]);
            set_flash('success', "แก้ไขข้อสอบข้อที่ {$qNo} เรียบร้อยแล้ว");
        } else {
            $ins = $pdo->prepare('
                INSERT INTO questions (subject_code, question_no, question_text, choice1, choice2, choice3, choice4, correct_answer, image_file, created_by, updated_at)
                VALUES (:sc, :no, :qt, :c1, :c2, :c3, :c4, :ans, :img, :by, :t)
            ');
            $ins->execute([
                ':sc' => $subjectCode, ':no' => $qNo, ':qt' => $qText, ':c1' => $c1, ':c2' => $c2, ':c3' => $c3, ':c4' => $c4,
                ':ans' => $ans, ':img' => $imgFile, ':by' => (string)$teacher['teacher_code'], ':t' => $now,
            ]);
            set_flash('success', "เพิ่มข้อสอบข้อที่ {$qNo} ลงคลังเรียบร้อยแล้ว");
        }
    } elseif ($action === 'delete_question') {
        $qId = (int)($_POST['question_id'] ?? 0);
        if ($qId > 0) {
            $old = $pdo->prepare('SELECT image_file FROM questions WHERE id = :id AND subject_code = :sc LIMIT 1');
            $old->execute([':id' => $qId, ':sc' => $subjectCode]);
            $oldImg = (string)($old->fetchColumn() ?: '');
            if ($oldImg !== '') {
                @unlink(ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'exam_media' . DIRECTORY_SEPARATOR . basename($oldImg));
            }
            $pdo->prepare('DELETE FROM questions WHERE id = :id AND subject_code = :sc')->execute([':id' => $qId, ':sc' => $subjectCode]);
            set_flash('success', 'ลบข้อสอบออกจากคลังเรียบร้อยแล้ว');
        }
    } elseif ($action === 'renumber_questions') {
        $all = $pdo->prepare('SELECT id FROM questions WHERE subject_code = :sc ORDER BY question_no ASC, id ASC');
        $all->execute([':sc' => $subjectCode]);
        $pdo->beginTransaction();
        $upd = $pdo->prepare('UPDATE questions SET question_no = :no WHERE id = :id');
        $n = 1;
        foreach ($all->fetchAll() as $row) {
            $upd->execute([':no' => $n++, ':id' => (int)$row['id']]);
        }
        $pdo->commit();
        set_flash('success', 'จัดเรียงเลขข้อใหม่ 1 ถึง ' . ($n - 1) . ' เรียบร้อยแล้ว');
    } elseif ($action === 'import_questions') {
        if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
            set_flash('error', 'กรุณาเลือกไฟล์ Excel (.xlsx) หรือ CSV ก่อนนำเข้า');
            redirect('questions.php?es_id=' . $esId);
        }
        $parsed = StSpreadsheet::readFile((string)$_FILES['excel_file']['tmp_name'], (string)$_FILES['excel_file']['name']);
        if (!$parsed['ok']) {
            set_flash('error', $parsed['error']);
            redirect('questions.php?es_id=' . $esId);
        }

        $maxNoStmt = $pdo->prepare('SELECT COALESCE(MAX(question_no), 0) FROM questions WHERE subject_code = :sc');
        $maxNoStmt->execute([':sc' => $subjectCode]);
        $nextNo = (int)$maxNoStmt->fetchColumn() + 1;

        $count = 0;
        $pdo->beginTransaction();
        $ins = $pdo->prepare('
            INSERT INTO questions (subject_code, question_no, question_text, choice1, choice2, choice3, choice4, correct_answer, image_file, created_by, updated_at)
            VALUES (:sc, :no, :qt, :c1, :c2, :c3, :c4, :ans, \'\', :by, :t)
        ');
        foreach ($parsed['rows'] as $idx => $r) {
            $col0 = trim((string)($r[0] ?? ''));
            $qt   = trim((string)($r[1] ?? ''));
            $c1   = trim((string)($r[2] ?? ''));
            $c2   = trim((string)($r[3] ?? ''));
            $c3   = trim((string)($r[4] ?? ''));
            $c4   = trim((string)($r[5] ?? ''));
            $ans  = parse_choice_answer((string)($r[6] ?? ''));

            if ($idx === 0 && (stripos($col0, 'ข้อ') !== false || stripos($qt, 'โจทย์') !== false || stripos($qt, 'question') !== false)) {
                continue;
            }
            if ($qt === '' || $c1 === '' || $c2 === '' || $c3 === '' || $c4 === '' || $ans < 1) {
                continue;
            }
            $no = ctype_digit($col0) && (int)$col0 > 0 ? (int)$col0 : $nextNo++;
            if ($no >= $nextNo) {
                $nextNo = $no + 1;
            }
            $ins->execute([
                ':sc' => $subjectCode, ':no' => $no, ':qt' => $qt, ':c1' => $c1, ':c2' => $c2, ':c3' => $c3, ':c4' => $c4,
                ':ans' => $ans, ':by' => (string)$teacher['teacher_code'], ':t' => $now,
            ]);
            $count++;
        }
        $pdo->commit();
        set_flash('success', "นำเข้าข้อสอบลงคลังวิชานี้สำเร็จ {$count} ข้อ");
    }

    redirect('questions.php?es_id=' . $esId);
}

// โหลดข้อสอบทั้งหมดของวิชานี้
$qStmt = $pdo->prepare('SELECT * FROM questions WHERE subject_code = :sc ORDER BY question_no ASC, id ASC');
$qStmt->execute([':sc' => $subjectCode]);
$questions = $qStmt->fetchAll();

$nextQuestionNo = 1;
foreach ($questions as $qr) {
    if ((int)$qr['question_no'] >= $nextQuestionNo) {
        $nextQuestionNo = (int)$qr['question_no'] + 1;
    }
}

$editQ = null;
if (!empty($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    foreach ($questions as $qr) {
        if ((int)$qr['id'] === $editId) {
            $editQ = $qr;
            break;
        }
    }
}

$choiceThai = [1 => 'ก', 2 => 'ข', 3 => 'ค', 4 => 'ง'];

render_teacher_layout_start('คลังข้อสอบปรนัย', 'questions', $activeSubject);
?>

<!-- แถบเลือกรายวิชาที่สอน -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <form method="get" action="questions.php" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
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
            <a href="exam_paper.php?es_id=<?= $esId ?>" class="btn btn-primary btn-sm">
                <?= svg_icon('shuffle', 14) ?> ไปขั้นถัดไป: สร้างชุดข้อสอบ &amp; เฉลย
            </a>
        </div>
    </div>
</div>

<!-- ฟอร์มเพิ่ม/แก้ไขข้อสอบ + นำเข้า Excel -->
<div class="form-grid-2" style="margin-bottom:22px; align-items:start;">
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon($editQ ? 'edit' : 'plus', 18) ?> <?= $editQ ? 'แก้ไขข้อสอบข้อที่ ' . (int)$editQ['question_no'] : 'เพิ่มข้อสอบใหม่ (ข้อที่ ' . $nextQuestionNo . ')' ?></h2>
            <?php if ($editQ): ?>
                <a href="questions.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm">ยกเลิกแก้ไข</a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <form method="post" action="questions.php?es_id=<?= $esId ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_question">
                <input type="hidden" name="question_id" value="<?= (int)($editQ['id'] ?? 0) ?>">

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ข้อที่ *</label>
                        <input type="number" name="question_no" class="form-control" min="1" required value="<?= (int)($editQ['question_no'] ?? $nextQuestionNo) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">คำตอบที่ถูกต้อง (เฉลย) *</label>
                        <select name="correct_answer" class="form-control" required>
                            <?php $curAns = (int)($editQ['correct_answer'] ?? 1); ?>
                            <option value="1" <?= $curAns === 1 ? 'selected' : '' ?>>ข้อ ก (1)</option>
                            <option value="2" <?= $curAns === 2 ? 'selected' : '' ?>>ข้อ ข (2)</option>
                            <option value="3" <?= $curAns === 3 ? 'selected' : '' ?>>ข้อ ค (3)</option>
                            <option value="4" <?= $curAns === 4 ? 'selected' : '' ?>>ข้อ ง (4)</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">โจทย์คำถาม *</label>
                    <textarea name="question_text" class="form-control" rows="3" required placeholder="พิมพ์โจทย์ข้อสอบที่นี่..."><?= e($editQ['question_text'] ?? '') ?></textarea>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ตัวเลือก ก *</label>
                        <input type="text" name="choice1" class="form-control" required value="<?= e($editQ['choice1'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">ตัวเลือก ข *</label>
                        <input type="text" name="choice2" class="form-control" required value="<?= e($editQ['choice2'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ตัวเลือก ค *</label>
                        <input type="text" name="choice3" class="form-control" required value="<?= e($editQ['choice3'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">ตัวเลือก ง *</label>
                        <input type="text" name="choice4" class="form-control" required value="<?= e($editQ['choice4'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">รูปภาพประกอบโจทย์ (เก็บในพื้นที่ปิดกั้นสิทธิ์ เฉพาะครูเข้าถึงได้)</label>
                    <input type="file" name="question_image" class="form-control" accept="image/*">
                    <?php if (!empty($editQ['image_file'])): ?>
                        <div style="margin-top:8px; display:flex; align-items:center; gap:12px;">
                            <img src="media.php?file=<?= rawurlencode((string)$editQ['image_file']) ?>" alt="ภาพประกอบข้อสอบ" style="height:64px; border-radius:6px; border:1px solid var(--border);">
                            <label class="checkbox-row" style="margin:0;">
                                <input type="checkbox" name="remove_image" value="1">
                                <span>ลบรูปภาพประกอบนี้</span>
                            </label>
                        </div>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn btn-success">
                    <?= svg_icon('save', 16) ?> <?= $editQ ? 'บันทึกการแก้ไขข้อสอบ' : 'บันทึกข้อสอบลงคลัง' ?>
                </button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('excel', 18) ?> นำเข้า / ส่งออกคลังข้อสอบด้วย Excel</h2>
        </div>
        <div class="card-body">
            <div class="alert alert-info" style="font-size:13px; margin-bottom:14px;">
                <?= svg_icon('shield', 16) ?>
                <div>ข้อสอบและรูปภาพประกอบทั้งหมดถูกเก็บอย่างปลอดภัยและเข้าถึงได้เฉพาะบัญชีครูเจ้าของวิชาและฝ่ายวิชาการเท่านั้น นักเรียนไม่สามารถเปิดดูได้</div>
            </div>
            <p style="margin:0 0 10px; font-size:13.5px; color:var(--text-muted);">
                คอลัมน์ในไฟล์ Excel: <strong>ข้อที่ | โจทย์คำถาม | ตัวเลือก ก | ตัวเลือก ข | ตัวเลือก ค | ตัวเลือก ง | เฉลย (1–4 หรือ ก–ง)</strong>
            </p>
            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px;">
                <a href="questions.php?template=questions" class="btn btn-secondary btn-sm">
                    <?= svg_icon('download', 14) ?> ดาวน์โหลดเทมเพลตข้อสอบ (.xlsx)
                </a>
                <a href="questions.php?es_id=<?= $esId ?>&export=questions" class="btn btn-secondary btn-sm">
                    <?= svg_icon('excel', 14) ?> ส่งออกคลังข้อสอบวิชานี้
                </a>
            </div>
            <form method="post" action="questions.php?es_id=<?= $esId ?>" enctype="multipart/form-data" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="import_questions">
                <input type="file" name="excel_file" class="form-control" accept=".xlsx,.csv" required style="flex:1; min-width:180px;">
                <button type="submit" class="btn btn-primary btn-sm">
                    <?= svg_icon('upload', 15) ?> นำเข้าข้อสอบ
                </button>
            </form>
        </div>
    </div>
</div>

<!-- ตารางรายการข้อสอบทั้งหมดในคลัง -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('book', 18) ?> ข้อสอบในคลังวิชา <?= e($subjectCode) ?> (ทั้งหมด <?= count($questions) ?> ข้อ / เป้าหมายสอบ <?= (int)$activeSubject['total_questions'] ?> ข้อ)</h2>
        <?php if (!empty($questions)): ?>
            <form method="post" action="questions.php?es_id=<?= $esId ?>" style="display:inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="renumber_questions">
                <button type="submit" class="btn btn-secondary btn-sm">จัดเรียงเลขข้อ 1..<?= count($questions) ?></button>
            </form>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="text-center" style="width:65px;">ข้อ</th>
                    <th>โจทย์และตัวเลือก</th>
                    <th class="text-center" style="width:90px;">เฉลย</th>
                    <th class="text-center" style="width:155px;">จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($questions)): ?>
                    <tr><td colspan="4" class="text-center" style="padding:32px; color:var(--text-muted);">ยังไม่มีข้อสอบในคลังวิชานี้ เพิ่มข้อสอบด้านบนหรือนำเข้าจาก Excel ได้ทันที</td></tr>
                <?php else: ?>
                    <?php foreach ($questions as $qr): ?>
                        <?php $ansNum = (int)$qr['correct_answer']; ?>
                        <tr>
                            <td class="text-center"><strong><?= (int)$qr['question_no'] ?></strong></td>
                            <td>
                                <div style="font-weight:600; color:var(--text); margin-bottom:6px;"><?= nl2br(e($qr['question_text'])) ?></div>
                                <?php if (!empty($qr['image_file'])): ?>
                                    <div style="margin-bottom:6px;">
                                        <img src="media.php?file=<?= rawurlencode((string)$qr['image_file']) ?>" alt="ภาพประกอบ" style="max-height:90px; border-radius:6px; border:1px solid var(--border);">
                                    </div>
                                <?php endif; ?>
                                <div style="display:grid; grid-template-columns:repeat(2, 1fr); gap:4px 14px; font-size:13px; color:var(--text-muted);">
                                    <div style="<?= $ansNum === 1 ? 'color:var(--success); font-weight:700;' : '' ?>">ก. <?= e($qr['choice1']) ?></div>
                                    <div style="<?= $ansNum === 2 ? 'color:var(--success); font-weight:700;' : '' ?>">ข. <?= e($qr['choice2']) ?></div>
                                    <div style="<?= $ansNum === 3 ? 'color:var(--success); font-weight:700;' : '' ?>">ค. <?= e($qr['choice3']) ?></div>
                                    <div style="<?= $ansNum === 4 ? 'color:var(--success); font-weight:700;' : '' ?>">ง. <?= e($qr['choice4']) ?></div>
                                </div>
                            </td>
                            <td class="text-center">
                                <span class="badge badge-excellent"><?= e($choiceThai[$ansNum] ?? (string)$ansNum) ?> (<?= $ansNum ?>)</span>
                            </td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:6px;">
                                    <a href="questions.php?es_id=<?= $esId ?>&edit=<?= (int)$qr['id'] ?>" class="btn btn-secondary btn-sm">
                                        <?= svg_icon('edit', 14) ?> แก้ไข
                                    </a>
                                    <form method="post" action="questions.php?es_id=<?= $esId ?>" style="display:inline;" onsubmit="return confirm('ยืนยันลบข้อสอบข้อที่ <?= (int)$qr['question_no'] ?> ?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_question">
                                        <input type="hidden" name="question_id" value="<?= (int)$qr['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 14) ?></button>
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
