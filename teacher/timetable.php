<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$teacher = require_teacher('../');
$pdo     = db();
$defTerm = current_academic_term();

$semester = trim((string)($_GET['semester'] ?? $defTerm['semester']));
$acadYear = trim((string)($_GET['year'] ?? $defTerm['academic_year']));
$tCode    = (string)$teacher['teacher_code'];

$stmt = $pdo->prepare('
    SELECT * FROM class_timetables
    WHERE semester = :s AND academic_year = :y AND teacher_code = :tc
    ORDER BY day_of_week ASC, period_no ASC
');
$stmt->execute([':s' => $semester, ':y' => $acadYear, ':tc' => $tCode]);
$rows = $stmt->fetchAll();

$grid = [];
foreach ($rows as $r) {
    $grid[(int)$r['day_of_week']][(int)$r['period_no']] = $r;
}
$ttCfg      = school_timetable_config();
$periods    = $ttCfg['periods'];
$lunchAfter = (int)$ttCfg['lunch_after'];
$lunchText  = $ttCfg['lunch_label'] . ' (' . $ttCfg['lunch_start'] . '–' . $ttCfg['lunch_end'] . ')';

render_teacher_layout_start('ตารางสอนของฉัน (จันทร์–ศุกร์)', 'timetable');
?>

<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:12px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
        <form method="get" action="timetable.php" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <label class="form-label" style="margin:0;">ภาคเรียน:</label>
            <input type="text" name="semester" class="form-control" style="width:58px; text-align:center;" value="<?= e($semester) ?>">
            <label class="form-label" style="margin:0;">ปีการศึกษา:</label>
            <input type="text" name="year" class="form-control" style="width:76px; text-align:center;" value="<?= e($acadYear) ?>">
            <button type="submit" class="btn btn-secondary btn-sm">แสดงตารางสอน</button>
        </form>
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <span class="badge badge-published">รวมภาระงานสอน <?= count($rows) ?> คาบ / สัปดาห์</span>
            <a href="../timetable_print.php?mode=teacher&semester=<?= rawurlencode($semester) ?>&year=<?= rawurlencode($acadYear) ?>" target="_blank" class="btn btn-primary btn-sm">
                <?= svg_icon('print', 14) ?> พิมพ์ตารางสอนทางการ (A4 แนวนอน)
            </a>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('timetable', 18) ?> ตารางสอนของ <?= e($teacher['full_name']) ?> (ภาคเรียนที่ <?= e($semester) ?>/<?= e($acadYear) ?>)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table" style="table-layout:fixed; min-width:920px;">
            <thead>
                <tr>
                    <th class="text-center" style="width:92px;">วัน / คาบ</th>
                    <?php foreach ($periods as $pNo => $pTime): ?>
                        <th class="text-center">คาบ <?= $pNo ?><br><span style="font-size:11px; font-weight:400;"><?= e($pTime[0]) ?>–<?= e($pTime[1]) ?></span></th>
                        <?php if ($lunchAfter > 0 && $pNo === $lunchAfter): ?>
                            <th class="text-center" style="width:46px; background:#FEF9C3; color:#854D0E;">พัก</th>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php for ($d = 1; $d <= 5; $d++): ?>
                    <tr>
                        <td class="text-center" style="background:#F1F5F9; font-weight:700; color:var(--primary);">วัน<?= e(thai_weekday_short($d)) ?></td>
                        <?php foreach ($periods as $pNo => $pTime): ?>
                            <?php $cell = $grid[$d][$pNo] ?? null; ?>
                            <td style="padding:8px 6px; vertical-align:top; background:<?= $cell ? '#ECFDF5' : '#fff' ?>;">
                                <?php if ($cell): ?>
                                    <div style="font-size:11.5px; font-weight:700; color:#15803D;"><?= e($cell['subject_code']) ?></div>
                                    <div style="font-size:12.5px; font-weight:700; line-height:1.25;"><?= e($cell['subject_name']) ?></div>
                                    <div style="font-size:11.5px; color:var(--primary); font-weight:700; margin-top:3px;">ชั้น <?= e($cell['class_level']) ?>/<?= e($cell['room']) ?></div>
                                    <?php if ($cell['classroom'] !== ''): ?>
                                        <div style="font-size:11px; color:var(--text-muted);"><?= e($cell['classroom']) ?></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div style="text-align:center; color:#E2E8F0;">-</div>
                                <?php endif; ?>
                            </td>
                            <?php if ($lunchAfter > 0 && $pNo === $lunchAfter && $d === 1): ?>
                                <td rowspan="5" class="text-center" style="background:#FEFCE8; color:#854D0E; font-weight:700; writing-mode:vertical-rl; font-size:12.5px;"><?= e($lunchText) ?></td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_teacher_layout_end(); ?>

