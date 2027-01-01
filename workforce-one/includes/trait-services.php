<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Approvals\AfterRequest;
use WorkforceOne\Attendance\AttendancePorts;
use WorkforceOne\Attendance\AttendanceSite;
use WorkforceOne\Attendance\Idempotency;
use WorkforceOne\Attendance\SubscriptionGate;
use WorkforceOne\Attendance\CorrectionApprovals;
use WorkforceOne\Attendance\CorrectionDecider;
use WorkforceOne\Attendance\CorrectionFiles;
use WorkforceOne\Attendance\CorrectionNotices;
use WorkforceOne\Attendance\CorrectionPorts;
use WorkforceOne\Attendance\CorrectionSite;
use WorkforceOne\Attendance\EvidenceSite;
use WorkforceOne\Attendance\ManualRecordSite;
use WorkforceOne\Approvals\ApprovalDirectory;
use WorkforceOne\Approvals\ApprovalNotifier;
use WorkforceOne\Approvals\ApprovalPolicy;
use WorkforceOne\Approvals\ApprovalPorts;
use WorkforceOne\Approvals\DeadlineNotifier;
use WorkforceOne\Approvals\LeaveFacts;
use WorkforceOne\Approvals\SubstituteNotifier;
use WorkforceOne\Approvals\SubstitutePolicy;
use WorkforceOne\Approvals\SubstitutePorts;
use WorkforceOne\Platform\AuditLog;
use WorkforceOne\Platform\Clock;
use WorkforceOne\Platform\OnceClaim;
use WorkforceOne\People\Actor;
use WorkforceOne\People\AppSessions;
use WorkforceOne\People\EmployeeChanged;
use WorkforceOne\People\OpenAdvances;
use WorkforceOne\People\OrgApprovals;
use WorkforceOne\People\OrgClock;
use WorkforceOne\People\OrgFeature;
use WorkforceOne\People\PeoplePorts;
use WorkforceOne\People\Seats;
use WorkforceOne\People\ShiftHistory;
use WorkforceOne\People\WpUsers;
use WorkforceOne\Platform\Permissions;
use WorkforceOne\Platform\Services;
use WorkforceOne\Platform\Transaction;
use WorkforceOne\Schedule\ScheduleNotifier;

/**
 * The layered modules' services (3.31.127, docs/tasks/layered-modules.md): one container per site (table prefix), and the
 * adapters through which the services reach the rest of the plugin (the Audit Log, the clock, People, notifications).
 * The adapters are the only code here: the services never see this object, only the closures below.
 */
trait EWS_Services_Trait {

    /** @var array<string,\WorkforceOne\Platform\Services> by table prefix */
    private $ews_services = [];

    private function services(): Services {
        global $wpdb;
        $site=$wpdb->prefix;
        if(!isset($this->ews_services[$site]))$this->ews_services[$site]=$this->services_build($wpdb);
        return $this->ews_services[$site];
    }

