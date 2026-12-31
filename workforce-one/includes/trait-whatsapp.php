<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Support\SecretBox;
use WorkforceOne\WhatsApp\Codes;
use WorkforceOne\WhatsApp\Eligibility;
use WorkforceOne\WhatsApp\MessageText;
use WorkforceOne\WhatsApp\Pacing;
use WorkforceOne\WhatsApp\PhoneNumber;
use WorkforceOne\WhatsApp\PollWindow;
use WorkforceOne\WhatsApp\ReplyParser;
use WorkforceOne\WhatsApp\UmGateway;
use WorkforceOne\WhatsApp\WhatsAppSettings;

/**
 * WhatsApp notifications, W1 (3.31.178, docs/tasks/whatsapp.md §12–13 and the owner's answers). Off by default: while off, the
 * switch is read from the options WordPress already loaded (no query), no table exists, nothing is queued and no request leaves.
 *
 * Unlimited Messaging (Free plan) sends from the company's linked WhatsApp number; received messages are read every minute
 * (no webhook). An employee links their own number: they type it on My Profile and send "START code" from it. Messages carry a
 * neutral line, never a notification's own text. Approvals by reply come in later releases, one per approval type.
 */
trait EWS_WhatsApp_Trait {

    /** Kinds shown on My Profile as one line with another (kind => the line's kind). @return array<string,string> */
    private function whatsapp_kind_alias(){ return ['vacation'=>'leave']; }

    /** @var list<array{0:int,1:string,2:string,3:string}> notifications waiting for the end of the request (user, kind, link, message) */
    private static $ews_wa_queue=[];
    /** @var bool|null */
    private $ews_wa_on=null;

    private function whatsapp_store(){ return $this->services()->whatsApp(); }

    /** On: the switch (read from the autoloaded options, so a site that never turned it on runs no query) and the tables. */
    public function whatsapp_on(){
        if($this->ews_wa_on===null){
            $all=wp_load_alloptions();
            // The plan lock too (licensing, phase 5): this reads the loaded options, past the pre_option filter.
            $this->ews_wa_on=!empty($all['ews_feature_whatsapp']) && !$this->license_feature_locked('whatsapp') && $this->whatsapp_store()->exists();
        }
        return $this->ews_wa_on;
    }

    /** Keys from the wp-config salts (never stored): gateway (the API key), number (sealing numbers), hash (number and code hashes). */
    private function whatsapp_secret($purpose){
        $salt=defined('AUTH_SALT') && AUTH_SALT ? AUTH_SALT : wp_salt('auth');
        return hash_hmac('sha256','whatsapp-'.$purpose.'-v1',hash('sha256',$salt.'|workforce-one|whatsapp-v1',true),true);
    }

    private function whatsapp_key(){
        $sealed=(string)get_option('ews_whatsapp_key','');
        return $sealed===''?'':(string)(SecretBox::open($sealed,$this->whatsapp_secret('gateway'))??'');
    }

    /** 'none' | 'set' | 'nosodium' | 'unreadable' */
    private function whatsapp_key_state(){
        $sealed=(string)get_option('ews_whatsapp_key','');
        if($sealed==='')return 'none';
        if(!SecretBox::available())return 'nosodium';
        return SecretBox::open($sealed,$this->whatsapp_secret('gateway'))===null?'unreadable':'set';
    }

    private function whatsapp_settings(){ return WhatsAppSettings::get($this->option('ews_whatsapp_settings')); }

    /** @return array{account_id:string,phone:string,name:string} */
    private function whatsapp_gateway(){
        $g=$this->option('ews_whatsapp_gateway');
        $g=is_array($g)?$g:[];
        return ['account_id'=>(string)($g['account_id']??''),'phone'=>(string)($g['phone']??''),'name'=>(string)($g['name']??'')];
    }

    /** @return array<string,mixed> */
    private function whatsapp_health(){
        $h=$this->option('ews_whatsapp_health');
        return is_array($h)?$h:[];
    }

    private function whatsapp_health_set(array $changes){
        update_option('ews_whatsapp_health',array_merge($this->whatsapp_health(),$changes),false);
    }

    private function whatsapp_number_hash($e164){ return hash_hmac('sha256','number|'.$e164,$this->whatsapp_secret('hash')); }

    private function whatsapp_number_open($contact){
        $s=(string)($contact->number_sealed??'');
        return $s===''?'':(string)(SecretBox::open($s,$this->whatsapp_secret('number'))??'');
    }

    private function whatsapp_utc($ts=null){ return gmdate('Y-m-d H:i:s',$ts===null?time():(int)$ts); }

    /** The start of the site's day (local midnight) as UTC. */
    private function whatsapp_day_start_utc(){
        $local=new \DateTime('today',wp_timezone());
        return gmdate('Y-m-d H:i:s',$local->getTimestamp());
    }

    /**
     * One request to the gateway. @param array<string,mixed> $req UmGateway's
     * @return array{0:int,1:string,2:string,3:string} status (0: not reached), body, Retry-After, why it was not reached (never the key)
     */
    private function whatsapp_http(array $req,$deadline=0){
        $timeout=(int)$req['timeout'];
        if($deadline)$timeout=max(2,min($timeout,$deadline-time()));
        $args=['method'=>$req['method'],'timeout'=>$timeout,'redirection'=>0,'sslverify'=>true,'headers'=>$req['headers'],'limit_response_size'=>$req['method']==='GET'?1048576:65536];
        if($req['body']!=='')$args['body']=$req['body'];
        $res=wp_remote_request($req['url'],$args);
        if(is_wp_error($res))return [0,'','',UmGateway::errorText((string)$res->get_error_message(),$this->whatsapp_key())];
        return [(int)wp_remote_retrieve_response_code($res),(string)wp_remote_retrieve_body($res),implode(',',(array)wp_remote_retrieve_header($res,'retry-after')),''];
    }

    // ------------------------------------------------------------------ notifications into the outbox

    /**
     * The Sign In reminder of Smart Nudges (a phone push, not an in-app notification) on WhatsApp too (owner, 2026-12-06), for a
     * person who linked their number and wants it, when the administrator turned the kind on. @return bool whether it will be sent
     */
    public function whatsapp_nudge($uid,$message,$url){
        if(!$this->whatsapp_on())return false;
        $c=$this->whatsapp_store()->contactsOf([(int)$uid])[(int)$uid]??null;
        if(Eligibility::why($c,$this->whatsapp_policy(),$this->whatsapp_settings(),'smart_nudge',time())!=='')return false;
        $this->whatsapp_queue_notify((int)$uid,'smart_nudge',(string)$url,(string)$message,0);
        return true;
    }

    /** Called at the end of notify(): remembers it for the end of the request (nothing is written inside the caller's work). */
    private function whatsapp_queue_notify($user_id,$category,$link,$message='',$nid=0,$entity='',$entity_id=0){
        if(!self::$ews_wa_queue)add_action('shutdown',[$this,'whatsapp_flush'],2);
        // The message is kept only for the kinds that send it as it is (the schedule); every other kind gets a neutral line.
        self::$ews_wa_queue[]=[(int)$user_id,(string)$category,(string)$link,in_array((string)$category,WhatsAppSettings::FULL_TEXT,true)?(string)$message:'',(int)$nid,(string)$entity,(int)$entity_id];
    }

    /** Shutdown: the request's notifications become WhatsApp messages for the people who linked their number and want that kind. */
    public function whatsapp_flush(){
        $batch=self::$ews_wa_queue;
        self::$ews_wa_queue=[];
        if(!$batch||!$this->whatsapp_on())return;
        $this->whatsapp_schema_ready();
        global $wpdb;
        $suppress=$wpdb->suppress_errors(true);
        try{
            $policy=$this->whatsapp_policy();
            $s=$this->whatsapp_settings();
            $contacts=$this->whatsapp_store()->contactsOf(array_map(function($x){return $x[0];},$batch));
            $queued=0;$tally=[];
            // W2: the approvers in this batch who opted in get their leave prompts now; a prompt replaces the short "waiting for you"
            // line about the same request (owner OQ12). Nothing is read while W2 is off or nobody in the batch opted in.
            $prompts=[];
            $approvers=array_keys(array_filter($contacts,function($c){return !empty($c->approve);}));
            if($approvers&&$this->whatsapp_w2_on())$prompts=$this->whatsapp_approval_scan($approvers);
            if($prompts)$queued++;
            foreach($batch as [$uid,$category,$link,$message,$nid,$entity,$entity_id]){
                $p=$prompts[$uid]??null;
                $oid=$p?(in_array($entity,['vacation','leave'],true)?($p['leave'][$entity_id]??0):($entity==='approval'?($p['req'][$entity_id]??0):0)):0;
                if($oid){
                    $tally['as_prompt|'.$category]=($tally['as_prompt|'.$category]??0)+1;
                    if($nid)$this->whatsapp_store()->update($oid,['nid'=>(int)$nid]);
                    continue;
                }
                // Not sent: counted per day, reason and kind, never a row per notification (docs/tasks/whatsapp-log.md §1).
                $why=Eligibility::why($contacts[$uid]??null,$policy,$s,(string)$category,time());
                if($why!==''){$tally[$why.'|'.$category]=($tally[$why.'|'.$category]??0)+1;continue;}
                $text=$this->whatsapp_notify_text($uid,$category,$s['include_link']?$link:'',$message);
                $expires=WhatsAppSettings::expiry((string)$category,time(),(new \DateTimeImmutable('tomorrow',wp_timezone()))->getTimestamp(),(int)$s['notify_ttl_hours']);
                if($this->whatsapp_queue_row($uid,'notify',$category,$text,$this->whatsapp_utc($expires),(int)$nid))$queued++;
            }
            if($tally)$this->whatsapp_store()->tally(current_time('Y-m-d'),$tally);   // one statement for the whole request
            if($queued)$this->whatsapp_kick();
        }catch(\Throwable $e){
            update_option('ews_whatsapp_health',array_merge($this->whatsapp_health(),['last_error'=>'flush: '.substr($e->getMessage(),0,120)]),false);
        }finally{
            $wpdb->suppress_errors($suppress);
        }
    }

