<?php
/**
 * StudentTest Web Portal - Structured Changelog / Patch Notes Parser
 * Single Source of Truth: reads CHANGELOG.md directly so GitHub & in-app UI never drift.
 */

declare(strict_types=1);

/**
 * Parse CHANGELOG.md into an ordered list of releases (newest first).
 *
 * @return array<int, array{version:string, tag:string, date:string, title:string, items:array<int, array{type:string, badge:string, text:string}>}>
 */
function get_portal_changelog(?string $filePath = null): array
{
    static $cache = [];
    $path = $filePath ?? (ST_ROOT . DIRECTORY_SEPARATOR . 'CHANGELOG.md');
    if (isset($cache[$path])) {
        return $cache[$path];
    }

    if (!is_file($path) || !is_readable($path)) {
        return $cache[$path] = [];
    }

    $lines = @file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return $cache[$path] = [];
    }

    $badgeMap = [
        'เพิ่มใหม่'      => 'badge-published',
        'ปรับปรุง'       => 'badge-draft',
        'แก้ไข'          => 'badge-fair',
        'ความปลอดภัย'    => 'badge-excellent',
        'Added'          => 'badge-published',
        'Changed'        => 'badge-draft',
        'Fixed'          => 'badge-fair',
        'Security'       => 'badge-excellent',
    ];

    $releases = [];
    $current  = null;

    foreach ($lines as $rawLine) {
        $line = trim((string)$rawLine);
        if ($line === '') {
            continue;
        }

        // Match heading: ## [v2.12.1] — 2026-12-15 | Title text
        if (preg_match('/^##\s+\[?v?([0-9]+\.[0-9]+\.[0-9]+[^\s\]]*)\]?\s*(?:[—–-]\s*([0-9]{4}-[0-9]{2}-[0-9]{2}))?\s*(?:\|\s*(.+))?$/u', $line, $m)) {
            if ($current !== null) {
                $releases[] = $current;
            }
            $ver = trim((string)$m[1]);
            $current = [
                'version' => $ver,
                'tag'     => 'v' . $ver,
                'date'    => trim((string)($m[2] ?? '')),
                'title'   => trim((string)($m[3] ?? '')),
                'items'   => [],
            ];
            continue;
        }

        // Match bullet: - **เพิ่มใหม่:** Description...
        if ($current !== null && preg_match('/^-\s+(?:\*\*([^*:]+):?\*\*:?\s*)?(.+)$/u', $line, $bm)) {
            $type = trim((string)($bm[1] ?? 'อัปเดต'));
            if ($type === '') {
                $type = 'อัปเดต';
            }
            $text = trim((string)($bm[2] ?? ''));
            $current['items'][] = [
                'type'  => $type,
                'badge' => $badgeMap[$type] ?? 'badge-draft',
                'text'  => $text,
            ];
        }
    }

    if ($current !== null) {
        $releases[] = $current;
    }

    return $cache[$path] = $releases;
}

/**
 * Safely format inline Markdown (`code` and **bold**) in changelog entries without XSS risk.
 */
function format_changelog_inline_html(string $text): string
{
    $safe = e($text);
    // Inline code spans: `...`
    $safe = (string)preg_replace('/`([^`]+)`/', '<code style="background:#F1F5F9; padding:1px 5px; border-radius:4px; font-size:12px;">$1</code>', $safe);
    // Bold spans: **...**
    $safe = (string)preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $safe);
    return $safe;
}
