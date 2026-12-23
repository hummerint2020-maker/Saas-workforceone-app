<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Announcements (3.31.205): a draft as its readers will see it.
 *
 * @var array<string,mixed> $an
 * @var string $back_url
 * @var string $next_url
 * @var string $post_url
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
?>
<div class="wfo-an is-narrow">
    <a class="an-back" href="<?php echo esc_url($back_url); ?>"><?php echo Icons::svg('chevron', 16, 2.2); ?><?php esc_html_e('New announcement', 'workforce-one'); ?></a>
    <p class="an-notice is-info"><?php echo Icons::svg('alert', 18, 2.2); ?><span><?php esc_html_e('This is how it will look. It has not been sent.', 'workforce-one'); ?></span></p>
    <?php $preview = true; include __DIR__ . '/announcement.php'; ?>
    <div class="an-two"><a class="an-gh" href="<?php echo esc_url($back_url); ?>"><?php esc_html_e('Back', 'workforce-one'); ?></a><a class="an-pri" href="<?php echo esc_url($next_url); ?>"><?php esc_html_e('Next', 'workforce-one'); ?></a></div>
</div>
