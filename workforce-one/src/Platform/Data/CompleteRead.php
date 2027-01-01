<?php
namespace WorkforceOne\Platform\Data;

if (!defined('ABSPATH')) exit;

/**
 * Reads that decide money: all of them, or none may be used (3.31.228, docs/tasks/payroll-close-reads.md).
 *
 * wpdb answers a read that failed with an empty list, which looks like "nobody signed in". run() looks at what each statement left behind and says afterwards
 * whether one of them failed, so no read inside is forgotten and none has to change. It sends no SQL.
 *
 * A table that does not exist: one that the update makes on every site ($always) is gone, with what was in it, and that is a failure (3.31.231). Any other was never
 * made here, and nothing was ever saved in it.
 */
final class CompleteRead
{
    /** @var \wpdb */
    private $db;
    /** @var string the database's own words about the first statement that failed */
    private $error = '';
    /** @var bool the statement just sent reads: only those are looked at (a table being changed on the way is not what the figures come from). Looking whether a table is there is a read:
     *           refused, it looks like "no such table" */
    private $reading = false;
    /** @var string that statement */
    private $sql = '';
    /** @var string the table that is gone */
    private $gone = '';
    /** @var list<string> tables that every site has, without the prefix */
    private $always;
    /** @var callable|null (string $table) */
    private $onGone;

    /** @param list<string> $always */
    public function __construct(\wpdb $db, array $always = [], ?callable $onGone = null)
    {
        $this->db = $db;
        $this->always = $always;
        $this->onGone = $onGone;
    }

    /** @return mixed what $read returned: use it only when failed() is false */
    public function run(callable $read)
    {
        $this->error = $this->gone = $this->sql = '';
        $this->reading = false;
        add_filter('query', [$this, 'beforeStatement'], PHP_INT_MIN);
        try {
            return $read();
        } finally {
            $this->look();
            remove_filter('query', [$this, 'beforeStatement'], PHP_INT_MIN);
            // An option whose read failed is remembered as one that does not exist, with an object cache also by the next request.
            if ($this->error !== '') wp_cache_delete('notoptions', 'options');
            if ($this->gone !== '' && $this->onGone) ($this->onGone)($this->gone);
        }
    }

    public function failed(): bool
    {
        return $this->error !== '';
    }

    /** For the Audit Log. */
    public function error(): string
    {
        return $this->error;
    }

    /** The table that every site has and this one lost, '' when it is not that. Trying again does not help then. */
    public function gone(): string
    {
        return $this->gone;
    }

    /** What the statement before this one left. @internal a WordPress filter @param mixed $sql @return mixed */
    public function beforeStatement($sql)
    {
        $this->look();
        $this->reading = is_string($sql) && preg_match('/^\s*\(?\s*(?:SELECT|SHOW|DESCRIBE|DESC|WITH)\b/i', $sql) === 1;
        $this->sql = $this->reading ? (string) $sql : '';
        return $sql;
    }

    private function look(): void
    {
        if (!$this->reading || $this->error !== '') return;
        $this->reading = false;
        $error = (string) $this->db->last_error;
        if ($error !== '' && $this->missingTable($error)) {   // the message names the table, in every language
            $this->gone = $this->named($error);
            if ($this->gone !== '') $this->error = $error;
            return;
        }
        // Asked whether the table is there, and it is not. Only that nothing came back counts: the name may come back in other letters (lower_case_table_names).
        if ($error === '' && !$this->db->last_result && preg_match('/^\s*SHOW\s+(?:FULL\s+)?TABLES\b/i', $this->sql) && $this->db->__get('result') !== false && $this->db->__get('dbh')) {
            $this->gone = $this->named(stripslashes($this->sql));
            if ($this->gone !== '') $this->error = 'there is no table ' . $this->gone;
            return;
        }
        // Without a word: the connection is gone and could not be made again.
        if ($error === '' && ($this->db->__get('result') === false || !$this->db->__get('dbh'))) $error = 'no answer';
        $this->error = $error;
    }

    /** Which table of $always the text is about ("_" is a letter of a name: ews_schedule is not found in ews_schedule_changes). */
    private function named(string $text): string
    {
        foreach ($this->always as $t) {
            if (preg_match('/\b' . preg_quote($this->db->prefix . $t, '/') . '\b/i', $text)) return $this->db->prefix . $t;
        }
        return '';
    }

    private function missingTable(string $error): bool
    {
        $dbh = $this->db->__get('dbh');
        if ($dbh instanceof \mysqli) {
            try {
                return mysqli_errno($dbh) === 1146;
            } catch (\Error $e) {   // closed
                return false;
            }
        }
        return (bool) preg_match('/no such table|table .* doesn\'t exist/i', $error);
    }
}
