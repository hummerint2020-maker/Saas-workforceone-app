<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Journey\JourneyRules as Road;

/**
 * Employee journey, the leaving (3.31.224, docs/tasks/employee-journey-leaving.md; mockup docs/mockups/employee-leaving/): HR writes a last day and the
 * list of the leaving opens. Until HR says that the person was told, only HR and their manager know of it: the steps of IT, payroll and the person wait
 * with HR. Nobody handles their own leaving. The last day is a plan of the road only: no attendance, no pay and no account changes with it. HR presses
 * the archiving, which is the one of Employees (trait-employee-admin.php), with its permission; nothing is archived by itself.
 * Behaviour: tests/e2e_journey_leave.py.
 */
trait EWS_Journey_Leave_Trait {

    /** The version of the journey's tables, kept in ews_journey_made (0 = never made). 2: 3.31.224, for sites that had it on before. */
    private static $journey_tables=2;

    /** A site that turned it on before 3.31.224: the columns of that version, once. When it fails it is tried again later, and the journey stays on. */
    private function journey_tables_ready(){
        if((int)$this->option('ews_journey_made')>=self::$journey_tables || get_transient('ews_journey_tables_wait'))return;
        $this->ews_with_lock('journey_tables',function(){
            wp_cache_delete('alloptions','options');
            if((int)$this->option('ews_journey_made')>=self::$journey_tables)return;
            $lost=self::lost_tables();
            if($this->journey_store()->ensureSchema()){update_option('ews_journey_made',self::$journey_tables,true);self::lost_tables_remade($lost);}
            else set_transient('ews_journey_tables_wait',1,10*MINUTE_IN_SECONDS);
        },null,0);
    }

    /* ------------------------------------------------------------------ the one thing to do now */

