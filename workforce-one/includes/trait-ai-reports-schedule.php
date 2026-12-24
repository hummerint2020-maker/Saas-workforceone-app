<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Ai\ReportQueries;
use WorkforceOne\Ai\ScheduleFacts;
use WorkforceOne\Reports\DayMetrics;

/**
 * AI on reports, the attendance schedule (3.31.175, docs/tasks/ai-reports-2.md §3–§4): who is planned where on a day, planned days
 * per person, the plan against attendance, and the changes made to a final week. Runs only behind the "Schedule" sub-switch (and
 * the changes only while the week lock is on). The past, this week and next week only. Sign-in places and times are read here and
 * never sent (owner, Q3).
 */
trait EWS_Ai_Reports_Schedule_Trait {

    /** The plan of the scope's employees: employee id => Y-m-d => status. @param array<int,object> $byId @return array<int,array<string,string>> */
    private function air_plan($s,$e,array $byId){
        $out=[];
        foreach($this->services()->scheduleDayStore()->rowsBetween((string)$s,(string)$e) as $r){
            $eid=(int)$r->employee_id;
            if(isset($byId[$eid]))$out[$eid][(string)$r->work_date]=trim((string)$r->status);
        }
        return $out;
    }

    /** A status's category (ScheduleFacts::category), the office being the office-minimum statuses of the employee's department (om_cfg). */
    private function air_category($status,$dept=0){
        static $office=[];
        $dept=(int)$dept;
        if(!isset($office[$dept]))$office[$dept]=(array)($this->om_cfg($dept)['statuses']??['Office']);
        $status=(string)$status;
        return ScheduleFacts::category($status,$status!==''?$this->schedule_type_config($status):null,$office[$dept]);
    }

    /** The working days of a period, company holidays left out. @return list<string> */
    private function air_working_dates($s,$e){
        $holidays=$this->company_leave_dates($s,$e);$out=[];
        for($t=strtotime($s.' 12:00'),$et=strtotime($e.' 12:00');$t!==false&&$t<=$et;$t+=86400){$d=gmdate('Y-m-d',$t);if($this->is_working_day($d)&&!isset($holidays[$d]))$out[]=$d;}
        return $out;
    }

    /**
     * schedule_day, schedule_people, schedule_vs_attendance, schedule_changes. @param array<string,mixed> $plan @param array<string,mixed> $out
     * @param array<int,object> $byId @param callable $dname @return array<string,mixed>|string
     */
    private function air_run_schedule(array $plan,array $out,array $byId,callable $dname){
        $out['report']='Schedule';
        if($plan['query']==='schedule_changes')return $this->air_run_changes($plan,$out,$byId,$dname);
        if($plan['query']==='schedule_vs_attendance')return $this->air_run_versus($plan,$out,$byId,$dname);
        $dates=$this->air_working_dates($plan['start'],$plan['end']);
        if(!$dates)return 'ai_no_working_day';
        $planned=$this->air_plan($plan['start'],$plan['end'],$byId);
        $cats=array_values(array_diff(ReportQueries::CATEGORIES,[]));
        if($plan['query']==='schedule_day'){
            $d=$dates[0];
            $count=function(array $emps)use($planned,$d,$cats){
                $t=array_fill_keys($cats,0);
                foreach($emps as $x){$c=$this->air_category($planned[(int)$x->id][$d]??'',(int)($x->department_id??0));if(isset($t[$c]))$t[$c]++;}
                $t['office_share']=$emps?(int)round($t['office']*100/count($emps)):0;
                $t['people']=count($emps);
                return $t;
            };
            $out['date']=$d;$out['totals']=$count(array_values($byId));$out['columns']=ReportQueries::SCHEDULE_DAY;
            if($plan['category']!==''){
                $rows=[];
                foreach($byId as $eid=>$x)if($this->air_category($planned[$eid][$d]??'',(int)($x->department_id??0))===$plan['category'])$rows[]=['name'=>(string)$x->name,'department'=>$dname($x)];
                usort($rows,function($a,$b){return strcasecmp($a['name'],$b['name']);});
                $out['kind']='list';$out['columns']=['name','department'];$out['category']=$plan['category'];
                return $this->air_list_result($out,$rows,$plan);
            }
            if($plan['group_by']!=='none'){
                $groups=[];
                foreach($byId as $x){$gs=$plan['group_by']==='department'?[$dname($x)]:(array)($x->_report_teams??[]);foreach($gs as $g)if($g!=='')$groups[$g][]=$x;}
                $rows=[];foreach($groups as $g=>$xs)$rows[]=['name'=>(string)$g]+$count($xs);
                $out['kind']='groups';
                return $this->air_rows($out,$rows,$plan);
            }
            return $out;
        }
        // schedule_people: planned days per person; days not planned yet count as not set (design §7).
        $keys=['office'=>'office_days','home'=>'home_days','leave'=>'leave_days','off'=>'off_days','not_set'=>'not_set_days'];
        $rows=[];$tot=array_fill_keys(ReportQueries::SCHEDULE_PEOPLE,0);
        foreach($byId as $eid=>$x){
            $r=array_fill_keys(ReportQueries::SCHEDULE_PEOPLE,0);
            foreach($dates as $d){$c=$this->air_category($planned[$eid][$d]??'',(int)($x->department_id??0));if(isset($keys[$c]))$r[$keys[$c]]++;}
            foreach($r as $k=>$v)$tot[$k]+=$v;
            if(!ReportQueries::passes($r[$plan['metric']],$plan['op'],$plan['value']))continue;
            $rows[]=['name'=>(string)$x->name,'department'=>$dname($x)]+$r;
        }
        $out['totals']=$tot;$out['working_days']=count($dates);$out['kind']='people';$out['columns']=ReportQueries::SCHEDULE_PEOPLE;
        return $this->air_rows($out,$rows,$plan);
    }

