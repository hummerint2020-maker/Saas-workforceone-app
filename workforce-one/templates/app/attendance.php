<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: manager Attendance grid. Styles: assets/css/app-attendance.css (new look, 3.31.56);
 * script: assets/js/attendance-grid.js (the one status picker, search / team filter, "Set…" for a
 * whole day, week picker, Undo and the changed-cells-only submit).
 * One grid for every screen (3.31.68): a table above 700px, the same rows as cards below. Each day
 * is a coloured button, not a <select>; the page has a single picker (#wfo-attg-picker) that opens
 * next to the day on a computer and as a sheet from the bottom on a phone. With 300 employees this
 * took the page from 4.5 MB and 4,222 selects (built twice) to one grid.
 *
 * @var object[] $emps                  ordered by TeamOrder, annotated with _schedule_* fields
 * @var array<int,array{picture:string,initials:string}> $people
 * @var string[] $dates
 * @var string $today
 * @var int $current_emp_id
 * @var string $planner_html          the schedule planner's bar or draft (3.31.170; '' when off or not an administrator)
 * @var array<int,array<string,array{planned:string,actual:string,badge:array{class:string,label:string,detail:string}}>> $days
 * @var array<string,int> $summary      Present / Late / Absent / Leave day counts
 * @var array<string,array{recorded:int,absent:int}> $day_summary
 * @var string[] $team_options
 * @var array{rows:object[],paged:bool,page:int,pages:int,total:int,all:int,q:string,team:string} $list  Ui\ListPage (3.31.71); $emps is its page
 * @var array{names:array<int,string>,planned:array<int,array<string,int>>,mine:array<int,int[]>,main:array<int,int>,statuses:string[]}|null $branch
 *      "By the schedule" branches (3.31.72): branch names, the planned branch per employee and day, each
 *      employee's branches, their main branch, and the statuses that take a branch; null when off
 * @var int $branch_filter                     the branch the list is filtered by (0 = all), 3.31.72
 * @var array<int,string> $branch_filter_names   branches to filter by (empty: no filter shown)
 * @var array<string,string> $list_keep  query values the server search keeps (view, week)
 * @var int $rate
 * @var string[] $statuses              active schedule types
 * @var array{text:string,error:bool}|null $message
 * @var string $week
 * @var string $range
 * @var string $prev_url
 * @var string $next_url
 * @var string $preview_token
 * @var array<int,array<string,mixed>>|null $preview_rows
 * @var string $preview_cancel_url
 * @var string $sample_url
 * @var string $post_url
 * @var array{days:array<string,array<string,mixed>|null>,short:string[],statuses:string[],total:int,mgr?:array{ids:int[],teams:array<int,list<string>>,short:string[],any:string[]},scope?:array<string,mixed>,people?:int[]}|null $office_min  Office minimum (3.31.77); null when off; mgr: the managers (3.31.153), only with them on
 * @var string $office_min_html     its warning card and teams sheets (templates/app/office-minimum.php)
 * @var array{locked:bool,since:string,override:bool,soon:string}|null $week_lock  Week lock (3.31.121); null when off
 * @var callable $week_lock_when     "Thu 8 Oct, 5:00 PM"
 * @var array<string,mixed>|null $cards  the cards' lists (3.31.125, attendance_cards_view()); null when off
 * @var string[] $cards_shown  the cards to print, in order (3.31.152, AttendancePageCards::shown(); all five by default)
 * @var array{total:int,split:list<array{0:string,1:int}>,other:int,line:string}|null $leave_card  the Leave days card (3.31.152); null when Leave type is off
 * @var bool $compact  the compact layout (3.31.198, docs/tasks/attendance-compact.md); off: the page as before
 * @var bool $hide_days  the row of days ("Set…", "Branch…") is hidden (3.31.199); a phone keeps its counters there
 * @var array<int,array<string,int>> $held  the days held by an approved leave (Leave return, 3.31.161): locked; [] when off
 */
if (!defined('ABSPATH')) exit;
$om_counter = static function (string $d) use ($office_min): string {
    if (!$office_min) return '';
    $day = $office_min['days'][$d] ?? null;
    if (!$day) return '<span class="wfo-om-day is-off" data-om-day="' . esc_attr($d) . '">' . esc_html__('No minimum', 'workforce-one') . '</span>';
    $html = '<span class="wfo-om-day ' . ($day['short'] > 0 ? 'is-short' : 'is-ok') . '" data-om-day="' . esc_attr($d) . '" data-om-base="' . (int) $day['office'] . '" data-om-min="' . (int) $day['min'] . '" title="' . esc_attr__('In the office / minimum', 'workforce-one') . '">' . \WorkforceOne\Ui\Icons::svg('office', 13, 2.2) . '<b>' . (int) $day['office'] . '</b><span>/ ' . (int) $day['min'] . '</span></span>';
    // Manager office minimum (3.31.153): the managers' counter next to it, only with it on; a button that opens the day's
    // Managers sheet (3.31.155, templates/app/office-minimum-managers.php).
    if (!empty($day['mgr'])) $html .= '<button type="button" class="wfo-mom-day ' . ($day['mgr']['short'] > 0 ? 'is-short' : 'is-ok') . ' is-btn" data-wfo-sheet="wfo-mom-' . esc_attr($d) . '" data-mom-day="' . esc_attr($d) . '" data-mom-base="' . (int) $day['mgr']['office'] . '" data-mom-min="' . (int) $day['mgr']['min'] . '" title="' . esc_attr__('Which managers are in the office', 'workforce-one') . '" aria-haspopup="dialog" aria-label="' . esc_attr(sprintf(/* translators: 1: day, 2: managers in the office, 3: managers' minimum */ __('Managers in the office on %1$s: %2$d of %3$d', 'workforce-one'), date_i18n('l j F', strtotime($d)), (int) $day['mgr']['office'], (int) $day['mgr']['min'])) . '">' . \WorkforceOne\Ui\Icons::svg('people', 13, 2.2) . '<b>' . (int) $day['mgr']['office'] . '</b><span>/ ' . (int) $day['mgr']['min'] . '</span>' . \WorkforceOne\Ui\Icons::svg('chevron', 11, 2.4) . '</button>';
    return $html;
};
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup; the helpers below escape their output.
$badges = static function (object $e) use ($current_emp_id): string {
    $html = esc_html($e->name);
    if ($current_emp_id === (int) $e->id) $html .= '<span class="ews-me-badge">' . esc_html__('You', 'workforce-one') . '</span>';
    if (!empty($e->_schedule_team_manager)) $html .= '<span class="ews-manager-badge">' . esc_html__('Manager', 'workforce-one') . '</span>';
    return $html;
};
$row_attrs = static function (object $e): string {
    return 'data-employee-name="' . esc_attr(strtolower($e->name . ' ' . $e->domain_name)) . '" data-team="' . esc_attr(strtolower(implode('|', (array) ($e->_schedule_team_names ?? [])))) . '"';
};
$not_set = __('Not Set', 'workforce-one');
$plan_class = static function (string $planned): string {
    return 'ews-plan-' . sanitize_title($planned !== '' ? $planned : 'not-set');
};
$avatar = static function (object $e) use ($people): string {
    $p = $people[(int) $e->id] ?? ['picture' => '', 'initials' => '·'];
    if ($p['picture'] !== '') return '<span class="ews-att-avatar wfo-att-avatar"><img src="' . esc_url($p['picture']) . '" alt=""></span>';
    return '<span class="ews-att-avatar wfo-att-avatar tone-' . ((int) $e->id % 5) . '" aria-hidden="true">' . esc_html($p['initials']) . '</span>';
};
// The result under each cell: an icon and the word (GridRules::badge() puts a symbol before the word).
$result_icons = ['present' => 'check', 'late' => 'overtime', 'absent' => 'alert', 'leave' => 'leave', 'pending' => 'clock', 'muted' => 'calendar', 'trip' => 'briefcase'];
$result_words = ['Present' => __('Present', 'workforce-one'), 'Late' => __('Late', 'workforce-one'), 'Absent' => __('Absent', 'workforce-one'), 'Leave' => __('Leave', 'workforce-one'),
    'Awaiting sign in' => __('Awaiting sign in', 'workforce-one'), 'Not scheduled' => __('Not scheduled', 'workforce-one')];
$result = static function (array $badge, string $detail_sep) use ($result_icons, $result_words): string {
    // An approved leave's type (3.31.152) is the administrator's text, shown as entered and never looked up.
    if (isset($badge['type'])) $html = Icons::svg('leave', 13, 2.2) . '<span title="' . esc_attr($badge['type']) . '">' . esc_html($badge['type']) . '</span>';
    else {
        $word = trim((string) preg_replace('/^[^\p{L}\p{N}]+/u', '', $badge['label']));
        $html = Icons::svg($result_icons[$badge['class']] ?? 'calendar', 13, 2.2) . '<span>' . esc_html($result_words[$word] ?? $word) . '</span>';
    }
    if ($badge['detail'] !== '') $html .= $detail_sep === 'small' ? '<small>' . esc_html($badge['detail']) . '</small>' : ' · ' . esc_html($badge['detail']);
    return $html;
};
// The cards shown (3.31.152): the default (five, no Leave days) adds no class, so the page is as before.
$stats_cls = (in_array('leave', $cards_shown, true) ? ' has-leave' : '') . (count($cards_shown) !== 5 ? ' is-' . count($cards_shown) : '');
$leave_split = $leave_card ? (string) $leave_card['line'] : '';
$plan_dots = ['office' => __('Office', 'workforce-one'), 'wfh' => __('WFH', 'workforce-one'), 'leave' => __('Leave', 'workforce-one'), 'trip' => __('Business Trip', 'workforce-one')];
$compact = !empty($compact);
$hide_days = !empty($hide_days);
$wl_readonly = $week_lock && $week_lock['locked'] && !$week_lock['override'];
// Change requests to HR (3.31.169): a final week is changed as before, and the changes go to HR as one request.
$sc = $sc ?? null;
$sc_mode = $sc && $wl_readonly;
if ($sc_mode) $wl_readonly = false;
?>
<?php if ($message): ?><div class="ews-notice wfo-att-notice<?php echo $message['error'] ? ' ews-notice-error' : ''; ?>"><?php echo esc_html($message['text']); ?></div><?php endif; ?>
<div class="ews-attendance-page wfo-att<?php echo $wl_readonly ? ' wfo-wl-locked' : ''; ?><?php echo $sc_mode ? ' wfo-sc-mode' : ''; ?><?php echo $compact ? ' wfo-att-compact' : ''; ?>">
    <section class="wfo-att-top">
        <div class="wfo-att-intro">
            <span class="ews-dash-kicker wfo-att-kicker"><?php esc_html_e('MANAGER CONTROL CENTER', 'workforce-one'); ?></span>
            <p><?php esc_html_e('Manage your team schedule and see attendance results in one place.', 'workforce-one'); ?></p>
        </div>
        <div class="ews-att-week-nav wfo-weeknav">
            <a class="ews-week-arrow wfo-weeknav-prev" href="<?php echo esc_url($prev_url); ?>" aria-label="<?php esc_attr_e('Previous week', 'workforce-one'); ?>"><?php echo Icons::svg('chevron', 20, 2.2); ?></a>
            <form method="get" class="ews-att-week-form">
                <input type="hidden" name="ews_view" value="attendance">
                <label class="ews-att-week-range" title="<?php esc_attr_e('Choose a date', 'workforce-one'); ?>">
                    <?php echo Icons::svg('calendar', 18); ?>
                    <strong dir="ltr"><?php echo esc_html($range); ?></strong><?php if ($week_lock && $week_lock['locked']): ?><span class="wfo-wl-final is-small"><?php echo Icons::svg('lock', 12, 2.4); ?><?php esc_html_e('Final', 'workforce-one'); ?></span><?php endif; ?>
                    <input type="date" name="week" value="<?php echo esc_attr($dates[0]); ?>" data-ews-autosubmit aria-label="<?php esc_attr_e('Choose week', 'workforce-one'); ?>">
                </label>
            </form>
            <a class="ews-week-arrow wfo-weeknav-next" href="<?php echo esc_url($next_url); ?>" aria-label="<?php esc_attr_e('Next week', 'workforce-one'); ?>"><?php echo Icons::svg('chevron', 20, 2.2); ?></a>
        </div>
    </section>

<?php if (!$cards): /* each card on its own line, as before (3.31.152: the ones the administrator shows) */
    $plain = [
        'people' => '<div class="ews-att-stat people"><span>' . Icons::svg('people', 20) . '</span><div><b>' . (int) $list['total'] . '</b><small>' . esc_html__('Employees', 'workforce-one') . '</small></div></div>',
        'present' => '<div class="ews-att-stat present"><span>' . Icons::svg('check', 20, 2.4) . '</span><div><b>' . (int) $summary['Present'] . '</b><small>' . esc_html__('Present days', 'workforce-one') . '</small></div></div>',
        'late' => '<div class="ews-att-stat late"><span>' . Icons::svg('overtime', 20) . '</span><div><b>' . (int) $summary['Late'] . '</b><small>' . esc_html__('Late days', 'workforce-one') . '</small></div></div>',
        'absent' => '<div class="ews-att-stat absent"><span>' . Icons::svg('alert', 20) . '</span><div><b>' . (int) $summary['Absent'] . '</b><small>' . esc_html__('Absent days', 'workforce-one') . '</small></div></div>',
        'leave' => $leave_card ? '<div class="ews-att-stat leave"><span>' . Icons::svg('leave', 20) . '</span><div><b>' . (int) $leave_card['total'] . '</b><small>' . esc_html__('Leave days', 'workforce-one') . '</small>'
            . ($leave_split !== '' ? '<small class="wfo-lt-split">' . esc_html($leave_split) . '</small>' : '') . '</div></div>' : '',
        'rate' => '<div class="ews-att-stat rate"><span>' . Icons::svg('insights', 20) . '</span><div><b>' . (int) $rate . '%</b><small>' . esc_html__('Attendance rate', 'workforce-one') . '</small></div></div>',
    ];
    if ($cards_shown): ?>
    <div class="ews-att-summary wfo-att-stats<?php echo esc_attr($stats_cls); ?>">
<?php foreach ($cards_shown as $ck) echo '        ', $plain[$ck], "\n"; ?>
    </div>
<?php endif; ?>
<?php else: /* the cards open who and when (3.31.125, assets/js/attendance-cards.js) */
    $ac = [['people', 'people', 20, 2, (int) $list['total'], __('Employees', 'workforce-one')], ['present', 'check', 20, 2.4, (int) $summary['Present'], __('Present days', 'workforce-one')],
        ['late', 'overtime', 20, 2, (int) $summary['Late'], __('Late days', 'workforce-one')], ['absent', 'alert', 20, 2, (int) $summary['Absent'], __('Absent days', 'workforce-one')],
        ['rate', 'insights', 20, 2, (int) $rate, __('Attendance rate', 'workforce-one')]];
    // 3.31.152: Leave days (opens its list, owner answer 3) and only the cards the administrator shows, in their order.
    if ($leave_card) array_splice($ac, 4, 0, [['leave', 'leave', 20, 2, (int) $leave_card['total'], __('Leave days', 'workforce-one'), $leave_split]]);
    $ac = array_values(array_filter($ac, static function ($c) use ($cards_shown) { return in_array($c[0], $cards_shown, true); }));
    $ac_text = [
        'title' => ['people' => __('Employees', 'workforce-one'), 'present' => __('Present days', 'workforce-one'), 'late' => __('Late days', 'workforce-one'), 'absent' => __('Absent days', 'workforce-one'), 'rate' => __('Attendance rate', 'workforce-one')],
        'sub' => ['people' => __('Each person and their week', 'workforce-one'), 'present' => __('Who signed in on time, with sign-in and sign-out', 'workforce-one'),
            'late' => __('Who was late, which day, and when they signed in', 'workforce-one'), 'absent' => __('Who was absent, and where they were planned', 'workforce-one'),
            'rate' => __('Day by day, and the lowest people', 'workforce-one')],
        'note' => ['present' => __('On time. Late days have their own card.', 'workforce-one'), 'absent' => __('A working day with no sign-in, past the absent-after time.', 'workforce-one'),
            'rate' => __('Present + late out of the working days that need a sign-in. Leave and holidays are left out.', 'workforce-one'),
            'late' => __('Late counts from each person\'s shift start, after its grace period.', 'workforce-one')],
        /* translators: 1: shift start, 2: the time from which a sign-in is late */
        'late_note' => __('Start %1$s, late counts after %2$s (each person\'s own shift).', 'workforce-one'),
        'empty' => ['people' => __('Nobody in this list.', 'workforce-one'), 'present' => __('Nobody signed in on time this week.', 'workforce-one'), 'late' => __('No late days this week.', 'workforce-one'),
            'absent' => __('No absent days this week.', 'workforce-one'), 'rate' => __('No working days that need a sign-in this week.', 'workforce-one')],
        /* translators: %d: minutes */
        'late_min' => __('%d min late', 'workforce-one'), 'late' => __('Late', 'workforce-one'), 'no_out' => __('No sign-out', 'workforce-one'), 'next_day' => __('next day', 'workforce-one'),
        /* translators: %s: the planned schedule status, e.g. Office */
        'planned' => __('Planned: %s', 'workforce-one'),
        /* translators: 1: rows shown, 2: all rows */
        'shown' => __('Showing %1$d of %2$d', 'workforce-one'),
        'present' => __('Present', 'workforce-one'), 'late_word' => __('Late', 'workforce-one'), 'absent' => __('Absent', 'workforce-one'), 'leave' => __('Leave', 'workforce-one'), 'holiday' => __('Holiday', 'workforce-one'),
        'by_day' => __('Day by day', 'workforce-one'), 'lowest' => __('Lowest this week', 'workforce-one'), 'lowest_hint' => __('Up to 10 people below 100% show here.', 'workforce-one'),
        /* translators: 1: days attended, 2: working days that needed a sign-in */
        'of_days' => __('%1$d of %2$d days', 'workforce-one'),
        'loading' => __('Loading…', 'workforce-one'), 'error' => __('Could not load the list.', 'workforce-one'), 'retry' => __('Try again', 'workforce-one'),
        'expired' => __('This page has expired. Reload it.', 'workforce-one'), 'unavailable' => __('Not available.', 'workforce-one'),
    ];
    if ($leave_card) {   // 3.31.152, only with Leave type on: off, the page is as before
        $ac_text['title']['leave'] = __('Leave days', 'workforce-one');
        $ac_text['sub']['leave'] = __('Who was on leave, which day, and which type', 'workforce-one');
        $ac_text['note']['leave'] = __('Leave days with their type. Company holidays are left out; a day set to leave by hand shows "Leave".', 'workforce-one');
        $ac_text['empty']['leave'] = __('No leave days this week.', 'workforce-one');
    }
    if ($ac): ?>
    <div class="ews-att-summary wfo-att-stats<?php echo esc_attr($stats_cls); ?>">
        <?php foreach ($ac as $acard): [$k, $ic, $sz, $st, $n, $label] = $acard; ?><button type="button" class="ews-att-stat <?php echo esc_attr($k); ?> wfo-ac-card" data-wfo-sheet="wfo-ac-sheet" data-ews-card="<?php echo esc_attr($k); ?>" aria-haspopup="dialog" aria-controls="wfo-ac-sheet" aria-expanded="false"><span><?php echo Icons::svg($ic, $sz, $st); ?></span><span class="wfo-ac-txt"><b data-ac-card-n><?php echo (int) $n; ?><?php echo $k === 'rate' ? '%' : ''; ?></b><small><?php echo esc_html($label); ?></small><?php if (($acard[6] ?? '') !== ''): ?><small class="wfo-lt-split"><?php echo esc_html($acard[6]); ?></small><?php endif; ?></span><i class="wfo-ac-card-go" aria-hidden="true"><?php echo Icons::svg('chevron', 16, 2.2); ?></i></button>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
    <dialog class="wfo-sheet wfo-ac-sheet" id="wfo-ac-sheet" aria-labelledby="wfo-ac-title" data-url="<?php echo esc_url($cards['url']); ?>" data-nonce="<?php echo esc_attr($cards['nonce']); ?>"
        data-params="<?php echo esc_attr((string) wp_json_encode($cards['params'])); ?>" data-days="<?php echo esc_attr((string) wp_json_encode($cards['days'])); ?>"
        data-profile="<?php echo esc_url($cards['profile_url']); ?>" data-reports="<?php echo esc_attr((string) wp_json_encode(array_map('esc_url_raw', $cards['reports_by']))); ?>" data-text="<?php echo esc_attr((string) wp_json_encode($ac_text)); ?>">
        <div class="wfo-sheet-body">
            <div class="wfo-sheet-grip" aria-hidden="true"></div>
            <div class="wfo-sheet-head wfo-ac-head"><span class="wfo-ac-ico" data-ac-ico aria-hidden="true"></span><div><h2 id="wfo-ac-title"><span data-ac-title></span> <span class="wfo-ac-count" data-ac-count></span></h2><p data-ac-sub></p></div>
                <button type="button" class="wfo-sheet-x" data-wfo-sheet-close aria-label="<?php esc_attr_e('Close', 'workforce-one'); ?>"><?php echo Icons::svg('close', 20, 2); ?></button></div>
            <div class="wfo-ac-bar"><div class="wfo-ac-chips"><?php foreach ($cards['chips'] as $i => $chip): ?><span class="wfo-ac-chip"><?php echo $i === 0 ? Icons::svg('calendar', 14, 2.2) : ''; ?><?php echo esc_html($chip); ?></span><?php endforeach; ?></div>
                <div class="wfo-ac-seg" role="group" aria-label="<?php esc_attr_e('Order', 'workforce-one'); ?>" data-ac-seg><button type="button" aria-pressed="true" data-ac-order="day"><?php esc_html_e('By day', 'workforce-one'); ?></button><button type="button" aria-pressed="false" data-ac-order="employee"><?php esc_html_e('By employee', 'workforce-one'); ?></button></div></div>
            <p class="wfo-ac-note" data-ac-note hidden></p>
            <div class="wfo-ac-body" data-ac-body></div>
            <div class="wfo-ac-foot" data-ac-foot hidden><p data-ac-shown aria-live="polite" tabindex="-1"></p><div class="wfo-ac-foot-acts"><button type="button" class="wfo-ac-more" data-ac-more><?php esc_html_e('Show more', 'workforce-one'); ?></button>
                <?php if ($cards['reports_url'] !== ''): ?><a class="wfo-ac-report" data-ac-report href="<?php echo esc_url($cards['reports_url']); ?>"><?php echo Icons::svg('reports', 16, 2.2); ?><?php esc_html_e('Open in Reports', 'workforce-one'); ?></a><?php endif; ?></div>
                <?php if ($cards['reports_partial']): ?><p class="wfo-ac-hint" data-ac-partial><?php esc_html_e('The Reports open without the branch or search filter.', 'workforce-one'); ?></p><?php endif; ?></div>
            <?php foreach (['people' => 2, 'check' => 2.4, 'overtime' => 2, 'alert' => 2, 'insights' => 2, 'chevron' => 2.2, 'clock' => 2.2, 'leave' => 2.2, 'office' => 2.2, 'wfh' => 2.2, 'calendar' => 2.2] as $ti => $tw): ?><template data-ac-icon="<?php echo esc_attr($ti); ?>"><?php echo Icons::svg($ti, $ti === 'chevron' ? 16 : 14, $tw); ?></template><?php endforeach; ?>
        </div>
    </dialog>
<?php endif; ?>

    <?php if ($week_lock && ($week_lock['locked'] || $week_lock['soon'] !== '')): $wl_kind = $week_lock['soon'] !== '' ? 'soon' : ($week_lock['override'] ? 'override' : 'locked'); ?>
    <section class="wfo-wl-banner is-<?php echo esc_attr($wl_kind); ?><?php echo $sc_mode ? ' wfo-sc-banner' : ''; ?>" role="status">
        <span class="wfo-wl-ico"><?php echo Icons::svg($wl_kind === 'soon' ? 'overtime' : ($wl_kind === 'override' ? 'key' : 'lock'), 20, 2.2); ?></span>
        <div class="wfo-wl-text">
        <?php if ($wl_kind === 'soon'): ?>
            <h3><?php /* translators: %s: time of day */ echo esc_html(sprintf(__('This week becomes final today at %s', 'workforce-one'), date_i18n(get_option('time_format'), strtotime($week_lock['soon'])))); ?></h3>
            <p><?php esc_html_e('After that, only people with "Edit a locked week" can change it. Leave and swaps are still applied as usual.', 'workforce-one'); ?></p>
        <?php elseif ($wl_kind === 'override'): ?>
            <h3><?php esc_html_e('This week is final, and you can still edit it', 'workforce-one'); ?></h3>
            <p><?php /* translators: %s: date and time */ echo esc_html(sprintf(__('Locked since %s. Every change you make is recorded in the Audit Log under your name.', 'workforce-one'), $week_lock_when($week_lock['since']))); ?></p>
        <?php else: $wl_b = $week_lock['banner'] ?? ['title' => null, 'text' => null]; /* the administrator's text (3.31.169), else the default */ ?>
            <h3><?php echo esc_html($wl_b['title'] ?? ($sc_mode ? __('This week is final: changes go to HR as a request', 'workforce-one') : __('This week is final', 'workforce-one'))); ?></h3>
            <p><?php /* translators: %s: date and time */ echo esc_html($wl_b['text'] ?? sprintf($sc_mode ? __('Locked since %s. Change the days and write why; HR approves or rejects. Until then the schedule stays as it is. Leave and swaps are still applied as usual.', 'workforce-one') : __('Locked since %s. Approved leave and swaps are still applied. To change a day, ask HR.', 'workforce-one'), $week_lock_when($week_lock['since']))); ?></p>
        <?php endif; ?>
        </div>
        <?php if ($wl_kind !== 'soon'): ?><span class="wfo-wl-final<?php echo $wl_kind === 'override' ? ' is-override' : ''; ?>"><?php echo Icons::svg($wl_kind === 'override' ? 'key' : 'lock', 14, 2.2); ?><?php echo $wl_kind === 'override' ? esc_html__('Edit a locked week', 'workforce-one') : esc_html__('Final', 'workforce-one'); ?></span><?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="ews-att-controls wfo-att-card">
        <div class="ews-att-control-head">
            <div class="ews-att-control-title"><strong><?php esc_html_e('Schedule Controls', 'workforce-one'); ?></strong><?php if (!$hide_days): ?><span><?php echo $list['paged'] ? esc_html__('Set the planned schedule for everyone on this page on a specific day.', 'workforce-one') : esc_html__('Set the planned schedule for everyone on a specific day.', 'workforce-one'); ?></span><?php endif; ?></div>
            <?php if ($list['paged']): // a long list: search (Enter) and team filter run on the server ?>
            <form method="get" class="ews-att-tools" data-ews-server-list><?php foreach ($list_keep as $k => $v): ?><input type="hidden" name="<?php echo esc_attr($k); ?>" value="<?php echo esc_attr($v); ?>"><?php endforeach; ?>
            <?php else: ?>
            <div class="ews-att-tools">
            <?php endif; ?>
                <label class="ews-att-search"><?php echo Icons::svg('search', 17, 2); ?><input type="search" id="ews-att-search"<?php echo $list['paged'] ? ' name="q" value="' . esc_attr($list['q']) . '"' : ''; ?> placeholder="<?php esc_attr_e('Search employee...', 'workforce-one'); ?>" autocomplete="off" aria-label="<?php esc_attr_e('Search employee...', 'workforce-one'); ?>"></label>
                <label class="ews-att-filter"><span><?php esc_html_e('Team', 'workforce-one'); ?></span><select id="ews-att-team"<?php echo $list['paged'] ? ' name="team"' : ''; ?>>
                    <option value="all"><?php esc_html_e('All teams', 'workforce-one'); ?></option>
                    <?php foreach ($team_options as $team_name): ?><option value="<?php echo esc_attr($team_name); ?>"<?php selected(strtolower($list['team']), strtolower($team_name)); ?>><?php echo esc_html($team_name); ?></option><?php endforeach; ?>
                </select></label>
            <?php echo $list['paged'] ? '</form>' : '</div>'; ?>
            <?php if ($branch_filter_names): ?>
            <form method="get" class="ews-att-branch-filter"><?php foreach ($list_keep as $k => $v): if ($k === 'branch') continue; ?><input type="hidden" name="<?php echo esc_attr($k); ?>" value="<?php echo esc_attr($v); ?>"><?php endforeach; ?>
                <?php if ($list['team'] !== ''): ?><input type="hidden" name="team" value="<?php echo esc_attr($list['team']); ?>"><?php endif; ?>
                <label class="ews-att-filter"><span><?php esc_html_e('Branch', 'workforce-one'); ?></span><select name="branch" data-ews-autosubmit>
                    <option value="0"><?php esc_html_e('All branches', 'workforce-one'); ?></option>
                    <?php foreach ($branch_filter_names as $bid => $bname): ?><option value="<?php echo (int) $bid; ?>" <?php selected($branch_filter, (int) $bid); ?>><?php echo esc_html($bname); ?></option><?php endforeach; ?>
                </select></label>
            </form>
            <?php endif; ?>
        </div>
        <?php if (!empty($office_min['scope'])) include __DIR__ . '/office-minimum-scope.php'; /* by department (3.31.154) */ ?><?php if (!$hide_days || $office_min): ?><div class="ews-day-quick-actions<?php echo $hide_days ? ' is-counts' : ''; ?>">
            <?php foreach ($dates as $i => $d): ?>
                <div class="ews-day-quick <?php echo $d === $today ? 'is-today' : ''; ?>">
                    <label<?php if (!$hide_days): ?> for="wfo-fill-<?php echo (int) $i; ?>"<?php endif; ?>><?php echo esc_html(date_i18n('D', strtotime($d))); ?><small><?php echo esc_html(date_i18n('d M', strtotime($d))); ?></small></label>
<?php if (!$hide_days): ?>
                    <select id="wfo-fill-<?php echo (int) $i; ?>" data-ews-fill-day="<?php echo (int) $i; ?>"<?php echo $wl_readonly ? ' disabled' : ''; ?>>
                        <option value=""><?php esc_html_e('Set…', 'workforce-one'); ?></option>
                        <?php foreach ($statuses as $s): ?><option value="<?php echo esc_attr($s); ?>"><?php echo esc_html($s); ?></option><?php endforeach; ?>
                    </select>
<?php endif; ?>
                    <?php if (!$compact) echo $om_counter($d); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?>
                    <?php if ($branch && !$hide_days): ?><select class="wfo-attg-fill-branch" data-ews-fill-branch="<?php echo (int) $i; ?>"<?php echo $wl_readonly ? ' disabled' : ''; ?> aria-label="<?php echo esc_attr(sprintf(/* translators: %s: day */ __('Branch for everyone on %s', 'workforce-one'), date_i18n('D d M', strtotime($d)))); ?>">
                        <option value=""><?php esc_html_e('Branch…', 'workforce-one'); ?></option>
                        <option value="main"><?php esc_html_e('Their main branch', 'workforce-one'); ?></option>
                        <?php foreach ($branch['names'] as $bid => $bname): ?><option value="<?php echo (int) $bid; ?>"><?php echo esc_html($bname); ?></option><?php endforeach; ?>
                    </select><?php endif; ?><?php if ($compact) echo $om_counter($d); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?>
                </div>
            <?php endforeach; ?>
        </div><?php endif; echo "\n"; ?>
        <div class="ews-att-plan-legend"><?php foreach ($plan_dots as $k => $l): ?><span><i class="<?php echo esc_attr($k); ?>"></i> <?php echo esc_html($l); ?></span><?php endforeach; ?></div>
    </section>

    <?php echo $office_min_html; // phpcs:ignore WordPress.Security.EscapeOutput -- templates/app/office-minimum.php escapes ?>
<?php if ($planner_html !== ''): echo $planner_html; /* phpcs:ignore WordPress.Security.EscapeOutput -- templates/app/planner.php escapes (schedule planner, 3.31.170) */ endif; ?>

    <form method="post" action="<?php echo esc_url($post_url); ?>" id="ews-grid-form"<?php echo $sc_mode ? ' data-ews-sc data-sc-max="' . (int) $sc['max_days'] . '"' : ''; ?><?php if ($branch): ?> data-ews-branch-statuses="<?php echo esc_attr(wp_json_encode($branch['statuses'])); ?>"<?php endif; ?>>
        <input type="hidden" name="action" value="<?php echo $sc_mode ? 'ews_schedule_change_request' : 'ews31_att_grid_save'; ?>">
        <input type="hidden" name="week" value="<?php echo esc_attr($week); ?>">
        <input type="hidden" name="attendance_client" value="desktop">
        <input type="hidden" name="att_changes_json" id="ews-att-changes-json" value="">
        <?php wp_nonce_field($sc_mode ? 'ews_schedule_change_request' : 'ews31_att_grid_save'); ?>

        <div class="ews-att-table-wrap wfo-att-card" tabindex="0" role="region" aria-label="<?php esc_attr_e('Attendance', 'workforce-one'); ?>">
            <table class="ews-att-table wfo-attg" style="--days:<?php echo (int) count($dates); ?>"<?php if ($office_min): ?> data-om-statuses="<?php echo esc_attr(wp_json_encode($office_min['statuses'])); ?>" data-om-dates="<?php echo esc_attr(wp_json_encode(array_values($dates))); ?>"<?php if (!empty($office_min['mgr'])): ?> data-om-managers="<?php echo esc_attr(wp_json_encode($office_min['mgr']['ids'])); ?>"<?php endif; ?><?php if (isset($office_min['people'])): ?> data-om-people="<?php echo esc_attr(wp_json_encode($office_min['people'])); ?>"<?php endif; ?><?php endif; ?>>
                <thead><tr>
                    <th class="employee-col" scope="col"><?php esc_html_e('Employee', 'workforce-one'); ?></th>
                    <?php foreach ($dates as $d): ?>
                        <th class="<?php echo $d === $today ? 'is-today' : ''; ?>" scope="col">
                            <div class="ews-att-day-name"><?php echo esc_html(date_i18n('D', strtotime($d))); ?></div>
                            <small><?php echo esc_html(date_i18n('d M', strtotime($d))); ?></small>
                            <?php if ($d === $today): ?><em><?php esc_html_e('Today', 'workforce-one'); ?></em><?php endif; ?>
                            <?php echo $om_counter($d); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?>
                            <?php if (!$compact || $d <= $today): /* compact: a day that has not come has nothing to count */ ?><div class="ews-att-day-meta"><?php echo esc_html(sprintf(/* translators: 1: people with a record, 2: people absent */ __('%1$d recorded · %2$d absent', 'workforce-one'), (int) $day_summary[$d]['recorded'], (int) $day_summary[$d]['absent'])); ?></div><?php endif; echo "\n"; ?>
                        </th>
                    <?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($emps as $e): $eid = (int) $e->id; ?>
                    <tr class="ews-att-employee-row <?php echo esc_attr(trim(($current_emp_id === $eid ? 'current-user ' : '') . (!empty($e->_schedule_team_manager) ? 'team-manager' : ''))); ?>" <?php echo $row_attrs($e); ?>>
                        <td class="ews-att-employee"><?php echo $avatar($e); ?><div><strong><?php echo $badges($e); ?></strong><small><?php echo esc_html($e->domain_name); ?></small><?php if (!empty($e->_schedule_primary_team)): ?><span class="ews-att-team-label"><?php echo esc_html($e->_schedule_primary_team); ?></span><?php endif; ?></div></td>
                        <?php foreach ($dates as $i => $d): $day = $days[$eid][$d]; $planned = (string) $day['planned']; $is_held = isset($held[$eid][$d]); $sc_open = $sc_mode ? ($sc['open'][$eid][$d] ?? null) : null; $cell_ro = $wl_readonly || $is_held || $sc_open; ?>
                        <td class="ews-att-day <?php echo $d === $today ? 'is-today ' : ''; ?><?php echo esc_attr($plan_class($planned)); ?><?php echo $sc_open ? ' wfo-sc-pending' : ''; ?><?php echo isset($day['proposed']) ? ' wfo-sp-proposed" data-sp="' . esc_attr($day['proposed']) . '" data-sp-date="' . esc_attr($d) : ''; ?>"<?php echo $is_held ? ' data-held="1"' : ''; ?><?php echo $sc_open ? ' data-sc-open="1"' : ''; ?> data-employee="<?php echo $eid; ?>" data-day="<?php echo (int) $i; ?>" data-status="<?php echo esc_attr($day['actual']); ?>" data-planned="<?php echo esc_attr($planned); ?>"<?php if ($branch): $pb = (int) ($branch['planned'][$eid][$d] ?? 0); ?> data-branch="<?php echo $pb ? $pb : ''; ?>" data-branches="<?php echo esc_attr(implode(',', $branch['mine'][$eid] ?? [])); ?>" data-main-name="<?php echo esc_attr($branch['names'][$branch['main'][$eid] ?? 0] ?? ''); ?>"<?php endif; ?>>
                            <?php $cell_title = $e->name . ' · ' . date_i18n('D d M', strtotime($d)); ?><button type="button" class="wfo-attg-chip"<?php echo $cell_ro ? ' disabled aria-disabled="true"' : ' data-ews-cell aria-haspopup="dialog"'; ?><?php echo $is_held ? ' title="' . esc_attr__('Approved leave: HR records a return from leave', 'workforce-one') . '"' : ($sc_open ? ' title="' . esc_attr(sprintf(/* translators: 1: status asked, 2: manager */ __('Change requested: %1$s (by %2$s, waiting for HR)', 'workforce-one'), (string) $sc_open->new_status, $sc['names'][(int) $sc_open->requester_employee_id] ?? '')) . '"' : ''); ?> data-title="<?php echo esc_attr($cell_title); ?>"><span class="screen-reader-text"><?php echo esc_html($cell_title); ?></span><span class="wfo-attg-dname" aria-hidden="true"><?php echo esc_html(date_i18n('D', strtotime($d))); ?></span><b><?php echo esc_html($planned !== '' ? $planned : $not_set); ?></b><?php if ($sc_open): ?><span class="wfo-sc-badge"><?php esc_html_e('Requested', 'workforce-one'); ?></span><?php elseif ($cell_ro): ?><span class="wfo-wl-cell-lock" aria-hidden="true"><?php echo Icons::svg('lock', 12, 2.4); ?></span><?php endif; ?><?php if ($branch): $pb = (int) ($branch['planned'][$eid][$d] ?? 0); $takes = in_array($planned, $branch['statuses'], true); ?><small class="wfo-attg-branch<?php echo $pb ? '' : ' is-main'; ?>"<?php echo $takes ? '' : ' hidden'; ?>><?php echo esc_html($pb && isset($branch['names'][$pb]) ? $branch['names'][$pb] : ($branch['names'][$branch['main'][$eid] ?? 0] ?? '')); ?></small><?php endif; ?></button>
                            <?php /* compact: a day that has not come shows its plan only; leave, holidays and trips keep their word */
                            if (!$compact || $d <= $today || !($day['badge']['class'] === 'pending' || (isset($day['proposed']) && $day['badge']['class'] === 'muted'))): ?><div class="ews-att-result <?php echo esc_attr($day['badge']['class']); ?>"><?php echo $result($day['badge'], 'small'); ?></div><?php endif; echo "\n"; ?>
                        </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($list['paged'] && !$emps): ?><p class="ews-att-noresult"><?php esc_html_e('No employee matches this search.', 'workforce-one'); ?></p><?php endif; ?>
        <?php include __DIR__ . '/list-pager.php'; ?>

        <?php /* the one picker for every day of every employee (attendance-grid.js moves it next to the day) */ ?>
        <div class="wfo-attg-scrim" hidden></div>
        <div class="wfo-attg-picker" id="wfo-attg-picker" role="dialog" aria-labelledby="wfo-attg-picker-title" hidden>
            <div class="wfo-attg-picker-head"><strong id="wfo-attg-picker-title"></strong><button type="button" class="wfo-attg-picker-close" aria-label="<?php esc_attr_e('Close', 'workforce-one'); ?>"><?php echo Icons::svg('close', 16, 2.2); ?></button></div>
            <div class="wfo-attg-picker-list" role="listbox" aria-labelledby="wfo-attg-picker-title">
                <button type="button" role="option" data-value="" class="ews-plan-not-set"><i></i><?php echo esc_html($not_set); ?></button>
                <?php foreach ($statuses as $st): ?><button type="button" role="option" data-value="<?php echo esc_attr($st); ?>" class="<?php echo esc_attr($plan_class($st)); ?>"><i></i><?php echo esc_html($st); ?></button><?php endforeach; ?>
            </div>
            <?php if ($branch): ?><div class="wfo-attg-branches" data-ews-branches hidden>
                <span class="wfo-attg-branches-title"><?php esc_html_e('Branch for this day', 'workforce-one'); ?></span>
                <div class="wfo-attg-branch-list">
                    <button type="button" data-branch="" class="wfo-attg-branch-btn"><?php esc_html_e('Main branch', 'workforce-one'); ?></button>
                    <?php foreach ($branch['names'] as $bid => $bname): ?><button type="button" data-branch="<?php echo (int) $bid; ?>" class="wfo-attg-branch-btn"><?php echo esc_html($bname); ?></button><?php endforeach; ?>
                </div>
            </div><?php endif; ?>
        </div>

        <?php if ($wl_readonly): ?>
        <div class="ews-att-savebar wfo-wl-savebar"><?php echo Icons::svg('lock', 16, 2.2); ?><span><?php esc_html_e('The week is final: there is nothing to save.', 'workforce-one'); ?></span></div>
        <?php elseif ($sc_mode): ?>
        <div class="ews-att-savebar wfo-sc-savebar">
            <span class="wfo-attg-count" aria-live="polite" data-none="<?php esc_attr_e('No changes yet. Tap a day to change it; HR decides.', 'workforce-one'); ?>" data-one="<?php esc_attr_e('1 change to send to HR', 'workforce-one'); ?>" data-many="<?php /* translators: %d: number of changed days (2 or more) */ esc_attr_e('%d changes to send to HR', 'workforce-one'); ?>" data-leave="<?php esc_attr_e('You have changes that are not sent yet.', 'workforce-one'); ?>"><?php esc_html_e('No changes yet. Tap a day to change it; HR decides.', 'workforce-one'); ?></span>
            <button type="button" class="ews-btn wfo-attg-undo" hidden><?php echo Icons::svg('close', 15, 2.2); ?><?php esc_html_e('Undo', 'workforce-one'); ?></button>
            <button type="button" class="ews-btn ews-save-all" data-sc-send-open aria-haspopup="dialog"><?php echo Icons::svg('arrow', 17, 2.4); ?><?php esc_html_e('Send to HR…', 'workforce-one'); ?></button>
        </div>
        <?php include __DIR__ . '/schedule-change-sheet.php'; ?>
        <?php else: ?>
        <div class="ews-att-savebar">
            <span class="wfo-attg-count" aria-live="polite" data-none="<?php esc_attr_e('No changes yet. Tap a day to change it.', 'workforce-one'); ?>" data-one="<?php esc_attr_e('1 change not saved yet', 'workforce-one'); ?>" data-many="<?php /* translators: %d: number of changed days (2 or more) */ esc_attr_e('%d changes not saved yet', 'workforce-one'); ?>" data-leave="<?php esc_attr_e('You have changes that are not saved yet.', 'workforce-one'); ?>"><?php esc_html_e('No changes yet. Tap a day to change it.', 'workforce-one'); ?></span>
            <button type="button" class="ews-btn wfo-attg-undo" hidden><?php echo Icons::svg('close', 15, 2.2); ?><?php esc_html_e('Undo', 'workforce-one'); ?></button>
            <button type="submit" name="attendance_save" value="1" class="ews-btn ews-save-all"><?php echo Icons::svg('check', 17, 2.4); ?><?php esc_html_e('Save Schedule & Attendance', 'workforce-one'); ?></button>
        </div>
        <?php endif; ?>
    </form>

    <?php if ($preview_token !== '' && $preview_rows === null): ?>
    <div class="ews-notice ews-notice-error wfo-att-notice"><?php esc_html_e('The CSV preview has expired. Please upload the file again.', 'workforce-one'); ?></div>
    <?php elseif ($preview_rows !== null):
        $preview_valid = count(array_filter($preview_rows, static function ($r) { return !empty($r['valid']); }));
        $preview_invalid = count($preview_rows) - $preview_valid; ?>
    <section class="ews-csv-preview wfo-att-card">
        <h3><?php esc_html_e('CSV Preview', 'workforce-one'); ?></h3>
        <p><strong><?php echo (int) $preview_valid; ?></strong> row(s) ready to import<?php if ($preview_invalid): ?>, <strong class="wfo-att-bad"><?php echo (int) $preview_invalid; ?></strong> row(s) will be skipped<?php endif; ?>. <?php esc_html_e('Existing entries for the same employee and date will be replaced.', 'workforce-one'); ?></p>
        <div class="wfo-att-preview-scroll">
        <table class="ews-table ews-preview"><thead><tr><th><?php esc_html_e('Line', 'workforce-one'); ?></th><th><?php esc_html_e('Employee', 'workforce-one'); ?></th><th><?php esc_html_e('Date', 'workforce-one'); ?></th><th><?php esc_html_e('Status', 'workforce-one'); ?></th><th><?php esc_html_e('Note', 'workforce-one'); ?></th><th><?php esc_html_e('Result', 'workforce-one'); ?></th></tr></thead><tbody>
        <?php foreach ($preview_rows as $r): ?>
            <tr class="<?php echo empty($r['valid']) ? 'ews-invalid' : 'ews-valid'; ?>">
                <td><?php echo (int) $r['line']; ?></td>
                <td><?php echo esc_html($r['employee'] ?: $r['domain']); ?></td>
                <td><?php echo esc_html($r['normalized_date'] ?: $r['date']); ?></td>
                <td><?php echo esc_html($r['status']); ?></td>
                <td><?php echo esc_html($r['note']); ?></td>
                <td><?php if (empty($r['valid'])): ?><span class="ews-error wfo-att-bad"><?php echo Icons::svg('alert', 14, 2.2); ?><?php echo esc_html($r['error']); ?></span><?php else: ?><span class="wfo-att-ok"><?php echo Icons::svg('check', 14, 2.4); ?>OK</span><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table>
        </div>
        <div class="wfo-att-preview-actions">
            <?php if ($preview_valid): ?>
            <form method="post" action="<?php echo esc_url($post_url); ?>">
                <input type="hidden" name="action" value="ews31_att_import"><?php wp_nonce_field('ews31_att_import'); ?>
                <input type="hidden" name="token" value="<?php echo esc_attr($preview_token); ?>">
                <button class="ews-btn wfo-att-btn"><?php echo Icons::svg('check', 16, 2.4); ?><?php echo esc_html(sprintf(/* translators: %d: number of rows */ __('Import %d row(s)', 'workforce-one'), $preview_valid)); ?></button>
            </form>
            <?php endif; ?>
            <a class="ews-btn secondary wfo-att-btn is-ghost" href="<?php echo esc_url($preview_cancel_url); ?>"><?php esc_html_e('Cancel', 'workforce-one'); ?></a>
        </div>
    </section>
    <?php endif; ?>

    <details class="ews-csv-details wfo-att-card">
        <summary><span class="wfo-att-csv-icon"><?php echo Icons::svg('reports', 20); ?></span><span class="wfo-att-csv-title"><strong><?php esc_html_e('Advanced: Bulk CSV Import', 'workforce-one'); ?></strong><span><?php esc_html_e('Use this when you have many rows from Excel.', 'workforce-one'); ?></span></span><span class="wfo-att-chev" aria-hidden="true"><?php echo Icons::svg('chevron', 18, 2.2); ?></span></summary>
        <div class="ews-csv-inside">
            <p><?php esc_html_e('Download the sample, fill it in Excel, upload it, review validation, then import.', 'workforce-one'); ?></p>
            <?php if ($week_lock): ?><p class="wfo-wl-csv"><?php echo Icons::svg('lock', 14, 2.2); ?><?php esc_html_e('Rows in a final week show as errors in the preview and are not saved.', 'workforce-one'); ?></p><?php endif; ?>
            <div class="ews-drop">
                <form method="post" action="<?php echo esc_url($post_url); ?>" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="ews31_att_preview"><?php wp_nonce_field('ews31_att_preview'); ?>
                    <label class="wfo-att-file"><?php echo Icons::svg('install', 18); ?><span><?php esc_html_e('Upload CSV', 'workforce-one'); ?></span><input type="file" name="attendance_csv" accept=".csv,text/csv" required></label>
                    <button class="ews-btn wfo-att-btn"><?php esc_html_e('Validate & Preview', 'workforce-one'); ?></button>
                </form>
            </div>
            <p><a class="ews-btn secondary wfo-att-btn is-ghost" href="<?php echo esc_url($sample_url); ?>"><?php echo Icons::svg('download', 16); ?><?php esc_html_e('Download Sample CSV', 'workforce-one'); ?></a></p>
        </div>
    </details>
</div>
