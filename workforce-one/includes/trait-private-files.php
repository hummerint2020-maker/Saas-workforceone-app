<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Support\UploadRules;

/**
 * Private files: correction photos, task comment files, daily workers' photos (3.31.91).
 *
 * Every file is served through an action that checks access; none is linked directly. By default the
 * folders are in uploads (so site backups keep them) with .htaccess / web.config rules that refuse a
 * direct link and a random 32-character file name. Nginx ignores .htaccess, so on Nginx a file whose
 * name leaked could be opened directly. Two things cover that:
 *  - define('WFO_PRIVATE_DIR', '/path/outside/the/web/root') in wp-config.php (or the wfo_private_dir
 *    filter): new files are stored there; files saved before are still read from uploads;
 *  - a check, once a week when an administrator opens a Workforce One page (or on "Check again"),
 *    asks the site for a test file by its direct link. When it opens, a warning says how to fix it.
 * Behaviour: tests/e2e_private_files.py.
 */
trait EWS_Private_Files_Trait {

    /** @var array<string,array{0:string,1:bool}> files moved in by this request: key => [folder, saved with a committed row] */
    private $private_files_staged = [];

    /** The base folder set for private files ('' = uploads). */
    private function private_files_base(){
        $base=defined('WFO_PRIVATE_DIR')?(string)WFO_PRIVATE_DIR:'';
        $base=(string)apply_filters('wfo_private_dir',$base);
        $base=$base!==''?untrailingslashit(wp_normalize_path($base)):'';
        // One folder per site on a network, so a site's cleanup and uninstall cannot reach another's files; a single site and the main site keep the path (3.31.147).
        $multisite=is_multisite();
        return \WorkforceOne\Support\SiteScope::privateBase($base,$multisite,$multisite&&is_main_site(),$multisite?(int)get_current_blog_id():0);
    }

    /** The uploads folder used before 3.31.91 (and by default). */
    private function private_files_legacy_dir($folder){
        return trailingslashit(wp_normalize_path(wp_upload_dir()['basedir'])).$folder;
    }

    /** Where new files of this kind are stored (created, with its protective files, the first time). */
    private function private_files_dir($folder){
        $base=$this->private_files_base();
        $dir=$base!==''?$base.'/'.$folder:$this->private_files_legacy_dir($folder);
        if(!is_dir($dir)){
            wp_mkdir_p($dir);
            // Refused by URL on Apache and IIS; every file goes through an action that checks access.
            @file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n"); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
            @file_put_contents($dir.'/index.php',"<?php\n// Silence is golden.\n"); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
            @file_put_contents($dir.'/web.config','<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>'); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        }
        return $dir;
    }

    /** A stored file: where it is (the new folder, else the uploads one it was saved in before). */
    private function private_files_path($folder,$key){
        $path=$this->private_files_dir($folder).'/'.$key;
        if(is_file($path) || $this->private_files_base()==='')return $path;
        $old=$this->private_files_legacy_dir($folder).'/'.$key;
        return is_file($old)?$old:$path;
    }

    /** Removes a stored file wherever it is. */
    private function private_files_delete($folder,$key){
        foreach(array_unique([$this->private_files_dir($folder).'/'.$key,$this->private_files_legacy_dir($folder).'/'.$key]) as $p){
            if(is_file($p))wp_delete_file($p);
        }
    }

    /**
     * With WFO_PRIVATE_DIR set, moves the files saved in uploads before into it (on the weekly check and
     * on "Check again"), so none is left where a direct link could open it.
     * @return int files moved
     */
    private function private_files_move_legacy(){
        if($this->private_files_base()==='')return 0;
        $n=0;
        foreach(['workforce-one-corrections','workforce-one-tasks','workforce-one-daily-workers','workforce-one-face-photos','workforce-one-letters','workforce-one-leave-files','workforce-one-announcements'] as $folder){
            $old=$this->private_files_legacy_dir($folder);
            if(!is_dir($old) || is_link($old))continue;
            $new=$this->private_files_dir($folder);
            foreach((array)scandir($old) as $name){
                if(!preg_match('/^[A-Za-z0-9]{32}(_t)?\.[a-z]{2,5}$/',(string)$name))continue;
                if(!is_file($new.'/'.$name) && @rename($old.'/'.$name,$new.'/'.$name))$n++; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename
            }
        }
        return $n;
    }

