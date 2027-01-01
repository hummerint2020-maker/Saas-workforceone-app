<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Attendance\AttendanceCommand;
use WorkforceOne\Attendance\AttendanceContext;
use WorkforceOne\Attendance\AttendanceResult;
use WorkforceOne\Attendance\AttendanceService;
use WorkforceOne\Attendance\LocationAssessment;
use WorkforceOne\Attendance\SignInRules;

trait EWS_Attendance_Trait {

    /**
     * The device location a form posted (hidden fields filled by the browser's geolocation):
     * [latitude, longitude, accuracy in metres, timestamp in ms], null where missing.
     * @return array{0:?float,1:?float,2:?float,3:?int}
     */
    private function posted_device_location(){
            $num=function($k){return isset($_POST[$k])&&is_numeric($_POST[$k])?$_POST[$k]:null;}; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- the callers check the nonce; only a number is kept
            $lat=$num('latitude');$lng=$num('longitude');$acc=$num('accuracy');$ts=$num('location_timestamp');
            return [$lat!==null?(float)$lat:null,$lng!==null?(float)$lng:null,$acc!==null?(float)$acc:null,$ts!==null?(int)$ts:null];
        }

    /** The time-log table's name as the plugin object has it (for the layered Store, 3.31.136). */
    private function time_logs_table_name(){ return (string)$this->time_logs; }

    /** The employee's last Sign In / Out that had coordinates (for the impossible-movement check). */
    private function last_device_location($employee_id){
            return $this->services()->attendanceLog()->lastDeviceLocation((int)$employee_id);
        }

    /**
     * The day the employee's current shift belongs to (src/Attendance/ShiftDay.php): today, or, for an
     * overnight shift after midnight (or still open after its end), the day it started. Sign In / Out,
     * breaks and the Sign In page all use it.
     */
    private function attendance_day($eid,$at=null){
            // $at (3.31.183, offline mode): a site-local timestamp to decide for instead of now; null keeps today's behaviour exactly.
            $eid=(int)$eid;$today=$at===null?current_time('Y-m-d'):gmdate('Y-m-d',(int)$at);$hm=$at===null?current_time('H:i'):gmdate('H:i',(int)$at);
            static $cache=[];
            $key=$eid.'|'.$today.'|'.$hm;
            if(isset($cache[$key]))return $cache[$key];
            $h=$at===null?$this->working_hours($eid):$this->working_hours($eid,$today);
            // Ramadan working hours (3.31.186): the night before its first day or after its last, yesterday's own hours decide.
            if($eid&&$this->ramadan_boundary($today)){
                $yesterday=gmdate('Y-m-d',strtotime($today.' -1 day'));
                $y=$this->working_hours($eid,$yesterday);
                if([$y['start'],$y['end'],(int)$y['overnight']]!==[$h['start'],$h['end'],(int)$h['overnight']]){
                    $y_over=!empty($y['overnight'])&&$y['start']>$y['end'];
                    $open=$y_over&&$this->services()->attendanceLog()->shiftOpenOn($eid,$yesterday)&&!$this->opened_early($eid,$at);
                    return $cache[$key]=\WorkforceOne\Attendance\ShiftDay::resolveAcross($today,$hm,['start'=>(string)$y['start'],'end'=>(string)$y['end'],'overnight'=>$y_over],['start'=>(string)$h['start'],'end'=>(string)$h['end'],'overnight'=>!empty($h['overnight'])],$open);
                }
            }
            $overnight=!empty($h['overnight']) && $h['start']>$h['end'];
            $open=false;
            if($overnight && $eid){
                $yesterday=gmdate('Y-m-d',strtotime($today.' -1 day'));
                $open=$this->services()->attendanceLog()->shiftOpenOn($eid,$yesterday)&&!$this->opened_early($eid,$at);
            }
            return $cache[$key]=\WorkforceOne\Attendance\ShiftDay::resolve($today,$hm,(string)$h['start'],(string)$h['end'],$overnight,$open);
        }

    private function today_events($eid,$at=null){
            $day=$this->attendance_day($eid,$at);
            return $this->services()->attendanceLog()->todayEvents((int)$eid,(string)$day);
        }

    public function time_event(){
            if(!is_user_logged_in())wp_die('Please log in.');
            $type=sanitize_key($_POST['event_type']??'');
            if(!in_array($type,['sign_in','sign_out'],true))wp_die('Invalid event.');
            check_admin_referer('ews_time_event_'.$type);
            $this->record_time_event($type,['face_ok'=>$this->face_consume_token(wp_unslash($_POST['face_token']??''))]); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a token compared with the stored one
        }

