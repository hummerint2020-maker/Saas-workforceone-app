<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Attendance\CardLists;
use WorkforceOne\Attendance\Insights;
use WorkforceOne\Attendance\Lateness;
use WorkforceOne\Attendance\Pulse;

/**
 * Attendance Insights in the employee app, the "Pulse" look (3.31.195, docs/tasks/attendance-insights-pulse.md). Off by
 * default (Features → App); while off, attendance_insights_content() shows the page as before and nothing here runs.
 *
 * - The day: a ring of everyone expected to sign in (On time, Late, Not signed in yet, Absent, Other), the arrival chart
 *   (one bar per 30 minutes, by each person's shift) and the statuses.
 * - The week: planned people per category and day, as a heat map (a list of days on a phone).
 * - Every number opens the people behind it (assets/js/app-insights-pulse.js, a sheet); a name opens the profile for
 *   viewers who may open profiles.
 * - Today refreshes only when asked: the ↻ button, or coming back to the app after 5 minutes away; no timer. The refresh
 *   (admin-post.php?action=ews_insights_today) reads today only, with the page's own permission and scope.
 * Rules: src/Attendance/Pulse.php. Views: templates/app/insights-pulse.php, insights-pulse-today.php.
 * Behaviour: tests/e2e_app_insights_pulse.py, tests/insights_pulse_browser.js.
 */
trait EWS_Insights_Pulse_Trait {

    private function insights_pulse_enabled(){
        return (bool)(int)$this->option('ews_feature_insights_pulse');
    }

    /**
     * One day of the people in scope: who was expected, what they did, their arrival, lateness and missing sign-out.
     * @param object[] $emps
     * @return array{rows:array<int,array<string,mixed>>,holiday:string}
     */
    private function insights_pulse_day(array $emps,$day,$today,array $schedule,array $events,array $holidays){
        $now=(int)current_time('timestamp');
        $rows=[];
        foreach($emps as $e){
            $eid=(int)$e->id;
            $ev=$events[$eid][$day]??[];
            $d=$this->insights_day($eid,$schedule[$eid][$day]??'',$ev,$day,$today,$holidays);
            $in=$ev['sign_in']??null;$out=$ev['sign_out']??null;
            $h=$this->working_hours($eid,$day);
            $end=(int)strtotime($day.' '.$h['end'].':00');
            if(!empty($h['overnight'])&&$h['start']>$h['end'])$end+=DAY_IN_SECONDS;
            $late=null;
            if($in&&$d['actual']==='Late'&&$in->event_type!=='late_sign_in'){
                $hi=$this->working_hours($eid,substr((string)$in->event_at,0,10));   // the hours sign_in_classification() used
                $late=max(1,Lateness::minutesLate((int)strtotime((string)$in->event_at),(string)$hi['start'],(string)$hi['end'],!empty($hi['overnight'])));
            }
            $rows[$eid]=['actual'=>$d['actual'],'expected'=>$d['expected'],'plan'=>$d['plan'],
                'minute'=>$d['in_at']!==''?Pulse::minuteOf($d['in_at'],$day):null,'in'=>$d['time'],
                'next_day'=>$in&&substr((string)$in->event_at,0,10)!==$day,'late'=>$late,'start'=>(string)$h['start'],
                'missing_out'=>CardLists::missingOut((bool)$in,(bool)$out,$day,$today,$now,$end)];
        }
        return ['rows'=>$rows,'holiday'=>isset($holidays[$day])?(string)$holidays[$day]:''];
    }