    /**
     * What a person on the road asks of whoever looks, now: one thing, or that nothing is waiting.
     * @param array<string,mixed> $road journey_for_me() @param bool $ask the archiving was pressed and is asked again
     * @return array{tone:string,title:string,text:string,do:string,step:array<string,mixed>|null,road:array<string,mixed>,rank:int,due:string}
     *         do: '' | ask | archive | told | tick | add | remind | open; rank: the lowest comes first
     */
    private function journey_next(array $road,$ask=false){
        $today=current_time('Y-m-d');$name=strtok($road['name'],' ')?:$road['name'];$leave=$road['kind']==='leave';$hr=in_array('hr',$road['roles'],true);
        $say=function($tone,$rank,$title,$text,$do='',$s=null)use($road){return ['tone'=>$tone,'title'=>$title,'text'=>$text,'do'=>$do,'step'=>$s,'road'=>$road,'rank'=>$rank,'due'=>$s['due']??$road['anchor']];};
        $archive=null;$first=null;
        foreach($road['steps'] as $s){
            if($s['state']!=='open')continue;
            if($s['system']==='archive'){$archive=$s;continue;}
            if($s['held'] && $s['when']!=='late' && $s['when']!=='today')continue;   // waits for "They have been told"
            // Whoever is not HR: what is theirs. HR: what is due first, whoever has it.
            if(!$first && ($hr || $s['mine']))$first=$s;
        }
        if($road['review']){
            $n=count(array_filter($road['steps'],function($s){return $s['review'];}));
            return $say('ask',2,
                /* translators: %s: a first name */
                sprintf($road['outcome']==='back'?__('%s is active again','workforce-one'):__('%s is staying','workforce-one'),$name),
                /* translators: %d: how many steps */
                sprintf(_n('%d step was finished before that. See whether it has to be put back.','%d steps were finished before that. See whether they have to be put back.',$n,'workforce-one'),$n).($road['told']?'':' '.__('They were not told yet, so do not speak to them about it.','workforce-one')),'open');
        }
        if($road['status']!=='open')return $say('ok',9,'','');
        if($leave && $hr && $archive){
            $may=$this->journey_me()['employees'];
            /* translators: %s: a first name */
            if($ask && $may && $today>=$road['anchor'])return $say('bad',0,sprintf(__('Archive %s?','workforce-one'),$name),
                /* translators: %s: a day */
                sprintf(__('They leave the app at once and cannot come back in. Payroll pays them up to %s. Press it after they have signed out.','workforce-one'),$this->journey_day($road['anchor'])),'archive');
            $who=$may?'':' '.__('Whoever manages employees archives them.','workforce-one');
            /* translators: %s: a first name */
            if($today>$road['anchor'])return $say('bad',0,sprintf(__('The last day of %s has passed','workforce-one'),$name),__('They are not archived yet, and can still open the app.','workforce-one').$who,$may?'ask':'');
            /* translators: %s: a first name */
            if(!$road['told'])return $say('ask',1,sprintf(__('Has %s been told?','workforce-one'),$name),__('They do not know yet. Only HR and their manager do.','workforce-one'),'told');
            /* translators: %s: a first name */
            if($today===$road['anchor'])return $say('ask',1,sprintf(__('Today is the last day of %s','workforce-one'),$name),__('Archive them after they have signed out.','workforce-one').$who,$may?'ask':'');
        }
        // Archived before anyone said so: the steps that wait are asked of nobody but HR until this is pressed.
        if($leave && $hr && !$road['here'] && !$road['told'])return $say('ask',1,
            /* translators: %s: a first name */
            sprintf(__('%s has left. Give the others their steps?','workforce-one'),$name),__('IT and payroll were not asked yet: nobody has said that the person was told.','workforce-one'),'told');
        $quiet=$leave && !$road['told'] && !$hr?' '.__('They were not told yet, so do not speak to them about it.','workforce-one'):'';
        if($first){
            $late=$first['when']==='late';$now=$late || $first['when']==='today';
            /* translators: %s: a day */
            $when=$late?sprintf(__('Late, was due %s','workforce-one'),$this->journey_day($first['due'])):($now?__('Today','workforce-one'):sprintf(__('By %s','workforce-one'),$this->journey_day($first['due'])));
            $with=$first['mine']?'':' · '.($this->journey_owner_names($road['kind'])[$first['owes']['as']]??'');
            if($first['mine'] && ($now || !$hr)){
                if($first['system']==='add_employee')return $say($late?'bad':'ask',$late?2:3,$first['title'],$road['name'].' · '.$when,$this->journey_me()['employees']?'add':'',$first);
                return $say($late?'bad':'ask',$late?2:($now?3:5),$first['title'],$road['name'].' · '.$when.$quiet,'tick',$first);
            }
            if($now)return $say($late?'bad':'ask',$late?2:4,$first['title'],$road['name'].' · '.$when.$with,$first['nudged']?'':'remind',$first);
            /* translators: 1: a step, 2: when, such as "By Wed 6 Jan" */
            return $say('ok',7,$leave && !$road['here']?sprintf(/* translators: %s: a first name */ __('%s has left, and there are steps to finish','workforce-one'),$name):__('Everything is on time','workforce-one'),sprintf(__('Next: %1$s. %2$s','workforce-one'),$first['title'],$when.$with));
        }
        return $say('ok',8,__('Nothing is waiting for you now.','workforce-one'),trim(($road['full'] || $road['open']?'':__('Your part is done.','workforce-one')).$quiet));
    }

    /* ------------------------------------------------------------------ money, and who reports to them */

    /** What HR, payroll and the person themselves (once told) see: the advance that is left and the leave balances. Read only. @return array{rows:list<array{0:string,1:string}>,note:string}|null */
    private function journey_money(array $road){
        if($road['kind']!=='leave' || $road['status']==='cancelled' || !array_intersect($road['roles'],['hr','payroll','employee']) || ($road['roles']===['employee'] && !$road['told']))return null;
        $rows=[];$note='';$e=$road['employee'];
        if($this->advances_enabled()){
            $rows[]=[__('Salary advance still to be paid back','workforce-one'),$this->advance_money($this->advance_left_for($e))];
            $wait=$this->advance_unpaid_for($e);
            if($wait>0){
                $rows[]=[__('Advance approved and not paid yet','workforce-one'),$this->advance_money($wait)];
                if($road['here'] && $road['roles']!==['employee'])$note=__('An advance can no longer be paid once they are archived.','workforce-one');
            }
        }
        foreach($this->leave_balances_left($e) as $b)
            /* translators: 1: a leave type, 2: the year */
            $rows[]=[sprintf(__('%1$s left in %2$s','workforce-one'),$b['name'],current_time('Y')),
                /* translators: %s: how many days */
                sprintf(_n('%s day','%s days',(int)ceil($b['left']),'workforce-one'),number_format_i18n($b['left'],$b['left']==floor($b['left'])?0:1))];
        return $rows?['rows'=>$rows,'note'=>$note]:null;
    }

