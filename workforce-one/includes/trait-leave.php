<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Leave\Balance;
use WorkforceOne\Leave\LimitService;
use WorkforceOne\Platform\WholeSave;
use WorkforceOne\Leave\TypeRules;
use WorkforceOne\Leave\CancellationRules;
use WorkforceOne\Leave\RequestRules;
use WorkforceOne\Leave\ReturnRules;
use WorkforceOne\Leave\WorkingDays;
use WorkforceOne\Requests\Hub;

/**
 * Leave requests: submit, approve/reject, cancellation.
 *
 * Two modes share the same operations:
 * - normal: any user with ews_manage_settings decides;
 * - approval workflow ('vacation' workflow active, LEVEL_1 … LEVEL_4): the approval engine
 *   decides who may act and when the request is final.
 * Validation rules live in src/Leave (pure, unit tested); this trait does the WordPress side.
 * Behaviour is pinned by tests/e2e_leave.py.
 */
trait EWS_Leave_Trait {

    /* ------------------------------------------------------------------ helpers */

    private function leave_year(){ return (int)current_time('Y'); }

    private function leave_available($employee_id,$type_id){
            global $wpdb; $this->ensure_leave_schema();
            $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ews_leave_balances WHERE employee_id=%d AND leave_type_id=%d AND leave_year=%d LIMIT 1",$employee_id,$type_id,$this->leave_year()));
            return $r?Balance::available((float)$r->entitlement,(float)$r->used,(float)$r->pending):0;
        }

    /** What is left of each balance this year, read only: no row is made (3.31.224). @return list<array{name:string,left:float}> */
    private function leave_balances_left($employee_id){
        $out=[];
        foreach($this->services()->leaveReturnStore()->balancesOf((int)$employee_id,$this->leave_year()) as $b)
            $out[]=['name'=>(string)$b->name,'left'=>Balance::available((float)$b->entitlement,(float)$b->used,(float)$b->pending)];
        return $out;
    }

    /**
     * The balance row for this year, created on first use: the year's own days (the previous year's,
     * without what had been carried into it, or the type's annual entitlement), plus what the type
     * carries over from what was left last year (3.31.99; by default nothing, as before).
     */
    private function ensure_leave_balance($employee_id,$type_id,$year=null,$entitlement=null){
            global $wpdb; $this->ensure_leave_schema(); $year=$year?:$this->leave_year();
            $bt=$wpdb->prefix.'ews_leave_balances'; $tt=$wpdb->prefix.'ews_leave_types';
            $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE employee_id=%d AND leave_type_id=%d AND leave_year=%d LIMIT 1",$bt,$employee_id,$type_id,$year));
            if($r)return $r;
            $carried=0.0;
            if($entitlement===null){
                $type=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d",$tt,(int)$type_id));
                $entitlement=(float)($type->annual_entitlement??0);
                $prev=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE employee_id=%d AND leave_type_id=%d AND leave_year<%d ORDER BY leave_year DESC LIMIT 1",$bt,$employee_id,$type_id,$year));
                if($prev){
                    $entitlement=max(0.0,(float)$prev->entitlement-(float)($prev->carried??0));
                    // Only what was left of the year just before is carried.
                    if((int)$prev->leave_year===(int)$year-1)$carried=TypeRules::carried(TypeRules::config($type),(float)$prev->entitlement,(float)$prev->used,(float)$prev->pending);
                }
            }
            $wpdb->insert($bt,['employee_id'=>$employee_id,'leave_type_id'=>$type_id,'leave_year'=>$year,'entitlement'=>$entitlement+$carried,'used'=>0,'pending'=>0,'carried'=>$carried],['%d','%d','%d','%f','%f','%f','%f']);
            return $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d",$bt,(int)$wpdb->insert_id));
        }

    private function leave_overlap($employee_id,$start,$end,$except_id=0){
            global $wpdb;
            return (bool)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ews_leave_requests WHERE employee_id=%d AND status IN ('Pending','Approved') AND start_date<=%s AND end_date>=%s AND id<>%d LIMIT 1",$employee_id,$end,$start,(int)$except_id));
        }

    /** Whether an employee is on leave (asked or approved) on any day from $from to $to (substitutes, 3.31.107). */
    private function leave_away_between($employee_id,$from,$to){
            return $this->leave_overlap((int)$employee_id,(string)$from,(string)$to);
        }

    /** Who of these is on approved leave on a day => its last day (announcements' reminders, 3.31.205). @param list<int> $employee_ids @return array<int,string> */
    private function leave_approved_until(array $employee_ids,$day){
            return $employee_ids?$this->services()->leaveDays()->approvedUntil($employee_ids,(string)$day):[];
        }

    /**
     * The type of each day of approved leave of these employees between $from and $to (3.31.152, the Attendance page's
     * Leave type): employee id => Y-m-d => the type's name ('' when the type is gone). One read; [] when it fails.
     * @param int[] $employee_ids @return array<int,array<string,string>>
     */
    private function leave_types_by_day(array $employee_ids,$from,$to){
            return $this->services()->leaveDays()->typesByDay($employee_ids,(string)$from,(string)$to);
        }

    /**
     * The days held by an approved leave (Leave return, 3.31.161, owner: a manager's schedule change never returns leave): employee
     * id => Y-m-d => leave id. One read; [] with Leave return off (no query).
     * @param int[] $employee_ids @return array<int,array<string,int>>
     */
    private function leave_held_days(array $employee_ids,$from,$to){
            if(!$this->leave_return_on()||!$employee_ids)return [];
            return $this->services()->leaveDays()->heldDays($employee_ids,(string)$from,(string)$to);
        }

    /** One Audit Log row for the schedule changes refused on approved leave days (up to 20 "employee date" pairs). */
    private function leave_held_audit($source,array $pairs){
            if(!$pairs)return;
            $this->audit('schedule_leave_refused','schedule',0,$source.': '.count($pairs).' refused | '.implode(', ',array_slice($pairs,0,20)));
        }

    /**
     * The pending leave requests of these employees, newest first (the Smart Nudges cron, 3.31.148): one read for all of them, in the order the
     * one-person reminder reads them (requested_at DESC). @param int[] $employee_ids @return object[] id, employee_id, start_date, end_date, requested_days
     */
    private function leave_pending_newest_first(array $employee_ids){
            global $wpdb;$out=[];
            foreach(array_chunk(array_values(array_unique(array_filter(array_map('intval',$employee_ids)))),500) as $chunk){
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are the plugin's own, built from $wpdb->prefix; one placeholder per IN value; the values go to prepare()
                foreach((array)$wpdb->get_results($wpdb->prepare("SELECT id,employee_id,start_date,end_date,requested_days FROM {$this->leaves} WHERE employee_id IN (".implode(',',array_fill(0,count($chunk),'%d')).") AND status='Pending' ORDER BY requested_at DESC",$chunk)) as $r)$out[]=$r;
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            }
            return $out;
        }

