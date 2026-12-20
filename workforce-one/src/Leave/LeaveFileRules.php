<?php
namespace WorkforceOne\Leave;

if (!defined('ABSPATH')) exit;

/**
 * Leave attachments (3.31.174, docs/tasks/leave-attachments.md): what a file may be, when one may be added or removed, and when
 * it is deleted. A photo (JPEG, PNG, HEIC) or a PDF, up to 3 files of 10 MB each (owner, 2026-11-30). The kind is read from the
 * file's own bytes, never from its name or what the browser said.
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
    public const MAX_BYTES = 10485760;
    /** A photo larger than this is refused before it is decoded (a "decompression bomb" would use all the memory). */
    public const MAX_PIXELS = 40000000;
    /** Kept at most this size on its long side; the thumbnail at THUMB. */
    public const MAX_SIDE = 2400;
    public const THUMB = 360;
    /** kind => [extension, Content-Type] */
    public const KINDS = ['jpeg' => ['jpg', 'image/jpeg'], 'png' => ['png', 'image/png'], 'heic' => ['heic', 'image/heic'], 'pdf' => ['pdf', 'application/pdf']];
    private const HEIC_BRANDS = ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis'];

    /** The kind of a file from its first bytes (at least 12), or null for anything else (SVG, WebP, GIF, HTML…). */
    public static function sniff(string $head): ?string
    {
        if (strncmp($head, "\xFF\xD8\xFF", 3) === 0) return 'jpeg';
        if (strncmp($head, "\x89PNG\r\n\x1A\n", 8) === 0) return 'png';
        if (strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp' && self::heif($head)) return 'heic';
        // A PDF starts with %PDF- (as HR letters check it): text with %PDF- somewhere inside is not taken for one.
        if (strncmp($head, '%PDF-', 5) === 0) return 'pdf';
        return null;
    }

    /**
     * A HEIC photo: its main brand is a HEIC one (iPhone), or the generic mif1 / msf1 with a HEIC brand among the others (some
     * Android phones). AVIF also says mif1, but never a HEIC brand, so it is not taken.
     */
    private static function heif(string $head): bool
    {
        $major = substr($head, 8, 4);
        if (in_array($major, self::HEIC_BRANDS, true)) return true;
        if ($major !== 'mif1' && $major !== 'msf1') return false;
        $size = unpack('N', substr($head, 0, 4))[1];
        $box = substr($head, 16, max(0, min(strlen($head), $size) - 16));   // after the major brand and its version
        foreach (str_split($box, 4) as $b) if (in_array($b, self::HEIC_BRANDS, true)) return true;
        return false;
    }

    public static function isImage(string $kind): bool
    {
        return $kind === 'jpeg' || $kind === 'png' || $kind === 'heic';
    }

    public static function extension(string $kind): string
    {
        return self::KINDS[$kind][0] ?? '';
    }

    public static function contentType(string $kind): string
    {
        return self::KINDS[$kind][1] ?? 'application/octet-stream';
    }

    /** A stored file's key: 32 letters and digits, an optional _t (the thumbnail), the extension. */
    public static function validKey(string $key): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9]{32}(_t)?\.(jpg|png|heic|pdf)$/', $key);
    }

    public static function thumbKey(string $key): string
    {
        return (string) preg_replace('/\.(jpg|png)$/', '_t.$1', $key);
    }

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

    /** The name it was uploaded with, for showing: no path, no control or direction characters, at most 120 characters. */
    public static function cleanName(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $p = strrpos($name, '/');
        if ($p !== false) $name = substr($name, $p + 1);
        // Characters of 4 bytes (emoji) are left out: an older site's table cannot hold them.
        $name = (string) preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $name);
        $name = (string) preg_replace('/[\x00-\x1F\x7F]|\x{202A}|\x{202B}|\x{202C}|\x{202D}|\x{202E}|\x{2066}|\x{2067}|\x{2068}|\x{2069}/u', '', $name);
        $name = trim($name);
        if ($name === '' || !mb_check_encoding($name, 'UTF-8')) return 'file';
        return mb_strlen($name) > 120 ? mb_substr($name, 0, 119) . '…' : $name;
    }

    /**
     * A JPEG without its EXIF, XMP and IPTC parts (where a phone writes the place a photo was taken), for a server with no image
     * library to re-encode it. Anything unexpected returns the bytes unchanged.
     */
    public static function stripJpegMeta(string $b): string
    {
        if (strncmp($b, "\xFF\xD8", 2) !== 0) return $b;
        $out = "\xFF\xD8";
        $i = 2;
        $n = strlen($b);
        while ($i + 4 <= $n) {
            if ($b[$i] !== "\xFF") return $b;
            $marker = ord($b[$i + 1]);
            if ($marker === 0xDA) return $out . substr($b, $i);   // start of the image data: the rest as it is
            if ($marker === 0xD8 || ($marker >= 0xD0 && $marker <= 0xD7) || $marker === 0x01) { $out .= substr($b, $i, 2); $i += 2; continue; }
            $len = (ord($b[$i + 2]) << 8) | ord($b[$i + 3]);
            if ($len < 2 || $i + 2 + $len > $n) return $b;
            if ($marker !== 0xE1 && $marker !== 0xED) $out .= substr($b, $i, 2 + $len);   // APP1 (EXIF, XMP) and APP13 (IPTC) left out
            $i += 2 + $len;
        }
        return $b;
    }

    /** A PNG without its text and EXIF chunks. Anything unexpected returns the bytes unchanged. */
    public static function stripPngMeta(string $b): string
    {
        if (strncmp($b, "\x89PNG\r\n\x1A\n", 8) !== 0) return $b;
        $out = substr($b, 0, 8);
        $i = 8;
        $n = strlen($b);
        while ($i + 12 <= $n) {
            $len = unpack('N', substr($b, $i, 4))[1];
            $type = substr($b, $i + 4, 4);
            if ($len < 0 || $i + 12 + $len > $n) return $b;
            if (!in_array($type, ['tEXt', 'iTXt', 'zTXt', 'eXIf'], true)) $out .= substr($b, $i, 12 + $len);
            $i += 12 + $len;
            if ($type === 'IEND') return $out;
        }
        return $b;
    }
}
