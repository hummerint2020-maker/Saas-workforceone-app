<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app → My approvals, overdue first (3.31.203, docs/tasks/approvals-overdue-first.md, mockup docs/mockups/approvals-overdue-first/):
 * the overdue requests, what a colleague asked of the person, the rest, then the person's last decisions. What a decision needs is on the
 * card; the rest is in Details. Every card posts the same form as templates/app/approvals.php. Only while ews_feature_approvals_overdue_first is on.
 * Styles: assets/css/app-approvals-overdue.css; scripts: assets/js/approvals.js (Select) and approvals-overdue.js (Reject, "Approve 3").
 *
 * @var list<array<string,mixed>> $items   with 'face' (each type's *_approval_card())
 * @var int $all
 * @var array<string,int> $counts          of every request, by kind, and 'late'
 * @var int $week
 * @var string $kind
 * @var array<string,string> $kinds
 * @var string $base_url
 * @var string $post_url
 * @var array{type:string,text:string}|null $notice
 * @var int $bulk_max
 * @var array<string,mixed> $subs          substitutes (templates/app/substitutes-bar.php)
 * @var string $focus                      the card a notification opened (apv-swap-ID), or empty
 * @var array{rows:list<array<string,mixed>>,older:bool,more:bool,all:bool,page:int} $last
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup; $avatar prints escaped text
$num = static function ($n): string { return number_format_i18n((float) $n, floor((float) $n) == (float) $n ? 0 : 1); };
$icons = ['leave' => 'leave', 'overtime' => 'overtime', 'correction' => 'clock', 'swap' => 'swap', 'advance' => 'cash', 'letter' => 'file', 'schedule' => 'calendar', 'face' => 'camera'];
$avatar = static function (string $name, string $picture, string $icon): string {
    $ini = '';
    foreach (array_slice(preg_split('/\s+/u', trim($name)) ?: [], 0, 2) as $w) $ini .= function_exists('mb_substr') ? mb_substr($w, 0, 1) : substr($w, 0, 1);
    return '<span class="wfo-ao-av" aria-hidden="true">' . ($picture !== '' ? '<img src="' . esc_url($picture) . '" alt="">' : esc_html($ini)) . '<i>' . Icons::svg($icon, 12, 2.4) . '</i></span>';
};
$today = current_time('Y-m-d');
$when = static function (string $at) use ($today): string {
    $d = substr($at, 0, 10);
    if ($d === $today) return sprintf(/* translators: %s: time */ __('Today, %s', 'workforce-one'), date_i18n('H:i', strtotime($at)));
    if ($d === gmdate('Y-m-d', (int) strtotime($today . ' -1 day'))) return __('Yesterday', 'workforce-one');
    return date_i18n(substr($d, 0, 4) === substr($today, 0, 4) ? 'D j M' : 'j M Y', strtotime($at));
};
$chev = '<span class="wfo-ao-chev" aria-hidden="true">' . Icons::svg('chevron', 14, 2.4) . '</span>';
$groups = ['late' => [__('Overdue', 'workforce-one'), []], 'peer' => [__('Asked of you', 'workforce-one'), []], 'wait' => [__('Waiting', 'workforce-one'), []]];
foreach ($items as $it) $groups[!empty($it['peer']) ? 'peer' : ($it['path']['overdue'] ? 'late' : 'wait')][1][] = $it;
$first_page = $last['page'] === 1;
$ao_labels = [];   // its own name: the included templates have a $labels too
/* translators: %s: number of requests to approve at once */
for ($i = 1; $i <= $bulk_max; $i++) $ao_labels[] = sprintf(_n('Approve %s', 'Approve %s', $i, 'workforce-one'), $num($i));
$select = true;
$decided = ['approved' => __('Approved', 'workforce-one'), 'rejected' => __('Rejected', 'workforce-one'), 'accepted' => __('Accepted', 'workforce-one'), 'declined' => __('Declined', 'workforce-one')];
$after = ['rejected' => __('Rejected later', 'workforce-one'), 'withdrawn' => __('Withdrawn by the employee', 'workforce-one'), 'cancelled' => __('Cancelled later', 'workforce-one')];
$older_url = static function (int $n) use ($base_url): string { return add_query_arg(array_filter(['apv_older' => 1, 'apv_page' => $n > 1 ? $n : null]), $base_url) . '#wfo-ao-last'; };
?>
<div class="wfo-apv wfo-ao" data-apv data-bulk-max="<?php echo (int) $bulk_max; ?>" data-done-url="<?php echo esc_url(add_query_arg('apv_bulk', '__N__', $base_url)); ?>">
    <?php if ($notice): ?><div class="wfo-apv-toast is-<?php echo esc_attr($notice['type']); ?>" role="status"><?php echo esc_html($notice['text']); ?></div><?php endif; ?>

    <?php if ($first_page && ($all || !empty($subs['on']))): ?>
    <div class="wfo-ao-side">
        <?php if ($all): ?>
        <nav class="wfo-ao-kinds" aria-label="<?php esc_attr_e('Show', 'workforce-one'); ?>">
            <a href="<?php echo esc_url($base_url); ?>"<?php echo $kind === '' ? ' aria-current="true"' : ''; ?>><?php echo Icons::svg('check', 16, 2); ?><span><?php esc_html_e('All', 'workforce-one'); ?></span><b><?php echo esc_html($num($all)); ?></b></a>
            <?php if ($counts['late']): ?><a href="<?php echo esc_url(add_query_arg('apv_kind', 'late', $base_url)); ?>"<?php echo $kind === 'late' ? ' aria-current="true"' : ''; ?>><?php echo Icons::svg('alert', 16, 2); ?><span><?php esc_html_e('Overdue only', 'workforce-one'); ?></span><b><?php echo esc_html($num($counts['late'])); ?></b></a><?php endif; ?>
            <?php foreach ($kinds as $k => $label): ?><a href="<?php echo esc_url(add_query_arg('apv_kind', $k, $base_url)); ?>"<?php echo $kind === $k ? ' aria-current="true"' : ''; ?>><?php echo Icons::svg($icons[$k] ?? 'file', 16, 2); ?><span><?php echo esc_html($label); ?></span><b><?php echo esc_html($num($counts[$k] ?? 0)); ?></b></a><?php endforeach; ?>
        </nav>
        <?php endif; ?>
        <div class="wfo-ao-subs"><?php include __DIR__ . '/substitutes-bar.php'; ?></div>
    </div>
    <?php endif; ?>

    <div class="wfo-ao-main">
    <?php if ($first_page && !$items): ?>
    <div class="wfo-ao-box wfo-ao-empty"><span aria-hidden="true"><?php echo Icons::svg('check', 26, 2.2); ?></span><strong><?php echo $all ? esc_html__('Nothing of this kind is waiting.', 'workforce-one') : esc_html__('Nothing is waiting for you.', 'workforce-one'); ?></strong><small><?php echo esc_html($week ? sprintf(/* translators: %s: number of requests */ _n('You decided %s in the last 7 days.', 'You decided %s in the last 7 days.', $week, 'workforce-one'), $num($week)) : __('Requests that need your decision show here, from every page.', 'workforce-one')); ?></small></div>
    <?php endif; ?>

    <?php foreach ($first_page ? $groups : [] as $g => [$g_title, $g_items]): if (!$g_items) continue; ?>
    <section class="wfo-ao-sec" aria-labelledby="wfo-ao-<?php echo esc_attr($g); ?>">
        <div class="wfo-ao-head"><h2 id="wfo-ao-<?php echo esc_attr($g); ?>"><?php echo esc_html($g_title); ?> <em class="is-<?php echo esc_attr($g); ?>"><?php echo esc_html($num(count($g_items))); ?></em></h2><?php if ($select): $select = false; ?><button type="button" class="wfo-apv-btn is-sm" data-apv-select hidden><?php esc_html_e('Select', 'workforce-one'); ?></button><?php endif; ?></div>
        <?php foreach ($g_items as $it):
            $p = $it['path']; $can = $it['action'] !== ''; $peer = !empty($it['peer']); $bulk = $can && ($it['bulk'] ?? true) !== false; $anchor = (string) ($it['anchor'] ?? '');
            $face = ($it['face'] ?? []) + ['kind' => $it['kind'], 'big' => $it['what'], 'line' => '', 'signals' => [], 'quote' => '', 'icon' => $icons[$it['tone']] ?? 'file'];
            $key = 'wfo-ao-' . sanitize_html_class((string) ($it['item_key'] ?? (int) $it['id']));
            $keeps = $can && (empty($it['legacy']) || !empty($it['note_field']));   // a path that keeps no note shows no field (QA 6)
            $need = $keeps && ($it['note_required'] || $it['tone'] === 'correction');   // a correction is never rejected without a reason (cx_decide())
            $dec = $it['decisions'] ?? ['yes' => ['approve', __('Approve', 'workforce-one')], 'no' => ['reject', __('Reject', 'workforce-one')]];
            $sig = [];
            if (!empty($it['for'])) $sig[] = ['people', sprintf(/* translators: %s: the manager away */ __('For %s', 'workforce-one'), $it['for']), 'brand'];
            if (!empty($it['with'])) $sig[] = ['people', sprintf(/* translators: %s: the substitute */ __('With %s while you are away', 'workforce-one'), $it['with']), ''];
            if (!empty($it['om']['date'])) $sig[] = ['office', sprintf(/* translators: 1: day, 2: people in the office, 3: minimum */ __('%1$s: %2$d of %3$d in the office', 'workforce-one'), date_i18n('D j M', strtotime($it['om']['date'])), $it['om']['office'], $it['om']['min']), 'warn'];
            if (!empty($it['om']['mgr'])) $sig[] = ['people', sprintf(/* translators: 1: day, 2: managers in the office, 3: managers' minimum */ __('%1$s: %2$d of %3$d managers in the office', 'workforce-one'), date_i18n('D j M', strtotime($it['om']['mgr']['date'])), $it['om']['mgr']['office'], $it['om']['mgr']['min']), 'warn'];
            if (!empty($it['away']['over'])) $sig[] = ['leave', sprintf(/* translators: 1: day, 2: people on leave, 3: the most allowed */ __('%1$s: %2$d on leave, %3$d allowed', 'workforce-one'), date_i18n('D j M', strtotime($it['away']['over'][0]['day'])), $it['away']['over'][0]['count'], $it['away']['over'][0]['places']), 'warn'];
            if ($p['moved_from'] !== '') $sig[] = ['arrow', sprintf(/* translators: %s: person */ __('Moved up from %s', 'workforce-one'), $p['moved_from']), 'warn'];
            $sig = array_merge($sig, $face['signals']);
            if ($it['admins']) $sig[] = ['shield', __('For administrators', 'workforce-one'), 'brand'];
            if (!empty($it['legacy'])) $sig[] = ['info', __('No approval workflow', 'workforce-one'), ''];
        ?>
        <article class="wfo-ao-box wfo-ao-card tone-<?php echo esc_attr($it['tone']); ?><?php echo $g === 'late' ? ' is-late' : ''; ?><?php echo $anchor !== '' && $anchor === $focus ? ' is-focus' : ''; ?>" data-apv-item="<?php echo esc_attr((string) ($it['item_key'] ?? (int) $it['id'])); ?>"<?php echo $anchor !== '' ? ' id="' . esc_attr($anchor) . '"' : ''; ?>>
            <form method="post" action="<?php echo esc_url($post_url); ?>" data-apv-form<?php echo $bulk ? '' : ' data-apv-nobulk'; ?><?php echo $need ? ' data-ao-need' : ''; ?>>
            <?php if ($can): ?>
                <input type="hidden" name="action" value="<?php echo esc_attr($it['action']); ?>">
                <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce($it['nonce'])); ?>">
                <input type="hidden" name="ews_return" value="approvals">
                <?php foreach ($it['fields'] as $f => $v): ?><input type="hidden" name="<?php echo esc_attr($f); ?>" value="<?php echo esc_attr((string) $v); ?>"><?php endforeach; ?>
            <?php endif; ?>
            <div class="wfo-ao-top">
                <?php if ($bulk): ?><label class="wfo-apv-pick" hidden><input type="checkbox" data-apv-pick aria-label="<?php echo esc_attr(sprintf(/* translators: %s: employee name */ __('Select the request of %s', 'workforce-one'), $it['name'])); ?>"></label><?php endif; ?>
                <?php echo $avatar((string) $it['name'], (string) $it['picture'], $face['icon']); ?>
                <div class="wfo-ao-who"><b dir="auto"><?php echo esc_html($it['name']); ?></b><small dir="auto"><?php echo esc_html($face['kind']); ?></small></div>
                <?php if (($it['wait'] ?? true) !== false): ?><span class="wfo-ao-wait<?php echo $g === 'late' ? ' is-late' : ''; ?>"><?php echo Icons::svg('clock', 13, 2.2); ?><?php echo esc_html(($g === 'late' ? __('Overdue', 'workforce-one') . ' · ' : '') . ($p['hours'] < 0.1 ? __('Just now', 'workforce-one') : sprintf(/* translators: %s: working hours a request has been waiting */ __('%s working h', 'workforce-one'), $num(round($p['hours'], $p['hours'] < 10 ? 1 : 0))))); ?></span><?php endif; ?>
            </div>
            <p class="wfo-ao-what"><strong dir="auto"><?php echo esc_html($face['big']); ?></strong><?php if ($face['line'] !== ''): ?> <span dir="auto"><?php echo esc_html($face['line']); ?></span><?php endif; ?></p>
            <?php if ($sig || $face['quote'] !== ''): ?><ul class="wfo-ao-sig"><?php foreach ($sig as [$s_icon, $s_text, $s_tone]): ?><li<?php echo $s_tone !== '' ? ' class="is-' . esc_attr($s_tone) . '"' : ''; ?>><?php echo Icons::svg($s_icon, 14, 2.2); ?><span><?php echo esc_html($s_text); ?></span></li><?php endforeach; ?><?php if ($face['quote'] !== ''): ?><li class="is-quote"><q dir="auto"><?php echo esc_html($face['quote']); ?></q></li><?php endif; ?></ul><?php endif; ?>