    /*
     * Shared Sign In / Sign Out recorder for the Web forms: an adapter over AttendanceService
     * (src/Attendance/AttendanceService.php), which decides and records. Callers are responsible for
     * their own nonce check. $ctx:
     *   face_ok     bool  A server-issued face token was consumed for this request.
     *   qr_kiosk    obj   Kiosk row validated from a dynamic QR (QR Sign-In only).
     *   qr_location obj   Work location of that kiosk; the employee's own GPS must be inside it.
     * Ends with a redirect carrying the same messages as before 3.31.46.
     */
    private function record_time_event($type,$ctx=[]){
            $cmd=new AttendanceCommand($type==='sign_out'?AttendanceCommand::SIGN_OUT:AttendanceCommand::SIGN_IN);
            [$cmd->latitude,$cmd->longitude,$cmd->accuracy,$cmd->locationTimestampMs]=$this->posted_device_location();
            $cmd->faceOk=!empty($ctx['face_ok']);
            if(!empty($ctx['qr_kiosk']))$cmd->qrKiosk=['id'=>(int)$ctx['qr_kiosk']->id];
            if(!empty($ctx['qr_location'])){$l=$ctx['qr_location'];$cmd->qrLocation=['id'=>(int)$l->id,'name'=>(string)$l->name,'latitude'=>$l->latitude,'longitude'=>$l->longitude,'radius'=>$l->radius];}
            $r=$this->attendance_service()->record($cmd);
            if(!$r->ok){
                $message=$this->attendance_error_message($r,$cmd->type);
                $this->evidence_refused($cmd->type,$cmd,$r,$message);   // kept with its reason when turned on (3.31.92)
                $this->redirect(['ews_view'=>'time']+$this->flash_args('time_error',$message));return;
            }
            // The photo of the face check that allowed it, when kept (3.31.92).
            $photo=$cmd->faceOk?$this->face_photo_take():null;
            if($photo && !empty($r->details['event_id']))$this->services()->timeLogStore()->setPhoto((int)$r->details['event_id'],(string)$photo);
            $type=$cmd->type;$classification=(string)($r->details['classification']??'');
            $success=$type==='sign_in'&&$classification==='Late Arrival'?__('Late Arrival recorded successfully.','workforce-one'):($type==='sign_out'?__('Sign Out recorded successfully.','workforce-one'):__('Sign In recorded successfully.','workforce-one'));
            // At another of their branches than the one planned for today (3.31.72): say so; the manager sees it too.
            if(($r->details['branch_flag']??'')===\WorkforceOne\Attendance\BranchRules::OTHER){$l=$this->branch_locations()[(int)($r->details['branch_id']??0)]??null;if($l)$success.=' '.sprintf(/* translators: %s: branch */__('You were at %s, not the branch planned for today; your manager will see this.','workforce-one'),(string)$l->name);}
            $this->redirect(['ews_view'=>'time']+$this->flash_args('time_success',$success));
        }

    /** The Web message for an AttendanceService failure on Sign In / Sign Out (the texts of 3.31.45). */
    private function attendance_error_message(AttendanceResult $r,$type){
            $d=$r->details;
            switch($r->code){
                case AttendanceResult::ATTENDANCE_DISABLED: return __('Attendance tracking is disabled for your employee profile.','workforce-one');
                case AttendanceResult::SUBSCRIPTION: return $this->license_closed_text($this->license_mode());
                case LocationAssessment::QR_KIOSK_NO_COORDS: return __('This Kiosk location has no coordinates configured. Please contact your administrator.','workforce-one');
                case LocationAssessment::QR_LOCATION_REQUIRED: return __('Location access is required for QR Sign In. Please allow Location Services and try again.','workforce-one');
                case LocationAssessment::QR_OUTSIDE: return sprintf(/* translators: 1: work location name, 2: distance */__('You must be at %1$s to use QR Sign In. Distance: %2$s','workforce-one'),(string)($d['location_name']??''),$this->format_distance($d['distance']??null));
                case AttendanceResult::OUTSIDE_LOCATION: return sprintf(/* translators: %s: distance */__('You are outside your assigned work location. Distance: %s','workforce-one'),$this->format_distance($d['distance']??null));
                case AttendanceResult::SAVE_FAILED: return $type==='sign_out'?__('Unable to record Sign Out. Please contact the administrator.','workforce-one'):__('Unable to record Sign In. Please contact the administrator.','workforce-one');
            }
            $emp=!empty($d['employee_id'])?(object)['id'=>(int)$d['employee_id']]:null;
            return $this->sign_in_rule_message($r->code,$emp,$d['bounds']??null);
        }

    /** Sign In of the coming shift is open already, before its start (3.31.225): a night shift still open from yesterday no longer holds the page. */
    private function opened_early($eid,$at=null){
            $b=$this->sign_in_window_bounds((int)$eid,$at);$now=$at===null?current_time('timestamp'):(int)$at;
            if($b['opens']>=$b['start'] || $now<$b['opens'] || $now>=$b['start'])return false;
            // Only when they have something to sign in to: on a day off yesterday's Sign Out stays there until the start, as before.
            $day=gmdate('Y-m-d',$b['start']);$row=$this->services()->scheduleDays()->day((int)$eid,$day);
            return $row && $this->schedule_type_requires_sign_in($row->status) && !$this->company_leave_dates($day,$day);
        }