    /**
     * Everything the day's part of the page shows, and the lists its numbers open.
     * @param array<int,array<string,mixed>> $rows insights_pulse_day()['rows']
     * @return array<string,mixed>
     */
    private function insights_pulse_today_view(array $rows,$day,$today,$holiday){
        $ring=Pulse::ring($rows);
        $mode=$day>$today?'future':($day===$today?'today':'past');
        $leave=[];$missing=[];$arrive=[];
        foreach($rows as $id=>$r){
            if($r['actual']==='Leave')$leave[]=$id;
            if($r['missing_out'])$missing[]=$id;
            if(!empty($r['expected'])&&in_array($r['actual'],['Present','Late'],true)&&$r['minute']!==null)$arrive[]=['id'=>$id,'minute'=>(int)$r['minute'],'late'=>$r['actual']==='Late'];
        }
        // Lists in a useful order: arrivals by time, the late by most minutes late.
        $by_in=function(array $ids)use($rows){usort($ids,function($a,$b)use($rows){return [(int)($rows[$a]['minute']??PHP_INT_MAX),$a]<=>[(int)($rows[$b]['minute']??PHP_INT_MAX),$b];});return $ids;};
        $ring['parts']['Present']=$by_in($ring['parts']['Present']);
        usort($ring['parts']['Late'],function($a,$b)use($rows){return [-(int)($rows[$a]['late']??0),$a]<=>[-(int)($rows[$b]['late']??0),$b];});
        $bars=Pulse::arrivals($arrive);
        $lists=['st:Present'=>$ring['parts']['Present'],'st:Late'=>$ring['parts']['Late'],'st:Pending'=>$ring['parts']['Pending'],'st:Absent'=>$ring['parts']['Absent'],
            'st:Other'=>$ring['parts']['Other'],'st:Leave'=>$leave,'st:Missing'=>$missing];
        foreach($bars as $b)$lists['bar:'.$b['from']]=$by_in(array_merge($b['on_time'],$b['late']));
        $statuses=['Present'=>count($ring['parts']['Present']),'Late'=>count($ring['parts']['Late'])];
        if($mode==='today')$statuses['Pending']=count($ring['parts']['Pending']);
        $statuses+=['Absent'=>count($ring['parts']['Absent']),'Other'=>count($ring['parts']['Other']),'Leave'=>count($leave),'Missing'=>count($missing)];
        return ['mode'=>$mode,'ring'=>$ring,'bars'=>$bars,'statuses'=>Pulse::foldZeros($statuses),'lists'=>$lists,'holiday'=>$holiday,
            'updated'=>date_i18n('H:i',(int)current_time('timestamp'))];
    }

    /**
     * The people the lists can show, keyed by id: name, team (or username), initials, plan, Sign In time, lateness.
     * @param object[] $emps
     * @param array<int,array<string,mixed>> $rows
     * @param array<int,string[]> $teams_by_emp
     * @return array<int,array<string,mixed>>
     */
    private function insights_pulse_people(array $emps,array $rows,array $teams_by_emp){
        $out=[];
        foreach($emps as $e){
            $eid=(int)$e->id;$r=$rows[$eid]??[];
            $team=$teams_by_emp[$eid][0]??'';
            $out[$eid]=['n'=>(string)$e->name,'s'=>$team!==''?$team:(string)($e->domain_name??''),'i'=>\WorkforceOne\Employees\ProfileSummary::initials((string)$e->name)?:'·',
                'p'=>(string)($r['plan']??''),'in'=>(string)($r['in']??''),'nd'=>!empty($r['next_day']),'l'=>$r['late']??null,'st'=>(string)($r['start']??'')];
        }
        return $out;
    }

    /** The week: planned people per category and day (ids), for the heat map. @return array<string,array<string,int[]>> */
    private function insights_pulse_week(array $emps,array $dates,$today,array $schedule,array $events,array $holidays){
        $week=[];
        foreach($dates as $d)$week[$d]=array_fill_keys(Insights::PLAN_ROWS,[]);
        foreach($emps as $e){
            $eid=(int)$e->id;
            foreach($dates as $d){
                $plan=$this->insights_day($eid,$schedule[$eid][$d]??'',$events[$eid][$d]??[],$d,$today,$holidays)['plan'];
                $week[$d][$plan][]=$eid;
            }
        }
        return $week;
    }