    /** A leave request's status ('' when there is none), for substitutes linked to a leave (3.31.107). */
    private function leave_status_of($leave_id){
            global $wpdb;
            return (string)$wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}ews_leave_requests WHERE id=%d",(int)$leave_id));
        }

    /** Working days of a leave; with "Company holidays are not leave days" on (3.31.162), the company holidays are not counted. */
    private function vacation_working_days_count($start,$end){
            return WorkingDays::count((string)$start,(string)$end,$this->working_days(),$this->leave_holiday_dates($start,$end));
        }

    private function leave_redirect($args=[]){
            $url=wp_get_referer(); if(!$url||strpos($url,'admin-post.php')!==false)$url=$this->app_home_url();
            if($this->my_requests_leave_on())$url=remove_query_arg(['leave_cancel_error','req_done','req_error'],$url);   // 3.31.158: an old message is not shown again
            $url=remove_query_arg(['leave_sent','leave_error','leave_done','leave_cancel_sent','early_error','break_success','break_error','overtime_sent','overtime_error','time_success','time_error','ews_note_sig','saved','imported','grid_saved','time_reset','time_saved'],$url);
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the handler checked its own nonce
            $decision=in_array(sanitize_key($_POST['action']??''),['ews_vacation_request_respond','ews_leave_cancel_respond','ews_early_leave_respond'],true);
            $url=add_query_arg('ews_view',$this->approvals_return_view($this->leave_page_view($decision)),$url); if($args)$url=add_query_arg($args,$url); wp_safe_redirect($url); exit;
        }

    /**
     * A leave or cancellation asked while leave approvals were off has no approval levels; after they are turned on it stays with
     * the administrators, decided as before (3.31.158, with Leave in My requests on; until then it could not be decided).
     */
    private function leave_without_levels($type,$id){
            // Leave return (3.31.161): a leave changed more than once has its levels per round, not per leave.
            if($type==='leave_cancellation' && $this->leave_return_on()){
                $c=$this->leave_change_current((int)$id);
                if($c && (string)$c->source==='employee')return $this->my_requests_leave_on() && !(int)$c->approval_request_id;
            }
            return $this->my_requests_leave_on() && !$this->approval_find_request('vacation',(string)$type,(int)$id);
        }

    private function leave_approval_active(){
            $w=$this->approval_workflow('vacation');
            if(!$w || (int)$w->active!==1)return false;
            return \WorkforceOne\Approvals\Workflows::isLevels((string)$w->approval_mode);
        }

    /** Leave request joined with its type (deduct_balance, type_name). */
    private function leave_request_row($id,$extra_where=''){
            global $wpdb;
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are the plugin's own, built from $wpdb->prefix; the SQL is fixed text and prepare() fragments built in this function
            return $wpdb->get_row($wpdb->prepare("SELECT r.*,lt.name type_name,lt.deduct_balance FROM {$wpdb->prefix}ews_leave_requests r JOIN {$wpdb->prefix}ews_leave_types lt ON lt.id=r.leave_type_id WHERE r.id=%d {$extra_where} LIMIT 1",$id));
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }

    /**
     * The balance row a request was charged to. Requests created before 3.31.1 have no balance_id;
     * they were charged to the year they were submitted in, so settle them there.
     */
    private function leave_request_balance($r){
            global $wpdb;
            if(!empty($r->balance_id)){
                $bal=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ews_leave_balances WHERE id=%d",(int)$r->balance_id));
                if($bal)return $bal;
                if($wpdb->last_error!=='')return null;   // it could not be read: not the balance of another year (3.31.227)
            }
            $year=!empty($r->requested_at)?(int)substr((string)$r->requested_at,0,4):$this->leave_year();
            return $this->ensure_leave_balance((int)$r->employee_id,(int)$r->leave_type_id,$year?:$this->leave_year());
        }

    private function leave_active_employee($employee_id){
            global $wpdb;
            return $this->people_employee((int)$employee_id,true);
        }

    /** In-app + push notification. */
    private function leave_notify($user_id,$title,$message,$type,$entity_id){
            $this->notify((int)$user_id,$type,$title,$message,['entity_id'=>$entity_id]);
        }

    /**
     * Run $fn inside a transaction; any non-true result rolls back and redirects with that leave_error code.
     * @param array<string,string>|null $codes From My requests (3.31.158): leave_cancel_error with these codes (others: save) instead of leave_error.
     * @param callable|null $kept @param object|null $on WholeSave::run() @param list<array<string,mixed>> $staged the files saved with it
     */
    private function leave_transaction(callable $fn,$codes=null,?callable $kept=null,?object $on=null,array $staged=[]){
            $result=$this->leave_transaction_result($fn,$kept,$on);
            if($result===true)return;
            if($staged && $this->services()->wholeSave()->uncertain())$this->leave_files_keep($staged);   // it may be there after all, and it would need them
            $this->leave_limit_lost_audit();   // only after a leave was taken back because the connection changed (3.31.226)
            $this->leave_redirect($codes===null?['leave_error'=>$result]:['leave_cancel_error'=>$codes[$result]??'save']);
        }

    /**
     * leave_transaction() that returns instead of redirecting (3.31.177, the decision cores): true, or the error code (save when the
     * transaction itself failed). The same statements in the same order. All of it is kept or nothing, also when the connection is lost
     * (3.31.227, WholeSave). @return true|string
     */
    private function leave_transaction_result(callable $fn,?callable $kept=null,?object $on=null){
            $result=$this->services()->wholeSave()->run($fn,$kept,$on);
            return $result===true || is_string($result)?$result:'save';
        }

    /** For WholeSave::run() when nobody knows whether a new leave was committed: it waits for the row, and one row proves all of them. */
    private function leave_is_kept($id){
            return (int)$id>0 && (bool)$this->leave_lock_row((int)$id);
        }

    /* ------------------------------------------------------------------ state changes (caller owns the transaction) */

    /**
     * Insert a Pending request and reserve the days (caller owns the transaction and holds the
     * employee's leave lock). Checked again here, after the insert (3.31.91): no other pending or
     * approved leave of this employee overlaps it, and the reservation never takes the balance below
     * zero (a conditional update, so two requests sent together cannot both use the last days).
     * The most people away and closed days (3.31.226): the rules are locked first and the days checked after the insert, with this leave in; $confirmed:
     * null for the employee's own request, else what HR already said yes to (LimitService::checkInserted()). Nothing of it while off.
     * @param string|null $confirmed
     * @return int|string request id, or an error code: save | overlap | balance | limit_full_Ymd | limit_closed_Ymd | limit_ask
     */
    private function leave_insert_request($emp,$type,$start,$end,$days,$reason,$bal,$confirmed=null){
            global $wpdb;
            $limits=null;
            if($this->leave_limits_on()){
                $limits=$this->leave_limit_lock();
                if($limits===null)return 'save';
            }
            $row=['employee_id'=>$emp->id,'leave_type_id'=>(int)$type->id,'start_date'=>$start,'end_date'=>$end,'requested_days'=>$days,'reason'=>$reason,'status'=>'Pending','requested_by'=>get_current_user_id(),'balance_id'=>$bal?(int)$bal->id:null];
            $fmt=['%d','%d','%s','%s','%f','%s','%s','%d','%d'];
            // Counted without the company holidays (3.31.162): the leave keeps the holidays it skipped, so its approval skips exactly those
            // (its leave days always match what it charges). Read once here: a count made before the switch changed keeps no holiday.
            $skip=$this->leave_holidays_skipped($start,$end,(float)$days);
            if($skip===null)return 'save';
            if($skip){$row['holidays_skipped']=implode(',',$skip);$fmt[]='%s';}
            $ok=$wpdb->insert($wpdb->prefix.'ews_leave_requests',$row,$fmt);
            if($ok===false)return 'save';
            $id=(int)$wpdb->insert_id;
            $this->services()->wholeSave()->about('leave_request',(int)$id);
            $kept=$this->leave_insert_checked($id,$emp,$type,$start,$end,$days,$bal,$limits,$confirmed);
            return $limits===null?$kept:$this->leave_limit_settled($id,$emp,$kept);
        }

    /** The leave just inserted: the overlap, the most people away (3.31.226; $limits null while off), and its days reserved. @return int|string as leave_insert_request() */
    private function leave_insert_checked($id,$emp,$type,$start,$end,$days,$bal,$limits,$confirmed){
            global $wpdb;
            if($this->leave_overlap((int)$emp->id,$start,$end,$id))return 'overlap';
            if($limits && ($stop=$this->services()->leaveLimits()->checkInserted($id,LimitService::me($emp,$type),(string)$start,(string)$end,$limits,$this->leave_limit_connection,$confirmed))!=='')return $stop;
            if((int)$type->deduct_balance){
                // With the limits on, only while the leave is there: a connection lost on the way took it along.
                if($limits!==null)return $this->services()->leaveLimits()->reserve($id,(int)$emp->id,(int)$bal->id,(float)$days)?:$id;
                $q=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}ews_leave_balances SET pending=pending+%f,updated_at=%s WHERE id=%d AND entitlement-used-pending>=%f",$days,current_time('mysql'),$bal->id,(float)$days-0.0001));
                if($q===false)return 'save';
                if($q!==1)return 'balance';
            }
            return $id;
        }

    /** Approve: Pending -> Approved, pending -> used, schedule snapshot + Vacation on each working day. */
    private function leave_apply_final_approval($r,$emp,$bal,$reviewer_id,$now){
            if(!$r)return new WP_Error('leave_state','Leave request is not pending.');   // it could not be read back
            $this->substitutes_sync_at_shutdown();   // a manager's substitute follows the leave (3.31.107)
            global $wpdb;
            $t=$wpdb->prefix.'ews_leave_requests';
            if((string)$r->status==='Pending'){
                $ok=$wpdb->update($t,['status'=>'Approved','reviewed_by'=>(int)$reviewer_id,'reviewed_at'=>$now],['id'=>(int)$r->id,'status'=>'Pending'],['%s','%d','%s'],['%d','%s']);
                if($ok!==1)return new WP_Error('leave_state','Leave request was already handled.');
            }elseif((string)$r->status!=='Approved')return new WP_Error('leave_state','Leave request is not pending.');
            if((int)$r->deduct_balance){
                $q=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}ews_leave_balances SET pending=GREATEST(0,pending-%f),used=used+%f,updated_at=%s WHERE id=%d",$r->requested_days,$r->requested_days,$now,$bal->id));
                if($q===false)return new WP_Error('leave_balance','Could not update leave balance.');
            }
            $snap=$wpdb->prefix.'ews_leave_schedule_snapshots';
            // A leave counted without the company holidays (3.31.162) gets no leave day on the ones it skipped; an older one as before.
            $leave_dates=WorkingDays::dates($r->start_date,$r->end_date,$this->working_days(),!empty($r->holidays_skipped)?explode(',',(string)$r->holidays_skipped):[]);
            $changes=[];
            foreach($leave_dates as $date){
                $existing=$this->schedule_for_employee_date((int)$emp->id,$date);
                $changes[$date]=[$existing?(string)$existing->status:'','Vacation'];
                if($existing){
                    $q=$wpdb->insert($snap,['leave_request_id'=>$r->id,'employee_id'=>$emp->id,'work_date'=>$date,'had_schedule'=>1,'schedule_id'=>$existing->id,'status'=>$existing->status,'note'=>$existing->note,'schedule_data'=>wp_json_encode($existing)],['%d','%d','%s','%d','%d','%s','%s','%s']);
                    if($q===false)return new WP_Error('leave_schedule','Could not snapshot schedule.');
                    $q=$wpdb->update($this->schedule,['status'=>'Vacation','note'=>'Approved leave #'.$r->id,'updated_by'=>(int)$reviewer_id,'updated_at'=>$now],['id'=>$existing->id]);
                }else{
                    $q=$wpdb->insert($snap,['leave_request_id'=>$r->id,'employee_id'=>$emp->id,'work_date'=>$date,'had_schedule'=>0],['%d','%d','%s','%d']);
                    if($q===false)return new WP_Error('leave_schedule','Could not snapshot schedule.');
                    $q=$wpdb->insert($this->schedule,['employee_id'=>$emp->id,'work_date'=>$date,'status'=>'Vacation','note'=>'Approved leave #'.$r->id,'updated_by'=>(int)$reviewer_id,'updated_at'=>$now],['%d','%s','%s','%s','%d','%s']);
                }
                if($q===false)return new WP_Error('leave_schedule','Could not apply vacation schedule.');
            }
            $this->week_lock_record_request((int)$emp->id,$leave_dates,'leave','leave #'.(int)$r->id,$changes);   // applied as usual, recorded (3.31.121); from → to (3.31.175)
            return true;
        }

    /** Reject: Pending -> Rejected and release the reserved days. */
    private function leave_reject_approval($r,$bal,$reviewer_id,$now){
            $this->substitutes_sync_at_shutdown();   // a manager's substitute follows the leave (3.31.107)
            global $wpdb;
            $ok=$wpdb->update($wpdb->prefix.'ews_leave_requests',['status'=>'Rejected','reviewed_by'=>(int)$reviewer_id,'reviewed_at'=>$now],['id'=>(int)$r->id,'status'=>'Pending'],['%s','%d','%s'],['%d','%s']);
            if($ok!==1)return new WP_Error('leave_state','Leave request was already handled.');
            if((int)$r->deduct_balance){
                $q=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}ews_leave_balances SET pending=GREATEST(0,pending-%f),updated_at=%s WHERE id=%d",$r->requested_days,$now,$bal->id));
                if($q===false)return new WP_Error('leave_balance','Could not update leave balance.');
            }
            return true;
        }

    /**
     * The first day a cancellation cancels when it is not the whole leave (3.31.158), or null for the whole leave:
     * the day the employee said they are back at work (owner: even when approved later), else, decided once the leave has
     * started, today (the days taken stay leave). A day asked is kept even if the switch was turned off meanwhile.
     */
    /** What the last cancellation applied did (3.31.158): '' (all of it), 'from:Y-m-d' or 'ended'; for the employee's message. */
    private $leave_cancel_outcome='';

    private function leave_cancel_from_day($r){
            $asked=(string)($r->cancel_from??'');
            if($asked!=='')return $asked>(string)$r->start_date?$asked:null;
            if(!$this->my_requests_leave_on())return null;
            $today=current_time('Y-m-d');
            return $today>(string)$r->start_date?$today:null;
        }

    /**
     * Cancellation approved: return used days, restore the snapshotted schedule, mark Cancelled; with Leave return on, the return
     * itself (LeaveReturnService, 3.31.164). @return true|string leave_error
     */
    private function leave_apply_cancellation($r,$emp,$bal,$now){
            return $this->leave_return_result($this->services()->leaveReturns()->applyCancellation($r,$emp,$bal?:null,(string)$now,(bool)$this->leave_return_on()));
        }

    /** The service's result, with the last cancellation's outcome and the return applied kept for the messages. @return true|string */
    private function leave_return_result(array $o){
            if($o['outcome']!==null)$this->leave_cancel_outcome=$o['outcome'];
            if($o['applied']!==null)$this->leave_return_applied=$o['applied'];
            return $o['result'];
        }



    /* ------------------------------------------------------------------ Leave return (3.31.161, docs/tasks/leave-return.md) */

    /** The leave row, locked until the transaction ends (not on SQLite, which has no row locks), with its type. */
    private function leave_lock_row($id){
            return $this->services()->leaveReturns()->lockLeave((int)$id);
        }


    /** The current (newest) change round of a leave, or null. */
    private function leave_change_current($leave_id){
            return $this->services()->leaveReturns()->currentChange((int)$leave_id);
        }

    /** @var array<int,object|null> the newest change of the leaves a list is about to show (leave_changes_prime()); never read by a decision */
    private $leave_changes_shown=[];

    /** Before a list of leaves: their newest changes in one read, not one each (3.31.215). @param array<int,int|string> $leave_ids */
    private function leave_changes_prime(array $leave_ids){
            $ids=array_map('intval',$leave_ids);
            if(!$ids || !$this->leave_return_on())return;
            $this->leave_changes_shown=$this->services()->leaveReturns()->currentChanges($ids)+array_fill_keys($ids,null);
        }

    /** The change a list shows: as leave_changes_prime() read it, else read now. */
    private function leave_change_shown($leave_id){
            return array_key_exists((int)$leave_id,$this->leave_changes_shown)?$this->leave_changes_shown[(int)$leave_id]:$this->leave_change_current((int)$leave_id);
        }

    /**
     * The round a decision form showed is still the current one (Leave return): the form posts the round's id; a form without it
     * (an older page, a round asked before 3.31.161) is not checked.
     */
    /** @param int|null|false $round the round the decider saw: null = the form showed none; false = read it from the form (3.31.177) */
    private function leave_round_matches($leave_id,$round=false){
            $c=$this->leave_change_current($leave_id);
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the handler checked its own nonce
            if($round===false)$round=isset($_POST['round'])?absint($_POST['round']):null;
            // A form that shows no round (an older page) may decide only a change asked before 3.31.161 (no round row waiting).
            if($round===null)return !$c || (string)$c->status!=='Pending';
            return (int)($c->id??0)===(int)$round;
        }

    /** The change a decision form shows (Leave return on): its round row's id; 0 when off or when there is none. */
    private function leave_round_token($leave_id){
            if(!$this->leave_return_on())return 0;
            $c=$this->leave_change_shown((int)$leave_id);
            return $c?(int)$c->id:0;
        }

    /**
     * Whether the leave's current change has an approval to show (Leave return on): a round asked or recorded without levels
     * has none, so an earlier round's path is not shown for it (review). Off, or a leave without rounds: true, as before.
     */
    private function leave_round_has_approval($leave_id){
            if(!$this->leave_return_on())return true;
            $c=$this->leave_change_shown((int)$leave_id);
            return !$c || (int)$c->approval_request_id>0;
        }




    /** Snapshot days of a leave on or after a day. */
    private function leave_days_from($leave_id,$from){
            return $this->services()->leaveReturns()->daysFrom((int)$leave_id,(string)$from);
        }

    /**
     * The day the current change asks to cancel from: the day back at work, or (asked before Leave return) as before.
     * The whole leave = its first day.
     */
    private function leave_return_asked_day($r){
            $from=$this->leave_cancel_from_day($r);
            return $from!==null?$from:(string)$r->start_date;
        }

    /**
     * One snapshot day back as it was before the leave, unless a manager changed it meanwhile (kept, and the Audit Log says so).
     * @return bool false on a database error
     */
    private function leave_return_restore_day($x,$emp,$now,$leave_id){
            return $this->services()->leaveReturns()->restoreDay($x,$emp,(string)$now,(int)$leave_id);
        }

    /** Next year's carried days follow a late return. @return float|false the days added */
    private function leave_carry_top_up($r,$bal,$back,$now){
            return $this->services()->leaveReturns()->carryTopUp($r,$bal?:null,$back,(string)$now);
        }


    /** A Leave return refusal, translated (ReturnRules codes). */
    private function leave_return_message($code){
            $m=[ReturnRules::NOT_APPROVED=>__('Only an approved leave can be changed.','workforce-one'),ReturnRules::ALREADY_PENDING=>__('A change of this leave is already waiting.','workforce-one'),
                ReturnRules::DAY=>__('Pick the day you are back at work: from the first day of the leave (or today) up to its last day.','workforce-one'),ReturnRules::NO_DAYS=>__('No leave day is left from that day on.','workforce-one'),
                ReturnRules::CLOSED_PAYROLL=>__('The payroll of those days is closed, so they stay leave.','workforce-one'),ReturnRules::REASON=>__('Write the reason.','workforce-one'),
                ReturnRules::SELF=>__('You cannot record a return on your own leave. Another HR person must.','workforce-one'),ReturnRules::ENDED=>__('No leave day is left to return.','workforce-one')];
            return $m[$code]??__('The leave could not be changed.','workforce-one');
        }

    /** What the last return did (Leave return), for the messages. @var array<string,mixed> */
    private $leave_return_applied=[];

    /** @return true|string leave_error */
    private function leave_reject_cancellation($id){
            return $this->services()->leaveReturns()->rejectCancellation((int)$id);
        }

    /** Mark an approved leave's cancellation as requested. @return int|false rows changed */
    private function leave_mark_cancellation_pending($id,$from=null){
            return $this->services()->leaveReturns()->markPending((int)$id,$from!==null?(string)$from:null);
        }

    /** Notify the approvers of the pending step(s) of an approval request. */
    private function leave_notify_pending_approvers($approval_request_id,$title,$msg,$entity_id){
            global $wpdb;
            $steps=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE approval_request_id=%d AND status='PENDING'",$this->approval_tables()['instances'],(int)$approval_request_id));
            foreach($steps as $step){
                // A level waiting for administrators has no approver: they are told by the approval engine.
                if(!(int)$step->approver_wp_user_id || (int)$step->approver_wp_user_id===(int)get_current_user_id())continue;
                $this->leave_notify($step->approver_wp_user_id,$title,$msg,'vacation',$entity_id);
            }
        }

    /* ------------------------------------------------------------------ request handlers */

    public function leave_request_create(){
            if(!is_user_logged_in())wp_die('You must be logged in.');
            // Leave attachments (3.31.174): files larger than the server takes arrive with no fields at all, the nonce included.
            if($this->leave_files_too_big())$this->leave_redirect(['leave_error'=>'files_too_big']);
            check_admin_referer('ews_vacation_request_create');
            $on=$this->services()->wholeSave()->connection();   // what is read from here on is saved on this connection, or not at all (3.31.227)
            $emp=$this->current_employee();
            if(!$emp)$this->leave_redirect(['leave_error'=>'employee']);
            global $wpdb; $this->ensure_leave_schema();
            $type_id=absint($_POST['leave_type_id']??0);
            $start=sanitize_text_field(wp_unslash($_POST['start_date']??''));
            $end=sanitize_text_field(wp_unslash($_POST['end_date']??''));
            $reason=trim(sanitize_textarea_field(wp_unslash($_POST['reason']??'')));
            $type=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ews_leave_types WHERE id=%d AND active=1",$type_id));
            $days=$this->vacation_working_days_count($start,$end);

            // Same order as before: dates, working days, overlap, then balance.
            $facts=['type_active'=>(bool)$type,'start'=>$start,'end'=>$end,'today'=>current_time('Y-m-d'),'working_days'=>$days,'overlaps'=>false,'deducts'=>false,'has_balance'=>true,'remaining'=>0.0];
            // Planned: from tomorrow; unplanned: on the day or up to the type's days after it (3.31.99).
            if($type){$tc=TypeRules::config($type);$facts['earliest']=TypeRules::earliestStart($tc,$facts['today']);$facts['unplanned']=$tc['kind']==='unplanned';}
            $error=RequestRules::check($facts);
            if(!$error){
                $facts['overlaps']=$this->leave_overlap((int)$emp->id,$start,$end);
                $error=RequestRules::check($facts);
            }
            $bal=null;
            if(!$error){
                // Charged to the balance of the year the leave falls in (not the year it is requested in).
                $bal=$this->ensure_leave_balance((int)$emp->id,$type_id,RequestRules::year($start));
                $facts['has_balance']=(bool)$bal;
                $facts['deducts']=(bool)(int)$type->deduct_balance;
                $facts['remaining']=$bal?Balance::remaining((float)$bal->entitlement,(float)$bal->used,(float)$bal->pending):0.0;
                $error=RequestRules::check($facts);
            }
            if(!$error)$error=$this->leave_limit_refusal($emp,$type,$start,$end);   // a full or closed day (3.31.226)
            // A manager's substitute while away (3.31.107), picked in the same form.
            if(!$error)$error=$this->substitute_leave_check($emp,$start,$end);
            if(!$this->services()->wholeSave()->same($on))$error='save';   // the connection was lost on the way: what was read may not be true
            if($error)$this->leave_redirect(['leave_error'=>$error]);
            // Leave attachments (3.31.174): the type's rule, then each file checked and put in the private folder. Nothing while off.
            $files=$this->leave_files_for_new($type_id);
            if($files['error']!=='')$this->leave_redirect(['leave_error'=>$files['error']]);
            $staged=$files['rows'];
            if($staged)$on=null;   // photos may take longer than the server keeps an idle connection: what was read is known to be right, the lock takes the new one
            // One request at a time per employee (3.31.91): two requests sent together could both pass the
            // overlap and balance checks. leave_insert_request() checks both again inside the transaction.
            // The rest always ends in a redirect; the lock goes with the database connection.
            $this->ews_with_lock('leave_emp_'.(int)$emp->id,function()use($emp,$type,$start,$end,$days,$reason,$bal,$staged,$on){$this->leave_request_create_locked($emp,$type,$start,$end,$days,$reason,$bal,$staged,$on);});
            $this->leave_redirect(['leave_error'=>'busy']);
        }

    /** The second half of leave_request_create(), under the employee's leave lock. Always redirects. */
    /** @param list<array<string,mixed>> $staged leave attachments (3.31.174), saved with the request in its transaction */
    private function leave_request_create_locked($emp,$type,$start,$end,$days,$reason,$bal,$staged=[],?object $on=null){
            /* translators: 1: employee name, 2: number of days, 3: leave type, 4: first day, 5: last day */
            $request_msg=sprintf(__('%1$s requested %2$s day(s) of %3$s from %4$s to %5$s. Approval is required.','workforce-one'),$emp->name,$days,$type->name,$start,$end);
            $on=$on??$this->services()->wholeSave()->connection();   // the employee's lock was taken on this one too
            $this->leave_limit_begin();   // the most people away (3.31.226): the connection, before the transactions below
            /* translators: %d: number of files */
            if($staged)$request_msg.=' '.sprintf(_n('%d file attached.','%d files attached.',count($staged),'workforce-one'),count($staged));
            if($this->leave_approval_active()){
                $id=0; $approval=0; $ar=null;
                $this->leave_transaction(function()use(&$id,&$approval,&$ar,$emp,$type,$start,$end,$days,$reason,$bal,$staged){
                    $id=$this->leave_insert_request($emp,$type,$start,$end,$days,$reason,$bal);
                    if(!is_int($id))return $id;
                    if($staged && !$this->leave_files_insert($id,(int)$emp->id,$staged))return 'save';
                    $approval=$this->approval_start('vacation','leave',$id,(int)$emp->id,['amount'=>(float)$days],false);
                    if(is_wp_error($approval))return 'approval';
                    $ar=$this->approval_find_request('vacation','leave',$id);
                    if($ar&&$ar->status==='APPROVED'){
                        // The workflow resolved immediately (e.g. no approver needed): apply now.
                        $final=$this->leave_apply_final_approval($this->leave_request_row($id),$emp,$bal,get_current_user_id(),current_time('mysql'));
                        if(is_wp_error($final))return 'save';
                    }
                    return true;
                },null,function()use(&$id){return $this->leave_is_kept($id);},$on,$staged);
                $this->leave_files_keep($staged);
                $this->audit('leave_request','leave_request',$id,$emp->name.' requested '.$days.' day(s) of '.$type->name.($staged?' · '.count($staged).' file(s)':''));
                $this->substitute_leave_saved($emp,$id,$start,$end);
                if($ar&&$ar->status==='APPROVED'){
                    if($emp->wp_user_id)$this->leave_notify($emp->wp_user_id,__('Vacation Approved','workforce-one'),
                        /* translators: 1: leave type, 2: first day, 3: last day */
                        sprintf(__('Your %1$s request from %2$s to %3$s has been approved.','workforce-one'),$type->name,$start,$end),'vacation',$id);
                }else{
                    $this->leave_notify_pending_approvers($approval,__('Vacation Request','workforce-one'),$request_msg,$id);
                }
                $this->leave_redirect(['leave_sent'=>$days]);
            }

            $id=0;
            $this->leave_transaction(function()use(&$id,$emp,$type,$start,$end,$days,$reason,$bal,$staged){
                $id=$this->leave_insert_request($emp,$type,$start,$end,$days,$reason,$bal);
                if(is_int($id) && $staged && !$this->leave_files_insert($id,(int)$emp->id,$staged))return 'save';
                return is_int($id)?true:$id;
            },null,function()use(&$id){return $this->leave_is_kept($id);},$on,$staged);
            $this->leave_files_keep($staged);
            $this->audit('leave_request','leave_request',$id,$emp->name.' requested '.$days.' day(s) of '.$type->name.($staged?' · '.count($staged).' file(s)':''));
            $this->substitute_leave_saved($emp,$id,$start,$end);
            foreach(get_users(['capability'=>'ews_manage_settings','fields'=>['ID']]) as $m){
                if((int)$m->ID===(int)get_current_user_id())continue;
                $this->notify((int)$m->ID,'leave',__('Leave Request','workforce-one'),$request_msg,['entity_id'=>$id]);
            }
            $this->leave_redirect(['leave_sent'=>$days]);
        }

    public function leave_request_respond(){
            check_admin_referer('ews_vacation_respond');
            $id=absint($_POST['request_id']??0);
            $decision=sanitize_key($_POST['decision']??'');
            if(!$id||!in_array($decision,['approve','reject'],true))wp_die('Invalid decision.');
            $done=$this->leave_decide($id,$decision,$this->approval_posted_note(),$this->approval_posted_step());
            if($done['code']==='access')wp_die('Access denied');
            $this->leave_redirect($done['code']==='done'?['leave_done'=>1]:($done['code']==='rejected'?['leave_rejected'=>1]:['leave_error'=>$done['code']]));
        }

    /**
     * The decision on a leave request (3.31.177, docs/tasks/whatsapp.md W0): the body of leave_request_respond(), which now only reads
     * the form and turns the result into its redirect. Called as the deciding user. $note: the reason typed with the decision; $posted:
     * the approval level the decider saw (LevelGuard::posted()).
     * @return array{code:string,outcome:string} code: done | rejected (a workflow's rejection) | invalid | access | moved | employee | self |
     *         balance | save | an approval error code; outcome: APPROVED, REJECTED, the request's status while it waits for the next
     *         level, or '' when nothing was decided
     */
    public function leave_decide($id,$decision,$note,$posted){
            $on=$this->services()->wholeSave()->connection();   // a read that failed is not "already decided", nor "no levels" (3.31.227)
            $stop=function($code)use($on){return ['code'=>$this->services()->wholeSave()->same($on)?$code:'save','outcome'=>''];};
            if(!$id||!in_array($decision,['approve','reject'],true))return $stop('invalid');   // the form checks it first (review W0, 1)
            $this->ensure_leave_schema();
            $ar=null;
            if($this->leave_approval_active() && !$this->leave_without_levels('leave',$id)){
                $ar=$this->approval_find_request('vacation','leave',$id);
                if(!$ar||!\WorkforceOne\Approvals\StateMachine::isWaitingForLevel((string)$ar->status))return $stop('done');
                if($this->approval_level_moved((int)$ar->id,$posted))return $stop('moved');
                if(!$this->approval_can_act((int)$ar->id))return $stop('access');
            }elseif($this->approval_level_moved_for('vacation','leave',$id,$posted))return $stop('moved');
            elseif(!$this->can('ews_manage_settings'))return $stop('access');

            $r=$this->leave_request_row($id);
            if(!$r||$r->status!=='Pending')return $stop('done');
            $emp=$this->leave_active_employee($r->employee_id);
            if(!$emp)return $stop('employee');
            if(!$ar && !$this->approval_self_gate((int)($emp->wp_user_id??0),$this->approval_self_rule('vacation')==='allow','vacation #'.(int)$id))return $stop('self');
            $bal=$this->leave_request_balance($r);
            if(!$bal)return $stop('balance');
            $now=current_time('mysql');

            // Outcome: 'APPROVED', 'REJECTED' or (multi-level) still waiting for the next level.
            $outcome=$decision==='approve'?'APPROVED':'REJECTED';
            $tx=$this->leave_transaction_result(function()use(&$outcome,$ar,$decision,$id,$r,$emp,$bal,$now,$posted,$note){
                $this->services()->wholeSave()->about('leave_request',(int)$id);
                if($ar){
                    // The reason typed with the decision (3.31.103), needed to reject when the workflow asks for one.
                    $acted=$this->approval_act((int)$ar->id,$decision,(string)$note,false,false,$posted);
                    if(is_wp_error($acted))return $this->approval_error_code($acted);
                    $fresh=$this->approval_find_request('vacation','leave',$id);
                    if(!$fresh)return 'approval';
                    $outcome=$fresh->status;
                }
                if($outcome==='REJECTED'&&is_wp_error($this->leave_reject_approval($r,$bal,get_current_user_id(),$now)))return 'save';
                if($outcome==='APPROVED'&&is_wp_error($this->leave_apply_final_approval($r,$emp,$bal,get_current_user_id(),$now)))return 'save';
                return true;
            },null,$on);
            if($tx!==true)return $stop($tx);

            $workflow=(bool)$ar;
            if($outcome==='APPROVED'||$outcome==='REJECTED'){
                $msg=$outcome==='APPROVED'
                    /* translators: 1: leave type, 2: first day, 3: last day */
                    ?sprintf(__('Your %1$s request from %2$s to %3$s has been approved.','workforce-one'),$r->type_name,$r->start_date,$r->end_date)
                    /* translators: 1: leave type, 2: first day, 3: last day */
                    :sprintf(__('Your %1$s request from %2$s to %3$s has been rejected.','workforce-one'),$r->type_name,$r->start_date,$r->end_date);
                if($emp->wp_user_id){
                    $title=$outcome==='APPROVED'?__('Leave Approved','workforce-one'):__('Leave Rejected','workforce-one');
                    $this->leave_notify($emp->wp_user_id,$title,$msg,$workflow?'leave':'vacation',$id);
                }
            }else{
                $pending=$this->approval_current_step((int)$ar->id);
                if($pending&&$pending->approver_wp_user_id)$this->leave_notify($pending->approver_wp_user_id,__('Vacation Request','workforce-one'),
                    /* translators: 1: employee name, 2: leave type, 3: first day, 4: last day */
                    sprintf(__('%1$s %2$s request from %3$s to %4$s is waiting for your approval.','workforce-one'),$emp->name,$r->type_name,$r->start_date,$r->end_date),'vacation',$id);
            }
            $this->audit($decision==='approve'?'leave_approved':'leave_rejected','leave_request',$id,ucfirst($decision).' by '.wp_get_current_user()->display_name);
            return ['code'=>$workflow&&$outcome==='REJECTED'?'rejected':'done','outcome'=>(string)$outcome];
        }


    public function leave_cancellation_allowed($r){
            if(!$r)return false;
            return CancellationRules::check((string)$r->status,$r->cancellation_status??null,$r->start_date??null,current_time('Y-m-d'))===null;
        }

    public function leave_cancel_request(){
            if(!is_user_logged_in())wp_die('You must be logged in.');
            check_admin_referer('ews_leave_cancel');
            $this->ensure_leave_schema();
            $on=$this->services()->wholeSave()->connection();   // what is read from here on is saved on this connection, or not at all (3.31.227)
            $emp=$this->current_employee();
            $id=absint($_POST['request_id']??0);
            if(!$emp)wp_die('Employee not found.');
            $r=$this->services()->leaveReturns()->findOwn($id,$emp->id);
            if(!$r)wp_die('Leave request not found.');
            $messages=[
                CancellationRules::NOT_APPROVED=>'Only an approved leave can be cancelled.',
                CancellationRules::ALREADY_PENDING=>'Cancellation request is already pending.',
                CancellationRules::ALREADY_REJECTED=>'Cancellation request was already rejected and cannot be submitted again.',
                CancellationRules::ALREADY_CANCELLED=>'This leave has already been cancelled.',
                CancellationRules::STARTED=>'Cancellation is no longer available because this leave has already started or is starting today.',
                CancellationRules::CLOSED=>'A cancellation was already asked for this leave and closed, so it cannot be asked again.',
                CancellationRules::DAY=>'Pick the day you are back at work: after the first day of the leave, from today on, up to its last day.',
            ];
            $today=current_time('Y-m-d');
            if($this->leave_return_ask_on())$this->leave_return_ask($r,$emp,$id,$today,$on);   // Leave return (3.31.161): always redirects
            // "Change the leave" (3.31.158, Leave in My requests): the day back at work, before or during the leave; the days from it on.
            $from=null;
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
            $back=$this->my_requests_leave_on() && sanitize_key($_POST['lr_mode']??'back')!=='all'?sanitize_text_field(wp_unslash($_POST['back_on']??'')):'';
            if($back!==''){
                $from=preg_match('/^\d{4}-\d{2}-\d{2}$/',$back)?$back:'0000-00-00';
                $rule=CancellationRules::checkChange((string)$r->status,$r->cancellation_status,$r->start_date,$r->end_date,$today,$from);
            }else $rule=CancellationRules::check((string)$r->status,$r->cancellation_status,$r->start_date,$today);
            // From My requests (3.31.158) a refusal comes back there with its message; the Leave page keeps its page as before.
            $from_requests=$this->my_requests_leave_on() && $this->approvals_return_view('vacation')==='requests';
            if($rule && $from_requests)$this->leave_redirect(['leave_cancel_error'=>$rule]);
            if($rule)wp_die(esc_html($messages[$rule]));

            if($this->leave_approval_active()){
                $approval=0;
                $this->leave_transaction(function()use(&$approval,$id,$emp,$from){
                    $this->services()->wholeSave()->about('leave_request',(int)$id);
                    $ok=$this->leave_mark_cancellation_pending($id,$from);
                    if($ok!==1)return $ok===false?'save':'done';
                    $approval=$this->approval_start('vacation','leave_cancellation',$id,(int)$emp->id,['leave_request_id'=>$id],false);
                    if(is_wp_error($approval))return 'approval';
                    $ar=$this->approval_find_request('vacation','leave_cancellation',$id);
                    if(!$ar||!\WorkforceOne\Approvals\StateMachine::isWaitingForLevel((string)$ar->status))return 'approval';
                    return true;
                },$from_requests?['done'=>CancellationRules::ALREADY_PENDING]:null,null,$on);
                $this->leave_notify_pending_approvers($approval,__('Vacation Cancellation Request','workforce-one'),$from!==null
                    /* translators: 1: employee name, 2: the day back at work, 3: last day */
                    ?sprintf(__('%1$s is back at work on %2$s and asks to cancel %2$s to %3$s. Approval is required.','workforce-one'),$emp->name,$from,$r->end_date)
                    /* translators: 1: employee name, 2: first day, 3: last day */
                    :sprintf(__('%1$s requested cancellation of %2$s to %3$s. Approval is required.','workforce-one'),$emp->name,$r->start_date,$r->end_date),$id);
                $this->leave_redirect(['leave_cancel_sent'=>1]);
            }
            $ok=$this->services()->wholeSave()->same($on)?$this->leave_mark_cancellation_pending($id,$from):false;   // else "no levels" may be a read that failed
            if($ok!==1 && $from_requests)$this->leave_redirect(['leave_cancel_error'=>$ok===false?'save':CancellationRules::ALREADY_PENDING]);
            if($ok!==1)wp_die($ok===false?'Could not submit cancellation request. Database error.':'Cancellation request is no longer pending.');
            // With leave approvals off, the people who decide are told, as for a leave request (3.31.158, with Leave in My requests on).
            if($this->my_requests_leave_on()){
                foreach(get_users(['capability'=>'ews_manage_settings','fields'=>['ID']]) as $m){
                    if((int)$m->ID===(int)get_current_user_id())continue;
                    $this->notify((int)$m->ID,'leave',__('Leave Cancellation Request','workforce-one'),$from!==null
                        /* translators: 1: employee name, 2: the day back at work, 3: last day */
                        ?sprintf(__('%1$s is back at work on %2$s and asks to cancel %2$s to %3$s. Approval is required.','workforce-one'),$emp->name,$from,$r->end_date)
                        /* translators: 1: employee name, 2: first day, 3: last day */
                        :sprintf(__('%1$s asked to cancel %2$s to %3$s. Approval is required.','workforce-one'),$emp->name,$r->start_date,$r->end_date),['entity_id'=>$id]);
                }
            }
            $this->leave_redirect(['leave_cancel_sent'=>1]);
        }

    /**
     * Leave return (3.31.161, owner): the employee is back at work on any day of an approved leave from today on, the first day
     * (all of it) or a single remaining day too, and may change a leave again after an approved change, a refusal or a
     * withdrawal. Each change is approved as a cancellation is. Always redirects.
     */
    private function leave_return_ask($r,$emp,$id,$today,?object $on=null){
            // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by leave_cancel_request()
            $mode=sanitize_key($_POST['lr_mode']??'back');
            $posted=sanitize_text_field(wp_unslash($_POST['back_on']??''));
            // phpcs:enable WordPress.Security.NonceVerification.Missing
            $back=$mode==='all'||$posted===''?(string)$r->start_date:(preg_match('/^\d{4}-\d{2}-\d{2}$/',$posted)?$posted:'0000-00-00');
            $returns=$this->services()->leaveReturns();
            $rule=ReturnRules::checkBack((string)$r->status,$r->cancellation_status,(string)$r->start_date,(string)$r->end_date,$today,$back,$returns->returnDaysFrom($r,$back));
            $from_requests=$this->approvals_return_view('vacation')==='requests';
            if($rule){
                if($from_requests)$this->leave_redirect(['leave_cancel_error'=>$rule]);
                wp_die(esc_html($this->leave_return_message($rule)));
            }
            $levels=$this->leave_approval_active();
            $approval=0;
            $this->leave_transaction(function()use(&$approval,$id,$emp,$back,$levels,$returns){
                $this->services()->wholeSave()->about('leave_request',(int)$id);
                $o=$returns->askLocked((int)$id,$emp,$back,(bool)$levels);
                $approval=$o['approval'];
                return $o['result'];
            },$from_requests?['done'=>ReturnRules::ALREADY_PENDING]:null,null,$on);
            $whole=$back===(string)$r->start_date;
            $msg=$whole
                /* translators: 1: employee name, 2: first day, 3: last day */
                ?sprintf(__('%1$s asked to cancel %2$s to %3$s (all of it). Approval is required.','workforce-one'),$emp->name,$r->start_date,$r->end_date)
                /* translators: 1: employee name, 2: the day back at work, 3: last day */
                :sprintf(__('%1$s is back at work on %2$s and asks to cancel %2$s to %3$s. Approval is required.','workforce-one'),$emp->name,$back,$r->end_date);
            if($levels)$this->leave_notify_pending_approvers($approval,__('Vacation Cancellation Request','workforce-one'),$msg,$id);
            else foreach(get_users(['capability'=>'ews_manage_settings','fields'=>['ID']]) as $m){
                if((int)$m->ID===(int)get_current_user_id())continue;
                $this->notify((int)$m->ID,'leave',__('Leave Cancellation Request','workforce-one'),$msg,['entity_id'=>$id]);
            }
            $this->audit('leave_change_asked','leave_request',(int)$id,'back at work on '.$back.($whole?' (all of it)':''));
            $this->leave_redirect(['leave_cancel_sent'=>1]);
        }

    public function leave_cancel_respond(){
            check_admin_referer('ews_leave_cancel_respond');
            $id=absint($_POST['request_id']??0);
            $decision=sanitize_key($_POST['decision']??'');
            $done=$this->leave_cancel_decide($id,$decision,$this->approval_posted_note(),$this->approval_posted_step(),isset($_POST['round'])?absint($_POST['round']):null);
            switch($done['code']){
                case 'done': $this->leave_redirect(['leave_done'=>1]);
                case 'die_access': wp_die('Access denied');
                case 'die_invalid': wp_die('Invalid cancellation.');
                case 'die_employee': wp_die('Employee not found.');
                case 'die_self': wp_die(esc_html__('You cannot decide your own request. Another approver must.','workforce-one'),'',['response'=>403]);
                case 'die_balance': wp_die('Leave balance unavailable.');
            }
            $this->leave_redirect(['leave_error'=>$done['code']]);
        }

    /**
     * The decision on a leave cancellation (3.31.177, docs/tasks/whatsapp.md W0): the body of leave_cancel_respond(), which now only
     * reads the form and turns the result into its redirect or stop. Called as the deciding user. $round: the change round the decider
     * saw (Leave return), null when none was shown.
     * @return array{code:string,outcome:string} code: done | moved | decided | die_access | die_invalid | die_employee | die_self |
     *         die_balance | a transaction error code; outcome as leave_decide()
     */
    public function leave_cancel_decide($id,$decision,$note,$posted,$round){
            $this->ensure_leave_schema();
            $on=$this->services()->wholeSave()->connection();   // as leave_decide()
            $stop=function($code)use($on){return ['code'=>$this->services()->wholeSave()->same($on)?$code:'save','outcome'=>''];};
            $ar=null;
            if($this->leave_approval_active() && !$this->leave_without_levels('leave_cancellation',$id)){
                $ar=$this->approval_find_request('vacation','leave_cancellation',$id);
                if(!$ar||!\WorkforceOne\Approvals\StateMachine::isWaitingForLevel((string)$ar->status))return $stop('done');
                if($this->approval_level_moved((int)$ar->id,$posted))return $stop('moved');
                if(!$this->approval_can_act((int)$ar->id))return $stop('die_access');
            }elseif($this->approval_level_moved_for('vacation','leave_cancellation',$id,$posted))return $stop('moved');
            elseif(!$this->can('ews_manage_settings'))return $stop('die_access');

            if(!in_array($decision,['approve','reject'],true))return $stop('die_invalid');
            $r=$this->leave_request_row($id,"AND r.status='Approved' AND r.cancellation_status='Pending'");
            if(!$r)return $stop('decided');   // decided meanwhile (QA 6, Q9): back with "already decided", not a bare page
            $emp=$this->leave_active_employee($r->employee_id);
            if(!$emp)return $stop('die_employee');
            if(!$ar && !$this->approval_self_gate((int)($emp->wp_user_id??0),$this->approval_self_rule('vacation')==='allow','vacation cancellation #'.(int)$id))return $stop('die_self');
            $bal=$this->leave_request_balance($r);
            if(!$bal)return $stop('die_balance');
            $now=current_time('mysql');

            $outcome=$decision==='approve'?'APPROVED':'REJECTED';$this->leave_cancel_outcome='';
            $tx=$this->leave_transaction_result(function()use(&$outcome,$ar,$decision,$id,$r,$emp,$bal,$now,$posted,$note,$round){
                $this->services()->wholeSave()->about('leave_request',(int)$id);
                // Leave return (3.31.161): the leave first, then its levels (the engine's lock order); a round changed meanwhile is "moved".
                if($this->leave_return_on()){
                    $locked=$this->leave_lock_row($id);
                    if(!$locked || (string)$locked->status!=='Approved' || (string)$locked->cancellation_status!=='Pending')return 'decided';
                    if(!$this->leave_round_matches($id,$round))return 'moved';
                }
                if($ar){
                    $acted=$this->approval_act((int)$ar->id,$decision,(string)$note,false,false,$posted);
                    if(is_wp_error($acted))return $this->approval_error_code($acted);
                    $fresh=$this->approval_find_request('vacation','leave_cancellation',$id);
                    if(!$fresh)return 'approval';
                    $outcome=$fresh->status;
                }
                if($outcome==='APPROVED')return $this->leave_apply_cancellation($r,$emp,$bal,$now);
                if($outcome==='REJECTED')return $this->leave_reject_cancellation($id);
                return true;
            },null,$on);
            if($tx!==true)return $stop($tx);

            if($outcome==='APPROVED'||$outcome==='REJECTED'){
                $msg=$outcome==='APPROVED'
                    /* translators: %s: leave type */
                    ?sprintf(__('Your %s leave was cancelled and the previous schedule was restored.','workforce-one'),$r->type_name)
                    /* translators: %s: leave type */
                    :sprintf(__('Your %s leave cancellation request was rejected.','workforce-one'),$r->type_name);
                // Shortened, or decided once it had ended (3.31.158): say what happened.
                if($outcome==='APPROVED' && strpos($this->leave_cancel_outcome,'from:')===0)$msg=sprintf(/* translators: 1: leave type, 2: new last day, 3: first day given back */__('Your %1$s leave now ends on %2$s; the days from %3$s on went back to your balance and schedule.','workforce-one'),$r->type_name,gmdate('Y-m-d',strtotime(substr($this->leave_cancel_outcome,5).' -1 day')),substr($this->leave_cancel_outcome,5));
                elseif($outcome==='APPROVED' && $this->leave_cancel_outcome==='ended')$msg=sprintf(/* translators: %s: leave type */__('Your %s leave had ended before the cancellation was decided, so nothing changed.','workforce-one'),$r->type_name);
                if($outcome==='APPROVED' && !empty($this->leave_return_applied['closed_all']))$msg=sprintf(/* translators: %s: leave type */__('The days of your %s leave you asked to cancel are in a closed payroll month, so they stay leave.','workforce-one'),$r->type_name);
                if($outcome==='APPROVED' && isset($this->leave_return_applied['from']) && $this->leave_return_applied['from']>$this->leave_return_applied['asked'])$msg.=' '.__('Days in a closed payroll month stay leave.','workforce-one');   // 3.31.161
                if($emp->wp_user_id)$this->leave_notify($emp->wp_user_id,$outcome==='APPROVED'?__('Leave Cancelled','workforce-one'):__('Leave Cancellation Rejected','workforce-one'),$msg,'vacation',$id);
            }else{
                $pending=$this->approval_current_step((int)$ar->id);
                if($pending&&$pending->approver_wp_user_id)$this->leave_notify($pending->approver_wp_user_id,__('Vacation Cancellation Request','workforce-one'),
                    /* translators: %s: leave type */
                    sprintf(__('Your %s leave cancellation is waiting for your approval.','workforce-one'),$r->type_name),'vacation',$id);
            }
            if($ar)$this->audit($decision==='approve'?'leave_cancel_approved':'leave_cancel_rejected','leave_request',$id,ucfirst($decision).' cancellation approval by '.wp_get_current_user()->display_name);
            else $this->audit($decision==='approve'?'leave_cancelled':'leave_cancel_rejected','leave_request',$id,ucfirst($decision).' cancellation by '.wp_get_current_user()->display_name);
            return ['code'=>'done','outcome'=>(string)$outcome];
        }


    /**
     * Decision from the wp-admin Requests Hub (administrator override). Uses the same operations
     * as the employee app, so balances, schedule snapshots and the charged year match.
     * Returns a Hub outcome: approved, rejected, advanced or error.
     */
    private function leave_admin_decide($id,$cancel,$decision){
            $on=$this->services()->wholeSave()->connection();   // as leave_decide()
            $this->ensure_leave_schema();
            $r=$this->leave_request_row($id,$cancel?"AND r.status='Approved' AND r.cancellation_status='Pending'":"AND r.status='Pending'");
            if(!$r)return Hub::ERROR;
            $emp=$this->leave_active_employee($r->employee_id);
            $bal=$this->leave_request_balance($r);
            if(!$emp||!$bal)return Hub::ERROR;
            $now=current_time('mysql');
            $apply=function($outcome)use($cancel,$r,$emp,$bal,$id,$now){
                if($cancel)return $outcome==='APPROVED'?$this->leave_apply_cancellation($r,$emp,$bal,$now):$this->leave_reject_cancellation($id);
                $ok=$outcome==='APPROVED'?$this->leave_apply_final_approval($r,$emp,$bal,get_current_user_id(),$now):$this->leave_reject_approval($r,$bal,get_current_user_id(),$now);
                return is_wp_error($ok)?'save':true;
            };
            $lock=function()use($cancel,$id){
                if(!$cancel || !$this->leave_return_on())return true;   // Leave return (3.31.161): the leave first, then its levels
                $locked=$this->leave_lock_row($id);
                return $locked && (string)$locked->status==='Approved' && (string)$locked->cancellation_status==='Pending' && $this->leave_round_matches($id);
            };
            $commit=function($outcome)use($apply,$lock,$on,$id){
                return $this->services()->wholeSave()->run(function()use($apply,$lock,$outcome,$id){$this->services()->wholeSave()->about('leave_request',(int)$id);return $lock() && $apply($outcome)===true;},null,$on)===true;
            };
            $entity=$cancel?'leave_cancellation':'leave';
            $ar=$this->approval_find_request('vacation',$entity,$id);
            if($ar && Hub::isOpenApproval((string)$ar->status)){
                // The decision and, when it is the last one, the leave itself in one transaction (3.31.102):
                // before, the balance could change while the leave stayed Pending, or the other way round.
                $outcome=Hub::ERROR;$fresh=null;
                $saved=$this->services()->wholeSave()->run(function()use(&$outcome,&$fresh,$apply,$lock,$ar,$decision,$entity,$id){
                    $this->services()->wholeSave()->about('leave_request',(int)$id);
                    if(!$lock())return Hub::MOVED;
                    $acted=$this->approval_act((int)$ar->id,$decision,'',false,true,$this->approval_posted_step());
                    if(is_wp_error($acted))return Hub::fromEngineError($acted->get_error_code());
                    $fresh=$this->approval_find_request('vacation',$entity,$id);
                    if(!$fresh)return Hub::ERROR;
                    $outcome=Hub::workflowOutcome((string)$fresh->status);
                    return $outcome===Hub::ADVANCED || $apply($outcome===Hub::APPROVED?'APPROVED':'REJECTED')===true?true:Hub::ERROR;
                },null,$on);
                if($saved!==true)return $saved===WholeSave::FAILED?Hub::ERROR:$saved;
                if($outcome!==Hub::ADVANCED){
                    if(!$cancel)$this->notify((int)$emp->wp_user_id,'leave',$outcome===Hub::APPROVED?__('Leave Approved','workforce-one'):__('Leave Rejected','workforce-one'),$outcome===Hub::APPROVED
                        /* translators: 1: leave type, 2: first day, 3: last day */
                        ?sprintf(__('Your %1$s request from %2$s to %3$s has been approved.','workforce-one'),$r->type_name,$r->start_date,$r->end_date)
                        /* translators: 1: leave type, 2: first day, 3: last day */
                        :sprintf(__('Your %1$s request from %2$s to %3$s has been rejected.','workforce-one'),$r->type_name,$r->start_date,$r->end_date),['entity_id'=>$id]);
                    return $outcome;
                }
                $next=$this->approval_current_step((int)$fresh->id);
                if($next&&$next->approver_wp_user_id){
                    if($cancel)$this->notify((int)$next->approver_wp_user_id,'vacation',__('Vacation Cancellation Request','workforce-one'),
                        /* translators: %s: employee name */
                        sprintf(__('%s vacation cancellation is waiting for your approval.','workforce-one'),$emp->name),['entity_id'=>$id]);
                    else $this->notify((int)$next->approver_wp_user_id,'vacation',__('Vacation Request','workforce-one'),
                        /* translators: 1: employee name, 2: leave type */
                        sprintf(__('%1$s %2$s request is waiting for your approval.','workforce-one'),$emp->name,$r->type_name),['entity_id'=>$id]);
                }
                return Hub::ADVANCED;
            }
            if($this->approval_level_moved_for('vacation',$entity,$id,$this->approval_posted_step()))return Hub::MOVED;   // the page showed another level (3.31.122)
            if(!$cancel)$this->approval_self_gate((int)($emp->wp_user_id??0),true,'vacation #'.(int)$id);   // administrators may; the Audit Log marks it
            return $commit($decision==='approve'?'APPROVED':'REJECTED')?Hub::outcome($decision):Hub::ERROR;
        }

    /* ------------------------------------------------------------------ My approvals / My requests (3.31.103) */

    private function leave_day_range($start,$end){
            $a=date_i18n('j M',strtotime((string)$start));
            return $start===$end?$a:$a.' – '.date_i18n('j M',strtotime((string)$end));
        }

    /** Whose leave and its dates, decided or not (the answer to a decision from WhatsApp). @return array{name:string,range:string}|null */
    public function leave_brief($id){
            $r=$this->leave_request_row((int)$id);
            if(!$r)return null;
            $emp=$this->people_employee((int)$r->employee_id);
            return ['name'=>$emp?(string)$emp->name:'','range'=>$this->leave_day_range($r->start_date,$r->end_date)];
        }

    /**
     * What a WhatsApp approval prompt says about a leave request still waiting (W2, 3.31.179, owner Q6 and OQ11): who, the type, the
     * days and dates, and only whether a file is attached, the office minimum would not be met, or others in the department are away
     * (never the reason, the balance or the files themselves). Built from the My approvals card, so the facts are the same.
     * @return array{employee_id:int,name:string,requester_user_id:int,type:string,days:float,range:string,files:int,away:int,om:bool}|null
     */
    public function leave_prompt_facts($id){
            $r=$this->leave_request_row((int)$id,"AND r.status='Pending'");
            if(!$r)return null;
            $emp=$this->people_employee((int)$r->employee_id);
            $card=$this->leave_approval_card('leave',(int)$id,$r);
            $away=0;
            foreach((array)($card['facts']??[]) as $f)if(($f[0]??'')===__('Others in the department away','workforce-one'))$away=(int)preg_replace('/\D/','',(string)$f[1]);
            $limit=$this->leave_limits_on()?$this->leave_limit_prompt($card):null;   // the same people the card's block counts (3.31.226)
            if($limit && $limit['away']!==null)$away=$limit['away'];
            return ['employee_id'=>(int)$r->employee_id,'name'=>$emp?(string)$emp->name:'','requester_user_id'=>$emp?(int)($emp->wp_user_id??0):0,'type'=>(string)$r->type_name,
                'days'=>(float)$r->requested_days,'range'=>$this->leave_day_range($r->start_date,$r->end_date),
                'files'=>(int)($this->leave_files_counts([(int)$id])[(int)$id]??0),'away'=>$away,'om'=>!empty($card['om'])]+($limit?['limit'=>$limit['over'],'closed'=>$limit['closed']]:[]);
        }

    /**
     * A leave (or a leave cancellation) waiting for a decision, for the My approvals inbox: what it is,
     * the facts the approver needs, and the form that decides it (the same as on the Leave page).
     * @return array<string,mixed>|null null when it no longer waits
     */
    private function leave_approval_card($entity_type,$id,$row=null,$light=false){
            global $wpdb;
            $cancel=$entity_type==='leave_cancellation';
            $r=$row&&(int)$row->id===(int)$id?$row:$this->leave_request_row((int)$id,$cancel?"AND r.status='Approved' AND r.cancellation_status='Pending'":"AND r.status='Pending'");
            if(!$r)return null;
            if($light)return ['employee_id'=>(int)$r->employee_id,'tone'=>'leave','since'=>(string)$r->requested_at];   // the counts need no balance, no one away (3.31.148)
            $days=(float)$r->requested_days;
            // A change (3.31.158): the days from the day back at work, or, decided once the leave started, from today; not the whole leave.
            $back_from=$cancel?(string)$this->leave_cancel_from_day($r):'';
            $back_days=$back_from!==''?($back_from>(string)$r->end_date?0.0:min($days,(float)$this->vacation_working_days_count($back_from,(string)$r->end_date))):null;
            // Leave return (3.31.161): the days actually returned, from the leave's days, after the closed payroll months.
            $kept_until='';$round=null;
            if($cancel && $this->leave_return_on()){
                $asked=$this->leave_return_asked_day($r);
                $eff=ReturnRules::effectiveFrom($asked,(string)$r->end_date,(array)$this->payroll_closed_months($asked,(string)$r->end_date));
                $all=$this->leave_days_from((int)$r->id,'0000-00-00');$n=$eff===null?0:$this->leave_days_from((int)$r->id,$eff);
                $back_from=$eff===null?$asked:$eff;
                $back_days=$eff===null?0.0:($all>0&&$n>=$all?$days:min($days,(float)($all>0?$n:$this->vacation_working_days_count($eff,(string)$r->end_date))));
                if($eff===null||$eff>$asked)$kept_until=$eff===null?(string)$r->end_date:gmdate('Y-m-d',strtotime($eff.' -1 day'));
                $c=$this->leave_change_current((int)$r->id);
                if($c)$round=['id'=>(int)$c->id,'n'=>(int)$c->round];
            }
            $bal=$this->leave_request_balance($r);
            $left=$bal?Balance::remaining((float)$bal->entitlement,(float)$bal->used,(float)$bal->pending)+($cancel?($back_days??$days):0):null;
            $who=$this->people_employee((int)$r->employee_id);$dept=$who?(int)($who->department_id??0):0;
            $away=null;
            if($dept){
                $ids=array_values(array_diff($this->people_department_member_ids($dept),[(int)$r->employee_id]));
                $away=$ids?(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT employee_id) FROM {$wpdb->prefix}ews_leave_requests WHERE employee_id IN (".implode(',',array_fill(0,count($ids),'%d')).") AND status='Approved' AND start_date<=%s AND end_date>=%s",array_merge($ids,[$r->end_date,$r->start_date]))):0;
            }
            /* translators: %s: number of days */
            $days_txt=sprintf(_n('%s day','%s days',(int)ceil($days),'workforce-one'),number_format_i18n($days,floor($days)==$days?0:1));
            $facts=[[__('Days','workforce-one'),$days_txt],[__('Dates','workforce-one'),$this->leave_day_range($r->start_date,$r->end_date)]];
            if($back_days!==null)$facts[]=[!empty($r->cancel_from)?__('Back at work on','workforce-one'):__('Cancelled from','workforce-one'),date_i18n('D j M',strtotime($back_from)).' · '.sprintf(/* translators: %s: number of days */_n('%s day back','%s days back',(int)ceil($back_days),'workforce-one'),number_format_i18n($back_days))];
            if($kept_until!=='')$facts[]=[__('Payroll closed','workforce-one'),sprintf(/* translators: %s: a day */__('The days up to %s stay leave: their payroll month is closed.','workforce-one'),date_i18n('D j M',strtotime($kept_until)))];
            if($round && $round['n']>1)$facts[]=[__('Change','workforce-one'),sprintf(/* translators: %d: how many times the leave was changed */__('Change %d of this leave','workforce-one'),$round['n'])];
            if($left!==null && (int)$r->deduct_balance)$facts[]=[$cancel?__('Balance after cancelling','workforce-one'):__('Balance after','workforce-one'),number_format_i18n($left,floor($left)==$left?0:1)];
            if($away!==null)$facts[]=[__('Others in the department away','workforce-one'),number_format_i18n($away)];
            if(trim((string)$r->reason)!=='')$facts[]=[__('Reason','workforce-one'),(string)$r->reason];
            return ['employee_id'=>(int)$r->employee_id,'tone'=>'leave','kind'=>$cancel?__('Leave cancellation','workforce-one'):__('Leave','workforce-one'),
                'what'=>$r->type_name.' · '.$days_txt.' · '.$this->leave_day_range($r->start_date,$r->end_date),'facts'=>$facts,'since'=>(string)$r->requested_at,
                'action'=>$cancel?'ews_leave_cancel_respond':'ews_vacation_request_respond','nonce'=>$cancel?'ews_leave_cancel_respond':'ews_vacation_respond','fields'=>['request_id'=>(int)$id]+($round?['round'=>$round['id']]:[]),
                // The office minimum warning, as on the Leave page (3.31.158, with Leave in My requests on).
                'om'=>!$cancel && $this->my_requests_leave_on()?$this->om_leave_impact((int)$r->employee_id,(string)$r->start_date,(string)$r->end_date):null]
                // Leave attachments (3.31.174): the files, before Approve and Reject; nothing while off.
                +(!$cancel && $this->leave_files_on()?['files'=>$this->leave_files_for_card($r)]:[])
                +($cancel?[]:$this->leave_limit_card($r,$who))   // who is away on those days (3.31.226), read once for the whole page
                +($this->approvals_face?['face'=>$this->leave_approval_face($r,$cancel,$days_txt,$back_days,$back_from,$kept_until,$round?$round['n']:0,$left,$away)]:[]);
        }

    /**
     * What My approvals, overdue first, shows of a leave (or its cancellation) before it is opened (3.31.203); from what the card already read.
     * The office minimum is added by approvals_face_office(), from the card's own 'om'. @return array<string,mixed>
     */
    private function leave_approval_face($r,$cancel,$days_txt,$back_days,$back_from,$kept_until,$round,$left,$away){
            $sig=[];$day=function($d){return date_i18n('D j M',strtotime((string)$d));};
            if($kept_until!=='')$sig[]=['alert',__('Payroll closed for some of the days','workforce-one'),'warn'];
            if($round>1)$sig[]=['alert',sprintf(/* translators: %d: how many times the leave was changed */__('Change %d of this leave','workforce-one'),$round),''];
            if(!$cancel && $away)$sig[]=['people',sprintf(/* translators: %s: number of people */_n('%s other away','%s others away',(int)$away,'workforce-one'),number_format_i18n($away)),''];
            if($left!==null && (int)$r->deduct_balance)$sig[]=['leave',sprintf(/* translators: %s: number of days */_n('%s day left after','%s days left after',(int)ceil(abs($left)),'workforce-one'),number_format_i18n($left,floor($left)==$left?0:1)),$left<0?'warn':''];
            $face=['kind'=>(string)$r->type_name,'big'=>$days_txt,'line'=>$day($r->start_date).((string)$r->start_date===(string)$r->end_date?'':' – '.$day($r->end_date)),'signals'=>$sig,'quote'=>trim((string)$r->reason)];
            if(!$cancel)return $face;
            $back=$back_days!==null?sprintf(/* translators: %s: number of days */_n('%s day back','%s days back',(int)ceil($back_days),'workforce-one'),number_format_i18n($back_days,floor($back_days)==$back_days?0:1)):$days_txt;
            return ['kind'=>__('Leave cancellation','workforce-one'),'big'=>$back,'line'=>(string)$r->type_name.' · '.($back_days!==null?sprintf(/* translators: %s: a day */__('from %s','workforce-one'),$day($back_from)):$face['line'])]+$face;
        }

    /**
     * Leave requests and cancellations waiting while leave approvals are off, for My approvals (QA 6,
     * docs/tasks/legacy-approval-cards.md): Manage Settings decides them today, through the same handlers. A cancellation has
     * no "asked on" time, so its card shows no waiting time. @return list<array<string,mixed>>
     */
    private function leave_legacy_approvals(){
            if(!$this->can('ews_manage_settings'))return [];
            $active=$this->leave_approval_active();
            // With approvals on, only what was asked while they were off (no levels: 3.31.158, with Leave in My requests on).
            if($active && !$this->my_requests_leave_on())return [];
            global $wpdb;$this->ensure_leave_schema();
            $allow=$this->approval_self_rule('vacation')==='allow';
            $out=[];
            $rows=(array)$wpdb->get_results("SELECT r.*,lt.name type_name,lt.deduct_balance FROM {$wpdb->prefix}ews_leave_requests r JOIN {$wpdb->prefix}ews_leave_types lt ON lt.id=r.leave_type_id WHERE r.status='Pending' OR (r.status='Approved' AND r.cancellation_status='Pending') ORDER BY r.requested_at ASC,r.id ASC LIMIT 200");
            // With approvals on: which of them have their levels, in one read (3.31.158).
            $levels=$active && $rows?$this->approval_find_requests(array_map(function($x){return ['vacation',$x->status!=='Pending'?'leave_cancellation':'leave',(int)$x->id];},$rows)):[];
            foreach($rows as $r){
                $cancel=$r->status!=='Pending';$type=$cancel?'leave_cancellation':'leave';
                if($active && isset($levels[$this->approval_request_key('vacation',$type,(int)$r->id)]) && !($cancel && $this->leave_return_on() && $this->leave_without_levels($type,(int)$r->id)))continue;   // it has its levels (per round with Leave return, 3.31.161)
                // The card (balance, others away) is built only where it is shown; the counts need the row alone.
                $out[]=['key'=>['vacation',$type,(int)$r->id],'employee_id'=>(int)$r->employee_id,'tone'=>'leave','since'=>(string)$r->requested_at,'wait'=>!$cancel,
                    'make'=>function()use($type,$r,$cancel){$c=$this->leave_approval_card($type,(int)$r->id,$r);if($c && $cancel)$c['wait']=false;return $c;},
                    'allow'=>$allow,'active'=>true,'who'=>__('Anyone who can manage settings','workforce-one'),
                    'why'=>$active?__('Asked while leave approvals were off, so it has no levels: the administrators decide it','workforce-one'):($cancel?__('Leave approvals are off, so the cancellation is decided as before','workforce-one'):__('Leave approvals are off, so it is decided as before','workforce-one'))];
            }
            return $out;
        }

    /**
     * An employee's leave requests for My requests, newest first. @return list<array<string,mixed>>
     */
    private function leave_my_requests($employee_id,$limit=20,$offset=0){
            global $wpdb;$this->ensure_leave_schema();
            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- table names are the plugin's own, built from $wpdb->prefix; the SQL is fixed text and prepare() fragments built in this function
            $rows=(array)$wpdb->get_results($offset?$wpdb->prepare("SELECT r.*,lt.name type_name FROM {$wpdb->prefix}ews_leave_requests r JOIN {$wpdb->prefix}ews_leave_types lt ON lt.id=r.leave_type_id WHERE r.employee_id=%d ORDER BY r.requested_at DESC,r.id DESC LIMIT %d OFFSET %d",(int)$employee_id,(int)$limit,(int)$offset)
                :$wpdb->prepare("SELECT r.*,lt.name type_name FROM {$wpdb->prefix}ews_leave_requests r JOIN {$wpdb->prefix}ews_leave_types lt ON lt.id=r.leave_type_id WHERE r.employee_id=%d ORDER BY r.requested_at DESC,r.id DESC LIMIT %d",(int)$employee_id,(int)$limit));
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
            $out=[];
            // Leave in My requests (3.31.158): asking to cancel an approved leave, and what became of it.
            $more=$this->my_requests_leave_on();$today=current_time('Y-m-d');
            $files=$this->leave_files_for_mine($rows);   // leave attachments (3.31.174): [] while off
            if($more)$this->leave_changes_prime(array_column($rows,'id'));
            foreach($rows as $r){
                if($more){$out[]=$this->leave_my_request_item($r,$today)+(isset($files[(int)$r->id])?['files'=>$files[(int)$r->id]]:[]);continue;}
                $cancel=$r->status==='Approved' && $r->cancellation_status==='Pending';
                // Cancelled before it was decided = withdrawn by the employee (3.31.103); after approval = cancelled.
                $state=$cancel?'waiting':(['Pending'=>'waiting','Approved'=>'approved','Rejected'=>'rejected'][$r->status]??($r->status==='Cancelled' && $r->cancellation_status!=='Approved'?'withdrawn':'cancelled'));
                $out[]=['key'=>'leave-'.(int)$r->id,'tone'=>'leave','title'=>$r->type_name.' · '.$this->leave_day_range($r->start_date,$r->end_date),
                    'sub'=>$cancel?__('Cancellation asked','workforce-one'):'','state'=>$state,'when'=>(string)$r->requested_at,
                    'approval'=>['vacation',$cancel?'leave_cancellation':'leave',(int)$r->id],'withdraw'=>$r->status==='Pending'?'leave':'','id'=>(int)$r->id]+$this->leave_waiting_first_keys($r,$cancel)+($cancel && $this->requests_waiting?['state_label'=>__('Cancellation waiting','workforce-one')]:[])+(isset($files[(int)$r->id])?['files'=>$files[(int)$r->id]]:[]);
            }
            return $out;
        }

    /** One leave request in My requests with Leave in My requests on (3.31.158). @return array<string,mixed> */
    private function leave_my_request_item($r,$today){
            $s=\WorkforceOne\Leave\MyRequestsLeave::itemState((string)$r->status,$r->cancellation_status??null,$r->start_date??null,$r->end_date??null,$today);
            $cancel_path=$s['cancel_asked'] || $s['cancel_decided']!=='';
            $partly=$s['cancel_decided']==='approved' && (string)$r->status==='Approved';   // cancelled from a day on: it ends earlier
            $sub=$s['cancel_asked']?__('Cancellation asked','workforce-one'):($partly?__('Shortened at your request','workforce-one'):($s['cancel_decided']==='approved'?__('Cancelled at your request','workforce-one'):''));
            $note='';
            $cf=(string)($r->cancel_from??'');
            if($s['cancel_asked'] && $cf!=='')$note=sprintf(/* translators: %s: a day */__('Back at work on %s: the days from then on are cancelled once it is approved; until then the leave stands.','workforce-one'),date_i18n('D j M',strtotime($cf)));
            elseif($s['cancel_asked'])$note=__('The leave stands until the cancellation is approved.','workforce-one');
            elseif($s['cancel_decided']==='rejected')$note=__('Cancelling it was refused, so it cannot be asked again.','workforce-one');
            elseif($s['cancel_decided']==='withdrawn')$note=__('You withdrew the cancellation, so the leave stands.','workforce-one');
            elseif($s['cancel_decided']==='ended')$note=__('It was decided after the leave had ended, so nothing was cancelled.','workforce-one');
            elseif($partly)$note=__('The cancellation was approved after the leave started: the days from that day on were cancelled and went back to your balance.','workforce-one');
            elseif($s['started'] && \WorkforceOne\Leave\CancellationRules::firstBackDay($r->start_date??null,$r->end_date??null,$today)===null && $s['cancel_decided']==='' && (string)$r->end_date>=$today)$note=__('It has started, so it can no longer be cancelled.','workforce-one');
            elseif($s['cancel_decided']==='approved')$note=sprintf(/* translators: %s: number of days */_n('%s day went back to your balance.','%s days went back to your balance.',(int)ceil((float)$r->requested_days),'workforce-one'),\WorkforceOne\Support\Format::number((float)$r->requested_days));
            // Leave return (3.31.161): a leave can be changed again; a return HR recorded says so, with its reason.
            if($this->leave_return_ask_on() && !$s['cancel_asked']){
                $c=$this->leave_change_shown((int)$r->id);
                $open=(string)$r->status==='Approved' && ReturnRules::backRange((string)$r->start_date,(string)$r->end_date,$today)!==null;
                if($c && (string)$c->source==='hr' && (string)$c->status==='Recorded'){
                    $sub=__('Back at work, recorded by HR','workforce-one');
                    $note=sprintf(/* translators: 1: a day, 2: number of days, 3: the reason HR wrote */__('HR recorded that you were back at work on %1$s: %2$s day(s) went back to your balance. Reason: %3$s','workforce-one'),date_i18n('D j M',strtotime((string)$c->applied_from)),\WorkforceOne\Support\Format::number((float)$c->days_back),(string)$c->reason);
                }elseif($s['cancel_decided']==='rejected')$note=$open?__('Cancelling it was refused. You can ask again.','workforce-one'):__('Cancelling it was refused.','workforce-one');
                elseif($s['cancel_decided']==='withdrawn' && $open)$note=__('You withdrew the change, so the leave stands. You can ask again.','workforce-one');
                elseif($partly && $open)$note=__('Shortened at your request: the days from then on went back to your balance. You can change it again.','workforce-one');
                if($c && $c->status==='Approved' && (float)$c->days_back>0 && $c->applied_from && $c->applied_from>$c->asked_from)$note.=' '.__('Days in a closed payroll month stayed leave.','workforce-one');
            }
            return ['key'=>'leave-'.(int)$r->id,'tone'=>'leave','title'=>$r->type_name.' · '.$this->leave_day_range($r->start_date,$r->end_date),
                'sub'=>$sub,'state'=>$s['state'],'state_label'=>$s['cancel_asked']?__('Cancellation waiting','workforce-one'):'','note'=>$note,'when'=>(string)$r->requested_at,
                'approval'=>['vacation',$cancel_path&&!$this->leave_round_has_approval((int)$r->id)?'leave_round':($cancel_path?'leave_cancellation':'leave'),(int)$r->id],'withdraw'=>$r->status==='Pending'?'leave':($s['cancel_asked']?'leave_cancel':''),'cancel'=>$s['cancellable'],'id'=>(int)$r->id,
                // "Change the leave" (3.31.158, owner): cancel all of it before it starts, or the day back at work (today or later).
                'change'=>$this->leave_change_offer($r,$s,$today),'again'=>$this->leave_return_ask_on()]+$this->leave_waiting_first_keys($r,$s['cancel_asked'],$sub);
        }

    /** What My requests, waiting first shows of a leave (3.31.202); [] while it is off. @return array<string,string> */
    private function leave_waiting_first_keys($r,$cancel,$detail=''){
            if(!$this->requests_waiting)return [];
            // A cancellation's own date is on its approval, not here: 'since' stays empty rather than say the leave's.
            return ['name'=>(string)$r->type_name,'line'=>$this->leave_day_range($r->start_date,$r->end_date).' · '.sprintf(/* translators: %s: number of days */_n('%s day','%s days',(int)ceil((float)$r->requested_days),'workforce-one'),\WorkforceOne\Support\Format::number((float)$r->requested_days)),
                'since'=>$cancel?'':(string)$r->requested_at,'done_at'=>(string)max((string)($r->reviewed_at??''),(string)($r->cancelled_at??'')),'sent_leave'=>$cancel?'1':'','detail'=>$detail,
                'keep'=>$r->status==='Approved' && (string)$r->end_date>=current_time('Y-m-d')?'1':''];   // still to come: it can be changed, so it stays in sight
        }

    /**
     * What "Change the leave" offers on an approved leave (3.31.158), or null: whole = it has not started (cancel all of it);
     * min / max = the days the employee may say they are back at work (after the first day, from today, up to the last).
     * @param array<string,mixed> $s MyRequestsLeave::itemState()
     * @return array<string,mixed>|null
     */
    private function leave_change_offer($r,$s,$today){
            // Leave return (3.31.161, owner): any day from the first (or today) to the last, again after a change, a refusal or a withdrawal.
            if($this->leave_return_ask_on()){
                $range=ReturnRules::backRange((string)($r->start_date??''),(string)($r->end_date??''),$today);
                if(!$range || (string)$r->status!=='Approved' || !in_array(strtolower(trim((string)($r->cancellation_status??''))),ReturnRules::ASK_AGAIN,true))return null;
                if($this->leave_days_from((int)$r->id,$range['min'])<1 && $this->leave_days_from((int)$r->id,'0000-00-00')>0)return null;   // no leave day left
                // "All of it" = back on the first day; the other option starts the day after it (or today once it has started).
                $next=gmdate('Y-m-d',strtotime((string)$r->start_date.' +1 day'));
                $min=$range['whole']?($next<=$range['max']?($next>$today?$next:$today):''):$range['min'];
                return ['whole'=>$range['whole'],'min'=>$min,'max'=>$range['max'],'start'=>(string)$r->start_date,'days'=>(float)$r->requested_days,'again'=>true];
            }
            $first=CancellationRules::firstBackDay($r->start_date??null,$r->end_date??null,$today);
            $back=$first!==null && CancellationRules::checkChange((string)$r->status,$r->cancellation_status??null,$r->start_date??null,$r->end_date??null,$today,$first)===null;
            if(!$s['cancellable'] && !$back)return null;
            return ['whole'=>(bool)$s['cancellable'],'min'=>$back?$first:'','max'=>(string)$r->end_date,'start'=>(string)$r->start_date,'days'=>(float)$r->requested_days];
        }

    /** The employee withdraws a leave still waiting (My requests): its days are no longer reserved. @return true|string */
    /**
     * The employee withdraws a cancellation still waiting (My requests, 3.31.158): the leave stays as it was. A leave has one
     * cancellation (its approval exists once), so it cannot be asked again. @return true|string
     */
    private function leave_cancel_withdraw($id,$employee_id){
            return $this->services()->leaveReturns()->withdrawCancellation((int)$id,(int)$employee_id);
        }

    private function leave_withdraw($id,$employee_id){
            global $wpdb;
            $save=$this->services()->wholeSave();$on=$save->connection();
            $r=$this->leave_request_row((int)$id,$wpdb->prepare("AND r.status='Pending' AND r.employee_id=%d",(int)$employee_id));
            if(!$r)return $save->same($on)?'done':'save';
            $bal=$this->leave_request_balance($r);$now=current_time('mysql');
            if((int)$r->deduct_balance && !$bal)return 'save';   // its days would stay reserved
            $done=$this->leave_transaction_result(function()use($wpdb,$r,$bal,$now){
                $this->services()->wholeSave()->about('leave_request',(int)$r->id);
                $ok=$wpdb->update($wpdb->prefix.'ews_leave_requests',['status'=>'Cancelled','cancelled_by'=>get_current_user_id(),'cancelled_at'=>$now],['id'=>(int)$r->id,'status'=>'Pending'],['%s','%d','%s'],['%d','%s']);
                if($ok!==1)return 'done';
                if((int)$r->deduct_balance && $bal && $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}ews_leave_balances SET pending=GREATEST(0,pending-%f),updated_at=%s WHERE id=%d",$r->requested_days,$now,$bal->id))===false)return 'save';
                return $this->approval_close('vacation','leave',(int)$r->id)?true:'save';
            },null,$on);
            if($done!==true)return $done;
            $this->audit('leave_withdrawn','leave_request',(int)$r->id,$r->type_name.' '.$r->start_date.' – '.$r->end_date);
            return true;
        }
}
