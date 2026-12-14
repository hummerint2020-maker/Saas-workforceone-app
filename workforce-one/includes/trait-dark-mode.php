<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Settings\Appearance;

/**
 * Dark mode in the employee app (3.31.194, docs/tasks/dark-mode.md). Off by default (Features → App →
 * Dark mode); while off nothing here adds anything to a page.
 *
 * On: the app page says which theme to use with data-wfo-theme on <html> and on the app's wrapper:
 * - the employee's choice in My Profile (user meta ews_app_theme: light | dark; none = system);
 * - "system" (follow the phone) for the login and for an employee who has not chosen.
 * The dark colours come from wp-admin → Appearance (Appearance::darkCss(), added to the app's inline
 * style), so they are there at first paint. The installed app's offline page reads the choice the app
 * saved on the phone (localStorage ewsAppTheme). Behaviour: tests/e2e_dark_mode.py, tests/dark_mode_browser.js.
 */
trait EWS_Dark_Mode_Trait {

    private function dark_mode_enabled(){
        return (bool)(int)$this->option('ews_feature_dark_mode');
    }

    /** 'light' | 'dark' | 'system', or '' while dark mode is off. */
    private function app_theme(){
        if(!$this->dark_mode_enabled())return '';
        if(!is_user_logged_in())return 'system';
        $t=(string)get_user_meta(get_current_user_id(),'ews_app_theme',true);
        return in_array($t,['light','dark'],true)?$t:'system';
    }

    /** The dark colours for the app's inline style ('' while off). */
    private function dark_mode_css(){
        return $this->dark_mode_enabled()?Appearance::darkCss($this->appearance()):'';
    }

    /** language_attributes: data-wfo-theme on the app page's <html>. */
    public function dark_mode_html_attr($out){
        if(is_admin()||!$this->pwa_is_employee_app_page())return $out;
        $t=$this->app_theme();
        return $t===''?$out:$out.' data-wfo-theme="'.esc_attr($t).'"';
    }

    /**
     * The phone's status-bar colour in dark (the dark header colour), for templates/pwa/head.php.
     * @return array{theme:string,color:string} theme '' while off
     */
    private function dark_mode_theme_color(){
        $t=$this->app_theme();
        if($t===''||$t==='light')return ['theme'=>'','color'=>''];
        return ['theme'=>$t,'color'=>Appearance::darkPalette($this->appearance())['header_start']];
    }

    /** My Profile → Appearance: Light, Dark or Same as phone. */
    public function profile_theme_save(){
        if(!is_user_logged_in())wp_die('You must be logged in.');
        if(!isset($_POST['_wpnonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])),'ews_profile_theme_save'))wp_die('Security check failed.');
        $redirect=remove_query_arg(['profile_updated','profile_error'],wp_get_referer()?:$this->app_home_url());
        if(!$this->dark_mode_enabled()){
            wp_safe_redirect(add_query_arg(['ews_view'=>'profile','profile_error'=>'theme_off'],$redirect));exit;
        }
        $t=sanitize_key(wp_unslash($_POST['app_theme']??''));
        if(!in_array($t,['light','dark','system'],true)){
            wp_safe_redirect(add_query_arg(['ews_view'=>'profile','profile_error'=>'theme'],$redirect));exit;
        }
        if($t==='system')delete_user_meta(get_current_user_id(),'ews_app_theme');
        else update_user_meta(get_current_user_id(),'ews_app_theme',$t);
        wp_safe_redirect(add_query_arg(['ews_view'=>'profile','profile_updated'=>'theme'],$redirect));exit;
    }
}
