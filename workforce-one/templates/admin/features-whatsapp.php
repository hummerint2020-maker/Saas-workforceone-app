<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Feature Configuration: WhatsApp notifications (3.31.178, docs/tasks/whatsapp.md, mockups docs/mockups/whatsapp/).
 * Included inside the Features form. "Test connection" and "Turn off" are links with their own nonce (no second form on the page).
 *
 * @var array<string,mixed> $wa whatsapp_features_view()
 * @var callable $switch
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\WhatsApp\PhoneNumber;

$h = $wa['health'];
$st = (string) ($h['status'] ?? '');
$s = $wa['settings'];
$g = $wa['gateway'];
$counts = $wa['counts'];
$poll = $wa['poll'];
$state_text = [
    'ACTIVE' => __('Connected', 'workforce-one'),
    'INACTIVE' => __('Disconnected: open the Unlimited Messaging dashboard and scan the QR code again from the company phone.', 'workforce-one'),
    'LINKING' => __('Not linked yet: finish linking the number at Unlimited Messaging.', 'workforce-one'),
    'PENDING' => __('Not linked yet: finish linking the number at Unlimited Messaging.', 'workforce-one'),
    'BLOCKED' => __('Restricted by WhatsApp for now. Nothing is sent until it is lifted.', 'workforce-one'),
    'DUPLICATE' => __('Linked twice at Unlimited Messaging: remove the duplicate there.', 'workforce-one'),
    'KEY' => __('Unlimited Messaging refused the API key.', 'workforce-one'),
    'SCOPE' => __('The API key cannot read the number (give it read and write access).', 'workforce-one'),
    'MISSING' => __('The chosen number is no longer at Unlimited Messaging: test the connection and choose it again.', 'workforce-one'),
];
$ago = static function ($ts) {
    $ts = (int) $ts;
    return $ts ? sprintf(/* translators: %s: time ago */ __('%s ago', 'workforce-one'), human_time_diff($ts, time())) : __('not yet', 'workforce-one');
};
$people_states = ['confirmed' => __('Linked', 'workforce-one'), 'pending' => __('Waiting for START', 'workforce-one'), 'paused' => __('Paused: not receiving', 'workforce-one'), 'stopped' => __('Sent STOP', 'workforce-one')];
?>
<div class="wfo-feature-section" id="wfo-wa"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('WhatsApp notifications', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('The notifications you choose in Notification Settings also go to WhatsApp, from the company number through Unlimited Messaging. Each employee links their own number on My Profile. Off by default.', 'workforce-one'); ?></div></div>
    <?php if ($wa['can']) { ?><input type="hidden" name="whatsapp_present" value="1"><?php $switch('whatsapp_enabled', $wa['on']); } else { ?><span class="wfo-feature-status"><?php echo $wa['on'] ? esc_html__('Enabled', 'workforce-one') : esc_html__('Disabled', 'workforce-one'); ?></span><?php } ?>
</div>
<?php if (!$wa['can']): ?><p class="description"><?php esc_html_e('Only site administrators can change WhatsApp notifications.', 'workforce-one'); ?></p><?php endif; ?>
<?php if ($wa['on'] && $st !== ''): ?>
    <div class="wfo-wa-health <?php echo $st === 'ACTIVE' ? 'is-ok' : 'is-bad'; ?>"><strong><?php echo $st === 'ACTIVE' ? esc_html(sprintf(/* translators: %s: masked number */ __('Connected: %s', 'workforce-one'), $g['phone'] !== '' ? PhoneNumber::mask($g['phone']) : '—')) : esc_html($state_text[$st] ?? __('Not checked yet.', 'workforce-one')); ?></strong>
        <span><?php echo esc_html(sprintf(/* translators: 1: time ago, 2: sent today, 3: the day's limit, 4: waiting */ __('Replies last read: %1$s · Sent today: %2$d of %3$d · Waiting: %4$d', 'workforce-one'), $ago($poll['last_ok'] ?? 0), (int) $wa['sent_today'], (int) $s['site_daily'], (int) ($wa['waiting'] ?? 0))); ?></span>
        <?php if (empty($h['sync']) && $st === 'ACTIVE' && isset($h['sync'])): ?><span><?php esc_html_e('Received messages are not stored at Unlimited Messaging, so replies cannot be read: turn on "Sync external messages" for this number there.', 'workforce-one'); ?></span><?php endif; ?>
        <?php if ($st === 'ACTIVE' && (int) ($poll['last_ok'] ?? 0) > 0 && time() - (int) $poll['last_ok'] > 600): ?><span><b><?php esc_html_e('Replies were not read for more than 10 minutes: WP-Cron runs only when someone opens the site. Add the server cron below.', 'workforce-one'); ?></b></span><?php endif; ?>
        <span><a href="<?php echo esc_url(admin_url('admin.php?page=ews31-whatsapp-log')); ?>"><?php esc_html_e('Open the WhatsApp log', 'workforce-one'); ?></a></span>
        <?php if ($wa['can']): $probing = (int) ($poll['probe_until'] ?? 0) > time(); ?>
            <span><?php if ($probing): esc_html_e('Checking swipe-reply: in WhatsApp, swipe any message from the company number and reply with anything. Results appear here within a minute or two.', 'workforce-one'); else: ?><a href="<?php echo esc_url($wa['probe_url']); ?>"><?php esc_html_e('Check swipe-reply (records for 1 hour, no text kept)', 'workforce-one'); ?></a><?php endif; ?></span>
            <?php foreach ((array) ($poll['probe'] ?? []) as $p): ?><span><?php echo esc_html(sprintf(/* translators: 1: time, 2: yes/no, 3: yes/no, 4: yes (kind)/no */ __('%1$s · names the message it answers: %2$s · external id: %3$s · one of ours: %4$s', 'workforce-one'),
                wp_date('H:i', (int) $p['at']), $p['to'] ? __('Yes', 'workforce-one') : __('No', 'workforce-one'), $p['ext'] ? __('Yes', 'workforce-one') : __('No', 'workforce-one'), $p['kind'] !== '' ? __('Yes', 'workforce-one') . ' (' . $p['kind'] . ')' : __('No', 'workforce-one'))); ?><?php if (isset($p['hidden'])): ?> · <?php echo esc_html(sprintf(/* translators: %s: yes/no */ __('hidden number: %s', 'workforce-one'), $p['hidden'] ? __('Yes', 'workforce-one') : __('No', 'workforce-one'))); ?><?php endif; ?></span><?php endforeach; ?>
        <?php endif; ?>
        <?php if ((int) ($h['stop_until'] ?? 0) > time()): ?><span><?php esc_html_e('Paused for a few minutes after Unlimited Messaging refused a request; it will try again by itself.', 'workforce-one'); ?></span><?php endif; ?>
    </div>
<?php endif; ?>
<fieldset<?php echo $wa['can'] ? '' : ' disabled'; ?>><table class="form-table" role="presentation">
    <tr><th scope="row"><label for="wfo-wa-key"><?php esc_html_e('API key from Unlimited Messaging', 'workforce-one'); ?></label></th><td>
        <input id="wfo-wa-key" type="password" class="regular-text" name="wa_key" autocomplete="off" placeholder="<?php echo $wa['key_state'] === 'set' ? esc_attr__('A key is saved · leave blank to keep it', 'workforce-one') : 'um_live_…'; ?>">
        <?php if ($wa['key_state'] === 'set'): ?><br><label><input type="checkbox" name="wa_key_remove" value="1"> <?php esc_html_e('Remove the saved key', 'workforce-one'); ?></label><?php endif; ?>
        <?php if ($wa['key_state'] === 'unreadable'): ?><p class="description" style="color:#b32d2e"><?php esc_html_e('The saved key cannot be read (the site\'s security keys changed). Enter it again.', 'workforce-one'); ?></p><?php endif; ?>
        <?php if (!$wa['sodium']): ?><p class="description" style="color:#b32d2e"><?php esc_html_e('This server cannot store the key safely (PHP sodium is missing).', 'workforce-one'); ?></p><?php endif; ?>
        <p class="description"><?php esc_html_e('Stored sealed and never shown again. Create it in the Unlimited Messaging dashboard → API keys. Save it, then test the connection.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><label for="wfo-wa-account"><?php esc_html_e('WhatsApp number', 'workforce-one'); ?></label></th><td>
        <?php if ($wa['accounts']): ?>
            <select id="wfo-wa-account" name="wa_account"><option value=""><?php esc_html_e('— choose —', 'workforce-one'); ?></option><?php foreach ($wa['accounts'] as $a): ?><option value="<?php echo esc_attr($a['id']); ?>" <?php selected($g['account_id'], $a['id']); ?>><?php echo esc_html(($a['phone'] !== '' ? PhoneNumber::mask($a['phone']) : $a['id']) . ($a['name'] !== '' ? ' · ' . $a['name'] : '') . ' · ' . $a['status']); ?></option><?php endforeach; ?></select>
        <?php else: ?>
            <span><?php echo $g['account_id'] !== '' ? esc_html($g['phone'] !== '' ? PhoneNumber::mask($g['phone']) : $g['account_id']) : esc_html__('Test the connection to choose it.', 'workforce-one'); ?></span>
        <?php endif; ?>
        <?php if ($wa['key_state'] === 'set'): ?><a class="button" href="<?php echo esc_url($wa['test_url']); ?>"><?php esc_html_e('Test connection', 'workforce-one'); ?></a><?php else: ?><span class="description"><?php esc_html_e('Save the key first.', 'workforce-one'); ?></span><?php endif; ?>
        <p class="description"><?php esc_html_e('Use a dedicated company number. Every message it receives can be read through the API; the plugin reads only messages from linked employees and stores no text.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Replies', 'workforce-one'); ?></th><td><div class="wfo-wa-note"><p><?php esc_html_e('Replies are read every minute by WP-Cron, which runs only when someone opens the site. For replies within a minute even at night, add a server cron (cPanel → Cron Jobs):', 'workforce-one'); ?></p>
        <code dir="ltr">* * * * * curl -fsS <?php echo esc_html($wa['wp_cron_url']); ?>?doing_wp_cron &gt;/dev/null</code>
        <?php if ($wa['cron_disabled']): ?><p><strong><?php esc_html_e('WP-Cron is turned off on this site (DISABLE_WP_CRON): the server cron above is required.', 'workforce-one'); ?></strong></p><?php endif; ?></div></td></tr>
    <tr><th scope="row"><?php esc_html_e('Sending limits (against bans)', 'workforce-one'); ?></th><td><div class="wfo-wa-grid">
        <?php foreach ([['person_daily', __('Per person a day', 'workforce-one')], ['person_hourly', __('Per person an hour', 'workforce-one')], ['site_daily', __('Whole site a day', 'workforce-one')],
            ['site_per_minute', __('Whole site a minute', 'workforce-one')], ['warmup_days', __('Warm-up days', 'workforce-one')], ['warmup_daily', __('A day during warm-up', 'workforce-one')],
            ['alert_failed_daily', __('Alert when this many fail in a day (0: off)', 'workforce-one')]] as [$k, $label]): ?>
            <label><?php echo esc_html($label); ?><input type="number" class="small-text" name="wa_<?php echo esc_attr($k); ?>" min="<?php echo (int) \WorkforceOne\WhatsApp\WhatsAppSettings::BOUNDS[$k][0]; ?>" max="<?php echo (int) \WorkforceOne\WhatsApp\WhatsAppSettings::BOUNDS[$k][1]; ?>" value="<?php echo (int) $s[$k]; ?>"></label>
        <?php endforeach; ?></div>
        <p class="description"><?php echo esc_html(sprintf(/* translators: %d: the gateway's current send interval */ __('A random 4–12 seconds between messages. We also advise setting "Send interval" at Unlimited Messaging to 10–15 seconds (now: %d).', 'workforce-one'), (int) ($h['interval'] ?? 5))); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Quiet hours', 'workforce-one'); ?></th><td>
        <label><?php esc_html_e('From', 'workforce-one'); ?> <input type="time" name="wa_quiet_from" value="<?php echo esc_attr($s['quiet_from']); ?>"></label>
        <label><?php esc_html_e('Until', 'workforce-one'); ?> <input type="time" name="wa_quiet_until" value="<?php echo esc_attr($s['quiet_until']); ?>"></label>
        <p class="description"><?php esc_html_e('Notifications wait until morning. Answers to what an employee sent (linking, STOP) go at any time. The same times turn quiet hours off.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('In the message', 'workforce-one'); ?></th><td>
        <label><input type="checkbox" name="wa_include_link" value="1" <?php checked((int) $s['include_link'], 1); ?>> <?php esc_html_e('Include the link to open it in the app', 'workforce-one'); ?></label>
        <p class="description"><?php esc_html_e('It helps people, but links from a new number can look like spam to WhatsApp.', 'workforce-one'); ?></p>
        <label><?php esc_html_e('If the number disconnects, notifications wait', 'workforce-one'); ?> <input type="number" class="small-text" name="wa_notify_ttl_hours" min="1" max="72" value="<?php echo (int) $s['notify_ttl_hours']; ?>"> <?php esc_html_e('hours', 'workforce-one'); ?></label></td></tr>
    <tr><th scope="row"><?php esc_html_e('What is sent and kept', 'workforce-one'); ?></th><td><ul class="wfo-wa-list">
        <li><?php esc_html_e('A neutral line for the kind of notification, the person\'s first name, and the link if it is on. Never the notification\'s own text (a reason, a sick-leave type, pay, a place), except a schedule change, which is sent as it is.', 'workforce-one'); ?></li>
        <li><?php esc_html_e('On the Free plan every message ends with "Sent with UnlimitedMessaging.app". Unlimited Messaging (EU) keeps messages for 30 days.', 'workforce-one'); ?></li>
        <li><?php esc_html_e('The plugin keeps a log (to whom and when, no text after a day) for 30 days. Numbers are stored sealed. Messages from numbers that are not linked are ignored, with no reply.', 'workforce-one'); ?></li>
        <li><?php esc_html_e('Each person confirms their number again every 180 days.', 'workforce-one'); ?></li></ul></td></tr>
<?php if ($wa['on'] && is_array($wa['approvals'] ?? null)): $ap = $wa['approvals']; $as = $ap['s']; /* at column 0: nothing printed while off */ ?>
    <tr><th scope="row"><?php esc_html_e('Approve leave from WhatsApp', 'workforce-one'); ?></th><td><div class="wfo-wa-approve-admin">
        <?php if ($wa['can']): ?><input type="hidden" name="wa_approve_present" value="1"><?php endif; ?>
        <label><input type="checkbox" name="wa_approve_leave" value="1" <?php checked((int) $as['leave'], 1); ?>> <b><?php esc_html_e('Turn on approving leave requests by replying on WhatsApp', 'workforce-one'); ?></b></label>
        <p class="description"><?php esc_html_e('Off by default. Each manager turns it on for themselves on My Profile.', 'workforce-one'); ?></p>
        <div class="wfo-wa-grid">
            <label><?php esc_html_e('Longest leave (days)', 'workforce-one'); ?><input type="number" class="small-text" name="wa_approve_max_days" min="0.5" max="30" step="0.5" value="<?php echo esc_attr((string) $as['max_days']); ?>"></label>
            <label><?php esc_html_e('Decisions per manager a day', 'workforce-one'); ?><input type="number" class="small-text" name="wa_approve_daily" min="1" max="100" value="<?php echo (int) $as['daily']; ?>"></label>
            <label><?php esc_html_e('Message valid (hours)', 'workforce-one'); ?><input type="number" class="small-text" name="wa_approve_hours" min="1" max="72" value="<?php echo (int) $as['hours']; ?>"></label>
        </div>
        <ul class="wfo-wa-list">
            <li><?php esc_html_e('The manager swipe-replies to the request message: 1 to approve, 2 and the reason to reject.', 'workforce-one'); ?></li>
            <li><?php esc_html_e('Only the level\'s approver or their substitute. Administrator levels and a manager while away: in the app.', 'workforce-one'); ?></li>
            <li><?php esc_html_e('Longer leave, a manager\'s own request, and leave cancellations: in the app. Requests already waiting when a manager turns it on stay in the app.', 'workforce-one'); ?></li>
            <li><?php esc_html_e('The messages wait for quiet hours, and go outside the daily message limits (up to the decisions a day per manager).', 'workforce-one'); ?></li>
        </ul>
        <p class="wfo-wa-risk"><?php esc_html_e('Anyone holding a manager\'s phone can decide within these limits. Every decision is in the Audit Log, and the manager gets an in-app notice of each one.', 'workforce-one'); ?></p>
        <?php if ($as['leave']): ?><p><?php echo esc_html(sprintf(/* translators: %d: managers */ _n('Turned on by %d manager', 'Turned on by %d managers', (int) $ap['approvers'], 'workforce-one'), (int) $ap['approvers'])); ?> · <a href="<?php echo esc_url($ap['log_url']); ?>"><?php esc_html_e('Approval messages in the log', 'workforce-one'); ?></a></p><?php endif; ?>
    </div></td></tr>
    <?php endif; ?>
<?php if ($wa['on'] && is_array($wa['lid'] ?? null)): $ld = $wa['lid']; /* hidden numbers, 3.31.181; at column 0: nothing printed while off */ ?>
    <tr><th scope="row"><?php esc_html_e('Hidden numbers', 'workforce-one'); ?></th><td><div class="wfo-wa-approve-admin">
        <?php if ($wa['can']): ?><input type="hidden" name="wa_lid_present" value="1"><?php endif; ?>
        <label><input type="checkbox" name="wa_lid" value="1" <?php checked((int) $ld['s']['on'], 1); ?>> <b><?php esc_html_e('Let people whose WhatsApp hides their number link by the code alone', 'workforce-one'); ?></b></label>
        <p class="description"><?php esc_html_e('Off by default. Some WhatsApp accounts send messages without their phone number (a hidden ID). With this on, sending START and the code from My Profile links that WhatsApp even though its number cannot be checked. Notifications and leave approval messages still go to the number the person typed; replies, STOP and approvals are read from the hidden ID.', 'workforce-one'); ?></p>
        <p class="wfo-wa-risk"><?php esc_html_e('The typed number is not checked for these people: if someone types a wrong number, their messages go to that number. Each link is in the Audit Log.', 'workforce-one'); ?></p>
        <p><?php echo esc_html(sprintf(/* translators: %d: messages */ __('Messages from hidden numbers in the last 30 days: %d', 'workforce-one'), (int) $ld['hidden'])); ?><?php if ($ld['s']['on']): ?> · <?php echo esc_html(sprintf(/* translators: %d: people */ __('Linked by code: %d', 'workforce-one'), (int) $ld['linked'])); ?><?php endif; ?></p>
    </div></td></tr>
<?php endif; ?>
    <?php if ($wa['on']): ?>
    <tr><th scope="row"><?php esc_html_e('Linked people', 'workforce-one'); ?></th><td>
        <p><?php echo esc_html(sprintf(/* translators: 1: linked, 2: waiting, 3: paused */ __('Linked: %1$d · Waiting: %2$d · Paused: %3$d', 'workforce-one'), (int) ($counts['confirmed'] ?? 0), (int) ($counts['pending'] ?? 0), (int) ($counts['paused'] ?? 0))); ?>
            <?php if ($wa['people'] === null && $wa['can']): ?> · <a href="<?php echo esc_url($wa['people_url']); ?>"><?php esc_html_e('Show the numbers', 'workforce-one'); ?></a> <span class="description"><?php esc_html_e('(written to the Audit Log)', 'workforce-one'); ?></span><?php endif; ?></p>
        <?php if (is_array($wa['people'])): ?>
            <table class="widefat striped wfo-wa-people"><thead><tr><th><?php esc_html_e('Employee', 'workforce-one'); ?></th><th><?php esc_html_e('Number', 'workforce-one'); ?></th><th><?php esc_html_e('State', 'workforce-one'); ?></th><th><?php esc_html_e('Linked on', 'workforce-one'); ?></th><th></th></tr></thead><tbody>
            <?php foreach ($wa['people'] as $p): ?><tr><td><?php echo esc_html($p['name']); ?></td><td dir="ltr"><?php echo esc_html($p['number']); ?></td><td><?php echo esc_html($people_states[$p['state']] ?? $p['state']); ?><?php if (($p['via'] ?? '') === 'lid'): ?> · <?php esc_html_e('by code (number hidden)', 'workforce-one'); ?><?php endif; ?></td><td><?php echo esc_html($p['since']); ?></td>
                <td><a href="<?php echo esc_url($p['off_url']); ?>"><?php esc_html_e('Turn off', 'workforce-one'); ?></a></td></tr><?php endforeach; ?>
            <?php if (!$wa['people']): ?><tr><td colspan="5"><?php esc_html_e('Nobody has linked a number yet.', 'workforce-one'); ?></td></tr><?php endif; ?>
            </tbody></table>
        <?php endif; ?></td></tr>
    <?php endif; ?>
</table></fieldset></div>
