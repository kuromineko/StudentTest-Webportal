<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo = db();

$projects = $pdo->query("SELECT * FROM exam_projects WHERE COALESCE(project_scope, 'central') = 'central' ORDER BY academic_year DESC, semester DESC, id DESC")->fetchAll();
$selectedProjectId = isset($_GET['project']) ? (int)$_GET['project'] : (!empty($projects) ? (int)$projects[0]['id'] : 0);

$projSubjects = [];
if ($selectedProjectId > 0) {
    $psStmt = $pdo->prepare('SELECT * FROM exam_subjects WHERE portal_project_id = :pid ORDER BY class_level, subject_code');
    $psStmt->execute([':pid' => $selectedProjectId]);
    $projSubjects = $psStmt->fetchAll();
}

$levels = $pdo->query("SELECT DISTINCT level FROM students WHERE level != '' ORDER BY level ASC")->fetchAll(PDO::FETCH_COLUMN);
if (empty($levels)) {
    $levels = standard_class_levels();
}
$rooms = $pdo->query("SELECT DISTINCT room FROM students WHERE room != '' ORDER BY CAST(room AS INTEGER), room")->fetchAll(PDO::FETCH_COLUMN);

$totalStu     = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$totalTeacher = (int)$pdo->query('SELECT COUNT(*) FROM teachers')->fetchColumn();

render_admin_layout_start('ศูนย์พิมพ์รายงานและทะเบียนทางการ (A4)', 'reports');
?>

<!-- แถบเลือกโครงการสอบหลัก -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <form method="get" action="reports.php" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <label class="form-label" style="margin:0;">โครงการสอบที่เลือก:</label>
            <select name="project" class="form-control" style="width:auto; min-width:280px;" onchange="this.form.submit()">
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
        </form>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <span class="badge badge-fair">นักเรียน <?= number_format($totalStu) ?> คน · ครู <?= number_format($totalTeacher) ?> ท่าน</span>
        </div>
    </div>
</div>

<div class="form-grid-2" style="margin-bottom:20px; align-items:stretch;">
    <!-- 1. รายงานสรุปผลการสอบภาพรวมโครงการ (A4) -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('chart', 18) ?> 1. รายงานสรุปผลการสอบภาพรวมโครงการ (A4)</h2>
        </div>
        <div class="card-body">
            <p style="margin:0 0 14px; font-size:13.5px; color:var(--text-muted); line-height:1.6;">
                เอกสารราชการสรุปสถิติทุกรายวิชาในโครงการ (เข้าสอบ, ขาดสอบ, สูงสุด, ต่ำสุด, ค่าเฉลี่ย, S.D., อัตราผ่านเกณฑ์) พร้อมช่องลงนามหัวหน้ากลุ่มบริหารงานวิชาการและผู้อำนวยการสถานศึกษา
            </p>
            <form method="get" action="print_doc.php" target="_blank">
                <input type="hidden" name="type" value="project_summary">
                <input type="hidden" name="project" value="<?= $selectedProjectId ?>">
                <button type="submit" class="btn btn-primary btn-block" <?= $selectedProjectId <= 0 ? 'disabled' : '' ?>>
                    <?= svg_icon('print', 16) ?> พิมพ์รายงานสรุปผลสอบภาพรวมโครงการ (A4)
                </button>
            </form>
        </div>
    </div>

    <!-- 2. รายงานผลคะแนนรายวิชาทางการ (A4) -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('clipboard', 18) ?> 2. รายงานผลคะแนนรายวิชาทางการ (A4)</h2>
        </div>
        <div class="card-body">
            <form method="get" action="print_doc.php" target="_blank">
                <input type="hidden" name="type" value="subject_scores">
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">เลือกรายวิชาในโครงการ</label>
                        <select name="es_id" class="form-control" required>
                            <?php if (empty($projSubjects)): ?>
                                <option value="">-- ยังไม่มีรายวิชาในโครงการนี้ --</option>
                            <?php else: ?>
                                <?php foreach ($projSubjects as $ps): ?>
                                    <option value="<?= (int)$ps['id'] ?>">[<?= e($ps['class_level']) ?>] <?= e($ps['subject_code']) ?> <?= e($ps['subject_name']) ?></option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">กรองห้องเรียน</label>
                        <select name="room" class="form-control">
                            <option value="">ทุกห้อง</option>
                            <?php foreach ($rooms as $rm): ?>
                                <option value="<?= e($rm) ?>">ห้อง <?= e($rm) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block" <?= empty($projSubjects) ? 'disabled' : '' ?>>
                    <?= svg_icon('print', 16) ?> พิมพ์รายงานผลคะแนนรายวิชานี้ (A4)
                </button>
            </form>
        </div>
    </div>
</div>

