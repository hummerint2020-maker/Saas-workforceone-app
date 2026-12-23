<?php
namespace WorkforceOne\Announcements;

if (!defined('ABSPATH')) exit;

/** WordPress hooks of the company announcements (3.31.205). Every handler refuses while the feature is off. */
final class Hooks
{
    /** @param object $plugin The plugin instance that implements the handlers. */
    public static function register($plugin): void
    {
        foreach (['save', 'send', 'edit', 'withdraw', 'times', 'pause', 'resume', 'discard', 'remind', 'confirm', 'export', 'file', 'pick'] as $a) add_action('admin_post_ews_announce_' . $a, [$plugin, 'announce_' . $a . '_action']);
        add_action('ews_announce_tick', [$plugin, 'announce_tick']);
        add_action('ews_announce_send', [$plugin, 'announce_send_event']);
    }
}
