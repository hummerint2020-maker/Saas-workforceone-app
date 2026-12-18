<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: Attendance Insights, the Pulse look (3.31.195, docs/tasks/attendance-insights-pulse.md; mockup
 * docs/mockups/attendance-insights/direction-a.html). Shown instead of templates/app/attendance-insights.php while
 * Features → App → Attendance Insights look is on.
 * - One date bar: the day ‹ ›, its week's days, Today and the team.
 * - The day (templates/app/insights-pulse-today.php): ring, statuses, arrival chart.
 * - The week: planned people per category and day; a heat map on a computer, a list of days on a phone.
 * - The people behind any number: a sheet (assets/js/app-insights-pulse.js) filled from the JSON at the end (ids only).
 * Styles: assets/css/app-insights-pulse.css.
 *
 * @var string $focus
 * @var string $today
 * @var string $team
 * @var string[] $team_options
 * @var string[] $dates
 * @var array<string,mixed> $view          insights_pulse_today_view()
 * @var string $today_html                 templates/app/insights-pulse-today.php, rendered (also by the refresh)
 * @var array<string,mixed> $heat          Pulse::heat()
 * @var array<string,array<string,int>> $counts  [date][category]
 * @var string $focus_label
 * @var string $focus_short
 * @var string $week_label
 * @var bool $focus_off                    the focus day is a day off
 * @var string[] $days_off                 short names of the weekdays off
 * @var array<string,string> $nav          prev, next, today
 * @var callable(string):string $day_url
 * @var array{people:array<int,array<string,mixed>>,lists:array<string,int[]>,profile:string} $data
 * @var array{url:string,nonce:string} $refresh
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup; numbers are cast to int; the JSON is wp_json_encode()d with JSON_HEX_TAG.
$cat_words = ['Office' => __('Office', 'workforce-one'), 'WFH' => __('WFH', 'workforce-one'), 'Leave' => __('Leave', 'workforce-one'), 'Business Trip' => __('Business trip', 'workforce-one'),
    'Other' => __('Other', 'workforce-one'), 'Absent' => __('Absent', 'workforce-one'), 'Not Set' => __('Not set', 'workforce-one')];
$cat_tone = ['Office' => 'office', 'WFH' => 'wfh', 'Leave' => 'leave', 'Business Trip' => 'trip', 'Other' => 'other', 'Absent' => 'bad', 'Not Set' => 'notset'];
$is_today = $focus === $today;
$day_word = static function (string $d) use ($today): string {
    return $d === $today ? __('Today', 'workforce-one') : date_i18n('D', strtotime($d));
};
$text = ['close' => __('Close', 'workforce-one'), 'none' => __('Nobody.', 'workforce-one'), 'more' => __('Show more', 'workforce-one'),
    /* translators: %d: minutes */ 'late' => __('+%d min', 'workforce-one'), /* translators: %s: time */ 'in' => __('signed in %s', 'workforce-one'),
    /* translators: %s: time */ 'starts' => __('starts %s', 'workforce-one'), 'next_day' => __('next day', 'workforce-one'),
    'error' => __('Could not refresh. Please try again.', 'workforce-one'), 'reload' => __('This page is old: reload it to refresh.', 'workforce-one'),
    'off' => __('Not available.', 'workforce-one'), 'new_day' => __('A new day has started: open today.', 'workforce-one'),
    'plan' => ['Office' => __('Office', 'workforce-one'), 'WFH' => __('WFH', 'workforce-one'), 'Leave' => __('Leave', 'workforce-one'), 'Business Trip' => __('Business trip', 'workforce-one'),
        'Other' => __('Other', 'workforce-one'), 'Absent' => __('Absent', 'workforce-one'), 'Not Set' => __('Not set', 'workforce-one')]];
