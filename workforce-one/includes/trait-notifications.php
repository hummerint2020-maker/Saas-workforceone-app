<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Notifications\PushEndpoint;
use WorkforceOne\Notifications\Inbox;
use WorkforceOne\Notifications\InboxSchema;
use WorkforceOne\Notifications\WordPressInboxStore;

trait EWS_Notifications_Trait {

    /** @var array<string,\WorkforceOne\Notifications\Inbox> One inbox per site, including switch_to_blog() requests. */
    private $notification_inboxes = [];
    /** @var array<string,\WorkforceOne\Notifications\InboxSchema> */
    private $notification_inbox_schemas = [];
    private static $ews_vapid_public_key_cache = null;
    /** Pushes waiting for the end of this request (notify()); see push_flush(). */
    private static $ews_push_queue = [];

    private function notification_inbox(): Inbox {
        global $wpdb;
        $site=$wpdb->prefix;
        if(!isset($this->notification_inboxes[$site]))$this->notification_inboxes[$site]=new Inbox(new WordPressInboxStore($wpdb));
        return $this->notification_inboxes[$site];
    }

    private function invalidate_notification_unread_cache($user_id=0){
        $this->notification_inbox()->invalidateUnread(absint($user_id));
    }

    private function notification_policy_categories(){
        return [
            'schedule'=>['label'=>'Schedule','description'=>'Schedule changes and updates.','push_default'=>1],
            'leave'=>['label'=>'Leave','description'=>'Leave requests and decisions.','push_default'=>0],
            'vacation'=>['label'=>'Vacation','description'=>'Vacation requests and decisions.','push_default'=>0],
            'early_leave'=>['label'=>'Early Leave','description'=>'Early leave requests and decisions.','push_default'=>0],
            'overtime'=>['label'=>'Overtime','description'=>'Overtime requests and decisions.','push_default'=>0],
            'swap'=>['label'=>'Shift Swap','description'=>'Shift swap requests and outcomes.','push_default'=>1],
            'break'=>['label'=>'Break','description'=>'Important break alerts and updates.','push_default'=>0],
            'task'=>['label'=>'Tasks','description'=>'Task assignments and status changes.','push_default'=>0],
            'face_reset'=>['label'=>'Face Reset','description'=>'Face reset requests and decisions.','push_default'=>0],
            'system'=>['label'=>'System','description'=>'General administrative system notifications.','push_default'=>0],
            'smart_nudge'=>['label'=>'Smart Nudges','description'=>'Actionable employee reminders and attention prompts.','push_default'=>1],
            'achievement'=>['label'=>'Achievements','description'=>'Employee achievement and recognition notifications.','push_default'=>1],
            'recognition'=>['label'=>'Recognition','description'=>'Kudos and employee recognition notifications.','push_default'=>1],
            'payroll'=>['label'=>'Payroll','description'=>'A payslip is ready in My Pay.','push_default'=>1],
            'correction'=>['label'=>'Attendance Corrections','description'=>'Correction requests and decisions.','push_default'=>1],
            'signout_reminder'=>['label'=>'Sign Out reminder','description'=>'End of the day: you signed in and did not sign out (with Attendance Corrections).','push_default'=>1],
            'office_minimum'=>['label'=>'Office Minimum','description'=>'Weekly reminder of next week\'s days below the office minimum.','push_default'=>1],
            'daily_workers'=>['label'=>'Daily Workers','description'=>'Day sheet change requests and decisions.','push_default'=>1],
            // Sent before 3.31.94 but missing here, so never pushed to phones.
            'attendance'=>['label'=>'Refused Sign In','description'=>'An employee was refused Sign In several times in a day (to their managers).','push_default'=>1],
            'poll'=>['label'=>'Polls','description'=>'A new poll to answer.','push_default'=>1],
            'presence'=>['label'=>'Presence Verification','description'=>'A request to verify your presence, which expires in minutes.','push_default'=>1],
        ]+($this->announce_on()?['announcement'=>['label'=>'Announcements','description'=>'A company announcement, and the reminder to confirm an important one.','push_default'=>1]]:[])   // 3.31.205: only while on
         +($this->journey_on()?['journey'=>['label'=>'Employee journey','description'=>'Steps for someone who starts or leaves: new ones, and the reminders. Never a name.','push_default'=>1]]:[]);   // 3.31.222: the same
    }

    private function notification_policy_defaults(){
        $defaults=[];
        foreach($this->notification_policy_categories() as $key=>$cat){
            $defaults[$key]=['in_app'=>1,'push'=>(int)$cat['push_default'],'mandatory'=>0];
        }
        return $defaults;
    }

    private function notification_policy(){
        $defaults=$this->notification_policy_defaults();
        $saved=$this->option('ews_notification_policy');
        if(!is_array($saved))$saved=[];
        // The Sign Out reminder had the corrections switches before 3.31.95: a site that set them keeps them.
        if(!isset($saved['signout_reminder']) && isset($saved['correction']) && is_array($saved['correction']))$saved['signout_reminder']=$saved['correction'];
        foreach($defaults as $key=>$row){
            if(isset($saved[$key]) && is_array($saved[$key])){
                $defaults[$key]['in_app']=!empty($saved[$key]['in_app'])?1:0;
                $defaults[$key]['push']=!empty($saved[$key]['push'])?1:0;
                $defaults[$key]['mandatory']=!empty($saved[$key]['mandatory'])?1:0;
            }
        }
        return $defaults;
    }

    private function notification_policy_for($category){
        $category=sanitize_key($category);
        $policy=$this->notification_policy();
        return isset($policy[$category])?$policy[$category]:['in_app'=>1,'push'=>0,'mandatory'=>0];
    }

    private function notification_push_allowed($category){
        $p=$this->notification_policy_for($category);
        return !empty($p['push']) || !empty($p['mandatory']);
    }

    private function notification_in_app_allowed($category){
        return !empty($this->notification_policy_for($category)['in_app']);
    }

    private function ensure_notifications_schema($force=false){
        global $wpdb;
        $site=$wpdb->prefix;
        if(!isset($this->notification_inbox_schemas[$site]))$this->notification_inbox_schemas[$site]=new InboxSchema($wpdb);
        $this->notification_inbox_schemas[$site]->ensure((bool)$force,$this->ews_schema_is_current());
    }

