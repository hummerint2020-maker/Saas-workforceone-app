<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Journey\JourneyRules as Road;

/**
 * Employee journey (3.31.222, docs/tasks/employee-journey.md; the leaving: 3.31.224): what happens by itself, every five minutes and only while it is on. A road ends
 * when its last step is done and the person is here; new or moved steps are told in one message a person; from 9:00 on working days, one
 * reminder a day a person for everything due: on the day, once more after two working days with HR told, then silence. What was told and the
 * notifications are saved together, so a stop midway tells nobody twice and forgets nobody. No text names anyone: a phone shows it to whoever
 * holds it. Behaviour: tests/e2e_journey.py.
 */
trait EWS_Journey_Tick_Trait {

    /** @var array<int,array<int,bool>> employee id => step => told in this run: not reminded of the same step a moment later */
    private $journey_just=[];

    /** The job, only while on (no query while off). */
    public function journey_schedule(){
        if(!$this->journey_on())return;
        $this->journey_tables_ready();
        if(wp_next_scheduled('ews_journey_tick')===false)wp_schedule_event(time()+120,'ews_auto_five_minutes','ews_journey_tick');
    }

    /** WP-Cron, every five minutes while on. */
    public function journey_tick(){
        if(!$this->journey_on()){wp_clear_scheduled_hook('ews_journey_tick');return;}
        $this->ews_with_lock('journey_tick',function(){
            $roads=$this->journey_open_roads();
            if($roads && $this->journey_follow($roads))$roads=$this->journey_open_roads();
            $this->journey_came_back([]);
            $this->journey_tell_off();   // also of one that ended a moment ago
            if(!$roads)return;
            if($this->journey_tell_new($roads))$roads=$this->journey_open_roads();   // what it told is not reminded about again below
            if($roads)$this->journey_tell_due($roads);
        },null,0);
    }

    /** Everyone on the road, as it is now. @return list<array<string,mixed>>|null null when it could not be read: the next run tries again */
    private function journey_open_roads(){
        $rows=$this->journey_store()->open(self::$journey_most);
        return $rows===null?null:$this->journey_build($rows);
    }

    /** What changed outside the road: the person was archived, their hiring date was changed on their profile, or everything is done and their day came. */
    private function journey_follow(array $roads){
        $store=$this->journey_store();$now=current_time('mysql');$today=substr($now,0,10);$any=false;
        foreach($roads as $r){
            if($r['kind']==='leave'){
                // Archived or active again in Employees, by hand or by a file; and the last step done after they were archived.
                $done=array_filter($r['steps'],function($s){return $s['system']==='archive' && $s['state']!=='open';});
                $last=$r['here']?'':(string)($r['last_day']??'');
                if(($r['here']?(bool)$done:!$done || ($last!=='' && $last!==$r['anchor'])) && $this->journey_after_status($r['employee']))$any=true;
                elseif(!$r['here'] && !$r['open'] && $this->journey_finish($r))$any=true;
                continue;
            }
            if(!$r['here']){
                if($store->close($r['id'],'cancelled','left','',0,$now)){$this->audit('journey_left','journey',$r['id']);$any=true;}
                continue;
            }
            if($r['anchor']!==(string)$r['row']->anchor && $store->setDay($r['id'],(int)$r['row']->rev,$r['anchor'],$today,0)){$this->audit('journey_day_changed','journey',$r['id'],$r['row']->anchor.' → '.$r['anchor']);$any=true;}
            if(!$r['open'] && $this->journey_finish($r))$any=true;
        }
        return $any;
    }

