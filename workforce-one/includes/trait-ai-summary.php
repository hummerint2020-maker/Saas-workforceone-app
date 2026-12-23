<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Ai\Gemini;
use WorkforceOne\Ai\ReportAnswer;
use WorkforceOne\Ai\ReportFacts;
use WorkforceOne\Ai\WeeklySummary;
use WorkforceOne\Ai\Wording;
use WorkforceOne\Reports\EmployeeSummary;
use WorkforceOne\Reports\LeaveReport;
use WorkforceOne\Settings\AiSettings;

/**
 * AI on reports: last week in brief on the Dashboard (3.31.172, docs/tasks/ai-reports.md §6). An hourly tick, scheduled only while
 * the switch is on, writes the company's summary and one per department of 3 people or more, on the first working day at the
 * summary hour, about the week before. Totals only are sent (no names). The Dashboard shows the one the person may see (the
 * permission "See the AI weekly summary": an administrator the company's, a manager their department's) and never calls Google.
 * Behaviour: tests/e2e_ai_reports.py.
 */
trait EWS_Ai_Summary_Trait {

    /** The previous full week and the one before it (the comparison). @return array{0:array{0:string,1:string},1:array{0:string,1:string},2:string} last week, the week before, this week's first day */
    private function ais_weeks(){
        [$ws]=$this->report_work_week_range();
        return [$this->report_work_week_range(null,-1),$this->report_work_week_range(null,-2),$ws];
    }

    /** Active employees with attendance tracking (the Reports' default), all of them: the tick runs with no one signed in. @return array<int,object> */
    private function ais_employees(){
        return array_values(array_filter((array)$this->emps(),function($e){return !isset($e->attendance_enabled)||(int)$e->attendance_enabled===1;}));
    }

    /**
     * One scope's numbers: attendance and leave totals of last week and the week before, the changes, and for the company each
     * department's attendance rate. @param array<int,object> $emps @param array<int,array<int,object>> $byDept @return array<string,mixed>
     */
    private function ais_stats(array $emps,array $byDept,$company){
        [[$s,$e],[$ps,$pe]]=$this->ais_weeks();
        $keys=['attendance_rate','punctuality_rate','present','late','absent','late_minutes'];
        $pick=function(array $t,array $k){$o=[];foreach($k as $x)$o[$x]=$t[$x]??0;return $o;};
        $cur=$pick(EmployeeSummary::totals($this->report_days($emps,$s,$e)),$keys);
        $prev=$pick(EmployeeSummary::totals($this->report_days($emps,$ps,$pe)),$keys);
        [$lp]=$this->report_leave_data($s,$e,$emps);[$lpp]=$this->report_leave_data($ps,$pe,$emps);
        $lk=['on_leave','leave_days','pending_requests'];
        $lc=$pick(LeaveReport::totals($lp),$lk);$lpv=$pick(LeaveReport::totals($lpp),$lk);
        $out=['week'=>['start'=>$s,'end'=>$e],'previous_week'=>['start'=>$ps,'end'=>$pe],'people'=>count($emps),
            'attendance'=>['cur'=>$cur,'prev'=>$prev,'change'=>WeeklySummary::change($cur,$prev)],
            'leave'=>['cur'=>$lc,'prev'=>$lpv,'change'=>WeeklySummary::change($lc,$lpv)]];
        if($company){
            $names=$this->people_department_names();$d=[];
            foreach($byDept as $id=>$list){
                if(count($list)<AiSettings::MIN_GROUP||!isset($names[$id]))continue;
                // 3.31.201: no day to attend (all on leave, a new site) is no rate, not 0%: left out; nothing the week before: no change.
                $rated=function(array $t){return (int)$t['present']+(int)$t['late']+(int)$t['absent']>0;};
                $ta=EmployeeSummary::totals($this->report_days($list,$s,$e));$tb=EmployeeSummary::totals($this->report_days($list,$ps,$pe));
                if(!$rated($ta))continue;
                $a=$ta['attendance_rate'];
                $b=$rated($tb)?$tb['attendance_rate']:$a;
                $d[]=['name'=>$names[$id],'attendance_rate'=>$a,'before'=>$b,'diff'=>abs($a-$b),'direction'=>$a>$b?'up':($a<$b?'down':'same')];
            }
            $out['departments']=$d;
        }
        return $out;
    }

