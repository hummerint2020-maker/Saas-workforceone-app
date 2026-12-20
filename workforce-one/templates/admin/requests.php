<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * wp-admin "Requests Hub" page.
 *
 * @var array<int,array{type:string,id:int,title:string,employee:string,detail:string,approval:string,requested_at:string,step:int,stage:string,nonce:string}> $rows
 * @var string|null $notice
 * @var bool $notice_is_error
 * @var string $post_url
 * @var list<array{key:string,label:string,url:string,count:int,current:bool}>|null $tabs the two tabs, only with Requests Hub reports on (3.31.159)
 */
if (!defined('ABSPATH')) exit;
?>
<div class="wrap"><h1>Requests Hub</h1>
<p style="max-width:980px;color:#50575e">Central request center for pending Workforce One requests. Administrators can review, approve or reject requests from one place.</p>
<?php if (!empty($tabs)): include __DIR__ . '/requests-tabs.php'; endif; /* Requests Hub reports on (3.31.159); off: nothing printed */ ?>
<?php if ($notice): ?>
    <div class="notice <?php echo $notice_is_error ? 'notice-error' : 'notice-success'; ?> is-dismissible"><p><?php echo esc_html($notice); ?></p></div>
<?php endif; ?>
<?php if (!$rows): ?>
    <div style="margin-top:18px;background:#fff;border:1px solid #dcdcde;padding:24px;max-width:1150px"><h2 style="margin-top:0">No pending requests</h2><p style="color:#646970">There are currently no requests waiting for action.</p></div>
<?php else: ?>
    <div style="margin-top:18px;background:#fff;border:1px solid #dcdcde;max-width:1200px"><table class="widefat striped">
        <thead><tr><th>Request</th><th>Employee</th><th>Details</th><th>Approval</th><th>Requested</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><strong><?php echo esc_html($r['title']); ?></strong></td>
                <td><?php echo esc_html($r['employee']); ?></td>
                <td><?php echo esc_html($r['detail']); ?><?php if (!empty($r['files'])): /* leave attachments (3.31.174) */ ?><div class="wfo-lf-hubfiles" style="margin-top:4px"><?php if ($r['files']['links']): ?><?php esc_html_e('Files:', 'workforce-one'); ?> <?php foreach ($r['files']['links'] as $i => $u): ?><?php echo $i ? ' · ' : ''; ?><a href="<?php echo esc_url($u); ?>" target="_blank" rel="noopener"><?php /* translators: %d: the file's number */ echo esc_html(sprintf(__('File %d', 'workforce-one'), $i + 1)); ?></a><?php endforeach; ?><?php else: ?><?php echo esc_html(sprintf(/* translators: %d: number of files */ _n('%d file attached (administrators and HR can open it)', '%d files attached (administrators and HR can open them)', $r['files']['count'], 'workforce-one'), $r['files']['count'])); ?><?php endif; ?></div><?php endif; ?></td>
                <td><?php echo esc_html($r['approval']); ?></td>
                <td><?php echo esc_html($r['requested_at']); ?></td>
                <td><div style="display:flex;gap:7px;flex-wrap:wrap">
                <?php foreach (['approve' => ['Approve', 'button button-primary'], 'reject' => ['Reject', 'button']] as $decision => [$label, $class]): ?>
                    <form method="post" action="<?php echo esc_url($post_url); ?>"><input type="hidden" name="action" value="ews31_requests_decision"><input type="hidden" name="request_type" value="<?php echo esc_attr($r['type']); ?>"><input type="hidden" name="request_id" value="<?php echo (int) $r['id']; ?>"><input type="hidden" name="decision" value="<?php echo esc_attr($decision); ?>"><input type="hidden" name="approval_step" value="<?php echo (int) $r['step']; ?>"><?php if (!empty($r['round'])): ?><input type="hidden" name="round" value="<?php echo (int) $r['round']; ?>"><?php endif; ?><?php if ($r['stage'] !== ''): ?><input type="hidden" name="request_stage" value="<?php echo esc_attr($r['stage']); ?>"><?php endif; ?><input type="hidden" name="_wpnonce" value="<?php echo esc_attr($r['nonce']); ?>"><button class="<?php echo esc_attr($class); ?>" type="submit"><?php echo esc_html($label); ?></button></form>
                <?php endforeach; ?>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
<?php endif; ?>
</div>
