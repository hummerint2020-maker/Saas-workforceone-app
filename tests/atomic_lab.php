<?php
/**
 * The engine of "saved whole or not at all" (3.31.227, docs/tasks/leave-atomic.md §7; shared since 3.31.231, docs/tasks/money-atomic.md §5): used by
 * tests/leave_atomic_lab.php and tests/money_atomic_lab.php, never part of the plugin.
 *
 * Every way of saving runs once untouched, which counts its statements. Then it runs again for each statement and each fault: the connection closed
 * before the statement, lost during it, the transaction taken back by the server (a deadlock), and COMMIT done but its answer lost. After each try the tables
 * must be exactly as before or as after, never between, the answer must say which, the files on disk must follow, and WordPress must be as it was.
 */
final class LabStop extends Exception {}   // a redirect or wp_die, the end of a request

final class Lab
{
    public $o; public $side; public $tables = []; public $report = []; public $folder = ''; public $notSaved = ''; public $base = []; public $only = ''; public $made = [];
    private $count = 0; private $at = 0; private $fault = ''; public $sql = []; private $committed = false; private $aside = false; public $starts = 0; public $opened = 0;

    /** @param string $folder the private files of these saves @param string $notSaved a regex: the answers that say "not saved" */
    public function __construct(array $tables, string $folder = '', string $notSaved = '')
    {
        global $wpdb;
        $this->folder = $folder;
        $this->notSaved = $notSaved;
        $this->o = new EWS_Manager_V31_1();
        $this->side = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
        $this->side->set_charset($wpdb->charset ?: 'utf8mb4');
        $this->side->query("SET SESSION sql_mode=''");
        foreach ($tables as $t) if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}ews_$t'")) $this->tables[] = $wpdb->prefix . 'ews_' . $t;
        add_filter('query', [$this, 'watch'], 10);
        remove_all_filters('wp_redirect');
        add_filter('wp_redirect', function ($url) { throw new LabStop((string) wp_parse_url($url, PHP_URL_QUERY)); });
        $die = function () { return function ($m) { throw new LabStop('die:' . wp_strip_all_tags(is_wp_error($m) ? $m->get_error_message() : (string) $m)); }; };
        add_filter('wp_die_handler', $die);
        add_filter('pre_wp_mail', '__return_true');
        add_filter('pre_http_request', function () { return new WP_Error('lab', 'no network'); });
    }

    public function call(string $name, ...$a)
    {
        $m = new ReflectionMethod('EWS_Manager_V31_1', $name);
        $m->setAccessible(true);
        return $m->invokeArgs($this->o, $a);
    }

    /** What the page has read before it saves: not spoiled. */
    public function aside(callable $f)
    {
        $this->aside = true;
        try { return $f(); } finally { $this->aside = false; }
    }

    private function kill(): void
    {
        global $wpdb;
        $id = (int) mysqli_thread_id($wpdb->__get('dbh'));
        $this->side->query("KILL $id");
        for ($i = 0; $i < 500; $i++) {   // until the server has undone its transaction
            $r = $this->side->query("SELECT COUNT(*) FROM information_schema.processlist WHERE id=$id")->fetch_row();
            if (!(int) $r[0]) return;
            usleep(500);
        }
    }

    /** Counts the statements until COMMIT, and spoils the chosen one. */
    public function watch($sql)
    {
        global $wpdb;
        if ($this->at < 0 || $this->committed || $this->aside) return $sql;
        $n = ++$this->count;
        if ($this->fault === '') $this->sql[$n] = $sql;
        if (stripos($sql, 'START TRANSACTION') === 0) $this->starts++;
        $last = strtoupper(trim($sql)) === 'COMMIT';
        if ($last || strtoupper(trim($sql)) === 'ROLLBACK') $this->committed = true;
        if ($n !== $this->at) return $sql;
        if ($this->fault === 'closed') { $this->kill(); return $sql; }
        if ($this->fault === 'during') return 'KILL CONNECTION_ID()';
        if ($this->fault === 'deadlock') { mysqli_query($wpdb->__get('dbh'), 'ROLLBACK'); return "SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO=1213"; }
        if ($this->fault === 'answer' && $last) { mysqli_query($wpdb->__get('dbh'), 'COMMIT'); $this->kill(); }
        return $sql;
    }

    /** The rows as they are, to put them back. */
    public function rows(): array
    {
        $out = [];
        foreach ($this->tables as $t) $out[$t] = $this->side->query("SELECT * FROM $t")->fetch_all(MYSQLI_ASSOC);
        return $out;
    }

    public function restore(array $rows): void
    {
        $this->side->begin_transaction();
        foreach ($rows as $t => $list) {
            $this->side->query("DELETE FROM $t");
            foreach ($list as $r) {
                $v = array_map(function ($x) { return $x === null ? 'NULL' : "'" . $this->side->real_escape_string($x) . "'"; }, $r);
                if (!$this->side->query("INSERT INTO $t (`" . implode('`,`', array_keys($r)) . '`) VALUES (' . implode(',', $v) . ')')) throw new RuntimeException($this->side->error);
            }
        }
        $this->side->commit();
    }

    /** What the tables say, without the ids and the times, which differ from run to run. */
    public function print(array $rows): string
    {
        $out = [];
        foreach ($rows as $t => $list) {
            $x = [];
            foreach ($list as $r) {
                foreach (array_keys($r) as $k) if ($k === 'id' || preg_match('/_(id|at)$/', $k)) $r[$k] = $r[$k] === null || $r[$k] === '0' ? $r[$k] : '#';
                if (isset($r['note'])) $r['note'] = preg_replace('/#\d+/', '#', $r['note']);
                if (isset($r['file_key'])) $r['file_key'] = 'key';
                if (isset($r['schedule_data'])) $r['schedule_data'] = $r['schedule_data'] === null ? null : 'json';
                foreach ($r as $k => $v) if (is_string($v) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d/', $v)) $r[$k] = '~';
                $x[] = json_encode($r);
            }
            sort($x);
            $out[$t] = $x;
        }
        return json_encode($out);
    }

    /** The state WordPress must be in after every try. */
    private function wp(): string
    {
        global $wpdb, $wp_current_filter;
        $hooks = [];
        foreach (['query', 'gettext', 'shutdown'] as $h) $hooks[$h] = isset($GLOBALS['wp_filter'][$h]) ? array_sum(array_map('count', $GLOBALS['wp_filter'][$h]->callbacks)) : 0;
        return json_encode([$wpdb->__get('reconnect_retries'), $wpdb->suppress_errors, $wpdb->show_errors, error_reporting(), $wp_current_filter, $hooks['query'], $hooks['gettext'], $wpdb->get_var('SELECT 7'), $wpdb->get_var('SELECT @@in_transaction') ?? $wpdb->get_var('SELECT COUNT(*) FROM information_schema.innodb_trx WHERE trx_mysql_thread_id=CONNECTION_ID()')]);
    }

    /** Stopping in the filter of the redirect leaves its name, which a real request does not live to see. */
    public function stopped(): void
    {
        while ($GLOBALS['wp_current_filter'] && in_array(end($GLOBALS['wp_current_filter']), ['wp_redirect', 'wp_die_handler'], true)) array_pop($GLOBALS['wp_current_filter']);
    }

    /** One try. @return array{answer:string,print:string,wp:string,files:int} */
    public function once(callable $act, int $at, string $fault): array
    {
        $this->count = 0; $this->starts = 0; $this->committed = false; $this->at = $at; $this->fault = $fault;
        if ($fault === '') $this->sql = [];
        $keys = [];
        try {
            $answer = $act($keys);
            $answer = is_scalar($answer) ? var_export($answer, true) : json_encode($answer);
        } catch (LabStop $e) {
            $answer = $e->getMessage();
            $this->stopped();
        }
        $this->at = -1;
        $n = $this->count;
        $this->o->private_files_cleanup();   // the end of the request
        $files = 0;
        foreach ($keys as $k) {
            $path = $this->call('private_files_path', $this->folder, $k);
            if (is_file($path)) { $files++; unlink($path); }
        }
        $wp = $this->wp();
        return ['answer' => preg_replace('/\d{4}-\d\d-\d\d|_wpnonce=\w+/', '~', $answer), 'print' => $this->print($this->rows()), 'wp' => $wp, 'files' => $files, 'n' => $n];
    }

    /** @param callable|null $prepare the state before, made by the plugin itself @param bool $asks whether a lost answer of COMMIT is looked up */
    public function scenario(string $name, ?callable $prepare, callable $make, bool $asks = false, int $files = 0): void
    {
        if ($this->only !== '' && !preg_match("~$this->only~", $name)) return;
        $t0 = microtime(true);
        $this->at = -1;
        $this->restore($this->base);
        $ctx = $prepare ? $prepare() : null;
        $act = $make($ctx);
        $before = $this->rows();
        $printed = $this->print($before);
        $wp = $this->wp();
        $good = $this->once($act, 0, '');
        $r = ['name' => $name, 'statements' => $good['n'], 'answer' => substr($good['answer'], 0, 160), 'changed' => $good['print'] !== $printed, 'starts' => $this->starts, 'tries' => 0, 'bad' => [],
            'ddl' => array_values(array_filter($this->sql, function ($q) { return (bool) preg_match('/^\s*(CREATE|ALTER|DROP|TRUNCATE|LOCK TABLES)/i', $q); })), 'files' => $good['files'] === $files, 'wp' => $good['wp'] === $wp ? true : [$wp, $good['wp']]];
        $list = [];
        $begin = 0;
        foreach ($this->sql as $n => $q) if (stripos($q, 'START TRANSACTION') === 0) $begin = $n;
        for ($n = 1; $n <= $good['n']; $n++) foreach ($n > $begin ? ['closed', 'during', 'deadlock'] : ['closed', 'during'] as $f) $list[] = [$n, $f];   // a read outside a transaction is never the victim of a deadlock
        $list[] = [$good['n'], 'answer'];
        foreach ($list as [$n, $f]) {
            $this->restore($before);
            $x = $this->once($act, $n, $f);
            $r['tries']++;
            $state = $x['print'] === $printed ? 'before' : ($x['print'] === $good['print'] ? 'after' : 'BETWEEN');
            $said = $x['answer'] === $good['answer'];
            $fine = $state !== 'BETWEEN' && $x['wp'] === $wp && $x['files'] === ($state === 'after' ? $files : 0) && !preg_match('/Error (re|es)/', $x['answer']);   // WordPress's own page about the database
            if ($n > $begin && !$said) $fine = $fine && preg_match($this->notSaved, $x['answer']);   // nothing else is a true answer
            if ($f === 'answer') $fine = $fine && $state === 'after' && ($said || !$asks);   // a decision whose COMMIT got no answer says "not saved" (accepted, §4)
            else $fine = $fine && $said === ($state === 'after');
            if (!$fine) $r['bad'][] = [$n, $f, $state, substr($x['answer'], -90), $x['files'], $x['wp'] === $wp ? '' : substr($x['wp'], 0, 120), substr(preg_replace('/\s+/', ' ', $this->sql[$n] ?? ''), 0, 90)];
        }
        $r['seconds'] = round(microtime(true) - $t0, 1);
        $this->report[] = $r;
        if ($r['changed'] === false) echo 'UNCHANGED ', json_encode(array_values(array_map(function ($q) { return substr(preg_replace('/\s+/', ' ', $q), 0, 260); }, $this->sql))), "\n";
        echo json_encode(['failures' => count($r['bad']), 'bad' => array_slice($r['bad'], 0, 4)] + $r), "\n";
    }

    /** A staged file as the upload leaves it. */
    public function staged(array &$keys, int $n): array
    {
        $rows = [];
        $m = new ReflectionProperty('EWS_Manager_V31_1', 'private_files_staged');
        $m->setAccessible(true);
        for ($i = 0; $i < $n; $i++) {
            $key = bin2hex(random_bytes(16)) . '.pdf';
            $path = $this->call('private_files_path', $this->folder, $key);
            wp_mkdir_p(dirname($path));
            file_put_contents($path, '%PDF-1.4');
            $m->setValue($this->o, $m->getValue($this->o) + [$key => [$this->folder, false]]);
            $rows[] = ['file_key' => $key, 'kind' => 'pdf', 'orig_name' => 'note.pdf', 'size' => 8];
            $keys[] = $this->made[] = $key;
        }
        return $rows;
    }
}
