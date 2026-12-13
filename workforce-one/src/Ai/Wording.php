<?php
namespace WorkforceOne\Ai;

if (!defined('ABSPATH')) exit;

/**
 * Dates and durations written for people, in the answer's language (docs/tasks/ai-prompts.md, owner 2026-12-12): the AI copies
 * these as they are and never writes a date or a duration itself. Arabic is Egyptian ("ساعتين و١٥ دقيقة", "نص ساعة") with
 * Arabic-Indic digits unless $indic is false (the plugin's own table keeps the digits of the rest of the page). Pure: no WordPress
 * calls and no translation files, since the answer's language can differ from the site's.
 */
final class Wording
{
    private const MONTHS_EN = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    private const MONTHS_AR = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
    private const DAYS_EN = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    private const DAYS_AR = ['الأحد', 'الاتنين', 'التلات', 'الأربع', 'الخميس', 'الجمعة', 'السبت'];

    /** Arabic-Indic digits for an Arabic text. */
    public static function digits(string $s, string $lang, bool $indic = true): string
    {
        return $lang === 'ar' && $indic ? strtr($s, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']) : $s;
    }

    /** "2 h 15 min" / "ساعتين و١٥ دقيقة"; over 24 hours stays in hours (never days, which could be read as working days). */
    public static function duration(int $minutes, string $lang, bool $indic = true): string
    {
        $m = max(0, $minutes);
        $h = intdiv($m, 60);
        $r = $m % 60;
        if ($lang !== 'ar') {
            if ($h === 0) return $r . ' min';
            return $h . ' h' . ($r ? ' ' . $r . ' min' : '');
        }
        $hours = function (int $n): string {
            if ($n === 1) return 'ساعة';
            if ($n === 2) return 'ساعتين';
            return $n . ($n <= 10 ? ' ساعات' : ' ساعة');
        };
        $mins = function (int $n): string {
            if ($n === 1) return 'دقيقة';
            if ($n === 2) return 'دقيقتين';
            return $n . ($n >= 3 && $n <= 10 ? ' دقايق' : ' دقيقة');
        };
        if ($h === 0) $out = $r === 30 ? 'نص ساعة' : $mins($r);
        elseif ($r === 0) $out = $hours($h);
        elseif ($r === 30) $out = $hours($h) . ' ونص';
        else $out = $hours($h) . ' و' . $mins($r);
        return self::digits($out, 'ar', $indic);
    }

    /** "10 December 2026" / "١٠ ديسمبر ٢٠٢٦"; with $weekday the day's name first. */
    public static function date(string $ymd, string $lang, bool $weekday = false, bool $year = true): string
    {
        $t = strtotime($ymd . ' 12:00:00 UTC');
        if ($t === false) return '';
        $d = (int) gmdate('j', $t);
        $mo = (int) gmdate('n', $t) - 1;
        $w = (int) gmdate('w', $t);
        $ar = $lang === 'ar';
        $out = ($weekday ? ($ar ? self::DAYS_AR[$w] : self::DAYS_EN[$w]) . ' ' : '') . $d . ' ' . ($ar ? self::MONTHS_AR[$mo] : self::MONTHS_EN[$mo]) . ($year ? ' ' . gmdate('Y', $t) : '');
        return self::digits($out, $lang);
    }

    /** "1–12 December 2026", "28 November – 3 December 2026", "Thursday 10 December 2026" (one day), both years across years. */
    public static function period(string $s, string $e, string $lang): string
    {
        if ($s === '' || $e === '') return '';
        if ($s === $e) return self::date($s, $lang, true);
        $ar = $lang === 'ar';
        if (substr($s, 0, 7) === substr($e, 0, 7)) {
            $mo = (int) substr($s, 5, 2) - 1;
            return self::digits((int) substr($s, 8, 2) . '–' . (int) substr($e, 8, 2) . ' ' . ($ar ? self::MONTHS_AR[$mo] : self::MONTHS_EN[$mo]) . ' ' . substr($s, 0, 4), $lang);
        }
        $sameYear = substr($s, 0, 4) === substr($e, 0, 4);
        return self::date($s, $lang, false, !$sameYear) . ' – ' . self::date($e, $lang);
    }

    /** "Sun 6 Dec" style for a row: "Sunday 6 December" / "الأحد ٦ ديسمبر". */
    public static function day(string $ymd, string $lang): string
    {
        return self::date($ymd, $lang, true, false);
    }

    /** "6 December, 14:05" / "٦ ديسمبر، ١٤:٠٥". */
    public static function dateTime(string $dt, string $lang): string
    {
        $date = substr($dt, 0, 10);
        $time = substr($dt, 11, 5);
        $out = self::date($date, $lang, false, false);
        if ($out === '' || !preg_match('/^\d{2}:\d{2}$/', $time)) return $out;
        return $out . ($lang === 'ar' ? '، ' : ', ') . self::digits($time, $lang);
    }

    /** "26 working hours" / "٢٦ ساعة شغل". */
    public static function workingHours(int $hours, string $lang): string
    {
        if ($lang !== 'ar') return $hours . ($hours === 1 ? ' working hour' : ' working hours');
        if ($hours === 1) return 'ساعة شغل';
        if ($hours === 2) return 'ساعتين شغل';
        return self::digits($hours . ($hours <= 10 ? ' ساعات شغل' : ' ساعة شغل'), 'ar');
    }
}
