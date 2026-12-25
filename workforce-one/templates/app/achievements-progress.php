<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app → My Profile → Achievements: how far to the next badge, and the person's own best to beat (3.31.218). Above the list of badges.
 * The road is a picture for the eye; the lines under it say everything. Styles: assets/css/app-profile.css.
 *
 * @var array{now:int,longest:int,best:int,best_year:int,badges:array<int,array{name:string,icon:string,art:string}>,best_art:string,road:array<string,mixed>}|null $road
 * @var array{count:int,target:int,badge:array{name:string,icon:string,art:string}|null}|null $swaps
 */
if (!defined('ABSPATH')) exit;
$days = static function (int $n): string { return sprintf(/* translators: %s: number of days */ _n('%s day', '%s days', $n, 'workforce-one'), number_format_i18n($n)); };
$badge = static function (string $icon, string $art, string $class = ''): string {
    return '<span class="wfo-road-badge' . $class . '" aria-hidden="true">' . ($art !== '' ? $art : esc_html($icon)) . '</span>';   // $art: BadgeArt, fixed markup
};
?>
<div class="wfo-road-box">
<?php if ($road):
    $r = $road['road'];
    $line = static function (string $kind) use ($road, $r, $days, $badge): array {
        $next = $r['next'] === null ? null : $road['badges'][$r['next']];
        $last = $road['badges'] ? $road['badges'][count($road['badges']) - 1] : ['icon' => '', 'art' => '', 'name' => ''];
        $record = $badge('🎉', $road['best_art'], $kind === 'below' || $kind === 'level' ? ' is-off' : '');
        switch ($kind) {
            case 'zero': return [$badge('🌱', ''), __('Your streak starts with your next day on time', 'workforce-one'), $road['longest'] ? sprintf(/* translators: %s: a number of days, as "12 days" */ __('Your longest this year: %s', 'workforce-one'), $days($road['longest'])) : __('Every day on time counts', 'workforce-one')];
            case 'again': return [$badge('🌱', ''), __('A new streak has started', 'workforce-one'), sprintf(/* translators: %s: a number of days, as "12 days" */ __('Your longest this year: %s', 'workforce-one'), $days($road['longest']))];
            case 'next': return [$badge($next['icon'], $next['art']), sprintf(/* translators: %s: a number of days, as "2 days" */ __('%s to go', 'workforce-one'), $days($r['left'])), sprintf(/* translators: %s: a badge's name */ __('for “%s”', 'workforce-one'), $next['name'])];
            case 'all': return [$badge($last['icon'], $last['art']), __('You have every attendance badge', 'workforce-one'), __('Keep going to raise your best', 'workforce-one')];
            case 'below': return [$record, sprintf(/* translators: %s: a number of days, as "6 days" */ __('%s to beat your best', 'workforce-one'), $days($road['best'] + 1 - $road['now'])), sprintf(/* translators: 1: a year, 2: a number of days, as "23 days" */ __('Your longest streak in %1$d: %2$s', 'workforce-one'), $road['best_year'], $days($road['best']))];
            case 'level': return [$record, sprintf(/* translators: %d: a year */ __('You are level with your %d best', 'workforce-one'), $road['best_year']), __('One more day beats it', 'workforce-one')];
            case 'above': return [$record, sprintf(/* translators: %s: a number of days, as "24 days" */ __('New best: %s', 'workforce-one'), $days($road['now'])), sprintf(/* translators: 1: a year, 2: a number of days, as "23 days" */ __('Your %1$d best was %2$s', 'workforce-one'), $road['best_year'], $days($road['best']))];
            default: return [$record, sprintf(/* translators: %d: a year */ __('You beat your %d best this year', 'workforce-one'), $road['best_year']), sprintf(/* translators: %s: a number of days, as "12 days" */ __('Your longest this year: %s', 'workforce-one'), $days($road['longest']))];
        }
    }; ?>
    <p class="wfo-road-now"><strong><?php echo esc_html(number_format_i18n($road['now'])); ?></strong> <span><?php esc_html_e('Your streak now', 'workforce-one'); ?></span></p>
    <div class="wfo-road<?php echo $r['passed'] ? ' is-passed' : ''; ?><?php echo $r['flag'] === null ? ' no-flag' : ''; ?><?php echo $r['marks'] ? '' : ' no-badges'; ?>" aria-hidden="true">
        <?php foreach ($r['marks'] as $m) echo '<span class="wfo-road-mark' . ($m['on'] ? '' : ' is-off') . '" style="inset-inline-start:' . esc_attr((string) $m['at']) . '%">' . $badge($road['badges'][$m['step']]['icon'], $road['badges'][$m['step']]['art']) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $badge() escapes ?>
        <?php if ($r['flag'] !== null): ?><span class="wfo-road-flag<?php echo $r['flag'] < 20 ? ' is-start' : ($r['flag'] > 80 ? ' is-end' : ''); ?>" style="inset-inline-start:<?php echo esc_attr((string) $r['flag']); ?>%"><b><?php echo esc_html(sprintf(/* translators: %s: number of days */ __('Your best %s', 'workforce-one'), number_format_i18n($road['best']))); ?></b></span><?php endif; ?>
        <span class="wfo-road-track"><i style="width:<?php echo esc_attr((string) $r['fill']); ?>%"></i></span>
    </div>
    <ul class="wfo-road-lines">
        <?php foreach ($r['lines'] as $kind) { [$pic, $title, $sub] = $line($kind); echo '<li' . ($kind === 'above' || $kind === 'beaten' ? ' class="is-won"' : '') . '>' . $pic . '<div><b>' . esc_html($title) . '</b><span>' . esc_html($sub) . '</span></div></li>'; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $pic is built by $badge(), escaped ?>
    </ul>
<?php endif; ?>
<?php if ($swaps): $b = $swaps['badge']; ?>
    <div class="wfo-road-swaps<?php echo $road ? '' : ' is-first'; ?>">
        <?php if ($b): $left = $swaps['target'] - $swaps['count']; ?>
        <div class="wfo-road-swaps-head"><?php echo $badge($b['icon'], $b['art']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $badge() ?><b><?php echo esc_html($b['name']); ?></b><span><?php echo esc_html(sprintf(/* translators: 1: swaps done, 2: swaps the badge needs */ __('%1$s of %2$s', 'workforce-one'), number_format_i18n($swaps['count']), number_format_i18n($swaps['target']))); ?></span></div>
        <span class="wfo-road-track" aria-hidden="true"><i style="width:<?php echo (int) round($swaps['count'] / $swaps['target'] * 100); ?>%"></i></span>
        <p><?php echo esc_html(sprintf(/* translators: %s: number of swaps */ _n('%s more swap with your colleagues', '%s more swaps with your colleagues', $left, 'workforce-one'), number_format_i18n($left))); ?></p>
        <?php else: ?><p><?php esc_html_e('You have every swap badge', 'workforce-one'); ?></p><?php endif; ?>
    </div>
<?php endif; ?>
</div>
