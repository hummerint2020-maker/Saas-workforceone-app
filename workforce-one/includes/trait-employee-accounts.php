<?php
/**
 * Employee accounts by invitation (3.31.200, docs/tasks/employee-accounts.md §2a; mockups docs/mockups/employee-accounts/).
 *
 * Switch ews_feature_employee_accounts, off by default. Off: the Add form, its handler and the list are exactly as before, and the
 * new admin-post action answers "Access denied". On, for someone who may create users (the company admin; not an EWS Manager):
 * the Add form makes the account too: an email invitation (default), a password given now, an existing user, or none yet. The
 * list shows each account's state, with Send / Resend invitation. The password is never stored by us, logged or shown again.
 */
if (!defined('ABSPATH')) exit;

use WorkforceOne\Employees\AccountRules;

trait EWS_Employee_Accounts_Trait {

    private function employee_accounts_enabled(){
        return (bool)$this->option('ews_feature_employee_accounts');
    }

    /** The account part of the Add form is shown and used: switch on, and the person may create users. */
    private function employee_accounts_usable(){
        return $this->employee_accounts_enabled()&&current_user_can('create_users');
    }

    /**
     * Marks an invitation accepted at the first password set or sign-in, whether the switch is on or not (the user's own meta, already
     * loaded at sign-in: no query for anyone who was never invited). Nothing is read on other requests.
     */
    private function employee_accounts_hooks(){
        add_action('after_password_reset',function($user){ if($user instanceof WP_User)$this->employee_invite_accepted((int)$user->ID); });
        add_action('wp_login',function($login,$user){ if($user instanceof WP_User)$this->employee_invite_accepted((int)$user->ID); },10,2);
    }

    /** The mode the Add form asked for; without the switch (or the right) always the old behaviour. */
    private function employee_account_mode(){
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read inside employee_save(), after check_admin_referer()
        $asked=sanitize_key(wp_unslash($_POST['account_mode']??''));
        if($asked==='')return AccountRules::EXISTING;   // a form without the choice: as before, and the switch is not even read
        return $this->employee_accounts_usable()?AccountRules::mode($asked):AccountRules::EXISTING;
    }

    /**
     * What the site knows about an email and a login name, for AccountRules::check().
     *
     * @return array{email_user:int,email_user_employee:bool,email_user_operator:bool,login_taken:bool}
     */
    private function employee_account_facts($email,$login){
        $u=$email!==''?get_user_by('email',$email):false;
        $uid=$u?(int)$u->ID:0;
        return [
            'email_user'=>$uid,
            'email_user_employee'=>$uid>0&&$this->services()->people()->userIsLinked($uid),
            'email_user_operator'=>$uid>0&&in_array('administrator',(array)$u->roles,true),
            'login_taken'=>$login!==''&&(bool)username_exists($login),
        ];
    }

    /**
     * employee_save() with the switch on and a mode that makes or finds the account. $in is the checked form (wp_user_id 0).
     * Redirects; never returns.
     *
     * @param array<string,mixed> $in
     */
    private function employee_save_with_account(array $in,$mode,$road=null){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- called from employee_save(), after check_admin_referer()
        $login=strtolower(sanitize_user(wp_unslash($_POST['account_login']??''),true));
        $password=$mode===AccountRules::PASSWORD?(string)wp_unslash($_POST['account_password']??''):''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password is used as typed, never stored by us
        $link=!empty($_POST['account_link_existing']);
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        // One at a time: WordPress has no unique index on email, so the check and the new user happen under one lock.
        $r=$this->ews_with_lock('employee_account',function()use($in,$mode,$login,$password,$link){
            $facts=$this->employee_account_facts((string)$in['email'],$login);
            $error=AccountRules::check(['mode'=>$mode,'login'=>$login,'password'=>$password,'link_existing'=>$link],$facts);
            if($error!==null)return ['error'=>$error,'user'=>0,'linked'=>false];
            if($facts['email_user']>0){
                // The tick: link the user who has this email; their password and role are not changed.
                $in['wp_user_id']=$facts['email_user'];
                return ['error'=>$this->services()->employees()->create($in),'user'=>$facts['email_user'],'linked'=>true];
            }
            $make=function()use($in,$login,$password,$mode){
                $id=wp_insert_user(['user_login'=>$login,'user_email'=>(string)$in['email'],'display_name'=>(string)$in['name'],'role'=>'ews_employee',
                    'user_pass'=>$mode===AccountRules::PASSWORD?$password:wp_generate_password(40,true,true)]);
                if(is_wp_error($id))return $id->get_error_code()==='existing_user_login'?'login_taken':($id->get_error_code()==='existing_user_email'?'email_exists_unlinked':'save');
                if($mode===AccountRules::INVITE)update_user_meta((int)$id,'ews_invite',['created_by_invite'=>1,'sent_at'=>0,'sent_by'=>get_current_user_id(),'day'=>'','sends_today'=>0,'accepted_at'=>0]);
                return (int)$id;
            };
            $undo=function($id){ require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user((int)$id); };
            return $this->services()->employees()->createWithAccount($in,$make,$undo)+['linked'=>false];
        },['error'=>'busy','user'=>0,'linked'=>false]);
        if($r['error'])$this->employee_admin_redirect(['employee_error'=>$r['error']]);
        $this->journey_added($road,$this->employee_id_for_user((int)$r['user']));   // employee journey (3.31.222): the road is theirs; null for anyone else
        if($r['linked'])$this->employee_admin_redirect(['employee_notice'=>'linked_existing']);
        if($mode===AccountRules::PASSWORD){
            $this->audit('employee_account_created','employee',$this->employee_id_for_user((int)$r['user']),'user #'.(int)$r['user'].' · password set by the admin');
            $this->employee_admin_redirect(['employee_notice'=>'added']);
        }
        // The email goes after the lock and the seat: a slow mail server holds nobody up.
        $sent=$this->employee_invite_send((int)$r['user'],$this->employee_id_for_user((int)$r['user']));
        $this->employee_admin_redirect(['employee_notice'=>$sent?'invite_sent':'invite_failed']);
    }

