<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Attendance\AttendanceCommand;
use WorkforceOne\Attendance\AttendanceResult;
use WorkforceOne\Attendance\Data\OfflineStore;
use WorkforceOne\Attendance\FaceMatch;
use WorkforceOne\Attendance\OfflinePressRules as Rules;
use WorkforceOne\Attendance\SignInRules;
use WorkforceOne\Attendance\Data\WordPressOfflineStore;
use WorkforceOne\Settings\OfflineMode;
use WorkforceOne\Support\EcdsaVerify;

/**
 * Offline mode of the installed app (3.31.183, docs/tasks/offline-mode.md, owner 2026-12-10): saved pages open offline, and a Sign In /
 * Out pressed offline is kept on the phone (signed by the phone's own key) and sent when back online. The server accepts it
 * automatically when every check passes; otherwise it goes to the manager as an attendance correction. One switch, off by default;
 * needs the Offline screen and Attendance Corrections on (owner Q1). While it is off nothing changes. No SQL here.
 */
trait EWS_Offline_Mode_Trait {

    /** @var \WorkforceOne\Attendance\Data\OfflineStore|null */
    private $ews_offline_store=null;
    /** @var array{enabled:int,max_delay_hours:int,monthly_cap:int}|null */
    private $ews_offline_mode=null;
    /** @var bool the option was ever saved (offline_mode_settings() reads it once) */
    private $ews_offline_mode_saved=false;

    /** Offline mode was on here at some time (its option exists). One read, shared with offline_mode_settings(). */
    private function offline_mode_ever(){
        $this->offline_mode_settings();
        return $this->ews_offline_mode_saved;
    }

    private function offline_store(){
        if($this->ews_offline_store===null){global $wpdb;$this->ews_offline_store=new WordPressOfflineStore($wpdb);}
        return $this->ews_offline_store;
    }

    /** @return array{enabled:int,max_delay_hours:int,monthly_cap:int} */
    private function offline_mode_settings(){
        if($this->ews_offline_mode===null){$raw=$this->option('ews_offline_mode');$this->ews_offline_mode_saved=(bool)$raw;$this->ews_offline_mode=OfflineMode::config($raw);}
        return $this->ews_offline_mode;
    }

    /** On: its switch, and what it needs still on (the Offline screen and Attendance Corrections). */
    private function offline_mode_enabled(){
        return !empty($this->offline_mode_settings()['enabled'])&&$this->offline_enabled()&&$this->corrections_enabled();
    }

    private function ensure_offline_mode_schema(){
        return $this->offline_store()->ensureSchema();
    }

    // ------------------------------------------------------------------ Feature Configuration

    /**
     * The block's values, checked before anything on the page is saved. Turning it on needs the Offline screen and Attendance
     * Corrections on (as this same form leaves them), and makes its tables. @return array<string,int>|null null: not posted
     */
    private function offline_mode_features_validate(array $post){
        if(!isset($post['offline_mode_present'])||!current_user_can('manage_options'))return null;
        $was=$this->offline_mode_settings();
        $v=OfflineMode::fromPost($post,$was);
        if(is_string($v))$this->features_redirect(['features_error'=>$v]);
        $screen=isset($post['offline_present'])?!empty($post['offline_enabled']):$this->offline_enabled();
        $cx=isset($post['corrections_present'])?!empty($post['corrections_enabled']):$this->corrections_enabled();
        // The Offline Screen or Corrections turned off while it is on: it is turned off too, and stays off (owner, 3.31.183).
        if($v['enabled']&&$was['enabled']&&(!$screen||!$cx)){$v['enabled']=0;$this->ews_offline_stopped_by=!$screen?'the Offline Screen':'Attendance Corrections';}
        if($v['enabled']&&!$was['enabled']){
            if(!$screen||!$cx)$this->features_redirect(['features_error'=>'offline_mode_needs']);
            if(!$this->ensure_offline_mode_schema())$this->features_redirect(['features_error'=>'offline_mode_table']);
        }
        return $v;
    }

    /** Saves what offline_mode_features_validate() returned, only when it changed: a save that leaves it off writes nothing. */
    private function offline_mode_features_save($v){
        if(!is_array($v))return;
        $was=$this->offline_mode_settings();
        if($v==$was)return;
        update_option('ews_offline_mode',$v,false);
        $this->ews_offline_mode=null;
        $this->audit('offline_mode_update','settings',0,OfflineMode::summary($v).($this->ews_offline_stopped_by?' (turned off because '.$this->ews_offline_stopped_by.' was turned off)':''));
        if($was['enabled']&&!$v['enabled'])$this->offline_mode_switched_off();
    }

    /** @var string what turned offline mode off with it in this save ('' = its own switch) */
    private $ews_offline_stopped_by='';

    /**
     * Turned off (owner, 3.31.183): Sign Outs still waiting for their Sign In are kept as Sign In attempts (evidence for the manager,
     * not attendance), and the employee is told. Presses that arrive later are kept the same way (offline_press_receive).
     */
    private function offline_mode_switched_off(){
        $store=$this->offline_store();
        if(!$store->exists())return;
        foreach($store->expiredWaiting(gmdate('Y-m-d H:i:s',current_time('timestamp')+60),500) as $p){
            if(!$store->claimWaiting((int)$p->id))continue;
            $emp=$this->people_employee((int)$p->employee_id,true);
            if(!$emp){$store->finish((int)$p->id,['decision'=>'refused','reason'=>'no_employee']);continue;}
            $this->offline_press_attempt($emp,$store->press((int)$p->id),'switched_off');
        }
    }

