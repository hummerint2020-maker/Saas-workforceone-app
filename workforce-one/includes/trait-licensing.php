<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Licensing\Config;
use WorkforceOne\Licensing\CheckBody;
use WorkforceOne\Licensing\Data\ConstantsConfig;
use WorkforceOne\Licensing\Data\WordPressStateStore;
use WorkforceOne\Licensing\Hooks as LicenseHooks;
use WorkforceOne\Licensing\SubscriptionView;
use WorkforceOne\Licensing\EffectiveMode;
use WorkforceOne\Licensing\Policy;
use WorkforceOne\Licensing\CronPolicy;
use WorkforceOne\Licensing\Capacity;
use WorkforceOne\Licensing\FeatureLocks;
use WorkforceOne\Licensing\Notices;
use WorkforceOne\Schedule\LimitedPlan;
use WorkforceOne\Ui\Icons;
use WorkforceOne\Support\Lifecycle;
use WorkforceOne\Settings\Options;

/**
 * Licensing, phase 4 (3.31.197, docs/tasks/licensing-observe.md; mockup docs/mockups/subscription/): the site checks in
 * with Workforce One HQ every 12 hours and keeps the signed licence. Observe only: nothing is enforced. Everything here is
 * off unless WFO_HQ_URL is set in wp-config.php: no hook, no cron, no menu, no option written, no HTTP.
 * The rules are src/Licensing; this trait is their controller.
 */
trait EWS_Licensing_Trait {

    /** @var \WorkforceOne\Licensing\Effective|null memo of license_effective() */
    private $ews_license_effective=null;
    /** @var list<string>|null memo of the plan-locked features */
    private $ews_license_locked=null;
    /** @var bool true while the stored choice is read past the plan lock (the Subscription page) */
    private $ews_license_feature_raw=false;

    public function license_enabled(){ return ConstantsConfig::switchedOn(); }

    /** From the constructor. Off: only removes a leftover event (WFO_HQ_URL taken out). */
    public function license_boot(){
        if(!$this->license_enabled()){
            if(wp_next_scheduled('ews_license_tick'))wp_unschedule_hook('ews_license_tick');
            return;
        }
        LicenseHooks::register($this);
        if($this->license_config()->enforce()){
            LicenseHooks::registerEnforcement($this,Lifecycle::CRON_HOOKS);
            LicenseHooks::registerFeatureLocks($this,FeatureLocks::knownFrom(array_keys(Options::all())));
        }
        if(!wp_next_scheduled('ews_license_tick')){
            // WordPress's own 12-hour schedule; the first check within the hour, at a random minute (random_int: wp_rand() is
            // pluggable, not loaded yet while plugins load) so the companies
            // on one server do not all ask HQ at once.
            wp_schedule_event(time()+60+random_int(0,3600),'twicedaily','ews_license_tick');
        }
    }

    public function license_config(){
        // Memoized per request: the setup does not change while a request runs.
        static $config=null;
        if($config===null)$config=Config::fromValues(ConstantsConfig::values());
        return $config;
    }

    /** Phase 5: the mode the rules give now (docs/tasks/licensing-enforce.md §3), worked out once per request. */
    public function license_effective(){
        if($this->ews_license_effective===null){
            $state=get_option('ews_license_state');
            $state=is_array($state)?$state:[];
            $now=time();
            if($this->license_config()->enforce() && !isset($state['enforce_since'])){
                // The first request that enforces starts the 7 days of a site with no licence yet (once; under the state's lock).
                (new WordPressStateStore())->update(function($s)use($now){ if(!isset($s['enforce_since']))$s['enforce_since']=$now; return $s; });
                $state['enforce_since']=$now;
            }
            $this->ews_license_effective=EffectiveMode::decide($this->license_config(),$state,$now);
        }
        return $this->ews_license_effective;
    }

