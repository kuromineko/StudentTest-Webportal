<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/barcode.php';

if (!is_teacher_logged_in() && !is_admin_logged_in()) {
    require_teacher('../');
}
$teacher = current_teacher();
$pdo     = db();
$s       = get_settings();

$esId          = isset($_GET['es_id']) ? (int)$_GET['es_id'] : 0;
$activeSubject = resolve_exam_subject_for_teacher_or_admin($esId);
if (!$activeSubject) {
    exit('ไม่พบรายวิชาที่ต้องการพิมพ์');
}

$projectId   = (int)$activeSubject['portal_project_id'];
$subjectCode = (string)$activeSubject['subject_code'];
$subjectName = (string)$activeSubject['subject_name'];
$classLevel  = (string)$activeSubject['class_level'];
$schoolName  = (string)$s['school_name'];
$teacherName = (string)($activeSubject['teacher_name'] ?: ($teacher['full_name'] ?? ''));
$termYear    = trim((string)$activeSubject['semester']) . '/' . trim((string)$activeSubject['academic_year']);
if ($termYear === '' || $termYear === '/') {
    $termYear = '1/' . ((int)date('Y') + 543);
}

$setParam  = (string)($_GET['set'] ?? '1');
$mode      = (string)($_GET['mode'] ?? 'paper'); // paper | key
$showCover = (string)($_GET['cover'] ?? '1') === '1';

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
$logoSrc    = $hasLogo ? ('../' . $logoPath) : '';

// เตรียมข้อมูลชุดข้อสอบสำหรับตัวจัดหน้า FixedPage 794x1123 (มาตรฐาน Desktop QuestionPaperGeneratorWindow)
$setsPayload = [];
foreach ($sets as $ks) {
    $setNo    = (int)$ks['test_set'];
    $meta     = json_decode((string)$ks['question_order_json'], true);
    $rawItems = is_array($meta['items'] ?? null) ? $meta['items'] : [];
    $examType = trim((string)($meta['exam_type'] ?? 'กลางภาค'));
    if ($examType === '') $examType = 'กลางภาค';
    $mins     = (int)($meta['minutes'] ?? 60);
    $instr    = trim((string)($meta['instructions'] ?? 'ให้นักเรียนเลือกคำตอบที่ถูกต้องที่สุดเพียงข้อเดียว แล้วระบายลงในกระดาษคำตอบ'));
    $bcData   = 'SET' . $setNo . '-' . $subjectCode;
    $bcSvg    = StBarcode::renderCode39Svg($bcData, 24.0, 1.0, 2.2, 9.0, '#000000');

    $renderedItems = [];
    $dispNum = 0;
    foreach ($rawItems as $it) {
        $qObj = $qMap[(int)($it['qid'] ?? 0)] ?? null;
        if (!$qObj) continue;
        $dispNum++;
        $chOrder = is_array($it['choices'] ?? null) ? $it['choices'] : [1, 2, 3, 4];
        $choices = [];
        foreach ($chOrder as $pos => $origC) {
            $cField = 'choice' . (int)$origC;
            $choices[] = [
                'label' => $choiceThai[$pos + 1] ?? (string)($pos + 1),
                'text'  => (string)($qObj[$cField] ?? ''),
            ];
        }
        $renderedItems[] = [
            'num'      => $dispNum,
            'stem'     => (string)$qObj['question_text'],
            'img'      => !empty($qObj['image_file']) ? ('media.php?file=' . rawurlencode((string)$qObj['image_file'])) : '',
            'choices'  => $choices,
        ];
    }

    $setsPayload[] = [
        'setNo'        => $setNo,
        'examType'     => $examType,
        'minutes'      => $mins,
        'instructions' => $instr,
        'barcodeSvg'   => $bcSvg,
        'totalCount'   => count($renderedItems),
        'items'        => $renderedItems,
    ];
}

