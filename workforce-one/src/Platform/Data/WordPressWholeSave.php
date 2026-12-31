<?php
namespace WorkforceOne\Platform\Data;

use WorkforceOne\Platform\SaveBroken;
use WorkforceOne\Platform\WholeSave;

if (!defined('ABSPATH')) exit;

/**
 * WholeSave on WordPress's own database class (3.31.227, docs/tasks/leave-atomic.md).
 *
 * While the work runs, wpdb may not reconnect (reconnect_retries = 0), and the first thing that shows that the transaction is gone stops the work with an
 * exception. The statements of a save are START TRANSACTION, the work's own, and COMMIT or ROLLBACK, as before: the checks send none.
 *
 * A site with its own database class that connects in its own way (HyperDB, LudicrousDB, SQLite) is left as it was: the same statements, nothing held. A class
 * that only watches the queries (Query Monitor) keeps wpdb's way of connecting, so it is held.
 */
final class WordPressWholeSave implements WholeSave
{
    /** The connection is gone: server gone, lost during the query, killed (MariaDB; MySQL says "interrupted"), closed by the server, shutting down. */
    private const GONE = [2006, 2013, 1927, 1317, 4031, 1053];
    /** The server took the transaction back (a deadlock), or may have (a lock waited for too long). */
    private const TAKEN_BACK = [1213, 1205];

    /** @var \wpdb */
    private $db;
    /** @var callable|null called after a run() that answered "not saved" because the connection was lost; (bool $uncertain, string $entity, int $id): true = nobody knows whether COMMIT was done */
    private $onLost;
    /** @var bool|null */
    private $known;
    /** @var bool a run() is open */
    private $open = false;
    /** @var bool a run() inside the open one was refused */
    private $refused = false;
    /** @var \mysqli|null the held connection */
    private $held;
    /** @var int */
    private $thread = 0;
    /** @var array<string,mixed> what is put back after the work */
    private $was = [];
    /** @var bool */
    private $lost = false;
    /** @var bool */
    private $uncertain = false;
    /** @var array{0:string,1:int} about() */
    private $about = ['', 0];

    public function __construct(\wpdb $db, ?callable $onLost = null)
    {
        $this->db = $db;
        $this->onLost = $onLost;
    }

    public function connection(): ?object
    {
        return $this->known() ? $this->handle() : null;
    }

    public function same(?object $on): bool
    {
        $same = !$on instanceof \mysqli || ($this->handle() === $on && !self::gone($on));
        if (!$same) wp_cache_delete('notoptions', 'options');   // as in run(): a setting read while it was lost is remembered as never saved
        return $same;
    }

    public function lost(): bool
    {
        return $this->lost;
    }

    public function uncertain(): bool
    {
        return $this->uncertain;
    }

    public function about(string $entity, int $id): void
    {
        $this->about = [$entity, $id];
    }

    public function run(callable $work, ?callable $kept = null, ?object $on = null)
    {
        if ($this->open) {   // inside another one: START TRANSACTION would commit what that one has written
            $result = $work();
            if ($result !== true) $this->refused = true;
            return $result;
        }
        $this->lost = $this->uncertain = $this->refused = false;
        $this->about = ['', 0];
        $unread = false;
        if ($this->db->query('START TRANSACTION') === false) return self::FAILED;
        $this->open = true;
        $committed = $ask = false;
        try {
            $this->hold();
            if ($on !== null && $this->held !== null && $this->held !== $on) throw new SaveBroken(true, false);
            $result = $work();
            if ($result === true && $this->refused) $result = self::FAILED;
            if ($result !== true && $this->broken() !== null) {   // what it could not read is not an answer
                $this->lost = $this->broken() === true;
                $unread = true;
                $result = self::FAILED;
            }
            if ($result === true) {
                try {
                    $committed = $this->db->query('COMMIT') !== false;
                    if (!$committed) {
                        $result = self::FAILED;
                        $ask = $this->lost = $this->held !== null && $this->broken() === true;
                    }
                } catch (SaveBroken $e) {
                    $result = self::FAILED;
                    $this->lost = $e->connection;
                    $ask = $e->sending;
                    $unread = true;
                }
            }
        } catch (SaveBroken $e) {
            $result = self::FAILED;
            $this->lost = $e->connection;
            $unread = true;
        } finally {
            $this->uncertain = $ask;   // before anything that may end the request: the files are kept until it is known
            $this->release();
            if (!$committed) $this->db->query('ROLLBACK');   // on a lost connection, this is where WordPress connects again
        }
        if ($ask) {
            $there = $kept !== null ? $this->ask($kept) : null;
            $this->uncertain = $there === null;
            if ($there) $result = true;
        }
        if ($unread) wp_cache_delete('notoptions', 'options');   // a setting whose read was lost is remembered as never saved, with a persistent cache for every request after this one
        if ($this->lost && $result !== true && $this->onLost) ($this->onLost)($this->uncertain, $this->about[0], $this->about[1]);
        return $result;
    }

