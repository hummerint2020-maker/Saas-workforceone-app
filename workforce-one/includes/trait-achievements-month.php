<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Achievements\{BadgeArt,Builtin,MonthRules,Season};
use WorkforceOne\Schedule\ShiftPeriods;

/**
 * The full month badge (3.31.219, docs/tasks/achievements-season.md), off by default: a month with no late day and no missing one. A job looks
 * at the month that ended once a day from 9:00 on days 1 to 10, and once more after them; a day corrected in that time gives it at once. Rules:
 * src/Achievements/MonthRules.php. View: templates/app/achievements-month.php. Behaviour: tests/e2e_achievements_month.py.
 */
trait EWS_Achievements_Month_Trait {

    /** The switch is autoloaded, so asking costs no query on any page. */
    private function achievement_month_on(){
        $all=wp_load_alloptions();
        return !empty($all['ews_achievements_full_month']) && $this->achievements_enabled();
    }

    /** Its hourly job, only while it is on. */
    public function achievement_month_schedule(){
        if($this->achievement_month_on() && wp_next_scheduled('ews_achievements_month_tick')===false)wp_schedule_event(time()+210,'hourly','ews_achievements_month_tick');
    }

    /** Turned on: the first month it counts. Turned off: its job goes. */
    private function achievement_month_switched($on){
        delete_option('ews_achievements_month_state');delete_option('ews_achievements_month_late');
        if($on)update_option('ews_achievements_full_month_from',MonthRules::firstFor($this->achievement_today()),false);
        else wp_unschedule_hook('ews_achievements_month_tick');
    }

    /** The job: one pass over the active people a day, 100 at a time. After a hundred that ended past 20 seconds it stops, and goes on a minute later from there. */
    public function achievement_month_tick(){
        global $wpdb;
        if(!$this->achievement_month_on()){wp_unschedule_hook('ews_achievements_month_tick');return;}
        $today=$this->achievement_today();
        $due=MonthRules::due($today,(string)$this->option('ews_achievements_full_month_from'));
        if(!$due)return;
        $this->ews_with_lock('achievements_month',function()use($today,$due,$wpdb){
            wp_cache_delete('ews_achievements_month_state','options');wp_cache_delete('notoptions','options');   // as it is now, not as this request read it before the lock
            $state=(array)get_option('ews_achievements_month_state',[]);
            $after=MonthRules::start($today,$due['month'],$state);
            if($after===null)return;
            /** The hour (0 to 23, site time) from which a day's badges are given. */
            if(($state['day']??'')!==$today && (int)current_time('G')<(int)apply_filters('ews_achievements_month_hour',MonthRules::HOUR))return;
            $ids=array_filter(array_map('intval',(array)$this->people_active_ids(true)),function($id)use($after){return $id>$after;});
            if($wpdb->last_error!=='')return;   // the people could not be read: again in an hour
            $unsaved=$after?(int)($state['unsaved']??0):0;
            // Passes in a row with a badge that could not be saved: counted anew for the closing pass, which has its own hours to try again.
            $tries=($state['month']??'')===$due['month'] && ($due['open'] || (string)($state['day']??'')>=substr($due['closes'],0,10))?(int)($state['tries']??0):0;
            /** Seconds after which a run starts no further hundred. */
            $stop=microtime(true)+(int)apply_filters('ews_achievements_month_seconds',20);
            sort($ids);$groups=array_chunk($ids,100);
            foreach($groups as $i=>$group){
                $left=$this->achievement_month_people($group,$due);
                if($left===null)return;   // the days could not be read: the same people again in an hour
                $unsaved+=$left;
                $this->working_hours_forget();
                update_option('ews_achievements_month_state',['month'=>$due['month'],'day'=>$today,'after'=>max($group),'done'=>false,'unsaved'=>$unsaved,'tries'=>$tries],false);
                if(isset($groups[$i+1]) && microtime(true)>$stop){wp_schedule_single_event(time()+60,'ews_achievements_month_tick',['more']);return;}
            }
            // A badge that could not be saved: everybody is looked at again in an hour, also after the last day.
            update_option('ews_achievements_month_state',['month'=>$due['month'],'day'=>$today,'after'=>0,'done'=>true,'unsaved'=>0,'tries'=>$unsaved?$tries+1:0],false);
            if(!$due['open'] && !$unsaved)delete_option('ews_achievements_month_late');
        },null,0);
    }

