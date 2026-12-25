<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Ai\Gemini;
use WorkforceOne\Ai\AskButtons;
use WorkforceOne\Ai\PickRepair;
use WorkforceOne\Ai\ReportAnswer;
use WorkforceOne\Ai\ReportFacts;
use WorkforceOne\Ai\ReportQueries;
use WorkforceOne\Ai\Usage;
use WorkforceOne\Ai\Wording;
use WorkforceOne\Reports\Definitions;
use WorkforceOne\Reports\EmployeeSummary;
use WorkforceOne\Reports\LeaveReport;
use WorkforceOne\Reports\Trend;
use WorkforceOne\Settings\AiSettings;

/**
 * AI on reports: questions in the Report Center (3.31.172, docs/tasks/ai-reports.md §4–§8). A person with "Ask AI about reports"
 * asks in their own words; Gemini picks one of the plugin's queries (call 1), the plugin computes it from its own reports over the
 * person's Reports scope (a manager: their own department), Gemini explains the numbers (call 2), and the plugin's own table is
 * always shown with the words. The last 5 questions are kept per person (a transient), with "Clear the conversation".
 * Off by default: with it off nothing shows, nothing is sent, and the actions refuse.
 * Behaviour: tests/e2e_ai_reports.py.
 */
trait EWS_Ai_Reports_Trait {

    /** The box shows (and a question may be sent) only with the switch on, a key that opens and both permissions. */
    private function air_can(){
        return $this->ai_reports_on() && $this->can('ews_view_reports') && $this->can('ews_ai_reports_ask') && $this->ai_report_key($this->ai_report_provider())!=='';
    }

    private function air_chat_key(){ return 'ews_ai_chat_'.get_current_user_id().($this->ai_report_provider()==='groq'?'_groq':''); }

    /** @return list<array<string,mixed>> */
    private function air_chat(){
        $c=get_transient($this->air_chat_key());
        if(!is_array($c))return [];
        // An answer is shown again only while the person's scope and the sub-switches are those it was computed with.
        foreach($c as $i=>$entry){
            if(!isset($entry['scope'],$entry['plan'])||$entry['scope']!==$this->air_history_scope((array)$entry['plan']))unset($c[$i]);
        }
        return array_values($c);
    }

    /** @param array<string,mixed> $plan @return list<mixed> */
    private function air_history_scope(array $plan){
        $plan+=['family'=>''];
        $scope=current_user_can('manage_options')?'site':'department:'.(int)$this->current_department_id();
        $cfg=$this->ai_settings();
        if(in_array($plan['family'],['schedule','vs','changes'],true))return [$scope,$cfg['schedule'],$plan['family']==='changes'&&$this->week_lock_enabled()];
        if(in_array($plan['family'],['requests','overdue'],true))return [$scope,$cfg['requests'],$cfg['requests']?$this->air_request_kinds():[]];
        return [$scope];
    }

    /**
     * The person's Reports scope, as the Reports page shows it to them: active employees with attendance tracking, a manager's own
     * department only; the departments and teams in it, with the references Gemini is sent.
     * @return array{emps:array<int,object>,departments:array<int,string>,teams:list<string>,dref:array<string,int>,tref:array<string,string>,admin:bool}
     */
    private function air_scope(){
        [$emps,$team_options]=$this->report_employee_scope('all',0,'active');
        $admin=current_user_can('manage_options');
        $names=$this->people_department_names();
        $departments=[];
        foreach($emps as $e){$d=(int)($e->department_id??0);if($d&&isset($names[$d]))$departments[$d]=$names[$d];}
        if(!$admin){$own=(int)$this->current_department_id();$departments=$own&&isset($departments[$own])?[$own=>$departments[$own]]:[];}
        asort($departments);
        $dref=[];$n=0;foreach($departments as $id=>$name)$dref['d'.(++$n)]=(int)$id;
        $teams=array_values(array_map('strval',(array)$team_options));
        $tref=[];$n=0;foreach($teams as $t)$tref['t'.(++$n)]=$t;
        return ['emps'=>$emps,'departments'=>$departments,'teams'=>$teams,'dref'=>$dref,'tref'=>$tref,'admin'=>$admin];
    }

    /** What ReportQueries::validate() needs; with a sub-switch on (3.31.175) also what part 2 reads. @param array<string,mixed> $scope @return array<string,mixed> */
    private function air_ctx(array $scope){
        $ranges=[];
        foreach($this->report_quick_ranges() as $k=>$r){if($k!=='next_two_weeks')$ranges[$k]=[$r[1],$r[2]];}
        $ctx=['today'=>current_time('Y-m-d'),'ranges'=>$ranges,'departments'=>$scope['dref'],'teams'=>$scope['tref'],'admin'=>$scope['admin']];
        $cfg=$this->ai_settings();
        if($cfg['requests']||$cfg['schedule']){
            $ctx+=['requests'=>(bool)$cfg['requests'],'schedule'=>(bool)$cfg['schedule'],'lock'=>$this->week_lock_enabled(),
                'kinds'=>$cfg['requests']?$this->air_request_kinds():[],'working'=>array_map('intval',(array)$this->working_days()),
                'weeks'=>['last_week'=>$this->report_work_week_range(null,-1),'this_week'=>$this->report_work_week_range(),'next_week'=>$this->report_work_week_range(null,1)]];
        }
        return $ctx;
    }

    /** Call 1's data (field by field: docs/tasks/ai-reports.md §5). @param array<string,mixed> $scope @param array<string,mixed> $ctx @return array<string,mixed> */
    private function air_pick_data(array $scope,array $ctx,$text){
        $earlier=[];
        foreach($this->air_chat() as $c){
            // 3.31.191: a clarifying question, a suggestion or a name choice is remembered by what it said (never the names offered).
            $type=(string)($c['type']??'');
            if($type==='clarify'||$type==='suggest'){$earlier[]=['question'=>(string)$c['q'],'answer'=>($type==='clarify'?'Asked: ':'Suggested: ').(string)$c['text']];continue;}
            if($type==='choose'){$earlier[]=['question'=>(string)$c['q'],'answer'=>'Several employees matched; the user was asked to choose.'];continue;}
            $p=(array)($c['plan']??[]);
            $one=['question'=>(string)$c['q'],'answer'=>trim(mb_substr(implode(' ',($c['status']??'')==='ok'?array_merge([(string)($c['text']??'')],array_map('strval',(array)($c['points']??[]))):[]),0,ReportAnswer::MAX_ANSWER)),'query'=>(string)($p['query']??''),'metric'=>(string)($p['metric']??''),
                'period'=>['start'=>(string)($p['start']??''),'end'=>(string)($p['end']??'')],'department'=>(string)($c['result']['scope']['department']??''),'team'=>(string)($c['result']['scope']['team']??'')];
            foreach(['op','value','sort','group_by'] as $k)if(isset($p[$k])&&!in_array($p[$k],['','none'],true))$one[$k]=$p[$k];   // 3.31.211: a follow-up keeps the condition too
            if(!empty($c['result']['compare_period']))$one['compare_period']=$c['result']['compare_period'];
            if(!empty($p['kind']))$one['kind']=(string)$p['kind'];
            if(!empty($p['category']))$one['category']=(string)$p['category'];
            $earlier[]=$one;
        }
        $depts=[];foreach($scope['dref'] as $ref=>$id)$depts[]=['ref'=>$ref,'name'=>$scope['departments'][$id]];
        $teams=[];foreach($scope['tref'] as $ref=>$name)$teams[]=['ref'=>$ref,'name'=>$name];
        return ReportQueries::pickData($ctx,array_map('intval',(array)$this->working_days()),$depts,$teams,$earlier,(string)$text);
    }

