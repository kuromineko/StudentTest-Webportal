<?php
/**
 * StudentTest Web Portal - Pure-PHP Code 39 Vector SVG Barcode Generator
 * 100% identical encoding & visual style to Desktop StudentTest BarcodeHelper.cs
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
     * Sanitize arbitrary UTF-8 string into deterministic Code 39 string
     * Matches Desktop BarcodeHelper.SanitizeCode39 (non-Code39 chars -> uppercase hex codepoint)
     */
    public static function sanitizeCode39(string $input): string
    {
        $raw = trim($input);
        if ($raw === '') {
            return '0000';
        }

        $chars = preg_split('//u', $raw, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($chars)) {
            $chars = str_split($raw);
        }

        $out = '';
        foreach ($chars as $ch) {
            $upper = (strlen($ch) === 1) ? strtoupper($ch) : $ch;
            if ($upper !== '*' && isset(self::$code39Map[$upper])) {
                $out .= $upper;
            } else {
                $cp = self::utf8Ord($ch);
                $out .= strtoupper(dechex($cp));
            }
        }

        return $out !== '' ? $out : '0000';
    }

    private static function utf8Ord(string $ch): int
    {
        if (function_exists('mb_ord')) {
            $v = @mb_ord($ch, 'UTF-8');
            if ($v !== false) {
                return (int)$v;
            }
        }
        $u = @iconv('UTF-8', 'UCS-4BE', $ch);
        if ($u !== false && strlen($u) === 4) {
            $arr = unpack('N', $u);
            if (isset($arr[1])) {
                return (int)$arr[1];
            }
        }
        return ord($ch[0]);
    }

    /**
     * Build SVG bar rectangles + label centered inside a <g> group for embedding inside another SVG
     * Returns ['svg' => string, 'width' => float, 'height' => float]
     */
    public static function buildSvgFragment(
        string $rawData,
        float $barHeight = 26.0,
        float $narrow = 0.9,
        float $wide = 2.0,
        float $fontSize = 8.5,
        string $fg = '#000000'
    ): array {
        $clean   = self::sanitizeCode39($rawData);
        $encoded = '*' . $clean . '*';

        $x     = 0.0;
        $rects = [];
        $len   = strlen($encoded);
        $fill  = htmlspecialchars($fg, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        for ($idx = 0; $idx < $len; $idx++) {
            $pattern = self::$code39Map[$encoded[$idx]] ?? self::$code39Map['-'];
            for ($i = 0; $i < 9; $i++) {
                $w = ($pattern[$i] === 'w') ? $wide : $narrow;
                if (($i % 2) === 0) {
                    $rects[] = '<rect x="' . round($x, 2) . '" y="0" width="' . round($w, 2) . '" height="' . round($barHeight, 2) . '" fill="' . $fill . '"/>';
                }
                $x += $w;
            }
            if ($idx < $len - 1) {
                $x += $narrow;
            }
        }

        $totalW   = round($x, 2);
        $labelY   = round($barHeight + $fontSize + 2.0, 2);
        $totalH   = round($labelY + 2.0, 2);
        $labelTxt = htmlspecialchars('*' . $rawData . '*', ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $inner = implode('', $rects)
               . '<text x="' . round($totalW / 2.0, 2) . '" y="' . $labelY . '" text-anchor="middle" '
               . 'font-family="Consolas, \'Courier New\', monospace" font-size="' . $fontSize . '" fill="' . $fill . '">'
               . $labelTxt . '</text>';

        return [
            'svg'    => $inner,
            'width'  => $totalW,
            'height' => $totalH,
        ];
    }

    /**
     * Render standalone inline SVG Code 39 barcode with *rawData* label matching Desktop BarcodeHelper.cs
     */
    public static function renderCode39Svg(
        string $rawData,
        float $barHeight = 24.0,
        float $narrow = 1.0,
        float $wide = 2.2,
        float $fontSize = 9.0,
        string $fg = '#000000'
    ): string {
        $frag = self::buildSvgFragment($rawData, $barHeight, $narrow, $wide, $fontSize, $fg);
        $w    = max(1.0, $frag['width']);
        $h    = max(1.0, $frag['height']);
        $aria = htmlspecialchars($rawData, ENT_QUOTES, 'UTF-8');

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $h . '" '
             . 'width="' . $w . '" height="' . $h . '" '
             . 'style="max-width:100%; height:auto; display:block;" shape-rendering="crispEdges" role="img" aria-label="Barcode ' . $aria . '">'
             . $frag['svg']
             . '</svg>';
    }
}