    /** Saves an in-app notification when the policy for $category allows it. */
    private function notification_insert($user_id,$category,$title,$message,$type,$entity,$entity_id,$link=''){
        global $wpdb;
        $user_id=absint($user_id);
        if(!$user_id||!$this->notification_in_app_allowed($category))return 0;   // no recipient: nothing to save, not a failed write
        $this->ensure_notifications_schema();
        $id=$this->notification_inbox()->publish([
            'user_id'=>$user_id,
            'title'=>sanitize_text_field($title),
            'message'=>wp_kses_post($message),
            'type'=>sanitize_key($type),
            'entity'=>$entity?sanitize_key($entity):null,
            'entity_id'=>$entity_id?absint($entity_id):null,
            'is_read'=>0,
            'created_at'=>current_time('mysql'),
            'link'=>$link!==''?esc_url_raw($link):null,
        ]);
        if(!$id){
            if(method_exists($this,'audit')) $this->audit('notification_insert_failed','notification',0,'user_id='.$user_id.'; '.$wpdb->last_error);
            if(defined('WP_DEBUG') && WP_DEBUG && function_exists('error_log')) error_log('[Workforce One] notification_insert_failed: '.$wpdb->last_error);
            return 0;
        }
        return $id;
    }

    /**
     * The one way to tell a user about something: saves the in-app notification and queues the push,
     * each as the Notifications policy for $category allows. The push is sent after the response
     * (push_flush() hands it to WP-Cron), so a slow or dead push service never holds up the action
     * that caused it, and a push failure can never undo or break it.
     * Options: url (push link; default the app view named after the category), entity and type
     * (stored with the notification; default the category), entity_id, push (false: in-app only).
     * @param array{url?:string,entity?:string,type?:string,entity_id?:int,push?:bool} $opt
     * @return int the notification id, or 0 when none was saved
     */
    private function notify($user_id,$category,$title,$message,array $opt=[]){
        $user_id=absint($user_id);
        if(!$user_id || !$this->still_here([$user_id]))return 0;   // nobody, or someone who left (3.31.230)
        $category=sanitize_key($category);
        $entity=sanitize_key($opt['entity']??$category);
        $type=sanitize_key($opt['type']??$category);
        $entity_id=absint($opt['entity_id']??0);
        // Where it takes its reader, from the phone and from the Notifications page alike (3.31.94).
        $link=!empty($opt['url'])?(string)$opt['url']:$this->notification_default_link($category,$entity,$entity_id);
        // Or the page the administrator chose for this kind (Notification Settings → Opens, 3.31.95).
        $link=\WorkforceOne\Notifications\Links::apply($this->notification_destinations(),$category,$link,(string)$this->app_home_url(),home_url('/'));
        $reachable=$this->notification_user_may_open($user_id,$link);
        $id=$this->notification_insert($user_id,$category,$title,$message,$type,$entity,$entity_id,$reachable?$link:'');
        if(!$reachable){
            // A page this person may not open: the app's Notifications page, with this notification shown.
            $link=$this->notification_focus_link($id);
            if($id)$this->notification_inbox()->setLink($id,esc_url_raw($link));
        }
        if(($opt['push']??true) && $this->notification_push_allowed($category)){
            // Opening it from the phone marks it read (ews_nid, see notification_mark_landed()).
            $url=$id?add_query_arg('ews_nid',$id,$link):$link;
            if(!self::$ews_push_queue)add_action('shutdown',[$this,'push_flush'],1);
            self::$ews_push_queue[]=['user_id'=>$user_id,'title'=>(string)$title,'message'=>(string)$message,'category'=>$category,'entity_id'=>$entity_id,'url'=>$url];
        }
        // WhatsApp (3.31.178): off by default, and then this reads only the options WordPress already loaded.
        if(($opt['whatsapp']??true) && $this->whatsapp_on())$this->whatsapp_queue_notify($user_id,$category,$id?add_query_arg('ews_nid',$id,$link):$link,(string)$message,(int)$id,$entity,$entity_id);
        return $id;
    }

    /** The page chosen for each kind in Notification Settings (only kinds not on the recommended page). @return array<string,array{to:string,link?:string}> */
    private function notification_destinations(){
        $saved=$this->option('ews_notification_links');
        return is_array($saved)?$saved:[];
    }

    /** A notification's own app page (src/Notifications/Links.php); a task's notification opens its details. */
    private function notification_default_link($category,$entity='',$entity_id=0){
        $view=\WorkforceOne\Notifications\Links::view((string)$category,(string)$entity);
        $url=add_query_arg('ews_view',$view,$this->app_home_url());
        return ($view==='tasks' && $entity_id)?add_query_arg('task',(int)$entity_id,$url):$url;
    }

    /** The app's Notifications page with one notification shown. */
    private function notification_focus_link($id){
        $url=add_query_arg('ews_view','notifications',$this->app_home_url());
        return $id?add_query_arg('nid',(int)$id,$url).'#ews-notification-'.(int)$id:$url;
    }

    /** May this person open the link: a wp-admin page or an app page that needs a permission? */
    private function notification_user_may_open($user_id,$link){
        $cap=\WorkforceOne\Notifications\Links::capability((string)$link,(string)wp_parse_url(admin_url('/'),PHP_URL_PATH));
        return $cap==='' || user_can((int)$user_id,'manage_options') || user_can((int)$user_id,$cap);
    }

    /** The current person read the thing itself (an announcement): the bell stops counting its notifications. */
    private function notification_read_about($entity,$entity_id){
        $this->notification_inbox()->markReadAbout(get_current_user_id(),(string)$entity,(int)$entity_id,current_time('mysql'));
    }

    /** Everyone's notifications about one thing (an announcement). @return list<int> */
    private function notification_ids_about($entity,$entity_id){
        return $this->notification_inbox()->idsAbout((string)$entity,(int)$entity_id);
    }

    /** Takes back notifications that were not to be saved after all (a write that failed midway, 3.31.222). @param list<int> $ids */
    private function notification_forget(array $ids){ $this->notification_inbox()->deleteIds($ids); }

    /** Arriving from a notification on the phone (?ews_nid=): it is marked read. */
    public function notification_mark_landed(){
        $id=absint($_GET['ews_nid']??0); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- marks the reader's own notification read, nothing else
        if(!$id||!is_user_logged_in())return;
        $this->ensure_notifications_schema();
        $this->notification_inbox()->markRead($id,get_current_user_id(),current_time('mysql'),true);
    }

    /** End of the request: the queued pushes go to WP-Cron as one event, started right away. */
    public function push_flush(){
        $batch=self::$ews_push_queue;
        self::$ews_push_queue=[];
        if(!$batch)return;
        // Already in a WP-Cron job (break reminders): nobody is waiting, so send now.
        if(wp_doing_cron()){$this->push_deliver($batch);return;}
        // The key keeps two identical batches from being merged into one event by WordPress.
        wp_schedule_single_event(time(),'ews_push_deliver',[$batch,wp_generate_uuid4()]);
        if(!(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) && function_exists('spawn_cron'))spawn_cron();
    }

