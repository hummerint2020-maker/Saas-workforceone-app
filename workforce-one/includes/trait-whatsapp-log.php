<?php
if (!defined('ABSPATH')) exit;

use WorkforceOne\WhatsApp\Eligibility;
use WorkforceOne\WhatsApp\LogFilter;
use WorkforceOne\WhatsApp\LogRow;
use WorkforceOne\WhatsApp\PhoneNumber;

/**
 * The WhatsApp log (3.31.178, docs/tasks/whatsapp-log.md, mockups docs/mockups/whatsapp/log*.html): what happened to every WhatsApp
 * message and why a notification was not sent. Its own admin page, registered only while WhatsApp is on, loaded only when opened.
 * Settings managers open it; full numbers and their export are for site administrators, and each is audited. No SQL here.
 */
trait EWS_WhatsApp_Log_Trait {

    /** Who may open the log: settings managers, while WhatsApp is on (owner Q-L4). */
    public function whatsapp_log_can(){
        return $this->whatsapp_on() && $this->can('ews_manage_settings');
    }

    /** The reasons in words. @return array<string,string> */
    private function whatsapp_log_reasons(){
        return [
            'kind_off'=>__('The kind is off for WhatsApp in Notification Settings.','workforce-one'),
            'not_linked'=>__('The person has not linked WhatsApp.','workforce-one'),
            'paused'=>__('Paused: messages were not reaching the number.','workforce-one'),
            'stopped'=>__('The person sent STOP.','workforce-one'),
            'reconfirm'=>__('The person must confirm their number again (every 180 days).','workforce-one'),
            'person_off'=>__('The person turned this kind off on My Profile.','workforce-one'),
            'quiet'=>__('Quiet hours.','workforce-one'),
            'site_minute'=>__('The site\'s limit a minute.','workforce-one'),
            'site_day'=>__('The site\'s limit a day.','workforce-one'),
            'warmup'=>__('The warm-up limit of a new number.','workforce-one'),
            'person_day'=>__('The person\'s limit a day.','workforce-one'),
            'person_hour'=>__('The person\'s limit an hour.','workforce-one'),
            'gw_retry'=>__('Unlimited Messaging did not answer; it will try again.','workforce-one'),
            'gw_paused'=>__('Sending is paused after Unlimited Messaging refused a request.','workforce-one'),
            'disconnected'=>__('The company number is disconnected.','workforce-one'),
            'wa_off'=>__('WhatsApp was switched off.','workforce-one'),
            'ttl'=>__('It waited too long and was dropped.','workforce-one'),
            'gw_rejected'=>__('Unlimited Messaging refused it.','workforce-one'),
            'gw_error'=>__('Unlimited Messaging failed five times.','workforce-one'),
            'gw_failed'=>__('WhatsApp reported it failed.','workforce-one'),
            'undeliverable'=>__('WhatsApp could not deliver it to this number.','workforce-one'),
            'no_contact'=>__('The person is no longer linked.','workforce-one'),
            'lost'=>__('The answer was lost and it could not be found.','workforce-one'),
            'checking'=>__('The answer was lost; it is being looked up so it is never sent twice.','workforce-one'),
            'summary'=>__('Sent in a summary with others.','workforce-one'),
            'decided'=>__('Decided or moved on before it could be sent.','workforce-one'),
            'ann_paused'=>__('The announcement is paused.','workforce-one'),
            'ann_withdrawn'=>__('The announcement was withdrawn.','workforce-one'),
            'as_prompt'=>__('Sent as an approval message the manager answers.','workforce-one'),
            'read'=>'','delivered'=>'',
        ];
    }

    /** What the manager did with an approval message (W2), for the log. @param object|null $t the token's state and outcome */
    private function whatsapp_log_reply($t){
        if(!$t)return '';
        $words=['approved'=>__('Approved','workforce-one'),'rejected'=>__('Rejected','workforce-one'),'advanced'=>__('Approved; moved to the next level','workforce-one'),
            'decided'=>__('Decided in the app','workforce-one'),'moved'=>__('Moved to another level or person','workforce-one'),'expired'=>__('Not answered (expired)','workforce-one')];
        if($t->state==='open')return __('Not answered yet','workforce-one');
        return $words[(string)$t->outcome]??__('Closed','workforce-one');
    }

