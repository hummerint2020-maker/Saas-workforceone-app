<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Attendance\CorrectionRules;
use WorkforceOne\Attendance\Data\CorrectionListFilter;
use WorkforceOne\Settings\CorrectionSettings;
use WorkforceOne\Support\Download;
use WorkforceOne\Requests\Hub;

/**
 * Attendance corrections (3.31.74, Feature Configuration → Attendance Corrections).
 *
 * An employee who forgot to sign in or out, or whose time is wrong, asks for a correction; the
 * manager decides with the day's evidence in front of them; HR can correct directly. A correction
 * never changes or deletes a recorded event: an approved one adds its own ews_time_logs rows
 * (source 'correction', correction_id), and a wrong time adds a row whose corrects_id names the
 * original, which every reader then skips (tl_live()). Rules: src/Attendance/CorrectionRules.php;
 * settings: src/Settings/CorrectionSettings.php. Behaviour: tests/e2e_corrections.py.
 *
 * Statuses: pending (the manager / approval workflow 'attendance_correction'), pending_hr (the second
 * level: a Sign In moved earlier or a request above the monthly limit), approved, rejected.
 */
trait EWS_Corrections_Trait {

    private function corrections_enabled(){ return (bool)$this->option('ews_feature_corrections'); }

    private function correction_settings(){ return CorrectionSettings::config(get_option('ews_correction_settings',[])); }

    private function cx_table(){ global $wpdb; return $wpdb->prefix.'ews_attendance_corrections'; }

    /**
     * SQL to add to a WHERE on ews_time_logs: only events no correction has replaced.
     * @param string $col the event id column of the outer query (e.g. "l.id"); default: the table's own
     */
    private function tl_live($col=''){
        $col=$col!==''?$col:$this->time_logs.'.id';
        return " AND NOT EXISTS (SELECT 1 FROM {$this->time_logs} tl_cx WHERE tl_cx.corrects_id={$col})";
    }

