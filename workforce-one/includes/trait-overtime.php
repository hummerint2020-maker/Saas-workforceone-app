<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\EarlyLeave\RequestRules as EarlyLeaveRules;
use WorkforceOne\Overtime\RequestRules as OvertimeRules;
use WorkforceOne\Requests\Hub;

/**
 * Overtime requests and Early Leave requests.
 *
 * Overtime has two modes like Leave: normal (ews_manage_time decides) and the approval
 * workflow ('overtime' workflow active). Early Leave is always decided by ews_manage_time.
 * Validation rules live in src/Overtime and src/EarlyLeave (pure, unit tested).
 * Behaviour is pinned by tests/e2e_overtime.py.
 */
trait EWS_Overtime_Trait {

    /* ------------------------------------------------------------------ overtime helpers */

    private function overtime_enabled(){
            return (bool)$this->option('ews_feature_overtime');
        }

    /** The approved overtime of one employee on a day, read once in a request. @return array<int,array{start:string,end:string}> */
    private function approved_overtime_on($employee_id,$date){
            static $read=[];
            $key=(int)$employee_id.'|'.$date;
            if(isset($read[$key]))return $read[$key];
            global $wpdb;
            $rows=(array)$wpdb->get_results($wpdb->prepare("SELECT start_time,end_time FROM %i WHERE employee_id=%d AND overtime_date=%s AND status='Approved' ORDER BY start_time",$wpdb->prefix.'ews_overtime_requests',(int)$employee_id,(string)$date));
            return $read[$key]=array_map(function($r){return ['start'=>(string)$r->start_time,'end'=>(string)$r->end_time];},$rows);
        }

    private function overtime_request_minutes($start,$end){
            return OvertimeRules::minutes((string)$start,(string)$end);
        }

    private function overtime_date_is_future($date){
            return OvertimeRules::isAllowedDate((string)$date,current_time('Y-m-d'));
        }