    /**
     * Runs a checked plan over the scope: the plugin's own numbers (attendance: report_days(); leave: report_leave_data()).
     * @param array<string,mixed> $plan @param array<string,mixed> $scope
     * @return array<string,mixed>|string the result, or an error code (ai_person: no or several people with that name; ai_empty)
     */
    private function air_run(array $plan,array $scope){
        $emps=$scope['emps'];
        if($plan['department'])$emps=array_values(array_filter($emps,function($e)use($plan){return (int)($e->department_id??0)===(int)$plan['department'];}));
        if($plan['team']!=='')$emps=array_values(array_filter($emps,function($e)use($plan){return in_array($plan['team'],(array)($e->_report_teams??[]),true);}));
        $person=null;
        if(!empty($plan['employee_id'])){
            // 3.31.191: the person chosen from the buttons, by id, inside the person's scope as it is now.
            $hits=array_values(array_filter($emps,function($e)use($plan){return (int)$e->id===(int)$plan['employee_id'];}));
            if(count($hits)!==1)return 'ai_person';
            $emps=$hits;$person=$hits[0];
        }elseif($plan['employee_name']!==''){
            $want=ReportQueries::normaliseName($plan['employee_name']);
            $hits=array_values(array_filter($emps,function($e)use($want){return ReportQueries::normaliseName((string)$e->name)===$want;}));
            if(!$hits)$hits=array_values(array_filter($emps,function($e)use($want){return $want!==''&&mb_strpos(ReportQueries::normaliseName((string)$e->name),$want)!==false;}));
            // 3.31.191 (owner): 2 to 5 people in scope with that name: the person chooses; more: the full name.
            if(count($hits)>=2&&count($hits)<=ReportQueries::MAX_CHOICES)return ['_choose'=>array_map(function($e){return (int)$e->id;},$hits)];
            if(count($hits)>ReportQueries::MAX_CHOICES)return 'ai_person_many';
            if(count($hits)!==1)return 'ai_person';
            $emps=$hits;$person=$hits[0];
        }
        if(!$emps)return 'ai_empty';
        $people=count($emps);
        $names=$scope['departments']+$this->people_department_names();
        $dname=function($e)use($names){return (string)($names[(int)($e->department_id??0)]??'');};
        $byId=[];foreach($emps as $e)$byId[(int)$e->id]=$e;
        [$s,$e]=[$plan['start'],$plan['end']];
        $cmp=$plan['compare'];
        $out=['report'=>$plan['family']==='leave'?'Leave & Balances':'Attendance Summary','kind'=>'totals','period'=>['start'=>$s,'end'=>$e],
            'compare_period'=>$cmp?['start'=>$cmp[0],'end'=>$cmp[1]]:null,
            'scope'=>['department'=>$plan['department']?(string)($names[$plan['department']]??''):($scope['admin']?'all':(string)reset($scope['departments'])),'team'=>$plan['team'],'employee'=>$person?(string)$person->name:''],
            '_person'=>$person?(int)$person->id:0,'_people'=>$people,
            'filter'=>$plan['op']!==''?['metric'=>$plan['metric'],'op'=>$plan['op'],'value'=>$plan['value']]:null,
            'metric'=>$plan['metric'],'people'=>$people,'group_by'=>$plan['group_by'],'columns'=>[],'rows'=>[],'rows_total'=>0,'totals'=>null,'previous'=>null,'change'=>null];
        // 3.31.175: requests and the schedule (their sub-switch was checked by validate()).
        if(in_array($plan['family'],['requests','overdue'],true))return $this->air_run_requests($plan,$out,$byId,$dname);
        if(in_array($plan['family'],['schedule','vs','changes'],true))return $this->air_run_schedule($plan,$out,$byId,$dname);
        $pick=function(array $t,array $keys){$o=[];foreach($keys as $k)$o[$k]=$t[$k]??0;return $o;};
        $change=function($now,$before){
            if(!$before)return null;
            $o=[];foreach($now as $k=>$v){$b=$before[$k]??0;$d=$v-$b;$o[$k]=['from'=>$b,'to'=>$v,'diff'=>abs($d),'direction'=>$d>0?'up':($d<0?'down':'same')];}
            return $o;
        };
        if($plan['family']==='leave'){
            $keys=ReportQueries::LEAVE;
            [$people]=$this->report_leave_data($s,$e,$emps);
            $out['totals']=$pick(LeaveReport::totals($people),array_merge($keys,['on_leave']));
            if($cmp){[$pp]=$this->report_leave_data($cmp[0],$cmp[1],$emps);$out['previous']=$pick(LeaveReport::totals($pp),array_merge($keys,['on_leave']));$out['change']=$change($out['totals'],$out['previous']);}
            if($plan['query']==='leave_people'){
                $rows=[];
                foreach($people as $id=>$p){
                    if(!ReportQueries::passes($p[$plan['metric']]??0,$plan['op'],$plan['value']))continue;
                    $x=$byId[(int)$id]??null;
                    $rows[]=['name'=>(string)$p['employee'],'department'=>$x?$dname($x):'']+$pick($p,$keys);
                }
                $out['kind']='people';$out['columns']=$keys;
                $out=$this->air_rows($out,$rows,$plan);
            }elseif($plan['group_by']!=='none'){
                // 3.31.211: leave by department or team (it used to answer with one total).
                $groups=[];
                foreach($people as $id=>$p){
                    $x=$byId[(int)$id]??null;
                    foreach($plan['group_by']==='department'?[$x?$dname($x):'']:(array)($x->_report_teams??[]) as $g)if($g!=='')$groups[$g][$id]=$p;
                }
                $rows=[];foreach($groups as $g=>$ps)$rows[]=['name'=>(string)$g]+$pick(LeaveReport::totals($ps),$keys);
                $out['kind']='groups';$out['columns']=$keys;
                $out=$this->air_rows($out,$rows,$plan);
            }
            return $out;
        }
        $rows=$this->report_days($emps,$s,$e);
        if($plan['query']==='attendance_trend'){
            $out['compare_period']=null;   // no comparison is computed for a trend (review 3.31.172, 7)
            $out['kind']='trend';$out['columns']=ReportQueries::TREND;
            $list=[];foreach(Trend::daily($rows) as $date=>$t)$list[]=['date'=>(string)$date,'rate'=>$t['rate']===null?null:(int)$t['rate'],'present'=>$t['present'],'late'=>$t['late'],'absent'=>$t['absent']];
            return $this->air_list_result($out,$list,$plan);
        }
        $keys=array_values(array_filter(ReportQueries::ATTENDANCE,function($k)use($plan){return !in_array($k,ReportQueries::ON_ASK,true)||$k===$plan['metric'];}));
        $out['totals']=$pick(ReportQueries::onAsk(EmployeeSummary::totals($rows)),$keys);
        if($cmp){$out['previous']=$pick(ReportQueries::onAsk(EmployeeSummary::totals($this->report_days($emps,$cmp[0],$cmp[1]))),$keys);$out['change']=$change($out['totals'],$out['previous']);}
        if($plan['query']==='attendance_people'){
            $list=[];
            foreach(EmployeeSummary::byEmployee($rows) as $id=>$p){
                $p=ReportQueries::onAsk($p);
                if(!empty($plan['all_expected_on_time'])&&$p['present']!==$p['expected_days'])continue;
                if(!$this->air_rated((string)$plan['metric'],$p))continue;
                if(!ReportQueries::passes($p[$plan['metric']]??0,$plan['op'],$plan['value']))continue;
                $x=$byId[(int)$id]??null;
                $list[]=['name'=>(string)$p['employee'],'department'=>$x?$dname($x):'','_employee'=>(int)$id]+$pick($p,$keys);
            }
            $out['kind']='people';$out['columns']=$keys;
            if(!empty($plan['all_expected_on_time']))$out['all_expected_on_time']=true;
            return $this->air_rows($out,$list,$plan);
        }
        if($plan['group_by']!=='none'){
            $groups=[];
            foreach($rows as $r){
                $x=$byId[(int)$r['employee_id']]??null;
                $gs=$plan['group_by']==='department'?[$x?$dname($x):'']:(array)($x->_report_teams??[]);
                foreach($gs as $g){if($g==='')continue;$groups[$g][]=$r;}
            }
            $list=[];foreach($groups as $g=>$rs){$gt=ReportQueries::onAsk(EmployeeSummary::totals($rs));if($this->air_rated((string)$plan['metric'],$gt))$list[]=['name'=>(string)$g]+$pick($gt,$keys);}
            $out['kind']='groups';$out['columns']=$keys;
            return $this->air_rows($out,$list,$plan);
        }
        // Not for a button after an answer: it shows the figures alone, and the days before would be read for nothing (3.32.0).
        $context=empty($plan['no_words'])?$this->air_context($rows,$emps,$plan,$byId,$dname):[];
        if($context)$out['context']=$context;
        return $out;
    }

