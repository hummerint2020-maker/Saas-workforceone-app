<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: Employee journey (3.31.222, docs/tasks/employee-journey.md; mockup docs/mockups/employee-journey/): everyone on the road, and
 * under it what is asked of whoever looks. Works without a script: every button is a form.
 *
 * @var array<string,mixed> $me
 * @var array<string,list<array<string,mixed>>> $stations  before, week => people
 * @var int|null $at_work                                   how many work here (HR only)
 * @var array<string,list<array<string,mixed>>> $mine      late, today, soon, later => steps
 * @var list<array<string,mixed>> $others                  with someone else, due in the next two weeks
 * @var array<string,array{open:int,late:int}> $where      by who has it (HR only)
 * @var array<string,mixed>|null $form                     adding someone (HR only)
 * @var array{hr:bool,list:bool} $missing                  what must be there before the first one
 * @var callable|null $add_link                            a step => Add employee, filled from it; null: they may not
 * @var string $post_url
 * @var string $lists_url
 * @var array<string,string> $owners
 * @var callable $day
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$tab = 'road';
$from = 'home';
$say_who = false;
$names = ['before' => __('Before the first day', 'workforce-one'), 'week' => __('The first days', 'workforce-one')];
$groups = ['late' => __('Late', 'workforce-one'), 'today' => __('Today', 'workforce-one'), 'soon' => __('The next two weeks', 'workforce-one')];
$due = count($mine['late']) + count($mine['today']) + count($mine['soon']);
$most = 60;   // at a time: the rest are on each person's page
$rest = function ($n) use ($most) { if ($n > $most) echo '<p class="jr-hint">' . esc_html(sprintf(/* translators: %d: how many more */ __('and %d more', 'workforce-one'), $n - $most)) . '</p>'; };
$person = function (array $p) use ($day) {
    $of = $p['open'] + $p['done']; ?>
    <li><a class="jr-p<?php echo $p['late'] ? ' is-late' : ''; ?>" href="<?php echo esc_url($p['url']); ?>"><span class="jr-av is-<?php echo (int) $p['tone']; ?>" aria-hidden="true"><?php echo esc_html($p['initials']); ?></span><span><b dir="auto"><?php echo esc_html($p['name']); ?></b><small><?php echo esc_html($day($p['anchor']) . ' · ' . sprintf(/* translators: 1: steps done, 2: steps in all */ __('%1$d of %2$d done', 'workforce-one'), $p['done'], $of)); ?><?php if ($p['late']): ?> · <em class="is-bad"><?php echo esc_html(sprintf(/* translators: %d: steps */ _n('%d late', '%d late', $p['late'], 'workforce-one'), $p['late'])); ?></em><?php endif; ?></small></span></a></li>
<?php };
?>
<div class="wfo-jr">
    <?php include __DIR__ . '/journey-top.php'; ?>
    <?php if ($missing['hr'] || $missing['list']): ?>
    <div class="jr-card jr-first"><h2><?php esc_html_e('Before the first one', 'workforce-one'); ?></h2><p><?php echo esc_html($missing['hr'] ? __('Say who HR is: steps without anyone go to them. Then write the list of steps, once for everyone.', 'workforce-one') : __('Write the list of steps, once for everyone. You can start from a suggested one.', 'workforce-one')); ?></p><a class="jr-pri" href="<?php echo esc_url($lists_url); ?>"><?php esc_html_e('Lists and people', 'workforce-one'); ?></a></div>
    <?php endif; ?>

    <section class="jr-road" aria-label="<?php esc_attr_e('The road', 'workforce-one'); ?>">
        <?php foreach ($names as $k => $label): $list = $stations[$k]; ?>
        <div class="jr-st"><h2><span class="jr-dot"><?php echo esc_html(number_format_i18n(count($list))); ?></span><?php echo esc_html($label); ?></h2>
            <?php if ($list): ?><ul class="jr-people"><?php foreach (array_slice($list, 0, 8) as $p) $person($p); ?></ul>
            <?php if (count($list) > 8): ?><details class="jr-rest"><summary><?php echo esc_html(sprintf(/* translators: %d: people */ __('and %d more', 'workforce-one'), count($list) - 8)); ?></summary><ul class="jr-people"><?php foreach (array_slice($list, 8) as $p) $person($p); ?></ul></details><?php endif; ?>
            <?php else: ?><p class="jr-none"><?php esc_html_e('Nobody now', 'workforce-one'); ?></p><?php endif; ?></div>
        <?php endforeach; ?>
        <?php if ($at_work !== null): ?><div class="jr-st is-end"><h2><span class="jr-dot"><?php echo Icons::svg('people', 22, 2); ?></span><?php esc_html_e('At work', 'workforce-one'); ?></h2><p class="jr-none"><?php echo esc_html(sprintf(/* translators: %s: how many people */ _n('%s person', '%s people', $at_work, 'workforce-one'), number_format_i18n($at_work))); ?></p></div><?php endif; ?>
    </section>

    <?php if ($form && !$missing['hr'] && !$missing['list']): $was = $form['typed'] + ['form' => '', 'name' => '', 'first_day' => '', 'job_title' => '', 'department_id' => 0, 'manager_ref' => '', 'employee_ref' => '']; $known = $was['form'] === 'known'; /* what was typed when it could not be saved */ ?>
    <details class="jr-card jr-new" id="wfo-jr-new"<?php echo $was['form'] !== '' ? ' open' : ''; ?>><summary><?php echo Icons::svg('plus', 18, 2.4); ?><?php esc_html_e('Someone new', 'workforce-one'); ?></summary>
        <form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-form"><input type="hidden" name="action" value="ews_journey_open"><input type="hidden" name="token" value="<?php echo esc_attr($form['token']); ?>"><?php wp_nonce_field('ews_journey_open', '_wpnonce', false); ?>
            <label><?php esc_html_e('Name', 'workforce-one'); ?><input name="name" maxlength="120" required autocomplete="off" value="<?php echo esc_attr($was['name']); ?>"></label>
            <label><?php esc_html_e('First day', 'workforce-one'); ?><input type="date" name="first_day" required value="<?php echo esc_attr($was['form'] === 'new' ? $was['first_day'] : $form['first']); ?>" min="<?php echo esc_attr($form['min']); ?>" max="<?php echo esc_attr($form['max']); ?>"></label>
            <label><?php esc_html_e('Job title', 'workforce-one'); ?><input name="job_title" maxlength="120" autocomplete="off" value="<?php echo esc_attr($was['job_title']); ?>"></label>
            <label><?php esc_html_e('Department', 'workforce-one'); ?><select name="department_id"><option value="0"><?php esc_html_e('No department', 'workforce-one'); ?></option><?php foreach ($form['departments'] as $id => $n): ?><option value="<?php echo (int) $id; ?>" <?php selected((int) $was['department_id'], (int) $id); ?>><?php echo esc_html($n); ?></option><?php endforeach; ?></select></label>
            <label class="is-wide"><?php esc_html_e('Their manager', 'workforce-one'); ?><input name="manager_ref" list="jr-people" autocomplete="off" value="<?php echo esc_attr($was['manager_ref']); ?>" placeholder="<?php esc_attr_e('Type a name, then choose it', 'workforce-one'); ?>"></label>
            <p class="is-wide jr-hint"><?php esc_html_e('They count nowhere in attendance or payroll until you add them to Employees, which is one of the steps.', 'workforce-one'); ?></p>
            <button class="jr-pri" type="submit"><?php esc_html_e('Put them on the road', 'workforce-one'); ?></button></form>
        <details class="jr-more"<?php echo $known ? ' open' : ''; ?>><summary><?php esc_html_e('They are in Employees already', 'workforce-one'); ?></summary>
        <form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-form"><input type="hidden" name="action" value="ews_journey_open"><input type="hidden" name="token" value="<?php echo esc_attr(wp_generate_uuid4()); ?>"><?php wp_nonce_field('ews_journey_open', '_wpnonce', false); ?>
            <label><?php esc_html_e('Employee', 'workforce-one'); ?><input name="employee_ref" list="jr-people" required autocomplete="off" value="<?php echo esc_attr($was['employee_ref']); ?>" placeholder="<?php esc_attr_e('Type a name, then choose it', 'workforce-one'); ?>"></label>
            <label><?php esc_html_e('First day', 'workforce-one'); ?><input type="date" name="first_day" value="<?php echo esc_attr($known ? $was['first_day'] : ''); ?>" min="<?php echo esc_attr($form['min']); ?>" max="<?php echo esc_attr($form['max']); ?>"></label>
            <p class="is-wide jr-hint"><?php esc_html_e('Leave the day empty to use their hiring date.', 'workforce-one'); ?></p>
            <button class="jr-gh" type="submit"><?php esc_html_e('Put them on the road', 'workforce-one'); ?></button></form></details>
        <datalist id="jr-people"><?php foreach ($form['people'] as $p): ?><option value="<?php echo esc_attr($p); ?>"></option><?php endforeach; ?></datalist>
    </details>
    <?php endif; ?>

    <div class="jr-two">
        <section class="jr-card" aria-labelledby="jr-mine"><h2 id="jr-mine"><?php esc_html_e('What you have to do', 'workforce-one'); ?> <i><?php echo esc_html(number_format_i18n($due)); ?></i></h2>
            <?php foreach ($groups as $k => $l): if (!$mine[$k]) continue; ?><h3 class="is-<?php echo esc_attr($k); ?>"><?php echo esc_html($l); ?></h3><ul class="jr-steps"><?php foreach (array_slice($mine[$k], 0, $most) as $s) { $remind = false; include __DIR__ . '/journey-step.php'; } ?></ul><?php $rest(count($mine[$k])); ?><?php endforeach; ?>
            <?php if (!$due): ?><p class="jr-none"><?php esc_html_e('Nothing is waiting for you now.', 'workforce-one'); ?></p><?php endif; ?>
            <?php if ($mine['later']): ?><details class="jr-rest"><summary><?php echo esc_html(sprintf(/* translators: %d: steps */ _n('%d more after that', '%d more after that', count($mine['later']), 'workforce-one'), count($mine['later']))); ?></summary><ul class="jr-steps"><?php foreach (array_slice($mine['later'], 0, $most) as $s) { $remind = false; include __DIR__ . '/journey-step.php'; } ?></ul><?php $rest(count($mine['later'])); ?></details><?php endif; ?>
        </section>
        <?php if ($others || $where): ?>
        <section class="jr-card" aria-labelledby="jr-others"><h2 id="jr-others"><?php esc_html_e('With others', 'workforce-one'); ?> <i><?php echo esc_html(number_format_i18n(count($others))); ?></i></h2>
            <?php if ($me['hr'] && $where): ?><ul class="jr-where"><?php foreach ($owners as $k => $n): if (empty($where[$k])) continue; ?><li><b><?php echo esc_html($n); ?></b><span><?php echo esc_html(sprintf(/* translators: %d: steps */ __('%d open', 'workforce-one'), $where[$k]['open'])); ?><?php if ($where[$k]['late']): ?> · <em class="is-bad"><?php echo esc_html(sprintf(/* translators: %d: steps */ _n('%d late', '%d late', $where[$k]['late'], 'workforce-one'), $where[$k]['late'])); ?></em><?php endif; ?></span></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if ($others): ?><ul class="jr-steps"><?php foreach (array_slice($others, 0, $most) as $s) { $remind = true; include __DIR__ . '/journey-step.php'; } ?></ul><?php $rest(count($others)); ?><?php else: ?><p class="jr-none"><?php esc_html_e('Nothing due with others in the next two weeks.', 'workforce-one'); ?></p><?php endif; ?>
        </section>
        <?php endif; ?>
    </div>
</div>