    /** The administrator's WhatsApp column (Notification Settings). @return array<string,int> */
    private function whatsapp_policy(){
        return WhatsAppSettings::policy($this->option('ews_whatsapp_policy'),array_keys($this->notification_policy_categories()));
    }

    /** How many of these people a kind reaches on WhatsApp now (Announcements, "Check, then send"). @param list<int> $uids @return array{people:int,daily:int}|null null while off; daily: the most the site sends in a day */
    public function whatsapp_reach(array $uids,$category){
        if(!$this->whatsapp_on())return null;
        $policy=$this->whatsapp_policy();$s=$this->whatsapp_settings();$n=0;
        foreach(array_chunk($uids,500) as $c){
            $contacts=$this->whatsapp_store()->contactsOf($c);
            foreach($c as $u)if(Eligibility::why($contacts[$u]??null,$policy,$s,(string)$category,time())==='')$n++;
        }
        return ['people'=>$n,'daily'=>(int)$s['site_daily']];
    }

    private function whatsapp_queue_row($uid,$kind,$category,$text,$expires,$nid=0){
        $id=$this->whatsapp_store()->queue(['user_id'=>(int)$uid,'kind'=>$kind,'category'=>substr((string)$category,0,30),'body'=>$text,
            'body_hash'=>hash('sha256',$text),'expires_at'=>$expires,'next_try_at'=>$this->whatsapp_utc(),'nid'=>(int)$nid]);
        return $id>0;
    }

    /** The lines still waiting for these notifications: held (hold), given their time again (release), or dropped (drop). @param list<int> $nids */
    private function whatsapp_requeue(array $nids,$what,$reason=''){
        if(!$nids)return;
        $now=time();$until=$now+($what==='hold'?YEAR_IN_SECONDS:($what==='release'?(int)$this->whatsapp_settings()['notify_ttl_hours']*3600:0));
        $this->whatsapp_store()->requeueFor($nids,$what==='drop'?'expired':'queued',(string)$reason,$this->whatsapp_utc($what==='hold'?$until:$now),$this->whatsapp_utc($until));
    }

    /** Sends now from a cron job; otherwise a single event right away. */
    private function whatsapp_kick(){
        if(wp_doing_cron()){$this->whatsapp_send_due(time()+20);return;}
        if(!wp_next_scheduled('ews_whatsapp_send'))wp_schedule_single_event(time(),'ews_whatsapp_send');
        if(!(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) && function_exists('spawn_cron'))spawn_cron();
    }

    /** The short label of a notification kind, in the reader's language. */
    private function whatsapp_kind_label($category){
        $l=['schedule'=>__('Schedule','workforce-one'),'leave'=>__('Leave','workforce-one'),'vacation'=>__('Vacation','workforce-one'),
            'early_leave'=>__('Early leave','workforce-one'),'overtime'=>__('Overtime','workforce-one'),'swap'=>__('Shift swap','workforce-one'),
            'correction'=>__('Attendance correction','workforce-one'),'system'=>__('Approval needed','workforce-one'),'task'=>__('Tasks','workforce-one'),
            'payroll'=>__('Payroll','workforce-one'),'signout_reminder'=>__('Sign-out reminder','workforce-one'),'smart_nudge'=>__('Sign-in reminder','workforce-one'),'announcement'=>__('Announcement','workforce-one'),'journey'=>__('Employee journey','workforce-one'),'attendance'=>__('Attendance','workforce-one'),'leave_approval'=>__('Leave approval','workforce-one')];
        return $l[$category]??__('Workforce One','workforce-one');
    }

    /** A neutral line for a kind: what happened, never the details (owner: never the notification's own text). */
    private function whatsapp_neutral_line($category,$seed){
        $lines=[
            'schedule'=>[__('your schedule has an update.','workforce-one'),__('there is an update to your schedule.','workforce-one')],
            'leave'=>[__('there is an update on a leave request.','workforce-one'),__('a leave request has news for you.','workforce-one')],
            'swap'=>[__('there is an update on a shift swap.','workforce-one'),__('a shift swap has news for you.','workforce-one')],
            'correction'=>[__('there is an update on an attendance correction.','workforce-one'),__('an attendance correction has news for you.','workforce-one')],
            'announcement'=>[__('there is an important announcement for you.','workforce-one'),__('please read an important announcement.','workforce-one')],
            'journey'=>[__('a step of the employee journey is with you.','workforce-one'),__('there is something for you in the employee journey.','workforce-one')],
            'system'=>[__('a request is waiting for you.','workforce-one'),__('something needs your decision.','workforce-one')],
        ];
        $lines['vacation']=$lines['leave'];
        $list=$lines[$category]??[__('you have a new notification.','workforce-one'),__('there is something new for you.','workforce-one')];
        return MessageText::variant($list,$seed);
    }

    private function whatsapp_notify_text($uid,$category,$link,$message=''){
        $switched=switch_to_locale(get_user_locale((int)$uid));
        $first=MessageText::firstName($this->whatsapp_person_name($uid));
        // The schedule: the change itself, as plain text (owner, 2026-12-05). Other kinds: a neutral line.
        $plain=trim(preg_replace('/\s+/u',' ',html_entity_decode(wp_strip_all_tags((string)$message),ENT_QUOTES|ENT_HTML5,'UTF-8'))??'');
        $line=$plain!==''?rtrim($plain,'.').'.':$this->whatsapp_neutral_line($category,(int)$uid+(int)gmdate('z'));
        // The change itself already says whose schedule it is; a neutral line is addressed to the person by first name.
        $text=MessageText::compose($this->whatsapp_kind_label($category),$plain!==''?'':$first,$link!==''?$line.' '.__('Open:','workforce-one'):$line,$link);
        if($switched)restore_previous_locale();
        return $text;
    }

    private function whatsapp_person_name($uid){
        $emp=$this->services()->people()->employeeByUser((int)$uid);
        if($emp&&!empty($emp->name))return (string)$emp->name;
        $u=get_userdata((int)$uid);
        return $u?(string)$u->display_name:'';
    }

    /** Whether a confirmed contact must send START again before anything else is sent to them (owner Q15: every 180 days). */
    private function whatsapp_needs_reconfirm($c,array $s){
        $days=(int)$s['reconfirm_days'];
        return $days>0 && !empty($c->confirmed_at) && strtotime((string)$c->confirmed_at.' UTC')<time()-$days*86400;
    }

    // ------------------------------------------------------------------ the minute job

    /** WP-Cron, every minute while on: the number's state, received messages, sending, delivery states, cleanup. */
    public function whatsapp_tick(){
        if(!(bool)get_option('ews_feature_whatsapp')){wp_clear_scheduled_hook('ews_whatsapp_tick');return;}
        if(!$this->whatsapp_on())return;
        $deadline=time()+25;
        $this->whatsapp_schema_ready();
        $state=$this->whatsapp_health();
        $now=time();
        if($now-(int)($state['checked_at']??0)>=300 || !empty($state['recheck']))$this->whatsapp_health_check();
        if($this->whatsapp_can_talk())$this->whatsapp_poll($deadline);
        if($this->whatsapp_can_talk())$this->whatsapp_reconcile($deadline);
        $this->whatsapp_send_due($deadline);
        if($this->whatsapp_can_talk() && $now-(int)($state['synced_at']??0)>=300)$this->whatsapp_status_sync($deadline);
        if($now-(int)($state['alert_at']??0)>=300)$this->whatsapp_failure_alert();
        // W2: levels that reached an opted-in approver without a notify() naming them (an organisation move, a failed flush): every 5 minutes.
        if($now-(int)($state['scanned_at']??0)>=300){$this->whatsapp_health_set(['scanned_at'=>$now]);if($this->whatsapp_w2_on())$this->whatsapp_approval_scan($this->whatsapp_store()->approvers());}
        if($now-(int)($state['cleaned_at']??0)>=3600)$this->whatsapp_cleanup();
    }

    /** The single event after a notification: sends what is due. */
    public function whatsapp_send_event(){
        if(!$this->whatsapp_on())return;
        $this->whatsapp_schema_ready();
        $this->whatsapp_send_due(time()+20);
    }

    /**
     * A site that turned it on before the log (3.31.178 test builds): the new columns and the daily table, once, before anything
     * writes them (the tick, the send event, and the queue of a request; review 13). One option read when already done.
     */
    private function whatsapp_schema_ready(){
        if((int)($this->whatsapp_health()['schema']??0)>=2)return;
        $this->whatsapp_store()->ensureSchema(true);
        $this->whatsapp_health_set(['schema'=>2]);
    }