    /** WP-Cron: sends a batch of queued pushes and records the outcome (ews_push_last_delivery). */
    public function push_deliver($batch,$key=''){
        // Every device of every person in the batch goes out together (push_send_many, 3.31.71).
        $jobs=[];
        $here=$this->still_here(array_map(function($p){return is_array($p)?(int)($p['user_id']??0):0;},is_array($batch)?$batch:[]));   // archived since it was queued (3.31.230)
        // Everyone's devices in one query (3.31.126: it was one query per person).
        $devices=$this->push_devices_by_user($here);
        foreach(is_array($batch)?$batch:[] as $i=>$p){
            if(!is_array($p)||empty($p['user_id'])||!in_array((int)$p['user_id'],$here,true))continue;
            foreach($this->push_jobs_for_user((int)$p['user_id'],(string)($p['title']??''),(string)($p['message']??''),(string)($p['category']??''),(int)($p['entity_id']??0),(string)($p['url']??''),$devices) as $device_id=>$job)$jobs[$i.':'.$device_id]=$job;
        }
        $results=[];
        foreach($this->push_send_many($jobs) as $k=>$r)$results[(int)substr((string)$k,strpos((string)$k,':')+1)][]=$r;
        $sent=0;$failed=0;$errors=[];
        foreach($results as $device_id=>$list)foreach($list as $r){
            $t=$this->push_tally([$device_id=>$r]);$sent+=$t['sent'];$failed+=$t['failed'];foreach($t['errors'] as $e)$errors[]=$e;
        }
        $last=['at'=>current_time('mysql'),'sent'=>$sent,'failed'=>$failed,'errors'=>array_slice(array_values(array_unique($errors)),0,5)];
        update_option('ews_push_last_delivery',$last,false);
        if($failed)$this->push_debug('Push delivery failures',$last);
        return $last;
    }

    /**
     * Sends one push to every device of a user, now (the policy for $type permitting).
     * notify() queues pushes; this is for the cron jobs and the admin tests that send directly.
     */
    public function push_custom_notification($user_id,$title,$message,$type='info',$entity_id=0,$url='',$devices=null){
            return $this->push_to_user($user_id,$title,$message,$type,$entity_id,$url,$devices)['sent'];
        }

    /** @param array<int,object[]>|null $devices the users' devices already read (push_devices_by_user()), else read here @return array{sent:int,failed:int,errors:array<int,string>} */
    private function push_to_user($user_id,$title,$message,$type='info',$entity_id=0,$url='',$devices=null){
            $none=['sent'=>0,'failed'=>0,'errors'=>[]];
            if(!function_exists('curl_init')){
                global $wpdb;$this->ensure_push_schema();
                $n=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id=%d",$this->push_table(),$user_id));
                return $n&&$this->notification_push_allowed(sanitize_key($type))?['sent'=>0,'failed'=>$n,'errors'=>['PHP cURL extension is not available.']]:$none;
            }
            $jobs=$this->push_jobs_for_user($user_id,$title,$message,$type,$entity_id,$url,$devices);
            return $jobs?$this->push_tally($this->push_send_many($jobs)):$none;
        }

    /** Many users' devices in one query, newest first for each user, as push_jobs_for_user() reads them. @param int[] $user_ids @return array<int,object[]> by user id */
    private function push_devices_by_user(array $user_ids){
            $ids=array_values(array_unique(array_filter(array_map('intval',$user_ids))));
            $out=array_fill_keys($ids,[]);
            if(!$ids)return $out;
            $this->ensure_push_schema();
            global $wpdb;
            foreach(array_chunk($ids,500) as $chunk){
                $ph=implode(',',array_fill(0,count($chunk),'%d'));
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names are the plugin's own, built from $wpdb->prefix; one placeholder per IN value; the values go to prepare()
                foreach((array)$wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->push_table()} WHERE user_id IN ($ph) ORDER BY user_id ASC,updated_at DESC",$chunk)) as $r)$out[(int)$r->user_id][]=$r;
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            }
            return $out;
        }

    /**
     * One push per device of a user (the policy for $type permitting).
     * @param array<int,object[]>|null $devices the users' devices already read (push_devices_by_user()), else read here
     * @return array<int,array{0:object,1:array<string,mixed>}> by device id
     */
    private function push_jobs_for_user($user_id,$title,$message,$type='info',$entity_id=0,$url='',$devices=null){
            $none=[];
            $category=sanitize_key($type);
            if(!$this->notification_push_allowed($category))return $none;
            $this->ensure_push_schema();
            global $wpdb;
            $rows=is_array($devices)&&isset($devices[(int)$user_id])?$devices[(int)$user_id]:$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE user_id=%d ORDER BY updated_at DESC",$this->push_table(),$user_id));
            if(!$rows)return $none;
            $resolved_url=$url;
            if(!$resolved_url){
                $resolved_url=$this->notification_default_link($category);
            }
            $payload=['title'=>$title,'body'=>wp_strip_all_tags($message),'url'=>$resolved_url,'notification_id'=>0,'type'=>sanitize_key($type),'entity_id'=>absint($entity_id)];
            $jobs=[];foreach($rows as $row)$jobs[(int)$row->id]=[$row,$payload];
            return $jobs;
        }

    /** Counts results and removes expired devices. @param array<int,array<string,mixed>> $results by device id @return array{sent:int,failed:int,errors:array<int,string>} */
    private function push_tally(array $results){
            global $wpdb;$out=['sent'=>0,'failed'=>0,'errors'=>[]];
            foreach($results as $device_id=>$result){
                if(!empty($result['ok'])){$out['sent']++;continue;}
                if(!empty($result['expired'])){$wpdb->delete($this->push_table(),['id'=>(int)$device_id],['%d']);continue;}
                $out['failed']++;$out['errors'][]=(string)($result['error']??'unknown');
            }
            return $out;
        }

    private function notification_unread_count($user_id=null){
        $user_id=$user_id===null?get_current_user_id():absint($user_id);
        if(!$user_id)return 0;
        $this->ensure_notifications_schema();
        return $this->notification_inbox()->unreadCount($user_id);
    }

    /**
     * Where a notification in the list takes its reader: its saved link (3.31.94), else, for one saved
     * before, the app page of its kind. A link this person may no longer open shows the notification.
     */
    private function notification_url($notification){
        $link=(string)($notification->link??'');
        if($link==='')$link=$this->notification_default_link((string)($notification->type??''),(string)($notification->entity??''),(int)($notification->entity_id??0));
        return $this->notification_user_may_open((int)$notification->user_id,$link)?$link:$this->notification_focus_link((int)$notification->id);
    }

    private function notification_rows($user_id=null,$limit=30,$filter='all'){
        $user_id=$user_id===null?get_current_user_id():absint($user_id);
        if(!$user_id)return [];
        $this->ensure_notifications_schema();
        return $this->notification_inbox()->rows($user_id,absint($limit),$filter==='unread');
    }

