<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\People\AccountAccess;

/**
 * Permissions: the plugin's capabilities and roles, can() and wp-admin access.
 */
trait EWS_Permissions_Trait {


    private function permission_defs(){
            return [
                'ews_view_dashboard'=>'View Dashboard',
                'ews_view_people'=>'View People',
                'ews_manage_employees'=>'Manage Employees',
                'ews_manage_schedule'=>'Manage Weekly Schedule',
                'ews_manage_attendance'=>'Manage Attendance',
                'ews_view_reports'=>'View Reports',
                'ews_manage_time'=>'Manage Sign In / Out',
                'ews_manage_auto_attendance'=>'Manage Auto Attendance',
                'ews_view_audit_log'=>'View Audit Log',
                'ews_manage_locations'=>'Manage Locations',
                'ews_manage_settings'=>'Manage Settings',
                'ews_manage_tasks'=>'Manage Tasks',
                'ews_manage_roles'=>'Manage Roles & Permissions',
                'ews_manage_payroll'=>'Manage Payroll',
                'ews_manage_corrections'=>'Manage Attendance Corrections',   // 3.31.74: HR — the second level, direct corrections, the wp-admin page
                'ews_manage_employee_branches'=>'Manage Employee Branches',   // 3.31.72: a manager with it changes their department's people's branches
                // 3.31.76 daily workers: the wp-admin page; foreman of assigned sites (the app's My sites); pays sites; sees full national IDs (audited).
                'ews_manage_daily_workers'=>'Manage Daily Workers',
                'ews_dw_foreman'=>'Foreman (daily workers)',
                'ews_dw_cashier'=>'Pay daily workers',
                'ews_view_national_ids'=>'View national IDs',
                'ews_view_system_health'=>'View System Health',   // 3.31.110: code paths, query shapes and slow endpoints
                'ews_week_lock_override'=>'Edit a locked week',   // 3.31.121: change the schedule of a final week (audited)
                'ews_manage_hr_letters'=>'Manage HR letters',   // HR letters (HL3): the HR letters page, files, direct letters, types and letterhead
                // AI on reports (3.31.172): asking (a manager about their own department) and the weekly summary. Shown on the Roles page while either is on.
                'ews_ai_reports_ask'=>'Ask AI about reports',
                'ews_ai_summary_view'=>'See the AI weekly summary',
                'ews_manage_messages'=>'Manage system messages',   // 3.31.166: edit the texts the plugin shows (System messages page)
                'ews_view_leave_files'=>'See leave attachments',   // 3.31.174: every leave's files (HR); shown on the Roles page while leave attachments are on
            ];
        }

    /** What the Roles page lists and saves: with announcements made once on this site (3.31.205), its two permissions first, and the office days report's (3.31.220). They are not in permission_defs(): having one must not open wp-admin. */
    private function role_permission_defs(){
            return array_merge($this->option('ews_announcements_made')?$this->announce_permission_defs():[],$this->option('ews_office_days_made')?$this->office_days_permission_defs():[],$this->permission_defs());
        }

    private function role_defs(){
            return [
                // Salaries: only WordPress administrators until a role is given "Manage Payroll" on the Roles page.
                'ews_administrator'=>['name'=>'EWS Administrator','caps'=>array_values(array_diff(array_keys($this->permission_defs()),['ews_manage_payroll','ews_view_national_ids','ews_view_system_health']))],   // the AI ones too (owner: admins ask and see the summary)
                'ews_manager'=>['name'=>'EWS Manager','caps'=>['ews_view_dashboard','ews_view_people','ews_manage_employees','ews_manage_schedule','ews_manage_attendance','ews_view_reports','ews_manage_time','ews_manage_auto_attendance','ews_view_audit_log','ews_manage_locations','ews_manage_settings','ews_manage_tasks','ews_ai_reports_ask']],
                'ews_supervisor'=>['name'=>'EWS Supervisor','caps'=>['ews_view_dashboard','ews_view_people','ews_manage_schedule','ews_manage_attendance','ews_view_reports','ews_manage_time']],
                'ews_employee'=>['name'=>'EWS Employee','caps'=>['ews_view_people']],
                'ews_foreman'=>['name'=>'EWS Site Foreman','caps'=>['ews_dw_foreman']],
            ];
        }

    /** @var array<int,bool> account_closed() by user, for one request */
    private static $ews_closed_accounts=[];

    /**
     * Did the employment behind this account end (3.31.230, docs/tasks/archived-access.md)? Employees of this site are linked to it, and none is
     * active. The rule of the mobile app (api_account_gate()). A WordPress user with no employee is not closed.
     */
    private function account_closed($user_id){
            $uid=(int)$user_id;
            if($uid<=0 || (is_multisite() && ms_is_switched()))return false;   // another company's page: its own employees decide there
            if(!isset(self::$ews_closed_accounts[$uid])){
                $active=$uid===(int)get_current_user_id()?$this->current_employee():$this->people_employee_by_user($uid);
                self::$ews_closed_accounts[$uid]=!$active && $this->people_user_is_linked($uid);
            }
            return self::$ews_closed_accounts[$uid];
        }

    /** The signed-in person's access ended with their employment. A WordPress administrator of the site keeps theirs. */
    private function account_ended(){
            return is_user_logged_in() && !current_user_can('manage_options') && $this->account_closed(get_current_user_id());
        }

    /**
     * user_has_cap (last): the plugin's permissions of a closed account open nothing, whatever their role. The role itself stays, so someone made
     * active again has it back. Asked only when the permission would be given, so it costs nothing for anyone without it.
     */
    public function closed_account_caps($allcaps,$caps,$args,$user){
            if(!empty($allcaps['manage_options']))return $allcaps;
            foreach((array)$caps as $cap){
                if(AccountAccess::isOurs((string)$cap) && !empty($allcaps[$cap]) && $this->account_closed($user->ID))return AccountAccess::without((array)$allcaps);
            }
            return $allcaps;
        }

    /** admin_init, admin_page_access_denied and wp_admin_page_not_found (first): our pages and actions that ask for a signed-in person, or for one user by name (Finance, an approver), and not for a permission. */
    public function closed_account_gate(){
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only compared with the names of our pages and actions; nothing is saved
            $action=sanitize_key(wp_unslash($_REQUEST['action']??''));$page=sanitize_key(wp_unslash($_GET['page']??''));
            if(!AccountAccess::refuses($action,$page) || !$this->account_ended())return;
            wp_die(esc_html__('Your employee record is no longer active, so this page is closed. If this is a mistake, ask HR.','workforce-one'),'',['response'=>403]);
        }

    private function can($cap){
            return current_user_can('manage_options') || current_user_can($cap);
        }

    private function has_ews_admin_access(){
            if(!is_user_logged_in())return false;
            if(current_user_can('manage_options'))return true;
            foreach(array_keys($this->permission_defs()) as $cap){
                if(current_user_can($cap))return true;
            }
            return false;
        }
}
