<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\WhatsApp\ApprovalEligibility;
use WorkforceOne\WhatsApp\ApprovalSettings;
use WorkforceOne\WhatsApp\DecisionReply;
use WorkforceOne\WhatsApp\MessageText;
use WorkforceOne\WhatsApp\ReplyParser;

/**
 * W2 (3.31.179, docs/tasks/whatsapp-w2.md): approving leave requests by swipe-replying on WhatsApp. Off by default (its own switch,
 * under W1's), and each approver opts in on My Profile. A waiting leave level gets one prompt to its named approver (or the substitute
 * "for" a manager); the approver swipe-replies 1 to approve or 2 and a reason to reject. The decision is made by leave_decide() as that
 * approver, with the level posted, so every check of My approvals applies. No SQL here.
 */
trait EWS_WhatsApp_Approvals_Trait {

    /** @var array<string,mixed>|null */
    private $ews_wa_approvals=null;

    /** @return array{leave:int,max_days:float,daily:int,hours:int,on_at:int} */
    private function whatsapp_approvals(){
        if($this->ews_wa_approvals===null)$this->ews_wa_approvals=ApprovalSettings::get(get_option('ews_whatsapp_approvals'));
        return $this->ews_wa_approvals;
    }

    /** W2 is on: WhatsApp on, the switch on, the table there. Reads nothing while WhatsApp is off. */
    public function whatsapp_w2_on(){
        return $this->whatsapp_on() && !empty($this->whatsapp_approvals()['leave']) && $this->whatsapp_store()->tokensReady();
    }

    /** An approver whose account may still decide: an active employee, or an administrator with no employee record. */
    private function whatsapp_account_ok($uid){
        if($this->people_employee_by_user((int)$uid))return true;
        return !$this->people_user_is_linked((int)$uid) && user_can((int)$uid,'manage_options');
    }

    // ------------------------------------------------------------------ prompts