<?php if (!empty($it['files'])): $lf = $it['files']; include __DIR__ . '/leave-files.php'; endif; ?>
            <?php if (!empty($it['admins_hint'])): ?><p class="wfo-apv-why"><?php echo Icons::svg('alert', 15, 2.2); ?><span><?php echo esc_html($it['admins_hint']['text']); ?><?php if ($it['admins_hint']['url'] !== ''): ?> <a href="<?php echo esc_url($it['admins_hint']['url']); ?>"><?php echo esc_html($it['admins_hint']['link']); ?></a><?php endif; ?></span></p><?php endif; ?>
            <div class="wfo-ao-foot">
                <?php if (!$peer): ?>
                <details class="wfo-ao-more">
                    <summary><?php esc_html_e('Details', 'workforce-one'); ?><?php echo $chev; ?></summary>
                    <div class="wfo-ao-in">
<?php if (!empty($it['om'])): $om = $it['om']; include __DIR__ . '/om-leave-note.php'; endif; ?>
<?php if (!empty($it['away'])): $ll = $it['away']; $ll_warned = !empty($it['om']); include __DIR__ . '/leave-away.php'; endif; ?>
<?php if (!empty($it['sc_days'])): $sc_days = $it['sc_days']; $sc_class = 'is-card'; $sc_change = true; include __DIR__ . '/sc-days.php'; endif; ?>
                    <?php $facts = array_merge($it['title'] !== '' ? [[__('Job title', 'workforce-one'), $it['title']]] : [], $it['facts']);
                    if ($facts): ?><dl class="wfo-ao-facts"><?php foreach ($facts as [$k, $v]): ?><div><dt><?php echo esc_html($k); ?></dt><dd dir="auto"><?php echo esc_html($v); ?></dd></div><?php endforeach; ?></dl><?php endif; ?>
                    <h3><?php esc_html_e('The path', 'workforce-one'); ?></h3>
