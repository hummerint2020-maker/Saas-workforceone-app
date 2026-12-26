<?php
/**
 * Plugin Name: Workforce One — hosted site lockdown
 * Description: Installed by tools/new_company.sh as a must-use plugin on every hosted company site.
 *              The company's own login gets the "Company Admin" role: every Workforce One page, users
 *              and settings, but no way to change code (plugins, themes, files) or to make itself or
 *              anyone a WordPress Administrator. Administrators (the operator) are unaffected.
 * Version: 1.1.0
 *
 * Must-use plugins load before normal plugins and cannot be switched off from wp-admin. The file is
 * owned by root on the server, so a site cannot change it either.
 */

if (!defined('ABSPATH')) {
    exit;
}

const WFO_LOCKDOWN_VERSION = '1.1.0';
const WFO_COMPANY_ROLE = 'wfo_company_admin';

/**
 * Administrator capabilities the Company Admin does not get: anything that changes code, runs
 * unfiltered markup or uploads, imports content, or updates WordPress.
 */
function wfo_lockdown_denied_caps(): array
{
    return [
        'activate_plugins', 'install_plugins', 'update_plugins', 'delete_plugins', 'edit_plugins',
        'resume_plugins',
        'switch_themes', 'install_themes', 'update_themes', 'delete_themes', 'edit_themes',
        'resume_themes', 'edit_theme_options', 'customize',
        'edit_files', 'update_core', 'install_languages', 'update_languages',
        'unfiltered_html', 'unfiltered_upload', 'import', 'setup_network', 'manage_network',
    ];
}

/** Options only the operator may change (privilege escalation, site address, code paths). */
function wfo_lockdown_locked_options(): array
{
    global $wpdb;
    return [
        'default_role', 'users_can_register', 'siteurl', 'home', 'upload_path', 'upload_url_path',
        'template', 'stylesheet', 'active_plugins', 'recently_activated', $wpdb->prefix . 'user_roles',
        // Long-break alerts go to the company admin and never to the operator account (Workforce One 3.31.199): only the operator changes it.
        'ews_feature_break_escalation_company_admin',
    ];
}

/**
 * The locked option a name stands for: '' = not locked, '?' = a name nobody but the operator may write at all.
 * The database compares names without case, accents and invisible characters, and cuts them at 191: "WP_user_roles" is
 * the same row as "wp_user_roles". So the comparison ignores case, and anything but plain ASCII of that length is refused.
 */
function wfo_lockdown_locked_name(string $option): string
{
    if (!preg_match('/\A[\x20-\x7E]{1,191}\z/', $option)) {
        return '?';
    }
    foreach (wfo_lockdown_locked_options() as $locked) {
        if (strcasecmp(trim($option), $locked) === 0) {
            return $locked;
        }
    }
    return '';
}

/** A Workforce One permission the company may switch on and off in its own roles. */
function wfo_lockdown_is_company_cap($cap): bool
{
    return is_string($cap) && preg_match('/\Aews_[a-z0-9_]{1,60}\z/', $cap) && !in_array($cap, wfo_lockdown_denied_caps(), true);
}

/**
 * What anyone but the operator may store as the site's roles. It starts from the stored roles and takes only the ews_*
 * permissions of the ews_* roles that already exist from the new value (Workforce One -> Roles & Permissions). All the rest
 * stays as stored, whoever writes and from whichever page: Administrator, Company Admin, WordPress's own roles, any other
 * permission, role names, adding and removing roles. Pure: tests/e2e_lockdown_roles.py.
 *
 * @param mixed $new
 * @param array<string, mixed> $stored
 * @return array<string, mixed>
 */