    /**
     * New steps, those of a first day that moved, and those that are with someone who has not heard of them (another manager, a new
     * colleague in IT): one message a person, whatever the number of people on the road.
     */
    private function journey_tell_new(array $roads){
        $by=[];$now=current_time('mysql');$today=substr($now,0,10);
        // Before nine on a working day: someone who joined the others hears of a step that is due with its reminder, in one message.
        $wait=(int)substr($now,11,2)<Road::FROM_HOUR && Road::works($today,$this->working_days(),$this->leave_company_holidays($today,$today));
        foreach($roads as $r)foreach($r['steps'] as $s)if($s['state']==='open' && $s['untold'] && !($wait && $s['told'] && $s['stage']))$by[$s['id']]=['r'=>$r,'s'=>$s];
        if(!$by)return false;
        $by=array_slice($by,0,500,true);$at=$now;
        return $this->journey_send(function($store,&$undo)use($by,$today,$at){
            $ids=$this->journey_same_ones($store,$by);
            if($ids===null)return null;
            $this->journey_just=[];
            $undo=function()use($store,$ids,$by){$this->journey_just=[];foreach($ids as $id){$x=$by[$id]['s'];$store->told([$id],$x['told_was'][0],$x['told_was'][1]);$store->reminded([$id],$x['reminded_was'][0],$x['reminded_was'][1]);}};
            $n=[];$to=[];$due=[];$later=[];
            foreach($ids as $id){
                $r=$by[$id]['r'];$s=$by[$id]['s'];
                if($s['told']){
                    // The others know, and their reminders go on: only who was told is written, not when.
                    if(!$store->told([$id],implode(',',$s['un']['ids']),$s['told_was'][1]))return null;
                }else{
                    $to[implode(',',$s['un']['ids'])][]=$id;
                    // One that is due already is in this message: its first reminder is this one. The second still comes, with HR told.
                    if($s['due']<=$today)$due[$s['due']][]=$id;else $later[]=$id;
                }
                foreach($s['un']['new'] as $e){
                    $this->journey_just[$e][$id]=true;
                    $n[$e]=$n[$e]??['own'=>0,'new'=>0,'today'=>0,'late'=>0,'by'=>[],'leave'=>false];
                    if($s['leave'])$n[$e]['leave']=true;
                    if($e===$r['employee'])$n[$e]['own']++;
                    else{$n[$e]['new']++;if($s['due']<=$today)$n[$e][$s['due']<$today?'late':'today']++;}
                    $n[$e]['by'][$s['asked_by']]=1;
                }
            }
            foreach($to as $k=>$x)if(!$store->told($x,(string)$k,$at))return null;
            foreach($due as $d=>$x)if(!$store->reminded($x,(string)$d,1))return null;
            return $later && !$store->reminded($later,null,0)?null:$n;
        },function($uid,$c){
            // Whoever did it themselves has just seen the steps; one that is due already they still hear of.
            if(!$c['own'] && !$c['today'] && !$c['late'] && array_keys($c['by'])===[$uid])return null;
            $t=[];
            // A leaving is among them: nothing says that it is one, and nothing says that it is somebody's first days.
            if($c['leave']){
                /* translators: %d: how many steps */
                if($c['own']+$c['new'])$t[]=sprintf(_n('%d step is new or has a new day.','%d steps are new or have a new day.',$c['own']+$c['new'],'workforce-one'),$c['own']+$c['new']);
                /* translators: %d: how many steps */
                if($c['today'])$t[]=sprintf(_n('%d is for today.','%d are for today.',$c['today'],'workforce-one'),$c['today']);
                /* translators: %d: how many steps */
                if($c['late'])$t[]=sprintf(_n('%d is late.','%d are late.',$c['late'],'workforce-one'),$c['late']);
                return [__('Employee journey','workforce-one'),implode(' ',$t)];
            }
            /* translators: %d: how many steps */
            if($c['own'])$t[]=sprintf(_n('%d step is yours in your first days.','%d steps are yours in your first days.',$c['own'],'workforce-one'),$c['own']);
            /* translators: %d: how many steps */
            if($c['new'])$t[]=sprintf(_n('%d step for a new colleague is new or has a new day.','%d steps for new colleagues are new or have a new day.',$c['new'],'workforce-one'),$c['new']);
            /* translators: %d: how many steps */
            if($c['today'])$t[]=sprintf(_n('%d is for today.','%d are for today.',$c['today'],'workforce-one'),$c['today']);
            /* translators: %d: how many steps */
            if($c['late'])$t[]=sprintf(_n('%d is late.','%d are late.',$c['late'],'workforce-one'),$c['late']);
            return [$c['new']?__('Something to prepare','workforce-one'):__('Your first days','workforce-one'),implode(' ',$t)];
        });
    }

    /**
     * Of these steps, the ones still open on a road that has not changed since it was read, locked: a first day moved in between is told by the next run.
     * @param array<int,array{r:array<string,mixed>,s:array<string,mixed>}> $by @return list<int>|null null: not read
     */
    private function journey_same_ones($store,array $by){
        $rev=$store->lockOpen(array_keys($by));
        return $rev===null?null:array_values(array_filter(array_keys($by),function($id)use($rev,$by){return isset($rev[$id]) && $rev[$id]===(int)$by[$id]['r']['row']->rev;}));
    }

