<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Announcements\AnnouncementRules as Rules;
use WorkforceOne\Announcements\Audience;

/**
 * Company announcements (3.31.205, docs/tasks/announcements.md §4): sending. An announcement is saved with everyone it is for in one
 * transaction (from then on it is in their list); their notifications go from an outbox in batches of 50, each person's claim and
 * notification saved together, so a stop midway sends nobody twice and forgets nobody. The five-minute job sends the planned ones,
 * tells new employees, and reminds once, the day before "Confirm by". Behaviour: tests/e2e_announcements.py.
 */
trait EWS_Announcements_Send_Trait {

    /** ews_announcements_made: 1 the tables, 2 also the roles' default tick of ews_announce_manage (3.31.208). */
    private static $announce_made=2;

    /** The job, only while on (no query while off). */
    public function announce_schedule(){
        if(!$this->announce_on())return;
        if((int)get_option('ews_announcements_made')<self::$announce_made)$this->ews_with_lock('announce_roles',function(){
            // A site that had it on before the permission existed: the roles get its default tick, once. A tick removed by hand stays removed.
            wp_cache_delete('alloptions','options');
            if((int)get_option('ews_announcements_made')>=self::$announce_made)return;
            $this->ensure_roles_permissions();
            update_option('ews_announcements_made',self::$announce_made,true);
        },null,0);
        if(wp_next_scheduled('ews_announce_tick')===false)wp_schedule_event(time()+150,'ews_auto_five_minutes','ews_announce_tick');
    }

    /**
     * Sends one: claims it ($from: draft | planned), resolves who it is for now, and saves them with its first text.
     * @return array{0:string,1:int} the error ('' | changed | nobody | save) and how many people
     */
    private function announce_send_now($a,$scope,$from){
        $store=$this->announce_store();$now=current_time('mysql');$id=(int)$a->id;
        $r=$this->announce_resolve($a,$scope);
        if(!$r['in'])return ['nobody',0];
        $all=$this->announce_people();$rows=[];
        foreach(['in','no_account'] as $st)foreach($r[$st] as $e)$rows[]=['employee_id'=>$e,'user_id'=>$all[$e]['user'],'department_id'=>$all[$e]['dept'],'state'=>$st];
        if(!$this->announce_store()->begin())return ['save',0];
        if(!$store->save($id,(int)$a->rev,['status'=>'sent','scope'=>$scope,'sent_at'=>$now,'round_at'=>$now,'updated_at'=>$now,'last_employee_id'=>$this->announce_query()->lastEmployeeId()],[$from])){$this->announce_store()->rollback();return ['changed',0];}
        $ok=$store->addVersion(['announcement_id'=>$id,'version'=>(int)$a->version,'round'=>(int)$a->round,'title'=>(string)$a->title,'body'=>(string)$a->body,'photo_id'=>$a->photo_id,'pdf_id'=>$a->pdf_id,'edited_by'=>(int)$a->author_user_id,'created_at'=>$now])
            && $store->addPeople($id,$rows,'send','new',$now)!==false;
        if(!$ok || !$this->announce_store()->commit()){$this->announce_store()->rollback();return ['save',0];}
        $this->audit('announcement_sent','announcement',$id,count($r['in']).' people'.($r['no_account']?', '.count($r['no_account']).' without an app account':'').($scope==='team'?' (own team)':''));
        return ['',count($r['in'])];
    }

    /** Sends the waiting notifications, 50 at a time, until $deadline (or $batches). One run at a time; what is left goes with a job right after. */
    private function announce_dispatch($deadline,$batches=0){
        $failed=false;
        $this->ews_with_lock('announce_send',function()use($deadline,$batches,&$failed){
            for($i=0;time()<$deadline && (!$batches || $i<$batches);$i++){$r=$this->announce_batch(50);$failed=$r===null;if(!$r)break;}
        },null,0);
        if($this->announce_store()->outboxLeft(current_time('mysql'))){
            // After a database error, a minute later: never one try right after the other.
            if(!wp_next_scheduled('ews_announce_send'))wp_schedule_single_event(time()+($failed?60:0),'ews_announce_send');
            if(!$failed && !wp_doing_cron() && !(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) && function_exists('spawn_cron'))spawn_cron();
        }
    }

