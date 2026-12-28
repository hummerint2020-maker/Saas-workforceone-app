<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app → Reports → Office days (3.31.220): the choices, Run, and who owes office days; a result saved under a name (3.31.221),
 * the list of them, and one opened again in the same place. The whole page is links, forms and <details>: it works without JavaScript. Styles: assets/css/app-office-days.css over app-reports.css; script: assets/js/office-days.js.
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
 * @var array{id:int,part:bool,name:string,by:string,delete:bool}|null $copy   the saved result on the page (part: not everyone in it is shown); null = a run
 * @var array{failed:bool,rows:list<array<string,mixed>>,total:int,page:int,pages:int}|null $saved   the list of them; null = none can be saved
 * @var array{token:string,print:string}|null $save   what the save form sends; null = it cannot be saved
 * @var array{done:string,error:string,name:string} $say   after an action
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup.
$icons = ['summary' => 'insights', 'attendance' => 'attendance', 'timesheet' => 'clock', 'overtime' => 'overtime', 'leave' => 'leave', 'workforce' => 'people', 'capacity' => 'office', 'office-days' => 'office'];
$year = current_time('Y');
$day = static function (string $d) use ($year): string { return date_i18n(substr($d, 0, 4) === $year ? 'j M' : 'j M Y', strtotime($d . ' 12:00:00')); };
$n = static function (int $x): string { return number_format_i18n($x); };
$tone = static function (array $p): string { return !$p['owes'] ? 'is-ok' : ($p['over'] ? 'is-over' : ($p['left'] !== null && $p['left'] <= 7 ? 'is-soon' : '')); };
$late = static function (int $m) use ($n): string { return sprintf(/* translators: %s: number of minutes */ _n('%s minute late', '%s minutes late', $m, 'workforce-one'), $n($m)); };
$why = ['short' => __('Day missing', 'workforce-one'), 'late' => __('Late', 'workforce-one'), 'both' => __('Day missing and late', 'workforce-one'), '' => '—'];
$errors = ['nobody' => $level === 'team' ? __('There is nobody under you in the organization chart.', 'workforce-one') : __('There is nobody to show.', 'workforce-one'),
    'week' => __('Choose a period with at least one whole week that is over.', 'workforce-one'), 'long' => __('Choose a year at most.', 'workforce-one'),
    'many' => __('That is too much for one run. Choose a team or a shorter period.', 'workforce-one'), 'type' => __('No schedule type is a day in the office. Ask an administrator to check the schedule types.', 'workforce-one'),
    'read' => __('The attendance could not be read. Nothing is shown, so no wrong number is. Try again.', 'workforce-one')];
$asked = $r !== null && $r['error'] === '';
$left = static function (int $d) use ($n, $copy): string { return $d === 0 ? ($copy ? __('Last day', 'workforce-one') : __('Last day today', 'workforce-one')) : sprintf(/* translators: %s: number of days */ _n('%s day left', '%s days left', $d, 'workforce-one'), $n($d)); };
$rule = static function (array $q) use ($n): string { return implode(' · ', array_filter([sprintf(/* translators: %s: number of days */ _n('%s day a week', '%s days a week', $q['need'], 'workforce-one'), $n($q['need'])), sprintf(/* translators: %s: number of weeks */ _n('%s week to make a day up', '%s weeks to make a day up', $q['weeks'], 'workforce-one'), $n($q['weeks'])), $q['free'] ? __('The first late day of a month is not counted', 'workforce-one') : ''])); };
$done = ['saved' => __('The result is saved.', 'workforce-one'), 'already' => __('This result was saved already, under the name above.', 'workforce-one'), 'deleted' => __('The result is deleted.', 'workforce-one')][$say['done']] ?? '';
$wrong = ['save' => __('The result could not be saved. Nothing was kept. Try again.', 'workforce-one'), 'busy' => __('The result is still being saved. Press Save again in a moment.', 'workforce-one'), 'name' => __('Write a name, up to 60 letters.', 'workforce-one'),
    'changed' => __('Something changed since this result was shown, so it was not saved. These are the numbers now. Save them if they are right.', 'workforce-one'), 'full' => __('You already have 50 saved results. Delete one first.', 'workforce-one'),
    'gone' => __('This saved result is not available.', 'workforce-one'), 'copy_read' => __('The saved result could not be read. Try again.', 'workforce-one'), 'delete' => __('The result could not be deleted. Try again.', 'workforce-one')][$say['error']] ?? '';