    /**
     * The leave levels now waiting for these approvers that have no prompt yet: a prompt each when allowed, otherwise a closed record
     * (why not), so a level is judged once. $baseline: the levels already waiting when someone opts in or W2 is switched on are
     * recorded as "before" and get no prompt (owner, 2026-12-06: only new ones). Also closes the prompts of levels that moved on.
     * @param list<int> $uids @return array<int,array{leave:array<int,int>,req:array<int,int>}> per approver: open prompts by leave id
     *         and by approval request id => the prompt's outbox id
     */
    public function whatsapp_approval_scan(array $uids,$baseline=false){
        if(!$uids||!$this->whatsapp_w2_on())return [];
        $store=$this->whatsapp_store();$s=$this->whatsapp_approvals();$ws=$this->whatsapp_settings();$now=time();
        $lidOff=$this->whatsapp_lid_made()&&!$this->whatsapp_lid_on();   // code-linked people get no prompt while their replies are not read (3.31.181)
        $contacts=array_filter($store->contactsOf($uids),function($c)use($lidOff){return !empty($c->approve)&&$c->state==='confirmed'&&!($lidOff&&($c->linked_via??'')==='lid');});
        if(!$contacts)return [];
        $uids=array_keys($contacts);
        $rows=$this->services()->approvalReads()->waitingForUsers('vacation',['leave'],$uids);
        $pairs=$store->stepPairs($uids);
        $facts=[];$out=[];
        foreach($rows as $r){
            $uid=(int)$r->approver_wp_user_id;$key=(int)$r->step_id.':'.$uid;
            if(isset($pairs[$key]))continue;
            $c=$contacts[$uid]??null;
            if(!$c)continue;
            $base=['user_id'=>$uid,'number_hash'=>(string)$c->number_hash,'entity_type'=>(string)$r->entity_type,'entity_id'=>(int)$r->entity_id,
                'approval_request_id'=>(int)$r->approval_request_id,'step_id'=>(int)$r->step_id,'expires_at'=>$this->whatsapp_utc($now+(int)$s['hours']*3600)];
            // Only levels that reached the approver after they opted in and after it was switched on (owner, 2026-12-06): pending_since
            // is the site's local time; a level moved up starts again. The "before" records keep this when the old records are purged.
            $since=$r->pending_since?(int)strtotime(get_gmt_from_date((string)$r->pending_since).' UTC'):0;
            $from=max((int)$s['on_at'],!empty($c->approve_at)?(int)strtotime((string)$c->approve_at.' UTC'):0);
            if($baseline||$since<$from){$store->issueToken($base+['state'=>'void','outcome'=>'before']);continue;}
            $eid=(int)$r->entity_id;
            if(!array_key_exists($eid,$facts))$facts[$eid]=$this->leave_prompt_facts($eid);
            $why=ApprovalEligibility::why($c,$s,$uid,$facts[$eid],$this->whatsapp_needs_reconfirm($c,$ws),$this->whatsapp_account_ok($uid),
                $store->promptsSince($uid,$this->whatsapp_day_start_utc()));
            if($why==='gone')continue;
            if($why!==''){$store->issueToken($base+['state'=>'void','outcome'=>$why]);continue;}   // judged once: in the app
            $tid=$store->issueToken($base);
            if(!$tid)continue;   // another run issued it
            $text=$this->whatsapp_prompt_text($uid,$facts[$eid],$r,$now+(int)$s['hours']*3600);
            // The message stops being worth sending half an hour before its prompt does.
            $oid=$store->queue(['user_id'=>$uid,'kind'=>'approval','category'=>'leave_approval','body'=>$text,'body_hash'=>hash('sha256',$text),
                'expires_at'=>$this->whatsapp_utc($now+max(1800,(int)$s['hours']*3600-1800)),'next_try_at'=>$this->whatsapp_utc($now),'token_id'=>$tid]);
            if(!$oid){$store->updateToken($tid,['state'=>'void','outcome'=>'failed']);continue;}
            $store->updateToken($tid,['outbox_id'=>$oid]);
            // Issued now: the short line about the same request in this batch is replaced by it (owner OQ12); a later reminder is not.
            $out[$uid]['leave'][(int)$r->entity_id]=$oid;
            $out[$uid]['req'][(int)$r->approval_request_id]=$oid;
        }
        $this->whatsapp_close_stale($store->openTokensFor($uids));
        return $out;
    }

    /**
     * Open prompts whose level is no longer this approver's: "decided" when the request waits for nobody, "moved" when another level
     * or person has it (review W2, 6 and 8: judged from the level itself, never from a list that may be cut). One read. @param list<object> $open
     */
    private function whatsapp_close_stale(array $open){
        if(!$open)return;
        $cur=$this->services()->approvalReads()->currentSteps(array_map(function($t){return (int)$t->approval_request_id;},$open));
        foreach($open as $t){
            $why=$this->whatsapp_token_stale($t,$cur[(int)$t->approval_request_id]??null);
            if($why!=='')$this->whatsapp_store()->updateToken((int)$t->id,['state'=>'void','outcome'=>$why]);
        }
    }

    /** '' while the prompt's level is still this approver's (by name), else decided | moved. @param object|null $step the request's open level */
    private function whatsapp_token_stale($t,$step){
        if(!$step)return 'decided';
        return (int)$step->id===(int)$t->step_id&&(int)$step->approver_wp_user_id===(int)$t->user_id&&empty($step->rerouted)?'':'moved';
    }

