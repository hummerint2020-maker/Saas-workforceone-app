<?php
namespace WorkforceOne\Leave;

if (!defined('ABSPATH')) exit;

use WorkforceOne\Support\UploadRules;

/**
 * Leave attachments (3.31.174, docs/tasks/leave-attachments.md): what a file may be, when one may be added or removed, and when
 * it is deleted. A photo (JPEG, PNG, HEIC) or a PDF, up to 3 files of 10 MB each (owner, 2026-11-30). The kind is read from the
 * file's own bytes (UploadRules, shared with announcements), never from its name or what the browser said.
 *
 * Pure: no WordPress calls.
 */
final class LeaveFileRules
{
    public const NONE = 'none';
    public const OPTIONAL = 'optional';
    public const REQUIRED = 'required';
    public const RULES = [self::NONE, self::OPTIONAL, self::REQUIRED];
    public const MAX_FILES = 3;
    public const MAX_BYTES = UploadRules::MAX_BYTES;
    public const MAX_PIXELS = UploadRules::MAX_PIXELS;
    public const MAX_SIDE = UploadRules::MAX_SIDE;
    public const THUMB = UploadRules::THUMB;
    public const KINDS = UploadRules::KINDS;

    public static function sniff(string $head): ?string { return UploadRules::sniff($head); }
    public static function isImage(string $kind): bool { return UploadRules::isImage($kind); }
    public static function extension(string $kind): string { return UploadRules::extension($kind); }
    public static function contentType(string $kind): string { return UploadRules::contentType($kind); }
    public static function validKey(string $key): bool { return UploadRules::validKey($key); }
    public static function thumbKey(string $key): string { return UploadRules::thumbKey($key); }

    /**
     * Sending a new request with $n files. @return string|null error: files_type (this type takes none) | files_required | files_count
     */
    public static function checkCreate(string $rule, int $n): ?string
    {
        if ($rule === self::NONE) return $n > 0 ? 'files_type' : null;
        if ($n > self::MAX_FILES) return 'files_count';
        if ($rule === self::REQUIRED && $n === 0) return 'files_required';
        return null;
    }

    /**
     * Adding $f['adding'] files to a request: $f rule, pending (still waiting), live (files it has).
     * @param array{rule:string,pending:bool,live:int,adding:int} $f
     * @return string|null files_type | files_locked | files_count
     */
    public static function checkAdd(array $f): ?string
    {
        if ($f['rule'] === self::NONE) return 'files_type';
        if (!$f['pending']) return 'files_locked';
        if ($f['adding'] < 1 || $f['live'] + $f['adding'] > self::MAX_FILES) return 'files_count';
        return null;
    }

    /**
     * Removing one file: only while it waits and before any level has acted (owner, 2026-11-30: after level 1, add but not remove);
     * never the last file of a type that requires one. @param array{rule:string,pending:bool,acted:bool,live:int} $f
     * @return string|null files_locked | files_acted | files_last
     */
    public static function checkRemove(array $f): ?string
    {
        if (!$f['pending']) return 'files_locked';
        if ($f['acted']) return 'files_acted';
        if ($f['rule'] === self::REQUIRED && $f['live'] <= 1) return 'files_last';
        return null;
    }

    /**
     * The files of leaves that ended before this day are deleted (owner: N months after the leave's last day). Month ends are kept
     * (31 March less 1 month is 28 or 29 February).
     */
    public static function purgeCutoff(string $today, int $months): string
    {
        $y = (int) substr($today, 0, 4);
        $m = (int) substr($today, 5, 2) - $months;
        $d = (int) substr($today, 8, 2);
        while ($m < 1) { $m += 12; $y--; }
        $last = (int) gmdate('t', (int) mktime(12, 0, 0, $m, 1, $y));
        return sprintf('%04d-%02d-%02d', $y, $m, min($d, $last));
    }

    /** The name a file is sent under: leave-123-1.jpg (the name it was uploaded with is shown on the page only). */
    public static function displayName(int $leaveId, int $n, string $kind): string
    {
        return 'leave-' . $leaveId . '-' . max(1, $n) . '.' . self::extension($kind);
    }

    public static function cleanName(string $name): string { return UploadRules::cleanName($name); }
    public static function stripJpegMeta(string $b): string { return UploadRules::stripJpegMeta($b); }
    public static function stripPngMeta(string $b): string { return UploadRules::stripPngMeta($b); }
}
