<?php
namespace WorkforceOne\Ai;

if (!defined('ABSPATH')) exit;

/**
 * Dates inside a text (3.31.202, docs/tasks/ai-answers.md): the number check on the AI's words takes the dates out first, so the day,
 * the month or the year of the report is allowed only where it is written as a date ("17 December", "17/12", "يوم ١٧"), and "late 17
 * times" on a report for the 17th is a wrong number like any other. A date that was not sent stays in the text, and its numbers are
 * checked as figures.
 *
 * Pure: no WordPress calls.
 */
final class WrittenDates
{
    private const MONTHS = [
        1 => 'january|jan|يناير', 2 => 'february|feb|فبراير', 3 => 'march|mar|مارس', 4 => 'april|apr|ابريل', 5 => 'may|مايو', 6 => 'june|jun|يونيو|يونيه',
        7 => 'july|jul|يوليو|يوليه', 8 => 'august|aug|اغسطس', 9 => 'september|sept|sep|سبتمبر', 10 => 'october|oct|اكتوبر', 11 => 'november|nov|نوفمبر', 12 => 'december|dec|ديسمبر',
    ];

    /** A word right after a number that makes it a count, not a day or a year ("every day 17 people", "the 17th time"). */
    private const COUNTED = '(?!\s*(?:times?|people|persons?|employees?|staff|days?|hours?|minutes?|mins?|requests?|late|absen\w*|cases?|مر[ةه]|مرات|موظف\w*|شخص|اشخاص|نفر|يوم|ايام|ساع[ةه]|ساعات|دقيق[ةه]|دقايق|طلب\w*|حال[ةه]|حالات|غياب|تاخير)(?![\p{L}]))';

    /**
     * The dates in the values sent: ISO dates, and the ones the plugin wrote ("1–10 December 2026").
     * @param mixed $data @return array{md:array<string,true>,d:array<int,true>,m:array<int,true>,y:array<int,true>}
     */
    public static function sent($data): array
    {
        $out = ['md' => [], 'd' => [], 'm' => [], 'y' => []];
        $walk = function ($v) use (&$walk, &$out) {
            if (is_array($v)) { foreach ($v as $k => $x) { if (is_string($k)) $walk($k); $walk($x); } return; }
            if (is_string($v)) self::full($v, function (array $days, int $m, int $y) use (&$out): array {
                foreach ($days as $d) { $out['md'][$m . '-' . $d] = true; $out['d'][$d] = true; }
                $out['m'][$m] = true;
                if ($y) $out['y'][$y] = true;
                return [[], 0];
            });
        };
        $walk($data);
        return $out;
    }

    /** A value of the plugin's own without the dates in it: what is left are its figures. */
    public static function withoutAny(string $text): string
    {
        return self::full($text, function (): array { return [[], 0]; });
    }

    /**
     * The text without the dates that were sent. @param array{md:array<string,true>,d:array<int,true>,m:array<int,true>,y:array<int,true>} $sent
     */
    public static function without(string $text, array $sent): string
    {
        $text = self::full($text, function (array $days, int $m, int $y) use ($sent): array {
            $bad = array_values(array_filter($days, function (int $d) use ($sent, $m): bool { return !isset($sent['md'][$m . '-' . $d]); }));
            return [$bad, $y && !isset($sent['y'][$y]) ? $y : 0];
        });
        $drop = function (string $re, string $key) use (&$text, $sent) {
            $text = preg_replace_callback($re, function (array $x) use ($key, $sent): string { return isset($sent[$key][(int) $x[1]]) ? ' ' : $x[0]; }, $text) ?? $text;
        };
        // 17/12, 17/12/2026 and 12/17/2026 (the month first only with its year: "12/17" alone can be a share).
        $text = preg_replace_callback('~(?<![\d/.])(\d{1,2})/(\d{1,2})(?:/(\d{4}|\d{2}))?(?![\d/])~u', function (array $x) use ($sent): string {
            $y = isset($x[3]) ? (int) $x[3] + (strlen($x[3]) === 2 ? 2000 : 0) : 0;
            $ok = isset($sent['md'][(int) $x[2] . '-' . (int) $x[1]]) || ($y && isset($sent['md'][(int) $x[1] . '-' . (int) $x[2]]));
            return $ok && (!$y || isset($sent['y'][$y])) ? ' ' : $x[0];
        }, $text) ?? $text;
        $drop('/(?<![\p{L}\d])(?:in|during|of|year|since|for|سن[ةه]|عام|لسن[ةه]|لعام|في|خلال)\s+(\d{4})(?![\d.,]\d|\d|\s*[%٪])' . self::COUNTED . '/iu', 'y');
        $drop('/(?<![\p{L}\d])(?<!كل )[وبلف]?يوم\s+(\d{1,2})(?![.,:]\d|\d|\s*[%٪])' . self::COUNTED . '/u', 'd');
        $drop('/(?<![\p{L}\d])(?<!every )(?<!each )(?<!per )(?<!a )day\s+(\d{1,2})(?![.,:]\d|\d|\s*%)' . self::COUNTED . '/iu', 'd');
        $drop('/(?<![\d.,])(\d{1,2})(?:st|nd|rd|th)(?![\p{L}])' . self::COUNTED . '/iu', 'd');
        $drop('/(?<![\p{L}\d])[وبلف]?(?:شهر|month)\s+(\d{1,2})(?![.,:]\d|\d|\s*[%٪])' . self::COUNTED . '/iu', 'm');
        return $text;
    }

