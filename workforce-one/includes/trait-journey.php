<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Employees\ProfileSummary;
use WorkforceOne\Journey\JourneyRules as Road;
use WorkforceOne\Journey\StarterList;
use WorkforceOne\Support\Picker;

/**
 * Employee journey, the first days (3.31.222, docs/tasks/employee-journey.md; since 3.31.224 the pages are docs/mockups/employee-leaving/, "the most
 * important first", and the leaving is on the same road: trait-journey-leave.php): someone new is put on the
 * road with a list of steps, each with whose it is and a day worked out from their first day. Everyone sees what is asked of them. The rules
 * are in src/Journey/JourneyRules.php, the tables in src/Journey/Data/, what happens by itself in trait-journey-tick.php.
 *
 * Off by default (ews_feature_journey): off, the switch is read from the options WordPress already loaded and nothing else. HR, IT and payroll
 * are groups: a department, people chosen by name, or both. A newcomer is on the road only, and counts nowhere, until HR adds them to Employees.
 * Behaviour: tests/e2e_journey.py; rules: tests/unit/JourneyTest.php.
 */
trait EWS_Journey_Trait {

    /** @var array<int,array<string,mixed>> user id => journey_me() */
    private $journey_me_memo=[];
    /** @var array<int,bool> user id => whether the page is theirs */
    private $journey_allowed_memo=[];
    /** @var array<string,list<int>>|null */
    private $journey_group_memo=null;
    /** @var array<int,list<array{0:string,1:string}>>|null employee id => put on the road, first day */
    private $journey_early=null;
    /** At most so many people on the road at once. */
    private static $journey_most=500;

    private function journey_store(){ return $this->services()->journey(); }

    /** On: the switch and its tables, both from the autoloaded options (no query), and not turned off by the plan (Licensing\FeatureLocks). */
    public function journey_on(){
        $all=wp_load_alloptions();
        return !empty($all['ews_feature_journey']) && !empty($all['ews_journey_made']) && !$this->license_feature_locked('journey');
    }

    /** For a settings page saved while this is off: its saved row stays as it was, and a site that never had one stores nothing. */
    public function journey_keep(array $new,$option,$key='journey'){
        if($this->journey_on())return $new;
        $saved=$this->option($option);
        unset($new[$key]);
        if(is_array($saved) && array_key_exists($key,$saved))$new[$key]=$saved[$key];
        return $new;
    }

    /* ------------------------------------------------------------------ the switch */

    /** Checked before anything is saved: turning it on makes the tables. @param array<string,mixed> $post @return bool|null null = not in the post */
    private function journey_features_validate(array $post){
        if(!isset($post['journey_present']) || $this->license_feature_locked('journey'))return null;   // locked by the plan: the stored choice stays
        $on=!empty($post['journey_enabled']);
        if($on && !$this->journey_on()){
            $lost=self::lost_tables();   // turned on again after they were lost: days before a first working day would count as absences (3.31.231)
            if(!$this->journey_store()->ensureSchema())$this->features_redirect(['features_error'=>'jr_table']);
            self::lost_tables_remade($lost);
        }
        return $on;
    }

    private function journey_features_save($on){
        if($on===null || $on===$this->journey_on() || $this->license_feature_locked('journey'))return;
        if($on)update_option('ews_journey_made',self::$journey_tables,true);
        update_option('ews_feature_journey',$on?1:0,true);
        if($on)$this->journey_schedule();
        else wp_clear_scheduled_hook('ews_journey_tick');
        $this->audit('journey_feature_update','settings',0,$on?'enabled':'disabled');
    }

    private function journey_features_view(){ return ['on'=>$this->journey_on(),'url'=>$this->journey_url(['j'=>'lists'])]; }

    /* ------------------------------------------------------------------ who */

    /** @return array<string,array{department:int,people:list<int>}> */
    private function journey_groups(){ return Road::groups($this->option('ews_journey_groups')); }

    /** The current person: their employee, whether they are HR here (also a WordPress administrator), their groups, whether they may say who is who. */
    private function journey_me(){
        $uid=get_current_user_id();
        if(isset($this->journey_me_memo[$uid]))return $this->journey_me_memo[$uid];
        $emp=$this->current_employee();$mine=[];
        if($emp)foreach($this->journey_groups() as $g=>$x)if(($x['department'] && (int)$emp->department_id===$x['department']) || in_array((int)$emp->id,$x['people'],true))$mine[]=$g;
        $admin=current_user_can('manage_options');
        return $this->journey_me_memo[$uid]=['user'=>$uid,'employee'=>$emp?(int)$emp->id:0,'name'=>$emp?(string)$emp->name:(string)wp_get_current_user()->display_name,
            'hr'=>$admin || in_array('hr',$mine,true),'groups'=>$mine,'setup'=>$uid && $this->can('ews_manage_roles'),'employees'=>$uid && $this->can('ews_manage_employees')];
    }

    /** Whether the page is theirs: HR, IT, payroll, whoever may set it up; the manager of someone on the road, and that person. */
    public function journey_view_allowed(){
        $uid=get_current_user_id();
        if(!$uid || !$this->journey_on())return false;
        if(isset($this->journey_allowed_memo[$uid]))return $this->journey_allowed_memo[$uid];
        $me=$this->journey_me();
        if($me['hr'] || $me['setup'] || $me['groups'])return $this->journey_allowed_memo[$uid]=true;
        if(!$me['employee'])return $this->journey_allowed_memo[$uid]=false;
        $roads=(array)$this->journey_store()->whose(self::$journey_most);
        $all=[];$linked=[];
        foreach($roads as $r){
            if((int)$r->employee_id===$me['employee']){
                if((string)$r->kind==='leave' && $r->shared_at===null)continue;   // their own leaving, and they were not told: nothing here says so
                return $this->journey_allowed_memo[$uid]=true;
            }
            if((int)$r->employee_id)$linked[]=(int)$r->employee_id;else $all[]=(int)$r->manager_employee_id;
        }
        if($linked)$all=array_merge($all,array_values($this->approval_supervisor_ids($linked)));
        $subs=$all?$this->journey_substitutes():[];
        $ok=in_array($me['employee'],$all,true);
        foreach($all as $m)$ok=$ok || ($subs[$m]??0)===$me['employee'];
        $ok=$ok || $this->journey_store()->toReview($uid,$me['employee']);   // what they finished for someone who is staying after all
        return $this->journey_allowed_memo[$uid]=$ok;
    }

    /** Who decides for a manager now (Substitutes): manager => substitute. @return array<int,int> */
    private function journey_substitutes(){
        if(!$this->substitutes_enabled())return [];
        $now=current_time('mysql');$out=[];
        foreach($this->services()->substituteStore()->active() as $s)if((string)$s->starts_at<=$now && (string)$s->ends_at>$now)$out[(int)$s->manager_employee_id]=(int)$s->substitute_employee_id;
        return $out;
    }

    /** The people of each group who can be told: active, with an account. @return array<string,list<int>> */
    private function journey_group_people(){
        if($this->journey_group_memo!==null)return $this->journey_group_memo;
        $groups=$this->journey_groups();$out=array_fill_keys(Road::GROUPS,[]);
        foreach($this->people_active_users() as $e)foreach($groups as $g=>$x)if(($x['department'] && (int)$e->department_id===$x['department']) || in_array((int)$e->id,$x['people'],true))$out[$g][]=(int)$e->id;
        return $this->journey_group_memo=$out;
    }

    /* ------------------------------------------------------------------ the people on the road */

    /** A read of these tables, or of the people in them, that failed in this request ($from: after so many errors): what was found is not all of it. */
    private function journey_read_failed(int $from=0){
        foreach(array_slice((array)($GLOBALS['EZSQL_ERROR']??[]),$from) as $x)if(preg_match('/^[\s(]*(?:SELECT|SHOW)\b.*ews\\\\?_/is',(string)($x['query']??'')))return true;
        return false;
    }

    /** The day it all counts from: the hiring date once they are in Employees, else the first day HR wrote; the last day of a leaving. @param object $r @param object|null $emp */
    private function journey_anchor($r,$emp){
        if((string)$r->kind==='leave')return (string)$r->anchor;
        return $this->journey_hired($emp)?:(string)$r->anchor;
    }

    /** Someone's hiring date, '' when it is not set. @param object|null $emp */
    private function journey_hired($emp){
        $d=$emp?(string)($emp->hire_date??''):'';
        return $d!=='0000-00-00' && Road::isDate($d)?$d:'';
    }

