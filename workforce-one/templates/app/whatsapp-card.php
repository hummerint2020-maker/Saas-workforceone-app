<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * My Profile: WhatsApp notifications (3.31.178, docs/tasks/whatsapp.md, mockups docs/mockups/whatsapp/profile-*.html).
 * Shown only while the feature is on.
 *
 * @var string $state none | pending | confirmed | paused | reconfirm
 * @var string $number the person's number, grouped ('' when none)
 * @var string $code the code to send ('' when none could be made)
 * @var string $company the company number, grouped
 * @var string $wa_link a wa.me link with the message ready ('' when unknown)
 * @var string $start_word the word sent before the code
 * @var array<string,array{label:string,on:bool}> $kinds the kinds the administrator sends on WhatsApp
 * @var array<string,mixed> $settings
 * @var string $post_url
 * @var string $notice
 * @var string $status_url where the page asks for the card while it waits for START (assets/js/app-whatsapp.js)
 * @var array{on:bool,s:array<string,mixed>}|null $approve W2: approving leave from WhatsApp (null: not offered)
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;

$pill = ['none' => ['is-off', __('Not linked', 'workforce-one')], 'pending' => ['is-wait', __('Waiting for your message', 'workforce-one')],
    'confirmed' => ['is-ok', __('Linked', 'workforce-one')], 'paused' => ['is-wait', __('Paused', 'workforce-one')], 'reconfirm' => ['is-wait', __('Confirm your number', 'workforce-one')]][$state] ?? ['is-off', ''];
