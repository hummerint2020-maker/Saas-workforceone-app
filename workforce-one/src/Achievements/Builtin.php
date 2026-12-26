<?php
namespace WorkforceOne\Achievements;

if (!defined('ABSPATH')) exit;

/** The built-in badges are kept in English and shown in the reader's language; one whose text was changed is shown as it is. Pure. */
final class Builtin
{
    /** The text the built-in badges are stored with. @var array<string,array{0:string,1:string}> */
    public const STORED = [
        'attendance-5' => ['Perfect Start', '5 consecutive working days with on-time attendance.'],
        'attendance-10' => ['Consistency', '10 consecutive working days with on-time attendance.'],
        'attendance-20' => ['Attendance Pro', '20 consecutive working days with on-time attendance.'],
        'attendance-50' => ['Attendance Master', '50 consecutive working days with on-time attendance.'],
        'swap-1' => ['Team Player', 'Helped a teammate by completing a successful schedule swap.'],
        'swap-5' => ['Helpful Teammate', 'Completed 5 successful schedule swaps with teammates.'],
        'swap-10' => ['Team Supporter', 'Completed 10 successful schedule swaps with teammates.'],
        'swap-25' => ['Collaboration Champion', 'Completed 25 successful schedule swaps with teammates.'],
        'new-best' => ['New best', 'A longer on-time streak than in the year before.'],   // made when the first one is given (3.31.218)
        'month-full' => ['Full month', 'A month with no late day and no absence.'],   // the same (3.31.219)
    ];

    /** The emoji they are stored with. @var array<string,string> */
    public const ICONS = [
        'attendance-5' => '🏅', 'attendance-10' => '🔥', 'attendance-20' => '💎', 'attendance-50' => '👑',
        'swap-1' => '🤝', 'swap-5' => '🌟', 'swap-10' => '🏆', 'swap-25' => '💎', 'new-best' => '🎉', 'month-full' => '📅',
    ];

    /**
     * @param array<string,array{0:string,1:string}> $words slug => [name, description] in the reader's language
     * @return array{0:string,1:string}
     */
    public static function text(string $slug, string $name, string $description, array $words): array
    {
        $stored = self::STORED[$slug] ?? null;
        if ($stored === null || !isset($words[$slug])) return [$name, $description];
        return [$name === $stored[0] ? $words[$slug][0] : $name, $description === $stored[1] ? $words[$slug][1] : $description];
    }
}