    /**
     * Can a private file be opened by its direct link? Puts a test file in the folder where new files
     * go and asks the site for it.
     * @return array{at:int,status:string,where:string} status: exposed | protected | outside | unknown
     */
    private function private_files_check(){
        $base=$this->private_files_base();
        $moved=$this->private_files_move_legacy();
        if($moved)$this->audit('private_files_moved','settings',0,$moved.' private file(s) moved to WFO_PRIVATE_DIR');
        $dir=$this->private_files_dir('workforce-one-corrections');
        $root=trailingslashit(wp_normalize_path(ABSPATH));
        $up=wp_upload_dir();
        $updir=trailingslashit(wp_normalize_path($up['basedir']));
        if(strpos(trailingslashit($dir),$updir)===0)$url=trailingslashit($up['baseurl']).substr(trailingslashit($dir),strlen($updir));
        elseif(strpos(trailingslashit($dir),$root)===0)$url=site_url('/'.substr(trailingslashit($dir),strlen($root)));
        else $url='';
        $out=['at'=>time(),'status'=>'outside','where'=>$base!==''?'custom':'uploads'];
        if($url!==''){
            $token=wp_generate_password(24,false);
            $name='wfo-check-'.wp_generate_password(16,false).'.txt';
            if(@file_put_contents($dir.'/'.$name,$token)===false){ // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
                $out['status']='unknown';
            }else{
                $r=wp_remote_get(trailingslashit($url).$name,['timeout'=>4,'redirection'=>0,'sslverify'=>false]);
                wp_delete_file($dir.'/'.$name);
                if(is_wp_error($r))$out['status']='unknown';
                else $out['status']=((int)wp_remote_retrieve_response_code($r)===200 && trim((string)wp_remote_retrieve_body($r))===$token)?'exposed':'protected';
            }
        }
        // No answer (a busy or single-process server, a firewall): an earlier warning stays.
        $last=get_option('ews_private_files_check');
        if($out['status']==='unknown' && is_array($last) && ($last['status']??'')==='exposed' && ($last['where']??'')===$out['where'])$out['status']='exposed';
        update_option('ews_private_files_check',$out,false);
        return $out;
    }

    /** Once a week, when an administrator opens a Workforce One page. */
    public function private_files_maybe_check(){
        if(!current_user_can('manage_options'))return;
        $page=sanitize_key($_GET['page']??''); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which page is open
        if(strpos($page,'ews31')!==0)return;
        $last=get_option('ews_private_files_check');
        if(is_array($last) && time()-(int)($last['at']??0)<7*DAY_IN_SECONDS)return;
        $this->private_files_check();
    }

    /** "Check again" on the warning. */
    public function private_files_check_now(){
        if(!current_user_can('manage_options'))wp_die(esc_html__('Access denied','workforce-one'));
        check_admin_referer('ews_private_files_check');
        $r=$this->private_files_check();
        wp_safe_redirect(add_query_arg('wfo_files_checked',$r['status'],wp_get_referer()?:admin_url('admin.php?page=ews31')));
        exit;
    }

    /** The warning on Workforce One pages while private files open by direct link. */
    public function private_files_notice(){
        if(!current_user_can('manage_options'))return;
        $page=sanitize_key($_GET['page']??''); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which page is open
        if(strpos($page,'ews31')!==0)return;
        $last=get_option('ews_private_files_check');
        $checked=sanitize_key($_GET['wfo_files_checked']??''); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- message after the check
        if($checked==='unknown'){
            echo '<div class="notice notice-warning is-dismissible" data-private-files-unknown><p>'.esc_html__('Private files could not be checked: the site did not answer. Try again later.','workforce-one').'</p></div>';
            return;
        }
        if($checked!=='' && $checked!=='exposed'){
            echo '<div class="notice notice-success is-dismissible" data-private-files-ok><p>'.esc_html__('Private files checked: they cannot be opened by a direct link.','workforce-one').'</p></div>';
            return;
        }
        if(!is_array($last) || ($last['status']??'')!=='exposed')return;
        $again=wp_nonce_url(admin_url('admin-post.php?action=ews_private_files_check'),'ews_private_files_check');
        $rule=\WorkforceOne\Support\SiteScope::nginxRule(is_multisite()); // a network's other sites have their folders under uploads/sites/{id}/ (3.31.147)
        echo '<div class="notice notice-error" data-private-files-exposed><p><strong>'.esc_html__('Private files can be opened by a direct link on this server.','workforce-one').'</strong> '
            .esc_html__('Correction photos, task files, daily workers\' photos, Face Sign In photos, HR letters and leave attachments are protected by .htaccess, which this server ignores (Nginx, for example). Anyone with a file\'s link could open it.','workforce-one').'</p><p>'
            .esc_html__('Fix it in one of two ways, then press "Check again":','workforce-one').'</p><ol><li>'
            .esc_html__('Ask your host to add this rule to the site\'s Nginx configuration:','workforce-one').' <code>'.esc_html($rule).'</code></li><li>'
            /* translators: %s: the line to add */
            .sprintf(esc_html__('Or keep new files outside the website folder: add %s to wp-config.php (a folder the web server does not publish; include it in your backups).','workforce-one'),'<code>define(\'WFO_PRIVATE_DIR\', \'/home/…/workforce-one-private\');</code>')
            .'</li></ol><p><a class="button" href="'.esc_url($again).'">'.esc_html__('Check again','workforce-one').'</a></p></div>';
    }

