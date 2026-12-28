<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Reports\OfficeDays;
use WorkforceOne\Support\Download;
use WorkforceOne\Support\PersonGrants;

/**
 * The office days report (3.31.220, docs/tasks/office-days.md; mockup docs/mockups/office-days/): who owes office days, since when and why,
 * for a period and a rule chosen before each run. A tab of the app's Reports page; nothing is worked out until Run, and kept only when someone saves
 * the result (3.31.221, trait-office-days-saved.php).
 *
 * Off by default (ews_feature_office_days): off, the switch is read from the options WordPress already loaded and nothing else.
 * Who sees it: "their own team" (the people under them in the organization chart) or "the whole company", by role or for one person by name, on
 * Roles & Permissions. They are not in permission_defs(), so they never open wp-admin, and they open no other report.
 * The rule: src/Reports/OfficeDays.php. Behaviour: tests/e2e_office_days.py.
 */
trait EWS_Office_Days_Trait {

    /** @var array<int,string> user id => all | team | '' */
    private $office_days_levels=[];

    public function office_days_on(){
        $all=wp_load_alloptions();
        // The plan lock too (licensing): this reads the loaded options, past the pre_option filter.
        return !empty($all['ews_feature_office_days']) && !$this->license_feature_locked('office_days');
    }

    /* ------------------------------------------------------------------ permissions */

    /** @return array<string,string> */
    public function office_days_permission_defs(){
        return ['ews_office_days_team'=>'Office days report: their own team','ews_office_days_all'=>'Office days report: the whole company'];
    }

    /** What each role has until someone changes it: the administrators only (owner, 2026-12-26). @return array<string,list<string>> */
    public function office_days_role_defaults(){
        return ['ews_administrator'=>['ews_office_days_team','ews_office_days_all']];
    }

    /** Shown on the Roles page only while on; the ticks are kept while off. @return list<string> */
    public function office_days_hidden_caps(){
        return $this->office_days_on()?[]:array_keys($this->office_days_permission_defs());
    }

    /** Whom the current person may see: 'all', 'team' (those under them) or ''. Someone who left has nothing. */
    private function office_days_level(){
        $uid=get_current_user_id();
        if(!$uid || !$this->office_days_on())return '';
        if(isset($this->office_days_levels[$uid]))return $this->office_days_levels[$uid];
        if(user_can($uid,'manage_options'))return $this->office_days_levels[$uid]='all';
        $emp=$this->people_employee_by_user($uid);
        if(!$emp)return $this->office_days_levels[$uid]='';
        $grant=$this->office_days_grants()[(int)$emp->id]??'';
        return $this->office_days_levels[$uid]=user_can($uid,'ews_office_days_all') || $grant==='all'?'all':(user_can($uid,'ews_office_days_team') || $grant==='team'?'team':'');
    }

    public function office_days_allowed(){ return $this->office_days_level()!==''; }

    /** Whether the Reports page is this report now: it was chosen, or it is the only one this person may open. */
    private function office_days_tab(){
        if(!$this->office_days_allowed())return false;
        return !$this->can('ews_view_reports') || sanitize_key($_GET['report_type']??'')==='office-days'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
    }

    /** @return array<int,string> employee id => all | team */
    private function office_days_grants(){ return PersonGrants::clean($this->option('ews_office_days_grants'),['all','team']); }

    /** @return array<string,mixed>|null null while off */
    private function office_days_grants_view(){
        return $this->office_days_on()?$this->person_grants_view($this->office_days_grants(),'office_days_bad'):null;
    }

    /** Saved with the Roles form, only while on. @param array<string,mixed> $post unslashed @return array<string,string> extra query args */
    private function office_days_grants_save(array $post){
        if(!$this->office_days_on() || !isset($post['office_days_grants_present']))return [];
        return $this->person_grants_save($post,'office_days',$this->office_days_grants(),function($now,$posted,$add,$level){return PersonGrants::fromPost($now,$posted,$add,$level,['all','team'],'team');},
            function($new){update_option('ews_office_days_grants',$new,true);},'office_days_grant_update','Office days report');
    }

    /* ------------------------------------------------------------------ Feature Configuration */

