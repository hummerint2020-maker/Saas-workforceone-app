<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Achievements\{BadgeArt,Builtin,MonthRules,Season,StreakRules};
use WorkforceOne\Attendance\Lateness;

trait EWS_Achievements_Trait {

    private static $ews_achievements_schema_ready = false;
    private static $ews_achievement_definitions_cache = [];
    private $ews_achievement_evaluated = [];

    private function invalidate_achievement_definitions_cache(){
        self::$ews_achievement_definitions_cache=[];
    }

    private function ensure_achievements_schema(){
        if($this->ews_schema_is_current())return;
        if(self::$ews_achievements_schema_ready)return;
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $c=$wpdb->get_charset_collate();
        $defs=$wpdb->prefix.'ews_achievements';
        $awards=$wpdb->prefix.'ews_employee_achievements';
        // icon has no emoji default: MariaDB kept it as '?' and dbDelta reset it on every upgrade (3.31.73); every insert sets it.
        dbDelta("CREATE TABLE {$defs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            slug VARCHAR(80) NOT NULL,
            name VARCHAR(120) NOT NULL,
            description TEXT NOT NULL,
            category VARCHAR(40) NOT NULL,
            rule_type VARCHAR(30) NOT NULL,
            threshold INT UNSIGNED NOT NULL DEFAULT 1,
            icon VARCHAR(20) NOT NULL DEFAULT '',
            badge_style VARCHAR(20) NOT NULL DEFAULT 'circle',
            sort_order INT NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id), UNIQUE KEY slug(slug), KEY category_active(category,active)
        ) {$c};");
        dbDelta("CREATE TABLE {$awards} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            employee_id BIGINT UNSIGNED NOT NULL,
            achievement_id BIGINT UNSIGNED NOT NULL,
            earned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            metric_value INT UNSIGNED NOT NULL DEFAULT 0,
            period VARCHAR(7) NOT NULL DEFAULT '',
            PRIMARY KEY(id), UNIQUE KEY employee_achievement_period(employee_id,achievement_id,period),
            KEY employee_earned(employee_id,earned_at), KEY achievement_id(achievement_id)
        ) {$c};");
        $this->achievements_period_upgrade($awards,$defs);

