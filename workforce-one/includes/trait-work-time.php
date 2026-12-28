<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Attendance\EarlySignIn;

/**
 * Working time: shifts and working hours per employee, grace period and Sign In window, working
 * days, company holidays, which day the current (overnight) shift belongs to and today's events.
 * Shared by Sign In, breaks, schedules and every report.
 */
trait EWS_Work_Time_Trait {


    /**
     * Overtime on one day for one employee: approved, actually worked and unapproved extra minutes
     * (rules: \WorkforceOne\Reports\DayMetrics::overtime()), against the employee's own shift and
     * their first Sign In / last Sign Out.
     */
    private function overtime_attendance_summary($eid,$date){
            if(!$this->overtime_enabled())return ['approved_minutes'=>0,'actual_approved_minutes'=>0,'unapproved_extra_minutes'=>0,'approved_requests'=>[]];
            global $wpdb;
            $table=$wpdb->prefix.'ews_overtime_requests';
            $requests=(array)$wpdb->get_results($wpdb->prepare("SELECT id,start_time,end_time FROM %i WHERE employee_id=%d AND overtime_date=%s AND status='Approved' ORDER BY start_time ASC",$table,$eid,$date));
            $events=$this->services()->attendanceLog()->liveInOut((int)$eid,(string)$date);
            $sign_in=null;$sign_out=null;
            foreach($events as $ev){
                if(($ev->event_type==='sign_in'||$ev->event_type==='late_sign_in') && !$sign_in)$sign_in=$ev->event_at;
                if($ev->event_type==='sign_out')$sign_out=$ev->event_at; // the last one
            }
            $cfg=$this->working_hours((int)$eid,(string)$date);
            $o=\WorkforceOne\Reports\DayMetrics::overtime($date,$cfg['start'],$cfg['end'],$sign_in,$sign_out,array_map(function($r){return ['start'=>$r->start_time,'end'=>$r->end_time];},$requests),!empty($cfg['sign_in_early_minutes'])||$this->overtime_opens_sign_in());
            $details=[];
            foreach(array_values(array_filter($requests,function($r)use($date){return strtotime($date.' '.$r->end_time)>strtotime($date.' '.$r->start_time);})) as $i=>$r)$details[]=['id'=>(int)$r->id,'date'=>$date,'start'=>$r->start_time,'end'=>$r->end_time,'approved_minutes'=>$o['windows'][$i]['approved'],'actual_minutes'=>$o['windows'][$i]['actual']];
            return ['approved_minutes'=>$o['approved'],'actual_approved_minutes'=>$o['actual'],'unapproved_extra_minutes'=>$o['extra'],'approved_requests'=>$details,'sign_in'=>$sign_in,'sign_out'=>$sign_out,'scheduled_start'=>$cfg['start'],'scheduled_end'=>$cfg['end']];
        }

    /** The schedule table's name as the plugin object has it (for the layered Store, 3.31.127). */
    private function schedule_table_name(){ return (string)$this->schedule; }

    private function today_schedule_for_employee($eid,$at=null){
            return $this->services()->scheduleDays()->day((int)$eid,(string)$this->attendance_day($eid,$at));
        }

    private function default_shifts(){
            return [
                ['id'=>1,'name'=>'Standard','start'=>'08:00','end'=>'17:00','grace'=>10,'sign_in_cutoff_minutes'=>240,'overnight'=>0,'active'=>1],
            ];
        }