    /**
     * The people whose month was changed after it closed, for the pass that follows: their days are not as they were then.
     * @return array<int,true>|null employee id => true; null = could not be read
     */
    private function achievement_month_late(array $due){
        global $wpdb;
        wp_cache_delete('ews_achievements_month_late','options');wp_cache_delete('notoptions','options');   // another request may have noted one since
        $late=(array)get_option('ews_achievements_month_late',[]);
        $ids=($late['month']??'')===$due['month']?(array)($late['ids']??[]):[];
        $wpdb->last_error='';
        $ids=array_merge($ids,$this->services()->scheduleDays()->changedSince($due['first'],$due['last'],$due['closes']));   // a leave approved, a plan changed
        return $wpdb->last_error===''?array_fill_keys(array_map('intval',$ids),true):null;
    }

    /**
     * A day of the month that ended was corrected: in time, its badge at once. After that it is noted until the closing pass is over, which must
     * not count it (an edited record does not say when it was edited).
     */
    private function achievement_month_corrected($eid,$day){
        if(!$this->achievement_month_on())return;
        $due=MonthRules::due($this->achievement_today(),(string)$this->option('ews_achievements_full_month_from'));
        if(!$due || $day<$due['first'] || $day>$due['last'])return;
        if(!$due['open']){
            if(MonthRules::start($this->achievement_today(),$due['month'],(array)get_option('ews_achievements_month_state',[]))===null)return;
            $this->ews_with_lock('achievements_month_late',function()use($eid,$due){
                wp_cache_delete('ews_achievements_month_late','options');wp_cache_delete('notoptions','options');
                $late=(array)get_option('ews_achievements_month_late',[]);
                $ids=($late['month']??'')===$due['month']?(array)($late['ids']??[]):[];
                if(!in_array((int)$eid,$ids,true))update_option('ews_achievements_month_late',['month'=>$due['month'],'ids'=>array_merge($ids,[(int)$eid])],false);
            },null,5);
            return;
        }
        if(!$this->people_employee($eid,true) || !$this->employee_attendance_enabled($eid))return;
        $this->achievement_month_people([(int)$eid],$due);
    }

    /**
     * Gives the month to those of these people who earned it and do not have it.
     * @param int[] $ids active, with attendance on
     * @param array{month:string,first:string,last:string,open:bool,closes:string} $due
     * @return int|null how many badges could not be saved; null = the days could not be read, or the badge could not be made
     */
    private function achievement_month_people(array $ids,array $due){
        global $wpdb;
        $ids=$this->achievement_month_without($ids,$due['month']);
        if(!$ids)return $ids===null?null:0;
        [$plan,$events,$failed]=$this->achievement_days_read($ids,$due['first'],$due['last']);
        if($failed)return null;
        $holidays=[];
        foreach($this->services()->scheduleDays()->companyHolidays($due['first'],$due['last']) as $h)if($due['open'] || (string)$h->created_at<$due['closes'])$holidays[(string)$h->event_date]=true;
        if($wpdb->last_error!=='')return null;
        $working=array_map('intval',(array)$this->option('ews_working_days'));
        $ids=array_filter($ids,function($eid)use($events){return count($events[$eid]??[])>=MonthRules::MIN;});
        if(!$ids)return 0;
        // Each person's shift, then its history: without them a late day would be measured with other hours. One read each, checked apart.
        foreach(['people_shift_ids','shift_prime_people'] as $read){
            $wpdb->last_error='';
            $this->$read($ids);
            if($wpdb->last_error!=='')return null;
        }
        $give=[];
        foreach($ids as $eid){
            $this->achievement_after_saved(function()use($eid,$plan,$events,$holidays,$working,$due,&$give){
                $r=MonthRules::judge($due['first'],$due['last'],$working,$this->achievement_day_state($eid,array_map('trim',$plan[$eid]??[]),$events[$eid],$holidays,false,static function(){}),
                    function()use($eid,$due){return $this->attendance_day($eid)===$due['last'];});
                if($r['result']===MonthRules::GIVE)$give[$eid]=$r['worked'];
            },$eid);
        }
        if($give && !$due['open']){
            // The month is closed: what was changed since does not count. Asked after the days were read, so nothing falls between the two.
            $late=$this->achievement_month_late($due);
            if($late===null)return null;
            $out=array_keys(array_filter($give,function($eid)use($late,$due){
                return isset($late[$eid]) || array_filter($this->shift_periods_of($eid),function($s)use($due){   // a shift set since for days of the month; the first row of a history only says what was before
                    return $s['created_at']>=$due['closes'] && $s['from']<=$due['last'] && $s['from']!==ShiftPeriods::BEGINNING;
                });
            },ARRAY_FILTER_USE_KEY));
            if($out)$this->audit('achievement_month_left_out','employee_achievement',0,$due['month'].': '.count($out).' full now, but changed after the month closed, so no badge; employees '.implode(', ',$out));
            $give=array_diff_key($give,array_flip($out));
        }
        if(!$give)return 0;
        $def=$this->achievement_month_definition();
        if(!$def)return null;
        foreach($give as $eid=>$worked)$this->achievement_after_saved(function()use($eid,$def,$worked,$due){$this->achievement_month_give($eid,$def,$worked,$due);},$eid);
        $left=$this->achievement_month_without(array_keys($give),$due['month']);   // saved, by this run or another one
        return count($left===null?$give:$left);
    }

