<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Attendance\FaceMatch;

trait EWS_Frontend_Trait {

    /* The Face REST routes are registered by src/Api/Routes.php (workforce-one/v1/face/*). */
    public function face_rest_enroll($request){
        $emp=$this->current_employee(); if(!$emp)return new WP_Error('no_employee',__('Employee account not found','workforce-one'),array('status'=>403));
        $p=$request->get_json_params(); $tpl=isset($p['template'])&&is_array($p['template'])?$p['template']:array();
        if(count($tpl)<64)return new WP_Error('invalid_template',__('Invalid face template','workforce-one'),array('status'=>400));
        // An existing enrollment can only be replaced through the admin-approved reset workflow.
        if($this->face_template_for_employee($emp->id))return new WP_Error('already_enrolled',__('A face is already enrolled. Request a reset to enroll again.','workforce-one'),array('status'=>409));
        return $this->face_save_template($emp->id,$tpl)?array('ok'=>true):new WP_Error('save_failed',__('Could not save face template','workforce-one'),array('status'=>500));
    }
    /**
     * A single-use code the next verify must carry (3.31.91): a verify request recorded once cannot be
     * sent again later. Valid 2 minutes; asked for by the page right before each verification.
     */
    public function face_rest_challenge($request){
        $uid=get_current_user_id(); if(!$uid)return new WP_Error('no_user','',array('status'=>401));
        $code=wp_generate_password(32,false,false);
        set_transient('ews_face_challenge_'.$uid,hash('sha256',$code),120);
        $r=new WP_REST_Response(array('challenge'=>$code));$r->header('Cache-Control','no-store');
        return $r;
    }

    /** Uses up the challenge (whatever the outcome). */
    private function face_consume_challenge($code){
        $uid=get_current_user_id();$stored=get_transient('ews_face_challenge_'.$uid);
        delete_transient('ews_face_challenge_'.$uid);
        return is_string($code) && $code!=='' && is_string($stored) && hash_equals($stored,hash('sha256',$code));
    }

    /** Descriptors accepted in the last 30 days (at most 10), encrypted like the enrolled one. @return array<int,array{at:int,d:array<int,float>}> */
    private function face_recent($uid){
        $raw=get_user_meta($uid,$this->site_user_key('ews_face_recent'),true);
        $list=is_string($raw)&&$raw!==''?json_decode((string)$this->face_decrypt_json($raw),true):[];
        $list=is_array($list)?$list:[];
        return array_values(array_filter($list,function($x){return is_array($x)&&isset($x['at'],$x['d'])&&(int)$x['at']>time()-30*DAY_IN_SECONDS;}));
    }

    private function face_remember($uid,array $tpl){
        $list=$this->face_recent($uid);
        $list[]=['at'=>time(),'d'=>array_map('floatval',array_values($tpl))];
        update_user_meta($uid,$this->site_user_key('ews_face_recent'),$this->face_encrypt_json((string)wp_json_encode(array_slice($list,-10))));
    }

    public function face_rest_verify($request){
        $emp=$this->current_employee(); if(!$emp)return new WP_Error('no_employee',__('Employee account not found','workforce-one'),array('status'=>403));
        $p=$request->get_json_params(); $tpl=isset($p['template'])&&is_array($p['template'])?$p['template']:array();
        // Each face check is kept when "refused attempts" is on, with the photo when that is on (3.31.92).
        $photo=$this->face_photo_save($p['photo']??null);
        $keep=function($result,$reason)use($emp,&$photo){
            $this->evidence_keep($emp,['event_type'=>'face','result'=>$result,'reason'=>$reason,'source'=>'app','photo_key'=>$result==='face_ok'?null:($photo!==''?$photo:null)]);
            if($result!=='face_ok' && $photo!=='' && !$this->attempts_enabled())$this->private_files_delete('workforce-one-face-photos',$photo);
        };
        // A fresh code from /face/challenge (3.31.91): a recorded request cannot be replayed.
        if(!$this->face_consume_challenge($p['challenge']??'')){$keep('face_failed','face_challenge');return new WP_Error('face_challenge',__('The face check expired. Please try again.','workforce-one'),array('status'=>400));}
        $stored=$this->face_template_for_employee($emp->id); if(!$stored){$keep('face_failed','face_not_enrolled');return new WP_Error('not_enrolled',__('No face enrolled for this employee','workforce-one'),array('status'=>404));}
        // Only the decision is returned (no distance or threshold: that was a similarity oracle), and
        // failed attempts are limited per user (src/Attendance/FaceMatch.php: 5 in 10 minutes).
        $uid=get_current_user_id();$state=get_user_meta($uid,$this->site_user_key('ews_face_verify_failures'),true);$state=is_array($state)?$state:null;
        if(FaceMatch::lockedOut($state,time())){$keep('face_failed','face_locked');return $this->face_rate_limited(FaceMatch::retryAfter($state,time()));}
        $ok=FaceMatch::matches($tpl,$stored,(float)$this->face_signin_setting('face_match_threshold',.60));
        $reason='face_mismatch';
        // The same descriptor again (the enrolled one, or one accepted before) is not a live capture: refused
        // as a failed attempt, answered like a mismatch (no hint), written to the Audit Log (3.31.91).
        if($ok===true){
            $seen=array_merge([$stored],array_map(function($x){return $x['d'];},$this->face_recent($uid)));
            if(FaceMatch::isReplay($tpl,$seen)){
                $ok=false;$reason='face_replay';
                $this->audit('face_replay','employee',(int)$emp->id,$emp->name.' / a face descriptor already used was sent again (refused)');
            }
        }
        if($ok!==true){
            $state=FaceMatch::afterFailure($state,time());update_user_meta($uid,$this->site_user_key('ews_face_verify_failures'),$state);
            if($state['failures']===FaceMatch::MAX_FAILURES)$this->audit('face_verify_locked','employee',(int)$emp->id,$emp->name.' / '.FaceMatch::MAX_FAILURES.' failed Face verifications in '.(FaceMatch::WINDOW_SECONDS/60).' minutes');
            $keep('face_failed',$ok===null?'invalid_template':$reason);
            if($ok===null)return new WP_Error('invalid_template',__('Template size mismatch','workforce-one'),array('status'=>400));
            return array('ok'=>false);
        }
        delete_user_meta($uid,$this->site_user_key('ews_face_verify_failures'));
        $this->face_remember($uid,$tpl);
        $keep('face_ok','face_ok');
        // The photo goes with the Sign In / Out this check allows (face_photo_take in record_time_event).
        $this->face_photo_hold($photo);
        return array('ok'=>true,'face_token'=>$this->face_issue_token());
    }

    private function face_rate_limited($retry_after){
        $r=new WP_REST_Response(array('code'=>'rate_limited','message'=>__('Too many Face verification attempts. Please wait a few minutes and try again.','workforce-one'),'data'=>array('status'=>429,'retry_after'=>(int)$retry_after)),429);
        $r->header('Retry-After',(string)(int)$retry_after);
        return $r;
    }
    public function face_rest_reset_request($request){
        $emp=$this->current_employee();
        if(!$emp)return new WP_Error('no_employee',__('Employee account not found','workforce-one'),array('status'=>403));
        if(!$this->face_template_for_employee($emp->id))return new WP_Error('not_enrolled',__('No face is currently enrolled.','workforce-one'),array('status'=>404));
        if($this->face_reset_requested($emp->id))return array('ok'=>true,'already_requested'=>true);
        $ok=$this->face_request_reset($emp->id,get_current_user_id());
        if(!$ok)return new WP_Error('request_failed',__('Could not submit the face reset request.','workforce-one'),array('status'=>500));
        return array('ok'=>true,'requested'=>true);
    }

    public function face_rest_delete($request){
        $p=$request->get_json_params();$id=absint($p['employee_id']??0);$emp=$this->current_employee();
        // Employees must not be able to delete their own enrollment: that would bypass the reset approval workflow.
        if(!$id||!$this->can('ews_manage_employees'))return new WP_Error('forbidden',__('You cannot remove this face profile','workforce-one'),array('status'=>403));
        return array('ok'=>$this->face_delete_template($id));
    }


        private function css(){
        return '';
    }