    /* ------------------------------------------------------------------ uploads (from leave attachments, 3.31.205) */

    /** The most one file can be on this server: 10 MB, or less when the host allows less. */
    private function private_files_max_bytes(){
        $m=UploadRules::MAX_BYTES;
        foreach(['upload_max_filesize','post_max_size'] as $k){$v=wp_convert_hr_to_bytes((string)ini_get($k));if($v>0)$m=min($m,$v);}
        return $m;
    }

    /**
     * Checks each posted file and moves it to the private folder: the kind from its own bytes, the size, a photo's pixels; a photo
     * is turned upright, made at most 2400 px and saved again without its EXIF (the place it was taken); a HEIC is turned into a
     * JPEG when the server can. Any bad file refuses them all. Files not saved with a committed request are deleted when the
     * request ends (private_files_cleanup()).
     * @param list<array<string,mixed>> $files
     * @return array{rows:list<array<string,mixed>>,error:string}
     */
    private function private_files_stage(array $files,$folder,$max_files){
        if(count($files)>$max_files)return ['rows'=>[],'error'=>'files_count'];
        $max=$this->private_files_max_bytes();
        $checked=[];
        foreach($files as $f){
            if((int)$f['error']===UPLOAD_ERR_INI_SIZE || (int)$f['error']===UPLOAD_ERR_FORM_SIZE)return ['rows'=>[],'error'=>'files_size'];
            if((int)$f['error']!==UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name']))return ['rows'=>[],'error'=>'files_upload'];
            $size=(int)@filesize((string)$f['tmp_name']); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            if($size<=0)return ['rows'=>[],'error'=>'files_upload'];
            if($size>$max)return ['rows'=>[],'error'=>'files_size'];
            $head=(string)@file_get_contents((string)$f['tmp_name'],false,null,0,64); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            $kind=UploadRules::sniff($head);
            if($kind===null)return ['rows'=>[],'error'=>'files_kind'];
            if($kind==='jpeg'||$kind==='png'){
                $dim=@getimagesize((string)$f['tmp_name']); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
                if(!$dim || (int)$dim[0]<1 || (int)$dim[1]<1)return ['rows'=>[],'error'=>'files_kind'];
                if((int)$dim[0]*(int)$dim[1]>UploadRules::MAX_PIXELS)return ['rows'=>[],'error'=>'files_pixels'];
            }elseif($kind==='heic' && class_exists('Imagick')){
                // Its size read without decoding it, before Imagick is asked to (review 3.31.174, 6).
                try{$im=new \Imagick();$im->pingImage((string)$f['tmp_name']);$px=(int)$im->getImageWidth()*(int)$im->getImageHeight();$im->clear();}catch(\Throwable $e){$px=0;}
                if($px>UploadRules::MAX_PIXELS)return ['rows'=>[],'error'=>'files_pixels'];
            }
            $checked[]=['f'=>$f,'kind'=>$kind];
        }
        $dir=$this->private_files_dir($folder);
        if(!$this->private_files_staged)register_shutdown_function([$this,'private_files_cleanup']);
        $rows=[];
        foreach($checked as $c){
            $kind=$c['kind'];
            $key=wp_generate_password(32,false).'.'.UploadRules::extension($kind);
            if(!@move_uploaded_file((string)$c['f']['tmp_name'],$dir.'/'.$key))return ['rows'=>[],'error'=>'files_upload']; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Generic.PHP.ForbiddenFunctions.Found
            $this->private_files_staged[$key]=[$folder,false];
            [$key,$kind]=$this->private_files_harden($folder,$dir,$key,$kind);
            $size=(int)@filesize($dir.'/'.$key); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            if($size<=0)return ['rows'=>[],'error'=>'files_upload'];
            $rows[]=['file_key'=>$key,'kind'=>$kind,'orig_name'=>UploadRules::cleanName((string)$c['f']['name']),'size'=>$size];
        }
        return ['rows'=>$rows,'error'=>''];
    }

    /** A photo made safe to show (§7): upright, at most MAX_SIDE px, saved again, its EXIF / XMP / text left out. @return array{0:string,1:string} [key, kind] */
    private function private_files_harden($folder,$dir,$key,$kind){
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
            $this->private_files_staged[$jpg]=[$folder,false];
            if(method_exists($ed,'maybe_exif_rotate'))$ed->maybe_exif_rotate();
            $sz=$ed->get_size();
            if(max((int)$sz['width'],(int)$sz['height'])>UploadRules::MAX_SIDE)$ed->resize(UploadRules::MAX_SIDE,UploadRules::MAX_SIDE,false);
            $ed->set_quality(85);
            $r=$ed->save($dir.'/'.$jpg,'image/jpeg');
            if(is_wp_error($r) || !is_file($dir.'/'.$jpg)){if(is_file($dir.'/'.$jpg))wp_delete_file($dir.'/'.$jpg);unset($this->private_files_staged[$jpg]);return [$key,$kind];}
            if(!empty($r['path']) && $r['path']!==$dir.'/'.$jpg && is_file($r['path'])){@rename($r['path'],$dir.'/'.$jpg);} // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename
            wp_delete_file($path);
            unset($this->private_files_staged[$key]);
            $key=$jpg;$kind='jpeg';$path=$dir.'/'.$key;
            $this->private_files_strip($path,$kind);
            return [$key,$kind];
        }
        $ed=wp_get_image_editor($path);
        if(!is_wp_error($ed)){
            if(method_exists($ed,'maybe_exif_rotate'))$ed->maybe_exif_rotate();
            $sz=$ed->get_size();
            if(max((int)$sz['width'],(int)$sz['height'])>UploadRules::MAX_SIDE)$ed->resize(UploadRules::MAX_SIDE,UploadRules::MAX_SIDE,false);
            $ed->set_quality(85);
            $r=$ed->save($path,UploadRules::contentType($kind));
            if(!is_wp_error($r) && !empty($r['path']) && $r['path']!==$path && is_file($r['path'])){@rename($r['path'],$path);} // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename
        }
        // Whatever the library did (Imagick keeps EXIF when nothing was resized; no library at all), the metadata goes.
        $this->private_files_strip($path,$kind);
        return [$key,$kind];
    }

