<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_portal_installed();

$s   = get_settings();
$pdo = db();

$code = trim((string)($_GET['code'] ?? ''));
$doc  = null;
$snap = [];
$hashValid = false;
$scoresStillCurrent = true;
$searched = ($code !== '');
$rateLimitedErr = '';

if ($searched) {
    $ip = get_client_ip();
    $chkVerify = rate_limit_check('verify_doc', $ip, 20, 300, 600);
    if (!$chkVerify['allowed']) {
        $rateLimitedErr = 'มีการค้นหารหัสเอกสารผิดพลาดหลายครั้งเกินกำหนด กรุณารออีก ' . format_wait_minutes($chkVerify['retry_after']) . ' แล้วลองใหม่';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM printed_documents WHERE UPPER(verify_token) = UPPER(:c1) OR UPPER(doc_code) = UPPER(:c2) LIMIT 1');
        $stmt->execute([':c1' => $code, ':c2' => $code]);
        $doc = $stmt->fetch();
        if (!$doc) {
            rate_limit_hit('verify_doc', $ip, 20, 300, 600);
        }
    }

    if ($doc) {
        $expectedHash = compute_document_hash(
            (string)$doc['doc_code'],
            (string)$doc['printed_at'],
            (string)$doc['snapshot_json']
        );
        $hashValid = hash_equals((string)$doc['doc_hash'], $expectedHash);
        $decoded = json_decode((string)$doc['snapshot_json'], true);
        if (is_array($decoded)) {
            $snap = $decoded;
        }

        // เปรียบเทียบคะแนนในเอกสารกับคะแนนล่าสุดในฐานข้อมูลเพื่อแจ้งเตือนหากมีการแก้ไขคะแนนภายหลัง
        $curStmt = $pdo->prepare('SELECT subject_code, score FROM exam_results WHERE portal_project_id = :pid AND student_id = :sid');
        $curStmt->execute([':pid' => (int)$doc['portal_project_id'], ':sid' => (string)$doc['student_id']]);
        $currentMap = [];
        foreach ($curStmt->fetchAll() as $cr) {
            $currentMap[(string)$cr['subject_code']] = (float)$cr['score'];
        }
        $snapSubs = is_array($snap['subjects'] ?? null) ? $snap['subjects'] : [];
        if (count($currentMap) !== count($snapSubs)) {
            $scoresStillCurrent = false;
        } else {
            foreach ($snapSubs as $sub) {
                $sc = (string)$sub['subject_code'];
                if (!isset($currentMap[$sc]) || abs($currentMap[$sc] - (float)$sub['score']) > 0.001) {
                    $scoresStillCurrent = false;
                    break;
                }
            }
        }
    }
}

$subjects = is_array($snap['subjects'] ?? null) ? $snap['subjects'] : [];
$showClassAvg = !empty($snap['show_class_avg']);

render_head('ตรวจสอบความถูกต้องของเอกสาร', '');
?>
<body>
<?php render_public_navbar('verify'); ?>

<section class="student-banner" style="padding:26px 0;">
    <div class="container">
        <div style="display:flex; align-items:center; gap:14px;">
            <div class="student-avatar"><?= svg_icon('verified', 28) ?></div>
            <div>
                <h1 style="margin:0; font-size:22px; color:#fff;">ระบบตรวจสอบความถูกต้องของใบรายงานผลการสอบ</h1>
                <p style="margin:4px 0 0; color:#DCE7F9; font-size:14px;">
                    ยืนยันความถูกต้องของเอกสารที่พิมพ์จาก <?= e($s['school_name']) ?> ด้วยรหัสตรวจสอบเอกสารหรือการสแกน QR Code
                </p>
            </div>
        </div>
    </div>
</section>