    /** "Workforce One · Leave approval: Sara Ali asks for Annual leave · 3 days · 12–14 Dec (level 1 of 2, for Hesham). …" */
    private function whatsapp_prompt_text($uid,array $f,$row,$until){
        $switched=switch_to_locale(get_user_locale((int)$uid));
        $days=(float)$f['days'];
        /* translators: %s: number of days */
        $days_txt=sprintf(_n('%s day','%s days',(int)ceil($days),'workforce-one'),number_format_i18n($days,floor($days)==$days?0:1));
        /* translators: 1: employee, 2: leave type, 3: days, 4: dates */
        $line=sprintf(__('%1$s asks for %2$s · %3$s · %4$s','workforce-one'),$f['name'],$f['type'],$days_txt,$f['range']);
        $level=[];
        /* translators: 1: this level, 2: number of levels */
        if((int)$row->levels>1)$level[]=sprintf(__('level %1$d of %2$d','workforce-one'),(int)$row->step_order,(int)$row->levels);
        if((int)$row->for_employee_id){$for=$this->people_employee((int)$row->for_employee_id);/* translators: %s: the manager away */if($for)$level[]=sprintf(__('for %s','workforce-one'),$for->name);}
        if($level)$line.=' ('.implode(', ',$level).')';
        $line.='.';
        // Only that there is more to see in the app (owner OQ11): never the reason, the balance or the files.
        $warn=[];
        if((int)$f['files'])$warn[]=sprintf(/* translators: %d: files */_n('%d file attached','%d files attached',(int)$f['files'],'workforce-one'),(int)$f['files']);
        if(!empty($f['om']))$warn[]=__('the office minimum would not be met','workforce-one');
        if(!empty($f['limit']))$warn[]=__('more people on leave than the limit','workforce-one');
        if(!empty($f['closed']))$warn[]=__('the days are closed for leave now','workforce-one');
        if((int)$f['away'])$warn[]=sprintf(/* translators: %d: people */_n('%d other in the department away','%d others in the department away',(int)$f['away'],'workforce-one'),(int)$f['away']);
        /* translators: %s: what else to look at */
        if($warn)$line.=' '.sprintf(__('(%s: open the app to see.)','workforce-one'),implode(', ',$warn));
        /* translators: %s: day and time */
        $line.=' '.sprintf(__('Swipe-reply to this message: 1 to approve, or 2 and the reason to reject. Valid until %s.','workforce-one'),wp_date('j M H:i',(int)$until));
        $link=$this->whatsapp_settings()['include_link']?$this->app_view_url($this->my_approvals_enabled()?'approvals':'vacation'):'';
        $text=MessageText::compose(__('Leave approval','workforce-one'),'',$link!==''?$line.' '.__('Open:','workforce-one'):$line,$link,MessageText::MAX);
        if($switched)restore_previous_locale();
        return $text;
    }

    // ------------------------------------------------------------------ a swipe-reply

