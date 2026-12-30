<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * "Away on these days" on a leave waiting for a decision (3.31.226, docs/tasks/leave-limit.md; mockup docs/mockups/leave-limit/): who is on leave on the
 * days asked for, a count for each day with this leave in it, and the days over the limit. Only for the person who decides it. Nothing stops an approval: the
 * leave took its place when it was sent. Styles: assets/css/app-leave-limits.css.
 *
 * @var array<string,mixed> $ll  LimitBoard::build() with the departments' names
 * @var bool $ll_warned          the office minimum note above already says "you can still approve"
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup.
$ll_day = static function (string $d): string { return date_i18n('l j F', strtotime($d)); };
$ll_cols = array_keys($ll['days']);
$ll_n = count($ll_cols);
$ll_bad = $ll['over'] || $ll['others'] || $ll['closed'];
?>
<div class="wfo-ll-box">
<?php if ($ll['limit']): ?>
    <p class="wfo-ll-h"><b><?php esc_html_e('Away on these days', 'workforce-one'); ?></b><span><?php echo esc_html(($ll['limit']['department'] ? '' : __('Whole company', 'workforce-one') . ' · ') . sprintf(/* translators: %d: people */ __('Limit: %d a day', 'workforce-one'), $ll['limit']['places'])); ?></span></p>
    <div class="wfo-ll-grid" style="--ll-n:<?php echo (int) $ll_n; ?>" aria-hidden="true">
        <span></span><?php foreach ($ll_cols as $d): ?><span class="wfo-ll-d"><?php echo esc_html(date_i18n('D', strtotime($d))); ?><b><?php echo esc_html(date_i18n('j', strtotime($d))); ?></b></span><?php endforeach; ?>
        <?php foreach ($ll['rows'] as $i => $row): ?><span class="wfo-ll-n<?php echo $row['me'] ? ' is-me' : ''; ?>" style="grid-row:<?php echo (int) $i + 2; ?>" dir="auto"><?php echo esc_html($row['name']); ?></span><?php foreach ($row['bars'] as [$c, $w]): ?><span class="wfo-ll-bar<?php echo $row['me'] ? ' is-me' : ''; ?>" style="grid-row:<?php echo (int) $i + 2; ?>;grid-column:<?php echo (int) $c + 2; ?>/span <?php echo (int) $w; ?>"></span><?php endforeach; ?><?php endforeach; ?>
        <span class="wfo-ll-n is-sum"><?php esc_html_e('People away', 'workforce-one'); ?></span><?php foreach ($ll['days'] as $x): ?><span class="wfo-ll-c is-<?php echo esc_attr($x['state']); ?>"><?php echo esc_html(number_format_i18n($x['count'])); ?></span><?php endforeach; ?>
    </div>
    <ul class="screen-reader-text"><?php foreach ($ll['days'] as $d => $x): $on = []; foreach ($ll['rows'] as $row) if (!$row['me']) foreach ($row['bars'] as [$c, $w]) { $at = array_search($d, $ll_cols, true); if ($at >= $c && $at < $c + $w) $on[] = $row['name']; } ?><li><?php echo esc_html(sprintf(/* translators: 1: a day, 2: people away with this leave, 3: names */ __('%1$s: %2$d away with this leave. %3$s', 'workforce-one'), $ll_day($d), $x['count'], implode(is_rtl() ? '، ' : ', ', $on))); ?></li><?php endforeach; ?></ul>
    <?php if ($ll['more'] || $ll['total'] > $ll_n): ?><p class="wfo-ll-sum"><?php echo esc_html(implode(' · ', array_filter([
        $ll['more'] ? sprintf(/* translators: %d: more people */ _n('and %d more person', 'and %d more people', $ll['more'], 'workforce-one'), $ll['more']) : '',
        $ll['total'] > $ll_n ? sprintf(/* translators: 1: days shown, 2: all the days */ __('%1$d of %2$d days', 'workforce-one'), $ll_n, $ll['total']) : '']))); ?></p><?php endif; ?>
<?php endif; ?>
<?php if ($ll_bad): ?>
    <div class="wfo-ll-note is-over"><?php echo Icons::svg('alert', 17, 2.2); ?><div>
        <?php foreach (array_slice($ll['over'], 0, 2) as $o): ?><p><?php echo esc_html(sprintf(/* translators: 1: a day, 2: people away with this leave, 3: the most allowed */ __('%1$s is over the limit: %2$d away, %3$d allowed.', 'workforce-one'), $ll_day($o['day']), $o['count'], $o['places'])); ?></p><?php endforeach; ?>
        <?php $n = count($ll['over']) - 2; if ($n > 0): ?><p><?php echo esc_html(sprintf(/* translators: %d: more days */ _n('and %d more day', 'and %d more days', $n, 'workforce-one'), $n)); ?></p><?php endif; ?>
        <?php foreach ($ll['others'] as $o): ?><p><?php echo esc_html(sprintf(/* translators: 1: department or "Whole company", 2: a day, 3: people away with this leave, 4: the most allowed */ __('%1$s, %2$s: %3$d away, %4$d allowed.', 'workforce-one'), $o['who'], $ll_day($o['day']), $o['count'], $o['places'])); ?></p><?php endforeach; ?>
        <?php foreach ($ll['closed'] as $c): ?><p><?php echo esc_html(sprintf(/* translators: %s: the reason */ __('These days are closed for leave now: %s.', 'workforce-one'), $c['name'])); ?></p><?php endforeach; ?>
        <?php if (($ll['limit']['stop'] ?? true) || $ll['closed']): ?><p><?php esc_html_e('This request took its place when it was sent, so you can still approve.', 'workforce-one'); ?></p>
        <?php elseif (empty($ll_warned)): ?><p><?php esc_html_e('This is only a warning; you can still approve.', 'workforce-one'); ?></p><?php endif; ?>
    </div></div>
<?php elseif ($ll['last'] !== ''): ?>
    <div class="wfo-ll-note"><?php echo Icons::svg('alert', 17, 2.2); ?><div><p><?php echo esc_html(sprintf(/* translators: %s: a day */ __('With this leave, %s is full.', 'workforce-one'), $ll_day($ll['last']))); ?></p></div></div>
<?php endif; ?>
</div>
