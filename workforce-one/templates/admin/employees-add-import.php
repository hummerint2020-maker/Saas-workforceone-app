<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * wp-admin → Employees → Add employees from a file (3.32.7): the template and the upload; the preview (who will be added, which rows cannot be and
 * why, the room in the plan, accounts and emails); then how the adding goes and its result. Design: docs/tasks/employee-import.md.
 *
 * @var string $error
 * @var bool $paused          the subscription is not in full mode: nothing can be added
 * @var int|null $left        how many more active employees the plan has room for (null: no limit)
 * @var bool $accounts        this person may make accounts and send invitations
 * @var string $post_url
 * @var string $employees_url
 * @var string $template_url
 * @var string $template_label
 * @var string $upload_url
 * @var int $max_rows
 * @var array{file:string,token:string,people:list<array<string,mixed>>,existing:list<array{row:int,name:string,employee:string}>,ignored:list<string>,emails:int,org:bool,problems:list<array{row:int,name:string,why:string}>}|null $preview
 * @var array{file:string,token:string,state:string,total:int,added:int,done:int,left:int,invite:bool,sent:int,waiting:int,error:string,failed:list<array{row:int,name:string,why:string}>,no_manager:list<string>,hold:bool,not_sent:list<array{name:string,why:string}>}|null $job
 */
