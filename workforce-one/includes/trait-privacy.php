<?php
if (!defined('ABSPATH')) exit;

/*
 * Privacy & data retention.
 *
 * - Location retention: after N days, the raw GPS coordinates, accuracy, device
 *   timestamp and IP address are removed from attendance logs. The attendance
 *   record itself (date, time, inside/outside status, distance) is kept.
 * - Face data of inactive employees: biometric templates of archived employees
 *   are deleted by the daily cleanup.
 * - Uninstall: all plugin data is removed only when the administrator opts in
 *   (see uninstall.php).
 */
trait EWS_Privacy_Trait {

    private function privacy_location_retention_days(){
        return max(0,min(3650,(int)$this->option('ews_location_retention_days')));
    }

    private function privacy_face_delete_inactive(){
        return (int)$this->option('ews_face_delete_inactive')===1;
    }

    private function privacy_schedule(){
        if(wp_next_scheduled('ews_privacy_cleanup')===false) wp_schedule_event(time()+900,'daily','ews_privacy_cleanup');
    }

    public function privacy_cleanup_cron(){
        global $wpdb;
        // Leave attachments (3.31.174): files kept their months after the leave are deleted, also with the feature off.
        $this->leave_files_purge();
        $this->announce_purge_drafts();   // announcements (3.31.205): drafts nobody touched for a week
        $this->journey_purge();   // employee journey (3.31.222): those who declined, after six months
        $days=$this->privacy_location_retention_days();
        if($days>0){
            $cutoff=gmdate('Y-m-d H:i:s',current_time('timestamp')-$days*DAY_IN_SECONDS);
            // Batched so a large backlog cannot lock the table for long.
            for($i=0;$i<50;$i++){
                $n=$wpdb->query($wpdb->prepare("UPDATE %i SET latitude=NULL,longitude=NULL,accuracy=NULL,location_timestamp=NULL,ip_address=NULL
                     WHERE event_at<%s AND (latitude IS NOT NULL OR longitude IS NOT NULL OR ip_address IS NOT NULL) LIMIT 1000",$this->time_logs,$cutoff));
                if(!$n)break;
            }
        }
        if($this->privacy_face_delete_inactive()){
            $faces=$wpdb->prefix.'ews_face_profiles';
            $ids=$wpdb->get_col($wpdb->prepare("SELECT f.employee_id FROM %i f LEFT JOIN %i e ON e.id=f.employee_id WHERE e.id IS NULL OR e.active=0",$faces,$this->employees));
            if($ids){
                $requests=$this->option('ews_face_reset_requests');
                foreach($ids as $id){
                    $id=(int)$id;
                    if($this->face_delete_template($id)){
                        if(is_array($requests))unset($requests[$id]);
                        $this->audit('face_profile_deleted','employee',$id,'Retention policy: employee inactive');
                    }
                }
                if(is_array($requests))update_option('ews_face_reset_requests',$requests,false);
            }
        }
        update_option('ews_privacy_cleanup_last_run',current_time('mysql'),false);
    }

    /**
     * The Privacy card's HTML. $part 'all': as the classic page shows it (unchanged); 'privacy': without "Delete all data" (the new page,
     * 3.31.185, gives that its own card for a site administrator: 'uninstall').
     */
    private function privacy_settings_section($part='all'){
        if($part==='uninstall'){
            return '<div class="wfo-feature-section"><div><div class="wfo-feature-title">'.esc_html__('Delete all data when the plugin is deleted','workforce-one').'</div><div class="wfo-feature-desc">'.esc_html__('Only a site administrator can change this.','workforce-one').'</div></div>'
                .'<input type="hidden" name="uninstall_present" value="1">'.$this->privacy_uninstall_field(false).'</div>';
        }
        $days=$this->privacy_location_retention_days();
        $face=$this->privacy_face_delete_inactive()?1:0;
        $last=$this->option('ews_privacy_cleanup_last_run');
        $choices=[0=>__('Keep indefinitely','workforce-one'),30=>__('30 days','workforce-one'),90=>__('90 days','workforce-one'),180=>__('180 days','workforce-one'),365=>__('1 year','workforce-one'),730=>__('2 years','workforce-one')];
        /* translators: %d: number of days */
        if(!isset($choices[$days]))$choices[$days]=sprintf(__('%d days','workforce-one'),$days);
        $html='<div class="wfo-feature-section"><div><div class="wfo-feature-title">'.esc_html__('Privacy & Data Retention','workforce-one').'</div><div class="wfo-feature-desc">'.esc_html__('Attendance collects location, IP address and (when Face Sign In is used) biometric face templates. Limit how long this personal data is kept.','workforce-one').'</div></div>';
        $html.='<p><label>'.esc_html__('Remove GPS coordinates and IP address from attendance logs after','workforce-one').' <select name="location_retention_days">';
        foreach($choices as $v=>$label)$html.='<option value="'.(int)$v.'" '.selected($days,$v,false).'>'.esc_html($label).'</option>';
        $html.='</select></label><br><span class="description">'.esc_html__('The attendance record, time and inside/outside status are kept.','workforce-one').'</span></p>';
        $html.='<p><label><input type="checkbox" name="face_delete_inactive" value="1" '.checked($face,1,false).'> '.esc_html__('Delete face templates of inactive (archived) employees','workforce-one').'</label></p>';
        if($part==='all')$html.=$this->privacy_uninstall_field(true);
        if($last)$html.='<p class="description">'.esc_html__('Last cleanup run:','workforce-one').' '.esc_html($last).'</p>';
        $html.='</div>';
        return $html;
    }

    /**
     * "Delete all data when the plugin is deleted" (owner, 2026-12-11): a site administrator only, with a warning, and switching it on is
     * confirmed. $box: the classic page's own confirmation box (the new layout asks in its dialog instead). Someone else sees its state.
     */
    private function privacy_uninstall_field($box){
        $on=(int)$this->option('ews_delete_data_on_uninstall')===1;
        $warn='<div class="notice notice-error inline wfo-uninstall-warn"><p><strong>'.esc_html__('Warning:','workforce-one').'</strong> '.esc_html__('when the plugin is deleted, every Workforce One table, setting, role and Kiosk key is deleted with it: attendance, leave, payroll, everything. This cannot be undone. Keep a backup.','workforce-one').'</p></div>';
        if(!current_user_can('manage_options'))
            return '<p><strong>'.esc_html__('Delete all Workforce One data when the plugin is deleted','workforce-one').':</strong> '.($on?esc_html__('On','workforce-one'):esc_html__('Turned off','workforce-one')).' · '.esc_html__('Only a site administrator can change this.','workforce-one').'</p>'.($on?$warn:'');
        $html='<p><label><input type="checkbox" name="delete_data_on_uninstall" value="1" '.checked($on,true,false).'> <strong>'.esc_html__('Delete all Workforce One data when the plugin is deleted','workforce-one').'</strong></label></p>'.$warn;
        if($box&&!$on)$html.='<p><label><input type="checkbox" name="delete_data_confirm" value="1"> '.esc_html__('I understand: turning this on deletes everything with the plugin, and it cannot be brought back.','workforce-one').'</label></p>';
        return $html;
    }

    /** @param array<string,mixed>|null $post a section's own fields (3.31.184); null = the request (the page's full post, as before) */
    /** @param list<string> $parts what to write: privacy (retention, face) and/or uninstall (3.31.185: its own card); the full post writes both */
    private function privacy_settings_save($post=null,array $parts=['privacy','uninstall']){
        $post=is_array($post)?$post:$_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the Features save handler
        if(in_array('privacy',$parts,true)){
            $allowed=[0,30,90,180,365,730];
            $days=(int)($post['location_retention_days']??0);
            if(!in_array($days,$allowed,true))$days=$this->privacy_location_retention_days();
            update_option('ews_location_retention_days',$days,false);
            update_option('ews_face_delete_inactive',!empty($post['face_delete_inactive'])?1:0,false);
        }
        if(in_array('uninstall',$parts,true))update_option('ews_delete_data_on_uninstall',!empty($post['delete_data_on_uninstall'])?1:0,false);
    }
}
