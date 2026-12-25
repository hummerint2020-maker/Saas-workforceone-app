<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Achievements\{BadgeArt,Best,Road,Season,StreakRules};

/**
 * How far to the next badge, and Beat Your Best (3.31.218, docs/tasks/achievements-season.md), each with its own switch, off by default. The
 * road is on the person's own My Profile only. Beat Your Best: their longest streak of the year before as a goal, and once a year the New best
 * badge when the running one passes it; only while the yearly season is on. Rules: src/Achievements/{Road,Best}.php.
 * View: templates/app/achievements-progress.php. Behaviour: tests/e2e_achievements_progress.py.
 */
trait EWS_Achievements_Progress_Trait {

    private function achievement_best_on(){ return (bool)$this->option('ews_achievements_beat_best'); }

    /** The site's day, for the road; asked only when one of the switches is on. The tests set another one. */
    private function achievement_today(){ return (string)apply_filters('ews_achievements_today',current_time('Y-m-d')); }

    /** The badges' progress for the person's own My Profile, '' while both switches are off. @param object[]|null $rows their badges (null = Achievements off) */
    private function achievement_progress($emp,$rows){
        $all=(bool)$this->option('ews_achievements_progress');
        if($rows===null || (!$all && !$this->achievement_best_on()))return '';
        try{
            $today=$this->achievement_today();$from=$this->achievement_season_from();$eid=(int)$emp->id;
            $held=Season::held($rows,$today,$from);
            $road=$this->achievement_road($emp,$rows,$held,$today,$all);
            $swaps=$all?$this->achievement_swap_progress($emp,$held,$today):null;
            return $road || $swaps?$this->render_template('app/achievements-progress',['road'=>$road,'swaps'=>$swaps]):'';
        }catch(\Throwable $e){
            $this->audit('achievement_progress_failed','employee_achievement',0,$e->getMessage());   // My Profile never fails for this
            return '';
        }
    }

    /** @return array<string,mixed>|null null = attendance is off, or there is nothing to reach */
    private function achievement_road($emp,array $rows,array $held,$today,$all){
        global $wpdb;
        $eid=(int)$emp->id;$from=$this->achievement_season_from();$year=(int)Season::year($today);
        if(!$this->employee_attendance_enabled($eid))return null;
        $defs=$all?$this->achievement_steps('attendance'):[];
        $best=$this->achievement_best_on() && Season::active($today,$from)?(int)($this->achievement_bests([$eid=>(int)$emp->wp_user_id],$year-1,$today)[$eid]??0):0;
        if($best<Best::MIN)$best=0;
        if(!$defs && !$best)return null;
        $working=array_map('intval',(array)$this->option('ews_working_days'));
        $floor=StreakRules::floor($today,$from);
        [$plan,$events]=$this->achievement_days_read([$eid],min($floor,$year.'-01-01'),$today);
        if($wpdb->last_error!=='' || (!empty($events[$eid]) && empty($plan[$eid])))return null;   // events and no plan at all: the plan was not read
        $state=$this->achievement_day_state($eid,$plan[$eid]??[],$events[$eid]??[],$this->company_leave_dates(min($floor,$year.'-01-01'),$today),true,function()use($eid){$this->shift_prime_people([$eid]);});
        $now=StreakRules::walkBack($today,$floor,$working,$state)['count'];
        $longest=StreakRules::longest($year.'-01-01',$today,$working,$state);
        $steps=[];$beaten=false;
        foreach($defs as $d)$steps[]=['days'=>(int)$d->threshold,'held'=>isset($held[(int)$d->id])];
        foreach($rows as $a)if($a->slug==='new-best' && isset($held[(int)$a->achievement_id]))$beaten=true;
        return ['now'=>$now,'longest'=>max($now,$longest),'best'=>$best,'best_year'=>$year-1,'badges'=>array_map([$this,'achievement_look'],$defs),
            'best_art'=>$this->option('ews_achievements_art')?BadgeArt::of('new-best',\WorkforceOne\Achievements\Builtin::ICONS['new-best']):'','road'=>Road::make($now,$longest,$steps,$best,$beaten)];
    }

