<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Approvals\LastDecisions;
use WorkforceOne\Requests\WaitingFirst;

/**
 * My approvals and My requests (3.31.103, owner decisions 2026-10-16, docs/tasks/approvals.md,
 * mockup docs/mockups/my-approvals/). Off by default (wp-admin → Features).
 *
 * - My approvals (app ?ews_view=approvals): every request waiting for the signed-in person, of every
 *   type, with its level, how long it has waited in working hours, overdue ones first, whether it
 *   moved up from someone else, and its path. Administrators also see the levels waiting for them
 *   (nobody else to decide them). Each request is decided with the same form as on its own page
 *   (the module's own handler, rules, notifications and Audit Log), which brings the person back
 *   here (ews_return=approvals). Several can be approved at once (assets/js/approvals.js, up to 20).
 * - My requests (app ?ews_view=requests): the person's own leave, overtime, corrections and swaps,
 *   each with its path, and withdrawing one still waiting (admin-post ews_request_withdraw).
 * The approval lists inside each page stay, with a link here.
 * Templates: templates/app/approvals.php, templates/app/requests.php; styles assets/css/app-approvals.css.
 * Behaviour: tests/e2e_my_approvals.py.
 */
trait EWS_My_Approvals_Trait {

    /** @var array<int,mixed>|null the inbox of this page load */
    private $my_approvals_memo=null;
    /** @var bool False while the memo holds a legacy card built without its details (only the My approvals page needs them; QA 6). */
    private $my_approvals_memo_full=false;
    /** @var bool Set by the My approvals page: build the legacy cards in full. */
    private $my_approvals_full=false;

    private function my_approvals_enabled(){ return (bool)$this->option('ews_feature_my_approvals'); }

