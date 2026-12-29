<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Schedule\GeminiContract;
use WorkforceOne\Schedule\ManagerMinimum;
use WorkforceOne\Schedule\OfficeMinimum;
use WorkforceOne\Schedule\PlanCheck;
use WorkforceOne\Schedule\PlanDraft;
use WorkforceOne\Schedule\PlannerPrefs;
use WorkforceOne\Schedule\WeekPlanner;
use WorkforceOne\Settings\PlannerSettings;
use WorkforceOne\Support\SecretBox;
use WorkforceOne\Ui\Icons;

/**
 * Schedule planner (3.31.170, docs/tasks/schedule-planner.md; Feature Configuration → Schedule planner, off by default).
 *
 * "Plan the week" on the Attendance page (administrators only) fills the week's empty days with Office or WFH by the office
 * minimum, each person's office days, their preferred days and a fair rotation (src/Schedule/WeekPlanner.php). The result is a
 * draft kept per administrator and week (a transient): its days show dashed on the grid, can be changed by hand, and nothing is
 * in the schedule until "Apply the draft", all or nothing (src/Schedule/PlanApplyService.php). An optional Gemini assistant
 * (its own switch and the company's key) changes the draft from a sentence; only the planned week is sent (owner, binding).
 *
 * Off: no button, no profile fields, no reads; every handler refuses.
 * Behaviour: tests/e2e_schedule_planner.py.
 */
trait EWS_Schedule_Planner_Trait {

    private function sp_enabled(){ return (bool)$this->option('ews_feature_schedule_planner'); }

    private function sp_settings(){ return PlannerSettings::config(get_option('ews_schedule_planner',[])); }

    /** Only WordPress administrators plan, apply, and change the planner's settings and key (owner, decisions 5 and 14). */
    private function sp_admin(){ return current_user_can('manage_options'); }

    private function sp_gemini_switch(){ return (bool)$this->option('ews_feature_planner_gemini'); }

    /** The Gemini box shows only with both switches on and a key that opens. */
    private function sp_gemini_on(){ return $this->sp_enabled() && $this->sp_gemini_switch() && $this->sp_key()!==''; }

    /** The key, its state and the model are shared by every AI feature (includes/trait-ai.php, 3.31.172). */
    private function sp_key_secret(){ return $this->ai_key_secret(); }

    private function sp_key(){ return $this->ai_key(); }

    /** 'none' | 'set' | 'nosodium' | 'unreadable' (the salts changed). */
    private function sp_key_state(){ return $this->ai_key_state(); }

    private function sp_people_store(){ return $this->services()->plannerPeople(); }

    /** Each person's own number of office days a week, of those who have one; nobody while the planner is off (3.31.220). @return array<int,int> employee id => days */
    private function sp_own_office_days(){
        $out=[];
        foreach($this->sp_enabled()?$this->sp_people_store()->all():[] as $id=>$r)if($r['office_days']!==null)$out[(int)$id]=(int)$r['office_days'];
        return $out;
    }

    /** The two types the planner fills with, and which saved statuses count as the office / home. @return array{office:string,home:string,office_statuses:list<string>,home_statuses:list<string>} */
    private function sp_types(){
        static $cache=null;
        if($cache!==null)return $cache;
        $active=$this->schedule_type_names(true);
        $om=$this->om_enabled()?array_values(array_intersect($this->om_settings()['statuses'],$active)):[];
        $first=function($ok,$list=null)use($active){foreach($list??$active as $s){if($ok((string)$s))return (string)$s;}return '';};
        // Among the statuses that count as the office (review 4): the one named Office, else one with the office icon, else the first.
        $office=$om?($first(function($s){return strcasecmp($s,'Office')===0;},$om)?:$first(function($s){return Icons::forStatus($s)[1]==='office';},$om)?:$om[0]):'';
        if($office==='')$office=$first(function($s){return Icons::forStatus($s)[1]==='office';});
        $home=$first(function($s){return strcasecmp($s,'WFH')===0;});
        if($home==='')$home=$first(function($s){return Icons::forStatus($s)[1]==='wfh';});
        $office_statuses=$om?:($office!==''?[$office]:[]);
        $home_statuses=array_values(array_filter(array_map('strval',$active),function($s)use($office_statuses){return !in_array($s,$office_statuses,true)&&Icons::forStatus($s)[1]==='wfh';}));
        if($home!==''&&!in_array($home,$home_statuses,true))$home_statuses[]=$home;
        return $cache=['office'=>$office,'home'=>$home,'office_statuses'=>$office_statuses,'home_statuses'=>$home_statuses];
    }

    /** The week of a date: its working dates, the days that can be filled and whether it can be planned. @return array<string,mixed> */
    private function sp_week($raw){
        [$dates]=$this->week_dates_configured($raw);
        $dates=array_values((array)$dates);
        if(!$dates)return ['dates'=>[],'open'=>[],'holidays'=>[],'status'=>'none'];
        $today=current_time('Y-m-d');
        $holidays=$this->company_leave_dates($dates[0],$dates[count($dates)-1]);
        $open=array_values(array_filter($dates,function($d)use($today,$holidays){return $d>$today&&!isset($holidays[$d]);}));
        $status=$this->week_lock_is_locked($dates[0])?'locked':($open?'open':'past');
        return ['dates'=>$dates,'open'=>$open,'holidays'=>$holidays,'status'=>$status,'current'=>$dates[0]<=$today&&$today<=$dates[count($dates)-1]];
    }

