<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Attendance\BreakRules;

/**
 * Breaks: settings, today's sessions, start / resume from the Sign In page, and the reminder and
 * manager escalation cron events.
 */
trait EWS_Breaks_Trait {


        private function break_enabled(){
            return (bool)$this->option('ews_feature_breaks');
        }

        private function break_per_day(){
            $n=(int)$this->option('ews_breaks_per_day');
            return max(1,min(20,$n));
        }

        private function break_duration_minutes(){
            $n=(int)$this->option('ews_break_duration_minutes');
            return max(1,min(480,$n));
        }

        private function break_escalation_minutes(){
            $n=(int)$this->option('ews_break_manager_alert_minutes');
            return max($this->break_duration_minutes()+1,min(1440,$n));
        }

        private function break_sessions_today($employee_id){
            return $this->services()->attendanceLog()->breakSessions((int)$employee_id,(string)$this->attendance_day($employee_id));
        }

        private function break_open_session($employee_id){
            return $this->services()->attendanceLog()->openBreak((int)$employee_id,(string)$this->attendance_day($employee_id));
        }

        private function break_remaining($employee_id){
            return max(0,$this->break_per_day()-count($this->break_sessions_today($employee_id)));
        }

        private function break_redirect($args=[]){
            $url=wp_get_referer(); if(!$url||strpos($url,'admin-post.php')!==false)$url=$this->app_home_url();
            $url=remove_query_arg(['break_success','break_error','ews_note_sig','leave_sent','leave_error','early_error','time_success','time_error','overtime_sent','overtime_error','saved','imported','grid_saved','time_reset','time_saved'],$url);
            $url=add_query_arg('ews_view','time',$url);
            if($args)$url=add_query_arg($args,$url);
            wp_safe_redirect($url); exit;
        }

        private function break_manager_user_ids(){
            // 3.31.199 (docs/tasks/employee-accounts.md §2b): with the switch on, the company admin gets the alert, and on a
            // hosted site the Administrators (the operator's support account) no longer do. Off: the code below, as before.
            if((bool)$this->option('ews_feature_break_escalation_company_admin')){
                $hosted=defined('WFO_LOCKDOWN_VERSION');
                $by=[];
                foreach(\WorkforceOne\Attendance\BreakRecipients::roles(true,$hosted) as $role){
                    $by[$role]=array_map('intval',wp_list_pluck(get_users(['role__in'=>[$role],'fields'=>['ID']]),'ID'));
                }
                $admins=$hosted?array_map('intval',wp_list_pluck(get_users(['role__in'=>['administrator'],'fields'=>['ID']]),'ID')):[];
                return \WorkforceOne\Attendance\BreakRecipients::pick($by,true,$hosted,$admins);
            }
            $ids=[];
            $users=get_users(['role__in'=>['ews_manager','ews_supervisor','ews_administrator'],'fields'=>['ID']]);
            foreach($users as $u)$ids[]=(int)$u->ID;
            // Native administrators can manage Workforce One too.
            $admins=get_users(['role__in'=>['administrator'],'fields'=>['ID']]);
            foreach($admins as $u)$ids[]=(int)$u->ID;
            return array_values(array_unique(array_filter($ids)));
        }

        /*
         * Start / Resume from the Sign In page: adapters over AttendanceService (startBreak(),
         * resumeBreak(); rules in src/Attendance/BreakRules.php). Same checks, order and messages
         * as before 3.31.46; a concurrent second request can no longer open a second break.
         */
        public function break_start(){
            if(!$this->break_enabled())$this->break_redirect($this->flash_args('break_error','Break Management is currently disabled.'));
            if(!is_user_logged_in())wp_die('You must be logged in.');
            check_admin_referer('ews_break_start');
            $r=$this->attendance_service()->startBreak();
            if(!$r->ok)$this->break_redirect($this->flash_args('break_error',$this->break_error_message($r->code)));
            $this->break_redirect($this->flash_args('break_success','Break started successfully.'));
        }