    /** The mode this request runs in: full unless the module is on and enforcing. Cheap while off: one defined() check. */
    public function license_mode(){
        if(!$this->license_enabled() || !$this->license_config()->enforce())return 'full';
        return $this->license_effective()->applied();
    }

    /** Whether a scheduled job runs in the current mode (also for jobs started from a page, such as the tasks tick). */
    public function license_job_runs($hook){
        return CronPolicy::runs((string)$hook,$this->license_mode());
    }

    /**
     * Seats of the plan's limits (docs/tasks/licensing-enforce.md §6): counts and runs $write under one lock. Unlimited while
     * the module is off or only observing, or when the licence names no limit.
     * @return mixed what $write returns, or 'seat_limit' | 'busy' | 'subscription'
     */
    public function license_seat_within($key,$adding,callable $write){
        if(!$this->license_enabled() || !$this->license_config()->enforce())return $write();
        if($this->license_mode()!=='full')return 'subscription';
        $limit=$this->license_effective()->limit((string)$key);
        if($limit===null)return $write();
        return $this->ews_with_lock('capacity_'.$key,function()use($key,$adding,$limit,$write){
            $active=$key==='max_daily_workers'?$this->dw_active_count():$this->services()->people()->activeCount();
            if(!Capacity::allows((int)$active,(int)$adding,$limit))return 'seat_limit';
            return $write();
        },'busy',10);
    }

    /** How many more active employees fit in the plan; null: no limit (or the module is off or only observing). For showing only: license_seat_within() decides. */
    private function license_seats_left(){
        if(!$this->license_enabled() || !$this->license_config()->enforce())return null;
        $limit=$this->license_effective()->limit('max_employees');
        return $limit===null?null:max(0,(int)$limit-(int)$this->services()->people()->activeCount());
    }

    /** Whether the plan turns this feature off (docs/tasks/licensing-enforce.md §7). False while off or observing. */
    public function license_feature_locked($name){
        if(!$this->license_enabled() || !$this->license_config()->enforce())return false;
        if($this->ews_license_locked===null){
            $e=$this->license_effective();
            $this->ews_license_locked=$e->enforced?FeatureLocks::forcedOff($e->licence,FeatureLocks::knownFrom(array_keys(Options::all()))):[];
        }
        return in_array((string)$name,$this->ews_license_locked,true);
    }

    /** @return list<string> the features the plan turns off ([] while off or observing) */
    public function license_features_locked(){
        if(!$this->license_enabled() || !$this->license_config()->enforce())return [];
        $this->license_feature_locked('');
        return (array)$this->ews_license_locked;
    }

    /** pre_option_ews_feature_<name>: '0' when the plan turns it off, otherwise false (carry on). */
    public function license_feature_read($pre,$option=''){
        if($this->ews_license_feature_raw)return $pre;
        $name=substr((string)$option,strlen('ews_feature_'));
        return $this->license_feature_locked($name)?'0':$pre;
    }

    /** pre_update_option_ews_feature_<name>: a locked feature keeps the stored value (update_option sees no change). */
    public function license_feature_write($value,$old_value,$option=''){
        $name=substr((string)$option,strlen('ews_feature_'));
        return $this->license_feature_locked($name)?$old_value:$value;
    }

    /** Reads an option past the plan lock: the admin's stored choice. */
    private function license_feature_raw($option){
        $this->ews_license_feature_raw=true;
        try{ return $this->option($option); }
        finally{ $this->ews_license_feature_raw=false; }
    }

    /**
     * Planning in limited mode (3.32.5, docs/tasks/limited-schedule.md): why this schedule day may not be saved now, '' when it may.
     * Always '' outside limited mode: full saves as before, and blocked and setup never get this far. $old: the day's status now, null for none.
     */
    public function license_plan_refusal($employee_id,$date,$new,$old){
        if($this->license_mode()!=='limited')return '';
        $from=current_time('Y-m-d');
        // After midnight an overnight shift is still yesterday's, and Sign In asks for that day: empty, it can still be planned.
        if((string)$date<$from && (string)$old==='')$from=min($from,$this->attendance_day((int)$employee_id));
        $rule=function($status){ $type=$this->schedule_type_config((string)$status); return $type?(string)$type['attendance_rule']:null; };
        return LimitedPlan::refuses((string)$date,$from,(string)$new,$rule($new),$old===null?null:(string)$old,$rule($old));
    }

