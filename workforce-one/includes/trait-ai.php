<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Ai\Gemini;
use WorkforceOne\Ai\Groq;
use WorkforceOne\Settings\AiSettings;
use WorkforceOne\Support\SecretBox;

/**
 * Google Gemini for every AI feature (docs/tasks/ai-reports.md §3, 3.31.172): the one key (sealed, Feature Configuration's
 * "Google Gemini" card), the model in use, one request, and the model ladder on a refusal. The schedule planner's assistant
 * (3.31.170) and AI on reports use it; the key option and its sealing context are the planner's, so a saved key keeps working.
 * The key goes in the x-goog-api-key header only; it is never logged or shown.
 */
trait EWS_Ai_Trait {

    /** The AI permissions, left off the Roles page while both AI features are off (3.31.172). @return list<string> */
    private function ai_hidden_caps(){
        return ((bool)$this->option('ews_feature_ai_reports')||(bool)$this->option('ews_feature_ai_summary'))?[]:['ews_ai_reports_ask','ews_ai_summary_view'];
    }

    /** A 32-byte key from the wp-config salts (never stored), as the daily workers' national ids. */
    private function ai_key_secret(){
        $salt=defined('AUTH_SALT') && AUTH_SALT ? AUTH_SALT : wp_salt('auth');
        return hash('sha256',$salt.'|workforce-one|planner-gemini-v1',true);
    }

    /** The Gemini key, '' when none is saved or it cannot be read. */
    private function ai_key(){
        $sealed=(string)get_option('ews_planner_gemini_key','');
        return $sealed===''?'':(string)(SecretBox::open($sealed,$this->ai_key_secret())??'');
    }

    /** 'none' | 'set' | 'nosodium' | 'unreadable' (the salts changed). */
    private function ai_key_state(){
        $sealed=(string)get_option('ews_planner_gemini_key','');
        if($sealed==='')return 'none';
        if(!SecretBox::available())return 'nosodium';
        return SecretBox::open($sealed,$this->ai_key_secret())===null?'unreadable':'set';
    }

    /** The model in use: the one found for this key, else a filter's, else the default. */
    private function ai_gemini_model(){
        $found=(string)get_option('ews_planner_gemini_model','');
        if($found!==''&&Gemini::validModel($found))return $found;
        $model=(string)apply_filters('ews_planner_gemini_model',Gemini::DEFAULT_MODEL);
        return Gemini::validModel($model)?$model:Gemini::DEFAULT_MODEL;
    }

    /**
     * One request to Gemini with a ready body.
     * @param array<string,mixed> $body
     * @return array{0:int,1:string,2:string,3:string} HTTP status (0: not reached), body, Retry-After, why it was not reached (never the key)
     */
    private function ai_gemini_post($model,array $body,$timeout=45){
        $res=wp_remote_post(Gemini::url((string)$model),['timeout'=>(int)$timeout,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>262144,
            'headers'=>['Content-Type'=>'application/json','x-goog-api-key'=>$this->ai_key()],'body'=>wp_json_encode($body)]);
        if(is_wp_error($res))return [0,'','',mb_substr(sanitize_text_field($res->get_error_message()),0,160)];
        return [(int)wp_remote_retrieve_response_code($res),(string)wp_remote_retrieve_body($res),implode(',',(array)wp_remote_retrieve_header($res,'retry-after')),''];
    }

    /** Asks Google which models this key may use and the best one ('' when none); kept for next time unless $keep is false. @param string[] $exclude */
    private function ai_gemini_discover(array $exclude=[],$keep=true){
        $res=wp_remote_get(Gemini::modelsUrl(),['timeout'=>15,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>1048576,'headers'=>['x-goog-api-key'=>$this->ai_key()]]);
        $model=is_wp_error($res)?'':Gemini::pickModel((int)wp_remote_retrieve_response_code($res),(string)wp_remote_retrieve_body($res),$exclude);
        if($keep&&$model!==''&&$model!==get_option('ews_planner_gemini_model','')){
            update_option('ews_planner_gemini_model',$model,false);
            $this->audit('planner_gemini_model','settings',0,$model);
        }
        return $model;
    }

    /** @var string the model that answered when the usual one was busy or hung: the rest of this request asks it first (3.31.215) */
    private $ai_model_awake='';

