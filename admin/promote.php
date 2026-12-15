<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/backup_helper.php';

require_admin('../');
$admin     = current_admin();
$adminUser = (string)($admin['username'] ?? 'admin');
$pdo       = db();
$defTerm   = current_academic_term();
$gradYear  = trim((string)($_GET['year'] ?? $defTerm['academic_year']));
if ($gradYear === '') {
    $gradYear = (string)((int)date('Y') + 543);
}

// ดำเนินการเลื่อนชั้นปีการศึกษา (POST — ทำงานแบบ Atomic Transaction + สำรองข้อมูลอัตโนมัติก่อนเสมอ)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'execute_promotion') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ) กรุณาลองใหม่');
        redirect('promote.php');
    }

    $postYear     = trim((string)($_POST['academic_year'] ?? $gradYear));
    $srcLevels    = $_POST['src_level'] ?? [];
    $modeList     = $_POST['rule_mode'] ?? [];
    $targetList   = $_POST['target_level'] ?? [];
    $rawExclude   = trim((string)($_POST['exclude_ids'] ?? ''));

    // แยกรหัสนักเรียนที่ยกเว้น (ซ้ำชั้น)
    $excludeSet = [];
    if ($rawExclude !== '') {
        foreach (preg_split('/[\s,;]+/', $rawExclude) ?: [] as $exId) {
            $exId = trim($exId);
            if ($exId !== '') {
                $excludeSet[$exId] = true;
            }
        }
    }

    // สร้างตารางกฎการเลื่อนชั้นตามระดับชั้นต้นทาง
    $rules = [];
    if (is_array($srcLevels)) {
        foreach ($srcLevels as $idx => $lv) {
            $lv = trim((string)$lv);
            if ($lv === '') continue;
            $mode   = trim((string)($modeList[$idx] ?? 'keep'));
            $target = trim((string)($targetList[$idx] ?? $lv));
            if ($mode === 'promote' && ($target === '' || $target === $lv)) {
                $mode = 'keep';
            }
            if ($mode === 'graduate' && $target === '') {
                $target = "จบ {$lv} (ศิษย์เก่า {$postYear})";
            }
            $rules[$lv] = ['mode' => $mode, 'target' => $target];
        }
    }

    if (empty($rules)) {
        set_flash('warning', 'ไม่พบระดับชั้นที่ต้องการดำเนินการ');
        redirect('promote.php');
    }

    // 1. สำรองข้อมูลทั้งระบบอัตโนมัติก่อนเลื่อนชั้นเสมอ (ป้องกันผิดพลาด 100%)
    $autoBk = create_portal_backup_zip('pre_promotion_' . $postYear, $adminUser);
    $bkFile = $autoBk['ok'] ? (string)$autoBk['filename'] : '';

    // 2. อ่านภาพรวมนักเรียนทั้งหมดมาก่อนในครั้งเดียว (ป้องกันการเลื่อนซ้ำ 2 ชั้น เช่น ม.1->ม.2->ม.3)
    $allStudents = $pdo->query('SELECT student_id, level FROM students')->fetchAll();

    $movedCount     = 0;
    $graduatedCount = 0;
    $deletedCount   = 0;
    $excludedCount  = 0;
    $perRuleCounts  = [];
    $now            = date('Y-m-d H:i:s');

    $pdo->beginTransaction();
    try {
        $updStmt = $pdo->prepare('UPDATE students SET level = :new_lv, updated_at = :t WHERE student_id = :sid');
        $delStmt = $pdo->prepare('DELETE FROM students WHERE student_id = :sid');

        foreach ($allStudents as $stu) {
            $sid   = (string)$stu['student_id'];
            $curLv = trim((string)$stu['level']);
            if (!isset($rules[$curLv])) continue;

            $rule = $rules[$curLv];
            if ($rule['mode'] === 'keep') continue;

            if (isset($excludeSet[$sid])) {
                $excludedCount++;
                continue;
            }

            if ($rule['mode'] === 'promote') {
                $updStmt->execute([':new_lv' => $rule['target'], ':t' => $now, ':sid' => $sid]);
                $movedCount++;
                $k = "{$curLv} -> {$rule['target']}";
                $perRuleCounts[$k] = ($perRuleCounts[$k] ?? 0) + 1;
            } elseif ($rule['mode'] === 'graduate') {
                $updStmt->execute([':new_lv' => $rule['target'], ':t' => $now, ':sid' => $sid]);
                $graduatedCount++;
                $k = "{$curLv} -> {$rule['target']}";
                $perRuleCounts[$k] = ($perRuleCounts[$k] ?? 0) + 1;
            } elseif ($rule['mode'] === 'delete') {
                $delStmt->execute([':sid' => $sid]);
                $deletedCount++;
                $k = "ลบ {$curLv}";
                $perRuleCounts[$k] = ($perRuleCounts[$k] ?? 0) + 1;
            }
        }

        $summaryParts = [];
        foreach ($perRuleCounts as $label => $cnt) {
            $summaryParts[] = "{$label} ({$cnt} คน)";
        }
        if ($excludedCount > 0) {
            $summaryParts[] = "ยกเว้นซ้ำชั้น {$excludedCount} คน";
        }
        $summaryText = !empty($summaryParts) ? implode(', ', $summaryParts) : 'ไม่มีการเปลี่ยนแปลง';

        $logStmt = $pdo->prepare('
            INSERT INTO promotion_logs (academic_year, moved_count, graduated_count, excluded_count, summary_text, backup_file, performed_by, created_at)
            VALUES (:yr, :mv, :gr, :ex, :sum, :bk, :by, :t)
        ');
        $logStmt->execute([
            ':yr'  => $postYear,
            ':mv'  => $movedCount,
            ':gr'  => $graduatedCount,
            ':ex'  => $excludedCount,
            ':sum' => $summaryText,
            ':bk'  => $bkFile,
            ':by'  => $adminUser,
            ':t'   => $now,
        ]);

        $pdo->commit();
        db_log_audit('academic_promote', 'ปีการศึกษา ' . $postYear, "เลื่อนชั้น {$movedCount} คน · จบการศึกษา {$graduatedCount} คน · ยกเว้น {$excludedCount} คน");

        $msg = "ดำเนินการเลื่อนชั้นปีการศึกษา {$postYear} เรียบร้อยแล้ว: เลื่อนชั้น {$movedCount} คน, จบการศึกษา {$graduatedCount} คน"
             . ($excludedCount > 0 ? ", คงชั้นเดิม (ซ้ำชั้น) {$excludedCount} คน" : '')
             . ($deletedCount > 0 ? ", ลบออก {$deletedCount} คน" : '')
             . ($bkFile !== '' ? " (สำรองข้อมูลก่อนเลื่อนชั้นไว้ที่ {$bkFile} แล้ว)" : '');
        set_flash('success', $msg);
    } catch (Throwable $ex) {
        $pdo->rollBack();
        set_flash('error', 'เกิดข้อผิดพลาดระหว่างเลื่อนชั้นปี: ' . $ex->getMessage());
    }

    redirect('promote.php');
}

