<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\Reports\OfficeDays;

/**
 * The office days report's saved results (3.31.221, docs/tasks/office-days.md): what a Run found, kept under a name as it was that day; opened again,
 * to Excel, deleted. The tables: src/Reports/Data/OfficeDaysStore.php. Behaviour: tests/e2e_office_days_saved.py.
 *
 * The whole-company level sees every result. "Their own team" sees those saved at that level with someone under them in it, and only the people
 * under them now; of the whole-company results they saved themselves before, the name, to delete them (owner, 2026-12-26).
 */
trait EWS_Office_Days_Saved_Trait {

    /** ews_office_days_made: 1 = the roles have the permissions (3.31.220), 2 = the tables are there too. */
    private static $office_days_made=2;
    /** At most so many a person, never removed by themselves (owner, 2026-12-26). */
    private static $office_days_keep=50;

    /** Whether results can be saved: on, and the tables are made. No query: both options are loaded with every page. */
    private function office_days_saving(){
        $all=wp_load_alloptions();
        return !empty($all['ews_feature_office_days']) && (int)($all['ews_office_days_made']??0)>=self::$office_days_made;
    }

    /** Checked before anything is saved: turning it on makes the tables. @param array<string,mixed> $post @return bool|null null = not in the post */
    private function office_days_features_validate(array $post){
        if(!isset($post['office_days_present']) || $this->license_feature_locked('office_days'))return null;   // locked by the plan: the stored choice stays
        $on=!empty($post['office_days_enabled']);
        if($on && !$this->office_days_on() && !$this->services()->officeDays()->ensureSchema())$this->features_redirect(['features_error'=>'od_table']);
        return $on;
    }

    /** A site that had the report on before 3.31.221 gets the tables once; when that fails the report works without Save, and it is tried again. */
    public function office_days_upgrade(){
        if(!$this->office_days_on() || $this->office_days_saving() || get_transient('ews_office_days_wait'))return;
        $this->ews_with_lock('office_days_tables',function(){
            wp_cache_delete('alloptions','options');
            if($this->office_days_saving())return;
            if($this->services()->officeDays()->ensureSchema()){
                $first=(int)get_option('ews_office_days_made')<1;   // turned on without the Features page: the roles have no ticks yet
                update_option('ews_office_days_made',self::$office_days_made,true);
                if($first)$this->ensure_roles_permissions();
            }else set_transient('ews_office_days_wait',1,10*MINUTE_IN_SECONDS);
        },null,0);
    }

    /* ------------------------------------------------------------------ save */

    /** What a run found, in short: the same as long as nothing changed. @param array<string,mixed> $r office_days_run() */
    private function office_days_print(array $r){ return md5((string)wp_json_encode([$r['people'],$r['weeks'],$r['types'],$r['counted_from']])); }

    private function office_days_go(string $url){ wp_safe_redirect($url);exit; }

    public function office_days_save(){
        if(!$this->office_days_allowed())wp_die('Access denied','',['response'=>403]);
        check_admin_referer('ews_office_days_save');
        [$q,$scope,$teams]=$this->office_days_choice($_POST);
        $post=wp_unslash($_POST);
        $name=trim(sanitize_text_field(is_string($post['od_name']??'')?($post['od_name']??''):''));$token=is_string($post['od_token']??'')?($post['od_token']??''):'';
        $back=function($error,$more=[])use($q,$name){$this->office_days_go($this->office_days_url($q,$more+['od_run'=>1,'od_error'=>$error,'od_name'=>mb_substr($name,0,60)]).'#wfo-od-result');};
        if(!$this->office_days_saving() || !preg_match('/^[a-f0-9-]{36}$/',$token))$back('save');
        if($name==='' || mb_strlen($name)>60)$back('name');
        $print=is_string($post['od_print']??'')?($post['od_print']??''):'';
        // One at a time for each person: a second press waits, then finds what the first saved.
        $done=$this->ews_with_lock('office_days_save_'.get_current_user_id(),function()use($q,$scope,$teams,$name,$token,$print){return $this->office_days_store($q,$scope,$teams,$name,$token,$print);},'busy',20);
        if($done==='busy')$back($done,['od_token'=>$token]);   // pressed again, it finds what the first press saved
        if(!is_array($done))$back($done);
        $this->office_days_go($this->office_days_copy_url($done[0],['od_done'=>$done[1]===$name?'saved':'already']));
    }

