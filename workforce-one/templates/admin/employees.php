<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * wp-admin "Employees" page. Each table row is one update form: its fields point at the row's
 * <form> through the form="" attribute (a <form> cannot wrap table cells).
 * 3.31.71: 50 employees per page with a search; WordPress user and supervisor are typed into a field
 * that suggests from one shared list (Support\Picker), not a <select> with every name in every row.
 *
 * @var array<int,array{row:object,supervisor_id:int,team_ids:int[]}> $employees  this page of the list
 * @var array<int,object> $people         every employee (id, name, domain_name, active), by id
 * @var array<int,object> $teams          active teams (id, name, manager_employee_id, department_id)
 * @var array<int,string> $users          WordPress user id => label
 * @var array<int,string> $shifts         active shift id => label
 * @var array<int,string> $all_shifts     every shift id => label (an employee keeps an inactive shift until changed)
 * @var array<int,object> $departments    active departments (id, name)
 * @var string $search
 * @var int $paged
 * @var int $pages
 * @var int $total
 * @var string $page_url
 * @var string|null $notice
 * @var string $advance_left
 * @var string|null $error
 * @var string $post_url
 * @var string $profile_url
 * @var string $today          site date, the last working day suggested when archiving
 * @var bool $org              the organization chart is on (3.31.97): job titles are shown and edited
 * @var bool $title_required   a job title is required when adding an employee
 * @var string[] $titles       the job titles in use, suggested while typing
 * @var bool $accounts         employee accounts by invitation are on and this person may create users (3.31.200)
 * @var array<int,array{status:string,user:int,sent_at:int,email_ok:int}> $account_status  employee id => the Account column (3.31.200)
 * @var bool $add_import       adding employees from a file is on (3.32.7)
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Support\Picker;
$options = static function (array $items, int $selected, string $none) {
    echo '<option value="0">' . esc_html($none) . '</option>';
    foreach ($items as $value => $label) { echo '<option value="' . (int) $value . '"'; selected($selected, (int) $value); echo '>' . esc_html($label) . '</option>'; }
};
$person = static function (int $id) use ($people) {
    return isset($people[$id]) ? Picker::label($people[$id]->name . ' (' . $people[$id]->domain_name . ')', $id) : '';
};
$user_label = static function (int $id) use ($users) {
    return isset($users[$id]) ? Picker::label($users[$id], $id) : ($id ? '#' . $id : '');
};
$department_names = [];
foreach ($departments as $d) $department_names[(int) $d->id] = $d->name;
$pager = static function () use ($paged, $pages, $total, $search, $page_url) {
    if ($pages < 2) { echo '<span class="displaying-num">' . esc_html(sprintf('%d employees', $total)) . '</span>'; return; }
    $link = static function (int $n) use ($search, $page_url) { return add_query_arg(array_filter(['paged' => $n > 1 ? $n : null, 's' => $search !== '' ? $search : null]), $page_url); };
    echo '<span class="displaying-num">' . esc_html(sprintf('%d employees', $total)) . '</span> <span class="pagination-links">';
    echo $paged > 1 ? '<a class="button" href="' . esc_url($link($paged - 1)) . '">&lsaquo; Previous</a> ' : '';
    echo '<span class="paging-input">' . esc_html(sprintf('Page %1$d of %2$d', $paged, $pages)) . '</span>';
    echo $paged < $pages ? ' <a class="button" href="' . esc_url($link($paged + 1)) . '">Next &rsaquo;</a>' : '';
    echo '</span>';
};
?>
<div class="wrap"><h1 class="wp-heading-inline">Employees</h1> <a href="<?php echo esc_url(add_query_arg('view', 'details-import', $page_url)); ?>" class="page-title-action"><?php esc_html_e('Update details from a file', 'workforce-one'); ?></a><?php if (!empty($add_import)): ?> <a href="<?php echo esc_url(add_query_arg('view', 'add-import', $page_url)); ?>" class="page-title-action"><?php esc_html_e('Add employees from a file', 'workforce-one'); ?></a><?php endif; ?><hr class="wp-header-end">
<datalist id="ews-pick-users"><?php foreach ($users as $uid => $label): ?><option value="<?php echo esc_attr(Picker::label($label, (int) $uid)); ?>"></option><?php endforeach; ?></datalist>
<?php if ($org): ?><datalist id="ews-pick-titles"><?php foreach ($titles as $t): ?><option value="<?php echo esc_attr($t); ?>"></option><?php endforeach; ?></datalist><?php endif; ?>
<datalist id="ews-pick-employees"><?php foreach ($people as $p): if (!(int) $p->active) continue; ?><option value="<?php echo esc_attr($person((int) $p->id)); ?>"></option><?php endforeach; ?></datalist>
<?php if ($notice): ?><div class="notice notice-success is-dismissible"><p><?php echo esc_html($notice); ?></p></div><?php endif; ?>
<?php if (!empty($advance_left)): ?><div class="notice notice-warning is-dismissible" data-advance-left><p><?php echo esc_html($advance_left); ?></p></div><?php endif; ?>
<?php if ($error): ?><div class="notice notice-error is-dismissible"><p><?php echo esc_html($error); ?></p></div><?php endif; ?>

