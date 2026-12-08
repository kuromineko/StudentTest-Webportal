<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$teacher  = require_teacher('../');
$assigned = get_teacher_assigned_subjects((string)$teacher['teacher_code']);

$totalSubj   = count($assigned);
$totalQ      = 0;
$totalKeyed  = 0;
$totalGraded = 0;
foreach ($assigned as $a) {
    $totalQ += (int)$a['question_count'];
    if ((int)$a['key_sets_count'] > 0) {
        $totalKeyed++;
    }
    $totalGraded += (int)$a['graded_count'];
}

render_teacher_layout_start('รายวิชาที่รับผิดชอบ (หน้าหลักครูผู้สอน)', 'dashboard');
?>

<div class="stats-grid" style="margin-bottom:22px;">
    <div class="stat-card">
        <div class="stat-icon green"><?= svg_icon('book', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($totalSubj) ?></div>
            <div class="stat-label">รายวิชาที่ได้รับมอบหมาย</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue"><?= svg_icon('clipboard', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($totalQ) ?></div>
            <div class="stat-label">จำนวนข้อสอบในคลังรวม</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon gold"><?= svg_icon('shuffle', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($totalKeyed) ?> / <?= number_format($totalSubj) ?></div>
            <div class="stat-label">วิชาที่มีเฉลยพร้อมตรวจ OMR</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><?= svg_icon('award', 24) ?></div>
        <div>
            <div class="stat-value"><?= number_format($totalGraded) ?></div>
            <div class="stat-label">กระดาษคำตอบที่ตรวจบันทึกแล้ว</div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('clipboard', 19) ?> รายวิชาสอบทั้งหมดของ <?= e($teacher['full_name']) ?> (<?= e($teacher['teacher_code']) ?>)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>โครงการสอบ</th>
                    <th>รายวิชา / ระดับชั้น</th>
                    <th class="text-center">คลังข้อสอบ</th>
                    <th class="text-center">ชุดเฉลย</th>
                    <th class="text-center">ตรวจแล้ว</th>
                    <th class="text-center">ขั้นตอนการทำงาน</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assigned)): ?>
                    <tr>
                        <td colspan="6" class="text-center" style="padding:40px 20px; color:var(--text-muted);">
                            ยังไม่มีรายวิชาที่ได้รับมอบหมายสำหรับรหัสครู <strong><?= e($teacher['teacher_code']) ?></strong><br>
                            กรุณาแจ้งฝ่ายวิชาการมอบหมายรายวิชาให้คุณที่เมนู <strong>3. โครงการสอบ &amp; มอบหมายวิชา</strong>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($assigned as $es): ?>
                        <?php
                        $esId   = (int)$es['id'];
                        $qCnt   = (int)$es['question_count'];
                        $kCnt   = (int)$es['key_sets_count'];
                        $gCnt   = (int)$es['graded_count'];
                        $tStu   = (int)$es['target_students'];
                        ?>
                        <tr>
                            <td>
                                <strong><?= e($es['project_name']) ?></strong>
                                <div style="font-size:12px; color:var(--text-muted);">ภาคเรียน <?= e($es['semester']) ?>/<?= e($es['academic_year']) ?></div>
                            </td>
                            <td>
                                <strong><?= e($es['subject_code']) ?></strong> — <?= e($es['subject_name']) ?>
                                <div style="font-size:12px; color:var(--text-muted);">ระดับชั้น <?= e($es['class_level']) ?> · คะแนนเต็ม <?= (int)$es['total_questions'] ?> ข้อ</div>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= $qCnt > 0 ? 'badge-fair' : 'badge-draft' ?>"><?= $qCnt ?> ข้อ</span>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= $kCnt > 0 ? 'badge-published' : 'badge-draft' ?>"><?= $kCnt > 0 ? $kCnt . ' ชุด' : 'ยังไม่สร้าง' ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= $gCnt > 0 ? 'badge-excellent' : 'badge-draft' ?>">
                                    <?= $gCnt ?><?= $tStu > 0 ? ' / ' . $tStu : '' ?> คน
                                </span>
                            </td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:5px; flex-wrap:wrap; justify-content:center;">
                                    <a href="questions.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm" title="จัดการคลังข้อสอบ">
                                        <?= svg_icon('book', 13) ?> คลังข้อสอบ
                                    </a>
                                    <a href="exam_paper.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm" title="สร้างชุดข้อสอบและเฉลย">
                                        <?= svg_icon('shuffle', 13) ?> ชุดข้อสอบ/เฉลย
                                    </a>
                                    <a href="answer_sheet.php?es_id=<?= $esId ?>" class="btn btn-secondary btn-sm" title="พิมพ์กระดาษคำตอบ OMR">
                                        <?= svg_icon('omr', 13) ?> กระดาษ OMR
                                    </a>
                                    <a href="omr_grader.php?es_id=<?= $esId ?>" class="btn btn-success btn-sm" title="ตรวจข้อสอบ OMR อัตโนมัติ">
                                        <?= svg_icon('camera', 13) ?> ตรวจ OMR
                                    </a>
                                    <a href="score_report.php?es_id=<?= $esId ?>" class="btn btn-primary btn-sm" title="รายงานผลคะแนนรายวิชา">
                                        <?= svg_icon('chart', 13) ?> รายงาน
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

<?php render_teacher_layout_end(); ?>

