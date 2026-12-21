<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Licensing\Config;
use WorkforceOne\Licensing\CheckBody;
use WorkforceOne\Licensing\Data\ConstantsConfig;
use WorkforceOne\Licensing\Hooks as LicenseHooks;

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
        $state=get_option('ews_license_state');
        $state=is_array($state)?$state:[];
        $state['v']=1;
        $state['attempt_at']=time();
        $state['result']='internal';
        $state['reason']=substr(preg_replace('/[^A-Za-z0-9_\\\\]/','',get_class($e)),0,80);
        update_option('ews_license_state',$state,false);
        if(defined('WP_DEBUG') && WP_DEBUG)error_log('Workforce One licensing: '.get_class($e)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- the class only, never the key or the token.
    }
}
