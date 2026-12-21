<?php
namespace WorkforceOne\Licensing\Data;

if (!defined('ABSPATH')) exit;

final class WordPressStateStore implements StateStore
{
    public function load(): array
    {
        wp_cache_delete('ews_license_state', 'options'); // the cron and a button press may run side by side
        $state = get_option('ews_license_state');
        return is_array($state) ? $state : [];
    }

    public function save(array $state): void
    {
        update_option('ews_license_state', $state, false);
    }
}