<form method="post" action="<?php echo esc_url($post_url); ?>" style="background:#fff;padding:18px;max-width:650px">
    <input type="hidden" name="action" value="ews31_employee_save"><?php wp_nonce_field('ews31_employee_save'); ?>
    <h2 style="margin-top:0">Add Employee</h2>
    <p><input name="name" required placeholder="Employee Name" style="width:100%"></p>
    <?php if ($org): ?><p><input name="job_title" list="ews-pick-titles" autocomplete="off" maxlength="120" placeholder="<?php echo esc_attr($title_required ? 'Job Title' : 'Job Title (optional)'); ?>" aria-label="Job Title" style="width:100%"<?php echo $title_required ? ' required' : ''; ?>></p><?php endif; ?>
    <p><input name="domain_name" required placeholder="Domain Name" style="width:100%"></p>
    <p><input type="email" name="email" required placeholder="Employee Email" style="width:100%"></p>
<?php if (!empty($accounts)): ?>
    <fieldset class="ews-account" style="border:1px solid #dcdcde;padding:10px 12px;margin:0 0 1em">
        <legend><strong><?php esc_html_e('Account', 'workforce-one'); ?></strong></legend>
        <p style="margin:.3em 0"><label><input type="radio" name="account_mode" value="invite" checked data-ews-account> <?php esc_html_e('Send an invitation by email', 'workforce-one'); ?></label><br><small><?php esc_html_e('They get a link to set their own password. The link works for 24 hours.', 'workforce-one'); ?></small></p>
        <p style="margin:.3em 0"><label><input type="radio" name="account_mode" value="password" data-ews-account> <?php esc_html_e('Set a password now', 'workforce-one'); ?></label><br><small><?php esc_html_e('You give them the password yourself. It is not shown again after saving.', 'workforce-one'); ?></small></p>
        <p style="margin:.3em 0"><label><input type="radio" name="account_mode" value="existing" data-ews-account> <?php esc_html_e('Link an existing user', 'workforce-one'); ?></label></p>
        <p style="margin:.3em 0"><label><input type="radio" name="account_mode" value="none" data-ews-account> <?php esc_html_e('No account yet', 'workforce-one'); ?></label><br><small><?php esc_html_e('You can send the invitation later from the list.', 'workforce-one'); ?></small></p>
        <p data-ews-account-for="invite password"><input name="account_login" autocomplete="off" maxlength="60" pattern="[a-z0-9][a-z0-9._\-]{1,58}[a-z0-9]" placeholder="<?php esc_attr_e('Login name (lowercase letters and digits)', 'workforce-one'); ?>" aria-label="<?php esc_attr_e('Login name', 'workforce-one'); ?>" style="width:100%"></p>
        <p data-ews-account-for="password"><input type="password" name="account_password" autocomplete="new-password" minlength="12" placeholder="<?php esc_attr_e('Password (at least 12 characters)', 'workforce-one'); ?>" aria-label="<?php esc_attr_e('Password', 'workforce-one'); ?>" style="width:100%"></p>
        <p data-ews-account-for="invite password"><label><input type="checkbox" name="account_link_existing" value="1"> <?php esc_html_e('If this email already belongs to a user on the site, link the employee to that user (their password and role are not changed)', 'workforce-one'); ?></label></p>
        <p data-ews-account-for="existing"><input name="wp_user_ref" list="ews-pick-users" autocomplete="off" placeholder="Link WordPress User (type to search)" style="width:100%"></p>
    </fieldset>
    <script>(function(){var f=document.currentScript.parentNode;function show(){var m=(f.querySelector('[data-ews-account]:checked')||{}).value||'invite';f.querySelectorAll('[data-ews-account-for]').forEach(function(p){var off=(' '+p.getAttribute('data-ews-account-for')+' ').indexOf(' '+m+' ')<0;p.hidden=off;p.querySelectorAll('input').forEach(function(i){i.disabled=off;});});}f.addEventListener('change',show);show();})();</script>
