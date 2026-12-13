<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * The WhatsApp log (3.31.178, docs/tasks/whatsapp-log.md, mockups docs/mockups/whatsapp/log*.html).
 *
 * @var string $base the page's URL
 * @var array<string,mixed> $filter LogFilter::fromQuery()
 * @var array<string,string> $kinds kind => label
 * @var array<string,string> $buckets bucket => label
 * @var array<string,string> $reasons reason => sentence
 * @var array<int,string> $people linked people, user id => name
 * @var array<string,mixed>|null $person one person's view, or null for the log
 * @var array<string,array{today:int,week:int,parts:array<string,array{today:int,week:int}>}> $summary (the log only)
 * @var array{rows:list<array<string,mixed>>,older:int,newer:int} $page (the log only)
 * @var bool $can_numbers
 * @var string $csv_url
 * @var bool $alert the daily failure alert went today
 */
if (!defined('ABSPATH')) exit;
$f = $filter;
$keep = array_filter(['outcome' => $f['bucket'], 'user' => $f['user'] ?: null, 'kind' => $f['kind'], 'period' => $f['period'],
    'from' => $f['period'] === 'custom' ? $f['from'] : null, 'to' => $f['period'] === 'custom' ? $f['to'] : null]);
$url = static function (array $args) use ($base) { return add_query_arg($args, $base); };
$st = static function (string $tone, string $text) { return '<span class="wfo-wa-st is-' . esc_attr($tone) . '">' . esc_html($text) . '</span>'; };
$tones = ['sent' => 'ok', 'delivered' => 'ok', 'waiting' => 'wait', 'failed' => 'bad', 'not_sent' => 'off'];
?>
<div class="wrap wfo-wl">
<?php if ($person): $p = $person; ?>
    <p><a href="<?php echo esc_url($base); ?>"><?php esc_html_e('← The WhatsApp log', 'workforce-one'); ?></a></p>
    <h1><?php echo esc_html(sprintf(/* translators: %s: employee */ __('Why didn\'t %s get it?', 'workforce-one'), $p['name'])); ?></h1>
    <div class="wfo-wl-person">
        <div><h2><?php esc_html_e('Their WhatsApp', 'workforce-one'); ?></h2><dl>
            <dt><?php esc_html_e('State', 'workforce-one'); ?></dt><dd><?php echo $st($p['linked'] ? 'ok' : 'off', $p['state']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $st ?></dd>
            <dt><?php esc_html_e('Linked since', 'workforce-one'); ?></dt><dd><?php echo esc_html($p['since']); ?></dd>
            <dt><?php esc_html_e('Confirm again by', 'workforce-one'); ?></dt><dd><?php echo esc_html($p['reconfirm']); ?></dd>
            <dt><?php esc_html_e('Undeliverable', 'workforce-one'); ?></dt><dd><?php echo (int) $p['undeliverable']; ?></dd>
            <dt><?php esc_html_e('Number', 'workforce-one'); ?></dt><dd><bdi dir="ltr"><?php echo esc_html($p['number']); ?></bdi>
                <?php if ($can_numbers && !$p['number_shown'] && $p['number_url'] !== ''): ?> <a href="<?php echo esc_url($p['number_url']); ?>"><?php esc_html_e('Show (audited)', 'workforce-one'); ?></a><?php endif; ?></dd>
        </dl></div>
        <div><h2><?php esc_html_e('Would they get it now?', 'workforce-one'); ?></h2><ul class="wfo-wl-matrix">
            <?php foreach ($p['matrix'] as $m): ?><li><?php echo $st($m['yes'] ? 'ok' : 'off', $m['yes'] ? __('Yes', 'workforce-one') : __('No', 'workforce-one')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $st ?> <?php echo esc_html($m['kind']); ?><?php if ($m['why'] !== ''): ?> <small>— <?php echo esc_html($m['why']); ?></small><?php endif; ?></li><?php endforeach; ?>
        </ul></div>
    </div>
    <h2><?php esc_html_e('Their latest notifications (7 days)', 'workforce-one'); ?></h2>
    <p class="description"><?php esc_html_e('Kind, time and title only; the notification\'s text is never shown.', 'workforce-one'); ?></p>
    <table class="widefat striped wfo-wl-table"><thead><tr><th><?php esc_html_e('When', 'workforce-one'); ?></th><th><?php esc_html_e('Kind', 'workforce-one'); ?></th><th><?php esc_html_e('Title', 'workforce-one'); ?></th><th><?php esc_html_e('On WhatsApp', 'workforce-one'); ?></th></tr></thead><tbody>
    <?php foreach ($p['notes'] as $n): ?><tr><td><?php echo esc_html($n['at']); ?></td><td><?php echo esc_html($n['kind']); ?></td><td><?php echo esc_html($n['title']); ?></td>
        <td><?php echo $st($n['tone'], $n['word']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $st ?><?php if ($n['why'] !== ''): ?><br><small><?php echo esc_html($n['why']); ?></small><?php endif; ?></td></tr><?php endforeach; ?>
    <?php if (!$p['notes']): ?><tr><td colspan="4"><?php esc_html_e('No notification in the last 7 days.', 'workforce-one'); ?></td></tr><?php endif; ?>
    </tbody></table>
<?php else: ?>
    <h1><?php esc_html_e('WhatsApp log', 'workforce-one'); ?></h1>
    <p class="description"><?php esc_html_e('Every WhatsApp message for a linked employee and what happened to it. Notifications not sent because a person is not linked or a kind is off are counted per day, with no row per notification. Kept 30 days.', 'workforce-one'); ?></p>
    <?php if ($alert): ?><div class="notice notice-error inline"><p><strong><?php echo esc_html(sprintf(/* translators: %d: messages */ __('%d messages failed today.', 'workforce-one'), (int) $summary['failed']['today'])); ?></strong> <a href="<?php echo esc_url($url(['outcome' => 'failed', 'period' => 'today'])); ?>"><?php esc_html_e('See which', 'workforce-one'); ?></a></p></div><?php endif; ?>
    <div class="wfo-wl-cards">
    <?php foreach ($buckets as $b => $label): $c = $summary[$b]; ?>
        <a class="wfo-wl-card is-<?php echo esc_attr($tones[$b]); ?>" href="<?php echo esc_url($url(['outcome' => $b, 'period' => 'today'])); ?>"><span><?php echo esc_html($label); ?></span><strong><?php echo (int) $c['today']; ?></strong>
            <small><?php echo esc_html(sprintf(/* translators: %d: count */ __('Last 7 days: %d', 'workforce-one'), (int) $c['week'])); ?></small>
            <?php if ($c['parts']): ?><ul><?php foreach ($c['parts'] as $r => $n): if ($r === 'delivered') continue; ?><li><span><?php echo esc_html($r === 'read' ? __('read', 'workforce-one') : rtrim($reasons[$r] ?? $r, '.')); ?></span><b><?php echo (int) $n['today']; ?> / <?php echo (int) $n['week']; ?></b></li><?php endforeach; ?></ul><?php endif; ?>
        </a>
    <?php endforeach; ?>
    </div>
    <form class="wfo-wl-filters" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>"><input type="hidden" name="page" value="ews31-whatsapp-log">
        <label><?php esc_html_e('Outcome', 'workforce-one'); ?><select name="outcome"><option value=""><?php esc_html_e('All', 'workforce-one'); ?></option><?php foreach ($buckets as $b => $label): ?><option value="<?php echo esc_attr($b); ?>" <?php selected($f['bucket'], $b); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
        <label><?php esc_html_e('Employee', 'workforce-one'); ?><select name="user"><option value=""><?php esc_html_e('All', 'workforce-one'); ?></option><?php foreach ($people as $uid => $name): ?><option value="<?php echo (int) $uid; ?>" <?php selected($f['user'], (int) $uid); ?>><?php echo esc_html($name); ?></option><?php endforeach; ?></select></label>
        <label><?php esc_html_e('Kind', 'workforce-one'); ?><select name="kind"><option value=""><?php esc_html_e('All', 'workforce-one'); ?></option><?php foreach ($kinds as $k => $label): ?><option value="<?php echo esc_attr($k); ?>" <?php selected($f['kind'], $k); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
        <label><?php esc_html_e('Period', 'workforce-one'); ?><select name="period"><?php foreach (['today' => __('Today', 'workforce-one'), '7' => __('Last 7 days', 'workforce-one'), '30' => __('Last 30 days', 'workforce-one'), 'custom' => __('From … to …', 'workforce-one')] as $k => $label): ?><option value="<?php echo esc_attr($k); ?>" <?php selected($f['period'], $k); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
        <label><?php esc_html_e('From', 'workforce-one'); ?><input type="date" name="from" value="<?php echo esc_attr($f['from']); ?>"></label>
        <label><?php esc_html_e('To', 'workforce-one'); ?><input type="date" name="to" value="<?php echo esc_attr($f['to']); ?>"></label>
        <button class="button"><?php esc_html_e('Show', 'workforce-one'); ?></button>
        <a class="button" href="<?php echo esc_url($csv_url); ?>"><?php echo esc_html($can_numbers ? __('Export CSV (with numbers)', 'workforce-one') : __('Export CSV', 'workforce-one')); ?></a>
    </form>
    <p class="description"><?php esc_html_e('Not sent because the person is not linked or the kind is off: counted only (above), not listed.', 'workforce-one'); ?></p>
    <table class="widefat striped wfo-wl-table"><thead><tr><th><?php esc_html_e('When', 'workforce-one'); ?></th><th><?php esc_html_e('Employee', 'workforce-one'); ?></th><th><?php esc_html_e('Kind', 'workforce-one'); ?></th><th><?php esc_html_e('What happened', 'workforce-one'); ?></th></tr></thead><tbody>
    <?php foreach ($page['rows'] as $r): ?><tr><td><?php echo esc_html($r['at']); ?></td><td><a href="<?php echo esc_url($url(['person' => $r['user_id']])); ?>"><?php echo esc_html($r['name']); ?></a></td><td><?php echo esc_html($r['kind']); ?></td>
        <td><?php echo $st($r['tone'], $r['word']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $st ?><?php if ($r['why'] !== ''): ?><br><small><?php echo esc_html($r['why']); ?></small><?php endif; ?>
            <?php if (($r['reply'] ?? '') !== ''): ?><br><small class="wfo-wl-reply"><?php echo esc_html(sprintf(/* translators: %s: what the manager did */ __('Reply: %s', 'workforce-one'), $r['reply'])); ?></small><?php endif; ?></td></tr><?php endforeach; ?>
    <?php if (!$page['rows']): ?><tr><td colspan="4"><?php esc_html_e('No message for this filter.', 'workforce-one'); ?></td></tr><?php endif; ?>
    </tbody></table>
    <p class="wfo-wl-pager">
        <?php if ($page['newer']): ?><a class="button" href="<?php echo esc_url($url($keep + ['after' => $page['newer']])); ?>"><?php esc_html_e('← Newer', 'workforce-one'); ?></a><?php endif; ?>
        <?php if ($page['older']): ?><a class="button" href="<?php echo esc_url($url($keep + ['before' => $page['older']])); ?>"><?php esc_html_e('Older →', 'workforce-one'); ?></a><?php endif; ?>
    </p>
<?php endif; ?>
</div>
