<?php
namespace WorkforceOne\Journey;

if (!defined('ABSPATH')) exit;

/** WordPress hooks of the employee journey (3.31.222; the leaving: 3.31.224). Every handler refuses while the feature is off. */
final class Hooks
{
    /** @param object $plugin The plugin instance that implements the handlers. */
    public static function register($plugin): void
    {
        add_action('admin_post_ews_journey_open', [$plugin, 'journey_open_action']);
        add_action('admin_post_ews_journey_tick', [$plugin, 'journey_tick_action']);
        add_action('admin_post_ews_journey_undo', [$plugin, 'journey_undo_action']);
        add_action('admin_post_ews_journey_skip', [$plugin, 'journey_skip_action']);
        add_action('admin_post_ews_journey_add', [$plugin, 'journey_add_action']);
        add_action('admin_post_ews_journey_details', [$plugin, 'journey_details_action']);
        add_action('admin_post_ews_journey_day', [$plugin, 'journey_day_action']);
        add_action('admin_post_ews_journey_decline', [$plugin, 'journey_decline_action']);
        add_action('admin_post_ews_journey_reopen', [$plugin, 'journey_reopen_action']);
        add_action('admin_post_ews_journey_link', [$plugin, 'journey_link_action']);
        add_action('admin_post_ews_journey_unlink', [$plugin, 'journey_unlink_action']);
        add_action('admin_post_ews_journey_remind', [$plugin, 'journey_remind_action']);
        add_action('admin_post_ews_journey_list', [$plugin, 'journey_list_action']);
        add_action('admin_post_ews_journey_starter', [$plugin, 'journey_starter_action']);
        add_action('admin_post_ews_journey_groups', [$plugin, 'journey_groups_action']);
        add_action('admin_post_ews_journey_leave', [$plugin, 'journey_leave_action']);
        add_action('admin_post_ews_journey_told', [$plugin, 'journey_told_action']);
        add_action('admin_post_ews_journey_stay', [$plugin, 'journey_stay_action']);
        add_action('admin_post_ews_journey_review', [$plugin, 'journey_review_action']);
        add_action('ews_journey_tick', [$plugin, 'journey_tick']);
    }
}
