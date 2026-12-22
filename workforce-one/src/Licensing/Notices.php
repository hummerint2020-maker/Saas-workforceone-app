<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/**
 * Which notices the bar shows (docs/tasks/licensing-enforce.md §8; mockups enf-admin-*, enf-app-*). Pure: codes and
 * their numbers; the controller turns them into words. Nothing while the module only observes, and nothing in plain
 * full mode. Admins see the reason and what to do; employees see one neutral line in limited mode.
 */
final class Notices
{
    /** How far ahead the next mode is announced. */
    public const AHEAD = 604800;

    /**
     * @param array{employees:int, daily_workers:int} $counts active now
     * @return list<array{code:string, tone:string, args:array<string,int>}>
     */
    public static function build(Effective $e, array $counts, int $now, bool $isAdmin): array
    {
        if (!$e->enforced) return [];
        $out = [];
        $mode = $e->applied();
        $status = $e->licence !== null ? $e->licence->status() : '';
        if ($mode === 'limited') {
            if (!$isAdmin) return [['code' => 'limited_staff', 'tone' => 'info', 'args' => []]];
            if ($e->reason === 'unconfirmed') {
                $out[] = ['code' => 'unconfirmed', 'tone' => 'warn', 'args' => ['since' => $e->licence !== null ? $e->licence->exp() : $now]];
            } elseif ($e->reason === 'unverified' || $e->reason === 'first_overdue') {
                $out[] = ['code' => 'unverified', 'tone' => 'warn', 'args' => []];
            } else {
                $out[] = ['code' => 'limited_unpaid', 'tone' => 'warn', 'args' => []];
                if ($e->nextMode === 'blocked' && $e->nextAt !== null) {
                    $out[] = ['code' => 'suspend_soon', 'tone' => 'bad', 'args' => ['at' => $e->nextAt]];
                }
            }
        } elseif ($mode === 'full' && $isAdmin) {
            if ($e->reason === 'first_wait' && $e->changesAt !== null) {
                $out[] = ['code' => 'first_wait', 'tone' => 'info', 'args' => ['at' => $e->changesAt]];
            }
            if ($e->nextMode !== null && $e->nextMode !== 'full' && $e->nextAt !== null && $e->nextAt - $now <= self::AHEAD) {
                $days = max(0, (int) ceil(($e->nextAt - $now) / 86400));
                $out[] = ['code' => $status === 'trial' ? 'trial_ending' : 'due_soon', 'tone' => 'info', 'args' => ['at' => $e->nextAt, 'days' => $days]];
            }
        }
        if ($isAdmin && ($mode === 'full' || $mode === 'limited')) {
            foreach (['employees' => 'max_employees', 'daily_workers' => 'max_daily_workers'] as $count => $key) {
                $limit = $e->limit($key);
                if ($limit !== null && (int) ($counts[$count] ?? 0) > $limit) {
                    $out[] = ['code' => 'over_' . $count, 'tone' => 'warn', 'args' => ['count' => (int) $counts[$count], 'limit' => $limit]];
                }
            }
        }
        return $out;
    }
}
