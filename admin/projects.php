<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo = db();

// Handle Toggle Publish / Delete Project
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('projects.php');
    }

    $action = (string)($_POST['action'] ?? '');
    $pid    = (int)($_POST['project_id'] ?? 0);

    if ($action === 'toggle_publish' && $pid > 0) {
        $stmt = $pdo->prepare('UPDATE exam_projects SET is_published = CASE WHEN is_published = 1 THEN 0 ELSE 1 END WHERE id = :id');
        $stmt->execute([':id' => $pid]);
        set_flash('success', 'อัปเดตสถานะการประกาศผลสอบเรียบร้อยแล้ว');
    } elseif ($action === 'delete_project' && $pid > 0) {
        $stmt = $pdo->prepare('DELETE FROM exam_projects WHERE id = :id');
        $stmt->execute([':id' => $pid]);
        set_flash('success', 'ลบโครงการสอบและผลคะแนนของโครงการดังกล่าวเรียบร้อยแล้ว');
    }

    redirect('projects.php');
}

// List all projects with counts
$projects = $pdo->query("
    SELECT ep.*,
           (SELECT COUNT(*) FROM exam_subjects es WHERE es.portal_project_id = ep.id) AS subj_count,
           (SELECT COUNT(*) FROM exam_results er WHERE er.portal_project_id = ep.id) AS res_count,
           (SELECT COUNT(DISTINCT er.student_id) FROM exam_results er WHERE er.portal_project_id = ep.id) AS stu_count
    FROM exam_projects ep
    ORDER BY ep.academic_year DESC, ep.semester DESC, ep.id DESC
")->fetchAll();

// Optional detailed score inspection
$inspectProjectId = isset($_GET['inspect']) ? (int)$_GET['inspect'] : 0;
$searchQuery      = trim((string)($_GET['q'] ?? ''));
$inspectProject   = null;
$inspectScores    = [];

if ($inspectProjectId > 0) {
    foreach ($projects as $p) {
        if ((int)$p['id'] === $inspectProjectId) {
            $inspectProject = $p;
            break;
        }
    }
    if ($inspectProject) {
        $sql = "
            SELECT er.student_id,
                   COALESCE(s.student_name, '-') AS student_name,
                   er.student_level,
                   er.student_room,
                   er.subject_code,
                   COALESCE(es.subject_name, er.subject_code) AS subject_name,
                   er.score,
                   COALESCE(NULLIF(es.total_questions, 0), NULLIF(er.total_questions, 0), 0) AS max_score
            FROM exam_results er
            LEFT JOIN students s ON s.student_id = er.student_id
            LEFT JOIN exam_subjects es
                ON es.portal_project_id = er.portal_project_id
               AND es.subject_code = er.subject_code
               AND (es.class_level = er.student_level OR es.class_level = '')
            WHERE er.portal_project_id = :pid
        ";
        $params = [':pid' => $inspectProjectId];
        if ($searchQuery !== '') {
            $sql .= " AND (er.student_id LIKE :q OR s.student_name LIKE :q OR er.subject_code LIKE :q OR es.subject_name LIKE :q OR er.student_level LIKE :q)";
            $params[':q'] = '%' . $searchQuery . '%';
        }
        $sql .= " GROUP BY er.id ORDER BY er.student_level, er.student_room, er.student_id, er.subject_code LIMIT 200";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $inspectScores = $stmt->fetchAll();
    }
}

render_admin_layout_start('จัดการโครงการสอบและผลคะแนน', 'projects');
?>

<div class="card" style="margin-bottom:22px;">
    <div class="card-header">
        <h2><?= svg_icon('clipboard', 19) ?> รายการโครงการสอบทั้งหมดในระบบเว็บ</h2>
        <a href="import.php" class="btn btn-primary btn-sm"><?= svg_icon('upload', 14) ?> นำเข้า .STDB เพิ่ม</a>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ภาคเรียน / ปีการศึกษา</th>
                    <th>ชื่อโครงการสอบ</th>
                    <th class="text-center">รายวิชา</th>
                    <th class="text-center">นักเรียนที่สอบ</th>
                    <th class="text-center">ผลคะแนน</th>
                    <th class="text-center">สถานะประกาศผล</th>
                    <th class="text-center">จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($projects)): ?>
                    <tr>
                        <td colspan="7" class="text-center" style="padding:32px; color:var(--text-muted);">
                            ยังไม่มีโครงการสอบในระบบ กรุณานำเข้าไฟล์ .STDB ก่อน
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($projects as $p): ?>
                        <?php $isPub = ((int)$p['is_published'] === 1); ?>
                        <tr>
                            <td><strong><?= e($p['semester']) ?>/<?= e($p['academic_year']) ?></strong></td>
                            <td>
                                <strong><?= e($p['project_name']) ?></strong>
                                <div style="font-size:12px; color:var(--text-muted);">อัปเดต: <?= e(format_thai_datetime($p['imported_at'])) ?></div>
                            </td>
                            <td class="text-center"><?= number_format((int)$p['subj_count']) ?></td>
                            <td class="text-center"><?= number_format((int)$p['stu_count']) ?> คน</td>
                            <td class="text-center"><strong><?= number_format((int)$p['res_count']) ?></strong></td>
                            <td class="text-center">
                                <span class="badge <?= $isPub ? 'badge-published' : 'badge-draft' ?>">
                                    <?= $isPub ? 'ประกาศผลแล้ว' : 'ซ่อน (ฉบับร่าง)' ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:center;">
                                    <a href="projects.php?inspect=<?= (int)$p['id'] ?>#scoreInspector" class="btn btn-secondary btn-sm">
                                        <?= svg_icon('eye', 14) ?> ดูคะแนน
                                    </a>

                                    <form method="post" action="projects.php" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_publish">
                                        <input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>">
                                        <button type="submit" class="btn <?= $isPub ? 'btn-warning' : 'btn-success' ?> btn-sm">
                                            <?= svg_icon($isPub ? 'eye_off' : 'check', 14) ?> <?= $isPub ? 'ซ่อนผล' : 'ประกาศผล' ?>
                                        </button>
                                    </form>

                                    <form method="post" action="projects.php" style="display:inline;" onsubmit="return confirm('ยืนยันลบโครงการสอบและคะแนนทั้งหมดของโครงการนี้?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_project">
                                        <input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">
                                            <?= svg_icon('trash', 14) ?> ลบ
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