    /** How many people have them as their manager, for HR. */
    private function journey_team(array $road){
        return $road['kind']==='leave' && $road['status']==='open' && in_array('hr',$road['roles'],true)?count($this->org_tree()->reportsOf($road['employee'])):0;
    }

    /* ------------------------------------------------------------------ actions */

    /** Writes a last day: the steps of the leaving open. Nothing of it changes in Employees. */
    public function journey_leave_action(){
        $me=$this->journey_guard('leave');
        if(!$me['hr'])wp_die('Access denied','',['response'=>403]);
        $token=$this->journey_text('token',36);$store=$this->journey_store();$today=current_time('Y-m-d');$told=!empty($_POST['told']); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in journey_guard()
        $fail=function($e)use($told){
            $this->journey_typed('leave',['employee_ref'=>$this->journey_text('employee_ref',200),'last_day'=>$this->journey_text('last_day',10),'told'=>$told]);
            $this->journey_go(['j'=>'bye','j_error'=>$e]);
        };
        if(!preg_match('/^[a-f0-9-]{36}$/',$token))$fail('save');
        $again=function()use($store,$token,$me){$o=$store->byToken($token);if($o && (int)$o->created_by===$me['user'])$this->journey_go(['road'=>(int)$o->id,'j_done'=>'already']);};
        $again();
        $e=$this->journey_picked('employee_ref');
        $emp=$e>0?($this->people_by_ids([$e],true)[$e]??null):null;
        if(!$emp)$fail('employee');
        // Their own, always with the same words: also when another in HR has written it already.
        if(Road::self($me,['employee'=>$e,'user'=>(int)$emp->wp_user_id]))$fail('self');
        if(!array_diff($this->journey_group_people()['hr'],[$e]))$fail($this->journey_read_failed()?'read':'no_hr_left');
        if($store->openFor('leave',$e))$fail('leaving');
        $day=$this->journey_text('last_day',10);
        if(!Road::lastDayOk($day,$today,$this->journey_hired($emp)))$fail('last');
        $rows=$store->lists('leave');$open=$store->open(self::$journey_most);
        if($rows===null || $open===null)$fail('read');
        if(count($open)>=self::$journey_most)$fail('full');
        $steps=[];$dept=(int)$emp->department_id;
        foreach($rows as $r)if(!(int)$r->department_id || (int)$r->department_id===$dept)$steps[]=['title'=>(string)$r->title,'owner'=>(string)$r->owner,'day_offset'=>(int)$r->day_offset,'system'=>''];
        if(!$steps)$fail('no_list');
        $steps[]=['title'=>'Archive in Employees','owner'=>'hr','day_offset'=>0,'system'=>'archive'];
        $id=$store->create(['submit_token'=>$token,'kind'=>'leave','employee_id'=>$e,'open_key'=>'leave:'.$e,'name'=>mb_substr((string)$emp->name,0,190),'job_title'=>mb_substr((string)($emp->job_title??''),0,190),
            'department_id'=>$dept,'manager_employee_id'=>0,'anchor'=>$day,'floor_on'=>$today,'created_by'=>$me['user'],'created_at'=>current_time('mysql')]+($told?['shared_at'=>current_time('mysql')]:[]),$steps);
        if(!$id){$again();$fail($store->openFor('leave',$e)?'leaving':'save');}
        // The audit log is read by others too: its number only, never a word of what it is.
        $this->audit('journey_opened','journey',$id);
        $this->journey_go(['road'=>$id,'j_done'=>'leaving']);
    }

    /** They have been told: IT, payroll and the person themselves get their steps. */
    public function journey_told_action(){
        [$me,$road]=$this->journey_hr_road('told',true,'leave');$id=$road['id'];
        if($road['told'])$this->journey_go(['road'=>$id,'j_done'=>'already']);
        if(!$this->journey_store()->share($id,(int)$road['row']->rev,Road::HELD,current_time('mysql'),$me['user']))$this->journey_go(['road'=>$id,'j_error'=>'changed']);
        $this->audit('journey_updated','journey',$id);
        $this->journey_go(['road'=>$id,'j_done'=>'told']);
    }

    /**
     * One at a time for one person: archiving them, keeping them, and moving their last day are read, decided and written under the same lock. Without it,
     * one in HR could archive while another keeps them, and both would be told that it was done.
     * @param callable $fn @param mixed $busy what comes back when somebody else is at it for more than a few seconds @return mixed
     */
    private function journey_one_at_a_time(int $employee,callable $fn,$busy){ return $this->ews_with_lock('journey_leave_'.$employee,$fn,$busy,5); }

