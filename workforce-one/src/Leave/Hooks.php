<?php
namespace WorkforceOne\Leave;

if (!defined('ABSPATH')) exit;

/** WordPress hooks of the Leave module (action names unchanged). */
final class Hooks
{
    /** @param object $plugin The plugin instance that implements the handlers. */
    public static function register($plugin): void
    {
        add_action('admin_post_ews_leave_type_save', [$plugin, 'admin_leave_type_save']);
        add_action('admin_post_ews_leave_balance_save', [$plugin, 'admin_leave_balance_save']);
        add_action('admin_post_ews_admin_leave_record', [$plugin, 'admin_admin_leave_record']);
        // Leave return (3.31.161): HR records "back at work"; the report puts a changed day back to leave.
        add_action('admin_post_ews_leave_return_record', [$plugin, 'admin_leave_return_record']);
        add_action('admin_post_ews_leave_day_restore', [$plugin, 'admin_leave_day_restore']);
        // Company holidays are not leave days (3.31.162): HR gives back the holidays charged before.
        add_action('admin_post_ews_leave_holiday_restore', [$plugin, 'admin_leave_holiday_restore']);
        add_action('admin_post_ews_vacation_request_create', [$plugin, 'leave_request_create']);
        add_action('admin_post_ews_vacation_request_respond', [$plugin, 'leave_request_respond']);
        add_action('admin_post_ews_leave_cancel', [$plugin, 'leave_cancel_request']);
        add_action('admin_post_ews_leave_cancel_respond', [$plugin, 'leave_cancel_respond']);
        // Leave attachments (3.31.174): always registered; each handler refuses while the feature is off.
        add_action('admin_post_ews_leave_file', [$plugin, 'leave_file_view']);
        add_action('admin_post_nopriv_ews_leave_file', 'auth_redirect');   // a link opened after the session ended: the login page, then the file
        add_action('admin_post_ews_leave_file_add', [$plugin, 'leave_file_add']);
        add_action('admin_post_ews_leave_file_remove', [$plugin, 'leave_file_remove']);
        // The most people away on one day, and closed days (3.31.226): always registered; each handler refuses while the feature is off.
        add_action('admin_post_ews_leave_days', [$plugin, 'leave_days_answer']);
        add_action('admin_post_ews_leave_limit_save', [$plugin, 'admin_leave_limit_save']);
        add_action('admin_post_ews_leave_limits_rows', [$plugin, 'admin_leave_limits_rows']);
        add_action('admin_post_ews_leave_limit_delete', [$plugin, 'admin_leave_limit_delete']);
        // The Leave page switched off (3.31.158): after notification_mark_landed (priority 1), so an opened notification is still marked read.
        add_action('template_redirect', [$plugin, 'leave_page_redirect'], 5);
    }
}