    private function ensure_corrections_schema(){
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $c=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$this->cx_table()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            employee_id BIGINT UNSIGNED NOT NULL,
            work_date DATE NOT NULL,
            type VARCHAR(10) NOT NULL,
            target VARCHAR(10) NULL,
            sign_in_at DATETIME NULL,
            sign_out_at DATETIME NULL,
            old_at DATETIME NULL,
            reason TEXT NULL,
            photo_key VARCHAR(64) NULL,
            photo_name VARCHAR(190) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            source VARCHAR(10) NOT NULL DEFAULT 'employee',
            needs_hr TINYINT(1) NOT NULL DEFAULT 0,
            above_limit TINYINT(1) NOT NULL DEFAULT 0,
            earlier TINYINT(1) NOT NULL DEFAULT 0,
            requested_by BIGINT UNSIGNED NOT NULL,
            requested_at DATETIME NOT NULL,
            manager_by BIGINT UNSIGNED NULL,
            manager_at DATETIME NULL,
            decided_by BIGINT UNSIGNED NULL,
            decided_at DATETIME NULL,
            decision_note TEXT NULL,
            applied_ids VARCHAR(64) NULL,
            payroll_note VARCHAR(190) NULL,
            PRIMARY KEY  (id),
            KEY employee_date (employee_id,work_date),
            KEY status (status),
            KEY work_date (work_date)
        ) $c;");
        // ews_time_logs: where an event came from, and which correction added it / which event it replaces.
        if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$this->time_logs))===$this->time_logs){
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
            $have=(array)$wpdb->get_col("SHOW COLUMNS FROM {$this->time_logs}",0);
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            foreach(['source'=>'VARCHAR(20) NULL','corrects_id'=>'BIGINT UNSIGNED NULL','correction_id'=>'BIGINT UNSIGNED NULL'] as $col=>$def){
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
                if(!in_array($col,$have,true))$wpdb->query("ALTER TABLE {$this->time_logs} ADD COLUMN {$col} {$def}");
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            }
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
            if(!$wpdb->get_var("SHOW INDEX FROM {$this->time_logs} WHERE Key_name='corrects_id'"))$wpdb->query("ALTER TABLE {$this->time_logs} ADD KEY corrects_id (corrects_id)");
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }
    }

    /* ------------------------------------------------------------------ the day and the facts */

    /** The day's live events: first Sign In and last Sign Out rows (or null). @return array{in:?object,out:?object} */
    private function cx_day($employee_id,$date){
        $in=null;$out=null;
        foreach($this->services()->timeLogStore()->dayEvents((int)$employee_id,$date) as $r){
            if($r->event_type==='sign_out')$out=$r;
            elseif(!$in)$in=$r;
        }
        return ['in'=>$in,'out'=>$out];
    }

    /** Requests this employee made for days of this month that count towards the limit. */
    private function cx_month_count($employee_id,$date){
        [$from,$to]=CorrectionRules::monthBounds((string)$date);
        return $this->services()->correctionStore()->monthCount((int)$employee_id,$from,$to);
    }

    private function cx_pending_for_day($employee_id,$date){
        return $this->services()->correctionStore()->pendingForDay((int)$employee_id,$date);
    }

    /**
     * Facts for CorrectionRules from a request.
     * @param array<string,mixed> $in date, type, target, time_in, time_out, reason
     */
    private function cx_facts($emp,array $in,$source,$has_photo=false){
        $date=(string)($in['date']??'');
        $valid=CorrectionRules::isDate($date);
        $day=$valid?$this->cx_day((int)$emp->id,$date):['in'=>null,'out'=>null];
        $h=$this->working_hours((int)$emp->id,$valid?$date:'');
        return [
            'type'=>(string)($in['type']??''),'target'=>(string)($in['target']??''),'date'=>$date,'today'=>current_time('Y-m-d'),'now'=>current_time('H:i'),
            'time_in'=>(string)($in['time_in']??''),'time_out'=>(string)($in['time_out']??''),
            'in'=>$day['in']?(string)$day['in']->event_at:null,'out'=>$day['out']?(string)$day['out']->event_at:null,
            'overnight'=>!empty($h['overnight']) && $h['start']>$h['end'],'source'=>$source,'settings'=>$this->correction_settings(),
            'pending'=>$valid && (bool)$this->cx_pending_for_day((int)$emp->id,$date),'month_count'=>$valid?$this->cx_month_count((int)$emp->id,$date):0,
            'no_work'=>$valid && $this->cx_no_work_day($emp,$date),
            'started'=>$this->cx_started($emp),
            'reason'=>(string)($in['reason']??''),'has_photo'=>(bool)$has_photo,
        ];
    }

    /**
     * The first day the employee is in Workforce One (3.31.115): the day before they were added (time zones), or their first recorded
     * attendance if that is earlier (employees imported after they started). No correction before it; '' when unknown.
     */
    private function cx_started($emp){
        $c=substr((string)($emp->created_at??''),0,10);
        // created_at is the database server's clock (often UTC), work dates the site's: one day of margin, never a wrong refusal.
        if(CorrectionRules::isDate($c))$c=gmdate('Y-m-d',strtotime($c.' -1 day'));
        $first=$this->services()->timeLogStore()->firstWorkDate((int)$emp->id);
        $days=array_filter([$c,$first],function($d){return CorrectionRules::isDate($d);});
        return $days?min($days):'';
    }

    /** The employee's days as the reports see them (status, leave, holiday, events): the one way corrections read a day's result. */
    private function cx_report_days($emp,$from,$to){
        return $this->report_days([$emp],$from,$to,true);
    }

    /** A leave, a holiday or a day off for this employee (3.31.115); a leave whatever overtime that day (3.31.117, CorrectionRules::noWork). */
    private function cx_no_work_day($emp,$date){
        $leave=isset($this->schedule_leave_dates((int)$emp->id,$date,$date)[$date]);
        $overtime=(bool)$this->overtime_approved_dates((int)$emp->id,$date,$date);
        $working=$this->is_working_day($date);
        // The report is read only when it decides (a working day with no leave and no overtime).
        $result='';
        if(!$leave && !$overtime && $working){$days=$this->cx_report_days($emp,$date,$date);$result=(string)($days[0]['result']??'');}
        return CorrectionRules::noWork($leave,$overtime,$working,$result);
    }

    /** The request fields from a form or the API. @param array<string,mixed> $src */
    private function cx_input(array $src){
        $g=function($k)use($src){return sanitize_text_field(wp_unslash((string)($src[$k]??'')));};
        return ['date'=>$g('date'),'type'=>sanitize_key((string)($src['type']??'')),'target'=>sanitize_key((string)($src['target']??'')),
            'time_in'=>$g('time_in'),'time_out'=>$g('time_out'),'reason'=>trim(sanitize_textarea_field(wp_unslash((string)($src['reason']??''))))];
    }

    /* ------------------------------------------------------------------ files */

    /** Private folder of the request photos (trait-private-files.php). */
    private function cx_file_dir(){
        return $this->private_files_dir('workforce-one-corrections');
    }

    /** @param mixed $f an entry of $_FILES @return bool */
    private function cx_has_upload($f){
        return is_array($f) && (int)($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE;
    }

    /** Saves the request's photo. @param mixed $f @return array{0:?string,1:?string,2:string} [key, name, error] */
    private function cx_save_photo($f){
        if(!$this->cx_has_upload($f))return [null,null,''];
        if((int)$f['error']!==UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name']))return [null,null,'photo_file'];
        if((int)$f['size']>8*1048576)return [null,null,'photo_size'];
        $mimes=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'];
        $name=sanitize_file_name(wp_basename((string)$f['name']));
        $check=wp_check_filetype_and_ext((string)$f['tmp_name'],$name,$mimes);
        if(empty($check['ext']) || !isset($mimes[strtolower((string)$check['ext'])]))return [null,null,'photo_file'];
        $key=wp_generate_password(32,false).'.'.strtolower((string)$check['ext']);
        if(!@move_uploaded_file((string)$f['tmp_name'],$this->cx_file_dir().'/'.$key))return [null,null,'photo_file']; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Generic.PHP.ForbiddenFunctions.Found
        return [$key,mb_substr($name,0,190),''];
    }

    /** A request's photo, for the employee, the people who decide it and HR. */
    public function correction_photo(){
        if(!is_user_logged_in())auth_redirect();
        $id=absint($_GET['id']??0);check_admin_referer('ews_correction_photo_'.$id);
        $c=$this->cx_get($id);
        if(!$c || !$c->photo_key || !$this->cx_can_view($c))wp_die(esc_html__('Access denied','workforce-one'),'',['response'=>403]);
        if(!preg_match('/^[A-Za-z0-9]{32}\.[a-z]{3,4}$/',(string)$c->photo_key))wp_die(esc_html__('File not found.','workforce-one'),'',['response'=>404]);
        $path=$this->private_files_path('workforce-one-corrections',(string)$c->photo_key);
        if(!is_readable($path))wp_die(esc_html__('File not found.','workforce-one'),'',['response'=>404]);
        $ext=strtolower((string)pathinfo((string)$c->photo_key,PATHINFO_EXTENSION));
        $all=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'];
        if(isset($all[$ext]))Download::image((string)file_get_contents($path),$all[$ext],(string)$c->photo_name); // shown on the page, opens on a phone too
        else Download::send((string)file_get_contents($path),'application/octet-stream',(string)$c->photo_name); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
    }

    private function cx_photo_url($c){
        return $c->photo_key?wp_nonce_url(add_query_arg(['action'=>'ews_correction_photo','id'=>(int)$c->id],admin_url('admin-post.php')),'ews_correction_photo_'.(int)$c->id):'';
    }

    /* ------------------------------------------------------------------ who may do what */

    private function cx_get($id){
        return $this->services()->correctionQuery()->get((int)$id);
    }

    private function cx_workflow_mode(){
        $w=$this->approval_workflow('attendance_correction');
        return ($w && (int)$w->active===1)?strtoupper((string)$w->approval_mode):'';
    }

    /** May the current user decide this employee's requests without a workflow? Managers (Manage Time) of their department; with no department, all. */
    private function cx_can_manage($employee_id){
        if(current_user_can('manage_options'))return true;
        if(!$this->can('ews_manage_time'))return false;
        return !$this->current_department_id() || $this->department_scope_allows_employee((int)$employee_id);
    }

    private function cx_is_hr(){ return $this->can('ews_manage_corrections'); }

    /** May the current user decide this request now? */
    private function cx_can_decide($c){
        if(!$c || !in_array($c->status,['pending','pending_hr'],true))return false;
        if((int)$c->employee_user_id && (int)$c->employee_user_id===get_current_user_id())return false;   // never one's own
        if($c->status==='pending_hr')return $this->cx_is_hr();
        if(\WorkforceOne\Approvals\Workflows::isLevels($this->cx_workflow_mode())){
            $ar=$this->approval_find_request('attendance_correction','attendance_correction',(int)$c->id);
            if($ar && Hub::isOpenApproval((string)$ar->status))return $this->approval_can_act((int)$ar->id);
        }
        return $this->cx_can_manage((int)$c->employee_id);
    }

    private function cx_can_view($c){
        if(!$c)return false;
        if((int)$c->employee_user_id===get_current_user_id())return true;
        return $this->cx_is_hr() || $this->cx_can_manage((int)$c->employee_id) || $this->cx_can_decide($c);
    }

    /** Users who receive the second-level requests: Manage Attendance Corrections, else administrators. @return int[] */
    private function cx_hr_users(){
        $ids=$this->permission_holders('ews_manage_corrections');
        if(!$ids)$ids=array_map('intval',wp_list_pluck(get_users(['role'=>'administrator','fields'=>['ID']]),'ID'));
        return $ids;
    }

    /* ------------------------------------------------------------------ create */

    /**
     * Creates a request (employee) or a direct correction (HR, applied at once).
     * @param array<string,mixed> $in cx_input()
     * @param mixed $photo an entry of $_FILES
     * @return array{id?:int,status?:string,error?:string}
     */
    private function cx_create($emp,array $in,$source='employee',$photo=null){
        return $this->services()->correctionRequests()->create($emp,$in,(string)$source,$photo,get_current_user_id());   // CorrectionRequests (3.31.143)
    }

    /** After the manager level: to HR when the request needs it, otherwise approved. $nobody: no approval was needed, so nobody decides it. @return string outcome */
    private function cx_after_manager($id,$nobody=false){
        $c=$this->cx_get($id);
        if(!$c)return 'not_found';
        $r=$this->cx_manager_rows($c);
        if($r!==true)return $r;
        if((int)$c->needs_hr){$this->cx_pending_hr_notify($this->cx_get($id));return 'pending_hr';}
        $r=$this->cx_finalize($id,true,'',false,'pending',(string)$c->work_date);   // withdrawn or rejected while this waited for the lock: it stays so
        // One that could not be applied now waits for HR (3.31.228). A manager who decides it tries again.
        if($nobody && ($r==='unread' || $r==='busy') && $this->cx_to_hr($id)){$this->cx_pending_hr_notify($this->cx_get($id));return 'pending_hr';}
        return $r;
    }

    private function cx_to_hr($id){
        global $wpdb;
        return $wpdb->update($this->cx_table(),['status'=>'pending_hr','needs_hr'=>1],['id'=>(int)$id,'status'=>'pending'],['%s','%d'],['%d','%s'])===1;
    }

    /**
     * An approval for a day of a past month, under the lock of closing a month (3.31.228): it is saved before the figures are read, and is in the payslip, or after the
     * month was closed, and its difference is carried. In between it would be in neither. A day of this month cannot be in a month being closed: no lock.
     */
    private function cx_month_lock($date,callable $fn){
        return substr((string)$date,0,7)<current_time('Y-m')?$this->ews_with_lock('payroll',$fn,'busy',20):$fn();
    }

    /**
     * The writes of the manager stage (3.31.132): who decided and when, and, for a request that needs HR too, the move to pending_hr.
     * Each is checked. @return true|string true, or save | done (it was not pending any more)
     */
    private function cx_manager_rows($c){
        global $wpdb;
        if($wpdb->update($this->cx_table(),['manager_by'=>get_current_user_id(),'manager_at'=>current_time('mysql')],['id'=>(int)$c->id],['%d','%s'],['%d'])===false)return 'save';
        if((int)$c->needs_hr){
            $ok=$wpdb->update($this->cx_table(),['status'=>'pending_hr'],['id'=>(int)$c->id,'status'=>'pending'],['%s'],['%d','%s']);
            if($ok===false)return 'save';
            if($ok!==1)return 'done';
        }
        return true;
    }

    /** HR is told a request waits for them (after the manager stage was saved). */
    private function cx_pending_hr_notify($c){
        if(!$c)return;
        foreach($this->cx_hr_users() as $u)if($u!==(int)$c->employee_user_id)$this->cx_notify_decider($u,$c);
    }

    private function cx_notify_decider($user_id,$c){
        if(!$c)return;
        $this->notify((int)$user_id,'correction',__('Attendance correction to review','workforce-one'),
            /* translators: 1: employee, 2: day, 3: the change */
            sprintf(__('%1$s asks to correct %2$s: %3$s.','workforce-one'),$c->employee_name,$this->cx_day_label((string)$c->work_date),$this->cx_change_text($c)),
            ['entity_id'=>(int)$c->id,'url'=>add_query_arg('ews_view','corrections',$this->app_home_url())]);
    }

    /* ------------------------------------------------------------------ decide */

    /**
     * A decision on a request. $admin: an administrator or HR deciding in wp-admin (any level). $step and $from: the approval level
     * and the stage (pending | pending_hr) the page showed (3.31.122); a request that moved on since is refused with 'moved'.
     * null: the page did not say, the current level and stage as before.
     * @return string approved | rejected | advanced | pending_hr, or an error code
     */
    private function cx_decide($id,$decision,$note,$admin=false,$step=null,$from=null){
        if(!in_array($decision,['approve','reject'],true))return 'invalid';
        $note=trim((string)$note);
        $c=$this->cx_get($id);
        if(!$c)return 'not_found';
        if(!in_array($c->status,['pending','pending_hr'],true))return 'done';
        $from=$from===null||$from===''?null:sanitize_key((string)$from);
        if($from!==null && $from!==$c->status)return 'moved';
        // The level the page showed, before who may decide it: the approver of a level decided since is told it moved (3.31.122).
        $ar=$c->status==='pending' && \WorkforceOne\Approvals\Workflows::isLevels($this->cx_workflow_mode())?$this->approval_find_request('attendance_correction','attendance_correction',(int)$c->id):null;
        $open=$ar && Hub::isOpenApproval((string)$ar->status);
        // Against the level open in the engine whatever the workflow is set to now, so a request left open by a switched-off workflow can still be decided.
        if($this->approval_level_moved_for('attendance_correction','attendance_correction',(int)$c->id,$step))return 'moved';
        if($decision==='reject' && $note==='')return 'note';
        if((int)$c->employee_user_id && (int)$c->employee_user_id===get_current_user_id())return 'own';
        if($admin && !$this->cx_is_hr())return 'access';
        if(!$admin && !$this->cx_can_decide($c))return 'access';
        // The day has since become a leave, a holiday or a day off: the request is closed, its approval request with it (owner decision).
        if($decision==='approve' && $this->cx_should_close($c))return $this->cx_close($c);
        if($open){
            if($decision!=='approve')return $this->cx_decide_open($c,$ar,$decision,$note,$admin,$step);
            $after=null;
            $decide=function()use($c,$ar,$decision,$note,$admin,$step,&$after){return $this->cx_decide_open($c,$ar,$decision,$note,$admin,$step,$after);};
            $r=(int)$c->needs_hr?$decide():$this->cx_month_lock($c->work_date,$decide);   // one that needs HR only moves to HR here: no pay changes yet
            if($after)$after();   // the messages, once the lock is free
            return $r;
        }
        if($decision==='reject')return $this->cx_finalize((int)$c->id,false,$note,false,$c->status);
        if($c->status==='pending' && !$admin)return $this->cx_after_manager((int)$c->id);
        if($c->status==='pending' && $admin && (int)$c->needs_hr){
            // HR deciding a request that needs HR anyway: both levels at once.
            global $wpdb;$wpdb->update($this->cx_table(),['manager_by'=>get_current_user_id(),'manager_at'=>current_time('mysql')],['id'=>(int)$c->id],['%d','%s'],['%d']);
        }
        return $this->cx_finalize((int)$c->id,true,$note,false,$c->status,(string)$c->work_date);
    }

    /**
     * A decision on a request whose approval levels are open (3.31.132): the level and what it does to the correction (rejected, the
     * manager stage, the events added) are one transaction, like the Requests Hub's other types. Before, the level was saved as decided
     * first; a day that had changed since (stale) left the approval APPROVED and the correction pending for ever. Now the level stays
     * open. The payroll carry follows the COMMIT, under the same lock (3.31.228); audit and notifications after it.
     * @param callable|null $after set to what follows the COMMIT of the last approval, for the caller to run (3.31.228)
     * @return string approved | rejected | advanced | pending_hr, or an error code
     */
    private function cx_decide_open($c,$ar,$decision,$note,$admin,$step,&$after=null){
        global $wpdb;
        $id=(int)$c->id;
        // The reads (the day, the plan, the payroll figure) before BEGIN: payroll may create its tables, an implicit COMMIT. Used only
        // when this decision is the last one.
        $pre=$decision==='approve' && !(int)$c->needs_hr?$this->cx_finalize_prepare($id,true):null;   // a request that needs HR only moves to HR here: HR's stage checks the day
        if($wpdb->query('START TRANSACTION')===false)return 'save';
        $acted=$this->approval_act((int)$ar->id,$decision,$note,false,$admin,$step);
        if(is_wp_error($acted)){$wpdb->query('ROLLBACK');return $this->approval_error_code($acted)==='moved'?'moved':'approval';}
        $fresh=$this->approval_find_request('attendance_correction','attendance_correction',$id);
        if(!$fresh){$wpdb->query('ROLLBACK');return 'save';}
        $st=strtoupper((string)$fresh->status);
        $out='advanced';$done=true;
        if($st==='REJECTED'){
            $out='rejected';
            $m=$this->cx_mark_rejected($c,$note);
            $done=$m===1?true:($m===false?'save':'done');
        }elseif($st==='APPROVED'){
            if((int)$c->needs_hr){
                $done=$this->cx_manager_rows($c);
                if($done===true)$out='pending_hr';
            }else{
                if($pre==='close'){$wpdb->query('ROLLBACK');return $this->cx_close($this->cx_get($id));}
                if(!is_array($pre)){$wpdb->query('ROLLBACK');return is_string($pre)?$pre:'save';}   // the day changed: the level stays open
                $done=$this->cx_manager_rows($c);
                if($done===true){$out='approved';$done=$this->cx_finalize_rows($pre,'');}
            }
        }
        if($done!==true){$wpdb->query('ROLLBACK');return $done;}
        if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return 'save';}
        if($out==='rejected')$this->cx_after_rejected($c,$note);
        elseif($out==='pending_hr')$this->cx_pending_hr_notify($this->cx_get($id));
        elseif($out==='approved'){
            $pre['carried']=$this->cx_payroll_carry($this->cx_get($id),$pre['before']);
            $after=function()use($pre){$this->cx_finalize_after($pre,false);};
        }
        else{
            $next=$this->approval_current_step((int)$fresh->id);
            if($next && $next->approver_wp_user_id)$this->cx_notify_decider((int)$next->approver_wp_user_id,$c);
        }
        return $out;
    }

    /**
     * An employee's request for a day that has since become a leave, a holiday or a day off, with nothing recorded (owner decision
     * 2026-10-20, 3.31.115): it is closed, not applied, so a day never holds both attendance and a leave. HR's own corrections are not.
     */
    private function cx_should_close($c){
        if((string)($c->source??'employee')==='hr')return false;
        $emp=$this->people_employee((int)$c->employee_id);
        if(!$emp)return false;
        $day=$this->cx_day((int)$emp->id,(string)$c->work_date);
        return !$day['in'] && !$day['out'] && $this->cx_no_work_day($emp,(string)$c->work_date);
    }

    /**
     * Closes such a request: rejected with the reason, its approval request cancelled if still open, the employee told. One transaction,
     * the approval first (3.31.132, as a decision locks them): a decision made at the same moment wins and leaves everything as it is.
     * @return string closed | done | approval | save
     */
    private function cx_close($c){
        global $wpdb;
        $note=__('Closed automatically: the day is now a leave, a holiday or a day off.','workforce-one');
        if($wpdb->query('START TRANSACTION')===false)return 'save';
        // The approval first, then the request: the order a decision locks them in (3.31.132; before, the request came first and a decision
        // at the same moment could deadlock with this). A decision made meanwhile wins: nothing is changed.
        $engine=$this->approval_close_open('attendance_correction','attendance_correction',(int)$c->id,true);
        if($engine==='moved'){$wpdb->query('ROLLBACK');return 'approval';}   // decided by an approver meanwhile: nothing changed, try again
        if($engine===false){$wpdb->query('ROLLBACK');return 'save';}
        $ok=$this->cx_mark_rejected($c,$note);
        if($ok===false){$wpdb->query('ROLLBACK');return 'save';}
        if($ok!==1){$wpdb->query('ROLLBACK');return 'done';}
        if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return 'save';}
        $this->cx_after_rejected($c,$note);
        $this->audit('correction_closed','employee',(int)$c->employee_id,$c->employee_name.' '.$c->work_date.': the day is now a leave, a holiday or a day off');
        return 'closed';
    }

    /** The request rejected, if it is still as read. @return int|false the rows changed */
    private function cx_mark_rejected($c,$note){
        global $wpdb;
        return $wpdb->update($this->cx_table(),['status'=>'rejected','decided_by'=>get_current_user_id(),'decided_at'=>current_time('mysql'),'decision_note'=>mb_substr((string)$note,0,1000)],['id'=>(int)$c->id,'status'=>$c->status],['%s','%d','%s','%s'],['%d','%s']);
    }

    /** After a rejection: the Audit Log and the employee. */
    private function cx_after_rejected($c,$note){
        $this->audit('correction_rejected','employee',(int)$c->employee_id,$c->employee_name.' '.$c->work_date.': '.$this->cx_change_text($c,'en').' — '.$note);
        if((int)$c->employee_user_id)$this->notify((int)$c->employee_user_id,'correction',__('Correction rejected','workforce-one'),
            /* translators: 1: day, 2: the manager's note */
            sprintf(__('Your correction for %1$s was rejected: %2$s','workforce-one'),$this->cx_day_label((string)$c->work_date),$note),['entity_id'=>(int)$c->id,'url'=>add_query_arg('ews_view','corrections',$this->app_home_url())]);
    }

    /**
     * Approves (adds the events) or rejects a request. The day is checked again first: if it changed
     * since the request (the employee signed out after all), the request stays open. $from: the stage the decision was taken at
     * (3.31.122); a request that left it meanwhile is not touched ('done'). Its own transaction: the open-approval decision uses the
     * three parts (prepare, rows, after) inside its own (cx_decide_open()). $date: the day it is for, for cx_month_lock().
     * @return string approved | rejected, or an error code
     */
    private function cx_finalize($id,$approve,$note,$direct=false,$from=null,$date=''){
        $p=null;
        $write=function()use($id,$approve,$note,$from,&$p){return $this->cx_finalize_write($id,$approve,$note,$from,$p);};
        $r=$approve && $date!==''?$this->cx_month_lock($date,$write):$write();
        if($r==='approved')$this->cx_finalize_after($p,$direct);
        return $r;
    }

    /** cx_finalize() up to its COMMIT and what it carries to the next month: one piece, under the lock of a past month. @param array<string,mixed>|string|null $p set to what cx_finalize_prepare() read @return string */
    private function cx_finalize_write($id,$approve,$note,$from,&$p){
        global $wpdb;
        $p=$this->cx_finalize_prepare($id,$approve,$from);
        if($p==='close')return $this->cx_close($this->cx_get($id));
        if(!is_array($p))return $p;
        if(!$approve){
            if($this->cx_mark_rejected($p['c'],$note)!==1)return 'done';
            $this->cx_after_rejected($p['c'],$note);
            return 'rejected';
        }
        if($wpdb->query('START TRANSACTION')===false)return 'save';
        $done=$this->cx_finalize_rows($p,$note);
        if($done!==true){$wpdb->query('ROLLBACK');return $done;}
        if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return 'save';}
        $p['carried']=$this->cx_payroll_carry($this->cx_get($id),$p['before']);
        return 'approved';
    }

    /**
     * The reads of cx_finalize() (3.31.132), before any transaction: the request, the employee and, for an approval, the day as it is
     * now, the plan and the net pay of a closed month. Payroll may create its tables (an implicit COMMIT), so this runs before BEGIN.
     * @return array|string the facts, or not_found | done | employee | close (the day is now a leave, a holiday or a day off) | stale | unread (the pay)
     */
    private function cx_finalize_prepare($id,$approve,$from=null){
        $c=$this->cx_get($id);
        if(!$c)return 'not_found';
        if($from!==null && $c->status!==$from)return 'done';
        $emp=$this->people_employee((int)$c->employee_id);
        if(!$emp)return 'employee';
        if(!$approve)return ['c'=>$c,'emp'=>$emp];
        // The day as it is now must still accept the correction.
        $in=['date'=>(string)$c->work_date,'type'=>(string)$c->type,'target'=>(string)$c->target,'reason'=>(string)$c->reason?:'-',
            'time_in'=>$c->sign_in_at?substr((string)$c->sign_in_at,11,5):'','time_out'=>$c->sign_out_at?substr((string)$c->sign_out_at,11,5):''];
        $facts=$this->cx_facts($emp,$in,'hr',true);
        $facts['now']='23:59';   // a request made earlier today stays valid
        // The same check as in cx_decide(), for a request that reaches here another way (HR's second level).
        if($this->cx_should_close($c))return 'close';
        $error=CorrectionRules::check($facts);
        if($error!=='')return 'stale';
        $plan=CorrectionRules::plan($facts);
        $day=$this->cx_day((int)$emp->id,(string)$c->work_date);
        $month=substr((string)$c->work_date,0,7);
        $before=$this->cx_payroll_net((int)$emp->id,$month);
        if($before===false)return 'unread';   // the difference would be wrong (3.31.228)
        return ['c'=>$c,'emp'=>$emp,'plan'=>$plan,'day'=>$day,'before'=>$before];
    }

    /**
     * The writes of an approval (3.31.132), inside the caller's transaction: the request approved if it is still as read, the events
     * added, their ids kept. Each is checked and the first failure stops it; the caller rolls back.
     * @return true|string true, or done (it is not as read any more) | save (a database error)
     */
    private function cx_finalize_rows(array $p,$note){
        global $wpdb;
        $c=$p['c'];$emp=$p['emp'];$plan=$p['plan'];$day=$p['day'];$id=(int)$c->id;
        $now=current_time('mysql');
        $ok=$wpdb->update($this->cx_table(),['status'=>'approved','decided_by'=>get_current_user_id(),'decided_at'=>$now,'decision_note'=>$note!==''?mb_substr($note,0,1000):null],['id'=>$id,'status'=>$c->status],['%s','%d','%s','%s'],['%d','%s']);
        if($ok===false)return 'save';
        if($ok!==1)return 'done';
        $sch=$this->schedule_for_employee_date((int)$emp->id,(string)$c->work_date);
        $ids=[];   // an approved offline press stays "Offline" in the time log (3.31.183)
        foreach($plan['events'] as $ev){
            $orig=$plan['supersede']===$ev['type']?($ev['type']==='sign_in'?$day['in']:$day['out']):null;
            $row=['employee_id'=>(int)$emp->id,'user_id'=>(int)$emp->wp_user_id?:get_current_user_id(),'work_date'=>(string)$c->work_date,'event_type'=>$ev['type'],'event_at'=>$ev['at'],
                'scheduled_status'=>$orig?(string)$orig->scheduled_status:($sch?(string)$sch->status:'Not Set'),'location_status'=>'correction','created_at'=>$now,
                'source'=>(string)($c->source??'')==='offline'?'offline':'correction','correction_id'=>$id,'corrects_id'=>$orig?(int)$orig->id:null];
            if($orig && isset($orig->location_id))$row+=['location_id'=>$orig->location_id,'branch_flag'=>$orig->branch_flag];
            if($wpdb->insert($this->time_logs,$row)===false)return 'save';
            $ids[]=(int)$wpdb->insert_id;
        }
        if($wpdb->update($this->cx_table(),['applied_ids'=>implode(',',$ids)],['id'=>$id],['%s'],['%d'])===false)return 'save';
        return true;
    }

    /** After an approval was saved (3.31.132) and carried: the Audit Log, the employee's note and the badges the day completes. */
    private function cx_finalize_after(array $p,$direct){
        $c=$p['c'];$id=(int)$c->id;
        $carried=(string)$p['carried'];
        if(!$direct)$this->audit('correction_approved','employee',(int)$c->employee_id,$c->employee_name.' '.$c->work_date.': '.$this->cx_change_text($c,'en').($carried!==''?' — payroll: '.preg_replace('/ [+−][\d,.]+/u','',$carried):''));
        if((int)$c->employee_user_id)$this->notify((int)$c->employee_user_id,'correction',__('Correction approved','workforce-one'),
            /* translators: 1: day, 2: the change */
            sprintf(__('Your correction for %1$s was approved: %2$s.','workforce-one'),$this->cx_day_label((string)$c->work_date),$this->cx_change_text($c)),['entity_id'=>$id,'url'=>add_query_arg('ews_view','corrections',$this->app_home_url())]);
        $this->achievement_day_corrected((int)$c->employee_id,(string)$c->work_date);
    }

    /* ------------------------------------------------------------------ payroll */

    /** The employee's net pay for a closed month, worked out as it would be now; null when the month is not closed; false when it could not be read (3.31.228). */
    private function cx_payroll_net($employee_id,$month){
        if(!method_exists($this,'payroll_run'))return null;
        $reads=$this->services()->completeRead();
        $net=$reads->run(function()use($employee_id,$month){return $this->cx_payroll_net_read($employee_id,$month);});
        return $reads->failed()?false:$net;
    }

    private function cx_payroll_net_read($employee_id,$month){
        global $wpdb;
        if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$wpdb->prefix.'ews_payroll_runs'))!==$wpdb->prefix.'ews_payroll_runs')return null;
        if(!$this->payroll_run($month))return null;
        foreach($this->payroll_month($month,(int)$employee_id,true) as $x){
            if((int)$x['employee']->id===(int)$employee_id && $x['pay']!==null)return (float)$x['pay']['net'];
        }
        return null;
    }

    /**
     * A closed month is never reopened by a correction: the difference it makes goes to the next open
     * month as an adjustment, with the reason, and shows on that payslip. Under the lock the approval was saved in (cx_month_lock(), 3.31.228): the month
     * cannot be reopened, the next one closed or another correction saved between the two figures and the adjustment.
     * @return string what was carried ('' = nothing)
     */
    private function cx_payroll_carry($c,$before){
        if($before===null || !$c)return '';
        $month=substr((string)$c->work_date,0,7);
        $after=$this->cx_payroll_net((int)$c->employee_id,$month);
        if($after===null)return '';
        global $wpdb;
        $reason=\WorkforceOne\Payroll\CarriedDifference::reason((int)$c->id,(string)$c->work_date);
        $failed=function($note,$todo)use($c,$reason){
            // Not saved: say so on the correction (shown to HR) instead of a note that it was carried.
            $note='NOT CARRIED: '.$note;
            $this->cx_payroll_note((int)$c->id,$note);
            $this->audit('pay_adjustment_failed','employee',(int)$c->employee_id,$c->employee_name.' '.$todo[0].': '.$reason.' — '.$todo[1]);
            return $note;
        };
        if($after===false)return $failed('the pay of '.$month.' could not be read',[$month,'the pay of that month could not be read, so the difference is not known: compare the payslip with the corrected day, and add it in Payroll → Adjustments of the next open month']);
        $diff=round($after-$before,2);
        if(abs($diff)<0.01)return '';
        $t=$this->payroll_tables()['adjustments'];
        $reads=$this->services()->completeRead();
        [$to,$done]=$reads->run(function()use($wpdb,$c,$t,$reason,$month){
            $to=$month;
            for($i=0;$i<36;$i++){$to=gmdate('Y-m',strtotime($to.'-01 +1 month'));if(!$this->payroll_run($to))break;}
            // Once per correction (3.31.90): a retry never adds the difference twice.
            return [$to,(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE employee_id=%d AND reason=%s",$t,(int)$c->employee_id,$reason))];
        });
        if($reads->failed())$to='next open month';
        $note=$to.' '.($diff>0?'+':'−').number_format(abs($diff),2);
        if($reads->failed())return $failed($note,[$to,'add it in Payroll → Adjustments']);
        if(!$done){
            if(!$wpdb->insert($t,['employee_id'=>(int)$c->employee_id,'month'=>$to,'kind'=>$diff>0?'bonus':'deduction','amount'=>abs($diff),'reason'=>$reason,'created_by'=>get_current_user_id(),'created_at'=>current_time('mysql')],['%d','%s','%s','%f','%s','%d','%s']))return $failed($note,[$to,'add it in Payroll → Adjustments']);
            $this->audit('pay_adjustment_added','employee',(int)$c->employee_id,$c->employee_name.' '.$to.': '.($diff>0?'bonus':'deduction').' — '.$reason);
        }
        $this->cx_payroll_note((int)$c->id,$note);
        return $note;
    }

    /** The approved corrections of a month, with the employee's name (Payroll, reopening it). Also when corrections are switched off since. @return object[] */
    private function cx_payroll_corrections($month){
        $first=$month.'-01';
        if(!$this->services()->correctionStore()->tableExists())return [];
        return array_values(array_filter($this->services()->correctionQuery()->export($first,gmdate('Y-m-t',strtotime($first)),0),function($c){return $c->status==='approved';}));
    }

    /** The month was reopened: "carried to …" is not true any more of its corrections. Inside the transaction. @return bool */
    private function cx_payroll_released($month){
        $first=$month.'-01';
        return $this->services()->correctionStore()->clearPayrollNotes($first,gmdate('Y-m-t',strtotime($first)))!==false;
    }

    /** What the correction says about pay (shown to HR). */
    private function cx_payroll_note($id,$note){
        global $wpdb;
        $wpdb->update($this->cx_table(),['payroll_note'=>$note],['id'=>$id],['%s'],['%d']);
    }

    /* ------------------------------------------------------------------ text */

    private function cx_day_label($date){ return date_i18n('D j M',strtotime((string)$date)); }

    private function cx_type_label($type){
        $l=['out'=>__('Forgot Sign Out','workforce-one'),'in'=>__('Forgot Sign In','workforce-one'),'time'=>__('Wrong time','workforce-one'),'day'=>__('Whole day missing','workforce-one')];
        return $l[$type]??$type;
    }

    private function cx_status_label($status){
        $l=['pending'=>__('Waiting','workforce-one'),'pending_hr'=>__('Waiting for HR','workforce-one'),'approved'=>__('Approved','workforce-one'),'rejected'=>__('Rejected','workforce-one'),'cancelled'=>__('Withdrawn','workforce-one')];
        return $l[$status]??$status;
    }

    /** "Sign Out → 17:30", "Sign In 09:31 → 08:55", "09:00 – 17:00". $lang 'en' for the Audit Log. */
    private function cx_change_text($c,$lang=''){
        if(!$c)return '';
        $t=function($s)use($lang){return $lang==='en'?$s:__($s,'workforce-one');}; // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
        $hm=function($v){return $v?substr((string)$v,11,5):'';};
        switch($c->type){
            case 'out': return $t('Sign Out').' → '.$hm($c->sign_out_at);
            case 'in': return $t('Sign In').' → '.$hm($c->sign_in_at);
            case 'day': return $hm($c->sign_in_at).' – '.$hm($c->sign_out_at);
            default: return ($c->target==='sign_in'?$t('Sign In'):$t('Sign Out')).' '.$hm($c->old_at).' → '.$hm($c->target==='sign_in'?$c->sign_in_at:$c->sign_out_at);
        }
    }

    private function cx_error_message($code){
        $s=$this->correction_settings();
        $m=[
            'disabled'=>__('Attendance corrections are switched off.','workforce-one'),
            'subscription'=>__('This action is paused while the subscription is in limited mode.','workforce-one'),
            'employee'=>__('Your account is not linked to an employee.','workforce-one'),
            'type'=>__('This kind of correction is not available.','workforce-one'),
            'date'=>__('Choose a valid day.','workforce-one'),
            'future'=>__('You cannot correct a day that has not come yet.','workforce-one'),
            /* translators: %d: number of days */
            'deadline'=>sprintf(_n('This day is more than %d day ago, so it cannot be corrected from the app. Ask HR to correct it.','This day is more than %d days ago, so it cannot be corrected from the app. Ask HR to correct it.',(int)$s['deadline_days'],'workforce-one'),(int)$s['deadline_days']),
            'pending'=>__('You already asked to correct this day. Wait for the decision.','workforce-one'),
            'reason'=>__('Write what happened.','workforce-one'),
            'photo'=>__('Attach a photo for this kind of correction.','workforce-one'),
            'photo_file'=>__('The photo could not be saved. Use a JPG, PNG or WebP image.','workforce-one'),
            'photo_size'=>__('The photo is larger than 8 MB.','workforce-one'),
            'time'=>__('Enter the correct time.','workforce-one'),
            'future_time'=>__('That time has not come yet today.','workforce-one'),
            'has_in'=>__('A Sign In is already recorded for this day: choose "Wrong time" to change it.','workforce-one'),
            'no_in'=>__('There is no Sign In on this day: choose "Forgot Sign In" or "Whole day missing".','workforce-one'),
            'has_out'=>__('A Sign Out is already recorded for this day: choose "Wrong time" to change it.','workforce-one'),
            'has_events'=>__('This day already has a Sign In or Sign Out: choose another kind of correction.','workforce-one'),
            'before_start'=>__('That day is before you joined: there is nothing to correct.','workforce-one'),
            'no_work'=>__('This is a day off, a holiday or a leave day with nothing recorded: there is nothing to correct. Ask HR if you worked that day.','workforce-one'),
            'no_event'=>__('That time is not recorded on this day.','workforce-one'),
            'order'=>__('Sign Out must be after Sign In.','workforce-one'),
            'same'=>__('That is the time already recorded.','workforce-one'),
            'limit'=>__('You have used all your corrections for this month.','workforce-one'),
            'note'=>__('Write why you reject it: the employee will see it.','workforce-one'),
            'own'=>__('You cannot decide your own request.','workforce-one'),
            'own_direct'=>__('You cannot correct your own attendance here. Ask for the correction from the app, or ask someone else in HR.','workforce-one'),
            'access'=>__('You cannot decide this request.','workforce-one'),
            'done'=>__('This request was already decided.','workforce-one'),
            'stale'=>__('The day changed since this request was made, so it cannot be applied. Reject it, or ask HR to correct the day.','workforce-one'),
            'approval'=>__('The approval could not be recorded. Please try again.','workforce-one'),
            'moved'=>__('This request moved to another approval level since you opened the page, so nothing was changed. Open it again to see where it is.','workforce-one'),
            'save'=>__('It could not be saved; nothing was changed. Please try again.','workforce-one'),
            'unread'=>__('It could not be saved; nothing was changed. Please try again.','workforce-one'),   // the pay of a closed month could not be read (3.31.228)
            'busy'=>__('It could not be saved; nothing was changed. Please try again.','workforce-one'),   // the month is being closed
        ];
        return $m[$code]??__('Something went wrong. Please try again.','workforce-one');
    }

    /* ------------------------------------------------------------------ web handlers */

    private function cx_back($args){
        $url=wp_get_referer();
        if(!$url||strpos($url,'admin-post.php')!==false)$url=add_query_arg('ews_view','corrections',$this->app_home_url());
        $url=remove_query_arg(['cx_sent','cx_error','cx_done','cx','cx_date','cx_retry'],$url);
        wp_safe_redirect(add_query_arg($args,$url));exit;
    }

    public function correction_request(){
        if(!is_user_logged_in())wp_die('You must be logged in.');
        check_admin_referer('ews_correction_request');
        $r=$this->cx_create($this->current_employee(),$this->cx_input($_POST),'employee',$_FILES['photo']??null); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked in cx_save_photo()
        if(isset($r['error']))$this->cx_back(['cx_error'=>$r['error'],'cx_retry'=>1,'cx'=>sanitize_key($_POST['type']??''),'cx_date'=>sanitize_text_field(wp_unslash($_POST['date']??''))]);
        $this->cx_back(['cx_sent'=>$r['status']]);
    }

    /** The stage (pending | pending_hr) the form showed with the decision (3.31.122), or null. */
    private function cx_posted_stage(){
        $s=isset($_POST['request_stage'])?sanitize_key(wp_unslash($_POST['request_stage'])):''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked its nonce
        return $s===''?null:$s;
    }

    public function correction_decide(){
        if(!is_user_logged_in())wp_die('You must be logged in.');
        $id=absint($_POST['correction_id']??0);
        check_admin_referer('ews_correction_decide_'.$id);
        $admin=!empty($_POST['in_admin']) && is_admin();
        $r=$this->cx_decide($id,sanitize_key($_POST['decision']??''),sanitize_textarea_field(wp_unslash($_POST['note']??'')),$admin,$this->approval_posted_step(),$this->cx_posted_stage());
        $ok=in_array($r,['approved','rejected','advanced','pending_hr','closed'],true);
        $this->cx_back($ok?['cx_done'=>$r]:['cx_error'=>$r]);
    }

    /** The pop-up after a request or a decision (?cx_sent / cx_done / cx_error). */
    private function cx_notice(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only
        if(isset($_GET['cx_error'])){
            $code=sanitize_key($_GET['cx_error']);
            // A refused request opens the form again with the message in it.
            if(in_array($code,['note'],true)||!isset($_GET['cx_retry']))return $this->ux_modal(__('Not saved','workforce-one'),$this->cx_error_message($code),'error');
            return '';
        }
        if(isset($_GET['cx_sent'])){
            $st=sanitize_key($_GET['cx_sent']);
            if($st==='approved')return $this->ux_modal(__('Correction approved','workforce-one'),__('No approval was needed: your day is corrected.','workforce-one'),'success');
            if($st==='pending_hr')return $this->ux_modal(__('Request sent','workforce-one'),__('Your request went to HR for approval. You will get a notification when it is decided.','workforce-one'),'success');
            return $this->ux_modal(__('Request sent','workforce-one'),__('Your manager will review it. You will get a notification when it is decided.','workforce-one'),'success');
        }
        $done=sanitize_key($_GET['cx_done']??'');
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $m=['approved'=>[__('Approved','workforce-one'),__('The day is corrected. The original record is kept, and the correction is in the Audit Log under your name.','workforce-one')],
            'rejected'=>[__('Rejected','workforce-one'),__('The employee will see your note.','workforce-one')],
            'closed'=>[__('Closed automatically','workforce-one'),__('The day is now a leave, a holiday or a day off, so nothing was applied. The employee was told. HR can still correct the day directly.','workforce-one')],
            'advanced'=>[__('Approved','workforce-one'),__('The request moved to the next approval level.','workforce-one')],
            'pending_hr'=>[__('Approved','workforce-one'),__('The request now goes to HR for the second approval.','workforce-one')]];
        if(!isset($m[$done]))return '';
        return $this->ux_modal($m[$done][0],$m[$done][1],'success');
    }

    /* ------------------------------------------------------------------ employee app */

    /**
     * The employee's recent days for the Sign In / Out page, newest first, within the deadline.
     * @return array<int,array<string,mixed>>
     */
    private function cx_recent_days($emp){
        if(!$emp)return [];
        $s=$this->correction_settings();
        $today=current_time('Y-m-d');
        $from=gmdate('Y-m-d',strtotime($today.' -'.(int)$s['deadline_days'].' days'));
        $reqs=[];
        foreach($this->services()->correctionStore()->recentFor((int)$emp->id,$from,$today) as $r)$reqs[$r->work_date]=$r;
        $overtime=$this->overtime_approved_dates((int)$emp->id,$from,$today);
        $leave=$this->schedule_leave_dates((int)$emp->id,$from,$today);
        $started=$this->cx_started($emp);
        $out=[];
        foreach(array_reverse($this->cx_report_days($emp,$from,$today)) as $d){
            $date=(string)$d['date'];
            $req=$reqs[$date]??null;
            $problem='';
            if($date===$today){ if($d['sign_in']!=='' && $d['sign_out']==='')$problem='today'; }
            elseif($d['sign_in']!=='' && $d['sign_out']==='')$problem='no_out';
            elseif($d['sign_in']==='' && ($d['result']??'')==='Absent')$problem='absent';
            $open=$req && in_array($req->status,['pending','pending_hr'],true);
            // The same rule as a request (cx_no_work_day): the leave wins over overtime (3.31.117).
            $no_work=CorrectionRules::noWork(isset($leave[$date]),isset($overtime[$date]),$this->is_working_day($date),(string)($d['result']??'')) || ($started!=='' && $date<$started);
            $kinds=CorrectionRules::kinds((string)$d['sign_in']!=='',(string)$d['sign_out']!=='',$s['types'],$no_work);   // only what fits the day
            $out[]=['date'=>$date,'in'=>(string)$d['sign_in'],'out'=>(string)$d['sign_out'],'kinds'=>$kinds,'result'=>(string)($d['result']??''),'planned'=>(string)($d['planned']??''),
                'late'=>(int)($d['late_minutes']??0),'holiday'=>(string)($d['holiday']??''),'problem'=>$problem,'request'=>$req,'can'=>!$open,'today'=>$date===$today];
        }
        return $out;
    }

    /** The request sheet's data (the Sign In / Out page and the Corrections page). */
    private function cx_sheet_data($emp,array $days){
        $s=$this->correction_settings();
        $types=[];
        foreach(CorrectionSettings::TYPES as $t)if(!empty($s['types'][$t]))$types[$t]=['label'=>$this->cx_type_label($t),'photo'=>$s['photo'][$t]];
        $used=$emp?$this->cx_month_count((int)$emp->id,current_time('Y-m-d')):0;
        return ['types'=>$types,'days'=>$days,'settings'=>$s,'used'=>$used,'post_url'=>admin_url('admin-post.php'),
            'manager'=>$this->cx_manager_name($emp),'open'=>sanitize_key($_GET['cx']??''),'open_date'=>sanitize_text_field(wp_unslash($_GET['cx_date']??'')), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: the end-of-day push opens the sheet
            // Only a refused request reopens the sheet (cx_retry): a refused decision (a reject without a reason) must not open the approver's own request form.
            'error'=>isset($_GET['cx_error'],$_GET['cx_retry'])?$this->cx_error_message(sanitize_key($_GET['cx_error'])):''];   // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
    }

    private function cx_manager_name($emp){
        if(!$emp)return '';
        $sup=$this->approval_related_employee((int)$emp->id,'supervisor');
        return $sup?(string)$sup->name:'';
    }

    /** The "My recent days" panel and the sheet, under Today's Record on Sign In / Out. */
    private function cx_time_panel($emp){
        if(!$this->corrections_enabled() || !$emp)return '';
        $this->ensure_corrections_schema_once();
        wp_enqueue_style('workforce-one-requests');
        wp_enqueue_style('workforce-one-corrections');
        wp_enqueue_script('workforce-one-sheet');
        wp_enqueue_script('workforce-one-corrections');
        $days=$this->cx_recent_days($emp);
        return $this->render_template('app/correction-days',['days'=>$days,'corrections_url'=>$this->app_view_url('corrections'),'deadline'=>$this->correction_settings()['deadline_days'],'used'=>$this->cx_month_count((int)$emp->id,current_time('Y-m-d')),'limit'=>$this->correction_settings()['monthly_limit']])
            .$this->render_template('app/correction-sheet',$this->cx_sheet_data($emp,$days));
    }

    private function ensure_corrections_schema_once(){
        static $done=false;
        if($done)return;
        $done=true;
        global $wpdb;
        if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$this->cx_table()))===$this->cx_table())return;
        $lost=self::lost_tables();
        $this->ensure_corrections_schema();
        self::lost_tables_remade($lost);
    }

    /** Requests the current user may decide, with their evidence. @return object[] */
    private function cx_to_decide(){
        $me=get_current_user_id();
        $query=$this->services()->correctionQuery();
        $rows=[];
        $mode=$this->cx_workflow_mode();
        if(\WorkforceOne\Approvals\Workflows::isLevels($mode)){
            $rows=$query->toDecideByApprover($me);
        }elseif($this->can('ews_manage_time')){
            foreach($query->toDecideOpen() as $r){
                if($this->cx_can_manage((int)$r->employee_id))$rows[]=$r;
            }
        }
        if($this->cx_is_hr()){
            foreach($query->toDecideHr() as $r)$rows[]=$r;
        }
        $rows=array_values(array_filter($rows,function($r)use($me){return (int)$r->employee_user_id!==$me;}));
        // Offline presses behind these cards in one query, not one per card (3.31.183, performance review).
        $this->offline_press_prefetch(array_map(function($r){return (string)($r->source??'')==='offline'?(int)$r->id:0;},$rows));
        foreach($rows as $r)$r->evidence=$this->cx_evidence($r);
        return $this->cx_with_steps($rows);
    }

    /** Each request's open approval level (approval_step, 0 = none), posted with the decision (3.31.122). @param object[] $rows @return object[] */
    private function cx_with_steps(array $rows){
        $keys=[];
        foreach($rows as $r)if($r->status==='pending')$keys[]=['attendance_correction','attendance_correction',(int)$r->id];
        $steps=$keys?$this->approval_shown_steps($keys):[];
        foreach($rows as $r)$r->approval_step=$steps[$this->approval_request_key('attendance_correction','attendance_correction',(int)$r->id)]??0;
        return $rows;
    }

    /** The day's presence checks of the employee (Presence Verification), when that module's table is there. @return list<array<string,mixed>> */
    private function cx_presence_rows($eid,$date){
        global $wpdb;
        $presence=[];
        if(method_exists($this,'presence_tables')){
            [,$v]=$this->presence_tables();
            if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$v))===$v){
                foreach((array)$wpdb->get_results($wpdb->prepare("SELECT status,created_at,verified_at,kiosk_id FROM %i WHERE employee_id=%d AND created_at BETWEEN %s AND %s ORDER BY created_at ASC",$v,$eid,$date.' 00:00:00',$date.' 23:59:59')) as $p){
                    $presence[]=['time'=>substr((string)$p->created_at,11,5),'status'=>(string)$p->status,'verified'=>$p->verified_at?substr((string)$p->verified_at,11,5):'','kiosk'=>(bool)$p->kiosk_id];
                }
            }
        }
        return $presence;
    }

    /**
     * What the system knows about the request's day, read-only, for the person deciding.
     * @return array<string,mixed>
     */
    private function cx_evidence($c){
        $eid=(int)$c->employee_id;$date=(string)$c->work_date;
        $locs=method_exists($this,'branch_locations')?$this->branch_locations():[];
        $events=[];
        $logs=$this->services()->timeLogStore();
        foreach($logs->withSuperseded($eid,$date) as $r){
            $events[]=['time'=>substr((string)$r->event_at,11,5),'type'=>(string)$r->event_type,'source'=>(string)($r->source??''),'location_status'=>(string)($r->location_status??''),
                'distance'=>$r->distance_meters!==null?(int)round((float)$r->distance_meters):null,'integrity'=>(string)($r->integrity_status??''),'superseded'=>(int)$r->superseded>0,
                'place'=>isset($r->location_id,$locs[(int)$r->location_id])?(string)$locs[(int)$r->location_id]->name:''];
        }
        $last=$logs->lastLocated($eid,$date);
        $presence=$this->cx_presence_rows($eid,$date);
        $sch=$this->schedule_for_employee_date($eid,$date);
        $h=$this->working_hours($eid,(string)$date);
        $s=$this->correction_settings();
        $live=array_filter($events,function($e){return !$e['superseded'];});
        $types=array_column($live,'type');
        return ['events'=>$events,'has_in'=>(bool)array_intersect($types,['sign_in','late_sign_in']),'has_out'=>in_array('sign_out',$types,true),'last'=>$last?['time'=>substr((string)$last->event_at,11,5),'status'=>(string)$last->location_status,'distance'=>$last->distance_meters!==null?(int)round((float)$last->distance_meters):null]:null,
            'presence'=>$presence,'schedule'=>$sch?(string)$sch->status:'','shift'=>$h['start'].' – '.$h['end'],'month_count'=>$this->cx_month_count($eid,$date),'limit'=>(int)$s['monthly_limit'],
            'photo_url'=>$this->cx_photo_url($c)]
            +((string)($c->source??'')==='offline'?['offline'=>$this->offline_press_evidence((int)$c->id)]:[]);   // an offline press (3.31.183)
    }

    private function corrections_content(){
        if(!$this->corrections_enabled())return '<div class="ews-page"><div class="ews-login-error">'.esc_html__('Attendance corrections are switched off.','workforce-one').'</div></div>';
        $this->ensure_corrections_schema_once();
        $emp=$this->current_employee();
        $mine=[];$days=[];
        if($emp){
            $mine=$this->services()->correctionStore()->latestFor((int)$emp->id,30);
            $days=$this->cx_recent_days($emp);
        }
        $decide=$this->cx_to_decide();
        wp_enqueue_style('workforce-one-requests');
        wp_enqueue_style('workforce-one-corrections');
        wp_enqueue_script('workforce-one-sheet');
        wp_enqueue_script('workforce-one-corrections');
        $s=$this->correction_settings();
        return $this->render_template('app/corrections',[
            'emp'=>$emp,'mine'=>$mine,'decide'=>$decide,'settings'=>$s,'used'=>$emp?$this->cx_month_count((int)$emp->id,current_time('Y-m-d')):0,
            'month'=>date_i18n('F',current_time('timestamp')),'resets'=>date_i18n('j F',strtotime(gmdate('Y-m-01',current_time('timestamp')).' +1 month')),
            'post_url'=>admin_url('admin-post.php'),'change'=>function($c){return $this->cx_change_text($c);},'type_label'=>function($t){return $this->cx_type_label($t);},
            'status_label'=>function($s){return $this->cx_status_label($s);},'day_label'=>function($d){return $this->cx_day_label($d);},
            'notice'=>isset($_GET['cx_done'])?sanitize_key($_GET['cx_done']):'','sent'=>isset($_GET['cx_sent'])?sanitize_key($_GET['cx_sent']):'', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
            'error'=>isset($_GET['cx_error'])?$this->cx_error_message(sanitize_key($_GET['cx_error'])):'', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
            'sheet'=>$emp?$this->render_template('app/correction-sheet',$this->cx_sheet_data($emp,$days)):'',
        ]);
    }

    /* ------------------------------------------------------------------ end-of-day reminder */

    /** WP-Cron every 5 minutes: once a day at the set time, a reminder to everyone still signed in (CorrectionRequests, 3.31.143). */
    public function corrections_tick(){
        $this->services()->correctionRequests()->tick();
        $this->offline_mode_tick();   // offline Sign Outs waiting for their Sign In (3.31.183; nothing while offline mode is off)
    }

    /** @return int people reminded */
    private function corrections_remind($date){
        return $this->services()->correctionRequests()->remind((string)$date);
    }

    /* ------------------------------------------------------------------ wp-admin */

    private function cx_admin_url($args=[]){ return add_query_arg($args,admin_url('admin.php?page=ews31-corrections')); }

    public function admin_corrections(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        if(!$this->cx_is_hr())wp_die('Access denied');
        $this->ensure_corrections_schema_once();
        $tab=sanitize_key($_GET['tab']??'list');
        if(!in_array($tab,['list','report','settings','direct'],true))$tab='list';
        $query=$this->services()->correctionQuery();
        $data=['tab'=>$tab,'enabled'=>$this->corrections_enabled(),'features_url'=>admin_url('admin.php?page=ews31-features'),'post_url'=>admin_url('admin-post.php'),
            'url'=>function($a=[]){return $this->cx_admin_url($a);},'type_label'=>function($x){return $this->cx_type_label($x);},'status_label'=>function($x){return $this->cx_status_label($x);},
            'change'=>function($c){return $this->cx_change_text($c);},'notice'=>sanitize_key($_GET['cx_done']??''),'error'=>isset($_GET['cx_error'])?$this->cx_error_message(sanitize_key($_GET['cx_error'])):'',
            'departments'=>$query->departments()];
        $month=sanitize_text_field(wp_unslash($_GET['month']??current_time('Y-m')));
        if(!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$month))$month=current_time('Y-m');
        $dept=absint($_GET['department']??0);
        $data+=['month'=>$month,'department'=>$dept];
        if($tab==='list'){
            $status=sanitize_key($_GET['status']??'');$type=sanitize_key($_GET['type']??'');$q=sanitize_text_field(wp_unslash($_GET['s']??''));
            [$from,$to]=CorrectionRules::monthBounds($month.'-01');
            $filter=new CorrectionListFilter($from,$to,in_array($type,CorrectionSettings::TYPES,true)?$type:'',$dept,$q);
            $counts=['all'=>0,'pending'=>0,'pending_hr'=>0,'approved'=>0,'rejected'=>0];
            foreach($query->listCounts($filter) as $r){$counts[$r->status]=(int)$r->n;$counts['all']+=(int)$r->n;}
            if(isset($counts[$status]) && $status!=='all')$filter->status=$status;
            $page=max(1,absint($_GET['paged']??1));$per=50;
            $total=$query->listTotal($filter);
            $rows=$query->listRows($filter,$per,($page-1)*$per);
            foreach($rows as $r)$r->photo_url=$this->cx_photo_url($r);
            $rows=$this->cx_with_steps($rows);
            $data+=['rows'=>$rows,'counts'=>$counts,'status'=>$status,'type'=>$type,'q'=>$q,'paged'=>$page,'pages'=>max(1,(int)ceil($total/$per)),'total'=>$total];
        }elseif($tab==='report'){
            $data+=$this->cx_report($month,$dept);
        }elseif($tab==='settings'){
            $data+=['s'=>$this->correction_settings(),'types'=>array_combine(CorrectionSettings::TYPES,array_map(function($x){return $this->cx_type_label($x);},CorrectionSettings::TYPES)),
                'workflows_url'=>admin_url('admin.php?page=ews31-approvals')];
        }else{
            $data+=['employees'=>$this->people_active_list(5000),'types'=>array_combine(CorrectionSettings::TYPES,array_map(function($x){return $this->cx_type_label($x);},CorrectionSettings::TYPES)),
                'old'=>isset($_GET['cx_error'])?(array)get_transient('ews_cx_direct_'.get_current_user_id()):[]];
        }
        $this->print_template('admin/corrections',$data);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /** Corrections per employee and department in a month, by type and outcome. */
    private function cx_report($month,$dept=0){
        [$from,$to]=CorrectionRules::monthBounds($month.'-01');
        $people=[];$depts=[];$tot=['all'=>0,'approved'=>0,'rejected'=>0,'open'=>0];
        foreach($this->services()->correctionQuery()->report($from,$to,(int)$dept) as $r){
            $k=(int)$r->employee_id;
            if(!isset($people[$k]))$people[$k]=['name'=>(string)$r->name,'dept'=>(string)$r->dept,'out'=>0,'in'=>0,'time'=>0,'day'=>0,'approved'=>0,'rejected'=>0,'all'=>0];
            $people[$k][$r->type]=($people[$k][$r->type]??0)+1;$people[$k]['all']++;
            if($r->status==='approved')$people[$k]['approved']++;
            if($r->status==='rejected')$people[$k]['rejected']++;
            $dk=(string)$r->dept;
            if(!isset($depts[$dk]))$depts[$dk]=['all'=>0,'approved'=>0,'rejected'=>0];
            $depts[$dk]['all']++;
            if(in_array($r->status,['approved','rejected'],true))$depts[$dk][$r->status]++;
            $tot['all']++;
            if(in_array($r->status,['approved','rejected'],true))$tot[$r->status]++;else $tot['open']++;
        }
        uasort($people,function($a,$b){return $b['all']<=>$a['all'] ?: strcmp($a['name'],$b['name']);});
        ksort($depts);
        return ['people'=>$people,'depts'=>$depts,'totals'=>$tot,'frequent'=>3,'export_url'=>wp_nonce_url(add_query_arg(['action'=>'ews_corrections_export','month'=>$month,'department'=>$dept],admin_url('admin-post.php')),'ews_corrections_export')];
    }

    public function corrections_export(){
        if(!$this->cx_is_hr())wp_die('Access denied');
        check_admin_referer('ews_corrections_export');
        $month=sanitize_text_field(wp_unslash($_GET['month']??''));
        if(!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$month))$month=current_time('Y-m');
        $dept=absint($_GET['department']??0);
        [$from,$to]=CorrectionRules::monthBounds($month.'-01');
        $rows=[['Employee','Department','Day','Type','Change','Reason','Status','Source','Requested','Decided by','Decided at','Note','Payroll']];
        foreach($this->services()->correctionQuery()->export($from,$to,$dept) as $c){
            $rows[]=[(string)$c->employee_name,(string)$c->dept,(string)$c->work_date,$this->cx_type_label($c->type),$this->cx_change_text($c),(string)$c->reason,$this->cx_status_label($c->status),(string)$c->source,(string)$c->requested_at,(string)$c->decided_name,(string)$c->decided_at,(string)$c->decision_note,(string)$c->payroll_note];
        }
        $this->audit('report_export','report',0,'Attendance corrections CSV '.$month);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- a stream (php://temp or php://output) for the download; WP_Filesystem works on whole files and has no streams
        $f=fopen('php://temp','w+');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- a stream (php://temp or php://output) for the download; WP_Filesystem works on whole files and has no streams
        fwrite($f,"\xEF\xBB\xBF");   // UTF-8 BOM: Excel shows Arabic names correctly
        foreach($rows as $r)fputcsv($f,\WorkforceOne\Support\Csv::row($r));
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a stream (php://temp or php://output) for the download; WP_Filesystem works on whole files and has no streams
        rewind($f);$csv=(string)stream_get_contents($f);fclose($f);
        Download::send($csv,'text/csv; charset=utf-8','attendance-corrections-'.$month.'.csv');
    }

    public function corrections_settings_save(){
        if(!$this->cx_is_hr())wp_die('Access denied');
        check_admin_referer('ews_corrections_settings_save');
        [$s,$err]=CorrectionSettings::fromPost(wp_unslash($_POST));
        if($err!==''){wp_safe_redirect($this->cx_admin_url(['tab'=>'settings','cx_settings_error'=>$err]));exit;}
        $before=$this->correction_settings();
        update_option('ews_correction_settings',$s,false);
        if($s!==$before)$this->audit('correction_settings_update','settings',0,'deadline='.$s['deadline_days'].'; limit='.$s['monthly_limit'].'; above='.$s['above_limit'].'; earlier_hr='.$s['earlier_needs_hr'].'; reminder='.($s['reminder']?$s['reminder_time']:'off').'; types='.implode(',',array_keys(array_filter($s['types']))));
        wp_safe_redirect($this->cx_admin_url(['tab'=>'settings','cx_saved'=>1]));exit;
    }

    public function correction_direct(){
        if(!$this->cx_is_hr())wp_die('Access denied');
        check_admin_referer('ews_correction_direct');
        $in=$this->cx_input($_POST);
        $ref=sanitize_text_field(wp_unslash($_POST['employee_ref']??''));
        $eid=\WorkforceOne\Support\Picker::parse($ref);
        global $wpdb;
        $emp=$eid>0?$this->people_employee($eid):null;
        set_transient('ews_cx_direct_'.get_current_user_id(),$in+['employee_ref'=>$ref],300);
        if(!$emp){wp_safe_redirect($this->cx_admin_url(['tab'=>'direct','cx_error'=>'employee']));exit;}
        // Applied at once, so never on oneself (3.31.232, docs/tasks/own-records.md): a request from the app is decided by somebody else.
        if(!current_user_can('manage_options') && \WorkforceOne\Platform\OwnRecord::is((int)$emp->wp_user_id,(int)get_current_user_id())){wp_safe_redirect($this->cx_admin_url(['tab'=>'direct','cx_error'=>'own_direct']));exit;}
        $r=$this->cx_create($emp,$in,'hr');
        if(isset($r['error'])){wp_safe_redirect($this->cx_admin_url(['tab'=>'direct','cx_error'=>$r['error']]));exit;}
        delete_transient('ews_cx_direct_'.get_current_user_id());
        wp_safe_redirect($this->cx_admin_url(['tab'=>'list','cx_done'=>'direct','month'=>substr($in['date'],0,7)]));exit;
    }

    /** wp-admin → Requests Hub rows. @return array<int,object> */
    private function cx_hub_rows(){
        if(!$this->corrections_enabled())return [];
        $store=$this->services()->correctionStore();
        if(!$store->tableExists())return [];
        return $store->openForHub();
    }

    /** Requests Hub decision (administrator). */
    private function cx_hub_decide($id,$decision){
        $r=$this->cx_decide($id,$decision,$decision==='reject'?'Rejected on the Requests page.':'',true,$this->approval_posted_step(),$this->cx_posted_stage());
        if($r==='moved')return Hub::MOVED;
        if($r==='approved')return Hub::APPROVED;
        if($r==='rejected'||$r==='closed')return Hub::REJECTED;
        if(in_array($r,['advanced','pending_hr'],true))return Hub::ADVANCED;
        return Hub::ERROR;
    }

    /* ------------------------------------------------------------------ API (native, token) */

    private function cx_api_guard(){
        if(!$this->corrections_enabled())return $this->api_fail(\WorkforceOne\Api\ErrorMap::FORBIDDEN,['reason'=>'disabled']);
        $emp=self::$api_session['employee']??null;
        if(!$emp)return $this->api_fail(\WorkforceOne\Api\ErrorMap::ACCOUNT_NOT_LINKED);
        $this->ensure_corrections_schema_once();
        return null;
    }

    private function cx_api_view($c){
        return ['id'=>(int)$c->id,'date'=>(string)$c->work_date,'type'=>(string)$c->type,'target'=>$c->target!==null?(string)$c->target:null,
            'sign_in'=>$c->sign_in_at?substr((string)$c->sign_in_at,11,5):null,'sign_out'=>$c->sign_out_at?substr((string)$c->sign_out_at,11,5):null,'previous'=>$c->old_at?substr((string)$c->old_at,11,5):null,
            'reason'=>(string)$c->reason,'status'=>(string)$c->status,'note'=>$c->decision_note!==null?(string)$c->decision_note:null,'requested_at'=>(string)$c->requested_at,'decided_at'=>$c->decided_at?(string)$c->decided_at:null,
            'change'=>$this->cx_change_text($c),'has_photo'=>(bool)$c->photo_key];
    }

    public function api_corrections_days($request){
        if($e=$this->cx_api_guard())return $e;
        $emp=self::$api_session['employee'];$s=$this->correction_settings();
        $days=array_map(function($d){return ['date'=>$d['date'],'sign_in'=>$d['in']?:null,'sign_out'=>$d['out']?:null,'result'=>$d['result'],'problem'=>$d['problem']?:null,
            'can_request'=>(bool)$d['can'] && $d['kinds'],'kinds'=>$d['kinds'],'request'=>$d['request']?$this->cx_api_view($d['request']):null];},$this->cx_recent_days($emp));
        $types=[];foreach(CorrectionSettings::TYPES as $t)if(!empty($s['types'][$t]))$types[]=['type'=>$t,'label'=>$this->cx_type_label($t),'photo'=>$s['photo'][$t]];
        return $this->api_ok(['days'=>$days,'types'=>$types,'deadline_days'=>(int)$s['deadline_days'],'monthly_limit'=>(int)$s['monthly_limit'],'used_this_month'=>$this->cx_month_count((int)$emp->id,current_time('Y-m-d'))]);
    }

    public function api_corrections_mine($request){
        if($e=$this->cx_api_guard())return $e;
        $emp=self::$api_session['employee'];
        $rows=$this->services()->correctionStore()->latestFor((int)$emp->id,50);
        return $this->api_ok(['requests'=>array_map(function($c){return $this->cx_api_view($c);},$rows)]);
    }

    public function api_corrections_create($request){
        if($e=$this->cx_api_guard())return $e;
        $p=$request->get_params();
        $files=$request->get_file_params();
        $r=$this->cx_create(self::$api_session['employee'],$this->cx_input(is_array($p)?$p:[]),'employee',$files['photo']??null);
        if(isset($r['error']))return $this->api_fail(\WorkforceOne\Api\ErrorMap::VALIDATION_FAILED,['reason'=>$r['error'],'message'=>$this->cx_error_message($r['error'])]);
        return $this->api_ok(['request'=>$this->cx_api_view($this->cx_get((int)$r['id']))],201);
    }

    public function api_corrections_pending($request){
        if($e=$this->cx_api_guard())return $e;
        return $this->api_ok(['requests'=>array_map(function($c){return $this->cx_api_view($c)+['employee'=>(string)$c->employee_name,'evidence'=>array_diff_key($c->evidence,['photo_url'=>1]),'step'=>(int)($c->approval_step??0),'stage'=>(string)$c->status];},$this->cx_to_decide())]);
    }

    public function api_corrections_decide($request){
        if($e=$this->cx_api_guard())return $e;
        $id=absint($request['id']);
        // The level and stage the app showed (3.31.122, optional): a request that moved on since is refused with reason "moved".
        $step=$request->get_param('step');$stage=$request->get_param('stage');
        $r=$this->cx_decide($id,sanitize_key((string)$request->get_param('decision')),sanitize_textarea_field((string)$request->get_param('note')),false,
            \WorkforceOne\Approvals\LevelGuard::posted(is_scalar($step)?(string)$step:null),is_string($stage)?$stage:null);
        if(in_array($r,['approved','rejected','advanced','pending_hr','closed'],true))return $this->api_ok(['outcome'=>$r,'request'=>$this->cx_api_view($this->cx_get($id))]);
        if($r==='not_found')return $this->api_fail(\WorkforceOne\Api\ErrorMap::NOT_FOUND);
        if(in_array($r,['access','own'],true))return $this->api_fail(\WorkforceOne\Api\ErrorMap::FORBIDDEN,['reason'=>$r]);
        return $this->api_fail(\WorkforceOne\Api\ErrorMap::VALIDATION_FAILED,['reason'=>$r,'message'=>$this->cx_error_message($r)]);
    }

    /* ------------------------------------------------------------------ My approvals / My requests (3.31.103) */

    /** A correction waiting for a decision, for the My approvals inbox. @return array<string,mixed>|null */
    private function cx_approval_card($id,$row=null,$light=false){
        $c=$row&&(int)$row->id===(int)$id?$row:$this->cx_get((int)$id);
        if(!$c || $c->status!=='pending')return null;
        if($light)return ['employee_id'=>(int)$c->employee_id,'tone'=>'correction','since'=>(string)$c->requested_at];   // (3.31.148)
        $facts=[[__('Day','workforce-one'),$this->cx_day_label((string)$c->work_date)],[__('Correction','workforce-one'),$this->cx_type_label((string)$c->type)],[__('Change','workforce-one'),$this->cx_change_text($c)]];
        if(trim((string)$c->reason)!=='')$facts[]=[__('Reason','workforce-one'),(string)$c->reason];
        return ['employee_id'=>(int)$c->employee_id,'tone'=>'correction','kind'=>__('Attendance correction','workforce-one'),
            'what'=>$this->cx_day_label((string)$c->work_date).' · '.$this->cx_change_text($c),'facts'=>$facts,'since'=>(string)$c->requested_at,
            'action'=>'ews_correction_decide','nonce'=>'ews_correction_decide_'.(int)$id,'fields'=>['correction_id'=>(int)$id,'request_stage'=>'pending'],'link'=>add_query_arg('ews_view','corrections',$this->app_home_url())]
            +($this->approvals_face?['face'=>['big'=>$this->cx_change_text($c),'line'=>$this->cx_day_label((string)$c->work_date),'quote'=>trim((string)$c->reason)]]:[]);   // 3.31.203
    }

    /**
     * Corrections waiting while their workflow is "Not set yet", for My approvals (QA 6): the same people as the Corrections
     * page (cx_can_manage, never one's own). The HR stage is not included. @return list<array<string,mixed>>
     */
    private function cx_legacy_approvals(){
        if(!$this->can('ews_manage_time') || !$this->corrections_enabled() || \WorkforceOne\Approvals\Workflows::isLevels($this->cx_workflow_mode()))return [];
        $this->ensure_corrections_schema_once();
        $me=get_current_user_id();$out=[];
        foreach($this->services()->correctionQuery()->toDecideOpen() as $c){
            if((int)$c->employee_user_id===$me || !$this->cx_can_manage((int)$c->employee_id))continue;
            $out[]=['key'=>['attendance_correction','attendance_correction',(int)$c->id],'employee_id'=>(int)$c->employee_id,'tone'=>'correction','since'=>(string)$c->requested_at,'wait'=>true,
                'make'=>function()use($c){$card=$this->cx_approval_card((int)$c->id,$c);if($card)$card['note_field']=true;return $card;},'allow'=>false,'active'=>false,'note_required'=>true,
                'who'=>__('Anyone who can manage Sign In / Out','workforce-one'),'why'=>__('The correction approval workflow is not set yet, so it is decided as before','workforce-one')];
        }
        return $out;
    }

    /** An employee's corrections for My requests, newest first. @return list<array<string,mixed>> */
    private function cx_my_requests($employee_id,$limit=20){
        if(!$this->corrections_enabled())return [];
        $this->ensure_corrections_schema_once();
        $out=[];
        foreach($this->services()->correctionStore()->myRequests((int)$employee_id,(int)$limit) as $c){
            $state=['pending'=>'waiting','pending_hr'=>'waiting','approved'=>'approved','rejected'=>'rejected','cancelled'=>'withdrawn'][$c->status]??'cancelled';
            $out[]=['key'=>'correction-'.(int)$c->id,'tone'=>'correction','title'=>__('Attendance correction','workforce-one').' · '.$this->cx_day_label((string)$c->work_date),
                'sub'=>$this->cx_change_text($c).($c->status==='pending_hr'?' · '.__('Waiting for HR','workforce-one'):''),'state'=>$state,'when'=>(string)$c->requested_at,
                'approval'=>['attendance_correction','attendance_correction',(int)$c->id],'withdraw'=>in_array($c->status,['pending','pending_hr'],true)?'correction':'','id'=>(int)$c->id,
                'note'=>$c->status==='rejected'?(string)$c->decision_note:'']
                +($this->requests_waiting?['name'=>__('Attendance correction','workforce-one'),'line'=>$this->cx_day_label((string)$c->work_date).' · '.$this->cx_change_text($c),'since'=>(string)$c->requested_at,'done_at'=>(string)($c->decided_at??''),
                    'hr_step'=>$c->status==='pending_hr'?__('HR','workforce-one'):'']:[]);
        }
        return $out;
    }

    /** The employee withdraws a correction still waiting (My requests; CorrectionRequests, 3.31.143). @return true|string */
    private function cx_withdraw($id,$employee_id){
        return $this->services()->correctionRequests()->withdraw((int)$id,(int)$employee_id,get_current_user_id());
    }

    /**
     * The correction sheet for the New request sheet of My requests (3.31.105): what is left this month, and the sheet itself.
     * balance (3.31.163): the "Your balance" card of My requests, from the same count (no extra query); null while its switch is off
     * or without a monthly limit.
     * @return array{html:string,used:int,limit:int,balance:?array<string,mixed>}
     */
    private function cx_new_request_sheet($emp){
        if(!$this->corrections_enabled() || !$emp)return ['html'=>'','used'=>0,'limit'=>0,'balance'=>null];
        $this->ensure_corrections_schema_once();
        wp_enqueue_style('workforce-one-corrections');wp_enqueue_script('workforce-one-corrections');
        $days=$this->cx_recent_days($emp);
        $s=$this->correction_settings();
        $used=$this->cx_month_count((int)$emp->id,current_time('Y-m-d'));
        return ['html'=>$this->render_template('app/correction-sheet',$this->cx_sheet_data($emp,$days)),'used'=>$used,'limit'=>(int)$s['monthly_limit'],
            'balance'=>$this->my_requests_cx_balance_on()?\WorkforceOne\Attendance\CorrectionBalance::card($s,$used):null];
    }

    /** Corrections balance in My requests (3.31.163, docs/tasks/corrections-balance.md): off by default; only with corrections and My approvals on. */
    private function my_requests_cx_balance_on(){
        return $this->corrections_enabled() && $this->my_approvals_enabled() && (bool)$this->option('ews_feature_my_requests_cx_balance');
    }
}
