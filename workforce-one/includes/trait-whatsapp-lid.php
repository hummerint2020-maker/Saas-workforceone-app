<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\WhatsApp\Codes;
use WorkforceOne\WhatsApp\LidSettings;
use WorkforceOne\WhatsApp\PhoneNumber;
use WorkforceOne\WhatsApp\ReplyParser;

/**
 * Hidden numbers (3.31.181, docs/tasks/whatsapp-lid.md, owner 2026-12-09): a WhatsApp that sends a hidden id ("…@lid") instead of its
 * number links by START and the code alone. Off by default, with its own switch under WhatsApp. Messages still go to the number the
 * person typed; their replies, STOP and leave approvals are read from the hidden id. While the switch is off nothing changes: a hidden
 * id is ignored ("hidden"), as in 3.31.178. No SQL here.
 */
trait EWS_WhatsApp_Lid_Trait {

    /** @var array{on:int,made:int,on_at:int}|null */
    private $ews_wa_lid=null;
    /** @var bool|null */
    private $ews_wa_lid_on=null;

    /** @return array{on:int,made:int,on_at:int} */
    private function whatsapp_lid_settings(){
        if($this->ews_wa_lid===null)$this->ews_wa_lid=LidSettings::get(get_option('ews_whatsapp_lid'));
        return $this->ews_wa_lid;
    }

    /** The contacts table has the hidden-id columns (it was turned on once): only then are they written or cleared. */
    private function whatsapp_lid_made(){
        return !empty($this->whatsapp_lid_settings()['made']);   // the columns are never dropped once made (uninstall drops the table and the option)
    }

    /** Hidden ids are read: WhatsApp on, the switch on, the columns there. Reads nothing while WhatsApp is off. */
    private function whatsapp_lid_on(){
        if($this->ews_wa_lid_on===null)$this->ews_wa_lid_on=$this->whatsapp_on()&&!empty($this->whatsapp_lid_settings()['on'])&&$this->whatsapp_store()->lidReady();
        return $this->ews_wa_lid_on;
    }

    /** The keyed hash of a hidden id ("lid:digits"); its own prefix, so it never equals a number's hash. */
    private function whatsapp_lid_hash($lid){ return hash_hmac('sha256','lid|'.$lid,$this->whatsapp_secret('hash')); }

    /** The fields that forget a hidden-id link, when the columns exist (writing an unknown column would fail the whole save). */
    private function whatsapp_lid_clear(){
        return $this->whatsapp_lid_made()?['lid_hash'=>null,'linked_via'=>null]:[];
    }

