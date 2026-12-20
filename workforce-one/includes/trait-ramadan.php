<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Schedule\RamadanRules;
use WorkforceOne\Support\HijriDate;

/**
 * Ramadan working hours (3.31.186, docs/tasks/ramadan-hours.md; owner 2026-12-12): each shift's Ramadan times on Ramadan days, for
 * everyone but the people excepted. Off by default. Everything is read from options WordPress already loaded (autoloaded), so a
 * site that never turned it on runs no query and nothing changes; working_hours() is the one place the times change.
 */
trait EWS_Ramadan_Trait {

    /** @var array{years:array<mixed>,except:array<mixed>,times:array<mixed>}|null */
    private static $ews_ramadan_state=null;

    /** The switch, from the loaded options. */
    private function ramadan_on(){
        $all=wp_load_alloptions();
        return !empty($all['ews_feature_ramadan']);
    }

    /** The stored periods, exceptions and Ramadan times (from the loaded options: no query). @return array{years:array<mixed>,except:array<mixed>,times:array<mixed>} */
    private function ramadan_state(){
        if(self::$ews_ramadan_state!==null)return self::$ews_ramadan_state;
        $all=wp_load_alloptions();
        $r=isset($all['ews_ramadan'])?maybe_unserialize($all['ews_ramadan']):[];
        $t=isset($all['ews_ramadan_times'])?maybe_unserialize($all['ews_ramadan_times']):[];
        $r=is_array($r)?$r:[];
        return self::$ews_ramadan_state=['years'=>is_array($r['years']??null)?$r['years']:[],'except'=>is_array($r['except']??null)?$r['except']:[],'times'=>is_array($t)?$t:[]];
    }

    private function ramadan_forget(){ self::$ews_ramadan_state=null; }

    /** A day's shift (or the company hours, id 0) with its Ramadan times when they apply (src/Schedule/RamadanRules.php). @param array<string,mixed> $shift @return array<string,mixed> */
    private function ramadan_apply(array $shift,$eid,$date){
        $st=$this->ramadan_state();
        if(!$st['years'])return $shift;   // never turned on: nothing to do
        return RamadanRules::apply($shift,(int)$eid,(string)$date,$st);
    }

    /** Whether the feature has ever stored a period (the cheap gate for the two nights around a change). */
    private function ramadan_any(){ return (bool)$this->ramadan_state()['years']; }

    /** Whether Ramadan days start or stop between yesterday and $today (the only night that can belong to other times; no query). */
    private function ramadan_boundary($today){ return RamadanRules::boundary($this->ramadan_state()['years'],(string)$today); }

    /** Inside a lock: the options as stored now (another request may have written them since this one loaded them). */
    private function ramadan_reload(){ wp_cache_delete('alloptions','options'); $this->ramadan_forget(); }

    /** The Hijri year shown and its period: as stored, else as computed now. @return array{0:int,1:array<string,mixed>,2:bool} year, period, stored */
    private function ramadan_current(){
        $today=current_time('Y-m-d');
        $hy=HijriDate::ramadanYear($today);
        $st=$this->ramadan_state();
        // The last day moved a day later (the sighting): the calendar already says Shawwal, but that year still runs today (review).
        if(isset($st['years'][$hy-1]['last'])&&(string)$st['years'][$hy-1]['last']>=$today)$hy--;
        if(isset($st['years'][$hy]))return [$hy,$st['years'][$hy],true];
        $c=HijriDate::ramadan($hy);
        return [$hy,['calc_first'=>$c['first'],'calc_last'=>$c['last'],'calendar'=>$c['calendar'],'first'=>$c['first'],'last'=>$c['last'],'on'=>[]],false];
    }

    /** Ramadan times now for each shift (0 = the company hours). @return array<int,array{start:string,end:string}|null> */
    private function ramadan_times_now(){
        $today=current_time('Y-m-d');
        $out=[];
        foreach($this->ramadan_state()['times'] as $id=>$v)$out[(int)$id]=RamadanRules::timesOn((array)$v,$today);
        return $out;
    }