<?php include __DIR__ . '/request-path.php'; ?>
                    <?php if ($keeps): ?><label class="wfo-apv-note"><span><?php echo $need ? esc_html__('Note (needed to reject)', 'workforce-one') : esc_html__('Note (optional)', 'workforce-one'); ?></span><textarea name="note" rows="2" maxlength="500" autocomplete="off" data-ao-note></textarea></label><?php endif; ?>
                    <?php if (!empty($it['link'])): ?><p class="wfo-apv-link"><a href="<?php echo esc_url($it['link']); ?>"><?php echo $can ? esc_html__('Open its page', 'workforce-one') : esc_html__('Decide it on its page', 'workforce-one'); ?></a></p><?php endif; ?>
                    </div>
                </details>
                <?php endif; ?>
                <?php if ($can): ?>
                <div class="wfo-ao-acts<?php echo $bulk ? ' wfo-apv-acts' : ''; ?>">
                    <button type="submit" name="decision" value="<?php echo esc_attr($dec['no'][0]); ?>" class="wfo-apv-btn is-bad"<?php echo $peer ? '' : ' data-ao-reject aria-expanded="false" aria-controls="' . esc_attr($key) . '-no"'; ?>><?php echo esc_html($dec['no'][1]); ?></button>
                    <?php if (!empty($dec['yes'])): ?><button type="submit" name="decision" value="<?php echo esc_attr($dec['yes'][0]); ?>" class="wfo-apv-btn is-ok"><?php echo Icons::svg('check', 16, 2.4); ?><?php echo esc_html($dec['yes'][1]); ?></button><?php endif; ?>
                </div>
                <?php elseif (!empty($it['link'])): ?>
                <div class="wfo-ao-acts"><a class="wfo-apv-btn" href="<?php echo esc_url($it['link']); ?>"><?php esc_html_e('Decide it on its page', 'workforce-one'); ?></a></div>
                <?php endif; ?>
            </div>
            <?php if ($can && !$peer): ?>
            <div class="wfo-ao-no" id="<?php echo esc_attr($key); ?>-no" role="group" aria-labelledby="<?php echo esc_attr($key); ?>-ask" data-ao-panel hidden>
                <b id="<?php echo esc_attr($key); ?>-ask"><?php echo $keeps ? esc_html__('Why do you reject it?', 'workforce-one') : esc_html__('Reject this request?', 'workforce-one'); ?></b>
                <?php if ($keeps): ?>
                <small id="<?php echo esc_attr($key); ?>-tip"><?php echo esc_html(sprintf($need ? /* translators: %s: employee name */ __('%s will read this. Needed.', 'workforce-one') : /* translators: %s: employee name */ __('%s will read this. Optional.', 'workforce-one'), $it['name'])); ?></small>
                <textarea name="note" rows="2" maxlength="500" autocomplete="off" disabled data-ao-why aria-labelledby="<?php echo esc_attr($key); ?>-ask" aria-describedby="<?php echo esc_attr($key); ?>-tip"></textarea>
                <p class="wfo-apv-err" role="alert" data-ao-err hidden><?php esc_html_e('Write why you reject it first.', 'workforce-one'); ?></p>
                <?php endif; ?>
                <div class="wfo-ao-two"><button type="button" class="wfo-apv-btn" data-ao-keep><?php esc_html_e('Keep it', 'workforce-one'); ?></button><button type="submit" name="decision" value="<?php echo esc_attr($dec['no'][0]); ?>" class="wfo-apv-btn is-no" data-ao-go><?php echo esc_html($dec['no'][1]); ?></button></div>
            </div>
            <?php endif; ?>
            </form>
        </article>
        <?php endforeach; ?>
    </section>
    <?php endforeach; ?>

    <?php if ($last['rows'] || $last['all']): ?>
    <section class="wfo-ao-sec" aria-labelledby="wfo-ao-last">
        <div class="wfo-ao-head"><h2 id="wfo-ao-last" tabindex="-1"><?php esc_html_e('Your last decisions', 'workforce-one'); ?></h2><?php if ($last['older']): ?><a class="wfo-apv-btn is-sm" href="<?php echo esc_url($older_url(1)); ?>"><?php esc_html_e('Show older', 'workforce-one'); ?></a><?php elseif ($last['all']): ?><a class="wfo-apv-btn is-sm" href="<?php echo esc_url($base_url); ?>"><?php esc_html_e('Show fewer', 'workforce-one'); ?></a><?php endif; ?></div>
        <?php if ($items && $week): ?><p class="wfo-ao-week"><?php echo esc_html(sprintf(/* translators: %s: number of requests */ _n('You decided %s in the last 7 days.', 'You decided %s in the last 7 days.', $week, 'workforce-one'), $num($week))); ?></p><?php endif; ?>
        <?php if (!$last['rows']): ?><p class="wfo-ao-box wfo-ao-none"><?php esc_html_e('Nothing in the last two months.', 'workforce-one'); ?></p><?php else: ?>
        <div class="wfo-ao-box wfo-ao-rows">
            <?php foreach ($last['rows'] as $r): $yes = in_array($r['decision'], ['approved', 'accepted'], true); ?>
            <article class="tone-<?php echo esc_attr($r['tone']); ?>" data-decision="<?php echo esc_attr($r['key']); ?>">
                <details>
                    <summary><?php echo $avatar($r['name'], $r['picture'], $r['icon']); ?><span class="wfo-ao-who"><b dir="auto"><?php echo esc_html($r['name']); ?></b><small dir="auto"><?php echo esc_html($r['gone'] ? $r['kind'] : $r['kind'] . ' · ' . $r['line']); ?></small><?php
                        if ($r['now'] !== ''): ?><small class="is-now" dir="auto"><?php echo esc_html(sprintf(/* translators: %s: who decides the request after this person */ __('Now with %s', 'workforce-one'), $r['now'])); ?></small><?php
                        elseif ($r['after'] !== ''): ?><small class="is-after"><?php echo esc_html($after[$r['after']]); ?></small><?php endif;
                        if ($r['by'] !== ''): ?><small dir="auto"><?php echo esc_html(sprintf(/* translators: %s: the substitute */ __('Decided by %s while you were away', 'workforce-one'), $r['by'])); ?></small><?php
                        elseif ($r['for'] !== ''): ?><small dir="auto"><?php echo esc_html(sprintf(/* translators: %s: the manager away */ __('For %s', 'workforce-one'), $r['for'])); ?></small><?php endif; ?></span><span class="wfo-ao-end"><span class="wfo-apv-state is-<?php echo $yes ? 'approved' : 'rejected'; ?>"><?php echo esc_html($decided[$r['decision']]); ?></span><small><?php echo esc_html($when($r['at'])); ?></small></span><?php echo $chev; ?></summary>
                    <div class="wfo-ao-in">
                        <?php if ($r['gone']): ?><p><?php esc_html_e('This request is no longer available.', 'workforce-one'); ?></p><?php endif; ?>
                        <dl class="wfo-ao-facts"><div><dt><?php esc_html_e('Decided', 'workforce-one'); ?></dt><dd><?php echo esc_html(date_i18n('D j M, H:i', strtotime($r['at']))); ?></dd></div><?php if ($r['note'] !== ''): ?><div><dt><?php echo $r['by'] === '' ? esc_html__('Your note', 'workforce-one') : esc_html__('Note', 'workforce-one'); ?></dt><dd dir="auto"><?php echo esc_html($r['note']); ?></dd></div><?php endif; ?></dl>
