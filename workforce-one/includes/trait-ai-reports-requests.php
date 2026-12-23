<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Ai\ReportQueries;
use WorkforceOne\Ai\RequestFacts;
use WorkforceOne\Approvals\WorkingHours;
use WorkforceOne\Requests\HubReport;

/**
 * AI on reports, requests (3.31.175, docs/tasks/ai-reports-2.md §3): the counts, the people and the overdue requests, from the
 * Requests Hub's own read model and the approval levels, over the asker's Reports scope. Runs only behind the "Requests"
 * sub-switch (air_run() is reached only with a plan validate() accepted, and it accepts these queries only while it is on).
 * Only counts, names, dates and whole hours leave here: never reasons, notes, amounts or ids.
 */
trait EWS_Ai_Reports_Requests_Trait {

    /** The request kinds whose feature is on (owner: time and attendance requests only). @return list<string> */
    private function air_request_kinds(){
        $out=['leave','leave_cancellation','early_leave','shift_swap'];
        if($this->overtime_enabled())$out[]='overtime';
        if($this->corrections_enabled())$out[]='correction';
        if($this->sc_enabled())$out[]='schedule_change';
        return array_values(array_intersect(ReportQueries::KINDS,$out));
    }

    /**
     * Counts per employee and kind over a period: employee id => kind => status counts. Only the scope's employees.
     * @param array<int,object> $byId @param list<string> $kinds @return array<int,array<string,array<string,int>>>
     */
    private function air_request_counts($s,$e,array $byId,array $kinds){
        $out=[];
        $types=RequestFacts::hubTypes('',$kinds);
        if($types){
            $f=['types'=>$types,'from'=>(string)$s,'to'=>(string)$e,'employee'=>0,'department'=>0,'status'=>0];
            foreach($this->services()->hubReportQuery()->countsByEmployee($f,current_time('Y-m-d')) as $eid=>$byType){
                if(!isset($byId[(int)$eid]))continue;
                foreach($byType as $t=>$bySt){
                    $k=RequestFacts::kindOfType((int)$t);
                    if($k===''||!in_array($k,$kinds,true))continue;
                    $row=$out[(int)$eid][$k]??RequestFacts::zero();
                    foreach($bySt as $st=>$n)$row=RequestFacts::add($row,(int)$st,(int)$n);
                    $out[(int)$eid][$k]=$row;
                }
            }
        }
        if(in_array('schedule_change',$kinds,true)){
            foreach($this->services()->scheduleChangeStore()->requestedBetween((string)$s,(string)$e) as $eid=>$bySt){
                if(!isset($byId[(int)$eid]))continue;
                $row=$out[(int)$eid]['schedule_change']??RequestFacts::zero();
                foreach($bySt as $st=>$n)$row=RequestFacts::addChange($row,(string)$st,(int)$n);
                $out[(int)$eid]['schedule_change']=$row;
            }
        }
        return $out;
    }

    /** @param list<array<string,int>> $rows @return array<string,int> */
    private function air_sum(array $rows){
        $t=RequestFacts::zero();
        foreach($rows as $r)foreach($t as $k=>$v)$t[$k]=$v+(int)($r[$k]??0);
        return $t;
    }

    /**
     * requests_totals and requests_people. @param array<string,mixed> $plan @param array<string,mixed> $out the result head
     * @param array<int,object> $byId @param callable $dname @return array<string,mixed>
     */
    private function air_run_requests(array $plan,array $out,array $byId,callable $dname){
        $kinds=$plan['kind']!==''?[$plan['kind']]:$this->air_request_kinds();
        $out['report']='Requests';$out['kinds']=$kinds;
        if($plan['query']==='requests_overdue')return $this->air_run_overdue($plan,$out,$byId,$dname,$kinds);
        $counts=$this->air_request_counts($plan['start'],$plan['end'],$byId,$kinds);
        $flat=[];foreach($counts as $eid=>$byKind)foreach($byKind as $k=>$row)$flat[]=$row;
        $out['totals']=$this->air_sum($flat);
        if($plan['compare']){
            $prev=[];foreach($this->air_request_counts($plan['compare'][0],$plan['compare'][1],$byId,$kinds) as $byKind)foreach($byKind as $row)$prev[]=$row;
            $out['previous']=$this->air_sum($prev);
            $o=[];foreach($out['totals'] as $k=>$v){$b=$out['previous'][$k]??0;$d=$v-$b;$o[$k]=['from'=>$b,'to'=>$v,'diff'=>abs($d),'direction'=>$d>0?'up':($d<0?'down':'same')];}
            $out['change']=$o;
        }
        $out['columns']=ReportQueries::REQUESTS;
        if($plan['query']==='requests_people'){
            $rows=[];
            // A condition that zero meets ("who sent no requests?") is about everyone, not only those who sent one (3.31.201).
            $zero=$plan['op']!==''&&ReportQueries::passes(0,$plan['op'],$plan['value']);
            foreach($zero?array_keys($byId):array_keys($counts) as $eid){
                $row=$this->air_sum(array_values($counts[$eid]??[]));
                if((!$row['all']&&!$zero)||!ReportQueries::passes($row[$plan['metric']]??0,$plan['op'],$plan['value']))continue;
                $x=$byId[(int)$eid];
                $rows[]=['name'=>(string)$x->name,'department'=>$dname($x)]+$row;
            }
            $out['kind']='people';
            return $this->air_rows($out,$rows,$plan);
        }
        if($plan['group_by']!=='none'){
            $groups=[];
            foreach($counts as $eid=>$byKind){
                $x=$byId[(int)$eid];
                foreach($byKind as $k=>$row){
                    $gs=$plan['group_by']==='kind'?[$k]:($plan['group_by']==='department'?[$dname($x)]:(array)($x->_report_teams??[]));
                    foreach($gs as $g){if($g==='')continue;$groups[$g][]=$row;}
                }
            }
            $rows=[];foreach($groups as $g=>$rs)$rows[]=['name'=>(string)$g]+$this->air_sum($rs);
            $out['kind']='groups';
            return $this->air_rows($out,$rows,$plan);
        }
        return $out;
    }