    /**
     * 3.31.201 (docs/tasks/ai-answers.md): what a question about attendance totals is set against, so the answer can say whether the
     * number is good: the rates of the earlier period (a week or a month only, when no comparison was asked for), the lowest and
     * highest department, and the day with the lowest rate. Rates of a group of 3 people or more only (owner's smallest group),
     * counted by those who had a day to attend: one person with two colleagues on leave is that person's rate, so it is not used. @param list<array<string,mixed>> $rows @param array<int,object> $emps @param array<string,mixed> $plan @param array<int,object> $byId @return array<string,mixed>
     */
    private function air_context(array $rows,array $emps,array $plan,array $byId,callable $dname){
        $rated=function(array $days){$o=[];foreach($days as $r)if(in_array((string)$r['bucket'],['Present','Late','Absent'],true))$o[(int)$r['employee_id']]=true;return count($o);};
        if(count($emps)<ReportFacts::MIN_GROUP||$rated($rows)<ReportFacts::MIN_GROUP)return [];
        $by=[];
        if(!$plan['department']&&$plan['team']===''){
            foreach($rows as $r){$x=$byId[(int)$r['employee_id']]??null;$g=$x?$dname($x):'';if($g!=='')$by[$g][]=$r;}
        }
        $departments=[];
        if(count($by)>1)foreach($by as $g=>$rs)$departments[(string)$g]=['people'=>$rated($rs),'rate'=>(int)EmployeeSummary::totals($rs)['attendance_rate']];
        $out=ReportFacts::scopeContext($departments,Trend::daily($rows));
        $before=$plan['compare']?null:ReportFacts::before((string)$plan['period'],(string)$plan['start'],(string)$plan['end']);
        if($before){
            $then=$this->report_days($emps,$before[0],$before[1]);
            $t=EmployeeSummary::totals($then);
            // Nothing recorded then (a new site): no comparison.
            if($t['present']+$t['late']>0&&$rated($then)>=ReportFacts::MIN_GROUP)$out['before']=['period'=>['start'=>$before[0],'end'=>$before[1]],'attendance_rate'=>$t['attendance_rate'],'punctuality_rate'=>$t['punctuality_rate']]+($plan['metric']==='commitment_rate'?['commitment_rate'=>ReportQueries::onAsk($t)['commitment_rate']]:[]);
        }
        return $out;
    }

    /** A rate exists only for someone (or a group) with a day to attend: on leave all period is not 0% (3.31.201). @param array<string,mixed> $t */
    private function air_rated($metric,array $t){
        if(in_array($metric,['attendance_rate','commitment_rate'],true))return (int)$t['present']+(int)$t['late']+(int)$t['absent']>0;
        if($metric==='punctuality_rate')return (int)$t['present']+(int)$t['late']>0;
        return true;
    }

    /** Sort matching rows before applying the user's requested list size. */
    private function air_rows(array $out,array $rows,array $plan){
        $m=$plan['metric'];
        if($out['kind']==='groups'&&$plan['op']!=='')$rows=array_values(array_filter($rows,function($r)use($m,$plan){return ReportQueries::passes($r[$m]??0,$plan['op'],$plan['value']);}));
        // One person is never a ranking of one: "is Ali not committed?" gets Ali's own figure (3.32.0).
        $ranking=ReportQueries::ranking($plan,(string)$out['kind'])&&!($out['kind']==='people'&&(string)($out['scope']['employee']??'')!=='');
        // A rate is ranked among those who have one: nobody expected at work is not "the lowest attendance".
        if(($ranking||$plan['op']!==''||$m==='commitment_rate')&&in_array($m,['attendance_rate','punctuality_rate','commitment_rate'],true)&&in_array($out['kind'],['people','groups'],true))$rows=array_values(array_filter($rows,function($r)use($m){return ($r['present']??0)+($r['late']??0)+($m!=='punctuality_rate'?($r['absent']??0):0)>0;}));
        // The same for "never absent" and "the least late": someone on leave for the whole period did not come at all.
        elseif(($ranking||$plan['op']!=='')&&$plan['family']==='attendance'&&in_array($out['kind'],['people','groups'],true))$rows=array_values(array_filter($rows,function($r)use($m){return ($r[$m]??0)!=0||($r['present']??0)+($r['late']??0)+($r['absent']??0)>0;}));
        // Commitment: with the same rate, more days decide it (every day on time for a month is more than one day), both ways.
        $commit=$m==='commitment_rate'?($plan['sort']==='asc'?function($r){return -(($r['late']??0)+($r['absent']??0));}:function($r){return $r['present']??0;}):function($r){return 0;};
        if($ranking&&$m==='commitment_rate'&&$plan['sort']==='asc')$rows=array_values(array_filter($rows,function($r)use($m){return $r[$m]<100;}));   // nobody is "not committed" at 100%
        $exact=function($r)use($m){$n=($r['present']??0)+($r['late']??0)+($r['absent']??0);return $m==='commitment_rate'&&$n>0?($r['present']??0)/$n:0;};   // before rounding
        usort($rows,function($a,$b)use($m,$plan,$commit,$exact){
            $c=($a[$m]??0)<=>($b[$m]??0);
            if(!$c)$c=$exact($a)<=>$exact($b);
            if(!$c)$c=$commit($a)<=>$commit($b);
            if(!$c)$c=strcasecmp((string)$a['name'],(string)$b['name']);
            if(!$c)$c=($a['_employee']??0)<=>($b['_employee']??0);
            return $plan['sort']==='asc'?$c:-$c;
        });
        $out['sort']=$plan['sort'];
        // How many share the first figure (3.31.201): "the best 5" of twelve with the same rate is not a first five.
        if($rows)$out['tied_first']=count(array_filter($rows,function($r)use($rows,$m){return ($r[$m]??0)==($rows[0][$m]??0);}));
        foreach($rows as &$row)unset($row['_employee']);
        unset($row);
        if(!$rows&&$ranking)$out['_ranking']=true;
        if($rows&&$ranking){
            // 3.31.211: who is first, with everyone who has the same figure; "the most" never shows one of several equal people.
            $out['_ranking']=true;$out['_order']=$plan['sort'];
            $first=$rows[0][$m]??0;
            $ties=0;foreach($rows as $row){if(($row[$m]??0)!=$first||($exact($row)===$exact($rows[0])&&$commit($row)!=$commit($rows[0])))break;   // shown as the same figure: equal
                $ties++;}
            $out['_ties']=$ties;
            if($out['kind']==='groups'&&($plan['display_limit']??0)===1)$plan['display_limit']=ReportQueries::MAX_ROWS;   // "which department": the first is the answer, the others are what it is compared with
            if(($first!=0||$plan['sort']==='asc')&&isset($plan['display_limit'])&&$plan['display_limit']<$ties)$plan['display_limit']=min($ties,ReportQueries::MAX_ROWS);
            // "The top 3" with two people equal in third place shows both (a few more at most).
            $n=(int)($plan['display_limit']??0);
            if($n>$ties&&$n<count($rows)&&($rows[$n-1][$m]??0)!=0){
                $more=0;while(isset($rows[$n+$more])&&($rows[$n+$more][$m]??0)==$rows[$n-1][$m])$more++;
                if($more<=3)$plan['display_limit']=$n+$more;
            }
        }
        // 3.31.213: "the most" may be one row; who comes after them is kept for the card's bars (never sent to the provider).
        if($rows&&$ranking&&$out['kind']==='people'){
            $n=min((int)($plan['display_limit']??$plan['limit']),ReportQueries::MAX_SHOWN);$after=[];
            foreach(array_slice($rows,$n,4) as $row)if($plan['sort']==='asc'||($row[$m]??0)!=0)$after[]=['name'=>(string)$row['name'],'value'=>$row[$m]??0];
            if($after)$out['_after']=$after;
        }
        return $this->air_list_result($out,$rows,$plan);
    }

    private function air_list_result(array $out,array $rows,array $plan){
        // The whole list is shown (owner), at most MAX_SHOWN rows; rows_total keeps the full count.
        $out['rows_total']=count($rows);
        // A trend is shown whole (at most 93 days): "the 3 worst days" are not its first three (3.31.201).
        $limit=($out['kind']??'')==='trend'?ReportQueries::MAX_SHOWN:min((int)($plan['display_limit']??$plan['limit']),ReportQueries::MAX_SHOWN);
        $out['rows']=$limit>=count($rows)?$rows:array_slice($rows,0,$limit);
        return $out;
    }