$remove = static function (int $id, string $name) use ($urls): void { ?>
<details class="wfo-od-del"><summary><?php esc_html_e('Delete', 'workforce-one'); ?><span class="screen-reader-text"> <?php echo esc_html($name); ?></span></summary><form method="post" action="<?php echo esc_url($urls['post']); ?>"><input type="hidden" name="action" value="ews_office_days_delete"><input type="hidden" name="od_saved" value="<?php echo (int) $id; ?>"><?php wp_nonce_field('ews_office_days_delete_' . $id, '_wpnonce', false); ?><button class="ews-btn wfo-report-btn is-bad" type="submit"><?php esc_html_e('Confirm delete', 'workforce-one'); ?></button></form></details>
<?php };
?>
<div class="ews-reports-page wfo-reports wfo-od" data-report="office-days">
    <?php if (count($tabs) > 1): ?>
    <nav class="ews-report-tabs wfo-report-tabs" aria-label="<?php esc_attr_e('Reports', 'workforce-one'); ?>">
        <?php foreach ($tabs as $key => $tab): ?><a class="ews-report-tab <?php echo $key === 'office-days' ? 'active' : ''; ?>" href="<?php echo esc_url($tab['url']); ?>" title="<?php echo esc_attr($tab['hint']); ?>"<?php echo $key === 'office-days' ? ' aria-current="page"' : ''; ?>><?php echo Icons::svg($icons[$key] ?? 'reports', 16); ?><span><?php echo esc_html($tab['title']); ?></span></a><?php endforeach; ?>
    </nav>
    <?php endif; ?>
<?php if ($copy): ?>
    <section class="wfo-od-copy"><div><h3><?php echo esc_html($copy['name']); ?></h3><p><?php echo esc_html($copy['by'] . '. ' . __('A fixed copy, as it was on that day.', 'workforce-one') . ($copy['part'] ? ' ' . __('Only the people under you now are shown.', 'workforce-one') : '')); ?></p><p><?php echo esc_html(($q['team'] !== '' ? $q['team'] . ' · ' : '') . $rule($q)); ?></p></div>
        <div class="wfo-od-act"><a class="ews-btn secondary wfo-report-btn is-ghost" href="<?php echo esc_url($urls['new']); ?>"><?php esc_html_e('New run', 'workforce-one'); ?></a><?php if ($copy['delete']) $remove($copy['id'], $copy['name']); ?></div></section>
<?php else: ?>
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
<?php endif; ?>
    <span id="wfo-od-result" class="wfo-od-anchor"></span>
    <p class="wfo-od-note" data-od-changed role="status" hidden><?php esc_html_e('The choices changed. Press Run to update the result.', 'workforce-one'); ?></p>
<?php if ($done !== ''): ?>
    <p class="wfo-od-note is-ok" role="status"><?php echo esc_html($done); ?></p>
<?php endif; if ($wrong !== ''): ?>
    <p class="wfo-od-note" role="alert"><?php echo esc_html($wrong); ?></p>
<?php endif; if ($r === null): ?>
    <p class="wfo-od-empty"><?php esc_html_e('Choose a period and press Run. Nothing is kept unless you save it, and nobody is told.', 'workforce-one'); ?></p>
<?php elseif (!$asked): ?>
    <p class="wfo-od-note" role="status"><?php echo esc_html($errors[$r['error']]); ?></p>
