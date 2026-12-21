<?php
namespace WorkforceOne\Licensing\Data;

if (!defined('ABSPATH')) exit;

final class WordPressStateStore implements StateStore
{
    private const LOCK_WAIT = 5;

    public function load(): array
    {
        wp_cache_delete('ews_license_state', 'options'); // the cron and a button press may run side by side
        wp_cache_delete('notoptions', 'options');        // a request that started before the option existed
        $state = get_option('ews_license_state');
        return is_array($state) ? $state : [];
    }

    public function update(callable $change): bool
    {
        global $wpdb;
        // A MySQL named lock, per database and table prefix (several sites can share one MySQL server). Never held across
        // the call to HQ: only around one read and one write. If it cannot be had in 5 seconds the change goes ahead anyway.
        $name = 'ews_license_' . substr(md5((string) $wpdb->dbname . '|' . $wpdb->prefix), 0, 16);
        $locked = (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, self::LOCK_WAIT)) === '1';
        try {
            $next = $change($this->load());
            if (!is_array($next)) {
                return false;
            }
            update_option('ews_license_state', $next, false);
            return true;
        } finally {
            if ($locked) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
            }
        }
    }
}
