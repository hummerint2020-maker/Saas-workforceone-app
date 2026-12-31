<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Payroll\Advances;
use WorkforceOne\Approvals\Workflows;

/**
 * Salary advances (3.31.109, approvals stage 5; owner decisions 2026-10-17, docs/tasks/approvals.md,
 * mockup docs/mockups/new-types/). Off by default (wp-admin → Features).
 *
 * The employee asks from My requests → New request: an amount and the months to pay it back over,
 * within the limits (settings: months of salary, a fixed most, instalments, one open at a time,
 * months with the company). It runs on the approval engine (workflow salary_advance; by default the
 * direct manager, then Finance). Once approved, Finance records it as paid (wp-admin → Advances,
 * with the date and how) and the instalments come off the pay from the month after, one a month,
 * as a deduction line in Payroll and on the payslip. Finance can move one month's instalment to the
 * end. An employee who leaves: a warning when they are made inactive, and the rest comes off the pay
 * of their last month. An instalment is taken once its month is closed in Payroll.
 * Amounts are not written to the Audit Log (as for salaries). Rules: src/Payroll/Advances.php.
 * Behaviour: tests/e2e_advances.py.
 */
trait EWS_Advances_Trait {

    private function advances_enabled(){ return (bool)$this->option('ews_feature_advances'); }

    /** @return array{months_salary:float,max_amount:float,max_instalments:int,one_open:int,min_service_months:int} */
    private function advance_settings(){ return Advances::settings($this->option('ews_advance_settings')); }

    /** @return array{advances:string,instalments:string} */
    private function advances_tables(){
        global $wpdb;
        return ['advances'=>$wpdb->prefix.'ews_salary_advances','instalments'=>$wpdb->prefix.'ews_advance_instalments'];
    }