    /** Call 2's data: the result as it is shown, the question, its language and what the metrics mean. @param array<string,mixed> $res @return array<string,mixed> */
    private function air_explain_data(array $res,$text,$lang='',$earlier=''){
        $lang=$lang!==''?(string)$lang:ReportQueries::language((string)$text);
        $def=Definitions::all();
        $map=['attendance_rate'=>'Attendance rate','punctuality_rate'=>'Punctuality','present'=>'Present','late'=>'Late','absent'=>'Absent','late_minutes'=>'Late (min)',
            'early_minutes'=>'Early Leave (min)','missing_sign_out'=>'Missing Sign-out','leave_days'=>'Leave','approved_requests'=>'Leave requests','pending_requests'=>'Leave requests','rate'=>'Attendance rate'];
        $defs=[];foreach(array_unique(array_merge([$res['metric']],(array)$res['columns'])) as $k){$label=$map[$k]??'';if($label!==''&&isset($def[$label]))$defs[$k]=$def[$label];}
        if($res['metric']==='attended')$defs['attended']='Days they came, on time or late.';
        if($res['metric']==='commitment_rate')$defs['commitment_rate']='Days on time out of the days they had to come (present, late and absent). Leave is not counted.';
        $data=$res;unset($data['kind'],$data['_person'],$data['_ranking'],$data['_ties'],$data['_order'],$data['_people'],$data['_after'],$data['group_by'],$data['sort'],$data['all_expected_on_time']);
        $data['displayed_rows']=count($res['rows']);
        if(!empty($res['_ranking']))unset($data['rows_total'],$data['displayed_rows']);   // who is first is the answer, not how many rows there are
        // The explanation gets 20 rows: the first of a list, the latest days of a trend (review 3.31.176, 5).
        $data['rows']=($res['kind']??'')==='trend'?array_slice($res['rows'],-ReportQueries::MAX_ROWS):array_slice($res['rows'],0,ReportQueries::MAX_ROWS);
        return ['question'=>(string)$text]+($earlier!==''?['earlier_question'=>(string)$earlier]:[])
            +['language'=>$lang,'facts'=>ReportFacts::build($res,$lang),'labels'=>ReportFacts::labels(array_values(array_unique(array_merge([(string)$res['metric']],array_map('strval',array_keys((array)$res['totals'])),array_map('strval',(array)$res['columns'])))),$lang),'definitions'=>$defs]
            +$this->air_labels($data,(string)($res['kind']??''),$lang,!empty($res['_ranking'])?(int)($res['_ties']??1):0,($res['_order']??'desc')==='desc');
    }

    /**
     * 3.31.191 (docs/tasks/ai-prompts.md items 1–2): the main number first ("headline"), and every date and duration written for the
     * reader in the answer's language (the AI copies them and never writes one). @param array<string,mixed> $d @return array<string,mixed>
     */
    private function air_labels(array $d,$kind,$lang,$ties=0,$most=true){
        $min=['late_minutes','early_minutes','worked_minutes'];
        $mins=function($a)use($min,$lang){
            if(!is_array($a))return $a;
            foreach($min as $k)if(isset($a[$k])&&is_numeric($a[$k]))$a[$k.'_text']=Wording::duration((int)$a[$k],$lang);
            return $a;
        };
        if(!empty($d['period']['start']))$d['period_label']=Wording::period((string)$d['period']['start'],(string)$d['period']['end'],$lang);
        if(!empty($d['context']['before']['period']['start']))$d['context']['before']['period_label']=Wording::period((string)$d['context']['before']['period']['start'],(string)$d['context']['before']['period']['end'],$lang);
        if(!empty($d['context']['lowest_day']['date']))$d['context']['lowest_day']['date_label']=Wording::day((string)$d['context']['lowest_day']['date'],$lang);
        if(!empty($d['compare_period']['start']))$d['compare_period_label']=Wording::period((string)$d['compare_period']['start'],(string)$d['compare_period']['end'],$lang);
        $d['totals']=$mins($d['totals']??null);
        $d['previous']=$mins($d['previous']??null);
        if(is_array($d['change']??null))foreach($min as $k)if(isset($d['change'][$k]['diff']))$d['change'][$k]['diff_text']=Wording::duration((int)$d['change'][$k]['diff'],$lang);
        foreach((array)$d['rows'] as $i=>$r){
            if(!is_array($r))continue;
            $r=$mins($r);
            if(!empty($r['date'])&&is_string($r['date']))$r['date_label']=Wording::day($r['date'],$lang);
            if(!empty($r['since'])&&is_string($r['since']))$r['since_label']=Wording::day(substr($r['since'],0,10),$lang);
            if(!empty($r['at'])&&is_string($r['at']))$r['at_label']=Wording::dateTime($r['at'],$lang);
            if(isset($r['hours'])&&is_numeric($r['hours']))$r['hours_text']=Wording::workingHours((int)$r['hours'],$lang);
            $d['rows'][$i]=$r;
        }
        // The main number (review 3.31.191, 3): the people matching a condition, or a list's size; for a ranking or a group table its
        // first row, with whoever has the same figure (3.31.211).
        $m=(string)$d['metric'];
        if($ties&&$most&&isset($d['rows'][0])&&($d['rows'][0][$m]??0)==0)$d['headline']=['what'=>'nobody: every figure is 0','metric'=>$m,'value'=>0];
        elseif($ties&&!$d['rows'])$d['headline']=['what'=>'nobody','metric'=>$m,'value'=>0];
        elseif($ties&&isset($d['rows'][0]['name'])){
            $top=$d['rows'][0];
            $same=array_slice((array)$d['rows'],0,$ties);
            $d['headline']=['what'=>'first in the ranking','metric'=>$m,'names'=>array_slice(array_column($same,'name'),0,5),'value'=>$top[$m]??0]+(isset($top[$m.'_text'])?['text'=>$top[$m.'_text']]:[])+($m==='commitment_rate'?['days_on_time'=>$top['present']??0,'days_late'=>$top['late']??0,'days_absent'=>$top['absent']??0]:[])+($ties>min(5,count($same))?['equal'=>$ties]:[]);
            $next=[];foreach(array_slice((array)$d['rows'],$ties,4) as $r)if(!$most||($r[$m]??0)!=0)$next[]=['name'=>(string)$r['name'],'value'=>$r[$m]??0]+(isset($r[$m.'_text'])?['text'=>$r[$m.'_text']]:[]);
            if($next)$d['headline']['next']=$next;
        }elseif((in_array($kind,['people','groups'],true)&&!empty($d['filter']))||$kind==='list')$d['headline']=['what'=>'matching','value'=>(int)($d['rows_total']??0)];
        elseif($kind==='totals'&&is_array($d['totals']??null)&&isset($d['totals'][$d['metric']])){
            $m=(string)$d['metric'];
            $d['headline']=['metric'=>$m,'value'=>$d['totals'][$m]]+(isset($d['totals'][$m.'_text'])?['text'=>$d['totals'][$m.'_text']]:[]);
        }
        return $d;
    }

    /**
     * 3.31.191 (item 4): the Ramadan working days in the answer's period (attendance, the trend and the plan against attendance only):
     * for one person their own days (exceptions, shifts without Ramadan times), else the company's. Read from loaded options: no query
     * unless a year was ever stored. @param array<string,mixed> $res @param array<string,mixed> $plan @return array{days:int,working_days:int}|null
     */
    private function air_ramadan(array $res,array $plan){
        if(!in_array((string)($plan['family']??''),['attendance','trend','vs'],true))return null;
        $rs=$this->ramadan_state();
        $years=$rs['years'];
        if(!$years||!$rs['times'])return null;   // no Ramadan times entered: nothing is counted differently (review 3.31.191, 2)
        $s=(string)($res['period']['start']??'');$e=(string)($res['period']['end']??'');
        if($s===''||$e<$s)return null;
        $working=array_map('intval',(array)$this->working_days());
        $all=0;$t=strtotime($s.' 12:00:00 UTC');$end=strtotime($e.' 12:00:00 UTC');
        for($i=0;$t!==false&&$t<=$end&&$i<400;$i++,$t+=86400)if(in_array((int)gmdate('w',$t),$working,true))$all++;
        $eid=(int)($res['_person']??0);
        if($eid){
            $n=0;$t=strtotime($s.' 12:00:00 UTC');
            for($i=0;$t!==false&&$t<=$end&&$i<400;$i++,$t+=86400){
                $d=gmdate('Y-m-d',$t);
                if(!in_array((int)gmdate('w',$t),$working,true)||!\WorkforceOne\Schedule\RamadanRules::isRamadanDay($years,$d))continue;   // review 3.31.191, 10
                if(!empty($this->working_hours($eid,$d)['ramadan']))$n++;
            }
        }else $n=ReportAnswer::ramadanDays($years,$working,$s,$e,$rs['times']);
        return $n>0?['days'=>$n,'working_days'=>$all]:null;
    }