<?php else:
    $t = $r['totals']; $w = count($r['weeks']); ?>
    <section class="wfo-od-result" data-od-result aria-label="<?php esc_attr_e('Result', 'workforce-one'); ?>">
        <div class="wfo-od-head"><div><h3><?php echo esc_html(sprintf(/* translators: 1: a date, 2: a date */ __('From %1$s to %2$s', 'workforce-one'), $day($r['weeks'][0]['start']), $day($r['weeks'][$w - 1]['end']))); ?></h3>
            <p><?php echo esc_html(sprintf(/* translators: %s: number of weeks */ _n('%s whole week', '%s whole weeks', $w, 'workforce-one'), $n($w)) . ' · ' . sprintf(/* translators: %s: schedule types, as "Office, Branch" */ __('In the office: %s', 'workforce-one'), implode(', ', array_map(static function ($x) { return __($x, 'workforce-one'); /* phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- a schedule type's name, translated when it is a built-in one */ }, $r['types'])))); ?></p>
            <?php if ($r['as_of'] !== ''): ?><p><?php echo esc_html(sprintf($copy ? /* translators: %s: a date */ __('The time left is counted from %s.', 'workforce-one') : /* translators: %s: a date */ __('A past period: the time left is counted from %s.', 'workforce-one'), $day($r['as_of']))); ?></p><?php endif; ?></div>
            <a class="ews-btn secondary wfo-report-btn is-ghost" href="<?php echo esc_url($urls['xlsx']); ?>"><?php echo Icons::svg('download', 16); ?><?php esc_html_e('Excel', 'workforce-one'); ?></a></div>
        <?php if ($save): ?><details class="wfo-od-save"<?php echo $say['name'] !== '' || $say['error'] === 'name' ? ' open' : ''; ?>><summary><?php esc_html_e('Save result', 'workforce-one'); ?></summary>
            <form method="post" action="<?php echo esc_url($urls['post']); ?>"><input type="hidden" name="action" value="ews_office_days_save"><?php wp_nonce_field('ews_office_days_save', '_wpnonce', false); ?><input type="hidden" name="od_token" value="<?php echo esc_attr($save['token']); ?>"><input type="hidden" name="od_print" value="<?php echo esc_attr($save['print']); ?>"><input type="hidden" name="od_form" value="1"><?php foreach (['od_from' => $q['from'], 'od_to' => $q['to'], 'od_team' => $q['team'], 'od_need' => $q['need'], 'od_weeks' => $q['weeks'], 'od_free' => $q['free'] ? 1 : 0] as $k => $v): ?><input type="hidden" name="<?php echo esc_attr($k); ?>" value="<?php echo esc_attr((string) $v); ?>"><?php endforeach; ?>
                <label><?php esc_html_e('Name of the result', 'workforce-one'); ?><input type="text" name="od_name" maxlength="60" required autocomplete="off" value="<?php echo esc_attr($say['name']); ?>" placeholder="<?php esc_attr_e('For example: December review', 'workforce-one'); ?>"></label><button class="ews-btn wfo-report-btn" type="submit"><?php esc_html_e('Save', 'workforce-one'); ?></button>
                <p><?php echo esc_html($level === 'team' ? __('Seen by you, by whoever may see the whole company, and by a manager of someone in it, for their own people only.', 'workforce-one') : __('Seen by whoever may see the whole company.', 'workforce-one')); ?></p></form></details><?php endif; ?>
        <?php if ($open): ?><p class="wfo-od-note"><?php echo esc_html($level === 'team' ? __('A Sign In from outside is not refused at some locations. Someone may have signed in from elsewhere on an office day.', 'workforce-one') : sprintf(/* translators: %s: names of locations */ __('A Sign In from outside is not refused at: %s. Someone may have signed in from elsewhere on an office day.', 'workforce-one'), implode(', ', array_slice($open, 0, 3)) . (count($open) > 3 ? ' +' . $n(count($open) - 3) : ''))); ?></p><?php endif; ?>
        <dl class="wfo-od-kpis"><div><dt><?php esc_html_e('Owe days', 'workforce-one'); ?></dt><dd><?php echo esc_html($n($t['owe'])); ?></dd></div><div class="<?php echo $t['over'] ? 'is-over' : ''; ?>"><dt><?php esc_html_e('Past their time', 'workforce-one'); ?></dt><dd><?php echo esc_html($n($t['over'])); ?></dd></div><div><dt><?php esc_html_e('Days made up', 'workforce-one'); ?></dt><dd><?php echo esc_html($n($t['made'])); ?></dd></div></dl>
        <nav class="wfo-od-chips" aria-label="<?php esc_attr_e('Show', 'workforce-one'); ?>"><?php foreach (['owe' => __('Owe days', 'workforce-one'), 'over' => __('Past their time', 'workforce-one'), 'all' => __('Everyone', 'workforce-one')] as $k => $label): ?><a href="<?php echo esc_url($urls['show']($k)); ?>"<?php echo $q['show'] === $k ? ' aria-current="true"' : ''; ?>><?php echo esc_html($label); ?></a><?php endforeach; ?></nav>
        <?php if (!$list): ?><p class="wfo-od-empty"><?php echo esc_html($q['show'] === 'over' ? __('Nobody is past their time.', 'workforce-one') : (!$r['people'] ? ($copy ? __('None of the people in this result are under you now.', 'workforce-one') : $errors['nobody']) : __('Nobody owes an office day.', 'workforce-one'))); ?></p><?php else: ?>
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
<?php if ($saved && $saved['failed']): ?>
    <p class="wfo-od-note" role="status"><?php esc_html_e('The saved results could not be read. Try again.', 'workforce-one'); ?></p>