    /** The saved days an import would write over, read once and only in limited mode. @return array<int,array<string,string>> employee => date => status */
    public function license_plan_saved(array $dates){
        if($this->license_mode()!=='limited')return [];
        $from=gmdate('Y-m-d',strtotime(current_time('Y-m-d').' -1 day'));   // yesterday too: an overnight shift
        $dates=array_filter($dates,function($d)use($from){return (string)$d>=$from;});
        if(!$dates)return [];
        $out=[];
        foreach($this->services()->scheduleDays()->rowsBetween(min($dates),max($dates)) as $r)$out[(int)$r->employee_id][(string)$r->work_date]=(string)$r->status;
        return $out;
    }

    /** What a manager reads when a day was not saved for that reason. */
    public function license_plan_text(){
        return __('In limited mode the schedule can be planned from today on. Past days, leave and "Absent" are paused.','workforce-one');
    }

    /** A second layer for writes reached without admin-post (imports): stops unless the site runs in full mode, or in limited when it only plans. */
    private function license_writes_or_die($planning=false){
        $mode=$this->license_mode();
        if($mode==='full' || ($planning && $mode==='limited'))return;
        wp_die(esc_html($mode==='limited'?__('This action is paused while the subscription is in limited mode.','workforce-one'):$this->license_closed_text($mode)),'',['response'=>403]);
    }

    /** admin_init 0: admin-post actions and plugin pages (docs/tasks/licensing-enforce.md §4.1). */
    public function license_gate_admin(){
        if(defined('WP_CLI') && WP_CLI)return;
        $mode=$this->license_mode();
        if($mode==='full')return;
        global $pagenow;
        $script=isset($_SERVER['SCRIPT_FILENAME'])?basename((string)$_SERVER['SCRIPT_FILENAME']):''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- compared with a file name
        $post=$pagenow==='admin-post.php' || $script==='admin-post.php';
        if($post || wp_doing_ajax()){
            // The action exactly as core fires it: admin-post.php sanitizes it, admin-ajax.php does not.
            $raw=$_REQUEST['action']??''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- read as core reads it, compared with a fixed list
            if(!is_scalar($raw))return;   // core refuses it itself
            $action=$post?sanitize_text_field((string)$raw):(string)$raw;
            if($action==='')return;       // no action: not the plugin's
            if(!Policy::allowsAction($mode,$action))$this->license_refuse($mode,$action);
            return;
        }
        $page=isset($_GET['page']) && is_string($_GET['page'])?sanitize_key(wp_unslash($_GET['page'])):''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which page is open
        if(($mode==='blocked' || $mode==='setup') && strpos($page,'ews31')===0 && $page!=='ews31-subscription'){
            if($this->can('ews_manage_settings')){
                wp_safe_redirect(admin_url('admin.php?page=ews31-subscription'));
                exit;
            }
            wp_die(esc_html($this->license_closed_text($mode)),'',['response'=>403]);
        }
    }