    private function services_build(\wpdb $db): Services {
        $audit=function($a,$e,$id,$d){$this->audit($a,$e,$id,$d);};
        $day_changed=function($uid,$date,$status,$id){
            $label=date_i18n('l, d M Y',strtotime($date));
            /* translators: 1: day, 2: the new schedule (Office, WFH, …) */
            $this->notify($uid,'schedule',__('Schedule Updated','workforce-one'),sprintf(__('Your schedule for <strong>%1$s</strong> is now <strong>%2$s</strong>.','workforce-one'),esc_html($label),esc_html($status)),
                ['type'=>'info','entity_id'=>(int)$id,'url'=>add_query_arg('ews_view','schedule',$this->app_home_url())]);
        };
        $week_final=function($uid,$days,$link){
            $parts=[];
            foreach($days as $d=>$st)$parts[]=date_i18n('D',strtotime($d)).' '.$st;
            $this->notify($uid,'schedule',__('Next week\'s schedule is final','workforce-one'),implode(' · ',$parts),['url'=>$link,'entity'=>'week_lock']);
        };
        // The schedule planner's Apply (3.31.170): one message per person with their week (owner, decision 9).
        $week_planned=function($uid,$days){
            $parts=[];
            foreach($days as $d=>$st)$parts[]=date_i18n('D d M',strtotime($d)).': '.$st;
            $this->notify($uid,'schedule',__('Your schedule is ready','workforce-one'),esc_html(implode(' · ',$parts)),
                ['type'=>'info','entity'=>'schedule_planner','url'=>add_query_arg('ews_view','schedule',$this->app_home_url())]);
        };
        $reassign=function($employee,$from,$to,&$pending){return $this->approval_reassign_supervisor($employee,$from,$to,$pending);};
        $tell_manager=function($employee,$to,$pending){$this->approval_reassign_notify($employee,$to,$pending);};
        // An employee's account or status may make a waiting substitute able to take what waits (3.31.151): the next page load syncs.
        $employee_changed=function($employee,$wp_user){$this->invalidate_employee_runtime_cache($employee,$wp_user);$this->substitutes_due_now();};
        $shift_add=function($employee,$shift,$date){return $this->shift_period_add($employee,$shift,$date,'',false);};
        $revoke_sessions=function($wp_user,$reason){$this->api_revoke_user_sessions($wp_user,$reason);};
        $site_has_user=function($wp_user){return $this->site_has_user($wp_user);};   // a network: only this site's users (3.31.147)
        $role_names=array_map(static function($r){return (string)$r['name'];},$this->role_defs());   // what archiving says about them (3.31.230)
        $access_mark=function($wp_user,$ended){return $this->access_mark($wp_user,$ended);};
        $access_back=function($wp_user){return $this->access_restore($wp_user);};
        $advances_on=function(){return $this->advances_enabled();};
        $advance_left=function($employee){return $this->advance_left_for($employee);};
        $seat_within=function($key,$adding,$write){ return $this->license_seat_within($key,$adding,$write); };   // licensing, phase 5 (3.31.198)
        $org_on=function(){return $this->org_enabled();};
        $title_required=function(){return $this->org_title_required();};
        return new Services($db,['schedule'=>$this->schedule_table_name(),'employees'=>$this->employees,'time_logs'=>$this->time_logs_table_name()],
            new class($audit) implements AuditLog {
                private $f;
                public function __construct(callable $f){ $this->f=$f; }
                public function record(string $action,string $entity,int $entityId,string $details): void { ($this->f)($action,$entity,$entityId,$details); }
            },
            new class implements Clock {
                public function now(): string { return current_time('mysql'); }
            },
            new PeoplePorts(self::people_memo(),
                new class implements OrgClock {
                    public function now(): string { return current_time('mysql'); }
                    public function today(): string { return current_time('Y-m-d'); }
                    public function timestamp(): int { return (int)current_time('timestamp'); }
                },
                new class implements Actor {
                    public function userId(): int { return get_current_user_id(); }
                },
                new class($reassign,$tell_manager) implements OrgApprovals {
                    private $reassign; private $tell;
                    public function __construct(callable $reassign,callable $tell){ $this->reassign=$reassign; $this->tell=$tell; }
                    public function reassignSupervisor(int $employeeId,int $fromEmployeeId,int $toEmployeeId,int &$pending){ return ($this->reassign)($employeeId,$fromEmployeeId,$toEmployeeId,$pending); }
                    public function tellNewManager(int $employeeId,int $toEmployeeId,int $pending): void { ($this->tell)($employeeId,$toEmployeeId,$pending); }
                },
                new class($employee_changed) implements EmployeeChanged {
                    private $f;
                    public function __construct(callable $f){ $this->f=$f; }
                    public function changed(int $employeeId,int $wpUserId): void { ($this->f)($employeeId,$wpUserId); }
                },
                new class($shift_add) implements ShiftHistory {
                    private $f;
                    public function __construct(callable $f){ $this->f=$f; }
                    public function fromBeginning(int $employeeId,int $shiftId){ return ($this->f)($employeeId,$shiftId,\WorkforceOne\Schedule\ShiftPeriods::BEGINNING); }
                    public function from(int $employeeId,int $shiftId,string $date){ return ($this->f)($employeeId,$shiftId,$date); }
                },
                new class($revoke_sessions) implements AppSessions {
                    private $f;
                    public function __construct(callable $f){ $this->f=$f; }
                    public function revoke(int $wpUserId,string $reason): void { ($this->f)($wpUserId,$reason); }
                },
                new class($advances_on,$advance_left) implements OpenAdvances {
                    private $on; private $left;
                    public function __construct(callable $on,callable $left){ $this->on=$on; $this->left=$left; }
                    public function enabled(): bool { return (bool)($this->on)(); }
                    public function leftFor(int $employeeId): float { return (float)($this->left)($employeeId); }
                },
                new class($site_has_user,$role_names,$access_mark,$access_back) implements WpUsers {
                    private $f; private $names; private $mark; private $back;
                    public function __construct(callable $f,array $names,callable $mark,callable $back){ $this->f=$f; $this->names=$names; $this->mark=$mark; $this->back=$back; }
                    public function exists(int $userId): bool { return get_userdata($userId)!==false && (bool)($this->f)($userId); }
                    public function isAdmin(int $userId): bool { return (bool)user_can($userId,'manage_options'); }
                    public function roles(int $userId): array { $u=get_userdata($userId); return $u?array_values(array_intersect_key($this->names,array_flip((array)$u->roles))):[]; }
                    public function endAccess(int $userId): ?bool { return ($this->mark)($userId,true); }
                    public function restoreAccess(int $userId): bool { return ($this->back)($userId); }
                },
                new class($org_on,$title_required) implements OrgFeature {
                    private $on; private $title;
                    public function __construct(callable $on,callable $title){ $this->on=$on; $this->title=$title; }
                    public function enabled(): bool { return (bool)($this->on)(); }
                    public function titleRequired(): bool { return (bool)($this->title)(); }
                },
                new class($seat_within) implements Seats {
                    private $f;
                    public function __construct(callable $f){ $this->f=$f; }
                    public function within(string $limitKey, int $adding, callable $write){ return ($this->f)($limitKey,$adding,$write); }
                }),
            new class($db) implements OnceClaim {
                private $db;
                public function __construct(\wpdb $db){ $this->db=$db; }
                public function current(string $name): string { return (string)get_option($name,''); }
                public function claim(string $name,string $value): bool {
                    add_option($name,'','','no');
                    $claimed=$this->db->query($this->db->prepare("UPDATE {$this->db->options} SET option_value=%s WHERE option_name=%s AND option_value<>%s",$value,$name,$value));
                    wp_cache_delete($name,'options');
                    return $claimed===1;
                }
            },
            new class($day_changed,$week_final,$week_planned) implements ScheduleNotifier {
                private $changed;private $final;private $planned;
                public function __construct(callable $changed,callable $final,callable $planned){ $this->changed=$changed;$this->final=$final;$this->planned=$planned; }
                public function dayChanged(int $wpUserId,string $date,string $status,int $scheduleId): void { ($this->changed)($wpUserId,$date,$status,$scheduleId); }
                public function weekFinal(int $wpUserId,array $days,string $link): void { ($this->final)($wpUserId,$days,$link); }
                public function weekPlanned(int $wpUserId,array $days): void { ($this->planned)($wpUserId,$days); }
            },
            new class($db) implements Transaction {
                private $db;
                public function __construct(\wpdb $db){ $this->db=$db; }
                public function begin(): bool { return $this->db->query('START TRANSACTION')!==false; }
                public function commit(): bool { return $this->db->query('COMMIT')!==false; }
                public function rollback(): void { $this->db->query('ROLLBACK'); }
            },
            new class implements Permissions {
                public function isAdmin(int $userId): bool { return (bool)user_can($userId,'manage_options'); }
            },
            $this->approval_ports(),$this->substitute_ports(),$this->attendance_ports(),$this->letter_ports(),$this->leave_holiday_ports(),$this->leave_return_ports(),$this->schedule_change_ports(),$this->leave_limit_ports(),
            new \WorkforceOne\Platform\Data\WordPressWholeSave($db,function($uncertain,$entity,$id){$this->connection_lost_audit($uncertain,$entity,$id);}),
            function($table){$this->table_gone_audit($table);});
    }

