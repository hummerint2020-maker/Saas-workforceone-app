<?php
namespace WorkforceOne\WhatsApp;

if (!defined('ABSPATH')) exit;

/**
 * The code a person sends from WhatsApp to link their number ("START K7Q2MX"): six characters without look-alikes (no 0/O, 1/I/L),
 * kept only as a keyed hash, valid 30 minutes; five wrong tries in an hour lock the number out (§13.2).
 *
 * Pure: no WordPress calls.
 */
final class Codes
{
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    public const LENGTH = 6;
    public const MINUTES = 30;
    /** Codes made per person in an hour, and wrong tries per number in an hour. */
    public const MADE_PER_HOUR = 3;
    public const BAD_PER_HOUR = 5;
    /** Wrong codes from all hidden WhatsApp ids together in an hour, before linking by the code alone pauses (owner O6, 3.31.181). */
    public const LID_BAD_SITE_PER_HOUR = 20;

    /** A new code from random bytes. */
    public static function make(string $random): string
    {
        $out = '';
        $n = strlen(self::ALPHABET);
        for ($i = 0; $i < self::LENGTH; $i++) $out .= self::ALPHABET[ord($random[$i % max(1, strlen($random))]) % $n];
        return $out;
    }

    /** A typed code in the stored form: upper case, Arabic digits as ASCII, no spaces; '' when it cannot be one. */
    public static function clean(string $typed): string
    {
        $s = strtoupper(preg_replace('/\s+/u', '', strtr($typed, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])) ?? '');
        return preg_match('/^[' . self::ALPHABET . ']{' . self::LENGTH . '}$/', $s) ? $s : '';
    }

    public static function hash(string $code, string $key): string
    {
        return hash_hmac('sha256', 'code|' . $code, $key);
    }
}