    /**
     * One question to Gemini with the planner's order of tries (docs/tasks/schedule-planner.md, 3.31.170): a model this key may not
     * use → ask which it may, keep the best, once more; the limit (429) → another model, kept; busy or no answer → once more after
     * 2 s, then another model (not kept). One that kept us waiting to the end is not asked again: another model at once (3.31.215).
     * No new try starts after $deadline (a unix time), and none waits past it.
     * $make($model) returns the request body for that model.
     * @return array{status:int,body:string,retry:string,err:string,model:string,tries:list<string>,fail:?array<string,mixed>}
     */
    private function ai_gemini_ask(callable $make,$timeout,$deadline){
        $model=$this->ai_model_awake!==''?$this->ai_model_awake:$this->ai_gemini_model();
        $tries=[];
        $hung=false;
        $ask=function($m)use($make,$timeout,$deadline,&$tries,&$hung){
            $t=microtime(true);$wait=max(5,min((int)$timeout,(int)$deadline-time()));
            [$st,$b,$r,$err]=$this->ai_gemini_post($m,$make($m),$wait);
            $hung=$st===0&&microtime(true)-$t>=$wait-1;
            $tries[]=$m.' '.($st?:'timeout');
            return [$st,$b,$r,$err,Gemini::failure($st,$b,$r)];
        };
        $left=function()use($deadline,$timeout){return time()+min(15,(int)$timeout)<(int)$deadline;};
        [$st,$b,$r,$err,$fail]=$ask($model);
        if($fail&&$fail['error']==='model'&&$left()){
            $other=$this->ai_gemini_discover();
            if($other!==''&&$other!==$model){$model=$other;[$st,$b,$r,$err,$fail]=$ask($model);}
        }
        if($fail&&$fail['error']==='quota'&&$left()){
            $other=$this->ai_gemini_discover([$model]);
            if($other!==''){$model=$other;[$st,$b,$r,$err,$fail]=$ask($model);}
        }
        if($fail&&in_array($fail['error'],['busy','reach'],true)&&$left()){
            if(!$hung){
                sleep(2);
                [$st,$b,$r,$err,$fail]=$ask($model);
            }
            if($fail&&in_array($fail['error'],['busy','reach'],true)&&$left()){
                $other=$this->ai_gemini_discover([$model],false);
                if($other!==''){
                    $model=$other;[$st,$b,$r,$err,$fail]=$ask($model);
                    if(!$fail)$this->ai_model_awake=$model;
                }elseif($hung)[$st,$b,$r,$err,$fail]=$ask($model);   // nothing else to ask: the same one once more, as before
            }
        }
        return ['status'=>$st,'body'=>$b,'retry'=>$r,'err'=>$err,'model'=>$model,'tries'=>$tries,'fail'=>$fail];
    }

    /* ------------------------------------------------------------------ Feature Configuration: AI on reports */

    private function ai_reports_on(){ return (bool)$this->option('ews_feature_ai_reports'); }

    private function ai_report_provider(){
        return get_option('ews_ai_report_provider','gemini')==='groq'?'groq':'gemini';
    }

    private function ai_groq_secret(){
        return hash_hmac('sha256','report-groq-v1',$this->ai_key_secret(),true);
    }

    private function ai_report_key($provider){
        if($provider==='gemini')return $this->ai_key();
        $sealed=(string)get_option('ews_ai_groq_key','');
        return $sealed===''?'':(string)SecretBox::open($sealed,$this->ai_groq_secret());
    }

    private function ai_ask_report($provider,$instruction,array $data,array $schema,$deadline,$tokens=1024){
        if($provider==='gemini'){
            $r=$this->ai_gemini_ask(function($model)use($instruction,$data,$schema,$tokens){return Gemini::body($instruction,$data,$schema,$model,$tokens);},AiSettings::ASK_WAIT,$deadline);
            $r['json']=Gemini::json($r['body']);
            return $r;
        }
        $key=$this->ai_report_key('groq');
        $r=['status'=>0,'model'=>Groq::MODEL,'tries'=>[],'json'=>null,'body'=>'','err'=>'','fail'=>['error'=>'key']];
        if($key==='')return $r;
        $response=wp_remote_post(Groq::URL,['timeout'=>min(AiSettings::ASK_WAIT,max(1,$deadline-time())),'redirection'=>0,'sslverify'=>true,'limit_response_size'=>262144,
            'headers'=>['Content-Type'=>'application/json','Authorization'=>'Bearer '.$key],'body'=>wp_json_encode(Groq::body($instruction,$data,$schema))]);
        if(is_wp_error($response)){$r['fail']=['error'=>'reach'];$r['err']=$response->get_error_message();return $r;}
        $r['status']=(int)wp_remote_retrieve_response_code($response);
        $body=(string)wp_remote_retrieve_body($response);
        $r['fail']=Gemini::failure($r['status'],'',(string)wp_remote_retrieve_header($response,'retry-after'));
        if(!$r['fail']){
            $r['json']=Groq::json($body);
            if($r['json']===null)$r['fail']=['error'=>'unreadable'];
        }else{
            $r['body']=mb_substr($body,0,4000);   // only a refusal's body is kept, for its message in the Audit Log (Gemini::errorText reads Groq's {error:{message}} too)
        }
        return $r;
    }

    private function ai_summary_on(){ return (bool)$this->option('ews_feature_ai_summary'); }