    /** @return array<string,string> */
    private function whatsapp_log_buckets(){
        return ['sent'=>__('Sent','workforce-one'),'delivered'=>__('Delivered or read','workforce-one'),'waiting'=>__('Waiting','workforce-one'),
            'failed'=>__('Failed','workforce-one'),'not_sent'=>__('Not sent','workforce-one')];
    }

    /** The UTC bounds of local dates [from, to]. @return array{0:string,1:string} */
    private function whatsapp_log_bounds($from,$to){
        return [get_gmt_from_date($from.' 00:00:00'),get_gmt_from_date(gmdate('Y-m-d',strtotime($to.' 12:00:00 UTC')+86400).' 00:00:00')];
    }

    /** Today and the last 7 days, per bucket and reason, from the outbox and the counters. @return array<string,array{today:int,week:int,parts:array<string,array{today:int,week:int}>}> */
    private function whatsapp_log_summary(){
        $store=$this->whatsapp_store();$health=$this->whatsapp_health();$now=time();
        $today=current_time('Y-m-d');
        $weekFrom=gmdate('Y-m-d',strtotime($today.' 12:00:00 UTC')-6*86400);
        [$since]=$this->whatsapp_log_bounds($weekFrom,$today);
        [$todayStart]=$this->whatsapp_log_bounds($today,$today);
        $out=[];foreach(LogRow::BUCKETS as $b)$out[$b]=['today'=>0,'week'=>0,'parts'=>[]];
        $add=function($bucket,$reason,$isToday,$n)use(&$out){
            $out[$bucket]['week']+=$n;if($isToday)$out[$bucket]['today']+=$n;
            if($reason==='')return;
            $p=$out[$bucket]['parts'][$reason]??['today'=>0,'week'=>0];
            $p['week']+=$n;if($isToday)$p['today']+=$n;
            $out[$bucket]['parts'][$reason]=$p;
        };
        foreach($store->summary($since,$todayStart) as $r){
            $d=LogRow::describe($r,$health,$now);
            $add($d['bucket'],$d['reason'],(int)$r->today===1,(int)$r->n);
            if($d['bucket']==='delivered'){$out['sent']['week']+=(int)$r->n;if((int)$r->today===1)$out['sent']['today']+=(int)$r->n;}   // delivered were sent too
        }
        foreach($store->dailySums($weekFrom,$today) as $r)$add('not_sent',(string)$r->reason,(int)$r->today===1,(int)$r->n);
        return $out;
    }