<?php elseif ($saved && $saved['total']): ?>
    <details class="wfo-od-saved" id="wfo-od-saved"<?php echo $r === null ? ' open' : ''; ?>><summary><?php esc_html_e('Saved results', 'workforce-one'); ?> <span class="wfo-od-tag"><?php echo esc_html($n($saved['total'])); ?></span></summary>
        <ul><?php foreach ($saved['rows'] as $x): ?><li><div><?php if ($x['url'] !== ''): ?><a href="<?php echo esc_url($x['url']); ?>"><?php echo esc_html($x['name']); ?></a><?php else: ?><b><?php echo esc_html($x['name']); ?></b><?php endif; ?><small><?php echo esc_html(implode(' · ', array_filter([$x['by'], $x['team'], sprintf(/* translators: 1: a date, 2: a date */ __('From %1$s to %2$s', 'workforce-one'), $day($x['from']), $day($x['to']))]))); ?></small><?php if ($x['url'] === ''): ?><small><?php esc_html_e('For the whole company: you can delete it, not open it.', 'workforce-one'); ?></small><?php endif; ?></div><?php if ($x['delete']) $remove($x['id'], $x['name']); ?></li><?php endforeach; ?></ul>
        <?php if ($saved['pages'] > 1): ?><nav class="wfo-od-pages" aria-label="<?php esc_attr_e('Saved results', 'workforce-one'); ?>"><?php if ($saved['page'] > 1): ?><a href="<?php echo esc_url($urls['list']($saved['page'] - 1)); ?>"><?php esc_html_e('Previous', 'workforce-one'); ?></a><?php endif; ?><span><?php echo esc_html(sprintf(/* translators: 1: page, 2: number of pages */ __('Page %1$s of %2$s', 'workforce-one'), $n($saved['page']), $n($saved['pages']))); ?></span><?php if ($saved['page'] < $saved['pages']): ?><a href="<?php echo esc_url($urls['list']($saved['page'] + 1)); ?>"><?php esc_html_e('Next', 'workforce-one'); ?></a><?php endif; ?></nav><?php endif; ?>
    </details>
<?php endif; ?>
</div>