    private function ai_settings(){ return AiSettings::config(get_option('ews_ai_reports',[])); }

    /** @return array<string,mixed> */
    private function ai_features_view(){
        return ['reports'=>$this->ai_reports_on(),'summary'=>$this->ai_summary_on(),'settings'=>$this->ai_settings(),'key'=>$this->ai_key_state(),
            'provider'=>$this->ai_report_provider(),'groq_saved'=>(string)get_option('ews_ai_groq_key','')!=='','groq_ready'=>$this->ai_report_key('groq')!=='',
            'can'=>current_user_can('manage_options'),'roles_url'=>admin_url('admin.php?page=ews31-roles')];
    }

    /**
     * The AI part of the Features form, validated before anything is saved. Only WordPress administrators change it (as the key).
     * @param array<string,mixed> $post unslashed @return array<string,mixed>|null
     */
    private function ai_features_validate(array $post){
        if(!isset($post['ai_reports_present'])||!current_user_can('manage_options'))return null;
        $s=AiSettings::fromPost($post);
        if($s['error']!=='')$this->features_redirect(['features_error'=>$s['error']]);
        $values=['reports'=>!empty($post['ai_reports_enabled']),'summary'=>!empty($post['ai_summary_enabled']),'settings'=>$s['value']];
        if(!isset($post['ai_report_provider']))return $values;
        $provider=$post['ai_report_provider'];
        if(!in_array($provider,['gemini','groq'],true))$this->features_redirect(['features_error'=>'ai_provider']);
        $key=is_string($post['ai_groq_key']??'')?trim($post['ai_groq_key']??''):'';
        $remove=!empty($post['ai_groq_remove']);
        if($key!==''){
            if(!preg_match('/^gsk_[a-zA-Z0-9_-]{12,240}$/D',$key)||$remove)$this->features_redirect(['features_error'=>'ai_groq_key']);
            if(!SecretBox::available())$this->features_redirect(['features_error'=>'ai_groq_storage']);
            $values['groq_sealed']=SecretBox::seal($key,$this->ai_groq_secret());
        }
        if($provider==='groq'&&$values['reports']&&($remove||($key===''&&$this->ai_report_key('groq')==='')))$this->features_redirect(['features_error'=>'ai_groq_required']);
        return $values+['provider'=>$provider,'groq_remove'=>$remove];
    }

    /** Saves what ai_features_validate() returned, each value only when it changed: a save that leaves both off writes nothing. */
    private function ai_features_save($v){
        if(!$v)return;
        // Who processes the report data, and its key, are in the Audit Log (never the key itself; review 3.31.176, 6).
        if(isset($v['groq_sealed'])){update_option('ews_ai_groq_key',$v['groq_sealed'],false);$this->audit('ai_groq_key_saved','settings',0,'');}
        elseif(!empty($v['groq_remove'])&&(string)get_option('ews_ai_groq_key','')!==''){delete_option('ews_ai_groq_key');$this->audit('ai_groq_key_removed','settings',0,'');}
        if(isset($v['provider'])&&$this->ai_report_provider()!==$v['provider']){
            $this->audit('ai_report_provider_update','settings',0,$this->ai_report_provider().' → '.$v['provider']);
            update_option('ews_ai_report_provider',$v['provider'],false);
        }
        $was=$this->ai_reports_on()||$this->ai_summary_on();
        if($this->ai_reports_on()!==$v['reports']){
            update_option('ews_feature_ai_reports',$v['reports']?1:0,false);
            $this->audit('ai_reports_feature_update','settings',0,$v['reports']?'enabled':'disabled');
        }
        if($this->ai_summary_on()!==$v['summary']){
            update_option('ews_feature_ai_summary',$v['summary']?1:0,false);
            $this->audit('ai_summary_feature_update','settings',0,$v['summary']?'enabled':'disabled');
            // The hourly tick exists only while the summary is on.
            if($v['summary']){if(wp_next_scheduled('ews_ai_summary_tick')===false)wp_schedule_event(time()+120,'hourly','ews_ai_summary_tick');}
            else wp_clear_scheduled_hook('ews_ai_summary_tick');
        }
        $stored=get_option('ews_ai_reports',[]);
        if(AiSettings::config($stored)!==AiSettings::config($v['settings'])){
            if($v['settings'])update_option('ews_ai_reports',$v['settings'],false);else delete_option('ews_ai_reports');
            $logged=AiSettings::config($v['settings']);
            if(!$logged['requests']&&!$logged['schedule'])unset($logged['requests'],$logged['schedule']);   // off: the row as before 3.31.175
            $this->audit('ai_reports_settings_update','settings',0,wp_json_encode($logged));
        }
        // First turned on: the roles get the two permissions' defaults (admins and managers ask; admins see the summary).
        if(!$was&&($v['reports']||$v['summary']))$this->ensure_roles_permissions();
    }
}