    /** Attendance decisions for this request (Sign In / Out, breaks); see AttendanceContext for what it may touch. */
    private function attendance_service(){
            return $this->services()->attendance($this->attendance_site());
        }

    /**
     * The same context as attendance_site(), deciding for a past moment instead of now (offline mode, 3.31.183): $local is the
     * site-local timestamp of the press, $unix its real Unix time. The day, schedule, events, window and clocks are those of that moment.
     */
    private function attendance_site_at($local,$unix){
            $local=(int)$local;$unix=(int)$unix;
            return array_merge($this->attendance_site(),[
                'schedule'=>function($eid)use($local){return $this->today_schedule_for_employee($eid,$local);},
                'events'=>function($eid)use($local){return $this->today_events($eid,$local);},
                'attendanceDay'=>function($eid)use($local){return $this->attendance_day($eid,$local);},
                'windowOpen'=>function($eid)use($local){return $this->sign_in_window_open($eid,$local);},
                'windowBounds'=>function($eid)use($local){return $this->sign_in_window_bounds($eid,$local);},
                'localTime'=>function()use($local){return $local;},
                'localMysql'=>function()use($local){return gmdate('Y-m-d H:i:s',$local);},
                'unixTime'=>function()use($unix){return $unix;},
                'evaluateAchievements'=>function($eid,$day){$this->achievement_day_corrected($eid,$day);},   // the days after it may be closed already (3.31.216)
            ]);
        }

