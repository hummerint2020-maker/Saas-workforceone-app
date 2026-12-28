<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: the Dashboard's line about someone's first or last days (3.31.222): how many steps wait, and the way to them. No name.
 *
 * @var array{own:int,due:int,late:int} $n
 * @var bool $leave   a leaving is among them: the words must not say so, nor that it is about new colleagues
 * @var string $url
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$t = [];
/* translators: %d: how many steps */
if ($leave) $t[] = sprintf(_n('%d step is with you.', '%d steps are with you.', array_sum($n), 'workforce-one'), array_sum($n));
/* translators: %d: how many steps */
elseif ($n['due'] + $n['late']) $t[] = sprintf(_n('%d step for a new colleague is with you.', '%d steps for new colleagues are with you.', $n['due'] + $n['late'], 'workforce-one'), $n['due'] + $n['late']);
/* translators: %d: how many steps */
if ($n['late']) $t[] = sprintf(_n('%d is late.', '%d are late.', $n['late'], 'workforce-one'), $n['late']);
/* translators: %d: how many steps */
if ($n['own'] && !$leave) $t[] = sprintf(_n('%d step is yours in your first days.', '%d steps are yours in your first days.', $n['own'], 'workforce-one'), $n['own']);
?>
<a class="wfo-jr-home" href="<?php echo esc_url($url); ?>"><span aria-hidden="true"><?php echo Icons::svg('people', 20); ?></span><span><b><?php echo $leave ? esc_html__('Employee journey', 'workforce-one') : ($n['own'] && !($n['due'] + $n['late']) ? esc_html__('Your first days', 'workforce-one') : esc_html__('New colleagues', 'workforce-one')); ?></b><small><?php echo esc_html(implode(' ', $t)); ?></small></span><?php echo Icons::svg('chevron', 18, 2); ?></a>
