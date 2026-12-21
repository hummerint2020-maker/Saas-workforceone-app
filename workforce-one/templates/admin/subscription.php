<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * wp-admin → Settings → Subscription (3.31.197, licensing observe only; docs/tasks/licensing-observe.md, mockup docs/mockups/subscription/).
 * Only when WFO_HQ_URL is set. Shows what HQ last said; nothing on this page changes how the site works.
 *
 * @var array<string,mixed>  $v               SubscriptionView::build()
 * @var array<string,string> $feature_labels  feature => label, for the features that differ
 * @var string               $done            the result of the last press of "Ask HQ now", or ''
 * @var string               $post_url
 * @var callable(int):string $when            a timestamp in the site's date and time format
 * @var callable(string):string $day          a YYYY-MM-DD day in the site's date format
 */

use WorkforceOne\Ui\Icons;

if (!defined('ABSPATH')) exit;

$results = [
    'ok'             => __('OK, the licence was verified', 'workforce-one'),
    'unverified'     => __('HQ answered, but the licence could not be verified', 'workforce-one'),
    'unauthorized'   => __('HQ refused the licence key', 'workforce-one'),
    'site_mismatch'  => __('HQ says this key belongs to another site', 'workforce-one'),
    'https_required' => __('HQ requires HTTPS', 'workforce-one'),
    'rejected'       => __('HQ refused the request', 'workforce-one'),
    'redirect'       => __('HQ answered with a redirect, which is not followed', 'workforce-one'),
    'network'        => __('HQ could not be reached', 'workforce-one'),
    'unavailable'    => __('HQ is unavailable for now', 'workforce-one'),
    'rate_limited'   => __('HQ asked to wait before the next check', 'workforce-one'),
    'bad_response'   => __('HQ gave an answer that could not be read', 'workforce-one'),
    'internal'       => __('The check stopped because of an error on this site', 'workforce-one'),
    'config'         => __('The settings in wp-config.php need fixing', 'workforce-one'),
];
$chips = [
    'ok' => ['shield', __('OK', 'workforce-one')], 'warn' => ['alert', __('Not verified', 'workforce-one')],
    'bad' => ['alert', __('Refused', 'workforce-one')], 'down' => ['alert', __('HQ not reachable', 'workforce-one')],
    'config' => ['alert', __('Settings need fixing', 'workforce-one')], 'idle' => ['clock', __('Not checked yet', 'workforce-one')],
];
$reasons = [
    'malformed'      => __('the licence is damaged', 'workforce-one'),
    'unknown_kid'    => __('it is signed with a key this site does not trust', 'workforce-one'),
    'bad_signature'  => __('the signature does not match', 'workforce-one'),
    'bad_version'    => __('the licence format is not known to this version', 'workforce-one'),
    'site_mismatch'  => __('the licence names another site', 'workforce-one'),
    'nonce_mismatch' => __('the licence answers another request', 'workforce-one'),
    'iat_future'     => __('the licence is dated in the future; check this server\'s clock', 'workforce-one'),
    'expired'        => __('the licence has expired; check this server\'s clock', 'workforce-one'),
    'bad_payload'    => __('the licence content is not complete', 'workforce-one'),
];
$problems = [
    'bad_url'             => __('WFO_HQ_URL is not a valid address.', 'workforce-one'),
    'http_url'            => __('WFO_HQ_URL must start with https://.', 'workforce-one'),
    'no_key'              => __('No licence key: set WFO_HQ_LICENSE_KEY_FILE (recommended) or WFO_HQ_LICENSE_KEY.', 'workforce-one'),
    'key_twice'           => __('Both WFO_HQ_LICENSE_KEY and WFO_HQ_LICENSE_KEY_FILE are set; keep only one.', 'workforce-one'),
    'bad_key'             => __('The licence key does not have the expected shape (43 characters).', 'workforce-one'),
    'key_file_unreadable' => __('The licence key file cannot be read.', 'workforce-one'),
    'bad_site_host'       => __('This site\'s address (Settings → General) has no valid host.', 'workforce-one'),
    'no_sodium'           => __('The PHP sodium extension is missing, so licences cannot be verified.', 'workforce-one'),
    'no_trusted_keys'     => __('No trusted HQ signing key is set, so no licence can be verified.', 'workforce-one'),
    'bad_plugin_version'  => __('This plugin\'s version number cannot be sent to HQ.', 'workforce-one'),
    'bad_trusted_keys'    => __('WFO_HQ_TRUSTED_KEYS is not a list, so the signing keys shipped with the plugin are used.', 'workforce-one'),
];
$modes = [
    'full' => __('Full', 'workforce-one'), 'limited' => __('Limited', 'workforce-one'),
    'blocked' => __('Blocked', 'workforce-one'), 'setup' => __('Setup', 'workforce-one'),
];
$statuses = [
    'pending_setup' => __('Waiting for setup', 'workforce-one'), 'trial' => __('Trial', 'workforce-one'),
    'active' => __('Active', 'workforce-one'), 'past_due' => __('Payment overdue', 'workforce-one'),
    'limited' => __('Limited', 'workforce-one'), 'suspended' => __('Suspended', 'workforce-one'),
    'cancelled' => __('Cancelled', 'workforce-one'), 'none' => __('No subscription', 'workforce-one'),
];
$triggers = [
    'cron' => __('Schedule (every 12 hours)', 'workforce-one'), 'retry' => __('Retry after a failed check', 'workforce-one'),
    'button' => __('The "Ask HQ now" button', 'workforce-one'),
];
$limit_labels = ['max_employees' => __('Employees', 'workforce-one'), 'max_daily_workers' => __('Daily workers', 'workforce-one')];
$word = static function (array $map, string $code): string { return $map[$code] ?? $code; };

