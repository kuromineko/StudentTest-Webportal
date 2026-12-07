<?php
/**
 * StudentTest Web Portal - Zero-Dependency Pure-PHP QR Code Model 2 SVG Generator
 * ISO/IEC 18004 Compliant (Byte Mode, Error Correction Level M, Versions 1-12, up to 287 UTF-8 bytes)
 * Compatible with PHP 7.4 - 8.5 (No GD, no Composer, no external API calls)
 */

declare(strict_types=1);

class StQrCode
{
    /**
     * Version 1..12 specs for ECC Level M:
     * [totalCodewords, ecPerBlock, g1Blocks, g1DataCw, g2Blocks, g2DataCw]
     */
    private static $specsM = [
        1  => [26,  10, 1, 16, 0, 0],
        2  => [44,  16, 1, 28, 0, 0],
        3  => [70,  26, 1, 44, 0, 0],
        4  => [100, 18, 2, 32, 0, 0],
        5  => [134, 24, 2, 43, 0, 0],
        6  => [172, 16, 4, 27, 0, 0],
        7  => [196, 18, 4, 31, 0, 0],
        8  => [242, 22, 2, 38, 2, 39],
        9  => [292, 22, 3, 36, 2, 37],
        10 => [346, 26, 4, 43, 1, 44],
        11 => [404, 30, 1, 50, 4, 51],
        12 => [466, 22, 6, 36, 2, 37],
    ];

    private static $alignCenters = [
        1  => [],
        2  => [6, 18],
        3  => [6, 22],
        4  => [6, 26],
        5  => [6, 30],
        6  => [6, 34],
        7  => [6, 22, 38],
        8  => [6, 24, 42],
        9  => [6, 26, 46],
        10 => [6, 28, 50],
        11 => [6, 30, 54],
        12 => [6, 32, 58],
    ];

    /**
     * Render text/URL as crisp inline vector SVG QR Code
     */
    public static function renderSvg(string $text, int $pxSize = 120, string $fg = '#111827', string $bg = '#FFFFFF'): string
    {
        $matrix = self::encodeMatrix($text);
        $n = count($matrix);
        $quiet = 4;
        $dim = $n + $quiet * 2;

        $paths = [];
        for ($y = 0; $y < $n; $y++) {
            $x = 0;
            while ($x < $n) {
                if ($matrix[$y][$x] === 1) {
                    $start = $x;
                    while ($x < $n && $matrix[$y][$x] === 1) {
                        $x++;
                    }
                    $len = $x - $start;
                    $px = $start + $quiet;
                    $py = $y + $quiet;
                    $paths[] = "M{$px},{$py}h{$len}v1h-{$len}z";
                } else {
                    $x++;
                }
            }
        }

        $d = implode('', $paths);
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $pxSize . '" height="' . $pxSize
             . '" viewBox="0 0 ' . $dim . ' ' . $dim . '" shape-rendering="crispEdges" role="img" aria-label="QR Code">'
             . '<rect width="' . $dim . '" height="' . $dim . '" fill="' . htmlspecialchars($bg, ENT_QUOTES, 'UTF-8') . '"/>'
             . '<path d="' . $d . '" fill="' . htmlspecialchars($fg, ENT_QUOTES, 'UTF-8') . '"/>'
             . '</svg>';
    }

