<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Leave\LimitRules;
use WorkforceOne\Leave\LimitService;
use WorkforceOne\Leave\TypeRules;

/**
 * The most people away on one day, and closed days (3.31.226, docs/tasks/leave-limit.md; mockup docs/mockups/leave-limit/).
 *
 * Off by default (ews_feature_leave_limits): off, the switch is read from the options WordPress already loaded and nothing else.
 * - The employee's request: a full or closed day stops it; the form shows which day (never who is away, nor a number), and the nearest free period.
 * - HR records a leave: asked first, then allowed, and kept in the Audit Log.
 * - The approver's card: who is away on those days; a leave already sent keeps its place, so nothing stops an approval.
 * Controllers only: the rules are in src/Leave/LimitRules.php, the work in LimitService.php. Behaviour: tests/e2e_leave_limit.py.
 */
trait EWS_Leave_Limits_Trait {

    /** The connection read before the transaction of the leave being saved (LimitService::checkInserted()). */
    private $leave_limit_connection='';

    private function leave_limits_on(){
        $all=wp_load_alloptions();
        // The plan lock too (licensing): this reads the loaded options, past the pre_option filter.
        return !empty($all['ews_feature_leave_limits']) && !$this->license_feature_locked('leave_limits');
    }

    /* ------------------------------------------------------------------ saving a leave */

    /** Just before the transaction that saves a leave. */
    private function leave_limit_begin(){
        if($this->leave_limits_on())$this->leave_limit_connection=$this->services()->leaveLimits()->connection();
    }

    /** The first statement of that transaction: the rules, locked. @return list<array<string,mixed>>|null null = do not save */
    private function leave_limit_lock(){
        $l=$this->services()->leaveLimits()->lockRules();
        if($l['missing'] && !get_transient('ews_leave_limits_missing')){
            set_transient('ews_leave_limits_missing',1,DAY_IN_SECONDS);
            $this->audit('leave_limits_unreadable','settings',0,'The table of the leave limits is missing; requests are not checked against them');
        }
        return $l['ok']?$l['rules']:null;
    }

    /**
     * The end of leave_insert_request(): what is answered and what is kept are the same, also when the connection was lost on the way. That is written once a
     * day, so a site where it always happens (a proxy, read replicas) can be told why. @param int|string $kept @return int|string
     */
    private function leave_limit_settled($id,$emp,$kept){
        $limits=$this->services()->leaveLimits();
        $code=$limits->settle((int)$id,(int)$emp->id,$this->leave_limit_connection,is_int($kept)?'':(string)$kept);
        if($limits->lostConnection())$this->leave_limit_lost=true;
        return $code===''?(int)$id:$code;
    }
    private $leave_limit_lost=false;

    /** After the transaction (an audit row inside it would be rolled back with it). Only where the save itself cannot be held (WholeSave: a site's own database class). */
    private function leave_limit_lost_audit(){
        if(!$this->leave_limit_lost)return;
        $this->leave_limit_lost=false;
        $this->connection_lost_audit();
    }

    /** The days that stop an employee's request, before its files are taken: an error code, or null. */
    private function leave_limit_refusal($emp,$type,$start,$end){
        if(!$this->leave_limits_on())return null;
        $code=$this->services()->leaveLimits()->refusal(LimitService::me($emp,$type),(string)$start,(string)$end);
        return $code!==''?$code:null;
    }

    /** What a refused request says: limit_full_20270112 | limit_closed_20270112_5. */
    private function leave_limit_message($code){
        if(!$this->leave_limits_on() || !preg_match('/^limit_(full|closed)_(\d{4})(\d\d)(\d\d)(?:_(\d{1,9}))?$/',(string)$code,$m) || !checkdate((int)$m[3],(int)$m[4],(int)$m[2]))return __('Please review the leave details and try again.','workforce-one');
        $day="$m[2]-$m[3]-$m[4]";$name=date_i18n('l j F',strtotime($day));
        if($m[1]==='full')return sprintf(/* translators: %s: a day, e.g. Tuesday 12 January */__('%s is full: the most people away on that day has been reached. Choose other days.','workforce-one'),$name);
        $emp=$this->current_employee();
        $rule=$emp?$this->services()->leaveLimits()->closedRule((int)($m[5]??0),(int)($emp->department_id??0),$day):null;
        return $rule?sprintf(/* translators: 1: a day, 2: the reason, 3: the closed days */__('%1$s is closed for leave: %2$s, %3$s. Choose other days.','workforce-one'),$name,$rule['name'],$this->leave_day_range($rule['from'],$rule['to']))
            :sprintf(/* translators: %s: a day */__('%s is closed for leave. Choose other days.','workforce-one'),$name);
    }

