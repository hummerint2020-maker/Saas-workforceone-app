<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * wp-admin → Payroll: Monthly Payroll (list, or one employee's breakdown), Salaries and Rules.
 * Styles: assets/css/admin-payroll.css. Confirmations: assets/js/admin-organization.js (data-ews-confirm).
 *
 * @var string $tab        month | salaries | rules
 * @var string $month      'Y-m'
 * @var array<string,mixed> $rules
 * @var string $page_url
 * @var string $notice     rate | deleted | rules | adjustment | adjustment_removed | closed | reopened | ''
 * @var string $error      message ('' = none)
 * @var array{removed:int,check:int,later:list<string>} $carried  after reopening: adjustments of its corrections taken back, corrections to check by hand, and the later months (names)
 * @var array<int,string> $instalment_months  the month each of the employee's instalments is due in: a late one is on the page of a later month
 * @var array{type:string,text:string}|null $moved  what "Move to the end" of an advance instalment said
 * @var array{at:string,tables:list<string>}|null $remade  a month from before tables were lost and made again, empty: its figures may not be complete, or not be once it is reopened
 * @var array<int,object> $no_last_day  archived employees with no last working day who signed in this month (not paid)
 * @var array{employee:object,pay:?array<string,mixed>}|null $detail
 * @var array<int,array{employee:object,pay:?array<string,mixed>}> $people
 * @var array<int,array{employee:object,current:?array<string,mixed>,upcoming:array<int,array<string,mixed>>,history:array<int,array<string,mixed>>}> $salaries
 * @var string $export_url (month tab)
 * @var array{closed_at:string,closed_by:string}|null $run  the month is closed (figures kept as they were)
 * @var bool $can_close    (month tab) the month has ended and is not closed
 * @var string $pdf_url    (one employee, closed month) payslip PDF ('' = none)
 * @var string $default_from (salaries tab)
 * @var int $selected      (salaries tab) employee to preselect
 * @var int $grace         grace period in minutes (Schedule Configuration)
 */
if (!defined('ABSPATH')) exit;

use WorkforceOne\Payroll\PayCalculator;
use WorkforceOne\Payroll\PayRules;

$money = static function ($v) { return PayRules::money((float) $v); };
$minus = static function ($v) use ($money) { return (float) $v > 0 ? '−' . $money($v) : '—'; };
$plus = static function ($v) use ($money) { return (float) $v > 0 ? '+' . $money($v) : '—'; };
$day = static function ($d) { return gmdate('D j M', strtotime($d)); };
$cur = (string) $rules['currency'];
$month_label = gmdate('F Y', strtotime($month . '-01'));
$tabs = ['month' => 'Monthly Payroll', 'salaries' => 'Salaries', 'rules' => 'Rules'];
$num = static function ($v) { return rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.'); };
// A salary advance instalment (3.31.109): from the request, not removed here; it can move to after the last one.
$instalment_move = static function ($id) use ($instalment_months) {
    echo ' <form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="ews-pay-inline" data-ews-confirm="Move this instalment to after the last one?"><input type="hidden" name="action" value="ews_advance_move"><input type="hidden" name="instalment_id" value="' . (int) $id . '"><input type="hidden" name="instalment_month" value="' . esc_attr($instalment_months[(int) $id] ?? '') . '">';
    wp_nonce_field('ews_advance_move_' . (int) $id, '_wpnonce', true, true);
    echo '<button class="button-link">Move to the end</button></form>';
};
$adjust_remove = static function ($id) {
    echo ' <form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="ews-pay-inline" data-ews-confirm="Remove this adjustment?"><input type="hidden" name="action" value="ews_payroll_adjust_delete"><input type="hidden" name="adjustment_id" value="' . (int) $id . '">';
    wp_nonce_field('ews_payroll_adjust_delete', '_wpnonce', true, true);
    echo '<button class="button-link-delete">Remove</button></form>';
};
?>
<div class="wrap ews-payroll"><h1>Payroll</h1>
<nav class="nav-tab-wrapper">
<?php foreach ($tabs as $key => $label): ?>
    <a class="nav-tab<?php echo $tab === $key ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('tab', $key, $page_url)); ?>"><?php echo esc_html($label); ?></a>
<?php endforeach; ?>
</nav>
<?php if ($notice === 'rate'): ?><div class="notice notice-success is-dismissible"><p>Salary saved.</p></div><?php endif; ?>
<?php if ($notice === 'deleted'): ?><div class="notice notice-success is-dismissible"><p>Salary entry removed.</p></div><?php endif; ?>
<?php if ($notice === 'rules'): ?><div class="notice notice-success is-dismissible"><p>Payroll rules saved. They apply to every month shown from now on.</p></div><?php endif; ?>
<?php if ($notice === 'adjustment'): ?><div class="notice notice-success is-dismissible"><p>Adjustment added.</p></div><?php endif; ?>
<?php if ($notice === 'adjustment_removed'): ?><div class="notice notice-success is-dismissible"><p>Adjustment removed.</p></div><?php endif; ?>
<?php if ($notice === 'closed'): ?><div class="notice notice-success is-dismissible"><p>Month closed. Its payslips are kept as they are now<?php echo !empty($rules['employee_view']) ? ' and employees can see them in My Pay' : ''; ?>.</p></div><?php endif; ?>
<?php if ($notice === 'reopened'): ?><div class="notice notice-warning is-dismissible"><p>Month reopened: its figures follow attendance again until it is closed.</p>
    <?php if ($carried['removed']): ?><p data-carried-removed>The difference of <?php echo (int) $carried['removed']; ?> attendance correction<?php echo $carried['removed'] === 1 ? '' : 's'; ?> was removed from <?php echo esc_html(implode(', ', $carried['later'])); ?>: this month has it in its figures again.</p><?php endif; ?>
    <?php if ($carried['check']): ?><p data-carried-check><strong>Check <?php echo (int) $carried['check']; ?> attendance correction<?php echo $carried['check'] === 1 ? '' : 's'; ?> of this month:</strong> the difference was not carried by the plugin, or somebody changed it by hand. If it was added to a later month, remove it there. The Audit Log says which.</p><?php endif; ?></div><?php endif; ?>
<?php if ($moved): ?><div class="notice notice-<?php echo esc_attr($moved['type']); ?> is-dismissible" data-instalment-notice><p><?php echo esc_html($moved['text']); ?></p></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="notice notice-error"><p><?php echo esc_html($error); ?><?php if ($carried['later']): ?> <strong>Closed: <?php echo esc_html(implode(', ', $carried['later'])); ?>.</strong><?php endif; ?></p></div><?php endif; ?>
<?php if ($remade): ?><div class="notice notice-error" data-tables-remade-month><p><strong>The figures of <?php echo esc_html($month_label); ?> <?php echo $run ? 'are kept in its payslips. Do not reopen it.' : 'may not be complete.'; ?></strong> Tables of this site's records were missing from the database on <?php echo esc_html($remade['at']); ?> and were made again, empty: <?php echo esc_html(implode(', ', $remade['tables'])); ?>. <?php echo $run ? 'Until they are restored from a backup, a reopened month would be worked out without them.' : 'Restore them from a backup, or check every figure, before you close this month.'; ?></p></div><?php endif; ?>
<?php if (!empty($no_last_day)): ?><div class="notice notice-warning" data-no-last-day><p><strong>Archived without a last working day:</strong> <?php echo esc_html(implode(', ', array_map(static function ($e) { return $e->name; }, $no_last_day))); ?>. They signed in this month but are not paid until their last working day is set in <a href="<?php echo esc_url(admin_url('admin.php?page=ews31-employees')); ?>">Employees</a> (Inactive → Last working day).</p></div><?php endif; ?>

<?php if ($tab === 'month' && $run): ?>
    <div class="ews-pay-closed"><strong>✓ Closed</strong> on <?php echo esc_html($run['closed_at']); ?><?php echo $run['closed_by'] !== '' ? esc_html(' by ' . $run['closed_by']) : ''; ?>. These are the figures as they were when the month was closed; later attendance changes do not change them.</div>
<?php endif; ?>
<?php if ($tab === 'month' && $detail): $e = $detail['employee']; $p = $detail['pay']; ?>
    <p><a href="<?php echo esc_url(add_query_arg(['month' => $month], $page_url)); ?>">← All employees, <?php echo esc_html($month_label); ?></a></p>
    <h2><?php echo esc_html($e->name); ?> · <?php echo esc_html($month_label); ?></h2>
    <?php if (!$p): ?>
        <p>No salary set. <a href="<?php echo esc_url(add_query_arg(['tab' => 'salaries', 'employee' => (int) $e->id], $page_url)); ?>">Set a salary</a></p>
    <?php else: ?>
    <div class="ews-pay-hero"><span>Net pay · before tax and social insurance</span><strong><?php echo esc_html($cur . ' ' . $money($p['net'])); ?></strong>
        <em><?php echo $run ? 'Final: the month is closed.' : 'Estimate from attendance until the month is closed.'; ?></em></div>
    <div class="ews-pay-stats">
        <div><b><?php echo (int) $p['stats']['worked_days']; ?>/<?php echo (int) $p['stats']['expected_days']; ?></b>Planned days worked</div>
        <div><b><?php echo (int) $p['stats']['late_days']; ?></b>Late days</div>
        <div><b><?php echo (int) $p['stats']['absent_days']; ?></b>Absent</div>
        <div><b><?php echo esc_html(PayCalculator::hm((int) $p['overtime']['minutes'])); ?></b>Overtime</div>
    </div>
    <?php if ($p['review']): ?>
        <div class="notice notice-warning inline ews-pay-review"><p><strong>To review before paying:</strong>
        <?php foreach ($p['review'] as $r): ?><br><?php echo esc_html($day($r['date']) . ': ' . $r['reason'] . ' (counted as a full day)'); ?><?php endforeach; ?></p></div>
    <?php endif; ?>
    <div class="ews-pay-cols">
    <table class="widefat ews-pay-lines"><thead><tr><th colspan="2">Earnings</th></tr></thead><tbody>
        <tr><td>Basic salary</td><td class="num"><?php echo esc_html($money($p['basic'])); ?></td></tr>
        <?php foreach ($p['allowances'] as $a): ?><tr><td><?php echo esc_html($a['name']); ?> <span class="ews-pay-sub">allowance</span></td><td class="num"><?php echo esc_html($money($a['amount'])); ?></td></tr><?php endforeach; ?>
        <?php if ($p['prorated']): ?><tr><td>Paid from <?php echo esc_html($day($p['prorated']['from'])); ?><?php if (!empty($p['prorated']['left'])): ?> to <?php echo esc_html($day($p['prorated']['to'])); ?> (last working day)<?php endif; ?> <span class="ews-pay-sub"><?php echo (int) $p['prorated']['days']; ?> days × <?php echo esc_html($money($p['prorated']['rate'] ?? round((float) $p['monthly'] / max(1, (int) ($p['divisor'] ?? $rules['day_divisor'])), 2))); ?></span></td><td class="num"><?php echo esc_html($money($p['earned'])); ?></td></tr><?php endif; ?>
        <tr><td>Overtime (approved and worked) <span class="ews-pay-sub"><?php echo esc_html(PayCalculator::hm((int) $p['overtime']['minutes'])); ?></span></td><td class="num plus"><?php echo esc_html($plus($p['overtime']['amount'])); ?></td></tr>
        <?php foreach ($p['overtime']['days'] as $d): ?><tr class="ews-pay-day"><td><?php echo esc_html($day($d['date']) . ' · ' . PayCalculator::hm((int) $d['minutes']) . ' × ' . $num($d['rate']) . ($d['off'] ? ' (day off)' : '')); ?></td><td class="num"><?php echo esc_html($plus($d['amount'])); ?></td></tr><?php endforeach; ?>
        <?php foreach ($p['bonuses']['items'] as $a): ?><tr><td>Bonus <span class="ews-pay-sub"><?php echo esc_html($a['reason']); ?></span><?php if (!$run) $adjust_remove($a['id']); ?></td><td class="num plus"><?php echo esc_html($plus($a['amount'])); ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <table class="widefat ews-pay-lines"><thead><tr><th colspan="2">Deductions</th></tr></thead><tbody>
        <tr><td>Absent <span class="ews-pay-sub"><?php echo count($p['absence']['days']); ?> day(s) × <?php echo esc_html($num($rules['absence_days'])); ?> day's pay</span></td><td class="num minus"><?php echo esc_html($minus($p['absence']['amount'])); ?></td></tr>
        <?php foreach ($p['absence']['days'] as $d): ?><tr class="ews-pay-day"><td><?php echo esc_html($day($d['date'])); ?></td><td class="num"><?php echo esc_html($minus($d['amount'])); ?></td></tr><?php endforeach; ?>
        <tr><td>Late arrival <span class="ews-pay-sub"><?php echo (int) $p['late']['minutes']; ?> min, counted from the shift start once past the grace</span></td><td class="num minus"><?php echo esc_html($minus($p['late']['amount'])); ?></td></tr>
        <?php foreach ($p['late']['days'] as $d): ?><tr class="ews-pay-day"><td><?php echo esc_html($day($d['date']) . ' · in ' . $d['sign_in'] . ' · ' . $d['minutes'] . ' min'); ?></td><td class="num"><?php echo esc_html($minus($d['amount'])); ?></td></tr><?php endforeach; ?>
        <tr><td>Early leave without approval <span class="ews-pay-sub"><?php echo (int) $p['early']['minutes']; ?> min</span></td><td class="num minus"><?php echo esc_html($minus($p['early']['amount'])); ?></td></tr>
        <?php foreach ($p['early']['days'] as $d): ?><tr class="ews-pay-day"><td><?php echo esc_html($day($d['date']) . ' · out ' . $d['sign_out'] . ' · ' . $d['minutes'] . ' min'); ?></td><td class="num"><?php echo esc_html($minus($d['amount'])); ?></td></tr><?php endforeach; ?>
        <?php foreach ($p['leave']['types'] as $type => $t): ?>
            <tr><td><?php echo esc_html($type); ?> <span class="ews-pay-sub"><?php echo (int) $t['days']; ?> day(s), <?php echo (int) $t['paid']; ?>% paid</span></td><td class="num minus"><?php echo esc_html($minus($t['amount'])); ?></td></tr>
            <tr class="ews-pay-day"><td colspan="2"><?php echo esc_html(implode(', ', array_map($day, $t['dates']))); ?></td></tr>
        <?php endforeach; ?>
        <?php foreach ($p['manual']['items'] as $a): ?><tr><td>Deduction <span class="ews-pay-sub"><?php echo esc_html($a['reason']); ?></span><?php if (!$run) { if ((int) $a['id']) $adjust_remove($a['id']); elseif (!empty($a['instalment_id'])) $instalment_move((int) $a['instalment_id']); } ?></td><td class="num minus"><?php echo esc_html($minus($a['amount'])); ?></td></tr><?php endforeach; ?>
        <?php if ($p['cap'] !== null): ?><tr><td>Limited to <?php echo esc_html($num($rules['max_deduction_days'])); ?> day(s)' pay <span class="ews-pay-sub">deductions before the limit: <?php echo esc_html($money($p['deductions_before_cap'])); ?></span></td><td class="num"><?php echo esc_html('+' . $money(round($p['deductions_before_cap'] - $p['cap'], 2))); ?></td></tr><?php endif; ?>
    </tbody></table>
    </div>
    <?php if ($pdf_url !== ''): ?><p><a class="button button-primary" href="<?php echo esc_url($pdf_url); ?>">Download payslip (PDF)</a></p><?php endif; ?>
    <table class="widefat ews-pay-total"><tr><td>Net pay</td><td class="num"><?php echo esc_html($cur . ' ' . $money($p['net'])); ?></td></tr></table>
    <?php if (!$run): ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ews-pay-adjust">
        <input type="hidden" name="action" value="ews_payroll_adjust_save"><?php wp_nonce_field('ews_payroll_adjust_save'); ?>
        <input type="hidden" name="employee_id" value="<?php echo (int) $e->id; ?>"><input type="hidden" name="month" value="<?php echo esc_attr($month); ?>">
        <strong>Add a bonus or deduction</strong>
        <select name="kind"><option value="bonus">Bonus</option><option value="deduction">Deduction</option></select>
        <input type="number" name="amount" min="0.01" step="0.01" placeholder="Amount" required>
        <input type="text" name="reason" maxlength="190" placeholder="Reason (the employee sees it)" required class="regular-text">
        <button class="button">Add</button>
    </form>
    <?php endif; ?>
    <p class="description">A day's pay = <?php echo esc_html($rules['day_base'] === 'basic' ? 'basic' : '(basic + allowances)'); ?> ÷ <?php echo (int) $rules['day_divisor']; ?> = <?php echo esc_html($money($p['day_value'])); ?> · an hour = <?php echo esc_html($money($p['minute_value'] * 60)); ?> (working day of <?php echo esc_html(PayCalculator::hm((int) $p['day_minutes'])); ?>). Amounts are before income tax and social insurance.</p>
    <?php endif; ?>

<?php elseif ($tab === 'month'): $total = 0.0; $paid = 0; ?>
    <form method="get" class="ews-pay-month"><input type="hidden" name="page" value="ews31-payroll">
        <label>Month <input type="month" name="month" value="<?php echo esc_attr($month); ?>"></label> <button class="button">Show</button>
        <a class="button button-primary" href="<?php echo esc_url($export_url); ?>">Export to Excel</a>
    </form>
    <?php if ($can_close): ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ews-pay-closeform" data-ews-confirm="Close <?php echo esc_attr($month_label); ?>? Its payslips will be kept as they are now<?php echo !empty($rules['employee_view']) ? ' and employees will be told they are ready' : ''; ?>.">
        <input type="hidden" name="action" value="ews_payroll_close"><?php wp_nonce_field('ews_payroll_close'); ?><input type="hidden" name="month" value="<?php echo esc_attr($month); ?>">
        <button class="button">Close <?php echo esc_html($month_label); ?></button> <span class="description">Keeps every payslip as it is now. Days to review must be fixed first.</span>
    </form>
    <?php elseif ($run): ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ews-pay-closeform" data-ews-confirm="Reopen <?php echo esc_attr($month_label); ?>? Its payslips are removed and the figures follow attendance again. What its attendance corrections carried to a later open month is taken back.">
        <input type="hidden" name="action" value="ews_payroll_reopen"><?php wp_nonce_field('ews_payroll_reopen'); ?><input type="hidden" name="month" value="<?php echo esc_attr($month); ?>">
        <button class="button">Reopen <?php echo esc_html($month_label); ?></button> <span class="description">Only to correct a mistake.</span>
    </form>
    <?php endif; ?>
    <p class="description">Worked out from attendance with the <a href="<?php echo esc_url(add_query_arg('tab', 'rules', $page_url)); ?>">payroll rules</a>. Amounts are before income tax and social insurance. Open an employee to see the days behind each figure.</p>
    <table class="widefat striped ews-pay-table">
        <thead><tr><th>Employee</th><th class="num">Monthly pay</th><th class="num">Overtime</th><th class="num">Deductions</th><th class="num">Net pay (<?php echo esc_html($cur); ?>)</th><th>Check</th></tr></thead>
        <tbody>
        <?php foreach ($people as $x): $e = $x['employee']; $p = $x['pay']; $link = add_query_arg(['month' => $month, 'employee' => (int) $e->id], $page_url); ?>
            <tr data-employee="<?php echo (int) $e->id; ?>">
                <td><a href="<?php echo esc_url($link); ?>"><strong><?php echo esc_html($e->name); ?></strong></a><?php if (isset($e->active) && !(int) $e->active): ?> <span class="ews-pay-sub" data-archived>Archived<?php echo !empty($e->last_working_day) ? ' · last working day ' . esc_html($day((string) $e->last_working_day)) : ''; ?></span><?php endif; ?></td>
                <?php if (!$p): ?>
                    <td colspan="4" class="ews-pay-none">No salary set · <a href="<?php echo esc_url(add_query_arg(['tab' => 'salaries', 'employee' => (int) $e->id], $page_url)); ?>">Set salary</a></td><td></td>
                <?php else: $total += $p['net']; $paid++; ?>
                    <td class="num"><?php echo esc_html($money($p['earned'])); ?><?php if ($p['prorated']): ?><br><span class="ews-pay-sub"><?php echo esc_html(!empty($p['prorated']['left']) ? 'to ' . $day($p['prorated']['to']) : 'from ' . $day($p['prorated']['from'])); ?></span><?php endif; ?></td>
                    <td class="num plus"><?php echo esc_html($plus($p['overtime']['amount'])); ?></td>
                    <td class="num minus"><?php echo esc_html($minus($p['total_deductions'] ?? $p['deductions'])); ?><?php if (!empty($p['bonuses']['amount'])): ?><br><span class="ews-pay-sub">bonus <?php echo esc_html($plus($p['bonuses']['amount'])); ?></span><?php endif; ?></td>
                    <td class="num"><strong><?php echo esc_html($money($p['net'])); ?></strong></td>
                    <td><?php if ($p['review']): ?><span class="ews-pay-flag"><?php echo count($p['review']); ?> to review</span><?php endif; ?></td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th>Total · <?php echo (int) $paid; ?> employees</th><th></th><th></th><th></th><th class="num"><?php echo esc_html($money($total)); ?></th><th></th></tr></tfoot>
    </table>

<?php elseif ($tab === 'salaries'): ?>
    <h2>Set a salary</h2>
    <p class="description">A new salary applies from its start date; earlier months keep the salary they had. The salary in effect on a month's last day covers the whole month, and an employee's first salary is paid from its start date. Amounts are monthly, in <?php echo esc_html($cur); ?>.</p>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ews-pay-form">
        <input type="hidden" name="action" value="ews_payroll_rate_save"><?php wp_nonce_field('ews_payroll_rate_save'); ?>
        <p><label>Employee<br><select name="employee_id" required><option value="">Choose…</option>
            <?php foreach ($salaries as $s): ?><option value="<?php echo (int) $s['employee']->id; ?>" <?php selected($selected, (int) $s['employee']->id); ?>><?php echo esc_html($s['employee']->name); ?></option><?php endforeach; ?>
        </select></label>
        <label>Starts on<br><input type="date" name="effective_from" value="<?php echo esc_attr($default_from); ?>" required></label>
        <label>Basic salary<br><input type="number" name="basic" min="0" step="0.01" required></label></p>
        <p><strong>Allowances</strong> <span class="description">(e.g. Transport, Meals; leave empty rows blank)</span></p>
        <?php for ($i = 0; $i < 4; $i++): ?>
            <p class="ews-pay-allowance"><input type="text" name="allowance_name[]" placeholder="Name"> <input type="number" name="allowance_amount[]" min="0" step="0.01" placeholder="Amount"></p>
        <?php endfor; ?>
        <p><label>Note (optional)<br><input type="text" name="note" maxlength="190" class="regular-text" placeholder="e.g. Annual raise"></label></p>
        <p><button class="button button-primary">Save salary</button></p>
    </form>
    <h2>Salaries</h2>
    <table class="widefat striped ews-pay-table">
        <thead><tr><th>Employee</th><th class="num">Basic</th><th class="num">Allowances</th><th class="num">Monthly</th><th>Since</th><th>History</th></tr></thead>
        <tbody>
        <?php foreach ($salaries as $s): $c = $s['current']; ?>
            <tr><td><strong><?php echo esc_html($s['employee']->name); ?></strong></td>
            <?php if ($c): $allow = array_sum(array_map(static function ($a) { return (float) $a['amount']; }, $c['allowances'])); ?>
                <td class="num"><?php echo esc_html($money($c['basic'])); ?></td><td class="num"><?php echo esc_html($money($allow)); ?></td><td class="num"><strong><?php echo esc_html($money($c['basic'] + $allow)); ?></strong></td><td><?php echo esc_html($c['effective_from']); ?></td>
            <?php else: ?>
                <td colspan="4" class="ews-pay-none">No salary<?php echo $s['upcoming'] ? esc_html(' yet (one starts ' . end($s['upcoming'])['effective_from'] . ')') : ''; ?></td>
            <?php endif; ?>
            <td>
                <?php if ($s['history']): ?><details><summary><?php echo count($s['history']); ?> <?php echo count($s['history']) === 1 ? 'entry' : 'entries'; ?></summary><ul>
                <?php foreach ($s['history'] as $h): $allow = array_sum(array_map(static function ($a) { return (float) $a['amount']; }, $h['allowances'])); ?>
                    <li><?php echo esc_html($h['effective_from'] . ': ' . $money($h['basic']) . ' + ' . $money($allow) . ($h['note'] !== '' ? ' · ' . $h['note'] : '')); ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ews-pay-inline" data-ews-confirm="Remove this salary entry? Months it covered will use the one before it.">
                            <input type="hidden" name="action" value="ews_payroll_rate_delete"><input type="hidden" name="rate_id" value="<?php echo (int) $h['id']; ?>"><?php wp_nonce_field('ews_payroll_rate_delete'); ?>
                            <button class="button-link-delete">Remove</button></form></li>
                <?php endforeach; ?></ul></details><?php else: ?>—<?php endif; ?>
            </td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>

<?php else: ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ews-pay-form ews-pay-rules">
        <input type="hidden" name="action" value="ews_payroll_rules_save"><?php wp_nonce_field('ews_payroll_rules_save'); ?>
        <table class="form-table" role="presentation">
            <tr><th>Currency</th><td><input type="text" name="currency" value="<?php echo esc_attr($cur); ?>" maxlength="3" size="4"> <span class="description">3-letter code, e.g. EGP</span></td></tr>
            <tr><th>A day's pay</th><td>
                <select name="day_base"><option value="gross" <?php selected($rules['day_base'], 'gross'); ?>>Basic + allowances</option><option value="basic" <?php selected($rules['day_base'], 'basic'); ?>>Basic only</option></select>
                ÷ <input type="number" name="day_divisor" min="1" max="31" step="1" value="<?php echo (int) $rules['day_divisor']; ?>" style="width:70px"> days
                <p class="description">An hour's pay = a day's pay ÷ the hours of the employee's working day (shift less the allowed break).</p></td></tr>
            <tr><th>Absent without leave</th><td>deducts <input type="number" name="absence_days" min="0" max="5" step="0.25" value="<?php echo esc_attr($num($rules['absence_days'])); ?>" style="width:80px"> day(s)' pay per day</td></tr>
            <tr><th>Late arrival</th><td>Late minutes count from the shift start, once past the grace period (<?php echo (int) $grace; ?> min, set on Schedule Configuration). Within the grace: no deduction.
                <p><label><input type="radio" name="late_mode" value="minute" <?php checked($rules['late_mode'] !== 'tiers'); ?>> By the minute (each late minute at an hour's pay ÷ 60)</label><br>
                <label><input type="radio" name="late_mode" value="tiers" <?php checked($rules['late_mode'] === 'tiers'); ?>> By tiers (the highest tier passed that day):</label></p>
                <?php $tier_rows = array_pad($rules['late_tiers'], max(4, count($rules['late_tiers'])), null); ?>
                <?php foreach ($tier_rows as $t): ?>
                    <p class="ews-pay-tier">more than <input type="number" name="late_tier_minutes[]" min="0" max="600" step="1" value="<?php echo $t ? (int) $t['after'] : ''; ?>" style="width:70px"> min
                        = <input type="number" name="late_tier_days[]" min="0" max="2" step="0.05" value="<?php echo $t ? esc_attr($num($t['days'])) : ''; ?>" style="width:70px"> day(s)' pay</p>
                <?php endforeach; ?>
                <p class="description">Example: more than 10 min = 0.25 day, more than 30 min = 0.5 day. Leave unused rows empty.</p></td></tr>
            <tr><th>Early leave</th><td>Each minute before the shift end, unless covered by an approved Early Leave request.</td></tr>
            <tr><th>Leave</th><td>Each leave type's "Paid %" (wp-admin → Leaves). 100% = paid, 0% = a full day deducted.</td></tr>
            <tr><th>Overtime</th><td>Approved and actually worked, × <input type="number" name="overtime_rate" min="1" max="5" step="0.05" value="<?php echo esc_attr($num($rules['overtime_rate'])); ?>" style="width:80px"> an hour's pay on work days,
                × <input type="number" name="overtime_rate_off" min="1" max="5" step="0.05" value="<?php echo esc_attr($num($rules['overtime_rate_off'])); ?>" style="width:80px"> on days off and company holidays.</td></tr>
            <tr><th>Limit on deductions</th><td>at most <input type="number" name="max_deduction_days" min="0" max="31" step="0.5" value="<?php echo esc_attr($num($rules['max_deduction_days'])); ?>" style="width:80px"> days' pay a month <span class="description">(0 = no limit)</span></td></tr>
        </table>
        <p><label><input type="checkbox" name="employee_view" value="1" <?php checked(!empty($rules['employee_view'])); ?>> <strong>Employees can see their own pay in the app (My Pay)</strong></label><br>
            <span class="description">Closed months as final payslips, and the current month as an estimate. Switch on once the figures have been checked.</span></p>
        <p class="description">Rates and limits must follow the labour law and your company policy; check them with HR or your accountant.</p>
        <p><button class="button button-primary">Save rules</button></p>
    </form>
<?php endif; ?>
</div>