    /** @return array{count:int,target:int,badge:array{name:string,icon:string,art:string}|null}|null null = no row: no swap badge, or someone who can swap with nobody */
    private function achievement_swap_progress($emp,array $held,$today){
        $defs=$this->achievement_steps('collaboration');
        if(!$defs)return null;
        $count=(int)($this->achievement_swap_counts([(int)$emp->id],$today)[(int)$emp->id]??0);
        if(!$count && empty($emp->department_id))return null;
        foreach($defs as $d)if(!isset($held[(int)$d->id]) && (int)$d->threshold>$count)return ['count'=>$count,'target'=>(int)$d->threshold,'badge'=>$this->achievement_look($d)];
        return ['count'=>$count,'target'=>0,'badge'=>null];
    }

    /** The active badges of a kind, the lowest first. @return object[] */
    private function achievement_steps($category){
        $defs=(array)$this->achievement_definitions($category);
        usort($defs,function($a,$b){return (int)$a->threshold<=>(int)$b->threshold;});
        return $defs;
    }

    /** A badge as the reader sees it. @return array{name:string,icon:string,art:string} */
    private function achievement_look($d){
        return ['name'=>$this->achievement_text($d)[0],'icon'=>(string)$d->icon,'art'=>$this->option('ews_achievements_art')?BadgeArt::of((string)$d->slug,(string)$d->icon):''];
    }

    /* ------------------------------------------------------------------ Beat Your Best */

    private function achievement_best_key(){ return $this->site_user_key('ews_best_streak'); }

    private function achievement_best_save($uid,$eid,$year,$days,$today){
        $new=Best::stamp((int)$year,(int)$eid,(int)$days,(string)$today);
        if($uid && Best::kept((string)get_user_meta($uid,$this->achievement_best_key(),true),(int)$year,(int)$eid,(string)$today)!==(int)$days)update_user_meta($uid,$this->achievement_best_key(),$new);
    }

    /**
     * The longest streak of a year for some people: as kept with their account, else worked out (25 people a read) and kept.
     * @param array<int,int> $users employee id => WordPress user; someone without one has no app and no goal
     * @param bool $fresh work them out though one is kept (before a badge is given for passing it)
     * @return array<int,int> employee id => days; without whoever could not be read
     */
    private function achievement_bests(array $users,$year,$today,$fresh=false){
        $users=array_filter(array_map('intval',$users));$out=[];$todo=[];
        if(count($users)>1)update_meta_cache('user',array_values($users));
        foreach($users as $eid=>$uid){
            $kept=$fresh?null:Best::kept((string)get_user_meta($uid,$this->achievement_best_key(),true),(int)$year,(int)$eid,(string)$today);
            if($kept===null)$todo[]=(int)$eid;else $out[(int)$eid]=$kept;
        }
        foreach(array_chunk($todo,25) as $ids){
            $days=$this->achievement_year_days($ids,(int)$year);
            foreach((array)$days as $eid=>$d){$out[$eid]=$d['streak'];$this->achievement_best_save($users[$eid],$eid,$year,$d['streak'],$today);}
            $this->working_hours_forget();   // a year of days for 25 people: not kept in memory for the whole cron run
        }
        return $out;
    }

    /** A day of a past year was closed, corrected or reset: its best is worked out again when it is next needed. */
    private function achievement_best_forget($eid,$day){
        if(!$eid || !$this->achievement_best_on() || Season::year($day)>=Season::year($this->achievement_today()))return;
        $emp=$this->people_employee($eid);
        if($emp && $emp->wp_user_id)delete_user_meta((int)$emp->wp_user_id,$this->achievement_best_key());
    }

