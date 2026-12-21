<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Licensing\Config;
use WorkforceOne\Licensing\CheckBody;
use WorkforceOne\Licensing\Data\ConstantsConfig;
use WorkforceOne\Licensing\Hooks as LicenseHooks;
use WorkforceOne\Licensing\SubscriptionView;
use WorkforceOne\Settings\Options;

/**
 * Licensing, phase 4 (3.31.197, docs/tasks/licensing-observe.md; mockup docs/mockups/subscription/): the site checks in
 * with Workforce One HQ every 12 hours and keeps the signed licence. Observe only: nothing is enforced. Everything here is
 * off unless WFO_HQ_URL is set in wp-config.php: no hook, no cron, no menu, no option written, no HTTP.
 * The rules are src/Licensing; this trait is their controller.
 */
trait EWS_Licensing_Trait {

    public function license_enabled(){ return ConstantsConfig::switchedOn(); }

    /** From the constructor. Off: only removes a leftover event (WFO_HQ_URL taken out). */
    public function license_boot(){
        if(!$this->license_enabled()){
            if(wp_next_scheduled('ews_license_tick'))wp_unschedule_hook('ews_license_tick');
            return;
        }
        LicenseHooks::register($this);
        if(!wp_next_scheduled('ews_license_tick')){
            // WordPress's own 12-hour schedule; the first check within the hour, at a random minute (random_int: wp_rand() is
            // pluggable, not loaded yet while plugins load) so the companies
            // on one server do not all ask HQ at once.
            wp_schedule_event(time()+60+random_int(0,3600),'twicedaily','ews_license_tick');
        }
    }

    public function license_config(){ return Config::fromValues(ConstantsConfig::values()); }

    /** The cron event (and its one retry). Never throws: a failure is recorded, the site carries on. */
    public function license_tick($why='cron'){
        if(!$this->license_enabled())return;
        try{
            $outcome=$this->services()->licensing()->check($this->license_config(),$this->license_facts(),$why==='retry'?'retry':'cron');
            if($outcome->retryAt!==null && !wp_next_scheduled('ews_license_tick',['retry'])){
                wp_schedule_single_event($outcome->retryAt,'ews_license_tick',['retry']);
            }
        }catch(\Throwable $e){
            $this->license_internal_error($e);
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
            $features[(string)$name]=Options::has($option) && (bool)$this->option($option);
        }
        $view=SubscriptionView::build($state,$this->license_config(),$this->services()->people()->activeCount(),$this->dw_active_count(),$features,time());
        $labels=[];
        foreach($view['features'] as $f){
            $all=Options::all()['ews_feature_'.$f['name']]??null;
            $labels[$f['name']]=is_array($all) && isset($all['label'])?(string)$all['label']:$f['name'];
        }
        $done=sanitize_key(wp_unslash($_GET['license_done']??'')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the outcome shown after the redirect, display only
        $this->print_template('admin/subscription',['v'=>$view,'feature_labels'=>$labels,'done'=>$done,'post_url'=>admin_url('admin-post.php'),
            'when'=>function($t){ return $t>0?wp_date(get_option('date_format').' '.get_option('time_format'),(int)$t):'—'; },
            // HQ sends the period end as a day (YYYY-MM-DD), not a timestamp.
            'day'=>function($d){ $x=\DateTimeImmutable::createFromFormat('!Y-m-d',(string)$d,wp_timezone()); return $x?wp_date(get_option('date_format'),$x->getTimestamp()):(string)$d; }]);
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
            $outcome=$this->services()->licensing()->check($this->license_config(),$this->license_facts(),'button');
            $done=$outcome->result;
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
