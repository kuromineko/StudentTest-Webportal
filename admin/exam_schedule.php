<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo = db();
$now = date('Y-m-d H:i:s');

$projects = $pdo->query("SELECT * FROM exam_projects WHERE COALESCE(project_scope, 'central') = 'central' ORDER BY academic_year DESC, semester DESC, id DESC")->fetchAll();
$selectedProjectId = isset($_GET['project']) ? (int)$_GET['project'] : (!empty($projects) ? (int)$projects[0]['id'] : 0);
$levelFilter       = trim((string)($_GET['level'] ?? ''));

// จัดการ POST เพิ่ม / ลบ ตารางสอบ
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('exam_schedule.php?project=' . $selectedProjectId);
    }

    $action = (string)($_POST['action'] ?? '');
    $pid    = (int)($_POST['portal_project_id'] ?? $selectedProjectId);

    if ($action === 'save_slot') {
        $editId      = (int)($_POST['slot_id'] ?? 0);
        $examDate    = trim((string)($_POST['exam_date'] ?? ''));
        $startTime   = trim((string)($_POST['start_time'] ?? '08:30'));
        $endTime     = trim((string)($_POST['end_time'] ?? '09:30'));
        $classLevel  = trim((string)($_POST['class_level'] ?? ''));
        $subjectCode = trim((string)($_POST['subject_code'] ?? ''));
        $subjectName = trim((string)($_POST['subject_name'] ?? ''));
        $examRoom    = trim((string)($_POST['exam_room'] ?? ''));
        $proctorName = trim((string)($_POST['proctor_name'] ?? ''));
        $note        = trim((string)($_POST['note'] ?? ''));

        if ($pid <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $examDate) || $subjectName === '') {
            set_flash('error', 'กรุณาเลือกโครงการสอบ ระบุวันที่สอบ และชื่อรายวิชา/กิจกรรมให้ครบถ้วน');
        } else {
            if ($editId > 0) {
                $stmt = $pdo->prepare('
                    UPDATE exam_schedules
                    SET exam_date = :d, start_time = :st, end_time = :et, class_level = :lvl,
                        subject_code = :sc, subject_name = :sn, exam_room = :rm, proctor_name = :pr, note = :nt
                    WHERE id = :id AND portal_project_id = :pid
                ');
                $stmt->execute([
                    ':d' => $examDate, ':st' => $startTime, ':et' => $endTime, ':lvl' => $classLevel,
                    ':sc' => $subjectCode, ':sn' => $subjectName, ':rm' => $examRoom,
                    ':pr' => $proctorName, ':nt' => $note, ':id' => $editId, ':pid' => $pid,
                ]);
                set_flash('success', 'แก้ไขรายการตารางสอบเรียบร้อยแล้ว');
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO exam_schedules
                        (portal_project_id, exam_date, start_time, end_time, class_level, subject_code, subject_name, exam_room, proctor_name, note, created_at)
                    VALUES (:pid, :d, :st, :et, :lvl, :sc, :sn, :rm, :pr, :nt, :t)
                ');
                $stmt->execute([
                    ':pid' => $pid, ':d' => $examDate, ':st' => $startTime, ':et' => $endTime, ':lvl' => $classLevel,
                    ':sc' => $subjectCode, ':sn' => $subjectName, ':rm' => $examRoom,
                    ':pr' => $proctorName, ':nt' => $note, ':t' => $now,
                ]);
                set_flash('success', 'เพิ่มรายการตารางสอบเรียบร้อยแล้ว (นักเรียนในระดับชั้นจะเห็นบนปฏิทินและตารางสอบทันที)');
            }
        }
        redirect('exam_schedule.php?project=' . $pid . ($levelFilter !== '' ? '&level=' . rawurlencode($levelFilter) : ''));
    } elseif ($action === 'delete_slot') {
        $delId = (int)($_POST['slot_id'] ?? 0);
        if ($delId > 0) {
            $pdo->prepare('DELETE FROM exam_schedules WHERE id = :id')->execute([':id' => $delId]);
            set_flash('success', 'ลบรายการตารางสอบเรียบร้อยแล้ว');
        }
        redirect('exam_schedule.php?project=' . $pid . ($levelFilter !== '' ? '&level=' . rawurlencode($levelFilter) : ''));
    }
}

$activeProject = null;
foreach ($projects as $p) {
    if ((int)$p['id'] === $selectedProjectId) {
        $activeProject = $p;
        break;
    }
}