    /**
     * requests_overdue (design §3, owner Q1): the waiting levels of the scope's requests, longest waiting first, with whom they wait;
     * overdue as My approvals counts it. Requests with no approval level (every early leave, the older ones, a swap the colleague
     * has not answered) are never overdue: they are counted as waiting with no deadline.
     * @param array<string,mixed> $plan @param array<string,mixed> $out @param array<int,object> $byId @param list<string> $kinds @return array<string,mixed>
     */
    private function air_run_overdue(array $plan,array $out,array $byId,callable $dname,array $kinds){
        $s=$this->approval_settings();$days=$this->working_days();$now=current_time('mysql');
        $steps=[];$approvers=[];
        foreach($this->services()->approvalReads()->openSteps(RequestFacts::WORKFLOWS,array_keys($byId)) as $wf=>$list){
            $limit=(int)$this->approval_overdue_hours($wf);
            foreach($list as $st){
                $eid=(int)$st->requester_employee_id;
                if(!isset($byId[$eid]))continue;
                $kind=RequestFacts::kindOfStep((string)$wf,(string)$st->entity_type);
                if($kind===''||!in_array($kind,$kinds,true))continue;
                $hours=$st->pending_since?WorkingHours::between((string)$st->pending_since,$now,$days,$s['day_start'],$s['day_end']):null;
                $steps[]=['st'=>$st,'kind'=>$kind,'hours'=>$hours,'overdue'=>RequestFacts::overdue($hours,$limit)];
                foreach(['approver_employee_id','for_employee_id'] as $c)if((int)($st->$c??0))$approvers[(int)$st->$c]=true;
            }
        }
        $names=$approvers?$this->people_names_by_ids(array_keys($approvers)):[];
        $rows=[];$engine=[];$overdue=0;
        foreach($steps as $x){
            $st=$x['st'];
            $engine[$x['kind']]=($engine[$x['kind']]??0)+1;
            if($x['overdue'])$overdue++;
            if($plan['metric']==='overdue'&&!$x['overdue'])continue;
            // The approver by their employee name (never a WordPress display name); a substitute "for" the manager away; a level with nobody: the administrators.
            $who=(int)$st->approver_employee_id?(string)($names[(int)$st->approver_employee_id]??''):'';
            $for=(int)($st->for_employee_id??0)&&$who!==''?(string)($names[(int)$st->for_employee_id]??''):'';
            $e=$byId[(int)$st->requester_employee_id];
            $rows[]=['kind'=>$x['kind'],'name'=>(string)$e->name,'department'=>$dname($e),'since'=>$st->pending_since?substr((string)$st->pending_since,0,10):'',
                'hours'=>$x['hours']===null?0:(int)floor($x['hours']),'approver'=>$who,'for'=>$for,'administrators'=>$who==='','_h'=>$x['hours']??-1.0];
        }
        usort($rows,function($a,$b){$c=$b['_h']<=>$a['_h'];return $c?:strcasecmp($a['name'],$b['name']);});
        // Waiting with no deadline: what the Hub shows waiting in the scope, less the requests that wait on a level (Q1).
        $hub=$this->air_request_counts(gmdate('Y-m-d',strtotime(current_time('Y-m-d').' 12:00 -13 months')),current_time('Y-m-d'),$byId,array_values(array_diff($kinds,['schedule_change'])));
        $waiting=0;foreach($hub as $byKind)foreach($byKind as $k=>$row)$waiting+=(int)$row['waiting'];
        $onLevels=0;foreach($engine as $k=>$n)if($k!=='schedule_change')$onLevels+=$n;
        $out['kind']='list';$out['period']=['start'=>current_time('Y-m-d'),'end'=>current_time('Y-m-d')];
        $out['columns']=['kind','name','department','since','hours','approver'];
        $out['totals']=['overdue'=>$overdue,'waiting'=>count($steps),'waiting_without_deadline'=>max(0,$waiting-$onLevels)];
        foreach($rows as &$row)unset($row['_h']);
        unset($row);
        return $this->air_list_result($out,$rows,$plan);
    }
}
