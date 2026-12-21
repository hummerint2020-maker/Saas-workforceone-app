<?php
namespace WorkforceOne\Licensing\Data;

if (!defined('ABSPATH')) exit;

final class SystemClock implements Clock
{
    public function now(): int
    {
        return time();
    }
}
