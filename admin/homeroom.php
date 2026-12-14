<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo     = db();
$now     = date('Y-m-d H:i:s');
$defTerm = current_academic_term();

$semester = trim((string)($_GET['semester'] ?? ($_POST['semester'] ?? $defTerm['semester']))) ?: $defTerm['semester'];
$acadYear = trim((string)($_GET['year'] ?? ($_POST['academic_year'] ?? $defTerm['academic_year']))) ?: $defTerm['academic_year'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $backUrl = 'homeroom.php?semester=' . rawurlencode($semester) . '&year=' . rawurlencode($acadYear);
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect($backUrl);
    }

    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'assign_advisor') {
            $lvl   = trim((string)($_POST['class_level'] ?? ''));
            $rm    = trim((string)($_POST['room'] ?? ''));
            $tCode = trim((string)($_POST['teacher_code'] ?? ''));
            $role  = trim((string)($_POST['advisor_role'] ?? 'ครูที่ปรึกษาหลัก')) ?: 'ครูที่ปรึกษาหลัก';

            if ($lvl === '' || $tCode === '') {
                set_flash('error', 'กรุณาเลือกระดับชั้นและครูที่ปรึกษาให้ครบถ้วน');
                redirect($backUrl);
            }

            $tStmt = $pdo->prepare('SELECT first_name, last_name FROM teachers WHERE teacher_code = :c LIMIT 1');
            $tStmt->execute([':c' => $tCode]);
            $tRow = $tStmt->fetch();
            $tName = $tRow ? trim((string)$tRow['first_name'] . ' ' . (string)$tRow['last_name']) : $tCode;

            $pdo->prepare('
                INSERT INTO homeroom_advisors (semester, academic_year, class_level, room, teacher_code, teacher_name, advisor_role, created_at)
                VALUES (:s, :y, :lv, :rm, :tc, :tn, :role, :dt)
                ON CONFLICT(semester, academic_year, class_level, room, teacher_code) DO UPDATE SET
                    teacher_name = excluded.teacher_name,
                    advisor_role = excluded.advisor_role
            ')->execute([
                ':s' => $semester, ':y' => $acadYear, ':lv' => $lvl, ':rm' => $rm,
                ':tc' => $tCode, ':tn' => $tName, ':role' => $role, ':dt' => $now,
            ]);

            $roomDisp = $rm !== '' ? ($lvl . '/' . $rm) : $lvl;
            set_flash('success', "กำหนด {$tName} เป็น{$role} ประจำชั้น {$roomDisp} (ภาคเรียน {$semester}/{$acadYear}) เรียบร้อยแล้ว");
        } elseif ($action === 'remove_advisor') {
            $delId = (int)($_POST['advisor_id'] ?? 0);
            if ($delId > 0) {
                $pdo->prepare('DELETE FROM homeroom_advisors WHERE id = :id')->execute([':id' => $delId]);
                set_flash('success', 'ยกเลิกการกำหนดครูที่ปรึกษาเรียบร้อยแล้ว');
            }
        } elseif ($action === 'copy_from_term') {
            $srcSem  = trim((string)($_POST['src_semester'] ?? ''));
            $srcYear = trim((string)($_POST['src_year'] ?? ''));
            if ($srcSem === '' || $srcYear === '' || ($srcSem === $semester && $srcYear === $acadYear)) {
                set_flash('warning', 'กรุณาเลือกภาคเรียน/ปีการศึกษาต้นทางที่แตกต่างจากภาคเรียนปัจจุบัน');
                redirect($backUrl);
            }
            $sStmt = $pdo->prepare('SELECT class_level, room, teacher_code, teacher_name, advisor_role FROM homeroom_advisors WHERE semester = :s AND academic_year = :y');
            $sStmt->execute([':s' => $srcSem, ':y' => $srcYear]);
            $rows = $sStmt->fetchAll();
            if (empty($rows)) {
                set_flash('warning', "ไม่พบข้อมูลครูที่ปรึกษาในภาคเรียนต้นทาง {$srcSem}/{$srcYear}");
            } else {
                $ins = $pdo->prepare('
                    INSERT OR IGNORE INTO homeroom_advisors (semester, academic_year, class_level, room, teacher_code, teacher_name, advisor_role, created_at)
                    VALUES (:s, :y, :lv, :rm, :tc, :tn, :role, :dt)
                ');
                $copied = 0;
                $pdo->beginTransaction();
                foreach ($rows as $r) {
                    $ins->execute([
                        ':s' => $semester, ':y' => $acadYear, ':lv' => $r['class_level'], ':rm' => $r['room'],
                        ':tc' => $r['teacher_code'], ':tn' => $r['teacher_name'], ':role' => $r['advisor_role'], ':dt' => $now,
                    ]);
                    $copied += $ins->rowCount();
                }
                $pdo->commit();
                set_flash('success', "คัดลอกรายชื่อครูที่ปรึกษาจาก {$srcSem}/{$srcYear} มายัง {$semester}/{$acadYear} สำเร็จ {$copied} รายการ");
            }
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('error', 'เกิดข้อผิดพลาด: ' . $ex->getMessage());
    }
    redirect($backUrl);
}

