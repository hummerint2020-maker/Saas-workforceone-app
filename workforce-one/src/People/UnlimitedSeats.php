<?php
namespace WorkforceOne\People;

if (!defined('ABSPATH')) exit;

/** No limit: the plugin without the licensing module, and the tests. */
final class UnlimitedSeats implements Seats
{
    public function within(string $limitKey, int $adding, callable $write)
    {
        return $write();
    }
}