// 6 กฎมาตรฐานหน้าปกข้อสอบ ตรง Desktop QuestionPaperGeneratorWindow.xaml.cs
$officialCoverRules = [
    '1. ห้ามเปิดข้อสอบก่อนได้รับอนุญาตจากกรรมการคุมสอบ',
    '2. ให้เขียนชื่อ-สกุล เลขที่นั่งสอบ สถานที่สอบ และห้องสอบ ลงในกล่องด้านบนของปกข้อสอบ',
    '3. ตรวจสอบข้อมูลในกระดาษคำตอบว่าถูกต้องตรงกับข้อมูลของตนเองหรือไม่ หากไม่ถูกต้องให้รีบแจ้งกรรมการคุมสอบ',
    '4. ให้ใช้ดินสอดำ 2B ระบายวงกลมตัวเลือกในกระดาษคำตอบให้เต็มวง และระบายรหัสชุดข้อสอบให้ตรงกับปก',
    '5. ห้ามนำแบบทดสอบและกระดาษคำตอบออกจากห้องสอบโดยเด็ดขาด',
    '6. ไม่อนุญาตให้ผู้เข้าสอบออกจากห้องสอบก่อนหมดเวลาสอบ และต้องได้รับอนุญาตจากกรรมการคุมสอบ',
];
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $mode === 'key' ? 'ใบเฉลยข้อสอบ_' : 'กระดาษคำถาม_' ?><?= e($subjectCode) ?></title>
    <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
    <style>
        <?php render_print_font_face(); ?>
        @page { size: A4 portrait; margin: 0; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #DCE4EE;
            color: #000000;
            font-family: Tahoma, sans-serif;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar {
            position: sticky; top: 0; z-index: 99;
            background: #1B3B6F; color: #fff;
            border-bottom: 3px solid #C9A227;
            padding: 10px 20px;
            display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;
            font-size: 13.5px;
        }
        .tbtn {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 7px 14px; border-radius: 6px; font-weight: 700;
            border: 1px solid rgba(255,255,255,0.28); cursor: pointer;
            text-decoration: none; color: #fff; background: rgba(255,255,255,0.12);
        }
        .tbtn-gold { background: #C9A227; color: #1A1200; border-color: #C9A227; }
        .stage { padding: 20px 14px 40px; display: flex; flex-direction: column; align-items: center; gap: 22px; }

        /* Exact Desktop FixedPage: 794 x 1123 (A4 @ 96 DPI) */
        .fixed-page {
            width: 794px;
            height: 1123px;
            background: #FFFFFF;
            position: relative;
            overflow: hidden;
            box-shadow: 0 10px 28px rgba(0,0,0,0.18);
            page-break-after: always;
            break-after: page;
            font-family: 'THSarabunScaled', 'TH SarabunPSK', 'TH Sarabun New', Tahoma, sans-serif;
        }
        .fixed-page:last-child {
            page-break-after: auto;
            break-after: auto;
        }

        /* Cover Page (matches Desktop CreateCoverPageElement exactly) */
        .cover-wrap {
            width: 714px;
            margin: 40px 40px 80px 40px;
        }
        .cover-logo {
            width: 110px; height: 110px; object-fit: contain;
            display: block; margin: 0 auto 10px;
        }
        .cover-fallback-icon {
            width: 54px; height: 54px; display: block; margin: 10px auto 14px; color: #00008B;
        }
        .cover-school {
            font-size: 24px; font-weight: 700; text-align: center; margin: 0 0 20px; color: #000;
        }
        .desk-box {
            border: 1px solid #000000;
            margin-bottom: 8px;
            background: #FFFFFF;
        }
        .cover-b1 { padding: 20px; }
        .cover-b1-grid {
            display: grid; grid-template-columns: 1fr 1fr; row-gap: 15px; column-gap: 12px;
            font-size: 14px; font-weight: 700;
        }
        .cover-b2 { padding: 25px 20px; text-align: center; }
        .cover-b3 { padding: 20px; }
        .cover-b4 { padding: 15px; text-align: center; margin-bottom: 0; }
        .cover-rule {
            font-size: 14px; line-height: 1.45; margin: 0 0 8px 15px;
        }
        .cover-rule:last-child { margin-bottom: 0; }

        /* Exam Page Header (matches Desktop CreateExamHeaderElement: left 40, top 25, width 714) */
        .exam-header {
            position: absolute;
            left: 40px;
            top: 25px;
            width: 714px;
        }
        .eh-main {
            border: 1px solid #000000;
            display: grid;
            grid-template-columns: 90px 1fr;
            background: #FFFFFF;
        }
        .eh-logo-cell {
            border-right: 1px solid #000000;
            padding: 6px;
            display: flex; align-items: center; justify-content: center;
        }
        .eh-logo-cell img { width: 64px; height: 64px; object-fit: contain; display: block; }
        .eh-logo-placeholder { font-size: 16px; color: #808080; }
        .eh-info { padding: 6px 12px; }
        .eh-row {
            display: flex; justify-content: space-between; align-items: baseline; gap: 10px;
            margin-bottom: 4px; font-size: 12px; line-height: 1.35;
        }
        .eh-row:last-child { margin-bottom: 0; }
        .eh-inst {
            border: 1px solid #000000;
            border-top: none;
            padding: 4px 10px;
            font-size: 11.5px;
            line-height: 1.35;
            background: #FFFFFF;
        }

        /* 2-Column Question Container (matches Desktop FlowDocument: left 40, colW 345, gap 24) */
        .q-columns {
            position: absolute;
            left: 40px;
            width: 714px;
            display: grid;
            grid-template-columns: 345px 345px;
            column-gap: 24px;
            align-items: start;
        }
        .q-col { width: 345px; }
        .q-item {
            margin: 0 0 14px 0;
            font-family: Tahoma, sans-serif;
            font-size: 13px;
            line-height: 19px;
            color: #000000;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .q-stem { font-weight: 700; }
        .q-img {
            display: block;
            max-width: 280px;
            max-height: 140px;
            margin: 4px 0;
            object-fit: contain;
        }
        .q-choice { padding-left: 14px; }

        /* Bottom-Right Code 39 Barcode (matches Desktop FixedPage.SetRight 40, SetBottom 25) */
        .page-barcode {
            position: absolute;
            right: 40px;
            bottom: 25px;
            max-width: 320px;
        }

        /* Off-screen exact-width measurement sandbox for deterministic pagination */
        #measureSandbox {
            position: fixed;
            left: -9999px;
            top: 0;
            width: 345px;
            visibility: hidden;
            pointer-events: none;
        }

        /* Answer Key Sheet */
        .key-sheet {
            width: 794px;
            min-height: 1123px;
            background: #FFFFFF;
            padding: 36px 40px;
            box-shadow: 0 10px 28px rgba(0,0,0,0.18);
        }
        .key-table { width: 100%; border-collapse: collapse; font-size: 13px; margin-top: 10px; }
        .key-table th, .key-table td { border: 1px solid #475569; padding: 5px 8px; text-align: center; }
        .key-table th { background: #E8EEF7; color: #1B3B6F; }

        @media print {
            body { background: #FFFFFF !important; }
            .toolbar { display: none !important; }
            .stage { padding: 0; gap: 0; display: block; }
            .fixed-page, .key-sheet {
                width: 210mm;
                height: 296.5mm;
                box-shadow: none;
                margin: 0;
            }
            #measureSandbox { display: none !important; }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <div>
        <strong><?= $mode === 'key' ? 'ใบเฉลยสำหรับครูผู้สอน' : 'กระดาษคำถามมาตรฐาน StudentTest (ขนาด A4 2 คอลัมน์ เหมือน Desktop)' ?></strong>
        — <?= e($subjectCode) ?> <?= e($subjectName) ?> (<?= count($sets) ?> ชุด)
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

<?php if ($mode === 'key'): ?>
    <div class="stage">
        <article class="key-sheet">
            <div style="text-align:center; border-bottom:2px solid #1B3B6F; padding-bottom:10px; margin-bottom:14px;">
                <h1 style="margin:0; font-size:20px; color:#1B3B6F;"><?= e($schoolName) ?></h1>
                <div style="font-size:15px; font-weight:700; margin-top:4px;">ใบเฉลยข้อสอบ (เฉพาะครูผู้สอน — ห้ามเผยแพร่ก่อนสอบ)</div>
                <div style="font-size:13px; color:#334155; margin-top:4px;">
                    รายวิชา <?= e($subjectCode) ?> <?= e($subjectName) ?> · ระดับชั้น <?= e($classLevel) ?> ·
                    ภาคเรียนที่ <?= e($termYear) ?> · ผู้ออกข้อสอบ <?= e($teacherName) ?>
                </div>
            </div>

            <?php
            $maxQ = 0;
            $parsedSets = [];
            foreach ($sets as $ks) {
                $arr = array_values(array_filter(explode(',', (string)$ks['answers_csv']), 'strlen'));
                $parsedSets[(int)$ks['test_set']] = $arr;
                if (count($arr) > $maxQ) $maxQ = count($arr);
            }
            $half = (int)ceil($maxQ / 2);
            ?>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px;">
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
                                        <td><strong><?= $v > 0 ? e(($choiceThai[$v] ?? '') . ' (' . $v . ')') : '-' ?></strong></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>
                <?php endfor; ?>
            </div>
        </article>
    </div>
<?php else: ?>
    <!-- พื้นที่วัดความสูงข้อสอบจริงเพื่อแบ่งหน้า 794x1123 2 คอลัมน์เหมือน Desktop FlowDocument -->
    <div id="measureSandbox" aria-hidden="true"></div>

    <div class="stage" id="paperStage">
        <div style="padding:30px; color:#334155; font-size:14px;">กำลังจัดหน้ากระดาษคำถามมาตรฐาน A4 (2 คอลัมน์)...</div>
    </div>

    <script>
    (function () {
        var DOC = {
            schoolName:  <?= json_encode($schoolName, JSON_UNESCAPED_UNICODE) ?>,
            subjectCode: <?= json_encode($subjectCode, JSON_UNESCAPED_UNICODE) ?>,
            subjectName: <?= json_encode($subjectName, JSON_UNESCAPED_UNICODE) ?>,
            classLevel:  <?= json_encode($classLevel, JSON_UNESCAPED_UNICODE) ?>,
            teacherName: <?= json_encode($teacherName, JSON_UNESCAPED_UNICODE) ?>,
            termYear:    <?= json_encode($termYear, JSON_UNESCAPED_UNICODE) ?>,
            logoSrc:     <?= json_encode($logoSrc, JSON_UNESCAPED_UNICODE) ?>,
            showCover:   <?= $showCover ? 'true' : 'false' ?>,
            coverRules:  <?= json_encode($officialCoverRules, JSON_UNESCAPED_UNICODE) ?>,
            sets:        <?= json_encode($setsPayload, JSON_UNESCAPED_UNICODE) ?>
        };

        function escHtml(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function nl2brEsc(str) {
            return escHtml(str).replace(/\r?\n/g, '<br>');
        }

        function buildQuestionDom(item) {
            var div = document.createElement('div');
            div.className = 'q-item';

            var stem = document.createElement('div');
            stem.className = 'q-stem';
            stem.innerHTML = escHtml(item.num) + '. ' + nl2brEsc(item.stem);
            div.appendChild(stem);

            if (item.img) {
                var img = document.createElement('img');
                img.className = 'q-img';
                img.src = item.img;
                img.alt = 'ภาพประกอบข้อ ' + item.num;
                div.appendChild(img);
            }

            for (var c = 0; c < item.choices.length; c++) {
                var ch = document.createElement('div');
                ch.className = 'q-choice';
                ch.textContent = item.choices[c].label + '. ' + item.choices[c].text;
                div.appendChild(ch);
            }
            return div;
        }

        function buildCoverPage(setObj) {
            var page = document.createElement('article');
            page.className = 'fixed-page';

            var logoHtml = DOC.logoSrc
                ? '<img class="cover-logo" src="' + escHtml(DOC.logoSrc) + '" alt="School Logo">'
                : '<svg class="cover-fallback-icon" viewBox="0 0 24 24" fill="currentColor"><path d="M12 3L1 9l11 6 9-4.91V17h2V9L12 3zm-7 9.18v4L12 20l7-3.82v-4L12 16l-7-3.82z"/></svg>';

            var rulesHtml = '';
            for (var r = 0; r < DOC.coverRules.length; r++) {
                rulesHtml += '<div class="cover-rule">' + escHtml(DOC.coverRules[r]) + '</div>';
            }

            page.innerHTML =
                '<div class="cover-wrap">' +
                    logoHtml +
                    '<h1 class="cover-school">' + escHtml(DOC.schoolName) + '</h1>' +
                    '<div class="desk-box cover-b1">' +
                        '<div class="cover-b1-grid">' +
                            '<div>ชื่อ-สกุล ..........................................................</div>' +
                            '<div>เลขที่นั่งสอบ .................................................</div>' +
                            '<div>สถานที่สอบ .......................................................</div>' +
                            '<div>ห้องสอบ ......................................................</div>' +
                        '</div>' +
                    '</div>' +
                    '<div class="desk-box cover-b2">' +
                        '<div style="font-size:18px; font-weight:700; margin-bottom:10px;">รหัสวิชา ' + escHtml(DOC.subjectCode) + ' &nbsp;&nbsp; วิชา ' + escHtml(DOC.subjectName) + '</div>' +
                        '<div style="font-size:15px; margin-bottom:10px;">ระดับชั้น ' + escHtml(DOC.classLevel) + ' &nbsp;&nbsp; ภาคเรียนที่ ' + escHtml(DOC.termYear) + '</div>' +
                        '<div style="font-size:14px; margin-bottom:5px;">แบบทดสอบมีทั้งหมด ' + escHtml(setObj.totalCount) + ' ข้อ</div>' +
                        '<div style="font-size:14px; color:#6B7280; margin-bottom:15px;">( ให้นักเรียนตรวจสอบความครบถ้วนก่อนเริ่มทำข้อสอบ )</div>' +
                        '<div style="font-size:18px; font-weight:700; color:#DC2626;">รหัสชุดข้อสอบ: ชุดที่ ' + escHtml(setObj.setNo) + '</div>' +
                    '</div>' +
                    '<div class="desk-box cover-b3">' +
                        '<div style="font-size:16px; font-weight:700; margin-bottom:10px;">คำชี้แจง</div>' +
                        rulesHtml +
                    '</div>' +
                    '<div class="desk-box cover-b4">' +
                        '<div style="font-size:14px; font-weight:700; margin-bottom:5px;">เอกสารนี้เป็นเอกสารสงวนสิทธิ์ของ ' + escHtml(DOC.schoolName) + '</div>' +
                        '<div style="font-size:14px;">ห้ามเผยแพร่ อ้างอิง หรือเฉลย ก่อนได้รับอนุญาต</div>' +
                    '</div>' +
                '</div>' +
                '<div class="page-barcode">' + setObj.barcodeSvg + '</div>';

            return page;
        }

        function buildExamHeaderHtml(setObj, pageNo, totalPages) {
            var logoCell = DOC.logoSrc
                ? '<img src="' + escHtml(DOC.logoSrc) + '" alt="Logo">'
                : '<span class="eh-logo-placeholder">LOGO</span>';

            var instHtml = '';
            if (pageNo === 1 && setObj.instructions) {
                instHtml = '<div class="eh-inst">คำชี้แจง: ' + escHtml(setObj.instructions) + '</div>';
            }

            return '<div class="exam-header">' +
                '<div class="eh-main">' +
                    '<div class="eh-logo-cell">' + logoCell + '</div>' +
                    '<div class="eh-info">' +
                        '<div class="eh-row">' +
                            '<span style="font-weight:700; font-size:13px;">' + escHtml(DOC.schoolName) + ' — แบบทดสอบวัดผล' + escHtml(setObj.examType) + '</span>' +
                            '<span>ภาคเรียนที่ ' + escHtml(DOC.termYear) + ' | หน้า ' + pageNo + '/' + totalPages + '</span>' +
                        '</div>' +
                        '<div class="eh-row">' +
                            '<span>รายวิชา ' + escHtml(DOC.subjectName) + ' (' + escHtml(DOC.subjectCode) + ')</span>' +
                            '<span>ระดับชั้น ' + escHtml(DOC.classLevel) + '</span>' +
                        '</div>' +
                        '<div class="eh-row">' +
                            '<span>จำนวน ' + escHtml(setObj.totalCount) + ' ข้อ | เวลา ' + escHtml(setObj.minutes) + ' นาที | ผู้ออกข้อสอบ ' + escHtml(DOC.teacherName) + '</span>' +
                            '<span style="font-weight:700; color:#DC2626; font-size:13px;">ชุดที่ ' + escHtml(setObj.setNo) + '</span>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
                instHtml +
            '</div>';
        }

        function preloadAllImages() {
            var urls = {};
            if (DOC.logoSrc) urls[DOC.logoSrc] = true;
            for (var s = 0; s < DOC.sets.length; s++) {
                var items = DOC.sets[s].items || [];
                for (var i = 0; i < items.length; i++) {
                    if (items[i].img) urls[items[i].img] = true;
                }
            }
            var promises = Object.keys(urls).map(function (u) {
                return new Promise(function (resolve) {
                    var im = new Image();
                    im.onload = resolve;
                    im.onerror = resolve;
                    im.src = u;
                });
            });
            return Promise.all(promises);
        }

        function renderAllPages() {
            var stage = document.getElementById('paperStage');
            var sandbox = document.getElementById('measureSandbox');
            stage.innerHTML = '';

            // Exact Desktop FlowDocument vertical margins:
            // Top on Page 1 = 165px (clears header + instruction box), Top on Page 2+ = 132px (clears header)
            // Bottom clear = 82px (clears Code 39 barcode at bottom 25px) -> content ends at y = 1041px
            var CONTENT_BOTTOM = 1041;
            var TOP_PAGE1 = 165;
            var TOP_PAGE_NEXT = 132;

            for (var s = 0; s < DOC.sets.length; s++) {
                var setObj = DOC.sets[s];

                // 1. Cover page (1 full 794x1123 page)
                if (DOC.showCover) {
                    stage.appendChild(buildCoverPage(setObj));
                }

                // วัดความสูงจริงของหัวข้อสอบหน้า 1 (กันคำชี้แจงยาวเกิน 2 บรรทัดทับข้อที่ 1)
                sandbox.style.width = '714px';
                sandbox.innerHTML = buildExamHeaderHtml(setObj, 1, 1);
                var hdr1El = sandbox.querySelector('.exam-header');
                var hdr1H = hdr1El ? Math.ceil(hdr1El.getBoundingClientRect().height) : 126;
                var topPage1Dynamic = Math.max(TOP_PAGE1, 25 + hdr1H + 14);
                sandbox.innerHTML = '';
                sandbox.style.width = '345px';

                // 2. Measure every question node inside exact 345px column width
                var items = setObj.items || [];
                var measured = [];
                sandbox.innerHTML = '';
                for (var i = 0; i < items.length; i++) {
                    var node = buildQuestionDom(items[i]);
                    sandbox.appendChild(node);
                    var h = Math.ceil(node.getBoundingClientRect().height) + 14; // include 14px bottom margin
                    measured.push({ item: items[i], height: h });
                }
                sandbox.innerHTML = '';

                // 3. Pack cleanly into 2 columns per page (Left Col -> Right Col -> Next Page)
                var pagesData = [];
                var idx = 0;
                while (idx < measured.length || pagesData.length === 0) {
                    var isFirst = (pagesData.length === 0);
                    var topY = isFirst ? topPage1Dynamic : TOP_PAGE_NEXT;
                    var maxColH = CONTENT_BOTTOM - topY;
                    var leftCol = [];
                    var rightCol = [];

                    var hLeft = 0;
                    while (idx < measured.length) {
                        var mL = measured[idx];
                        if (leftCol.length > 0 && (hLeft + mL.height) > maxColH) break;
                        leftCol.push(mL.item);
                        hLeft += mL.height;
                        idx++;
                    }

                    var hRight = 0;
                    while (idx < measured.length) {
                        var mR = measured[idx];
                        if (rightCol.length > 0 && (hRight + mR.height) > maxColH) break;
                        rightCol.push(mR.item);
                        hRight += mR.height;
                        idx++;
                    }

                    pagesData.push({ topY: topY, left: leftCol, right: rightCol });
                    if (measured.length === 0) break;
                }

                var totalPages = pagesData.length;
                for (var p = 0; p < totalPages; p++) {
                    var pd = pagesData[p];
                    var pageEl = document.createElement('article');
                    pageEl.className = 'fixed-page';
                    pageEl.innerHTML = buildExamHeaderHtml(setObj, p + 1, totalPages);

                    var colsWrap = document.createElement('div');
                    colsWrap.className = 'q-columns';
                    colsWrap.style.top = pd.topY + 'px';

                    var col1 = document.createElement('div');
                    col1.className = 'q-col';
                    for (var a = 0; a < pd.left.length; a++) {
                        col1.appendChild(buildQuestionDom(pd.left[a]));
                    }

                    var col2 = document.createElement('div');
                    col2.className = 'q-col';
                    for (var b = 0; b < pd.right.length; b++) {
                        col2.appendChild(buildQuestionDom(pd.right[b]));
                    }

                    colsWrap.appendChild(col1);
                    colsWrap.appendChild(col2);
                    pageEl.appendChild(colsWrap);

                    var bcWrap = document.createElement('div');
                    bcWrap.className = 'page-barcode';
                    bcWrap.innerHTML = setObj.barcodeSvg;
                    pageEl.appendChild(bcWrap);

                    stage.appendChild(pageEl);
                }
            }
        }

        preloadAllImages().then(renderAllPages);
    })();
    </script>
<?php endif; ?>

</body>
</html>