<?php else: ?>
    <p><input name="wp_user_ref" list="ews-pick-users" autocomplete="off" placeholder="Link WordPress User (type to search)" style="width:100%"></p>
<?php endif; ?>
    <p><select name="department_id" style="width:100%"><?php $options($department_names, 0, '-- No Department --'); ?></select></p>
    <p><input name="supervisor_employee_ref" list="ews-pick-employees" autocomplete="off" placeholder="Direct Supervisor (type to search)" style="width:100%"></p>
    <p><select name="default_shift_id" style="width:100%"><?php $options($shifts, 0, '-- Company Working Hours --'); ?></select></p>
    <p><label><input type="checkbox" name="attendance_enabled" value="1" checked> Attendance Tracking</label><br><small>Disable this for employees who should not have attendance tracking.</small></p>
    <details class="ews-ef-details"><summary><?php esc_html_e('Details for letters (optional)', 'workforce-one'); ?></summary>
        <p><input name="name_ar" dir="rtl" lang="ar" maxlength="190" placeholder="<?php esc_attr_e('Name in Arabic', 'workforce-one'); ?>" aria-label="<?php esc_attr_e('Name in Arabic', 'workforce-one'); ?>" style="width:100%"></p>
        <p><select name="gender" aria-label="<?php esc_attr_e('Gender', 'workforce-one'); ?>"><option value=""><?php esc_html_e('Gender: not set', 'workforce-one'); ?></option><option value="male"><?php esc_html_e('Male', 'workforce-one'); ?></option><option value="female"><?php esc_html_e('Female', 'workforce-one'); ?></option></select>
        <label><?php esc_html_e('Hiring date', 'workforce-one'); ?> <input type="date" name="hire_date" max="<?php echo esc_attr($today); ?>"></label></p>
    </details>
    <p><button class="button button-primary">Add Employee</button></p>
</form><br>

<p>Update an employee's details below. Each WordPress user can be linked to one employee only. In the WordPress User and Supervisor fields, type a few letters and pick from the list; clear the field to remove the link.</p>
<form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="tablenav top" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;height:auto">
    <input type="hidden" name="page" value="ews31-employees">
    <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Name, domain name or email" aria-label="Search employees">
    <button class="button">Search</button><?php if ($search !== ''): ?> <a class="button-link" href="<?php echo esc_url($page_url); ?>">Clear</a><?php endif; ?>
    <span style="margin-inline-start:auto"><?php $pager(); ?></span>
