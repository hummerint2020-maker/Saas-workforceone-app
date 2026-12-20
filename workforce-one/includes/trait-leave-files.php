<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Leave\LeaveFileRules;
use WorkforceOne\Settings\LeaveFileSettings;
use WorkforceOne\Support\Download;

/**
 * Leave attachments (3.31.174, docs/tasks/leave-attachments.md; mockups docs/mockups/leave-attachments/). A photo or PDF with a
 * leave request (a medical report for sick leave), seen by the approvers before they decide.
 *
 * Off by default (ews_feature_leave_files): with it off nothing reads the files table and every page is as before. On, each leave
 * type takes no files, optional or required ones (the Leaves page). Up to 3 files of 10 MB; the employee adds or removes them
 * while the request waits (after a level acted: add only); locked once it is decided. Who may open one: the employee, the people
 * on its approval path, administrators and "See leave attachments" (HR); a leave decided without approval levels: administrators
 * and HR only (owner, Q6). Deleted N months after the leave's last day by the daily privacy cleanup, also while switched off.
 * The files are private (trait-private-files.php): random names, served only through ews_leave_file after the check.
 * Behaviour: tests/e2e_leave_files.py; rules: tests/unit/LeaveFilesTest.php.
 */
trait EWS_Leave_Files_Trait {

    /** @var array<string,bool> files moved into the folder by this request and not yet saved with a committed request: key => committed */
    private $leave_files_staged = [];

    private function leave_files_folder(){ return 'workforce-one-leave-files'; }

    private function leave_files_store(){ return $this->services()->leaveFiles(); }

    /** On: the switch, and the table made when it was first turned on. Off: nothing else is read. */
    public function leave_files_on(){
        return (bool)$this->option('ews_feature_leave_files') && $this->leave_files_store()->exists();
    }

    /** @return array{types:array<int,string>,months:int} */
    private function leave_files_settings(){ return LeaveFileSettings::config(get_option('ews_leave_files',[])); }

    /** none | optional | required; always none while the feature is off. */
    public function leave_file_rule($type_id){
        return $this->leave_files_on()?LeaveFileSettings::rule($this->leave_files_settings(),(int)$type_id):LeaveFileRules::NONE;
    }

    /** "See leave attachments" is shown on the Roles page only while the feature is on. @return list<string> */
    private function leave_files_hidden_caps(){
        return (bool)$this->option('ews_feature_leave_files')?[]:['ews_view_leave_files'];
    }

    /** The scripts and styles of the files field and tiles (only where they are shown, only while on). */
    public function leave_files_assets(){
        if(!$this->leave_files_on())return;
        $root=plugin_dir_url(dirname(__DIR__).'/employee-schedule-manager.php');
        $ver=defined('EWS_ASSET_VERSION')?EWS_ASSET_VERSION:'1';
        wp_enqueue_style('workforce-one-leave-files',$root.'assets/css/app-leave-files.css',['workforce-one'],$ver);
        wp_style_add_data('workforce-one-leave-files','rtl','replace');
        wp_enqueue_script('workforce-one-leave-files',$root.'assets/js/leave-files.js',[],$ver,true);
    }

    /* ------------------------------------------------------------------ uploads */

    /** The files posted under leave_files[] (any entry the person left empty is skipped). @return list<array<string,mixed>> */
    private function leave_files_posted(){
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification.Missing -- the handler checked its nonce; every file is checked in leave_files_stage()
        $f=$_FILES['leave_files']??null;
        if(!is_array($f) || !isset($f['name']))return [];
        $out=[];
        if(!is_array($f['name'])){$f=['name'=>[$f['name']],'tmp_name'=>[$f['tmp_name']??''],'error'=>[$f['error']??UPLOAD_ERR_NO_FILE],'size'=>[$f['size']??0]];}
        foreach(array_keys((array)$f['name']) as $i){
            $err=(int)($f['error'][$i]??UPLOAD_ERR_NO_FILE);
            if($err===UPLOAD_ERR_NO_FILE)continue;
            $out[]=['name'=>(string)$f['name'][$i],'tmp_name'=>(string)($f['tmp_name'][$i]??''),'error'=>$err,'size'=>(int)($f['size'][$i]??0)];
        }
        return $out;
    }

    /** A request bigger than post_max_size arrives with no fields at all: say so instead of "the link expired". */
    private function leave_files_too_big(){
        if(!$this->leave_files_on() || !empty($_POST))return false; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only whether anything arrived
        $len=intval(wp_unslash($_SERVER['CONTENT_LENGTH']??0));
        $max=wp_convert_hr_to_bytes((string)ini_get('post_max_size'));
        return $len>0 && $max>0 && $len>$max;
    }