    /**
     * 1 or 2 sent as a swipe-reply to a prompt (or not): the decision, made as the approver, and the answer. Runs in the minute job,
     * under its poll lock; the inbound message was claimed once and the token is claimed once. $at: when it was sent (honoured when
     * sent before the prompt expired, owner OQ9).
     * @param array<string,mixed> $m the received message (reply_to, reply_ext)
     */
    private function whatsapp_command($c,array $m,$kind,$reason,$at,$now,$key,$fromHash=null){
        $store=$this->whatsapp_store();$uid=(int)$c->user_id;
        $fromHash=$fromHash!==null?(string)$fromHash:(string)$c->number_hash;   // who sent it: the number's hash, or a hidden id's (3.31.181)
        // Someone who never turned it on: any other message, as in W1 (no how-to for an employee's "ok"; review W2, 3).
        if(empty($c->approve)){$store->updateInbound($key,['kind'=>'other']);return;}
        $store->updateInbound($key,['kind'=>$kind===ReplyParser::APPROVE?'approve':($kind===ReplyParser::REJECT?'reject':'unclear')]);
        if($c->state!=='confirmed')return;   // paused, stopped or waiting for START: nothing is sent to them
        $once=function($what)use($store,$key,$now,$uid,$fromHash){   // an answer that is not a decision: at most once an hour
            $store->updateInbound($key,['kind'=>'hint']);
            if($store->inboundCount($fromHash,'hint',$this->whatsapp_utc($now-3600))<=1)$this->whatsapp_decision_reply($uid,$what);
        };
        if($this->whatsapp_needs_reconfirm($c,$this->whatsapp_settings())){$once('app');return;}
        $t=$m['reply_to']!==''||$m['reply_ext']!==''?$store->tokenByReply($uid,[$m['reply_to'],$m['reply_ext']]):null;
        if(!$t){if($kind!==ReplyParser::OTHER)$once('hint');return;}   // not a swipe on a prompt: how to do it, never a decision
        // A swipe on a prompt that is neither 1 nor 2 (such as "لا مانع"): what to send; never a guess (review W2, 1).
        if($kind===ReplyParser::OTHER){if($t->state==='open')$once('hint');return;}
        if($t->state!=='open'){$this->whatsapp_decision_reply($uid,in_array($t->state,['used','claimed'],true)?'already':($t->outcome==='moved'?'moved':($t->outcome==='decided'?'decided':'expired')));return;}
        $sent=$at?min($at,$now):$now;
        // Linked by the code alone (owner O2): the typed number is unproven, so only the hidden id decides; the prompt stays open.
        if(($c->linked_via??'')==='lid'&&!hash_equals((string)($c->lid_hash??''),$fromHash)){$this->whatsapp_decision_reply($uid,'expired');return;}
        if(!hash_equals((string)$t->number_hash,(string)$c->number_hash)){$store->updateToken((int)$t->id,['state'=>'void','outcome'=>'number']);$this->whatsapp_decision_reply($uid,'expired');return;}
        if(strtotime((string)$t->expires_at.' UTC')<=$sent){$store->updateToken((int)$t->id,['state'=>'expired','outcome'=>'expired']);$this->whatsapp_decision_reply($uid,'expired');return;}
        if(!$this->whatsapp_w2_on()||empty($c->approve)){$this->whatsapp_decision_reply($uid,'off');return;}
        if(!$this->whatsapp_account_ok($uid)){$store->updateToken((int)$t->id,['state'=>'void','outcome'=>'access']);$this->whatsapp_decision_reply($uid,'access');return;}
        // The level must still be this approver's, by name (owner Q3/Q4: never the manager away, never an administrators' level).
        $stale=$this->whatsapp_token_stale($t,$this->approval_current_step((int)$t->approval_request_id));
        if($stale!==''){$store->updateToken((int)$t->id,['state'=>'void','outcome'=>$stale]);$this->whatsapp_decision_reply($uid,$stale);return;}
        if($store->decisionsSince($uid,$this->whatsapp_day_start_utc())>=(int)$this->whatsapp_approvals()['daily']){$this->whatsapp_decision_reply($uid,'cap');return;}
        if(!$store->claimToken((int)$t->id,$this->whatsapp_utc($now))){$this->whatsapp_decision_reply($uid,'already');return;}
        $decision=$kind===ReplyParser::APPROVE?'approve':'reject';
        $r=$this->whatsapp_decide_as($uid,(int)$t->entity_id,$decision,(string)$reason,(int)$t->step_id);
        $map=DecisionReply::map((string)$r['code'],(string)$r['outcome']);
        $store->updateToken((int)$t->id,$map['state']==='used'?['state'=>'used','outcome'=>$map['outcome'],'used_at'=>$this->whatsapp_utc($now)]
            :($map['state']==='open'?['state'=>'open','claimed_at'=>null]:['state'=>'void','outcome'=>$map['outcome']]));
        $f=$map['state']==='used'?$this->leave_brief((int)$t->entity_id):null;
        $this->whatsapp_decision_reply($uid,$map['reply'],$f);
        $this->whatsapp_audit_as($uid,$map['state']==='used'?'whatsapp_decision':'whatsapp_refused','leave #'.(int)$t->entity_id.' · step '.(int)$t->step_id.' · '.$decision.' → '.($map['outcome']?:$map['reply']).' · token #'.(int)$t->id);
        if($map['state']==='used'){
            // So a lost phone is noticed (owner OQ10): in the app only, never on WhatsApp.
            $who=$f?$f['name']:'';
            $this->notify($uid,'system',$decision==='approve'?__('You approved a leave from WhatsApp','workforce-one'):__('You rejected a leave from WhatsApp','workforce-one'),
                /* translators: 1: employee, 2: dates */
                sprintf(__('%1$s · %2$s. If this was not you, turn off approving from WhatsApp on My Profile and tell your administrator.','workforce-one'),$who,$f?$f['range']:''),
                ['url'=>$this->app_view_url('profile'),'push'=>false,'whatsapp'=>false]);
        }
    }

