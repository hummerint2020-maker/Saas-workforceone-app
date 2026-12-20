<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Attendance Insights, Pulse (3.31.195): the day's ring, statuses and arrival chart. Rendered by the page and again by the
 * refresh (admin-post.php?action=ews_insights_today), so both show the same. Every number is a button whose
 * data-pulse-list names its list (assets/js/app-insights-pulse.js). Styles: assets/css/app-insights-pulse.css.
 *
 * @var array{mode:string,ring:array{total:int,signed_in:int,parts:array<string,int[]>},bars:list<array<string,mixed>>,
 *   statuses:array{shown:array<string,int>,zero:list<string>},lists:array<string,int[]>,holiday:string,updated:string} $view
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup; numbers are cast to int.
$words = ['Present' => __('On time', 'workforce-one'), 'Late' => __('Late', 'workforce-one'), 'Pending' => __('Not signed in yet', 'workforce-one'),
    'Absent' => __('Absent', 'workforce-one'), 'Other' => __('Other (expected, e.g. a trip)', 'workforce-one'), 'Leave' => __('On leave', 'workforce-one'),
    'Missing' => __('No sign-out after the shift', 'workforce-one')];
$tone = ['Present' => 'ok', 'Late' => 'late', 'Pending' => 'wait', 'Absent' => 'bad', 'Other' => 'other', 'Leave' => 'leave', 'Missing' => 'missing'];
$mode = $view['mode'];
$ring = $view['ring'];
$total = (int) $ring['total'];
?>
<div class="wfo-pulse-today" data-pulse-today>
<section class="wfo-pulse-card wfo-pulse-day" aria-labelledby="wfo-pulse-day-title">
    <div class="wfo-pulse-head">
        <div><h2 id="wfo-pulse-day-title"><?php echo $mode === 'today' ? esc_html__('Today', 'workforce-one') : ($mode === 'past' ? esc_html__('The day', 'workforce-one') : esc_html__('Planned for the day', 'workforce-one')); ?></h2>
            <p class="wfo-pulse-sub"><?php
            if ($mode === 'today') echo esc_html(sprintf(/* translators: %s: time, e.g. 10:30 */ __('Updated %s', 'workforce-one'), $view['updated']));
            elseif ($mode === 'past') esc_html_e('Final: how the day ended', 'workforce-one');
            else esc_html_e('The ring and the chart start on the day itself', 'workforce-one');
            ?></p></div>
        <?php if ($mode === 'today'): ?><button type="button" class="wfo-pulse-refresh" data-pulse-refresh><?php echo Icons::svg('refresh', 16, 2); ?><span><?php esc_html_e('Refresh', 'workforce-one'); ?></span></button><?php endif; ?>
    </div>
    <?php if ($view['holiday'] !== '' && $total === 0): ?>
    <p class="wfo-pulse-empty"><?php echo Icons::svg('sun', 20); ?><span><?php echo esc_html(sprintf(/* translators: %s: holiday name */ __('Company holiday: %s', 'workforce-one'), $view['holiday'])); ?></span></p>
    <?php elseif ($total === 0): ?>
    <p class="wfo-pulse-empty"><?php echo Icons::svg('calendar', 20); ?><span><?php esc_html_e('Nobody is expected to sign in on this day.', 'workforce-one'); ?></span></p>
    <?php elseif ($mode === 'future'): ?>
    <p class="wfo-pulse-big"><b><?php echo (int) $total; ?></b><span><?php esc_html_e('expected to sign in', 'workforce-one'); ?></span></p>
    <?php else: ?>
    <div class="wfo-pulse-ringrow">
        <div class="wfo-pulse-ring">
            <svg viewBox="0 0 120 120" aria-hidden="true" focusable="false"><circle class="wfo-pulse-track" cx="60" cy="60" r="50"/><?php
            $c = 2 * M_PI * 50; $at = 0.0;
            foreach (['Present', 'Late', 'Absent', 'Other', 'Pending'] as $k) {
                $n = count($ring['parts'][$k]);
                if (!$n) continue;
                $len = $c * $n / $total;
                printf('<circle class="wfo-pulse-seg is-%s" cx="60" cy="60" r="50" stroke-dasharray="%.2F %.2F" stroke-dashoffset="%.2F" data-pulse-list="st:%s" data-pulse-title="%s"/>',
                    esc_attr($tone[$k]), $len, $c, -$at, esc_attr($k), esc_attr($words[$k]));
                $at += $len;
            }
            ?></svg>
            <div class="wfo-pulse-ringtext"><b><?php echo (int) $ring['signed_in']; ?></b><span><?php echo esc_html(sprintf(/* translators: %d: people expected to sign in */ __('of %d signed in', 'workforce-one'), $total)); ?></span></div>
        </div>
        <ul class="wfo-pulse-statuses">
            <?php foreach ($view['statuses']['shown'] as $k => $n): ?>
            <li><button type="button" class="wfo-pulse-st is-<?php echo esc_attr($tone[$k]); ?>" data-pulse-list="st:<?php echo esc_attr($k); ?>" data-pulse-title="<?php echo esc_attr($words[$k]); ?>" aria-haspopup="dialog"><i aria-hidden="true"></i><span><?php echo esc_html($words[$k]); ?></span><b><?php echo (int) $n; ?></b></button></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php
    $none = array_values(array_intersect_key($words, array_flip(array_intersect($view['statuses']['zero'], ['Late', 'Pending', 'Absent', 'Missing']))));
    if ($none): ?><p class="wfo-pulse-none"><?php echo esc_html(sprintf(/* translators: %s: list of statuses with nobody, e.g. "Absent · No sign-out" */ __('None: %s', 'workforce-one'), implode(' · ', $none))); ?></p><?php endif; ?>
    <?php endif; ?>