    /** Whether they are active in Employees this moment. */
    private function journey_is_active(int $employee){
        $e=$this->services()->employees()->status($employee);
        return $e && (int)$e->active===1;
    }

    /** They are staying after all. Whoever was asked for a step hears that it is not needed, and whoever finished one that it may have to be put back; without a name. */
    public function journey_stay_action(){
        [$me,$road]=$this->journey_hr_road('stay',true,'leave');$id=$road['id'];$e=$road['employee'];
        $rev=absint($_POST['rev']??0);$why=$this->journey_text('reason',Road::REASON); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in journey_hr_road()
        $ok=$this->journey_one_at_a_time($e,function()use($id,$e,$rev,$why,$me){
            return $this->journey_is_active($e) && $this->journey_store()->takeBack($id,$rev,'stayed',$why,$me['user'],current_time('mysql'));
        },false);
        if(!$ok)$this->journey_go(['road'=>$id,'j_error'=>'changed']);
        $this->audit('journey_declined','journey',$id);
        $this->journey_tell_off();   // when it cannot be sent now, the job sends it
        $this->journey_go(['road'=>$id,'j_done'=>'stays']);
    }

    /** A finished step of a leaving that was taken back: put back, or there is nothing to do. By whoever finished it, or HR. */
    public function journey_review_action(){
        [$road,$s]=$this->journey_step_asked('review');
        if($s['state']==='reviewed')$this->journey_back($road,['j_done'=>'already']);
        if(!$s['review'])wp_die('Access denied','',['response'=>403]);
        if(!$this->journey_store()->reviewed($s['id'],mb_substr($this->journey_me()['name'],0,190)))$this->journey_back($road,['j_error'=>'changed']);
        $this->audit('journey_updated','journey',$road['id'],$this->journey_logged($s));
        // The last one of whoever is not HR: the page is not theirs any more.
        $more=array_filter($road['steps'],function($x)use($s){return $x['review'] && $x['id']!==$s['id'];});
        if(!$more && !$road['hr'])$this->journey_go(['j_done'=>'reviewed']);
        $this->journey_back($road,['j_done'=>'reviewed']);
    }

    /**
     * Archive was pressed on the road (employee_archive(), which checked the permission and the form). Everything is read again under the lock, right before
     * it is written: a day that moved, or somebody who keeps them, a moment before means that nobody is archived. The last day is the road's, never the
     * post's. @return string where to go
     */
    private function journey_archive(int $id){
        if(!$this->journey_on())wp_die('Access denied','',['response'=>403]);
        $road=$this->journey_road($id);
        if(!$road)return $this->journey_url(['j_error'=>$this->journey_read_failed()?'read':'gone']);
        if($road['kind']!=='leave' || !in_array('hr',$road['roles'],true))wp_die('Access denied','',['response'=>403]);
        $e=$road['employee'];$rev=absint($_POST['rev']??0); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in employee_archive()
        $error=$this->journey_one_at_a_time($e,function()use($id,$e,$rev){
            $r=$this->journey_store()->get($id);$row=$this->services()->employees()->status($e);
            if(!$r || (string)$r->status!=='open' || (int)$r->rev!==$rev || (int)$r->employee_id!==$e || !$row || !(int)$row->active)return 'changed';
            if((string)$r->anchor>current_time('Y-m-d'))return 'early';
            // And taken for good in the table: should the lock be lost with the connection, whoever has the page as it was is still refused.
            if(!$this->journey_store()->claim($id,$rev))return 'changed';
            $done=$this->services()->employees()->archive($e,$row,(string)$r->anchor);
            if($done['error'])return 'save';
            $this->journey_after_status($e,get_current_user_id());   // when this fails, the job finds them archived and does it
            return '';
        },'changed');
        if($error==='')$this->employee_account_after_archive($e);   // 3.32.4 (SaaS): as from Employees, a pending invitation link stops working
        return $this->journey_url(['road'=>$id]+($error!==''?['j_error'=>$error]:['j_done'=>'archived']));
    }

