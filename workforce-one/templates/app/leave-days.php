<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * The days chosen in the leave form (3.31.226, docs/tasks/leave-limit.md; mockup docs/mockups/leave-limit/): free, full or closed. For the employee: no name
 * and no number of people. Styles: assets/css/app-leave-limits.css; script: assets/js/leave-limits.js.
 *
 * @var array{days:array<string,string>,free:int,stop:bool,full:array{day:string,company:bool}|null,closed:array{name:string,from:string,to:string,open:list<int>}|null,nearest:array{start:string,end:string}|null,count:int} $strip
 * @var string[] $open     the leave types that may still be asked for on the closed days
 * @var callable $range    range(first, last): "17 – 21 January"
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup.
$words = ['free' => __('Available', 'workforce-one'), 'full' => __('Full', 'workforce-one'), 'closed' => __('Closed', 'workforce-one')];
$total = count($strip['days']);
// A week is shown whole; of a longer leave only the days that stop it.
$tiles = $total <= 7 ? $strip['days'] : array_filter($strip['days'], static function ($s) { return $s !== 'free'; });
$more = max(0, count($tiles) - 7);
$tiles = array_slice($tiles, 0, 7, true);
?>
<?php if ($total > 7): ?><p class="wfo-ll-sum"><?php echo esc_html(sprintf(/* translators: 1: free days, 2: days of the leave */ __('%1$d of %2$d days are available', 'workforce-one'), $strip['free'], $total)); ?></p><?php endif; ?>
<?php if ($tiles): ?><ul class="wfo-ll-days"><?php foreach ($tiles as $day => $state): $ts = strtotime($day); ?><li class="is-<?php echo esc_attr($state); ?>"><span><?php echo esc_html(date_i18n('D', $ts)); ?></span><b><?php echo esc_html(date_i18n('j', $ts)); ?></b><i><?php echo esc_html($words[$state]); ?></i></li><?php endforeach; ?></ul><?php endif; ?>
<?php if ($more): ?><p class="wfo-ll-sum"><?php echo esc_html(sprintf(/* translators: %d: more days */ _n('and %d more day', 'and %d more days', $more, 'workforce-one'), $more)); ?></p><?php endif; ?>
<?php if ($strip['closed']): ?>
<div class="wfo-ll-msg is-closed"><?php echo Icons::svg('lock', 18, 2.2); ?><div><strong><?php esc_html_e('These days are closed for leave', 'workforce-one'); ?></strong><?php echo esc_html($strip['closed']['name'] . (is_rtl() ? '، ' : ', ') . $range($strip['closed']['from'], $strip['closed']['to']) . '.'); ?><?php if ($open): ?> <?php echo esc_html(sprintf(/* translators: %s: leave types */ __('You can still ask for: %s.', 'workforce-one'), implode(is_rtl() ? '، ' : ', ', $open))); ?><?php endif; ?></div></div>
<?php endif; ?>
<?php if ($strip['full']): ?>
<div class="wfo-ll-msg"><?php echo Icons::svg('alert', 18, 2.2); ?><div><strong><?php echo esc_html(sprintf(/* translators: %s: a day, e.g. Tuesday 12 January */ __('%s is full', 'workforce-one'), date_i18n('l j F', strtotime($strip['full']['day'])))); ?></strong><?php echo esc_html($strip['full']['company'] ? __('The most people away on that day has been reached. Choose other days.', 'workforce-one') : __('Your department has reached the most people away on that day. Choose other days.', 'workforce-one')); ?></div></div>
<?php endif; ?>
<?php if ($strip['nearest']): ?>
<div class="wfo-ll-pick"><span><?php echo esc_html($strip['count'] === 1 ? __('Nearest free day:', 'workforce-one') : sprintf(/* translators: %d: number of days */ _n('Nearest %d free day:', 'Nearest %d free days:', $strip['count'], 'workforce-one'), $strip['count'])); ?></span><button type="button" data-ll-take data-start="<?php echo esc_attr($strip['nearest']['start']); ?>" data-end="<?php echo esc_attr($strip['nearest']['end']); ?>" dir="auto"><?php echo esc_html($range($strip['nearest']['start'], $strip['nearest']['end'])); ?></button></div>
<?php endif; ?>
