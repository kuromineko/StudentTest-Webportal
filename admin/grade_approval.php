<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('grade_approval.php');
    }
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'toggle_publish') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('UPDATE grade_structures SET is_published = CASE WHEN is_published = 1 THEN 0 ELSE 1 END WHERE id = :id')
                ->execute([':id' => $id]);
            db_log_audit('grade_approve', "structure #{$id}", 'สลับสถานะอนุมัติประกาศเกรดรายวิชา');
            set_flash('success', 'อัปเดตสถานะการอนุมัติประกาศเกรดเรียบร้อยแล้ว');
        }
    } elseif ($action === 'publish_all') {
        $sem  = trim((string)($_POST['semester'] ?? ''));
        $year = trim((string)($_POST['academic_year'] ?? ''));
        if ($sem !== '' && $year !== '') {
            $pdo->prepare('UPDATE grade_structures SET is_published = 1 WHERE semester = :s AND academic_year = :y')
                ->execute([':s' => $sem, ':y' => $year]);
            db_log_audit('grade_approve', "ภาคเรียน {$sem}/{$year}", 'อนุมัติและเปิดประกาศเกรดทุกรายวิชา');
            set_flash('success', "อนุมัติและเปิดประกาศเกรดทุกรายวิชาในภาคเรียนที่ {$sem}/{$year} ให้นักเรียนตรวจสอบได้แล้ว");
        }
    }
    redirect('grade_approval.php');
}

$rows = $pdo->query("
    SELECT gs.*,
           COUNT(gr.id) AS graded_cnt,
           AVG(gr.total_score) AS avg_total,
           SUM(CASE WHEN gr.grade_code IN ('4','3.5','3') THEN 1 ELSE 0 END) AS good_up_cnt,
           SUM(CASE WHEN gr.grade_code IN ('0','ร','มส.') THEN 1 ELSE 0 END) AS fail_cnt
    FROM grade_structures gs
    LEFT JOIN grade_records gr ON gr.structure_id = gs.id
    GROUP BY gs.id
    ORDER BY gs.academic_year DESC, gs.semester DESC, gs.class_level ASC, gs.subject_code ASC
")->fetchAll();

$defTerm = current_academic_term();

render_admin_layout_start('ตรวจสรุปผลการเรียน & อนุมัติเกรด (ปพ.5)', 'grade_approval');
?>

<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:14px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
        <div>
            <strong style="color:var(--primary); font-size:15px;">ระบบตรวจสอบและอนุมัติประกาศผลการเรียน (ปพ.5)</strong>
            <div style="font-size:13px; color:var(--text-muted);">เมื่อฝ่ายวิชาการกด "อนุมัติประกาศเกรด" นักเรียนจะเห็นคะแนนเก็บ คะแนนสอบ เกรด 8 ระดับ และเกรดเฉลี่ย (GPA) ในหมวดผลการเรียนได้ทันที</div>
        </div>
        <?php if (!empty($rows)): ?>
            <form method="post" action="grade_approval.php" onsubmit="return confirm('ยืนยันอนุมัติเปิดประกาศเกรดทุกรายวิชาในภาคเรียนที่ <?= e($defTerm['semester']) ?>/<?= e($defTerm['academic_year']) ?> ?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="publish_all">
                <input type="hidden" name="semester" value="<?= e($defTerm['semester']) ?>">
                <input type="hidden" name="academic_year" value="<?= e($defTerm['academic_year']) ?>">
                <button type="submit" class="btn btn-success btn-sm">
                    <?= svg_icon('check_circle', 15) ?> อนุมัติประกาศเกรดทั้งหมด (<?= e($defTerm['semester']) ?>/<?= e($defTerm['academic_year']) ?>)
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('grade', 18) ?> รายวิชาที่ครูผู้สอนส่งคะแนนและตัดเกรดแล้ว (<?= count($rows) ?> รายวิชา)</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="text-center" style="width:90px;">ภาคเรียน</th>
                    <th>รายวิชา / ระดับชั้น</th>
                    <th style="width:160px;">ครูผู้สอน</th>
                    <th class="text-center" style="width:85px;">บันทึกแล้ว</th>
                    <th class="text-center" style="width:90px;">คะแนนเฉลี่ย</th>
                    <th class="text-center" style="width:90px;">ได้ 3 ขึ้นไป</th>
                    <th class="text-center" style="width:85px;">0 / ร / มส.</th>
                    <th class="text-center" style="width:125px;">สถานะประกาศ</th>
                    <th class="text-center" style="width:200px;">จัดการ / พิมพ์ ปพ.5</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="9" class="text-center" style="padding:36px; color:var(--text-muted);">
                            ยังไม่มีรายวิชาที่ครูผู้สอนบันทึกคะแนนในระบบตัดเกรด (ปพ.5)<br>
                            ครูผู้สอนสามารถกรอกคะแนนเก็บ ดึงคะแนน OMR และตัดเกรดได้ที่เมนู <strong>หมวด 2 : เก็บคะแนน &amp; ตัดเกรด (ปพ.5)</strong>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <?php $pub = (int)$r['is_published'] === 1; ?>
                        <tr>
                            <td class="text-center"><strong><?= e($r['semester']) ?>/<?= e($r['academic_year']) ?></strong></td>
                            <td>
                                <strong><?= e($r['subject_code']) ?> <?= e($r['subject_name']) ?></strong>
                                <div style="font-size:12px; color:var(--text-muted);">ระดับชั้น <?= e($r['class_level']) ?> · <?= e((string)$r['credits']) ?> หน่วยกิต</div>
                            </td>
                            <td><?= e($r['teacher_name'] ?: '-') ?></td>
                            <td class="text-center"><strong><?= (int)$r['graded_cnt'] ?></strong> คน</td>
                            <td class="text-center"><?= $r['avg_total'] !== null ? number_format((float)$r['avg_total'], 2) : '-' ?></td>
                            <td class="text-center"><span class="badge badge-excellent"><?= (int)$r['good_up_cnt'] ?> คน</span></td>
                            <td class="text-center">
                                <span class="badge <?= (int)$r['fail_cnt'] > 0 ? 'badge-improve' : 'badge-draft' ?>"><?= (int)$r['fail_cnt'] ?> คน</span>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= $pub ? 'badge-published' : 'badge-draft' ?>">
                                    <?= $pub ? 'อนุมัติประกาศแล้ว' : 'รอตรวจอนุมัติ' ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:5px; flex-wrap:wrap; justify-content:center;">
                                    <a href="../teacher/gradebook_print.php?struct_id=<?= (int)$r['id'] ?>" target="_blank" class="btn btn-secondary btn-sm">
                                        <?= svg_icon('print', 13) ?> ปพ.5
                                    </a>
                                    <form method="post" action="grade_approval.php" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_publish">
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn <?= $pub ? 'btn-warning' : 'btn-success' ?> btn-sm">
                                            <?= $pub ? 'ปิดซ่อน' : 'อนุมัติประกาศ' ?>
                                        </button>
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

<?php render_admin_layout_end(); ?>

