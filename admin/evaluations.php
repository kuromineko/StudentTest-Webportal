<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo = db();
$s   = get_settings();
$evalQuestions = get_eval_questions($s);

$projects = $pdo->query("SELECT id, project_name, academic_year, semester FROM exam_projects WHERE COALESCE(project_scope, 'central') = 'central' ORDER BY academic_year DESC, semester DESC, id DESC")->fetchAll();
$filterPid = isset($_GET['project']) ? (int)$_GET['project'] : 0;

$whereSql = $filterPid > 0 ? 'WHERE te.portal_project_id = :pid' : '';
$params   = $filterPid > 0 ? [':pid' => $filterPid] : [];

// สรุปผลประเมินแยกตามโครงการ + รายวิชา + ครูผู้สอน
$summaryStmt = $pdo->prepare("
    SELECT te.portal_project_id,
           ep.project_name,
           ep.academic_year,
           ep.semester,
           te.subject_code,
           MAX(te.subject_name) AS subject_name,
           MAX(te.teacher_name) AS teacher_name,
           COUNT(te.id) AS total_responses,
           ROUND(AVG(te.q1), 2) AS avg_q1,
           ROUND(AVG(te.q2), 2) AS avg_q2,
           ROUND(AVG(te.q3), 2) AS avg_q3,
           ROUND(AVG(te.q4), 2) AS avg_q4,
           ROUND(AVG(te.q5), 2) AS avg_q5,
           ROUND(AVG(te.avg_score), 2) AS avg_total
    FROM teacher_evaluations te
    INNER JOIN exam_projects ep ON ep.id = te.portal_project_id
    {$whereSql}
    GROUP BY te.portal_project_id, te.subject_code
    ORDER BY ep.academic_year DESC, ep.semester DESC, te.subject_code ASC
");
$summaryStmt->execute($params);
$summaryRows = $summaryStmt->fetchAll();

// ส่งออก CSV (UTF-8 BOM สำหรับเปิดใน Excel ภาษาไทยไม่เพี้ยน)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="teacher_evaluations_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    if ($out) {
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'โครงการสอบ', 'ภาคเรียน/ปีการศึกษา', 'รหัสวิชา', 'ชื่อรายวิชา', 'ครูผู้สอน',
            'จำนวนผู้ประเมิน', 'หัวข้อ 1', 'หัวข้อ 2', 'หัวข้อ 3', 'หัวข้อ 4', 'หัวข้อ 5', 'คะแนนเฉลี่ยรวม', 'ระดับคุณภาพ',
        ], ',', '"', '\\');
        foreach ($summaryRows as $r) {
            $lvl = teacher_eval_level((float)$r['avg_total']);
            fputcsv($out, [
                $r['project_name'],
                $r['semester'] . '/' . $r['academic_year'],
                $r['subject_code'],
                $r['subject_name'],
                $r['teacher_name'],
                (int)$r['total_responses'],
                number_format((float)$r['avg_q1'], 2),
                number_format((float)$r['avg_q2'], 2),
                number_format((float)$r['avg_q3'], 2),
                number_format((float)$r['avg_q4'], 2),
                number_format((float)$r['avg_q5'], 2),
                number_format((float)$r['avg_total'], 2),
                $lvl['label'],
            ], ',', '"', '\\');
        }
        fclose($out);
    }
    exit;
}

// ส่งออก CSV บันทึกความปลอดภัยระบบ (Security & PDPA Audit Log)
if (isset($_GET['export']) && $_GET['export'] === 'audit_csv') {
    $allAudit = $pdo->query('SELECT * FROM security_audit_logs ORDER BY id DESC LIMIT 2000')->fetchAll();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="security_audit_logs_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    if ($out) {
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['วัน-เวลา', 'บทบาท', 'รหัสผู้ใช้', 'ชื่อผู้ดำเนินการ', 'รหัสเหตุการณ์', 'เป้าหมาย', 'รายละเอียด', 'IP', 'อุปกรณ์'], ',', '"', '\\');
        foreach ($allAudit as $al) {
            fputcsv($out, [
                (string)$al['created_at'],
                (string)$al['actor_role'],
                (string)$al['actor_id'],
                (string)$al['actor_name'],
                (string)$al['action_code'],
                (string)$al['target_info'],
                (string)$al['detail'],
                (string)$al['ip_address'],
                (string)$al['user_agent'],
            ], ',', '"', '\\');
        }
        fclose($out);
    }
    exit;
}

