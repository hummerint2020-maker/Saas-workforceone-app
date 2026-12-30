<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app login (look C: a white card on the brand colour, a colour or a picture). Settings:
 * wp-admin → Appearance → Login screen. Styles: assets/css/app-login.css; the eye button:
 * assets/js/login.js. Also shown, signed in, as "You are already signed in".
 *
 * @var bool $signed_in
 * @var bool $ended                        signed in, but archived or inactive (3.31.230): told so, with only Log out
 * @var array{app_name:string,company_name:string,tagline:string,logo_url:string,show:bool} $brand
 * @var array<string,string> $cfg            Appearance::config()
 * @var string $form                         wp_login_form() HTML (marked with ews_app_login)
 * @var string $lost_password_url            '' = hidden (the link itself is inside $form, next to Remember me)
 * @var string $error
 * @var string $message
 * @var string $open_url
 * @var string $logout_url
 * @var array{class:string,layer:string,card:string} $occasion  Occasions (3.31.145): all '' while off
 * @var string $worker_url                 daily workers' own sign-in ('' = hidden)
 * @var string $theme                      Dark mode (3.31.194): 'system' while on (the login follows the phone), '' while off
 * Sign-in helpers (cfg login_assist, off by default): data-assist and its labels on the card; assets/js/login.js does the rest.
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup; $form is built by wp_login_form().
$mark = '';
foreach (array_slice(array_values(array_filter(preg_split('/\s+/u', trim($brand['app_name'])) ?: [])), 0, 2) as $w) $mark .= function_exists('mb_substr') ? mb_strtoupper(mb_substr($w, 0, 1)) : strtoupper($w[0]);
$title = $cfg['login_title'] !== '' ? $cfg['login_title'] : __('Welcome back', 'workforce-one');
$subtitle = $cfg['login_subtitle'] !== '' ? $cfg['login_subtitle'] : __('Sign in with your work account', 'workforce-one');
$line = implode(' · ', array_filter([$brand['company_name'], $brand['tagline']]));
?>
<div class="ews-login-wrap wfo-login is-bg-<?php echo esc_attr($cfg['login_bg'] . $occasion['class']); ?>"<?php if (!empty($theme)): ?> data-wfo-theme="<?php echo esc_attr($theme); ?>"<?php endif; ?>>
    <?php echo $occasion['layer']; // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?><div class="wfo-login-inner">
        <?php if ($brand['show']): ?>
        <div class="wfo-login-brand">
            <span class="wfo-login-mark"><?php if ($brand['logo_url'] !== ''): ?><img src="<?php echo esc_url($brand['logo_url']); ?>" alt=""><?php else: ?><?php echo esc_html($mark ?: 'W1'); ?><?php endif; ?></span>
            <strong class="ews-login-logo"><?php echo esc_html($brand['app_name']); ?></strong>
            <?php if ($line !== ''): ?><span class="wfo-login-line"><?php echo esc_html($line); ?></span><?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="ews-login-card wfo-login-card<?php echo $cfg['login_eye'] === '1' ? ' has-eye' : ''; ?>"<?php echo $cfg['login_eye'] === '1' ? ' data-show-label="' . esc_attr__('Show password', 'workforce-one') . '" data-hide-label="' . esc_attr__('Hide password', 'workforce-one') . '"' : ''; ?><?php
            // Sign-in helpers (3.31.157): only while the switch is on, so the page is unchanged while it is off.
            if (($cfg['login_assist'] ?? '0') === '1' && !$signed_in) echo ' data-assist="1" data-need-user="' . esc_attr__('Enter your username or email', 'workforce-one') . '" data-need-pass="' . esc_attr__('Enter your password', 'workforce-one') . '" data-caps="' . esc_attr__('Caps Lock is on', 'workforce-one') . '" data-busy="' . esc_attr__('Signing in...', 'workforce-one') . '" data-failed="' . ($error !== '' ? '1' : '0') . '"'; ?>>
            <?php echo $occasion['card']; // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped ?><?php if ($ended): ?>
                <h1><?php esc_html_e('Your access has ended', 'workforce-one'); ?></h1>
                <p class="ews-login-sub"><?php esc_html_e('Your employee record is no longer active. If this is a mistake, ask HR.', 'workforce-one'); ?></p>
                <a class="ews-login-btn wfo-login-submit" href="<?php echo esc_url($logout_url); ?>"><?php esc_html_e('Log out', 'workforce-one'); ?></a>
            <?php elseif ($signed_in): ?>
                <h1><?php esc_html_e('You are already signed in', 'workforce-one'); ?></h1>
                <a class="ews-login-btn wfo-login-submit" href="<?php echo esc_url($open_url); ?>"><?php echo esc_html(sprintf(/* translators: %s: app name */ __('Open %s', 'workforce-one'), $brand['app_name'])); ?></a>
                <a class="ews-login-link wfo-login-alt" href="<?php echo esc_url($logout_url); ?>"><?php esc_html_e('Log out', 'workforce-one'); ?></a>
            <?php else: ?>
                <h1><?php echo esc_html($title); ?></h1>
                <p class="ews-login-sub"><?php echo esc_html($subtitle); ?></p>
                <?php if ($error !== ''): ?><div class="ews-login-error" role="alert"><?php echo Icons::svg('alert', 16); ?><span><?php echo esc_html($error); ?></span></div><?php endif; ?>
                <?php if ($message !== ''): ?><div class="ews-login-success" role="status"><?php echo Icons::svg('check', 16); ?><span><?php echo esc_html($message); ?></span></div><?php endif; ?>
                <?php echo $form; ?>
            <?php endif; ?>
        </div>

        <?php if (!$signed_in && $worker_url !== ''): ?><a class="wfo-login-help wfo-dw-worker-link" href="<?php echo esc_url($worker_url); ?>"><?php esc_html_e('Daily worker? Sign in with your mobile', 'workforce-one'); ?></a><?php endif; ?>
        <?php if (!$signed_in && $cfg['login_help'] !== ''): ?><p class="wfo-login-help"><?php echo esc_html($cfg['login_help']); ?></p><?php endif; ?>
    </div>
</div>