    private function private_files_strip($path,$kind){
        $b=(string)@file_get_contents($path); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if($b==='')return;
        $c=$kind==='jpeg'?UploadRules::stripJpegMeta($b):($kind==='png'?UploadRules::stripPngMeta($b):$b);
        if($c!==$b)@file_put_contents($path,$c); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
    }

    /** A small copy of a staged photo beside it ({key}_t), for lists. Without an image library there is none and the photo itself is shown. @param array<string,mixed> $row */
    private function private_files_thumb($folder,array $row,$side=480){
        $key=(string)$row['file_key'];$t=UploadRules::thumbKey($key);
        if($t===$key)return;
        if(!function_exists('wp_get_image_editor'))require_once ABSPATH.'wp-admin/includes/image.php';
        $dir=$this->private_files_dir($folder);
        $ed=wp_get_image_editor($dir.'/'.$key);
        if(is_wp_error($ed))return;
        $this->private_files_staged[$t]=[$folder,false];
        $sz=$ed->get_size();
        if(max((int)$sz['width'],(int)$sz['height'])>$side)$ed->resize($side,$side,false);
        $ed->set_quality(82);
        $r=$ed->save($dir.'/'.$t,UploadRules::contentType((string)$row['kind']));
        if(!is_wp_error($r) && !empty($r['path']) && $r['path']!==$dir.'/'.$t && is_file($r['path']))@rename($r['path'],$dir.'/'.$t); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename
    }

    /** At the end of the request: files moved in but not saved with a committed request are deleted (a refused or failed save). */
    public function private_files_cleanup(){
        if($this->private_files_staged && $this->services()->wholeSave()->uncertain())return;   // the save they belong to may be there: a file too many is better than one missing (3.31.227)
        foreach($this->private_files_staged as $key=>[$folder,$committed]){
            if(!$committed && UploadRules::validKey((string)$key))$this->private_files_delete($folder,(string)$key);
        }
        $this->private_files_staged=[];
    }

    /** After the transaction committed: these files stay. @param list<array<string,mixed>> $rows */
    private function private_files_keep(array $rows){
        foreach($rows as $r)$this->private_files_staged[(string)$r['file_key']]=['',true];
        // Its thumbnail too (private_files_thumb()), when it has one.
        foreach($rows as $r)$this->private_files_staged[UploadRules::thumbKey((string)$r['file_key'])]=['',true];
    }
}
