<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * wp-admin → Leaves → Limits and closed days (3.31.226, docs/tasks/leave-limit.md; mockup docs/mockups/leave-limit/).
 *
 * @var bool $ok                                 the table can be read
 * @var list<array<string,mixed>> $limits        the most people away: id, rev, rule (null: makes no sense), who (null: archived department), amount, unit, action, when, places, people, types
 * @var list<array<string,mixed>> $closed        closed days
 * @var array<string,mixed>|null $form           the row being added or changed, as typed
 * @var array{departments:array<int,string>,types:array<int,string>,offer:array<int,string>,unplanned:list<string>} $choices
 * @var array<int,int> $heads                    active people by department, 0 = the whole company
 * @var string $post_url
 * @var string $page_url
 * @var string $tab_url
 * @var string $saved
 * @var string $error
 * @var bool $return_tabs
 * @var bool $holiday_tab
 * @var string $files_tab
 */
if (!defined('ABSPATH')) exit;
$tab_link = static function (string $url, string $label, bool $now = false): string { return '<a class="nav-tab' . ($now ? ' nav-tab-active' : '') . '" href="' . esc_url($url) . '">' . esc_html($label) . '</a>'; };
$opt = static function (string $v, string $label, string $now): string { return '<option value="' . esc_attr($v) . '"' . selected($v, $now, false) . '>' . esc_html($label) . '</option>'; };
$units = static function (string $now) use ($opt): string { return $opt('people', __('people', 'workforce-one'), $now) . $opt('percent', __('% of them', 'workforce-one'), $now); };
$overs = static function (string $now) use ($opt): string { return $opt('stop', __('Stop the request', 'workforce-one'), $now) . $opt('warn', __('Warn the approver only', 'workforce-one'), $now); };
$row_end = static function (array $r) use ($tab_url): string {
    return '<a href="' . esc_url(add_query_arg('ll_edit', $r['id'], $tab_url) . '#ews-ll-form') . '">' . esc_html__('Edit', 'workforce-one') . '</a> <button type="submit" class="button-link button-link-delete" form="ews-ll-del-' . (int) $r['id'] . '">' . esc_html__('Delete', 'workforce-one') . '</button>';
};
$broken = '<span style="color:#b32d2e">' . esc_html__('This row makes no sense and is not used. Edit it or delete it.', 'workforce-one') . '</span>';
$who = static function (array $r): string { return $r['who'] !== null ? '<strong>' . esc_html($r['who']) . '</strong>' : '<span style="color:#787c82">' . esc_html__('Archived department', 'workforce-one') . '</span>'; };
$box = 'style="background:#fff;border:1px solid #dcdcde;padding:20px;margin-top:16px;max-width:1100px"';
$messages = ['1' => __('Saved.', 'workforce-one'), 'same' => __('Nothing changed.', 'workforce-one'), 'deleted' => __('Deleted.', 'workforce-one'), 'repaired' => __('The table was made again. It is empty.', 'workforce-one')];
?>
<div class="wrap"><h1><?php esc_html_e('Leave Management', 'workforce-one'); ?></h1>
<nav class="nav-tab-wrapper" style="margin-bottom:12px"><?php echo $tab_link($page_url, __('Types and balances', 'workforce-one')) . ($return_tabs ? $tab_link(add_query_arg('tab', 'return', $page_url), __('Back at work', 'workforce-one')) . $tab_link(add_query_arg('tab', 'changed', $page_url), __('Changed leave days', 'workforce-one')) : '') . ($holiday_tab ? $tab_link(add_query_arg('tab', 'holidays', $page_url), __('Company holidays', 'workforce-one')) : '') . $tab_link($tab_url, __('Limits and closed days', 'workforce-one'), true) . ($files_tab ? $tab_link($files_tab, __('Leave attachments', 'workforce-one')) : ''); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?></nav>
<?php if ($error !== ''): ?><div class="notice notice-error"><p><?php echo esc_html($error); ?></p></div><?php endif; ?>
<?php if (isset($messages[$saved])): ?><div class="notice notice-success is-dismissible"><p><?php echo esc_html($messages[$saved]); ?></p></div><?php endif; ?>
<?php if (!$ok): ?>
<div class="notice notice-error"><p><?php esc_html_e('The limits cannot be read: their table is missing or the database did not answer. Until then requests are not checked against them.', 'workforce-one'); ?></p>
    <form method="post" action="<?php echo esc_url($post_url); ?>"><?php wp_nonce_field('ews_leave_limit_save'); ?><input type="hidden" name="action" value="ews_leave_limit_save"><input type="hidden" name="repair" value="1"><p><button class="button"><?php esc_html_e('Make the table again', 'workforce-one'); ?></button></p></form></div>