    /**
     * People on the road with their steps, whose each is now, and when it is due.
     * @param object[] $rows @return list<array<string,mixed>>|null null: something could not be read
     */
    private function journey_build(array $rows){
        if(!$rows)return [];
        $errors=count((array)($GLOBALS['EZSQL_ERROR']??[]));$this->journey_group_memo=null;
        $steps=$this->journey_store()->steps(array_map(function($r){return (int)$r->id;},$rows));
        if($steps===null)return null;
        $linked=array_values(array_filter(array_map(function($r){return (int)$r->employee_id;},$rows)));
        $managers=$linked?$this->approval_supervisor_ids($linked):[];$subs=$this->journey_substitutes();
        $ids=array_merge($linked,array_values($managers),array_map(function($r){return (int)$r->manager_employee_id;},$rows),array_values($subs));
        $people=$this->people_by_ids($ids);$all=$this->journey_group_people();$depts=$this->people_department_names();
        $today=current_time('Y-m-d');$days=$this->working_days();$anchors=[$today];
        foreach($rows as $r)$anchors[]=$this->journey_anchor($r,$people[(int)$r->employee_id]??null);
        $holidays=$this->leave_company_holidays(...Road::span(min($anchors),max($anchors)));
        if($this->journey_read_failed($errors))return null;   // people, groups or holidays missing: every day and name below would be wrong
        $ok=function($id)use($people){$p=$people[$id]??null;return $p && (int)$p->active===1 && (int)$p->wp_user_id>0;};
        $out=[];
        foreach($rows as $r){
            $kind=(string)$r->kind;$leave=$kind==='leave';$told=$leave && $r->shared_at!==null;
            $e=(int)$r->employee_id;$emp=$people[$e]??null;$here=!$emp || (int)$emp->active===1;$m=$e?(int)($managers[$e]??0):(int)$r->manager_employee_id;$sub=$m?($subs[$m]??0):0;
            if($sub===$e || !$ok($sub))$sub=0;
            $anchor=$this->journey_anchor($r,$emp);$floor=$anchor===(string)$r->anchor?(string)$r->floor_on:$today;   // the hiring date was changed on their profile: nothing of it is late today
            // Whoever is leaving is in none of the groups for it: another in HR has what is HR's.
            $groups=$leave?array_map(function($g)use($e){return array_values(array_diff($g,[$e]));},$all):$all;
            $facts=['held'=>$leave && !$told,'left'=>$leave && !$here,'groups'=>$groups,'manager'=>$m,'manager_ok'=>$ok($m),'substitute'=>$sub,'employee'=>$e,'employee_ok'=>$ok($e)];
            $dept=$emp?(int)$emp->department_id:(int)$r->department_id;
            $road=['id'=>(int)$r->id,'row'=>$r,'kind'=>$kind,'told'=>$told,'user'=>$emp?(int)$emp->wp_user_id:0,'name'=>$emp?(string)$emp->name:(string)$r->name,'job'=>trim($emp?(string)($emp->job_title??''):(string)$r->job_title),'dept_id'=>$dept,'dept'=>$depts[$dept]??'',
                'employee'=>$e,'here'=>$here,'last_day'=>$emp?(string)($emp->last_working_day??''):'','account'=>$ok($e),'manager'=>$m,'manager_name'=>isset($people[$m])?(string)$people[$m]->name:'','substitute'=>$sub,'substitute_name'=>$sub?(string)$people[$sub]->name:'',
                'anchor'=>$anchor,'status'=>(string)$r->status,'outcome'=>(string)$r->outcome,'station'=>Road::station($anchor,$today,$kind),'tone'=>(int)$r->id%5,
                'initials'=>ProfileSummary::initials($emp?(string)$emp->name:(string)$r->name)?:'·','url'=>$this->journey_url(['road'=>(int)$r->id]),'open'=>0,'done'=>0,'late'=>0,'steps'=>[]];
            foreach($steps[(int)$r->id]??[] as $s){
                $owes=Road::owes((string)$s->owner,$facts);
                // Who has not heard of it: by person. When it is in other hands altogether, its reminders begin again.
                $un=Road::untold($owes['to'],$s->told_at===null?null:(string)$s->told_at,(string)$s->told_to);$told=$s->told_at!==null && !$un['fresh'];
                $due=Road::due($anchor,(int)$s->day_offset,max($floor,(string)$s->floor_on),$days,$holidays);
                $x=['id'=>(int)$s->id,'road'=>(int)$r->id,'title'=>$this->journey_step_title($s),'held'=>$owes['why']==='not_told','leave'=>$leave,'owner'=>(string)$s->owner,'offset'=>(int)$s->day_offset,'system'=>(string)$s->sys_key,
                    'state'=>(string)$s->state,'due'=>$due,'when'=>Road::when($due,$today),'owes'=>$owes,'done_by'=>(int)$s->done_by,'done_name'=>(string)$s->done_name,
                    'done_at'=>(string)$s->done_at,'note'=>(string)$s->note,'nudged'=>(string)$s->nudged_on===$today,'told'=>$told,'told_today'=>$told && substr((string)$s->told_at,0,10)===$today,'told_was'=>[(string)$s->told_to,$s->told_at===null?null:(string)$s->told_at],
                    'untold'=>$s->told_at===null || $un['new'],'un'=>$un,'asked_by'=>$s->told_at===null?(int)$s->asked_by:0,'reminded_was'=>[$s->reminded_due===null?null:(string)$s->reminded_due,(int)$s->reminded_stage],
                    'stage'=>Road::stage($due,$today,$told && $s->reminded_due!==null?(string)$s->reminded_due:null,(int)$s->reminded_stage,$days,$holidays)];
                if($x['state']==='open'){$road['open']++;if($x['when']==='late')$road['late']++;}elseif($x['state']!=='skipped')$road['done']++;
                $road['steps'][]=$x;
            }
            usort($road['steps'],function($a,$b){return [$a['due'],$a['id']]<=>[$b['due'],$b['id']];});
            $out[]=$road;
        }
        return $out;
    }

    /** One of them as the current person may see them, or null: not theirs. @param array<string,mixed> $road @return array<string,mixed>|null */
    private function journey_for_me(array $road){
        $me=$this->journey_me();
        $roles=Road::roles($me,['manager'=>$road['manager'],'substitute'=>$road['substitute'],'employee'=>$road['employee'],'kind'=>$road['kind'],'told'=>$road['told'],'user'=>$road['user']]);
        $hr=in_array('hr',$roles,true);$leave=$road['kind']==='leave';   // HR of this person: never of oneself when it is a leaving
        // Taken back: HR's only, and of the others, whoever finished a step of it sees that one, to put it back. Never the person themselves.
        $back=$leave && $road['status']==='cancelled' && in_array($road['outcome'],['stayed','back'],true);
        if($back && !$hr && !Road::self($me,['employee'=>$road['employee'],'user'=>$road['user']]))$roles=['doer'];
        elseif(!$roles || ($leave && $road['status']==='cancelled' && !$hr))return null;
        $open=$road['status']==='open';$steps=[];$road['review']=false;
        foreach($road['steps'] as $s){
            if($roles===['doer']?!in_array($s['state'],['done','reviewed'],true) || $s['system']!=='' || $s['done_by']!==$me['user']:!Road::sees($roles,$s['owner'],$s['owes'],$me['employee']))continue;
            $s['review']=$back && $s['state']==='done' && $s['system']==='';$road['review']=$road['review'] || $s['review'];
            // Asked of me: by name, or HR's while I am HR (also an administrator without an employee record).
            $s['mine']=$s['state']==='open' && (($me['employee'] && in_array($me['employee'],$s['owes']['to'],true)) || ($hr && $s['owes']['as']==='hr'));
            $s['tick']=$open && $s['state']==='open' && Road::ticks($roles,$s['system'],$s['owes'],$me['employee']);
            $s['undo']=$s['state']!=='open' && $road['status']!=='cancelled' && ($leave?$open || !$road['here']:$road['here']) && Road::undoes($roles,$s['system'],$s['done_by'],$me['user']);
            $steps[]=$s;
        }
        if(!$steps && !array_intersect($roles,['hr','manager','employee']))return null;
        $road['full']=(bool)array_intersect($roles,['hr','manager']);   // HR and the manager see every step, the log, and why one is not needed
        if(!$road['full']){
            $road['open']=$road['done']=$road['late']=0;   // the others: their own steps, in numbers too
            foreach($steps as &$s){
                if($s['state']==='skipped')$s['note']='';
                if($s['state']==='open'){$road['open']++;if($s['when']==='late')$road['late']++;}elseif($s['state']!=='skipped')$road['done']++;
            }
            unset($s);
        }
        if($roles===['doer'] && !$road['review'])return null;   // all of theirs looked at
        return ['roles'=>$roles,'hr'=>$hr,'steps'=>$steps]+$road;
    }

    /** One by its number, as the current person may see it. @return array<string,mixed>|null null: not there, not theirs, or not read */
    private function journey_road(int $id){
        $r=$this->journey_store()->get($id);
        $b=$r?$this->journey_build([$r]):null;
        return $b?$this->journey_for_me($b[0]):null;
    }

