<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Achievements\{ManualGrant,MonthRules,Season,YearCard};

/**
 * wp-admin "Achievements": feature switch, progress overview, manual grants, and removing an award
 * (from the employee profile). Rules: src/Achievements/ManualGrant.php.
 * Behaviour: tests/e2e_achievements.py.
 */
trait EWS_Achievements_Admin_Trait {

    private function achievements_admin_redirect($args){
        wp_safe_redirect(add_query_arg($args,admin_url('admin.php?page=ews31-achievements')));
        exit;
    }

    /** The first season if it were turned on now. */
    private function achievement_season_next(){return Season::fromWhenOn((int)$this->option('ews_achievements_season_from'),(string)$this->option('ews_achievements_season_off'),current_time('Y-m-d'));}

    /** One progress column for the template, or null when the filter hides it. */
    private function achievements_admin_cell($p,$category,$defs,$show){
        if(!$show)return null;
        if(empty($p['achievement']))return ['achievement'=>null];
        $progress=ManualGrant::progress((int)$p['current'],(int)$p['target']);
        $earned=[];
        foreach($defs as $d)if($d->category===$category && isset($p['earned'][(int)$d->id]))$earned[]=$d->icon.' '.$d->name;
        return ['achievement'=>$p['achievement']->icon.' '.$p['achievement']->name,'current'=>(int)$p['current'],'target'=>(int)$p['target'],'remaining'=>(int)$p['remaining'],'pct'=>$progress['pct'],'near'=>$progress['near'],'earned'=>$earned];
    }

