<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Announcements\AnnouncementRules as Rules;
use WorkforceOne\Announcements\Audience;
use WorkforceOne\Announcements\Grants;
use WorkforceOne\Announcements\ReadStats;
use WorkforceOne\Support\Csv;
use WorkforceOne\Support\Download;
use WorkforceOne\Support\Picker;
use WorkforceOne\Support\UploadRules;

/**
 * Company announcements (3.31.205, docs/tasks/announcements.md; mockups docs/mockups/announcements/): the app page (what I was sent,
 * writing one, who has read it), the Dashboard card, the files, the permissions and the switch. Sending and reminders are in
 * trait-announcements-send.php.
 *
 * Off by default (ews_feature_announcements): off, the switch is read from the options WordPress already loaded and nothing else.
 * Who writes: "Announcements: to anyone" or "to their own team" (the people under them in the organization chart), by role or for
 * one named person, on Roles & Permissions. They are not in permission_defs(), so they never open wp-admin.
 * Behaviour: tests/e2e_announcements.py; rules: tests/unit/AnnouncementsTest.php.
 */
trait EWS_Announcements_Trait {

    /** @var array<int,string> user id => all | team | '' */
    private $announce_levels=[];
    /** @var array<int,bool> user id => may change the times of, pause or cancel anyone's */
    private $announce_managers=[];
    /** @var array<int,array{user:int,dept:int,branch:int,name:string}>|null */
    private $announce_people_memo=null;
    /** @var array<int,string> writer's employee id => their profile picture ('' = their initials) */
    private $announce_pictures=[];

    private function announce_store(){ return $this->services()->announcements(); }
    private function announce_query(){ return $this->services()->announcementQuery(); }
    private function announce_folder(){ return 'workforce-one-announcements'; }

    /** On: the switch and its tables, both from the autoloaded options (no query). */
    public function announce_on(){
        $all=wp_load_alloptions();
        // The plan lock too (licensing): this reads the loaded options, past the pre_option filter.
        return !empty($all['ews_feature_announcements']) && !empty($all['ews_announcements_made']) && !$this->license_feature_locked('announcements');
    }

    /* ------------------------------------------------------------------ permissions */

    /** @return array<string,string> */
    public function announce_permission_defs(){
        return ['ews_announce_team'=>'Announcements: to their own team','ews_announce_all'=>'Announcements: to anyone','ews_announce_manage'=>'Announcements: change times, pause or cancel anyone\'s'];
    }

    /** What each role has until someone changes it (the owner's decision 1). @return array<string,list<string>> */
    public function announce_role_defaults(){
        return ['ews_administrator'=>['ews_announce_team','ews_announce_all','ews_announce_manage'],'ews_manager'=>['ews_announce_team']];
    }

    /** Shown on the Roles page only while on; the ticks are kept while off. @return list<string> */
    public function announce_hidden_caps(){
        return $this->announce_on()?[]:array_keys($this->announce_permission_defs());
    }

    /** For a settings page saved while this is off: its saved row stays as it was, and a site that never had one stores nothing. */
    public function announce_keep(array $new,$option,$key){
        if($this->announce_on())return $new;
        $saved=$this->option($option);
        unset($new[$key]);
        if(is_array($saved) && array_key_exists($key,$saved))$new[$key]=$saved[$key];
        return $new;
    }

    /** What this user may write: 'all' (anyone), 'team' (the people under them) or ''. Someone who left has nothing. */
    private function announce_level_of($uid){
        $uid=(int)$uid;
        if(!$uid || !$this->announce_on())return '';
        if(isset($this->announce_levels[$uid]))return $this->announce_levels[$uid];
        if(user_can($uid,'manage_options'))return $this->announce_levels[$uid]='all';
        $emp=$this->people_employee_by_user($uid);
        if(!$emp)return $this->announce_levels[$uid]='';
        $grants=Grants::clean($this->option('ews_announce_grants'));
        return $this->announce_levels[$uid]=Grants::level(user_can($uid,'ews_announce_all'),user_can($uid,'ews_announce_team'),$grants[(int)$emp->id]??'');
    }

    private function announce_level(){ return $this->announce_level_of(get_current_user_id()); }

    /** Whether the current person may change the times of, pause or cancel anyone's (3.31.208). Apart from the level: it lets nobody write. */
    private function announce_manages(){
        $uid=get_current_user_id();
        if(!$uid || !$this->announce_on())return false;
        if(isset($this->announce_managers[$uid]))return $this->announce_managers[$uid];
        if(user_can($uid,'manage_options'))return $this->announce_managers[$uid]=true;
        $emp=$this->people_employee_by_user($uid);
        return $this->announce_managers[$uid]=$emp && (user_can($uid,'ews_announce_manage') || Grants::manages(Grants::clean($this->option('ews_announce_grants'))[(int)$emp->id]??''));
    }

    /** Rules::may() for the current person. */
    private function announce_may($what,$a){
        return Rules::may($what,$this->announce_level(),$this->announce_is_own($a),Rules::state($a,current_time('Y-m-d')),$this->announce_manages());
    }

    public function announce_view_allowed(){
        return $this->announce_on() && ($this->current_employee() || $this->announce_level()!=='' || $this->announce_manages());
    }

    /** Whether the current person wrote it: by their employee record, which stays theirs when their account changes; else by the account. */
    private function announce_is_own($a){
        if(!(int)$a->author_employee_id)return (int)$a->author_user_id===get_current_user_id();
        $emp=$this->current_employee();
        return $emp && (int)$emp->id===(int)$a->author_employee_id;
    }

    /** Its writer's account now (0: they left, or have none). */
    private function announce_author_uid($a){
        return (int)$a->author_employee_id?(int)$this->people_user_id((int)$a->author_employee_id,true):(int)$a->author_user_id;
    }

    /** The employees under this one, whatever the level (the organization chart). @return list<int> */
    private function announce_team_of($employee_id){
        return $employee_id?$this->org_tree()->everyoneUnder((int)$employee_id):[];
    }

    /** Every active employee: their user, department and main branch. @return array<int,array{user:int,dept:int,branch:int,name:string}> */
    private function announce_people(){
        if($this->announce_people_memo!==null)return $this->announce_people_memo;
        $emps=(array)$this->emps();
        $this->ews_v321_employee_locations_prime(array_map(function($e){return (int)$e->id;},$emps));
        $out=[];
        foreach($emps as $e)$out[(int)$e->id]=['user'=>(int)$e->wp_user_id,'dept'=>(int)$e->department_id,'branch'=>$this->branch_main_id((int)$e->id),'name'=>(string)$e->name];
        return $this->announce_people_memo=$out;
    }

    /** The people an announcement goes to if it is sent now. @return array{in:list<int>,no_account:list<int>} */
    private function announce_resolve($a,$scope){
        $me=(int)$a->author_employee_id;
        return Audience::resolve(Audience::clean(json_decode((string)$a->audience,true)),$this->announce_people(),$scope==='all'?null:$this->announce_team_of($me),$me);
    }

    /* ------------------------------------------------------------------ Roles & Permissions: one person */

    /** @return array<string,mixed>|null null while off */
    private function announce_grants_view(){
        if(!$this->announce_on())return null;
        $grants=Grants::clean($this->option('ews_announce_grants'));
        $people=$this->people_by_ids(array_keys($grants));
        $names=$this->people_department_names();$tree=$grants?$this->org_tree():null;
        $rows=[];
        foreach($grants as $id=>$l){
            $p=$people[$id]??null;
            if(!$p)continue;
            $under=$tree->underCount($id);
            $rows[]=['id'=>$id,'name'=>(string)$p->name,'left'=>!(int)($p->active??1),'dept'=>$names[(int)($p->department_id??0)]??'','under'=>$under,'level'=>$l];
        }
        usort($rows,function($a,$b){return strcasecmp($a['name'],$b['name']);});
        $list=[];
        foreach((array)$this->people_active_list() as $e)if(!isset($grants[(int)$e->id]))$list[]=Picker::label((string)$e->name,(int)$e->id);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the message after saving
        return ['rows'=>$rows,'list'=>$list,'bad'=>isset($_GET['announce_bad'])];
    }