    /**
     * Every whole date in $text: "2026-12-17", "17 December 2026", "1–10 ديسمبر", "on December 17", "December 2026". $on gets its days,
     * month and year (0: not written) and answers with the days and the year to leave in the text.
     * @param callable(list<int>,int,int):array{0:list<int>,1:int} $on
     */
    private static function full(string $text, callable $on): string
    {
        // A text the patterns cannot read (null) stays as it is: its numbers are then all checked as figures.
        if (!preg_match('/\d|[٠-٩۰-۹]/u', $text)) return $text;
        // Western digits, one alef, and no marks that change the reading order between the parts of a date.
        $text = strtr(ReportAnswer::digits($text), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', "\u{200E}" => '', "\u{200F}" => '', "\u{00A0}" => ' ', "\u{202F}" => ' ']);
        $put = function (array $days, int $m, int $y) use ($on): string {
            [$d, $year] = $on(array_values($days), $m, $y);
            return ' ' . implode(' , ', $year ? array_merge($d, [$year]) : $d) . ' ';
        };
        $ints = function (string $s): array { preg_match_all('/\d+/', $s, $m); return array_map('intval', $m[0]); };
        $text = preg_replace_callback('/(?<!\d)(\d{4})-(\d{2})-(\d{2})(?!\d)/', function (array $x) use ($put): string { return $put([(int) $x[3]], (int) $x[2], (int) $x[1]); }, $text) ?? $text;
        $th = '(?:st|nd|rd|th)?';
        $to = '\s*(?:[-–—]|to|until|till|through|and|الي|لغاي[ةه]|لحد|حتي|و|لـ|ل)\s*(?:يوم\s*)?';
        $days = '\d{1,2}' . $th . '(?:' . $to . '\d{1,2}' . $th . ')*';
        $year = '(?:\s*[,،]?\s*(?:سن[ةه]\s*)?(\d{4})(?![\d.,]\d|\d))?';
        foreach (self::MONTHS as $m => $names) {
            // "May" only with its capital: "may" is a word.
            $mo = '(?:' . ($m === 5 ? '(?-i:May|MAY)|مايو' : $names) . ')\.?(?![\p{L}])';
            $text = preg_replace_callback('/(?<![\d.,:\/])(' . $days . ')\s*(?:of\s+|من\s+|شهر\s+|في\s+شهر\s+)?' . $mo . $year . '/iu', function (array $x) use ($put, $ints, $m): string {
                return $put($ints($x[1]), $m, (int) ($x[2] ?? 0));
            }, $text) ?? $text;
            // The month first is English only, and only where 17 cannot be a count: "on December 17", "December 17th", "December 17, 2026".
            $text = preg_replace_callback('/(?<![\p{L}])(?:((?:on|from|since|until|till|to|by|and)\s+)?)' . $mo . '\s+(' . $days . ')(?![.,:]?\d)' . self::COUNTED . $year . '/iu', function (array $x) use ($put, $ints, $m): string {
                $sure = $x[1] !== '' || !empty($x[3]) || preg_match('/\d(?:st|nd|rd|th)/i', $x[2]);
                return $sure ? $put($ints($x[2]), $m, (int) ($x[3] ?? 0)) : $x[0];
            }, $text) ?? $text;
            $text = preg_replace_callback('/(?<![\p{L}])[وبلف]?' . $mo . '\s*[,،]?\s*(?:سن[ةه]\s*)?(\d{4})(?![\d.,]\d|\d|\s*[%٪])' . self::COUNTED . '/iu', function (array $x) use ($put, $m): string {
                return $put([], $m, (int) $x[1]);
            }, $text) ?? $text;
        }
        return $text;
    }
}