    /** A table that every site has is not in the database (3.31.231): named once a day, whatever was being done. */
    private function table_gone_audit($table){
        if(get_transient('ews_table_gone')===$table)return;
        set_transient('ews_table_gone',$table,DAY_IN_SECONDS);
        $this->audit('table_gone','settings',0,'The table '.$table.' is missing from the database, with everything that was in it. Until it is restored from a backup, nothing that needs it is saved: closing or reopening a month, its export, an advance, a correction of a closed month. With no backup, or on a site that never had it: deleting the option ews_schema_version makes it again, empty.');
    }

    /**
     * After a save whose connection was lost (3.31.227). Nothing kept: once a day, so a site where it always happens can be told why. $uncertain (COMMIT was sent and its
     * answer lost): every time and with its number, as somebody must look at that one; the daily row never hides it.
     */
    private function connection_lost_audit($uncertain=false,$entity='',$id=0){
        // A setting whose read was lost is remembered as "never saved": with a persistent cache the next try would use its default (3.31.231).
        wp_cache_delete('notoptions','options');
        $ask=' If this comes back every day, ask the host about the database';
        if($uncertain){
            $what=$id?str_replace('_',' ',(string)$entity).' #'.(int)$id:'something';
            $this->audit('connection_lost_uncertain',$entity!==''?(string)$entity:'settings',(int)$id,'The database connection was lost at the very end of saving '.$what.': it may have been saved although the person was told that it was not. Look at it.'.$ask);
            return;
        }
        if(get_transient('ews_connection_lost'))return;
        set_transient('ews_connection_lost',1,DAY_IN_SECONDS);
        $this->audit('connection_lost','settings',0,'Something was not saved (leave, an advance or payroll): the database connection was lost while it was being saved, and nothing of it was kept.'.$ask);
    }

    /**
     * An answer worked out from what was read since $on (3.31.231): when the connection was lost on the way, what was read is not an answer, and it is $failed.
     * @param object|null $on WholeSave::connection() from before the first read @param string $code the answer @return string
     */
    private function save_answer($on,$code,$failed='save'){
        if($code===$failed || $this->services()->wholeSave()->same($on))return $code;
        $this->connection_lost_audit();
        return $failed;
    }

    /** Company holidays charged as leave (3.31.162): what HolidayRefundService reaches in the plugin. */
    private function leave_holiday_ports(): \WorkforceOne\Leave\HolidayRefundPorts {
        $call=function($fn,...$args){return $this->$fn(...$args);};
        return new class($call) implements \WorkforceOne\Leave\HolidayRefundPorts {
            private $call;
            public function __construct(callable $call){ $this->call=$call; }
            public function holidays(string $start,string $end): array { return (array)($this->call)('leave_company_holidays',$start,$end); }
            public function leaveYear(): int { return (int)($this->call)('leave_year'); }
            public function employee(int $employeeId): ?object { $e=($this->call)('people_employee',$employeeId); return is_object($e)?$e:null; }
            public function withEmployeeLock(int $employeeId,callable $fn) { return ($this->call)('ews_with_lock','leave_emp_'.$employeeId,$fn,'busy'); }
            public function balance(object $leave): ?object { $b=($this->call)('leave_request_balance',$leave); return is_object($b)?$b:null; }
            public function restoreDay(object $leaveDay,object $employee,string $now,int $leaveId): bool { return (bool)($this->call)('leave_return_restore_day',$leaveDay,$employee,$now,$leaveId); }
            public function carryTopUp(object $leave,object $balance,float $days,string $now) { return ($this->call)('leave_carry_top_up',$leave,$balance,$days,$now); }
            public function weekLockRecord(int $employeeId,array $days,string $ref): void { ($this->call)('week_lock_record_request',$employeeId,$days,'leave_holiday_refund',$ref); }
            public function notifyGivenBack(int $wpUserId,array $facts,int $leaveId): void {
                ($this->call)('notify',$wpUserId,'leave',__('Leave days given back','workforce-one'),
                    /* translators: 1: number of days, 2: leave type, 3: first day, 4: last day, 5: the company holidays, 6: days the leave counts now */
                    sprintf(__('%1$d day(s) went back to your balance: your %2$s leave (%3$s – %4$s) was charged for company holidays (%5$s). It now counts %6$s day(s).','workforce-one'),
                        (int)$facts['days'],$facts['type'],$facts['start'],$facts['end'],implode(', ',$facts['holidays']),$facts['after']),['entity_id'=>$leaveId]);
            }
            public function actorId(): int { return (int)get_current_user_id(); }
        };
    }