    /** A key, a chosen number that works, and no stop in force (a refused key, a missing account, the gateway's rate limit). */
    private function whatsapp_can_talk(){
        $h=$this->whatsapp_health();
        if((int)($h['stop_until']??0)>time())return false;
        return $this->whatsapp_gateway()['account_id']!=='' && $this->whatsapp_key()!=='' && ($h['status']??'')==='ACTIVE';
    }

    /** Reads the chosen number's state; tells the administrators when it stops or starts working. */
    private function whatsapp_health_check(){
        $g=$this->whatsapp_gateway();$key=$this->whatsapp_key();
        $before=$this->whatsapp_health();
        $was=(string)($before['status']??'');
        $now=time();
        $set=['checked_at'=>$now,'recheck'=>0];
        if($key===''||$g['account_id']===''){$set['status']='NOT_SET';$this->whatsapp_health_set($set);return;}
        [$code,$body,,$err]=$this->whatsapp_http(UmGateway::accountRequest($key,$g['account_id']));
        if($code===401)$set+=['status'=>'KEY','last_error'=>'auth'];
        elseif($code===403)$set+=['status'=>'SCOPE','last_error'=>'scope'];
        elseif($code===404)$set+=['status'=>'MISSING','last_error'=>'account'];
        elseif($code>=200&&$code<300&&($a=UmGateway::parseAccount($body))){
            $set+=['status'=>$a['status'],'phone'=>$a['phone'],'blocked_until'=>$a['blocked_until'],'sync'=>$a['sync']?1:0,'interval'=>$a['interval']];
            if($a['status']==='ACTIVE'&&empty($before['first_active']))$set['first_active']=$now;
            if($a['status']==='ACTIVE'&&($before['stop_code']??'')!=='rate')$set['stop_until']=0;
        }else{
            $set['last_error']=$code?'http_'.$code:($err!==''?$err:'unreachable');
            $this->whatsapp_health_set($set);
            return;   // not reached: the state stays as it was
        }
        $this->whatsapp_health_set($set);
        $is=(string)$set['status'];
        if($was!==''&&$was!==$is&&($was==='ACTIVE'||$is==='ACTIVE')){
            $this->audit($is==='ACTIVE'?'whatsapp_reconnected':'whatsapp_disconnected','settings',0,'WhatsApp number '.$is);
            if($is!=='ACTIVE'&&$now-(int)($before['alarm_at']??0)>=6*3600){
                $this->whatsapp_health_set(['alarm_at'=>$now]);
                foreach(get_users(['capability'=>'manage_options','fields'=>'ID']) as $uid){
                    $this->notify((int)$uid,'system',__('WhatsApp is disconnected','workforce-one'),
                        __('The company WhatsApp number stopped working at Unlimited Messaging. Nothing is sent until it is linked again; open Feature Configuration.','workforce-one'),
                        ['url'=>admin_url('admin.php?page=ews31-features#wfo-wa'),'push'=>false,'whatsapp'=>false]);
                }
            }
        }
    }

    /** Received messages since the cursor, oldest first; each handled once (the inbound table's unique key is the claim). */
    private function whatsapp_poll($deadline){
        $this->ews_with_lock('wa_poll',function()use($deadline){
            $g=$this->whatsapp_gateway();$key=$this->whatsapp_key();$s=$this->whatsapp_settings();
            $poll=$this->option('ews_whatsapp_poll');$poll=is_array($poll)?$poll:[];
            $now=time();
            $cursor=(int)($poll['cursor']??0);
            $after=PollWindow::after($cursor,(int)($poll['start']??$now),$now,(int)$s['catchup_hours']);
            $handled=0;
            for($page=1;$page<=3&&time()<$deadline;$page++){
                [$code,$body,$retry,$err]=$this->whatsapp_http(UmGateway::inboundRequest($key,$g['account_id'],PollWindow::iso($after),$page),$deadline);
                $list=$code>=200&&$code<300?UmGateway::parseInbound($body,$g['account_id']):null;
                if($list===null){
                    $poll['last_error']=$code?'http_'.$code:($err!==''?$err:'unreachable');$poll['last_try']=$now;
                    if(in_array($code,[401,403,404,429],true))$this->whatsapp_stop(UmGateway::sendResult($code,'',$retry));
                    update_option('ews_whatsapp_poll',$poll,false);
                    return;
                }
                $probe=(int)($poll['probe_until']??0)>$now;
                foreach($list['items'] as $m){
                    if(time()>=$deadline||$handled>=30)break 2;
                    $at=PollWindow::time($m['at']);
                    // The swipe-reply check (W2, owner 2026-12-06): for an hour, whether a received message names the one it answers,
                    // and whether that is one of ours. No text, no number: a time and three answers, at most 10.
                    // Only messages handled now count against the run's 30 (review 1: re-read ones never block new ones).
                    $new=$this->whatsapp_handle_inbound($m,$at,$now,$s,$g['account_id']);
                    if($new)$handled++;
                    if($new&&$probe&&count($poll['probe']??[])<10)   // received since the check started, each once (review W2, 7)
                        $poll['probe'][]=['id'=>$m['id'],'at'=>$now,'to'=>$m['reply_to']!=='','ext'=>$m['reply_ext']!=='','kind'=>$this->whatsapp_store()->kindByProvider([$m['reply_to'],$m['reply_ext']])]
                            +($this->whatsapp_lid_on()?['hidden'=>$m['from']===null]:[]);   // hidden numbers (3.31.181, owner O8): was the sender's number hidden
                    $cursor=PollWindow::advance($cursor,$at);
                }
                if($page>=$list['pages'])break;
            }
            $poll['cursor']=$cursor;$poll['last_ok']=$now;$poll['last_try']=$now;$poll['last_error']='';
            if(empty($poll['start']))$poll['start']=$now;
            update_option('ews_whatsapp_poll',$poll,false);
        },null,0);
    }

    /**
     * One received message. Unknown and hidden numbers get no answer; only a count is kept (owner N10). The text is never stored.
     * @param array{id:string,from:?string,text:string,at:string} $m @param array<string,mixed> $s @return bool false: handled before
     */
    private function whatsapp_handle_inbound(array $m,$at,$now,array $s,$account){
        $store=$this->whatsapp_store();
        $key=hash('sha256','um|'.$account.'|'.$m['id']);
        $from=$m['from'];
        // A hidden WhatsApp id (…@lid) is read only while hidden-number linking is on (3.31.181); otherwise "hidden", as before.
        $lid=$from===null&&($m['lid']??null)!==null&&$this->whatsapp_lid_on()?(string)$m['lid']:null;
        $hash=$from!==null?$this->whatsapp_number_hash($from):($lid!==null?$this->whatsapp_lid_hash($lid):'');
        $row=['from_hash'=>$hash,'kind'=>'new','sent_at'=>$at?$this->whatsapp_utc($at):null];
        if(!$store->claimInbound($key,$row))return false;   // handled already
        if(PollWindow::tooOld($at,$now,(int)$s['catchup_hours'])){$store->updateInbound($key,['kind'=>'old']);return true;}
        if($from===null&&$lid===null){$store->updateInbound($key,['kind'=>'hidden']);return true;}
        $c=$lid!==null?$store->contactByLid($hash):$store->contactByHash($hash);
        if($lid!==null&&(!$c||$c->state==='off'))return $this->whatsapp_lid_link($m,$key,$hash,$at,$now);
        if(!$c||$c->state==='off'){$store->updateInbound($key,['kind'=>'unknown']);return true;}
        $uid=(int)$c->user_id;
        [$kind,$code,$reason]=ReplyParser::parse($m['text']);
        // 1 or 2 decide a leave only while W2 is on; otherwise they are any other message, as in W1.
        $w2=($kind===ReplyParser::APPROVE||$kind===ReplyParser::REJECT||($kind===ReplyParser::OTHER&&($m['reply_to']??'')!==''))&&$this->whatsapp_w2_on();
        if(($kind===ReplyParser::APPROVE||$kind===ReplyParser::REJECT)&&!$w2)$kind=ReplyParser::OTHER;
        $store->updateInbound($key,['kind'=>$kind,'user_id'=>$uid]);
        if($w2){
            $store->saveContact($uid,['last_in_at'=>$this->whatsapp_utc($now)]);
            $this->whatsapp_command($c,$m+['reply_to'=>'','reply_ext'=>''],$kind,$reason,$at,$now,$key,$hash);
            return true;
        }
        $late=PollWindow::late($at,$now);
        if($kind===ReplyParser::START){
            if($store->inboundCount($hash,'bad',$this->whatsapp_utc($now-3600))>=Codes::BAD_PER_HOUR){$store->updateInbound($key,['kind'=>'locked']);return true;}
            $ok=!empty($c->code_hash) && !empty($c->code_expires) && strtotime((string)$c->code_expires.' UTC')>=($at?:$now)-60
                && hash_equals((string)$c->code_hash,Codes::hash($code,$this->whatsapp_secret('hash')));
            if(!$ok&&$lid!==null&&$code!==''){
                // A linked hidden id sending someone else's code (owner O10: one person per WhatsApp): refused, that person's card says so.
                $other=$store->contactsByCode(Codes::hash($code,$this->whatsapp_secret('hash')),$this->whatsapp_utc(($at?:$now)-60));
                if(count($other)===1&&(int)$other[0]->user_id!==$uid){
                    $store->updateInbound($key,['kind'=>'lid_taken','user_id'=>(int)$other[0]->user_id]);
                    set_transient('ews_wa_notice_'.(int)$other[0]->user_id,'taken',1800);
                    return true;
                }
            }
            if(!$ok){$store->updateInbound($key,['kind'=>'bad']);return true;}
            // From the typed number, the number is proven again (no longer "linked by code"); from a linked hidden id, it stays so.
            $store->saveContact($uid,['state'=>'confirmed','code_hash'=>null,'code_expires'=>null,'confirmed_at'=>$this->whatsapp_utc($now),'last_in_at'=>$this->whatsapp_utc($now),'undeliverable'=>0]
                +($from!==null&&$this->whatsapp_lid_made()?['linked_via'=>null]:[]));
            $number=$from??$this->whatsapp_number_open($c);
            $this->whatsapp_audit_as($uid,'whatsapp_confirmed','Linked WhatsApp '.($number!==''?PhoneNumber::mask($number):'').($from===null?' (again, from its hidden id)':''));
            $this->whatsapp_reply($uid,'confirm',$late);
            return true;
        }
        $store->saveContact($uid,['last_in_at'=>$this->whatsapp_utc($now)]);
        if($kind===ReplyParser::STOP && $c->state==='confirmed'){
            $store->saveContact($uid,['state'=>'stopped']);
            $store->voidTokens($uid,'stop');   // W2: no decision from this number any more
            $this->whatsapp_audit_as($uid,'whatsapp_stopped','STOP from WhatsApp');
            $this->whatsapp_reply($uid,'stop',$late,true);
            return true;
        }
        if($kind===ReplyParser::HELP && $c->state==='confirmed')$this->whatsapp_reply($uid,'help',$late);
        return true;
    }

