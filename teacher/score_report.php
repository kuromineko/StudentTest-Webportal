<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/spreadsheet.php';

$teacher  = require_teacher('../');
$pdo      = db();
$s        = get_settings();
$assigned = get_teacher_assigned_subjects((string)$teacher['teacher_code']);

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$activeSubject = resolve_teacher_exam_subject($esId, $teacher);

if (!$activeSubject) {
    set_flash('info', 'กรุณาเปิดชุดข้อสอบของรายวิชาที่ท่านสอนก่อนดูรายงานผลคะแนนสอบ');
    redirect('exam_submit.php');
}

$esId        = (int)$activeSubject['id'];
$projectId   = (int)$activeSubject['portal_project_id'];
$subjectCode = (string)$activeSubject['subject_code'];
$classLevel  = (string)$activeSubject['class_level'];
$maxScore    = max(1, (int)$activeSubject['total_questions'] ?: 50);
$roomFilter  = trim((string)($_GET['room'] ?? ''));

// รายการห้องเรียนในชั้นนี้
$roomStmt = $pdo->prepare("SELECT DISTINCT room FROM students WHERE (:lvl = '' OR level = :lvl2) AND room != '' ORDER BY CAST(room AS INTEGER), room");
$roomStmt->execute([':lvl' => $classLevel, ':lvl2' => $classLevel]);
$rooms = $roomStmt->fetchAll(PDO::FETCH_COLUMN);

// ดึงรายชื่อนักเรียนและคะแนนสอบรายวิชานี้
$sql = "
    SELECT st.student_id, st.student_name, st.level, st.room, er.score, er.imported_at
    FROM students st
    LEFT JOIN exam_results er
        ON er.portal_project_id = :pid AND er.subject_code = :sc AND er.student_id = st.student_id
    WHERE (:lvl = '' OR st.level = :lvl2)
";
$params = [':pid' => $projectId, ':sc' => $subjectCode, ':lvl' => $classLevel, ':lvl2' => $classLevel];
if ($roomFilter !== '') {
    $sql .= ' AND st.room = :rm';
    $params[':rm'] = $roomFilter;
}
$sql .= ' ORDER BY CAST(st.room AS INTEGER), st.room, st.student_id ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// คำนวณสถิติวัดผล (เข้าสอบ, ขาดสอบ, สูงสุด, ต่ำสุด, ค่าเฉลี่ย, S.D., ผ่านเกณฑ์, แยกระดับคุณภาพ)
$totalStu   = count($rows);
$scoresList = [];
$passCount  = 0;
$tierCount  = [
    'excellent' => 0,
    'good'      => 0,
    'fair'      => 0,
    'improve'   => 0,
];
foreach ($rows as $r) {
    if ($r['score'] !== null) {
        $sc  = (float)$r['score'];
        $pct = ($sc / $maxScore) * 100.0;
        $scoresList[] = $sc;
        if ($pct >= 50.0) {
            $passCount++;
        }
        if ($pct >= 80.0) {
            $tierCount['excellent']++;
        } elseif ($pct >= 70.0) {
            $tierCount['good']++;
        } elseif ($pct >= 50.0) {
            $tierCount['fair']++;
        } else {
            $tierCount['improve']++;
        }
    }
}
$testedCount = count($scoresList);
$absentCount = $totalStu - $testedCount;
$maxGot      = $testedCount > 0 ? max($scoresList) : 0.0;
$minGot      = $testedCount > 0 ? min($scoresList) : 0.0;
$avgScore    = $testedCount > 0 ? (array_sum($scoresList) / $testedCount) : 0.0;
$sdScore     = 0.0;
if ($testedCount > 1) {
    $sumSq = 0.0;
    foreach ($scoresList as $sc) {
        $sumSq += ($sc - $avgScore) * ($sc - $avgScore);
    }
    $sdScore = sqrt($sumSq / $testedCount);
}
$passPct = $testedCount > 0 ? round(($passCount / $testedCount) * 100, 1) : 0.0;