<div class="form-grid-2" style="margin-bottom:20px; align-items:stretch;">
    <!-- 3. พิมพ์บัญชีรายชื่อนักเรียน / ใบเซ็นชื่อเข้าสอบ / ใบเช็คชื่อ / กรอกคะแนน -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('users', 18) ?> 3. พิมพ์รายชื่อนักเรียน / ใบเซ็นชื่อเข้าสอบ (A4)</h2>
        </div>
        <div class="card-body">
            <form method="get" action="print_doc.php" target="_blank">
                <input type="hidden" name="type" value="student_roster">
                <input type="hidden" name="project" value="<?= $selectedProjectId ?>">

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ระดับชั้น</label>
                        <select name="level" class="form-control">
                            <option value="">ทุกระดับชั้น</option>
                            <?php foreach ($levels as $lv): ?>
                                <option value="<?= e($lv) ?>"><?= e($lv) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">ห้องเรียน</label>
                        <select name="room" class="form-control">
                            <option value="">ทุกห้อง</option>
                            <?php foreach ($rooms as $rm): ?>
                                <option value="<?= e($rm) ?>">ห้อง <?= e($rm) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">รูปแบบเอกสารที่ต้องการพิมพ์</label>
                    <select name="mode" class="form-control">
                        <option value="exam_sign">ใบเซ็นชื่อเข้าห้องสอบ (มีช่องเลขชุดข้อสอบ + ลายมือชื่อ + หมายเหตุ)</option>
                        <option value="roster">บัญชีรายชื่อนักเรียนทะเบียนมาตรฐาน (ที่ / รหัส / ชื่อ-สกุล / ชั้นห้อง / หมายเหตุ)</option>
                        <option value="score_5">ใบกรอกคะแนนอเนกประสงค์ (ช่องกรอกคะแนนว่าง 5 ช่อง + รวม)</option>
                        <option value="score_10">ใบกรอกคะแนนอเนกประสงค์ (ช่องกรอกคะแนนว่าง 10 ช่อง + รวม)</option>
                        <option value="check_15">ใบเช็คชื่อเข้าเรียน / ปฏิบัติกิจกรรม (ช่องติ๊ก 15 ช่อง + รวม)</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-success btn-block">
                    <?= svg_icon('print', 16) ?> พิมพ์รายชื่อนักเรียน (A4)
                </button>
            </form>
        </div>
    </div>

    <!-- 4. พิมพ์บัญชีรายชื่อครูผู้สอน & ใบลงนามรับ-ส่งข้อสอบ -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('user', 18) ?> 4. พิมพ์รายชื่อครูผู้สอน &amp; ใบรับ-ส่งข้อสอบ (A4)</h2>
        </div>
        <div class="card-body">
            <form method="get" action="print_doc.php" target="_blank">
                <input type="hidden" name="type" value="teacher_roster">
                <input type="hidden" name="project" value="<?= $selectedProjectId ?>">

                <div class="form-group">
                    <label class="form-label">รูปแบบเอกสารครูผู้สอน</label>
                    <select name="mode" class="form-control">
                        <option value="roster">บัญชีรายชื่อครูผู้สอนและรายวิชาที่รับผิดชอบในโครงการสอบ</option>
                        <option value="handover">ใบลงนามรับ-ส่งต้นฉบับข้อสอบและกระดาษคำตอบ OMR (มีช่องเซ็นรับ/เซ็นส่ง)</option>
                    </select>
                </div>
                <p style="margin:0 0 14px; font-size:13px; color:var(--text-muted);">
                    เหมาะสำหรับฝ่ายวิชาการนำไปใช้ควบคุมการเบิก-จ่ายซองข้อสอบ ซองกระดาษคำตอบ OMR และตรวจสอบภาระงานจัดสอบของครูทุกท่าน
                </p>
                <button type="submit" class="btn btn-success btn-block">
                    <?= svg_icon('print', 16) ?> พิมพ์รายชื่อครู / ใบรับ-ส่งข้อสอบ (A4)
                </button>
            </form>
        </div>
    </div>
</div>

