<?php
/**
 * StudentTest Web Portal - Admin-Only Safe Self-Updater (Zero-Dependency)
 * Checks GitHub releases/tags, creates an automatic full safety backup,
 * validates the archive, and updates application files while strictly
 * preserving school data (`data/`) and media (`uploads/`).
 */

declare(strict_types=1);

require_once __DIR__ . '/backup_helper.php';

function st_updater_env_status(): array
{
    $hasZipExt    = class_exists('ZipArchive');
    $hasPureZip   = function_exists('gzinflate');
    $hasZip       = $hasZipExt || $hasPureZip;
    $hasCurl      = function_exists('curl_init');
    $hasUrlFopen  = (bool)ini_get('allow_url_fopen') && extension_loaded('openssl');
    $hasNetwork   = $hasCurl || $hasUrlFopen;
    $rootWritable = is_writable(ST_ROOT) && is_writable(ST_ROOT . DIRECTORY_SEPARATOR . 'includes');
    $dataDir      = ST_ROOT . DIRECTORY_SEPARATOR . 'data';
    $dataWritable = is_dir($dataDir) ? is_writable($dataDir) : is_writable(ST_ROOT);

    return [
        'has_zip'       => $hasZip,
        'has_zip_ext'   => $hasZipExt,
        'has_pure_zip'  => $hasPureZip,
        'has_curl'      => $hasCurl,
        'has_url_fopen' => $hasUrlFopen,
        'has_network'   => $hasNetwork,
        'root_writable' => $rootWritable,
        'data_writable' => $dataWritable,
        'can_online'    => $hasZip && $hasNetwork && $rootWritable && $dataWritable,
        'can_offline'   => $hasZip && $rootWritable && $dataWritable,
    ];
}

function st_updater_http_get(string $url, int $timeout = 18): array
{
    $ua = 'StudentTest-WebPortal/' . ST_PORTAL_VERSION . ' (+https://github.com/' . ST_GITHUB_REPO . ')';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => $ua,
            CURLOPT_HTTPHEADER     => ['Accept: application/vnd.github+json'],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body   = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err    = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            return ['ok' => false, 'status' => $status, 'body' => '', 'error' => $err ?: 'เชื่อมต่อ GitHub ไม่สำเร็จ'];
        }
        return ['ok' => ($status >= 200 && $status < 300), 'status' => $status, 'body' => (string)$body, 'error' => ($status >= 200 && $status < 300) ? '' : "HTTP {$status}"];
    }

    if ((bool)ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => [
                'method'          => 'GET',
                'timeout'         => $timeout,
                'follow_location' => 1,
                'max_redirects'   => 5,
                'header'          => "User-Agent: {$ua}\r\nAccept: application/vnd.github+json\r\n",
                'ignore_errors'   => true,
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        $status = 0;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $hdr) {
                if (preg_match('/^HTTP\/\S+\s+(\d{3})/i', $hdr, $m)) {
                    $status = (int)$m[1];
                }
            }
        }
        if ($body === false) {
            return ['ok' => false, 'status' => $status, 'body' => '', 'error' => 'ไม่สามารถเชื่อมต่อ GitHub ผ่าน allow_url_fopen ได้'];
        }
        return ['ok' => ($status >= 200 && $status < 300), 'status' => $status, 'body' => (string)$body, 'error' => ($status >= 200 && $status < 300) ? '' : "HTTP {$status}"];
    }

    return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'เซิร์ฟเวอร์นี้ไม่ได้เปิดใช้งาน cURL หรือ allow_url_fopen'];
}