$result = (string) $v['result'];
$tone = (string) $v['tone'];
$chip = $chips[$tone] ?? $chips['idle'];
$licence = is_array($v['licence']) ? $v['licence'] : null;
$sent = is_array($v['sent']) ? $v['sent'] : null;

$result_text = $result === '' ? __('No check yet', 'workforce-one') : $word($results, $result);
if ($result === 'unverified' && $v['reason'] !== '') {
    /* translators: 1: what HQ's answer was, 2: why it was not accepted */
    $result_text = sprintf(__('%1$s: %2$s', 'workforce-one'), $result_text, $word($reasons, (string) $v['reason']));
} elseif ($result === 'config' && $v['reason'] !== '') {
    $result_text = $word($problems, (string) $v['reason']);
} elseif ($result === 'network' && $v['reason'] !== '') {
    /* translators: %s: the network error code, e.g. http_request_failed */
    $result_text .= ' (' . sprintf(__('error %s', 'workforce-one'), (string) $v['reason']) . ')';
} elseif ((int) $v['http'] > 0 && $result !== 'ok') {
    /* translators: 1: the HTTP status, 2: HQ's error code or nothing */
    $result_text .= ' (' . trim(sprintf(__('HTTP %1$d %2$s', 'workforce-one'), (int) $v['http'], (string) $v['hq_code'])) . ')';
}