    /** An answer to what the person sent (never held by quiet hours or the per-person limits); skipped when it was read late. */
    private function whatsapp_reply($uid,$what,$late,$force=false){
        if($late)return;
        $switched=switch_to_locale(get_user_locale((int)$uid));
        $first=MessageText::firstName($this->whatsapp_person_name($uid));
        $line=$what==='lid_confirm'?__('your WhatsApp is linked by its code. Notifications go to the number you typed on My Profile. Send STOP at any time to turn them off.','workforce-one')
            :($what==='confirm'?__('your number is linked. You will get the notifications you chose. Send STOP at any time to turn them off.','workforce-one')
            :($what==='stop'?__('WhatsApp messages are off. You can turn them back on from My Profile.','workforce-one')
            :__('this number sends you Workforce One notifications. Send STOP to turn them off; manage them from My Profile.','workforce-one')));
        $text=MessageText::compose('',$first,$line,'');
        if($switched)restore_previous_locale();
        $this->whatsapp_queue_row($uid,$force?'final':'reply','',$text,$this->whatsapp_utc(time()+1800));
    }

    /** An Audit Log row in the name of the person who sent the message (the job runs as nobody). */
    private function whatsapp_audit_as($uid,$action,$details){
        $prev=get_current_user_id();
        wp_set_current_user((int)$uid);
        $this->audit($action,'whatsapp',(int)$uid,$details);
        wp_set_current_user($prev);
    }

    /** A site-wide stop after the gateway refused the key, the scope or the account, or asked us to slow down. @param array<string,mixed> $r */
    private function whatsapp_stop(array $r){
        // The gateway's rate limit is waited out in full; a refused key, scope or account is checked again at once (review 3).
        $rate=$r['code']==='rate';
        $this->whatsapp_health_set(['stop_until'=>time()+($rate?(int)$r['retry_after']:600),'stop_code'=>(string)$r['code'],'last_error'=>(string)$r['code'],'recheck'=>$rate?0:1]);
    }

    /** Sends what is due within the time left: limits, quiet hours, a gap between sends; a person's waiting notifications as one summary. */
    private function whatsapp_send_due($deadline){
        $store=$this->whatsapp_store();
        $nowUtc=$this->whatsapp_utc();
        // Rows that waited past their time: why, for the log (docs/tasks/whatsapp-log.md §1, D).
        // The number's state wins over an older hold (review 12): disconnected, or paused after a refusal; else the row's own reason.
        $h=$this->whatsapp_health();
        $down=(int)($h['stop_until']??0)>time()?'gw_paused':(($h['status']??'')!=='ACTIVE'?'disconnected':'');
        $store->expire($nowUtc,$down!==''?$down:'ttl',$down!=='');
        if(!$this->whatsapp_can_talk())return;
        $this->ews_with_lock('wa_send',function()use($deadline,$store){
            $s=$this->whatsapp_settings();$g=$this->whatsapp_gateway();$key=$this->whatsapp_key();
            $warm=Pacing::warm((int)($this->whatsapp_health()['first_active']??0),time(),(int)$s['warmup_days']);
            $sent=0;
            foreach($store->due($this->whatsapp_utc(),20) as $row){
                if(time()>=$deadline-2)break;
                $reply=in_array($row->kind,['confirm','reply','final','test'],true);
                $timely=$row->kind==='notify'&&WhatsAppSettings::timely((string)$row->category);   // a Sign In / Out reminder: now or never
                // A leave prompt (W2): held by quiet hours (owner OQ5) but outside the daily limits (OQ4), and only while it can still be
                // decided: a level decided or moved meanwhile drops it ("decided" in the log).
                $prompt=$row->kind==='approval';
                if($prompt){
                    $tok=$store->tokenById((int)($row->token_id??0));
                    $stale=$tok&&$tok->state==='open'?$this->whatsapp_token_stale($tok,$this->approval_current_step((int)$tok->approval_request_id)):'decided';
                    if($stale!==''){$store->update((int)$row->id,['status'=>'expired','reason'=>'decided','body'=>null]);if($tok&&$tok->state==='open')$store->updateToken((int)$tok->id,['state'=>'void','outcome'=>$stale]);continue;}
                }
                $local=(int)current_time('G')*60+(int)current_time('i');
                if(!$reply&&!$timely&&Pacing::quiet($local,Pacing::minutes($s['quiet_from']),Pacing::minutes($s['quiet_until']))){
                    $store->update((int)$row->id,['reason'=>'quiet','next_try_at'=>$this->whatsapp_utc(time()+Pacing::untilOpen($local,Pacing::minutes($s['quiet_from']),Pacing::minutes($s['quiet_until']))*60)]);
                    continue;
                }
                $counts=$store->sentCounts((int)$row->user_id,$this->whatsapp_day_start_utc(),$this->whatsapp_utc(time()-3600),$this->whatsapp_utc(time()-60));
                $go=Pacing::decide($s,$counts,$warm,$reply,$timely||$prompt);
                $limit=substr(Pacing::reason($s,$counts,$warm,$reply,$timely||$prompt),0,16);   // which limit, for the log
                // A reminder over a daily limit cannot go before it is no longer worth sending (the day's counts reset at midnight):
                // dropped at once with the limit as its reason, never moved to tomorrow, never retried every minute (review).
                if($go===Pacing::WAIT&&$timely){$store->update((int)$row->id,['status'=>'expired','reason'=>$limit,'body'=>null]);continue;}
                if($go===Pacing::LATER){$store->update((int)$row->id,['reason'=>$limit,'next_try_at'=>$this->whatsapp_utc(time()+60)]);continue;}
                if($go===Pacing::WAIT){
                    // Over the day's limit: tomorrow, kept alive until then, and sent with the others as one summary (review 4).
                    $next=strtotime($this->whatsapp_day_start_utc().' UTC')+86400+60;
                    $store->update((int)$row->id,['reason'=>$limit,'next_try_at'=>$this->whatsapp_utc($next),'expires_at'=>$this->whatsapp_utc(max(strtotime((string)$row->expires_at.' UTC'),$next+(int)$s['notify_ttl_hours']*3600))]);
                    continue;
                }
                $contact=$store->contactByUser((int)$row->user_id);
                $okState=$contact&&($contact->state==='confirmed'||($row->kind==='final'&&$contact->state==='stopped'))&&$this->still_here([(int)$row->user_id]);   // archived since it was queued (3.31.230)
                $to=$okState?$this->whatsapp_number_open($contact):'';
                if($to===''){$store->update((int)$row->id,['status'=>'failed','error'=>'no_contact','reason'=>'no_contact','body'=>null]);continue;}
                $text=(string)$row->body;$merged=[];
                if($row->kind==='notify'&&!$timely){
                    // A reminder goes alone, never inside a summary.
                    $others=array_values(array_filter($store->queuedFor((int)$row->user_id),function($x)use($row){return $x->kind==='notify'&&!WhatsAppSettings::timely((string)$x->category)&&(int)$x->id!==(int)$row->id&&strtotime((string)$x->next_try_at.' UTC')<=time();}));
                    if($others){$merged=array_map(function($x){return (int)$x->id;},$others);$text=$this->whatsapp_digest_text((int)$row->user_id,array_merge([$row],$others),$s);}
                }
                if(!$store->claim((int)$row->id,$this->whatsapp_utc()))continue;
                // The text going out and its hash, before the request: a run that dies after it can still be reconciled (review 8).
                $store->update((int)$row->id,['body'=>$text,'body_hash'=>hash('sha256',$text)]);
                if($sent>0){$gap=(int)apply_filters('ews_whatsapp_gap',Pacing::gap(random_int(0,1000)));if($gap>0&&time()+$gap<$deadline-2)sleep($gap);}
                [$code,$body,$retry,$err]=$this->whatsapp_http(UmGateway::sendRequest($key,$g['account_id'],$to,$text,$reply),$deadline);
                $r=$code?UmGateway::sendResult($code,$body,$retry):['result'=>'unknown','code'=>$err!==''?'net':'net','id'=>'','status'=>'','retry_after'=>0];
                $done=['body_hash'=>hash('sha256',$text)];
                // The summarised rows become "merged" only once the summary went (or may have gone); otherwise they stay queued (review 2).
                if($merged&&in_array($r['result'],['ok','unknown'],true))$store->updateMany($merged,['status'=>'merged','body'=>null]);
                $single=['body'=>(string)$row->body,'body_hash'=>(string)$row->body_hash];
                if($r['result']==='ok'){$store->update((int)$row->id,$done+['status'=>'sent','sent_at'=>$this->whatsapp_utc(),'provider_id'=>substr($r['id'],0,64),'gw_status'=>substr($r['status'],0,14),'body'=>null,'error'=>null,'reason'=>'']);$sent++;}
                elseif($r['result']==='unknown'){$store->update((int)$row->id,$done+['status'=>'unknown','sent_at'=>$this->whatsapp_utc(),'body'=>$text,'error'=>substr((string)$r['code'],0,160)]);$sent++;}
                elseif($r['result']==='final'){$store->update((int)$row->id,['status'=>'failed','reason'=>'gw_rejected','error'=>UmGateway::errorText($r['code'].' '.$body,$key),'body'=>null]);}
                elseif($r['result']==='stop'){
                    $store->update((int)$row->id,$single+['status'=>'queued','reason'=>'gw_paused','tries'=>max(0,(int)$row->tries),'next_try_at'=>$this->whatsapp_utc(time()+60)]);
                    $this->whatsapp_stop($r);
                    break;
                }else{
                    $tries=(int)$row->tries+1;
                    $store->update((int)$row->id,$tries>=5?['status'=>'failed','reason'=>'gw_error','error'=>$r['code'],'body'=>null]:$single+['status'=>'queued','reason'=>'gw_retry','next_try_at'=>$this->whatsapp_utc(time()+min(1800,60*(2**$tries))),'error'=>$r['code']]);
                }
                if($r['result']!=='stop')$this->whatsapp_health_set(['last_send'=>time()]);
            }
        },null,0);
    }

