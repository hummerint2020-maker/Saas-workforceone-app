<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: Employee journey (3.31.222): those who finished or declined, the last hundred. HR only.
 *
 * @var array<string,mixed> $me
 * @var list<array{name:string,job:string,url:string,at:string,how:string}> $list
 * @var int $keep
 */
if (!defined('ABSPATH')) exit;
$tab = 'past';
?>
<div class="wfo-jr is-narrow">
    <?php include __DIR__ . '/journey-top.php'; ?>
    <section class="jr-card" aria-labelledby="jr-past"><h2 id="jr-past"><?php esc_html_e('Finished', 'workforce-one'); ?></h2>
        <?php if ($list): ?><ul class="jr-lines"><?php foreach ($list as $p): ?><li><a class="jr-tx" href="<?php echo esc_url($p['url']); ?>"><b dir="auto"><?php echo esc_html($p['name']); ?></b><small><?php echo esc_html(implode(' · ', array_filter([$p['job'], $p['how'], $p['at']]))); ?></small></a></li><?php endforeach; ?></ul>
        <?php else: ?><p class="jr-none"><?php esc_html_e('Nobody yet.', 'workforce-one'); ?></p><?php endif; ?>
        <p class="jr-hint"><?php echo esc_html(sprintf(/* translators: %d: months */ _n('Someone who declined, or whose leaving was taken back, is deleted after %d month.', 'Someone who declined, or whose leaving was taken back, is deleted after %d months.', $keep, 'workforce-one'), $keep)); ?></p></section>
</div>