    /**
     * After a day was closed: the New best badge for those whose streak passed their best of the year before. A normal day costs nothing: only
     * someone above the smallest goal is looked at.
     * @param array<int,int> $streaks employee id => days, as counted for the badges (exact below the highest of them)
     */
    private function achievement_best_check(array $streaks,$date,array $defs){
        if(!$this->achievement_best_on() || !Season::active($date,$this->achievement_season_from()))return;
        $streaks=array_filter($streaks,function($n){return $n>Best::MIN;});
        if(!$streaks)return;
        $this->achievement_after_saved(function()use($streaks,$date,$defs){
            $users=[];
            foreach(count($streaks)===1?[$this->people_employee((int)key($streaks))]:(array)$this->people_by_ids(array_keys($streaks)) as $e)if($e)$users[(int)$e->id]=(int)$e->wp_user_id;
            $year=(int)Season::year($date)-1;$top=max(array_map(function($d){return (int)$d->threshold;},$defs));
            $most=Best::possible($date,array_map('intval',(array)$this->option('ews_working_days')));
            $bests=$this->achievement_bests($users,$year,$this->achievement_today());$won=[];$recount=[];
            foreach($bests as $eid=>$best){
                if($best<Best::MIN)continue;
                if($streaks[$eid]>$best)$won[$eid]=$streaks[$eid];
                if($streaks[$eid]>=$top && $most>$best)$recount[$eid]=true;   // the count may have stopped at the highest badge
            }
            if(!$won && !$recount)return;
            $def=$this->achievement_best_definition();
            if(!$def)return;
            $free=array_filter($this->achievements_not_awarded(array_fill_keys(array_keys($won+$recount),[$def]),$date));
            $recount=array_intersect_key($recount,$free);
            if($recount)$won=$this->achievement_streaks(array_keys($recount),$date,$defs,false,true)+$won;
            $won=array_filter(array_intersect_key($won,$free),function($n,$eid)use($bests){return $n>$bests[$eid];},ARRAY_FILTER_USE_BOTH);
            if(!$won)return;
            // The badge comes once a year: against last year as it is now, not as it was kept (a night shift of 31 December closed since, a leave approved).
            $bests=$this->achievement_bests(array_intersect_key($users,$won),$year,$this->achievement_today(),true);
            foreach($won as $eid=>$n){
                $best=$bests[$eid]??null;
                if($best===null || $best<Best::MIN || $n<=$best)continue;
                $this->achievement_after_saved(function()use($eid,$def,$n,$date,$best,$year){
                    $this->award_achievement($eid,$def,$n,false,true,$date,function()use($n,$best,$year){
                        /* translators: %s: number of days */
                        $days=function($k){return sprintf(_n('%s day','%s days',$k,'workforce-one'),number_format_i18n($k));};
                        /* translators: %s: a number of days, as "24 days" */
                        return [sprintf(__('🎉 New best! %s','workforce-one'),$days($n)),
                            /* translators: 1: a year, 2: a number of days, as "23 days" */
                            sprintf(__('You beat your longest streak of %1$d, which was %2$s.','workforce-one'),$year,$days($best))];
                    });
                },$eid);
            }
        },0);
    }

    /** The New best badge, made the first time it is needed: a site that never turns it on has nothing new. */
    private function achievement_best_definition(){
        global $wpdb;
        $read=function()use($wpdb){return $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE slug='new-best' LIMIT 1",$wpdb->prefix.'ews_achievements'));};
        $def=$read();
        if($def)return $def;
        [$name,$description]=\WorkforceOne\Achievements\Builtin::STORED['new-best'];
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO %i (slug,name,description,category,rule_type,threshold,icon,badge_style,sort_order,active,created_at) VALUES ('new-best',%s,%s,'record','year_best',1,%s,'shield',45,1,%s)",
            $wpdb->prefix.'ews_achievements',$name,$description,\WorkforceOne\Achievements\Builtin::ICONS['new-best'],current_time('mysql')));
        return $read();
    }
}