    /** The page (attendance_insights_content() while the Pulse look is on). */
    private function insights_pulse_content($focus,$today,$team,array $dates,array $scope){
        $emps=$scope['emps'];$team_options=$scope['team_options'];
        $ids=array_map(function($e){return (int)$e->id;},$emps);
        $start=min($dates[0],$focus);$end=max($dates[count($dates)-1],$focus);
        [$schedule,$events]=$this->insights_load($ids,$start,$end);
        $this->shift_prime_people($emps);
        $holidays=$this->company_leave_dates($start,$end);
        $day=$this->insights_pulse_day($emps,$focus,$today,$schedule,$events,$holidays);
        $view=$this->insights_pulse_today_view($day['rows'],$focus,$today,$day['holiday']);
        $week=$this->insights_pulse_week($emps,$dates,$today,$schedule,$events,$holidays);
        $counts=[];$lists=$view['lists'];
        foreach($week as $d=>$cats)foreach($cats as $cat=>$who){$counts[$d][$cat]=count($who);$lists['cell:'.$d.':'.$cat]=$who;}
        $url=function($date)use($team){return add_query_arg(['focus_date'=>$date,'team'=>$team],$this->app_view_url('attendance-insights'));};
        $off=Pulse::daysOff($this->working_days());
        wp_enqueue_script('workforce-one-app-insights-pulse');
        wp_enqueue_style('workforce-one-insights-pulse');
        return $this->render_template('app/insights-pulse',[
            'focus'=>$focus,'today'=>$today,'team'=>$team,'team_options'=>$team_options,'dates'=>$dates,'view'=>$view,
            'today_html'=>$this->render_template('app/insights-pulse-today',['view'=>$view]),
            'heat'=>Pulse::heat($counts),'counts'=>$counts,
            'focus_label'=>date_i18n('D, j M Y',strtotime($focus)),'focus_short'=>date_i18n('D, j M',strtotime($focus)),
            'week_label'=>date_i18n('j M',strtotime($dates[0])).' – '.date_i18n('j M',strtotime($dates[count($dates)-1])),
            'focus_off'=>in_array((int)gmdate('w',strtotime($focus)),$off,true),
            'days_off'=>array_map(function($d){return date_i18n('D',strtotime('2026-01-04 +'.(int)$d.' days'));},$off),   // 4 Jan 2026 is a Sunday
            'nav'=>['prev'=>$url(gmdate('Y-m-d',strtotime($focus.' -1 day'))),'next'=>$url(gmdate('Y-m-d',strtotime($focus.' +1 day'))),'today'=>$url($today)],
            'day_url'=>$url,
            'data'=>['people'=>$this->insights_pulse_people($emps,$day['rows'],$scope['teams_by_emp']),'lists'=>$lists,
                'profile'=>$this->app_view_allowed('employee')?add_query_arg('ews_view','employee',$this->app_view_url('people')):''],
            'refresh'=>['url'=>add_query_arg('action','ews_insights_today',admin_url('admin-post.php')),'nonce'=>wp_create_nonce('ews_insights_today')],
        ]);
    }

    /**
     * admin-post.php?action=ews_insights_today (GET): today's ring, chart and statuses again, for the ↻ button and for
     * coming back to the app. Reads only today; the page's own permission and scope (insights_app_scope()).
     */
    public function insights_today_data(){
        nocache_headers();
        if(!$this->insights_pulse_enabled())wp_send_json_error(['reason'=>'off'],404);
        if(!is_user_logged_in()||!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce']??'')),'ews_insights_today'))wp_send_json_error(['reason'=>'nonce'],403);
        if(!$this->can('ews_view_reports'))wp_send_json_error(['reason'=>'access'],403);
        $today=current_time('Y-m-d');
        if(sanitize_text_field(wp_unslash($_GET['day']??''))!==$today)wp_send_json_error(['reason'=>'day','today'=>$today],409);
        $team=sanitize_text_field(wp_unslash($_GET['team']??'all'));
        $scope=$this->insights_app_scope($team);
        $emps=$scope['emps'];
        [$schedule,$events]=$this->insights_load(array_map(function($e){return (int)$e->id;},$emps),$today,$today);
        $this->shift_prime_people($emps);
        $holidays=$this->company_leave_dates($today,$today);
        $day=$this->insights_pulse_day($emps,$today,$today,$schedule,$events,$holidays);
        $view=$this->insights_pulse_today_view($day['rows'],$today,$today,$day['holiday']);
        wp_send_json_success(['day'=>$today,'updated'=>$view['updated'],
            'html'=>$this->render_template('app/insights-pulse-today',['view'=>$view]),
            'lists'=>$view['lists'],'people'=>$this->insights_pulse_people($emps,$day['rows'],$scope['teams_by_emp'])]);
    }
}