    /** The context entries that are the plugin's own (who and when, the rules, the clocks, the audit, the break notices); the Stores, the lock and the idempotency keys come from the services (AttendanceContext::assemble). */
    private function attendance_site(){
            return [
                'employee'=>function(){return $this->current_employee();},
                'attendanceEnabled'=>function($eid){return $this->employee_attendance_enabled($eid);},
                'schedule'=>function($eid){return $this->today_schedule_for_employee($eid);},
                'events'=>function($eid){return $this->today_events($eid);},
                'attendanceDay'=>function($eid){return $this->attendance_day($eid);},
                'generalLeave'=>function($day){return (bool)$this->company_leave_dates($day,$day);},
                'requiresSignIn'=>function($status){return $this->schedule_type_requires_sign_in($status);},
                'requiresLocation'=>function($status){return $this->schedule_type_requires_location($status);},
                'faceRequired'=>function(){return $this->face_signin_enabled();},
                'windowOpen'=>function($eid){return $this->sign_in_window_open($eid);},
                'windowBounds'=>function($eid){return $this->sign_in_window_bounds($eid);},
                'classify'=>function($at,$eid){return $this->sign_in_classification($at,$eid);},
                'assignedLocation'=>function($eid){return $this->ews_v321_employee_location($eid);},
                'branches'=>function($eid){return $this->branches_for_sign_in($eid);},
                'defaultSite'=>function(){return [$this->option('ews_location_latitude'),$this->option('ews_location_longitude'),(float)$this->option('ews_location_radius')];},
                'lastDeviceLocation'=>function($eid){return $this->last_device_location($eid);},
                'localTime'=>function(){return current_time('timestamp');},
                'localMysql'=>function(){return current_time('mysql');},
                'unixTime'=>function(){return time();},
                'evaluateAchievements'=>function($eid,$day){$this->achievement_evaluate_attendance($eid,$day);},
                'audit'=>function($action,$entity,$id,$details){$this->audit($action,$entity,$id,$details);},
                'currentUserId'=>function(){return get_current_user_id();},
                'clientIp'=>function(){return isset($_SERVER['REMOTE_ADDR'])?sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])):'';},
                'breakEnabled'=>function(){return $this->break_enabled();},
                'openBreak'=>function($eid){return $this->break_open_session($eid);},
                'breakRemaining'=>function($eid){return $this->break_remaining($eid);},
                'scheduleBreakEvents'=>function($id){$this->break_schedule_events($id);},
                'breakEnded'=>function($emp,$id,$minutes){$this->break_notify_ended($emp,$id,$minutes);},
            ];
        }

    /**
     * Serialises attendance writes of one employee across requests (the EmployeeLock port: MySQL / MariaDB GET_LOCK, named per site and
     * employee). Waits up to $wait seconds. Where it is not available (SQLite, some clusters) the request goes on unlocked and
     * AttendanceService's check after the insert keeps the first row only.
     */
    private function attendance_lock($employee_id,$wait=5){
            return $this->services()->employeeLock()->lock((int)$employee_id,(int)$wait);
        }

    private function attendance_unlock($employee_id){
            $this->services()->employeeLock()->unlock((int)$employee_id);
        }

    /**
     * Runs $fn holding a named lock (3.31.90), so two requests touching the same money (a payout and a
     * change approval, two payouts) never interleave: each reads the data after the other committed.
     * GET_LOCK as attendance_lock(); where it is not available (SQLite) $fn runs unlocked. Returns
     * $fn's result, or $busy when the lock could not be taken in $wait seconds.
     */
    private function ews_with_lock($scope,callable $fn,$busy=null,$wait=10){
            global $wpdb;
            $name='wfo_'.substr(md5((defined('DB_NAME')?DB_NAME:'').'|'.$wpdb->prefix),0,12).'_'.substr(preg_replace('/[^a-z0-9_]/','',strtolower((string)$scope)),0,40);
            $supported=!(defined('DB_ENGINE') && DB_ENGINE==='sqlite');
            if($supported){
                $prev=$wpdb->suppress_errors(true);
                $got=$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,%d)',$name,(int)$wait));
                $wpdb->suppress_errors($prev);
                if((string)$got!=='1' && ($got!==null || $this->ews_lock_refused()))return $busy;
            }
            try{ return $fn(); }
            finally{
                if($supported){$prev=$wpdb->suppress_errors(true);$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$name));$wpdb->suppress_errors($prev);}
            }
        }

    /**
     * GET_LOCK gave no answer because the server stopped waiting (its own limit for a statement: MariaDB 1969, MySQL 3024; interrupted 1317; a deadlock of locks, MySQL 3058, MariaDB 1213):
     * the lock is someone else's. A server that has no such locks is another thing: there the work goes on without one, as always (3.31.231).
     */
    private function ews_lock_refused(){
            global $wpdb;$dbh=$wpdb->__get('dbh');
            try{ return $dbh instanceof \mysqli && in_array(mysqli_errno($dbh),[1969,3024,1317,3058,1213],true); }
            catch(\Error $e){ return false; }
        }

    /** Employee-facing text for a SignInRules result. */
    private function sign_in_rule_message($rule,$emp,$bounds){
            switch($rule){
                case SignInRules::NO_EMPLOYEE: return __('Your WordPress account is not linked to an active employee.','workforce-one');
                case SignInRules::FACE_REQUIRED: return __('Face verification is required before Sign In. Please complete Face Verification and try again.','workforce-one');
                case SignInRules::GENERAL_LEAVE: return __('Today is a General Leave day. Sign In is not required.','workforce-one');
                case SignInRules::NOT_WORKING_DAY: return __('Today is not a working day for you.','workforce-one');
                case SignInRules::TOO_EARLY:
                    if(!empty($bounds['opens']) && $bounds['opens']<$bounds['start'])return sprintf(/* translators: 1: when Sign In opens, 2: start of the working hours */__('Sign In is not available yet. It opens at %1$s, and your working hours start at %2$s.','workforce-one'),date_i18n('g:i A',$bounds['opens']),date_i18n('g:i A',$bounds['start']));
                    return sprintf(/* translators: %s: start time */__('Sign In is not available yet. Your working hours start at %s.','workforce-one'),date_i18n('g:i A',$bounds['start']));
                case SignInRules::TOO_LATE:
                    $h=$this->working_hours($emp->id);
                    return sprintf(/* translators: %s: cutoff time */__('Sign In is no longer available. The Sign In cutoff was %s.','workforce-one'),$bounds['cutoff']?date_i18n('g:i A',$bounds['cutoff']):$this->format_time_label($h['end']));
                case SignInRules::ALREADY_SIGNED_IN: return __('You have already signed in today.','workforce-one');
                case SignInRules::ON_BREAK: return __('Please Resume Work before signing out.','workforce-one');
                case SignInRules::NOT_SIGNED_IN: return __('You cannot sign out before signing in.','workforce-one');
                case SignInRules::ALREADY_SIGNED_OUT: return __('You have already signed out today.','workforce-one');
            }
            return __('Unable to record this action.','workforce-one');
        }

    public function att_grid_save(){
            if(!$this->can('ews_manage_attendance')) wp_die('Access denied');
            check_admin_referer('ews31_att_grid_save');
            global $wpdb;
            $week=sanitize_text_field(wp_unslash($_POST['week']??current_time('Y-m-d')));
            $t=strtotime($week);
            if(!$t)wp_die('Invalid week.');
            [$dates,$sun]=$this->week_dates_configured($week);
            if(!$dates)wp_die('No working days are configured.');
            $saved=0;$skipped=0;$invalid=0;$conflicts=0;$locked=0;$paused=0;$on_leave=[];

            /*
             * The Attendance grid now submits only cells that the current
             * browser actually changed. Each change also carries the value
             * that was present when the grid was loaded. The save helper uses
             * that value as a concurrency guard so a stale browser cannot
             * silently overwrite another manager's newer change.
             *
             * Keep the legacy full-grid path below as a no-JavaScript fallback.
             */
            $changes_raw=isset($_POST['att_changes_json'])?wp_unslash($_POST['att_changes_json']):''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, each change is validated below
            $changes=[];
            $use_concurrent_grid=($changes_raw!=='');
            if($use_concurrent_grid){
                $decoded=json_decode($changes_raw,true);
                if(!is_array($decoded)){
                    wp_die('Invalid attendance changes payload.');
                }
                $changes=$decoded;
                // Leave return (3.31.161): the days of an approved leave are not changed here, not even with the week-lock override.
                $held=$this->leave_held_days(array_map(function($c){return is_array($c)?absint($c['employee']??0):0;},$changes),$dates[0],$dates[count($dates)-1]);

                $statuses=$this->statuses();
                foreach($changes as $change){
                    if(!is_array($change)){
                        $invalid++;
                        continue;
                    }

                    $eid=absint($change['employee']??0);
                    $day_index=isset($change['day'])?absint($change['day']):9999;
                    $status=sanitize_text_field($change['status']??'');
                    $has_original=array_key_exists('original',$change);
                    $original=$has_original && $change['original']!==null
                        ?sanitize_text_field($change['original'])
                        :null;

                    if(!$eid || !isset($dates[$day_index]) || !$has_original){
                        $invalid++;
                        continue;
                    }

                    /*
                     * "Not Set" / empty means no schedule change. The grid has
                     * always treated empty cells as unchanged, so preserve that
                     * behavior rather than introducing a destructive clear.
                     */
                    if($status==='' || $status==='Not Set'){
                        $skipped++;
                        continue;
                    }

                    if(!in_array($status,$statuses,true)){
                        $invalid++;
                        continue;
                    }

                    $exists=$this->people_active_id($eid);
                    if($exists && !$this->employee_attendance_enabled($eid)){$invalid++;continue;}
                    if($exists && !$this->department_scope_allows_employee($eid)){$invalid++;continue;}
                    if(!$exists){
                        $invalid++;
                        continue;
                    }

                    $date=$dates[$day_index];
                    // Week lock (3.31.121): a final week is not changed, except by "Edit a locked week" (audited).
                    $lock=$this->week_lock_refusal($date);
                    if($lock==='locked'){$locked++;continue;}
                    if(isset($held[$eid][$date])){$on_leave[]=$eid.' '.$date;continue;}
                    if($this->license_plan_refusal($eid,$date,$status,$original)!==''){$paused++;continue;}   // limited mode plans from today on, never a leave (3.32.5); a wrong $original is a conflict below
                    $result=$this->save_att_if_unchanged($eid,$date,$status,$original);

                    if(!empty($result['conflict'])){
                        $conflicts++;
                        continue;
                    }
                    if(empty($result['ok'])){
                        $invalid++;
                        continue;
                    }
                    // "By the schedule" (3.31.72): the day's branch, one of the employee's that this manager may plan.
                    $moved=array_key_exists('branch',$change)&&$this->branch_plan_day($eid,$date,$status,absint($change['branch']));
                    // A final day whose branch alone changed (3.31.175, G1): recorded while AI on reports asks about the schedule.
                    if($moved&&$lock==='override'&&empty($result['changed'])&&$this->week_lock_changes_on())$this->week_lock_audit_edit($eid,$date,'branch',$status,$status);

                    $saved++;
                    if(!empty($result['id']) && !empty($result['changed'])){
                        $old_value=array_key_exists('old_status',$result) && $result['old_status']!==null
                            ?(string)$result['old_status']
                            :'Not Set';
                        $this->audit(
                            'attendance_grid',
                            'schedule',
                            (int)$result['id'],
                            $date.' | Old: '.$old_value.' | New: '.$status
                        );
                        if($lock==='override')$this->week_lock_audit_edit($eid,$date,'grid',$old_value,$status);
                    }
                }
            }else{
                /*
                 * Legacy fallback for clients without the new JS payload.
                 * Modern Attendance pages always use the concurrent path.
                 */
                $grid=wp_unslash($_POST['att']??[]);   // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each cell is sanitized below: statuses with sanitize_text_field and the list, notes with sanitize_textarea_field (keeps their line breaks)
                if(!is_array($grid))$grid=[];
                /*
                 * Desktop and mobile render the same schedule twice in one form.
                 * On desktop, the mobile copy is hidden and contains the OLD values;
                 * never let it overwrite desktop edits. On mobile, the JS syncs the
                 * visible mobile values into att[...] before submit.
                 */
                if('mobile'===sanitize_key(wp_unslash($_POST['attendance_client']??'desktop'))){
                    $mobile_grid=wp_unslash($_POST['mobile_att']??[]);   // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each cell is sanitized below: statuses with sanitize_text_field and the list, notes with sanitize_textarea_field (keeps their line breaks)
                    if(is_array($mobile_grid)){
                        foreach($mobile_grid as $eid=>$days){
                            if(!isset($grid[$eid])||!is_array($grid[$eid]))$grid[$eid]=[];
                            if(is_array($days)){
                                foreach($days as $i=>$value)$grid[$eid][$i]=$value;
                            }
                        }
                    }
                }
                $statuses=$this->statuses();
                $held=$this->leave_held_days(array_map('absint',array_keys($grid)),$dates[0],$dates[count($dates)-1]);   // Leave return (3.31.161)
                foreach($grid as $eid=>$days){
                    $eid=absint($eid);
                    if(!$eid||!is_array($days))continue;
                    $exists=$this->people_active_id($eid);
                    if(!$exists || !$this->employee_attendance_enabled($eid) || !$this->department_scope_allows_employee($eid)){$invalid++;continue;}
                    foreach($dates as $i=>$date){
                        $status=sanitize_text_field($days[$i]??'');
                        if($status===''||$status==='Not Set'){ $skipped++; continue; }
                        if(!in_array($status,$statuses,true)){ $invalid++; continue; }
                        $note=sanitize_textarea_field($days['note_'.$i]??'');
                        $old_status=$wpdb->get_var($wpdb->prepare("SELECT status FROM %i WHERE employee_id=%d AND work_date=%s LIMIT 1",$this->schedule,$eid,$date));
                        // The fallback sends every day: an unchanged day of a final week is left alone (not even its note), a changed one refused.
                        $lock=$this->week_lock_refusal($date);
                        if($lock==='locked'){if($old_status!==$status)$locked++;continue;}
                        if(isset($held[$eid][$date])){if($old_status!==$status)$on_leave[]=$eid.' '.$date;continue;}   // the whole day is left alone
                        if($this->license_plan_refusal($eid,$date,$status,$old_status)!==''){if($old_status!==$status)$paused++;continue;}   // limited mode (3.32.5)
                        $id=$this->save_att($eid,$date,$status,$note);
                        if($id && $old_status!==$status){
                            $old_value=$old_status!==null?(string)$old_status:'Not Set';
                            $saved++;
                            $this->audit('attendance_grid','schedule',$id,$date.' | Old: '.$old_value.' | New: '.$status);
                            if($lock==='override')$this->week_lock_audit_edit($eid,$date,'grid',$old_value,$status);
                        }elseif($id){
                            $saved++;
                        }
                    }
                }
            }

            $args=[
                'ews_view'=>'attendance',
                'week'=>$week,
                'grid_saved'=>$saved,
                'grid_skipped'=>$skipped,
                'grid_invalid'=>$invalid
            ];
            if($conflicts>0)$args['grid_conflict']=$conflicts;
            if($locked>0){$args['grid_locked']=$locked;$this->week_lock_audit_refused($locked,'grid');}
            if($on_leave){$args['grid_leave']=count($on_leave);$this->leave_held_audit('grid',$on_leave);}
            if($paused>0)$args['grid_paused']=$paused;
            $this->redirect($args);
        }

    public function att_single(){if(!$this->can('ews_manage_attendance'))wp_die('Access denied');check_admin_referer('ews31_att_single');$eid=absint($_POST['employee_id']??0);$d=sanitize_text_field(wp_unslash($_POST['work_date']??''));$s=sanitize_text_field(wp_unslash($_POST['status']??''));$n=sanitize_textarea_field(wp_unslash($_POST['note']??''));if(!$eid||!$this->valid_date($d)||!in_array($s,$this->statuses(),true))wp_die('Invalid attendance.');if(!$this->employee_attendance_enabled($eid))wp_die('Attendance tracking is disabled for this employee.');if(!$this->department_scope_allows_employee($eid))wp_die('You cannot manage attendance outside your Department.');$lock=$this->week_lock_refusal($d);if($lock==='locked'){$this->week_lock_audit_refused(1,'single');wp_die(esc_html__('This week is final. To change a day, ask HR.','workforce-one'));}if($this->leave_held_days([$eid],$d,$d)){$this->leave_held_audit('single',[$eid.' '.$d]);wp_die(esc_html__('This day is an approved leave. A manager cannot change it; HR records a return from leave.','workforce-one'));}$old=$lock==='override'?$this->schedule_for_employee_date($eid,$d):null;$id=$this->save_att($eid,$d,$s,$n);$this->audit('attendance_single','schedule',$id,$d.' => '.$s);if($lock==='override')$this->week_lock_audit_edit($eid,$d,'single',$old?(string)$old->status:'',$s);$this->redirect(['ews_view'=>'attendance','saved'=>1]);}

    /*
     * Parse and validate an attendance CSV (columns: domain_name, work_date, status, note —
     * the same layout as att_sample()). Every row is returned with valid/error so the preview
     * can show exactly what will be imported; att_import() re-checks permissions per row.
     */
    private function parse_csv($path){
            $max_bytes=2*1024*1024; $max_rows=5000;
            if(!is_readable($path))return ['error'=>'The uploaded file could not be read.'];
            if(filesize($path)>$max_bytes)return ['error'=>'The CSV file is larger than 2 MB. Please split it into smaller files.'];
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reads the uploaded CSV line by line with fgetcsv(); WP_Filesystem has no line reader
            $fh=fopen($path,'r'); if(!$fh)return ['error'=>'The uploaded file could not be read.'];
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- reads the uploaded CSV line by line with fgetcsv(); WP_Filesystem has no line reader
            $first=fgets($fh); if($first===false){fclose($fh);return ['error'=>'The CSV file is empty.'];}
            $first=preg_replace('/^\xEF\xBB\xBF/','',$first);
            // Excel in many locales (including Arabic) saves CSV with ";" as the separator.
            $delim=substr_count($first,';')>substr_count($first,',')?';':',';
            $header=array_map(function($h){return strtolower(trim((string)$h));},str_getcsv($first,$delim));
            $cols=['domain_name'=>array_search('domain_name',$header,true),'work_date'=>array_search('work_date',$header,true),'status'=>array_search('status',$header,true),'note'=>array_search('note',$header,true)];
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- reads the uploaded CSV line by line with fgetcsv(); WP_Filesystem has no line reader
            foreach(['domain_name','work_date','status'] as $req)if($cols[$req]===false){fclose($fh);return ['error'=>'Missing required column "'.$req.'". Download the sample CSV for the expected format.'];}
            global $wpdb;
            $employees=[];
            foreach($this->people_active_list() as $e)$employees[strtolower(trim($e->domain_name))]=$e;
            $statuses=$this->statuses(); $status_lc=[]; foreach($statuses as $s)$status_lc[strtolower($s)]=$s;
            $rows=[]; $line=1; $seen=[];
            while(($r=fgetcsv($fh,0,$delim))!==false){
                $line++;
                if($r===[null]||count(array_filter(array_map('trim',array_map('strval',$r)),'strlen'))===0)continue;
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- reads the uploaded CSV line by line with fgetcsv(); WP_Filesystem has no line reader
                if(count($rows)>=$max_rows){fclose($fh);return ['error'=>'The CSV file has more than '.$max_rows.' rows. Please split it into smaller files.'];}
                $get=function($k)use($r,$cols){return $cols[$k]===false?'':trim((string)($r[$cols[$k]]??''));};
                $domain=sanitize_text_field($get('domain_name')); $raw_date=sanitize_text_field($get('work_date'));
                $raw_status=sanitize_text_field($get('status')); $note=sanitize_textarea_field($get('note'));
                $emp=$employees[strtolower($domain)]??null; $date=$this->normalize_date($raw_date); $status=$status_lc[strtolower($raw_status)]??'';
                $error='';
                if(!$emp)$error='Unknown or inactive employee';
                elseif($date==='')$error='Invalid date (use YYYY-MM-DD)';
                elseif($status==='')$error='Unknown status';
                elseif(!$this->employee_attendance_enabled((int)$emp->id))$error='Attendance tracking is disabled for this employee';
                elseif(!$this->department_scope_allows_employee((int)$emp->id))$error='Employee is outside your Department';
                elseif(isset($seen[$emp->id.'|'.$date]))$error='Duplicate of line '.$seen[$emp->id.'|'.$date];
                elseif($this->week_lock_refusal($date)==='locked')$error=__('The week of this day is final','workforce-one');   // week lock (3.31.121)
                if(!$error)$seen[$emp->id.'|'.$date]=$line;
                $rows[]=['line'=>$line,'domain'=>$domain,'employee'=>$emp?$emp->name:'','eid'=>$emp?(int)$emp->id:0,'date'=>$raw_date,'normalized_date'=>$date,'status'=>$status?:$raw_status,'note'=>$note,'valid'=>$error==='','error'=>$error];
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- reads the uploaded CSV line by line with fgetcsv(); WP_Filesystem has no line reader
            fclose($fh);
            if(!$rows)return ['error'=>'The CSV file has no data rows.'];
            // Leave return (3.31.161): one read for every row's employee and days; an approved leave day is not imported.
            $valid=array_filter($rows,function($x){return $x['valid'];});
            if($valid){
                $ds=array_column($valid,'normalized_date');
                $held=$this->leave_held_days(array_column($valid,'eid'),min($ds),max($ds));
                $was=$this->license_plan_saved($ds);   // limited mode (3.32.5); [] otherwise
                foreach($rows as &$x){
                    if($x['valid']&&$this->license_plan_refusal((int)$x['eid'],$x['normalized_date'],$x['status'],$was[$x['eid']][$x['normalized_date']]??null)!==''){$x['valid']=false;$x['error']=$this->license_plan_text();}
                    if(!$x['valid']||!isset($held[$x['eid']][$x['normalized_date']]))continue;
                    $x['valid']=false;
                    /* translators: %d: leave request number */
                    $x['error']=sprintf(__('Approved leave (#%d): HR records a return from leave','workforce-one'),(int)$held[$x['eid']][$x['normalized_date']]);
                }
                unset($x);
            }
            return ['rows'=>$rows];
        }

    public function att_preview(){if(!$this->can('ews_manage_attendance'))wp_die('Access denied');check_admin_referer('ews31_att_preview');if(empty($_FILES['attendance_csv']['tmp_name']))wp_die('CSV required.');$p=$this->parse_csv($_FILES['attendance_csv']['tmp_name']); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the uploaded file's path; every row is validated
            if(isset($p['error']))wp_die(esc_html($p['error']));$t=wp_generate_uuid4();set_transient('ews31_preview_'.$t.'_'.get_current_user_id(),$p['rows'],15*MINUTE_IN_SECONDS);$this->redirect(['ews_view'=>'attendance','preview'=>$t]);}

    public function att_import(){if(!$this->can('ews_manage_attendance'))wp_die('Access denied');check_admin_referer('ews31_att_import');$this->license_writes_or_die(true);$t=sanitize_text_field(wp_unslash($_POST['token']??''));$rows=get_transient('ews31_preview_'.$t.'_'.get_current_user_id());if(!is_array($rows))wp_die('Preview expired.');$ok=0;$bad=0;$locked=0;$paused=0;$on_leave=[];
            // Leave return (3.31.161): read again, a leave may have been approved since the preview.
            $valid=array_filter($rows,function($x){return !empty($x['valid']);});$ds=array_column($valid,'normalized_date');
            $held=$valid?$this->leave_held_days(array_map('intval',array_column($valid,'eid')),min($ds),max($ds)):[];
            $saved=$this->license_plan_saved($ds);   // limited mode (3.32.5): checked again, the site may have entered it since the preview
            foreach($rows as $r){if(!$r['valid']){$bad++;continue;}if(isset($held[(int)$r['eid']][$r['normalized_date']])){$bad++;$on_leave[]=(int)$r['eid'].' '.$r['normalized_date'];continue;}if(!$this->employee_attendance_enabled((int)$r['eid'])){$bad++;continue;}if(!$this->department_scope_allows_employee((int)$r['eid'])){$bad++;continue;}
            if($this->license_plan_refusal((int)$r['eid'],$r['normalized_date'],$r['status'],$saved[(int)$r['eid']][$r['normalized_date']]??null)!==''){$bad++;$paused++;continue;}
            // Week lock (3.31.121): checked again, the cutoff may have passed since the preview.
            $lock=$this->week_lock_refusal($r['normalized_date']);if($lock==='locked'){$bad++;$locked++;continue;}$was=$lock==='override'?$this->schedule_for_employee_date((int)$r['eid'],$r['normalized_date']):null;
            $this->save_att($r['eid'],$r['normalized_date'],$r['status'],$r['note']);$ok++;if($lock==='override'&&(!$was||(string)$was->status!==(string)$r['status']))$this->week_lock_audit_edit((int)$r['eid'],$r['normalized_date'],'import',$was?(string)$was->status:'',(string)$r['status']);}delete_transient('ews31_preview_'.$t.'_'.get_current_user_id());$this->audit('attendance_bulk_import','schedule',0,'Imported '.$ok.'; Rejected '.$bad);$this->week_lock_audit_refused($locked,'import');$this->leave_held_audit('import',$on_leave);$this->redirect(['ews_view'=>'attendance','imported'=>$ok,'rejected'=>$bad]+($on_leave?['grid_leave'=>count($on_leave)]:[])+($paused?['grid_paused'=>$paused]:[]));}

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a stream (php://temp or php://output) for the download; WP_Filesystem works on whole files and has no streams
    public function att_sample(){if(!$this->can('ews_manage_attendance'))wp_die('Access denied');check_admin_referer('ews31_att_sample');nocache_headers();header('Content-Type:text/csv; charset=utf-8');header('Content-Disposition:attachment; filename=attendance_import_sample.csv');echo "\xEF\xBB\xBF";$o=fopen('php://output','w');fputcsv($o,['domain_name','work_date','status','note']);fputcsv($o,['employee.domain','2026-08-09','Office','Normal attendance']);fputcsv($o,['employee.domain','2026-08-10','WFH','Working from home']);fputcsv($o,['employee02','2026-08-11','Vacation','Annual leave']);fclose($o);exit;}

}
