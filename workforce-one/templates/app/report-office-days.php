<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app → Reports → Office days (3.31.220): the choices, Run, and who owes office days. The whole page is links, a GET form and
 * <details>: it works without JavaScript. Styles: assets/css/app-office-days.css over app-reports.css; script: assets/js/office-days.js.
 *
 * @var array<string,array{title:string,hint:string,url:string}> $tabs  the reports this person may open
 * @var array{from:string,to:string,team:string,need:int,weeks:int,free:bool,run:bool,show:string,page:int} $q
 * @var string[] $teams
 * @var array<int,array{from:string,to:string,url:string}> $ranges       the last n whole weeks
 * @var array<string,mixed>|null $r       office_days_run(); null = not run yet
 * @var list<array<string,mixed>> $list   the people of this page (OfficeDays::person() with id, name, code, teams, own)
 * @var int $pages
 * @var array<string,mixed> $urls         page(n), show(what), xlsx
 * @var string[] $open                    locations where a Sign In from elsewhere is not refused
 * @var string $level                     all | team
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup.
$icons = ['summary' => 'insights', 'attendance' => 'attendance', 'timesheet' => 'clock', 'overtime' => 'overtime', 'leave' => 'leave', 'workforce' => 'people', 'capacity' => 'office', 'office-days' => 'office'];
$year = current_time('Y');
$day = static function (string $d) use ($year): string { return date_i18n(substr($d, 0, 4) === $year ? 'j M' : 'j M Y', strtotime($d . ' 12:00:00')); };
$n = static function (int $x): string { return number_format_i18n($x); };
$left = static function (int $d) use ($n): string { return $d === 0 ? __('Last day today', 'workforce-one') : sprintf(/* translators: %s: number of days */ _n('%s day left', '%s days left', $d, 'workforce-one'), $n($d)); };
$tone = static function (array $p): string { return !$p['owes'] ? 'is-ok' : ($p['over'] ? 'is-over' : ($p['left'] !== null && $p['left'] <= 7 ? 'is-soon' : '')); };
$late = static function (int $m) use ($n): string { return sprintf(/* translators: %s: number of minutes */ _n('%s minute late', '%s minutes late', $m, 'workforce-one'), $n($m)); };
$why = ['short' => __('Day missing', 'workforce-one'), 'late' => __('Late', 'workforce-one'), 'both' => __('Day missing and late', 'workforce-one'), '' => '—'];
$errors = ['nobody' => $level === 'team' ? __('There is nobody under you in the organization chart.', 'workforce-one') : __('There is nobody to show.', 'workforce-one'),
    'week' => __('Choose a period with at least one whole week that is over.', 'workforce-one'), 'long' => __('Choose a year at most.', 'workforce-one'),
    'many' => __('That is too much for one run. Choose a team or a shorter period.', 'workforce-one'), 'type' => __('No schedule type is a day in the office. Ask an administrator to check the schedule types.', 'workforce-one'),
    'read' => __('The attendance could not be read. Nothing is shown, so no wrong number is. Try again.', 'workforce-one')];
