<?php
/**
 * StudentTest Web Portal - Precision Vector SVG OMR Answer Sheet Generator
 * Exact shared geometry contract with assets/js/omr_engine.js:
 *   - 4 solid black corner fiducials centered at (0,0), (1000,0), (1000,1400), (0,1400)
 *   - Supports 60-question (3x20) and 100-question (4x25) layouts identically on Full A4 & Half A4!
 */

declare(strict_types=1);

class StOmrSheet
{
    public static function themeColors(string $theme): array
    {
        switch ($theme) {
            case 'green':
                return ['primary' => '#14532D', 'soft' => '#ECFDF5', 'border' => '#166534'];
            case 'crimson':
                return ['primary' => '#7F1D1D', 'soft' => '#FEF2F2', 'border' => '#991B1B'];
            case 'bw':
                return ['primary' => '#111827', 'soft' => '#F3F4F6', 'border' => '#1F2937'];
            default:
                return ['primary' => '#1B3B6F', 'soft' => '#EEF4FC', 'border' => '#24569A'];
        }
    }

    /**
     * Render one complete OMR sheet as crisp scalable Vector SVG
     */
    public static function renderSvg(array $opts): string
    {
        $schoolName  = (string)($opts['school_name'] ?? 'โรงเรียน');
        $projectLine = (string)($opts['project_line'] ?? '');
        $subjectCode = (string)($opts['subject_code'] ?? '');
        $subjectName = (string)($opts['subject_name'] ?? '');
        $studentId   = trim((string)($opts['student_id'] ?? ''));
        $studentName = trim((string)($opts['student_name'] ?? ''));
        $classRoom   = trim((string)($opts['class_room'] ?? ''));
        $seatNo      = trim((string)($opts['seat_no'] ?? ''));
        $prefillId   = !empty($opts['prefill_id']);
        $layoutMode  = ((int)($opts['layout_mode'] ?? 60) === 100) ? 100 : 60;
        $totalQ      = max(1, min($layoutMode, (int)($opts['total_questions'] ?? $layoutMode)));
        $theme       = self::themeColors((string)($opts['theme'] ?? 'navy'));

        $pCol = $theme['primary'];
        $sCol = $theme['soft'];
        $bCol = $theme['border'];

        // Extract 5 digits for Student ID grid
        $idDigits = ['', '', '', '', ''];
        if ($studentId !== '') {
            $digitsOnly = preg_replace('/\D+/', '', $studentId);
            if ($digitsOnly !== '') {
                $padded = str_pad(substr($digitsOnly, -5), 5, '0', STR_PAD_LEFT);
                for ($i = 0; $i < 5; $i++) {
                    $idDigits[$i] = $padded[$i];
                }
            }
        }

        $esc = function (string $t): string {
            return htmlspecialchars($t, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };

        $svg = [];
        $svg[] = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-55 -55 1110 1510" width="100%" height="100%" style="display:block; background:#FFFFFF;">';
        $svg[] = '<rect x="-55" y="-55" width="1110" height="1510" fill="#FFFFFF"/>';

        // 1. FOUR SOLID BLACK CORNER REGISTRATION FIDUCIALS (38x38, exact centers at 0/1000 x 0/1400)
        $svg[] = '<rect x="-19" y="-19" width="38" height="38" fill="#000000"/>';
        $svg[] = '<rect x="981" y="-19" width="38" height="38" fill="#000000"/>';
        $svg[] = '<rect x="981" y="1381" width="38" height="38" fill="#000000"/>';
        $svg[] = '<rect x="-19" y="1381" width="38" height="38" fill="#000000"/>';

        // Subtle outer visual border keeping >=35u quiet zone away from 4 corner squares
        $svg[] = '<rect x="44" y="8" width="912" height="162" rx="8" fill="' . $sCol . '" stroke="' . $bCol . '" stroke-width="2"/>';

        // 2. HEADER INFO
        $svg[] = '<text x="64" y="42" font-family="Tahoma, sans-serif" font-size="23" font-weight="700" fill="' . $pCol . '">' . $esc($schoolName) . '</text>';
        $svg[] = '<text x="64" y="70" font-family="Tahoma, sans-serif" font-size="16" font-weight="700" fill="#1E293B">กระดาษคำตอบอัตโนมัติ (OMR) · ' . $esc($projectLine) . '</text>';
        $svg[] = '<text x="64" y="98" font-family="Tahoma, sans-serif" font-size="16" fill="#1E293B">วิชา: <tspan font-weight="700">' . $esc($subjectCode . ' ' . $subjectName) . '</tspan></text>';
        $svg[] = '<text x="64" y="126" font-family="Tahoma, sans-serif" font-size="16" fill="#1E293B">ชื่อ-สกุล: <tspan font-weight="700">' . $esc($studentName !== '' ? $studentName : '................................................................') . '</tspan></text>';
        $svg[] = '<text x="64" y="154" font-family="Tahoma, sans-serif" font-size="15.5" fill="#1E293B">รหัสนักเรียน: <tspan font-weight="700">' . $esc($studentId !== '' ? $studentId : '....................') . '</tspan>   ชั้น/ห้อง: <tspan font-weight="700">' . $esc($classRoom !== '' ? $classRoom : '..........') . '</tspan>   เลขที่: <tspan font-weight="700">' . $esc($seatNo !== '' ? $seatNo : '......') . '</tspan></text>';

        // Top-right badge & layout tag
        $svg[] = '<rect x="768" y="24" width="170" height="44" rx="6" fill="' . $pCol . '"/>';
        $svg[] = '<text x="853" y="52" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="18" font-weight="700" fill="#FFFFFF">OMR ' . $layoutMode . ' ข้อ</text>';
        $svg[] = '<text x="853" y="92" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="14" font-weight="700" fill="' . $pCol . '">รหัสวิชา ' . $esc($subjectCode) . '</text>';
        $svg[] = '<text x="853" y="116" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="13" fill="#475569">เต็ม ' . $totalQ . ' ข้อ</text>';
        if ($studentId !== '') {
            $svg[] = '<text x="853" y="148" text-anchor="middle" font-family="Consolas, monospace" font-size="15" font-weight="700" fill="#111827">ID: ' . $esc($studentId) . '</text>';
        }

        // 3. LEFT CONTROL BOX: 5-DIGIT STUDENT ID (x=44..382, y=190..566)
        $svg[] = '<rect x="44" y="190" width="338" height="376" rx="8" fill="#FFFFFF" stroke="' . $bCol . '" stroke-width="2"/>';
        $svg[] = '<rect x="44" y="190" width="338" height="36" rx="6" fill="' . $pCol . '"/>';
        $svg[] = '<text x="213" y="214" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="16" font-weight="700" fill="#FFFFFF">รหัสนักเรียน (5 หลัก)</text>';

        // Digit write-in boxes at top of ID grid
        for ($d = 0; $d < 5; $d++) {
            $cx = 100 + $d * 58;
            $svg[] = '<rect x="' . ($cx - 21) . '" y="234" width="42" height="30" rx="3" fill="' . $sCol . '" stroke="' . $bCol . '" stroke-width="1.5"/>';
            if ($idDigits[$d] !== '') {
                $svg[] = '<text x="' . $cx . '" y="255" text-anchor="middle" font-family="Consolas, monospace" font-size="19" font-weight="700" fill="#111827">' . $esc($idDigits[$d]) . '</text>';
            }
        }

        // 5x10 ID bubbles: cx = 100 + d*58, cy = 285 + v*28, r = 10.5
        for ($v = 0; $v <= 9; $v++) {
            $cy = 285 + $v * 28;
            $svg[] = '<text x="64" y="' . ($cy + 5) . '" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="13.5" font-weight="700" fill="#475569">' . $v . '</text>';
            for ($d = 0; $d < 5; $d++) {
                $cx = 100 + $d * 58;
                $filled = ($prefillId && $idDigits[$d] !== '' && (int)$idDigits[$d] === $v);
                if ($filled) {
                    $svg[] = '<circle cx="' . $cx . '" cy="' . $cy . '" r="10.5" fill="#000000" stroke="#000000" stroke-width="1.5"/>';
                } else {
                    $svg[] = '<circle cx="' . $cx . '" cy="' . $cy . '" r="10.5" fill="#FFFFFF" stroke="' . $bCol . '" stroke-width="1.8"/>';
                    $svg[] = '<text x="' . $cx . '" y="' . ($cy + 4.5) . '" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="11.5" fill="' . $bCol . '">' . $v . '</text>';
                }
            }
        }

        // 4. RIGHT CONTROL BOX: TEST SET 1-6 + ABSENT/VOID + INSTRUCTIONS (x=404..956)
        // Test Set Box (y=190..314)
        $svg[] = '<rect x="404" y="190" width="552" height="124" rx="8" fill="#FFFFFF" stroke="' . $bCol . '" stroke-width="2"/>';
        $svg[] = '<rect x="404" y="190" width="552" height="36" rx="6" fill="' . $pCol . '"/>';
        $svg[] = '<text x="680" y="214" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="16" font-weight="700" fill="#FFFFFF">ชุดข้อสอบ (ฝนให้ตรงกับหน้าปกข้อสอบ)</text>';

        for ($set = 1; $set <= 6; $set++) {
            $cx = 470 + ($set - 1) * 78;
            $cy = 278;
            $svg[] = '<text x="' . $cx . '" y="253" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="14" font-weight="700" fill="#1E293B">ชุด ' . $set . '</text>';
            $svg[] = '<circle cx="' . $cx . '" cy="' . $cy . '" r="12" fill="#FFFFFF" stroke="' . $bCol . '" stroke-width="2"/>';
            $svg[] = '<text x="' . $cx . '" y="' . ($cy + 5) . '" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="13" font-weight="700" fill="' . $bCol . '">' . $set . '</text>';
        }

        // Special Status Box (y=330..418)
        $svg[] = '<rect x="404" y="330" width="552" height="88" rx="8" fill="#FFFFFF" stroke="' . $bCol . '" stroke-width="2"/>';
        $svg[] = '<text x="424" y="355" font-family="Tahoma, sans-serif" font-size="14.5" font-weight="700" fill="' . $pCol . '">สำหรับกรรมการคุมสอบ (เฉพาะกรณีพิเศษ)</text>';

        // ABSENT at (480, 386) and VOID at (720, 386)
        $svg[] = '<circle cx="480" cy="386" r="12" fill="#FFFFFF" stroke="' . $bCol . '" stroke-width="2"/>';
        $svg[] = '<text x="504" y="391" font-family="Tahoma, sans-serif" font-size="15" font-weight="700" fill="#1E293B">ขาดสอบ (Absent)</text>';
        $svg[] = '<circle cx="720" cy="386" r="12" fill="#FFFFFF" stroke="' . $bCol . '" stroke-width="2"/>';
        $svg[] = '<text x="744" y="391" font-family="Tahoma, sans-serif" font-size="15" font-weight="700" fill="#1E293B">ยกเลิกกระดาษ / ทุจริต</text>';

        // Instructions & Student Signature (y=432..566)
        $svg[] = '<rect x="404" y="432" width="552" height="134" rx="8" fill="' . $sCol . '" stroke="' . $bCol . '" stroke-width="1.5"/>';
        $svg[] = '<text x="424" y="458" font-family="Tahoma, sans-serif" font-size="15" font-weight="700" fill="' . $pCol . '">คำแนะนำการฝนกระดาษคำตอบ</text>';
        $svg[] = '<circle cx="442" cy="485" r="10" fill="#000000"/>';
        $svg[] = '<text x="462" y="490" font-family="Tahoma, sans-serif" font-size="14" fill="#1E293B">ใช้ดินสอ 2B ฝนให้ดำเข้มเต็มวง (ห้ามกากบาทหรือขีดทับบางส่วน)</text>';
        $svg[] = '<text x="424" y="516" font-family="Tahoma, sans-serif" font-size="13.5" fill="#475569">ห้ามพับ ยับ หรือขีดเขียนทับสี่เหลี่ยมสีดำทั้ง 4 มุมกระดาษ</text>';
        $svg[] = '<text x="424" y="549" font-family="Tahoma, sans-serif" font-size="14.5" fill="#1E293B">ลงชื่อผู้เข้าสอบ ..................................................................................</text>';

        // 5. ANSWER GRID (y=586..1358)
        $svg[] = '<rect x="44" y="586" width="912" height="772" rx="8" fill="#FFFFFF" stroke="' . $bCol . '" stroke-width="2"/>';
        $svg[] = '<rect x="44" y="586" width="912" height="36" rx="6" fill="' . $pCol . '"/>';
        $svg[] = '<text x="500" y="610" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="16.5" font-weight="700" fill="#FFFFFF">ส่วนที่ 2 : กระดาษคำตอบปรนัย (ข้อ 1 – ' . $totalQ . ')</text>';

        $choicesThai = ['ก', 'ข', 'ค', 'ง'];

        if ($layoutMode === 60) {
            // 3 columns x 20 rows
            $blockBaseX = [120, 425, 730];
            $chStep = 50;
            $rowStartY = 656;
            $rowStepY = 35;
            $r = 12;

            for ($col = 0; $col < 3; $col++) {
                $bx = $blockBaseX[$col];
                if ($col > 0) {
                    $divX = $bx - 70;
                    $svg[] = '<line x1="' . $divX . '" y1="628" x2="' . $divX . '" y2="1348" stroke="#CBD5E1" stroke-width="1.5"/>';
                }
                // Choice header labels
                for ($c = 0; $c < 4; $c++) {
                    $svg[] = '<text x="' . ($bx + $c * $chStep) . '" y="638" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="13.5" font-weight="700" fill="' . $pCol . '">' . $choicesThai[$c] . '</text>';
                }
                for ($row = 0; $row < 20; $row++) {
                    $qNum = $col * 20 + $row + 1;
                    $cy = $rowStartY + $row * $rowStepY;
                    if (($row % 2) === 1) {
                        $svg[] = '<rect x="' . ($bx - 60) . '" y="' . ($cy - 16) . '" width="246" height="32" rx="4" fill="' . $sCol . '" opacity="0.55"/>';
                    }
                    $dimOpacity = ($qNum > $totalQ) ? ' opacity="0.22"' : '';
                    $svg[] = '<g' . $dimOpacity . '>';
                    $svg[] = '<text x="' . ($bx - 36) . '" y="' . ($cy + 5) . '" text-anchor="end" font-family="Tahoma, sans-serif" font-size="14.5" font-weight="700" fill="#1E293B">' . $qNum . '.</text>';
                    for ($c = 0; $c < 4; $c++) {
                        $cx = $bx + $c * $chStep;
                        $svg[] = '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="#FFFFFF" stroke="' . $bCol . '" stroke-width="1.8"/>';
                        $svg[] = '<text x="' . $cx . '" y="' . ($cy + 4.5) . '" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="12" fill="' . $bCol . '">' . $choicesThai[$c] . '</text>';
                    }
                    $svg[] = '</g>';
                }
            }
        } else {
            // 100-question layout: 4 columns x 25 rows
            $blockBaseX = [98, 326, 554, 782];
            $chStep = 39;
            $rowStartY = 648;
            $rowStepY = 28.6;
            $r = 9.8;

            for ($col = 0; $col < 4; $col++) {
                $bx = $blockBaseX[$col];
                if ($col > 0) {
                    $divX = $bx - 52;
                    $svg[] = '<line x1="' . $divX . '" y1="626" x2="' . $divX . '" y2="1348" stroke="#CBD5E1" stroke-width="1.2"/>';
                }
                for ($c = 0; $c < 4; $c++) {
                    $svg[] = '<text x="' . ($bx + $c * $chStep) . '" y="636" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="12" font-weight="700" fill="' . $pCol . '">' . $choicesThai[$c] . '</text>';
                }
                for ($row = 0; $row < 25; $row++) {
                    $qNum = $col * 25 + $row + 1;
                    $cy = round($rowStartY + $row * $rowStepY, 1);
                    if (($row % 2) === 1) {
                        $svg[] = '<rect x="' . ($bx - 46) . '" y="' . round($cy - 13, 1) . '" width="192" height="26" rx="3" fill="' . $sCol . '" opacity="0.55"/>';
                    }
                    $dimOpacity = ($qNum > $totalQ) ? ' opacity="0.22"' : '';
                    $svg[] = '<g' . $dimOpacity . '>';
                    $svg[] = '<text x="' . ($bx - 24) . '" y="' . round($cy + 4.5, 1) . '" text-anchor="end" font-family="Tahoma, sans-serif" font-size="12.5" font-weight="700" fill="#1E293B">' . $qNum . '.</text>';
                    for ($c = 0; $c < 4; $c++) {
                        $cx = $bx + $c * $chStep;
                        $svg[] = '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="#FFFFFF" stroke="' . $bCol . '" stroke-width="1.6"/>';
                        $svg[] = '<text x="' . $cx . '" y="' . round($cy + 4, 1) . '" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="10.5" fill="' . $bCol . '">' . $choicesThai[$c] . '</text>';
                    }
                    $svg[] = '</g>';
                }
            }
        }

        // Bottom caption clear of corner fiducials
        $svg[] = '<text x="500" y="1392" text-anchor="middle" font-family="Tahoma, sans-serif" font-size="12" fill="#64748B">StudentTest OMR System · Standard Precision Sheet (' . $layoutMode . 'Q)</text>';
        $svg[] = '</svg>';

        return implode("\n", $svg);
    }
}