    /** Saved with the Roles form, only while on. @param array<string,mixed> $post unslashed @return array<string,string> extra query args */
    private function announce_grants_save(array $post){
        if(!$this->announce_on() || !isset($post['announce_grants_present']))return [];
        $now=Grants::clean($this->option('ews_announce_grants'));
        $add=Picker::parse((string)($post['announce_add']??''));
        $bad=$add<0 || ($add>0 && !$this->people_active_id($add));
        $new=Grants::fromPost($now,$post['announce_grants']??[],$bad?0:$add,sanitize_key((string)($post['announce_add_level']??'')));
        if($new!==$now){
            update_option('ews_announce_grants',$new,true);
            $names=$this->people_names_by_ids(array_keys($new+$now));$t=[];
            foreach($new+$now as $id=>$x)if(($new[$id]??'')!==($now[$id]??''))$t[]=($names[$id]??'#'.$id).': '.($now[$id]??'none').' → '.($new[$id]??'none');
            $this->audit('announce_grant_update','role',0,'Announcements: '.implode('; ',$t));
        }
        return $bad?['announce_bad'=>'1']:[];
    }

    /* ------------------------------------------------------------------ Feature Configuration */

    /** @return array{on:bool,exposed:bool,roles_url:string} */
    private function announce_features_view(){
        $check=get_option('ews_private_files_check');
        return ['on'=>$this->announce_on(),'exposed'=>is_array($check) && ($check['status']??'')==='exposed','roles_url'=>admin_url('admin.php?page=ews31-roles')];
    }

    /** Checked before anything is saved: turning it on makes the tables. @param array<string,mixed> $post @return bool|null */
    private function announce_features_validate(array $post){
        if(!isset($post['announcements_present']))return null;
        $on=!empty($post['announcements_enabled']);
        if($on && !$this->announce_on() && !$this->announce_store()->ensureSchema())$this->features_redirect(['features_error'=>'an_table']);
        return $on;
    }

    private function announce_features_save($on){
        if($on===null || $on===$this->announce_on())return;
        if($on){
            $first=(int)$this->option('ews_announcements_made')<self::$announce_made;
            update_option('ews_announcements_made',self::$announce_made,true);
            update_option('ews_feature_announcements',1,true);
            $this->announce_levels=[];$this->announce_managers=[];
            // The roles' default ticks, once: a tick someone removed later is saved and stays removed.
            if($first)$this->ensure_roles_permissions();
            $this->private_files_dir($this->announce_folder());
            $this->announce_schedule();
        }else{
            update_option('ews_feature_announcements',0,true);
            wp_clear_scheduled_hook('ews_announce_tick');
            wp_unschedule_hook('ews_announce_send');
        }
        $this->audit('announcements_feature_update','settings',0,$on?'enabled':'disabled');
    }

    /* ------------------------------------------------------------------ words */

    /** A link to the announcements page. @param array<string,mixed> $args */
    private function announce_url(array $args=[]){
        return add_query_arg($args,add_query_arg('ews_view','announcements',$this->app_home_url()));
    }

    /** "Today, 09:40", "Yesterday", "Sun 20 Dec". */
    private function announce_when($dt,$time=false){
        $day=substr((string)$dt,0,10);$today=current_time('Y-m-d');$ts=strtotime((string)$dt);
        $hm=date_i18n(get_option('time_format','H:i'),$ts);
        /* translators: %s: a time, e.g. 09:40 */
        if($day===$today)return sprintf(__('Today, %s','workforce-one'),$hm);
        $d=$day===Rules::addDays($today,-1)?__('Yesterday','workforce-one'):date_i18n(substr($day,0,4)===substr($today,0,4)?'D j M':'D j M Y',$ts);
        /* translators: 1: a day, 2: a time */
        return $time?sprintf(__('%1$s, %2$s','workforce-one'),$d,$hm):$d;
    }

    private function announce_day($date){ return date_i18n(substr((string)$date,0,4)===current_time('Y')?'D j M':'D j M Y',strtotime((string)$date.' 12:00:00')); }

    /** Who it is for: "Everyone", "Your team", "Sales, Alexandria and 2 people". @param bool $mine the reader is its writer */
    private function announce_to($a,$mine=false){
        $l=Audience::label(Audience::clean(json_decode((string)$a->audience,true)),$this->people_department_names(),array_map(function($x){return (string)$x->name;},$this->branch_locations()));
        if($l['everyone'])return (string)$a->scope==='all'?__('Everyone','workforce-one'):($mine?__('Your team','workforce-one'):__('Their team','workforce-one'));
        $parts=$l['names'];
        /* translators: %s: number of people */
        if($l['people'])$parts[]=sprintf(_n('%s person','%s people',$l['people'],'workforce-one'),number_format_i18n($l['people']));
        return implode(__(', ','workforce-one'),$parts);
    }

    /** The writers' profile pictures, read together. @param array<int,object> $rows announcements */
    private function announce_pictures_prime(array $rows){
        $ids=[];
        foreach($rows as $a)if((int)$a->author_employee_id && !isset($this->announce_pictures[(int)$a->author_employee_id]))$ids[(int)$a->author_employee_id]=(int)$a->author_employee_id;
        if(!$ids)return;
        $people=$this->people_by_ids(array_values($ids));
        foreach($ids as $id)$this->announce_pictures[$id]=$this->employee_picture_url($people[$id]??null);
    }

    /** What a page shows of one announcement. $own: whether its writer looks at it; null: a reader. @return array<string,mixed> */
    private function announce_view($a,$own=null){
        $day=current_time('Y-m-d');
        // Someone added after the date to confirm by has no date.
        $by=$a->confirm_by && (string)($a->added_why??'')==='new' && substr((string)($a->added_at??''),0,10)>(string)$a->confirm_by?'':(string)$a->confirm_by;
        $to=$this->announce_to($a,$own??true);
        $this->announce_pictures_prime([$a]);
        return ['id'=>(int)$a->id,'title'=>(string)$a->title,'body'=>(string)$a->body,'excerpt'=>Rules::excerpt((string)$a->body),'important'=>(bool)(int)$a->important,
            'by'=>(string)$a->author_name,'job'=>(string)$a->author_title,'initials'=>\WorkforceOne\Employees\ProfileSummary::initials((string)$a->author_name)?:'•','tone'=>((int)$a->author_employee_id)%5,'picture'=>$this->announce_pictures[(int)$a->author_employee_id]??'',
            'to'=>$to,'when'=>$a->sent_at?$this->announce_when($a->sent_at):'','confirm_by'=>$by!==''?$this->announce_day($by):'','late'=>$by!=='' && $by<$day,
            'opened'=>!empty($a->opened_at),'confirmed'=>!empty($a->confirmed_at)?$this->announce_when($a->confirmed_at,true):'',
            'photo_id'=>(int)$a->photo_id,'pdf_id'=>(int)$a->pdf_id,'round'=>(int)$a->round,'version'=>(int)$a->version,'changed'=>(int)$a->round>1,'url'=>$this->announce_url(['ann'=>(int)$a->id])];
    }

    /** @param string|int $id @return string */
    private function announce_file_url($id,$thumb=false){
        return wp_nonce_url(add_query_arg(['action'=>'ews_announce_file','id'=>(int)$id]+($thumb?['t'=>1]:[]),admin_url('admin-post.php')),'ews_announce_file_'.(int)$id);
    }

    /** Each file's name, size and links. @param array<int,array<string,mixed>> $views @return array<int,array<string,mixed>> the same, with photo and pdf */
    private function announce_with_files(array $views){
        $ids=[];
        foreach($views as $v)array_push($ids,$v['photo_id'],$v['pdf_id']);
        $files=array_filter($ids)?$this->announce_store()->files($ids):[];
        foreach($views as $k=>$v){
            foreach(['photo','pdf'] as $w){
                $f=$files[$v[$w.'_id']]??null;
                $views[$k][$w]=$f?['id'=>(int)$f->id,'name'=>(string)$f->orig_name,'size'=>size_format((int)$f->size,(int)$f->size>=1048576?1:0),'url'=>$this->announce_file_url($f->id),'thumb'=>$w==='photo'?$this->announce_file_url($f->id,true):'']:null;
            }
        }
        return $views;
    }