        $seed=[
            ['attendance-5','Perfect Start','5 consecutive working days with on-time attendance.','attendance','streak',5,'🏅','circle',10],
            ['attendance-10','Consistency','10 consecutive working days with on-time attendance.','attendance','streak',10,'🔥','shield',20],
            ['attendance-20','Attendance Pro','20 consecutive working days with on-time attendance.','attendance','streak',20,'💎','star',30],
            ['attendance-50','Attendance Master','50 consecutive working days with on-time attendance.','attendance','streak',50,'👑','ribbon',40],
            ['swap-1','Team Player','Helped a teammate by completing a successful schedule swap.','collaboration','swap_milestone',1,'🤝','circle',50],
            ['swap-5','Helpful Teammate','Completed 5 successful schedule swaps with teammates.','collaboration','swap_milestone',5,'🌟','shield',60],
            ['swap-10','Team Supporter','Completed 10 successful schedule swaps with teammates.','collaboration','swap_milestone',10,'🏆','star',70],
            ['swap-25','Collaboration Champion','Completed 25 successful schedule swaps with teammates.','collaboration','swap_milestone',25,'💎','ribbon',80],
        ];
        foreach($seed as $r){
            $exists=$wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE slug=%s LIMIT 1",$defs,$r[0]));
            if(!$exists){
                $wpdb->insert($defs,[
                    'slug'=>$r[0],'name'=>$r[1],'description'=>$r[2],'category'=>$r[3],
                    'rule_type'=>$r[4],'threshold'=>$r[5],'icon'=>$r[6],'badge_style'=>$r[7],'sort_order'=>$r[8],
                    'active'=>1,'created_at'=>current_time('mysql')
                ],['%s','%s','%s','%s','%s','%d','%s','%s','%d','%d','%s']);
            }
        }
        self::$ews_achievements_schema_ready=true;
    }

    /**
     * 3.31.216: an award belongs to a year (period), and a badge can be earned once a year. Safe to run again after a stop at any point: the
     * rows with no year get theirs, then the old key (once for life) goes, once the new one is in place (dbDelta never drops a key). Not on
     * SQLite, whose keys cannot be swapped: a badge is then earned once for life there, as before.
     */
    private function achievements_period_upgrade($awards,$defs){
        global $wpdb;
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, the rest fixed text
        if(!$wpdb->get_var("SHOW COLUMNS FROM {$awards} LIKE 'period'"))return;   // the ALTER failed: SchemaCheck reports it
        // Updated after 1 January: a streak longer than the year is old was worked in the year before.
        $wpdb->last_error='';
        $wpdb->query("UPDATE IGNORE {$awards} SET period=YEAR(earned_at)-1 WHERE period='' AND earned_at>='2027-01-01' AND metric_value>DAYOFYEAR(earned_at) AND achievement_id IN (SELECT id FROM {$defs} WHERE category='attendance')");
        if($wpdb->last_error==='')$wpdb->query("UPDATE IGNORE {$awards} SET period=YEAR(earned_at) WHERE period=''");
        if($wpdb->last_error!=='')$this->ews_step_errors[]='ews_employee_achievements.period: '.$wpdb->last_error;   // the seed's queries below would clear it
        if(!(defined('DB_ENGINE') && DB_ENGINE==='sqlite')){
            $keys=(array)$wpdb->get_col("SHOW INDEX FROM {$awards}",2);
            if(in_array('employee_achievement_period',$keys,true) && in_array('employee_achievement',$keys,true))$wpdb->query("ALTER TABLE {$awards} DROP INDEX employee_achievement");
        }
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    /** The season turned on in January of its first year: a streak badge given these days for days of December belongs to the year before. */
    private function achievements_season_started(){
        global $wpdb;
        $year=(string)(int)current_time('Y');
        if((int)$this->option('ews_achievements_season_from')!==(int)$year)return;
        $wpdb->query($wpdb->prepare("UPDATE IGNORE {$wpdb->prefix}ews_employee_achievements SET period=%s WHERE period=%s AND metric_value>DAYOFYEAR(earned_at) AND achievement_id IN (SELECT id FROM {$wpdb->prefix}ews_achievements WHERE category='attendance')",(string)((int)$year-1),$year));
    }

    /** The first season's year, 0 while the yearly season is off. */
    private function achievement_season_from(){ return $this->option('ews_achievements_season')?(int)$this->option('ews_achievements_season_from'):0; }

    /**
     * What a profile in the app shows: the awards (null while the feature is off) and, once the first season has started, the same by year
     * (null before it and while the season is off: the plain list).
     * The full months (3.31.219) have cards of their own: 'months' their HTML for the plain list, 'list' the badges beside them.
     * @return array{rows:object[]|null,season:array{year:int,count:int,html:string}|null,list:object[],months:string}
     */
    private function profile_achievements($employee_id,$mine){
        if(!$this->achievements_enabled())return ['rows'=>null,'season'=>null,'list'=>[],'months'=>''];
        $rows=$this->employee_achievements($employee_id);$today=current_time('Y-m-d');
        $art=(bool)$this->option('ews_achievements_art');
        foreach($rows as $a){
            [$a->name,$a->description]=$this->achievement_text($a);   // in the app; wp-admin stays English
            if($art)$a->art=BadgeArt::of((string)$a->slug,(string)$a->icon);   // the drawn badges (3.31.218): '' = its emoji
        }
        $cards=$this->achievement_month_cards($rows,$employee_id,$mine,$today);
        if(!Season::active($today,$this->achievement_season_from()))return ['rows'=>$rows,'season'=>null,'list'=>$cards?MonthRules::others($rows):$rows,'months'=>implode('',$cards)];
        $year=(int)Season::year($today);$by_year=Season::group($rows);
        return ['rows'=>$rows,'list'=>[],'months'=>'','season'=>['year'=>$year,'count'=>count($by_year[$year]??[]),'html'=>$this->render_template('app/achievements-season',['season_year'=>$year,'by_year'=>$by_year,'mine'=>(bool)$mine,'month_cards'=>$cards])]];
    }

    /** What a person reads for a badge: a built-in one in their language, anything else as it was typed. @return array{0:string,1:string} name, description */
    private function achievement_text($a){
        return Builtin::text((string)$a->slug,(string)$a->name,(string)$a->description,[
            'attendance-5'=>[__('Perfect Start','workforce-one'),__('5 consecutive working days with on-time attendance.','workforce-one')],
            'attendance-10'=>[__('Consistency','workforce-one'),__('10 consecutive working days with on-time attendance.','workforce-one')],
            'attendance-20'=>[__('Attendance Pro','workforce-one'),__('20 consecutive working days with on-time attendance.','workforce-one')],
            'attendance-50'=>[__('Attendance Master','workforce-one'),__('50 consecutive working days with on-time attendance.','workforce-one')],
            'swap-1'=>[__('Team Player','workforce-one'),__('Helped a teammate by completing a successful schedule swap.','workforce-one')],
            'swap-5'=>[__('Helpful Teammate','workforce-one'),__('Completed 5 successful schedule swaps with teammates.','workforce-one')],
            'swap-10'=>[__('Team Supporter','workforce-one'),__('Completed 10 successful schedule swaps with teammates.','workforce-one')],
            'swap-25'=>[__('Collaboration Champion','workforce-one'),__('Completed 25 successful schedule swaps with teammates.','workforce-one')],
            'new-best'=>[__('New best','workforce-one'),__('A longer on-time streak than in the year before.','workforce-one')],
            'month-full'=>[__('Full month','workforce-one'),__('A month with no late day and no absence.','workforce-one')],
        ]);
    }

    private function achievements_enabled(){ return (bool)$this->option('ews_feature_achievements'); }

    private function achievement_definitions($category=''){
        if(!$this->achievements_enabled()) return [];
        $key=$category!==''?sanitize_key($category):'__all';
        if(array_key_exists($key,self::$ews_achievement_definitions_cache))return self::$ews_achievement_definitions_cache[$key];
        global $wpdb;
        $this->ensure_achievements_schema();
        $table=$wpdb->prefix.'ews_achievements';
        if($category){
            return self::$ews_achievement_definitions_cache[$key]=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE active=1 AND category=%s ORDER BY sort_order ASC,id ASC",$table,sanitize_key($category)));
        }
        return self::$ews_achievement_definitions_cache[$key]=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE active=1 ORDER BY sort_order ASC,id ASC",$table));
    }

    private function achievement_awarded($employee_id,$achievement_id){
        global $wpdb;
        $table=$wpdb->prefix.'ews_employee_achievements';
        return (bool)$wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE employee_id=%d AND achievement_id=%d LIMIT 1",$table,$employee_id,$achievement_id));
    }

    /**
     * @param string $day the day it was earned ('' = today): the award belongs to its year
     * @param (callable():array{0:string,1:string})|null $words the notice's title and text, in the receiver's language (null = the usual ones)
     * @param string $month the month it belongs to, 'Y-m' ('' = a year's badge)
     */
    private function award_achievement($employee_id,$achievement,$metric_value=0,$force=false,$skip_awarded_check=false,$day='',?callable $words=null,$month=''){
        if(!$this->achievements_enabled() && !$force)return false;
        global $wpdb;
        if(!$employee_id || !$achievement || (!$skip_awarded_check && $this->achievement_awarded($employee_id,(int)$achievement->id)))return false;
        $emp=$this->people_employee($employee_id);
        if(!$emp)return false;
        $table=$wpdb->prefix.'ews_employee_achievements';
        $ok=$wpdb->insert($table,[
            'employee_id'=>(int)$employee_id,'achievement_id'=>(int)$achievement->id,
            'earned_at'=>current_time('mysql'),'metric_value'=>(int)$metric_value,'period'=>$month!==''?$month:Season::year($day!==''?$day:current_time('Y-m-d'))
        ],['%d','%d','%s','%d','%s']);
        if($ok===false){
            if(stripos((string)$wpdb->last_error,'Duplicate')!==false)return false;
            if(method_exists($this,'audit')){
                $this->audit('achievement_award_failed','employee_achievement',0,
                    'emp='.(int)$employee_id.' ach='.(int)$achievement->id.' err='.$wpdb->last_error);
            }
            return false;
        }

        $award_id=(int)$wpdb->insert_id;
        $uid=(int)$emp->wp_user_id;
        if($uid){
            $switched=switch_to_locale(get_user_locale($uid));   // in the receiver's language: someone else's action may give it (a swap, a grant)
            [$name,$description]=$this->achievement_text($achievement);
            [$title,$text]=$words?$words():[__('🎉 Achievement Unlocked!','workforce-one'),sprintf('%s %s — %s',$achievement->icon,$name,$description)];
            $this->notify($uid,'achievement',$title,$text,['entity_id'=>(int)$achievement->id,'url'=>add_query_arg('ews_view','profile',$this->app_home_url())]);
            if($switched)restore_previous_locale();
        }
        $this->audit('achievement_earned','employee_achievement',$award_id,sprintf('%s earned %s (%s)',$emp->name,$achievement->name,$achievement->slug).($month!==''?' '.$month:''));
        return true;
    }

    /** The plan and the live Sign In / Out events of some people over some days, one read each. @return array{0:array<int,array<string,string>>,1:array<int,array<string,array<string,mixed>>>,2:bool} the last: one of the reads failed */
    private function achievement_days_read(array $ids,$start,$end){
        global $wpdb;
        $in=implode(',',array_map('absint',$ids));$plan=[];$events=[];
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names are the plugin's own, built from $wpdb->prefix; the IN list holds integers only; tl_live() is a fixed condition
        foreach((array)$wpdb->get_results($wpdb->prepare("SELECT employee_id,work_date,status FROM {$this->schedule} WHERE employee_id IN ({$in}) AND work_date BETWEEN %s AND %s",$start,$end)) as $r)$plan[(int)$r->employee_id][(string)$r->work_date]=(string)$r->status;
        $failed=$wpdb->last_error!=='';
        $rows=(array)$wpdb->get_results($wpdb->prepare("SELECT employee_id,work_date,event_type,event_at FROM {$this->time_logs} WHERE employee_id IN ({$in}) AND work_date BETWEEN %s AND %s AND event_type IN ('sign_in','late_sign_in','sign_out')".$this->tl_live()." ORDER BY event_at ASC",$start,$end));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
        foreach($rows as $r){
            $d=&$events[(int)$r->employee_id][(string)$r->work_date];
            if($r->event_type==='sign_out'){if(empty($d['out']))$d['out']=(string)$r->event_at;}
            elseif(empty($d['in'])){$d['in']=(string)$r->event_at;$d['late_event']=$r->event_type==='late_sign_in';}
            unset($d);
        }
        return [$plan,$events,$failed || $wpdb->last_error!==''];
    }

    /**
     * The streak of on-time days up to a day, for some people (rules: StreakRules). Read in windows as long as the highest badge needs; from
     * 2027 on, a streak that reaches the start of its window without an end is followed further back (days off and leaves are passed over).
     * @param bool $live a day whose shift is still running does not end the streak (the admin page); false for a Sign Out, which closes its day
     * @param bool $exact count to the end, not only as far as the highest badge (Beat Your Best): the whole year in one read, 25 people at a time
     * @return array<int,int> employee id => days
     */
    private function achievement_streaks(array $ids,$through,array $defs,$live=false,$exact=false){
        $ids=array_values(array_unique(array_filter(array_map('absint',$ids))));
        $out=array_fill_keys($ids,0);
        $working=array_map('intval',(array)$this->option('ews_working_days'));
        if(!$ids || !$working || !preg_match('/^\d{4}-\d\d-\d\d$/',(string)$through))return $out;
        $target=1;foreach($defs as $d)$target=max($target,(int)$d->threshold);
        $window=$exact?370:max(7,min(370,(int)ceil(($target*7)/count($working))+7));
        if($exact)$target=PHP_INT_MAX;
        $back=function($day,$n){return gmdate('Y-m-d',strtotime($day.' 12:00:00 UTC')-$n*DAY_IN_SECONDS);};
        $new=(string)$through>=StreakRules::SINCE;
        $floor=$new?StreakRules::floor((string)$through,$this->achievement_season_from()):$back($through,$window-1);
        foreach(array_chunk($ids,$exact?25:200) as $left){
            $group=$left;$primed=false;
            $prime=function()use($group,&$primed){if(!$primed){$this->shift_prime_people($group);$primed=true;}};   // everyone's shift in one read, only when a day asks for it
            for($to=(string)$through;$left && $to>=$floor;$to=$back($from,1)){
                $from=max($floor,$back($to,$window-1));
                [$plan,$events]=$this->achievement_days_read($left,$from,$to);
                $holidays=$this->company_leave_dates($from,$to);
                foreach($left as $k=>$eid){
                    $r=StreakRules::walkBack($to,$from,$working,$this->achievement_day_state($eid,$plan[$eid]??[],$events[$eid]??[],$holidays,$live,$prime));
                    $out[$eid]+=$r['count'];
                    if($r['ended'] || $out[$eid]>=$target || empty($plan[$eid]))unset($left[$k]);   // nothing planned in a whole window: before they joined
                }
            }
            if($exact)$this->working_hours_forget();
        }
        return $out;
    }

    /**
     * What each day does to one person's streak, from the days read (StreakRules::day()).
     * @param bool $live a day whose shift is still running is passed over
     * @param callable():void $prime reads the shifts, once, when a day asks for them
     * @param bool $corrected the rules of 2027 for the days before it too
     * @return callable(string):string
     */
    private function achievement_day_state($eid,array $plan,array $events,array $holidays,$live,callable $prime,$corrected=false){
        $today=current_time('Y-m-d');$yesterday=gmdate('Y-m-d',strtotime($today.' 12:00:00 UTC')-DAY_IN_SECONDS);
        return function($date)use($eid,$plan,$events,$holidays,$live,$today,$yesterday,$prime,$corrected){
            $status=$plan[$date]??null;$type=$status===null?null:$this->schedule_type_config($status);$e=$events[$date]??[];
            return StreakRules::day($date,['status'=>$status,'rule'=>$type?(string)$type['attendance_rule']:null,'needs_in'=>$type && !empty($type['requires_sign_in']),
                'holiday'=>isset($holidays[$date]),'in'=>$e['in']??null,'out'=>$e['out']??null,'late_event'=>!empty($e['late_event'])],
                function()use($eid,$date,$e,$prime){$prime();$h=$this->working_hours($eid,$date);return Lateness::isLate((int)strtotime($e['in']),Lateness::shiftStart($date,(string)$h['start']),(int)$this->attendance_grace_period($eid,$date));},
                function()use($eid,$date,$live,$today,$yesterday,$prime){
                    if(!$live || $date<$yesterday)return false;   // only last night's shift can still be running
                    if($date>=$today)return true;
                    $prime();return $date===$this->attendance_day($eid);
                },(bool)$corrected);
        };
    }

    /** SQL: the awards that keep a badge from being given again on this day (Season::blocking()). */
    private function achievement_blocking_sql($day){
        global $wpdb;
        [$cmp,$year]=Season::blocking((string)$day,$this->achievement_season_from());
        return $cmp===''?'':$wpdb->prepare($cmp==='='?' AND LEFT(period,4)=%s':' AND LEFT(period,4)<%s',$year);
    }

    /**
     * The definitions of these each person does not have yet for this day's season, one read for all of them.
     * @param array<int,object[]> $eligible employee id => definitions
     * @return array<int,object[]>
     */
    private function achievements_not_awarded(array $eligible,$day){
        $eligible=array_filter($eligible);
        if(!$eligible)return [];
        global $wpdb;$ids=[];$have=[];
        foreach($eligible as $list)foreach($list as $a)$ids[(int)$a->id]=(int)$a->id;
        $people=implode(',',array_map('absint',array_keys($eligible)));$ids=implode(',',$ids);
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- the plugin's own table; the IN lists hold integers only; the last part is prepared by achievement_blocking_sql()
        foreach((array)$wpdb->get_results("SELECT employee_id,achievement_id FROM {$wpdb->prefix}ews_employee_achievements WHERE employee_id IN ({$people}) AND achievement_id IN ({$ids})".$this->achievement_blocking_sql($day)) as $r)$have[(int)$r->employee_id][(int)$r->achievement_id]=true;
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
        foreach($eligible as $eid=>$list)$eligible[$eid]=array_values(array_filter($list,function($a)use($have,$eid){return !isset($have[(int)$eid][(int)$a->id]);}));
        return $eligible;
    }

    /** Gives badges after something else was saved: a failure here (another plugin's hook on a notification) never undoes or hides that. @param callable():void $give */
    private function achievement_after_saved(callable $give,$employee_id){
        try{$give();}
        catch(\Throwable $e){$this->audit('achievement_award_failed','employee_achievement',0,'emp='.(int)$employee_id.' err='.$e->getMessage());}
    }

    /** The badges a closed attendance day earned: after a Sign Out. */
    private function achievement_evaluate_attendance($employee_id,$date){
        if($this->employee_attendance_enabled((int)$employee_id))$this->achievement_evaluate_people([$employee_id],$date);
    }

    /** The same for many people signed out of one day at once (Auto Attendance), whose attendance is on: their days, and what they have, are read together. */
    private function achievement_evaluate_people(array $ids,$date){
        if(!$this->achievements_enabled())return;
        $left=[];
        foreach(array_unique(array_filter(array_map('absint',$ids))) as $eid){
            $key=$eid.'|'.sanitize_text_field($date);
            if(isset($this->ews_achievement_evaluated[$key]))continue;
            $this->ews_achievement_evaluated[$key]=true;
            $left[]=$eid;
            $this->achievement_best_forget($eid,(string)$date);   // the night of 31 December, closed on 1 January
        }
        if(!$left)return;
        $achievements=(array)$this->achievement_definitions('attendance');
        if(!$achievements)return;
        $streaks=$this->achievement_streaks($left,$date,$achievements);$eligible=[];
        foreach($streaks as $eid=>$streak)if($streak>0)$eligible[$eid]=array_filter($achievements,function($a)use($streak){return (int)$a->threshold<=$streak;});
        foreach($this->achievements_not_awarded($eligible,$date) as $eid=>$list){
            if($list)$this->achievement_after_saved(function()use($list,$eid,$streaks,$date){foreach($list as $achievement)$this->award_achievement($eid,$achievement,$streaks[$eid],false,true,$date);},$eid);
        }
        $this->achievement_best_check($streaks,(string)$date,$achievements);
    }

    /**
     * A past day was corrected (an approved correction, a record saved by an administrator, an offline press that arrived late): the badges of the
     * streak it is now part of, up to that streak's last day, which may be days ago. Call it once the change is saved, outside any transaction.
     */
    private function achievement_day_corrected($employee_id,$day){
        $eid=absint($employee_id);$day=(string)$day;$today=current_time('Y-m-d');
        $this->achievement_best_forget($eid,$day);   // before the switch: Achievements may be turned on again later
        if(!$this->achievements_enabled())return;
        $this->achievement_after_saved(function()use($eid,$day){$this->achievement_month_corrected($eid,$day);},$eid);
        $working=array_map('intval',(array)$this->option('ews_working_days'));
        if(!$eid || !$working || !preg_match('/^\d{4}-\d\d-\d\d$/',$day) || $day>$today || !$this->achievement_definitions('attendance') || !$this->people_employee($eid,true) || !$this->employee_attendance_enabled($eid))return;
        $to=min(Season::lastDayWith($day,$today,$this->achievement_season_from()),gmdate('Y-m-d',strtotime($day.' 12:00:00 UTC')+369*DAY_IN_SECONDS));
        [$plan,$events]=$this->achievement_days_read([$eid],$day,$to);
        $state=$this->achievement_day_state($eid,$plan[$eid]??[],$events[$eid]??[],$this->company_leave_dates($day,$to),true,function()use($eid){$this->shift_prime_people([$eid]);});
        $last=StreakRules::lastCounted($day,$to,$working,$state);
        if($last==='')return;
        unset($this->ews_achievement_evaluated[$eid.'|'.$last]);   // a second correction in the same request changes the same streak
        $this->achievement_evaluate_people([$eid],$last);
    }

    /**
     * Successful swaps a person accepted, for this day's season: those completed in its year; before the first season (or while it is off)
     * all of them up to then. A swap is completed when the approver decided it, else when it was accepted.
     * @param bool $year_only those of this day's year, season or not
     * @return array<int,int> employee id => swaps
     */
    private function achievement_swap_counts(array $ids,$day,$year_only=false){
        global $wpdb;
        $ids=array_filter(array_map('absint',$ids));
        if(!$ids)return [];
        $from=$this->achievement_season_from();$done="COALESCE(decided_at,responded_at,created_at)";$when='';
        if($year_only || Season::active((string)$day,$from))$when=$wpdb->prepare(" AND {$done}>=%s AND {$done}<%s",Season::year((string)$day).'-01-01',((int)Season::year((string)$day)+1).'-01-01'); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a fixed list of columns
        elseif($from>0)$when=$wpdb->prepare(" AND {$done}<%s",$from.'-01-01'); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a fixed list of columns
        $out=[];
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- table names are the plugin's own, built from $wpdb->prefix; the IN list holds integers only; $when is prepared above
        foreach((array)$wpdb->get_results("SELECT target_employee_id AS employee_id,COUNT(*) AS total FROM {$wpdb->prefix}ews_schedule_swaps WHERE status IN ('Accepted','Approved') AND target_employee_id IN (".implode(',',$ids).")".$when." GROUP BY target_employee_id") as $r)$out[(int)$r->employee_id]=(int)$r->total;
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
        return $out;
    }

    /** @param string $day the season to count for ('' = today's) @return int badges given */
    private function achievement_evaluate_swap_milestones($employee_id,$day=''){
        $employee_id=absint($employee_id);
        if(!$employee_id || !$this->achievements_enabled())return 0;
        $this->ensure_achievements_schema();
        $day=$day!==''?(string)$day:current_time('Y-m-d');
        $count=(int)($this->achievement_swap_counts([$employee_id],$day)[$employee_id]??0);
        if($count<=0)return 0;
        $given=0;
        $eligible=array_filter((array)$this->achievement_definitions('collaboration'),function($a)use($count){return (int)$a->threshold<=$count;});
        foreach($this->achievements_not_awarded([$employee_id=>$eligible],$day)[$employee_id]??[] as $achievement)if($this->award_achievement($employee_id,$achievement,$count,false,true,$day))$given++;
        return $given;
    }

    private function achievement_evaluate_swap_acceptance($target_employee_id,$requester_employee_id,$swap_id){
        global $wpdb;
        $table=$wpdb->prefix.'ews_schedule_swaps';
        $r=$wpdb->get_row($wpdb->prepare("SELECT id FROM %i WHERE id=%d AND status='Accepted' LIMIT 1",$table,absint($swap_id)));
        if(!$r)return;
        $this->achievement_evaluate_swap_milestones($target_employee_id);
    }

    /** A swap got its final approval: the colleague's badge, at once (3.31.216); after the notices of the swap itself. */
    private function achievement_swap_approved($employee_id){
        $this->achievement_after_saved(function()use($employee_id){$this->achievement_evaluate_swap_milestones((int)$employee_id);},$employee_id);
    }

    private function create_manual_achievement($employee_id,$name,$description,$icon,$badge_style){
        global $wpdb;
        $this->ensure_achievements_schema();
        $slug='manual-'.wp_generate_uuid4();
        $defs=$wpdb->prefix.'ews_achievements';
        $ok=$wpdb->insert($defs,[
            'slug'=>$slug,'name'=>$name,'description'=>$description,'category'=>'recognition','rule_type'=>'manual','threshold'=>1,
            'icon'=>$icon,'badge_style'=>$badge_style,'sort_order'=>999,'active'=>1,'created_at'=>current_time('mysql')
        ],['%s','%s','%s','%s','%s','%d','%s','%s','%d','%d','%s']);
        if($ok===false)return false;
        $this->invalidate_achievement_definitions_cache();
        $achievement=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d LIMIT 1",$defs,(int)$wpdb->insert_id));
        if(!$achievement)return false;
        return $this->award_achievement((int)$employee_id,$achievement,1,true);
    }

    private function achievement_admin_progress_data($employees,$defs){
        global $wpdb;
        $employees=(array)$employees;
        $defs=(array)$defs;
        $result=[];
        if(!$employees)return $result;

        $attendance_defs=[];$swap_defs=[];$month_id=0;
        foreach($defs as $d){
            $d->threshold=(int)$d->threshold;
            if($d->category==='attendance')$attendance_defs[]=$d;
            if($d->category==='collaboration')$swap_defs[]=$d;
            if($d->slug===MonthRules::SLUG)$month_id=(int)$d->id;
        }
        usort($attendance_defs,function($a,$b){return (int)$a->threshold <=>(int)$b->threshold;});
        usort($swap_defs,function($a,$b){return (int)$a->threshold <=>(int)$b->threshold;});

        $ids=array_map(function($e){return (int)$e->id;},$employees);
        $id_map=array_fill_keys($ids,true);
        $earned=[];$months=[];   // a full month can be earned twelve times a year: each counts
        if($ids){
            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- table names are the plugin's own, built from $wpdb->prefix; the IN list holds integers only
            $awards=$wpdb->get_results("SELECT employee_id,achievement_id,metric_value,earned_at FROM {$wpdb->prefix}ews_employee_achievements WHERE employee_id IN (".implode(',',array_map('absint',$ids)).")".$this->achievement_blocking_sql(current_time('Y-m-d'))." ORDER BY earned_at DESC,id DESC");
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
            foreach((array)$awards as $a){
                $eid=(int)$a->employee_id;$aid=(int)$a->achievement_id;
                if(!isset($id_map[$eid]))continue;
                if(!isset($earned[$eid]))$earned[$eid]=[];
                if($aid===$month_id && isset($earned[$eid][$aid]))$months[$eid]=($months[$eid]??0)+1;
                $earned[$eid][$aid]=['metric_value'=>(int)$a->metric_value,'earned_at'=>$a->earned_at];
            }
        }

        // The same counts and the same streak as when a badge is given; a shift still running today does not end a streak (3.31.216).
        $swap_counts=$this->achievement_swap_counts($ids,current_time('Y-m-d'));
        $attendance_streaks=$this->achievement_streaks($ids,current_time('Y-m-d'),$attendance_defs,true);

        foreach($employees as $employee){
            $eid=(int)$employee->id;
            $attendance=(int)($attendance_streaks[$eid]??0);
            $swaps=(int)($swap_counts[$eid]??0);
            $earned_for=$earned[$eid]??[];
            $next_att=null;$next_swap=null;
            foreach($attendance_defs as $d){
                if(!isset($earned_for[(int)$d->id]) && (int)$d->threshold>$attendance){$next_att=$d;break;}
            }
            foreach($swap_defs as $d){
                if(!isset($earned_for[(int)$d->id]) && (int)$d->threshold>$swaps){$next_swap=$d;break;}
            }
            // If a milestone was manually/otherwise earned ahead of the metric, choose
            // the next unearned milestone rather than showing a negative/zero target.
            if(!$next_att){foreach($attendance_defs as $d){if(!isset($earned_for[(int)$d->id])){$next_att=$d;break;}}}
            if(!$next_swap){foreach($swap_defs as $d){if(!isset($earned_for[(int)$d->id])){$next_swap=$d;break;}}}

            $result[$eid]=[
                'employee'=>$employee,'awards'=>count($earned_for)+($months[$eid]??0),
                'attendance'=>[
                    'current'=>$attendance,
                    'target'=>$next_att?(int)$next_att->threshold:0,
                    'remaining'=>$next_att?max(0,(int)$next_att->threshold-$attendance):0,
                    'achievement'=>$next_att,
                    'earned'=>$earned_for,
                ],
                'swap'=>[
                    'current'=>$swaps,
                    'target'=>$next_swap?(int)$next_swap->threshold:0,
                    'remaining'=>$next_swap?max(0,(int)$next_swap->threshold-$swaps):0,
                    'achievement'=>$next_swap,
                    'earned'=>$earned_for,
                ],
            ];
        }
        return $result;
    }

    private function employee_achievements($employee_id){
        if(!$this->achievements_enabled())return [];
        // Low-frequency fallback only. The normal award path runs on swap acceptance;
        // this catches missed awards without adding swap-count queries to every profile view.
        $heal_key='ews_swap_milestone_check_'.absint($employee_id);
        if(!get_transient($heal_key)){
            $this->achievement_evaluate_swap_milestones((int)$employee_id);
            // A swap completed late in December and first seen in January still belongs to its own year.
            if(Season::active(current_time('Y-m-d'),$this->achievement_season_from()))$this->achievement_evaluate_swap_milestones((int)$employee_id,((int)current_time('Y')-1).'-12-31');
            set_transient($heal_key,1,HOUR_IN_SECONDS);
        }
        global $wpdb;
        $this->ensure_achievements_schema();
        $defs=$wpdb->prefix.'ews_achievements';$awards=$wpdb->prefix.'ews_employee_achievements';
        return (array)$wpdb->get_results($wpdb->prepare("SELECT a.*,d.slug,d.name,d.description,d.category,d.rule_type,d.threshold,d.icon,d.badge_style FROM %i a INNER JOIN %i d ON d.id=a.achievement_id WHERE a.employee_id=%d ORDER BY a.earned_at DESC,a.id DESC",$awards,$defs,$employee_id));
    }
}
