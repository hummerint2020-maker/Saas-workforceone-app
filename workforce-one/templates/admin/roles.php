<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * wp-admin "Roles & Permissions".
 *
 * @var array<string,array{name:string}> $roles        role slug => definition
 * @var array<string,string> $permissions               capability => label
 * @var array<string,array<string,bool>> $matrix        role slug => capability => on
 * @var array<string,mixed>|null $announce  one person's announcements permission (3.31.205): rows, list, bad; null while off
 * @var bool $saved
 * @var string|null $error
 * @var string $post_url
 */
if (!defined('ABSPATH')) exit;
?>
<div class="wrap"><h1>Roles &amp; Permissions</h1>
<?php if ($saved): ?><div class="notice notice-success is-dismissible"><p>Roles and permissions saved successfully.</p></div><?php endif; ?>
<?php if ($error): ?><div class="notice notice-error is-dismissible"><p><?php echo esc_html($error); ?></p></div><?php endif; ?>
<p>Control what each Employee Schedule role can access. WordPress Administrators always retain full access.</p>
<div style="background:#f6f7f7;border-left:4px solid #2271b1;padding:12px 14px;margin:14px 0;max-width:1100px"><strong>Permission model:</strong> <em>View Dashboard</em> only controls whether the user gets the management dashboard or the personal user dashboard. All other permissions are independent. If a user does not have a module permission, that module is hidden from the Workforce One frontend and protected server-side as well. A user with several roles gets every permission any of their roles has.</div>
<form method="post" action="<?php echo esc_url($post_url); ?>">
    <?php wp_nonce_field('ews31_roles_save'); ?><input type="hidden" name="action" value="ews31_roles_save">
    <div style="overflow:auto"><table class="widefat striped"><thead><tr><th>Permission</th>
        <?php foreach ($roles as $def): ?><th style="text-align:center"><?php echo esc_html($def['name']); ?></th><?php endforeach; ?>
    </tr></thead><tbody>
    <?php foreach ($permissions as $cap => $label): ?>
        <tr><td><strong><?php echo esc_html($label); ?></strong><br><code><?php echo esc_html($cap); ?></code></td>
        <?php foreach ($roles as $slug => $def): ?>
            <td style="text-align:center"><input type="checkbox" name="roles[<?php echo esc_attr($slug); ?>][<?php echo esc_attr($cap); ?>]" value="1" <?php checked(!empty($matrix[$slug][$cap])); ?>></td>
        <?php endforeach; ?>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php if ($announce !== null): $levels = ['all' => __('To anyone', 'workforce-one'), 'team' => __('To their own team', 'workforce-one'), 'manage' => __('Manage anyone\'s, without writing', 'workforce-one'), 'all_manage' => __('To anyone, and manage anyone\'s', 'workforce-one'), 'team_manage' => __('To their own team, and manage anyone\'s', 'workforce-one')]; ?>
    <div id="ews-announce-grants" style="background:#fff;border:1px solid #ddd;border-radius:8px;padding:15px;margin-top:16px"><input type="hidden" name="announce_grants_present" value="1">
        <h2 style="margin:0 0 4px"><?php esc_html_e('Give announcements to one person', 'workforce-one'); ?></h2><p style="margin-top:0"><?php esc_html_e('Whatever their role is. They get announcements only; nothing else changes for them. "Their own team" is everyone under them in the organization chart. "Manage" is to change the times of any announcement, pause it, show it again or cancel it.', 'workforce-one'); ?></p>
        <?php if ($announce['bad']): ?><div class="notice notice-error inline"><p><?php esc_html_e('That person was not found. Choose a name from the list.', 'workforce-one'); ?></p></div><?php endif; ?>
        <?php if ($announce['rows']): ?><table class="widefat striped" style="max-width:900px"><tbody>
        <?php foreach ($announce['rows'] as $g): ?><tr><td><strong><?php echo esc_html($g['name']); ?></strong> <span class="description"><?php echo esc_html(implode(' · ', array_filter([$g['dept'], $g['left'] ? __('left: the permission no longer works', 'workforce-one') : '', !$g['left'] && in_array($g['level'], ['team', 'team_manage'], true) ? sprintf(/* translators: %s: number of people */ _n('%s person under them', '%s people under them', (int) $g['under'], 'workforce-one'), number_format_i18n((int) $g['under'])) : '']))); ?></span></td>
            <td><select name="announce_grants[<?php echo (int) $g['id']; ?>]" aria-label="<?php echo esc_attr($g['name']); ?>"><?php foreach ($levels as $k => $l): ?><option value="<?php echo esc_attr($k); ?>" <?php selected($g['level'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?><option value="remove"><?php esc_html_e('Remove', 'workforce-one'); ?></option></select></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?>
        <p><label for="ews-announce-add" class="screen-reader-text"><?php esc_html_e('Name', 'workforce-one'); ?></label><input type="text" id="ews-announce-add" name="announce_add" list="ews-announce-people" autocomplete="off" class="regular-text" placeholder="<?php esc_attr_e('Search a name', 'workforce-one'); ?>">
        <select name="announce_add_level" aria-label="<?php esc_attr_e('Permission', 'workforce-one'); ?>"><?php foreach ($levels as $k => $l): ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($l); ?></option><?php endforeach; ?></select>
        <button class="button"><?php esc_html_e('Add person', 'workforce-one'); ?></button></p>
        <datalist id="ews-announce-people"><?php foreach ($announce['list'] as $p): ?><option value="<?php echo esc_attr($p); ?>"></option><?php endforeach; ?></datalist>
    </div>
    <?php endif; ?>
    <p><button class="button button-primary">Save Permissions</button></p>
</form>
<div style="background:#fff;border:1px solid #ddd;padding:15px;margin-top:20px"><h2>Role Assignment</h2><p>Assign the EWS roles to WordPress users from <strong>Users → All Users</strong>. Employees should normally use <strong>EWS Employee</strong>; managers/supervisors can be assigned the corresponding EWS role.</p></div>
</div>
