<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app → My Profile, in January: the person's year that ended (3.31.217). Styles: assets/css/app-profile.css.
 *
 * @var int $year
 * @var int $days        days present, never 0
 * @var int $streak      the longest streak of the year
 * @var int $helped      swaps with colleagues
 * @var string $since    the first day in the records when it is after January, else ''
 * @var object[] $badges the year's
 * @var int $season      the season that has started (0 = none)
 * @var bool $preview    an administrator looking at it before January
 * @var bool $sample     ...without attendance of their own: made-up figures
 */
if (!defined('ABSPATH')) exit;
$count = count($badges);$pics = \WorkforceOne\Achievements\MonthRules::once($badges);   // the full month once
?>
<section id="wfo-year" class="wfo-yr" tabindex="-1" aria-labelledby="wfo-yr-title">
    <svg viewBox="0 0 176 190" aria-hidden="true" focusable="false"><path d="M52 0h34l18 62-26 14z" fill="#7C63F2"/><path d="M124 0H90L72 62l26 14z" fill="#A493FF"/><circle cx="92" cy="118" r="58" fill="#0d1a49" opacity=".35"/><circle cx="88" cy="112" r="56" fill="#E39B12"/><circle cx="88" cy="112" r="47" fill="#FFC83D"/><path d="M41 112a47 47 0 0 0 94 0 47 40 0 0 1-94 0z" fill="#F2AE22"/><path d="m88 78 10 21 23 3-17 16 4 23-20-11-20 11 4-23-17-16 23-3z" fill="#fff"/><path d="m88 78 10 21 23 3-17 16 4 23-20-11z" fill="#FFE9AE"/><g fill="#FFC83D"><circle cx="22" cy="40" r="4"/><circle cx="150" cy="36" r="5"/><circle cx="18" cy="166" r="3"/></g><g fill="#fff"><circle cx="34" cy="72" r="2.5"/><circle cx="158" cy="78" r="3"/></g></svg>
    <h2 id="wfo-yr-title"><?php echo esc_html(sprintf(/* translators: %d: a year */ __('Your %d', 'workforce-one'), $year)); ?></h2>
    <?php if ($since !== ''): ?><p class="wfo-yr-since"><?php echo esc_html(sprintf(/* translators: %s: a date */ __('Since %s', 'workforce-one'), date_i18n(get_option('date_format'), strtotime($since)))); ?></p><?php endif; ?>
    <p class="wfo-yr-days"><strong><?php echo esc_html(number_format_i18n($days)); ?></strong> <span><?php echo esc_html(_n('day present', 'days present', $days, 'workforce-one')); ?></span></p>
    <?php if ($streak || $helped || $count): ?>
    <dl>
        <?php if ($streak): ?><div><dt><?php esc_html_e('Longest streak', 'workforce-one'); ?></dt><dd><?php echo esc_html(sprintf(/* translators: %s: number of days */ _n('%s day', '%s days', $streak, 'workforce-one'), number_format_i18n($streak))); ?></dd></div><?php endif; ?>
        <?php if ($helped): ?><div><dt><?php esc_html_e('Helped a colleague', 'workforce-one'); ?></dt><dd><?php echo esc_html(sprintf(/* translators: %s: number of times */ _n('%s time', '%s times', $helped, 'workforce-one'), number_format_i18n($helped))); ?></dd></div><?php endif; ?>
        <?php if ($count): ?><div class="wfo-yr-badges"><dt><?php esc_html_e('Badges', 'workforce-one'); ?></dt><dd><span><?php echo esc_html(number_format_i18n($count)); ?></span><span class="wfo-yr-icons" aria-hidden="true"><?php foreach (array_slice($pics, 0, 6) as $b) echo '<i>' . (!empty($b->art) ? $b->art : esc_html($b->icon)) . '</i>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- BadgeArt, fixed markup
            ?><?php if (count($pics) > 6) echo '<small>+' . esc_html(number_format_i18n(count($pics) - 6)) . '</small>'; ?></span><span class="screen-reader-text"><?php echo esc_html(implode(', ', array_map(static function ($b) { return (string) $b->name; }, $pics))); ?></span></dd></div><?php endif; ?>
    </dl>
    <?php endif; ?>
    <p class="wfo-yr-end"><?php echo esc_html($since === '' ? __('Thank you for a full year.', 'workforce-one') : sprintf(/* translators: %d: a year */ __('Thank you for your work in %d.', 'workforce-one'), $year)); ?><?php if ($season) echo ' ' . esc_html(sprintf(/* translators: %d: a year */ __('Season %d is on.', 'workforce-one'), $season)); ?></p>
</section>
<?php if ($preview): ?><div class="ews-profile-notice wfo-profile-notice" role="status"><?php echo esc_html($sample ? sprintf(/* translators: %d: a year */ __('Preview, only you see it. You have no attendance in %d, so these are sample figures.', 'workforce-one'), $year) : __('Preview, only you see it.', 'workforce-one')); ?></div><?php endif; ?>
