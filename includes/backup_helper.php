<?php
/**
 * StudentTest Web Portal - Backup, Restore & Academic Year Promotion Helpers
 * Ensures consistent SQLite WAL checkpoints, safe ZIP packaging/restoration,
 * and atomic Thai school class-level progression without double-promotion.
 */

declare(strict_types=1);

function portal_backup_dir(): string
{
    $dir = ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $ht = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\nOrder allow,deny\nDeny from all\n");
    }
    return $dir;
}

function format_bytes_human(int $bytes): string
{
    if ($bytes < 1024) return $bytes . ' B';
    if ($bytes < 1048576) return number_format($bytes / 1024, 1) . ' KB';
    return number_format($bytes / 1048576, 2) . ' MB';
}

/**
 * Flush SQLite WAL into main portal.sqlite and package DB + uploads + exam_media into a ZIP snapshot
 */
function create_portal_backup_zip(string $prefix = 'backup', string $createdBy = 'admin'): array
{
    $pdo = db();
    $s   = get_settings();

    // 1. Force WAL checkpoint so portal.sqlite contains 100% of latest committed transactions
    try {
        $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE);');
    } catch (Throwable $ex) {
        // Fallback checkpoint
        try { $pdo->exec('PRAGMA wal_checkpoint(FULL);'); } catch (Throwable $ex2) {}
    }

    $stats = [
        'students'    => (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn(),
        'teachers'    => (int)$pdo->query('SELECT COUNT(*) FROM teachers')->fetchColumn(),
        'subjects'    => (int)$pdo->query('SELECT COUNT(*) FROM subjects')->fetchColumn(),
        'projects'    => (int)$pdo->query('SELECT COUNT(*) FROM exam_projects')->fetchColumn(),
        'results'     => (int)$pdo->query('SELECT COUNT(*) FROM exam_results')->fetchColumn(),
        'grades'      => (int)$pdo->query('SELECT COUNT(*) FROM grade_records')->fetchColumn(),
        'attendance'  => (int)$pdo->query('SELECT COUNT(*) FROM attendance_records')->fetchColumn(),
        'timetables'  => (int)$pdo->query('SELECT COUNT(*) FROM class_timetables')->fetchColumn(),
    ];

    $backupDir = portal_backup_dir();
    $safePref  = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $prefix) ?: 'backup';
    $stamp     = date('Ymd_His');

    $dbFile = portal_db_path();
    if (!is_file($dbFile)) {
        return ['ok' => false, 'error' => 'ไม่พบไฟล์ฐานข้อมูล portal.sqlite'];
    }

    // Use ZipArchive when available (bundles DB + uploads + exam_media + manifest)
    if (class_exists('ZipArchive')) {
        $filename = "studenttest_{$safePref}_{$stamp}.zip";
        $destPath = $backupDir . DIRECTORY_SEPARATOR . $filename;

        $zip = new ZipArchive();
        if ($zip->open($destPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return ['ok' => false, 'error' => 'ไม่สามารถสร้างไฟล์สำรอง ZIP ได้ (ตรวจสอบสิทธิ์โฟลเดอร์ data/backups)'];
        }

        $zip->addFile($dbFile, 'data/portal.sqlite');

        $manifest = [
            'app'         => 'StudentTest Web Portal',
            'school_name' => (string)($s['school_name'] ?? ''),
            'created_by'  => $createdBy,
            'created_at'  => date('Y-m-d H:i:s'),
            'prefix'      => $safePref,
            'stats'       => $stats,
        ];
        $zip->addFromString('backup_manifest.json', (string)json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        // Add uploads/* (excluding .htaccess / .php)
        $uploadsDir = ST_ROOT . DIRECTORY_SEPARATOR . 'uploads';
        if (is_dir($uploadsDir)) {
            foreach (scandir($uploadsDir) ?: [] as $f) {
                if ($f === '.' || $f === '..' || $f[0] === '.' || preg_match('/\.php$/i', $f)) continue;
                $fp = $uploadsDir . DIRECTORY_SEPARATOR . $f;
                if (is_file($fp)) {
                    $zip->addFile($fp, 'uploads/' . $f);
                }
            }
        }

        // Add data/exam_media/* (protected exam question images)
        $mediaDir = ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'exam_media';
        if (is_dir($mediaDir)) {
            foreach (scandir($mediaDir) ?: [] as $f) {
                if ($f === '.' || $f === '..' || $f[0] === '.' || preg_match('/\.php$/i', $f)) continue;
                $fp = $mediaDir . DIRECTORY_SEPARATOR . $f;
                if (is_file($fp)) {
                    $zip->addFile($fp, 'data/exam_media/' . $f);
                }
            }
        }

        // Add data/home_visits/* (protected student home visit photos)
        $visitDir = ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'home_visits';
        if (is_dir($visitDir)) {
            foreach (scandir($visitDir) ?: [] as $f) {
                if ($f === '.' || $f === '..' || $f[0] === '.' || preg_match('/\.php$/i', $f)) continue;
                $fp = $visitDir . DIRECTORY_SEPARATOR . $f;
                if (is_file($fp)) {
                    $zip->addFile($fp, 'data/home_visits/' . $f);
                }
            }
        }

        $zip->close();
        return [
            'ok'       => true,
            'filename' => $filename,
            'path'     => $destPath,
            'size'     => (int)@filesize($destPath),
            'stats'    => $stats,
        ];
    }

    // Fallback when zip extension is unavailable: copy consistent SQLite file directly
    $filename = "studenttest_{$safePref}_{$stamp}.sqlite";
    $destPath = $backupDir . DIRECTORY_SEPARATOR . $filename;
    if (!@copy($dbFile, $destPath)) {
        return ['ok' => false, 'error' => 'ไม่สามารถคัดลอกไฟล์สำรองฐานข้อมูลได้'];
    }
    return [
        'ok'       => true,
        'filename' => $filename,
        'path'     => $destPath,
        'size'     => (int)@filesize($destPath),
        'stats'    => $stats,
    ];
}

function list_portal_backups(): array
{
    $dir  = portal_backup_dir();
    $list = [];
    foreach (scandir($dir) ?: [] as $f) {
        if ($f === '.' || $f === '..' || $f[0] === '.') continue;
        if (!preg_match('/\.(zip|sqlite)$/i', $f)) continue;
        $full = $dir . DIRECTORY_SEPARATOR . $f;
        if (!is_file($full)) continue;
        $list[] = [
            'filename'   => $f,
            'size'       => (int)@filesize($full),
            'created_at' => date('Y-m-d H:i:s', (int)@filemtime($full)),
            'mtime'      => (int)@filemtime($full),
            'is_zip'     => (bool)preg_match('/\.zip$/i', $f),
        ];
    }
    usort($list, function ($a, $b) {
        return $b['mtime'] <=> $a['mtime'];
    });
    return $list;
}

function validate_portal_sqlite_file(string $sqlitePath): array
{
    if (!is_file($sqlitePath) || @filesize($sqlitePath) < 1024) {
        return ['ok' => false, 'error' => 'ไฟล์ฐานข้อมูลไม่สมบูรณ์หรือมีขนาดเล็กเกินไป'];
    }
    $fh = @fopen($sqlitePath, 'rb');
    if (!$fh) {
        return ['ok' => false, 'error' => 'ไม่สามารถเปิดอ่านไฟล์ฐานข้อมูลได้'];
    }
    $magic = fread($fh, 16);
    fclose($fh);
    if ($magic !== "SQLite format 3\0") {
        return ['ok' => false, 'error' => 'ไฟล์ที่เลือกไม่ใช่ฐานข้อมูล SQLite 3 ที่ถูกต้อง'];
    }

    try {
        $test = new PDO('sqlite:' . $sqlitePath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $tables = $test->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        $tableSet = array_flip(array_map('strtolower', $tables));
        if (!isset($tableSet['admins']) || !isset($tableSet['settings']) || !isset($tableSet['students'])) {
            return ['ok' => false, 'error' => 'ไฟล์นี้ไม่ใช่ไฟล์สำรองข้อมูลของ StudentTest Web Portal (ไม่พบตารางหลัก admins/settings/students)'];
        }
        $test = null;
        return ['ok' => true];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'ตรวจสอบไฟล์ฐานข้อมูลไม่ผ่าน: ' . $ex->getMessage()];
    }
}

/**
 * Safely restore portal database (and media/uploads if ZIP) after auto-creating a safety snapshot first
 */
function restore_portal_backup(string $sourcePath, string $restoredBy = 'admin'): array
{
    if (!is_file($sourcePath)) {
        return ['ok' => false, 'error' => 'ไม่พบไฟล์สำรองข้อมูลที่ต้องการกู้คืน'];
    }

    $tmpDir = ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'tmp_restore_' . bin2hex(random_bytes(4));
    $extractedDb = '';
    $isZip = false;

    // Detect ZIP magic header (PK\x03\x04)
    $fh = @fopen($sourcePath, 'rb');
    $head = $fh ? fread($fh, 4) : '';
    if ($fh) fclose($fh);

    if ($head === "PK\x03\x04") {
        $isZip = true;
        if (!class_exists('ZipArchive')) {
            return ['ok' => false, 'error' => 'เซิร์ฟเวอร์นี้ไม่ได้เปิดใช้งาน PHP ZipArchive ไม่สามารถแตกไฟล์สำรอง .zip ได้'];
        }
        $zip = new ZipArchive();
        if ($zip->open($sourcePath) !== true) {
            return ['ok' => false, 'error' => 'ไม่สามารถเปิดไฟล์ ZIP สำรองข้อมูลได้'];
        }
        @mkdir($tmpDir, 0755, true);
        $dbEntry = $zip->getFromName('data/portal.sqlite');
        if ($dbEntry === false) {
            $dbEntry = $zip->getFromName('portal.sqlite');
        }
        if ($dbEntry === false) {
            $zip->close();
            @rmdir($tmpDir);
            return ['ok' => false, 'error' => 'ไม่พบไฟล์ data/portal.sqlite ภายในไฟล์ ZIP สำรองข้อมูล'];
        }
        $extractedDb = $tmpDir . DIRECTORY_SEPARATOR . 'portal.sqlite';
        file_put_contents($extractedDb, $dbEntry);

        $val = validate_portal_sqlite_file($extractedDb);
        if (!$val['ok']) {
            $zip->close();
            @unlink($extractedDb);
            @rmdir($tmpDir);
            return $val;
        }
        $zip->close();
    } else {
        $val = validate_portal_sqlite_file($sourcePath);
        if (!$val['ok']) {
            return $val;
        }
        $extractedDb = $sourcePath;
    }

    // 1. Auto-create safety snapshot BEFORE overwriting current data
    $safety = create_portal_backup_zip('pre_restore', $restoredBy);

    // 2. Release SQLite file handle cleanly before replacing file
    db_close();
    $dbDest = portal_db_path();
    @unlink($dbDest . '-wal');
    @unlink($dbDest . '-shm');

    if (!@copy($extractedDb, $dbDest)) {
        if ($isZip) {
            @unlink($extractedDb);
            @rmdir($tmpDir);
        }
        return ['ok' => false, 'error' => 'ไม่สามารถเขียนทับไฟล์ portal.sqlite ได้ (ตรวจสอบสิทธิ์การเขียนไฟล์)'];
    }

    // 3. Restore uploads/ and data/exam_media/ from ZIP safely (block path traversal & .php files)
    $restoredFiles = 0;
    if ($isZip) {
        $zip = new ZipArchive();
        if ($zip->open($sourcePath) === true) {
            $uploadsDir = ST_ROOT . DIRECTORY_SEPARATOR . 'uploads';
            $mediaDir   = ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'exam_media';
            $visitDir   = ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'home_visits';
            if (!is_dir($uploadsDir)) @mkdir($uploadsDir, 0755, true);
            if (!is_dir($mediaDir))   @mkdir($mediaDir, 0755, true);
            if (!is_dir($visitDir))   @mkdir($visitDir, 0755, true);

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                if (strpos($name, '..') !== false || preg_match('/\.php\d*$/i', $name)) {
                    continue;
                }
                if (preg_match('#^uploads/([a-zA-Z0-9_\-\.]+\.(?:png|jpe?g|gif|webp|ico))$#i', $name, $m)) {
                    $bin = $zip->getFromIndex($i);
                    if ($bin !== false) {
                        @file_put_contents($uploadsDir . DIRECTORY_SEPARATOR . $m[1], $bin);
                        $restoredFiles++;
                    }
                } elseif (preg_match('#^data/exam_media/([a-zA-Z0-9_\-\.]+\.(?:png|jpe?g|gif|webp))$#i', $name, $m)) {
                    $bin = $zip->getFromIndex($i);
                    if ($bin !== false) {
                        @file_put_contents($mediaDir . DIRECTORY_SEPARATOR . $m[1], $bin);
                        $restoredFiles++;
                    }
                } elseif (preg_match('#^data/home_visits/([a-zA-Z0-9_\-\.]+\.(?:png|jpe?g|gif|webp))$#i', $name, $m)) {
                    $bin = $zip->getFromIndex($i);
                    if ($bin !== false) {
                        @file_put_contents($visitDir . DIRECTORY_SEPARATOR . $m[1], $bin);
                        $restoredFiles++;
                    }
                }
            }
            $zip->close();
        }
        @unlink($extractedDb);
        @rmdir($tmpDir);
    }

    // Reconnect and ensure schema up-to-date
    db();
    get_settings(true);

    return [
        'ok'             => true,
        'safety_backup'  => $safety['filename'] ?? '',
        'restored_files' => $restoredFiles,
    ];
}

