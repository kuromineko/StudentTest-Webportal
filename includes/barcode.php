<?php
/**
 * StudentTest Web Portal - Pure-PHP Code 39 Vector SVG Barcode Generator
 * Used on official exam papers and OMR answer sheets (Zero font/library dependencies)
 */

declare(strict_types=1);

class StBarcode
{
    private static $code39Map = [
        '0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn',
        '4' => 'nnnwwnnnw', '5' => 'wnnwwnnnn', '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw',
        '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn', 'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw',
        'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw', 'E' => 'wnnnwwnnn', 'F' => 'nnwnwwnnn',
        'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn', 'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn',
        'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww', 'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww',
        'O' => 'wnnnwnnwn', 'P' => 'nnwnwnnwn', 'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn',
        'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn', 'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw',
        'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw', 'Y' => 'wwnnwnnnn', 'Z' => 'nwwnwnnnn',
        '-' => 'nwnnnnwnw', '.' => 'wwnnnnwnn', ' ' => 'nwwnnnwnn', '$' => 'nwnwnwnnn',
        '/' => 'nwnwnnnwn', '+' => 'nwnnnwnwn', '%' => 'nnnwnwnwn', '*' => 'nwnnwnwnn',
    ];

    /**
     * Sanitize arbitrary string (including Thai subject codes) into deterministic Code 39 string
     */
    public static function sanitizeCode39(string $input): string
    {
        $upper = strtoupper(trim($input));
        $out = '';
        $hasInvalid = false;
        $len = strlen($upper);
        for ($i = 0; $i < $len; $i++) {
            $ch = $upper[$i];
            if ($ch !== '*' && isset(self::$code39Map[$ch])) {
                $out .= $ch;
            } else {
                $hasInvalid = true;
            }
        }
        if ($out === '' || $hasInvalid) {
            // Append short deterministic uppercase hash so Thai codes stay unique & scannable
            $hash = strtoupper(substr(hash('crc32b', $input), 0, 6));
            $out = ($out !== '' ? $out . '-' : 'ST-') . $hash;
        }
        return substr($out, 0, 28);
    }

    /**
     * Render crisp inline SVG Code 39 barcode
     */
    public static function renderCode39Svg(string $text, int $height = 34, string $fg = '#111827'): string
    {
        $clean = self::sanitizeCode39($text);
        $encoded = '*' . $clean . '*';

        $narrow = 2;
        $wide   = 5;
        $gap    = 2;
        $quiet  = 12;

        $x = $quiet;
        $rects = '';
        $len = strlen($encoded);
        for ($i = 0; $i < $len; $i++) {
            $pattern = self::$code39Map[$encoded[$i]] ?? self::$code39Map['-'];
            for ($j = 0; $j < 9; $j++) {
                $w = ($pattern[$j] === 'w') ? $wide : $narrow;
                if (($j % 2) === 0) {
                    $rects .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="' . $height . '" fill="' . htmlspecialchars($fg, ENT_QUOTES, 'UTF-8') . '"/>';
                }
                $x += $w;
            }
            $x += $gap;
        }
        $totalW = $x + $quiet;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $totalW . ' ' . $height . '" '
             . 'style="max-width:100%; height:' . $height . 'px; display:block;" shape-rendering="crispEdges" role="img" aria-label="Barcode ' . htmlspecialchars($clean, ENT_QUOTES, 'UTF-8') . '">'
             . $rects
             . '</svg>';
    }
}