    /** Feature Configuration → Ramadan working hours: what the card shows. @return array<string,mixed> */
    private function ramadan_features_view(){
        $today=current_time('Y-m-d');
        [$hy,$y]=$this->ramadan_current();
        $on=$this->ramadan_on();
        $len=RamadanRules::daysBetween((string)$y['first'],(string)$y['last'])+1;
        $status=$today<$y['first']?['ahead',RamadanRules::daysBetween($today,(string)$y['first'])]:($today<=$y['last']?['now',RamadanRules::daysBetween((string)$y['first'],$today)+1]:['ended',0]);
        $choices=function($calc,$cur)use($today){$o=[];for($i=-1;$i<=1;$i++){$d=RamadanRules::day((string)$calc,$i);$o[$d]=$d<=$today&&$d!==$cur;}return $o;};   // date => locked
        $except=[];foreach($this->ramadan_state()['except'] as $eid=>$r)if(RamadanRules::excepted([(int)$eid=>$r],(int)$eid,$today))$except[]=(int)$eid;
        $times=$this->ramadan_times_now();
        $shifts=[];
        if($on){   // off: the card shows the next Ramadan only (no shift read)
            foreach($this->shifts() as $s)if(!empty($s['active']))$shifts[]=['name'=>(string)$s['name'],'start'=>(string)$s['start'],'end'=>(string)$s['end'],'ramadan'=>$times[(int)$s['id']]??null];
            $wh=$this->company_hours_now();
            $shifts[]=['name'=>__('Company working hours','workforce-one'),'start'=>(string)$wh['start'],'end'=>(string)$wh['end'],'ramadan'=>$times[0]??null];
        }
        return ['on'=>$on,'year'=>$hy,'period'=>$y,'length'=>$len,'status'=>$status,'calendar'=>(string)$y['calendar'],
            'first_choices'=>$choices($y['calc_first'],(string)$y['first']),'last_choices'=>$choices($y['calc_last'],(string)$y['last']),
            'first_locked'=>(string)$y['first']<=$today,'except'=>$except,'people'=>$on?(array)$this->people_active_list():[],
            'departments'=>$on?$this->people_department_names():[],'shifts'=>$shifts,'any_times'=>(bool)array_filter($times),
            'review'=>$on&&$status[0]==='ahead'&&$status[1]<=7,'config_url'=>admin_url('admin.php?page=ews31-schedule-config')];
    }

    /**
     * The card's post checked (null: not in this post; the classic page's other sections and partial posts never reach it).
     * @param array<string,mixed> $post @return array<string,mixed>|null
     */
    private function ramadan_features_validate(array $post){
        if(!isset($post['ramadan_present']))return null;
        $today=current_time('Y-m-d');
        [$hy,$y]=$this->ramadan_current();
        $move=null;
        if(isset($post['ramadan_first'],$post['ramadan_last'])){
            $first=sanitize_text_field((string)$post['ramadan_first']);$last=sanitize_text_field((string)$post['ramadan_last']);
            if($first!==(string)$y['first']||$last!==(string)$y['last']){
                $err=RamadanRules::moveCheck($y,$first,$last,$today);
                if($err!=='')$this->features_redirect(['features_error'=>$err]);
                $move=[$first,$last];
            }
        }
        $wanted=null;
        if(isset($post['ramadan_except_present'])){
            $wanted=array_map('intval',(array)($post['ramadan_except']??[]));
            // A department's people: every active employee in it, with an app account or not (review: kiosk-only people too).
            $dept=absint($post['ramadan_except_dept']??0);
            if($dept)$wanted=array_merge($wanted,$this->services()->people()->departmentMemberIds($dept));
        }
        return ['on'=>!empty($post['ramadan_enabled']),'year'=>$hy,'move'=>$move,'except'=>$wanted];
    }

    /**
     * Saves a checked card (under a lock with the daily check, re-read inside it); one Audit Log row when something changed. A lock
     * that stays busy saves nothing and says so. A change for tomorrow is told (or corrected) at once.
     * @param array<string,mixed> $plan
     */
    private function ramadan_features_save(array $plan){
        // Nothing to change (the classic page posts this card with every save): no lock, no write.
        if(!$plan['move']&&$plan['on']===$this->ramadan_on()){
            $today=current_time('Y-m-d');$now=[];
            foreach($this->ramadan_state()['except'] as $eid=>$r)if(RamadanRules::excepted([(int)$eid=>$r],(int)$eid,$today))$now[]=(int)$eid;
            $want=$plan['except']===null?$now:array_values(array_unique(array_filter(array_map('intval',$plan['except']))));
            sort($now);sort($want);
            if($now===$want)return;
        }
        $done=$this->ews_with_lock('ramadan',function()use($plan){
            $this->ramadan_reload();
            $today=current_time('Y-m-d');
            $was=$this->ramadan_on();
            $st=$this->ramadan_state();
            $before=['years'=>$st['years'],'except'=>$st['except']];
            $state=$before;
            [$hy,$y]=$this->ramadan_current();
            if($plan['on']&&!$was)$state=RamadanRules::switchOn($state,$hy,['first'=>(string)$y['calc_first'],'last'=>(string)$y['calc_last'],'calendar'=>(string)$y['calendar']],$today);
            if(!$plan['on']&&$was)$state=RamadanRules::switchOff($state,$today);
            // A move (the sighting): the days, and the range that counts from the first day, move together (review 3.31.186).
            if($plan['move'])$state['years'][$hy]=RamadanRules::moveYear((array)($state['years'][$hy]??$y),$plan['move'][0],$plan['move'][1]);
            if($plan['except']!==null)$state['except']=RamadanRules::exceptionsUpdate($state['except'],$plan['except'],$today);
            $changed=[];
            if($state!==$before){update_option('ews_ramadan',['v'=>1]+$state,true);$changed[]='saved';}
            if($plan['on']!==$was){update_option('ews_feature_ramadan',$plan['on']?1:0,true);$changed[]=$plan['on']?'on':'off';}
            $this->ramadan_forget();
            $this->invalidate_working_hours_runtime_cache();
            if($changed){
                $p=$state['years'][$hy]??$y;
                $n=0;foreach((array)$state['except'] as $eid=>$r)if(RamadanRules::excepted([(int)$eid=>$r],(int)$eid,$today))$n++;
                $this->audit('ramadan_update','settings',0,($plan['on']?'enabled':'disabled').'; year='.$hy.'; days='.$p['first'].'..'.$p['last'].'; excepted='.$n);
            }
            return true;
        },false);
        if($done!==true)$this->features_redirect(['features_error'=>'ramadan_busy']);
        $this->ramadan_notices();
    }