    public function one(callable $write, ?callable $kept = null, ?object $on = null)
    {
        if ($this->open) return $write();
        $this->lost = $this->uncertain = false;
        $this->about = ['', 0];
        $result = self::FAILED;
        if (!$this->same($on)) {
            $this->lost = true;
        } else {
            // Held as in run(): "server gone" is also what a statement leaves that was done and whose answer never came. WordPress would send it a second time.
            try {
                $this->hold();
                $result = $write();
                if ($result === false) {
                    $this->lost = $this->broken() === true;
                    $result = self::FAILED;
                } else {
                    return $result;
                }
            } catch (SaveBroken $e) {
                $this->lost = $e->connection;
            } finally {
                $this->uncertain = $this->lost;   // before anything that may end the request
                $this->release();
            }
            if ($this->lost) {
                $there = $kept !== null ? $this->ask($kept) : null;   // this is where WordPress connects again
                $this->uncertain = $there === null;
                if ($there) $result = true;
            }
        }
        if ($this->lost && $result !== true && $this->onLost) ($this->onLost)($this->uncertain, $this->about[0], $this->about[1]);
        return $result;
    }

    /** @return bool|null null: it could not be read */
    private function ask(callable $kept): ?bool
    {
        $there = (bool) $kept();
        return !$there && (string) $this->db->last_error !== '' ? null : $there;
    }

    /** Whether this is wpdb's own way of connecting, which hold() knows how to stop. */
    private function known(): bool
    {
        if ($this->known === null) {
            $this->known = $this->handle() !== null && isset($this->db->reconnect_retries);
            foreach (['check_connection', 'db_connect'] as $m) {
                if ($this->known) $this->known = (new \ReflectionMethod($this->db, $m))->getDeclaringClass()->getName() === 'wpdb';
            }
        }
        return $this->known;
    }

    private function handle(): ?\mysqli
    {
        $dbh = $this->db->__get('dbh');
        return $dbh instanceof \mysqli ? $dbh : null;
    }

    private function hold(): void
    {
        global $wp_current_filter;
        if (!$this->known()) return;
        $this->held = $this->handle();
        if ($this->held === null) return;
        $this->thread = (int) mysqli_thread_id($this->held);
        $this->was = ['retries' => $this->db->__get('reconnect_retries'), 'suppress' => (bool) $this->db->suppress_errors, 'show' => (bool) $this->db->show_errors,
            'reporting' => error_reporting(), 'filters' => $wp_current_filter];
        $this->db->__set('reconnect_retries', 0);
        add_filter('query', [$this, 'beforeStatement'], PHP_INT_MIN);
        add_filter('gettext', [$this, 'beforeStopping'], PHP_INT_MIN);
        add_action('shutdown', [$this, 'atTheEnd'], PHP_INT_MIN);
    }

    private function release(): void
    {
        global $wp_current_filter;
        $this->open = false;
        if ($this->held === null) return;
        remove_filter('query', [$this, 'beforeStatement'], PHP_INT_MIN);
        remove_filter('gettext', [$this, 'beforeStopping'], PHP_INT_MIN);
        remove_action('shutdown', [$this, 'atTheEnd'], PHP_INT_MIN);
        $this->held = null;
        $this->db->__set('reconnect_retries', $this->was['retries']);
        $this->db->suppress_errors($this->was['suppress']);
        $this->db->show_errors($this->was['show']);
        error_reporting($this->was['reporting']); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting,WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting -- wpdb changes it while it looks for its connection, and the exception leaves before it is put back
        $wp_current_filter = $this->was['filters']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- an exception thrown in a filter leaves its name there
    }

    /** @return bool|null null: the transaction is as it was; true: the connection is lost; false: the server took the transaction back */
    private function broken(): ?bool
    {
        if ($this->held === null) return null;
        if ($this->db->__get('dbh') !== $this->held || self::gone($this->held) || (int) mysqli_thread_id($this->held) !== $this->thread) return true;
        return in_array(mysqli_errno($this->held), self::TAKEN_BACK, true) ? false : null;
    }

    private static function gone(\mysqli $dbh): bool
    {
        try {
            return in_array(mysqli_errno($dbh), self::GONE, true);
        } catch (\Error $e) {   // closed
            return true;
        }
    }

    /** Before each statement of the work and before COMMIT: what the statement before it left. @internal a WordPress filter @param mixed $sql @return mixed */
    public function beforeStatement($sql)
    {
        $broken = $this->broken();
        if ($broken !== null) throw new SaveBroken($broken, false);
        return $sql;
    }

    /**
     * When wpdb cannot reconnect it ends the request with a page of its own, whose words it translates first. The save stops there instead, and the person
     * gets the usual answer. @internal a WordPress filter @param mixed $text @return mixed
     */
    public function beforeStopping($text)
    {
        if ($this->broken() === true) throw new SaveBroken(true, true);
        return $text;
    }

    /** The request ended inside the work (a redirect, wp_die, a fatal error): what runs at the end must not write into an open transaction. @internal */
    public function atTheEnd(): void
    {
        if (!$this->open && $this->held === null) return;
        $open = $this->open;   // not in one(): it has no transaction, only WordPress's way of connecting to give back
        $this->release();
        if ($open) $this->db->query('ROLLBACK');
    }
}