    /* ------------------------------------------------------------------ the form: the chosen days */

    /** The placeholder of the leave form. @return array{url:string,nonce:string}|null null while off, and while the subscription pauses new requests: nothing is printed */
    private function leave_limits_field(){
        return $this->leave_limits_on() && $this->license_mode()==='full'?['url'=>admin_url('admin-post.php'),'nonce'=>wp_create_nonce('ews_leave_days')]:null;
    }

    private function leave_limits_assets(){
        if(!$this->leave_limits_on())return;
        $root=plugin_dir_url(dirname(__DIR__).'/employee-schedule-manager.php');
        $ver=defined('EWS_ASSET_VERSION')?EWS_ASSET_VERSION:'1';
        wp_enqueue_style('workforce-one-leave-limits',$root.'assets/css/app-leave-limits.css',['workforce-one'],$ver);
        wp_style_add_data('workforce-one-leave-limits','rtl','replace');
        wp_enqueue_script('workforce-one-leave-limits',$root.'assets/js/leave-limits.js',[],$ver,true);
    }

    /**
     * admin_post_ews_leave_days: the days the signed-in employee chose, a state each. Always about themselves; it writes nothing, and says no name and no
     * number of people. The server decides again on Send.
     */
    public function leave_days_answer(){
        nocache_headers();
        if(!$this->leave_limits_on())wp_send_json(['html'=>'','stop'=>false],404);
        if(!wp_verify_nonce(sanitize_key($_POST['nonce']??''),'ews_leave_days'))wp_send_json(['html'=>'','stop'=>false],403);
        $emp=$this->current_employee();
        if(!$emp)wp_send_json(['html'=>'','stop'=>false],403);
        // So many questions a minute are a script, not a person choosing dates.
        $key='ews_leave_days_'.get_current_user_id().'_'.intdiv(time(),MINUTE_IN_SECONDS);$n=(int)get_transient($key);
        if($n>=30)wp_send_json(['html'=>'','stop'=>false],429);
        set_transient($key,$n+1,2*MINUTE_IN_SECONDS);
        $start=sanitize_text_field(wp_unslash($_POST['start']??''));$end=sanitize_text_field(wp_unslash($_POST['end']??''));
        $type=null;$types=array_filter($this->services()->leaveLimits()->types(),function($t){return (int)$t->active===1;});
        foreach($types as $t)if((int)$t->id===absint($_POST['type']??0))$type=$t;
        $today=current_time('Y-m-d');
        if(!$type || !LimitRules::day($start) || !LimitRules::day($end) || $end<$start || $end>LimitRules::shift($start,365) || $end>LimitRules::shift($today,730))wp_send_json(['html'=>'','stop'=>false]);
        $earliest=TypeRules::earliestStart(TypeRules::config($type),$today);
        $strip=$start<$earliest?null:$this->services()->leaveLimits()->strip(LimitService::me($emp,$type),$start,$end,$earliest);
        if(!$strip)wp_send_json(['html'=>'','stop'=>false]);
        $open=[];
        if($strip['closed'])foreach($types as $t){
            if(TypeRules::config($t)['kind']==='unplanned' || in_array((int)$t->id,$strip['closed']['open'],true))$open[]=(string)$t->name;
        }
        $range=function($a,$b){return $this->leave_day_range($a,$b);};
        // The app's pages are in the site's language; an address of admin-post.php would answer in the language of the person's profile.
        $switched=determine_locale()!==get_locale() && switch_to_locale(get_locale());
        $html=$this->render_template('app/leave-days',['strip'=>$strip,'open'=>$open,'range'=>$range]);
        if($switched)restore_previous_locale();
        wp_send_json(['html'=>$html,'stop'=>$strip['stop']]);
    }

    /* ------------------------------------------------------------------ the approver's card */

    /** Each leave type's kind, read once a page (the cards' own rows do not have it). @var array<int,string>|null */
    private $leave_limit_kinds=null;

