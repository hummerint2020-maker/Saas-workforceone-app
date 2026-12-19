<?php
namespace WorkforceOne\Support;

if (!defined('ABSPATH')) exit;

/**
 * The Hijri date of a Gregorian day (HR letters, owner decision Q13): the Umm al-Qura calendar through PHP's intl extension when the
 * site has it, else the tabular (arithmetic) calendar, which often differs from Umm al-Qura by a day and sometimes by two (HR letters will say
 * so where the Hijri date is switched on). Pure: no WordPress calls.
 */
final class HijriDate
{
    public const MONTHS_AR = ['محرم', 'صفر', 'ربيع الأول', 'ربيع الآخر', 'جمادى الأولى', 'جمادى الآخرة', 'رجب', 'شعبان', 'رمضان', 'شوال', 'ذو القعدة', 'ذو الحجة'];
    public const MONTHS_EN = ['Muharram', 'Safar', 'Rabi al-Awwal', 'Rabi al-Thani', 'Jumada al-Ula', 'Jumada al-Akhirah', 'Rajab', "Sha'ban", 'Ramadan', 'Shawwal', "Dhu al-Qa'dah", 'Dhu al-Hijjah'];

    /**
     * @param string $ymd Y-m-d
     * @return array{y:int,m:int,d:int}|null month 1–12; null for a date that is not one
     */
    public static function fromGregorian(string $ymd): ?array
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) return null;
        if (class_exists('IntlCalendar')) {
            $cal = \IntlCalendar::createInstance('UTC', 'en_US@calendar=islamic-umalqura');
            if ($cal instanceof \IntlCalendar && $cal->getType() === 'islamic-umalqura') {
                $cal->setTime(gmmktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]) * 1000.0);
                return ['y' => (int) $cal->get(\IntlCalendar::FIELD_YEAR), 'm' => (int) $cal->get(\IntlCalendar::FIELD_MONTH) + 1, 'd' => (int) $cal->get(\IntlCalendar::FIELD_DAY_OF_MONTH)];
            }
        }
        return self::tabular((int) $m[1], (int) $m[2], (int) $m[3]);
    }

    /**
     * The tabular Islamic calendar (civil epoch, 16 July 622 Julian).
     * @return array{y:int,m:int,d:int}
     */
    public static function tabular(int $y, int $mo, int $d): array
    {
        // Julian day number of the Gregorian date (at noon).
        $a = intdiv(14 - $mo, 12);
        $yy = $y + 4800 - $a;
        $mm = $mo + 12 * $a - 3;
        $jd = $d + intdiv(153 * $mm + 2, 5) + 365 * $yy + intdiv($yy, 4) - intdiv($yy, 100) + intdiv($yy, 400) - 32045;
        $l = $jd - 1948440 + 10632;
        $n = intdiv($l - 1, 10631);
        $l = $l - 10631 * $n + 354;
        $j = intdiv(10985 - $l, 5316) * intdiv(50 * $l, 17719) + intdiv($l, 5670) * intdiv(43 * $l, 15238);
        $l = $l - intdiv(30 - $j, 15) * intdiv(17719 * $j, 50) - intdiv($j, 16) * intdiv(15238 * $j, 43) + 29;
        $m = intdiv(24 * $l, 709);
        return ['y' => 30 * $n + $j - 30, 'm' => $m, 'd' => $l - intdiv(709 * $m, 24)];
    }

    /**
     * Ramadan of a Hijri year as Gregorian days (Ramadan working hours, docs/tasks/ramadan-hours.md): the first and last day, and
     * which calendar computed them. $intl null: Umm al-Qura when the site has intl (as fromGregorian), false: the tabular calendar.
     * @return array{first:string,last:string,calendar:string}
     */
    public static function ramadan(int $year, ?bool $intl = null): array
    {
        $useIntl = $intl ?? class_exists('IntlCalendar');
        // The tabular calendar's 1 Ramadan as a Julian day, then a search of the days around it (Umm al-Qura differs by a day or two).
        $jd = 1 + (int) ceil(29.5 * 8) + ($year - 1) * 354 + intdiv(3 + 11 * $year, 30) + 1948439;
        $first = null;
        for ($i = -5; $i <= 5 && $first === null; $i++) {
            $day = self::fromJulian($jd + $i);
            $h = self::of($day, $useIntl);
            if ($h && $h['y'] === $year && $h['m'] === 9 && $h['d'] === 1) $first = $day;
        }
        if ($first === null) {   // never expected; the tabular day keeps the feature usable
            $first = self::fromJulian($jd);
            $useIntl = false;
        }
        $last = $first;
        for ($i = 28; $i <= 30; $i++) {
            $day = gmdate('Y-m-d', (int) strtotime($first . ' +' . $i . ' days'));
            $h = self::of($day, $useIntl);
            if ($h && $h['y'] === $year && $h['m'] === 9) $last = $day;
        }
        return ['first' => $first, 'last' => $last, 'calendar' => $useIntl && self::umalqura() ? 'umalqura' : 'tabular'];
    }

    /** The Hijri year whose Ramadan is the current or the next one on a Gregorian day (after Ramadan: next year's). */
    public static function ramadanYear(string $ymd, ?bool $intl = null): int
    {
        $h = self::of($ymd, $intl ?? class_exists('IntlCalendar'));
        if (!$h) return 0;
        return $h['m'] <= 9 ? $h['y'] : $h['y'] + 1;
    }

    /** @return array{y:int,m:int,d:int}|null */
    private static function of(string $ymd, bool $intl): ?array
    {
        if ($intl) return self::fromGregorian($ymd);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return null;
        return self::tabular((int) $m[1], (int) $m[2], (int) $m[3]);
    }

    private static function umalqura(): bool
    {
        if (!class_exists('IntlCalendar')) return false;
        $cal = \IntlCalendar::createInstance('UTC', 'en_US@calendar=islamic-umalqura');
        return $cal instanceof \IntlCalendar && $cal->getType() === 'islamic-umalqura';
    }

    /** A Julian day number as Y-m-d (Gregorian). */
    private static function fromJulian(int $jd): string
    {
        $a = $jd + 32044;
        $b = intdiv(4 * $a + 3, 146097);
        $c = $a - intdiv(146097 * $b, 4);
        $d = intdiv(4 * $c + 3, 1461);
        $e = $c - intdiv(1461 * $d, 4);
        $m = intdiv(5 * $e + 2, 153);
        return sprintf('%04d-%02d-%02d', 100 * $b + $d - 4800 + intdiv($m, 10), $m + 3 - 12 * intdiv($m, 10), $e - intdiv(153 * $m + 2, 5) + 1);
    }

    /** "17 Jumada al-Ula 1448 AH" or, in Arabic with Arabic-Indic digits, "١٧ جمادى الأولى ١٤٤٨ هـ". */
    public static function format(array $h, string $lang): string
    {
        if ($lang === 'ar') return NumberWords::arabicDigits($h['d'] . ' ' . self::MONTHS_AR[$h['m'] - 1] . ' ' . $h['y']) . ' هـ';
        return $h['d'] . ' ' . self::MONTHS_EN[$h['m'] - 1] . ' ' . $h['y'] . ' AH';
    }
}