// โหลดรายวิชาในโครงการนี้เพื่อเลือกเติมอัตโนมัติ
$projSubjects = [];
if ($selectedProjectId > 0) {
    $psStmt = $pdo->prepare('SELECT id, subject_code, subject_name, class_level, teacher_name, total_questions FROM exam_subjects WHERE portal_project_id = :pid ORDER BY class_level, subject_code');
    $psStmt->execute([':pid' => $selectedProjectId]);
    $projSubjects = $psStmt->fetchAll();
}

// โหลดรายชื่อครูสำหรับ datalist กรรมการคุมสอบ
$teachersList = $pdo->query("SELECT teacher_code, TRIM(first_name || ' ' || last_name) AS full_name FROM teachers WHERE is_active = 1 ORDER BY teacher_code ASC")->fetchAll();

// โหลดรายการตารางสอบของโครงการนี้
$schedules = [];
if ($selectedProjectId > 0) {
    $sql = 'SELECT * FROM exam_schedules WHERE portal_project_id = :pid';
    $params = [':pid' => $selectedProjectId];
    if ($levelFilter !== '') {
        $sql .= " AND (class_level = :lvl OR class_level = '')";
        $params[':lvl'] = $levelFilter;
    }
    $sql .= ' ORDER BY exam_date ASC, start_time ASC, class_level ASC, id ASC';
    $scStmt = $pdo->prepare($sql);
    $scStmt->execute($params);
    $schedules = $scStmt->fetchAll();
}

// จัดกลุ่มตามวันที่
$byDate = [];
foreach ($schedules as $sc) {
    $byDate[(string)$sc['exam_date']][] = $sc;
}

// ถ้ามีการกดแก้ไข
$editSlot = null;
if (isset($_GET['edit']) && (int)$_GET['edit'] > 0) {
    $eStmt = $pdo->prepare('SELECT * FROM exam_schedules WHERE id = :id LIMIT 1');
    $eStmt->execute([':id' => (int)$_GET['edit']]);
    $editSlot = $eStmt->fetch() ?: null;
}

$classLevels = standard_class_levels();

render_admin_layout_start('จัดตารางสอบและห้องสอบ', 'exam_schedule');
?>

