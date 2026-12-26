<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: Announcements (3.31.205, docs/tasks/announcements.md; mockups docs/mockups/announcements/): what I was sent. With one
 * open it is beside the list on a wide screen, and alone on a phone. No announcement opens by itself: opening one is what reads it.
 *
 * @var array<string,mixed>|null $open   the one open
 * @var string $gone                     why the one asked for cannot be opened ('' = it can, or none was asked for)
 * @var string $filter                   '' | unread | important
 * @var int $unread
 * @var array<int,array<string,mixed>> $waiting  important ones to confirm
 * @var array<int,array<string,mixed>> $rows     the rest, newest first
 * @var array<string,string> $filters
 * @var string $older_url
 * @var string $newer_url
 * @var array{type:string,text:string}|null $notice
 * @var string $level
 * @var string $post_url
 * @var string $list_url
 * @var string $sent_url
 * @var string $new_url
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$tab_on = 'you';
$labels = ['' => __('All', 'workforce-one'), 'unread' => $unread ? sprintf(/* translators: %s: number of announcements */ __('Unread · %s', 'workforce-one'), number_format_i18n($unread)) : __('Unread', 'workforce-one'), 'important' => __('Important', 'workforce-one')];
?>
<div class="wfo-an wfo-an-two<?php echo $open || $gone !== '' ? ' has-open' : ''; ?>">
    <div class="an-list">
        <?php include __DIR__ . '/announcements-top.php'; ?>
        <nav class="an-chips" aria-label="<?php esc_attr_e('Show', 'workforce-one'); ?>"><?php foreach ($filters as $k => $u): ?><a href="<?php echo esc_url($u); ?>"<?php echo $filter === $k ? ' class="is-on" aria-current="true"' : ''; ?>><?php echo esc_html($labels[$k]); ?></a><?php endforeach; ?></nav>
        <?php if ($waiting): ?>
        <h2><?php esc_html_e('Needs your OK', 'workforce-one'); ?> <i><?php echo esc_html(number_format_i18n(count($waiting))); ?></i></h2>
        <?php foreach ($waiting as $an): $home = false; $more = 0; include __DIR__ . '/announcement-card.php'; endforeach; ?>
        <?php endif; ?>
        <?php if ($rows): ?>
        <h2><?php $waiting || $filter !== '' ? esc_html_e('Latest', 'workforce-one') : esc_html_e('Announcements', 'workforce-one'); ?></h2>
        <div class="an-card an-rows">
            <?php foreach ($rows as $r): ?>
            <a class="an-row<?php echo $r['opened'] ? '' : ' is-new'; ?><?php echo $open && $open['id'] === $r['id'] ? ' is-sel' : ''; ?>" href="<?php echo esc_url($r['url']); ?>"<?php echo $open && $open['id'] === $r['id'] ? ' aria-current="true"' : ''; ?>>
                <span class="an-dot"></span>
                <span class="an-tx"><b dir="auto"><?php if (!$r['opened']): ?><span class="screen-reader-text"><?php esc_html_e('Unread:', 'workforce-one'); ?> </span><?php endif; ?><?php echo esc_html($r['title']); ?></b><span class="an-ex" dir="auto"><?php echo esc_html($r['excerpt']); ?></span>
                <small><?php echo esc_html($r['by'] . ' · ' . $r['when']); ?><?php if ($r['important']): ?> · <em><?php echo $r['confirmed'] !== '' ? esc_html__('Important, confirmed', 'workforce-one') : esc_html__('Important', 'workforce-one'); ?></em><?php endif; ?><?php if ($r['pdf']): ?> · PDF<?php endif; ?></small></span>
                <?php if ($r['photo']): ?><span class="an-th"><img src="<?php echo esc_url($r['photo']['thumb']); ?>" alt="" loading="lazy"></span><?php endif; ?>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if (!$rows && !$waiting): ?><div class="an-card an-empty"><?php echo Icons::svg('megaphone', 30, 1.8); ?><b><?php echo $filter === 'unread' ? esc_html__('You have read everything', 'workforce-one') : ($filter === 'important' ? esc_html__('No important announcements', 'workforce-one') : esc_html__('No announcements yet', 'workforce-one')); ?></b><small><?php esc_html_e('News from the company and from your manager appears here.', 'workforce-one'); ?></small></div><?php endif; ?>
        <?php if ($older_url !== '' || $newer_url !== ''): ?><p class="an-pages"><?php if ($newer_url !== ''): ?><a class="an-gh" href="<?php echo esc_url($newer_url); ?>"><?php esc_html_e('Show newer', 'workforce-one'); ?></a><?php endif; ?><?php if ($older_url !== ''): ?><a class="an-gh" href="<?php echo esc_url($older_url); ?>"><?php esc_html_e('Show older', 'workforce-one'); ?></a><?php endif; ?></p><?php endif; ?>
    </div>
    <div class="an-open">
        <?php if ($open || $gone !== ''): ?><a class="an-back" href="<?php echo esc_url($list_url); ?>"><?php echo Icons::svg('chevron', 16, 2.2); ?><?php esc_html_e('Announcements', 'workforce-one'); ?></a><?php endif; ?>
        <?php if ($open || $gone !== ''): ?><div class="an-only-phone"><?php $tab_on = ''; include __DIR__ . '/announcements-top.php'; ?></div><?php endif; ?>
        <?php if ($open): $an = $open; $preview = false; include __DIR__ . '/announcement.php'; elseif ($gone !== ''): ?><div class="an-card an-empty"><?php echo Icons::svg('megaphone', 30, 1.8); ?><b><?php echo esc_html($gone); ?></b></div>
        <?php elseif ($rows || $waiting): ?><div class="an-card an-empty"><?php echo Icons::svg('megaphone', 30, 1.8); ?><b><?php esc_html_e('Choose an announcement', 'workforce-one'); ?></b><small><?php esc_html_e('It opens here.', 'workforce-one'); ?></small></div><?php endif; ?>
    </div>
</div>