    /** @return array{0:int,1:string}|string the result's id and name, or the error: save | full | changed */
    private function office_days_store(array $q,array $scope,array $teams,string $name,string $token,string $print){
        $store=$this->services()->officeDays();$uid=get_current_user_id();
        $old=$store->byToken($token);
        if($old)return (int)$old->saved_by===$uid?[(int)$old->id,(string)$old->name]:'save';
        $mine=$store->countBy($uid);
        if($mine===null)return 'save';
        if($mine>=self::$office_days_keep)return 'full';
        $open=$this->locations_not_enforced();
        $r=$this->office_days_run($q,$scope,$teams);
        if($r['error']!=='')return 'save';   // the page says why under it
        if(!hash_equals($this->office_days_print($r),$print))return 'changed';   // an attendance, a plan or a team changed since it was shown: they see it first
        $people=[];
        foreach($r['people'] as $p){$id=$p['id'];unset($p['id']);$people[$id]=(string)wp_json_encode($p);if($people[$id]==='')return 'save';}
        $emp=$this->current_employee();$w=$r['weeks'];
        $store->begin();
        $id=$store->insert(['submit_token'=>$token,'name'=>$name,'scope'=>$this->office_days_level(),'team'=>mb_substr($q['team'],0,190),'period_start'=>$w[0]['start'],'period_end'=>$w[count($w)-1]['end'],
            'need'=>$q['need'],'make_up_weeks'=>$q['weeks'],'free_late'=>$q['free']?1:0,'counted_from'=>$r['counted_from'],'people_count'=>count($people),
            'meta'=>(string)wp_json_encode(['weeks'=>array_map(function($x){return ['start'=>$x['start'],'end'=>$x['end']];},$w),'types'=>$r['types'],'open'=>$open]),
            'saved_by'=>$uid,'saved_by_name'=>mb_substr($emp?(string)$emp->name:(string)wp_get_current_user()->display_name,0,190),'saved_at'=>current_time('mysql')]);
        $ok=$id && $store->addPeople($id,$people) && $store->commit();
        // Read back: a connection lost on the way comes back by itself, without what was written before it.
        if(!$ok || !$store->get($id) || $store->countPeople($id)!==count($people)){$store->rollback();if($id)$store->discard($id);return 'save';}
        $this->audit('office_days_saved','report',$id,sprintf('%s · %s to %s · team: %s · %d people',$name,$w[0]['start'],$w[count($w)-1]['end'],$q['team']?:'all',count($people)));
        return [$id,$name];
    }

    /* ------------------------------------------------------------------ open */

    /** @param array<string,mixed> $more */
    private function office_days_copy_url(int $id,array $more=[]){
        return add_query_arg(array_map('rawurlencode',array_map('strval',['ews_view'=>'reports','report_type'=>'office-days','od_saved'=>$id]+$more)),$this->app_home_url());
    }

    /**
     * A saved result as the current person may see it. One that is not there and one that is not for them are the same.
     * @return array<string,mixed> error ('' | gone | read), and without one: copy (its own row), q (its choices), r (as office_days_run()), open
     */
    private function office_days_copy(int $id){
        $store=$this->services()->officeDays();$level=$this->office_days_level();
        $c=$this->office_days_saving()?$store->get($id):null;
        if($this->office_days_read_failed(true))return ['error'=>'read'];
        if(!$c || $level==='' || ($level==='team' && $c->scope!=='team'))return ['error'=>'gone'];
        $under=$this->office_days_under();
        $rows=$under===[]?[]:$store->people($id,$under);
        $meta=json_decode((string)$c->meta,true);
        if($rows===null || $this->office_days_read_failed(true) || !is_array($meta) || empty($meta['weeks']) || ($level==='all' && count($rows)!==(int)$c->people_count))return ['error'=>'read'];
        if(!$rows && $level==='team' && (int)$c->saved_by!==get_current_user_id())return ['error'=>'gone'];   // nobody of theirs is in it: not even its name
        $people=[];
        foreach($rows as $e=>$json){
            $p=json_decode($json,true);
            if(!is_array($p) || !isset($p['weeks'],$p['debts'],$p['owes'],$p['name']))return ['error'=>'read'];
            $people[]=['id'=>(int)$e]+$p;
        }
        usort($people,[OfficeDays::class,'order']);
        return ['error'=>'','copy'=>$c,'part'=>count($people)<(int)$c->people_count,'open'=>(array)($meta['open']??[]),
            'q'=>['from'=>(string)$c->period_start,'to'=>(string)$c->period_end,'team'=>(string)$c->team,'need'=>(int)$c->need,'weeks'=>(int)$c->make_up_weeks,'free'=>(bool)(int)$c->free_late],
            'r'=>['error'=>'','weeks'=>$meta['weeks'],'people'=>$people,'totals'=>OfficeDays::totals($people),'types'=>(array)($meta['types']??[]),'as_of'=>(string)$c->counted_from,'counted_from'=>(string)$c->counted_from]];
    }

