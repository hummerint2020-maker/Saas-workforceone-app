<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Announcements (3.31.205): one important announcement waiting for its reader's confirmation, on the Dashboard ($home) and on top of
 * the Announcements page. Styles: assets/css/app-announcements.css.
 *
 * @var array<string,mixed> $an   announce_view()
 * @var bool $home
 * @var int $more                 how many others wait (Dashboard)
 * @var string $list_url
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
?>
<article class="wfo-an-imp"<?php echo $home ? ' data-home-announcement' : ''; ?>>
    <span class="an-tag"><?php echo Icons::svg('alert', 14, 2.2); ?><?php esc_html_e('Important', 'workforce-one'); ?></span>
    <h3 dir="auto"><?php echo esc_html($an['title']); ?></h3>
    <?php if (!$home): ?><p dir="auto"><?php echo esc_html($an['excerpt']); ?></p><?php endif; ?>
    <?php include __DIR__ . '/announcement-by.php'; ?>
    <div class="an-act">
        <?php if ($home && $more > 0): ?><a class="an-due" href="<?php echo esc_url($list_url); ?>"><?php echo esc_html(sprintf(/* translators: %s: number of announcements */ _n('and %s more', 'and %s more', $more, 'workforce-one'), number_format_i18n($more))); ?></a>
        <?php elseif ($an['confirm_by'] !== ''): ?><span class="an-due<?php echo $an['late'] ? ' is-late' : ''; ?>"><?php echo esc_html($an['late'] ? sprintf(/* translators: %s: a day */ __('Late: it was due by %s', 'workforce-one'), $an['confirm_by']) : sprintf(/* translators: %s: a day */ __('Confirm by %s', 'workforce-one'), $an['confirm_by'])); ?></span><?php endif; ?>
        <a class="an-pri" href="<?php echo esc_url($an['url']); ?>"><?php echo $home ? esc_html__('Read it', 'workforce-one') : esc_html__('Read and confirm', 'workforce-one'); ?></a>
    </div>
</article>
