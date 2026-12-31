<?php
namespace WorkforceOne\Platform;

if (!defined('ABSPATH')) exit;

/**
 * Saves that belong together, all of them or none, also when the database connection is lost on the way (3.31.227, docs/tasks/leave-atomic.md).
 *
 * WordPress opens a new connection by itself and repeats the statement that failed. In the middle of a transaction that is wrong: the server has taken back
 * everything before it, and everything after it would be kept row by row. run() does not let that happen.
 */
interface WholeSave
{
    /** The answer when the save itself failed: nothing is kept. */
    public const FAILED = 'save';

    /**
     * Runs $work in one transaction. Inside another run() it joins that one, which then keeps both or neither.
     *
     * @param callable $work returns true = keep it; anything else = nothing is kept, and that value is the answer
     * @param callable|null $kept asked only when the connection was lost during COMMIT, so nobody knows: is it there? A read that waits for the row (FOR UPDATE).
     *        @see uncertain()
     * @param object|null $on connection() as it was when what is being saved was first read, or its named lock taken: on another one a read may have failed, or
     *        the lock is gone, and nothing is saved
     * @return true|mixed
     */
    public function run(callable $work, ?callable $kept = null, ?object $on = null);

    /** Called inside the work, once it is known: what is being saved, so that a save nobody can be sure of is written down with its number. */
    public function about(string $entity, int $id): void;

    /** The database connection in use, only to compare it (no SQL is sent). Null where it cannot be told. */
    public function connection(): ?object;

    /** Whether the connection has not been lost since $on: a read that found nothing found nothing. True where it cannot be told. */
    public function same(?object $on): bool;

    /** Whether the last run() ended because the connection was lost. */
    public function lost(): bool;

    /** Whether nobody knows if the COMMIT of the last run() was done: it answered FAILED, or could not answer at all, and the files of that save must not be deleted. */
    public function uncertain(): bool;
}