    /** The message after an action (codes only in the address). @return array{type:string,text:string}|null */
    private function announce_notice(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the message after a redirect
        $done=sanitize_key($_GET['ann_done']??'');$err=sanitize_key($_GET['ann_error']??'');$n=absint($_GET['n']??0);$l=absint($_GET['l']??0);
        // phpcs:enable
        /* translators: %s: number of people */
        $people=sprintf(_n('%s person','%s people',$n,'workforce-one'),number_format_i18n($n));
        /* translators: %s: number of people, e.g. "3 people" */
        $away=$l?' '.sprintf(__('%s on leave get it when they are back.','workforce-one'),number_format_i18n($l)):'';
        $ok=['confirmed'=>__('Thank you. Your confirmation is saved.','workforce-one'),
            /* translators: %s: number of people, e.g. "52 people" */
            'sent'=>sprintf(__('Sent to %s.','workforce-one'),$people),
            'planned'=>__('Planned. It will be sent at its time.','workforce-one'),'draft'=>__('Saved as a draft. It will not be sent until you send it.','workforce-one'),
            'edited'=>__('The change is saved.','workforce-one'),
            /* translators: %s: number of people, e.g. "52 people" */
            'asked'=>sprintf(__('The change is saved, and %s are asked again.','workforce-one'),$people),
            'withdrawn'=>__('Withdrawn. It is no longer in anyone\'s list.','workforce-one'),'stopped'=>__('Stopped. It will not be sent.','workforce-one'),'times'=>__('The new times are saved.','workforce-one'),
            'paused'=>__('Paused. Nobody sees it until it is shown again.','workforce-one'),'resumed'=>__('It is back in everyone\'s list.','workforce-one'),
            /* translators: %s: number of people, e.g. "52 people" */
            'asked_later'=>sprintf(__('The change is saved. %s are asked again when it is shown again.','workforce-one'),$people),'deleted'=>__('The draft was deleted.','workforce-one'),
            /* translators: %s: number of people, e.g. "12 people" */
            'reminded'=>sprintf(__('Reminded %s.','workforce-one'),$people).$away];
        if(isset($ok[$done]))return ['type'=>'success','text'=>$ok[$done]];
        return $err!==''?['type'=>'error','text'=>$this->announce_error($err)]:null;
    }

    private function announce_error($code){
        $m=['title'=>__('Write a title.','workforce-one'),'body'=>__('Write the text.','workforce-one'),
            /* translators: 1: letters of the title, 2: letters of the text */
            'long'=>sprintf(__('It is too long: up to %1$s letters for the title and %2$s for the text.','workforce-one'),number_format_i18n(Rules::TITLE_MAX),number_format_i18n(Rules::BODY_MAX)),
            'audience'=>__('Choose who gets it: a department, a branch or a person.','workforce-one'),'nobody'=>__('Nobody would get it: no one you chose is active with an app account.','workforce-one'),
            'date'=>__('A date is missing or not right. Choose it again.','workforce-one'),'send_past'=>__('The time to send it has passed. Choose a later one, or send it now.','workforce-one'),
            'confirm_before_send'=>__('"Confirm by" must be on or after the day it is sent.','workforce-one'),'until_before_confirm'=>__('"Show until" must be on or after today, the day it is sent and "Confirm by".','workforce-one'),
            'new_needs_until'=>__('"New employees too" needs a "Show until" date.','workforce-one'),
            'changed'=>__('It was changed in the meantime. Check it, then try again.','workforce-one'),'text_changed'=>__('The text changed since you opened it. Please read it again, then confirm.','workforce-one'),
            'times_past'=>__('The time to send it has passed. Choose a later one.','workforce-one'),
            'resume_until'=>__('Its last day has passed. Choose a later "Show until" first, then show it again.','workforce-one'),
            'same'=>__('Nothing was changed.','workforce-one'),'reminded'=>__('They were reminded less than a day ago. Try again tomorrow.','workforce-one'),'just_sent'=>__('It was sent less than an hour ago. Give them time, then remind them.','workforce-one'),'nobody_left'=>__('Everyone has read it.','workforce-one'),
            'access'=>__('You do not have permission to perform this action.','workforce-one'),'gone'=>__('This announcement is not available.','workforce-one'),'save'=>__('It could not be saved. Try again.','workforce-one'),
            /* translators: %s: the largest file size, e.g. "10 MB" */
            'files_size'=>sprintf(__('A file is larger than %s. Send a smaller copy.','workforce-one'),size_format($this->private_files_max_bytes())),
            'files_too_big'=>__('The files together were too large to send. Send smaller ones.','workforce-one'),
            'photo_kind'=>__('The photo must be a JPG or PNG.','workforce-one'),'pdf_kind'=>__('The file must be a PDF.','workforce-one'),'files_kind'=>__('Only a photo (JPG or PNG) and a PDF can be attached.','workforce-one'),
            'files_pixels'=>__('The photo is too large to open. Use a smaller one.','workforce-one'),'files_upload'=>__('A file could not be uploaded. Try again.','workforce-one')];
        return $m[$code]??$m['save'];
    }

    /* ------------------------------------------------------------------ the page */

    private function announcements_content(){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show
        $level=$this->announce_level();$manage=$this->announce_manages();$emp=$this->current_employee();
        $id=absint($_GET['ann']??0);$act=sanitize_key($_GET['ann_act']??'');$tab=sanitize_key($_GET['ann_tab']??'');
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        wp_enqueue_style('workforce-one-announcements');wp_enqueue_script('workforce-one-announcements');
        $base=['notice'=>$this->announce_notice(),'level'=>$level,'manage'=>$manage,'post_url'=>admin_url('admin-post.php'),'list_url'=>$this->announce_url(),'sent_url'=>$this->announce_url(['ann_tab'=>'sent']),'new_url'=>$this->announce_url(['ann_act'=>'new'])];
        if($level!=='' || $manage){
            $a=$id?$this->announce_store()->get($id):null;
            $own=$a && $this->announce_is_own($a);
            $st=$a?Rules::state($a,current_time('Y-m-d')):'';
            $may=function($what)use($a){return $a && $this->announce_may($what,$a);};
            if($act==='new' && $level!=='' && (!$id || ($may('plan') && $st!=='planned')))return $this->announce_form_page($base,$a);
            if(($act==='check' || $act==='preview') && $may('plan') && $st!=='stopped')return $this->announce_check_page($base,$a,$act==='preview');
            if($act==='edit' && $may('edit'))return $this->announce_edit_page($base,$a);
            if($act==='reads' && $may('see') && $st!=='draft')return $this->announce_reads_page($base,$a,$own,$st);
            if($tab==='sent')return $this->announce_sent_page($base);
            // A writer opening one they were not sent: its own page.
            if($id && $may('see') && !($emp && $this->announce_query()->one((int)$emp->id,$id)))return $st==='draft'?$this->announce_form_page($base,$a):$this->announce_reads_page($base,$a,$own,$st);
        }
        if(!$emp)return $this->announce_sent_page($base);
        return $this->announce_reader_page($base,$emp,$id);
    }

    /** What I was sent; with one open beside it (over the list on a phone). Opening one is what reads it. */
    private function announce_reader_page(array $base,$emp,$id){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show
        $f=sanitize_key($_GET['ann_f']??'');if(!in_array($f,['unread','important'],true))$f='';
        $page=max(1,absint($_GET['ann_p']??1));
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $q=$this->announce_query();$today=current_time('Y-m-d');$open=null;$gone='';
        if($id){
            $a=$q->one((int)$emp->id,$id);
            $st=$a?Rules::state($a,$today):'';
            if($a)$this->notification_read_about('announcement',$id);   // however it was opened
            if($st==='live'){
                // A browser fetching ahead has not shown it to anyone.
                $purpose=strtolower((string)sanitize_text_field(wp_unslash(($_SERVER['HTTP_SEC_PURPOSE']??'').($_SERVER['HTTP_PURPOSE']??''))));
                if(!$a->opened_at && strpos($purpose,'prefetch')===false)$this->announce_store()->markOpened($id,(int)$emp->id,get_current_user_id(),(int)$a->round,(int)$a->version,current_time('mysql'));
                $open=$this->announce_with_files([$this->announce_view($a)])[0];
            }else $gone=$st==='withdrawn'?__('This announcement was withdrawn.','workforce-one'):($st==='paused'?__('This announcement is paused for now.','workforce-one'):($st==='ended'?__('This announcement has ended.','workforce-one'):$this->announce_error('gone')));
        }
        $per=20;
        $rows=$q->mine((int)$emp->id,$f,$today,$per+1,($page-1)*$per);
        $more=count($rows)>$per;$rows=array_slice($rows,0,$per);
        $waiting=$page===1?$q->waitingFor((int)$emp->id,$today):[];
        $view=function($r){return $this->announce_view($r);};
        $this->announce_pictures_prime(array_merge($waiting,$rows));
        return $this->render_template('app/announcements',$base+['open'=>$open,'gone'=>$gone,'filter'=>$f,'unread'=>$q->unread((int)$emp->id,$today),'waiting'=>array_map($view,$waiting),'rows'=>$this->announce_with_files(array_map($view,$rows)),
            'filters'=>[''=>$this->announce_url(),'unread'=>$this->announce_url(['ann_f'=>'unread']),'important'=>$this->announce_url(['ann_f'=>'important'])],
            'older_url'=>$more?$this->announce_url(array_filter(['ann_f'=>$f,'ann_p'=>$page+1])):'','newer_url'=>$page>1?$this->announce_url(array_filter(['ann_f'=>$f,'ann_p'=>$page>2?$page-1:0])):'']);
    }