    /**
     * A press kept as a refused Sign In attempt (3.31.92 evidence: the manager sees it, it is not attendance), when attempts are kept;
     * the press itself is marked "attempt" either way, and the employee is told it was not recorded. @return array{0:string,1:string}
     */
    private function offline_press_attempt($emp,$press,$reason){
        $kept=false;
        if($this->attempts_enabled()){
            $unix=(int)$press->press_unix;$off=$this->offline_local_offset($unix);$type=(string)$press->event_type;
            $r=$this->services()->evidence()->offline($emp,$type,gmdate('Y-m-d H:i:s',$unix+$off-900),gmdate('Y-m-d H:i:s',$unix+$off+900),
                $type==='sign_in'?['sign_in','late_sign_in']:['sign_out'],gmdate('Y-m-d 00:00:00',current_time('timestamp')),[
                'event_type'=>$type,'result'=>'not_reached','reason'=>'no_network','attempted_at'=>(string)$press->press_at,
                'phone_time'=>$press->phone_press_ms?gmdate('Y-m-d H:i:s',(int)floor((int)$press->phone_press_ms/1000)+$off):null,'clock_skew'=>0,'time_sure'=>(int)$press->time_sure,
                'reported_at'=>current_time('mysql'),'latitude'=>$press->latitude!==null?(float)$press->latitude:null,'longitude'=>$press->longitude!==null?(float)$press->longitude:null,
                'accuracy'=>$press->accuracy!==null?(float)$press->accuracy:null,'source'=>'offline'],(int)$emp->wp_user_id,(string)$press->ip_address,(string)$press->device);
            $kept=$r==='kept';
        }
        $this->offline_store()->finish((int)$press->id,['decision'=>'attempt','reason'=>substr($reason,0,40)]);
        $this->audit('offline_press_attempt','employee',(int)$emp->id,$emp->name.' / '.$press->event_type.' '.$press->press_at.' (offline): offline mode is off'.($kept?', kept as a Sign In attempt':', not kept (attempts are off)'));
        return $this->offline_press_result($emp,$this->offline_store()->press((int)$press->id));
    }

    // ------------------------------------------------------------------ the phone: its key and the server's time

    /** JSON for the phone; an offline-mode answer is never cached. */
    private function offline_json($data,$status=200){
        nocache_headers();
        wp_send_json($data,$status);
    }

