<?php
/**
 * StudentTest Web Portal - Standard OMR Answer Sheet Vector SVG Generator
 * 100% Pixel & Geometry Standard Parity with StudentTest Desktop (AnswerSheetGeneratorWindow.xaml.cs)
 *
 * Canvas: 794 x 1123 (A4 @ 96 DPI)
 * - Left 55 timing marks (x=10..30, h=6, pitch=20)
 * - 3 Main Bordered Boxes (x=55..759, width=704):
 *     1. Header Box      (y=20..262,  h=242): School, Proctor Absent (ข)/Cancel (ย), Student Info + 2 Signatures, 5-Digit Student ID Grid (12x20 rows)
 *     2. Instruction Box (y=320..462, h=142): 5 Official Rules + 4 Visual Shading Examples + Test Set 1..6 Bubbles
 *     3. Question Box    (y=479..1003, h=524): 1..4 Columns (25 questions/col, up to 100 questions), Choices 1-2-3-4
 * - Footer: Official Notice Pill + 16 Circles + Code 39 Barcode + School/Subject/Teacher Line
 *
 * Cross-Compatible: Sheets printed from Web scan cleanly in BOTH Web Browser OMR (omr_engine.js)
 * AND StudentTest Desktop OpenCV (TeacherGradingWindow.xaml.cs), and vice versa!
 */

declare(strict_types=1);

require_once __DIR__ . '/barcode.php';

class StOmrSheet
{
    private static $renderSeq = 0;

    /**
     * Exact 7 official theme colors matching Desktop AnswerSheetGeneratorWindow.xaml
     */
    public static function themeOptions(): array
    {
        return [
            '#203864' => 'สีน้ำเงินเข้ม (มาตรฐาน สพฐ.)',
            '#3498DB' => 'สีฟ้า (แยกชุด/ระดับชั้น)',
            '#2C3E50' => 'สีดำ (เหมาะกับพิมพ์ขาวดำ)',
            '#C0392B' => 'สีแดง (แยกชุด/ระดับชั้น)',
            '#27AE60' => 'สีเขียว (แยกชุด/ระดับชั้น)',
            '#D35400' => 'สีส้ม (แยกชุด/ระดับชั้น)',
            '#8E44AD' => 'สีม่วง (แยกชุด/ระดับชั้น)',
        ];
    }

    /**
     * Resolve legacy theme keys or hex codes into valid hex color
     */
    public static function resolveThemeColor(string $theme): string
    {
        $legacy = [
            'navy'    => '#203864',
            'blue'    => '#3498DB',
            'bw'      => '#2C3E50',
            'crimson' => '#C0392B',
            'red'     => '#C0392B',
            'green'   => '#27AE60',
            'orange'  => '#D35400',
            'purple'  => '#8E44AD',
        ];
        $t = trim($theme);
        if (isset($legacy[strtolower($t)])) {
            return $legacy[strtolower($t)];
        }
        $upper = strtoupper($t);
        if (isset(self::themeOptions()[$upper])) {
            return $upper;
        }
        return '#203864';
    }

