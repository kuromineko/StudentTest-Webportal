<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/barcode.php';

$teacher = require_teacher('../');
$pdo     = db();
$s       = get_settings();

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$activeSubject = resolve_teacher_exam_subject($esId, $teacher);
if (!$activeSubject) {
    exit('ไม่พบรายวิชาที่ต้องการพิมพ์');
}

$projectId   = (int)$activeSubject['portal_project_id'];
$subjectCode = (string)$activeSubject['subject_code'];
$classLevel  = (string)$activeSubject['class_level'];
$setParam    = (string)($_GET['set'] ?? '1');
$mode        = (string)($_GET['mode'] ?? 'paper'); // paper | key
$showCover   = (string)($_GET['cover'] ?? '1') === '1';

if ($setParam === 'all') {
    $kStmt = $pdo->prepare('SELECT * FROM answer_keys WHERE portal_project_id = :pid AND subject_code = :sc AND class_level = :lvl ORDER BY test_set ASC');
    $kStmt->execute([':pid' => $projectId, ':sc' => $subjectCode, ':lvl' => $classLevel]);
} else {
    $kStmt = $pdo->prepare('SELECT * FROM answer_keys WHERE portal_project_id = :pid AND subject_code = :sc AND class_level = :lvl AND test_set = :set LIMIT 1');
    $kStmt->execute([':pid' => $projectId, ':sc' => $subjectCode, ':lvl' => $classLevel, ':set' => max(1, (int)$setParam)]);
}
$sets = $kStmt->fetchAll();

if (empty($sets)) {
    exit('ยังไม่มีชุดข้อสอบหรือเฉลยที่บันทึกไว้สำหรับวิชานี้');
}

// โหลดข้อสอบทั้งหมดของวิชานี้เข้า Map
$qMap = [];
$qStmt = $pdo->prepare('SELECT * FROM questions WHERE subject_code = :sc');
$qStmt->execute([':sc' => $subjectCode]);
foreach ($qStmt->fetchAll() as $qr) {
    $qMap[(int)$qr['id']] = $qr;
}