    /** The phone's own key (3.31.183): the public half is kept, the private half never leaves the phone. One phone per employee (owner Q4). */
    public function offline_device_register(){
        if(!is_user_logged_in())$this->offline_json(['ok'=>false,'error'=>'login'],401);
        check_ajax_referer('ews_offline','_wpnonce');
        if(!$this->offline_mode_enabled())$this->offline_json(['ok'=>false,'error'=>'off']);
        $emp=$this->current_employee();
        if(!$emp)$this->offline_json(['ok'=>false,'error'=>'employee'],403);
        $uuid=strtolower(sanitize_text_field(wp_unslash($_POST['device_uuid']??'')));
        $key=preg_replace('/[^A-Za-z0-9+\/=]/','',(string)wp_unslash($_POST['public_key']??'')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only base64 characters are kept
        if(!preg_match('/^[0-9a-f-]{36}$/',$uuid)||EcdsaVerify::spkiPem((string)$key)==='')$this->offline_json(['ok'=>false,'error'=>'key'],400);
        $uid=get_current_user_id();$was=$this->offline_store()->activeDevice($uid);
        $label=\WorkforceOne\Attendance\DeviceLabel::from(isset($_SERVER["HTTP_USER_AGENT"])?sanitize_text_field(wp_unslash($_SERVER["HTTP_USER_AGENT"])):"");
        $id=$this->offline_store()->registerDevice($uid,(int)$emp->id,$uuid,(string)$key,$label,current_time('mysql'));
        if(!$id)$this->offline_json(['ok'=>false,'error'=>'save'],500);
        if(!$was||(int)$was->id!==$id)$this->audit('offline_device_registered','employee',(int)$emp->id,$emp->name.' / '.$label.($was?' (replaces '.$was->label.')':''));
        $an=$this->offline_anchor_for($uid,$id,(string)wp_unslash($_POST['doc']??'')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- an id compared with the stored one
        $this->offline_store()->touchDevice($id,current_time('mysql'),(string)$an['anchor']['doc'],0,(int)$an['anchor']['server_ms'],$this->offline_keep_ms());
        $this->offline_json(['ok'=>true,'device_id'=>$id]+$an);
    }

    /** A server-signed time for the phone (§5.2): presses offline count from it. Each one is also a contact (owner Q2). */
    public function offline_anchor(){
        if(!is_user_logged_in())$this->offline_json(['ok'=>false,'error'=>'login'],401);
        check_ajax_referer('ews_offline','_wpnonce');
        if(!$this->offline_mode_enabled())$this->offline_json(['ok'=>false,'error'=>'off']);
        $uid=get_current_user_id();$dev=$this->offline_store()->activeDevice($uid);
        if(!$dev||(int)$dev->id!==absint($_POST['device_id']??0))$this->offline_json(['ok'=>false,'error'=>'device'],403);
        $doc=preg_replace('/[^0-9a-f-]/','',strtolower((string)wp_unslash($_POST['doc']??''))); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only hex and dashes are kept
        $an=$this->offline_anchor_for($uid,(int)$dev->id,$doc);
        $this->offline_store()->touchDevice((int)$dev->id,current_time('mysql'),substr($doc,0,36),intval(wp_unslash($_POST['perf']??0)),(int)$an['anchor']['server_ms'],$this->offline_keep_ms());
        $this->offline_json(['ok'=>true]+$an);
    }

    /** Log out on this phone (the phone script asks first): only this phone's key stops (review 3.31.183: not every phone of the person). */
    public function offline_device_revoke(){
        if(!is_user_logged_in())$this->offline_json(['ok'=>false,'error'=>'login'],401);
        check_ajax_referer('ews_offline','_wpnonce');
        $dev=$this->offline_store()->device(absint($_POST['device_id']??0));
        if(!$dev||(int)$dev->user_id!==get_current_user_id())$this->offline_json(['ok'=>false,'error'=>'device'],403);
        if($this->offline_store()->revokeDevice((int)$dev->id,'logout',current_time('mysql')))$this->audit('offline_device_revoked','user',get_current_user_id(),'Offline phone key revoked: logout ('.$dev->label.')');
        $this->offline_json(['ok'=>true]);
    }

    /** How long the contacts of a phone are kept: the longest delay and the 2 hours before it. */
    private function offline_keep_ms(){
        return ((int)$this->offline_mode_settings()['max_delay_hours']*3600+OfflineMode::LAST_CONTACT_SECONDS)*1000;
    }

    /** @return array{anchor:array<string,mixed>} */
    private function offline_anchor_for($uid,$device_id,$doc){
        $doc=substr(preg_replace('/[^0-9a-f-]/','',strtolower((string)$doc)),0,36);
        $ms=(int)floor(microtime(true)*1000);
        $a=['uid'=>(int)$uid,'device_id'=>(int)$device_id,'server_ms'=>$ms,'doc'=>$doc,'exp'=>$ms+4*DAY_IN_SECONDS*1000];   // past the longest delay (72 h) and the 2 hours before it
        $a['sig']=$this->offline_anchor_sig($a);
        return ['anchor'=>$a];
    }

    private function offline_anchor_sig(array $a){
        return hash_hmac('sha256',(int)$a['uid'].'|'.(int)$a['device_id'].'|'.(int)$a['server_ms'].'|'.(string)$a['doc'].'|'.(int)$a['exp'],wp_salt('auth').'|wfo-offline');
    }

    // ------------------------------------------------------------------ the presses

    /** Not logged in (the session ended): 401, so the phone keeps the presses until the same person logs in again. */
    public function offline_press_nopriv(){
        $this->offline_json(['ok'=>false,'error'=>'login'],401);
    }

    /**
     * The presses a phone kept offline (§5.5): each signed by the phone's key over its own JSON. No nonce (it may be days old): the
     * signature, the session and a header a cross-site form cannot send stand for it. Each press is answered once, whatever the retries.
     */
    public function offline_press_receive(){
        if(!is_user_logged_in())$this->offline_json(['ok'=>false,'error'=>'login'],401);
        if('1'!==sanitize_text_field(wp_unslash($_SERVER['HTTP_X_WFO_OFFLINE']??'')))$this->offline_json(['ok'=>false,'error'=>'header'],400);
        $body=json_decode((string)file_get_contents('php://input'),true);
        if(!is_array($body)||!is_array($body['presses']??null))$this->offline_json(['ok'=>false,'error'=>'body'],400);
        $uid=get_current_user_id();
        if(!$this->offline_mode_enabled()&&!$this->offline_store()->exists()){
            // Never on here: nothing to check a press against.
            $this->offline_json(['ok'=>true,'results'=>array_map(function($p){$pl=json_decode((string)($p['payload']??''),true);return ['uuid'=>(string)($pl['uuid']??''),'outcome'=>'off','message'=>__('Offline mode is off: this press was not recorded. Sign In again with the internet on.','workforce-one')];},array_slice($body['presses'],0,Rules::QUEUE))]);
        }
        $emp=$this->current_employee();
        if(!$emp)$this->offline_json(['ok'=>false,'error'=>'employee'],403);
        $receivedMs=(int)floor(microtime(true)*1000);
        $uploadMs=(int)($body['phone_upload_ms']??0);
        $items=[];
        foreach(array_slice($body['presses'],0,Rules::QUEUE) as $p){
            $raw=(string)($p['payload']??'');$pl=json_decode($raw,true);
            if(is_array($pl))$items[]=['raw'=>$raw,'sig'=>(string)($p['sig']??''),'pl'=>$pl];
        }
        usort($items,function($a,$b){return (int)($a['pl']['phone_press_ms']??0)<=>(int)($b['pl']['phone_press_ms']??0);});
        $out=[];
        $this->offline_invalid=0;
        foreach($items as $it)$out[]=$this->offline_press_one($emp,$it['pl'],$it['sig'],$it['raw'],$receivedMs,$uploadMs);
        // One audit row per upload, however many presses were dropped (review: no flood of rows).
        if($this->offline_invalid)$this->audit('offline_press_invalid','employee',$emp?(int)$emp->id:0,($emp?$emp->name:'user #'.$uid).' / '.$this->offline_invalid.' press(es) that could not be verified (device, signature or anchor) dropped');
        $this->offline_json(['ok'=>true,'results'=>$out]);
    }

    /** @var int presses dropped as invalid in this upload */
    private $offline_invalid=0;

    /**
     * The phone that signed a press: the anchor's device, this person's, still valid, or revoked by a newer phone or Log out after
     * the anchor was given (review 3.31.183 #1: presses kept before must still arrive). A new password revokes them all.
     */
    private function offline_press_device($uid,array $a){
        $dev=$this->offline_store()->device((int)($a['device_id']??0));
        if(!$dev||(int)$dev->user_id!==(int)$uid)return null;
        if($dev->revoked_at===null)return $dev;
        if(!in_array((string)$dev->revoked_reason,['replaced','logout'],true))return null;
        $revokedMs=((int)strtotime((string)$dev->revoked_at)-$this->offline_local_offset())*1000;
        return (int)($a['server_ms']??0)<$revokedMs?$dev:null;
    }

    /** @param array<string,mixed> $pl @return array{uuid:string,outcome:string,message:string} */
    private function offline_press_one($emp,array $pl,$sig,$raw,$receivedMs,$uploadMs){
        $uid=get_current_user_id();
        $uuid=strtolower(preg_replace('/[^0-9a-fA-F-]/','',(string)($pl['uuid']??'')));
        $type=($pl['type']??'')==='sign_out'?'sign_out':'sign_in';
        $answer=function($outcome,$message)use($uuid){return ['uuid'=>$uuid,'outcome'=>$outcome,'message'=>$message];};
        $a=is_array($pl['anchor']??null)?$pl['anchor']:[];
        $dev=$this->offline_press_device($uid,$a);
        $valid=$emp&&$dev&&(int)($a['exp']??0)>=$receivedMs&&strlen($uuid)===36&&EcdsaVerify::verify((string)$raw,(string)$sig,(string)$dev->public_key)
            &&isset($a['sig'])&&hash_equals($this->offline_anchor_sig($a),(string)$a['sig'])&&(int)($a['uid']??0)===$uid&&(int)($a['device_id']??0)===(int)$dev->id;
        if(!$valid){
            $this->offline_invalid++;
            return $answer('invalid',__('This press could not be checked and was not recorded. Sign In again.','workforce-one'));
        }
        $store=$this->offline_store();
        $known=$store->pressByUuid($uid,$uuid);
        // A press left half-way by a request that died (more than a minute ago) is taken again (review 3.31.183 #7).
        $retake=$known&&$known->decision==='processing'&&$store->reclaim((int)$known->id,gmdate('Y-m-d H:i:s',current_time('timestamp')-60),current_time('mysql'));
        if($known&&!$retake)return $answer($known->decision==='processing'?'in_progress':(string)$known->decision,$this->offline_press_message($known));
        $s=$this->offline_mode_settings();
        $contacts=json_decode((string)($dev->contacts??''),true);
        $contacts=is_array($contacts)?array_map('intval',$contacts):[];
        if(!$contacts&&$dev->last_contact_at)$contacts=[((int)strtotime((string)$dev->last_contact_at)-$this->offline_local_offset())*1000];
        $t=Rules::time(['anchor_server_ms'=>(int)$a['server_ms'],'anchor_phone_ms'=>(int)($pl['anchor_phone_ms']??0),'anchor_doc'=>(string)($a['doc']??''),
            'press_doc'=>(string)($pl['press_doc']??''),'mono_ms'=>(int)($pl['mono_ms']??0),'wall_ms'=>(int)($pl['wall_ms']??0),'phone_press_ms'=>(int)($pl['phone_press_ms']??0),
            'phone_upload_ms'=>$uploadMs],$receivedMs,(int)$s['max_delay_hours']*3600,$contacts,$type,OfflineMode::LAST_CONTACT_SECONDS);
        $unix=(int)floor($t['ms']/1000);$local=$unix+$this->offline_local_offset($unix);
        $num=function($k)use($pl){return isset($pl[$k])&&is_numeric($pl[$k])?(float)$pl[$k]:null;};
        $id=$retake?(int)$known->id:$store->claim(['user_id'=>$uid,'employee_id'=>(int)$emp->id,'device_id'=>(int)$dev->id,'press_uuid'=>$uuid,'event_type'=>$type,
            'press_at'=>gmdate('Y-m-d H:i:s',$local),'press_unix'=>$unix,'received_at'=>current_time('mysql'),'delay_s'=>(int)floor($t['delay_ms']/1000),'time_sure'=>$t['sure']?1:0,
            'anchor_server_ms'=>(int)$a['server_ms'],'anchor_doc'=>substr((string)($a['doc']??''),0,36),'press_doc'=>substr((string)($pl['press_doc']??''),0,36),
            'mono_ms'=>(int)($pl['mono_ms']??0),'wall_ms'=>(int)($pl['wall_ms']??0),'phone_press_ms'=>(int)($pl['phone_press_ms']??0),'phone_upload_ms'=>$uploadMs,
            'latitude'=>$num('lat'),'longitude'=>$num('lng'),'accuracy'=>$num('acc'),'location_ts'=>isset($pl['loc_ts'])&&is_numeric($pl['loc_ts'])?(int)$pl['loc_ts']:null,
            'ip_address'=>isset($_SERVER['REMOTE_ADDR'])?sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])):'','device'=>substr((string)$dev->label,0,190)]);
        if(!$id){$k=$store->pressByUuid($uid,$uuid);return $answer($k?(string)$k->decision:'in_progress',$k?$this->offline_press_message($k):'');}
        // Switched off since it was pressed (owner, 3.31.183): checked as before, then kept as a Sign In attempt, never attendance.
        if(!$this->offline_mode_enabled())return $answer(...$this->offline_press_attempt($emp,$store->press($id),'off'));
        // The face, matched on the server as online (§5.4): the descriptor is not kept.
        $face=$this->offline_face_state($emp,$pl['face']??null,$type);
        $press=$store->press($id);
        $press->checks_extra=['time_reasons'=>$t['reasons'],'face'=>$face];
        $res=$this->offline_press_decide_locked($emp,$press,$t['reasons'],$t['sure'],$face);
        if($res && $face==='matched')$this->face_remember($uid,array_map('floatval',array_values((array)$pl['face']['d'])));
        return $res?$answer(...$res):$answer('in_progress','');
    }

    /** Seconds the site's local time is ahead of Unix time (current_time('timestamp') - time()). */
    /** The site's offset from UTC in seconds, at $unix (a press across a summer-time change keeps its own hour), or now. */
    private function offline_local_offset($unix=null){
        if($unix===null)return (int)current_time('timestamp')-time();
        try{return (new \DateTime('@'.(int)$unix))->setTimezone(wp_timezone())->getOffset();}catch(\Exception $e){return (int)current_time('timestamp')-time();}
    }

    /**
     * offline_press_decide() one employee at a time (review 3.31.183 #6: two decisions at once could both pass the monthly number).
     * @return array{0:string,1:string}|null null: busy, the press stays "processing" and the phone sends it again
     */
    private function offline_press_decide_locked($emp,$press,array $timeReasons,$sure,$face){
        return $this->ews_with_lock('offline_'.(int)$emp->id,function()use($emp,$press,$timeReasons,$sure,$face){return $this->offline_press_decide($emp,$press,$timeReasons,$sure,$face);},null);
    }

    /** not_required | matched | failed | replay | missing. The caller remembers a matched one once the press is decided: a press sent again after a busy lock is not a replay (3.31.231). */
    private function offline_face_state($emp,$face,$type){
        if(!$this->face_signin_enabled()||$type!=='sign_in')return 'not_required';   // as online: the face is asked for a Sign In only
        $tpl=is_array($face)&&is_array($face['d']??null)?array_map('floatval',array_values($face['d'])):[];
        if(!$tpl)return 'missing';
        $stored=$this->face_template_for_employee($emp->id);
        if(!$stored)return 'missing';
        $ok=FaceMatch::matches($tpl,$stored,(float)$this->face_signin_setting('face_match_threshold',.60));
        if($ok!==true)return 'failed';
        $uid=get_current_user_id();
        if(FaceMatch::isReplay($tpl,array_merge([$stored],array_map(function($x){return $x['d'];},$this->face_recent($uid))))){
            $this->audit('face_replay','employee',(int)$emp->id,$emp->name.' / an offline press sent a face descriptor already used (to the manager)');
            return 'replay';
        }
        return 'matched';
    }

    /**
     * Decides a press (and again a waiting one): the rules as of its time, then automatic, the manager, waiting or refused (§5.5).
     * @param list<string> $timeReasons @return array{0:string,1:string}|null outcome, message; null: as offline_press_decide_locked()
     */
    private function offline_press_decide($emp,$press,array $timeReasons,$sure,$face){
        $store=$this->offline_store();$s=$this->offline_mode_settings();
        $local=(int)$press->press_unix+$this->offline_local_offset((int)$press->press_unix);
        $cmd=new AttendanceCommand($press->event_type==='sign_out'?AttendanceCommand::SIGN_OUT:AttendanceCommand::SIGN_IN);
        $cmd->latitude=$press->latitude!==null?(float)$press->latitude:null;$cmd->longitude=$press->longitude!==null?(float)$press->longitude:null;
        $cmd->accuracy=$press->accuracy!==null?(float)$press->accuracy:null;$cmd->locationTimestampMs=$press->location_ts!==null?(int)$press->location_ts:null;
        $cmd->faceOk=true;   // the face is judged here, not by the online rule
        $svc=$this->services()->attendance($this->attendance_site_at($local,(int)$press->press_unix));
        $chk=$svc->check($cmd);
        $rule=$chk->ok||$chk->code===AttendanceResult::OUTSIDE_LOCATION?'':(string)$chk->code;
        $d=$chk->details;
        $workDate=(string)$this->attendance_day((int)$emp->id,$local);
        [$locOk,$locWhy]=$chk->code===AttendanceResult::OUTSIDE_LOCATION?[false,'outside']:Rules::locationSound((string)$press->event_type,!empty($d['requires_location']),!empty($d['enforced']),
            $cmd->latitude,$cmd->longitude,$cmd->accuracy,$cmd->locationTimestampMs,(int)$press->press_unix*1000,(string)($d['integrity_status']??''),(string)($d['location_status']??''));
        // A Sign In / Out already there: a later Sign In or an earlier Sign Out changes nothing; otherwise the manager may move it.
        $day=$this->cx_day((int)$emp->id,$workDate);$at=gmdate('Y-m-d H:i:s',$local);$fix='';
        if($rule===SignInRules::ALREADY_SIGNED_IN){if($day['in']&&$at>=(string)$day['in']->event_at)$rule='duplicate';else $fix='time_in';}
        if($rule===SignInRules::ALREADY_SIGNED_OUT){if($day['out']&&$at<=(string)$day['out']->event_at)$rule='duplicate';else $fix='time_out';}
        [$from,$to]=Rules::month($workDate);
        $closed=function()use($workDate){$m=$this->payroll_closed_months($workDate,$workDate);return $m===null||(bool)$m;};   // not known: taken for closed, so the manager gets it
        $f=['rule'=>$rule==='duplicate'?'':$rule,'time_sure'=>$sure,'time_reasons'=>$timeReasons,'location_ok'=>$locOk,'location_reason'=>$locWhy,'face'=>$face,
            'auto_count'=>$store->autoCount((int)$emp->id,$from,$to),'cap'=>(int)$s['monthly_cap'],
            'month_closed'=>$closed(),
            'pending_correction'=>(bool)$this->cx_pending_for_day((int)$emp->id,$workDate)];
        $dec=$rule==='duplicate'?['decision'=>Rules::DUPLICATE,'reason'=>'duplicate']:Rules::decide($f);
        if($fix!==''&&$dec['decision']!==Rules::REFUSED)$dec=['decision'=>Rules::MANAGER,'reason'=>$fix];
        $fields=['work_date'=>$workDate,'distance_meters'=>isset($d['distance'])&&$d['distance']!==null?(float)$d['distance']:null,'location_status'=>substr((string)($d['location_status']??''),0,20),
            'integrity_status'=>substr((string)($d['integrity_status']??''),0,30),'integrity_reason'=>substr((string)($d['integrity_reason']??''),0,190),'face'=>$face,
            'checks'=>wp_json_encode(['time_reasons'=>$timeReasons,'location'=>$locWhy,'checks'=>Rules::checks($f)])];
        if($dec['decision']===Rules::AUTO){
            $cmd->source='offline';
            // A day of an earlier month (3.31.231): under the lock of closing it, and looked at again there. In between it would be on no payslip.
            $r=$this->cx_month_lock($workDate,function()use($svc,$cmd,$closed,$workDate){return substr($workDate,0,7)<current_time('Y-m') && $closed()?'closed':$svc->record($cmd);});
            if($r==='busy')return null;   // the payroll lock is taken for long: the phone sends it again
            if(is_object($r) && $r->ok){
                $store->finish((int)$press->id,$fields+['decision'=>'auto','reason'=>'','time_log_id'=>(int)($r->details['event_id']??0)]);
                $this->audit('offline_press_auto','time_log',(int)($r->details['event_id']??0),$emp->name.' / '.$press->event_type.' '.$at.' (offline, arrived '.$press->received_at.', '.(int)$press->delay_s.' s later)');
                if((int)$f['auto_count']+1===(int)$s['monthly_cap'])$this->audit('offline_cap_reached','employee',(int)$emp->id,$emp->name.' / '.$s['monthly_cap'].' automatic offline presses in '.substr($workDate,0,7));
                return $this->offline_press_result($emp,$store->press((int)$press->id));
            }
            $dec=['decision'=>Rules::MANAGER,'reason'=>is_object($r)?(string)$r->code:'month_closed'];   // a Sign In recorded meanwhile: the manager decides
        }
        if($dec['decision']===Rules::MANAGER){
            $cx=$this->offline_press_correction($emp,$press,$workDate,$at,$dec['reason'],$fix);
            if(is_int($cx)){
                $store->finish((int)$press->id,$fields+['decision'=>'manager','reason'=>substr($dec['reason'],0,40),'correction_id'=>$cx]);
                $this->audit('offline_press_manager','employee',(int)$emp->id,$emp->name.' / '.$press->event_type.' '.$at.' (offline) → correction #'.$cx.' / '.$dec['reason']);
                return $this->offline_press_result($emp,$store->press((int)$press->id));
            }
            $dec=['decision'=>Rules::REFUSED,'reason'=>'cx_'.$cx];
        }
        if($dec['decision']===Rules::WAITING){
            $store->finish((int)$press->id,$fields+['decision'=>'waiting','reason'=>'not_signed_in']);
            return $this->offline_press_result($emp,$store->press((int)$press->id));
        }
        $store->finish((int)$press->id,$fields+['decision'=>$dec['decision']===Rules::DUPLICATE?'duplicate':'refused','reason'=>substr((string)$dec['reason'],0,40)]);
        $this->audit($dec['decision']===Rules::DUPLICATE?'offline_press_duplicate':'offline_press_refused','employee',(int)$emp->id,$emp->name.' / '.$press->event_type.' '.$at.' (offline) / '.$dec['reason']);
        return $this->offline_press_result($emp,$store->press((int)$press->id));
    }

    /** The correction for the manager (§5.5 step 6). @return int|string its id, or CorrectionRules' error */
    private function offline_press_correction($emp,$press,$workDate,$at,$reason,$fix){
        $hm=substr($at,11,5);$in=($press->event_type==='sign_in');
        $input=['date'=>$workDate,'reason'=>$this->offline_reason_text($press,$reason)];
        if($fix==='time_in')$input+=['type'=>'time','target'=>'sign_in','time_in'=>$hm];
        elseif($fix==='time_out')$input+=['type'=>'time','target'=>'sign_out','time_out'=>$hm];
        elseif($in)$input+=['type'=>'in','time_in'=>$hm];
        else $input+=['type'=>'out','time_out'=>$hm];
        $r=$this->cx_create($emp,$input,'offline');
        return !empty($r['id'])?(int)$r['id']:(string)($r['error']??'save');
    }

    /** The manager's reason line (English in the record; the panel shows each check in the reader's language). */
    private function offline_reason_text($press,$reason){
        $what=$press->event_type==='sign_out'?'Sign Out':'Sign In';
        return sprintf('Offline %s %s, arrived %s. Not accepted automatically: %s.',$what,substr((string)$press->press_at,11,5),substr((string)$press->received_at,11,5),$this->offline_reason_label($reason));
    }

    private function offline_reason_label($reason){
        $map=['clock_changed'=>__('the phone clock was changed','workforce-one'),'restarted'=>__('the app was opened again while offline, so its time cannot be proven','workforce-one'),
            'time_unproven'=>__('the time cannot be proven','workforce-one'),'was_online'=>__('the phone was online after the press','workforce-one'),
            'late'=>__('it arrived after the longest delay','workforce-one'),'stale_contact'=>__('more than 2 hours after the phone was last online','workforce-one'),
            'no_location'=>__('no location','workforce-one'),'accuracy'=>__('the location was not precise enough','workforce-one'),'fix_age'=>__('the location was too old','workforce-one'),
            'integrity'=>__('the location looked unreliable','workforce-one'),'outside'=>__('outside the work location','workforce-one'),
            'face_failed'=>__('the face did not match','workforce-one'),'face_replay'=>__('the face check was not a live capture','workforce-one'),'face_missing'=>__('no face check','workforce-one'),
            'month_closed'=>__('the payroll month is closed','workforce-one'),'pending_correction'=>__('a correction for that day is waiting','workforce-one'),
            'cap'=>__('the monthly number of automatic offline presses was reached','workforce-one'),'time_in'=>__('it is earlier than the Sign In recorded','workforce-one'),
            'time_out'=>__('it is later than the Sign Out recorded','workforce-one'),'too_early'=>__('outside the Sign In window','workforce-one'),'too_late'=>__('outside the Sign In window','workforce-one')];
        return $map[$reason]??str_replace('_',' ',(string)$reason);
    }

    /** What the employee is told, and the notice when the phone did not show it live. @return array{0:string,1:string} */
    private function offline_press_result($emp,$press){
        $msg=$this->offline_press_message($press);
        if(in_array($press->decision,['auto','manager','refused','attempt'],true)&&(int)$emp->wp_user_id)
            $this->notify((int)$emp->wp_user_id,'correction',$press->decision==='auto'?__('Offline press recorded','workforce-one'):($press->decision==='manager'?__('Offline press sent to your manager','workforce-one'):__('Offline press not recorded','workforce-one')),
                $msg,['url'=>add_query_arg('ews_view',$press->decision==='manager'?'corrections':'time',$this->app_home_url()),'push'=>false,'whatsapp'=>false]);
        return [(string)$press->decision,$msg];
    }

    private function offline_press_message($press){
        $what=$press->event_type==='sign_out'?__('Sign Out','workforce-one'):__('Sign In','workforce-one');$hm=substr((string)$press->press_at,11,5);
        switch($press->decision){
            /* translators: 1: Sign In / Sign Out, 2: time */
            case 'auto': return sprintf(__('Your %1$s at %2$s was recorded (offline).','workforce-one'),$what,$hm);
            /* translators: 1: Sign In / Sign Out, 2: time, 3: reason */
            case 'manager': return sprintf(__('Your %1$s at %2$s was sent to your manager: %3$s.','workforce-one'),$what,$hm,$this->offline_reason_label((string)$press->reason));
            /* translators: 1: Sign In / Sign Out, 2: time */
            case 'waiting': return sprintf(__('Your %1$s at %2$s is waiting for your Sign In of that day.','workforce-one'),$what,$hm);
            case 'duplicate': return '';
            /* translators: 1: Sign In / Sign Out, 2: time, 3: reason */
            default: return sprintf(__('Your %1$s at %2$s was not recorded: %3$s.','workforce-one'),$what,$hm,$this->offline_refusal_label((string)$press->reason));
        }
    }

    private function offline_refusal_label($reason){
        $map=['not_working_day'=>__('it is not a working day for you','workforce-one'),'general_leave'=>__('it is a company holiday','workforce-one'),
            'attendance_disabled'=>__('attendance is not tracked for you','workforce-one'),'no_employee'=>__('no employee profile','workforce-one'),
            'too_early'=>__('it was before the Sign In window','workforce-one'),'too_late'=>__('it was after the Sign In window','workforce-one'),
            'no_sign_in'=>__('there is no Sign In that day; ask for a correction of the whole day','workforce-one'),
            'off'=>__('offline mode was turned off; ask for a correction if you need it','workforce-one'),'switched_off'=>__('offline mode was turned off; ask for a correction if you need it','workforce-one')];
        return $map[$reason]??str_replace('_',' ',(string)$reason);
    }

    /**
     * Waiting Sign Outs (owner Q6), every 5 minutes with the corrections job: decided again once the day has a Sign In; after the longest
     * delay without one, kept as not recorded (no correction), and the employee is told to ask for the whole day.
     */
    private function offline_mode_tick(){
        // Off after being on: only the cleanup goes on (owner, 3.31.183). Never on: nothing at all, not even a table check.
        if(!$this->offline_mode_enabled()){if($this->offline_mode_ever()&&$this->offline_store()->exists())$this->offline_mode_cleanup();return;}
        if(!$this->offline_store()->exists())return;
        $store=$this->offline_store();$s=$this->offline_mode_settings();
        foreach($store->expiredWaiting(gmdate('Y-m-d H:i:s',current_time('timestamp')+60),50) as $p){
            $emp=$this->people_employee((int)$p->employee_id,true);
            if(!$emp){$store->finish((int)$p->id,['decision'=>'refused','reason'=>'no_employee']);continue;}
            $day=$this->cx_day((int)$emp->id,(string)$p->work_date);
            $expired=strtotime((string)$p->received_at)<current_time('timestamp')-(int)$s['max_delay_hours']*3600;
            if($day['in']){
                // Taken first, so two runs never decide it twice (review 3.31.183 #6).
                if(!$store->claimWaiting((int)$p->id))continue;
                $prev=wp_get_current_user();wp_set_current_user((int)$emp->wp_user_id);
                $c=json_decode((string)$p->checks,true);
                $res=$this->offline_press_decide_locked($emp,$p,(array)($c['time_reasons']??[]),(bool)$p->time_sure,(string)$p->face);
                if($res===null)$store->finish((int)$p->id,['decision'=>'waiting']);   // busy: the next run
                wp_set_current_user($prev?(int)$prev->ID:0);
            }elseif($expired&&!$this->cx_pending_for_day((int)$emp->id,(string)$p->work_date)){
                // Not while that day's Sign In is still with the manager (review 3.31.183 #5): it waits for the decision.
                $store->finish((int)$p->id,['decision'=>'refused','reason'=>'no_sign_in']);
                $this->audit('offline_press_waiting_expired','employee',(int)$emp->id,$emp->name.' / Sign Out '.$p->press_at.' (offline): no Sign In arrived');
                $this->offline_press_result($emp,$store->press((int)$p->id));
            }
        }
        $this->offline_mode_cleanup();
    }

    /** Presses are kept like refused Sign In attempts (§2): their days when attempts are kept, otherwise 90 (review 3.31.183). */
    private function offline_mode_cleanup(){
        // Once a day, not every 5 minutes (performance review).
        if(get_transient('ews_offline_cleanup'))return;
        set_transient('ews_offline_cleanup',1,DAY_IN_SECONDS);
        $ev=$this->evidence_settings();
        $this->offline_store()->deleteBefore(gmdate('Y-m-d H:i:s',current_time('timestamp')-(!empty($ev['attempts'])?(int)$ev['attempt_days']:90)*DAY_IN_SECONDS),500);
    }

    /** Was on, now off: the service worker removes what offline mode kept on phones (owner, 3.31.183). Never on: false (no change). */
    private function offline_mode_gone(){
        return !$this->offline_mode_enabled()&&$this->offline_mode_ever();
    }

    /** For the Features block: what turning it off leaves (owner, 3.31.183). @return array{waiting:int,phones:int,stopped:bool} */
    private function offline_mode_feature_view(){
        $s=$this->offline_mode_settings();
        $c=!empty($s['enabled'])?$this->offline_store()->counts():['waiting'=>0,'phones'=>0];
        return $c+['stopped'=>!empty($s['enabled'])&&!$this->offline_mode_enabled()];
    }

    /** A new password: no phone of the person stays valid (§5.1). */
    public function offline_mode_revoke_user($user_id,$why='password'){
        $uid=is_object($user_id)?(int)$user_id->ID:(int)$user_id;
        if(!$uid||!(bool)$this->option('ews_offline_mode')||!$this->offline_store()->exists())return;
        if($this->offline_store()->revokeDevices($uid,(string)$why,current_time('mysql')))$this->audit('offline_device_revoked','user',$uid,'Offline phone key revoked: '.$why);
    }

    /** The offline presses behind a correction, as the manager's card shows them (§1 Phase 2). @return list<array<string,mixed>> */
    /** @var array<int,list<object>>|null presses of the corrections on the page, read at once (offline_press_prefetch) */
    private $ews_offline_prefetched=null;

    /** @param list<int> $ids correction ids (0 = not offline) */
    private function offline_press_prefetch(array $ids){
        $ids=array_values(array_filter(array_map('intval',$ids)));
        if(!$ids||!$this->offline_store()->exists())return;
        $this->ews_offline_prefetched=$this->offline_store()->pressesForCorrections($ids)+array_fill_keys($ids,[]);
    }

    private function offline_press_evidence($correction_id){
        if(!$this->offline_store()->exists())return [];
        $labels=['time'=>__('Time proven','workforce-one'),'location'=>__('Location','workforce-one'),'face'=>__('Face check','workforce-one'),
            'delay'=>__('Arrived within the longest delay','workforce-one'),'contact'=>__('Within 2 hours of the last connection','workforce-one')];
        $out=[];
        $cid=(int)$correction_id;
        $rows=isset($this->ews_offline_prefetched[$cid])?$this->ews_offline_prefetched[$cid]:($this->offline_store()->pressesForCorrections([$cid])[$cid]??[]);
        foreach($rows as $p){
            $c=json_decode((string)$p->checks,true);$checks=[];
            foreach((array)($c['checks']??[]) as $ck)if(is_array($ck)&&isset($labels[$ck[0]??'']))$checks[]=[$labels[$ck[0]],!empty($ck[1])];
            $loc=$p->latitude!==null?($p->location_status==='inside'?__('inside the work location','workforce-one'):($p->location_status==='outside'?__('outside the work location','workforce-one'):__('recorded','workforce-one')))
                .($p->accuracy!==null?' · '.sprintf(/* translators: %d: metres */__('accuracy %d m','workforce-one'),(int)round((float)$p->accuracy)):''):__('none','workforce-one');
            $out[]=['title'=>sprintf(/* translators: 1: Sign In / Sign Out, 2: reason */__('Offline %1$s to review: %2$s','workforce-one'),$p->event_type==='sign_out'?__('Sign Out','workforce-one'):__('Sign In','workforce-one'),$this->offline_reason_label((string)$p->reason)),
                'pressed'=>substr((string)$p->press_at,0,16),'received'=>substr((string)$p->received_at,0,16),'location'=>$loc,'device'=>(string)$p->device,'checks'=>$checks];
        }
        return $out;
    }

    // ------------------------------------------------------------------ the app: saved pages and the phone's script (§4)

    /**
     * Tells the service worker whose page this is and whether it may keep a copy (§4): only while on, only the employee app's page,
     * and a copy only of the pages in OfflineMode::PAGES (never money or approvals). Hooked on template_redirect.
     */
    public function offline_mode_headers(){
        if(headers_sent()||!$this->offline_mode_enabled()||sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']??'GET'))!=='GET'||!$this->pwa_is_employee_app_page())return;
        $uid=get_current_user_id();
        header('X-WFO-Offline-User: '.(int)$uid);
        $view=sanitize_key(wp_unslash($_GET['ews_view']??'dashboard')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which page is shown, no change
        if($uid&&$this->current_employee()&&in_array($view,OfflineMode::PAGES,true)&&$this->app_view_allowed($view))header('X-WFO-Offline-Copy: 1');
    }

    /** What the service worker adds while on ([] = off: its output stays byte for byte as before). @return array<string,mixed> */
    private function offline_mode_sw_config(){
        if(!$this->offline_mode_enabled())return [];
        $ver=defined('EWS_ASSET_VERSION')?EWS_ASSET_VERSION:'0';
        $face=[];
        if($this->face_signin_enabled()){
            $base=$this->pwa_plugin_root().'assets/vendor/face-api/';
            $face=[$base.'face-api-0.22.2.min.js'];
            foreach(['tiny_face_detector_model-weights_manifest.json','tiny_face_detector_model-shard1','face_landmark_68_model-weights_manifest.json','face_landmark_68_model-shard1',
                'face_recognition_model-weights_manifest.json','face_recognition_model-shard1','face_recognition_model-shard2'] as $f)$face[]=$base.'models/'.$f;
        }
        return ['copy_days'=>OfflineMode::COPY_DAYS,'face_cache'=>'wfo-face-v'.$ver,'face'=>$face,'face_path'=>(string)wp_parse_url($this->pwa_plugin_root().'assets/vendor/face-api/',PHP_URL_PATH),
            'press_url'=>add_query_arg('action','ews_offline_press',admin_url('admin-post.php'))];
    }

    /** The phone script's settings and words ([] = off or nobody signed in). @return array<string,mixed> */
    private function offline_mode_app_config(){
        if(!$this->offline_mode_enabled()||!is_user_logged_in()||!$this->current_employee())return [];
        $view=sanitize_key(wp_unslash($_GET['ews_view']??'dashboard')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which page is shown
        $uid=get_current_user_id();
        // The server's time for this page, in the page (performance review: no request of its own on every page). The page's own id
        // comes from here too; a saved copy opened offline makes a new one and never uses this anchor.
        $doc=wp_generate_uuid4();$anchor=null;
        $dev=$this->offline_store()->exists()?$this->offline_store()->activeDevice($uid):null;
        if($dev){
            $anchor=$this->offline_anchor_for($uid,(int)$dev->id,$doc)['anchor'];
            // A contact only from the installed app (its cookie): a computer opening the app is not the phone.
            if(!empty($_COOKIE['wfo_app']))$this->offline_store()->touchDevice((int)$dev->id,current_time('mysql'),$doc,0,(int)$anchor['server_ms'],$this->offline_keep_ms());
        }
        return ['user'=>$uid,'doc'=>$doc,'anchor'=>$anchor,'url'=>admin_url('admin-post.php'),'nonce'=>wp_create_nonce('ews_offline'),'ping'=>add_query_arg('ews_pwa','ping',home_url('/')),
            'rendered'=>(int)floor(microtime(true)*1000),'face_files'=>(array)($this->offline_mode_sw_config()['face']??[]),'view'=>$view,'pages'=>OfflineMode::PAGES,'locale'=>str_replace('_','-',determine_locale()),
            'script'=>$this->pwa_plugin_root().'assets/js/offline-mode.js?ver='.(defined('EWS_ASSET_VERSION')?EWS_ASSET_VERSION:'0'),
            't'=>[
                'saved'=>/* translators: 1: Sign In / Sign Out, 2: time */__('%1$s saved on this phone at %2$s. It will be sent when you are back online. It is not recorded yet.','workforce-one'),
                'saved_ios'=>__('Open the app when you are back online.','workforce-one'),
                'checking'=>__('Checking the connection…','workforce-one'),'kept_first'=>__('Sending the presses saved on this phone first…','workforce-one'),   // 3.31.193
                'waiting'=>/* translators: %d: number of presses */__('%d waiting to send','workforce-one'),
                'sign_in'=>__('Sign In','workforce-one'),'sign_out'=>__('Sign Out','workforce-one'),
                'no_device'=>__('Needs internet on this phone: open the app once online to set it up for offline Sign In.','workforce-one'),
                'full'=>__('This phone already holds 20 presses waiting to send. Connect to the internet first.','workforce-one'),
                'bar'=>/* translators: %s: date and time */__('Offline · last updated %s','workforce-one'),
                'back'=>__('Back online','workforce-one'),'needs'=>__('Needs internet','workforce-one'),
                'logout_title'=>__('Not sent yet','workforce-one'),
                'logout_body'=>/* translators: %d: number of presses */__('%d press is not sent yet. If you log out now it is lost.','workforce-one'),
                'stay'=>__('Stay','workforce-one'),'logout_anyway'=>__('Log out anyway','workforce-one'),
                'card_title'=>__('This phone','workforce-one'),
                'card_on'=>__('Ready for Sign In / Out without internet.','workforce-one'),
                'card_off'=>__('Not set up yet: it is set up the next time the app opens online.','workforce-one'),
                'card_unsupported'=>__('Sign In / Out without internet works in the app added to the Home Screen.','workforce-one'),
                'card_queue'=>/* translators: %d: number of presses */__('Waiting to send: %d','workforce-one'),
                'card_storage'=>__('Kept on this phone even when storage is low','workforce-one'),
                'card_nopages'=>__('Don\'t keep my pages on this phone','workforce-one'),
                'card_nopages_help'=>__('Your pages will not open offline. Sign In / Out offline still works.','workforce-one'),
                'yes'=>__('Yes','workforce-one'),'no'=>__('No','workforce-one'),
                'off'=>__('Offline mode is off: this press was not recorded. Sign In again with the internet on.','workforce-one'),
            ]];
    }

    /**
     * Attendance Corrections or the Offline Screen saved on their own (3.31.184): offline mode, which needs both, is turned off with
     * them and stays off (owner, 3.31.183), with its switch-off (waiting Sign Outs kept as attempts). Nothing while it is off.
     */
    public function offline_mode_requirements_changed($by){
        $s=$this->offline_mode_settings();
        if(empty($s['enabled'])||($this->offline_enabled()&&$this->corrections_enabled()))return;
        $v=$s;$v['enabled']=0;
        update_option('ews_offline_mode',$v,false);
        $this->ews_offline_mode=null;
        $this->audit('offline_mode_update','settings',0,OfflineMode::summary($v).' (turned off because '.$by.' was turned off)');
        $this->offline_mode_switched_off();
    }
}
