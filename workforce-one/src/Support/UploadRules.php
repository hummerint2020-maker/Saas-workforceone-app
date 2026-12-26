<?php
namespace WorkforceOne\Support;

if (!defined('ABSPATH')) exit;

/**
 * An uploaded photo or PDF (moved from LeaveFileRules, 3.31.205): its kind is read from its own bytes, never from its name or what
 * the browser said; the name it is kept under; a photo without its EXIF. Used by leave attachments and announcements.
 *
 * Pure: no WordPress calls.
 */
final class UploadRules
{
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
