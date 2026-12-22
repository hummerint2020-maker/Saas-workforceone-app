<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Announcements (3.31.205): one announcement in full, as its reader sees it; $preview: before it is sent.
 *
 * @var array<string,mixed> $an   announce_view() with its files
 * @var bool $preview
 * @var string $post_url
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
?>
<article class="an-card an-full"<?php echo $preview ? '' : ' data-announcement="' . (int) $an['id'] . '"'; ?>>
    <?php if ($an['photo']): ?><a class="an-ban" href="<?php echo esc_url($an['photo']['url']); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url($an['photo']['url']); ?>" alt="<?php echo esc_attr(sprintf(/* translators: %s: file name */ __('Photo: %s', 'workforce-one'), $an['photo']['name'])); ?>"></a><?php endif; ?>
    <?php if ($an['important']): ?><span class="an-tag"><?php echo Icons::svg('alert', 14, 2.2); ?><?php echo esc_html($an['confirmed'] === '' ? __('Important · needs your OK', 'workforce-one') : __('Important', 'workforce-one')); ?></span><?php endif; ?>
    <h1 dir="auto" tabindex="-1" id="wfo-an-title"><?php echo esc_html($an['title']); ?></h1>
    <?php include __DIR__ . '/announcement-by.php'; ?>
    <?php if ($an['changed']): ?><p class="an-changed"><?php echo Icons::svg('history', 16, 2); ?><?php esc_html_e('The text was changed after it was first sent.', 'workforce-one'); ?></p><?php endif; ?>
    <div class="an-text" dir="auto"><?php echo wp_kses_post(make_clickable(wpautop(esc_html($an['body'])))); ?></div>
    <?php if ($an['pdf']): ?><a class="an-file" href="<?php echo esc_url($an['pdf']['url']); ?>" target="_blank" rel="noopener"><span class="an-pdf" aria-hidden="true">PDF</span><span><b dir="auto"><?php echo esc_html($an['pdf']['name']); ?></b><small><?php echo esc_html($an['pdf']['size']); ?></small></span><em><?php esc_html_e('Open the file', 'workforce-one'); ?></em></a><?php endif; ?>
    <?php if ($an['important'] && $an['confirmed'] !== ''): ?>
    <p class="an-done"><?php echo Icons::svg('check', 18, 2.4); ?><?php echo esc_html(sprintf(/* translators: %s: day and time */ __('You confirmed it: %s', 'workforce-one'), $an['confirmed'])); ?></p>
    <?php elseif ($an['important']): ?>
    <form class="an-ok" method="post" action="<?php echo esc_url($post_url); ?>">
        <p><b><?php esc_html_e('Have you read it?', 'workforce-one'); ?></b><small><?php echo esc_html(sprintf(/* translators: %s: the writer's name */ __('%s sees who confirmed, and when.', 'workforce-one'), $an['by']) . ($an['confirm_by'] !== '' ? ' ' . ($an['late'] ? sprintf(/* translators: %s: a day */ __('Late: it was due by %s', 'workforce-one'), $an['confirm_by']) : sprintf(/* translators: %s: a day */ __('Confirm by %s', 'workforce-one'), $an['confirm_by'])) : '')); ?></small></p>
        <?php if (!$preview): wp_nonce_field('ews_announce_confirm_' . $an['id'], '_wpnonce', false); ?><input type="hidden" name="action" value="ews_announce_confirm"><input type="hidden" name="ann" value="<?php echo (int) $an['id']; ?>"><input type="hidden" name="round" value="<?php echo (int) $an['round']; ?>"><input type="hidden" name="version" value="<?php echo (int) $an['version']; ?>"><?php endif; ?>
        <button type="submit" class="an-pri an-green"<?php echo $preview ? ' disabled' : ''; ?>><?php echo Icons::svg('check', 18, 2.4); ?><?php esc_html_e('I have read and understood it', 'workforce-one'); ?></button>
    </form>
    <?php endif; ?>
</article>