    /**
     * 3.31.191 (docs/tasks/ai-prompts.md item 9, owner): what stands out (biggest_change, notable), the week and lateness written for
     * the reader, and the Ramadan working days of the week. @param array<string,mixed> $stats @return array<string,mixed>
     */
    private function ais_extra(array $stats,$lang){
        $a=(array)$stats['attendance'];
        $out=WeeklySummary::headline((array)$a['change'])+['week_label'=>Wording::period((string)$stats['week']['start'],(string)$stats['week']['end'],$lang),
            'late_minutes_text'=>['cur'=>Wording::duration((int)($a['cur']['late_minutes']??0),$lang),'prev'=>Wording::duration((int)($a['prev']['late_minutes']??0),$lang)]];
        $out['facts']=ReportFacts::week($stats,$lang);   // 3.31.201: what stands out, written by the plugin
        $rs=$this->ramadan_state();
        $n=$rs['years']?ReportAnswer::ramadanDays($rs['years'],array_map('intval',(array)$this->working_days()),(string)$stats['week']['start'],(string)$stats['week']['end'],$rs['times']):0;
        if($n>0)$out['ramadan_days']=$n;
        return $out;
    }

    /** The hourly tick: writes what is due (company first, then the departments), at most 30 scopes and 3 tries each a week. */
    public function ais_tick($only=''){
        $only=is_string($only)&&preg_match('/^(company|d\d+)$/',$only)?$only:'';   // 'now' from the Dashboard's single event = a normal run
        if(!$this->ai_summary_on()||$this->ai_key()==='')return;
        [[$s],,$ws]=$this->ais_weeks();
        if($only===''&&!WeeklySummary::due(current_time('Y-m-d H:i'),$ws,$this->ai_settings()['summary_hour']))return;
        $this->ews_with_lock('ai_summary',function()use($s,$only){
            $emps=$this->ais_employees();
            if(!$emps)return;
            $byDept=[];foreach($emps as $e){$d=(int)($e->department_id??0);if($d)$byDept[$d][]=$e;}
            $sizes=array_map('count',$byDept);
            $all=WeeklySummary::keep(get_option('ews_ai_summaries',[]),$s);
            $todo=$only!==''?[$only]:WeeklySummary::todo($sizes,AiSettings::MIN_GROUP,(array)$all[$s]);
            if(function_exists('set_time_limit'))@set_time_limit(300);
            $stop=time()+240;
            $names=$this->people_department_names();
            $lang=strpos((string)get_locale(),'ar')===0?'ar':'en';
            foreach($todo as $scope){
                if(time()>$stop)break;
                $company=$scope==='company';
                $list=$company?$emps:($byDept[(int)substr($scope,1)]??[]);
                if(!$company&&count($list)<AiSettings::MIN_GROUP)continue;
                $stats=$this->ais_stats($list,$byDept,$company);
                $label=$company?'company':(string)($names[(int)substr($scope,1)]??'');
                $sent=['language'=>$lang,'scope'=>$label]+$stats+$this->ais_extra($stats,$lang);
                $r=$this->ai_gemini_ask(function($m)use($sent){return Gemini::body(WeeklySummary::INSTRUCTION,$sent,ReportAnswer::schema('summary'),(string)$m);},60,$stop+60);
                $read=$r['fail']?['text'=>'','status'=>'failed']:ReportAnswer::read(Gemini::json($r['body']),$sent,'summary',ReportAnswer::MAX_SUMMARY);
                $prev=(array)($all[$s][$scope]??[]);
                $all[$s][$scope]=['text'=>$read['text'],'status'=>$read['status'],'stats'=>$stats,'model'=>$r['model'],'at'=>current_time('mysql'),'tries'=>(int)($prev['tries']??0)+1,'regen'=>(string)($prev['regen']??'')];
                update_option('ews_ai_summaries',$all,false);
                $this->audit('ai_summary_written','reports',0,$label.' | '.$s.' | '.$r['model'].' | HTTP '.$r['status'].' | '.$read['status'].($r['fail']?' ('.$r['fail']['error'].')':''));
            }
        },null,0);
    }