    /** The view a module's decision returns to: My approvals when the decision was taken there. */
    private function approvals_return_view($view){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- only picks the page to return to, from a fixed list; the calling handler checks its own nonce
        // My requests' New request sheet sends ews_return=requests (3.31.105).
        $back=sanitize_key($_POST['ews_return']??'');
        return $this->my_approvals_enabled() && in_array($back,['approvals','requests'],true)?$back:$view;
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /** Whether the signed-in person sees My approvals: anyone with something to decide, managers, approvers and administrators. */
    private function my_approvals_allowed(){
        if(!$this->my_approvals_enabled() || !is_user_logged_in())return false;
        $uid=(int)get_current_user_id();
        if(user_can($uid,'manage_options') || $this->my_approvals_items())return true;
        $s=$this->approval_settings();
        if(in_array($uid,[$s['hr_user'],$s['finance_user']],true))return true;
        $emp=$this->current_employee();
        if($emp && $this->people_has_reports((int)$emp->id))return true;
        if($this->services()->approvalReads()->hasAnyStep($uid))return true;
        // Someone who decides without levels (HR) keeps the page while they decided something lately (3.31.203); no setting read for anyone else.
        return ($this->can('ews_manage_settings') || $this->can('ews_manage_time') || $this->can('ews_manage_employees') || $this->can('ews_manage_corrections')) && $this->approvals_overdue_on() && $this->approvals_decided_lately($uid);
    }

    /** My approvals, overdue first (3.31.203, docs/tasks/approvals-overdue-first.md): only while My approvals and My requests is on. */
    private function approvals_overdue_on(){ return $this->my_approvals_enabled() && (bool)(int)$this->option('ews_feature_approvals_overdue_first'); }

    /** Whether this person decided a request with no level in the last two months. A yes is kept an hour, a no five minutes: this is asked for the menu of every page. */
    private function approvals_decided_lately($uid){
        $key='ews_apv_lately_'.(int)$uid;$known=get_transient($key);
        if($known!==false)return (bool)(int)$known;
        $cut=WaitingFirst::cutoff(current_time('Y-m-d'));
        $yes=(bool)$this->services()->decisionQuery()->direct((int)$uid,0,$this->approvals_closed_notes(),$cut,1) || $this->approvals_face_decisions((int)$uid,$cut);
        set_transient($key,$yes?1:0,$yes?HOUR_IN_SECONDS:5*MINUTE_IN_SECONDS);   // opening My approvals clears it (approvals_content())
        return $yes;
    }

    /** What the system writes when it closes a correction by itself (cx_close()), in the languages shipped and in this page's own. @return list<string> */
    private function approvals_closed_notes(){
        return array_values(array_unique(array_merge(LastDecisions::CLOSED_NOTES,[__('Closed automatically: the day is now a leave, a holiday or a day off.','workforce-one')])));
    }

    /** @var bool The My approvals page being built is the new one: its cards carry their faces. */
    private $approvals_first=false;

    /** @var bool While that page collects its cards: each type's card adds 'face', what it shows before it is opened. Any other reader gets what it got. */
    private $approvals_face=false;

    /** @var bool Whether the memo of my_approvals_items() was built with the faces. */
    private $my_approvals_memo_faces=false;

    /** "Sun 27 Dec – Tue 29 Dec", one day alone. */
    private function approvals_face_range($from,$to){
        $a=date_i18n('D j M',strtotime((string)$from));
        return (string)$from===(string)$to?$a:$a.' – '.date_i18n('D j M',strtotime((string)$to));
    }

    private function my_requests_allowed(){
        return $this->my_approvals_enabled() && is_user_logged_in() && (bool)$this->current_employee();
    }

    /** My requests, waiting first (3.31.202, docs/tasks/requests-waiting-first.md): only while My approvals and My requests is on. */
    private function requests_waiting_on(){ return $this->my_approvals_enabled() && (bool)(int)$this->option('ews_feature_requests_waiting_first'); }

    /** While that page collects its requests: each type's *_my_requests() adds what the page shows (name, line, since...). Any other reader gets what it got. */
    private $requests_waiting=false;

    /** What decides a request of this kind, and how it reads (each module's own card). */
    private function my_approvals_card($entity_type,$entity_id,$light=false){
        // $light (3.31.148): the same guards, then only what the counts read (tone, employee, since); the detail queries run for the page.
        switch($entity_type){
            case 'leave': case 'leave_cancellation': return $this->leave_approval_card($entity_type,(int)$entity_id,null,$light);
            case 'overtime_request': return $this->overtime_enabled()?$this->overtime_approval_card((int)$entity_id,null,$light):null;
            case 'attendance_correction': return $this->corrections_enabled()?$this->cx_approval_card((int)$entity_id,null,$light):null;
            case 'schedule_swap': return $this->swap_approval_card((int)$entity_id,$light);
            case 'face_reset_request': return $this->face_reset_approval_card((int)$entity_id,$light);
            case 'salary_advance': return $this->advance_approval_card((int)$entity_id,$light);
            case 'hr_letter': return $this->hr_letter_approval_card((int)$entity_id,$light);
            case 'schedule_change': return $this->sc_approval_card((int)$entity_id,$light);   // 3.31.169
        }
        return null;
    }

    /** The employee id of a manager away who may decide what waits for their substitute (3.31.107), else 0: My approvals and the Schedule page (3.31.156). */
    private function approval_inbox_away(){
        $me=$this->current_employee();
        return $me && $this->substitutes_enabled() && $this->substitute_settings()['manager_decides']?(int)$me->id:0;
    }

    /**
     * Everything waiting for the signed-in person, overdue first, then the longest waiting.
     * @return list<array<string,mixed>>
     */
    private function my_approvals_items(){
        // Built again for the My approvals page only when it holds legacy cards built without their details.
        if($this->my_approvals_memo!==null && ($this->my_approvals_memo_full || !$this->my_approvals_full) && ($this->my_approvals_memo_faces || !$this->approvals_first))return $this->my_approvals_memo;
        $this->my_approvals_memo=[];$this->my_approvals_memo_full=true;$this->my_approvals_memo_faces=$this->approvals_first;
        if(!$this->my_approvals_enabled() || !is_user_logged_in())return [];
        $this->ensure_approval_schema();
        $uid=(int)get_current_user_id();
        $admin=user_can($uid,'manage_options');
        // A manager away still sees what waits for their substitute, when they may decide it (3.31.107).
        $me=$this->current_employee();
        $away=$this->approval_inbox_away();
        $rows=$this->services()->approvalReads()->inboxRows($uid,(bool)$admin,$away);
        $out=[];
        $cards=[];
        // Off the My approvals page (the menu, Home, the Schedule page) only the counts are read: light cards, and the page rebuilds in full (3.31.148).
        $light=!$this->my_approvals_full;
        $this->approvals_face=$this->approvals_first && !$light;
        foreach($rows as $i=>$row){
            $card=$this->my_approvals_card((string)$row->entity_type,(int)$row->entity_id,$light);
            if($card)$cards[$i]=$card;
        }
        if($light && $cards)$this->my_approvals_memo_full=false;
        // One read for every card's employee, in full mode (was one per card).
        $people=$light?[]:$this->people_by_ids(array_map(function($c){return (int)$c['employee_id'];},$cards));
        $paths=$this->approval_paths(array_map(function($i)use($rows){return [(string)$rows[$i]->workflow_key,(string)$rows[$i]->entity_type,(int)$rows[$i]->entity_id];},array_keys($cards)));
        // Swaps a colleague asked of this person (3.31.124): their answer is not an engine level, so they come from the swaps themselves.
        $peer=$me?$this->swap_peer_cards((int)$me->id):[];
        $s=$this->approval_settings();$days=$this->working_days();$now=current_time('mysql');
        foreach($peer as [$r,$emp,$card]){
            $hours=\WorkforceOne\Approvals\WorkingHours::between((string)$r->created_at,$now,$days,$s['day_start'],$s['day_end']);
            $out[]=$card+['id'=>0,'workflow'=>'shift_swap','entity_type'=>'schedule_swap','entity_id'=>(int)$r->id,
                'name'=>(string)$emp->name,'title'=>trim((string)($emp->job_title??'')),'picture'=>$this->employee_picture_url($emp),
                'path'=>['id'=>0,'level'=>0,'levels'=>0,'hours'=>$hours,'overdue'=>false,'moved_from'=>'','note'=>'','steps'=>[]],
                'admins'=>false,'note_required'=>false,'for'=>'','with'=>''];
        }
        foreach($rows as $i=>$row){
            if(!isset($cards[$i]))continue;
            $card=$cards[$i];
            $path=$paths[$this->approval_request_key((string)$row->workflow_key,(string)$row->entity_type,(int)$row->entity_id)]??null;
            if(!$path)continue;
            if(!empty($card['path_before']))$path['steps']=array_merge($card['path_before'],$path['steps']);
            $emp=$light?null:($people[(int)$card['employee_id']]??null);
            if(!empty($card['action']))$card['fields']=(array)($card['fields']??[])+['approval_step'=>(int)$row->step_id];   // the level shown (3.31.122)
            $mine=false;$why='';
            foreach($path['steps'] as $st)if($st['state']==='now' && $st['who']===__('Administrators','workforce-one')){$mine=true;$why=(string)($st['why_code']??'');}
            // Why it came to the administrators, with the setting to fix for the next ones (QA 8; the link only for those who can open it).
            $hint=$mine && !$light?$this->approval_admin_reason_hint($why,$emp?(string)$emp->name:'',$path['moved_from']):null;
            $out[]=$card+['id'=>(int)$row->approval_request_id,'workflow'=>(string)$row->workflow_key,'entity_type'=>(string)$row->entity_type,'entity_id'=>(int)$row->entity_id,
                'name'=>$emp?(string)$emp->name:__('Employee','workforce-one'),'title'=>$emp?trim((string)($emp->job_title??'')):'','employee_id'=>(int)$card['employee_id'],
                'picture'=>$emp?$this->employee_picture_url($emp):'','path'=>$path,'admins'=>$mine,'admins_hint'=>$hint,'note_required'=>$this->approval_reject_note_required((string)$row->workflow_key),
                // "For Mona" on the substitute's card; "With Sami" on the manager's (3.31.107).
                'for'=>!$light && (int)$row->for_employee_id && (int)$row->approver_wp_user_id===$uid?$this->people_name((int)$row->for_employee_id):'',
                'with'=>!$light && (int)$row->for_employee_id && (int)$row->approver_wp_user_id!==$uid?$this->approval_user_name((int)$row->approver_wp_user_id):''];
        }
        foreach($this->my_approvals_legacy_items($s,$days,$now) as $it)$out[]=$it;
        $this->approvals_face=false;
        if(!$light)$out=$this->leave_limit_cards($out);   // who is away on a leave's days (3.31.226)
        usort($out,function($a,$b){
            if($a['path']['overdue']!==$b['path']['overdue'])return $a['path']['overdue']?-1:1;
            return $b['path']['hours']<=>$a['path']['hours'];
        });
        return $this->my_approvals_memo=$out;
    }

    /**
     * Requests decided outside an approval workflow (QA 6, owner decisions 2026-11-06, docs/tasks/legacy-approval-cards.md):
     * overtime and corrections whose workflow is "Not set yet", leave requests and cancellations while leave approvals are off,
     * early leave. Each module lists them for the people its handler lets decide (the same capability and self rule); a request
     * with an open engine level is left to its engine card, so nothing shows twice. The card posts to the module's own handler
     * (approval_step 0: if a level opened meanwhile, the handler says "moved"). No level, and no note where the path keeps none.
     * @param array<string,mixed> $s approval settings @param array<int,int> $days working days
     * @return list<array<string,mixed>>
     */
    private function my_approvals_legacy_items($s,$days,$now){
        $cands=array_merge($this->overtime_legacy_approvals(),$this->early_leave_legacy_approvals(),$this->leave_legacy_approvals(),$this->cx_legacy_approvals());
        if(!$cands)return [];
        $open=$this->approval_shown_steps(array_map(function($c){return $c['key'];},$cands));
        $people=$this->people_by_ids(array_map(function($c){return (int)$c['employee_id'];},$cands));   // one read for every card
        $me=get_current_user_id();$admin=current_user_can('manage_options');
        $out=[];
        foreach($cands as $c){
            [$wk,$et,$eid]=$c['key'];
            if(!empty($open[$this->approval_request_key($wk,$et,$eid)]))continue;
            $emp=$people[(int)$c['employee_id']]??null;
            if($emp && !(int)$emp->active)$emp=$c['active']?null:$emp;
            if(!$emp && $c['active'])continue;   // its handler refuses a request of an archived employee
            if($emp && (int)$emp->wp_user_id===$me && !$c['allow'] && !$admin)continue;   // the handler's self rule
            // The full card only on the My approvals page; elsewhere (menu, Home) what the counts need.
            $card=$c['card']??null;
            if(!$card){
                if($this->my_approvals_full)$card=($c['make'])();
                else{$card=['tone'=>$c['tone'],'employee_id'=>(int)$c['employee_id'],'since'=>$c['since'],'action'=>'','fields'=>[]];$this->my_approvals_memo_full=false;}
            }
            if(!$card)continue;
            $wait=(bool)$c['wait'] && ($card['wait']??true)!==false;
            $hours=$wait?\WorkforceOne\Approvals\WorkingHours::between((string)$c['since'],$now,$days,$s['day_start'],$s['day_end']):0.0;
            $sub=$wait?sprintf(/* translators: %s: working hours */__('Deciding now · waiting %s working hours','workforce-one'),number_format_i18n($hours,$hours<10&&floor($hours)!=$hours?1:0)):__('Deciding now','workforce-one');
            $card['fields']=(array)($card['fields']??[])+['approval_step'=>0];
            $out[]=$card+['id'=>0,'item_key'=>'legacy-'.$et.'-'.(int)$eid,'workflow'=>$wk,'entity_type'=>$et,'entity_id'=>(int)$eid,
                'name'=>$emp?(string)$emp->name:__('Employee','workforce-one'),'title'=>$emp?trim((string)($emp->job_title??'')):'','picture'=>$emp&&$this->my_approvals_full?$this->employee_picture_url($emp):'',
                'path'=>['id'=>0,'level'=>0,'levels'=>0,'hours'=>$hours,'overdue'=>$wait && $hours>=$this->approval_overdue_hours($wk),'moved_from'=>'','note'=>'',
                    'steps'=>[['order'=>1,'state'=>'now','label'=>(string)$c['who'],'who'=>'','sub'=>$sub,'why'=>(string)$c['why']]]],
                'admins'=>false,'legacy'=>true,'wait'=>$wait,'note_field'=>!empty($card['note_field']),'note_required'=>!empty($c['note_required']),'for'=>'','with'=>''];
        }
        return $out;
    }

    /** How many shift swaps wait for the signed-in person's decision, asked of them or as approver (the Schedule page, 3.31.124). */
    private function my_approvals_swap_count(){
        if(!$this->my_approvals_enabled() || !is_user_logged_in())return 0;
        return count(array_filter($this->my_approvals_items(),function($it){return $it['tone']==='swap';}));
    }

    /** How many requests wait for the signed-in person (the menu and the home card). */
    private function my_approvals_count(){
        return $this->my_approvals_enabled() && is_user_logged_in()?count($this->my_approvals_items()):0;
    }

    /** The home card: how many wait, how many are overdue. @return array{waiting:int,overdue:int,url:string} */
    private function my_approvals_home(){
        $items=$this->my_approvals_enabled() && is_user_logged_in()?$this->my_approvals_items():[];
        return ['waiting'=>count($items),'overdue'=>count(array_filter($items,function($it){return $it['path']['overdue'];})),'url'=>$this->app_view_url('approvals')];
        // The Dashboard's "+ New request" shortcut (3.31.105) was removed in 3.31.146 (owner, 2026-11-09): New request is on My requests.
    }

    /** The link above a page's own approval list: all of them in one place. '' while My approvals is off. */
    private function my_approvals_link(){
        if(!$this->my_approvals_enabled())return '';
        $n=$this->my_approvals_count();
        return '<a class="wfo-apv-cta" href="'.esc_url($this->app_view_url('approvals')).'" data-apv-link><span>'.esc_html($n?sprintf(/* translators: %d: number of requests */_n('All your approvals in one place · %d waiting','All your approvals in one place · %d waiting',$n,'workforce-one'),$n):__('All your approvals in one place','workforce-one')).'</span><span aria-hidden="true">›</span></a>';
    }

    /** The kinds the inbox can be narrowed to. */
    private function my_approvals_kinds(){
        return ['leave'=>__('Leave','workforce-one'),'overtime'=>__('Overtime','workforce-one'),'correction'=>__('Corrections','workforce-one'),'swap'=>__('Swaps','workforce-one'),'face'=>__('Face reset','workforce-one'),'advance'=>__('Advances','workforce-one'),'letter'=>__('HR letters','workforce-one'),'schedule'=>__('Schedule changes','workforce-one')];
    }

    /** App → My approvals. */
    private function approvals_content(){
        $this->my_approvals_full=true;   // the legacy cards with their details (the menu and Home need only the counts)
        $items=$this->my_approvals_items();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a filter
        $kind=sanitize_key($_GET['apv_kind']??'');
        $kinds=$this->my_approvals_kinds();
        $present=[];foreach($items as $it)$present[$it['tone']]=true;
        $shown=array_values(array_filter($items,function($it)use($kind){return $kind===''||($kind==='late'?$it['path']['overdue']:$it['tone']===$kind);}));
        $first=$this->approvals_first;
        $week=$first?0:$this->services()->approvalReads()->decidedSince((int)get_current_user_id(),gmdate('Y-m-d H:i:s',current_time('timestamp')-7*DAY_IN_SECONDS));
        wp_enqueue_script('workforce-one-approvals');
        $this->leave_files_assets();   // leave attachments (3.31.174): the files on leave cards, only while on
        $this->leave_limits_assets();   // who is away on a leave's days (3.31.226), only while on
        $subs=$this->substitute_app_data($this->current_employee());
        if(!empty($subs['can_set'])){wp_enqueue_style('workforce-one-requests');wp_enqueue_script('workforce-one-sheet');}
        if($first){
            wp_enqueue_script('workforce-one-approvals-overdue');
            $counts=['late'=>0];foreach($items as $it){$counts[$it['tone']]=($counts[$it['tone']]??0)+1;if($it['path']['overdue'])$counts['late']++;}
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- paging
            $older=!empty($_GET['apv_older']);$page=$older?max(1,absint($_GET['apv_page']??1)):1;
            delete_transient('ews_apv_lately_'.(int)get_current_user_id());
            $last=$this->last_decisions($older,$page);
            return $this->render_template('app/approvals-overdue',['subs'=>$subs,'items'=>$shown,'all'=>count($items),'counts'=>$counts,'week'=>$this->last_decisions_week(),'kind'=>$kind,'kinds'=>array_intersect_key($kinds,$present),
                'base_url'=>$this->my_approvals_clean_url('approvals'),'post_url'=>admin_url('admin-post.php'),'notice'=>$this->my_approvals_notice(),'bulk_max'=>20,
                'focus'=>isset($_GET['apv_swap'])?'apv-swap-'.absint($_GET['apv_swap']):'', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
                'last'=>$last]);
        }
        return $this->render_template('app/approvals',['subs'=>$subs,
            'items'=>$shown,'all'=>count($items),'overdue'=>count(array_filter($items,function($it){return $it['path']['overdue'];})),'week'=>$week,
            'kind'=>$kind,'kinds'=>array_intersect_key($kinds,$present),'base_url'=>$this->my_approvals_clean_url('approvals'),'post_url'=>admin_url('admin-post.php'),
            'notice'=>$this->my_approvals_notice(),'bulk_max'=>20,'focus'=>isset($_GET['apv_swap'])?'apv-swap-'.absint($_GET['apv_swap']):'', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
        ]);
    }

    /** Face resets this person decided with no level (kept in their option, not in a table). @return list<array<string,mixed>> */
    private function approvals_face_decisions($uid,$since){
        $me=$this->current_employee();$out=[];
        foreach($this->face_reset_requests() as $eid=>$r){
            $at=(string)($r['handled_at']??'');
            if((int)($r['handled_by']??0)!==(int)$uid || $at==='' || ($since!=='' && $at<$since) || !in_array($r['status']??'',['approved','rejected'],true) || ($me && (int)$me->id===(int)$eid))continue;
            $out[(int)$eid]=['type'=>'face_reset_request','id'=>(int)$eid,'decision'=>(string)$r['status'],'at'=>$at,'by'=>(int)$uid,'for'=>0,'approver'=>0,'request'=>0,'note'=>''];
        }
        // One decided at a level is read with the levels.
        if($out)foreach($this->approval_find_requests(array_map(function($id){return ['face_reset','face_reset_request',$id];},array_keys($out))) as $ar)if((string)$ar->status!=='CANCELLED')unset($out[(int)$ar->entity_id]);
        return array_values($out);
    }

    /**
     * "Your last decisions" (3.31.203): the last five requests this person decided, or, with $older, the last two months in pages. A substitute's
     * decisions for them are here too, with who took them. Only what a decider may still see: never the employee's reason, balance, files or salary.
     * @return array{rows:list<array<string,mixed>>,older:bool,more:bool,all:bool,page:int}
     */
    private function last_decisions($older,$page){
        $uid=(int)get_current_user_id();$me=$this->current_employee();$eid=$me?(int)$me->id:0;
        $cut=WaitingFirst::cutoff(current_time('Y-m-d'));$since=$older?$cut:'';$n=$older?LastDecisions::READ_ALL:LastDecisions::READ;
        $q=$this->services()->decisionQuery();
        $rows=array_merge($q->levels($uid,$eid,$eid && $this->substitutes_enabled()?$q->substituteUsers($eid):[],$since,$n),
            $q->direct($uid,$eid,$this->approvals_closed_notes(),$since,$n),$this->approvals_face_decisions($uid,$since));
        $res=LastDecisions::page(LastDecisions::merge($rows),(bool)$older,(int)$page,$cut);
        return ['rows'=>$this->last_decisions_rows($res['rows'],$uid),'all'=>(bool)$older,'page'=>(int)$page]+$res;
    }

    /** How many requests this person decided in the last 7 days, each once whatever its levels; not their substitutes' decisions. */
    private function last_decisions_week(){
        $uid=(int)get_current_user_id();$me=$this->current_employee();$q=$this->services()->decisionQuery();
        $from=gmdate('Y-m-d H:i:s',current_time('timestamp')-7*DAY_IN_SECONDS);$n=LastDecisions::READ_ALL;
        return count(LastDecisions::merge(array_merge($q->levels($uid,0,[],$from,$n),$q->direct($uid,$me?(int)$me->id:0,$this->approvals_closed_notes(),$from,$n),$this->approvals_face_decisions($uid,$from))));
    }

    /**
     * The texts of these decisions. Each type's requests, the people and the paths are read once for all of them.
     * @param list<array<string,mixed>> $rows @return list<array<string,mixed>>
     */
    private function last_decisions_rows(array $rows,$uid){
        if(!$rows)return [];
        $hub=['leave'=>'leave','leave_cancellation'=>'leave_cancellation','overtime_request'=>'overtime','early_leave'=>'early_leave','schedule_swap'=>'shift_swap','attendance_correction'=>'correction','hr_letter'=>'hr_letter'];
        $flows=['leave'=>'vacation','leave_cancellation'=>'vacation','overtime_request'=>'overtime','schedule_swap'=>'shift_swap','attendance_correction'=>'attendance_correction','hr_letter'=>'hr_letter',
            'salary_advance'=>'salary_advance','schedule_change'=>'schedule_change','face_reset_request'=>'face_reset'];
        $ids=[];foreach($rows as $r)$ids[$r['type']][]=(int)$r['id'];
        $data=[];$faces=null;
        foreach($ids as $type=>$list){
            if($type==='face_reset_request'){$faces=$faces??$this->face_reset_requests();foreach($list as $id)$data[$type][$id]=(object)['employee_id'=>$id,'status'=>(string)($faces[$id]['status']??'')];}
            else $data[$type]=isset($hub[$type])?$this->services()->hubReportQuery()->rows($hub[$type],$list):$this->services()->decisionQuery()->rows($type,$list);
        }
        $emps=[];$users=[];$keys=[];$fors=[];
        foreach($rows as $r){
            $d=$data[$r['type']][$r['id']]??null;
            if($d){$emps[]=(int)($d->employee_id??$d->requester_employee_id??0);if($r['type']==='schedule_swap')$emps[]=(int)$d->target_employee_id;}
            if($r['by']!==(int)$uid)$users[]=(int)$r['by'];
            if($r['for'])$fors[]=(int)$r['for'];
            if(isset($flows[$r['type']]))$keys[]=[$flows[$r['type']],$r['type'],(int)$r['id']];
        }
        $people=$this->people_by_ids(array_values(array_unique(array_filter($emps))));
        $by=$users?$this->people_names_by_user(array_values(array_unique($users))):[];
        $away=$fors?$this->people_brief_by_ids(array_values(array_unique($fors))):[];
        $paths=$keys?$this->approval_paths($keys):[];
        $out=[];
        foreach($rows as $r){
            $d=$data[$r['type']][$r['id']]??null;
            $t=$d?$this->last_decision_text($r['type'],$d,$r['decision'],$people):['tone'=>'leave','icon'=>'file','kind'=>$this->last_decision_kind($r['type']),'line'=>'','status'=>''];
            $emp=$d?($people[(int)($r['decision']==='accepted'||$r['decision']==='declined'?$d->requester_employee_id:($d->employee_id??$d->requester_employee_id??0))]??null):null;
            $path=isset($flows[$r['type']])?($paths[$this->approval_request_key($flows[$r['type']],$r['type'],(int)$r['id'])]??null):null;
            // The path is of the newest round: not shown for an older one, nor for a request decided with no level.
            $path_ok=$path && (int)$r['request']===(int)$path['id'];
            if($path_ok && $r['decision']==='accepted')$path_ok=false;
            $yes=in_array($r['decision'],['approved','accepted'],true);
            $who=$yes && $path && ($path_ok || $r['decision']==='accepted')?LastDecisions::now($path):'';
            if($who==='' && $yes && $r['type']==='attendance_correction' && $d && (string)$d->status==='pending_hr')$who=__('HR','workforce-one');
            $mine=(int)$r['by']===(int)$uid;
            $out[]=['key'=>$r['type'].'-'.(int)$r['id'],'gone'=>!$d,'decision'=>$r['decision'],'at'=>(string)$r['at'],
                'name'=>$emp?((int)$emp->active?(string)$emp->name:sprintf(/* translators: %s: employee name */__('%s (archived)','workforce-one'),(string)$emp->name)):__('Employee','workforce-one'),
                'picture'=>$emp?$this->employee_picture_url($emp):'','now'=>$who,'after'=>$who!==''?'':LastDecisions::after($r['decision'],$t['status'],$path_ok?(string)$path['status']:''),
                'by'=>$mine?'':(string)($by[(int)$r['by']]??__('Your substitute','workforce-one')),
                'for'=>$mine && $r['for'] && (int)$r['approver']===(int)$uid && isset($away[(int)$r['for']])?(string)$away[(int)$r['for']]->name:'',
                'note'=>$r['note']!==''?$r['note']:(!empty($r['own_note'])?trim((string)($d->decision_note??'')):''),'steps'=>$path_ok?$path:null]+$t;
        }
        return $out;
    }

    /** The name of a request type in the last decisions. */
    private function last_decision_kind($type){
        return ['leave'=>__('Leave','workforce-one'),'leave_cancellation'=>__('Leave cancellation','workforce-one'),'overtime_request'=>__('Overtime','workforce-one'),'early_leave'=>__('Early leave','workforce-one'),
            'schedule_swap'=>__('Shift swap','workforce-one'),'attendance_correction'=>__('Attendance correction','workforce-one'),'hr_letter'=>__('HR letter','workforce-one'),'salary_advance'=>__('Salary advance','workforce-one'),
            'schedule_change'=>__('Schedule change','workforce-one'),'face_reset_request'=>__('Face reset','workforce-one')][$type]??__('Request','workforce-one');
    }

    /** What a decided request was: its type, its dates or amount and its status now. @return array{tone:string,icon:string,kind:string,line:string,status:string} */
    private function last_decision_text($type,$d,$decision,array $people){
        $kind=$this->last_decision_kind($type);$status=(string)($d->status??'');$tone='leave';$icon='leave';$line='';
        $days=function($n){$n=(float)$n;return sprintf(/* translators: %s: number of days */_n('%s day','%s days',(int)ceil($n),'workforce-one'),number_format_i18n($n,floor($n)==$n?0:1));};
        switch($type){
            case 'leave':
                $kind=(string)($d->type_name??'')?:$kind;$line=$days($d->requested_days).' · '.$this->approvals_face_range($d->start_date,$d->end_date);
                break;
            case 'leave_cancellation':
                $status='';   // the leave's own columns are of its newest round: only the path of this one says what became of it
                $line=(string)($d->type_name??'').' · '.$this->approvals_face_range($d->start_date,$d->end_date);
                break;
            case 'overtime_request': $tone=$icon='overtime';$line=date_i18n('D j M',strtotime((string)$d->overtime_date)).' · '.$this->duration_label((int)$d->requested_minutes);break;
            case 'early_leave': $icon='logout';$line=date_i18n('D j M',strtotime((string)$d->work_date)).' · '.$this->duration_label((int)$d->leave_minutes);break;
            case 'schedule_swap':
                $tone=$icon='swap';$line=date_i18n('D j M',strtotime((string)$d->work_date));
                $mate=$people[(int)$d->target_employee_id]??null;
                if($mate && !in_array($decision,['accepted','declined'],true))$line.=' · '.sprintf(/* translators: %s: the colleague in the swap */__('with %s','workforce-one'),(string)$mate->name);
                break;
            case 'attendance_correction': $tone='correction';$icon='clock';if($status==='cancelled')$status='withdrawn';$line=date_i18n('D j M',strtotime((string)$d->work_date)).' · '.$this->cx_change_text($d);break;
            case 'hr_letter': $tone='letter';$icon='file';$line=((string)$d->type_key==='other'?__('Other','workforce-one').': '.(string)$d->other_text:(string)$d->type_label).' · '.((string)$d->language==='ar'?__('Arabic','workforce-one'):__('English','workforce-one'));break;
            case 'salary_advance': $tone='advance';$icon='cash';$line=$this->advance_money($d->amount).' · '.sprintf(/* translators: %d: months */_n('Over %d month','Over %d months',(int)$d->instalments,'workforce-one'),(int)$d->instalments);break;
            case 'schedule_change': $tone='schedule';$icon='calendar';$line=$days($d->days).' · '.$this->approvals_face_range($d->first_date,$d->last_date);break;
            case 'face_reset_request': $tone='face';$icon='camera';$line=__('Register the face again','workforce-one');break;
        }
        return ['tone'=>$tone,'icon'=>$icon,'kind'=>$kind,'line'=>$line,'status'=>$status];
    }

    /** The message after a decision taken here (the ones the app does not already show everywhere). */
    private function my_approvals_notice(){
        $sub=$this->substitute_notice();
        if($sub)return ['type'=>$sub['type']==='ok'?'success':'error','text'=>$sub['text']];
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only
        if(isset($_GET['apv_bulk'])){
            $n=absint($_GET['apv_bulk']);$asked=absint($_GET['apv_asked']??$n);
            /* translators: %d: number of requests */
            $msg=sprintf(_n('%d request approved.','%d requests approved.',$n,'workforce-one'),$n);
            if($asked>$n)$msg.=' '.sprintf(/* translators: %d: number of requests */_n('%d could not be approved: open it to see why.','%d could not be approved: open them to see why.',$asked-$n,'workforce-one'),$asked-$n);
            return ['type'=>$asked>$n?'warning':'success','text'=>$msg];
        }
        if(isset($_GET['adv_done']))return ['type'=>'success','text'=>__('The advance was decided.','workforce-one')];
        if(isset($_GET['adv_error']))return ['type'=>'error','text'=>$this->advance_error_text(sanitize_key($_GET['adv_error']))];
        if(isset($_GET['hl_done']))return ['type'=>'success','text'=>__('The letter request was decided.','workforce-one')];
        if(isset($_GET['hl_error']))return ['type'=>'error','text'=>$this->hr_letter_error_text(sanitize_key($_GET['hl_error']))];
        if(isset($_GET['scd_done'])||isset($_GET['scd_error']))return $this->sc_approvals_notice();   // schedule changes (3.31.169)
        if(isset($_GET['leave_rejected']))return ['type'=>'success','text'=>__('The leave request was rejected, and the employee was told.','workforce-one')];
        if(isset($_GET['swap_done'])){
            $done=['accepted'=>__('You accepted: both schedules are updated.','workforce-one'),'awaiting'=>__('You accepted. It now goes to the approver.','workforce-one'),
                'approved'=>__('The swap was approved and both schedules were updated.','workforce-one'),
                'rejected'=>__('Rejected, and they were told.','workforce-one')];
            return ['type'=>'success','text'=>$done[sanitize_key($_GET['swap_done'])]??__('The shift swap was updated.','workforce-one')];
        }
        if(isset($_GET['swap_error'])){
            $code=sanitize_key($_GET['swap_error']);
            $err=['moved'=>__('This request moved to another approval level since you opened the page, so nothing was changed. Open it again to see where it is.','workforce-one'),
                'note'=>__('Write why you reject it, then reject it again.','workforce-one'),
                'not_found'=>__('This swap is no longer waiting: it was withdrawn or already answered.','workforce-one'),
                'expired'=>__('This swap is no longer waiting: it was withdrawn or already answered.','workforce-one'),
                'changed'=>__('The schedule changed after the swap request was created, so it can no longer be accepted.','workforce-one'),
                'past_date'=>__('This day has already passed, so it can no longer be swapped.','workforce-one'),
                'one_per_day_accept'=>$this->swap_notice_text('error','one_per_day_accept'),'busy'=>$this->swap_notice_text('error','busy')];
            return ['type'=>'error','text'=>$err[$code]??__('The shift swap could not be decided. Try again.','workforce-one')];
        }
        // A notification's link to a swap that no longer waits for this person (3.31.124).
        $focus='apv-swap-'.absint($_GET['apv_swap']??0);
        $listed=isset($_GET['apv_swap']) && array_filter($this->my_approvals_items(),function($it)use($focus){return ($it['anchor']??'')===$focus;});
        if(isset($_GET['apv_swap']) && !$listed){
            $emp=$this->current_employee();
            $st=$emp?$this->swap_state_for(absint($_GET['apv_swap']),(int)$emp->id):'other';
            $m=['withdrawn'=>__('This swap request is no longer waiting for your answer: it was withdrawn.','workforce-one'),
                'answered'=>__('This swap request is no longer waiting for your answer: it was already answered.','workforce-one'),
                'past'=>__('This swap request is no longer waiting for your answer: its day has passed.','workforce-one')];
            if(isset($m[$st]))return ['type'=>'warning','text'=>$m[$st]];
        }
        // phpcs:enable
        return null;
    }

    /** A view's address without this page's own filters and results, for "All" and the filter chips. */
    private function my_approvals_clean_url($view){
        return remove_query_arg(['apv_kind','apv_swap','apv_older','apv_page','apv_bulk','apv_asked','req_state','req_done','req_error','lf_done','lf_error','req_kind','req_page','req_older','leave_rejected','swap_done','swap_error','hl_sent','hl_error','hl_done','scd_done','scd_error'],$this->app_view_url($view));
    }

    /** App → My requests. */
    private function requests_content(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        $emp=$this->current_employee();
        // Leave in My requests (3.31.158): ?req_kind=leave lists leave and early leave only, the whole history in pages of 20 (owner).
        $lr=$this->my_requests_leave_on();
        $kind=$lr && $emp && sanitize_key($_GET['req_kind']??'')==='leave'?'leave':''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
        $page=$kind?max(1,absint($_GET['req_page']??1)):1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
        $more_pages=false;
        $wf=null;
        if($emp && $this->requests_waiting_on()){
            $older=$kind==='' && !empty($_GET['req_older']);
            if($older)$page=max(1,absint($_GET['req_page']??1));
            $wf=$this->requests_waiting_items((int)$emp->id,$kind,$older,$page);
            $items=[];$more_pages=$wf['more'];
        }elseif($kind){
            // One more than a page from each, from the start of the page: merged, the page is cut from the newest of both.
            $per=20;$n=$per*$page+1;
            $items=array_merge($this->leave_my_requests((int)$emp->id,$n),$this->early_leave_my_requests((int)$emp->id,$n));
            // Newest first; the same order on every page (ties by key), so nothing repeats or is skipped from one page to the next.
            usort($items,function($a,$b){return strcmp((string)$b['when'],(string)$a['when'])?:(strcmp((string)$a['tone'],(string)$b['tone'])?:((int)$b['id']<=>(int)$a['id']));});
            $more_pages=count($items)>$per*$page;
            $items=array_slice($items,$per*($page-1),$per);
        }else{
        $items=$emp?array_merge($this->leave_my_requests((int)$emp->id),$this->overtime_my_requests((int)$emp->id),$this->early_leave_my_requests((int)$emp->id),$this->cx_my_requests((int)$emp->id),$this->swap_my_requests((int)$emp->id),$this->advance_my_requests((int)$emp->id),$this->hr_letter_my_requests((int)$emp->id),$this->sc_my_requests((int)$emp->id)):[];
        usort($items,function($a,$b){return strcmp((string)$b['when'],(string)$a['when']);});
        $items=array_slice($items,0,40);
        }
        $items=$this->requests_add_paths($items);
        $notice=null;
        if(isset($_GET['adv_sent']))$notice=['type'=>'success','text'=>__('Advance asked. You will be told when it is decided.','workforce-one')];
        elseif(isset($_GET['adv_error']))$notice=['type'=>'error','text'=>$this->advance_error_text(sanitize_key($_GET['adv_error']))];
        elseif(isset($_GET['hl_sent']))$notice=['type'=>'success','text'=>sanitize_key($_GET['hl_sent'])==='issued'?__('Your letter is ready. Download it below.','workforce-one'):__('Letter asked. You will be told when it is decided.','workforce-one')];
        elseif(isset($_GET['hl_error']))$notice=['type'=>'error','text'=>$this->hr_letter_error_text(sanitize_key($_GET['hl_error']))];
        elseif(isset($_GET['swap_sent']))$notice=['type'=>'success','text'=>__('Your shift swap request has been submitted.','workforce-one')];
        elseif(isset($_GET['swap_error']))$notice=['type'=>'error','text'=>$this->swap_notice_text('error',sanitize_key($_GET['swap_error']))];
        elseif(isset($_GET['req_done']))$notice=['type'=>'success','text'=>sanitize_key($_GET['req_done'])==='face'?__('Face reset asked. Your current face is used until it is approved.','workforce-one'):__('Withdrawn. Nobody needs to decide it any more.','workforce-one')];
        elseif(isset($_GET['req_error']))$notice=['type'=>'error','text'=>sanitize_key($_GET['req_error'])==='face'?__('The face reset could not be asked. Register your face first on the Sign In page.','workforce-one'):(sanitize_key($_GET['req_error'])==='done'?__('It was already decided, so it can no longer be withdrawn.','workforce-one'):__('It could not be withdrawn. Try again.','workforce-one'))];
        elseif($this->leave_files_on() && ($lfn=$this->leave_files_notice()))$notice=$lfn;   // leave attachments (3.31.174): a file added or removed
        $new=$this->my_requests_new($emp);
        $this->leave_files_assets();   // leave attachments (3.31.174): the files field and tiles, only while on
        $this->leave_limits_assets();   // the chosen days (3.31.226), only while on
        $base=$this->my_approvals_clean_url('requests');
        $leave=$lr && $emp?['balances'=>array_values((array)($new['types']??[])),'kind'=>$kind,'page'=>$page,'more'=>$more_pages,
            'all_url'=>$base,'leave_url'=>add_query_arg('req_kind','leave',$base),'shown'=>$this->leave_page_shown()]:null;
        if($wf){
            wp_enqueue_script('workforce-one-requests-waiting');
            return $this->render_template('app/requests-waiting',['wf'=>$wf,'post_url'=>admin_url('admin-post.php'),'notice'=>$notice,'filter'=>sanitize_key($_GET['req_state']??''),'base_url'=>$base,
                'new'=>$new,'open_new'=>!empty($_GET['new']),'leave'=>$leave,'cx_balance'=>$new['cx_balance']??null,'today'=>current_time('Y-m-d')]);
        }
        return $this->render_template('app/requests',['items'=>$items,'post_url'=>admin_url('admin-post.php'),'notice'=>$notice,'filter'=>sanitize_key($_GET['req_state']??''),'base_url'=>$kind?add_query_arg('req_kind','leave',$base):$base, // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
            'new'=>$new,'open_new'=>!empty($_GET['new']),'leave'=>$leave,
            'cx_balance'=>$kind===''?($new['cx_balance']??null):null]);   // not in the Leave filter // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Each request's path and the decider's note, for My requests. $times: approval_paths()'s 'at' on each step (waiting first).
     * @param list<array<string,mixed>> $items @return list<array<string,mixed>>
     */
    private function requests_add_paths(array $items,$times=false){
        $paths=$this->approval_paths(array_map(function($it){return $it['approval'];},$items),null,$times);   // one batch, not several queries per request
        foreach($items as &$it){
            [$wk,$et,$eid]=$it['approval'];
            $it['path']=$paths[$this->approval_request_key($wk,$et,$eid)]??($it['path']??null);
            if($it['path'] && !empty($it['path_before']) && (int)$it['path']['id'])$it['path']['steps']=array_merge($it['path_before'],$it['path']['steps']);
            if(($it['note']??'')==='' && $it['path'] && $it['path']['note']!=='')$it['note']=$it['path']['note'];
            elseif(isset($it['cancel']) && $it['path'] && $it['path']['note']!=='' && $it['path']['note']!==$it['note'])$it['note'].=' '.$it['path']['note'];   // a leave's note and the decider's reason (3.31.158)
        }
        unset($it);
        return $items;
    }

    /**
     * My requests, waiting first (3.31.202): the requests of each part of the page. History shows the last two months; the Leave filter and
     * "Show older" show everything, a page at a time (the same merge as the Leave filter's pages), and the waiting and ready ones stay
     * on top of the first page.
     * @return array{waiting:list<array<string,mixed>>,ready:list<array<string,mixed>>,history:list<array<string,mixed>>,older:bool,all:bool,kind:string,page:int,more:bool,any:bool}
     */
    private function requests_waiting_items($id,$kind,$older,$page){
        $today=current_time('Y-m-d');$all=$kind!=='' || $older;$per=$kind!==''?20:WaitingFirst::PER_PAGE;$n=$all?$per*$page+1:0;
        $o=$older?$n:0;   // "Show older" reads as far as its page from every type; the Leave filter from leave and early leave only
        $lim=['leave'=>max(40,$n),'early'=>max(60,$n),'overtime'=>max(60,$o),'correction'=>max(60,$o),'swap'=>max(60,$o),'advance'=>max(20,$o),'letter'=>max(20,$o),'schedule'=>max(40,$o)];
        $this->requests_waiting=true;
        $lists=['leave'=>$this->leave_my_requests($id,$lim['leave']),'early'=>$this->early_leave_my_requests($id,$lim['early'])];
        if($kind==='' || $page===1)$lists+=['overtime'=>$this->overtime_my_requests($id,$lim['overtime']),'correction'=>$this->cx_my_requests($id,$lim['correction']),'swap'=>$this->swap_my_requests($id,$lim['swap']),
            'advance'=>$this->advance_my_requests($id,$lim['advance']),'letter'=>$this->hr_letter_my_requests($id,$lim['letter']),'schedule'=>$this->sc_my_requests($id,$lim['schedule'])];
        $this->requests_waiting=false;
        $full=false;
        foreach($lists as $k=>$l)$full=$full || count($l)>=$lim[$k];
        // Newest first, the same order on every page (ties by key), so nothing repeats or is skipped from one page to the next.
        $sort=function(array $l){usort($l,function($a,$b){return strcmp((string)$b['when'],(string)$a['when'])?:(strcmp((string)$a['tone'],(string)$b['tone'])?:((int)$b['id']<=>(int)$a['id']));});return $l;};
        $items=$sort(array_merge(...array_values($lists)));
        if(!$all){
            $g=WaitingFirst::group($this->requests_add_paths($items,true),$today);
            $g['waiting']=$this->requests_waiting_late($g['waiting']);
            return ['older'=>$g['older'] || $full,'all'=>false,'kind'=>'','page'=>1,'more'=>false,'any'=>(bool)$items]+$g;
        }
        $pool=$kind!==''?$sort(array_merge($lists['leave'],$lists['early'])):$items;
        $cut=array_slice($pool,$per*($page-1),$per);
        if($page>1){   // what the first page showed on top is not shown again
            $shown=[];
            foreach(['leave'=>40,'early'=>60,'overtime'=>60,'correction'=>60,'swap'=>60,'advance'=>20,'letter'=>20,'schedule'=>40] as $k=>$l)
                foreach(array_slice($lists[$k]??[],0,$older || in_array($k,['leave','early'],true)?max($l,$per+1):$l) as $it)if($it['state']==='waiting' || WaitingFirst::isReady($it,$today))$shown[$it['key']]=true;
            $cut=array_values(array_filter($cut,function($it)use($shown){return !isset($shown[$it['key']]);}));
        }
        $res=['older'=>false,'all'=>true,'kind'=>$kind,'page'=>$page,'more'=>count($pool)>$per*$page,'any'=>(bool)$items];
        if($page>1)return $res+['waiting'=>[],'ready'=>[],'history'=>$this->requests_add_paths($cut,true)];   // one still waiting that was not on the first page stays in the list, with its state
        $top=WaitingFirst::group($items,$today,true);
        $g=WaitingFirst::group($cut,$today,true);
        return $res+['waiting'=>$this->requests_waiting_late($this->requests_add_paths($top['waiting'],true)),'ready'=>$this->requests_add_paths($top['ready'],true),'history'=>$this->requests_add_paths($g['history'],true)];
    }

    /**
     * Waiting requests with no level deciding them (early leave, a workflow "Not set yet") are late by the same count as their card in
     * My approvals (my_approvals_legacy_items()): working hours since they were asked for. A swap waiting for the colleague is not.
     * @param list<array<string,mixed>> $items @return list<array<string,mixed>>
     */
    private function requests_waiting_late(array $items){
        $s=$this->approval_settings();$days=$this->working_days();$now=current_time('mysql');
        foreach($items as &$it)if(empty($it['path']) && $it['tone']!=='swap' && ($it['since']??'')!=='')
            $it['late']=\WorkforceOne\Approvals\WorkingHours::between((string)$it['since'],$now,$days,$s['day_start'],$s['day_end'])>=$this->approval_overdue_hours((string)$it['approval'][0]);
        unset($it);
        return $items;
    }

    /**
     * The New request sheet (3.31.105, owner decisions 2026-10-16, mockup docs/mockups/new-request/):
     * the request types this person can ask for, each with a useful line, and what each form needs.
     * Each form posts to its own handler (the same rules and messages as its page) and comes back here.
     * @return array<string,mixed>
     */
    private function my_requests_new($emp){
        if(!$emp)return ['kinds'=>[]];
        wp_enqueue_style('workforce-one-requests');wp_enqueue_script('workforce-one-sheet');wp_enqueue_script('workforce-one-leave');wp_enqueue_script('workforce-one-my-requests');
        $kinds=[];$data=['working_days'=>array_values($this->working_days()),'today'=>current_time('Y-m-d'),'tomorrow'=>gmdate('Y-m-d',strtotime(current_time('Y-m-d').' +1 day'))];
        if($this->leave_limits_on())$data['ll_field']=$this->leave_limits_field();   // the chosen days (3.31.226)
        $types=$this->leave_form_types($emp);
        if($types){
            $line=implode(' · ',array_filter(array_map(function($t){return $t['deducts']&&$t['available']!==''?sprintf(/* translators: 1: days left, 2: leave type */__('%1$s %2$s left','workforce-one'),$t['available'],$t['name']):'';},array_slice($types,0,2))));
            $kinds['leave']=['group'=>'time','label'=>__('Leave','workforce-one'),'line'=>$line,'sheet'=>'wfo-new-leave'];$data['types']=$types;$data['substitute']=$this->substitute_leave_question($emp);
        }
        $early=$this->leave_early_form($emp);
        if($early && $early['max']>0){
            $kinds['early']=['group'=>'time','label'=>__('Early leave','workforce-one'),'line'=>sprintf(/* translators: %s: hours */__('%s h left this month','workforce-one'),\WorkforceOne\Support\Format::hours($early['remaining'])),'sheet'=>'wfo-new-early'];$data['early']=$early;
        }
        if($this->overtime_enabled()){$kinds['overtime']=['group'=>'time','label'=>__('Overtime','workforce-one'),'line'=>__('Before or after work','workforce-one'),'sheet'=>'wfo-ot-sheet'];wp_enqueue_script('workforce-one-overtime');}
        $cx=$this->cx_new_request_sheet($emp);
        if($cx['html']!==''){
            $kinds['correction']=['group'=>'attendance','label'=>__('Attendance correction','workforce-one'),'line'=>$cx['limit']>0?sprintf(/* translators: %d: requests left */_n('%d left this month','%d left this month',max(0,$cx['limit']-$cx['used']),'workforce-one'),max(0,$cx['limit']-$cx['used'])):__('A missing or wrong Sign In or Out','workforce-one'),'sheet'=>'wfo-cx-sheet'];
            $data['cx_html']=$cx['html'];$data['cx_balance']=$cx['balance'];
        }
        $swap=$this->swap_new_choices($emp);
        $kinds['swap']=['group'=>'attendance','label'=>__('Swap with a colleague','workforce-one'),'line'=>$swap['reason']===''?__('An office day for a home day','workforce-one'):($swap['reason']==='department'?__('You are not in a department yet','workforce-one'):($swap['reason']==='days'?__('No office or home days in the next two weeks','workforce-one'):__('Nobody else in your department','workforce-one'))),'sheet'=>'wfo-new-swap','off'=>$swap['reason']!==''];
        $data['swap']=$swap;
        // A salary advance (3.31.109): the limit on the card, or why it cannot be asked now.
        $adv=$this->advance_form($emp);
        if($adv){$kinds['advance']=['group'=>'money','label'=>__('Salary advance','workforce-one'),'line'=>$adv['why']!==''?$adv['why_text']:sprintf(/* translators: 1: limit, 2: most instalments */__('Up to %1$s · back over up to %2$d months','workforce-one'),$adv['limit_text'],$adv['max']),'sheet'=>'wfo-new-advance','off'=>$adv['why']!==''];$data['advance']=$adv;}
        // An HR letter (HL3): the types offered, or nothing while letters are off.
        $hl=$this->hr_letter_form($emp);
        if($hl){$kinds['letter']=['group'=>'money','label'=>__('HR letter','workforce-one'),'line'=>$hl['line'],'sheet'=>'wfo-new-letter'];$data['letter']=$hl;wp_enqueue_script('workforce-one-hr-letters');}
        if($this->face_reset_can_ask((int)$emp->id))$kinds['face']=['group'=>'attendance','label'=>__('Face reset','workforce-one'),'line'=>__('If your face is not recognised','workforce-one'),'sheet'=>'wfo-new-face'];
        elseif($this->face_reset_requested((int)$emp->id))$kinds['face']=['group'=>'attendance','label'=>__('Face reset','workforce-one'),'line'=>__('Already asked, waiting','workforce-one'),'sheet'=>'','off'=>true];
        return ['kinds'=>$kinds]+$data;
    }

    /** My requests → Withdraw (admin-post ews_request_withdraw): a waiting leave, overtime, early leave or correction. */
    public function request_withdraw(){
        if(!is_user_logged_in())wp_die(esc_html__('You must be logged in.','workforce-one'));
        $kind=sanitize_key($_POST['kind']??'');$id=absint($_POST['id']??0);
        check_admin_referer('ews_request_withdraw_'.$kind.'_'.$id);
        // Back to the page the person came from (app_view_url() would build on admin-post.php here).
        $back=wp_get_referer();
        if(!$back || strpos($back,'admin-post.php')!==false)$back=$this->app_home_url();
        $back=add_query_arg('ews_view','requests',remove_query_arg(['req_done','req_error','req_state','leave_cancel_error','leave_cancel_sent'],$back));
        $emp=$this->current_employee();
        if(!$this->my_requests_allowed() || !$emp){wp_safe_redirect(add_query_arg('req_error','access',$back));exit;}
        switch($kind){
            case 'leave': $r=$this->leave_withdraw($id,(int)$emp->id);break;
            case 'leave_cancel': $r=$this->my_requests_leave_on()?$this->leave_cancel_withdraw($id,(int)$emp->id):'access';break;   // 3.31.158
            case 'overtime': $r=$this->overtime_withdraw($id,(int)$emp->id);break;
            case 'early': $r=$this->early_leave_withdraw($id,(int)$emp->id);break;
            case 'correction': $r=$this->corrections_enabled()?$this->cx_withdraw($id,(int)$emp->id):'access';break;
            case 'advance': $r=$this->advances_enabled()?$this->advance_withdraw($id,(int)$emp->id):'access';break;
            case 'letter': $r=$this->hr_letter_withdraw($id,(int)$emp->id);break;
            case 'schedule': $r=$this->sc_withdraw($id,(int)$emp->id);break;   // 3.31.169
            case 'swap': $r=$this->swap_withdraw($id,(int)$emp->id);break;
            default: $r='access';
        }
        wp_safe_redirect(add_query_arg($r===true?['req_done'=>$kind]:['req_error'=>$r],$back));exit;
    }
}