function wfo_lockdown_allowed_roles($new, array $stored): array
{
    if (!is_array($new)) {
        return $stored;
    }
    foreach ($stored as $slug => $role) {
        $wanted = $new[$slug] ?? null;
        if (strpos((string) $slug, 'ews_') !== 0 || !is_array($role) || !is_array($wanted) || !is_array($wanted['capabilities'] ?? null)) {
            continue;   // missing or malformed never means "all off"
        }
        $caps = (array) ($role['capabilities'] ?? []);
        foreach (array_keys($caps) as $cap) {
            if (wfo_lockdown_is_company_cap($cap) && empty($wanted['capabilities'][$cap])) {
                unset($caps[$cap]);
            }
        }
        foreach ($wanted['capabilities'] as $cap => $on) {
            if (wfo_lockdown_is_company_cap($cap) && is_scalar($on) && $on) {
                $caps[$cap] = true;
            }
        }
        $stored[$slug]['capabilities'] = $caps;
    }
    return $stored;
}

/** The roles as the database holds them now, not as this request loaded them. @return array<string, mixed>|null */
function wfo_lockdown_stored_roles(): ?array
{
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the cached copy may be older than another request's change
    $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $wpdb->prefix . 'user_roles'));
    $roles = maybe_unserialize($raw);
    return is_array($roles) ? $roles : null;
}

/** The operator: a real WordPress Administrator, or WP-CLI on the server. */
function wfo_lockdown_is_operator(): bool
{
    if (defined('WP_CLI') && WP_CLI) {
        return true;
    }
    if (!function_exists('wp_get_current_user')) {
        return false;   // too early in the request to know who it is
    }
    $user = wp_get_current_user();
    return $user && $user->exists() && in_array('administrator', (array) $user->roles, true);
}

/**
 * Keeps the Company Admin role in step with Administrator minus the denied capabilities, so the
 * Workforce One capabilities the plugin grants to Administrator (ews_*) are always included.
 * Written by the operator only (WP-CLI: new_company.sh, update_company.sh, the server's cron every minute), and compared
 * with the stored role itself, so a write that did not happen is never taken as done.
 */
function wfo_lockdown_sync_role(): void
{
    if (!wfo_lockdown_is_operator()) {
        return;
    }
    global $wpdb;
    $wanted = function (array $roles): ?array {
        $caps = array_filter((array) ($roles['administrator']['capabilities'] ?? []));
        foreach (wfo_lockdown_denied_caps() as $cap) {
            unset($caps[$cap]);
        }
        return $caps ? array_fill_keys(array_keys($caps), true) : null;
    };
    $same = function (array $roles, array $caps): bool {
        return isset($roles[WFO_COMPANY_ROLE]) && (array) ($roles[WFO_COMPANY_ROLE]['capabilities'] ?? []) == $caps;
    };
    $key = $wpdb->prefix . 'user_roles';
    $roles = (array) get_option($key);
    $caps = $wanted($roles);
    if ($caps === null || $same($roles, $caps)) {
        return;
    }
    // Different: read them again as they are now, and change this one role in one write.
    wp_cache_delete('alloptions', 'options');
    wp_cache_delete($key, 'options');
    $roles = (array) get_option($key);
    $caps = $wanted($roles);
    if ($caps === null) {
        return;
    }
    $roles[WFO_COMPANY_ROLE] = ['name' => 'Company Admin', 'capabilities' => $caps];
    update_option($key, $roles);
    wp_roles()->for_site();
}
add_action('init', 'wfo_lockdown_sync_role', 99);

// Belt and braces: a denied capability is never granted to anyone but an Administrator, whichever role holds it.
// (WordPress's own Editor role has unfiltered_html, and the Company Admin can make an Editor.)
add_filter('user_has_cap', function ($allcaps, $caps, $args, $user) {
    if ($user instanceof WP_User && !in_array('administrator', (array) $user->roles, true)) {
        foreach (wfo_lockdown_denied_caps() as $cap) {
            $allcaps[$cap] = false;
        }
    }
    return $allcaps;
}, 99, 4);

// Nobody but the operator may touch an Administrator account or hand out the Administrator role.
add_filter('map_meta_cap', function ($caps, $cap, $user_id, $args) {
    if (wfo_lockdown_is_operator()) {
        return $caps;
    }
    if (in_array($cap, ['edit_user', 'delete_user', 'remove_user', 'promote_user'], true) && !empty($args[0])) {
        $target = get_userdata((int) $args[0]);
        if ($target && in_array('administrator', (array) $target->roles, true)) {
            return ['do_not_allow'];
        }
    }
    return $caps;
}, 99, 4);