    /** One question from the Report Center (always the person's own scope); 3.31.191: or the person chosen from the name buttons. */
    public function air_ask_handler(){
        $json=!empty($_POST['ajax']);
        $back=function($code,$status=200)use($json){$this->air_done($code,$json,$status);};
        if(!is_user_logged_in()||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce']??'')),'ews_ai_ask'))$back('ai_nonce',403);
        if(!$this->air_can())$back('ai_off',404);
        $uid=get_current_user_id();
        // A name choice (owner: not a new question): only call 2 runs, for the person behind that button in the server's own copy.
        if(isset($_POST['choice'])){
            $raw=sanitize_text_field(wp_unslash($_POST['choice']));
            if(!ctype_digit($raw)||strlen($raw)>2)$this->air_done('ai_choice',$json,409);   // review 3.31.191, 8: never "the first one" for a malformed value
            $choice=(int)$raw;
            $code=$this->ews_with_lock('ai_ask_'.$uid,function()use($choice){return $this->air_choose($choice);},'ai_busy',0);
            $this->air_done($code,$json,in_array($code,['ai_ok','ai_table'],true)?200:409);
        }
        // 3.31.213: a button after the last answer (owner: free and at once): the plan changed by a fixed rule, no provider, no daily question.
        if(isset($_POST['follow'])){
            [$key,$ref]=array_pad(explode('|',sanitize_text_field(wp_unslash($_POST['follow'])),2),2,'');
            $code=$this->ews_with_lock('ai_ask_'.$uid,function()use($key,$ref){return $this->air_follow($key,$ref);},'ai_busy',0);
            $this->air_done($code,$json,$code==='ai_ok'?200:409);
        }
        $text=trim(sanitize_textarea_field(wp_unslash($_POST['text']??'')));
        if($text===''||mb_strlen($text)>300)$back('ai_text',400);
        $code=$this->ews_with_lock('ai_ask_'.$uid,function()use($uid,$text){
            $cfg=$this->ai_settings();$today=current_time('Y-m-d');
            // Counted before Google is asked: the person's and the site's limit for today.
            $limit=$this->ews_with_lock('ai_usage',function()use($uid,$cfg,$today){
                [$ok,$mine]=Usage::take(get_user_option('ews_ai_uses',$uid),$today,$cfg['per_user_day']);
                if(!$ok)return 'ai_limit_user';
                [$ok,$site]=Usage::take(get_option('ews_ai_usage',[]),$today,$cfg['site_day']);
                if(!$ok)return 'ai_limit_site';
                update_user_option($uid,'ews_ai_uses',$mine);update_option('ews_ai_usage',$site,false);
                return '';
            },'ai_busy',5);
            if($limit!==''){$this->audit('ai_report_ask','reports',0,$limit.' | '.$text);return $limit;}
            $scope=$this->air_scope();
            if(!$scope['emps']){$this->audit('ai_report_ask','reports',0,'ai_empty | '.$text);return 'ai_empty';}
            $ctx=$this->air_ctx($scope);
            if(function_exists('set_time_limit'))@set_time_limit(240);
            $deadline=$this->ai_ask_until();
            $data=$this->air_pick_data($scope,$ctx,$text);
            $provider=$this->ai_report_provider();
            [$r1,$pick,$plan,$again]=$this->air_pick($provider,$scope,$ctx,$data,$text,$deadline);
            $base=$r1['model'].' | HTTP '.$r1['status'].(count($r1['tries'])>1?' | tried '.implode(', ',$r1['tries']):'').($again?' | asked again: '.$again:'');
            if($r1['fail']){$why=Gemini::errorText($r1['body'])?:$r1['err'];$this->audit('ai_report_ask','reports',0,$base.' | '.$r1['fail']['error'].($why!==''?' ('.$why.')':'').' | '.$this->air_took().' | '.$text);return $r1['fail']['error']==='busy'?'ai_busy503':'ai_'.$r1['fail']['error'];}
            $lang=ReportQueries::answerLanguage($pick,$text);   // 3.31.191: Franco-Arabic is answered in Arabic
            if(!$plan['ok']){
                $said=ReportQueries::safePick($pick,$ctx);
                $code=['unclear'=>'ai_unclear','out_of_scope'=>'ai_scope','future'=>'ai_future','no_working_day'=>'ai_no_working_day','no_lock'=>'ai_no_lock','too_long'=>'ai_too_long'][$plan['reason']]??'ai_not_report';
                // 3.31.191: one clarifying question, or a close question the reports can answer (checked: docs/tasks/ai-prompts.md §2).
                $chat=$this->air_chat();
                $last=$chat?end($chat):null;
                $fu=ReportQueries::followUp($pick,$plan,$lang,$text,is_array($last)&&($last['type']??'')==='clarify',ReportAnswer::allowed($data),
                    is_array($pick)&&(($pick['clarify']??'')!==''||($pick['suggestion']??'')!=='')?$this->air_new_names($text,$data):[]);
                if($fu['type']!==''){
                    $chat[]=['type'=>$fu['type'],'q'=>$text,'text'=>$fu['text'],'msg'=>$code,'lang'=>$lang,'plan'=>[],'scope'=>$this->air_history_scope([]),'at'=>current_time('mysql')];
                    set_transient($this->air_chat_key(),array_slice($chat,-AiSettings::MEMORY),2*HOUR_IN_SECONDS);
                    $this->audit('ai_report_ask','reports',0,$base.' | '.$plan['reason'].' | '.($fu['type']==='clarify'?'clarify':'suggested').' | '.$this->air_took().' | '.$text);   // never the model's text
                    return $fu['type']==='clarify'?'ai_clarify':'ai_suggest';
                }
                $this->audit('ai_report_ask','reports',0,$base.' | '.$plan['reason'].' | '.($said!==''?$said.' | ':'').$this->air_took().' | '.$text);
                return $code;
            }
            $res=$this->air_run($plan,$scope);
            $params=wp_json_encode(array_intersect_key($plan,array_flip(['query','start','end','compare','department','team','metric','op','value','group_by','sort','limit','kind','category','notes'])));
            if(is_array($res)&&isset($res['_choose'])){
                // Several people in scope with that name: the person chooses (the names stay here: never sent to the provider).
                $names=$scope['departments']+$this->people_department_names();
                $offer=[];
                foreach($scope['emps'] as $e)if(in_array((int)$e->id,$res['_choose'],true))$offer[(int)$e->id]=[(string)$e->name,(string)($names[(int)($e->department_id??0)]??'')];
                $ids=array_keys($offer);
                $chat=$this->air_chat();
                $who=(string)$plan['employee_name'];
                if($who!==''&&mb_strpos(ReportQueries::normaliseName($text),ReportQueries::normaliseName($who))===false)$who='';   // the model's words are shown only when the person wrote them (review 3.31.191, 9)
                $chat[]=['type'=>'choose','q'=>$text,'who'=>$who,'ids'=>$ids,'names'=>array_values($offer),'lang'=>$lang,'plan'=>$plan,'scope'=>$this->air_history_scope($plan),'at'=>current_time('mysql')];
                set_transient($this->air_chat_key(),array_slice($chat,-AiSettings::MEMORY),2*HOUR_IN_SECONDS);
                $this->audit('ai_report_ask','reports',0,$base.' | clarify_person ('.count($ids).') | '.$params.' | '.$this->air_took().' | '.$text);
                return 'ai_choose';
            }
            if(is_string($res)){$this->audit('ai_report_ask','reports',0,$base.' | '.$res.' | '.$params.' | '.$this->air_took().' | '.$text);return $res;}
            return $this->air_answer($plan,$res,$text,$lang,$deadline,$base.' | '.$params);
        },'ai_busy',0);
        $this->air_done($code,$json,in_array($code,['ai_ok','ai_table','ai_clarify','ai_suggest','ai_choose'],true)?200:409);
    }

    /**
     * Call 1 (3.31.211, docs/tasks/ai-understanding.md §4 A, D): what the AI picked, small slips put right, checked. When it could not
     * be read or used and there is time, it is asked once more and told why; the same question, so nothing more is counted.
     * @param array<string,mixed> $scope @param array<string,mixed> $ctx @param array<string,mixed> $data
     * @return array{0:array<string,mixed>,1:array<string,mixed>|null,2:array<string,mixed>,3:string} the reply, the pick, the plan, why it was asked again
     */
    private function air_pick($provider,array $scope,array $ctx,array $data,$text,$deadline){
        $names=[];foreach($scope['dref'] as $ref=>$id)$names[$ref]=(string)$scope['departments'][$id];
        $chat=$this->air_chat();$last=$chat?end($chat):null;
        $rules=$ctx+['asked'=>is_array($last)&&($last['type']??'')==='clarify'];
        $read=function($json)use($rules,$text,$names,$scope){
            if(!is_array($json))return [null,['ok'=>false,'reason'=>'unclear'],'unreadable'];
            $f=PickRepair::fix($json,$rules,(string)$text,$names,$scope['tref']);
            $plan=$f['problem']===''?ReportQueries::validate($f['pick'],$rules,(string)$text):['ok'=>false,'reason'=>'unclear'];
            if($plan['ok']&&$f['notes'])$plan['notes']=$f['notes'];
            $problem=$f['problem'];
            if($problem===''&&!$plan['ok']&&$plan['reason']==='unclear'&&($f['pick']['query']??'none')!=='none')$problem='field';
            return [$f['pick'],$plan,$problem];
        };
        $ask=function(array $d,$until,$once=false)use($provider,$ctx){return $this->ai_ask_report($provider,ReportQueries::instruction($ctx),$d,ReportQueries::schema($ctx),$until,4096,$once,true);};
        $r=$ask($data,$deadline);
        if($r['fail']&&$r['fail']['error']!=='unreadable')return [$r,null,['ok'=>false,'reason'=>'unclear'],''];
        [$pick,$plan,$problem]=$read($r['json']);
        if($r['json']===null&&!$r['fail'])$r['fail']=['error'=>'unreadable'];   // the answer was cut, not the question unclear
        if($problem===''||$deadline-microtime(true)<15+AiSettings::ASK_WAIT)return [$r,$pick,$plan,''];
        $why=['unreadable'=>'It was not complete JSON.','metric'=>'metric is missing, or does not belong to the query.','day'=>'date must be YYYY-MM-DD, or weekday one day of the week; several days of one name cannot be asked together (then query none, reason out_of_scope).',
            'condition'=>'op and value do not fit the query: a condition on people needs a *_people query, on departments group_by, and op needs its value.',
            'field'=>'A field has a value that is not allowed, or start and end are missing, reversed or more than 13 months ago.'][$problem];
        $r2=$ask($data+['try_again'=>['your_pick'=>is_array($r['json'])?$r['json']:null,'problem'=>$why]],min($deadline,microtime(true)+20),true);   // one request, 20 s: the words still have about as much
        [$pick2,$plan2,$problem2]=$r2['fail']?[null,[],'failed']:$read($r2['json']);
        if($problem2!=='')return [$r,$pick,$plan,$problem.', no better'];
        $r2['tries']=array_merge((array)$r['tries'],(array)$r2['tries']);
        return [$r2,$pick2,$plan2,$problem];
    }

    /**
     * Call 2 and the conversation (shared by a question and a name choice). @param array<string,mixed> $plan @param array<string,mixed> $res
     * @param int|null $replace the chat entry this answer replaces (a name choice)
     */
    private function air_answer(array $plan,array $res,$text,$lang,$deadline,$audit,$replace=null){
        $provider=$this->ai_report_provider();
        // 3.31.191 (item 4): the Ramadan working days in the period, for the words and the note under the table.
        $rm=$this->air_ramadan($res,$plan);
        if($rm)$res['ramadan']=$rm;
        // Call 2: the words. If Google cannot answer now, the plugin's table is still shown.
        // A follow-up ("and last month?") is read with the question before it, which the provider already had in call 1 (3.31.201).
        $chat=$this->air_chat();
        $prev=$replace!==null?($chat[$replace-1]??null):($chat?end($chat):null);
        $sent=$this->air_explain_data($res,$text,$lang,is_array($prev)?(string)($prev['q']??''):'');
        $explain=ReportAnswer::instruction(in_array($plan['family'],['requests','overdue','schedule','vs','changes'],true),(bool)$rm);
        if($plan['query']==='attendance_people'){
            $explain.=empty($res['_ranking'])?' State rows_total as the number of matching employees.':'';
            $explain.=' Present, absent and late totals count employee-days.';
            if(!empty($plan['all_expected_on_time']))$explain.=' Each matching employee arrived on time on every expected workday in the period.';
        }
        if(!empty($res['_ranking']))$explain.=' This is a ranking: say who is first (every name in headline.names; if headline.equal is given, that many are equal) with their figure, not how many rows there are. A figure of 0 is still an answer here; say nobody only when headline.what says nobody. Never say there is nobody else, nor how many others there are. If headline.next is given, name those after the first, in order, each with their figure. Never describe the report or its table.';
        $r2=microtime(true)<$deadline-10?$this->ai_ask_report($provider,$explain,$sent,ReportAnswer::answerSchema(),$deadline):null;
        $read=$r2&&!$r2['fail']?ReportAnswer::readAnswer($r2['json'],$sent):['text'=>'','points'=>[],'status'=>$r2&&$r2['fail']?'failed':'late'];
        // The words could not be used: the plugin's own sentences are shown in their place (3.31.201).
        $own=$read['status']==='ok'?[]:array_slice((array)$sent['facts'],0,1+ReportAnswer::MAX_POINTS);
        $chat=$this->air_chat();
        // The result is kept as shown (at most MAX_SHOWN rows), so the page never computes a report again to show it.
        $entry=['q'=>$text,'text'=>$own?(string)$own[0]:$read['text'],'points'=>$own?array_slice($own,1):$read['points'],'status'=>$read['status'],'lang'=>$lang,'plan'=>array_intersect_key($plan,array_flip(['query','family','start','end','metric','op','value','department','team','employee_name','kind','category','sort','group_by','notes','period','limit','display_limit','all_expected_on_time'])),
            'scope'=>$this->air_history_scope($plan),'result'=>$res,'at'=>current_time('mysql')];
        if($replace!==null&&isset($chat[$replace]))$chat[$replace]=$entry;else $chat[]=$entry;
        set_transient($this->air_chat_key(),array_slice(array_values($chat),-AiSettings::MEMORY),2*HOUR_IN_SECONDS);
        $this->audit('ai_report_ask','reports',0,$audit.' | '.($read['status']==='ok'?'answered':'table only: '.$read['status']).' | '.$this->air_took().' | '.$text);
        return $read['status']==='ok'?'ai_ok':'ai_table';
    }

    /**
     * 3.31.191: a button of "Which one?" (the last entry of the person's own conversation). The id is taken from the server's copy by
     * index, never from the page, and must still be in the person's scope as it is now; no question is used (owner).
     */
    private function air_choose($i){
        $chat=$this->air_chat();
        $at=count($chat)-1;
        $last=$at>=0?$chat[$at]:null;
        if(!is_array($last)||($last['type']??'')!=='choose'||!isset($last['ids'][$i])){$this->audit('ai_report_ask','reports',0,'ai_choice | refused');return 'ai_choice';}
        $scope=$this->air_scope();
        $plan=(array)$last['plan'];
        $plan['employee_id']=(int)$last['ids'][$i];
        $plan['employee_name']='';
        $res=$this->air_run($plan,$scope);
        if(!is_array($res)||isset($res['_choose'])){$this->audit('ai_report_ask','reports',0,'choice | '.(is_string($res)?$res:'ai_person').' | '.(string)$last['q']);return is_string($res)?$res:'ai_person';}
        if(function_exists('set_time_limit'))@set_time_limit(240);
        $plan['employee_name']=(string)$res['scope']['employee'];
        return $this->air_answer($plan,$res,(string)$last['q'],(string)($last['lang']??''),$this->ai_ask_until(),'choice',$at);
    }

    /** How long this question really took, from the start of the page request (the budget is AiSettings::ASK_ALL): for the Audit Log. */
    private function air_took(){ return number_format(microtime(true)-$this->ai_ask_until()+AiSettings::ASK_ALL,1,'.','').' s'; }

    /** Which answer a button belongs to: a button pressed on an older page is refused. @param array<string,mixed> $c */
    private function air_ref(array $c){ return substr(md5((string)wp_json_encode([$c['q']??'',$c['at']??'',$c['plan']??[]])),0,12); }

    /**
     * 3.31.213 (docs/tasks/ai-ask-sheet.md §3): a button after the last answer. The key must be one that answer offers now; the plan is the
     * server's own copy, changed by AskButtons, and it runs in the person's scope as it is now.
     */
    private function air_follow($key,$ref){
        $chat=$this->air_chat();
        $last=$chat?end($chat):null;
        $refuse=function($why){$this->audit('ai_report_ask','reports',0,'follow | refused | '.$why);return 'ai_choice';};
        if(!is_array($last)||!isset($last['result'])||!hash_equals($this->air_ref($last),(string)$ref))return $refuse('old');
        $plan=(array)$last['plan'];$r=(array)$last['result'];
        $offer=AskButtons::follow($plan,$r,current_user_can('manage_options'));
        if(!isset($offer[$key]))return $refuse('key');
        $scope=$this->air_scope();
        if(!$scope['emps'])return 'ai_empty';
        $ctx=$this->air_ctx($scope);
        $plan=AskButtons::apply((string)$key,$plan,$r,['today'=>$ctx['today'],'ranges'=>$ctx['ranges'],'weeks'=>$ctx['weeks']??[],'departments'=>array_flip($scope['departments'])]);
        if(!$plan)return $refuse('plan');
        if(!empty($plan['department'])&&!isset($scope['departments'][(int)$plan['department']]))return $refuse('department');
        if(!empty($r['_person']))$plan['employee_id']=(int)$r['_person'];
        $plan+=['employee_name'=>'','kind'=>'','category'=>'','team'=>'','department'=>0,'limit'=>10,'compare'=>null];
        $res=$this->air_run($plan+['no_words'=>true],$scope);
        if(!is_array($res)||isset($res['_choose'])){$this->audit('ai_report_ask','reports',0,'follow | '.$key.' | '.(is_string($res)?$res:'ai_person'));return is_string($res)?$res:'ai_person';}
        $rm=$this->air_ramadan($res,$plan);
        if($rm)$res['ramadan']=$rm;
        $chat[]=['q'=>$this->air_follow_label($key,$offer[$key],$plan),'text'=>'','status'=>'plain','lang'=>(string)($last['lang']??''),'plan'=>array_diff_key($plan,['employee_id'=>1,'compare'=>1]),
            'scope'=>$this->air_history_scope($plan),'result'=>$res,'at'=>current_time('mysql')];
        set_transient($this->air_chat_key(),array_slice(array_values($chat),-AiSettings::MEMORY),2*HOUR_IN_SECONDS);
        $this->audit('ai_report_ask','reports',0,'follow | '.$key.' | '.wp_json_encode(array_intersect_key($plan,array_flip(['query','start','end','department','team','metric','op','value','group_by','sort','kind','category']))));
        return 'ai_ok';
    }

    /** What a button says, and what the conversation keeps as the question. */
    private function air_follow_label($key,$arg='',array $plan=[]){
        $when=['last_month'=>__('And last month?','workforce-one'),'last_week'=>__('And last week?','workforce-one'),'yesterday'=>__('And yesterday?','workforce-one'),
            'this_month'=>__('And this month?','workforce-one'),'this_week'=>__('And this week?','workforce-one'),'today'=>__('And today?','workforce-one')];
        switch($key){
            case 'prev': case 'now': return $when[$arg]??'';
            case 'next_week': return __('And next week?','workforce-one');
            case 'compare': return __('Compared with the period before?','workforce-one');
            case 'who': return __('Who are they?','workforce-one');
            case 'flip': return $arg==='desc'?__('And who is the highest?','workforce-one'):__('And who is the lowest?','workforce-one');
            case 'minutes': return __('How long were they late in all?','workforce-one');
            case 'all_waiting': return __('All the waiting requests?','workforce-one');
            case 'by_dept': return __('By department?','workforce-one');
            /* translators: %s: a department */
            case 'in_top': return sprintf(__('Who, in %s?','workforce-one'),$arg);
        }
        return '';
    }

    /** The ready questions this person can ask, in order (docs/tasks/ai-ask-sheet.md §4). @return array<string,string> */
    private function air_ready(array $more){
        $text=['least'=>__('Who is the least committed this month?','workforce-one'),'late3'=>__('Who was late more than 3 times this month?','workforce-one'),'compare'=>__('Attendance rate this month compared with last month','workforce-one'),
            'overdue'=>__('Which requests are overdue, and with whom?','workforce-one'),'sunday'=>__('Who is in the office on Sunday?','workforce-one'),'most'=>__('Who is the most committed this month?','workforce-one'),
            'dept'=>__('Which department was absent the most this month?','workforce-one'),'absent'=>__('Who was absent the most last month?','workforce-one'),'hours'=>__('Who worked the most hours last week?','workforce-one'),
            'pending'=>__('Who has pending leave requests?','workforce-one'),'overtime3'=>__('Who has more than 3 overtime requests this month?','workforce-one'),'office3'=>__('Who has fewer than 3 office days next week?','workforce-one'),
            'changed'=>__('What changed in this week after it became final?','workforce-one')];
        $keys=AskButtons::ready($more+['overtime'=>!empty($more['requests'])&&$this->overtime_enabled(),'sunday'=>in_array(0,array_map('intval',(array)$this->working_days()),true),'admin'=>current_user_can('manage_options')]);
        $o=[];foreach($keys as $k)$o[$k]=$text[$k];
        return $o;
    }

    /**
     * Normalised full names of active employees that the question and the earlier conversation do not already have: a clarifying
     * question or a suggestion naming one is withheld. The same rule for everyone, in the person's scope or not, so whether it is
     * shown never tells who exists elsewhere (review 3.31.191, 1). @param array<string,mixed> $data call 1's data @return list<string>
     */
    private function air_new_names($text,array $data){
        $known=ReportQueries::normaliseName((string)$text.' '.wp_json_encode($data['earlier']??[],JSON_UNESCAPED_UNICODE));
        $out=[];
        foreach((array)$this->emps() as $e){$n=ReportQueries::normaliseName((string)$e->name);if($n!==''&&mb_strpos($known,$n)===false)$out[]=$n;}
        return array_values(array_unique($out));
    }

    /** Clear the conversation (owner, like the planner): the questions and answers go; nothing else changes. */
    public function air_chat_reset_handler(){
        $json=!empty($_POST['ajax']);
        if(!is_user_logged_in()||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce']??'')),'ews_ai_ask'))$this->air_done('ai_nonce',$json,403);
        if(!$this->air_can())$this->air_done('ai_off',$json,404);
        // Under the person's own lock, so a question or a choice being answered never writes into a conversation just cleared (review 3.31.191, 7).
        $busy=$this->ews_with_lock('ai_ask_'.get_current_user_id(),function(){if($this->air_chat()){delete_transient($this->air_chat_key());$this->audit('ai_report_chat_cleared','reports',0,'');}return '';},'ai_busy',5);
        if($busy==='ai_busy')$this->air_done('ai_busy',$json,409);
        $this->air_done('chat_cleared',$json);
    }

    /** The answer: JSON with the box's new HTML for the page's script, else back to the Report Center with the result. */
    private function air_done($code,$json,$status=200){
        if($json){
            $ok=in_array($code,['ai_ok','ai_table','chat_cleared','ai_clarify','ai_suggest','ai_choose'],true);
            wp_send_json(['ok'=>$ok,'code'=>$code,'message'=>$this->air_message($code),'html'=>$this->air_can()?$this->air_box($code):''],$ok?200:$status);
        }
        $u=remove_query_arg(['ai_msg'],wp_get_referer()?:$this->app_view_url('reports'));
        wp_safe_redirect(add_query_arg('ai_msg',$code,strtok($u,'#')).'#wfo-ai-sheet');exit;   // 3.31.213: back to the open sheet
    }

    /** The message for a result code. @return array{type:string,text:string}|null */
    private function air_message($code){
        $m=[
            'ai_ok'=>['success',''],
            'ai_table'=>['info',__('Gemini\'s explanation could not be checked against the numbers (or Google did not answer in time), so the plugin\'s own words and table are shown.','workforce-one')],
            'chat_cleared'=>['info',__('The conversation was cleared.','workforce-one')],
            'ai_text'=>['error',__('Write a question of up to 300 characters.','workforce-one')],
            'ai_limit_user'=>['error',__('You have used today\'s questions. You can ask again tomorrow.','workforce-one')],
            'ai_limit_site'=>['error',__('The site has used today\'s questions. You can ask again tomorrow.','workforce-one')],
            'ai_busy'=>['error',__('Your previous question is still being answered. Try again in a moment.','workforce-one')],
            'ai_empty'=>['info',__('There is nothing in your reports for this: no employees in your scope.','workforce-one')],
            'ai_person'=>['info',__('No single employee in your reports matches that name. Choose the employee in the Reports filter.','workforce-one')],
            // 3.31.191 (docs/tasks/ai-prompts.md): the answer is in the conversation itself.
            'ai_clarify'=>['success',''],'ai_suggest'=>['success',''],'ai_choose'=>['success',''],
            'ai_person_many'=>['info',__('More than 5 employees in your reports match that name. Write the full name.','workforce-one')],
            'ai_choice'=>['info',__('That choice is no longer available. Ask the question again.','workforce-one')],
            'ai_unclear'=>['info',__('Gemini could not tell what to look up. Try asking about attendance or leave, with a period, for example "Who was late more than 3 times this month?".','workforce-one')],
            'ai_scope'=>['info',__('That is outside the reports you can see.','workforce-one')],
            'ai_not_report'=>['info',$this->ai_settings()['requests']||$this->ai_settings()['schedule']?__('This box answers questions about attendance, leave, requests and the schedule only.','workforce-one'):__('This box answers questions about attendance and leave numbers only.','workforce-one')],
            'ai_future'=>['info',__('I can\'t answer about attendance, leave or requests that have not happened yet. About what is coming I can only tell you what is in the schedule, up to the end of next week.','workforce-one')],
            'ai_no_working_day'=>['info',__('That day is not a working day.','workforce-one')],
            'ai_too_long'=>['info',__('That period is too long for one answer. Ask about up to 3 months, or up to a month for the schedule.','workforce-one')],
            'ai_no_lock'=>['info',__('Changes to a final week are recorded only while the week lock is on.','workforce-one')],
            'ai_quota'=>['error',__('The Gemini key has reached Google\'s limit for now. Try again later.','workforce-one')],
            'ai_key'=>['error',__('Google refused the API key. An administrator can paste a new key in Feature Configuration.','workforce-one')],
            'ai_model'=>['error',__('The Gemini model is not available to this key.','workforce-one')],
            'ai_busy503'=>['error',__('Google is busy right now. Try again in a moment.','workforce-one')],
            'ai_reach'=>['error',__('Google could not be reached in time. Try again.','workforce-one')],
            'ai_unreadable'=>['error',__('Gemini\'s answer could not be read. Try asking again.','workforce-one')],
            'ai_off'=>['error',__('Questions about the reports are not available.','workforce-one')],
            'ai_nonce'=>['error',__('The page has expired. Reload it and ask again.','workforce-one')],
        ];
        if(!isset($m[$code]))return null;
        if($this->ai_report_provider()==='groq'){
            $messages=[
                'ai_table'=>__('The report table is ready. A verified explanation is unavailable.','workforce-one'),
                'ai_unclear'=>__('Try naming a report measure and a time period.','workforce-one'),
                'ai_quota'=>__('Groq reached its API limit. Try again later.','workforce-one'),
                'ai_key'=>__('Groq refused the API key. Update the key in Feature Configuration.','workforce-one'),
                'ai_model'=>__('The report model is unavailable for this Groq key.','workforce-one'),
                'ai_busy503'=>__('Groq is busy. Try again shortly.','workforce-one'),
                'ai_reach'=>__('Could not reach Groq. Try again shortly.','workforce-one'),
                'ai_unreadable'=>__('The Groq response could not be read. Try again.','workforce-one'),
            ];
            if(isset($messages[$code]))$m[$code][1]=$messages[$code];
        }
        return ['type'=>$m[$code][0],'text'=>$m[$code][1]];
    }

    /** The Report Center's box (only when the person may ask). */
    /** @param string|null $code the result to show (a question just sent without reloading); null: the page's ?ai_msg (review 3.31.172, 1) */
    private function air_box($code=null){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        $cfg=$this->ai_settings();$today=current_time('Y-m-d');
        $left=min(Usage::left(get_user_option('ews_ai_uses',get_current_user_id()),$today,$cfg['per_user_day']),Usage::left(get_option('ews_ai_usage',[]),$today,$cfg['site_day']));
        $chat=$this->air_chat();
        foreach($chat as $i=>$c){
            // An answer without words kept before 3.31.201: the plugin's own sentences, as now.
            if(isset($c['result'])&&(string)($c['text']??'')===''&&($c['status']??'')!=='ok'){$own=ReportFacts::build((array)$c['result'],(string)($c['lang']??'en'));$chat[$i]['text']=(string)($own[0]??'');$chat[$i]['points']=array_slice($own,1,ReportAnswer::MAX_POINTS);}
            if(!isset($c['result'])){$chat[$i]['link']='';if(($c['type']??'')==='suggest')$chat[$i]['why']=(array)$this->air_message((string)($c['msg']??''));continue;}   // 3.31.191: a clarifying question, a suggestion, a choice
            $r=(array)$c['result'];
            // 3.31.175: requests → the Requests Hub's Reports tab (administrators); the schedule → its week on the Attendance page.
            if(($r['report']??'')==='Requests'){$chat[$i]['link']=current_user_can('manage_options')&&$this->hub_reports_enabled()?admin_url('admin.php?page=ews31-requests&tab=reports'):'';continue;}
            if(($r['report']??'')==='Schedule'){$chat[$i]['link']=add_query_arg(['ews_view'=>'attendance','week'=>(string)($r['period']['start']??'')],$this->app_view_url('attendance'));continue;}
            $chat[$i]['link']=add_query_arg(array_filter(['ews_view'=>'reports','report_type'=>($r['report']??'')==='Leave & Balances'?'leave':'summary',
                'start'=>$r['period']['start']??'','end'=>$r['period']['end']??'','team'=>$r['scope']['team']??''],function($v){return $v!=='';}),$this->app_view_url('reports'));
        }
        // The buttons of the last answer only, worked out from its stored plan: nothing is read for them until one is pressed.
        $n=count($chat)-1;
        if($n>=0&&isset($chat[$n]['result'])){
            $chat[$n]['ref']=$this->air_ref($chat[$n]);
            foreach(AskButtons::follow((array)($chat[$n]['plan']??[]),(array)$chat[$n]['result'],current_user_can('manage_options')) as $k=>$arg)$chat[$n]['follow'][$k]=$this->air_follow_label($k,$arg);
        }
        $msg=$code!==null?$this->air_message($code):(isset($_GET['ai_msg'])?$this->air_message(sanitize_key(wp_unslash($_GET['ai_msg']))):null);
        $more=['requests'=>(bool)$cfg['requests'],'schedule'=>(bool)$cfg['schedule'],'lock'=>$cfg['schedule']&&$this->week_lock_enabled()];
        return $this->render_template('app/report-ask',['ui_lang'=>strpos((string)determine_locale(),'ar')===0?'ar':'en','groq'=>$this->ai_report_provider()==='groq','chat'=>$chat,'left'=>$left,'nonce'=>wp_create_nonce('ews_ai_ask'),'post_url'=>admin_url('admin-post.php'),'message'=>$msg,'more'=>$more,'ready'=>$this->air_ready($more)]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /** For reports_content(): the box and its assets, or '' (the feature off: nothing read but the switch). */
    private function air_section(){
        if(!$this->air_can())return '';
        $root=plugin_dir_url(dirname(__DIR__).'/employee-schedule-manager.php');
        $ver=defined('EWS_ASSET_VERSION')?EWS_ASSET_VERSION:'1';
        // 3.31.213: the box is a sheet: its frame and behaviour are the app's own (app-requests.css, sheet.js).
        wp_enqueue_style('workforce-one-requests');
        wp_enqueue_style('workforce-one-ai',$root.'assets/css/app-ai.css',['workforce-one','workforce-one-requests'],$ver);
        wp_style_add_data('workforce-one-ai','rtl','replace');
        wp_enqueue_script('workforce-one-report-ask',$root.'assets/js/report-ask.js',['workforce-one-sheet'],$ver,true);
        return $this->air_box();
    }
}