// ส่งออก Excel (.xlsx) รายวิชานี้
if (isset($_GET['export']) && $_GET['export'] === 'xlsx') {
    $xlRows = [];
    $seq = 1;
    foreach ($rows as $r) {
        $hasSc = ($r['score'] !== null);
        $sc    = $hasSc ? (float)$r['score'] : 0.0;
        $pct   = $hasSc ? round(($sc / $maxScore) * 100, 1) : 0.0;
        $ev    = $hasSc ? score_evaluation($pct)['label'] : 'ขาดสอบ / ยังไม่เข้าสอบ';
        $xlRows[] = [
            (string)$seq++,
            (string)$r['student_id'],
            (string)$r['student_name'],
            $r['level'] . ($r['room'] !== '' ? '/' . $r['room'] : ''),
            $hasSc ? format_score_num($sc) : '-',
            (string)$maxScore,
            $hasSc ? number_format($pct, 1) . '%' : '-',
            $ev,
        ];
    }
    $xlRows[] = ['', '', 'สรุปสถิติ', 'เข้าสอบ ' . $testedCount . '/' . $totalStu, 'เฉลี่ย ' . number_format($avgScore, 2), 'S.D. ' . number_format($sdScore, 2), 'ผ่าน ' . $passPct . '%', 'สูงสุด ' . format_score_num($maxGot) . ' / ต่ำสุด ' . format_score_num($minGot)];

    $safeCode = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $subjectCode);
    StSpreadsheet::downloadXlsx('score_report_' . $safeCode . '_' . date('Ymd') . '.xlsx', [[
        'name'    => $subjectCode . '_' . $classLevel,
        'headers' => ['ที่', 'รหัสนักเรียน', 'ชื่อ - นามสกุล', 'ชั้น/ห้อง', 'คะแนนที่ได้', 'คะแนนเต็ม', 'ร้อยละ', 'ผลการประเมิน'],
        'rows'    => $xlRows,
        'widths'  => [8, 16, 32, 12, 14, 12, 12, 20],
    ]]);
}

render_teacher_layout_start('รายงานผลคะแนนรายวิชา', 'score_report', $activeSubject);
?>

<!-- แถบควบคุมเลือกวิชา/ห้อง + ปุ่มพิมพ์ทางการ/Export -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <form method="get" action="score_report.php" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <select name="es_id" class="form-control" style="width:auto; min-width:250px;" onchange="this.form.submit()">
                <?php foreach ($assigned as $a): ?>
                    <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === $esId ? 'selected' : '' ?>>
                        <?= e($a['subject_code']) ?> <?= e($a['subject_name']) ?> (<?= e($a['class_level']) ?> — <?= e($a['project_name']) ?>)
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
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="roster_print.php?es_id=<?= $esId ?>&room=<?= rawurlencode($roomFilter) ?>" target="_blank" class="btn btn-secondary btn-sm">
                <?= svg_icon('list', 14) ?> พิมพ์รายชื่อ / ใบเช็คชื่อ / ใบกรอกคะแนน
            </a>
            <a href="score_report_print.php?es_id=<?= $esId ?>&room=<?= rawurlencode($roomFilter) ?>" target="_blank" class="btn btn-primary btn-sm">
                <?= svg_icon('print', 14) ?> พิมพ์แบบรายงานทางการ (A4)
            </a>
            <a href="score_report.php?es_id=<?= $esId ?>&room=<?= rawurlencode($roomFilter) ?>&export=xlsx" class="btn btn-success btn-sm">
                <?= svg_icon('excel', 14) ?> ส่งออก Excel (.xlsx)
            </a>
        </div>
    </div>
</div>

<!-- การ์ดสถิติ 4 ช่อง -->
<div class="stats-grid" style="margin-bottom:18px;">
    <div class="stat-card">
        <div class="stat-icon blue"><?= svg_icon('users', 24) ?></div>
        <div>
            <div class="stat-value"><?= $testedCount ?> / <?= $totalStu ?></div>
            <div class="stat-label">เข้าสอบแล้ว (ขาดสอบ/ยังไม่สอบ <?= $absentCount ?> คน)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon gold"><?= svg_icon('chart', 24) ?></div>
        <div>
            <div class="stat-value"><?= $testedCount > 0 ? number_format($avgScore, 2) : '-' ?></div>
            <div class="stat-label">คะแนนเฉลี่ย (S.D. = <?= $testedCount > 1 ? number_format($sdScore, 2) : '-' ?>)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><?= svg_icon('trend', 24) ?></div>
        <div>
            <div class="stat-value"><?= $testedCount > 0 ? format_score_num($maxGot) . ' / ' . format_score_num($minGot) : '-' ?></div>
            <div class="stat-label">คะแนนสูงสุด / ต่ำสุด (เต็ม <?= $maxScore ?>)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><?= svg_icon('award', 24) ?></div>
        <div>
            <div class="stat-value"><?= $testedCount > 0 ? number_format($passPct, 1) . '%' : '-' ?></div>
            <div class="stat-label">ผ่านเกณฑ์ ≥50% (<?= $passCount ?> คน)</div>
        </div>
    </div>