    private function employee_id_for_user($uid){
        $e=$this->services()->people()->employeeByUser((int)$uid);
        return $e?(int)$e->id:0;
    }

    /**
     * The invitation email: the plugin's own text with a WordPress "set your password" link. A new link makes the old one useless.
     * Returns whether the mail was handed over.
     */
    private function employee_invite_send($uid,$employee_id){
        $user=get_userdata((int)$uid);
        if(!$user)return false;
        $key=get_password_reset_key($user);
        if(is_wp_error($key)){
            $this->audit('employee_invite_failed','employee',(int)$employee_id,'user #'.(int)$uid.' · no link');
            return false;
        }
        $url=network_site_url('wp-login.php?action=rp&key='.rawurlencode($key).'&login='.rawurlencode($user->user_login),'login');
        // The site's language, whoever presses the button.
        $switched=function_exists('switch_to_locale')&&switch_to_locale(get_locale());
        $site=wp_specialchars_decode((string)get_option('blogname'),ENT_QUOTES);
        $first=trim((string)strtok((string)$user->display_name,' '));
        /* translators: %s: the company's site name */
        $subject=sprintf(__('Your Workforce One account at %s','workforce-one'),$site);
        $body=implode("\n\n",[
            /* translators: %s: the employee's first name */
            sprintf(__('Hello %s,','workforce-one'),$first!==''?$first:$user->user_login),
            /* translators: %s: the company's site name */
            sprintf(__('%s has made you a Workforce One account to sign in and out and send your requests.','workforce-one'),$site),
            /* translators: %s: login name */
            sprintf(__('Your login name: %s','workforce-one'),$user->user_login),
            __('Set your password here:','workforce-one')."\n".$url,
            __('The link works for 24 hours. If it has expired, ask your admin to send it again.','workforce-one'),
            __('If you did not expect this email, ignore it.','workforce-one'),
        ]);
        $ok=(bool)wp_mail($user->user_email,$subject,$body);
        if($switched)restore_previous_locale();
        $invite=get_user_meta((int)$uid,'ews_invite',true);
        $invite=is_array($invite)?$invite:null;
        // Only a mail handed over counts as a send (the minute between sends and the 5 a day); a failure is kept to show it.
        update_user_meta((int)$uid,'ews_invite',$ok?AccountRules::afterSend($invite,time(),current_time('Y-m-d'),get_current_user_id()):AccountRules::afterFailure($invite,time()));
        $this->audit($ok?'employee_invite_sent':'employee_invite_failed','employee',(int)$employee_id,'user #'.(int)$uid);
        return $ok;
    }

    /** The first sign-in or password set of an invited user: the invitation is accepted (once). */
    private function employee_invite_accepted($uid){
        $invite=get_user_meta((int)$uid,'ews_invite',true);
        if(!is_array($invite)||empty($invite['created_by_invite'])||!empty($invite['accepted_at']))return;
        $invite['accepted_at']=time();
        update_user_meta((int)$uid,'ews_invite',$invite);
        $this->audit('employee_invite_accepted','employee',$this->employee_id_for_user((int)$uid),'user #'.(int)$uid);
    }

    /**
     * Makes the WordPress user of an active employee who has none, with a login name from their email, and links it. No email is sent here.
     * Used by "Send invitation" in the list and by adding employees from a file (3.32.7).
     *
     * @return int|string the new user's id, or an error code (EmployeeRules)
     */
    private function employee_account_make($emp){
        return $this->ews_with_lock('employee_account',function()use($emp){
            $email=(string)$emp->email;
            $facts=$this->employee_account_facts($email,'');
            if($facts['email_user']>0)return $facts['email_user_operator']?'email_operator':($facts['email_user_employee']?'email_user_taken':'email_exists_list');
            $base=AccountRules::loginFromEmail($email);$login=$base;
            for($i=2;username_exists($login)&&$i<100;$i++)$login=$base.$i;
            if(username_exists($login))return 'login_taken';
            $new=wp_insert_user(['user_login'=>$login,'user_email'=>$email,'display_name'=>(string)$emp->name,'role'=>'ews_employee','user_pass'=>wp_generate_password(40,true,true)]);
            if(is_wp_error($new))return 'save';
            // The row may have changed meanwhile: link only while it still has no user.
            if(!$this->services()->employees()->linkNewUser((int)$emp->id,(int)$new)){
                require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user((int)$new); return 'save';
            }
            update_user_meta((int)$new,'ews_invite',['created_by_invite'=>1,'sent_at'=>0,'sent_by'=>get_current_user_id(),'day'=>'','sends_today'=>0,'accepted_at'=>0]);
            $this->audit('employee_account_created','employee',(int)$emp->id,'user #'.(int)$new.' · by invitation');
            return (int)$new;
        },'busy');
    }

