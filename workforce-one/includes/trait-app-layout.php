<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Employees\ProfileSummary;

/**
 * The employee app's frame: the [employee_app] entry points, which view is shown (and whether the
 * user may open it), the navigation from wp-admin → View Navigation, the profile menu, and the
 * login page with its failed-login and logged-out messages.
 * Views: templates/app/layout.php, templates/app/login.php; script: assets/js/workforce-one.js.
 * Behaviour: tests/e2e_layout.py.
 */
trait EWS_App_Layout_Trait {

    /** @var array{0:string,1:string}|null A view's greeting for the header (Dashboard): [greeting, date line]. */
    private $app_header_greeting=null;

    public function app(){
        $closed=$this->license_closed_box();   // licensing, phase 5: '' unless suspended or being prepared
        if($closed!=='')return $closed;
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        // A daily worker's own page (mobile + PIN, no WordPress account): open without logging in.
        if(sanitize_key($_GET['ews_view']??'')==='worker')return $this->dw_worker_page();
        if(!is_user_logged_in() || $this->account_ended())return $this->login_page();
        return $this->render_app_view(sanitize_key($_GET['ews_view']??'dashboard'));
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    public function app_forced_view($view){
        $closed=$this->license_closed_box();
        if($closed!=='')return $closed;
        if(!is_user_logged_in() || $this->account_ended())return $this->login_page();
        return $this->render_app_view(sanitize_key($view));
    }

    /** May the current user open this view? Views they may not open show the Dashboard instead. */
    private function app_view_allowed($view){
        $profiles=$this->employee_profile_settings();
        switch($view){
            case 'dashboard': case 'schedule': case 'time': case 'vacation': case 'overtime': case 'tasks': case 'notifications': case 'profile': case 'presence': return true;
            case 'attendance': return $this->can('ews_manage_attendance');
            case 'employees': return $this->can('ews_manage_employees');
            case 'reports': return $this->can('ews_view_reports') || $this->office_days_allowed();   // someone with only the office days report (3.31.220) sees that tab alone
            case 'attendance-insights': return $this->can('ews_view_reports');
            case 'people': case 'employee': return $this->can('ews_view_people') && !empty($profiles['enabled']);
            case 'polls': return $this->polls_available();
            case 'announcements': return $this->announce_view_allowed();
            case 'journey': return $this->journey_view_allowed();
            case 'team': return $this->org_app_allowed();
            case 'approvals': return $this->my_approvals_allowed();
            case 'requests': return $this->my_requests_allowed();
            case 'pay': return $this->payroll_view_available();
            case 'corrections': return $this->corrections_enabled();
            case 'sites': case 'payout': return $this->dw_view_allowed($view);
        }
        return false;
    }

    private function render_app_view($view){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        // A swap notification opened after the swap moved on, or the answer to the last swap waiting (3.31.124):
        // My approvals says so instead of the Dashboard.
        // The My approvals page reads every card in full, so the permission check below builds them once, in full, not light then full (3.31.148).
        if($view==='approvals'){$this->my_approvals_full=true;$this->approvals_first=$this->approvals_overdue_on();}   // overdue first (3.31.203): the cards are built once, with their faces
        $swap_link=$view==='approvals' && (isset($_GET['apv_swap']) || isset($_GET['swap_done']) || isset($_GET['swap_error'])) && $this->my_approvals_enabled() && is_user_logged_in(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
        if($view==='vacation' && !$this->leave_page_shown())$view=$this->leave_page_view();   // the Leave page switched off (3.31.158; the address itself is redirected first)
        if(!$swap_link && !$this->app_view_allowed($view))$view='dashboard';
        switch($view){
            case 'schedule': $content=$this->schedule_content(); break;
            case 'attendance': $content=$this->attendance_content(); break;
            case 'time': $content=$this->time_content(); break;
            case 'employees': $content=$this->employees_content(); break;
            case 'reports': $content=$this->reports_content(); break;
            case 'attendance-insights': $content=$this->attendance_insights_content(); break;
            case 'vacation': $content=$this->vacation_content(); break;
            case 'overtime': $content=$this->overtime_content(); break;
            case 'corrections': $content=$this->corrections_content(); break;
            case 'sites': $content=$this->dw_sites_content(); break;
            case 'payout': $content=$this->dw_payout_content(); break;
            case 'tasks': $content=$this->tasks_content(); break;
            case 'notifications': $content=$this->notifications_content(); break;
            case 'profile': $content=$this->my_profile_content(); break;
            case 'people': $content=$this->people_content(); break;
            case 'employee': $content=$this->employee_profile_content(absint($_GET['employee_id']??0)); break;
            case 'presence': $content=$this->presence_content(); break;
            case 'polls': $content=$this->polls_content(); break;
            case 'announcements': $content=$this->announcements_content(); break;
            case 'journey': $content=$this->journey_content(); break;
            case 'pay': $content=$this->pay_content(); break;
            case 'team': $content=$this->team_content(); break;
            case 'approvals': $content=$this->approvals_content(); break;
            case 'requests': $content=$this->requests_content(); break;
            default: $content=$this->dashboard_content();
        }
        // The pages with their own approval lists point to My approvals while it is on (3.31.103).
        // The Schedule page has its own two lines instead (3.31.124).
        // Someone without an employee record has no lines there and keeps the link (3.31.124 review).
        if((in_array($view,['vacation','overtime','corrections'],true) || ($view==='schedule' && !$this->current_employee())) && $this->my_approvals_allowed())$content=$this->my_approvals_link().$content;
        $titles=['announcements'=>__('Announcements','workforce-one'),'journey'=>__('Employee journey','workforce-one'),'pay'=>__('My Pay','workforce-one'),'dashboard'=>__('Dashboard','workforce-one'),'schedule'=>__('Schedule','workforce-one'),'time'=>__('Time','workforce-one'),'attendance'=>__('Attendance','workforce-one'),'employees'=>__('Employees','workforce-one'),'reports'=>__('Reports','workforce-one'),'attendance-insights'=>__('Attendance Insights','workforce-one'),'vacation'=>__('Leave','workforce-one'),'overtime'=>__('Overtime','workforce-one'),'corrections'=>__('Corrections','workforce-one'),'sites'=>__('My sites','workforce-one'),'payout'=>__('Payout','workforce-one'),'tasks'=>__('Tasks','workforce-one'),'notifications'=>__('Notifications','workforce-one'),'profile'=>__('My Profile','workforce-one'),'people'=>__('People','workforce-one'),'employee'=>__('Employee Profile','workforce-one'),'presence'=>__('Presence Verification','workforce-one'),'polls'=>__('Polls','workforce-one'),'team'=>__('My team','workforce-one'),'approvals'=>__('My approvals','workforce-one'),'requests'=>__('My requests','workforce-one')];
        // A colleague's profile belongs to People in the menu.
        return $this->layout($titles[$view]??ucwords(str_replace('-',' ',$view)),$content,$view==='employee'?'people':$view);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /** Menu items from View Navigation, limited to the views this user may open. */
    private function app_navigation($with_counts=true){
        $cfg=$this->option('ews_frontend_navigation');
        if(!is_array($cfg))$cfg=[];
        // 3.31.106: My approvals and My requests were desktop-only by default, so a phone had no way to them.
        // Saved navigation keeps that 0 from the old default; turn them on once (the admin can hide them again).
        if(!get_option('ews_nav_mobile_requests_106')){
            foreach(['approvals','requests'] as $k)if(isset($cfg[$k])&&is_array($cfg[$k]))$cfg[$k]['mobile_visible']=1;
            if($cfg)update_option('ews_frontend_navigation',$cfg,false);
            update_option('ews_nav_mobile_requests_106',1,false);
        }
        // Labels still equal to the built-in English defaults are translated; custom labels are shown as entered.
        $i18n=['Announcements'=>__('Announcements','workforce-one'),'Journey'=>__('Journey','workforce-one'),'Dashboard'=>__('Dashboard','workforce-one'),'Schedule'=>__('Schedule','workforce-one'),'Sign In / Out'=>__('Sign In / Out','workforce-one'),'Leave'=>__('Leave','workforce-one'),'Overtime'=>__('Overtime','workforce-one'),'Corrections'=>__('Corrections','workforce-one'),'My sites'=>__('My sites','workforce-one'),'Payout'=>__('Payout','workforce-one'),'Tasks'=>__('Tasks','workforce-one'),'Attendance'=>__('Attendance','workforce-one'),'Reports'=>__('Reports','workforce-one'),'Attendance Insights'=>__('Attendance Insights','workforce-one'),'People'=>__('People','workforce-one'),'Polls'=>__('Polls','workforce-one'),'My Pay'=>__('My Pay','workforce-one'),'My team'=>__('My team','workforce-one'),'My approvals'=>__('My approvals','workforce-one'),'Approvals'=>__('Approvals','workforce-one'),'My requests'=>__('My requests','workforce-one'),'Requests'=>__('Requests','workforce-one')];
        $items=[];
        foreach(\WorkforceOne\Settings\Navigation::DEFAULTS as $key=>$def){
            if(!$this->app_view_allowed($key))continue;
            if($key==='overtime' && !$this->overtime_enabled())continue;
            if($key==='vacation' && !$this->leave_page_shown())continue;   // the Leave page switched off (3.31.158)
            if($key==='tasks' && !$this->tasks_enabled())continue;
            if($key==='corrections' && !$this->corrections_enabled())continue;
            $item=array_merge($def,(isset($cfg[$key])&&is_array($cfg[$key]))?$cfg[$key]:[]);
            $desktop=sanitize_text_field((string)($item['label']??''))?:$def['label'];
            $mobile=sanitize_text_field((string)($item['mobile_label']??''))?:$def['mobile_label'];
            // The narrow side menu may break this long word, with a hyphen (3.31.205).
            $long=$key==='announcements' && $desktop==='Announcements' && $i18n[$desktop]==='Announcements';
            $items[]=['key'=>$key,'icon'=>$def['icon'],'url'=>$this->app_view_url($key),'count'=>$with_counts&&$key==='approvals'?$this->my_approvals_count():0,
                'desktop_label'=>$long?"Announce\u{AD}ments":($i18n[$desktop]??$desktop),'mobile_label'=>$i18n[$mobile]??$mobile,
                'desktop_visible'=>!empty($item['desktop_visible']),'mobile_visible'=>!empty($item['mobile_visible']),
                'desktop_order'=>(int)($item['desktop_order']??$def['desktop_order']),'mobile_order'=>(int)($item['mobile_order']??$def['mobile_order'])];
        }
        $desktop=array_values(array_filter($items,function($x){return $x['desktop_visible'];}));
        $mobile=array_values(array_filter($items,function($x){return $x['mobile_visible'];}));
        usort($desktop,function($a,$b){return $a['desktop_order']<=>$b['desktop_order'];});
        usort($mobile,function($a,$b){return $a['mobile_order']<=>$b['mobile_order'];});
        return [$desktop,$mobile];
    }

    /**
     * The phone menu of the current user for the apps (3.31.113, GET /me/bootstrap): the same items, order and labels as the
     * Web's phone menu (View Navigation), without links or badge counts.
     * @return list<array{key:string,label:string,order:int}>
     */
    private function app_screens(){
        [$desktop,$mobile]=$this->app_navigation(false);
        $out=[];
        // Someone with only the office days report (3.31.220) opens Reports as a page: a screen of the native app's reports would have nothing for them.
        foreach($mobile as $item)if($item['key']!=='reports' || $this->can('ews_view_reports'))$out[]=['key'=>(string)$item['key'],'label'=>(string)$item['mobile_label'],'order'=>(int)$item['mobile_order']];
        return $out;
    }

    /** Log out back to this page, which then confirms it ("You have been logged out"). */
    private function app_logout_url(){
        return wp_logout_url(add_query_arg('loggedout','1',get_permalink()?:home_url('/')));
    }

    /** Skeleton loading (3.31.168): off by default; off, the app's pages are as before. */
    private function skeleton_enabled(){ return (bool)(int)$this->option('ews_feature_skeleton'); }

    private function layout($title,$body,$active='dashboard'){
        [$desktop,$mobile]=$this->app_navigation();
        $emp=$this->current_employee();
        $picture=$this->employee_picture_url($emp);
        $look=$this->appearance();
        $bar=\WorkforceOne\Ui\MobileBar::split($mobile);
        $clock=$bar['center']&&$emp?\WorkforceOne\Ui\MobileBar::clockState($this->today_events((int)$emp->id),true):'';
        $occ=$this->occasion_frame($active);   // Occasions (3.31.145): all '' while off
        return $this->render_template('app/layout',['occasion'=>$occ,'year_button'=>$this->achievement_year_button($active),   // Year in review (3.31.217): '' while off
            'title'=>$title,'body'=>$body,'active'=>$active,'skeleton'=>$this->skeleton_enabled(),'theme'=>$this->app_theme(),'greeting'=>$this->app_header_greeting,'desktop_items'=>$desktop,'mobile_items'=>$mobile,'bar'=>$bar,'clock_state'=>$clock,
            // The built-in tagline is translated; one typed in Appearance is shown as entered.
            'company_name'=>$look['company_name'],'app_name'=>$look['app_name'],'logo_url'=>$look['logo_url'],
            'tagline'=>$look['tagline']===\WorkforceOne\Settings\Appearance::DEFAULTS['tagline']?__('One Platform. One Team. One Goal.','workforce-one'):$look['tagline'],
            'user_name'=>$emp?(string)$emp->name:wp_get_current_user()->display_name,
            'notice_html'=>$this->ux_notice_from_query().$this->license_app_bar(),'bell_html'=>$this->notification_bell(),
            'picture'=>$picture,'initials'=>($emp?ProfileSummary::initials((string)$emp->name):'')?:'ME',
            'home_url'=>$this->app_view_url('dashboard'),'profile_url'=>$this->app_view_url('profile'),'logout_url'=>$this->app_logout_url(),
        ]);
    }

    /** The login's stylesheet and theme (once per page), and the show-password script. */
    private function enqueue_login_assets(){
        static $done=false;
        wp_enqueue_style('workforce-one-login');
        wp_enqueue_script('workforce-one-login');
        if($done)return;
        $done=true;
        $cfg=$this->appearance();
        $font=$cfg['font'];
        $faces=\WorkforceOne\Settings\Appearance::fontFaces($font,function($file)use($font){return $this->plugin_url('assets/fonts/'.$font.'/'.$file);});
        $css=$faces.\WorkforceOne\Settings\Appearance::cssVars($cfg,'.wfo-login');
        if($cfg['login_bg']==='color')$css.='.wfo-login{--wfo-login-bg:'.$cfg['login_bg_color'].'}';
        if($cfg['login_bg']==='picture')$css.='.wfo-login{--wfo-login-bg:linear-gradient(rgba(10,16,40,.55),rgba(10,16,40,.75)),url("'.esc_url_raw($cfg['login_bg_image']).'") center/cover no-repeat '.$cfg['login_bg_color'].'}';
        // Dark mode (3.31.194): the login follows the phone. On the app page the shell's style already carries it.
        if(!wp_style_is('workforce-one-shell','enqueued'))$css.=$this->dark_mode_css();
        wp_add_inline_style('workforce-one-login',$css);
    }

    public function login_page(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the sign-in page: the query values only pick the message shown and the validated return address
        wp_enqueue_style('workforce-one'); // already enqueued on the app page; needed for [employee_login] elsewhere
        $this->enqueue_login_assets();
        $cfg=$this->appearance();
        $brand=['app_name'=>$cfg['app_name'],'company_name'=>$cfg['company_name'],'tagline'=>$cfg['tagline'],'logo_url'=>$cfg['logo_url'],'show'=>$cfg['login_brand']==='1'];
        $occ=$this->occasion_login();   // Occasions (3.31.145): all '' while off
        if(is_user_logged_in()){
            $url=remove_query_arg(['login','loggedout','login_error'])?:home_url('/');
            return $this->render_template('app/login',['theme'=>$this->dark_mode_enabled()?'system':'','occasion'=>$occ,'signed_in'=>true,'ended'=>$this->account_ended(),'brand'=>$brand,'cfg'=>$cfg,'open_url'=>$url,'logout_url'=>wp_logout_url(add_query_arg('loggedout','1',$url)),'form'=>'','lost_password_url'=>'','error'=>'','message'=>'','worker_url'=>'']);
        }
        $redirect=esc_url_raw(remove_query_arg(['login_error','loggedout'],isset($_GET['redirect_to'])?sanitize_url(wp_unslash($_GET['redirect_to'])):(get_permalink()?:home_url('/'))));
        // Mark this form so a failed login comes back here (app_login_failed) instead of wp-login.php.
        $marker=function($html){return $html.'<input type="hidden" name="ews_app_login" value="1">';};
        add_filter('login_form_bottom',$marker);
        // "Forgot password?" sits in the form, on the Remember me row (app-login.css orders them).
        $lost=$cfg['login_forgot']==='1'?wp_lostpassword_url($redirect):'';
        $forgot=function($html)use($lost){return $lost===''?$html:$html.'<p class="ews-login-forgot"><a href="'.esc_url($lost).'">'.esc_html__('Forgot password?','workforce-one').'</a></p>';};
        add_filter('login_form_middle',$forgot);
        $form=wp_login_form([
            'echo'=>false,'redirect'=>$redirect,'remember'=>$cfg['login_remember']==='1',
            'label_username'=>__('Username or Email','workforce-one'),'label_password'=>__('Password','workforce-one'),'label_remember'=>__('Remember me','workforce-one'),'label_log_in'=>_x('Sign In','log in to the app','workforce-one'),
            'id_username'=>'ews_login_username','id_password'=>'ews_login_password','id_remember'=>'ews_login_remember','id_submit'=>'ews_login_submit',
            'value_username'=>'','value_remember'=>false,
        ]);
        remove_filter('login_form_bottom',$marker);
        remove_filter('login_form_middle',$forgot);
        // Placeholders (the labels stay for screen readers) and the fields' own hints for phones.
        $form=str_replace('id="ews_login_username"','id="ews_login_username" placeholder="'.esc_attr__('Username or Email','workforce-one').'" autocomplete="username" autocapitalize="none" spellcheck="false"',$form);
        $form=str_replace('id="ews_login_password"','id="ews_login_password" placeholder="'.esc_attr__('Password','workforce-one').'" autocomplete="current-password"',$form);
        // Logged out on purpose: a Sign In note and the schedule kept on this phone go too (3.31.118; the app page does it in its footer,
        // this login page may have none).
        $clear=isset($_GET['loggedout'])?"<script>try{localStorage.removeItem('ewsPendingAttempt');localStorage.removeItem('ewsOfflineSchedule');}catch(e){}</script>":'';
        return $clear.$this->render_template('app/login',['theme'=>$this->dark_mode_enabled()?'system':'','occasion'=>$occ,
            'signed_in'=>false,'ended'=>false,'brand'=>$brand,'cfg'=>$cfg,'open_url'=>'','logout_url'=>'',
            'form'=>$form,'lost_password_url'=>$lost,'worker_url'=>$this->dw_self_anywhere()?$this->dw_worker_url():'',
            'error'=>!isset($_GET['login_error'])?'':($_GET['login_error']==='empty'?__('Please enter your username and password.','workforce-one'):__('The username or password is incorrect. Please try again.','workforce-one')),
            'message'=>isset($_GET['loggedout'])?__('You have been logged out successfully.','workforce-one'):'',
        ]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /**
     * authenticate (last): an empty username or password from the app's form goes back to the app too. WordPress does not fire
     * wp_login_failed for those two errors, so without this the person landed on wp-login.php.
     */
    public function app_login_empty($user){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WordPress's own sign-in (wp_signon) has no nonce; only the app form's flag and its validated redirect are read
        if(empty($_POST['ews_app_login'])||!is_wp_error($user))return $user;
        if(!in_array($user->get_error_code(),['empty_username','empty_password'],true))return $user;   // the first code, as core's own wp_login_failed gate
        $back=wp_validate_redirect(esc_url_raw(wp_unslash($_POST['redirect_to']??'')),home_url('/'));
        wp_safe_redirect(add_query_arg('login_error','empty',remove_query_arg(['login_error','loggedout'],$back)));
        exit;
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /** wp_login_failed: a failed login from the app's form goes back to the app with an error. */
    public function app_login_failed($username=''){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WordPress's own sign-in (wp_signon) has no nonce; only the app form's flag and its validated redirect are read
        if(empty($_POST['ews_app_login']))return;
        $back=wp_validate_redirect(esc_url_raw(wp_unslash($_POST['redirect_to']??'')),home_url('/'));
        wp_safe_redirect(add_query_arg('login_error','1',remove_query_arg(['login_error','loggedout'],$back)));
        exit;
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    public function after_logout(){
        // WordPress ends the session; the app page shows the login screen on the next request.
        // The browser drops what it cached from this site (3.31.91): pages and photos seen before
        // are not kept for the next person on a shared phone or computer. Only the HTTP cache: the
        // installed app, its sign-in screen and push notifications stay.
        if(!headers_sent())header('Clear-Site-Data: "cache"');
    }
}