    /** The Dashboard: the first important announcement this person has not confirmed ('' while off, or none). */
    private function announcements_home_card(){
        if(!$this->announce_on())return '';
        $emp=$this->current_employee();
        if(!$emp)return '';
        $w=$this->announce_query()->waitingFor((int)$emp->id,current_time('Y-m-d'));
        if(!$w)return '';
        wp_enqueue_style('workforce-one-announcements');
        return $this->render_template('app/announcement-card',['an'=>$this->announce_view($w[0]),'home'=>true,'more'=>count($w)-1,'list_url'=>$this->announce_url()]);
    }

    /** Writing one, or a draft again. */
    private function announce_form_page(array $base,$a){
        $level=$base['level'];$emp=$this->current_employee();$me=$emp?(int)$emp->id:0;
        $within=$level==='all'?null:array_fill_keys($this->announce_team_of($me),true);
        $dept=[];$branch=[];$total=0;$people=[];
        foreach($this->announce_people() as $id=>$p){
            if($id===$me || ($within!==null && !isset($within[$id])))continue;
            $people[$id]=$p['name'];
            if(!$p['user'])continue;
            $total++;
            if($p['dept'])$dept[$p['dept']]=($dept[$p['dept']]??0)+1;
            if($p['branch'])$branch[$p['branch']]=($branch[$p['branch']]??0)+1;
        }
        $names=function(array $n,array $all){$o=[];foreach($all as $id=>$name)if(isset($n[(int)$id]))$o[(int)$id]=['name'=>(string)$name,'n'=>$n[(int)$id]];return $o;};
        $aud=Audience::clean($a?json_decode((string)$a->audience,true):[]);
        $v=$a?$this->announce_with_files([$this->announce_view($a,true)])[0]:null;
        return $this->render_template('app/announcement-form',$base+['a'=>$a,'v'=>$v,'token'=>$a?'':wp_generate_uuid4(),'aud'=>$aud,'total'=>$total,'today'=>current_time('Y-m-d'),'now'=>substr(str_replace(' ','T',current_time('mysql')),0,16),
            'departments'=>$names($dept,$this->people_department_names()),'branches'=>$names($branch,array_map(function($x){return (string)$x->name;},$this->branch_locations())),
            'chosen'=>array_intersect_key($people,array_fill_keys($aud['people'],true)),'people'=>count($people)<=500?$people:[],'pick_url'=>wp_nonce_url(admin_url('admin-post.php?action=ews_announce_pick'),'ews_announce_pick'),
            'job_late'=>($next=wp_next_scheduled('ews_announce_tick'))!==false && $next<time()-1800,'whatsapp'=>$this->whatsapp_on(),'max'=>size_format($this->private_files_max_bytes()),'max_bytes'=>$this->private_files_max_bytes()]);
    }

    /** "Check, then send" (and a planned one, waiting for its time); $preview: as a reader sees it. */
    private function announce_check_page(array $base,$a,$preview){
        $v=$this->announce_with_files([$this->announce_view($a,$preview?null:true)])[0];
        if($preview)return $this->render_template('app/announcement-preview',$base+['an'=>['when'=>$this->announce_when(current_time('mysql'))]+$v,'back_url'=>$this->announce_url(['ann'=>(int)$a->id,'ann_act'=>'new']),'next_url'=>$this->announce_url(['ann'=>(int)$a->id,'ann_act'=>'check'])]);
        $planned=(string)$a->status==='planned';
        $r=$this->announce_resolve($a,$planned?(string)$a->scope:$base['level']);
        $all=$this->announce_people();
        $wa=(int)$a->important?$this->whatsapp_reach(array_map(function($id)use($all){return $all[$id]['user'];},$r['in']),'announcement'):null;
        $send=(string)($a->send_at?:current_time('mysql'));
        // A named person inside a chosen department or branch: said again here, all of it gets it.
        $aud=Audience::clean(json_decode((string)$a->audience,true));$both=['departments'=>[],'branches'=>[]];
        if($aud['mode']==='choose')foreach($aud['people'] as $id){
            if(in_array($all[$id]['dept']??0,$aud['departments'],true))$both['departments'][]=$all[$id]['dept'];
            if(in_array($all[$id]['branch']??0,$aud['branches'],true))$both['branches'][]=$all[$id]['branch'];
        }
        $both=$both['departments'] || $both['branches']?Audience::label(Audience::clean(['mode'=>'choose']+$both),$this->people_department_names(),array_map(function($x){return (string)$x->name;},$this->branch_locations()))['names']:[];
        $remind=(int)$a->important?Rules::reminderAt($a->confirm_by?:null,$send):'';
        return $this->render_template('app/announcement-check',$base+['a'=>$a,'v'=>$v,'n'=>count($r['in']),'wa'=>$wa,'no_account'=>array_map(function($id)use($all){return $all[$id]['name'];},$r['no_account']),
            'send_label'=>$a->send_at?$this->announce_when($a->send_at,true):'','remind'=>$remind!==''?$this->announce_day(substr($remind,0,10)):'','until'=>$a->show_until?$this->announce_day($a->show_until):'','planned'=>$planned,'both'=>implode(__(', ','workforce-one'),$both),'may_times'=>$planned && $this->announce_may('times',$a),'times'=>$this->announce_kept_times((int)$a->id),
            'back_url'=>$planned?$base['sent_url']:$this->announce_url(['ann'=>(int)$a->id,'ann_act'=>'new'])]);
    }

    private function announce_kept_key($id){ return 'ews_ann_edit_'.get_current_user_id().'_'.(int)$id; }

    /** After refused times: what was chosen, and the section open again. @return array<string,string>|null */
    private function announce_kept_times($id){
        $e=sanitize_key($_GET['ann_error']??''); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the message after a refused save
        $kept=$e!==''?get_transient($this->announce_kept_key($id).'_t'):false;
        return is_array($kept)?$kept:($e==='resume_until'?[]:null);
    }

    private function announce_edit_page(array $base,$a){
        $kept=isset($_GET['ann_error'])?get_transient($this->announce_kept_key((int)$a->id)):false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the message after a refused save
        $form=(is_array($kept)?$kept:[])+['title'=>(string)$a->title,'body'=>(string)$a->body,'confirm_by'=>(string)$a->confirm_by,'show_until'=>(string)$a->show_until,'again'=>0];
        $s=ReadStats::summary($this->announce_query()->readers((int)$a->id,(int)$a->round),(bool)(int)$a->important);
        return $this->render_template('app/announcement-edit',$base+['a'=>$a,'form'=>$form,'v'=>$this->announce_with_files([$this->announce_view($a,true)])[0],'done'=>$s['done'],'today'=>current_time('Y-m-d'),'back_url'=>$this->announce_url(['ann'=>(int)$a->id,'ann_act'=>'reads']),
            'max'=>size_format($this->private_files_max_bytes()),'max_bytes'=>$this->private_files_max_bytes()]);
    }

