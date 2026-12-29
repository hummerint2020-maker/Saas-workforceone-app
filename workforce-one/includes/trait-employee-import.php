<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Employees\AddImportPlan;
use WorkforceOne\People\EmployeeImportService;
use WorkforceOne\Support\ExportTime;
use WorkforceOne\Support\Xlsx;

/**
 * Adding new employees from a file (3.32.7, docs/tasks/employee-import.md). Switch ews_feature_employee_import,
 * off by default. Employees → Add employees from a file: download the template, fill it, upload it, see who will be added and which rows cannot be,
 * then add them all. Controllers only: the file is read by src/Employees/AddImportPlan.php and saved by src/People/EmployeeImportService.php.
 * Who: Manage Employees, as adding one employee; accounts and invitation emails only for who may create users, and only when they ask for them.
 * The work goes in parts of some seconds, each its own request, so a long file or a slow mail server never meets the server's time limit.
 * Paused outside full mode. Part of People. Behaviour: tests/e2e_employee_import.py.
 */
trait EWS_Employee_Import_Trait {

    private function employee_import_enabled(){
        return (bool)$this->option('ews_feature_employee_import');
    }

    private function employee_import_key($what){
        return 'ews_emp_add_'.$what.'_'.get_current_user_id();
    }

    /** Off, or without the right to manage employees: nothing here answers. */
    private function employee_import_guard($nonce){
        if(!$this->employee_import_enabled()||!$this->can('ews_manage_employees'))wp_die(esc_html__('Access denied','workforce-one'),'',['response'=>403]);
        check_admin_referer($nonce);
        $this->license_writes_or_die();
    }

    private function employee_import_back(array $args=[]){
        wp_safe_redirect(add_query_arg($args,admin_url('admin.php?page=ews31-employees&view=add-import')));exit;
    }

    /** The columns of the template, by field. */
    private function employee_import_columns(){
        $c=[
            'name'=>[__('Name','workforce-one'),true,__('The full name.','workforce-one'),'Ahmed Samir',26],
            'email'=>[__('Email','workforce-one'),true,__('Their own address: nobody else in the company or in the file has it.','workforce-one'),'ahmed.samir@example.com',30],
            'domain'=>[__('Domain name','workforce-one'),false,__('A short name that only they have. Empty: the part of the email before @.','workforce-one'),'ahmed.samir',20],
            'title'=>[__('Job title','workforce-one'),$this->org_title_required(),__('For the organization chart.','workforce-one'),'Accountant',22],
            'department'=>[__('Department','workforce-one'),false,__('A department that is already in Workforce One, as it is written there.','workforce-one'),'Finance',20],
            'manager'=>[__('Manager','workforce-one'),false,__('The manager\'s domain name, email or full name: someone in the company, or another row of this file.','workforce-one'),'mona.adel',22],
            'shift'=>[__('Shift','workforce-one'),false,__('The name of a shift. Empty: the company\'s working hours.','workforce-one'),'',18],
            'attendance'=>[__('Attendance tracking','workforce-one'),false,__('yes or no. Empty: yes.','workforce-one'),'yes',14],
            'name_ar'=>[__('Name in Arabic','workforce-one'),false,__('For letters.','workforce-one'),'أحمد سمير',26],
            'gender'=>[__('Gender','workforce-one'),false,__('male or female.','workforce-one'),'male',10],
            'hire_date'=>[__('Hiring date','workforce-one'),false,__('Written as YYYY-MM-DD, not after today.','workforce-one'),'2021-03-01',14],
        ];
        if(!$this->org_enabled())unset($c['title']);
        return $c;
    }

    /** The active shifts and departments a row may name. @return array{0:array<int,string>,1:array<int,string>} */
    private function employee_import_choices(){
        $this->ensure_departments_schema();$this->ensure_teams_schema();
        $shifts=[];foreach($this->shifts() as $s)if(!empty($s['active']))$shifts[(int)$s['id']]=(string)$s['name'];
        $departments=[];foreach($this->services()->employees()->pageDepartments() as $d)$departments[(int)$d->id]=(string)$d->name;
        return [$shifts,$departments];
    }

