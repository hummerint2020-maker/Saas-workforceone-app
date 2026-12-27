<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: Employee journey (3.31.222): the new colleague's own first days: their steps only.
 *
 * @var array<string,mixed> $me
 * @var array<string,mixed> $road
 * @var string $today
 * @var string $post_url
 * @var array<string,string> $owners
 * @var callable $day
 */
if (!defined('ABSPATH')) exit;
$tab = '';
$from = 'person';
$say_who = $remind = false;
$left = count(array_filter($road['steps'], function ($s) { return $s['state'] === 'open'; }));
?>
<div class="wfo-jr is-narrow">
    <?php include __DIR__ . '/journey-top.php'; ?>
    <section class="jr-card jr-hello" aria-labelledby="jr-hi"><h2 id="jr-hi"><?php echo esc_html(sprintf(/* translators: %s: a first name */ __('Welcome, %s', 'workforce-one'), strtok($road['name'], ' '))); ?></h2>
        <p><?php echo esc_html($today < $road['anchor'] ? sprintf(/* translators: %s: a day */ __('Your first day is %s.', 'workforce-one'), $day($road['anchor'])) : __('Your first days with us.', 'workforce-one')); ?><?php if ($road['manager_name'] !== '') echo ' ' . esc_html(sprintf(/* translators: %s: a name */ __('Your manager is %s.', 'workforce-one'), $road['manager_name'])); ?></p></section>
    <section class="jr-card" aria-labelledby="jr-own"><h2 id="jr-own"><?php esc_html_e('Your steps', 'workforce-one'); ?> <i><?php echo esc_html(number_format_i18n($left)); ?></i></h2>
        <?php if ($road['steps']): ?><ul class="jr-steps"><?php foreach ($road['steps'] as $s) include __DIR__ . '/journey-step.php'; ?></ul><?php endif; ?>
        <?php if (!$left): ?><p class="jr-none"><?php esc_html_e('Nothing is waiting for you. The rest is with your colleagues.', 'workforce-one'); ?></p><?php endif; ?></section>
</div>