    /** Leave limits (3.31.226): what LimitService reaches in the plugin. */
    private function leave_limit_ports(): \WorkforceOne\Leave\LimitPorts {
        $call=function($fn,...$args){return $this->$fn(...$args);};
        return new class($call) implements \WorkforceOne\Leave\LimitPorts {
            private $call;
            public function __construct(callable $call){ $this->call=$call; }
            public function workingWeekdays(): array { return array_map('intval',(array)($this->call)('working_days')); }
            public function holidays(string $from,string $to): array { return array_map('strval',array_keys((array)($this->call)('leave_company_holidays',$from,$to))); }
            public function holidaysAreFree(): bool { return (bool)($this->call)('leave_holidays_on'); }
            public function today(): string { return (string)current_time('Y-m-d'); }
            public function now(): string { return (string)current_time('mysql'); }
            public function actorId(): int { return (int)get_current_user_id(); }
        };
    }

    /** Leave return (3.31.164): what LeaveReturnService reaches in the plugin, the same functions the trait called before. */
    private function leave_return_ports(): \WorkforceOne\Leave\LeaveReturnPorts {
        $call=function($fn,...$args){return $this->$fn(...$args);};
        return new class($call) implements \WorkforceOne\Leave\LeaveReturnPorts {
            private $call;
            public function __construct(callable $call){ $this->call=$call; }
            public function cancelFromDay(object $leave): ?string { $d=($this->call)('leave_cancel_from_day',$leave); return $d===null?null:(string)$d; }
            public function today(): string { return (string)current_time('Y-m-d'); }
            public function closedMonths(string $from,string $to): ?array { return ($this->call)('payroll_closed_months',$from,$to); }
            public function workingDaysCount(string $start,string $end) { return ($this->call)('vacation_working_days_count',$start,$end); }
            public function balance(object $leave): ?object { $b=($this->call)('leave_request_balance',$leave); return is_object($b)?$b:null; }
            public function substitutesSyncAtShutdown(): void { ($this->call)('substitutes_sync_at_shutdown'); }
            public function followLeaveEnd(int $leaveId,string $start,string $end): bool { return (bool)($this->call)('services')->substitutes()->followLeaveEnd($leaveId,$start,$end); }
            public function weekLockRecord(int $employeeId,array $days,string $source,string $ref): void { ($this->call)('week_lock_record_request',$employeeId,$days,$source,$ref); }
            public function withEmployeeLock(int $employeeId,callable $fn) { return ($this->call)('ews_with_lock','leave_emp_'.$employeeId,$fn,'busy'); }
            public function closeOpenApproval(int $leaveId) { return ($this->call)('approval_close_open','vacation','leave_cancellation',$leaveId,true); }
            public function closeWithdrawnApproval(int $leaveId) { return ($this->call)('approval_close','vacation','leave_cancellation',$leaveId); }
            public function approvalDecided(int $leaveId): bool {
                $ar=($this->call)('approval_find_request','vacation','leave_cancellation',$leaveId);
                return $ar && !\WorkforceOne\Approvals\StateMachine::isWaitingForLevel((string)$ar->status);
            }
            public function startRound(int $leaveId,int $employeeId): ?int {
                $approval=($this->call)('approval_start','vacation','leave_cancellation',$leaveId,$employeeId,['leave_request_id'=>$leaveId],false);
                if(is_wp_error($approval))return null;
                $ar=($this->call)('approval_find_request','vacation','leave_cancellation',$leaveId);
                if(!$ar||(int)$ar->id!==(int)$approval||!\WorkforceOne\Approvals\StateMachine::isWaitingForLevel((string)$ar->status))return null;
                return (int)$approval;
            }
            public function actorId(): int { return (int)get_current_user_id(); }
            public function returnOn(): bool { return (bool)($this->call)('leave_return_on'); }
            public function actorName(): string { return (string)wp_get_current_user()->display_name; }
        };
    }