    public function admin_achievements(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        if(!$this->can('ews_manage_settings'))wp_die('Access denied.');
        global $wpdb;
        $this->ensure_achievements_schema();
        $enabled=$this->achievements_enabled();
        $search=sanitize_text_field(wp_unslash($_GET['achievement_search']??''));
        $type=sanitize_key($_GET['achievement_type']??'all');
        if(!in_array($type,['all','attendance','swap'],true))$type='all';
        $sql="SELECT id,name,domain_name FROM {$this->employees} WHERE active=1";
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared -- the SQL is fixed text and prepare() fragments built in this function
        if($search!==''){$like='%'.$wpdb->esc_like($search).'%';$sql=$wpdb->prepare($sql." AND (name LIKE %s OR domain_name LIKE %s)",$like,$like);}
        $employees=(array)$wpdb->get_results($sql." ORDER BY name ASC");
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared
        $defs=(array)$wpdb->get_results("SELECT * FROM {$wpdb->prefix}ews_achievements WHERE active=1 ORDER BY sort_order ASC,id ASC");
        $rows=[];$stats=['tracked'=>0,'near'=>0,'earned'=>0];
        foreach($enabled?$this->achievement_admin_progress_data($employees,$defs):[] as $p){
            $stats['tracked']++;
            $stats['earned']+=(int)$p['awards'];   // both columns carry all of the person's awards: counted once (3.31.216)
            $att=$this->achievements_admin_cell($p['attendance'],'attendance',$defs,true);
            $swap=$this->achievements_admin_cell($p['swap'],'collaboration',$defs,true);
            foreach([$att,$swap] as $c)if(!empty($c['near']))$stats['near']++;
            $e=$p['employee'];$initials='';
            foreach(preg_split('/\s+/',trim((string)$e->name)) as $part)if($part!=='')$initials.=mb_strtoupper(mb_substr($part,0,1));
            $rows[]=['name'=>$e->name,'domain'=>$e->domain_name?:'Employee','initials'=>mb_substr($initials,0,2)?:'?',
                'attendance'=>$type==='swap'?null:$att,'swap'=>$type==='attendance'?null:$swap];
        }
        $error=sanitize_key($_GET['achievement_error']??'');
        $this->print_template('admin/achievements',[
            'enabled'=>$enabled,'season'=>(bool)$this->option('ews_achievements_season'),'season_from'=>$this->achievement_season_from()?:$this->achievement_season_next(),'year_card'=>(bool)$this->option('ews_achievements_year_card'),'year_next'=>YearCard::next(current_time('Y-m-d')),
            'year_preview'=>$enabled&&$this->current_employee()?add_query_arg('wfo_year_preview','1',$this->app_home_url()):'',
            'progress_on'=>(bool)$this->option('ews_achievements_progress'),'best_on'=>$this->achievement_best_on(),'art_on'=>(bool)$this->option('ews_achievements_art'),
            'month_on'=>(bool)$this->option('ews_achievements_full_month'),'month_from'=>date_i18n('F Y',strtotime(($this->option('ews_achievements_full_month') && $this->option('ews_achievements_full_month_from')?(string)$this->option('ews_achievements_full_month_from'):MonthRules::firstFor($this->achievement_today())).'-15 12:00:00')),
            'search'=>$search,'progress_type'=>$type,'stats'=>$stats,'rows'=>$rows,'employees'=>$employees,
            // Manual grants are stored as definitions too; they are not automatic achievements.
            'automatic'=>array_values(array_filter($defs,function($d){return in_array($d->rule_type,['streak','swap_milestone'],true);})),
            'icons'=>ManualGrant::ICONS,'styles'=>ManualGrant::STYLES,
            'notice'=>ManualGrant::noticeMessage(sanitize_key($_GET['achievement_notice']??'')),
            'error'=>$error!==''?ManualGrant::errorMessage($error):null,
            'page_url'=>admin_url('admin.php?page=ews31-achievements'),'post_url'=>admin_url('admin-post.php'),
        ]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    public function achievements_settings_save(){
        if(!$this->can('ews_manage_settings'))wp_die('Access denied.');
        check_admin_referer('ews_achievements_settings_save');
        $enabled=!empty($_POST['achievements_enabled']);
        update_option('ews_feature_achievements',$enabled,false);
        $this->audit('achievement_feature_update','settings',0,$enabled?'enabled':'disabled');
        // Only a form that shows the season's box may change it.
        if(!empty($_POST['season_shown'])){
            $on=!empty($_POST['achievements_season']);$was=(bool)$this->option('ews_achievements_season');
            if($on!==$was){
                if($on)update_option('ews_achievements_season_from',$this->achievement_season_next(),false);
                else update_option('ews_achievements_season_off',current_time('Y-m-d'),false);
                update_option('ews_achievements_season',$on,false);
                if($on)$this->achievements_season_started();
                $this->audit('achievement_season_update','settings',0,$on?'on, first season '.(int)$this->option('ews_achievements_season_from'):'off');
            }
        }
        // The same for the others: the Year in review card (3.31.217), the progress, Beat your best and the drawn badges (3.31.218), the full month (3.31.219).
        foreach(['year_card'=>'ews_achievements_year_card','progress'=>'ews_achievements_progress','beat_best'=>'ews_achievements_beat_best','art'=>'ews_achievements_art','full_month'=>'ews_achievements_full_month'] as $k=>$option){
            if(empty($_POST[$k.'_shown']))continue;
            $on=!empty($_POST['achievements_'.$k]);
            if($on===(bool)$this->option($option))continue;
            update_option($option,$on,$k==='full_month');   // this one is asked on every page: autoloaded
            if($k==='beat_best' && $on)delete_metadata('user',0,$this->achievement_best_key(),'',true);   // corrections made while it was off were not noticed
            if($k==='full_month')$this->achievement_month_switched($on);
            $this->audit('achievement_'.$k.'_update','settings',0,$on?'enabled':'disabled');
        }
        $this->achievements_admin_redirect(['achievement_notice'=>'saved']);
    }

    public function achievement_manual_grant(){
        if(!$this->can('ews_manage_settings'))wp_die('Access denied.');
        check_admin_referer('ews_achievement_manual_grant');
        global $wpdb;
        $employee_id=absint($_POST['employee_id']??0);
        [$v,$error]=ManualGrant::check([
            'name'=>sanitize_text_field(wp_unslash($_POST['achievement_name']??'')),
            'description'=>sanitize_textarea_field(wp_unslash($_POST['achievement_description']??'')),
            'icon'=>(string)wp_unslash($_POST['achievement_icon']??''), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by ManualGrant::check()
            'style'=>sanitize_key($_POST['badge_style']??''),
            'employee_found'=>$employee_id&&(bool)$this->people_active_id($employee_id),
            'enabled'=>$this->achievements_enabled(),
        ]);
        if($error)$this->achievements_admin_redirect(['achievement_error'=>$error]);
        if(!$this->create_manual_achievement($employee_id,$v['name'],$v['description'],$v['icon'],$v['style']))$this->achievements_admin_redirect(['achievement_error'=>'save']);
        $this->achievements_admin_redirect(['achievement_notice'=>'granted']);
    }

    /** Removes one earned award (link on the employee profile). A manual achievement's definition is retired with it. */
    public function achievement_award_delete(){
        if(!$this->can('ews_manage_settings'))wp_die('Access denied.');
        $award_id=absint($_GET['award_id']??0);
        $employee_id=absint($_GET['employee_id']??0);
        check_admin_referer('ews_achievement_award_delete_'.$award_id);
        global $wpdb;
        $awards=$wpdb->prefix.'ews_employee_achievements';$defs=$wpdb->prefix.'ews_achievements';
        $row=$wpdb->get_row($wpdb->prepare("SELECT a.id,a.achievement_id,a.period,d.name,d.slug,d.rule_type FROM %i a INNER JOIN %i d ON d.id=a.achievement_id WHERE a.id=%d AND a.employee_id=%d LIMIT 1",$awards,$defs,$award_id,$employee_id));
        if(!$row)wp_die('Achievement award not found.');
        if($wpdb->delete($awards,['id'=>$award_id,'employee_id'=>$employee_id],['%d','%d'])===false)wp_die('Could not delete the achievement award.');
        if($row->rule_type==='manual'){
            $wpdb->update($defs,['active'=>0],['id'=>(int)$row->achievement_id],['%d'],['%d']);
            $this->invalidate_achievement_definitions_cache();
        }
        $name=$this->people_name($employee_id)?:'Employee #'.$employee_id;
        $this->audit('achievement_award_deleted','employee_achievement',$award_id,sprintf('%s achievement award removed: %s (%s)',$name,$row->name,$row->slug).(MonthRules::is($row)?' '.$row->period:''));
        wp_safe_redirect(add_query_arg(['page'=>'ews31-employee-profile','employee_id'=>$employee_id,'achievement_deleted'=>1],admin_url('admin.php')));
        exit;
    }
}