    /** One page of the log for a filter. @param array<string,mixed> $f LogFilter's @return array{rows:list<array<string,mixed>>,older:int,newer:int} */
    private function whatsapp_log_page(array $f,$limit=50){
        [$fromUtc,$toUtc]=$this->whatsapp_log_bounds($f['from'],$f['to']);
        $sel=LogRow::filter($f['bucket']);
        $q=['from_utc'=>$fromUtc,'to_utc'=>$toUtc,'status'=>$sel['status'],'gw'=>$sel['gw'],'user'=>$f['user'],'kind'=>$f['kind'],'before'=>$f['before'],'after'=>$f['after']];
        $rows=$this->whatsapp_store()->page($q,$limit+1);
        $more=count($rows)>$limit;
        if($more){if($f['after'])array_shift($rows);else array_pop($rows);}
        $health=$this->whatsapp_health();$now=time();$reasons=$this->whatsapp_log_reasons();$buckets=$this->whatsapp_log_buckets();
        $names=$this->whatsapp_log_names(array_map(function($r){return (int)$r->user_id;},$rows));$out=[];
        // W2: what the manager did with each approval message, in one read.
        $answers=$this->whatsapp_store()->tokenOutcomes(array_map(function($r){return (int)$r->id;},array_filter($rows,function($r){return $r->kind==='approval';})));
        foreach($rows as $r){
            $uid=(int)$r->user_id;
            $d=LogRow::describe($r,$health,$now);
            $word=$d['reason']==='read'?__('Read','workforce-one'):($d['reason']==='delivered'?__('Delivered','workforce-one'):$buckets[$d['bucket']]);
            if($d['bucket']==='waiting'&&in_array((string)$r->status,['queued','sending'],true)&&strtotime((string)$r->next_try_at.' UTC')>$now+60)
                /* translators: %s: time */
                $word=sprintf(__('Waiting until %s','workforce-one'),get_date_from_gmt((string)$r->next_try_at,'j M, H:i'));
            $out[]=['id'=>(int)$r->id,'user_id'=>$uid,'name'=>$names[$uid],'at'=>get_date_from_gmt((string)$r->created_at,'j M, H:i'),
                'kind'=>$r->category!==''?$this->whatsapp_kind_label((string)$r->category):($r->kind==='test'?__('Test','workforce-one'):__('Answer','workforce-one')),
                'word'=>$word,'tone'=>$d['tone'],'why'=>$reasons[$d['reason']]??(string)$d['reason'],'bucket'=>$d['bucket'],'reason'=>$d['reason'],
                'reply'=>$r->kind==='approval'?$this->whatsapp_log_reply($answers[(int)$r->id]??null):''];
        }
        $first=$rows?(int)$rows[0]->id:0;$last=$rows?(int)$rows[count($rows)-1]->id:0;
        return ['rows'=>$out,'older'=>($more||$f['after'])&&$last?$last:0,'newer'=>($f['before']||($f['after']&&$more))&&$first?$first:0];
    }

    /** Names of many people at once (employee name, else the WordPress name): two reads, not two per person (review 10). @return array<int,string> */
    private function whatsapp_log_names(array $uids){
        $uids=array_values(array_unique(array_filter(array_map('intval',$uids))));
        if(!$uids)return [];
        $names=$this->people_names_by_user($uids);
        $rest=array_values(array_diff($uids,array_keys($names)));
        if($rest)foreach(get_users(['include'=>$rest,'fields'=>['ID','display_name']]) as $u)$names[(int)$u->ID]=(string)$u->display_name;
        $out=[];foreach($uids as $u)$out[$u]=$names[$u]??'';
        return $out;
    }

    /** The page: the log, or one person ("why didn't Mona get it?"). */
    public function admin_whatsapp_log(){
        if(!$this->whatsapp_log_can())wp_die('Access denied');
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters of a read-only page
        $kinds=array_merge(array_keys($this->notification_policy_categories()),$this->whatsapp_store()->tokensReady()?['leave_approval']:[]);
        $f=LogFilter::fromQuery(wp_unslash($_GET),current_time('Y-m-d'),$kinds);
        $person=absint($_GET['person']??0);
        $show_number=!empty($_GET['number'])&&current_user_can('manage_options');
        // phpcs:enable
        $base=admin_url('admin.php?page=ews31-whatsapp-log');
        $data=['base'=>$base,'filter'=>$f,'kinds'=>array_combine($kinds,array_map([$this,'whatsapp_kind_label'],$kinds)),'buckets'=>$this->whatsapp_log_buckets(),
            'reasons'=>$this->whatsapp_log_reasons(),'people'=>[],'person'=>null,'can_numbers'=>current_user_can('manage_options'),
            'csv_url'=>wp_nonce_url(add_query_arg(array_filter(['action'=>'ews_whatsapp_log_export','outcome'=>$f['bucket'],'user'=>$f['user']?:null,'kind'=>$f['kind'],'period'=>$f['period'],
                'from'=>$f['period']==='custom'?$f['from']:null,'to'=>$f['period']==='custom'?$f['to']:null]),admin_url('admin-post.php')),'ews_whatsapp_log_export'),
            'alert'=>($this->whatsapp_health()['fail_alarm_day']??'')===current_time('Y-m-d')];
        if($person){
            if($show_number)check_admin_referer('ews_whatsapp_log_number_'.$person);
            $data['person']=$this->whatsapp_log_person($person,$show_number);
        }else{
            $data['people']=$this->whatsapp_log_names(array_map(function($c){return (int)$c->user_id;},$this->whatsapp_store()->contacts(500)));
            asort($data['people']);
            $data['summary']=$this->whatsapp_log_summary();
            $data['page']=$this->whatsapp_log_page($f);
        }
        wp_enqueue_style('workforce-one-admin-whatsapp-log',$this->plugin_url('assets/css/admin-whatsapp-log.css'),['workforce-one-ui'],EWS_ASSET_VERSION);
        wp_style_add_data('workforce-one-admin-whatsapp-log','rtl','replace');
        $this->print_template('admin/whatsapp-log',$data);
    }

