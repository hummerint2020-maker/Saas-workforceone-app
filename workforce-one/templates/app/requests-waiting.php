<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app → My requests, waiting first (3.31.202, docs/tasks/requests-waiting-first.md, mockup docs/mockups/requests-waiting-first/):
 * the requests waiting for a decision on top (with whom, since when, which step), a letter ready to download or collect, then the
 * history by month. A request opens in place: its levels, its notes and files, and what can be done with it (the same forms as the
 * page as it was, templates/app/request-action.php). Only while ews_feature_requests_waiting_first is on.
 * Styles: assets/css/app-requests-waiting.css; script: assets/js/requests-waiting.js. Rules: src/Requests/WaitingFirst.php.
 *
 * @var array{waiting:list<array<string,mixed>>,ready:list<array<string,mixed>>,history:list<array<string,mixed>>,older:bool,all:bool,kind:string,page:int,more:bool,any:bool} $wf
 * @var string $post_url
 * @var array{type:string,text:string}|null $notice
 * @var string $filter
 * @var string $base_url
 * @var array<string,mixed> $new      the New request sheet (templates/app/new-request.php)
 * @var bool $open_new
 * @var array{balances:list<array<string,mixed>>,kind:string,page:int,more:bool,all_url:string,leave_url:string,shown:bool}|null $leave
 * @var array{left:int,limit:int,used:int,after:string}|null $cx_balance
 * @var string $today
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Requests\WaitingFirst;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup; $head and $body print escaped text
$num = static function ($n): string { return number_format_i18n((float) $n); };
$labels = ['waiting' => __('Waiting', 'workforce-one'), 'approved' => __('Approved', 'workforce-one'), 'rejected' => __('Rejected', 'workforce-one'), 'withdrawn' => __('Withdrawn', 'workforce-one'), 'cancelled' => __('Cancelled', 'workforce-one'), 'expired' => __('Expired', 'workforce-one')];
$icons = ['leave' => 'leave', 'early' => 'logout', 'overtime' => 'overtime', 'correction' => 'clock', 'swap' => 'swap', 'advance' => 'cash', 'letter' => 'file', 'schedule' => 'calendar'];
$rw_keep = true;
$filter = isset($labels[$filter]) ? $filter : '';
$pct = static function ($left, $of): int { return (float) $of > 0 ? (int) round(min(100, max(0, (float) $left / (float) $of * 100))) : 0; };
$since = static function (string $at) use ($today, $num): string {
    $d = WaitingFirst::waitDays($at, $today);
    if ($d === null) return '';
    /* translators: %s: number of days a request has been waiting */
    return $d === 0 ? __('since today', 'workforce-one') : ($d === 1 ? __('since yesterday', 'workforce-one') : sprintf(_n('for %s day', 'for %s days', $d, 'workforce-one'), $num($d)));
};
// The balances: the leave types, then corrections left this month.
$bals = [];
foreach ($leave ? (array) $leave['balances'] : [] as $t) {
    $has = $t['deducts'] && $t['available'] !== '';
    $bals[] = [$t['name'], $has ? $t['available'] : '—', $has ? sprintf(/* translators: %s: days a year */ __('of %s days', 'workforce-one'), $t['of'] ?? '') : __('No balance deduction', 'workforce-one'), $has ? $pct($t['available'], $t['of'] ?? 0) : 0, ''];
}
if ($cx_balance) $bals[] = [__('Corrections', 'workforce-one'), $num($cx_balance['left']), $cx_balance['after'] === 'hr' ? __('None left this month · the next ones go to HR', 'workforce-one') : ($cx_balance['after'] === 'refuse' ? __('None left this month', 'workforce-one') : sprintf(/* translators: %s: corrections a month */ __('of %s this month', 'workforce-one'), $num($cx_balance['limit']))), $pct($cx_balance['left'], $cx_balance['limit']), $cx_balance['after'] !== '' ? ' is-' . $cx_balance['after'] : ''];
/** A request's icon and its two lines: words only, it is printed inside a <summary>. */
$head = static function (array $it, int $size = 18) use ($icons): string {
    return '<span class="wfo-rw-ico" aria-hidden="true">' . Icons::svg($icons[$it['tone']] ?? 'file', $size, 2) . '</span><span class="wfo-rw-tx"><b dir="auto">' . esc_html($it['name'] ?? $it['title']) . '</b><small dir="auto">' . esc_html($it['line'] ?? $it['sub']) . '</small>';
};
/** What opens under a request: its levels, notes, files, when it was sent and what can be done with it. */
$body = static function (array $it, string $title) use ($post_url, $new, $num, $rw_keep) {
    $p = $it['path'];
    ?><div class="wfo-rw-more">
        <?php if ($p && $p['steps']): ?><h4><?php echo esc_html($title); ?></h4>
<?php include __DIR__ . '/request-path.php'; ?>
        <?php endif; ?>
        <?php if (($it['detail'] ?? '') !== ''): ?><p class="wfo-rw-sent"><?php echo esc_html($it['detail']); ?></p><?php endif; ?>
        <?php if (($it['note'] ?? '') !== '' && $it['state'] !== 'rejected'): ?><p class="wfo-apv-why"><?php echo esc_html($it['note']); ?></p><?php endif; ?>
<?php if (!empty($it['files'])): $lf = $it['files']; include __DIR__ . '/leave-files.php'; endif; ?>
<?php if (!empty($it['sc_days'])): $sc_days = $it['sc_days']; $sc_class = 'is-mini'; $sc_change = false; include __DIR__ . '/sc-days.php'; endif; ?>
        <p class="wfo-rw-sent"><?php echo esc_html(sprintf(!empty($it['sent_leave']) ? /* translators: %s: date and time the leave itself was asked for */ __('Leave sent %s', 'workforce-one') : /* translators: %s: date and time */ __('Sent %s', 'workforce-one'), date_i18n('D j M, H:i', strtotime((string) $it['when'])))); ?></p>
        <?php if (($it['download'] ?? '') !== ''): ?><a class="wfo-apv-btn is-ok wfo-hl-dl" href="<?php echo esc_url($it['download']); ?>" target="_blank" rel="noopener"><?php echo Icons::svg('download', 16, 2); ?><?php esc_html_e('Download the letter (PDF)', 'workforce-one'); ?></a><?php endif; ?>
<?php include __DIR__ . '/request-action.php'; ?>
    </div><?php
};
$chev = '<span class="wfo-rw-chev" aria-hidden="true">' . Icons::svg('chevron', 16, 2.4) . '</span>';
$here = $wf['kind'] === 'leave' && $leave ? $leave['leave_url'] : ($wf['all'] ? add_query_arg('req_older', 1, $base_url) : $base_url);
$history = $filter !== '' ? array_values(array_filter($wf['history'], static function ($it) use ($filter) { return $it['state'] === $filter; })) : $wf['history'];
$only_waiting = $filter === 'waiting' && $wf['page'] === 1;
$page_url = static function (int $n) use ($here, $filter): string { return add_query_arg(array_filter(['req_state' => $filter, 'req_page' => $n > 1 ? $n : null]), $here) . '#wfo-rw-history'; };
?>
<div class="wfo-apv is-mine wfo-rw">
    <?php if (!empty($new['kinds'])): ?><button type="button" class="wfo-rw-fab" data-wfo-sheet="wfo-new-sheet" data-rw-fab><?php echo Icons::svg('plus', 20, 2.4); ?><span><?php esc_html_e('New request', 'workforce-one'); ?></span></button><?php endif; ?>
    <?php if ($notice): ?><div class="wfo-apv-toast is-<?php echo esc_attr($notice['type']); ?>" role="status"><?php echo esc_html($notice['text']); ?></div><?php endif; ?>
    <?php if ($bals): ?>
    <section class="wfo-rw-side wfo-rw-box" aria-labelledby="wfo-rw-bal-h">
        <h3 id="wfo-rw-bal-h"><?php esc_html_e('Your balance', 'workforce-one'); ?></h3>
        <?php if ($leave && $leave['balances']): ?><p class="wfo-rw-sent"><?php esc_html_e('This year · after requests waiting', 'workforce-one'); ?></p><?php endif; ?>
        <ul class="wfo-rw-bals">
        <?php foreach ($bals as [$b_name, $b_left, $b_of, $b_pct, $b_cls]): ?>
            <li class="wfo-rw-bal<?php echo esc_attr($b_cls); ?>"><span dir="auto"><?php echo esc_html($b_name); ?></span><b><?php echo esc_html($b_left); ?></b><small><?php echo esc_html($b_of); ?></small><i aria-hidden="true"><u style="width:<?php echo (int) $b_pct; ?>%"></u></i></li>
        <?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>
    <div class="wfo-rw-main">
    <?php if (!$wf['any']): ?>
        <div class="wfo-rw-box wfo-rw-empty"><span class="wfo-rw-ico" aria-hidden="true"><?php echo Icons::svg('file', 24, 2); ?></span><strong><?php esc_html_e('You have no requests yet.', 'workforce-one'); ?></strong><p><?php esc_html_e('Leave, overtime, early leave, corrections and swaps you ask for show here, with who decides them.', 'workforce-one'); ?></p></div>
    <?php else: ?>
    <?php if ($wf['page'] === 1): ?>
        <?php if ($wf['waiting']): ?>
        <h2 class="wfo-rw-h"><?php esc_html_e('Waiting for a decision', 'workforce-one'); ?> <em><?php echo esc_html($num(count($wf['waiting']))); ?></em></h2>
        <?php foreach ($wf['waiting'] as $it): $g = WaitingFirst::progress($it); $ago = $since($g['since']); ?>
        <article class="wfo-rw-card wfo-rw-box tone-<?php echo esc_attr($it['tone']); ?><?php echo $g['late'] ? ' is-late' : ''; ?>" data-req="<?php echo esc_attr($it['key']); ?>">
            <details>
                <summary>
                    <span class="wfo-rw-top"><?php echo $head($it, 20); ?></span><?php if (($it['state_label'] ?? '') !== ''): ?><span class="wfo-apv-state is-waiting"><?php echo esc_html($it['state_label']); ?></span><?php endif; ?><?php echo $chev; ?></span>
                    <span class="wfo-rw-bar" aria-hidden="true"><?php foreach ($g['segments'] as $seg): ?><i class="is-<?php echo esc_attr($seg); ?>"></i><?php endforeach; ?></span>
                    <span class="wfo-rw-with"><span><?php
                        echo $g['who'] !== '' ? sprintf(/* translators: %1$s: who decides the request now; not "with" as in a swap with someone */ esc_html__('With %1$s', 'workforce-one'), '<b dir="auto">' . esc_html($g['who']) . '</b>') : esc_html__('Waiting for an answer', 'workforce-one');
                        if ($ago !== '') echo ' · ' . esc_html($ago);
                        ?></span><?php if ($g['late']): ?><strong class="wfo-rw-late"><?php esc_html_e('Late', 'workforce-one'); ?></strong><?php endif; ?><?php if ($g['m']): ?><small><?php echo $g['m'] > 1 ? esc_html(sprintf(/* translators: 1: step, 2: number of steps */ __('Step %1$s of %2$s', 'workforce-one'), $num($g['n']), $num($g['m']))) : esc_html__('Last step', 'workforce-one'); ?></small><?php endif; ?></span>
                </summary>
                <?php $body($it, __('Who decides it', 'workforce-one')); ?>
            </details>
        </article>
        <?php endforeach; ?>
        <?php else: ?>
        <div class="wfo-rw-box wfo-rw-nil"><span class="wfo-rw-ico" aria-hidden="true"><?php echo Icons::svg('check', 20, 2.4); ?></span><span class="wfo-rw-tx"><b><?php esc_html_e('Nothing is waiting', 'workforce-one'); ?></b><small><?php esc_html_e('Every request has been decided.', 'workforce-one'); ?></small></span></div>
        <?php endif; ?>
        <?php if ($wf['ready'] && !$only_waiting): ?>
        <h2 class="wfo-rw-h"><?php esc_html_e('Ready for you', 'workforce-one'); ?></h2>
        <?php foreach ($wf['ready'] as $it): ?>
        <article class="wfo-rw-box wfo-rw-ready tone-<?php echo esc_attr($it['tone']); ?>" data-req="<?php echo esc_attr($it['key']); ?>">
            <div class="wfo-rw-top"><?php echo $head($it, 20); ?><?php if (($it['note'] ?? '') !== ''): ?><small class="wfo-rw-get"><?php echo esc_html($it['note']); ?></small><?php endif; ?></span><?php if (($it['download'] ?? '') !== ''): ?><a class="wfo-rw-dl wfo-hl-dl" href="<?php echo esc_url($it['download']); ?>" target="_blank" rel="noopener" aria-label="<?php esc_attr_e('Download the letter (PDF)', 'workforce-one'); ?>"><?php echo Icons::svg('download', 16, 2.2); ?><?php esc_html_e('Download', 'workforce-one'); ?></a><?php endif; ?></div>
            <details class="wfo-rw-rmore"><summary><?php esc_html_e('Details', 'workforce-one'); ?><?php echo $chev; ?></summary>
                <?php $body(['download' => '', 'note' => ''] + $it, __('Who decided it', 'workforce-one')); ?>
            </details>
        </article>
        <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($only_waiting): ?>
        <p class="wfo-rw-all"><a href="<?php echo esc_url($base_url); ?>"><?php esc_html_e('All requests', 'workforce-one'); ?></a></p>
    <?php elseif ($wf['history'] || $wf['older'] || $wf['all']): ?>
        <h2 class="wfo-rw-h" id="wfo-rw-history" tabindex="-1"><?php esc_html_e('History', 'workforce-one'); ?></h2>
        <nav class="wfo-apv-filters" aria-label="<?php esc_attr_e('Show', 'workforce-one'); ?>">
            <a href="<?php echo esc_url(($wf['kind'] === '' ? $here : $base_url) . '#wfo-rw-history'); ?>"<?php echo $filter === '' && $wf['kind'] === '' ? ' aria-current="true"' : ''; ?>><?php esc_html_e('All', 'workforce-one'); ?></a>
            <?php if ($leave): ?><a href="<?php echo esc_url($leave['leave_url'] . '#wfo-rw-history'); ?>"<?php echo $filter === '' && $wf['kind'] === 'leave' ? ' aria-current="true"' : ''; ?>><?php esc_html_e('Leave', 'workforce-one'); ?></a><?php endif; ?>
            <?php $has = array_count_values(array_map(static function ($it) { return $it['state']; }, $wf['history']));
            foreach ($labels as $k => $l): if (empty($has[$k]) && $filter !== $k) continue; ?><a href="<?php echo esc_url(add_query_arg('req_state', $k, $here) . '#wfo-rw-history'); ?>"<?php echo $filter === $k ? ' aria-current="true"' : ''; ?>><?php echo esc_html($l); ?></a><?php endforeach; ?>
        </nav>
        <?php if (!$history): ?><p class="wfo-rw-box wfo-rw-none"><?php echo esc_html($wf['all'] || $filter !== '' ? __('Nothing to show here.', 'workforce-one') : __('Nothing in the last two months.', 'workforce-one')); ?></p><?php endif; ?>
        <?php foreach (WaitingFirst::months($history) as $month => $list): ?>
        <h3 class="wfo-rw-month"><?php echo esc_html(date_i18n(substr($month, 0, 4) === substr($today, 0, 4) ? 'F' : 'F Y', strtotime($month . '-01'))); ?></h3>
        <div class="wfo-rw-box wfo-rw-rows">
            <?php foreach ($list as $it): ?>
            <article class="tone-<?php echo esc_attr($it['tone']); ?>" data-req="<?php echo esc_attr($it['key']); ?>">
                <details>
                    <summary class="wfo-rw-top"><?php echo $head($it); ?><?php if ($it['state'] === 'rejected' && ($it['note'] ?? '') !== ''): ?><small class="wfo-rw-bad"><?php echo esc_html($it['note']); ?></small><?php endif; ?></span><span class="wfo-apv-state is-<?php echo esc_attr($it['state']); ?>"><?php echo esc_html(($it['state_label'] ?? '') !== '' ? $it['state_label'] : $labels[$it['state']]); ?></span><?php echo $chev; ?></summary>
                    <?php $body($it, $it['state'] === 'waiting' ? __('Who decides it', 'workforce-one') : __('Who decided it', 'workforce-one')); ?>
                </details>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
        <?php if ($wf['all'] && ($wf['page'] > 1 || $wf['more'])): ?>
        <nav class="wfo-lr-pages" aria-label="<?php esc_attr_e('Pages', 'workforce-one'); ?>">
            <?php if ($wf['page'] > 1): ?><a href="<?php echo esc_url($page_url($wf['page'] - 1)); ?>"><?php esc_html_e('Newer', 'workforce-one'); ?></a><?php endif; ?>
            <span><?php echo esc_html(sprintf(/* translators: %s: page number */ __('Page %s', 'workforce-one'), $num($wf['page']))); ?></span>
            <?php if ($wf['more']): ?><a href="<?php echo esc_url($page_url($wf['page'] + 1)); ?>"><?php esc_html_e('Older', 'workforce-one'); ?></a><?php endif; ?>
        </nav>
        <?php elseif (!$wf['all'] && $wf['older']): ?>
        <a class="wfo-rw-older" href="<?php echo esc_url(add_query_arg(array_filter(['req_older' => 1, 'req_state' => $filter]), $base_url) . '#wfo-rw-history'); ?>"><?php esc_html_e('Show older', 'workforce-one'); ?></a>
        <?php endif; ?>
    <?php endif; ?>
    <?php endif; ?>
    </div>
</div>
<?php include __DIR__ . '/new-request.php'; ?>