    public function announce_send_event(){
        if($this->announce_on())$this->announce_dispatch(time()+25);
    }

    /** @return bool|null whether there may be more; null: the database failed and nothing of it was kept */
    private function announce_batch($size){
        $store=$this->announce_store();$now=current_time('mysql');$today=substr($now,0,10);
        $rows=$store->outbox($now,$size);
        if(!$rows)return false;
        $anns=[];
        foreach($rows as $r)$anns[(int)$r->announcement_id]=null;
        foreach(array_keys($anns) as $id)$anns[$id]=$store->get($id);
        $people=$this->people_by_ids(array_map(function($r){return (int)$r->employee_id;},$rows),true);
        cache_users(array_values(array_filter(array_map(function($p){return (int)$p->wp_user_id;},$people))));
        $away=[];
        foreach($rows as $r)if((string)$r->todo==='remind')$away[]=(int)$r->employee_id;
        $away=$this->leave_approved_until($away,$today);
        $this->push_flush();   // what this request had waiting before is not this batch's
        if($this->whatsapp_on())$this->whatsapp_flush();
        $ok=$store->begin();
        // Who has read each one in the meantime: one read an announcement, not one a person (3.31.215).
        $done=[];
        if($ok){
            $by=[];
            foreach($rows as $r)$by[(int)$r->announcement_id][]=(int)$r->employee_id;
            foreach($by as $id=>$es)$done[$id]=$anns[$id]?array_flip($this->announce_query()->doneAmong($id,$es,(int)$anns[$id]->round,(bool)(int)$anns[$id]->important)):[];
        }
        foreach($ok?$rows:[] as $r){
            $a=$anns[(int)$r->announcement_id];$p=$people[(int)$r->employee_id]??null;$todo=(string)$r->todo;
            if($a && (string)$a->status==='paused')continue;   // paused since the list was read: it keeps its place
            $live=$a && Rules::state($a,$today)==='live' && $p && (int)$p->wp_user_id;
            // On leave: asked again tomorrow morning, and so on until they are back.
            if($live && $todo==='remind' && isset($away[(int)$r->employee_id])){$store->defer((int)$r->id,Rules::addDays($today,1).' '.Rules::REMIND_AT.':00');continue;}
            $took=$store->claim((int)$r->id,$todo,$now,$a?(int)$a->round:0);
            if($took===null){$ok=false;break;}
            if(!$took || !$live)continue;
            if(isset($done[(int)$a->id][(int)$r->employee_id]))continue;   // read in the meantime
            if(!$this->announce_tell((int)$p->wp_user_id,$a,$todo)){$ok=false;break;}
        }
        if(!$ok || !$store->commit()){
            // A database error (a deadlock with another save): nothing of this batch is kept, so nothing of it may leave either. The next
            // job sends it (review 2).
            $store->rollback();self::$ews_push_queue=[];self::$ews_wa_queue=[];
            return null;
        }
        // This batch's pushes and WhatsApp lines leave now: a stop later loses none of them.
        $this->push_flush();
        if($this->whatsapp_on())$this->whatsapp_flush();
        return count($rows)>=$size;
    }

    /** One person's notification, in their language. @return bool whether it was saved */
    private function announce_tell($uid,$a,$todo){
        $switched=switch_to_locale(get_user_locale($uid));
        $imp=(bool)(int)$a->important;$title=(string)$a->title;$text=str_replace('<','‹',Rules::excerpt((string)$a->body));   // plain text: the phone shows it as it is
        /* translators: %s: the announcement's title */
        if($todo==='again')$title=sprintf($imp?__('Changed, please confirm again: %s','workforce-one'):__('Changed: %s','workforce-one'),$title);
        elseif($todo==='remind'){
            /* translators: %s: the announcement's title */
            $title=sprintf($imp?__('Please read and confirm: %s','workforce-one'):__('Not read yet: %s','workforce-one'),$title);
            /* translators: %s: a day */
            if($imp && $a->confirm_by && (string)$a->confirm_by>=current_time('Y-m-d'))$text=sprintf(__('Confirm it by %s.','workforce-one'),$this->announce_day($a->confirm_by));
        }
        $id=$this->notify($uid,'announcement',$title,$text,['entity_id'=>(int)$a->id,'url'=>$this->announce_url(['ann'=>(int)$a->id]),'whatsapp'=>$imp]);
        if($switched)restore_previous_locale();
        return $id>0 || !$this->notification_in_app_allowed('announcement');
    }

