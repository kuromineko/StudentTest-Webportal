<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$teacher  = require_teacher('../');
$pdo      = db();
$assigned = get_teacher_assigned_subjects((string)$teacher['teacher_code']);

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$activeSubject = resolve_teacher_exam_subject($esId, $teacher);

if (!$activeSubject) {
    set_flash('warning', 'ยังไม่มีรายวิชาที่ได้รับมอบหมายให้คุณ กรุณาติดต่อฝ่ายวิชาการ');
    redirect('index.php');
}

$esId        = (int)$activeSubject['id'];
$projectId   = (int)$activeSubject['portal_project_id'];
$subjectCode = (string)$activeSubject['subject_code'];
$classLevel  = (string)$activeSubject['class_level'];
$totalQ      = max(1, min(100, (int)$activeSubject['total_questions'] ?: 50));
$totalCols   = max(1, (int)ceil($totalQ / 25));

// โหลดชุดเฉลยทั้งหมดของวิชานี้
$kStmt = $pdo->prepare('SELECT test_set, answers_csv, total_questions FROM answer_keys WHERE portal_project_id = :pid AND subject_code = :sc AND class_level = :lvl ORDER BY test_set ASC');
$kStmt->execute([':pid' => $projectId, ':sc' => $subjectCode, ':lvl' => $classLevel]);
$answerKeysMap = [];
foreach ($kStmt->fetchAll() as $kr) {
    $parts = array_values(array_filter(array_map('trim', explode(',', (string)$kr['answers_csv'])), 'strlen'));
    $arr   = [];
    foreach ($parts as $tok) {
        $lt = function_exists('mb_strtolower') ? mb_strtolower($tok, 'UTF-8') : strtolower($tok);
        if ($lt === '1' || $lt === 'ก' || $lt === 'a') {
            $arr[] = 1;
        } elseif ($lt === '2' || $lt === 'ข' || $lt === 'b') {
            $arr[] = 2;
        } elseif ($lt === '3' || $lt === 'ค' || $lt === 'c') {
            $arr[] = 3;
        } elseif ($lt === '4' || $lt === 'ง' || $lt === 'd') {
            $arr[] = 4;
        } else {
            $arr[] = (int)$tok;
        }
    }
    if (!empty($arr)) {
        $answerKeysMap[(int)$kr['test_set']] = $arr;
    }
}