if (!defined('ABSPATH')) exit;
$row = static function (int $n): string { return sprintf(/* translators: %d: row number in the file */ __('Row %d', 'workforce-one'), $n); };
$refused = static function (array $problems) use ($row): void { ?>
    <div class="ews-ef-scroll"><table class="widefat striped ews-ef-preview"><thead><tr><th><?php esc_html_e('Row', 'workforce-one'); ?></th><th><?php esc_html_e('Name', 'workforce-one'); ?></th><th><?php esc_html_e('Why', 'workforce-one'); ?></th></tr></thead><tbody>
    <?php foreach ($problems as $x): ?><tr class="ews-ef-refused"><td><?php echo esc_html($row((int) $x['row'])); ?></td><td dir="auto"><?php echo esc_html($x['name'] !== '' ? $x['name'] : '—'); ?></td><td dir="auto"><?php echo esc_html($x['why']); ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
<?php };
?>
<div class="wrap ews-ef-wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e('Add employees from a file', 'workforce-one'); ?></h1>
    <a href="<?php echo esc_url($employees_url); ?>" class="page-title-action"><?php esc_html_e('Back to Employees', 'workforce-one'); ?></a>
    <hr class="wp-header-end">
    <?php if ($error !== ''): ?><div class="notice notice-error"><p><?php echo esc_html($error); ?></p></div><?php endif; ?>

    <?php if ($paused): ?><div class="notice notice-warning inline" data-add-paused><p><?php esc_html_e('Adding employees is paused until the subscription is paid.', 'workforce-one'); ?></p></div><?php endif; ?>

    <?php if ($job !== null): $working = !$paused && in_array($job['state'], ['adding', 'inviting'], true); $adding = $job['left'] > 0; ?>
    <div class="ews-ef-add" data-add-state="<?php echo esc_attr($job['state']); ?>">
        <h2 dir="auto"><?php echo esc_html($job['file']); ?></h2>
        <p class="ews-ef-big"><?php echo esc_html(sprintf(/* translators: 1: added so far, 2: employees in the file */ __('%1$d of %2$d employees added', 'workforce-one'), $job['added'], $job['total'])); ?></p>
        <progress max="<?php echo (int) $job['total']; ?>" value="<?php echo (int) $job['done']; ?>" aria-label="<?php esc_attr_e('Employees', 'workforce-one'); ?>"></progress>
        <?php if ($job['invite'] && !$adding): ?>
        <p class="ews-ef-big"><?php echo esc_html(sprintf(/* translators: 1: invitations sent, 2: still waiting */ __('%1$d invitation(s) sent, %2$d waiting', 'workforce-one'), $job['sent'], $job['waiting'])); ?></p>
        <?php elseif ($job['invite']): ?><p><?php esc_html_e('The invitations go after everyone is added.', 'workforce-one'); ?></p>
        <?php else: ?><p><?php esc_html_e('No email was sent to anyone.', 'workforce-one'); ?></p><?php endif; ?>
        <?php if ($job['error'] !== ''): ?><div class="notice notice-warning inline"><p><?php echo esc_html($job['error']); ?></p></div>
        <?php elseif ($job['state'] === 'stopped'): ?><div class="notice notice-warning inline"><p><?php esc_html_e('Stopped. Who was added stays added.', 'workforce-one'); ?></p></div><?php endif; ?>
        <form method="post" action="<?php echo esc_url($post_url); ?>"<?php echo $working && !$job['hold'] ? ' data-add-go' : ''; ?>>
            <?php wp_nonce_field('ews31_employees_import_run'); ?><input type="hidden" name="action" value="ews31_employees_import_run"><input type="hidden" name="job" value="<?php echo esc_attr($job['token']); ?>">
            <?php if ($working): ?>
            <p><?php esc_html_e('Keep this page open until it is finished. If it closes, open it again to go on.', 'workforce-one'); ?></p>
            <p><button class="button button-primary" data-add-next><?php esc_html_e('Go on', 'workforce-one'); ?></button> <button class="button" name="stop" value="1"><?php esc_html_e('Stop', 'workforce-one'); ?></button></p>
            <?php else: ?>
            <p><?php if ($job['state'] === 'stopped' && !$paused): ?><button class="button button-primary" name="resume" value="1"><?php echo esc_html($adding ? __('Add the rest', 'workforce-one') : __('Send the rest of the invitations', 'workforce-one')); ?></button> <?php endif; ?>
            <?php if (!$paused): $rest = $job['left'] + $job['waiting']; ?><button class="button" name="close" value="1"><?php echo esc_html($rest ? sprintf(/* translators: %d: people or invitations still waiting */ __('Leave the %d waiting and upload another file', 'workforce-one'), $rest) : __('Upload another file', 'workforce-one')); ?></button> <?php endif; ?><a class="button" href="<?php echo esc_url($employees_url); ?>"><?php esc_html_e('See the employees', 'workforce-one'); ?></a></p>
            <?php endif; ?>
        </form>
        <?php if ($working && !$job['hold']): ?><script>(function(f){var t=setTimeout(function(){f.querySelector('[data-add-next]').click();},600);f.addEventListener('submit',function(){clearTimeout(t);});f.querySelector('[name=stop]').addEventListener('pointerdown',function(){clearTimeout(t);});})(document.querySelector('[data-add-go]'));</script><?php endif; ?>
    </div>
    <?php if ($job['failed']): ?><h2><?php echo esc_html(sprintf(/* translators: %d: number of rows */ __('Not added (%d)', 'workforce-one'), count($job['failed']))); ?></h2>
    <p><?php esc_html_e('Something changed since the preview. Correct these rows and upload the file again: who is in the company already is skipped.', 'workforce-one'); ?></p><?php $refused($job['failed']); ?><?php endif; ?>
    <?php if ($job['no_manager']): ?><h2><?php esc_html_e('Added, but the manager was not saved', 'workforce-one'); ?></h2><p dir="auto"><?php echo esc_html(implode(', ', $job['no_manager'])); ?></p><?php endif; ?>
    <?php if ($job['not_sent']): ?><h2><?php echo esc_html(sprintf(/* translators: %d: number of people */ __('Added without an invitation (%d)', 'workforce-one'), count($job['not_sent']))); ?></h2>
    <div class="ews-ef-scroll"><table class="widefat striped ews-ef-preview"><thead><tr><th><?php esc_html_e('Name', 'workforce-one'); ?></th><th><?php esc_html_e('Why', 'workforce-one'); ?></th></tr></thead><tbody>
        <?php foreach ($job['not_sent'] as $x): ?><tr><td dir="auto"><?php echo esc_html($x['name']); ?></td><td><?php echo esc_html($x['why']); ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>

    <?php elseif ($preview !== null): $n = count($preview['people']); $over = $left !== null && $n > $left ? $n - $left : 0; ?>
    <h2 dir="auto"><?php esc_html_e('Check the file', 'workforce-one'); ?> · <?php echo esc_html($preview['file']); ?></h2>
    <div class="ews-ef-counts">
        <span><b><?php echo (int) $n; ?></b> <?php esc_html_e('to add', 'workforce-one'); ?></span>
        <span<?php echo $preview['problems'] ? ' class="is-bad"' : ''; ?>><b><?php echo count($preview['problems']); ?></b> <?php esc_html_e('cannot be added', 'workforce-one'); ?></span>
        <span><b><?php echo count($preview['existing']); ?></b> <?php esc_html_e('in the company already', 'workforce-one'); ?></span>
        <?php if ($left !== null): ?><span<?php echo $over ? ' class="is-bad"' : ''; ?>><b><?php echo (int) $left; ?></b> <?php esc_html_e('free in your plan', 'workforce-one'); ?></span><?php endif; ?>
    </div>
    <p><?php esc_html_e('Nothing is saved yet.', 'workforce-one'); ?></p>
    <?php if ($over): ?><div class="notice notice-error inline" data-add-over><p><strong><?php echo esc_html(sprintf(/* translators: 1: employees in the file, 2: how many the plan has room for, 3: how many rows to take out */ __('The file has %1$d new employees and your plan has room for %2$d.', 'workforce-one'), $n, (int) $left)); ?></strong> <?php echo esc_html(sprintf(/* translators: %d: how many rows to take out */ __('Take %d row(s) out of the file and upload it again, or ask to upgrade the plan. Nobody is added until everyone in the file fits.', 'workforce-one'), $over)); ?></p></div><?php endif; ?>
    <?php if ($preview['ignored']): ?><p class="description" dir="auto"><?php echo esc_html(sprintf(/* translators: %s: column headers */ __('These columns are not used: %s', 'workforce-one'), implode(', ', $preview['ignored']))); ?></p><?php endif; ?>

    <?php if ($preview['problems']): ?>
    <h2><?php esc_html_e('Rows that cannot be added', 'workforce-one'); ?></h2>
    <p><?php $n && !$over ? esc_html_e('You can add the others now. Then correct these rows and upload the same file again: who is in the company already is skipped.', 'workforce-one') : esc_html_e('Correct these rows, then upload the file again.', 'workforce-one'); ?></p>
    <?php $refused($preview['problems']); ?>
    <?php endif; ?>

    <?php if ($n): ?>
    <h2><?php esc_html_e('Who will be added', 'workforce-one'); ?></h2>
    <div class="ews-ef-scroll"><table class="widefat striped ews-ef-preview"><thead><tr><th><?php esc_html_e('Row', 'workforce-one'); ?></th><th><?php esc_html_e('Name', 'workforce-one'); ?></th><th><?php esc_html_e('Domain name', 'workforce-one'); ?></th><th><?php esc_html_e('Email', 'workforce-one'); ?></th><?php if ($preview['org']): ?><th><?php esc_html_e('Job title', 'workforce-one'); ?></th><?php endif; ?><th><?php esc_html_e('Department', 'workforce-one'); ?></th><th><?php esc_html_e('Manager', 'workforce-one'); ?></th><th><?php esc_html_e('Shift', 'workforce-one'); ?></th><th><?php esc_html_e('Attendance tracking', 'workforce-one'); ?></th><th><?php esc_html_e('Details for letters', 'workforce-one'); ?></th></tr></thead><tbody>
        <?php foreach ($preview['people'] as $p): ?>
        <tr><td><?php echo (int) $p['row']; ?></td><td dir="auto"><?php echo esc_html($p['name']); ?></td><td dir="ltr"><?php echo esc_html($p['domain']); ?></td><td dir="ltr"><?php echo esc_html($p['email']); ?><?php if ($p['has_user']): ?><br><small dir="auto"><?php esc_html_e('A user of the site has this email: no invitation', 'workforce-one'); ?></small><?php endif; ?></td><?php if ($preview['org']): ?><td dir="auto"><?php echo esc_html($p['title'] !== '' ? $p['title'] : '—'); ?></td><?php endif; ?><td dir="auto"><?php echo esc_html($p['department'] !== '' ? $p['department'] : '—'); ?></td><td dir="auto"><?php echo esc_html($p['manager'] !== '' ? $p['manager'] : '—'); ?></td><td dir="auto"><?php echo esc_html($p['shift'] !== '' ? $p['shift'] : __('Company working hours', 'workforce-one')); ?></td><td><?php echo esc_html($p['tracked'] ? __('Yes', 'workforce-one') : __('No', 'workforce-one')); ?></td><td dir="auto"><?php echo esc_html($p['details'] !== '' ? $p['details'] : '—'); ?></td></tr>
        <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
    <?php if ($preview['existing']): ?>
    <details class="ews-ef-details"><summary><?php echo esc_html(sprintf(/* translators: %d: number of people */ __('In the company already (%d): skipped, nothing about them changes', 'workforce-one'), count($preview['existing']))); ?></summary>
        <ul><?php foreach ($preview['existing'] as $x): ?><li dir="auto"><?php echo esc_html($row((int) $x['row']) . ': ' . ($x['name'] !== '' ? $x['name'] . ' = ' : '') . $x['employee']); ?></li><?php endforeach; ?></ul></details>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url($post_url); ?>" class="ews-ef-apply">
        <?php wp_nonce_field('ews31_employees_import_apply'); ?><input type="hidden" name="action" value="ews31_employees_import_apply"><input type="hidden" name="preview" value="<?php echo esc_attr($preview['token']); ?>">
        <?php $label = sprintf(/* translators: %d: number of employees */ __('Add %d employee(s)', 'workforce-one'), $n); ?>
        <?php if ($n && !$over && $accounts): ?>
        <fieldset class="ews-ef-choice"><legend><strong><?php esc_html_e('Accounts and emails', 'workforce-one'); ?></strong></legend>
            <p><label><input type="radio" name="accounts" value="none" checked> <?php esc_html_e('Add them only: no accounts, and no email goes to anyone', 'workforce-one'); ?></label><br><small><?php esc_html_e('You can send each invitation later from the Employees list.', 'workforce-one'); ?></small></p>
            <p><label><input type="radio" name="accounts" value="invite"<?php disabled($preview['emails'], 0); ?>> <?php echo esc_html(sprintf(/* translators: %d: number of emails */ __('Make their accounts and email %d invitation(s) now', 'workforce-one'), $preview['emails'])); ?></label><br><small><?php esc_html_e('Each person gets a link to set their own password. The link works for 24 hours.', 'workforce-one'); ?></small></p>
        </fieldset>
        <?php elseif ($n && !$over): ?><p><?php esc_html_e('They are added without accounts, and no email goes to anyone. To send invitations, someone who may create users turns on "Employee accounts by invitation" in Features.', 'workforce-one'); ?></p><?php endif; ?>
        <p><?php if ($n && !$over): ?><button class="button button-primary" data-add-none="<?php echo esc_attr($label); ?>" data-add-invite="<?php echo esc_attr(sprintf(/* translators: 1: number of employees, 2: number of emails */ __('Add %1$d employee(s) and send %2$d email(s)', 'workforce-one'), $n, $preview['emails'])); ?>"><?php echo esc_html($label); ?></button> <?php endif; ?>
        <button class="button" name="cancel" value="1"><?php esc_html_e('Cancel', 'workforce-one'); ?></button></p>
        <?php if ($n && !$over && $accounts): ?><script>(function(f){f.addEventListener('change',function(){var c=f.querySelector('[name=accounts]:checked'),b=f.querySelector('[data-add-none]');b.textContent=b.getAttribute('data-add-'+(c?c.value:'none'));});})(document.currentScript.closest('form'));</script><?php endif; ?>
    </form>

    <?php elseif (!$paused): ?>
    <div class="ews-ef-add">
        <h2><?php esc_html_e('Add all your new employees at once', 'workforce-one'); ?></h2>
        <ol class="ews-ef-steps">
            <li><?php esc_html_e('Download the template and fill one row per person. Only the name and the email are needed.', 'workforce-one'); ?></li>
            <li><?php esc_html_e('If you use departments or shifts, add them in Workforce One first and write their names as they are there.', 'workforce-one'); ?></li>
            <li><?php esc_html_e('Upload the file: you see who will be added and which rows need a correction. Nothing is saved before you press Add.', 'workforce-one'); ?></li>
        </ol>
        <?php if ($left !== null): ?><p data-add-left><?php echo esc_html(sprintf(/* translators: %d: number of employees */ __('Your plan has room for %d more employee(s).', 'workforce-one'), $left)); ?></p><?php endif; ?>
        <p><a href="<?php echo esc_url($template_url); ?>" class="button"><?php echo esc_html($template_label); ?></a></p>
        <form method="post" action="<?php echo esc_url($upload_url); ?>" enctype="multipart/form-data">
            <p><input type="file" name="employees_file" accept=".xlsx,.csv" required aria-label="<?php esc_attr_e('The filled file', 'workforce-one'); ?>"> <button class="button button-primary"><?php esc_html_e('Upload and check', 'workforce-one'); ?></button></p>
        </form>
        <p class="description"><?php echo esc_html(sprintf(/* translators: %s: number of employees */ __('Excel or CSV, up to %s employees in a file. To change people who are here already, use "Update details from a file".', 'workforce-one'), number_format_i18n($max_rows))); ?></p>
    </div>
    <?php endif; ?>
</div>