<?php if ($inspectProject): ?>
<div class="card" id="scoreInspector">
    <div class="card-header">
        <h2><?= svg_icon('search', 19) ?> ตรวจสอบคะแนน: <?= e($inspectProject['project_name']) ?> (<?= e($inspectProject['semester']) ?>/<?= e($inspectProject['academic_year']) ?>)</h2>
        <form method="get" action="projects.php#scoreInspector" style="display:flex; gap:8px; align-items:center;">
            <input type="hidden" name="inspect" value="<?= (int)$inspectProject['id'] ?>">
            <input type="text" name="q" class="form-control" style="width:240px; padding:7px 12px;" value="<?= e($searchQuery) ?>" placeholder="ค้นหารหัส ชื่อ วิชา หรือชั้น...">
            <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('search', 14) ?> ค้นหา</button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>รหัสนักเรียน</th>
                    <th>ชื่อ-นามสกุล</th>
                    <th class="text-center">ระดับชั้น</th>
                    <th>รายวิชา</th>
                    <th class="text-center">คะแนนที่ได้</th>
                    <th class="text-center">ร้อยละ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($inspectScores)): ?>
                    <tr><td colspan="6" class="text-center" style="padding:24px; color:var(--text-muted);">ไม่พบข้อมูลคะแนนตามเงื่อนไขที่ค้นหา</td></tr>
                <?php else: ?>
                    <?php foreach ($inspectScores as $r): ?>
                        <?php
                        $max = (int)$r['max_score'];
                        $sc  = (float)$r['score'];
                        $pct = $max > 0 ? round(($sc / $max) * 100, 1) : 0;
                        $ev  = score_evaluation($pct);
                        ?>
                        <tr>
                            <td><strong><?= e($r['student_id']) ?></strong></td>
                            <td><?= e($r['student_name']) ?></td>
                            <td class="text-center"><?= e($r['student_level']) ?><?= $r['student_room'] !== '' ? '/' . e($r['student_room']) : '' ?></td>
                            <td><strong><?= e($r['subject_code']) ?></strong> — <?= e($r['subject_name']) ?></td>
                            <td class="text-center"><strong><?= rtrim(rtrim(number_format($sc, 2), '0'), '.') ?></strong> / <?= $max > 0 ? $max : '-' ?></td>
                            <td class="text-center"><span class="badge <?= e($ev['class']) ?>"><?= number_format($pct, 1) ?>%</span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php render_admin_layout_end(); ?>

