<?php
/**
 * StudentTest Web Portal - Zero-Dependency Pure-PHP Excel (.xlsx) & CSV Reader/Writer
 * Compatible with PHP 7.4 - 8.5 (Uses native ZipArchive + SimpleXML, automatic CSV fallback)
 */

declare(strict_types=1);

class StSpreadsheet
{
    /**
     * Read uploaded .xlsx or .csv file into 2D array of trimmed UTF-8 strings.
     * Row 0 is typically the header row.
     */
    public static function readFile(string $filePath, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === 'xlsx') {
            return self::readXlsx($filePath);
        }
        if ($ext === 'csv' || $ext === 'txt') {
            return self::readCsv($filePath);
        }
        return ['ok' => false, 'error' => 'รองรับเฉพาะไฟล์นามสกุล .xlsx (Excel) หรือ .csv เท่านั้น'];
    }

    /**
     * Parse OOXML .xlsx workbook (first worksheet)
     */
    public static function readXlsx(string $filePath): array
    {
        if (!class_exists('ZipArchive')) {
            return ['ok' => false, 'error' => 'เซิร์ฟเวอร์นี้ไม่ได้เปิดใช้งาน PHP Extension "zip" กรุณาบันทึกไฟล์เป็น .CSV (UTF-8) แล้วนำเข้าแทน'];
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return ['ok' => false, 'error' => 'ไม่สามารถเปิดอ่านไฟล์ Excel (.xlsx) ได้ กรุณาตรวจสอบว่าไฟล์ไม่เสียหายและไม่ได้ใส่รหัสผ่าน'];
        }

        // 1. Read sharedStrings.xml (if present)
        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml !== false) {
            $prevErr = libxml_use_internal_errors(true);
            $sx = @simplexml_load_string($ssXml);
            libxml_clear_errors();
            libxml_use_internal_errors($prevErr);
            if ($sx !== false) {
                $sx->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                foreach ($sx->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string)$si->t;
                    } else {
                        $buf = '';
                        foreach ($si->r as $run) {
                            $buf .= (string)$run->t;
                        }
                        $sharedStrings[] = $buf;
                    }
                }
            }
        }

        // 2. Locate first worksheet XML
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXml === false) {
            // Fallback: find any xl/worksheets/sheet*.xml
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name)) {
                    $sheetXml = $zip->getFromName($name);
                    break;
                }
            }
        }
        $zip->close();

        if ($sheetXml === false) {
            return ['ok' => false, 'error' => 'ไม่พบข้อมูลชีตในไฟล์ Excel (.xlsx)'];
        }

        $prevErr = libxml_use_internal_errors(true);
        $sheet = @simplexml_load_string($sheetXml);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErr);
        if ($sheet === false || !isset($sheet->sheetData)) {
            return ['ok' => false, 'error' => 'รูปแบบ XML ภายในไฟล์ Excel (.xlsx) ไม่ถูกต้อง'];
        }

        $rows = [];
        foreach ($sheet->sheetData->row as $rowNode) {
            $rowVals = [];
            $maxCol  = -1;
            foreach ($rowNode->c as $cell) {
                $ref = (string)$cell['r'];
                $colIdx = self::cellRefToColIndex($ref);
                if ($colIdx < 0) {
                    $colIdx = $maxCol + 1;
                }
                if ($colIdx > $maxCol) {
                    $maxCol = $colIdx;
                }

                $type = (string)$cell['t'];
                $val  = '';
                if ($type === 's') {
                    $sIdx = (int)$cell->v;
                    $val  = $sharedStrings[$sIdx] ?? '';
                } elseif ($type === 'inlineStr') {
                    if (isset($cell->is->t)) {
                        $val = (string)$cell->is->t;
                    } else {
                        foreach ($cell->is->r as $run) {
                            $val .= (string)$run->t;
                        }
                    }
                } elseif ($type === 'str' || $type === 'b') {
                    $val = (string)$cell->v;
                } else {
                    $raw = isset($cell->v) ? (string)$cell->v : '';
                    // Handle numeric scientific notation (e.g. 1.100501234567E+12 from Excel)
                    if ($raw !== '' && preg_match('/^[+-]?\d+(\.\d+)?[eE][+-]?\d+$/', $raw)) {
                        $val = sprintf('%.0f', (float)$raw);
                    } else {
                        $val = $raw;
                    }
                }
                $rowVals[$colIdx] = trim($val);
            }

            if ($maxCol < 0) {
                continue;
            }
            $dense = [];
            $hasAny = false;
            for ($c = 0; $c <= $maxCol; $c++) {
                $v = $rowVals[$c] ?? '';
                if ($v !== '') {
                    $hasAny = true;
                }
                $dense[] = $v;
            }
            if ($hasAny) {
                $rows[] = $dense;
            }
        }

        return ['ok' => true, 'rows' => $rows];
    }

    /**
     * Parse CSV (handles UTF-8 with/without BOM and Thai Windows-874 / TIS-620)
     */
    public static function readCsv(string $filePath): array
    {
        $raw = @file_get_contents($filePath);
        if ($raw === false) {
            return ['ok' => false, 'error' => 'ไม่สามารถอ่านไฟล์ CSV ได้'];
        }

        // Strip UTF-8 BOM
        if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
            $raw = substr($raw, 3);
        } elseif (!preg_match('//u', $raw) && function_exists('iconv')) {
            // Convert ANSI Thai (Windows-874 / TIS-620) saved by Thai Excel to UTF-8
            $converted = @iconv('Windows-874', 'UTF-8//IGNORE', $raw);
            if ($converted !== false) {
                $raw = $converted;
            }
        }

        $tmp = fopen('php://temp', 'r+');
        if (!$tmp) {
            return ['ok' => false, 'error' => 'ไม่สามารถประมวลผลไฟล์ CSV ได้'];
        }
        fwrite($tmp, $raw);
        rewind($tmp);

        $rows = [];
        while (($data = fgetcsv($tmp, 0, ',', '"', '\\')) !== false) {
            $clean = [];
            $hasAny = false;
            foreach ($data as $cell) {
                $v = trim((string)$cell);
                if ($v !== '') {
                    $hasAny = true;
                }
                $clean[] = $v;
            }
            if ($hasAny) {
                $rows[] = $clean;
            }
        }
        fclose($tmp);

        return ['ok' => true, 'rows' => $rows];
    }

    /**
     * Generate and download a valid multi-sheet Excel (.xlsx) file
     * $sheets = [ ['name' => 'SheetTitle', 'headers' => [...], 'rows' => [[...], ...], 'widths' => [18, 32, ...]] ]
     */
    public static function downloadXlsx(string $fileName, array $sheets): void
    {
        if (!class_exists('ZipArchive') || empty($sheets)) {
            // Graceful fallback to UTF-8 BOM CSV of first sheet
            $csvName = preg_replace('/\.xlsx$/i', '.csv', $fileName);
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $csvName . '"');
            $out = fopen('php://output', 'w');
            if ($out && !empty($sheets)) {
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $sheets[0]['headers'] ?? [], ',', '"', '\\');
                foreach ($sheets[0]['rows'] ?? [] as $r) {
                    fputcsv($out, $r, ',', '"', '\\');
                }
                fclose($out);
            }
            exit;
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'stxlsx_');
        if ($tmpFile === false) {
            http_response_code(500);
            exit('ไม่สามารถสร้างไฟล์ชั่วคราวสำหรับส่งออก Excel ได้');
        }

        $ok = self::writeXlsxToFile($tmpFile, $sheets);
        if (!$ok) {
            @unlink($tmpFile);
            http_response_code(500);
            exit('เกิดข้อผิดพลาดระหว่างสร้างไฟล์ Excel (.xlsx)');
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Content-Length: ' . (string)filesize($tmpFile));
        header('Cache-Control: max-age=0');
        readfile($tmpFile);
        @unlink($tmpFile);
        exit;
    }

    /**
     * Build a standards-compliant OOXML .xlsx package on disk
     */
    public static function writeXlsxToFile(string $destPath, array $sheets): bool
    {
        if (!class_exists('ZipArchive')) {
            return false;
        }

        $zip = new ZipArchive();
        if ($zip->open($destPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return false;
        }

        $sheetOverrides = '';
        $workbookSheets = '';
        $workbookRels   = '';

        $sheetCount = count($sheets);
        for ($idx = 0; $idx < $sheetCount; $idx++) {
            $sNum  = $idx + 1;
            $sName = self::sanitizeSheetName((string)($sheets[$idx]['name'] ?? ('Sheet' . $sNum)));
            $sheetOverrides .= '<Override PartName="/xl/worksheets/sheet' . $sNum . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $workbookSheets .= '<sheet name="' . self::xmlEsc($sName) . '" sheetId="' . $sNum . '" r:id="rId' . $sNum . '"/>';
            $workbookRels   .= '<Relationship Id="rId' . $sNum . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $sNum . '.xml"/>';

            $sheetXml = self::buildSheetXml(
                $sheets[$idx]['headers'] ?? [],
                $sheets[$idx]['rows'] ?? [],
                $sheets[$idx]['widths'] ?? []
            );
            $zip->addFromString('xl/worksheets/sheet' . $sNum . '.xml', $sheetXml);
        }

        $styleRelId = $sheetCount + 1;
        $workbookRels .= '<Relationship Id="rId' . $styleRelId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $sheetOverrides
            . '</Types>';

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $workbookSheets . '</sheets>'
            . '</workbook>';

        $wbRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $workbookRels
            . '</Relationships>';

        // Styles:
        // xf 0 = default
        // xf 1 = OBEC Navy bold white header (Text format @)
        // xf 2 = Clean bordered text cell (numFmtId="49" = '@' prevents scientific notation on 13-digit Citizen IDs!)
        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><color rgb="FF1E293B"/><name val="Tahoma"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Tahoma"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1B3B6F"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFC5D2E0"/></left>'
            . '<right style="thin"><color rgb="FFC5D2E0"/></right>'
            . '<top style="thin"><color rgb="FFC5D2E0"/></top>'
            . '<bottom style="thin"><color rgb="FFC5D2E0"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="49" fontId="1" fillId="2" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';

        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRelsXml);
        $zip->addFromString('xl/styles.xml', $stylesXml);

        return $zip->close();
    }

    private static function buildSheetXml(array $headers, array $rows, array $widths): string
    {
        $colsXml = '';
        $colCount = max(count($headers), count($widths));
        if ($colCount > 0) {
            $colsXml = '<cols>';
            for ($c = 0; $c < $colCount; $c++) {
                $w = isset($widths[$c]) ? (float)$widths[$c] : 20.0;
                $ci = $c + 1;
                $colsXml .= '<col min="' . $ci . '" max="' . $ci . '" width="' . $w . '" customWidth="1"/>';
            }
            $colsXml .= '</cols>';
        }

        $dataXml = '<sheetData>';
        $rNum = 1;

        if (!empty($headers)) {
            $dataXml .= '<row r="' . $rNum . '" ht="24" customHeight="1">';
            foreach (array_values($headers) as $cIdx => $hVal) {
                $ref = self::colIndexToLetters($cIdx) . $rNum;
                $dataXml .= '<c r="' . $ref . '" t="inlineStr" s="1"><is><t>' . self::xmlEsc((string)$hVal) . '</t></is></c>';
            }
            $dataXml .= '</row>';
            $rNum++;
        }

        foreach ($rows as $row) {
            $dataXml .= '<row r="' . $rNum . '" ht="20" customHeight="1">';
            foreach (array_values($row) as $cIdx => $val) {
                $ref = self::colIndexToLetters($cIdx) . $rNum;
                $dataXml .= '<c r="' . $ref . '" t="inlineStr" s="2"><is><t>' . self::xmlEsc((string)$val) . '</t></is></c>';
            }
            $dataXml .= '</row>';
            $rNum++;
        }

        $dataXml .= '</sheetData>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $colsXml
            . $dataXml
            . '</worksheet>';
    }

    private static function cellRefToColIndex(string $ref): int
    {
        if (!preg_match('/^([A-Z]+)/i', $ref, $m)) {
            return -1;
        }
        $letters = strtoupper($m[1]);
        $idx = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $idx = $idx * 26 + (ord($letters[$i]) - ord('A') + 1);
        }
        return $idx - 1;
    }

    private static function colIndexToLetters(int $index): string
    {
        $letters = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letters = chr(ord('A') + $rem) . $letters;
            $n = (int)floor(($n - 1) / 26);
        }
        return $letters;
    }

    private static function sanitizeSheetName(string $name): string
    {
        $clean = preg_replace('/[\\\\\/\?\*\[\]\:]/', '', trim($name));
        if ($clean === '') {
            $clean = 'Sheet1';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($clean, 0, 31, 'UTF-8');
        }
        return substr($clean, 0, 31);
    }

    private static function xmlEsc(string $text): string
    {
        // Strip XML 1.0 illegal control characters
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);
        return htmlspecialchars((string)$clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
