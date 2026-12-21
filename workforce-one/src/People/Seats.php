<?php
namespace WorkforceOne\People;

if (!defined('ABSPATH')) exit;

/**
 * Licensing, phase 5 (3.31.198, docs/tasks/licensing-enforce.md §6): adding or reactivating employees within the plan's limit.
 * The count and the write happen under one lock, so two admins adding the last seat at the same moment: only one passes.
 */
interface Seats
{
    /**
     * Runs $write when $adding more fit within $limitKey's limit, and returns what it returns; otherwise an error code:
     * 'seat_limit', 'busy' (someone else is adding right now) or 'subscription' (the site is not in full mode).
     *
     * @param callable():mixed $write
     * @return mixed
     */
    public function within(string $limitKey, int $adding, callable $write);
}