    private function shifts(){
            if(self::$ews_shifts_cache!==null)return self::$ews_shifts_cache;
            $raw=$this->option('ews_shifts');
            if(!is_array($raw)||empty($raw)){
                $raw=$this->default_shifts();
                update_option('ews_shifts',$raw,false);
            }
            $out=[];
            foreach($raw as $i=>$shift){
                if(!is_array($shift))continue;
                $id=absint($shift['id']??($i+1));
                $name=trim(sanitize_text_field($shift['name']??''));
                $start=sanitize_text_field($shift['start']??''); $end=sanitize_text_field($shift['end']??'');
                if(!$id||$name===''||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$start)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$end))continue;
                $out[]=['id'=>$id,'name'=>$name,'start'=>$start,'end'=>$end,'grace'=>max(0,min(180,(int)($shift['grace']??10))),'sign_in_cutoff_minutes'=>max(0,min(1440,(int)($shift['sign_in_cutoff_minutes']??240))),'overnight'=>!empty($shift['overnight'])?1:0,'active'=>array_key_exists('active',$shift)?(!empty($shift['active'])?1:0):1,'sign_in_early_minutes'=>EarlySignIn::minutes($shift['sign_in_early_minutes']??0)];
            }
            $out=$out?:$this->default_shifts();
            // A shift's times today come from its history when it has one (3.31.108: dated times).
            $today=current_time('Y-m-d');
            foreach($out as &$shift){$v=$this->shift_times_on((int)$shift['id'],$today);if($v)$shift=array_merge($shift,array_intersect_key($v,array_flip(['start','end','grace','sign_in_cutoff_minutes','overnight','sign_in_early_minutes'])));}
            unset($shift);
            self::$ews_shifts_cache=$out;
            return self::$ews_shifts_cache;
        }

    private function shift_for_employee($employee_id=0){
            $employee_id=absint($employee_id);
            if(!$employee_id){$emp=$this->current_employee();$employee_id=$emp?(int)$emp->id:0;}
            if(!$employee_id)return null;
            if(array_key_exists($employee_id,self::$ews_shift_for_employee_cache))return self::$ews_shift_for_employee_cache[$employee_id];
            // Today's shift is the employee's shift now; the shift history keeps it in step (3.31.108).
            $shift_id=$this->services()->people()->shiftIdNow($employee_id);
            if(!$shift_id)return self::$ews_shift_for_employee_cache[$employee_id]=null;
            foreach($this->shifts() as $shift){
                if((int)$shift['id']===$shift_id && !empty($shift['active']))return self::$ews_shift_for_employee_cache[$employee_id]=$shift;
            }
            return self::$ews_shift_for_employee_cache[$employee_id]=null;
        }

    /**
     * The shift an employee was on on a day, with that day's times (3.31.108, shift history), or null
     * for the company working hours. A shift turned off counts from today on; the days it was used keep it.
     */
    private function shift_for_employee_on($employee_id,$date){
            if((string)$date===current_time('Y-m-d'))return $this->shift_for_employee((int)$employee_id);
            $shift_id=$this->shift_id_on((int)$employee_id,(string)$date);
            if(!$shift_id)return null;
            $def=null;
            foreach($this->shifts() as $shift)if((int)$shift['id']===$shift_id)$def=$shift;
            if(!$def){
                // Removed from the list since: its name and times from the history.
                $v=$this->shift_times_on($shift_id,(string)$date);
                if(!$v)return null;
                $def=['id'=>$shift_id,'name'=>'#'.$shift_id,'active'=>0]+$v;
            }
            $today=current_time('Y-m-d');
            if(empty($def['active']) && (string)$date>=$today)return null;
            $v=$this->shift_times_on($shift_id,(string)$date);
            if($v)$def=array_merge($def,array_intersect_key($v,array_flip(['start','end','grace','sign_in_cutoff_minutes','overnight','sign_in_early_minutes'])));
            return $def;
        }

    /**
     * Fills the shift_for_employee() cache for many employees at once, so a page that lists them
     * (reports, payroll, the dashboard, the Sign In / Out report) does not run one query each.
     * Takes employee rows (their default_shift_id is used when loaded) or ids. The result per
     * employee is the same as shift_for_employee(): the active default shift, or null for the
     * Company Working Hours.
     * @param array<int,object|int> $employees
     */
    private function prime_shift_cache(array $employees){
            $shift_ids=[];$missing=[];
            foreach($employees as $e){
                $id=is_object($e)?absint($e->id??0):absint($e);
                if(!$id||array_key_exists($id,self::$ews_shift_for_employee_cache))continue;
                if(is_object($e)&&property_exists($e,'default_shift_id'))$shift_ids[$id]=(int)$e->default_shift_id;
                else $missing[$id]=$id;
            }
            foreach($this->services()->people()->storedShiftIds(array_values($missing)) as $id=>$shift_id)$shift_ids[$id]=$shift_id;
            foreach($missing as $id){ if(!isset($shift_ids[$id]))$shift_ids[$id]=0; }
            if(!$shift_ids)return;
            $active=[];
            foreach($this->shifts() as $shift){ if(!empty($shift['active']) && !isset($active[(int)$shift['id']]))$active[(int)$shift['id']]=$shift; }
            foreach($shift_ids as $id=>$shift_id)self::$ews_shift_for_employee_cache[$id]=$shift_id&&isset($active[$shift_id])?$active[$shift_id]:null;
        }

    private function default_working_hours(){
            return ['start'=>'08:00','normal_until'=>'10:00','end'=>'17:00'];
        }

    /**
     * An employee's working hours on a day (today when no date): the shift they were on that day, with
     * that day's times, or the company working hours of that day (3.31.108, shift history).
     */
    private function working_hours($employee_id=0,$date=''){
            $employee_id=absint($employee_id);
            if(!$employee_id){$emp=$this->current_employee();$employee_id=$emp?(int)$emp->id:0;}
            $today=current_time('Y-m-d');
            $date=is_string($date)&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)?$date:$today;
            $key=$employee_id.'|'.$date;
            if(array_key_exists($key,self::$ews_working_hours_cache))return self::$ews_working_hours_cache[$key];
            $shift=$employee_id?($date===$today?$this->shift_for_employee($employee_id):$this->shift_for_employee_on($employee_id,$date)):null;
            // Ramadan working hours (3.31.186): the shift's Ramadan times on a Ramadan day; unchanged otherwise (and always while never on).
            if($shift)$shift=$this->ramadan_apply($shift,$employee_id,$date);
            if($shift){
                // A no-show counts as Absent today this long after the shift starts (Schedule
                // Configuration; 2 hours by default). Past days are Absent whatever this is.
                $start_ts=strtotime('1970-01-01 '.$shift['start'].':00');
                $cutoff_ts=$start_ts!==false?$start_ts+\WorkforceOne\Schedule\ConfigRules::absentAfterMinutes($this->option('ews_absent_after_minutes'))*MINUTE_IN_SECONDS:false;
                $end_ts=strtotime('1970-01-01 '.$shift['end'].':00');
                if($cutoff_ts!==false && $end_ts!==false && empty($shift['overnight']) && $cutoff_ts>$end_ts)$cutoff_ts=$end_ts;
                $normal_until=$cutoff_ts!==false?gmdate('H:i',$cutoff_ts):$shift['end'];
                return self::$ews_working_hours_cache[$key]=['start'=>$shift['start'],'normal_until'=>$normal_until,'end'=>$shift['end'],'grace'=>$shift['grace'],'sign_in_cutoff_minutes'=>$shift['sign_in_cutoff_minutes'],'overnight'=>$shift['overnight'],'shift_id'=>$shift['id'],'shift_name'=>$shift['name'],'sign_in_early_minutes'=>EarlySignIn::minutes($shift['sign_in_early_minutes']??0)]
                    +(!empty($shift['ramadan'])?['ramadan'=>1,'base_start'=>$shift['base_start'],'base_end'=>$shift['base_end'],'base_overnight'=>$shift['base_overnight']]:[]);
            }
            $cfg=$this->option('ews_working_hours'); $defaults=$this->default_working_hours(); if(!is_array($cfg))$cfg=[];
            $start=preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$cfg['start']??'')?$cfg['start']:$defaults['start'];
            $end=preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$cfg['end']??'')?$cfg['end']:$defaults['end'];
            $normal_until=preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$cfg['normal_until']??'')?$cfg['normal_until']:$end;
            $grace=$this->global_grace_period();$overnight=(int)$this->option('ews_allow_overnight_shift');$early=EarlySignIn::minutes($cfg['sign_in_early_minutes']??0);
            // The company hours of that day (their history: shift 0).
            $v=$this->shift_times_on(0,$date);
            if($v){$start=$v['start'];$end=$v['end'];$normal_until=$v['end'];$grace=(int)$v['grace'];$overnight=(int)$v['overnight'];$early=EarlySignIn::minutes($v['sign_in_early_minutes']??0);}
            $extra=[];
            $rm=$this->ramadan_apply(['id'=>0,'start'=>$start,'end'=>$end,'overnight'=>$overnight],$employee_id,$date);   // Ramadan working hours (3.31.186)
            if(!empty($rm['ramadan'])){$extra=['ramadan'=>1,'base_start'=>$start,'base_end'=>$end,'base_overnight'=>$overnight];$start=$rm['start'];$end=$rm['end'];$normal_until=$rm['end'];$overnight=(int)$rm['overnight'];}
            return self::$ews_working_hours_cache[$key]=['start'=>$start,'normal_until'=>$normal_until,'end'=>$end,'grace'=>$grace,'sign_in_cutoff_minutes'=>240,'overnight'=>$overnight,'shift_id'=>0,'shift_name'=>'Company Default','sign_in_early_minutes'=>$early]+$extra;
        }

    private function global_grace_period(){ return max(0,min(180,(int)$this->option('ews_grace_period'))); }

    private function attendance_grace_period($employee_id=0,$date=''){
            $h=$this->working_hours($employee_id,$date); return isset($h['grace'])?(int)$h['grace']:$this->global_grace_period();
        }

    /** Approved overtime before the shift opens Sign In at its start (3.31.225; a switch of its own, off by default, while Overtime is on). From the loaded options: no query. */
    private function overtime_opens_sign_in(){
            $all=wp_load_alloptions();
            return !empty($all['ews_overtime_opens_sign_in']) && $this->overtime_enabled();
        }

    /** Whether a shift, or the company hours, opens Sign In before its start, now or on an earlier day (3.31.225). */
    private function early_sign_in_used(){
            foreach($this->shift_versions_all() as $list)foreach($list as $v)if(!empty($v['sign_in_early_minutes']))return true;
            $raw=$this->option('ews_shifts');
            return (is_array($raw) && array_filter(array_column($raw,'sign_in_early_minutes'))) || !empty($this->company_hours_now()['sign_in_early_minutes']);
        }

    /**
     * Someone's day as the reports count it, when their shift opens before its start and they signed in then (3.31.225); null on every other day.
     * @return array{from:int,counted:list<array{0:int,1:int}>}|null from = when their time starts to count; counted is [] while they are still in
     */
    private function early_sign_in_counts($employee_id,$date,$in,$out=null){
            $h=$this->working_hours((int)$employee_id,(string)$date);
            if(empty($h['sign_in_early_minutes']))return null;
            $in=(int)strtotime((string)$in);$start=(int)strtotime($date.' '.$h['start'].':00');$end=(int)strtotime($date.' '.$h['end'].':00');
            if($end<=$start)$end+=DAY_IN_SECONDS;
            if($in>=$start || !$this->is_working_day($date) || $this->company_leave_dates($date,$date))return null;
            $before=EarlySignIn::before((string)$date,$start,$end,$this->overtime_enabled()?$this->approved_overtime_on($employee_id,$date):[]);
            return ['from'=>EarlySignIn::countsFrom($in,$start,$before),'counted'=>$out===null?[]:EarlySignIn::counted($in,(int)strtotime((string)$out),$start,$before)];
        }

    /**
     * The Sign In window: start = the shift's start, opens = when the button opens (the same, or earlier: 3.31.225), cutoff, end.
     * @return array<string,mixed> before the start also overtime = [from,to]: the approved overtime that runs now or comes next
     */
    private function sign_in_window_bounds($employee_id=0,$at=null){
            // $at (3.31.183): a site-local timestamp instead of now, with that day's hours; null keeps today's behaviour exactly.
            $now=$at===null?current_time('timestamp'):(int)$at; $cfg=$at===null?$this->working_hours($employee_id):$this->working_hours($employee_id,gmdate('Y-m-d',(int)$at));
            $start_time=(string)($cfg['start']??''); $end_time=(string)($cfg['end']??'');
            $cutoff_minutes=max(0,min(1440,(int)($cfg['sign_in_cutoff_minutes']??240)));$early=EarlySignIn::minutes($cfg['sign_in_early_minutes']??0);
            if(!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$start_time)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$end_time))return ['start'=>0,'cutoff'=>0,'end'=>0,'cutoff_minutes'=>$cutoff_minutes,'opens'=>0];
            $today=gmdate('Y-m-d',$now);
            $start=strtotime($today.' '.$start_time.':00');
            if($start===false)return ['start'=>0,'cutoff'=>0,'end'=>0,'cutoff_minutes'=>$cutoff_minutes,'opens'=>0];
            $overnight=!empty($cfg['overnight']) && $start_time>$end_time;
            $back=$overnight && gmdate('H:i',$now)<=$end_time;   // after midnight: still yesterday's shift
            // Ramadan working hours (3.31.186): when yesterday's hours differ from today's (the night before its first day or after its
            // last), yesterday's own hours decide whether now is still yesterday's shift. Only on those two nights (no query to know).
            if($this->ramadan_boundary($today)){
                $y=$this->working_hours($employee_id,gmdate('Y-m-d',strtotime($today.' -1 day')));
                if([(string)$y['start'],(string)$y['end'],(int)!empty($y['overnight'])]!==[$start_time,$end_time,(int)!empty($cfg['overnight'])]){
                    $back=!empty($y['overnight'])&&$y['start']>$y['end']&&gmdate('H:i',$now)<=$y['end'];
                    if($back){$start_time=(string)$y['start'];$end_time=(string)$y['end'];$overnight=true;$cutoff_minutes=max(0,min(1440,(int)($y['sign_in_cutoff_minutes']??240)));$early=EarlySignIn::minutes($y['sign_in_early_minutes']??0);}
                }
            }
            if($back)$start=strtotime(gmdate('Y-m-d',strtotime($today.' -1 day')).' '.$start_time.':00');
            $end=strtotime(gmdate('Y-m-d',$start).' '.$end_time.':00');
            if($end!==false && $overnight && $end<=$start)$end=strtotime('+1 day',$end);
            $cutoff=$start+($cutoff_minutes*60);
            if($end!==false && $end>0 && $cutoff>$end)$cutoff=$end;
            $b=['start'=>$start,'cutoff'=>$cutoff,'end'=>$end?:0,'cutoff_minutes'=>$cutoff_minutes,'opens'=>$start];
            if(!$end)return $b;
            $before=[];$by_overtime=false;
            if($now<$start){   // after the start the button is open anyway: no need to know the overtime
                $by_overtime=$this->overtime_opens_sign_in();
                if($by_overtime || ($early && $this->overtime_enabled())){
                    $eid=absint($employee_id);if(!$eid){$emp=$this->current_employee();$eid=$emp?(int)$emp->id:0;}
                    $day=gmdate('Y-m-d',$start);
                    if($eid)$before=EarlySignIn::before($day,$start,$end,$this->approved_overtime_on($eid,$day));
                }
            }
            if($early||$before)$b['opens']=EarlySignIn::opens($start,$early,$by_overtime?$before:[]);
            $next=array_values(array_filter($before,function($w)use($now){return $w[1]>$now;}));
            if($next)$b['overtime']=$next[0];
            return $b;
        }

    private function sign_in_window_open($employee_id=0,$at=null){
            $b=$this->sign_in_window_bounds($employee_id,$at);
            if(!$b['start']||!$b['cutoff'])return false;
            $now=$at===null?current_time('timestamp'):(int)$at;
            return $now>=$b['opens'] && $now<=$b['cutoff'];
        }

    /** Drop the working hours remembered in this request (3.31.149): a long export forgets them between windows, so memory does not grow with the period. */
    private function working_hours_forget(){self::$ews_working_hours_cache=[];}

    private function sign_in_classification($event_at=null,$employee_id=0){
            // The one "late" rule (src/Attendance/Lateness.php), shared with the reports and payroll.
            // The shift and times of that day (3.31.108), not of today.
            $ts=$event_at?(int)strtotime($event_at):(int)current_time('timestamp'); $day=$event_at?substr((string)$event_at,0,10):''; $cfg=$this->working_hours($employee_id,$day);
            return \WorkforceOne\Attendance\Lateness::classify($ts,(string)$cfg['start'],(string)$cfg['end'],!empty($cfg['overnight']),(int)$this->attendance_grace_period($employee_id,$day));
        }

    private function working_hours_save($start,$normal_until,$end,$early=0){
            $valid=function($v){return is_string($v)&&preg_match('/^(?:[01]\\d|2[0-3]):[0-5]\\d$/',$v);};
            if(!$valid($start)||!$valid($end))return new WP_Error('invalid_hours','Invalid working hours.');
            if($start===$end)return new WP_Error('invalid_hours','Work start and work end cannot be the same.');
            update_option('ews_working_hours',['start'=>$start,'normal_until'=>$end,'end'=>$end]+($early?['sign_in_early_minutes'=>$early]:[]),false);
            return true;
        }


    private function default_working_days(){
            // PHP date('w'): Sunday=0 ... Saturday=6.
            return \WorkforceOne\Settings\Options::defaultOf('ews_working_days'); // Sunday–Thursday.
        }

    private function working_days(){
            $days=$this->option('ews_working_days');
            if(!is_array($days))$days=$this->default_working_days();
            $out=[];
            foreach($days as $day){
                $day=absint($day);
                if($day>=0&&$day<=6)$out[$day]=$day;
            }
            $out=array_values($out); sort($out,SORT_NUMERIC);
            return $out;
        }

    private function is_working_day($date){
            $t=strtotime($date);
            if(!$t)return false;
            return in_array((int)gmdate('w',$t),$this->working_days(),true);
        }

    private function working_day_names(){
            // Display only: WordPress core provides the translated weekday names.
            global $wp_locale;
            if($wp_locale instanceof WP_Locale){$out=[];for($i=0;$i<7;$i++)$out[$i]=$wp_locale->get_weekday($i);return $out;}
            return [0=>'Sunday',1=>'Monday',2=>'Tuesday',3=>'Wednesday',4=>'Thursday',5=>'Friday',6=>'Saturday'];
        }

    private function week_dates_configured($raw=null){
            $raw=$raw?:current_time('Y-m-d'); $t=strtotime($raw);
            if(!$t)return [[],0];
            $days=$this->working_days(); if(!$days)return [[],strtotime(gmdate('Y-m-d',$t))];
            $anchor=$t;
            for($back=0;$back<7;$back++){
                if(in_array((int)gmdate('w',$anchor),$days,true))break;
                $anchor=strtotime('-1 day',$anchor);
            }
            $first=$days[0];
            while((int)gmdate('w',$anchor)!==$first)$anchor=strtotime('-1 day',$anchor);
            $dates=[];$cursor=$anchor;
            while(count($dates)<count($days)){
                if(in_array((int)gmdate('w',$cursor),$days,true))$dates[]=gmdate('Y-m-d',$cursor);
                $cursor=strtotime('+1 day',$cursor);
            }
            return [$dates,$anchor];
        }

    private function company_calendar_events($start,$end){
            return $this->services()->scheduleDays()->companyHolidays((string)$start,(string)$end);
        }

    private function company_leave_dates($start,$end){
            $key=(string)$start.'|'.(string)$end;
            if(array_key_exists($key,self::$ews_company_leave_cache))return self::$ews_company_leave_cache[$key];
            $out=[];
            foreach($this->company_calendar_events($start,$end) as $event)$out[$event->event_date]=$event->title;
            self::$ews_company_leave_cache[$key]=$out;
            return $out;
        }
}
