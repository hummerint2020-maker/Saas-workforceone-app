<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Employees\ProfileSummary;

/**
 * The employee app's My Profile page (?ews_view=profile): today, this week, recent attendance,
 * leave balances and achievements, plus the picture and password dialogs (their actions live in
 * trait-profile-account.php: ews_profile_photo_save, ews_profile_password_change).
 * View: templates/app/my-profile.php; script: assets/js/my-profile.js. Behaviour: tests/e2e_my_profile.py.
 */
trait EWS_My_Profile_Trait {

    /** The last seven days with Sign In / Out events: first Sign In, last Sign Out, total and result. */
    private function my_profile_recent($employee_id,$today){
        global $wpdb;
        $days=[];
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names are the plugin's own, built from $wpdb->prefix; tl_live() is a fixed condition
        $rows=$wpdb->get_results($wpdb->prepare("SELECT work_date,event_type,event_at FROM {$this->time_logs} WHERE employee_id=%d AND work_date BETWEEN %s AND %s".$this->tl_live()." ORDER BY work_date DESC,event_at ASC",(int)$employee_id,gmdate('Y-m-d',strtotime($today.' -6 days')),$today));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
        foreach((array)$rows as $r){
            $day=&$days[$r->work_date];
            if(!isset($day))$day=['in'=>null,'out'=>null];
            if(in_array($r->event_type,['sign_in','late_sign_in'],true) && !$day['in'])$day['in']=$r;
            if($r->event_type==='sign_out')$day['out']=$r;
            unset($day);
        }
        $out=[];
        foreach($days as $date=>$day){
            $in=$day['in'];$sign_out=$day['out'];
            $total='—';
            if($in && $sign_out){$early=$this->early_sign_in_counts((int)$employee_id,$date,$in->event_at,$sign_out->event_at);   // 3.31.225
                $mins=max(0,(int)round(($early?\WorkforceOne\Attendance\EarlySignIn::seconds($early['counted']):strtotime($sign_out->event_at)-strtotime($in->event_at))/60));$total=intdiv($mins,60).'h '.($mins%60).'m';}
            if(!$in)$status='No Sign In';
            elseif(!$sign_out)$status='Incomplete';
            else $status=ProfileSummary::todayResult('Office',$this->sign_in_classification($in->event_at,(int)$employee_id),$in->event_type==='late_sign_in');
            $out[]=['date'=>gmdate('F j, Y',strtotime($date)),'in'=>$in?date_i18n('g:i A',strtotime($in->event_at)):'','out'=>$sign_out?date_i18n('g:i A',strtotime($sign_out->event_at)):'','total'=>$total,'status'=>$status];
        }
        return $out;
    }