    /** Its writer hears why a planned one was not sent, and what someone else did with theirs: withdrawn | paused | resumed | times. */
    private function announce_tell_writer($a,$why){
        $uid=$this->announce_author_uid($a);
        if(!$uid)return;
        $switched=switch_to_locale(get_user_locale($uid));
        $title=(string)$a->title;$m=null;$writes=$this->announce_level_of($uid)!=='';   // one who may not write any more cannot open its page
        /* translators: %s: the announcement's title */
        if($why==='withdrawn')$m=[sprintf(__('Withdrawn: %s','workforce-one'),$title),__('Someone who manages announcements withdrew it. It is no longer in anyone\'s list; who read it stays.','workforce-one')];
        /* translators: %s: the announcement's title */
        elseif($why==='paused')$m=[sprintf(__('Paused: %s','workforce-one'),$title),__('Someone who manages announcements paused it. Nobody sees it until they show it again.','workforce-one').($writes?' '.__('You can correct its text in the meantime.','workforce-one'):'')];
        /* translators: %s: the announcement's title */
        elseif($why==='resumed')$m=[sprintf(__('Shown again: %s','workforce-one'),$title),__('It is back in everyone\'s list as it was.','workforce-one')];
        /* translators: %s: the announcement's title */
        elseif($why==='times')$m=[sprintf(__('New times: %s','workforce-one'),$title),$this->announce_times_text($a)];
        if($m)$this->notify($uid,'announcement',$m[0],$m[1],['entity_id'=>(int)$a->id,'url'=>$this->announce_url($writes?['ann'=>(int)$a->id,'ann_act'=>'reads']:[]),'whatsapp'=>false]);
        else $this->notify($uid,'announcement',sprintf(/* translators: %s: the announcement's title */__('Not sent: %s','workforce-one'),(string)$a->title),$this->announce_stop_text($why),['entity_id'=>(int)$a->id,'url'=>$this->announce_url(['ann_tab'=>'sent']),'whatsapp'=>false]);
        if($switched)restore_previous_locale();
    }

    /** "Sends Thu 24 Dec, 9:00 am · Confirm by … · Shown until …" */
    private function announce_times_text($a){
        $t=[];
        /* translators: %s: day and time */
        if((string)$a->status==='planned')$t[]=sprintf(__('Sends %s','workforce-one'),$this->announce_when($a->send_at,true));
        /* translators: %s: a day */
        if($a->confirm_by)$t[]=sprintf(__('Confirm by %s','workforce-one'),$this->announce_day($a->confirm_by));
        /* translators: %s: a day */
        $t[]=$a->show_until?sprintf(__('Shown until %s.','workforce-one'),$this->announce_day($a->show_until)):__('No last day.','workforce-one');
        return implode(' · ',$t);
    }

    /** WP-Cron, every five minutes while on. */
    public function announce_tick(){
        if(!$this->announce_on()){wp_clear_scheduled_hook('ews_announce_tick');return;}
        $this->announce_send_planned();
        $this->announce_add_new();
        $this->announce_queue_reminders();
        $this->announce_dispatch(time()+25);
    }

    private function announce_send_planned(){
        $now=current_time('mysql');
        foreach($this->announce_store()->dueToSend($now) as $a){
            $uid=$this->announce_author_uid($a);$level=$this->announce_level_of($uid);
            $why='';
            // Also when its own last day passed while the site was asleep: nobody would see it (review 7).
            if(Rules::plannedLate((string)$a->send_at,$now) || ($a->show_until && (string)$a->show_until<substr($now,0,10)))$why='late';
            // Written for anyone, and its writer now has only their team: not sent, never silently made smaller.
            elseif($level==='')$why=$uid?'permission':'left';
            elseif((string)$a->scope==='all' && $level!=='all')$why='permission';
            if($why===''){
                [$e]=$this->announce_send_now($a,(string)$a->scope,'planned');
                if($e==='nobody')$why='nobody';
            }
            if($why!=='' && $this->announce_store()->save((int)$a->id,(int)$a->rev,['status'=>'stopped','stop_reason'=>$why,'updated_at'=>$now],['planned'])){
                $this->audit('announcement_stopped','announcement',(int)$a->id,$why);
                $this->announce_tell_writer($a,$why);
            }
        }
    }