    /** One message for several waiting notifications: how many, of which kinds, and the app. @param list<object> $rows @param array<string,mixed> $s */
    private function whatsapp_digest_text($uid,array $rows,array $s){
        $switched=switch_to_locale(get_user_locale((int)$uid));
        $kinds=array_values(array_unique(array_map(function($r){return $this->whatsapp_kind_label((string)$r->category);},$rows)));
        $first=MessageText::firstName($this->whatsapp_person_name($uid));
        /* translators: 1: how many, 2: their kinds */
        $line=sprintf(_n('you have %1$d new notification (%2$s).','you have %1$d new notifications (%2$s).',count($rows),'workforce-one'),count($rows),implode('، ',$kinds));
        $link=$s['include_link']?(string)$this->app_home_url():'';
        $text=MessageText::compose('',$first,$link!==''?$line.' '.__('Open:','workforce-one'):$line,$link);
        if($switched)restore_previous_locale();
        return $text;
    }

    /** A send that timed out: looked for among our sent messages, so it is never sent twice; not found twice, it is sent again. */
    private function whatsapp_reconcile($deadline){
        $store=$this->whatsapp_store();$g=$this->whatsapp_gateway();$key=$this->whatsapp_key();
        foreach($store->unsure($this->whatsapp_utc(time()-300)) as $row){
            if(time()>=$deadline-5)return;
            $c=$store->contactByUser((int)$row->user_id);
            $to=$c?$this->whatsapp_number_open($c):'';
            if($to===''){$store->update((int)$row->id,['status'=>'failed','error'=>'no_contact','reason'=>'no_contact','body'=>null]);continue;}
            $since=strtotime((string)($row->claimed_at?:$row->created_at).' UTC')-60;
            // The number is matched here, in our own E.164 form, not by the gateway's filter (review 7).
            [$code,$body]=$this->whatsapp_http(UmGateway::outboundRequest($key,$g['account_id'],PollWindow::iso($since)),$deadline);
            $list=$code>=200&&$code<300?UmGateway::parseOutbound($body):null;
            if($list===null)continue;
            $found=null;foreach($list as $o)if($o['hash']===(string)$row->body_hash&&$o['to']===$to){$found=$o;break;}
            if($found){$store->update((int)$row->id,['status'=>'sent','provider_id'=>substr($found['id'],0,64),'gw_status'=>substr($found['status'],0,14),'body'=>null,'error'=>null]);continue;}
            // Not found: looked for three times, a few minutes apart (a message can wait in the gateway's queue), then sent again.
            $looks=(int)substr((string)$row->gw_status,5);
            if((string)$row->gw_status!==''&&strpos((string)$row->gw_status,'CHECK')!==0)$looks=0;
            if($looks>=2)$store->update((int)$row->id,['status'=>$row->body!==null?'queued':'failed','reason'=>$row->body!==null?'':'lost','gw_status'=>null,'sent_at'=>null,'next_try_at'=>$this->whatsapp_utc()]);
            else $store->update((int)$row->id,['gw_status'=>'CHECK'.($looks+1),'status'=>'unknown']);
        }
    }

    /** The gateway's delivery states for the last two hours; three undeliverable messages pause a contact (and tell the person in the app). */
    private function whatsapp_status_sync($deadline){
        $this->whatsapp_health_set(['synced_at'=>time()]);
        $store=$this->whatsapp_store();$g=$this->whatsapp_gateway();
        // Delivered / read are followed for 24 hours after sending (owner, Q-L8): newest first, up to 3 pages a run.
        $mine=[];foreach($store->sentSince($this->whatsapp_utc(time()-86400)) as $r)if(!in_array(strtoupper((string)$r->gw_status),['READ'],true))$mine[(string)$r->provider_id]=$r;
        if(!$mine)return;
        $list=[];
        for($page=1;$page<=3&&time()<$deadline-3;$page++){
            [$code,$body]=$this->whatsapp_http(UmGateway::outboundRequest($this->whatsapp_key(),$g['account_id'],PollWindow::iso(time()-86400),'','desc',$page),$deadline);
            $part=$code>=200&&$code<300?UmGateway::parseOutbound($body):null;
            if(!$part)break;
            $list=array_merge($list,$part);
            if(count($part)<UmGateway::PAGE)break;
        }
        foreach($list as $o){
            $r=$mine[$o['id']]??null;
            if(!$r||$o['status']===''||$o['status']===(string)$r->gw_status)continue;
            $bad=in_array($o['status'],['FAILED','UNDELIVERABLE'],true);
            $store->update((int)$r->id,['gw_status'=>substr($o['status'],0,14)]+($bad?['status'=>'failed','reason'=>$o['status']==='UNDELIVERABLE'?'undeliverable':'gw_failed','error'=>strtolower($o['status'])]:[]));
            if($o['status']!=='UNDELIVERABLE')continue;
            $c=$store->contactByUser((int)$r->user_id);
            if(!$c||$c->state!=='confirmed')continue;
            $n=(int)$c->undeliverable+1;
            $store->saveContact((int)$r->user_id,['undeliverable'=>$n]+($n>=3?['state'=>'paused']:[]));
            if($n>=3)$store->voidTokens((int)$r->user_id,'paused');
            if($n>=3)$this->notify((int)$r->user_id,'system',__('WhatsApp paused','workforce-one'),
                __('Our WhatsApp messages are not reaching your number, so they are paused. Check your number on My Profile and link it again.','workforce-one'),
                ['url'=>$this->app_view_url('profile'),'push'=>false,'whatsapp'=>false]);
        }
    }

    /**
     * Once a day, when the failures since midnight reach the setting (owner Q-L3: 5), the site administrators get one in-app
     * notification with the log filtered to them. Never on WhatsApp. 0 turns it off.
     */
    private function whatsapp_failure_alert(){
        $this->whatsapp_health_set(['alert_at'=>time()]);
        $limit=(int)$this->whatsapp_settings()['alert_failed_daily'];
        $today=current_time('Y-m-d');
        if($limit<1||($this->whatsapp_health()['fail_alarm_day']??'')===$today)return;
        $n=$this->whatsapp_store()->countFailedSince($this->whatsapp_day_start_utc());
        if($n<$limit)return;
        // Two ticks at once (server cron and a page's spawn) must not both send it (review 14): checked again under a lock.
        $mine=$this->ews_with_lock('wa_alert',function()use($today){
            wp_cache_delete('ews_whatsapp_health','options');
            if(($this->whatsapp_health()['fail_alarm_day']??'')===$today)return false;
            $this->whatsapp_health_set(['fail_alarm_day'=>$today]);
            return true;
        },false,0);
        if(!$mine)return;
        $this->audit('whatsapp_failures_alarm','settings',0,$n.' WhatsApp messages failed today');
        $url=add_query_arg(['page'=>'ews31-whatsapp-log','outcome'=>'failed','period'=>'today'],admin_url('admin.php'));
        foreach(get_users(['capability'=>'manage_options','fields'=>'ID']) as $uid){
            /* translators: %d: messages */
            $this->notify((int)$uid,'system',__('WhatsApp messages are failing','workforce-one'),sprintf(_n('%d WhatsApp message failed today. Open the WhatsApp log to see why.','%d WhatsApp messages failed today. Open the WhatsApp log to see why.',$n,'workforce-one'),$n),
                ['url'=>$url,'push'=>false,'whatsapp'=>false]);
        }
    }

