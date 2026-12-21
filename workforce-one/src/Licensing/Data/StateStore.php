<?php
namespace WorkforceOne\Licensing\Data;

if (!defined('ABSPATH')) exit;

/** ews_license_state. */
interface StateStore
{
    /** @return array<string,mixed> */
    public function load(): array;

    /**
     * Read, change and save in one step, so the cron, its retry and a button press never overwrite each other's work.
     * $change gets the stored state and returns the state to save, or null to save nothing.
     *
     * @param callable(array<string,mixed>):(array<string,mixed>|null) $change
     * @return bool whether something was saved
     */
    public function update(callable $change): bool;
}
