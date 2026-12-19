<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Requests\Hub;

/**
 * Face Reset requests: an employee with an enrolled face asks for it to be removed so they can
 * enroll again. Decided from the wp-admin "Face Reset Requests" page (assigned approvers and
 * employee managers) or the Requests Hub (administrators), directly or through the 'face_reset'
 * approval workflow. Requests live in the ews_face_reset_requests option, keyed by employee id.
 * Behaviour is pinned by tests/e2e_admin_requests.py.
 */
trait EWS_Face_Reset_Trait {

    /* ------------------------------------------------------------------ operations */

    private function face_reset_requests(){
        $requests=$this->option('ews_face_reset_requests');
        return is_array($requests)?$requests:[];
    }

    private function face_reset_requested($employee_id){
        $employee_id=absint($employee_id);
        if(!$employee_id)return false;
        $requests=$this->face_reset_requests();
        return !empty($requests[$employee_id]) && ($requests[$employee_id]['status']??'')==='pending';
    }

    private function face_reset_workflow_active(){
        $workflow=$this->approval_workflow('face_reset');
        return $workflow && (int)$workflow->active===1;
    }

    private function face_reset_employee($employee_id){
        global $wpdb;
        return $this->people_employee(absint($employee_id));
    }

    private function face_reset_notify($user_id,$title,$message,$type,$employee_id,$link){
        if(!$user_id)return;
        $this->notify((int)$user_id,'face_reset',$title,$message,['type'=>$type,'entity_id'=>$employee_id,'url'=>$link]);
    }

    private function face_reset_admin_link(){
        return add_query_arg(['page'=>'ews31-face-reset-requests'],admin_url('admin.php'));
    }

    private function face_request_reset($employee_id,$user_id=0){
        $employee_id=absint($employee_id);
        $user_id=absint($user_id);
        if(!$employee_id || !$this->face_template_for_employee($employee_id)) return false;
        $requests=$this->face_reset_requests();
        if(!empty($requests[$employee_id]) && ($requests[$employee_id]['status']??'')==='pending') return true;
        $requests[$employee_id]=['status'=>'pending','requested_by'=>$user_id,'requested_at'=>current_time('mysql')];
        if(!update_option('ews_face_reset_requests',$requests,false))return false;
        global $wpdb;
        $emp=$this->people_employee($employee_id,true);
        if(!$emp)return true;
        /* translators: %s: employee name */
        $msg=sprintf(__('%s requested a Face Reset. Approval is required.','workforce-one'),$emp->name);
        if($this->face_reset_workflow_active()){
            $this->face_reset_clear_finished_approval($employee_id);
            $approval=$this->approval_start('face_reset','face_reset_request',$employee_id,$employee_id,[],true);
            if(is_wp_error($approval))return false;
            $ar=$this->approval_find_request('face_reset','face_reset_request',$employee_id);
            // A workflow without steps approves immediately.
            if($ar && strtoupper((string)$ar->status)==='APPROVED')return $this->face_reset_finish($employee_id,true,'by approval workflow');
            $step=$ar?$this->approval_current_step((int)$ar->id):null;
            if($step && !empty($step->approver_wp_user_id))$this->face_reset_notify((int)$step->approver_wp_user_id,__('Face Reset Request','workforce-one'),$msg,'face_reset',$employee_id,$this->face_reset_admin_link());
            return true;
        }
        foreach(get_users(['capability'=>'ews_manage_settings','fields'=>['ID']]) as $m){
            if((int)$m->ID===$user_id)continue;
            $this->face_reset_notify((int)$m->ID,__('Face Reset Request','workforce-one'),$msg,'face_reset',$employee_id,$this->face_reset_admin_link());
        }
        return true;
    }