$choiceThai = [1 => 'ก', 2 => 'ข', 3 => 'ค', 4 => 'ง'];
$logoPath   = trim((string)($s['school_logo'] ?? ''));
$hasLogo    = ($logoPath !== '' && is_file(ST_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoPath)));
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $mode === 'key' ? 'ใบเฉลยข้อสอบ' : 'ชุดข้อสอบ' ?> — <?= e($subjectCode) ?> <?= e($activeSubject['subject_name']) ?></title>
    <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
    <style>
        @page { size: A4 portrait; margin: 12mm 14mm; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #DCE3EC;
            color: #111827;
            font-family: 'TH SarabunPSK', 'TH Sarabun New', 'Sarabun', Tahoma, sans-serif;
            font-size: 16pt;
            line-height: 1.3;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar {
            position: sticky; top: 0; z-index: 99;
            background: #103A2A; color: #fff;
            border-bottom: 3px solid #C9A227;
            padding: 10px 20px;
            display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;
            font-family: Tahoma, sans-serif; font-size: 13.5px;
        }
        .tbtn {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 7px 14px; border-radius: 6px; font-weight: 700;
            border: 1px solid rgba(255,255,255,0.28); cursor: pointer;
            text-decoration: none; color: #fff; background: rgba(255,255,255,0.12);
        }
        .tbtn-gold { background: #C9A227; color: #1A1200; border-color: #C9A227; }
        .stage { padding: 20px 14px 40px; display: flex; flex-direction: column; align-items: center; gap: 22px; }
        .sheet {
            width: 210mm; min-height: 273mm; background: #fff;
            padding: 12mm 14mm; box-shadow: 0 10px 28px rgba(0,0,0,0.18);
            page-break-after: always;
        }
        .sheet:last-child { page-break-after: auto; }
        .cover-box {
            border: 2px solid #1B3B6F; border-radius: 6px; padding: 14mm 12mm;
            min-height: 245mm; display: flex; flex-direction: column; justify-content: space-between;
            text-align: center;
        }
        .set-badge {
            display: inline-block; border: 2.5px solid #1B3B6F; padding: 4px 28px;
            font-size: 24pt; font-weight: 700; color: #1B3B6F; border-radius: 6px; margin: 10px 0;
        }
        .cover-info {
            width: 100%; border-collapse: collapse; margin: 14px 0; text-align: left; font-size: 16pt;
        }
        .cover-info td { border: 1px solid #94A3B8; padding: 5px 10px; }
        .cover-info .l { background: #F1F5F9; font-weight: 700; width: 28%; }
        .paper-header {
            display: flex; justify-content: space-between; align-items: center;
            border-bottom: 2px solid #1B3B6F; padding-bottom: 6px; margin-bottom: 10px;
            font-size: 15pt; font-weight: 700;
        }
        .two-col {
            column-count: 2;
            column-gap: 10mm;
            column-rule: 0.6px solid #CBD5E1;
        }
        .q-item {
            break-inside: avoid;
            margin-bottom: 9px;
            font-size: 15pt;
            line-height: 1.28;
        }
        .q-stem { font-weight: 700; margin-bottom: 3px; }
        .q-img { max-width: 100%; max-height: 46mm; display: block; margin: 4px auto; border: 1px solid #E2E8F0; }
        .q-choices { padding-left: 14px; }
        .key-table { width: 100%; border-collapse: collapse; font-size: 14.5pt; margin-top: 10px; }
        .key-table th, .key-table td { border: 1px solid #64748B; padding: 4px 8px; text-align: center; }
        .key-table th { background: #E8EEF7; }
        @media print {
            body { background: #fff !important; }
            .toolbar { display: none !important; }
            .stage { padding: 0; gap: 0; display: block; }
            .sheet { width: 100%; min-height: auto; padding: 0; box-shadow: none; margin: 0; }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <div>
        <strong><?= $mode === 'key' ? 'ใบเฉลยสำหรับครูผู้สอน' : 'ชุดข้อสอบ A4 (2 คอลัมน์)' ?></strong>
        — <?= e($subjectCode) ?> <?= e($activeSubject['subject_name']) ?> (<?= count($sets) ?> ชุด)
    </div>
    <div style="display:flex; gap:8px;">
        <button type="button" class="tbtn tbtn-gold" onclick="window.print()">สั่งพิมพ์ / บันทึก PDF (A4)</button>
        <?php if ($mode !== 'key'): ?>
            <a href="exam_paper_print.php?es_id=<?= $esId ?>&set=<?= e($setParam) ?>&cover=<?= $showCover ? '0' : '1' ?>" class="tbtn">
                <?= $showCover ? 'ซ่อนหน้าปก' : 'แสดงหน้าปก' ?>
            </a>
        <?php endif; ?>
        <a href="exam_paper.php?es_id=<?= $esId ?>" class="tbtn">กลับหน้าชุดข้อสอบ</a>
    </div>
</div>

<div class="stage">
    <?php if ($mode === 'key'): ?>
        <!-- ===================== โหมดใบเฉลยสำหรับครูผู้สอน ===================== -->
        <article class="sheet">
            <div style="text-align:center; border-bottom:2px solid #1B3B6F; padding-bottom:8px; margin-bottom:12px;">
                <h1 style="margin:0; font-size:21pt; color:#1B3B6F;"><?= e($s['school_name']) ?></h1>
                <div style="font-size:17pt; font-weight:700;">ใบเฉลยข้อสอบ (เฉพาะครูผู้สอน — ห้ามเผยแพร่ก่อนสอบ)</div>
                <div style="font-size:15.5pt;">
                    รายวิชา <?= e($subjectCode) ?> <?= e($activeSubject['subject_name']) ?> · ระดับชั้น <?= e($classLevel) ?> ·
                    <?= e($activeSubject['project_name']) ?> (<?= e($activeSubject['semester']) ?>/<?= e($activeSubject['academic_year']) ?>)
                </div>
            </div>

            <?php
            $maxQ = 0;
            $parsedSets = [];
            foreach ($sets as $ks) {
                $arr = array_values(array_filter(explode(',', (string)$ks['answers_csv']), 'strlen'));
                $parsedSets[(int)$ks['test_set']] = $arr;
                if (count($arr) > $maxQ) {
                    $maxQ = count($arr);
                }
            }
            $half = (int)ceil($maxQ / 2);
            ?>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                <?php for ($col = 0; $col < 2; $col++): ?>
                    <?php
                    $start = $col * $half;
                    $end   = min($maxQ, $start + $half);
                    if ($start >= $maxQ) continue;
                    ?>
                    <table class="key-table">
                        <thead>
                            <tr>
                                <th style="width:52px;">ข้อ</th>
                                <?php foreach (array_keys($parsedSets) as $sn): ?>
                                    <th>ชุด <?= $sn ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php for ($i = $start; $i < $end; $i++): ?>
                                <tr>
                                    <td><strong><?= $i + 1 ?></strong></td>
                                    <?php foreach ($parsedSets as $sn => $arr): ?>
                                        <?php $v = isset($arr[$i]) ? (int)$arr[$i] : 0; ?>
                                        <td><strong><?= $v > 0 ? e($choiceThai[$v] ?? (string)$v) : '-' ?></strong></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>
                <?php endfor; ?>
            </div>
        </article>
    <?php else: ?>
        <!-- ===================== โหมดพิมพ์ชุดข้อสอบจริง A4 (2 คอลัมน์) ===================== -->
        <?php foreach ($sets as $ks): ?>
            <?php
            $setNo = (int)$ks['test_set'];
            $meta  = json_decode((string)$ks['question_order_json'], true);
            $items = is_array($meta['items'] ?? null) ? $meta['items'] : [];
            $mins  = (int)($meta['minutes'] ?? 60);
            $instr = trim((string)($meta['instructions'] ?? ''));
            $barcodeVal = $subjectCode . '-S' . $setNo . '-P' . $projectId;
            ?>

            <?php if ($showCover): ?>
                <article class="sheet">
                    <div class="cover-box">
                        <div>
                            <?php if ($hasLogo): ?>
                                <img src="../<?= e($logoPath) ?>" alt="Logo" style="width:72px; height:72px; object-fit:contain; margin:0 auto 6px; display:block;">
                            <?php endif; ?>
                            <h1 style="margin:0; font-size:23pt; color:#1B3B6F;"><?= e($s['school_name']) ?></h1>
                            <div style="font-size:18pt; font-weight:700; margin-top:4px;">
                                แบบทดสอบวัดผลสัมฤทธิ์ทางการเรียน · <?= e($activeSubject['project_name']) ?>
                            </div>
                            <div style="font-size:16.5pt;">
                                ภาคเรียนที่ <?= e($activeSubject['semester']) ?> ปีการศึกษา <?= e($activeSubject['academic_year']) ?>
                            </div>
                            <div class="set-badge">ข้อสอบชุดที่ <?= $setNo ?></div>
                        </div>

                        <table class="cover-info">
                            <tr><td class="l">รหัสวิชา / ชื่อรายวิชา</td><td><strong><?= e($subjectCode) ?> <?= e($activeSubject['subject_name']) ?></strong></td></tr>
                            <tr><td class="l">ระดับชั้น</td><td><strong><?= e($classLevel) ?></strong></td></tr>
                            <tr><td class="l">ครูผู้สอน</td><td><?= e($activeSubject['teacher_name']) ?></td></tr>
                            <tr><td class="l">จำนวนข้อสอบ / คะแนนเต็ม</td><td><strong><?= count($items) ?> ข้อ (<?= count($items) ?> คะแนน)</strong></td></tr>
                            <tr><td class="l">เวลาที่ใช้สอบ</td><td><strong><?= $mins ?> นาที</strong></td></tr>
                        </table>

                        <div style="text-align:left; border:1px solid #CBD5E1; background:#F8FAFC; padding:10px 14px; border-radius:6px; font-size:15.5pt;">
                            <strong>คำชี้แจงสำหรับผู้เข้าสอบ:</strong>
                            <p style="margin:4px 0 0;"><?= nl2br(e($instr !== '' ? $instr : 'ให้นักเรียนฝนรหัสนักเรียน เลขชุดข้อสอบ และคำตอบที่ถูกต้องที่สุดลงในกระดาษคำตอบ OMR')) ?></p>
                        </div>

                        <div style="display:flex; justify-content:space-between; align-items:flex-end; margin-top:16px; border-top:1px solid #CBD5E1; padding-top:10px;">
                            <div style="text-align:left; font-size:14.5pt;">
                                ชื่อ-สกุล ........................................................... เลขที่ .......... ห้อง ..........
                            </div>
                            <div>
                                <?= StBarcode::renderCode39Svg($barcodeVal, 34) ?>
                                <div style="font-size:11pt; color:#475569; margin-top:2px;"><?= e(StBarcode::sanitizeCode39($barcodeVal)) ?></div>
                            </div>
                        </div>
                    </div>
                </article>
            <?php endif; ?>

            <article class="sheet">
                <div class="paper-header">
                    <span><?= e($subjectCode) ?> <?= e($activeSubject['subject_name']) ?> (<?= e($classLevel) ?>)</span>
                    <span style="border:1.5px solid #1B3B6F; padding:1px 12px; border-radius:4px; color:#1B3B6F;">ชุดที่ <?= $setNo ?></span>
                </div>

                <div class="two-col">
                    <?php foreach ($items as $idx => $it): ?>
                        <?php
                        $qObj = $qMap[(int)($it['qid'] ?? 0)] ?? null;
                        if (!$qObj) continue;
                        $chOrder = is_array($it['choices'] ?? null) ? $it['choices'] : [1, 2, 3, 4];
                        ?>
                        <div class="q-item">
                            <div class="q-stem"><?= $idx + 1 ?>. <?= nl2br(e((string)$qObj['question_text'])) ?></div>
                            <?php if (!empty($qObj['image_file'])): ?>
                                <img src="media.php?file=<?= rawurlencode((string)$qObj['image_file']) ?>" alt="ภาพประกอบข้อ <?= $idx + 1 ?>" class="q-img">
                            <?php endif; ?>
                            <div class="q-choices">
                                <?php foreach ($chOrder as $pos => $origC): ?>
                                    <?php $cField = 'choice' . (int)$origC; ?>
                                    <div><?= e($choiceThai[$pos + 1] ?? (string)($pos + 1)) ?>. <?= e((string)($qObj[$cField] ?? '')) ?></div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

</body>
</html>

