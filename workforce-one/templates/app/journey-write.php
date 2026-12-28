<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * Employee app: Employee journey (3.31.224): the page to write someone new, or a last day. HR only. What was typed comes back when it has to be corrected.
 *
 * @var bool $bye                          a last day; else someone new
 * @var array<string,mixed> $typed
 * @var string $token
 * @var array<int,string> $departments
 * @var list<string> $people
 * @var string $min
 * @var string $max
 * @var string $first                      the day suggested
 * @var array{hr:bool,list:bool} $missing  what must be there first
 * @var string $write_url                  where it is written
 * @var string $home_url
 * @var string $post_url
 * @var string $today
 */
if (!defined('ABSPATH')) exit;
use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup
$tab = '';
$was = $typed + ['form' => '', 'name' => '', 'first_day' => '', 'job_title' => '', 'department_id' => 0, 'manager_ref' => '', 'employee_ref' => '', 'last_day' => '', 'told' => false];
$known = $was['form'] === 'known';
$pick = __('Type a name, then choose it', 'workforce-one');
?>
<div class="wfo-jr is-narrow">
    <a class="jr-back" href="<?php echo esc_url($home_url); ?>"><?php echo Icons::svg('chevron', 16, 2.2); ?><?php esc_html_e('The road', 'workforce-one'); ?></a>
    <?php include __DIR__ . '/journey-top.php'; ?>
    <?php if ($missing['hr'] || $missing['list']): ?>
    <section class="jr-hero is-ask"><h2><?php esc_html_e('Before the first one', 'workforce-one'); ?></h2><p><?php echo esc_html($missing['hr'] ? __('Say who HR is: steps without anyone go to them. Then write the list of steps, once for everyone.', 'workforce-one') : ($bye ? __('Write the steps of a leaving, once for everyone. You can start from a suggested list.', 'workforce-one') : __('Write the list of steps, once for everyone. You can start from a suggested one.', 'workforce-one'))); ?></p><div class="jr-do"><a class="jr-go" href="<?php echo esc_url($write_url); ?>"><?php esc_html_e('Lists and people', 'workforce-one'); ?></a></div></section>
    <?php elseif ($bye): ?>
    <form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-write" id="wfo-jr-bye"><input type="hidden" name="action" value="ews_journey_leave"><input type="hidden" name="token" value="<?php echo esc_attr($token); ?>"><?php wp_nonce_field('ews_journey_leave', '_wpnonce', false); ?>
        <label><?php esc_html_e('Who is leaving?', 'workforce-one'); ?><input name="employee_ref" list="jr-people" required autocomplete="off" value="<?php echo esc_attr($was['employee_ref']); ?>" placeholder="<?php echo esc_attr($pick); ?>"></label>
        <label><?php esc_html_e('Their last day', 'workforce-one'); ?><input type="date" name="last_day" required value="<?php echo esc_attr($was['last_day'] !== '' ? $was['last_day'] : $first); ?>" min="<?php echo esc_attr($min); ?>" max="<?php echo esc_attr($max); ?>"></label>
        <fieldset class="jr-pick"><legend><?php esc_html_e('Do they know?', 'workforce-one'); ?></legend>
            <label><input type="radio" name="told" value="" <?php checked(!$was['told']); ?>><span><b><?php esc_html_e('No, not yet', 'workforce-one'); ?></b><small><?php esc_html_e('Only HR and their manager will know', 'workforce-one'); ?></small></span></label>
            <label><input type="radio" name="told" value="1" <?php checked((bool) $was['told']); ?>><span><b><?php esc_html_e('Yes, they know', 'workforce-one'); ?></b><small><?php esc_html_e('Everyone gets their steps now', 'workforce-one'); ?></small></span></label></fieldset>
        <button class="jr-go" type="submit"><?php esc_html_e('Open the steps', 'workforce-one'); ?></button>
        <p class="jr-hint"><?php esc_html_e('Nothing changes in their attendance, pay or account. On the last day HR presses the archiving.', 'workforce-one'); ?></p></form>
    <?php else: ?>
    <form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-write" id="wfo-jr-new"><input type="hidden" name="action" value="ews_journey_open"><input type="hidden" name="token" value="<?php echo esc_attr($token); ?>"><?php wp_nonce_field('ews_journey_open', '_wpnonce', false); ?>
        <label><?php esc_html_e('Name', 'workforce-one'); ?><input name="name" maxlength="120" required autocomplete="off" value="<?php echo esc_attr($was['name']); ?>"></label>
        <label><?php esc_html_e('First day', 'workforce-one'); ?><input type="date" name="first_day" required value="<?php echo esc_attr($was['form'] === 'new' ? $was['first_day'] : $first); ?>" min="<?php echo esc_attr($min); ?>" max="<?php echo esc_attr($max); ?>"></label>
        <label><?php esc_html_e('Job title', 'workforce-one'); ?><input name="job_title" maxlength="120" autocomplete="off" value="<?php echo esc_attr($was['job_title']); ?>"></label>
        <label><?php esc_html_e('Department', 'workforce-one'); ?><select name="department_id"><option value="0"><?php esc_html_e('No department', 'workforce-one'); ?></option><?php foreach ($departments as $id => $n): ?><option value="<?php echo (int) $id; ?>" <?php selected((int) $was['department_id'], (int) $id); ?>><?php echo esc_html($n); ?></option><?php endforeach; ?></select></label>
        <label><?php esc_html_e('Their manager', 'workforce-one'); ?><input name="manager_ref" list="jr-people" autocomplete="off" value="<?php echo esc_attr($was['manager_ref']); ?>" placeholder="<?php echo esc_attr($pick); ?>"></label>
        <button class="jr-go" type="submit"><?php esc_html_e('Put them on the road', 'workforce-one'); ?></button>
        <p class="jr-hint"><?php esc_html_e('They count nowhere in attendance or payroll until you add them to Employees, which is one of the steps.', 'workforce-one'); ?></p></form>
    <section class="jr-part"><details class="jr-fold"<?php echo $known ? ' open' : ''; ?>><summary><?php esc_html_e('They are in Employees already', 'workforce-one'); ?></summary>
        <form method="post" action="<?php echo esc_url($post_url); ?>" class="jr-form"><input type="hidden" name="action" value="ews_journey_open"><input type="hidden" name="token" value="<?php echo esc_attr(wp_generate_uuid4()); ?>"><?php wp_nonce_field('ews_journey_open', '_wpnonce', false); ?>
            <label><?php esc_html_e('Employee', 'workforce-one'); ?><input name="employee_ref" list="jr-people" required autocomplete="off" value="<?php echo esc_attr($known ? $was['employee_ref'] : ''); ?>" placeholder="<?php echo esc_attr($pick); ?>"></label>
            <label><?php esc_html_e('First day', 'workforce-one'); ?><input type="date" name="first_day" value="<?php echo esc_attr($known ? $was['first_day'] : ''); ?>" min="<?php echo esc_attr($min); ?>" max="<?php echo esc_attr($max); ?>"></label>
            <p class="is-wide jr-hint"><?php esc_html_e('Leave the day empty to use their hiring date.', 'workforce-one'); ?></p>
            <button class="jr-gh" type="submit"><?php esc_html_e('Put them on the road', 'workforce-one'); ?></button></form></details></section>
    <?php endif; ?>
    <datalist id="jr-people"><?php foreach ($people as $p): ?><option value="<?php echo esc_attr($p); ?>"></option><?php endforeach; ?></datalist>
</div>