</section>

<?php if ($mode !== 'future' && $total > 0): ?>
<section class="wfo-pulse-card wfo-pulse-arrive" aria-labelledby="wfo-pulse-arrive-title">
    <div class="wfo-pulse-head"><div><h2 id="wfo-pulse-arrive-title"><?php esc_html_e('When people arrived', 'workforce-one'); ?></h2>
        <p class="wfo-pulse-sub"><?php esc_html_e('Sign-ins every 30 minutes · on time in green, late in orange (by each person\'s shift)', 'workforce-one'); ?></p></div></div>
    <?php
    $pending = $mode === 'today' ? count($ring['parts']['Pending']) : 0;
    $max = $pending;
    foreach ($view['bars'] as $b) $max = max($max, count($b['on_time']) + count($b['late']));
    if (!$view['bars'] && !$pending): ?>
    <p class="wfo-pulse-empty"><?php esc_html_e('Nobody has signed in yet.', 'workforce-one'); ?></p>
    <?php else: ?>
    <div class="wfo-pulse-bars<?php echo count($view['bars']) + ($pending ? 1 : 0) > 8 ? ' is-dense' : ''; ?>" role="group" aria-label="<?php esc_attr_e('Sign-ins every 30 minutes', 'workforce-one'); ?>">
        <?php foreach ($view['bars'] as $b):
            $on = count($b['on_time']); $lt = count($b['late']); $all = $on + $lt;
            $to = \WorkforceOne\Attendance\Pulse::label((int) $b['to'])['time'];
            $label = $b['edge'] === 'before' ? sprintf(/* translators: %s: time */ __('before %s', 'workforce-one'), $b['label']) : $b['label'] . ($b['day'] > 0 ? ' +1' : '');
            if ($b['edge'] === 'after') $label = sprintf(/* translators: %s: time */ __('from %s', 'workforce-one'), $b['label']);
            $shown = $b['edge'] === 'before' ? '‹ ' . $b['label'] : ($b['edge'] === 'after' ? $b['label'] . ' ›' : $label);
            $aria = $b['edge'] !== null ? $label : $b['label'] . '–' . $to;
            $aria .= ': ' . sprintf(/* translators: 1: people on time, 2: people late */ __('%1$d on time, %2$d late', 'workforce-one'), $on, $lt);
        ?>
        <button type="button" class="wfo-pulse-bar<?php echo $all ? '' : ' is-empty'; ?>" <?php echo $all ? '' : 'disabled'; ?> data-pulse-list="bar:<?php echo (int) $b['from']; ?>" data-pulse-title="<?php echo esc_attr($label); ?>" aria-label="<?php echo esc_attr($aria); ?>">
            <span class="wfo-pulse-col" style="--h:<?php echo $max ? sprintf('%.3F', $all / $max) : 0; ?>"><i class="is-late" style="flex-grow:<?php echo (int) $lt; ?>"></i><i class="is-ok" style="flex-grow:<?php echo (int) $on; ?>"></i></span>
            <small><?php echo esc_html($shown); ?></small>
        </button>
        <?php endforeach; ?>
        <?php if ($pending): ?>
        <button type="button" class="wfo-pulse-bar is-pending" data-pulse-list="st:Pending" data-pulse-title="<?php echo esc_attr($words['Pending']); ?>" aria-label="<?php echo esc_attr(sprintf(/* translators: %d: people */ __('%d still expected', 'workforce-one'), $pending)); ?>">
            <span class="wfo-pulse-col" style="--h:<?php echo sprintf('%.3F', $pending / $max); ?>"><i class="is-wait" style="flex-grow:1"></i></span>
            <small><?php esc_html_e('Not yet', 'workforce-one'); ?></small>
        </button>
        <?php endif; ?>
    </div>
    <p class="wfo-pulse-hint"><?php echo $pending ? esc_html(sprintf(/* translators: %d: people */ __('Striped: %d still expected. Tap a bar to see who.', 'workforce-one'), $pending)) : esc_html__('Tap a bar to see who.', 'workforce-one'); ?></p>
    <?php endif; ?>
</section>
<?php endif; ?>
</div>
