<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * AI on reports: one answer in the chat sheet (3.31.213, docs/tasks/ai-ask-sheet.md §2). The figure or the name, the sentence, a few bars,
 * how the question was read, the notes, "All the figures" closed, and for the last answer its buttons. Included by report-ask.php for each
 * answer with a result; every value is escaped here.
 *
 * @var array<string,mixed> $c the stored answer; ref and follow on the last one
 * @var bool $groq
 * @var string $ui_lang
 * @var callable $num from report-ask-table.php, as the next three
 * @var callable $label
 * @var callable $table
 * @var array<string,string> $kinds
 */
if (!defined('ABSPATH')) exit;

use WorkforceOne\Ai\AnswerCard;
use WorkforceOne\Ai\Wording;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup.

$r = (array) $c['result'];
$plan = (array) ($c['plan'] ?? []);
$status = (string) ($c['status'] ?? '');
$m = (string) ($r['metric'] ?? '');
$q_name = (string) ($plan['query'] ?? '');
$sep = __(', ', 'workforce-one');
$n = function ($v) use ($num) { return $num('', $v); };

// The condition in words: "more than 3".
$op = (string) ($plan['op'] ?? '');
$val = $num($m, $plan['value'] ?? 0);
$cond = '';
/* translators: %s: a number, for example "more than 3" */
if ($op === 'gt' && (int) ($plan['value'] ?? 0) > 0) $cond = sprintf(__('more than %s', 'workforce-one'), $val);
/* translators: %s: a number */
elseif ($op === 'gte') $cond = sprintf(__('at least %s', 'workforce-one'), $val);
/* translators: %s: a number */
elseif ($op === 'lt') $cond = sprintf(__('less than %s', 'workforce-one'), $val);
/* translators: %s: a number */
elseif ($op === 'lte') $cond = sprintf(__('at most %s', 'workforce-one'), $val);
/* translators: %s: a number */
elseif ($op === 'eq') $cond = sprintf(__('exactly %s', 'workforce-one'), $val);

// "On time every working day": the condition the question asked for, said in the reading line too.
if (!empty($plan['all_expected_on_time'])) $cond = __('on every working day', 'workforce-one');