    /**
     * Everything the planner needs for a week, read once for everyone (docs/tasks/schedule-planner.md §2.5).
     * @param array<string,mixed> $wk sp_week() @return array<string,mixed> WeekPlanner input
     */
    private function sp_input(array $wk,$attempt=0,$history=false){
        $dates=$wk['dates'];
        $t=$this->sp_types();
        $cfg=$this->sp_settings();
        $op=$this->om_people();
        $own=$this->sp_people_store()->all();
        $people=[];
        foreach($op['people'] as $eid=>$w){
            $n=$own[$eid]['office_days']??null;
            $people[(int)$eid]=['name'=>(string)$w['name'],'dept'=>(int)$w['dept'],'manager'=>isset($op['managers'][$eid]),'target'=>$n===null?(int)$cfg['office_days']:(int)$n];
        }
        $blocked=[];
        // A pending leave request's days are left empty (owner, decision 12).
        foreach($this->leave_pending_newest_first(array_keys($people)) as $l){
            foreach($dates as $d)if($d>=(string)$l->start_date&&$d<=(string)$l->end_date)$blocked[(int)$l->employee_id][$d]=true;
        }
        // Someone added before their first day (3.31.222): the days before it stay empty.
        foreach(array_keys($people) as $eid)foreach($dates as $d)if($this->journey_not_started($eid,$d))$blocked[$eid][$d]=true;
        $prefs=[];
        if($cfg['prefs'])foreach($own as $eid=>$r){$p=PlannerPrefs::decode($r['prefs']);if($p)$prefs[(int)$eid]=$p;}
        $in=['week'=>$dates,'open'=>$wk['open'],'holidays'=>$wk['holidays'],'office'=>$t['office'],'home'=>$t['home'],
            'office_statuses'=>$t['office_statuses'],'home_statuses'=>$t['home_statuses'],'people'=>$people,'fixed'=>$this->om_schedule_map($dates),
            'blocked'=>$blocked,'prefs'=>$prefs,'history'=>[],'history_weeks'=>0,'constraints'=>$this->sp_constraints($wk['open'],$people,$op),
            'options'=>['prefs'=>(bool)$cfg['prefs'],'rotation'=>(bool)$cfg['rotation'],'max_extra'=>WeekPlanner::MAX_EXTRA],'seed'=>$dates[0].'|'.(int)$attempt];
        if($cfg['rotation']&&$history){   // the past weeks are read only to make a plan (review 9)
            $weeks=max(0,min(26,(int)apply_filters('ews_planner_rotation_weeks',8)));
            if($weeks){
                $from=gmdate('Y-m-d',strtotime($dates[0].' -'.(7*$weeks).' days'));$to=gmdate('Y-m-d',strtotime($dates[0].' -1 day'));
                $in['history_weeks']=$weeks;
                foreach($this->services()->scheduleDays()->rowsBetween($from,$to) as $r){
                    $eid=(int)$r->employee_id;
                    if(isset($people[$eid])&&in_array((string)$r->status,$t['office_statuses'],true)){$w=(int)gmdate('w',strtotime((string)$r->work_date));$in['history'][$eid][$w]=($in['history'][$eid][$w]??0)+1;}
                }
            }
        }
        return $in;
    }

    /** The office minimums as rules: the company's, its managers', each department with its own settings and its managers. @return list<array<string,mixed>> */
    private function sp_constraints(array $open,array $people,array $op){
        if(!$this->om_enabled())return [];
        $per=function($fn)use($open){$m=[];foreach($open as $d)$m[$d]=(int)$fn($d);return $m;};
        $out=[];
        $c0=$this->om_cfg(0);
        $all=array_keys($people);
        $managers=array_values(array_intersect(array_map('intval',array_keys($op['managers'])),$all));
        $out[]=['id'=>'company','kind'=>'company','dept'=>0,'members'=>$all,'min'=>$per(function($d)use($c0){return OfficeMinimum::minimumFor($c0,$d);})];
        if(!empty($c0['mgr']))$out[]=['id'=>'mgr','kind'=>'mgr','dept'=>0,'members'=>$managers,'min'=>$per(function($d)use($c0){return ManagerMinimum::minimumFor($c0,$d);})];
        foreach(array_keys($this->om_own_depts()) as $dept){
            $cfg=$this->om_cfg($dept);
            $members=array_values(array_intersect(array_map('intval',array_keys($this->om_people_for($dept)['people'])),$all));
            $out[]=['id'=>'dept:'.$dept,'kind'=>'dept','dept'=>(int)$dept,'members'=>$members,'min'=>$per(function($d)use($cfg){return OfficeMinimum::minimumFor($cfg,$d);})];
            if(!empty($cfg['mgr']))$out[]=['id'=>'dept_mgr:'.$dept,'kind'=>'dept_mgr','dept'=>(int)$dept,'members'=>array_values(array_intersect($members,$managers)),
                'min'=>$per(function($d)use($cfg){return ManagerMinimum::minimumFor($cfg,$d);})];
        }
        return $out;
    }

    /* ------------------------------------------------------------------ the draft (per administrator and week) */

    private function sp_draft_key($uid,$week){ return 'ews_sp_draft_'.(int)$uid.'_'.str_replace('-','',(string)$week); }

    /** @return array<string,mixed>|null */
    private function sp_draft_get($uid,$week){
        $d=get_transient($this->sp_draft_key($uid,$week));
        return is_array($d)&&($d['v']??0)===1?$d:null;
    }

    /** Kept until the end of the week's last day, 7 days at most. */
    private function sp_draft_put($uid,array $draft,$index=false){
        $last=(string)end($draft['dates']);
        $ttl=max(HOUR_IN_SECONDS,min(7*DAY_IN_SECONDS,strtotime($last.' 23:59:59')-(int)current_time('timestamp')));
        set_transient($this->sp_draft_key($uid,$draft['week']),$draft,$ttl);
        if(!$index)return;
        $index=(array)get_option('ews_planner_drafts',[]);
        $index[(string)$draft['week']][(int)$uid]=current_time('mysql');
        update_option('ews_planner_drafts',$this->sp_index_clean($index),false);
    }

    private function sp_draft_delete($uid,$week){
        delete_transient($this->sp_draft_key($uid,$week));
        $index=(array)get_option('ews_planner_drafts',[]);
        unset($index[(string)$week][(int)$uid]);
        if(empty($index[(string)$week]))unset($index[(string)$week]);
        if($index)update_option('ews_planner_drafts',$this->sp_index_clean($index),false);else delete_option('ews_planner_drafts');
    }

    /** Weeks that ended are dropped from the index. */
    private function sp_index_clean(array $index){
        $cut=gmdate('Y-m-d',strtotime(current_time('Y-m-d').' -7 days'));
        foreach(array_keys($index) as $w)if((string)$w<$cut)unset($index[$w]);
        return $index;
    }

    /* ------------------------------------------------------------------ the Attendance page */

