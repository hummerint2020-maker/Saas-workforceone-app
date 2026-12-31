<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Payroll\CarriedDifference;
use WorkforceOne\Payroll\PayCalculator;
use WorkforceOne\Payroll\PayRules;

/**
 * wp-admin → Payroll (permission "Manage Payroll"): salaries with the date they take effect, the
 * payroll rules, and each month's pay worked out from attendance (src/Payroll/PayCalculator.php on
 * the report engine's days), bonuses and deductions added by hand, and closing a month: its
 * payslips are kept as they were and no longer follow attendance until it is reopened.
 * Employees see their own pay in the app (My Pay) once an administrator switches it on.
 * Amounts are never written to the Audit Log, only what was done.
 * Output: templates/admin/payroll.php. Behaviour: tests/e2e_payroll.py.
 */
trait EWS_Payroll_Trait {

    private function payroll_table(){ global $wpdb; return $wpdb->prefix.'ews_pay_rates'; }
    /** @return array{adjustments:string,runs:string,payslips:string} */
    private function payroll_tables(){ global $wpdb; return ['adjustments'=>$wpdb->prefix.'ews_pay_adjustments','runs'=>$wpdb->prefix.'ews_payroll_runs','payslips'=>$wpdb->prefix.'ews_payslips']; }

    private function ensure_payroll_schema(){
        if($this->ews_schema_is_current())return;
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$this->payroll_table()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            employee_id BIGINT UNSIGNED NOT NULL,
            effective_from DATE NOT NULL,
            basic DECIMAL(14,2) NOT NULL DEFAULT 0,
            allowances LONGTEXT NULL,
            note VARCHAR(190) NULL,
            created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            KEY employee_from(employee_id,effective_from)
        ) {$wpdb->get_charset_collate()};");
        $t=$this->payroll_tables();$c=$wpdb->get_charset_collate();
        // Bonuses and deductions added by hand for one employee and month.
        dbDelta("CREATE TABLE {$t['adjustments']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            employee_id BIGINT UNSIGNED NOT NULL,
            month CHAR(7) NOT NULL,
            kind VARCHAR(10) NOT NULL,
            amount DECIMAL(14,2) NOT NULL DEFAULT 0,
            reason VARCHAR(190) NOT NULL,
            created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            KEY employee_month(employee_id,month)
        ) {$c};");
        // A closed month and the payslips it kept (figures as they were when closed).
        dbDelta("CREATE TABLE {$t['runs']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            month CHAR(7) NOT NULL,
            employees INT UNSIGNED NOT NULL DEFAULT 0,
            total_net DECIMAL(16,2) NOT NULL DEFAULT 0,
            currency VARCHAR(3) NOT NULL DEFAULT '',
            closed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            closed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            UNIQUE KEY month(month)
        ) {$c};");
        dbDelta("CREATE TABLE {$t['payslips']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            run_id BIGINT UNSIGNED NOT NULL,
            employee_id BIGINT UNSIGNED NOT NULL,
            net DECIMAL(14,2) NOT NULL DEFAULT 0,
            data LONGTEXT NOT NULL,
            PRIMARY KEY(id),
            UNIQUE KEY run_employee(run_id,employee_id),
            KEY employee(employee_id)
        ) {$c};");
    }

    /** The payroll rules (wp-admin → Payroll → Rules). @return array<string,mixed> */
    private function payroll_rules(){
        return ['currency'=>(string)$this->option('ews_payroll_currency'),'day_divisor'=>(int)$this->option('ews_payroll_day_divisor'),
            'day_base'=>(string)$this->option('ews_payroll_day_base'),'absence_days'=>(float)$this->option('ews_payroll_absence_days'),
            'overtime_rate'=>(float)$this->option('ews_payroll_overtime_rate'),'overtime_rate_off'=>(float)$this->option('ews_payroll_overtime_rate_off'),
            'max_deduction_days'=>(float)$this->option('ews_payroll_max_deduction_days'),'employee_view'=>(bool)$this->option('ews_payroll_employee_view'),
            'late_mode'=>(string)$this->option('ews_payroll_late_mode')==='tiers'?'tiers':'minute','late_tiers'=>array_values(array_filter((array)$this->option('ews_payroll_late_tiers'),'is_array'))];
    }

    /** The rules as the ten options they are kept in (payroll_rules() reads them). @param array<string,mixed> $r @return array<string,mixed> */
    private function payroll_rule_options(array $r){
        return ['ews_payroll_day_divisor'=>$r['day_divisor'],'ews_payroll_currency'=>$r['currency'],'ews_payroll_day_base'=>$r['day_base'],'ews_payroll_absence_days'=>$r['absence_days'],
            'ews_payroll_overtime_rate'=>$r['overtime_rate'],'ews_payroll_overtime_rate_off'=>$r['overtime_rate_off'],'ews_payroll_max_deduction_days'=>$r['max_deduction_days'],
            'ews_payroll_employee_view'=>$r['employee_view']?1:0,'ews_payroll_late_mode'=>$r['late_mode'],'ews_payroll_late_tiers'=>$r['late_tiers']];
    }

    /** What WordPress remembers of the rules is forgotten, so the next read is of the table; in one statement where WordPress has one (6.4), so it can never be a mix. */
    private function payroll_rules_forget(){
        $names=array_keys($this->payroll_rule_options(PayRules::DEFAULTS));
        if(array_intersect_key((array)wp_load_alloptions(),array_flip($names)))wp_cache_delete('alloptions','options');
        foreach($names as $n)wp_cache_delete($n,'options');
        wp_cache_delete('notoptions','options');
        global $wpdb;$wpdb->last_error='';
        if(function_exists('wp_prime_option_caches'))wp_prime_option_caches($names);
        if($wpdb->last_error!=='')wp_cache_delete('notoptions','options');   // refused: WordPress remembers "never saved", with an object cache for every request after this one
    }

    /**
     * The ten rules are saved together or not at all, under the payroll lock (3.31.231): a month is closed on the old ones or on the new ones, never on some of each.
     * @param array<string,mixed> $rules @param object|null $on WholeSave::connection() from before the lock @return string '' or an error code
     */
    private function payroll_rules_write(array $rules,$on){
        global $wpdb;$save=$this->services()->wholeSave();
        $reads=$this->services()->completeRead();
        $was=$reads->run(function(){
            $this->payroll_rules_forget();   // update_option() saves nothing when it believes that the value is there already
            return $this->payroll_rules();
        });
        if($reads->failed())return 'not_saved';
        $new=$this->payroll_rule_options($rules);
        $saved=$save->run(function()use($save,$new,$rules){
            $save->about('settings',0);
            foreach($new as $name=>$v)update_option($name,$v,false);
            $this->payroll_rules_forget();
            return $this->payroll_rules()==$rules?true:'not_saved';   // as the table has them: the database may have refused one, and update_option() answers the same when nothing changed
        },function()use($wpdb,$rules){
            $wpdb->get_col($wpdb->prepare("SELECT option_name FROM %i WHERE option_name LIKE %s FOR UPDATE",$wpdb->options,$wpdb->esc_like('ews_payroll_').'%'));   // waits until the server has let go of the lost save
            $this->payroll_rules_forget();
            return $this->payroll_rules()==$rules;
        },$on);
        $this->payroll_rules_forget();   // update_option() had put the new ones in the cache
        if($saved===true)return '';
        if($this->payroll_rules()==$was)return 'not_saved';
        // The lock went with a lost connection, so it is taken again: somebody may be saving or closing.
        return $this->ews_with_lock('payroll',function()use($was,$rules){return $this->payroll_rules_put_back($was,$rules);},'rules_mixed',20);
    }

    /**
     * A save of the rules that failed is taken back by the database, except where its settings table keeps no transactions (MyISAM): there it is done here, under the lock.
     * What is neither from before nor from this save was saved by somebody else meanwhile, and stays. @param array<string,mixed> $was @param array<string,mixed> $rules @return string
     */
    private function payroll_rules_put_back(array $was,array $rules){
        global $wpdb;
        $this->payroll_rules_forget();
        $now=$this->payroll_rules();
        if($wpdb->last_error!=='')return 'rules_mixed';
        if($now==$was)return 'not_saved';
        foreach($now as $k=>$v)if($v!=$was[$k] && $v!=$rules[$k])return 'not_saved';
        $engine=(string)$wpdb->get_var($wpdb->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s",$wpdb->options));
        if($engine==='')return 'rules_mixed';
        if(!in_array(strtolower($engine),['myisam','aria','memory'],true))return $now==$rules?'':'not_saved';   // all of this save (the answer to COMMIT was lost, and it could not be looked up then), or nothing of it
        foreach($this->payroll_rule_options($was) as $name=>$v)update_option($name,$v,false);
        $this->payroll_rules_forget();
        return $this->payroll_rules()==$was?'not_saved':'rules_mixed';
    }

    /** @return array{basic:float,allowances:array<int,array{name:string,amount:float}>,effective_from:string,note:string,id:int}|null */
    private function payroll_rate_row($r){
        if(!$r)return null;
        $allowances=json_decode((string)$r->allowances,true);
        return ['id'=>(int)$r->id,'basic'=>(float)$r->basic,'allowances'=>is_array($allowances)?$allowances:[],'effective_from'=>(string)$r->effective_from,'note'=>(string)$r->note];
    }

    /** The salary in effect on $date for each employee (the latest that started on or before it). @return array<int,array<string,mixed>> */
    private function payroll_rates_on($date){
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare("SELECT r.* FROM %i r JOIN (SELECT employee_id,MAX(effective_from) f FROM %i WHERE effective_from<=%s GROUP BY employee_id) x ON x.employee_id=r.employee_id AND x.f=r.effective_from ORDER BY r.id ASC",$this->payroll_table(),$this->payroll_table(),$date));
        $out=[];
        foreach((array)$rows as $r)$out[(int)$r->employee_id]=$this->payroll_rate_row($r);
        return $out;
    }

    /** Minutes of an employee's working day: shift length less the allowed break (as the reports count it). */
    private function payroll_day_minutes($employee_id,$date=''){
        $h=$this->working_hours($employee_id,$date);   // the shift of that month (3.31.108), not of today
        // Ramadan working hours (owner Q3): the minute value comes from the normal shift all year, not the shorter Ramadan day.
        if(!empty($h['ramadan'])){$h['start']=$h['base_start'];$h['end']=$h['base_end'];}
        $s=strtotime('1970-01-01 '.$h['start'].':00');$e=strtotime('1970-01-01 '.$h['end'].':00');
        if($s===false||$e===false)return 480;
        if($e<=$s)$e+=86400;
        return max(1,intdiv($e-$s,60)-($this->break_enabled()?(int)$this->break_duration_minutes():0));
    }

    /**
     * Pay of every active employee for a month, and of those archived with a last working day in or
     * after it: [employee, pay (null = no salary)] ordered by name. $fresh: nothing remembered earlier in the request is used (payroll_fresh()).
     * @return array<int,array{employee:object,pay:?array<string,mixed>}>
     */
    private function payroll_month($month,$only_employee=0,$fresh=false){
        global $wpdb;
        if($fresh)$this->payroll_fresh();
        $this->ensure_payroll_schema();
        $first=$month.'-01';$last=gmdate('Y-m-t',strtotime($first));
        $where=$only_employee?$wpdb->prepare(' AND id=%d',$only_employee):'';
        // Archived employees are paid up to their last working day (3.31.90): someone who left on the 20th
        // and was archived on the 21st still gets that month's payslip, for the days to the 20th.
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are the plugin's own, built from $wpdb->prefix; the SQL is fixed text and prepare() fragments built in this function
        $emps=(array)$wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->employees} WHERE (active=1 OR (last_working_day IS NOT NULL AND last_working_day>=%s)){$where} ORDER BY name ASC",$first));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rates=$this->payroll_rates_on($last);
        // The salary in effect on the month's last day covers the whole month; only an employee's
        // first salary is a start date (days before it are not paid).
        foreach((array)$wpdb->get_results($wpdb->prepare("SELECT employee_id,MIN(effective_from) f FROM %i GROUP BY employee_id",$this->payroll_table())) as $r){
            if(isset($rates[(int)$r->employee_id]))$rates[(int)$r->employee_id]['effective_from']=(string)$r->f;
        }
        $tracked=array_values(array_filter($emps,function($e)use($rates){return isset($rates[(int)$e->id]) && (!isset($e->attendance_enabled)||(int)$e->attendance_enabled===1);}));
        $days=[];
        foreach($this->report_days($tracked,$first,$last,true) as $d)$days[(int)$d['employee_id']][]=$d;
        $ids=array_map(function($e){return (int)$e->id;},$tracked);
        $early=[];$leave=[];
        if($ids){
            $ph=implode(',',array_fill(0,count($ids),'%d'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table names are the plugin's own, built from $wpdb->prefix; one placeholder per IN value; the values go to prepare()
            foreach((array)$wpdb->get_results($wpdb->prepare("SELECT employee_id,work_date,SUM(leave_minutes) m FROM {$wpdb->prefix}ews_early_leave_requests WHERE status='Approved' AND employee_id IN ($ph) AND work_date BETWEEN %s AND %s GROUP BY employee_id,work_date",array_merge($ids,[$first,$last]))) as $r)$early[(int)$r->employee_id][$r->work_date]=(int)$r->m;
            foreach((array)$wpdb->get_results($wpdb->prepare("SELECT s.employee_id,s.work_date,t.name,t.paid_percent FROM {$wpdb->prefix}ews_leave_schedule_snapshots s JOIN {$wpdb->prefix}ews_leave_requests r ON r.id=s.leave_request_id JOIN {$wpdb->prefix}ews_leave_types t ON t.id=r.leave_type_id WHERE r.status='Approved' AND s.employee_id IN ($ph) AND s.work_date BETWEEN %s AND %s",array_merge($ids,[$first,$last]))) as $r)$leave[(int)$r->employee_id][$r->work_date]=['type'=>(string)$r->name,'paid'=>(int)$r->paid_percent];
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        }
        $adjust=[];
        foreach((array)$wpdb->get_results($wpdb->prepare("SELECT id,employee_id,kind,amount,reason FROM %i WHERE month=%s ORDER BY id ASC",$this->payroll_tables()['adjustments'],$month)) as $r)$adjust[(int)$r->employee_id][]=['id'=>(int)$r->id,'kind'=>(string)$r->kind,'amount'=>(float)$r->amount,'reason'=>(string)$r->reason];
        // Salary advance instalments of this month (3.31.109): deductions from the requests, not added by hand.
        foreach($this->advance_payroll_lines($month,$emps) as $eid=>$lines)$adjust[$eid]=array_merge($adjust[$eid]??[],$lines);
        $rules=$this->payroll_rules();
        $out=[];
        foreach($emps as $e){
            $eid=(int)$e->id;
            if(!isset($rates[$eid])){$out[]=['employee'=>$e,'pay'=>null];continue;}
            $rows=[];
            foreach($days[$eid]??[] as $d){
                $d['approved_early']=$early[$eid][$d['date']]??0;
                if(isset($leave[$eid][$d['date']])){$d['leave_type']=$leave[$eid][$d['date']]['type'];$d['leave_paid']=$leave[$eid][$d['date']]['paid'];}
                $rows[]=$d;
            }
            $rate=$rates[$eid];
            if(!(int)$e->active && !empty($e->last_working_day))$rate['last_working_day']=(string)$e->last_working_day;
            $out[]=['employee'=>$e,'pay'=>PayCalculator::month($rate,$rules,$rows,$this->payroll_day_minutes($eid,min(gmdate('Y-m-t',strtotime($month.'-01')),current_time('Y-m-d'))),$month,$adjust[$eid]??[])];
        }
        return $out;
    }

    private function payroll_month_param(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        $m=sanitize_text_field(wp_unslash($_GET['month']??''));
        if(!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$m))$m=gmdate('Y-m',strtotime('first day of last month',current_time('timestamp')));
        return $m;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    private function payroll_redirect($args){
        wp_safe_redirect(add_query_arg($args,admin_url('admin.php?page=ews31-payroll')));
        exit;
    }

    public function admin_payroll(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        if(!$this->can('ews_manage_payroll'))wp_die('Access denied');
        $this->ensure_payroll_schema();
        $tab=sanitize_key($_GET['tab']??'month');
        if(!in_array($tab,['month','salaries','rules'],true))$tab='month';
        $month=$this->payroll_month_param();
        $vars=['tab'=>$tab,'month'=>$month,'rules'=>$this->payroll_rules(),'page_url'=>admin_url('admin.php?page=ews31-payroll'),
            'grace'=>(int)$this->global_grace_period(),'notice'=>sanitize_key($_GET['payroll_saved']??''),'error'=>PayRules::message(sanitize_key($_GET['payroll_error']??'')),'detail'=>null,'instalment_months'=>[],'people'=>[],'salaries'=>[],
            'moved'=>$this->advance_admin_notice(),'carried'=>['removed'=>absint($_GET['removed']??0),'check'=>absint($_GET['check']??0),'later'=>array_map(function($m){return gmdate('F Y',strtotime($m.'-01'));},CarriedDifference::months(sanitize_text_field(wp_unslash($_GET['later']??''))))]];
        if($tab==='month'){
            $employee=absint($_GET['employee']??0);
            $reads=$this->services()->completeRead();
            [$run,$people]=$reads->run(function()use($month,$employee){
                $run=$this->payroll_run($month);
                return [$run,$run?$this->payroll_payslips((int)$run->id,$employee):$this->payroll_month($month,$employee)];
            });
            $vars['run']=$run?['closed_at'=>(string)$run->closed_at,'closed_by'=>(string)(get_userdata((int)$run->closed_by)->display_name??'')]:null;
            $vars['can_close']=!$run&&$month<current_time('Y-m');
            $remade=(array)$this->option('ews_tables_remade');
            if(!empty($remade['tables']) && $month<=substr((string)($remade['at']??''),0,7))$vars['remade']=['at'=>(string)$remade['at'],'tables'=>array_map('strval',(array)$remade['tables'])];
            if($reads->failed()){$vars['error']=PayRules::message($reads->gone()!==''?'gone':'unread');$vars['can_close']=false;}
            if($employee&&$people){$vars['detail']=$people[0];$vars['instalment_months']=$this->advance_line_months;}
            else $vars['people']=$people;
            // Archived before 3.31.90 (no last working day) but signed in this month: not paid until it is set.
            if(!$run){
                global $wpdb;
                $first=$month.'-01';
                $vars['no_last_day']=(array)$wpdb->get_results($wpdb->prepare("SELECT e.id,e.name FROM %i e WHERE e.active=0 AND e.last_working_day IS NULL AND EXISTS (SELECT 1 FROM %i l WHERE l.employee_id=e.id AND l.work_date BETWEEN %s AND %s) ORDER BY e.name ASC LIMIT 50",$this->employees,$this->time_logs,$first,gmdate('Y-m-t',strtotime($first))));
            }
            $vars['export_url']=wp_nonce_url(add_query_arg(['action'=>'ews_payroll_export','month'=>$month],admin_url('admin-post.php')),'ews_payroll_export');
            $vars['pdf_url']=$run&&$employee?wp_nonce_url(add_query_arg(['action'=>'ews_payroll_pdf','month'=>$month,'employee'=>$employee],admin_url('admin-post.php')),'ews_payroll_pdf'):'';
        }elseif($tab==='salaries'){
            global $wpdb;
            $emps=(array)$this->people_active_list();
            $history=[];
            foreach((array)$wpdb->get_results($wpdb->prepare("SELECT * FROM %i ORDER BY effective_from DESC,id DESC",$this->payroll_table())) as $r)$history[(int)$r->employee_id][]=$this->payroll_rate_row($r);
            $today=current_time('Y-m-d');
            foreach($emps as $e){
                $list=$history[(int)$e->id]??[];
                $current=null;foreach($list as $r){if($r['effective_from']<=$today){$current=$r;break;}}
                $vars['salaries'][]=['employee'=>$e,'current'=>$current,'upcoming'=>array_values(array_filter($list,function($r)use($today){return $r['effective_from']>$today;})),'history'=>$list];
            }
            $vars['default_from']=current_time('Y-m').'-01';
            $vars['selected']=absint($_GET['employee']??0);
        }
        $this->print_template('admin/payroll',$vars+['run'=>null,'remade'=>null,'can_close'=>false,'pdf_url'=>'','no_last_day'=>[]]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /** The closed run of a month, if any. */
    private function payroll_run($month){
        global $wpdb;$this->ensure_payroll_schema();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE month=%s",$this->payroll_tables()['runs'],$month));
    }

    /** The closed payroll months ('Y-m') between two days (3.31.161, Leave return: their leave days stay leave). @return list<string>|null null: could not be read, so nobody knows (3.31.231) */
    private function payroll_closed_months($from,$to){
        global $wpdb;$this->ensure_payroll_schema();
        if((string)$to<(string)$from)return [];
        $reads=$this->services()->completeRead();
        $months=$reads->run(function()use($wpdb,$from,$to){return (array)$wpdb->get_col($wpdb->prepare("SELECT month FROM %i WHERE month BETWEEN %s AND %s",$this->payroll_tables()['runs'],substr((string)$from,0,7),substr((string)$to,0,7)));});
        return $reads->failed()?null:array_values(array_map('strval',$months));
    }

    /** A closed month's payslips, as payroll_month() rows (employee name and id as they were). @return array<int,array{employee:object,pay:array<string,mixed>}> */
    private function payroll_payslips($run_id,$only_employee=0){
        global $wpdb;$t=$this->payroll_tables();
        $where=$only_employee?$wpdb->prepare(' AND employee_id=%d',$only_employee):'';
        $out=[];
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are the plugin's own, built from $wpdb->prefix; the SQL is fixed text and prepare() fragments built in this function
        foreach((array)$wpdb->get_results($wpdb->prepare("SELECT employee_id,data FROM {$t['payslips']} WHERE run_id=%d{$where}",$run_id)) as $r){
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $d=json_decode((string)$r->data,true);
            if(!is_array($d)||!isset($d['pay']))continue;
            $out[]=['employee'=>(object)['id'=>(int)$r->employee_id,'name'=>(string)($d['employee']['name']??'')],'pay'=>$d['pay']+(isset($d['rules']['day_divisor'])?['divisor'=>(int)$d['rules']['day_divisor']]:[])];   // the divisor the month was closed with
        }
        usort($out,function($a,$b){return strcasecmp($a['employee']->name,$b['employee']->name);});
        return $out;
    }

    private function payroll_month_post(){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- called only from payroll_adjust_save(), payroll_close() and payroll_reopen(), after check_admin_referer()
        $m=sanitize_text_field(wp_unslash($_POST['month']??''));
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$m)?$m:'';
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    public function payroll_adjust_save(){
        if(!$this->can('ews_manage_payroll'))wp_die('Access denied');
        check_admin_referer('ews_payroll_adjust_save');
        $on=$this->services()->wholeSave()->connection();   // what is read from here on is saved on this connection, or not at all (3.31.231)
        global $wpdb;$this->ensure_payroll_schema();
        $month=$this->payroll_month_post();$eid=absint($_POST['employee_id']??0);
        $back=['month'=>$month,'employee'=>$eid];
        $emp=$eid?$this->people_employee($eid):null;
        if(!$month||!$emp)$this->payroll_redirect(['payroll_error'=>$this->save_answer($on,'employee','not_saved')]);
        if($this->payroll_run($month))$this->payroll_redirect($back+['payroll_error'=>$this->save_answer($on,'closed','not_saved')]);
        [$adj,$error]=PayRules::adjustment(['kind'=>(string)wp_unslash($_POST['kind']??''),'amount'=>(string)wp_unslash($_POST['amount']??''),'reason'=>sanitize_text_field(wp_unslash((string)($_POST['reason']??'')))]);   // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PayRules::adjustment() checks the kind against its list and parses the amount, exactly as before
        if($error)$this->payroll_redirect($back+['payroll_error'=>$error]);
        $t=$this->payroll_tables();$row=['employee_id'=>$eid,'month'=>$month,'kind'=>$adj['kind'],'amount'=>$adj['amount'],'reason'=>$adj['reason'],'created_by'=>get_current_user_id(),'created_at'=>current_time('mysql')];
        $error=$this->payroll_adjust_locked($month,function()use($wpdb,$t,$row,$eid){
            $this->services()->wholeSave()->about('employee',$eid);
            return $wpdb->insert($t['adjustments'],$row,['%d','%s','%s','%f','%s','%d','%s']);
        },function()use($wpdb,$t,$row){
            return $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE employee_id=%d AND month=%s AND kind=%s AND amount=%f AND reason=%s AND created_by=%d AND created_at=%s ORDER BY id DESC LIMIT 1 FOR UPDATE",array_merge([$t['adjustments']],array_values($row))));
        },$on);
        if($error!=='')$this->payroll_redirect($back+['payroll_error'=>$error]);
        $this->audit('pay_adjustment_added','employee',$eid,$emp->name.' '.$month.': '.($adj['kind']==='bonus'?'bonus':'deduction').' — '.$adj['reason']);
        $this->payroll_redirect($back+['payroll_saved'=>'adjustment']);
    }

    public function payroll_adjust_delete(){
        if(!$this->can('ews_manage_payroll'))wp_die('Access denied');
        check_admin_referer('ews_payroll_adjust_delete');
        $on=$this->services()->wholeSave()->connection();
        global $wpdb;$this->ensure_payroll_schema();$t=$this->payroll_tables();
        $stop=function(){$this->payroll_redirect(['payroll_error'=>'not_saved']);};   // the row could not be read: not "does not exist"
        $r=$this->advance_reads(function()use($wpdb,$t){return $wpdb->get_row($wpdb->prepare("SELECT a.*,e.name FROM %i a LEFT JOIN %i e ON e.id=a.employee_id WHERE a.id=%d",$t['adjustments'],$this->employees,absint($_POST['adjustment_id']??0)));},$stop);
        if(!$r)$this->payroll_redirect(['payroll_error'=>$this->save_answer($on,'not_found','not_saved')]);
        $back=['month'=>(string)$r->month,'employee'=>(int)$r->employee_id];
        if($this->payroll_run((string)$r->month))$this->payroll_redirect($back+['payroll_error'=>$this->save_answer($on,'closed','not_saved')]);
        $error=$this->payroll_adjust_locked((string)$r->month,function()use($wpdb,$t,$r){
            $this->services()->wholeSave()->about('employee',(int)$r->employee_id);
            return $wpdb->delete($t['adjustments'],['id'=>(int)$r->id],['%d']);
        },function()use($t,$r){return $this->payroll_row_gone($t['adjustments'],(int)$r->id);},$on);
        if($error!=='')$this->payroll_redirect($back+['payroll_error'=>$error]);
        $this->audit('pay_adjustment_removed','employee',(int)$r->employee_id,(string)$r->name.' '.$r->month.': '.$r->kind.' — '.$r->reason);
        $this->payroll_redirect($back+['payroll_saved'=>'adjustment_removed']);
    }

    public function payroll_close(){
        if(!$this->can('ews_manage_payroll'))wp_die('Access denied');
        check_admin_referer('ews_payroll_close');
        $on=$this->services()->wholeSave()->connection();   // before the lock: when the answer about it is lost, the lock is not held (3.31.231)
        $this->ensure_payroll_schema();
        $month=$this->payroll_month_post();
        if(!$month)$this->payroll_redirect(['payroll_error'=>'month']);
        $back=['month'=>$month];
        if($month>=current_time('Y-m'))$this->payroll_redirect($back+['payroll_error'=>'not_ended']);
        // One lock for every month (3.31.116): a late advance instalment is due in each open month, so a close and a reopen of any
        // month never run at the same time. The locked part returns a code; redirecting inside it would skip the lock release.
        $r=$this->ews_with_lock('payroll',function()use($month,$on){return $this->payroll_close_locked($month,$on);},['error'=>'busy'],20);
        if(isset($r['error']))$this->payroll_redirect($back+['payroll_error'=>$r['error']]);
        $rules=$this->payroll_rules();
        if($rules['employee_view']){
            $label=date_i18n('F Y',strtotime($month.'-01'));
            foreach($r['people'] as $x){
                if(!empty($x['employee']->wp_user_id))$this->notify((int)$x['employee']->wp_user_id,'payroll',__('Payslip ready','workforce-one'),sprintf(/* translators: %s: month and year */__('Your payslip for %s is ready in My Pay.','workforce-one'),$label),['type'=>'info','entity_id'=>$r['run_id'],'url'=>add_query_arg('ews_view','pay',$this->app_home_url())]);
            }
        }
        $this->payroll_redirect($back+['payroll_saved'=>'closed']);
    }

    /**
     * Before figures that people are paid by. A setting whose read failed in an earlier request is remembered as never saved, and its default would be used;
     * the shifts and their history may have been read, and refused, earlier in this one, where nobody was watching. The payroll rules are read again too
     * (3.31.231): this request may have read them before it waited for the lock, while somebody was saving new ones. Inside the complete read: it reads.
     */
    private function payroll_fresh(){
        $this->payroll_rules_forget();
        $this->invalidate_schedule_runtime_cache();
        $this->invalidate_working_hours_runtime_cache();
        $this->invalidate_company_leave_runtime_cache();
        $this->journey_early=null;   // who was not here yet: a read refused earlier looks like nobody
    }

    /** A month's figures cannot be trusted: said in the Audit Log with the database's own words. @return array{error:string} */
    private function payroll_unread($month,\WorkforceOne\Platform\Data\CompleteRead $reads){
        $this->audit('payroll_unread','payroll',0,$month.': some records could not be read, so nothing was closed, reopened or exported. The database said: '.mb_substr($reads->error(),0,300));
        return ['error'=>$reads->gone()!==''?'gone':'unread'];
    }

    /**
     * A bonus or a deduction is added or removed under the lock of closing (3.31.228): one saved while the month is being closed would be on no payslip.
     * @param callable $write returns false when the database refused it @param callable $kept whether it was done, when the connection was lost during it
     * @param object|null $on WholeSave::connection() from before the first read @return string '' or an error code
     */
    private function payroll_adjust_locked($month,callable $write,callable $kept,$on){
        return $this->ews_with_lock('payroll',function()use($month,$write,$kept,$on){
            $reads=$this->services()->completeRead();
            $run=$reads->run(function()use($month){return $this->payroll_run($month);});
            if($reads->failed())return 'not_saved';
            if($run)return $this->save_answer($on,'closed','not_saved');
            $save=$this->services()->wholeSave();
            return $save->one($write,$kept,$on)===$save::FAILED?'not_saved':'';
        },'busy',20);
    }

    /** Whether a row that was being deleted is gone; a read that failed is not an answer. */
    private function payroll_row_gone($table,$id){
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE id=%d FOR UPDATE",$table,(int)$id))===null && (string)$wpdb->last_error==='';
    }

    /** Closes a month under the payroll lock. $on: WholeSave::connection() from before the lock. @return array{error:string}|array{run_id:int,people:list<array<string,mixed>>} */
    private function payroll_close_locked($month,$on=null){
        global $wpdb;$t=$this->payroll_tables();$save=$this->services()->wholeSave();
        $stop=function($code)use($on){return ['error'=>$this->save_answer($on,$code)];};
        // Worked out before the transaction: it may create tables, which would end an open transaction on MySQL. A read that failed looks like
        // "nobody signed in", so with one of them the month is not closed (3.31.228).
        $reads=$this->services()->completeRead();
        [$run,$people,$rules]=$reads->run(function()use($month){
            $this->payroll_fresh();
            $run=$this->payroll_run($month);
            return [$run,$run?[]:$this->payroll_month($month),$this->payroll_rules()];
        });
        if($reads->failed())return $this->payroll_unread($month,$reads);
        if($run)return $stop('already_closed');
        $people=array_values(array_filter($people,function($x){return $x['pay']!==null;}));
        if(!$people)return $stop('nothing');
        foreach($people as $x)if($x['pay']['review'])return $stop('review');
        $total=round(array_sum(array_map(function($x){return (float)$x['pay']['net'];},$people)),2);
        // One transaction (3.31.90): the month is closed with every payslip, or not at all; also when the connection is lost on the way (3.31.231).
        $run_id=0;$uid=(int)get_current_user_id();$now=current_time('mysql');
        $saved=$save->run(function()use($wpdb,$t,$save,$month,$people,$rules,$total,$uid,$now,&$run_id){
            if(!$wpdb->insert($t['runs'],['month'=>$month,'employees'=>count($people),'total_net'=>$total,'currency'=>$rules['currency'],'closed_by'=>$uid,'closed_at'=>$now],['%s','%d','%f','%s','%d','%s']))return stripos((string)$wpdb->last_error,'duplicate')!==false?'already_closed':'save';
            $run_id=(int)$wpdb->insert_id;$save->about('payroll',$run_id);
            foreach($people as $x){
                if(!$wpdb->insert($t['payslips'],['run_id'=>$run_id,'employee_id'=>(int)$x['employee']->id,'net'=>$x['pay']['net'],
                    'data'=>wp_json_encode(['employee'=>['id'=>(int)$x['employee']->id,'name'=>(string)$x['employee']->name],'currency'=>$rules['currency'],'rules'=>$rules,'pay'=>$x['pay']])],['%d','%d','%f','%s']))return 'save';
            }
            if((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE run_id=%d",$t['payslips'],$run_id))!==count($people))return 'save';
            // Salary advance instalments on these payslips are taken now (3.31.109), in the same transaction. Each must be taken by this
            // month: one already taken by another month means these payslips deduct it a second time (3.31.116), so nothing is closed.
            if(!$this->advances_enabled())return true;
            $taken=$this->advance_mark_taken($run_id,$people);
            return $taken===true?true:($taken==='changed'?'changed':'save');
        },function()use($wpdb,$t,$uid,$now,&$run_id){
            return $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE id=%d AND closed_by=%d AND closed_at=%s FOR UPDATE",$t['runs'],$run_id,$uid,$now));
        },$on);
        if($saved!==true)return ['error'=>(string)$saved];
        $this->audit('payroll_closed','payroll',$run_id,$month.': '.count($people).' payslips');
        return ['run_id'=>$run_id,'people'=>$people];
    }

    public function payroll_reopen(){
        if(!$this->can('ews_manage_payroll'))wp_die('Access denied');
        check_admin_referer('ews_payroll_reopen');
        $on=$this->services()->wholeSave()->connection();   // before the lock, as closing
        $this->ensure_payroll_schema();
        $month=$this->payroll_month_post();
        if(!$month)$this->payroll_redirect(['month'=>$month,'payroll_error'=>'not_closed']);
        $r=$this->ews_with_lock('payroll',function()use($month,$on){return $this->payroll_reopen_locked($month,$on);},['error'=>'busy'],20);
        if(isset($r['error']))$this->payroll_redirect(['month'=>$month,'payroll_error'=>$r['error']]+(empty($r['later'])?[]:['later'=>implode(',',$r['later'])]));
        $this->payroll_redirect(['month'=>$month,'payroll_saved'=>'reopened']+array_filter(['removed'=>$r['removed'],'check'=>$r['check'],'later'=>implode(',',$r['later'])]));
    }

    /**
     * What the corrections of a month carried to later ones (docs/tasks/money-atomic.md §11), inside a complete read.
     * @return array{remove:list<object>,check:list<object>,left:list<object>,months:list<string>,closed:list<string>,notes:bool} CarriedDifference::match(), which of
     *         those months are closed, and whether a correction has a note to clear
     */
    private function payroll_carried($month){
        global $wpdb;
        $rows=(array)$wpdb->get_results($wpdb->prepare("SELECT id,employee_id,month,kind,reason FROM %i WHERE month>%s AND reason LIKE %s ORDER BY id",$this->payroll_tables()['adjustments'],$month,$wpdb->esc_like(CarriedDifference::BEGINS).'%'));
        $corrections=$this->cx_payroll_corrections($month);
        $m=CarriedDifference::match($rows,$corrections,$month);
        $closed=$m['months']?array_values(array_intersect($m['months'],(array)$this->payroll_closed_months($m['months'][0].'-01',end($m['months']).'-01'))):[];
        return $m+['closed'=>$closed,'notes'=>(bool)array_filter($corrections,function($c){return (string)$c->payroll_note!=='';})];
    }

    /**
     * Reopens a month under the payroll lock, in one transaction (3.31.116): the run, its payslips and its advance instalments change
     * together or not at all. The month is then worked out from the corrected attendance again, so the difference its corrections carried to a later month is
     * taken back with it; when that month is closed, nothing is reopened (3.31.231, owner).
     * @param object|null $on WholeSave::connection() from before the lock
     * @return array{error:string,later?:list<string>}|array{run_id:int,removed:int,check:int,later:list<string>}
     */
    private function payroll_reopen_locked($month,$on=null){
        global $wpdb;$t=$this->payroll_tables();$save=$this->services()->wholeSave();
        $reads=$this->services()->completeRead();
        [$run,$carried]=$reads->run(function()use($month){
            $run=$this->payroll_run($month);
            if(!$run)return [null,null];
            // Its payslips are deleted: only when it can be worked out again. With a table of its records gone they are the only right figures left (3.31.231).
            $this->payroll_month($month,0,true);
            return [$run,$this->payroll_carried($month)];
        });
        if($reads->failed())return ['error'=>$this->payroll_unread($month,$reads)['error']==='gone'?'gone':'reopen_save'];
        if(!$run)return ['error'=>$this->save_answer($on,'not_closed','reopen_save')];
        if($carried['closed'])return ['error'=>$this->save_answer($on,'carried_closed','reopen_save'),'later'=>$carried['closed']];
        $saved=$save->run(function()use($wpdb,$t,$save,$run,$carried,$month){
            $save->about('payroll',(int)$run->id);
            $n=$wpdb->delete($t['runs'],['id'=>(int)$run->id],['%d']);
            if($n===false)return 'reopen_save';
            if($n!==1)return 'not_closed';   // reopened by someone else meanwhile
            if($wpdb->delete($t['payslips'],['run_id'=>(int)$run->id],['%d'])===false)return 'reopen_save';
            // Its advance instalments are due again (3.31.109), also when advances are switched off since.
            if($this->advance_release_run((int)$run->id)===false)return 'reopen_save';
            foreach($carried['remove'] as $a)if($wpdb->delete($t['adjustments'],['id'=>(int)$a->id],['%d'])===false)return 'reopen_save';
            return !$carried['notes'] || $this->cx_payroll_released($month)?true:'reopen_save';
        },function()use($t,$run){return $this->payroll_row_gone($t['runs'],(int)$run->id);},$on);
        if($saved!==true)return ['error'=>$saved===$save::FAILED?'reopen_save':(string)$saved];
        $this->audit('payroll_reopened','payroll',(int)$run->id,$month);
        foreach($carried['remove'] as $a)$this->audit('pay_adjustment_removed','employee',(int)$a->employee_id,$this->people_name((int)$a->employee_id).' '.$a->month.': '.$a->kind.' — '.$a->reason.' — '.$month.' was reopened');
        foreach($carried['check'] as $c)$this->audit('pay_adjustment_check','employee',(int)$c->employee_id,$c->employee_name.': correction #'.(int)$c->id.' for '.$c->work_date.'. '.$month.' has it in its figures again. If its difference was added by hand to a later month, remove it there.');
        foreach($carried['left'] as $a)$this->audit('pay_adjustment_check','employee',(int)$a->employee_id,$this->people_name((int)$a->employee_id).' '.$a->month.': '.$a->kind.' — '.$a->reason.' — was not taken back, as it is not what the plugin itself had carried. '.$month.' has the corrected day in its figures again: if this is the same difference, remove it.');
        return ['run_id'=>(int)$run->id,'removed'=>count($carried['remove']),'check'=>count($carried['check'])+count($carried['left']),'later'=>$carried['months']];
    }

    /** My Pay: switched on by an administrator, for an employee with a salary or a payslip. */
    private function payroll_view_available(){
        if(!$this->option('ews_payroll_employee_view'))return false;
        $emp=$this->current_employee();
        if(!$emp)return false;
        global $wpdb;$this->ensure_payroll_schema();
        return (bool)$wpdb->get_var($wpdb->prepare("SELECT 1 FROM %i WHERE employee_id=%d LIMIT 1",$this->payroll_table(),(int)$emp->id))
            || (bool)$wpdb->get_var($wpdb->prepare("SELECT 1 FROM %i WHERE employee_id=%d LIMIT 1",$this->payroll_tables()['payslips'],(int)$emp->id));
    }

    /** Employee app → My Pay: a closed month's payslip, or the current month as an estimate. Only the employee's own. */
    private function pay_content(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        $emp=$this->current_employee();
        if(!$emp)return $this->ews_empty_state('Employee profile required','Your account is not linked to an active employee.');
        global $wpdb;$t=$this->payroll_tables();
        $closed=[];
        foreach((array)$wpdb->get_results($wpdb->prepare("SELECT r.month,r.closed_at,s.data FROM %i s JOIN %i r ON r.id=s.run_id WHERE s.employee_id=%d ORDER BY r.month DESC",$t['payslips'],$t['runs'],(int)$emp->id)) as $r){
            $d=json_decode((string)$r->data,true);
            if(is_array($d)&&isset($d['pay']))$closed[(string)$r->month]=['pay'=>$d['pay'],'currency'=>(string)($d['currency']??''),'rules'=>(array)($d['rules']??[]),'closed_at'=>(string)$r->closed_at];
        }
        $current=current_time('Y-m');
        $months=array_keys($closed);if(!in_array($current,$months,true))$months[]=$current;
        rsort($months);
        $req=sanitize_text_field(wp_unslash($_GET['month']??''));
        $month=preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$req)?$req:($closed?array_key_first($closed):$current);
        $rules=$this->payroll_rules();
        $slip=null;$final=false;$closed_at='';$currency=$rules['currency'];$used_rules=$rules;
        if(isset($closed[$month])){
            $slip=$closed[$month]['pay'];$final=true;$closed_at=$closed[$month]['closed_at'];
            if($closed[$month]['currency']!=='')$currency=$closed[$month]['currency'];
            if($closed[$month]['rules'])$used_rules=$closed[$month]['rules']+$rules;
        }elseif($month===$current){
            $rows=$this->payroll_month($month,(int)$emp->id);
            $slip=$rows[0]['pay']??null;
        }
        $i=array_search($month,$months,true);
        $previous=gmdate('Y-m',strtotime('first day of last month',current_time('timestamp')));
        wp_enqueue_style('workforce-one-pay');
        return $this->render_template('app/pay',[
            'month'=>$month,'month_label'=>gmdate('F Y',strtotime($month.'-01')),'slip'=>$slip,'final'=>$final,'closed_at'=>$closed_at,'currency'=>$currency,'rules'=>$used_rules,
            'older_url'=>$i!==false&&isset($months[$i+1])?add_query_arg(['ews_view'=>'pay','month'=>$months[$i+1]],$this->app_home_url()):'',
            'newer_url'=>$i!==false&&$i>0?add_query_arg(['ews_view'=>'pay','month'=>$months[$i-1]],$this->app_home_url()):'',
            'preparing'=>$month===$current&&!isset($closed[$previous])?gmdate('F Y',strtotime($previous.'-01')):'',
            'pdf_url'=>isset($closed[$month])?wp_nonce_url(add_query_arg(['action'=>'ews_payslip_pdf','month'=>$month],admin_url('admin-post.php')),'ews_payslip_pdf'):'',
        ]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /** A payslip row of a closed month: [data, closed_at] or null. */
    private function payroll_payslip($month,$employee_id){
        global $wpdb;$t=$this->payroll_tables();$this->ensure_payroll_schema();
        $r=$wpdb->get_row($wpdb->prepare("SELECT s.data,r.closed_at FROM %i s JOIN %i r ON r.id=s.run_id WHERE r.month=%s AND s.employee_id=%d",$t['payslips'],$t['runs'],$month,$employee_id));
        $d=$r?json_decode((string)$r->data,true):null;
        return is_array($d)&&isset($d['pay'])?[$d,(string)$r->closed_at]:null;
    }

    /** Send a closed month's payslip as a PDF download. */
    private function payroll_send_pdf($month,array $slip){
        [$d,$closed_at]=$slip;
        $font=\WorkforceOne\Pdf\TrueTypeFont::fromFile(dirname(__DIR__).'/assets/vendor/dejavu/DejaVuSans.ttf');
        $pdf=\WorkforceOne\Payroll\PayslipPdf::render($font,[
            'company'=>wp_specialchars_decode((string)get_bloginfo('name'),ENT_QUOTES),'employee'=>(string)($d['employee']['name']??''),'month_label'=>gmdate('F Y',strtotime($month.'-01')),
            'closed_at'=>$closed_at,'currency'=>(string)($d['currency']??$this->payroll_rules()['currency']),'rules'=>(array)($d['rules']??[])+$this->payroll_rules(),'pay'=>$d['pay'],'generated'=>current_time('j M Y H:i'),
        ]);
        $name=sanitize_file_name('payslip-'.$month.'-'.remove_accents((string)($d['employee']['name']??'employee')));
        \WorkforceOne\Support\Download::send($pdf,'application/pdf',($name!==''?$name:'payslip-'.$month).'.pdf');
        exit;
    }

    /** wp-admin: any employee's payslip of a closed month. */
    public function payroll_pdf(){
        if(!$this->can('ews_manage_payroll'))wp_die('Access denied');
        check_admin_referer('ews_payroll_pdf');
        $month=$this->payroll_month_param();$eid=absint($_GET['employee']??0);
        $slip=$this->payroll_payslip($month,$eid);
        if(!$slip)$this->payroll_redirect(['month'=>$month,'employee'=>$eid,'payroll_error'=>'not_closed']);
        $this->audit('payslip_downloaded','employee',$eid,$month);
        $this->payroll_send_pdf($month,$slip);
    }

    /** My Pay: the signed-in employee's own payslip of a closed month. */
    public function payslip_pdf(){
        if(!is_user_logged_in())wp_die('Access denied',403);
        check_admin_referer('ews_payslip_pdf');
        $emp=$this->current_employee();
        if(!$emp||!$this->option('ews_payroll_employee_view'))wp_die('Access denied',403);
        $month=$this->payroll_month_param();
        $slip=$this->payroll_payslip($month,(int)$emp->id);
        if(!$slip)wp_die('No payslip for this month.',404);
        $this->payroll_send_pdf($month,$slip);
    }

    public function payroll_rate_save(){
        if(!$this->can('ews_manage_payroll'))wp_die('Access denied');
        check_admin_referer('ews_payroll_rate_save');
        $save=$this->services()->wholeSave();$on=$save->connection();
        global $wpdb;$this->ensure_payroll_schema();
        $eid=absint($_POST['employee_id']??0);
        $emp=$eid?$this->people_employee($eid):null;
        if(!$emp)$this->payroll_redirect(['tab'=>'salaries','payroll_error'=>$this->save_answer($on,'employee','not_saved')]);
        $post=wp_unslash($_POST);
        $post['note']=sanitize_text_field((string)($post['note']??''));
        $post['allowance_name']=array_map('sanitize_text_field',array_map('strval',(array)($post['allowance_name']??[])));
        [$rate,$error]=PayRules::rate($post);
        if($error)$this->payroll_redirect(['tab'=>'salaries','employee'=>$eid,'payroll_error'=>$error]);
        $row=['employee_id'=>$eid,'effective_from'=>$rate['effective_from'],'basic'=>$rate['basic'],'allowances'=>wp_json_encode($rate['allowances']),'note'=>$rate['note'],'created_by'=>get_current_user_id(),'created_at'=>current_time('mysql')];
        $saved=$save->one(function()use($wpdb,$row,$save,$eid){
            $save->about('employee',$eid);
            return $wpdb->insert($this->payroll_table(),$row,['%d','%s','%f','%s','%s','%d','%s']);
        },function()use($wpdb,$row){
            return $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE employee_id=%d AND effective_from=%s AND basic=%f AND allowances=%s AND note=%s AND created_by=%d AND created_at=%s ORDER BY id DESC LIMIT 1 FOR UPDATE",array_merge([$this->payroll_table()],array_values($row))));
        },$on);
        if($saved===$save::FAILED)$this->payroll_redirect(['tab'=>'salaries','employee'=>$eid,'payroll_error'=>'not_saved']);
        // Never the amounts: the Audit Log is open to more people than payroll.
        $this->audit('pay_rate_saved','employee',$eid,$emp->name.': salary from '.$rate['effective_from']);
        $this->payroll_redirect(['tab'=>'salaries','payroll_saved'=>'rate']);
    }

    public function payroll_rate_delete(){
        if(!$this->can('ews_manage_payroll'))wp_die('Access denied');
        check_admin_referer('ews_payroll_rate_delete');
        $save=$this->services()->wholeSave();$on=$save->connection();
        global $wpdb;$this->ensure_payroll_schema();
        $id=absint($_POST['rate_id']??0);
        $stop=function(){$this->payroll_redirect(['tab'=>'salaries','payroll_error'=>'not_saved']);};
        $r=$this->advance_reads(function()use($wpdb,$id){return $id?$wpdb->get_row($wpdb->prepare("SELECT r.employee_id,r.effective_from,e.name FROM %i r LEFT JOIN %i e ON e.id=r.employee_id WHERE r.id=%d",$this->payroll_table(),$this->employees,$id)):null;},$stop);
        if(!$r)$this->payroll_redirect(['tab'=>'salaries','payroll_error'=>$this->save_answer($on,'not_found','not_saved')]);
        $gone=$save->one(function()use($wpdb,$id,$save,$r){
            $save->about('employee',(int)$r->employee_id);
            return $wpdb->delete($this->payroll_table(),['id'=>$id],['%d']);
        },function()use($id){return $this->payroll_row_gone($this->payroll_table(),$id);},$on);
        if($gone===$save::FAILED)$this->payroll_redirect(['tab'=>'salaries','payroll_error'=>'not_saved']);
        $this->audit('pay_rate_deleted','employee',(int)$r->employee_id,(string)$r->name.': salary from '.$r->effective_from.' removed');
        $this->payroll_redirect(['tab'=>'salaries','payroll_saved'=>'deleted']);
    }

    public function payroll_rules_save(){
        if(!$this->can('ews_manage_payroll'))wp_die('Access denied');
        check_admin_referer('ews_payroll_rules_save');
        [$rules,$error]=PayRules::rules(wp_unslash($_POST));
        if($error)$this->payroll_redirect(['tab'=>'rules','payroll_error'=>$error]);
        $on=$this->services()->wholeSave()->connection();
        $error=$this->ews_with_lock('payroll',function()use($rules,$on){return $this->payroll_rules_write($rules,$on);},'busy',20);
        if($error!=='')$this->payroll_redirect(['tab'=>'rules','payroll_error'=>$error]);
        $this->audit('payroll_rules_saved','settings',0,'Payroll rules');
        $this->payroll_redirect(['tab'=>'rules','payroll_saved'=>'rules']);
    }

    public function payroll_export(){
        if(!$this->can('ews_manage_payroll'))wp_die('Access denied');
        check_admin_referer('ews_payroll_export');
        if(!class_exists('ZipArchive'))wp_die('The PHP ZipArchive extension is required for Excel export.');
        $month=$this->payroll_month_param();
        $reads=$this->services()->completeRead();
        [$run,$people]=$reads->run(function()use($month){
            $this->payroll_fresh();
            $run=$this->payroll_run($month);
            return [$run,$run?$this->payroll_payslips((int)$run->id):array_values(array_filter($this->payroll_month($month),function($x){return $x['pay']!==null;}))];
        });
        if($reads->failed())$this->payroll_redirect(['month'=>$month,'payroll_error'=>$this->payroll_unread($month,$reads)['error']]);
        $headers=['Employee','Basic','Allowances','Monthly pay','Paid for','Overtime (h:mm)','Overtime pay','Absent days','Absence','Late (min)','Late','Early leave (min)','Early leave','Unpaid leave days','Unpaid leave','Attendance deductions','Bonuses','Other deductions','Net pay','Days to review'];
        $rows=[];$days=[];
        foreach($people as $x){
            $p=$x['pay'];$name=(string)$x['employee']->name;
            $rows[]=[$name,$p['basic'],$p['allowances_total'],$p['monthly'],$p['prorated']?'From '.$p['prorated']['from'].(!empty($p['prorated']['left'])?' to '.$p['prorated']['to']:''):'Full month',PayCalculator::hm((int)$p['overtime']['minutes']),$p['overtime']['amount'],
                count($p['absence']['days']),-$p['absence']['amount'],(int)$p['late']['minutes'],-$p['late']['amount'],(int)$p['early']['minutes'],-$p['early']['amount'],
                count($p['leave']['days']),-$p['leave']['amount'],-$p['deductions'],$p['bonuses']['amount'],-$p['manual']['amount'],$p['net'],count($p['review'])];
            foreach($p['absence']['days'] as $d)$days[]=[$name,$d['date'],'Absent','',-$d['amount']];
            foreach($p['late']['days'] as $d)$days[]=[$name,$d['date'],'Late arrival (in '.$d['sign_in'].')',$d['minutes'],-$d['amount']];
            foreach($p['early']['days'] as $d)$days[]=[$name,$d['date'],'Early leave without approval (out '.$d['sign_out'].')',$d['minutes'],-$d['amount']];
            foreach($p['leave']['days'] as $d)$days[]=[$name,$d['date'],$d['type'].' ('.$d['paid'].'% paid)','',-$d['amount']];
            foreach($p['overtime']['days'] as $d)$days[]=[$name,$d['date'],'Overtime × '.$d['rate'].($d['off']?' (day off)':''),$d['minutes'],$d['amount']];
            foreach($p['review'] as $d)$days[]=[$name,$d['date'],'To review: '.$d['reason'],'',''];
            foreach($p['bonuses']['items'] as $a)$days[]=[$name,$month,'Bonus: '.$a['reason'],'',$a['amount']];
            foreach($p['manual']['items'] as $a)$days[]=[$name,$month,'Deduction: '.$a['reason'],'',-$a['amount']];
        }
        $label=gmdate('F Y',strtotime($month.'-01'));
        $xlsx=$this->payroll_xlsx([
            ['Payroll '.$label,$headers,$rows,[26,12,12,12,16,14,12,12,12,10,12,14,12,14,12,14,12,14,14,12]],
            ['Days',['Employee','Date','Item','Minutes','Amount'],$days,[26,12,44,10,12]],
        ]);
        $this->audit('payroll_exported','payroll',0,$month.' ('.count($people).' employees'.($run?', closed':'').')');
        \WorkforceOne\Support\Download::send($xlsx,'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','payroll-'.$month.'.xlsx');
        exit;
    }

    /**
     * A plain workbook: per sheet [name, headers, rows, column widths]. Numbers stay numbers.
     * @param array<int,array{0:string,1:array<int,string>,2:array<int,array<int,mixed>>,3:array<int,int>}> $sheets
     */
    private function payroll_xlsx(array $sheets){
        $tmp=wp_tempnam('workforce-one-payroll.xlsx');$zip=new ZipArchive();
        if($zip->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)wp_die('Could not create Excel workbook.');
        $entries='';$rels='';$overrides='';
        foreach($sheets as $i=>[$name,$headers,$rows,$widths]){
            $n=$i+1;
            $xml='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
            foreach($headers as $c=>$h)$xml.='<col min="'.($c+1).'" max="'.($c+1).'" width="'.(int)($widths[$c]??14).'" customWidth="1"/>';
            $xml.='</cols><sheetData>';
            foreach(array_merge([$headers],$rows) as $r=>$row){
                $xml.='<row r="'.($r+1).'">';
                foreach(array_values($row) as $c=>$v){
                    $ref=$this->report_xlsx_col($c+1).($r+1);
                    if($r>0&&(is_int($v)||is_float($v)))$xml.='<c r="'.$ref.'" s="2"><v>'.(is_float($v)?round($v,2):$v).'</v></c>';
                    else $xml.='<c r="'.$ref.'" s="'.($r===0?1:0).'" t="inlineStr"><is><t xml:space="preserve">'.$this->report_xlsx_escape($v).'</t></is></c>';
                }
                $xml.='</row>';
            }
            $xml.='</sheetData></worksheet>';
            $zip->addFromString('xl/worksheets/sheet'.$n.'.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$xml);
            $entries.='<sheet name="'.$this->report_xlsx_escape(mb_substr($name,0,31)).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
            $rels.='<Relationship Id="rId'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';
            $overrides.='<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $rels.='<Relationship Id="rId'.(count($sheets)+1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $zip->addFromString('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$overrides.'</Types>');
        $zip->addFromString('_rels/.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$entries.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
        $zip->addFromString('xl/styles.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFEEF2FF"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" applyFont="1" applyFill="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        $zip->close();
        $data=(string)file_get_contents($tmp);wp_delete_file($tmp);
        return $data;
    }
}
