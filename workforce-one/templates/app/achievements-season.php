<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * The achievements of a profile by season (3.31.216, yearly season on): this year's badges, then each earlier year folded.
 * In My Profile and a colleague's profile. Styles: assets/css/app-profile.css.
 *
 * @var int $season_year
 * @var array<int,object[]> $by_year newest year first
 * @var bool $mine
 * @var array<int,string> $month_cards year => the card of its full months, HTML of templates/app/achievements-month.php
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Achievements\MonthRules;
$list = static function (array $rows): void {
    echo '<ul class="wfo-profile-achievements">';
    foreach ($rows as $a) {
        echo '<li class="ews-achievement-card">' . (!empty($a->art) ? '<span class="ews-achievement-icon is-art">' . $a->art : '<span class="ews-achievement-icon ' . esc_attr($a->badge_style ?: 'circle') . '">' . esc_html($a->icon)) . '</span><div><div class="ews-achievement-name">' . esc_html($a->name) . '</div><div class="ews-achievement-desc">' . esc_html($a->description) . '</div><div class="ews-achievement-date">'
            . esc_html(sprintf(/* translators: %s: date */ __('Earned %s', 'workforce-one'), date_i18n(get_option('date_format'), strtotime($a->earned_at)))) . '</div></div></li>';
    }
    echo '</ul>';
};
$own = MonthRules::others($by_year[$season_year] ?? []);
echo $month_cards[$season_year] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in its template
if ($own) $list($own);
elseif (empty($month_cards[$season_year])) echo '<p class="wfo-profile-empty">' . esc_html($mine ? __('A new season has started. Your first badge of the year will appear here.', 'workforce-one') : __('No achievements earned yet.', 'workforce-one')) . '</p>';
foreach ($by_year as $y => $rows):
    if ($y === $season_year) continue; ?>
<details class="wfo-ach-year">
    <summary><span><?php echo esc_html(sprintf(/* translators: 1: a year, 2: number of badges */ _n('%1$s badges (%2$d)', '%1$s badges (%2$d)', count($rows), 'workforce-one'), (string) $y, count($rows))); ?></span><span class="wfo-ach-year-icons" aria-hidden="true"><?php foreach (array_slice(MonthRules::once($rows), 0, 5) as $a) echo '<span>' . (!empty($a->art) ? $a->art : esc_html($a->icon)) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- BadgeArt, fixed markup ?></span></summary>
<?php if (!empty($month_cards[$y])) echo $month_cards[$y]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in its template ?>
    <?php if (MonthRules::others($rows)) $list(MonthRules::others($rows)); ?>
</details>
<?php endforeach; ?>