    /* ------------------------------------------------------------------ the page */

    /** @param array<string,mixed> $args */
    private function journey_url(array $args=[]){ return add_query_arg($args,add_query_arg('ews_view','journey',$this->app_home_url())); }

    /** Add employee, filled with what the road knows. */
    private function journey_add_url(int $id){ return add_query_arg('journey',$id,$this->app_view_url('employees')).'#wfo-emps-road'; }

    private function journey_day($d){ return date_i18n('D j M',strtotime((string)$d)); }

    /** The title of a step; what the plugin adds by itself is in the language of whoever reads it. @param object $s */
    private function journey_step_title($s){
        if((string)$s->sys_key==='add_employee')return __('Add them to Employees','workforce-one');
        return (string)$s->sys_key==='archive'?__('Archive them in Employees','workforce-one'):(string)$s->title;
    }

    /** @return array<string,string> */
    private function journey_owner_names($kind='join'){
        return ['hr'=>__('HR','workforce-one'),'manager'=>__('Their manager','workforce-one'),'it'=>__('IT','workforce-one'),'payroll'=>__('Payroll','workforce-one'),'employee'=>$kind==='leave'?__('The person leaving','workforce-one'):__('The new colleague','workforce-one')];
    }

    /** Why a step is HR's though the list gives it to someone else. */
    private function journey_why($s){
        $o=$this->journey_owner_names($s['leave']?'leave':'join')[$s['owner']]??'';
        switch($s['owes']['why']){
            /* translators: %s: IT, payroll or the person leaving */
            case 'not_told': return sprintf(__('For %s, once they have been told. Until then HR has it.','workforce-one'),$o);
            case 'left': return __('They have left, so HR has it.','workforce-one');
            case 'group': /* translators: %s: IT or payroll */ return sprintf(__('Nobody is chosen for %s yet, so HR has it.','workforce-one'),$o);
            case 'no_manager': return __('They have no manager yet, so HR has it.','workforce-one');
            case 'manager': return __('Their manager left or has no app account, so HR has it.','workforce-one');
            case 'no_account': return __('They have no app account yet, so HR has it.','workforce-one');
            case 'not_added': return __('They are not in Employees yet, so HR has it.','workforce-one');
        }
        return '';
    }

    /** "2 working days before", "On the first day", … */
    private function journey_offset_text(int $n,$kind='join'){
        if($n===0)return $kind==='leave'?__('On the last day','workforce-one'):__('On the first day','workforce-one');
        /* translators: %d: how many working days */
        return $n<0?sprintf(_n('%d working day before','%d working days before',-$n,'workforce-one'),-$n):sprintf(_n('%d working day after','%d working days after',$n,'workforce-one'),$n);
    }

    /** What happened, said once at the top. @return array{type:string,text:string}|null */
    private function journey_notice(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the message after saving
        $d=sanitize_key($_GET['j_done']??'');$e=sanitize_key($_GET['j_error']??'');
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $done=['opened'=>__('On the road. Everyone who has a step will be told in a few minutes.','workforce-one'),'already'=>__('This was saved already.','workforce-one'),'ticked'=>__('Done.','workforce-one'),
            'all'=>__('Done. That was the last step.','workforce-one'),'undone'=>__('Open again.','workforce-one'),'skipped'=>__('Marked as not needed.','workforce-one'),'added'=>__('The step was added.','workforce-one'),
            'day'=>__('The first day was changed, and every open step moved with it.','workforce-one'),'details'=>__('Their details were changed.','workforce-one'),'details_steps'=>__('Their details were changed, and the steps of their new department were added.','workforce-one'),'declined'=>__('Taken off the road. Nobody is asked for anything about them any more.','workforce-one'),
            'unlinked'=>__('Taken back: they are not in Employees yet.','workforce-one'),'reopened'=>__('Back on the road.','workforce-one'),'linked'=>__('They are in Employees now.','workforce-one'),'reminded'=>__('Reminded.','workforce-one'),
            'leaving'=>__('The steps of the leaving are open.','workforce-one'),'told'=>__('Done. Everyone who has a step will hear of it in a few minutes.','workforce-one'),'stays'=>__('They are staying. Nobody is asked for anything any more.','workforce-one'),
            'last_day'=>__('The last day was changed, and every open step moved with it.','workforce-one'),'archived'=>__('Archived. They can no longer open the app.','workforce-one'),'reviewed'=>__('Noted.','workforce-one'),'saved'=>__('Saved.','workforce-one'),'deleted'=>__('Deleted.','workforce-one')];
        $errors=['gone'=>__('This was not found, or it is not yours to see.','workforce-one'),'read'=>__('It could not be read right now. Please try again.','workforce-one'),'save'=>__('It could not be saved. Nothing was changed. Please try again.','workforce-one'),
            'changed'=>__('Someone changed this in the meantime. Look at it again, then try once more.','workforce-one'),'name'=>__('Write their name.','workforce-one'),'title'=>__('Write the step.','workforce-one'),
            'date'=>__('Choose a first day between a month ago and a year from now.','workforce-one'),'department'=>__('Choose a department from the list.','workforce-one'),'manager'=>__('Choose the manager from the list.','workforce-one'),
            'employee'=>__('Choose the employee from the list.','workforce-one'),'has_day'=>__('This employee has a hiring date already. Leave the day empty, or change the date on their profile first.','workforce-one'),'far'=>__('This employee\'s hiring date is more than a month ago, or over a year away. Check it on their profile, or that this is them.','workforce-one'),'on_road'=>__('This employee is on the road already.','workforce-one'),'when'=>__('Write how many working days, from 0 to 60.','workforce-one'),
            'owner'=>__('Choose who does it.','workforce-one'),'reason'=>__('Write why it is not needed.','workforce-one'),'same'=>__('The same step is there already.','workforce-one'),'full'=>__('There is no room for more. Delete or finish something first.','workforce-one'),
            'no_hr'=>__('First say who HR is, under Lists and people: steps without anyone go to them.','workforce-one'),'no_list'=>__('First write the list of steps, under Lists and people.','workforce-one'),
            'self'=>__('Nobody writes their own last day. Someone else in HR, or an administrator, does it.','workforce-one'),'no_hr_left'=>__('There is nobody else in HR to take the steps. Add someone under Lists and people first.','workforce-one'),
            'leaving'=>__('A last day is written for this employee already.','workforce-one'),'last'=>__('Choose a last day between a month ago and a year from now, and not before they were hired.','workforce-one'),'early'=>__('Their last day has not come yet. Change it first if they are leaving earlier.','workforce-one'),
            'nudged'=>__('They were reminded today already.','workforce-one'),'nobody'=>__('Nobody can be told about it: whoever has it has no app account.','workforce-one'),'employees_only'=>__('Only whoever manages employees can do this.','workforce-one'),
            'not_picked'=>__('Someone you typed was not found: choose them from the list. The rest was saved.','workforce-one')];
        if(isset($done[$d]))return ['type'=>'ok','text'=>$done[$d]];
        return isset($errors[$e])?['type'=>'error','text'=>$errors[$e]]:null;
    }

    private function journey_content(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show
        $id=absint($_GET['road']??0);$j=sanitize_key($_GET['j']??'');
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        wp_enqueue_style('workforce-one-journey');
        $me=$this->journey_me();
        $base=['me'=>$me,'notice'=>$this->journey_notice(),'post_url'=>admin_url('admin-post.php'),'home_url'=>$this->journey_url(),'lists_url'=>$this->journey_url(['j'=>'lists']),'past_url'=>$this->journey_url(['j'=>'past']),
            'owners'=>$this->journey_owner_names(),'owner_of'=>function($s,$key){return $this->journey_owner_names($s['leave']?'leave':'join')[$key]??'';},'day'=>function($d){return $this->journey_day($d);},'why'=>function($s){return $this->journey_why($s);},'today'=>current_time('Y-m-d')];
        if($j==='lists' && ($me['hr'] || $me['setup']))return $this->journey_lists_page($base);
        if($j==='past' && $me['hr'])return $this->journey_past_page($base);
        if(($j==='new' || $j==='bye') && $me['hr'])return $this->journey_write_page($base,$j==='bye');
        if($id){
            $road=$this->journey_road($id);
            if(!$road){$base['notice']=['type'=>'error','text'=>$this->journey_read_failed()?__('It could not be read right now. Please try again.','workforce-one'):__('This was not found, or it is not yours to see.','workforce-one')];}
            elseif($road['roles']===['employee'])return $this->journey_own_page($base,$road);
            else return $this->journey_person_page($base,$road);
        }
        return $this->journey_home_page($base);
    }