    /**
     * Encode UTF-8 string into NxN binary QR matrix (0 = light, 1 = dark)
     */
    public static function encodeMatrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text));
        $byteLen = count($bytes);

        // Pick smallest version 1..12 that fits Byte Mode payload at ECC Level M
        $version = 0;
        foreach (self::$specsM as $v => $sp) {
            $totalDataCw = $sp[2] * $sp[3] + $sp[4] * $sp[5];
            $countBits = ($v <= 9) ? 8 : 16;
            $requiredBits = 4 + $countBits + ($byteLen * 8);
            if ($requiredBits <= $totalDataCw * 8) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            // Trim extremely long input gracefully to fit version 12 max byte capacity
            $version = 12;
            $sp = self::$specsM[12];
            $maxBytes = (int)floor((($sp[2] * $sp[3] + $sp[4] * $sp[5]) * 8 - 20) / 8);
            $bytes = array_slice($bytes, 0, $maxBytes);
            $byteLen = count($bytes);
        }

        $spec = self::$specsM[$version];
        $ecPerBlock = $spec[1];
        $g1Blocks   = $spec[2];
        $g1DataCw   = $spec[3];
        $g2Blocks   = $spec[4];
        $g2DataCw   = $spec[5];
        $totalDataCw = $g1Blocks * $g1DataCw + $g2Blocks * $g2DataCw;

        // 1. Build data bitstream (Byte Mode = 0100)
        $bits = [];
        self::appendBits($bits, 0x4, 4);
        self::appendBits($bits, $byteLen, ($version <= 9) ? 8 : 16);
        foreach ($bytes as $b) {
            self::appendBits($bits, $b, 8);
        }

        $maxBits = $totalDataCw * 8;
        $termLen = min(4, $maxBits - count($bits));
        for ($i = 0; $i < $termLen; $i++) {
            $bits[] = 0;
        }
        while ((count($bits) % 8) !== 0) {
            $bits[] = 0;
        }

        $dataCw = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $dataCw[] = $val;
        }
        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($dataCw) < $totalDataCw) {
            $dataCw[] = $padBytes[$padIdx];
            $padIdx = 1 - $padIdx;
        }

        // 2. Split into RS blocks & compute Reed-Solomon EC codewords
        $dataBlocks = [];
        $ecBlocks   = [];
        $genPoly    = self::rsGeneratorPoly($ecPerBlock);
        $offset     = 0;

        for ($b = 0; $b < $g1Blocks; $b++) {
            $blk = array_slice($dataCw, $offset, $g1DataCw);
            $offset += $g1DataCw;
            $dataBlocks[] = $blk;
            $ecBlocks[]   = self::rsRemainder($blk, $genPoly);
        }
        for ($b = 0; $b < $g2Blocks; $b++) {
            $blk = array_slice($dataCw, $offset, $g2DataCw);
            $offset += $g2DataCw;
            $dataBlocks[] = $blk;
            $ecBlocks[]   = self::rsRemainder($blk, $genPoly);
        }

        // 3. Interleave data blocks then EC blocks
        $finalCw = [];
        $maxDataLen = max($g1DataCw, $g2DataCw);
        $numBlocks = count($dataBlocks);
        for ($i = 0; $i < $maxDataLen; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                if ($i < count($dataBlocks[$b])) {
                    $finalCw[] = $dataBlocks[$b][$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $finalCw[] = $ecBlocks[$b][$i];
            }
        }

        // Convert final codewords to bit array
        $codeBits = [];
        foreach ($finalCw as $cw) {
            self::appendBits($codeBits, $cw, 8);
        }

        // 4. Initialize matrix and place function patterns
        $size = 17 + 4 * $version;
        $modules = array_fill(0, $size, array_fill(0, $size, 0));
        $isFunc  = array_fill(0, $size, array_fill(0, $size, false));

        // Finder patterns + separators
        self::drawFinder($modules, $isFunc, 0, 0, $size);
        self::drawFinder($modules, $isFunc, $size - 7, 0, $size);
        self::drawFinder($modules, $isFunc, 0, $size - 7, $size);

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2 === 0) ? 1 : 0;
            if (!$isFunc[6][$i]) {
                $modules[6][$i] = $dark;
                $isFunc[6][$i]  = true;
            }
            if (!$isFunc[$i][6]) {
                $modules[$i][6] = $dark;
                $isFunc[$i][6]  = true;
            }
        }

        // Alignment patterns
        $centers = self::$alignCenters[$version];
        $cCount = count($centers);
        for ($i = 0; $i < $cCount; $i++) {
            for ($j = 0; $j < $cCount; $j++) {
                // Skip the 3 corners overlapping finder patterns
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $cCount - 1) || ($i === $cCount - 1 && $j === 0)) {
                    continue;
                }
                self::drawAlignment($modules, $isFunc, $centers[$i], $centers[$j]);
            }
        }

        // Reserve format info cells & dark module
        self::reserveFormatInfo($modules, $isFunc, $size);
        $modules[4 * $version + 9][8] = 1;
        $isFunc[4 * $version + 9][8]  = true;

        // Draw version info for version >= 7
        if ($version >= 7) {
            self::drawVersionInfo($modules, $isFunc, $version, $size);
        }

        // 5. Place data bits in upward/downward zigzag columns
        $bitIdx = 0;
        $totalBits = count($codeBits);
        $upward = true;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5; // Skip vertical timing column
            }
            for ($vert = 0; $vert < $size; $vert++) {
                $y = $upward ? ($size - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    if (!$isFunc[$y][$x]) {
                        $modules[$y][$x] = ($bitIdx < $totalBits) ? $codeBits[$bitIdx] : 0;
                        $bitIdx++;
                    }
                }
            }
            $upward = !$upward;
        }

        // 6. Evaluate all 8 masks and choose the lowest-penalty pattern
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        $bestMatrix = $modules;

        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $modules;
            for ($y = 0; $y < $size; $y++) {
                for ($x = 0; $x < $size; $x++) {
                    if (!$isFunc[$y][$x] && self::maskCondition($mask, $y, $x)) {
                        $cand[$y][$x] ^= 1;
                    }
                }
            }
            self::writeFormatInfo($cand, $size, $mask);
            $penalty = self::computePenalty($cand, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
                $bestMatrix = $cand;
            }
        }

        return $bestMatrix;
    }

    private static function appendBits(array &$bits, int $val, int $len): void
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }

    private static function gfMul(int $a, int $b): int
    {
        $res = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $res ^= $a;
            }
            $hi = ($a & 0x80) !== 0;
            $a = ($a << 1) & 0xFF;
            if ($hi) {
                $a ^= 0x1D; // Primitive polynomial 0x11D
            }
            $b >>= 1;
        }
        return $res;
    }

    private static function rsGeneratorPoly(int $degree): array
    {
        $poly = [1];
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            for ($j = 0; $j < count($poly); $j++) {
                $next[$j]     ^= $poly[$j];
                $next[$j + 1] ^= self::gfMul($poly[$j], $root);
            }
            $poly = $next;
            $root = self::gfMul($root, 2);
        }
        return $poly;
    }

    private static function rsRemainder(array $data, array $genPoly): array
    {
        $ecLen = count($genPoly) - 1;
        $rem = array_fill(0, $ecLen, 0);
        foreach ($data as $b) {
            $factor = $b ^ $rem[0];
            array_shift($rem);
            $rem[] = 0;
            if ($factor !== 0) {
                for ($i = 0; $i < $ecLen; $i++) {
                    $rem[$i] ^= self::gfMul($genPoly[$i + 1], $factor);
                }
            }
        }
        return $rem;
    }

    private static function drawFinder(array &$modules, array &$isFunc, int $x0, int $y0, int $size): void
    {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $x0 + $dx;
                $y = $y0 + $dy;
                if ($x < 0 || $x >= $size || $y < 0 || $y >= $size) {
                    continue;
                }
                $isDark = ($dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6)
                    && ($dx === 0 || $dx === 6 || $dy === 0 || $dy === 6 || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4));
                $modules[$y][$x] = $isDark ? 1 : 0;
                $isFunc[$y][$x]  = true;
            }
        }
    }

    private static function drawAlignment(array &$modules, array &$isFunc, int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $dist = max(abs($dx), abs($dy));
                $modules[$cy + $dy][$cx + $dx] = ($dist === 0 || $dist === 2) ? 1 : 0;
                $isFunc[$cy + $dy][$cx + $dx]  = true;
            }
        }
    }

    private static function reserveFormatInfo(array &$modules, array &$isFunc, int $size): void
    {
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $isFunc[8][$i] = true;
                $isFunc[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $isFunc[8][$size - 1 - $i] = true;
        }
        for ($i = 0; $i < 7; $i++) {
            $isFunc[$size - 1 - $i][8] = true;
        }
    }

    private static function writeFormatInfo(array &$modules, int $size, int $mask): void
    {
        // ECC Level M format indicator bits = 00
        $data = (0 << 3) | ($mask & 7);
        $rem = $data << 10;
        for ($i = 4; $i >= 0; $i--) {
            if (($rem & (1 << ($i + 10))) !== 0) {
                $rem ^= (0x537 << $i);
            }
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // First copy around top-left finder
        for ($i = 0; $i <= 5; $i++) {
            $modules[8][$i] = ($bits >> (14 - $i)) & 1;
        }
        $modules[8][7] = ($bits >> 8) & 1;
        $modules[8][8] = ($bits >> 7) & 1;
        $modules[7][8] = ($bits >> 6) & 1;
        for ($i = 0; $i <= 5; $i++) {
            $modules[5 - $i][8] = ($bits >> (5 - $i)) & 1;
        }

        // Second copy along bottom-left and top-right
        for ($i = 0; $i <= 6; $i++) {
            $modules[$size - 1 - $i][8] = ($bits >> (14 - $i)) & 1;
        }
        for ($i = 0; $i <= 7; $i++) {
            $modules[8][$size - 8 + $i] = ($bits >> (7 - $i)) & 1;
        }
    }

    private static function drawVersionInfo(array &$modules, array &$isFunc, int $version, int $size): void
    {
        $rem = $version << 12;
        for ($i = 5; $i >= 0; $i--) {
            if (($rem & (1 << ($i + 12))) !== 0) {
                $rem ^= (0x1F25 << $i);
            }
        }
        $bits = ($version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $bit = ($bits >> $i) & 1;
            $a = (int)floor($i / 3);
            $b = $size - 11 + ($i % 3);
            $modules[$a][$b] = $bit;
            $isFunc[$a][$b]  = true;
            $modules[$b][$a] = $bit;
            $isFunc[$b][$a]  = true;
        }
    }

    private static function maskCondition(int $mask, int $y, int $x): bool
    {
        switch ($mask) {
            case 0: return (($y + $x) % 2) === 0;
            case 1: return ($y % 2) === 0;
            case 2: return ($x % 3) === 0;
            case 3: return (($y + $x) % 3) === 0;
            case 4: return (((int)floor($y / 2) + (int)floor($x / 3)) % 2) === 0;
            case 5: return ((($y * $x) % 2) + (($y * $x) % 3)) === 0;
            case 6: return (((($y * $x) % 2) + (($y * $x) % 3)) % 2) === 0;
            case 7: return (((($y + $x) % 2) + (($y * $x) % 3)) % 2) === 0;
        }
        return false;
    }

    private static function computePenalty(array $m, int $n): int
    {
        $penalty = 0;

        // Rule 1: Adjacent runs of 5+ same-color modules (rows & cols)
        for ($y = 0; $y < $n; $y++) {
            $runColor = $m[$y][0];
            $runLen = 1;
            for ($x = 1; $x < $n; $x++) {
                if ($m[$y][$x] === $runColor) {
                    $runLen++;
                } else {
                    if ($runLen >= 5) {
                        $penalty += 3 + ($runLen - 5);
                    }
                    $runColor = $m[$y][$x];
                    $runLen = 1;
                }
            }
            if ($runLen >= 5) {
                $penalty += 3 + ($runLen - 5);
            }
        }
        for ($x = 0; $x < $n; $x++) {
            $runColor = $m[0][$x];
            $runLen = 1;
            for ($y = 1; $y < $n; $y++) {
                if ($m[$y][$x] === $runColor) {
                    $runLen++;
                } else {
                    if ($runLen >= 5) {
                        $penalty += 3 + ($runLen - 5);
                    }
                    $runColor = $m[$y][$x];
                    $runLen = 1;
                }
            }
            if ($runLen >= 5) {
                $penalty += 3 + ($runLen - 5);
            }
        }

        // Rule 2: 2x2 same-color blocks
        for ($y = 0; $y < $n - 1; $y++) {
            for ($x = 0; $x < $n - 1; $x++) {
                $c = $m[$y][$x];
                if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }
        }

        // Rule 4: Balance of dark modules
        $dark = 0;
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                $dark += $m[$y][$x];
            }
        }
        $total = $n * $n;
        $k = (int)floor(abs($dark * 20 - $total * 10) / $total);
        $penalty += $k * 10;

        return $penalty;
    }
}

