<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Settings\NotificationSettings;
use WorkforceOne\Settings\RolePermissions;
use WorkforceOne\Support\Picker;

/**
 * wp-admin "Roles & Permissions" and "Notification Settings".
 * Rules: src/Settings/RolePermissions.php, src/Settings/NotificationSettings.php.
 * Behaviour: tests/e2e_settings_pages.py.
 */
trait EWS_Settings_Pages_Trait {

    /* ------------------------------------------------------------------ roles */

    /** @return array<string, array<string, bool>> the matrix as the roles hold it now */
    private function roles_matrix(){
        $saved=$this->option('ews_role_permissions');
        $matrix=[];
        foreach($this->role_defs() as $slug=>$def){
            $role=get_role($slug);
            $current=$role?(array)$role->capabilities:[];
            foreach(array_keys($this->role_permission_defs()) as $cap){
                $matrix[$slug][$cap]=RolePermissions::desired(is_array($saved[$slug]??null)?$saved[$slug]:null,$current,$cap,in_array($cap,$def['caps'],true) || in_array($cap,$this->announce_role_defaults()[$slug]??[],true) || in_array($cap,$this->office_days_role_defaults()[$slug]??[],true));
            }
        }
        return $matrix;
    }

    /** The roles as the database holds them now, not as this request loaded them. @return \WP_Roles */
    private function roles_reload(){
        $r=wp_roles();
        foreach(['alloptions',$r->role_key,'ews_role_permissions'] as $k)wp_cache_delete($k,'options');
        $r->for_site();
        return $r;
    }

    /**
     * A person's Save. Applies the matrix: on = granted, off = removed (never stored as false), and remembers it. All under one lock (3.32.2): the roles
     * are read again, written once and read back, because a site can refuse the write (a hosted site's lockdown;
     * docs/tasks/hosted-role-permissions.md).
     * @param callable():array<string, array<string, bool>> $build the matrix, built while the lock is held
     * @param bool $asked someone pressed Save: what was refused is not remembered as if it had been applied
     * @return array<string, list<string>>|null role => permissions that were not applied; null = someone else is saving, nothing done
     */
    private function roles_apply(callable $build,$asked=false){
        return $this->ews_with_lock('roles',function()use($build,$asked){return $this->roles_apply_now($build,$asked);});
    }

    /** roles_apply()'s work, for a caller that holds the lock. @return array<string, list<string>> */
    private function roles_apply_now(callable $build,$asked){
        $r=$this->roles_reload();
        $before=$this->roles_matrix();$matrix=$build();
        $new=RolePermissions::applied($r->roles,$matrix);
        if(!$r->use_db){   // roles set by code ($wp_user_roles): WordPress keeps them for this request only
            foreach($matrix as $slug=>$caps)if($r->is_role($slug))foreach($caps as $cap=>$on){if($on)$r->add_cap($slug,$cap);else $r->remove_cap($slug,$cap);}
        }elseif($new!==$r->roles){
            update_option($r->role_key,$new);
            $r=$this->roles_reload();
        }
        $refused=$asked?RolePermissions::refused($matrix,$before,$r->roles):[];
        update_option('ews_role_permissions',RolePermissions::remembered($matrix,$refused),false);
        return $asked?$refused:RolePermissions::differences($matrix,$r->roles);
    }

    /**
     * Runs on activation / schema upgrades: creates the roles and migrates stored "false" caps.
     * @return array<string, list<string>> what the roles still do not hold
     */
    private function ensure_roles_permissions(){
        $run=function(){
            $this->roles_reload();
            foreach($this->role_defs() as $slug=>$def){
                if(!get_role($slug))add_role($slug,$def['name'],['read'=>true]);
            }
            $left=$this->roles_apply_now(function(){return $this->roles_matrix();},false);
            // WordPress admin menus evaluate the capability directly; make sure
            // the native Administrator role can see all EWS admin pages.
            $admin=get_role('administrator');
            if($admin){
                foreach($this->permission_defs() as $cap=>$label)$admin->add_cap($cap,true);
            }
            return $left;
        };
        $left=$this->ews_with_lock('roles',$run);
        return $left===null?$run():$left;   // it runs once per upgrade or switch-on: never skipped because someone is saving
    }

