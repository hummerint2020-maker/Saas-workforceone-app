<?php
namespace WorkforceOne\WhatsApp;

if (!defined('ABSPATH')) exit;

/**
 * WhatsApp numbers (3.31.178, docs/tasks/whatsapp.md §13.1): one E.164 form for what a person types and what the gateway reports,
 * so both hash the same. Egyptian mobiles are recognised in every usual form; other countries need their "+" or "00".
 *
 * Pure: no WordPress calls.
 */
final class PhoneNumber
{
    /** E.164 ("+201001234567"), or null for anything that is not a number we can match (a hidden "@lid" id, letters, a landline…). */
    public static function normalise(string $raw, string $defaultCc = '20'): ?string
    {
        $s = strtr(trim($raw), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
        if (strpos($s, '@') !== false) {
            if (!preg_match('/^([^@]+)@(s\.whatsapp\.net|c\.us)$/', $s, $m)) return null;
            $s = $m[1];
            if (strpos($s, '+') !== 0) $s = '+' . $s;
        }
        $s = preg_replace('/[\s\-().\x{200E}\x{200F}\x{2066}-\x{2069}]/u', '', $s) ?? '';
        if (strpos($s, '00') === 0) $s = '+' . substr($s, 2);
        if ($defaultCc === '20') {
            if (preg_match('/^01[0125]\d{8}$/', $s)) return '+2' . $s;
            if (preg_match('/^1[0125]\d{8}$/', $s)) return '+20' . $s;
            if (preg_match('/^201[0125]\d{8}$/', $s)) return '+' . $s;
            if (preg_match('/^\+2001([0125]\d{8})$/', $s, $m)) return '+201' . $m[1];
        }
        if (preg_match('/^\+20/', $s)) return preg_match('/^\+201[0125]\d{8}$/', $s) ? $s : null;
        return preg_match('/^\+[1-9]\d{7,14}$/', $s) ? $s : null;
    }

    /**
     * A hidden WhatsApp id ("123456789@lid", also with a ":12" device suffix) as "lid:123456789", or null (3.31.181, docs/tasks/whatsapp-lid.md).
     * Used only while hidden-number linking is on; it is never shown or stored in clear, only hashed.
     */
    public static function hiddenId(string $raw): ?string
    {
        return preg_match('/^(\d{5,20})(?::\d{1,3})?@lid$/', trim($raw), $m) ? 'lid:' . $m[1] : null;
    }

    /** "+20 ••••••••67": what may be shown where the full number is not needed. */
    public static function mask(string $e164): string
    {
        $d = preg_replace('/\D/', '', $e164) ?? '';
        if (strlen($d) < 6) return '••';
        $cc = strpos($d, '20') === 0 ? '20' : substr($d, 0, 2);
        return '+' . $cc . ' ' . str_repeat('•', max(2, strlen($d) - strlen($cc) - 2)) . substr($d, -2);
    }

    /** "+20 100 123 4567": an Egyptian mobile grouped for reading; any other number as it is. */
    public static function pretty(string $e164): string
    {
        if (preg_match('/^\+20(\d{3})(\d{3})(\d{4})$/', $e164, $m)) return '+20 ' . $m[1] . ' ' . $m[2] . ' ' . $m[3];
        return $e164;
    }

    /** The digits for a wa.me link ("201001234567"). */
    public static function digits(string $e164): string
    {
        return preg_replace('/\D/', '', $e164) ?? '';
    }
}