</form>
<table class="widefat striped"><thead><tr><th>Name</th><?php if ($org): ?><th>Job Title</th><?php endif; ?><th>Domain Name</th><th>Email</th><th>WordPress User</th><th>Department</th><th>Supervisor</th><th>Teams</th><th>Default Shift</th><th>Attendance Tracking</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach ($employees as $e): $r = $e['row']; $id = (int) $r->id; $f = 'ews-employee-' . $id; ?>
    <tr<?php echo !(int) $r->active ? ' style="opacity:.72"' : ''; ?>>
        <td><input form="<?php echo esc_attr($f); ?>" name="name" value="<?php echo esc_attr($r->name); ?>" required></td>
        <?php if ($org): ?><td><input form="<?php echo esc_attr($f); ?>" name="job_title" list="ews-pick-titles" autocomplete="off" maxlength="120" value="<?php echo esc_attr((string) ($r->job_title ?? '')); ?>" placeholder="No job title" aria-label="<?php echo esc_attr('Job title of ' . $r->name); ?>"></td><?php endif; ?>
        <td><input form="<?php echo esc_attr($f); ?>" name="domain_name" value="<?php echo esc_attr($r->domain_name); ?>" required></td>
        <td><input form="<?php echo esc_attr($f); ?>" type="email" name="email" value="<?php echo esc_attr($r->email); ?>" required></td>
        <td><input form="<?php echo esc_attr($f); ?>" name="wp_user_ref" list="ews-pick-users" autocomplete="off" value="<?php echo esc_attr($user_label((int) $r->wp_user_id)); ?>" placeholder="Not linked" aria-label="<?php echo esc_attr('WordPress user of ' . $r->name); ?>"><?php if (!empty($accounts) && isset($account_status[$id])): $acc = $account_status[$id]; $labels = ['none' => __('No account', 'workforce-one'), 'linked' => __('Linked', 'workforce-one'), 'sent' => __('Invitation sent', 'workforce-one'), 'expired' => __('Link expired', 'workforce-one'), 'accepted' => __('Accepted', 'workforce-one'), 'failed' => __('Not delivered', 'workforce-one'), 'missing' => __('User missing', 'workforce-one')]; ?>
            <br><small class="ews-account-state" data-account="<?php echo esc_attr($acc['status']); ?>"><?php echo esc_html($labels[$acc['status']] ?? ''); ?><?php if ($acc['status'] === 'sent' && $acc['sent_at']): ?> · <?php echo esc_html(sprintf(/* translators: %s: time since the invitation was sent, e.g. "2 hours" */ __('%s ago', 'workforce-one'), human_time_diff($acc['sent_at']))); ?><?php endif; ?></small>
            <?php if ((int) $r->active && $acc['email_ok'] && in_array($acc['status'], ['none', 'sent', 'expired', 'failed'], true)): ?>
            <br><button form="ews-invite-<?php echo (int) $id; ?>" class="button button-small" title="<?php echo esc_attr(sprintf(/* translators: %s: email address */ __('Goes to %s', 'workforce-one'), $r->email)); ?>"><?php echo esc_html($acc['status'] === 'none' ? __('Send invitation', 'workforce-one') : __('Resend invitation', 'workforce-one')); ?></button>
            <?php endif; ?>
            <?php endif; ?></td>
        <td><select form="<?php echo esc_attr($f); ?>" name="department_id"><?php $options($department_names, (int) ($r->department_id ?? 0), '-- No Department --'); ?></select></td>
        <td><input form="<?php echo esc_attr($f); ?>" name="supervisor_employee_ref" list="ews-pick-employees" autocomplete="off" value="<?php echo esc_attr($person((int) $e['supervisor_id'])); ?>" placeholder="No supervisor" aria-label="<?php echo esc_attr('Supervisor of ' . $r->name); ?>"></td>
        <td><select form="<?php echo esc_attr($f); ?>" name="team_ids[]" multiple size="3" style="min-width:180px">
            <?php foreach ($teams as $tm): ?><option value="<?php echo (int) $tm->id; ?>"<?php echo in_array((int) $tm->id, $e['team_ids'], true) ? ' selected' : ''; ?>><?php echo esc_html($tm->name . ((int) $tm->manager_employee_id === $id ? ' — Manager' : '')); ?></option><?php endforeach; ?>
        </select></td>
        <td><select form="<?php echo esc_attr($f); ?>" name="default_shift_id"><?php $row_shifts = $shifts; if (isset($all_shifts[(int) $r->default_shift_id])) $row_shifts[(int) $r->default_shift_id] = $all_shifts[(int) $r->default_shift_id]; $options($row_shifts, (int) $r->default_shift_id, 'Company Hours'); ?></select></td>
        <td><label style="display:inline-flex;align-items:center;gap:5px"><input form="<?php echo esc_attr($f); ?>" type="checkbox" name="attendance_enabled" value="1" <?php checked((int) ($r->attendance_enabled ?? 1), 1); ?>> Enabled</label><br><small>Attendance</small></td>
        <td><select form="<?php echo esc_attr($f); ?>" name="active" style="min-width:100px"><option value="1" <?php selected((int) $r->active, 1); ?>>Active</option><option value="0" <?php selected((int) $r->active, 0); ?>>Inactive</option></select>
            <?php if (!(int) $r->active): ?><br><label><small>Last working day</small><br><input form="<?php echo esc_attr($f); ?>" type="date" name="last_working_day" value="<?php echo esc_attr((string) ($r->last_working_day ?? '')); ?>" data-ews-last-day></label><?php endif; ?></td>
        <td style="white-space:nowrap">
            <form id="<?php echo esc_attr($f); ?>" method="post" action="<?php echo esc_url($post_url); ?>" style="display:inline"><input type="hidden" name="action" value="ews31_employee_update"><input type="hidden" name="id" value="<?php echo (int) $id; ?>"><?php wp_nonce_field('ews31_employee_update'); ?><button class="button">Save</button></form>
            <a class="button" href="<?php echo esc_url(add_query_arg('employee_id', $id, $profile_url)); ?>">View Profile</a>
            <?php if ((int) $r->active): ?>
            <form method="post" action="<?php echo esc_url($post_url); ?>" style="display:inline"><input type="hidden" name="action" value="ews31_employee_archive"><input type="hidden" name="id" value="<?php echo (int) $id; ?>"><?php wp_nonce_field('ews31_employee_archive'); ?><label style="font-size:12px">Last working day <input type="date" name="last_working_day" value="<?php echo esc_attr($today); ?>" required title="Payroll pays them up to this day in months not closed yet" data-ews-last-day></label> <button class="button" data-ews-confirm-key="employee_delete" style="color:#b32d2e">Archive</button></form>
            <?php endif; ?>
        </td>
    </tr>
<?php endforeach; ?>
<?php if (!$employees): ?><tr><td colspan="<?php echo $org ? 12 : 11; ?>"><?php echo $search !== '' ? 'No employee matches this search.' : 'No employees yet.'; ?></td></tr><?php endif; ?>
</tbody></table>
<?php if (!empty($accounts)): foreach ($employees as $e): $id = (int) $e['row']->id; if (!isset($account_status[$id]) || !(int) $e['row']->active) continue; ?>
<form id="ews-invite-<?php echo (int) $id; ?>" method="post" action="<?php echo esc_url($post_url); ?>" hidden><input type="hidden" name="action" value="ews_employee_invite"><input type="hidden" name="employee_id" value="<?php echo (int) $id; ?>"><?php wp_nonce_field('ews_employee_invite_' . $id); ?></form>
<?php endforeach; ?><p class="description"><?php esc_html_e('A new invitation cancels the old link. At least a minute between sends, and 5 a day.', 'workforce-one'); ?></p><?php endif; ?>
<div class="tablenav bottom" style="height:auto"><?php $pager(); ?></div>
</div>
