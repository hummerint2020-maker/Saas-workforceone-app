<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Requests\Hub;
use WorkforceOne\Schedule\SwapRules;
use WorkforceOne\Schedule\SwapInbox;

/**
 * Schedule Swap requests: an employee offers to exchange an Office/WFH day with a colleague
 * in the same department; the colleague accepts or rejects, the requester may cancel, and an
 * administrator can decide from the wp-admin Requests page.
 * With the Shift Swap workflow on "Colleague, then Level 1 (+ Level 2)" (3.31.89), an accepted swap
 * waits for the approvers (status Awaiting) and the days are exchanged only when the last one approves.
 * Validation rules live in src/Schedule/SwapRules.php (pure, unit tested).
 * Behaviour is pinned by tests/e2e_swap.py.
 */
trait EWS_Swap_Trait {

    /* ------------------------------------------------------------------ helpers */

    private function schedule_for_employee_date($eid,$date){
            return $this->services()->scheduleDays()->day((int)$eid,(string)$date);
        }

    private function swap_employee_user_id($employee_id){
            global $wpdb;
            return (int)$this->people_user_id((int)$employee_id,true);
        }

    private function swap_redirect($args=[]){
            $url=wp_get_referer();
            if(!$url || strpos($url,'admin-post.php')!==false)$url=$this->app_home_url();
            $url=remove_query_arg(['action','apv_swap','swap_error','swap_sent','swap_done','leave_error','leave_sent','leave_done','leave_cancel_sent','early_error','time_success','time_error','break_success','break_error','ews_note_sig','overtime_sent','overtime_error','vacation_sent','vacation_error','vacation_done','vacation_rejected','saved','imported','grid_saved','time_reset','time_saved'],$url);
            $url=add_query_arg('ews_view',$this->approvals_return_view('schedule'),$url);
            if($args)$url=add_query_arg($args,$url);
            wp_safe_redirect($url);
            exit;
        }

    /** A Pending swap by id, optionally narrowed (e.g. "AND target_employee_id=%d"). */
    private function swap_pending_row($id,$extra_where='',...$extra_args){
            global $wpdb;$table=$this->ensure_swap_schema();
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table names are the plugin's own, built from $wpdb->prefix; the SQL is fixed text and prepare() fragments built in this function
            return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d AND status='Pending' {$extra_where} LIMIT 1",$id,...$extra_args));
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        }

    /**
     * Moves a swap from $from (Pending, or Awaiting the approvers) to $status. Returns 1 on success, 0 if it had moved on, false on a DB error.
     * $by: 'responded' writes who answered as the colleague (or the requester who cancelled); 'decided' writes the approver's or the
     * administrator's decision apart from it, so the colleague's answer is kept (3.31.156, SW-e); 'none' writes the status only (an
     * approval approved at its start: nobody decided).
     */
    private function swap_close($id,$status,$from='Pending',$by='responded'){
            // The callers read the swap first (schema ensured); it also runs inside transactions, where a dbDelta would commit (3.31.120).
            global $wpdb;$table=$wpdb->prefix.'ews_schedule_swaps';
            if($by==='none')return $wpdb->update($table,['status'=>$status],['id'=>$id,'status'=>$from],['%s'],['%d','%s']);   // approved at start: nobody decided
            $col=$by==='decided'?'decided':'responded';
            return $wpdb->update($table,['status'=>$status,$col.'_by'=>get_current_user_id(),$col.'_at'=>current_time('mysql')],['id'=>$id,'status'=>$from],['%s','%d','%s'],['%d','%s']);
        }