// โหลดห้องเรียนที่มีนักเรียนในระบบ + ครูผู้สอนทั้งหมด + รายการครูที่ปรึกษาในภาคเรียนนี้
$roomRows = $pdo->query("
    SELECT level, room, COUNT(*) AS stu_cnt
    FROM students
    WHERE level != ''
    GROUP BY level, room
    ORDER BY level ASC, CAST(room AS INTEGER), room ASC
")->fetchAll();

$teachers = $pdo->query('SELECT teacher_code, first_name, last_name FROM teachers WHERE is_active = 1 ORDER BY teacher_code ASC')->fetchAll();

$advStmt = $pdo->prepare('
    SELECT * FROM homeroom_advisors
    WHERE semester = :s AND academic_year = :y
    ORDER BY class_level ASC, CAST(room AS INTEGER), room ASC, id ASC
');
$advStmt->execute([':s' => $semester, ':y' => $acadYear]);
$advAll = $advStmt->fetchAll();

$advByRoom = [];
foreach ($advAll as $a) {
    $k = $a['class_level'] . '|' . $a['room'];
    $advByRoom[$k][] = $a;
}

// รวมห้องที่มีอยู่ใน homeroom_advisors ด้วย (กรณีตั้งล่วงหน้าก่อนนำเข้านักเรียน)
$roomSeen = [];
foreach ($roomRows as $rr) {
    $roomSeen[$rr['level'] . '|' . $rr['room']] = true;
}
foreach ($advAll as $a) {
    $k = $a['class_level'] . '|' . $a['room'];
    if (!isset($roomSeen[$k])) {
        $roomRows[] = ['level' => $a['class_level'], 'room' => $a['room'], 'stu_cnt' => 0];
        $roomSeen[$k] = true;
    }
}

$classLevels = standard_class_levels();

render_admin_layout_start('กำหนดครูที่ปรึกษาประจำห้องเรียน (Homeroom Advisors)', 'homeroom');
?>

<div class="alert alert-info" style="margin-bottom:18px;">
    <?= svg_icon('info', 18) ?>
    <div>
        <strong>เมื่อกำหนดครูที่ปรึกษาประจำห้องแล้ว:</strong> ครูที่ปรึกษาจะเห็นเมนู <strong>"หมวดครูที่ปรึกษา"</strong> อัตโนมัติทันทีที่เข้าสู่ระบบครู
        พร้อมระบบ <strong>แจ้งเตือนนักเรียนติด 0 / ร / มส. และเวลาเรียนไม่พอ (&lt;80%)</strong>, บันทึกผลการประเมินคุณลักษณะ/อ่านคิดวิเคราะห์/กิจกรรม และ <strong>พิมพ์ใบรายงานผล ปพ.6 (A4) รายบุคคลและทั้งห้อง</strong> ได้ทันที
    </div>
</div>

<!-- เลือกภาคเรียน / คัดลอกจากภาคเรียนก่อน -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-body" style="padding:14px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <form method="get" action="homeroom.php" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <label class="form-label" style="margin:0;">ภาคเรียน:</label>
            <select name="semester" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="1" <?= $semester === '1' ? 'selected' : '' ?>>ภาคเรียนที่ 1</option>
                <option value="2" <?= $semester === '2' ? 'selected' : '' ?>>ภาคเรียนที่ 2</option>
                <option value="ฤดูร้อน" <?= $semester === 'ฤดูร้อน' ? 'selected' : '' ?>>ภาคฤดูร้อน</option>
            </select>
            <label class="form-label" style="margin:0;">ปีการศึกษา:</label>
            <input type="text" name="year" value="<?= e($acadYear) ?>" class="form-control" style="width:86px; text-align:center;" maxlength="4">
            <button type="submit" class="btn btn-primary btn-sm">โหลดข้อมูล</button>
        </form>

        <form method="post" action="homeroom.php?semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>" style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;" onsubmit="return confirm('คัดลอกครูที่ปรึกษาจากภาคเรียนต้นทางมายัง <?= e($semester) ?>/<?= e($acadYear) ?>?');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="copy_from_term">
            <span style="font-size:12.5px; color:var(--text-muted);">คัดลอกจาก:</span>
            <input type="text" name="src_semester" value="<?= $semester === '2' ? '1' : '2' ?>" class="form-control" style="width:52px; padding:4px 6px; text-align:center;" placeholder="เทอม">
            <span>/</span>
            <input type="text" name="src_year" value="<?= $semester === '1' ? (string)((int)$acadYear - 1) : e($acadYear) ?>" class="form-control" style="width:74px; padding:4px 6px; text-align:center;" placeholder="ปี">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('download', 13) ?> คัดลอกชุดเดิม</button>
        </form>
    </div>
</div>

<!-- ฟอร์มกำหนดครูที่ปรึกษาใหม่ -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-header">
        <h2><?= svg_icon('plus', 18) ?> เพิ่ม / กำหนดครูที่ปรึกษาประจำห้อง (ภาคเรียน <?= e($semester) ?>/<?= e($acadYear) ?>)</h2>
    </div>
    <div class="card-body">
        <form method="post" action="homeroom.php?semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="assign_advisor">
            <div style="display:grid; grid-template-columns:1fr 0.8fr 2fr 1.2fr auto; gap:10px; align-items:end;">
                <div class="form-group" style="margin:0;">
                    <label class="form-label">ระดับชั้น *</label>
                    <input type="text" name="class_level" list="hrLevels" class="form-control" required placeholder="เช่น ป.6, ม.4">
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">ห้อง</label>
                    <input type="text" name="room" class="form-control" value="1" placeholder="เช่น 1">
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">ครูที่ปรึกษา *</label>
                    <select name="teacher_code" class="form-control" required>
                        <option value="">-- เลือกครูผู้สอน --</option>
                        <?php foreach ($teachers as $t): ?>
                            <option value="<?= e($t['teacher_code']) ?>">[<?= e($t['teacher_code']) ?>] <?= e(trim($t['first_name'] . ' ' . $t['last_name'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label">บทบาท</label>
                    <select name="advisor_role" class="form-control">
                        <option value="ครูที่ปรึกษาหลัก">ครูที่ปรึกษาหลัก</option>
                        <option value="ครูที่ปรึกษาร่วม">ครูที่ปรึกษาร่วม</option>
                    </select>
                </div>
                <div>
                    <button type="submit" class="btn btn-success" style="height:42px; white-space:nowrap;">
                        <?= svg_icon('plus', 15) ?> กำหนดครูที่ปรึกษา
                    </button>
                </div>
            </div>
        </form>
        <datalist id="hrLevels">
            <?php foreach ($classLevels as $cl): ?>
                <option value="<?= e($cl) ?>"></option>
            <?php endforeach; ?>
        </datalist>
    </div>
</div>

<!-- ตารางห้องเรียนทั้งหมดและครูที่ปรึกษา -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('users', 19) ?> ทำเนียบครูที่ปรึกษาประจำห้องเรียน ภาคเรียนที่ <?= e($semester) ?>/<?= e($acadYear) ?> (<?= count($roomRows) ?> ห้อง)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:120px;">ชั้น / ห้อง</th>
                    <th class="text-center" style="width:95px;">นักเรียน</th>
                    <th>ครูที่ปรึกษาประจำห้อง</th>
                    <th style="width:270px;">เพิ่มครูด่วนให้ห้องนี้</th>
                    <th class="text-center" style="width:225px;">พิมพ์เอกสารประจำห้อง</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($roomRows)): ?>
                    <tr><td colspan="5" class="text-center" style="padding:32px; color:var(--text-muted);">ยังไม่มีข้อมูลห้องเรียน กรุณาเพิ่มข้อมูลนักเรียนก่อน</td></tr>
                <?php else: ?>
                    <?php foreach ($roomRows as $rr): ?>
                        <?php
                        $lv = (string)$rr['level'];
                        $rm = (string)$rr['room'];
                        $adList = $advByRoom[$lv . '|' . $rm] ?? [];
                        ?>
                        <tr>
                            <td><strong style="font-size:15px; color:var(--primary);"><?= e($lv) ?><?= $rm !== '' ? '/' . e($rm) : '' ?></strong></td>
                            <td class="text-center"><?= number_format((int)$rr['stu_cnt']) ?> คน</td>
                            <td>
                                <?php if (empty($adList)): ?>
                                    <span class="badge badge-draft">ยังไม่กำหนดครูที่ปรึกษา</span>
                                <?php else: ?>
                                    <div style="display:flex; flex-direction:column; gap:5px;">
                                        <?php foreach ($adList as $ad): ?>
                                            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; background:var(--surface-soft); padding:4px 8px; border-radius:6px;">
                                                <div>
                                                    <span class="badge badge-published" style="margin-right:4px;"><?= e($ad['teacher_code']) ?></span>
                                                    <strong><?= e($ad['teacher_name']) ?></strong>
                                                    <span style="font-size:11.5px; color:var(--text-muted);">(<?= e($ad['advisor_role']) ?>)</span>
                                                </div>
                                                <form method="post" action="homeroom.php?semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>" style="margin:0;" onsubmit="return confirm('ยกเลิกครูที่ปรึกษาท่านนี้ออกจากห้อง?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="remove_advisor">
                                                    <input type="hidden" name="advisor_id" value="<?= (int)$ad['id'] ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm" style="padding:2px 6px;" title="ลบ"><?= svg_icon('trash', 12) ?></button>
                                                </form>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="post" action="homeroom.php?semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>" style="display:flex; gap:5px; align-items:center;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="assign_advisor">
                                    <input type="hidden" name="class_level" value="<?= e($lv) ?>">
                                    <input type="hidden" name="room" value="<?= e($rm) ?>">
                                    <input type="hidden" name="advisor_role" value="<?= empty($adList) ? 'ครูที่ปรึกษาหลัก' : 'ครูที่ปรึกษาร่วม' ?>">
                                    <select name="teacher_code" class="form-control" style="padding:4px 8px; font-size:12.5px;" required>
                                        <option value="">-- เลือกครู --</option>
                                        <?php foreach ($teachers as $t): ?>
                                            <option value="<?= e($t['teacher_code']) ?>">[<?= e($t['teacher_code']) ?>] <?= e(trim($t['first_name'] . ' ' . $t['last_name'])) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-primary btn-sm" style="white-space:nowrap;"><?= svg_icon('plus', 12) ?> ตั้ง</button>
                                </form>
                            </td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:4px; flex-wrap:wrap; justify-content:center;">
                                    <a href="../teacher/pp6_print.php?level=<?= rawurlencode($lv) ?>&room=<?= rawurlencode($rm) ?>&semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>" target="_blank" class="btn btn-primary btn-sm">
                                        <?= svg_icon('print', 12) ?> ปพ.6
                                    </a>
                                    <a href="../teacher/homeroom_roster_print.php?level=<?= rawurlencode($lv) ?>&room=<?= rawurlencode($rm) ?>&semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>" target="_blank" class="btn btn-secondary btn-sm">
                                        <?= svg_icon('list', 12) ?> รายชื่อ
                                    </a>
                                    <a href="../teacher/homeroom_visit_print.php?level=<?= rawurlencode($lv) ?>&room=<?= rawurlencode($rm) ?>&semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>" target="_blank" class="btn btn-secondary btn-sm">
                                        <?= svg_icon('home', 12) ?> เยี่ยมบ้าน
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_admin_layout_end(); ?>