    /**
     * leave_decide() as the approver, the level posted as the one the prompt was for (LevelGuard), and " · from WhatsApp" on the
     * module's own audit rows. The current user is always restored. @return array{code:string,outcome:string}
     */
    private function whatsapp_decide_as($uid,$leave_id,$decision,$reason,$step_id){
        $prev=get_current_user_id();
        wp_set_current_user((int)$uid);
        $this->my_approvals_memo=null;
        $this->audit_channel=' · from WhatsApp';
        try{
            return $this->leave_decide((int)$leave_id,$decision,$reason,(int)$step_id);
        }catch(\Throwable $e){
            // A failure inside the leave's transaction must not leave it open for the rest of the minute job (review W2, 5).
            global $wpdb;$wpdb->query('ROLLBACK');
            error_log('Workforce One WhatsApp decision: '.$e->getMessage());   // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return ['code'=>'save','outcome'=>''];
        }finally{
            $this->audit_channel='';
            wp_set_current_user($prev);
            $this->my_approvals_memo=null;
        }
    }

    /** The answer to a command, in the approver's language; sent even when the command was read late (it answers their own action). */
    private function whatsapp_decision_reply($uid,$what,$f=null){
        $switched=switch_to_locale(get_user_locale((int)$uid));
        $who=$f?MessageText::firstName((string)$f['name']):'';
        $link=$this->app_view_url($this->my_approvals_enabled()?'approvals':'vacation');
        $lines=[
            /* translators: 1: employee, 2: dates */
            'approved'=>$f?sprintf(__('Done: %1$s\'s leave (%2$s) is approved.','workforce-one'),$who,$f['range']):__('Done: approved.','workforce-one'),
            /* translators: %s: employee */
            'rejected'=>$f?sprintf(__('Done: rejected. %s is told.','workforce-one'),$who):__('Done: rejected.','workforce-one'),
            'advanced'=>__('Approved. It moved to the next level.','workforce-one'),
            'decided'=>__('This request is no longer waiting for a decision.','workforce-one'),
            'moved'=>__('This request moved to another level or person; nothing was changed.','workforce-one'),
            'already'=>__('This request was already decided.','workforce-one'),
            'expired'=>__('This approval message is no longer valid. Decide it in the app:','workforce-one').' '.$link,
            'access'=>__('You can no longer decide this one here. Open the app:','workforce-one').' '.$link,
            'note'=>__('A reason is needed to reject: swipe-reply to the request message again with 2 and the reason.','workforce-one'),
            'failed'=>__('Not saved. Open the app to see why:','workforce-one').' '.$link,
            'cap'=>__('You reached today\'s limit for decisions from WhatsApp. Decide it in the app:','workforce-one').' '.$link,
            'hint'=>__('To decide a leave, swipe-reply to the request message itself and send 1 to approve, or 2 and the reason to reject.','workforce-one'),
            'off'=>__('Approving from WhatsApp is off. Open the app:','workforce-one').' '.$link,
            'app'=>__('Confirm your number again on My Profile, then decide in the app:','workforce-one').' '.$link,
        ];
        $text=MessageText::compose(__('Leave approval','workforce-one'),'',$lines[$what]??$lines['failed'],'',MessageText::MAX);
        if($switched)restore_previous_locale();
        $this->whatsapp_queue_row((int)$uid,'reply','leave_approval',$text,$this->whatsapp_utc(time()+1800));
    }