    /** Schedule change requests (3.31.169): what ScheduleChangeService reaches in the plugin (the words live in trait-schedule-change.php). */
    private function schedule_change_ports(): \WorkforceOne\Schedule\ScheduleChangePorts {
        $call=function($fn,...$args){return $this->$fn(...$args);};
        return new class($call) implements \WorkforceOne\Schedule\ScheduleChangePorts {
            private $call;
            public function __construct(callable $call){ $this->call=$call; }
            public function enabled(): bool { return (bool)($this->call)('sc_enabled'); }
            public function settings(): array { return (array)($this->call)('sc_settings'); }
            public function today(): string { return (string)current_time('Y-m-d'); }
            public function weekFinalFor(string $date): bool { return ($this->call)('week_lock_refusal',$date)==='locked'; }
            public function statusRule(string $status): ?string {
                if($status==='Absent')return 'absent';
                if(!in_array($status,(array)($this->call)('schedule_type_names',true),true))return null;
                return (string)($this->call)('schedule_type_attendance_rule',$status);
            }
            public function inScope(int $employeeId): bool {
                return (bool)($this->call)('people_active_id',$employeeId) && (bool)($this->call)('employee_attendance_enabled',$employeeId) && (bool)($this->call)('department_scope_allows_employee',$employeeId);
            }
            public function activeEmployee(int $employeeId): ?object {
                $e=($this->call)('people_employee',$employeeId,true);
                return is_object($e) && ($this->call)('employee_attendance_enabled',$employeeId)?$e:null;
            }
            public function leaveOn(int $employeeId,string $date): bool { return (bool)($this->call)('leave_overlap',$employeeId,$date,$date); }
            public function hasAttendance(int $employeeId,string $date): bool { return (bool)($this->call)('services')->timeLogStore()->typesOn($employeeId,$date); }
            public function closedMonths(string $from,string $to): ?array { return ($this->call)('payroll_closed_months',$from,$to); }
            public function branchMode(): bool { return (($this->call)('branch_settings')['mode']??'')==='schedule'; }
            public function branchAllowed(int $employeeId,int $locationId,string $status,bool $requester): bool {
                if(!$locationId)return true;
                $mine=array_map('intval',array_merge([($this->call)('branch_main_id',$employeeId)],(array)($this->call)('branch_other_ids',$employeeId)));
                if(!in_array($locationId,$mine,true))return false;
                return !$requester || isset(((array)($this->call)('branch_choices'))[$locationId]);
            }
            public function workflowReady(): bool { return (bool)($this->call)('sc_workflow_ready'); }
            public function startApproval(int $requestId,int $requesterEmployeeId): bool { return !is_wp_error(($this->call)('approval_start','schedule_change','schedule_change',$requestId,$requesterEmployeeId,[],false)); }
            public function findApproval(int $requestId): ?object { $r=($this->call)('approval_find_request','schedule_change','schedule_change',$requestId); return is_object($r)?$r:null; }
            public function levelMoved(int $approvalRequestId,$posted): bool { return (bool)($this->call)('approval_level_moved',$approvalRequestId,$posted); }
            public function canAct(int $approvalRequestId,bool $override): bool { return (bool)($this->call)('approval_can_act',$approvalRequestId) || ($override && current_user_can('manage_options')); }
            public function act(int $approvalRequestId,string $decision,string $note,$posted,bool $override): string {
                $r=($this->call)('approval_act',$approvalRequestId,$decision,$note,false,$override,$posted);
                return is_wp_error($r)?(string)($this->call)('approval_error_code',$r):'';
            }
            public function closeApproval(int $requestId,bool $closed) { return ($this->call)('approval_close_open','schedule_change','schedule_change',$requestId,$closed); }
            public function weekLockRecord(int $employeeId,array $days,string $ref): void { ($this->call)('week_lock_record_request',$employeeId,$days,'schedule_change',$ref); }
            public function notifyApprover(object $request): void { ($this->call)('sc_notify_approver',$request); }
            public function notifyRequester(string $event,object $request,array $detail): void { ($this->call)('sc_notify_requester',$event,$request,$detail); }
            public function notifyApplied(int $employeeId,array $days,int $requestId): void { ($this->call)('sc_notify_employee','applied',$employeeId,$days,$requestId); }
            public function notifyRequested(int $employeeId,array $days,int $requestId): void { ($this->call)('sc_notify_employee','requested',$employeeId,$days,$requestId); }
            public function employeeName(int $employeeId): string { return (string)($this->call)('people_name',$employeeId); }
            public function actorId(): int { return (int)get_current_user_id(); }
        };
    }