    /**
     * Approvals are unique per (entity, workflow) and a reset is keyed by employee, so the
     * finished approval of an earlier reset is removed before a new one starts. Its outcome stays
     * in the audit log and in the request history.
     */
    private function face_reset_clear_finished_approval($employee_id){
        $ar=$this->approval_find_request('face_reset','face_reset_request',$employee_id);
        if(!$ar || Hub::isOpenApproval((string)$ar->status))return;
        global $wpdb;$t=$this->approval_tables();
        $wpdb->delete($t['instances'],['approval_request_id'=>(int)$ar->id],['%d']);
        $wpdb->delete($t['requests'],['id'=>(int)$ar->id],['%d']);
    }

    /**
     * Completes a reset request: removes the face (when approved), closes the request, audits it
     * and tells the employee. Returns false only when the face could not be removed (or the request not closed).
     */
    private function face_reset_finish($employee_id,$approved,$how){
        if(!$this->face_reset_finish_rows($employee_id,$approved))return false;
        $this->face_reset_finish_after($employee_id,$approved,$how);
        return true;
    }

    /**
     * The writes of face_reset_finish() (3.31.131): the face removed (when approved) and the request closed in the option. Each is
     * checked; false on the first that fails. Inside a transaction the caller rolls back, then calls face_reset_forget_cache().
     */
    private function face_reset_finish_rows($employee_id,$approved){
        if($approved && !$this->face_delete_template($employee_id))return false;
        $requests=$this->face_reset_requests();
        $requests[$employee_id]=array_merge((array)($requests[$employee_id]??[]),['status'=>$approved?'approved':'rejected','handled_by'=>get_current_user_id(),'handled_at'=>current_time('mysql')]);
        return update_option('ews_face_reset_requests',$requests,false);
    }

    /** The audit row and the employee's note after a finished reset has been saved. */
    private function face_reset_finish_after($employee_id,$approved,$how){
        $this->audit($approved?'face_reset_approved':'face_reset_rejected','employee',$employee_id,'Face reset '.($approved?'approved':'rejected').' '.$how.'.');
        $emp=$this->face_reset_employee($employee_id);
        if($emp && !empty($emp->wp_user_id)){
            $this->face_reset_notify((int)$emp->wp_user_id,
                $approved?__('Face Reset Approved','workforce-one'):__('Face Reset Rejected','workforce-one'),
                $approved?__('Your Face Reset request has been approved. You can now enroll your new face.','workforce-one'):__('Your Face Reset request has been rejected. Your current face enrollment remains active.','workforce-one'),
                $approved?'success':'warning',$employee_id,add_query_arg('ews_view','time',$this->app_home_url()));
        }
    }

    /**
     * After a ROLLBACK of face_reset_finish_rows(): the option and the face's recent-descriptors meta were rewritten in the object
     * cache, not only in the database; forget them so the next read sees what the database holds.
     */
    private function face_reset_forget_cache($employee_id){
        wp_cache_delete('ews_face_reset_requests','options');
        $uid=(int)$this->people_user_id($employee_id);
        if($uid)wp_cache_delete($uid,'user_meta');
    }

