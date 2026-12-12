<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * My Profile: "My preferred days" (schedule planner, 3.31.170). Shown only with the planner and preferred days on.
 * @var array{prefs:array<int,string>,days:int[],names:array<int,string>,office_days:int,post_url:string,saved:bool} $sp_prefs
 */
if (!defined('ABSPATH')) exit;

use WorkforceOne\Ui\Icons;

$choices = ['o' => __('Office', 'workforce-one'), 'h' => __('Home', 'workforce-one'), '-' => __('Either', 'workforce-one')];
?>
<section class="wfo-profile-card wfo-sp-prefs" id="wfo-sp-prefs" aria-labelledby="wfo-sp-prefs-title">
    <div class="wfo-profile-card-head"><span class="wfo-profile-card-icon is-blue"><?php echo Icons::svg('calendar', 20); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?></span><div><h3 id="wfo-sp-prefs-title"><?php esc_html_e('My preferred days', 'workforce-one'); ?></h3></div></div>
    <?php if ($sp_prefs['saved']): ?><div class="ews-notice is-success" role="status"><?php esc_html_e('Preferred days saved.', 'workforce-one'); ?></div><?php endif; ?>
    <p><?php esc_html_e('Choose the days you prefer to be in the office or at home. The planner tries to follow them when it makes the schedule.', 'workforce-one'); ?></p>
    <form method="post" action="<?php echo esc_url($sp_prefs['post_url']); ?>">
        <input type="hidden" name="action" value="ews_sp_prefs_save"><?php wp_nonce_field('ews_sp_prefs'); ?>
        <ul>
            <?php foreach ($sp_prefs['days'] as $w): $cur = $sp_prefs['prefs'][$w] ?? '-'; ?>
            <li><span id="wfo-sp-day-<?php echo (int) $w; ?>"><?php echo esc_html($sp_prefs['names'][$w] ?? ''); ?></span>
                <span class="wfo-sp-seg" role="radiogroup" aria-labelledby="wfo-sp-day-<?php echo (int) $w; ?>"><?php foreach ($choices as $k => $label): ?><label><input type="radio" name="sp_pref[<?php echo (int) $w; ?>]" value="<?php echo esc_attr($k); ?>"<?php checked($cur, $k); ?>><?php echo esc_html($label); ?></label><?php endforeach; ?></span></li>
            <?php endforeach; ?>
        </ul>
        <p class="wfo-sp-note"><?php /* translators: %d: office days a week */ echo esc_html(sprintf(_n('Your office days a week: %d. The office minimum and any leave come first.', 'Your office days a week: %d. The office minimum and any leave come first.', (int) $sp_prefs['office_days'], 'workforce-one'), (int) $sp_prefs['office_days'])); ?></p>
        <button type="submit" class="ews-btn ews-btn-primary"><?php esc_html_e('Save', 'workforce-one'); ?></button>
    </form>
</section>