    /** What a card keeps for leave_limit_cards(); while off, nothing is added. @return array<string,mixed> */
    private function leave_limit_card($r,$emp){
        if(!$this->leave_limits_on() || !$emp)return [];
        if($this->leave_limit_kinds===null){
            $this->leave_limit_kinds=[];
            foreach($this->services()->leaveLimits()->types() as $t)$this->leave_limit_kinds[(int)$t->id]=(string)$t->kind;
        }
        return ['ll'=>LimitService::me($emp,(object)['id'=>(int)$r->leave_type_id,'kind'=>$this->leave_limit_kinds[(int)$r->leave_type_id]??''])+['start'=>(string)$r->start_date,'end'=>(string)$r->end_date]];
    }

    /**
     * "Away on these days" on the leaves of a page a person may decide, with a few reads for all of them. The block replaces "Others in the department away"
     * (approved leaves only) when it counts the same people, so a card never says two numbers for one thing. @param list<array<string,mixed>> $items @return list<array<string,mixed>>
     */
    private function leave_limit_cards(array $items){
        if(!$this->leave_limits_on())return $items;
        $ask=[];
        foreach($items as $i=>$it)if(!empty($it['ll']))$ask[$i]=$it['ll'];
        $boards=$ask?$this->services()->leaveLimits()->boards($ask):[];
        foreach($ask as $i=>$_){
            unset($items[$i]['ll']);
            if(!isset($boards[$i]))continue;
            $items[$i]['away']=$this->leave_limit_labels($boards[$i]);
            if(empty($boards[$i]['limit']['everyone']))continue;
            $label=__('Others in the department away','workforce-one');
            $items[$i]['facts']=array_values(array_filter((array)($items[$i]['facts']??[]),function($f)use($label){return $f[0]!==$label;}));
            if(isset($items[$i]['face']['signals']))$items[$i]['face']['signals']=array_values(array_filter($items[$i]['face']['signals'],function($s){return $s[0]!=='people';}));
        }
        return $items;
    }

    /** The Leave page's rows this person decides: ->away. */
    private function leave_limit_rows($approvals){
        if(!$approvals || !$this->leave_limits_on())return $approvals;
        $people=$this->people_by_ids(array_map(function($r){return (int)$r->employee_id;},$approvals['rows']));
        $ask=[];
        foreach($approvals['rows'] as $i=>$r){$c=$this->leave_limit_card($r,$people[(int)$r->employee_id]??null);if($c)$ask[$i]=$c['ll'];}
        foreach($ask?$this->services()->leaveLimits()->boards($ask):[] as $i=>$b)$approvals['rows'][$i]->away=$this->leave_limit_labels($b);
        return $approvals;
    }

    /** The names of the departments on the block (a limit gone over besides the shown one). */
    private function leave_limit_labels(array $b){
        $names=$this->people_department_names();
        $who=function($id)use($names){return $id?($names[$id]??__('Department','workforce-one')):__('Whole company','workforce-one');};
        if($b['limit'])$b['limit']['who']=$who($b['limit']['department']);
        foreach($b['others'] as $i=>$o)$b['others'][$i]['who']=$who($o['department']);
        return $b;
    }

    /** For the WhatsApp prompt of one leave: a limit gone over, days closed since, and how many others of the department are away (null: this limit does not say). @return array{over:bool,closed:bool,away:int|null} */
    private function leave_limit_prompt($card){
        $b=empty($card['ll'])?null:($this->services()->leaveLimits()->boards([$card['ll']])[0]??null);
        return ['over'=>$b && ($b['over']||$b['others']),'closed'=>$b && $b['closed'],'away'=>$b && !empty($b['limit']['everyone'])?$b['away']:null];
    }

    /* ------------------------------------------------------------------ HR records a leave */

    /** The leave HR typed waits here while they are asked (the reason is private, so it is not in the address). */
    private function leave_limit_ask_key(){ return 'ews_leave_limit_ask_'.get_current_user_id(); }

    private function leave_limit_ask($emp,$type,array $typed){
        $c=$this->services()->leaveLimits()->concerns(LimitService::me($emp,$type),$typed['start'],$typed['end']);
        if(!$c)$this->leave_admin_redirect(['leave_record_error'=>rawurlencode(__('The days changed while you were saving. Please try again.','workforce-one'))]);
        set_transient($this->leave_limit_ask_key(),$typed+['ask'=>$c,'name'=>(string)$emp->name,'type_name'=>(string)$type->name],10*MINUTE_IN_SECONDS);
        wp_safe_redirect(admin_url('admin.php?page=ews31-leaves&leave_limit_ask=1#ews-ll-ask'));
        exit;
    }