    /** Who has read it, and what its writer can do with it. */
    private function announce_reads_page(array $base,$a,$own,$st){
        $id=(int)$a->id;$imp=(bool)(int)$a->important;
        if($st==='planned' && $own && $base['level']!=='')return $this->announce_check_page($base,$a,false);
        $sent=in_array($st,Rules::SENT,true);
        $rows=$sent?$this->announce_query()->readers($id,(int)$a->round):[];
        $wait=[];
        foreach($rows as $r){$s=ReadStats::of($r,$imp);if(in_array($s,['opened','waiting','no_account'],true)){$r->read=$s;$wait[]=$r;}}
        usort($wait,function($x,$y){return [$x->read==='no_account',$x->read!=='opened']<=>[$y->read==='no_account',$y->read!=='opened'];});
        $until=$wait && $st==='live'?$this->leave_approved_until(array_map(function($r){return (int)$r->employee_id;},$wait),current_time('Y-m-d')):[];
        $names=['wait'=>[],'none'=>[]];
        foreach($wait as $r)$names[$r->read==='no_account'?'none':'wait'][]=['name'=>(string)$r->name,'initials'=>\WorkforceOne\Employees\ProfileSummary::initials((string)$r->name),'tone'=>(int)$r->employee_id%5,'dept'=>(string)$r->department,'state'=>$r->read,
            'picture'=>$this->employee_picture_url($r),'leave'=>isset($until[(int)$r->employee_id])?$this->announce_day($until[(int)$r->employee_id]):''];
        $may=[];foreach(['edit','withdraw','remind','export','times','pause','resume'] as $w)$may[$w]=$this->announce_may($w,$a);
        return $this->render_template('app/announcement-reads',$base+['a'=>$a,'v'=>$this->announce_with_files([$this->announce_view($a,$own)])[0],'st'=>$st,'own'=>$own,'sent_label'=>$a->sent_at?$this->announce_when($a->sent_at,true):($a->send_at?$this->announce_when($a->send_at,true):''),
            'sum'=>ReadStats::summary($rows,$imp),'deps'=>ReadStats::byDepartment($rows,$imp),'wait'=>$names['wait'],'none'=>$names['none'],'may'=>$may,'times'=>$this->announce_kept_times($id),
            'can_remind'=>Rules::canRemind($a->reminded_at?:null,current_time('mysql'),(string)$a->round_at),'just_sent'=>!Rules::canRemind(null,current_time('mysql'),(string)$a->round_at),'reminded'=>$a->reminded_at?$this->announce_when($a->reminded_at,true):'','reason'=>$this->announce_stop_text((string)$a->stop_reason),
            'until'=>$a->show_until?$this->announce_day($a->show_until):'','withdrawn'=>$a->withdrawn_at?$this->announce_when($a->withdrawn_at,true):'','edit_url'=>$this->announce_url(['ann'=>$id,'ann_act'=>'edit']),
            'export_url'=>wp_nonce_url(admin_url('admin-post.php?action=ews_announce_export&ann='.$id),'ews_announce_export_'.$id),'back_url'=>$own?$base['sent_url']:$this->announce_url(['ann_tab'=>'sent','ann_by'=>'all'])]);
    }

    /** Why a planned one was not sent. */
    private function announce_stop_text($why){
        $m=['permission'=>__('Its writer no longer had the permission to send it.','workforce-one'),'left'=>__('Its writer had left.','workforce-one'),'late'=>__('Its time passed more than a day before it could be sent.','workforce-one'),
            'nobody'=>__('Nobody it was for was active with an app account.','workforce-one'),'stopped'=>__('It was stopped before its time.','workforce-one')];
        return $m[$why]??'';
    }

    /** What I wrote (or everyone, for "to anyone" and whoever manages anyone's: someone who does not write has only that). */
    private function announce_sent_page(array $base){
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view: the query values only choose what to show
        $by=($base['level']==='all' || $base['manage']) && ($base['level']==='' || sanitize_key($_GET['ann_by']??'')==='all')?'all':'';
        $page=max(1,absint($_GET['ann_p']??1));$per=20;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $today=current_time('Y-m-d');$emp=$this->current_employee();
        // Someone who may not write any more has no use for a draft of theirs.
        $write=$base['level']!=='';
        $rows=$this->announce_query()->sentList($by==='all',$emp && $write?(int)$emp->id:0,$write?get_current_user_id():-1,$per+1,($page-1)*$per);
        $more=count($rows)>$per;$out=[];
        foreach(array_slice($rows,0,$per) as $a){
            $st=Rules::state($a,$today);$own=$this->announce_is_own($a);
            $out[]=['title'=>(string)$a->title!==''?(string)$a->title:__('(no title)','workforce-one'),'important'=>(bool)(int)$a->important,'st'=>$st,'to'=>$this->announce_to($a,$own),'by'=>$own?'':(string)$a->author_name,'done'=>(int)$a->done,'total'=>(int)$a->total,'percent'=>ReadStats::percent((int)$a->done,(int)$a->total),
                'when'=>$st==='planned'?sprintf(/* translators: %s: day and time */__('Sends %s','workforce-one'),$this->announce_when($a->send_at,true)):($st==='ended'?sprintf(/* translators: %s: a day */__('Ended %s','workforce-one'),$this->announce_day($a->show_until)):$this->announce_when($a->sent_at?:$a->updated_at)),
                'url'=>$this->announce_url(['ann'=>(int)$a->id,'ann_act'=>in_array($st,['draft'],true)?'new':'reads'])];
        }
        $u=['ann_tab'=>'sent']+($by!==''?['ann_by'=>$by]:[]);
        return $this->render_template('app/announcements-sent',$base+['rows'=>$out,'by'=>$by,'all_url'=>$this->announce_url(['ann_tab'=>'sent','ann_by'=>'all']),'reader'=>(bool)$this->current_employee(),
            'older_url'=>$more?$this->announce_url($u+['ann_p'=>$page+1]):'','newer_url'=>$page>1?$this->announce_url($u+($page>2?['ann_p'=>$page-1]:[])):'']);
    }

    /* ------------------------------------------------------------------ actions */

    /** @param array<string,mixed> $args */
    private function announce_back(array $args){ wp_safe_redirect($this->announce_url($args));exit; }

    /** The announcement an action is about, after its nonce, the switch and the permission; anything else goes back with a message. */
    private function announce_guard($action,$may){
        if(!is_user_logged_in())auth_redirect();
        $id=absint($_REQUEST['ann']??0); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked on the next line
        check_admin_referer('ews_announce_'.$action.'_'.$id);
        $any=$this->announce_level()!=='' || $this->announce_manages();
        $a=$any?$this->announce_store()->get($id):null;
        if(!$a || !$this->announce_may($may,$a))$this->announce_back(['ann_error'=>$any?'gone':'access']+($any?['ann_tab'=>'sent']:[]));
        return $a;
    }