    /**
     * The planner's part of the Attendance page: null when off or not an administrator (nothing is read).
     * @param string[] $dates @param int[] $page_ids the employees on this page
     * @return array<string,mixed>|null
     */
    private function sp_attendance_view(array $dates,array $page_ids){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show; the only write clears this user's own planner draft when its days no longer match
        if(!$this->sp_enabled()||!$this->sp_admin()||!$dates)return null;
        $wk=$this->sp_week($dates[0]);
        $uid=get_current_user_id();
        $t=$this->sp_types();
        $view=['mode'=>'bar','week'=>$dates[0],'wk'=>$wk,'types_ok'=>$t['office']!==''&&$t['home']!=='','post_url'=>admin_url('admin-post.php'),
            'message'=>$this->sp_message(sanitize_key($_GET['sp_msg']??''),absint($_GET['sp_n']??0),absint($_GET['sp_d']??0),absint($_GET['sp_s']??0)),'proposed'=>[],'om_override'=>[]];
        if($wk['current']){
            [$next]=$this->week_dates_configured(gmdate('Y-m-d',strtotime($dates[count($dates)-1].' +1 day')));
            $view['next']=$next&&$this->sp_week($next[0])['status']==='open'?['week'=>$next[0],'label'=>date_i18n('j M',strtotime($next[0])).' – '.date_i18n('j M',strtotime($next[count($next)-1]))]:null;
        }
        $draft=$this->sp_draft_get($uid,$dates[0]);
        if($draft&&array_values($draft['dates'])!==array_values($dates)){$this->sp_draft_delete($uid,$dates[0]);$draft=null;$view['message']=$this->sp_message('days_changed');}
        $this->sp_assets();
        if(!$draft){
            $view['mode']=$wk['status']==='open'?'bar':$wk['status'];
            return $view;
        }
        $in=$this->sp_input($wk,(int)$draft['attempt']);
        $cells=PlanDraft::statuses($draft);
        // A day saved by someone since the draft: the saved day shows, and the panel says how many.
        $taken=0;$live=[];
        foreach($cells as $eid=>$days)foreach($days as $d=>$st){if(isset($in['fixed'][$eid][$d])){$taken++;continue;}$live[$eid][$d]=$st;}
        $check=PlanCheck::run($in,$live,(array)$draft['overs']);
        $page=array_flip(array_map('intval',$page_ids));
        foreach($live as $eid=>$days)if(isset($page[$eid]))foreach($days as $d=>$st)$view['proposed'][$eid][$d]=['status'=>$st,'src'=>$draft['cells'][$eid][$d]['src']];
        $others=[];
        foreach((array)(get_option('ews_planner_drafts',[])[$dates[0]]??[]) as $other=>$at)if((int)$other!==$uid){$u=get_userdata((int)$other);if($u)$others[]=['name'=>$u->display_name,'at'=>(string)$at];}
        return array_merge($view,['mode'=>'draft','draft'=>$draft,'check'=>$check,'taken'=>$taken,'om_override'=>$live,'others'=>$others,
            'names'=>array_map(function($p){return $p['name'];},$in['people']),'depts'=>$this->people_department_names(),
            'gemini'=>$this->sp_gemini_on()&&$wk['status']==='open'&&$this->license_mode()==='full',   // paused in limited mode, like every AI feature (3.32.5)
            'last_batch'=>$draft['batches']?end($draft['batches']):null,
            'warn_text'=>function($w)use($in){return $this->sp_warning_text($w,array_map(function($p){return $p['name'];},$in['people']),$this->people_department_names());}]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    private function sp_assets(){
        $root=plugin_dir_url(dirname(__DIR__).'/employee-schedule-manager.php');
        $ver=defined('EWS_ASSET_VERSION')?EWS_ASSET_VERSION:'1';
        wp_enqueue_style('workforce-one-planner',$root.'assets/css/app-planner.css',['workforce-one'],$ver);
        wp_style_add_data('workforce-one-planner','rtl','replace');
        wp_enqueue_script('workforce-one-planner',$root.'assets/js/schedule-planner.js',['workforce-one-attendance-grid'],$ver,true);
    }

    /** The panel's HTML (the page, and the answer to a change made by hand). */
    private function sp_panel_html(array $view){ return $this->render_template('app/planner',['sp'=>$view]); }

    /** One warning in words (the mockup's sentences). @param array<string,mixed> $w @param array<int,string> $names @param array<int,string> $depts */
    private function sp_warning_text(array $w,array $names,array $depts){
        $day=function($d){return date_i18n('D j',strtotime($d));};
        switch($w['kind']){
            case 'day': case 'dept_day': case 'mgr_day': case 'dept_mgr_day':
                $mgr=in_array($w['kind'],['mgr_day','dept_mgr_day'],true);
                $label=$day($w['date']).(in_array($w['kind'],['dept_day','dept_mgr_day'],true)?' · '.($depts[(int)$w['dept']]??''):'');
                $text=$mgr
                    /* translators: 1: managers in the office, 2: the managers' minimum */
                    ?sprintf(_n('%1$d manager in the office, the minimum is %2$d','%1$d managers in the office, the minimum is %2$d',(int)$w['office'],'workforce-one'),(int)$w['office'],(int)$w['min'])
                    /* translators: 1: people in the office, 2: the minimum */
                    :sprintf(__('%1$d in the office, the minimum is %2$d','workforce-one'),(int)$w['office'],(int)$w['min']);
                $why=[];
                /* translators: %d: people on leave or away */
                if(!empty($w['leave']))$why[]=sprintf(_n('%d on leave or away','%d on leave or away',(int)$w['leave'],'workforce-one'),(int)$w['leave']);
                /* translators: %d: people who already have their office days */
                if(!empty($w['capped']))$why[]=sprintf(_n('%d has reached their office days this week','%d have reached their office days this week',(int)$w['capped'],'workforce-one'),(int)$w['capped']);
                /* translators: %d: people set to work from home by hand */
                if(!empty($w['home_set']))$why[]=sprintf(_n('%d is set to work from home','%d are set to work from home',(int)$w['home_set'],'workforce-one'),(int)$w['home_set']);
                return ['label'=>$label,'text'=>$text.($why?': '.implode(', ',$why):'').'.'];
            case 'person_over': case 'person_under':
                /* translators: 1: office days the person has, 2: their number */
                $text=sprintf(_n('Office %1$d day instead of %2$d','Office %1$d days instead of %2$d',(int)$w['days'],'workforce-one'),(int)$w['days'],(int)$w['target']);
                /* translators: %s: a weekday */
                if(!empty($w['for']))$text.=': '.sprintf(__('to reach %s\'s minimum','workforce-one'),date_i18n('l',strtotime($w['for']['date'])));
                /* translators: %d: free days left in the week */
                elseif($w['kind']==='person_under'&&isset($w['free'])&&$w['free']<$w['target'])$text.=': '.sprintf(_n('only %d free day this week','only %d free days this week',(int)$w['free'],'workforce-one'),(int)$w['free']);
                return ['label'=>(string)($names[(int)$w['eid']]??''),'text'=>$text.'.'];
        }
        return ['label'=>'','text'=>''];
    }

    /** A result shown above the panel. @return array{type:string,text:string}|null */
    private function sp_message($code,$n=0,$d=0,$s=0){
        $m=$this->sp_message_text($code,$n,$d);
        /* translators: %d: days changed by hand while Gemini was answering */
        if($m&&$s)$m['text'].=' '.sprintf(_n('%d day you changed meanwhile was left as you set it.','%d days you changed meanwhile were left as you set them.',$s,'workforce-one'),$s);
        return $m;
    }

    private function sp_message_text($code,$n=0,$d=0){
        switch($code){
            case '': return null;
            /* translators: %d: days in the draft */
            case 'planned': return ['type'=>'success','text'=>sprintf(_n('The draft is ready: %d day proposed. Nothing is saved until you apply it.','The draft is ready: %d days proposed. Nothing is saved until you apply it.',$n,'workforce-one'),$n)];
            case 'planned_same': return ['type'=>'info','text'=>__('This is the only arrangement that fits this week\'s rules (office minimums, office days, leave and preferred days): Plan again gave the same draft.','workforce-one')];
            case 'nothing': return ['type'=>'info','text'=>__('Nothing to plan: every day of this week is already set.','workforce-one')];
            case 'discarded': return ['type'=>'info','text'=>__('The draft was discarded. Nothing was saved.','workforce-one')];
            /* translators: %d: days applied */
            case 'applied': return ['type'=>'success','text'=>sprintf(_n('The draft was applied: %d day saved. Each employee got one message with their week.','The draft was applied: %d days saved. Each employee got one message with their week.',$n,'workforce-one'),$n)];
            /* translators: %d: days changed by someone else */
            case 'changed': return ['type'=>'error','text'=>sprintf(_n('Nothing was applied: %d day was set by someone else since your draft, or is now leave or a holiday. Refresh the draft, check it, then apply.','Nothing was applied: %d days were set by someone else since your draft, or are now leave or a holiday. Refresh the draft, check it, then apply.',$n,'workforce-one'),$n)];
            /* translators: %d: days taken out of the draft */
            case 'refreshed': return ['type'=>'info','text'=>sprintf(_n('The draft was refreshed: %d day that is no longer free left it.','The draft was refreshed: %d days that are no longer free left it.',$n,'workforce-one'),$n)];
            case 'locked': return ['type'=>'error','text'=>__('This week is final: it cannot be planned or applied.','workforce-one')];
            case 'past': return ['type'=>'error','text'=>__('This week has no day left to plan.','workforce-one')];
            case 'paused': return ['type'=>'error','text'=>$this->license_plan_text()];
            case 'expired': return ['type'=>'error','text'=>__('The draft is no longer available. Plan the week again.','workforce-one')];
            case 'stale': return ['type'=>'error','text'=>__('The draft changed in another window. Reload the page.','workforce-one')];
            case 'busy': return ['type'=>'error','text'=>__('Another request on this draft is still running. Try again in a moment.','workforce-one')];
            case 'types': return ['type'=>'error','text'=>__('The planner needs an active Office and WFH schedule type.','workforce-one')];
            case 'days_changed': return ['type'=>'error','text'=>__('The working days changed since the draft was made. Plan the week again.','workforce-one')];
            case 'error': return ['type'=>'error','text'=>__('Nothing was applied: the database refused a day. See the Audit Log.','workforce-one')];
            /* translators: %d: days Gemini changed */
            case 'ai_ok': return ['type'=>'success','text'=>sprintf(_n('Gemini changed %d day in the draft.','Gemini changed %d days in the draft.',$n,'workforce-one'),$n)
                /* translators: %d: changes Gemini asked for that cannot be made */
                .($d?' '.sprintf(_n('It also asked for %d change that cannot be made (a saved day, leave or a day not planned): left out.','It also asked for %d changes that cannot be made (saved days, leave or days not planned): left out.',$d,'workforce-one'),$d):'')];
            case 'chat_cleared': return ['type'=>'info','text'=>__('The conversation was cleared. The days Gemini changed stay in the draft.','workforce-one')];
            case 'ai_kept': return ['type'=>'info','text'=>__('Nothing in the draft was changed.','workforce-one')];
            case 'ai_answer': return ['type'=>'info','text'=>__('Gemini answered below. Nothing in the draft was changed.','workforce-one')];
            case 'ai_unclear': return ['type'=>'info','text'=>__('Gemini did not find a change to make. Try naming the person and the day.','workforce-one')];
            case 'ai_reach': return ['type'=>'error','text'=>__('Could not reach Gemini. Try again in a minute.','workforce-one')];
            /* translators: %d: seconds */
            case 'ai_quota': return ['type'=>'error','text'=>__('The Gemini free tier\'s limit is used up for now (it resets daily). Try again later, or change the draft by hand.','workforce-one').($n?' '.sprintf(__('Try again in %d seconds.','workforce-one'),$n):'')];
            case 'ai_key': return ['type'=>'error','text'=>__('Google refused the API key. An administrator can paste a new key in Feature Configuration.','workforce-one')];
            case 'ai_model': return ['type'=>'error','text'=>__('The Gemini model is not available to this key.','workforce-one')];
            case 'ai_busy': return ['type'=>'error','text'=>__('Gemini is busy. Try again in a minute.','workforce-one')];
            case 'ai_unreadable': return ['type'=>'error','text'=>__('Gemini\'s answer could not be read. Nothing was changed.','workforce-one')];
            case 'ai_text': return ['type'=>'error','text'=>__('Write what to change, in 500 characters or fewer.','workforce-one')];
            /* translators: %d: days left as they were */
            case 'undone': return ['type'=>'info','text'=>__('Gemini\'s changes were undone.','workforce-one').($n?' '.sprintf(_n('%d day was changed by hand since and was left as it is.','%d days were changed by hand since and were left as they are.',$n,'workforce-one'),$n):'')];
        }
        return null;
    }

    /* ------------------------------------------------------------------ handlers */

    /** The checks every handler starts with. $json: answer with JSON instead of a page. */
    private function sp_guard($nonce_action='ews_sp',$json=false){
        nocache_headers();
        $fail=function($code,$status)use($json){
            if($json)wp_send_json(['ok'=>false,'error'=>$code],$status);
            wp_die(esc_html__('This action is not available.','workforce-one'),'',['response'=>(int)$status]);
        };
        if(!$this->sp_enabled())$fail('off',404);
        if(!is_user_logged_in())$fail('login',403);
        if(!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce']??'')),$nonce_action))$fail('nonce',403);
        if($nonce_action==='ews_sp'&&!$this->sp_admin())$fail('access',403);
    }

    /** The week posted, checked: a planned week that is open. @return array<string,mixed> */
    private function sp_posted_week($json=false){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- called only from the planner's handlers, after sp_guard() checks the nonce
        $raw=sanitize_text_field(wp_unslash($_POST['week']??''));
        $wk=$this->valid_date($raw)?$this->sp_week($raw):['dates'=>[],'status'=>'none'];
        if(!$wk['dates']||$wk['dates'][0]!==$raw)$this->sp_done('expired',0,0,$json,400);
        if($wk['status']!=='open')$this->sp_done($wk['status']==='locked'?'locked':'past',0,0,$json,409);
        return $wk;
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /** Back to the Attendance page with a result (or JSON). */
    private function sp_done($code,$n=0,$d=0,$json=false,$status=200,array $extra=[],$s=0){
        if($json)wp_send_json(['ok'=>$status<300,'code'=>$code,'message'=>$this->sp_message($code,$n,$d,$s)]+$extra,$status);
        $this->sp_redirect(['sp_msg'=>$code]+($n?['sp_n'=>$n]:[])+($d?['sp_d'=>$d]:[])+($s?['sp_s'=>$s]:[]));
    }

    /** Back where the form was, the previous result cleared. */
    private function sp_redirect(array $args){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- called only from the planner's handlers (through sp_done()), after sp_guard() checks the nonce
        // Back to the week that was posted (review 2: "Plan next week" from the current week shows next week's draft).
        $week=sanitize_text_field(wp_unslash($_POST['week']??''));
        if($this->valid_date($week)&&!isset($args['week']))$args=['ews_view'=>'attendance','week'=>$week]+$args;
        $u=remove_query_arg(['sp_msg','sp_n','sp_d','sp_s','grid_saved','grid_skipped','grid_invalid','grid_conflict','grid_locked','grid_leave','grid_paused','saved'],wp_get_referer()?:$this->app_home_url());
        wp_safe_redirect(add_query_arg($args,$u));exit;
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    public function sp_plan_handler(){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked by sp_guard() on the first line
        $this->sp_guard();
        $wk=$this->sp_posted_week();
        $t=$this->sp_types();
        if($t['office']===''||$t['home']==='')$this->sp_done('types');
        $uid=get_current_user_id();
        $old=$this->sp_draft_get($uid,$wk['dates'][0]);
        $attempt=$old?(int)$old['attempt']+1:absint($_POST['attempt']??0);
        $in=$this->sp_input($wk,$attempt,true);
        // "Plan again" gives a real alternative (owner, 2026-11-29): more weight to the seed, and another seed while the plan is
        // the one already shown (up to 5 tries; a tight week may have no other).
        $same=false;
        if($old){
            $in['options']['variety']=WeekPlanner::VARIETY;
            // The draft as it would still be: days saved or under a pending leave request since are no longer planned (review 3.31.171, 2).
            $shown=[];
            foreach(PlanDraft::statuses($old) as $eid=>$days)foreach($days as $d=>$st)if(!isset($in['fixed'][$eid][$d])&&empty($in['blocked'][$eid][$d]))$shown[$eid][$d]=$st;
            $same=true;
            for($try=0;$try<5;$try++){
                $in['seed']=$wk['dates'][0].'|'.($attempt+$try);
                $plan=WeekPlanner::plan($in);
                if($plan['cells']!=$shown){$same=false;break;}   // the same days, in any order
            }
            $attempt+=$try<5?$try:4;
        }else $plan=WeekPlanner::plan($in);
        $n=0;foreach($plan['cells'] as $days)$n+=count($days);
        if(!$n){if($old)$this->sp_draft_delete($uid,$wk['dates'][0]);$this->sp_done('nothing');}
        $draft=PlanDraft::fromPlan($wk['dates'][0],$wk['dates'],$attempt,$plan,$uid,current_time('mysql'));
        if(!$this->ews_with_lock('sp_draft_'.$uid,function()use($uid,$draft){$this->sp_draft_put($uid,$draft,true);return true;},false,5))$this->sp_done('busy');
        $check=PlanCheck::run($in,$plan['cells'],$plan['overs']);
        $this->audit('schedule_planner_planned','schedule',0,$wk['dates'][0].' | '.$n.' days proposed | '.count($check['warnings']).' warnings | attempt '.$attempt);
        $this->sp_done($same?'planned_same':'planned',$n);
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    public function sp_discard_handler(){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked by sp_guard() on the first line
        $this->sp_guard();
        $week=sanitize_text_field(wp_unslash($_POST['week']??''));
        $uid=get_current_user_id();
        if($this->valid_date($week)&&$this->sp_draft_get($uid,$week)){
            $this->sp_draft_delete($uid,$week);
            $this->audit('schedule_planner_discarded','schedule',0,$week);
        }
        $this->sp_done('discarded');
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /** A day of the draft changed by hand on the grid (JSON). */
    public function sp_edit_handler(){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked by sp_guard() on the first line
        $this->sp_guard('ews_sp',true);
        $wk=$this->sp_posted_week(true);
        $uid=get_current_user_id();$week=$wk['dates'][0];
        $eid=absint($_POST['employee']??0);$date=sanitize_text_field(wp_unslash($_POST['date']??''));$status=sanitize_text_field(wp_unslash($_POST['status']??''));
        if($status!==''&&!in_array($status,$this->schedule_type_names(true),true))wp_send_json(['ok'=>false,'error'=>'status'],400);
        if($status!==''&&$this->license_plan_refusal($eid,$date,$status,null)!=='')$this->sp_done('paused',0,0,true,409);   // limited mode (3.32.5)
        $result=$this->ews_with_lock('sp_draft_'.$uid,function()use($uid,$week,$wk,$eid,$date,$status){
            $draft=$this->sp_draft_get($uid,$week);
            if(!$draft)return 'expired';
            if(intval(wp_unslash($_POST['rev']??0))!==(int)$draft['rev'])return 'stale'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- inside sp_edit_handler(), after sp_guard()
            if(!PlanDraft::has($draft,$eid,$date)){
                // A day taken out of the draft ("Not set") may come back while it is still free (review 7).
                $in=$this->sp_input($wk,(int)$draft['attempt']);
                if($status===''||!isset($in['people'][$eid])||!in_array($date,$in['open'],true)||isset($in['fixed'][$eid][$date])||!empty($in['blocked'][$eid][$date]))return 'expired';
            }
            $draft=PlanDraft::setCell($draft,$eid,$date,$status);
            $this->sp_draft_put($uid,$draft);
            return $draft;
        },'busy',5);
        if(!is_array($result))$this->sp_done($result,0,0,true,409);
        wp_send_json(['ok'=>true,'rev'=>(int)$result['rev'],'html'=>$this->sp_panel_html($this->sp_attendance_view($wk['dates'],[]))]);
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /** The days no longer free leave the draft; the rest and the changes made by hand stay. */
    public function sp_refresh_handler(){
        $this->sp_guard();
        $wk=$this->sp_posted_week();
        $uid=get_current_user_id();$week=$wk['dates'][0];
        $n=$this->ews_with_lock('sp_draft_'.$uid,function()use($uid,$week,$wk){
            $draft=$this->sp_draft_get($uid,$week);
            if(!$draft)return -1;
            $in=$this->sp_input($wk,(int)$draft['attempt']);
            $r=PlanDraft::dropTaken($draft,$in['fixed'],$in['blocked'],$in['holidays']+array_fill_keys(array_diff($wk['dates'],$wk['open']),'past'),array_keys($in['people']));
            $this->sp_draft_put($uid,$r['draft']);
            return $r['dropped'];
        },-2,5);
        if($n===-1)$this->sp_done('expired');
        if($n===-2)$this->sp_done('busy');
        $this->sp_done('refreshed',(int)$n);
    }

    public function sp_apply_handler(){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked by sp_guard() on the first line
        $this->sp_guard();
        $wk=$this->sp_posted_week();
        $uid=get_current_user_id();$week=$wk['dates'][0];
        $rev=intval(wp_unslash($_POST['rev']??0));
        // The draft's lock too (review 6): a change saved in another tab meanwhile is never lost by applying an older draft.
        $result=$this->ews_with_lock('sp_apply_'.$week,function()use($uid,$wk,$week,$rev){return $this->ews_with_lock('sp_draft_'.$uid,function()use($uid,$wk,$week,$rev){
            $draft=$this->sp_draft_get($uid,$week);
            if(!$draft)return ['code'=>'expired','n'=>0];
            if($rev!==(int)$draft['rev'])return ['code'=>'stale','n'=>0];
            $in=$this->sp_input($wk,(int)$draft['attempt']);
            $cells=PlanDraft::statuses($draft);
            // Every day is checked again: still empty, not a pending leave or a holiday, after today, someone still planned, a type still active.
            $active=$this->schedule_type_names(true);
            $r=PlanDraft::dropTaken($draft,$in['fixed'],$in['blocked'],$in['holidays']+array_fill_keys(array_diff($wk['dates'],$wk['open']),'past'),array_keys($in['people']));
            $bad=$r['dropped'];
            foreach($cells as $days)foreach($days as $st)if(!in_array($st,$active,true))$bad++;
            if($bad)return ['code'=>'changed','n'=>$bad];
            // Limited mode (3.32.5): a leave put in the draft by hand before the pause does not go in.
            foreach($cells as $id=>$days)foreach($days as $d=>$st)if($this->license_plan_refusal((int)$id,$d,$st,null)!=='')return ['code'=>'paused','n'=>0];
            $check=PlanCheck::run($in,$cells,(array)$draft['overs']);
            $src=PlanDraft::sources($draft);
            $n=0;foreach($cells as $days)$n+=count($days);
            $summary=$wk['dates'][0].' | '.$n.' days | planner '.$src['plan'].', by hand '.$src['manual'].', Gemini '.$src['ai'].' | '.count($check['warnings']).' warnings open';
            $users=[];
            foreach($this->people_active_users() as $u)if(!empty($u->wp_user_id))$users[(int)$u->id]=(int)$u->wp_user_id;
            $res=$this->services()->planApply()->apply($cells,$uid,$summary,$users);
            if(!$res['ok'])return $res['error']?['code'=>'error','n'=>0]:['code'=>'changed','n'=>count($res['conflicts'])];
            $this->sp_draft_delete($uid,$week);
            return ['code'=>'applied','n'=>$res['inserted']];
        },['code'=>'busy','n'=>0],5);},['code'=>'busy','n'=>0],10);
        if($result['code']!=='applied'&&!in_array($result['code'],['expired','stale'],true))$this->audit('schedule_planner_apply_refused','schedule',0,$week.' | '.$result['code'].' | '.$result['n']);
        if($result['code']==='applied')$this->sp_redirect(['sp_msg'=>'applied','sp_n'=>$result['n']]);
        $this->sp_done($result['code'],(int)$result['n']);
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /** Ask Gemini to change the draft (docs/tasks/schedule-planner.md §5). */
    public function sp_ask_handler(){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the ajax flag only picks the reply format; sp_guard() checks the nonce on the next line
        $json=!empty($_POST['ajax']);   // from the page's script: the answer comes back without reloading the page (3.31.171)
        $this->sp_guard('ews_sp',$json);
        if(!$this->sp_gemini_on())$this->sp_done('ai_key',0,0,$json,409);
        $wk=$this->sp_posted_week($json);
        $uid=get_current_user_id();$week=$wk['dates'][0];
        $text=trim(sanitize_textarea_field(wp_unslash($_POST['text']??'')));
        if($text===''||mb_strlen($text)>GeminiContract::MAX_SENTENCE)$this->sp_done('ai_text',0,0,$json,400);
        $draft=$this->sp_draft_get($uid,$week);
        if(!$draft)$this->sp_done('expired',0,0,$json,409);
        if(intval(wp_unslash($_POST['rev']??0))!==(int)$draft['rev'])$this->sp_done('stale',0,0,$json,409);
        $out=$this->ews_with_lock('sp_ask_'.$uid,function()use($uid,$wk,$week,$draft,$text){
            $in=$this->sp_input($wk,(int)$draft['attempt']);
            $cells=PlanDraft::statuses($draft);
            $sent=GeminiContract::week($in,$cells,$this->people_department_names(),$text);
            if(function_exists('set_time_limit'))@set_time_limit(240);
            $model=$this->sp_gemini_model();
            $light=true;$tries=[];
            $ask=function($m)use($sent,&$light,&$tries){
                [$st,$b,$r,$err]=$this->sp_gemini_post($m,$sent['data'],$light);
                // A model that refuses the thinking setting: asked again without it.
                if($st===400&&$light&&stripos(GeminiContract::errorText($b),'think')!==false){$light=false;[$st,$b,$r,$err]=$this->sp_gemini_post($m,$sent['data'],false);}
                $tries[]=$m.' '.($st?:'timeout');
                return [$st,$b,$r,$err,GeminiContract::parse($st,$b,$r)];
            };
            [$status,$body,$retry,$err,$parsed]=$ask($model);
            // Google retires and renames models: when the one in use is not available to this key, ask which are, keep the best one, try once more.
            if(!$parsed['ok']&&$parsed['error']==='model'){
                $other=$this->sp_gemini_discover();
                if($other!==''&&$other!==$model){$model=$other;[$status,$body,$retry,$err,$parsed]=$ask($model);}
            }
            // The free tier's limit is per model: another model the key may use, kept for next time (its own limit).
            if(!$parsed['ok']&&$parsed['error']==='quota'){
                $other=$this->sp_gemini_discover([$model]);
                if($other!==''){$model=$other;[$status,$body,$retry,$err,$parsed]=$ask($model);}
            }
            // Busy (503) or no answer in time: once more after a moment, then another model this key may use (not kept).
            if(!$parsed['ok']&&in_array($parsed['error'],['busy','reach'],true)){
                sleep(2);
                [$status,$body,$retry,$err,$parsed]=$ask($model);
                if(!$parsed['ok']&&in_array($parsed['error'],['busy','reach'],true)){
                    $other=$this->sp_gemini_discover([$model],false);
                    if($other!==''){$model=$other;[$status,$body,$retry,$err,$parsed]=$ask($model);}
                }
            }
            $base=$week.' | '.$model.' | HTTP '.$status.' | '.(count($tries)>1?'tried '.implode(', ',$tries).' | ':'');
            if(!$parsed['ok']){$why=GeminiContract::errorText($body)?:$err;$this->audit('planner_gemini_ask','schedule',0,$base.$parsed['error'].($why!==''?' ('.$why.')':'').' | '.$text);return ['ai_'.$parsed['error'],(int)($parsed['retry']??0),0,0];}
            $v=GeminiContract::validate($parsed['changes'],$sent['refs'],$in,$cells);
            // A short written answer (owner, 2026-12-06): plain text, people's names instead of the references sent.
            $answer=GeminiContract::namesIn((string)($parsed['answer']??''),$sent['refs'],array_map(function($p){return $p['name'];},$in['people']));
            if(!$v['valid']&&$answer===''){$this->audit('planner_gemini_ask','schedule',0,$base.'no change | dropped '.$v['dropped'].' | '.$text);return ['ai_unclear',0,0,0];}
            // Each change in order, with what it does to the rules (a change that breaks one still goes in, warned: owner, decision 8).
            $changes=[];$now=$cells;$warned=0;
            foreach($v['valid'] as $c){
                $after=$now;$after[$c['eid']][$c['date']]=$c['to'];
                $c['warn']=PlanCheck::delta($in,$now,$after,$c['eid'],$c['date']);
                $c['from_src']=(string)($draft['cells'][$c['eid']][$c['date']]['src']??'plan');   // Undo restores it (review 10)
                if($c['warn'])$warned++;
                $changes[]=$c;$now=$after;
            }
            // The draft may have changed while Gemini thought (a day changed by hand on the page, owner 2026-11-29): Gemini's changes go in
            // except on the days that are no longer what Gemini was shown; those stay as the administrator set them.
            $saved=$this->ews_with_lock('sp_draft_'.$uid,function()use($uid,$week,$draft,$changes,$text,$answer){
                $cur=$this->sp_draft_get($uid,$week);
                if(!$cur)return null;
                // "Plan again" (or Discard and a new plan) while Gemini thought: this answer was about another draft (review 3.31.171, 1).
                if((string)($cur['created_at']??'')!==(string)($draft['created_at']??'')||(int)($cur['attempt']??0)!==(int)($draft['attempt']??0))return 'replaced';
                $keep=PlanDraft::stillAsShown($cur,$changes);
                if(!$keep['changes']&&$answer==='')return ['skipped'=>count($changes)-count($keep['changes']),'changes'=>[]];
                $this->sp_draft_put($uid,PlanDraft::addBatch($cur,strtolower(wp_generate_password(10,false,false)),current_time('mysql'),$text,$keep['changes'],$answer));
                return ['skipped'=>$keep['skipped'],'changes'=>$keep['changes']];
            },false,5);
            if($saved===null)return ['expired',0,0,0];
            if($saved==='replaced'){$this->audit('planner_gemini_ask','schedule',0,$base.'not used: the draft was planned again meanwhile | '.$text);return ['stale',0,0,0];}
            if($saved===false)return ['busy',0,0,0];
            $done=count($saved['changes']);
            $this->audit('planner_gemini_ask','schedule',0,$base.$done.' changed, '.$warned.' warned, '.$v['dropped'].' dropped'.($saved['skipped']?', '.$saved['skipped'].' kept as changed by hand':'').($answer!==''?', answered':'').' | '.$text);
            if(!$done&&$answer==='')return ['ai_kept',0,0,$saved['skipped']];
            return [$done?'ai_ok':'ai_answer',$done,$v['dropped'],$saved['skipped']];
        },['busy',0,0,0],0);
        if($json)$this->sp_json_result($wk,$out[0],$out[1],$out[2],$out[3]);
        $this->sp_done($out[0],$out[1],$out[2],false,200,[],$out[3]);
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /**
     * The answer to the page's script (3.31.171): the result, the panel's new HTML and every day of the draft, so the grid
     * shows Gemini's changes and the minimum's numbers move without reloading the page.
     */
    private function sp_json_result(array $wk,$code,$n=0,$d=0,$s=0){
        $ok=in_array($code,['ai_ok','ai_answer','ai_kept','undone','chat_cleared'],true);
        $view=$this->sp_attendance_view($wk['dates'],[]);
        $cells=[];
        if($view&&!empty($view['draft']))foreach($view['draft']['cells'] as $eid=>$days)foreach($days as $date=>$c)$cells[]=['employee'=>(int)$eid,'date'=>(string)$date,'status'=>(string)$c['status'],'src'=>(string)$c['src']];
        wp_send_json(['ok'=>$ok,'code'=>$code,'message'=>$this->sp_message($code,$n,$d,$s),'html'=>$view?$this->sp_panel_html($view):'','cells'=>$cells,
            'rev'=>$view&&!empty($view['draft'])?(int)$view['draft']['rev']:0],$ok?200:409);
    }

    /** The model in use (shared, includes/trait-ai.php). */
    private function sp_gemini_model(){ return $this->ai_gemini_model(); }

    /**
     * One request to Gemini (45 s: a model that thinks first can take a while).
     * @return array{0:int,1:string,2:string,3:string} HTTP status (0: not reached), body, Retry-After, why it was not reached (never the key)
     */
    private function sp_gemini_post($model,array $data,$light=true){
        return $this->ai_gemini_post($model,GeminiContract::body($data,(string)$model,(bool)$light),45);
    }

    /** Asks Google which models this key may use and the best one ('' when none); kept for next time unless $keep is false. @param string[] $exclude */
    private function sp_gemini_discover(array $exclude=[],$keep=true){ return $this->ai_gemini_discover($exclude,$keep); }

    /** Clear the conversation with Gemini (owner, 2026-11-29): its questions and answers go, the days it changed stay in the draft. */
    public function sp_chat_reset_handler(){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the ajax flag only picks the reply format; sp_guard() checks the nonce on the next line
        $json=!empty($_POST['ajax']);
        $this->sp_guard('ews_sp',$json);
        if(!$this->sp_gemini_on())$this->sp_done('ai_key',0,0,$json,409);
        $wk=$this->sp_posted_week($json);
        $uid=get_current_user_id();$week=$wk['dates'][0];
        $out=$this->ews_with_lock('sp_draft_'.$uid,function()use($uid,$week){
            $draft=$this->sp_draft_get($uid,$week);
            if(!$draft)return 'expired';
            if(intval(wp_unslash($_POST['rev']??0))!==(int)$draft['rev'])return 'stale'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- inside the planner handler, after sp_guard()
            if(!$draft['batches'])return 'chat_cleared';
            $this->sp_draft_put($uid,PlanDraft::clearBatches($draft));
            $this->audit('planner_gemini_chat_cleared','schedule',0,$week.' | '.count($draft['batches']).' messages');
            return 'chat_cleared';
        },'busy',5);
        if($json)$this->sp_json_result($wk,$out);
        $this->sp_done($out);
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    public function sp_undo_handler(){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the ajax flag only picks the reply format; sp_guard() checks the nonce on the next line
        $json=!empty($_POST['ajax']);
        $this->sp_guard('ews_sp',$json);
        if(!$this->sp_gemini_on())$this->sp_done('ai_key',0,0,$json,409);
        $wk=$this->sp_posted_week($json);
        $uid=get_current_user_id();$week=$wk['dates'][0];
        $batch=sanitize_key(wp_unslash($_POST['batch']??''));
        $out=$this->ews_with_lock('sp_draft_'.$uid,function()use($uid,$week,$batch){
            $draft=$this->sp_draft_get($uid,$week);
            if(!$draft)return ['expired',0];
            if(intval(wp_unslash($_POST['rev']??0))!==(int)$draft['rev'])return ['stale',0]; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- inside sp_undo_handler(), after sp_guard()
            $r=PlanDraft::undoBatch($draft,$batch);
            if(!$r['found'])return ['expired',0];
            $this->sp_draft_put($uid,$r['draft']);
            $this->audit('planner_gemini_undo','schedule',0,$week.' | '.$r['undone'].' undone, '.$r['skipped'].' kept');
            return ['undone',$r['skipped']];
        },['busy',0],5);
        if($json)$this->sp_json_result($wk,$out[0],$out[1]);
        $this->sp_done($out[0],$out[1]);
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /* ------------------------------------------------------------------ the people: preferred days (app) and their own number (admin) */

    /** My Profile's card (null unless the planner and preferred days are on and the person's attendance is tracked). @param object $emp */
    private function sp_my_prefs_view($emp){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        if(!$this->sp_enabled()||!$emp)return null;
        $cfg=$this->sp_settings();
        if(!$cfg['prefs']||!$this->employee_attendance_enabled((int)$emp->id))return null;
        $row=$this->sp_people_store()->one((int)$emp->id);
        $this->sp_assets_profile();
        return ['prefs'=>PlannerPrefs::decode($row['prefs']??null),'days'=>$this->working_days(),'names'=>$this->working_day_names(),
            'office_days'=>$row['office_days']??$cfg['office_days'],'post_url'=>admin_url('admin-post.php'),'saved'=>sanitize_key($_GET['profile_updated']??'')==='prefs'];
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    private function sp_assets_profile(){
        $root=plugin_dir_url(dirname(__DIR__).'/employee-schedule-manager.php');
        wp_enqueue_style('workforce-one-planner',$root.'assets/css/app-planner.css',['workforce-one'],defined('EWS_ASSET_VERSION')?EWS_ASSET_VERSION:'1');
        wp_style_add_data('workforce-one-planner','rtl','replace');
    }

    public function sp_prefs_save_handler(){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked by sp_guard() on the first line
        $this->sp_guard('ews_sp_prefs');
        $emp=$this->current_employee();
        if(!$emp||!$this->sp_settings()['prefs']||!$this->employee_attendance_enabled((int)$emp->id))wp_die(esc_html__('This action is not available.','workforce-one'),'',['response'=>403]);
        $prefs=PlannerPrefs::encode(array_map('sanitize_key',(array)wp_unslash($_POST['sp_pref']??[])),$this->working_days());
        $this->sp_people_store()->savePrefs((int)$emp->id,$prefs,get_current_user_id(),current_time('mysql'));
        $this->audit('planner_prefs_saved','employee',(int)$emp->id,$prefs);
        $u=remove_query_arg(['profile_updated','profile_error'],wp_get_referer()?:$this->app_home_url());
        wp_safe_redirect(add_query_arg(['ews_view'=>'profile','profile_updated'=>'prefs'],$u));exit;
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /** The employee's profile in wp-admin: their own number of office days (administrators) and their preferred days. @return array<string,mixed>|null */
    private function sp_profile_view($employee_id){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        if(!$this->sp_enabled())return null;
        $row=$this->sp_people_store()->one((int)$employee_id);
        $names=$this->working_day_names();$prefs=PlannerPrefs::decode($row['prefs']??null);$words=[];
        foreach($prefs as $w=>$c)$words[]=$names[$w].' '.($c==='o'?__('office','workforce-one'):__('home','workforce-one'));
        return ['default'=>$this->sp_settings()['office_days'],'own'=>$row['office_days']??null,'prefs'=>$words,'can'=>$this->sp_admin(),
            'working'=>count($this->working_days()),'post_url'=>admin_url('admin-post.php'),'saved'=>isset($_GET['sp_saved']),'error'=>isset($_GET['sp_error'])];
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    public function sp_employee_save_handler(){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked by sp_guard() on the first line
        $this->sp_guard();
        $eid=absint($_POST['employee_id']??0);
        $back=admin_url('admin.php?page=ews31-employee-profile&employee_id='.$eid);
        $days=PlannerSettings::officeDaysFromPost(sanitize_key($_POST['sp_mode']??''),sanitize_text_field(wp_unslash($_POST['sp_days']??'')),count($this->working_days()));
        if(!$eid||$days===false||!$this->services()->people()->activeBrief($eid)){wp_safe_redirect(add_query_arg('sp_error',1,$back).'#ews-planner');exit;}
        $old=$this->sp_people_store()->one($eid)['office_days']??null;
        if($old!==$days){
            $this->sp_people_store()->saveOfficeDays($eid,$days,get_current_user_id(),current_time('mysql'));
            $this->audit('planner_office_days_saved','employee',$eid,($old===null?'default':$old).' → '.($days===null?'default':$days));
        }
        wp_safe_redirect(add_query_arg('sp_saved',1,$back).'#ews-planner');exit;
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /* ------------------------------------------------------------------ Feature Configuration */

    /** @return array<string,mixed> */
    private function sp_features_view(){
        $t=$this->sp_types();
        return ['on'=>$this->sp_enabled(),'gemini'=>$this->sp_gemini_switch(),'settings'=>$this->sp_settings(),'key'=>$this->sp_key_state(),'model'=>$this->sp_gemini_model(),
            'can'=>$this->sp_admin(),'sodium'=>SecretBox::available(),'types_ok'=>$t['office']!==''&&$t['home']!==''];
    }

    /**
     * Validates the planner's part of the Features form (before anything is saved). @param array<string,mixed> $post unslashed
     * @return array<string,mixed>|null what to save; null when the form has no planner part or the person may not change it
     */
    private function sp_features_validate(array $post){
        if(!isset($post['schedule_planner_present'])||!$this->sp_admin())return null;
        $s=PlannerSettings::fromPost($post);
        if($s['error']!=='')$this->features_redirect(['features_error'=>$s['error']]);
        $key=trim((string)($post['sp_gemini_key']??''));
        if($key!==''&&!PlannerSettings::validKey($key))$this->features_redirect(['features_error'=>'sp_key']);
        if($key!==''&&!SecretBox::available())$this->features_redirect(['features_error'=>'sp_sodium']);
        return ['on'=>!empty($post['schedule_planner_enabled']),'gemini'=>!empty($post['planner_gemini_enabled']),'settings'=>$s['value'],'key'=>$key,'remove'=>!empty($post['sp_gemini_remove'])];
    }

    /** Saves what sp_features_validate() returned: each value only when it changed, so a save that leaves the planner off writes nothing. */
    private function sp_features_save($v){
        if(!$v)return;
        if($this->sp_enabled()!==$v['on']){
            update_option('ews_feature_schedule_planner',$v['on']?1:0,false);
            if($v['on'])$this->sp_people_store()->ensureSchema();
            $this->audit('schedule_planner_feature_update','settings',0,$v['on']?'enabled':'disabled');
        }
        $stored=get_option('ews_schedule_planner',[]);
        if(PlannerSettings::config($stored)!==PlannerSettings::config($v['settings'])){
            if($v['settings'])update_option('ews_schedule_planner',$v['settings'],false);else delete_option('ews_schedule_planner');
            $this->audit('schedule_planner_settings_update','settings',0,wp_json_encode(PlannerSettings::config($v['settings'])));
        }
        if($this->sp_gemini_switch()!==$v['gemini']){
            update_option('ews_feature_planner_gemini',$v['gemini']?1:0,false);
            $this->audit('planner_gemini_feature_update','settings',0,$v['gemini']?'enabled':'disabled');
        }
        if($v['key']!==''){
            update_option('ews_planner_gemini_key',SecretBox::seal($v['key'],$this->sp_key_secret()),false);
            delete_option('ews_planner_gemini_model');   // the next question finds the model for this key
            $this->audit('planner_gemini_key_saved','settings',0,'');
        }elseif($v['remove']&&get_option('ews_planner_gemini_key','')!==''){
            delete_option('ews_planner_gemini_key');
            $this->audit('planner_gemini_key_removed','settings',0,'');
        }
    }
}