    public function notification_read(){
        if(!is_user_logged_in())wp_die('You must be logged in.');
        $id=absint($_POST['notification_id']??0);
        check_admin_referer('ews_notification_read_'.$id);
        $this->ensure_notifications_schema();
        $this->notification_inbox()->markRead($id,get_current_user_id(),current_time('mysql'));
        $redirect=wp_get_referer()?:remove_query_arg('action');
        wp_safe_redirect($redirect);exit;
    }

    public function notification_open(){
        if(!is_user_logged_in())wp_die('You must be logged in.');
        $list=add_query_arg('ews_view','notifications',$this->app_home_url());
        $id=absint($_GET['notification_id']??0);
        // Built from the app's page, never from this admin-post request (it would come back here).
        if(!$id){wp_safe_redirect($list);exit;}
        check_admin_referer('ews_notification_open_'.$id);
        $this->ensure_notifications_schema();
        $note=$this->notification_inbox()->findForUser($id,get_current_user_id());
        if(!$note){wp_safe_redirect($list);exit;}
        if(!(int)$note->is_read){
            $this->notification_inbox()->markRead($id,get_current_user_id(),current_time('mysql'),true);
            $this->invalidate_notification_unread_cache(get_current_user_id());
        }
        wp_safe_redirect($this->notification_url($note));exit;
    }

    public function notification_read_all(){
        if(!is_user_logged_in())wp_die('You must be logged in.');
        check_admin_referer('ews_notification_read_all');
        $this->ensure_notifications_schema();
        $this->notification_inbox()->markAllRead(get_current_user_id(),current_time('mysql'));
        $redirect=wp_get_referer()?:$this->app_home_url();
        wp_safe_redirect($redirect);exit;
    }

    /** Icon and colour of a notification, from what it is about (its entity) and else its type. @return array{0:string,1:string} [icon, tone] */
    private function notification_look($n){
        $by_entity=['leave'=>['leave','leave'],'vacation'=>['leave','leave'],'early_leave'=>['leave','leave'],'overtime'=>['overtime','away'],
            'swap'=>['swap','away'],'schedule'=>['calendar','wfh'],'break'=>['clock','teal'],'presence'=>['attendance','teal'],'attendance'=>['attendance','teal'],
            'poll'=>['polls','pri'],'announcement'=>['megaphone','pri'],'journey'=>['people','pri'],'kudos'=>['trophy','gold'],'recognition'=>['trophy','gold'],'achievement'=>['trophy','gold'],'task'=>['tasks','wfh'],'payroll'=>['pay','office'],'signout_reminder'=>['clock','away']];
        $e=sanitize_key((string)($n->entity??''));
        if(isset($by_entity[$e]))return $by_entity[$e];
        $by_type=['success'=>['check','office'],'warning'=>['alert','away'],'error'=>['alert','absent']];
        return $by_type[sanitize_key((string)$n->type)]??['bell','off'];
    }

    public function notifications_content(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show (filters, paging, notices); nothing is saved
        if(!is_user_logged_in())return $this->login_page();
        $filter=sanitize_key($_GET['notification_tab']??'all');
        if(!in_array($filter,['all','unread'],true))$filter='all';
        $rows=$this->notification_rows(null,50,$filter);
        // Newest first, grouped by day (the query puts unread first for the bell).
        usort($rows,function($a,$b){return strcmp((string)$b->created_at,(string)$a->created_at)?:((int)$b->id<=>(int)$a->id);});
        $today=current_time('Y-m-d');
        $yesterday=gmdate('Y-m-d',strtotime($today.' -1 day'));
        $now=current_time('timestamp');
        $groups=[];
        foreach($rows as $n){
            $ts=strtotime((string)$n->created_at);
            $day=gmdate('Y-m-d',$ts);
            $key=$day===$today?'today':($day===$yesterday?'yesterday':'earlier');
            if($key==='today')$when=$now-$ts<60?__('Just now','workforce-one'):sprintf(/* translators: %s: time span like "5 mins" */__('%s ago','workforce-one'),human_time_diff($ts,$now));
            elseif($key==='yesterday')$when=sprintf(/* translators: %s: time */__('Yesterday · %s','workforce-one'),date_i18n(get_option('time_format')?:'H:i',$ts));
            else $when=date_i18n('D j M · '.(get_option('time_format')?:'H:i'),$ts);
            [$icon,$tone]=$this->notification_look($n);
            $groups[$key][]=['id'=>(int)$n->id,'title'=>(string)$n->title,'message'=>(string)$n->message,'unread'=>!(int)$n->is_read,'when'=>$when,'icon'=>$icon,'tone'=>$tone,
                'open_url'=>wp_nonce_url(add_query_arg(['action'=>'ews_notification_open','notification_id'=>(int)$n->id],admin_url('admin-post.php')),'ews_notification_open_'.(int)$n->id)];
        }
        $all_url=remove_query_arg('notification_tab',$this->app_view_url('notifications'));   // app_view_url keeps the view's own tab: "All" from Unread stayed on Unread
        wp_enqueue_style('workforce-one-notifications-page');
        wp_enqueue_script('workforce-one-notifications');
        return $this->render_template('app/notifications',[
            // A notification to show: opened from a link this person may not open (3.31.94).
            'focus'=>absint($_GET['nid']??0), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which notification to show
            'filter'=>$filter,'groups'=>$groups,'unread'=>$this->notification_unread_count(),
            'all_url'=>$all_url,'unread_url'=>add_query_arg('notification_tab','unread',$all_url),
            'post_url'=>admin_url('admin-post.php'),'push_key'=>(string)$this->get_vapid_public_key(),'push_nonce'=>wp_create_nonce('ews_push_subscription'),
        ]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    public function cleanup_notifications(){
        if(method_exists($this,'attendance_idempotency_cleanup'))$this->attendance_idempotency_cleanup();
        if(method_exists($this,'api_auth_cleanup'))$this->api_auth_cleanup();
        $this->ensure_notifications_schema();
        $days=(int)$this->option('ews_notification_retention_days');
        if($days<=0)return;
        $cutoff=gmdate('Y-m-d H:i:s',time()-($days*DAY_IN_SECONDS));
        $this->notification_inbox()->deleteBefore($cutoff);
    }


    private function push_table(){
        global $wpdb;
        return $wpdb->prefix.'ews_push_subscriptions';
    }

    private function ensure_push_schema(){
        if($this->ews_schema_is_current())return;
        global $wpdb;
        $table=$this->push_table();
        $exists=$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$table));
        if(!$exists){
            require_once ABSPATH.'wp-admin/includes/upgrade.php';
            $charset=$wpdb->get_charset_collate();
            dbDelta("CREATE TABLE {$table} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id BIGINT UNSIGNED NOT NULL,
                endpoint TEXT NOT NULL,
                endpoint_hash CHAR(64) NOT NULL,
                p256dh TEXT NOT NULL,
                auth TEXT NOT NULL,
                content_encoding VARCHAR(30) NULL,
                user_agent TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY(id),
                UNIQUE KEY endpoint_hash(endpoint_hash),
                KEY user_id(user_id)
            ) {$charset};");
        }
    }