    /** rest_request_before_callbacks 0: the plugin's own routes carry wfo_route (Api\Routes). */
    public function license_gate_rest($response,$handler,$request){
        if($response instanceof \WP_Error || !is_array($handler) || !isset($handler['wfo_route']))return $response;
        $mode=$this->license_mode();
        if(Policy::allowsRoute($mode,(string)$request->get_method(),(string)$handler['wfo_route']))return $response;
        $limited=$mode==='limited';
        if(($handler['wfo_kind']??'')==='native'){
            return new \WP_Error($limited?'subscription_limited':'subscription_blocked',$limited?__('This action is paused while the subscription is in limited mode.','workforce-one'):__('The subscription is suspended.','workforce-one'),
                ['status'=>403,'wfo_code'=>$limited?\WorkforceOne\Api\ErrorMap::SUBSCRIPTION_LIMITED:\WorkforceOne\Api\ErrorMap::SUBSCRIPTION_BLOCKED,'detail'=>$mode]);
        }
        return new \WP_Error($limited?'subscription_limited':'subscription_blocked',$limited?__('This action is paused while the subscription is in limited mode.','workforce-one'):__('The subscription is suspended.','workforce-one'),['status'=>403]);
    }

    /**
     * template_redirect 0 (§4.1): while suspended or being prepared the employee app and the kiosk show a full page,
     * the kiosk's code answers 403. The PWA manifest, service worker and offline page stay as they are.
     */
    public function license_gate_front(){
        $mode=$this->license_mode();
        if($mode!=='blocked' && $mode!=='setup')return;
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- which page is shown; nothing is saved
        if(isset($_GET['ews_kiosk']) && $this->presence_kiosk_authorized(absint($_GET['ews_kiosk']))==='')return;   // as today: the kiosk's own answer to a wrong key
        if(isset($_GET['ews_kiosk']) && isset($_GET['kiosk_payload'])){
            status_header(403);nocache_headers();header('Content-Type: text/plain; charset=utf-8');
            echo 'subscription';
            exit;
        }
        $kiosk=isset($_GET['ews_kiosk']);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if(!$kiosk && !$this->pwa_is_employee_app_page())return;
        nocache_headers();status_header(403);header('Content-Type: text/html; charset=utf-8');header('X-Robots-Tag: noindex, nofollow');
        $this->license_print_closed($mode,$kiosk);
        exit;
    }

    /** The full page of a suspended or preparing site (templates/subscription-closed.php). */
    private function license_print_closed($mode,$kiosk){
        $this->print_template('subscription-closed',[
            'mode'=>$mode,'kiosk'=>(bool)$kiosk,'company'=>(string)get_bloginfo('name'),
            'css_url'=>$this->plugin_url('assets/css/subscription-closed'.(is_rtl()?'-rtl':'').'.css').'?ver='.rawurlencode(EWS_VERSION),
            'logout_url'=>is_user_logged_in()?wp_logout_url():'',
            'admin_url'=>!$kiosk && is_user_logged_in() && $this->can('ews_manage_settings')?admin_url('admin.php?page=ews31-subscription'):'',
        ]);
    }

    /** all_admin_notices 0: the bar on the plugin's pages, and on the Dashboard for admins (§8). */
    public function license_admin_bar(){
        $screen=function_exists('get_current_screen')?get_current_screen():null;
        $id=$screen?(string)$screen->id:'';
        $plugin_page=strpos($id,'ews31')!==false;
        $admin=$this->can('ews_manage_settings');
        if(!$plugin_page && !($id==='dashboard' && $admin))return;
        echo $this->license_bar_html($admin); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped in license_bar_html()
    }

    /** The bar above the app's content ('' in plain full mode, and always while off or observing). */
    public function license_app_bar(){
        if(!$this->license_enabled() || !$this->license_config()->enforce())return '';
        return $this->license_bar_html(is_user_logged_in() && $this->can('ews_manage_settings'));
    }

