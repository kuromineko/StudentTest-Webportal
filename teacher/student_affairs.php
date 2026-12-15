<?php
/**
 * ระบบงานฝ่ายกิจการนักเรียน / ฝ่ายปกครอง (ภาพรวมทั้งโรงเรียน)
 * - สรุปกลุ่มเฝ้าระวังคะแนนความประพฤติต่ำกว่าเกณฑ์ และนักเรียนที่หนีเรียนทั้งโรงเรียน
 * - กล่องรับเรื่องส่งต่อจากครูที่ปรึกษา (referred cases)
 * - บันทึกตัดคะแนน / เพิ่มคะแนนความดีด่วนจากคลังกฎระเบียบ (อัปเดตหน้านักเรียนทันที)
 * - พิมพ์รายงานความประพฤติรายห้อง / รายบุคคล / หนังสือเชิญผู้ปกครอง (A4) และส่งออก Excel
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/spreadsheet.php';

$actor    = require_student_affairs('../');
$pdo      = db();
$defTerm  = current_academic_term();
$condCfg  = conduct_config();
$deptName = $condCfg['dept_name'];

$semester = trim((string)($_GET['semester'] ?? $defTerm['semester'])) ?: $defTerm['semester'];
$acadYear = trim((string)($_GET['year'] ?? $defTerm['academic_year'])) ?: $defTerm['academic_year'];
$lvlFilt  = trim((string)($_GET['level'] ?? ''));
$rmFilt   = trim((string)($_GET['room'] ?? ''));
$modeFilt = trim((string)($_GET['filter'] ?? 'all'));
$qSearch  = trim((string)($_GET['q'] ?? ''));

$baseUrl = 'student_affairs.php?semester=' . rawurlencode($semester)
    . '&year=' . rawurlencode($acadYear)
    . '&level=' . rawurlencode($lvlFilt)
    . '&room=' . rawurlencode($rmFilt)
    . '&filter=' . rawurlencode($modeFilt)
    . '&q=' . rawurlencode($qSearch);

// ===================== จัดการ POST (บันทึกตัด/เพิ่มคะแนน, ปิดเคสส่งต่อ) =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect($baseUrl);
    }

    $action = (string)($_POST['action'] ?? '');
    $now    = date('Y-m-d H:i:s');

    if ($action === 'quick_conduct') {
        $sid    = trim((string)($_POST['student_id'] ?? ''));
        $logDt  = trim((string)($_POST['log_date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $logDt)) $logDt = date('Y-m-d');
        $title  = trim((string)($_POST['title'] ?? ''));
        $detail = trim((string)($_POST['detail'] ?? ''));
        $actTxt = trim((string)($_POST['action_taken'] ?? ''));
        $pts    = (int)($_POST['behavior_points'] ?? 0);
        if ($pts > 100) $pts = 100;
        if ($pts < -100) $pts = -100;

        if ($sid === '' || $title === '') {
            set_flash('error', 'กรุณาเลือกนักเรียนและระบุเหตุผลการตัด/เพิ่มคะแนน');
            redirect($baseUrl);
        }

        $stStmt = $pdo->prepare('SELECT student_id, student_name, level, room FROM students WHERE student_id = :sid LIMIT 1');
        $stStmt->execute([':sid' => $sid]);
        $stRow = $stStmt->fetch();
        if (!$stRow) {
            set_flash('error', 'ไม่พบรหัสนักเรียนนี้ในระบบ');
            redirect($baseUrl);
        }

        $logType = $pts > 0 ? 'behavior_pos' : ($pts < 0 ? 'behavior_neg' : 'counseling');
        $sev     = $pts <= -10 ? 'urgent' : ($pts < 0 ? 'watch' : 'info');
        $fuStat  = $pts < 0 ? 'open' : 'resolved';

        $ins = $pdo->prepare('
            INSERT INTO student_care_logs
                (semester, academic_year, student_id, class_level, room, log_date, log_type,
                 severity, behavior_points, title, detail, action_taken, follow_up_status,
                 is_confidential, recorded_by, recorded_by_name, created_at)
            VALUES (:s, :y, :sid, :lv, :rm, :ld, :lt, :sev, :pts, :ttl, :dtl, :act, :fst, 0, :by, :byn, :dt)
        ');
        $ins->execute([
            ':s'   => $semester,
            ':y'   => $acadYear,
            ':sid' => (string)$stRow['student_id'],
            ':lv'  => (string)$stRow['level'],
            ':rm'  => (string)$stRow['room'],
            ':ld'  => $logDt,
            ':lt'  => $logType,
            ':sev' => $sev,
            ':pts' => $pts,
            ':ttl' => $title,
            ':dtl' => $detail,
            ':act' => $actTxt,
            ':fst' => $fuStat,
            ':by'  => (string)$actor['teacher_code'],
            ':byn' => (string)$actor['full_name'] . ' (' . $deptName . ')',
            ':dt'  => $now,
        ]);

        $ptsStr = $pts > 0 ? ('+' . $pts) : (string)$pts;
        db_log_audit('conduct_record', (string)$stRow['student_id'] . ' ' . (string)$stRow['student_name'], "{$ptsStr} คะแนน: {$title}");
        set_flash('success', "บันทึกคะแนนความประพฤติของ {$stRow['student_name']} ({$ptsStr} คะแนน: {$title}) เรียบร้อยแล้ว");
        redirect($baseUrl);
    } elseif ($action === 'resolve_referred') {
        $logId   = (int)($_POST['log_id'] ?? 0);
        $resNote = trim((string)($_POST['resolution_note'] ?? ''));
        if ($logId > 0) {
            $old = $pdo->prepare('SELECT action_taken FROM student_care_logs WHERE id = :id LIMIT 1');
            $old->execute([':id' => $logId]);
            $oldTxt = (string)($old->fetchColumn() ?: '');
            $append = $resNote !== '' ? (($oldTxt !== '' ? $oldTxt . "\n" : '') . "[{$deptName} ดำเนินการแล้ว]: " . $resNote) : $oldTxt;
            $pdo->prepare("UPDATE student_care_logs SET follow_up_status = 'resolved', action_taken = :act WHERE id = :id")
                ->execute([':act' => $append, ':id' => $logId]);
            db_log_audit('conduct_resolve', "Case #{$logId}", $resNote !== '' ? $resNote : 'ปิดเคสส่งต่อเรียบร้อยแล้ว');
            set_flash('success', 'บันทึกผลการดำเนินการและปิดเคสส่งต่อเรียบร้อยแล้ว');
        }
        redirect($baseUrl);
    }
}

// โหลดรายการกฎระเบียบมาตรฐาน (สำหรับการตัด/เพิ่มคะแนน 1 คลิก)
$rules = $pdo->query('SELECT * FROM discipline_rules WHERE is_active = 1 ORDER BY rule_type ASC, sort_order ASC, id ASC')->fetchAll();

// โหลดระดับชั้นและห้องทั้งหมดสำหรับตัวกรอง
$levels = $pdo->query("SELECT DISTINCT level FROM students WHERE level != '' ORDER BY level ASC")->fetchAll(PDO::FETCH_COLUMN);
$rooms  = [];
if ($lvlFilt !== '') {
    $rmSt = $pdo->prepare("SELECT DISTINCT room FROM students WHERE level = :lv AND room != '' ORDER BY CAST(room AS INTEGER), room ASC");
    $rmSt->execute([':lv' => $lvlFilt]);
    $rooms = $rmSt->fetchAll(PDO::FETCH_COLUMN);
}

// โหลดรายชื่อนักเรียนทั้งหมด (เพื่อใช้ค้นหาในฟอร์มด่วนด้วย)
$allStudents = $pdo->query('SELECT student_id, student_name, level, room FROM students ORDER BY level ASC, CAST(room AS INTEGER), room ASC, student_id ASC')->fetchAll();

// กรองรายชื่อนักเรียนตามตัวกรองชั้น/ห้อง/คำค้น
$filteredStudents = [];
foreach ($allStudents as $st) {
    if ($lvlFilt !== '' && (string)$st['level'] !== $lvlFilt) continue;
    if ($rmFilt !== '' && (string)$st['room'] !== $rmFilt) continue;
    if ($qSearch !== '') {
        $hay = (string)$st['student_id'] . ' ' . (string)$st['student_name'] . ' ' . (string)$st['level'] . '/' . (string)$st['room'];
        if (mb_stripos($hay, $qSearch, 0, 'UTF-8') === false) continue;
    }
    $filteredStudents[] = $st;
}

$allIds = array_map(fn($r) => (string)$r['student_id'], $allStudents);
$conductAll = get_students_conduct_batch($allIds, $semester, $acadYear, false, false);

// คำนวณ KPI ภาพรวมทั้งโรงเรียน
$kpiTotalStu  = count($allStudents);
$kpiLowStu    = 0;
$kpiSummonStu = 0;
$kpiTruantStu = 0;
$kpiTruantCnt = 0;
foreach ($allIds as $sidKey) {
    $c = $conductAll[$sidKey] ?? null;
    if (!$c) continue;
    if ($c['current_score'] < $condCfg['warn_threshold']) $kpiLowStu++;
    if ($c['current_score'] < $condCfg['summon_threshold']) $kpiSummonStu++;
    if ($c['truant_cnt'] > 0) {
        $kpiTruantStu++;
        $kpiTruantCnt += $c['truant_cnt'];
    }
}

// กล่องเคสที่ครูที่ปรึกษาส่งต่อมายังฝ่ายปกครอง (follow_up_status = 'referred')
$refStmt = $pdo->prepare("
    SELECT cl.*, st.student_name
    FROM student_care_logs cl
    LEFT JOIN students st ON st.student_id = cl.student_id
    WHERE cl.follow_up_status = 'referred'
    ORDER BY cl.log_date DESC, cl.id DESC
    LIMIT 30
");
$refStmt->execute();
$referredCases = $refStmt->fetchAll();

// กรองเพิ่มเติมตาม filter mode
$displayRows = [];
foreach ($filteredStudents as $st) {
    $sid = (string)$st['student_id'];
    $c   = $conductAll[$sid];
    if ($modeFilt === 'low' && $c['current_score'] >= $condCfg['warn_threshold']) continue;
    if ($modeFilt === 'summon' && $c['current_score'] >= $condCfg['summon_threshold']) continue;
    if ($modeFilt === 'truant' && $c['truant_cnt'] <= 0) continue;
    if ($modeFilt === 'bonus' && $c['total_bonus'] <= 0) continue;
    $displayRows[] = ['stu' => $st, 'c' => $c];
}
// เรียงคนคะแนนต่ำสุดขึ้นก่อนเมื่อกรองกลุ่มเฝ้าระวัง
if ($modeFilt === 'low' || $modeFilt === 'summon' || $modeFilt === 'truant') {
    usort($displayRows, function ($a, $b) {
        if ($a['c']['current_score'] !== $b['c']['current_score']) {
            return $a['c']['current_score'] <=> $b['c']['current_score'];
        }
        return $b['c']['truant_cnt'] <=> $a['c']['truant_cnt'];
    });
}

// Export Excel
if (isset($_GET['export']) && $_GET['export'] === 'xlsx') {
    $xlRows = [];
    foreach ($displayRows as $i => $row) {
        $st = $row['stu'];
        $c  = $row['c'];
        $xlRows[] = [
            (string)($i + 1),
            (string)$st['student_id'],
            (string)$st['student_name'],
            $st['level'] . ($st['room'] !== '' ? '/' . $st['room'] : ''),
            (string)$c['base_score'],
            '+' . (string)$c['total_bonus'],
            '-' . (string)$c['log_deduct_points'],
            '-' . (string)$c['att_deduct_points'],
            (string)$c['current_score'],
            (string)$c['late_cnt'],
            (string)$c['absent_cnt'],
            (string)$c['truant_cnt'],
            (string)$c['level_meta']['label'],
        ];
    }
    StSpreadsheet::downloadXlsx("conduct_report_{$semester}_{$acadYear}.xlsx", [[
        'name'    => 'คะแนนความประพฤติ',
        'headers' => ['ที่', 'รหัส', 'ชื่อ - นามสกุล', 'ชั้น/ห้อง', 'ตั้งต้น', 'เพิ่มความดี', 'หักพฤติกรรม', 'หักเช็คชื่อ', 'คงเหลือ', 'สาย', 'ขาด', 'หนีเรียน', 'สถานะระดับ'],
        'rows'    => $xlRows,
        'widths'  => [6, 14, 26, 11, 9, 11, 12, 11, 10, 8, 8, 10, 22],
    ]]);
}

// แบ่งหน้าตารางเพื่อรองรับโรงเรียนขนาดใหญ่ (100 คน/หน้า) โดย Export Excel ยังคงส่งออกครบทุกคน
$perPage     = 100;
$totalDisp   = count($displayRows);
$totalPages  = max(1, (int)ceil($totalDisp / $perPage));
$curPage     = max(1, min($totalPages, (int)($_GET['page'] ?? 1)));
$pageOffset  = ($curPage - 1) * $perPage;
$pagedRows   = array_slice($displayRows, $pageOffset, $perPage);

$useTeacherShell = is_teacher_logged_in();
if ($useTeacherShell) {
    render_teacher_layout_start("{$deptName} — ศูนย์ควบคุมคะแนนความประพฤติทั้งโรงเรียน", 'student_affairs');
} else {
    render_head("{$deptName} — ศูนย์ควบคุมคะแนนความประพฤติ", '../');
    echo '<body class="admin-body"><div style="max-width:1280px; margin:0 auto; padding:20px;">';
    echo '<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:10px;">';
    echo '<h1 style="margin:0; font-size:21px; color:var(--primary);">' . svg_icon('shield', 22) . ' ' . e($deptName) . ' — ภาพรวมคะแนนความประพฤติทั้งโรงเรียน</h1>';
    echo '<div style="display:flex; gap:8px;"><a href="discipline_rules.php" class="btn btn-secondary btn-sm">' . svg_icon('settings', 14) . ' ตั้งเกณฑ์คะแนน &amp; กฎระเบียบ</a><a href="../admin/student_affairs.php" class="btn btn-primary btn-sm">' . svg_icon('arrow_left', 14) . ' กลับหน้าฝ่ายวิชาการ</a></div>';
    echo '</div>';
    render_flash_messages();
}
?>

<!-- แถบเครื่องมือด้านบน -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <span class="badge badge-published"><?= e($deptName) ?></span>
            <span class="badge badge-draft">บทบาท: <?= e($actor['role_title']) ?></span>
            <span style="font-size:13px; color:var(--text-muted);">
                ภาคเรียน <?= e($semester) ?>/<?= e($acadYear) ?> · ตั้งต้น <strong><?= (int)$condCfg['base_score'] ?></strong> ·
                ตักเตือน &lt;<?= (int)$condCfg['warn_threshold'] ?> · เชิญผู้ปกครอง &lt;<?= (int)$condCfg['summon_threshold'] ?> · ทัณฑ์บน &lt;<?= (int)$condCfg['probation_threshold'] ?>
            </span>
        </div>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="discipline_print.php?mode=parent_meeting&level=<?= rawurlencode($lvlFilt) ?>&room=<?= rawurlencode($rmFilt) ?>&semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>" target="_blank" class="btn btn-secondary btn-sm">
                <?= svg_icon('document', 14) ?> หนังสือประชุมผู้ปกครอง (+ใบตอบรับ)
            </a>
            <a href="discipline_rules.php" class="btn btn-warning btn-sm">
                <?= svg_icon('settings', 14) ?> ตั้งเกณฑ์หักคะแนนเช็คชื่อ &amp; กฎระเบียบ
            </a>
            <a href="<?= e($baseUrl) ?>&export=xlsx" class="btn btn-secondary btn-sm">
                <?= svg_icon('excel', 14) ?> ส่งออก Excel
            </a>
            <?php if ($lvlFilt !== ''): ?>
                <a href="discipline_print.php?mode=room_report&level=<?= rawurlencode($lvlFilt) ?>&room=<?= rawurlencode($rmFilt) ?>&semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>" target="_blank" class="btn btn-primary btn-sm">
                    <?= svg_icon('print', 14) ?> พิมพ์สรุปชั้น <?= e($lvlFilt . ($rmFilt !== '' ? '/' . $rmFilt : '')) ?> A4
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- 4 การ์ด KPI ภาพรวมทั้งโรงเรียน -->
<div class="stats-grid" style="margin-bottom:20px;">
    <div class="stat-card">
        <div class="stat-icon blue"><?= svg_icon('users', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($kpiTotalStu) ?></div>
            <div class="stat-label">นักเรียนทั้งโรงเรียน</div>
        </div>
    </div>
    <div class="stat-card" style="<?= $kpiLowStu > 0 ? 'border-color:#FCD34D; background:#FFFBEB;' : '' ?>">
        <div class="stat-icon gold"><?= svg_icon('alert', 24) ?></div>
        <div>
            <div class="stat-value" style="<?= $kpiLowStu > 0 ? 'color:#B45309;' : '' ?>"><?= number_format($kpiLowStu) ?> คน</div>
            <div class="stat-label">คะแนนต่ำกว่า <?= (int)$condCfg['warn_threshold'] ?> (เชิญผู้ปกครอง <?= number_format($kpiSummonStu) ?> คน)</div>
        </div>
    </div>
    <div class="stat-card" style="<?= $kpiTruantStu > 0 ? 'border-color:#FCA5A5; background:#FEF2F2;' : '' ?>">
        <div class="stat-icon" style="<?= $kpiTruantStu > 0 ? 'background:#FEE2E2; color:#991B1B;' : '' ?>"><?= svg_icon('clock', 24) ?></div>
        <div>
            <div class="stat-value" style="<?= $kpiTruantStu > 0 ? 'color:#991B1B;' : '' ?>"><?= number_format($kpiTruantStu) ?> คน</div>
            <div class="stat-label">มีประวัติหนีเรียน (รวม <?= number_format($kpiTruantCnt) ?> ครั้ง)</div>
        </div>
    </div>
    <div class="stat-card" style="<?= count($referredCases) > 0 ? 'border-color:#FCA5A5; background:#FEF2F2;' : '' ?>">
        <div class="stat-icon" style="<?= count($referredCases) > 0 ? 'background:#FEE2E2; color:#B91C1C;' : '' ?>"><?= svg_icon('send', 24) ?></div>
        <div>
            <div class="stat-value" style="<?= count($referredCases) > 0 ? 'color:#B91C1C;' : '' ?>"><?= number_format(count($referredCases)) ?> เคส</div>
            <div class="stat-label">เรื่องส่งต่อจากครูที่ปรึกษา (รอดำเนินการ)</div>
        </div>
    </div>
</div>

<!-- กล่อง 1: บันทึกตัดคะแนน / เพิ่มคะแนนความดีด่วน (1 คลิกจากคลังกฎระเบียบ) -->
<div class="card" style="margin-bottom:20px; border-left:4px solid var(--primary);">
    <div class="card-header">
        <h2><?= svg_icon('edit', 18) ?> บันทึกตัดคะแนน / เพิ่มคะแนนความประพฤติด่วน (อัปเดตหน้านักเรียนและครูที่ปรึกษาทันที)</h2>
    </div>
    <form method="post" action="<?= e($baseUrl) ?>" class="card-body">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="quick_conduct">

        <div class="form-grid" style="grid-template-columns:1.5fr 1.6fr 0.7fr 0.9fr; gap:10px; margin-bottom:10px;">
            <div class="form-group" style="margin:0;">
                <label class="form-label">เลือกนักเรียน *</label>
                <select name="student_id" class="form-control" required>
                    <option value="">-- เลือกรหัส / ชื่อนักเรียน --</option>
                    <?php foreach ($allStudents as $st): ?>
                        <option value="<?= e($st['student_id']) ?>">
                            [<?= e($st['student_id']) ?>] <?= e($st['student_name']) ?> (<?= e($st['level']) ?><?= $st['room'] !== '' ? '/' . e($st['room']) : '' ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">เลือกจากคลังกฎระเบียบ (เติมอัตโนมัติ)</label>
                <select id="presetRuleSelect" class="form-control">
                    <option value="">-- เลือกกฎระเบียบ หรือพิมพ์เหตุผลด้านล่างเอง --</option>
                    <optgroup label="รายการตัดคะแนน (-)">
                        <?php foreach ($rules as $rl): if ((string)$rl['rule_type'] !== 'deduct') continue; ?>
                            <option value="<?= (int)$rl['id'] ?>" data-title="<?= e($rl['title']) ?>" data-pts="<?= (int)$rl['points'] ?>">
                                [<?= e($rl['rule_code'] ?: 'D') ?>] <?= e($rl['title']) ?> (<?= (int)$rl['points'] ?> คะแนน)
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                    <optgroup label="รายการเพิ่มคะแนนความดี (+)">
                        <?php foreach ($rules as $rl): if ((string)$rl['rule_type'] !== 'bonus') continue; ?>
                            <option value="<?= (int)$rl['id'] ?>" data-title="<?= e($rl['title']) ?>" data-pts="<?= (int)$rl['points'] ?>">
                                [<?= e($rl['rule_code'] ?: 'B') ?>] <?= e($rl['title']) ?> (+<?= (int)$rl['points'] ?> คะแนน)
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">คะแนน (+/-) *</label>
                <input type="number" id="quickPoints" name="behavior_points" class="form-control" value="-5" min="-100" max="100" required>
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">วันที่เกิดเหตุ</label>
                <input type="date" name="log_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
            </div>
        </div>

        <div class="form-grid" style="grid-template-columns:1.5fr 1.5fr 1.2fr auto; gap:10px; align-items:end;">
            <div class="form-group" style="margin:0;">
                <label class="form-label">เหตุผล / รายการ (แสดงให้นักเรียนเห็น) *</label>
                <input type="text" id="quickTitle" name="title" class="form-control" required placeholder="เช่น แต่งกายผิดระเบียบ / หนีเรียนคาบบ่าย / ช่วยงานจิตอาสา">
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">รายละเอียดเพิ่มเติม (ไม่บังคับ)</label>
                <input type="text" name="detail" class="form-control" placeholder="ระบุสถานที่หรือรายละเอียดเหตุการณ์">
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">มาตรการ / การดำเนินการ</label>
                <input type="text" name="action_taken" class="form-control" placeholder="เช่น ว่ากล่าวตักเตือน / นัดบำเพ็ญประโยชน์">
            </div>
            <div>
                <button type="submit" class="btn btn-success" style="height:42px; white-space:nowrap;">
                    <?= svg_icon('save', 15) ?> บันทึกคะแนน
                </button>
            </div>
        </div>
    </form>
</div>

<!-- กล่อง 2: เคสส่งต่อจากครูที่ปรึกษา (referred) -->
<?php if (!empty($referredCases)): ?>
<div class="card" style="margin-bottom:20px; border-left:4px solid var(--danger);">
    <div class="card-header" style="background:#FEF2F2;">
        <h2 style="color:#991B1B;"><?= svg_icon('send', 18) ?> กล่องรับเรื่องส่งต่อจากครูที่ปรึกษาถึง<?= e($deptName) ?> (<?= count($referredCases) ?> เคส)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:95px;">วันที่</th>
                    <th style="width:190px;">นักเรียน / ชั้น</th>
                    <th>เรื่องที่ส่งต่อ &amp; รายละเอียด</th>
                    <th style="width:150px;">ผู้ส่งต่อ</th>
                    <th style="width:280px;">ดำเนินการ / ปิดเคส</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($referredCases as $rc): ?>
                    <tr>
                        <td style="font-size:12.5px;"><?= e(format_thai_date((string)$rc['log_date'])) ?></td>
                        <td>
                            <strong><?= e($rc['student_name'] ?: $rc['student_id']) ?></strong>
                            <div style="font-size:11.5px; color:var(--text-muted);">
                                <?= e($rc['student_id']) ?> · <?= e($rc['class_level']) ?><?= $rc['room'] !== '' ? '/' . e($rc['room']) : '' ?>
                            </div>
                        </td>
                        <td>
                            <strong style="color:#991B1B;"><?= e($rc['title']) ?></strong>
                            <?php if ((int)$rc['behavior_points'] !== 0): ?>
                                <span class="badge badge-improve" style="margin-left:4px;"><?= (int)$rc['behavior_points'] ?> คะแนน</span>
                            <?php endif; ?>
                            <?php if (trim((string)$rc['detail']) !== ''): ?>
                                <div style="font-size:12.5px; color:var(--text-muted); margin-top:2px;"><?= e((string)$rc['detail']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="font-size:12.5px;"><?= e($rc['recorded_by_name'] ?: $rc['recorded_by']) ?></td>
                        <td>
                            <form method="post" action="<?= e($baseUrl) ?>" style="display:flex; gap:5px; align-items:center;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="resolve_referred">
                                <input type="hidden" name="log_id" value="<?= (int)$rc['id'] ?>">
                                <input type="text" name="resolution_note" class="form-control" style="padding:4px 8px; font-size:12px;" placeholder="บันทึกผลดำเนินการ...">
                                <button type="submit" class="btn btn-success btn-sm" style="white-space:nowrap;"><?= svg_icon('check', 12) ?> ปิดเคส</button>
                                <a href="discipline_print.php?mode=parent_summon&student_id=<?= rawurlencode((string)$rc['student_id']) ?>&semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>" target="_blank" class="btn btn-warning btn-sm" title="พิมพ์หนังสือเชิญผู้ปกครอง A4"><?= svg_icon('print', 12) ?></a>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- กล่อง 3: ตารางตรวจสอบคะแนนความประพฤติทั้งโรงเรียน -->
<div class="card">
    <div class="card-header" style="flex-wrap:wrap; gap:10px;">
        <h2><?= svg_icon('shield', 19) ?> ทำเนียบคะแนนความประพฤตินักเรียน (<?= number_format(count($displayRows)) ?> คน)</h2>
        <form method="get" action="student_affairs.php" style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
            <input type="hidden" name="semester" value="<?= e($semester) ?>">
            <input type="hidden" name="year" value="<?= e($acadYear) ?>">
            <select name="level" class="form-control" style="width:auto; padding:5px 8px; font-size:13px;" onchange="this.form.submit()">
                <option value="">ทุกระดับชั้น</option>
                <?php foreach ($levels as $lv): ?>
                    <option value="<?= e($lv) ?>" <?= $lvlFilt === $lv ? 'selected' : '' ?>><?= e($lv) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (!empty($rooms)): ?>
                <select name="room" class="form-control" style="width:auto; padding:5px 8px; font-size:13px;" onchange="this.form.submit()">
                    <option value="">ทุกห้อง</option>
                    <?php foreach ($rooms as $rm): ?>
                        <option value="<?= e($rm) ?>" <?= $rmFilt === $rm ? 'selected' : '' ?>>ห้อง <?= e($rm) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <select name="filter" class="form-control" style="width:auto; padding:5px 8px; font-size:13px;" onchange="this.form.submit()">
                <option value="all" <?= $modeFilt === 'all' ? 'selected' : '' ?>>แสดงทั้งหมด</option>
                <option value="low" <?= $modeFilt === 'low' ? 'selected' : '' ?>>ต่ำกว่าเกณฑ์ตักเตือน (&lt;<?= (int)$condCfg['warn_threshold'] ?>)</option>
                <option value="summon" <?= $modeFilt === 'summon' ? 'selected' : '' ?>>ถึงเกณฑ์เชิญผู้ปกครอง (&lt;<?= (int)$condCfg['summon_threshold'] ?>)</option>
                <option value="truant" <?= $modeFilt === 'truant' ? 'selected' : '' ?>>มีประวัติหนีเรียน</option>
                <option value="bonus" <?= $modeFilt === 'bonus' ? 'selected' : '' ?>>มีคะแนนความดี (+)</option>
            </select>
            <input type="text" name="q" class="form-control" style="width:170px; padding:5px 9px; font-size:13px;" value="<?= e($qSearch) ?>" placeholder="ค้นหารหัส / ชื่อ...">
            <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('search', 13) ?> ค้นหา</button>
        </form>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="text-center" style="width:42px;">ที่</th>
                    <th style="width:92px;">รหัส</th>
                    <th>ชื่อ - นามสกุล</th>
                    <th class="text-center" style="width:76px;">ชั้น/ห้อง</th>
                    <th class="text-center" style="width:115px;">สาย / ขาด / หนี</th>
                    <th class="text-center" style="width:90px;">เพิ่ม (+)</th>
                    <th class="text-center" style="width:120px;">หัก (พฤติกรรม/เช็คชื่อ)</th>
                    <th class="text-center" style="width:110px;">คะแนนคงเหลือ</th>
                    <th class="text-center" style="width:120px;">ระดับสถานะ</th>
                    <th class="text-center" style="width:260px;">พิมพ์แบบฟอร์ม (กน.01 / กน.03 / กน.04)</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pagedRows)): ?>
                    <tr><td colspan="10" class="text-center" style="padding:28px; color:var(--text-muted);">ไม่พบรายชื่อนักเรียนในเงื่อนไขที่เลือก</td></tr>
                <?php else: ?>
                    <?php foreach ($pagedRows as $i => $row): ?>
                        <?php
                        $st  = $row['stu'];
                        $c   = $row['c'];
                        $sid = (string)$st['student_id'];
                        $lm  = $c['level_meta'];
                        $stQ = 'student_id=' . rawurlencode($sid) . '&semester=' . rawurlencode($semester) . '&year=' . rawurlencode($acadYear);
                        ?>
                        <tr style="<?= $c['current_score'] < $condCfg['summon_threshold'] ? 'background:#FFF5F5;' : ($c['current_score'] < $condCfg['warn_threshold'] ? 'background:#FFFDF0;' : '') ?>">
                            <td class="text-center"><?= $pageOffset + $i + 1 ?></td>
                            <td><strong><?= e($sid) ?></strong></td>
                            <td><strong><?= e($st['student_name']) ?></strong></td>
                            <td class="text-center"><?= e($st['level']) ?><?= $st['room'] !== '' ? '/' . e($st['room']) : '' ?></td>
                            <td class="text-center" style="font-size:12.5px;">
                                <?= (int)$c['late_cnt'] ?> /
                                <span style="<?= $c['absent_cnt'] > 0 ? 'color:#DC2626; font-weight:700;' : '' ?>"><?= (int)$c['absent_cnt'] ?></span> /
                                <span style="<?= $c['truant_cnt'] > 0 ? 'color:#7F1D1D; font-weight:800;' : '' ?>"><?= (int)$c['truant_cnt'] ?></span>
                            </td>
                            <td class="text-center" style="color:#166534; font-weight:700;">
                                <?= $c['total_bonus'] > 0 ? ('+' . (int)$c['total_bonus']) : '0' ?>
                            </td>
                            <td class="text-center" style="font-size:12.5px; color:#B91C1C;">
                                -<?= (int)$c['log_deduct_points'] ?> / -<?= (int)$c['att_deduct_points'] ?>
                            </td>
                            <td class="text-center">
                                <strong style="font-size:16px; color:<?= e($lm['color']) ?>;"><?= (int)$c['current_score'] ?></strong>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= e($lm['badge']) ?>"><?= e($lm['short']) ?></span>
                            </td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:4px; flex-wrap:wrap; justify-content:center;">
                                    <a href="discipline_print.php?mode=student_conduct&<?= e($stQ) ?>" target="_blank" class="btn btn-secondary btn-sm" title="ใบรายงานคะแนนความประพฤติรายบุคคล A4">
                                        ประวัติ
                                    </a>
                                    <a href="discipline_print.php?mode=investigation&<?= e($stQ) ?>" target="_blank" class="btn btn-secondary btn-sm" title="แบบ กน.01 บันทึกการสอบสวนพฤติกรรมนักเรียน">
                                        กน.01
                                    </a>
                                    <a href="discipline_print.php?mode=parent_summon&<?= e($stQ) ?>" target="_blank" class="btn btn-warning btn-sm" title="แบบ กน.03 หนังสือเชิญผู้ปกครองพบเพื่อปรึกษาหารือ">
                                        กน.03
                                    </a>
                                    <a href="discipline_print.php?mode=probation&<?= e($stQ) ?>" target="_blank" class="btn btn-danger btn-sm" title="แบบ กน.04 หนังสือทำทัณฑ์บนนักเรียน">
                                        กน.04
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
        <div style="padding:12px 18px; border-top:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; font-size:13px; color:var(--text-muted);">
            <div>
                แสดงลำดับที่ <?= number_format($pageOffset + 1) ?>–<?= number_format(min($totalDisp, $pageOffset + $perPage)) ?> จากทั้งหมด <?= number_format($totalDisp) ?> คน (หน้า <?= $curPage ?> / <?= $totalPages ?>)
            </div>
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                <?php if ($curPage > 1): ?>
                    <a href="<?= e($baseUrl) ?>&page=<?= $curPage - 1 ?>" class="btn btn-secondary btn-sm">&laquo; หน้าก่อนหน้า</a>
                <?php endif; ?>
                <?php if ($curPage < $totalPages): ?>
                    <a href="<?= e($baseUrl) ?>&page=<?= $curPage + 1 ?>" class="btn btn-primary btn-sm">หน้าถัดไป &raquo;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
document.getElementById('presetRuleSelect')?.addEventListener('change', function () {
    var opt = this.options[this.selectedIndex];
    if (!opt || !opt.value) return;
    var ttl = opt.getAttribute('data-title') || '';
    var pts = opt.getAttribute('data-pts') || '0';
    var elT = document.getElementById('quickTitle');
    var elP = document.getElementById('quickPoints');
    if (elT) elT.value = ttl;
    if (elP) elP.value = pts;
});
</script>

<?php
if ($useTeacherShell) {
    render_teacher_layout_end();
} else {
    echo '</div></body></html>';
}
?>