    /** The template to fill (admin-post ews31_employees_template): the empty sheet, how to fill it, and what the company has already. */
    public function employees_template(){
        $this->employee_import_guard('ews31_employees_template');
        $cols=$this->employee_import_columns();
        $headers=array_values(array_map(function($c){return $c[0].($c[1]?' *':'');},$cols));
        if(!Xlsx::available()){
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- a stream (php://temp) for the download; WP_Filesystem works on whole files and has no streams
            $csv=fopen('php://temp','w+');
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- a stream (php://temp) for the download; WP_Filesystem works on whole files and has no streams
            fwrite($csv,"\xEF\xBB\xBF");
            fputcsv($csv,$headers,',','"','\\');
            rewind($csv);
            \WorkforceOne\Support\Download::send((string)stream_get_contents($csv),'text/csv; charset=utf-8','new-employees.csv');
            exit;
        }
        [$shifts,$departments]=$this->employee_import_choices();
        $managers=[];foreach($this->services()->employeeImport()->people() as $p)if((int)$p->active===1)$managers[]=[(string)$p->domain_name,(string)$p->name];
        $lists=[array_values($departments),array_values($shifts),['yes','no'],['male','female'],array_column($managers,0),array_column($managers,1)];
        $rows=[];for($i=0,$n=max(array_map('count',$lists));$i<$n;$i++)$rows[]=array_map(function($l)use($i){return $l[$i]??'';},$lists);
        $at=array_flip(array_keys($cols));$drop=[];
        foreach(['department'=>['A',0],'shift'=>['B',1],'attendance'=>['C',2],'gender'=>['D',3],'manager'=>['E',4]] as $f=>[$col,$list])if($lists[$list])$drop[$at[$f]]='Lists!$'.$col.'$2:$'.$col.'$'.(count($lists[$list])+1);
        $help=[];foreach($cols as $c)$help[]=[$c[0],$c[1]?__('Yes','workforce-one'):__('No','workforce-one'),$c[2],$c[3]];
        $sheets=[
            [__('New employees','workforce-one'),$headers,[],array_values(array_column($cols,4)),['text'=>true,'lists'=>$drop,'rows'=>AddImportPlan::MAX_ROWS]],
            [__('How to fill it','workforce-one'),[__('Column','workforce-one'),__('Needed','workforce-one'),__('What to write','workforce-one'),__('Example','workforce-one')],$help,[24,10,80,28]],
            ['Lists',[__('Departments','workforce-one'),__('Shifts','workforce-one'),__('Attendance tracking','workforce-one'),__('Gender','workforce-one'),__('Managers','workforce-one'),__('Name','workforce-one')],$rows,[24,20,18,12,24,28]],
        ];
        \WorkforceOne\Support\Download::send(Xlsx::write($sheets),'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','new-employees.xlsx');
        exit;
    }

    /** Reads the uploaded file and keeps the preview for 30 minutes (admin-post ews31_employees_import). Nothing is saved. */
    public function employees_import(){
        $this->employee_import_guard('ews31_employees_import');
        // An import that is not finished keeps its page: people or invitations would be left waiting without a word. Asked again under the lock, below.
        if($this->employee_import_unfinished())$this->employee_import_back(['add_error'=>'unfinished']);
        $before=$this->employee_import_token();
        $f=$_FILES['employees_file']??null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked below, read only
        if(!is_array($f)||!is_string($f['tmp_name']??null)||(int)($f['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])||(int)$f['size']>5*MB_IN_BYTES)$this->employee_import_back(['add_error'=>'file']);
        $name=sanitize_file_name((string)$f['name']);
        $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        if(!in_array($ext,['xlsx','csv'],true))$this->employee_import_back(['add_error'=>'file']);
        if($ext==='xlsx'&&!Xlsx::available())$this->employee_import_back(['add_error'=>'zip']);
        $rows=Xlsx::read($f['tmp_name'],$name,20*MB_IN_BYTES);
        if($rows===null)$this->employee_import_back(['add_error'=>'file']);
        [$shifts,$departments]=$this->employee_import_choices();
        $plan=AddImportPlan::build($rows,['people'=>$this->services()->employeeImport()->people(),'departments'=>$departments,'shifts'=>$shifts,
            'titles'=>$this->org_enabled(),'title_required'=>$this->org_title_required(),'today'=>current_time('Y-m-d'),
            // As typed or not at all: sanitize_email() drops what an address cannot hold, and what is left may be somebody else's.
            'email_ok'=>function($e){return is_email($e)&&sanitize_email($e)===$e;}]);
        if($plan['error'])$this->employee_import_back(['add_error'=>$plan['error']]+($plan['error']==='column_twice'?['column'=>rawurlencode(mb_substr($plan['value'],0,60))]:[]));
        // The token ties "Add" to this preview: a file uploaded later in another tab replaces the preview, and the older page's button is refused.
        $kept=['plan'=>$plan,'file'=>$name,'token'=>wp_generate_password(20,false)];
        // Reading the file took a while: what another tab began meanwhile stays, and so does its result, which nobody may have seen yet.
        $error=$this->ews_with_lock('employee_import_u'.get_current_user_id(),function()use($kept,$before){
            if($this->employee_import_unfinished())return 'unfinished';
            if($this->employee_import_token()!==$before&&$this->employee_import_token()!=='')return 'other';
            if(!$this->employee_import_keep('preview',$kept,30*MINUTE_IN_SECONDS))return 'preview';
            $this->employee_import_forget(['progress','job']);
            return '';
        },'unfinished');
        $this->employee_import_back($error===''?[]:['add_error'=>$error]);
    }

    /** "Add N employees" under the preview, or Cancel (admin-post ews31_employees_import_apply). */
    public function employees_import_apply(){
        $this->employee_import_guard('ews31_employees_import_apply');
        $token=sanitize_text_field(wp_unslash($_POST['preview']??''));
        $cancel=!empty($_POST['cancel']);
        $invite=sanitize_key(wp_unslash($_POST['accounts']??''))==='invite';
        if($invite&&!$this->employee_accounts_usable())wp_die(esc_html__('Access denied','workforce-one'),'',['response'=>403]);
        // Pressed twice: the second finds no preview.
        $r=$this->ews_with_lock('employee_import_u'.get_current_user_id(),function()use($token,$cancel,$invite){
            if(!$cancel&&$token!==''&&hash_equals($this->employee_import_token(),$token))return '';   // the second press: the first one is at work
            $saved=$this->employee_import_read('preview');
            if(!is_array($saved)||empty($saved['plan'])||$token===''||!hash_equals((string)$saved['token'],$token))return $cancel?'':'expired';
            if($cancel){delete_transient($this->employee_import_key('preview'));return '';}
            if($this->employee_import_unfinished())return 'unfinished';
            $people=$saved['plan']['people'];
            $left=$this->license_seats_left();
            if(!$people)return 'empty';
            if($left!==null&&count($people)>$left)return 'seat_limit';
            // Both are kept before anybody is added, and the preview goes only then: a start that cannot be kept changes nothing.
            $progress=['token'=>$token,'state'=>'adding','error'=>'','invite'=>$invite,'queued'=>false,'queue'=>[],'sent'=>0,'not_sent'=>[],'open'=>0,'streak'=>0,'saves'=>0]+EmployeeImportService::start();
            if(!$this->employee_import_save($progress,true)||!$this->employee_import_keep('job',['people'=>$people,'file'=>(string)$saved['file'],'token'=>$token])){
                $this->employee_import_forget(['progress','job']);
                return 'unsaved';
            }
            delete_transient($this->employee_import_key('preview'));
            return null;
        },'busy');
        if($r!==null)$this->employee_import_back($r===''?[]:['add_error'=>$r]);
        $this->employee_import_back($this->employee_import_part($token));
    }

    /** The next part, Stop, Go on, or closing the result (admin-post ews31_employees_import_run). */
    public function employees_import_run(){
        $this->employee_import_guard('ews31_employees_import_run');
        $token=sanitize_text_field(wp_unslash($_POST['job']??''));
        if($token===''||!hash_equals($this->employee_import_token(),$token))$this->employee_import_back(['add_error'=>'expired']);
        $stop=!empty($_POST['stop']);$resume=!empty($_POST['resume']);
        if(!empty($_POST['close'])){
            // Under the lock: a part at work would write its progress again afterwards, and that would hold up the next file with nothing on the page.
            $r=$this->ews_with_lock('employee_import_u'.get_current_user_id(),function()use($token){
                if(hash_equals($this->employee_import_token(),$token))$this->employee_import_forget(['progress','job','flag']);
                return '';
            },'busy');
            $this->employee_import_back($r===''?[]:['add_error'=>$r]);
        }
        // Stop is written down first, outside the lock: the part at work looks at it before each person and each email. Only "the rest" takes it back.
        // It carries the job's token, so it never stops another file.
        $heard=$stop?$this->employee_import_keep('flag',$token.':stop'):true;
        if(!$stop&&$resume)$this->employee_import_keep('flag',$token.':go');
        $r=$this->employee_import_part($token,$resume,$stop);
        // Not written down while a part is at work: that part does not know. The page says so and waits, and Stop can be pressed again.
        if(!$heard&&($r['add_error']??'')==='busy')$r=['add_error'=>'unsaved'];
        $this->employee_import_back($r);
    }

    /** What is kept of this person's import, read past this request's own cache: another request may have changed it. @return mixed */
    private function employee_import_read($what){
        $key=$this->employee_import_key($what);
        if(wp_using_ext_object_cache())return wp_cache_get($key,'transient',true);
        $names=['_transient_'.$key,'_transient_timeout_'.$key];
        foreach($names as $n)wp_cache_delete($n,'options');
        $missing=wp_cache_get('notoptions','options');   // WordPress also remembers what was not there
        if(is_array($missing)&&array_intersect_key($missing,array_flip($names)))wp_cache_set('notoptions',array_diff_key($missing,array_flip($names)),'options');
        return get_transient($key);
    }

    /** Keeps it, and says whether it was really written. @param mixed $value */
    private function employee_import_keep($what,$value,$for=WEEK_IN_SECONDS){
        // What set_transient() answers is not enough: it is false when nothing changed, and an object cache may drop what it accepted.
        set_transient($this->employee_import_key($what),$value,$for);
        return maybe_serialize($this->employee_import_read($what))===maybe_serialize($value);
    }

    private function employee_import_forget(array $what){
        foreach($what as $w)delete_transient($this->employee_import_key($w));
    }

    /** The token of the file being added, '' when there is none. */
    private function employee_import_token(){
        $job=$this->employee_import_read('job');
        return is_array($job)?(string)($job['token']??''):'';
    }

    /** People or invitations are waiting. Progress without its file is nothing: there is no page to go on from. */
    private function employee_import_unfinished(){
        $p=$this->employee_import_read('progress');
        return is_array($p)&&$p['state']!=='done'&&$this->employee_import_token()!=='';
    }

    /**
     * @param array<string,mixed> $progress
     * @param bool $start the first one of a file
     * @return bool whether it was written: nobody is added or emailed after one that was not
     */
    private function employee_import_save(array &$progress,$start=false){
        // A part that hung so long that the database let go of it has lost its lock too: what another part, or another file, wrote since stays.
        $now=$start?null:$this->employee_import_read('progress');
        if(!$start&&(!is_array($now)||($now['token']??'')!==$progress['token']||(int)$now['saves']!==(int)$progress['saves']))return false;
        $progress['saves']=(int)$progress['saves']+1;
        return $this->employee_import_keep('progress',$progress);
    }

    /** Whether Stop was pressed for this file, by another request while this one is at work. */
    private function employee_import_stopped($token){
        return $this->employee_import_read('flag')===$token.':stop';
    }

    /**
     * One part of the work: people first, then the invitations that were asked for.
     *
     * @param string $token the file it is for: another one may have taken its place while this request waited
     * @param bool $resume "the rest" was pressed after a stop
     * @param bool $stop Stop was pressed in this very request, whether or not it could be written down
     * @return array<string,string> what to tell on the page
     */
    private function employee_import_part($token,$resume=false,$stop=false){
        ExportTime::extend(120);
        $r=$this->ews_with_lock('employee_import_u'.get_current_user_id(),function()use($token,$resume,$stop){
            $job=$this->employee_import_read('job');$p=$this->employee_import_read('progress');
            if(!is_array($job)||!is_array($p)||!hash_equals((string)$job['token'],$token))return 'expired';
            if($p['state']==='done')return '';
            if($stop||$this->employee_import_stopped($token)){$p['state']='stopped';$p['error']='';return $this->employee_import_save($p)?'':'unsaved';}
            if($p['state']==='stopped'&&!$resume)return '';   // it stopped by itself; an old page of the work does not start it again
            $p['error']='';
            if($resume)$p['streak']=0;
            $total=count($job['people']);
            if($p['next']<$total){
                $p['state']='adding';
                [$shifts]=$this->employee_import_choices();
                $save=function()use(&$p){return $this->employee_import_save($p);};
                // One import at a time on the site: two files with the same people cannot pass each other's checks.
                $error=$this->ews_with_lock('employee_import',function()use($job,&$p,$shifts,$save,$token){
                    return $this->services()->employeeImport()->run($job['people'],$p,$shifts,(string)$job['file'],5,$save,function()use($token){return $this->employee_import_stopped($token);});
                },'busy');
                if($error==='unsaved')return $error;
                if($error!==null){$p['error']=$error;$p['state']='stopped';}
                elseif($p['next']>=$total&&!$p['invite'])$p['state']='done';
                return $this->employee_import_save($p)?'':'unsaved';
            }
            if(!$p['invite']){$p['state']='done';return $this->employee_import_save($p)?'':'unsaved';}
            // The people to invite are listed here and not at the end of the adding, so a request cut off in between loses nobody.
            if(!$p['queued']){$p['queue']=array_values($p['ids']);$p['queued']=true;}
            $p['state']='inviting';
            if(!$this->employee_accounts_usable()){$p['error']='accounts';$p['state']='stopped';}
            elseif(!$this->employee_import_invite($p,$token))return 'unsaved';
            return $this->employee_import_save($p)?'':'unsaved';
        },'busy');
        if($r==='busy'&&$this->employee_import_stopped($token))$r='';   // the part at work hears it
        return $r===''?[]:['add_error'=>$r];
    }

    /** Sends the waiting invitations for some seconds. Each person leaves the list before their email goes, so nobody gets two. @param array<string,mixed> $p @return bool false when the progress could not be kept: no email goes after that */
    private function employee_import_invite(array &$p,$token){
        if($p['open']){   // the part before was cut off while this one was sent
            $p['not_sent'][]=['name'=>(string)$this->services()->people()->name((int)$p['open']),'code'=>'unsure'];
            $p['open']=0;
            $p['streak']++;
        }
        $until=time()+8;
        while(true){
            // Three failures in a row, also over several parts (a slow mail server fails once or twice in each): the others are not tried in vain.
            if($p['streak']>=3&&$p['queue']){$p['error']='mail';$p['state']='stopped';return true;}
            if(!$p['queue']){$p['state']='done';return true;}
            if(time()>=$until)return true;
            if($this->employee_import_stopped($token)){$p['state']='stopped';return true;}
            $id=(int)array_shift($p['queue']);
            $p['open']=$id;
            if(!$this->employee_import_save($p))return false;
            $emp=$this->services()->people()->employee($id,true);
            $code=null;
            if(!$emp)$code='gone';
            elseif((int)$emp->wp_user_id>0)$code='linked';
            else{
                $uid=$this->employee_account_make($emp);
                if(!is_int($uid))$code=in_array($uid,['email_operator','email_user_taken','email_exists_list'],true)?'email_exists':'account';
                elseif($this->employee_invite_send($uid,$id)){$p['sent']++;$p['streak']=0;}
                else{$code='mail';$p['streak']++;}
            }
            if($code!==null)$p['not_sent'][]=['name'=>$emp?(string)$emp->name:'#'.$id,'code'=>$code];
            $p['open']=0;
            if(!$this->employee_import_save($p))return false;
        }
    }

    /** Employees → Add employees from a file: the upload, the preview of the file just uploaded, or how the adding goes. */
    private function admin_employees_import(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose which message to show
        $error=sanitize_key($_GET['add_error']??'');
        $column=sanitize_text_field(wp_unslash($_GET['column']??''));
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $full=$this->license_mode()==='full';
        $accounts=$this->employee_accounts_usable();
        $left=$this->license_seats_left();
        $post=admin_url('admin-post.php');
        $vars=['error'=>$error!==''?$this->employee_import_message($error,$column):'','paused'=>!$full,'left'=>$left,'accounts'=>$accounts,'post_url'=>$post,'employees_url'=>admin_url('admin.php?page=ews31-employees'),
            'template_url'=>wp_nonce_url($post.'?action=ews31_employees_template','ews31_employees_template'),
            'template_label'=>Xlsx::available()?__('Download the template (Excel)','workforce-one'):__('Download the template (CSV)','workforce-one'),
            // The action and the nonce in the address: a file over the server's own limit arrives without any field, and still gets an answer.
            'upload_url'=>wp_nonce_url($post.'?action=ews31_employees_import','ews31_employees_import'),
            'max_rows'=>AddImportPlan::MAX_ROWS,'preview'=>null,'job'=>null];
        $job=get_transient($this->employee_import_key('job'));$p=get_transient($this->employee_import_key('progress'));
        $saved=get_transient($this->employee_import_key('preview'));
        $unfinished=is_array($job)&&is_array($p)&&$p['state']!=='done';   // never hidden behind a preview
        if($full&&!$unfinished&&is_array($saved)&&!empty($saved['plan']))$vars['preview']=$this->employee_import_preview($saved,$accounts);
        elseif(is_array($job)&&is_array($p)){
          $left_to_add=count($job['people'])-(int)$p['next'];
          $waiting=!$p['invite']||$left_to_add?0:count($p['queued']?$p['queue']:$p['ids']);
          $vars['job']=['file'=>(string)$job['file'],'token'=>(string)$job['token'],'state'=>$p['state']!=='done'&&$this->employee_import_stopped((string)$job['token'])?'stopped':(string)$p['state'],'total'=>count($job['people']),'added'=>count($p['ids']),'done'=>(int)$p['next'],
            'left'=>$left_to_add,'invite'=>(bool)$p['invite'],'sent'=>(int)$p['sent'],'waiting'=>$waiting,'error'=>$p['error']!==''?$this->employee_import_message((string)$p['error']):'',
            'failed'=>array_map(function($x){return ['row'=>(int)$x['row'],'name'=>(string)$x['name'],'why'=>$this->employee_import_message((string)$x['code'],(string)$x['value'])];},$p['failed']),
            'no_manager'=>$p['no_manager'],
            'hold'=>$error==='unsaved',   // the site cannot write: the page does not try again and again by itself
            'not_sent'=>array_map(function($x){return ['name'=>(string)$x['name'],'why'=>$this->employee_import_message('invite_'.$x['code'])];},$p['not_sent'])];
        }
        $this->print_template('admin/employees-add-import',$vars);
    }

    /** The preview with names in place of ids. @param array<string,mixed> $saved @return array<string,mixed> */
    private function employee_import_preview(array $saved,$accounts){
        $plan=$saved['plan'];
        [$shifts,$departments]=$this->employee_import_choices();
        $rows=[];foreach($plan['people'] as $x)$rows[(int)$x['row']]=(string)$x['name'];
        $ids=array_values(array_unique(array_filter(array_map(function($x){return (int)$x['manager'];},$plan['people']))));
        $names=$ids?$this->services()->people()->namesByIds($ids):[];
        $people=[];$known=0;
        foreach($plan['people'] as $x){
            // An email that belongs to a user of the site gets no account from here; told only to who may make accounts.
            $has=$accounts&&(bool)get_user_by('email',(string)$x['email']);
            if($has)$known++;
            $people[]=['row'=>(int)$x['row'],'name'=>(string)$x['name'],'domain'=>(string)$x['domain_name'],'email'=>(string)$x['email'],'title'=>(string)($x['job_title']??''),
                'department'=>$x['department_id']?(string)($departments[(int)$x['department_id']]??''):'','shift'=>$x['default_shift_id']?(string)($shifts[(int)$x['default_shift_id']]??''):'',
                'manager'=>$x['manager_row']?($rows[(int)$x['manager_row']]??''):(string)($names[(int)$x['manager']]??''),'tracked'=>(int)$x['attendance_enabled']===1,
                'details'=>implode(' · ',array_filter([(string)($x['details']['name_ar']??''),isset($x['details']['gender'])?$this->employee_gender_label($x['details']['gender']):'',(string)($x['details']['hire_date']??'')])),'has_user'=>$has];
        }
        usort($people,function($a,$b){return $a['row']<=>$b['row'];});
        return ['file'=>(string)$saved['file'],'token'=>(string)$saved['token'],'people'=>$people,'existing'=>$plan['existing'],'ignored'=>$plan['ignored'],'emails'=>count($people)-$known,'org'=>$this->org_enabled(),
            'problems'=>array_map(function($x){return ['row'=>(int)$x['row'],'name'=>(string)$x['name'],'why'=>$this->employee_import_message((string)$x['code'],(string)$x['value'])];},$plan['problems'])];
    }

    /** The words of an error or a refused row, translated. */
    private function employee_import_message($code,$value=''){
        $v=(string)$value;
        switch($code){
            // The file
            case 'file': return __('Upload an Excel (.xlsx) or CSV file of 5 MB at most.','workforce-one');
            case 'zip': return __('This server cannot read Excel files. Save the file as CSV and upload it again.','workforce-one');
            case 'empty': return __('The file has no employees to add.','workforce-one');
            case 'columns': return __('The file needs a "Name" column and an "Email" column. Start from the template.','workforce-one');
            case 'column_twice': return sprintf(/* translators: %s: column header */__('The column "%s" is in the file twice. Keep one of them.','workforce-one'),$v);
            case 'too_many': return sprintf(/* translators: %s: number of rows */__('The file has more than %s employees. Split it into smaller files.','workforce-one'),number_format_i18n(AddImportPlan::MAX_ROWS));
            case 'expired': return __('The preview expired. Upload the file again.','workforce-one');
            case 'preview': return __('The preview could not be kept on this site. Upload a smaller file (fewer rows).','workforce-one');
            case 'unfinished': return __('The last file is not finished yet. Go on with it, or close it below, then upload this one.','workforce-one');
            case 'other': return __('Another file was added while this one was being read. Its result is below: look at it, then upload this file again.','workforce-one');
            case 'unsaved': return __('How far the work is could not be kept on this site, so nothing more was added or sent. Wait a little and try again. If it happens again, tell who looks after the site: its database may be full.','workforce-one');
            // The plan
            case 'seat_limit': return __('The plan has no room for everyone left in this file, so no more are added. Archive employees who left, or ask to upgrade the plan.','workforce-one');
            case 'busy': return __('Someone else is adding employees right now. Wait a little, then go on.','workforce-one');
            case 'subscription': return __('Adding employees is paused while the subscription is in limited mode.','workforce-one');
            // A row
            case 'name_missing': return __('The name is missing','workforce-one');
            case 'too_long': return __('The name, email or domain name is too long (190 characters at most)','workforce-one');
            case 'email_missing': return __('The email is missing','workforce-one');
            case 'email_bad': return sprintf(/* translators: %s: what is in the email cell */__('"%s" is not a valid email','workforce-one'),$v);
            case 'email_used': return $v!==''?sprintf(/* translators: %s: employee name */__('%s already has this email','workforce-one'),$v):__('Another employee already has this email','workforce-one');
            case 'email_twice': return sprintf(/* translators: %s: row number */__('The same email as row %s','workforce-one'),$v);
            case 'domain_used': return sprintf(/* translators: %s: employee name */__('%s already has this domain name','workforce-one'),$v);
            case 'domain_archived': return sprintf(/* translators: %s: employee name */__('This domain name belongs to %s, who is archived','workforce-one'),$v);
            case 'domain_twice': return sprintf(/* translators: %s: row number */__('The same domain name as row %s','workforce-one'),$v);
            case 'domain_needed': return sprintf(/* translators: %s: domain name */__('Write a Domain name: "%s", from the email, is taken','workforce-one'),$v);
            case 'domain_taken': return __('Another employee already has this domain name','workforce-one');
            case 'archived': return sprintf(/* translators: %s: employee name */__('%s was in the company and is archived. Make them active again on the Employees page.','workforce-one'),$v);
            case 'title': case 'title_missing': return __('The job title is missing (it is required in Features)','workforce-one');
            case 'title_long': return __('The job title is too long (120 characters at most)','workforce-one');
            case 'department': return __('The department is no longer active','workforce-one');
            case 'department_unknown': return sprintf(/* translators: %s: what is in the department cell */__('No active department is called "%s". Add it on the Departments page first, or correct the name.','workforce-one'),$v);
            case 'department_many': return sprintf(/* translators: %s: what is in the department cell */__('More than one department is called "%s"','workforce-one'),$v);
            case 'shift_unknown': return $v!==''?sprintf(/* translators: %s: what is in the shift cell */__('No active shift is called "%s"','workforce-one'),$v):__('The shift is no longer active','workforce-one');
            case 'shift_many': return sprintf(/* translators: %s: what is in the shift cell */__('More than one shift is called "%s"','workforce-one'),$v);
            case 'attendance_bad': return __('Attendance tracking must be yes or no','workforce-one');
            case 'name_ar_long': return __('The name in Arabic is too long (190 characters at most)','workforce-one');
            case 'bad_gender': return __('Gender must be male or female','workforce-one');
            case 'bad_date': return __('The hiring date must be written as YYYY-MM-DD','workforce-one');
            case 'future_date': return __('The hiring date is in the future','workforce-one');
            case 'manager_unknown': return sprintf(/* translators: %s: what is in the manager cell */__('No manager found for "%s", in the company or in the file','workforce-one'),$v);
            case 'manager_many': return sprintf(/* translators: %s: what is in the manager cell */__('More than one person is called "%s". Write the manager\'s domain name or email.','workforce-one'),$v);
            case 'manager_archived': return sprintf(/* translators: %s: what is in the manager cell */__('The manager "%s" is archived','workforce-one'),$v);
            case 'supervisor': return __('The manager is no longer an active employee','workforce-one');
            case 'manager_self': return __('Nobody can be their own manager','workforce-one');
            case 'manager_loop': return __('The managers go round in a circle: each is under the other','workforce-one');
            case 'manager_row': return sprintf(/* translators: %s: row number */__('The manager is in row %s, which cannot be added. Correct that row first.','workforce-one'),$v);
            // The invitations
            case 'mail': return __('Three invitations in a row could not be sent, so the rest are waiting. Check that the site can send email, then go on.','workforce-one');
            case 'accounts': return __('Employee accounts by invitation was turned off, so the rest of the invitations are waiting.','workforce-one');
            case 'invite_gone': return __('No longer an active employee','workforce-one');
            case 'invite_linked': return __('Has an account already','workforce-one');
            case 'invite_email_exists': return __('The email belongs to a user of the site: link that user on the Employees page','workforce-one');
            case 'invite_mail': return __('The email could not be sent: use "Resend invitation" on the Employees page','workforce-one');
            case 'invite_unsure': return __('The email may not have been sent: look at the account on the Employees page','workforce-one');
            case 'invite_account': return __('The account could not be made: use "Send invitation" on the Employees page','workforce-one');
        }
        return __('The employee could not be saved','workforce-one');
    }
}