    /** The notices (Notices::build) and the refusal line (wfo_sub), in words, escaped. */
    private function license_bar_html($admin){
        if(!$this->license_enabled() || !$this->license_config()->enforce())return '';
        $e=$this->license_effective();
        $counts=$admin?['employees'=>(int)$this->services()->people()->activeCount(),'daily_workers'=>(int)$this->dw_active_count()]:['employees'=>0,'daily_workers'=>0];
        $items=Notices::build($e,$counts,time(),(bool)$admin);
        $sub=isset($_GET['wfo_sub']) && is_string($_GET['wfo_sub'])?sanitize_key(wp_unslash($_GET['wfo_sub'])):''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the result shown after the redirect
        if($sub==='limited' || $sub==='blocked')array_unshift($items,['code'=>'refused_'.$sub,'tone'=>'warn','args'=>[]]);
        if(!$items)return '';
        wp_enqueue_style('workforce-one-subscription-bar',$this->plugin_url('assets/css/subscription-bar.css'),[],EWS_VERSION);
        wp_style_add_data('workforce-one-subscription-bar','rtl','replace');
        $day=function($t){ return wp_date((string)get_option('date_format'),(int)$t); };
        $page=admin_url('admin.php?page=ews31-subscription');
        $html='';
        foreach($items as $it){
            $a=$it['args'];
            $link='';
            switch($it['code']){
                case 'refused_limited': $text=__('This action is paused while the subscription is in limited mode.','workforce-one'); break;
                case 'refused_blocked': $text=__('This action is paused while the subscription is suspended.','workforce-one'); break;
                case 'limited_staff': $text=$this->can('ews_manage_attendance')?__('Some features are paused for now. Sign In / Out and planning the schedule work as usual.','workforce-one'):__('Some features are paused for now. Sign In / Out works as usual.','workforce-one'); break;
                case 'limited_unpaid': $text=__('Limited mode: the subscription is not paid. Sign in/out, breaks, planning the schedule and exports keep working; other changes are paused until payment.','workforce-one'); $link=__('Subscription','workforce-one'); break;
                /* translators: %s: a date */
                case 'suspend_soon': $text=sprintf(__('The site will be suspended on %s.','workforce-one'),$day($a['at'])); break;
                /* translators: %s: a date */
                case 'unconfirmed': $text=sprintf(__('We could not confirm the subscription with Workforce One since %s. Limited mode until the next successful check; attendance keeps working.','workforce-one'),$day($a['since'])); $link=__('Ask HQ now','workforce-one'); break;
                case 'unverified': $text=__('The saved subscription could not be verified, or none has arrived yet. Limited mode until the next successful check.','workforce-one'); $link=__('Ask HQ now','workforce-one'); break;
                /* translators: %s: a date */
                case 'first_wait': $text=sprintf(__('This site has not received its subscription yet. If none arrives by %s, limited mode starts.','workforce-one'),$day($a['at'])); $link=__('Subscription','workforce-one'); break;
                /* translators: 1: a date, 2: a number of days */
                case 'due_soon': $text=sprintf(_n('Payment is overdue. Limited mode starts on %1$s (in %2$s day).','Payment is overdue. Limited mode starts on %1$s (in %2$s days).',(int)$a['days'],'workforce-one'),$day($a['at']),number_format_i18n((int)$a['days'])); $link=__('Subscription','workforce-one'); break;
                /* translators: %s: a date */
                case 'trial_ending': $text=sprintf(__('Your free trial ends on %s. After that the site runs in limited mode.','workforce-one'),$day($a['at'])); $link=__('Subscription','workforce-one'); break;
                /* translators: 1: active employees, 2: the plan's limit */
                case 'over_employees': $text=sprintf(__('%1$s active employees; your plan allows %2$s. Existing employees keep working; adding is paused.','workforce-one'),number_format_i18n((int)$a['count']),number_format_i18n((int)$a['limit'])); break;
                /* translators: 1: active daily workers, 2: the plan's limit */
                case 'over_daily_workers': $text=sprintf(__('%1$s active daily workers; your plan allows %2$s. Existing workers keep working; adding is paused.','workforce-one'),number_format_i18n((int)$a['count']),number_format_i18n((int)$a['limit'])); break;
                default: continue 2;
            }
            $icon=$it['tone']==='info'?'info':'alert';
            $html.='<div class="wfo-subbar is-'.esc_attr($it['tone']).'" role="status">'.Icons::svg($icon,18,2).'<p>'.esc_html($text)
                .($link!=='' && $admin?' <a href="'.esc_url($page).'">'.esc_html($link).'</a>':'').'</p></div>';
        }
        return $html!==''?'<div class="wfo-subbars">'.$html.'</div>':'';
    }