    /**
     * One decision on a pending reset. $as_admin: the Requests Hub (administrator override of the
     * current approval level, or a direct decision when no approval is open). Otherwise the Face
     * Reset page: with the workflow on, only the assigned approver of the current level may act.
     * Returns a Hub outcome: approved, rejected, advanced or error.
     */
    private function face_reset_decide($employee_id,$decision,$as_admin){
        $employee_id=absint($employee_id);
        if(!$employee_id || !Hub::isDecision($decision) || !$this->face_reset_requested($employee_id))return Hub::ERROR;
        $ar=$this->approval_find_request('face_reset','face_reset_request',$employee_id);
        $posted=$this->approval_posted_step();   // the level the page showed (3.31.122)
        if($ar && Hub::isOpenApproval((string)$ar->status)){
            if($this->approval_level_moved((int)$ar->id,$posted))return Hub::MOVED;
            if(!$as_admin && !$this->approval_can_act((int)$ar->id))return Hub::ERROR;
            // The level, the face and the request option are saved together or not at all (3.31.131); the audit row and the notes follow the COMMIT.
            global $wpdb;
            if($wpdb->query('START TRANSACTION')===false)return Hub::ERROR;
            $acted=$this->approval_act((int)$ar->id,$decision,'',false,$as_admin,$posted);
            if(is_wp_error($acted)){$wpdb->query('ROLLBACK');return Hub::fromEngineError($acted->get_error_code());}
            $fresh=$this->approval_find_request('face_reset','face_reset_request',$employee_id);
            if(!$fresh){$wpdb->query('ROLLBACK');return Hub::ERROR;}   // a read error must not commit a final decision as "advanced"
            $outcome=Hub::workflowOutcome((string)$fresh->status);
            if($outcome!==Hub::ADVANCED && !$this->face_reset_finish_rows($employee_id,$outcome===Hub::APPROVED)){
                $wpdb->query('ROLLBACK');$this->face_reset_forget_cache($employee_id);return Hub::ERROR;
            }
            if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');$this->face_reset_forget_cache($employee_id);return Hub::ERROR;}
            if($outcome===Hub::ADVANCED){
                $next=$fresh?$this->approval_current_step((int)$fresh->id):null;
                if($next && !empty($next->approver_wp_user_id)){
                    $emp=$this->face_reset_employee($employee_id);
                    /* translators: %s: employee name */
                    $msg=$emp?sprintf(__('%s Face Reset request is waiting for your approval.','workforce-one'),$emp->name):__('Face Reset request is waiting for your approval.','workforce-one');
                    $this->face_reset_notify((int)$next->approver_wp_user_id,__('Face Reset Approval Required','workforce-one'),$msg,'face_reset',$employee_id,$this->face_reset_admin_link());
                }
                return Hub::ADVANCED;
            }
            $this->face_reset_finish_after($employee_id,$outcome===Hub::APPROVED,'by approval workflow');
            return $outcome;
        }
        if((int)$posted>0)return Hub::MOVED;
        if(!$as_admin && $this->face_reset_workflow_active())return Hub::ERROR;
        return $this->face_reset_finish($employee_id,$decision==='approve',$as_admin?'from the Requests Hub':'by manager')?Hub::outcome($decision):Hub::ERROR;
    }

    /* ------------------------------------------------------------------ wp-admin page */