// โหลดรายชื่อนักเรียนในระดับชั้น + คะแนนปัจจุบัน
$stuStmt = $pdo->prepare("
    SELECT st.student_id, st.student_name, st.level, st.room, er.score, er.imported_at
    FROM students st
    LEFT JOIN exam_results er
        ON er.portal_project_id = :pid AND er.subject_code = :sc AND er.student_id = st.student_id
    WHERE (:lvl = '' OR st.level = :lvl2)
    ORDER BY CAST(st.room AS INTEGER), st.room, st.student_id ASC
");
$stuStmt->execute([':pid' => $projectId, ':sc' => $subjectCode, ':lvl' => $classLevel, ':lvl2' => $classLevel]);
$classStudents = $stuStmt->fetchAll();

$studentLookup = [];
$gradedSoFar   = 0;
foreach ($classStudents as $cs) {
    $sid = (string)$cs['student_id'];
    $studentLookup[$sid] = [
        'id'   => $sid,
        'name' => (string)$cs['student_name'],
        'room' => $cs['level'] . ($cs['room'] !== '' ? '/' . $cs['room'] : ''),
    ];
    // Also map 5-digit suffix for 5-digit OMR grid matching
    $dOnly = preg_replace('/\D+/', '', $sid);
    if ($dOnly !== '') {
        $pad5 = str_pad(substr($dOnly, -5), 5, '0', STR_PAD_LEFT);
        if (!isset($studentLookup[$pad5])) {
            $studentLookup[$pad5] = $studentLookup[$sid];
        }
    }
    if ($cs['score'] !== null) {
        $gradedSoFar++;
    }
}

$omrJsVer = (string)(@filemtime(ST_ROOT . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'omr_engine.js') ?: '1');

render_teacher_layout_start('ตรวจข้อสอบ OMR อัตโนมัติ (Browser CV)', 'omr_grader', $activeSubject);
?>

<!-- แถบเลือกรายวิชา + สถานะความคืบหน้า -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <form method="get" action="omr_grader.php" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <label class="form-label" style="margin:0;">รายวิชาที่ตรวจ:</label>
            <select name="es_id" class="form-control" style="width:auto; min-width:270px;" onchange="this.form.submit()">
                <?php foreach ($assigned as $a): ?>
                    <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === $esId ? 'selected' : '' ?>>
                        <?= e($a['subject_code']) ?> <?= e($a['subject_name']) ?> (<?= e($a['class_level']) ?> — <?= e($a['project_name']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <span class="badge badge-published" style="padding:6px 12px; font-size:13px;">
                บันทึกคะแนนแล้ว <strong id="liveGradedCount"><?= $gradedSoFar ?></strong> / <?= count($classStudents) ?> คน
            </span>
            <a href="score_report.php?es_id=<?= $esId ?>" class="btn btn-primary btn-sm">
                <?= svg_icon('chart', 14) ?> ดูรายงานผลคะแนน
            </a>
        </div>
    </div>
</div>

<?php if (empty($answerKeysMap)): ?>
    <div class="alert alert-warning" style="margin-bottom:18px;">
        <?= svg_icon('alert', 18) ?>
        <div>
            <strong>ยังไม่มีเฉลยข้อสอบสำหรับวิชานี้!</strong> กรุณาไปที่
            <a href="exam_paper.php?es_id=<?= $esId ?>" style="color:var(--primary); font-weight:700; text-decoration:underline;">เมนู 3. สร้างชุดข้อสอบ &amp; เฉลย</a>
            เพื่อสร้างชุดข้อสอบหรือกรอกเฉลยก่อนเริ่มตรวจ OMR (หรือสามารถกรอกคะแนนด้วยตนเองในตารางด้านล่างได้)
        </div>
    </div>
<?php endif; ?>

<div class="form-grid-2" style="margin-bottom:22px; align-items:start;">
    <!-- ฝั่งซ้าย: แผงควบคุมการสแกน (อัปโหลดภาพเป็นชุด / กล้องมือถือ-Webcam) -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('camera', 18) ?> แผงตรวจข้อสอบ OMR อัตโนมัติ</h2>
            <span class="badge badge-fair">เฉลยพร้อม <?= count($answerKeysMap) ?> ชุด</span>
        </div>
        <div class="card-body">
            <!-- ตั้งค่าการสแกน -->
            <div class="form-grid-2" style="margin-bottom:12px;">
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">แบบกระดาษคำตอบที่ใช้พิมพ์ (ข้อสอบจริง <?= $totalQ ?> ข้อ)</label>
                    <select id="omrSheetQuestions" class="form-control">
                        <option value="<?= $totalQ ?>">ตามจำนวนข้อจริง (<?= $totalQ ?> ข้อ · <?= $totalCols ?> คอลัมน์)</option>
                        <?php foreach ([10 => '1 คอลัมน์', 20 => '1 คอลัมน์', 25 => '1 คอลัมน์เต็ม', 50 => '2 คอลัมน์', 80 => '4 คอลัมน์', 100 => '4 คอลัมน์เต็มแผ่น'] as $optQ => $optDesc): ?>
                            <?php if ($optQ >= $totalQ && $optQ !== $totalQ): ?>
                                <option value="<?= $optQ ?>">แบบ <?= $optQ ?> ข้อ (<?= $optDesc ?>)</option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <option value="custom">กำหนดเอง (1–100 ข้อ)</option>
                    </select>
                    <div id="omrCustomSheetWrap" style="display:none; align-items:center; gap:6px; margin-top:6px;">
                        <input type="number" id="omrCustomSheetQ" class="form-control" min="<?= $totalQ ?>" max="100" value="<?= max($totalQ, 25) ?>" style="width:92px; padding:4px 8px;">
                        <span id="omrCustomSheetHint" style="font-size:12px; color:var(--text-muted);">ข้อ (<?= max(1, (int)ceil(max($totalQ, 25) / 25)) ?> คอลัมน์)</span>
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">ความไวในการอ่านรอยฝน: <strong id="thrValLabel">0.28</strong></label>
                    <input type="range" id="omrThreshold" min="0.16" max="0.46" step="0.01" value="0.28" style="width:100%; margin-top:8px;">
                </div>
            </div>

            <label class="checkbox-row" style="margin-bottom:14px;">
                <input type="checkbox" id="omrAutoSave">
                <span><strong>บันทึกคะแนนอัตโนมัติ (Auto-Save)</strong> เมื่ออ่านรหัสนักเรียนตรงทะเบียนและไม่ซ้ำ (เหมาะสำหรับสแกนเป็นชุดจำนวนมาก)</span>
            </label>

            <!-- ปุ่มสลับโหมด ไฟล์ภาพ vs กล้องสด -->
            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px;">
                <label class="btn btn-primary" style="cursor:pointer; flex:1;">
                    <?= svg_icon('upload', 16) ?> เลือกภาพกระดาษคำตอบ (เลือกหลายไฟล์ได้)
                    <input type="file" id="omrFileInput" accept="image/*" multiple style="display:none;">
                </label>
                <button type="button" id="btnStartCamera" class="btn btn-success" style="flex:1;">
                    <?= svg_icon('camera', 16) ?> เปิดกล้องมือถือ / Webcam
                </button>
            </div>

            <!-- กล่องกล้องสด (ซ่อนจนกว่าจะกดเปิดกล้อง) -->
            <div id="cameraPanel" style="display:none; margin-bottom:14px;">
                <div style="position:relative; background:#0F172A; border-radius:8px; overflow:hidden; margin-bottom:10px;">
                    <video id="omrVideo" autoplay playsinline muted style="width:100%; display:block; max-height:360px; object-fit:contain;"></video>
                    <div style="position:absolute; inset:8% 12%; border:2px dashed #22C55E; border-radius:6px; pointer-events:none; box-shadow:0 0 0 9999px rgba(0,0,0,0.22);"></div>
                    <div style="position:absolute; bottom:8px; left:0; right:0; text-align:center; color:#FEF08A; font-size:12px; font-weight:700; text-shadow:0 1px 3px #000;">
                        ถ่ายภาพให้เห็นกรอบตารางทั้ง 3 ส่วน (หัวกระดาษ, คำแนะนำ, ข้อสอบ) ชัดเจนทั้งหน้า
                    </div>
                </div>
                <div style="display:flex; gap:8px;">
                    <button type="button" id="btnCaptureScan" class="btn btn-accent" style="flex:1;">
                        <?= svg_icon('camera', 16) ?> ถ่ายภาพและตรวจทันที
                    </button>
                    <button type="button" id="btnStopCamera" class="btn btn-danger">ปิดกล้อง</button>
                </div>
            </div>

            <!-- สถานะและผลการอ่านแผ่นล่าสุด -->
            <div id="scanStatusBox" class="alert alert-info" style="font-size:13.5px; margin-bottom:14px;">
                <?= svg_icon('info', 17) ?>
                <div>พร้อมตรวจข้อสอบ OMR มาตรฐานเดียวกับ Desktop — ใช้ได้ทั้งกระดาษที่พิมพ์จากเว็บและจากโปรแกรม Desktop (ประมวลผลบนเบราว์เซอร์ 100%)</div>
            </div>

            <!-- ฟอร์มตรวจสอบและยืนยันบันทึกคะแนนของแผ่นล่าสุด -->
            <div id="scanResultPanel" style="display:none; padding:14px; background:var(--surface-soft); border:1px solid var(--border); border-radius:8px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; flex-wrap:wrap; gap:8px;">
                    <strong style="color:var(--primary); font-size:15px;">ผลการตรวจแผ่นล่าสุด</strong>
                    <span id="scanScoreBig" class="badge badge-excellent" style="font-size:16px; padding:5px 14px;">0 / <?= $totalQ ?></span>
                </div>

                <div class="form-grid-2" style="margin-bottom:10px;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">รหัสนักเรียน (แก้ไขได้หากฝนไม่ชัด)</label>
                        <input type="text" id="resStudentId" class="form-control">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">คะแนนที่ได้ (เต็ม <?= $totalQ ?>)</label>
                        <input type="number" id="resScore" class="form-control" min="0" max="<?= $totalQ ?>" step="0.5">
                    </div>
                </div>
                <div id="resStudentInfo" style="font-size:13px; color:var(--text-muted); margin-bottom:10px;"></div>
                <div id="resDetailStats" style="font-size:12.5px; color:var(--text-muted); margin-bottom:12px;"></div>

                <div style="display:flex; gap:8px;">
                    <button type="button" id="btnSaveScanScore" class="btn btn-success" style="flex:1;">
                        <?= svg_icon('save', 16) ?> บันทึกคะแนนลงฐานข้อมูล
                    </button>
                    <button type="button" id="btnRescanLast" class="btn btn-secondary">
                        ตรวจซ้ำ (ปรับความไว)
                    </button>
                </div>
            </div>

            <!-- Log การตรวจในรอบนี้ -->
            <div id="batchLogWrap" style="display:none; margin-top:14px;">
                <div style="font-weight:700; font-size:13px; color:var(--primary); margin-bottom:6px;">บันทึกผลการสแกนล่าสุด:</div>
                <div id="batchLogList" style="max-height:170px; overflow-y:auto; font-size:12.5px; border:1px solid var(--border); border-radius:6px; padding:8px; background:#fff;"></div>
            </div>
        </div>
    </div>

    <!-- ฝั่งขวา: ภาพกระดาษคำตอบหลังปรับมุมและวงกลมตรวจคำตอบ -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('eye', 18) ?> ภาพผลการตรวจ OMR (วงสีเขียว=ถูก · สีแดง=ผิด · สีส้ม=ซ้ำ/เว้นว่าง)</h2>
        </div>
        <div class="card-body" style="background:#0F172A; min-height:480px; display:flex; align-items:center; justify-content:center; padding:14px;">
            <div id="previewEmpty" style="text-align:center; color:#94A3B8;">
                <div style="margin-bottom:10px;"><?= svg_icon('omr', 44) ?></div>
                <div>ภาพกระดาษคำตอบที่ปรับมุมตรงและแสดงจุดตรวจคำตอบจะปรากฏที่นี่</div>
            </div>
            <img id="omrPreviewImg" src="" alt="OMR Result Preview" style="display:none; max-width:100%; max-height:660px; border-radius:4px; box-shadow:0 8px 24px rgba(0,0,0,0.45);">
        </div>
    </div>
</div>

<!-- ตารางรายชื่อนักเรียนทั้งระดับชั้น (ดูสถานะ & กรอก/แก้ไขคะแนนด้วยตนเองได้ทันที) -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('users', 18) ?> ตารางคะแนนนักเรียนชั้น <?= e($classLevel) ?> (แก้ไขหรือบันทึกด้วยตนเองได้ทันที)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:120px;">รหัสนักเรียน</th>
                    <th>ชื่อ - นามสกุล</th>
                    <th class="text-center" style="width:95px;">ห้อง</th>
                    <th class="text-center" style="width:165px;">คะแนน (เต็ม <?= $totalQ ?>)</th>
                    <th class="text-center" style="width:130px;">สถานะ</th>
                    <th class="text-center" style="width:110px;">บันทึก</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($classStudents)): ?>
                    <tr><td colspan="6" class="text-center" style="padding:26px; color:var(--text-muted);">ยังไม่มีรายชื่อนักเรียนในระดับชั้น <?= e($classLevel) ?></td></tr>
                <?php else: ?>
                    <?php foreach ($classStudents as $cs): ?>
                        <?php $hasSc = ($cs['score'] !== null); ?>
                        <tr data-stu-row="<?= e($cs['student_id']) ?>">
                            <td><strong><?= e($cs['student_id']) ?></strong></td>
                            <td><?= e($cs['student_name']) ?></td>
                            <td class="text-center"><?= e($cs['level']) ?><?= $cs['room'] !== '' ? '/' . e($cs['room']) : '' ?></td>
                            <td class="text-center">
                                <input type="number" class="form-control manual-score-input" style="width:100px; display:inline-block; text-align:center; padding:5px 8px;"
                                       min="0" max="<?= $totalQ ?>" step="0.5"
                                       data-sid="<?= e($cs['student_id']) ?>"
                                       value="<?= $hasSc ? e(format_score_num((float)$cs['score'])) : '' ?>"
                                       placeholder="-">
                            </td>
                            <td class="text-center">
                                <span class="badge stu-status-badge <?= $hasSc ? 'badge-published' : 'badge-draft' ?>">
                                    <?= $hasSc ? 'บันทึกแล้ว' : 'รอตรวจ' ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <button type="button" class="btn btn-secondary btn-sm btn-save-manual" data-sid="<?= e($cs['student_id']) ?>">
                                    <?= svg_icon('save', 13) ?> บันทึก
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="../assets/js/omr_engine.js?v=<?= e($omrJsVer) ?>"></script>
<script>
(function () {
    var CONFIG = {
        esId: <?= $esId ?>,
        totalQuestions: <?= $totalQ ?>,
        csrf: <?= json_encode(csrf_token()) ?>,
        answerKeys: <?= json_encode((object)$answerKeysMap) ?>,
        students: <?= json_encode((object)$studentLookup, JSON_UNESCAPED_UNICODE) ?>
    };

    var elSheetQ      = document.getElementById('omrSheetQuestions');
    var elCustomWrap  = document.getElementById('omrCustomSheetWrap');
    var elCustomQ     = document.getElementById('omrCustomSheetQ');
    var elCustomHint  = document.getElementById('omrCustomSheetHint');
    var elThreshold   = document.getElementById('omrThreshold');
    var elThrLabel  = document.getElementById('thrValLabel');
    var elAutoSave  = document.getElementById('omrAutoSave');
    var elFileInput = document.getElementById('omrFileInput');
    var elStatus    = document.getElementById('scanStatusBox');
    var elResultBox = document.getElementById('scanResultPanel');
    var elScoreBig  = document.getElementById('scanScoreBig');
    var elResSid    = document.getElementById('resStudentId');
    var elResScore  = document.getElementById('resScore');
    var elResInfo   = document.getElementById('resStudentInfo');
    var elResStats  = document.getElementById('resDetailStats');
    var elPrevImg   = document.getElementById('omrPreviewImg');
    var elPrevEmpty = document.getElementById('previewEmpty');
    var elBatchWrap = document.getElementById('batchLogWrap');
    var elBatchList = document.getElementById('batchLogList');
    var elLiveCount = document.getElementById('liveGradedCount');

    var lastLoadedSource = null;
    var activeStream = null;

    elThreshold.addEventListener('input', function () {
        elThrLabel.textContent = parseFloat(this.value).toFixed(2);
    });

    function updateOmrCustomHint() {
        var v = Math.max(CONFIG.totalQuestions, Math.min(100, parseInt(elCustomQ.value, 10) || CONFIG.totalQuestions));
        var cols = Math.max(1, Math.ceil(v / 25));
        elCustomHint.textContent = 'ข้อ (' + cols + ' คอลัมน์)';
    }

    elSheetQ.addEventListener('change', function () {
        if (this.value === 'custom') {
            elCustomWrap.style.display = 'flex';
            updateOmrCustomHint();
            elCustomQ.focus();
            elCustomQ.select();
        } else {
            elCustomWrap.style.display = 'none';
        }
    });

    elCustomQ.addEventListener('input', updateOmrCustomHint);

    function getSelectedSheetQ() {
        var raw = (elSheetQ.value === 'custom') ? elCustomQ.value : elSheetQ.value;
        return Math.max(CONFIG.totalQuestions, Math.min(100, parseInt(raw, 10) || CONFIG.totalQuestions));
    }

    function setStatus(type, text) {
        elStatus.className = 'alert alert-' + type;
        elStatus.innerHTML = '<div>' + text + '</div>';
    }

    function appendLog(html) {
        elBatchWrap.style.display = 'block';
        var div = document.createElement('div');
        div.style.padding = '4px 0';
        div.style.borderBottom = '1px solid #F1F5F9';
        div.innerHTML = html;
        elBatchList.insertBefore(div, elBatchList.firstChild);
    }

    function resolveStudent(rawId) {
        if (!rawId) return null;
        if (CONFIG.students[rawId]) return CONFIG.students[rawId];
        var stripped = rawId.replace(/^0+/, '');
        if (stripped && CONFIG.students[stripped]) return CONFIG.students[stripped];
        return null;
    }

    async function saveScoreToServer(sid, scoreVal, overwrite) {
        var resp = await fetch('<?= e(portal_url('omr_api.php')) ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                _csrf: CONFIG.csrf,
                es_id: CONFIG.esId,
                student_id: sid,
                score: parseFloat(scoreVal),
                overwrite: !!overwrite
            })
        });
        return await resp.json();
    }

    function updateTableRow(sid, scoreVal) {
        var row = document.querySelector('tr[data-stu-row="' + CSS.escape(sid) + '"]');
        if (!row) return;
        var inp = row.querySelector('.manual-score-input');
        var bdg = row.querySelector('.stu-status-badge');
        if (inp) inp.value = scoreVal;
        if (bdg) {
            bdg.className = 'badge stu-status-badge badge-published';
            bdg.textContent = 'บันทึกแล้ว';
        }
    }

    async function runScanOnElement(el, sourceLabel, isBatch) {
        lastLoadedSource = el;
        var printedSheetQ = getSelectedSheetQ();
        var res = StOmrEngine.scanSheet(el, {
            totalQuestions: CONFIG.totalQuestions,
            sheetQuestions: printedSheetQ,
            threshold: parseFloat(elThreshold.value),
            answerKeys: CONFIG.answerKeys
        });

        if (!res.ok) {
            setStatus('error', '<strong>' + sourceLabel + ':</strong> ' + res.error);
            appendLog('<span style="color:#DC2626;">[ไม่สำเร็จ] ' + sourceLabel + ' — ' + res.error + '</span>');
            return;
        }

        elPrevEmpty.style.display = 'none';
        elPrevImg.style.display = 'block';
        elPrevImg.src = res.previewDataUrl;

        var matched = resolveStudent(res.studentId);
        var cleanSid = matched ? matched.id : res.studentId.replace(/\?/g, '');

        elResultBox.style.display = 'block';
        elScoreBig.textContent = res.score + ' / ' + res.totalQuestions;
        elResSid.value = cleanSid;
        elResScore.value = res.score;

        var flags = [];
        if (res.isAbsent) flags.push('ฝนช่องขาดสอบ (ข)');
        if (res.isVoid) flags.push('ฝนช่องยกเลิกกระดาษ (ย) — ข้ามการบันทึกอัตโนมัติ');
        if (res.multiSetMarked) flags.push('ฝนรหัสชุดข้อสอบมากกว่า 1 ชุด');
        if (res.setFallbackUsed) flags.push('ไม่พบชุดข้อสอบที่ฝน — ใช้เฉลยชุดที่ ' + res.usedSet);
        if (res.unkeyedCount > 0) flags.push('ไม่มีเฉลย ' + res.unkeyedCount + ' ข้อ');

        elResInfo.innerHTML = matched
            ? '<strong style="color:#15803D;">พบในทะเบียน: ' + matched.name + ' (' + matched.room + ')</strong>'
            : '<strong style="color:#B45309;">อ่านรหัสได้ "' + res.studentId + '" (ไม่พบตรงในทะเบียน — ตรวจสอบ/แก้ไขรหัสก่อนบันทึก)</strong>';

        elResStats.textContent = 'ชุดข้อสอบ: ' + (res.multiSetMarked ? 'ฝนซ้ำหลายชุด' : ('ชุดที่ ' + (res.detectedSet || res.usedSet || '-')))
            + ' | ถูก ' + res.correctCount + ' · ผิด ' + res.wrongCount
            + ' · เว้นว่าง ' + res.blankCount + ' · ฝนซ้ำ ' + res.multiCount
            + (flags.length ? ' | หมายเหตุ: ' + flags.join(', ') : '');

        if (elAutoSave.checked && matched && !res.isVoid && !res.multiSetMarked) {
            var saved = await saveScoreToServer(matched.id, res.score, false);
            if (saved.ok) {
                elLiveCount.textContent = saved.graded_count;
                updateTableRow(saved.student_id, saved.score);
                setStatus('success', 'บันทึกอัตโนมัติสำเร็จ: <strong>' + saved.student_name + '</strong> ได้ <strong>' + saved.score + '/' + saved.max_score + '</strong> คะแนน');
                appendLog('<span style="color:#15803D;">[บันทึกแล้ว] ' + saved.student_id + ' ' + saved.student_name + ' = <strong>' + saved.score + '/' + saved.max_score + '</strong></span>');
            } else if (saved.duplicate) {
                setStatus('warning', saved.error);
                appendLog('<span style="color:#B45309;">[ซ้ำ-รอตรวจ] ' + matched.id + ' ' + matched.name + ' (คะแนนเดิม ' + saved.old_score + ' / ใหม่ ' + saved.new_score + ')</span>');
            } else {
                setStatus('error', saved.error || 'บันทึกไม่สำเร็จ');
            }
        } else {
            setStatus('info', 'ตรวจเสร็จแล้ว (' + sourceLabel + ') — ตรวจสอบรหัสนักเรียนและคะแนนแล้วกดปุ่ม "บันทึกคะแนนลงฐานข้อมูล"');
            if (isBatch) {
                appendLog('<span>[ตรวจแล้ว-รอบันทึก] ' + sourceLabel + ' -> รหัส ' + (cleanSid || '?') + ' = <strong>' + res.score + '/' + res.totalQuestions + '</strong></span>');
            }
        }
    }

    // 1. Upload 1 or multiple image files
    elFileInput.addEventListener('change', async function () {
        var files = Array.from(this.files || []);
        if (files.length === 0) return;

        for (var i = 0; i < files.length; i++) {
            var f = files[i];
            setStatus('info', 'กำลังประมวลผลภาพ (' + (i + 1) + '/' + files.length + '): ' + f.name + ' ...');
            var img = await new Promise(function (resolve, reject) {
                var reader = new FileReader();
                reader.onload = function (ev) {
                    var im = new Image();
                    im.onload = function () { resolve(im); };
                    im.onerror = reject;
                    im.src = ev.target.result;
                };
                reader.onerror = reject;
                reader.readAsDataURL(f);
            });
            await runScanOnElement(img, f.name, files.length > 1);
        }
        this.value = '';
    });

    // 2. Live Mobile / Webcam Camera
    var camPanel = document.getElementById('cameraPanel');
    var videoEl  = document.getElementById('omrVideo');

    document.getElementById('btnStartCamera').addEventListener('click', async function () {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            setStatus('error', 'เบราว์เซอร์ไม่รองรับการเปิดกล้อง หรือต้องเข้าผ่าน HTTPS (สำหรับมือถือ/iPad)');
            return;
        }
        try {
            activeStream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } },
                audio: false
            });
            videoEl.srcObject = activeStream;
            camPanel.style.display = 'block';
            setStatus('info', 'เปิดกล้องเรียบร้อยแล้ว จัดกระดาษคำตอบให้อยู่ในกรอบสีเขียวแล้วกด "ถ่ายภาพและตรวจทันที"');
        } catch (err) {
            setStatus('error', 'ไม่สามารถเปิดกล้องได้: ' + err.message + ' (หากใช้มือถือ ต้องเปิดผ่าน HTTPS)');
        }
    });

    document.getElementById('btnStopCamera').addEventListener('click', function () {
        if (activeStream) {
            activeStream.getTracks().forEach(function (t) { t.stop(); });
            activeStream = null;
        }
        videoEl.srcObject = null;
        camPanel.style.display = 'none';
    });

    document.getElementById('btnCaptureScan').addEventListener('click', function () {
        if (!videoEl.videoWidth) return;
        var snap = document.createElement('canvas');
        snap.width = videoEl.videoWidth;
        snap.height = videoEl.videoHeight;
        snap.getContext('2d').drawImage(videoEl, 0, 0);
        runScanOnElement(snap, 'ภาพจากกล้องสด', false);
    });

    // 3. Re-scan last image after adjusting sensitivity slider
    document.getElementById('btnRescanLast').addEventListener('click', function () {
        if (lastLoadedSource) {
            runScanOnElement(lastLoadedSource, 'ตรวจซ้ำ', false);
        }
    });

    // 4. Confirm Save from Scan Result Panel
    document.getElementById('btnSaveScanScore').addEventListener('click', async function () {
        var sid = elResSid.value.trim();
        var sc  = elResScore.value;
        if (!sid) {
            setStatus('error', 'กรุณากรอกรหัสนักเรียนก่อนบันทึก');
            return;
        }
        var res = await saveScoreToServer(sid, sc, false);
        if (res.duplicate) {
            if (confirm(res.error)) {
                res = await saveScoreToServer(sid, sc, true);
            } else {
                return;
            }
        }
        if (res.ok) {
            elLiveCount.textContent = res.graded_count;
            updateTableRow(res.student_id, res.score);
            setStatus('success', 'บันทึกคะแนนของ <strong>' + res.student_name + ' (' + res.student_id + ')</strong> = <strong>' + res.score + '/' + res.max_score + '</strong> เรียบร้อยแล้ว');
            appendLog('<span style="color:#15803D;">[บันทึกแล้ว] ' + res.student_id + ' ' + res.student_name + ' = <strong>' + res.score + '/' + res.max_score + '</strong></span>');
        } else {
            setStatus('error', res.error || 'บันทึกคะแนนไม่สำเร็จ');
        }
    });

    // 5. Manual Score Save Buttons in Class Roster Table
    document.querySelectorAll('.btn-save-manual').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            var sid = btn.getAttribute('data-sid');
            var inp = document.querySelector('.manual-score-input[data-sid="' + CSS.escape(sid) + '"]');
            if (!inp || inp.value === '') {
                setStatus('warning', 'กรุณากรอกคะแนนของรหัส ' + sid + ' ก่อนกดบันทึก');
                return;
            }
            var res = await saveScoreToServer(sid, inp.value, true);
            if (res.ok) {
                elLiveCount.textContent = res.graded_count;
                updateTableRow(res.student_id, res.score);
                setStatus('success', 'บันทึกคะแนนด้วยตนเอง: <strong>' + res.student_name + '</strong> = <strong>' + res.score + '/' + res.max_score + '</strong>');
            } else {
                setStatus('error', res.error || 'บันทึกไม่สำเร็จ');
            }
        });
    });
})();
</script>

<?php render_teacher_layout_end(); ?>