$notice = '';
$notice_ok = false;
if ($done === 'wait' && (int) $v['retry_until'] > 0) {
    /* translators: %s: a date and time */
    $notice = sprintf(__('HQ asked to wait until %s before the next check.', 'workforce-one'), $when((int) $v['retry_until']));
} elseif ($done === 'wait') {
    $notice = __('HQ was asked a moment ago. Try again in a minute.', 'workforce-one');
} elseif ($done === 'ok') {
    $notice = __('HQ answered and the licence was verified.', 'workforce-one');
    $notice_ok = true;
} elseif ($done !== '' && isset($results[$done])) {
    /* translators: %s: what happened, e.g. "HQ could not be reached" */
    $notice = sprintf(__('HQ was asked: %s.', 'workforce-one'), $results[$done]);
}
?>
<div class="wrap wfo-sub">
    <div class="wfo-sub-head">
        <h1><?php esc_html_e('Subscription', 'workforce-one'); ?></h1>
        <span class="wfo-sub-chip is-<?php echo esc_attr($tone); ?>"><?php echo Icons::svg($chip[0], 16, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?><span><?php echo esc_html($chip[1]); ?></span></span>
        <form class="wfo-sub-refresh" method="post" action="<?php echo esc_url($post_url); ?>">
            <input type="hidden" name="action" value="ews_license_refresh">
            <?php wp_nonce_field('ews_license_refresh'); ?>
            <?php if (!$v['can_ask'] && (int) $v['ask_until'] > 0 && $tone !== 'config'): ?>
                <span class="description"><?php
                    /* translators: %s: a date and time */
                    echo esc_html(sprintf(__('Next check possible after %s', 'workforce-one'), $when((int) $v['ask_until'])));
                ?></span>
            <?php endif; ?>
            <button type="submit" class="button button-secondary"<?php disabled(!$v['can_ask']); ?>><?php echo Icons::svg('refresh', 16, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?><?php esc_html_e('Ask HQ now', 'workforce-one'); ?></button>
        </form>
    </div>

    <?php if ($notice !== ''): ?>
        <div class="notice <?php echo $notice_ok ? 'notice-success' : 'notice-warning'; ?> is-dismissible" role="status"><p><?php echo esc_html($notice); ?></p></div>
    <?php endif; ?>

    <div class="wfo-sub-note is-info"><?php echo Icons::svg('info', 18, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?><p><?php esc_html_e('For information only: nothing is enforced in this version. The site works as it does today whatever HQ answers.', 'workforce-one'); ?></p></div>

    <?php if ($v['test_mode']): ?>
        <div class="wfo-sub-note is-bad"><?php echo Icons::svg('alert', 18, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?><p><?php esc_html_e('WFO_HQ_ALLOW_HTTP is set: the licence key may travel without encryption. Use it for tests only and remove it on a live site.', 'workforce-one'); ?></p></div>
    <?php endif; ?>

    <?php if ($v['problems'] !== []): ?>
        <div class="wfo-sub-note <?php echo $tone === 'config' ? 'is-bad' : 'is-warn'; ?>"><?php echo Icons::svg('alert', 18, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?><div>
            <p><b><?php esc_html_e('Settings in wp-config.php', 'workforce-one'); ?></b></p>
            <ul><?php foreach ($v['problems'] as $p): ?><li><?php echo esc_html($word($problems, (string) $p)); ?></li><?php endforeach; ?></ul>
        </div></div>
    <?php endif; ?>

    <?php if (in_array($result, ['unverified', 'unauthorized', 'site_mismatch', 'https_required', 'rejected', 'redirect'], true)): ?>
        <div class="wfo-sub-note is-bad"><?php echo Icons::svg('alert', 18, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?><p><?php echo esc_html($result_text); ?>. <?php esc_html_e('Nothing changes on this site; contact the Workforce One team with the technical details below.', 'workforce-one'); ?></p></div>
    <?php elseif (in_array($result, ['network', 'unavailable', 'rate_limited', 'bad_response', 'internal'], true)): ?>
        <div class="wfo-sub-note is-warn"><?php echo Icons::svg('alert', 18, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?><p><?php echo esc_html($result_text); ?>. <?php esc_html_e('Nothing changes on this site; the next scheduled check will try again.', 'workforce-one'); ?></p></div>
    <?php endif; ?>

    <?php if ($v['skew'] !== null): ?>
        <div class="wfo-sub-note is-warn"><?php echo Icons::svg('clock', 18, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?><p><?php
            /* translators: %d: minutes */
            echo esc_html(sprintf(__('This server\'s clock differs from HQ\'s by about %d minutes. Ask your host to fix the server time.', 'workforce-one'), (int) round(abs((int) $v['skew']) / 60)));
        ?></p></div>
    <?php endif; ?>

    <?php if ($licence === null): ?>
        <section class="wfo-sub-card is-empty"><?php echo Icons::svg('info', 18, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?><p><?php esc_html_e('No licence from HQ yet. The first scheduled check runs within an hour of turning this on.', 'workforce-one'); ?></p></section>
    <?php else: ?>
        <section class="wfo-sub-card">
            <h2><?php esc_html_e('Last good licence from HQ', 'workforce-one'); ?></h2>
            <dl class="wfo-sub-dl">
                <dt><?php esc_html_e('Mode HQ reports', 'workforce-one'); ?></dt><dd><b><?php echo esc_html($word($modes, (string) $licence['mode'])); ?></b></dd>
                <dt><?php esc_html_e('Subscription status', 'workforce-one'); ?></dt><dd><?php echo esc_html($word($statuses, (string) $licence['status'])); ?></dd>
                <dt><?php esc_html_e('Plan', 'workforce-one'); ?></dt><dd><?php
                    if ($licence['plan'] === null || (string) $licence['plan'] === '') {
                        esc_html_e('No plan', 'workforce-one');
                    } else {
                        /* translators: 1: plan name, 2: plan version number */
                        echo esc_html(sprintf(__('%1$s · version %2$d', 'workforce-one'), (string) $licence['plan'], (int) $licence['plan_version']));
                    }
                ?></dd>
                <?php if (is_string($licence['period_end']) && $licence['period_end'] !== ''): ?>
                    <dt><?php esc_html_e('Current period ends', 'workforce-one'); ?></dt><dd><?php echo esc_html($day($licence['period_end'])); ?></dd>
                <?php endif; ?>
                <?php if ($licence['next_mode'] !== null): ?>
                    <dt><?php esc_html_e('Next step', 'workforce-one'); ?></dt><dd><?php
                        /* translators: 1: a mode, e.g. Limited, 2: a date and time */
                        echo esc_html(sprintf(__('%1$s from %2$s', 'workforce-one'), $word($modes, (string) $licence['next_mode']), $when((int) $licence['next_at'])));
                    ?></dd>
                <?php endif; ?>
                <dt><?php esc_html_e('Valid until', 'workforce-one'); ?></dt><dd><?php echo esc_html($when((int) $licence['exp'])); ?>
                    <?php if ($licence['expired']): ?> <span class="wfo-sub-tag is-bad"><?php esc_html_e('Expired', 'workforce-one'); ?></span><?php endif; ?></dd>
                <dt><?php esc_html_e('Received', 'workforce-one'); ?></dt><dd><?php echo esc_html($when((int) $licence['ok_at'])); ?></dd>
            </dl>
        </section>

        <section class="wfo-sub-card">
            <h2><?php esc_html_e('Limits and features', 'workforce-one'); ?></h2>
            <?php if ($v['limits'] !== []): ?>
                <table class="widefat striped wfo-sub-table">
                    <thead><tr><th><?php esc_html_e('Limit', 'workforce-one'); ?></th><th class="num"><?php esc_html_e('In the plan', 'workforce-one'); ?></th><th class="num"><?php esc_html_e('On this site now', 'workforce-one'); ?></th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($v['limits'] as $row): ?>
                        <tr<?php echo $row['over'] ? ' class="is-over"' : ''; ?>>
                            <td><?php echo esc_html($word($limit_labels, (string) $row['key'])); ?></td>
                            <td class="num"><?php echo esc_html(number_format_i18n((int) $row['limit'])); ?></td>
                            <td class="num"><?php echo esc_html(number_format_i18n((int) $row['now'])); ?></td>
                            <td><?php if ($row['over']): ?><span class="wfo-sub-tag is-warn"><?php esc_html_e('Above the plan (not enforced yet)', 'workforce-one'); ?></span><?php else: esc_html_e('Within the plan', 'workforce-one'); endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <h3><?php esc_html_e('Features', 'workforce-one'); ?></h3>
            <?php if ($v['features'] !== []): ?>
                <table class="widefat striped wfo-sub-table">
                    <thead><tr><th><?php esc_html_e('Feature', 'workforce-one'); ?></th><th><?php esc_html_e('In the plan', 'workforce-one'); ?></th><th><?php esc_html_e('On this site', 'workforce-one'); ?></th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($v['features'] as $f): ?>
                        <tr class="is-diff">
                            <td><?php echo esc_html($feature_labels[$f['name']] ?? (string) $f['name']); ?></td>
                            <td><?php echo $f['plan'] ? esc_html__('Allowed', 'workforce-one') : esc_html__('Not in the plan', 'workforce-one'); ?></td>
                            <td><?php echo $f['site'] ? esc_html__('On', 'workforce-one') : esc_html__('Off', 'workforce-one'); ?></td>
                            <td><span class="wfo-sub-tag is-warn"><?php esc_html_e('Differs (not enforced yet)', 'workforce-one'); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <p class="description"><?php
                /* translators: %s: a number of features */
                echo esc_html(sprintf(_n('%s feature matches the plan.', '%s features match the plan.', (int) $v['features_matching'], 'workforce-one'), number_format_i18n((int) $v['features_matching'])));
            ?></p>
        </section>
    <?php endif; ?>

    <section class="wfo-sub-card">
        <h2><?php esc_html_e('Last check', 'workforce-one'); ?></h2>
        <dl class="wfo-sub-dl">
            <dt><?php esc_html_e('Last attempt', 'workforce-one'); ?></dt><dd><?php echo esc_html($when((int) $v['attempt_at'])); ?></dd>
            <dt><?php esc_html_e('Result', 'workforce-one'); ?></dt><dd><?php echo esc_html($result_text); ?></dd>
            <?php if ((string) $v['trigger'] !== ''): ?>
                <dt><?php esc_html_e('Started by', 'workforce-one'); ?></dt><dd><?php echo esc_html($word($triggers, (string) $v['trigger'])); ?></dd>
            <?php endif; ?>
            <?php if ((int) $v['failures'] > 1): ?>
                <dt><?php esc_html_e('Failed checks in a row', 'workforce-one'); ?></dt><dd><?php echo esc_html(number_format_i18n((int) $v['failures'])); ?></dd>
            <?php endif; ?>
            <?php if ((int) $v['retry_until'] > 0): ?>
                <dt><?php esc_html_e('HQ asked to wait until', 'workforce-one'); ?></dt><dd><?php echo esc_html($when((int) $v['retry_until'])); ?></dd>
            <?php endif; ?>
            <?php if ($sent !== null): ?>
                <dt><?php esc_html_e('What was sent to HQ', 'workforce-one'); ?></dt><dd><?php
                    /* translators: 1: employees, 2: daily workers, 3: plugin version */
                    echo esc_html(sprintf(__('%1$s employees · %2$s daily workers · version %3$s · mode applied: none', 'workforce-one'), number_format_i18n((int) ($sent['employees'] ?? 0)), number_format_i18n((int) ($sent['daily_workers'] ?? 0)), (string) ($sent['plugin_version'] ?? '')));
                ?></dd>
            <?php endif; ?>
        </dl>
    </section>

    <details class="wfo-sub-tech">
        <summary><?php esc_html_e('Technical details', 'workforce-one'); ?></summary>
        <dl class="wfo-sub-dl">
            <dt><?php esc_html_e('HQ', 'workforce-one'); ?></dt><dd><code><?php echo esc_html((string) $v['hq']); ?></code></dd>
            <dt><?php esc_html_e('Licence key', 'workforce-one'); ?></dt><dd><?php if ((string) $v['key_prefix'] !== ''): ?><code><?php echo esc_html((string) $v['key_prefix']); ?>…</code> · <?php echo $v['key_source'] === 'file' ? esc_html__('from a file', 'workforce-one') : esc_html__('from wp-config.php', 'workforce-one'); ?><?php else: esc_html_e('not set', 'workforce-one'); endif; ?></dd>
            <dt><?php esc_html_e('Trusted signing keys', 'workforce-one'); ?></dt><dd><?php echo $v['kids'] !== [] ? esc_html(implode(', ', array_map('strval', $v['kids']))) : esc_html__('none', 'workforce-one'); ?></dd>
            <?php if ($result !== '' && $result !== 'ok'): ?>
                <dt><?php esc_html_e('Last result code', 'workforce-one'); ?></dt><dd><code><?php echo esc_html(trim($result . ' ' . (string) $v['reason'] . ' ' . (string) $v['hq_code'])); ?></code></dd>
            <?php endif; ?>
        </dl>
    </details>
</div>