    private function ensure_advances_schema(){
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $t=$this->advances_tables();$c=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$t['advances']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            employee_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            instalments TINYINT UNSIGNED NOT NULL DEFAULT 1,
            reason VARCHAR(255) NOT NULL DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'Pending',
            requested_at DATETIME NOT NULL,
            decided_at DATETIME NULL,
            paid_on DATE NULL,
            paid_method VARCHAR(20) NOT NULL DEFAULT '',
            paid_note VARCHAR(190) NOT NULL DEFAULT '',
            paid_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY employee_status (employee_id,status),
            KEY status (status)
        ) {$c};");
        dbDelta("CREATE TABLE {$t['instalments']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            advance_id BIGINT UNSIGNED NOT NULL,
            employee_id BIGINT UNSIGNED NOT NULL,
            month CHAR(7) NOT NULL,
            seq TINYINT UNSIGNED NOT NULL DEFAULT 1,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            moved TINYINT UNSIGNED NOT NULL DEFAULT 0,
            taken_run_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY employee_month (employee_id,month),
            KEY advance (advance_id),
            KEY taken_run (taken_run_id)
        ) {$c};");
    }

    private function advance_currency(){ return (string)$this->option('ews_payroll_currency')?:'EGP'; }

    private function advance_money($amount){ return number_format_i18n((float)$amount,(float)$amount==floor((float)$amount)?0:2).' '.$this->advance_currency(); }

    /** The monthly salary (basic + allowances) in effect today, or null when none is on file. */
    private function advance_salary($employee_id){
        $this->ensure_payroll_schema();
        $rates=$this->payroll_rates_on(current_time('Y-m-d'));
        $r=$rates[(int)$employee_id]??null;
        if(!$r)return null;
        $sum=(float)$r['basic'];
        foreach($r['allowances'] as $a)$sum+=(float)($a['amount']??0);
        return round($sum,2);
    }

    /** An employee's advances still open: waiting, approved and not paid, or paid and not paid back. */
    private function advance_has_open($employee_id){
        foreach($this->advance_rows((int)$employee_id) as $a)if(in_array($a['state'],['waiting','approved','paying'],true))return true;
        return false;
    }

    /**
     * An employee's advances with where each one is, newest first.
     * @return list<array<string,mixed>> each: row fields + state (waiting|approved|paying|done|rejected|withdrawn), left, taken, count, due (instalments not taken)
     */
    private function advance_rows($employee_id,$limit=20){
        if(!$this->advances_enabled())return [];
        global $wpdb;$t=$this->advances_tables();
        $out=[];
        foreach((array)$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE employee_id=%d ORDER BY id DESC LIMIT %d",$t['advances'],(int)$employee_id,(int)$limit)) as $a){
            $ins=(array)$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE advance_id=%d ORDER BY month,seq",$t['instalments'],(int)$a->id));
            $taken=0;$left=0.0;$due=[];
            foreach($ins as $i){if((int)$i->taken_run_id>0){$taken++;}else{$left+=(float)$i->amount;$due[]=$i;}}
            $state=['Pending'=>'waiting','Approved'=>'approved','Rejected'=>'rejected','Cancelled'=>'withdrawn'][$a->status]??($a->status==='Paid'?($due?'paying':'done'):'withdrawn');
            $out[]=['id'=>(int)$a->id,'amount'=>(float)$a->amount,'instalments'=>(int)$a->instalments,'reason'=>(string)$a->reason,'status'=>(string)$a->status,'requested_at'=>(string)$a->requested_at,
                'paid_on'=>(string)$a->paid_on,'decided_at'=>(string)($a->decided_at??''),'state'=>$state,'left'=>round($left,2),'taken'=>$taken,'count'=>count($ins),'schedule'=>$ins,'due'=>$due];
        }
        return $out;
    }

    /** For My requests → New request: the limits for this person, or why they cannot ask. @return array<string,mixed>|null null = the type is off */
    private function advance_form($emp){
        if(!$this->advances_enabled() || !$emp)return null;
        $s=$this->advance_settings();
        $salary=$this->advance_salary((int)$emp->id);
        $limit=Advances::limit($salary,$s);
        $service=Advances::serviceMonths((string)($emp->hire_date??$emp->created_at??''),current_time('Y-m-d'));
        $why='';
        if($limit===null)$why='no_salary';
        elseif($s['one_open'] && $this->advance_has_open((int)$emp->id))$why='open';
        elseif($service<$s['min_service_months'])$why='service';
        return ['limit'=>$limit,'limit_text'=>$limit===null?'':(is_infinite($limit)?__('No limit','workforce-one'):$this->advance_money($limit)),'max'=>(int)$s['max_instalments'],
            'why'=>$why,'why_text'=>$why!==''?$this->advance_error_text($why):'','currency'=>$this->advance_currency(),'one_open'=>(bool)$s['one_open']];
    }

    private function advance_error_text($code){
        $s=$this->advance_settings();
        $m=['amount'=>__('Enter the amount.','workforce-one'),'instalments'=>sprintf(/* translators: %d: most instalments */__('Pay it back over 1 to %d months.','workforce-one'),$s['max_instalments']),
            'no_salary'=>__('Your salary is not on file yet, so the limit is not known. Ask HR.','workforce-one'),
            'limit'=>__('That is more than you can ask for.','workforce-one'),'open'=>__('You already have an advance open. One at a time.','workforce-one'),
            'service'=>sprintf(/* translators: %d: months */_n('You can ask after %d month with the company.','You can ask after %d months with the company.',$s['min_service_months'],'workforce-one'),$s['min_service_months']),
            'access'=>__('You cannot do that.','workforce-one'),'save'=>__('It could not be saved. Try again.','workforce-one'),'approval'=>__('It could not be decided. Try again.','workforce-one'),
            'note'=>__('Write why you reject it, then reject it again.','workforce-one'),'moved'=>__('This request moved to another approval level since you opened the page, so nothing was changed. Open it again to see where it is.','workforce-one'),'busy'=>__('Another request of yours is being saved. Try again in a moment.','workforce-one')];
        return $m[$code]??$m['save'];
    }

    /** Where the employee goes back to (My requests). */
    private function advance_back($args){
        return add_query_arg($args,$this->app_return_url('requests'));
    }

    /** The default path when the workflow was never saved: the direct manager, then Finance (owner decision). $on: a path that could not be read is not one that was never saved. */
    private function advance_workflow_ready($on=null){
        $reads=$this->services()->completeRead();
        $w=$reads->run(function(){return $this->approval_workflow('salary_advance');});
        if($w && (int)$w->active)return true;
        if($reads->failed() || !$this->services()->wholeSave()->same($on))return false;
        return $this->approval_configure_workflow('salary_advance','LEVEL_2',[1=>['resolver_type'=>'SUPERVISOR'],2=>['resolver_type'=>'FINANCE']],Workflows::IN_USE['salary_advance'][1])===true;
    }

    /** Reads that decide: one that the database refused looks like "none", so it ends in "could not be saved" instead of an answer (3.31.231). @return mixed what $read returned */
    private function advance_reads(callable $read,callable $stop){
        $reads=$this->services()->completeRead();
        $r=$reads->run($read);
        if($reads->failed())$stop('save');
        return $r;
    }

    /** admin-post ews_advance_request_create (My requests → New request → Salary advance). */
    public function advance_request_create(){
        if(!is_user_logged_in())wp_die(esc_html__('You must be logged in.','workforce-one'));
        check_admin_referer('ews_advance_request_create');
        $on=$this->services()->wholeSave()->connection();   // what is read from here on is saved on this connection, or not at all (3.31.231)
        $go=function($code)use($on){wp_safe_redirect($this->advance_back($code===''?['adv_sent'=>1]:['adv_error'=>$this->save_answer($on,$code)]));exit;};
        $emp=$this->advance_reads(function(){return $this->current_employee();},$go);
        if(!$this->advances_enabled() || !$emp)$go('access');
        $amount=round((float)str_replace(',','',sanitize_text_field(wp_unslash($_POST['amount']??'0'))),2);
        $n=absint($_POST['instalments']??0);
        $reason=trim(sanitize_textarea_field(wp_unslash($_POST['reason']??'')));
        [$s,$form]=$this->advance_reads(function()use($emp){return [$this->advance_settings(),$this->advance_form($emp)];},$go);
        $error=$form['why']!==''?$form['why']:Advances::check(['amount'=>$amount,'instalments'=>$n,'limit'=>$form['limit'],'open'=>false,'service_months'=>PHP_INT_MAX],$s);
        if($error)$go($error);
        // The locked part returns a code; redirecting inside it would skip the lock release.
        $go($this->ews_with_lock('advance_emp_'.(int)$emp->id,function()use($emp,$amount,$n,$reason,$s,$on){return $this->advance_request_locked($emp,$amount,$n,$reason,$s,$on);},'busy'));
    }

    /** The advance and its approval, both or neither (3.31.231). Under the employee's lock. @return string '' or an error code */
    private function advance_request_locked($emp,$amount,$n,$reason,array $s,$on){
        $reads=$this->services()->completeRead();
        $open=$s['one_open'] && $reads->run(function()use($emp){return $this->advance_has_open((int)$emp->id);});
        if($reads->failed())return 'save';
        if($open)return 'open';
        if(!$this->advance_workflow_ready($on))return 'approval';
        global $wpdb;$t=$this->advances_tables();$save=$this->services()->wholeSave();
        $id=0;$approved=false;
        $saved=$save->run(function()use($wpdb,$t,$save,$emp,$amount,$n,$reason,&$id,&$approved){
            if(!$wpdb->insert($t['advances'],['employee_id'=>(int)$emp->id,'amount'=>$amount,'instalments'=>$n,'reason'=>mb_substr($reason,0,255),'status'=>'Pending','requested_at'=>current_time('mysql')],['%d','%f','%d','%s','%s','%s']))return 'save';
            $id=(int)$wpdb->insert_id;$save->about('salary_advance',$id);
            if(is_wp_error($this->approval_start('salary_advance','salary_advance',$id,(int)$emp->id,['amount'=>$amount],false)))return 'save';
            $req=$this->approval_find_request('salary_advance','salary_advance',$id);
            if(!$req)return 'save';
            $approved=$req->status==='APPROVED';
            if($approved && $wpdb->update($t['advances'],['status'=>'Approved','decided_at'=>current_time('mysql')],['id'=>$id])===false)return 'save';
            return true;
        },function()use($wpdb,$t,$emp,&$id){
            return $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE id=%d AND employee_id=%d FOR UPDATE",$t['advances'],$id,(int)$emp->id));
        },$on);
        if($saved!==true)return (string)$saved;
        $this->audit('advance_request','salary_advance',$id,$emp->name.' asked for a salary advance over '.$n.' month(s)');
        if($approved)$this->advance_tell_finance($id,$emp);
        else $this->advance_notify_approver($id,$emp);
        return '';
    }

    private function advance_notify_approver($id,$emp){
        $ar=$this->approval_find_request('salary_advance','salary_advance',(int)$id);
        $step=$ar?$this->approval_current_step((int)$ar->id):null;
        if($step && (int)$step->approver_wp_user_id)$this->notify((int)$step->approver_wp_user_id,'system',__('A salary advance waits for you','workforce-one'),
            sprintf(/* translators: %s: employee name */__('%s asked for a salary advance.','workforce-one'),$emp->name),['entity'=>'approval','entity_id'=>(int)$ar->id,'push'=>true]);
    }

    /** Approved: Finance is told it waits to be paid. */
    private function advance_tell_finance($id,$emp){
        $uid=(int)$this->approval_settings()['finance_user'];
        if($uid && !$this->account_open($uid))$uid=0;   // archived (3.31.230): whoever may pay is told, as when none is chosen
        $msg=sprintf(/* translators: %s: employee name */__('The salary advance of %s was approved and waits to be paid (wp-admin → Advances).','workforce-one'),$emp->name);
        if($uid)$this->notify($uid,'system',__('An advance waits to be paid','workforce-one'),$msg,['entity'=>'approval']);
        else foreach(get_users(['capability'=>'ews_manage_payroll','fields'=>['ID']]) as $u)$this->notify((int)$u->ID,'system',__('An advance waits to be paid','workforce-one'),$msg,['entity'=>'approval']);
    }

    /** admin-post ews_advance_respond: a level's decision (My approvals). */
    public function advance_respond(){
        if(!is_user_logged_in())wp_die(esc_html__('You must be logged in.','workforce-one'));
        check_admin_referer('ews_advance_respond');
        $id=absint($_POST['advance_id']??0);$decision=sanitize_key($_POST['decision']??'');
        $save=$this->services()->wholeSave();$on=$save->connection();   // a read that failed is not "already decided", nor "no levels" (3.31.231)
        $back=$this->app_return_url($this->approvals_return_view('approvals'));
        $go=function($code)use($back,$on){
            $code=$this->save_answer($on,$code);
            wp_safe_redirect(add_query_arg($code==='done'?['adv_done'=>1]:['adv_error'=>$code],$back));exit;
        };
        if(!$this->advances_enabled() || !$id || !in_array($decision,['approve','reject'],true))$go('access');
        global $wpdb;$t=$this->advances_tables();
        $posted=$this->approval_posted_step();   // the level the page showed (3.31.122)
        [$a,$ar,$why]=$this->advance_reads(function()use($wpdb,$t,$id,$posted){
            $a=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d",$t['advances'],$id));
            if(!$a || $a->status!=='Pending')return [null,null,'done'];
            $ar=$this->approval_find_request('salary_advance','salary_advance',$id);
            if($ar && $this->approval_level_moved(\WorkforceOne\Requests\Hub::isOpenApproval((string)$ar->status)?(int)$ar->id:0,$posted))return [$a,$ar,'moved'];
            return [$a,$ar,!$ar || !$this->approval_can_act((int)$ar->id)?'access':''];
        },$go);
        if($why!=='')$go($why);
        $fresh=null;$final=false;
        $saved=$save->run(function()use($wpdb,$t,$save,$ar,$id,$decision,$posted,&$fresh,&$final){
            $save->about('salary_advance',$id);
            $acted=$this->approval_act((int)$ar->id,$decision,$this->approval_posted_note(),false,false,$posted);
            if(is_wp_error($acted))return $this->approval_error_code($acted);
            $fresh=$this->approval_find_request('salary_advance','salary_advance',$id);
            if(!$fresh)return 'save';
            $final=in_array($fresh->status,['APPROVED','REJECTED'],true);
            if($final && $wpdb->update($t['advances'],['status'=>$fresh->status==='APPROVED'?'Approved':'Rejected','decided_at'=>current_time('mysql')],['id'=>$id,'status'=>'Pending'])===false)return 'save';
            return true;
        },null,$on);
        if($saved!==true){wp_safe_redirect(add_query_arg('adv_error',$saved,$back));exit;}
        $emp=$this->people_employee((int)$a->employee_id);
        $this->audit('advance_'.$decision,'salary_advance',$id,'level decision');
        if($final && $emp){
            $uid=(int)$this->people_user_id((int)$emp->id);
            if($fresh->status==='APPROVED'){
                if($uid)$this->notify($uid,'system',__('Your salary advance was approved','workforce-one'),__('It waits to be paid. Instalments start the month after it is paid.','workforce-one'),['entity'=>'approval','push'=>true]);
                $this->advance_tell_finance($id,$emp);
            }elseif($uid)$this->notify($uid,'system',__('Your salary advance was rejected','workforce-one'),$fresh?(string)$this->approval_path('salary_advance','salary_advance',$id)['note']:'',['entity'=>'approval','push'=>true]);
        }elseif($emp)$this->advance_notify_approver($id,$emp);
        wp_safe_redirect(add_query_arg('adv_done',1,$back));exit;
    }

    /** The employee withdraws an advance still waiting (My requests). @return true|string */
    private function advance_withdraw($id,$employee_id){
        global $wpdb;$t=$this->advances_tables();$save=$this->services()->wholeSave();$on=$save->connection();
        $saved=$save->run(function()use($wpdb,$t,$save,$id,$employee_id){
            $save->about('salary_advance',(int)$id);
            $n=$wpdb->update($t['advances'],['status'=>'Cancelled','decided_at'=>current_time('mysql')],['id'=>(int)$id,'employee_id'=>(int)$employee_id,'status'=>'Pending']);
            if($n===false)return 'save';
            if($n!==1)return 'done';
            return $this->approval_close('salary_advance','salary_advance',(int)$id)?true:'save';
        },function()use($wpdb,$t,$id,$employee_id){
            return $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE id=%d AND employee_id=%d AND status='Cancelled' FOR UPDATE",$t['advances'],(int)$id,(int)$employee_id));
        },$on);
        if($saved!==true)return (string)$saved;
        $this->audit('advance_withdrawn','salary_advance',(int)$id,'Withdrawn by the employee');
        return true;
    }

    /** The card in My approvals. @return array<string,mixed>|null */
    private function advance_approval_card($id,$light=false){
        if(!$this->advances_enabled())return null;
        global $wpdb;$t=$this->advances_tables();
        $a=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d AND status='Pending'",$t['advances'],(int)$id));
        if(!$a)return null;
        if($light)return ['employee_id'=>(int)$a->employee_id,'tone'=>'advance','since'=>(string)$a->requested_at];   // no salary, no instalments, no name for the counts (3.31.148)
        $salary=$this->advance_salary((int)$a->employee_id);$limit=Advances::limit($salary,$this->advance_settings());
        $each=Advances::split((float)$a->amount,(int)$a->instalments)[0];
        $last=null;
        foreach($this->advance_rows((int)$a->employee_id,10) as $r){
            if((int)$r['id']!==(int)$a->id && in_array($r['state'],['done','paying'],true)){$last=$r;break;}
        }
        $emp=$this->people_employee((int)$a->employee_id);
        $facts=[[__('Salary','workforce-one'),$salary!==null?$this->advance_money($salary):'—'],
            [__('Of the limit','workforce-one'),$limit!==null&&!is_infinite($limit)&&$limit>0?round((float)$a->amount/$limit*100).'% · '.$this->advance_money($limit):'—'],
            [__('Open advances','workforce-one'),$last&&$last['state']==='paying'?sprintf(/* translators: %s: amount */__('%s left','workforce-one'),$this->advance_money($last['left'])):__('None','workforce-one')],
            [__('Last advance','workforce-one'),$last?$this->advance_money($last['amount']).($last['state']==='done'?' · '.__('paid back','workforce-one'):''):'—'],
            [__('With the company','workforce-one'),$emp?sprintf(/* translators: %d: months */_n('%d month','%d months',Advances::serviceMonths((string)($emp->hire_date??$emp->created_at??''),current_time('Y-m-d')),'workforce-one'),Advances::serviceMonths((string)($emp->hire_date??$emp->created_at??''),current_time('Y-m-d'))):'—']];
        if(trim((string)$a->reason)!=='')$facts[]=[__('Reason','workforce-one'),(string)$a->reason];
        return ['employee_id'=>(int)$a->employee_id,'tone'=>'advance','kind'=>__('Salary advance','workforce-one'),
            'what'=>sprintf(/* translators: 1: amount, 2: months, 3: each instalment */_n('%1$s over %2$d month (%3$s a month)','%1$s over %2$d months (%3$s a month)',(int)$a->instalments,'workforce-one'),$this->advance_money($a->amount),(int)$a->instalments,$this->advance_money($each)),
            'facts'=>$facts,'since'=>(string)$a->requested_at,'action'=>'ews_advance_respond','nonce'=>'ews_advance_respond','fields'=>['advance_id'=>(int)$a->id]]
            +($this->approvals_face?['face'=>['big'=>$this->advance_money($a->amount),'line'=>sprintf(/* translators: 1: months, 2: each instalment */_n('over %1$d month · %2$s a month','over %1$d months · %2$s a month',(int)$a->instalments,'workforce-one'),(int)$a->instalments,$this->advance_money($each)),'quote'=>trim((string)$a->reason)]]:[]);   // 3.31.203
    }

    /** For My requests. @return list<array<string,mixed>> */
    private function advance_my_requests($employee_id,$limit=20){
        $out=[];
        foreach($this->advance_rows((int)$employee_id,(int)$limit) as $r){
            $state=['waiting'=>'waiting','approved'=>'approved','paying'=>'approved','done'=>'approved','rejected'=>'rejected','withdrawn'=>'withdrawn'][$r['state']];
            $sub=$r['state']==='approved'?__('Approved · waits to be paid','workforce-one'):($r['state']==='paying'?sprintf(/* translators: 1: date, 2: amount left, 3: instalments taken, 4: instalments */__('Paid on %1$s · %2$s left · %3$d of %4$d instalments','workforce-one'),date_i18n('j M',strtotime($r['paid_on'])),$this->advance_money($r['left']),$r['taken'],$r['count'])
                :($r['state']==='done'?__('Paid back','workforce-one'):sprintf(/* translators: %d: months */_n('Over %d month','Over %d months',$r['instalments'],'workforce-one'),$r['instalments'])));
            $out[]=['key'=>'advance-'.$r['id'],'tone'=>'advance','title'=>__('Salary advance','workforce-one').' · '.$this->advance_money($r['amount']),'sub'=>$sub,'state'=>$state,'when'=>$r['requested_at'],
                'approval'=>['salary_advance','salary_advance',$r['id']],'withdraw'=>$r['state']==='waiting'?'advance':'','id'=>$r['id'],
                'schedule'=>in_array($r['state'],['paying','done'],true)?array_map(function($i){return ['month'=>(string)$i->month,'taken'=>(int)$i->taken_run_id>0];},$r['schedule']):[]]
                +($this->requests_waiting?['name'=>__('Salary advance','workforce-one'),'line'=>$this->advance_money($r['amount']).' · '.$sub,'since'=>$r['requested_at'],'done_at'=>(string)max($r['decided_at'],$r['paid_on'])]:[]);
        }
        return $out;
    }

    /* ------------------------------------------------------------------ Payroll */

    /** @var array<int,string> the month each instalment of advance_payroll_lines() is due in, for its button ("Move to the end") */
    private $advance_line_months=[];

    /**
     * The instalments that come off a month's pay, per employee, as Payroll deductions: every instalment
     * of this month or before that no closed month has taken yet (one that fell in a month already
     * closed, or whose employee had no payslip then, comes off the next month computed, never lost).
     * An employee who left with their last working day in this month: the rest too, in one line.
     * @param object[] $emps @return array<int,list<array<string,mixed>>>
     */
    private function advance_payroll_lines($month,array $emps){
        $this->advance_line_months=[];
        if(!$this->advances_enabled() || !$emps)return [];
        global $wpdb;$t=$this->advances_tables();
        $ids=array_map(function($e){return (int)$e->id;},$emps);$ph=implode(',',array_fill(0,count($ids),'%d'));
        $leaving=[];foreach($emps as $e)if(!(int)$e->active && !empty($e->last_working_day) && substr((string)$e->last_working_day,0,7)===$month)$leaving[(int)$e->id]=true;
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table names are the plugin's own, built from $wpdb->prefix; one placeholder per IN value; the values go to prepare()
        $rows=(array)$wpdb->get_results($wpdb->prepare("SELECT i.*,a.instalments total FROM {$t['instalments']} i JOIN {$t['advances']} a ON a.id=i.advance_id WHERE a.status='Paid' AND i.taken_run_id=0 AND i.employee_id IN ($ph) AND (i.month<=%s OR i.month>%s) ORDER BY i.month,i.seq",array_merge($ids,[$month,$month])));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $out=[];$rest=[];$rest_ids=[];
        foreach($rows as $r){
            $eid=(int)$r->employee_id;
            $this->advance_line_months[(int)$r->id]=(string)$r->month;
            if((string)$r->month<=$month){
                $late=(string)$r->month<$month;
                $out[$eid][]=['id'=>0,'kind'=>'deduction','amount'=>(float)$r->amount,'instalment_id'=>(int)$r->id,
                    'reason'=>$late
                        ?sprintf(/* translators: 1: instalment, 2: instalments, 3: the month it was due */__('Advance instalment (%1$d of %2$d), due %3$s','workforce-one'),(int)$r->seq,(int)$r->total,(string)$r->month)
                        :sprintf(/* translators: 1: instalment, 2: instalments */__('Advance instalment (%1$d of %2$d)','workforce-one'),(int)$r->seq,(int)$r->total)];
            }elseif(isset($leaving[$eid])){
                $rest[$eid]=($rest[$eid]??0)+(float)$r->amount;$rest_ids[$eid][]=(int)$r->id;
            }
        }
        foreach($rest as $eid=>$sum)$out[$eid][]=['id'=>0,'kind'=>'deduction','amount'=>round($sum,2),'instalment_ids'=>$rest_ids[$eid],'reason'=>__('Advance: the rest (last month)','workforce-one')];
        return $out;
    }

    /**
     * A closed month takes the instalments that are on its payslips (the ids the lines carry). Inside the
     * close transaction. @param array<int,array{employee:object,pay:array<string,mixed>}> $people
     * @return true|string|false true when every one was taken by this run, 'changed' when another month took one meanwhile, false on a database error
     */
    private function advance_mark_taken($run_id,array $people){
        global $wpdb;$t=$this->advances_tables();
        $take=[];
        foreach($people as $x)foreach((array)($x['pay']['manual']['items']??[]) as $line){
            if(!empty($line['instalment_id']))$take[]=(int)$line['instalment_id'];
            foreach((array)($line['instalment_ids']??[]) as $iid)$take[]=(int)$iid;
        }
        $take=array_values(array_unique(array_filter($take)));
        if(!$take)return true;
        $ph=implode(',',array_fill(0,count($take),'%d'));
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are the plugin's own, built from $wpdb->prefix; one placeholder per IN value; the values go to prepare()
        $n=$wpdb->query($wpdb->prepare("UPDATE {$t['instalments']} SET taken_run_id=%d WHERE taken_run_id=0 AND id IN ($ph)",array_merge([(int)$run_id],$take)));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if($n===false)return false;
        // Every instalment on the payslips must be taken by this run; fewer means another month took one meanwhile (3.31.116).
        return (int)$n===count($take)?true:'changed';
    }

    /** Reopening a month gives its instalments back. @return int|false rows changed (any number), false on a database error */
    private function advance_release_run($run_id){
        global $wpdb;$t=$this->advances_tables();
        return $wpdb->query($wpdb->prepare("UPDATE %i SET taken_run_id=0 WHERE taken_run_id=%d",$t['instalments'],(int)$run_id));
    }

    /** Approved and not paid yet (3.31.224): it can no longer be paid once they are archived. */
    private function advance_unpaid_for($employee_id){
        $sum=0.0;foreach($this->advance_rows((int)$employee_id) as $r)if($r['state']==='approved')$sum+=$r['amount'];
        return round($sum,2);
    }

    /** What an employee still owes, for the warning when they are made inactive. */
    private function advance_left_for($employee_id){
        $left=0.0;foreach($this->advance_rows((int)$employee_id) as $r)if($r['state']==='paying')$left+=$r['left'];
        return round($left,2);
    }

    /* ------------------------------------------------------------------ wp-admin → Advances */

    private function advances_can_pay(){
        return $this->can('ews_manage_payroll') || ((int)get_current_user_id()===(int)$this->approval_settings()['finance_user'] && !$this->account_ended());
    }

    public function admin_advances(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        if(!$this->advances_can_pay())wp_die('Access denied');
        global $wpdb;$t=$this->advances_tables();
        $rows=$this->advances_enabled()?(array)$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE status IN ('Approved','Paid','Pending') ORDER BY CASE status WHEN 'Approved' THEN 0 WHEN 'Paid' THEN 1 ELSE 2 END,id DESC LIMIT 300",$t['advances'])):[];
        $list=[];$by_emp=[];
        foreach($rows as $a){
            $eid=(int)$a->employee_id;
            if(!isset($by_emp[$eid]))$by_emp[$eid]=$this->advance_rows($eid,200);
            $st=null;foreach($by_emp[$eid] as $r)if($r['id']===(int)$a->id)$st=$r;
            if(!$st)continue;
            $st['name']=$this->people_name((int)$a->employee_id);
            $who=$this->people_employee((int)$a->employee_id);$st['gone']=!$who || !(int)$who->active;$st['method']=(string)$a->paid_method;$st['note']=(string)$a->paid_note;
            $list[]=$st;
        }
        $notice=$this->advance_admin_notice();
        $this->print_template('admin/advances',['on'=>$this->advances_enabled(),'rows'=>$list,'notice'=>$notice,'post_url'=>admin_url('admin-post.php'),'today'=>current_time('Y-m-d'),
            'money'=>function($v){return $this->advance_money($v);},'features_url'=>admin_url('admin.php?page=ews31-features#ews-advances'),'settings'=>$this->advance_settings()]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /** What the last button said, on Advances and on Payroll (its "Move to the end" comes back there). @return array{type:string,text:string}|null */
    private function advance_admin_notice(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only: which notice to show; nothing is saved
        $done=sanitize_key($_GET['adv_done']??'');$err=sanitize_key($_GET['adv_error']??'');
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if($done!=='')return ['type'=>'success','text'=>['paid'=>__('Recorded as paid. The instalments start next month.','workforce-one'),'moved'=>__('The instalment moved to after the last one.','workforce-one')][$done]??__('Saved.','workforce-one')];
        if($err!=='')return ['type'=>'error','text'=>['date'=>__('Pick the day it was paid.','workforce-one'),'closed'=>__('That instalment was already taken in a closed month.','workforce-one'),
            'self'=>__('You cannot pay or move your own advance. Someone else must.','workforce-one'),'inactive'=>__('This employee has left, so the advance cannot be paid.','workforce-one'),
            'moves'=>__('This advance was already moved the most times allowed.','workforce-one'),'busy'=>__('A payroll month is being closed or reopened. Try again in a moment.','workforce-one')][$err]??$this->advance_error_text($err)];
        return null;
    }

    /** admin-post ews_advance_paid: Finance records an approved advance as paid; its instalments are planned. */
    public function advance_paid(){
        $id=absint($_POST['advance_id']??0);
        check_admin_referer('ews_advance_paid_'.$id);
        $save=$this->services()->wholeSave();$conn=$save->connection();   // what is read from here on is saved on this connection, or not at all (3.31.231)
        $back=admin_url('admin.php?page=ews31-advances');
        $stop=function($code)use($back,$conn){wp_safe_redirect(add_query_arg('adv_error',$this->save_answer($conn,$code),$back));exit;};
        if(!$this->advances_can_pay() || !$this->advances_enabled())$stop('access');
        $on=sanitize_text_field(wp_unslash($_POST['paid_on']??''));
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$on);
        if(!$d || $d->format('Y-m-d')!==$on || $on>current_time('Y-m-d'))$stop('date');
        global $wpdb;$t=$this->advances_tables();
        [$a,$why]=$this->advance_reads(function()use($wpdb,$t,$id){
            $a=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d AND status='Approved'",$t['advances'],$id));
            if(!$a)return [null,'access'];
            // Not for oneself, and not for someone who has left: no payslip would take the instalments.
            $me=$this->current_employee();
            if($me && (int)$me->id===(int)$a->employee_id)return [$a,'self'];
            $borrower=$this->people_employee((int)$a->employee_id);
            return [$a,!$borrower || !(int)$borrower->active?'inactive':''];
        },$stop);
        if($why!=='')$stop($why);
        $method=isset($_POST['paid_method']) && 'transfer'===$_POST['paid_method']?'transfer':'cash';   // exactly as before: anything but "transfer" is cash
        $note=mb_substr(sanitize_text_field(wp_unslash($_POST['paid_note']??'')),0,190);
        $parts=Advances::split((float)$a->amount,(int)$a->instalments);$months=Advances::months($on,(int)$a->instalments);
        // Paid and every instalment, or neither: paid twice, both sets would come off the salary.
        $saved=$save->run(function()use($wpdb,$t,$save,$id,$a,$on,$method,$note,$parts,$months){
            $save->about('salary_advance',$id);
            if($wpdb->update($t['advances'],['status'=>'Paid','paid_on'=>$on,'paid_method'=>$method,'paid_note'=>$note,'paid_by'=>(int)get_current_user_id()],['id'=>$id,'status'=>'Approved'])!==1)return 'save';
            foreach($parts as $i=>$amount)if($wpdb->insert($t['instalments'],['advance_id'=>$id,'employee_id'=>(int)$a->employee_id,'month'=>$months[$i],'seq'=>$i+1,'amount'=>$amount])===false)return 'save';
            return true;
        },function()use($wpdb,$t,$id){
            return $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE id=%d AND status='Paid' AND paid_by=%d FOR UPDATE",$t['advances'],$id,(int)get_current_user_id()));
        },$conn);
        if($saved!==true){wp_safe_redirect(add_query_arg('adv_error',$saved,$back));exit;}
        $this->audit('advance_paid','salary_advance',$id,'Paid ('.$method.') on '.$on.'; instalments from '.$months[0]);
        $uid=(int)$this->people_user_id((int)$a->employee_id);
        if($uid)$this->notify($uid,'system',__('Your salary advance was paid','workforce-one'),
            sprintf(/* translators: 1: month, 2: instalments */_n('The instalment comes off your pay from %1$s, for %2$d month.','The instalments come off your pay from %1$s, for %2$d months.',(int)$a->instalments,'workforce-one'),date_i18n('F Y',strtotime($months[0].'-01')),(int)$a->instalments),['entity'=>'approval','push'=>true]);
        wp_safe_redirect(add_query_arg('adv_done','paid',$back));exit;
    }

    /** admin-post ews_advance_move: one month's instalment moves to after the last one (a month not closed). */
    public function advance_move(){
        $iid=absint($_POST['instalment_id']??0);
        check_admin_referer('ews_advance_move_'.$iid);
        $save=$this->services()->wholeSave();$on=$save->connection();
        $back=remove_query_arg(['adv_done','adv_error'],wp_get_referer()?:admin_url('admin.php?page=ews31-advances'));   // the answer to the last one is not the answer to this one
        $stop=function($code)use($back,$on){wp_safe_redirect(add_query_arg('adv_error',$this->save_answer($on,$code),$back));exit;};
        if(!$this->advances_enabled() || !$this->advances_can_pay())$stop('access');
        global $wpdb;$t=$this->advances_tables();
        // The month the button was pressed on (3.31.231): pressed twice, or on a page from before somebody moved it, it is not moved again. A page from before the update does not send it.
        $from=sanitize_text_field(wp_unslash($_POST['instalment_month']??''));
        [$i,$why,$max]=$this->advance_reads(function()use($wpdb,$t,$iid,$from){
            $i=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d",$t['instalments'],$iid));
            $max=(int)$this->advance_settings()['max_moves'];
            if(!$i)return [null,'access',$max];
            $me=$this->current_employee();
            if($me && (int)$me->id===(int)$i->employee_id)return [$i,'self',$max];
            if((int)$i->taken_run_id>0)return [$i,'closed',$max];
            if($from!=='' && $from!==(string)$i->month)return [$i,'moved',$max];
            return [$i,$max>0 && (int)$wpdb->get_var($wpdb->prepare("SELECT SUM(moved) FROM %i WHERE advance_id=%d",$t['instalments'],(int)$i->advance_id))>=$max?'moves':'',$max];
        },$stop);
        if($why!=='' && $why!=='moved')$stop($why);
        // Under the lock of closing a month (3.31.228): one that a payslip has just taken stays where it is. What was looked at above is looked at again here
        // (3.31.231): of two presses at the same moment, the second one counts the move of the first.
        // The limit is of moves in all: `moved` counts them for each instalment.
        [$to,$error]=$why==='moved'?['',$this->save_answer($on,'moved')]:$this->ews_with_lock('payroll',function()use($wpdb,$t,$i,$iid,$save,$on,$max){
            $reads=$this->services()->completeRead();
            $all=$reads->run(function()use($wpdb,$t,$i){return (array)$wpdb->get_results($wpdb->prepare("SELECT id,month,moved,taken_run_id FROM %i WHERE advance_id=%d",$t['instalments'],(int)$i->advance_id));});
            $now=null;$moves=0;
            foreach($all as $r){$moves+=(int)$r->moved;if((int)$r->id===$iid)$now=$r;}
            if($reads->failed() || !$now)return ['','save'];
            if((int)$now->taken_run_id>0)return ['','closed'];
            if((string)$now->month!==(string)$i->month)return ['','moved'];   // the same button pressed twice: the first press moved it
            if($max>0 && $moves>=$max)return ['','moves'];
            $to=Advances::after(array_map(function($r){return (string)$r->month;},$all));
            $n=$save->one(function()use($wpdb,$t,$to,$iid,$save,$i){
                $save->about('salary_advance',(int)$i->advance_id);
                return $wpdb->query($wpdb->prepare("UPDATE %i SET month=%s,moved=LEAST(moved+1,255) WHERE id=%d AND taken_run_id=0",$t['instalments'],$to,$iid));
            },function()use($wpdb,$t,$to,$iid){
                return $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE id=%d AND month=%s AND moved>0 FOR UPDATE",$t['instalments'],$iid,$to));
            },$on);
            return [$to,$n===$save::FAILED?'save':($n?'':'closed')];
        },['','busy'],20);
        if($error==='moved'){wp_safe_redirect(add_query_arg('adv_done','moved',$back));exit;}
        if($error!=='')$stop($error);
        $this->audit('advance_instalment_moved','salary_advance',(int)$i->advance_id,'instalment '.(int)$i->seq.': '.$i->month.' → '.$to);
        wp_safe_redirect(add_query_arg('adv_done','moved',$back));exit;
    }
}