    /** The one thing to do now, everyone on the road, and what is asked of whoever looks. */
    private function journey_home_page(array $base){
        $me=$base['me'];$rows=$this->journey_store()->open(self::$journey_most);
        // And the leavings that were taken back while a finished step of them is still to be looked at: HR all of them, the others what they finished.
        if($rows!==null)$rows=array_merge($rows,(array)$this->journey_store()->toReview($me['hr']?0:$me['user'],$me['employee']));
        $built=$rows===null?null:$this->journey_build($rows);
        if($built===null){$base['notice']=['type'=>'error','text'=>__('It could not be read right now. Please try again.','workforce-one')];$built=[];}
        $people=[];$mine=[];$others=[];$own=[];$where=[];$next=null;
        foreach($built as $b){
            $r=$this->journey_for_me($b);
            if(!$r)continue;
            if($r['status']!=='open' && !$r['review'])continue;   // taken back, and all of it looked at
            if($r['roles']===['employee'])$own[$r['kind']]=$r;
            $n=$this->journey_next($r);$key=[$n['rank'],$n['due'],$r['id']];
            if(!$next || $key<$next[0])$next=[$key,$n];
            $people[]=['road'=>$r,'chip'=>$this->journey_chip($r)];
            if($r['status']!=='open')continue;   // nothing of it is asked of anyone any more
            foreach($r['steps'] as $s){
                if($s['state']!=='open')continue;
                $s['who']=['name'=>$r['name'],'url'=>$r['url'],'anchor'=>$r['anchor'],'job'=>$r['job'],'own'=>$r['employee'] && $r['employee']===$me['employee']];
                $wait=$s['held'] && $s['when']!=='late' && $s['when']!=='today';   // of a leaving: not HR's to do yet, it waits for "They have been told"
                if(!$wait && $s['mine'])$mine[]=$s;elseif(!$wait && $r['full'] && $s['when']!=='later')$others[]=$s;
                if($r['hr']){$k=$s['owes']['as'];$where[$k]=$where[$k]??['open'=>0,'late'=>0];$where[$k]['open']++;if($s['when']==='late')$where[$k]['late']++;}
            }
        }
        $by=function($a,$b){return [$a['due'],$a['who']['name'],$a['id']]<=>[$b['due'],$b['who']['name'],$b['id']];};
        usort($mine,$by);usort($others,$by);
        usort($people,function($a,$b){return [$a['road']['anchor'],$a['road']['id']]<=>[$b['road']['anchor'],$b['road']['id']];});
        // Someone who is only on the road themselves: their own days.
        if($own && count($own)===count($people) && !$me['hr'] && !$me['groups'] && !$me['setup'])return $this->journey_own_page($base,$own['leave']??$own['join'],isset($own['leave'],$own['join'])?$own['join']:null);
        $groups=$me['hr'] || $me['setup']?$this->journey_group_people():[];$lists=[];
        if($me['hr'])foreach(Road::KINDS as $k)$lists[$k]=$this->journey_store()->lists($k);
        return $this->render_template('app/journey',$base+['add_link'=>$me['employees'] && $me['hr']?function($s){return $this->journey_add_url((int)$s['road']);}:null,'next'=>$next?$next[1]:null,'people'=>$people,'mine'=>$mine,'others'=>$others,'where'=>$where,
            'new_url'=>$this->journey_url(['j'=>'new']),'bye_url'=>$this->journey_url(['j'=>'bye']),
            'missing'=>['hr'=>($me['hr'] || $me['setup']) && empty($groups['hr']),'list'=>$me['hr'] && !array_filter($lists,function($l){return $l!==[];})]]);
    }

    /** What stands beside a name in the list: ok | ask | late and its words. @return array{0:string,1:string} */
    private function journey_chip(array $r){
        $today=current_time('Y-m-d');
        if($r['review'])return ['ask',__('To look at','workforce-one')];
        if($r['kind']==='leave' && $r['hr'] && $r['here'] && $today>$r['anchor'])return ['late',__('Not archived','workforce-one')];
        if($r['kind']==='leave' && $r['full'] && !$r['told'])return ['ask',__('Not told yet','workforce-one')];
        /* translators: %d: steps */
        if($r['late'])return ['late',sprintf(_n('%d late','%d late',$r['late'],'workforce-one'),$r['late'])];
        $n=$r['open']+$r['done'];
        /* translators: 1: steps done, 2: steps in all */
        return ['ok',$n?sprintf(__('%1$d of %2$d done','workforce-one'),$r['done'],$n):__('On time','workforce-one')];
    }

    /** Someone's own first days, or their leaving once they were told. @param array<string,mixed>|null $other their first days, when both go on */
    private function journey_own_page(array $base,array $road,?array $other=null){
        return $this->render_template('app/journey-mine',['owners'=>$this->journey_owner_names($road['kind'])]+$base+['road'=>$road,'other_url'=>$other?$other['url']:'','money'=>$this->journey_money($road)]);
    }

    /** A page of its own to write someone new, or a last day (HR). */
    private function journey_write_page(array $base,$bye){
        $today=$base['today'];$groups=$this->journey_group_people();$list=$this->journey_store()->lists($bye?'leave':'join');
        if($list===null)$base['notice']=['type'=>'error','text'=>__('It could not be read right now. Please try again.','workforce-one')];
        return $this->render_template('app/journey-write',$base+['bye'=>$bye,'typed'=>$this->journey_typed($bye?'leave':'open'),'token'=>wp_generate_uuid4(),'departments'=>$this->people_department_names(),'people'=>$this->journey_people_list(),
            'min'=>Road::addDays($today,-31),'max'=>Road::addDays($today,366),'first'=>Road::shift($today,$bye?10:5,$this->working_days(),[]),
            'missing'=>['hr'=>empty($groups['hr']),'list'=>$list===[]],'write_url'=>$this->journey_url(['j'=>'lists']+($bye?['k'=>'leave']:[]))]);
    }

    /** "Name · #id" of everyone active, for the pick lists. @return list<string> */
    private function journey_people_list(){ return array_map(function($e){return Picker::label((string)$e->name,(int)$e->id);},(array)$this->people_active_list()); }