    /** schedule_vs_attendance (owner Q3). @param array<string,mixed> $plan @param array<string,mixed> $out @param array<int,object> $byId @return array<string,mixed> */
    private function air_run_versus(array $plan,array $out,array $byId,callable $dname){
        $emps=array_values($byId);
        $days=$this->report_days($emps,$plan['start'],$plan['end'],true);
        $at=$this->services()->timeReport()->signedInAtBranch(array_keys($byId),$plan['start'],$plan['end']);
        $tot=array_fill_keys(ReportQueries::VS,0);$per=[];$list=[];
        foreach($days as $r){
            $eid=(int)$r['employee_id'];$d=(string)$r['date'];
            // A company holiday is not a working day (design §7). The Sign In is read here only: its time is never added to the result.
            $working=!in_array((string)($r['result']??''),[DayMetrics::OFF_DAY,DayMetrics::HOLIDAY],true);
            $cat=$working?$this->air_category((string)($r['planned']??'')==='Not Set'?'':(string)$r['planned'],isset($byId[$eid])?(int)($byId[$eid]->department_id??0):0):'not_set';
            $k=ScheduleFacts::versus($cat,(string)($r['result']??''),(string)($r['sign_in']??'')!=='',isset($at[$eid][$d]),$working);
            if($k==='')continue;
            $tot[$k]++;
            $per[$eid][$k]=($per[$eid][$k]??0)+1;
            if($k===$plan['metric']&&$k!=='planned_office_present')$list[]=['name'=>(string)$r['employee'],'department'=>isset($byId[$eid])?$dname($byId[$eid]):'','date'=>$d,'planned'=>$working?$cat:'non_working_day'];
        }
        $out['totals']=$tot;$out['columns']=ReportQueries::VS;
        if($plan['op']!==''){
            $rows=[];
            // As the requests: a condition that zero meets is about everyone (3.31.201).
            if(ReportQueries::passes(0,$plan['op'],$plan['value']))$per+=array_fill_keys(array_keys($byId),[]);
            foreach($per as $eid=>$c){
                $row=array_merge(array_fill_keys(ReportQueries::VS,0),$c);
                if(!ReportQueries::passes($row[$plan['metric']],$plan['op'],$plan['value']))continue;
                $rows[]=['name'=>(string)$byId[$eid]->name,'department'=>$dname($byId[$eid])]+$row;
            }
            $out['kind']='people';
            return $this->air_rows($out,$rows,$plan);
        }
        if($list){
            usort($list,function($a,$b){return strcmp($a['date'],$b['date'])?:strcasecmp($a['name'],$b['name']);});
            $out['kind']='list';$out['list_columns']=['name','date','planned'];
            return $this->air_list_result($out,$list,$plan);
        }
        return $out;
    }

