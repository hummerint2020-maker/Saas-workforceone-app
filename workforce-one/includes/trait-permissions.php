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

    /** @var array<int,bool> account_closed() of the marked users, for one request */
    private static $ews_closed_accounts=[];

    /** A WordPress user; for the signed-in one the object WordPress already holds, so asking about them reads nothing. */
    private function access_user($user_id){ return (int)$user_id===(int)get_current_user_id()?wp_get_current_user():get_userdata((int)$user_id); }

    /**
     * Did the employment behind this account end (3.31.230, docs/tasks/archived-access.md)? They were archived or made inactive (the mark, kept
     * beside their roles), and no active employee is linked to them now. A WordPress user who never was an employee is not closed.
     */
    private function account_closed($user_id,$user=null){
            $uid=(int)$user_id;
            if($uid<=0 || (is_multisite() && ms_is_switched()))return false;   // another company's page: its own employees decide there
            $user=$user?:$this->access_user($uid);
            if(!$user || empty($user->caps[AccountAccess::ENDED]))return false;
            if(!isset(self::$ews_closed_accounts[$uid]))self::$ews_closed_accounts[$uid]=!($uid===(int)get_current_user_id()?$this->current_employee():$this->people_employee_by_user($uid));
            return self::$ews_closed_accounts[$uid];
        }

    /** May this user still take part (an approver, the Finance user)? A WordPress administrator of the site may, archived or not. */
    private function account_open($user_id){ return !$this->account_closed($user_id) || user_can((int)$user_id,'manage_options'); }

    /** The signed-in person's access ended with their employment. */
    private function account_ended(){ return is_user_logged_in() && !$this->account_open(get_current_user_id()); }

    /** The user's own permissions as the database has them, not as this request remembers them. @return array<string,mixed>|null null: could not be read */
    private function access_caps($uid){
            global $wpdb;$wpdb->last_error='';
            wp_cache_delete((int)$uid,'user_meta');
            $caps=get_user_meta((int)$uid,$wpdb->get_blog_prefix().'capabilities',true);
            if(is_array($caps))return $caps;
            if($wpdb->last_error==='')return [];
            wp_cache_delete((int)$uid,'user_meta');   // WordPress would remember "no roles at all"
            return null;
        }

    /** Is anyone's account marked on this site? Kept with the version in an option that WordPress has read already, so a site where nobody left asks nothing. */
    private function access_any_marked(){ return $this->option('ews_access_marked')!==EWS_VERSION; }

    /** Somebody's is. It decides who is told of things, never who is let in, so nothing waits for it. */
    private function access_flag_marked(){
            if($this->access_any_marked())return;
            update_option('ews_access_marked',EWS_VERSION.' +',true);
            if($this->access_any_marked())return;
            wp_cache_delete('alloptions','options');wp_cache_delete('ews_access_marked','options');   // written by another request already: WordPress then keeps what it had read before
            if(!$this->access_any_marked())update_option('ews_access_marked',EWS_VERSION.' +',true);
        }

    /** Every account was looked at since the update. */
    private function access_marks_done(){ return in_array($this->option('ews_access_marked'),[EWS_VERSION,EWS_VERSION.' +'],true); }

    /**
     * The users to tell of something, without those whose employment ended (3.31.230): what is sent to everyone with a permission, or to one person, does not
     * follow someone who left to their phone. Reads nothing while nobody is marked; else the permissions of the people asked about, unless they were read already.
     * @param int[] $ids @return list<int>
     */
    private function still_here(array $ids){
            global $wpdb;
            $ids=array_values(array_unique(array_filter(array_map('intval',$ids))));
            if(!$ids || (is_multisite() && ms_is_switched()) || !$this->access_any_marked())return $ids;
            update_meta_cache('user',$ids);
            $key=$wpdb->get_blog_prefix().'capabilities';
            $known=$this->access_marks_done();   // until everyone who left is marked (or while the database refuses a mark), they are looked up
            return array_values(array_filter($ids,function($id)use($key,$known){
                $c=get_user_meta($id,$key,true);
                if(is_array($c) && !empty($c[AccountAccess::ENDED]))return $this->account_open($id);
                return $known || $this->services()->people()->userActive($id)!==false || user_can($id,'manage_options');
            }));
        }

    /** Who has this permission and still works here (or never was an employee). @return list<int> */
    private function permission_holders($cap){
            return $this->still_here($this->access_ids(['capability'=>(string)$cap]));
        }

    /** Archived or inactive (true): the mark is set; an active employee's again (false): it goes. Nothing is written when it is so already. @return bool|null it changed; null: it could not be written */
    private function access_mark($user_id,$ended){
            $uid=(int)$user_id;
            if($uid<=0)return false;
            $caps=$this->access_caps($uid);
            if($caps===null)return null;   // written now, the mark would be all that is left of their roles
            $user=$this->access_user($uid);   // the signed-in one: closed for the rest of this request too
            unset(self::$ews_closed_accounts[$uid]);
            if($ended && !empty($caps[AccountAccess::ENDED]))$this->access_flag_marked();
            if(!$user || !empty($caps[AccountAccess::ENDED])===(bool)$ended)return false;
            if($ended && is_multisite() && !is_user_member_of_blog($uid))return false;   // no longer in this company: a mark would make them a member again
            if($ended)$this->access_flag_marked();
            $user->caps=$caps;
            if($ended)$user->add_cap(AccountAccess::ENDED);else $user->remove_cap(AccountAccess::ENDED);
            $caps=$this->access_caps($uid);   // add_cap() does not say whether the database took it
            return $caps!==null && !empty($caps[AccountAccess::ENDED])===(bool)$ended?true:null;
        }

    /** They are active again. Somebody else may have archived them in the same moment: then the mark stays. @return bool it was closed until now */
    private function access_restore($uid){
            if(!$this->access_any_marked() || $this->access_mark($uid,false)!==true)return false;
            if($this->services()->people()->userActive($uid)!==false)return true;
            $this->access_mark($uid,true);
            return false;
        }

    /** @param array<string,mixed> $args @return list<int> get_users(): WordPress keeps the answer for the request in the form it was first asked for, ids or rows with an ID */
    private function access_ids(array $args){ return array_values(array_map(static function($u){return (int)(is_object($u)?$u->ID:$u);},(array)get_users($args+['fields'=>['ID']]))); }

    /** @return list<int> */
    private function access_marked_users(){ return $this->access_ids(['capability'=>AccountAccess::ENDED]); }

    /**
     * Everyone who left is marked, and nobody who works here is: after an update (init), for the people archived before, 200 of them a request; and
     * daily (ews_privacy_cleanup), for a mark that could not be written and for employees changed outside the plugin. One request at a time.
     * @param int $most how many accounts to change now (2,000 in the daily job)
     */
    public function access_marks_sync($most=2000){
            $this->ews_with_lock('access_marks',function()use($most){
                global $wpdb;$wpdb->last_error='';
                $people=$this->services()->people();
                // Each read is looked at by itself (the next one forgets its error). Not read: tried again on the next request or the next day.
                $gone=$people->endedUserIds();if($wpdb->last_error!=='')return;
                $marked=$this->access_marked_users();if($wpdb->last_error!=='')return;
                $here=array_map('intval',$people->activeUserIds());if($wpdb->last_error!=='')return;
                $todo=array_values(array_diff($gone,$marked));
                // Only the users that are still there (on a network: in this company). The others have nothing to close, and would be looked at for ever.
                if($todo){$todo=array_values(array_intersect($todo,$this->access_ids(['include'=>$todo])));if($wpdb->last_error!=='')return;}
                $me=(int)get_current_user_id();
                if(in_array($me,$todo,true))$todo=array_values(array_unique(array_merge([$me],$todo)));   // who asks for this page is not left for a later one
                $now=array_slice($todo,0,$most);
                if($now)cache_users($now);
                $all=true;
                foreach($now as $uid)if($this->access_mark($uid,true)===null)$all=false;
                // The list of who works here is from before: whoever is being archived right now is marked and still on it.
                foreach(array_slice(array_intersect($marked,$here),0,$most) as $uid)if($this->services()->people()->userActive($uid))$this->access_restore($uid);
                $done=EWS_VERSION.($marked||$todo?' +':'');
                if(!$all || $wpdb->last_error!=='')set_transient('ews_access_retry',1,5*MINUTE_IN_SECONDS);   // one that could not be written: not tried again by every request
                elseif(count($todo)<=$most && $this->option('ews_access_marked')!==$done){
                    update_option('ews_access_marked',$done,true);
                    if($done===EWS_VERSION && $this->access_marked_users())$this->access_flag_marked();   // archived since the list was read
                }
            },null,0);
        }

    /**
     * Once for each version, and again when the plugin is switched off and on; people archived while an older version's files were put back wait for the daily job. Until everyone is marked (another request is doing it, or the database
     * refused a mark), whoever asks for this page is looked up here: a mark that could not be written leaves nobody's account open.
     */
    public function access_marks_once(){
            if($this->access_marks_done())return;
            if(!get_transient('ews_access_retry'))$this->access_marks_sync(200);
            if($this->access_marks_done() || !is_user_logged_in() || (is_multisite() && ms_is_switched()))return;
            $me=wp_get_current_user();
            if(empty($me->caps[AccountAccess::ENDED]) && $this->services()->people()->userActive((int)$me->ID)===false){$me->caps[AccountAccess::ENDED]=true;unset(self::$ews_closed_accounts[(int)$me->ID]);}
        }

    /** set_user_role, add_user_role: a role of ours given in WordPress → Users to someone who left and is linked to no employee any more: they may come in with it. */
    public function access_role_given($user_id,$role){
            $uid=(int)$user_id;
            if((is_multisite() && ms_is_switched()) || !isset($this->role_defs()[(string)$role]))return;
            $user=get_userdata($uid);
            if(!$user || empty($user->caps[AccountAccess::ENDED]) || $this->people_user_is_linked($uid))return;
            if($this->access_mark($uid,false)!==true)return;
            $this->audit('employee_access_given','user',$uid,'WordPress user #'.$uid.' / access given again with the role '.$this->role_defs()[(string)$role]['name']);
        }

    /**
     * user_has_cap (last): the plugin's permissions of a closed account open nothing, whatever their role. The role itself stays, so someone made
     * active again has it back.
     */
    public function closed_account_caps($allcaps,$caps,$args,$user){
            if(!empty($allcaps['manage_options']))return $allcaps;
            foreach((array)$caps as $cap){
                if(AccountAccess::isOurs((string)$cap) && !empty($allcaps[$cap]) && $this->account_closed($user->ID,$user))return AccountAccess::without((array)$allcaps);
            }
            return $allcaps;
        }

    /** admin_init, admin_page_access_denied and wp_admin_page_not_found (first): our pages and actions that ask for a signed-in person, or for one user by name (Finance, an approver), and not for a permission. */
    public function closed_account_gate(){
            // The name as WordPress will run it: admin-post cleans what was sent, still with its slashes, and admin-ajax takes it as it is.
            // phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput -- only compared with the names of our pages and actions; nothing is saved
            $action=is_scalar($_REQUEST['action']??'')?(string)($_REQUEST['action']??''):'';
            $page=isset($GLOBALS['plugin_page'])&&is_string($GLOBALS['plugin_page'])?$GLOBALS['plugin_page']:(is_scalar($_GET['page']??'')?(string)wp_unslash($_GET['page']??''):'');
            // phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
            if(!AccountAccess::refuses($action,$page) && !AccountAccess::refuses(sanitize_text_field($action),''))return;
            if($this->account_ended())wp_die(esc_html__('Your employee record is no longer active, so this page is closed. If this is a mistake, ask HR.','workforce-one'),'',['response'=>403]);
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
