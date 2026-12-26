<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Achievements\{Season,StreakRules,YearCard};

/**
 * Year in review (3.31.217, docs/tasks/achievements-season.md): in January, a card at the top of the person's own My Profile about the year
 * that ended, and once a button on the Dashboard that leads to it. Off by default; while off both functions return '' before reading
 * anything. Rules: src/Achievements/YearCard.php. Views: templates/app/achievements-year.php. Behaviour: tests/e2e_year_card.py.
 */
trait EWS_Achievements_Year_Trait {

    /** An administrator looking at the card before January, with their own figures; nothing is saved. */
    private function achievement_year_previewing(){
        return !empty($_GET['wfo_year_preview']) && $this->can('ews_manage_settings'); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view: only the administrator's own page changes
    }

    /** @return array{today:string,year:int,preview:bool}|null null = nothing to show now */
    private function achievement_year_now(){
        $preview=$this->achievement_year_previewing();
        if((!$preview && !$this->option('ews_achievements_year_card')) || !$this->achievements_enabled())return null;
        /** The site's day; the tests set another one. */
        $today=(string)apply_filters('ews_year_card_today',current_time('Y-m-d'));
        $year=YearCard::endedYear($today)?:($preview?(int)Season::year($today):0);
        return $year?['today'=>$today,'year'=>$year,'preview'=>$preview]:null;
    }

    /**
     * One person's year. The longest streak is by the corrected rules (owner, 2026-12-25), so it is the number to beat the year after.
     * @return array{days:int,streak:int,helped:int,since:string}|null null = the days could not be read
     */
    private function achievement_year_figures($employee_id,$year){
        $nothing=['days'=>0,'streak'=>0,'helped'=>0,'since'=>''];
        if(!$this->employee_attendance_enabled((int)$employee_id))return $nothing;   // as in the reports
        $eid=(int)$employee_id;
        $y=$this->achievement_year_days([$eid],(int)$year);
        if($y===null || !isset($y[$eid]))return null;
        if(!$y[$eid]['days'])return $nothing;
        return $y[$eid]+['helped'=>(int)($this->achievement_swap_counts([$eid],$year.'-12-31',true)[$eid]??0)];
    }

    /**
     * Some people's days of a year, read together: the days present (as in the reports), the longest streak by the corrected rules, and since when.
     * Someone with events and no plan at all is left out: their plan was not read.
     * @return array<int,array{days:int,streak:int,since:string}>|null null = the days could not be read
     */
    private function achievement_year_days(array $ids,$year){
        global $wpdb;
        $from=$year.'-01-01';$to=$year.'-12-31';
        $working=array_map('intval',(array)$this->option('ews_working_days'));
        [$plans,$logs]=$this->achievement_days_read($ids,$from,$to);
        $failed=$wpdb->last_error!=='';
        $holidays=$this->company_leave_dates($from,$to);
        if($failed || $wpdb->last_error!=='')return null;
        $primed=false;$prime=function()use($ids,&$primed){if(!$primed){$this->shift_prime_people($ids);$primed=true;}};
        $out=[];
        foreach($ids as $eid){
            $plan=array_map('trim',$plans[$eid]??[]);$events=$logs[$eid]??[];
            if($events && !$plan)continue;
            $days=0;
            foreach($events as $date=>$e){
                $type=isset($e['in'],$plan[$date])?$this->schedule_type_config($plan[$date]):null;
                if($type && YearCard::present($date,$working,isset($holidays[$date]),(string)$type['attendance_rule'],!empty($type['requires_sign_in'])))$days++;
            }
            if(!$days){$out[$eid]=['days'=>0,'streak'=>0,'since'=>''];continue;}
            $known=array_merge(array_keys($plan),array_keys($events));
            $state=$this->achievement_day_state($eid,$plan,$events,$holidays,true,$prime,true);
            $out[$eid]=['days'=>$days,'streak'=>StreakRules::longest($from,min($to,current_time('Y-m-d')),$working,$state),'since'=>YearCard::since((string)min($known),(int)$year)];
        }
        return $out;
    }

    /** What the button did for this person, on any device (WordPress has read the user's meta already). */
    private function achievement_year_saved(){ return (string)get_user_meta(get_current_user_id(),$this->site_user_key('ews_year_card'),true); }

    private function achievement_year_stamp($now,$what){
        // A page the browser fetches ahead was not seen by anyone.
        $ahead=strtolower(sanitize_text_field(wp_unslash($_SERVER['HTTP_SEC_PURPOSE']??($_SERVER['HTTP_PURPOSE']??''))));
        if($now['preview'] || strpos($ahead,'prefetch')!==false)return;
        update_user_meta(get_current_user_id(),$this->site_user_key('ews_year_card'),YearCard::stamp($now['today'],$now['year'],$what));
    }

    /** The card, for the person's own My Profile. @param object[]|null $rows their badges (null while Achievements is off) */
    private function achievement_year_card($emp,$rows){
        $now=$this->achievement_year_now();
        if(!$now || $rows===null)return '';
        try{
            $f=$this->achievement_year_figures((int)$emp->id,$now['year']);
            if(!$f)return '';
            $sample=$now['preview'] && !$f['days'];
            if(!$now['preview'] && $this->achievement_best_on())$this->achievement_best_save((int)$emp->wp_user_id,(int)$emp->id,$now['year'],$f['streak'],$now['today']);   // the same number as the goal
            if($sample)$f=['days'=>221,'streak'=>34,'helped'=>3,'since'=>''];   // an administrator who does not sign in still sees what it looks like
            if(!$f['days'])return '';
            if(!YearCard::seen($now['year'],$this->achievement_year_saved()))$this->achievement_year_stamp($now,YearCard::DONE);
            $next=$now['year']+1;
            return $this->render_template('app/achievements-year',$f+['year'=>$now['year'],'badges'=>Season::group($rows)[$now['year']]??[],
                'season'=>!$now['preview'] && Season::active($next.'-01-01',$this->achievement_season_from())?$next:0,'preview'=>$now['preview'],'sample'=>$sample]);
        }catch(\Throwable $e){return $this->achievement_year_failed($e);}
    }

    /** The button to the card, on the Dashboard: on the first day the person opens it in the new year, until they see the card. */
    private function achievement_year_button($active){
        if($active!=='dashboard')return '';
        $now=$this->achievement_year_now();
        $emp=$now?$this->current_employee():null;
        if(!$emp)return '';
        try{
            if(!$now['preview']){
                $do=YearCard::button($now['today'],$now['year'],$this->achievement_year_saved());
                if($do===YearCard::NO)return '';
                if($do===YearCard::ASK){
                    $f=$this->achievement_year_figures((int)$emp->id,$now['year']);
                    if(!$f)return '';
                    $this->achievement_year_stamp($now,$f['days']?YearCard::OPEN:YearCard::NONE);
                    if(!$f['days'])return '';
                }
            }
            $url=$this->app_view_url('profile');
            if($now['preview'])$url=add_query_arg('wfo_year_preview','1',$url);
            return $this->render_template('app/achievements-year-button',['url'=>$url.'#wfo-year','year'=>$now['year']]);
        }catch(\Throwable $e){return $this->achievement_year_failed($e);}
    }

    /** The page the person asked for never fails for this. */
    private function achievement_year_failed($e){
        $this->audit('achievement_year_card_failed','employee_achievement',0,$e->getMessage());
        return '';
    }
}