        public function break_resume(){
            if(!$this->break_enabled())$this->break_redirect($this->flash_args('break_error','Break Management is currently disabled.'));
            if(!is_user_logged_in())wp_die('You must be logged in.');
            check_admin_referer('ews_break_resume');
            $r=$this->attendance_service()->resumeBreak();
            if(!$r->ok)$this->break_redirect($this->flash_args('break_error',$this->break_error_message($r->code)));
            $this->break_redirect($this->flash_args('break_success',$this->break_ended_message((int)$r->details['minutes'])));
        }

        /** Text of the "Break Ended" notification and of the Resume message. */
        private function break_ended_message($minutes){
            $minutes=(int)$minutes;
            /* translators: %d: minutes */
            return sprintf(_n('Your break ended. Duration: %d minute.','Your break ended. Duration: %d minutes.',$minutes,'workforce-one'),$minutes);
        }

        /** The Web message for a BreakRules code (the texts of 3.31.45). */
        private function break_error_message($code){
            $m=[
                BreakRules::BREAKS_DISABLED=>'Break Management is currently disabled.',
                BreakRules::ATTENDANCE_DISABLED=>'Attendance tracking is disabled for this employee.',
                BreakRules::NO_EMPLOYEE=>'Employee account is not linked.',
                BreakRules::NOT_WORKING_DAY=>'Breaks are available only on a working day.',
                BreakRules::NOT_SIGNED_IN=>'You must Sign In before starting a break.',
                BreakRules::ALREADY_SIGNED_OUT=>'You have already signed out today.',
                BreakRules::ALREADY_ON_BREAK=>'You are already on a break.',
                BreakRules::NO_BREAKS_LEFT=>'No break sessions remain today.',
                BreakRules::NO_OPEN_BREAK=>'No open break was found.',
                BreakRules::SAVE_FAILED=>'Unable to start your break. Please try again.',
            ];
            if($code===\WorkforceOne\Attendance\AttendanceResult::SUBSCRIPTION)return $this->license_closed_text($this->license_mode());
            return $m[$code]??'Unable to record this action.';
        }

        public function break_duration_reminder($session_id){
            if(!$this->break_enabled())return;
            $this->services()->breakCron()->remind((int)$session_id);
        }

        public function break_manager_escalation($session_id){
            if(!$this->break_enabled())return;
            $this->services()->breakCron()->escalate((int)$session_id);
        }

        /** The reminder and the manager escalation cron events of a new break. */
        private function break_schedule_events($id){
            $now_utc=current_time('timestamp',true);
            wp_schedule_single_event($now_utc+($this->break_duration_minutes()*60),'ews_break_duration_reminder',[$id]);
            wp_schedule_single_event($now_utc+($this->break_escalation_minutes()*60),'ews_break_manager_escalation',[$id]);
        }

        /** Cancels the two cron events of a break: the reminder, then the manager escalation. */
        private function break_clear_events($id){
            wp_clear_scheduled_hook('ews_break_duration_reminder',[(int)$id]);
            wp_clear_scheduled_hook('ews_break_manager_escalation',[(int)$id]);
        }

        /** The "Break Ended" notification. */
        private function break_notify_ended($emp,$id,$minutes){
            $this->notify((int)$emp->wp_user_id,'break',__('Break Ended','workforce-one'),$this->break_ended_message($minutes),['entity_id'=>(int)$id,'url'=>add_query_arg('ews_view','time',$this->app_home_url())]);
        }

        private function break_ui_data($employee_id){
            $sessions=$this->break_sessions_today($employee_id);
            $open=null; foreach($sessions as $s){if($s->status==='Open'){$open=$s;break;}}
            return ['sessions'=>$sessions,'open'=>$open,'remaining'=>max(0,$this->break_per_day()-count($sessions)),
                'allowed'=>$this->break_per_day(),'duration'=>$this->break_duration_minutes(),'escalation'=>$this->break_escalation_minutes()];
        }
}
