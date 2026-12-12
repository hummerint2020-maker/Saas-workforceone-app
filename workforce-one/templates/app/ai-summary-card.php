<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * AI on reports: last week in brief on the Dashboard (3.31.172, docs/tasks/ai-reports.md §6; mockup docs/mockups/ai-reports/summary).
 * The stat chips are the plugin's own numbers; Gemini's words are shown only when they passed the number check. All escaped here.
 *
 * @var array<string,mixed> $entry  text, status (ok|withheld|unreadable|failed), stats, at; [] while it is being prepared
 * @var string $start
 * @var string $end
 * @var bool   $company
 * @var string $department
 * @var bool   $regen
 * @var string $nonce
 * @var string $scope
 * @var string $post_url
 * @var string $numbers_url
 */
if (!defined('ABSPATH')) exit;

use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup.

$st = (array) ($entry['stats'] ?? []);
$chip = function ($label, $cur, $ch, $pct, $good_down) {
    $dir = (string) ($ch['direction'] ?? 'same');
    $arrow = $dir === 'up' ? '▲' : ($dir === 'down' ? '▼' : '=');
    $cls = $dir === 'same' ? 'flat' : (($dir === 'down') === $good_down ? 'down-good' : 'down');
    echo '<span class="wfo-ai-stat is-' . esc_attr($cls) . '"><small>' . esc_html($label) . '</small><b>' . esc_html(number_format_i18n((float) $cur) . ($pct ? '%' : '')) . '</b><i>' . esc_html($arrow . ' ' . number_format_i18n((float) ($ch['diff'] ?? 0))) . '</i></span>';
};
$period = date_i18n('d M', strtotime($start . ' 12:00')) . ' – ' . date_i18n('d M Y', strtotime($end . ' 12:00'));
?>
<section class="wfo-ai-sum" aria-label="<?php esc_attr_e('Last week in brief', 'workforce-one'); ?>">
    <div class="wfo-ai-sum-head"><?php echo Icons::svg('sparkle', 20, 2); ?><div>
        <b><?php echo $company ? esc_html__('Last week in brief', 'workforce-one') : esc_html(sprintf(/* translators: %s: department name */ __('%s: last week in brief', 'workforce-one'), $department)); ?></b>
        <span><?php echo esc_html($period . ' · ' . ($company ? __('The whole company', 'workforce-one') : $department)); ?></span></div></div>
    <?php if (!$entry): ?>
    <p class="wfo-ai-note"><?php esc_html_e('Being prepared. It will be here shortly.', 'workforce-one'); ?></p>
    <?php else: ?>
    <?php if ($st): ?><div class="wfo-ai-stats">
        <?php $chip(__('Attendance', 'workforce-one'), $st['attendance']['cur']['attendance_rate'] ?? 0, $st['attendance']['change']['attendance_rate'] ?? [], true, false); ?>
        <?php $chip(__('Late', 'workforce-one'), $st['attendance']['cur']['late'] ?? 0, $st['attendance']['change']['late'] ?? [], false, true); ?>
        <?php $chip(__('On leave', 'workforce-one'), $st['leave']['cur']['on_leave'] ?? 0, $st['leave']['change']['on_leave'] ?? [], false, true); ?>
    </div><?php endif; ?>
    <?php if (($entry['status'] ?? '') === 'pending'): ?>
    <p class="wfo-ai-note"><?php esc_html_e('Being prepared. It will be here shortly.', 'workforce-one'); ?></p>
    <?php elseif (($entry['status'] ?? '') === 'ok'): ?>
    <p class="wfo-ai-text"><?php echo esc_html((string) $entry['text']); ?></p>
    <p class="wfo-ai-label"><?php echo Icons::svg('sparkle', 14, 2); ?><?php esc_html_e('Written by Gemini from the plugin\'s numbers. It can be wrong.', 'workforce-one'); ?></p>
    <?php else: ?>
    <p class="wfo-ai-label"><?php echo Icons::svg('alert', 14, 2); ?><?php esc_html_e('No summary this week: Gemini\'s words could not be checked against the numbers, or Google did not answer. The numbers above are the plugin\'s own.', 'workforce-one'); ?></p>
    <?php endif; ?>
    <?php endif; ?>
    <div class="wfo-ai-foot"><span><?php esc_html_e('The numbers above are the plugin\'s own.', 'workforce-one'); ?></span><span class="wfo-ai-actions">
        <?php if ($regen): ?><form method="post" action="<?php echo esc_url($post_url); ?>"><input type="hidden" name="action" value="ews_ai_summary_regen"><input type="hidden" name="scope" value="<?php echo esc_attr($scope); ?>"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>"><button type="submit" class="ews-btn ews-btn-ghost"><?php esc_html_e('Write again', 'workforce-one'); ?></button></form><?php endif; ?>
        <a class="ews-btn" href="<?php echo esc_url($numbers_url); ?>"><?php esc_html_e('See the numbers', 'workforce-one'); ?> <?php echo Icons::svg('arrow', 14, 2); ?></a></span></div>
</section>