    /**
     * One person: their link, "would they get it now" per kind, and their latest in-app notifications with what happened on
     * WhatsApp (kind, time and title; never the text, owner Q-L6). @return array<string,mixed>
     */
    private function whatsapp_log_person($uid,$show_number){
        $store=$this->whatsapp_store();$s=$this->whatsapp_settings();$policy=$this->whatsapp_policy();$now=time();
        $c=$store->contactsOf([(int)$uid])[(int)$uid]??null;
        $number=$c?$this->whatsapp_number_open($c):'';
        if($show_number&&$number!=='')$this->audit('whatsapp_numbers_viewed','settings',(int)$uid,'Viewed 1 WhatsApp number (user '.(int)$uid.')');
        $reasons=$this->whatsapp_log_reasons();
        $matrix=[];
        foreach($this->notification_policy_categories() as $k=>$cat){
            $why=Eligibility::why($c,$policy,$s,$k,$now);
            $matrix[]=['kind'=>$this->whatsapp_kind_label($k),'yes'=>$why==='','why'=>$why!==''?$reasons[$why]:''];
        }
        // The newest 50 of the week, read or not (review 4); created_at is local time, like the inbox writes it.
        $notes=$this->notification_inbox()->since((int)$uid,wp_date('Y-m-d H:i:s',$now-7*86400),50);
        $sent=$store->byNids(array_map(function($n){return (int)$n->id;},$notes));
        $health=$this->whatsapp_health();$buckets=$this->whatsapp_log_buckets();$rows=[];
        foreach($notes as $n){
            $o=$sent[(int)$n->id]??null;
            // The kind is the outbox row's category; the notification's own "type" is only its style (review 5). Without a row there
            // is no kind to judge by, so no reason is guessed: the kind is shown as the notification's, and the counted reasons say why.
            if($o){$d=LogRow::describe($o,$health,$now);$word=$d['reason']==='read'?__('Read','workforce-one'):($d['reason']==='delivered'?__('Delivered','workforce-one'):$buckets[$d['bucket']]);$tone=$d['tone'];$why=$reasons[$d['reason']]??'';
                $kind=(string)$o->category!==''?$this->whatsapp_kind_label((string)$o->category):'—';}
            else{$word=__('Not sent','workforce-one');$tone='off';$why=__('Not sent to WhatsApp at the time (the kind was off, or the person was not linked or had turned it off).','workforce-one');$kind='—';}
            $rows[]=['at'=>mysql2date('j M, H:i',(string)$n->created_at),'kind'=>$kind,'title'=>(string)$n->title,'word'=>$word,'tone'=>$tone,'why'=>$why];
        }
        $states=['confirmed'=>__('Linked','workforce-one'),'pending'=>__('Waiting for START','workforce-one'),'paused'=>__('Paused: not receiving','workforce-one'),'stopped'=>__('Sent STOP','workforce-one'),'off'=>__('Not linked','workforce-one')];
        $days=(int)$s['reconfirm_days'];
        return ['user_id'=>(int)$uid,'name'=>$this->whatsapp_person_name((int)$uid),'state'=>$c?($states[(string)$c->state]??(string)$c->state):__('Not linked','workforce-one'),
            'linked'=>$c&&$c->state==='confirmed','since'=>$c&&$c->confirmed_at?get_date_from_gmt((string)$c->confirmed_at,'j M Y'):'—',
            'reconfirm'=>$c&&$c->confirmed_at&&$days>0?wp_date('j M Y',strtotime((string)$c->confirmed_at.' UTC')+$days*86400):'—',
            'undeliverable'=>$c?(int)$c->undeliverable:0,
            'number'=>$number===''?'—':($show_number?PhoneNumber::pretty($number):PhoneNumber::mask($number)),'number_shown'=>$show_number&&$number!=='',
            'number_url'=>$number!==''?wp_nonce_url(add_query_arg(['page'=>'ews31-whatsapp-log','person'=>(int)$uid,'number'=>1],admin_url('admin.php')),'ews_whatsapp_log_number_'.(int)$uid):'',
            'matrix'=>$matrix,'notes'=>$rows];
    }