    private function base64url_decode($data){
        return base64_decode(strtr($data,'-_','+/').str_repeat('=',(4-strlen($data)%4)%4));
    }

    private function get_vapid_public_key(){
        if(self::$ews_vapid_public_key_cache!==null)return self::$ews_vapid_public_key_cache;
        $this->ensure_vapid_keys();
        self::$ews_vapid_public_key_cache=(string)$this->option('ews_vapid_public_key');
        return self::$ews_vapid_public_key_cache;
    }

    private function ensure_vapid_keys(){
        if($this->option('ews_vapid_public_key') && $this->option('ews_vapid_private_key')) return true;
        if(!function_exists('openssl_pkey_new')) return false;
        $key=openssl_pkey_new([
            'private_key_type'=>OPENSSL_KEYTYPE_EC,
            'curve_name'=>'prime256v1'
        ]);
        if(!$key)return false;
        if(!openssl_pkey_export($key,$private_pem))return false;
        $details=openssl_pkey_get_details($key);
        if(empty($details['ec']['x'])||empty($details['ec']['y']))return false;
        $public="\x04".$details['ec']['x'].$details['ec']['y'];
        $b64=function($v){return rtrim(strtr(base64_encode($v),'+/','-_'),'=');};
        update_option('ews_vapid_public_key',$b64($public),false);
        update_option('ews_vapid_private_key',$private_pem,false);
        return true;
    }

    /**
     * A browser's subscription (PushSubscription.toJSON()) as a row, or the reason it is refused.
     * Only public HTTPS push services (src/Notifications/PushEndpoint.php). A host name that does not
     * resolve now is accepted; delivery checks again and connects only to public addresses.
     * @return array{0:array<string,string>|null,1:string}
     */
    private function push_parse_subscription($raw){
        $data=json_decode((string)$raw,true);
        if(!is_array($data)||empty($data['endpoint'])||empty($data['keys']['p256dh'])||empty($data['keys']['auth']))return [null,'Invalid push subscription.'];
        $endpoint=esc_url_raw($data['endpoint']);
        if(!$endpoint)return [null,'Invalid push endpoint.'];
        [$bad,$host]=PushEndpoint::check($endpoint);
        if(!$bad){$ips=$this->push_endpoint_ips($host);if($ips)$bad=PushEndpoint::checkResolved($ips);}
        if($bad){$this->push_debug('Subscription refused',['reason'=>$bad,'user_id'=>get_current_user_id()]);return [null,PushEndpoint::message($bad)];}
        return [[
            'endpoint'=>$endpoint,
            'endpoint_hash'=>hash('sha256',$endpoint),
            'p256dh'=>sanitize_text_field($data['keys']['p256dh']),
            'auth'=>sanitize_text_field($data['keys']['auth']),
            'content_encoding'=>sanitize_text_field($data['contentEncoding']??'aesgcm'),
            'user_agent'=>sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']??'')),
            'updated_at'=>current_time('mysql'),
        ],''];
    }