<?php else: ?>

<div <?php echo $box; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed text ?>>
    <h2 style="margin:0 0 4px"><?php esc_html_e('Most people away on one day', 'workforce-one'); ?></h2>
    <p style="margin:0 0 14px;color:#50575e"><?php esc_html_e('Approved and waiting leaves count, sick leave too. Unplanned leave (sick, emergency) is never stopped. When several limits are about the same day, the strictest one decides.', 'workforce-one'); ?></p>
    <?php if ($limits): ?>
    <form method="post" action="<?php echo esc_url($post_url); ?>"><?php wp_nonce_field('ews_leave_limits_rows'); ?><input type="hidden" name="action" value="ews_leave_limits_rows">
        <div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th><?php esc_html_e('Who', 'workforce-one'); ?></th><th><?php esc_html_e('Most away', 'workforce-one'); ?></th><th><?php esc_html_e('When', 'workforce-one'); ?></th><th><?php esc_html_e('Leave types', 'workforce-one'); ?></th><th><?php esc_html_e('Over the limit', 'workforce-one'); ?></th><th></th></tr></thead><tbody>
        <?php foreach ($limits as $r): $n = 'rows[' . $r['id'] . ']'; ?>
            <tr data-ll-row="<?php echo (int) $r['id']; ?>"><td><?php echo $who($r); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?></td>
            <?php if (!$r['rule']): ?><td colspan="4"><?php echo $broken; // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?></td>
            <?php else: ?>
                <td><input type="hidden" name="<?php echo esc_attr($n); ?>[rev]" value="<?php echo (int) $r['rev']; ?>"><input type="hidden" name="<?php echo esc_attr($n); ?>[was]" value="<?php echo esc_attr($r['amount'] . '|' . $r['unit'] . '|' . $r['action']); ?>"><span style="white-space:nowrap"><input type="number" min="1" max="5000" name="<?php echo esc_attr($n); ?>[amount]" value="<?php echo (int) $r['amount']; ?>" style="width:72px" aria-label="<?php esc_attr_e('Most away', 'workforce-one'); ?>"> <select name="<?php echo esc_attr($n); ?>[unit]" aria-label="<?php esc_attr_e('People or a share of them', 'workforce-one'); ?>"><?php echo $units($r['unit']); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?></select></span>
                    <?php if ($r['unit'] === 'percent'): ?><br><small><?php echo esc_html(sprintf(/* translators: 1: people who may be away, 2: people in the department or company */ __('%1$d of %2$d now', 'workforce-one'), $r['places'], $r['people'])); ?></small><?php endif; ?>
                    <?php if ($r['who'] !== null && $r['places'] >= $r['people']): ?><br><small style="color:#996800"><?php echo esc_html(sprintf(/* translators: %d: people */ _n('This never stops anyone: there is %d person.', 'This never stops anyone: there are %d people.', $r['people'], 'workforce-one'), $r['people'])); ?></small><?php endif; ?></td>
                <td><?php echo esc_html($r['when']); ?></td><td><?php echo esc_html($r['types'] ? implode(', ', $r['types']) : __('All planned', 'workforce-one')); ?></td>
                <td><select name="<?php echo esc_attr($n); ?>[over]" aria-label="<?php esc_attr_e('Over the limit', 'workforce-one'); ?>"><?php echo $overs($r['action']); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?></select></td>
            <?php endif; ?>
                <td style="white-space:nowrap"><?php echo $row_end($r); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <p style="margin:14px 0 0"><button class="button button-primary"><?php esc_html_e('Save changes', 'workforce-one'); ?></button> <a class="button" href="<?php echo esc_url(add_query_arg('ll_edit', 'limit', $tab_url) . '#ews-ll-form'); ?>"><?php esc_html_e('Add a limit', 'workforce-one'); ?></a></p>
    </form>
    <?php else: ?><p><?php esc_html_e('No limit yet: any number of people may be away.', 'workforce-one'); ?></p><p style="margin:14px 0 0"><a class="button button-primary" href="<?php echo esc_url(add_query_arg('ll_edit', 'limit', $tab_url) . '#ews-ll-form'); ?>"><?php esc_html_e('Add a limit', 'workforce-one'); ?></a></p><?php endif; ?>