    private function my_profile_content(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        global $wpdb;
        $emp=$this->current_employee();
        if(!$emp)return $this->ews_empty_state('Profile unavailable','Your Workforce One employee account is not linked to this login.');
        $eid=(int)$emp->id;
        $today=current_time('Y-m-d');
        [$week_dates]=$this->week_dates_configured($today);
        $week_dates=(array)$week_dates;
        $holidays=$week_dates?$this->company_leave_dates(min($week_dates[0],$today),max($week_dates[count($week_dates)-1],$today)):$this->company_leave_dates($today,$today);

        // Today: a company holiday overrides the schedule.
        $schedule=$this->today_schedule_for_employee($eid);
        $events=$this->today_events($eid);
        $first_in=$events['sign_in']??($events['late_sign_in']??null);
        $planned=isset($holidays[$today])?'General Leave':($schedule?(string)$schedule->status:'Not Set');
        if($first_in)$today_result=$this->sign_in_classification_label($first_in->event_type==='late_sign_in'?'Late Arrival':$this->sign_in_classification($first_in->event_at,$eid));
        elseif($planned!=='General Leave' && $this->schedule_type_requires_sign_in($planned))$today_result='Not Signed In';
        else $today_result=$planned;

        $week=[];
        if($week_dates){
            $rows=$wpdb->get_results($wpdb->prepare("SELECT work_date,status FROM %i WHERE employee_id=%d AND work_date BETWEEN %s AND %s",$this->schedule,$eid,$week_dates[0],$week_dates[count($week_dates)-1]));
            $map=[];foreach((array)$rows as $r)$map[$r->work_date]=(string)$r->status;
            foreach($week_dates as $d)$week[$d]=isset($holidays[$d])?'General Leave':($map[$d]??'Not Set');
        }

        $teams=[];
        $team_ids=$this->team_ids_for_employee($eid);
        if($team_ids){
            $teams=$this->services()->employees()->activeTeamNameRows($team_ids);
        }

        $year=(int)current_time('Y');
        $leave_balances=[];
        $this->ensure_leave_schema();
        foreach((array)$wpdb->get_results("SELECT * FROM {$wpdb->prefix}ews_leave_types WHERE active=1 ORDER BY name") as $t){
            $b=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ews_leave_balances WHERE employee_id=%d AND leave_type_id=%d AND leave_year=%d LIMIT 1",$eid,(int)$t->id,$year));
            if($b)$leave_balances[]=['name'=>$t->name,'entitlement'=>(float)$b->entitlement,'available'=>max(0,(float)$b->entitlement-(float)$b->used-(float)$b->pending),'used'=>(float)$b->used,'pending'=>(float)$b->pending];
        }

        $image_type=!empty($emp->profile_image_type)?$emp->profile_image_type:'initials';
        $image_url=!empty($emp->profile_image_url)?$emp->profile_image_url:'';
        $avatar_key=!empty($emp->avatar_key)?$emp->avatar_key:'';
        $avatar_url=$image_type==='avatar'&&$avatar_key?$this->profile_avatar_url($avatar_key):'';
        $catalog=$this->profile_avatar_catalog();
        $avatar_urls=[];foreach(array_keys($catalog) as $key)$avatar_urls[$key]=$this->profile_avatar_url($key);
        $hours=$this->working_hours($eid);
        $initials=ProfileSummary::initials((string)$emp->name);
        $achievements=$this->profile_achievements($eid,true);

        wp_enqueue_script('workforce-one-my-profile');
        wp_enqueue_style('workforce-one-profile-page');
        return $this->render_template('app/my-profile',[
            'wa_card'=>$this->whatsapp_profile_card(),   // WhatsApp (3.31.178): '' while off
            'sp_prefs'=>$this->sp_my_prefs_view($emp),   // schedule planner (3.31.170): null when off
            // HR letters HL2: the details HR keeps for letters, read only here; "Employee since" is the hiring date, else the day the employee was added.
            'details'=>['name_ar'=>(string)($emp->name_ar??''),'gender'=>(string)($emp->gender??''),'gender_label'=>$this->employee_gender_label((string)($emp->gender??'')),
                'since'=>($since_day=\WorkforceOne\Employees\EmployeeDetailsRules::since(isset($emp->hire_date)?(string)$emp->hire_date:null,(string)($emp->created_at??'')))!==''?date_i18n('j M Y',strtotime($since_day)):'—'],
            'emp'=>$emp,'today'=>$today,'planned'=>$planned,'today_result'=>$today_result,'sign_in'=>$first_in?$first_in->event_at:'',
            'hours_label'=>$this->format_time_label($hours['start']).' – '.$this->format_time_label($hours['end']),
            'hours_ramadan'=>!empty($hours['ramadan']),   // Ramadan working hours (3.31.186): today's are the Ramadan times
            'shift'=>$this->shift_for_employee($eid),'shift_next'=>$this->shift_upcoming($eid),'supervisor'=>$this->approval_related_employee($eid,'supervisor'),
            'team_label'=>$teams?implode(', ',array_map(function($x){return $x->name;},$teams)):'—',
            'week'=>$week,'recent'=>$this->my_profile_recent($eid,$today),'year'=>$year,'leave_balances'=>$leave_balances,
            'year_card'=>$this->achievement_year_card($emp,$achievements['rows']),   // Year in review (3.31.217): '' while off
            'achievements_progress'=>$this->achievement_progress($emp,$achievements['rows']),   // the road to the next badge (3.31.218): '' while off
            'achievements'=>$achievements['rows'],'achievements_season'=>$achievements['season'],'achievements_list'=>$achievements['list'],'achievements_months'=>$achievements['months'],
            'display_image'=>$image_type==='photo'&&$image_url?$image_url:($image_type==='avatar'?$avatar_url:''),
            'initials'=>$initials!==''?$initials:'ME',
            'catalog'=>$catalog,'avatar_urls'=>$avatar_urls,'avatar_key'=>$avatar_key,
            'theme'=>$this->app_theme(),'theme_post'=>admin_url('admin-post.php'),   // Dark mode (3.31.194): '' while off
            'profile_updated'=>sanitize_key($_GET['profile_updated']??''),'profile_error'=>sanitize_key($_GET['profile_error']??''),
            'password_updated'=>sanitize_key($_GET['password_updated']??''),'password_error'=>sanitize_key($_GET['password_error']??''),
            'urls'=>['schedule'=>$this->app_view_url('schedule'),'vacation'=>$this->app_view_url($this->leave_page_view()),'time'=>$this->app_view_url('time')],
        ]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }
}
