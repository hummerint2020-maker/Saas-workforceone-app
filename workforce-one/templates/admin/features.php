<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * wp-admin "Feature Configuration" page. Styles: assets/css/admin-features.css.
 *
 * @var array{s:array<string,mixed>,open:int,statuses:list<string>,workflow_url:string} $sc  change requests to HR (3.31.169)
 * @var array<string,bool> $on                 feature switches (tasks, corrections, daily_workers, office_minimum, week_lock, presence_qr, presence_verification, breaks, face, recognition, kudos, overtime, early_leave_office_only, early_leave_self, confirm_global, app_api, api_refresh_safe)
 * @var list<string> $om_managers  the team managers the managers' minimum counts (3.31.153)
 * @var array{hidden:list<string>} $att_page_cards  the Attendance page cards hidden by the administrator (3.31.152)
 * @var array{per_day:int,duration:int,escalation:int} $breaks
 * @var array{max:int,monthly:int} $early_leave
 * @var array<string,int|float> $face           face tuning values
 * @var array<string,array> $face_fields        key => [label, min, max, step]
 * @var int[] $detector_sizes
 * @var array{attempts:int,attempt_days:int,alert:int,photo:int,photo_days:int,photo_viewers:string} $evidence  Settings\SignInEvidence (3.31.92)
 * @var array<string,mixed> $whatsapp  WhatsApp notifications (3.31.178): whatsapp_features_view()
 * @var array{on:bool,exposed:bool,roles_url:string} $announcements  announcements (3.31.205)
 * @var array{on:bool,url:string} $journey  employee journey (3.31.222)
 * @var bool $office_days  the office days report (3.31.220)
 * @var array{on:bool,url:string} $leave_limits  the most people away on one day, and closed days (3.31.226)
 * @var array<string,mixed> $leave_files  leave attachments (3.31.174): on, months, choices, can, exposed, leaves_url, roles_url
 * @var array<string,mixed> $planner      schedule planner (3.31.170): on, gemini, settings, key (none|set|unreadable), can, sodium, types_ok
 * @var array<string,mixed> $ai           AI on reports (3.31.172): reports, summary, settings, key, can, roles_url
 * @var array<string,mixed> $splash
 * @var array<string,mixed> $offline        Settings\OfflineScreen::config() (3.31.93)
 * @var array<string,array> $offline_texts   OfflineScreen::TEXTS
 * @var array<string,string[]> $offline_sections  OfflineScreen::SECTIONS
 * @var string $offline_preview             the offline page in preview mode (add &preview=off|press|down)
 * @var array{enabled:int,max_delay_hours:int,monthly_cap:int} $offline_mode  Settings\OfflineMode::config() (3.31.183)
 * @var array{enabled:int,audience:string,employee_view:string,wide_span:int,title_required:int} $org  Settings\OrgChartSettings::config() (3.31.97)
 * @var string $org_url                     wp-admin → People → Org chart
 * @var array{manager_decides:int,on_return:string,who:string,ask_on_leave:string} $substitute  Approvals\Substitutes::settings() (3.31.107)
 * @var string $substitutes_url             wp-admin → Substitutes
 * @var array<string,mixed> $advance       Payroll\Advances::settings() (3.31.109)
 * @var string $advances_url
 * @var int $health_rate       System health: percent of requests with query detail (3.31.110)
 * @var int $health_retention  System health: days of daily history
 * @var string $health_url
 * @var array{mode:string,limit:int} $recognition
 * @var array<string,string> $confirm_labels
 * @var array<string,int> $confirm
 * @var array<string,mixed> $branch        Settings\BranchSettings (3.31.72)
 * @var int $branch_count                  active work locations
 * @var string $locations_url
 * @var string $privacy_html                    section rendered by the Privacy module
 * @var int $presence_minutes                   time an employee has to answer a presence request
 * @var array<string,mixed> $office_minimum   Settings\OfficeMinimumSettings (3.31.77): the tab's settings (3.31.154)
 * @var array<int,array{name:string,own:bool,people:int}> $om_departments  the active departments, for the tabs (3.31.154)
 * @var int $om_dept                          the department tab shown (0 = the company)
 * @var bool $om_dept_own                     whether that department has its own settings
 * @var array<string,mixed> $week_lock        Settings\WeekLockSettings (3.31.121)
 * @var array{week:string,at:string} $week_lock_next   the next cutoff
 * @var string $timezone                       the site's time zone
 * @var string $roles_url                      Roles & Permissions
 * @var bool $week_lock_can                    may change the Week lock settings ("Edit a locked week")
 * @var array<int,array{name:string,size:int,share:int}> $om_teams   teams with their size and automatic share
 * @var string[] $om_statuses                  the schedule statuses that exist
 * @var string[] $weekday_names                 0 = Sunday
 * @var int[] $working_days
 * @var array{page_url:string,workflow_url:string,hr_set:bool,s:array<string,mixed>} $hr_letters  HR letters (3.31.144)
 * @var string $system_messages_url  System messages (3.31.166)
 * @var array{s:array<string,mixed>,ended:bool,people:array<int,object>,with_birthday:int,total:int,moments_url:string,preview_url:string} $occasions  Occasions (3.31.145)
 * @var bool $saved
 * @var string|null $error
 * @var string $post_url
 * @var callable(string):void $mark a card starts here (3.31.185: the new layout cuts the page into its cards; the classic one prints nothing)
 * @var string $layout_offer the new layout's offer, '' when not shown (3.31.185)
 * @var array<string,mixed> $ramadan Ramadan working hours (3.31.186): ramadan_features_view()
 * @var callable(string):bool $opens whether a page this card links to is there for this person (3.31.185: a page that exists only
 *      while its feature is on, or for some people, is not linked to otherwise; it answered "not found")
 * @var list<string> $plan_locked features the subscription's plan does not include (licensing, phase 5; [] while off)
 */
if (!defined('ABSPATH')) exit;
$switch = static function (string $name, bool $checked, string $label = 'Enabled') use ($plan_locked) {
    // A feature outside the plan (licensing, phase 5): drawn off and disabled; the admin's choice is kept for later.
    $feature = (string) preg_replace('/_enabled$/', '', $name);
    $locked = in_array(['break' => 'breaks'][$feature] ?? $feature, $plan_locked, true);
    echo '<label class="wfo-feature-status"><input type="checkbox" name="' . esc_attr($name) . '" value="1" ' . checked($checked, true, false) . disabled($locked, true, false) . '> ' . esc_html($label) . '</label>';
    if ($locked) echo ' <span class="description wfo-sublock">' . esc_html__('Not included in your plan', 'workforce-one') . '</span>';
};
?>
<div class="wrap"><h1>Feature Configuration</h1>
<?php if ($saved): ?><div class="notice notice-success is-dismissible"><p>Feature configuration saved.</p></div><?php endif; ?>
<?php if ($error): ?><div class="notice notice-error is-dismissible"><p><?php echo esc_html($error); ?></p></div><?php endif; ?>
<?php echo $layout_offer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped by features_layout_offer() (3.31.185). ?>
<div class="wfo-features-shell" style="margin-top:18px">
<div class="wfo-features-intro"><p>Enable or disable optional Workforce One features. Disabling a feature hides it from users and blocks direct access to its functionality.</p></div>
<form method="post" action="<?php echo esc_url($post_url); ?>">
<?php wp_nonce_field('ews_features_save'); ?>
<input type="hidden" name="action" value="ews31_features_save">
<input type="hidden" name="corrections_present" value="1">
<input type="hidden" name="daily_workers_present" value="1">
<input type="hidden" name="office_minimum_present" value="1">
<input type="hidden" name="week_lock_present" value="1">
<input type="hidden" name="attendance_cards_present" value="1">
<input type="hidden" name="leave_type_present" value="1">
<input type="hidden" name="att_page_cards_present" value="1">
<input type="hidden" name="evidence_present" value="1">
<input type="hidden" name="offline_present" value="1">
<input type="hidden" name="org_present" value="1">
<input type="hidden" name="my_approvals_present" value="1">
<input type="hidden" name="app_api_present" value="1">
<input type="hidden" name="substitutes_present" value="1">
<input type="hidden" name="advances_present" value="1">
<input type="hidden" name="hr_letters_present" value="1">
<input type="hidden" name="health_present" value="1">
<input type="hidden" name="system_messages_present" value="1">
<input type="hidden" name="skeleton_present" value="1">
<input type="hidden" name="dark_mode_present" value="1">
<input type="hidden" name="insights_pulse_present" value="1">
<input type="hidden" name="attendance_compact_present" value="1">
<input type="hidden" name="attendance_hide_days_present" value="1">
<input type="hidden" name="requests_waiting_first_present" value="1">
<input type="hidden" name="approvals_overdue_first_present" value="1">

<?php $mark('tasks'); ?><div class="wfo-feature-section"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title">Tasks</div><div class="wfo-feature-desc">Native Workforce One task management with personal tasks, manager assignment, priorities and due dates.</div></div>
    <?php $switch('tasks_enabled', $on['tasks']); ?>
</div></div>

<?php $mark('corrections'); ?><div class="wfo-feature-section" id="ews-corrections"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title">Attendance Corrections</div><div class="wfo-feature-desc">Employees ask to correct a forgotten Sign In / Sign Out or a wrong time; the manager decides with the day's evidence; HR can correct directly. Recorded events are never changed.<?php if ($opens('ews31-corrections')): ?> <a href="<?php echo esc_url(admin_url('admin.php?page=ews31-corrections&tab=settings')); ?>">Settings</a><?php endif; ?></div></div>
    <?php $switch('corrections_enabled', $on['corrections']); ?>
</div></div>

<?php $mark('attendance_cards'); ?><div class="wfo-feature-section" id="ews-attendance-cards"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Attendance card details', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('On the Attendance page, each card (Employees, Present, Late, Absent, Attendance rate) opens a list with the person, the day and the time: sign-in and sign-out, the minutes late against the person\'s shift, or where an absent person was planned. It shows the same people the manager sees on the page, with the page\'s own filters. Off by default.', 'workforce-one'); ?></div></div>
    <?php $switch('attendance_cards_enabled', $on['attendance_cards']); ?>
</div></div>

<?php $mark('leave_type'); ?><div class="wfo-feature-section" id="ews-leave-type"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Leave type on the Attendance page', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('A day of approved leave shows its type (Annual, Sick, Casual, or any type in Leave Types) instead of "Leave", with a Leave days card. A day set to leave by hand and a company holiday show as before. Off by default.', 'workforce-one'); ?></div></div>
    <?php $switch('leave_type_enabled', $on['leave_type']); ?>
</div></div>

<?php $mark('att_page_cards'); ?><div class="wfo-feature-section" id="ews-attendance-page-cards"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Attendance page cards', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('The cards shown above the Attendance grid, for every manager.', 'workforce-one'); ?></div></div>
</div>
    <fieldset class="wfo-lt-cards"><legend class="screen-reader-text"><?php esc_html_e('Attendance page cards', 'workforce-one'); ?></legend>
    <?php foreach (['people' => __('Employees', 'workforce-one'), 'present' => __('Present days', 'workforce-one'), 'late' => __('Late days', 'workforce-one'), 'absent' => __('Absent days', 'workforce-one'),
        'leave' => __('Leave days', 'workforce-one'), 'rate' => __('Attendance rate', 'workforce-one')] as $apc_key => $apc_label): ?>
        <label class="wfo-lt-card"><input type="checkbox" name="att_page_cards[]" value="<?php echo esc_attr($apc_key); ?>" <?php checked(!in_array($apc_key, $att_page_cards['hidden'], true)); ?>> <?php echo esc_html($apc_label); ?><?php if ($apc_key === 'leave'): ?> <span class="description"><?php esc_html_e('(with Leave type)', 'workforce-one'); ?></span><?php endif; ?></label>
    <?php endforeach; ?>
    </fieldset>
    <p class="description"><?php esc_html_e('All shown by default, as today. A hidden card is only taken off the page; the numbers stay in the reports.', 'workforce-one'); ?></p>
</div>

<?php $mark('attendance_compact'); ?><div class="wfo-feature-section" id="ews-attendance-compact"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Attendance page: compact layout', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('The same Attendance page in less space, so the employees start higher: the cards in one row, "Set…" and "Branch…" side by side, the office minimum warning and Plan the week on one line each. Days that have not come yet show their plan only. Nothing is removed. Off: the page looks as it does today.', 'workforce-one'); ?></div></div>
    <?php $switch('attendance_compact_enabled', $on['attendance_compact']); ?>
</div></div>

<?php $mark('attendance_hide_days'); ?><div class="wfo-feature-section" id="ews-attendance-hide-days"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Attendance page: hide the row of days', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('Takes "Set…" and "Branch…" above each day off the Attendance page, so a day is not set for everyone from there. The search and the filters stay, and each person\'s day is still changed from the list. On a phone the office minimum counters stay in their place. Off: the row shows, as it does today.', 'workforce-one'); ?></div></div>
    <?php $switch('attendance_hide_days_enabled', $on['attendance_hide_days']); ?>
</div></div>

<?php $mark('my_approvals'); ?><div class="wfo-feature-section" id="ews-my-approvals"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title">My approvals and My requests</div><div class="wfo-feature-desc">One inbox in the app for every request waiting for a person's decision (leave, overtime, corrections, swaps, face reset), with its level, how long it has waited and the path, and approving several at once. Each employee also gets My requests, to follow their requests level by level and withdraw one still waiting. The approval lists inside each page stay. Who decides, the reason to reject and when a request is overdue: <a href="<?php echo esc_url(admin_url('admin.php?page=ews31-approvals')); ?>">Approval Workflows</a>.</div></div>
    <?php $switch('my_approvals_enabled', $on['my_approvals']); ?>
</div>
<div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Leave in My requests', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('My requests also shows every leave balance, lets an employee ask to cancel an approved leave that has not started, and keeps the whole leave and early leave history. The office minimum warning also shows on leave in My approvals. With leave approvals off, the administrators are told of a cancellation asked. Only while My approvals is on.', 'workforce-one'); ?></div></div>
    <input type="hidden" name="my_requests_leave_present" value="1"><?php $switch('my_requests_leave_enabled', $on['my_requests_leave']); ?>
</div>
<div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Leave return', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('An employee can say they are back at work on any day of an approved leave, the first or the last one too, and change a leave more than once (each change approved as a cancellation is today). Approved leave days are locked in the Attendance grid, the single day edit and the import, even for a locked week. HR records a return the employee forgot to ask for, with a reason, and finds leave days changed in the schedule before on the Leaves page. Days in a closed payroll month stay leave; a day returned is never returned twice; the carried days of the next year follow a late return. Off: exactly as today.', 'workforce-one'); ?></div></div>
    <input type="hidden" name="leave_return_present" value="1"><?php $switch('leave_return_enabled', $on['leave_return']); ?>