</div>

<div <?php echo $box; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed text ?>>
    <h2 style="margin:0 0 4px"><?php esc_html_e('Closed days', 'workforce-one'); ?></h2>
    <p style="margin:0 0 14px;color:#50575e"><?php esc_html_e('No planned leave can be asked for on these days. Leaves already sent or approved stay.', 'workforce-one'); ?></p>
    <?php if ($closed): ?>
    <div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th><?php esc_html_e('Name', 'workforce-one'); ?></th><th><?php esc_html_e('Days', 'workforce-one'); ?></th><th><?php esc_html_e('Who', 'workforce-one'); ?></th><th><?php esc_html_e('Still allowed', 'workforce-one'); ?></th><th></th></tr></thead><tbody>
    <?php foreach ($closed as $r): ?><tr data-ll-row="<?php echo (int) $r['id']; ?>"><td><strong><?php echo esc_html($r['name']); ?></strong></td>
        <?php if (!$r['rule']): ?><td colspan="3"><?php echo $broken; // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?></td>
        <?php else: ?><td><?php echo esc_html($r['when']); ?></td><td><?php echo $who($r); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?></td><td><?php echo esc_html(implode(', ', array_merge($r['types'], $choices['unplanned'])) ?: '–'); ?></td><?php endif; ?>
        <td style="white-space:nowrap"><?php echo $row_end($r); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><p><?php esc_html_e('No closed days.', 'workforce-one'); ?></p><?php endif; ?>
    <p style="margin:14px 0 0"><a class="button" href="<?php echo esc_url(add_query_arg('ll_edit', 'closed', $tab_url) . '#ews-ll-form'); ?>"><?php esc_html_e('Add closed days', 'workforce-one'); ?></a></p>
</div>
<?php foreach (array_merge($limits, $closed) as $r): ?><form method="post" action="<?php echo esc_url($post_url); ?>" id="ews-ll-del-<?php echo (int) $r['id']; ?>" onsubmit="return confirm(<?php echo esc_attr((string) wp_json_encode(__('Delete it? People can ask for these days again.', 'workforce-one'))); ?>)"><?php wp_nonce_field('ews_leave_limit_delete_' . $r['id'], '_wpnonce', false); ?><input type="hidden" name="action" value="ews_leave_limit_delete"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>"><input type="hidden" name="rev" value="<?php echo (int) $r['rev']; ?>"></form><?php endforeach; ?>