    /** Which summary the person sees: 'company' for an administrator, their department's otherwise; '' none. */
    private function ais_scope_for_viewer(){
        if(!$this->ai_summary_on()||!$this->can('ews_ai_summary_view'))return '';
        if(current_user_can('manage_options'))return 'company';
        $d=(int)$this->current_department_id();
        return $d?'d'.$d:'';
    }

    /** The Dashboard card (never calls Google). '' while off or when the person may not see one. */
    private function ais_card(){
        $scope=$this->ais_scope_for_viewer();
        if($scope==='')return '';
        [[$s,$e],,$ws]=$this->ais_weeks();
        $all=get_option('ews_ai_summaries',[]);
        $entry=is_array($all)&&is_array($all[$s][$scope]??null)?$all[$s][$scope]:[];
        // A department too small for its own summary has none (owner: it counts in the company's).
        if($scope!=='company'&&!$entry&&count(array_filter($this->ais_employees(),function($x)use($scope){return 'd'.(int)($x->department_id??0)===$scope;}))<AiSettings::MIN_GROUP)return '';
        $due=WeeklySummary::due(current_time('Y-m-d H:i'),$ws,$this->ai_settings()['summary_hour']);
        // Late wp-cron: a summary that is due and missing is prepared in the background.
        // The hourly tick is put back if it was lost (the plugin deactivated and activated again, a moved site: review 3.31.172, 2).
        if(wp_next_scheduled('ews_ai_summary_tick')===false)wp_schedule_event(time()+300,'hourly','ews_ai_summary_tick');
        if(!$entry&&$due&&$this->ai_key()!==''&&!wp_next_scheduled('ews_ai_summary_tick',['now']))wp_schedule_single_event(time(),'ews_ai_summary_tick',['now']);
        if(!$entry&&!$due)return '';
        $names=$this->people_department_names();
        $root=plugin_dir_url(dirname(__DIR__).'/employee-schedule-manager.php');
        wp_enqueue_style('workforce-one-ai',$root.'assets/css/app-ai.css',['workforce-one'],defined('EWS_ASSET_VERSION')?EWS_ASSET_VERSION:'1');
        wp_style_add_data('workforce-one-ai','rtl','replace');
        return $this->render_template('app/ai-summary-card',[
            'entry'=>$entry,'start'=>$s,'end'=>$e,'company'=>$scope==='company','department'=>$scope==='company'?'':(string)($names[(int)substr($scope,1)]??''),
            'regen'=>current_user_can('manage_options')&&$entry&&($entry['regen']??'')!==current_time('Y-m-d'),'nonce'=>wp_create_nonce('ews_ai_summary_regen'),'scope'=>$scope,
            'post_url'=>admin_url('admin-post.php'),'numbers_url'=>add_query_arg(['ews_view'=>'reports','report_type'=>'summary','start'=>$s,'end'=>$e],$this->app_view_url('reports')),
        ]);
    }

    /** "Write again" (administrators, once a day per scope). */
    public function ais_regen_handler(){
        if(!current_user_can('manage_options')||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce']??'')),'ews_ai_summary_regen'))wp_die(esc_html__('Access denied','workforce-one'),'',['response'=>403]);
        if(!$this->ai_summary_on()||$this->ai_key()==='')wp_die(esc_html__('The weekly summary is off.','workforce-one'),'',['response'=>404]);
        $scope=sanitize_key(wp_unslash($_POST['scope']??''));
        if(!preg_match('/^(company|d\d+)$/',$scope))wp_die('',400);
        [[$s]]=$this->ais_weeks();
        $today=current_time('Y-m-d');
        // Marked under the summaries' lock, so a tick running now cannot write over it (review 3.31.172, 6).
        $go=$this->ews_with_lock('ai_summary',function()use($s,$scope,$today){
            $all=WeeklySummary::keep(get_option('ews_ai_summaries',[]),$s);
            $entry=(array)($all[$s][$scope]??[]);
            if(($entry['regen']??'')===$today)return false;
            $all[$s][$scope]=['tries'=>0,'regen'=>$today,'status'=>'pending']+$entry;   // the hourly tick writes it if this request cannot
            update_option('ews_ai_summaries',$all,false);
            return true;
        },null,5);
        if($go){$this->audit('ai_summary_rewritten','reports',0,$scope.' | '.$s);$this->ais_tick($scope);}
        wp_safe_redirect(wp_get_referer()?:$this->app_view_url('dashboard'));exit;
    }
}
