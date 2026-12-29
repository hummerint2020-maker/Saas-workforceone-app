<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: Employee journey (3.31.222): the person's own first days, and their leaving once they were told (3.31.224). Their own steps, and nobody else.
 *
 * @var array<string,mixed> $me
 * @var array<string,mixed> $road
 * @var array{rows:list<array{0:string,1:string}>,note:string}|null $money   of a leaving
 * @var string $other_url   their first days, when they are leaving while those go on; '' = none
 * @var string $post_url
 * @var array<string,string> $owners
 * @var callable $day
 * @var callable $why
 * @var string $today
 */
if (!defined('ABSPATH')) exit;
$tab = '';
$from = 'person';
$say_who = $remind = false;
$bare = true;
$leave = $road['kind'] === 'leave';
$left = count(array_filter($road['steps'], function ($s) { return $s['state'] === 'open'; }));
$first = strtok($road['name'], ' ');
?>
<div class="wfo-jr">
    <?php include __DIR__ . '/journey-top.php'; ?>
    <section class="jr-hero" aria-labelledby="jr-hi"><h2 id="jr-hi"><?php echo esc_html(sprintf($leave ? /* translators: %s: a first name */ __('Thank you, %s', 'workforce-one') : /* translators: %s: a first name */ __('Welcome, %s', 'workforce-one'), $first)); ?></h2>
        <p><?php echo esc_html($leave ? sprintf(/* translators: %s: a day */ __('Your last day with us is %s.', 'workforce-one'), $day($road['anchor'])) : ($today < $road['anchor'] ? sprintf(/* translators: %s: a day */ __('Your first day is %s.', 'workforce-one'), $day($road['anchor'])) : __('Your first days with us.', 'workforce-one'))); ?><?php if (!$leave && $road['manager_name'] !== '') echo ' ' . esc_html(sprintf(/* translators: %s: a name */ __('Your manager is %s.', 'workforce-one'), $road['manager_name'])); ?></p></section>
    <section class="jr-part" aria-labelledby="jr-own"><h2 id="jr-own"><?php echo $left ? esc_html(sprintf(/* translators: %d: steps */ _n('%d step is left for you', '%d steps are left for you', $left, 'workforce-one'), $left)) : esc_html__('Your steps', 'workforce-one'); ?></h2>
        <?php if ($road['steps']): ?><ul class="jr-steps is-bare"><?php foreach ($road['steps'] as $s) include __DIR__ . '/journey-step.php'; ?></ul><?php endif; ?>
        <?php if (!$left): ?><p class="jr-none"><?php esc_html_e('Nothing is waiting for you. The rest is with your colleagues.', 'workforce-one'); ?></p><?php endif; ?>
        <?php include __DIR__ . '/journey-money.php'; ?>
        <?php if ($other_url !== ''): ?><p class="jr-row"><a href="<?php echo esc_url($other_url); ?>"><?php esc_html_e('The steps of your first days', 'workforce-one'); ?></a></p><?php endif; ?></section>
</div>
