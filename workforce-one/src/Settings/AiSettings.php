<?php
namespace WorkforceOne\Settings;

if (!defined('ABSPATH')) exit;

/**
 * AI on reports settings (3.31.172, docs/tasks/ai-reports.md; option ews_ai_reports). The switches are ews_feature_ai_reports
 * (questions in the Report Center) and ews_feature_ai_summary (last week in brief on the Dashboard); who may use them is two
 * permissions (Roles & Permissions). Keys at their defaults are never stored. 3.31.175 (docs/tasks/ai-reports-2.md): two sub-switches of
 * the questions, requests and schedule (1 = on), off by default (owner, 2026-12-01).
 * Pure: no WordPress calls.
 */
final class AiSettings
{
    /** Owner, 2026-11-29: 20 questions a person a day, 200 for the site; the summary at 7:00 on the first working day. */
    public const DEFAULTS = ['per_user_day' => 20, 'site_day' => 200, 'summary_hour' => 7, 'requests' => 0, 'schedule' => 0];
    /** A department gets its own summary from this many people (owner: smaller ones only count in the company's). */
    public const MIN_GROUP = 3;
    /** A question on reports (3.31.215): how long one call to the AI is waited for (95 in 100 answer within 7 s), and the whole question, in seconds. */
    public const ASK_WAIT = 25;
    public const ASK_ALL = 60;
    /** The conversation keeps this many questions and answers (owner, like the planner). */
    public const MEMORY = 5;

    /** @param mixed $saved @return array{per_user_day:int,site_day:int,summary_hour:int,requests:int,schedule:int} */
    public static function config($saved): array
    {
        $s = is_array($saved) ? $saved : [];
        $c = self::DEFAULTS;
        if (isset($s['per_user_day']) && is_numeric($s['per_user_day']) && (int) $s['per_user_day'] >= 1 && (int) $s['per_user_day'] <= 1000) $c['per_user_day'] = (int) $s['per_user_day'];
        if (isset($s['site_day']) && is_numeric($s['site_day']) && (int) $s['site_day'] >= 1 && (int) $s['site_day'] <= 100000) $c['site_day'] = (int) $s['site_day'];
        if (isset($s['summary_hour']) && is_numeric($s['summary_hour']) && (int) $s['summary_hour'] >= 0 && (int) $s['summary_hour'] <= 23) $c['summary_hour'] = (int) $s['summary_hour'];
        foreach (['requests', 'schedule'] as $k) $c[$k] = !empty($s[$k]) ? 1 : 0;
        return $c;
    }

    /**
     * From Feature Configuration (unslashed): ai_per_user_day, ai_site_day, ai_summary_hour, ai_requests_enabled, ai_schedule_enabled.
     * @param array<string,mixed> $post
     * @return array{value:array<string,int>,error:string} the value to store (defaults left out), or an error code
     */
    public static function fromPost(array $post): array
    {
        $num = function (string $k, int $min, int $max) use ($post): ?int {
            $raw = trim((string) ($post[$k] ?? ''));
            return ($raw !== '' && ctype_digit($raw) && (int) $raw >= $min && (int) $raw <= $max) ? (int) $raw : null;
        };
        $u = $num('ai_per_user_day', 1, 1000);
        $site = $num('ai_site_day', 1, 100000);
        $h = $num('ai_summary_hour', 0, 23);
        if ($u === null || $site === null) return ['value' => [], 'error' => 'ai_limits'];
        if ($h === null) return ['value' => [], 'error' => 'ai_hour'];
        $c = ['per_user_day' => $u, 'site_day' => $site, 'summary_hour' => $h, 'requests' => empty($post['ai_requests_enabled']) ? 0 : 1, 'schedule' => empty($post['ai_schedule_enabled']) ? 0 : 1];
        return ['value' => array_diff_assoc($c, self::DEFAULTS), 'error' => ''];
    }
}
