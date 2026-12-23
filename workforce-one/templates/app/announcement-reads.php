<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: who has read an announcement (3.31.205), for its writer and for "to anyone" people.
 *
 * @var object $a
 * @var array<string,mixed> $v
 * @var string $st           live | paused | ended | withdrawn | planned | stopped
 * @var bool $own
 * @var string $sent_label
 * @var array{total:int,done:int,opened:int,waiting:int,no_account:int,left:int} $sum
 * @var array<string,array{done:int,total:int}> $deps
 * @var list<array<string,mixed>> $wait   who has not
 * @var array<string,bool> $may           edit, withdraw, remind, export, times, pause, resume
 * @var bool $can_remind
 * @var bool $just_sent                  sent (or asked again) less than an hour ago
 * @var list<array<string,mixed>> $none  people without an app account
 * @var string $reminded
 * @var string $reason                    why a planned one was not sent
 * @var string $until
 * @var string $withdrawn    when it was withdrawn, or paused
 * @var string $edit_url
 * @var string $export_url
 * @var string $back_url
 * @var string $list_url
 * @var string $post_url
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$tab_on = '';
$imp = $v['important'];
$n = static function (int $x): string { return number_format_i18n($x); };
$pc = static function (int $x) use ($sum): float { return $sum['total'] ? round($x / $sum['total'] * 100, 2) : 0; };
$sent = in_array($st, \WorkforceOne\Announcements\AnnouncementRules::SENT, true);
$person = static function (array $p): void { ?><div class="an-row"><span class="an-av is-<?php echo (int) $p['tone']; ?>" aria-hidden="true"><?php if ($p['picture'] !== ''): ?><img src="<?php echo esc_url($p['picture']); ?>" alt="" loading="lazy"><?php else: echo esc_html($p['initials']); endif; ?></span><span class="an-tx"><b dir="auto"><?php echo esc_html($p['name']); ?></b><small dir="auto"><?php echo esc_html($p['dept']); ?></small></span><small class="an-st<?php echo $p['state'] === 'opened' ? ' is-half' : ''; ?>"><?php echo esc_html($p['leave'] !== '' ? sprintf(/* translators: %s: a day */ __('On leave until %s', 'workforce-one'), $p['leave']) : ['opened' => __('Opened, not confirmed', 'workforce-one'), 'waiting' => __('Not opened', 'workforce-one'), 'no_account' => __('No app account', 'workforce-one')][$p['state']]); ?></small></div><?php };
?>
<div class="wfo-an">
    <a class="an-back" href="<?php echo esc_url($back_url); ?>"><?php echo Icons::svg('chevron', 16, 2.2); ?><?php $own ? esc_html_e('Sent by you', 'workforce-one') : esc_html_e('Everyone\'s', 'workforce-one'); ?></a>
    <?php include __DIR__ . '/announcements-top.php'; ?>
    <?php if ($st === 'paused'): ?><div class="an-card an-pz"><p class="an-notice is-info"><?php echo Icons::svg('history', 18, 2.2); ?><span><?php echo esc_html(sprintf(/* translators: %s: day and time */ __('Paused: %s. Nobody sees it now.', 'workforce-one'), $withdrawn)); ?></span></p>
        <?php if ($may['resume']): ?><form method="post" action="<?php echo esc_url($post_url); ?>" data-an-once><?php wp_nonce_field('ews_announce_resume_' . $a->id, '_wpnonce', false); ?><input type="hidden" name="action" value="ews_announce_resume"><input type="hidden" name="ann" value="<?php echo (int) $a->id; ?>"><p class="an-note"><?php esc_html_e('It returns to everyone\'s list as it was, and nobody is notified twice.', 'workforce-one'); ?></p><button type="submit" class="an-pri"><?php esc_html_e('Show it again', 'workforce-one'); ?></button></form>
        <?php else: ?><p class="an-note"><?php esc_html_e('Whoever manages announcements can show it again.', 'workforce-one'); ?></p><?php endif; ?></div><?php endif; ?>
    <div class="an-two2">
        <article class="an-card an-stats">
            <?php if ($st !== 'live'): ?><span class="an-k is-<?php echo esc_attr($st); ?>"><?php echo esc_html(['paused' => _x('Paused', 'announcement', 'workforce-one'), 'ended' => __('Ended', 'workforce-one'), 'withdrawn' => __('Withdrawn', 'workforce-one'), 'planned' => __('Scheduled', 'workforce-one'), 'stopped' => __('Not sent', 'workforce-one')][$st] ?? ''); ?></span><?php endif; ?>
            <h1 dir="auto"><?php echo esc_html($v['title']); ?></h1>
            <small class="an-mu"><?php echo esc_html(implode(' · ', array_filter([$own ? '' : $v['by'], $sent_label, sprintf(/* translators: %s: who it is for, e.g. "Everyone" or "Sales" */ __('To: %s', 'workforce-one'), $v['to']), $v['confirm_by'] !== '' ? sprintf(/* translators: %s: a day */ __('Confirm by %s', 'workforce-one'), $v['confirm_by']) : '', $until !== '' ? sprintf(/* translators: %s: a day */ __('Shown until %s.', 'workforce-one'), $until) : '', $withdrawn !== '' && $st === 'withdrawn' ? sprintf(/* translators: %s: day and time */ __('Withdrawn: %s', 'workforce-one'), $withdrawn) : '']))); ?></small>
            <?php if ($reason !== '' && $st === 'stopped'): ?><p class="an-notice is-error"><?php echo Icons::svg('alert', 18, 2.2); ?><span><?php echo esc_html($reason); ?></span></p><?php endif; ?>
            <?php if ($sent): ?>
            <div class="an-big"><b><?php echo esc_html($n($sum['done'])); ?></b><span><?php echo esc_html(sprintf($imp ? /* translators: %s: number of people */ __('of %s confirmed', 'workforce-one') : /* translators: %s: number of people */ __('of %s read it', 'workforce-one'), $n($sum['total']))); ?></span></div>
            <div class="an-meter" aria-hidden="true"><i style="width:<?php echo esc_attr((string) $pc($sum['done'])); ?>%"></i><i class="is-half" style="width:<?php echo esc_attr((string) $pc($sum['opened'])); ?>%"></i></div>
            <ul class="an-lg"><li><i></i><?php echo esc_html(sprintf($imp ? /* translators: %s: number of people */ __('%s confirmed', 'workforce-one') : /* translators: %s: number of people */ __('%s read it', 'workforce-one'), $n($sum['done']))); ?></li><?php if ($imp): ?><li><i class="is-half"></i><?php echo esc_html(sprintf(/* translators: %s: number of people */ __('%s opened only', 'workforce-one'), $n($sum['opened']))); ?></li><?php endif; ?><li><i class="is-none"></i><?php echo esc_html(sprintf(/* translators: %s: number of people */ __('%s not opened', 'workforce-one'), $n($sum['waiting']))); ?></li></ul>
            <?php if (count($deps) > 1): ?><div class="an-dep"><?php foreach ($deps as $name => $d): ?><div><span dir="auto"><?php echo esc_html((string) $name !== '' ? (string) $name : __('No department', 'workforce-one')); ?></span><em aria-hidden="true"><i style="width:<?php echo esc_attr((string) round($d['done'] / max(1, $d['total']) * 100)); ?>%"></i></em><b><bdi dir="ltr"><?php echo esc_html($n($d['done']) . ' / ' . $n($d['total'])); ?></bdi></b></div><?php endforeach; ?></div><?php endif; ?>
            <?php endif; ?>
            <details class="an-read"><summary><?php esc_html_e('Read the announcement', 'workforce-one'); ?></summary><div class="an-text" dir="auto"><?php echo wp_kses_post(make_clickable(wpautop(esc_html($v['body'])))); ?></div><?php foreach (['photo', 'pdf'] as $w): if ($v[$w]): ?><p><a href="<?php echo esc_url($v[$w]['url']); ?>" target="_blank" rel="noopener" dir="auto"><?php echo esc_html($v[$w]['name']); ?></a></p><?php endif; endforeach; ?></details>
        </article>
        <div class="an-col">
            <?php if ($sent): ?>
            <div class="an-hd"><h2><?php $imp ? esc_html_e('Not confirmed', 'workforce-one') : esc_html_e('Not read yet', 'workforce-one'); ?> <i><?php echo esc_html($n(count($wait))); ?></i></h2>
            <?php if ($may['remind'] && $sum['opened'] + $sum['waiting'] > 0): ?><form method="post" action="<?php echo esc_url($post_url); ?>" data-an-once><?php wp_nonce_field('ews_announce_remind_' . $a->id, '_wpnonce', false); ?><input type="hidden" name="action" value="ews_announce_remind"><input type="hidden" name="ann" value="<?php echo (int) $a->id; ?>"><button type="submit" class="an-pri is-sm"<?php echo $can_remind ? '' : ' disabled'; ?>><?php echo Icons::svg('bell', 16, 2); ?><?php esc_html_e('Remind them', 'workforce-one'); ?></button></form><?php endif; ?></div>
            <?php if ($just_sent && $may['remind'] && $wait): ?><p class="an-note"><?php esc_html_e('You can remind them from an hour after it was sent.', 'workforce-one'); ?></p><?php endif; ?>
            <?php if ($reminded !== ''): ?><p class="an-note"><?php echo esc_html(sprintf(/* translators: %s: day and time */ __('Last reminded: %s', 'workforce-one'), $reminded)); ?></p><?php endif; ?>
            <?php if ($wait): ?><div class="an-card an-rows an-ppl"><?php foreach (array_slice($wait, 0, 5) as $p) $person($p); ?><?php if (count($wait) > 5): ?><details><summary><?php echo esc_html(sprintf(/* translators: %s: number of people */ __('%s more', 'workforce-one'), $n(count($wait) - 5))); ?></summary><?php foreach (array_slice($wait, 5) as $p) $person($p); ?></details><?php endif; ?></div>
            <?php else: ?><div class="an-card an-empty"><?php echo Icons::svg('check', 30, 2); ?><b><?php $imp ? esc_html_e('Everyone confirmed it', 'workforce-one') : esc_html_e('Everyone has read it', 'workforce-one'); ?></b></div><?php endif; ?>
            <?php if ($none): ?><div class="an-card an-rows an-ppl"><details><summary><?php echo esc_html(sprintf(/* translators: %s: number of people */ _n('%s person has no app account', '%s people have no app account', count($none), 'workforce-one'), $n(count($none)))); ?></summary><?php foreach ($none as $p) $person($p); ?></details></div><?php endif; ?>
            <?php endif; ?>
            <?php if ($may['edit'] || $may['export']): ?><div class="an-exs"><?php if ($may['edit']): ?><a class="an-gh" href="<?php echo esc_url($edit_url); ?>"><?php esc_html_e('Change it', 'workforce-one'); ?></a><?php endif; ?><?php if ($may['export']): ?><a class="an-gh" href="<?php echo esc_url($export_url); ?>"><?php esc_html_e('Export the list', 'workforce-one'); ?></a><?php endif; ?></div><?php endif; ?>
            <?php if ($st === 'stopped' && $own): ?><a class="an-pri" href="<?php echo esc_url(add_query_arg(['ann' => (int) $a->id, 'ann_act' => 'new'], $list_url)); ?>"><?php esc_html_e('Change it and send again', 'workforce-one'); ?></a><?php endif; ?>
            <?php if ($may['times']) include __DIR__ . '/announcement-times.php'; ?>
            <?php if ($may['pause']): ?><details class="an-card an-wd"><summary><?php esc_html_e('Pause it', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>" data-an-once><?php wp_nonce_field('ews_announce_pause_' . $a->id, '_wpnonce', false); ?><input type="hidden" name="action" value="ews_announce_pause"><input type="hidden" name="ann" value="<?php echo (int) $a->id; ?>"><p><?php esc_html_e('It leaves everyone\'s list until you show it again. Who read and confirmed it stays as it is.', 'workforce-one'); ?></p><button type="submit" class="an-gh"><?php esc_html_e('Yes, pause it', 'workforce-one'); ?></button></form></details><?php endif; ?>
            <?php if ($may['withdraw']): ?><details class="an-card an-wd"><summary><?php echo $st === 'planned' ? esc_html__('Stop it', 'workforce-one') : esc_html__('Withdraw it', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>"><?php wp_nonce_field('ews_announce_withdraw_' . $a->id, '_wpnonce', false); ?><input type="hidden" name="action" value="ews_announce_withdraw"><input type="hidden" name="was" value="<?php echo esc_attr((string) $a->status); ?>"><input type="hidden" name="ann" value="<?php echo (int) $a->id; ?>"><p><?php echo $st === 'planned' ? ($own ? esc_html__('It will not be sent.', 'workforce-one') : esc_html__('It will not be sent, and its writer is told.', 'workforce-one')) : esc_html__('It leaves everyone\'s list and cannot come back. The record of who read it stays.', 'workforce-one'); ?></p><button type="submit" class="an-gh is-bad"><?php echo $st === 'planned' ? esc_html__('Yes, stop it', 'workforce-one') : esc_html__('Yes, withdraw it', 'workforce-one'); ?></button></form></details><?php endif; ?>
        </div>
    </div>
</div>
