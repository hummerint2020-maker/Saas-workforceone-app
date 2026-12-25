<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: the announcements I sent (3.31.205); "to anyone" people can also see everyone's.
 *
 * @var array<int,array<string,mixed>> $rows
 * @var string $by          '' mine | all
 * @var string $all_url
 * @var bool $reader        has an employee record (so "For you" exists)
 * @var string $older_url
 * @var string $newer_url
 * @var string $level
 * @var bool $manage
 * @var string $sent_url
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$tab_on = 'sent';
$state = ['draft' => __('Draft', 'workforce-one'), 'planned' => __('Scheduled', 'workforce-one'), 'stopped' => __('Not sent', 'workforce-one'), 'paused' => _x('Paused', 'announcement', 'workforce-one'), 'ended' => __('Ended', 'workforce-one'), 'withdrawn' => __('Withdrawn', 'workforce-one')];
?>
<div class="wfo-an">
    <?php include __DIR__ . '/announcements-top.php'; ?>
    <?php if ($level === 'all' || ($manage && $level !== '')): ?><nav class="an-chips" aria-label="<?php esc_attr_e('Show', 'workforce-one'); ?>"><a href="<?php echo esc_url($sent_url); ?>"<?php echo $by === '' ? ' class="is-on" aria-current="true"' : ''; ?>><?php esc_html_e('Yours', 'workforce-one'); ?></a><a href="<?php echo esc_url($all_url); ?>"<?php echo $by === 'all' ? ' class="is-on" aria-current="true"' : ''; ?>><?php esc_html_e('Everyone\'s', 'workforce-one'); ?></a></nav><?php endif; ?>
    <?php if ($rows): ?>
    <div class="an-card an-tb">
        <div class="an-tr is-head" aria-hidden="true"><span><?php esc_html_e('Announcement', 'workforce-one'); ?></span><span><?php esc_html_e('To', 'workforce-one'); ?></span><span><?php esc_html_e('Sent', 'workforce-one'); ?></span><span><?php esc_html_e('Read', 'workforce-one'); ?></span></div>
        <?php foreach ($rows as $r): $has = in_array($r['st'], \WorkforceOne\Announcements\AnnouncementRules::SENT, true); ?>
        <a class="an-tr" href="<?php echo esc_url($r['url']); ?>"><span class="an-ti"><b dir="auto"><?php echo esc_html($r['title']); ?></b><?php if ($r['important']): ?><em class="an-k is-important"><?php esc_html_e('Important', 'workforce-one'); ?></em><?php endif; ?><?php if (isset($state[$r['st']])): ?><em class="an-k is-<?php echo esc_attr($r['st']); ?>"><?php echo esc_html($state[$r['st']]); ?></em><?php endif; ?><?php if ($r['by'] !== ''): ?><small dir="auto"><?php echo esc_html($r['by']); ?></small><?php endif; ?></span>
            <span class="an-c" dir="auto"><?php echo esc_html($r['to']); ?></span><span class="an-c"><?php echo esc_html($r['when']); ?></span>
            <span class="an-c"><?php if ($has): ?><em class="an-mb" aria-hidden="true"><i style="width:<?php echo (int) $r['percent']; ?>%"></i></em><bdi dir="ltr"><?php echo esc_html(number_format_i18n($r['done']) . ' / ' . number_format_i18n($r['total'])); ?></bdi><?php else: ?>—<?php endif; ?></span></a>
        <?php endforeach; ?>
    </div>
    <?php else: ?><div class="an-card an-empty"><?php echo Icons::svg('megaphone', 30, 1.8); ?><b><?php esc_html_e('Nothing sent yet', 'workforce-one'); ?></b><?php if ($level !== ''): ?><small><?php esc_html_e('Write the first one with "New announcement". You check who gets it before it goes.', 'workforce-one'); ?></small><?php endif; ?></div><?php endif; ?>
    <?php if ($older_url !== '' || $newer_url !== ''): ?><p class="an-pages"><?php if ($newer_url !== ''): ?><a class="an-gh" href="<?php echo esc_url($newer_url); ?>"><?php esc_html_e('Show newer', 'workforce-one'); ?></a><?php endif; ?><?php if ($older_url !== ''): ?><a class="an-gh" href="<?php echo esc_url($older_url); ?>"><?php esc_html_e('Show older', 'workforce-one'); ?></a><?php endif; ?></p><?php endif; ?>
</div>