    /**
     * A message from a hidden id that is not linked to anyone: only "START code" can link it, by the code alone (owner O3: no other
     * check). Unknown senders get no reply (owner N10). Runs under the poll's lock, so links are made one at a time.
     * @param array<string,mixed> $m @return bool true: handled now
     */
    private function whatsapp_lid_link(array $m,$key,$hash,$at,$now){
        $store=$this->whatsapp_store();
        [$kind,$code]=ReplyParser::parse((string)$m['text']);
        if($kind!==ReplyParser::START){$store->updateInbound($key,['kind'=>'hidden']);return true;}
        $hour=$this->whatsapp_utc($now-3600);
        if($store->inboundCount($hash,'lid_bad',$hour)>=Codes::BAD_PER_HOUR){$store->updateInbound($key,['kind'=>'locked']);return true;}
        // All hidden ids together (owner O6): guessing codes from many ids pauses linking by code; linking from a number goes on.
        if($store->inboundKindCount('lid_bad',$hour)>=Codes::LID_BAD_SITE_PER_HOUR){$store->updateInbound($key,['kind'=>'lid_locked']);return true;}
        $found=$code!==''?$store->contactsByCode(Codes::hash($code,$this->whatsapp_secret('hash')),$this->whatsapp_utc(($at?:$now)-60)):[];
        if(count($found)!==1){$store->updateInbound($key,['kind'=>'lid_bad']);return true;}   // none, or two (never a guess)
        $c=$found[0];$uid=(int)$c->user_id;
        // One person per WhatsApp (owner O10, as Q8 for numbers): no reply; the person's card says it is taken.
        $other=$store->contactByLid($hash);
        if($other&&(int)$other->user_id!==$uid&&$other->state==='confirmed'){
            $store->updateInbound($key,['kind'=>'lid_taken','user_id'=>$uid]);
            set_transient('ews_wa_notice_'.$uid,'taken',1800);
            return true;
        }
        $store->releaseLid($hash,$uid);
        $ok=$store->saveContact($uid,['state'=>'confirmed','code_hash'=>null,'code_expires'=>null,'confirmed_at'=>$this->whatsapp_utc($now),'last_in_at'=>$this->whatsapp_utc($now),
            'undeliverable'=>0,'lid_hash'=>$hash,'linked_via'=>'lid']);
        if(!$ok){$store->updateInbound($key,['kind'=>'lid_taken','user_id'=>$uid]);return true;}   // the unique key: linked by someone else meanwhile
        $store->updateInbound($key,['kind'=>'start','user_id'=>$uid]);
        $number=$this->whatsapp_number_open($c);
        $this->whatsapp_audit_as($uid,'whatsapp_confirmed','Linked WhatsApp '.($number!==''?PhoneNumber::mask($number):'').' by the code alone (WhatsApp hides the sender\'s number)');
        $this->whatsapp_reply($uid,'lid_confirm',\WorkforceOne\WhatsApp\PollWindow::late($at,$now));
        return true;
    }

    // ------------------------------------------------------------------ Feature Configuration

    /** The block's data (only while WhatsApp is on). */
    private function whatsapp_lid_view(){
        $s=$this->whatsapp_lid_settings();$store=$this->whatsapp_store();
        return ['s'=>$s,'hidden'=>$store->inboundKindCount('hidden',$this->whatsapp_utc(time()-30*DAY_IN_SECONDS)),'linked'=>$s['on']?$store->lidLinkedCount():0];
    }

    /**
     * Feature Configuration → hidden numbers: the value, or an error code. Only site administrators change it, and only while WhatsApp
     * stays on. @return array{on:int,made:int,on_at:int}|string|null null: not posted
     */
    private function whatsapp_lid_validate(array $post,$wa_on){
        if(empty($post['wa_lid_present'])||!current_user_can('manage_options'))return null;
        $was=$this->whatsapp_lid_settings();
        if(!$wa_on)$post['wa_lid']=0;   // WhatsApp turned off: this goes off with it
        // The columns' check only when it is being turned on (no query on a save while it stays off).
        $made=!empty($was['made'])||(!empty($post['wa_lid'])&&($this->whatsapp_store()->lidReady()||$this->whatsapp_store()->ensureLid()));
        if(!empty($post['wa_lid'])&&!$made)return 'wa_table';
        return LidSettings::fromPost($post,$was,time(),$made);
    }

    private function whatsapp_lid_save(array $v){
        $was=$this->whatsapp_lid_settings();
        if($v==$was)return;
        update_option('ews_whatsapp_lid',$v,false);
        $this->ews_wa_lid=null;$this->ews_wa_lid_on=null;
        $note='';
        if(!$v['on']&&$was['on']){
            // Owner O1: they keep their notifications, but their replies are no longer read, so their prompts close and approving from
            // WhatsApp goes off for them (otherwise prompts they cannot answer would keep coming). Switching on again restores the routing.
            $store=$this->whatsapp_store();$uids=$store->lidLinkedUsers();
            if($uids&&$store->tokensReady())foreach($uids as $uid){$store->voidTokens($uid,'lid_off');$store->saveContact($uid,['approve'=>0,'approve_at'=>null]);}
            $note='; '.count($uids).' linked by code keep notifications, their replies are no longer read';
        }
        $this->audit('whatsapp_lid_update','settings',0,'WhatsApp hidden-number linking: '.($v['on']?'on':'off').$note);
    }
}
