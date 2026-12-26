<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app → Achievements of a profile: the full months of one year (3.31.219). Styles: assets/css/app-profile.css.
 *
 * @var string $title
 * @var bool $dated            the plain list, season off: the year stands beside the title
 * @var string $icon
 * @var string $art            the drawn badge ('' = the emoji)
 * @var int $year
 * @var int[] $months          the full ones, 1 to 12, in order
 * @var bool $before            they have full months of another year
 * @var array<int,string> $names  1 to 12 => the month's short name
 * @var bool $mine             the person's own: all twelve; else the full ones only
 * @var int $now               the month running now, 0 in another year
 */
if (!defined('ABSPATH')) exit;
$count = count($months);
?>
<div class="wfo-mon<?php echo $count ? '' : ' is-empty'; ?>">
    <div class="wfo-mon-head"><span class="ews-achievement-icon<?php echo $art !== '' ? ' is-art' : ' circle'; ?>" aria-hidden="true"><?php echo $art !== '' ? $art : esc_html($icon); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- BadgeArt, fixed markup ?></span>
        <div><div class="ews-achievement-name"><?php echo esc_html($dated ? $title . ' · ' . $year : $title); ?></div><div class="ews-achievement-desc"><?php echo $count ? esc_html__('Never late, never absent', 'workforce-one') : ($before ? esc_html(sprintf(/* translators: %d: a year */ __('Your full months of %d will appear here', 'workforce-one'), $year)) : esc_html__('Your first full month will appear here', 'workforce-one')); ?></div></div>
        <?php if ($count): ?><strong aria-hidden="true"><?php echo esc_html(number_format_i18n($count)); ?></strong><?php endif; ?></div>
    <ul class="wfo-mon-list" aria-label="<?php echo esc_attr(sprintf(/* translators: %d: a year */ __('Full months of %d', 'workforce-one'), $year)); ?>">
        <?php foreach ($mine ? array_keys($names) : $months as $m): $full = in_array($m, $months, true); ?><li class="<?php echo $full ? 'is-full' : ($m === $now ? 'is-now' : ''); ?>"<?php echo $full ? '' : ' aria-hidden="true"'; ?>><?php echo esc_html($names[$m]); ?></li><?php endforeach; ?>
    </ul>
</div>