    /** The most one file can be on this server: 10 MB, or less when the host allows less. */
    private function leave_files_max_bytes(){
        $m=LeaveFileRules::MAX_BYTES;
        foreach(['upload_max_filesize','post_max_size'] as $k){$v=wp_convert_hr_to_bytes((string)ini_get($k));if($v>0)$m=min($m,$v);}
        return $m;
    }

    /**
     * Checks each posted file and moves it to the private folder: the kind from its own bytes, the size, a photo's pixels; a photo
     * is turned upright, made at most 2400 px and saved again without its EXIF (the place it was taken); a HEIC is turned into a
     * JPEG when the server can. Any bad file refuses them all. Files not saved with a committed request are deleted when the
     * request ends (leave_files_cleanup()).
     * @param list<array<string,mixed>> $files
     * @return array{rows:list<array<string,mixed>>,error:string}
     */
    private function leave_files_stage(array $files){
        if(count($files)>LeaveFileRules::MAX_FILES)return ['rows'=>[],'error'=>'files_count'];
        $max=$this->leave_files_max_bytes();
        $checked=[];
        foreach($files as $f){
            if((int)$f['error']===UPLOAD_ERR_INI_SIZE || (int)$f['error']===UPLOAD_ERR_FORM_SIZE)return ['rows'=>[],'error'=>'files_size'];
            if((int)$f['error']!==UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name']))return ['rows'=>[],'error'=>'files_upload'];
            $size=(int)@filesize((string)$f['tmp_name']); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            if($size<=0)return ['rows'=>[],'error'=>'files_upload'];
            if($size>$max)return ['rows'=>[],'error'=>'files_size'];
            $head=(string)@file_get_contents((string)$f['tmp_name'],false,null,0,64); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            $kind=LeaveFileRules::sniff($head);
            if($kind===null)return ['rows'=>[],'error'=>'files_kind'];
            if($kind==='jpeg'||$kind==='png'){
                $dim=@getimagesize((string)$f['tmp_name']); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
                if(!$dim || (int)$dim[0]<1 || (int)$dim[1]<1)return ['rows'=>[],'error'=>'files_kind'];
                if((int)$dim[0]*(int)$dim[1]>LeaveFileRules::MAX_PIXELS)return ['rows'=>[],'error'=>'files_pixels'];
            }elseif($kind==='heic' && class_exists('Imagick')){
                // Its size read without decoding it, before Imagick is asked to (review 3.31.174, 6).
                try{$im=new \Imagick();$im->pingImage((string)$f['tmp_name']);$px=(int)$im->getImageWidth()*(int)$im->getImageHeight();$im->clear();}catch(\Throwable $e){$px=0;}
                if($px>LeaveFileRules::MAX_PIXELS)return ['rows'=>[],'error'=>'files_pixels'];
            }
            $checked[]=['f'=>$f,'kind'=>$kind];
        }
        $dir=$this->private_files_dir($this->leave_files_folder());
        if(!$this->leave_files_staged)register_shutdown_function([$this,'leave_files_cleanup']);
        $rows=[];
        foreach($checked as $c){
            $kind=$c['kind'];
            $key=wp_generate_password(32,false).'.'.LeaveFileRules::extension($kind);
            if(!@move_uploaded_file((string)$c['f']['tmp_name'],$dir.'/'.$key))return ['rows'=>[],'error'=>'files_upload']; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Generic.PHP.ForbiddenFunctions.Found
            $this->leave_files_staged[$key]=false;
            [$key,$kind]=$this->leave_files_harden($dir,$key,$kind);
            $size=(int)@filesize($dir.'/'.$key); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            if($size<=0)return ['rows'=>[],'error'=>'files_upload'];
            $rows[]=['file_key'=>$key,'kind'=>$kind,'orig_name'=>LeaveFileRules::cleanName((string)$c['f']['name']),'size'=>$size];
        }
        return ['rows'=>$rows,'error'=>''];
    }

    /** A photo made safe to show (§7): upright, at most MAX_SIDE px, saved again, its EXIF / XMP / text left out. @return array{0:string,1:string} [key, kind] */
    private function leave_files_harden($dir,$key,$kind){
        if($kind==='pdf')return [$key,$kind];
        if(!function_exists('wp_get_image_editor'))require_once ABSPATH.'wp-admin/includes/image.php';
        wp_raise_memory_limit('image');
        $path=$dir.'/'.$key;
        if($kind==='heic'){
            // Kept as it is unless the server can read it (Imagick with HEIF); then it becomes a JPEG every browser shows.
            if(!wp_image_editor_supports(['mime_type'=>'image/heic']))return [$key,$kind];
            $ed=wp_get_image_editor($path);
            if(is_wp_error($ed))return [$key,$kind];
            $jpg=preg_replace('/\.heic$/','.jpg',$key);
            $this->leave_files_staged[$jpg]=false;
            if(method_exists($ed,'maybe_exif_rotate'))$ed->maybe_exif_rotate();
            $sz=$ed->get_size();
            if(max((int)$sz['width'],(int)$sz['height'])>LeaveFileRules::MAX_SIDE)$ed->resize(LeaveFileRules::MAX_SIDE,LeaveFileRules::MAX_SIDE,false);
            $ed->set_quality(85);
            $r=$ed->save($dir.'/'.$jpg,'image/jpeg');
            if(is_wp_error($r) || !is_file($dir.'/'.$jpg)){if(is_file($dir.'/'.$jpg))wp_delete_file($dir.'/'.$jpg);unset($this->leave_files_staged[$jpg]);return [$key,$kind];}
            if(!empty($r['path']) && $r['path']!==$dir.'/'.$jpg && is_file($r['path'])){@rename($r['path'],$dir.'/'.$jpg);} // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename
            wp_delete_file($path);
            unset($this->leave_files_staged[$key]);
            $key=$jpg;$kind='jpeg';$path=$dir.'/'.$key;
            $this->leave_files_strip($path,$kind);
            return [$key,$kind];
        }
        $ed=wp_get_image_editor($path);
        if(!is_wp_error($ed)){
            if(method_exists($ed,'maybe_exif_rotate'))$ed->maybe_exif_rotate();
            $sz=$ed->get_size();
            if(max((int)$sz['width'],(int)$sz['height'])>LeaveFileRules::MAX_SIDE)$ed->resize(LeaveFileRules::MAX_SIDE,LeaveFileRules::MAX_SIDE,false);
            $ed->set_quality(85);
            $r=$ed->save($path,LeaveFileRules::contentType($kind));
            if(!is_wp_error($r) && !empty($r['path']) && $r['path']!==$path && is_file($r['path'])){@rename($r['path'],$path);} // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename
        }
        // Whatever the library did (Imagick keeps EXIF when nothing was resized; no library at all), the metadata goes.
        $this->leave_files_strip($path,$kind);
        return [$key,$kind];
    }

    private function leave_files_strip($path,$kind){
        $b=(string)@file_get_contents($path); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if($b==='')return;
        $c=$kind==='jpeg'?LeaveFileRules::stripJpegMeta($b):($kind==='png'?LeaveFileRules::stripPngMeta($b):$b);
        if($c!==$b)@file_put_contents($path,$c); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
    }

    /** At the end of the request: files moved in but not saved with a committed request are deleted (a refused or failed save). */
    public function leave_files_cleanup(){
        foreach($this->leave_files_staged as $key=>$committed){
            if(!$committed && LeaveFileRules::validKey((string)$key))$this->private_files_delete($this->leave_files_folder(),(string)$key);
        }
        $this->leave_files_staged=[];
    }

    /** After the transaction committed: these files stay. @param list<array<string,mixed>> $rows */
    private function leave_files_keep(array $rows){
        foreach($rows as $r)$this->leave_files_staged[(string)$r['file_key']]=true;
    }

    /** Saves the staged files with their request (inside the caller's transaction). @param list<array<string,mixed>> $rows */
    private function leave_files_insert($leave_id,$employee_id,array $rows){
        $now=current_time('mysql');$uid=get_current_user_id();
        foreach($rows as $r){
            if(!$this->leave_files_store()->insert(['leave_request_id'=>(int)$leave_id,'employee_id'=>(int)$employee_id,'uploaded_by'=>$uid,'uploaded_at'=>$now]+$r))return false;
        }
        return true;
    }

    /* ------------------------------------------------------------------ the leave request form (called from leave_request_create) */

    /**
     * The files sent with a new leave request: checked against the type's rule and staged. Files sent with a type that takes none
     * are ignored (the field was hidden). @return array{rows:list<array<string,mixed>>,error:string}
     */
    private function leave_files_for_new($type_id){
        $rule=$this->leave_file_rule((int)$type_id);
        if($rule===LeaveFileRules::NONE)return ['rows'=>[],'error'=>''];
        $files=$this->leave_files_posted();
        $e=LeaveFileRules::checkCreate($rule,count($files));
        if($e!==null)return ['rows'=>[],'error'=>$e];
        return $files?$this->leave_files_stage($files):['rows'=>[],'error'=>''];
    }

    /* ------------------------------------------------------------------ who may open them */

    /** Whether a level of this leave's approval has been decided (removing a file is then refused, owner Q4). */
    private function leave_files_level_acted($leave_id){
        $ar=$this->approval_find_request('vacation','leave',(int)$leave_id);
        if(!$ar)return false;
        foreach($this->services()->approvalReads()->stepsOf([(int)$ar->id])[(int)$ar->id]??[] as $st){
            if(in_array(strtoupper((string)$st->status),['APPROVED','REJECTED'],true) || !empty($st->acted_at))return true;
        }
        return false;
    }

    /**
     * Who may open the files of this leave (§6, owner Q3 and Q6): the employee; site administrators and "See leave attachments"
     * (HR); with approval levels, everyone on the path (any level, whoever decided, moved up from, the manager a substitute stands
     * in for) and whoever may decide the open level now. Without levels, administrators and HR only.
     */
    private function leave_file_can_view($r){
        $uid=get_current_user_id();
        if(!$uid || !$r)return false;
        $emp=$this->people_employee((int)$r->employee_id);
        if($emp && (int)$emp->wp_user_id===$uid)return true;
        if($this->can('ews_view_leave_files'))return true;
        $ar=$this->approval_find_request('vacation','leave',(int)$r->id);
        if(!$ar)return false;
        if((string)$r->status==='Pending' && $this->approval_can_act((int)$ar->id))return true;
        return $this->approval_on_path('vacation','leave',(int)$r->id,$uid);
    }

    /* ------------------------------------------------------------------ the pages: what a request's files look like */

    private function leave_files_url($id){
        $args=['action'=>'ews_leave_file','id'=>(int)$id];
        return wp_nonce_url(add_query_arg($args,admin_url('admin-post.php')),'ews_leave_file_'.(int)$id);
    }

    /**
     * A request's files as the pages show them. $rows: its rows from forLeaves() (deleted ones too). null while off, or when the
     * type takes none and it has no files. @param list<object> $rows
     * @return array<string,mixed>|null
     */
    private function leave_files_view($r,array $rows,$can_view,$edit=false){
        if(!$this->leave_files_on())return null;
        $rule=$this->leave_file_rule((int)$r->leave_type_id);
        $live=array_values(array_filter($rows,function($x){return $x->deleted_at===null;}));
        $gone=array_values(array_filter($rows,function($x){return $x->deleted_at!==null && (string)$x->deleted_why==='retention';}));
        if(!$live && !$gone && $rule===LeaveFileRules::NONE)return null;
        $tiles=[];
        foreach($live as $i=>$x){
            $img=in_array((string)$x->kind,['jpeg','png'],true);
            // The name it was uploaded with only for whoever may open it (a name can say what the illness is): others see "File 1".
            $tiles[]=['id'=>(int)$x->id,'kind'=>(string)$x->kind,'name'=>$can_view?(string)$x->orig_name:sprintf(/* translators: %d: the file's number */__('File %d','workforce-one'),$i+1),'size'=>size_format((int)$x->size,(int)$x->size>=1048576?1:0),
                'url'=>$can_view?$this->leave_files_url((int)$x->id):'','photo'=>$can_view&&$img,   // owner 2026-11-30: nothing loads with the page; "Show" opens it
                'remove'=>'','n'=>$i+1];
        }
        $pending=(string)$r->status==='Pending';
        $out=['tiles'=>$tiles,'gone'=>count($gone),'months'=>$this->leave_files_settings()['months'],'can_view'=>(bool)$can_view,'rule'=>$rule,
            'missing'=>$pending && $rule===LeaveFileRules::REQUIRED && !$live,'add'=>'','note'=>'','leave_id'=>(int)$r->id,'max'=>LeaveFileRules::MAX_FILES,'locked'=>!$pending && $live];
        if($edit && $pending){
            $acted=$this->leave_files_level_acted((int)$r->id);
            if($rule!==LeaveFileRules::NONE && count($live)<LeaveFileRules::MAX_FILES)$out['add']=wp_create_nonce('ews_leave_file_add_'.(int)$r->id);
            if(!$acted){
                foreach($out['tiles'] as $i=>$t)if(!($rule===LeaveFileRules::REQUIRED && count($live)<=1))$out['tiles'][$i]['remove']=wp_create_nonce('ews_leave_file_remove_'.$t['id']);
            }
            if($rule!==LeaveFileRules::NONE)$out['note']=$acted?__('A level has approved: you can add files, not remove them.','workforce-one'):__('You can add or remove files until it is decided.','workforce-one');
        }
        return $out;
    }

    /** The files of a leave on the approval card (My approvals, the Leave page): only while on. @return array<string,mixed>|null */
    public function leave_files_for_card($r){
        if(!$this->leave_files_on() || !$r)return null;
        $rows=$this->leave_files_store()->forLeaves([(int)$r->id])[(int)$r->id]??[];
        return $this->leave_files_view($r,$rows,$this->leave_file_can_view($r));
    }

    /**
     * The files of an employee's own requests (My requests), read once for the page. @param list<object> $rows leave requests
     * @return array<int,array<string,mixed>> leave id => the view (requests with nothing to show are left out)
     */
    public function leave_files_for_mine(array $rows){
        if(!$this->leave_files_on() || !$rows)return [];
        $all=$this->leave_files_store()->forLeaves(array_map(function($r){return (int)$r->id;},$rows));
        $out=[];
        foreach($rows as $r){
            $v=$this->leave_files_view($r,$all[(int)$r->id]??[],true,true);
            if($v)$out[(int)$r->id]=$v;
        }
        return $out;
    }

    /**
     * For the Requests Hub: the files of these waiting leaves, as links for whoever may open them (administrators, HR) or a count.
     * @param array<int,int> $leave_ids @return array<int,array{count:int,links:list<string>}>
     */
    public function leave_files_for_hub(array $leave_ids){
        if(!$this->leave_files_on() || !$leave_ids)return [];
        $all=$this->leave_files_store()->forLeaves($leave_ids);
        $can=$this->can('ews_view_leave_files');
        $out=[];
        foreach($all as $id=>$rows){
            $live=array_values(array_filter($rows,function($x){return $x->deleted_at===null;}));
            if(!$live)continue;
            $out[(int)$id]=['count'=>count($live),'links'=>$can?array_map(function($x){return $this->leave_files_url((int)$x->id);},$live):[]];
        }
        return $out;
    }

    /** For the Requests Hub report and its export: how many files each leave has (a count only, owner Q10). @param array<int,int> $leave_ids @return array<int,int> */
    public function leave_files_counts(array $leave_ids){
        return $this->leave_files_on()?$this->leave_files_store()->countsLive($leave_ids):[];
    }

    /** The "Leave attachments" tab of the Leaves page (owner, 2026-11-30), or '' while off or not allowed. */
    public function leave_files_tab_url(){
        return $this->leave_files_on() && $this->can('ews_view_leave_files')?admin_url('admin.php?page=ews31-leave-files'):'';
    }

    /**
     * wp-admin → Leave attachments (owner, 2026-11-30): every leave that has files, waiting and decided, for "See leave attachments"
     * (HR) and site administrators; registered only while the feature is on. Filters: employee, month; 50 a page.
     */
    public function admin_leave_files(){
        if(!$this->leave_files_on() || !$this->can('ews_view_leave_files'))wp_die(esc_html__('Access denied','workforce-one'),'',['response'=>403]);
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters of a list
        $emp=absint($_GET['emp']??0);
        $month=sanitize_text_field(wp_unslash($_GET['month']??''));if(!preg_match('/^\d{4}-\d{2}$/',$month))$month='';
        $page=max(1,absint($_GET['paged']??1));
        // phpcs:enable
        $per=50;
        $found=$this->leave_files_store()->leavesWithFiles($emp,$month,$per,($page-1)*$per);
        $ids=array_map(function($r){return (int)$r->id;},$found['rows']);
        $files=$this->leave_files_store()->forLeaves($ids);
        $names=$this->people_names_by_ids(array_map(function($r){return (int)$r->employee_id;},$found['rows']));
        $months=$this->leave_files_settings()['months'];
        $rows=[];
        foreach($found['rows'] as $r){
            $live=[];$gone=0;$n=0;
            foreach($files[(int)$r->id]??[] as $f){
                if($f->deleted_at!==null){if((string)$f->deleted_why==='retention')$gone++;continue;}
                $n++;
                $live[]=['url'=>$this->leave_files_url((int)$f->id),'label'=>sprintf(/* translators: %d: the file's number */__('File %d','workforce-one'),$n),
                    'kind'=>(string)$f->kind==='pdf'?'PDF':__('Photo','workforce-one'),'name'=>(string)$f->orig_name];
            }
            $st=(string)$r->status;
            $state=$st==='Cancelled' && (string)$r->cancellation_status!=='Approved'?'withdrawn':strtolower($st);
            $rows[]=['employee'=>$names[(int)$r->employee_id]??sprintf(/* translators: %d: employee ID */ __('Employee #%d','workforce-one'),(int)$r->employee_id),'type'=>(string)$r->type_name,
                'days'=>$this->leave_day_range($r->start_date,$r->end_date),'state'=>$state,'state_label'=>['withdrawn'=>__('Withdrawn','workforce-one'),'pending'=>__('Waiting','workforce-one'),'approved'=>__('Approved','workforce-one'),'rejected'=>__('Rejected','workforce-one'),'cancelled'=>__('Cancelled','workforce-one')][$state]??$st,
                'files'=>$live,'gone'=>$gone];
        }
        $this->print_template('admin/leave-files',['rows'=>$rows,'total'=>$found['total'],'page'=>$page,'pages'=>max(1,(int)ceil($found['total']/$per)),
            'emp'=>$emp,'month'=>$month,'months'=>$months,'employees'=>$this->people_active_list(),'page_url'=>admin_url('admin.php?page=ews31-leave-files'),
            // A tab of the Leaves page (owner, 2026-11-30): its tab bar, for whoever may open the Leaves page.
            'leaves_url'=>$this->can('ews_manage_settings')?admin_url('admin.php?page=ews31-leaves'):'','return_tabs'=>$this->leave_return_on(),'holiday_tab'=>$this->leave_holidays_on()]); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template
    }

    /* ------------------------------------------------------------------ handlers */

    /** Back to My requests (or the page the person came from) with a message. */
    private function leave_files_back($args){
        $back=wp_get_referer();
        if(!$back || strpos($back,'admin-post.php')!==false)$back=$this->app_view_url('requests');
        $back=remove_query_arg(['lf_done','lf_error','req_done','req_error','leave_sent','leave_error'],$back);
        wp_safe_redirect(add_query_arg($args,$back));exit;
    }

    /** The employee adds files to their waiting request (My requests). */
    public function leave_file_add(){
        if(!is_user_logged_in())auth_redirect();
        if($this->leave_files_too_big())$this->leave_files_back(['lf_error'=>'files_too_big']);
        $id=absint($_POST['leave_id']??0);
        check_admin_referer('ews_leave_file_add_'.$id);
        if(!$this->leave_files_on())$this->leave_files_back(['lf_error'=>'access']);
        $emp=$this->current_employee();
        $r=$emp?$this->leave_request_row($id):null;
        if(!$r || (int)$r->employee_id!==(int)$emp->id)$this->leave_files_back(['lf_error'=>'access']);
        $files=$this->leave_files_posted();
        $rule=$this->leave_file_rule((int)$r->leave_type_id);
        $e=LeaveFileRules::checkAdd(['rule'=>$rule,'pending'=>(string)$r->status==='Pending','live'=>$this->leave_files_store()->countLive($id),'adding'=>count($files)]);
        if($e!==null)$this->leave_files_back(['lf_error'=>$e]);
        $st=$this->leave_files_stage($files);
        if($st['error']!=='')$this->leave_files_back(['lf_error'=>$st['error']]);
        $rows=$st['rows'];
        // One change of this employee's leave at a time; the row lock makes a decision and an add wait for each other.
        $res=$this->ews_with_lock('leave_emp_'.(int)$emp->id,function()use($id,$emp,$rows){
            global $wpdb;
            if($wpdb->query('START TRANSACTION')===false)return 'save';
            $this->leave_lock_row($id);
            $r=$this->leave_request_row($id);
            $e=LeaveFileRules::checkAdd(['rule'=>$r?$this->leave_file_rule((int)$r->leave_type_id):LeaveFileRules::NONE,'pending'=>$r && (string)$r->status==='Pending','live'=>$this->leave_files_store()->countLive($id),'adding'=>count($rows)]);
            if($e===null && !$this->leave_files_insert($id,(int)$emp->id,$rows))$e='save';
            if($e!==null){$wpdb->query('ROLLBACK');return $e;}
            if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return 'save';}
            return true;
        },'busy');
        if($res!==true)$this->leave_files_back(['lf_error'=>(string)$res]);
        $this->leave_files_keep($rows);
        $this->audit('leave_file_added','leave_request',$id,sprintf('%d file(s): %s',count($rows),implode(', ',array_map(function($x){return $x['kind'].' '.size_format((int)$x['size']);},$rows))));
        $this->leave_files_back(['lf_done'=>'added']);
    }

