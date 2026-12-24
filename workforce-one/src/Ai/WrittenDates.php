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

    /** A word right after a number that makes it a count, not a day or a year ("every day 17 people", "the 17th time", "17 of them"). */
    private const COUNTED = '(?!\s*(?:(?:times?|people|persons?|employees?|staff|m[ae]n|wom[ae]n|workers?|colleagues?|managers?|days?|hours?|minutes?|mins?|requests?|sign-ins?|late|absen\w*|cases?|consecutive|most|highest|lowest|best|worst|place'
        . '|مر[ةه]|مرات|موظف\w*|عامل|عمال|مدير\w*|واحد|منهم|شخص|اشخاص|نفر|يوم|ايام|ساع[ةه]|ساعات|دقيق[ةه]|دقايق|طلب\w*|حال[ةه]|حالات|غياب|تاخير)(?![\p{L}])|of\s+(?:them|those|the(?!\s+month)|\d)|من\s+(?:ال(?!شهر)|\d)))';

    private const WEEKDAYS = '(?:sun|mon|tues|wednes|thurs|fri|satur)day|الاحد|الاتنين|الاثنين|التلات|الثلاثاء|الاربع|الاربعاء|الخميس|الجمع[ةه]|السبت';

    /** Between two days of a range or a list. */
    private const TO = '\s*(?:[-–—ـ]|to|until|till|through|and|و?(?:لغاي[ةه]|لحد|حتي)|الي|و|لـ|ل)\s*(?:يوم\s*)?';

    /** What a removed date leaves: not a space, so the word before the date is never read with the number after it ("يوم ١٧ ديسمبر ١٧ اتأخروا"). */
    private const GONE = ' | ';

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
        // One number, or the days of a list that go up: those that were sent are taken out, the rest stays.
        $drop = function (string $re, string $key) use (&$text, $sent) {
            $text = preg_replace_callback($re, function (array $x) use ($key, $sent): string {
                [$days, $rest] = self::rising(self::ints($x[1]), false);
                $bad = array_filter($days, function (int $n) use ($key, $sent): bool { return !isset($sent[$key][$n]); });
                return count($bad) === count($days) ? $x[0] : self::GONE . implode(' , ', array_merge($bad, $rest)) . self::GONE;
            }, $text) ?? $text;
        };
        // 17/12, 17/12/2026, 17-12-2026 and 12/17/2026 (the month first only with its year: "12/17" alone can be a share).
        $text = preg_replace_callback('~(?<![\d/.])(?:(\d{1,2})\s*([/.-])\s*(\d{1,2})\s*\2\s*(\d{4}|\d{2})|(\d{1,2})/(\d{1,2}))(?![\d/])' . self::COUNTED . '~iu', function (array $x) use ($sent): string {
            $y = $x[4] !== '' ? (int) $x[4] + (strlen($x[4]) === 2 ? 2000 : 0) : 0;
            [$a, $b] = $y ? [(int) $x[1], (int) $x[3]] : [(int) $x[5], (int) $x[6]];
            $ok = isset($sent['md'][$b . '-' . $a]) || ($y && isset($sent['md'][$a . '-' . $b]));
            return $ok && (!$y || isset($sent['y'][$y])) ? self::GONE : $x[0];
        }, $text) ?? $text;
        $drop('/(?<![\p{L}\d])(?:in|during|of|year|since|for|سن[ةه]|عام|لسن[ةه]|لعام|في|خلال)\s+(\d{4})(?![\d.,]\d|\d|\s*[%٪])' . self::COUNTED . '/iu', 'y');
        $drop('/(?<![\p{L}\d])(?<!كل )[وبلف]?يوم\s+(\d{1,2}(?:' . self::TO . '\d{1,2})*)(?![.,:]\d|\d|\s*[%٪])' . self::COUNTED . '/u', 'd');
        $drop('/(?<![\p{L}\d])(?<!every )(?<!each )(?<!per )(?<!a )day\s+(\d{1,2})(?![.,:]\d|\d|\s*%)' . self::COUNTED . '/iu', 'd');
        $drop('/(?<![\p{L}\d])(?:the|on|and|to)\s+(\d{1,2})(?:st|nd|rd|th)(?![\p{L}])' . self::COUNTED . '/iu', 'd');
        // "الخميس ١٧ (٦٠٪)": only where nothing that could be counted follows.
        $drop('/(?<![\p{L}\d])[وبلف]?(?:' . self::WEEKDAYS . ')\s+(\d{1,2})(?=\s*(?:[()،؛;:!?؟|]|[.,](?!\d)|$))/iu', 'd');
        $drop('/(?<![\p{L}\d])[وبلف]?(?:شهر|month)\s+(\d{1,2})(?![.,:]\d|\d|\s*[%٪])' . self::COUNTED . '/iu', 'm');
        return $text;
    }

    /** @return list<int> */
    private static function ints(string $s): array
    {
        preg_match_all('/\d+/', $s, $m);
        return array_map('intval', $m[0]);
    }

    /**
     * The days of a range or a list go up: "17 – 17 December" is a count and then a date. The days next to the month ($end: the last
     * ones), and the numbers that are not part of the list. @param list<int> $n @return array{0:list<int>,1:list<int>}
     */
    private static function rising(array $n, bool $end): array
    {
        $c = count($n);
        if ($end) {
            for ($i = $c - 1; $i > 0 && $n[$i - 1] < $n[$i]; $i--);
            return [array_slice($n, max(0, $i)), array_slice($n, 0, max(0, $i))];
        }
        for ($i = 1; $i < $c && $n[$i] > $n[$i - 1]; $i++);
        return [array_slice($n, 0, $i), array_slice($n, $i)];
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
        $text = strtr(ReportAnswer::digits($text), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', "\u{200E}" => '', "\u{200F}" => '', "\u{00A0}" => ' ', "\u{202F}" => ' ',
            "\u{2010}" => '-', "\u{2011}" => '-', "\u{2012}" => '-', "\u{2212}" => '-']);
        $put = function (array $days, int $m, int $y, array $rest = []) use ($on): string {
            [$d, $year] = $on(array_values($days), $m, $y);
            return self::GONE . implode(' , ', array_merge($rest, $d, $year ? [$year] : [])) . self::GONE;
        };
        $text = preg_replace_callback('~(?<!\d)(\d{4})([-/])(\d{1,2})\2(\d{1,2})(?!\d)~', function (array $x) use ($put): string {
            return (int) $x[3] >= 1 && (int) $x[3] <= 12 ? $put([(int) $x[4]], (int) $x[3], (int) $x[1]) : $x[0];
        }, $text) ?? $text;
        $th = '(?:st|nd|rd|th)?';
        $days = '\d{1,2}' . $th . '(?:' . self::TO . '\d{1,2}' . $th . ')*';
        $year = '(?:\s*[,،]?\s*(?:سن[ةه]\s*)?(\d{4})(?![\d.,]\d|\d))?';
        foreach (self::MONTHS as $m => $names) {
            // "May" only with its capital: "may" is a word.
            $mo = '(?:' . ($m === 5 ? '(?-i:May|MAY)|مايو' : $names) . ')\.?(?![\p{L}])';
            $text = preg_replace_callback('/(?<![\d.,:\/])(' . $days . ')\s*(?:of\s+|من\s+|شهر\s+|في\s+شهر\s+)?' . $mo . $year . '/iu', function (array $x) use ($put, $m): string {
                [$d, $rest] = self::rising(self::ints($x[1]), true);
                return $put($d, $m, (int) ($x[2] ?? 0), $rest);
            }, $text) ?? $text;
            // The month first is English only, and only where 17 cannot be a count: "on December 17", "December 17th", "December 17, 2026",
            // "December 17 (60%)", "December 17 was the lowest day"; never after "in" ("in December 17 were late").
            $text = preg_replace_callback('/(?<![\p{L}])((?:(?:on|from|since|until|till|to|by|and|between|for|before|after|as\s+of|(?:' . self::WEEKDAYS . '),?)\s+)?)(?<!in )' . $mo . '\s+(' . $days . ')(?![.,:]?\d)' . self::COUNTED . $year
                . '(\s*(?:[()|;:!?]|[.,](?!\d)|$|(?:was|is)(?![\p{L}])))?/iu', function (array $x) use ($put, $m): string {
                [$d, $rest] = self::rising(self::ints($x[2]), false);
                $sure = $x[1] !== '' || !empty($x[3]) || isset($x[4]) || count($d) > 1 || preg_match('/\d(?:st|nd|rd|th)/i', $x[2]);
                return $sure ? $put($d, $m, (int) ($x[3] ?? 0), $rest) . ($x[4] ?? '') : $x[0];
            }, $text) ?? $text;
            $text = preg_replace_callback('/(?<![\p{L}])[وبلف]?' . $mo . '\s*[,،]?\s*(?:سن[ةه]\s*)?(\d{4})(?![\d.,]\d|\d|\s*[%٪])' . self::COUNTED . '/iu', function (array $x) use ($put, $m): string {
                return $put([], $m, (int) $x[1]);
            }, $text) ?? $text;
        }
        return $text;
    }
}