function st_updater_download_file(string $url, string $destPath, int $timeout = 90): array
{
    // Strictly allow downloads ONLY from official GitHub repository archive hosts
    $allowedPrefix1 = 'https://github.com/' . ST_GITHUB_REPO . '/archive/';
    $allowedPrefix2 = 'https://api.github.com/repos/' . ST_GITHUB_REPO . '/zipball/';
    if (strpos($url, $allowedPrefix1) !== 0 && strpos($url, $allowedPrefix2) !== 0) {
        return ['ok' => false, 'error' => 'ไม่อนุญาตให้ดาวน์โหลดไฟล์จากแหล่งภายนอกที่ไม่ได้รับรอง'];
    }

    $ua = 'StudentTest-WebPortal/' . ST_PORTAL_VERSION . ' (+https://github.com/' . ST_GITHUB_REPO . ')';

    if (function_exists('curl_init')) {
        $fp = @fopen($destPath, 'wb');
        if (!$fp) {
            return ['ok' => false, 'error' => 'ไม่สามารถสร้างไฟล์ชั่วคราวสำหรับดาวน์โหลดอัปเดตได้'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE           => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 6,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => $ua,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $ok     = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err    = curl_error($ch);
        curl_close($ch);
        fclose($fp);

        if (!$ok || $status < 200 || $status >= 300 || !is_file($destPath) || (int)@filesize($destPath) < 1024) {
            @unlink($destPath);
            return ['ok' => false, 'error' => 'ดาวน์โหลดไฟล์อัปเดตไม่สำเร็จ (' . ($err ?: "HTTP {$status}") . ')'];
        }
        return ['ok' => true, 'size' => (int)filesize($destPath)];
    }

    $res = st_updater_http_get($url, $timeout);
    if (!$res['ok'] || strlen($res['body']) < 1024) {
        return ['ok' => false, 'error' => 'ดาวน์โหลดไฟล์อัปเดตไม่สำเร็จ (' . $res['error'] . ')'];
    }
    if (@file_put_contents($destPath, $res['body']) === false) {
        return ['ok' => false, 'error' => 'บันทึกไฟล์อัปเดตลงโฟลเดอร์ชั่วคราวไม่สำเร็จ'];
    }
    return ['ok' => true, 'size' => (int)filesize($destPath)];
}

function st_updater_normalize_ver(string $raw): string
{
    $v = ltrim(trim($raw), "vV \t");
    if (preg_match('/^(\d+\.\d+\.\d+)/', $v, $m)) {
        return $m[1];
    }
    if (preg_match('/^(\d+\.\d+)/', $v, $m)) {
        return $m[1] . '.0';
    }
    return '0.0.0';
}

function st_updater_get_cached_check(): ?array
{
    $raw = trim((string)(get_settings()['updater_last_check_json'] ?? ''));
    if ($raw === '') {
        return null;
    }
    $dec = json_decode($raw, true);
    if (!is_array($dec) || empty($dec['checked_at'])) {
        return null;
    }
    // Re-evaluate has_update dynamically against current ST_PORTAL_VERSION
    $curVer = st_updater_normalize_ver(ST_PORTAL_VERSION);
    $remVer = st_updater_normalize_ver((string)($dec['latest_version'] ?? '0.0.0'));
    $dec['current_version'] = $curVer;
    $dec['has_update']      = version_compare($remVer, $curVer, '>');
    return $dec;
}

function st_updater_check_remote(): array
{
    $repo   = ST_GITHUB_REPO;
    $curVer = st_updater_normalize_ver(ST_PORTAL_VERSION);
    $now    = date('Y-m-d H:i:s');

    $latestTag     = '';
    $latestVer     = '0.0.0';
    $releaseTitle  = '';
    $releaseNotes  = '';
    $publishedAt   = '';
    $sourceType    = 'tag';
    $htmlUrl       = 'https://github.com/' . $repo . '/releases';

    // 1. ลองดึงจาก GitHub Releases ล่าสุดก่อน
    $relRes = st_updater_http_get("https://api.github.com/repos/{$repo}/releases/latest", 15);
    if ($relRes['ok']) {
        $rel = json_decode($relRes['body'], true);
        if (is_array($rel) && !empty($rel['tag_name'])) {
            $latestTag    = trim((string)$rel['tag_name']);
            $latestVer    = st_updater_normalize_ver($latestTag);
            $releaseTitle = trim((string)($rel['name'] ?? $latestTag));
            $releaseNotes = trim((string)($rel['body'] ?? ''));
            $publishedAt  = trim((string)($rel['published_at'] ?? ''));
            $htmlUrl      = trim((string)($rel['html_url'] ?? $htmlUrl));
            $sourceType   = 'release';
        }
    }

    // 2. ตรวจสอบ Tags ล่าสุดเสมอ (กรณีแท็ก vX.Y.Z ใหม่กว่า Release หรือยังไม่ได้กดสร้าง Release แยก)
    $tagsRes = st_updater_http_get("https://api.github.com/repos/{$repo}/tags?per_page=15", 15);
    if ($tagsRes['ok']) {
        $tags = json_decode($tagsRes['body'], true);
        if (is_array($tags)) {
            $bestTag = '';
            $bestVer = '0.0.0';
            foreach ($tags as $tg) {
                $tName = trim((string)($tg['name'] ?? ''));
                if (!preg_match('/^v?\d+\.\d+(\.\d+)?$/i', $tName)) {
                    continue;
                }
                $v = st_updater_normalize_ver($tName);
                if (version_compare($v, $bestVer, '>')) {
                    $bestVer = $v;
                    $bestTag = $tName;
                }
            }
            if ($bestTag !== '' && version_compare($bestVer, $latestVer, '>')) {
                $latestTag    = $bestTag;
                $latestVer    = $bestVer;
                $releaseTitle = 'StudentTest Web Portal ' . $bestTag;
                $sourceType   = 'tag';
                $htmlUrl      = "https://github.com/{$repo}/releases/tag/" . rawurlencode($bestTag);

                // ดึงข้อความ Commit ของแท็กนั้นมาแสดงเป็นรายละเอียดการอัปเดต
                $cRes = st_updater_http_get("https://api.github.com/repos/{$repo}/commits/" . rawurlencode($bestTag), 12);
                if ($cRes['ok']) {
                    $cData = json_decode($cRes['body'], true);
                    if (is_array($cData)) {
                        $releaseNotes = trim((string)($cData['commit']['message'] ?? ''));
                        $publishedAt  = trim((string)($cData['commit']['committer']['date'] ?? ''));
                    }
                }
            }
        }
    }

    if ($latestTag === '') {
        // Fallback: ตรวจสอบ branch main
        $mRes = st_updater_http_get("https://api.github.com/repos/{$repo}/commits/main", 15);
        if (!$mRes['ok']) {
            return [
                'ok'    => false,
                'error' => 'ไม่สามารถตรวจสอบเวอร์ชันจาก GitHub ได้ในขณะนี้ (' . ($mRes['error'] ?: $tagsRes['error'] ?: 'เครือข่ายขัดข้อง') . ')',
            ];
        }
        $mData        = json_decode($mRes['body'], true);
        $latestTag    = 'main';
        $latestVer    = $curVer;
        $releaseTitle = 'Branch main (ล่าสุด)';
        $releaseNotes = trim((string)($mData['commit']['message'] ?? ''));
        $publishedAt  = trim((string)($mData['commit']['committer']['date'] ?? ''));
        $htmlUrl      = "https://github.com/{$repo}/commits/main";
        $sourceType   = 'branch';
    }

    if ($publishedAt !== '' && ($ts = strtotime($publishedAt)) !== false) {
        $publishedAt = date('Y-m-d H:i:s', $ts);
    }

    $result = [
        'ok'              => true,
        'checked_at'      => $now,
        'current_version' => $curVer,
        'latest_tag'      => $latestTag,
        'latest_version'  => $latestVer,
        'has_update'      => ($latestTag !== 'main') && version_compare($latestVer, $curVer, '>'),
        'release_title'   => $releaseTitle,
        'release_notes'   => $releaseNotes,
        'published_at'    => $publishedAt,
        'source_type'     => $sourceType,
        'html_url'        => $htmlUrl,
    ];

    set_setting('updater_last_check_json', json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $result;
}

function st_updater_rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = @scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $it) {
        if ($it === '.' || $it === '..') {
            continue;
        }
        $p = $dir . DIRECTORY_SEPARATOR . $it;
        if (is_dir($p) && !is_link($p)) {
            st_updater_rrmdir($p);
        } else {
            @unlink($p);
        }
    }
    @rmdir($dir);
}

function st_updater_is_protected_relpath(string $relPath): bool
{
    $norm = ltrim(str_replace('\\', '/', $relPath), '/');
    if ($norm === '') {
        return true;
    }
    $first = strtolower(explode('/', $norm, 2)[0]);
    // ห้ามเขียนทับฐานข้อมูลโรงเรียน, รูปโลโก้/แบนเนอร์, ข้อมูล git หรือโฟลเดอร์ภาพคู่มือ GitHub (ประหยัดพื้นที่โฮสติ้ง)
    $protectedRoots = ['data', 'uploads', '.git', '.github', 'docs'];
    return in_array($first, $protectedRoots, true);
}

function st_updater_detect_version_from_bootstrap(string $bootstrapFile): string
{
    $content = @file_get_contents($bootstrapFile);
    if (is_string($content) && preg_match("/define\(\s*'ST_PORTAL_VERSION'\s*,\s*'([^']+)'\s*\)/", $content, $m)) {
        return st_updater_normalize_ver($m[1]);
    }
    return '';
}

function st_updater_record_history(array $entry): void
{
    $raw  = trim((string)(get_settings(true)['updater_history_json'] ?? ''));
    $list = $raw !== '' ? json_decode($raw, true) : [];
    if (!is_array($list)) {
        $list = [];
    }
    array_unshift($list, $entry);
    $list = array_slice($list, 0, 12);
    save_settings([
        'updater_last_updated_at' => (string)$entry['updated_at'],
        'updater_history_json'    => json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
}

function st_updater_get_history(): array
{
    $raw  = trim((string)(get_settings()['updater_history_json'] ?? ''));
    $list = $raw !== '' ? json_decode($raw, true) : [];
    return is_array($list) ? $list : [];
}

/**
 * Safe ZIP extractor supporting ZipArchive (primary) + Pure-PHP Central-Directory reader via zlib (fallback)
 * Guarantees Zip-Slip path traversal protection on all platforms (including XAMPP without php_zip).
 */
function st_updater_extract_zip_safe(string $zipPath, string $extractDir): void
{
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('ไม่สามารถเปิดไฟล์ .ZIP แพ็กเกจอัปเดตได้');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string)$zip->getNameIndex($i);
            $norm = str_replace('\\', '/', $name);
            if ($norm === '' || strpos($norm, '../') !== false || strpos($norm, '/..') !== false || $norm[0] === '/' || preg_match('/^[a-zA-Z]:/', $norm)) {
                $zip->close();
                throw new RuntimeException('ตรวจพบพาธไฟล์ไม่ปลอดภัยภายในไฟล์ .ZIP ยกเลิกการอัปเดตทันที');
            }
        }
        if (!$zip->extractTo($extractDir)) {
            $zip->close();
            throw new RuntimeException('แตกไฟล์แพ็กเกจอัปเดตไม่สำเร็จ');
        }
        $zip->close();
        return;
    }

    if (!function_exists('gzinflate')) {
        throw new RuntimeException('เซิร์ฟเวอร์นี้ไม่มีทั้ง PHP ZipArchive และ zlib (gzinflate) สำหรับแตกไฟล์อัปเดต');
    }

    $bin = @file_get_contents($zipPath);
    if (!is_string($bin) || strlen($bin) < 22) {
        throw new RuntimeException('ไม่สามารถอ่านไฟล์ .ZIP แพ็กเกจอัปเดตได้');
    }

    // Locate End of Central Directory (PK\x05\x06)
    $eocdPos = strrpos($bin, "\x50\x4b\x05\x06");
    if ($eocdPos === false || $eocdPos + 22 > strlen($bin)) {
        throw new RuntimeException('โครงสร้างไฟล์ .ZIP ไม่ถูกต้อง (ไม่พบ EOCD)');
    }
    $eocd     = unpack('vtotalEntries/VcdSize/VcdOffset', substr($bin, $eocdPos + 10, 10));
    $cdOffset = (int)$eocd['cdOffset'];
    $cdEnd    = $cdOffset + (int)$eocd['cdSize'];
    $pos      = $cdOffset;

    while ($pos + 46 <= $cdEnd && $pos + 46 <= strlen($bin)) {
        if (substr($bin, $pos, 4) !== "\x50\x4b\x01\x02") {
            break;
        }
        $hdr = unpack(
            'vmethod/vmodTime/vmodDate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/vdiskStart/vintAttr/VextAttr/VlocalOffset',
            substr($bin, $pos + 10, 36)
        );
        $nameLen    = (int)$hdr['nameLen'];
        $extraLen   = (int)$hdr['extraLen'];
        $commentLen = (int)$hdr['commentLen'];
        $entryName  = substr($bin, $pos + 46, $nameLen);
        $pos        = $pos + 46 + $nameLen + $extraLen + $commentLen;

        $norm = str_replace('\\', '/', $entryName);
        if ($norm === '' || strpos($norm, '../') !== false || strpos($norm, '/..') !== false || $norm[0] === '/' || preg_match('/^[a-zA-Z]:/', $norm)) {
            throw new RuntimeException('ตรวจพบพาธไฟล์ไม่ปลอดภัยภายในไฟล์ .ZIP ยกเลิกการอัปเดตทันที');
        }

        $dest = $extractDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $norm);
        if (substr($norm, -1) === '/') {
            if (!is_dir($dest)) {
                @mkdir($dest, 0755, true);
            }
            continue;
        }

        $localOffset = (int)$hdr['localOffset'];
        if ($localOffset + 30 > strlen($bin) || substr($bin, $localOffset, 4) !== "\x50\x4b\x03\x04") {
            continue;
        }
        $lh        = unpack('vnameLen/vextraLen', substr($bin, $localOffset + 26, 4));
        $dataStart = $localOffset + 30 + (int)$lh['nameLen'] + (int)$lh['extraLen'];
        $compData  = substr($bin, $dataStart, (int)$hdr['compSize']);
        $method    = (int)$hdr['method'];

        if ($method === 0) {
            $rawData = $compData;
        } elseif ($method === 8) {
            $rawData = @gzinflate($compData);
            if ($rawData === false) {
                throw new RuntimeException("แตกไฟล์ย่อยไม่สำเร็จ: {$norm}");
            }
        } else {
            continue;
        }

        $parent = dirname($dest);
        if (!is_dir($parent)) {
            @mkdir($parent, 0755, true);
        }
        if (@file_put_contents($dest, $rawData) === false) {
            throw new RuntimeException("เขียนไฟล์ชั่วคราวไม่สำเร็จ: {$norm}");
        }
    }
}