<?php if ($r['steps']): $p = $r['steps']; include __DIR__ . '/request-path.php'; endif; ?>
                    </div>
                </details>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if ($last['all'] && ($last['page'] > 1 || $last['more'])): ?>
        <nav class="wfo-lr-pages" aria-label="<?php esc_attr_e('Pages', 'workforce-one'); ?>">
            <?php if ($last['page'] > 1): ?><a href="<?php echo esc_url($older_url($last['page'] - 1)); ?>"><?php esc_html_e('Newer', 'workforce-one'); ?></a><?php endif; ?>
            <span><?php echo esc_html(sprintf(/* translators: %s: page number */ __('Page %s', 'workforce-one'), $num($last['page']))); ?></span>
            <?php if ($last['more']): ?><a href="<?php echo esc_url($older_url($last['page'] + 1)); ?>"><?php esc_html_e('Older', 'workforce-one'); ?></a><?php endif; ?>
        </nav>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <div class="wfo-apv-bulk" data-apv-bulk hidden>
        <span data-apv-count aria-live="polite"></span>
        <button type="button" class="wfo-apv-btn" data-apv-select-done><?php esc_html_e('Done', 'workforce-one'); ?></button>
        <button type="button" class="wfo-apv-btn is-ok" data-apv-bulk-go data-ao-labels="<?php echo esc_attr((string) wp_json_encode($ao_labels)); ?>" disabled><?php esc_html_e('Approve the selected', 'workforce-one'); ?></button>
    </div>
    </div>
    <script type="application/json" data-apv-i18n><?php echo wp_json_encode([
        /* translators: %d: number of requests */
        'selected' => __('%d selected', 'workforce-one'),
        /* translators: %d: most requests at a time */
        'max' => __('At most %d at a time.', 'workforce-one'),
        'working' => __('Approving…', 'workforce-one'),
    ]); ?></script>
</div>