?>
<div class="wfo-pulse" data-pulse<?php echo $is_today ? ' data-live="1"' : ''; ?> data-day="<?php echo esc_attr($focus); ?>" data-team="<?php echo esc_attr($team); ?>"
    data-url="<?php echo esc_url($refresh['url']); ?>" data-nonce="<?php echo esc_attr($refresh['nonce']); ?>">

    <nav class="wfo-pulse-datebar" aria-label="<?php esc_attr_e('Day', 'workforce-one'); ?>">
        <div class="wfo-pulse-daynav">
            <a class="wfo-pulse-arrow" href="<?php echo esc_url($nav['prev']); ?>" aria-label="<?php esc_attr_e('Previous day', 'workforce-one'); ?>"><?php echo Icons::svg('chevron', 18, 2.2); ?></a>
            <span class="wfo-pulse-daylabel"><b><span class="wfo-pulse-long"><?php echo esc_html($focus_label); ?></span><span class="wfo-pulse-short"><?php echo esc_html($focus_short); ?></span></b><small><?php echo esc_html(sprintf(/* translators: %s: dates of the week */ __('Week %s', 'workforce-one'), $week_label)); ?></small></span>
            <a class="wfo-pulse-arrow is-next" href="<?php echo esc_url($nav['next']); ?>" aria-label="<?php esc_attr_e('Next day', 'workforce-one'); ?>"><?php echo Icons::svg('chevron', 18, 2.2); ?></a>
        </div>
        <?php if (!$is_today): ?><a class="wfo-pulse-todaybtn" href="<?php echo esc_url($nav['today']); ?>"><?php esc_html_e('Today', 'workforce-one'); ?></a><?php endif; ?>
        <form method="get" class="wfo-pulse-team">
            <input type="hidden" name="ews_view" value="attendance-insights"><input type="hidden" name="focus_date" value="<?php echo esc_attr($focus); ?>">
            <label><?php echo Icons::svg('people', 16); ?><span class="screen-reader-text"><?php esc_html_e('Team', 'workforce-one'); ?></span>
                <select name="team" data-pulse-autosubmit><option value="all"><?php esc_html_e('All teams', 'workforce-one'); ?></option><?php foreach ($team_options as $t): ?><option value="<?php echo esc_attr($t); ?>" <?php selected($team, $t); ?>><?php echo esc_html($t); ?></option><?php endforeach; ?></select></label>
            <noscript><button type="submit"><?php esc_html_e('Show', 'workforce-one'); ?></button></noscript>
        </form>
    </nav>
    <?php if ($focus_off): ?><p class="wfo-pulse-offnote"><?php echo esc_html(sprintf(/* translators: %s: weekday, e.g. Fri */ __('%s is a day off.', 'workforce-one'), date_i18n('D', strtotime($focus)))); ?></p><?php endif; ?>

    <?php echo $today_html; // rendered templates/app/insights-pulse-today.php ?>
    <p class="screen-reader-text" aria-live="polite" data-pulse-said></p>

    <section class="wfo-pulse-card wfo-pulse-week" aria-labelledby="wfo-pulse-week-title">
        <div class="wfo-pulse-head"><div><h2 id="wfo-pulse-week-title"><?php esc_html_e('This week', 'workforce-one'); ?></h2>
            <p class="wfo-pulse-sub"><?php esc_html_e('Planned · darker means more people', 'workforce-one'); ?></p></div></div>
        <?php if (!$heat['rows']): ?>
        <p class="wfo-pulse-empty"><?php esc_html_e('Nobody is planned this week.', 'workforce-one'); ?></p>
        <?php else: ?>
        <div class="wfo-pulse-heatwrap">
        <table class="wfo-pulse-heat">
            <thead><tr><th scope="col"><span class="screen-reader-text"><?php esc_html_e('Category', 'workforce-one'); ?></span></th>
                <?php foreach ($dates as $d): ?><th scope="col" class="<?php echo $d === $focus ? 'is-focus' : ''; ?>"><a href="<?php echo esc_url($day_url($d)); ?>"<?php echo $d === $focus ? ' aria-current="date"' : ''; ?>><?php echo esc_html($day_word($d)); ?><small><?php echo esc_html(date_i18n('j M', strtotime($d))); ?></small></a></th><?php endforeach; ?>
                <th scope="col" class="is-total"><?php esc_html_e('Week', 'workforce-one'); ?></th></tr></thead>
            <tbody>
            <?php foreach ($heat['rows'] as $cat): ?>
            <tr><th scope="row"><span class="wfo-pulse-cat is-<?php echo esc_attr($cat_tone[$cat]); ?>"><i aria-hidden="true"></i><?php echo esc_html($cat_words[$cat]); ?></span></th>
                <?php foreach ($dates as $d): $n = (int) ($counts[$d][$cat] ?? 0); $lv = (int) ($heat['level'][$d][$cat] ?? 0); ?>
                <td class="<?php echo $d === $focus ? 'is-focus' : ''; ?>"><?php if ($n): ?><button type="button" class="wfo-pulse-cell is-<?php echo esc_attr($cat_tone[$cat]); ?> lv<?php echo $lv; ?>" data-pulse-list="cell:<?php echo esc_attr($d . ':' . $cat); ?>" data-pulse-title="<?php echo esc_attr($cat_words[$cat] . ' · ' . date_i18n('D j M', strtotime($d))); ?>" aria-label="<?php echo esc_attr($cat_words[$cat] . ', ' . date_i18n('D j M', strtotime($d)) . ': ' . $n); ?>"><?php echo $n; ?></button><?php else: ?><span class="wfo-pulse-cell is-zero">0</span><?php endif; ?></td>
                <?php endforeach; ?>
                <td class="is-total"><?php echo (int) $heat['row_total'][$cat]; ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <ul class="wfo-pulse-days">
            <?php foreach ($dates as $d): $tot = (int) ($heat['day_total'][$d] ?? 0); ?>
            <li class="<?php echo $d === $focus ? 'is-focus' : ''; ?>">
                <a class="wfo-pulse-dayname" href="<?php echo esc_url($day_url($d)); ?>"<?php echo $d === $focus ? ' aria-current="date"' : ''; ?>><b><?php echo esc_html($day_word($d)); ?></b><small><?php echo esc_html(date_i18n('j M', strtotime($d))); ?></small></a>
                <span class="wfo-pulse-stack" aria-hidden="true"><?php foreach ($heat['rows'] as $cat): $n = (int) ($counts[$d][$cat] ?? 0); if ($n): ?><i class="is-<?php echo esc_attr($cat_tone[$cat]); ?>" style="flex-grow:<?php echo $n; ?>"></i><?php endif; endforeach; ?></span>
                <span class="wfo-pulse-daytotal"><?php echo $tot; ?></span>
                <span class="wfo-pulse-daycats"><?php foreach ($heat['rows'] as $cat): $n = (int) ($counts[$d][$cat] ?? 0); if (!$n) continue; ?><button type="button" class="wfo-pulse-chip is-<?php echo esc_attr($cat_tone[$cat]); ?>" data-pulse-list="cell:<?php echo esc_attr($d . ':' . $cat); ?>" data-pulse-title="<?php echo esc_attr($cat_words[$cat] . ' · ' . date_i18n('D j M', strtotime($d))); ?>"><i aria-hidden="true"></i><?php echo esc_html($cat_words[$cat]); ?> <b><?php echo $n; ?></b></button><?php endforeach; ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <?php
        $notes = [];
        if ($days_off) $notes[] = sprintf(/* translators: %s: weekdays, e.g. "Fri, Sat" */ __('%s: days off.', 'workforce-one'), implode(', ', $days_off));
        $zero = array_values(array_intersect_key($cat_words, array_flip($heat['zero'])));
        if ($heat['rows'] && $zero) $notes[] = sprintf(/* translators: %s: categories */ __('Nobody planned this week: %s.', 'workforce-one'), implode(', ', $zero));
        if ($notes): ?><p class="wfo-pulse-hint"><?php echo esc_html(implode(' ', $notes)); ?></p><?php endif; ?>
    </section>

    <dialog class="wfo-sheet wfo-pulse-sheet" id="wfo-pulse-sheet" aria-labelledby="wfo-pulse-sheet-title">
        <div class="wfo-sheet-body">
            <div class="wfo-sheet-grip" aria-hidden="true"></div>
            <div class="wfo-sheet-head"><h2 id="wfo-pulse-sheet-title"><span data-pulse-sheet-title></span> <span class="wfo-pulse-count" data-pulse-sheet-count></span></h2>
                <button type="button" class="wfo-sheet-x" data-wfo-sheet-close aria-label="<?php esc_attr_e('Close', 'workforce-one'); ?>"><?php echo Icons::svg('close', 20, 2); ?></button></div>
            <p class="wfo-pulse-sub" data-pulse-sheet-sub><?php echo esc_html($focus_label); ?></p>
            <ul class="wfo-pulse-people" data-pulse-sheet-list></ul>
        </div>
    </dialog>
    <script type="application/json" id="wfo-pulse-data"><?php echo wp_json_encode($data + ['text' => $text], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?></script>
</div>