    /**
     * Once a day while on (on init, after the shift history's): next year's days are kept as calculated once that year comes; seven
     * days before, Settings managers are told to review them (owner Q4); then the day-before notices (owner Q13). Another request
     * that finds the lock taken skips it (it never waits), and the day is recorded before anyone is told.
     */
    public function ramadan_daily(){
        if(!$this->ramadan_on())return;
        $today=current_time('Y-m-d');
        $all=wp_load_alloptions();
        $chk=isset($all['ews_ramadan_checked'])?maybe_unserialize($all['ews_ramadan_checked']):[];
        if(is_array($chk)&&($chk['day']??'')===$today)return;
        $ran=$this->ews_with_lock('ramadan',function()use($today){
            $this->ramadan_reload();
            $chk=get_option('ews_ramadan_checked',[]);$chk=is_array($chk)?$chk:[];
            if(($chk['day']??'')===$today)return false;
            [$hy,$y,$stored]=$this->ramadan_current();
            if(!$stored){
                $st=$this->ramadan_state();
                $state=RamadanRules::switchOn(['years'=>$st['years'],'except'=>$st['except']],$hy,['first'=>(string)$y['calc_first'],'last'=>(string)$y['calc_last'],'calendar'=>(string)$y['calendar']],$today);
                update_option('ews_ramadan',['v'=>1]+$state,true);
                $this->ramadan_forget();
                [$hy,$y]=$this->ramadan_current();
            }
            $review=null;
            $first=(string)$y['first'];
            $seen=is_array($chk['review']??null)?$chk['review']:[];
            if($today<$first&&RamadanRules::daysBetween($today,$first)<=7&&empty($seen[$hy])){$seen[$hy]=$today;$review=[$first,(string)$y['last']];}
            $chk['day']=$today;$chk['review']=array_slice($seen,-3,null,true);
            update_option('ews_ramadan_checked',$chk,true);
            return $review?:true;
        },false,0);
        if(is_array($ran)){
            $msg=sprintf(/* translators: 1: first day, 2: last day */ __('Ramadan hours start on %1$s and end on %2$s (calculated). Check the dates in Feature Configuration if the sighting differs.','workforce-one'),$ran[0],$ran[1]);
            foreach(get_users(['capability'=>'ews_manage_settings','fields'=>['ID']]) as $u)$this->notify((int)$u->ID,'system',__('Review the Ramadan dates','workforce-one'),$msg,['url'=>admin_url('admin.php?page=ews31-features#ews-ramadan')]);
        }
        if($ran!==false)$this->ramadan_notices();
    }

    /**
     * The day-before notice (owner Q13), by what tomorrow is compared with today: Ramadan hours from tomorrow, or normal hours back.
     * What was told about a day is kept with who was told, so a change for tomorrow made after it (a sighting a day apart, the switch)
     * is told again to the same people, and nobody is told the same twice. Recorded before sending: a request that stops midway never
     * repeats it.
     */
    private function ramadan_notices(){
        if(!$this->ramadan_any())return;
        $today=current_time('Y-m-d');$tomorrow=RamadanRules::day($today,1);
        $send=$this->ews_with_lock('ramadan_tell',function()use($today,$tomorrow){
            $this->ramadan_reload();
            $years=$this->ramadan_state()['years'];
            $rm=RamadanRules::isRamadanDay($years,$tomorrow);
            $chk=get_option('ews_ramadan_checked',[]);$chk=is_array($chk)?$chk:[];
            $told=is_array($chk['told']??null)?$chk['told']:[];
            $prev=$told['day:'.$tomorrow]??null;
            if(!is_array($prev)){
                if($rm===RamadanRules::isRamadanDay($years,$today))return null;   // tomorrow is like today: nothing to tell
                $who=$this->ramadan_affected($tomorrow,$rm);
            }elseif((bool)($prev['rm']??false)===$rm)return null;                // already told
            else $who=array_map('intval',(array)($prev['to']??[]));             // a correction, to those told
            $told['day:'.$tomorrow]=['rm'=>$rm?1:0,'to'=>$who];
            $chk['told']=array_slice($told,-4,null,true);
            update_option('ews_ramadan_checked',$chk,true);
            return [$rm,$who];
        },null,0);
        if(is_array($send)&&$send[1])$this->ramadan_tell($tomorrow,$send[0],$send[1]);
    }