/**
 * Smart Thai school class-level progression suggestion
 * Returns ['action' => 'promote'|'graduate'|'keep', 'target' => string]
 */
function suggest_next_thai_level(string $level, string $gradYear, array $allExistingLevels): array
{
    $lv = trim($level);
    if ($lv === '' || strpos($lv, 'จบ') === 0 || strpos($lv, 'ศิษย์เก่า') === 0) {
        return ['action' => 'keep', 'target' => $lv];
    }

    $hasLevel = array_flip($allExistingLevels);

    $map = [
        'อ.1'   => ['next' => 'อ.2',   'grad' => false],
        'อ.2'   => ['next' => 'อ.3',   'grad' => false],
        'อ.3'   => ['next' => isset($hasLevel['ป.1']) ? 'ป.1' : '', 'grad' => !isset($hasLevel['ป.1'])],
        'ป.1'   => ['next' => 'ป.2',   'grad' => false],
        'ป.2'   => ['next' => 'ป.3',   'grad' => false],
        'ป.3'   => ['next' => 'ป.4',   'grad' => false],
        'ป.4'   => ['next' => 'ป.5',   'grad' => false],
        'ป.5'   => ['next' => 'ป.6',   'grad' => false],
        'ป.6'   => ['next' => isset($hasLevel['ม.1']) ? 'ม.1' : '', 'grad' => !isset($hasLevel['ม.1'])],
        'ม.1'   => ['next' => 'ม.2',   'grad' => false],
        'ม.2'   => ['next' => 'ม.3',   'grad' => false],
        'ม.3'   => ['next' => isset($hasLevel['ม.4']) ? 'ม.4' : '', 'grad' => !isset($hasLevel['ม.4'])],
        'ม.4'   => ['next' => 'ม.5',   'grad' => false],
        'ม.5'   => ['next' => 'ม.6',   'grad' => false],
        'ม.6'   => ['next' => '',      'grad' => true],
        'ปวช.1' => ['next' => 'ปวช.2', 'grad' => false],
        'ปวช.2' => ['next' => 'ปวช.3', 'grad' => false],
        'ปวช.3' => ['next' => '',      'grad' => true],
        'ปวส.1' => ['next' => 'ปวส.2', 'grad' => false],
        'ปวส.2' => ['next' => '',      'grad' => true],
    ];

    if (isset($map[$lv])) {
        if ($map[$lv]['grad']) {
            return ['action' => 'graduate', 'target' => "จบ {$lv} (ศิษย์เก่า {$gradYear})"];
        }
        return ['action' => 'promote', 'target' => $map[$lv]['next']];
    }

    return ['action' => 'keep', 'target' => $lv];
}