    /** The reminders of the day: from 9:00 on a working day, once. */
    private function journey_tell_due(array $roads){
        $now=current_time('mysql');$today=substr($now,0,10);
        if((int)substr($now,11,2)<Road::FROM_HOUR || (string)get_option('ews_journey_reminded_on')===$today)return;
        $errors=count((array)($GLOBALS['EZSQL_ERROR']??[]));
        $works=Road::works($today,$this->working_days(),$this->leave_company_holidays($today,$today));
        if(!$works || $this->journey_read_failed($errors))return;
        $by=[];
        // One told today is not reminded about today as well.
        foreach($roads as $r)foreach($r['steps'] as $s)if($s['state']==='open' && $s['stage'] && $s['told'] && !$s['told_today'])$by[$s['id']]=['r'=>$r,'s'=>$s];
        $hr=$this->journey_group_people()['hr'];
        $sent=!$by || $this->journey_send(function($store,&$undo)use($by,$hr){
            $ids=$this->journey_same_ones($store,$by);
            if($ids===null)return null;
            $undo=function()use($store,$ids,$by){foreach($ids as $id){$w=$by[$id]['s']['reminded_was'];$store->reminded([$id],$w[0],$w[1]);}};
            $sets=[];$steps=[];
            foreach($ids as $id){$s=$by[$id]['s'];$sets[$s['due'].'|'.$s['stage']][]=$id;
                $just=array_values(array_filter($s['owes']['to'],function($e)use($id){return isset($this->journey_just[$e][$id]);}));
                $steps[]=['stage'=>$s['stage'],'to'=>array_values(array_diff($s['owes']['to'],$just)),'just'=>$just,'employee'=>$by[$id]['r']['employee'],'leave'=>$s['leave']];
            }
            foreach($sets as $k=>$x){[$d,$stage]=explode('|',$k);if(!$store->reminded($x,$d,(int)$stage))return null;}
            return Road::digest($steps,$hr);
        },function($uid,$c){
            $t=[];
            if(!empty($c['leave'])){
                $due=$c['own']+$c['due'];
                /* translators: %d: how many steps */
                if($due)$t[]=sprintf(_n('%d step is due.','%d steps are due.',$due,'workforce-one'),$due);
                /* translators: %d: how many steps */
                if($c['late'])$t[]=sprintf(_n('%d is late.','%d are late.',$c['late'],'workforce-one'),$c['late']);
                /* translators: %d: how many steps */
                if($c['others'])$t[]=sprintf(_n('%d step is late with someone else.','%d steps are late with someone else.',$c['others'],'workforce-one'),$c['others']);
                return [__('Employee journey','workforce-one'),implode(' ',$t)];
            }
            /* translators: %d: how many steps */
            if($c['own'])$t[]=sprintf(_n('%d step of your first days is waiting.','%d steps of your first days are waiting.',$c['own'],'workforce-one'),$c['own']);
            /* translators: %d: how many steps */
            if($c['due'])$t[]=sprintf(_n('%d step for a new colleague is due.','%d steps for new colleagues are due.',$c['due'],'workforce-one'),$c['due']);
            /* translators: %d: how many steps */
            if($c['late'])$t[]=sprintf(_n('%d is late.','%d are late.',$c['late'],'workforce-one'),$c['late']);
            /* translators: %d: how many steps */
            if($c['others'])$t[]=sprintf(_n('%d step is late with someone else.','%d steps are late with someone else.',$c['others'],'workforce-one'),$c['others']);
            return [array_sum($c)===$c['own']?__('Your first days','workforce-one'):__('New colleagues: what is waiting','workforce-one'),implode(' ',$t)];
        });
        // The day is closed only when everything was saved: after a database error the next run tries again.
        if($sent)update_option('ews_journey_reminded_on',$today,false);
    }

    /** Someone pressed Remind. @param array<string,mixed> $road @param array<string,mixed> $s @return string '' or the error */
    private function journey_ask(array $road,array $s){
        $to=array_values(array_filter($s['owes']['to'],function($e){return $e!==$this->journey_me()['employee'];}));
        if(!$to)return 'nobody';
        if($s['nudged'])return 'nudged';
        $none=false;$name=$this->journey_me()['name'];
        $ok=$this->journey_send(function($store,&$undo)use($s,$to,&$none){
            if(!$store->nudge($s['id'],current_time('Y-m-d'))){$none=true;return null;}
            $undo=function()use($store,$s){$store->unnudge($s['id']);};
            return array_fill_keys($to,1);
        },function()use($name,$s){
            /* translators: %s: a name */
            return [$s['leave']?__('Employee journey','workforce-one'):__('New colleagues: what is waiting','workforce-one'),sprintf(__('%s is asking about a step that is with you.','workforce-one'),$name)];
        });
        return $ok?'':($none?'nudged':'save');
    }