    /** The question on the Leaves page, with what was typed. @return array<string,mixed>|null */
    private function leave_limit_ask_view(){
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows what this person typed themselves
        if(!isset($_GET['leave_limit_ask']) || !$this->leave_limits_on())return null;
        $a=get_transient($this->leave_limit_ask_key());
        if(!is_array($a) || empty($a['ask']))return null;
        $lines=[];$names=$this->people_department_names();
        foreach($a['ask']['days'] as $d){
            $day=date_i18n('D j F Y',strtotime($d['day']));
            if($d['closed']!=='')$lines[]=sprintf(/* translators: 1: a day, 2: the reason */__('%1$s: closed for leave (%2$s)','workforce-one'),$day,$d['closed']);
            foreach($d['over'] as $o)$lines[]=sprintf(/* translators: 1: a day, 2: people away with this leave, 3: the most allowed, 4: department or "Whole company" */__('%1$s: %2$d away, %3$d allowed (%4$s)','workforce-one'),$day,$o['count'],$o['places'],$o['department']?($names[$o['department']]??__('Department','workforce-one')):__('Whole company','workforce-one'));
        }
        return ['lines'=>$lines,'seal'=>$a['ask']['seal']]+$a;
    }

    /** After HR recorded a leave they were asked about: what they said yes to, as it was when it was saved. */
    private function leave_limit_recorded($id,$emp){
        delete_transient($this->leave_limit_ask_key());
        $agreed=$this->services()->leaveLimits()->agreed();
        if(!$agreed)return;
        $days=[];
        foreach($agreed as $d)$days[]=$d['day'].': '.implode(', ',array_merge($d['closed']!==''?['closed ('.$d['closed'].')']:[],array_map(function($o){return $o['count'].' away, '.$o['places'].' allowed';},$d['over'])));
        $self=(int)($emp->wp_user_id??0)===get_current_user_id();
        $this->audit('leave_limit_over','leave_request',(int)$id,$emp->name.($self?' (their own leave)':'').' · recorded over the limit · '.implode(' · ',$days));
    }

    /* ------------------------------------------------------------------ wp-admin > Leaves > Limits and closed days */

    private function leave_limits_tab_url(){ return $this->leave_limits_on()?admin_url('admin.php?page=ews31-leaves&tab=limits'):''; }

    private function leave_limits_go(array $args=[]){
        wp_safe_redirect(add_query_arg($args,admin_url('admin.php?page=ews31-leaves&tab=limits')).(isset($args['ll_edit'])?'#ews-ll-form':''));
        exit;
    }

    /** @return array{departments:array<int,string>,types:array<int,string>,offer:array<int,string>,unplanned:list<string>} offer: the types in use */
    private function leave_limit_choices(){
        $types=[];$free=[];$offer=[];
        foreach($this->services()->leaveLimits()->types() as $t){
            if(TypeRules::config($t)['kind']==='unplanned'){if((int)$t->active)$free[]=(string)$t->name;}
            else{$types[(int)$t->id]=(string)$t->name;if((int)$t->active)$offer[(int)$t->id]=(string)$t->name;}
        }
        return ['departments'=>$this->people_department_names(),'types'=>$types,'offer'=>$offer,'unplanned'=>$free];
    }