    /** A form larger than the server takes arrives with no fields at all. */
    private function announce_too_big(){
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only whether anything arrived
        if(empty($_POST) && intval(wp_unslash($_SERVER['CONTENT_LENGTH']??0))>0 && $this->announce_on())$this->announce_back(['ann_error'=>'files_too_big']+(absint($_GET['ann']??0)?['ann'=>absint($_GET['ann']),'ann_act'=>sanitize_key($_GET['ann_act']??'new')]:['ann_act'=>'new'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- where to go back to
    }

    /**
     * The photo and the PDF sent with a form, checked and moved to the private folder. @return array{rows:array<string,array<string,mixed>>,error:string}
     */
    private function announce_stage_files(){
        $out=[];
        foreach(['photo','pdf'] as $w){
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification.Missing -- the handler checked its nonce; the file is checked in private_files_stage()
            $f=$_FILES['ann_'.$w]??null;
            if(!is_array($f) || is_array($f['name']??[]) || (int)($f['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)continue;
            $r=$this->private_files_stage([['name'=>(string)$f['name'],'tmp_name'=>(string)$f['tmp_name'],'error'=>(int)$f['error'],'size'=>(int)$f['size']]],$this->announce_folder(),1);
            if($r['error']!=='')return ['rows'=>[],'error'=>$r['error']==='files_kind'?$w.'_kind':$r['error']];
            $row=$r['rows'][0];
            if(($w==='pdf')!==((string)$row['kind']==='pdf') || (string)$row['kind']==='heic')return ['rows'=>[],'error'=>$w.'_kind'];
            if($w==='photo')$this->private_files_thumb($this->announce_folder(),$row);
            $out[$w]=$row;
        }
        return ['rows'=>$out,'error'=>''];
    }

    /** The files' rows, inside the caller's transaction. @param array<string,array<string,mixed>> $rows @return array<string,int>|null */
    private function announce_file_rows($id,array $rows){
        $out=[];
        foreach($rows as $w=>$r){
            $n=$this->announce_store()->addFile(['announcement_id'=>(int)$id,'uploaded_by'=>get_current_user_id(),'uploaded_at'=>current_time('mysql')]+$r);
            if(!$n)return null;
            $out[$w.'_id']=$n;
        }
        return $out;
    }

    /** A file no text of the announcement refers to any more is deleted. @param list<int> $ids */
    private function announce_drop_files(array $ids){
        foreach(array_filter(array_map('intval',$ids)) as $id){
            $f=$this->announce_store()->file($id);
            if(!$f || $this->announce_store()->fileUsed($id))continue;
            $this->announce_store()->deleteFile($id);
            if(!UploadRules::validKey((string)$f->file_key))continue;
            $this->private_files_delete($this->announce_folder(),(string)$f->file_key);
            $t=UploadRules::thumbKey((string)$f->file_key);
            if($t!==(string)$f->file_key)$this->private_files_delete($this->announce_folder(),$t);
        }
    }

    /** The writing form: always kept as a draft first (also when something is missing: nothing typed is lost), then checked. */
    public function announce_save_action(){
        if(!is_user_logged_in())auth_redirect();
        $this->announce_too_big();
        check_admin_referer('ews_announce_save');
        $level=$this->announce_level();
        if($level==='')$this->announce_back(['ann_error'=>'access']);
        $post=(array)wp_unslash($_POST);$now=current_time('mysql');$uid=get_current_user_id();$store=$this->announce_store();
        [$f,$error]=Rules::fromPost($post,$level,$now);
        $token=(string)($post['token']??'');$a=null;
        if(absint($post['ann']??0))$a=$store->get(absint($post['ann']));
        elseif(preg_match('/^[a-f0-9-]{36}$/',$token))$a=$store->byToken($token);   // the same form sent twice: the same draft
        else $this->announce_back(['ann_error'=>'save']);
        if(!$a && $token==='')$token=wp_generate_uuid4();   // its draft was deleted meanwhile (a week untouched): the text becomes a new one
        if($a && !(in_array((string)$a->status,['draft','stopped'],true) && $this->announce_is_own($a)))$this->announce_back(['ann_tab'=>'sent','ann_error'=>'changed']);
        $st=$this->announce_stage_files();
        if($st['error']!=='')$error=$st['error'];
        $emp=$this->current_employee();
        $row=['status'=>'draft','stop_reason'=>null,'scope'=>$f['scope'],'audience'=>(string)wp_json_encode($f['audience']),'title'=>mb_substr($f['title'],0,190),'body'=>mb_substr($f['body'],0,15000),'important'=>$f['important'],'confirm_by'=>$f['confirm_by'],
            'show_until'=>$f['show_until'],'new_too'=>$f['new_too'],'send_at'=>$f['send_at'],'updated_at'=>$now,'author_user_id'=>$uid,'author_name'=>$emp?(string)$emp->name:(string)wp_get_current_user()->display_name,'author_title'=>$emp?(string)($emp->job_title??''):'','author_employee_id'=>$emp?(int)$emp->id:0];
        $old=$a?['photo_id'=>(int)$a->photo_id,'pdf_id'=>(int)$a->pdf_id]:[];
        $this->announce_store()->begin();
        if($a)$id=(int)$a->id;
        else{
            $id=$store->insert($row+['submit_token'=>$token,'created_at'=>$now]);
            if(!$id){$this->announce_store()->rollback();$b=$store->byToken($token);$this->announce_back($b && $this->announce_is_own($b)?['ann'=>(int)$b->id,'ann_act'=>'check']:['ann_error'=>'save']);}
        }
        $files=$this->announce_file_rows($id,$st['rows']);
        foreach(['photo','pdf'] as $w)if(!isset($st['rows'][$w]) && !empty($post['remove_'.$w]))$files=$files===null?null:$files+[$w.'_id'=>null];
        $ok=$files!==null && ($a?$store->save($id,(int)$a->rev,$files+$row,['draft','stopped']):(!$files || $store->save($id,1,$files,['draft'])));
        if(!$ok || !$this->announce_store()->commit()){$this->announce_store()->rollback();$this->announce_back($a?['ann'=>$id,'ann_act'=>'new','ann_error'=>'changed']:['ann_error'=>'save']);}
        $this->private_files_keep(array_values($st['rows']));
        $this->announce_drop_files(array_values(array_intersect_key($old,$files)));
        if($error!=='')$this->announce_back(['ann'=>$id,'ann_act'=>'new','ann_error'=>$error]);
        $go=sanitize_key((string)($post['go']??'next'));
        $this->announce_back($go==='draft'?['ann_tab'=>'sent','ann_done'=>'draft']:['ann'=>$id,'ann_act'=>$go==='preview'?'preview':'check']);
    }

    /** The send button of "Check, then send": now, or planned for its time. */
    public function announce_send_action(){
        $a=$this->announce_guard('send','plan');$id=(int)$a->id;$rev=absint($_POST['rev']??0); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- announce_guard()
        // A second press arrives after the first: it is planned already.
        if((string)$a->status!=='draft')$this->announce_back(['ann'=>$id,'ann_act'=>(string)$a->status==='stopped'?'new':'reads']);
        $level=$this->announce_level();$now=current_time('mysql');
        $e=trim((string)$a->title)===''?'title':(trim((string)$a->body)===''?'body':(mb_strlen((string)$a->title)>Rules::TITLE_MAX || mb_strlen((string)$a->body)>Rules::BODY_MAX?'long':(!Audience::chosen(Audience::clean(json_decode((string)$a->audience,true)))?'audience':'')));
        if($e==='' && $a->send_at && (string)$a->send_at<=$now)$e='send_past';
        if($e==='')$e=Rules::datesError(['confirm_by'=>$a->confirm_by?:null,'show_until'=>$a->show_until?:null,'new_too'=>(int)$a->new_too],(string)($a->send_at?:$now));
        if($e!=='')$this->announce_back(['ann'=>$id,'ann_act'=>'new','ann_error'=>$e]);
        if($rev!==(int)$a->rev)$this->announce_back(['ann'=>$id,'ann_act'=>'check','ann_error'=>'changed']);
        if($a->send_at){
            if(!$this->announce_resolve($a,$level)['in'])$this->announce_back(['ann'=>$id,'ann_act'=>'new','ann_error'=>'nobody']);
            if(!$this->announce_store()->save($id,$rev,['status'=>'planned','scope'=>$level,'updated_at'=>$now],['draft']))$this->announce_back(['ann'=>$id,'ann_act'=>'check','ann_error'=>'changed']);
            $this->audit('announcement_planned','announcement',$id,'for '.$a->send_at);
            $this->announce_back(['ann_tab'=>'sent','ann_done'=>'planned']);
        }
        [$e,$n]=$this->announce_send_now($a,$level,'draft');
        if($e==='changed')$this->announce_back(['ann'=>$id,'ann_act'=>'reads']);
        if($e!=='')$this->announce_back(['ann'=>$id,'ann_act'=>'new','ann_error'=>$e]);
        $this->announce_dispatch(time()+10,1);   // the first 50 now, so it works on a site where WP-Cron does not run
        $this->announce_back(['ann'=>$id,'ann_act'=>'reads','ann_done'=>'sent','n'=>$n]);
    }

    /** Changing a sent one; "ask again" starts a new round (the earlier confirmations stay in the record). */
    public function announce_edit_action(){
        $this->announce_too_big();
        $a=$this->announce_guard('edit','edit');$id=(int)$a->id;
        $post=(array)wp_unslash($_POST);$again=!empty($post['again']);$now=current_time('mysql'); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- announce_guard()
        $back=['ann'=>$id,'ann_act'=>'edit'];
        // Refused, the form comes back with what was typed (review 3).
        $kept=$this->announce_kept_key($id);
        set_transient($kept,['title'=>mb_substr((string)($post['title']??''),0,300),'body'=>mb_substr((string)($post['body']??''),0,15000),'confirm_by'=>(string)($post['confirm_by']??''),'show_until'=>(string)($post['show_until']??''),'again'=>$again?1:0],10*MINUTE_IN_SECONDS);
        [$f,$e]=Rules::editFromPost($post,$a,$again,$now);
        if($e!=='')$this->announce_back($back+['ann_error'=>$e]);
        if(absint($post['rev']??0)!==(int)$a->rev)$this->announce_back($back+['ann_error'=>'changed']);
        $st=$this->announce_stage_files();
        if($st['error']!=='')$this->announce_back($back+['ann_error'=>$st['error']]);
        $gone=[];
        foreach(['photo','pdf'] as $w)if(!isset($st['rows'][$w]) && !empty($post['remove_'.$w]) && $a->{$w.'_id'})$gone[$w.'_id']=null;
        $text=$f['title']!==(string)$a->title || $f['body']!==(string)$a->body || $st['rows'] || $gone;
        $dates=$f['confirm_by']!==($a->confirm_by?:null) || $f['show_until']!==($a->show_until?:null);
        if(!$text && !$dates && !$again)$this->announce_back($back+['ann_error'=>'same']);
        $store=$this->announce_store();$n=0;
        $this->announce_store()->begin();
        $files=$this->announce_file_rows($id,$st['rows']);
        $ver=(int)$a->version+($text||$again?1:0);$round=(int)$a->round+($again?1:0);
        $set=($files??[])+$gone+$f+['version'=>$ver,'round'=>$round,'updated_at'=>$now]+($again?['round_at'=>$now,'reminded_at'=>null]:[]);
        if($f['confirm_by']!==($a->confirm_by?:null))$set['auto_round']=$round-1;   // a new date has its own reminder
        $ok=$files!==null && $store->save($id,(int)$a->rev,$set,[(string)$a->status]);   // sent, or paused: it stays so
        if($ok && $ver>(int)$a->version)$ok=$store->addVersion(['announcement_id'=>$id,'version'=>$ver,'round'=>$round,'title'=>$f['title'],'body'=>$f['body'],'photo_id'=>array_key_exists('photo_id',$set)?$set['photo_id']:$a->photo_id,
            'pdf_id'=>array_key_exists('pdf_id',$set)?$set['pdf_id']:$a->pdf_id,'edited_by'=>get_current_user_id(),'created_at'=>$now]);
        if($ok && $again){$ids=$this->announce_query()->activeIds($id);$n=count($ids);$store->queue($id,'again',$ids,$now);}
        if(!$ok || !$this->announce_store()->commit()){$this->announce_store()->rollback();$this->announce_back($back+['ann_error'=>'changed']);}
        $this->private_files_keep(array_values($st['rows']));
        delete_transient($kept);
        $this->audit('announcement_edited','announcement',$id,'version '.$ver.($again?', asked again':''));
        if($again)$this->announce_dispatch(time()+10,1);
        $this->announce_back(['ann'=>$id,'ann_act'=>'reads','ann_done'=>$again?((string)$a->status==='paused'?'asked_later':'asked'):'edited']+($again?['n'=>$n]:[]));
    }

    /** A sent one leaves every list; a planned one goes back to a draft (its writer) or is stopped (someone else). */
    public function announce_withdraw_action(){
        $a=$this->announce_guard('withdraw','withdraw');$id=(int)$a->id;$now=current_time('mysql');$own=$this->announce_is_own($a);$store=$this->announce_store();
        $draft=$own && $this->announce_level()!=='';   // back to a draft only for a writer who may still send it
        // The page they pressed it on: a planned one sent since is not withdrawn by "Stop" (review 1).
        if(sanitize_key($_POST['was']??'')!==(string)$a->status)$this->announce_back(['ann'=>$id,'ann_act'=>'reads','ann_error'=>'changed']); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- announce_guard()
        if((string)$a->status==='planned'){
            if(!$store->save($id,(int)$a->rev,($draft?['status'=>'draft']:['status'=>'stopped','stop_reason'=>'stopped'])+['updated_at'=>$now],['planned']))$this->announce_back(['ann_tab'=>'sent','ann_error'=>'changed']);
            $this->audit('announcement_stopped','announcement',$id,$draft?'back to a draft':($own?'stopped':'stopped by another writer'));
            if(!$own)$this->announce_tell_writer($a,'stopped');
            $this->announce_back($draft?['ann'=>$id,'ann_act'=>'new','ann_done'=>'stopped']:['ann_tab'=>'sent','ann_by'=>'all','ann_done'=>'stopped']);
        }
        if(!$store->save($id,(int)$a->rev,['status'=>'withdrawn','withdrawn_at'=>$now,'withdrawn_by'=>get_current_user_id(),'updated_at'=>$now],['sent','paused']))$this->announce_back(['ann'=>$id,'ann_act'=>'reads','ann_error'=>'changed']);
        $store->clearOutbox($id);
        $this->announce_whatsapp_waiting($id,'drop','ann_withdrawn');
        $this->audit('announcement_withdrawn','announcement',$id,$own?'':'withdrawn by another writer');
        if(!$own)$this->announce_tell_writer($a,'withdrawn');
        $this->announce_back(['ann'=>$id,'ann_act'=>'reads','ann_done'=>'withdrawn']);
    }

    /** Its times only, whoever wrote it: when a planned one is sent, "Confirm by", "Show until" (3.31.208, docs/tasks/announcements-manage.md). */
    public function announce_times_action(){
        $a=$this->announce_guard('times','times');$id=(int)$a->id;$now=current_time('mysql');$back=['ann'=>$id,'ann_act'=>'reads'];
        $post=(array)wp_unslash($_POST); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- announce_guard()
        if(absint($post['rev']??0)!==(int)$a->rev)$this->announce_back($back+['ann_error'=>'changed']);
        [$f,$e]=Rules::timesFromPost($post,$a,$now);
        $kept=$this->announce_kept_key($id).'_t';
        if($e!==''){
            // The page comes back with what was chosen.
            set_transient($kept,array_map(function($k)use($post){return mb_substr(is_string($post[$k]??'')?(string)($post[$k]??''):'',0,30);},['send_at'=>'send_at','confirm_by'=>'confirm_by','show_until'=>'show_until']),10*MINUTE_IN_SECONDS);
            $this->announce_back($back+['ann_error'=>$e==='send_past'?'times_past':$e]);
        }
        delete_transient($kept);
        $t=[];
        foreach($f as $k=>$v)if($v!==($a->$k?:null))$t[]=$k.' '.($a->$k?:'none').' → '.($v?:'none');
        if(!$t)$this->announce_back($back+['ann_error'=>'same']);
        $set=$f+['updated_at'=>$now];
        if((string)$a->status!=='planned' && $f['confirm_by']!==($a->confirm_by?:null))$set['auto_round']=(int)$a->round-1;   // a new date has its own reminder
        if(!$this->announce_store()->save($id,(int)$a->rev,$set,[(string)$a->status]))$this->announce_back($back+['ann_error'=>'changed']);
        $this->audit('announcement_times','announcement',$id,implode('; ',$t));
        if(!$this->announce_is_own($a))$this->announce_tell_writer((object)($f+(array)$a),'times');
        $this->announce_back($back+['ann_done'=>'times']);
    }

    /** Its WhatsApp lines still in the queue (a daily limit or quiet hours can keep them for days): hold | release | drop. */
    private function announce_whatsapp_waiting($id,$what,$reason=''){
        if($this->option('ews_whatsapp_tables'))$this->whatsapp_requeue($this->notification_ids_about('announcement',$id),$what,$reason);
    }

    /** Out of everyone's list for now. withdrawn_at and withdrawn_by say when and who, as for a withdrawn one; its waiting notifications wait. */
    public function announce_pause_action(){
        $a=$this->announce_guard('pause','times');$id=(int)$a->id;$now=current_time('mysql');$back=['ann'=>$id,'ann_act'=>'reads'];
        if(!$this->announce_may('pause',$a) || !$this->announce_store()->save($id,(int)$a->rev,['status'=>'paused','withdrawn_at'=>$now,'withdrawn_by'=>get_current_user_id(),'updated_at'=>$now],['sent']))$this->announce_back($back+['ann_error'=>'changed']);
        $this->announce_whatsapp_waiting($id,'hold','ann_paused');
        $this->audit('announcement_paused','announcement',$id,'');
        if(!$this->announce_is_own($a))$this->announce_tell_writer($a,'paused');
        $this->announce_back($back+['ann_done'=>'paused']);
    }

    /** Back as it was. Nobody is told again; whoever its first notification had not reached yet gets it now. */
    public function announce_resume_action(){
        $a=$this->announce_guard('resume','times');$id=(int)$a->id;$now=current_time('mysql');$back=['ann'=>$id,'ann_act'=>'reads'];
        if(!$this->announce_may('resume',$a))$this->announce_back($back+['ann_error'=>'changed']);
        if($a->show_until && (string)$a->show_until<substr($now,0,10))$this->announce_back($back+['ann_error'=>'resume_until']);
        if(!$this->announce_store()->save($id,(int)$a->rev,['status'=>'sent','withdrawn_at'=>null,'withdrawn_by'=>null,'updated_at'=>$now],['paused']))$this->announce_back($back+['ann_error'=>'changed']);
        $this->announce_store()->clearReminders($id);   // a reminder asked for before the pause is not sent after it
        $this->announce_whatsapp_waiting($id,'release');
        $this->audit('announcement_resumed','announcement',$id,'');
        if(!$this->announce_is_own($a))$this->announce_tell_writer($a,'resumed');
        $this->announce_dispatch(time()+10,1);
        $this->announce_back($back+['ann_done'=>'resumed']);
    }

    /** One that was never sent, thrown away with its files. */
    public function announce_discard_action(){
        $a=$this->announce_guard('discard','plan');$id=(int)$a->id;
        if(!$this->announce_store()->deleteDraft($id))$this->announce_back(['ann_tab'=>'sent','ann_error'=>'changed']);
        $this->announce_drop_files([(int)$a->photo_id,(int)$a->pdf_id]);
        $this->audit('announcement_draft_deleted','announcement',$id,'');
        $this->announce_back(['ann_tab'=>'sent','ann_done'=>'deleted']);
    }

    /** "Remind them": once in 20 hours; someone on leave gets it when they are back. */
    public function announce_remind_action(){
        $a=$this->announce_guard('remind','remind');$id=(int)$a->id;$now=current_time('mysql');$back=['ann'=>$id,'ann_act'=>'reads'];
        $ids=array_map(function($r){return (int)$r->employee_id;},$this->announce_query()->notDone($id,(int)$a->round,(bool)(int)$a->important));
        if(!$ids)$this->announce_back($back+['ann_error'=>'nobody_left']);
        if(!Rules::canRemind(null,$now,(string)$a->round_at))$this->announce_back($back+['ann_error'=>'just_sent']);
        if(!$this->announce_store()->claimRemind($id,gmdate('Y-m-d H:i:s',strtotime($now.' UTC')-Rules::REMIND_HOURS*3600),$now,get_current_user_id()))$this->announce_back($back+['ann_error'=>'reminded']);
        $n=$this->announce_store()->queue($id,'remind',$ids,$now);
        $away=min($n,count($this->leave_approved_until($ids,substr($now,0,10))));
        $this->audit('announcement_reminded','announcement',$id,$n.' people');
        $this->announce_dispatch(time()+10,1);
        $this->announce_back($back+['ann_done'=>'reminded','n'=>$n-$away,'l'=>$away]);
    }

    /** "I have read and understood it": of the text on the page, never of one changed meanwhile. */
    public function announce_confirm_action(){
        if(!is_user_logged_in())auth_redirect();
        $id=absint($_POST['ann']??0);
        check_admin_referer('ews_announce_confirm_'.$id);
        $emp=$this->announce_on()?$this->current_employee():null;
        $a=$emp?$this->announce_query()->one((int)$emp->id,$id):null;
        if(!$a || Rules::state($a,current_time('Y-m-d'))!=='live' || !(int)$a->important)$this->announce_back(['ann'=>$id]);
        if(!$this->announce_store()->confirm($id,(int)$emp->id,get_current_user_id(),absint($_POST['round']??0),absint($_POST['version']??0),current_time('mysql')))$this->announce_back(['ann'=>$id,'ann_error'=>'text_changed']);
        $this->announce_back(['ann'=>$id,'ann_done'=>'confirmed']);
    }

    /** A photo or PDF: its readers while it is shown, and whoever may see who read it. */
    public function announce_file_action(){
        if(!is_user_logged_in())auth_redirect();
        $id=absint($_GET['id']??0);
        check_admin_referer('ews_announce_file_'.$id);
        $nf=function(){wp_die(esc_html__('File not found.','workforce-one'),'',['response'=>404]);};
        if(!$this->announce_on())$nf();
        $f=$this->announce_store()->file($id);
        $a=$f?$this->announce_store()->get((int)$f->announcement_id):null;
        if(!$a)$nf();
        $today=current_time('Y-m-d');$emp=$this->current_employee();
        $ok=$this->announce_may('see',$a);
        if(!$ok && $emp && in_array($id,[(int)$a->photo_id,(int)$a->pdf_id],true)){$o=$this->announce_query()->one((int)$emp->id,(int)$a->id);$ok=$o && Rules::state($o,$today)==='live';}
        $key=(string)$f->file_key;$kind=(string)$f->kind;
        if(!$ok || !UploadRules::validKey($key) || !isset(UploadRules::KINDS[$kind]))$nf();
        $path=$this->private_files_path($this->announce_folder(),$key);
        if(!empty($_GET['t']) && UploadRules::isImage($kind)){$t=$this->private_files_path($this->announce_folder(),UploadRules::thumbKey($key));if(is_readable($t))$path=$t;}
        if(!is_readable($path))$nf();
        Download::privateFile((string)file_get_contents($path),UploadRules::contentType($kind),'announcement-'.(int)$a->id.'.'.UploadRules::extension($kind),true,(string)$f->orig_name); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        exit;
    }

    /** The people the form's search and live count work on: only those this writer may choose. */
    public function announce_pick_action(){
        if(!is_user_logged_in())auth_redirect();
        check_admin_referer('ews_announce_pick');
        $level=$this->announce_level();
        if($level==='')wp_send_json_error([],403);
        $emp=$this->current_employee();$me=$emp?(int)$emp->id:0;
        $within=$level==='all'?null:array_fill_keys($this->announce_team_of($me),true);
        $out=[];
        foreach($this->announce_people() as $id=>$p)if($id!==$me && ($within===null || isset($within[$id])))$out[]=[$id,$p['name'],$p['dept'],$p['branch'],$p['user']?1:0];
        nocache_headers();
        wp_send_json_success($out);
    }

    /** Who read it and when, every round. */
    public function announce_export_action(){
        $a=$this->announce_guard('export','export');$id=(int)$a->id;$imp=(bool)(int)$a->important;
        $rows=$this->announce_query()->readers($id,(int)$a->round);
        $past=[];
        foreach($this->announce_query()->allReads($id) as $r)if((int)$r->round!==(int)$a->round)$past[(int)$r->employee_id][]=$r;
        $label=['done'=>$imp?__('Confirmed','workforce-one'):__('Read','workforce-one'),'opened'=>__('Opened, not confirmed','workforce-one'),'waiting'=>__('Not opened','workforce-one'),'no_account'=>__('No app account','workforce-one'),'left'=>__('Left','workforce-one')];
        $h=fopen('php://temp','w+'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- memory only
        $put=function(array $r)use($h){fputcsv($h,Csv::row($r),',','"','\\');};
        $put([(string)$a->title]);
        $put([__('Name','workforce-one'),__('Employee ID','workforce-one'),__('Department','workforce-one'),__('Status','workforce-one'),__('Opened','workforce-one'),__('Confirmed','workforce-one'),__('Asked','workforce-one')]);
        foreach($rows as $r){
            $put([$r->name,$r->domain_name,$r->department,$label[ReadStats::of($r,$imp)],(string)$r->opened_at,(string)$r->confirmed_at,(int)$a->round]);
            foreach($past[(int)$r->employee_id]??[] as $x)$put([$r->name,$r->domain_name,$r->department,$x->confirmed_at?__('Confirmed an earlier text','workforce-one'):__('Opened an earlier text','workforce-one'),(string)$x->opened_at,(string)$x->confirmed_at,(int)$x->round]);
        }
        rewind($h);$body="\xEF\xBB\xBF".stream_get_contents($h);
        fclose($h); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        $this->audit('announcement_exported','announcement',$id,count($rows).' people');
        Download::send($body,'text/csv; charset=utf-8','announcement-'.$id.'.csv');
        exit;
    }
}