    private function status_html($s){
            $cls=preg_replace('/[^A-Za-z0-9-]/','-',str_replace(' ','-',$s));
            $type=$this->schedule_type_config($s);
            if($type){
                $icon=$type['icon']??'•';
                $style='background:'.esc_attr($type['bg_color']).';color:'.esc_attr($type['text_color']).';border:1px solid '.esc_attr($type['border_color']).';';
            }else{
                $special=[
                    'Absent'=>['✕','#fee2e2','#991b1b','#fecaca'],
                    'General Leave'=>['▣','#fffbeb','#92400e','#fde68a'],
                    'Early Leave'=>['↩','#f3e8ff','#6d28d9','#ddd6fe'],
                    'Not Set'=>['—','#f2f4f7','#667085','#e5e7eb']
                ];
                $v=$special[$s]??['•','#f2f4f7','#667085','#e5e7eb'];
                $icon=$v[0];$style='background:'.$v[1].';color:'.$v[2].';border:1px solid '.$v[3].';';
            }
            return '<span class="ews-status '.$cls.'" style="'.$style.'">'.$icon.' '.esc_html($s).'</span>';
        }

            /**
             * Where an admin-post handler sends the person back to in the app: app_view_url() builds on the
             * current address, which inside admin-post.php is admin-post.php itself, so a redirect built with it opened a
             * blank page without an action. The app page the form was posted from (not admin-post.php or a wp-admin page), else the
             * app's page; one-time results are dropped, and so is what another view had put in the address.
             */
            private function app_return_url($view,array $strip=[]){
            $view=sanitize_key($view);
            $url=wp_get_referer();
            if(!$url || strpos((string)wp_parse_url($url,PHP_URL_PATH),'/wp-admin/')!==false)$url=$this->app_home_url();   // admin-post.php, or a wp-admin page: the app
            $query=[];parse_str((string)wp_parse_url($url,PHP_URL_QUERY),$query);
            $keys=array_map('strval',array_keys($query));
            $drop=array_merge(array_values(array_filter($keys,function($k){return \WorkforceOne\Ui\OnceKeys::isOnce($k);})),$this->app_view_dropped_keys($view));
            $from=isset($query['ews_view'])?sanitize_key((string)$query['ews_view']):'';
            if($from!=='' && $from!==$view)$drop=array_merge($drop,array_diff($keys,\WorkforceOne\Ui\OnceKeys::ROUTING,['ews_view']));
            if($drop||$strip)$url=remove_query_arg(array_values(array_unique(array_merge($drop,$strip))),$url);
            return add_query_arg('ews_view',$view,$url);
        }

            /** The address keys a link to $view never keeps: results of forms, sheets to open, and another module's state. @return string[] */
            private function app_view_dropped_keys($view){
            $keys=[
                'leave_error','leave_sent','leave_done','leave_cancel_sent','leave_cancel_error',
                'early_error','time_success','time_error','break_success','break_error','ews_note_sig','overtime_sent','overtime_error','saved','imported','grid_saved',
                'time_reset','time_saved','swap_error','swap_sent','swap_done','vacation_sent','vacation_error','vacation_done','vacation_rejected','profile_updated','profile_error','password_updated','password_error',
                'cx','cx_date','dw_open','ann','ann_act','ann_tab','ann_f','ann_by','ann_p'
            ];
            // In particular, edit_task is an instruction to render a task editor; keeping it while navigating to Leave/Attendance
            // causes Tasks to reopen the previously selected task when the user returns.
            if($view!=='tasks')$keys=array_merge($keys,['edit_task','task_tab','task_status','task_priority','task','task_done']);
            if($view!=='notifications')$keys[]='notification_tab';
            return $keys;
        }