add_filter('editable_roles', function ($roles) {
    if (!wfo_lockdown_is_operator()) {
        unset($roles['administrator']);
    }
    return $roles;
});

// Last line: any attempt to give the Administrator role by someone else is reverted.
add_action('set_user_role', function ($user_id, $role) {
    if ($role === 'administrator' && !wfo_lockdown_is_operator()) {
        $user = new WP_User((int) $user_id);
        $user->set_role(WFO_COMPANY_ROLE);
    }
}, 10, 2);
add_action('user_register', function ($user_id) {
    if (wfo_lockdown_is_operator()) {
        return;
    }
    $user = new WP_User((int) $user_id);
    if (in_array('administrator', (array) $user->roles, true)) {
        $user->set_role('subscriber');
    }
});

// Operator accounts are not listed to the company (they cannot edit them anyway).
add_action('pre_get_users', function ($query) {
    if (is_admin() && !wfo_lockdown_is_operator()) {
        $exclude = (array) $query->get('role__not_in');
        $exclude[] = 'administrator';
        $query->set('role__not_in', array_values(array_unique($exclude)));
    }
});

// Locked options keep their value unless the operator changes them. In the roles, the company's own Workforce One
// permissions are let through (wfo_lockdown_allowed_roles()).
add_filter('pre_update_option', function ($value, $option, $old_value) {
    $locked = wfo_lockdown_locked_name((string) $option);
    if ($locked === '' || wfo_lockdown_is_operator()) {
        return $value;
    }
    global $wpdb;
    if ($locked !== $wpdb->prefix . 'user_roles' || $option !== $locked) {
        return $old_value;
    }
    $stored = wfo_lockdown_stored_roles();
    return $stored === null ? $old_value : wfo_lockdown_allowed_roles($value, $stored);
}, PHP_INT_MAX, 3);

// WordPress's hidden "All Settings" page writes any option by its name: closed to the company. The settings pages in
// the menu have their own lists and are not affected.
add_filter('allowed_options', function ($allowed) {
    if (!wfo_lockdown_is_operator()) {
        unset($allowed['options']);
    }
    return $allowed;
}, PHP_INT_MAX);

// Registration stays off and new users never default to Administrator, whatever the database says.
add_filter('option_users_can_register', function ($value) {
    return wfo_lockdown_is_operator() ? $value : 0;
});
add_filter('option_default_role', function ($value) {
    return $value === 'administrator' ? 'subscriber' : $value;
});

// Menus the Company Admin cannot use anyway are hidden; their screens stay blocked by capability.
add_action('admin_menu', function () {
    if (wfo_lockdown_is_operator()) {
        return;
    }
    remove_menu_page('plugins.php');
    remove_menu_page('themes.php');
    remove_menu_page('tools.php');
    remove_submenu_page('index.php', 'update-core.php');
}, 999);

add_action('admin_init', function () {
    if (wfo_lockdown_is_operator() || wp_doing_ajax()) {
        return;
    }
    global $pagenow;
    $blocked = ['plugins.php', 'plugin-install.php', 'plugin-editor.php', 'themes.php', 'theme-install.php',
        'theme-editor.php', 'customize.php', 'update-core.php', 'update.php', 'tools.php', 'import.php',
        'site-health.php'];
    // options.php only receives the settings forms and the "confirm the new admin email" links; opened any other way it lists
    // every option of the site.
    // phpcs:ignore WordPress.Security.NonceVerification -- only decides whether the page opens
    $all_settings = $pagenow === 'options.php' && ($_POST['action'] ?? '') !== 'update' && empty($_GET['adminhash']) && ($_GET['dismiss'] ?? '') !== 'new_admin_email';
    if ($all_settings || in_array($pagenow, $blocked, true)) {
        wp_die(esc_html__('This page is managed by Workforce One.', 'default'), '', ['response' => 403]);
    }
});