    /** @param bool|null $on null = not in the post */
    private function office_days_features_save($on){
        if($on===null || $on===$this->office_days_on() || $this->license_feature_locked('office_days'))return;   // locked by the plan: the stored choice stays
        update_option('ews_feature_office_days',$on?1:0,true);
        $this->office_days_levels=[];
        $made=(int)$this->option('ews_office_days_made');
        if($on && $made<self::$office_days_made)update_option('ews_office_days_made',self::$office_days_made,true);   // its tables: office_days_features_validate()
        if($on && $made<1)$this->ensure_roles_permissions();   // the roles' default ticks, once: a tick someone removed later stays removed
        $this->audit('office_days_feature_update','settings',0,$on?'enabled':'disabled');
    }

    /* ------------------------------------------------------------------ the run */

    /**
     * The form, from the address (or a form that was sent). Without one: the last 8 whole weeks and the owner's numbers.
     * @param array<string,mixed>|null $in as WordPress gives it, slashed; null = the address
     * @return array{from:string,to:string,team:string,need:int,weeks:int,free:bool,run:bool,show:string,page:int}
     */
    private function office_days_request(?array $in=null){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show; the export checks its nonce itself
        $in=$in??$_GET;
        $get=function($k)use($in){$v=wp_unslash($in[$k]??'');return is_string($v)?sanitize_text_field($v):'';};
        [$from,$to]=$this->office_days_ranges()['8'];
        $show=$get('od_show');
        return ['from'=>$this->normalize_date($get('od_from'))?:$from,'to'=>$this->normalize_date($get('od_to'))?:$to,'team'=>$get('od_team'),
            'need'=>OfficeDays::number($get('od_need'),OfficeDays::NEED),'weeks'=>OfficeDays::number($get('od_weeks'),OfficeDays::WEEKS),'free'=>!isset($in['od_form']) || !empty($in['od_free']),
            'run'=>!empty($in['od_run']),'show'=>in_array($show,['over','all'],true)?$show:'owe','page'=>max(1,absint($in['od_page']??1))];
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /** The last 4, 8 and 13 whole weeks: from the first day of the first to the last working day of the last. @return array<int|string,array{0:string,1:string}> */
    private function office_days_ranges(){
        $today=current_time('Y-m-d');
        $weeks=OfficeDays::weeks(gmdate('Y-m-d',strtotime($today.' -98 days')),$today,$today,$this->working_days());
        $out=[];
        foreach([4,8,13] as $n){$w=array_slice($weeks,-$n);$out[$n]=$w?[$w[0]['start'],$w[count($w)-1]['end']]:[$today,$today];}
        return $out;
    }

    /** Whom the current person's level lets them see now. @return list<int>|null employee ids; null = everyone */
    private function office_days_under(){
        $level=$this->office_days_level();
        if($level==='all')return null;
        $me=$level==='team'?$this->current_employee():null;
        return $me?array_values(array_map('intval',$this->org_tree()->everyoneUnder((int)$me->id))):[];
    }

    /** The people this person may see, whose attendance is on, by name. @return object[] */
    private function office_days_scope(){
        $under=$this->office_days_under();
        if($under===[])return [];
        $under=$under===null?null:array_flip($under);
        return array_values(array_filter((array)$this->emps(),function($e)use($under){return ($under===null || isset($under[(int)$e->id])) && (!isset($e->attendance_enabled) || (int)$e->attendance_enabled===1);}));
    }

    /**
     * One run. Every read that fails ends it: a part of the people, or a day read as absent, would look like an answer.
     * @param array<string,mixed> $q office_days_request()
     * @return array<string,mixed> error ('' | nobody | week | long | many | type | read), and without one: weeks, people (all of them, in order), totals, types, counted_from (the day of
     *      the time left), as_of (the same, '' while it is today)
     */
    private function office_days_run(array $q,array $scope,array $teams){
        if($this->office_days_read_failed())return ['error'=>'read'];   // the people, their teams, the chart, the shifts' times
        $people=$q['team']===''?$scope:array_values(array_filter($scope,function($e)use($q,$teams){return in_array($q['team'],$teams[(int)$e->id]??[],true);}));
        if(!$people)return ['error'=>'nobody'];
        $today=current_time('Y-m-d');
        $weeks=OfficeDays::weeks($q['from'],$q['to'],$today,$this->working_days());
        if(!$weeks)return ['error'=>'week'];
        if(count($weeks)>OfficeDays::MAX_WEEKS)return ['error'=>'long'];
        $types=$this->schedule_office_types();
        if(!$types)return ['error'=>'type'];
        $first=$weeks[0]['start'];$from=substr($first,0,7).'-01';$to=$weeks[count($weeks)-1]['end'];   // from the 1st: a late day earlier in the month is the one let go
        /** Employee-days one run may read. */
        if(count($people)*(count($weeks)+4)*count($weeks[0]['days'])>(int)apply_filters('ews_office_days_max',150000))return ['error'=>'many'];
        $rows=[];
        try{
            $this->company_leave_dates($from,$to);
            $own=$this->sp_own_office_days();   // each person's own number of office days (Schedule planner)
            foreach(array_chunk($people,500) as $part)$this->shift_prime_people(array_map(function($e){return (int)$e->id;},$part));
            $by=[];foreach($people as $e)$by[(int)$e->id]=$e;
            foreach($this->report_days_each($people,$from,$to,false,5000) as $batch){
                $days=[];$before=[];$planned=[];
                foreach($batch as $r){
                    $id=(int)$r['employee_id'];$d=(string)$r['date'];
                    $kind=OfficeDays::kind($r,$types);$late=$kind===OfficeDays::CAME && $r['result']==='Late'?(int)$r['late_minutes']:null;
                    if($d<$first){if($late!==null)$before[$id][substr($d,0,7)]=true;}
                    else $days[$id][$d]=['kind'=>$kind,'late'=>$late,'off'=>$r['holiday']!==''];
                    if(!isset($planned[$id]) && ($r['sign_in']!=='' || !in_array($r['planned'],['','Not Set'],true)))$planned[$id]=$d;
                }
                foreach($days as $id=>$list){
                    $e=$by[$id];$mine=$own[$id]??null;
                    $joined=(string)($e->hire_date??'');
                    if($joined==='' || $joined==='0000-00-00')$joined=min(substr((string)$e->created_at,0,10),$planned[$id]??'9999-12-31');
                    $rows[]=OfficeDays::person($weeks,$list,['need'=>$mine??$q['need'],'weeks'=>$q['weeks'],'free'=>$q['free']],$before[$id]??[],$joined,$today)
                        +['id'=>$id,'name'=>(string)$e->name,'code'=>(string)$e->domain_name,'teams'=>$teams[$id]??[],'own'=>$mine];
                }
            }
        }catch(\RuntimeException $x){return ['error'=>'read'];}
        if($this->office_days_read_failed())return ['error'=>'read'];
        usort($rows,[OfficeDays::class,'order']);
        $end=$weeks[count($weeks)-1]['end'];$as_of=OfficeDays::asOf($end,$today);
        return ['error'=>'','weeks'=>$weeks,'people'=>$rows,'totals'=>OfficeDays::totals($rows),'types'=>$types,'as_of'=>$as_of<$today?$as_of:'','counted_from'=>$as_of];
    }

    /**
     * Whether a read of the plugin's own tables failed since this request began. Not last_error: the next query clears it, and what was read
     * before the run (the shifts' times, the people) is kept for the whole request, also when it came back empty from a failed read.
     * @param bool $saved count the saved results' own tables too: a run does not read them (3.31.221: making them can fail in the same request)
     */
    private function office_days_read_failed($saved=false){
        foreach((array)($GLOBALS['EZSQL_ERROR']??[]) as $x){
            $sql=(string)($x['query']??'');
            if(preg_match('/^[\s(]*(?:SELECT|SHOW)\b.*ews\\\\?_/is',$sql) && ($saved || strpos($sql,'ews_office_day_result')===false))return true;
        }
        return false;
    }

    /** @return array{0:object[],1:array<int,string[]>,2:string[]} the people, their teams, and the teams to choose from */
    private function office_days_people(){
        $scope=$this->office_days_scope();[$names,$by]=$this->report_teams_all();$mine=[];
        foreach($scope as $e)foreach($by[(int)$e->id]??[] as $t)$mine[$t]=true;
        return [$scope,$by,array_values(array_filter($names,function($t)use($mine){return isset($mine[$t]);}))];
    }

    /** The choices with the people to run them on; a team of nobody they may see is left out. @param array<string,mixed>|null $in @return array{0:array<string,mixed>,1:object[],2:array<int,string[]>,3:string[]} */
    private function office_days_choice(?array $in=null){
        $q=$this->office_days_request($in);
        [$scope,$teams,$options]=$this->office_days_people();
        if($q['team']!=='' && !in_array($q['team'],$options,true))$q['team']='';
        return [$q,$scope,$teams,$options];
    }

    /* ------------------------------------------------------------------ the page */

    /** This report's address with these choices. @param array<string,mixed> $q @param array<string,mixed> $more */
    private function office_days_url(array $q,array $more=[]){
        return add_query_arg(array_map('rawurlencode',array_map('strval',$more+['ews_view'=>'reports','report_type'=>'office-days','od_form'=>1,'od_from'=>$q['from'],'od_to'=>$q['to'],'od_team'=>$q['team'],'od_need'=>$q['need'],'od_weeks'=>$q['weeks'],'od_free'=>$q['free']?1:0])),$this->app_home_url());
    }

    private function office_days_content(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only: which saved result, and the message after an action
        $id=absint($_GET['od_saved']??0);
        $say=['done'=>sanitize_key($_GET['od_done']??''),'error'=>sanitize_key($_GET['od_error']??''),'name'=>is_string($_GET['od_name']??'')?mb_substr(sanitize_text_field(wp_unslash($_GET['od_name']??'')),0,60):''];
        $again=is_string($_GET['od_token']??'')?($_GET['od_token']??''):'';   // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- matched as a token on the next line
        if($say['error']!=='busy' || !preg_match('/^[a-f0-9-]{36}$/',$again))$again='';
        $list_page=max(1,absint($_GET['od_list']??1));
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $copy=null;$saved=null;$options=[];$save=null;
        $ask=$this->office_days_request();
        if($id){
            $c=$this->office_days_copy($id);
            if($c['error']===''){
                $q=$c['q']+$ask;$r=$c['r'];$open=$c['open'];$h=$c['copy'];
                $copy=['id'=>$id,'part'=>$c['part'],'name'=>(string)$h->name,'by'=>$this->office_days_by($h),'delete'=>$this->office_days_may_delete($h)];
            }else $say['error']=$c['error']==='read'?'copy_read':'gone';
        }
        if(!$copy){
            [$q,$scope,$teams,$options]=$this->office_days_choice();
            if($id)$q['run']=false;
            $open=$q['run']?$this->locations_not_enforced():[];
            $r=$q['run']?$this->office_days_run($q,$scope,$teams):null;
            $saved=$this->office_days_list($list_page);
            if($r && $r['error']==='' && $this->office_days_saving())$save=['token'=>$again!==''?$again:wp_generate_uuid4(),'print'=>$this->office_days_print($r)];
        }
        $tabs=[];
        if($this->can('ews_view_reports'))foreach($this->report_catalog() as $key=>$c)$tabs[$key]=['title'=>$c[0],'hint'=>$c[1],'url'=>add_query_arg(['ews_view'=>'reports','report_type'=>$key],$this->app_home_url())];
        $tabs['office-days']=$this->office_days_tab_link();
        $list=[];$pages=1;
        if($r && $r['error']===''){
            $list=array_values(array_filter($r['people'],function($p)use($q){return $q['show']==='all' || ($q['show']==='over'?$p['over']:$p['owes'])>0;}));
            $pages=max(1,(int)ceil(count($list)/50));$q['page']=min($q['page'],$pages);
            $r['found']=count($list);$list=array_slice($list,50*($q['page']-1),50);
        }
        $ranges=[];foreach($copy?[]:$this->office_days_ranges() as $n=>[$a,$b])$ranges[$n]=['from'=>$a,'to'=>$b,'url'=>$this->office_days_url(['from'=>$a,'to'=>$b]+$q)];
        $at=function($more)use($q,$copy){return ($copy?$this->office_days_copy_url($copy['id'],$more):$this->office_days_url($q,['od_run'=>1]+$more)).'#wfo-od-result';};
        $xlsx=$copy?['od_saved'=>(string)$copy['id']]:['od_form'=>'1','od_from'=>$q['from'],'od_to'=>$q['to'],'od_team'=>$q['team'],'od_need'=>(string)$q['need'],'od_weeks'=>(string)$q['weeks'],'od_free'=>$q['free']?'1':'0'];
        $urls=['page'=>function($n)use($q,$at){return $at(['od_show'=>$q['show'],'od_page'=>$n]);},'show'=>function($s)use($at){return $at(['od_show'=>$s]);},
            'list'=>function($n){return add_query_arg(['ews_view'=>'reports','report_type'=>'office-days','od_list'=>$n],$this->app_home_url()).'#wfo-od-saved';},
            'new'=>$copy?$this->office_days_url($q):'','post'=>admin_url('admin-post.php'),
            'xlsx'=>wp_nonce_url(add_query_arg(array_map('rawurlencode',['action'=>'ews_office_days_export']+$xlsx),admin_url('admin-post.php')),'ews_office_days_export')];
        wp_enqueue_script('workforce-one-office-days');
        return $this->render_template('app/report-office-days',['tabs'=>$tabs,'q'=>$q,'teams'=>$options,'ranges'=>$ranges,'r'=>$r,'list'=>$list,'pages'=>$pages,'urls'=>$urls,
            'open'=>$open,'level'=>$this->office_days_level(),'copy'=>$copy,'saved'=>$saved,'save'=>$save,'say'=>$say]);
    }

    /** The tab on the Reports page. @return array{title:string,hint:string,url:string} */
    private function office_days_tab_link(){
        return ['title'=>__('Office days','workforce-one'),'hint'=>__('Who owes office days, since when, and why. Choose a period and press Run.','workforce-one'),'url'=>add_query_arg(['ews_view'=>'reports','report_type'=>'office-days'],$this->app_home_url())];
    }

    /* ------------------------------------------------------------------ Excel */

    public function office_days_export(){
        if(!$this->office_days_allowed())wp_die('Access denied');
        check_admin_referer('ews_office_days_export');
        $id=absint($_GET['od_saved']??0);$note='';
        if($id){   // a saved result (3.31.221): the numbers of that day, for whom this person may see
            $c=$this->office_days_copy($id);
            $q=$c['q']??[];$r=$c['r']??['error'=>$c['error']];
            if($c['error']==='')$note=sprintf(' · %s, saved by %s on %s',$c['copy']->name,$c['copy']->saved_by_name,substr((string)$c['copy']->saved_at,0,10)).($c['part']?', only the people under the reader now':'');
        }else{
            $q=$this->office_days_request();
            [$scope,$teams]=$this->office_days_people();
            $r=$this->office_days_run($q,$scope,$teams);
        }
        if($r['error']!=='')wp_die(esc_html__('The export could not be completed. Please try again.','workforce-one'));
        $rows=[];$days=[];$t=$r['totals'];$why=['short'=>'Day missing','late'=>'Late','both'=>'Day missing, late',''=>''];
        foreach($r['people'] as $p){
            $rows[]=[$p['name'],$p['code'],implode(' · ',$p['teams']),$p['owes'],$p['over'],$p['since'],$p['due'],$why[$p['reason']],$p['came'],$p['asked'],$p['made'],$p['no_plan'],$p['own']===null?'':$p['own']];
            foreach($p['free'] as $f)$days[]=[$p['name'],$p['code'],'Late',$f['date'],$f['minutes'],'','First of the month, not counted',''];
            foreach($p['debts'] as $d)$days[]=[$p['name'],$p['code'],$d['reason']==='late'?'Late':'Day missing',$d['date'],$d['reason']==='late'?$d['minutes']:'',$d['due'],$d['paid']!==null?'Made up':($d['over']?'Overdue':'Owed'),(string)$d['paid']];
        }
        $from=$r['weeks'][0]['start'];$to=$r['weeks'][count($r['weeks'])-1]['end'];
        $xlsx=$this->report_xlsx_from_table(['title'=>'Office Days','definitions'=>false,'widths'=>array_merge([24,16,18],array_fill(0,10,13)),
            'subtitle'=>sprintf('%d office days a week · %d weeks to make a day up%s%s%s',$q['need'],$q['weeks'],$q['free']?' · the first late day of a month is not counted':'',$q['team']!==''?' · team: '.$q['team']:'',$r['as_of']!==''?' · overdue as of '.$r['as_of']:'').$note,
            'headers'=>['Employee','Employee ID','Team','Owes','Overdue','Since','Next Deadline','Reason','Came','Asked For','Made Up','Weeks Without a Plan','Own Number of Days'],'rows'=>$rows,
            'kpis'=>['Employees'=>$t['people'],'Owe Days'=>$t['owe'],'Overdue'=>$t['over'],'Days Made Up'=>$t['made']],
            'sheets'=>[['name'=>'Days','headers'=>['Employee','Employee ID','Reason','Date','Late (min)','Deadline','Status','Made Up in the Week of'],'rows'=>$days]]],'office_days',$from,$to);
        if(is_wp_error($xlsx))wp_die(esc_html($xlsx->get_error_message()));
        $this->audit('report_export','report',0,sprintf('Office days Excel · %s to %s · team: %s · %d days a week, %d weeks',$from,$to,$q['team']?:'all',$q['need'],$q['weeks']).$note);
        Download::send($xlsx,'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','office_days_'.$from.'_to_'.$to.'.xlsx');exit;
    }
}
