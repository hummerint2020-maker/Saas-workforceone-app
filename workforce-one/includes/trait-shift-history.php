<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Attendance\EarlySignIn;
use WorkforceOne\Schedule\ShiftPeriods;

/**
 * Shift history (3.31.108; owner report: changing an employee's shift changed old reports; owner
 * decisions 2026-10-17, mockup docs/mockups/shift-history/).
 *
 * - ews_employee_shift_periods: each employee's shift from a day to a day (the last one open). A new
 *   period closes the one before it, so they never overlap and leave no gap. A past day is for HR
 *   (ews_manage_settings) only, to fix a mistake; a future day waits until then.
 * - ews_shift_versions: a shift's times from a day (shift 0 = the company working hours). Editing a
 *   shift's times asks from when (today by default); the days before keep the old times.
 * - working_hours($employee_id, $date) counts every day with the shift and the times of that day:
 *   Sign In, lateness, overtime, early leave, payroll, the reports.
 * Today's shift is the employee's shift as saved (employees.default_shift_id, kept in step when a new
 * period starts), and the latest period and the latest times follow what is saved now: a change made
 * without these pages (an import, a script) still counts as before; only the days before a recorded
 * change keep the older shift and times. On update every employee gets one period from 2000-01-01 with
 * their shift then, and every shift its times then: changes made before 3.31.108 were not kept.
 * Rules: src/Schedule/ShiftPeriods.php.
 * Behaviour: tests/e2e_shift_history.py.
 */
trait EWS_Shift_History_Trait {

    /** @return array{periods:string,versions:string} */
    private function shift_history_tables(){
        global $wpdb;
        return ['periods'=>$wpdb->prefix.'ews_employee_shift_periods','versions'=>$wpdb->prefix.'ews_shift_versions'];
    }

