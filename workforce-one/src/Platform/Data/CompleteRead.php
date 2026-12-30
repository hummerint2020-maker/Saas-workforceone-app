<?php
namespace WorkforceOne\Platform\Data;

if (!defined('ABSPATH')) exit;

/**
 * Reads that decide money: all of them, or none may be used (3.31.228, docs/tasks/payroll-close-reads.md).
 *
 * wpdb answers a read that failed with an empty list, which looks like "nobody signed in". run() looks at what each statement left behind and says afterwards
 * whether one of them failed, so no read inside is forgotten and none has to change. It sends no SQL. A table that does not exist is no failure: nothing was ever
 * saved there.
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

    public function __construct(\wpdb $db)
    {
        $this->db = $db;
    }

    /** @return mixed what $read returned: use it only when failed() is false */
    public function run(callable $read)
    {
        $this->error = '';
        $this->reading = false;
        add_filter('query', [$this, 'beforeStatement'], PHP_INT_MIN);
        try {
            return $read();
        } finally {
            $this->look();
            remove_filter('query', [$this, 'beforeStatement'], PHP_INT_MIN);
            // An option whose read failed is remembered as one that does not exist, with an object cache also by the next request.
            if ($this->error !== '') wp_cache_delete('notoptions', 'options');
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

    /** What the statement before this one left. @internal a WordPress filter @param mixed $sql @return mixed */
    public function beforeStatement($sql)
    {
        $this->look();
        $this->reading = is_string($sql) && preg_match('/^\s*\(?\s*(?:SELECT|SHOW|DESCRIBE|DESC|WITH)\b/i', $sql) === 1;
        return $sql;
    }

    private function look(): void
    {
        if (!$this->reading || $this->error !== '') return;
        $this->reading = false;
        $error = (string) $this->db->last_error;
        if ($error !== '' && $this->missingTable($error)) return;
        // Without a word: the connection is gone and could not be made again.
        if ($error === '' && ($this->db->__get('result') === false || !$this->db->__get('dbh'))) $error = 'no answer';
        $this->error = $error;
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