    /** The HR letters' ports (HL3): the adapters through which its services reach the site, the approvals engine, notifications, files and Payroll. */
    private function letter_ports(): \WorkforceOne\HrLetters\LetterPorts {
        $call=function($fn,...$args){return $this->$fn(...$args);};
        return new \WorkforceOne\HrLetters\LetterPorts(
            new class($call) implements \WorkforceOne\HrLetters\LetterSite {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function enabled(): bool { return (bool)($this->call)('hr_letters_enabled'); }
                public function requestable(): bool { return (bool)($this->call)('hr_letters_requestable'); }
                public function settings(): array { return (array)($this->call)('hr_letter_settings'); }
                public function types(): array { return (array)($this->call)('hr_letter_types'); }
                public function letterhead(): array { return (array)($this->call)('hr_letter_letterhead'); }
                public function companyFallback(): string { return (string)get_bloginfo('name'); }
                public function currencyCode(): string { return (string)get_option('ews_payroll_currency')?:'EGP'; }
                public function today(): string { return current_time('Y-m-d'); }
                public function markUsed(): void { if(!get_option('ews_hr_letters_ever'))update_option('ews_hr_letters_ever',1,false); }
            },
            new class($call) implements \WorkforceOne\HrLetters\LetterApprovals {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function ensureReady(): bool { return (bool)($this->call)('hr_letter_workflow_ready'); }
                public function start(int $letterId,int $employeeId): bool { return !is_wp_error(($this->call)('approval_start','hr_letter','hr_letter',$letterId,$employeeId,[],false)); }
                public function find(int $letterId): ?object { $r=($this->call)('approval_find_request','hr_letter','hr_letter',$letterId); return is_object($r)?$r:null; }
                public function currentStep(int $approvalRequestId): ?object { $r=($this->call)('approval_current_step',$approvalRequestId); return is_object($r)?$r:null; }
                public function levelMoved(int $approvalRequestId,$posted): bool { return (bool)($this->call)('approval_level_moved',$approvalRequestId,$posted); }
                public function canAct(int $approvalRequestId,bool $override): bool { return (bool)($this->call)('approval_can_act',$approvalRequestId) || ($override && current_user_can('manage_options')); }
                public function act(int $approvalRequestId,string $decision,string $note,$posted,bool $override): string {
                    $r=($this->call)('approval_act',$approvalRequestId,$decision,$note,false,$override,$posted);
                    return is_wp_error($r)?(string)($this->call)('approval_error_code',$r):'';
                }
                public function closeOpen(int $letterId) { return ($this->call)('approval_close_open','hr_letter','hr_letter',$letterId); }
                public function pathNote(int $letterId): string { return (string)(($this->call)('approval_path','hr_letter','hr_letter',$letterId)['note']??''); }
            },
            new class($call) implements \WorkforceOne\HrLetters\LetterNotices {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function decider(object $letter): void { ($this->call)('hr_letter_notify_decider',$letter); }
                public function employee(string $event,object $letter,string $reason=''): void { ($this->call)('hr_letter_notify_employee',$event,$letter,$reason); }
                public function hr(string $event,object $letter): void { ($this->call)('hr_letter_notify_hr',$event,$letter); }
            },
            new class($call) implements \WorkforceOne\HrLetters\LetterFiles {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function font(): string { return (string)($this->call)('hr_letter_font'); }
                public function store(string $bytes,string $extension): string { return (string)($this->call)('hr_letter_store_file',$bytes,$extension); }
                public function uploadPdf($file,int $maxBytes): array { return (array)($this->call)('hr_letter_upload_pdf',$file,$maxBytes); }
                public function read(string $key): ?string { $r=($this->call)('hr_letter_read_file',$key); return is_string($r)?$r:null; }
                public function delete(string $key): void { ($this->call)('hr_letter_delete_file',$key); }
            },
            new class($call) implements \WorkforceOne\HrLetters\LetterSalary {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function on(int $employeeId,string $date): ?array {
                    ($this->call)('ensure_payroll_schema');
                    $r=((array)($this->call)('payroll_rates_on',$date))[$employeeId]??null;
                    if(!$r)return null;
                    $allow=0.0;
                    foreach((array)$r['allowances'] as $a)$allow+=(float)($a['amount']??0);
                    return ['basic'=>round((float)$r['basic'],2),'allowances'=>round($allow,2),'total'=>round((float)$r['basic']+$allow,2)];
                }
            });
    }

    /** The attendance services' ports (3.31.137): the idempotency keys of the app and the break notices, cron events and managers. */
    private function attendance_ports(): AttendancePorts {
        $call=function($fn,...$args){return $this->$fn(...$args);};
        return new AttendancePorts(
            new class($call) implements Idempotency {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function find(int $userId,string $scope,string $keyHash): ?array { $r=($this->call)('attendance_idempotency_find',$userId,$scope,$keyHash); return is_array($r)?$r:null; }
                public function claim(int $userId,string $scope,string $keyHash,string $requestHash): bool { return (bool)($this->call)('attendance_idempotency_claim',$userId,$scope,$keyHash,$requestHash); }
                public function save(int $userId,string $scope,string $keyHash,array $response): void { ($this->call)('attendance_idempotency_save',$userId,$scope,$keyHash,$response); }
                public function release(int $userId,string $scope,string $keyHash): void { ($this->call)('attendance_idempotency_release',$userId,$scope,$keyHash); }
            },
            new class($call) implements AttendanceSite {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function breakDurationMinutes(): int { return (int)($this->call)('break_duration_minutes'); }
                public function breakTimeEnded(int $userId,int $breakId,string $message): void { ($this->call)('notify',$userId,'break','Break Time Ended',$message,['entity_id'=>$breakId,'url'=>add_query_arg('ews_view','time',($this->call)('app_home_url'))]); }
                public function extendedBreak(int $userId,int $breakId,string $message): void { ($this->call)('notify',$userId,'break','Extended Break Alert',$message,['entity_id'=>$breakId,'url'=>add_query_arg('ews_view','time',($this->call)('app_home_url'))]); }
                public function attendanceEnabled(int $employeeId): bool { return (bool)($this->call)('employee_attendance_enabled',$employeeId); }
                public function employee(int $employeeId): ?object { $e=($this->call)('people_employee',$employeeId); return is_object($e)?$e:null; }
                public function minutesSince(string $startAtLocal): int { return max(0,(int)floor((current_time('timestamp',true)-strtotime(get_gmt_from_date($startAtLocal)))/60)); }
                public function managerUserIds(): array { return (array)($this->call)('break_manager_user_ids'); }
                public function generalLeave(string $day): bool { return (bool)($this->call)('company_leave_dates',$day,$day); }
                public function requiresSignIn(string $status): bool { return (bool)($this->call)('schedule_type_requires_sign_in',$status); }
                public function breakEnabled(): bool { return (bool)($this->call)('break_enabled'); }
                public function clearBreakEvents(int $breakId): void { ($this->call)('break_clear_events',$breakId); }
                public function ensureBreakTable(): void { ($this->call)('ensure_break_schema'); }
                public function dayClosed(array $employeeIds,string $day): void { ($this->call)('achievement_evaluate_people',$employeeIds,$day); }
            },
            new class($call) implements ManualRecordSite {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function refusal(int $employeeId): string { return (string)($this->call)('time_report_refusal',$employeeId); }
                public function workingHours(int $employeeId,string $date): array { return (array)($this->call)('working_hours',$employeeId,$date); }
                public function workSite(int $employeeId): array { return (array)($this->call)('time_report_site',$employeeId); }
            },
            new class($call) implements EvidenceSite {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function settings(): array { return (array)($this->call)('evidence_settings'); }
                public function ensureSchemaOnce(): void { ($this->call)('ensure_evidence_schema_once'); }
                public function distance(float $meters): string { return (string)($this->call)('format_distance',$meters); }
                public function alert(object $employee,string $day,int $n): void { ($this->call)('evidence_alert_send',$employee,$day,$n); }
                public function deletePhoto(string $key): void { ($this->call)('private_files_delete','workforce-one-face-photos',$key); }
                public function sweepPhotos(int $olderThan): void { ($this->call)('evidence_sweep_orphans',$olderThan); }
            },
            $this->correction_ports($call),
            new class($call) implements SubscriptionGate {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function attendanceOpen(): bool { return !in_array(($this->call)('license_mode'),['blocked','setup'],true); }
                public function changesOpen(): bool { return ($this->call)('license_mode')==='full'; }
            });
    }