$notices = [
    'number' => [false, __('That is not a mobile number we can use. Type it as 01xxxxxxxxx, or with the country code (+…).', 'workforce-one')],
    'consent' => [false, __('Tick the line to agree first.', 'workforce-one')],
    'taken' => [false, __('This number cannot be used. Use your own WhatsApp number.', 'workforce-one')],
    'codes' => [false, __('Too many codes in an hour. Try again later.', 'workforce-one')],
    'storage' => [false, __('WhatsApp cannot be set up on this server yet. Tell your administrator.', 'workforce-one')],
    'saved' => [true, __('Saved.', 'workforce-one')],
    'test' => [true, __('A test message is on its way.', 'workforce-one')],
    'tests' => [false, __('At most 3 tests an hour.', 'workforce-one')],
    'not_linked' => [false, __('Link your number first.', 'workforce-one')],
    'turned_off' => [true, __('WhatsApp is off. Your number was removed.', 'workforce-one')],
    'off' => [false, __('WhatsApp notifications are not available.', 'workforce-one')],
];
$wa_icon = '<svg class="wfo-icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 20l1.3-3.9A8 8 0 1 1 8 19z"/><path d="M9 9.5c0 3 2.5 5.5 5.5 5.5l1-1.5-2-1-1 .8a4 4 0 0 1-1.8-1.8l.8-1-1-2z"/></svg>';
$ltr = static function ($s) { return '<bdi dir="ltr">' . esc_html($s) . '</bdi>'; };
?>
<section class="wfo-profile-card wfo-wa-card" id="wfo-wa" aria-labelledby="wfo-wa-title" aria-live="polite"<?php if (($state === 'pending' || $state === 'reconfirm') && $code !== ''): ?> data-wfo-wa-status="<?php echo esc_url($status_url); ?>"<?php endif; ?> data-wfo-wa-error="<?php esc_attr_e('Something went wrong. Try again.', 'workforce-one'); ?>">
    <div class="wfo-wa-card-head"><span class="wfo-wa-logo"><?php echo $wa_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed icon ?></span>
        <div><h3 id="wfo-wa-title"><?php esc_html_e('WhatsApp notifications', 'workforce-one'); ?></h3><p><?php esc_html_e('Get the notifications you choose on WhatsApp, from the company number.', 'workforce-one'); ?></p></div>
        <span class="wfo-wa-pill <?php echo esc_attr($pill[0]); ?>"><?php echo esc_html($pill[1]); ?></span></div>
    <?php if (isset($notices[$notice])): ?><p class="wfo-wa-msg<?php echo $notices[$notice][0] ? ' is-ok' : ' is-bad'; ?>" role="status"><?php echo Icons::svg($notices[$notice][0] ? 'check' : 'alert', 16, 2.2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?><span><?php echo esc_html($notices[$notice][1]); ?></span></p><?php endif; ?>

    <?php if ($state === 'none' || $state === 'paused'): ?>
        <?php if ($state === 'paused'): ?><p class="wfo-wa-hint"><?php esc_html_e('Our messages stopped reaching your number, so they are paused. Check the number and link it again.', 'workforce-one'); ?></p><?php endif; ?>
        <form class="wfo-wa-form" method="post" action="<?php echo esc_url($post_url); ?>"><?php wp_nonce_field('ews_whatsapp_number'); ?><input type="hidden" name="action" value="ews_whatsapp_number">
            <label><?php esc_html_e('Your WhatsApp number', 'workforce-one'); ?><input type="tel" name="number" dir="ltr" inputmode="tel" autocomplete="tel" placeholder="01xxxxxxxxx" required value="<?php echo esc_attr(str_replace(' ', '', $number)); ?>"></label>
            <label class="wfo-wa-consent"><input type="checkbox" name="consent" value="1" required> <span><?php esc_html_e('I agree that Workforce One sends me notifications on this number through Unlimited Messaging (they keep messages 30 days in the EU, and each message ends with a line from them). I can stop at any time by sending STOP.', 'workforce-one'); ?></span></label>
            <button type="submit" class="ews-btn"><?php esc_html_e('Next', 'workforce-one'); ?></button>
        </form>
    <?php elseif ($state === 'pending' || $state === 'reconfirm'): ?>
        <?php if ($state === 'reconfirm'): ?><p><?php esc_html_e('It has been a while since you linked your number. Send this code again from the same number to keep getting notifications. Until then nothing is sent to you.', 'workforce-one'); ?></p><?php endif; ?>
        <?php if ($code === ''): ?>
            <p class="wfo-wa-msg is-bad"><?php esc_html_e('Too many codes in an hour. Try again later.', 'workforce-one'); ?></p>
        <?php else: ?>
            <ol class="wfo-wa-steps">
                <li><?php echo wp_kses(sprintf(/* translators: %s: the person's number */ __('Open WhatsApp on %s', 'workforce-one'), $ltr($number)), ['bdi' => ['dir' => []]]); ?></li>
                <li><?php echo wp_kses(sprintf(/* translators: %s: the company number */ __('Send this message to the company number %s:', 'workforce-one'), $ltr($company)), ['bdi' => ['dir' => []]]); ?><div class="wfo-wa-code" dir="ltr"><?php echo esc_html($start_word . ' ' . $code); ?></div></li>
            </ol>
            <?php if ($wa_link !== ''): ?><a class="ews-btn wfo-wa-open" href="<?php echo esc_url($wa_link); ?>" target="_blank" rel="noopener"><?php echo $wa_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed icon ?><?php esc_html_e('Open WhatsApp with the message ready', 'workforce-one'); ?></a><?php endif; ?>
            <p class="wfo-wa-hint"><?php if (!empty($lid_on)): esc_html_e('The code is valid for 30 minutes. Send it from your WhatsApp on that number.', 'workforce-one'); else: esc_html_e('The code is valid for 30 minutes. Send it from the number you typed.', 'workforce-one'); endif; ?></p>
            <p class="wfo-wa-wait" data-wfo-wa-wait><span class="wfo-wa-dot" aria-hidden="true"></span><?php esc_html_e('Waiting for your message… this card updates by itself (it can take a minute or two).', 'workforce-one'); ?></p>
        <?php endif; ?>
        <form method="post" action="<?php echo esc_url($post_url); ?>"><?php wp_nonce_field('ews_whatsapp_off'); ?><input type="hidden" name="action" value="ews_whatsapp_off"><button type="submit" class="ews-btn ews-btn-ghost wfo-wa-ghost"><?php esc_html_e('Change the number', 'workforce-one'); ?></button></form>
    <?php else: ?>
        <p class="wfo-wa-num"><?php echo wp_kses(sprintf(/* translators: %s: the person's number */ __('Linked to %s', 'workforce-one'), '<b>' . $ltr($number) . '</b>'), ['b' => [], 'bdi' => ['dir' => []]]); ?></p>
<?php if (($via ?? '') === 'lid'): /* at column 0: never set before hidden-number linking (3.31.181) */ ?>
        <p class="wfo-wa-hint"><?php esc_html_e('Your WhatsApp hides its number, so it was linked by the code. Messages go to the number above; if they do not arrive, use Change the number.', 'workforce-one'); ?></p>
<?php endif; ?>
        <form method="post" action="<?php echo esc_url($post_url); ?>"><?php wp_nonce_field('ews_whatsapp_prefs'); ?><input type="hidden" name="action" value="ews_whatsapp_prefs">
            <fieldset class="wfo-wa-cats"><legend><?php esc_html_e('Send me on WhatsApp:', 'workforce-one'); ?></legend>
                <?php foreach ($kinds as $k => $kind): ?><label><input type="checkbox" name="kinds[]" value="<?php echo esc_attr($k); ?>" <?php checked($kind['on']); ?>> <?php echo esc_html($kind['label']); ?></label><?php endforeach; ?>
                <?php if (!$kinds): ?><p class="wfo-wa-hint"><?php esc_html_e('Your administrator has not chosen any kind for WhatsApp yet.', 'workforce-one'); ?></p><?php endif; ?>
            </fieldset>
            <?php if (!empty($approve)): $as = $approve['s']; ?>
                <div class="wfo-wa-approve"><input type="hidden" name="approve_present" value="1">
                    <label class="wfo-wa-switch"><input type="checkbox" name="approve" value="1" <?php checked($approve['on']); ?>> <span><b><?php esc_html_e('Approve leave requests from WhatsApp', 'workforce-one'); ?></b><br>
                        <small><?php esc_html_e('You get a message for each leave request waiting for you. Swipe-reply to it: 1 to approve, 2 and the reason to reject.', 'workforce-one'); ?></small></span></label>
                    <?php if ($approve['on']): ?><ul>
                        <li><?php echo esc_html(sprintf(/* translators: 1: days, 2: decisions, 3: hours */ __('Leave of up to %1$s days, up to %2$d decisions a day. Each message is valid %3$d hours.', 'workforce-one'), number_format_i18n((float) $as['max_days'], floor((float) $as['max_days']) == (float) $as['max_days'] ? 0 : 1), (int) $as['daily'], (int) $as['hours'])); ?></li>
                        <li><?php esc_html_e('Longer leave, your own requests, and cancellations: in the app.', 'workforce-one'); ?></li>
                        <li><?php esc_html_e('You get an in-app notice of each decision you make from WhatsApp.', 'workforce-one'); ?></li>
                    </ul><?php endif; ?>
                </div>
            <?php endif; ?>
            <?php $quiet = $settings['quiet_from'] !== $settings['quiet_until']; ?>
            <p class="wfo-wa-hint"><?php echo esc_html(($quiet ? sprintf(/* translators: 1: from, 2: until */ __('From %1$s to %2$s notifications wait until morning.', 'workforce-one'), $settings['quiet_from'], $settings['quiet_until']) . ' ' : '')
                . sprintf(/* translators: %d: messages a day */ __('At most %d messages a day; the rest come in one summary.', 'workforce-one'), (int) $settings['person_daily'])); ?></p>
            <div class="wfo-wa-actions"><button type="submit" class="ews-btn"><?php esc_html_e('Save', 'workforce-one'); ?></button>
                <button type="submit" class="ews-btn ews-btn-ghost wfo-wa-ghost" form="wfo-wa-test-form"><?php esc_html_e('Send me a test', 'workforce-one'); ?></button>
                <button type="submit" class="ews-btn ews-btn-ghost wfo-wa-ghost is-danger" form="wfo-wa-off-form"><?php esc_html_e('Turn off WhatsApp', 'workforce-one'); ?></button></div>
        </form>
        <form id="wfo-wa-test-form" method="post" action="<?php echo esc_url($post_url); ?>"><?php wp_nonce_field('ews_whatsapp_test_send'); ?><input type="hidden" name="action" value="ews_whatsapp_test_send"></form>
        <form id="wfo-wa-off-form" method="post" action="<?php echo esc_url($post_url); ?>"><?php wp_nonce_field('ews_whatsapp_off'); ?><input type="hidden" name="action" value="ews_whatsapp_off"></form>
    <?php endif; ?>
</section>