    /**
     * Saves this browser's subscription for the signed-in user. Called when push is turned on, and
     * again by the app itself (3.31.87, footer): at most once a day, or at once when the server has no
     * device for the user (an expired one was removed), so a subscription the browser renewed is never
     * left unknown to the server.
     */
    public function push_subscribe(){
        if(!is_user_logged_in())wp_die('You must be logged in.');
        check_admin_referer('ews_push_subscription');
        [$row,$err]=$this->push_parse_subscription(wp_unslash($_POST['subscription']??'')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, push_parse_subscription() validates each field
        if(!$row)wp_die(esc_html($err),'',['response'=>400]);
        $this->ensure_push_schema();
        global $wpdb;$table=$this->push_table();
        $id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE endpoint_hash=%s",$table,$row['endpoint_hash']));
        $row['user_id']=get_current_user_id();
        if($id)$wpdb->update($table,$row,['id'=>$id]);
        else{$row['created_at']=current_time('mysql');$wpdb->insert($table,$row);}
        wp_send_json_success(['subscribed'=>true]);
    }

    /**
     * The service worker's pushsubscriptionchange (3.31.87): the push service replaced a subscription
     * while the app was closed. There is no WordPress nonce in a service worker, so the old endpoint is
     * the proof (a secret URL only that browser and this server know): the device keeps its user, with
     * the new endpoint and keys. An unknown old endpoint changes nothing; the app re-saves its
     * subscription the next time it is opened.
     */
    public function push_resubscribe(){
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- sent by the service worker on pushsubscriptionchange, which has no page nonce; the old endpoint, known only to the device, identifies the row
        $old=esc_url_raw(wp_unslash((string)($_POST['old_endpoint']??'')));
        if(!$old)wp_send_json_error(['reason'=>'old_endpoint'],400);
        [$row,$err]=$this->push_parse_subscription(wp_unslash($_POST['subscription']??'')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, push_parse_subscription() validates each field
        if(!$row)wp_send_json_error(['reason'=>$err],400);
        $this->ensure_push_schema();
        global $wpdb;$table=$this->push_table();
        $dev=$wpdb->get_row($wpdb->prepare("SELECT id,user_id FROM %i WHERE endpoint_hash=%s",$table,hash('sha256',$old)));
        if(!$dev)wp_send_json_error(['reason'=>'unknown'],404);
        // The new endpoint may already be saved (the app re-saved it first): keep one row.
        $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE endpoint_hash=%s AND id<>%d",$table,$row['endpoint_hash'],(int)$dev->id));
        $wpdb->update($table,$row,['id'=>(int)$dev->id]);
        wp_send_json_success(['subscribed'=>true]);
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /** How many devices the signed-in user has for push (the app re-saves its subscription when 0). */
    private function push_device_count($user_id){
        if(!$user_id)return 0;
        $this->ensure_push_schema();
        global $wpdb;
        return (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id=%d",$this->push_table(),(int)$user_id));
    }

    public function push_unsubscribe(){
        if(!is_user_logged_in())wp_die('You must be logged in.');
        check_admin_referer('ews_push_subscription');
        $endpoint=esc_url_raw(wp_unslash($_POST['endpoint']??''));
        $this->ensure_push_schema();
        if($endpoint){
            global $wpdb;$wpdb->delete($this->push_table(),['endpoint_hash'=>hash('sha256',$endpoint),'user_id'=>get_current_user_id()],['%s','%d']);
        }
        wp_send_json_success(['subscribed'=>false]);
    }

    private function b64url_encode($value){
        return rtrim(strtr(base64_encode($value),'+/','-_'),'=');
    }

    private function vapid_jwt($audience){
        // One token per push service per request (valid 12 h): a batch to 1,000 devices signs a handful, not 1,000.
        static $made=[];
        if(isset($made[$audience]))return $made[$audience];
        $jwt=$this->vapid_jwt_make($audience);
        if($jwt!==false)$made[$audience]=$jwt;
        return $jwt;
    }

    private function vapid_jwt_make($audience){
        $private=$this->option('ews_vapid_private_key');
        $public=$this->option('ews_vapid_public_key');
        $subject=get_option('ews_vapid_subject','mailto:'.get_option('admin_email','admin@example.com'));
        if(!$private||!$public)return false;
        $now=time();
        $header=$this->b64url_encode(wp_json_encode(['typ'=>'JWT','alg'=>'ES256']));
        $payload=$this->b64url_encode(wp_json_encode(['aud'=>$audience,'exp'=>$now+43200,'sub'=>$subject]));
        $signing=$header.'.'.$payload;
        if(!openssl_sign($signing,$signature,$private,OPENSSL_ALGO_SHA256))return false;
        $raw=$this->ecdsa_der_to_raw($signature,32);
        return $raw===false?false:$signing.'.'.$this->b64url_encode($raw);
    }

    private function ecdsa_der_to_raw($der,$size){
        $pos=0;$len=strlen($der);
        if($len<8||ord($der[$pos++])!==0x30)return false;
        $seqLen=ord($der[$pos++]);
        if($seqLen&0x80){$n=$seqLen&0x7f;$seqLen=0;for($i=0;$i<$n;$i++)$seqLen=($seqLen<<8)|ord($der[$pos++]);}
        if(ord($der[$pos++])!==0x02)return false;
        $rLen=ord($der[$pos++]);$r=substr($der,$pos,$rLen);$pos+=$rLen;
        if(ord($der[$pos++])!==0x02)return false;
        $sLen=ord($der[$pos++]);$s=substr($der,$pos,$sLen);
        $r=ltrim($r,"\x00");$s=ltrim($s,"\x00");
        if(strlen($r)>$size||strlen($s)>$size)return false;
        return str_repeat("\x00",$size-strlen($r)).$r.str_repeat("\x00",$size-strlen($s)).$s;
    }

    private function push_endpoint_audience($endpoint){
        $parts=wp_parse_url($endpoint);
        if(empty($parts['scheme'])||empty($parts['host']))return false;
        return $parts['scheme'].'://'.$parts['host'].(!empty($parts['port'])?':'.$parts['port']:'');
    }

    private function hkdf_extract($salt,$ikm){
        return hash_hmac('sha256',$ikm,$salt,true);
    }

    private function hkdf_expand($prk,$info,$length){
        $out='';$t='';$counter=1;
        while(strlen($out)<$length){
            $t=hash_hmac('sha256',$t.$info.chr($counter),$prk,true);
            $out.=$t;$counter++;
            if($counter>255)return false;
        }
        return substr($out,0,$length);
    }

    private function raw_p256_public_key($details){
        if(empty($details['ec']['x'])||empty($details['ec']['y']))return false;
        return "\x04".$details['ec']['x'].$details['ec']['y'];
    }

    private function p256_public_pem($raw){
        if(strlen($raw)!==65||$raw[0]!=="\x04")return false;
        // SubjectPublicKeyInfo for id-ecPublicKey / prime256v1.
        $der=hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$raw;
        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der),64,"\n")."-----END PUBLIC KEY-----\n";
    }

    private function encrypt_webpush_payload($row,$payload){
        if(!function_exists('openssl_pkey_new')||!function_exists('openssl_pkey_derive')||!function_exists('openssl_encrypt')){
            return ['ok'=>false,'error'=>'PHP OpenSSL EC/AES-GCM support is not available.'];
        }
        $ua_public=$this->base64url_decode($row->p256dh);
        $auth_secret=$this->base64url_decode($row->auth);
        if(strlen($ua_public)!==65||$ua_public[0]!=="\x04"||strlen($auth_secret)<16){
            return ['ok'=>false,'error'=>'Invalid device push keys.'];
        }
        $ua_pem=$this->p256_public_pem($ua_public);
        if(!$ua_pem)return ['ok'=>false,'error'=>'Unable to build device public key.'];
        $ua_key=openssl_pkey_get_public($ua_pem);
        if(!$ua_key)return ['ok'=>false,'error'=>'Unable to parse device public key.'];

        // Force the ephemeral key back through a PEM private-key export/import.
        // Some cPanel/OpenSSL combinations return an EC key object that
        // openssl_pkey_derive() treats as public-only unless re-imported.
        $server_key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);
        if(!$server_key)return ['ok'=>false,'error'=>'Unable to generate ephemeral EC key.'];
        $server_private_pem='';
        if(!@openssl_pkey_export($server_key,$server_private_pem))return ['ok'=>false,'error'=>'Unable to export ephemeral EC private key.'];
        $server_private=openssl_pkey_get_private($server_private_pem);
        if(!$server_private)return ['ok'=>false,'error'=>'Unable to re-import ephemeral EC private key.'];
        $server_details=openssl_pkey_get_details($server_private);
        $server_public=$this->raw_p256_public_key($server_details);
        if(!$server_public)return ['ok'=>false,'error'=>'Unable to read ephemeral EC public key.'];

        $ecdh=@openssl_pkey_derive($ua_key,$server_private);
        if($ecdh===false)return ['ok'=>false,'error'=>'ECDH key agreement failed.'];

        $prk_key=$this->hkdf_extract($auth_secret,$ecdh);
        $info="WebPush: info\x00".$ua_public.$server_public;
        $ikm=$this->hkdf_expand($prk_key,$info,32);
        if($ikm===false)return ['ok'=>false,'error'=>'HKDF key derivation failed.'];

        $salt=random_bytes(16);
        $prk=$this->hkdf_extract($salt,$ikm);
        $cek=$this->hkdf_expand($prk,"Content-Encoding: aes128gcm\x00",16);
        $nonce=$this->hkdf_expand($prk,"Content-Encoding: nonce\x00",12);
        if($cek===false||$nonce===false)return ['ok'=>false,'error'=>'Payload key derivation failed.'];

        $json=wp_json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        if($json===false)return ['ok'=>false,'error'=>'Unable to encode push payload.'];
        $plaintext=$json."\x02";
        $rs=4096;
        if(strlen($plaintext)+16>$rs)return ['ok'=>false,'error'=>'Push payload is too large.'];
        $tag='';
        $cipher=openssl_encrypt($plaintext,'aes-128-gcm',$cek,OPENSSL_RAW_DATA,$nonce,$tag,'',16);
        if($cipher===false)return ['ok'=>false,'error'=>'AES-GCM encryption failed.'];
        $body=$salt.pack('N',$rs).chr(strlen($server_public)).$server_public.$cipher.$tag;
        return ['ok'=>true,'body'=>$body];
    }

    /** The addresses a push endpoint host resolves to (IPv4 and IPv6); an IP address is itself. */
    private function push_endpoint_ips($host){
        if(filter_var($host,FILTER_VALIDATE_IP))return [$host];
        $ips=@gethostbynamel($host.'.');
        $ips=is_array($ips)?$ips:[];
        if(function_exists('dns_get_record')){
            $aaaa=@dns_get_record($host.'.',DNS_AAAA);
            foreach(is_array($aaaa)?$aaaa:[] as $r){ if(!empty($r['ipv6']))$ips[]=$r['ipv6']; }
        }
        return array_values(array_unique($ips));
    }

    /**
     * Checks a stored endpoint just before delivery and picks the address to connect to.
     * @return array{ok:bool,error?:string,permanent?:bool,host?:string,resolve?:string}
     */
    private function push_delivery_target($endpoint){
        [$bad,$host]=PushEndpoint::check((string)$endpoint);
        if($bad)return ['ok'=>false,'error'=>$bad,'permanent'=>true];
        $ips=$this->push_endpoint_ips($host);
        $bad=PushEndpoint::checkResolved($ips);
        if($bad)return ['ok'=>false,'error'=>$bad,'permanent'=>false];
        // Connect to an address that was just checked, so DNS cannot answer differently for the request.
        $v4=array_values(array_filter($ips,function($ip){return filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4);}));
        $ip=$v4?$v4[0]:'['.$ips[0].']';
        return ['ok'=>true,'host'=>$host,'resolve'=>$host.':443:'.$ip];
    }

