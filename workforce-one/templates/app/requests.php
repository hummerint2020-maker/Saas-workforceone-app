<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app → My requests (3.31.103, owner-approved mockup docs/mockups/my-approvals/): the
 * person's own leave, overtime, corrections and swaps, newest first, each with where it is level by
 * level; one still waiting can be withdrawn (leave, overtime, early leave, correction). Styles: assets/css/app-approvals.css.
 *
 * @var list<array<string,mixed>> $items
 * @var string $post_url
 * @var array{type:string,text:string}|null $notice
 * @var string $filter
 * @var string $base_url
 * @var array<string,mixed> $new     the New request sheet (3.31.105, templates/app/new-request.php)
 * @var bool $open_new                ?new=1 opens it (the home page's shortcut)
 * @var array{balances:list<array<string,mixed>>,kind:string,page:int,more:bool,all_url:string,leave_url:string,shown:bool}|null $leave
 *      Leave in My requests (3.31.158, docs/tasks/leave-in-requests.md): null while it is off.
 * @var array{left:int,limit:int,used:int,after:string}|null $cx_balance
 *      Corrections balance in My requests (3.31.163, docs/tasks/corrections-balance.md): null while it is off or without a monthly limit.
 */
if (!defined('ABSPATH')) exit;
$leave = $leave ?? null;
$cx_balance = $cx_balance ?? null;
$leave_bals = $leave ? (array) $leave['balances'] : [];
$num = static function ($n): string { return number_format_i18n((float) $n); };
$labels = ['waiting' => __('Waiting', 'workforce-one'), 'approved' => __('Approved', 'workforce-one'), 'rejected' => __('Rejected', 'workforce-one'), 'withdrawn' => __('Withdrawn', 'workforce-one'), 'cancelled' => __('Cancelled', 'workforce-one'), 'expired' => __('Expired', 'workforce-one')];
$counts = array_count_values(array_map(static function ($it) { return $it['state']; }, $items));
$shown = $filter !== '' && isset($labels[$filter]) ? array_values(array_filter($items, static function ($it) use ($filter) { return $it['state'] === $filter; })) : $items;
?>
<div class="wfo-apv is-mine">
    <?php if ($notice): ?><div class="wfo-apv-toast is-<?php echo esc_attr($notice['type']); ?>" role="status"><?php echo esc_html($notice['text']); ?></div><?php endif; ?>
<?php if ($leave_bals || $cx_balance): /* no indent: nothing printed while it is off (golden) */ ?>
    <section class="wfo-lr-bals" aria-labelledby="wfo-lr-bals-h">
        <div class="wfo-lr-bals-h"><?php echo \WorkforceOne\Ui\Icons::svg($leave_bals ? 'leave' : 'time', 16, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?><b id="wfo-lr-bals-h"><?php esc_html_e('Your balance', 'workforce-one'); ?></b><?php if ($leave_bals): ?><small><?php esc_html_e('This year · after requests waiting', 'workforce-one'); ?></small><?php endif; ?></div>
        <div class="wfo-lr-bals-row">
        <?php foreach ($leave_bals as $i => $t): ?>
            <div class="wfo-lr-bal tone-<?php echo (int) ($i % 4); ?>"><span dir="auto"><?php echo esc_html($t['name']); ?></span><?php if ($t['deducts'] && $t['available'] !== ''): ?><b><?php echo esc_html($t['available']); ?></b><small><?php echo esc_html(sprintf(/* translators: %s: days a year */ __('of %s days', 'workforce-one'), $t['of'] ?? '')); ?></small><?php else: ?><b>—</b><small><?php esc_html_e('No balance deduction', 'workforce-one'); ?></small><?php endif; ?></div>
        <?php endforeach; ?>
<?php if ($cx_balance): /* no indent: nothing printed while it is off (golden) */ ?>
            <div class="wfo-lr-bal is-cx<?php echo $cx_balance['after'] !== '' ? ' is-' . esc_attr($cx_balance['after']) : ''; ?>"><span><?php esc_html_e('Attendance corrections', 'workforce-one'); ?></span><b><?php echo esc_html($num($cx_balance['left'])); ?></b><small><?php
            if ($cx_balance['after'] === 'hr') esc_html_e('None left this month · the next ones go to HR', 'workforce-one');
            elseif ($cx_balance['after'] === 'refuse') esc_html_e('None left this month', 'workforce-one');
            else echo esc_html(sprintf(/* translators: %s: corrections a month */ __('of %s this month', 'workforce-one'), $num($cx_balance['limit'])));
            ?></small></div>
<?php endif; ?>
        </div>
    </section>
    <?php endif; ?>
    <?php if (!empty($new['kinds'])): ?><div class="wfo-apv-bar"><span class="wfo-apv-bar-gap"></span><button type="button" class="wfo-apv-btn is-new" data-wfo-sheet="wfo-new-sheet">+ <?php esc_html_e('New request', 'workforce-one'); ?></button></div><?php endif; ?>
    <?php if ($items || ($leave && $leave['kind'] !== '')): ?>
    <nav class="wfo-apv-filters" aria-label="<?php esc_attr_e('Show', 'workforce-one'); ?>">
        <a href="<?php echo esc_url($leave ? $leave['all_url'] : $base_url); ?>"<?php echo $filter === '' && (!$leave || $leave['kind'] === '') ? ' aria-current="true"' : ''; ?>><?php esc_html_e('All', 'workforce-one'); ?></a><?php if ($leave): ?><a href="<?php echo esc_url($leave['leave_url']); ?>"<?php echo $filter === '' && $leave['kind'] === 'leave' ? ' aria-current="true"' : ''; ?>><?php esc_html_e('Leave', 'workforce-one'); ?></a><?php endif; ?>

        <?php foreach ($labels as $k => $l): if (empty($counts[$k])) continue; ?><a href="<?php echo esc_url(add_query_arg('req_state', $k, $base_url)); ?>"<?php echo $filter === $k ? ' aria-current="true"' : ''; ?>><?php echo esc_html($l . ' · ' . $num($counts[$k])); ?></a><?php endforeach; ?>
    </nav>
    <?php else: ?>
    <div class="wfo-apv-empty"><strong><?php esc_html_e('You have no requests yet.', 'workforce-one'); ?></strong><span><?php esc_html_e('Leave, overtime, early leave, corrections and swaps you ask for show here, with who decides them.', 'workforce-one'); ?></span></div>
    <?php endif; ?>

    <div class="wfo-apv-list">
    <?php foreach ($shown as $it): $p = $it['path']; ?>
        <article class="wfo-apv-item tone-<?php echo esc_attr($it['tone']); ?>" data-req="<?php echo esc_attr($it['key']); ?>">
            <div class="wfo-apv-who">
                <div class="wfo-apv-t"><b><?php echo esc_html($it['title']); ?></b><small><?php echo esc_html(implode(' · ', array_filter([$it['sub'], date_i18n('D j M, H:i', strtotime((string) $it['when']))]))); ?></small></div>
                <span class="wfo-apv-state is-<?php echo esc_attr($it['state']); ?>"><?php echo esc_html((($it['state_label'] ?? '') !== '' ? $it['state_label'] : $labels[$it['state']]) . ($it['state'] === 'waiting' && $p && $p['level'] ? ' · ' . sprintf(/* translators: 1: level, 2: number of levels */ __('level %1$s of %2$s', 'workforce-one'), $num($p['level']), $num($p['levels'])) : '')); ?></span>
            </div>
            <?php if (($it['note'] ?? '') !== ''): ?><p class="wfo-apv-why"><?php echo esc_html($it['note']); ?></p><?php endif; ?>
<?php if (!empty($it['files'])): $lf = $it['files']; include __DIR__ . '/leave-files.php'; endif; /* leave attachments (3.31.174) */ ?>
<?php if (!empty($it['sc_days'])): $sc_days = $it['sc_days']; $sc_class = 'is-mini'; $sc_change = false; include __DIR__ . '/sc-days.php'; endif; /* a schedule change's days not applied (3.31.169; no indent: nothing printed without it) */ ?>
            <?php if ($p && $p['steps']): ?>
            <details class="wfo-apv-more"<?php echo $it['state'] === 'waiting' ? ' open' : ''; ?>>
                <summary><?php esc_html_e('Who decides it', 'workforce-one'); ?></summary>
<?php include __DIR__ . '/request-path.php'; ?>
            </details>
            <?php endif; ?>
            <?php if (($it['download'] ?? '') !== ''): /* HR letters (HL3): the letter's PDF */ ?><a class="wfo-apv-btn is-ok is-sm wfo-hl-dl" href="<?php echo esc_url($it['download']); ?>" target="_blank" rel="noopener"><?php echo \WorkforceOne\Ui\Icons::svg('download', 16, 2); // phpcs:ignore WordPress.Security.EscapeOutput -- static markup ?><?php esc_html_e('Download the letter (PDF)', 'workforce-one'); ?></a><?php endif; ?>
<?php include __DIR__ . '/request-action.php'; ?>
        </article>
    <?php endforeach; ?>
    </div>
<?php if ($leave && $leave['kind'] === 'leave' && ($leave['page'] > 1 || $leave['more'])): ?>
    <nav class="wfo-lr-pages" aria-label="<?php esc_attr_e('Pages', 'workforce-one'); ?>">
        <?php $page_base = $filter !== '' ? add_query_arg('req_state', $filter, $base_url) : $base_url; ?>
        <?php if ($leave['page'] > 1): ?><a href="<?php echo esc_url(add_query_arg('req_page', $leave['page'] - 1, $page_base)); ?>"><?php esc_html_e('Newer', 'workforce-one'); ?></a><?php endif; ?>
        <span><?php echo esc_html(sprintf(/* translators: %s: page number */ __('Page %s', 'workforce-one'), $num($leave['page']))); ?></span>
        <?php if ($leave['more']): ?><a href="<?php echo esc_url(add_query_arg('req_page', $leave['page'] + 1, $page_base)); ?>"><?php esc_html_e('Older', 'workforce-one'); ?></a><?php endif; ?>
    </nav>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/new-request.php'; ?>