    /** For the app's shortcodes on any other page: the same message, inside the page, while suspended or being prepared. */
    public function license_closed_box(){
        $mode=$this->license_mode();
        if($mode!=='blocked' && $mode!=='setup')return '';
        return '<div class="ews-card" role="status" style="padding:24px;text-align:center"><p>'.esc_html($this->license_closed_text($mode)).'</p></div>';
    }

    /** Each scheduled job at the earliest priority: a job the mode does not run is removed for this request. */
    public function license_gate_cron(){
        $hook=current_action();
        if(!$this->license_job_runs($hook))remove_all_actions($hook);
    }

    /** Refuses an admin-post action (docs/tasks/licensing-enforce.md §4.3). */
    private function license_refuse($mode,$action){
        $limited=$mode==='limited';
        $code=$limited?'subscription_limited':'subscription_blocked';
        $json=isset($_SERVER['HTTP_X_WFO_OFFLINE']) || wp_is_json_request() || wp_doing_ajax();
        if($action==='ews_offline_press' && $json){
            // The queued presses get an answer the app shows and drops, as when offline mode is off.
            $body=json_decode((string)file_get_contents('php://input'),true);
            $presses=is_array($body) && is_array($body['presses']??null)?array_slice($body['presses'],0,\WorkforceOne\Attendance\OfflinePressRules::QUEUE):[];
            wp_send_json(['ok'=>true,'results'=>array_map(function($p)use($mode){
                $pl=is_array($p)?json_decode((string)($p['payload']??''),true):null;
                return ['uuid'=>is_array($pl)?(string)($pl['uuid']??''):'','outcome'=>'subscription','message'=>$mode==='setup'?__('Not recorded: the site is being prepared.','workforce-one'):__('Not recorded: the subscription is suspended.','workforce-one')];
            },$presses)]);
        }
        if($json)wp_send_json(['ok'=>false,'error'=>$code],403);
        $back=wp_get_referer();
        if(!$back)$back=is_user_logged_in() && $this->can('ews_manage_settings')?admin_url('admin.php?page=ews31-subscription'):$this->app_home_url();
        wp_safe_redirect(add_query_arg('wfo_sub',$limited?'limited':'blocked',$back),303);
        exit;
    }

    /** The one line shown to someone who cannot open a page while the site is suspended or being prepared. */
    private function license_closed_text($mode){
        return $mode==='setup'?__('Your Workforce One site is being prepared. Please try again a little later.','workforce-one')
                              :__("This company's Workforce One subscription is suspended. Please contact your administrator.",'workforce-one');
    }

    /** The cron event (and its one retry). Never throws: a failure is recorded, the site carries on. */
    public function license_tick($why='cron'){
        if(!$this->license_enabled())return;
        try{
            $before=$this->license_applied_record();
            $outcome=$this->services()->licensing()->check($this->license_config(),$this->license_facts(),$why==='retry'?'retry':'cron');
            if($outcome->retryAt!==null && !wp_next_scheduled('ews_license_tick',['retry'])){
                wp_schedule_single_event($outcome->retryAt,'ews_license_tick',['retry']);
            }
            $this->license_after_check($before);
        }catch(\Throwable $e){
            $this->license_internal_error($e);
        }
    }

    /** @return string the mode the last check reported as applied ('' before the first) */
    private function license_applied_record(){
        $state=get_option('ews_license_state');
        return is_array($state) && isset($state['applied']['mode'])?(string)$state['applied']['mode']:'';
    }

