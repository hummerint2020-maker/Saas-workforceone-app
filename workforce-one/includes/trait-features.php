<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Settings\FeatureSettings;
use WorkforceOne\Settings\FeatureSections;

/**
 * wp-admin "Feature Configuration": optional features and their settings. Option names are
 * unchanged. Rules: src/Settings/FeatureSettings.php. Behaviour: tests/e2e_features.py.
 */
trait EWS_Features_Trait {

    /** @var array{key:string,json:bool,card:string}|null the section being saved (3.31.184); null = the page's full post */
    private $ews_fs=null;
    /** @var int change requests to HR closed by this save (3.31.185: the page's answer says so) */
    private $ews_fs_closed=0;

    private function features_redirect($args){
        // A section save (3.31.184): an error names its section, as JSON for the page's own save or back to its card.
        if($this->ews_fs!==null&&isset($args['features_error']))$this->features_section_fail((string)$args['features_error'],422,[]);
        wp_safe_redirect(add_query_arg($args,admin_url('admin.php?page=ews31-features')));
        exit;
    }

    /**
     * The Office Minimum section's tab (3.31.154): the company's (0), or a department's own settings; a department without
     * its own starts from a copy of the company's, without the teams' fixed numbers (owner answer 9).
     * @return array{dept:int,own:bool,settings:array<string,mixed>,departments:array<int,array{name:string,own:bool,people:int}>}
     */
    private function features_om_tab(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        $departments=$this->om_admin_departments();
        $dept=absint(wp_unslash($_GET['om_dept']??0));
        if(!isset($departments[$dept]))$dept=0;
        $own=$dept&&!empty($departments[$dept]['own']);
        $settings=$own?$this->om_cfg($dept):$this->om_settings();
        if($dept&&!$own)$settings['teams']=[];
        return ['dept'=>$dept,'own'=>$own,'settings'=>$settings,'departments'=>$departments];
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    public function admin_features(){
        if(!$this->can('ews_manage_settings'))wp_die('Access denied');
        $d=$this->features_page_data();
        // The new layout (3.31.185, off by default): the same cards, cut out of the classic page, in tabs with a Save each.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the admin/features template's own escaped HTML, cut into tabs
        if($this->features_layout()==='tabs'){$html=$this->features_tabs_page($d);if($html!==''){echo $html;return;}}   // '' : the cards could not be cut: the classic page
        $this->print_template('admin/features',$d+['mark'=>static function($k){},'layout_offer'=>$this->features_layout_offer()]);
    }

    /** What the Feature Configuration page shows (both layouts). @return array<string,mixed> */
    private function features_page_data(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        $om_tab=$this->features_om_tab();
        $error=sanitize_key($_GET['features_error']??'');
        return [
            'plan_locked'=>$this->license_features_locked(),   // licensing, phase 5: [] while off
            'branch'=>$this->branch_settings(),'branch_count'=>count($this->branch_locations()),'locations_url'=>admin_url('admin.php?page=ews31-multi-locations'),
            'presence_minutes'=>\WorkforceOne\Settings\FeatureSettings::presenceMinutes($this->option('ews_presence_request_minutes')),
            'on'=>[
                'tasks'=>$this->tasks_enabled(),
                'corrections'=>$this->corrections_enabled(),
                'my_approvals'=>$this->my_approvals_enabled(),
                'requests_waiting_first'=>(bool)(int)$this->option('ews_feature_requests_waiting_first'),
                'approvals_overdue_first'=>(bool)(int)$this->option('ews_feature_approvals_overdue_first'),
                'hub_reports'=>$this->hub_reports_enabled(),'my_requests_leave'=>(bool)$this->option('ews_feature_my_requests_leave'),'leave_return'=>(bool)$this->option('ews_feature_leave_return'),'leave_holidays'=>(bool)$this->option('ews_feature_leave_holidays'),'break_escalation_admin'=>(bool)$this->option('ews_feature_break_escalation_company_admin'),'employee_accounts'=>(bool)$this->option('ews_feature_employee_accounts'),'employee_import'=>(bool)$this->option('ews_feature_employee_import'),'my_requests_cx_balance'=>(bool)$this->option('ews_feature_my_requests_cx_balance'),'leave_page'=>(bool)$this->option('ews_feature_leave_page'),
                'app_api'=>$this->app_api_enabled(),
                'api_refresh_safe'=>$this->api_refresh_safe_enabled(),
                'substitutes'=>$this->substitutes_enabled(),
                'advances'=>$this->advances_enabled(),
                'hr_letters'=>$this->hr_letters_enabled(),
                'occasions'=>$this->occasions_enabled(),
                'health'=>$this->health_enabled(),
                'system_messages'=>$this->system_messages_enabled(),
                'skeleton'=>(bool)(int)$this->option('ews_feature_skeleton'),
                'dark_mode'=>$this->dark_mode_enabled(),
                'insights_pulse'=>$this->insights_pulse_enabled(),
                'attendance_compact'=>$this->attendance_compact_enabled(),
                'attendance_hide_days'=>$this->attendance_hide_days_enabled(),
                'daily_workers'=>$this->dw_enabled(),
                'office_minimum'=>$this->om_enabled(),
                'week_lock'=>$this->week_lock_enabled(),
                'schedule_change'=>(bool)$this->option('ews_feature_schedule_change'),
                'attendance_cards'=>$this->attendance_cards_enabled(),
                'leave_type'=>$this->leave_type_enabled(),
                'presence_qr'=>(bool)(int)$this->option('ews_presence_qr_signin'),
                'presence_verification'=>(bool)(int)$this->option('ews_presence_verification'),
                'breaks'=>$this->break_enabled(),
                'face'=>$this->face_signin_enabled(),
                'recognition'=>(bool)(int)$this->option('ews_feature_recognition'),
                'kudos'=>(bool)(int)$this->option('ews_recognition_allow_kudos'),
                'overtime'=>$this->overtime_enabled(),'overtime_opens'=>(bool)(int)$this->option('ews_overtime_opens_sign_in'),
                'early_leave_office_only'=>(bool)(int)$this->option('ews_early_leave_office_only'),
                'early_leave_self'=>(bool)(int)$this->option('ews_early_leave_self'),
                'confirm_global'=>(bool)(int)$this->option('ews_confirm_global'),
            ],
            'breaks'=>['per_day'=>$this->break_per_day(),'duration'=>$this->break_duration_minutes(),'escalation'=>$this->break_escalation_minutes()],
            'early_leave'=>['max'=>(int)$this->option('ews_early_leave_max_minutes'),'monthly'=>(int)$this->option('ews_early_leave_monthly_minutes')],
            'face'=>$this->face_signin_settings(),
            'evidence'=>$this->evidence_settings(),
            'face_fields'=>FeatureSettings::FACE_FIELDS,
            'detector_sizes'=>FeatureSettings::DETECTOR_SIZES,
            'splash'=>$this->pwa_splash_settings(),
            'offline'=>$this->offline_settings(),'offline_texts'=>\WorkforceOne\Settings\OfflineScreen::TEXTS,'offline_sections'=>\WorkforceOne\Settings\OfflineScreen::SECTIONS,
            'offline_preview'=>add_query_arg('ews_pwa','offline',home_url('/')),
            'offline_mode'=>$this->offline_mode_settings(),'offline_mode_view'=>$this->offline_mode_feature_view(),
            'org'=>$this->org_settings(),'org_url'=>admin_url('admin.php?page=ews31-org-chart'),
            'occasions'=>$this->occasion_admin_data(),
            'att_page_cards'=>$this->attendance_page_cards(),
            'system_messages_url'=>admin_url('admin.php?page=ews31-system-messages'),
            'hr_letters'=>['s'=>$this->hr_letter_settings(),'hr_set'=>(int)($this->approval_settings()['hr_user']??0)>0,'page_url'=>admin_url('admin.php?page=ews31-hr-letters&tab=types'),'workflow_url'=>admin_url('admin.php?page=ews31-approvals')],
            'advance'=>$this->advance_settings(),'advances_url'=>admin_url('admin.php?page=ews31-advances'),
            'health_rate'=>\WorkforceOne\Health\Settings::rate($this->option('ews_health_sample_rate')),'health_retention'=>\WorkforceOne\Health\Settings::retention($this->option('ews_health_retention_days')),'health_url'=>admin_url('admin.php?page=ews31-system-health'),
            'substitute'=>$this->substitute_settings(),'substitutes_url'=>admin_url('admin.php?page=ews31-substitutes'),
            'recognition'=>FeatureSettings::recognition($this->option('ews_recognition_weekly_limit_mode'),$this->option('ews_recognition_weekly_limit')),
            'confirm_labels'=>FeatureSettings::CONFIRM_ACTIONS,
            'confirm'=>FeatureSettings::confirmState($this->option('ews_confirmation_actions')),
            'privacy_html'=>$this->privacy_settings_section(),
            'planner'=>$this->sp_features_view(),   // schedule planner (3.31.170)
            'ai'=>$this->ai_features_view(),   // AI on reports (3.31.172)
            'leave_files'=>$this->leave_files_features_view(),   // Leave attachments (3.31.174)
            'announcements'=>$this->announce_features_view(),   // Announcements (3.31.205)
            'journey'=>$this->journey_features_view(),   // Employee journey (3.31.222)
            'office_days'=>$this->office_days_on(),   // the office days report (3.31.220)
            'leave_limits'=>['on'=>$this->leave_limits_on(),'url'=>$this->leave_limits_tab_url()],   // the most people away, and closed days (3.31.226)
            'whatsapp'=>$this->whatsapp_features_view(),   // WhatsApp notifications (3.31.178)
            'office_minimum'=>$om_tab['settings'],'om_teams'=>$this->om_admin_teams($om_tab['dept']),'om_managers'=>$this->om_admin_managers($om_tab['dept']),'om_statuses'=>$this->schedule_type_names(true),
            'om_departments'=>$om_tab['departments'],'om_dept'=>$om_tab['dept'],'om_dept_own'=>$om_tab['own'],
            'ramadan'=>$this->ramadan_features_view(),   // Ramadan working hours (3.31.186)
            'week_lock'=>$this->week_lock_settings(),'week_lock_next'=>$this->week_lock_next(),'timezone'=>wp_timezone_string(),'week_lock_can'=>$this->week_lock_can_override(),
            // Change requests to HR (3.31.169): the waiting ones are counted only while it is on (no query while off).
            'sc'=>$this->sc_admin_view(),
            'roles_url'=>admin_url('admin.php?page=ews31-roles'),
            'weekday_names'=>$this->working_day_names(),'working_days'=>$this->working_days(),
            'saved'=>isset($_GET['features_saved']),
            'error'=>$error!==''?FeatureSettings::errorMessage($error):null,
            'post_url'=>admin_url('admin-post.php'),
            'opens'=>static function($slug){   // the page is registered for this person (WordPress registers it only when they may open it)
                return function_exists('get_plugin_page_hookname')&&isset($GLOBALS['_registered_pages'][get_plugin_page_hookname((string)$slug,'ews31')]);
            },
        ];
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    // ------------------------------------------------------------------ the new layout (3.31.185, docs/tasks/features-page-ui.md)

    /** 'tabs' (the new layout, switched on) or 'classic' (default). */
    private function features_layout(){
        return (int)$this->option('ews_feature_features_tabs')===1?'tabs':'classic';
    }

    /** The one-line offer above the classic page (owner, 2026-12-11). */
    private function features_layout_offer(){
        return '<div class="notice notice-info wfo-layout-offer"><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><p>'
            .esc_html__('A new layout of this page is ready: tabs, search and a Save per section.','workforce-one')
            .' <input type="hidden" name="action" value="ews31_features_layout"><input type="hidden" name="to" value="tabs"><input type="hidden" name="_wfo_layout_nonce" value="'.esc_attr(wp_create_nonce('ews_features_layout')).'">'
            .'<button type="submit" class="button button-primary">'.esc_html__('Switch to it','workforce-one').'</button></p></form></div>';
    }

    /** Switches the page's layout for the site (anyone with Settings permission; Audit Log). */
    public function features_layout_handler(){
        if(!$this->can('ews_manage_settings'))wp_die('Access denied');
        // Its own field name: the page's other forms carry _wpnonce (and scripts read the first one on the page).
        check_admin_referer('ews_features_layout','_wfo_layout_nonce');
        $to=sanitize_key(wp_unslash($_POST['to']??''))==='tabs'?'tabs':'classic';
        if($this->features_layout()!==$to){
            update_option('ews_feature_features_tabs',$to==='tabs'?1:0,false);
            $this->audit('features_layout_update','settings',0,'layout='.$to);
        }
        wp_safe_redirect(admin_url('admin.php?page=ews31-features'));
        exit;
    }

    /**
     * The new layout: the classic template rendered once, cut into its cards at their markers, then laid out in tabs with a form each.
     * @param array<string,mixed> $d features_page_data() @return string '' when the cards could not be cut (the classic page is shown)
     */
    private function features_tabs_page(array $d){
        $cuts=[];
        $mark=function($k)use(&$cuts){$cuts[]=[(string)$k,(int)ob_get_length()];};
        $d['privacy_html']=$this->privacy_settings_section('privacy');
        $html=$this->render_template('admin/features',$d+['mark'=>$mark,'layout_offer'=>'']);
        $chunks=[];
        for($i=0,$n=count($cuts);$i<$n-1;$i++){[$k,$at]=$cuts[$i];if($k!=='')$chunks[$k]=substr($html,$at,$cuts[$i+1][1]-$at);}
        $sections=FeatureSections::all();
        foreach(array_merge(array_keys($sections),['gemini','vacation']) as $k)if($k!=='schedule_change'&&$k!=='uninstall'&&!isset($chunks[$k]))return '';
        $chunks['uninstall']=$this->privacy_settings_section('uninstall');
        $states=$this->features_states($d);
        $can=[];$revs=[];
        foreach($sections as $k=>$sec){$can[$k]=$this->features_section_can((string)$sec['cap']);$revs[$k]=$this->features_rev($k);}
        $req=$_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which card to show after a save; nothing is changed
        $at=sanitize_key(wp_unslash($req['section']??''));
        $confirm=sanitize_key(wp_unslash($req['features_confirm']??''));
        return $this->render_template('admin/features-tabs',[
            'chunks'=>$chunks,'sections'=>$sections,'states'=>$states,'counts'=>FeatureSections::tabCounts($states),'can'=>$can,'revs'=>$revs,
            'saved'=>isset($req['features_saved'])?$at:'','saved_page'=>isset($req['features_saved'])&&$at==='',
            // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- FeatureSettings::errorMessage's texts, in the .po
            'error'=>$d['error']!==null?translate((string)$d['error'],'workforce-one'):null,'error_section'=>$at,
            'confirm'=>$confirm!==''&&isset($sections[$confirm])?['section'=>$confirm,'closed'=>$confirm==='uninstall'
                ?[['section'=>'uninstall','label'=>'','text'=>translate(FeatureSettings::errorMessage('uninstall_confirm'),'workforce-one')]]   // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- in the .po
                :$this->features_closed_texts($this->features_section_dependents_list($confirm,[]))]:null,
            'post_url'=>$d['post_url'],'refresh_url'=>add_query_arg($d['om_dept']?['page'=>'ews31-features','om_dept'=>$d['om_dept']]:['page'=>'ews31-features'],admin_url('admin.php')),
            'om_dept'=>$d['om_dept'],
        ]);
    }

    /**
     * Each section's switch (null: it has none, not counted) and what needs attention: the warnings the page already prints.
     * @param array<string,mixed> $d @return array<string,array{on:?bool,attention:list<string>}>
     */
    private function features_states(array $d){
        $on=$d['on'];$wa=$d['whatsapp'];$ai=$d['ai'];$lf=$d['leave_files'];$pl=$d['planner'];$ov=$d['offline_mode_view'];
        $st=function($v,array $attn=[]){return ['on'=>$v===null?null:(bool)$v,'attention'=>array_values(array_filter($attn))];};
        $wa_status=(string)($wa['health']['status']??'');
        return [
            'tasks'=>$st($on['tasks']),'corrections'=>$st($on['corrections']),'attendance_cards'=>$st($on['attendance_cards']),'leave_type'=>$st($on['leave_type']),
            'att_page_cards'=>$st(null),'attendance_compact'=>$st($on['attendance_compact']),'attendance_hide_days'=>$st($on['attendance_hide_days']),'requests_waiting_first'=>$st($on['requests_waiting_first'],[$on['requests_waiting_first']&&!$on['my_approvals']?__('My requests, waiting first: My approvals is off','workforce-one'):'']),'approvals_overdue_first'=>$st($on['approvals_overdue_first'],[$on['approvals_overdue_first']&&!$on['my_approvals']?__('My approvals, overdue first: My approvals is off','workforce-one'):'']),'my_approvals'=>$st($on['my_approvals']),'hub_reports'=>$st($on['hub_reports']),'advances'=>$st($on['advances']),
            'hr_letters'=>$st($on['hr_letters'],[$on['hr_letters']&&!$d['hr_letters']['hr_set']?__('HR letters: HR is not set in Approval Workflows','workforce-one'):'',
                $on['hr_letters']&&!$on['my_approvals']?__('HR letters: My approvals is off','workforce-one'):'']),
            'occasions'=>$st($on['occasions'],[!empty($d['occasions']['ended'])?__('Occasions: the occasion has ended','workforce-one'):'']),
            'app_api'=>$st($on['app_api']),'health'=>$st($on['health']),'skeleton'=>$st($on['skeleton']),'dark_mode'=>$st($on['dark_mode']),'insights_pulse'=>$st($on['insights_pulse']),'system_messages'=>$st($on['system_messages']),
            'substitutes'=>$st($on['substitutes']),'signin_attempts'=>$st(!empty($d['evidence']['attempts'])),
            'office_minimum'=>$st($on['office_minimum'],[!empty($d['office_minimum']['mgr'])&&(int)$d['office_minimum']['mgr_min']>count($d['om_managers'])?__('Office minimum: more managers asked for than there are','workforce-one'):'']),
            'ai_reports'=>$st(!empty($ai['reports'])||!empty($ai['summary']),[$ai['key']!=='set'&&((!empty($ai['reports'])&&$ai['provider']==='gemini')||!empty($ai['summary']))?__('AI on reports: it needs a Gemini key that works','workforce-one'):'']),
            'leave_files'=>$st(!empty($lf['on']),[!empty($lf['on'])&&!empty($lf['exposed'])?__('Leave attachments: private files can be opened by a direct link','workforce-one'):'']),
            'announcements'=>$st(!empty($d['announcements']['on']),[!empty($d['announcements']['on'])&&!empty($d['announcements']['exposed'])?__('Announcements: private files can be opened by a direct link','workforce-one'):'']),
            'journey'=>$st(!empty($d['journey']['on'])),'office_days'=>$st(!empty($d['office_days'])),'leave_limits'=>$st(!empty($d['leave_limits']['on'])),
            'whatsapp'=>$st(!empty($wa['on']),[!empty($wa['on'])&&$wa_status!==''&&$wa_status!=='ACTIVE'?__('WhatsApp: the number is not connected','workforce-one'):'']),
            'schedule_planner'=>$st(!empty($pl['on']),[!empty($pl['on'])&&empty($pl['types_ok'])?__('Schedule planner: it needs an active Office and WFH schedule type','workforce-one'):'']),
            'week_lock'=>$st($on['week_lock']),
            'ramadan'=>$st(!empty($d['ramadan']['on']),[!empty($d['ramadan']['review'])?__('Ramadan: review the dates','workforce-one'):'',
                !empty($d['ramadan']['on'])&&empty($d['ramadan']['any_times'])?__('Ramadan: no shift has Ramadan times yet','workforce-one'):'']),
            'schedule_change'=>$st($on['schedule_change'],[$on['schedule_change']&&!$on['my_approvals']?__('Change requests to HR: My approvals is off','workforce-one'):'']),
            'daily_workers'=>$st($on['daily_workers']),'presence'=>$st($on['presence_qr']||$on['presence_verification']),'breaks'=>$st($on['breaks']),
            'early_leave'=>$st(null),'face'=>$st($on['face']),'offline_screen'=>$st(!empty($d['offline']['enabled'])),
            'offline_mode'=>$st(!empty($d['offline_mode']['enabled']),[!empty($ov['stopped'])?__('Offline mode stopped: it needs the Offline Screen and Attendance Corrections','workforce-one'):'']),
            'org_chart'=>$st(!empty($d['org']['enabled'])),'splash'=>$st(!empty($d['splash']['enabled'])),'recognition'=>$st($on['recognition']),
            'branches'=>$st(null),'overtime'=>$st($on['overtime']),'confirm'=>$st($on['confirm_global']),'privacy'=>$st(null),'uninstall'=>$st(null),
        ];
    }

    public function features_save_handler(){
        // One section (3.31.184, docs/tasks/features-safety.md): only its fields are read, checked and saved.
        $section=sanitize_key(wp_unslash($_POST['section']??''));
        if($section!==''){$this->features_save_section($section);return;}
        if(!$this->can('ews_manage_settings'))wp_die('Access denied');
        check_admin_referer('ews_features_save');
        $this->features_save_run(wp_unslash($_POST),'');
    }

    /**
     * Checks then saves. $key '': the page's full post, every section as before; a section key: the post holds only that section's
     * fields (FeatureSections::strip), so the sections guarded by their own fields skip themselves, and the others are gated here.
     * @param array<string,mixed> $post
     */
    private function features_save_run(array $post,$key){
        $flag=function($key)use($post){return !empty($post[$key]);};
        $in=function($section)use($key){return $key===''||$key===$section;};

        // Validate everything before saving anything.
        $om=null;
        $om_dept=0;
        if(isset($post['office_minimum_present'])&&$in('office_minimum')){
            // A department's tab (3.31.154) saves that department's settings only; the company's stay as they are.
            $om_dept=isset($post['om_dept_present'])?absint($post['om_dept']??0):0;
            // A department tab whose department is gone (archived meanwhile): never saved as the company's (review 4).
            if(isset($post['om_dept_present'])&&!isset($this->people_department_names()[$om_dept]))$this->features_redirect(['features_error'=>'om_dept']);
            [$om,$om_error]=$om_dept
                ?\WorkforceOne\Settings\OfficeMinimumSettings::departmentFromPost($post,$this->schedule_type_names(true),get_option('ews_office_minimum',[]),$om_dept)
                :\WorkforceOne\Settings\OfficeMinimumSettings::fromPost($post,$this->schedule_type_names(true),get_option('ews_office_minimum',[]));
            if($om_error!=='')$this->features_redirect(['features_error'=>'om_'.$om_error]+($om_dept?['om_dept'=>$om_dept]:[]));
        }
        $wl=null;$sc=null;
        $sc_was=$this->sc_enabled();
        // Only someone who may edit a final week may move the cutoff or switch the lock off, or a week could be reopened unaudited.
        $wl_ok=isset($post['week_lock_present'])&&$in('week_lock')&&$this->week_lock_can_override();
        if($wl_ok){
            [$wl,$wl_error]=\WorkforceOne\Settings\WeekLockSettings::fromPost($post,get_option('ews_week_lock',[]));
            if($wl_error!=='')$this->features_redirect(['features_error'=>'wl_'.$wl_error]);
        }
        // Change requests to HR (3.31.169), in the same card and by the same people; saved on its own as its own section (3.31.184).
        if(($key===''?$wl_ok:$key==='schedule_change'&&$this->week_lock_can_override())&&isset($post['sc_present'])){
            [$sc,$sc_error]=$this->sc_settings_from_post($post);
            // Off and staying off: a field left wrong in the block does not stop the rest of the page (and is not saved).
            if($sc_error!==''&&!$flag('sc_enabled')&&!$this->option('ews_feature_schedule_change'))$sc=null;
            elseif($sc_error!=='')$this->features_redirect(['features_error'=>'sc_'.$sc_error]);
            $apv=isset($post['my_approvals_present'])?$flag('my_approvals_enabled'):$this->my_approvals_enabled();
            // Only switching it on needs My approvals; switching My approvals off later closes the waiting requests (below).
            if($flag('sc_enabled')&&!$this->option('ews_feature_schedule_change')&&!$apv)$this->features_redirect(['features_error'=>'sc_my_approvals']);
        }
        $occ=$this->occasions_validate($post);   // Occasions (3.31.145)
        $sp=$this->sp_features_validate($post);   // Schedule planner (3.31.170)
        $ai=$this->ai_features_validate($post);   // AI on reports (3.31.172)
        [$early,$error]=FeatureSettings::earlyLeave($post['early_leave_max']??120,$post['early_leave_monthly']??240);
        if($error&&$in('early_leave'))$this->features_redirect(['features_error'=>$error]);
        // Ramadan working hours (3.31.186): only a post that carries its card (null otherwise: nothing read, nothing written). Checked
        // before the checks below that make tables or ask another site (review: a refused date must not come after them).
        $rm=$in('ramadan')?$this->ramadan_features_validate($post):null;
        // Leave attachments (3.31.174), checked last: turning it on asks the site about private files and makes its table.
        $lf=$this->leave_files_features_validate($post);
        $an=$this->announce_features_validate($post);   // Announcements (3.31.205): turning it on makes its tables
        $jr=$this->journey_features_validate($post);   // Employee journey (3.31.222): the same
        $ll=$this->leave_limits_features_validate($post);   // the most people away: turning it on makes its table (3.31.226)
        $od=$this->office_days_features_validate($post);   // the office days report: turning it on makes the tables of its saved results (3.31.221)
        // WhatsApp (3.31.178), checked after everything else: turning it on asks Unlimited Messaging whether the number works.
        $wa=$this->whatsapp_features_validate($post);
        // Offline mode (3.31.183): turning it on needs the Offline screen and Attendance Corrections, and makes its tables.
        $om_off=$this->offline_mode_features_validate($post);
        // A section save asks about what goes off with it only once its values are valid (3.31.185: a post that is refused for a wrong
        // value is not asked to confirm first). Nothing has been written yet.
        if($key!=='')$this->features_section_dependents($key,$post);
        // "Delete all data when the plugin is deleted" (owner, 2026-12-11): a site administrator only (someone else's save leaves it as
        // it is, the full post too), and switching it on is confirmed. Asked here, before anything is written.
        $del_can=current_user_can('manage_options');
        $del_write=$del_can&&($key===''||$key==='uninstall');
        $del_was=(int)get_option('ews_delete_data_on_uninstall',0)===1;
        $del_on=$del_write?!empty($post['delete_data_on_uninstall']):$del_was;
        if($del_on&&!$del_was&&(string)($post['delete_data_confirm']??'')!=='1'&&!($key==='uninstall'&&(string)($post['confirm_dependents']??'')==='1')){
            if($key==='uninstall')$this->features_section_fail('uninstall_confirm',409,['closed'=>[],'title'=>__('Delete all data when the plugin is deleted?','workforce-one'),'ok'=>__('Yes, turn it on','workforce-one')]);
            $this->features_redirect(['features_error'=>'uninstall_confirm']);
        }

        $splash_post=is_array($post['pwa_splash']??null)?$post['pwa_splash']:[];
        foreach(['title','subtitle'] as $k)$splash_post[$k]=sanitize_text_field($splash_post[$k]??'');
        $splash=FeatureSettings::splash($splash_post);
        $splash['logo']=esc_url_raw($splash['logo']);
        $breaks=FeatureSettings::breaks($post['breaks_per_day']??3,$post['break_duration']??30,$post['break_escalation']??45);
        $recognition=FeatureSettings::recognition(sanitize_key($post['recognition_weekly_limit_mode']??'limited'),$post['recognition_weekly_limit']??5);

        // The sections with no guard field of their own are written only by the full post or their own section (3.31.184).
        if($in('splash'))update_option('ews_pwa_splash_settings',$splash,false);
        if($in('presence')){
            update_option('ews_presence_qr_signin',$flag('presence_qr_signin')?1:0,false);
            update_option('ews_presence_verification',$flag('presence_verification')?1:0,false);
        }
        // A form without the field (an older page) keeps the saved time.
        if(isset($post['presence_request_minutes']))update_option('ews_presence_request_minutes',FeatureSettings::presenceMinutes($post['presence_request_minutes']),false);
        if($in('privacy'))$this->privacy_settings_save($key===''?null:$post,$key===''&&$del_can?['privacy','uninstall']:['privacy']);
        if($key==='uninstall')$this->privacy_settings_save($post,['uninstall']);   // its own card, a site administrator only (3.31.185)
        if($del_write&&$del_on!==$del_was)$this->audit('uninstall_delete_data_update','settings',0,$del_on?'on':'off');
        if($in('recognition')){
            update_option('ews_feature_recognition',$flag('recognition_enabled'),false);
            update_option('ews_recognition_allow_kudos',$flag('recognition_allow_kudos'),false);
            update_option('ews_recognition_weekly_limit_mode',$recognition['mode'],false);
            update_option('ews_recognition_weekly_limit',$recognition['limit'],false);
        }
        if($in('tasks'))update_option('ews_feature_tasks',$flag('tasks_enabled'),false);
        // A form without the field (an older page) keeps the saved state.
        if(isset($post['corrections_present']))update_option('ews_feature_corrections',$flag('corrections_enabled')?1:0,false);
        // My approvals and My requests (3.31.103).
        if(isset($post['my_approvals_present']))update_option('ews_feature_my_approvals',$flag('my_approvals_enabled')?1:0,false);
        // My requests, waiting first (3.31.202): the option itself, not whether it is in effect (My approvals may be off).
        if(isset($post['requests_waiting_first_present'])&&(bool)(int)$this->option('ews_feature_requests_waiting_first')!==$flag('requests_waiting_first_enabled')){
            update_option('ews_feature_requests_waiting_first',$flag('requests_waiting_first_enabled')?1:0,false);
            $this->audit('requests_waiting_first_feature_update','settings',0,$flag('requests_waiting_first_enabled')?'enabled':'disabled');
        }
        // My approvals, overdue first (3.31.203): the option itself, as above.
        if(isset($post['approvals_overdue_first_present'])&&(bool)(int)$this->option('ews_feature_approvals_overdue_first')!==$flag('approvals_overdue_first_enabled')){
            update_option('ews_feature_approvals_overdue_first',$flag('approvals_overdue_first_enabled')?1:0,false);
            $this->audit('approvals_overdue_first_feature_update','settings',0,$flag('approvals_overdue_first_enabled')?'enabled':'disabled');
        }
        // Leave in My requests (3.31.158): the Leave page can be hidden only while leave is in My requests, so asking to cancel never disappears.
        if(isset($post['my_requests_leave_present'])){
            $mrl=$flag('my_requests_leave_enabled');$page=$mrl?$flag('leave_page_enabled'):true;
            if((bool)$this->option('ews_feature_my_requests_leave')!==$mrl){update_option('ews_feature_my_requests_leave',$mrl?1:0,false);$this->audit('my_requests_leave_feature_update','settings',0,$mrl?'enabled':'disabled');}
            if((bool)$this->option('ews_feature_leave_page')!==$page){update_option('ews_feature_leave_page',$page?1:0,false);$this->audit('leave_page_feature_update','settings',0,$page?'shown':'hidden');}
        }
        // Leave return (3.31.161, docs/tasks/leave-return.md): written and audited only when it changes.
        if(isset($post['leave_return_present'])&&(bool)$this->option('ews_feature_leave_return')!==$flag('leave_return_enabled')){
            update_option('ews_feature_leave_return',$flag('leave_return_enabled')?1:0,false);
            $this->audit('leave_return_feature_update','settings',0,$flag('leave_return_enabled')?'enabled':'disabled');
        }
        // Company holidays are not leave days (3.31.162, docs/tasks/leave-holidays.md): written and audited only when it changes.
        if(isset($post['leave_holidays_present'])&&(bool)$this->option('ews_feature_leave_holidays')!==$flag('leave_holidays_enabled')){
            update_option('ews_feature_leave_holidays',$flag('leave_holidays_enabled')?1:0,false);
            $this->audit('leave_holidays_feature_update','settings',0,$flag('leave_holidays_enabled')?'enabled':'disabled');
        }
        // Long-break alerts reach the company admin (3.31.199, docs/tasks/employee-accounts.md §2b): written and audited only when it changes.
        if(isset($post['break_escalation_admin_present'])&&(bool)$this->option('ews_feature_break_escalation_company_admin')!==$flag('break_escalation_admin_enabled')){
            update_option('ews_feature_break_escalation_company_admin',$flag('break_escalation_admin_enabled')?1:0,false);
            // On a hosted site only the operator may change it (the lockdown keeps the old value): audited only when it really changed.
            if((bool)get_option('ews_feature_break_escalation_company_admin')===$flag('break_escalation_admin_enabled'))$this->audit('break_escalation_admin_feature_update','settings',0,$flag('break_escalation_admin_enabled')?'enabled':'disabled');
        }
        // Employee accounts by invitation (3.31.200, docs/tasks/employee-accounts.md §2a): written and audited only when it changes.
        if(isset($post['employee_accounts_present'])&&(bool)$this->option('ews_feature_employee_accounts')!==$flag('employee_accounts_enabled')){
            update_option('ews_feature_employee_accounts',$flag('employee_accounts_enabled')?1:0,false);
            $this->audit('employee_accounts_feature_update','settings',0,$flag('employee_accounts_enabled')?'enabled':'disabled');
        }
        // Adding employees from a file (3.32.7, docs/tasks/employee-import.md): written and audited only when it changes.
        if(isset($post['employee_import_present'])&&(bool)$this->option('ews_feature_employee_import')!==$flag('employee_import_enabled')){
            update_option('ews_feature_employee_import',$flag('employee_import_enabled')?1:0,false);
            $this->audit('employee_import_feature_update','settings',0,$flag('employee_import_enabled')?'enabled':'disabled');
        }
        // Corrections balance in My requests (3.31.163): written and audited only when it changes.
        if(isset($post['my_requests_cx_balance_present'])&&(bool)$this->option('ews_feature_my_requests_cx_balance')!==$flag('my_requests_cx_balance_enabled')){
            update_option('ews_feature_my_requests_cx_balance',$flag('my_requests_cx_balance_enabled')?1:0,false);
            $this->audit('my_requests_cx_balance_feature_update','settings',0,$flag('my_requests_cx_balance_enabled')?'enabled':'disabled');
        }
        // Requests Hub reports (3.31.159): written and audited only when it changes.
        if(isset($post['hub_reports_present'])&&$this->hub_reports_enabled()!==$flag('hub_reports_enabled')){
            update_option('ews_feature_hub_reports',$flag('hub_reports_enabled')?1:0,false);
            $this->audit('hub_reports_feature_update','settings',0,$flag('hub_reports_enabled')?'enabled':'disabled');
        }
        // The Attendance page's cards open who and when (3.31.125).
        if(isset($post['attendance_cards_present']))update_option('ews_feature_attendance_cards',$flag('attendance_cards_enabled')?1:0,false);
        // Leave type and the Attendance page's cards (3.31.152): written and audited only when they change, so a save that leaves them stores nothing.
        if(isset($post['leave_type_present'])&&$this->leave_type_enabled()!==$flag('leave_type_enabled')){
            update_option('ews_feature_leave_type',$flag('leave_type_enabled')?1:0,false);
            $this->audit('leave_type_feature_update','settings',0,$flag('leave_type_enabled')?'enabled':'disabled');
        }
        if(isset($post['att_page_cards_present'])){
            $apc=\WorkforceOne\Settings\AttendancePageCards::fromPost((array)($post['att_page_cards']??[]));
            if($apc!==$this->attendance_page_cards()){
                if($apc['hidden'])update_option('ews_attendance_page_cards',$apc,false);else delete_option('ews_attendance_page_cards');
                $this->audit('attendance_page_cards_update','settings',0,'hidden='.($apc['hidden']?implode(',',$apc['hidden']):'none'));
            }
        }
        if(isset($post['app_api_present']) && (bool)(int)$this->option('ews_feature_app_api')!==$flag('app_api_enabled'))update_option('ews_feature_app_api',$flag('app_api_enabled')?1:0,false);   // nothing is written while it stays off
        if(isset($post['app_api_present']) && $this->api_refresh_safe_enabled()!==$flag('api_refresh_safe'))update_option('ews_feature_api_refresh_safe',$flag('api_refresh_safe')?1:0,false);   // the refresh fix (3.31.114), same rule
        // Salary advances (3.31.109).
        if(isset($post['advances_present'])){
            update_option('ews_feature_advances',$flag('advances_enabled')?1:0,false);
            update_option('ews_advance_settings',\WorkforceOne\Payroll\Advances::settings(['months_salary'=>$post['advance_months_salary']??null,'max_amount'=>$post['advance_max_amount']??null,
                'max_instalments'=>$post['advance_max_instalments']??null,'one_open'=>$flag('advance_one_open')?1:0,'min_service_months'=>$post['advance_min_service']??null,'max_moves'=>$post['advance_max_moves']??null]),false);
        }
        // HR letters (HL3): written only when something changed, so a site that keeps them off stores nothing new.
        if(isset($post['hr_letters_present'])){
            if($this->hr_letters_enabled()!==$flag('hr_letters_enabled'))update_option('ews_feature_hr_letters',$flag('hr_letters_enabled')?1:0,false);
            $hl=\WorkforceOne\HrLetters\LetterSettings::fromForm(['languages'=>(array)($post['hl_languages']??[]),'addressee_ar'=>$post['hl_addressee_ar']??'','addressee_en'=>$post['hl_addressee_en']??'',
                'other'=>$flag('hl_other'),'one_open'=>$flag('hl_one_open'),'new_type_delivery'=>$this->hr_letter_settings()['new_type_delivery'],'currency_ar'=>$post['hl_currency_ar']??'','currency_en'=>$post['hl_currency_en']??'']);
            if($hl!==$this->hr_letter_settings())update_option('ews_hr_letters',$hl,false);
        }
        $this->occasions_store($occ);
        $this->sp_features_save($sp);
        $this->ai_features_save($ai);
        $this->leave_files_features_save($lf);
        $this->announce_features_save($an);   // Announcements (3.31.205): written only when switched
        $this->journey_features_save($jr);
        $this->leave_limits_features_save($ll);
        $this->office_days_features_save($od);
        $this->whatsapp_features_save($wa);
        $this->offline_mode_features_save($om_off);
        // System health (3.31.110): the switch, how many requests give query detail, how long the daily history is kept.
        if(isset($post['health_present'])){
            $was=$this->health_enabled();$now=$flag('health_enabled')?1:0;
            // Nothing is written for a site that keeps it off; on a network only a super admin switches it.
            if(!is_multisite() || is_super_admin()){
                if($now||$was){
                    update_option('ews_health_sample_rate',\WorkforceOne\Health\Settings::rate($post['health_sample_rate']??null),false);
                    update_option('ews_health_retention_days',\WorkforceOne\Health\Settings::retention($post['health_retention_days']??null),false);
                }
                if((bool)$was!==(bool)$now){
                    update_option('ews_feature_health',$now,false);
                    $this->health_switch_changed((bool)$now);
                }
            }
        }
        // Skeleton loading (3.31.168).
        if(isset($post['skeleton_present']) && (bool)(int)$this->option('ews_feature_skeleton')!==$flag('skeleton_enabled')){
            update_option('ews_feature_skeleton',$flag('skeleton_enabled')?1:0,false);
            $this->audit('skeleton_feature_update','settings',0,$flag('skeleton_enabled')?'enabled':'disabled');
        }
        // The Attendance page's compact layout (3.31.198): written only when switched.
        if(isset($post['attendance_compact_present']) && $this->attendance_compact_enabled()!==$flag('attendance_compact_enabled')){
            update_option('ews_feature_attendance_compact',$flag('attendance_compact_enabled')?1:0,false);
            $this->audit('attendance_compact_feature_update','settings',0,$flag('attendance_compact_enabled')?'enabled':'disabled');
        }
        // The Attendance page's row of days, hidden (3.31.199): written only when switched.
        if(isset($post['attendance_hide_days_present']) && $this->attendance_hide_days_enabled()!==$flag('attendance_hide_days_enabled')){
            update_option('ews_feature_attendance_hide_days',$flag('attendance_hide_days_enabled')?1:0,false);
            $this->audit('attendance_hide_days_feature_update','settings',0,$flag('attendance_hide_days_enabled')?'enabled':'disabled');
        }
        // Attendance Insights, the Pulse look (3.31.195): written only when switched.
        if(isset($post['insights_pulse_present']) && $this->insights_pulse_enabled()!==$flag('insights_pulse_enabled')){
            update_option('ews_feature_insights_pulse',$flag('insights_pulse_enabled')?1:0,false);
            $this->audit('insights_pulse_feature_update','settings',0,$flag('insights_pulse_enabled')?'enabled':'disabled');
        }
        // Dark mode (3.31.194): written only when switched; the employees' choices are kept while it is off.
        if(isset($post['dark_mode_present']) && $this->dark_mode_enabled()!==$flag('dark_mode_enabled')){
            update_option('ews_feature_dark_mode',$flag('dark_mode_enabled')?1:0,false);
            $this->audit('dark_mode_feature_update','settings',0,$flag('dark_mode_enabled')?'enabled':'disabled');
        }
        // System messages (3.31.166): written only when switched, so a site that keeps it off stores nothing new.
        if(isset($post['system_messages_present']) && $this->system_messages_enabled()!==$flag('system_messages_enabled')){
            update_option('ews_feature_system_messages',$flag('system_messages_enabled')?1:0,false);
            $this->audit('system_messages_feature_update','settings',0,$flag('system_messages_enabled')?'enabled':'disabled');
        }
        // A substitute while a manager is away (3.31.107).
        if(isset($post['substitutes_present'])){
            update_option('ews_feature_substitutes',$flag('substitutes_enabled')?1:0,false);
            $this->substitutes_due_now();   // the next page load syncs, as it did within a minute before (3.31.151)
            update_option('ews_substitute_settings',\WorkforceOne\Approvals\Substitutes::settings(['manager_decides'=>$flag('substitute_manager_decides')?1:0,
                'on_return'=>sanitize_key($post['substitute_on_return']??''),'who'=>sanitize_key($post['substitute_who']??''),'ask_on_leave'=>sanitize_key($post['substitute_ask']??'')]),false);
        }
        // Sign In evidence (3.31.92): refused attempts and the photo with Face Sign In.
        if(isset($post['evidence_present'])){
            // Its own section (3.31.184) replaces only the attempts part: the photo part belongs to Face Verification.
            $this->features_evidence_save($key===''?\WorkforceOne\Settings\SignInEvidence::fromPost($post):\WorkforceOne\Settings\SignInEvidence::mergePart(get_option('ews_signin_evidence'),$post,'attempts'));
        }
        // Offline screen of the installed app (3.31.93).
        if(isset($post['offline_present'])){
            $off_before=\WorkforceOne\Settings\OfflineScreen::summary(is_array($this->option('ews_offline_screen'))?$this->option('ews_offline_screen'):[]);
            $off=\WorkforceOne\Settings\OfflineScreen::fromPost($post);
            update_option('ews_offline_screen',$off,false);
            if(\WorkforceOne\Settings\OfflineScreen::summary($off)!==$off_before)$this->audit('offline_screen_update','settings',0,\WorkforceOne\Settings\OfflineScreen::summary($off));
        }
        // Organization chart (3.31.97).
        if(isset($post['org_present'])){
            $org_before=$this->org_settings();$org=\WorkforceOne\Settings\OrgChartSettings::fromPost($post);
            update_option('ews_org_chart',$org,false);
            if($org!==$org_before)$this->audit('org_chart_update','settings',0,'enabled='.($org['enabled']?'on':'off').' audience='.$org['audience'].' employee_view='.$org['employee_view'].' wide_span='.$org['wide_span'].' title_required='.($org['title_required']?'yes':'no'));
        }
        if(isset($post['daily_workers_present'])){
            update_option('ews_feature_daily_workers',$flag('daily_workers_enabled')?1:0,false);
            if($this->dw_enabled())$this->ensure_dw_schema();
        }
        if($in('overtime'))update_option('ews_feature_overtime',$flag('overtime_enabled'),false);
        // 3.31.225; written only when it changes, and loaded with the options.
        if($in('overtime') && isset($post['overtime_opens_present']) && (bool)(int)$this->option('ews_overtime_opens_sign_in')!==(bool)$flag('overtime_opens_sign_in'))update_option('ews_overtime_opens_sign_in',$flag('overtime_opens_sign_in')?1:0,true);
        if($in('face')){
            update_option('ews_feature_face_signin',$flag('face_signin_enabled'),false);
            update_option('ews_face_signin_settings',FeatureSettings::face($post['face_signin_settings']??[]),false);
        }
        // Face Verification's own section (3.31.184) also saves its photo part of the Sign In evidence.
        if($key==='face'&&isset($post['evidence_photo_days'],$post['evidence_photo_viewers']))
            $this->features_evidence_save(\WorkforceOne\Settings\SignInEvidence::mergePart(get_option('ews_signin_evidence'),$post,'photo'));
        if($in('breaks')){
            update_option('ews_feature_breaks',$flag('break_enabled'),false);
            update_option('ews_breaks_per_day',$breaks['per_day'],false);
            update_option('ews_break_duration_minutes',$breaks['duration'],false);
            update_option('ews_break_manager_alert_minutes',$breaks['escalation'],false);
        }
        if($in('early_leave')){
            update_option('ews_early_leave_max_minutes',$early['max'],false);
            update_option('ews_early_leave_monthly_minutes',$early['monthly'],false);
            update_option('ews_early_leave_office_only',$flag('early_leave_office_only')?1:0,false);
        }
        if(isset($post['early_leave_self_shown']))update_option('ews_early_leave_self',$flag('early_leave_self')?1:0,false);   // an older form without the field keeps the saved value
        if($in('confirm'))update_option('ews_confirm_global',$flag('confirm_global')?1:0,false);
        // A form without the field (an older page) keeps the saved branch settings.
        if(isset($post['branch_mode'])){
            $branch_before=$this->branch_settings();$branch=\WorkforceOne\Settings\BranchSettings::fromPost($post);
            update_option('ews_branch_settings',$branch,false);
            if($branch!==$branch_before)$this->audit('branch_settings_update','settings',0,'mode='.$branch['mode'].'; allow_others='.$branch['allow_others'].'; kiosk_any='.$branch['kiosk_any'].'; show_branch='.$branch['show_branch'].'; manager_scope='.$branch['manager_scope']);
        }
        if($om!==null){
            $om_before=$this->om_settings();$om_was=$this->om_enabled();
            $om_dept_before=$om_dept?(\WorkforceOne\Settings\OfficeMinimumSettings::departments(get_option('ews_office_minimum',[]))[$om_dept]??null):null;
            update_option('ews_office_minimum',$om,false);
            update_option('ews_feature_office_minimum',$flag('office_minimum_enabled')?1:0,false);
            $om_after=\WorkforceOne\Settings\OfficeMinimumSettings::config($om);
            // The managers' part (3.31.153) is added to the line only when it is used or was used, so the line is as before otherwise.
            $mk=['mgr'=>1,'mgr_min'=>1,'mgr_days'=>1];
            $om_mgr=array_intersect_key($om_before,$mk)!==array_intersect_key($om_after,$mk)||!empty($om_after['mgr'])
                ?'; managers='.(!empty($om_after['mgr'])?'on':'off').' min='.(int)$om_after['mgr_min'].($om_after['mgr_days']?' days='.implode(',',array_map(function($w,$n){return $w.':'.$n;},array_keys($om_after['mgr_days']),$om_after['mgr_days'])):''):'';
            if($om_before!==$om_after||$om_was!==$this->om_enabled())$this->audit('office_minimum_update','settings',0,($this->om_enabled()?'enabled':'disabled').'; min='.$om_after['min'].'; statuses='.implode(',',$om_after['statuses']).'; reminder='.($om_after['reminder']?'on':'off').$om_mgr);
            if($om_dept){   // a department's tab (3.31.154): its own audit line, only when it changed
                $om_dept_after=\WorkforceOne\Settings\OfficeMinimumSettings::departments($om)[$om_dept]??null;
                $pairs=function($a){return implode(',',array_map(function($k,$v){return $k.':'.$v;},array_keys($a),$a));};
                if($om_dept_before!==$om_dept_after)$this->audit('office_minimum_department_update','department',$om_dept,$om_dept_after===null?'own=off':
                    'own=on; min='.$om_dept_after['min'].($om_dept_after['days']?' days='.$pairs($om_dept_after['days']):'').'; statuses='.implode(',',$om_dept_after['statuses'])
                    .($om_dept_after['teams']?'; teams='.$pairs($om_dept_after['teams']):'').'; reminder='.($om_dept_after['reminder']?'on':'off')
                    .'; managers='.(!empty($om_dept_after['mgr'])?'on':'off').' min='.(int)$om_dept_after['mgr_min'].($om_dept_after['mgr_days']?' days='.$pairs($om_dept_after['mgr_days']):''));
            }
        }
        if($wl!==null){
            $wl_before=$this->week_lock_settings();$wl_was=$this->week_lock_enabled();
            update_option('ews_week_lock',$wl,false);
            update_option('ews_feature_week_lock',$flag('week_lock_enabled')?1:0,false);
            $wl_on=$this->week_lock_enabled();
            // Switched on: the cutoff that has passed already does not send a notification now (only the next one does).
            if($wl_on&&!$wl_was){$c=\WorkforceOne\Settings\WeekLockSettings::config($wl);update_option('ews_week_lock_notified',\WorkforceOne\Schedule\WeekLock::latest(current_time('mysql'),$this->working_days(),(int)$c['cutoff_day'],(string)$c['cutoff_time'])['week'],false);}
            $wl_after=\WorkforceOne\Settings\WeekLockSettings::config($wl);
            // The banner (3.31.169) is in the line only when it changed or is custom: an unchanged line stays as it was.
            $banner_changed=array_intersect_key($wl_before,\WorkforceOne\Settings\WeekLockSettings::BANNER)!==array_intersect_key($wl_after,\WorkforceOne\Settings\WeekLockSettings::BANNER);
            $banner=$banner_changed||\WorkforceOne\Settings\WeekLockSettings::customBanner($wl_after)?'; banner='.(\WorkforceOne\Settings\WeekLockSettings::customBanner($wl_after)?'custom':'default'):'';
            if($wl_before!==$wl_after||$wl_was!==$wl_on)$this->audit('week_lock_update','settings',0,($wl_on?'enabled':'disabled').'; cutoff='.$wl['cutoff_day'].' '.$wl['cutoff_time'].'; notify='.($wl['notify']?'on':'off').$banner);
        }
        if($sc!==null){
            $sc_before=$this->sc_settings();$sc_flag_was=(bool)$this->option('ews_feature_schedule_change');
            $sc_after=$sc;   // already in config() form
            // Written only when something changed: an untouched card leaves the options (and the Audit Log) as they were.
            if($sc_before!==$sc_after)update_option('ews_schedule_change',$sc,false);
            if($sc_flag_was!==$flag('sc_enabled'))update_option('ews_feature_schedule_change',$flag('sc_enabled')?1:0,false);
            if($sc_before!==$sc_after||$sc_flag_was!==$flag('sc_enabled'))$this->audit('schedule_change_settings','settings',0,($flag('sc_enabled')?'enabled':'disabled').'; statuses='.($sc_after['statuses']?implode(',',$sc_after['statuses']):'all').'; leave='.($sc_after['allow_leave']?'on':'off')
                .'; reason='.$sc_after['reason_min'].'; max_days='.$sc_after['max_days'].'; past_days='.$sc_after['past_days'].'; changed_day='.$sc_after['changed_day'].'; expire='.$sc_after['expire_days'].'; import='.($sc_after['import']?'on':'off').'; notify_on_request='.($sc_after['notify_on_request']?'on':'off'));
        }
        // Switched off here (its own switch, the week lock or My approvals): the waiting requests close and their managers are told.
        if($sc_was&&!$this->sc_enabled())$this->ews_fs_closed=(int)$this->sc_close_all('off');
        if($in('confirm'))update_option('ews_confirmation_actions',FeatureSettings::confirmActions($post['confirm_actions']??[]),false);
        if($rm!==null)$this->ramadan_features_save($rm);
        if($key!=='')return;   // a section save: its own audit rows and answer (features_save_section)

        $state=function($on){return $on?'enabled':'disabled';};
        $this->audit('feature_update','settings',0,implode(';',[
            'tasks='.$state($flag('tasks_enabled')),'corrections='.$state($this->corrections_enabled()),'attendance_cards='.$state($this->attendance_cards_enabled()),'daily_workers='.$state($this->dw_enabled()),'overtime_requests='.$state($flag('overtime_enabled')).($this->overtime_opens_sign_in()?' (opens Sign In)':''),
            'face_signin='.$state($flag('face_signin_enabled')),'breaks='.$state($flag('break_enabled')),
            'breaks_per_day='.$breaks['per_day'],'break_duration='.$breaks['duration'],'break_escalation='.$breaks['escalation'],
            'early_leave='.$early['max'].'/'.$early['monthly'],'presence_qr='.$state($flag('presence_qr_signin')),
            'recognition='.$state($flag('recognition_enabled')),'kudos='.($flag('recognition_allow_kudos')?'allowed':'blocked'),
            'kudos_weekly='.($recognition['mode']==='unlimited'?'unlimited':$recognition['limit']),
        ]));
        $this->features_redirect(['features_saved'=>1]+($om_dept?['om_dept'=>$om_dept]:[]));
    }

    // ------------------------------------------------------------------ one section (3.31.184, docs/tasks/features-safety.md)

    /**
     * Saves one section: its fields only, checked and written alone, with what depends on it confirmed first. format=json answers
     * the page's own save (3.31.185); otherwise it comes back to the section's card.
     */
    private function features_save_section($key){
        $json='json'===sanitize_key(wp_unslash($_POST['format']??'')); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below
        $sec=FeatureSections::get($key);
        $this->ews_fs=['key'=>$key,'json'=>$json,'card'=>$sec?(string)$sec['card']:''];
        if(!$this->can('ews_manage_settings'))$this->features_section_fail('section_forbidden',403,[]);
        if(!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce']??'')),'ews_features_save'))$this->features_section_fail('nonce',403,[]);
        if(!$sec)$this->features_section_fail('section_unknown',400,[]);
        if(!$this->features_section_can((string)$sec['cap']))$this->features_section_fail('section_forbidden',403,[]);
        $post=FeatureSections::strip(wp_unslash($_POST),$key);
        $missing=FeatureSections::missing($post,$key);
        if($missing)$this->features_section_fail('section_missing',400,['missing'=>$missing]);
        // Changed by someone else since the page was opened (owner, 2026-12-11): refused, nothing overwritten. A post without rev
        // (scripts, older pages) is not checked.
        $rev=$_POST['rev'][$key]??null; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- nonce checked above; compared only
        if(is_string($rev)&&$rev!==''&&!hash_equals($this->features_rev($key),$rev))$this->features_section_fail('section_stale',409,[]);
        $own=array_values(array_diff($sec['options'],$sec['audited']));
        // Compared with what the site uses when nothing is stored, so a first save of an untouched card logs nothing (review).
        $read=function()use($own){$v=[];foreach($own as $o){$x=get_option($o,$this);$v[$o]=$x===$this?$this->features_effective($o):$x;}return $v;};
        $before=$read();
        $was_on=$key==='corrections'?$this->corrections_enabled():($key==='offline_screen'?$this->offline_enabled():null);
        $this->features_save_run($post,$key);
        // After the save: offline mode needs this section, and only this save switching it from on to off turns offline mode off (review:
        // a save that switched nothing never does).
        $also_off=[];
        if($was_on&&!($key==='corrections'?$this->corrections_enabled():$this->offline_enabled())&&!empty($this->offline_mode_settings()['enabled'])){
            $this->offline_mode_requirements_changed($key==='corrections'?'Attendance Corrections':'the Offline Screen');
            $also_off[]='offline_mode';
        }
        $after=$read();
        $secrets=array_values(array_filter($own,function($o){return (\WorkforceOne\Settings\Options::all()[$o]['kind']??'')==='secret';}));
        $changed=FeatureSections::changes($before,$after,function($name,$v){return \WorkforceOne\Settings\Options::has($name)?\WorkforceOne\Settings\Options::display($name,$v):(is_scalar($v)?(string)$v:'');},$secrets);
        // One Audit Log row per setting that changed (owner); settings with a row of their own are logged by their save as before.
        foreach($changed as $c)$this->audit('feature_setting_update','settings',0,'section='.$key.'; setting='.$c['setting'].'; '.$sec['label'].': '.$c['before'].' → '.$c['after']);
        if($json){
            $refresh=array_values(array_unique(array_merge([$key],$also_off,$this->ews_fs_closed?['schedule_change']:[])));
            $revs=[];foreach($refresh as $r)$revs[$r]=$this->features_rev($r);
            nocache_headers();
            wp_send_json(['ok'=>true,'section'=>$key,'changed'=>$changed,'also_off'=>$also_off,'closed_count'=>$this->ews_fs_closed,'refresh'=>$refresh,'rev'=>$revs]);
        }
        $om=$key==='office_minimum'&&isset($post['om_dept_present'])?absint($post['om_dept']??0):0;
        wp_safe_redirect(add_query_arg(['features_saved'=>1,'section'=>$key]+($om?['om_dept'=>$om]:[]),admin_url('admin.php?page=ews31-features')).($sec['card']!==''?'#'.$sec['card']:''));
        exit;
    }

    /** settings | admin | week_lock | network (FeatureSections::CAPS) */
    private function features_section_can($cap){
        switch($cap){
            case 'admin': return current_user_can('manage_options');
            case 'week_lock': return $this->week_lock_can_override();
            case 'network': return !is_multisite()||is_super_admin();
            default: return $this->can('ews_manage_settings');
        }
    }

    /**
     * A section switched off that another one needs (owner, cards 2026-12-10/11): refused for someone who may not change the other one,
     * and otherwise asked first (confirm_dependents=1 goes ahead). Nothing is written before the answer.
     * @param array<string,mixed> $post
     */
    private function features_section_dependents($key,array $post){
        $found=$this->features_section_dependents_list($key,$post);
        // Owner Q4: someone who may not change offline mode cannot switch off what it needs while it is on.
        if(in_array('offline_mode',array_column($found,'section'),true)&&!current_user_can('manage_options'))$this->features_section_fail('section_offline_admin',403,[]);
        if($found&&(string)($post['confirm_dependents']??'')!=='1')$this->features_section_fail('section_confirm',409,['dependents'=>$found,'closed'=>$this->features_closed_texts($found)]);
    }

    /**
     * What would go off with a section switched off in $post ([] post: switched off), as features_section_dependents asks about it.
     * @param array<string,mixed> $post @return list<array{section:string,label:string,pending:array<string,int>}>
     */
    private function features_section_dependents_list($key,array $post){
        $sec=FeatureSections::get($key);$found=[];
        if(!$sec||!$sec['dependents'])return [];
        $on=['corrections_enabled'=>$this->corrections_enabled(),'offline_enabled'=>$this->offline_enabled(),'my_approvals_enabled'=>$this->my_approvals_enabled(),'week_lock_enabled'=>$this->week_lock_enabled()];
        foreach((array)$sec['dependents'] as $d){
            [$other,$switch]=$d;
            if(!empty($post[$switch])||empty($on[$switch]))continue;   // staying on, or off already: nothing goes off with it
            if($other==='offline_mode'&&!empty($this->offline_mode_settings()['enabled'])){
                $v=$this->offline_mode_feature_view();
                $found[]=['section'=>'offline_mode','label'=>FeatureSections::get('offline_mode')['label'],'pending'=>['waiting'=>(int)$v['waiting'],'phones'=>(int)$v['phones']]];
            }
            // Owner (Q5): asked when change requests are waiting to be closed.
            if($other==='schedule_change'&&$this->sc_enabled()&&($open=(int)$this->sc_admin_view()['open'])>0)
                $found[]=['section'=>'schedule_change','label'=>FeatureSections::get('schedule_change')['label'],'pending'=>['open'=>$open]];
        }
        return $found;
    }

    /**
     * What goes off with a section, in words for the page's confirmation (3.31.185).
     * @param list<array{section:string,label:string,pending:array<string,int>}> $found @return list<array{section:string,label:string,text:string}>
     */
    private function features_closed_texts(array $found){
        $out=[];
        foreach($found as $f){
            $p=$f['pending'];
            if($f['section']==='offline_mode'){
                /* translators: %d: Sign Outs kept on phones while offline, waiting to be sent */
                $text=__('Offline mode goes off too.','workforce-one').' '.sprintf(_n('%d Sign Out waiting from an offline phone is kept as a Sign In attempt.','%d Sign Outs waiting from offline phones are kept as Sign In attempts.',(int)$p['waiting'],'workforce-one'),(int)$p['waiting'])
                    /* translators: %d: phones set up to work offline */
                    .' '.sprintf(_n('%d phone set up stops working offline.','%d phones set up stop working offline.',(int)$p['phones'],'workforce-one'),(int)$p['phones']);
            }else{
                /* translators: %d: waiting schedule change requests to HR */
                $text=sprintf(_n('%d waiting change request to HR is closed and its manager told.','%d waiting change requests to HR are closed and their managers told.',(int)$p['open'],'workforce-one'),(int)$p['open']);
            }
            $out[]=['section'=>$f['section'],'label'=>$f['label'],'text'=>$text];
        }
        return $out;
    }

    /**
     * What the site uses for a setting that was never saved: its default, or for the settings kept as one array, what their getter
     * fills in (so a card saved untouched for the first time logs no "(none) → …" rows: 3.31.185 test).
     * @return mixed
     */
    private function features_effective($o){
        switch($o){
            case 'ews_advance_settings': return $this->advance_settings();
            case 'ews_hr_letters': return $this->hr_letter_settings();
            case 'ews_substitute_settings': return $this->substitute_settings();
            case 'ews_face_signin_settings': return FeatureSettings::FACE_DEFAULTS;   // what face_signin_settings() fills in
            case 'ews_pwa_splash_settings': return $this->pwa_splash_settings();
            case 'ews_confirmation_actions': return FeatureSettings::confirmState([]);
        }
        return \WorkforceOne\Settings\Options::has($o)?\WorkforceOne\Settings\Options::defaultOf($o):null;
    }

    /**
     * A fingerprint of a section's saved settings: the page sends it back, so a save over someone else's newer one is refused (3.31.185).
     * Sign In evidence is one setting shared by two cards: each card's fingerprint covers its own part only, so saving one never makes
     * the other look changed by someone else.
     */
    private function features_rev($key){
        $sec=FeatureSections::get($key);
        $v=[];
        foreach($sec?(array)$sec['options']:[] as $o){
            $v[$o]=get_option($o,null);
            // As the database gives it back (review): right after update_option() the cache holds true / 1, a later request reads "1".
            if(is_bool($v[$o]))$v[$o]=$v[$o]?'1':'';
            elseif(is_int($v[$o])||is_float($v[$o]))$v[$o]=(string)$v[$o];
            // Ramadan (3.31.186): what the card edits (the year's days, the people excepted), so the daily check never looks like an edit.
            if($o==='ews_ramadan'){[,$ry]=$this->ramadan_current();$re=[];foreach($this->ramadan_state()['except'] as $eid=>$r)if(\WorkforceOne\Schedule\RamadanRules::excepted([(int)$eid=>$r],(int)$eid,current_time('Y-m-d')))$re[]=(int)$eid;$v[$o]=[(string)$ry['first'],(string)$ry['last'],$re];continue;}
            if($o==='ews_signin_evidence'){
                $part=$key==='face'?\WorkforceOne\Settings\SignInEvidence::PHOTO_KEYS:\WorkforceOne\Settings\SignInEvidence::ATTEMPT_KEYS;
                $v[$o]=array_intersect_key(\WorkforceOne\Settings\SignInEvidence::config($v[$o]),array_flip($part));
            }
        }
        return md5((string)wp_json_encode($v));
    }

    /** A section save that stops: JSON for the page's own save, or back to the section's card with the error. @param array<string,mixed> $extra */
    private function features_section_fail($code,$status,array $extra){
        $fs=$this->ews_fs?:['key'=>'','json'=>false,'card'=>''];
        if($fs['json']){
            $ef=FeatureSections::errorFields($code);
            nocache_headers();
            // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- the messages are FeatureSettings::errorMessage's, in the .po
            wp_send_json(['ok'=>false,'section'=>$fs['key'],'error'=>$code,'message'=>translate(FeatureSettings::errorMessage($code),'workforce-one'),'field'=>$ef['fields'][0]??'','fields'=>$ef['fields']]+$extra,$status);
        }
        $args=['features_error'=>$code,'section'=>$fs['key']];
        if($fs['key']==='office_minimum'&&isset($_POST['om_dept_present']))$args['om_dept']=absint($_POST['om_dept']??0); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- an error answer, nothing saved
        if($code==='section_confirm'||$code==='uninstall_confirm')$args=['features_confirm'=>$fs['key'],'section'=>$fs['key']];
        wp_safe_redirect(add_query_arg($args,admin_url('admin.php?page=ews31-features')).($fs['card']!==''?'#'.$fs['card']:''));
        exit;
    }

    /** Sign In evidence saved, with its tables and Audit Log row (the full post, and each of its two cards: 3.31.184). @param array<string,mixed> $ev */
    private function features_evidence_save(array $ev){
        $ev_before=$this->evidence_settings();
        update_option('ews_signin_evidence',$ev,false);
        if($ev['attempts']||$ev['photo'])$this->ensure_evidence_schema();
        if($ev!==$ev_before)$this->audit('signin_evidence_update','settings',0,'attempts='.($ev['attempts']?'on':'off').' '.$ev['attempt_days'].'d alert='.$ev['alert'].'; photo='.($ev['photo']?'on':'off').' '.$ev['photo_days'].'d viewers='.$ev['photo_viewers']);
    }
}
