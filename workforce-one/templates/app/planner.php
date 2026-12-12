<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Schedule planner on the Attendance page (3.31.170, docs/tasks/schedule-planner.md; mockups docs/mockups/schedule-planner).
 * The bar ("Plan the week") or the draft: its numbers, what it could not meet, Apply / Plan again / Discard and the Gemini box.
 * Styles: assets/css/app-planner.css. Script: assets/js/schedule-planner.js (a day of the draft changed on the grid).
 *
 * @var array<string,mixed> $sp includes/trait-schedule-planner.php sp_attendance_view()
 */
if (!defined('ABSPATH')) exit;

use WorkforceOne\Ui\Icons;

$week = (string) $sp['week'];
$hidden = function (string $action, array $extra = [], string $w = '') use ($week) {
    $h = '<input type="hidden" name="action" value="' . esc_attr($action) . '"><input type="hidden" name="week" value="' . esc_attr($w !== '' ? $w : $week) . '">';
    foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . esc_attr($k) . '" value="' . esc_attr((string) $v) . '">';
    return $h . wp_nonce_field('ews_sp', '_wpnonce', true, false);
};
$msg = $sp['message'];
?>
<div class="wfo-sp" data-sp-root>
<?php if ($msg): ?><div class="ews-notice wfo-sp-msg is-<?php echo esc_attr($msg['type']); ?>" role="<?php echo $msg['type'] === 'error' ? 'alert' : 'status'; ?>"><?php echo esc_html($msg['text']); ?></div><?php endif; ?>
<?php if ($sp['mode'] === 'locked'): ?>
    <p class="wfo-sp-note wfo-sp-locked"><?php echo Icons::svg('lock', 14, 2.2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?> <?php esc_html_e('This week is final: it cannot be planned.', 'workforce-one'); ?></p>
<?php endif; ?>
<?php if ($sp['mode'] === 'bar' || (in_array($sp['mode'], ['past', 'locked'], true) && !empty($sp['next']))): /* a final or past current week still offers next week (review 3) */ ?>
    <section class="wfo-sp-bar" aria-label="<?php esc_attr_e('Schedule planner', 'workforce-one'); ?>">
        <div class="wfo-sp-bar-text"><b><?php esc_html_e('Plan the week', 'workforce-one'); ?></b><span><?php esc_html_e('Fills the empty days only (Office or WFH) by the office minimum, each person\'s office days, a fair rotation and preferred days. You see a draft before anything is saved.', 'workforce-one'); ?></span>
            <?php if (!$sp['types_ok']): ?><span class="wfo-sp-err"><?php esc_html_e('The planner needs an active Office and WFH schedule type.', 'workforce-one'); ?></span><?php endif; ?></div>
        <div class="wfo-sp-actions">
            <?php if (!empty($sp['next'])): ?>
            <form method="post" action="<?php echo esc_url($sp['post_url']); ?>"><?php echo $hidden('ews_sp_plan', [], (string) $sp['next']['week']); /* phpcs:ignore WordPress.Security.EscapeOutput -- escaped above */ ?>
                <button type="submit" class="ews-btn wfo-sp-go"<?php disabled(!$sp['types_ok']); ?>><?php echo Icons::svg('sparkle', 16, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?> <?php /* translators: %s: the dates of next week */ echo esc_html(sprintf(__('Plan next week (%s)', 'workforce-one'), $sp['next']['label'])); ?></button></form>
            <?php endif; ?>
            <?php if ($sp['mode'] === 'bar'): ?>
            <form method="post" action="<?php echo esc_url($sp['post_url']); ?>"><?php echo $hidden('ews_sp_plan'); /* phpcs:ignore WordPress.Security.EscapeOutput -- escaped above */ ?>
                <button type="submit" class="ews-btn <?php echo empty($sp['next']) ? 'wfo-sp-go' : ''; ?>"<?php disabled(!$sp['types_ok']); ?>><?php echo empty($sp['next']) ? Icons::svg('sparkle', 16, 2) . ' ' . esc_html__('Plan the week', 'workforce-one') : esc_html__('Plan the rest of this week', 'workforce-one'); /* phpcs:ignore WordPress.Security.EscapeOutput -- escaped */ ?></button></form>
            <?php endif; ?>
        </div>
    </section>
<?php elseif ($sp['mode'] === 'draft'): $d = $sp['draft']; $st = $sp['check']['stats']; $warns = $sp['check']['warnings']; $wt = $sp['warn_text']; $dirty = $d['cells'] && array_filter(\WorkforceOne\Schedule\PlanDraft::sources($d), function ($n, $k) { return $k !== 'plan' && $n > 0; }, ARRAY_FILTER_USE_BOTH); ?>
    <section class="wfo-sp-draft" role="region" aria-label="<?php esc_attr_e('Draft schedule', 'workforce-one'); ?>" data-sp-draft data-url="<?php echo esc_url($sp['post_url']); ?>" data-week="<?php echo esc_attr($week); ?>" data-rev="<?php echo (int) $d['rev']; ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('ews_sp')); ?>"
        data-unsaved="<?php esc_attr_e('You have changes on the grid that are not saved yet. Save or undo them first.', 'workforce-one'); ?>" data-saving="<?php esc_attr_e('Saving your change to the draft…', 'workforce-one'); ?>" data-failed="<?php esc_attr_e('The change was not kept in the draft. Reload the page.', 'workforce-one'); ?>">
        <div class="wfo-sp-draft-head"><?php echo Icons::svg('sparkle', 20, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?>
            <div><b><?php esc_html_e('Draft: nothing saved yet', 'workforce-one'); ?></b><span><?php esc_html_e('Proposed days have a dashed outline. Change any of them on the grid before applying; the results and the cards still show the saved schedule.', 'workforce-one'); ?></span></div>
            <div class="wfo-sp-actions">
                <form method="post" action="<?php echo esc_url($sp['post_url']); ?>" data-sp-apply><?php echo $hidden('ews_sp_apply', ['rev' => (int) $d['rev']]); /* phpcs:ignore WordPress.Security.EscapeOutput -- escaped above */ ?><button type="submit" class="ews-btn ews-btn-primary"><?php esc_html_e('Apply the draft', 'workforce-one'); ?></button></form>
                <form method="post" action="<?php echo esc_url($sp['post_url']); ?>"<?php if ($dirty): ?> data-sp-confirm="<?php esc_attr_e('Plan again? Your own changes and Gemini\'s changes to this draft will be lost.', 'workforce-one'); ?>"<?php endif; ?>><?php echo $hidden('ews_sp_plan'); /* phpcs:ignore WordPress.Security.EscapeOutput -- escaped above */ ?><button type="submit" class="ews-btn"><?php esc_html_e('Plan again', 'workforce-one'); ?></button></form>
                <form method="post" action="<?php echo esc_url($sp['post_url']); ?>"><?php echo $hidden('ews_sp_discard'); /* phpcs:ignore WordPress.Security.EscapeOutput -- escaped above */ ?><button type="submit" class="ews-btn ews-btn-ghost"><?php esc_html_e('Discard', 'workforce-one'); ?></button></form>
            </div>
        </div>
        <div class="wfo-sp-stats" data-sp-stats>
            <span><b><?php echo (int) $st['proposed']; ?></b> <?php echo esc_html(_n('day proposed', 'days proposed', (int) $st['proposed'], 'workforce-one')); ?></span>
            <span><b><?php echo (int) $st['office']; ?></b> <?php esc_html_e('office', 'workforce-one'); ?></span>
            <span><b><?php echo (int) $st['home']; ?></b> <?php esc_html_e('WFH', 'workforce-one'); ?></span>
            <?php if ($st['other']): ?><span><b><?php echo (int) $st['other']; ?></b> <?php esc_html_e('other', 'workforce-one'); ?></span><?php endif; ?>
            <?php if ($st['prefs_met'] !== null): ?><span><b><?php echo (int) $st['prefs_met']; ?>%</b> <?php esc_html_e('of preferred days met', 'workforce-one'); ?></span><?php endif; ?>
        </div>
        <?php if ($sp['taken']): ?><p class="wfo-sp-note wfo-sp-taken"><?php /* translators: %d: days of the draft set by someone else since */ echo esc_html(sprintf(_n('%d day of the draft was set by someone else since. Refresh the draft before applying.', '%d days of the draft were set by someone else since. Refresh the draft before applying.', (int) $sp['taken'], 'workforce-one'), (int) $sp['taken'])); ?>
            <form method="post" action="<?php echo esc_url($sp['post_url']); ?>" class="wfo-sp-inline"><?php echo $hidden('ews_sp_refresh'); /* phpcs:ignore WordPress.Security.EscapeOutput -- escaped above */ ?><button type="submit" class="ews-btn"><?php esc_html_e('Refresh the draft', 'workforce-one'); ?></button></form></p><?php endif; ?>
        <?php if ($msg && $msg['type'] === 'error' && in_array(sanitize_key($_GET['sp_msg'] ?? ''), ['changed', 'error'], true) && !$sp['taken']): // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved ?>
            <form method="post" action="<?php echo esc_url($sp['post_url']); ?>"><?php echo $hidden('ews_sp_refresh'); /* phpcs:ignore WordPress.Security.EscapeOutput -- escaped above */ ?><button type="submit" class="ews-btn"><?php esc_html_e('Refresh the draft', 'workforce-one'); ?></button></form>
        <?php endif; ?>
        <?php foreach ($sp['others'] as $o): ?><p class="wfo-sp-note"><?php /* translators: 1: another administrator, 2: when */ echo esc_html(sprintf(__('%1$s also has a draft for this week (since %2$s). The first one applied wins.', 'workforce-one'), $o['name'], date_i18n('D j M H:i', strtotime($o['at'])))); ?></p><?php endforeach; ?>
        <?php if ($warns): ?>
        <details class="wfo-sp-warn" open data-sp-warnings><summary><?php /* translators: %d: rules the draft could not meet */ echo esc_html(sprintf(_n('%d thing it could not meet', '%d things it could not meet', count($warns), 'workforce-one'), count($warns))); ?></summary>
            <ul><?php foreach ($warns as $w): $t = $wt($w); ?><li><b><?php echo esc_html($t['label']); ?>:</b> <span><?php echo esc_html($t['text']); ?></span></li><?php endforeach; ?></ul>
        </details>
        <?php endif; ?>
        <?php if ($sp['gemini']): ?>
        <div class="wfo-sp-ask">
            <div class="wfo-sp-chat" aria-live="polite" data-sp-chat>
            <?php foreach ((array) $d['batches'] as $b): /* the last 5 questions and answers, oldest first (3.31.171) */ ?>
                <p class="wfo-sp-me"><?php echo esc_html($b['text']); ?></p>
                <div class="wfo-sp-ai">
                    <?php if (!empty($b['answer'])): ?><p class="wfo-sp-answer"><?php echo nl2br(esc_html($b['answer'])); ?></p><p class="wfo-sp-note"><?php esc_html_e('Answer from Gemini: it can be wrong. Check it on the grid.', 'workforce-one'); ?></p><?php endif; ?>
                    <?php if ($b['changes']): ?><p><?php /* translators: %d: days changed */ echo esc_html(sprintf(_n('Gemini changed %d day in the draft:', 'Gemini changed %d days in the draft:', count($b['changes']), 'workforce-one'), count($b['changes']))); ?></p>
                    <ul><?php foreach ($b['changes'] as $c): ?><li<?php echo $c['warn'] ? ' class="is-warn"' : ''; ?>><b><?php echo esc_html($sp['names'][(int) $c['eid']] ?? ''); ?></b> <span><?php echo esc_html(date_i18n('D j', strtotime($c['date']))); ?></span> <span><?php echo esc_html($c['from'] . ' → ' . $c['to']); ?></span>
                        <?php foreach ($c['warn'] as $w): $t = $wt($w); ?><em><?php echo Icons::svg('alert', 14, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?> <?php echo esc_html(($t['label'] !== '' ? $t['label'] . ': ' : '') . $t['text']); ?></em><?php endforeach; ?></li><?php endforeach; ?></ul>
                    <p class="wfo-sp-note"><?php esc_html_e('These are in the draft only. Check them on the grid before "Apply the draft".', 'workforce-one'); ?></p>
                    <form method="post" action="<?php echo esc_url($sp['post_url']); ?>" data-sp-undo><?php echo $hidden('ews_sp_undo', ['rev' => (int) $d['rev'], 'batch' => $b['id']]); /* phpcs:ignore WordPress.Security.EscapeOutput -- escaped above */ ?><button type="submit" class="ews-btn"><?php esc_html_e('Undo these changes', 'workforce-one'); ?></button></form>
                    <?php elseif (empty($b['answer'])): ?><p class="wfo-sp-note"><?php esc_html_e('Nothing in the draft was changed.', 'workforce-one'); ?></p><?php endif; ?>
                </div>
            <?php endforeach; ?>
            </div>
            <?php if ($d['batches']): ?><form method="post" action="<?php echo esc_url($sp['post_url']); ?>" class="wfo-sp-chat-reset" data-sp-reset data-sp-confirm="<?php esc_attr_e('Clear the conversation? The days Gemini changed stay in the draft; Undo will no longer be offered for them.', 'workforce-one'); ?>"><?php echo $hidden('ews_sp_chat_reset', ['rev' => (int) $d['rev']]); /* phpcs:ignore WordPress.Security.EscapeOutput -- escaped above */ ?><button type="submit" class="ews-btn ews-btn-ghost"><?php esc_html_e('Clear the conversation', 'workforce-one'); ?></button></form><?php endif; ?>
            <form method="post" action="<?php echo esc_url($sp['post_url']); ?>" class="wfo-sp-ask-row" data-sp-ask data-thinking="<?php esc_attr_e('Gemini is thinking… You can keep working on the grid.', 'workforce-one'); ?>" data-failed="<?php esc_attr_e('Gemini could not be asked. Try again.', 'workforce-one'); ?>"><?php echo $hidden('ews_sp_ask', ['rev' => (int) $d['rev']]); /* phpcs:ignore WordPress.Security.EscapeOutput -- escaped above */ ?>
                <label for="wfo-sp-q"><?php echo Icons::svg('sparkle', 16, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?> <?php esc_html_e('Ask Gemini for a change', 'workforce-one'); ?></label>
                <input id="wfo-sp-q" type="text" name="text" maxlength="500" required placeholder="<?php esc_attr_e('e.g. Put Emp3 in the office on Monday', 'workforce-one'); ?>">
                <button type="submit" class="ews-btn wfo-sp-go"><?php esc_html_e('Send', 'workforce-one'); ?></button>
                <p class="wfo-sp-thinking" data-sp-status role="status" hidden></p>
            </form>
            <p class="wfo-sp-note"><?php esc_html_e('Sent to Google: employee names, departments, who is a manager, this week\'s days, office days, preferred days and the rules. No past weeks, attendance, contact details or pay. The free tier has a daily limit.', 'workforce-one'); ?></p>
        </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
</div>