</div>

<!-- แถบสรุปจำนวนนักเรียนแยกตามระดับคุณภาพ -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; font-size:13.5px;">
        <strong style="color:var(--primary);"><?= svg_icon('award', 15) ?> สรุประดับคุณภาพผลการสอบ:</strong>
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <span class="badge badge-excellent">ดีเยี่ยม (≥80%): <?= $tierCount['excellent'] ?> คน</span>
            <span class="badge badge-good">ดี (70–79%): <?= $tierCount['good'] ?> คน</span>
            <span class="badge badge-fair">พอใช้ (50–69%): <?= $tierCount['fair'] ?> คน</span>
            <span class="badge badge-improve">ควรปรับปรุง (&lt;50%): <?= $tierCount['improve'] ?> คน</span>
            <span class="badge badge-draft">ขาดสอบ/ยังไม่สอบ: <?= $absentCount ?> คน</span>
        </div>
    </div>
</div>

<!-- ตารางคะแนนรายบุคคล -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('clipboard', 19) ?> ตารางผลคะแนน: <?= e($subjectCode) ?> <?= e($activeSubject['subject_name']) ?> (ชั้น <?= e($classLevel) ?><?= $roomFilter !== '' ? '/' . e($roomFilter) : '' ?>)</h2>
        <a href="score_report_print.php?es_id=<?= $esId ?>&room=<?= rawurlencode($roomFilter) ?>" target="_blank" class="btn btn-secondary btn-sm">
            <?= svg_icon('eye', 14) ?> ดูตัวอย่างเอกสารราชการ A4
        </a>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="text-center" style="width:55px;">ที่</th>
                    <th style="width:120px;">รหัสนักเรียน</th>
                    <th>ชื่อ - นามสกุล</th>
                    <th class="text-center" style="width:95px;">ชั้น/ห้อง</th>
                    <th class="text-center" style="width:110px;">คะแนนที่ได้</th>
                    <th class="text-center" style="width:95px;">ร้อยละ</th>
                    <th class="text-center" style="width:140px;">ผลการประเมิน</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="7" class="text-center" style="padding:28px; color:var(--text-muted);">ไม่พบรายชื่อนักเรียนในเงื่อนไขที่เลือก</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $idx => $r): ?>
                        <?php
                        $hasSc = ($r['score'] !== null);
                        $sc    = $hasSc ? (float)$r['score'] : 0.0;
                        $pct   = $hasSc ? round(($sc / $maxScore) * 100, 1) : 0.0;
                        $ev    = $hasSc ? score_evaluation($pct) : ['label' => 'ขาดสอบ / ยังไม่เข้าสอบ', 'class' => 'badge-draft'];
                        ?>
                        <tr>
                            <td class="text-center"><?= $idx + 1 ?></td>
                            <td><strong><?= e($r['student_id']) ?></strong></td>
                            <td><?= e($r['student_name']) ?></td>
                            <td class="text-center"><?= e($r['level']) ?><?= $r['room'] !== '' ? '/' . e($r['room']) : '' ?></td>
                            <td class="text-center">
                                <?php if ($hasSc): ?>
                                    <strong><?= format_score_num($sc) ?></strong> / <?= $maxScore ?>
                                <?php else: ?>
                                    <span style="color:var(--text-muted);">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center"><?= $hasSc ? number_format($pct, 1) . '%' : '-' ?></td>
                            <td class="text-center"><span class="badge <?= e($ev['class']) ?>"><?= e($ev['label']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_teacher_layout_end(); ?>