    /** Those of these people without the badge of a month. @param int[] $ids @return int[]|null null = could not be read */
    private function achievement_month_without(array $ids,$month){
        global $wpdb;
        $in=implode(',',array_map('absint',$ids));
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own tables; the IN list holds integers only
        $have=$wpdb->get_col($wpdb->prepare("SELECT a.employee_id FROM {$wpdb->prefix}ews_employee_achievements a INNER JOIN {$wpdb->prefix}ews_achievements d ON d.id=a.achievement_id WHERE d.slug=%s AND a.period=%s AND a.employee_id IN ({$in})",MonthRules::SLUG,$month));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->last_error!==''?null:array_values(array_diff(array_map('intval',$ids),array_map('intval',(array)$have)));
    }

    private function achievement_month_give($eid,$def,$worked,array $due){
        $this->award_achievement($eid,$def,$worked,false,true,$due['last'],function()use($worked,$due){
            $month=date_i18n('F',strtotime($due['last'].' 12:00:00'));
            /* translators: %s: a month's name */
            return [sprintf(__('🎉 A full %s!','workforce-one'),$month),
                /* translators: 1: number of days, 2: a month's name */
                sprintf(_n('%1$s day in %2$s, never late and never absent.','%1$s days in %2$s, never late and never absent.',$worked,'workforce-one'),number_format_i18n($worked),$month)];
        },$due['month']);
    }

    /** The badge, made the first time it is given: a site that never turns it on has nothing new. */
    private function achievement_month_definition(){
        global $wpdb;
        $read=function()use($wpdb){return $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE slug=%s LIMIT 1",$wpdb->prefix.'ews_achievements',MonthRules::SLUG));};
        $def=$read();
        if($def)return $def;
        [$name,$description]=Builtin::STORED[MonthRules::SLUG];
        // Its own category: the attendance badges are thresholds of a streak.
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO %i (slug,name,description,category,rule_type,threshold,icon,badge_style,sort_order,active,created_at) VALUES (%s,%s,%s,'month','full_month',%d,%s,'circle',46,1,%s)",
            $wpdb->prefix.'ews_achievements',MonthRules::SLUG,$name,$description,MonthRules::MIN,Builtin::ICONS[MonthRules::SLUG],current_time('mysql')));
        $this->invalidate_achievement_definitions_cache();
        return $read();
    }

    /** "January 2027", for an award of a month; '' for any other. */
    private function achievement_month_label($award){
        return MonthRules::is($award) && preg_match('/^\d{4}-\d\d$/',(string)($award->period??''))?date_i18n('F Y',strtotime($award->period.'-15 12:00:00')):'';
    }

    /**
     * The full months of a profile, a card a year, the newest first. The person sees the year's twelve months, a colleague only the full ones:
     * a month that is not full never says why.
     * @param object[] $rows their badges
     * @return array<int,string> year => HTML; nothing for someone without one, but the person's own first card while it is on
     */
    private function achievement_month_cards(array $rows,$employee_id,$mine,$today){
        $years=MonthRules::byYear($rows);$year=(int)substr($today,0,4);
        $first=$mine && !isset($years[$year]) && $this->achievement_month_on() && substr($today,0,7)>=(string)$this->option('ews_achievements_full_month_from') && $this->employee_attendance_enabled((int)$employee_id);
        $before=(bool)$years;
        if($first){$years[$year]=[];krsort($years);}
        if(!$years)return [];
        $icon=Builtin::ICONS[MonthRules::SLUG];$title=$this->achievement_text((object)['slug'=>MonthRules::SLUG,'name'=>Builtin::STORED[MonthRules::SLUG][0],'description'=>Builtin::STORED[MonthRules::SLUG][1]])[0];
        $art=$this->option('ews_achievements_art')?BadgeArt::of(MonthRules::SLUG,$icon):'';
        $names=[];for($m=1;$m<=12;$m++)$names[$m]=date_i18n('M',strtotime(sprintf('2027-%02d-15 12:00:00',$m)));
        $out=[];
        foreach($years as $y=>$months)$out[$y]=$this->render_template('app/achievements-month',['title'=>$title,'icon'=>$icon,'art'=>$art,'year'=>$y,'months'=>$months,'before'=>$before,'dated'=>!Season::active($today,$this->achievement_season_from()),'names'=>$names,'mine'=>(bool)$mine,'now'=>$y===$year?(int)substr($today,5,2):0]);
        return $out;
    }
}