    /** "New employees too": who joined the company since it was sent, and who has an app account now and had none. */
    private function announce_add_new(){
        $store=$this->announce_store();$q=$this->announce_query();$now=current_time('mysql');
        $open=$store->openToNew(substr($now,0,10));
        if(!$open)return;
        $last=$q->lastEmployeeId();
        foreach($open as $a){
            $id=(int)$a->id;$none=$q->withoutAccount($id);
            if($last<=(int)$a->last_employee_id && !$none)continue;
            if((string)$a->scope==='team' && $this->announce_level_of($this->announce_author_uid($a))==='')continue;   // its writer left, or may not any more
            $all=$this->announce_people();
            $r=Audience::resolve(Audience::clean(json_decode((string)$a->audience,true)),array_filter($all,function($e)use($a){return $e>(int)$a->last_employee_id;},ARRAY_FILTER_USE_KEY),
                (string)$a->scope==='all'?null:$this->announce_team_of((int)$a->author_employee_id),(int)$a->author_employee_id);
            $rows=[];
            foreach(['in','no_account'] as $st)foreach($r[$st] as $e)$rows[]=['employee_id'=>$e,'user_id'=>$all[$e]['user'],'department_id'=>$all[$e]['dept'],'state'=>$st];
            if($rows)$store->addPeople($id,$rows,'new','new',$now);
            $link=[];
            foreach($none as $e)if(!empty($all[$e]['user']))$link[$e]=$all[$e]['user'];
            if($link)$store->link($id,$link,$now);
        }
    }

    /** Once for each round, the day before "Confirm by" from 09:00: whoever has not confirmed and was told before today. */
    private function announce_queue_reminders(){
        $now=current_time('mysql');$today=substr($now,0,10);$store=$this->announce_store();
        foreach($store->reminderCandidates($today,Rules::addDays($today,1),$today) as $a){
            if(!Rules::reminderDue($a,$now))continue;
            $ids=[];
            // "Remind them" was pressed today: that was it.
            if(substr((string)$a->reminded_at,0,10)!==$today)foreach($this->announce_query()->notDone((int)$a->id,(int)$a->round,true) as $r)if($r->notified_at && substr((string)$r->notified_at,0,10)<$today)$ids[]=(int)$r->employee_id;
            $this->announce_store()->begin();
            if($store->markAutoReminded((int)$a->id,(int)$a->round) && $ids)$store->queue((int)$a->id,'remind',$ids,$now);
            $this->announce_store()->commit();
        }
    }

    /** The daily cleanup: a draft nobody touched for a week, with its files. Also while off. */
    public function announce_purge_drafts(){
        if(!$this->option('ews_announcements_made') || !$this->announce_store()->exists())return 0;
        // While the subscription pauses writing, a draft can't be touched: none is deleted then, nor in the week after (3.32.0).
        if($this->license_mode()!=='full'){update_option('ews_announce_drafts_paused',time(),false);return 0;}
        $paused=(int)get_option('ews_announce_drafts_paused');
        if($paused){
            if(time()-$paused<Rules::DRAFT_DAYS*DAY_IN_SECONDS)return 0;
            delete_option('ews_announce_drafts_paused');
        }
        $n=0;
        foreach($this->announce_store()->staleDrafts(gmdate('Y-m-d H:i:s',strtotime(current_time('mysql').' UTC')-Rules::DRAFT_DAYS*DAY_IN_SECONDS),200) as $a)if($this->announce_store()->deleteDraft((int)$a->id)){$this->announce_drop_files([(int)$a->photo_id,(int)$a->pdf_id]);$n++;}
        return $n;
    }
}