<!-- แถบเลือกโครงการสอบ & กรองระดับชั้น -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <form method="get" action="exam_schedule.php" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <label class="form-label" style="margin:0;">โครงการสอบ:</label>
            <select name="project" class="form-control" style="width:auto; min-width:260px;" onchange="this.form.submit()">
                <?php if (empty($projects)): ?>
                    <option value="0">-- ยังไม่มีโครงการสอบ --</option>
                <?php else: ?>
                    <?php foreach ($projects as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $selectedProjectId ? 'selected' : '' ?>>
                            <?= e($p['project_name']) ?> (<?= e($p['semester']) ?>/<?= e($p['academic_year']) ?>)
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
            <select name="level" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="">ทุกระดับชั้น</option>
                <?php foreach ($classLevels as $lv): ?>
                    <option value="<?= e($lv) ?>" <?= $levelFilter === $lv ? 'selected' : '' ?>><?= e($lv) ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <?php if ($selectedProjectId > 0): ?>
                <a href="schedule_print.php?project=<?= $selectedProjectId ?>&level=<?= rawurlencode($levelFilter) ?>" target="_blank" class="btn btn-primary btn-sm">
                    <?= svg_icon('print', 15) ?> พิมพ์ตารางสอบทางการ (A4)
                </a>
                <a href="reports.php?project=<?= $selectedProjectId ?>" class="btn btn-secondary btn-sm">
                    <?= svg_icon('document', 15) ?> ไปศูนย์พิมพ์รายงาน/ป้ายหน้าห้อง
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (!$activeProject): ?>
    <div class="card">
        <div class="card-body" style="text-align:center; padding:44px 20px;">
            <p style="margin:0 0 14px; color:var(--text-muted);">ยังไม่มีโครงการสอบในระบบ กรุณาสร้างโครงการสอบก่อนจัดตารางสอบ</p>
            <a href="projects.php" class="btn btn-primary"><?= svg_icon('plus', 16) ?> ไปสร้างโครงการสอบ</a>
        </div>
    </div>
<?php else: ?>

<div class="form-grid-2" style="align-items:start; grid-template-columns: minmax(320px, 410px) 1fr;">
    <!-- ฝั่งซ้าย: ฟอร์มเพิ่ม / แก้ไข ช่วงเวลาสอบ -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('calendar', 18) ?> <?= $editSlot ? 'แก้ไขรายการตารางสอบ' : 'เพิ่มรายการตารางสอบ' ?></h2>
            <?php if ($editSlot): ?>
                <a href="exam_schedule.php?project=<?= $selectedProjectId ?>" class="btn btn-secondary btn-sm">ยกเลิกแก้ไข</a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <form method="post" action="exam_schedule.php?project=<?= $selectedProjectId ?>&level=<?= rawurlencode($levelFilter) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_slot">
                <input type="hidden" name="portal_project_id" value="<?= $selectedProjectId ?>">
                <input type="hidden" name="slot_id" value="<?= $editSlot ? (int)$editSlot['id'] : 0 ?>">

                <?php if (!empty($projSubjects)): ?>
                    <div class="form-group">
                        <label class="form-label">เลือกจากรายวิชาในโครงการ (กรอกข้อมูลให้อัตโนมัติ)</label>
                        <select id="quickSubjPick" class="form-control">
                            <option value="">-- เลือกวิชาจากโครงการ หรือกรอกเองด้านล่าง --</option>
                            <?php foreach ($projSubjects as $ps): ?>
                                <option value="<?= e($ps['subject_code']) ?>"
                                        data-name="<?= e($ps['subject_name']) ?>"
                                        data-level="<?= e($ps['class_level']) ?>"
                                        data-teacher="<?= e($ps['teacher_name']) ?>">
                                    [<?= e($ps['class_level']) ?>] <?= e($ps['subject_code']) ?> <?= e($ps['subject_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label class="form-label">วันที่สอบ *</label>
                    <input type="date" name="exam_date" class="form-control" required value="<?= e($editSlot ? (string)$editSlot['exam_date'] : date('Y-m-d')) ?>">
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">เวลาเริ่ม *</label>
                        <input type="time" name="start_time" class="form-control" required value="<?= e($editSlot ? (string)$editSlot['start_time'] : '08:30') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">เวลาสิ้นสุด *</label>
                        <input type="time" name="end_time" class="form-control" required value="<?= e($editSlot ? (string)$editSlot['end_time'] : '09:30') ?>">
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ระดับชั้น (ว่าง = ทุกระดับชั้น)</label>
                        <select name="class_level" id="inpClassLevel" class="form-control">
                            <option value="">ทุกระดับชั้น</option>
                            <?php foreach ($classLevels as $lv): ?>
                                <option value="<?= e($lv) ?>" <?= ($editSlot && (string)$editSlot['class_level'] === $lv) ? 'selected' : '' ?>><?= e($lv) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">รหัสวิชา</label>
                        <input type="text" name="subject_code" id="inpSubjCode" class="form-control" placeholder="เช่น ท21101" value="<?= e($editSlot ? (string)$editSlot['subject_code'] : '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">ชื่อรายวิชา / กิจกรรมการสอบ *</label>
                    <input type="text" name="subject_name" id="inpSubjName" class="form-control" required placeholder="เช่น ภาษาไทยพื้นฐาน" value="<?= e($editSlot ? (string)$editSlot['subject_name'] : '') ?>">
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ห้องสอบ / อาคาร</label>
                        <input type="text" name="exam_room" class="form-control" placeholder="เช่น อาคาร 2 ห้อง 201" value="<?= e($editSlot ? (string)$editSlot['exam_room'] : '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">กรรมการคุมสอบ</label>
                        <input type="text" name="proctor_name" id="inpProctor" list="proctorDatalist" class="form-control" placeholder="ระบุชื่อครูคุมสอบ" value="<?= e($editSlot ? (string)$editSlot['proctor_name'] : '') ?>">
                        <datalist id="proctorDatalist">
                            <?php foreach ($teachersList as $tl): ?>
                                <option value="<?= e($tl['full_name']) ?>">
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">หมายเหตุ (แสดงให้นักเรียนเห็น)</label>
                    <input type="text" name="note" class="form-control" placeholder="เช่น ใช้ดินสอ 2B / อนุญาตใช้ไม้บรรทัด" value="<?= e($editSlot ? (string)$editSlot['note'] : '') ?>">
                </div>

                <button type="submit" class="btn btn-success btn-block">
                    <?= svg_icon('save', 16) ?> <?= $editSlot ? 'บันทึกการแก้ไขตารางสอบ' : 'เพิ่มลงตารางสอบ' ?>
                </button>
            </form>
        </div>
    </div>

    <!-- ฝั่งขวา: รายการตารางสอบทั้งหมดเรียงตามวัน-เวลา -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('list', 18) ?> ตารางสอบ: <?= e($activeProject['project_name']) ?> (<?= count($schedules) ?> รายการ)</h2>
            <span class="badge badge-published">แสดงบนปฏิทินนักเรียนอัตโนมัติ</span>
        </div>
        <div class="card-body" style="padding:14px 18px;">
            <?php if (empty($byDate)): ?>
                <div style="text-align:center; padding:38px 16px; color:var(--text-muted);">
                    <div style="margin-bottom:10px;"><?= svg_icon('calendar', 42) ?></div>
                    <div>ยังไม่มีรายการตารางสอบในโครงการนี้ กรุณาเพิ่มรายการจากแบบฟอร์มด้านซ้าย</div>
                </div>
            <?php else: ?>
                <?php foreach ($byDate as $dateYmd => $dayItems): ?>
                    <div style="margin-bottom:18px;">
                        <div style="background:var(--primary); color:#fff; padding:7px 14px; border-radius:6px 6px 0 0; font-weight:700; font-size:14px; display:flex; justify-content:space-between; align-items:center;">
                            <span><?= svg_icon('calendar', 15) ?> <?= e(format_thai_date_weekday($dateYmd)) ?></span>
                            <span style="font-size:12px; opacity:0.88;"><?= count($dayItems) ?> วิชา</span>
                        </div>
                        <div class="table-responsive" style="border:1px solid var(--border); border-top:none; border-radius:0 0 6px 6px;">
                            <table class="data-table" style="margin:0;">
                                <thead>
                                    <tr>
                                        <th style="width:115px;">เวลา</th>
                                        <th class="text-center" style="width:80px;">ระดับชั้น</th>
                                        <th>รายวิชา</th>
                                        <th style="width:130px;">ห้องสอบ / คุมสอบ</th>
                                        <th class="text-center" style="width:105px;">จัดการ</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($dayItems as $item): ?>
                                        <tr>
                                            <td><strong><?= e($item['start_time']) ?> – <?= e($item['end_time']) ?></strong></td>
                                            <td class="text-center">
                                                <span class="badge badge-fair"><?= $item['class_level'] !== '' ? e($item['class_level']) : 'ทุกชั้น' ?></span>
                                            </td>
                                            <td>
                                                <strong><?= e($item['subject_code'] !== '' ? ($item['subject_code'] . ' ') : '') ?><?= e($item['subject_name']) ?></strong>
                                                <?php if ($item['note'] !== ''): ?>
                                                    <div style="font-size:12px; color:var(--text-muted);"><?= e($item['note']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td style="font-size:12.5px;">
                                                <?php if ($item['exam_room'] !== ''): ?>
                                                    <div><strong><?= e($item['exam_room']) ?></strong></div>
                                                <?php endif; ?>
                                                <?php if ($item['proctor_name'] !== ''): ?>
                                                    <div style="color:var(--text-muted);">คุม: <?= e($item['proctor_name']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <div style="display:inline-flex; gap:4px;">
                                                    <a href="exam_schedule.php?project=<?= $selectedProjectId ?>&level=<?= rawurlencode($levelFilter) ?>&edit=<?= (int)$item['id'] ?>" class="btn btn-secondary btn-sm" title="แก้ไข">
                                                        <?= svg_icon('edit', 13) ?>
                                                    </a>
                                                    <form method="post" action="exam_schedule.php?project=<?= $selectedProjectId ?>&level=<?= rawurlencode($levelFilter) ?>" style="display:inline;" onsubmit="return confirm('ยืนยันลบรายการตารางสอบนี้?');">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="delete_slot">
                                                        <input type="hidden" name="portal_project_id" value="<?= $selectedProjectId ?>">
                                                        <input type="hidden" name="slot_id" value="<?= (int)$item['id'] ?>">
                                                        <button type="submit" class="btn btn-danger btn-sm" title="ลบ"><?= svg_icon('trash', 13) ?></button>
                                                    </form>
                                                </div>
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
</div>

<script>
(function () {
    var pick = document.getElementById('quickSubjPick');
    if (!pick) return;
    pick.addEventListener('change', function () {
        var opt = this.options[this.selectedIndex];
        if (!opt || !opt.value) return;
        document.getElementById('inpSubjCode').value = opt.value;
        document.getElementById('inpSubjName').value = opt.getAttribute('data-name') || '';
        var lvl = opt.getAttribute('data-level') || '';
        var lvlSel = document.getElementById('inpClassLevel');
        for (var i = 0; i < lvlSel.options.length; i++) {
            if (lvlSel.options[i].value === lvl) {
                lvlSel.selectedIndex = i;
                break;
            }
        }
        var tName = opt.getAttribute('data-teacher') || '';
        var prInp = document.getElementById('inpProctor');
        if (tName && !prInp.value) prInp.value = tName;
    });
})();
</script>

<?php endif; ?>

<?php render_admin_layout_end(); ?>

