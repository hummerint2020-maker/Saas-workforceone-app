<?php
namespace WorkforceOne\Pdf;

if (!defined('ABSPATH')) exit;

/**
 * The UTF-8 conversions the PDF code needs, with or without PHP's mbstring extension (Plugin Check, 3.31.187: mb_ord / mb_chr are
 * not there without it, and WordPress only polyfills them from 7.1). mbstring is used when present; otherwise the same result is
 * worked out by hand ($mb = false forces that, for the tests). Pure: no WordPress calls.
 */
final class Utf8
{
    /** The code point of one UTF-8 character (0 for an empty or broken one). */
    public static function ord(string $ch, ?bool $mb = null): int
    {
        if ($mb ?? function_exists('mb_ord')) return (int) mb_ord($ch, 'UTF-8');
        if ($ch === '') return 0;
        $b = array_values(unpack('C*', substr($ch, 0, 4)) ?: []);
        $n = count($b);
        if ($b[0] < 0x80) return $b[0];
        if ($b[0] >= 0xC0 && $b[0] < 0xE0 && $n >= 2) return (($b[0] & 0x1F) << 6) | ($b[1] & 0x3F);
        if ($b[0] >= 0xE0 && $b[0] < 0xF0 && $n >= 3) return (($b[0] & 0x0F) << 12) | (($b[1] & 0x3F) << 6) | ($b[2] & 0x3F);
        if ($b[0] >= 0xF0 && $n >= 4) return (($b[0] & 0x07) << 18) | (($b[1] & 0x3F) << 12) | (($b[2] & 0x3F) << 6) | ($b[3] & 0x3F);
        return 0;
    }

    /** The UTF-8 character of a code point. */
    public static function chr(int $c, ?bool $mb = null): string
    {
        if ($mb ?? function_exists('mb_chr')) return (string) mb_chr($c, 'UTF-8');
        if ($c < 0x80) return \chr($c);
        if ($c < 0x800) return \chr(0xC0 | ($c >> 6)) . \chr(0x80 | ($c & 0x3F));
        if ($c < 0x10000) return \chr(0xE0 | ($c >> 12)) . \chr(0x80 | (($c >> 6) & 0x3F)) . \chr(0x80 | ($c & 0x3F));
        return \chr(0xF0 | ($c >> 18)) . \chr(0x80 | (($c >> 12) & 0x3F)) . \chr(0x80 | (($c >> 6) & 0x3F)) . \chr(0x80 | ($c & 0x3F));
    }

    /** UTF-8 text as UTF-16BE bytes (characters above U+FFFF as surrogate pairs). */
    public static function toUtf16be(string $s, ?bool $mb = null): string
    {
        if ($mb ?? function_exists('mb_convert_encoding')) return (string) mb_convert_encoding($s, 'UTF-16BE', 'UTF-8');
        $out = '';
        foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
            $c = self::ord($ch, false);
            if ($c >= 0x10000) {
                $c -= 0x10000;
                $out .= pack('n2', 0xD800 | ($c >> 10), 0xDC00 | ($c & 0x3FF));
            } else {
                $out .= pack('n', $c);
            }
        }
        return $out;
    }
}