    /** @return array<string,mixed> */
    private function leave_limits_view(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- which row to edit, and messages after a redirect
        $l=$this->services()->leaveLimits()->lists();$c=$this->leave_limit_choices();
        $edit=sanitize_text_field(wp_unslash($_GET['ll_edit']??''));$form=null;
        $rows=['limit'=>[],'closed'=>[]];
        foreach($l['rows'] as $r){
            $rule=LimitRules::fromRow($r);$kind=(string)$r->kind==='closed'?'closed':'limit';$dep=(int)$r->department_id;$people=(int)($l['heads'][$dep]??0);
            $rows[$kind][]=['id'=>(int)$r->id,'rev'=>(int)$r->rev,'rule'=>$rule,'name'=>(string)$r->name,'who'=>$dep?($c['departments'][$dep]??null):__('Whole company','workforce-one'),'people'=>$people,
                'amount'=>(int)$r->amount,'unit'=>(string)$r->unit,'action'=>(string)$r->action,'when'=>$rule?$this->leave_limit_when($rule):'',
                'places'=>$rule && $kind==='limit'?LimitRules::places($rule,$people):0,
                'types'=>$rule?array_map(function($t)use($c){return $c['types'][$t]??'#'.$t;},$rule['types']):[]];
            if($edit===(string)(int)$r->id)$form=['kind'=>$kind,'id'=>(int)$r->id,'rev'=>(int)$r->rev,'name'=>(string)$r->name,'department'=>(string)$dep,'amount'=>(string)(int)$r->amount,'unit'=>(string)$r->unit,'over'=>(string)$r->action,
                'period'=>$r->start_on?'dates':'all','start_on'=>(string)$r->start_on,'end_on'=>(string)$r->end_on,'yearly'=>(int)$r->yearly?'1':'','types'=>array_map('intval',array_filter(explode(',',(string)$r->leave_types))),'types_which'=>(string)$r->leave_types!==''?'some':'all'];
        }
        if($edit==='limit'||$edit==='closed')$form=['kind'=>$edit,'id'=>0,'rev'=>0,'name'=>'','department'=>'','amount'=>'','unit'=>'people','over'=>'stop','period'=>'all','start_on'=>'','end_on'=>'','yearly'=>'','types'=>[],'types_which'=>'all'];
        $error=sanitize_key($_GET['ll_error']??'');
        // A refused form comes back as it was typed.
        $typed=$form && $error!==''?get_transient('ews_leave_limit_form_'.get_current_user_id()):null;
        if(is_array($typed) && $typed['kind']===$form['kind'] && (int)$typed['id']===$form['id'])$form=$typed+$form;
        if($form && $form['department']!=='' && (int)$form['department'] && !isset($c['departments'][(int)$form['department']]))$c['departments'][(int)$form['department']]=__('Archived department','workforce-one');
        // The form offers the types in use, and the ones the row already has.
        if($form)$c['offer']+=array_intersect_key($c['types'],array_flip($form['types']));
        $page=admin_url('admin.php?page=ews31-leaves');
        return ['ok'=>$l['ok'],'limits'=>$rows['limit'],'closed'=>$rows['closed'],'form'=>$form,'choices'=>$c,'heads'=>$l['heads'],'post_url'=>admin_url('admin-post.php'),'page_url'=>$page,'tab_url'=>add_query_arg('tab','limits',$page),
            'saved'=>isset($_GET['ll_saved'])?sanitize_key($_GET['ll_saved']):'','error'=>$error!==''?$this->leave_limit_error($error):'',
            'return_tabs'=>$this->leave_return_on(),'holiday_tab'=>$this->leave_holidays_on(),'files_tab'=>$this->leave_files_tab_url()];
        // phpcs:enable
    }

    private function leave_limit_when(array $rule){
        if($rule['start']==='')return __('All year','workforce-one');
        $f=function($d)use($rule){return date_i18n($rule['yearly']?'j F':'j M Y',strtotime($d));};
        if(!$rule['yearly'])return $rule['start']===$rule['end']?$f($rule['start']):$f($rule['start']).' – '.$f($rule['end']);
        return sprintf(/* translators: 1: first day, 2: last day, e.g. 1 March, 31 March */__('%1$s – %2$s, every year','workforce-one'),$f($rule['start']),$f($rule['end']));
    }

    private function leave_limit_error($code){
        $m=['department'=>__('Choose a department or the whole company.','workforce-one'),'amount'=>__('Write how many people may be away: 1 or more, or a share from 1 to 100%.','workforce-one'),
            'dates'=>__('Choose the first and the last day, in that order.','workforce-one'),'long'=>__('Days that come back every year must be shorter than a year.','workforce-one'),
            'name'=>__('Write why the days are closed: people see it.','workforce-one'),'types'=>__('Choose at least one leave type from the list.','workforce-one'),
            'stale'=>__('Someone changed or deleted this meanwhile. The list shows it as it is now; please change it again.','workforce-one'),
            'many'=>__('There are already 100 limits and closed days. Delete one first.','workforce-one')];
        return $m[$code]??__('Could not save. Nothing was changed.','workforce-one');
    }

    private function leave_limits_guard(){
        if(!$this->leave_limits_on() || !$this->can('ews_manage_settings'))wp_die('Access denied','',['response'=>403]);
    }