<?php if ($form): $limit = $form['kind'] === 'limit'; ?>
<div id="ews-ll-form" <?php echo $box; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed text ?>>
    <h2 style="margin:0 0 8px"><?php echo esc_html($limit ? ($form['id'] ? __('Edit the limit', 'workforce-one') : __('Add a limit', 'workforce-one')) : ($form['id'] ? __('Edit the closed days', 'workforce-one') : __('Add closed days', 'workforce-one'))); ?></h2>
    <form method="post" action="<?php echo esc_url($post_url); ?>"><?php wp_nonce_field('ews_leave_limit_save'); ?><input type="hidden" name="action" value="ews_leave_limit_save"><input type="hidden" name="kind" value="<?php echo esc_attr($form['kind']); ?>"><input type="hidden" name="id" value="<?php echo (int) $form['id']; ?>"><input type="hidden" name="rev" value="<?php echo (int) $form['rev']; ?>">
    <table class="form-table" role="presentation">
        <?php if (!$limit): ?><tr><th scope="row"><label for="ews-ll-name"><?php esc_html_e('Name', 'workforce-one'); ?></label></th><td><input id="ews-ll-name" name="name" class="regular-text" maxlength="190" required value="<?php echo esc_attr($form['name']); ?>"><p class="description"><?php esc_html_e('Why the days are closed, for example New branch opening. Employees see it.', 'workforce-one'); ?></p></td></tr><?php endif; ?>
        <tr><th scope="row"><label for="ews-ll-dep"><?php esc_html_e('Who', 'workforce-one'); ?></label></th><td><select id="ews-ll-dep" name="department" required><option value=""><?php esc_html_e('Choose', 'workforce-one'); ?></option><?php echo $opt('0', __('Whole company', 'workforce-one'), (string) $form['department']); foreach ($choices['departments'] as $id => $name) echo $opt((string) $id, $name . ' (' . (int) ($heads[$id] ?? 0) . ')', (string) $form['department']); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?></select></td></tr>
        <?php if ($limit): ?>
        <tr><th scope="row"><label for="ews-ll-amount"><?php esc_html_e('Most away', 'workforce-one'); ?></label></th><td><input id="ews-ll-amount" type="number" min="1" max="5000" name="amount" required style="width:90px" value="<?php echo esc_attr($form['amount']); ?>"> <select name="unit" aria-label="<?php esc_attr_e('People or a share of them', 'workforce-one'); ?>"><?php echo $units($form['unit']); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?></select><p class="description"><?php esc_html_e('A share is rounded down, and always leaves room for one person. With room for one, a full day tells the others who is away.', 'workforce-one'); ?></p></td></tr>
        <tr><th scope="row"><?php esc_html_e('When', 'workforce-one'); ?></th><td><label><input type="radio" name="period" value="all" <?php checked($form['period'] !== 'dates'); ?>> <?php esc_html_e('All year', 'workforce-one'); ?></label><br><label><input type="radio" name="period" value="dates" <?php checked($form['period'], 'dates'); ?>> <?php esc_html_e('Between two dates:', 'workforce-one'); ?></label>
        <?php else: ?>
        <tr><th scope="row"><?php esc_html_e('Days', 'workforce-one'); ?></th><td>
        <?php endif; ?>
            <p><input type="date" name="start_on" value="<?php echo esc_attr($form['start_on']); ?>" aria-label="<?php esc_attr_e('First day', 'workforce-one'); ?>"<?php echo $limit ? '' : ' required'; ?>> – <input type="date" name="end_on" value="<?php echo esc_attr($form['end_on']); ?>" aria-label="<?php esc_attr_e('Last day', 'workforce-one'); ?>"<?php echo $limit ? '' : ' required'; ?>> <label><input type="checkbox" name="yearly" value="1" <?php checked($form['yearly'] !== ''); ?>> <?php esc_html_e('Every year', 'workforce-one'); ?></label></p></td></tr>
        <tr><th scope="row"><?php echo esc_html($limit ? __('Leave types', 'workforce-one') : __('Still allowed', 'workforce-one')); ?></th><td>
            <?php if ($limit): ?><label><input type="radio" name="types_which" value="all" <?php checked($form['types_which'] !== 'some'); ?>> <?php esc_html_e('All planned', 'workforce-one'); ?></label><br><label><input type="radio" name="types_which" value="some" <?php checked($form['types_which'], 'some'); ?>> <?php esc_html_e('Only these, and only they are counted:', 'workforce-one'); ?></label><br><?php endif; ?>
            <?php foreach ($choices['offer'] as $id => $name): ?><label style="display:inline-block;margin:6px 14px 0 0"><input type="checkbox" name="types[]" value="<?php echo (int) $id; ?>" <?php checked(in_array((int) $id, $form['types'], true)); ?>> <?php echo esc_html($name); ?></label><?php endforeach; ?>
            <?php if (!$limit && $choices['unplanned']): ?><p class="description"><?php echo esc_html(sprintf(/* translators: %s: leave types */ __('Always allowed: %s.', 'workforce-one'), implode(', ', $choices['unplanned']))); ?></p><?php endif; ?></td></tr>
        <?php if ($limit): ?><tr><th scope="row"><label for="ews-ll-over"><?php esc_html_e('Over the limit', 'workforce-one'); ?></label></th><td><select id="ews-ll-over" name="over"><?php echo $overs($form['over']); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above ?></select><p class="description"><?php esc_html_e('HR can still record a leave over the limit from this page, after a warning; the Audit Log keeps it.', 'workforce-one'); ?></p></td></tr><?php endif; ?>
    </table>
    <p><button class="button button-primary"><?php esc_html_e('Save', 'workforce-one'); ?></button> <a class="button" href="<?php echo esc_url($tab_url); ?>"><?php esc_html_e('Cancel', 'workforce-one'); ?></a></p></form>
</div>
<?php endif; ?>
<?php endif; ?>
</div>