    /**
     * Leavings that were taken back, by HR or because the person is active again in Employees. Whoever was told of an open step hears once that it is not
     * needed; whoever finished one, that it may have to be put back (a door card taken, an account closed). Except whoever took it back. The marks stay on
     * the steps until this is sent, so the job sends what could not be sent at once.
     */
    private function journey_tell_off(){
        return $this->journey_send(function($store,&$undo){
            $rows=$store->takenBack();
            if($rows===null)return null;
            if(!$rows)return [];
            $open=array_filter($rows,function($r){return (string)$r->state==='open';});$done=array_filter($rows,function($r){return (string)$r->state!=='open';});
            $ids=function(array $l){return array_values(array_map(function($r){return (int)$r->id;},$l));};
            $undo=function()use($store,$open,$done){
                foreach($open as $r)$store->told([(int)$r->id],(string)$r->told_to,$r->told_at===null?null:(string)$r->told_at);
                foreach($done as $r)$store->reminded([(int)$r->id],$r->reminded_due===null?null:(string)$r->reminded_due,$store::TO_TELL);
            };
            $hr=$this->journey_group_people()['hr'];$n=[];$add=function($e,$k,$by)use(&$n){$n[$e][$k][$by]=($n[$e][$k][$by]??0)+1;};
            foreach($open as $r)foreach(array_filter(array_map('intval',explode(',',(string)$r->told_to))) as $e)$add($e,'off',(int)$r->closed_by);
            foreach($done as $r){
                $e=$this->people_employee_by_user((int)$r->done_by);$e=$e?(int)$e->id:0;
                // Done by the person themselves, or by someone who is gone: HR's to look at.
                if($e && $e!==(int)$r->employee_id)$add($e,'redo',(int)$r->closed_by);
                else foreach($hr as $h)if($h!==(int)$r->employee_id)$add($h,'left',(int)$r->closed_by);
            }
            return (!$open || $store->told($ids($open),'',null)) && (!$done || $store->reminded($ids($done),null,0))?$n:null;
        },function($uid,$c){
            $t=[];
            foreach(['off','redo','left'] as $k){unset($c[$k][$uid]);$c[$k]=(int)array_sum($c[$k]??[]);}
            /* translators: %d: how many steps */
            if($c['off'])$t[]=sprintf(_n('%d step that was with you is not needed any more.','%d steps that were with you are not needed any more.',$c['off'],'workforce-one'),$c['off']);
            /* translators: %d: how many steps */
            if($c['redo'])$t[]=sprintf(_n('%d step you finished may have to be put back. Look at it in the app.','%d steps you finished may have to be put back. Look at them in the app.',$c['redo'],'workforce-one'),$c['redo']);
            /* translators: %d: how many steps */
            if($c['left'])$t[]=sprintf(_n('%d finished step may have to be put back, and whoever did it cannot. Look at it in the app.','%d finished steps may have to be put back, and whoever did them cannot. Look at them in the app.',$c['left'],'workforce-one'),$c['left']);
            return $t?[__('Employee journey','workforce-one'),implode(' ',$t)]:null;
        });
    }

    /**
     * Saves what is told and its notifications together. With an error nothing of it is kept, and nothing of it leaves.
     * wpdb connects again by itself when the connection is lost, and what was written before is then gone while what follows is kept: so the marks
     * are put back as they were and the notifications taken back, and the next run starts again.
     * @param callable $claim gets the store, and sets what puts its marks back; employee id => what the text counts, or null when it could not be saved
     * @param callable $text user id, count => [title, text] in the current language, or null for nothing
     */
    private function journey_send(callable $claim,callable $text){
        $store=$this->journey_store();
        $this->push_flush();   // what this request had waiting before is not this one's
        if($this->whatsapp_on())$this->whatsapp_flush();
        if(!$store->begin())return false;
        $undo=null;$ids=[];
        $n=$claim($store,$undo);$ok=$n!==null;
        $people=$n?$this->people_by_ids(array_keys($n),true):[];
        foreach($n?:[] as $e=>$c){
            $uid=(int)($people[$e]->wp_user_id??0);
            if(!$uid)continue;
            $switched=switch_to_locale(get_user_locale($uid));
            $t=$text($uid,$c);
            $id=$t?$this->notify($uid,'journey',$t[0],$t[1],['url'=>$this->journey_url()]):0;
            if($switched)restore_previous_locale();
            if($id)$ids[]=(int)$id;
            if($t && !$id && $this->notification_in_app_allowed('journey')){$ok=false;break;}
        }
        if(!$ok || !$store->commit()){
            $store->rollback();self::$ews_push_queue=[];self::$ews_wa_queue=[];
            $this->notification_forget($ids);
            if($undo)$undo();
            return false;
        }
        $this->push_flush();
        if($this->whatsapp_on())$this->whatsapp_flush();
        return true;
    }

    /** With the daily clean-up: those who declined and the leavings that were taken back, after six months. Also while off. */
    public function journey_purge(){
        if(!$this->option('ews_journey_made'))return 0;
        $n=$this->journey_store()->purgeDeclined(gmdate('Y-m-d H:i:s',(int)strtotime(current_time('mysql').' UTC -'.Road::KEEP_MONTHS.' months')));
        if($n)$this->audit('journey_declined_deleted','settings',0,'kept '.Road::KEEP_MONTHS.' months');
        return $n;
    }
}