    /** The active people whose hours change on $day: Ramadan's start for them, or end. @return list<int> employee ids */
    private function ramadan_affected($day,$rm){
        $this->invalidate_working_hours_runtime_cache();
        $out=[];
        foreach($this->people_active_users() as $e){
            $h=$this->working_hours((int)$e->id,(string)$day);
            $prev=$this->working_hours((int)$e->id,RamadanRules::day((string)$day,-1));
            if($rm?(!empty($h['ramadan'])&&empty($prev['ramadan'])):(!empty($prev['ramadan'])&&empty($h['ramadan'])))$out[]=(int)$e->id;
        }
        return $out;
    }

    /** Tells these people their hours from $day: Ramadan's, or the normal ones back. @param list<int> $eids */
    private function ramadan_tell($day,$rm,array $eids){
        $this->invalidate_working_hours_runtime_cache();
        $eids=array_flip($eids);
        foreach($this->people_active_users() as $e){
            if(!isset($eids[(int)$e->id]))continue;
            $h=$this->working_hours((int)$e->id,(string)$day);
            $title=$rm?__('Ramadan hours from tomorrow','workforce-one'):__('Normal hours are back tomorrow','workforce-one');
            /* translators: 1: start time, 2: end time */
            $msg=sprintf($rm?__('From tomorrow your hours are %1$s – %2$s. Ramadan Kareem.','workforce-one'):__('From tomorrow your hours are %1$s – %2$s again.','workforce-one'),$h['start'],$h['end']);
            $this->notify((int)$e->wp_user_id,'schedule',$title,$msg,['entity'=>'schedule']);
        }
    }

    /**
     * Schedule Configuration's posted Ramadan times, checked before anything is saved (null: none in this post, or the feature is off).
     * @param array<int> $ids the shifts this form may set (0 = the company hours) @return array<int,array{0:string,1:string}>|null
     */
    private function ramadan_times_posted(array $ids){
        if(!isset($_POST['ramadan_times_present'])||!$this->ramadan_on())return null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce
        $raw=wp_unslash($_POST['ramadan']??[]); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked below
        $raw=is_array($raw)?$raw:[];
        $out=[];
        foreach($ids as $id){
            $r=is_array($raw[$id]??null)?$raw[$id]:[];
            $s=sanitize_text_field((string)($r['start']??''));$e=sanitize_text_field((string)($r['end']??''));
            if(!RamadanRules::validTimes($s,$e))$this->schedule_config_redirect(['schedule_error'=>'ramadan_times']);
            $out[(int)$id]=[$s,$e];
        }
        return $out;
    }

    /** Schedule Configuration's Ramadan times (shift id => [start, end]), saved from today. A lock that stays busy saves none and says so. @param array<int,array{0:string,1:string}> $wanted */
    private function ramadan_times_save(array $wanted){
        $today=current_time('Y-m-d');
        $done=$this->ews_with_lock('ramadan',function()use($wanted,$today){
            $this->ramadan_reload();
            $times=$this->ramadan_state()['times'];$before=$times;
            $said=[];
            foreach($wanted as $id=>[$s,$e]){
                $v=RamadanRules::timesUpdate((array)($times[$id]??[]),(string)$s,(string)$e,$today);
                if($v&&$v!==($times[$id]??null)){$times[(int)$id]=$v;$said[]='#'.(int)$id.'='.($s!==''?$s.'-'.$e:'as normal');}
            }
            if($times!==$before){
                ksort($times);
                update_option('ews_ramadan_times',$times,true);
                $this->audit('ramadan_times_update','settings',0,implode('; ',$said).' · from '.$today);
            }
            $this->ramadan_forget();
            $this->invalidate_working_hours_runtime_cache();
            return true;
        },false);
        if($done!==true)$this->schedule_config_redirect(['schedule_error'=>'ramadan_busy']);
    }
}