    private function journey_person_page(array $base,array $road){
        $log=[];$leave=$road['kind']==='leave';
        if($road['full']){
            $labels=$this->journey_log_labels($road['kind']);$names=[];$fields=['name'=>__('Name','workforce-one'),'job_title'=>__('Job title','workforce-one'),'department_id'=>__('Department','workforce-one'),'manager_employee_id'=>__('Their manager','workforce-one')];
            $titles=[];
            if($leave)foreach($road['steps'] as $s)$titles['#'.$s['id']]=$s['title'];   // of a leaving the audit log has the step's number, not its words
            foreach($this->services()->auditReads()->byEntity('journey',$road['id'],100) as $l){
                $u=(int)$l->user_id;
                if(!isset($names[$u])){$w=$u?get_userdata($u):null;$names[$u]=$w?(string)$w->display_name:__('The plugin','workforce-one');}
                $d=(string)$l->details;
                if($leave && (string)$l->action==='journey_updated' && $d!=='')$l->action='journey_reviewed';   // the log's own word is the same, on purpose
                $log[]=['what'=>$labels[(string)$l->action]??(string)$l->action,'details'=>(string)$l->action==='journey_details_changed'?strtr($d,$fields):($titles[$d]??$d),'by'=>$names[$u],'at'=>date_i18n('j M, g:i a',strtotime((string)$l->created_at))];
            }
        }
        $hr=$road['hr'];$open=$road['status']==='open';$linked=(bool)$road['employee'];$can=$base['me']['employees'];$new=$hr && $open && !$leave && !$linked;
        $typed=$new?$this->journey_typed('details'):[];$ask=isset($_GET['ask']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only asks once more before the button that archives
        return $this->render_template('app/journey-person',['owners'=>$this->journey_owner_names($road['kind'])]+$base+['road'=>$road,'next'=>$this->journey_next($road,$ask),'money'=>$this->journey_money($road),'team'=>$this->journey_team($road),'log'=>$log,'typed'=>($typed['road']??0)===$road['id']?$typed:[],'may'=>[
            'day'=>$hr && $open && ($leave?$road['here']:!$linked || $can),'details'=>$new,'add'=>$hr && $open,'skip'=>$hr && $open,'decline'=>$new,'link'=>$new && $can,'reopen'=>$hr && $road['outcome']==='declined','stay'=>$hr && $open && $leave && $road['here'],'told'=>$hr && $open && $leave && !$road['told'],
            'unlink'=>$hr && $open && !$leave && $linked && $can && (bool)array_filter($road['steps'],function($s){return $s['system']==='add_employee';})],
            'add_link'=>$new && $can?function()use($road){return $this->journey_add_url($road['id']);}:null,'people'=>$new?$this->journey_people_list():[],'departments'=>$new?$this->people_department_names():[],
            'staff_url'=>$can?admin_url('admin.php?page=ews31-employees'):'','min'=>Road::addDays($base['today'],-31),'max'=>Road::addDays($base['today'],366),'keep'=>Road::KEEP_MONTHS]);
    }

    /** @return array<string,string> */
    private function journey_log_labels($kind='join'){
        $leave=['journey_opened'=>__('Last day written','workforce-one'),'journey_updated'=>__('They were told','workforce-one'),'journey_day_changed'=>__('Last day changed','workforce-one'),'journey_declined'=>__('They are staying','workforce-one'),'journey_left'=>__('Active again in Employees','workforce-one'),'journey_reviewed'=>__('Looked at after the leaving was taken back','workforce-one')];
        return ($kind==='leave'?$leave:[])+['journey_opened'=>__('Put on the road','workforce-one'),'journey_step_done'=>__('Done','workforce-one'),'journey_step_undone'=>__('Opened again','workforce-one'),'journey_step_skipped'=>__('Not needed','workforce-one'),
            'journey_step_added'=>__('Step added','workforce-one'),'journey_day_changed'=>__('First day changed','workforce-one'),'journey_details_changed'=>__('Details changed','workforce-one'),'journey_declined'=>__('They declined','workforce-one'),'journey_reopened'=>__('Back on the road','workforce-one'),
            'journey_linked'=>__('Added to Employees','workforce-one'),'journey_unlinked'=>__('Not them after all','workforce-one'),'journey_done'=>__('Everything is done','workforce-one'),'journey_reminded'=>__('Reminded','workforce-one'),'journey_left'=>__('Left before the end','workforce-one')];
    }

    private function journey_past_page(array $base){
        $rows=$this->journey_store()->closed(100);$list=[];
        if($rows===null)$base['notice']=['type'=>'error','text'=>__('It could not be read right now. Please try again.','workforce-one')];
        $people=$this->people_by_ids(array_map(function($r){return (int)$r->employee_id;},(array)$rows));
        $me=$base['me'];
        foreach((array)$rows as $r){
            $e=$people[(int)$r->employee_id]??null;$leave=(string)$r->kind==='leave';
            if($leave && Road::self($me,['employee'=>(int)$r->employee_id,'user'=>$e?(int)$e->wp_user_id:0]))continue;   // their own is never here
            $list[]=['name'=>$e?(string)$e->name:(string)$r->name,'job'=>$e?(string)($e->job_title??''):(string)$r->job_title,'url'=>$this->journey_url(['road'=>(int)$r->id]),'at'=>$this->journey_day($r->closed_at),
                'how'=>$this->journey_how($r,$leave)];
        }
        return $this->render_template('app/journey-past',$base+['list'=>$list,'keep'=>Road::KEEP_MONTHS]);
    }

    /** How a road ended. @param object $r */
    private function journey_how($r,$leave){
        if((string)$r->status==='done')return $leave?__('Left the company','workforce-one'):__('Everything is done','workforce-one');
        switch((string)$r->outcome){
            case 'declined': return __('Declined','workforce-one');
            case 'stayed': return __('Stayed','workforce-one');
            case 'back': return __('Active again in Employees','workforce-one');
        }
        return __('Left before the end','workforce-one');
    }

    /** The kind of list a page or a form is about. */
    private function journey_kind($v){ return sanitize_key((string)$v)==='leave'?'leave':'join'; }

    private function journey_lists_page(array $base){
        $kind=$this->journey_kind(wp_unslash($_GET['k']??'')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a view, cleaned in journey_kind()
        $rows=$this->journey_store()->lists($kind);$depts=$this->people_department_names();
        if($rows===null)$base['notice']=['type'=>'error','text'=>__('It could not be read right now. Please try again.','workforce-one')];
        $by=[0=>[]];
        foreach((array)$rows as $r)$by[(int)$r->department_id][]=['id'=>(int)$r->id,'rev'=>(int)$r->rev,'title'=>(string)$r->title,'owner'=>(string)$r->owner,'offset'=>(int)$r->day_offset,'when'=>$this->journey_offset_text((int)$r->day_offset,$kind),'department'=>(int)$r->department_id];
        $groups=$this->journey_groups();$can=$this->journey_group_people();$ids=array_merge(...array_map(function($g){return $g['people'];},array_values($groups)));
        $people=$this->people_by_ids($ids);$who=[];
        foreach($groups as $g=>$x)$who[$g]=['department'=>$x['department'],'count'=>count($can[$g]),'people'=>array_map(function($id)use($people){$p=$people[$id]??null;
            return ['id'=>$id,'name'=>$p?(string)$p->name:'#'.$id,'off'=>!$p || !(int)$p->active || !(int)$p->wp_user_id];},$x['people'])];
        return $this->render_template('app/journey-lists',['owners'=>$this->journey_owner_names($kind)]+$base+['kind'=>$kind,'kind_urls'=>['join'=>$base['lists_url'],'leave'=>add_query_arg('k','leave',$base['lists_url'])],'lists'=>$by,'read'=>$rows!==null,'departments'=>$depts,'who'=>$who,'people'=>$base['me']['setup']?$this->journey_people_list():[],'add_when'=>$this->journey_offset_text(Road::ADD_OFFSET)]);
    }

    /** On the Dashboard: what is asked of this person about someone's first or last days, or about their own. '' while off or with nothing due. */
    private function journey_home_card(){
        if(!$this->journey_view_allowed()){
            // Their last step ended the road, and the page is not theirs any more: the message is here.
            $say=$this->journey_on() && isset($_GET['j_done'])?$this->journey_notice():null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the message after saving
            if(!$say)return '';
            wp_enqueue_style('workforce-one-journey');
            return '<div class="wfo-jr"><p class="jr-notice is-ok" role="status">'.esc_html($say['text']).'</p></div>';
        }
        $me=$this->journey_me();
        if(!$me['employee'])return '';
        $built=$this->journey_build((array)$this->journey_store()->open(self::$journey_most));$n=['own'=>0,'due'=>0,'late'=>0];$own=null;$leave=false;
        foreach((array)$built as $b){
            $r=$this->journey_for_me($b);
            if(!$r)continue;
            $self=$r['employee'] && $r['employee']===$me['employee'];
            if($self)$own=$r;
            foreach($r['steps'] as $s)if($s['mine'] && in_array($me['employee'],$s['owes']['to'],true)){
                if($self && $s['owner']==='employee')$n['own']++;elseif($s['when']==='late')$n['late']++;elseif($s['when']==='today')$n['due']++;else continue;
                $leave=$leave || $r['kind']==='leave';
            }
        }
        if(!array_sum($n))return '';
        wp_enqueue_style('workforce-one-journey');
        return $this->render_template('app/journey-card',['n'=>$n,'leave'=>$leave,'url'=>$this->journey_url(),'own_url'=>$own?$own['url']:'']);
    }

    /* ------------------------------------------------------------------ actions */

    private function journey_guard($action,$id=0){
        if(!$this->journey_on() || !is_user_logged_in())wp_die('Access denied','',['response'=>403]);
        check_admin_referer('ews_journey_'.$action.($id?'_'.$id:''));
        return $this->journey_me();
    }

    /** @param array<string,mixed> $args */
    private function journey_go(array $args,$hash=''){ wp_safe_redirect($this->journey_url($args).$hash);exit; }

    private function journey_text($key,$max){
        $v=wp_unslash($_POST[$key]??''); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- called after journey_guard(); cleaned on the next line
        return Road::line(is_string($v)?sanitize_text_field($v):'',$max);
    }

    /** An employee chosen from a pick list, or whose whole name was typed while nobody else has it: their id, 0 = left empty, -1 = not found. */
    private function journey_picked($key){
        $typed=$this->journey_text($key,200);$id=Picker::parse($typed);
        if($typed==='' || !preg_match('/[^\d\s#·]/u',$typed))return $id>0 && !$this->people_active_id($id)?-1:$id;   // empty, or a number alone
        return Road::chosen($typed,$id,(array)$this->people_active_list());
    }

    /** What was typed for someone new, kept a few minutes when it could not be saved, so that nothing is written twice. Never in the address: it is a person's name. */
    private function journey_typed($form,?array $set=null){
        $key='ews_jr_typed_'.$form.'_'.get_current_user_id();
        if($set!==null){set_transient($key,$set,10*MINUTE_IN_SECONDS);return $set;}
        $t=get_transient($key);
        if(is_array($t))delete_transient($key);
        return is_array($t)?$t:[];
    }

    /** The step and its person as the current person may see them; anyone else is sent back. @return array{0:array<string,mixed>,1:array<string,mixed>} the road, the step */
    private function journey_step_asked($action){
        $id=absint($_POST['step']??0); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked on the next line
        $this->journey_guard($action,$id);
        $s=$this->journey_store()->step($id);
        $road=$s?$this->journey_road((int)$s->journey_id):null;
        foreach($road['steps']??[] as $x)if($x['id']===$id)return [$road,$x];
        $this->journey_go(['j_error'=>$this->journey_read_failed()?'read':'gone']);
    }

    /** Back to where the button was. @param array<string,mixed> $road @param array<string,mixed> $say */
    private function journey_back(array $road,array $say){
        $home=sanitize_key($_POST['from']??'')==='home'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- called after journey_guard()
        $this->journey_go(($home?[]:['road'=>$road['id']])+$say);
    }

    /** Puts someone new on the road, or someone who is in Employees already. */
    public function journey_open_action(){
        $me=$this->journey_guard('open');
        if(!$me['hr'])wp_die('Access denied','',['response'=>403]);
        $token=$this->journey_text('token',36);$store=$this->journey_store();$today=current_time('Y-m-d');
        $fail=function($e){
            $t=['form'=>isset($_POST['employee_ref'])?'known':'new'];
            foreach(['name'=>Road::NAME,'first_day'=>10,'job_title'=>Road::NAME,'manager_ref'=>200,'employee_ref'=>200] as $k=>$n)$t[$k]=$this->journey_text($k,$n);
            $this->journey_typed('open',$t+['department_id'=>absint($_POST['department_id']??0)]);
            $this->journey_go(['j'=>'new','j_error'=>$e]);
        };
        if(!preg_match('/^[a-f0-9-]{36}$/',$token))$fail('save');
        $again=function()use($store,$token,$me){$o=$store->byToken($token);if($o && (int)$o->created_by===$me['user'])$this->journey_go(['road'=>(int)$o->id,'j_done'=>'already']);};
        $again();
        if(empty($this->journey_group_people()['hr']))$fail($this->journey_read_failed()?'read':'no_hr');
        $day=$this->journey_text('first_day',10);$emp=null;$e=0;
        if(isset($_POST['employee_ref'])){
            $e=$this->journey_picked('employee_ref');
            $emp=$e>0?($this->people_by_ids([$e],true)[$e]??null):null;
            if(!$emp)$fail('employee');
            if($store->openFor('join',$e))$fail('on_road');
            // Their hiring date is the day it all counts from; another one typed here would be ignored without a word.
            $h=$this->journey_hired($emp);
            if($h!==''){if($day!=='' && $day!==$h)$fail('has_day');if(!Road::dayOk($h,$today))$fail('far');$day=$h;}
        }
        if(!Road::dayOk($day,$today))$fail('date');
        $name=$emp?(string)$emp->name:$this->journey_text('name',Road::NAME);
        if($name==='')$fail('name');
        $dept=$emp?(int)$emp->department_id:absint($_POST['department_id']??0);
        if(!$emp && $dept && !isset($this->people_department_names()[$dept]))$fail('department');
        $manager=$emp?0:$this->journey_picked('manager_ref');
        if($manager<0)$fail('manager');
        $rows=$store->lists('join');$open=$store->open(self::$journey_most);
        if($rows===null || $open===null)$fail('read');
        if(count($open)>=self::$journey_most)$fail('full');
        $steps=[];
        foreach($rows as $r)if(!(int)$r->department_id || (int)$r->department_id===$dept)$steps[]=['title'=>(string)$r->title,'owner'=>(string)$r->owner,'day_offset'=>(int)$r->day_offset,'system'=>''];
        if(!$steps)$fail('no_list');
        if(!$emp)$steps[]=['title'=>'Add to Employees','owner'=>'hr','day_offset'=>Road::ADD_OFFSET,'system'=>'add_employee'];
        $id=$store->create(['submit_token'=>$token,'kind'=>'join','employee_id'=>$emp?$e:null,'open_key'=>$emp?'join:'.$e:null,'name'=>mb_substr($name,0,190),'job_title'=>$emp?mb_substr((string)($emp->job_title??''),0,190):$this->journey_text('job_title',Road::NAME),
            'department_id'=>$dept,'manager_employee_id'=>$manager,'anchor'=>$day,'floor_on'=>$today,'created_by'=>$me['user'],'created_at'=>current_time('mysql')],$steps);
        if(!$id){$again();$fail($emp && $store->openFor('join',$e)?'on_road':'save');}
        // No name here: the audit log stays after someone who declined is deleted.
        $this->audit('journey_opened','journey',$id,$day.' · '.count($steps));
        $this->journey_go(['road'=>$id,'j_done'=>'opened']);
    }

    public function journey_tick_action(){
        [$road,$s]=$this->journey_step_asked('tick');$me=$this->journey_me();
        if($s['state']!=='open')$this->journey_back($road,['j_done'=>'already']);
        if(!$s['tick'])wp_die('Access denied','',['response'=>403]);
        if(!$this->journey_store()->closeStep($s['id'],'done',$me['user'],mb_substr($me['name'],0,190),'',current_time('mysql')))$this->journey_back($road,['j_error'=>'changed']);
        $this->audit('journey_step_done','journey',$road['id'],$this->journey_logged($s));
        $all=$this->journey_finish($road);
        $this->journey_back($road,['j_done'=>$all?'all':'ticked']);
    }

    /** A step in the audit log, which others read too: of a leaving its number only. */
    private function journey_logged(array $s){ return $s['leave']?'#'.$s['id']:$s['title']; }

    /** Closes the road when that was the last step. @param array<string,mixed> $road */
    private function journey_finish(array $road){
        if(!Road::complete(0,(bool)$road['employee'],$road['kind']==='leave'?'':$road['anchor'],current_time('Y-m-d')) || !$this->journey_store()->finish($road['id'],current_time('mysql')))return false;
        $this->audit('journey_done','journey',$road['id']);
        return true;
    }

    public function journey_undo_action(){
        [$road,$s]=$this->journey_step_asked('undo');
        if($s['state']==='open')$this->journey_back($road,['j_done'=>'already']);
        if(!$s['undo'])wp_die('Access denied','',['response'=>403]);
        if(!$this->journey_store()->openStep($s['id'],$road['employee']?$road['kind'].':'.$road['employee']:'',$this->journey_me()['user']))$this->journey_back($road,['j_error'=>'changed']);
        $this->audit('journey_step_undone','journey',$road['id'],$this->journey_logged($s));
        $this->journey_back($road,['j_done'=>'undone']);
    }

    /** A step this person does not need, with the reason. */
    public function journey_skip_action(){
        [$me,$road]=$this->journey_hr_road('skip',true,'');$id=absint($_POST['step']??0);$s=null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in journey_hr_road()
        foreach($road['steps'] as $x)if($x['id']===$id && $x['system']==='' && $x['state']==='open')$s=$x;
        if(!$s)$this->journey_back($road,['j_error'=>'changed']);
        $why=$this->journey_text('reason',Road::REASON);
        if($why==='')$this->journey_back($road,['j_error'=>'reason']);
        if(!$this->journey_store()->closeStep($s['id'],'skipped',$me['user'],mb_substr($me['name'],0,190),$why,current_time('mysql')))$this->journey_back($road,['j_error'=>'changed']);
        $this->audit('journey_step_skipped','journey',$road['id'],$this->journey_logged($s));
        $all=$this->journey_finish($road);
        $this->journey_back($road,['j_done'=>$all?'all':'skipped']);
    }

    /**
     * What HR does to one person: the road as they see it, open; anyone else is refused.
     * @param string $kind join | leave, '' = either
     * @return array{0:array<string,mixed>,1:array<string,mixed>} me, the road
     */
    private function journey_hr_road($action,$open=true,$kind='join'){
        $id=absint($_POST['road']??0); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked on the next line
        $me=$this->journey_guard($action,$id);
        if(!$me['hr'])wp_die('Access denied','',['response'=>403]);
        $road=$this->journey_road($id);
        if(!$road)$this->journey_go(['j_error'=>$this->journey_read_failed()?'read':'gone']);
        if(!in_array('hr',$road['roles'],true) || ($kind!=='' && $road['kind']!==$kind))wp_die('Access denied','',['response'=>403]);   // also HR, about their own leaving
        if($open && $road['status']!=='open')$this->journey_go(['road'=>$id,'j_error'=>'changed']);
        return [$me,$road];
    }

    /** What is typed for a step: the title, whose, and when. @return array{title:string,owner:string,day_offset:int}|string the error */
    private function journey_step_input(){
        $title=$this->journey_text('title',Road::TITLE);$owner=$this->journey_text('owner',10);
        $n=Road::offset($this->journey_text('days',4),$this->journey_text('side',6));
        if($title==='')return 'title';
        if(!in_array($owner,Road::OWNERS,true))return 'owner';
        return $n===null?'when':['title'=>$title,'owner'=>$owner,'day_offset'=>$n];
    }

    public function journey_add_action(){
        [,$road]=$this->journey_hr_road('add',true,'');
        $s=$this->journey_step_input();
        if(is_string($s))$this->journey_go(['road'=>$road['id'],'j_error'=>$s]);
        if(count($road['steps'])>=Road::MAX_STEPS*2)$this->journey_go(['road'=>$road['id'],'j_error'=>'full']);
        if(!$this->journey_store()->addStep($road['id'],$s+['floor_on'=>current_time('Y-m-d'),'asked_by'=>get_current_user_id()]))$this->journey_go(['road'=>$road['id'],'j_error'=>$this->journey_same($road,$s)?'same':'save']);
        $this->audit('journey_step_added','journey',$road['id'],$road['kind']==='leave'?'':$s['title']);
        $this->journey_go(['road'=>$road['id'],'j_done'=>'added']);
    }

    /** @param array<string,mixed> $road @param array<string,mixed> $s */
    private function journey_same(array $road,array $s){
        foreach($road['steps'] as $x)if($x['state']==='open' && $x['title']===$s['title'] && $x['owner']===$s['owner'])return true;
        return false;
    }

    /** Their first or last day moved: every open step moves with it. */
    public function journey_day_action(){
        [$me,$road]=$this->journey_hr_road('day',true,'');$id=$road['id'];$day=$this->journey_text('first_day',10);$today=current_time('Y-m-d');$leave=$road['kind']==='leave';
        if($leave){
            if(!Road::lastDayOk($day,$today,$this->journey_hired($this->people_by_ids([$road['employee']])[$road['employee']]??null)))$this->journey_go(['road'=>$id,'j_error'=>'last']);
        }elseif($road['employee'] && !$me['employees'])$this->journey_go(['road'=>$id,'j_error'=>'employees_only']);
        if(!$leave && !Road::dayOk($day,$today))$this->journey_go(['road'=>$id,'j_error'=>'date']);
        if($day===$road['anchor'])$this->journey_go(['road'=>$id,'j_done'=>'already']);
        if(absint($_POST['rev']??0)!==(int)$road['row']->rev)$this->journey_go(['road'=>$id,'j_error'=>'changed']); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in journey_hr_road()
        // In Employees, the hiring date is the day it counts from: written there first. Without the second write the job brings the road after it.
        if(!$leave && $road['employee'] && $this->services()->employeeDetails()->save($road['employee'],['hire_date'=>$day],$this->journey_latest_day())!==null)$this->journey_go(['road'=>$id,'j_error'=>'save']);
        $set=function()use($id,$road,$day,$today,$me){return $this->journey_store()->setDay($id,(int)$road['row']->rev,$day,$today,$me['user']);};
        // A last day is only the plan. Once they are archived it is the one in Employees: looked at under the lock the archiving takes.
        $saved=$leave?$this->journey_one_at_a_time($road['employee'],function()use($road,$set){return $this->journey_is_active($road['employee']) && $set();},false):$set();
        if(!$saved && ($leave || !$road['employee']))$this->journey_go(['road'=>$id,'j_error'=>'changed']);
        $this->audit('journey_day_changed','journey',$id,$leave?'':$road['anchor'].' → '.$day);
        $this->journey_go(['road'=>$id,'j_done'=>$leave?'last_day':'day']);
    }

    /** The name, the job title, the department or the manager of someone who is not in Employees yet. After that, it is their profile. */
    public function journey_details_action(){
        [$me,$road]=$this->journey_hr_road('details');$id=$road['id'];$r=$road['row'];
        $go=function(array $say)use($id){$this->journey_go(['road'=>$id]+$say);};
        if($road['employee'])$go(['j_error'=>'changed']);
        $new=['name'=>$this->journey_text('name',Road::NAME),'job_title'=>$this->journey_text('job_title',Road::NAME),'department_id'=>absint($_POST['department_id']??0)];
        $ref=$this->journey_text('manager_ref',200);
        // What was typed stays when it has to be corrected; not over somebody else's change (below).
        $fail=function($e)use($go,$new,$ref,$id){$this->journey_typed('details',['road'=>$id,'manager_ref'=>$ref]+$new);$go(['j_error'=>$e]);};
        if($new['name']==='')$fail('name');
        // One left as it was stays, also when they have left since: only a new choice has to be on the list.
        if($new['department_id'] && $new['department_id']!==(int)$r->department_id && !isset($this->people_department_names()[$new['department_id']]))$fail('department');
        $was=(int)$r->manager_employee_id;
        $new['manager_employee_id']=$was && Road::line($ref,200)===Road::line(Picker::label($road['manager_name'],$was),200)?$was:$this->journey_picked('manager_ref');
        if($new['manager_employee_id']<0)$fail('manager');
        $changed=[];
        foreach($new as $k=>$v)if((string)$v!==(string)$r->$k)$changed[]=$k;
        if(!$changed)$go(['j_done'=>'already']);
        // Another department: its own steps are added, with the change or not at all. Those there already stay: someone may have begun them.
        $more=[];
        if(in_array('department_id',$changed,true) && $new['department_id']){
            $rows=$this->journey_store()->lists('join');
            if($rows===null)$fail('read');
            foreach($rows as $x){
                $there=(int)$x->department_id!==$new['department_id'];
                foreach($road['steps'] as $s)$there=$there || ($s['title']===(string)$x->title && $s['owner']===(string)$x->owner && $s['offset']===(int)$x->day_offset);
                if(!$there)$more[]=['title'=>(string)$x->title,'owner'=>(string)$x->owner,'day_offset'=>(int)$x->day_offset];
            }
        }
        $done=$this->journey_store()->setDetails($id,absint($_POST['rev']??0),$new,$more,current_time('Y-m-d'),$me['user']);
        if($done===null)$fail('save');
        if(!$done)$go(['j_error'=>'changed']);
        $this->audit('journey_details_changed','journey',$id,implode(', ',$changed));   // which, never what: the audit log stays after them
        $go(['j_done'=>$more?'details_steps':'details']);
    }

    /** They will not come after all. */
    public function journey_decline_action(){
        [$me,$road]=$this->journey_hr_road('decline');
        if($road['employee'])$this->journey_go(['road'=>$road['id'],'j_error'=>'changed']);
        if(!$this->journey_store()->close($road['id'],'cancelled','declined',$this->journey_text('reason',Road::REASON),$me['user'],current_time('mysql')))$this->journey_go(['road'=>$road['id'],'j_error'=>'changed']);
        $this->audit('journey_declined','journey',$road['id']);
        $this->journey_go(['road'=>$road['id'],'j_done'=>'declined']);
    }

    public function journey_reopen_action(){
        [$me,$road]=$this->journey_hr_road('reopen',false);
        if(!$this->journey_store()->reopen($road['id'],current_time('Y-m-d'),$me['user']))$this->journey_go(['road'=>$road['id'],'j_error'=>'changed']);
        $this->audit('journey_reopened','journey',$road['id']);
        $this->journey_go(['road'=>$road['id'],'j_done'=>'reopened']);
    }

    /** They were added to Employees another way: say who it is. */
    public function journey_link_action(){
        [$me,$road]=$this->journey_hr_road('link');
        if(!$me['employees'])$this->journey_go(['road'=>$road['id'],'j_error'=>'employees_only']);
        $e=$this->journey_picked('employee_ref');
        if($e<1)$this->journey_go(['road'=>$road['id'],'j_error'=>'employee']);
        if($this->journey_store()->openFor('join',$e))$this->journey_go(['road'=>$road['id'],'j_error'=>'on_road']);
        $h=$this->journey_hired($this->people_by_ids([$e])[$e]??null);
        if($h!=='' && !Road::dayOk($h,current_time('Y-m-d')))$this->journey_go(['road'=>$road['id'],'j_error'=>'far']);
        $this->journey_go(['road'=>$road['id']]+($this->journey_link_to($road['id'],$e)?['j_done'=>'linked']:['j_error'=>'changed']));
    }

    private function journey_link_to(int $id,int $employee){
        $me=$this->journey_me();
        if(!$this->journey_store()->link($id,$employee,'join:'.$employee,$me['user'],mb_substr($me['name'],0,190),current_time('mysql')))return false;
        $this->audit('journey_linked','journey',$id,'#'.$employee);
        $road=$this->journey_road($id);
        if($road && !$road['open'])$this->journey_finish($road);
        return true;
    }

    /** The wrong person was chosen: the road is of someone who is not in Employees yet, as before. Nothing changes in Employees. */
    public function journey_unlink_action(){
        [$me,$road]=$this->journey_hr_road('unlink');
        if(!$me['employees'])$this->journey_go(['road'=>$road['id'],'j_error'=>'employees_only']);
        if(!$this->journey_store()->unlink($road['id']))$this->journey_go(['road'=>$road['id'],'j_error'=>'changed']);
        $this->audit('journey_unlinked','journey',$road['id'],'#'.$road['employee']);
        $this->journey_go(['road'=>$road['id'],'j_done'=>'unlinked']);
    }

    /** Asks whoever has a step, once a day for each. */
    public function journey_remind_action(){
        [$road,$s]=$this->journey_step_asked('remind');
        if(!$road['full'] || $s['mine'] || $s['state']!=='open' || $road['status']!=='open')wp_die('Access denied','',['response'=>403]);
        $r=$this->journey_ask($road,$s);
        if($r==='')$this->audit('journey_reminded','journey',$road['id'],$this->journey_logged($s));
        $this->journey_back($road,$r===''?['j_done'=>'reminded']:['j_error'=>$r]);
    }

    /* ------------------------------------------------------------------ the list, and who is who */

    /** Writes, changes or deletes a line of the list. People already on the road keep the steps they have. */
    public function journey_list_action(){
        $me=$this->journey_guard('list');
        if(!$me['hr'])wp_die('Access denied','',['response'=>403]);
        $store=$this->journey_store();$op=sanitize_key($_POST['op']??'');$id=absint($_POST['line']??0);$rev=absint($_POST['rev']??0);
        $kind=$this->journey_kind(wp_unslash($_POST['k']??'')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in journey_kind()
        $go=function(array $say)use($kind){$this->journey_go(['j'=>'lists']+($kind==='leave'?['k'=>$kind]:[])+$say);};
        if($op==='delete'){
            if(!$store->listDelete($id,$rev))$go(['j_error'=>'changed']);
            $this->audit('journey_list_update','settings',0,'deleted #'.$id);$go(['j_done'=>'deleted']);
        }
        $s=$this->journey_step_input();
        if(is_string($s))$go(['j_error'=>$s]);
        $dept=absint($_POST['department_id']??0);
        if($dept && !isset($this->people_department_names()[$dept]))$go(['j_error'=>'department']);
        $s['department_id']=$dept;
        if($op==='save')$ok=$store->listSave($id,$rev,$s);
        else{
            $rows=$store->lists($kind);
            if($rows===null)$go(['j_error'=>'read']);
            $n=0;
            foreach($rows as $r)if((int)$r->department_id===$dept){$n++;if((string)$r->title===$s['title'] && (string)$r->owner===$s['owner'] && (int)$r->day_offset===$s['day_offset'])$go(['j_error'=>'same']);}
            if($n>=Road::MAX_STEPS)$go(['j_error'=>'full']);
            $ok=$store->listAdd($kind,[$s]);
        }
        if(!$ok)$go(['j_error'=>$op==='save'?'changed':'save']);
        $this->audit('journey_list_update','settings',0,($op==='save'?'changed #'.$id.': ':'added: ').$s['title'].' · '.$s['owner'].' · '.$s['day_offset']);
        $go(['j_done'=>'saved']);
    }

    /** The suggested list, only while there is none. */
    public function journey_starter_action(){
        $me=$this->journey_guard('starter');
        if(!$me['hr'])wp_die('Access denied','',['response'=>403]);
        $kind=$this->journey_kind(wp_unslash($_POST['k']??'')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in journey_kind()
        $ok=$this->ews_with_lock('journey_starter',function()use($kind){
            $store=$this->journey_store();$rows=$store->lists($kind);
            if($rows===null)return false;
            return $rows || $store->listAdd($kind,array_map(function($r){return $r+['department_id'=>0];},$kind==='leave'?StarterList::leave():StarterList::join()));
        },false);
        if($ok)$this->audit('journey_list_update','settings',0,'the suggested list');
        $this->journey_go(['j'=>'lists']+($kind==='leave'?['k'=>$kind]:[])+($ok?['j_done'=>'saved']:['j_error'=>'save']));
    }

    /** Who HR, IT and payroll are. */
    public function journey_groups_action(){
        $me=$this->journey_guard('groups');
        if(!$me['setup'])wp_die('Access denied','',['response'=>403]);
        $depts=$this->people_department_names();$post=map_deep(wp_unslash($_POST),'sanitize_text_field');$bad=false;$add=[];
        foreach(Road::GROUPS as $g){
            $add[$g]=$this->journey_picked($g.'_add');
            if($add[$g]<0)$bad=true;
        }
        $done=$this->ews_with_lock('journey_groups',function()use($post,$add,$depts){
            wp_cache_delete('alloptions','options');
            $now=$this->journey_groups();$new=$now;
            foreach(Road::GROUPS as $g){
                $d=absint($post[$g.'_department']??0);
                if(!$d || isset($depts[$d]))$new[$g]['department']=$d;
                $off=array_map('absint',(array)($post[$g.'_off']??[]));
                $new[$g]['people']=array_values(array_diff($now[$g]['people'],$off));
                if($add[$g]>0)$new[$g]['people'][]=$add[$g];
            }
            $new=Road::groups($new);
            if($new!==$now){
                update_option('ews_journey_groups',$new,true);
                $t=[];
                foreach($new as $g=>$x)if($x!==$now[$g])$t[]=$g.': '.($x['department']?'department '.($depts[$x['department']]??'#'.$x['department']):'no department').', '.count($x['people']).' by name (#'.implode(', #',$x['people']?:['none']).')';
                $this->audit('journey_groups_update','role',0,implode('; ',$t));
            }
            return true;
        },false);
        $this->journey_go(['j'=>'lists']+(!$done?['j_error'=>'save']:($bad?['j_error'=>'not_picked']:['j_done'=>'saved'])),'#wfo-jr-who');
    }

    /* ------------------------------------------------------------------ Employees */

    /**
     * Whether a day is between the day someone was put on the road and their first day: they are in Employees ahead of it so that their manager can plan
     * their first week, and a day planned before it is no absence, whoever planned it. Read from the road, never from the hiring date alone: an old
     * employee whose hiring date is written later (a trainee made official, someone hired again) keeps every absence. Only on a site that had the
     * journey on at some time (no query on any other), and it stays so after it is turned off: numbers of the past do not change with a switch.
     */
    private function journey_not_started($employee_id,$date){
        if($this->journey_early===null){
            $this->journey_early=[];$all=wp_load_alloptions();
            foreach(empty($all['ews_journey_made'])?[]:(array)$this->journey_store()->early() as $r)$this->journey_early[(int)$r->employee_id][]=[(string)$r->since,(string)$r->first_day];
        }
        foreach($this->journey_early[(int)$employee_id]??[] as [$since,$first])if((string)$date>=$since && (string)$date<$first)return true;
        return false;
    }

    /** The latest first day that can be written: a hiring date ahead of today, only for someone on the road before it. */
    private function journey_latest_day(){ return Road::addDays(current_time('Y-m-d'),366); }

    /** For the profile: the latest hiring date for this employee; '' = today, as for everyone. */
    private function journey_hire_latest(int $employee){
        return $this->journey_on() && $this->journey_store()->openFor('join',$employee)?$this->journey_latest_day():'';
    }

    /** The person on the road that "Add employee" was opened for, still open and not added yet; null for anyone else. */
    private function journey_to_add($id){
        if(!$id || !$this->journey_on() || !$this->journey_me()['hr'])return null;
        $r=$this->journey_store()->get((int)$id);
        return $r && (string)$r->status==='open' && !(int)$r->employee_id?$r:null;
    }

    /** What the road knows of them, for the Add employee form. @return array<string,mixed>|null */
    private function journey_add_form(){
        $r=$this->journey_to_add(absint($_GET['journey']??0)); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only fills a form
        if(!$r)return null;
        $m=(int)$r->manager_employee_id?($this->people_by_ids([(int)$r->manager_employee_id],true)[(int)$r->manager_employee_id]??null):null;
        $d=(int)$r->department_id;$names=$this->people_department_names();
        return ['id'=>(int)$r->id,'name'=>(string)$r->name,'job'=>(string)$r->job_title,'department'=>isset($names[$d])?$d:0,'department_name'=>$names[$d]??'','manager'=>$m?(int)$m->id:0,'manager_name'=>$m?(string)$m->name:'','day'=>(string)$r->anchor,'day_text'=>$this->journey_day($r->anchor),
            'back'=>$this->journey_url(['road'=>(int)$r->id])];
    }

    /** After Add employee: the road is theirs. @return string where to go, '' = as always */
    private function journey_added($r,int $employee){
        if(!$r || !$employee)return '';
        return $this->journey_url(['road'=>(int)$r->id]+($this->journey_link_to((int)$r->id,$employee)?['j_done'=>'linked']:['j_error'=>'changed']));
    }
}