<main class="section">
    <div class="container" style="max-width:920px;">

        <!-- ช่องกรอกรหัสตรวจสอบด้วยตนเอง -->
        <div class="card" style="margin-bottom:22px;">
            <div class="card-body" style="padding:18px 20px;">
                <form method="get" action="verify.php" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                    <div style="flex:1; min-width:240px;">
                        <input type="text" name="code" class="form-control" value="<?= e($code) ?>"
                               placeholder="กรอกรหัสตรวจสอบ (Verify Token) หรือเลขที่เอกสาร เช่น วผ.2569/1-66001-XXXXXX" required>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('search', 16) ?> ตรวจสอบเอกสาร
                    </button>
                </form>
            </div>
        </div>

        <?php if ($rateLimitedErr !== ''): ?>
            <div class="alert alert-error"><?= svg_icon('alert', 18) ?><div><?= e($rateLimitedErr) ?></div></div>
        <?php elseif (!$searched): ?>
            <div class="card">
                <div class="card-body" style="text-align:center; padding:48px 20px;">
                    <div style="color:var(--primary); margin-bottom:12px;"><?= svg_icon('qrcode', 48) ?></div>
                    <h2 style="color:var(--primary); margin-bottom:8px;">สแกน QR Code บนใบรายงานผลสอบ หรือกรอกรหัสเอกสารด้านบน</h2>
                    <p style="color:var(--text-muted); max-width:560px; margin:0 auto;">
                        ใบรายงานผลการสอบทางการทุกฉบับที่พิมพ์จากระบบจะมี QR Code และรหัสตรวจสอบประจำฉบับ
                        พร้อมบันทึกวัน-เวลาที่สั่งพิมพ์ เครือข่ายที่สั่งพิมพ์ และค่าลายนิ้วมือข้อมูล (SHA-256) เพื่อป้องกันการปลอมแปลงเอกสาร
                    </p>
                </div>
            </div>
        <?php elseif (!$doc || !$hashValid): ?>
            <div class="verify-hero-err">
                <div class="verify-badge-icon err"><?= svg_icon('alert', 28) ?></div>
                <div>
                    <h2 style="margin:0 0 4px; color:#991B1B; font-size:19px;">ไม่สามารถยืนยันความถูกต้องของเอกสารได้</h2>
                    <p style="margin:0; color:#7F1D1D; font-size:14px;">
                        <?php if (!$doc): ?>
                            ไม่พบรหัสเอกสาร <strong><?= e($code) ?></strong> ในฐานข้อมูลของสถานศึกษา กรุณาตรวจสอบรหัสอีกครั้งหรือติดต่อฝ่ายวิชาการ
                        <?php else: ?>
                            ตรวจพบความผิดปกติของลายนิ้วมือข้อมูล (SHA-256 Mismatch) เอกสารฉบับนี้อาจไม่สมบูรณ์หรือถูกแก้ไข
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        <?php else: ?>
            <!-- ยืนยันเอกสารสำเร็จ -->
            <div class="verify-hero-ok">
                <div class="verify-badge-icon ok"><?= svg_icon('verified', 28) ?></div>
                <div>
                    <h2 style="margin:0 0 4px; color:#065F46; font-size:19px;">เอกสารฉบับนี้ถูกต้องและออกโดยระบบอย่างเป็นทางการ (VERIFIED)</h2>
                    <p style="margin:0; color:#047857; font-size:14px;">
                        ลายนิ้วมือข้อมูล (SHA-256) ตรงกับต้นฉบับในฐานข้อมูลของ <strong><?= e((string)($snap['school_name'] ?? $s['school_name'])) ?></strong> ครบถ้วนทุกประการ
                    </p>
                </div>
            </div>

            <?php if (!$scoresStillCurrent): ?>
                <div class="alert alert-warning" style="margin-bottom:20px;">
                    <?= svg_icon('alert', 18) ?>
                    <div>
                        <strong>หมายเหตุสำคัญ:</strong> เอกสารฉบับนี้ถูกพิมพ์อย่างถูกต้อง ณ วัน-เวลาที่ระบุด้านล่าง
                        แต่ข้อมูลคะแนนสอบปัจจุบันในระบบมีการอัปเดตเปลี่ยนแปลงภายหลังการพิมพ์ฉบับนี้ กรุณาตรวจสอบจากใบรายงานฉบับล่าสุด
                    </div>
                </div>
            <?php endif; ?>

            <!-- ข้อมูลการพิมพ์และเครือข่าย (Print Audit Trail) -->
            <div class="card" style="margin-bottom:22px;">
                <div class="card-header">
                    <h2><?= svg_icon('shield', 18) ?> ข้อมูลการออกเอกสาร เครือข่าย และเวลาที่สั่งพิมพ์</h2>
                </div>
                <div class="card-body">
                    <div class="audit-grid">
                        <div class="audit-item">
                            <div class="audit-label"><?= svg_icon('clock', 14) ?> วัน-เวลาที่สั่งพิมพ์เอกสาร</div>
                            <div class="audit-val"><?= e(format_thai_datetime_full((string)$doc['printed_at'])) ?></div>
                        </div>
                        <div class="audit-item">
                            <div class="audit-label"><?= svg_icon('network', 14) ?> เครือข่ายและ IP Address ที่สั่งพิมพ์</div>
                            <div class="audit-val"><?= e((string)$doc['printed_network']) ?> (IP: <?= e((string)$doc['printed_ip']) ?>)</div>
                        </div>
                        <div class="audit-item">
                            <div class="audit-label"><?= svg_icon('clipboard', 14) ?> เลขที่เอกสาร / ลายนิ้วมือ SHA-256</div>
                            <div class="audit-val"><?= e((string)$doc['doc_code']) ?> · <code><?= e(strtoupper(substr((string)$doc['doc_hash'], 0, 16))) ?></code></div>
                        </div>
                        <div class="audit-item">
                            <div class="audit-label"><?= svg_icon('globe', 14) ?> ระบบแม่ข่ายและอุปกรณ์ที่ใช้พิมพ์</div>
                            <div class="audit-val"><?= e((string)$doc['printed_host']) ?> · <?= e((string)$doc['printed_device']) ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ข้อมูลนักเรียนและผลคะแนนต้นฉบับ ณ เวลาที่พิมพ์ -->
            <div class="card">
                <div class="card-header">
                    <h2>
                        <?= svg_icon('user', 18) ?>
                        ข้อมูลผลสอบต้นฉบับ: <?= e((string)$doc['student_name']) ?> (รหัส <?= e((string)$doc['student_id']) ?> · <?= e((string)$doc['student_level']) ?><?= $doc['student_room'] !== '' ? '/' . e((string)$doc['student_room']) : '' ?>)
                    </h2>
                    <span class="badge badge-excellent"><?= e((string)($snap['project_name'] ?? '')) ?> (<?= e((string)($snap['semester'] ?? '')) ?>/<?= e((string)($snap['academic_year'] ?? '')) ?>)</span>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="text-center" style="width:55px;">ที่</th>
                                <th>รหัสวิชา</th>
                                <th>ชื่อรายวิชา</th>
                                <th>ครูผู้สอน</th>
                                <th class="text-center">คะแนนที่ได้</th>
                                <th class="text-center">ร้อยละ</th>
                                <?php if ($showClassAvg): ?>
                                    <th class="text-center">เฉลี่ยชั้น</th>
                                <?php endif; ?>
                                <th class="text-center">ผลประเมิน</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjects as $idx => $sub): ?>
                                <tr>
                                    <td class="text-center"><?= $idx + 1 ?></td>
                                    <td><strong><?= e((string)$sub['subject_code']) ?></strong></td>
                                    <td><?= e((string)$sub['subject_name']) ?></td>
                                    <td style="color:var(--text-muted);"><?= e((string)$sub['teacher_name']) ?></td>
                                    <td class="text-center">
                                        <strong><?= format_score_num((float)$sub['score']) ?></strong> / <?= (int)$sub['max_score'] > 0 ? (int)$sub['max_score'] : '-' ?>
                                    </td>
                                    <td class="text-center"><strong><?= number_format((float)$sub['percent'], 1) ?>%</strong></td>
                                    <?php if ($showClassAvg): ?>
                                        <td class="text-center" style="color:var(--text-muted);">
                                            <?= $sub['class_avg'] !== null ? number_format((float)$sub['class_avg'], 2) : '-' ?>
                                        </td>
                                    <?php endif; ?>
                                    <td class="text-center"><strong><?= e((string)$sub['eval_label']) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr style="background:var(--surface-soft); font-weight:700;">
                                <td colspan="4" style="text-align:right;">รวมคะแนนทั้งหมด (<?= count($subjects) ?> รายวิชา)</td>
                                <td class="text-center"><?= format_score_num((float)($snap['sum_score'] ?? 0)) ?> / <?= (int)($snap['sum_max'] ?? 0) ?></td>
                                <td class="text-center"><?= number_format((float)($snap['overall_pct'] ?? 0), 1) ?>%</td>
                                <?php if ($showClassAvg): ?><td class="text-center">-</td><?php endif; ?>
                                <td class="text-center"><?= e((string)($snap['overall_eval'] ?? '-')) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php render_public_footer(); ?>