    /** The correction requests' ports (3.31.143): the plugin functions they reach by name until L5e3 moves the decisions. */
    private function correction_ports(callable $call): CorrectionPorts {
        return new CorrectionPorts(
            new class($call) implements CorrectionSite {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function enabled(): bool { return (bool)($this->call)('corrections_enabled'); }
                public function settings(): array { return (array)($this->call)('correction_settings'); }
                public function ensureSchema(): void { ($this->call)('ensure_corrections_schema'); }
                public function ensureSchemaOnce(): void { ($this->call)('ensure_corrections_schema_once'); }
                public function facts(object $employee,array $in,string $source,bool $hasPhoto): array { return (array)($this->call)('cx_facts',$employee,$in,$source,$hasPhoto); }
                public function changeText(?object $request,string $lang=''): string { return (string)($this->call)('cx_change_text',$request,$lang); }
                public function timeManagerIds(): array { return array_map(function($u){return (int)$u->ID;},(array)get_users(['capability'=>'ews_manage_time','fields'=>['ID']])); }
                public function today(): string { return current_time('Y-m-d'); }
                public function hm(): string { return current_time('H:i'); }
                public function remindedOn(): string { return (string)get_option('ews_corrections_reminded'); }
                public function markReminded(string $day): void { update_option('ews_corrections_reminded',$day,false); }
                public function workingHoursToday(int $employeeId): array { return (array)($this->call)('working_hours',$employeeId); }
            },
            new class($call) implements CorrectionNotices {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function decider(int $userId,?object $request): void { ($this->call)('cx_notify_decider',$userId,$request); }
                public function signOutReminder(int $userId,string $date,string $signedIn): void {
                    $url=add_query_arg(['ews_view'=>'time','cx'=>'out','cx_date'=>$date],($this->call)('app_home_url'));
                    ($this->call)('notify',$userId,'signout_reminder',__('You did not sign out today','workforce-one'),
                        /* translators: %s: time */
                        sprintf(__('You signed in at %s. If you have left, request a correction with the time you left.','workforce-one'),substr($signedIn,11,5)),['url'=>$url]);
                }
            },
            new class($call) implements CorrectionFiles {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function hasUpload($file): bool { return (bool)($this->call)('cx_has_upload',$file); }
                public function save($file): array { return (array)($this->call)('cx_save_photo',$file); }
                public function delete(string $key): void { ($this->call)('private_files_delete','workforce-one-corrections',$key); }
            },
            new class($call) implements CorrectionApprovals {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function mode(): string { return (string)($this->call)('cx_workflow_mode'); }
                public function isLevels(string $mode): bool { return \WorkforceOne\Approvals\Workflows::isLevels($mode); }
                public function start(int $requestId,int $employeeId): bool { return !is_wp_error(($this->call)('approval_start','attendance_correction','attendance_correction',$requestId,$employeeId)); }
                public function find(int $requestId): ?object { $r=($this->call)('approval_find_request','attendance_correction','attendance_correction',$requestId); return is_object($r)?$r:null; }
                public function currentStep(int $approvalRequestId): ?object { $r=($this->call)('approval_current_step',$approvalRequestId); return is_object($r)?$r:null; }
                public function closeOpen(int $requestId) { return ($this->call)('approval_close_open','attendance_correction','attendance_correction',$requestId); }
            },
            new class($call) implements CorrectionDecider {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function afterManager(int $requestId): string { return (string)($this->call)('cx_after_manager',$requestId,true); }
                public function finalizeDirect(int $requestId,string $reason,string $date): string { return (string)($this->call)('cx_finalize',$requestId,true,$reason,true,'pending',$date); }
            });
    }