// สถิติภาพรวม
$kpiStmt = $pdo->prepare("SELECT COUNT(*) AS cnt, ROUND(AVG(avg_score), 2) AS avg_all FROM teacher_evaluations te {$whereSql}");
$kpiStmt->execute($params);
$kpiRow = $kpiStmt->fetch();
$totalEvaluations = (int)($kpiRow['cnt'] ?? 0);
$overallAvgScore  = $kpiRow['avg_all'] !== null ? (float)$kpiRow['avg_all'] : 0.0;

$docWhere = $filterPid > 0 ? 'WHERE pd.portal_project_id = :pid' : '';
$docCntStmt = $pdo->prepare("SELECT COUNT(*) FROM printed_documents pd {$docWhere}");
$docCntStmt->execute($params);
$totalPrintedDocs = (int)$docCntStmt->fetchColumn();

// ข้อเสนอแนะแบบไม่ระบุชื่อผู้ประเมิน
$cmtWhere = $filterPid > 0 ? "WHERE te.portal_project_id = :pid AND TRIM(te.comment) != ''" : "WHERE TRIM(te.comment) != ''";
$cmtStmt = $pdo->prepare("
    SELECT te.subject_code, te.subject_name, te.teacher_name, te.avg_score, te.comment, te.created_at,
           ep.project_name, ep.semester, ep.academic_year
    FROM teacher_evaluations te
    INNER JOIN exam_projects ep ON ep.id = te.portal_project_id
    {$cmtWhere}
    ORDER BY te.id DESC
    LIMIT 40
");
$cmtStmt->execute($params);
$comments = $cmtStmt->fetchAll();

// ประวัติการพิมพ์เอกสารทางการล่าสุด
$docsStmt = $pdo->prepare("
    SELECT pd.*, ep.project_name, ep.semester, ep.academic_year
    FROM printed_documents pd
    LEFT JOIN exam_projects ep ON ep.id = pd.portal_project_id
    {$docWhere}
    ORDER BY pd.id DESC
    LIMIT 40
");
$docsStmt->execute($params);
$printedDocs = $docsStmt->fetchAll();

// บันทึกความปลอดภัยระบบล่าสุด (Security & PDPA Audit Log)
$auditActionFilter = trim((string)($_GET['audit_action'] ?? ''));
$auditSql = 'SELECT * FROM security_audit_logs';
$auditPar = [];
if ($auditActionFilter !== '') {
    $auditSql .= ' WHERE action_code = :ac';
    $auditPar[':ac'] = $auditActionFilter;
}
$auditSql .= ' ORDER BY id DESC LIMIT 60';
$auditStmt = $pdo->prepare($auditSql);
$auditStmt->execute($auditPar);
$securityAuditRows = $auditStmt->fetchAll();
$auditActionLabels = [
    'admin_login_ok'       => ['label' => 'ฝ่ายวิชาการเข้าสู่ระบบ',         'badge' => 'badge-published'],
    'admin_login_fail'     => ['label' => 'เข้าสู่ระบบฝ่ายวิชาการไม่สำเร็จ',   'badge' => 'badge-improve'],
    'teacher_login_ok'     => ['label' => 'ครูผู้สอนเข้าสู่ระบบ',            'badge' => 'badge-draft'],
    'teacher_login_fail'   => ['label' => 'เข้าสู่ระบบครูไม่สำเร็จ',          'badge' => 'badge-improve'],
    'session_timeout'      => ['label' => 'หมดเวลาเซสชันอัตโนมัติ',          'badge' => 'badge-fair'],
    'password_change'      => ['label' => 'เปลี่ยนรหัสผ่านผู้ดูแล',           'badge' => 'badge-fair'],
    'settings_update'      => ['label' => 'แก้ไขการตั้งค่า/ความปลอดภัย',     'badge' => 'badge-draft'],
    'grade_approve'        => ['label' => 'อนุมัติประกาศเกรด ปพ.5',          'badge' => 'badge-published'],
    'conduct_record'       => ['label' => 'บันทึกคะแนนความประพฤติ',        'badge' => 'badge-fair'],
    'conduct_resolve'      => ['label' => 'ปิดเคสส่งต่อฝ่ายกิจการฯ',        'badge' => 'badge-published'],
    'backup_download'      => ['label' => 'ดาวน์โหลดไฟล์สำรองข้อมูล',       'badge' => 'badge-fair'],
    'backup_snapshot'      => ['label' => 'สร้างจุดสำรองข้อมูล',             'badge' => 'badge-draft'],
    'backup_restore'       => ['label' => 'กู้คืนฐานข้อมูลระบบ',             'badge' => 'badge-improve'],
    'academic_promote'     => ['label' => 'เลื่อนชั้นปีการศึกษาทั้งโรงเรียน',   'badge' => 'badge-fair'],
    'system_update'        => ['label' => 'อัปเดตเวอร์ชันระบบ',              'badge' => 'badge-published'],
];

render_admin_layout_start('ผลประเมินผู้สอน ประวัติพิมพ์ & บันทึกความปลอดภัย', 'evaluations');
?>

<!-- ตัวกรองโครงการสอบ + ปุ่มส่งออก CSV -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:14px 20px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <form method="get" action="evaluations.php" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <label class="form-label" style="margin:0; white-space:nowrap;">กรองตามโครงการสอบ:</label>
            <select name="project" class="form-control" style="width:auto; min-width:250px;" onchange="this.form.submit()">
                <option value="0">แสดงทุกโครงการสอบทั้งหมด</option>
                <?php foreach ($projects as $p): ?>
                    <option value="<?= (int)$p['id'] ?>" <?= $filterPid === (int)$p['id'] ? 'selected' : '' ?>>
                        <?= e($p['project_name']) ?> (<?= e($p['semester']) ?>/<?= e($p['academic_year']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="evaluations.php?export=csv<?= $filterPid > 0 ? '&project=' . $filterPid : '' ?>" class="btn btn-primary btn-sm">
                <?= svg_icon('download', 15) ?> ส่งออกผลประเมิน (CSV/Excel)
            </a>
            <a href="settings.php#tab-portal" class="btn btn-secondary btn-sm">
                <?= svg_icon('settings', 15) ?> ตั้งค่าหัวข้อประเมิน &amp; ฟอร์มพิมพ์
            </a>
        </div>
    </div>
</div>

<!-- KPI Summary -->
<div class="stats-grid" style="margin-bottom:22px;">
    <div class="stat-card">
        <div class="stat-icon gold"><?= svg_icon('star', 24) ?></div>
        <div>
            <div class="stat-value"><?= $totalEvaluations > 0 ? number_format($overallAvgScore, 2) . ' / 5.00' : '-' ?></div>
            <div class="stat-label">ความพึงพอใจเฉลี่ยรวม</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue"><?= svg_icon('users', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($totalEvaluations) ?></div>
            <div class="stat-label">จำนวนแบบประเมินที่ได้รับ</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><?= svg_icon('book', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format(count($summaryRows)) ?></div>
            <div class="stat-label">รายวิชาที่ได้รับการประเมิน</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><?= svg_icon('print', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($totalPrintedDocs) ?></div>
            <div class="stat-label">ใบรายงานทางการที่ออกแล้ว</div>
        </div>
    </div>
</div>

<!-- ตารางสรุปผลประเมินครูผู้สอนแยกตามรายวิชา -->
<div class="card" style="margin-bottom:22px;">
    <div class="card-header">
        <h2><?= svg_icon('star', 19) ?> สรุปผลประเมินครูผู้สอนแยกรายวิชา (คะแนนเต็ม 5.00)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>โครงการสอบ</th>
                    <th>รหัสวิชา / ชื่อรายวิชา</th>
                    <th>ครูผู้สอน</th>
                    <th class="text-center">ผู้ประเมิน</th>
                    <th class="text-center">ข้อ 1</th>
                    <th class="text-center">ข้อ 2</th>
                    <th class="text-center">ข้อ 3</th>
                    <th class="text-center">ข้อ 4</th>
                    <th class="text-center">ข้อ 5</th>
                    <th class="text-center">เฉลี่ยรวม</th>
                    <th class="text-center">ระดับคุณภาพ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($summaryRows)): ?>
                    <tr>
                        <td colspan="11" class="text-center" style="padding:30px; color:var(--text-muted);">
                            ยังไม่มีข้อมูลการประเมินครูผู้สอน
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($summaryRows as $r): ?>
                        <?php $lvl = teacher_eval_level((float)$r['avg_total']); ?>
                        <tr>
                            <td>
                                <strong><?= e($r['project_name']) ?></strong>
                                <div style="font-size:12px; color:var(--text-muted);"><?= e($r['semester']) ?>/<?= e($r['academic_year']) ?></div>
                            </td>
                            <td>
                                <strong><?= e($r['subject_code']) ?></strong>
                                <div style="font-size:12.5px; color:var(--text-muted);"><?= e($r['subject_name']) ?></div>
                            </td>
                            <td><?= e($r['teacher_name']) ?></td>
                            <td class="text-center"><strong><?= (int)$r['total_responses'] ?></strong> คน</td>
                            <td class="text-center"><?= number_format((float)$r['avg_q1'], 2) ?></td>
                            <td class="text-center"><?= number_format((float)$r['avg_q2'], 2) ?></td>
                            <td class="text-center"><?= number_format((float)$r['avg_q3'], 2) ?></td>
                            <td class="text-center"><?= number_format((float)$r['avg_q4'], 2) ?></td>
                            <td class="text-center"><?= number_format((float)$r['avg_q5'], 2) ?></td>
                            <td class="text-center"><strong style="color:var(--primary); font-size:15px;"><?= number_format((float)$r['avg_total'], 2) ?></strong></td>
                            <td class="text-center"><span class="badge <?= e($lvl['class']) ?>"><?= e($lvl['label']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-body" style="padding:12px 20px; background:var(--surface-soft); border-top:1px solid var(--border); font-size:12.5px; color:var(--text-muted);">
        <strong>คำอธิบายหัวข้อประเมิน:</strong>
        <?php foreach ($evalQuestions as $idx => $qt): ?>
            <span style="margin-right:12px;"><strong>ข้อ <?= $idx ?>:</strong> <?= e($qt) ?></span>
        <?php endforeach; ?>
    </div>
</div>

<!-- ข้อเสนอแนะเพิ่มเติมจากนักเรียน (ไม่ระบุชื่อผู้ประเมิน) -->
<div class="card" style="margin-bottom:22px;">
    <div class="card-header">
        <h2><?= svg_icon('clipboard', 19) ?> ข้อเสนอแนะเพิ่มเติมจากนักเรียน (ไม่เปิดเผยชื่อผู้ประเมิน)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:150px;">วัน-เวลา</th>
                    <th>รายวิชา / ครูผู้สอน</th>
                    <th class="text-center" style="width:90px;">คะแนน</th>
                    <th>ข้อเสนอแนะ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($comments)): ?>
                    <tr>
                        <td colspan="4" class="text-center" style="padding:26px; color:var(--text-muted);">ยังไม่มีข้อเสนอแนะเพิ่มเติม</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($comments as $cm): ?>
                        <tr>
                            <td style="font-size:12.5px; color:var(--text-muted);"><?= e(format_thai_datetime($cm['created_at'])) ?></td>
                            <td>
                                <strong><?= e($cm['subject_code']) ?> <?= e($cm['subject_name']) ?></strong>
                                <div style="font-size:12px; color:var(--text-muted);">ครูผู้สอน: <?= e($cm['teacher_name']) ?> (<?= e($cm['project_name']) ?>)</div>
                            </td>
                            <td class="text-center"><strong><?= number_format((float)$cm['avg_score'], 2) ?></strong></td>
                            <td><?= nl2br(e($cm['comment'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ประวัติการพิมพ์ใบรายงานผลสอบทางการ (Print Audit Trail) -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('verified', 19) ?> ประวัติการออกและพิมพ์ใบรายงานผลสอบทางการล่าสุด</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>วัน-เวลาที่พิมพ์</th>
                    <th>เลขที่เอกสาร</th>
                    <th>นักเรียน</th>
                    <th>เครือข่าย &amp; IP ที่สั่งพิมพ์</th>
                    <th>อุปกรณ์</th>
                    <th class="text-center">ตรวจสอบ / ดูเอกสาร</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($printedDocs)): ?>
                    <tr>
                        <td colspan="6" class="text-center" style="padding:26px; color:var(--text-muted);">ยังไม่มีประวัติการพิมพ์ใบรายงานผลสอบทางการ</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($printedDocs as $pd): ?>
                        <tr>
                            <td style="font-size:12.5px;"><?= e(format_thai_datetime_full($pd['printed_at'])) ?></td>
                            <td>
                                <strong><?= e($pd['doc_code']) ?></strong>
                                <div style="font-size:11.5px; color:var(--text-muted);">SHA-256: <?= e(strtoupper(substr((string)$pd['doc_hash'], 0, 12))) ?></div>
                            </td>
                            <td>
                                <strong><?= e($pd['student_name']) ?></strong>
                                <div style="font-size:12px; color:var(--text-muted);">รหัส <?= e($pd['student_id']) ?> (<?= e($pd['student_level']) ?><?= $pd['student_room'] !== '' ? '/' . e($pd['student_room']) : '' ?>)</div>
                            </td>
                            <td>
                                <div><?= e($pd['printed_network']) ?></div>
                                <div style="font-size:12px; color:var(--text-muted);">IP: <strong><?= e($pd['printed_ip']) ?></strong></div>
                            </td>
                            <td style="font-size:12.5px; color:var(--text-muted);"><?= e($pd['printed_device']) ?></td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:6px;">
                                    <a href="../report_print.php?doc=<?= rawurlencode((string)$pd['verify_token']) ?>" target="_blank" class="btn btn-secondary btn-sm">
                                        <?= svg_icon('print', 14) ?> ดู A4
                                    </a>
                                    <a href="../verify.php?code=<?= rawurlencode((string)$pd['verify_token']) ?>" target="_blank" class="btn btn-primary btn-sm">
                                        <?= svg_icon('verified', 14) ?> ตรวจ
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

<!-- บันทึกความปลอดภัยและประวัติการใช้งานระบบ (Security & PDPA Audit Log) -->
<div class="card" id="securityAuditLog" style="margin-top:22px;">
    <div class="card-header" style="flex-wrap:wrap; gap:10px;">
        <h2><?= svg_icon('shield', 19) ?> บันทึกความปลอดภัยระบบ (Security &amp; PDPA Audit Log)</h2>
        <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <form method="get" action="evaluations.php" style="display:flex; gap:6px; align-items:center;">
                <?php if ($filterPid > 0): ?><input type="hidden" name="project" value="<?= $filterPid ?>"><?php endif; ?>
                <select name="audit_action" class="form-control" style="width:auto; padding:5px 8px; font-size:13px;" onchange="this.form.submit()">
                    <option value="">ทุกเหตุการณ์ (60 รายการล่าสุด)</option>
                    <?php foreach ($auditActionLabels as $code => $meta): ?>
                        <option value="<?= e($code) ?>" <?= $auditActionFilter === $code ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
            <a href="evaluations.php?export=audit_csv" class="btn btn-secondary btn-sm">
                <?= svg_icon('download', 14) ?> ส่งออก CSV Audit Log
            </a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:155px;">วัน-เวลา</th>
                    <th style="width:170px;">เหตุการณ์</th>
                    <th style="width:180px;">ผู้ดำเนินการ</th>
                    <th>เป้าหมาย / รายละเอียด</th>
                    <th style="width:150px;">IP &amp; อุปกรณ์</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($securityAuditRows)): ?>
                    <tr>
                        <td colspan="5" class="text-center" style="padding:26px; color:var(--text-muted);">ยังไม่มีบันทึกความปลอดภัยในเงื่อนไขที่เลือก</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($securityAuditRows as $al): ?>
                        <?php
                        $acCode = (string)$al['action_code'];
                        $acMeta = $auditActionLabels[$acCode] ?? ['label' => $acCode, 'badge' => 'badge-draft'];
                        ?>
                        <tr>
                            <td style="font-size:12.5px;"><?= e(format_thai_datetime_full((string)$al['created_at'])) ?></td>
                            <td><span class="badge <?= e($acMeta['badge']) ?>"><?= e($acMeta['label']) ?></span></td>
                            <td>
                                <strong><?= e((string)($al['actor_name'] ?: $al['actor_id'] ?: '-')) ?></strong>
                                <div style="font-size:11.5px; color:var(--text-muted);"><?= e((string)$al['actor_role']) ?><?= $al['actor_id'] !== '' ? ' · ' . e((string)$al['actor_id']) : '' ?></div>
                            </td>
                            <td style="font-size:13px;">
                                <?php if ($al['target_info'] !== ''): ?><strong><?= e((string)$al['target_info']) ?></strong><?php endif; ?>
                                <?php if ($al['detail'] !== ''): ?><div style="font-size:12px; color:var(--text-muted);"><?= e((string)$al['detail']) ?></div><?php endif; ?>
                            </td>
                            <td style="font-size:12px;">
                                <div><strong><?= e((string)$al['ip_address']) ?></strong></div>
                                <div style="color:var(--text-muted);"><?= e((string)$al['user_agent']) ?></div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_admin_layout_end(); ?>