    /**
     * Phase 5, after each check while enforcing: an Audit Log row when the applied mode changed, a check every hour while
     * the site is not in full mode (or the next mode is less than 12 hours away), and one at the moment the result
     * changes by itself (next_at, exp), so a payment made just before is seen at once.
     */
    private function license_after_check($before){
        if(!$this->license_config()->enforce())return;
        wp_cache_delete('ews_license_state','options');
        $this->ews_license_effective=null;
        $this->ews_license_locked=null;
        $e=$this->license_effective();
        // The mode the site runs in now, after the reply (not the one it reported before it): the Subscription page's
        // "Since", and an Audit Log row when it changed.
        $after=$e->reported();
        if($after!==$before){
            $now=time();
            (new WordPressStateStore())->update(function($s)use($after,$now){ $s['applied']=['mode'=>$after,'at'=>$now]; return $s; });
            $this->audit('license_mode','licensing',0,$before===''?'applied: '.$after:'applied: '.$before.' → '.$after);
        }
        $now=time();
        if(($e->applied()!=='full' || ($e->nextAt!==null && $e->nextAt-$now<=43200)) && !wp_next_scheduled('ews_license_tick',['soon'])){
            wp_schedule_single_event($now+HOUR_IN_SECONDS,'ews_license_tick',['soon']);
        }
        if($e->changesAt!==null && $e->changesAt>$now){
            $at=wp_next_scheduled('ews_license_tick',['at']);
            if($at && $at>$e->changesAt+60){ wp_unschedule_event($at,'ews_license_tick',['at']); $at=false; }   // the change moved earlier
            if(!$at)wp_schedule_single_event($e->changesAt+60,'ews_license_tick',['at']);
        }
    }

    /** What the site reports to HQ. @return array{employees:int, daily_workers:int, plugin_version:string, wp:string, php:string} */
    private function license_facts(){
        return [
            'employees'      => $this->services()->people()->activeCount(),
            'daily_workers'  => $this->dw_active_count(),
            'plugin_version' => EWS_VERSION,
            'wp'             => (string)get_bloginfo('version'),
            'php'            => CheckBody::cleanPhp(PHP_MAJOR_VERSION,PHP_MINOR_VERSION,PHP_RELEASE_VERSION),
            // Phase 5: "none" while observing, the applied mode while enforcing.
            'mode_applied'   => $this->license_config()->enforce()?$this->license_effective()->reported():'none',
        ];
    }

