<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Support\Format;

/**
 * The employee app's Leave page (?ews_view=vacation, with Early Leave) and Overtime page: the
 * employee's forms and history, and the manager's pending lists. Requests, approvals and their
 * rules live in trait-leave.php and trait-overtime.php; results are shown by the layout's pop-up
 * (ux_notice_from_query()). Views: templates/app/leave.php, templates/app/overtime.php; scripts:
 * assets/js/leave.js, assets/js/overtime.js. Behaviour: tests/e2e_leave_view.py.
 */
trait EWS_Leave_View_Trait {

    /** "1 h 30 min" / "2 h" (the same wording as the Overtime form's live counter). */
    private function duration_label($minutes){
        [$h,$m]=Format::split((int)$minutes);
        /* translators: 1: hours, 2: minutes */
        if($m)return sprintf(__('%1$d h %2$d min','workforce-one'),$h,$m);
        /* translators: %d: hours */
        return sprintf(__('%d h','workforce-one'),$h);
    }

    /** Leave rows a manager decides, with the employee and type names. */
    private function leave_view_manager_rows($entity,$where){
        global $wpdb;
        $rt=$wpdb->prefix.'ews_leave_requests';$lt=$wpdb->prefix.'ews_leave_types';
        $select="SELECT r.*,e.name employee_name,lt.name type_name";
        $from="FROM {$rt} r JOIN {$this->employees} e ON e.id=r.employee_id JOIN {$lt} lt ON lt.id=r.leave_type_id";
        $workflow=$this->approval_workflow('vacation');
        if($workflow && (int)$workflow->active===1){
            // Only the requests whose current approval step is assigned to this user.
            $at=$this->approval_tables();
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are the plugin's own, built from $wpdb->prefix; the SQL is fixed text and prepare() fragments built in this function
            return ['mine'=>true,'rows'=>$this->leave_view_rounds($entity,(array)$wpdb->get_results($wpdb->prepare("{$select},ai.step_order,ai.id approval_step {$from} JOIN {$at['requests']} ar ON ar.entity_type=%s AND ar.entity_id=r.id JOIN {$at['instances']} ai ON ai.approval_request_id=ar.id AND ai.status='PENDING' AND ai.approver_wp_user_id=%d WHERE {$where} ORDER BY r.requested_at ASC",$entity,get_current_user_id())))];
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }
        if(!$this->can('ews_manage_settings'))return null;
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the SQL is fixed text and prepare() fragments built in this function
        $rows=(array)$wpdb->get_results("{$select} {$from} WHERE {$where} ORDER BY r.requested_at ASC");
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        // An approval still open from before the workflow was switched off: its level, so the decision is not refused (3.31.122).
        $steps=$rows?$this->approval_shown_steps(array_map(function($r)use($entity){return ['vacation',$entity,(int)$r->id];},$rows)):[];
        foreach($rows as $r)$r->approval_step=$steps[$this->approval_request_key('vacation',$entity,(int)$r->id)]??0;
        return ['mine'=>false,'rows'=>$this->leave_view_rounds($entity,$rows)];
    }

    /** Leave return (3.31.161): each cancellation row carries the change it shows (->round), so a decision never lands on a newer one. */
    private function leave_view_rounds($entity,array $rows){
        if($entity==='leave_cancellation')$this->leave_changes_prime(array_column($rows,'id'));
        if($entity==='leave_cancellation')foreach($rows as $r)$r->round=$this->leave_round_token((int)$r->id);
        return $rows;
    }

    /** Office minimum (3.31.77): what approving each pending request does to the day (->om, or null). */
    private function leave_view_office_minimum($approvals){
        if($approvals)foreach($approvals['rows'] as $r)$r->om=$this->om_leave_impact((int)$r->employee_id,(string)$r->start_date,(string)$r->end_date);
        return $approvals;
    }