    /**
     * The daily cleanup while WhatsApp is off (owner Q-L9): the log, the counters and old messages still go after 30 days, on a
     * site that once made the tables. Runs from the existing daily notifications cleanup; nothing while it never was on.
     */
    public function whatsapp_cleanup_while_off(){
        if(!get_option('ews_whatsapp_tables')||(bool)get_option('ews_feature_whatsapp'))return;
        $store=$this->whatsapp_store();
        if(!$store->exists())return;
        // Nothing is sent while off: what waited past its time is dropped, and a send that never finished is set aside (review 7).
        $store->expire($this->whatsapp_utc(),'wa_off',true);
        $store->abandon($this->whatsapp_utc(time()-3600));
        $this->whatsapp_cleanup();
    }

    /** Hourly: old messages and received-message records go after 30 days; a sent text is cleared after a day (owner Q12). */
    private function whatsapp_cleanup(){
        $s=$this->whatsapp_settings();
        $this->whatsapp_store()->purge($this->whatsapp_utc(time()-(int)$s['retention_days']*86400),$this->whatsapp_utc(time()-86400));
        // W2's prompts: expired, a claim left by a run that died (10 minutes), and the old ones (nothing while the table is missing).
        $this->whatsapp_store()->tidyTokens($this->whatsapp_utc(),$this->whatsapp_utc(time()-600),$this->whatsapp_utc(time()-(int)$s['retention_days']*86400));
        $this->whatsapp_health_set(['cleaned_at'=>time()]);
    }

    /** Keeps the minute job while on (cheap: the autoloaded switch); never schedules it while off. */
    public function whatsapp_schedule(){
        if(!$this->whatsapp_on())return;
        if(wp_next_scheduled('ews_whatsapp_tick')===false)wp_schedule_event(time()+30,'ews_wa_minute','ews_whatsapp_tick');
    }

    // ------------------------------------------------------------------ My Profile