    /**
     * What each side of these swaps had and got (3.31.175, AI on reports: a final week's changes): swap id => employee id =>
     * [from, to]. The requester's day goes from their status to the colleague's, and the other way round.
     * @param list<int> $ids @return array<int,array<int,array{0:string,1:string}>>
     */
    private function swap_statuses_of(array $ids){
            global $wpdb;$table=$wpdb->prefix.'ews_schedule_swaps';
            $ids=array_values(array_unique(array_filter(array_map('intval',$ids))));
            $out=[];
            if(!$ids||$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table))!==$table)return $out;
            foreach(array_chunk($ids,500) as $chunk){
                $in=implode(',',$chunk);
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are the plugin's own, built from $wpdb->prefix; the IN list holds integers only
                foreach((array)$wpdb->get_results("SELECT id,requester_employee_id,target_employee_id,requester_status,target_status FROM {$table} WHERE id IN ({$in})") as $r){
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $out[(int)$r->id][(int)$r->requester_employee_id]=[(string)$r->requester_status,(string)$r->target_status];
                    $out[(int)$r->id][(int)$r->target_employee_id]=[(string)$r->target_status,(string)$r->requester_status];
                }
            }
            return $out;
        }

    /** The Shift Swap workflow's levels after the colleague: LEVEL_1 … LEVEL_4, or '' (the colleague alone decides). */
    private function swap_manager_mode(){
            $w=$this->approval_workflow('shift_swap');
            if(!$w || (int)$w->active!==1)return '';
            $m=strtoupper((string)$w->approval_mode);
            return \WorkforceOne\Approvals\Workflows::isLevels($m)?$m:'';
        }

    /**
     * Exchanges the two schedule days and marks the swap Accepted (the colleague accepted) or, with $approved, Approved (an approver or
     * an administrator decided, 3.31.156), atomically. Returns true, or a ?swap_error= code: 'changed' (a schedule was edited since the
     * request), 'expired' (no longer Pending) or 'save'.
     */
    private function swap_apply($r,$approved=false){
            global $wpdb;$this->ensure_swap_schema();
            if($wpdb->query('START TRANSACTION')===false)return 'save';
            $out=$this->swap_apply_rows($r,$approved);
            if($out!==true){$wpdb->query('ROLLBACK');return $out;}
            if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return 'save';}
            return true;
        }

    /**
     * swap_apply() inside a transaction the caller owns (3.31.120): never starts, commits or rolls back; on anything but true the
     * caller rolls back. Lets the administrator's last approval and the exchange be one transaction.
     */
    private function swap_apply_rows($r,$approved=false){
            global $wpdb;
            $a=$this->schedule_for_employee_date($r->requester_employee_id,$r->work_date);
            $b=$this->schedule_for_employee_date($r->target_employee_id,$r->work_date);
            $error=SwapRules::checkStillCurrent((string)$r->requester_status,(string)$r->target_status,$a?$a->status:null,$b?$b->status:null);
            if($error)return $error;
            $now=current_time('mysql');$uid=get_current_user_id();
            // Claimed first, then each day written only if it is still as read (3.31.117): a schedule saved at the same moment (a leave
            // approved, the grid, another swap) is never overwritten, and of two accepts at once the second is "expired".
            $updated=$this->swap_close((int)$r->id,$approved?'Approved':'Accepted',(string)$r->status,$approved==='start'?'none':($approved?'decided':'responded'));
            if($updated!==1)return $updated===false?'save':'expired';
            $writes=[[$a,(int)$r->requester_employee_id,(string)$r->target_status],[$b,(int)$r->target_employee_id,(string)$r->requester_status]];
            usort($writes,function($x,$y){return (int)$x[0]->id<=>(int)$y[0]->id;});   // the same order in every swap: no deadlock
            foreach($writes as [$row,$employee_id,$status]){
                $n=$wpdb->update($this->schedule,['status'=>$status,'updated_by'=>$uid,'updated_at'=>$now],
                    ['id'=>(int)$row->id,'employee_id'=>$employee_id,'work_date'=>(string)$r->work_date,'status'=>(string)$row->status],['%s','%d','%s'],['%d','%d','%s','%s']);
                if($n===false)return 'save';
                if($n!==1)return 'changed';
            }
            // Week lock (3.31.121): an approved swap is applied as usual, also in a final week, and recorded.
            foreach([(int)$r->requester_employee_id,(int)$r->target_employee_id] as $eid)$this->week_lock_record_request($eid,[(string)$r->work_date],'swap','swap #'.(int)$r->id);
            return true;
        }

    /** In-app notification plus push (when enabled) for one swap participant. */
    /**
     * In-app notification plus push. $url null: with My approvals on (3.31.124) the requester's notes open My requests, where the
     * swap is followed; the others keep the Schedule page (the notification link's default).
     */
    private function swap_notify($user_id,$title,$message,$type,$swap_id,$push=true,$url=null){
            if(!$user_id)return;
            $opt=['type'=>$type,'entity_id'=>$swap_id,'push'=>$push];
            if($url)$opt['url']=$url;
            $this->notify($user_id,'swap',$title,$message,$opt);
        }

    /** Where the requester's notes about their swap open (3.31.124): My requests, or the default link with My approvals off. */
    private function swap_requester_url(){
            return $this->my_approvals_enabled()?add_query_arg('ews_view','requests',$this->app_home_url()):null;
        }

    /** Where a swap waiting for this person opens (3.31.124): My approvals on the swap, or the Schedule page with My approvals off. */
    private function swap_inbox_url($id){
            if(!$this->my_approvals_enabled())return add_query_arg('ews_view','schedule',$this->app_home_url());
            return add_query_arg(['ews_view'=>'approvals','apv_swap'=>(int)$id],$this->app_home_url()).'#apv-swap-'.(int)$id;
        }

    /**
     * The Schedule page's text for a ?swap_error= / ?swap_done= code (3.31.156: also shown on My requests, where the New request sheet
     * sends a swap). $kind: 'error' | 'done'.
     */
    private function swap_notice_text($kind,$code){
            if($kind==='done'){
                $m=['accepted'=>__('The shift swap was accepted and both schedules were updated.','workforce-one'),'rejected'=>__('The shift swap request was rejected.','workforce-one'),'cancelled'=>__('The shift swap request was cancelled.','workforce-one'),'awaiting'=>__('You accepted the swap. It is applied once it is approved.','workforce-one'),'approved'=>__('The swap was approved and both schedules were updated.','workforce-one'),'advanced'=>__('Approved. The swap now waits for the next approver.','workforce-one')];
                return $m[$code]??__('The shift swap has been updated.','workforce-one');
            }
            $m=['note'=>__('Write why you reject it, then reject it again.','workforce-one'),'invalid_request'=>__('Please select a valid employee and work date for the shift swap.','workforce-one'),'employee'=>__('The selected employee could not be found.','workforce-one'),'not_swappable'=>__('These schedules cannot be swapped. Both employees must have different Office/WFH schedules on this day.','workforce-one'),'pending'=>__('A pending swap request already exists for this day.','workforce-one'),'save'=>__('The shift swap could not be saved. Please try again.','workforce-one'),'not_found'=>__('The shift swap request could not be found.','workforce-one'),'changed'=>__('The schedule changed after the swap request was created, so it can no longer be accepted.','workforce-one'),'expired'=>__('The swap request has already been processed or expired.','workforce-one'),'past_date'=>__('This day has already passed, so it can no longer be swapped.','workforce-one'),'access'=>__('This swap is not waiting for your approval.','workforce-one'),'approval'=>__('The approval could not be recorded. Please try again.','workforce-one'),'moved'=>__('This request moved to another approval level since you opened the page, so nothing was changed. Open it again to see where it is.','workforce-one'),
                'department'=>__('You can swap only with a colleague in your own department.','workforce-one'),
                'one_per_day'=>__('You already have a swap waiting for this day. You can ask again once it is answered or withdrawn.','workforce-one'),
                'one_per_day_accept'=>__('You already have another swap waiting for this day. Withdraw it before accepting this one.','workforce-one'),
                'busy'=>__('Another request of yours is being saved. Try again in a moment.','workforce-one')];
            return $m[$code]??__('Please review the shift swap and try again.','workforce-one');
        }

    private function swap_audit($action,$r,$detail){
            $this->audit($action,'schedule_swap',(int)$r->id,sprintf('%s for %s: %s ↔ %s',$detail,date_i18n('l, d M Y',strtotime($r->work_date)),$r->requester_status,$r->target_status));
        }

    /* ------------------------------------------------------------------ handlers */

    public function swap_request_create(){
            if(!is_user_logged_in())wp_die('You must be logged in.');
            check_admin_referer('ews_swap_create');
            $requester=$this->current_employee();
            if(!$requester)$this->swap_redirect(['swap_error'=>'employee']);
            $target=absint($_POST['target_employee_id']??0);
            $date=sanitize_text_field(wp_unslash($_POST['work_date']??''));
            $error=SwapRules::checkRequest((int)$requester->id,$target,$date)??SwapRules::checkNotPast($date,current_time('Y-m-d'));
            if($error)$this->swap_redirect(['swap_error'=>$error]);
            $this->ensure_swap_schema();
            $target_emp=$this->people_employee($target,true);
            if(!$target_emp)$this->swap_redirect(['swap_error'=>'employee']);
            // Only a colleague of one's own department, administrators included (3.31.156, SW-a; owner 2026-11-20).
            $error=SwapRules::checkSameDepartment((int)($requester->department_id??0),(int)($target_emp->department_id??0));
            if($error)$this->swap_redirect(['swap_error'=>$error]);
            $a=$this->schedule_for_employee_date($requester->id,$date);
            $b=$this->schedule_for_employee_date($target,$date);
            $error=SwapRules::checkSwappable($a?$a->status:null,$b?$b->status:null);
            if($error)$this->swap_redirect(['swap_error'=>$error]);
            // One commitment per person and day (3.31.156, SW-b): checked and saved under the person's lock, so a double click or two
            // requests at once never make two.
            $made=$this->ews_with_lock('swap_emp_'.(int)$requester->id,function()use($requester,$target,$date,$a,$b){return $this->swap_create_locked($requester,(int)$target,(string)$date,$a,$b);},['error'=>'busy']);
            if(isset($made['error']))$this->swap_redirect(['swap_error'=>$made['error']]);
            $id=(int)$made['id'];
            $this->audit('SCHEDULE_SWAP_REQUESTED','schedule_swap',$id,sprintf('%s requested a swap with %s for %s: %s -> %s; %s -> %s',$requester->name,$target_emp->name,date_i18n('l, d M Y',strtotime($date)),$requester->name,$b->status,$target_emp->name,$a->status));
            if($this->my_approvals_enabled()){
                /* translators: 1: colleague, 2: day, 3: the colleague's day after the swap, 4: the requester's day after it */
                $msg=sprintf(__('%1$s asks to swap %2$s with you: you %3$s, them %4$s.','workforce-one'),$requester->name,date_i18n('l, d M',strtotime($date)),$this->swap_status_word((string)$a->status),$this->swap_status_word((string)$b->status));
                $this->swap_notify($this->swap_employee_user_id($target),__('Swap request','workforce-one'),$msg,'info',$id,true,$this->swap_inbox_url($id));
            }else{
                // My approvals off: as before 3.31.124.
                /* translators: 1: colleague, 2: day, 3: the requester's day now, 4: your day now */
                $msg=sprintf(__('%1$s requested to swap %2$s: %3$s ↔ %4$s.','workforce-one'),$requester->name,date_i18n('l, d M',strtotime($date)),$this->swap_status_word((string)$a->status),$this->swap_status_word((string)$b->status));
                $this->swap_notify($this->swap_employee_user_id($target),__('Schedule Swap Request','workforce-one'),$msg,'info',$id);
            }
            $this->swap_redirect(['swap_sent'=>1]);
        }

    /** The day's open swaps that involve this employee, as [requester, target, status, id] (3.31.156). @return list<array{0:int,1:int,2:string,3:int}> */
    private function swap_open_on_day($date,$employee_id){
            global $wpdb;$table=$wpdb->prefix.'ews_schedule_swaps';   // the callers ensured the schema, outside any transaction
            $out=[];
            foreach((array)$wpdb->get_results($wpdb->prepare("SELECT id,requester_employee_id,target_employee_id,status FROM %i WHERE work_date=%s AND status IN ('Pending','Awaiting') AND (requester_employee_id=%d OR target_employee_id=%d)",$table,(string)$date,(int)$employee_id,(int)$employee_id)) as $r)
                $out[]=[(int)$r->requester_employee_id,(int)$r->target_employee_id,(string)$r->status,(int)$r->id];
            return $out;
        }

    /** The rule and the INSERT of a new swap, under the requester's lock (3.31.156). @return array{error?:string,id?:int} */
    private function swap_create_locked($requester,$target,$date,$a,$b){
            global $wpdb;$table=$wpdb->prefix.'ews_schedule_swaps';
            $error=SwapRules::checkCanAsk($this->swap_open_on_day($date,(int)$requester->id),(int)$requester->id,(int)$target);
            if($error)return ['error'=>$error];
            $ok=$wpdb->insert($table,[
                'requester_employee_id'=>(int)$requester->id,'target_employee_id'=>(int)$target,'work_date'=>$date,
                'requester_status'=>$a->status,'target_status'=>$b->status,'status'=>'Pending',
                'requested_by'=>get_current_user_id(),'created_at'=>current_time('mysql')
            ],['%d','%d','%s','%s','%s','%s','%d','%s']);
            if(!$ok)return ['error'=>'save'];
            return ['id'=>(int)$wpdb->insert_id];
        }

    public function swap_request_respond(){
            if(!is_user_logged_in())wp_die('You must be logged in.');
            $id=absint($_POST['swap_id']??0);$decision=sanitize_key($_POST['decision']??'');
            check_admin_referer('ews_swap_respond_'.$id);
            $out=$this->swap_peer_answer($id,$decision);
            if($out==='die_invalid')wp_die('Invalid swap request.');
            $this->swap_redirect(in_array($out,['rejected','awaiting','approved','accepted'],true)?['swap_done'=>$out]:['swap_error'=>$out]);
        }

    /**
     * The colleague's answer to a swap asked of them (3.31.177, docs/tasks/whatsapp.md W0): the body of swap_request_respond(), which
     * now only reads the form and redirects with the result. Called as the answering user.
     * @return string rejected | awaiting | approved | accepted | die_invalid | not_found | save | expired | busy | a rule or apply error code
     */
    public function swap_peer_answer($id,$decision){
            $emp=$this->current_employee();if(!$emp||!in_array($decision,['accept','reject'],true))return 'die_invalid';
            $r=$this->swap_pending_row($id,'AND target_employee_id=%d',(int)$emp->id);
            if(!$r)return 'not_found';
            $req_uid=$this->swap_employee_user_id($r->requester_employee_id);
            if($decision==='reject'){
                $ok=$this->swap_close($id,'Rejected');
                if($ok!==1)return $ok===false?'save':'expired';
                $this->swap_audit('SCHEDULE_SWAP_REJECTED',$r,'Swap rejected by '.$emp->name);
                $this->swap_notify($req_uid,__('Schedule Swap Rejected','workforce-one'),
                    /* translators: 1: colleague, 2: day */
                    sprintf(__('%1$s rejected your schedule swap for %2$s.','workforce-one'),$emp->name,date_i18n('l, d M',strtotime($r->work_date))),'warning',$id,true,$this->swap_requester_url());
                return 'rejected';
            }
            $past=SwapRules::checkNotPast((string)$r->work_date,current_time('Y-m-d'));
            if($past)return $past;
            // One commitment per person and day (3.31.156, SW-b): accepting is refused while this employee has another swap that day
            // (one they asked for, or one they accepted that waits for the approvers); checked and saved under their lock.
            $out=$this->ews_with_lock('swap_emp_'.(int)$emp->id,function()use($r,$emp){
                $error=SwapRules::checkCanAccept(array_values(array_filter($this->swap_open_on_day((string)$r->work_date,(int)$emp->id),function($x)use($r){return $x[3]!==(int)$r->id;})),(int)$emp->id);
                if($error)return $error;
                if($this->swap_manager_mode()!==''){
                    // A day changed since the request cannot go to the approvers either (as swap_apply refuses it without levels).
                    $a=$this->schedule_for_employee_date($r->requester_employee_id,$r->work_date);$b=$this->schedule_for_employee_date($r->target_employee_id,$r->work_date);
                    if(SwapRules::checkStillCurrent((string)$r->requester_status,(string)$r->target_status,$a?(string)$a->status:null,$b?(string)$b->status:null)!==null)return 'changed';
                    $sent=$this->swap_to_approvers($r,$emp);
                    return $sent===true?'awaiting':($sent==='approved'?'approved':['error'=>$sent]);
                }
                $applied=$this->swap_apply($r);
                return $applied===true?true:['error'=>$applied];
            },'busy');
            if($out==='approved')$this->achievement_swap_approved((int)$r->target_employee_id);   // off the lock
            if($out==='awaiting'||$out==='approved')return $out;
            if($out!==true)return is_array($out)?(string)$out['error']:(string)$out;
            $this->achievement_evaluate_swap_acceptance((int)$r->target_employee_id,(int)$r->requester_employee_id,(int)$id);
            $this->audit('SCHEDULE_SWAP_ACCEPTED','schedule_swap',$id,sprintf('Swap accepted by %s for %s: requester %s %s -> %s; target %s %s -> %s', $emp->name,date_i18n('l, d M Y',strtotime($r->work_date)),$r->requester_employee_id,$r->requester_status,$r->target_status,$r->target_employee_id,$r->target_status,$r->requester_status));
            $this->swap_notify($req_uid,__('Schedule Swap Completed','workforce-one'),
                /* translators: 1: day, 2: colleague, 3: your day before, 4: your day now */
                sprintf(__('Your schedule swap for %1$s with %2$s is complete: %3$s ↔ %4$s.','workforce-one'),date_i18n('l, d M',strtotime($r->work_date)),$emp->name,$this->swap_status_word((string)$r->requester_status),$this->swap_status_word((string)$r->target_status)),'success',$id,true,$this->swap_requester_url());
            $this->swap_notify(get_current_user_id(),__('Schedule Swap Completed','workforce-one'),__('Your schedule has been updated after the swap.','workforce-one'),'success',$id);
            return 'accepted';
        }

    public function swap_request_cancel(){
            if(!is_user_logged_in())wp_die('You must be logged in.');
            $id=absint($_POST['swap_id']??0);check_admin_referer('ews_swap_cancel_'.$id);
            $emp=$this->current_employee();if(!$emp)$this->swap_redirect(['swap_error'=>'employee']);
            $r=$this->swap_pending_row($id,'AND requester_employee_id=%d',(int)$emp->id);
            // Not found or not theirs says so; a day that has passed can no longer be cancelled, as in My requests (3.31.156, SW-f).
            if(!$r)$this->swap_redirect(['swap_error'=>'not_found']);
            if(!SwapInbox::canWithdraw('Pending',(string)$r->work_date,current_time('Y-m-d')))$this->swap_redirect(['swap_error'=>'past_date']);
            $ok=$this->swap_close($id,'Cancelled');
            if($ok!==1)$this->swap_redirect(['swap_error'=>$ok===false?'save':'expired']);
            $this->swap_audit('SCHEDULE_SWAP_CANCELLED',$r,'Swap cancelled by '.$emp->name);
            $this->swap_redirect(['swap_done'=>'cancelled']);
        }

    /**
     * Decision taken from the wp-admin Requests page. Returns a Hub outcome; the caller redirects. With levels the administrator
     * decides the current level only, as for leave and overtime (3.31.120): the decision and, on the last level, the exchange are
     * one transaction, so a schedule changed since the request leaves the level open.
     */
    private function swap_admin_decide($id,$decision){
            global $wpdb;$table=$this->ensure_swap_schema();
            $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d AND status IN ('Pending','Awaiting') LIMIT 1",$table,(int)$id));
            if(!$r)return Hub::ERROR;
            $approve=$decision==='approve';
            $ar=$r->status==='Awaiting'?$this->approval_find_request('shift_swap','schedule_swap',(int)$id):null;
            if($ar&&Hub::isOpenApproval((string)$ar->status)){
                if($wpdb->query('START TRANSACTION')===false)return Hub::ERROR;
                $acted=$this->approval_act((int)$ar->id,$approve?'approve':'reject','',false,true,$this->approval_posted_step());
                if(is_wp_error($acted)){$wpdb->query('ROLLBACK');return Hub::fromEngineError($acted->get_error_code());}
                $fresh=$this->approval_find_request('shift_swap','schedule_swap',(int)$id);
                if(!$fresh){$wpdb->query('ROLLBACK');return Hub::ERROR;}
                $outcome=Hub::workflowOutcome((string)$fresh->status);
                $done=true;
                if($outcome===Hub::APPROVED)$done=$this->swap_apply_rows($r,true);
                elseif($outcome===Hub::REJECTED)$done=$this->swap_close((int)$id,'Rejected','Awaiting','decided')===1?true:'save';
                if($done!==true){$wpdb->query('ROLLBACK');return $done==='changed'?Hub::CHANGED:Hub::ERROR;}
                if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return Hub::ERROR;}
                if($outcome===Hub::ADVANCED){$this->swap_notify_approver($fresh,$r);return Hub::ADVANCED;}
                $this->swap_admin_done($r,$outcome===Hub::APPROVED);
                return $outcome;
            }
            // Pending (the colleague has not answered), or the approval already decided: the administrator decides the swap itself.
            if((int)$this->approval_posted_step()>0)return Hub::MOVED;   // the page showed a level that is no longer open (3.31.122)
            if($approve){
                $applied=$this->swap_apply($r,true);
                if($applied!==true)return $applied==='changed'?Hub::CHANGED:Hub::ERROR;
            }elseif($this->swap_close($id,'Rejected',(string)$r->status,'decided')!==1)return Hub::ERROR;
            $this->swap_admin_done($r,$approve);
            return Hub::outcome($decision);
        }

    /** Audit row and the two participants' notes after an administrator's final decision. */
    private function swap_admin_done($r,$approve){
            $id=(int)$r->id;
            $actor=wp_get_current_user()->display_name;
            $this->swap_audit($approve?'SCHEDULE_SWAP_ACCEPTED':'SCHEDULE_SWAP_REJECTED',$r,($approve?'Swap approved by administrator ':'Swap rejected by administrator ').$actor);
            $title=$approve?__('Schedule Swap Completed','workforce-one'):__('Schedule Swap Rejected','workforce-one');
            $type=$approve?'success':'warning';
            $this->swap_notify($this->swap_employee_user_id($r->requester_employee_id),$title,$approve?__('Your schedule swap was completed by an administrator.','workforce-one'):__('Your schedule swap request was rejected by an administrator.','workforce-one'),$type,$id,true,$this->swap_requester_url());   // pushed like every other decision (3.31.156, SW-m)
            $this->swap_notify($this->swap_employee_user_id($r->target_employee_id),$title,$approve?__('Your schedule has been updated after an administrator approved a swap.','workforce-one'):__('A schedule swap offered to you was rejected by an administrator.','workforce-one'),$type,$id,true);
            if($approve)$this->achievement_swap_approved((int)$r->target_employee_id);
        }

    /** Pending swaps for the wp-admin Requests page. */
    private function swap_pending_rows(){
            global $wpdb;$table=$this->ensure_swap_schema();
            return (array)$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE status IN ('Pending','Awaiting') ORDER BY created_at ASC",$table));
        }

    /**
     * The colleague accepted and the workflow has levels: the swap waits for the approvers. Returns true, 'approved' (the approval was
     * approved at once and the days exchanged) or an error code. An approval approved at once and the exchange are one transaction
     * (3.31.156, SW-d): a day changed since the request rolls both back, and the swap still waits for the colleague, as without levels.
     * Before, the approval was committed first and a changed day left it approved with the swap waiting for ever.
     */
    private function swap_to_approvers($r,$emp){
            global $wpdb;$table=$this->ensure_swap_schema();
            if($wpdb->query('START TRANSACTION')===false)return 'save';
            $ok=$wpdb->update($table,['status'=>'Awaiting','responded_by'=>get_current_user_id(),'responded_at'=>current_time('mysql')],['id'=>(int)$r->id,'status'=>'Pending'],['%s','%d','%s'],['%d','%s']);
            if($ok!==1){$wpdb->query('ROLLBACK');return $ok===false?'save':'expired';}
            if(is_wp_error($this->approval_start('shift_swap','schedule_swap',(int)$r->id,(int)$r->requester_employee_id,[],false))){$wpdb->query('ROLLBACK');return 'approval';}
            $ar=$this->approval_find_request('shift_swap','schedule_swap',(int)$r->id);
            $approved=$ar && Hub::workflowOutcome((string)$ar->status)===Hub::APPROVED;
            if($approved){
                $r->status='Awaiting';
                $done=$this->swap_apply_rows($r,'start');   // Approved; nobody decided, so decided_by/decided_at stay empty
                if($done!==true){$wpdb->query('ROLLBACK');$r->status='Pending';return $done;}
            }
            if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');$r->status='Pending';return 'save';}
            $r->status='Awaiting';
            $this->swap_audit('SCHEDULE_SWAP_ACCEPTED',$r,'Swap accepted by '.$emp->name.', waiting for approval');
            if($approved){$this->swap_approved_after($r);return 'approved';}
            $this->swap_notify_approver($ar,$r);
            $this->swap_notify($this->swap_employee_user_id($r->requester_employee_id),__('Swap accepted, waiting for approval','workforce-one'),
                /* translators: 1: colleague, 2: day */
                sprintf(__('%1$s accepted your swap for %2$s. It is applied once it is approved.','workforce-one'),$emp->name,date_i18n('l, d M',strtotime($r->work_date))),'info',(int)$r->id,true,$this->swap_requester_url());
            return true;
        }

    private function swap_notify_approver($ar,$r){
            $step=$ar?$this->approval_current_step((int)$ar->id):null;
            if(!$step||!$step->approver_wp_user_id)return;
            global $wpdb;
            $a=$this->people_name((int)$r->requester_employee_id);
            $b=$this->people_name((int)$r->target_employee_id);
            $this->notify((int)$step->approver_wp_user_id,'swap',__('Shift swap to approve','workforce-one'),
                /* translators: 1: employee, 2: colleague, 3: day, 4: status, 5: status */
                sprintf(__('%1$s and %2$s agreed to swap %3$s: %4$s ↔ %5$s.','workforce-one'),(string)$a,(string)$b,date_i18n('l, d M',strtotime($r->work_date)),$r->requester_status,$r->target_status),
                ['type'=>'info','entity_id'=>(int)$r->id,'url'=>$this->swap_inbox_url((int)$r->id)]);
        }

    /** Audit row and the two participants' notes after the days were exchanged and committed (3.31.130). */
    private function swap_approved_after($r){
            $this->swap_audit('SCHEDULE_SWAP_APPROVED',$r,'Swap approved');
            foreach([(int)$r->requester_employee_id,(int)$r->target_employee_id] as $eid)
                $this->swap_notify($this->swap_employee_user_id($eid),__('Schedule Swap Completed','workforce-one'),
                    /* translators: 1: day, 2: the requester's day before, 3: the requester's day now */
                    sprintf(__('Your schedule swap for %1$s was approved: %2$s ↔ %3$s.','workforce-one'),date_i18n('l, d M',strtotime($r->work_date)),$this->swap_status_word((string)$r->requester_status),$this->swap_status_word((string)$r->target_status)),'success',(int)$r->id,true,(int)$eid===(int)$r->requester_employee_id?$this->swap_requester_url():null);
        }

    /** Audit row and the two participants' notes after an approver rejected the swap (3.31.130). */
    private function swap_rejected_after($r){
            $id=(int)$r->id;
            $this->swap_audit('SCHEDULE_SWAP_REJECTED',$r,'Swap rejected by approver '.wp_get_current_user()->display_name);
            foreach([(int)$r->requester_employee_id,(int)$r->target_employee_id] as $eid)
                $this->swap_notify($this->swap_employee_user_id($eid),__('Schedule Swap Rejected','workforce-one'),
                    /* translators: %s: day */
                    sprintf(__('The schedule swap for %s was not approved.','workforce-one'),date_i18n('l, d M',strtotime($r->work_date))),'warning',$id,true,(int)$eid===(int)$r->requester_employee_id?$this->swap_requester_url():null);
        }

    /**
     * An approver's decision and what it does to the swap, in one transaction like the Hub's (3.31.130): the level, the exchange of
     * the two days (or the Rejected status) are saved together or not at all. Before, the level was decided first and committed on
     * its own; a schedule that changed in between left the approval APPROVED and the swap Awaiting for ever.
     * Returns 'approved', 'rejected', 'advanced' or a ?swap_error= code ('changed': a schedule was edited since the request, and
     * the level stays open). Audit and notifications run after the COMMIT, in the callers.
     */
    private function swap_manager_decision($r,$ar,$decision,$note,$posted){
            global $wpdb;$id=(int)$r->id;
            if($wpdb->query('START TRANSACTION')===false)return 'save';
            $acted=$this->approval_act((int)$ar->id,$decision,$note,false,false,$posted);
            if(is_wp_error($acted)){$wpdb->query('ROLLBACK');return $this->approval_error_code($acted);}
            $fresh=$this->approval_find_request('shift_swap','schedule_swap',$id);
            if(!$fresh){$wpdb->query('ROLLBACK');return 'save';}
            $outcome='advanced';
            $state=Hub::workflowOutcome((string)$fresh->status);   // as the Hub reads it (3.31.156, SW-g)
            if($state===Hub::APPROVED){
                $outcome='approved';
                $done=$this->swap_apply_rows($r,true);
            }elseif($state===Hub::REJECTED){
                $outcome='rejected';
                $done=$this->swap_close($id,'Rejected','Awaiting','decided')===1?true:'save';
            }else $done=true;
            if($done!==true){$wpdb->query('ROLLBACK');return $done;}
            if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return 'save';}
            return $outcome;
        }

    /** An approver decides a swap waiting for them (app → Schedule). */
    public function swap_manager_decide(){
            if(!is_user_logged_in())wp_die('You must be logged in.');
            $id=absint($_POST['swap_id']??0);$decision=sanitize_key($_POST['decision']??'');
            check_admin_referer('ews_swap_decide_'.$id);
            $out=$this->swap_approver_decide($id,$decision,$this->approval_posted_note(),$this->approval_posted_step());
            $this->swap_redirect(in_array($out,['approved','rejected','advanced'],true)?['swap_done'=>$out]:['swap_error'=>$out]);
        }

    /**
     * An approver's decision on a swap the colleague accepted (3.31.177, docs/tasks/whatsapp.md W0): the body of swap_manager_decide(),
     * which now only reads the form and redirects with the result. Called as the deciding user; $posted: the level the decider saw.
     * @return string approved | rejected | advanced | invalid | not_found | moved | access | a past-day code | an approval error code
     */
    public function swap_approver_decide($id,$decision,$note,$posted){
            if(!in_array($decision,['approve','reject'],true))return 'invalid';
            global $wpdb;$table=$this->ensure_swap_schema();
            $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d AND status='Awaiting' LIMIT 1",$table,$id));
            if(!$r)return 'not_found';
            $ar=$this->approval_find_request('shift_swap','schedule_swap',$id);
            if($ar && $this->approval_level_moved(Hub::isOpenApproval((string)$ar->status)?(int)$ar->id:0,$posted))return 'moved';
            if(!$ar||!$this->approval_can_act((int)$ar->id))return 'access';
            if($decision==='approve'){$past=SwapRules::checkNotPast((string)$r->work_date,current_time('Y-m-d'));if($past)return $past;}
            $out=$this->swap_manager_decision($r,$ar,$decision,(string)$note,$posted);
            if($out==='approved'){$this->swap_approved_after($r);$this->achievement_swap_approved((int)$r->target_employee_id);return 'approved';}
            if($out==='rejected'){$this->swap_rejected_after($r);return 'rejected';}
            if($out!=='advanced')return $out;
            $this->swap_notify_approver($this->approval_find_request('shift_swap','schedule_swap',$id),$r);
            return 'advanced';
        }

    /**
     * Swaps waiting for the signed-in user's approval: as its approver (a substitute included), or as the manager away who may still
     * decide what waits for their substitute, as in My approvals (3.31.156, SW-h). @return object[]
     */
    private function swap_awaiting_my_approval(){
            if($this->swap_manager_mode()==='')return [];
            global $wpdb;$table=$this->ensure_swap_schema();$at=$this->approval_tables();
            $away=$this->approval_inbox_away();
            return (array)$wpdb->get_results($wpdb->prepare("SELECT s.*,a.name requester_name,b.name target_name,st.id approval_step FROM %i s
                INNER JOIN %i ar ON ar.entity_type='schedule_swap' AND ar.entity_id=s.id AND ar.status LIKE %s
                INNER JOIN %i st ON st.approval_request_id=ar.id AND st.status='PENDING' AND (st.approver_wp_user_id=%d OR (%d>0 AND st.for_employee_id=%d))
                LEFT JOIN %i a ON a.id=s.requester_employee_id LEFT JOIN %i b ON b.id=s.target_employee_id
                WHERE s.status='Awaiting' ORDER BY s.work_date ASC LIMIT 50",$table,$at['requests'],$wpdb->esc_like('WAITING').'%',$at['instances'],get_current_user_id(),$away,$away,$this->employees,$this->employees));
        }

    private function swap_requests_for_user($emp_id,$week_start=null,$week_end=null){
            global $wpdb;$table=$this->ensure_swap_schema();
            $where="(s.requester_employee_id=%d OR s.target_employee_id=%d)";
            $args=[$emp_id,$emp_id];
            if($week_start && $week_end){
                $where.=" AND s.work_date BETWEEN %s AND %s";
                $args[]=$week_start;$args[]=$week_end;
            }
            $sql="SELECT s.*,a.name requester_name,b.name target_name
                  FROM {$table} s
                  LEFT JOIN {$this->employees} a ON a.id=s.requester_employee_id
                  LEFT JOIN {$this->employees} b ON b.id=s.target_employee_id
                  WHERE {$where}
                  ORDER BY s.work_date DESC,s.id DESC
                  LIMIT 50";
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared -- the SQL is fixed text and prepare() fragments built in this function
            return $wpdb->get_results($wpdb->prepare($sql,...$args));
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared
        }

    /* ------------------------------------------------------------------ My approvals / My requests (3.31.103) */

    /** A swap waiting for an approver (after the colleague accepted), for the My approvals inbox. @return array<string,mixed>|null */
    private function swap_approval_card($id,$light=false){
            global $wpdb;$table=$this->ensure_swap_schema();
            $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d AND status='Awaiting' LIMIT 1",$table,(int)$id));
            if(!$r)return null;
            if($light)return ['employee_id'=>(int)$r->requester_employee_id,'tone'=>'swap','since'=>(string)$r->created_at,'anchor'=>'apv-swap-'.(int)$id];   // no names for the counts (3.31.148)
            $r->requester_name=$this->people_name((int)$r->requester_employee_id);$r->target_name=$this->people_name((int)$r->target_employee_id);
            $day=date_i18n('D j M',strtotime((string)$r->work_date));
            return ['employee_id'=>(int)$r->requester_employee_id,'tone'=>'swap','kind'=>__('Shift swap','workforce-one'),
                /* translators: 1: day, 2: colleague's name */
                'what'=>sprintf(__('%1$s with %2$s (they accepted)','workforce-one'),$day,(string)$r->target_name),
                'facts'=>[[__('Day','workforce-one'),$day],[(string)$r->requester_name,$r->requester_status.' → '.$r->target_status],[(string)$r->target_name,$r->target_status.' → '.$r->requester_status]],'since'=>(string)$r->created_at,
                'action'=>'ews_swap_decide','nonce'=>'ews_swap_decide_'.(int)$id,'fields'=>['swap_id'=>(int)$id],'anchor'=>'apv-swap-'.(int)$id,
                // The colleague's answer before the levels, as in the path the requester sees (3.31.124).
                'path_before'=>[['order'=>0,'mark'=>'↔','label'=>(string)$r->target_name,'who'=>'','state'=>'done','sub'=>__('Accepted','workforce-one')]]]
                +($this->approvals_face?['face'=>['big'=>$day,'line'=>$r->requester_name.': '.$this->swap_status_word((string)$r->target_status).' · '.$r->target_name.': '.$this->swap_status_word((string)$r->requester_status),
                    'signals'=>[['check',sprintf(/* translators: %s: colleague's name */__('%s accepted','workforce-one'),$r->target_name),'']]]]:[]);   // 3.31.203: what each will work
        }

    /** The swaps an employee asked for, for My requests (withdrawn on the Schedule page, as today). @return list<array<string,mixed>> */
    private function swap_my_requests($employee_id,$limit=10){
            global $wpdb;$table=$this->ensure_swap_schema();
            $out=[];$today=current_time('Y-m-d');$inbox=$this->my_approvals_enabled();
            $rows=(array)$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE requester_employee_id=%d ORDER BY created_at DESC,id DESC LIMIT %d",$table,(int)$employee_id,(int)$limit));
            $names=$this->people_brief_by_ids(array_map(function($r){return (int)$r->target_employee_id;},$rows));
            $levels=$this->swap_manager_mode()!=='';
            // Rejected swaps that reached the approvers (one query): the others were declined by the colleague.
            $engine=[];
            foreach($this->approval_find_requests(array_values(array_filter(array_map(function($r){return $r->status==='Rejected'?['shift_swap','schedule_swap',(int)$r->id]:null;},$rows)))) as $ar)$engine[(int)$ar->entity_id]=true;
            foreach($rows as $r){
                $name=isset($names[(int)$r->target_employee_id])?(string)$names[(int)$r->target_employee_id]->name:'';
                $state=SwapInbox::state((string)$r->status,(string)$r->work_date,$today);
                $peer=SwapInbox::waitsForPeer((string)$r->status,(string)$r->work_date,$today);
                // Where it stands (3.31.124): the colleague's answer first, then the approvers' levels (the engine's path, once it starts).
                if($peer)$sub=sprintf(/* translators: %s: colleague's name */__('With %s · waiting for their answer','workforce-one'),$name);
                elseif($r->status==='Pending')$sub=sprintf(/* translators: %s: colleague's name */__('With %s · the day passed before they answered','workforce-one'),$name);
                elseif($r->status==='Awaiting')$sub=sprintf(/* translators: %s: colleague's name */__('With %s · they accepted','workforce-one'),$name);
                elseif($state==='approved')$sub=sprintf(/* translators: %s: colleague's name */__('With %s · the days were exchanged','workforce-one'),$name);
                elseif($state==='withdrawn')$sub=sprintf(/* translators: %s: colleague's name */__('With %s · withdrawn','workforce-one'),$name);
                elseif($state==='rejected')$sub=!isset($engine[(int)$r->id]) && !(int)($r->decided_by??0)
                    ?sprintf(/* translators: %s: colleague's name */__('With %s · they declined','workforce-one'),$name):sprintf(/* translators: %s: colleague's name */__('With %s · not approved','workforce-one'),$name);
                else $sub=sprintf(/* translators: %s: colleague's name */__('With %s','workforce-one'),$name);
                $colleague=['order'=>0,'mark'=>'↔','label'=>$name!==''?$name:__('Colleague','workforce-one'),'who'=>'',
                    'state'=>$peer?'now':($r->status==='Pending'?'cancelled':'done'),'sub'=>$peer?__('Waiting for their answer','workforce-one'):($r->status==='Pending'?__('Did not answer','workforce-one'):__('Answered','workforce-one'))];
                $wf=$this->requests_waiting;
                $path=null;
                if($peer){
                    $steps=[$colleague];
                    if($levels)$steps[]=['order'=>1,'state'=>'next','label'=>__('Approver','workforce-one'),'who'=>'','sub'=>__('After they accept','workforce-one')];
                    // Waiting first (3.31.202) counts the steps: every level after the colleague, not only the next one.
                    if($wf)for($i=2,$n=\WorkforceOne\Approvals\Workflows::levelCount($this->swap_manager_mode(),[]);$i<=$n;$i++)$steps[]=['order'=>$i]+$steps[1];
                    $path=['id'=>0,'level'=>0,'levels'=>0,'hours'=>0.0,'overdue'=>false,'moved_from'=>'','note'=>'','steps'=>$steps];
                }
                $out[]=['key'=>'swap-'.(int)$r->id,'tone'=>'swap','title'=>__('Shift swap','workforce-one').' · '.date_i18n('j M',strtotime((string)$r->work_date)),'sub'=>$sub,
                    'state'=>$state,'when'=>(string)$r->created_at,'approval'=>['shift_swap','schedule_swap',(int)$r->id],'id'=>(int)$r->id,
                    'withdraw'=>$inbox && SwapInbox::canWithdraw((string)$r->status,(string)$r->work_date,$today)?'swap':'',
                    'path'=>$path,'path_before'=>in_array($r->status,['Awaiting','Accepted','Approved','Rejected'],true) && (int)$r->responded_by?[$colleague]:[],
                    'link'=>$inbox?'':add_query_arg('ews_view','schedule',$this->app_home_url())]
                    +($wf?['name'=>$name!==''?sprintf(/* translators: %s: colleague's name */__('Swap with %s','workforce-one'),$name):__('Shift swap','workforce-one'),'line'=>date_i18n('D j M',strtotime((string)$r->work_date)),'detail'=>$sub,
                        'since'=>(string)$r->created_at,'done_at'=>(string)($r->responded_at??'')]:[]);
            }
            return $out;
        }

    /* ------------------------------------------------------------------ the colleague's answer in My approvals (3.31.124) */

    /** "Office" / "WFH" as the person reads it. */
    private function swap_status_word($status){
            $m=['Office'=>__('Office','workforce-one'),'WFH'=>__('WFH','workforce-one')];
            return $m[(string)$status]??(string)$status;
        }

    /**
     * Swaps asked of this employee and not answered yet, whatever week their day is in (owner decision 2026-10-24), with both
     * schedule days as they are now (a changed day can only be declined). One query.
     * @return object[]
     */
    private function swap_peer_waiting($employee_id){
            global $wpdb;$table=$this->ensure_swap_schema();
            return (array)$wpdb->get_results($wpdb->prepare("SELECT s.*,sa.status cur_a,sb.status cur_b FROM %i s
                LEFT JOIN %i sa ON sa.employee_id=s.requester_employee_id AND sa.work_date=s.work_date
                LEFT JOIN %i sb ON sb.employee_id=s.target_employee_id AND sb.work_date=s.work_date
                WHERE s.target_employee_id=%d AND s.status='Pending' AND s.work_date>=%s ORDER BY s.created_at ASC LIMIT 50",$table,$this->schedule,$this->schedule,(int)$employee_id,current_time('Y-m-d')));
        }

    /**
     * swap_peer_waiting() as My approvals cards, with their requester (3.31.124): the requesters in one query, a deactivated one's
     * swap left out (design: edge cases), the Shift Swap type read once. @return list<array{0:object,1:object,2:array<string,mixed>}>
     */
    private function swap_peer_cards($employee_id){
            $rows=$this->swap_peer_waiting((int)$employee_id);
            if(!$rows)return [];
            $who=$this->people_by_ids(array_map(function($r){return (int)$r->requester_employee_id;},$rows),true);
            $levels=$this->swap_manager_mode()!=='';$out=[];
            foreach($rows as $r){
                $emp=$who[(int)$r->requester_employee_id]??null;
                if($emp)$out[]=[$r,$emp,$this->swap_peer_card($r,$emp,$levels)];
            }
            return $out;
        }

    /**
     * The card of a swap asked of the person (My approvals): accept or decline, with the form of the Schedule page (ews_swap_respond,
     * the same checks). No level: the colleague's answer is not an approval level. Never in "Approve the selected".
     * @param object $who the requester (an active employee row)
     * @param bool $levels whether the Shift Swap type has approval levels (swap_manager_mode(), read once by the caller)
     * @return array<string,mixed>
     */
    private function swap_peer_card($r,$who,$levels){
            $day=date_i18n('l j M',strtotime((string)$r->work_date));
            $first=trim((string)strtok((string)$who->name,' '));
            $stale=SwapRules::checkStillCurrent((string)$r->requester_status,(string)$r->target_status,$r->cur_a!==null?(string)$r->cur_a:null,$r->cur_b!==null?(string)$r->cur_b:null)!==null;
            $hint=$stale?__('Your or their day changed since; you can only decline it.','workforce-one'):($levels?__('After you accept, it goes to the approver.','workforce-one'):'');
            return ['employee_id'=>(int)$r->requester_employee_id,'tone'=>'swap','kind'=>__('Shift swap · asked of you','workforce-one'),'what'=>$day,'facts'=>[],'since'=>(string)$r->created_at,
                'action'=>'ews_swap_respond','nonce'=>'ews_swap_respond_'.(int)$r->id,'fields'=>['swap_id'=>(int)$r->id],
                'peer'=>true,'bulk'=>false,'item_key'=>'swap-'.(int)$r->id,'anchor'=>'apv-swap-'.(int)$r->id,'stale'=>$stale,'hint'=>$hint,
                'decisions'=>['yes'=>$stale?null:['accept',__('Accept','workforce-one')],'no'=>['reject',__('Decline','workforce-one')]],
                /* translators: %s: colleague's first name */
                'trade'=>[[__('You will work','workforce-one'),$this->swap_status_word((string)$r->requester_status)],[sprintf(__('%s will work','workforce-one'),$first),$this->swap_status_word((string)$r->target_status)]]]
                +($this->approvals_face?['face'=>['kind'=>__('Shift swap','workforce-one'),'big'=>$day,'line'=>__('You will work','workforce-one').': '.$this->swap_status_word((string)$r->requester_status).' · '.sprintf(__('%s will work','workforce-one'),$first).': '.$this->swap_status_word((string)$r->target_status),
                    'signals'=>$hint!==''?[[$stale?'alert':'info',$hint,$stale?'warn':'']]:[]]]:[]);   // 3.31.203
        }

    /** Swaps this employee asked for that still wait (for the colleague or the approvers): the Schedule page's count. */
    private function swap_waiting_mine_count($employee_id){
            global $wpdb;$table=$this->ensure_swap_schema();
            return (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE requester_employee_id=%d AND (status='Awaiting' OR (status='Pending' AND work_date>=%s))",$table,(int)$employee_id,current_time('Y-m-d')));
        }

    /** A swap linked from a notification that no longer waits for this person: withdrawn | answered | past | other ('' when it still waits). */
    private function swap_state_for($id,$employee_id){
            global $wpdb;$table=$this->ensure_swap_schema();
            $r=$wpdb->get_row($wpdb->prepare("SELECT status,work_date FROM %i WHERE id=%d AND (target_employee_id=%d OR requester_employee_id=%d)",$table,(int)$id,(int)$employee_id,(int)$employee_id));
            if(!$r)return 'other';
            if($r->status==='Cancelled')return 'withdrawn';
            if($r->status==='Pending')return SwapInbox::waitsForPeer('Pending',(string)$r->work_date,current_time('Y-m-d'))?'':'past';
            return 'answered';
        }

    /** The requester withdraws a swap still waiting for the colleague (My requests), and the colleague is told (owner decision). @return true|string */
    private function swap_withdraw($id,$employee_id){
            $r=$this->swap_pending_row((int)$id,'AND requester_employee_id=%d',(int)$employee_id);
            if(!$r || !SwapInbox::canWithdraw('Pending',(string)$r->work_date,current_time('Y-m-d')))return 'done';
            $ok=$this->swap_close((int)$id,'Cancelled');
            if($ok!==1)return $ok===false?'save':'done';
            $name=$this->people_name((int)$employee_id);
            $this->swap_audit('SCHEDULE_SWAP_CANCELLED',$r,'Swap withdrawn by '.$name);
            $this->swap_notify($this->swap_employee_user_id((int)$r->target_employee_id),__('Swap request withdrawn','workforce-one'),
                /* translators: 1: colleague, 2: day */
                sprintf(__('%1$s withdrew the swap request for %2$s.','workforce-one'),$name,date_i18n('l, d M',strtotime((string)$r->work_date))),'info',(int)$id,true,$this->swap_inbox_url((int)$id));
            return true;
        }

    /**
     * The New request sheet's swap (3.31.105, owner decision 2026-10-16): the next two weeks' days this
     * employee is at the Office or at home, and the colleagues of the same department (their team
     * first; never another department, as the swap itself requires), each with their status that day
     * and whether a swap between the two is already waiting.
     * @return array{reason:string,days:array<string,string>,people:list<array{id:int,name:string,team:bool,days:array<string,array{status:string,ok:bool,busy:bool}>}>}
     */
    private function swap_new_choices($emp){
            global $wpdb;$table=$this->ensure_swap_schema();
            $out=['reason'=>'','days'=>[],'people'=>[]];
            $dept=$emp?(int)($emp->department_id??0):0;
            if(!$emp || !$dept){$out['reason']='department';return $out;}
            $today=current_time('Y-m-d');$to=gmdate('Y-m-d',strtotime($today.' +13 days'));
            foreach((array)$wpdb->get_results($wpdb->prepare("SELECT work_date,status FROM %i WHERE employee_id=%d AND work_date BETWEEN %s AND %s ORDER BY work_date",$this->schedule,(int)$emp->id,$today,$to)) as $r)
                if(in_array((string)$r->status,SwapRules::SWAPPABLE,true))$out['days'][(string)$r->work_date]=(string)$r->status;
            if(!$out['days']){$out['reason']='days';return $out;}
            $ids=array_values(array_diff($this->people_department_member_ids($dept),[(int)$emp->id]));
            if(!$ids){$out['reason']='people';return $out;}
            $mates=[];
            foreach($this->team_ids_for_employee((int)$emp->id) as $tid)foreach($this->team_member_ids((int)$tid) as $m)$mates[(int)$m]=true;
            $ph=implode(',',array_fill(0,count($ids),'%d'));$dates=array_keys($out['days']);$dph=implode(',',array_fill(0,count($dates),'%s'));
            $st=[];
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names are the plugin's own, built from $wpdb->prefix; one placeholder per IN value; the values go to prepare()
            foreach((array)$wpdb->get_results($wpdb->prepare("SELECT employee_id,work_date,status FROM {$this->schedule} WHERE employee_id IN ($ph) AND work_date IN ($dph)",array_merge($ids,$dates))) as $r)$st[(int)$r->employee_id][(string)$r->work_date]=(string)$r->status;
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $busy=[];
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table names are the plugin's own, built from $wpdb->prefix; one placeholder per IN value; the values go to prepare()
            foreach((array)$wpdb->get_results($wpdb->prepare("SELECT requester_employee_id a,target_employee_id b,work_date,status FROM {$table} WHERE status IN ('Pending','Awaiting') AND work_date IN ($dph) AND (requester_employee_id=%d OR target_employee_id=%d)",array_merge($dates,[(int)$emp->id,(int)$emp->id]))) as $r){
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
                $busy[((int)$r->a===(int)$emp->id?(int)$r->b:(int)$r->a)][(string)$r->work_date]=true;
                // A day this employee already has a swap on (asked, or accepted and waiting) is not offered (3.31.156, SW-b).
                if(SwapRules::isCommitment((int)$emp->id,(int)$r->a,(int)$r->b,(string)$r->status))unset($out['days'][(string)$r->work_date]);
            }
            if(!$out['days']){$out['reason']='days';return $out;}
            $names=$this->people_brief_by_ids($ids);   // one query, not one per colleague (3.31.126)
            foreach($ids as $id){
                $days=[];
                foreach($out['days'] as $d=>$mine){$s=$st[$id][$d]??'';$days[$d]=['status'=>$s,'ok'=>SwapRules::checkSwappable($mine,$s?:null)===null,'busy'=>!empty($busy[$id][$d])];}
                $out['people'][]=['id'=>$id,'name'=>isset($names[$id])?$names[$id]->name:null,'team'=>!empty($mates[$id]),'days'=>$days];
            }
            usort($out['people'],function($a,$b){return [$b['team'],$a['name']]<=>[$a['team'],$b['name']];});
            return $out;
        }
}