    private function push_debug($message,$context=[]){
        if(defined('WP_DEBUG') && WP_DEBUG){
            error_log('[Workforce One Push] '.$message.' '.wp_json_encode($context));
        }
    }

    private function send_push_payload($row,$payload){
        $job=$this->push_prepare($row,$payload);
        if(isset($job['result']))return $job['result'];
        $t0=microtime(true);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_exec -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
        curl_exec($job['handle']);
        $this->health_external(microtime(true)-$t0,1);   // System health (3.31.150)
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_errno -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
        $out=$this->push_finish($job['handle'],curl_errno($job['handle']));
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_close -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
        curl_close($job['handle']);
        return $out;
    }

    /**
     * Sends many pushes at once, 20 at a time (curl_multi, 3.31.71): a poll to 1,000 devices
     * took over a minute one by one. @param array<int|string,array{0:object,1:array<string,mixed>}> $jobs
     * device row and payload, by key. @return array<int|string,array<string,mixed>> results by the same key
     */
    private function push_send_many(array $jobs){
        $out=[];$queue=[];
        foreach($jobs as $k=>[$row,$payload]){
            $job=$this->push_prepare($row,$payload);
            if(isset($job['result']))$out[$k]=$job['result'];else $queue[$k]=$job['handle'];
        }
        if(!$queue)return $out;
        $t0=microtime(true);   // System health (3.31.150): the time spent waiting for the push services
        if(count($queue)===1||!function_exists('curl_multi_init')){
            // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_exec,WordPress.WP.AlternativeFunctions.curl_curl_errno,WordPress.WP.AlternativeFunctions.curl_curl_close -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
            foreach($queue as $k=>$ch){curl_exec($ch);$out[$k]=$this->push_finish($ch,curl_errno($ch));curl_close($ch);}
            $this->health_external(microtime(true)-$t0,count($queue));
            return $out;
        }
        foreach(array_chunk($queue,20,true) as $chunk){
            // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_multi_init -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
            $mh=curl_multi_init();
            // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_multi_add_handle -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
            foreach($chunk as $ch)curl_multi_add_handle($mh,$ch);
            $errno=[];
            do{
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_multi_exec -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
                $status=curl_multi_exec($mh,$running);
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_multi_info_read -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
                while($info=curl_multi_info_read($mh))foreach($chunk as $k=>$ch)if($ch===$info['handle'])$errno[$k]=(int)$info['result'];
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_multi_select -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
                if($running&&curl_multi_select($mh,1.0)===-1)usleep(10000);
            }while($running&&$status===CURLM_OK);
            // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_errno,WordPress.WP.AlternativeFunctions.curl_curl_multi_remove_handle,WordPress.WP.AlternativeFunctions.curl_curl_close -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
            foreach($chunk as $k=>$ch){$out[$k]=$this->push_finish($ch,$errno[$k]??curl_errno($ch));curl_multi_remove_handle($mh,$ch);curl_close($ch);}
            // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_multi_close -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
            curl_multi_close($mh);
        }
        $this->health_external(microtime(true)-$t0,count($queue));
        return $out;
    }

    /** Checks, signs and encrypts one push. @return array{handle?:mixed,result?:array<string,mixed>} a ready cURL handle, or the result when it cannot be sent */
    private function push_prepare($row,$payload){
        if(!function_exists('curl_init'))return ['result'=>['ok'=>false,'error'=>'PHP cURL extension is not available.']];
        $target=$this->push_delivery_target($row->endpoint);
        if(!$target['ok']){
            // A stored endpoint that can never be valid (saved before 3.31.45) is removed; one whose host
            // now resolves to a private address is skipped this time.
            if(!empty($target['permanent'])){
                global $wpdb; $wpdb->delete($this->push_table(),['id'=>(int)$row->id],['%d']);
                $this->audit('push_endpoint_removed','push_subscription',(int)$row->id,'user_id='.(int)$row->user_id.'; '.$target['error']);
            }
            $this->push_debug('Endpoint refused',['device_id'=>(int)$row->id,'reason'=>$target['error']]);
            return ['result'=>['ok'=>false,'blocked'=>true,'error'=>PushEndpoint::message($target['error'])]];
        }
        $aud=$this->push_endpoint_audience($row->endpoint);
        $jwt=$aud?$this->vapid_jwt($aud):false;
        if(!$jwt)return ['result'=>['ok'=>false,'error'=>'Unable to create VAPID token. Check OpenSSL and VAPID settings.']];
        $enc=$this->encrypt_webpush_payload($row,$payload);
        if(!$enc['ok']){ $this->push_debug('Encryption failed',['error'=>$enc['error']??'unknown']); return ['result'=>$enc]; }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_init -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
        $ch=curl_init($row->endpoint);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt_array -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
        curl_setopt_array($ch,[
            CURLOPT_POST=>true,
            CURLOPT_POSTFIELDS=>$enc['body'],
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_HEADER=>false,
            // HTTPS only, no redirects, to the address checked above; a dead push service costs at most 5 seconds.
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_MAXREDIRS=>0,
            CURLOPT_RESOLVE=>[$target['resolve']],
            CURLOPT_CONNECTTIMEOUT=>3,
            CURLOPT_TIMEOUT=>5,
            CURLOPT_HTTPHEADER=>[
                // Kept by the push service for a day: a phone that is asleep, in battery saving or offline
                // still gets it when it wakes (with 300 s most never arrived). High: shown when it arrives.
                'TTL: 86400',
                'Urgency: high',
                'Content-Type: application/octet-stream',
                'Content-Encoding: aes128gcm',
                'Authorization: vapid t='.$jwt.', k='.$this->option('ews_vapid_public_key'),
                'Content-Length: '.strlen($enc['body'])
            ]
        ]);
        return ['handle'=>$ch];
    }