    /** Send / Resend invitation from the list (admin-post ews_employee_invite). */
    public function employee_invite_handler(){
        if(!$this->employee_accounts_enabled()||!$this->can('ews_manage_employees')||!current_user_can('create_users'))wp_die('Access denied');
        $id=absint($_POST['employee_id']??0); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce names this id: checked on the next line
        check_admin_referer('ews_employee_invite_'.$id);
        $emp=$id?$this->services()->people()->employee($id,true):null;
        if(!$emp||!(int)$emp->active)$this->employee_admin_redirect(['employee_error'=>'not_found']);
        $uid=(int)$emp->wp_user_id;
        if(!is_email((string)$emp->email))$this->employee_admin_redirect(['employee_error'=>'required']);
        if($uid>0&&!get_userdata($uid))$this->employee_admin_redirect(['employee_error'=>'user_missing']);
        if($uid<=0){
            // No account yet: make one now, with a login name from the email.
            $r=$this->employee_account_make($emp);
            if(!is_int($r))$this->employee_admin_redirect(['employee_error'=>$r]);
            $uid=$r;
            $sent=$this->employee_invite_send($uid,(int)$emp->id);
            $this->employee_admin_redirect(['employee_notice'=>$sent?'invite_sent':'invite_failed']);
        }
        if(!current_user_can('edit_user',$uid))wp_die('Access denied');
        // One send at a time per person: the check, the new key and the record together.
        $r=$this->ews_with_lock('employee_invite_'.$uid,function()use($uid,$emp){
            $invite=get_user_meta($uid,'ews_invite',true);
            if(!is_array($invite)||empty($invite['created_by_invite']))return 'not_invited';
            $why=AccountRules::canResend($invite,time(),current_time('Y-m-d'));
            if($why!==null)return 'invite_'.$why;
            // The admin corrected the employee's email: the new link goes there (never once the password is set: canResend refused).
            $user=get_userdata($uid);
            if($user&&strtolower((string)$user->user_email)!==strtolower((string)$emp->email)){
                $owner=get_user_by('email',(string)$emp->email);
                if($owner&&(int)$owner->ID!==$uid)return 'email_user_taken';
                $done=wp_update_user(['ID'=>$uid,'user_email'=>(string)$emp->email]);
                if(is_wp_error($done))return 'save';
                $this->audit('employee_account_email','employee',(int)$emp->id,'user #'.$uid.' · the email follows the employee\'s');
            }
            return $this->employee_invite_send($uid,(int)$emp->id)?'invite_sent':'invite_failed';
        },'busy');
        if($r==='invite_sent'||$r==='invite_failed')$this->employee_admin_redirect(['employee_notice'=>$r]);
        $this->employee_admin_redirect(['employee_error'=>$r]);
    }

    /** An archived employee's invitation link stops working (their user stays). */
    private function employee_account_after_archive($employee_id){
        if(!$this->employee_accounts_enabled())return;
        global $wpdb;
        $uid=(int)$this->services()->people()->userId((int)$employee_id);
        if($uid<=0)return;
        $invite=get_user_meta($uid,'ews_invite',true);
        if(!is_array($invite)||empty($invite['created_by_invite'])||!empty($invite['accepted_at']))return;
        $wpdb->update($wpdb->users,['user_activation_key'=>''],['ID'=>$uid]);
        clean_user_cache($uid);
    }

    /**
     * The Account column of this page of the list: employee id => [status, user id], with the switch on.
     *
     * @param object[] $rows
     * @return array<int,array{status:string,user:int,sent_at:int,email_ok:int}>
     */
    private function employee_account_statuses(array $rows){
        $uids=array_values(array_filter(array_map(function($r){return (int)$r->wp_user_id;},$rows)));
        if($uids){update_meta_cache('user',$uids);cache_users($uids);}
        $out=[];
        foreach($rows as $r){
            $uid=(int)$r->wp_user_id;$user=$uid?get_userdata($uid):false;
            $invite=$user?get_user_meta($uid,'ews_invite',true):null;
            $invite=is_array($invite)?$invite:null;
            $status=$uid>0&&!$user?'missing':AccountRules::status($user?$uid:0,$invite,$user&&(string)$user->user_activation_key!=='',time());
            $out[(int)$r->id]=['status'=>$status,'user'=>$user?$uid:0,'sent_at'=>(int)($invite['sent_at']??0),'email_ok'=>is_email((string)$r->email)?1:0];
        }
        return $out;
    }
}