    private function overtime_overlap($employee_id,$date,$start,$end,$except_id=0){
            global $wpdb;
            return (bool)$wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}ews_overtime_requests WHERE employee_id=%d AND overtime_date=%s AND status IN ('Pending','Approved') AND start_time<%s AND end_time>%s AND id<>%d LIMIT 1",
                $employee_id,$date,OvertimeRules::withSeconds((string)$end),OvertimeRules::withSeconds((string)$start),(int)$except_id
            ));
        }

    private function overtime_redirect($args=[]){
            $url=wp_get_referer();if(!$url||strpos($url,'admin-post.php')!==false)$url=$this->app_home_url();
            $url=remove_query_arg(['overtime_sent','overtime_error','leave_sent','leave_error','early_error','break_success','break_error','time_success','time_error','ews_note_sig','saved','imported','grid_saved','time_reset','time_saved'],$url);
            $url=add_query_arg('ews_view',$this->approvals_return_view('overtime'),$url);if($args)$url=add_query_arg($args,$url);
            wp_safe_redirect($url);exit;
        }

    private function overtime_workflow_mode(){
            $w=$this->approval_workflow('overtime');
            return ($w && (int)$w->active===1)?strtoupper((string)$w->approval_mode):'';
        }

    /** Pending -> Approved/Rejected. @return true|string overtime_error code */
    private function overtime_set_status($id,$status){
            global $wpdb;
            $ok=$wpdb->update($wpdb->prefix.'ews_overtime_requests',['status'=>$status,'reviewed_by'=>get_current_user_id(),'reviewed_at'=>current_time('mysql')],['id'=>(int)$id,'status'=>'Pending'],['%s','%d','%s'],['%d','%s']);
            if($ok!==1)return $ok===false?'save':'done';
            return true;
        }

    private function overtime_notify($user_id,$title,$msg,$id){
            $this->notify((int)$user_id,'overtime',$title,$msg,['entity_id'=>$id]);
        }

    /** Tell the employee the final outcome and write the audit entry. */
    private function overtime_finalized($req,$emp,$approved){
            $id=(int)$req->id;
            $msg=$approved
                /* translators: 1: day, 2: start time, 3: end time, 4: duration */
                ?sprintf(__('Your overtime request for %1$s (%2$s–%3$s, %4$s) has been approved.','workforce-one'),$req->overtime_date,$req->start_time,$req->end_time,OvertimeRules::durationText((int)$req->requested_minutes))
                /* translators: 1: day, 2: start time, 3: end time */
                :sprintf(__('Your overtime request for %1$s (%2$s–%3$s) has been rejected.','workforce-one'),$req->overtime_date,$req->start_time,$req->end_time);
            $this->audit($approved?'overtime_approved':'overtime_rejected','overtime_request',$id,($approved?'Approved':'Rejected').' by '.wp_get_current_user()->display_name);
            if($emp->wp_user_id)$this->overtime_notify($emp->wp_user_id,$approved?__('Overtime Approved','workforce-one'):__('Overtime Rejected','workforce-one'),$msg,$id);
        }

    /* ------------------------------------------------------------------ overtime handlers */

    public function overtime_request_create(){
            if(!$this->overtime_enabled())$this->overtime_redirect(['overtime_error'=>'disabled']);
            if(!is_user_logged_in())wp_die('You must be logged in.');
            check_admin_referer('ews_overtime_request_create');
            $emp=$this->current_employee();if(!$emp)$this->overtime_redirect(['overtime_error'=>'employee']);
            $date=sanitize_text_field(wp_unslash($_POST['overtime_date']??''));
            $start=sanitize_text_field(wp_unslash($_POST['start_time']??''));
            $end=sanitize_text_field(wp_unslash($_POST['end_time']??''));
            $reason=trim(sanitize_textarea_field(wp_unslash($_POST['reason']??'')));
            $facts=['date'=>$date,'today'=>current_time('Y-m-d'),'start'=>$start,'end'=>$end,'reason'=>$reason];
            $error=OvertimeRules::check($facts);
            if($error)$this->overtime_redirect(['overtime_error'=>$error]);
            $this->ensure_overtime_schema();
            // One request at a time per employee (3.31.91): two requests sent together both passed the
            // overlap check and the same minutes were counted twice. The overlap is checked again after
            // the insert, inside the transaction.
            $r=$this->ews_with_lock('overtime_emp_'.(int)$emp->id,function()use($emp,$date,$start,$end,$reason){return $this->overtime_create_locked($emp,$date,$start,$end,$reason);},['error'=>'busy']);
            if(isset($r['error']))$this->overtime_redirect(['overtime_error'=>$r['error']]);
            $id=(int)$r['id'];$ar=$r['ar'];
            $minutes=OvertimeRules::minutes($start,$end);$hours=OvertimeRules::hours($minutes);
            $this->audit('overtime_request','overtime_request',$id,$emp->name.' requested '.$hours.' overtime hour(s) on '.$date);
            if($ar){
                if($ar->status==='APPROVED'){
                    if($emp->wp_user_id)$this->overtime_notify($emp->wp_user_id,__('Overtime Approved','workforce-one'),
                        /* translators: 1: day, 2: start time, 3: end time */
                        sprintf(__('Your overtime request for %1$s (%2$s–%3$s) has been approved.','workforce-one'),$date,$start,$end),$id);
                }else{
                    $step=$this->approval_current_step((int)$ar->id);
                    if($step&&$step->approver_wp_user_id)$this->overtime_notify($step->approver_wp_user_id,__('Overtime Approval Required','workforce-one'),
                        /* translators: 1: employee name, 2: hours, 3: day, 4: start time, 5: end time, 6: approval level number */
                        sprintf(__('%1$s requested %2$s hour(s) of overtime on %3$s (%4$s–%5$s). It is awaiting your Level %6$d approval.','workforce-one'),$emp->name,$hours,$date,$start,$end,(int)$step->step_order),$id);
                }
                $this->overtime_redirect(['overtime_sent'=>$hours]);
            }
            /* translators: 1: employee name, 2: hours, 3: day, 4: start time, 5: end time */
            $msg=sprintf(__('%1$s requested %2$s hour(s) of overtime on %3$s (%4$s–%5$s). Approval is required.','workforce-one'),$emp->name,$hours,$date,$start,$end);
            foreach(get_users(['capability'=>'ews_manage_time','fields'=>['ID']]) as $m){
                if((int)$m->ID===(int)get_current_user_id())continue;
                $this->overtime_notify($m->ID,__('Overtime Request','workforce-one'),$msg,$id);
            }
            $this->overtime_redirect(['overtime_sent'=>$hours]);
        }

    /**
     * Saves an overtime request under the employee's lock, in one transaction: the overlap is checked
     * before and again after the insert (a request saved at the same moment wins, this one is refused).
     * @return array{error?:string,id?:int,ar?:?object}
     */
    private function overtime_create_locked($emp,$date,$start,$end,$reason){
            global $wpdb;$table=$wpdb->prefix.'ews_overtime_requests';$now=current_time('mysql');
            if($this->overtime_overlap((int)$emp->id,$date,$start,$end))return ['error'=>'overlap'];
            $minutes=OvertimeRules::minutes($start,$end);
            $row=['employee_id'=>(int)$emp->id,'overtime_date'=>$date,'start_time'=>$start,'end_time'=>$end,'requested_minutes'=>$minutes,'reason'=>$reason,'status'=>'Pending','requested_by'=>get_current_user_id(),'requested_at'=>$now];
            $formats=['%d','%s','%s','%s','%d','%s','%s','%d','%s'];
            $fail=function($code)use($wpdb){$wpdb->query('ROLLBACK');return ['error'=>$code];};
            if($wpdb->query('START TRANSACTION')===false)return ['error'=>'save'];
            if($wpdb->insert($table,$row,$formats)===false)return $fail('save');
            $id=(int)$wpdb->insert_id;
            if($this->overtime_overlap((int)$emp->id,$date,$start,$end,$id))return $fail('overlap');
            $ar=null;
            // An active workflow in mode NONE auto-approves through the approval engine.
            if($this->overtime_workflow_mode()==='NONE' || \WorkforceOne\Approvals\Workflows::isLevels($this->overtime_workflow_mode())){
                if(is_wp_error($this->approval_start('overtime','overtime_request',$id,(int)$emp->id,['amount'=>round($minutes/60,2)],false)))return $fail('approval');
                $ar=$this->approval_find_request('overtime','overtime_request',$id);
                if(!$ar)return $fail('approval');
                if($ar->status==='APPROVED'){$ok=$this->overtime_set_status($id,'Approved');if($ok!==true)return $fail($ok);}
            }
            if($wpdb->query('COMMIT')===false)return $fail('save');
            return ['id'=>$id,'ar'=>$ar];
        }

    public function overtime_request_respond(){
            if(!$this->overtime_enabled())$this->overtime_redirect(['overtime_error'=>'disabled']);
            check_admin_referer('ews_overtime_respond');
            $id=absint($_POST['request_id']??0);$decision=sanitize_key($_POST['decision']??'');
            if(!$id||!in_array($decision,['approve','reject'],true))$this->overtime_redirect(['overtime_error'=>'invalid']);
            $this->ensure_overtime_schema();global $wpdb;
            $req=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ews_overtime_requests WHERE id=%d LIMIT 1",$id));
            if(!$req)$this->overtime_redirect(['overtime_error'=>'not_found']);
            if($req->status!=='Pending')$this->overtime_redirect(['overtime_done'=>1]);
            $emp=$this->people_employee((int)$req->employee_id,true);
            if(!$emp)$this->overtime_redirect(['overtime_error'=>'employee']);

            $posted=$this->approval_posted_step();   // the level the page showed (3.31.122)
            if(\WorkforceOne\Approvals\Workflows::isLevels($this->overtime_workflow_mode())){
                $ar=$this->approval_find_request('overtime','overtime_request',$id);
                if(!$ar)$this->overtime_redirect(['overtime_error'=>'approval']);
                if($this->approval_level_moved(Hub::isOpenApproval((string)$ar->status)?(int)$ar->id:0,$posted))$this->overtime_redirect(['overtime_error'=>'moved']);
                if(!$this->approval_can_act((int)$ar->id))$this->overtime_redirect(['overtime_error'=>'access']);
                $fail=function($code)use($wpdb){$wpdb->query('ROLLBACK');$this->overtime_redirect(['overtime_error'=>$code]);};
                if($wpdb->query('START TRANSACTION')===false)$this->overtime_redirect(['overtime_error'=>'save']);
                $acted=$this->approval_act((int)$ar->id,$decision,$this->approval_posted_note(),false,false,$posted);
                if(is_wp_error($acted))$fail($this->approval_error_code($acted));
                $fresh=$this->approval_find_request('overtime','overtime_request',$id);
                if(!$fresh)$fail('approval');
                if($fresh->status==='APPROVED'||$fresh->status==='REJECTED'){
                    $ok=$this->overtime_set_status($id,$fresh->status==='APPROVED'?'Approved':'Rejected');
                    if($ok!==true)$fail($ok);
                }
                if($wpdb->query('COMMIT')===false)$fail('save');
                if($fresh->status==='APPROVED'||$fresh->status==='REJECTED'){
                    $this->overtime_finalized($req,$emp,$fresh->status==='APPROVED');
                    $this->overtime_redirect($fresh->status==='APPROVED'?['overtime_done'=>1]:['overtime_rejected'=>1]);
                }
                $next=$this->approval_current_step((int)$fresh->id);
                if($next&&$next->approver_wp_user_id)$this->overtime_notify($next->approver_wp_user_id,__('Overtime Approval Required','workforce-one'),
                    /* translators: 1: employee name, 2: day, 3: start time, 4: end time, 5: approval level number */
                    sprintf(__('%1$s overtime request for %2$s (%3$s–%4$s) is awaiting your Level %5$d approval.','workforce-one'),$emp->name,$req->overtime_date,$req->start_time,$req->end_time,(int)$next->step_order),$id);
                $this->overtime_redirect(['overtime_done'=>1]);
            }

            if($this->approval_level_moved_for('overtime','overtime_request',$id,$posted))$this->overtime_redirect(['overtime_error'=>'moved']);
            if(!$this->can('ews_manage_time'))$this->overtime_redirect(['overtime_error'=>'access']);
            if(!$this->approval_self_gate((int)($emp->wp_user_id??0),$this->approval_self_rule('overtime')==='allow','overtime #'.(int)$id))$this->overtime_redirect(['overtime_error'=>'self']);
            $approved=$decision==='approve';
            $ok=$this->overtime_set_status($id,$approved?'Approved':'Rejected');
            if($ok!==true)$this->overtime_redirect(['overtime_error'=>$ok]);
            $this->overtime_finalized($req,$emp,$approved);
            $this->overtime_redirect($approved?['overtime_done'=>1]:['overtime_rejected'=>1]);
        }

    /* ------------------------------------------------------------------ early leave */

    private function early_leave_month_usage($employee_id,$month){
            global $wpdb;$this->ensure_leave_schema();
            return (int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(leave_minutes),0) FROM {$wpdb->prefix}ews_early_leave_requests WHERE employee_id=%d AND status IN ('Pending','Approved') AND DATE_FORMAT(work_date,'%%Y-%%m')=%s",$employee_id,$month));
        }

    /** Approval re-checks the schedule: with "Office only" the day must still be Office. */
    private function early_leave_can_approve($r){
            $sch=$this->schedule_for_employee_date((int)$r->employee_id,$r->work_date);
            return EarlyLeaveRules::scheduleAllows((bool)(int)$this->option('ews_early_leave_office_only'),$sch?$sch->status:null);
        }

    /** Pending -> Approved/Rejected. @return int|false rows changed */
    private function early_leave_set_status($id,$status){
            global $wpdb;
            return $wpdb->update($wpdb->prefix.'ews_early_leave_requests',['status'=>$status,'reviewed_by'=>get_current_user_id(),'reviewed_at'=>current_time('mysql')],['id'=>(int)$id,'status'=>'Pending'],['%s','%d','%s'],['%d','%s']);
        }

    /** In-app notification to the employee (+ push unless $push is false, as on the admin Requests page). */
    private function early_leave_notify_employee($r,$decision,$push=true){
            global $wpdb;
            $emp=$this->people_employee((int)$r->employee_id);
            if(!$emp||!$emp->wp_user_id)return;
            $title=$decision==='approve'?__('Early Leave Approved','workforce-one'):__('Early Leave Rejected','workforce-one');
            $msg=$decision==='approve'
                /* translators: %s: day */
                ?sprintf(__('Your Early Leave request for %s has been approved.','workforce-one'),$r->work_date)
                /* translators: %s: day */
                :sprintf(__('Your Early Leave request for %s has been rejected.','workforce-one'),$r->work_date);
            $this->notify((int)$emp->wp_user_id,'early_leave',$title,$msg,['entity_id'=>(int)$r->id,'push'=>$push]);
        }

    public function early_leave_create(){
            if(!is_user_logged_in())wp_die('You must be logged in.');
            check_admin_referer('ews_early_leave_create');
            $emp=$this->current_employee();if(!$emp)$this->leave_redirect(['leave_error'=>'employee']);
            global $wpdb;$this->ensure_leave_schema();
            $date=sanitize_text_field(wp_unslash($_POST['work_date']??''));
            $minutes=max(1,absint($_POST['leave_minutes']??0));
            $reason=trim(sanitize_textarea_field(wp_unslash($_POST['reason']??'')));
            $scheduled=$this->schedule_for_employee_date((int)$emp->id,$date);
            $facts=[
                'date'=>$date,'today'=>current_time('Y-m-d'),'working_day'=>$this->is_working_day($date),
                'office_only'=>(bool)(int)$this->option('ews_early_leave_office_only'),'schedule_status'=>$scheduled?$scheduled->status:null,
                'minutes'=>$minutes,'max_minutes'=>(int)$this->option('ews_early_leave_max_minutes'),'monthly_minutes'=>(int)$this->option('ews_early_leave_monthly_minutes'),
            ];
            $error=EarlyLeaveRules::check($facts);
            if(!$error){
                $facts['used_this_month']=$this->early_leave_month_usage($emp->id,substr($date,0,7));
                $error=EarlyLeaveRules::check($facts);
            }
            if($error)$this->leave_redirect(['early_error'=>$error]);
            $ok=$wpdb->insert($wpdb->prefix.'ews_early_leave_requests',['employee_id'=>$emp->id,'work_date'=>$date,'leave_minutes'=>$minutes,'reason'=>$reason,'status'=>'Pending','requested_by'=>get_current_user_id(),'requested_at'=>current_time('mysql')],['%d','%s','%d','%s','%s','%d','%s']);   // the site's time, as overtime (not the database server's clock)
            if($ok===false)$this->leave_redirect(['early_error'=>'save']);
            $id=$wpdb->insert_id;
            /* translators: 1: employee name, 2: hours, 3: minutes, 4: day */
            $msg=sprintf(__('%1$s requested Early Leave of %2$dh %3$dm on %4$s.','workforce-one'),$emp->name,(int)floor($minutes/60),$minutes%60,$date);
            foreach(get_users(['capability'=>'ews_manage_time','fields'=>['ID']]) as $m){
                if((int)$m->ID===(int)get_current_user_id())continue;
                $this->notify((int)$m->ID,'early_leave',__('Early Leave Request','workforce-one'),$msg,['entity_id'=>$id]);
            }
            $this->leave_redirect(['leave_sent'=>1]);
        }

    public function early_leave_respond(){
            if(!$this->can('ews_manage_time'))wp_die('Access denied');
            check_admin_referer('ews_early_leave_respond');
            global $wpdb;$this->ensure_leave_schema();
            $id=absint($_POST['request_id']??0);$decision=sanitize_key($_POST['decision']??'');
            if(!in_array($decision,['approve','reject'],true))wp_die('Invalid decision.');
            $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ews_early_leave_requests WHERE id=%d AND status='Pending'",$id));
            // Not waiting any more (withdrawn or decided since the page was opened): say so. Then validate the schedule before
            // changing state, so a conflict never leaves it Approved. The schedule itself stays Office: Early Leave is an
            // attendance exception, not a schedule type.
            if(!$r || ($decision==='approve'&&!$this->early_leave_can_approve($r)))$this->leave_redirect(['early_error'=>$r?'approval_conflict':'decided']);
            $requester=$this->people_employee((int)$r->employee_id,true);
            if(!$this->approval_self_gate((int)($requester->wp_user_id??0),(bool)(int)$this->option('ews_early_leave_self'),'early_leave #'.(int)$id))wp_die(esc_html__('You cannot decide your own request. Another approver must.','workforce-one'),'',['response'=>403]);
            $wpdb->query('START TRANSACTION');
            $updated=$this->early_leave_set_status($id,$decision==='approve'?'Approved':'Rejected');
            if($updated!==1){$wpdb->query('ROLLBACK');$this->leave_redirect(['early_error'=>$updated===false?'save':'decided']);}
            if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');$this->leave_redirect(['early_error'=>'save']);}
            $this->early_leave_notify_employee($r,$decision);
            $this->leave_redirect(['leave_done'=>1]);
        }

    /* ------------------------------------------------------------------ wp-admin Requests Hub */

    /** Administrator decision on an overtime request. Returns a Hub outcome. */
    private function overtime_admin_decide($id,$decision){
            global $wpdb;
            $req=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ews_overtime_requests WHERE id=%d AND status='Pending' LIMIT 1",$id));
            if(!$req)return Hub::ERROR;
            $ar=$this->approval_find_request('overtime','overtime_request',$id);
            if($ar && Hub::isOpenApproval((string)$ar->status)){
                // The decision and, when it is the last one, the request's status in one transaction (3.31.102).
                if($wpdb->query('START TRANSACTION')===false)return Hub::ERROR;
                $acted=$this->approval_act((int)$ar->id,$decision,'',false,true,$this->approval_posted_step());
                if(is_wp_error($acted)){$wpdb->query('ROLLBACK');return Hub::fromEngineError($acted->get_error_code());}
                $fresh=$this->approval_find_request('overtime','overtime_request',$id);
                if(!$fresh){$wpdb->query('ROLLBACK');return Hub::ERROR;}
                $outcome=Hub::workflowOutcome((string)$fresh->status);
                if($outcome!==Hub::ADVANCED && $this->overtime_set_status($id,$outcome===Hub::APPROVED?'Approved':'Rejected')!==true){$wpdb->query('ROLLBACK');return Hub::ERROR;}
                if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return Hub::ERROR;}
                if($outcome!==Hub::ADVANCED)return $outcome;
                $next=$this->approval_current_step((int)$fresh->id);
                if($next&&$next->approver_wp_user_id){
                    $emp=$this->people_employee((int)$req->employee_id);
                    $this->notify((int)$next->approver_wp_user_id,'overtime',__('Overtime Approval Required','workforce-one'),
                        /* translators: %s: employee name */
                        sprintf(__('%s overtime request is waiting for your approval.','workforce-one'),$emp?$emp->name:__('An employee','workforce-one')),['entity_id'=>$id]);
                }
                return Hub::ADVANCED;
            }
            if($this->approval_level_moved_for('overtime','overtime_request',$id,$this->approval_posted_step()))return Hub::MOVED;   // the page showed another level (3.31.122)
            $requester=$this->people_employee((int)$req->employee_id,true);
            $this->approval_self_gate((int)($requester->wp_user_id??0),true,'overtime #'.(int)$id);   // administrators may; the Audit Log marks it
            return $this->overtime_set_status($id,$decision==='approve'?'Approved':'Rejected')===true?Hub::outcome($decision):Hub::ERROR;
        }

    /** Administrator decision on an early leave request. Returns a Hub outcome. */
    private function early_leave_admin_decide($id,$decision){
            global $wpdb;
            $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ews_early_leave_requests WHERE id=%d AND status='Pending' LIMIT 1",$id));
            if(!$r)return Hub::ERROR;
            if($decision==='approve'&&!$this->early_leave_can_approve($r))return Hub::ERROR;
            $requester=$this->people_employee((int)$r->employee_id,true);
            $this->approval_self_gate((int)($requester->wp_user_id??0),true,'early_leave #'.(int)$id);
            if($this->early_leave_set_status($id,$decision==='approve'?'Approved':'Rejected')!==1)return Hub::ERROR;
            $this->early_leave_notify_employee($r,$decision,false);
            return Hub::outcome($decision);
        }

    /* ------------------------------------------------------------------ My approvals / My requests (3.31.103) */

    /** An overtime request waiting for a decision, for the My approvals inbox. @return array<string,mixed>|null */
    private function overtime_approval_card($id,$row=null,$light=false){
            global $wpdb;
            $r=$row&&(int)$row->id===(int)$id&&$row->status==='Pending'?$row:$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ews_overtime_requests WHERE id=%d AND status='Pending' LIMIT 1",(int)$id));
            if(!$r)return null;
            if($light)return ['employee_id'=>(int)$r->employee_id,'tone'=>'overtime','since'=>(string)$r->requested_at];   // (3.31.148)
            // Kept left to right inside Arabic text (18:00–21:00, not 21:00–18:00).
            $span="\u{2066}".substr((string)$r->start_time,0,5).'–'.substr((string)$r->end_time,0,5)."\u{2069}";
            $facts=[[__('Day','workforce-one'),date_i18n('D j M',strtotime((string)$r->overtime_date))],[__('Time','workforce-one'),$span],[__('Length','workforce-one'),$this->duration_label((int)$r->requested_minutes)]];
            if(trim((string)$r->reason)!=='')$facts[]=[__('Reason','workforce-one'),(string)$r->reason];
            return ['employee_id'=>(int)$r->employee_id,'tone'=>'overtime','kind'=>__('Overtime','workforce-one'),
                'what'=>date_i18n('j M',strtotime((string)$r->overtime_date)).' · '.$span.' · '.$this->duration_label((int)$r->requested_minutes),'facts'=>$facts,'since'=>(string)$r->requested_at,
                'action'=>'ews_overtime_request_respond','nonce'=>'ews_overtime_respond','fields'=>['request_id'=>(int)$id]]
                +($this->approvals_face?['face'=>['big'=>$this->duration_label((int)$r->requested_minutes),'line'=>date_i18n('D j M',strtotime((string)$r->overtime_date)).' · '.$span,'quote'=>trim((string)$r->reason)]]:[]);   // 3.31.203
        }

    /**
     * Overtime waiting outside an approval workflow (its workflow "Not set yet" or active NONE), for My approvals (QA 6,
     * docs/tasks/legacy-approval-cards.md): the people who decide it today (Manage Sign In / Out) see it as a card that posts
     * to the same handler. Requests with an open engine level are dropped by the caller. @return list<array<string,mixed>>
     */
    private function overtime_legacy_approvals(){
            if(!$this->can('ews_manage_time') || !$this->overtime_enabled() || \WorkforceOne\Approvals\Workflows::isLevels($this->overtime_workflow_mode()))return [];
            global $wpdb;$this->ensure_overtime_schema();
            $allow=$this->approval_self_rule('overtime')==='allow';
            $out=[];
            foreach((array)$wpdb->get_results("SELECT * FROM {$wpdb->prefix}ews_overtime_requests WHERE status='Pending' ORDER BY requested_at ASC,id ASC LIMIT 200") as $r){
                $card=$this->overtime_approval_card((int)$r->id,$r);
                if($card)$out[]=['key'=>['overtime','overtime_request',(int)$r->id],'card'=>$card,'employee_id'=>(int)$r->employee_id,'tone'=>'overtime','since'=>(string)$r->requested_at,'wait'=>true,'allow'=>$allow,'active'=>true,
                    'who'=>__('Anyone who can manage Sign In / Out','workforce-one'),'why'=>__('The overtime approval workflow is not set yet, so it is decided as before','workforce-one')];
            }
            return $out;
        }

    /** Early leave waiting (it is never in an approval workflow), for My approvals (QA 6): Manage Sign In / Out decides it. @return list<array<string,mixed>> */
    private function early_leave_legacy_approvals(){
            if(!$this->can('ews_manage_time'))return [];
            global $wpdb;$this->ensure_leave_schema();
            $allow=(bool)(int)$this->option('ews_early_leave_self');
            $out=[];
            foreach((array)$wpdb->get_results("SELECT * FROM {$wpdb->prefix}ews_early_leave_requests WHERE status='Pending' ORDER BY requested_at ASC,id ASC LIMIT 200") as $r){
                $facts=[[__('Day','workforce-one'),date_i18n('D j M',strtotime((string)$r->work_date))],[__('Length','workforce-one'),$this->duration_label((int)$r->leave_minutes)]];
                if(trim((string)$r->reason)!=='')$facts[]=[__('Reason','workforce-one'),(string)$r->reason];
                $card=['employee_id'=>(int)$r->employee_id,'tone'=>'leave','kind'=>__('Early leave','workforce-one'),
                    'what'=>date_i18n('j M',strtotime((string)$r->work_date)).' · '.$this->duration_label((int)$r->leave_minutes),'facts'=>$facts,'since'=>(string)$r->requested_at,
                    'action'=>'ews_early_leave_respond','nonce'=>'ews_early_leave_respond','fields'=>['request_id'=>(int)$r->id]]
                    +($this->approvals_face?['face'=>['icon'=>'logout','big'=>$this->duration_label((int)$r->leave_minutes),'line'=>date_i18n('D j M',strtotime((string)$r->work_date)),'quote'=>trim((string)$r->reason)]]:[]);   // 3.31.203
                $out[]=['key'=>['early_leave','early_leave',(int)$r->id],'card'=>$card,'employee_id'=>(int)$r->employee_id,'tone'=>'leave','since'=>(string)$r->requested_at,'wait'=>true,'allow'=>$allow,'active'=>false,
                    'who'=>__('Anyone who can manage Sign In / Out','workforce-one'),'why'=>__('Early leave has no approval workflow, so it is decided as before','workforce-one')];
            }
            return $out;
        }

    /** The days an employee has approved overtime between two dates (3.31.115, attendance corrections). @return array<string,true> date => true */
    private function overtime_approved_dates($employee_id,$from,$to){
            if(!$this->overtime_enabled())return [];   // as the reports: with Overtime off, approved rows do not count
            global $wpdb;$this->ensure_overtime_schema();
            $out=[];
            foreach((array)$wpdb->get_col($wpdb->prepare("SELECT overtime_date FROM {$wpdb->prefix}ews_overtime_requests WHERE employee_id=%d AND status='Approved' AND overtime_date BETWEEN %s AND %s",(int)$employee_id,$from,$to)) as $d)$out[(string)$d]=true;
            return $out;
        }

    /** An employee's overtime requests for My requests, newest first. @return list<array<string,mixed>> */
    private function overtime_my_requests($employee_id,$limit=20){
            if(!$this->overtime_enabled())return [];
            global $wpdb;$this->ensure_overtime_schema();
            $out=[];
            foreach((array)$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ews_overtime_requests WHERE employee_id=%d ORDER BY requested_at DESC,id DESC LIMIT %d",(int)$employee_id,(int)$limit)) as $r){
                $out[]=['key'=>'overtime-'.(int)$r->id,'tone'=>'overtime','title'=>__('Overtime','workforce-one').' · '.date_i18n('j M',strtotime((string)$r->overtime_date)).' · '.$this->duration_label((int)$r->requested_minutes),
                    'sub'=>"\u{2066}".substr((string)$r->start_time,0,5).'–'.substr((string)$r->end_time,0,5)."\u{2069}",'state'=>['Pending'=>'waiting','Approved'=>'approved','Rejected'=>'rejected','Cancelled'=>'withdrawn'][$r->status]??'cancelled','when'=>(string)$r->requested_at,
                    'approval'=>['overtime','overtime_request',(int)$r->id],'withdraw'=>$r->status==='Pending'?'overtime':'','id'=>(int)$r->id]
                    +($this->requests_waiting?['name'=>__('Overtime','workforce-one'),'line'=>date_i18n('D j M',strtotime((string)$r->overtime_date)).' · '.$this->duration_label((int)$r->requested_minutes)." · \u{2066}".substr((string)$r->start_time,0,5)."\u{2060}–\u{2060}".substr((string)$r->end_time,0,5)."\u{2069}",
                        'since'=>(string)$r->requested_at,'done_at'=>(string)($r->reviewed_at??'')]:[]);
            }
            return $out;
        }

    /**
     * The employee's early leave requests for My requests (owner decision 2026-11-06, QA report on 3.31.138): the same
     * item as overtime's; early leave has no approval engine, so it has no "who decides it" path. Withdrawable while it waits.
     * @return list<array<string,mixed>>
     */
    private function early_leave_my_requests($employee_id,$limit=20){
            global $wpdb;$this->ensure_leave_schema();
            $out=[];
            foreach((array)$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ews_early_leave_requests WHERE employee_id=%d ORDER BY requested_at DESC,id DESC LIMIT %d",(int)$employee_id,(int)$limit)) as $r){
                $out[]=['key'=>'early-'.(int)$r->id,'tone'=>'early','title'=>__('Early leave','workforce-one').' · '.date_i18n('j M',strtotime((string)$r->work_date)).' · '.$this->duration_label((int)$r->leave_minutes),
                    'sub'=>'','state'=>['Pending'=>'waiting','Approved'=>'approved','Rejected'=>'rejected','Cancelled'=>'withdrawn'][$r->status]??'cancelled','when'=>(string)$r->requested_at,
                    'approval'=>['early_leave','early_leave',(int)$r->id],'withdraw'=>$r->status==='Pending'?'early':'','id'=>(int)$r->id]
                    +($this->requests_waiting?['name'=>__('Early leave','workforce-one'),'line'=>date_i18n('D j M',strtotime((string)$r->work_date)).' · '.$this->duration_label((int)$r->leave_minutes),'since'=>(string)$r->requested_at,'done_at'=>(string)($r->reviewed_at??'')]:[]);
            }
            return $out;
        }

    /** The employee withdraws an early leave request still waiting (My requests): it no longer counts against the month. @return true|string */
    private function early_leave_withdraw($id,$employee_id){
            global $wpdb;$this->ensure_leave_schema();
            $ok=$wpdb->update($wpdb->prefix.'ews_early_leave_requests',['status'=>'Cancelled','reviewed_by'=>get_current_user_id(),'reviewed_at'=>current_time('mysql')],['id'=>(int)$id,'employee_id'=>(int)$employee_id,'status'=>'Pending'],['%s','%d','%s'],['%d','%d','%s']);
            if($ok===false)return 'save';
            if($ok!==1)return 'done';
            $this->audit('early_leave_withdrawn','early_leave',(int)$id,'Withdrawn by the employee');
            return true;
        }

    /** The employee withdraws an overtime request still waiting (My requests). @return true|string */
    private function overtime_withdraw($id,$employee_id){
            global $wpdb;
            if($wpdb->query('START TRANSACTION')===false)return 'save';
            $ok=$wpdb->update($wpdb->prefix.'ews_overtime_requests',['status'=>'Cancelled','reviewed_by'=>get_current_user_id(),'reviewed_at'=>current_time('mysql')],['id'=>(int)$id,'employee_id'=>(int)$employee_id,'status'=>'Pending'],['%s','%d','%s'],['%d','%d','%s']);
            if($ok!==1){$wpdb->query('ROLLBACK');return 'done';}
            if(!$this->approval_close('overtime','overtime_request',(int)$id)){$wpdb->query('ROLLBACK');return 'save';}
            if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return 'save';}
            $this->audit('overtime_withdrawn','overtime_request',(int)$id,'Withdrawn by the employee');
            return true;
        }
}
