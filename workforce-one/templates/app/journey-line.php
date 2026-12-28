<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside another one, so its variables are local to that call
/**
 * Employee app: Employee journey (3.31.222): the fields of a step: what, who, when, and on the list also for which department.
 *
 * @var array<string,mixed>|null $line             the one being changed; null = a new one
 * @var array<int,string>|null $departments        null = not asked (a step for one person)
 * @var array<string,string> $owners
 * @var string|null $kind                         leave: counted from the last day (on a person's page: $leave)
 */
if (!defined('ABSPATH')) exit;
$bye = ($kind ?? '') === 'leave' || !empty($leave);
$off = $line['offset'] ?? 0;
$side = $line === null ? 'before' : ($off < 0 ? 'before' : ($off ? 'after' : 'on'));
?>
<label class="is-wide"><?php esc_html_e('The step', 'workforce-one'); ?><input name="title" maxlength="120" required autocomplete="off" value="<?php echo esc_attr($line['title'] ?? ''); ?>"></label>
<label><?php esc_html_e('Who does it', 'workforce-one'); ?><select name="owner"><?php foreach ($owners as $k => $n): ?><option value="<?php echo esc_attr($k); ?>" <?php selected($line['owner'] ?? 'hr', $k); ?>><?php echo esc_html($n); ?></option><?php endforeach; ?></select></label>
<fieldset class="jr-when"><legend><?php esc_html_e('When', 'workforce-one'); ?></legend><input type="number" name="days" min="0" max="60" value="<?php echo (int) ($line === null ? 1 : abs($off)); ?>" aria-label="<?php esc_attr_e('Working days', 'workforce-one'); ?>"><select name="side" aria-label="<?php $bye ? esc_attr_e('Before or after the last day', 'workforce-one') : esc_attr_e('Before or after the first day', 'workforce-one'); ?>"><option value="before" <?php selected($side, 'before'); ?>><?php $bye ? esc_html_e('working days before the last day', 'workforce-one') : esc_html_e('working days before the first day', 'workforce-one'); ?></option><option value="on" <?php selected($side, 'on'); ?>><?php $bye ? esc_html_e('on the last day itself', 'workforce-one') : esc_html_e('on the first day itself', 'workforce-one'); ?></option><option value="after" <?php selected($side, 'after'); ?>><?php $bye ? esc_html_e('working days after the last day', 'workforce-one') : esc_html_e('working days after the first day', 'workforce-one'); ?></option></select></fieldset>
<?php if ($departments !== null): ?><label><?php esc_html_e('For', 'workforce-one'); ?><select name="department_id"><option value="0"><?php esc_html_e('Everyone', 'workforce-one'); ?></option><?php foreach ($departments as $d => $n): ?><option value="<?php echo (int) $d; ?>" <?php selected($line['department'] ?? 0, $d); ?>><?php echo esc_html($n); ?></option><?php endforeach; ?></select></label><?php endif; ?>