$asked = $r !== null && $r['error'] === '';
?>
<div class="ews-reports-page wfo-reports wfo-od" data-report="office-days">
    <?php if (count($tabs) > 1): ?>
    <nav class="ews-report-tabs wfo-report-tabs" aria-label="<?php esc_attr_e('Reports', 'workforce-one'); ?>">
        <?php foreach ($tabs as $key => $tab): ?><a class="ews-report-tab <?php echo $key === 'office-days' ? 'active' : ''; ?>" href="<?php echo esc_url($tab['url']); ?>" title="<?php echo esc_attr($tab['hint']); ?>"<?php echo $key === 'office-days' ? ' aria-current="page"' : ''; ?>><?php echo Icons::svg($icons[$key] ?? 'reports', 16); ?><span><?php echo esc_html($tab['title']); ?></span></a><?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <form class="ews-report-filter-card wfo-report-filters wfo-od-form" method="get" action="#wfo-od-result">
        <input type="hidden" name="ews_view" value="reports"><input type="hidden" name="report_type" value="office-days"><input type="hidden" name="od_form" value="1"><input type="hidden" name="od_run" value="1">
        <div class="ews-report-filter-head"><span class="wfo-report-filter-icon"><?php echo Icons::svg('office', 20); ?></span><div><h3><?php esc_html_e('Office days', 'workforce-one'); ?></h3><p class="wfo-od-sub"><?php echo esc_html($level === 'team' ? __('Who in your team owes office days, since when, and why.', 'workforce-one') : __('Who owes office days, since when, and why.', 'workforce-one')); ?></p></div></div>
        <div class="ews-report-quick"><div><?php foreach ($ranges as $k => $x): ?><a href="<?php echo esc_url($x['url']); ?>" data-od-from="<?php echo esc_attr($x['from']); ?>" data-od-to="<?php echo esc_attr($x['to']); ?>"><?php echo esc_html(sprintf(/* translators: %s: number of weeks */ _n('Last %s week', 'Last %s weeks', $k, 'workforce-one'), $n($k))); ?></a><?php endforeach; ?></div></div>
        <div class="ews-report-filter-grid wfo-report-filter-grid">
            <label><?php esc_html_e('From Date', 'workforce-one'); ?><input type="date" name="od_from" value="<?php echo esc_attr($q['from']); ?>" required></label>
            <label><?php esc_html_e('To Date', 'workforce-one'); ?><input type="date" name="od_to" value="<?php echo esc_attr($q['to']); ?>" required></label>
            <?php if ($teams): ?><label><?php esc_html_e('Team', 'workforce-one'); ?><select name="od_team"><option value=""><?php echo esc_html($level === 'team' ? __('Everyone under me', 'workforce-one') : __('All Teams', 'workforce-one')); ?></option><?php foreach ($teams as $t): ?><option value="<?php echo esc_attr($t); ?>" <?php selected($q['team'], $t); ?>><?php echo esc_html($t); ?></option><?php endforeach; ?></select></label><?php endif; ?>
            <label><?php esc_html_e('Office days a week', 'workforce-one'); ?><input type="number" name="od_need" value="<?php echo (int) $q['need']; ?>" min="1" max="5" inputmode="numeric" required></label>
            <label><?php esc_html_e('Weeks to make a day up', 'workforce-one'); ?><input type="number" name="od_weeks" value="<?php echo (int) $q['weeks']; ?>" min="1" max="12" inputmode="numeric" required></label>
        </div>
        <div class="wfo-od-go"><label class="wfo-od-check"><input type="checkbox" name="od_free" value="1" <?php checked($q['free']); ?>><span><?php esc_html_e('The first late day of a month is not counted', 'workforce-one'); ?></span></label><button class="ews-btn wfo-report-btn" type="submit"><?php esc_html_e('Run', 'workforce-one'); ?></button></div>
    </form>
    <span id="wfo-od-result" class="wfo-od-anchor"></span>
    <p class="wfo-od-note" data-od-changed role="status" hidden><?php esc_html_e('The choices changed. Press Run to update the result.', 'workforce-one'); ?></p>
<?php if ($r === null): ?>
    <p class="wfo-od-empty"><?php esc_html_e('Choose a period and press Run. Nothing is saved, and nobody is told.', 'workforce-one'); ?></p>
<?php elseif (!$asked): ?>
    <p class="wfo-od-note" role="status"><?php echo esc_html($errors[$r['error']]); ?></p>