    /**
     * The My Profile card, '' while off. A failure while drawing it never blanks the page: the card says WhatsApp is unavailable
     * and the error goes to the PHP error log (owner, 3.31.178 test: a white page after saving a number).
     */
    private function whatsapp_profile_card($notice=null){
        if(!$this->whatsapp_on())return '';
        try{
            return $this->whatsapp_profile_card_html($notice===null?sanitize_key($_GET['wa']??''):(string)$notice); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- message after saving
        }catch(\Throwable $e){
            error_log('Workforce One WhatsApp card: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());   // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return '<section class="wfo-profile-card wfo-wa-card" id="wfo-wa"><p class="wfo-wa-msg is-bad">'.esc_html__('WhatsApp notifications are not available right now. Try again later or tell your administrator.','workforce-one').'</p></section>';
        }
    }

    private function whatsapp_profile_card_html($notice){
        $uid=get_current_user_id();
        $store=$this->whatsapp_store();
        $c=$store->contactByUser($uid);
        // A hidden id already linked to someone else tried this person's code (3.31.181): the card says so once.
        if($notice===''&&$this->whatsapp_lid_made()&&($t=get_transient('ews_wa_notice_'.$uid))){delete_transient('ews_wa_notice_'.$uid);$notice=(string)$t;}
        $s=$this->whatsapp_settings();
        $state=!$c||in_array($c->state,['off','stopped'],true)?'none':(string)$c->state;
        if($state==='confirmed'&&$this->whatsapp_needs_reconfirm($c,$s))$state='reconfirm';
        $code='';
        if(in_array($state,['pending','reconfirm'],true)){
            $code=(string)get_transient('ews_wa_code_'.$uid);
            $valid=$c&&!empty($c->code_expires)&&strtotime((string)$c->code_expires.' UTC')>time();
            if($code===''||!$valid)$code=$this->whatsapp_new_code($uid,$c)?:'';
        }
        $number=$c?$this->whatsapp_number_open($c):'';
        $health=$this->whatsapp_health();
        $company=(string)($health['phone']??$this->whatsapp_gateway()['phone']);
        $words=['start'=>_x('START','the word sent from WhatsApp to link a number','workforce-one')];
        $policy=$this->whatsapp_policy();
        $off=$c?json_decode((string)($c->prefs??''),true):[];
        $kinds=[];
        // Vacation and leave are both "Leave" to an employee: one line, which also sets vacation (owner's test, two "Leave" lines).
        $alias=$this->whatsapp_kind_alias();
        foreach($this->notification_policy_categories() as $k=>$cat){
            if(empty($policy[$k])||(isset($alias[$k])&&!empty($policy[$alias[$k]])))continue;
            $kinds[$k]=['label'=>isset($alias[$k])?$this->whatsapp_kind_label($alias[$k]):$this->whatsapp_kind_label($k),'on'=>!(is_array($off)&&in_array($k,$off,true))];
        }
        wp_enqueue_style('workforce-one-app-whatsapp');
        wp_enqueue_script('workforce-one-app-whatsapp');
        return $this->render_template('app/whatsapp-card',[
            'state'=>$state,'number'=>$number!==''?PhoneNumber::pretty($number):'','code'=>$code,'company'=>$company!==''?PhoneNumber::pretty($company):'',
            'wa_link'=>$company!==''&&$code!==''?'https://wa.me/'.PhoneNumber::digits($company).'?text='.rawurlencode($words['start'].' '.$code):'',
            'start_word'=>$words['start'],'kinds'=>$kinds,'settings'=>$s,'post_url'=>admin_url('admin-post.php'),
            // W2: the approvals line, for an approver while it is on (null: not shown).
            'approve'=>$state==='confirmed'&&$this->whatsapp_approvals_offer($uid)?['on'=>!empty($c->approve),'s'=>$this->whatsapp_approvals()]:null,
            'notice'=>sanitize_key((string)$notice),
            'via'=>$c?(string)($c->linked_via??''):'','lid_on'=>$this->whatsapp_lid_on(),
            'status_url'=>wp_nonce_url(admin_url('admin-post.php?action=ews_whatsapp_status'),'ews_whatsapp_status'),
        ]);
    }

    /** A new code for the person (at most 3 an hour); its hash and expiry are stored. @return string|false */
    private function whatsapp_new_code($uid,$c){
        $now=time();
        $since=$c&&!empty($c->codes_since)?strtotime((string)$c->codes_since.' UTC'):0;
        $made=$c&&$since>$now-3600?(int)$c->codes_made:0;
        if($made>=Codes::MADE_PER_HOUR)return false;
        $code=Codes::make(random_bytes(Codes::LENGTH));
        // Linking by the code alone (3.31.181): a code nobody else holds right now, so a code finds one person.
        for($i=0;$i<3&&$this->whatsapp_lid_on()&&$this->whatsapp_store()->codeTaken(Codes::hash($code,$this->whatsapp_secret('hash')),$this->whatsapp_utc($now),(int)$uid);$i++)$code=Codes::make(random_bytes(Codes::LENGTH));
        $this->whatsapp_store()->saveContact((int)$uid,['code_hash'=>Codes::hash($code,$this->whatsapp_secret('hash')),'code_expires'=>$this->whatsapp_utc($now+Codes::MINUTES*60),
            'codes_made'=>$made+1,'codes_since'=>$made?$c->codes_since:$this->whatsapp_utc($now)]);
        set_transient('ews_wa_code_'.(int)$uid,$code,Codes::MINUTES*60);
        return $code;
    }

    /** After a card action: the card itself as JSON for the page's script (ajax=1), else back to My Profile with the message. */
    private function whatsapp_profile_redirect($code){
        if(!empty($_POST['ajax'])||!empty($_GET['ajax'])){   // phpcs:ignore WordPress.Security.NonceVerification -- each handler checked its nonce first
            $ok=in_array($code,['waiting','saved','test','turned_off'],true);
            wp_send_json(['ok'=>$ok,'wa'=>(string)$code,'html'=>$this->whatsapp_profile_card((string)$code)]);
        }
        wp_safe_redirect(add_query_arg('wa',$code,$this->app_view_url('profile')).'#wfo-wa');
        exit;
    }

    /** The card as it is now (the page asks while it waits for the START message). */
    public function whatsapp_status(){
        if(!is_user_logged_in())wp_send_json(['ok'=>false,'wa'=>'login'],401);
        check_admin_referer('ews_whatsapp_status');
        if(!$this->whatsapp_on())wp_send_json(['ok'=>false,'wa'=>'off','html'=>'']);
        $c=$this->whatsapp_store()->contactByUser(get_current_user_id());
        wp_send_json(['ok'=>true,'state'=>$c?(string)$c->state:'none','html'=>$this->whatsapp_profile_card('')]);
    }

    /** The person types their number and agrees; they then send START from it. */
    public function whatsapp_number_save(){
        if(!is_user_logged_in())wp_die('You must be logged in.');
        check_admin_referer('ews_whatsapp_number');
        if(!$this->whatsapp_on())$this->whatsapp_profile_redirect('off');
        if(!SecretBox::available())$this->whatsapp_profile_redirect('storage');
        if(empty($_POST['consent']))$this->whatsapp_profile_redirect('consent');
        $number=PhoneNumber::normalise(sanitize_text_field(wp_unslash($_POST['number']??'')));
        if($number===null)$this->whatsapp_profile_redirect('number');
        $uid=get_current_user_id();
        // At most 5 numbers typed an hour, counted before anything is looked up (review 10: "taken" is not a lookup service).
        $tries=(int)get_transient('ews_wa_saves_'.$uid);
        if($tries>=5)$this->whatsapp_profile_redirect('codes');
        set_transient('ews_wa_saves_'.$uid,$tries+1,HOUR_IN_SECONDS);
        $store=$this->whatsapp_store();
        $hash=$this->whatsapp_number_hash($number);
        $other=$store->contactByHash($hash);
        if($other&&(int)$other->user_id!==$uid&&$other->state!=='off'&&$other->state!=='pending')$this->whatsapp_profile_redirect('taken');   // owner Q8: one person per number
        $mine=$store->contactByUser($uid);
        $store->releaseHash($hash,$uid);
        $store->saveContact($uid,['number_sealed'=>SecretBox::seal($number,$this->whatsapp_secret('number')),'number_hash'=>$hash,'state'=>'pending','confirmed_at'=>null,'undeliverable'=>0]
            +$this->whatsapp_lid_clear());   // a new number: a hidden-id link goes, they send START again (owner O4)
        $store->voidTokens($uid,'number');   // W2: prompts sent to the old number can never decide
        delete_transient('ews_wa_code_'.$uid);
        if($this->whatsapp_new_code($uid,$mine?$store->contactByUser($uid):null)===false)$this->whatsapp_profile_redirect('codes');
        $this->audit('whatsapp_number_set','whatsapp',$uid,'WhatsApp number typed '.PhoneNumber::mask($number).', waiting for START');
        $this->whatsapp_profile_redirect('waiting');
    }

    /** Which kinds come on WhatsApp, among those the administrator turned on. */
    public function whatsapp_prefs_save(){
        if(!is_user_logged_in())wp_die('You must be logged in.');
        check_admin_referer('ews_whatsapp_prefs');
        if(!$this->whatsapp_on())$this->whatsapp_profile_redirect('off');
        $want=array_map('sanitize_key',(array)wp_unslash($_POST['kinds']??[]));
        $policy=array_filter($this->whatsapp_policy());$alias=$this->whatsapp_kind_alias();
        $off=[];
        foreach(array_keys($policy) as $k){
            $line=isset($alias[$k])&&!empty($policy[$alias[$k]])?$alias[$k]:$k;   // shown as one line with its alias
            if(!in_array($line,$want,true))$off[]=$k;
        }
        $this->whatsapp_store()->saveContact(get_current_user_id(),['prefs'=>wp_json_encode($off)]);
        // W2: approving leave from WhatsApp, on the same form (only where the line was shown).
        if(!empty($_POST['approve_present']))$this->whatsapp_approvals_optin(get_current_user_id(),!empty($_POST['approve']));
        $this->whatsapp_profile_redirect('saved');
    }

    /** A test message to the person's own number (at most 3 an hour). */
    public function whatsapp_test_send(){
        if(!is_user_logged_in())wp_die('You must be logged in.');
        check_admin_referer('ews_whatsapp_test_send');
        if(!$this->whatsapp_on())$this->whatsapp_profile_redirect('off');
        $uid=get_current_user_id();
        $c=$this->whatsapp_store()->contactByUser($uid);
        if(!$c||$c->state!=='confirmed')$this->whatsapp_profile_redirect('not_linked');
        $n=(int)get_transient('ews_wa_tests_'.$uid);
        if($n>=3)$this->whatsapp_profile_redirect('tests');
        set_transient('ews_wa_tests_'.$uid,$n+1,HOUR_IN_SECONDS);
        $switched=switch_to_locale(get_user_locale($uid));
        $text=MessageText::compose('',MessageText::firstName($this->whatsapp_person_name($uid)),__('this is a test message. WhatsApp notifications work.','workforce-one'),'');
        if($switched)restore_previous_locale();
        $this->whatsapp_queue_row($uid,'test','',$text,$this->whatsapp_utc(time()+1800));
        $this->whatsapp_kick();
        $this->whatsapp_profile_redirect('test');
    }

    /** The person turns WhatsApp off: their number is forgotten. */
    public function whatsapp_off(){
        if(!is_user_logged_in())wp_die('You must be logged in.');
        check_admin_referer('ews_whatsapp_off');
        if(!$this->whatsapp_on())$this->whatsapp_profile_redirect('off');
        $this->whatsapp_forget(get_current_user_id(),'Turned off WhatsApp');
        $this->whatsapp_profile_redirect('turned_off');
    }

    private function whatsapp_forget($uid,$why){
        $store=$this->whatsapp_store();
        if(!$store->exists()||!$store->contactByUser((int)$uid))return;
        $store->saveContact((int)$uid,['state'=>'off','number_sealed'=>null,'number_hash'=>null,'code_hash'=>null,'code_expires'=>null,'confirmed_at'=>null]+$this->whatsapp_lid_clear());
        foreach($store->queuedFor((int)$uid) as $r)$store->update((int)$r->id,['status'=>'expired','body'=>null,'reason'=>'no_contact']);
        // W2: their prompts can no longer decide, and approving from WhatsApp is off until they turn it on again.
        if($store->tokensReady()){$store->voidTokens((int)$uid,'off');$store->saveContact((int)$uid,['approve'=>0,'approve_at'=>null]);}
        delete_transient('ews_wa_code_'.(int)$uid);
        $this->audit('whatsapp_off','whatsapp',(int)$uid,$why);
    }

    /** A deleted WordPress user: their contact goes too. */
    public function whatsapp_user_deleted($uid){
        if((bool)get_option('ews_feature_whatsapp')||get_option('ews_whatsapp_tables'))$this->whatsapp_forget((int)$uid,'WordPress user deleted');
    }

    // ------------------------------------------------------------------ Feature Configuration

    /** The card's data. Full numbers are shown only on request, and each showing is written to the Audit Log (owner Q9). */
    private function whatsapp_features_view(){
        $on=(bool)get_option('ews_feature_whatsapp');
        $view=['on'=>$on,'key_state'=>$this->whatsapp_key_state(),'sodium'=>SecretBox::available(),'gateway'=>$this->whatsapp_gateway(),'settings'=>$this->whatsapp_settings(),
            'health'=>$this->whatsapp_health(),'poll'=>is_array($this->option('ews_whatsapp_poll'))?$this->option('ews_whatsapp_poll'):[],
            'accounts'=>is_array($a=get_transient('ews_wa_accounts'))?$a:[],'counts'=>[],'sent_today'=>0,'people'=>null,
            'people_url'=>add_query_arg('wa_people',1,admin_url('admin.php?page=ews31-features')).'#wfo-wa','cron_disabled'=>defined('DISABLE_WP_CRON')&&DISABLE_WP_CRON,
            'wp_cron_url'=>site_url('wp-cron.php'),'can'=>current_user_can('manage_options'),
            'test_url'=>wp_nonce_url(admin_url('admin-post.php?action=ews_whatsapp_test_connection'),'ews_whatsapp_test_connection'),
            'probe_url'=>wp_nonce_url(admin_url('admin-post.php?action=ews_whatsapp_test_connection&probe=1'),'ews_whatsapp_test_connection'),
            'approvals'=>$on?$this->whatsapp_approvals_view():null,'lid'=>$on&&$this->whatsapp_store()->exists()?$this->whatsapp_lid_view():null];
        if($on&&$this->whatsapp_store()->exists()){
            $store=$this->whatsapp_store();
            $view['counts']=$store->contactCounts();
            $view['sent_today']=(int)($store->outboxCounts($this->whatsapp_day_start_utc())['sent']??0);
            $view['waiting']=(int)($store->outboxCounts($this->whatsapp_day_start_utc())['queued']??0);
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read; it is audited
            if(!empty($_GET['wa_people'])&&$view['can']){
                $people=[];
                foreach($store->contacts(500) as $c){
                    $n=$this->whatsapp_number_open($c);
                    $people[]=['off_url'=>wp_nonce_url(admin_url('admin-post.php?action=ews_whatsapp_admin_off&user_id='.(int)$c->user_id),'ews_whatsapp_admin_off_'.(int)$c->user_id),'user_id'=>(int)$c->user_id,'name'=>$this->whatsapp_person_name((int)$c->user_id),'number'=>$n!==''?PhoneNumber::pretty($n):'—','state'=>(string)$c->state,
                        'since'=>$c->confirmed_at?get_date_from_gmt((string)$c->confirmed_at,'j M Y'):'—','via'=>(string)($c->linked_via??'')];
                }
                $view['people']=$people;
                $this->audit('whatsapp_numbers_viewed','settings',0,'Viewed '.count($people).' WhatsApp numbers');
            }
        }
        return $view;
    }

    /**
     * The WhatsApp part of the Features form, checked before anything is saved. Only site administrators change it.
     * @param array<string,mixed> $post unslashed @return array<string,mixed>|null
     */
    private function whatsapp_features_validate(array $post){
        if(!isset($post['whatsapp_present'])||!current_user_can('manage_options'))return null;
        $was=(bool)get_option('ews_feature_whatsapp');
        $on=!empty($post['whatsapp_enabled']);
        [$settings,$error]=WhatsAppSettings::fromPost($post);
        if($error!==''&&($on||$was))$this->features_redirect(['features_error'=>$error]);
        $key=trim((string)($post['wa_key']??''));
        $remove=!empty($post['wa_key_remove']);
        if($key!==''&&!preg_match('/^[\x21-\x7E]{20,512}$/',$key))$this->features_redirect(['features_error'=>'wa_key']);
        if($key!==''&&!SecretBox::available())$this->features_redirect(['features_error'=>'wa_storage']);
        $account=sanitize_text_field((string)($post['wa_account']??$this->whatsapp_gateway()['account_id']));
        if($on&&!$was){
            if(!SecretBox::available())$this->features_redirect(['features_error'=>'wa_storage']);
            $useKey=$key!==''?$key:($remove?'':$this->whatsapp_key());
            if($useKey==='')$this->features_redirect(['features_error'=>'wa_required']);
            if($account==='')$this->features_redirect(['features_error'=>'wa_account']);
            [$code,$body]=$this->whatsapp_http(UmGateway::accountRequest($useKey,$account));
            $a=$code>=200&&$code<300?UmGateway::parseAccount($body):null;
            if($code===401)$this->features_redirect(['features_error'=>'wa_key_refused']);
            if(!$a||$a['status']!=='ACTIVE')$this->features_redirect(['features_error'=>'wa_not_active']);
            if(!$this->whatsapp_store()->ensureSchema())$this->features_redirect(['features_error'=>'wa_table']);
        }
        // W2: approving leave from WhatsApp (its block shows only while WhatsApp is on).
        $ap=$this->whatsapp_approvals_validate($post,$on);
        if(is_string($ap))$this->features_redirect(['features_error'=>$ap]);
        // Hidden numbers (3.31.181): its row shows only while WhatsApp is on.
        $lid=$this->whatsapp_lid_validate($post,$on);
        if(is_string($lid))$this->features_redirect(['features_error'=>$lid]);
        return ['on'=>$on,'key'=>$key,'remove'=>$remove,'account'=>$account,'settings'=>$settings,'ap'=>$ap,'lid'=>$lid];
    }

    /** Saves what whatsapp_features_validate() returned, each part only when it changed. */
    private function whatsapp_features_save($v){
        if(!$v)return;
        $was=(bool)get_option('ews_feature_whatsapp');
        if($v['key']!==''){
            update_option('ews_whatsapp_key',SecretBox::seal($v['key'],$this->whatsapp_secret('gateway')),false);
            $this->audit('whatsapp_key_saved','settings',0,'Unlimited Messaging key saved');
        }elseif($v['remove']&&get_option('ews_whatsapp_key','')!==''){
            delete_option('ews_whatsapp_key');
            $this->audit('whatsapp_key_removed','settings',0,'Unlimited Messaging key removed');
        }
        $g=$this->whatsapp_gateway();
        if($v['account']!==$g['account_id']){
            $acc=null;foreach((array)get_transient('ews_wa_accounts') as $a)if(is_array($a)&&($a['id']??'')===$v['account'])$acc=$a;
            update_option('ews_whatsapp_gateway',['account_id'=>$v['account'],'phone'=>(string)($acc['phone']??''),'name'=>(string)($acc['name']??'')],false);
            $this->audit('whatsapp_account_update','settings',0,'WhatsApp number chosen: '.($acc?PhoneNumber::mask((string)$acc['phone']):$v['account']));
            $this->whatsapp_health_set(['recheck'=>1,'status'=>'']);
        }
        if($v['settings']!==null){
            $stored=WhatsAppSettings::stored($v['settings']);
            if(WhatsAppSettings::get($stored)!==$this->whatsapp_settings()){
                if($stored)update_option('ews_whatsapp_settings',$stored,false);else delete_option('ews_whatsapp_settings');
                $this->audit('whatsapp_settings_update','settings',0,$stored?wp_json_encode($stored):'defaults');
            }
        }
        if(is_array($v['ap']??null))$this->whatsapp_approvals_save($v['ap']);
        if(is_array($v['lid']??null))$this->whatsapp_lid_save($v['lid']);
        if($was===$v['on'])return;
        if($v['on']){
            if(!get_option('ews_whatsapp_tables'))update_option('ews_whatsapp_tables',1,false);
            // Autoloaded, so notify() reads the switch without a query on every request.
            if(get_option('ews_feature_whatsapp',null)===null)add_option('ews_feature_whatsapp',1,'','yes');else update_option('ews_feature_whatsapp',1,true);
            $poll=$this->option('ews_whatsapp_poll');$poll=is_array($poll)?$poll:[];
            $poll['start']=time();$poll['cursor']=0;
            update_option('ews_whatsapp_poll',$poll,false);
            $this->whatsapp_health_set(['recheck'=>1,'stop_until'=>0]);
            $this->ews_wa_on=null;
            if(wp_next_scheduled('ews_whatsapp_tick')===false)wp_schedule_event(time()+30,'ews_wa_minute','ews_whatsapp_tick');
        }else{
            update_option('ews_feature_whatsapp',0);
            if($this->whatsapp_store()->tokensReady())$this->whatsapp_store()->voidAllTokens('off');   // W2: no old prompt decides later
            wp_clear_scheduled_hook('ews_whatsapp_tick');
            wp_clear_scheduled_hook('ews_whatsapp_send');
            $this->ews_wa_on=false;
        }
        $this->audit('whatsapp_feature_update','settings',0,$v['on']?'enabled':'disabled');
    }

    /** "Test connection": lists the WhatsApp numbers the saved key can use; with exactly one, it is chosen. */
    public function whatsapp_test_connection(){
        if(!current_user_can('manage_options'))wp_die('Access denied');
        check_admin_referer('ews_whatsapp_test_connection');
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked above
        if(!empty($_REQUEST['probe'])){   // the swipe-reply check: an hour of recording (W2)
            $poll=$this->option('ews_whatsapp_poll');$poll=is_array($poll)?$poll:[];
            $poll['probe_until']=time()+3600;$poll['probe']=[];
            update_option('ews_whatsapp_poll',$poll,false);
            $this->audit('whatsapp_probe','settings',0,'WhatsApp swipe-reply check started (1 hour)');
            $this->features_redirect(['features_saved'=>1]);
        }
        $key=$this->whatsapp_key();
        if($key==='')$this->features_redirect(['features_error'=>'wa_required']);
        [$code,$body,,$err]=$this->whatsapp_http(UmGateway::accountsRequest($key));
        if($code===401)$this->features_redirect(['features_error'=>'wa_key_refused']);
        if($code===403)$this->features_redirect(['features_error'=>'wa_scope']);
        $list=$code>=200&&$code<300?UmGateway::parseAccounts($body):null;
        if($list===null)$this->features_redirect(['features_error'=>'wa_unreachable']);
        if(!$list)$this->features_redirect(['features_error'=>'wa_no_number']);
        set_transient('ews_wa_accounts',$list,DAY_IN_SECONDS);
        if(count($list)===1&&$this->whatsapp_gateway()['account_id']!==$list[0]['id']){
            update_option('ews_whatsapp_gateway',['account_id'=>$list[0]['id'],'phone'=>$list[0]['phone'],'name'=>$list[0]['name']],false);
            $this->audit('whatsapp_account_update','settings',0,'WhatsApp number chosen: '.PhoneNumber::mask($list[0]['phone']));
        }
        $this->whatsapp_health_set(['recheck'=>1]);
        if($this->whatsapp_on())$this->whatsapp_health_check();
        $this->features_redirect(['features_saved'=>1,'wa_tested'=>count($list)]);
    }

    /** An administrator turns a person's WhatsApp off (Feature Configuration → the linked people). */
    public function whatsapp_admin_off(){
        if(!current_user_can('manage_options'))wp_die('Access denied');
        $uid=absint($_REQUEST['user_id']??0);   // a link with its own nonce (no second form on the Features page)
        check_admin_referer('ews_whatsapp_admin_off_'.$uid);
        $this->whatsapp_forget($uid,'Turned off by an administrator');
        $this->features_redirect(['features_saved'=>1,'wa_people'=>1]);
    }

    /**
     * Notification Policy Center (owner, after testing W1): how many people linked WhatsApp, and who. Names and states only;
     * the numbers stay on Feature Configuration, where showing them is audited. null while off.
     * @return array{counts:array<string,int>,people:list<array{name:string,state:string,since:string}>}|null
     */
    private function whatsapp_people_summary(){
        if(!$this->whatsapp_on())return null;
        $store=$this->whatsapp_store();
        $people=[];
        foreach($store->contacts(500) as $c){
            $people[]=['name'=>$this->whatsapp_person_name((int)$c->user_id),'state'=>(string)$c->state,
                'since'=>$c->confirmed_at?get_date_from_gmt((string)$c->confirmed_at,'j M Y'):'—'];
        }
        usort($people,function($a,$b){return [$a['state']!=='confirmed',$a['name']]<=>[$b['state']!=='confirmed',$b['name']];});
        return ['counts'=>$store->contactCounts(),'people'=>$people];
    }

    /** The Notification Settings column, saved only while on (a form without it keeps the saved choices). */
    private function whatsapp_policy_save(array $post){
        if(!$this->whatsapp_on()||!isset($post['wa_policy_present']))return;
        $kinds=array_keys($this->notification_policy_categories());
        $new=WhatsAppSettings::policyFromPost($post['wa_policy']??[],$kinds);
        if($new===$this->whatsapp_policy())return;
        update_option('ews_whatsapp_policy',$this->journey_keep($this->announce_keep($new,'ews_whatsapp_policy','announcement'),'ews_whatsapp_policy'),false);
        $this->audit('whatsapp_policy_update','settings',0,'WhatsApp: '.implode(', ',array_keys(array_filter($new))));
    }
}