    /** Whether they may delete it: who saved it, or the whole-company level. @param object $c */
    private function office_days_may_delete($c){ return $this->office_days_level()==='all' || (int)$c->saved_by===get_current_user_id(); }

    /**
     * The list under the form. @return array{failed:bool,rows:list<array<string,mixed>>,total:int,page:int,pages:int}|null null: nothing can be saved yet
     */
    private function office_days_list(int $page){
        if(!$this->office_days_saving())return null;
        $store=$this->services()->officeDays();$uid=get_current_user_id();$all=$this->office_days_level()==='all';
        $who=$all?null:$uid;$under=$all?[]:(array)$this->office_days_under();
        $bad=['failed'=>true,'rows'=>[],'total'=>0,'page'=>1,'pages'=>1];
        $total=$this->office_days_read_failed(true)?null:$store->countFor($who,$under);   // the chart too: a part of the list would look like all of it
        if($total===null)return $bad;
        $pages=max(1,(int)ceil($total/50));$page=min($page,$pages);
        $rows=$total?$store->listFor($who,$under,50,50*($page-1)):[];
        if($rows===null)return $bad;
        return ['failed'=>false,'total'=>$total,'page'=>$page,'pages'=>$pages,'rows'=>array_map(function($c)use($all){
            return ['id'=>(int)$c->id,'name'=>(string)$c->name,'by'=>$this->office_days_by($c),'team'=>(string)$c->team,'from'=>(string)$c->period_start,'to'=>(string)$c->period_end,
                'url'=>$all || $c->scope==='team'?$this->office_days_copy_url((int)$c->id):'','delete'=>$this->office_days_may_delete($c)];
        },$rows)];
    }

    /** "Saved by Mona on 26 December 2026". @param object $c */
    private function office_days_by($c){
        $on=date_i18n(get_option('date_format'),strtotime((string)$c->saved_at));
        return (int)$c->saved_by===get_current_user_id()?sprintf(/* translators: %s: a date */ __('Saved by you on %s','workforce-one'),$on):sprintf(/* translators: 1: a name, 2: a date */ __('Saved by %1$s on %2$s','workforce-one'),(string)$c->saved_by_name,$on);
    }

    /* ------------------------------------------------------------------ delete */

    public function office_days_delete(){
        if(!$this->office_days_allowed())wp_die('Access denied','',['response'=>403]);
        $id=absint($_POST['od_saved']??0);
        check_admin_referer('ews_office_days_delete_'.$id);
        $store=$this->services()->officeDays();$c=$this->office_days_saving()?$store->get($id):null;
        $home=function($more){$this->office_days_go(add_query_arg(['ews_view'=>'reports','report_type'=>'office-days']+$more,$this->app_home_url()).'#wfo-od-result');};
        if(!$c || !$this->office_days_may_delete($c))$home(['od_error'=>$this->office_days_read_failed(true)?'delete':'gone']);
        if(!$store->delete($id))$home(['od_error'=>$store->get($id) || $this->office_days_read_failed(true)?'delete':'gone']);
        $this->audit('office_days_deleted','report',$id,sprintf('%s · %s to %s · saved by %s',$c->name,$c->period_start,$c->period_end,$c->saved_by_name));
        $home(['od_done'=>'deleted']);
    }
}