    /** The employee removes one file of their waiting request, before any level has decided. */
    public function leave_file_remove(){
        if(!is_user_logged_in())auth_redirect();
        $fid=absint($_POST['file_id']??0);
        check_admin_referer('ews_leave_file_remove_'.$fid);
        if(!$this->leave_files_on())$this->leave_files_back(['lf_error'=>'access']);
        $emp=$this->current_employee();
        $f=$emp?$this->leave_files_store()->get($fid):null;
        if(!$f || $f->deleted_at!==null || (int)$f->employee_id!==(int)$emp->id)$this->leave_files_back(['lf_error'=>'access']);
        $id=(int)$f->leave_request_id;
        $res=$this->ews_with_lock('leave_emp_'.(int)$emp->id,function()use($id,$fid){
            global $wpdb;
            if($wpdb->query('START TRANSACTION')===false)return 'save';
            $this->leave_lock_row($id);
            $r=$this->leave_request_row($id);
            $e=LeaveFileRules::checkRemove(['rule'=>$r?$this->leave_file_rule((int)$r->leave_type_id):LeaveFileRules::NONE,'pending'=>$r && (string)$r->status==='Pending',
                'acted'=>$r?$this->leave_files_level_acted($id):true,'live'=>$this->leave_files_store()->countLive($id)]);
            if($e===null && !$this->leave_files_store()->markDeleted($fid,'employee',get_current_user_id(),current_time('mysql')))$e='save';
            if($e!==null){$wpdb->query('ROLLBACK');return $e;}
            if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return 'save';}
            return true;
        },'busy');
        if($res!==true)$this->leave_files_back(['lf_error'=>(string)$res]);
        $this->leave_files_delete_key((string)$f->file_key);
        $this->audit('leave_file_removed','leave_request',$id,'file #'.$fid.' ('.(string)$f->kind.')');
        $this->leave_files_back(['lf_done'=>'removed']);
    }

    private function leave_files_delete_key($key){
        if(!LeaveFileRules::validKey($key))return;
        $this->private_files_delete($this->leave_files_folder(),$key);
        $t=LeaveFileRules::thumbKey($key);
        if($t!==$key)$this->private_files_delete($this->leave_files_folder(),$t);
    }

    /** Opens one file, after the check (§6). Never cached; a PDF can run nothing on the site (sandbox). */
    public function leave_file_view(){
        if(!is_user_logged_in())auth_redirect();
        $id=absint($_GET['id']??0);
        check_admin_referer('ews_leave_file_'.$id);
        $nf=function(){wp_die(esc_html__('File not found.','workforce-one'),'',['response'=>404]);};
        if(!$this->leave_files_on())$nf();
        $f=$this->leave_files_store()->get($id);
        if(!$f || $f->deleted_at!==null)$nf();
        $r=$this->leave_request_row((int)$f->leave_request_id);
        if(!$r || !$this->leave_file_can_view($r))wp_die(esc_html__('Access denied','workforce-one'),'',['response'=>403]);
        $key=(string)$f->file_key;$kind=(string)$f->kind;
        if(!LeaveFileRules::validKey($key) || !isset(LeaveFileRules::KINDS[$kind]))$nf();
        $path=$this->private_files_path($this->leave_files_folder(),$key);
        if(!is_readable($path))$nf();
        // Who opened it, once a day for each person and file.
        $t='ews_lfv_'.get_current_user_id().'_'.$id;
        if(!get_transient($t)){set_transient($t,1,DAY_IN_SECONDS);$this->audit('leave_file_viewed','leave_request',(int)$r->id,'file #'.$id);}
        $n=0;foreach($this->leave_files_store()->forLeaves([(int)$r->id])[(int)$r->id]??[] as $x){if($x->deleted_at===null)$n++;if((int)$x->id===$id)break;}
        Download::privateFile((string)file_get_contents($path),LeaveFileRules::contentType($kind),LeaveFileRules::displayName((int)$r->id,$n,$kind),$kind!=='heic',(string)$f->orig_name); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        exit;
    }

    /* ------------------------------------------------------------------ retention */

    /**
     * The daily privacy cleanup: the files of decided leaves that ended more than N months ago are deleted; their rows stay, so the
     * request says so. Runs whenever the table exists, also with the feature off (they are medical files). At most 2000 a run.
     */
    public function leave_files_purge(){
        if(!get_option('ews_leave_files_table') || !$this->leave_files_store()->exists())return 0;
        $cutoff=LeaveFileRules::purgeCutoff(current_time('Y-m-d'),$this->leave_files_settings()['months']);
        $n=0;$now=current_time('mysql');
        for($i=0;$i<10;$i++){
            $due=$this->leave_files_store()->due($cutoff,200);
            if(!$due)break;
            foreach($due as $f){
                if($this->leave_files_store()->markDeleted((int)$f->id,'retention',0,$now)){$this->leave_files_delete_key((string)$f->file_key);$n++;}
            }
            if(count($due)<200)break;
        }
        if($n)$this->audit('leave_files_purged','settings',0,sprintf('%d file(s) of leaves that ended before %s',$n,$cutoff));
        return $n;
    }

    /* ------------------------------------------------------------------ Feature Configuration and the Leaves page */

    /** @return array<string,mixed> */
    private function leave_files_features_view(){
        $check=get_option('ews_private_files_check');
        return ['on'=>(bool)$this->option('ews_feature_leave_files'),'months'=>$this->leave_files_settings()['months'],'choices'=>LeaveFileSettings::MONTHS,
            'can'=>current_user_can('manage_options'),'exposed'=>is_array($check) && ($check['status']??'')==='exposed',
            'leaves_url'=>admin_url('admin.php?page=ews31-leaves'),'roles_url'=>admin_url('admin.php?page=ews31-roles')];
    }

    /**
     * The leave attachments part of the Features form, checked before anything is saved. Only site administrators change it.
     * Turning it on asks the site whether private files open by a direct link, and refuses while they do (owner Q8).
     * @param array<string,mixed> $post unslashed @return array{on:bool,months:int}|null
     */
    private function leave_files_features_validate(array $post){
        if(!isset($post['leave_files_present']) || !current_user_can('manage_options'))return null;
        $months=LeaveFileSettings::monthsFromPost((string)($post['lf_months']??''));
        if($months===null)$this->features_redirect(['features_error'=>'lf_months']);
        $on=!empty($post['leave_files_enabled']);
        if($on && !(bool)$this->option('ews_feature_leave_files')){
            $c=$this->private_files_check();
            if(($c['status']??'')==='exposed')$this->features_redirect(['features_error'=>'lf_exposed']);
            // The table is made the first time it is turned on, before anything else is saved.
            if(!$this->leave_files_store()->ensureSchema())$this->features_redirect(['features_error'=>'lf_table']);
        }
        return ['on'=>$on,'months'=>(int)$months];
    }

    /** Saves what leave_files_features_validate() returned, each value only when it changed: a save that leaves it off writes nothing. */
    private function leave_files_features_save($v){
        if(!$v)return;
        $was=(bool)$this->option('ews_feature_leave_files');
        if($v['on'] && !$was){
            // Remembered, so the daily cleanup looks for files only on a site where the table was made.
            if(!get_option('ews_leave_files_table'))update_option('ews_leave_files_table',1,false);
            $this->private_files_dir($this->leave_files_folder());
        }
        if($was!==$v['on']){
            update_option('ews_feature_leave_files',$v['on']?1:0,false);
            $this->audit('leave_files_feature_update','settings',0,$v['on']?'enabled':'disabled');
            if($v['on'])$this->ensure_roles_permissions();
        }
        $c=$this->leave_files_settings();
        if($c['months']!==$v['months']){
            $c['months']=$v['months'];
            $s=LeaveFileSettings::stored($c);
            if($s)update_option('ews_leave_files',$s,false);else delete_option('ews_leave_files');
            $this->audit('leave_files_settings_update','settings',0,'Files deleted '.$v['months'].' months after the leave');
        }
    }

    /** A leave type's files rule from the Leaves page (only while on; a form without the field keeps the saved one). @return string audit text, '' when unchanged */
    private function leave_files_type_save($type_id,$post){
        if(!$this->leave_files_on() || !isset($post['files_rule']))return '';
        $rule=sanitize_key((string)$post['files_rule']);
        if(!in_array($rule,LeaveFileRules::RULES,true))return '';
        $c=$this->leave_files_settings();
        if(LeaveFileSettings::rule($c,(int)$type_id)===$rule)return '';
        $s=LeaveFileSettings::stored(LeaveFileSettings::withType($c,(int)$type_id,$rule));
        if($s)update_option('ews_leave_files',$s,false);else delete_option('ews_leave_files');
        return ' · files '.$rule;
    }

    /** For the Leaves page: each type's rule, or null while off (the column is not shown). @return array<int,string>|null */
    private function leave_files_type_rules(){
        return $this->leave_files_on()?$this->leave_files_settings()['types']:null;
    }

    /** The messages after adding or removing a file on My requests. @return array{type:string,text:string}|null */
    public function leave_files_notice(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the message after a redirect
        if(isset($_GET['lf_done']))return ['type'=>'success','text'=>sanitize_key($_GET['lf_done'])==='removed'?__('The file was removed.','workforce-one'):__('The file was added. Your approvers can see it now.','workforce-one')];
        if(isset($_GET['lf_error']))return ['type'=>'error','text'=>$this->leave_files_message(sanitize_key($_GET['lf_error']))];
        // phpcs:enable
        return null;
    }

    /** One error's words (the leave form's pop-up and My requests). */
    public function leave_files_message($code){
        $max=size_format($this->leave_files_max_bytes());
        $m=[
            'files_required'=>__('This leave type needs a medical report or another file. Take a photo or choose one, then send it again.','workforce-one'),
            'files_count'=>sprintf(/* translators: %d: the most files a request can have */__('A request can have up to %d files.','workforce-one'),LeaveFileRules::MAX_FILES),
            /* translators: %s: the largest file size, e.g. "10 MB" */
            'files_size'=>sprintf(__('A file is larger than %s. Take a photo of it instead, or send a smaller copy.','workforce-one'),$max),
            'files_too_big'=>__('The files together were too large to send. Send fewer or smaller files.','workforce-one'),
            'files_kind'=>__('Only a photo (JPG, PNG, HEIC) or a PDF can be attached.','workforce-one'),
            'files_pixels'=>__('A photo is too large to open. Take it again at a normal size.','workforce-one'),
            'files_upload'=>__('A file could not be uploaded. Try again.','workforce-one'),
            'files_type'=>__('This leave type does not take files.','workforce-one'),
            'files_locked'=>__('It was already decided, so its files can no longer change.','workforce-one'),
            'files_acted'=>__('A level has already approved it, so its files can no longer be removed. You can still add one.','workforce-one'),
            'files_last'=>__('This leave type needs a file: add the new one first, then remove this one.','workforce-one'),
            'busy'=>__('Another request of yours is being saved. Try again in a moment.','workforce-one'),
            'access'=>__('You do not have permission to perform this action.','workforce-one'),
        ];
        return $m[$code]??__('The file could not be saved. Try again.','workforce-one');
    }
}
