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
}
