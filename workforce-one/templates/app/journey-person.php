<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: Employee journey (3.31.222; the leaving and this look: 3.31.224): one person on the road. The one thing to do, their steps, and folded
 * under them what HR may change.
 *
 * @var array<string,mixed> $me
 * @var array<string,mixed> $road                 journey_for_me()
 * @var array<string,mixed> $next                 journey_next()
 * @var array{rows:list<array{0:string,1:string}>,note:string}|null $money   of a leaving: the advance and the leave balance
 * @var int $team                                 of a leaving, for HR: how many people have them as their manager
 * @var string $staff_url                         Employees in wp-admin; '' = not theirs
 * @var list<array{what:string,details:string,by:string,at:string}> $log
 * @var array<string,bool> $may
 * @var callable|null $add_link
 * @var list<string> $people                      to say who it is, and who their manager is
 * @var array<int,string> $departments
 * @var array<string,mixed> $typed               what was typed in "Edit their details" when it could not be saved; [] = nothing
 * @var string $min
 * @var string $max
 * @var int $keep                                months someone who declined is kept
 * @var string $post_url
 * @var string $home_url
 * @var array<string,string> $owners
 * @var callable $day
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$tab = '';
$from = 'person';
$say_who = true;
$remind = $road['full'] && $road['status'] === 'open';
$id = (int) $road['id'];
$leave = $road['kind'] === 'leave';
$pips = true;
$live = $road['status'] === 'open';
$hidden = function ($action) use ($id) { echo '<input type="hidden" name="action" value="ews_journey_' . esc_attr($action) . '"><input type="hidden" name="road" value="' . (int) $id . '">'; wp_nonce_field('ews_journey_' . $action . '_' . $id, '_wpnonce', false); };
$open = $closed = [];
foreach ($road['steps'] as $s) if ($s['state'] === 'open') $open[] = $s; else $closed[] = $s;
?>
<div class="wfo-jr">
    <a class="jr-back" href="<?php echo esc_url($home_url); ?>"><?php echo Icons::svg('chevron', 16, 2.2); ?><?php esc_html_e('The road', 'workforce-one'); ?></a>
    <?php include __DIR__ . '/journey-top.php'; ?>
    <?php if ($road['review'] || ($live && ($road['open'] || !$road['full']))): include __DIR__ . '/journey-next.php'; else:
        $over = ['title' => __('Everything is done.', 'workforce-one'), 'text' => ''];
        if ($live) $over['title'] = $leave ? __('Every step is done.', 'workforce-one') : __('Everything is ready for their first day.', 'workforce-one');
        elseif ($road['outcome'] === 'declined') $over = ['title' => __('They declined', 'workforce-one'), 'text' => sprintf(/* translators: %d: months */ _n('This is deleted %d month after that.', 'This is deleted %d months after that.', $keep, 'workforce-one'), $keep)];
        elseif ($road['outcome'] === 'stayed') $over = ['title' => __('They are staying', 'workforce-one'), 'text' => sprintf(/* translators: %d: months */ _n('Nobody is asked for anything. This is deleted %d month after that; until then only HR sees it.', 'Nobody is asked for anything. This is deleted %d months after that; until then only HR sees it.', $keep, 'workforce-one'), $keep)];
        elseif ($road['outcome'] === 'back') $over = ['title' => __('Active again in Employees', 'workforce-one'), 'text' => __('The leaving ended with it. Write a last day again if they are leaving after all.', 'workforce-one')];
        elseif ($road['status'] === 'cancelled') $over = ['title' => __('They left before the end.', 'workforce-one'), 'text' => '']; ?>
    <section class="jr-hero is-ok" aria-labelledby="jr-over"><p class="jr-who"><bdi><?php echo esc_html($road['name']); ?></bdi> · <?php echo esc_html($day($road['anchor'])); ?></p><h2 id="jr-over"><?php echo esc_html($over['title']); ?></h2><?php if ($over['text'] !== ''): ?><p><?php echo esc_html($over['text']); ?></p><?php endif; ?><?php if ($road['hr'] && (string) $road['row']->reason !== ''): ?><p dir="auto"><?php echo esc_html((string) $road['row']->reason); ?></p><?php endif; ?>
        <?php if ($may['reopen']): ?><div class="jr-do"><form method="post" action="<?php echo esc_url($post_url); ?>"><?php $hidden('reopen'); ?><button class="jr-go" type="submit"><?php esc_html_e('They are coming after all', 'workforce-one'); ?></button></form></div><?php endif; ?></section>
    <?php endif; ?>

    <section class="jr-part" aria-labelledby="jr-name">
        <div class="jr-head"><span class="jr-av is-<?php echo (int) $road['tone']; ?>" aria-hidden="true"><?php echo esc_html($road['initials']); ?></span><div><h2 id="jr-name" dir="auto"><?php echo esc_html($road['name']); ?></h2><small><?php echo esc_html(implode(' · ', array_filter([$road['job'], $road['dept'], $road['manager_name'] !== '' ? sprintf(/* translators: %s: a name */ __('Manager: %s', 'workforce-one'), $road['manager_name']) : '', $road['substitute_name'] !== '' ? sprintf(/* translators: %s: a name */ __('Substitute: %s', 'workforce-one'), $road['substitute_name']) : '']))); ?></small></div></div>
        <?php if ($road['review'] && $road['hr'] && (string) $road['row']->reason !== ''): ?><p class="jr-hint" dir="auto"><?php echo esc_html((string) $road['row']->reason); ?></p><?php endif; ?>
        <h3><?php echo $road['full'] ? esc_html__('Steps', 'workforce-one') : esc_html__('Your steps', 'workforce-one'); ?></h3>
        <?php if ($open && $live): ?><ul class="jr-steps"><?php foreach ($open as $s) include __DIR__ . '/journey-step.php'; ?></ul><?php elseif (!$closed): ?><p class="jr-none"><?php esc_html_e('Nothing now', 'workforce-one'); ?></p><?php endif; ?>
        <?php if ($closed): ?><details class="jr-fold"<?php echo $road['review'] ? ' open' : ''; ?>><summary><?php echo esc_html(sprintf(/* translators: %d: steps */ __('Done (%d)', 'workforce-one'), count($closed))); ?></summary><ul class="jr-steps"><?php foreach ($closed as $s) include __DIR__ . '/journey-step.php'; ?></ul></details><?php endif; ?>
        <?php include __DIR__ . '/journey-money.php'; ?>
        <?php if ($team): ?><p class="jr-row"><span><?php echo esc_html(sprintf(/* translators: %d: people */ _n('%d person has them as their manager, and needs another one', '%d people have them as their manager, and need another one', $team, 'workforce-one'), $team)); ?></span><?php if ($staff_url !== ''): ?><a href="<?php echo esc_url($staff_url); ?>"><?php esc_html_e('Employees', 'workforce-one'); ?></a><?php endif; ?></p><?php endif; ?>
        <?php if ($may['add']): $line = null; $names = $departments; $departments = null; /* no "For" here; the names are for "Edit their details" below */ ?>
        <details class="jr-fold"><summary><?php esc_html_e('A step more, for them only', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-form"><?php $hidden('add'); include __DIR__ . '/journey-line.php'; $departments = $names; ?><button class="jr-gh" type="submit"><?php esc_html_e('Add the step', 'workforce-one'); ?></button></form></details>
        <?php endif; ?>
        <?php $can = $may['skip'] ? array_filter($open, function ($s) { return $s['system'] === ''; }) : []; if ($can): ?>
        <details class="jr-fold"><summary><?php esc_html_e('A step they do not need', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-form"><?php $hidden('skip'); ?>
            <label><?php esc_html_e('The step', 'workforce-one'); ?><select name="step"><?php foreach ($can as $s): ?><option value="<?php echo (int) $s['id']; ?>"><?php echo esc_html($s['title']); ?></option><?php endforeach; ?></select></label><label><?php esc_html_e('Why? (HR and their manager see it)', 'workforce-one'); ?><input name="reason" maxlength="300" required autocomplete="off"></label><button class="jr-gh" type="submit"><?php esc_html_e('Mark as not needed', 'workforce-one'); ?></button></form></details>
        <?php endif; ?>
        <?php if ($may['told'] && $next['do'] !== 'told'): ?>
        <details class="jr-fold"><summary><?php esc_html_e('They have been told', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-line"><?php $hidden('told'); ?><p class="jr-hint"><?php esc_html_e('IT, payroll and the person get their steps after this. Until then HR has them.', 'workforce-one'); ?></p><button class="jr-gh" type="submit"><?php esc_html_e('They have been told', 'workforce-one'); ?></button></form></details>
        <?php endif; ?>
        <?php if ($may['day']): ?>
        <details class="jr-fold"><summary><?php echo $leave ? esc_html__('Change the last day', 'workforce-one') : esc_html__('Change the first day', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-line"><?php $hidden('day'); ?><input type="hidden" name="rev" value="<?php echo (int) $road['row']->rev; ?>">
            <label><?php echo $leave ? esc_html__('Last day', 'workforce-one') : esc_html__('First day', 'workforce-one'); ?><input type="date" name="first_day" required value="<?php echo esc_attr($road['anchor']); ?>" min="<?php echo esc_attr($min); ?>" max="<?php echo esc_attr($max); ?>"></label><button class="jr-gh" type="submit"><?php esc_html_e('Move everything', 'workforce-one'); ?></button><p class="jr-hint"><?php echo esc_html(!$leave && $road['employee'] ? __('Every open step moves with it, and their hiring date is changed too.', 'workforce-one') : __('Every open step moves with it.', 'workforce-one')); ?></p></form></details>
        <?php endif; ?>
        <?php if ($may['details']): $was = $typed + ['name' => $road['name'], 'job_title' => $road['job'], 'department_id' => $road['dept_id'], 'manager_ref' => $road['manager'] ? \WorkforceOne\Support\Picker::label($road['manager_name'], (int) $road['manager']) : '']; ?>
        <details class="jr-fold"<?php echo $typed ? ' open' : ''; ?>><summary><?php esc_html_e('Edit their details', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-form"><?php $hidden('details'); ?><input type="hidden" name="rev" value="<?php echo (int) $road['row']->rev; ?>">
            <label><?php esc_html_e('Name', 'workforce-one'); ?><input name="name" maxlength="120" required autocomplete="off" value="<?php echo esc_attr($was['name']); ?>"></label>
            <label><?php esc_html_e('Job title', 'workforce-one'); ?><input name="job_title" maxlength="120" autocomplete="off" value="<?php echo esc_attr($was['job_title']); ?>"></label>
            <label><?php esc_html_e('Department', 'workforce-one'); ?><select name="department_id"><option value="0"><?php esc_html_e('No department', 'workforce-one'); ?></option><?php if ($road['dept_id'] && !isset($departments[$road['dept_id']])): ?><option value="<?php echo (int) $road['dept_id']; ?>" <?php selected((int) $was['department_id'], (int) $road['dept_id']); ?>><?php esc_html_e('a department that is gone', 'workforce-one'); ?></option><?php endif; ?><?php foreach ($departments as $d => $n): ?><option value="<?php echo (int) $d; ?>" <?php selected((int) $was['department_id'], (int) $d); ?>><?php echo esc_html($n); ?></option><?php endforeach; ?></select></label>
            <label><?php esc_html_e('Their manager', 'workforce-one'); ?><input name="manager_ref" list="jr-people" autocomplete="off" value="<?php echo esc_attr($was['manager_ref']); ?>" placeholder="<?php esc_attr_e('Type a name, then choose it', 'workforce-one'); ?>"></label>
            <p class="is-wide jr-hint"><?php esc_html_e('A new manager is told of their steps. A new department adds its own steps; those there already stay, and you can mark what is not needed.', 'workforce-one'); ?></p>
            <button class="jr-gh" type="submit"><?php esc_html_e('Save', 'workforce-one'); ?></button></form></details>
        <datalist id="jr-people"><?php foreach ($people as $p): ?><option value="<?php echo esc_attr($p); ?>"></option><?php endforeach; ?></datalist>
        <?php endif; ?>
        <?php if ($may['link']): ?>
        <details class="jr-fold"><summary><?php esc_html_e('They were added to Employees already', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-line"><?php $hidden('link'); ?>
            <label><?php esc_html_e('Employee', 'workforce-one'); ?><input name="employee_ref" list="jr-people" required autocomplete="off" placeholder="<?php esc_attr_e('Type a name, then choose it', 'workforce-one'); ?>"></label><button class="jr-gh" type="submit"><?php esc_html_e('This is them', 'workforce-one'); ?></button></form></details>
        <?php endif; ?>
        <?php if ($may['unlink']): ?>
        <details class="jr-fold"><summary><?php esc_html_e('This is not them', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-line"><?php $hidden('unlink'); ?><p class="jr-hint"><?php esc_html_e('If the wrong person was chosen from Employees. Nothing changes in Employees; "Add them to Employees" is open again.', 'workforce-one'); ?></p><button class="jr-gh" type="submit"><?php esc_html_e('Take it back', 'workforce-one'); ?></button></form></details>
        <?php endif; ?>
        <?php if ($may['decline']): ?>
        <details class="jr-fold is-bad"><summary><?php esc_html_e('They declined', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-line"><?php $hidden('decline'); ?>
            <label><?php esc_html_e('Why? (only HR sees it)', 'workforce-one'); ?><input name="reason" maxlength="300" autocomplete="off"></label><button class="jr-gh is-bad" type="submit"><?php esc_html_e('Take them off the road', 'workforce-one'); ?></button><p class="jr-hint"><?php echo esc_html(sprintf(/* translators: %d: months */ _n('Nobody is asked for anything any more. Kept %d month, then deleted.', 'Nobody is asked for anything any more. Kept %d months, then deleted.', $keep, 'workforce-one'), $keep)); ?></p></form></details>
        <?php elseif ($road['hr'] && $live && !$leave && $road['employee']): ?><p class="jr-hint"><?php esc_html_e('If they do not come after all, archive them in Employees: the road ends with that.', 'workforce-one'); ?></p><?php endif; ?>
        <?php if ($may['stay']): ?>
        <details class="jr-fold is-bad"><summary><?php esc_html_e('They are staying', 'workforce-one'); ?></summary><form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-line"><?php $hidden('stay'); ?><input type="hidden" name="rev" value="<?php echo (int) $road['row']->rev; ?>">
            <label><?php esc_html_e('Why? (only HR sees it)', 'workforce-one'); ?><input name="reason" maxlength="300" autocomplete="off"></label><button class="jr-gh is-bad" type="submit"><?php esc_html_e('Take the leaving back', 'workforce-one'); ?></button><p class="jr-hint"><?php esc_html_e('The steps are gone for everyone. Whoever was asked for one, or finished one, gets a message, without a name.', 'workforce-one'); ?></p></form></details>
        <?php endif; ?>
        <?php if ($log): ?><details class="jr-fold"><summary><?php esc_html_e('What happened', 'workforce-one'); ?></summary><ol class="jr-log"><?php foreach ($log as $l): ?><li><b><?php echo esc_html($l['what']); ?></b><?php if ($l['details'] !== ''): ?> <bdi><?php echo esc_html($l['details']); ?></bdi><?php endif; ?><small><bdi><?php echo esc_html($l['by']); ?></bdi> · <?php echo esc_html($l['at']); ?></small></li><?php endforeach; ?></ol></details><?php endif; ?>
    </section>
</div>
