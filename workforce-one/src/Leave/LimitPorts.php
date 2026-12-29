<?php
namespace WorkforceOne\Leave;

if (!defined('ABSPATH')) exit;

/** What LimitService reaches in the plugin (3.31.226): the calendar and who is signed in. */
interface LimitPorts
{
    /** @return int[] 0 = Sunday … 6 = Saturday */
    public function workingWeekdays(): array;
    /** @return string[] the active company holidays between two days */
    public function holidays(string $from, string $to): array;
    /** Whether a new leave is counted without the company holidays inside it (3.31.162). */
    public function holidaysAreFree(): bool;
    public function today(): string;
    public function now(): string;
    public function actorId(): int;
}