    /**
     * schedule_changes (owner decision 5, design §4): every change made to a final week, by a request or by a person's edit,
     * administrators included, read from the Audit Log rows the week lock writes. from → to filled from the requests where the row
     * does not say; a day whose from and to are the same is left out.
     * @param array<string,mixed> $plan @param array<string,mixed> $out @param array<int,object> $byId @return array<string,mixed>
     */
    private function air_run_changes(array $plan,array $out,array $byId,callable $dname){
        $since=gmdate('Y-m-d',strtotime($plan['start'].' 12:00 -21 days')).' 00:00:00';
        $found=[];$refs=['leave'=>[],'swap'=>[],'schedule_change'=>[]];$users=[];
        foreach($this->air_locked_audit($since,array_keys($byId)) as $a){
            $eid=(int)$a->entity_id;
            if(!isset($byId[$eid]))continue;
            foreach(ScheduleFacts::lockedChange((string)$a->action,(string)$a->details) as $c){
                if($c['date']<$plan['start']||$c['date']>$plan['end'])continue;
                $c['employee']=$eid;$c['by']=(int)$a->user_id;$c['at']=substr((string)$a->created_at,0,16);
                if(isset($refs[$c['ref_type']])&&$c['ref_id'])$refs[$c['ref_type']][]=$c['ref_id'];
                if($c['by'])$users[]=$c['by'];
                $found[]=$c;
            }
        }
        $snap=$refs['leave']?$this->services()->leaveDays()->snapshotsOf($refs['leave']):[];
        $swaps=$refs['swap']?$this->swap_statuses_of($refs['swap']):[];
        $sc=[];
        if($refs['schedule_change'])foreach($this->services()->scheduleChangeStore()->daysOf($refs['schedule_change']) as $rid=>$ds)foreach($ds as $d)$sc[(int)$rid][(int)$d->employee_id][(string)$d->work_date]=[(string)($d->old_status??''),(string)$d->new_status];
        $names=$users?$this->people_names_by_user(array_values(array_unique($users))):[];
        // Who changed it (owner decision 5): their employee name; an administrator with no employee record as "Administrator" (never a display name).
        foreach(array_unique($users) as $u)if(!isset($names[$u])||(string)$names[$u]==='')$names[$u]=user_can((int)$u,'manage_options')?'Administrator':'';
        $rows=[];$people=[];$byReq=0;$byEdit=0;
        foreach($found as $c){
            [$from,$to]=[$c['from'],$c['to']];
            if($from===''&&$to===''){
                if($c['ref_type']==='leave'&&isset($snap[$c['ref_id']][$c['date']])){$from=$snap[$c['ref_id']][$c['date']]?:'Not Set';$to='Vacation';}
                elseif($c['ref_type']==='leave'||$c['ref_type']==='legacy_vacation')$to='Vacation';
                elseif($c['ref_type']==='swap'&&isset($swaps[$c['ref_id']][$c['employee']]))[$from,$to]=$swaps[$c['ref_id']][$c['employee']];
                elseif($c['ref_type']==='schedule_change'&&isset($sc[$c['ref_id']][$c['employee']][$c['date']])){[$from,$to]=$sc[$c['ref_id']][$c['employee']][$c['date']];if($from==='')$from='Not Set';}
                elseif($c['ref_type']==='leave_cancel')$from='Vacation';
            }
            if($from!==''&&$from===$to&&$c['how']!=='branch')continue;
            $x=$byId[$c['employee']];
            $how=$c['how']==='request'?$c['source']:$c['how'];
            if($c['how']==='request')$byReq++;else $byEdit++;
            $people[$c['employee']]=true;
            $rows[]=['date'=>$c['date'],'name'=>(string)$x->name,'department'=>$dname($x),'from'=>$from,'to'=>$to,'by'=>$c['by']?(string)($names[$c['by']]??''):'Automatic','at'=>$c['at'],'how'=>$how];
        }
        usort($rows,function($a,$b){return strcmp($a['date'],$b['date'])?:strcmp($a['at'],$b['at']);});
        $out['kind']='list';$out['columns']=['date','name','from','to','by','at','how'];
        $out['totals']=['changes'=>count($rows),'people'=>count($people),'by_requests'=>$byReq,'by_edits'=>$byEdit];
        return $this->air_list_result($out,$rows,$plan);
    }

    private function air_locked_audit($since,array $employees){
        $reader=$this->services()->auditReads();
        $before=0;
        do{
            $batch=$reader->byActionPrefix(ScheduleFacts::ACTION_PREFIX,$since,['schedule_locked_refused'],$employees,500,$before);
            foreach($batch as $row)yield $row;
            if(count($batch)<500)break;
            $before=(int)$batch[0]->id;
        }while($before>0);
    }
}