    public function admin_face_reset_requests(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        if(!$this->can('ews_manage_employees')) wp_die('Access denied');
        $workflow_active=$this->face_reset_workflow_active();
        $pending=[];$history=[];
        foreach($this->face_reset_requests() as $employee_id=>$r){
            if(!is_array($r))continue;
            $employee_id=absint($employee_id);
            $emp=$employee_id?$this->face_reset_employee($employee_id):null;
            $name=$emp?$emp->name:('Employee #'.$employee_id);
            if(($r['status']??'')==='pending'){
                // The open level whatever the workflow is set to now, posted with the decision (3.31.122).
                $ar=$this->approval_find_request('face_reset','face_reset_request',$employee_id);
                $step=$ar?$this->approval_current_step((int)$ar->id):null;
                // Approvers only see what is waiting for them.
                if($workflow_active && (!$step || (int)$step->approver_wp_user_id!==(int)get_current_user_id()))continue;
                $by_id=absint($r['requested_by']??0);$by=$by_id?get_userdata($by_id):false;
                $pending[]=[
                    'employee_id'=>$employee_id,'name'=>$name,'domain'=>$emp?$emp->domain_name:'Employee not found',
                    'requested_by'=>$by?$by->display_name:($by_id?'User #'.$by_id:'Employee'),
                    'requested_at'=>(string)($r['requested_at']??''),
                    'enrolled'=>$this->face_template_for_employee($employee_id)!==false,
                    'step'=>$step?(int)$step->id:0,   // the level shown, posted with the decision (3.31.122)
                ];
            }else{
                $uid=absint($r['handled_by']??0);$u=$uid?get_userdata($uid):false;
                $history[]=[
                    'name'=>$name,'status'=>ucfirst(sanitize_key($r['status']??'')),
                    'requested_at'=>(string)($r['requested_at']??''),'handled_at'=>(string)($r['handled_at']??''),
                    'handled_by'=>$u?$u->display_name:($uid?'User #'.$uid:'—'),
                ];
            }
        }
        usort($pending,function($a,$b){return strcmp($b['requested_at'],$a['requested_at']);});
        usort($history,function($a,$b){return strcmp($b['handled_at']?:$b['requested_at'],$a['handled_at']?:$a['requested_at']);});
        $notice_key=sanitize_key($_GET['face_reset_notice']??'');
        $this->print_template('admin/face-reset-requests',[
            'pending'=>$pending,'history'=>array_slice($history,0,50),
            'notice'=>Hub::faceResetNotice($notice_key),'notice_is_error'=>Hub::isErrorNotice($notice_key),
            'post_url'=>admin_url('admin-post.php'),
        ]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    public function face_reset_admin_approve(){ $this->face_reset_admin_handle('approve'); }

    public function face_reset_admin_reject(){ $this->face_reset_admin_handle('reject'); }

    private function face_reset_admin_handle($decision){
        if(!$this->can('ews_manage_employees')) wp_die('Access denied');
        $employee_id=absint($_POST['employee_id']??0);
        check_admin_referer('ews_face_reset_'.$decision.'_'.$employee_id);
        $outcome=$this->face_reset_decide($employee_id,$decision,false);
        wp_safe_redirect(add_query_arg('face_reset_notice',$outcome,$this->face_reset_admin_link()));
        exit;
    }

    /** A face reset waiting for a decision, for the My approvals inbox: decided on wp-admin → Face Reset Requests (3.31.103). @return array<string,mixed>|null */
    private function face_reset_approval_card($employee_id,$light=false){
        $req=$this->face_reset_requests()[(int)$employee_id]??null;
        if(!$req || ($req['status']??'')!=='pending')return null;
        if($light)return ['employee_id'=>(int)$employee_id,'tone'=>'face','since'=>(string)($req['requested_at']??'')];   // (3.31.148)
        return ['employee_id'=>(int)$employee_id,'tone'=>'face','kind'=>__('Face reset','workforce-one'),'what'=>__('Register the face again','workforce-one'),
            'facts'=>[],'since'=>(string)($req['requested_at']??''),'action'=>'','nonce'=>'','fields'=>[],
            'link'=>$this->can('ews_manage_employees')?$this->face_reset_admin_link():''];
    }

    /** Whether this employee can ask for a face reset now (a face is registered, none is waiting; 3.31.105). */
    private function face_reset_can_ask($employee_id){
        return (bool)$this->face_template_for_employee((int)$employee_id) && !$this->face_reset_requested((int)$employee_id);
    }

    /** My requests → New request → Face reset (admin-post ews_face_reset_ask): the same request as on the Sign In page. */
    public function face_reset_ask(){
        if(!is_user_logged_in())wp_die(esc_html__('You must be logged in.','workforce-one'));
        check_admin_referer('ews_face_reset_ask');
        $emp=$this->current_employee();
        $back=wp_get_referer();if(!$back || strpos($back,'admin-post.php')!==false)$back=$this->app_home_url();
        $back=add_query_arg('ews_view','requests',remove_query_arg(['req_done','req_error','req_state'],$back));
        $ok=$emp && $this->face_template_for_employee((int)$emp->id) && $this->face_request_reset((int)$emp->id,get_current_user_id());
        wp_safe_redirect(add_query_arg($ok?['req_done'=>'face']:['req_error'=>'face'],$back));exit;
    }
}