    /** The outcome of a finished push request. @return array<string,mixed> */
    private function push_finish($ch,$errno){
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_error,WordPress.WP.AlternativeFunctions.curl_curl_strerror,WordPress.WP.AlternativeFunctions.curl_curl_getinfo -- Web Push: the connection is pinned to the address checked above (CURLOPT_RESOLVE, HTTPS only, no redirects) and up to 20 pushes go at once with curl_multi; the WordPress HTTP API offers neither
        $error=$errno?(curl_error($ch)?:curl_strerror($errno)):'';$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
        if($errno){ $this->push_debug('cURL failed',['error'=>$error]); return ['ok'=>false,'error'=>'cURL error: '.$error]; }
        if($code>=200&&$code<300){ $this->push_debug('Push accepted',['code'=>$code]); return ['ok'=>true,'code'=>$code]; }
        if($code===404||$code===410)return ['ok'=>false,'expired'=>true,'code'=>$code,'error'=>'Push subscription is expired or no longer valid.'];
        $this->push_debug('Push rejected',['code'=>$code]); return ['ok'=>false,'code'=>$code,'error'=>'Push service returned HTTP '.$code.'.'];
    }

    private function send_empty_push($row){
        return $this->send_push_payload($row,[
            'title'=>'Workforce One',
            'body'=>'You have a new notification.',
            'url'=>$this->app_home_url()
        ]);
    }

    public function push_test(){
        if(!$this->can('ews_manage_settings'))wp_die('Access denied');
        check_admin_referer('ews_push_test');
        $this->ensure_push_schema();
        global $wpdb;
        $count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i",$this->push_table()));
        $this->redirect(['page'=>'ews31-notifications','push_devices'=>$count]);
    }

    public function push_send_test(){
        if(!$this->can('ews_manage_settings'))wp_die('Access denied');
        check_admin_referer('ews_push_send_test');
        $this->notifications_save_vapid_subject();
        $this->ensure_push_schema();
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i ORDER BY updated_at DESC",$this->push_table()));
        $sent=0;$expired=0;$errors=[];
        foreach($rows as $row){
            $result=$this->send_push_payload($row,['title'=>'Workforce One','body'=>'This is a test notification.','url'=>add_query_arg('ews_view','notifications',$this->app_home_url())]);
            if($result['ok']){$sent++;continue;}
            if(!empty($result['expired'])){$expired++;$wpdb->delete($this->push_table(),['id'=>(int)$row->id],['%d']);continue;}
            $errors[]=$result['error'];
        }
        $this->redirect(['page'=>'ews31-notifications','push_sent'=>$sent,'push_expired'=>$expired,'push_error'=>count($errors)]);
    }

    private function notification_bell(){
        if(!is_user_logged_in())return '';
        $count=$this->notification_unread_count();
        $all_url=remove_query_arg('notification_tab',$this->app_view_url('notifications'));   // app_view_url keeps the view's own tab: "All" from Unread stayed on Unread
        $rows=$this->notification_rows(null,5,'all');
        $items='';
        if($rows){
            foreach($rows as $note){
                $id=absint($note->id);
                $open_url=wp_nonce_url(add_query_arg(['action'=>'ews_notification_open','notification_id'=>$id],admin_url('admin-post.php')),'ews_notification_open_'.$id);
                $title=wp_trim_words(wp_strip_all_tags((string)$note->title),9,'…');
                $message=wp_trim_words(wp_strip_all_tags((string)$note->message),13,'…');
                $time=sprintf(/* translators: %s: human-readable time difference */__('%s ago','workforce-one'),human_time_diff(strtotime($note->created_at),current_time('timestamp')));
                $items.='<a class="ews-bell-item'.(!(int)$note->is_read?' unread':''). '" href="'.esc_url($open_url).'">'
                    .'<span class="ews-bell-item-icon" aria-hidden="true">'.\WorkforceOne\Ui\Icons::svg('bell',18).'</span>'
                    .'<span class="ews-bell-item-body"><strong>'.esc_html($title).'</strong><span>'.esc_html($message).'</span><small>'.esc_html($time).'</small></span>'
                    .(!(int)$note->is_read?'<i class="ews-bell-item-dot" aria-hidden="true"></i>':'')
                    .'</a>';
            }
        }else{
            $items='<div class="ews-bell-empty"><strong>'.esc_html__('You’re all caught up','workforce-one').'</strong><span>'.esc_html__('No new notifications.','workforce-one').'</span></div>';
        }
        return '<div class="ews-notification-bell-wrap">'
            .'<button type="button" class="ews-notification-bell" aria-label="'.esc_attr__('Notifications','workforce-one').'" title="'.esc_attr__('Notifications','workforce-one').'" aria-expanded="false" aria-controls="ews-notification-dropdown">'
            .'<span class="ews-bell-icon" aria-hidden="true">'.\WorkforceOne\Ui\Icons::svg('bell',20).'</span>'.($count?'<span class="ews-bell-count">'.$count.'</span>':'').'</button>'
            .'<div id="ews-notification-dropdown" class="ews-notification-dropdown" hidden>'
            .'<div class="ews-bell-head"><strong>'.esc_html__('Notifications','workforce-one').'</strong>'.($count?'<span>'.esc_html(sprintf(/* translators: %d: unread count */_n('%d unread','%d unread',$count,'workforce-one'),$count)).'</span>':'<span>'.esc_html__('All caught up','workforce-one').'</span>').'</div>'
            .'<div class="ews-bell-list">'.$items.'</div>'
            .'<a class="ews-bell-footer" href="'.esc_url($all_url).'">'.esc_html__('View all notifications →','workforce-one').'</a>'
            .'</div></div>';
    }
}