<div class="form-grid-2" style="align-items:stretch;">
    <!-- 5. พิมพ์ป้ายติดหน้าห้องสอบ (Exam Room Door Sign A4) -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('document', 18) ?> 5. พิมพ์ป้ายติดหน้าห้องสอบ (Door Sign A4)</h2>
        </div>
        <div class="card-body">
            <form method="get" action="print_doc.php" target="_blank">
                <input type="hidden" name="type" value="room_door_sign">
                <input type="hidden" name="project" value="<?= $selectedProjectId ?>">

                <div class="form-group">
                    <label class="form-label">ชื่อห้องสอบ / หมายเลขห้อง (แสดงตัวใหญ่บนป้าย)</label>
                    <input type="text" name="exam_room_label" class="form-control" placeholder="เช่น ห้องสอบที่ 1 (อาคาร 2 ห้อง 201)" value="ห้องสอบที่ 1">
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ระดับชั้นที่สอบในห้องนี้</label>
                        <select name="level" class="form-control">
                            <option value="">ทุกระดับชั้น</option>
                            <?php foreach ($levels as $lv): ?>
                                <option value="<?= e($lv) ?>"><?= e($lv) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">ห้องเรียน</label>
                        <select name="room" class="form-control">
                            <option value="">ทุกห้อง</option>
                            <?php foreach ($rooms as $rm): ?>
                                <option value="<?= e($rm) ?>">ห้อง <?= e($rm) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-accent btn-block" <?= $selectedProjectId <= 0 ? 'disabled' : '' ?>>
                    <?= svg_icon('print', 16) ?> พิมพ์ป้ายติดหน้าห้องสอบ (A4)
                </button>
            </form>
        </div>
    </div>

    <!-- 6. พิมพ์ตารางสอบประจำโครงการ -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('calendar', 18) ?> 6. ประกาศตารางกำหนดการสอบ (A4)</h2>
        </div>
        <div class="card-body">
            <p style="margin:0 0 14px; font-size:13.5px; color:var(--text-muted); line-height:1.6;">
                พิมพ์ประกาศตารางสอบทางการจากข้อมูลที่จัดไว้ในเมนู <strong>จัดตารางสอบ</strong> แยกตามระดับชั้นหรือพิมพ์รวมทุกระดับชั้น พร้อมข้อปฏิบัติและช่องลงนามผู้บริหาร
            </p>
            <form method="get" action="schedule_print.php" target="_blank">
                <input type="hidden" name="project" value="<?= $selectedProjectId ?>">
                <div class="form-group">
                    <label class="form-label">เลือกระดับชั้น</label>
                    <select name="level" class="form-control">
                        <option value="">ทุกระดับชั้น</option>
                        <?php foreach ($levels as $lv): ?>
                            <option value="<?= e($lv) ?>"><?= e($lv) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="display:flex; gap:8px;">
                    <button type="submit" class="btn btn-primary" style="flex:1;" <?= $selectedProjectId <= 0 ? 'disabled' : '' ?>>
                        <?= svg_icon('print', 16) ?> พิมพ์ประกาศตารางสอบ (A4)
                    </button>
                    <a href="exam_schedule.php?project=<?= $selectedProjectId ?>" class="btn btn-secondary">จัดการตาราง</a>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 7. พิมพ์ใบรายงานผลการพัฒนาคุณภาพผู้เรียนรายบุคคล (ปพ.6 — A4) -->
<?php $curTermRep = current_academic_term(); ?>
<div class="card" style="margin-top:20px; border-left:4px solid var(--accent);">
    <div class="card-header">
        <h2><?= svg_icon('grade', 19) ?> 7. พิมพ์แบบรายงานผลการพัฒนาคุณภาพผู้เรียนรายบุคคล (ปพ.6 — A4)</h2>
        <a href="homeroom.php" class="btn btn-secondary btn-sm"><?= svg_icon('users', 14) ?> กำหนดครูที่ปรึกษา</a>
    </div>
    <div class="card-body">
        <p style="margin:0 0 14px; font-size:13.5px; color:var(--text-muted); line-height:1.6;">
            พิมพ์ใบ <strong>ปพ.6</strong> มาตรฐาน สพฐ. ครบทุกรายวิชา (หน่วยกิต, คะแนนรวม, เกรด, GPA, GPAX, สถิติเวลาเรียน, อ่านคิดวิเคราะห์, คุณลักษณะอันพึงประสงค์, กิจกรรมพัฒนาผู้เรียน, ความเห็นครูที่ปรึกษา และช่องลงนามผู้ปกครอง) สั่งพิมพ์ได้ทั้ง <strong>รายบุคคล</strong> หรือ <strong>ทั้งห้อง (1 คน/หน้า A4)</strong>
        </p>
        <form method="get" action="../teacher/pp6_print.php" target="_blank">
            <div style="display:grid; grid-template-columns:1fr 1fr 1fr 1fr 1.2fr auto; gap:10px; align-items:end;">
                <div class="form-group" style="margin:0;">
                    <label class="form-label">ภาคเรียน</label>
                    <select name="semester" class="form-control">
                        <option value="1" <?= $curTermRep['semester'] === '1' ? 'selected' : '' ?>>ภาคเรียนที่ 1</option>
                        <option value="2" <?= $curTermRep['semester'] === '2' ? 'selected' : '' ?>>ภาคเรียนที่ 2</option>
                        <option value="ฤดูร้อน" <?= $curTermRep['semester'] === 'ฤดูร้อน' ? 'selected' : '' ?>>ภาคฤดูร้อน</option>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">ปีการศึกษา</label>
                    <input type="text" name="year" class="form-control" value="<?= e($curTermRep['academic_year']) ?>" maxlength="4" required>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">ระดับชั้น *</label>
                    <select name="level" class="form-control" required>
                        <?php foreach ($levels as $lv): ?>
                            <option value="<?= e($lv) ?>"><?= e($lv) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">ห้องเรียน</label>
                    <select name="room" class="form-control">
                        <option value="">ทุกห้องในชั้น</option>
                        <?php foreach ($rooms as $rm): ?>
                            <option value="<?= e($rm) ?>">ห้อง <?= e($rm) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">รหัสนักเรียน (เว้นว่าง=ทั้งห้อง)</label>
                    <input type="text" name="student_id" class="form-control" placeholder="พิมพ์รหัสหากพิมพ์รายคน">
                </div>
                <div>
                    <button type="submit" class="btn btn-primary" style="height:42px; white-space:nowrap;">
                        <?= svg_icon('print', 15) ?> พิมพ์ ปพ.6 (A4)
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php render_admin_layout_end(); ?>