    private function license_internal_error(\Throwable $e){
        try{
            $this->services()->licensing()->recordInternal(substr((string)preg_replace('/[^A-Za-z0-9_\\\\]/','',get_class($e)),0,80));
        }catch(\Throwable $ignored){
            // nothing more to do: the site carries on
        }
        if(defined('WP_DEBUG') && WP_DEBUG)error_log('Workforce One licensing: '.get_class($e)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- the class only, never the key or the token.
    }

    /** wp-admin → Settings → Subscription: what HQ last said, and what this site sent (mockup docs/mockups/subscription/). */
    public function admin_subscription(){
        if(!$this->license_enabled() || !$this->can('ews_manage_settings'))wp_die(esc_html__('Not available.','workforce-one'),'',['response'=>403]);
        $state=get_option('ews_license_state');
        $state=is_array($state)?$state:[];
        $features=[];
        $payload=isset($state['payload']['features']) && is_array($state['payload']['features'])?$state['payload']['features']:[];
        foreach(array_keys($payload) as $name){
            $option='ews_feature_'.sanitize_key((string)$name);
            $features[(string)$name]=Options::has($option) && (bool)$this->license_feature_raw($option);
        }
        // Phase 5: only the licence verified again now is shown (an edited payload counts for nothing).
        $effective=$this->license_effective();
        if(isset($state['payload']))$state['payload']=$effective->licence?$effective->licence->toArray():null;
        $view=SubscriptionView::build($state,$this->license_config(),$this->services()->people()->activeCount(),$this->dw_active_count(),$features,time());
        $labels=[];
        foreach($view['features'] as $f){
            $all=Options::all()['ews_feature_'.$f['name']]??null;
            $labels[$f['name']]=is_array($all) && isset($all['label'])?(string)$all['label']:$f['name'];
        }
        $done=sanitize_key(wp_unslash($_GET['license_done']??'')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the outcome shown after the redirect, display only
        $this->print_template('admin/subscription',['v'=>$view,'feature_labels'=>$labels,'done'=>$done,'post_url'=>admin_url('admin-post.php'),
            'when'=>function($t){ return $t>0?wp_date(get_option('date_format').' '.get_option('time_format'),(int)$t):'—'; },
            'applied'=>['enforce'=>$this->license_config()->enforce(),'mode'=>$effective->mode,'reason'=>$effective->reason,'enforced'=>$effective->enforced,
                'applied'=>$effective->applied(),'next_mode'=>$effective->nextMode,'next_at'=>$effective->nextAt,'since'=>isset($state['applied']['at'])?(int)$state['applied']['at']:0],
            'exports'=>$this->license_exports(),
            // HQ sends the period end as a day (YYYY-MM-DD), not a timestamp.
            'day'=>function($d){ $x=\DateTimeImmutable::createFromFormat('!Y-m-d',(string)$d,wp_timezone()); return $x?wp_date(get_option('date_format'),$x->getTimestamp()):(string)$d; }]);
    }

    /** The downloads that stay while suspended (each handler checks its own capability). @return list<array{0:string,1:string}> */
    private function license_exports(){
        $post=admin_url('admin-post.php');
        $today=current_time('Y-m-d');
        $from=wp_date('Y-m-d',time()-90*DAY_IN_SECONDS);
        return [
            [__('Employees','workforce-one'),wp_nonce_url(add_query_arg('action','ews31_employee_details_export',$post),'ews31_employee_details_export')],
            [__('Organization chart','workforce-one'),wp_nonce_url(add_query_arg('action','ews_org_export',$post),'ews_org_export')],
            [__('Sign in / out, last 90 days (CSV)','workforce-one'),wp_nonce_url(add_query_arg(['action'=>'ews31_time_csv','start'=>$from,'end'=>$today],$post),'ews31_time_csv')],
            [__('Settings','workforce-one'),wp_nonce_url(add_query_arg('action','ews_settings_export',$post),'ews_settings_export')],
        ];
    }

    /** "Ask HQ now" (admin-post ews_license_refresh): one check, then back to the page. */
    public function license_refresh(){
        if(!$this->can('ews_manage_settings'))wp_die(esc_html__('Access denied','workforce-one'),'',['response'=>403]);
        check_admin_referer('ews_license_refresh');
        if(!$this->license_enabled())wp_die(esc_html__('Not available.','workforce-one'),'',['response'=>403]);
        $back=admin_url('admin.php?page=ews31-subscription');
        $state=get_option('ews_license_state');
        if(!SubscriptionView::canAsk(is_array($state)?$state:[],time())['allowed']){
            wp_safe_redirect(add_query_arg('license_done','wait',$back));exit;
        }
        try{
            $before=$this->license_applied_record();
            $outcome=$this->services()->licensing()->check($this->license_config(),$this->license_facts(),'button');
            $done=$outcome->result;
            if($done!=='wait')$this->license_after_check($before);
            // A first HQ failure from the button gets its one retry too, as from the schedule.
            if($outcome->retryAt!==null && !wp_next_scheduled('ews_license_tick',['retry'])){
                wp_schedule_single_event($outcome->retryAt,'ews_license_tick',['retry']);
            }
        }catch(\Throwable $e){
            $this->license_internal_error($e);
            $done='internal';
        }
        wp_safe_redirect(add_query_arg('license_done',$done,$back));exit;
    }
}