    /** Add or change one limit or closed days (or make the table again after it was lost). */
    public function admin_leave_limit_save(){
        $this->leave_limits_guard();
        check_admin_referer('ews_leave_limit_save');
        $post=wp_unslash($_POST);
        $service=$this->services()->leaveLimits();
        if(!empty($post['repair']))$this->leave_limits_go($service->ensureSchema()?['ll_saved'=>'repaired']:['ll_error'=>'db']);
        $kind=($post['kind']??'')==='closed'?'closed':'limit';$id=absint($post['id']??0);$rev=absint($post['rev']??0);
        $c=$this->leave_limit_choices();$deps=array_keys($c['departments']);
        // A rule of a department archived since may be kept as it is.
        if($id)foreach($service->lists()['rows'] as $r)if((int)$r->id===$id && (int)$r->department_id)$deps[]=(int)$r->department_id;
        $f=LimitRules::fromPost($kind,$post,$deps,array_keys($c['types']));
        $error=$f['rule']?$service->save($id,$rev,$f['rule'],$c):$f['error'];
        if($error===''){delete_transient('ews_leave_limit_form_'.get_current_user_id());$this->leave_limits_go(['ll_saved'=>'1']);}
        if($f['rule'])$this->leave_limits_go(['ll_error'=>$error]);
        $typed=['kind'=>$kind,'id'=>$id,'rev'=>$rev];   // the copy that was opened: somebody else's change is still noticed
        foreach(['name','department','amount','unit','over','period','start_on','end_on','yearly','types_which'] as $k)$typed[$k]=isset($post[$k]) && is_scalar($post[$k])?sanitize_text_field((string)$post[$k]):'';
        $typed['types']=array_map('absint',is_array($post['types']??null)?$post['types']:[]);
        set_transient('ews_leave_limit_form_'.get_current_user_id(),$typed,10*MINUTE_IN_SECONDS);
        $this->leave_limits_go(['ll_edit'=>$id?:$kind,'ll_error'=>$error]);
    }

    /** The number and what happens over it, changed in the list. */
    public function admin_leave_limits_rows(){
        $this->leave_limits_guard();
        check_admin_referer('ews_leave_limits_rows');
        $rows=[];
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is checked in LimitService::saveRows()
        foreach((array)wp_unslash($_POST['rows']??[]) as $id=>$r)if(is_array($r))$rows[absint($id)]=$r;
        $done=$this->services()->leaveLimits()->saveRows($rows,$this->leave_limit_choices());
        $this->leave_limits_go(($done['error']!==''?['ll_error'=>$done['error']]:[])+($done['saved']?['ll_saved'=>'1']:($done['error']===''?['ll_saved'=>'same']:[])));
    }

    public function admin_leave_limit_delete(){
        $this->leave_limits_guard();
        $id=absint($_POST['id']??0);
        check_admin_referer('ews_leave_limit_delete_'.$id);
        $error=$this->services()->leaveLimits()->delete($id,absint($_POST['rev']??0),$this->leave_limit_choices());
        $this->leave_limits_go($error!==''?['ll_error'=>$error]:['ll_saved'=>'deleted']);
    }

    /* ------------------------------------------------------------------ Feature Configuration */

    /** Checked before anything is saved: turning it on makes the table. @param array<string,mixed> $post @return bool|null null = not in the post */
    private function leave_limits_features_validate(array $post){
        if(!isset($post['leave_limits_present']) || $this->license_feature_locked('leave_limits'))return null;   // locked by the plan: the stored choice stays
        $on=!empty($post['leave_limits_enabled']);
        if($on && !$this->leave_limits_on()){
            if(!$this->services()->leaveLimits()->ensureSchema())$this->features_redirect(['features_error'=>'ll_table']);
            if(!$this->services()->leaveLimits()->steady())$this->features_redirect(['features_error'=>'ll_proxy']);
        }
        return $on;
    }

    /** Saved only when it changed: a save that leaves it off writes nothing. */
    private function leave_limits_features_save($on){
        if($on===null || $on===$this->leave_limits_on() || $this->license_feature_locked('leave_limits'))return;
        update_option('ews_feature_leave_limits',$on?1:0,true);
        $this->audit('leave_limits_feature_update','settings',0,$on?'enabled':'disabled');
    }
}