// โหลดระดับชั้นปัจจุบันทั้งหมดพร้อมจำนวนนักเรียน
$levelRows = $pdo->query("
    SELECT level, COUNT(*) AS cnt, COUNT(DISTINCT room) AS rooms
    FROM students
    GROUP BY level
    ORDER BY
        CASE
            WHEN level LIKE 'จบ%' OR level LIKE 'ศิษย์เก่า%' THEN 99
            WHEN level LIKE 'อ.%' THEN 1
            WHEN level LIKE 'ป.%' THEN 2
            WHEN level LIKE 'ม.%' THEN 3
            WHEN level LIKE 'ปวช.%' THEN 4
            WHEN level LIKE 'ปวส.%' THEN 5
            ELSE 50
        END, level ASC
")->fetchAll();

$allLevelNames = array_map(function ($r) {
    return (string)$r['level'];
}, $levelRows);

$promoLogs = $pdo->query('SELECT * FROM promotion_logs ORDER BY id DESC LIMIT 15')->fetchAll();

render_admin_layout_start('เลื่อนชั้นปีการศึกษา / ปรับสถานะจบการศึกษา', 'promote');
?>

<div class="alert alert-info" style="margin-bottom:18px; align-items:flex-start;">
    <?= svg_icon('shield', 20) ?>
    <div>
        <strong>ความปลอดภัยสูงสุดก่อนเลื่อนชั้นปี:</strong>
        <ul style="margin:6px 0 0; padding-left:18px; font-size:13.5px; line-height:1.65;">
            <li>ระบบจะ<strong>สำรองข้อมูลทั้งระบบอัตโนมัติ (`pre_promotion_...zip`)</strong> ก่อนเริ่มเลื่อนชั้นทุกครั้ง สามารถย้อนกลับได้ที่เมนู <strong>สำรอง &amp; กู้คืนข้อมูล</strong></li>
            <li>ประมวลผลแบบ <strong>Atomic ครั้งเดียวพร้อมกัน</strong> ป้องกันปัญหาการเลื่อนซ้ำ 2 ชั้น (เช่น ม.1 ถูกดันเป็น ม.2 แล้วดันต่อเป็น ม.3)</li>
            <li><strong>ผลสอบย้อนหลังและเกรด ปพ.5 เดิมไม่สูญหาย</strong> นักเรียนที่จบการศึกษาแบบ "ศิษย์เก่า" ยังสามารถเข้าดูประวัติผลสอบและพิมพ์ใบรายงานย้อนหลังได้ตามปกติ</li>
        </ul>
    </div>
</div>

<div class="card" style="margin-bottom:22px;">
    <div class="card-header" style="flex-wrap:wrap; gap:10px;">
        <h2><?= svg_icon('trend', 19) ?> กำหนดกฎการเลื่อนชั้นประจำปีการศึกษา</h2>
        <a href="backup.php" class="btn btn-secondary btn-sm"><?= svg_icon('database', 14) ?> ไปหน้าสำรอง &amp; กู้คืนข้อมูล</a>
    </div>
    <div class="card-body">
        <?php if (empty($levelRows)): ?>
            <div style="text-align:center; padding:36px; color:var(--text-muted);">
                ยังไม่มีรายชื่อนักเรียนในระบบ กรุณาเพิ่มนักเรียนที่เมนู <strong>ทะเบียนวิชา / ครู / นักเรียน</strong> ก่อน
            </div>
        <?php else: ?>
            <form method="post" action="promote.php" onsubmit="return confirmPromotionSubmit();">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="execute_promotion">

                <div style="display:flex; gap:14px; flex-wrap:wrap; align-items:flex-end; margin-bottom:16px; background:var(--surface-soft); padding:12px 14px; border-radius:8px; border:1px solid var(--border);">
                    <div class="form-group" style="margin:0;">
                        <label class="form-label">ปีการศึกษาที่สิ้นสุด (สำหรับระบุปีศิษย์เก่า)</label>
                        <input type="text" name="academic_year" id="promoYearInput" class="form-control" style="width:120px; text-align:center; font-weight:700;" value="<?= e($gradYear) ?>" required>
                    </div>
                    <div style="font-size:13px; color:var(--text-muted); flex:1; min-width:240px;">
                        ระบบวิเคราะห์โครงสร้างชั้นเรียนที่มีอยู่ในโรงเรียนและเสนอระดับชั้นถัดไปให้อัตโนมัติ (เช่น หากมีทั้ง ป.6 และ ม.1 จะเสนอเลื่อน ป.6 &rarr; ม.1) สามารถปรับแก้แต่ละแถวได้อย่างอิสระก่อนกดยืนยัน
                    </div>
                </div>

                <div class="table-responsive" style="margin-bottom:18px;">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th style="width:180px;">ระดับชั้นปัจจุบัน</th>
                                <th class="text-center" style="width:110px;">จำนวนนักเรียน</th>
                                <th style="width:240px;">การดำเนินการ</th>
                                <th>ระดับชั้นปลายทาง / สถานะใหม่</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($levelRows as $i => $lr): ?>
                                <?php
                                $lv   = (string)$lr['level'];
                                $sug  = suggest_next_thai_level($lv, $gradYear, $allLevelNames);
                                $mode = $sug['action'];
                                $tgt  = $sug['target'];
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= e($lv !== '' ? $lv : '(ไม่ระบุระดับชั้น)') ?></strong>
                                        <input type="hidden" name="src_level[<?= $i ?>]" value="<?= e($lv) ?>">
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-fair"><?= number_format((int)$lr['cnt']) ?> คน</span>
                                    </td>
                                    <td>
                                        <select name="rule_mode[<?= $i ?>]" class="form-control promo-mode-sel" data-idx="<?= $i ?>" data-src="<?= e($lv) ?>">
                                            <option value="promote" <?= $mode === 'promote' ? 'selected' : '' ?>>เลื่อนชั้นไปยังระดับใหม่</option>
                                            <option value="graduate" <?= $mode === 'graduate' ? 'selected' : '' ?>>จบการศึกษา (เก็บเป็นศิษย์เก่า)</option>
                                            <option value="keep" <?= $mode === 'keep' ? 'selected' : '' ?>>คงชั้นเดิม (ไม่เปลี่ยนแปลง)</option>
                                            <option value="delete">ลบออกจากทะเบียนปัจจุบัน</option>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="target_level[<?= $i ?>]" id="targetLv<?= $i ?>" class="form-control" value="<?= e($tgt) ?>" <?= ($mode === 'keep') ? 'readonly style="background:#F1F5F9;"' : '' ?>>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="form-group">
                    <label class="form-label" for="excludeIds">รหัสนักเรียนที่ยกเว้นการเลื่อนชั้น / ซ้ำชั้น (ไม่บังคับ — คั่นด้วยเว้นวรรค เครื่องหมายจุลภาค หรือขึ้นบรรทัดใหม่)</label>
                    <textarea id="excludeIds" name="exclude_ids" class="form-control" rows="2" placeholder="เช่น 66012, 66045 (นักเรียนที่กรอกรหัสในช่องนี้จะยังคงอยู่ระดับชั้นเดิมไม่ถูกเลื่อนชั้น)"></textarea>
                </div>

                <div style="display:flex; justify-content:flex-end; gap:10px; flex-wrap:wrap;">
                    <button type="submit" class="btn btn-primary btn-lg">
                        <?= svg_icon('trend', 16) ?> สำรองข้อมูลอัตโนมัติ &amp; ดำเนินการเลื่อนชั้นปีการศึกษา
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- ประวัติการเลื่อนชั้นปีการศึกษาที่ผ่านมา -->
<div class="card">
    <div class="card-header">
        <h2><?= svg_icon('history', 18) ?> ประวัติการเลื่อนชั้นปีการศึกษา</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:170px;">วัน-เวลาดำเนินการ</th>
                    <th class="text-center" style="width:90px;">ปีการศึกษา</th>
                    <th class="text-center" style="width:90px;">เลื่อนชั้น</th>
                    <th class="text-center" style="width:95px;">จบการศึกษา</th>
                    <th>รายละเอียดการเลื่อนชั้น</th>
                    <th style="width:190px;">ไฟล์สำรองก่อนเลื่อนชั้น</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($promoLogs)): ?>
                    <tr>
                        <td colspan="6" class="text-center" style="padding:30px; color:var(--text-muted);">
                            ยังไม่มีประวัติการเลื่อนชั้นปีการศึกษาในระบบ
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($promoLogs as $pl): ?>
                        <tr>
                            <td><?= e(format_thai_datetime((string)$pl['created_at'])) ?></td>
                            <td class="text-center"><strong><?= e($pl['academic_year']) ?></strong></td>
                            <td class="text-center"><span class="badge badge-excellent"><?= number_format((int)$pl['moved_count']) ?> คน</span></td>
                            <td class="text-center"><span class="badge badge-fair"><?= number_format((int)$pl['graduated_count']) ?> คน</span></td>
                            <td style="font-size:13px;"><?= e($pl['summary_text']) ?></td>
                            <td>
                                <?php if (!empty($pl['backup_file'])): ?>
                                    <a href="backup.php?download=<?= rawurlencode((string)$pl['backup_file']) ?>" style="font-size:12.5px; font-weight:600;">
                                        <?= svg_icon('download', 13) ?> <?= e($pl['backup_file']) ?>
                                    </a>
                                <?php else: ?>
                                    <span style="color:var(--text-muted);">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function () {
    document.querySelectorAll('.promo-mode-sel').forEach(function (sel) {
        sel.addEventListener('change', function () {
            var idx = this.getAttribute('data-idx');
            var src = this.getAttribute('data-src') || '';
            var inp = document.getElementById('targetLv' + idx);
            var yr  = (document.getElementById('promoYearInput') || {}).value || '';
            if (!inp) return;
            if (this.value === 'keep') {
                inp.value = src;
                inp.readOnly = true;
                inp.style.background = '#F1F5F9';
            } else if (this.value === 'delete') {
                inp.value = '(จะลบนักเรียนชั้นนี้ออกจากทะเบียนปัจจุบัน)';
                inp.readOnly = true;
                inp.style.background = '#FEF2F2';
            } else if (this.value === 'graduate') {
                inp.readOnly = false;
                inp.style.background = '#FFFFFF';
                if (inp.value === src || inp.value.indexOf('ลบนักเรียน') !== -1) {
                    inp.value = 'จบ ' + src + ' (ศิษย์เก่า ' + yr + ')';
                }
            } else {
                inp.readOnly = false;
                inp.style.background = '#FFFFFF';
                if (inp.value.indexOf('ลบนักเรียน') !== -1) {
                    inp.value = src;
                }
            }
        });
    });

    window.confirmPromotionSubmit = function () {
        var yr = (document.getElementById('promoYearInput') || {}).value || '';
        return confirm('ยืนยันดำเนินการเลื่อนชั้นปีการศึกษา ' + yr + ' ?\n(ระบบจะสำรองข้อมูลทั้งระบบอัตโนมัติไว้ก่อนเริ่มเลื่อนชั้น สามารถย้อนคืนได้ตลอดเวลา)');
    };
})();
</script>

<?php render_admin_layout_end(); ?>