/**
 * Core safe extraction & file replacement engine (shared by Online GitHub Update & Offline ZIP Upload)
 */
function st_updater_apply_from_zip(string $zipPath, string $targetLabel, string $adminUser, bool $deleteZipAfter = false): array
{
    $env = st_updater_env_status();
    if (!$env['can_offline']) {
        if ($deleteZipAfter) @unlink($zipPath);
        return ['ok' => false, 'error' => 'เซิร์ฟเวอร์ไม่พร้อมอัปเดต (ต้องมี ZipArchive/zlib และสิทธิ์เขียนไฟล์ในโฟลเดอร์เว็บไซต์)'];
    }

    if (!is_file($zipPath) || (int)@filesize($zipPath) < 1024) {
        if ($deleteZipAfter) @unlink($zipPath);
        return ['ok' => false, 'error' => 'ไฟล์แพ็กเกจอัปเดต (.ZIP) ไม่ถูกต้องหรือมีขนาดเล็กเกินไป'];
    }

    if (function_exists('set_time_limit')) {
        @set_time_limit(180);
    }

    $oldVersion = st_updater_normalize_ver(ST_PORTAL_VERSION);

    // 1. สร้างจุดสำรองข้อมูลเต็มรูปแบบอัตโนมัติก่อนอัปเดตทุกครั้ง (ป้องกันข้อมูลหาย 100%)
    $bakLabel = 'pre_update_v' . str_replace('.', '_', $oldVersion);
    $bakRes   = create_portal_backup_zip($bakLabel, $adminUser);
    if (!$bakRes['ok']) {
        if ($deleteZipAfter) @unlink($zipPath);
        return ['ok' => false, 'error' => 'ยกเลิกการอัปเดตเพราะไม่สามารถสร้างสำรองข้อมูลก่อนอัปเดตได้: ' . (string)$bakRes['error']];
    }

    $tmpBase    = ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'update_tmp';
    $extractDir = $tmpBase . DIRECTORY_SEPARATOR . 'ext_' . date('YmdHis') . '_' . bin2hex(random_bytes(4));
    @mkdir($extractDir, 0755, true);

    try {
        // 2. แตกไฟล์แพ็กเกจอัปเดตอย่างปลอดภัย (รองรับทั้ง ZipArchive และ Pure-PHP zlib)
        st_updater_extract_zip_safe($zipPath, $extractDir);

        // 3. หาโฟลเดอร์รากของโค้ดภายใน ZIP (GitHub archive จะห่อด้วยโฟลเดอร์ชั้นบน 1 ชั้น เช่น StudentTest-Webportal-2.5.0/)
        $srcRoot = $extractDir;
        if (!is_file($srcRoot . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'bootstrap.php')) {
            $children = array_values(array_filter(scandir($extractDir) ?: [], function ($f) use ($extractDir) {
                return $f !== '.' && $f !== '..' && is_dir($extractDir . DIRECTORY_SEPARATOR . $f);
            }));
            foreach ($children as $ch) {
                $candidate = $extractDir . DIRECTORY_SEPARATOR . $ch;
                if (is_file($candidate . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'bootstrap.php')) {
                    $srcRoot = $candidate;
                    break;
                }
            }
        }

        // 4. ยืนยันว่าเป็นไฟล์ StudentTest Web Portal ของจริงครบองค์ประกอบหลักก่อนเขียนทับ
        $requiredCore = [
            'index.php',
            'includes' . DIRECTORY_SEPARATOR . 'bootstrap.php',
            'includes' . DIRECTORY_SEPARATOR . 'db.php',
            'includes' . DIRECTORY_SEPARATOR . 'auth.php',
            'admin' . DIRECTORY_SEPARATOR . 'about.php',
        ];
        foreach ($requiredCore as $req) {
            if (!is_file($srcRoot . DIRECTORY_SEPARATOR . $req)) {
                throw new RuntimeException("ไฟล์ .ZIP นี้ไม่ใช่แพ็กเกจ StudentTest Web Portal ที่สมบูรณ์ (ไม่พบ {$req})");
            }
        }

        $detectedNewVer = st_updater_detect_version_from_bootstrap($srcRoot . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'bootstrap.php');
        if ($detectedNewVer === '') {
            $detectedNewVer = ltrim($targetLabel, 'vV');
        }

        // 5. คัดลอกไฟล์โปรแกรมทับเฉพาะส่วนโค้ด (ข้าม data/, uploads/, .git/, docs/ อย่างเด็ดขาด)
        $filesUpdated = 0;
        $filesFailed  = 0;
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($srcRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($it as $fsItem) {
            $fullSrc = $fsItem->getPathname();
            $relPath = ltrim(substr($fullSrc, strlen($srcRoot)), '\\/');
            if (st_updater_is_protected_relpath($relPath)) {
                continue;
            }

            $destFull = ST_ROOT . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relPath);

            if ($fsItem->isDir()) {
                if (!is_dir($destFull)) {
                    @mkdir($destFull, 0755, true);
                }
                continue;
            }

            $parentDir = dirname($destFull);
            if (!is_dir($parentDir)) {
                @mkdir($parentDir, 0755, true);
            }

            // เขียนไฟล์แบบ Atomic ผ่านไฟล์ชั่วคราวแล้ว rename
            $tmpDest = $destFull . '.st_upd_' . bin2hex(random_bytes(3));
            if (@copy($fullSrc, $tmpDest)) {
                if (@rename($tmpDest, $destFull)) {
                    $filesUpdated++;
                } elseif (@copy($fullSrc, $destFull)) {
                    @unlink($tmpDest);
                    $filesUpdated++;
                } else {
                    @unlink($tmpDest);
                    $filesFailed++;
                }
            } elseif (@copy($fullSrc, $destFull)) {
                $filesUpdated++;
            } else {
                $filesFailed++;
            }
        }

        // รีเซ็ต PHP OPcache เพื่อให้โค้ดใหม่ทำงานทันทีในคำขอถัดไป
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        st_updater_record_history([
            'updated_at'    => date('Y-m-d H:i:s'),
            'from_version'  => $oldVersion,
            'to_version'    => $detectedNewVer,
            'target_ref'    => $targetLabel,
            'files_updated' => $filesUpdated,
            'files_failed'  => $filesFailed,
            'backup_file'   => (string)$bakRes['filename'],
            'updated_by'    => $adminUser,
        ]);

        // อัปเดตแคชตรวจสอบเวอร์ชันให้ตรงกับรุ่นใหม่
        $cached = st_updater_get_cached_check();
        if (is_array($cached)) {
            $cached['current_version'] = $detectedNewVer;
            $cached['has_update']      = version_compare(st_updater_normalize_ver((string)($cached['latest_version'] ?? '0.0.0')), $detectedNewVer, '>');
            set_setting('updater_last_check_json', json_encode($cached, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        return [
            'ok'            => true,
            'old_version'   => $oldVersion,
            'new_version'   => $detectedNewVer,
            'files_updated' => $filesUpdated,
            'files_failed'  => $filesFailed,
            'backup_file'   => (string)$bakRes['filename'],
        ];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => $ex->getMessage(), 'backup_file' => (string)$bakRes['filename']];
    } finally {
        st_updater_rrmdir($extractDir);
        if ($deleteZipAfter && is_file($zipPath)) {
            @unlink($zipPath);
        }
        // ลบโฟลเดอร์ update_tmp หากว่าง
        if (is_dir($tmpBase)) {
            $rem = array_diff(scandir($tmpBase) ?: [], ['.', '..']);
            if (empty($rem)) {
                @rmdir($tmpBase);
            }
        }
    }
}

function st_updater_apply_from_github(string $targetRef, string $adminUser): array
{
    $ref = trim($targetRef);
    $repo = ST_GITHUB_REPO;

    if ($ref === 'main') {
        $url = "https://github.com/{$repo}/archive/refs/heads/main.zip";
    } elseif (preg_match('/^v?\d+\.\d+\.\d+$/i', $ref)) {
        $url = "https://github.com/{$repo}/archive/refs/tags/" . rawurlencode($ref) . '.zip';
    } else {
        return ['ok' => false, 'error' => 'รูปแบบเวอร์ชัน/แท็กที่ต้องการอัปเดตไม่ถูกต้อง'];
    }

    $tmpBase = ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'update_tmp';
    @mkdir($tmpBase, 0755, true);
    $zipFile = $tmpBase . DIRECTORY_SEPARATOR . 'pkg_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.zip';

    $dl = st_updater_download_file($url, $zipFile, 90);
    if (!$dl['ok']) {
        return $dl;
    }

    return st_updater_apply_from_zip($zipFile, $ref, $adminUser, true);
}