$name_of = function (string $v) use ($plan, $kinds) { return ($plan['group_by'] ?? '') === 'kind' ? ($kinds[$v] ?? $v) : $v; };
$say = function (array $t) use ($n, $num, $label, $m, $cond, $ui_lang): string {
    switch ($t[0]) {
        case 'label': return $label((string) $t[1]);
        case 'cond': return implode(__(', ', 'workforce-one'), array_filter([$label($m), $cond], 'strlen'));
        case 'only': return $cond;
        /* translators: %s: how many employees there are in all */
        case 'of': return sprintf(_n('of %s employee', 'of %s employees', (int) $t[1], 'workforce-one'), $n($t[1]));
        /* translators: %s: how many people have the same figure */
        case 'equal': return sprintf(_n('%s with the same figure', '%s with the same figure', (int) $t[1], 'workforce-one'), $n($t[1]));
        /* translators: 1: days on time, 2: days late, 3: days absent */
        case 'days': return sprintf(__('on time %1$s, late %2$s, absent %3$s', 'workforce-one'), $n($t[1]), $n($t[2]), $n($t[3]));
        case 'nodata': return __('No attendance days in this period', 'workforce-one');
        case 'nodata_before': return __('No attendance days in the period before', 'workforce-one');
        case 'day': return Wording::day((string) $t[1], $ui_lang);
        /* translators: %s: requests */
        case 'no_deadline': return sprintf(_n('%s more is waiting with no deadline', '%s more are waiting with no deadline', (int) $t[1], 'workforce-one'), $n($t[1]));
        /* translators: %s: employees */
        case 'people': return sprintf(_n('for %s employee', 'for %s employees', (int) $t[1], 'workforce-one'), $n($t[1]));
        /* translators: 1: changes made by a request, 2: changes made by hand */
        case 'by': return sprintf(__('%1$s by requests, %2$s by edits', 'workforce-one'), $n($t[1]), $n($t[2]));
        case 'change':
            if ($t[1] === 'same') return __('The same as before', 'workforce-one');
            /* translators: %s: a figure */
            return $t[1] === 'up' ? sprintf(__('up %s on before', 'workforce-one'), $num($m, $t[2])) : sprintf(__('down %s on before', 'workforce-one'), $num($m, $t[2]));
    }
    return '';
};
$words = ['nobody' => __('Nobody', 'workforce-one'), 'nothing' => __('Nothing', 'workforce-one'), 'no_day' => __('Never on time', 'workforce-one')];
$card = AnswerCard::make($c);
?>
<div class="wfo-ai-a<?php echo in_array($status, ['ok', 'plain'], true) ? '' : ' is-withheld'; ?>" data-ai-answer tabindex="-1">
    <?php if ($card):
        $f = $card['fig']; $t = $card['title'];
        $big = isset($f['word']) ? ($words[$f['word']] ?? $label((string) $f['word'])) : (isset($f['count']) ? $n($f['count']) : $num((string) $f['metric'], $f['value']));
        if (isset($t['names'])) {
            $title = implode($sep, array_map($name_of, $t['names']));
            /* translators: %s: how many more people */
            if ($t['more']) $title .= $sep . sprintf(__('+%s more', 'workforce-one'), $n($t['more']));
        } elseif (isset($t['count'])) {
            $k = (int) ($f['count'] ?? 0);
            $title = ['employees' => _n('employee', 'employees', $k, 'workforce-one'), 'requests' => _n('request', 'requests', $k, 'workforce-one'),
                'changes' => _n('change', 'changes', $k, 'workforce-one'), 'groups' => ($plan['group_by'] ?? '') === 'team' ? _n('team', 'teams', $k, 'workforce-one') : _n('department', 'departments', $k, 'workforce-one')][$t['count']];
            if (isset($t['label'])) $title .= $sep . $label((string) $t['label']);
        } else $title = $label((string) $t['label']); ?>
    <div class="wfo-ai-fig" data-ai-fig><b class="wfo-ai-n<?php echo mb_strlen($big) > 6 ? ' is-long' : ''; ?>" dir="auto"><?php echo esc_html($big); ?></b><div><strong dir="auto"><?php echo esc_html($title); ?></strong><?php
        $sub = [];
        foreach ($card['sub'] as $x) { $w = $say($x); if ($w === '') continue; $tone = $x[0] === 'change' && $x[3] !== null ? ($x[3] ? ' is-good' : ' is-bad') : ''; $sub[] = $x[0] === 'change' ? '<em class="wfo-ai-ch' . $tone . '">' . ($x[1] === 'up' ? '▲ ' : ($x[1] === 'down' ? '▼ ' : '')) . esc_html($w) . '</em>' : esc_html($w); }
        if ($sub) echo '<span>' . implode(esc_html($sep), $sub) . '</span>'; ?></div></div>
    <?php endif; ?>
    <?php // 3.31.201 SaaS (docs/tasks/ai-answers.md): the direct answer, then what stands out; the plugin's own sentences when the AI's could not be used.
    $points = array_filter(array_map('strval', (array) ($c['points'] ?? [])), 'strlen');
    $said_own = (string) ($c['text'] ?? '') !== '' && !in_array($status, ['ok', 'plain'], true);
    if ((string) ($c['text'] ?? '') !== ''): ?><p class="wfo-ai-text<?php echo $points ? ' is-lead' : ''; ?>" dir="auto" lang="<?php echo ($c['lang'] ?? '') === 'ar' ? 'ar' : 'en'; ?>"><?php echo esc_html((string) $c['text']); ?></p><?php endif;
    if ($points): ?><ul class="wfo-ai-points" dir="<?php echo ($c['lang'] ?? '') === 'ar' ? 'rtl' : 'ltr'; ?>" lang="<?php echo ($c['lang'] ?? '') === 'ar' ? 'ar' : 'en'; ?>"><?php foreach ($points as $pt): ?><li><?php echo esc_html($pt); ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php if ($status === 'withheld'): ?><p class="wfo-ai-label"><?php echo Icons::svg('alert', 14, 2); ?><?php if ($said_own) esc_html_e('The AI\'s explanation was withheld: it had a number that is not in the report. The words above and the numbers below are the plugin\'s own.', 'workforce-one'); else esc_html_e('The explanation was withheld: it had a number that is not in the report. The numbers below are the plugin\'s own.', 'workforce-one'); ?></p>
    <?php elseif (!in_array($status, ['ok', 'plain'], true)): ?><p class="wfo-ai-label"><?php echo Icons::svg('alert', 14, 2); ?><?php if (!empty($groq)) esc_html_e('Groq did not return a verified explanation. The words above and the table are the plugin\'s own.', 'workforce-one'); else esc_html_e('Google did not explain these numbers this time. The words above and the numbers below are the plugin\'s own.', 'workforce-one'); ?></p><?php endif; ?>
    <?php $viz = $card['viz'] ?? ['type' => 'none'];
    if ($viz['type'] === 'bars'): $names = ['now' => __('This period', 'workforce-one'), 'before' => __('Before', 'workforce-one')]; ?>
    <ul class="wfo-ai-bars<?php echo !empty($viz['soft']) ? ' is-soft' : ''; ?>"><?php foreach ($viz['rows'] as $x): $who = isset($x['key']) ? ($names[$x['key']] ?? $label((string) $x['key'])) : $name_of((string) $x['name']); ?><li><span dir="auto"><?php echo esc_html($who); ?></span><i aria-hidden="true"><i style="width:<?php echo (int) $x['w']; ?>%"></i></i><b><?php echo esc_html($num(isset($x['key']) && !in_array($x['key'], ['now', 'before'], true) ? (string) $x['key'] : (string) $viz['metric'], $x['value'])); ?></b></li><?php endforeach; ?></ul>
    <?php elseif ($viz['type'] === 'columns'): $days = $viz['rows']; ?>
    <div class="wfo-ai-cols" aria-hidden="true"><div><?php foreach ($days as $x): ?><i<?php echo $x['value'] === null ? ' class="is-gap"' : ''; ?> style="height:<?php echo $x['value'] === null ? 0 : max(3, (int) round((float) $x['value'] / (float) $viz['max'] * 100)); ?>%"></i><?php endforeach; ?></div><p><span><?php echo esc_html(Wording::day((string) $days[0]['date'], $ui_lang)); ?></span><span><?php echo esc_html(Wording::day((string) $days[count($days) - 1]['date'], $ui_lang)); ?></span></p></div>
    <?php elseif ($viz['type'] === 'lines'): ?>
    <ul class="wfo-ai-lines"><?php foreach ($viz['rows'] as $x):
        if ($viz['of'] === 'requests_overdue') $side = implode($sep, array_filter([$kinds[(string) ($x['kind'] ?? '')] ?? '', !empty($x['administrators']) ? __('Administrators', 'workforce-one') : (string) ($x['approver'] ?? ''), Wording::workingHours((int) ($x['hours'] ?? 0), $ui_lang)], 'strlen'));
        elseif ($viz['of'] === 'schedule_changes') $side = implode($sep, array_filter([Wording::day((string) ($x['date'] ?? ''), $ui_lang), trim((string) ($x['from'] ?? '') . ' ' . ($ui_lang === 'ar' ? '←' : '→') . ' ' . (string) ($x['to'] ?? ''))], 'strlen'));
        else $side = isset($x['date']) ? Wording::day((string) $x['date'], $ui_lang) : (string) ($x['department'] ?? ''); ?><li><b dir="auto"><?php echo esc_html((string) ($x['name'] ?? '')); ?></b><span dir="auto"><?php echo esc_html($side); ?></span></li><?php endforeach;
        /* translators: %s: how many more rows there are */
        if ($viz['more']) echo '<li class="is-more">' . esc_html(sprintf(__('+%s more', 'workforce-one'), $n($viz['more']))) . '</li>'; ?></ul>
    <?php endif;

    // How the question was read, as one sentence, so a wrong reading is seen at once (3.31.211).
    $what = [];
    if (!empty($plan['kind'])) $what[] = $kinds[(string) $plan['kind']] ?? '';
    $what[] = $label($q_name === 'schedule_changes' ? 'changes' : (!empty($plan['category']) ? (string) $plan['category'] : $m));
    $what[] = $cond;
    if (!empty($r['_ranking'])) $what[] = ($plan['sort'] ?? 'desc') === 'asc' ? __('lowest first', 'workforce-one') : __('highest first', 'workforce-one');
    if (($plan['group_by'] ?? 'none') === 'department') $what[] = __('by department', 'workforce-one');
    elseif (($plan['group_by'] ?? 'none') === 'team') $what[] = __('by team', 'workforce-one');
    elseif (($plan['group_by'] ?? 'none') === 'kind') $what[] = __('by kind', 'workforce-one');
    $what[] = $q_name === 'requests_overdue' ? __('now', 'workforce-one') : Wording::period((string) ($r['period']['start'] ?? ''), (string) ($r['period']['end'] ?? ''), $ui_lang);
    if (!empty($r['compare_period']['start']))
        /* translators: %s: an earlier period, for example "1–23 November 2026" */
        $what[] = sprintf(__('compared with %s', 'workforce-one'), Wording::period((string) $r['compare_period']['start'], (string) $r['compare_period']['end'], $ui_lang));
    foreach (['department', 'team', 'employee'] as $k) if (!empty($r['scope'][$k]) && $r['scope'][$k] !== 'all') $what[] = (string) $r['scope'][$k];
    ?>
    <p class="wfo-ai-read"><?php echo Icons::svg('info', 14, 2); ?><span dir="auto"><?php
        /* translators: %s: the measure, the condition and the period, for example "Late, more than 3, 1–23 December 2026" */
        echo esc_html(sprintf(__('I read it as: %s', 'workforce-one'), implode($sep, array_filter($what, 'strlen')))); ?></span></p>
    <?php
    $notes = [];
    $said = (array) ($plan['notes'] ?? []);
    if (in_array('until_today', $said, true)) $notes[] = __('Counted up to today: the rest of the period has not happened yet.', 'workforce-one');
    if (in_array('near_place', $said, true)) $notes[] = __('No department or team has exactly the name you wrote. This is the closest one.', 'workforce-one');
    if (in_array('no_condition', $said, true)) $notes[] = __('Every waiting request is listed: the condition in the question was not applied.', 'workforce-one');
    if (in_array('own_department', $said, true)) $notes[] = __('Your reports have one department, so this is its own figure.', 'workforce-one');
    foreach ($notes as $x) echo '<p class="wfo-ai-note">' . esc_html($x) . '</p>';
    if (!empty($r['ramadan']['days'])) {
        // 3.31.191 (owner): written by the plugin, so it shows even when the words are withheld.
        /* translators: %d: Ramadan working days in the period */
        echo '<p class="wfo-ai-rm-note">' . Icons::svg('sun', 14, 2) . ' ' . esc_html(sprintf(_n('The period has %d Ramadan working day: lateness and early leave on it are counted from the Ramadan hours, where they apply.', 'The period has %d Ramadan working days: lateness and early leave on them are counted from the Ramadan hours, where they apply.', (int) $r['ramadan']['days'], 'workforce-one'), (int) $r['ramadan']['days'])) . '</p>';
    }
    // What the numbers mean, with the full table.
    $defs = [];
    if ($m === 'commitment_rate') $defs[] = __('Commitment = days on time out of the days they had to come. Late and absent days lower it; leave is not counted.', 'workforce-one');
    if ($q_name === 'requests_overdue') {
        $defs[] = __('Overdue = waiting longer than the step allows, as in My approvals. Early-leave requests and older requests with no approval path are never overdue.', 'workforce-one');
        $nd = (int) ($r['totals']['waiting_without_deadline'] ?? 0);
        /* translators: %d: requests */
        if ($nd) $defs[] = sprintf(_n('%d more request is waiting with no deadline.', '%d more requests are waiting with no deadline.', $nd, 'workforce-one'), $nd);
    } elseif ($q_name === 'schedule_people') $defs[] = __('Days not planned yet count as "Not set".', 'workforce-one');
    elseif ($q_name === 'schedule_vs_attendance') $defs[] = !empty($groq) ? __('Sign-in places and times stay inside the plugin.', 'workforce-one') : __('Sign-in places and times are read inside the plugin only and never sent to Google.', 'workforce-one');
    elseif ($q_name === 'schedule_changes') $defs[] = __('Any change after the week became final counts, even one an administrator made.', 'workforce-one');
    $rname = ['Leave & Balances' => __('Leave & Balances', 'workforce-one'), 'Requests' => __('Requests report', 'workforce-one'), 'Schedule' => __('Schedule', 'workforce-one')][$r['report'] ?? ''] ?? __('Attendance Summary', 'workforce-one');
    $foot = [$rname];
    /* translators: 1: rows shown, 2: rows in all */
    if (in_array($r['kind'] ?? '', ['people', 'groups', 'list', 'trend'], true)) $foot[] = sprintf(/* translators: 1: rows shown, 2: all rows */ __('%1$d of %2$d', 'workforce-one'), count((array) $r['rows']), (int) $r['rows_total']);
    ?>
    <details class="wfo-ai-all"><summary><?php esc_html_e('All the figures', 'workforce-one'); ?></summary>
        <?php $table($r, $plan); foreach ($defs as $x) echo '<p class="wfo-ai-note">' . esc_html($x) . '</p>'; ?>
        <div class="wfo-ai-foot"><span><?php echo esc_html(implode($sep, $foot)); ?></span><?php if ((string) ($c['link'] ?? '') !== ''): ?><a href="<?php echo esc_url((string) $c['link']); ?>"><?php echo esc_html(!in_array($r['report'] ?? '', ['Requests', 'Schedule'], true) ? __('Open in Reports', 'workforce-one') : ($r['report'] === 'Requests' ? __('Open Requests', 'workforce-one') : __('Open the week in Attendance', 'workforce-one'))); ?></a><?php endif; ?></div>
    </details>
    <?php if (!empty($c['follow'])): ?><div class="wfo-ai-next" role="group" aria-label="<?php esc_attr_e('Ask next', 'workforce-one'); ?>"><?php foreach ((array) $c['follow'] as $k => $w): ?><button type="submit" form="wfo-ai-quick" class="wfo-ai-chip" name="follow" value="<?php echo esc_attr($k . '|' . (string) $c['ref']); ?>" data-ai-send><?php echo esc_html((string) $w); ?></button><?php endforeach; ?></div><?php endif; ?>
</div>
