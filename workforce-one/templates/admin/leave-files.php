<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * wp-admin → Leave attachments (3.31.174, owner 2026-11-30; mockup docs/mockups/leave-attachments/files-page): every leave that
 * has files, waiting and decided, for "See leave attachments" (HR) and site administrators. Opening a file goes through the same
 * check and is in the Audit Log. Files deleted by the retention cleanup show as deleted.
 *
 * @var list<array{employee:string,type:string,days:string,state:string,state_label:string,files:list<array{url:string,label:string,kind:string,name:string}>,gone:int}> $rows
 * @var int $total
 * @var int $page
 * @var int $pages
 * @var int $emp
 * @var string $month
 * @var int $months     how long files are kept
 * @var object[] $employees
 * @var string $page_url
 * @var string $leaves_url  the Leaves page ('' for someone who may not open it: then no tab bar)
 * @var bool   $return_tabs Leave return is on (its two tabs)
 * @var bool   $holiday_tab Company holidays is on (its tab)
 */
if (!defined('ABSPATH')) exit;
$colors = ['pending' => '#fff2de;color:#8a4f00', 'approved' => '#d1fadf;color:#05603a', 'rejected' => '#ffe8ec;color:#a51d3e'];
?>
<?php if ($leaves_url !== ''): /* a tab of the Leaves page (owner, 2026-11-30) */ ?>
<div class="wrap"><h1><?php esc_html_e('Leave Management', 'workforce-one'); ?></h1>
<nav class="nav-tab-wrapper" style="margin-bottom:12px"><a class="nav-tab" href="<?php echo esc_url($leaves_url); ?>"><?php esc_html_e('Types and balances', 'workforce-one'); ?></a><?php if ($return_tabs): ?><a class="nav-tab" href="<?php echo esc_url(add_query_arg('tab', 'return', $leaves_url)); ?>"><?php esc_html_e('Back at work', 'workforce-one'); ?></a><a class="nav-tab" href="<?php echo esc_url(add_query_arg('tab', 'changed', $leaves_url)); ?>"><?php esc_html_e('Changed leave days', 'workforce-one'); ?></a><?php endif; ?><?php if ($holiday_tab): ?><a class="nav-tab" href="<?php echo esc_url(add_query_arg('tab', 'holidays', $leaves_url)); ?>"><?php esc_html_e('Company holidays', 'workforce-one'); ?></a><?php endif; ?><?php if (!empty($limits_tab)): ?><a class="nav-tab" href="<?php echo esc_url($limits_tab); ?>"><?php esc_html_e('Limits and closed days', 'workforce-one'); ?></a><?php endif; ?><a class="nav-tab nav-tab-active" href="<?php echo esc_url($page_url); ?>"><?php esc_html_e('Leave attachments', 'workforce-one'); ?></a></nav>
<?php else: ?>
<div class="wrap"><h1><?php esc_html_e('Leave attachments', 'workforce-one'); ?></h1>
<?php endif; ?>
<p><?php esc_html_e('Every leave that has files, waiting or decided. Opening a file is recorded in the Audit Log.', 'workforce-one'); ?></p>
<form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" style="display:flex;gap:8px;flex-wrap:wrap;margin:12px 0"><input type="hidden" name="page" value="ews31-leave-files">
    <select name="emp" aria-label="<?php esc_attr_e('Employee', 'workforce-one'); ?>"><option value="0"><?php esc_html_e('All employees', 'workforce-one'); ?></option><?php foreach ($employees as $e): ?><option value="<?php echo (int) $e->id; ?>" <?php selected($emp, (int) $e->id); ?>><?php echo esc_html($e->name); ?></option><?php endforeach; ?></select>
    <input type="month" name="month" value="<?php echo esc_attr($month); ?>" aria-label="<?php esc_attr_e('Month', 'workforce-one'); ?>">
    <button class="button"><?php esc_html_e('Show', 'workforce-one'); ?></button>
</form>
<?php if (!$rows): ?><p><?php esc_html_e('No leave has files.', 'workforce-one'); ?></p><?php else: ?>
<table class="widefat striped" style="max-width:1100px"><thead><tr><th><?php esc_html_e('Employee', 'workforce-one'); ?></th><th><?php esc_html_e('Type', 'workforce-one'); ?></th><th><?php esc_html_e('Days', 'workforce-one'); ?></th><th><?php esc_html_e('Status', 'workforce-one'); ?></th><th><?php esc_html_e('Files', 'workforce-one'); ?></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
    <tr data-lf-row><td><strong><?php echo esc_html($r['employee']); ?></strong></td><td><?php echo esc_html($r['type']); ?></td><td><?php echo esc_html($r['days']); ?></td>
        <td><span style="display:inline-block;padding:1px 8px;border-radius:999px;font-size:11px;font-weight:600;background:<?php echo esc_attr($colors[$r['state']] ?? '#f0f0f1;color:#50575e'); ?>"><?php echo esc_html($r['state_label']); ?></span></td>
        <td><?php foreach ($r['files'] as $i => $f): ?><?php echo $i ? ' · ' : ''; ?><a href="<?php echo esc_url($f['url']); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr($f['name']); ?>"><?php echo esc_html($f['label']); ?></a> <small>(<?php echo esc_html($f['kind']); ?>)</small><?php endforeach; ?>
            <?php if ($r['gone']): ?><?php echo $r['files'] ? '<br>' : ''; ?><em style="color:#646970"><?php echo esc_html(sprintf(/* translators: 1: number of files, 2: months */ _n('%1$d file deleted after %2$d months', '%1$d files deleted after %2$d months', $r['gone'], 'workforce-one'), $r['gone'], $months)); ?></em><?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php if ($pages > 1): ?><p><?php for ($p = 1; $p <= $pages; $p++): ?><?php if ($p === $page): ?><strong><?php echo (int) $p; ?></strong> <?php else: ?><a href="<?php echo esc_url(add_query_arg(['emp' => $emp ?: null, 'month' => $month ?: null, 'paged' => $p], $page_url)); ?>"><?php echo (int) $p; ?></a> <?php endif; ?><?php endfor; ?></p><?php endif; ?>
<?php endif; ?>
<p class="description"><?php echo esc_html(sprintf(/* translators: %d: number of leaves */ _n('%d leave with files.', '%d leaves with files.', $total, 'workforce-one'), $total)); ?> <?php esc_html_e('Shown only to "See leave attachments" and site administrators.', 'workforce-one'); ?></p>
</div>
