<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/** WordPress hooks of the licensing module, registered only while WFO_HQ_URL is set (docs/tasks/licensing-observe.md). */
final class Hooks
{
    public const TICK = 'ews_license_tick';

    /** @param object $plugin */
    public static function register($plugin): void
    {
        add_action('ews_license_tick', [$plugin, 'license_tick']);
        add_action('admin_post_ews_license_refresh', [$plugin, 'license_refresh']);
    }

    /**
     * Phase 5: the Gate (docs/tasks/licensing-enforce.md §4.1), only while WFO_HQ_ENFORCE is true as well.
     * @param object $plugin
     * @param list<string> $cronHooks Support\Lifecycle::CRON_HOOKS
     */
    public static function registerEnforcement($plugin, array $cronHooks): void
    {
        add_action('admin_init', [$plugin, 'license_gate_admin'], 0);
        add_filter('rest_request_before_callbacks', [$plugin, 'license_gate_rest'], 0, 3);
        add_action('template_redirect', [$plugin, 'license_gate_front'], 0);
        add_action('all_admin_notices', [$plugin, 'license_admin_bar'], 0);
        foreach ($cronHooks as $hook) {
            add_action($hook, [$plugin, 'license_gate_cron'], PHP_INT_MIN);
        }
    }

    /**
     * Plan features (§7): a read and a write filter per feature option. They run before the option cache, so a
     * persistent object cache never stores the forced value, and the stored choice is never changed.
     * @param object $plugin
     * @param list<string> $features feature names (FeatureLocks::knownFrom)
     */
    public static function registerFeatureLocks($plugin, array $features): void
    {
        foreach ($features as $name) {
            add_filter('pre_option_ews_feature_' . $name, [$plugin, 'license_feature_read'], 10, 2);
            add_filter('pre_update_option_ews_feature_' . $name, [$plugin, 'license_feature_write'], 10, 3);
        }
    }
}