    /** The approvals engine's ports (3.31.128): the adapters through which it reaches settings, people, messages and the end of the page. */
    private function approval_ports(): ApprovalPorts {
        $call=function($fn,...$args){return $this->$fn(...$args);};
        $after_page=function($request_id,$order,$reason='',$requester=0){
            // At the end of the page, once the caller's transaction is over (it may have rolled back): tell the administrators only if the level still waits for them.
            add_action('shutdown',function()use($request_id,$order,$reason,$requester){
                if($this->services()->approvals()->stillWithAdministrators($request_id,$order))$this->approval_notify_administrators($request_id,$order,$reason,$requester);
            },5);
        };
        return new ApprovalPorts(
            new class($call) implements ApprovalPolicy {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function selfRule(string $workflowKey): string { return (string)($this->call)('approval_self_rule',$workflowKey); }
                public function rejectNoteRequired(string $workflowKey): bool { return (bool)($this->call)('approval_reject_note_required',$workflowKey); }
                public function settings(): array { return ($this->call)('approval_settings'); }
                public function workingDays(): array { return (array)($this->call)('working_days'); }            },
            new class($call) implements ApprovalNotifier {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function administratorsNeeded(int $approvalRequestId,int $stepOrder,string $reason='',int $requesterEmployeeId=0): void { ($this->call)('approval_notify_administrators',$approvalRequestId,$stepOrder,$reason,$requesterEmployeeId); }
            },
            new class($call,$after_page) implements AfterRequest {
                private $call;private $later;
                public function __construct(callable $call,callable $later){ $this->call=$call;$this->later=$later; }
                public function syncSubstitutes(): void { ($this->call)('substitutes_sync_at_shutdown'); }
                public function administratorsIfStillWaiting(int $approvalRequestId,int $stepOrder,string $reason='',int $requesterEmployeeId=0): void { ($this->later)($approvalRequestId,$stepOrder,$reason,$requesterEmployeeId); }
            },
            new class($call) implements ApprovalDirectory {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                private function obj($r): ?object { return is_object($r)?$r:null; }
                public function userId(int $employeeId): int { return (int)($this->call)('people_user_id',$employeeId); }
                public function employee(int $employeeId,bool $activeOnly): ?object { return $this->obj(($this->call)('people_employee',$employeeId,$activeOnly)); }
                public function employeeByUser(int $userId): ?object { return $this->obj(($this->call)('people_employee_by_user',$userId)); }
                public function name(int $employeeId): string { return (string)($this->call)('people_name',$employeeId); }
                public function userExists(int $userId): bool { return get_user_by('id',$userId) && ($this->call)('account_open',$userId); }   // an archived HR or Finance user is no approver (3.31.230): the next level, or the administrators
                public function supervisorOf(int $employeeId): ?object { return $this->obj(($this->call)('approval_related_employee',$employeeId,'supervisor')); }
                public function teamManager(int $employeeId): ?object { return $this->obj(($this->call)('team_manager_for_employee',$employeeId)); }
                public function departmentManager(int $employeeId): ?object { return $this->obj(($this->call)('people_department_manager',$employeeId)); }
                public function hasReports(int $employeeId): bool { return (bool)($this->call)('people_has_reports',$employeeId); }
            },
            new class($call) implements DeadlineNotifier {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function reminded(object $step,int $remindHours): void { ($this->call)('approval_tell_reminded',$step,$remindHours); }
                public function movedUp(int $fromUserId,object $step,?object $up,string $requesterName): void { ($this->call)('approval_tell_moved_up',$fromUserId,$step,$up,$requesterName); }
            });
    }

    /** The substitutes' ports (3.31.128): their switch and settings, leave facts and the messages they send. */
    private function substitute_ports(): SubstitutePorts {
        $call=function($fn,...$args){return $this->$fn(...$args);};
        return new SubstitutePorts(
            new class($call) implements SubstitutePolicy {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function enabled(): bool { return (bool)($this->call)('substitutes_enabled'); }
                public function settings(): array { return ($this->call)('substitute_settings'); }
                public function nextChangeAt(string $at): void { update_option('ews_substitutes_due_at',$at,true); }
            },
            new class($call) implements LeaveFacts {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function statusOf(int $leaveRequestId): string { return (string)($this->call)('leave_status_of',$leaveRequestId); }
                public function awayBetween(int $employeeId,string $from,string $to): bool { return (bool)($this->call)('leave_away_between',$employeeId,$from,$to); }
            },
            new class($call) implements SubstituteNotifier {
                private $call;
                public function __construct(callable $call){ $this->call=$call; }
                public function picked(object $row): void { ($this->call)('substitute_tell_picked',$row); }
                public function started(object $row,int $moved,string $managerName): void { ($this->call)('substitute_tell_started',$row,$moved,$managerName); }
                public function ended(int $managerUserId,object $row,int $decided,int $back,int $still,string $substituteName): void { ($this->call)('substitute_tell_ended',$managerUserId,$row,$decided,$back,$still,$substituteName); }
            });
    }
}