    private function ensure_shift_history_schema(){
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $t=$this->shift_history_tables();$c=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$t['periods']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            employee_id BIGINT UNSIGNED NOT NULL,
            shift_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            from_date DATE NOT NULL,
            to_date DATE NULL,
            reason VARCHAR(190) NOT NULL DEFAULT '',
            created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY employee_from (employee_id,from_date)
        ) {$c};");
        dbDelta("CREATE TABLE {$t['versions']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            shift_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            from_date DATE NOT NULL,
            start_time CHAR(5) NOT NULL,
            end_time CHAR(5) NOT NULL,
            grace SMALLINT UNSIGNED NOT NULL DEFAULT 10,
            sign_in_cutoff_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 240,
            overnight TINYINT(1) NOT NULL DEFAULT 0,
            sign_in_early_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY shift_from (shift_id,from_date)
        ) {$c};");
        $this->shift_history_seed();
    }

    /** The history as it is on update: one period per employee, one version per shift, from the beginning. */
    private function shift_history_seed(){
        global $wpdb;$t=$this->shift_history_tables();$now=current_time('mysql');$from=ShiftPeriods::BEGINNING;
        if(!(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i",$t['periods']))){
            foreach($this->people_all_shift_ids() as $eid=>$sid)$wpdb->insert($t['periods'],['employee_id'=>$eid,'shift_id'=>$sid,'from_date'=>$from,'to_date'=>null,'reason'=>'','created_by'=>0,'created_at'=>$now]);
        }
        $have=array_map('intval',(array)$wpdb->get_col($wpdb->prepare("SELECT DISTINCT shift_id FROM %i",$t['versions'])));
        $raw=get_option('ews_shifts');
        foreach(is_array($raw)?$raw:[] as $s){
            $id=absint($s['id']??0);
            if(!$id || in_array($id,$have,true) || !preg_match('/^\d{2}:\d{2}$/',(string)($s['start']??'')) || !preg_match('/^\d{2}:\d{2}$/',(string)($s['end']??'')))continue;
            $this->shift_version_insert($id,$from,$s);
        }
        if(!in_array(0,$have,true)){
            $h=$this->company_hours_now();
            $this->shift_version_insert(0,$from,$h);
        }
    }

    /** The company working hours as saved (no history), for the first version. @return array<string,mixed> */
    private function company_hours_now(){
        $cfg=$this->option('ews_working_hours');$d=$this->default_working_hours();if(!is_array($cfg))$cfg=[];
        $ok=function($v){return is_string($v)&&preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$v);};
        return ['start'=>$ok($cfg['start']??null)?$cfg['start']:$d['start'],'end'=>$ok($cfg['end']??null)?$cfg['end']:$d['end'],
            'grace'=>$this->global_grace_period(),'sign_in_cutoff_minutes'=>240,'overnight'=>(int)$this->option('ews_allow_overnight_shift'),
            'sign_in_early_minutes'=>EarlySignIn::minutes($cfg['sign_in_early_minutes']??0)];
    }

    /** The early minutes for a write to the history (3.31.225): left out while they are 0, so a site whose database update has not finished saves its shifts as before. */
    private function shift_early_column(array $s,$was=0){
        $m=EarlySignIn::minutes($s['sign_in_early_minutes']??0);
        return $m||$was?['sign_in_early_minutes'=>$m]:[];
    }

    /** Whether the history can keep early minutes: its column is there, or could be added now. */
    private function shift_early_ready(){
        global $wpdb;$t=$this->shift_history_tables();
        $has=function()use($wpdb,$t){return (bool)$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM %i LIKE 'sign_in_early_minutes'",$t['versions']));};
        if($has())return true;
        // The history itself is gone (3.31.231): made again here it would say that today's shifts were always the ones, and past months would be paid by them.
        if($this->ews_schema_is_current() && !$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$t['versions'])))return false;
        $this->ensure_shift_history_schema();
        return $has();
    }

    private function shift_version_insert($shift_id,$from,array $s){
        global $wpdb;$t=$this->shift_history_tables();
        $wpdb->delete($t['versions'],['shift_id'=>(int)$shift_id,'from_date'=>$from],['%d','%s']);
        $wpdb->insert($t['versions'],['shift_id'=>(int)$shift_id,'from_date'=>$from,'start_time'=>(string)$s['start'],'end_time'=>(string)$s['end'],
            'grace'=>max(0,min(180,(int)($s['grace']??10))),'sign_in_cutoff_minutes'=>max(0,min(1440,(int)($s['sign_in_cutoff_minutes']??240))),'overnight'=>!empty($s['overnight'])?1:0,
            'created_by'=>(int)get_current_user_id(),'created_at'=>current_time('mysql')]+$this->shift_early_column($s));
        self::$ews_shift_versions_cache=null;self::$ews_working_hours_cache=[];self::$ews_shift_for_employee_cache=[];self::$ews_shifts_cache=null;
    }

    /**
     * Before new times are saved from $from (3.31.116): record the times the shift counts with now ($live, the option) where the history
     * would otherwise lose them, so the days before $from keep exactly what they are counted with today (ShiftPeriods::settle).
     * @param array<string,mixed> $live @return string the settle action (beginning | rewrite | none | later)
     */
    private function shift_version_settle($shift_id,$from,array $live){
        $all=$this->shift_versions_all();
        $do=ShiftPeriods::settle($all[(int)$shift_id]??[],(string)$from,$live);
        if($do['action']==='beginning')$this->shift_version_insert($shift_id,ShiftPeriods::BEGINNING,$live);
        elseif($do['action']==='rewrite'){
            global $wpdb;$t=$this->shift_history_tables();
            // Only the times: the row keeps its id, its day and who made it.
            $wpdb->update($t['versions'],['start_time'=>(string)$live['start'],'end_time'=>(string)$live['end'],'grace'=>max(0,min(180,(int)($live['grace']??10))),
                'sign_in_cutoff_minutes'=>max(0,min(1440,(int)($live['sign_in_cutoff_minutes']??240))),'overnight'=>!empty($live['overnight'])?1:0]+$this->shift_early_column($live,$do['early']??0),
                ['shift_id'=>(int)$shift_id,'from_date'=>(string)$do['from']]);
            self::$ews_shift_versions_cache=null;self::$ews_working_hours_cache=[];self::$ews_shift_for_employee_cache=[];self::$ews_shifts_cache=null;
        }
        return $do['action'];
    }

    /** A later dated change already saved for this shift (3.31.116: saving times from an earlier day is refused). @return string|null its day */
    private function shift_version_later($shift_id,$from){
        $all=$this->shift_versions_all();
        $do=ShiftPeriods::settle($all[(int)$shift_id]??[],(string)$from,[]);
        return $do['action']==='later'?(string)$do['from']:null;
    }

    /** Every shift's dated times. @return array<int,list<array<string,mixed>>> shift id => versions */
    private function shift_versions_all(){
        if(self::$ews_shift_versions_cache!==null)return self::$ews_shift_versions_cache;
        global $wpdb;$t=$this->shift_history_tables();$out=[];
        $rows=$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$t['versions']))===$t['versions']?(array)$wpdb->get_results($wpdb->prepare("SELECT * FROM %i ORDER BY shift_id,from_date",$t['versions'])):[];
        foreach($rows as $r)$out[(int)$r->shift_id][]=['from'=>(string)$r->from_date,'start'=>(string)$r->start_time,'end'=>(string)$r->end_time,'grace'=>(int)$r->grace,'sign_in_cutoff_minutes'=>(int)$r->sign_in_cutoff_minutes,'overnight'=>(int)$r->overnight,'sign_in_early_minutes'=>EarlySignIn::minutes($r->sign_in_early_minutes??0)];
        return self::$ews_shift_versions_cache=$out;
    }

    /**
     * A shift's times on a day (shift 0 = company hours), or null when it has no history. The latest
     * version is the shift as saved now (the option), so a change made without the Schedule
     * Configuration page (an import, a script) still counts; only the days before a recorded change
     * keep older times.
     */
    private function shift_times_on($shift_id,$date){
        $all=$this->shift_versions_all();
        if(!isset($all[(int)$shift_id]))return null;
        $v=ShiftPeriods::version($all[(int)$shift_id],(string)$date);
        if(!$v)return null;
        if(!ShiftPeriods::isLatest($all[(int)$shift_id],$v))return $v;
        $now=(int)$shift_id===0?$this->company_hours_now():$this->shift_saved((int)$shift_id);
        return $now?['from'=>$v['from']]+$now:$v;
    }

    /** A shift as saved now (the option), without its history. @return array<string,mixed>|null */
    private function shift_saved($shift_id){
        $raw=get_option('ews_shifts');
        foreach(is_array($raw)?$raw:[] as $s){
            if(absint($s['id']??0)!==(int)$shift_id)continue;
            if(!preg_match('/^\d{2}:\d{2}$/',(string)($s['start']??'')) || !preg_match('/^\d{2}:\d{2}$/',(string)($s['end']??'')))return null;
            return ['start'=>(string)$s['start'],'end'=>(string)$s['end'],'grace'=>max(0,min(180,(int)($s['grace']??10))),'sign_in_cutoff_minutes'=>max(0,min(1440,(int)($s['sign_in_cutoff_minutes']??240))),'overnight'=>!empty($s['overnight'])?1:0,'sign_in_early_minutes'=>EarlySignIn::minutes($s['sign_in_early_minutes']??0)];
        }
        return null;
    }

    /** An employee's shift periods, oldest first. @return list<array{id:int,from:string,to:string|null,shift_id:int,reason:string,created_by:int,created_at:string}> */
    private function shift_periods_of($employee_id){
        $employee_id=(int)$employee_id;
        if(isset(self::$ews_shift_periods_cache[$employee_id]))return self::$ews_shift_periods_cache[$employee_id];
        $this->shift_prime_periods([$employee_id]);
        return self::$ews_shift_periods_cache[$employee_id]??[];
    }

    /** Load many employees' periods in one query (reports, payroll). @param int[] $ids */
    private function shift_prime_periods(array $ids){
        $ids=array_values(array_filter(array_map('intval',$ids),function($i){return $i>0 && !isset(self::$ews_shift_periods_cache[$i]);}));
        if(!$ids)return;
        global $wpdb;$t=$this->shift_history_tables();
        // The table is looked for once a request once it is there (3.31.126: it was looked for once per employee); by name,
        // so another site of a network is looked at again.
        if(empty(self::$ews_shift_periods_table[$t['periods']])){
            if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$t['periods']))!==$t['periods']){foreach($ids as $id)self::$ews_shift_periods_cache[$id]=[];return;}
            self::$ews_shift_periods_table[$t['periods']]=true;
        }
        foreach($ids as $id)self::$ews_shift_periods_cache[$id]=[];
        foreach(array_chunk($ids,500) as $chunk){
            $ph=implode(',',array_fill(0,count($chunk),'%d'));
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names are the plugin's own, built from $wpdb->prefix; one placeholder per IN value; the values go to prepare()
            foreach((array)$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['periods']} WHERE employee_id IN ($ph) ORDER BY from_date",$chunk)) as $r)
                self::$ews_shift_periods_cache[(int)$r->employee_id][]=['id'=>(int)$r->id,'from'=>(string)$r->from_date,'to'=>$r->to_date!==null&&$r->to_date!==''?(string)$r->to_date:null,'shift_id'=>(int)$r->shift_id,'reason'=>(string)$r->reason,'created_by'=>(int)$r->created_by,'created_at'=>(string)$r->created_at];
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        }
    }

    /**
     * The shifts of many people at once (3.31.126), for a page that walks everyone: employees.default_shift_id, today's
     * shift and the shift history, so each person costs no query of their own (people_shift_ids()).
     * @param array<int,object|int> $people employees or employee ids
     */
    private function shift_prime_people(array $people){
        $now=$this->people_shift_ids($people);
        if(!$now)return;
        $this->prime_shift_cache(array_map(function($id,$shift){return (object)['id'=>$id,'default_shift_id'=>$shift];},array_keys($now),array_values($now)));
        $this->shift_prime_periods(array_keys($now));
    }

    /** The shift id an employee was on on a day (0 = company hours); the employee's shift when there is no history. */
    private function shift_id_on($employee_id,$date){
        if((string)$date===current_time('Y-m-d'))return $this->people_shift_id((int)$employee_id);
        $periods=$this->shift_periods_of((int)$employee_id);
        $p=ShiftPeriods::on($periods,(string)$date);
        // The period running now is the employee's shift as saved (a change made elsewhere still counts).
        if($p && !(ShiftPeriods::isLatest($periods,$p) && $p['from']<=current_time('Y-m-d')))return (int)$p['shift_id'];
        return $this->people_shift_id((int)$employee_id);
    }

    /**
     * A new period: the employee is on $shift_id from $from. The period before ends the day before; one
     * on the same day is replaced. The employee's shift now (employees.default_shift_id) follows.
     * One employee's periods are changed by one request at a time, all or nothing (3.31.119).
     * @return true|string a refusal code (date, shift, past, save, changed, busy)
     */
    private function shift_period_add($employee_id,$shift_id,$from,$reason='',$check_past=true){
        $employee_id=(int)$employee_id;$shift_id=(int)$shift_id;$today=current_time('Y-m-d');
        $shift_ok=$shift_id===0;
        foreach($this->shifts() as $s)if((int)$s['id']===$shift_id)$shift_ok=true;
        $error=ShiftPeriods::check((string)$from,$today,!$check_past || $this->can('ews_manage_settings'),$shift_ok);
        if($error!==null)return $error;
        $r=$this->ews_with_lock('shift_periods_'.$employee_id,function()use($employee_id,$shift_id,$from,$reason){return $this->shift_period_add_locked($employee_id,$shift_id,(string)$from,(string)$reason);},'busy',10);
        if($r!==true)return $r;
        $this->audit('shift_period_set','employee',$employee_id,'shift #'.$shift_id.' from '.$from.($from<$today?' (a past day: those days are counted again)':'').($reason!==''?' · '.$reason:''));
        return true;
    }

    /**
     * The writes of shift_period_add(), in one transaction, each checked: the previous period is closed only if it is still as read, so
     * two saves at the same moment never overlap (the second is "changed"). @return true|string save | changed
     */
    private function shift_period_add_locked($employee_id,$shift_id,$from,$reason){
        global $wpdb;$t=$this->shift_history_tables();$now=current_time('mysql');$today=current_time('Y-m-d');
        unset(self::$ews_shift_periods_cache[$employee_id]);
        if($wpdb->query('START TRANSACTION')===false)return 'save';
        $fail=function($code)use($wpdb,$employee_id){$wpdb->query('ROLLBACK');unset(self::$ews_shift_periods_cache[$employee_id]);return $code;};
        $periods=$this->shift_periods_of($employee_id);
        if(!$periods){
            // No history yet (an employee added before the history, or by an import): what was before stays.
            $old=$this->people_shift_id($employee_id);
            if($wpdb->insert($t['periods'],['employee_id'=>$employee_id,'shift_id'=>$old,'from_date'=>ShiftPeriods::BEGINNING,'to_date'=>null,'reason'=>'','created_by'=>0,'created_at'=>$now])===false)return $fail('save');
            unset(self::$ews_shift_periods_cache[$employee_id]);$periods=$this->shift_periods_of($employee_id);
        }
        $plan=ShiftPeriods::insert($periods,$from);
        $by=(int)get_current_user_id();$why=mb_substr($reason,0,190);
        if($plan['replace']){
            $n=$wpdb->update($t['periods'],['shift_id'=>$shift_id,'reason'=>$why,'created_by'=>$by,'created_at'=>$now],['id'=>$plan['replace'],'from_date'=>$from]);
            if($n===false)return $fail('save');
            // 0 rows: the same values (MySQL counts changed rows only), or the period is gone.
            if($n===0 && !$wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE id=%d AND from_date=%s",$t['periods'],(int)$plan['replace'],$from)))return $fail('changed');
        }else{
            if($plan['close']){
                $was=null;foreach($periods as $p)if((int)$p['id']===(int)$plan['close'])$was=$p['to'];
                // Already ending there (a save that failed half way before 3.31.119): nothing to close. MySQL counts changed rows only.
                // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- the SQL is fixed text and prepare() fragments built in this function
                $n=$was===$plan['close_to']?1:$wpdb->query($was===null
                    ?$wpdb->prepare("UPDATE %i SET to_date=%s WHERE id=%d AND to_date IS NULL",$t['periods'],$plan['close_to'],(int)$plan['close'])
                    :$wpdb->prepare("UPDATE %i SET to_date=%s WHERE id=%d AND to_date=%s",$t['periods'],$plan['close_to'],(int)$plan['close'],$was));
                // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
                if($n===false)return $fail('save');
                if($n!==1)return $fail('changed');   // closed or changed by someone else at the same moment
            }
            if($wpdb->insert($t['periods'],['employee_id'=>$employee_id,'shift_id'=>$shift_id,'from_date'=>$from,'to_date'=>$plan['to'],'reason'=>$why,'created_by'=>$by,'created_at'=>$now])===false)return $fail('save');
        }
        unset(self::$ews_shift_periods_cache[$employee_id]);
        $p=ShiftPeriods::on($this->shift_periods_of($employee_id),$today);
        if($p && !$this->people_set_shift_id($employee_id,(int)$p['shift_id']))return $fail('save');
        if($wpdb->query('COMMIT')===false)return $fail('save');
        unset(self::$ews_shift_periods_cache[$employee_id],self::$ews_shift_for_employee_cache[$employee_id]);self::$ews_working_hours_cache=[];
        return true;
    }

    /** employees.default_shift_id = the shift of today (a change on a future day reaches it when the day comes). */
    private function shift_sync_current($employee_id){
        $employee_id=(int)$employee_id;
        // Under the employee's shift lock, read again (3.31.119): a change being saved at the same moment is not overwritten.
        $this->ews_with_lock('shift_periods_'.$employee_id,function()use($employee_id){
            unset(self::$ews_shift_periods_cache[$employee_id]);
            $p=ShiftPeriods::on($this->shift_periods_of($employee_id),current_time('Y-m-d'));
            if($p)$this->people_set_shift_id($employee_id,(int)$p['shift_id']);
        },null,10);
        unset(self::$ews_shift_for_employee_cache[$employee_id]);self::$ews_working_hours_cache=[];
    }

    /** Once a day: the employees whose new period starts today get it as their shift now. */
    public function shift_history_daily(){
        $today=current_time('Y-m-d');
        if(get_option('ews_shift_history_synced')===$today)return;
        update_option('ews_shift_history_synced',$today,true);
        global $wpdb;$t=$this->shift_history_tables();
        if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$t['periods']))!==$t['periods'])return;
        $this->shift_history_check_once();
        foreach((array)$wpdb->get_col($wpdb->prepare("SELECT DISTINCT employee_id FROM %i WHERE from_date<=%s AND from_date>=%s",$t['periods'],$today,gmdate('Y-m-d',strtotime($today.' -7 days')))) as $eid)$this->shift_sync_current((int)$eid);
    }

    /**
     * Once after 3.31.119: an employee whose periods have a gap, an overlap or a closed last one (a save that failed half way before
     * 3.31.119) gets one Audit Log row, for HR to check; nothing is repaired (owner decision 2026-10-21).
     */
    private function shift_history_check_once(){
        if(get_option('ews_shift_history_checked') || !add_option('ews_shift_history_checked',time(),'','no'))return;   // add_option: one request does it
        global $wpdb;$t=$this->shift_history_tables();
        $by=[];
        foreach((array)$wpdb->get_results($wpdb->prepare("SELECT employee_id,from_date,to_date FROM %i ORDER BY employee_id,from_date",$t['periods'])) as $r)
            $by[(int)$r->employee_id][]=['from'=>(string)$r->from_date,'to'=>$r->to_date!==null&&$r->to_date!==''?(string)$r->to_date:null];
        foreach($by as $eid=>$periods){
            $p=ShiftPeriods::problems($periods);
            if($p)$this->audit('shift_history_gap','employee',(int)$eid,'The shift history needs checking ('.implode(', ',$p).'): change the shift from the right day on the Employee Profile');
        }
    }

    /** Remove a period that has not started; the one before takes its days back. All or nothing (3.31.119). @return true|string */
    private function shift_period_remove($employee_id,$period_id){
        $employee_id=(int)$employee_id;$period_id=(int)$period_id;
        $r=$this->ews_with_lock('shift_periods_'.$employee_id,function()use($employee_id,$period_id){
            global $wpdb;$t=$this->shift_history_tables();
            unset(self::$ews_shift_periods_cache[$employee_id]);
            $periods=$this->shift_periods_of($employee_id);$p=null;
            foreach($periods as $x)if((int)$x['id']===$period_id)$p=$x;
            if(!$p || $p['from']<=current_time('Y-m-d'))return 'date';
            $plan=ShiftPeriods::afterRemove($periods,$period_id);
            if($wpdb->query('START TRANSACTION')===false)return 'save';
            $fail=function($code)use($wpdb,$employee_id){$wpdb->query('ROLLBACK');unset(self::$ews_shift_periods_cache[$employee_id]);return $code;};
            $n=$wpdb->delete($t['periods'],['id'=>$period_id]);
            if($n===false)return $fail('save');
            if($n!==1)return $fail('changed');
            $was=null;
            if($plan['extend'])foreach($periods as $x)if((int)$x['id']===(int)$plan['extend'])$was=$x['to'];
            // The period before still open (overlapping data from before 3.31.119): it already covers those days.
            if($plan['extend'] && $was!==null && $was!==$plan['to']){
                // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- the SQL is fixed text and prepare() fragments built in this function
                $n=$wpdb->query($plan['to']===null
                    ?$wpdb->prepare("UPDATE %i SET to_date=NULL WHERE id=%d AND to_date=%s",$t['periods'],(int)$plan['extend'],$was)
                    :$wpdb->prepare("UPDATE %i SET to_date=%s WHERE id=%d AND to_date=%s",$t['periods'],$plan['to'],(int)$plan['extend'],$was));
                // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
                if($n===false)return $fail('save');
                if($n!==1)return $fail('changed');
            }
            if($wpdb->query('COMMIT')===false)return $fail('save');
            unset(self::$ews_shift_periods_cache[$employee_id]);
            $this->audit('shift_period_removed','employee',$employee_id,'shift #'.$p['shift_id'].' from '.$p['from']);
            return true;
        },'busy',10);
        return $r;
    }

    /** wp-admin → Employee Profile → Change the shift (admin-post ews_shift_period_save / ews_shift_period_remove). */
    public function shift_period_save(){
        if(!$this->can('ews_manage_employees'))wp_die('Access denied');
        $employee_id=absint($_POST['employee_id']??0);
        check_admin_referer('ews_shift_period_'.$employee_id);
        $back=admin_url('admin.php?page=ews31-employee-profile&employee_id='.$employee_id);
        if(!$this->people_employee($employee_id)){wp_safe_redirect(add_query_arg('shift_error','date',$back));exit;}
        if(isset($_POST['remove'])){
            $ok=$this->shift_period_remove($employee_id,absint($_POST['remove']));
            wp_safe_redirect(add_query_arg($ok===true?['shift_done'=>'removed']:['shift_error'=>$ok],$back).'#ews-shift-history');exit;
        }
        $r=$this->shift_period_add($employee_id,absint($_POST['shift_id']??0),sanitize_text_field(wp_unslash($_POST['from_date']??'')),sanitize_text_field(wp_unslash($_POST['reason']??'')));
        wp_safe_redirect(add_query_arg($r===true?['shift_done'=>'saved']:['shift_error'=>$r],$back).'#ews-shift-history');exit;
    }

    /**
     * Record new versions for the shifts whose times changed, from $from (Schedule Configuration). $live: each existing shift as saved (the
     * option); $on: as it counts on $from (3.31.116). A shift in neither is new.
     * @param array<int,array<string,mixed>> $live @param array<int,array<string,mixed>> $on @param array<int,array<string,mixed>> $after
     */
    private function shift_versions_record(array $live,array $on,array $after,$from){
        $n=0;
        foreach($after as $s){
            $id=(int)$s['id'];
            if(!isset($live[$id])){$this->shift_version_insert($id,ShiftPeriods::BEGINNING,$s);continue;}   // a new shift: its times from the start
            if(!ShiftPeriods::timesChanged($on[$id],$s))continue;
            $this->shift_version_settle($id,$from,$live[$id]);   // the days before $from keep what they count with now (3.31.116)
            $this->shift_version_insert($id,$from,$s);$n++;
        }
        return $n;
    }

    /** A "from" date posted with new times: today when empty, else a valid day (a past one only for HR). @return string|null */
    private function shift_times_from(){
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked its nonce
        $from=sanitize_text_field(wp_unslash($_POST['times_from']??''));
        $today=current_time('Y-m-d');
        if($from==='')return $today;
        return ShiftPeriods::check($from,$today,$this->can('ews_manage_settings'),true)===null?$from:null;
    }

    /** For the Employee Profile: the periods, newest first, ready to show. @return array<string,mixed> */
    private function shift_history_view($employee_id){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        $names=[0=>__('Company working hours','workforce-one')];
        foreach($this->shifts() as $s)$names[(int)$s['id']]=$s['name'];
        $today=current_time('Y-m-d');$rows=[];
        foreach(array_reverse($this->shift_periods_of((int)$employee_id)) as $p){
            $h=$this->working_hours((int)$employee_id,$p['to']!==null&&$p['to']<$today?$p['to']:max($p['from'],$today));
            if(!empty($h['ramadan'])){$h['start']=$h['base_start'];$h['end']=$h['base_end'];}   // the shift's own times, not Ramadan's (3.31.186)
            $rows[]=['id'=>$p['id'],'from'=>$p['from']===ShiftPeriods::BEGINNING?'':$p['from'],'to'=>(string)$p['to'],'shift'=>$names[$p['shift_id']]??('#'.$p['shift_id']),
                'times'=>$this->format_time_label($h['start']).' – '.$this->format_time_label($h['end']).' · '.sprintf(/* translators: %d: minutes */__('grace %d min','workforce-one'),(int)$h['grace']).(empty($h['sign_in_early_minutes'])?'':' · '.sprintf(/* translators: %d: minutes */__('Sign In opens %d min before','workforce-one'),(int)$h['sign_in_early_minutes'])),
                'by'=>$p['created_by']&&($u=get_userdata($p['created_by']))?(string)$u->display_name:'','when'=>$p['created_by']?date_i18n(get_option('date_format'),strtotime($p['created_at'])):'',
                'reason'=>$p['reason'],'state'=>$p['from']>$today?'later':(($p['to']===null||$p['to']>=$today)?'now':'past'),'removable'=>$p['from']>$today];
        }
        $done=sanitize_key($_GET['shift_done']??'');$error=sanitize_key($_GET['shift_error']??'');
        $msg=['date'=>__('Pick a valid day.','workforce-one'),'shift'=>__('Pick a shift.','workforce-one'),'past'=>__('Only HR can change the shift from a past day.','workforce-one'),
            'save'=>__('The shift could not be saved. Nothing was changed; please try again.','workforce-one'),
            'changed'=>__('This employee\'s shift was changed by someone else at the same moment. Check the history and try again.','workforce-one'),
            'busy'=>__('This employee\'s shift is being saved by someone else. Try again in a moment.','workforce-one')];
        return ['rows'=>$rows,'shifts'=>$names,'today'=>$today,'can_past'=>$this->can('ews_manage_settings'),
            'notice'=>$done!==''?['type'=>'success','text'=>$done==='removed'?__('The upcoming change was removed.','workforce-one'):__('Shift saved.','workforce-one')]:($error!==''?['type'=>'error','text'=>$msg[$error]??$msg['date']]:null)];
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /** For the employee's own profile: an upcoming shift change ("From 1 Nov: Evening"), or null. */
    private function shift_upcoming($employee_id){
        $today=current_time('Y-m-d');
        foreach($this->shift_periods_of((int)$employee_id) as $p){
            if($p['from']>$today){
                $name=__('Company working hours','workforce-one');
                foreach($this->shifts() as $s)if((int)$s['id']===$p['shift_id'])$name=$s['name'];
                return ['from'=>$p['from'],'name'=>$name];
            }
        }
        return null;
    }
}