    /** CSV of the filtered log (owner Q-L5): numbers for site administrators only; audited. At most 5,000 rows, in pages of 500. */
    public function whatsapp_log_export(){
        if(!$this->whatsapp_log_can())wp_die('Access denied');
        check_admin_referer('ews_whatsapp_log_export');
        $kinds=array_merge(array_keys($this->notification_policy_categories()),$this->whatsapp_store()->tokensReady()?['leave_approval']:[]);
        $f=LogFilter::fromQuery(wp_unslash($_GET),current_time('Y-m-d'),$kinds);
        $numbers=current_user_can('manage_options');
        $store=$this->whatsapp_store();
        $nums=[];
        if($numbers)foreach($store->contacts(500) as $c){$n=$this->whatsapp_number_open($c);if($n!=='')$nums[(int)$c->user_id]=$n;}
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="whatsapp-log-'.$f['from'].'-'.$f['to'].'.csv"');
        $out=fopen('php://output','w');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- a stream (php://temp or php://output) for the download; WP_Filesystem works on whole files and has no streams
        fwrite($out,"\xEF\xBB\xBF");
        $head=[__('When','workforce-one'),__('Employee','workforce-one')];
        if($numbers)$head[]=__('Number','workforce-one');
        fputcsv($out,array_merge($head,[__('Kind','workforce-one'),__('What happened','workforce-one'),__('Why','workforce-one')]));
        $count=0;$f['after']=0;$f['before']=0;
        while($count<5000){
            $page=$this->whatsapp_log_page($f,500);
            foreach($page['rows'] as $r){
                $line=[$r['at'],$r['name']];
                if($numbers)$line[]=$nums[$r['user_id']]??'';
                fputcsv($out,array_map([$this,'whatsapp_csv_cell'],array_merge($line,[$r['kind'],$r['word'],$r['why']])));
                $count++;
            }
            if(!$page['older'])break;
            $f['before']=$page['older'];
        }
        fputcsv($out,[]);
        fputcsv($out,[__('Not sent, counted per day','workforce-one'),__('Kind','workforce-one'),__('Why','workforce-one'),__('Notifications','workforce-one')]);
        $reasons=$this->whatsapp_log_reasons();
        $sums=[];
        foreach($store->dailySums($f['from'],$f['to'],$f['to']) as $r){$k=(string)$r->reason."\n".(string)$r->category;$sums[$k]=($sums[$k]??0)+(int)$r->n;}
        foreach($sums as $k=>$n){[$reason,$cat]=explode("\n",$k,2);fputcsv($out,array_map([$this,'whatsapp_csv_cell'],[$f['from'].' – '.$f['to'],$this->whatsapp_kind_label($cat),$reasons[$reason]??$reason,(string)$n]));}
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a stream (php://temp or php://output) for the download; WP_Filesystem works on whole files and has no streams
        fclose($out);
        $this->audit('whatsapp_log_exported','settings',0,'WhatsApp log CSV: '.$count.' rows, '.$f['from'].' to '.$f['to'].($numbers?', with numbers':', no numbers'));
        exit;
    }

    /** A CSV cell that a spreadsheet will not run as a formula. */
    private function whatsapp_csv_cell($v){
        $v=(string)$v;
        if($v===''||preg_match('/^\+?\d+$/',$v))return $v;   // a number, the phone numbers included
        return strpos("=+-@\t\r",$v[0])!==false?"'".$v:$v;
    }
}