<?php else:
    $t = $r['totals']; $w = count($r['weeks']); ?>
    <section class="wfo-od-result" data-od-result aria-label="<?php esc_attr_e('Result', 'workforce-one'); ?>">
        <div class="wfo-od-head"><div><h3><?php echo esc_html(sprintf(/* translators: 1: a date, 2: a date */ __('From %1$s to %2$s', 'workforce-one'), $day($r['weeks'][0]['start']), $day($r['weeks'][$w - 1]['end']))); ?></h3>
            <p><?php echo esc_html(sprintf(/* translators: %s: number of weeks */ _n('%s whole week', '%s whole weeks', $w, 'workforce-one'), $n($w)) . ' · ' . sprintf(/* translators: %s: schedule types, as "Office, Branch" */ __('In the office: %s', 'workforce-one'), implode(', ', array_map(static function ($x) { return __($x, 'workforce-one'); /* phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- a schedule type's name, translated when it is a built-in one */ }, $r['types'])))); ?></p>
            <?php if ($r['as_of'] !== ''): ?><p><?php echo esc_html(sprintf(/* translators: %s: a date */ __('A past period: the time left is counted from %s.', 'workforce-one'), $day($r['as_of']))); ?></p><?php endif; ?></div>
            <a class="ews-btn secondary wfo-report-btn is-ghost" href="<?php echo esc_url($urls['xlsx']); ?>"><?php echo Icons::svg('download', 16); ?><?php esc_html_e('Excel', 'workforce-one'); ?></a></div>
        <?php if ($open): ?><p class="wfo-od-note"><?php echo esc_html($level === 'team' ? __('A Sign In from outside is not refused at some locations. Someone may have signed in from elsewhere on an office day.', 'workforce-one') : sprintf(/* translators: %s: names of locations */ __('A Sign In from outside is not refused at: %s. Someone may have signed in from elsewhere on an office day.', 'workforce-one'), implode(', ', array_slice($open, 0, 3)) . (count($open) > 3 ? ' +' . $n(count($open) - 3) : ''))); ?></p><?php endif; ?>
        <dl class="wfo-od-kpis"><div><dt><?php esc_html_e('Owe days', 'workforce-one'); ?></dt><dd><?php echo esc_html($n($t['owe'])); ?></dd></div><div class="<?php echo $t['over'] ? 'is-over' : ''; ?>"><dt><?php esc_html_e('Past their time', 'workforce-one'); ?></dt><dd><?php echo esc_html($n($t['over'])); ?></dd></div><div><dt><?php esc_html_e('Days made up', 'workforce-one'); ?></dt><dd><?php echo esc_html($n($t['made'])); ?></dd></div></dl>
        <nav class="wfo-od-chips" aria-label="<?php esc_attr_e('Show', 'workforce-one'); ?>"><?php foreach (['owe' => __('Owe days', 'workforce-one'), 'over' => __('Past their time', 'workforce-one'), 'all' => __('Everyone', 'workforce-one')] as $k => $label): ?><a href="<?php echo esc_url($urls['show']($k)); ?>"<?php echo $q['show'] === $k ? ' aria-current="true"' : ''; ?>><?php echo esc_html($label); ?></a><?php endforeach; ?></nav>
        <?php if (!$list): ?><p class="wfo-od-empty"><?php echo esc_html($q['show'] === 'over' ? __('Nobody is past their time.', 'workforce-one') : __('Nobody owes an office day.', 'workforce-one')); ?></p><?php else: ?>
        <div class="wfo-od-cols" aria-hidden="true"><span><?php esc_html_e('Owes', 'workforce-one'); ?></span><span><?php esc_html_e('Employee', 'workforce-one'); ?></span><span><?php esc_html_e('Since', 'workforce-one'); ?></span><span><?php esc_html_e('Why', 'workforce-one'); ?></span><span><?php esc_html_e('Came', 'workforce-one'); ?></span><span><?php esc_html_e('Time left', 'workforce-one'); ?></span></div>
        <?php foreach ($list as $p): ?>
        <details class="wfo-od-person <?php echo esc_attr($tone($p)); ?>">
            <summary>
                <span class="wfo-od-owes"><span class="screen-reader-text"><?php esc_html_e('Owes', 'workforce-one'); ?> </span><?php echo esc_html($n($p['owes'])); ?></span>
                <span class="wfo-od-name"><b><?php echo esc_html($p['name']); ?></b><small><?php echo esc_html(implode(' · ', array_filter([implode(', ', $p['teams']), $p['own'] !== null ? ($p['own'] ? sprintf(/* translators: %s: number of days */ _n('%s day a week', '%s days a week', $p['own'], 'workforce-one'), $n($p['own'])) : __('No office days asked', 'workforce-one')) : '', $p['no_plan'] ? sprintf(/* translators: %s: number of weeks */ _n('%s week without a plan', '%s weeks without a plan', $p['no_plan'], 'workforce-one'), $n($p['no_plan'])) : '']))); ?></small></span>
                <span class="wfo-od-since"><?php echo $p['owes'] ? esc_html(sprintf(/* translators: %s: a date */ __('Since %s', 'workforce-one'), $day($p['since']))) . '<i> · ' . esc_html($why[$p['reason']]) . '</i>' : ''; ?></span>
                <span class="wfo-od-why"><?php echo esc_html($why[$p['reason']]); ?></span>
                <span class="wfo-od-came"><?php echo esc_html(sprintf(/* translators: 1: days came, 2: days asked for */ __('%1$s of %2$s', 'workforce-one'), $n($p['came']), $n($p['asked']))); ?></span>
                <span class="wfo-od-tag"><?php echo esc_html(!$p['owes'] ? __('Owes nothing', 'workforce-one') : ($p['over'] ? __('Past the time', 'workforce-one') : $left((int) $p['left']))); ?></span>
            </summary>
            <div class="wfo-od-body">
                <h4><?php esc_html_e('Days in the office, by week', 'workforce-one'); ?></h4>
                <ol class="wfo-od-weeks"><?php foreach ($p['weeks'] as $x):
                    $note = $x['before'] ? '' : ($x['no_plan'] ? __('No plan', 'workforce-one') : ($x['asked'] === 0 && !$x['came'] ? __('Nothing asked', 'workforce-one') : '')); ?><li class="<?php echo $x['paid'] ? 'is-paid' : ($x['short'] ? 'is-short' : ($x['late'] ? 'is-late' : '')); ?>"><b><?php echo $x['before'] || $note !== '' ? '–' : esc_html($n($x['came'])); ?></b><span><?php echo esc_html($day($x['start'])); ?></span><?php if ($note !== ''): ?><small><?php echo esc_html($note); ?></small><?php elseif (!$x['before'] && $x['asked'] !== ($p['own'] ?? $q['need'])): ?><small><?php echo esc_html(sprintf(/* translators: %s: number of days */ __('%s asked', 'workforce-one'), $n($x['asked']))); ?></small><?php endif; ?></li><?php endforeach; ?></ol>
                <?php if ($p['debts'] || $p['free']): ?><h4><?php esc_html_e('Day by day', 'workforce-one'); ?></h4>
                <ul class="wfo-od-debts"><?php foreach ($p['debts'] as $d): ?><li class="<?php echo $d['paid'] !== null ? 'is-ok' : ($d['over'] ? 'is-over' : ($d['left'] <= 7 ? 'is-soon' : '')); ?>"><div><b><?php echo esc_html($d['reason'] === 'late' ? $late($d['minutes']) . ' · ' . $day($d['date']) : sprintf(/* translators: %s: a date */ __('Day missing · week of %s', 'workforce-one'), $day($d['week']))); ?></b><small><?php echo esc_html($d['paid'] !== null ? sprintf(/* translators: %s: a date */ __('Made up in the week of %s', 'workforce-one'), $day($d['paid'])) : sprintf(/* translators: %s: a date */ __('To make up by %s', 'workforce-one'), $day($d['due']))); ?></small></div><span class="wfo-od-tag"><?php echo esc_html($d['paid'] !== null ? __('Made up', 'workforce-one') : ($d['over'] ? __('Past the time', 'workforce-one') : $left((int) $d['left']))); ?></span></li><?php endforeach; ?>
                <?php foreach ($p['free'] as $d): ?><li class="is-ok"><div><b><?php echo esc_html($late($d['minutes']) . ' · ' . $day($d['date'])); ?></b><small><?php esc_html_e('The first of the month, not counted', 'workforce-one'); ?></small></div></li><?php endforeach; ?></ul><?php endif; ?>
            </div>
        </details>
        <?php endforeach; ?>
        <?php if ($pages > 1): ?><nav class="wfo-od-pages" aria-label="<?php esc_attr_e('Pages', 'workforce-one'); ?>"><?php if ($q['page'] > 1): ?><a href="<?php echo esc_url($urls['page']($q['page'] - 1)); ?>"><?php esc_html_e('Previous', 'workforce-one'); ?></a><?php endif; ?><span><?php echo esc_html(sprintf(/* translators: 1: page, 2: number of pages */ __('Page %1$s of %2$s', 'workforce-one'), $n($q['page']), $n($pages))); ?></span><?php if ($q['page'] < $pages): ?><a href="<?php echo esc_url($urls['page']($q['page'] + 1)); ?>"><?php esc_html_e('Next', 'workforce-one'); ?></a><?php endif; ?></nav><?php endif; ?>
        <?php endif; ?>
        <details class="wfo-od-how"><summary><?php esc_html_e('How it is counted', 'workforce-one'); ?></summary><ul>
            <li><?php esc_html_e('A day in the office is a day planned there with a Sign In. A forgotten Sign Out does not lose it.', 'workforce-one'); ?></li>
            <li><?php esc_html_e('Leave, holidays, business trips and training lower the days asked for. A week nobody planned is left out.', 'workforce-one'); ?></li>
            <li><?php esc_html_e('A missing day, or a late one, is owed. Any day beyond those asked for pays the oldest, in the same week too. Days ahead are not kept.', 'workforce-one'); ?></li>
            <li><?php esc_html_e('Weeks are whole: from the start of the first one, and the week still running is left out. What was owed before the period is not in it.', 'workforce-one'); ?></li>
            <li><?php esc_html_e('Someone with their own number of office days is measured by it.', 'workforce-one'); ?></li></ul></details>
    </section>
<?php endif; ?>
</div>
