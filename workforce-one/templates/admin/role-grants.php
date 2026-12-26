<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside print_template(), so its variables are local to that call
/**
 * wp-admin "Roles & Permissions": a permission given to one person by name (3.31.205; for more than announcements since 3.31.220).
 * Included by templates/admin/roles.php inside its form.
 *
 * @var array{prefix:string,title:string,hint:string,levels:array<string,string>,team:string[],rows:list<array<string,mixed>>,list:string[],bad:bool} $box
 *      prefix = of the fields' names; team = the levels that depend on the people under them
 */
if (!defined('ABSPATH')) exit;
$slug = str_replace('_', '-', $box['prefix']);
?>
    <div id="ews-<?php echo esc_attr($slug); ?>-grants" style="background:#fff;border:1px solid #ddd;border-radius:8px;padding:15px;margin-top:16px"><input type="hidden" name="<?php echo esc_attr($box['prefix']); ?>_grants_present" value="1">
        <h2 style="margin:0 0 4px"><?php echo esc_html($box['title']); ?></h2><p style="margin-top:0"><?php echo esc_html($box['hint']); ?></p>
        <?php if ($box['bad']): ?><div class="notice notice-error inline"><p><?php esc_html_e('That person was not found. Choose a name from the list.', 'workforce-one'); ?></p></div><?php endif; ?>
        <?php if ($box['rows']): ?><table class="widefat striped" style="max-width:900px"><tbody>
        <?php foreach ($box['rows'] as $g): ?><tr><td><strong><?php echo esc_html($g['name']); ?></strong> <span class="description"><?php echo esc_html(implode(' · ', array_filter([$g['dept'], $g['left'] ? __('left: the permission no longer works', 'workforce-one') : '', !$g['left'] && in_array($g['level'], $box['team'], true) ? sprintf(/* translators: %s: number of people */ _n('%s person under them', '%s people under them', (int) $g['under'], 'workforce-one'), number_format_i18n((int) $g['under'])) : '']))); ?></span></td>
            <td><select name="<?php echo esc_attr($box['prefix']); ?>_grants[<?php echo (int) $g['id']; ?>]" aria-label="<?php echo esc_attr($g['name']); ?>"><?php foreach ($box['levels'] as $k => $l): ?><option value="<?php echo esc_attr($k); ?>" <?php selected($g['level'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?><option value="remove"><?php esc_html_e('Remove', 'workforce-one'); ?></option></select></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?>
        <p><label for="ews-<?php echo esc_attr($slug); ?>-add" class="screen-reader-text"><?php esc_html_e('Name', 'workforce-one'); ?></label><input type="text" id="ews-<?php echo esc_attr($slug); ?>-add" name="<?php echo esc_attr($box['prefix']); ?>_add" list="ews-<?php echo esc_attr($slug); ?>-people" autocomplete="off" class="regular-text" placeholder="<?php esc_attr_e('Search a name', 'workforce-one'); ?>">
        <select name="<?php echo esc_attr($box['prefix']); ?>_add_level" aria-label="<?php esc_attr_e('Permission', 'workforce-one'); ?>"><?php foreach ($box['levels'] as $k => $l): ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($l); ?></option><?php endforeach; ?></select>
        <button class="button"><?php esc_html_e('Add person', 'workforce-one'); ?></button></p>
        <datalist id="ews-<?php echo esc_attr($slug); ?>-people"><?php foreach ($box['list'] as $p): ?><option value="<?php echo esc_attr($p); ?>"></option><?php endforeach; ?></datalist>
    </div>