    // ------------------------------------------------------------------ settings

    /** The approvals block of the WhatsApp card (only while WhatsApp is on). @return array<string,mixed> */
    private function whatsapp_approvals_view(){
        $s=$this->whatsapp_approvals();
        return ['s'=>$s,'approvers'=>$s['leave']&&$this->whatsapp_store()->tokensReady()?count($this->whatsapp_store()->approvers()):0,
            'log_url'=>add_query_arg(['kind'=>'leave_approval'],admin_url('admin.php?page=ews31-whatsapp-log'))];
    }

    /**
     * Feature Configuration → the approvals block: the values, or an error code. Only site administrators change it, and only while
     * WhatsApp stays on. @return array<string,mixed>|string|null null: not posted
     */
    private function whatsapp_approvals_validate(array $post,$wa_on){
        if(empty($post['wa_approve_present'])||!current_user_can('manage_options'))return null;
        $was=$this->whatsapp_approvals();
        $v=ApprovalSettings::fromPost($post,$was,time());
        if(is_string($v))return $v;
        if(!$wa_on&&$was['leave'])$v['leave']=0;   // WhatsApp turned off: approving from it goes off with it
        if($v['leave']&&!$wa_on)return 'wa_approve_needs_wa';
        if($v['leave']&&!$this->whatsapp_store()->tokensReady()&&!$this->whatsapp_store()->ensureTokens())return 'wa_table';
        return $v;
    }

    private function whatsapp_approvals_save(array $v){
        $was=$this->whatsapp_approvals();
        if($v==$was)return;
        update_option('ews_whatsapp_approvals',$v,false);
        $this->ews_wa_approvals=null;
        if(!$v['leave']&&$was['leave'])$this->whatsapp_store()->voidAllTokens('off');
        // Switched on again: what is already waiting for those who opted in before gets no prompt (only new ones).
        if($v['leave']&&!$was['leave'])$this->whatsapp_approval_scan($this->whatsapp_store()->approvers(),true);
        $this->audit('whatsapp_approvals_update','settings',0,'WhatsApp leave approvals: '.($v['leave']?'on':'off').'; up to '.$v['max_days'].' days; '.$v['daily'].' a day; '.$v['hours'].' h');
    }

    // ------------------------------------------------------------------ My Profile

    /** Whether My Profile shows the approvals line to this person: W2 on and they are, or were, an approver. */
    private function whatsapp_approvals_offer($uid){
        if(!$this->whatsapp_w2_on())return false;
        // Linked by the code alone while hidden numbers are off: their replies are not read, so no approving (owner O1, 3.31.181).
        if($this->whatsapp_lid_made()&&!$this->whatsapp_lid_on()&&(string)($this->whatsapp_store()->contactByUser((int)$uid)->linked_via??'')==='lid')return false;
        return $this->services()->approvalReads()->hasAnyStep((int)$uid);
    }

    /** The person turns approving from WhatsApp on or off (My Profile, with the kinds). */
    private function whatsapp_approvals_optin($uid,$on){
        $store=$this->whatsapp_store();
        $c=$store->contactByUser((int)$uid);
        if(!$c||(bool)$on===(bool)($c->approve??0))return;
        if($on&&!$this->whatsapp_approvals_offer($uid))return;
        $store->saveContact((int)$uid,['approve'=>$on?1:0,'approve_at'=>$on?$this->whatsapp_utc():null]);
        if($on)$this->whatsapp_approval_scan([(int)$uid],true);   // only levels that reach them from now on
        else $store->voidTokens((int)$uid,'optout');
        $this->audit($on?'whatsapp_approvals_optin':'whatsapp_approvals_optout','whatsapp',(int)$uid,$on?'Approving leave from WhatsApp: on':'Approving leave from WhatsApp: off');
    }
}
