<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Announcements (3.31.205): what the page starts with: the message after an action, and for whoever may write, the two tabs and
 * "New announcement". Others see neither.
 *
 * @var array{type:string,text:string}|null $notice
 * @var string $level      all | team | '' (a reader)
 * @var bool $manage       may change the times of, pause or cancel anyone's
 * @var string $tab_on     you | sent | '' (no tabs: a page inside)
 * @var string $list_url
 * @var string $sent_url
 * @var string $new_url
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
?>
<?php if ($notice): ?><p class="an-notice is-<?php echo esc_attr($notice['type']); ?>" role="<?php echo $notice['type'] === 'error' ? 'alert' : 'status'; ?>"><?php echo Icons::svg($notice['type'] === 'error' ? 'alert' : 'check', 18, 2.2); ?><span><?php echo esc_html($notice['text']); ?></span></p><?php endif; ?>
<?php if (($level !== '' || $manage) && $tab_on !== ''): ?>
<div class="an-hd">
    <?php if (($reader ?? true)): ?><nav class="an-tabs" aria-label="<?php esc_attr_e('Announcements', 'workforce-one'); ?>"><a href="<?php echo esc_url($list_url); ?>"<?php echo $tab_on === 'you' ? ' class="is-on" aria-current="page"' : ''; ?>><?php esc_html_e('For you', 'workforce-one'); ?></a><a href="<?php echo esc_url($sent_url); ?>"<?php echo $tab_on === 'sent' ? ' class="is-on" aria-current="page"' : ''; ?>><?php echo $level === 'all' || $manage ? esc_html_x('Sent', 'announcements tab', 'workforce-one') : esc_html__('Sent by you', 'workforce-one'); ?></a></nav><?php endif; ?>
    <?php if ($level !== ''): ?><a class="an-pri" href="<?php echo esc_url($new_url); ?>"><?php echo Icons::svg('plus', 16, 2.4); ?><span><?php esc_html_e('New announcement', 'workforce-one'); ?></span></a><?php endif; ?>
</div>
<?php endif; ?>
