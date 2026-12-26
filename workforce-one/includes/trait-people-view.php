<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Employees\ProfileSummary;

/**
 * The employee app's People directory (?ews_view=people) and a colleague's profile
 * (?ews_view=employee), whose sections follow wp-admin → Employee Profile settings. Kudos are
 * sent by recognition_submit() (trait-recognition.php). Views: templates/app/people.php,
 * templates/app/employee.php; script: assets/js/people.js. Behaviour: tests/e2e_people.py.
 */
trait EWS_People_View_Trait {

    /** Photo or avatar URL of an employee row ('' = show initials). */
    private function people_picture($row){
        if(($row->profile_image_type??'')==='photo' && !empty($row->profile_image_url))return (string)$row->profile_image_url;
        if(($row->profile_image_type??'')==='avatar' && !empty($row->avatar_key))return $this->profile_avatar_url($row->avatar_key);
        return '';
    }

    private function people_content(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        if(!$this->can('ews_view_people'))return $this->ews_empty_state('Access denied','People is not available for your account.');
        $search=sanitize_text_field(wp_unslash($_GET['people_search']??''));
        $team_id=absint($_GET['people_team']??0);
        $svc=$this->services()->employees();
        $ids=null;
        if($team_id)$ids=array_map('absint',$svc->teamMemberIds($team_id))?:[0];
        $people=[];
        foreach($svc->directory($search,$ids) as $r){
            $people[]=['name'=>(string)$r->name,'domain'=>(string)$r->domain_name,'initials'=>ProfileSummary::initials((string)$r->name)?:'ME','picture'=>$this->people_picture($r),
                'url'=>add_query_arg(['ews_view'=>'employee','employee_id'=>(int)$r->id],$this->app_view_url('people'))];
        }
        wp_enqueue_style('workforce-one-people-page');
        return $this->render_template('app/people',[
            'people'=>$people,'search'=>$search,'team_id'=>$team_id,
            'teams'=>$svc->activeTeams(),
            'clear_url'=>remove_query_arg(['people_search','people_team'],$this->app_view_url('people')),   // app_view_url keeps the view's own filters
        ]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    private function employee_profile_content($employee_id=0){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); the only write clears a one-time notice
        $cfg=$this->employee_profile_settings();
        if(!$this->can('ews_view_people') || empty($cfg['enabled']))return $this->ews_empty_state('Profiles unavailable','Employee profiles are not available for your account.');
        if(!$employee_id)return $this->ews_empty_state('Employee not found','No employee was selected.');
        $emp=$this->services()->employees()->publicProfile((int)$employee_id);
        if(!$emp)return $this->ews_empty_state('Employee not found','This employee is unavailable.');
        $eid=(int)$emp->id;

        $teams=[];
        if(!empty($cfg['show_team'])){
            $ids=$this->team_ids_for_employee($eid);
            if($ids){$teams=$this->services()->employees()->activeTeamNames($ids);}
        }
        // Supervisors are approval relationships (wp-admin → Employees), not an employee column.
        $supervisor=!empty($cfg['show_supervisor'])?$this->approval_related_employee($eid,'supervisor'):null;

        $recognition=null;
        if(!empty($cfg['show_recognition']) && $this->recognition_enabled()){
            $viewer=$this->current_employee();
            $notice_key='wfo_kudos_notice_'.get_current_user_id().'_'.$eid;
            $notice=(string)get_transient($notice_key);
            if($notice!=='')delete_transient($notice_key);
            $recognition=['rows'=>(array)$this->recognition_rows($eid),'categories'=>$this->recognition_categories(),
                'can_kudos'=>$viewer && (int)$viewer->id!==$eid && $this->recognition_allow_kudos(),
                'sent'=>$notice==='success'||!empty($_GET['kudos_sent']),
                'error'=>strpos($notice,'error')===0?(substr($notice,6)?:'error'):sanitize_key($_GET['kudos_error']??'')];
            foreach($recognition['rows'] as $row)$row->category_label=$this->recognition_category_label($row->category);
        }

        $achievements=!empty($cfg['show_achievements'])?$this->profile_achievements($eid,false):['rows'=>null,'season'=>null,'list'=>[],'months'=>''];

        wp_enqueue_script('workforce-one-people');
        wp_enqueue_style('workforce-one-profile-page');
        wp_enqueue_style('workforce-one-people-page');
        return $this->render_template('app/employee',[
            'cfg'=>$cfg,'emp'=>$emp,'initials'=>ProfileSummary::initials((string)$emp->name)?:'ME','picture'=>!empty($cfg['show_photo'])?$this->people_picture($emp):'',
            'teams'=>$teams,'supervisor'=>$supervisor?(string)$supervisor->name:'',
            'achievements'=>$achievements['rows'],'achievements_season'=>$achievements['season'],'achievements_list'=>$achievements['list'],'achievements_months'=>$achievements['months'],
            'recognition'=>$recognition,'back_url'=>$this->app_view_url('people'),'post_url'=>admin_url('admin-post.php'),
        ]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }
}