    /**
     * Filter ews_ensure_roles: tools/update_company.sh runs it as the operator after an update, whoever ran the database upgrade
     * (3.32.2). @return array<string, list<string>> what the roles still do not hold
     */
    public function roles_ensure_now(){ return $this->ensure_roles_permissions(); }

    public function admin_roles(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        if(!$this->can('ews_manage_roles'))wp_die('Access denied');
        // The AI permissions show only while an AI feature is on (3.31.172): with both off the page is as before.
        $roles=$this->role_defs();$matrix=$this->roles_matrix();
        $shown=array_diff_key($this->role_permission_defs(),array_flip(array_merge($this->ai_hidden_caps(),$this->leave_files_hidden_caps(),$this->announce_hidden_caps(),$this->office_days_hidden_caps())));
        $refused=RolePermissions::unpack(sanitize_text_field(wp_unslash($_GET['roles_refused']??'')),$roles,$shown);
        // Boxes the roles do not follow, on a hosted site only: choices "saved" there before 3.32.2 never took effect.
        $pending=defined('WFO_LOCKDOWN_VERSION')?RolePermissions::shown(RolePermissions::differences($matrix,wp_roles()->roles),$shown):[];
        $this->print_template('admin/roles',[
            'roles'=>$roles,'permissions'=>$shown,'matrix'=>$matrix,
            'refused'=>RolePermissions::describe($refused,$roles,$shown).($refused && !empty($_GET['roles_more'])?'; …':''),   // 3.32.2: what the last Save could not change
            'pending'=>RolePermissions::describe($pending,$roles,$shown),   // ...and boxes below that the roles do not follow yet
            'saved'=>'saved'===sanitize_key(wp_unslash($_GET['roles_notice']??'')),
            'error'=>'busy'===sanitize_key(wp_unslash($_GET['roles_error']??''))?__('Someone else was saving the permissions at the same moment, so yours were not saved. Please try again.','workforce-one'):('lockout'===sanitize_key(wp_unslash($_GET['roles_error']??''))?'You cannot remove "Manage Roles & Permissions" from every role you hold: you would lose access to this page. Ask a WordPress administrator to make that change.':null),
            'post_url'=>admin_url('admin-post.php'),'announce'=>$this->announce_grants_view(),   // announcements (3.31.205): null while off
            'office_days'=>$this->office_days_grants_view(),   // the office days report (3.31.220): null while off
        ]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    public function admin_roles_save(){
        if(!$this->can('ews_manage_roles'))wp_die('Access denied');
        check_admin_referer('ews31_roles_save');
        $matrix=RolePermissions::fromPost(map_deep(wp_unslash($_POST['roles']??[]),'sanitize_text_field'),array_keys($this->role_defs()),array_keys($this->role_permission_defs()));
        // Permissions not on the page (the AI ones while both AI features are off) keep what they are.
        $hidden=array_merge($this->ai_hidden_caps(),$this->leave_files_hidden_caps(),$this->announce_hidden_caps(),$this->office_days_hidden_caps());   // and See leave attachments, announcements while those are off
        $build=function()use($matrix,$hidden){
            if($hidden){$now=$this->roles_matrix();foreach($matrix as $slug=>$caps)foreach($hidden as $cap)$matrix[$slug][$cap]=!empty($now[$slug][$cap]);}
            return $matrix;
        };
        $page=admin_url('admin.php?page=ews31-roles');
        if(RolePermissions::locksOut($matrix,(array)wp_get_current_user()->roles,current_user_can('manage_options'))){
            wp_safe_redirect(add_query_arg('roles_error','lockout',$page));exit;
        }
        $refused=$this->roles_apply($build,true);
        if($refused===null){wp_safe_redirect(add_query_arg('roles_error','busy',$page));exit;}
        $this->audit('roles_permissions_update','role',0,'Updated EWS role permissions'.($refused?'; not applied, the site refused: '.RolePermissions::pack($refused,100):''));
        $page=add_query_arg($this->announce_grants_save(wp_unslash($_POST)),$page);   // one person's announcements permission (3.31.205): only while on
        $page=add_query_arg($this->office_days_grants_save(wp_unslash($_POST)),$page);
        $told=RolePermissions::shown($refused,array_diff_key($this->role_permission_defs(),array_flip($hidden)));   // what the person changed; the rest is in the Audit Log
        wp_safe_redirect(add_query_arg($told?['roles_refused'=>RolePermissions::pack($told)]+(count($told,COUNT_RECURSIVE)-count($told)>RolePermissions::PACK?['roles_more'=>1]:[]):['roles_notice'=>'saved'],$page));exit;
    }

    /**
     * "Give ... to one person" on the Roles page (3.31.205 announcements; 3.31.220 also the office days report): the people who have it and
     * those it can be given to. View: templates/admin/role-grants.php.
     * @param array<int,string> $grants employee id => level @param string $bad the query key that says the added person was not found
     * @return array<string,mixed>
     */
    private function person_grants_view(array $grants,$bad){
        $people=$this->people_by_ids(array_keys($grants));
        $names=$this->people_department_names();$tree=$grants?$this->org_tree():null;
        $rows=[];
        foreach($grants as $id=>$l){
            $p=$people[$id]??null;
            if(!$p)continue;
            $under=$tree->underCount($id);
            $rows[]=['id'=>$id,'name'=>(string)$p->name,'left'=>!(int)($p->active??1),'dept'=>$names[(int)($p->department_id??0)]??'','under'=>$under,'level'=>$l];
        }
        usort($rows,function($a,$b){return strcasecmp($a['name'],$b['name']);});
        $list=[];
        foreach((array)$this->people_active_list() as $e)if(!isset($grants[(int)$e->id]))$list[]=Picker::label((string)$e->name,(int)$e->id);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the message after saving
        return ['rows'=>$rows,'list'=>$list,'bad'=>isset($_GET[$bad])];
    }

    /**
     * Saves that box. @param array<string,mixed> $post unslashed @param string $prefix of its fields @param array<int,string> $now
     * @param callable(array<int,string>,mixed,int,string):array<int,string> $merge @param callable(array<int,string>):void $save
     * @return array<string,string> extra query args
     */
    private function person_grants_save(array $post,$prefix,array $now,callable $merge,callable $save,$action,$label){
        $add=Picker::parse((string)($post[$prefix.'_add']??''));
        $bad=$add<0 || ($add>0 && !$this->people_active_id($add));
        $new=$merge($now,$post[$prefix.'_grants']??[],$bad?0:$add,sanitize_key((string)($post[$prefix.'_add_level']??'')));
        if($new!==$now){
            $save($new);
            $names=$this->people_names_by_ids(array_keys($new+$now));$t=[];
            foreach($new+$now as $id=>$x)if(($new[$id]??'')!==($now[$id]??''))$t[]=($names[$id]??'#'.$id).': '.($now[$id]??'none').' → '.($new[$id]??'none');
            $this->audit($action,'role',0,$label.': '.implode('; ',$t));
        }
        return $bad?[$prefix.'_bad'=>'1']:[];
    }

    /* ------------------------------------------------------------------ notifications */

    private function notifications_redirect($args){
        wp_safe_redirect(add_query_arg($args,admin_url('admin.php?page=ews31-notifications')));
        exit;
    }

    public function admin_notification_settings(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        if(!$this->can('ews_manage_settings'))wp_die('Access denied');
        global $wpdb;
        $push_table=$this->push_table();
        $total=$this->people_active_count(0,true);
        $configured=(bool)($this->option('ews_vapid_public_key') && $this->option('ews_vapid_private_key'));
        $ready=$configured?(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT user_id) FROM %i WHERE user_id IN (SELECT wp_user_id FROM %i WHERE active=1 AND wp_user_id>0)",$push_table,$this->employees)):0;
        $notices=['policy'=>'Notification policy updated successfully.','retention'=>'Notification retention saved.'];
        $notice=$notices[sanitize_key($_GET['notifications_notice']??'')]??null;
        if(isset($_GET['push_sent']))$notice=sprintf('Push test sent to %d device(s). Expired: %d. Errors: %d.',(int)$_GET['push_sent'],intval(wp_unslash($_GET['push_expired']??0)),intval(wp_unslash($_GET['push_error']??0)));
        $this->print_template('admin/notifications',[
            'health'=>['ready'=>$ready,'missing'=>$configured?max(0,$total-$ready):0,'not_configured'=>$configured?0:$total,'configured'=>$configured],
            'categories'=>$this->notification_policy_categories(),'policy'=>$this->notification_policy(),
            'destinations'=>$this->notification_destinations(),'choices'=>\WorkforceOne\Notifications\Links::CHOICES,
            'recommended'=>$this->notification_recommended_labels(),'not_chosen'=>\WorkforceOne\Notifications\Links::NOT_CHOSEN,
            'refused'=>array_filter(array_map('sanitize_key',explode(',',(string)wp_unslash($_GET['links_refused']??'')))), // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- message after saving; each part is a key
            'retention'=>NotificationSettings::retention($this->option('ews_notification_retention_days')),
            'retention_choices'=>NotificationSettings::RETENTION_DAYS,
            'vapid_subject'=>(string)get_option('ews_vapid_subject','mailto:'.get_option('admin_email','admin@example.com')),
            'notice'=>$notice,'post_url'=>admin_url('admin-post.php'),
            'wa_policy'=>$this->whatsapp_on()?$this->whatsapp_policy():null,   // WhatsApp (3.31.178): the column only while on
            'wa_people'=>$this->whatsapp_people_summary(),   // ...and who linked it (names only), null while off
            'last_delivery'=>is_array($this->option('ews_push_last_delivery'))?$this->option('ews_push_last_delivery'):[],
        ]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    public function admin_notification_policy_save(){
        if(!$this->can('ews_manage_settings'))wp_die('Access denied');
        check_admin_referer('ews_notification_policy_save');
        $kinds=array_keys($this->notification_policy_categories());
        update_option('ews_notification_policy',$this->journey_keep($this->announce_keep(NotificationSettings::policy(wp_unslash($_POST['policy']??[]),$kinds),'ews_notification_policy','announcement'),'ews_notification_policy'),false); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- NotificationSettings::policy() keeps known values only
        // Where each kind opens (3.31.95). A form without the field (an older page) keeps the saved choices.
        $refused=[];
        if(isset($_POST['opens_present'])){
            $before=$this->notification_destinations();
            [$dest,$refused]=\WorkforceOne\Notifications\Links::destinations(wp_unslash($_POST['opens']??[]),wp_unslash($_POST['opens_link']??[]),$kinds,home_url('/')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Links::destinations() keeps known pages and this site's links only
            update_option('ews_notification_links',$dest,false);
            if($dest!==$before)$this->audit('notification_links_update','settings',0,$dest?implode('; ',array_map(function($k,$d){return $k.'='.($d['to']==='link'?$d['link']:$d['to']);},array_keys($dest),$dest)):'all recommended');
        }
        $this->whatsapp_policy_save(wp_unslash($_POST));   // WhatsApp (3.31.178): only while on
        update_option('ews_notification_policy_updated_at',current_time('mysql'),false);
        update_option('ews_notification_policy_updated_by',get_current_user_id(),false);
        $this->audit('notification_policy_update','settings',0,'Notification policy updated');
        $this->notifications_redirect(['notifications_notice'=>'policy']+($refused?['links_refused'=>implode(',',$refused)]:[]));
    }

    /** What "Recommended" opens for each kind, as shown in Notification Settings. @return array<string,string> */
    private function notification_recommended_labels(){
        $views=\WorkforceOne\Notifications\Links::CHOICES+['sites'=>'My sites','attendance'=>'Attendance planner'];
        // Short: the note under the table says that approvers' requests open their wp-admin page.
        $special=['attendance'=>'Sign In / Out report','smart_nudge'=>'Set by each reminder','task'=>'The task','announcement'=>'The announcement','journey'=>'Employee journey','presence'=>'The presence check','signout_reminder'=>'Sign Out form'];
        $out=[];
        foreach(array_keys($this->notification_policy_categories()) as $k){
            $v=\WorkforceOne\Notifications\Links::view($k);
            $out[$k]=$special[$k]??($views[$v]??$v);
        }
        return $out;
    }

    public function admin_notification_settings_save(){
        if(!$this->can('ews_manage_settings'))wp_die('Access denied');
        check_admin_referer('ews_notification_settings_save');
        update_option('ews_notification_retention_days',NotificationSettings::retention(sanitize_text_field(wp_unslash($_POST['retention_days']??NotificationSettings::DEFAULT_RETENTION))));
        $this->notifications_redirect(['notifications_notice'=>'retention']);
    }

    /** The VAPID subject field sits in the test-push form: save it before sending. */
    private function notifications_save_vapid_subject(){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- called only from push_send_test(), after check_admin_referer()
        $subject=NotificationSettings::vapidSubject(sanitize_text_field(wp_unslash($_POST['vapid_subject']??'')));
        if($subject!==null)update_option('ews_vapid_subject',$subject,false);
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }
}