    private function vacation_content(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        if(!is_user_logged_in())return $this->login_page();
        $this->ensure_leave_schema();
        global $wpdb;
        $emp=$this->current_employee();$today=current_time('Y-m-d');
        $types=$this->leave_form_types($emp);

        $mine=[];$has_more=false;$show_all=sanitize_key($_GET['leave_history']??'')==='all';
        if($emp){
            $sql="SELECT r.*,lt.name type_name FROM {$wpdb->prefix}ews_leave_requests r JOIN {$wpdb->prefix}ews_leave_types lt ON lt.id=r.leave_type_id WHERE r.employee_id=%d ORDER BY r.requested_at DESC";
            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the SQL is fixed text and prepare() fragments built in this function
            $rows=(array)$wpdb->get_results($wpdb->prepare($sql.($show_all?'':' LIMIT 7'),$emp->id));
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            // One extra row tells whether "View all" has anything more to show.
            if(!$show_all && count($rows)>6){$has_more=true;$rows=array_slice($rows,0,6);}
            foreach($rows as $r){
                $r->can_cancel=$this->leave_cancellation_allowed($r);
                $r->started=$r->status==='Approved' && !empty($r->start_date) && $today>=(string)$r->start_date;
                $r->status_text=$this->status_label($r->status);
                $mine[]=$r;
            }
        }

        $early=$this->leave_early_form($emp);
        $pending_early=null;
        if($this->can('ews_manage_time')){
            $pending_early=(array)$wpdb->get_results($wpdb->prepare("SELECT r.*,e.name employee_name FROM {$wpdb->prefix}ews_early_leave_requests r JOIN %i e ON e.id=r.employee_id WHERE r.status='Pending' ORDER BY r.requested_at ASC",$this->employees));
            foreach($pending_early as $r)$r->duration=$this->duration_label($r->leave_minutes);
        }

        wp_enqueue_script('workforce-one-leave');
        wp_enqueue_style('workforce-one-leave-page');
        // Leave attachments (3.31.174): the files of the requests this person decides, and the field's assets; nothing while off.
        $approvals=$this->leave_limit_rows($this->leave_view_office_minimum($this->leave_view_manager_rows('leave',"r.status='Pending'")));
        $this->leave_limits_assets();   // the most people away (3.31.226): only while on
        if($this->leave_files_on()){
            $this->leave_files_assets();
            if($approvals)foreach($approvals['rows'] as $r)$r->files=$this->leave_files_for_card($r);
        }
        return $this->render_template('app/leave',[
            'emp'=>$emp,'today'=>$today,'types'=>$types,'ll_field'=>$emp?$this->leave_limits_field():null,'mine'=>$mine,'has_more'=>$has_more,'show_all'=>$show_all,'sub_q'=>$emp?$this->substitute_leave_question($emp):null,
            'all_url'=>add_query_arg('leave_history','all',remove_query_arg('leave_history',$this->app_view_url('vacation'))),
            'recent_url'=>remove_query_arg('leave_history',$this->app_view_url('vacation')),
            'request_url'=>$this->app_view_url('vacation'),
            'approvals'=>$approvals,
            'cancellations'=>$this->leave_view_manager_rows('leave_cancellation',"r.status='Approved' AND r.cancellation_status='Pending'"),
            'early'=>$early,'pending_early'=>$pending_early,
            'working_days'=>array_values($this->working_days()),
            'post_url'=>admin_url('admin-post.php'),'empty'=>$this->leave_view_empty_state(),
        ]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /** Leave in My requests (3.31.158): balances, asking to cancel, the leave history; only while My approvals is on. */
    private function my_requests_leave_on(){
        return $this->my_approvals_enabled() && (bool)$this->option('ews_feature_my_requests_leave');
    }

    /** Leave return (3.31.161, docs/tasks/leave-return.md): off by default; off, every leave path is exactly as before. */
    private function leave_return_on(){
        return (bool)$this->option('ews_feature_leave_return');
    }

    /** Company holidays are not leave days (3.31.162, docs/tasks/leave-holidays.md): off by default; off, every leave counts as before. */
    private function leave_holidays_on(){
        return (bool)$this->option('ews_feature_leave_holidays');
    }

    /** The employee's part of Leave return (back at work on any day, more than one change) lives in My requests. */
    private function leave_return_ask_on(){
        return $this->leave_return_on() && $this->my_requests_leave_on();
    }

    /** The Leave page is shown unless leave is in My requests and the page is switched off (3.31.158). */
    private function leave_page_shown(){
        return !$this->my_requests_leave_on() || (bool)$this->option('ews_feature_leave_page');
    }

    /** The view the Leave page's links open: the page itself while shown, else My requests / My approvals / the dashboard. */
    private function leave_page_view($decision=false){
        if($this->leave_page_shown())return 'vacation';
        return \WorkforceOne\Leave\MyRequestsLeave::pageTarget(false,$this->my_requests_allowed(),$this->my_approvals_allowed(),(bool)$decision);
    }

    /**
     * template_redirect: the Leave page's address while the page is switched off (3.31.158) goes to My requests (or My approvals,
     * or the dashboard), with its one-time keys; "View all" becomes the Leave filter. Notification links saved before are covered too.
     */
    public function leave_page_redirect(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- a page address, nothing is changed
        if(is_admin() || !is_user_logged_in() || sanitize_key($_GET['ews_view']??'')!=='vacation' || $this->leave_page_shown())return;
        if(!function_exists('is_singular') || !is_singular())return;
        global $post;
        if(!$post || empty($post->post_content) || !has_shortcode($post->post_content,'employee_app'))return;
        // A leave or early leave waiting for this person's decision: My approvals (the decision notifications link here too).
        $decides=false;
        if($this->my_approvals_allowed()){
            foreach($this->my_approvals_items() as $it){
                if(in_array((string)($it['tone']??''),['leave','early'],true)){$decides=true;break;}
            }
        }
        $to=$this->leave_page_view($decides);
        $url=remove_query_arg(['ews_nid','leave_history']);
        if(isset($_GET['leave_history']) && $to==='requests')$url=add_query_arg('req_kind','leave',$url);
        // phpcs:enable
        wp_safe_redirect(add_query_arg('ews_view',$to,$url));
        exit;
    }

    /**
     * The leave types of the request form, with what is left of each and the first day each allows
     * (the Leave page and the New request sheet of My requests, 3.31.105; of = the year's days, 3.31.158).
     * @return list<array{id:int,name:string,deducts:bool,available:string,of:string,unplanned:bool,after:int,earliest:string}>
     */
    private function leave_form_types($emp){
        global $wpdb;$this->ensure_leave_schema();$today=current_time('Y-m-d');
        $types=[];$lf=$this->leave_files_on();   // leave attachments (3.31.174): each type's rule, only while on
        foreach((array)$wpdb->get_results("SELECT * FROM {$wpdb->prefix}ews_leave_types WHERE active=1 ORDER BY id ASC") as $lt){
            $available=null;
            if($emp){$b=$this->ensure_leave_balance($emp->id,$lt->id);$available=max(0,(float)$b->entitlement-(float)$b->used-(float)$b->pending);}
            $tc=\WorkforceOne\Leave\TypeRules::config($lt);
            $types[]=['id'=>(int)$lt->id,'name'=>(string)$lt->name,'deducts'=>(bool)$lt->deduct_balance,'available'=>$available===null?'':Format::number($available),'of'=>$emp?Format::number((float)$b->entitlement):'',
                'unplanned'=>$tc['kind']==='unplanned','after'=>$tc['after_days'],'earliest'=>\WorkforceOne\Leave\TypeRules::earliestStart($tc,$today)]+($lf?['files'=>$this->leave_file_rule((int)$lt->id)]:[]);
        }
        return $types;
    }

    /** The early leave form's limits for this employee (null without an employee). @return array{max:int,remaining:int,summary:string}|null */
    private function leave_early_form($emp){
        if(!$emp)return null;
        $today=current_time('Y-m-d');
        $monthly=(int)$this->option('ews_early_leave_monthly_minutes');$max=(int)$this->option('ews_early_leave_max_minutes');
        $remaining=max(0,$monthly-$this->early_leave_month_usage($emp->id,substr($today,0,7)));
        return ['max'=>$max,'remaining'=>$remaining,
            /* translators: 1: max hours per request, 2: monthly allowance in hours, 3: remaining hours */
            'summary'=>sprintf(__('Available only on Office workdays · Maximum per request: %1$s hours · Monthly allowance: %2$s hours · Remaining this month: %3$s hours.','workforce-one'),Format::hours($max),Format::hours($monthly),Format::hours($remaining))];
    }

    /** ews_empty_state() for the templates (which cannot call $this). */
    private function leave_view_empty_state(){
        return function($title,$text='',$url='',$label=''){return $this->ews_empty_state($title,$text,$url,$label);};
    }

    private function overtime_content(){
        if(!$this->overtime_enabled())return '<div class="ews-page"><div class="ews-login-error">'.esc_html__('Overtime Requests are currently disabled.','workforce-one').'</div></div>';
        if(!is_user_logged_in())return $this->login_page();
        $this->ensure_overtime_schema();
        global $wpdb;
        $table=$wpdb->prefix.'ews_overtime_requests';
        $emp=$this->current_employee();
        $mine=[];$summary=null;
        if($emp){
            $mine=(array)$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE employee_id=%d ORDER BY requested_at DESC LIMIT 20",$table,(int)$emp->id));
            foreach($mine as $r){$r->duration=$this->duration_label($r->requested_minutes);$r->status_text=$this->status_label($r->status);}
            // The summary card: approved this month, and what is still waiting (any month).
            $month=current_time('Y-m');
            $sum=$wpdb->get_row($wpdb->prepare("SELECT COALESCE(SUM(CASE WHEN status='Approved' AND overtime_date BETWEEN %s AND %s THEN requested_minutes ELSE 0 END),0) approved,
                COALESCE(SUM(CASE WHEN status='Pending' THEN 1 ELSE 0 END),0) waiting,COALESCE(SUM(CASE WHEN status='Pending' THEN requested_minutes ELSE 0 END),0) waiting_minutes,
                COALESCE(SUM(CASE WHEN overtime_date BETWEEN %s AND %s THEN 1 ELSE 0 END),0) month_count
                FROM %i WHERE employee_id=%d",$month.'-01',gmdate('Y-m-t',strtotime($month.'-01')),$month.'-01',gmdate('Y-m-t',strtotime($month.'-01')),$table,(int)$emp->id));
            $summary=['month'=>date_i18n('F',strtotime($month.'-01')),'approved'=>$this->duration_label((int)($sum->approved??0)),'approved_minutes'=>(int)($sum->approved??0),
                'waiting'=>(int)($sum->waiting??0),'waiting_time'=>$this->duration_label((int)($sum->waiting_minutes??0)),'month_count'=>(int)($sum->month_count??0)];
        }
        $approvals=null;
        $workflow=$this->approval_workflow('overtime');
        if($workflow && (int)$workflow->active===1 && \WorkforceOne\Approvals\Workflows::isLevels((string)$workflow->approval_mode)){
            $at=$this->approval_tables();
            $approvals=['mine'=>true,'rows'=>(array)$wpdb->get_results($wpdb->prepare("SELECT r.*,e.name employee_name,ars.step_order,ars.id approval_step FROM %i r INNER JOIN %i e ON e.id=r.employee_id INNER JOIN %i ar ON ar.entity_type='overtime_request' AND ar.entity_id=r.id INNER JOIN %i ars ON ars.approval_request_id=ar.id AND ars.status='PENDING' AND ars.approver_wp_user_id=%d WHERE r.status='Pending' ORDER BY r.requested_at ASC",$table,$this->employees,$at['requests'],$at['instances'],get_current_user_id()))];
        }elseif($this->can('ews_manage_settings')){
            $approvals=['mine'=>false,'rows'=>(array)$wpdb->get_results($wpdb->prepare("SELECT r.*,e.name employee_name FROM %i r INNER JOIN %i e ON e.id=r.employee_id WHERE r.status='Pending' ORDER BY r.requested_at ASC",$table,$this->employees))];
            // An approval still open from before the workflow was switched off: its level (3.31.122).
            $steps=$approvals['rows']?$this->approval_shown_steps(array_map(function($r){return ['overtime','overtime_request',(int)$r->id];},$approvals['rows'])):[];
            foreach($approvals['rows'] as $r)$r->approval_step=$steps[$this->approval_request_key('overtime','overtime_request',(int)$r->id)]??0;
        }
        if($approvals)foreach($approvals['rows'] as $r)$r->duration=$this->duration_label($r->requested_minutes);
        wp_enqueue_script('workforce-one-overtime');
        wp_enqueue_script('workforce-one-sheet');
        wp_enqueue_style('workforce-one-requests');
        return $this->render_template('app/overtime',[
            'emp'=>$emp,'today'=>current_time('Y-m-d'),'tomorrow'=>gmdate('Y-m-d',strtotime(current_time('Y-m-d').' +1 day')),'mine'=>$mine,'summary'=>$summary,'approvals'=>$approvals,
            'request_url'=>$this->app_view_url('overtime'),'post_url'=>admin_url('admin-post.php'),'empty'=>$this->leave_view_empty_state(),
        ]);
    }
}