    /**
     * Render a single standard 16px OMR bubble centered at ($cx, $cy)
     */
    private static function renderBubble(float $cx, float $cy, string $label, string $themeColor, bool $isShaded = false): string
    {
        $cxStr  = (string)round($cx, 2);
        $cyStr  = (string)round($cy, 2);
        $tyStr  = (string)round($cy + 3.5, 2);
        $stroke = $isShaded ? '#000000' : $themeColor;
        $fill   = $isShaded ? '#000000' : '#FFFFFF';
        $tFill  = $isShaded ? '#FFFFFF' : $themeColor;
        $txt    = htmlspecialchars($label, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<circle cx="' . $cxStr . '" cy="' . $cyStr . '" r="8" fill="' . $fill . '" stroke="' . $stroke . '" stroke-width="1"/>'
             . '<text x="' . $cxStr . '" y="' . $tyStr . '" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="10" fill="' . $tFill . '">' . $txt . '</text>';
    }

    /**
     * Render one visual shading example bubble matching Desktop CreateExampleBubble()
     * $style: empty | full | half | cross | check
     */
    private static function renderExampleBubble(float $cx, float $cy, string $label, string $style, string $themeColor): string
    {
        $cxR = round($cx, 2);
        $cyR = round($cy, 2);
        $tyR = round($cy + 3.5, 2);
        $txt = htmlspecialchars($label, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $out = [];

        if ($style === 'full') {
            $out[] = '<circle cx="' . $cxR . '" cy="' . $cyR . '" r="8" fill="' . $themeColor . '" stroke="' . $themeColor . '" stroke-width="1"/>';
            $out[] = '<text x="' . $cxR . '" y="' . $tyR . '" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="10" fill="#FFFFFF">' . $txt . '</text>';
        } elseif ($style === 'half') {
            // Left half filled, right half white (exact Desktop visual)
            $out[] = '<path d="M ' . $cxR . ' ' . round($cy - 8, 2) . ' A 8 8 0 0 0 ' . $cxR . ' ' . round($cy + 8, 2) . ' Z" fill="' . $themeColor . '"/>';
            $out[] = '<circle cx="' . $cxR . '" cy="' . $cyR . '" r="8" fill="none" stroke="' . $themeColor . '" stroke-width="1"/>';
            $out[] = '<text x="' . $cxR . '" y="' . $tyR . '" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="10" fill="' . $themeColor . '">' . $txt . '</text>';
        } elseif ($style === 'cross') {
            $out[] = '<circle cx="' . $cxR . '" cy="' . $cyR . '" r="8" fill="' . $themeColor . '" stroke="' . $themeColor . '" stroke-width="1"/>';
            $out[] = '<text x="' . $cxR . '" y="' . $tyR . '" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="10" fill="#FFFFFF">' . $txt . '</text>';
            $out[] = '<path d="M ' . round($cx - 6, 2) . ' ' . round($cy - 6, 2) . ' L ' . round($cx + 6, 2) . ' ' . round($cy + 6, 2)
                   . ' M ' . round($cx + 6, 2) . ' ' . round($cy - 6, 2) . ' L ' . round($cx - 6, 2) . ' ' . round($cy + 6, 2)
                   . '" stroke="' . $themeColor . '" stroke-width="1.5" stroke-linecap="round"/>';
        } elseif ($style === 'check') {
            $out[] = '<circle cx="' . $cxR . '" cy="' . $cyR . '" r="8" fill="#FFFFFF" stroke="' . $themeColor . '" stroke-width="1"/>';
            $out[] = '<text x="' . $cxR . '" y="' . $tyR . '" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="10" fill="' . $themeColor . '">' . $txt . '</text>';
            $out[] = '<path d="M ' . round($cx - 5, 2) . ' ' . round($cy + 1, 2) . ' L ' . round($cx - 1.5, 2) . ' ' . round($cy + 4.5, 2)
                   . ' L ' . round($cx + 5, 2) . ' ' . round($cy - 4, 2)
                   . '" fill="none" stroke="' . $themeColor . '" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>';
        } else {
            $out[] = '<circle cx="' . $cxR . '" cy="' . $cyR . '" r="8" fill="#FFFFFF" stroke="' . $themeColor . '" stroke-width="1"/>';
            $out[] = '<text x="' . $cxR . '" y="' . $tyR . '" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="10" fill="' . $themeColor . '">' . $txt . '</text>';
        }

        return implode('', $out);
    }

    /**
     * Render one complete Desktop-Standard OMR Answer Sheet (794 x 1123 Vector SVG)
     */
    public static function renderSvg(array $opts): string
    {
        $schoolName      = trim((string)($opts['school_name'] ?? 'โรงเรียน'));
        $subjectCode     = trim((string)($opts['subject_code'] ?? ''));
        $subjectName     = trim((string)($opts['subject_name'] ?? ''));
        $teacherName     = trim((string)($opts['teacher_name'] ?? 'ไม่ระบุ'));
        $termYear        = trim((string)($opts['term_year'] ?? '-'));
        $examDate        = trim((string)($opts['exam_date'] ?? date('d/m/Y')));
        $timeLimit       = trim((string)($opts['time_limit'] ?? '60'));
        $studentId       = trim((string)($opts['student_id'] ?? ''));
        $studentName     = trim((string)($opts['student_name'] ?? ''));
        $classRoom       = trim((string)($opts['class_room'] ?? ''));
        $seatNo          = trim((string)($opts['seat_no'] ?? ''));
        $spareIndex      = max(0, (int)($opts['spare_index'] ?? 0));
        $isBlankTemplate = !empty($opts['is_blank_template']);
        $prefillId       = array_key_exists('prefill_id', $opts) ? !empty($opts['prefill_id']) : true;
        $totalQ          = max(1, min(100, (int)($opts['total_questions'] ?? 50)));
        $themeColor      = self::resolveThemeColor((string)($opts['theme'] ?? '#203864'));

        $esc = static function (string $t): string {
            return htmlspecialchars($t, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };

        // Determine Student ID digits to pre-fill (5 digits, matching Desktop CreateIdGridWithBoxes)
        $studentIdToShade = '';
        if (!$isBlankTemplate && $spareIndex === 0 && $studentId !== '') {
            $studentIdToShade = $studentId;
        }
        $idDigits = ['', '', '', '', ''];
        if ($studentIdToShade !== '') {
            $digitsOnly = preg_replace('/\D+/', '', $studentIdToShade);
            $safeId = str_pad($digitsOnly !== '' ? $digitsOnly : $studentIdToShade, 5, '0', STR_PAD_LEFT);
            if (strlen($safeId) > 5) {
                $safeId = substr($safeId, -5);
            }
            for ($d = 0; $d < 5; $d++) {
                $idDigits[$d] = $safeId[$d];
            }
        }

        // Exact Desktop barcode payload convention
        if ($isBlankTemplate) {
            $barcodeData = 'TEMPLATE-' . $subjectCode;
        } elseif ($spareIndex > 0) {
            $barcodeData = sprintf('SPARE%02d-%s', $spareIndex, $subjectCode);
        } else {
            $barcodeData = ($studentId !== '' ? $studentId : '00000') . '-' . $subjectCode;
        }

        $svg = [];
        $uid = ++self::$renderSeq;
        $svg[] = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 794 1123" width="100%" height="100%" style="display:block; background:#FFFFFF;">';
        $svg[] = '<defs>'
               . '<clipPath id="st_sch_' . $uid . '"><rect x="60" y="21" width="504" height="40"/></clipPath>'
               . '<clipPath id="st_mid_' . $uid . '"><rect x="190" y="62" width="376" height="198"/></clipPath>'
               . '</defs>';
        $svg[] = '<rect x="0" y="0" width="794" height="1123" fill="#FFFFFF"/>';

        // =====================================================================
        // 1. LEFT TIMING MARKS (55 black bars: x=10, w=20, h=6, pitch=20)
        // =====================================================================
        for ($i = 0; $i < 55; $i++) {
            $my = 28 + ($i * 20);
            $svg[] = '<rect x="10" y="' . $my . '" width="20" height="6" fill="#000000"/>';
        }

        // =====================================================================
        // 2. BOX 1: HEADER SECTION (x=55, y=20, w=704, h=242)
        //    Columns: 1.6* (132.14) | 4.6* (379.91) | 2.3* (189.95)
        // =====================================================================
        $boxX = 55.0;
        $boxW = 704.0;
        $hY   = 20.0;
        $hH   = 242.0;

        $col0W = 702.0 * (1.6 / 8.5); // 132.14
        $col1W = 702.0 * (4.6 / 8.5); // 379.91
        $col2W = 702.0 * (2.3 / 8.5); // 189.95
        $col1X = 56.0 + $col0W;       // 188.14
        $col2X = $col1X + $col1W;     // 568.05

        // Outer border of Box 1
        $svg[] = '<rect x="55" y="20" width="704" height="242" fill="#FFFFFF" stroke="' . $themeColor . '" stroke-width="1.5"/>';

        // School title bar spanning Col 0 + Col 1 (y=21..61)
        $schoolCx = round((56.0 + $col2X) / 2.0, 2);
        $svg[] = '<line x1="56" y1="61" x2="' . round($col2X, 2) . '" y2="61" stroke="' . $themeColor . '" stroke-width="1"/>';
        $svg[] = '<text x="' . $schoolCx . '" y="48" clip-path="url(#st_sch_' . $uid . ')" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="20" font-weight="700" fill="' . $themeColor . '">' . $esc($schoolName) . '</text>';

        // Col 0: Proctor Absent (ข) / Cancel (ย) (x=56..188.14, y=61..261)
        $proctorCx = round(56.0 + ($col0W / 2.0), 2); // 122.07 (exact Desktop 0.094*W = 121.2)
        $svg[] = '<line x1="' . round($col1X, 2) . '" y1="61" x2="' . round($col1X, 2) . '" y2="261" stroke="' . $themeColor . '" stroke-width="1"/>';
        // Sub-row 0 title
        $svg[] = '<line x1="56" y1="86" x2="' . round($col1X, 2) . '" y2="86" stroke="' . $themeColor . '" stroke-width="1"/>';
        $svg[] = '<text x="' . $proctorCx . '" y="77.5" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="10.2" font-weight="700" fill="' . $themeColor . '">กรรมการคุมสอบระบาย</text>';
        // Sub-row 1: กรณีขาดสอบ (ข) -> bubble center at y = 20 + 242*0.51 = 143.42
        $svg[] = '<line x1="56" y1="173.5" x2="' . round($col1X, 2) . '" y2="173.5" stroke="' . $themeColor . '" stroke-width="1"/>';
        $svg[] = '<text x="' . $proctorCx . '" y="125" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="11" font-weight="700" fill="' . $themeColor . '">กรณีขาดสอบ</text>';
        $svg[] = self::renderBubble($proctorCx, 143.4, 'ข', $themeColor, false);
        // Sub-row 2: กรณียกเลิกกระดาษแผ่นนี้ (ย) -> bubble center at y = 20 + 242*0.86 = 228.12
        $svg[] = '<text x="' . $proctorCx . '" y="209" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="10.5" font-weight="700" fill="' . $themeColor . '">กรณียกเลิกกระดาษแผ่นนี้</text>';
        $svg[] = self::renderBubble($proctorCx, 228.1, 'ย', $themeColor, false);

        // Col 1: Student Info & Dual Signature Boxes (x=188.14..568.05, y=61..261)
        $midX = round($col1X + 14.0, 2); // ~202.1
        $svg[] = '<g clip-path="url(#st_mid_' . $uid . ')">';
        $svg[] = '<text x="' . $midX . '" y="84" font-family="Tahoma, sans-serif" font-size="14" font-weight="700" fill="#000000">วิชา: ' . $esc($subjectName . ' (' . $subjectCode . ')') . '</text>';
        $svg[] = '<text x="' . $midX . '" y="103" font-family="Tahoma, sans-serif" font-size="11.5" fill="#000000">ภาคเรียน: ' . $esc($termYear) . '   วันที่สอบ: ' . $esc($examDate) . '   เวลา: ' . $esc($timeLimit) . ' นาที</text>';

        if ($isBlankTemplate) {
            $nameLine  = 'ชื่อ-สกุล  ......................................................................';
            $classLine = 'ชั้น  ........................      เลขที่  ........................';
        } elseif ($spareIndex > 0 || $studentName === '') {
            $nameLine  = 'ชื่อ-สกุล  ......................................................................';
            $classLine = 'ชั้น  ' . ($classRoom !== '' ? $classRoom : '....................') . '      เลขที่  ....................';
        } else {
            $nameLine  = 'ชื่อ-สกุล  ' . $studentName;
            $classLine = 'ชั้น  ' . ($classRoom !== '' ? $classRoom : '....................') . '      เลขที่  ' . ($seatNo !== '' ? $seatNo : '....................');
        }

        $svg[] = '<text x="' . $midX . '" y="131" font-family="Tahoma, sans-serif" font-size="14" font-weight="700" fill="#000000">' . $esc($nameLine) . '</text>';
        $svg[] = '<text x="' . $midX . '" y="155" font-family="Tahoma, sans-serif" font-size="14" font-weight="700" fill="#000000">' . $esc($classLine) . '</text>';

        // Dual signature boxes at bottom of Col 1 (y=194..252)
        $sigW  = 171.0;
        $sigL  = round($col1X + 14.0, 2);
        $sigR  = round($sigL + $sigW + 10.0, 2);
        $sigLC = round($sigL + $sigW / 2.0, 2);
        $sigRC = round($sigR + $sigW / 2.0, 2);

        $svg[] = '<rect x="' . $sigL . '" y="194" width="' . $sigW . '" height="58" fill="#FFFFFF" stroke="' . $themeColor . '" stroke-width="1"/>';
        $svg[] = '<text x="' . $sigLC . '" y="226" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="11.5" fill="#000000">(ลงชื่อ)...................................</text>';
        $svg[] = '<text x="' . $sigLC . '" y="243" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="10" fill="#6B7280">ลายมือชื่อผู้เข้าสอบ</text>';

        $svg[] = '<rect x="' . $sigR . '" y="194" width="' . $sigW . '" height="58" fill="#FFFFFF" stroke="' . $themeColor . '" stroke-width="1"/>';
        $svg[] = '<text x="' . $sigRC . '" y="226" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="11.5" fill="#000000">(ลงชื่อ)...................................</text>';
        $svg[] = '<text x="' . $sigRC . '" y="243" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="10" fill="#6B7280">ลายมือชื่อกรรมการคุมสอบ</text>';
        $svg[] = '</g>';

        // Col 2: 5-Digit Student ID Grid (x=568.05..758, y=21..261 -> 12 rows x 20px)
        $idColW = $col2W / 5.0; // 37.99px per digit column
        $svg[] = '<line x1="' . round($col2X, 2) . '" y1="21" x2="' . round($col2X, 2) . '" y2="261" stroke="' . $themeColor . '" stroke-width="1"/>';
        // Row 0: Header title bar
        $svg[] = '<rect x="' . round($col2X, 2) . '" y="21" width="' . round($col2W, 2) . '" height="20" fill="' . $themeColor . '"/>';
        $svg[] = '<text x="' . round($col2X + $col2W / 2.0, 2) . '" y="35" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="12" font-weight="700" fill="#FFFFFF">รหัสประจำตัวนักเรียน</text>';
        // Row 1: 5 write-in boxes (#F0F5FA)
        $svg[] = '<rect x="' . round($col2X, 2) . '" y="41" width="' . round($col2W, 2) . '" height="20" fill="#F0F5FA"/>';
        $svg[] = '<line x1="' . round($col2X, 2) . '" y1="41" x2="758" y2="41" stroke="' . $themeColor . '" stroke-width="1"/>';
        $svg[] = '<line x1="' . round($col2X, 2) . '" y1="61" x2="758" y2="61" stroke="' . $themeColor . '" stroke-width="1"/>';

        for ($c = 0; $c < 5; $c++) {
            $cx = $col2X + ($c + 0.5) * $idColW;
            if ($c > 0) {
                $vx = round($col2X + $c * $idColW, 2);
                $svg[] = '<line x1="' . $vx . '" y1="41" x2="' . $vx . '" y2="261" stroke="' . $themeColor . '" stroke-width="1"/>';
            }
            if ($idDigits[$c] !== '') {
                $svg[] = '<text x="' . round($cx, 2) . '" y="55.5" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="12" font-weight="700" fill="' . $themeColor . '">' . $esc($idDigits[$c]) . '</text>';
            }
            for ($r = 0; $r <= 9; $r++) {
                $cy       = 21.0 + ($r + 2) * 20.0 + 10.0; // 71, 91, ..., 251
                $isShaded = ($prefillId && $idDigits[$c] !== '' && $idDigits[$c] === (string)$r);
                $svg[]    = self::renderBubble($cx, $cy, (string)$r, $themeColor, $isShaded);
            }
        }

        // =====================================================================
        // 3. WARNING SECTION (x=55..759, y=262..302, h=40)
        // =====================================================================
        $svg[] = '<text x="60" y="279" font-family="Tahoma, sans-serif" font-size="12" font-weight="700" fill="' . $themeColor . '">กระดาษคำตอบแผ่นนี้มี 1 หน้า</text>';
        $svg[] = '<text x="60" y="295" font-family="Tahoma, sans-serif" font-size="12" font-weight="700" fill="' . $themeColor . '">เป็นกระดาษคำตอบวิชา' . $esc($subjectName) . '</text>';
        $svg[] = '<text x="754" y="295" text-anchor="end" font-family="Tahoma, sans-serif" font-size="12" font-weight="700" text-decoration="underline" fill="' . $themeColor . '">ห้ามขีดเขียนบนบาร์โค้ดและแถบดำ</text>';
        $svg[] = '<rect x="55" y="300" width="704" height="2" fill="#000000"/>';

        // =====================================================================
        // 4. BOX 2: INSTRUCTION & TEST SET SECTION (x=55, y=320, w=704, h=142)
        // =====================================================================
        $svg[] = '<rect x="55" y="320" width="704" height="142" fill="#FFFFFF" stroke="' . $themeColor . '" stroke-width="1.5"/>';
        // Divider between top (120px) and bottom test-set strip (20px)
        $svg[] = '<line x1="56" y1="440" x2="758" y2="440" stroke="' . $themeColor . '" stroke-width="1"/>';

        // Top Left (6.5* = 456px): คำแนะนำ + 5 bullets
        $svg[] = '<text x="284" y="338" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="13" font-weight="700" text-decoration="underline" fill="' . $themeColor . '">คำแนะนำ</text>';
        $bullets = [
            'ผู้เข้าสอบและกรรมการคุมสอบ ลงลายมือชื่อด้วยปากกา',
            'ใช้ดินสอดำ 2B เท่านั้น ระบายวงกลมทุกวงที่ต้องการให้ดำเต็มวง',
            'ถ้าต้องการแก้ไข ให้ใช้ยางลบลบให้สะอาดก่อน จึงระบายวงใหม่',
            'ห้ามขีดเขียนสิ่งอื่นใดนอกเหนือจากที่ระบุไว้',
            'แบบทดสอบมีหลายชุด ให้ใช้ดินสอดำ 2B ระบายรหัสชุดข้อสอบให้ตรงกับที่ได้รับ',
        ];
        foreach ($bullets as $bi => $bTxt) {
            $by = 356 + ($bi * 18);
            $svg[] = '<circle cx="66" cy="' . ($by - 3.5) . '" r="2.5" fill="' . $themeColor . '"/>';
            $svg[] = '<text x="74" y="' . $by . '" font-family="Tahoma, sans-serif" font-size="11" fill="' . $themeColor . '">' . $esc($bTxt) . '</text>';
        }

        // Top Right (3.5* = 246px): ตัวอย่าง + 4 visual rows
        $svg[] = '<text x="635" y="338" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="13" font-weight="700" text-decoration="underline" fill="' . $themeColor . '">ตัวอย่าง</text>';
        $exRows = [
            ['styles' => ['empty', 'empty', 'full',  'empty'], 'label' => 'ถูกวิธี'],
            ['styles' => ['empty', 'empty', 'half',  'empty'], 'label' => 'ผิดวิธี'],
            ['styles' => ['cross', 'empty', 'full',  'empty'], 'label' => 'ผิดวิธี'],
            ['styles' => ['empty', 'empty', 'check', 'empty'], 'label' => 'ผิดวิธี'],
        ];
        foreach ($exRows as $ei => $ex) {
            $ey = 356 + ($ei * 21);
            for ($c = 0; $c < 4; $c++) {
                $svg[] = self::renderExampleBubble(554 + ($c * 22), $ey, (string)($c + 1), $ex['styles'][$c], $themeColor);
            }
            $svg[] = '<text x="642" y="' . ($ey + 3.5) . '" font-family="Tahoma, sans-serif" font-size="11" fill="' . $themeColor . '">←  ' . $esc($ex['label']) . '</text>';
        }

        // Bottom Strip (y=440..462): รหัสชุดข้อสอบ 1..6
        // Exact Desktop OpenCV scanner coordinates: setStartX = 55 + 704*0.328 (285.91), setGap = 704*0.104 (73.22), cy = 450.5
        $setCy = 450.5;
        $svg[] = '<text x="234" y="' . round($setCy + 4.0, 2) . '" text-anchor="end" font-family="Tahoma, sans-serif" font-size="12" font-weight="700" fill="' . $themeColor . '">รหัสชุดข้อสอบ :</text>';
        for ($s = 0; $s < 6; $s++) {
            $scx = $boxX + $boxW * (0.328 + ($s * 0.104));
            $svg[] = '<text x="' . round($scx - 11.5, 2) . '" y="' . round($setCy + 3.8, 2) . '" text-anchor="end" font-family="Tahoma, sans-serif" font-size="11" font-weight="700" fill="' . $themeColor . '">ชุดที่ ' . ($s + 1) . '</text>';
            $svg[] = self::renderBubble($scx, $setCy, (string)($s + 1), $themeColor, false);
        }

        // =====================================================================
        // 5. BOX 3: QUESTION SECTION (x=55, y=479, w=704, h=524)
        //    Exact Desktop geometry: 25 items/col, 1..4 cols, choices 1 2 3 4
        // =====================================================================
        $qBoxY      = 479.0;
        $qBoxH      = 524.0; // 2px top + 20px title + 25*20px rows + 2px bottom
        $itemsPerCol = 25;
        $totalCols  = max(1, (int)ceil($totalQ / $itemsPerCol));
        $colW       = 680.0 / $totalCols;

        $svg[] = '<rect x="55" y="479" width="704" height="524" fill="#FFFFFF" stroke="' . $themeColor . '" stroke-width="2"/>';
        $svg[] = '<text x="67" y="496" font-family="Tahoma, sans-serif" font-size="13" font-weight="700" fill="#000000">ส่วนที่ 1: แบบปรนัย (ระบาย 1 คำตอบ ที่ถูกต้องที่สุด)</text>';

        for ($q = 1; $q <= $totalQ; $q++) {
            $col      = (int)floor(($q - 1) / $itemsPerCol);
            $row      = ($q - 1) % $itemsPerCol;
            $cy       = $qBoxY + 22.0 + ($row * 20.0) + 10.0; // 511, 531, ..., 991
            $colBaseX = $boxX + 12.0 + ($col * $colW) + 5.0;  // 72 + col*colW

            $svg[] = '<text x="' . round($colBaseX + 26.0, 2) . '" y="' . round($cy + 4.0, 2) . '" text-anchor="end" font-family="Tahoma, sans-serif" font-size="12" font-weight="700" fill="#000000">' . $q . '.</text>';
            for ($c = 0; $c < 4; $c++) {
                $cx    = $colBaseX + 31.0 + 14.0 + ($c * 28.0);
                $svg[] = self::renderBubble($cx, $cy, (string)($c + 1), $themeColor, false);
            }
        }

        // =====================================================================
        // 6. FOOTER SECTION (x=55..759, y=1016..1103)
        // =====================================================================
        if ($isBlankTemplate) {
            $svg[] = '<text x="407" y="1032" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="15.5" font-weight="700" fill="#808080">*** (กระดาษคำตอบ Template เปล่า) ***</text>';
        } elseif ($spareIndex > 0) {
            $svg[] = '<text x="407" y="1032" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="15.5" font-weight="700" fill="#DC2626">*** (กระดาษคำตอบสำรอง แผ่นที่ ' . sprintf('%02d', $spareIndex) . ') ***</text>';
        }

        // Code 39 Barcode on right (auto-scaled if very long so it stays inside x=510..759)
        $bcFrag  = StBarcode::buildSvgFragment($barcodeData, 26.0, 0.9, 2.0, 8.5, '#000000');
        $bcMaxW  = 248.0;
        $bcScale = ($bcFrag['width'] > $bcMaxW) ? ($bcMaxW / $bcFrag['width']) : 1.0;
        $bcDrawW = $bcFrag['width'] * $bcScale;
        $bcX     = round(759.0 - $bcDrawW, 2);
        $bcY     = 1054.0;

        // Left theme notice box
        $svg[] = '<rect x="55" y="1054" width="186" height="24" fill="' . $themeColor . '"/>';
        $svg[] = '<text x="148" y="1070" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="11" font-weight="700" fill="#FFFFFF">เครื่องจะตรวจข้อมูลตามที่ท่านระบาย</text>';

        // 16 hollow circles next to notice box
        $circleLimitX = $bcX - 16.0;
        for ($k = 0; $k < 16; $k++) {
            $ccx = 254.0 + ($k * 15.0);
            if ($ccx + 6.0 > $circleLimitX) {
                break;
            }
            $svg[] = '<circle cx="' . $ccx . '" cy="1066" r="5.5" fill="none" stroke="' . $themeColor . '" stroke-width="1"/>';
        }

        // Barcode group
        $svg[] = '<g transform="translate(' . $bcX . ',' . $bcY . ') scale(' . round($bcScale, 4) . ')">' . $bcFrag['svg'] . '</g>';

        // Bottom metadata line (left of barcode)
        $metaRightX = round($bcX - 12.0, 2);
        $svg[] = '<text x="55" y="1096" font-family="Tahoma, sans-serif" font-size="11" font-weight="700" fill="#6B7280">โรงเรียน: ' . $esc($schoolName) . '</text>';
        $svg[] = '<text x="' . $metaRightX . '" y="1096" text-anchor="end" font-family="Tahoma, sans-serif" font-size="11" fill="#6B7280">วิชา: ' . $esc($subjectName) . ' | ครูผู้สอน: ' . $esc($teacherName) . '</text>';

        $svg[] = '</svg>';

        return implode("\n", $svg);
    }
}
