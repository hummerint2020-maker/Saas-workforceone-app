<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Licensing, phase 5 (3.31.198; mockup docs/mockups/subscription-enforce/ enf-app-blocked, enf-app-setup, enf-kiosk-blocked):
 * a full page, outside the theme, shown in place of the employee app and the kiosk while the subscription is suspended
 * or the site is being prepared. Style: assets/css/subscription-closed.css.
 *
 * @var string $mode      blocked | setup
 * @var bool   $kiosk     the kiosk screen (no log out)
 * @var string $company   the site's name
 * @var string $css_url
 * @var string $logout_url '' when nobody is logged in
 * @var string $admin_url  the Subscription page for an admin, else ''
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;

$setup = $mode === 'setup';
if ($kiosk) {
    $title = __('This kiosk is paused', 'workforce-one');
    $text = $setup ? __('Your Workforce One site is being prepared. Please try again a little later.', 'workforce-one')
                   : __("The company's subscription is suspended, so no sign-ins are recorded here. Please contact your administrator.", 'workforce-one');
} else {
    $title = $setup ? __('Being prepared', 'workforce-one') : __('Subscription suspended', 'workforce-one');
    $text = $setup ? __('Your Workforce One site is being prepared. Please try again a little later.', 'workforce-one')
                   : __("This company's Workforce One subscription is suspended. Please contact your administrator.", 'workforce-one');
}
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html($title); ?></title>
<link rel="stylesheet" href="<?php echo esc_url($css_url); ?>">
</head>
<body class="wfo-closed-body">
<main class="wfo-subpanel is-<?php echo $setup ? 'setup' : 'blocked'; ?>">
    <div class="wfo-subpanel-box">
        <?php echo Icons::svg($setup ? 'site' : 'alert', 44, 1.6); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?>
        <h1><?php echo esc_html($title); ?></h1>
        <p><?php echo esc_html($text); ?></p>
        <p class="wfo-subpanel-foot"><?php echo esc_html($company); ?> · Workforce One</p>
        <?php if ($admin_url !== ''): ?><a class="wfo-subpanel-btn is-primary" href="<?php echo esc_url($admin_url); ?>"><?php esc_html_e('Subscription', 'workforce-one'); ?></a><?php endif; ?>
        <?php if (!$kiosk && $logout_url !== ''): ?><a class="wfo-subpanel-btn" href="<?php echo esc_url($logout_url); ?>"><?php esc_html_e('Log out', 'workforce-one'); ?></a><?php endif; ?>
    </div>
</main>
</body>
</html>