</div>
<div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Company holidays are not leave days', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('A leave no longer counts the company holidays inside it: they are not taken from the balance and stay holidays in the schedule. HR finds the leaves of this year that were charged for a holiday before on the Leaves page and gives those days back; the employee is told, and it is in the Audit Log. Off: exactly as today.', 'workforce-one'); ?></div></div>
    <input type="hidden" name="leave_holidays_present" value="1"><?php $switch('leave_holidays_enabled', $on['leave_holidays']); ?>
</div>
<div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Leave page in the app', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('On: shown as today. Off: the menu item goes, and its links open My requests (or My approvals for a decision). Can be turned off only while Leave in My requests is on.', 'workforce-one'); ?></div></div>
    <?php $switch('leave_page_enabled', $on['leave_page']); ?>
</div>
<div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Corrections balance in My requests', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('"Your balance" at the top of My requests also shows how many attendance corrections are left this month, and what happens to the next one once none are left. Only while Attendance corrections and My approvals are on, and a monthly limit is set.', 'workforce-one'); ?></div></div>
    <input type="hidden" name="my_requests_cx_balance_present" value="1"><?php $switch('my_requests_cx_balance_enabled', $on['my_requests_cx_balance']); ?>
</div></div>

<?php $mark('requests_waiting_first'); ?><div class="wfo-feature-section" id="ews-requests-waiting-first"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('My requests: waiting first', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('A new look for My requests: the requests waiting for a decision on top, each with whom it is, since when and which step; then an HR letter ready to download or collect (14 days); then the history of the last two months, with "Show older". A request opens to its steps, Withdraw or Change the leave. Nothing is removed. Off: the page looks as it does today.', 'workforce-one'); ?></div></div>
    <?php $switch('requests_waiting_first_enabled', $on['requests_waiting_first']); ?>
</div>
    <?php if ($on['requests_waiting_first'] && !$on['my_approvals']): ?><div class="notice notice-warning inline"><p><?php esc_html_e('My approvals and My requests is off, so this has no effect until it is on.', 'workforce-one'); ?></p></div><?php endif; ?>
</div>

<?php $mark('approvals_overdue_first'); ?><div class="wfo-feature-section" id="ews-approvals-overdue-first"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('My approvals: overdue first', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('A new look for My approvals: the overdue requests on top, then what a colleague asked of the person, then the rest. What a decision needs is on the card: the balance after, who else is away, the office minimum. Reject asks for the reason in the card. Under them, the person\'s last 5 decisions, with "Show older" for two months. Nothing is removed. Off: the page looks as it does today.', 'workforce-one'); ?></div></div>
    <?php $switch('approvals_overdue_first_enabled', $on['approvals_overdue_first']); ?>
</div>
    <?php if ($on['approvals_overdue_first'] && !$on['my_approvals']): ?><div class="notice notice-warning inline"><p><?php esc_html_e('My approvals and My requests is off, so this has no effect until it is on.', 'workforce-one'); ?></p></div><?php endif; ?>
</div>

<?php $mark('hub_reports'); ?><div class="wfo-feature-section" id="ews-hub-reports"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Requests Hub reports', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('A Reports tab on the Requests Hub: every request in every status, who decided it and when, with a CSV and Excel export. View only: requests are still decided on the first tab and in My approvals. Off, the Requests Hub is exactly as today.', 'workforce-one'); ?> <a href="<?php echo esc_url(admin_url('admin.php?page=ews31-requests')); ?>"><?php esc_html_e('Requests Hub', 'workforce-one'); ?></a></div></div>
    <input type="hidden" name="hub_reports_present" value="1"><?php $switch('hub_reports_enabled', $on['hub_reports']); ?>
</div></div>

<?php $mark('advances'); ?><div class="wfo-feature-section" id="ews-advances"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Salary advances', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('Employees ask for an advance from My requests → New request and choose how many months to pay it back over. It is decided on the approval engine (by default the direct manager, then Finance); Finance records it as paid, and the instalments come off the pay from the month after.', 'workforce-one'); ?><?php if ($opens('ews31-advances')): ?> <a href="<?php echo esc_url($advances_url); ?>"><?php esc_html_e('Advances', 'workforce-one'); ?></a><?php endif; ?></div></div>
    <?php $switch('advances_enabled', $on['advances']); ?>
</div>
<div class="wfo-feature-fields">
    <label><span class="wfo-field-label"><?php esc_html_e('The most per advance, in months of salary (0 = no limit by salary)', 'workforce-one'); ?></span><input type="number" name="advance_months_salary" min="0" max="24" step="0.5" value="<?php echo esc_attr((string) $advance['months_salary']); ?>"></label>
    <label><span class="wfo-field-label"><?php esc_html_e('And at most this amount (0 = none)', 'workforce-one'); ?></span><input type="number" name="advance_max_amount" min="0" step="1" value="<?php echo esc_attr((string) $advance['max_amount']); ?>"></label>
    <label><span class="wfo-field-label"><?php esc_html_e('The most instalments (months)', 'workforce-one'); ?></span><input type="number" name="advance_max_instalments" min="1" max="60" value="<?php echo (int) $advance['max_instalments']; ?>"></label>
    <label><span class="wfo-field-label"><?php esc_html_e('After how many months with the company', 'workforce-one'); ?></span><input type="number" name="advance_min_service" min="0" max="120" value="<?php echo (int) $advance['min_service_months']; ?>"></label>
    <label><span class="wfo-field-label"><?php esc_html_e('Times Finance may move an instalment to the end, per advance (0 = no limit)', 'workforce-one'); ?></span><input type="number" name="advance_max_moves" min="0" max="12" value="<?php echo (int) $advance['max_moves']; ?>"></label>
    <label><input type="checkbox" name="advance_one_open" value="1" <?php checked(!empty($advance['one_open'])); ?>> <?php esc_html_e('One open advance at a time', 'workforce-one'); ?></label>
</div></div>

<?php $mark('hr_letters'); ?><div class="wfo-feature-section" id="ews-hr-letters"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('HR letters', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('Employees ask HR for a letter from My requests; it goes through the "HR Letter" approval workflow (HR at one level by default). Each type is a PDF made from its template, a file HR uploads, or the request only.', 'workforce-one'); ?><?php if ($opens('ews31-hr-letters')): ?> <a href="<?php echo esc_url($hr_letters['page_url']); ?>"><?php esc_html_e('Types & templates', 'workforce-one'); ?></a><?php endif; ?> · <a href="<?php echo esc_url($hr_letters['workflow_url']); ?>"><?php esc_html_e('The "HR Letter" workflow', 'workforce-one'); ?></a></div></div>
    <?php $switch('hr_letters_enabled', $on['hr_letters']); ?>
</div>
<?php if ($on['hr_letters'] && !$hr_letters['hr_set']): ?><div class="notice notice-warning inline"><p><?php esc_html_e('HR is not set in Approval Workflows: requests will go to the administrators.', 'workforce-one'); ?></p></div><?php endif; ?>
<?php if ($on['hr_letters'] && !$on['my_approvals']): ?><div class="notice notice-warning inline"><p><?php esc_html_e('My approvals and My requests is off: employees will have nowhere to ask.', 'workforce-one'); ?></p></div><?php endif; ?>
<div class="wfo-feature-fields">
    <span class="wfo-field-label"><?php esc_html_e('Languages', 'workforce-one'); ?></span>
    <label><input type="checkbox" name="hl_languages[]" value="ar" <?php checked(in_array('ar', $hr_letters['s']['languages'], true)); ?>> عربي</label>
    <label><input type="checkbox" name="hl_languages[]" value="en" <?php checked(in_array('en', $hr_letters['s']['languages'], true)); ?>> English</label>
    <label><span class="wfo-field-label"><?php esc_html_e('Addressed to (default, Arabic)', 'workforce-one'); ?></span><input type="text" name="hl_addressee_ar" dir="rtl" value="<?php echo esc_attr($hr_letters['s']['addressee_ar']); ?>"></label>
    <label><span class="wfo-field-label"><?php esc_html_e('Addressed to (default, English)', 'workforce-one'); ?></span><input type="text" name="hl_addressee_en" value="<?php echo esc_attr($hr_letters['s']['addressee_en']); ?>"></label>
    <label><span class="wfo-field-label"><?php esc_html_e('Currency in letters (Arabic · English; empty = the payroll currency code)', 'workforce-one'); ?></span><input type="text" name="hl_currency_ar" dir="rtl" value="<?php echo esc_attr($hr_letters['s']['currency_ar']); ?>"> <input type="text" name="hl_currency_en" value="<?php echo esc_attr($hr_letters['s']['currency_en']); ?>"></label>
    <label><input type="checkbox" name="hl_other" value="1" <?php checked(!empty($hr_letters['s']['other'])); ?>> <?php esc_html_e('"Other": employees may ask for a letter not in the list', 'workforce-one'); ?></label>
    <label><input type="checkbox" name="hl_one_open" value="1" <?php checked(!empty($hr_letters['s']['one_open'])); ?>> <?php esc_html_e('One open request per type and language', 'workforce-one'); ?></label>
</div></div>

<?php
// Occasions (3.31.145, docs/tasks/occasions.md; mockup docs/mockups/occasions/features).
$occ = $occasions['s'];
$occ_labels = ['valentine' => __('Valentine\'s Day', 'workforce-one'), 'ramadan' => __('Ramadan', 'workforce-one'), 'eid_fitr' => __('Eid al-Fitr', 'workforce-one'),
    'eid_adha' => __('Eid al-Adha', 'workforce-one'), 'christmas' => __('Christmas', 'workforce-one'), 'new_year' => __('New Year', 'workforce-one'), 'halloween' => __('Halloween', 'workforce-one'),
    'national' => __('National day · Egypt', 'workforce-one'), 'company_birthday' => __('The company\'s birthday', 'workforce-one'), 'birthday' => __('The employee\'s birthday', 'workforce-one')];
$occ_fields = ['card_title' => [__('Greeting card title', 'workforce-one'), 60], 'card_line' => [__('The line under it', 'workforce-one'), 120],
    'moment_title' => [__('The big words of the occasion\'s moment', 'workforce-one'), 40], 'moment_line' => [__('The line under the moment', 'workforce-one'), 120]];
?>
<?php $mark('occasions'); ?><div class="wfo-feature-section" id="ews-occasions"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Occasions', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('Decorations and colours for an occasion on the employee app, the login page and kiosks. You switch it on and off; nothing starts by itself.', 'workforce-one'); ?></div></div>
    <?php $switch('occasions_enabled', $on['occasions']); ?>
</div>
<input type="hidden" name="occasions_present" value="1">
<?php if ($occasions['ended']): ?><div class="notice notice-info inline"><p><?php /* translators: %s: a date */ echo esc_html(sprintf(__('The occasion ended on %s. Choose another one or a new last day.', 'workforce-one'), $occ['until'])); ?></p></div><?php endif; ?>
<div class="wfo-feature-fields occ-fields">
    <div class="occ-wide"><span class="wfo-field-label"><?php esc_html_e('The occasion on now (one at a time)', 'workforce-one'); ?></span><div class="occ-grid">
        <?php foreach (\WorkforceOne\Settings\Occasions::COMPANY as $k): ?>
        <label class="occ-pick<?php echo $occ['active'] === $k ? ' is-on' : ''; ?>"><input type="radio" name="occ_active" value="<?php echo esc_attr($k); ?>" <?php checked($occ['active'], $k); ?>><span class="occ-sw wfo-occ-<?php echo esc_attr($k); ?>"><i></i><i></i><i></i></span><b><?php echo esc_html($occ_labels[$k]); ?></b><a href="<?php echo esc_url(str_replace('__key__', $k, $occasions['preview_url'])); ?>" class="occ-prev" target="_blank" rel="noopener"><?php esc_html_e('Preview', 'workforce-one'); ?></a></label>
        <?php endforeach; ?>
        <label class="occ-pick is-none<?php echo $occ['active'] === '' ? ' is-on' : ''; ?>"><input type="radio" name="occ_active" value="" <?php checked($occ['active'], ''); ?>><b><?php esc_html_e('No occasion', 'workforce-one'); ?></b><span class="occ-note"><?php esc_html_e('Birthdays only, if on', 'workforce-one'); ?></span></label>
    </div></div>
    <div class="occ-wide"><span class="wfo-field-label"><?php esc_html_e('How it shows', 'workforce-one'); ?></span><div class="occ-modes wfo-occ-ramadan">
        <label class="occ-mode<?php echo $occ['mode'] === 'bg' ? ' is-on' : ''; ?>"><input type="radio" name="occ_mode" value="bg" <?php checked($occ['mode'], 'bg'); ?>><b><?php esc_html_e('Top bar and background', 'workforce-one'); ?></b><small><?php esc_html_e('A few seconds of movement when a page opens, then the decorations stay quietly behind the content.', 'workforce-one'); ?></small><span class="occ-mini is-bg"></span></label>
        <label class="occ-mode<?php echo $occ['mode'] === 'full' ? ' is-on' : ''; ?>"><input type="radio" name="occ_mode" value="full" <?php checked($occ['mode'], 'full'); ?>><b><?php esc_html_e('Falling over the whole screen', 'workforce-one'); ?></b><small><?php esc_html_e('Falls over the screen once for a few seconds, then is gone. It never blocks a tap or stays over Sign In / Out.', 'workforce-one'); ?></small><span class="occ-mini is-full"></span></label>
    </div></div>
    <label><span class="wfo-field-label"><?php esc_html_e('Last day (optional)', 'workforce-one'); ?></span><input type="date" name="occ_until" value="<?php echo esc_attr($occ['until']); ?>"><small class="occ-help"><?php esc_html_e('Empty: until you switch it off.', 'workforce-one'); ?></small></label>
    <label><span class="wfo-field-label"><?php esc_html_e('The company\'s founding date', 'workforce-one'); ?></span><input type="date" name="occ_founded" value="<?php echo esc_attr($occ['founded']); ?>"><small class="occ-help"><?php esc_html_e('For "N years together" on the company\'s birthday.', 'workforce-one'); ?></small></label>
    <label class="occ-check"><input type="checkbox" name="occ_kiosk" value="1" <?php checked(!empty($occ['kiosk'])); ?>> <?php esc_html_e('Show on kiosk screens', 'workforce-one'); ?><small class="occ-help"><?php esc_html_e('The company occasion only, never names.', 'workforce-one'); ?></small></label>
</div>
<div class="wfo-subpanel"><div class="wfo-subpanel-title"><label><input type="checkbox" name="occ_birthdays" value="1" <?php checked(!empty($occ['birthdays'])); ?>> <?php esc_html_e('Celebrate each employee on their birthday', 'workforce-one'); ?></label></div>
    <p class="wfo-subpanel-desc"><?php /* translators: 1: employees with a birthday saved, 2: active employees */ echo esc_html(sprintf(__('On their day only they see the decorations and "Happy birthday". The year is never shown. %1$d of %2$d employees have a birthday saved in', 'workforce-one'), $occasions['with_birthday'], $occasions['total'])); ?> <a href="<?php echo esc_url($occasions['moments_url']); ?>"><?php esc_html_e('Employee Moments', 'workforce-one'); ?></a></p>
    <label><span class="wfo-field-label"><?php esc_html_e('Everyone sees the decorations on the birthday of:', 'workforce-one'); ?></span>
    <select name="occ_people[]" multiple size="6" class="occ-people-select"><?php foreach ($occasions['people'] as $p): ?><option value="<?php echo (int) $p->id; ?>" <?php selected(in_array((int) $p->id, $occ['people'], true)); ?>><?php echo esc_html($p->name); ?></option><?php endforeach; ?></select></label>
    <small class="occ-help"><?php /* translators: %d: the most people */ echo esc_html(sprintf(__('Hold Ctrl (⌘ on a Mac) to pick several, %d at most. On their day the decorations and a greeting with their name show to every employee (not on kiosks or the login page).', 'workforce-one'), \WorkforceOne\Settings\Occasions::PEOPLE_MAX)); ?> <?php esc_html_e('This works on its own, with the switch above on or off.', 'workforce-one'); ?></small>
    <label class="occ-check"><input type="checkbox" name="occ_cake_self" value="1" <?php checked(!empty($occ['cake_self'])); ?>> <?php esc_html_e('The cake moment for the birthday person', 'workforce-one'); ?><small class="occ-help"><?php esc_html_e('A cake, its candle blown out and "HAPPY BIRTHDAY", once a day when they open the app.', 'workforce-one'); ?></small></label>
    <label class="occ-check"><input type="checkbox" name="occ_cake_everyone" value="1" <?php checked(!empty($occ['cake_everyone'])); ?>> <?php esc_html_e('The cake moment for everyone on the picked people\'s birthday', 'workforce-one'); ?><small class="occ-help"><?php esc_html_e('Once a day for each employee.', 'workforce-one'); ?></small></label>
</div>
<div class="wfo-subpanel occ-texts" data-occ-texts><div class="wfo-subpanel-title"><?php esc_html_e('The words for each occasion', 'workforce-one'); ?></div>
    <p class="wfo-subpanel-desc"><?php esc_html_e('Write the words each occasion shows, in Arabic and English. An empty box uses the built-in words.', 'workforce-one'); ?></p>
    <label class="occ-text-pick"><span class="wfo-field-label"><?php esc_html_e('Occasion', 'workforce-one'); ?></span><select data-occ-text-pick><?php foreach (\WorkforceOne\Settings\Occasions::TEXT_KEYS as $k): ?><option value="<?php echo esc_attr($k); ?>" <?php selected($k, $occ['active'] !== '' ? $occ['active'] : 'ramadan'); ?>><?php echo esc_html($occ_labels[$k]); ?></option><?php endforeach; ?></select></label>
    <?php foreach (\WorkforceOne\Settings\Occasions::TEXT_KEYS as $k): ?>
    <div class="occ-text-set wfo-occ-<?php echo esc_attr($k); ?>" data-occ-text-set="<?php echo esc_attr($k); ?>"<?php echo $k === ($occ['active'] !== '' ? $occ['active'] : 'ramadan') ? '' : ' hidden'; ?>>
        <?php foreach ($occ_fields as $f => [$flabel, $max]): ?>
        <div class="occ-text-row"><span class="wfo-field-label"><?php echo esc_html($flabel); ?></span><div class="occ-text-pair">
            <label><small>عربي</small><input type="text" dir="rtl" maxlength="<?php echo (int) $max; ?>" name="occ_text[<?php echo esc_attr($k); ?>][<?php echo esc_attr($f); ?>][ar]" value="<?php echo esc_attr(\WorkforceOne\Settings\Occasions::text($occ, $k, $f, 'ar')); ?>" data-occ-field="<?php echo esc_attr($f); ?>"></label>
            <label><small>English</small><input type="text" dir="ltr" maxlength="<?php echo (int) $max; ?>" name="occ_text[<?php echo esc_attr($k); ?>][<?php echo esc_attr($f); ?>][en]" value="<?php echo esc_attr(\WorkforceOne\Settings\Occasions::text($occ, $k, $f, 'en')); ?>"></label>
        </div><small class="occ-help"><?php /* translators: %d: characters */ echo esc_html(sprintf(__('%d characters at most.', 'workforce-one'), $max)); ?></small></div>
        <?php endforeach; ?>
        <div class="occ-text-preview"><span class="wfo-field-label"><?php esc_html_e('Preview', 'workforce-one'); ?></span>
            <div class="wfo-occ-greet"><div class="wfo-occ-greet-text"><b data-occ-preview="card_title"><?php echo esc_html($occ_labels[$k]); ?></b><small data-occ-preview="card_line"></small></div><span class="wfo-occ-greet-art"></span></div></div>
    </div>
    <?php endforeach; ?>
    <p class="occ-help"><?php esc_html_e('In the employee\'s birthday you may write {name} for their first name, and {years} in the company\'s birthday for the number of years.', 'workforce-one'); ?></p>
</div></div>

<?php $mark('app_api'); ?><div class="wfo-feature-section" id="ews-app-api"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Mobile app API', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('Lets the Android and iPhone apps read the signed-in employee’s profile and menu, their own schedule and today’s attendance. Read only: it changes no rule, permission or request, and an employee can only ever read their own data. Off, the apps get “disabled” and nothing else changes.', 'workforce-one'); ?></div></div>
    <?php $switch('app_api_enabled', $on['app_api']); ?>
</div>
<div class="wfo-feature-fields">
    <label><input type="checkbox" name="api_refresh_safe" value="1" <?php checked(!empty($on['api_refresh_safe'])); ?>> <?php esc_html_e('Safer app sign-in refresh: a phone that refreshes its sign-in several times at once, or retries, stays signed in (up to 4 more times within 30 seconds); a database error no longer signs it out. Off: as before.', 'workforce-one'); ?></label>
</div></div>

<?php $mark('health'); ?><div class="wfo-feature-section" id="ews-system-health"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('System health', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('Measures how long Workforce One’s pages, actions and scheduled jobs take, their database queries, memory and PHP errors, and lists what to look at first. The data stays in this site’s database; nothing is sent anywhere. Adds about 1 ms to a Workforce One request.', 'workforce-one'); ?><?php if ($opens('ews31-system-health')): ?> <a href="<?php echo esc_url($health_url); ?>"><?php esc_html_e('System health', 'workforce-one'); ?></a><?php endif; ?></div></div>
    <?php $switch('health_enabled', $on['health']); ?>
</div>
<?php if (is_multisite() && !is_super_admin()): ?><p class="description"><?php esc_html_e('On a network only a super admin can change this.', 'workforce-one'); ?></p><?php endif; ?>
<div class="wfo-feature-fields">
    <label><span class="wfo-field-label"><?php esc_html_e('Detailed query data from this share of requests', 'workforce-one'); ?></span><select name="health_sample_rate"><?php foreach (\WorkforceOne\Health\Settings::RATES as $r): ?><option value="<?php echo (int) $r; ?>" <?php selected($health_rate, $r); ?>><?php echo esc_html(sprintf(/* translators: %d: percent */ __('%d%% of requests', 'workforce-one'), $r)); ?></option><?php endforeach; ?></select></label>
    <label><span class="wfo-field-label"><?php esc_html_e('Keep the daily history for', 'workforce-one'); ?></span><select name="health_retention_days"><?php foreach (\WorkforceOne\Health\Settings::RETENTION as $d): ?><option value="<?php echo (int) $d; ?>" <?php selected($health_retention, $d); ?>><?php echo esc_html(sprintf(/* translators: %d: days */ __('%d days', 'workforce-one'), $d)); ?></option><?php endforeach; ?></select></label>
</div></div>

<?php $mark('skeleton'); ?><div class="wfo-feature-section" id="ews-skeleton"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Skeleton loading', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('In the app, after a tap on the menu, a grey outline of the next screen (its cards, list or table) shows at once while that screen loads, instead of the old screen staying still. The Attendance cards show grey rows while their list loads. Nothing else changes. Off by default.', 'workforce-one'); ?></div></div>
    <?php $switch('skeleton_enabled', $on['skeleton']); ?>
</div></div>

<?php $mark('insights_pulse'); ?><div class="wfo-feature-section" id="ews-insights-pulse"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Attendance Insights: new look', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('A new look for Attendance Insights in the app: a ring for the day, when people arrived (every 30 minutes) and the week as a heat map. Every number opens the people behind it. Today updates with a Refresh button and when you come back to the app. The wp-admin page does not change. Off: the page looks as it does today.', 'workforce-one'); ?></div></div>
    <?php $switch('insights_pulse_enabled', $on['insights_pulse']); ?>
</div></div>

<?php $mark('dark_mode'); ?><div class="wfo-feature-section" id="ews-dark-mode"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Dark mode', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('The employee app can show dark colours. It follows the phone\'s setting, and each employee can choose Light, Dark or Same as phone in My Profile. The dark colours are set in Appearance. Off: the app looks as it does today.', 'workforce-one'); ?> <a href="<?php echo esc_url(admin_url('admin.php?page=ews31-appearance#wfo-dark')); ?>"><?php esc_html_e('Appearance', 'workforce-one'); ?></a></div></div>
    <?php $switch('dark_mode_enabled', $on['dark_mode']); ?>
</div></div>

<?php $mark('system_messages'); ?><div class="wfo-feature-section" id="ews-system-messages"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('System messages', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('Change the words of the texts the system shows (notifications, notices, errors, buttons), in Arabic and in English. Off: every text is the original; edited texts are kept for when it is turned on again. Who may edit them: the "Manage system messages" permission in Roles.', 'workforce-one'); ?><?php if ($on['system_messages']): ?> <a href="<?php echo esc_url($system_messages_url); ?>"><?php esc_html_e('System messages', 'workforce-one'); ?></a><?php endif; ?></div></div>
    <?php $switch('system_messages_enabled', $on['system_messages']); ?>
</div></div>

<?php $mark('substitutes'); ?><div class="wfo-feature-section" id="ews-substitutes"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('A substitute while a manager is away', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('While a manager is away, the requests that would wait for them wait for their substitute, marked "for" them, in every request type. A manager picks one when they ask for leave, or with "I\'ll be away" in My approvals (any start and end time); HR can set one for anyone.', 'workforce-one'); ?> <a href="<?php echo esc_url($substitutes_url); ?>"><?php esc_html_e('Substitutes', 'workforce-one'); ?></a></div></div>
    <?php $switch('substitutes_enabled', $on['substitutes']); ?>
</div>
<div class="wfo-feature-fields">
    <label><input type="checkbox" name="substitute_manager_decides" value="1" <?php checked(!empty($substitute['manager_decides'])); ?>> <?php esc_html_e('The manager can still decide while away', 'workforce-one'); ?></label>
    <label><span class="wfo-field-label"><?php esc_html_e('When the manager is back, what still waits', 'workforce-one'); ?></span><select name="substitute_on_return"><option value="back" <?php selected($substitute['on_return'], 'back'); ?>><?php esc_html_e('Goes back to the manager', 'workforce-one'); ?></option><option value="stay" <?php selected($substitute['on_return'], 'stay'); ?>><?php esc_html_e('Stays with the substitute until decided', 'workforce-one'); ?></option></select></label>
    <label><span class="wfo-field-label"><?php esc_html_e('Who can be a substitute', 'workforce-one'); ?></span><select name="substitute_who"><option value="any" <?php selected($substitute['who'], 'any'); ?>><?php esc_html_e('Any active employee', 'workforce-one'); ?></option><option value="managers" <?php selected($substitute['who'], 'managers'); ?>><?php esc_html_e('Managers only (someone reports to them)', 'workforce-one'); ?></option><option value="department" <?php selected($substitute['who'], 'department'); ?>><?php esc_html_e('Someone in the same department', 'workforce-one'); ?></option></select></label>
    <label><span class="wfo-field-label"><?php esc_html_e('Ask managers for one when they request leave', 'workforce-one'); ?></span><select name="substitute_ask"><option value="optional" <?php selected($substitute['ask_on_leave'], 'optional'); ?>><?php esc_html_e('Optional', 'workforce-one'); ?></option><option value="required" <?php selected($substitute['ask_on_leave'], 'required'); ?>><?php esc_html_e('Required', 'workforce-one'); ?></option><option value="no" <?php selected($substitute['ask_on_leave'], 'no'); ?>><?php esc_html_e('Do not ask (HR sets them)', 'workforce-one'); ?></option></select></label>
</div></div>

<?php $mark('signin_attempts'); ?><div class="wfo-feature-section" id="ews-signin-attempts"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title">Refused Sign In Attempts</div><div class="wfo-feature-desc">Each time the app refuses a Sign In or Sign Out (outside the work location, no face check, not a working day, too early, ...), the attempt is kept with the reason, the time, where the phone was, the device and the IP. A Sign In pressed with no network is sent by the phone later and shown apart; it never counts as attendance. Shown in <a href="<?php echo esc_url(admin_url('admin.php?page=ews31-time-report')); ?>">Sign In / Out</a>.</div></div>
    <?php $switch('evidence_attempts', (bool) $evidence['attempts']); ?>
</div>
<div class="wfo-feature-fields">
    <label><span class="wfo-field-label">Keep them for (days)</span><input type="number" name="evidence_attempt_days" min="7" max="365" value="<?php echo (int) $evidence['attempt_days']; ?>"></label>
    <label><span class="wfo-field-label">Tell the department's managers after this many refusals in a day (0 = never)</span><input type="number" name="evidence_alert" min="0" max="20" value="<?php echo (int) $evidence['alert']; ?>"></label>
</div></div>

<?php $mark('office_minimum'); ?><div class="wfo-feature-section" id="ews-office-minimum"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Office Minimum', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('A fixed number of people in the office every working day. Whoever sets the schedule sees a warning and the teams under their share; saving is never blocked.', 'workforce-one'); ?></div></div>
    <?php $switch('office_minimum_enabled', $on['office_minimum'], __('Enabled', 'workforce-one')); ?>
</div>
<?php if ($om_departments): /* by department (3.31.154): a tab per active department; each tab saves its own settings */ ?>
<nav class="wfo-omd-tabs" aria-label="<?php esc_attr_e('Departments', 'workforce-one'); ?>"><a href="<?php echo esc_url(admin_url('admin.php?page=ews31-features#ews-office-minimum')); ?>"<?php echo $om_dept ? '' : ' class="is-on" aria-current="page"'; ?>><?php esc_html_e('The whole company', 'workforce-one'); ?></a><?php foreach ($om_departments as $did => $dinfo): ?><a href="<?php echo esc_url(admin_url('admin.php?page=ews31-features&om_dept=' . (int) $did . '#ews-office-minimum')); ?>"<?php echo $om_dept === (int) $did ? ' class="is-on" aria-current="page"' : ''; ?>><?php echo esc_html($dinfo['name']); ?><small><?php echo $dinfo['own'] ? esc_html__('own settings', 'workforce-one') : esc_html__('as the company', 'workforce-one'); ?></small></a><?php endforeach; ?></nav>
<p class="description wfo-omd-note"><?php esc_html_e('Save before switching tabs: a tab shows its saved settings.', 'workforce-one'); ?></p>
<?php if ($om_dept): $dname = $om_departments[$om_dept]['name']; ?>
<input type="hidden" name="om_dept_present" value="1"><input type="hidden" name="om_dept" value="<?php echo (int) $om_dept; ?>">
<div class="wfo-omd-own"><label><input type="checkbox" name="om_dept_own" value="1" <?php checked($om_dept_own); ?>> <b><?php echo esc_html(sprintf(/* translators: %s: department */ __('%s has its own settings', 'workforce-one'), $dname)); ?></b></label>
<p class="description"><?php echo esc_html(sprintf(/* translators: %1$s: department */ __('Off = %1$s works with the company\'s settings. On = the settings below are for %1$s only: its people, its teams and its managers; its schedule managers see its numbers and get its reminder.', 'workforce-one'), $dname)); ?></p>
<p class="description"><?php esc_html_e('A minimum of 0 means no check for this department.', 'workforce-one'); ?></p>
<?php if (!$om_departments[$om_dept]['people']): ?><p class="description wfo-mom-warn"><?php esc_html_e('This department has no people counted yet.', 'workforce-one'); ?></p><?php endif; ?></div>
<?php endif; ?>
<?php endif; ?>
<div class="wfo-om-admin"><table class="form-table" role="presentation">
    <tr><th scope="row"><label for="ews-om-min"><?php esc_html_e('Minimum each day', 'workforce-one'); ?></label></th><td><input id="ews-om-min" type="number" min="<?php echo $om_dept ? 0 : 1; ?>" name="om_min" class="small-text" value="<?php echo (int) $office_minimum['min']; ?>"> <?php esc_html_e('people in the office', 'workforce-one'); ?>
        <p class="description"><?php esc_html_e('Working days only; company holidays and days off are not checked.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('A different day (optional)', 'workforce-one'); ?></th><td><div class="wfo-om-wds">
        <?php foreach ($working_days as $w): ?><label class="wfo-om-wd"><span><?php echo esc_html($weekday_names[$w] ?? (string) $w); ?></span><input type="number" min="0" name="om_days[<?php echo (int) $w; ?>]" class="small-text" placeholder="<?php echo (int) $office_minimum['min']; ?>" value="<?php echo isset($office_minimum['days'][$w]) ? (int) $office_minimum['days'][$w] : ''; ?>"></label><?php endforeach; ?>
        </div><p class="description"><?php esc_html_e('Empty = the minimum above. 0 = no minimum that day.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Who counts as in the office', 'workforce-one'); ?></th><td>
        <?php foreach ($om_statuses as $st): ?><label><input type="checkbox" name="om_statuses[]" value="<?php echo esc_attr($st); ?>" <?php checked(in_array($st, $office_minimum['statuses'], true)); ?>> <?php echo esc_html($st); ?></label><br><?php endforeach; ?>
        <p class="description"><?php esc_html_e('Leave, trips and training count only if ticked here.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Each team\'s share', 'workforce-one'); ?></th><td>
        <p><?php esc_html_e('Automatic, by team size. You can fix a number for a team.', 'workforce-one'); ?></p>
        <?php if (!$om_teams): ?><p class="description"><?php esc_html_e('No teams yet: the minimum is checked for the whole company.', 'workforce-one'); ?></p><?php else: ?>
        <table class="widefat striped wfo-om-share"><thead><tr><th><?php esc_html_e('Team', 'workforce-one'); ?></th><th><?php esc_html_e('People', 'workforce-one'); ?></th><th><?php esc_html_e('Automatic share', 'workforce-one'); ?></th><th><?php esc_html_e('Fixed number', 'workforce-one'); ?></th></tr></thead><tbody>
        <?php foreach ($om_teams as $tid => $t): ?><tr><td><?php echo esc_html($t['name']); ?></td><td><?php echo (int) $t['size']; ?></td><td><?php echo (int) $t['share']; ?></td>
            <td><?php if ($tid > 0): ?><input type="number" min="0" class="small-text" name="om_teams[<?php echo (int) $tid; ?>]" placeholder="<?php esc_attr_e('Auto', 'workforce-one'); ?>" value="<?php echo isset($office_minimum['teams'][$tid]) ? (int) $office_minimum['teams'][$tid] : ''; ?>"><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?>
        </tbody></table>
        <p class="description"><?php esc_html_e('People in no team share one line ("No team").', 'workforce-one'); ?></p><?php endif; ?></td></tr>
    <tr><th scope="row"><?php esc_html_e('Reminder', 'workforce-one'); ?></th><td><label><input type="checkbox" name="om_reminder" value="1" <?php checked((int) $office_minimum['reminder'], 1); ?>> <?php esc_html_e('Every week, send schedule managers the days below the minimum next week', 'workforce-one'); ?></label><br>
        <label><?php esc_html_e('Reminder day', 'workforce-one'); ?> <select name="om_reminder_day"><?php foreach ($weekday_names as $w => $n): ?><option value="<?php echo (int) $w; ?>" <?php selected((int) $office_minimum['reminder_day'], (int) $w); ?>><?php echo esc_html($n); ?></option><?php endforeach; ?></select></label>
        <input type="time" name="om_reminder_time" value="<?php echo esc_attr($office_minimum['reminder_time']); ?>"></td></tr>
</table>
<div class="wfo-mom-admin"><input type="hidden" name="om_mgr_present" value="1"><h3><?php esc_html_e('Managers in the office', 'workforce-one'); ?></h3>
<p class="description"><?php esc_html_e('A minimum number of team managers in the office every working day too. Works only while the Office minimum is on.', 'workforce-one'); ?></p>
<table class="form-table" role="presentation">
    <tr><th scope="row"><?php esc_html_e('Turn on', 'workforce-one'); ?></th><td><label><input type="checkbox" name="om_mgr" value="1" <?php checked((int) $office_minimum['mgr'], 1); ?>> <?php esc_html_e('A minimum for managers too', 'workforce-one'); ?></label></td></tr>
    <tr><th scope="row"><label for="ews-om-mgr-min"><?php esc_html_e('Managers each day', 'workforce-one'); ?></label></th><td><input id="ews-om-mgr-min" type="number" min="1" name="om_mgr_min" class="small-text" value="<?php echo (int) $office_minimum['mgr_min']; ?>"> <?php esc_html_e('managers in the office', 'workforce-one'); ?>
        <p class="description"><?php esc_html_e('Managers also count in the minimum above.', 'workforce-one'); ?></p>
        <?php if (!empty($office_minimum['mgr']) && (int) $office_minimum['mgr_min'] > count($om_managers)): ?><p class="description wfo-mom-warn"><?php echo esc_html(sprintf(/* translators: %d: number of team managers */ _n('Only %d team manager is counted: every working day will be below this number.', 'Only %d team managers are counted: every working day will be below this number.', count($om_managers), 'workforce-one'), count($om_managers))); ?></p><?php endif; ?></td></tr>
    <tr><th scope="row"><?php esc_html_e('A different day (optional)', 'workforce-one'); ?></th><td><div class="wfo-om-wds">
        <?php foreach ($working_days as $w): ?><label class="wfo-om-wd"><span><?php echo esc_html($weekday_names[$w] ?? (string) $w); ?></span><input type="number" min="0" name="om_mgr_days[<?php echo (int) $w; ?>]" class="small-text" placeholder="<?php echo (int) $office_minimum['mgr_min']; ?>" value="<?php echo isset($office_minimum['mgr_days'][$w]) ? (int) $office_minimum['mgr_days'][$w] : ''; ?>"></label><?php endforeach; ?>
        </div><p class="description"><?php esc_html_e('Empty = the managers\' minimum. 0 = no managers\' minimum that day.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Who the managers are', 'workforce-one'); ?></th><td>
        <?php if ($om_managers): ?><p><?php echo esc_html(sprintf(/* translators: 1: number of team managers, 2: their names */ __('The team managers (%1$d): %2$s', 'workforce-one'), count($om_managers), implode(is_rtl() ? '، ' : ', ', $om_managers))); ?></p>
        <?php else: ?><p><?php esc_html_e('No team has a manager yet: set them on the Teams page.', 'workforce-one'); ?></p><?php endif; ?>
        <p class="description"><?php esc_html_e('From the Teams page; a manager of two teams counts once, and people without attendance tracking are not counted. Uses the same "in the office" statuses and reminder as the minimum above.', 'workforce-one'); ?></p></td></tr>
</table></div></div></div>

<?php $mark('gemini'); ?><div class="wfo-feature-section" id="ews-gemini"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Google Gemini', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('Used by the schedule planner, weekly summary and report questions when Gemini is selected.', 'workforce-one'); ?></div></div>
</div>
<?php if (!$planner['can']): ?><p class="description"><?php esc_html_e('Only site administrators can change the Gemini key.', 'workforce-one'); ?></p><?php endif; ?>
<fieldset<?php echo $planner['can'] ? '' : ' disabled'; ?>><table class="form-table" role="presentation"><tr><th scope="row"><label for="ews-sp-key"><?php esc_html_e('Gemini API key', 'workforce-one'); ?></label></th><td>
    <input id="ews-sp-key" type="password" class="regular-text" name="sp_gemini_key" value="" placeholder="AIza… / AQ.…" autocomplete="off">
    <?php if ($planner['key'] === 'set'): ?><p><?php esc_html_e('A key is saved. Leave the box empty to keep it.', 'workforce-one'); ?> <label><input type="checkbox" name="sp_gemini_remove" value="1"> <?php esc_html_e('Remove the saved key', 'workforce-one'); ?></label></p>
    <?php elseif ($planner['key'] === 'nosodium'): ?><p style="color:#b32d2e"><?php esc_html_e('A key is saved, but this server can no longer read it (PHP sodium is missing).', 'workforce-one'); ?></p>
    <?php elseif ($planner['key'] === 'unreadable'): ?><p style="color:#b32d2e"><?php esc_html_e('The saved key can no longer be read (the site\'s security keys changed). Paste it again.', 'workforce-one'); ?></p><?php endif; ?>
    <?php if (!$planner['sodium']): ?><p style="color:#b32d2e"><?php esc_html_e('This server cannot store the key safely (PHP sodium is missing).', 'workforce-one'); ?></p><?php endif; ?>
    <p class="description"><?php esc_html_e('From Google AI Studio (Get API key). Stored encrypted and never shown again. The free tier has a daily limit for each model, shared by the features below.', 'workforce-one'); ?></p>
    <?php if ($planner['key'] === 'set'): ?><p class="description"><?php /* translators: %s: a Gemini model name */ echo esc_html(sprintf(__('Model: %s. When Google no longer offers it to this key, the best one it offers is picked.', 'workforce-one'), $planner['model'])); ?></p><?php endif; ?></td></tr></table>
</fieldset></div>

<?php $mark('office_days'); ?><div class="wfo-feature-section" id="ews-office-days"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Office days report', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('In the employee app, under Reports: who owes office days, since when, and why. A day missing from the week, or late past the grace, is made up by an extra day in the office. It runs only when someone presses Run, for any period; a result is kept only when someone saves it under a name, and nobody is told. Off by default.', 'workforce-one'); ?> <?php esc_html_e('Who may see it:', 'workforce-one'); ?> <a href="<?php echo esc_url($announcements['roles_url']); ?>"><?php esc_html_e('Roles & Permissions', 'workforce-one'); ?></a></div></div>
    <input type="hidden" name="office_days_present" value="1"><?php $switch('office_days_enabled', $office_days); ?>
</div></div>

<?php $mark('ai_reports'); ?><div class="wfo-feature-section" id="ews-ai-reports"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('AI on reports', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('Choose which provider interprets report questions and explains the figures calculated by the plugin.', 'workforce-one'); ?></div></div>
    <?php if (!$ai['can']): ?><span class="wfo-feature-status"><?php echo ($ai['reports'] || $ai['summary']) ? esc_html__('Enabled', 'workforce-one') : esc_html__('Disabled', 'workforce-one'); ?></span><?php endif; ?>
</div>
<?php if (!$ai['can']): ?><p class="description"><?php esc_html_e('Only site administrators can change AI on reports.', 'workforce-one'); ?></p><?php endif; ?>
<?php if ($ai['key'] !== 'set' && (($ai['reports'] && $ai['provider'] === 'gemini') || $ai['summary'])): ?><p class="description" style="color:#b32d2e"><?php esc_html_e('It needs a Gemini key that can be read: see the "Google Gemini" card.', 'workforce-one'); ?></p><?php endif; ?>
<fieldset<?php echo $ai['can'] ? '' : ' disabled'; ?>><?php if ($ai['can']): ?><input type="hidden" name="ai_reports_present" value="1"><?php endif; ?>
<p><label for="ews-report-provider"><?php esc_html_e('Report questions provider', 'workforce-one'); ?></label>
    <select id="ews-report-provider" name="ai_report_provider"><option value="gemini" <?php selected($ai['provider'], 'gemini'); ?>>Google Gemini</option><option value="groq" <?php selected($ai['provider'], 'groq'); ?>>Groq</option></select></p>
<p><label for="ews-groq-key"><?php esc_html_e('Groq API key', 'workforce-one'); ?></label>
    <input id="ews-groq-key" type="password" class="regular-text" name="ai_groq_key" value="" autocomplete="new-password" dir="ltr" placeholder="gsk_…">
    <a href="https://console.groq.com/keys" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Get a Groq API key', 'workforce-one'); ?></a></p>
<?php if ($ai['groq_saved']): ?><p><?php echo $ai['groq_ready'] ? esc_html__('A key is saved. Leave the box empty to keep it.', 'workforce-one') : esc_html__('The saved Groq key cannot be read. Enter it again.', 'workforce-one'); ?>
    <label><input type="checkbox" name="ai_groq_remove" value="1"> <?php esc_html_e('Remove the saved key', 'workforce-one'); ?></label></p><?php endif; ?>
<p><label><input type="checkbox" name="ai_reports_enabled" value="1" <?php checked($ai['reports']); ?>> <?php esc_html_e('Turn on questions about the reports (Report Center)', 'workforce-one'); ?></label></p>
<?php /* 3.31.175 (docs/tasks/ai-reports-2.md; mockup docs/mockups/ai-reports-2/features): what else the questions answer, each off by default */ ?>
<div style="margin-inline-start:26px;padding:4px 12px;border-inline-start:3px solid #ddd3ff;background:#faf9ff">
    <p><strong><?php esc_html_e('What else it can answer', 'workforce-one'); ?></strong></p>
    <p><label><input type="checkbox" name="ai_requests_enabled" value="1" <?php checked((bool) $ai['settings']['requests']); ?>> <?php esc_html_e('Requests', 'workforce-one'); ?></label></p>
    <p class="description"><?php esc_html_e('Counts and status of leave, early-leave, overtime, correction, swap, schedule-change and leave-cancellation requests; which are overdue and with whom.', 'workforce-one'); ?></p>
    <p><label><input type="checkbox" name="ai_schedule_enabled" value="1" <?php checked((bool) $ai['settings']['schedule']); ?>> <?php esc_html_e('Schedule', 'workforce-one'); ?></label></p>
    <p class="description"><?php esc_html_e('Who is in the office on a day, office days per person, the plan against attendance, and the changes after a week became final. The past, this week and next week only.', 'workforce-one'); ?></p>
</div>
<p><label><input type="checkbox" name="ai_summary_enabled" value="1" <?php checked($ai['summary']); ?>> <?php esc_html_e('Turn on last week in brief (Dashboard)', 'workforce-one'); ?></label></p>
<table class="form-table" role="presentation">
    <tr><th scope="row"><?php esc_html_e('Questions a day', 'workforce-one'); ?></th><td>
        <label><input type="number" class="small-text" name="ai_per_user_day" min="1" max="1000" value="<?php echo (int) $ai['settings']['per_user_day']; ?>"> <?php esc_html_e('a person', 'workforce-one'); ?></label>
        &nbsp; <label><input type="number" class="small-text" name="ai_site_day" min="1" max="100000" value="<?php echo (int) $ai['settings']['site_day']; ?>"> <?php esc_html_e('for the whole site', 'workforce-one'); ?></label>
        <p class="description"><?php esc_html_e('A report question normally uses two API calls to the selected provider.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><label for="ews-ai-hour"><?php esc_html_e('Summary time', 'workforce-one'); ?></label></th><td>
        <select id="ews-ai-hour" name="ai_summary_hour"><?php for ($h = 0; $h < 24; $h++): ?><option value="<?php echo (int) $h; ?>" <?php selected((int) $ai['settings']['summary_hour'], $h); ?>><?php echo esc_html(sprintf('%02d:00', $h)); ?></option><?php endfor; ?></select>
        <p class="description"><?php esc_html_e('On the first working day of the week, about the week before (site time). Departments of fewer than 3 people get no summary of their own; they count in the company\'s.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Permissions', 'workforce-one'); ?></th><td><p><?php esc_html_e('"Ask AI about reports": administrators and managers. "See the AI weekly summary": administrators. A manager asks about, and sees, their own department only, as in the Reports.', 'workforce-one'); ?> <a href="<?php echo esc_url($ai['roles_url']); ?>"><?php esc_html_e('Roles & Permissions', 'workforce-one'); ?></a></p></td></tr>
</table>
<div class="notice notice-warning inline"><p><strong><?php esc_html_e('Report questions are sent to the selected provider. Weekly summaries use Google Gemini.', 'workforce-one'); ?></strong></p><ul style="list-style:disc;padding-inline-start:20px">
    <li><?php esc_html_e('The question, and the last 5 questions and answers of the conversation.', 'workforce-one'); ?></li>
    <li><?php esc_html_e('The names of the departments and teams the person can see.', 'workforce-one'); ?></li>
    <li><?php esc_html_e('The names of the employees in the answer, with their numbers (attendance, late, absent, leave, and the time worked when asked).', 'workforce-one'); ?></li>
    <li><?php esc_html_e('What the numbers are set against: the attendance rates of the period before, of the lowest and highest department and of the lowest day (groups of 3 people or more, no names of people).', 'workforce-one'); ?></li>
    <li><?php esc_html_e('Requests (when on): their kind, counts and status; for overdue ones, since when, the working hours and the approver\'s name.', 'workforce-one'); ?></li>
    <li><?php esc_html_e('Schedule (when on): each day\'s plan (office, home, leave…), the plan against attendance as counts, and the changes to a final week with who made them.', 'workforce-one'); ?></li>
    <li><?php esc_html_e('The weekly summary: totals only, no names.', 'workforce-one'); ?></li>
</ul><p><?php esc_html_e('Never sent: email, phone, national ID, login, pay, leave reasons, Sign In places and times, request reasons and notes, amounts and overtime hours, leave types. On the free tier Google may use this data to improve its products.', 'workforce-one'); ?></p></div>
</fieldset></div>

<?php $lfv = $leave_files; /* leave attachments (3.31.174, docs/tasks/leave-attachments.md) */ ?>
<?php $mark('leave_limits'); ?><div class="wfo-feature-section" id="ews-leave-limits"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Leave limits and closed days', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('The most people who may be away on one day, for a department or the whole company, and days that are closed for leave. A full day stops the request, or only warns the approver, as you choose. Employees see that a day is full, never who is away; approvers see the names. Sick and other unplanned leave is never stopped. Off by default.', 'workforce-one'); ?><?php if ($leave_limits['url'] !== ''): ?> <a href="<?php echo esc_url($leave_limits['url']); ?>"><?php esc_html_e('Set the limits', 'workforce-one'); ?></a><?php endif; ?></div></div>
    <input type="hidden" name="leave_limits_present" value="1"><?php $switch('leave_limits_enabled', $leave_limits['on']); ?>
</div></div>

<?php $mark('leave_files'); ?><div class="wfo-feature-section" id="ews-leave-files"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Leave attachments', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('The employee uploads a photo or PDF (a medical report, say) with a leave request, and the approvers see it before they decide. Photo or PDF, up to 3 files, 10 MB each. Off by default.', 'workforce-one'); ?></div></div>
    <?php if ($lfv['can']) { ?><input type="hidden" name="leave_files_present" value="1"><?php $switch('leave_files_enabled', $lfv['on']); } else { ?><span class="wfo-feature-status"><?php echo $lfv['on'] ? esc_html__('Enabled', 'workforce-one') : esc_html__('Disabled', 'workforce-one'); ?></span><?php } ?>
</div>
<?php if (!$lfv['can']): ?><p class="description"><?php esc_html_e('Only site administrators can change leave attachments.', 'workforce-one'); ?></p><?php endif; ?>
<?php if ($lfv['exposed'] && !$lfv['on']): ?><div class="notice notice-error inline"><p><strong><?php esc_html_e('It cannot be turned on yet.', 'workforce-one'); ?></strong> <?php esc_html_e('Private files can be opened by a direct link on this server, and these are medical files. Fix it as the warning at the top of the page says (or set WFO_PRIVATE_DIR outside the website folder), then turn it on.', 'workforce-one'); ?></p></div><?php endif; ?>
<fieldset<?php echo $lfv['can'] ? '' : ' disabled'; ?>><table class="form-table" role="presentation">
    <tr><th scope="row"><label for="ews-lf-months"><?php esc_html_e('Delete files after', 'workforce-one'); ?></label></th><td>
        <select id="ews-lf-months" name="lf_months"><?php foreach ($lfv['choices'] as $m): ?><option value="<?php echo (int) $m; ?>" <?php selected((int) $lfv['months'], (int) $m); ?>><?php echo esc_html(sprintf(/* translators: %d: months */ _n('%d month', '%d months', (int) $m, 'workforce-one'), (int) $m)); ?></option><?php endforeach; ?></select>
        <p class="description"><?php esc_html_e('Counted from the leave\'s last day. The request itself stays, with a note that its file was deleted. Files of requests still waiting are never deleted. They are deleted on time even if you turn this off later.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Leave types', 'workforce-one'); ?></th><td><p><?php esc_html_e('No type takes files until you choose one on the Leaves page: no files, optional, or required.', 'workforce-one'); ?> <a href="<?php echo esc_url($lfv['leaves_url']); ?>"><?php esc_html_e('Leaves', 'workforce-one'); ?></a></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Who sees the files', 'workforce-one'); ?></th><td><p><?php esc_html_e('The employee who sent it, the approvers on its path (and their substitutes), site administrators, and whoever has "See leave attachments" (the EWS Administrator role by default). A leave decided without approval levels: administrators and "See leave attachments" only.', 'workforce-one'); ?> <a href="<?php echo esc_url($lfv['roles_url']); ?>"><?php esc_html_e('Roles & Permissions', 'workforce-one'); ?></a></p></td></tr>
</table></fieldset></div>

<?php $mark('announcements'); ?><div class="wfo-feature-section" id="ews-announcements"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Announcements', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('News from the company in the employee app: HR to anyone, a manager to the people under them. With a photo or a PDF, now or at a time you choose. An important one asks everyone to confirm they read it, waits on their Dashboard until they do, and also goes by WhatsApp when that is on. The writer sees who has read it. Off by default.', 'workforce-one'); ?> <?php esc_html_e('Who may write one:', 'workforce-one'); ?> <a href="<?php echo esc_url($announcements['roles_url']); ?>"><?php esc_html_e('Roles & Permissions', 'workforce-one'); ?></a></div></div>
    <input type="hidden" name="announcements_present" value="1"><?php $switch('announcements_enabled', $announcements['on']); ?>
</div>
<?php if ($announcements['on'] && $announcements['exposed']): ?><div class="notice notice-warning inline"><p><?php esc_html_e('Private files can be opened by a direct link on this server, the photos and PDFs of announcements too. Fix it as the warning at the top of the page says.', 'workforce-one'); ?></p></div><?php endif; ?>
</div>

<?php $mark('journey'); ?><div class="wfo-feature-section" id="ews-journey"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Employee journey', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('The first days of someone new, and the leaving of someone who goes: a list for each, written once, that says what, who and when. HR writes the first or the last day; HR, IT, payroll, the manager and the person each see their own steps, and are reminded on the day. Until HR says that someone who is leaving was told, only HR and their manager know. Nobody is archived by itself. Off by default.', 'workforce-one'); ?><?php if ($journey['on']): ?> <a href="<?php echo esc_url($journey['url']); ?>"><?php esc_html_e('The lists, and who HR, IT and payroll are', 'workforce-one'); ?></a><?php else: ?> <?php esc_html_e('Once on: open Journey in the app, write the lists, and say who HR, IT and payroll are.', 'workforce-one'); ?><?php endif; ?></div></div>
    <input type="hidden" name="journey_present" value="1"><?php $switch('journey_enabled', $journey['on']); ?>
</div></div>

<?php $mark('whatsapp'); ?><?php $wa = $whatsapp; include __DIR__ . '/features-whatsapp.php'; /* WhatsApp notifications (3.31.178) */ ?>

<?php $mark('schedule_planner'); ?><div class="wfo-feature-section" id="ews-schedule-planner"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Schedule planner', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('A "Plan the week" button on the Attendance page for administrators: fills the empty days with Office or WFH and shows a draft before saving. It runs on your own server: free, and no data leaves the site.', 'workforce-one'); ?></div></div>
    <?php if ($planner['can']) { ?><input type="hidden" name="schedule_planner_present" value="1"><?php $switch('schedule_planner_enabled', $planner['on']); } else { ?><span class="wfo-feature-status"><?php echo $planner['on'] ? esc_html__('Enabled', 'workforce-one') : esc_html__('Disabled', 'workforce-one'); ?></span><?php } ?>
</div>
<?php if (!$planner['can']): ?><p class="description"><?php esc_html_e('Only site administrators can change the schedule planner.', 'workforce-one'); ?></p><?php endif; ?>
<?php if (!$planner['types_ok']): ?><p class="description" style="color:#b32d2e"><?php esc_html_e('The planner needs an active Office and WFH schedule type.', 'workforce-one'); ?></p><?php endif; ?>
<fieldset<?php echo $planner['can'] ? '' : ' disabled'; ?>><table class="form-table" role="presentation">
    <tr><th scope="row"><label for="ews-sp-days"><?php esc_html_e('Office days a week (default)', 'workforce-one'); ?></label></th><td><input id="ews-sp-days" type="number" class="small-text" name="sp_office_days" min="0" max="7" value="<?php echo (int) $planner['settings']['office_days']; ?>"> <?php esc_html_e('days', 'workforce-one'); ?>
        <p class="description"><?php esc_html_e('Can be changed for any employee on their profile. Leave and holidays reduce it in their week.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Takes into account', 'workforce-one'); ?></th><td>
        <label><input type="checkbox" name="sp_prefs" value="1" <?php checked((int) $planner['settings']['prefs'], 1); ?>> <?php esc_html_e('Preferred days (employees choose them in the app)', 'workforce-one'); ?></label><br>
        <label><input type="checkbox" name="sp_rotation" value="1" <?php checked((int) $planner['settings']['rotation'], 1); ?>> <?php esc_html_e('Fair rotation: nobody gets the same days every week', 'workforce-one'); ?></label>
        <p class="description"><?php esc_html_e('The office minimum comes from its own settings. Leave, holidays, pending leave requests and final weeks are never changed.', 'workforce-one'); ?></p></td></tr>
</table>
<h3><?php esc_html_e('Gemini assistant (optional)', 'workforce-one'); ?></h3>
<p><?php esc_html_e('A box under the draft where you write a change in plain words and Gemini changes the draft. The built-in planner works without it. It uses the key in the "Google Gemini" card.', 'workforce-one'); ?></p>
<p><label><input type="checkbox" name="planner_gemini_enabled" value="1" <?php checked($planner['gemini']); ?>> <?php esc_html_e('Turn the Gemini assistant on', 'workforce-one'); ?></label></p>
<div class="notice notice-warning inline"><p><?php esc_html_e('Each use sends Google the employee names, departments, who is a manager, the planned week\'s days, office days, preferred days and the rules: never past weeks, attendance, contact details or pay. On the free tier Google may use this data to improve its products.', 'workforce-one'); ?></p></div>
</fieldset></div>

<?php $mark('week_lock'); ?><div class="wfo-feature-section" id="ews-week-lock"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Week lock', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('From a fixed time every week, next week\'s schedule is final and stays final: managers can no longer change it. Leave and swaps are still applied, and attendance is still fixed through corrections. Off by default.', 'workforce-one'); ?></div></div>
    <?php if ($week_lock_can) { $switch('week_lock_enabled', $on['week_lock'], __('Enabled', 'workforce-one')); } else { ?><span class="wfo-feature-status"><?php echo $on['week_lock'] ? esc_html__('Enabled', 'workforce-one') : esc_html__('Disabled', 'workforce-one'); ?></span><?php } ?>
</div>
<?php if (!$week_lock_can): ?><p class="description"><?php esc_html_e('Only people with "Edit a locked week" can change these settings.', 'workforce-one'); ?></p><?php endif; ?>
<fieldset<?php echo $week_lock_can ? '' : ' disabled'; ?>><div class="wfo-wl-admin"><table class="form-table" role="presentation">
    <tr><th scope="row"><label for="ews-wl-day"><?php esc_html_e('Cutoff', 'workforce-one'); ?></label></th><td>
        <select id="ews-wl-day" name="wl_cutoff_day"><?php foreach ($weekday_names as $w => $n): ?><option value="<?php echo (int) $w; ?>" <?php selected((int) $week_lock['cutoff_day'], (int) $w); ?>><?php echo esc_html($n); ?></option><?php endforeach; ?></select>
        <input type="time" name="wl_cutoff_time" value="<?php echo esc_attr($week_lock['cutoff_time']); ?>" aria-label="<?php esc_attr_e('Cutoff time', 'workforce-one'); ?>">
        <p class="description"><?php /* translators: %s: the site's time zone */ echo esc_html(sprintf(__('Every week at this time, next week\'s schedule becomes final. Site time: %s (WordPress Settings → General).', 'workforce-one'), $timezone)); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Next cutoff', 'workforce-one'); ?></th><td><p><?php /* translators: 1: date and time, 2: first day of the week */ echo esc_html(sprintf(__('%1$s, for the week of %2$s. Weeks before it are final.', 'workforce-one'), date_i18n(__('D j M, g:i A', 'workforce-one'), strtotime($week_lock_next['at'])), date_i18n('j M', strtotime($week_lock_next['week'])))); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Who can edit a final week', 'workforce-one'); ?></th><td><p><?php esc_html_e('By default: site administrators and the EWS Administrator role.', 'workforce-one'); ?></p>
        <p class="description"><?php esc_html_e('The "Edit a locked week" permission. Give it to other roles (such as HR) on', 'workforce-one'); ?> <a href="<?php echo esc_url($roles_url); ?>"><?php esc_html_e('Roles & Permissions', 'workforce-one'); ?></a>. <?php esc_html_e('Every change they make to a final week is in the Audit Log.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Requests', 'workforce-one'); ?></th><td><p><?php esc_html_e('Leave, leave cancellations and swaps are requested, approved and applied as usual, also on final days. Each change they make to a final week is in the Audit Log.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Employees', 'workforce-one'); ?></th><td><label><input type="checkbox" name="wl_notify" value="1" <?php checked((int) $week_lock['notify'], 1); ?>> <?php esc_html_e('Send everyone with a schedule that week a notification at the cutoff: "Next week\'s schedule is final"', 'workforce-one'); ?></label>
        <p class="description"><?php esc_html_e('Employees always see "Final" on the week in their schedule.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Banner text', 'workforce-one'); ?></th><td>
        <p class="description"><?php esc_html_e('What managers see above the Attendance page when the week is final. Leave it empty to keep the default text.', 'workforce-one'); ?></p>
        <div class="wfo-sc-texts">
            <label><?php esc_html_e('Title (Arabic)', 'workforce-one'); ?><input type="text" name="wl_banner_title_ar" dir="rtl" maxlength="120" class="regular-text" value="<?php echo esc_attr($week_lock['banner_title_ar']); ?>" placeholder="الأسبوع ده نهائي"></label>
            <label><?php esc_html_e('Text (Arabic)', 'workforce-one'); ?><textarea name="wl_banner_text_ar" dir="rtl" rows="2" maxlength="500" class="large-text" placeholder="مقفول من {since}. الإجازات والتبديلات الموافق عليها بتتطبق عادي. لتغيير يوم، كلّم الموارد البشرية."><?php echo esc_textarea($week_lock['banner_text_ar']); ?></textarea></label>
            <label><?php esc_html_e('Title (English)', 'workforce-one'); ?><input type="text" name="wl_banner_title_en" dir="ltr" maxlength="120" class="regular-text" value="<?php echo esc_attr($week_lock['banner_title_en']); ?>" placeholder="This week is final"></label>
            <label><?php esc_html_e('Text (English)', 'workforce-one'); ?><textarea name="wl_banner_text_en" dir="ltr" rows="2" maxlength="500" class="large-text" placeholder="Locked since {since}. Approved leave and swaps are still applied. To change a day, ask HR."><?php echo esc_textarea($week_lock['banner_text_en']); ?></textarea></label>
        </div>
        <p class="description"><?php esc_html_e('{since} is replaced by the time the week was locked. Each person sees the text in their own language. With change requests to HR on, the same text shows on the page where managers send their changes.', 'workforce-one'); ?></p></td></tr>
</table></div>
<div class="wfo-sc-block" id="ews-schedule-change"><input type="hidden" name="sc_present" value="1">
<h3><?php esc_html_e('Change requests to HR', 'workforce-one'); ?></h3>
<table class="form-table" role="presentation">
    <tr><th scope="row"><?php esc_html_e('Change requests to HR', 'workforce-one'); ?></th><td><label><input type="checkbox" name="sc_enabled" value="1" <?php checked($on['schedule_change']); ?>> <?php esc_html_e('A manager\'s change on a day of a final week becomes a request to HR, with a reason', 'workforce-one'); ?></label>
        <p class="description"><?php esc_html_e('Works only while the week lock and My approvals are on. Switching it off (or the week lock, or My approvals) closes the waiting requests automatically and tells the managers.', 'workforce-one'); ?></p>
        <?php if ($on['my_approvals']): ?><p class="wfo-sc-dep"><?php esc_html_e('My approvals is on: HR decides in the app and on the Requests page.', 'workforce-one'); ?></p><?php else: ?><p class="wfo-sc-warn"><?php esc_html_e('My approvals is off: switch it on first (HR decides there).', 'workforce-one'); ?></p><?php endif; ?></td></tr>
    <tr><th scope="row"><?php esc_html_e('Statuses that can be requested', 'workforce-one'); ?></th><td><div class="wfo-sc-opts">
        <?php foreach ($sc['statuses'] as $st): ?><label class="wfo-sc-opt"><input type="checkbox" name="sc_statuses[]" value="<?php echo esc_attr($st); ?>" <?php checked(!$sc['s']['statuses'] || in_array($st, $sc['s']['statuses'], true)); ?>> <?php echo esc_html($st); ?></label><?php endforeach; ?>
        <label class="wfo-sc-opt"><input type="checkbox" name="sc_allow_leave" value="1" <?php checked((int) $sc['s']['allow_leave'], 1); ?>> <?php esc_html_e('Leave types', 'workforce-one'); ?></label></div>
        <p class="description"><?php esc_html_e('Leave goes through a leave request, so the balance is counted.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><label for="ews-sc-reason"><?php esc_html_e('Reason', 'workforce-one'); ?></label></th><td><input id="ews-sc-reason" type="number" name="sc_reason_min" value="<?php echo (int) $sc['s']['reason_min']; ?>" min="1" max="200" class="small-text"> <?php esc_html_e('characters at least (a reason is always required)', 'workforce-one'); ?></td></tr>
    <tr><th scope="row"><label for="ews-sc-max"><?php esc_html_e('Most days in one request', 'workforce-one'); ?></label></th><td><input id="ews-sc-max" type="number" name="sc_max_days" value="<?php echo (int) $sc['s']['max_days']; ?>" min="1" max="200" class="small-text"></td></tr>
    <tr><th scope="row"><label for="ews-sc-past"><?php esc_html_e('Past days', 'workforce-one'); ?></label></th><td><input id="ews-sc-past" type="number" name="sc_past_days" value="<?php echo (int) $sc['s']['past_days']; ?>" min="0" max="90" class="small-text"> <?php esc_html_e('days back (0 = today and later only)', 'workforce-one'); ?>
        <p class="description"><?php esc_html_e('Never in a month already closed in Payroll.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('A day changed before the decision', 'workforce-one'); ?></th><td><label><input type="radio" name="sc_changed_day" value="skip" <?php checked($sc['s']['changed_day'], 'skip'); ?>> <?php esc_html_e('Skip that day and apply the others', 'workforce-one'); ?></label><br>
        <label><input type="radio" name="sc_changed_day" value="refuse" <?php checked($sc['s']['changed_day'], 'refuse'); ?>> <?php esc_html_e('Apply nothing (HR rejects it)', 'workforce-one'); ?></label></td></tr>
    <tr><th scope="row"><label for="ews-sc-expire"><?php esc_html_e('Expiry', 'workforce-one'); ?></label></th><td><input id="ews-sc-expire" type="number" name="sc_expire_days" value="<?php echo (int) $sc['s']['expire_days']; ?>" min="0" max="90" class="small-text"> <?php esc_html_e('days without a decision (0 = never)', 'workforce-one'); ?>
        <p class="description"><?php esc_html_e('It also closes when its month is closed in Payroll.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('CSV import', 'workforce-one'); ?></th><td><label><input type="checkbox" name="sc_import" value="1" <?php checked((int) $sc['s']['import'], 1); ?>> <?php esc_html_e('Rows in a final week are sent to HR as one request with one reason', 'workforce-one'); ?></label>
        <p class="description"><?php esc_html_e('Comes in the next release; until then CSV rows in a final week are refused as before.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('The employee', 'workforce-one'); ?></th><td><label><input type="checkbox" name="sc_notify_on_request" value="1" <?php checked((int) $sc['s']['notify_on_request'], 1); ?>> <?php esc_html_e('Also tell them when it is requested', 'workforce-one'); ?></label>
        <p class="description"><?php esc_html_e('They are always told when it is applied, like any schedule change.', 'workforce-one'); ?></p></td></tr>
    <tr><th scope="row"><?php esc_html_e('Who approves', 'workforce-one'); ?></th><td><p><?php esc_html_e('HR, one level, until you change it on', 'workforce-one'); ?> <a href="<?php echo esc_url($sc['workflow_url']); ?>"><?php esc_html_e('Approval Workflows → Schedule Change', 'workforce-one'); ?></a></p></td></tr>
</table>
<?php if ($sc['open'] > 0): ?><p class="wfo-sc-warn"><?php echo esc_html(sprintf(/* translators: %d: requests */ _n('If you switch this off now: %d waiting request will be closed automatically and its manager told.', 'If you switch this off now: %d waiting requests will be closed automatically and their managers told.', $sc['open'], 'workforce-one'), $sc['open'])); ?></p><?php endif; ?>
</div></fieldset></div>

<?php $mark('ramadan'); ?><div class="wfo-feature-section" id="ews-ramadan"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Ramadan working hours', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('In Ramadan each shift works its own Ramadan times. Lateness and early leave are measured from them; work after them is overtime when a request is approved. The pay minute value stays as the rest of the year.', 'workforce-one'); ?></div></div>
    <?php $switch('ramadan_enabled', !empty($ramadan['on']), __('Enabled', 'workforce-one')); ?>
</div>
<input type="hidden" name="ramadan_present" value="1">
<?php $rmp = $ramadan['period']; $rmf = static function ($d) { return date_i18n('D j M Y', strtotime($d . ' 12:00:00')); }; ?>
<div class="wfo-rm-period"><strong><?php echo esc_html(sprintf(/* translators: 1: Hijri year, 2: first day, 3: last day, 4: days */ __('Ramadan %1$d: %2$s – %3$s · %4$d days', 'workforce-one'), (int) $ramadan['year'], $rmf($rmp['first']), $rmf($rmp['last']), (int) $ramadan['length'])); ?></strong>
<span class="wfo-rm-tag<?php echo $ramadan['review'] ? ' is-warn' : ($ramadan['status'][0] === 'now' ? ' is-now' : ''); ?>"><?php
if ($ramadan['status'][0] === 'now') echo esc_html(sprintf(/* translators: 1: day, 2: days */ __('Day %1$d of %2$d', 'workforce-one'), (int) $ramadan['status'][1], (int) $ramadan['length']));
elseif ($ramadan['status'][0] === 'ahead' && $ramadan['review']) echo esc_html(sprintf(/* translators: %d: days */ _n('Starts in %d day: review the dates', 'Starts in %d days: review the dates', (int) $ramadan['status'][1], 'workforce-one'), (int) $ramadan['status'][1]));
elseif ($ramadan['status'][0] === 'ahead') echo esc_html(sprintf(/* translators: %d: days */ _n('Starts in %d day', 'Starts in %d days', (int) $ramadan['status'][1], 'workforce-one'), (int) $ramadan['status'][1]));
else esc_html_e('Ended', 'workforce-one');
?></span></div>
<?php if (empty($ramadan['on'])): ?>
<p class="description"><?php esc_html_e('Off: nothing changes. Once on, review the dates, choose who is excepted, and set each shift\'s Ramadan times in Schedule Configuration.', 'workforce-one'); ?></p>
<?php else: ?>
<div class="wfo-rm-grid">
    <?php if (!empty($ramadan['first_locked'])): ?><div><strong><?php esc_html_e('First day', 'workforce-one'); ?></strong><p><?php echo esc_html($rmf($rmp['first'])); ?> · <?php esc_html_e('started: it cannot change', 'workforce-one'); ?></p><input type="hidden" name="ramadan_first" value="<?php echo esc_attr($rmp['first']); ?>"></div>
    <?php else: ?><label><strong><?php esc_html_e('First day', 'workforce-one'); ?></strong><br><select name="ramadan_first"><?php foreach ($ramadan['first_choices'] as $d => $locked): ?><option value="<?php echo esc_attr($d); ?>" <?php selected($rmp['first'], $d); disabled($locked); ?>><?php echo esc_html($rmf($d)); ?></option><?php endforeach; ?></select><br><span class="description"><?php esc_html_e('A day either side of the calculation, if the sighting differs.', 'workforce-one'); ?></span></label><?php endif; ?>
    <label><strong><?php esc_html_e('Last day', 'workforce-one'); ?></strong><br><select name="ramadan_last"><?php foreach ($ramadan['last_choices'] as $d => $locked): ?><option value="<?php echo esc_attr($d); ?>" <?php selected($rmp['last'], $d); disabled($locked); ?>><?php echo esc_html($rmf($d)); ?></option><?php endforeach; ?></select><br><span class="description"><?php esc_html_e('Ramadan is 29 or 30 days; which one is known on the evening of the 29th.', 'workforce-one'); ?></span></label>
</div>
<input type="hidden" name="ramadan_except_present" value="1">
<p><label><strong><?php esc_html_e('Everyone has Ramadan hours, except:', 'workforce-one'); ?></strong><br>
<select name="ramadan_except[]" multiple size="6" class="wfo-rm-people"><?php foreach ($ramadan['people'] as $p): ?><option value="<?php echo (int) $p->id; ?>" <?php selected(in_array((int) $p->id, $ramadan['except'], true)); ?>><?php echo esc_html($p->name); ?></option><?php endforeach; ?></select></label></p>
<?php if ($ramadan['departments']): ?><p><label><?php esc_html_e('Also except a department\'s people:', 'workforce-one'); ?> <select name="ramadan_except_dept"><option value="0">—</option><?php foreach ($ramadan['departments'] as $did => $dname): ?><option value="<?php echo (int) $did; ?>"><?php echo esc_html($dname); ?></option><?php endforeach; ?></select></label> <span class="description"><?php esc_html_e('Added when you save.', 'workforce-one'); ?></span></p><?php endif; ?>
<p class="description"><?php esc_html_e('Changes count from today. People stay excepted next year until removed.', 'workforce-one'); ?></p>
<table class="widefat striped wfo-rm-shifts"><thead><tr><th><?php esc_html_e('Shift', 'workforce-one'); ?></th><th><?php esc_html_e('Normal', 'workforce-one'); ?></th><th><?php esc_html_e('In Ramadan', 'workforce-one'); ?></th></tr></thead><tbody>
<?php foreach ($ramadan['shifts'] as $s): ?><tr><td><?php echo esc_html($s['name']); ?></td><td dir="ltr"><?php echo esc_html($s['start'] . ' – ' . $s['end']); ?></td><td dir="ltr"><?php echo $s['ramadan'] ? '<strong>' . esc_html($s['ramadan']['start'] . ' – ' . $s['ramadan']['end']) . '</strong>' : '<span class="description">' . esc_html__('As normal (no Ramadan times)', 'workforce-one') . '</span>'; ?></td></tr><?php endforeach; ?>
</tbody></table>
<?php if (empty($ramadan['any_times'])): ?><div class="notice notice-warning inline"><p><?php esc_html_e('No shift has Ramadan times yet: until one does, nothing changes.', 'workforce-one'); ?></p></div><?php endif; ?>
<p class="description"><?php esc_html_e('Each shift\'s Ramadan times are set in', 'workforce-one'); ?> <a href="<?php echo esc_url($ramadan['config_url']); ?>"><?php esc_html_e('Schedule Configuration → Shifts', 'workforce-one'); ?></a>. <?php esc_html_e('Employees are told the day before, with their own times (and on WhatsApp when it is on), and again the day before normal hours come back.', 'workforce-one'); ?></p>
<?php endif; ?>
<style>#ews-ramadan .wfo-rm-period{display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px;margin:14px 0 6px;padding:12px 14px;border-radius:10px;background:#f6f7fb;border:1px solid #e3e5ee}#ews-ramadan .wfo-rm-tag{padding:3px 10px;border-radius:99px;font-size:12px;font-weight:600;background:#e9f0fb;color:#1d4f91}#ews-ramadan .wfo-rm-tag.is-now{background:#e6f4ea;color:#1e6b3a}#ews-ramadan .wfo-rm-tag.is-warn{background:#fcf0d9;color:#7a4b00}#ews-ramadan .wfo-rm-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 18px;margin:12px 0}#ews-ramadan select.wfo-rm-people{min-width:min(420px,100%)}@media (max-width:782px){#ews-ramadan .wfo-rm-grid{grid-template-columns:minmax(0,1fr)}}</style>
</div>

<?php $mark('daily_workers'); ?><div class="wfo-feature-section" id="ews-daily-workers"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title">Daily Workers</div><div class="wfo-feature-desc">Day labourers without an email or an account: foremen record each site's day from inside the site with a group photo, workers can sign in with their mobile and a PIN, payout sheets and labour cost per project. Never mixed with staff.<?php if ($opens('ews31-daily-workers')): ?> <a href="<?php echo esc_url(admin_url('admin.php?page=ews31-daily-workers&tab=settings')); ?>">Settings</a><?php endif; ?></div></div>
    <?php $switch('daily_workers_enabled', $on['daily_workers']); ?>
</div></div>

<?php $mark('presence'); ?><div class="wfo-feature-section">
    <div><div class="wfo-feature-title">Presence Layer</div><div class="wfo-feature-desc">Optional workplace presence tools. Dynamic QR Sign-In and manager-requested Presence Verification are independent from normal Sign In / Out.</div></div>
    <div class="wfo-feature-fields">
        <label><input type="checkbox" name="presence_qr_signin" value="1" <?php checked($on['presence_qr']); ?>> Dynamic QR Sign-In</label>
        <label><input type="checkbox" name="presence_verification" value="1" <?php checked($on['presence_verification']); ?>> Presence Verification</label>
        <label>Time to answer a request <input type="number" name="presence_request_minutes" min="1" max="60" step="1" value="<?php echo (int) $presence_minutes; ?>" style="width:80px"> minutes</label>
    </div>
    <p class="description">Create and manage workplace Kiosks from <strong>Presence Kiosks</strong>. Kiosks only display a rotating QR code and never contain employee credentials.</p>
</div>

<?php $mark('vacation'); ?><div class="wfo-feature-section"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title">Vacation Requests</div><div class="wfo-feature-desc">Employees can submit vacation requests and managers can approve them.</div></div>
    <span style="font-weight:700;color:#008a20">Enabled</span>
</div></div>

<?php $mark('breaks'); ?><div class="wfo-feature-section"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title">Break Management</div><div class="wfo-feature-desc">Informative break tracking with employee notifications and Manager escalation for extended breaks.</div>
        <div style="margin-top:12px;display:flex;gap:12px;flex-wrap:wrap;align-items:end">
            <label>Breaks per day<br><input type="number" min="1" max="20" name="breaks_per_day" value="<?php echo (int) $breaks['per_day']; ?>" style="width:90px"></label>
            <label>Break duration (minutes)<br><input type="number" min="1" max="480" name="break_duration" value="<?php echo (int) $breaks['duration']; ?>" style="width:120px"></label>
            <label>Manager alert after (minutes)<br><input type="number" min="2" max="1440" name="break_escalation" value="<?php echo (int) $breaks['escalation']; ?>" style="width:150px"></label>
        </div>
        <div class="wfo-feature-desc">The manager alert always comes after the break duration.</div>
    </div>
    <?php $switch('break_enabled', $on['breaks']); ?>
</div>
<div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Long-break alerts reach the company admin', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('The alert for a break longer than the limit also reaches the company admin, in the app and on the phone. On a site we host, it no longer reaches the support account. Off: exactly as today.', 'workforce-one'); ?></div></div>
    <input type="hidden" name="break_escalation_admin_present" value="1"><?php $switch('break_escalation_admin_enabled', $on['break_escalation_admin']); ?>
</div></div>

<?php $mark('early_leave'); ?><div class="wfo-feature-section">
    <div><div class="wfo-feature-title">Early Leave</div><div class="wfo-feature-desc">Manager-approved attendance exception with configurable monthly allowance.</div>
        <div style="margin-top:10px;display:flex;gap:12px;flex-wrap:wrap;align-items:end">
            <label>Max per request (minutes)<br><input type="number" min="1" max="480" name="early_leave_max" value="<?php echo (int) $early_leave['max']; ?>" style="width:120px"></label>
            <label>Monthly allowance (minutes)<br><input type="number" min="1" max="7440" name="early_leave_monthly" value="<?php echo (int) $early_leave['monthly']; ?>" style="width:140px"></label>
            <label><input type="checkbox" name="early_leave_office_only" value="1" <?php checked($on['early_leave_office_only']); ?>> Office workdays only</label>
            <label><input type="hidden" name="early_leave_self_shown" value="1"><input type="checkbox" name="early_leave_self" value="1" <?php checked($on['early_leave_self']); ?>> A manager may decide their own request</label>
        </div>
    </div>
</div>

<?php $mark('face'); ?><div class="wfo-feature-section"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title">Face Verification for Sign In</div><div class="wfo-feature-desc">Require local browser face verification before Sign In. Face data stays in the employee browser.</div></div>
    <?php $switch('face_signin_enabled', $on['face']); ?>
</div>
<div class="wfo-subpanel">
    <div class="wfo-subpanel-title">Face Algorithm Tuning</div><div class="wfo-subpanel-desc">Advanced tuning. Lower values generally make detection easier; higher values make it stricter.</div>
    <div class="wfo-feature-fields">
    <?php foreach ($face_fields as $key => [$label, $min, $max, $step]): ?>
        <label><span class="wfo-field-label"><?php echo esc_html($label); ?></span><input type="number" name="face_signin_settings[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($face[$key]); ?>" min="<?php echo esc_attr($min); ?>" max="<?php echo esc_attr($max); ?>" step="<?php echo esc_attr($step); ?>"></label>
    <?php endforeach; ?>
        <label><span class="wfo-field-label">Detector input size</span><select name="face_signin_settings[detector_input_size]" style="width:100%;min-height:40px">
        <?php foreach ($detector_sizes as $size): ?><option value="<?php echo (int) $size; ?>" <?php selected((int) $face['detector_input_size'], $size); ?>><?php echo (int) $size; ?></option><?php endforeach; ?>
        </select></label>
    </div>
</div>
<div class="wfo-subpanel" id="ews-face-photo">
    <div class="wfo-subpanel-title"><label><input type="checkbox" name="evidence_photo" value="1" <?php checked((bool) $evidence['photo']); ?>> Keep a photo with each Face Sign In / Out</label></div>
    <div class="wfo-subpanel-desc">A small photo from the same camera frame as the face check is kept with the Sign In or Sign Out (and with a refused face check), for HR to check a doubtful record. Employees see a line on the camera screen saying a photo is kept and for how long; check that your staff policy covers photos at work. Each time a photo is opened it is written to the Audit Log.</div>
    <div class="wfo-feature-fields">
        <label><span class="wfo-field-label">Keep photos for (days)</span><input type="number" name="evidence_photo_days" min="7" max="90" value="<?php echo (int) $evidence['photo_days']; ?>"></label>
        <label><span class="wfo-field-label">Who can see them</span><select name="evidence_photo_viewers" style="width:100%;min-height:40px"><option value="hr_manager" <?php selected($evidence['photo_viewers'], 'hr_manager'); ?>>HR and the employee's department manager</option><option value="hr" <?php selected($evidence['photo_viewers'], 'hr'); ?>>HR only</option></select></label>
    </div>
</div></div>

<?php $mark('offline_screen'); ?><div class="wfo-feature-section" id="ews-offline-screen"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title">Installed App: Offline Screen</div><div class="wfo-feature-desc">When the phone has no internet, or the server does not answer, the installed app shows this screen instead of the browser's blank page. It is kept on the phone, so it works even when the server is down; it holds no employee data (the employee's own schedule is read from their phone). It shows from the first time the app is opened after this is turned on. Every text below can be changed; an empty box uses the default. In the texts, <code>{time}</code> is the time of the Sign In / Out that did not reach the server, <code>{action}</code> is "Sign In" or "Sign Out", and <code>{updated}</code> is when the schedule was last refreshed. The "pressed with no connection" part needs <a href="#ews-signin-attempts">Refused Sign In Attempts</a> on.</div></div>
    <?php $switch('offline_enabled', (bool) $offline['enabled']); ?>
</div>
<div class="wfo-offline-grid" style="display:grid;grid-template-columns:minmax(0,1.4fr) minmax(280px,1fr);gap:18px;align-items:start;margin-top:12px">
<div class="wfo-offline-form" style="display:grid;gap:12px;min-width:0">
    <fieldset style="border:1px solid #dcdcde;border-radius:8px;padding:10px 14px 12px"><legend style="font-weight:600;padding:0 4px">When to show it</legend>
        <label>Server not answering <input type="number" name="offline_timeout" min="5" max="60" value="<?php echo (int) $offline['timeout']; ?>" style="width:70px"> seconds, then show "not responding"</label><br>
        <label><input type="checkbox" name="offline_schedule" value="1" <?php checked((bool) $offline['schedule']); ?> data-offline-live> Show the employee's schedule (today and the days after it, as last seen with the internet on; nothing else is kept on the phone)</label><br>
        <label><input type="checkbox" name="offline_keep_note" value="1" <?php checked((bool) $offline['keep_note']); ?> data-offline-live> Show the "keep the app open" note</label>
    </fieldset>
    <?php foreach ($offline_sections as $title => $keys): ?>
    <fieldset style="border:1px solid #dcdcde;border-radius:8px;padding:10px 14px 12px;display:grid;gap:8px"><legend style="font-weight:600;padding:0 4px"><?php echo esc_html($title); ?></legend>
        <?php foreach ($keys as $k): [$label, $default, $max, $multi] = $offline_texts[$k]; $id = 'ews-offline-' . $k; $val = $offline['saved'][$k] ?? ''; ?>
        <div style="display:grid;grid-template-columns:170px minmax(0,1fr);gap:4px 10px;align-items:start">
            <label for="<?php echo esc_attr($id); ?>" style="padding-top:5px"><?php echo esc_html($label); ?></label>
            <?php if ($multi): ?><textarea id="<?php echo esc_attr($id); ?>" name="offline_texts[<?php echo esc_attr($k); ?>]" rows="2" maxlength="<?php echo (int) $max; ?>" placeholder="<?php echo esc_attr($default); ?>" data-offline-text="<?php echo esc_attr($k); ?>" data-default="<?php echo esc_attr($default); ?>" style="width:100%"><?php echo esc_textarea($val); ?></textarea>
            <?php else: ?><input type="text" id="<?php echo esc_attr($id); ?>" name="offline_texts[<?php echo esc_attr($k); ?>]" maxlength="<?php echo (int) $max; ?>" placeholder="<?php echo esc_attr($default); ?>" value="<?php echo esc_attr($val); ?>" data-offline-text="<?php echo esc_attr($k); ?>" data-default="<?php echo esc_attr($default); ?>" style="width:100%"><?php endif; ?>
            <button type="button" class="button-link" data-offline-reset="<?php echo esc_attr($id); ?>" style="grid-column:2;justify-self:start;font-size:12px">Reset to default</button>
        </div>
        <?php endforeach; ?>
    </fieldset>
    <?php endforeach; ?>
    <p class="description">Phones get new texts the next time the app is opened with the internet on.</p>
</div>
<div style="position:sticky;top:40px">
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px" role="group" aria-label="Preview">
        <button type="button" class="button button-primary" data-offline-state="off">No internet</button>
        <button type="button" class="button" data-offline-state="press">Sign In pressed</button>
        <button type="button" class="button" data-offline-state="down">Server down</button>
    </div>
    <iframe id="ews-offline-preview" title="Offline screen preview" src="<?php echo esc_url(add_query_arg('preview', 'off', $offline_preview)); ?>" style="width:100%;max-width:380px;height:640px;border:10px solid #101225;border-radius:30px;background:#f2f3f8"></iframe>
    <p class="description">Preview with sample data. "Back online" is a short message shown in the app: <?php echo esc_html($offline['texts']['toast0']); ?></p>
</div>
</div>
<script>
(function(){
  var f=document.getElementById('ews-offline-preview');if(!f)return;
  var box=document.getElementById('ews-offline-screen');
  function send(){
    var t={};box.querySelectorAll('[data-offline-text]').forEach(function(el){t[el.getAttribute('data-offline-text')]=el.value.trim()||el.getAttribute('data-default');});
    var q=function(n){var i=box.querySelector('[name="'+n+'"]');return i&&i.checked?1:0;};
    try{f.contentWindow.postMessage({wfoOffline:1,t:t,keep:q('offline_keep_note'),schedule:q('offline_schedule')},location.origin);}catch(e){}
  }
  box.addEventListener('input',send);box.addEventListener('change',send);f.addEventListener('load',send);
  box.querySelectorAll('[data-offline-reset]').forEach(function(b){b.addEventListener('click',function(){var el=document.getElementById(b.getAttribute('data-offline-reset'));el.value='';send();});});
  box.querySelectorAll('[data-offline-text]').forEach(function(el){el.addEventListener('focus',function(){var fs=el.closest('fieldset'),i=Array.prototype.indexOf.call(box.querySelectorAll('.wfo-offline-form fieldset'),fs);var st=[null,'off','down','press'][i];if(st)go(st);});});
  function go(st){var u=new URL(f.src);if(u.searchParams.get('preview')===st)return;u.searchParams.set('preview',st);f.src=u.toString();box.querySelectorAll('[data-offline-state]').forEach(function(b){b.className=b.getAttribute('data-offline-state')===st?'button button-primary':'button';});}
  box.querySelectorAll('[data-offline-state]').forEach(function(b){b.addEventListener('click',function(){go(b.getAttribute('data-offline-state'));});});
})();
</script>
<style>@media (max-width:1100px){#ews-offline-screen .wfo-offline-grid{grid-template-columns:minmax(0,1fr)!important}}</style>
</div>

<?php $mark('offline_mode'); ?><div class="wfo-feature-section" id="ews-offline-mode"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title">Installed App: Offline Mode</div><div class="wfo-feature-desc">The app works offline: it opens the pages it saved (Dashboard, Sign In, Schedule, My requests, Leave, My Profile, Notifications; never pay or admin pages), and a Sign In / Out pressed offline is kept on the phone and sent when the internet is back. It is accepted automatically when its time is proven, the location is inside the place (Sign In), the face check passes, it arrives within the delay below, within 2 hours of the phone's last connection, and the employee is under the monthly number; otherwise it goes to the manager as an attendance correction marked "Offline", with the evidence. Every offline record is marked "Offline" in reports and the CSV. One phone per employee: a new phone replaces the old one. Needs the Offline Screen above and Attendance Corrections on. Kiosk and QR still need the internet.</div></div>
    <?php $om_can = current_user_can('manage_options'); if ($om_can) { $switch('offline_mode_enabled', (bool) $offline_mode['enabled']); } else { ?><span class="wfo-feature-status"><?php echo $offline_mode['enabled'] ? 'Enabled' : 'Disabled'; ?></span><?php } ?>
</div>
<?php if ($om_can) : ?><input type="hidden" name="offline_mode_present" value="1"><?php else : ?><p class="description">Only site administrators can change offline mode.</p><?php endif; ?>
<?php $offline_mode_view = isset($offline_mode_view) && is_array($offline_mode_view) ? $offline_mode_view : ['waiting' => 0, 'phones' => 0, 'stopped' => false]; ?>
<?php if (!empty($offline_mode_view['stopped'])) : ?><div class="notice notice-warning inline" style="margin:10px 0"><p><strong>Stopped:</strong> offline mode needs the Offline Screen and Attendance Corrections on. Turn them on, then turn this off and on again.</p></div><?php endif; ?>
<?php if (!empty($offline_mode['enabled'])) : ?><p class="description" data-wfo-om-off-note>Turning it off: <?php echo (int) $offline_mode_view['waiting']; ?> Sign Out(s) waiting for their Sign In are kept as Sign In attempts (not attendance); <?php echo (int) $offline_mode_view['phones']; ?> phone(s) are set up. Presses still on phones are kept as attempts when they arrive, and the pages saved on phones are removed. Nothing recorded is changed.</p><?php endif; ?>
<div class="wfo-feature-fields"<?php echo $om_can ? '' : ' inert'; ?>>
    <label><span class="wfo-field-label">Longest delay for automatic acceptance (hours)</span><input type="number" name="offline_mode_delay" min="1" max="72" value="<?php echo (int) $offline_mode['max_delay_hours']; ?>" style="width:90px"></label>
    <label><span class="wfo-field-label">Automatic acceptances per employee a month (0: never automatic)</span><input type="number" name="offline_mode_cap" min="0" max="31" value="<?php echo (int) $offline_mode['monthly_cap']; ?>" style="width:90px"></label>
</div>
<p class="description" style="background:#fff8e5;border-inline-start:4px solid #dba617;padding:8px 10px">A deliberately modified phone can choose the press time between its last connection and its arrival. These limits and the "Offline" mark in reports keep it visible to managers.</p>
</div>

<?php $mark('org_chart'); ?><div class="wfo-feature-section" id="ews-org-chart"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title">Organization Chart</div><div class="wfo-feature-desc">A chart of who reports to whom, built on each employee's Direct Supervisor (Employees page): nothing is entered twice. Administrators see it in wp-admin → People → <a href="<?php echo esc_url($org_url); ?>">Org chart</a>; employees and managers can see it in the app as "My team" when chosen below. While it is on, the Employees page also has a Job Title for each employee. A supervisor cannot be set under someone who reports to the employee, at any level.</div></div>
    <?php $switch('org_enabled', (bool) $org['enabled']); ?>
</div>
<div class="wfo-feature-fields">
    <label><span class="wfo-field-label">Who sees the chart</span><select name="org_audience" style="width:100%;min-height:40px">
        <option value="admins" <?php selected($org['audience'], 'admins'); ?>>Administrators only (wp-admin)</option>
        <option value="managers" <?php selected($org['audience'], 'managers'); ?>>Administrators and managers (managers see their part in the app)</option>
        <option value="everyone" <?php selected($org['audience'], 'everyone'); ?>>Everyone (in the app)</option>
    </select></label>
    <label><span class="wfo-field-label">An employee sees</span><select name="org_employee_view" style="width:100%;min-height:40px">
        <option value="line" <?php selected($org['employee_view'], 'line'); ?>>Their reporting line, teammates and the people under them</option>
        <option value="company" <?php selected($org['employee_view'], 'company'); ?>>The whole company</option>
    </select><span style="display:block;color:#646970;font-size:12px;margin-top:4px">Used when everyone sees the chart. Managers always see the people under them.</span></label>
    <label><span class="wfo-field-label">Flag a manager with more than</span><input type="number" name="org_wide_span" min="0" max="100" value="<?php echo (int) $org['wide_span']; ?>" style="width:90px"> direct reports<span style="display:block;color:#646970;font-size:12px;margin-top:4px">0 = never.</span></label>
    <label><span class="wfo-field-label">Job title</span><input type="checkbox" name="org_title_required" value="1" <?php checked((bool) $org['title_required']); ?>> Required when adding an employee</label>
</div>
<div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Employee accounts by invitation', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('When you add an employee you can make their account too: an email invitation to set their own password (the link works for 24 hours), a password you give them, an existing user, or none yet. The Employees list shows each account and can send the invitation again. Only for people who may create users (the company admin). Off: adding employees is exactly as today (link an existing user).', 'workforce-one'); ?></div></div>
    <input type="hidden" name="employee_accounts_present" value="1"><?php $switch('employee_accounts_enabled', $on['employee_accounts']); ?>
</div>
<div class="wfo-feature-head">
    <div><div class="wfo-feature-title"><?php esc_html_e('Add employees from a file', 'workforce-one'); ?></div><div class="wfo-feature-desc"><?php esc_html_e('The Employees page gets "Add employees from a file": download a template, fill one row per person, upload it, and see who will be added and which rows cannot be, before anything is saved. Within the plan\'s employee limit. Invitation emails go only when the person adding asks for them. Off: employees are added one by one.', 'workforce-one'); ?></div></div>
    <input type="hidden" name="employee_import_present" value="1"><?php $switch('employee_import_enabled', $on['employee_import']); ?>
</div>
</div>

<?php $mark('splash'); ?><div class="wfo-feature-section">
    <div class="wfo-feature-title">PWA Splash Screen</div>
    <div class="wfo-feature-desc">Customize the splash shown when Workforce One opens as a PWA. This affects the installed PWA only.</div>
    <div class="wfo-feature-fields" style="max-width:760px">
        <label><strong>Enable Splash</strong><br><input type="checkbox" name="pwa_splash[enabled]" value="1" <?php checked(!empty($splash['enabled'])); ?>> Enabled</label>
        <label><strong>Minimum duration (ms)</strong><br><input type="number" name="pwa_splash[duration_ms]" value="<?php echo esc_attr($splash['duration_ms']); ?>" min="0" max="3000" step="50"></label>
        <label><strong>App title</strong><br><input type="text" name="pwa_splash[title]" value="<?php echo esc_attr($splash['title']); ?>" maxlength="60"></label>
        <label><strong>Subtitle</strong><br><input type="text" name="pwa_splash[subtitle]" value="<?php echo esc_attr($splash['subtitle']); ?>" maxlength="100"></label>
        <label><strong>Background</strong><br><input type="text" name="pwa_splash[background]" value="<?php echo esc_attr($splash['background']); ?>" placeholder="#f7f7fb"></label>
        <label><strong>Accent / loader color</strong><br><input type="text" name="pwa_splash[accent]" value="<?php echo esc_attr($splash['accent']); ?>" placeholder="#6125c9"></label>
        <label style="grid-column:1/-1"><strong>Logo URL</strong><br><input type="url" name="pwa_splash[logo]" value="<?php echo esc_attr($splash['logo']); ?>" placeholder="https://..."><span style="display:block;color:#646970;font-size:12px;margin-top:4px">Leave empty to use the default app icon.</span></label>
    </div>
</div>

<?php $mark('recognition'); ?><div class="wfo-feature-section">
    <div class="wfo-feature-head"><div><div class="wfo-feature-title">Recognition &amp; Kudos</div><div class="wfo-feature-desc">Peer-to-peer appreciation. Recognition is not a performance score.</div></div><?php $switch('recognition_enabled', $on['recognition']); ?></div>
    <div class="wfo-feature-fields">
        <label><span class="wfo-field-label">Allow employees to give Kudos</span><input type="checkbox" name="recognition_allow_kudos" value="1" <?php checked($on['kudos']); ?>> Employees can send Kudos to colleagues.</label>
        <label><span class="wfo-field-label">Weekly sending limit</span><select name="recognition_weekly_limit_mode" style="width:100%;min-height:40px;border:1px solid #cfd3d8;border-radius:8px;padding:7px 11px;box-sizing:border-box"><option value="limited" <?php selected($recognition['mode'], 'limited'); ?>>Limited</option><option value="unlimited" <?php selected($recognition['mode'], 'unlimited'); ?>>Unlimited</option></select></label>
        <label><span class="wfo-field-label">Maximum Kudos per employee / week</span><input type="number" min="1" max="1000" name="recognition_weekly_limit" value="<?php echo (int) $recognition['limit']; ?>"><span style="display:block;color:#667085;font-size:12px;margin-top:4px">Calendar week: Monday through Sunday. Ignored when Unlimited is selected.</span></label>
    </div>
</div>

<?php $mark('branches'); ?><div class="wfo-feature-section" id="ews-branches">
    <div class="wfo-feature-title">Branches</div>
    <div class="wfo-feature-desc">How an employee's branch is decided when they sign in. A branch is a <a href="<?php echo esc_url($locations_url); ?>">Work Location</a> (<?php echo (int) $branch_count; ?> active); each employee's branches are set on Work Locations.</div>
    <div class="wfo-branch-modes" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-top:12px">
    <?php foreach (['single' => ['One branch', 'Each employee signs in at their main branch only.', 'One office, or people who never move.'], 'any' => ['Any of their branches', 'An employee can sign in at their main branch or any of their other branches. The branch they were at is recorded.', 'Sales, support, supervisors who move between branches.'], 'schedule' => ['By the schedule', 'Each Office day in the Attendance planner has a branch. The employee signs in at that day\'s branch; a day without one uses their main branch.', 'Shifts across branches: clinics, shops, security.']] as $mode => [$title, $desc, $fits]): ?>
        <label style="border:<?php echo $branch['mode'] === $mode ? '2px solid #2271b1;background:#f0f6fc' : '1px solid #dcdcde'; ?>;border-radius:10px;padding:12px 14px;display:flex;flex-direction:column;gap:6px;cursor:pointer">
            <span style="display:flex;gap:8px;align-items:center;font-weight:600"><input type="radio" name="branch_mode" value="<?php echo esc_attr($mode); ?>" <?php checked($branch['mode'], $mode); ?>> <?php echo esc_html($title); ?></span>
            <span style="font-size:13px;color:#50575e"><?php echo esc_html($desc); ?></span>
            <span style="font-size:12px;background:#f6f7f7;border-radius:6px;padding:6px 8px">Fits: <?php echo esc_html($fits); ?></span>
        </label>
    <?php endforeach; ?>
    </div>
    <div class="wfo-feature-fields" style="margin-top:12px">
        <label><input type="checkbox" name="branch_allow_others" value="1" <?php checked(!empty($branch['allow_others'])); ?>> <strong>Also allow their other branches</strong><span style="display:block;color:#646970;font-size:12px">With "By the schedule": if the employee is at one of their other branches instead, accept it and flag it for the manager.</span></label>
        <label><input type="checkbox" name="branch_kiosk_any" value="1" <?php checked(!empty($branch['kiosk_any'])); ?>> <strong>Kiosk QR at any allowed branch</strong><span style="display:block;color:#646970;font-size:12px">A branch's kiosk counts as the employee's place for everyone allowed there today, not only people whose main branch it is.</span></label>
        <label><input type="checkbox" name="branch_show_branch" value="1" <?php checked(!empty($branch['show_branch'])); ?>> <strong>Show today's branch to employees</strong><span style="display:block;color:#646970;font-size:12px">On Home and the Sign In page (when there is more than one branch).</span></label>
        <label><input type="checkbox" name="branch_manager_scope" value="1" <?php checked(!empty($branch['manager_scope'])); ?>> <strong>Managers see their department's branches only</strong><span style="display:block;color:#646970;font-size:12px">Limits the branches a manager can plan or give to the branches their people use.</span></label>
    </div>
</div>

<?php $mark('overtime'); ?><div class="wfo-feature-section"><div class="wfo-feature-head">
    <div><div class="wfo-feature-title">Overtime Requests</div><div class="wfo-feature-desc">Allow employees to request overtime and managers to review it.</div></div>
    <?php $switch('overtime_enabled', $on['overtime']); ?>
</div>
    <div class="wfo-feature-fields" style="margin-top:12px">
        <input type="hidden" name="overtime_opens_present" value="1">
        <label><input type="checkbox" name="overtime_opens_sign_in" value="1" <?php checked($on['overtime_opens']); ?>> <strong>Open Sign In at the start of approved overtime before the shift</strong><span style="display:block;color:#646970;font-size:12px">Approved 07:00–09:00 for a shift of 09:00: that day Sign In opens at 07:00, and the time counts as that overtime, in reports and in Payroll. Off: Sign In opens as the shift says (Schedule Configuration → Opens Before), and overtime earlier than that can only be worked when an administrator records the Sign In. Overtime that does not reach the shift does not open it.</span></label>
    </div>
</div>

<?php $mark('confirm'); ?><div class="wfo-feature-section">
    <div class="wfo-feature-title">Confirmation Dialogs</div>
    <div class="wfo-feature-desc">Control confirmation prompts for actions that can change or remove data. The global switch overrides all individual settings.</div>
    <p><label><input type="checkbox" name="confirm_global" value="1" <?php checked($on['confirm_global']); ?>> <strong>Enable Confirmation Dialogs</strong></label></p>
    <div class="wfo-confirm-grid">
    <?php foreach ($confirm_labels as $key => $label): ?>
        <label class="wfo-confirm-item"><input type="checkbox" name="confirm_actions[<?php echo esc_attr($key); ?>]" value="1" <?php checked(!empty($confirm[$key])); ?>> <?php echo esc_html($label); ?></label>
    <?php endforeach; ?>
    </div>
</div>

<?php $mark('privacy'); ?><?php echo $privacy_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped by privacy_settings_section(). ?>

<?php $mark(''); ?><div class="wfo-savebar"><span style="color:#667085;font-size:13px">Changes apply after saving this configuration.</span><button class="button button-primary">Save Feature Configuration</button></div>
</form>

</div>
</div>