    /**
     * Someone is saved or archived in Employees itself: with a leaving open it is the same lock, everything is looked at again under it, and the leaving
     * follows. As always when they have none, or while off.
     * @param int $was whether they were active as it was read before @param callable $fn the change
     * @return array{error:?string,notice:string,advance_left:float} error changed: somebody was faster, nothing is written
     */
    private function journey_status_change(int $employee,int $was,callable $fn){
        if(!$this->journey_on())return $fn();
        $road=$this->journey_store()->openFor('leave',$employee);
        if(!$road){
            $r=$fn();
            if(!$r['error'] && !$was)$this->journey_came_back([$employee],get_current_user_id());
            return $r;
        }
        $changed=['error'=>'changed','notice'=>'','advance_left'=>0.0];
        return $this->journey_one_at_a_time($employee,function()use($employee,$was,$fn,$road,$changed){
            $now=$this->journey_store()->openFor('leave',$employee);
            if(!$now || (int)$now->id!==(int)$road->id || (int)$this->journey_is_active($employee)!==$was)return $changed;
            $r=$fn();
            if(!$r['error'])$this->journey_after_status($employee,get_current_user_id());
            return $r;
        },$changed);
    }

    /**
     * Someone left, every step was done, and now they are active in Employees again: what was taken from them has to be given back. For a month after the
     * leaving ended; later it is somebody hired again. @param list<int> $employees [] = everyone (the job) @return bool
     */
    private function journey_came_back(array $employees,int $by=0){
        $rows=$this->journey_store()->left(Road::addDays(current_time('Y-m-d'),-31),$employees);$any=false;
        if(!$rows)return false;
        $people=$this->people_by_ids(array_map(function($r){return (int)$r->employee_id;},$rows),true);
        foreach($rows as $r)if(isset($people[(int)$r->employee_id]) && $this->journey_store()->takeBack((int)$r->id,null,'back','',$by,current_time('mysql'))){$this->audit('journey_left','journey',(int)$r->id);$any=true;}
        return $any;
    }

    /**
     * Someone was archived or made active again in Employees, wherever that was done: their leaving follows. No query while off.
     * @param int $by the user who did it, 0 = found by the job @return bool whether anything of it changed
     */
    private function journey_after_status(int $employee,int $by=0){
        if(!$this->journey_on())return false;
        $store=$this->journey_store();$r=$store->openFor('leave',$employee);
        $now=$r?$this->services()->employees()->former($employee):null;   // as it is this moment: the road may have been read before
        if(!$r || !$now)return false;
        $id=(int)$r->id;$at=current_time('mysql');$any=false;
        if(!(int)$now->active){
            $step='';
            foreach($store->steps([$id])[$id]??[] as $s)if((string)$s->sys_key==='archive')$step='#'.(int)$s->id;
            if($store->archived($id,$by,$by?mb_substr($this->journey_me()['name'],0,190):__('The plugin','workforce-one'),$at)){$this->audit('journey_step_done','journey',$id,$step);$any=true;}
            // The real last day is the one in Employees.
            $last=(string)($now->last_working_day??'');
            if(Road::isDate($last) && $last!=='0000-00-00' && $last!==(string)$r->anchor && $store->setDay($id,(int)$r->rev,$last,substr($at,0,10),$by))$any=true;
            if($store->finish($id,$at)){$this->audit('journey_done','journey',$id);$any=true;}
            return $any;
        }
        foreach($store->steps([$id])[$id]??[] as $s)if((string)$s->sys_key==='archive' && (string)$s->state!=='open'){
            if($store->takeBack($id,null,'back','',$by,$at)){$this->audit('journey_left','journey',$id);$any=true;}
        }
        return $any;
    }

    /**
     * The audit log never shows someone the rows of their own leaving before they were told, nor that something is hidden: a condition for the current
     * user, for the table called $a. @return array{0:string,1:list<int>} '' = nothing to hide
     */
    private function journey_audit_hidden($a='a'){
        $all=wp_load_alloptions();
        if(empty($all['ews_journey_made']))return ['',[]];   // a site that never had it on: no query
        $e=$this->people_id_by_user(get_current_user_id());
        $rows=$e?$this->journey_store()->about([$e]):[];
        if($rows===null)return ["$a.entity<>'journey'",[]];   // not known: none of them
        $ids=array_map(function($r){return (int)$r->id;},$rows);
        return $ids?["NOT ($a.entity='journey' AND $a.entity_id IN (".implode(',',array_fill(0,count($ids),'%d')).'))',$ids]:['',[]];
    }
}
