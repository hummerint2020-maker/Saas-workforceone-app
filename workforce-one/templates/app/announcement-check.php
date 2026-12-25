<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: "Check, then send" (3.31.205): who gets it, how, and who cannot. Also a planned one, waiting for its time.
 *
 * @var object $a
 * @var array<string,mixed> $v
 * @var int $n
 * @var array{people:int,daily:int}|null $wa   null: ordinary, or WhatsApp is off
 * @var list<string> $no_account
 * @var string $both                           departments and branches chosen together with someone in them ('' = none)
 * @var string $send_label                     '' = now
 * @var string $remind
 * @var string $until
 * @var bool $planned
 * @var bool $may_times                       a planned one, by whoever manages anyone's
 * @var string $back_url
 * @var string $post_url
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$tab_on = '';
/* translators: %s: number of people */
$people_n = static function (int $x): string { return sprintf(_n('%s person', '%s people', $x, 'workforce-one'), number_format_i18n($x)); };
$names = array_slice($no_account, 0, 10);
$rest = count($no_account) - count($names);
?>
<div class="wfo-an is-narrow">
    <a class="an-back" href="<?php echo esc_url($back_url); ?>"><?php echo Icons::svg('chevron', 16, 2.2); ?><?php $planned ? esc_html_e('Sent by you', 'workforce-one') : esc_html_e('New announcement', 'workforce-one'); ?></a>
    <?php include __DIR__ . '/announcements-top.php'; ?>
    <div class="an-card an-form">
        <h1><?php $planned ? esc_html_e('Scheduled', 'workforce-one') : esc_html_e('Check, then send', 'workforce-one'); ?></h1>
        <div class="an-prev"><?php if ($v['important']): ?><span class="an-tag"><?php echo Icons::svg('alert', 14, 2.2); ?><?php esc_html_e('Important', 'workforce-one'); ?></span><?php endif; ?><h3 dir="auto"><?php echo esc_html($v['title']); ?></h3><p dir="auto"><?php echo esc_html($v['excerpt']); ?></p><?php if ($v['photo'] || $v['pdf']): ?><small dir="auto"><?php echo esc_html(implode(' · ', array_filter([$v['photo']['name'] ?? '', $v['pdf']['name'] ?? '']))); ?></small><?php endif; ?></div>
        <ul class="an-sum">
            <li><?php echo Icons::svg('bell', 17, 2); ?><span><b><?php echo esc_html($people_n($n)); ?></b> · <?php echo esc_html($v['to']); ?><br><small><?php echo esc_html($send_label === '' ? __('A notification now', 'workforce-one') : sprintf(/* translators: %s: day and time */ __('A notification: %s', 'workforce-one'), $send_label)); ?></small></span></li>
            <?php if ($both !== ''): ?><li class="is-warn"><?php echo Icons::svg('alert', 17, 2); ?><span><?php echo esc_html(sprintf(/* translators: %s: a department or branch, or several */ __('Everyone in %s gets it, not only the people you named.', 'workforce-one'), $both)); ?></span></li><?php endif; ?>
            <?php if ($wa !== null): ?><li><?php echo Icons::svg('phone', 17, 2); ?><span><?php echo esc_html(sprintf(/* translators: %s: number of people */ __('Also on WhatsApp: %s', 'workforce-one'), number_format_i18n($wa['people']))); ?><?php if ($wa['people'] > $wa['daily']): ?><br><small><?php echo esc_html(sprintf(/* translators: %s: number of messages */ __('WhatsApp sends up to %s messages a day, so some get it later.', 'workforce-one'), number_format_i18n($wa['daily']))); ?></small><?php endif; ?></span></li><?php endif; ?>
            <?php if ($v['important']): ?><li><?php echo Icons::svg('calendar', 17, 2); ?><span><?php echo $v['confirm_by'] !== '' ? esc_html(sprintf(/* translators: %s: a day */ __('They confirm by %s.', 'workforce-one'), $v['confirm_by']) . ' ' . ($remind !== '' ? sprintf(/* translators: %s: a day */ __('A reminder on %s.', 'workforce-one'), $remind) : __('Too close for a reminder.', 'workforce-one'))) : esc_html__('They confirm it, with no last day.', 'workforce-one'); ?></span></li><?php endif; ?>
            <?php if ($until !== ''): ?><li><?php echo Icons::svg('history', 17, 2); ?><span><?php echo esc_html(sprintf(/* translators: %s: a day */ __('Shown until %s.', 'workforce-one'), $until) . ((int) $a->new_too ? ' ' . __('New employees get it too.', 'workforce-one') : '')); ?></span></li><?php endif; ?>
            <?php if ($no_account): ?><li class="is-warn"><?php echo Icons::svg('alert', 17, 2); ?><span><b><?php echo esc_html(sprintf(/* translators: %s: number of people */ _n('%s person has no app account', '%s people have no app account', count($no_account), 'workforce-one'), number_format_i18n(count($no_account)))); ?></b><br><?php echo esc_html(__('It does not reach them:', 'workforce-one') . ' ' . implode(__(', ', 'workforce-one'), $names) . ($rest ? ' ' . sprintf(/* translators: %s: a number of people */ _n('and %s more', 'and %s more', $rest, 'workforce-one'), number_format_i18n($rest)) : '')); ?></span></li><?php endif; ?>
            <?php if (!$n): ?><li class="is-warn"><?php echo Icons::svg('alert', 17, 2); ?><span><?php esc_html_e('Nobody would get it: no one you chose is active with an app account.', 'workforce-one'); ?></span></li><?php endif; ?>
        </ul>
        <?php if ($planned): ?>
        <form method="post" action="<?php echo esc_url($post_url); ?>"><?php wp_nonce_field('ews_announce_withdraw_' . $a->id, '_wpnonce', false); ?><input type="hidden" name="action" value="ews_announce_withdraw"><input type="hidden" name="was" value="<?php echo esc_attr((string) $a->status); ?>"><input type="hidden" name="ann" value="<?php echo (int) $a->id; ?>">
            <p class="an-note"><?php esc_html_e('To change it, stop it first. It becomes a draft, and is not sent until you send it again.', 'workforce-one'); ?></p>
            <div class="an-two"><a class="an-gh" href="<?php echo esc_url($back_url); ?>"><?php esc_html_e('Back', 'workforce-one'); ?></a><button type="submit" class="an-pri"><?php esc_html_e('Stop and change', 'workforce-one'); ?></button></div></form>
        <?php if ($may_times) { $st = 'planned'; $own = true; include __DIR__ . '/announcement-times.php'; } ?>
        <?php else: ?>
        <p class="an-note"><?php esc_html_e('A notification cannot be taken back. You can still change or withdraw the announcement.', 'workforce-one'); ?></p>
        <form method="post" action="<?php echo esc_url($post_url); ?>" data-an-once><?php wp_nonce_field('ews_announce_send_' . $a->id, '_wpnonce', false); ?><input type="hidden" name="action" value="ews_announce_send"><input type="hidden" name="ann" value="<?php echo (int) $a->id; ?>"><input type="hidden" name="rev" value="<?php echo (int) $a->rev; ?>">
            <div class="an-two"><a class="an-gh" href="<?php echo esc_url($back_url); ?>"><?php esc_html_e('Back', 'workforce-one'); ?></a><button type="submit" class="an-pri"<?php echo $n ? '' : ' disabled'; ?>><?php echo esc_html($send_label === '' ? sprintf(/* translators: %s: number of people, e.g. "52 people" */ __('Send to %s', 'workforce-one'), $people_n($n)) : __('Plan it', 'workforce-one')); ?></button></div></form>
        <?php endif; ?>
    </div>
</div>