            private function app_view_url($view){
            $url=remove_query_arg(array_merge(['ews_view'],$this->app_view_dropped_keys(sanitize_key($view))));
            // Any one-time result of a form (dw_added, overtime_done, cx_error…) is shown once, then dropped
            // from the menu links; otherwise its popup comes back on every page.
            $once=array_filter(array_map('strval',array_keys($_GET)),function($k){return \WorkforceOne\Ui\OnceKeys::isOnce($k);}); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- key names only
            if($once)$url=remove_query_arg(array_values($once),$url);
            $view=sanitize_key($view);
            // A link to another view starts clean (3.31.111): what one view put in the address (site, start, dw_day…) means
            // nothing to another, and Reports opened on a payout's date. Only WordPress's own routing and the app mode stay.
            $current=isset($_GET['ews_view'])?sanitize_key(wp_unslash($_GET['ews_view'])):''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
            if($current!=='' && $current!==$view){
                $drop=array_diff(array_map('strval',array_keys($_GET)),\WorkforceOne\Ui\OnceKeys::ROUTING,['ews_view']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- key names only
                if($drop)$url=remove_query_arg(array_values($drop),$url);
            }
            // Module-specific state must not leak into another module (app_view_dropped_keys: the task editor, the notifications tab).
            return add_query_arg('ews_view',$view,$url);
        }

        private function ux_modal($title,$message,$type='error',$confirm=false,$confirm_text='',$cancel_text=''){
            if($confirm_text==='')$confirm_text=__('Confirm','workforce-one');
            if($cancel_text==='')$cancel_text=__('Cancel','workforce-one');
            $type=in_array($type,['error','success','warning','info'],true)?$type:'info';
            $id='ews-ux-modal-'.wp_generate_uuid4();
            $icon=['error'=>'!','success'=>'✓','warning'=>'!','info'=>'i'][$type];
            $actions=$confirm?'<button type="button" class="ews-ux-cancel">'.esc_html($cancel_text).'</button><button type="button" class="ews-ux-confirm">'.esc_html($confirm_text).'</button>':'<button type="button" class="ews-ux-ok">'.esc_html__('OK','workforce-one').'</button>';
            return '<div id="'.esc_attr($id).'" class="ews-ux-modal" data-type="'.esc_attr($type).'" role="dialog" aria-modal="true"><div class="ews-ux-modal-card"><button type="button" class="ews-ux-close" aria-label="'.esc_attr__('Close','workforce-one').'">×</button><div class="ews-ux-icon">'.$icon.'</div><h3>'.esc_html($title).'</h3><p>'.esc_html($message).'</p><div class="ews-ux-actions">'.$actions.'</div></div></div>';
        }
        private function ux_notice_from_query(){
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
            if(isset($_GET['grid_locked'])){
                // Week lock (3.31.121): the week became final while the grid was open.
                $count=absint($_GET['grid_locked']);
                $saved=absint($_GET['grid_saved']??0);
                /* translators: %d: number of schedule changes */
                $title=sprintf(_n('%d change was not saved','%d changes were not saved',$count,'workforce-one'),$count);
                $message=__('This week is final now.','workforce-one');
                /* translators: %d: number of schedule changes */
                if($saved>0)$message.=' '.sprintf(_n('%d other change was saved successfully.','%d other changes were saved successfully.',$saved,'workforce-one'),$saved);
                $conflicts=absint($_GET['grid_conflict']??0);
                /* translators: %d: number of schedule changes */
                if($conflicts>0)$message.=' '.sprintf(_n('%d schedule change was not saved because another manager changed the same cell before you saved.','%d schedule changes were not saved because another manager changed the same cell before you saved.',$conflicts,'workforce-one'),$conflicts);
                $message.=' '.__('To change a day of a final week, ask HR.','workforce-one');
                return $this->ux_modal($title,$message,'error');
            }
            if(isset($_GET['grid_conflict'])){
                $count=absint($_GET['grid_conflict']);
                $saved=absint($_GET['grid_saved']??0);
                /* translators: %d: number of schedule changes */
                $message=sprintf(_n('%d schedule change was not saved because another manager changed the same cell before you saved.','%d schedule changes were not saved because another manager changed the same cell before you saved.',$count,'workforce-one'),$count);
                /* translators: %d: number of schedule changes */
                if($saved>0)$message.=' '.sprintf(_n('%d other change was saved successfully.','%d other changes were saved successfully.',$saved,'workforce-one'),$saved);
                $message.=' '.__('Please refresh the Attendance page and review the latest schedule.','workforce-one');
                $paused=absint($_GET['grid_paused']??0);   // limited mode (3.32.5)
                /* translators: %d: number of schedule changes */
                if($paused>0)$message.=' '.sprintf(_n('%d change was not saved','%d changes were not saved',$paused,'workforce-one'),$paused).'. '.$this->license_plan_text();
                return $this->ux_modal(__('Schedule Conflict','workforce-one'),$message,'warning');
            }
            if(isset($_GET['grid_paused'])){
                // Limited mode (3.32.5, docs/tasks/limited-schedule.md): the days that are not planning were left as they were.
                $count=absint($_GET['grid_paused']);
                $saved=absint($_GET['grid_saved']??$_GET['imported']??0);
                /* translators: %d: number of schedule changes */
                $title=sprintf(_n('%d change was not saved','%d changes were not saved',$count,'workforce-one'),$count);
                $message=$this->license_plan_text();
                /* translators: %d: number of schedule changes */
                if($saved>0)$message.=' '.sprintf(_n('%d other change was saved successfully.','%d other changes were saved successfully.',$saved,'workforce-one'),$saved);
                return $this->ux_modal($title,$message,'warning');
            }
            if(isset($_GET['cx_sent'])||isset($_GET['cx_done'])||isset($_GET['cx_error']))return $this->cx_notice();
            if(sanitize_key($_GET['ews_view']??'')==='attendance' && (isset($_GET['sc_sent'])||isset($_GET['sc_error']))){$n=$this->sc_grid_notice();return $this->ux_modal($n['title'],$n['text'],$n['type']);}   // change requests to HR (3.31.169)
            foreach(['dw_error','dw_saved','dw_added','dw_moved','dw_adv','dw_paid','dw_change'] as $k)if(isset($_GET[$k]))return $this->dw_notice();
            $map=[

                'saved'=>['success',__('Saved Successfully','workforce-one'),__('Your changes have been saved.','workforce-one')],
                'leave_sent'=>['success',__('Request Submitted','workforce-one'),__('Your leave request has been submitted.','workforce-one')],
                'leave_done'=>['success',__('Request Updated','workforce-one'),__('The leave request has been updated.','workforce-one')],
                'leave_cancel_sent'=>['success',__('Cancellation Submitted','workforce-one'),__('Your cancellation request has been submitted.','workforce-one')],
                'time_success'=>['success',__('Attendance Updated','workforce-one'),__('Your attendance action was completed successfully.','workforce-one')],
                'time_reset'=>['success',__('Day Reset','workforce-one'),__('The selected attendance day has been reset successfully.','workforce-one')],
                'grid_saved'=>['success',__('Attendance Saved','workforce-one'),__('The attendance schedule has been updated.','workforce-one')],
                'overtime_done'=>['success',__('Overtime Updated','workforce-one'),__('The overtime request has been updated.','workforce-one')],
                'overtime_rejected'=>['success',__('Overtime Rejected','workforce-one'),__('The overtime request has been rejected.','workforce-one')],
            ];
            foreach($map as $key=>$v){if(isset($_GET[$key]))return $this->ux_modal($v[1],$v[2],$v[0]);}
            // The text of these three comes in the address; it is shown only when this site signed it for this person (3.31.188).
            if(($n=$this->flash_text('time_error'))!=='')return $this->ux_modal(__('Attendance Action Not Completed','workforce-one'),$n,'error');
            if(($n=$this->flash_text('break_error'))!=='')return $this->ux_modal(__('Break Action Not Completed','workforce-one'),$n,'error');
            if(($n=$this->flash_text('break_success'))!=='')return $this->ux_modal(__('Break Updated','workforce-one'),$n,'success');
            if(isset($_GET['overtime_error'])){
                $m=['self'=>__('You cannot decide your own request. Another approver must.','workforce-one'),'disabled'=>__('Overtime Requests are currently disabled.','workforce-one'),'access'=>__('You do not have permission to perform this action.','workforce-one'),'invalid'=>__('Please review the overtime request and try again.','workforce-one'),'not_found'=>__('The overtime request could not be found.','workforce-one'),'save'=>__('The overtime request could not be updated. Please try again.','workforce-one'),'employee'=>__('Your account is not linked to an active employee.','workforce-one'),'date'=>__('Please select a valid future date.','workforce-one'),'time'=>__('Please enter a valid overtime time range.','workforce-one'),'reason'=>__('Please enter a reason for the overtime request.','workforce-one'),'overlap'=>__('The requested overtime overlaps another overtime request.','workforce-one'),'busy'=>__('Another request of yours is being saved. Try again in a moment.','workforce-one'),'note'=>__('Write why you reject it, then reject it again.','workforce-one'),'moved'=>__('This request moved to another approval level since you opened the page, so nothing was changed. Open it again to see where it is.','workforce-one')];
                return $this->ux_modal(__('Overtime Action Not Completed','workforce-one'),$m[sanitize_key($_GET['overtime_error'])]??__('Please review the overtime request and try again.','workforce-one'),'error');
            }
            if(isset($_GET['overtime_sent']))return $this->ux_modal(__('Overtime Request Submitted','workforce-one'),__('Your overtime request has been submitted.','workforce-one'),'success');
            if(isset($_GET['vacation_error'])){
                $m=['self'=>__('You cannot decide your own request. Another approver must.','workforce-one'),'date'=>__('Please select a valid future date range.','workforce-one'),'no_working_days'=>__('The selected range contains no working days.','workforce-one'),'overlap'=>__('You already have a pending or approved vacation overlapping this period.','workforce-one'),'employee'=>__('Your account is not linked to an active employee.','workforce-one'),'save'=>__('We could not save the vacation request. Please try again.','workforce-one')];
                return $this->ux_modal(__('Vacation Request Not Submitted','workforce-one'),$m[sanitize_key($_GET['vacation_error'])]??__('Please review the vacation details and try again.','workforce-one'),'error');
            }
            if(isset($_GET['vacation_sent']))return $this->ux_modal(__('Vacation Request Submitted','workforce-one'),__('Your vacation request has been submitted.','workforce-one'),'success');
            if(isset($_GET['vacation_done']))return $this->ux_modal(__('Vacation Request Updated','workforce-one'),__('The vacation request has been updated.','workforce-one'),'success');
            $ews_view=sanitize_key($_GET['ews_view']??'');
            if($ews_view==='schedule' && isset($_GET['swap_error']))return $this->ux_modal(__('Shift Swap Not Completed','workforce-one'),$this->swap_notice_text('error',sanitize_key($_GET['swap_error'])),'error');
            if($ews_view==='schedule' && isset($_GET['swap_sent']))return $this->ux_modal(__('Shift Swap Submitted','workforce-one'),__('Your shift swap request has been submitted.','workforce-one'),'success');
            if($ews_view==='schedule' && isset($_GET['swap_done']))return $this->ux_modal(__('Shift Swap Updated','workforce-one'),$this->swap_notice_text('done',sanitize_key($_GET['swap_done'])),'success');
            if(isset($_GET['leave_cancel_error'])){   // asked from My requests (3.31.158); the Leave page keeps its own page
                $m=['not_approved'=>__('Only an approved leave can be cancelled.','workforce-one'),'already_pending'=>__('You already asked to cancel this leave. It is waiting for a decision.','workforce-one'),
                    'already_rejected'=>__('Cancelling this leave was refused, so it cannot be asked again.','workforce-one'),'already_cancelled'=>__('This leave is already cancelled.','workforce-one'),
                    'started'=>__('This leave has started or starts today, so it can no longer be cancelled.','workforce-one'),'closed'=>__('A cancellation was already asked for this leave and closed, so it cannot be asked again.','workforce-one'),
                    'not_started'=>__('This leave has not started yet; ask to cancel all of it instead.','workforce-one'),'ending'=>__('This leave ends today, so there are no days left to cancel.','workforce-one'),
                    'day'=>__('Pick the day you are back at work: from the first day of the leave (or today) up to its last day.','workforce-one'),'no_days'=>__('No leave day is left from that day on.','workforce-one'),'save'=>__('The cancellation could not be asked. Please try again.','workforce-one')];
                return $this->ux_modal(__('Cancellation Not Submitted','workforce-one'),$m[sanitize_key($_GET['leave_cancel_error'])]??$m['save'],'error');
            }
            if(isset($_GET['leave_error'])){
                $m=['self'=>__('You cannot decide your own request. Another approver must.','workforce-one'),'date'=>__('Please select a valid future date range.','workforce-one'),'no_working_days'=>__('The selected range contains no working days.','workforce-one'),'overlap'=>__('You already have a pending or approved leave overlapping this period.','workforce-one'),'balance'=>__('Insufficient available balance for this Leave Type.','workforce-one'),'cross_year'=>__('A leave cannot span two calendar years. Please submit one request for each year.','workforce-one'),'too_late'=>__('This leave can no longer be asked for those days: it is too long after them.','workforce-one'),'employee'=>__('Your account is not linked to an active employee.','workforce-one'),'save'=>__('We could not save the leave request. Please try again.','workforce-one'),'busy'=>__('Another request of yours is being saved. Try again in a moment.','workforce-one'),'note'=>__('Write why you reject it, then reject it again.','workforce-one'),'substitute'=>__('Pick who decides for you while you are away.','workforce-one'),'substitute_bad'=>__('That person cannot decide for you on these days (away themselves, or not allowed). Pick someone else.','workforce-one'),'moved'=>__('This request moved to another approval level since you opened the page, so nothing was changed. Open it again to see where it is.','workforce-one'),'decided'=>__('It was already decided, so nothing was changed.','workforce-one')];
                $code=sanitize_key($_GET['leave_error']);
                if(strpos($code,'files_')===0)return $this->ux_modal(__('Leave Request Not Submitted','workforce-one'),$this->leave_files_message($code),'error');   // leave attachments (3.31.174)
                if(strpos($code,'limit_')===0)return $this->ux_modal(__('Leave Request Not Submitted','workforce-one'),$this->leave_limit_message($code),'error');   // a full or closed day (3.31.226)
                return $this->ux_modal(__('Leave Request Not Submitted','workforce-one'),$m[$code]??__('Please review the leave details and try again.','workforce-one'),'error');
            }
            if(isset($_GET['early_error'])){
                $m=['future_date'=>__('Please select a future date for Early Leave.','workforce-one'),'working_day'=>__('Early Leave is available only on a configured working day.','workforce-one'),'office_only'=>__('Early Leave is available only on an Office workday. It cannot be requested on Work From Home or Leave/Vacation days.','workforce-one'),'max_duration'=>__('The requested Early Leave exceeds the maximum duration allowed for one request.','workforce-one'),'monthly_limit'=>__('The requested Early Leave exceeds the remaining monthly allowance.','workforce-one'),'save'=>__('We could not submit the Early Leave request. Please try again.','workforce-one'),'approval_conflict'=>__('This request can no longer be approved because the employee is no longer scheduled for an eligible Office workday.','workforce-one'),'decided'=>__('This request was already decided or withdrawn, so nothing was changed.','workforce-one')];
                return $this->ux_modal(__('Early Leave Not Available','workforce-one'),$m[sanitize_key($_GET['early_error'])]??__('Please review the Early Leave details and try again.','workforce-one'),'error');
            }
            return '';
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
        }
        private function ux_clean_url(){
            $url=remove_query_arg(['leave_error','leave_sent','leave_done','leave_cancel_sent','early_error','time_success','time_error','break_success','break_error','ews_note_sig','overtime_sent','overtime_error','saved','imported','grid_saved','time_reset','time_saved']);
            return $url;
        }
        private function frontend_confirmation_config(){
            return ['global'=>(bool)$this->option('ews_confirm_global'),'actions'=>\WorkforceOne\Settings\FeatureSettings::confirmState($this->option('ews_confirmation_actions'))];
        }
        private function ews_empty_state($title,$text='',$action_url='',$action_label=''){
            $html='<div class="ews-empty-state" role="status"><div class="ews-empty-icon" aria-hidden="true">○</div><div class="ews-empty-title">'.esc_html($title).'</div>';
            if($text!=='')$html.='<div class="ews-empty-text">'.esc_html($text).'</div>';
            if($action_url && $action_label)$html.='<a class="ews-btn ews-empty-action" href="'.esc_url($action_url).'">'.esc_html($action_label).'</a>';
            return $html.'</div>';
        }





    /** Only on an iPhone or iPad (which says it is a Mac): files open in the share sheet, over the page (assets/js/files.js). */
    private function enqueue_files_script(){
        if(!preg_match('/iPhone|iPad|iPod|Macintosh/',(string)sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']??''))))return;
        wp_enqueue_script('workforce-one-files',$this->plugin_url('assets/js/files.js'),[],EWS_ASSET_VERSION,true);
        wp_add_inline_script('workforce-one-files','window.ewsFiles='.wp_json_encode(['actions'=>\WorkforceOne\Support\Download::FILES,'text'=>[
            'wait'=>__('Preparing the file…','workforce-one'),'open'=>__('Open or save','workforce-one'),'close'=>__('Close','workforce-one'),
            'fail'=>__('The file could not be prepared. Please try again.','workforce-one')]]).';','before');
    }

    public function enqueue_frontend_assets(){
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- only picks which scripts and styles the view loads
            $root=plugin_dir_url(dirname(__DIR__) . '/employee-schedule-manager.php');
            $ver=defined('EWS_ASSET_VERSION') ? EWS_ASSET_VERSION : '3.22.81';
            // Page-specific scripts: registered on every front-end request (a view can also be
            // rendered by its own shortcode) and enqueued by the view that needs them.
            wp_register_script('workforce-one-jsqr', $root.'assets/vendor/jsQR-1.4.0.js', [], '1.4.0', true);
            wp_register_script('workforce-one-time', $root.'assets/js/time.js', ['wp-i18n'], $ver, true);
            wp_set_script_translations('workforce-one-time', 'workforce-one', dirname(__DIR__).'/languages');
            wp_register_script('workforce-one-schedule', $root.'assets/js/schedule.js', [], $ver, true);
            wp_register_script('workforce-one-attendance-grid', $root.'assets/js/attendance-grid.js', [], $ver, true);
            wp_register_script('workforce-one-office-minimum', $root.'assets/js/office-minimum.js', ['workforce-one-attendance-grid'], $ver, true);
            wp_register_script('workforce-one-app-attendance-insights', $root.'assets/js/app-attendance-insights.js', [], $ver, true);
            wp_register_script('workforce-one-leave', $root.'assets/js/leave.js', [], $ver, true);
            wp_register_script('workforce-one-overtime', $root.'assets/js/overtime.js', [], $ver, true);
            wp_register_script('workforce-one-sheet', $root.'assets/js/sheet.js', [], $ver, true);
            wp_register_script('workforce-one-attendance-cards', $root.'assets/js/attendance-cards.js', ['workforce-one-sheet'], $ver, true);
            wp_register_script('workforce-one-corrections', $root.'assets/js/corrections.js', [], $ver, true);
            wp_register_script('workforce-one-daily-workers', $root.'assets/js/daily-workers.js', [], $ver, true);
            wp_register_script('workforce-one-tasks', $root.'assets/js/tasks.js', [], $ver, true);
            wp_register_script('workforce-one-employees', $root.'assets/js/employees.js', [], $ver, true);
            wp_register_script('workforce-one-my-profile', $root.'assets/js/my-profile.js', [], $ver, true);
            wp_register_script('workforce-one-app-whatsapp', $root.'assets/js/app-whatsapp.js', [], $ver, true);   // WhatsApp (3.31.178): enqueued only by its card
            wp_register_script('workforce-one-people', $root.'assets/js/people.js', [], $ver, true);
            wp_register_script('workforce-one-reports', $root.'assets/js/reports.js', [], $ver, true);
            wp_register_script('workforce-one-presence-scan', $root.'assets/js/presence-scan.js', ['workforce-one-jsqr'], $ver, true);
            wp_register_style('workforce-one', $root.'assets/css/workforce-one.css', [], $ver);
            wp_register_style('workforce-one-login', $root.'assets/css/app-login.css', ['workforce-one'], $ver);
            wp_register_style('workforce-one-notifications-page', $root.'assets/css/app-notifications.css', ['workforce-one'], $ver);
            wp_style_add_data('workforce-one-notifications-page', 'rtl', 'replace');
            wp_register_script('workforce-one-notifications', $root.'assets/js/notifications.js', [], $ver, true);
            wp_style_add_data('workforce-one-login', 'rtl', 'replace');
            wp_register_script('workforce-one-login', $root.'assets/js/login.js', [], $ver, true);
            wp_register_style('workforce-one-pay', $root.'assets/css/app-pay.css', ['workforce-one'], $ver);
            wp_style_add_data('workforce-one-pay', 'rtl', 'replace');
            wp_register_style('workforce-one-home', $root.'assets/css/app-home.css', ['workforce-one'], $ver);
            wp_register_style('workforce-one-time-page', $root.'assets/css/app-time.css', ['workforce-one'], $ver);
            wp_register_style('workforce-one-leave-page', $root.'assets/css/app-leave.css', ['workforce-one'], $ver);
            wp_register_style('workforce-one-requests', $root.'assets/css/app-requests.css', ['workforce-one'], $ver);
            wp_register_style('workforce-one-employees-page', $root.'assets/css/app-employees.css', ['workforce-one'], $ver);
            wp_style_add_data('workforce-one-employees-page', 'rtl', 'replace');
            wp_register_style('workforce-one-presence-page', $root.'assets/css/app-presence.css', ['workforce-one'], $ver);
            wp_style_add_data('workforce-one-presence-page', 'rtl', 'replace');
            wp_style_add_data('workforce-one-requests', 'rtl', 'replace');
            wp_register_style('workforce-one-corrections', $root.'assets/css/app-corrections.css', ['workforce-one-requests'], $ver);
            wp_style_add_data('workforce-one-corrections', 'rtl', 'replace');
            wp_register_style('workforce-one-daily-workers', $root.'assets/css/app-daily-workers.css', ['workforce-one-requests'], $ver);
            wp_style_add_data('workforce-one-daily-workers', 'rtl', 'replace');
            wp_style_add_data('workforce-one-leave-page', 'rtl', 'replace');
            wp_register_style('workforce-one-schedule-page', $root.'assets/css/app-schedule.css', ['workforce-one'], $ver);
            wp_style_add_data('workforce-one-schedule-page', 'rtl', 'replace');
            wp_register_style('workforce-one-polls-page', $root.'assets/css/app-polls.css', ['workforce-one'], $ver);
            wp_style_add_data('workforce-one-polls-page', 'rtl', 'replace');
            wp_register_style('workforce-one-announcements', $root.'assets/css/app-announcements.css', ['workforce-one'], $ver);   // 3.31.205: enqueued only while on
            wp_style_add_data('workforce-one-announcements', 'rtl', 'replace');
            wp_register_style('workforce-one-journey', $root.'assets/css/app-journey.css', ['workforce-one'], $ver);   // 3.31.222: enqueued only while on
            wp_style_add_data('workforce-one-journey', 'rtl', 'replace');
            wp_register_script('workforce-one-announcements', $root.'assets/js/announcements.js', [], $ver, true);
            wp_register_style('workforce-one-profile-page', $root.'assets/css/app-profile.css', ['workforce-one'], $ver);
            wp_style_add_data('workforce-one-profile-page', 'rtl', 'replace');
            wp_register_style('workforce-one-app-whatsapp', $root.'assets/css/app-whatsapp.css', ['workforce-one'], $ver);   // WhatsApp (3.31.178): enqueued only by its card
            wp_style_add_data('workforce-one-app-whatsapp', 'rtl', 'replace');
            wp_register_style('workforce-one-people-page', $root.'assets/css/app-people.css', ['workforce-one'], $ver);
            wp_style_add_data('workforce-one-people-page', 'rtl', 'replace');
            wp_register_style('workforce-one-team-page', $root.'assets/css/app-team.css', ['workforce-one'], $ver);
            wp_register_style('workforce-one-approvals-page', $root.'assets/css/app-approvals.css', ['workforce-one'], $ver);
            wp_style_add_data('workforce-one-approvals-page', 'rtl', 'replace');
            wp_register_style('workforce-one-requests-waiting', $root.'assets/css/app-requests-waiting.css', ['workforce-one-approvals-page'], $ver);   // 3.31.202, only while it is on
            wp_style_add_data('workforce-one-requests-waiting', 'rtl', 'replace');
            wp_register_script('workforce-one-requests-waiting', $root.'assets/js/requests-waiting.js', [], $ver, true);
            wp_register_style('workforce-one-approvals-overdue', $root.'assets/css/app-approvals-overdue.css', ['workforce-one-approvals-page'], $ver);   // 3.31.203, only while it is on
            wp_style_add_data('workforce-one-approvals-overdue', 'rtl', 'replace');
            wp_register_script('workforce-one-approvals-overdue', $root.'assets/js/approvals-overdue.js', ['workforce-one-approvals'], $ver, true);
            wp_register_script('workforce-one-approvals', $root.'assets/js/approvals.js', [], $ver, true);
            wp_register_script('workforce-one-my-requests', $root.'assets/js/my-requests.js', ['workforce-one-sheet'], $ver, true);
            wp_register_script('workforce-one-hr-letters', $root.'assets/js/hr-letters.js', ['workforce-one-my-requests'], $ver, true);   // HL3: the HR letter form
            wp_style_add_data('workforce-one-team-page', 'rtl', 'replace');
            wp_register_style('workforce-one-attendance-page', $root.'assets/css/app-attendance.css', ['workforce-one'], $ver);
            wp_style_add_data('workforce-one-attendance-page', 'rtl', 'replace');
            wp_register_style('workforce-one-attendance-compact', $root.'assets/css/app-attendance-compact.css', ['workforce-one-attendance-page'], $ver);   // 3.31.198, only while it is on
            wp_style_add_data('workforce-one-attendance-compact', 'rtl', 'replace');
            wp_register_style('workforce-one-reports-page', $root.'assets/css/app-reports.css', ['workforce-one'], $ver);
            wp_style_add_data('workforce-one-reports-page', 'rtl', 'replace');
            wp_register_style('workforce-one-office-days', $root.'assets/css/app-office-days.css', ['workforce-one-reports-page'], $ver);   // 3.31.220: enqueued only by its page
            wp_style_add_data('workforce-one-office-days', 'rtl', 'replace');
            wp_register_script('workforce-one-office-days', $root.'assets/js/office-days.js', [], $ver, true);
            wp_register_style('workforce-one-insights-page', $root.'assets/css/app-insights.css', ['workforce-one'], $ver);
            wp_style_add_data('workforce-one-insights-page', 'rtl', 'replace');
            // Attendance Insights, the Pulse look (3.31.195): enqueued only by its page while it is on.
            wp_register_style('workforce-one-insights-pulse', $root.'assets/css/app-insights-pulse.css', ['workforce-one-requests'], $ver);
            wp_style_add_data('workforce-one-insights-pulse', 'rtl', 'replace');
            wp_register_script('workforce-one-app-insights-pulse', $root.'assets/js/app-insights-pulse.js', ['workforce-one-sheet'], $ver, true);
            wp_style_add_data('workforce-one-time-page', 'rtl', 'replace');
            wp_style_add_data('workforce-one-home', 'rtl', 'replace');
            wp_style_add_data('workforce-one', 'rtl', 'replace');
            if(!$this->pwa_is_employee_app_page()) return;
            wp_enqueue_style('workforce-one', $root.'assets/css/workforce-one.css', [], $ver);
            // assets/css/*-rtl.css are generated with rtlcss from the LTR files (see assets/css/README.md).
            wp_style_add_data('workforce-one', 'rtl', 'replace');
            // The app frame (templates/app/layout.php) and the theme from wp-admin → Appearance.
            wp_enqueue_style('workforce-one-shell', $root.'assets/css/app-shell.css', ['workforce-one'], $ver);
            wp_style_add_data('workforce-one-shell', 'rtl', 'replace');
            wp_add_inline_style('workforce-one-shell', $this->appearance_css());
            // Skeleton loading (3.31.168): nothing is added while it is off.
            if($this->skeleton_enabled() && is_user_logged_in()){
                wp_enqueue_style('workforce-one-skeleton', $root.'assets/css/app-skeleton.css', ['workforce-one-shell'], $ver);
                wp_style_add_data('workforce-one-skeleton', 'rtl', 'replace');
                wp_enqueue_script('workforce-one-skeleton', $root.'assets/js/skeleton.js', [], $ver, true);
            }
            // Signed out, the app page is the login (templates/app/login.php): its styles in the <head>.
            if(!is_user_logged_in())$this->enqueue_login_assets();
            // Occasions (3.31.145): the occasion's stylesheet in the <head> too (nothing while off: occasion_now() returns null first).
            if(($occ=$this->occasion_now(is_user_logged_in()?'app':'login'))!==null)$this->occasion_assets($occ);
            // In the <head> on the Home page, so it does not flash unstyled (the view enqueues it too, for its shortcode).
            $view=sanitize_key($_GET['ews_view']??'dashboard');
            if($view==='dashboard')wp_enqueue_style('workforce-one-home');
            if($view==='time')wp_enqueue_style('workforce-one-time-page');
            if($view==='vacation')wp_enqueue_style('workforce-one-leave-page');
            if($view==='schedule')wp_enqueue_style('workforce-one-schedule-page');
            if($view==='overtime'||$view==='schedule'||$view==='tasks'||$view==='corrections')wp_enqueue_style('workforce-one-requests');
            if(($view==='corrections'||$view==='time') && $this->corrections_enabled()){wp_enqueue_style('workforce-one-requests');wp_enqueue_style('workforce-one-corrections');}
            if(in_array($view,['sites','payout','worker'],true) && $this->dw_enabled()){wp_enqueue_style('workforce-one-requests');wp_enqueue_style('workforce-one-daily-workers');}
            if($view==='presence')wp_enqueue_style('workforce-one-presence-page');
            if($view==='employees')wp_enqueue_style('workforce-one-employees-page');
            if($view==='notifications')wp_enqueue_style('workforce-one-notifications-page');
            if($view==='polls'||$view==='dashboard')wp_enqueue_style('workforce-one-polls-page');
            if(($view==='announcements'||$view==='dashboard') && $this->announce_on())wp_enqueue_style('workforce-one-announcements');
            if(($view==='journey'||$view==='employees') && $this->journey_on())wp_enqueue_style('workforce-one-journey');
            if($view==='profile'||$view==='employee')wp_enqueue_style('workforce-one-profile-page');
            if($view==='people'||$view==='employee')wp_enqueue_style('workforce-one-people-page');
            if($view==='attendance')wp_enqueue_style($this->attendance_compact_enabled()?'workforce-one-attendance-compact':'workforce-one-attendance-page');
            if($view==='team')wp_enqueue_style('workforce-one-team-page');
            if(in_array($view,['approvals','requests'],true) || $this->my_approvals_enabled())wp_enqueue_style('workforce-one-approvals-page');
            if($view==='approvals' && $this->approvals_overdue_on())wp_enqueue_style('workforce-one-approvals-overdue');
            if($view==='requests' && $this->requests_waiting_on())wp_enqueue_style('workforce-one-requests-waiting');
            if($view==='reports')wp_enqueue_style('workforce-one-reports-page');
            if($view==='reports' && $this->office_days_tab())wp_enqueue_style('workforce-one-office-days');
            if($view==='attendance-insights')wp_enqueue_style($this->insights_pulse_enabled()?'workforce-one-insights-pulse':'workforce-one-insights-page');
            wp_enqueue_script('workforce-one', $root.'assets/js/workforce-one.js', ['wp-i18n'], $ver, true);
            wp_set_script_translations('workforce-one', 'workforce-one', dirname(__DIR__).'/languages');
            $this->enqueue_files_script();
            wp_add_inline_script('workforce-one','window.ewsConfirmationConfig='.wp_json_encode($this->frontend_confirmation_config()).';','before');
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
        }

    private function smart_nudge_settings(){
        return \WorkforceOne\Settings\SmartNudges::config($this->option('ews_smart_nudges'));
    }

    private function smart_nudge_dismissed($user_id=null){
        $user_id=$user_id===null?get_current_user_id():absint($user_id);
        if(!$user_id)return [];
        $raw=get_user_meta($user_id,$this->site_user_key('ews_smart_nudge_dismissed'),true);
        if(!is_array($raw))return [];
        $now=time();$clean=[];
        foreach($raw as $key=>$ts){if($key && (int)$ts>$now-30*DAY_IN_SECONDS)$clean[sanitize_key($key)]=(int)$ts;}
        if($clean!==$raw)update_user_meta($user_id,$this->site_user_key('ews_smart_nudge_dismissed'),$clean);
        return $clean;
    }

    private function smart_nudge_is_dismissed($id,$dismissed){return isset($dismissed[sanitize_key($id)]);}

    private function smart_nudge_minutes($time){
        if(!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',(string)$time))return null;
        [$h,$m]=array_map('intval',explode(':',$time));return ($h*60)+$m;
    }

    // $prefetch: the cron's reads for all its employees at once (3.31.148): 'leave' => employee id => pending rows, 'schedule' => employee id => tomorrow's
    // status, with 'tomorrow' the day they are for; without it (the app's call for one person) each is read here, as before.
    private function smart_nudge_for_employee($emp,$user_id=null,$prefetch=null){
        global $wpdb;
        if(!$emp)return [];
        // Without attendance tracking there is no Sign In reminder, but the other reminders still apply.
        // The cron reads only employees with attendance tracked (3.31.167: no query per person to ask again).
        $tracks_attendance=is_array($prefetch)&&!empty($prefetch['tracked'])?true:$this->employee_attendance_enabled((int)$emp->id);
        $user_id=$user_id===null?get_current_user_id():absint($user_id);
        if(!$user_id)return [];
        $cfg=$this->smart_nudge_settings();
        $smart_enabled=!empty($cfg['enabled']);
        $attendance_enabled=!empty($cfg['items']['attendance']);
        if(!$smart_enabled && !$attendance_enabled)return [];
        $dismissed=$this->smart_nudge_dismissed($user_id);$today=current_time('Y-m-d');$nudges=[];
        $add=function($id,$kind,$icon,$title,$message,$url,$action)use(&$nudges,$dismissed){
            if($this->smart_nudge_is_dismissed($id,$dismissed))return;
            $nudges[]=['id'=>$id,'kind'=>$kind,'icon'=>$icon,'title'=>$title,'message'=>$message,'url'=>$url,'action'=>$action];
        };

        if($tracks_attendance && !empty($cfg['items']['attendance'])){
            // The cron read today's rows and Sign Ins for everyone at once (3.31.167); a day other than today (a night shift) is read here as before.
            $att_day=is_array($prefetch)&&isset($prefetch['today_rows'])?(string)$this->attendance_day((int)$emp->id):'';
            $pre=$att_day!==''&&$att_day===($prefetch['today']??'');
            $sch=$pre?($prefetch['today_rows'][(int)$emp->id]??null):$this->today_schedule_for_employee((int)$emp->id);
            if($sch && $this->schedule_type_requires_sign_in($sch->status) && empty($this->company_leave_dates($today,$today)) && !$this->journey_not_started((int)$emp->id,$today)){
                if($pre)$signed=!empty($prefetch['signed'][(int)$emp->id]);
                else{$events=$this->today_events((int)$emp->id);$signed=!empty($events['sign_in'])||!empty($events['late_sign_in']);}
                if(!$signed){
                    $h=$this->working_hours((int)$emp->id);$start=$this->smart_nudge_minutes($h['start']??'');$now=$this->smart_nudge_minutes(current_time('H:i'));
                    if($start!==null && $now!==null && $now >= $start+(int)$cfg['attendance_after'] && $this->sign_in_window_open((int)$emp->id)){
                        // The identity includes the effective schedule inputs. If an admin changes the same day's schedule,
                        // the old dismissed/sent reminder must not suppress the reminder for the new schedule.
                        $schedule_fingerprint=substr(md5($today.'|'.(string)($sch->status??'').'|'.(string)($h['start']??'').'|'.(string)($h['normal_until']??'').'|'.(string)($h['sign_in_cutoff_minutes']??240)),0,12);
                        $add('attendance-'.$today.'-'.$schedule_fingerprint,'attendance','⏰','Quick reminder','Your workday started at '.date_i18n('g:i A',strtotime($today.' '.$h['start'])).'. You are not signed in yet.',add_query_arg('ews_view','time',$this->app_home_url()),'Sign In');
                    }
                }
            }
        }

        if($smart_enabled && !empty($cfg['items']['tasks']) && $this->tasks_enabled()){
            $this->ensure_tasks_schema();$table=$wpdb->prefix.'ews_tasks';$uid=$user_id;
            $rows=$wpdb->get_results($wpdb->prepare("SELECT id,title,due_date,status,priority FROM %i WHERE is_template=0 AND status<>%s AND due_date IS NOT NULL AND due_date<=%s AND (assigned_to=%d OR (assigned_to IS NULL AND created_by=%d)) ORDER BY due_date ASC, id DESC LIMIT 5",$table,'completed',$today,(int)$emp->id,$uid));
            foreach($rows as $r){
                $overdue=((string)$r->due_date<$today);$label=$overdue?__('Task overdue','workforce-one'):__('Due today','workforce-one');
                $title='“'.wp_strip_all_tags((string)$r->title).'”';
                /* translators: 1: task title, 2: due date */
                $message=$overdue?sprintf(__('%1$s was due on %2$s.','workforce-one'),$title,date_i18n('D, d M',strtotime($r->due_date))):sprintf(/* translators: %s: task title */__('%s is due today.','workforce-one'),$title);
                $add('task-'.$r->id.'-'.$r->due_date,'task','',$label,$message,add_query_arg(['ews_view'=>'tasks','task'=>(int)$r->id],$this->app_home_url()),__('Open Task','workforce-one'));
            }
        }

        if($smart_enabled && !empty($cfg['items']['leave'])){
            $leave_table=$this->leaves;
            $pending=is_array($prefetch) && isset($prefetch['leave'])?($prefetch['leave'][(int)$emp->id]??[]):$wpdb->get_results($wpdb->prepare("SELECT id,start_date,end_date,requested_days FROM %i WHERE employee_id=%d AND status='Pending' ORDER BY requested_at DESC LIMIT 3",$leave_table,(int)$emp->id));
            foreach($pending as $r){
                $range=$r->start_date===$r->end_date?date_i18n('D, d M',strtotime($r->start_date)):date_i18n('D, d M',strtotime($r->start_date)).' → '.date_i18n('D, d M',strtotime($r->end_date));
                $add('leave-'.$r->id,'leave','🏖','Leave request waiting','Your leave request for '.$range.' is still pending.',add_query_arg('ews_view',$this->leave_page_view(),$this->app_home_url()),'View Request');
            }
        }

        if($smart_enabled && !empty($cfg['items']['schedule'])){
            $tomorrow=gmdate('Y-m-d',strtotime($today.' +1 day'));
            if(is_array($prefetch) && isset($prefetch['schedule']) && ($prefetch['tomorrow']??'')===$tomorrow)$next=isset($prefetch['schedule'][(int)$emp->id])?(object)['status'=>$prefetch['schedule'][(int)$emp->id]]:null;   // the day moved on since the cron read it: read it here
            else $next=$wpdb->get_row($wpdb->prepare("SELECT status FROM %i WHERE employee_id=%d AND work_date=%s LIMIT 1",$this->schedule,(int)$emp->id,$tomorrow));
            if($next){
                $status=(string)$next->status;$label=$status==='WFH'?'🏠 WFH':($status==='Office'?'🏢 Office':$status);
                $add('schedule-'.$tomorrow,'schedule','📅','Tomorrow’s schedule','You are scheduled for '.$label.' tomorrow.', add_query_arg('ews_view','schedule',$this->app_home_url()),'View Schedule');
            }
        }
        return array_slice($nudges,0,6);
    }

    /**
     * What the cron's employees need from the database, read once for all of them (3.31.148): their user meta into the cache (the dismissed and
     * pushed lists), and, when those reminders are on, pending leave and tomorrow's schedule. The tasks, today's schedule and Sign In reads stay per person.
     * @param list<object> $employees id, wp_user_id @param array<string,mixed> $cfg @return array<string,mixed>
     */
    private function smart_nudges_prefetch($employees,$cfg){
        $ids=array_values(array_unique(array_map(function($e){return (int)$e->id;},$employees)));
        $users=array_values(array_unique(array_map(function($e){return (int)$e->wp_user_id;},$employees)));
        // The users and their meta into the cache in one read each (3.31.180: the push read each user's row again).
        foreach(array_chunk($users,500) as $chunk)cache_users($chunk);
        $out=['tracked'=>true];   // the cron's query keeps only employees with attendance tracked
        // Everyone's phones in one query (3.31.180: it was one query per person pushed).
        $out['devices']=$this->push_devices_by_user($users);
        // The Sign In reminder (3.31.167): everyone's shift, today's schedule row and today's Sign Ins in three reads, not four per person.
        if(!empty($cfg['items']['attendance'])){
            $this->prime_shift_cache($employees);
            $today=current_time('Y-m-d');
            $rows=[];
            foreach($this->services()->scheduleDays()->rowsOn($today) as $r)if(!isset($rows[(int)$r->employee_id]))$rows[(int)$r->employee_id]=$r;
            $out['today']=$today;$out['today_rows']=$rows;
            $out['signed']=$this->services()->attendanceLog()->signedInOn($ids,$today);
        }
        if(!empty($cfg['enabled']) && !empty($cfg['items']['leave'])){
            $out['leave']=\WorkforceOne\Settings\SmartNudges::firstPerEmployee($this->leave_pending_newest_first($ids),3);
        }
        if(!empty($cfg['enabled']) && !empty($cfg['items']['schedule'])){
            $tomorrow=gmdate('Y-m-d',strtotime(current_time('Y-m-d').' +1 day'));
            $out['schedule']=$this->services()->scheduleDays()->statusesOn($tomorrow);$out['tomorrow']=$tomorrow;   // everyone's row that day; the loop reads only its employees
        }
        return $out;
    }

    public function smart_nudges_cron(){
        $started=microtime(true);$last_run=time();update_option('ews_smart_nudges_last_run',$last_run,false);
        $cfg=$this->smart_nudge_settings();
        $smart_enabled=!empty($cfg['enabled']);
        $attendance_enabled=!empty($cfg['items']['attendance']);
        $result=['employees'=>0,'nudges'=>0,'sent'=>0,'skipped'=>0,'reason'=>''];
        if((!$smart_enabled && !$attendance_enabled) || !method_exists($this,'push_custom_notification')){
            $result['reason']='Smart Nudges disabled or Push sender unavailable';update_option('ews_smart_nudges_last_result',$result,false);return;
        }
        global $wpdb;
        $employees=$wpdb->get_results($wpdb->prepare("SELECT id,name,wp_user_id FROM %i WHERE active=1 AND wp_user_id>0 AND attendance_enabled=1 ORDER BY id ASC",$this->employees));
        if(!$employees){$result['reason']='No active linked employees';update_option('ews_smart_nudges_last_result',$result,false);return;}
        $result['employees']=count($employees);
        $prefetch=$this->smart_nudges_prefetch($employees,$cfg);
        foreach($employees as $emp){
            $uid=(int)$emp->wp_user_id;
            $nudges=$this->smart_nudge_for_employee($emp,$uid,$prefetch);
            if(!$nudges)continue;
            $pushed=get_user_meta($uid,$this->site_user_key('ews_smart_nudge_pushed'),true);
            if(!is_array($pushed))$pushed=[];
            $before=$pushed;$now=time();
            foreach($pushed as $key=>$ts){
                // Attendance state is an array (count + last_sent); legacy states are timestamps.
                $expiry=is_array($ts)?(int)($ts['last_sent']??0):(int)$ts;
                if($expiry>0 && $expiry<$now-30*DAY_IN_SECONDS)unset($pushed[$key]);
            }
            foreach($nudges as $n){
                $result['nudges']++;
                $id=sanitize_key($n['id']);
                $is_attendance=(strpos($id,'attendance-')===0);
                $state=$pushed[$id]??null;
                if($is_attendance){
                    if(is_array($state)){
                        $count=max(0,(int)($state['count']??0));
                        $last=max(0,(int)($state['last_sent']??0));
                    }elseif($state){
                        // Backward compatibility with the one-shot timestamp format.
                        $count=1;$last=(int)$state;
                    }else{$count=0;$last=0;}
                    $cfg_now=$this->smart_nudge_settings();
                    $max=(int)$cfg_now['attendance_max_reminders'];
                    $repeat=!empty($cfg_now['attendance_repeat']);
                    $interval=max(5,(int)$cfg_now['attendance_repeat_interval'])*60;
                    $should_send=($count===0)||($repeat && $count<$max && $last>0 && $now >= $last+$interval);
                    if(!$should_send){$result['skipped']++;continue;}
                    $sent=$this->push_custom_notification($uid,'Workforce One · '.$n['title'],$n['message'],'smart_nudge',0,$n['url'],$prefetch['devices']);
                    // The first reminder also on WhatsApp, when the person linked it (off by default: nothing changes while off).
                    // One a day on WhatsApp, even if the day's schedule changes the reminder's identity (review).
                    $waDay='wa-'.current_time('Y-m-d');
                    $wa=$count===0&&!isset($pushed[$waDay])&&$this->whatsapp_nudge($uid,$n['message'],$n['url']);
                    if($wa)$pushed[$waDay]=$now;
                    if($sent>0||$wa){$pushed[$id]=['count'=>$count+1,'last_sent'=>$now];$result['sent']++;}else{$result['skipped']++;}
                    continue;
                }
                if(isset($pushed[$id])){$result['skipped']++;continue;}
                $sent=$this->push_custom_notification($uid,'Workforce One · '.$n['title'],$n['message'],'smart_nudge',0,$n['url'],$prefetch['devices']);
                if($sent>0){$pushed[$id]=$now;$result['sent']++;}else{$result['skipped']++;}
            }
            if($pushed!==$before)update_user_meta($uid,$this->site_user_key('ews_smart_nudge_pushed'),$pushed);   // nothing new: no write (3.31.180)
        }
        $result['reason']='Completed in '.number_format(microtime(true)-$started,3).'s';
        update_option('ews_smart_nudges_last_result',$result,false);
    }

    public function smart_nudge_dismiss(){
        if(!is_user_logged_in())wp_die('You must be logged in.');
        $id=sanitize_key($_GET['nudge_id']??'');
        if(!$id)wp_die('Invalid nudge.');
        check_admin_referer('ews_smart_nudge_dismiss_'.$id);
        $raw=get_user_meta(get_current_user_id(),$this->site_user_key('ews_smart_nudge_dismissed'),true);if(!is_array($raw))$raw=[];
        $raw[$id]=time();update_user_meta(get_current_user_id(),$this->site_user_key('ews_smart_nudge_dismissed'),$raw);
        $ref=wp_get_referer();if(!$ref)$ref=$this->app_home_url();wp_safe_redirect($ref);exit;
    }

    private function employee_moments_for_today(){
        global $wpdb;
        if(!(int)$this->option('ews_employee_moments_enabled')) return [];
        $saved=$this->option('ews_employee_moments');
        if(!is_array($saved)||empty($saved)) return [];
        $ids=array_filter(array_map('absint',array_keys($saved)));
        if(!$ids) return [];
        $today=current_time('Y-m-d');
        $out=[];
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names are the plugin's own, built from $wpdb->prefix; the IN list holds integers only
        $rows=$wpdb->get_results("SELECT id,name FROM {$this->employees} WHERE active=1 AND id IN (".implode(',',$ids).") ORDER BY name ASC");
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
        foreach($rows as $e){
            $id=(int)$e->id; $row=is_array($saved[$id]??null)?$saved[$id]:[];
            foreach(\WorkforceOne\Settings\Moments::forDate((string)($row['birthday']??''),(string)($row['join_date']??''),$today) as $m){
                if($m['type']==='birthday')$out[]=['type'=>'birthday','employee_id'=>$id,'name'=>$e->name,'icon'=>'🎂','title'=>'Birthday','message'=>'Happy birthday, '.(string)$e->name.'!'];
                elseif($m['type']==='anniversary')$out[]=['type'=>'anniversary','employee_id'=>$id,'name'=>$e->name,'icon'=>'🎉','title'=>'Work Anniversary','message'=>$e->name.' is celebrating '.$m['years'].' '.($m['years']===1?'year':'years').' with the team!'];
                else $out[]=['type'=>'welcome','employee_id'=>$id,'name'=>$e->name,'icon'=>'👋','title'=>'Welcome','message'=>'Welcome to Workforce One, '.$e->name.'!'];
            }
        }
        return $out;
    }

    private function week_dates(){
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
            $raw=sanitize_text_field(wp_unslash($_GET['week']??current_time('Y-m-d')));
            return $this->week_dates_configured($raw);
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
        }

    /* Request statuses are stored in English (and compared in code); translate only for display. */
    private function status_label($status){
        $map=['pending'=>__('Pending','workforce-one'),'approved'=>__('Approved','workforce-one'),'rejected'=>__('Rejected','workforce-one'),'cancelled'=>__('Cancelled','workforce-one'),'accepted'=>__('Accepted','workforce-one'),'completed'=>__('Completed','workforce-one'),'expired'=>__('Expired','workforce-one'),'verified'=>__('Verified','workforce-one')];
        return $map[strtolower(trim((string)$status))]??$status;
    }

    /* sign_in_classification() values are stored and compared in English; translate only for display. */
    private function sign_in_classification_label($c){
        $map=['On Time'=>__('On Time','workforce-one'),'Late Arrival'=>__('Late Arrival','workforce-one')];
        return $map[$c]??$c;
    }

    private function time_content(){
            if(!is_user_logged_in())return $this->login_page();
            $emp=$this->current_employee();
            if($emp && !$this->employee_attendance_enabled((int)$emp->id)){wp_enqueue_style('workforce-one-time-page');return '<div class="ews-time-card wfo-clock"><div class="ews-time-block wfo-clock-empty"><div class="ews-time-icon">'.\WorkforceOne\Ui\Icons::svg('attendance',30).'</div><h2>'.esc_html__('Attendance tracking is disabled','workforce-one').'</h2><p>'.esc_html__('Attendance is not required for your employee profile.','workforce-one').'</p></div></div>';}
            $sch=$emp?$this->today_schedule_for_employee($emp->id):null;$ev=$emp?$this->today_events($emp->id):[];
            $working=$sch&&$this->schedule_type_requires_sign_in($sch->status);
            $today=$emp?$this->attendance_day($emp->id):current_time('Y-m-d'); // an overnight shift after midnight is still yesterday's
            if($this->company_leave_dates($today,$today))$working=false;$sign_in_open=$this->sign_in_window_open();
            $hours=$this->working_hours($emp?$emp->id:0);$grace_period=$this->attendance_grace_period($emp?$emp->id:0);$face_signin_enabled=$this->face_signin_enabled();$requires_location=$sch?$this->schedule_type_requires_location($sch->status):false;$break_data=($emp&&$this->break_enabled())?$this->break_ui_data($emp->id):null;
            $signin_bounds=$this->sign_in_window_bounds($emp?$emp->id:0);
            $hours_start_label=$this->format_time_label($hours['start']);
            $hours_end_label=$this->format_time_label($hours['end']);
            $sign_in_status_label=isset($ev['sign_in'])?$this->sign_in_classification_label($this->sign_in_classification($ev['sign_in']->event_at,$emp?(int)$emp->id:0)):'';
            $face_enrolled=(bool)$this->face_template_for_employee($emp?$emp->id:0);
            $face_settings=$this->face_signin_settings();
            $face_vendor_url=$this->plugin_url('assets/vendor/face-api/');
            $qr_enabled=$this->presence_qr_enabled();
            $presence_enabled=$this->presence_verification_enabled();
            $presence_url=$this->app_view_url('presence');
            // The picture at the top of the page (display only): avatar, where the employee is in the day, the ring.
            $clock_state=\WorkforceOne\Ui\ClockFace::state($ev,$break_data && !empty($break_data['open']));
            $signed_in_at=isset($ev['sign_in'])?$ev['sign_in']->event_at:(isset($ev['late_sign_in'])?$ev['late_sign_in']->event_at:null);
            $early=$emp&&$signed_in_at?$this->early_sign_in_counts((int)$emp->id,$today,$signed_in_at):null;   // signed in before the start: from when their time counts (3.31.225)
            $clock_progress=\WorkforceOne\Ui\ClockFace::progress($clock_state,current_time('timestamp'),$signin_bounds,$signed_in_at?($early?$early['from']:(int)strtotime($signed_in_at)):null);
            $counts_from=$early&&$early['from']>(int)strtotime($signed_in_at)?date_i18n('g:i A',$early['from']):'';
            $picture=$this->employee_picture_url($emp);
            $initials=$emp?(\WorkforceOne\Employees\ProfileSummary::initials((string)$emp->name)?:'ME'):'';
            wp_enqueue_style('workforce-one'); // already enqueued on the app page; needed when only [employee_attendance] is used
            wp_enqueue_style('workforce-one-time-page');
            wp_enqueue_script('workforce-one-time');
            if($qr_enabled)wp_enqueue_script('workforce-one-jsqr');
            $branch_today=$emp?$this->branch_today((int)$emp->id):null;   // 3.31.72
            return $this->render_template('app/time',compact('emp','sch','ev','working','today','sign_in_open','hours','grace_period','face_signin_enabled','requires_location','break_data','branch_today',
                'signin_bounds','hours_start_label','hours_end_label','sign_in_status_label','face_enrolled','face_settings','face_vendor_url','qr_enabled','presence_enabled','presence_url',
                'clock_state','clock_progress','signed_in_at','counts_from','picture','initials')+['corrections_html'=>$this->cx_time_panel($emp),
                // The result of the last Sign In / Out, only when this site signed it (3.31.188).
                'time_success_note'=>$this->flash_text('time_success'),'time_error_note'=>$this->flash_text('time_error'),
                // A photo is kept with each face check (3.31.92): the camera screen says so.
                'face_photo_days'=>$this->face_photo_enabled()?(int)$this->evidence_settings()['photo_days']:0,
                'face_photo_viewers'=>$this->evidence_settings()['photo_viewers']]);
        }
    private function redirect($args=[]){
            $u=wp_get_referer()?:$this->app_home_url();
            /*
             * Flash messages are one-shot. Clear any previous flash params
             * before adding the new result, otherwise a stale success/error
             * from an earlier action can survive and reappear on an
             * unrelated redirect (e.g. an old swap_sent leaking into an
             * attendance grid save result).
             */
            $u=remove_query_arg(['preview','time_success','time_error','time_reset','time_saved',
                'saved','imported','rejected','grid_saved','grid_skipped','grid_invalid','grid_conflict','grid_locked','grid_leave','grid_paused',
                'leave_sent','leave_error','leave_done','leave_cancel_sent','early_error',
                'break_success','break_error','ews_note_sig','overtime_sent','overtime_error','overtime_done','overtime_rejected',
                'swap_error','swap_sent','swap_done','sc_sent','sc_error',
                'vacation_sent','vacation_error','vacation_done','vacation_rejected'], $u);
            wp_safe_redirect(add_query_arg($args,$u));exit;
        }

    public function reports(){return $this->app();}

    public function schedule(){return $this->app();}

    public function attendance(){return $this->app();}
}
